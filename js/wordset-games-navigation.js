(function () {
    'use strict';

    const storageKey = 'll-tools-games-scroll-handoff';
    const maxAgeMs = 15000;
    let transition = null;

    function isPlainNavigation(event, link) {
        return !event.defaultPrevented && event.button === 0
            && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey
            && (!link.target || link.target.toLowerCase() === '_self')
            && !link.hasAttribute('download') && link.origin === window.location.origin;
    }

    function route(url) {
        return url.pathname + url.search;
    }

    function gameCards(root) {
        return Array.from(root.querySelectorAll(
            '[data-ll-wordset-games-catalog] [data-ll-wordset-game-card][data-game-slug], [data-ll-busy-pictures-card]'
        ));
    }

    function gameKey(card) {
        return card.dataset.gameSlug || 'busy-pictures';
    }

    function forgetScroll() {
        try { window.sessionStorage.removeItem(storageKey); } catch (_) { /* Navigation also works without storage. */ }
    }

    function saveScroll() {
        if (!transition || window.scrollY <= 0) return;
        const y = window.scrollY;
        // The live catalogue can add cards above this one. Keep a visible card at its original offset.
        const anchor = gameCards(transition.preview).find(card => {
            const bounds = card.getBoundingClientRect();
            return bounds.height > 0 && bounds.bottom > 0 && bounds.top < window.innerHeight;
        });
        try {
            window.sessionStorage.setItem(storageKey, JSON.stringify({
                destination: transition.destination,
                time: Date.now(),
                y,
                anchor: anchor ? gameKey(anchor) : '',
                offset: anchor ? anchor.getBoundingClientRect().top : 0
            }));
        } catch (_) { /* Navigation also works without storage. */ }
    }

    function restoreScroll(root) {
        if (!root) return;
        let saved;
        try {
            saved = JSON.parse(window.sessionStorage.getItem(storageKey));
        } catch (_) { /* Ignore invalid or unavailable storage. */ }
        forgetScroll();
        const navigationType = window.performance?.getEntriesByType?.('navigation')[0]?.type;
        const age = Date.now() - saved?.time;
        if (!saved || (navigationType && navigationType !== 'navigate') || saved.destination !== route(window.location)
            || !Number.isFinite(age) || age < 0 || age > maxAgeMs || !Number.isFinite(saved.y) || saved.y <= 0) return;

        const anchor = saved.anchor && Number.isFinite(saved.offset) && gameCards(root)
            .find(card => gameKey(card) === saved.anchor && card.getClientRects().length);
        const top = Math.max(0, anchor ? window.scrollY + anchor.getBoundingClientRect().top - saved.offset : saved.y);
        window.scrollTo({ top, left: 0, behavior: 'instant' });
        const applied = window.scrollY;
        if (applied + 1 < top && document.readyState === 'loading') {
            // The rest of the document may still be parsing. Leave any newer scroll gesture alone.
            document.addEventListener('DOMContentLoaded', () => {
                if (Math.abs(window.scrollY - applied) <= 1) window.scrollTo({ top, left: 0, behavior: 'instant' });
            }, { once: true });
        }
    }

    function clearTransition() {
        if (!transition) return;
        const { root, preview, link, x, y } = transition;
        transition = null;
        root.removeAttribute('data-ll-wordset-games-navigating');
        preview.remove();
        window.scrollTo({ left: x, top: y, behavior: 'instant' });
        link.focus({ preventScroll: true });
    }

    document.addEventListener('click', event => {
        const link = event.target.closest?.('a.ll-wordset-link-chip--games[href], a[data-ll-wordset-games-home][href]');
        if (!link || !isPlainNavigation(event, link)) return;
        if (link.hasAttribute('data-ll-wordset-games-home')) {
            if (!transition || !transition.preview.contains(link)) return;
            event.preventDefault();
            clearTransition();
            forgetScroll();
            // Replace the unfinished navigation, including in browsers where stop() leaves it pending.
            window.location.replace(link.href);
            return;
        }

        const destination = route(link);
        if (transition || destination === route(window.location) || link.hash) return;
        const root = link.closest('[data-ll-wordset-page]');
        const template = root?.querySelector('template[data-ll-wordset-games-transition-template]');
        const preview = template?.content.firstElementChild?.cloneNode(true);
        if (!preview) return;

        // Paint the destination shell while the browser loads the actual Games document.
        forgetScroll();
        transition = { root, preview, link, destination, x: window.scrollX, y: window.scrollY };
        root.append(preview);
        root.setAttribute('data-ll-wordset-games-navigating', '');
        window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
        preview.querySelector('[data-ll-wordset-games-page-title]')?.focus({ preventScroll: true });
        event.preventDefault();
        window.location.assign(link.href);
    });

    window.addEventListener('pagehide', saveScroll);
    window.addEventListener('pageshow', event => {
        if (event.persisted) clearTransition();
    });

    window.LLToolsGamesNavigation = { restoreScroll };
})();
