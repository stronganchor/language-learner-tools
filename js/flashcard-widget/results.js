(function (root, $) {
    'use strict';
    const { State, Dom, Effects, Util } = root.LLFlashcards;
    const DEFAULT_RESULTS_CATEGORY_PREVIEW_LIMIT = 3;

    const CHECKMARK_SVG = `
        <svg class="ll-learning-checkmark" width="80" height="80" viewBox="0 0 52 52" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
            <circle class="ll-checkmark-circle" cx="26" cy="26" r="25" fill="none"/>
            <path class="ll-checkmark-check" fill="none" d="M14.1 27.2l7.1 7.2 16.7-16.8"/>
            <path class="ll-quiz-results-sparkles" d="M-7 8v8m-4-4h8M59 8v8m-4-4h8M-3 34v6m-3-3h6M55 34v6m-3-3h6" display="none"/>
        </svg>
    `;

    function normalizeStarMode(mode) {
        const val = (mode || '').toString();
        return (val === 'only' || val === 'normal' || val === 'weighted') ? val : 'normal';
    }

    function insertCompletionCheckmark() {
        $('.ll-learning-checkmark').remove();
        $('#quiz-results-title').before(CHECKMARK_SVG);
    }

    function removeCompletionCheckmark() {
        $('.ll-learning-checkmark').remove();
    }

    function celebrateChildCompletion(feedback, silence, firstShowing) {
        if (!feedback || !State.widgetActive) return false;
        const younger = ['0-4', '5-9'].includes(feedback.ageRange);
        if (younger) {
            if (!$('#quiz-results .ll-learning-checkmark').length) insertCompletionCheckmark();
            $('#quiz-results .ll-learning-checkmark')
                .addClass('ll-learning-checkmark--child')
                .toggleClass('ll-learning-checkmark--celebrate', firstShowing && feedback.motionAllowed());
        }
        if (!firstShowing) return younger;
        const audioSession = root.FlashcardAudio?.getCurrentSessionId?.();
        silence.then(() => {
            if (State.widgetActive && State.is(State.STATES.SHOWING_RESULTS)
                && root.FlashcardAudio?.getCurrentSessionId?.() === audioSession
                && $('#quiz-results').is(':visible')) feedback.play('quizComplete');
        });
        return younger;
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (char) {
            switch (char) {
                case '&': return '&amp;';
                case '<': return '&lt;';
                case '>': return '&gt;';
                case '"': return '&quot;';
                case '\'': return '&#39;';
                default: return char;
            }
        });
    }

    function getMessage(key, fallback) {
        return (Util && typeof Util.getMessage === 'function')
            ? Util.getMessage(key, fallback)
            : String(fallback || '').trim();
    }

    function getCategoryNamesForDisplay(preferredNames) {
        const flashData = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
            ? root.llToolsFlashcardsData
            : {};
        const override = String(flashData.categoryDisplayOverride || flashData.category_display_override || '').trim();
        if (override) {
            return [override];
        }

        const preferred = Array.isArray(preferredNames) ? preferredNames.filter(function (name) {
            return String(name || '').trim() !== '';
        }) : [];
        const lists = [
            preferred,
            Array.isArray(State.initialCategoryNames) ? State.initialCategoryNames : [],
            Array.isArray(State.categoryNames) ? State.categoryNames : [],
            Array.isArray(root.categoryNames) ? root.categoryNames : []
        ];
        const source = lists.find(list => Array.isArray(list) && list.length) || [];
        if (!source.length) return [];

        const translationLookup = {};
        try {
            const cats = Array.isArray(flashData.categories)
                ? flashData.categories
                : [];
            cats.forEach(cat => {
                if (cat && cat.name) {
                    translationLookup[cat.name] = cat.translation || cat.name;
                }
            });
        } catch (_) { /* no-op */ }

        const seen = new Set();
        const display = [];
        source.forEach(name => {
            const key = (name === null || name === undefined) ? '' : String(name).trim();
            if (!key || seen.has(key)) return;
            seen.add(key);
            display.push(translationLookup[key] || key);
        });
        return display;
    }

    // Practice prunes completed categories. Mode checks need the original keys,
    // not the remaining queue or the translated category pills.
    function getResultCategoryNames() {
        return State.initialCategoryNames?.length ? State.initialCategoryNames : (State.categoryNames || []);
    }

    function isResultModeAllowed(mode) {
        const data = root.llToolsFlashcardsData || {};
        if (Array.isArray(data.availableModes) && data.availableModes.indexOf(mode) === -1) return false;
        if (mode === 'self-check') return isSelfCheckSupportedForResults();
        if (mode === 'listening') {
            const selection = root.LLFlashcards && root.LLFlashcards.Selection;
            if (selection && typeof selection.isListeningSupportedForCategories === 'function') {
                return selection.isListeningSupportedForCategories(getResultCategoryNames());
            }
            return (data.categories || []).some(function (cat) {
                return !!cat.listening_supported && getResultCategoryNames().includes(cat.name);
            });
        }
        return true;
    }

    function isLearningSupportedForResults() {
        if (!isResultModeAllowed('learning')) return false;
        try {
            const Selection = root.LLFlashcards && root.LLFlashcards.Selection;
            const categories = getResultCategoryNames();
            if (Selection && typeof Selection.isLearningSupportedForCategories === 'function') {
                return Selection.isLearningSupportedForCategories(categories);
            }
            if (Selection && typeof Selection.getCategoryConfig === 'function' &&
                Array.isArray(categories) && categories.length) {
                return categories.every(function (name) {
                    const cfg = Selection.getCategoryConfig(name);
                    return cfg.learning_supported !== false;
                });
            }
        } catch (_) { /* no-op */ }
        return true;
    }

    function isSelfCheckSupportedForResults() {
        try {
            const Selection = root.LLFlashcards && root.LLFlashcards.Selection;
            const categories = getResultCategoryNames();
            if (Selection && typeof Selection.isSelfCheckSupportedForCategories === 'function') {
                // A missing reference rules out Self Check only after the whole
                // target set is known. Switching out of sampled Practice or
                // streamed Listen can load words that are absent at results.
                const loader = root.FlashcardLoader;
                const requireLoadedTarget = categories.every(name =>
                    Array.isArray(State.wordsByCategory?.[name])
                    && !loader?.hasPartialListeningPage?.(name)
                    && !loader?.getQuestionLimit?.(name));
                return Selection.isSelfCheckSupportedForCategories(categories, { requireLoadedTarget });
            }
            if (Selection && typeof Selection.getCategoryConfig === 'function' &&
                Array.isArray(categories) && categories.length) {
                return categories.every(function (name) {
                    const cfg = Selection.getCategoryConfig(name);
                    return cfg.self_check_supported !== false;
                });
            }
        } catch (_) { /* no-op */ }
        return true;
    }

    function isGenderSupportedForResults() {
        if (!isResultModeAllowed('gender')) return false;
        try {
            const Selection = root.LLFlashcards && root.LLFlashcards.Selection;
            const categories = getResultCategoryNames();
            if (Selection && typeof Selection.isGenderSupportedForCategories === 'function') {
                return Selection.isGenderSupportedForCategories(categories);
            }
        } catch (_) { /* no-op */ }
        return false;
    }

    function formatTemplate(message, values) {
        let out = String(message || '');
        const list = Array.isArray(values) ? values : [];
        list.forEach(function (value, idx) {
            const safe = String(value);
            out = out.split('%' + String(idx + 1) + '$d').join(safe);
            out = out.split('%' + String(idx + 1) + '$s').join(safe);
        });
        if (list.length) {
            out = out.split('%d').join(String(list[0]));
            out = out.split('%s').join(String(list[0]));
        }
        return out;
    }

    function hideGenderResultsProgressSummary() {
        const $summary = $('#ll-gender-results-progress');
        if (!$summary.length) {
            return;
        }
        $summary.hide().empty();
    }

    function renderGenderResultsProgressSummary(rawSummary) {
        const $summary = $('#ll-gender-results-progress');
        if (!$summary.length) {
            return;
        }

        const summary = (rawSummary && typeof rawSummary === 'object') ? rawSummary : {};
        const totalWords = Math.max(
            0,
            parseInt(summary.total_words || summary.total || 0, 10) || 0
        );
        if (!totalWords) {
            hideGenderResultsProgressSummary();
            return;
        }

        const msgs = root.llToolsFlashcardsMessages || {};
        const stats = [
            {
                key: 'level-1',
                label: msgs.genderProgressLevel1 || 'Level 1',
                value: Math.max(0, parseInt(summary.level_1_words || summary.level1_words || 0, 10) || 0)
            },
            {
                key: 'level-2',
                label: msgs.genderProgressLevel2 || 'Level 2',
                value: Math.max(0, parseInt(summary.level_2_words || summary.level2_words || 0, 10) || 0)
            },
            {
                key: 'level-3',
                label: msgs.genderProgressLevel3 || 'Level 3',
                value: Math.max(0, parseInt(summary.level_3_words || summary.level3_words || 0, 10) || 0)
            }
        ];

        $summary.empty();

        const $card = $('<section>', {
            class: 'll-gender-results-progress-card',
            'aria-label': msgs.genderProgressTitle || 'Gender progress'
        }).appendTo($summary);

        const $head = $('<div>', {
            class: 'll-gender-results-progress-card__head'
        }).appendTo($card);

        $('<span>', {
            class: 'll-gender-results-progress-card__title',
            text: msgs.genderProgressTitle || 'Gender progress'
        }).appendTo($head);

        $('<span>', {
            class: 'll-gender-results-progress-card__scope',
            text: msgs.genderProgressCurrentSet || 'Current set'
        }).appendTo($head);

        $('<span>', {
            class: 'll-gender-results-progress-card__total',
            text: formatTemplate(msgs.genderProgressWords || '%d words', [totalWords])
        }).appendTo($head);

        const $stats = $('<div>', {
            class: 'll-gender-results-progress-card__stats'
        }).appendTo($card);

        stats.forEach(function (stat) {
            const $pill = $('<div>', {
                class: 'll-gender-results-progress-card__stat ll-gender-results-progress-card__stat--' + stat.key
            });
            $('<span>', {
                class: 'll-gender-results-progress-card__stat-value',
                text: String(stat.value)
            }).appendTo($pill);
            $('<span>', {
                class: 'll-gender-results-progress-card__stat-label',
                text: stat.label
            }).appendTo($pill);
            $stats.append($pill);
        });

        $summary.show();
    }

    function getDefaultLearningButtonLabel() {
        const modeUi = (root.llToolsFlashcardsData && root.llToolsFlashcardsData.modeUi) || {};
        const learningUi = modeUi.learning || {};
        return learningUi.resultsButtonText || getMessage('learningModeText');
    }

    function getDefaultGenderButtonLabel() {
        const modeUi = (root.llToolsFlashcardsData && root.llToolsFlashcardsData.modeUi) || {};
        const genderUi = modeUi.gender || {};
        return genderUi.resultsButtonText || getMessage('genderModeText');
    }

    function getLearningResultsLabelElement() {
        const $btn = $('#restart-learning-mode');
        if (!$btn.length) return $();

        let $label = $btn.find('.ll-learning-results-label');
        if ($label.length) return $label;

        // Backward compatibility for markup without a label span.
        const fallbackText = $btn.clone().children().remove().end().text().trim();
        $btn.contents().filter(function () { return this.nodeType === 3; }).remove();
        $label = $('<span>', { class: 'll-learning-results-label' })
            .text(fallbackText || getDefaultLearningButtonLabel())
            .appendTo($btn);

        return $label;
    }

    function resetLearningResultsButtonLabel() {
        const $label = getLearningResultsLabelElement();
        if (!$label.length) return;
        const savedDefault = ($label.attr('data-default-label') || '').trim();
        const fallback = savedDefault || $label.text().trim() || getDefaultLearningButtonLabel();
        $label.attr('data-default-label', fallback);
        $label.text(fallback);
    }

    function setLearningResultsButtonLabel(labelText) {
        const $label = getLearningResultsLabelElement();
        if (!$label.length) return;
        if (!$label.attr('data-default-label')) {
            const current = $label.text().trim() || getDefaultLearningButtonLabel();
            $label.attr('data-default-label', current);
        }
        const next = String(labelText || '').trim();
        $label.text(next || ($label.attr('data-default-label') || getDefaultLearningButtonLabel()));
    }

    function getGenderResultsLabelElement() {
        const $btn = $('#restart-gender-mode');
        if (!$btn.length) return $();

        let $label = $btn.find('.ll-gender-results-label');
        if ($label.length) return $label;

        const fallbackText = $btn.clone().children().remove().end().text().trim();
        $btn.contents().filter(function () { return this.nodeType === 3; }).remove();
        $label = $('<span>', { class: 'll-gender-results-label' })
            .text(fallbackText || getDefaultGenderButtonLabel())
            .appendTo($btn);
        return $label;
    }

    function resetGenderResultsButtonLabel() {
        const $label = getGenderResultsLabelElement();
        if (!$label.length) return;
        const savedDefault = ($label.attr('data-default-label') || '').trim();
        const fallback = savedDefault || $label.text().trim() || getDefaultGenderButtonLabel();
        $label.attr('data-default-label', fallback);
        $label.text(fallback);
    }

    function setGenderResultsButtonLabel(labelText) {
        const $label = getGenderResultsLabelElement();
        if (!$label.length) return;
        if (!$label.attr('data-default-label')) {
            $label.attr('data-default-label', $label.text().trim() || getDefaultGenderButtonLabel());
        }
        const next = String(labelText || '').trim();
        $label.text(next || ($label.attr('data-default-label') || getDefaultGenderButtonLabel()));
    }

    function getCurrentResultsMode() {
        if (State.isGenderMode) { return 'gender'; }
        if (State.isListeningMode) { return 'listening'; }
        if (State.isLearningMode) { return 'learning'; }
        if (State.isSelfCheckMode) { return 'self-check'; }
        return 'practice';
    }

    function normalizeProgressMode(mode) {
        const key = String(mode || '').trim().toLowerCase();
        if (key === 'selfcheck') { return 'self-check'; }
        return key;
    }

    function modeIconFallback(mode) {
        const key = normalizeProgressMode(mode);
        if (key === 'learning') { return '🎓'; }
        if (key === 'practice') { return '❓'; }
        if (key === 'listening') { return '🎧'; }
        if (key === 'gender') { return '⚥'; }
        if (key === 'self-check') { return '✔✖'; }
        return '';
    }

    function getModeUiConfig(mode) {
        const data = root.llToolsFlashcardsData || {};
        const modeUi = (data.modeUi && typeof data.modeUi === 'object') ? data.modeUi : {};
        const key = normalizeProgressMode(mode);
        if (!key || !modeUi[key] || typeof modeUi[key] !== 'object') {
            return {};
        }
        return modeUi[key];
    }

    function modeLabel(mode) {
        const ui = getModeUiConfig(mode);
        const text = String(ui.resultsButtonText || '').trim();
        if (text) { return text; }
        const key = normalizeProgressMode(mode);
        const prefix = key === 'self-check' ? 'selfCheck' : key;
        const messages = root.llToolsFlashcardsMessages || {};
        return messages[prefix + 'ModeText'] || getMessage(prefix + 'ModeShort');
    }

    function getPracticeResultForProgress(mode) {
        if (normalizeProgressMode(mode) !== 'practice' || !State || !State.quizResults) {
            return null;
        }

        const scoreGiven = Math.max(0, parseInt(State.quizResults.correctOnFirstTry, 10) || 0);
        const incorrect = Array.isArray(State.quizResults.incorrect) ? State.quizResults.incorrect : [];
        const scoreMaximum = scoreGiven + incorrect.length;
        if (scoreMaximum <= 0 || scoreGiven > scoreMaximum) {
            return null;
        }

        return {
            schema: 1,
            kind: 'practice_first_try',
            score_given: scoreGiven,
            score_maximum: scoreMaximum,
            score_basis: 'first_try_distinct_words'
        };
    }

    function trackModeSessionCompletionForProgress(mode) {
        const tracker = root.LLFlashcards && root.LLFlashcards.ProgressTracker;
        if (!tracker || typeof tracker.trackModeSessionComplete !== 'function') {
            return;
        }
        const flashData = root.llToolsFlashcardsData || {};
        const logicalCategoryIdsRaw = Array.isArray(flashData.logicalSessionCategoryIds)
            ? flashData.logicalSessionCategoryIds
            : (Array.isArray(flashData.logical_session_category_ids) ? flashData.logical_session_category_ids : []);
        const logicalCategoryIds = logicalCategoryIdsRaw.map(function (value) {
            return parseInt(value, 10) || 0;
        }).filter(function (id, index, ids) {
            return id > 0 && ids.indexOf(id) === index;
        });
        const names = Array.isArray(State && State.categoryNames) ? State.categoryNames : [];
        let categoryIds = logicalCategoryIds.slice();
        if (!categoryIds.length && typeof tracker.categoryNameToId === 'function') {
            categoryIds = names.map(function (name) {
                return parseInt(tracker.categoryNameToId(name), 10) || 0;
            }).filter(function (id) {
                return id > 0;
            });
        }
        const result = getPracticeResultForProgress(mode);
        const event = {
            mode: normalizeProgressMode(mode) || 'practice',
            categoryIds: categoryIds
        };
        if (result) {
            event.payload = { result: result };
            const turn = flashData.lastLaunchPlan?.details?.level_rotation_turn;
            if (mode === 'practice' && turn) event.payload.level_rotation_turn = turn;
        }
        const eventId = tracker.trackModeSessionComplete(event);
        if (!eventId || typeof tracker.flush !== 'function') {
            return;
        }
        try {
            const flushResult = tracker.flush();
            if (flushResult && typeof flushResult.catch === 'function') {
                flushResult.catch(function () { /* progress remains journaled for retry */ });
            }
        } catch (_) {
            // Results rendering must not be blocked by a progress transport error.
        }
    }

    function shouldTrackModeSessionCompletionForProgress() {
        if (!State || !State.isGenderMode) {
            return true;
        }

        const genderMode = root.LLFlashcards && root.LLFlashcards.Modes && root.LLFlashcards.Modes.Gender;
        if (!genderMode || typeof genderMode.shouldTrackModeSessionCompletion !== 'function') {
            return true;
        }

        try {
            return genderMode.shouldTrackModeSessionCompletion() !== false;
        } catch (_) {
            return true;
        }
    }

    function buildModeIconElement(mode, fallbackEmoji) {
        const ui = getModeUiConfig(mode);
        const svg = String(ui && ui.svg ? ui.svg : '').trim();
        if (svg) {
            const $icon = $('<span>', { class: 'll-vocab-lesson-mode-icon', 'aria-hidden': 'true' });
            $icon.html(svg);
            return $icon;
        }
        const emoji = String(ui && ui.icon ? ui.icon : (fallbackEmoji || modeIconFallback(mode))).trim();
        if (!emoji) {
            return null;
        }
        return $('<span>', {
            class: 'll-vocab-lesson-mode-icon',
            'aria-hidden': 'true',
            'data-emoji': emoji
        });
    }

    function styleFollowupButton($button) {
        if (!$button || !$button.length) { return; }
        $button
            .removeClass('quiz-mode-button')
            .removeClass('ghost')
            .addClass('ll-study-btn ll-vocab-lesson-mode-button ll-study-followup-mode-button');
    }

    function setModeActionButtonContent($button, mode, labelText, fallbackEmoji) {
        if (!$button || !$button.length) { return; }
        styleFollowupButton($button);
        $button.attr('data-ll-results-mode', normalizeProgressMode(mode) || null).empty();
        const $icon = buildModeIconElement(mode, fallbackEmoji);
        if ($icon) {
            $button.append($icon);
        }
        $button.append($('<span>', {
            class: 'll-vocab-lesson-mode-label',
            text: String(labelText || '').trim()
        }));
    }

    function setRedoActionButtonContent($button, labelText) {
        setModeActionButtonContent($button, '', labelText, '↻');
    }

    function isVocabLessonLaunchContext() {
        const data = root.llToolsFlashcardsData || {};
        const context = String(data.launchContext || data.launch_context || '').trim().toLowerCase();
        return context === 'vocab_lesson';
    }

    function getNextModeInLessonSequence(currentMode, genderAllowed, practiceAllowed) {
        const key = normalizeProgressMode(currentMode) || 'practice';
        const nextModes = {
            learning: ['practice', 'gender', 'listening', 'self-check'],
            practice: ['gender', 'listening', 'self-check', 'learning'],
            gender: ['listening', 'self-check', 'practice', 'learning'],
            listening: ['self-check', 'practice', 'learning', 'gender'],
            'self-check': ['practice', 'learning', 'gender', 'listening']
        };
        const sequence = nextModes[key] || nextModes.practice;
        for (let step = 0; step < sequence.length; step += 1) {
            const mode = sequence[step];
            if (mode === 'practice' && !practiceAllowed) continue;
            if (mode === 'gender' && !genderAllowed) continue;
            if (mode === 'learning' && !isLearningSupportedForResults()) continue;
            if (isResultModeAllowed(mode)) return mode;
        }
        return '';
    }

    function triggerModeRestart(mode) {
        const key = normalizeProgressMode(mode);
        const selectorByMode = {
            practice: '#restart-practice-mode',
            learning: '#restart-learning-mode',
            listening: '#restart-listening-mode',
            'self-check': '#restart-self-check-mode',
            gender: '#restart-gender-mode'
        };
        const selector = selectorByMode[key] || selectorByMode.practice;
        const $button = $(selector);
        if ($button.length) {
            $button.trigger('click');
            return;
        }

        const main = root.LLFlashcards && root.LLFlashcards.Main;
        if (main && typeof main.switchMode === 'function') {
            main.switchMode(key || 'practice');
        }
    }

    function renderVocabLessonResultsActions(currentMode, genderAllowed, practiceAllowed) {
        if (!isVocabLessonLaunchContext()) {
            return false;
        }
        const $actions = $('#ll-study-results-actions');
        if (!$actions.length) {
            return false;
        }

        const normalizedCurrentMode = normalizeProgressMode(currentMode) || 'practice';
        const nextMode = getNextModeInLessonSequence(normalizedCurrentMode, !!genderAllowed, practiceAllowed);
        const $same = $('#ll-study-results-same-chunk');
        const $different = $('#ll-study-results-different-chunk');
        const $next = $('#ll-study-results-next-chunk');
        const $suggestion = $('#ll-study-results-suggestion');

        if ($same.length) {
            const repeatLabel = ($same.attr('data-default-label') || $same.text() || 'Repeat').trim();
            $same.attr('data-default-label', repeatLabel);
            setRedoActionButtonContent($same, repeatLabel);
            $same.show().prop('disabled', false);
            $same.off('click.llLessonResults').on('click.llLessonResults', function (e) {
                e.preventDefault();
                triggerModeRestart(normalizedCurrentMode);
            });
        }

        if ($different.length && !nextMode) {
            $different.hide().off('click.llLessonResults');
        }
        if ($different.length && nextMode) {
            setModeActionButtonContent(
                $different,
                nextMode,
                modeLabel(nextMode),
                modeIconFallback(nextMode)
            );
            $different.show().prop('disabled', false);
            $different.off('click.llLessonResults').on('click.llLessonResults', function (e) {
                e.preventDefault();
                triggerModeRestart(nextMode);
            });
        }

        if ($next.length) {
            $next.hide().prop('disabled', false).off('click.llLessonResults');
        }
        if ($suggestion.length) {
            $suggestion.text('').hide();
        }

        $('#quiz-mode-buttons').hide();
        $('#ll-gender-results-actions').hide();
        $('#restart-quiz').hide();
        $actions.show();
        return true;
    }

    function emitResultsShown(extra) {
        ['practice', 'learning', 'self-check', 'gender', 'listening'].forEach(function (mode) {
            if (!isResultModeAllowed(mode)) $('#restart-' + mode + '-mode').hide();
        });
        try {
            const payload = Object.assign(
                { mode: getCurrentResultsMode() },
                (extra && typeof extra === 'object') ? extra : {}
            );
            $(document).trigger('lltools:flashcard-results-shown', [payload]);
        } catch (_) { /* no-op */ }
    }

    function showGuestLessonAccount() {
        const account = (root.llWordsetPageData || {}).guestLessonAccount || (root.llToolsFlashcardsData || {}).guestLessonAccount;
        if (!account || !account.url || !account.label) return;
        const links = document.createDocumentFragment();
        function addLink(url, label) {
            const link = document.createElement('a');
            link.className = 'll-results-guest-account';
            link.textContent = label;
            link.href = url;
            if (root.self !== root.top) link.target = '_top';
            links.appendChild(link);
        }
        if (account.loginUrl && account.loginLabel) addLink(account.loginUrl, account.loginLabel);
        addLink(account.url, account.label);
        $('#quiz-results-message').after(links);
    }

    function hideResults() {
        $('#quiz-results .ll-results-guest-account').remove();
        $('#ll-tools-flashcard-quiz-popup, #quiz-results').removeClass('ll-tools-error-state');
        $('#quiz-results').hide();
        $('#restart-quiz').hide();
        $('#quiz-mode-buttons').hide();
        $('#restart-practice-mode, #restart-learning-mode, #restart-self-check-mode, #restart-gender-mode').show();
        $('#restart-listening-mode').hide();
        $('#ll-gender-results-actions').hide();
        $('#ll-gender-next-activity, #ll-gender-next-chunk').hide();
        $('#ll-study-results-actions').hide();
        $('#ll-study-results-suggestion').hide().empty();
        $('#ll-study-results-same-chunk, #ll-study-results-different-chunk, #ll-study-results-next-chunk')
            .hide()
            .off('click.llLessonResults');
        hideGenderResultsProgressSummary();
        removeCompletionCheckmark();
        $('#ll-tools-flashcard').show();
        $('#quiz-results-categories').hide().empty();
        resetLearningResultsButtonLabel();
        resetGenderResultsButtonLabel();
    }

    function showResults() {
        $('#quiz-results .ll-results-guest-account').remove();
        $('#quiz-results').removeClass('ll-pre-reader-results--empty');
        const msgs = root.llToolsFlashcardsMessages || {};
        const State = root.LLFlashcards.State;
        const firstShowing = !State.modeSessionCompleteTracked;
        const childFeedback = root.LLToolsChildFeedback;
        $('#ll-tools-flashcard-quiz-popup, #quiz-results').removeClass('ll-tools-error-state');
        if (State && !State.modeSessionCompleteTracked && shouldTrackModeSessionCompletionForProgress()) {
            trackModeSessionCompletionForProgress(getCurrentResultsMode());
            State.modeSessionCompleteTracked = true;
        }
        const learningAllowed = isLearningSupportedForResults();
        const genderAllowed = isGenderSupportedForResults();
        const practiceAllowed = root.LLFlashcards.Selection?.isPracticeSupportedForCategories?.(getResultCategoryNames()) ?? true;
        let categoriesForDisplay = getCategoryNamesForDisplay();
        const previewLimitRaw = Number(root.llToolsFlashcardsData && root.llToolsFlashcardsData.resultsCategoryPreviewLimit);
        const previewLimit = Number.isFinite(previewLimitRaw) && previewLimitRaw > 0
            ? Math.floor(previewLimitRaw)
            : DEFAULT_RESULTS_CATEGORY_PREVIEW_LIMIT;
        const renderCategories = function (shouldShow) {
            const $el = $('#quiz-results-categories');
            if (!$el.length) return;
            if (!shouldShow || !categoriesForDisplay.length) {
                $el.hide().empty();
                return;
            }

            const visible = categoriesForDisplay.slice(0, previewLimit);
            const hidden = categoriesForDisplay.slice(previewLimit);
            const pillsHtml = visible.map(function (name) {
                const safeName = escapeHtml(name);
                return '<span class="ll-results-category-pill" title="' + safeName + '">' +
                    '<span class="ll-results-category-pill-text">' + safeName + '</span>' +
                    '</span>';
            });

            if (hidden.length) {
                const hiddenNamesTitle = escapeHtml(hidden.join(', '));
                pillsHtml.push(
                    '<span class="ll-results-category-pill ll-results-category-pill--more" title="' + hiddenNamesTitle + '">+' + hidden.length + '</span>'
                );
            }

            $el.attr('aria-label', categoriesForDisplay.join(', ')).html(pillsHtml.join('')).show();
        };

        $('#ll-tools-prompt').hide().empty();
        $('#ll-tools-flashcard').empty().hide();
        $('#ll-quiz-star-row').hide();
        // Hide listening mode controls if present
        $('#ll-tools-listening-controls').hide();
        removeCompletionCheckmark();
        resetLearningResultsButtonLabel();
        resetGenderResultsButtonLabel();
        $('#ll-gender-results-actions').hide();
        $('#ll-gender-next-activity, #ll-gender-next-chunk').hide();
        $('#ll-study-results-actions').hide();
        $('#ll-study-results-suggestion').hide().empty();
        $('#ll-study-results-same-chunk, #ll-study-results-different-chunk, #ll-study-results-next-chunk').hide();
        hideGenderResultsProgressSummary();

        let quizSilenced = Promise.resolve();
        if (root.FlashcardAudio) {
            try {
                const pausePromise = typeof root.FlashcardAudio.pauseAllAudio === 'function'
                    ? root.FlashcardAudio.pauseAllAudio()
                    : null;
                quizSilenced = Promise.resolve(pausePromise).catch(err => console.warn('Audio pause failed during results display:', err));
            } catch (err) {
                console.warn('Error pausing audio during results display:', err);
            }

            if (typeof root.FlashcardAudio.startNewSession === 'function') {
                const newSession = root.FlashcardAudio.startNewSession().catch(err => {
                    console.warn('Audio cleanup session failed during results display:', err);
                });
                quizSilenced = Promise.all([quizSilenced, newSession]);
            }
        }

        // Keep results mode buttons available.

        if (State.isLearningMode) {
            // Insert checkmark BEFORE the title
            $('#quiz-results-title').text(msgs.learningComplete || 'Learning Complete!');

            insertCompletionCheckmark();

            const learning = root.LLFlashcards && root.LLFlashcards.Modes && root.LLFlashcards.Modes.Learning;
            const progress = (learning && typeof learning.getSetProgress === 'function')
                ? learning.getSetProgress()
                : { current: 1, total: 1, hasNext: false };
            const hasNextSet = !!(progress && progress.hasNext);
            if (hasNextSet) {
                const nextSetNumber = (progress.current || 0) + 1;
                const totalSets = progress.total || nextSetNumber;
                const promptTemplate = msgs.learningContinuePrompt || 'Great work. Continue with set %1$d of %2$d?';
                const prompt = formatTemplate(promptTemplate, [nextSetNumber, totalSets]);
                $('#quiz-results-message').text(prompt).show();
                setLearningResultsButtonLabel(msgs.learningContinueButton || 'Continue Learning');
            } else {
                $('#quiz-results-message').hide();
                resetLearningResultsButtonLabel();
            }
            $('#correct-count').parent().hide();
            $('#quiz-results').show();
            $('#restart-quiz').hide();
            $('#quiz-mode-buttons').show();
            $('#restart-learning-mode, #restart-self-check-mode').show();
            $('#restart-practice-mode').toggle(practiceAllowed);
            if (genderAllowed) {
                $('#restart-gender-mode').show();
            } else {
                $('#restart-gender-mode').hide();
            }
            $('#restart-listening-mode').hide();
            Dom.hideLoading();
            $('#ll-tools-repeat-flashcard').hide();
            $('#ll-tools-category-stack, #ll-tools-category-display').hide();
            $('#ll-tools-learning-progress').hide();
            renderCategories(true);

            const dailyResult = learning?.getDailyLearnResults?.();
            const totalWords = dailyResult?.total ?? Object.keys(State.wordCorrectCounts).length;
            const completedWords = dailyResult?.correct ?? Object.values(State.wordCorrectCounts).filter(count => count >= State.MIN_CORRECT_COUNT).length;
            if (!hasNextSet && totalWords > 0 && completedWords === totalWords) showGuestLessonAccount();

            if (completedWords === totalWords) {
                const childCelebration = totalWords > 0 && celebrateChildCompletion(childFeedback, quizSilenced, firstShowing);
                if (!childCelebration) Effects.startConfetti();
            }
            renderVocabLessonResultsActions('learning', genderAllowed, practiceAllowed);
            emitResultsShown({ total: totalWords, correct: completedWords });
            return;
        }

        // Listening rewards follow a fully played round.
        if (State.isListeningMode) {
            const msgs2 = root.llToolsFlashcardsMessages || {};
            $('#quiz-results-title').text(msgs2.listeningComplete || 'Listening Complete');
            insertCompletionCheckmark();
            $('#quiz-results-message').hide();
            $('#correct-count').parent().hide();
            $('#quiz-results-categories').show();
            $('#quiz-results').show();
            $('#restart-quiz').hide();
            // Only show the replay listening button; hide the cross-mode buttons here
            $('#quiz-mode-buttons').show();
            $('#restart-practice-mode').hide();
            $('#restart-learning-mode').hide();
            $('#restart-self-check-mode').hide();
            $('#restart-gender-mode').hide();
            $('#restart-listening-mode').show();
            Dom.hideLoading();
            $('#ll-tools-repeat-flashcard').hide();
            $('#ll-tools-category-stack, #ll-tools-category-display').hide();
            $('#ll-tools-learning-progress').hide();
            renderCategories(true);
            renderVocabLessonResultsActions('listening', genderAllowed, practiceAllowed);
            if (root.LLFlashcards.Modes?.Listening?.hasPlayedFullRound?.()) {
                celebrateChildCompletion(childFeedback, quizSilenced, firstShowing);
            }
            emitResultsShown({ total: 0, correct: 0 });
            return;
        }

        if (State.isGenderMode) {
            const genderMode = root.LLFlashcards && root.LLFlashcards.Modes && root.LLFlashcards.Modes.Gender;
            const actions = (genderMode && typeof genderMode.getResultsActions === 'function')
                ? genderMode.getResultsActions()
                : null;
            const progressSummary = (genderMode && typeof genderMode.getResultsProgressSummary === 'function')
                ? genderMode.getResultsProgressSummary()
                : null;
            if (genderMode && typeof genderMode.getResultsCategoryNames === 'function') {
                try {
                    const chunkCategories = genderMode.getResultsCategoryNames();
                    if (Array.isArray(chunkCategories) && chunkCategories.length) {
                        categoriesForDisplay = getCategoryNamesForDisplay(chunkCategories);
                    }
                } catch (_) { /* no-op */ }
            }
            const title = (actions && actions.title) ? actions.title : (msgs.genderResultsTitle || 'Gender Round Complete');
            const message = (actions && actions.message) ? actions.message : (msgs.genderResultsMessage || '');
            const primaryLabel = (actions && actions.primary && actions.primary.label)
                ? actions.primary.label
                : (msgs.genderNextActivity || 'Next');
            const secondaryLabel = (actions && actions.secondary && actions.secondary.label)
                ? actions.secondary.label
                : (msgs.genderNextChunk || 'Next Set');
            const hasSecondary = !!(actions && actions.secondary);

            $('#quiz-results-title').text(title);
            if (message) {
                $('#quiz-results-message').text(message).show();
            } else {
                $('#quiz-results-message').hide();
            }
            $('#correct-count').parent().hide();
            $('#quiz-results').show();
            $('#restart-quiz').hide();
            $('#quiz-mode-buttons').hide();
            $('#restart-practice-mode, #restart-learning-mode, #restart-self-check-mode, #restart-gender-mode, #restart-listening-mode').hide();
            setGenderResultsButtonLabel(primaryLabel);

            const $genderActions = $('#ll-gender-results-actions');
            if ($genderActions.length) {
                $('#ll-gender-next-activity').text(primaryLabel).show();
                if (hasSecondary) {
                    $('#ll-gender-next-chunk').text(secondaryLabel).show();
                } else {
                    $('#ll-gender-next-chunk').hide();
                }
                $genderActions.show();
            } else {
                // Fallback for legacy templates that do not render gender action buttons.
                $('#quiz-mode-buttons').show();
                $('#restart-practice-mode, #restart-learning-mode, #restart-self-check-mode, #restart-listening-mode').hide();
                $('#restart-gender-mode').show();
            }

            Dom.hideLoading();
            $('#ll-tools-repeat-flashcard').hide();
            $('#ll-tools-category-stack, #ll-tools-category-display').hide();
            $('#ll-tools-learning-progress').hide();
            renderCategories(true);
            renderGenderResultsProgressSummary(progressSummary);
            renderVocabLessonResultsActions('gender', genderAllowed, practiceAllowed);
            emitResultsShown({ total: 0, correct: 0 });
            return;
        }

        // Practice mode: hide learning progress bar
        $('#ll-tools-learning-progress').hide();

        const total = State.quizResults.correctOnFirstTry + State.quizResults.incorrect.length;

        if (total === 0) {
            // This usually means no questions were shown (e.g., "starred only" but nothing is starred in this selection).
            const prefs = root.llToolsStudyPrefs || {};
            const flashData = root.llToolsFlashcardsData || {};
            const modeRaw = (
                (State && State.starModeOverride) ||
                flashData.starModeOverride ||
                prefs.starMode ||
                prefs.star_mode ||
                flashData.starMode ||
                flashData.star_mode ||
                'normal'
            );
            const starMode = normalizeStarMode(modeRaw);
            const starredIds = Array.isArray(prefs.starredWordIds) ? prefs.starredWordIds : [];

            $('#quiz-results-title').text(msgs.somethingWentWrong || 'Something went wrong');
            if (Util.isPreReader?.()) $('#quiz-results').addClass('ll-pre-reader-results--empty');
            const fallbackMsg = (starMode === 'only')
                ? (
                    starredIds.length
                        ? "No questions were shown. You're using “Starred only”, but none of your starred words are in this quiz selection."
                        : "No questions were shown. You're using “Starred only”, but you don't have any starred words yet."
                )
                : 'No questions were shown for this quiz selection.';
            $('#quiz-results-message').text(fallbackMsg).show();
            $('#correct-count').parent().hide();
            $('#quiz-results').show();

            Dom.hideLoading();
            $('#ll-tools-repeat-flashcard').hide();
            $('#ll-tools-category-stack, #ll-tools-category-display').hide();

            // Keep the mode buttons available so the user can retry without being stuck.
            $('#restart-quiz').show();
            $('#quiz-mode-buttons').show();
            $('#restart-practice-mode').toggle(practiceAllowed);
            if (learningAllowed) {
                $('#restart-learning-mode').show();
            } else {
                $('#restart-learning-mode').hide();
            }
            $('#restart-self-check-mode').show();
            if (genderAllowed) {
                $('#restart-gender-mode').show();
            } else {
                $('#restart-gender-mode').hide();
            }
            $('#restart-listening-mode').hide();
            renderCategories(true);

            // Avoid playing feedback if the widget is closing/idle
            try {
                var isClosing = false;
                try { isClosing = !!(State && typeof State.is === 'function' && State.is(State.STATES.CLOSING)); } catch (_) { isClosing = false; }
                if (!isClosing && State && State.widgetActive && root.FlashcardAudio && typeof root.FlashcardAudio.playFeedback === 'function') {
                    root.FlashcardAudio.playFeedback(false, null, null);
                }
            } catch (_) { }
            renderVocabLessonResultsActions(getCurrentResultsMode(), genderAllowed, practiceAllowed);
            emitResultsShown({ total: 0, correct: 0 });
            return;
        }

        $('#quiz-results').show();
        Dom.hideLoading();
        $('#ll-tools-repeat-flashcard').hide();
        $('#ll-tools-category-stack, #ll-tools-category-display').hide();

        $('#correct-count').text(State.quizResults.correctOnFirstTry);
        $('#total-questions').text(total);
        $('#correct-count').parent().show();
        $('#restart-quiz').hide();
        $('#quiz-mode-buttons').show();
        $('#restart-practice-mode').toggle(practiceAllowed);
        if (learningAllowed) {
            $('#restart-learning-mode').show();
        } else {
            $('#restart-learning-mode').hide();
        }
        $('#restart-self-check-mode').show();
        if (genderAllowed) {
            $('#restart-gender-mode').show();
        } else {
            $('#restart-gender-mode').hide();
        }
        $('#restart-listening-mode').hide();
        if (Util.isPreReader?.()) insertCompletionCheckmark();
        else removeCompletionCheckmark();
        renderCategories(true);

        const ratio = total > 0 ? (State.quizResults.correctOnFirstTry / total) : 0;
        const $title = $('#quiz-results-title'), $msg = $('#quiz-results-message');

        if (ratio === 1) { $title.text(msgs.perfect || 'Perfect!'); $msg.hide(); }
        else if (ratio >= 0.7) { $title.text(msgs.goodJob || 'Good job!'); $msg.hide(); }
        else {
            $title.text(msgs.keepPracticingTitle || 'Keep practicing!');
            $msg.text(msgs.keepPracticingMessage || "You're on the right track...").css({ fontSize: '14px', marginTop: '10px', color: '#555' }).show();
        }

        const childCelebration = getCurrentResultsMode() === 'practice'
            && celebrateChildCompletion(childFeedback, quizSilenced, firstShowing);
        if (!childCelebration && ratio >= 0.7) Effects.startConfetti();
        renderVocabLessonResultsActions(getCurrentResultsMode(), genderAllowed, practiceAllowed);
        if (total > 0) showGuestLessonAccount();
        emitResultsShown({ total: total, correct: State.quizResults.correctOnFirstTry });
    }

    root.LLFlashcards = root.LLFlashcards || {};
    root.LLFlashcards.Results = { showResults, hideResults };
})(window, jQuery);
