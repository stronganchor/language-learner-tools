(function () {
    'use strict';

    function initResponsiveAccount(menu) {
        const details = menu.querySelector('.ll-account-menu__details');
        const summary = details.querySelector('summary');
        const panel = details.querySelector('.ll-account-menu__panel');
        const header = menu.closest('.ll-tools-compact-site-header__inner');
        const container = header || menu.parentElement;
        const brand = header && header.querySelector('.ll-tools-compact-site-header__brand');
        let frame = 0;

        function fitAccount() {
            frame = 0;
            if (!container.clientWidth || !menu.getClientRects().length) { return; }
            const wasInline = menu.classList.contains('is-inline');
            const wasOpen = details.open;
            const focus = document.activeElement;

            // Measure the real localized controls in their row before the next paint.
            details.open = true;
            menu.classList.add('is-inline');
            const box = panel.getBoundingClientRect();
            const bounds = container.getBoundingClientRect();
            const style = window.getComputedStyle(container);
            const left = bounds.left + container.clientLeft + parseFloat(style.paddingLeft);
            const right = bounds.left + container.clientLeft + container.clientWidth - parseFloat(style.paddingRight);
            const brandBox = brand && brand.getBoundingClientRect();
            const fits = box.left >= left - 0.5 && box.right <= right + 0.5 &&
                box.width <= menu.clientWidth + 0.5 &&
                (!brandBox || (box.top < brandBox.bottom && box.bottom > brandBox.top));

            menu.classList.toggle('is-inline', fits);
            details.open = fits || (wasInline ? panel.contains(focus) : wasOpen);
            if (focus === summary) {
                const target = fits ? panel.querySelector('a') : summary;
                if (target && target !== document.activeElement) { target.focus({ preventScroll: true }); }
            }
        }

        function scheduleFit() {
            if (!frame) { frame = window.requestAnimationFrame(fitAccount); }
        }

        if (typeof window.ResizeObserver === 'function') {
            const observer = new ResizeObserver(scheduleFit);
            observer.observe(container);
            if (brand) { observer.observe(brand); }
            const language = header && header.querySelector('.ll-lang-switcher');
            if (language) { observer.observe(language); }
        }
        window.addEventListener('resize', scheduleFit);
        if (document.fonts) { document.fonts.ready.then(scheduleFit); }
        fitAccount();
    }

    function initAccountMenus() {
        document.querySelectorAll('.ll-account-menu--auto').forEach(initResponsiveAccount);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAccountMenus, { once: true });
    } else {
        initAccountMenus();
    }

    function isModifiedClick(event) {
        return !!(
            event.metaKey ||
            event.ctrlKey ||
            event.shiftKey ||
            event.altKey ||
            event.button !== 0
        );
    }

    document.addEventListener('click', function (event) {
        if (!event || !event.target || !event.target.closest) {
            return;
        }

        var link = event.target.closest('a[data-ll-force-hard-nav="1"]');
        if (!link) {
            return;
        }

        if (isModifiedClick(event)) {
            return;
        }

        var href = (link.getAttribute('href') || '').trim();
        if (!href) {
            return;
        }

        var target = (link.getAttribute('target') || '').trim().toLowerCase();
        if (target && target !== '_self' && target !== '_top') {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        window.location.assign(href);
    }, true);

    document.addEventListener('click', function (event) {
        document.querySelectorAll('.ll-account-menu__details[open]').forEach(function (details) {
            if (!details.closest('.ll-account-menu.is-inline') && !details.contains(event.target)) {
                details.open = false;
            }
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !event.target.closest) {
            return;
        }
        const details = event.target.closest('.ll-account-menu__details[open]');
        if (details && !details.closest('.ll-account-menu.is-inline')) {
            details.open = false;
            details.querySelector('summary').focus();
        }
    });
})();
