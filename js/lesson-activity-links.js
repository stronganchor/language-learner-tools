// Keep native navigation and keyboard behavior, including dynamically inserted cards.
(function () {
    'use strict';
    let pending, timeout;
    function clear() {
        window.clearTimeout(timeout);
        pending?.removeAttribute('aria-busy');
        pending = null;
    }
    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[data-ll-lesson-activity][href]');
        if (!link || link.target || link.hasAttribute('download') || link.origin !== location.origin) return;
        if (pending === link) {
            event.preventDefault();
            return;
        }
        clear();
        pending = link;
        link.setAttribute('aria-busy', 'true');
        timeout = window.setTimeout(clear, 10000);
    });
    window.addEventListener('pagehide', clear);
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape') clear();
    });
})();
