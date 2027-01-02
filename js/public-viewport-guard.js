(function (root) {
    'use strict';

    if (!root || !root.document || root.__LLToolsViewportGuardLoaded) {
        return;
    }
    root.__LLToolsViewportGuardLoaded = true;

    var doc = root.document;
    var VIEWPORT_CONTENT = 'width=device-width, initial-scale=1, viewport-fit=cover';
    var ZOOM_THRESHOLD = 1.01;

    // Browser capabilities choose an explicit URL variant. Never vary shared HTML
    // by User-Agent. Probing actual decoding also covers embedded WebViews.
    function needsBasicView(done) {
        var ua = (root.navigator || {}).userAgent || '';
        if (/\b(?:iPhone|iPad|iPod)\b.*\bOS (?:[1-9]|1[0-3])_/.test(ua) ||
            !root.fetch || !root.Promise || !Object.fromEntries || !root.AbortController ||
            !root.Element || !root.Element.prototype.closest || !root.CSS || !root.CSS.supports ||
            !root.CSS.supports('display', 'grid') || !root.CSS.supports('width', 'min(1px, 2px)')) {
            done(true);
            return;
        }
        // A blocked data URI shouldn't send a capable browser to simple mode.
        var probe = new root.Image();
        probe.onload = function () { done(probe.width !== 1); };
        probe.onerror = function () {
            var control = new root.Image();
            control.onload = function () { done(true); };
            control.onerror = function () { done(false); };
            control.src = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRkYAAAAASUVORK5CYII=';
        };
        probe.src = 'data:image/webp;base64,UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA';
    }

    function offerSimpleLessons() {
        var policy = root.llSimplePolicy || {}, loc = root.location, body = doc.body;
        if (!body || !body.classList || ('enabled' in policy && !policy.enabled) || root.self !== root.top ||
            (body.classList.contains('logged-in') && !policy.learner) ||
            body.classList.contains('ll-tools-young-profile') ||
            doc.querySelector('.ll-wordset-page--child, .ll-assignment-player, [data-ll-assignment-player], ' +
                '.ll-editor-hub, .ll-audio-recording-interface, [data-ll-word-grid-reorderable="1"]')) return;
        var home = body.classList.contains('home');
        var optOut = /(?:^|[?&])ll_simple=0(?:&|$)/.test(loc.search) || loc.hash === '#ll-standard';
        var optIn = /(?:^|[?&])ll_simple=1(?:&|$)/.test(loc.search);
        var stored = false;
        try {
            if (optOut) root.sessionStorage.setItem('llStandardView', '1');
            else if (optIn || loc.hash === '#ll-simple') root.sessionStorage.removeItem('llStandardView');
            stored = root.sessionStorage.getItem('llStandardView') === '1';
        } catch (ignore) {}
        if (optOut || (stored && !optIn)) return;

        var supported = doc.querySelector('.ll-wordset-page--main, .ll-wordset-page--games, ' +
            '.ll-vocab-lesson-page, .ll-content-lesson-page, .ll-content-lesson-index, ' +
            '.ll-wordset-buttons-shortcode__button, .ll-word-grid, .ll-word-audio, ' +
            '[data-ll-dictionary-root], .ll-text-document, [data-ll-text-document], ' +
            '.ll-tools-quiz-wrapper, [data-ll-standalone-quiz], .lls-quiz-fallback, ' +
            '.ll-quiz-pages-grid, .ll-quiz-pages-dropdown, .ll-audio-credit-grid, .ll-corpus-text-grid');
        if (!supported && !optIn) return;
        function enable() {
            if (root.llSimpleActive) return;
            root.llSimpleActive = true;
            root.llSimpleHome = home && !/[?&]ll_dictionary_/.test(loc.search);
            body.classList.add('ll-simple-mode');
            var evt = doc.createEvent('Event');
            evt.initEvent('llsimplemode', false, false);
            doc.dispatchEvent(evt);
        }
        if (optIn || (home && loc.hash === '#ll-simple')) {
            enable();
            return;
        }
        // Preserve deep links, login callbacks, previews, grading and actions.
        // Safe reading, language, search and tracking parameters survive verbatim.
        if (loc.hash || (loc.search && loc.search.slice(1).split('&').some(function (item) {
            // WordPress canonical redirects normalize an empty form field
            // (ll_dictionary_letter=) to its bare key. Accept both forms.
            return !/^(?:ll_(?:locale|translation|book_language|book_section|text_view|game_category|wordset_back|dictionary_[a-z_]+(?:%5B[0-9]*%5D|\[[0-9]*\])?)|utm_[a-z_]+|wordset|mode|paged|lang|gclid|fbclid)(?:=|$)/i.test(item);
        }))) return;
        var start = loc.href;
        needsBasicView(function (needed) {
            if (!needed || loc.href !== start) return;
            // WordPress may canonicalize away all home query strings.
            if (home) { enable(); return; }
            var suffix = '';
            try {
                var key = 'llSimpleAttempt:' + loc.pathname;
                if (Date.now() - Number(root.sessionStorage.getItem(key)) < 15000) return;
                root.sessionStorage.setItem(key, String(Date.now()));
            } catch (unavailable) {
                // Private mode on iOS 10 rejects writes. The fragment survives
                // a canonical redirect and prevents a second attempt.
                suffix = '#ll-simple';
            }
            loc.replace(loc.href.replace(/[?#]+$/, '') + (loc.search ? '&' : '?') + 'll_simple=1' + suffix);
        });
    }


    function getViewportMetaTags() {
        var tags = doc.querySelectorAll
            ? Array.prototype.slice.call(doc.querySelectorAll('meta[name="viewport"]'))
            : [];
        if (tags.length > 0) {
            return tags;
        }

        var head = doc.head || doc.getElementsByTagName('head')[0] || doc.documentElement;
        if (!head || !doc.createElement) {
            return [];
        }

        var meta = doc.createElement('meta');
        meta.setAttribute('name', 'viewport');
        head.appendChild(meta);
        return [meta];
    }

    function applyViewportMeta() {
        getViewportMetaTags().forEach(function (tag) {
            if (tag && typeof tag.setAttribute === 'function') {
                tag.setAttribute('content', VIEWPORT_CONTENT);
            }
        });
    }

    function getViewportScale() {
        var visualViewport = root.visualViewport;
        if (visualViewport && typeof visualViewport.scale === 'number' && isFinite(visualViewport.scale) && visualViewport.scale > 0) {
            return visualViewport.scale;
        }
        return 1;
    }

    function isZoomed() {
        return getViewportScale() > ZOOM_THRESHOLD;
    }

    function syncZoomState() {
        var zoomed = isZoomed();
        var method = zoomed ? 'add' : 'remove';
        if (doc.documentElement && doc.documentElement.classList) {
            doc.documentElement.classList[method]('ll-tools-viewport-zoomed');
            doc.documentElement.setAttribute('data-ll-viewport-zoomed', zoomed ? '1' : '0');
        }
        if (doc.body && doc.body.classList) {
            doc.body.classList[method]('ll-tools-viewport-zoomed');
        }
        return zoomed;
    }

    function bindYoungTouchGuard() {
        if (!doc.body || !doc.body.classList.contains('ll-tools-young-profile')) {
            return;
        }

        var activeListener = { capture: true, passive: false };
        function preventPinch(event) {
            if (event.touches && event.touches.length > 1) event.preventDefault();
        }
        function preventMediaAction(event) {
            var target = event.target;
            if (target && typeof target.closest === 'function' && target.closest('a[href], img, canvas')) {
                event.preventDefault();
            }
        }

        doc.addEventListener('touchstart', preventPinch, activeListener);
        doc.addEventListener('touchmove', preventPinch, activeListener);
        doc.addEventListener('gesturestart', function (event) { event.preventDefault(); }, activeListener);
        doc.addEventListener('gesturechange', function (event) { event.preventDefault(); }, activeListener);
        doc.addEventListener('wheel', function (event) {
            if (event.ctrlKey) event.preventDefault();
        }, activeListener);
        doc.addEventListener('contextmenu', preventMediaAction, true);
        doc.addEventListener('dragstart', preventMediaAction, true);
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', offerSimpleLessons, { once: true });
        doc.addEventListener('DOMContentLoaded', bindYoungTouchGuard, { once: true });
    } else {
        offerSimpleLessons();
        bindYoungTouchGuard();
    }

    applyViewportMeta();
    syncZoomState();
    root.addEventListener('pageshow', syncZoomState, true);
    root.addEventListener('orientationchange', syncZoomState, true);
    root.addEventListener('resize', syncZoomState, true);
    if (root.visualViewport && typeof root.visualViewport.addEventListener === 'function') {
        root.visualViewport.addEventListener('resize', syncZoomState);
    }

    root.LLToolsViewportGuard = {
        getScale: getViewportScale,
        isZoomed: isZoomed,
        refresh: function () {
            applyViewportMeta();
            return syncZoomState();
        }
    };
})(window);
