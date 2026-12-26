(function () {
    var dropdownResizeFrame = 0;
    var dropdownViewportGutter = 12;
    var dropdownMinimumHeight = 160;

    function getSwitcher(element) {
        return element ? element.closest('[data-ll-language-switcher]') : null;
    }

    function getModal(switcher) {
        return switcher ? switcher.querySelector('[data-ll-language-switcher-modal]') : null;
    }

    function setFloatingListHeight(list) {
        var viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        if (!list || viewportHeight <= 0) {
            return;
        }

        var rect = list.getBoundingClientRect();
        var availableHeight = Math.floor(viewportHeight - rect.top - dropdownViewportGutter);
        if (availableHeight > 0) {
            list.style.setProperty(
                '--ll-lang-switcher-dropdown-max-height',
                Math.max(dropdownMinimumHeight, availableHeight) + 'px'
            );
        }
    }

    function setExpanded(switcher, expanded) {
        var trigger = switcher ? switcher.querySelector('[data-ll-language-switcher-open]') : null;
        if (trigger) {
            trigger.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }
    }

    function updateDropdownLayout(switcher) {
        var details = switcher.querySelector('.ll-lang-switcher__details');
        var list = switcher.querySelector('.ll-lang-switcher__list');
        if (!details || !list) {
            return;
        }
        if (!details.open) {
            list.style.removeProperty('--ll-lang-switcher-dropdown-max-height');
            list.style.removeProperty('--ll-lang-switcher-header-end');
            return;
        }
        setFloatingListHeight(list);

        // In the mobile header, the list is positioned against the whole row, including the account controls.
        var header = list.offsetParent;
        var trigger = details.querySelector('summary');
        if (!trigger || !header || !header.classList.contains('ll-tools-compact-site-header__inner')) {
            list.style.removeProperty('--ll-lang-switcher-header-end');
            return;
        }
        var left = header.getBoundingClientRect().left + header.clientLeft;
        var triggerBox = trigger.getBoundingClientRect();
        var offset = window.getComputedStyle(list).direction === 'rtl'
            ? triggerBox.left - left
            : left + header.clientWidth - triggerBox.right;
        var limit = header.clientWidth - list.getBoundingClientRect().width;
        list.style.setProperty('--ll-lang-switcher-header-end', Math.max(0, Math.min(offset, limit)) + 'px');
    }

    function updateOpenDropdownLayouts() {
        document.querySelectorAll('[data-ll-language-switcher]').forEach(function (switcher) {
            updateDropdownLayout(switcher);
        });
    }

    function scheduleOpenDropdownLayout() {
        if (dropdownResizeFrame) {
            return;
        }

        dropdownResizeFrame = window.requestAnimationFrame(function () {
            dropdownResizeFrame = 0;
            updateOpenDropdownLayouts();
        });
    }

    function openModal(trigger) {
        var switcher = getSwitcher(trigger);
        var modal = getModal(switcher);
        if (!switcher || !modal) {
            return;
        }

        switcher.llLanguageSwitcherReturnFocus = trigger;
        modal.hidden = false;
        document.documentElement.classList.add('ll-lang-switcher-modal-open');
        setExpanded(switcher, true);

        var focusTarget = modal.querySelector('[aria-current="true"], a, button');
        if (focusTarget && typeof focusTarget.focus === 'function') {
            focusTarget.focus();
        }
    }

    function closeModal(switcher) {
        var modal = getModal(switcher);
        if (!switcher || !modal || modal.hidden) {
            return;
        }

        modal.hidden = true;
        setExpanded(switcher, false);
        collapseSecondaryBucket(switcher);

        if (!document.querySelector('[data-ll-language-switcher-modal]:not([hidden])')) {
            document.documentElement.classList.remove('ll-lang-switcher-modal-open');
        }

        var returnFocus = switcher.llLanguageSwitcherReturnFocus;
        if (returnFocus && typeof returnFocus.focus === 'function') {
            returnFocus.focus();
        }
    }

    function collapseSecondaryBucket(switcher) {
        if (!switcher) {
            return;
        }

        switcher.classList.remove('ll-lang-switcher--secondary-expanded');
        switcher.querySelectorAll('[data-ll-language-switcher-more]').forEach(function (button) {
            button.setAttribute('aria-expanded', 'false');
        });
    }

    function expandSecondaryBucket(button) {
        var switcher = getSwitcher(button);
        if (!switcher) {
            return;
        }

        switcher.classList.add('ll-lang-switcher--secondary-expanded');
        button.setAttribute('aria-expanded', 'true');
        scheduleOpenDropdownLayout();

        var firstSecondary = switcher.querySelector('.ll-lang-switcher__secondary-locale .ll-lang-link, .ll-lang-switcher__secondary-locale .ll-lang-current');
        if (firstSecondary && typeof firstSecondary.focus === 'function') {
            firstSecondary.focus();
        }
    }

    function closeDropdown(switcher) {
        var details = switcher ? switcher.querySelector('.ll-lang-switcher__details') : null;
        var list = switcher ? switcher.querySelector('.ll-lang-switcher__list') : null;
        if (details && details.hasAttribute('open')) {
            details.removeAttribute('open');
        }
        if (list) {
            list.style.removeProperty('--ll-lang-switcher-dropdown-max-height');
        }
        collapseSecondaryBucket(switcher);
    }

    document.addEventListener('click', function (event) {
        if (!event.target || typeof event.target.closest !== 'function') {
            return;
        }

        var activeSwitcher = getSwitcher(event.target);
        document.querySelectorAll('[data-ll-language-switcher]').forEach(function (switcher) {
            if (switcher !== activeSwitcher) {
                closeDropdown(switcher);
            }
        });

        var openTrigger = event.target.closest('[data-ll-language-switcher-open]');
        if (openTrigger) {
            event.preventDefault();
            openModal(openTrigger);
            return;
        }

        var closeTrigger = event.target.closest('[data-ll-language-switcher-close]');
        if (closeTrigger) {
            event.preventDefault();
            closeModal(getSwitcher(closeTrigger));
            return;
        }

        var moreTrigger = event.target.closest('[data-ll-language-switcher-more]');
        if (moreTrigger) {
            event.preventDefault();
            expandSecondaryBucket(moreTrigger);
            return;
        }

        if (event.target.closest('.ll-lang-switcher__details > .ll-lang-switcher__summary')) {
            scheduleOpenDropdownLayout();
        }
    });

    document.addEventListener('toggle', function (event) {
        if (
            !event.target
            || !event.target.classList
            || !event.target.classList.contains('ll-lang-switcher__details')
        ) {
            return;
        }

        if (!event.target.hasAttribute('open')) {
            collapseSecondaryBucket(getSwitcher(event.target));
        }

        scheduleOpenDropdownLayout();
    }, true);

    window.addEventListener('resize', scheduleOpenDropdownLayout);
    window.addEventListener('orientationchange', scheduleOpenDropdownLayout);

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            if (
                (event.key === 'Enter' || event.key === ' ')
                && event.target
                && event.target.closest
                && event.target.closest('.ll-lang-switcher__details > .ll-lang-switcher__summary')
            ) {
                scheduleOpenDropdownLayout();
            }
            return;
        }

        document.querySelectorAll('[data-ll-language-switcher-modal]:not([hidden])').forEach(function (modal) {
            closeModal(getSwitcher(modal));
        });
        document.querySelectorAll('[data-ll-language-switcher]').forEach(function (switcher) {
            closeDropdown(switcher);
        });
    });
}());
