/* Basic learner reader for the same lesson pages as vocab-lesson-page.js. ES5 for iOS 10. */
(function (win, doc) {
    'use strict';

    var action = 'll_tools_get_vocab_lesson_grid';
    var busy = false, generation = 0, retryAt = 0;

    function limit(value, fallback, min, max) {
        return Math.max(min, Math.min(max, parseInt(value, 10) || fallback));
    }

    function matches(el, selector) {
        var match = el.matches || el.webkitMatchesSelector || el.msMatchesSelector;
        return match && match.call(el, selector);
    }

    // Return detached nodes for data extraction only. Never mount the response markup.
    function readItems(html, lesson, seen, prompts) {
        var parsed = new win.DOMParser().parseFromString(html, 'text/html');
        var grid = parsed.querySelector('[data-ll-word-grid]');
        var items = [], i, row, id;
        if (!grid || (grid.hasAttribute('data-ll-lesson-id') && grid.getAttribute('data-ll-lesson-id') !== lesson)) {
            return null;
        }
        for (i = 0; i < grid.children.length; i++) {
            row = grid.children[i];
            // A configured prompt grid can repeat the answer word. Key on the
            // visible prompt instead. The reader copies only displayed fields.
            if (prompts && matches(row, 'article.ll-vocab-prompt-card, article.ll-vocab-image-choice-card, article.ll-vocab-prompt-card-word-item')) {
                id = row.getAttribute('data-prompt-card-id');
                if (/^[1-9]\d*$/.test(id) && !seen['p' + id] &&
                    !matches(row, '[hidden],[aria-hidden="true"],[data-ll-word-presentation-hidden],.ll-word-item--draft,.ll-word-item--presentation-hidden')) {
                    seen['p' + id] = true;
                    items.push(row);
                }
                continue;
            }
            id = row.getAttribute('data-word-id');
            if (!/^[1-9]\d*$/.test(id) || seen[id] || !row.classList.contains('word-item') ||
                row.getAttribute('data-ll-word-status') !== 'publish' ||
                matches(row, '[hidden],[aria-hidden="true"],[data-ll-word-presentation-hidden="1"],' +
                    '.ll-word-item--presentation-hidden,.ll-word-item--draft,.ll-word-item--staff-inactive-image,' +
                    '.ll-vocab-prompt-card-word-item,.ll-vocab-lesson-skeleton-card')) { continue; }
            seen[id] = true;
            items.push(row);
        }
        return items;
    }

    win.llSimpleLoadGrid = function (callback, progress) {
        var cfg = win.llToolsVocabLessonData || {}, grid = cfg.grid || {};
        var shell = doc.querySelector('.ll-vocab-lesson-grid-shell[data-lesson-id][data-nonce]');
        var lesson = shell && shell.getAttribute('data-lesson-id');
        var nonce = shell && shell.getAttribute('data-nonce');
        var url = doc.createElement('a');
        var requestMs = limit(grid.requestTimeoutMs, 20000, 5000, 60000);
        var budgetMs = limit(grid.preparationTimeoutMs, 120000, 100, 600000);
        var stallMs = limit(grid.noProgressTimeoutMs, 30000, 100, budgetMs);
        var end = 0, stall = 0, scanned = -1, loaded = 0;
        var seen = {}, restartLimit = 0, run;

        if (busy) { return; }
        run = ++generation;
        url.href = cfg.ajaxUrl || '';
        var signedIn = doc.body.classList.contains('logged-in') || (win.llToolsWordGridData || {}).isLoggedIn ||
            (win.llToolsFlashcardsData || {}).isUserLoggedIn;
        if (!shell || !nonce || !/^[1-9]\d*$/.test(lesson) || Date.now() < retryAt ||
            (!grid.simplePrompts && matches(shell, '.ll-vocab-lesson-grid-shell--prompt-cards,.ll-vocab-lesson-grid-shell--image-choice')) ||
            (signedIn && !(win.llSimplePolicy && win.llSimplePolicy.learner && win.llSimpleActive)) ||
            (win.llToolsWordGridData || {}).canEdit || (cfg.titleEditor || {}).enabled ||
            grid.enabled === false ||
            (grid.action && grid.action !== action) || !cfg.ajaxUrl ||
            url.protocol !== win.location.protocol || url.host !== win.location.host ||
            !/\/admin-ajax\.php$/.test(url.pathname)) {
            callback(true, [], null);
            return;
        }
        url.hash = '';
        url.search += (url.search ? '&' : '?') + 'll_simple=1';

        function fail() {
            busy = false;
            callback(true, [], null);
        }

        function remaining() {
            return end ? Math.min(requestMs, Math.min(end, stall) - Date.now()) : requestMs;
        }

        function schedule(cursor, delay) {
            var left = remaining();
            busy = true;
            if (left <= delay) { win.setTimeout(fail, Math.max(0, left)); return; }
            win.setTimeout(function () { request(cursor); }, delay);
        }

        function request(cursor) {
            var timeout = remaining(), xhr = new win.XMLHttpRequest();
            if (timeout <= 0) { fail(); return; }
            busy = true;
            xhr.onerror = xhr.ontimeout = xhr.onabort = fail;
            xhr.onload = function () {
                var reply, data, next, total, count, more, rows, used = false;
                if (remaining() <= 0) { fail(); return; }
                try { reply = JSON.parse(xhr.responseText); } catch (ignore) { reply = null; }
                data = reply && reply.data;
                if (xhr.status !== 200 || !reply || reply.success !== true || !data || typeof data.html !== 'string') {
                    if (cursor && !restartLimit && data && data.code === 'invalid_cursor' && xhr.status === 400) {
                        restartLimit = loaded;
                        loaded = 0;
                        schedule('', 40);
                        return;
                    }
                    // Leave failure recovery to the user's Retry action, including 429/503.
                    retryAt = Date.now() + Math.max(0, Number(xhr.getResponseHeader('Retry-After')) || 0,
                        Number(data && data.retry_after) || 0) * 1000;
                    fail();
                    return;
                }
                total = Number(data.total) || 0;
                if (data.paged === true && data.preparing === true) {
                    count = Number(data.scanned) || 0;
                    if (!end) { end = Date.now() + budgetMs; }
                    if (count > scanned) {
                        scanned = count;
                        stall = Date.now() + stallMs;
                    }
                    if (progress && total > 0) { progress(Math.max(0.02, Math.min(0.35, 0.35 * count / total))); }
                    schedule(cursor, limit(data.retry_after_ms, 120, 40, 1000));
                    return;
                }
                end = 0;
                scanned = -1;
                more = data.paged === true && data.has_more === true;
                next = data.next_cursor;
                if (more && (typeof next !== 'string' || !next || next === cursor ||
                    !(Number(data.loaded) > loaded && Number(data.loaded) < total))) { fail(); return; }
                loaded = Number(data.loaded) || 0;
                rows = readItems(data.html, lesson, seen, grid.simplePrompts);
                if (!rows) { fail(); return; }
                // A single cursor restart may revisit a page already delivered.
                if (!rows.length && more && loaded <= restartLimit) { schedule(next, 40); return; }
                busy = false;
                if (progress) { progress(more ? Math.min(0.99, 0.35 + 0.65 * loaded / total) : 1); }
                callback(false, rows, more ? function () {
                    if (used || busy || run !== generation) { return; }
                    used = true;
                    schedule(next, 40);
                } : null);
            };
            try {
                xhr.open('POST', url.href, true);
                xhr.timeout = timeout;
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
                xhr.send('action=' + action + '&lesson_id=' + lesson + '&nonce=' +
                    encodeURIComponent(nonce) + '&cursor=' + encodeURIComponent(cursor));
            } catch (ignore) { fail(); }
        }

        request('');
    };
}(window, document));
