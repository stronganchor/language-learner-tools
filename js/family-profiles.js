(function () {
    'use strict';

    let pending = false;
    const avatarAction = 'll_tools_family_change_avatar';
    const childAvatarAction = 'll_tools_family_set_child_avatar';
    const avatarForms = '[data-family-form="avatar"]';
    const childSettings = '[data-family-child-settings]';
    const settingActions = {
        display_name: 'll_tools_family_set_child_display_name',
        birth_year: 'll_tools_family_set_child_birth_year',
    };

    function menus() {
        return document.querySelectorAll('[data-family-menu]');
    }

    function updatePicture(symbol, picture, size) {
        symbol.textContent = picture.url ? '' : (picture.symbol || '');
        let image = symbol.parentElement.querySelector(':scope > img');
        if (!picture.url) {
            if (image) { image.remove(); }
            return;
        }
        if (!image) {
            image = document.createElement('img');
            image.alt = '';
            image.width = image.height = size;
            image.decoding = 'async';
            if (size === 44) { image.loading = 'lazy'; }
            symbol.after(image);
        }
        image.style.setProperty('--ll-family-photo-left', picture.crop?.[0] ?? '');
        image.style.setProperty('--ll-family-photo-top', picture.crop?.[1] ?? '');
        image.style.setProperty('--ll-family-photo-size', picture.crop?.[2] ?? '');
        if (image.getAttribute('src') !== picture.url) {
            image.hidden = false;
            image.src = picture.url;
        }
    }

    function syncAvatarChoices(form, choices) {
        const fieldset = form.querySelector('fieldset');
        const template = form.querySelector('[data-family-avatar-choice-template]')?.content.firstElementChild
            || fieldset.querySelector('label');
        const existing = new Map(Array.from(fieldset.querySelectorAll('input'), input => [input.value, input.closest('label')]));
        choices.forEach(function (choice, index) {
            const row = existing.get(choice.value) || template.cloneNode(true);
            existing.delete(choice.value);
            const input = row.querySelector('input');
            input.value = choice.value;
            input.defaultChecked = input.checked = choice.selected;
            input.disabled = !choice.available;
            input.setAttribute('aria-label', choice.label);
            row.title = choice.label;
            updatePicture(row.querySelector('[data-family-choice-symbol]'), choice, 44);
            const position = fieldset.children[index] || null;
            if (position !== row) { fieldset.insertBefore(row, position); }
        });
        existing.forEach(row => row.remove());
        setAvatarRetry(form, '');
    }

    function applyAvatarResponse(form, data) {
        const userId = form.dataset.familyAvatarUser;
        if (Array.isArray(data.choices)) {
            document.querySelectorAll(avatarForms).forEach(function (other) {
                if (other.dataset.familyAvatarUser === userId) { syncAvatarChoices(other, data.choices); }
            });
        }
        if (data.avatar) {
            document.querySelectorAll('[data-family-avatar]').forEach(function (node) {
                if (node.dataset.familyAvatar === userId) {
                    updatePicture(node.querySelector('[data-family-avatar-symbol]'), data.avatar, 40);
                }
            });
        }
    }

    function setAvatarRetry(form, value) {
        const retry = form.querySelector('[data-family-avatar-retry]');
        retry.value = value;
        retry.hidden = !value;
    }

    function setSavedValue(input, value) {
        input.defaultValue = input.value = value ?? '';
    }

    function applyChildName(row, name, initial) {
        row.querySelector('.ll-family__child-name').textContent = name;
        const badge = row.querySelector('[data-family-initial]');
        if (badge) { badge.textContent = initial || ''; }
        const gear = row.querySelector('[data-family-child-settings-label]');
        if (gear) { gear.setAttribute('aria-label', name + ' · ' + gear.dataset.familyChildSettingsLabel); }
    }

    function applyChildSetting(data, field) {
        for (const settings of document.querySelectorAll(childSettings)) {
            if (settings.dataset.familyChildSettings !== String(data.childId)) { continue; }
            const input = settings.querySelector('[data-family-form="child-settings"]').elements.namedItem(field);
            if (field === 'display_name') {
                applyChildName(settings.parentElement, data.name, data.initial);
                setSavedValue(input, data.name);
            } else {
                setSavedValue(input, data.birthYear);
            }
        }
    }

    function addChild(menu, child) {
        const list = menu.querySelector('[data-family-children]');
        const template = menu.querySelector('[data-family-child-template]');
        if (!list || !template) { return; }
        const existing = Array.from(list.querySelectorAll('[data-family-child]'))
            .find(function (row) { return row.dataset.familyChild === String(child.id); });
        if (existing) { return existing; }
        const row = template.content.firstElementChild.cloneNode(true);
        const button = row.querySelector('[data-family-child]');
        button.dataset.familyChild = String(child.id);
        const avatar = row.querySelector('.ll-family-avatar');
        avatar.dataset.familyAvatar = String(child.id);
        avatar.dataset.familyPointsBadge = String(child.id);
        applyChildName(row, child.name, child.initial);
        updatePicture(avatar.querySelector('[data-family-avatar-symbol]'), { url: child.avatarUrl, symbol: child.avatarSymbol, crop: child.avatarCrop }, 40);
        const settings = row.querySelector(childSettings);
        settings.dataset.familyChildSettings = String(child.id);
        const fields = settings.querySelector('[data-family-form="child-settings"]').elements;
        setSavedValue(fields.display_name, child.name);
        setSavedValue(fields.birth_year, child.birthYear);
        settings.querySelector(avatarForms).dataset.familyAvatarUser = String(child.id);
        list.appendChild(row);
        list.hidden = false;
        return button;
    }

    function setBusy(busy) {
        pending = busy;
        menus().forEach(function (menu) {
            menu.setAttribute('aria-busy', String(busy));
            if (busy) {
                menu.querySelectorAll('button:enabled, select:enabled, [data-family-form="avatar"] fieldset:enabled').forEach(function (control) {
                    control.disabled = true;
                    control.dataset.familyBusy = '';
                });
                menu.querySelectorAll('[data-family-form="child-settings"] input:not([readonly])').forEach(function (input) {
                    input.readOnly = true;
                    input.dataset.familyReadonly = '';
                });
            } else {
                menu.querySelectorAll('[data-family-busy]').forEach(function (control) {
                    control.disabled = false;
                    delete control.dataset.familyBusy;
                });
                menu.querySelectorAll('[data-family-readonly]').forEach(function (input) {
                    input.readOnly = false;
                    delete input.dataset.familyReadonly;
                });
            }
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

    async function requestAction(menu, action, fields) {
        const params = new URLSearchParams(fields);
        params.set('action', action);
        params.set('_ajax_nonce', menu.dataset.nonce);
        if (action !== avatarAction) { params.set('redirect_to', window.location.href); }
        menu.querySelectorAll(':scope > input[type="hidden"]').forEach(function (input) {
            params.set(input.name, input.value);
        });
        const response = await fetch(menu.dataset.endpoint, { method: 'POST', credentials: 'same-origin', body: params });
        let result;
        try { result = await response.json(); } catch (_) { /* Use the localized fallback below. */ }
        return { response, result };
    }

    async function loadChildPictures(form) {
        if (form.hasAttribute('data-family-child-avatar-loading')) { return; }
        const menu = form.closest('[data-family-menu]');
        const fieldset = form.querySelector('fieldset');
        const status = form.querySelector('[data-family-child-avatar-status]');
        const retry = form.querySelector('[data-family-child-avatar-load]');
        form.dataset.familyChildAvatarLoading = '';
        fieldset.disabled = true;
        retry.hidden = true;
        status.classList.remove('is-error');
        status.textContent = menu.dataset.avatarLoading;
        try {
            const { response, result } = await requestAction(menu, 'll_tools_family_get_child_avatar_settings', {
                child_id: form.dataset.familyAvatarUser,
            });
            if (!response.ok || !result?.success) { throw new Error(result?.data?.message || menu.dataset.error); }
            applyAvatarResponse(form, result.data);
            status.textContent = '';
        } catch (error) {
            status.classList.add('is-error');
            status.textContent = error instanceof TypeError ? menu.dataset.error : (error.message || menu.dataset.error);
            retry.hidden = false;
        } finally {
            delete form.dataset.familyChildAvatarLoading;
            fieldset.disabled = pending;
            if (pending) { fieldset.dataset.familyBusy = ''; }
        }
    }

    async function submitAction(menu, action, fields, form) {
        if (pending) { return; }
        const changingAvatar = action === avatarAction || action === childAvatarAction;
        const previousAvatar = changingAvatar && Array.from(form.querySelectorAll('input[name="avatar"]'))
            .find(input => input.defaultChecked)?.value;
        const changingSetting = form?.matches('[data-family-form="child-settings"] input');
        const switchingProfile = action === 'll_tools_family_switch_to_child' || action === 'll_tools_family_switch_to_parent';
        const inlineEdit = changingAvatar || changingSetting;
        const hadPickerFocus = inlineEdit && form.contains(document.activeElement);
        const status = form?.closest(childSettings)?.querySelector('[data-family-child-status]') || menu.querySelector('[data-family-status]');
        status.textContent = inlineEdit ? (menu.dataset.settingsSaving || '') : '';
        status.classList.remove('is-error');
        setBusy(true);
        if (switchingProfile) { document.documentElement.dataset.llFamilySwitching = ''; }
        let navigating = false;
        let focusTarget;
        let retryable = true;
        try {
            if (switchingProfile) {
                await saveCurrentProfileProgress();
            }
            const { response, result } = await requestAction(menu, action, fields);
            retryable = ![400, 401, 403, 404].includes(response.status);
            if (changingAvatar && result?.data) { applyAvatarResponse(form, result.data); }
            if (!response.ok || !result || !result.success) {
                const childSessionEnded = response.status === 400 && result === 0; // WordPress guest AJAX response.
                if (action === 'll_tools_family_switch_to_parent' && (childSessionEnded || result?.data?.code === 'invalid_session')) {
                    // A suspended tab may outlive its nonce or belong to a different signed-in profile now.
                    navigating = true;
                    window.location.reload();
                    return;
                }
                if (result && result.data && result.data.code === 'pin_required') {
                    // A parent can enable a PIN on another device while this child's menu is open.
                    const disclosure = menu.querySelector('[data-family-return-with-pin]');
                    menu.querySelector('[data-family-return]').hidden = true;
                    disclosure.hidden = false;
                    disclosure.open = true;
                    focusTarget = disclosure.querySelector('input[name="pin"]');
                } else if (action === 'll_tools_family_switch_to_parent' && result?.data?.code === 'switch_unavailable') {
                    // The parent's session can end while the child has this page open.
                    menus().forEach(other => {
                        const signIn = other.querySelector('[data-family-parent-signin]');
                        if (!signIn) { return; }
                        other.querySelector('[data-family-form="return"]')?.reset();
                        other.querySelectorAll('[data-family-return], [data-family-return-with-pin]').forEach(control => { control.hidden = true; });
                        signIn.hidden = false;
                        if (other === menu) { focusTarget = signIn; }
                    });
                }
                throw new Error(result && result.data && result.data.message || menu.dataset.error);
            }
            const data = result.data;
            if (changingAvatar) {
                status.textContent = menu.dataset.avatarSaved;
                focusTarget = form.querySelector('input:checked');
                if (focusTarget?.value === fields.avatar && focusTarget.value !== previousAvatar) {
                    const feedback = window.LLToolsChildFeedback;
                    feedback?.play('avatar');
                    if (feedback?.motionAllowed()) {
                        focusTarget.nextElementSibling?.animate([
                            { transform: 'scale(.92)', boxShadow: '0 0 0 0 rgb(31 107 92 / 45%)' },
                            { transform: 'scale(1.09)', offset: .42 },
                            { transform: 'scale(1)', boxShadow: '0 0 0 8px rgb(31 107 92 / 0%)' },
                        ], { duration: 430, easing: 'ease-out' });
                    }
                }
            } else if (changingSetting) {
                applyChildSetting(data, form.name);
                status.textContent = menu.dataset.settingsSaved;
                focusTarget = form;
            } else if (action === 'll_tools_family_create_child') {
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
            if (form && !inlineEdit) {
                form.reset();
                const disclosure = form.closest('details');
                disclosure.open = false;
                focusTarget = focusTarget || disclosure.querySelector('summary');
            }
        } catch (error) {
            status.classList.add('is-error');
            status.textContent = error instanceof TypeError ? menu.dataset.error : (error.message || menu.dataset.error);
            if (changingAvatar) {
                // Keep the saved choice checked. A temporary failure may be retried with the original choice.
                const radios = Array.from(form.querySelectorAll('input[name="avatar"]'));
                radios.forEach(input => { input.checked = input.defaultChecked; });
                const canRetry = retryable && radios.some(input => input.value === fields.avatar && !input.disabled && !input.checked);
                setAvatarRetry(form, canRetry ? fields.avatar : '');
                focusTarget = canRetry ? form.querySelector('[data-family-avatar-retry]') :
                    radios.find(input => input.checked && !input.disabled) || radios.find(input => !input.disabled) ||
                    form.closest('details').querySelector('summary');
            }
            if (changingSetting) {
                form.value = form.defaultValue;
                focusTarget = form;
            }
            const pin = form && form.querySelector('input[name="pin"]');
            if (pin) { pin.select(); }
        } finally {
            if (!navigating) {
                setBusy(false);
                if (switchingProfile) {
                    delete document.documentElement.dataset.llFamilySwitching;
                    document.dispatchEvent(new Event('lltools:family-switch-failed'));
                }
            }
            const restoreFocus = !inlineEdit || (hadPickerFocus && !form.closest('details:not([open])') && focusTarget?.getClientRects().length &&
                (document.activeElement === document.body || form.contains(document.activeElement)));
            if (focusTarget && restoreFocus) { focusTarget.focus(); }
        }
    }

    function saveChildField(input) {
        const action = settingActions[input.name];
        if (!action || input.value === input.defaultValue || !input.reportValidity()) { return; }
        submitAction(input.closest('[data-family-menu]'), action, {
            child_id: input.closest(childSettings).dataset.familyChildSettings,
            [input.name]: input.value,
        }, input);
    }

    function chooseAvatar(form, value) {
        const settings = form.closest(childSettings);
        const fields = { avatar: value };
        if (settings) { fields.child_id = settings.dataset.familyChildSettings; }
        submitAction(form.closest('[data-family-menu]'), settings ? childAvatarAction : avatarAction, fields, form);
    }

    document.addEventListener('change', function (event) {
        const input = event.target;
        if (input.form?.matches('[data-family-form="child-settings"]')) {
            saveChildField(input);
            return;
        }
        if (!input.matches('input[name="avatar"]:checked') || !input.form?.matches(avatarForms)) { return; }
        chooseAvatar(input.form, input.value);
    });

    document.addEventListener('submit', function (event) {
        const form = event.target.closest('[data-family-form]');
        if (!form) { return; }
        event.preventDefault();
        const menu = form.closest('[data-family-menu]');
        if (form.matches(avatarForms)) {
            const retry = form.querySelector('[data-family-avatar-retry]');
            if (retry.value) { chooseAvatar(form, retry.value); }
            return;
        }
        if (form.matches('[data-family-form="child-settings"]')) {
            if (form.contains(document.activeElement)) { saveChildField(document.activeElement); }
            return;
        }
        const actions = {
            create: 'll_tools_family_create_child',
            pin: 'll_tools_family_set_switch_pin',
            return: 'll_tools_family_switch_to_parent'
        };
        submitAction(menu, actions[form.dataset.familyForm], new FormData(form), form);
    });

    document.addEventListener('click', function (event) {
        const load = event.target.closest('[data-family-child-avatar-load]');
        if (load) { loadChildPictures(load.form); return; }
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
        if (details.open && details.matches('[data-family-child-avatar-picker]')) {
            loadChildPictures(details.querySelector(avatarForms));
        }
        if (details.open || !details.matches('details') || !details.closest('.ll-account-menu--family')) { return; }
        details.querySelectorAll('input[name="pin"]').forEach(function (input) { input.value = ''; });
    }, true);

    document.addEventListener('error', function (event) {
        if (event.target.matches?.('.ll-family-photo-frame > img')) { event.target.hidden = true; }
    }, true);

    window.addEventListener('pageshow', function (event) {
        if (event.persisted && menus().length) { window.location.reload(); }
    });
})();
