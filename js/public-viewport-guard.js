(function (root) {
    'use strict';

    if (!root || !root.document || root.__LLToolsViewportGuardLoaded) {
        return;
    }
    root.__LLToolsViewportGuardLoaded = true;

    var doc = root.document;
    var VIEWPORT_CONTENT = 'width=device-width, initial-scale=1, viewport-fit=cover';
    var ZOOM_THRESHOLD = 1.01;

    // iOS 10–13 cannot decode WebP. Keep the full site accessible and avoid
    // changing account, embedded, deep-link, admin and unrelated WordPress pages.
    function offerSimpleLessons() {
        if (!root.navigator || !/\b(?:iPhone|iPad|iPod)\b.*\bOS 1[0-3]_/.test(root.navigator.userAgent) ||
            !doc.body || doc.body.classList.contains('logged-in') || root.self !== root.top) return;
        var loc = root.location;
        try {
            if (loc.search === '?ll_simple=0' || loc.hash === '#ll-standard') root.sessionStorage.setItem('llStandardView', '1');
            if (loc.search === '?ll_simple=1' || loc.hash === '#ll-simple') root.sessionStorage.removeItem('llStandardView');
            if (root.sessionStorage.getItem('llStandardView') === '1') return;
        } catch (ignore) {}
        if (doc.body.classList.contains('home')) {
            if (!loc.search && !loc.hash) root.llSimpleHome = true;
            return;
        }
        if (loc.search || loc.hash || !doc.querySelector(
            'main.ll-wordset-page--main, ' +
            'main.ll-vocab-lesson-page [data-ll-lesson-study-content] .ll-word-grid, ' +
            'main.ll-vocab-lesson-page .ll-vocab-lesson-grid-shell:not(.ll-vocab-lesson-grid-shell--prompt-cards):not(.ll-vocab-lesson-grid-shell--image-choice)'
        )) return;
        // A canonicalizer can discard a query on any site. Never keep trying.
        try {
            var key = 'llSimpleAttempt:' + loc.pathname;
            if (Date.now() - Number(root.sessionStorage.getItem(key)) < 15000) return;
            root.sessionStorage.setItem(key, String(Date.now()));
        } catch (unavailable) { return; }
        loc.replace(loc.href.replace(/[?#]+$/, '') + '?ll_simple=1');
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
