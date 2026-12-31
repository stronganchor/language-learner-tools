(function ($) {
    'use strict';

    const cfg = window.llToolsVocabLessonData || {};
    const ajaxUrl = (cfg.ajaxUrl || '').toString();
    const gridCfg = (cfg.grid && typeof cfg.grid === 'object') ? cfg.grid : cfg;
    const gridAction = (gridCfg.action || cfg.action || 'll_tools_get_vocab_lesson_grid').toString();
    const gridRequestTimeoutMs = Math.max(
        5000,
        Math.min(60000, parseInt(gridCfg.requestTimeoutMs, 10) || 20000)
    );
    const gridPreparationTimeoutMs = Math.max(
        100,
        Math.min(600000, parseInt(gridCfg.preparationTimeoutMs, 10) || 120000)
    );
    const gridNoProgressTimeoutMs = Math.max(
        100,
        Math.min(gridPreparationTimeoutMs, parseInt(gridCfg.noProgressTimeoutMs, 10) || 30000)
    );
    const gridI18n = (gridCfg.i18n && typeof gridCfg.i18n === 'object')
        ? gridCfg.i18n
        : ((cfg.i18n && typeof cfg.i18n === 'object') ? cfg.i18n : {});
    const titleCfg = (cfg.titleEditor && typeof cfg.titleEditor === 'object') ? cfg.titleEditor : {};
    const titleI18n = (titleCfg.i18n && typeof titleCfg.i18n === 'object') ? titleCfg.i18n : {};
    const titleRequestTimeoutMs = Math.max(
        100,
        Math.min(60000, parseInt(titleCfg.requestTimeoutMs, 10) || 20000)
    );
    const categorySettingsCfg = (cfg.categorySettings && typeof cfg.categorySettings === 'object') ? cfg.categorySettings : {};
    const categorySettingsAction = (categorySettingsCfg.action || 'll_tools_save_vocab_lesson_category_settings').toString();
    const categorySettingsI18n = (categorySettingsCfg.i18n && typeof categorySettingsCfg.i18n === 'object') ? categorySettingsCfg.i18n : {};
    const categorySettingsRequestTimeoutMs = Math.max(
        100,
        Math.min(60000, parseInt(categorySettingsCfg.requestTimeoutMs, 10) || 20000)
    );
    const categorySettingsFenceRetryLimit = 3;

    const activityCfg = cfg.activity || {};

    // The first response may be a skeleton or just the first page of cards.
    // Later appends must not pull the reader back to an already revealed word.
    let linkedWord = null;
    function revealLinkedWord() {
        const match = /^#word-([1-9][0-9]*)$/.exec(window.location.hash);
        const card = match && document.querySelector(
            '.ll-vocab-lesson-page [data-ll-word-grid] > .word-item[data-word-id="' + match[1] + '"]' +
            ':not([data-ll-word-presentation-hidden]):not(.ll-word-item--draft):not([hidden])'
        );
        if (card === linkedWord) { return; }
        if (linkedWord) { linkedWord.classList.remove('ll-lesson-word-target'); }
        linkedWord = card;
        if (!card) { return; }

        card.classList.add('ll-lesson-word-target');
        window.requestAnimationFrame(function () {
            if (card !== linkedWord || !card.isConnected || card.closest('[hidden]')) { return; }
            if (!card.hasAttribute('tabindex')) { card.tabIndex = -1; }
            card.focus({ preventScroll: true });
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            card.scrollIntoView({ block: 'center', inline: 'nearest', behavior: reducedMotion ? 'instant' : 'smooth' });
        });
    }

    async function copyLessonWordLink(event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button > 0) { return; }
        event.preventDefault();
        const link = this;
        try {
            await navigator.clipboard.writeText(link.href);
        } catch (_) {
            // A browser can deny clipboard access, including inside a webview.
            window.prompt(link.title, link.href);
            return;
        }
        const $status = $('[data-ll-word-link-status]');
        $status.text(getGridMessage('linkCopied', 'Copied'));
        $(link).addClass('is-copied');
        window.clearTimeout($(link).data('llCopyTimer'));
        $(link).data('llCopyTimer', window.setTimeout(function () {
            $(link).removeClass('is-copied');
            $status.empty();
        }, 1800));
    }

    let activityFrameController = null;

    function stopEmbeddedActivityWatcher() {
        if (activityFrameController) { activityFrameController.destroy(); activityFrameController = null; }
    }

    function watchEmbeddedActivity($host, $frame, url) {
        if (!$frame.length || !window.LLToolsQuizIframe) { return; }
        activityFrameController = window.LLToolsQuizIframe.attach($host.get(0), { url: url });
    }

    function showEmbeddedActivity(url, mode) {
        const $host = $('[data-ll-lesson-activity-host]').first();
        const $study = $('[data-ll-lesson-study-content]').first();
        if (!$host.length || !$study.length) { return; }
        if (url) {
            let target;
            try { target = new URL(url, window.location.href); } catch (_) { return; }
            if (target.origin !== window.location.origin) { return; }
            $study.attr('hidden', 'hidden');
            $study.find('[data-ll-vocab-lesson-grid-shell]').each(function () {
                const $shell = $(this);
                $shell.data('llGridGeneration', ($shell.data('llGridGeneration') || 0) + 1);
                window.clearTimeout($shell.data('llGridTimer'));
                const pending = $shell.data('llGridRequest');
                if (pending && typeof pending.abort === 'function') { pending.abort(); }
                $shell.removeData('llGridLoading');
            });
            let $frame = $host.find('[data-ll-lesson-activity-frame]');
            const currentSource = activityFrameController && activityFrameController.iframe === $frame.get(0)
                ? activityFrameController.sourceUrl : $frame.attr('src');
            if (!$frame.length || currentSource !== target.href) {
                stopEmbeddedActivityWatcher();
                $host.empty();
                $frame = $('<iframe>', { class: 'll-vocab-lesson-activity-frame', 'data-ll-lesson-activity-frame': '', src: target.href, allow: 'autoplay', loading: 'eager' }).appendTo($host);
            }
            const title = (activityCfg.modeLabels || {})[mode] || activityCfg.title || '';
            $frame.attr('title', title);
            $host.removeAttr('hidden');
            watchEmbeddedActivity($host, $frame, target.href);
        } else if (mode) {
            stopEmbeddedActivityWatcher();
            $study.attr('hidden', 'hidden');
            $host.empty().removeAttr('hidden').append($('<p>', { text: activityCfg.unavailable || '' }));
        } else {
            stopEmbeddedActivityWatcher();
            $host.attr('hidden', 'hidden').empty();
            $study.removeAttr('hidden');
            let $shell = $study.find('[data-ll-vocab-lesson-grid-shell]').first();
            if (!$study.children().length && activityCfg.lessonId && activityCfg.gridNonce) {
                $shell = $('<div>', { 'data-ll-vocab-lesson-grid-shell': '', 'data-lesson-id': activityCfg.lessonId, 'data-nonce': activityCfg.gridNonce, class: 'll-vocab-lesson-grid-shell' }).appendTo($study);
                $('<div>', { 'data-ll-vocab-lesson-grid-status': '', role: 'status', 'aria-live': 'polite' }).appendTo($shell);
                $('<div>', { 'data-ll-vocab-lesson-grid-feedback': '', hidden: true }).appendTo($shell);
                $('<div>', { 'data-ll-word-grid': '', class: 'word-grid' }).appendTo($shell);
            }
            if ($shell.length) { loadLessonGrid($shell); }
        }
    }

    function applySavedLessonActivities(data) {
        if (typeof data.games_url === 'string') {
            $('.ll-vocab-lesson-games').attr('href', data.games_url || null).prop('hidden', !data.games_url);
        }
        if (!Array.isArray(data.available_modes) || !activityCfg.embedBase) { return; }
        const modes = data.available_modes;
        const embedded = data.embedded_mode || '';
        const $group = $('.ll-vocab-lesson-modes').first();
        const oldButtons = {};
        $group.find('.ll-vocab-lesson-mode-button').each(function () { oldButtons[this.getAttribute('data-mode')] = $(this).clone(); });
        $group.empty().prop('hidden', !!embedded && modes.length <= 1);
        modes.forEach(function (mode) {
            const url = new URL(activityCfg.embedBase, window.location.href);
            url.searchParams.set('mode', mode);
            const $button = oldButtons[mode] || $('<button>', { type: 'button', class: 'll-vocab-lesson-mode-button' }).append($('<span>', { class: 'll-vocab-lesson-mode-label', text: (activityCfg.modeLabels || {})[mode] || mode }));
            // Navigation through the scoped embed also works when an activity-first
            // page has deliberately omitted the fullscreen widget bootstrap.
            $button.removeClass('ll-quiz-page-trigger').attr({ 'data-mode': mode, 'data-url': url.href, 'data-ll-embedded-mode': embedded ? '1' : '0' });
            if (embedded) { $button.attr('aria-pressed', mode === embedded ? 'true' : 'false'); } else { $button.removeAttr('aria-pressed'); }
            $group.append($button);
        });
        showEmbeddedActivity(data.embedded_url || '', embedded);
    }

    function syncLessonActivityChoices($panel, target) {
        const $select = $panel.find('[name="ll_vocab_lesson_embedded_mode"]');
        const $checks = $panel.find('[name="ll_vocab_lesson_enabled_modes[]"]');
        if (!$select.length) { return; }
        if (target === $select.get(0) && $select.val()) {
            $checks.filter(function () { return this.value === $select.val(); }).prop('checked', true);
        }
        const enabled = $checks.filter(':checked').map(function () { return this.value; }).get();
        if ($select.val() && enabled.indexOf($select.val()) < 0) { $select.val(enabled[0] || ''); }
    }

    function createCategorySettingsClientId() {
        const bytes = new Uint8Array(16);
        if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
            window.crypto.getRandomValues(bytes);
        } else {
            for (let index = 0; index < bytes.length; index += 1) {
                bytes[index] = Math.floor(Math.random() * 256);
            }
        }
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, function (value) {
            return value.toString(16).padStart(2, '0');
        }).join('');
        return [
            hex.slice(0, 8),
            hex.slice(8, 12),
            hex.slice(12, 16),
            hex.slice(16, 20),
            hex.slice(20)
        ].join('-');
    }

    const categorySettingsClientId = createCategorySettingsClientId();

    function getGridMessage(key, fallback) {
        const value = gridI18n[key];
        return (typeof value === 'string' && value) ? value : fallback;
    }

    function getTitleMessage(key, fallback) {
        const value = titleI18n[key];
        return (typeof value === 'string' && value) ? value : fallback;
    }

    function getCategorySettingsMessage(key, fallback) {
        const value = categorySettingsI18n[key];
        return (typeof value === 'string' && value) ? value : fallback;
    }

    function getCategorySettingsResponseData(response) {
        return response && response.data && typeof response.data === 'object'
            ? response.data
            : (response && typeof response === 'object' ? response : {});
    }

    function setCategorySettingsRevision($panel, revision) {
        const parsed = parseInt(revision, 10);
        if (!Number.isFinite(parsed) || parsed < 0) { return false; }

        const $input = $panel.find('input[name="ll_vocab_lesson_category_settings_revision"]').first();
        if (!$input.length) { return false; }
        $input.val(String(parsed));
        return true;
    }

    function setStatus($shell, message) {
        const $status = $shell.find('[data-ll-vocab-lesson-grid-status]').first();
        if (!$status.length) { return; }
        $status.text((message || '').toString());
    }

    function setLoading($shell, isLoading) {
        const loading = !!isLoading;
        $shell.toggleClass('is-loading', loading);
        $shell.attr('aria-busy', loading ? 'true' : 'false');
        if (loading) {
            $shell.data('llGridLoading', true);
        } else {
            $shell.removeData('llGridLoading');
        }
    }

    function hideFeedback($shell) {
        const $feedback = $shell.find('[data-ll-vocab-lesson-grid-feedback]').first();
        if (!$feedback.length) { return; }
        $feedback.empty().attr('hidden', 'hidden').removeClass('is-error');
    }

    function showFeedback($shell, message, includeRetry) {
        const $feedback = $shell.find('[data-ll-vocab-lesson-grid-feedback]').first();
        if (!$feedback.length) { return; }

        $feedback.empty().removeAttr('hidden').addClass('is-error');
        $('<p>', {
            class: 'll-vocab-lesson-grid-feedback__text',
            text: (message || '').toString()
        }).appendTo($feedback);

        if (includeRetry) {
            $('<button>', {
                type: 'button',
                class: 'll-study-btn tiny ll-vocab-lesson-grid-feedback__retry',
                'data-ll-vocab-lesson-grid-retry': '1',
                text: getGridMessage('retry', 'Retry')
            }).appendTo($feedback);
        }
    }

    function setGridProgress($shell, loaded, total, scanned, complete, preparing) {
        const $progress = $shell.find('[data-ll-vocab-lesson-grid-progress]').first();
        if (!$progress.length) { return; }

        if (complete) {
            $progress.attr('hidden', 'hidden').removeClass('is-indeterminate');
            return;
        }

        const safeLoaded = Math.max(0, parseInt(loaded, 10) || 0);
        const safeScanned = Math.max(0, parseInt(scanned, 10) || 0);
        const safeTotal = Math.max(0, parseInt(total, 10) || 0);
        let percent = 0;
        if (safeTotal > 0 && preparing) {
            percent = Math.max(2, Math.min(35, Math.round((safeScanned / safeTotal) * 35)));
        } else if (safeTotal > 0) {
            percent = Math.max(36, Math.min(99, 35 + Math.round((safeLoaded / safeTotal) * 65)));
        }

        $progress.removeAttr('hidden');
        $progress.toggleClass('is-indeterminate', percent <= 0);
        $progress.attr('aria-valuenow', String(percent));
        $progress.find('[data-ll-vocab-lesson-grid-progress-bar]').first()
            .css('width', percent > 0 ? String(percent) + '%' : '36%');
    }

    function readAjaxMessage(response, fallback) {
        if (response && response.data) {
            if (typeof response.data === 'string' && response.data) {
                return response.data;
            }
            if (typeof response.data.message === 'string' && response.data.message) {
                return response.data.message;
            }
        }
        if (response && typeof response.message === 'string' && response.message) {
            return response.message;
        }
        return fallback;
    }

    function bindCategoryHiddenControls() {
        const hiddenConfig = cfg.categoryHidden || {};
        const i18n = hiddenConfig.i18n || {};
        if (!ajaxUrl || !hiddenConfig.nonce || !hiddenConfig.wordsetId || !hiddenConfig.categoryId) { return; }

        $('[data-ll-vocab-lesson-hidden-toggle]').on('click', function () {
            const $button = $(this);
            if ($button.attr('aria-disabled') === 'true') { return; }

            const $status = $button.closest('[data-ll-vocab-lesson-hidden-control]').find('[data-ll-vocab-lesson-hidden-status]');
            const wantHidden = $button.attr('data-hidden') !== '1';
            $button.attr('aria-disabled', 'true');
            $status.removeClass('is-error').text(i18n.saving);

            const payload = {
                action: 'll_user_study_set_category_hidden',
                nonce: hiddenConfig.nonce,
                wordset_id: hiddenConfig.wordsetId,
                category_id: hiddenConfig.categoryId,
                hidden: wantHidden ? 1 : 0
            };
            let attempts = 0;
            function finish(response, requestSucceeded) {
                $button.removeAttr('aria-disabled');
                const savedHidden = response?.data?.hidden;
                if (!requestSucceeded || !response?.success || typeof savedHidden !== 'boolean') {
                    $status.addClass('is-error').text(readAjaxMessage(response, i18n.error));
                    return;
                }
                $button.attr('data-hidden', savedHidden ? '1' : '0');
                $button.find('[data-ll-vocab-lesson-hidden-label]').text(savedHidden ? i18n.unhide : i18n.hide);
                $status.text(savedHidden ? i18n.hidden : i18n.visible);
            }

            function send() {
                attempts += 1;
                $.ajax({
                    url: ajaxUrl,
                    method: 'POST',
                    dataType: 'json',
                    timeout: 20000,
                    data: payload
                }).done(function (response) {
                    finish(response, true);
                }).fail(function (xhr) {
                    const delay = window.llToolsStudyMutationRetryDelay?.(xhr, attempts);
                    if (delay) {
                        window.setTimeout(send, delay);
                        return;
                    }
                    finish(xhr.responseJSON, false);
                });
            }
            send();
        });
    }

    function resetPanelPosition($panel) {
        if (!$panel || !$panel.length) { return; }
        $panel.each(function () {
            if (!this || !this.style) { return; }
            this.style.removeProperty('left');
            this.style.removeProperty('right');
        });
    }

    function clampPanelToViewport($panel) {
        if (!$panel || !$panel.length) { return; }

        const panel = $panel.get(0);
        if (!panel || !panel.style || typeof panel.getBoundingClientRect !== 'function') {
            return;
        }

        panel.style.setProperty('left', 'auto', 'important');
        panel.style.setProperty('right', '0px', 'important');

        const viewportWidth = window.innerWidth || document.documentElement.clientWidth || 0;
        if (viewportWidth <= 0) {
            return;
        }

        const safePadding = 8;
        const rect = panel.getBoundingClientRect();
        if (!rect || rect.width <= 0) {
            return;
        }

        const maxRight = viewportWidth - safePadding;
        let rightOffset = 0;

        if (rect.left < safePadding) {
            rightOffset -= (safePadding - rect.left);
        }

        if (rect.right > maxRight) {
            rightOffset += (rect.right - maxRight);
        }

        if (Math.abs(rightOffset) > 0.5) {
            panel.style.setProperty('right', String(rightOffset) + 'px', 'important');
        }
    }

    function queuePanelViewportClamp($panel) {
        if (!$panel || !$panel.length) { return; }

        const run = function () {
            clampPanelToViewport($panel);
        };

        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(function () {
                run();
                window.requestAnimationFrame(run);
            });
            return;
        }

        window.setTimeout(run, 0);
    }

    function syncElementAttributes(source, target) {
        Array.from(target.attributes).forEach(function (attr) {
            target.removeAttribute(attr.name);
        });
        Array.from(source.attributes).forEach(function (attr) {
            target.setAttribute(attr.name, attr.value);
        });
    }

    function renderGridMarkup($shell, html, append) {
        const targetGrid = $shell.find('[data-ll-word-grid]').first().get(0);
        if (!targetGrid) { return false; }

        const wrapper = document.createElement('div');
        wrapper.innerHTML = (html || '').toString();
        const sourceGrid = wrapper.querySelector('[data-ll-word-grid]');
        const preserved = $shell.data('llGridPreservedCopies') || [];
        const focusedCard = document.activeElement && document.activeElement.closest('.word-item[data-word-id]');
        const focusedWordId = focusedCard && targetGrid.contains(focusedCard) ? focusedCard.getAttribute('data-word-id') : '';
        const cardsById = new Map();
        if (append) {
            $(targetGrid).children('.word-item[data-word-id]').each(function () {
                cardsById.set(this.getAttribute('data-word-id'), this);
            });
        }

        if (sourceGrid && append) {
            while (sourceGrid.firstChild) {
                const child = sourceGrid.firstChild;
                if (child.nodeType === 1 && child.matches('.word-item[data-word-id]')) {
                    const wordId = child.getAttribute('data-word-id');
                    const duplicate = cardsById.get(wordId);
                    if (duplicate) { duplicate.remove(); }
                    cardsById.set(wordId, child);
                }
                targetGrid.appendChild(sourceGrid.firstChild);
            }
        } else if (sourceGrid) {
            syncElementAttributes(sourceGrid, targetGrid);
            targetGrid.innerHTML = sourceGrid.innerHTML;
        } else {
            targetGrid.className = 'word-grid ll-word-grid ll-vocab-lesson-grid-empty';
            targetGrid.removeAttribute('style');
            targetGrid.innerHTML = (html || '').toString();
        }

        // A guest's browser locale can differ from admin-ajax's site locale.
        // The response controls whether to warn. The surrounding lesson supplies the wording.
        const notices = targetGrid.querySelectorAll('.ll-word-grid-provisional-notice');
        if (notices.length) {
            const notice = notices[0];
            if (gridI18n.provisionalNotice) {
                notice.textContent = gridI18n.provisionalNotice;
            }
            for (let i = 1; i < notices.length; i++) {
                notices[i].remove();
            }
            if (notice !== targetGrid.firstElementChild) {
                targetGrid.prepend(notice);
            }
        }

        if (!append) {
            $(targetGrid).children('.word-item[data-word-id]').each(function () {
                cardsById.set(this.getAttribute('data-word-id'), this);
            });
        }

        preserved.forEach(function (card) {
            const wordId = card.getAttribute('data-word-id');
            if (!cardsById.has(wordId)) {
                targetGrid.appendChild(card);
                cardsById.set(wordId, card);
            }
        });
        if (focusedWordId) {
            const replacement = cardsById.get(focusedWordId);
            if (replacement && document.activeElement !== replacement && !replacement.contains(document.activeElement)) {
                replacement.setAttribute('tabindex', '-1');
                replacement.focus({ preventScroll: true });
            }
        }

        try {
            $(document).trigger('lltools:word-grid-rendered', [{ scope: $(targetGrid) }]);
        } catch (error) {
            console.error('LL Tools: lesson grid rendered event failed.', error);
        }
        return true;
    }

    function stopGridPreparation($shell) {
        const preparation = $shell.data('llGridPreparation');
        if (preparation) {
            window.clearTimeout(preparation.overallTimer);
            window.clearTimeout(preparation.noProgressTimer);
        }
        $shell.removeData('llGridPreparation');
    }

    function expireGridPreparation($shell, preparation) {
        if ($shell.data('llGridPreparation') !== preparation
            || preparation.generation !== ($shell.data('llGridGeneration') || 0)) { return; }
        stopGridPreparation($shell);
        // Fence a read that may resolve after abort, and stop scheduling polls.
        $shell.data('llGridGeneration', preparation.generation + 1);
        window.clearTimeout($shell.data('llGridTimer'));
        const request = $shell.data('llGridRequest');
        if (request && typeof request.abort === 'function') { request.abort(); }
        $shell.removeData('llGridRequest');
        $shell.data('llGridFailureCode', 'preparation_timeout');
        setLoading($shell, false);
        setGridProgress($shell, 0, 0, 0, true, false);
        const message = getGridMessage('error', 'Unable to load this lesson right now.');
        setStatus($shell, message);
        showFeedback($shell, message, true);
    }

    function trackGridPreparation($shell, scanned) {
        let preparation = $shell.data('llGridPreparation');
        const safeScanned = Math.max(0, parseInt(scanned, 10) || 0);
        if (!preparation) {
            preparation = { generation: $shell.data('llGridGeneration') || 0, scanned: safeScanned };
            $shell.data('llGridPreparation', preparation);
            preparation.overallTimer = window.setTimeout(function () {
                expireGridPreparation($shell, preparation);
            }, gridPreparationTimeoutMs);
        } else if (safeScanned <= preparation.scanned) {
            return;
        }
        preparation.scanned = safeScanned;
        window.clearTimeout(preparation.noProgressTimer);
        preparation.noProgressTimer = window.setTimeout(function () {
            expireGridPreparation($shell, preparation);
        }, gridNoProgressTimeoutMs);
    }

    function showGridReadFailure($shell, response, cursor) {
        stopGridPreparation($shell);
        const invalidCursor = !!(response && response.data && response.data.code === 'invalid_cursor');
        if (cursor && invalidCursor && !$shell.data('llGridCursorRestarted')) {
            $shell.data('llGridCursorRestarted', true);
            restartLessonGrid($shell);
            return;
        }
        $shell.data('llGridFailureCode', invalidCursor ? 'invalid_cursor' : 'read_failure');
        setGridProgress($shell, 0, 0, 0, true, false);
        const message = readAjaxMessage(response, getGridMessage('error', 'Unable to load this lesson right now.'));
        setStatus($shell, message);
        showFeedback($shell, message, true);
    }

    function restartLessonGrid($shell) {
        stopGridPreparation($shell);
        $shell.data('llGridGeneration', ($shell.data('llGridGeneration') || 0) + 1);
        window.clearTimeout($shell.data('llGridTimer'));
        const request = $shell.data('llGridRequest');
        if (request && typeof request.abort === 'function') { request.abort(); }
        $shell.removeData('llGridRequest');
        $shell.data('llGridCursor', '');
        $shell.data('llGridHasRendered', false);
        $shell.removeData('llGridFailureCode');
        setLoading($shell, false);
        loadLessonGrid($shell);
    }

    function queueLessonGridLoad($shell, delay) {
        const generation = $shell.data('llGridGeneration') || 0;
        window.clearTimeout($shell.data('llGridTimer'));
        $shell.data('llGridTimer', window.setTimeout(function () {
            if (generation === ($shell.data('llGridGeneration') || 0)) { loadLessonGrid($shell); }
        }, delay));
    }

    function loadLessonGrid($shell) {
        if (!$shell.length || $shell.data('llGridLoading')) {
            return;
        }

        const lessonId = parseInt($shell.attr('data-lesson-id'), 10) || 0;
        const nonce = ($shell.attr('data-nonce') || '').toString();
        if (!ajaxUrl || !gridAction || !lessonId || !nonce) {
            showFeedback($shell, getGridMessage('error', 'Unable to load this lesson right now.'), true);
            setLoading($shell, false);
            return;
        }

        hideFeedback($shell);
        setLoading($shell, true);
        setStatus($shell, getGridMessage('loading', 'Loading lesson words...'));

        const cursor = ($shell.data('llGridCursor') || '').toString();
        const generation = $shell.data('llGridGeneration') || 0;
        const request = $.ajax({
            url: ajaxUrl,
            type: 'POST',
            timeout: gridRequestTimeoutMs,
            data: {
                action: gridAction,
                lesson_id: lessonId,
                nonce: nonce,
                cursor: cursor
            }
        }).done(function (response) {
            if (generation !== ($shell.data('llGridGeneration') || 0)) { return; }
            if (!response || response.success !== true || !response.data || typeof response.data.html !== 'string') {
                showGridReadFailure($shell, response, cursor);
                return;
            }

            const paged = response.data.paged === true;
            if (paged && response.data.preparing === true) {
                trackGridPreparation($shell, response.data.scanned);
                setGridProgress(
                    $shell,
                    response.data.loaded,
                    response.data.total,
                    response.data.scanned,
                    false,
                    true
                );
                const preparingDelay = Math.max(
                    40,
                    Math.min(1000, parseInt(response.data.retry_after_ms, 10) || 120)
                );
                queueLessonGridLoad($shell, preparingDelay);
                return;
            }

            stopGridPreparation($shell);
            $shell.removeData('llGridFailureCode');
            const append = paged && $shell.data('llGridHasRendered') === true;
            renderGridMarkup($shell, response.data.html, append);
            if (paged) {
                $shell.data('llGridHasRendered', true);
                $shell.addClass('has-rendered-grid');
                $shell.data('llGridCursor', (response.data.next_cursor || '').toString());
                setGridProgress(
                    $shell,
                    response.data.loaded,
                    response.data.total,
                    response.data.scanned,
                    response.data.has_more !== true,
                    false
                );
            } else {
                setGridProgress($shell, 1, 1, 1, true, false);
            }
            hideFeedback($shell);
            if (paged && response.data.has_more === true) {
                setStatus($shell, getGridMessage('loading', 'Loading lesson words...'));
                queueLessonGridLoad($shell, 40);
            } else {
                $shell.removeData('llGridPreservedCopies');
                setStatus($shell, getGridMessage('loaded', 'Lesson words loaded.'));
            }
        }).fail(function (jqXHR) {
            if (generation !== ($shell.data('llGridGeneration') || 0)) { return; }
            const response = jqXHR && jqXHR.responseJSON ? jqXHR.responseJSON : null;
            showGridReadFailure($shell, response, cursor);
        }).always(function () {
            if (generation !== ($shell.data('llGridGeneration') || 0)) { return; }
            $shell.removeData('llGridRequest');
            setLoading($shell, false);
        });
        if (generation === ($shell.data('llGridGeneration') || 0) && $shell.data('llGridLoading')) {
            $shell.data('llGridRequest', request);
        }
    }

    function setPrintSettingsOpen($wrap, shouldOpen) {
        if (!$wrap || !$wrap.length) {
            return;
        }

        const $panel = $wrap.find('.ll-vocab-lesson-print-panel').first();
        const $button = $wrap.find('.ll-vocab-lesson-print-trigger').first();
        if (!$panel.length || !$button.length) {
            return;
        }

        const open = !!shouldOpen;
        $panel.attr('aria-hidden', open ? 'false' : 'true');
        $button.attr('aria-expanded', open ? 'true' : 'false');
        $wrap.toggleClass('is-open', open);

        if (open) {
            queuePanelViewportClamp($panel);
        } else {
            resetPanelPosition($panel);
        }
    }

    function closePrintSettings(except) {
        const $settings = $('.ll-vocab-lesson-print-settings');
        if (!$settings.length) {
            return;
        }

        $settings.each(function () {
            const $wrap = $(this);
            if (except && $wrap.is(except)) {
                return;
            }
            setPrintSettingsOpen($wrap, false);
        });
    }

    function closeBulkEditors() {
        $('[data-ll-word-grid-bulk]').each(function () {
            const $wrap = $(this);
            $wrap.removeClass('is-open');
            $wrap.find('.ll-vocab-lesson-bulk-panel').first().attr('aria-hidden', 'true');
            $wrap.find('.ll-vocab-lesson-bulk-button').first().attr('aria-expanded', 'false');
        });
        $('body').removeClass('ll-vocab-lesson-bulk-open');
    }

    function setCategorySettingsOpen($wrap, shouldOpen) {
        if (!$wrap || !$wrap.length) {
            return;
        }

        const $panel = $wrap.find('.ll-vocab-lesson-category-settings-panel').first();
        const $button = $wrap.find('.ll-vocab-lesson-category-settings-trigger').first();
        if (!$panel.length || !$button.length) {
            return;
        }

        const open = !!shouldOpen;
        $panel.attr('aria-hidden', open ? 'false' : 'true');
        $button.attr('aria-expanded', open ? 'true' : 'false');
        $wrap.toggleClass('is-open', open);
        $('body').toggleClass('ll-vocab-lesson-category-settings-open', $('.ll-vocab-lesson-category-settings-panel[aria-hidden="false"]').length > 0);

        if (open) {
            closePrintSettings();
            closeBulkEditors();
        } else {
            resetPanelPosition($panel);
        }
    }

    function closeCategorySettings(except) {
        const $settings = $('.ll-vocab-lesson-category-settings');
        if (!$settings.length) {
            return;
        }

        $settings.each(function () {
            const $wrap = $(this);
            if (except && $wrap.is(except)) {
                return;
            }
            setCategorySettingsOpen($wrap, false);
        });
    }

    function syncCategoryLineupInput($scope) {
        if (!$scope || !$scope.length) {
            return;
        }

        const $list = $scope.find('[data-ll-category-lineup-list]').first();
        const $input = $scope.find('[data-ll-category-lineup-order-input]').first();
        if (!$list.length || !$input.length) {
            return;
        }

        const ids = [];
        $list.children('[data-ll-category-lineup-item]').each(function () {
            const id = parseInt($(this).attr('data-word-id'), 10);
            if (id > 0 && ids.indexOf(id) === -1) {
                ids.push(id);
            }
        });

        $input.val(ids.join(','));
    }

    function moveCategoryLineupItem($item, direction) {
        if (!$item || !$item.length) {
            return;
        }

        if (direction === 'up') {
            const $prev = $item.prev('[data-ll-category-lineup-item]');
            if ($prev.length) {
                $item.insertBefore($prev);
            }
        } else if (direction === 'down') {
            const $next = $item.next('[data-ll-category-lineup-item]');
            if ($next.length) {
                $item.insertAfter($next);
            }
        }

        syncCategoryLineupInput($item.closest('.ll-vocab-lesson-category-settings-panel'));
    }

    function getCategorySettingsState($panel) {
        if (!$panel || !$panel.length) { return null; }

        let state = $panel.data('llCategorySettingsState');
        if (state && typeof state === 'object') {
            return state;
        }

        state = {
            inFlight: false,
            queued: false,
            requestGeneration: 0,
            draftGeneration: 0,
            fenceRetryCount: 0,
            clientId: categorySettingsClientId,
            requestSequence: 0,
            saveTimerId: 0,
            resetTimerId: 0
        };
        $panel.data('llCategorySettingsState', state);
        return state;
    }

    function clearCategorySettingsSaveTimer($panel) {
        const state = getCategorySettingsState($panel);
        if (!state || !state.saveTimerId) { return; }
        window.clearTimeout(state.saveTimerId);
        state.saveTimerId = 0;
    }

    function clearCategorySettingsResetTimer($panel) {
        const state = getCategorySettingsState($panel);
        if (!state || !state.resetTimerId) { return; }
        window.clearTimeout(state.resetTimerId);
        state.resetTimerId = 0;
    }

    function setCategorySettingsStatus($panel, statusState, message) {
        const $status = $panel.find('[data-ll-category-settings-status]').first();
        const $actions = $panel.find('[data-ll-category-settings-actions]').first();
        if (!$status.length) { return; }

        const nextState = ['saving', 'saved', 'error'].indexOf((statusState || '').toString()) !== -1
            ? statusState.toString()
            : 'idle';
        const text = (message || '').toString();
        const $message = $status.find('[data-ll-category-settings-status-message]').first();

        $status.attr('data-state', nextState);
        if (text) {
            $status.attr('aria-label', text).attr('title', text);
        } else {
            $status.removeAttr('aria-label').removeAttr('title');
        }

        if (nextState === 'idle') {
            $status.attr('hidden', 'hidden');
            if ($actions.length) {
                $actions.attr('hidden', 'hidden');
            }
        } else {
            $status.removeAttr('hidden');
            if ($actions.length) {
                $actions.removeAttr('hidden');
            }
        }

        if ($message.length) {
            if (text) {
                $message.text(text).removeAttr('hidden');
            } else {
                $message.text('').attr('hidden', 'hidden');
            }
        }
    }

    function scheduleCategorySettingsStatusReset($panel, delayMs) {
        const state = getCategorySettingsState($panel);
        if (!state) { return; }

        clearCategorySettingsResetTimer($panel);
        state.resetTimerId = window.setTimeout(function () {
            state.resetTimerId = 0;
            setCategorySettingsStatus($panel, 'idle', '');
        }, Math.max(0, parseInt(delayMs, 10) || 0));
    }

    function setCategorySettingsBusy($panel, isBusy) {
        const busy = !!isBusy;
        $panel.toggleClass('is-autosaving', busy);
        $panel.attr('aria-busy', busy ? 'true' : 'false');
    }

    function performCategorySettingsSave($panel) {
        const state = getCategorySettingsState($panel);
        const form = $panel && $panel.length ? $panel.get(0) : null;
        if (!state || !form) { return; }
        const sampleEnabled = $panel.find('[name="ll_vocab_lesson_quiz_sample_enabled"]').val() === '1';
        const countInput = $panel.find('[name="ll_vocab_lesson_quiz_question_limit"]').get(0);
        if (sampleEnabled && countInput && (!countInput.value || !countInput.checkValidity())) {
            countInput.reportValidity();
            return;
        }

        if (state.inFlight) {
            state.queued = true;
            return;
        }

        if (!ajaxUrl || !categorySettingsAction || typeof window.FormData !== 'function') {
            setCategorySettingsStatus(
                $panel,
                'error',
                getCategorySettingsMessage('error', 'Unable to save category settings right now.')
            );
            return;
        }

        syncCategoryLineupInput($panel);
        state.requestSequence += 1;
        $panel.find('input[name="ll_vocab_lesson_category_settings_client_id"]').first().val(state.clientId);
        $panel.find('input[name="ll_vocab_lesson_category_settings_sequence"]').first().val(String(state.requestSequence));
        const formData = new window.FormData(form);
        formData.set('action', categorySettingsAction);
        formData.set('ll_vocab_lesson_category_settings_client_id', state.clientId);
        formData.set('ll_vocab_lesson_category_settings_sequence', String(state.requestSequence));

        state.inFlight = true;
        state.queued = false;
        state.requestGeneration += 1;
        const requestGeneration = state.requestGeneration;
        const requestDraftGeneration = state.draftGeneration;
        clearCategorySettingsResetTimer($panel);
        setCategorySettingsBusy($panel, true);
        setCategorySettingsStatus($panel, 'saving', getCategorySettingsMessage('saving', 'Saving changes...'));

        let saveSucceeded = false;
        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            timeout: categorySettingsRequestTimeoutMs
        }).done(function (response) {
            if (requestGeneration !== state.requestGeneration) {
                return;
            }
            if (!response || response.success !== true) {
                setCategorySettingsStatus(
                    $panel,
                    'error',
                    readAjaxMessage(response, getCategorySettingsMessage('error', 'Unable to save category settings right now.'))
                );
                return;
            }

            saveSucceeded = true;
            state.fenceRetryCount = 0;
            setCategorySettingsRevision($panel, getCategorySettingsResponseData(response).revision);
            const savedData = getCategorySettingsResponseData(response);
            // A newer draft exists as soon as a control changes, including the
            // debounce interval before the next request becomes queued. Keep
            // the durable revision, but never apply stale activity settings.
            if (requestDraftGeneration !== state.draftGeneration) { return; }
            if (!state.queued) { applySavedLessonActivities(savedData); }
            const flashData = window.llToolsFlashcardsData || {};
            if (Array.isArray(savedData.available_modes)) { flashData.availableModes = savedData.available_modes.slice(); }
            (Array.isArray(flashData.categories) ? flashData.categories : []).forEach(function (category) {
                if (parseInt(category.id, 10) === parseInt(savedData.category_id, 10)
                    && Number.isInteger(savedData.question_limit)) {
                    category.question_limit = savedData.question_limit;
                }
            });
            setCategorySettingsStatus(
                $panel,
                'saved',
                readAjaxMessage(response, getCategorySettingsMessage('saved', 'Changes saved.'))
            );
        }).fail(function (jqXHR, textStatus) {
            if (requestGeneration !== state.requestGeneration) {
                return;
            }
            const response = jqXHR && jqXHR.responseJSON ? jqXHR.responseJSON : null;
            const responseData = getCategorySettingsResponseData(response);
            const errorCode = typeof responseData.error === 'string' ? responseData.error : '';
            const currentRevision = parseInt(responseData.current_revision, 10);
            const hasCurrentRevision = Number.isFinite(currentRevision) && currentRevision >= 0;
            const sameClientPredecessor = responseData.same_client_predecessor === true
                || responseData.same_client_predecessor === 1;
            const retryableServerFailure = responseData.retryable === true
                || responseData.retryable === 1;
            const retryableSaveFailure = errorCode === 'busy'
                || (errorCode === 'revision_conflict' && hasCurrentRevision && sameClientPredecessor)
                || (retryableServerFailure && errorCode !== 'transaction_storage');
            if (retryableSaveFailure && state.fenceRetryCount < categorySettingsFenceRetryLimit) {
                if (hasCurrentRevision) {
                    setCategorySettingsRevision($panel, currentRevision);
                }
                state.fenceRetryCount += 1;
                state.queued = true;
                setCategorySettingsStatus(
                    $panel,
                    'saving',
                    getCategorySettingsMessage('saving', 'Saving changes...')
                );
                return;
            }
            if (errorCode === 'revision_conflict') {
                state.queued = false;
            }
            state.fenceRetryCount = 0;
            const fallback = textStatus === 'timeout'
                ? getCategorySettingsMessage('timeout', 'Saving took too long. Please retry.')
                : getCategorySettingsMessage('error', 'Unable to save category settings right now.');
            setCategorySettingsStatus(
                $panel,
                'error',
                readAjaxMessage(response, fallback)
            );
        }).always(function () {
            if (requestGeneration !== state.requestGeneration) {
                return;
            }
            state.inFlight = false;
            setCategorySettingsBusy($panel, false);

            if (state.queued) {
                performCategorySettingsSave($panel);
                return;
            }

            if (saveSucceeded && requestDraftGeneration === state.draftGeneration && !state.saveTimerId) {
                scheduleCategorySettingsStatusReset($panel, 1800);
            }
        });
    }

    function scheduleCategorySettingsSave($panel, delayMs) {
        const state = getCategorySettingsState($panel);
        if (!state) { return; }

        state.draftGeneration += 1;
        clearCategorySettingsResetTimer($panel);
        if (state.inFlight || $panel.find('[data-ll-category-settings-status]').attr('data-state') === 'saved') {
            setCategorySettingsStatus($panel, 'saving', getCategorySettingsMessage('saving', 'Saving changes...'));
        }
        clearCategorySettingsSaveTimer($panel);
        state.saveTimerId = window.setTimeout(function () {
            state.saveTimerId = 0;
            performCategorySettingsSave($panel);
        }, typeof delayMs === 'number' ? delayMs : 500);
    }

    function saveCategorySettingsNow($panel) {
        clearCategorySettingsSaveTimer($panel);
        performCategorySettingsSave($panel);
    }

    function getCategorySettingsSubmittedAction(event, $panel) {
        const originalEvent = event && event.originalEvent ? event.originalEvent : null;
        const submitter = originalEvent && originalEvent.submitter ? originalEvent.submitter : null;
        if (submitter && submitter.name === 'll_vocab_lesson_category_settings_action') {
            return (submitter.value || '').toString();
        }

        const storedAction = ($panel.data('llCategorySettingsSubmitAction') || '').toString();
        if (storedAction) {
            return storedAction;
        }

        return ($panel.find('input[name="ll_vocab_lesson_category_settings_action"]').first().val() || '').toString();
    }

    function getCategorySettingsSubmitter(event) {
        const originalEvent = event && event.originalEvent ? event.originalEvent : null;
        if (originalEvent && originalEvent.submitter) {
            return $(originalEvent.submitter);
        }

        const storedSubmitter = $(document).data('llCategorySettingsSubmitter');
        return storedSubmitter ? $(storedSubmitter) : $();
    }

    function isCategorySettingsAutosaveField(target) {
        if (!target || !target.matches || $(target).closest('[data-ll-prereq-editor]').length) {
            return false;
        }

        const name = (target.getAttribute('name') || '').toString();
        return [
            'll_vocab_lesson_category_visibility',
            'll_vocab_lesson_quiz_prompt_type',
            'll_vocab_lesson_quiz_option_type',
            'll_vocab_lesson_quiz_sample_enabled',
            'll_vocab_lesson_quiz_question_limit',
            'll_vocab_lesson_grid_text_visibility',
            'll_vocab_lesson_enabled_modes[]',
            'll_vocab_lesson_embedded_mode',
            'll_vocab_lesson_category_enabled_games[]',
            'll_vocab_lesson_desired_recording_types[]',
            'll_vocab_lesson_category_lineup_direction'
        ].indexOf(name) !== -1;
    }

    function setTitleStatus($editor, message, state) {
        const $status = $editor.find('[data-ll-vocab-lesson-title-status]').first();
        if (!$status.length) { return; }

        const text = (message || '').toString();
        if (!text) {
            $status
                .text('')
                .attr('hidden', 'hidden')
                .removeClass('is-error is-success');
            return;
        }

        $status
            .text(text)
            .removeAttr('hidden')
            .removeClass('is-error is-success');

        if (state === 'error') {
            $status.addClass('is-error');
        } else if (state === 'success') {
            $status.addClass('is-success');
        }
    }

    function clearTitleTimer($editor) {
        const timer = $editor.data('llTitleTimer');
        if (timer) {
            window.clearTimeout(timer);
            $editor.removeData('llTitleTimer');
        }
    }

    function setTitleSaving($editor, isSaving) {
        const saving = !!isSaving;
        $editor.toggleClass('is-saving', saving);
        $editor.data('llTitleSaving', saving);
        $editor
            .find('[data-ll-vocab-lesson-title-input], [data-ll-vocab-lesson-title-save], [data-ll-vocab-lesson-title-cancel]')
            .prop('disabled', saving);
    }

    function openTitleEditor($editor) {
        if (!$editor.length) { return; }

        clearTitleTimer($editor);
        setTitleStatus($editor, '');
        $editor.addClass('is-editing');
        $editor.find('[data-ll-vocab-lesson-title-form]').first().prop('hidden', false);
        $editor.find('[data-ll-vocab-lesson-title-trigger]').first().attr('aria-expanded', 'true');

        const $input = $editor.find('[data-ll-vocab-lesson-title-input]').first();
        if ($input.length) {
            window.requestAnimationFrame(function () {
                $input.trigger('focus').trigger('select');
            });
        }
    }

    function closeTitleEditor($editor, restoreValue) {
        if (!$editor.length) { return; }

        clearTitleTimer($editor);
        setTitleStatus($editor, '');
        if (restoreValue) {
            const $input = $editor.find('[data-ll-vocab-lesson-title-input]').first();
            if ($input.length) {
                const currentValue = ($input.attr('value') || '').toString();
                $input.val(currentValue);
            }
        }

        $editor.removeClass('is-editing');
        $editor.find('[data-ll-vocab-lesson-title-form]').first().prop('hidden', true);
        $editor.find('[data-ll-vocab-lesson-title-trigger]').first().attr('aria-expanded', 'false');
    }

    function syncTitleEditor($editor, data) {
        const payload = (data && typeof data === 'object') ? data : {};
        const displayName = (payload.display_name || '').toString();
        const editValue = (payload.edit_value || displayName).toString();
        const categoryName = (payload.category_name || displayName).toString();
        const field = (payload.field || '').toString();

        if (displayName) {
            $editor.find('[data-ll-vocab-lesson-title-text]').text(displayName);
        }

        const $input = $editor.find('[data-ll-vocab-lesson-title-input]').first();
        if ($input.length) {
            $input.val(editValue);
            $input.attr('value', editValue);
            if ($input.get(0)) {
                $input.get(0).defaultValue = editValue;
            }
        }

        if (field) {
            $editor.attr('data-current-field', field);
        }

        if (categoryName) {
            const $scope = $editor.closest('[data-ll-vocab-lesson], .ll-vocab-lesson-page');
            $scope.find('.ll-vocab-lesson-mode-button').each(function () {
                $(this)
                    .attr('data-ll-open-cat', categoryName)
                    .attr('data-category', categoryName);
            });
        }
    }

    function submitTitleEditor($editor) {
        if (!$editor.length || $editor.data('llTitleSaving')) {
            return;
        }

        const lessonId = parseInt($editor.attr('data-lesson-id'), 10) || 0;
        const categoryId = parseInt($editor.attr('data-category-id'), 10) || 0;
        const action = ($editor.attr('data-action') || '').toString();
        const nonce = ($editor.attr('data-nonce') || '').toString();
        const $input = $editor.find('[data-ll-vocab-lesson-title-input]').first();
        const title = ($input.val() || '').toString().trim();

        clearTitleTimer($editor);

        if (!title) {
            setTitleStatus($editor, getTitleMessage('empty', 'Enter a category title.'), 'error');
            if ($input.length) {
                $input.trigger('focus');
            }
            return;
        }

        if (!ajaxUrl || !action || !lessonId || !nonce) {
            setTitleStatus($editor, getTitleMessage('error', 'Unable to save this category title right now.'), 'error');
            return;
        }

        setTitleSaving($editor, true);
        setTitleStatus($editor, getTitleMessage('saving', 'Saving...'));
        const requestGeneration = (parseInt($editor.data('llTitleRequestGeneration'), 10) || 0) + 1;
        $editor.data('llTitleRequestGeneration', requestGeneration);

        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            timeout: titleRequestTimeoutMs,
            dataType: 'json',
            data: {
                action: action,
                lesson_id: lessonId,
                category_id: categoryId,
                title: title,
                nonce: nonce
            }
        }).done(function (response) {
            if (requestGeneration !== $editor.data('llTitleRequestGeneration')) {
                return;
            }
            if (!response || response.success !== true || !response.data || typeof response.data !== 'object') {
                setTitleStatus(
                    $editor,
                    readAjaxMessage(response, getTitleMessage('error', 'Unable to save this category title right now.')),
                    'error'
                );
                return;
            }

            syncTitleEditor($editor, response.data);
            setTitleStatus(
                $editor,
                readAjaxMessage(response, getTitleMessage('saved', 'Category title saved.')),
                'success'
            );

            $editor.data('llTitleTimer', window.setTimeout(function () {
                closeTitleEditor($editor, false);
            }, 700));
        }).fail(function (jqXHR, textStatus) {
            if (requestGeneration !== $editor.data('llTitleRequestGeneration')) {
                return;
            }
            const response = jqXHR && jqXHR.responseJSON ? jqXHR.responseJSON : null;
            const fallback = textStatus === 'timeout'
                ? getTitleMessage('timeout', 'Saving took too long. Please retry.')
                : getTitleMessage('error', 'Unable to save this category title right now.');
            setTitleStatus(
                $editor,
                readAjaxMessage(response, fallback),
                'error'
            );
        }).always(function () {
            if (requestGeneration !== $editor.data('llTitleRequestGeneration')) {
                return;
            }
            setTitleSaving($editor, false);
        });
    }

    $(function () {
        bindCategoryHiddenControls();
        $(document).on('click', '.ll-vocab-lesson-page .ll-lesson-word-link', copyLessonWordLink);
        $(document).on('lltools:word-grid-rendered', revealLinkedWord);
        $(window).on('hashchange', revealLinkedWord);
        revealLinkedWord();
        const $activityHost = $('[data-ll-lesson-activity-host]').first();
        const $activityFrame = $activityHost.find('[data-ll-lesson-activity-frame]').first();
        watchEmbeddedActivity($activityHost, $activityFrame, $activityFrame.attr('src') || '');
        $(document).on('click', '[data-ll-embedded-mode]', function (event) {
            event.preventDefault();
            event.stopImmediatePropagation();
            const $button = $(this);
            const mode = $button.attr('data-mode') || '';
            showEmbeddedActivity($button.attr('data-url') || '', mode);
            $('.ll-vocab-lesson-mode-button').attr('aria-pressed', 'false');
            $button.attr('aria-pressed', 'true');
        });
        const $printSettings = $('.ll-vocab-lesson-print-settings');
        const $categorySettings = $('.ll-vocab-lesson-category-settings');
        const $shells = $('[data-ll-vocab-lesson-grid-shell]');
        {
            $shells.each(function () {
                loadLessonGrid($(this));
            });

            $(document).on('click', '[data-ll-vocab-lesson-grid-retry]', function (event) {
                event.preventDefault();
                const $shell = $(this).closest('[data-ll-vocab-lesson-grid-shell]');
                if (!$shell.length) { return; }
                if ($shell.data('llGridFailureCode') === 'invalid_cursor') {
                    $shell.removeData('llGridCursorRestarted');
                    restartLessonGrid($shell);
                } else {
                    loadLessonGrid($shell);
                }
            });

            $(document).on('ll-word-copy-completed.llVocabLesson', function (event) {
                const data = event.originalEvent?.detail || {};
                const wordId = parseInt(data.new_word_id, 10) || 0;
                const wordsetId = parseInt(data.wordsetId, 10) || 0;
                if (!wordId || !wordsetId) { return; }
                $shells.each(function () {
                    const $shell = $(this);
                    const $grid = $shell.find('[data-ll-word-grid]').first();
                    const categoryId = parseInt($grid.attr('data-ll-category-id'), 10) || 0;
                    if ($shell.attr('data-ll-grid-paged') !== '1'
                        || parseInt($grid.attr('data-ll-wordset-id'), 10) !== wordsetId
                        || (categoryId && (!Array.isArray(data.category_ids) || !data.category_ids.some(function (id) { return parseInt(id, 10) === categoryId; })))) { return; }
                    // Let the copy handler insert/reveal the card first, then
                    // retain that card while a fresh bounded order is prepared.
                    window.setTimeout(function () {
                        const card = $grid.children('.word-item[data-word-id="' + wordId + '"]').get(0);
                        const preserved = $shell.data('llGridPreservedCopies') || [];
                        if (card && preserved.indexOf(card) < 0) { preserved.push(card); }
                        $shell.data('llGridPreservedCopies', preserved);
                        $shell.removeData('llGridCursorRestarted');
                        restartLessonGrid($shell);
                    }, 0);
                });
            });
        }

        if ($printSettings.length) {
            $printSettings.on('click', '.ll-vocab-lesson-print-trigger', function (event) {
                event.preventDefault();
                event.stopPropagation();

                const $wrap = $(this).closest('.ll-vocab-lesson-print-settings');
                const $panel = $wrap.find('.ll-vocab-lesson-print-panel').first();
                const isOpen = $panel.attr('aria-hidden') === 'false';

                closeCategorySettings();
                closePrintSettings($wrap);
                setPrintSettingsOpen($wrap, !isOpen);
            });

            $printSettings.on('click', '.ll-vocab-lesson-print-panel', function (event) {
                event.stopPropagation();
            });

            $(document).on('pointerdown.llVocabLessonPrintSettings', function (event) {
                if ($(event.target).closest('.ll-vocab-lesson-print-settings').length) {
                    return;
                }
                closePrintSettings();
            });

            $(document).on('keydown.llVocabLessonPrintSettings', function (event) {
                if (event.key === 'Escape') {
                    closePrintSettings();
                }
            });

            $(window).on('resize.llVocabLessonPrintSettings orientationchange.llVocabLessonPrintSettings', function () {
                $('.ll-vocab-lesson-print-panel[aria-hidden="false"]').each(function () {
                    clampPanelToViewport($(this));
                });
            });
        }

        if ($categorySettings.length) {
            $categorySettings.on('click', '.ll-vocab-lesson-category-settings-trigger', function (event) {
                event.preventDefault();
                event.stopPropagation();

                const $wrap = $(this).closest('.ll-vocab-lesson-category-settings');
                const $panel = $wrap.find('.ll-vocab-lesson-category-settings-panel').first();
                const isOpen = $panel.attr('aria-hidden') === 'false';

                closeCategorySettings($wrap);
                setCategorySettingsOpen($wrap, !isOpen);
            });

            $categorySettings.on('click', '.ll-vocab-lesson-category-settings-panel', function (event) {
                event.stopPropagation();
            });

            $categorySettings.on('click', '[data-ll-category-settings-close]', function (event) {
                event.preventDefault();
                event.stopPropagation();
                closeCategorySettings();
            });

            $categorySettings.on('pointerdown', function (event) {
                if (event.target === this && $(this).hasClass('is-open')) {
                    event.preventDefault();
                    closeCategorySettings();
                }
            });

            $(document).on('pointerdown.llVocabLessonCategorySettings', function (event) {
                if ($(event.target).closest('.ll-vocab-lesson-category-settings').length) {
                    return;
                }
                closeCategorySettings();
            });

            $(document).on('keydown.llVocabLessonCategorySettings', function (event) {
                if (event.key === 'Escape') {
                    closeCategorySettings();
                }
            });

            $categorySettings.each(function () {
                syncCategoryLineupInput($(this));
            });

            $categorySettings.on('change input', '.ll-vocab-lesson-category-settings-panel select, .ll-vocab-lesson-category-settings-panel input[type="checkbox"], .ll-vocab-lesson-category-settings-panel .ll-quiz-question-limit', function (event) {
                if (!isCategorySettingsAutosaveField(event.target)) {
                    return;
                }

                const $panel = $(this).closest('.ll-vocab-lesson-category-settings-panel');
                syncLessonActivityChoices($panel, event.target);
                scheduleCategorySettingsSave($panel);
            });

            $categorySettings.on('click', '[data-ll-category-lineup-move]', function (event) {
                event.preventDefault();
                const $panel = $(this).closest('.ll-vocab-lesson-category-settings-panel');
                moveCategoryLineupItem(
                    $(this).closest('[data-ll-category-lineup-item]'),
                    String($(this).attr('data-ll-category-lineup-move') || '')
                );
                scheduleCategorySettingsSave($panel, 350);
            });

            $categorySettings.on('click', '[data-ll-category-settings-delete]', function () {
                const $panel = $(this).closest('.ll-vocab-lesson-category-settings-panel');
                $panel.data('llCategorySettingsSubmitAction', 'delete');
                $(document).data('llCategorySettingsSubmitter', this);
            });

            $categorySettings.on('submit', '.ll-vocab-lesson-category-settings-panel', function (event) {
                const $panel = $(this);
                const submittedAction = getCategorySettingsSubmittedAction(event, $panel);
                if (submittedAction === 'delete') {
                    const $submitter = getCategorySettingsSubmitter(event);
                    const message = (
                        $submitter.attr('data-confirm') ||
                        $panel.attr('data-ll-category-settings-delete-confirm') ||
                        ''
                    ).toString().trim();
                    if (message && !window.confirm(message)) {
                        event.preventDefault();
                        $panel.removeData('llCategorySettingsSubmitAction');
                        $(document).removeData('llCategorySettingsSubmitter');
                        return;
                    }
                    clearCategorySettingsSaveTimer($panel);
                    clearCategorySettingsResetTimer($panel);
                    $panel.removeData('llCategorySettingsSubmitAction');
                    $(document).removeData('llCategorySettingsSubmitter');
                    return;
                }

                event.preventDefault();
                $panel.removeData('llCategorySettingsSubmitAction');
                $(document).removeData('llCategorySettingsSubmitter');
                syncCategoryLineupInput($panel);
                saveCategorySettingsNow($panel);
            });
        }

        $(document).on('click', '[data-ll-vocab-lesson-title-trigger]', function (event) {
            event.preventDefault();
            openTitleEditor($(this).closest('[data-ll-vocab-lesson-title-editor]'));
        });

        $(document).on('click', '[data-ll-vocab-lesson-title-cancel]', function (event) {
            event.preventDefault();
            const $editor = $(this).closest('[data-ll-vocab-lesson-title-editor]');
            setTitleStatus($editor, '');
            closeTitleEditor($editor, true);
        });

        $(document).on('submit', '[data-ll-vocab-lesson-title-form]', function (event) {
            event.preventDefault();
            submitTitleEditor($(this).closest('[data-ll-vocab-lesson-title-editor]'));
        });

        $(document).on('keydown', '[data-ll-vocab-lesson-title-input]', function (event) {
            if (event.key !== 'Escape') {
                return;
            }

            event.preventDefault();
            const $editor = $(this).closest('[data-ll-vocab-lesson-title-editor]');
            setTitleStatus($editor, '');
            closeTitleEditor($editor, true);
        });
    });
})(jQuery);
