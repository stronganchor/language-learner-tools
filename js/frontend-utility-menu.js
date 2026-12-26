(function () {
    'use strict';

    function fitFamilyPanel(details) {
        if (!details.open) { return; }
        const panel = details.querySelector('.ll-account-menu__panel');
        panel.style.transform = '';
        const box = panel.getBoundingClientRect();
        const shift = Math.max(0, 8 - box.left) + Math.min(0, document.documentElement.clientWidth - 8 - box.right);
        if (shift) { panel.style.transform = 'translateX(' + shift + 'px)'; }
    }

    function initResponsiveAccount(menu) {
        const details = menu.querySelector('.ll-account-menu__details');
        const summary = details.querySelector('summary');
        const panel = details.querySelector('.ll-account-menu__panel');
        const familyMenu = menu.classList.contains('ll-account-menu--family');
        const wideClass = familyMenu ? 'is-wide' : 'is-inline';
        const identity = familyMenu && panel.querySelector('.ll-wordset-utility-bar__identity');
        const logout = identity && identity.querySelector('.ll-wordset-utility-bar__identity-logout');
        const header = menu.closest('.ll-tools-compact-site-header__inner');
        const container = header || menu.parentElement;
        const brand = header && header.querySelector('.ll-tools-compact-site-header__brand');
        const points = menu.querySelector('[data-family-points]');
        let frame = 0;

        function fitAccount() {
            frame = 0;
            if (!container.clientWidth || !menu.getClientRects().length) { return; }
            const wasInline = menu.classList.contains(wideClass);
            const wasOpen = details.open;
            const focus = document.activeElement;

            // Measure the real localized controls in their row before the next paint.
            if (!familyMenu) { details.open = true; }
            menu.classList.add(wideClass);
            if (logout && logout.parentElement !== menu) { menu.appendChild(logout); }
            const box = (familyMenu ? summary : panel).getBoundingClientRect();
            const logoutBox = logout ? logout.getBoundingClientRect() : box;
            const pointsBox = points && !points.hidden ? points.getBoundingClientRect() : box;
            const bounds = container.getBoundingClientRect();
            const style = window.getComputedStyle(container);
            const left = bounds.left + container.clientLeft + parseFloat(style.paddingLeft);
            const right = bounds.left + container.clientLeft + container.clientWidth - parseFloat(style.paddingRight);
            const brandBox = brand && brand.getBoundingClientRect();
            const rowLeft = Math.min(box.left, logoutBox.left, pointsBox.left);
            const rowRight = Math.max(box.right, logoutBox.right, pointsBox.right);
            const fits = rowLeft >= left - 0.5 && rowRight <= right + 0.5 &&
                rowRight - rowLeft <= menu.clientWidth + 0.5 &&
                (!brandBox || (box.top < brandBox.bottom && box.bottom > brandBox.top));

            menu.classList.toggle(wideClass, fits);
            // Keep the wide profile switcher closed until requested, with its original logout beside it.
            if (familyMenu) {
                if (!fits && logout) { identity.appendChild(logout); }
                if (logout && focus === logout && document.activeElement !== logout) {
                    (fits || details.open ? logout : summary).focus({ preventScroll: true });
                }
                fitFamilyPanel(details);
                return;
            }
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
            if (points) { observer.observe(points); }
            const language = header && header.querySelector('.ll-lang-switcher');
            if (language) { observer.observe(language); }
        }
        window.addEventListener('resize', scheduleFit);
        if (document.fonts) { document.fonts.ready.then(scheduleFit); }
        fitAccount();
    }

    const initializedAccounts = new WeakSet();
    function initAccountMenus() {
        document.querySelectorAll('.ll-account-menu--auto').forEach(function (menu) {
            if (initializedAccounts.has(menu)) return;
            initializedAccounts.add(menu);
            initResponsiveAccount(menu);
        });
    }
    window.LLToolsFrontendUtilityMenu = { initAccountMenus };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAccountMenus, { once: true });
    } else {
        initAccountMenus();
    }

    document.addEventListener('toggle', function (event) {
        if (event.target.matches('.ll-account-menu--family .ll-account-menu__details')) {
            fitFamilyPanel(event.target);
        }
    }, true);
    window.addEventListener('resize', function () {
        document.querySelectorAll('.ll-account-menu--family .ll-account-menu__details[open]').forEach(fitFamilyPanel);
    });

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
