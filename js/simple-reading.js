/* Keep the server's localized reader, native navigation and media on older WebKit. */
(function (w, d) {
    'use strict';

    var started = false, active, player, labels;

    function each(root, selector, visit) {
        Array.prototype.forEach.call(root.querySelectorAll(selector), visit);
    }

    function ancestor(node, selector) {
        while (node && node.nodeType === 1) {
            var matches = node.matches || node.webkitMatchesSelector || node.msMatchesSelector;
            if (matches && matches.call(node, selector)) return node;
            node = node.parentNode;
        }
        return null;
    }

    function dictionary(root) {
        if (root.querySelector('[data-ll-dictionary-inline-editor]')) return;
        var form = root.querySelector('form[data-ll-dictionary-form]');
        var term = form && form.querySelector('[name="ll_dictionary_q"]');
        var letter = form && form.querySelector('[name="ll_dictionary_letter"]');

        // The normal live search needs AbortController and Promise.finally. Use
        // the rendered GET form, preserving the current scope, source and language.
        if (term && form.method === 'get') {
            form.setAttribute('accept-charset', 'UTF-8');
            ['focus', 'focusin', 'pointerdown', 'input', 'change', 'submit'].forEach(function (name) {
                root.addEventListener(name, function (event) {
                    if (!form.contains(event.target)) return;
                    event.stopPropagation();
                    if (name === 'submit' && letter && term.value.trim()) letter.value = '';
                    if (name !== 'change') return;
                    var menu = ancestor(event.target, '[data-ll-dictionary-filter-menu]');
                    var summary = menu && menu.querySelector('[data-ll-dictionary-filter-summary]');
                    if (!summary) return;
                    var all = menu.querySelectorAll('input[type="checkbox"]');
                    var checked = menu.querySelectorAll('input[type="checkbox"]:checked').length;
                    summary.textContent = !checked || checked === all.length ? summary.getAttribute('data-summary-all') :
                        (summary.getAttribute('data-summary-selected') || '%d').replace('%d', checked);
                }, true);
            });
        }
        root.addEventListener('click', function (event) {
            var link = ancestor(event.target, 'a[href]');
            if (link) {
                event.stopPropagation();
                if (link.getAttribute('aria-disabled') === 'true') event.preventDefault();
                return;
            }
            var toggle = ancestor(event.target, '[data-ll-dictionary-toggle]');
            var block = ancestor(toggle, '[data-ll-dictionary-text-block]');
            if (!block) return;
            event.stopImmediatePropagation();
            event.preventDefault();
            var expanded = !block.classList.toggle('is-collapsed');
            toggle.setAttribute('aria-expanded', String(expanded));
            toggle.textContent = toggle.getAttribute(expanded ? 'data-collapse-label' : 'data-expand-label');
        }, true);
    }

    function release(failed) {
        if (!active) return;
        var item = active;
        active = null;
        item.audio.removeEventListener('ended', item.end);
        item.audio.removeEventListener('error', item.fail);
        item.audio.pause();
        item.button.classList.remove('is-playing');
        item.button.setAttribute('aria-pressed', 'false');
        if (failed) {
            item.button.classList.add('ll-reader-error');
            item.button.setAttribute('aria-label', labels.unavailable + '. ' + labels.retry);
        }
    }

    function playClip(event, button) {
        var audio, url, container = ancestor(button, '.ll-word-audio');
        if (container) {
            audio = container.querySelector('audio.ll-word-audio__audio');
            if (!audio || !audio.id || audio.id !== button.getAttribute('aria-controls')) return;
        } else {
            if (!button.getAttribute('data-audio-url') ||
                !ancestor(button, '[data-ll-word-grid] .word-item[data-ll-word-status="publish"] .ll-word-recordings') ||
                ancestor(button, '[data-ll-word-presentation-hidden],.ll-word-item--draft,.ll-word-item--presentation-hidden,' +
                    '.ll-word-item--staff-inactive-image,.ll-word-grid-recording-btn--secondary,' +
                    '.ll-word-recording-row--secondary,[data-ll-recording-secondary],[data-ll-recording-visibility-note]')) return;
            url = d.createElement('a');
            url.href = button.getAttribute('data-audio-url');
            if (url.protocol !== w.location.protocol || url.host !== w.location.host) return;
            if (!player) player = new w.Audio();
            audio = player;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        var toggle = active && active.button === button;
        release(false);
        if (toggle) return;

        var item = { audio: audio, button: button };
        active = item;
        item.end = function () { if (active === item) release(false); };
        item.fail = function () { if (active === item) release(true); };
        if (!button.hasAttribute('data-ll-reader-label')) {
            button.setAttribute('data-ll-reader-label', button.getAttribute('aria-label') || labels.play);
        }
        button.setAttribute('aria-label', button.getAttribute('data-ll-reader-label'));
        button.setAttribute('aria-pressed', 'true');
        button.classList.remove('ll-reader-error');
        button.classList.add('is-playing');
        audio.addEventListener('ended', item.end);
        audio.addEventListener('error', item.fail);
        try {
            if (url && (audio.src !== url.href || audio.error)) audio.src = url.href;
            else if (audio.error) audio.load();
            else if (audio.readyState) audio.currentTime = 0;
            var result = audio.play();
            if (result && result.catch) result.catch(item.fail);
        } catch (ignore) { item.fail(); }
    }

    function timedLesson(root) {
        var media = root.querySelector('[data-ll-content-lesson-media]');
        var youtube = root.querySelector('[data-ll-content-lesson-youtube]');
        if (!media) {
            // Preserve the embedded player and its ordinary external link.
            if (!youtube || !w.URLSearchParams) {
                each(root, '[data-ll-content-lesson-cue]', function (cue) { cue.disabled = true; });
            }
            return;
        }
        var pending = null;
        function seek() {
            if (pending === null) return;
            try { media.currentTime = pending; } catch (ignore) { /* Keep native controls. */ }
            pending = null;
        }
        media.addEventListener('loadedmetadata', seek);
        root.addEventListener('click', function (event) {
            var cue = ancestor(event.target, '[data-ll-content-lesson-cue]');
            if (!cue || cue.disabled) return;
            release(false);
            // The regular cue player owns highlighting. A cold player on iOS
            // can refuse currentTime until metadata arrives. Start within the tap.
            if (media.readyState && root.__llContentLessonBound) return;
            event.stopPropagation();
            pending = Math.max(0, Number(cue.getAttribute('data-start-ms')) || 0) / 1000;
            if (media.readyState) seek();
            function failed() { cue.classList.add('ll-reader-error'); }
            cue.classList.remove('ll-reader-error');
            try {
                var result = media.play();
                if (result && result.catch) result.catch(failed);
            } catch (ignore) { failed(); }
        }, true);
    }

    function mount() {
        if (started || w.llSimpleActive !== true || !d.body) return;
        started = true;
        labels = w.llSimpleView || {};
        each(d, '[data-ll-dictionary-root]', dictionary);
        each(d, '[data-ll-content-lesson-player]', timedLesson);
        if (!w.fetch || !w.URLSearchParams || !w.Promise || !w.Promise.prototype.finally) {
            each(d, '[data-ll-content-lesson-progress]', function (button) { button.disabled = true; });
        }
        d.addEventListener('click', function (event) {
            var button = ancestor(event.target, 'button.ll-word-audio__button,' +
                'button.ll-word-grid-recording-btn[data-audio-url]');
            if (!button || button.disabled || ancestor(button, '[hidden],[aria-hidden="true"],.lls-original,' +
                '.ll-assignment-player,.ll-vocab-lesson-page,.ll-word-edit-recording,.ll-word-recording-row--editable')) return;
            playClip(event, button);
        }, true);
        d.addEventListener('play', function (event) {
            if (active && active.audio !== event.target) release(false);
        }, true);
        w.addEventListener('pagehide', function () { release(false); });
        if (!w.location.hash && d.body.classList.contains('home') && /[?&]ll_dictionary_/.test(w.location.search)) {
            var results = d.querySelector('[data-ll-dictionary-detail], [data-ll-dictionary-results]');
            if (results && results.firstElementChild) results.scrollIntoView();
        }
    }
    d.addEventListener('llsimplemode', mount);
    if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', mount);
    else w.setTimeout(mount, 0);
}(window, document));
