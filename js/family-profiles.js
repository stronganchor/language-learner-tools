(function () {
    'use strict';

    let pending = false;

    function menus() {
        return document.querySelectorAll('[data-family-menu]');
    }

    function addChild(menu, child) {
        const list = menu.querySelector('[data-family-children]');
        const template = menu.querySelector('[data-family-child-template]');
        if (!list || !template) { return; }
        const existing = Array.from(list.querySelectorAll('[data-family-child]'))
            .find(function (row) { return row.dataset.familyChild === String(child.id); });
        if (existing) { return existing; }
        const row = template.content.firstElementChild.cloneNode(true);
        row.dataset.familyChild = String(child.id);
        row.querySelector('.ll-family__child-name').textContent = child.name;
        const avatar = row.querySelector('.ll-family-avatar');
        if (child.avatarSymbol) { avatar.firstElementChild.textContent = child.avatarSymbol; }
        if (child.avatarUrl) {
            const image = document.createElement('img');
            image.alt = '';
            image.width = image.height = 40;
            image.src = child.avatarUrl;
            avatar.appendChild(image);
        }
        list.appendChild(row);
        list.hidden = false;
        return row;
    }

    function setBusy(busy) {
        pending = busy;
        menus().forEach(function (menu) {
            menu.setAttribute('aria-busy', String(busy));
            menu.querySelectorAll('button').forEach(function (button) { button.disabled = busy; });
        });
    }

    async function saveCurrentProfileProgress() {
        const tracker = window.LLFlashcards?.ProgressTracker;
        if (typeof tracker?.flush !== 'function') { return; }
        let timeout;
        try {
            // The tracker journals outstanding attempts under this user's ID.
            await Promise.race([
                tracker.flush({ waitForInFlight: true }),
                new Promise(resolve => { timeout = window.setTimeout(resolve, 900); })
            ]);
        } catch (_) {
            // A slow progress request should not prevent a profile switch.
        } finally {
            window.clearTimeout(timeout);
        }
    }

    async function submitAction(menu, action, fields, form) {
        if (pending) { return; }
        const status = menu.querySelector('[data-family-status]');
        const params = new URLSearchParams(fields);
        params.set('action', action);
        params.set('_ajax_nonce', menu.dataset.nonce);
        params.set('redirect_to', window.location.href);
        menu.querySelectorAll(':scope > input[type="hidden"]').forEach(function (input) {
            params.set(input.name, input.value);
        });
        status.textContent = '';
        status.classList.remove('is-error');
        setBusy(true);
        let navigating = false;
        let focusTarget;
        try {
            if (action === 'll_tools_family_switch_to_child' || action === 'll_tools_family_switch_to_parent') {
                await saveCurrentProfileProgress();
            }
            const response = await fetch(menu.dataset.endpoint, {
                method: 'POST', credentials: 'same-origin', body: params
            });
            let result;
            try { result = await response.json(); } catch (_) { /* Use the localized fallback below. */ }
            if (!response.ok || !result || !result.success) {
                if (result && result.data && result.data.code === 'pin_required') {
                    // A parent can enable a PIN on another device while this child's menu is open.
                    const disclosure = menu.querySelector('[data-family-return-with-pin]');
                    menu.querySelector('[data-family-return]').hidden = true;
                    disclosure.hidden = false;
                    disclosure.open = true;
                    focusTarget = disclosure.querySelector('input[name="pin"]');
                }
                throw new Error(result && result.data && result.data.message || menu.dataset.error);
            }
            const data = result.data;
            if (action === 'll_tools_family_create_child') {
                menus().forEach(function (other) {
                    const row = addChild(other, data.child);
                    if (menu === other) { focusTarget = row; }
                });
                status.textContent = menu.dataset.added;
            } else if (action === 'll_tools_family_set_switch_pin') {
                menus().forEach(function (other) {
                    const clear = other.querySelector('[data-family-clear-pin]');
                    if (clear) { clear.hidden = !data.requiresPin; }
                });
                status.textContent = data.requiresPin ? menu.dataset.saved : menu.dataset.removed;
            } else {
                const target = new URL(data.redirectUrl, window.location.href);
                if (target.origin !== window.location.origin) { throw new Error(menu.dataset.error); }
                // A hash-only navigation would keep rendering the old account.
                if (target.pathname === location.pathname && target.search === location.search) {
                    window.location.reload();
                } else {
                    window.location.replace(target.href);
                }
                navigating = true;
            }
            if (form) {
                form.reset();
                const disclosure = form.closest('details');
                disclosure.open = false;
                focusTarget = focusTarget || disclosure.querySelector('summary');
            }
        } catch (error) {
            status.classList.add('is-error');
            status.textContent = error instanceof TypeError ? menu.dataset.error : (error.message || menu.dataset.error);
            const pin = form && form.querySelector('input[name="pin"]');
            if (pin) { pin.select(); }
        } finally {
            if (!navigating) { setBusy(false); }
            if (focusTarget) { focusTarget.focus(); }
        }
    }

    document.addEventListener('submit', function (event) {
        const form = event.target.closest('[data-family-form]');
        if (!form) { return; }
        event.preventDefault();
        const menu = form.closest('[data-family-menu]');
        const actions = {
            create: 'll_tools_family_create_child',
            pin: 'll_tools_family_set_switch_pin',
            return: 'll_tools_family_switch_to_parent'
        };
        submitAction(menu, actions[form.dataset.familyForm], new FormData(form), form);
    });

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-family-child], [data-family-clear-pin], [data-family-return]');
        if (!button) { return; }
        const menu = button.closest('[data-family-menu]');
        if (button.hasAttribute('data-family-child')) {
            submitAction(menu, 'll_tools_family_switch_to_child', { child_id: button.dataset.familyChild });
        } else if (button.hasAttribute('data-family-return')) {
            submitAction(menu, 'll_tools_family_switch_to_parent', {});
        } else {
            submitAction(menu, 'll_tools_family_set_switch_pin', { pin: '' }, button.form);
        }
    });

    document.addEventListener('toggle', function (event) {
        const details = event.target;
        if (details.open || !details.matches('details') || !details.closest('.ll-account-menu--family')) { return; }
        details.querySelectorAll('input[name="pin"]').forEach(function (input) { input.value = ''; });
    }, true);

    document.addEventListener('error', function (event) {
        if (event.target.matches && event.target.matches('.ll-family-avatar img')) { event.target.hidden = true; }
    }, true);

    window.addEventListener('pageshow', function (event) {
        if (event.persisted && menus().length) { window.location.reload(); }
    });
})();
