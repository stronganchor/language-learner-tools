(function (root, $) {
    'use strict';
    // Prevent double-loading this file
    if (window.__LLFlashcardsMainLoaded) { return; }
    window.__LLFlashcardsMainLoaded = true;

    const { Util, State, Dom, Effects, Selection, Cards, Results, StateMachine } = root.LLFlashcards;
    const { STATES } = State;

    // Timer & Session guards
    let __LLTimers = new Set();
    let __LLSession = 0;
    let roundMediaGeneration = 0;
    let loadingRoundMedia = null;
    let quizPageHidden = false;
    let closingCleanupPromise = null;
    let initInProgressPromise = null; // prevents concurrent initializations
    let __LastWordsetKey = null;
    let settingsHandlersBound = false;
    let savePrefsTimer = null;
    let savePrefsQueued = false;
    let savePrefsInFlightRequest = null;
    let savePrefsRequestToken = 0;
    let savePrefsLatestToken = 0;
    const pendingOfflinePrefWrites = new Map();
    let offlineSpeedEdited = false;
    let firstRoundRecoveryAttempts = 0;
    let sessionWordFilterRecoveryAttempts = 0;
    let practiceProgressMinDisplayRatio = 0;
    let logicalSessionContinuationPromise = null;
    let initialCategoryWarmupRetryToken = 0;
    const flashcardInteractionGuard = {
        active: false,
        historyActive: false,
        historyToken: 0,
        listenersBound: false,
        suppressNextPopstate: false,
        suppressResetTimer: null,
        pinchDistance: 0
    };

    function notifyRoundMediaVisibility() {
        if (!loadingRoundMedia) return;
        if (document.hidden || quizPageHidden) {
            loadingRoundMedia.interrupted = true;
        } else if (loadingRoundMedia.onReturn) {
            const resume = loadingRoundMedia.onReturn;
            loadingRoundMedia.onReturn = null;
            resume();
        }
    }
    document.addEventListener('visibilitychange', notifyRoundMediaVisibility);
    root.addEventListener('pagehide', function () {
        quizPageHidden = true;
        notifyRoundMediaVisibility();
    });
    root.addEventListener('pageshow', function () {
        quizPageHidden = false;
        notifyRoundMediaVisibility();
    });

    function normalizePromptType(promptType) {
        return String(promptType || '').trim().toLowerCase() || 'audio';
    }

    function promptTypeHasAudio(promptType) {
        if (Util && typeof Util.promptTypeHasAudio === 'function') {
            return !!Util.promptTypeHasAudio(promptType);
        }
        const normalized = normalizePromptType(promptType);
        return normalized === 'audio'
            || normalized === 'audio_text_translation'
            || normalized === 'audio_text_title'
            || normalized === 'image_audio';
    }

    function promptTypeHasImage(promptType) {
        if (Util && typeof Util.promptTypeHasImage === 'function') {
            return !!Util.promptTypeHasImage(promptType);
        }
        const normalized = normalizePromptType(promptType);
        return normalized === 'image'
            || normalized === 'image_audio'
            || normalized === 'image_text_translation'
            || normalized === 'image_text_title';
    }

    // Keep focus and background isolation state for both the category selector
    // and the quiz dialog. The quiz itself is portaled below to preserve the
    // established full-screen presentation across themes and viewport sizes.
    const inlineQuizDialogState = {
        dialog: null,
        opener: null,
        background: [],
        listenersBound: false
    };

    function isInlineDialogFocusable(element) {
        if (!element || typeof element.focus !== 'function') {
            return false;
        }
        if (element.hidden || element.getAttribute('aria-hidden') === 'true' || element.hasAttribute('disabled')) {
            return false;
        }
        if (typeof element.getClientRects === 'function' && element.getClientRects().length === 0) {
            return false;
        }
        try {
            const style = root.getComputedStyle ? root.getComputedStyle(element) : null;
            if (style && (style.display === 'none' || style.visibility === 'hidden')) {
                return false;
            }
        } catch (_) { /* no-op */ }
        return !element.closest('[inert]');
    }

    function getInlineDialogFocusables(dialog) {
        if (!dialog || typeof dialog.querySelectorAll !== 'function') {
            return [];
        }
        const selector = [
            'a[href]',
            'area[href]',
            'button:not([disabled])',
            'input:not([disabled]):not([type="hidden"])',
            'select:not([disabled])',
            'textarea:not([disabled])',
            'iframe',
            '[contenteditable=""]',
            '[contenteditable="true"]',
            '[tabindex]:not([tabindex="-1"])'
        ].join(',');
        return Array.from(dialog.querySelectorAll(selector)).filter(isInlineDialogFocusable);
    }

    function restoreInlineDialogBackground() {
        inlineQuizDialogState.background.forEach(function (record) {
            const element = record.element;
            if (!element) {
                return;
            }
            if (record.hadInert) {
                element.setAttribute('inert', record.inertValue);
            } else {
                element.removeAttribute('inert');
            }
            if (record.hadAriaHidden) {
                element.setAttribute('aria-hidden', record.ariaHiddenValue);
            } else {
                element.removeAttribute('aria-hidden');
            }
        });
        inlineQuizDialogState.background = [];
    }

    function isolateInlineDialogBackground(dialog) {
        const doc = root.document;
        if (!doc || !doc.body || !dialog) {
            return;
        }
        const popupRoot = dialog.closest('#ll-tools-flashcard-popup') || dialog;
        let activeBranch = popupRoot;

        // Isolate every sibling along the active branch up to <body>. This works
        // before the first quiz launch and after the established portal move.
        while (activeBranch && activeBranch !== doc.body) {
            const parent = activeBranch.parentElement;
            if (!parent) {
                break;
            }
            Array.from(parent.children).forEach(function (element) {
                if (element === activeBranch) {
                    return;
                }
                const tagName = String(element.tagName || '').toLowerCase();
                if (tagName === 'script' || tagName === 'style' || tagName === 'link' || tagName === 'template') {
                    return;
                }
                inlineQuizDialogState.background.push({
                    element: element,
                    hadInert: element.hasAttribute('inert'),
                    inertValue: element.getAttribute('inert') || '',
                    hadAriaHidden: element.hasAttribute('aria-hidden'),
                    ariaHiddenValue: element.getAttribute('aria-hidden') || ''
                });
                element.setAttribute('inert', '');
                element.setAttribute('aria-hidden', 'true');
            });
            activeBranch = parent;
        }
    }

    function focusInlineQuizDialog(dialog, initialFocusSelector) {
        if (!dialog) {
            return;
        }
        let target = null;
        if (initialFocusSelector) {
            try {
                target = dialog.querySelector(initialFocusSelector);
            } catch (_) { /* no-op */ }
        }
        if (!isInlineDialogFocusable(target)) {
            target = getInlineDialogFocusables(dialog)[0] || dialog;
        }
        try {
            target.focus({ preventScroll: true });
        } catch (_) {
            try { target.focus(); } catch (_ignore) { /* no-op */ }
        }
    }

    function onInlineQuizDialogKeydown(event) {
        const dialog = inlineQuizDialogState.dialog;
        if (!dialog || event.defaultPrevented || event.key !== 'Tab') {
            return;
        }
        const focusables = getInlineDialogFocusables(dialog);
        if (!focusables.length) {
            event.preventDefault();
            focusInlineQuizDialog(dialog);
            return;
        }
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        const active = root.document.activeElement;
        if (event.shiftKey && (active === first || !dialog.contains(active))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (active === last || !dialog.contains(active))) {
            event.preventDefault();
            first.focus();
        }
    }

    function onInlineQuizDialogFocusIn(event) {
        const dialog = inlineQuizDialogState.dialog;
        if (!dialog || dialog.contains(event.target)) {
            return;
        }
        focusInlineQuizDialog(dialog, '#ll-tools-close-flashcard, #ll-tools-close-category-selection');
    }

    function bindInlineQuizDialogListeners() {
        if (inlineQuizDialogState.listenersBound || !root.document) {
            return;
        }
        inlineQuizDialogState.listenersBound = true;
        root.document.addEventListener('keydown', onInlineQuizDialogKeydown, true);
        root.document.addEventListener('focusin', onInlineQuizDialogFocusIn, true);
    }

    function unbindInlineQuizDialogListeners() {
        if (!inlineQuizDialogState.listenersBound || !root.document) {
            return;
        }
        inlineQuizDialogState.listenersBound = false;
        root.document.removeEventListener('keydown', onInlineQuizDialogKeydown, true);
        root.document.removeEventListener('focusin', onInlineQuizDialogFocusIn, true);
    }

    function shouldPortalQuizDialog(dialog) {
        if (!dialog || dialog.id !== 'll-tools-flashcard-quiz-popup') {
            return false;
        }

        const data = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
            ? root.llToolsFlashcardsData
            : {};
        if (data.isEmbed || data.is_embed) {
            return false;
        }

        try {
            return root.self === root.top;
        } catch (_) {
            return false;
        }
    }

    function setQuizModePresentation(mode) {
        const $dialog = $('#ll-tools-flashcard-quiz-popup');
        $dialog.attr('data-ll-active-quiz-mode', mode || null);
        $dialog.toggleClass('ll-quiz-pre-reader', !!Util?.isPreReader?.());
        $dialog.toggleClass('ll-practice-layout', mode === 'practice' && shouldPortalQuizDialog($dialog[0]));
    }

    function activateInlineQuizDialog(dialog, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (typeof dialog === 'string' && root.document) {
            dialog = root.document.querySelector(dialog);
        }
        if (!dialog) {
            return false;
        }

        // The pre-6.6.98 top-level quiz presentation lived directly under
        // <body>. Keep that placement so page/container theme rules and
        // compact-layout variables cannot unexpectedly restyle the full-screen
        // quiz. Embedded quizzes remain inline; in a top-level runtime the
        // shared root keeps this body-level placement if categories reopen.
        if (shouldPortalQuizDialog(dialog) && root.document && root.document.body) {
            const popupRoot = dialog.closest('#ll-tools-flashcard-popup');
            if (popupRoot && popupRoot.parentElement !== root.document.body) {
                root.document.body.appendChild(popupRoot);
            }
        }

        if (!inlineQuizDialogState.opener) {
            const candidate = opts.opener || (root.document ? root.document.activeElement : null);
            if (candidate && candidate !== root.document.body && !dialog.contains(candidate)) {
                inlineQuizDialogState.opener = candidate;
            }
        }

        if (inlineQuizDialogState.dialog && inlineQuizDialogState.dialog !== dialog) {
            inlineQuizDialogState.dialog.setAttribute('aria-hidden', 'true');
        }
        restoreInlineDialogBackground();
        inlineQuizDialogState.dialog = dialog;
        dialog.setAttribute('aria-hidden', 'false');
        isolateInlineDialogBackground(dialog);
        bindInlineQuizDialogListeners();
        focusInlineQuizDialog(
            dialog,
            opts.initialFocus || '#ll-tools-close-flashcard, #ll-tools-close-category-selection'
        );
        return true;
    }

    function deactivateInlineQuizDialog(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const dialog = inlineQuizDialogState.dialog;
        if (dialog) {
            dialog.setAttribute('aria-hidden', 'true');
        }
        inlineQuizDialogState.dialog = null;
        restoreInlineDialogBackground();
        unbindInlineQuizDialogListeners();

        const opener = inlineQuizDialogState.opener;
        inlineQuizDialogState.opener = null;
        if (opts.restoreFocus === false || !opener || !opener.isConnected || typeof opener.focus !== 'function') {
            return;
        }
        try {
            opener.focus({ preventScroll: true });
        } catch (_) {
            try { opener.focus(); } catch (_ignore) { /* no-op */ }
        }
    }

    root.LLToolsQuizDialog = {
        activate: activateInlineQuizDialog,
        deactivate: deactivateInlineQuizDialog,
        activeDialog: function () {
            return inlineQuizDialogState.dialog;
        }
    };

    function setQuizGuardPageClass(enabled) {
        const doc = root.document;
        if (!doc) { return; }

        const method = enabled ? 'add' : 'remove';
        try {
            if (doc.body && doc.body.classList) {
                doc.body.classList[method]('ll-tools-quiz-guard-active');
            }
            if (doc.documentElement && doc.documentElement.classList) {
                doc.documentElement.classList[method]('ll-tools-quiz-guard-active');
            }
        } catch (_) { /* no-op */ }
    }

    function clearFlashcardPopstateSuppression() {
        if (flashcardInteractionGuard.suppressResetTimer) {
            clearTimeout(flashcardInteractionGuard.suppressResetTimer);
            flashcardInteractionGuard.suppressResetTimer = null;
        }
        flashcardInteractionGuard.suppressNextPopstate = false;
    }

    function scheduleFlashcardPopstateSuppressionReset() {
        if (flashcardInteractionGuard.suppressResetTimer) {
            clearTimeout(flashcardInteractionGuard.suppressResetTimer);
        }
        flashcardInteractionGuard.suppressResetTimer = setTimeout(function () {
            flashcardInteractionGuard.suppressResetTimer = null;
            flashcardInteractionGuard.suppressNextPopstate = false;
        }, 600);
    }

    function isEditableEventTarget(target) {
        if (!target || typeof target.closest !== 'function') {
            return false;
        }

        if (target.isContentEditable) {
            return true;
        }

        const contentEditable = target.closest('[contenteditable=""], [contenteditable="true"], [contenteditable="plaintext-only"], textarea');
        if (contentEditable) {
            return true;
        }

        const input = target.closest('input');
        if (!input) {
            return false;
        }

        if (input.disabled || input.readOnly) {
            return false;
        }

        const type = String(input.type || 'text').toLowerCase();
        return !['button', 'submit', 'reset', 'checkbox', 'radio', 'range', 'color', 'file', 'image', 'hidden'].includes(type);
    }

    function isFlashcardPopupVisible() {
        const doc = root.document;
        const popup = doc ? doc.getElementById('ll-tools-flashcard-quiz-popup') : null;
        if (!popup) {
            return false;
        }

        try {
            const style = root.getComputedStyle ? root.getComputedStyle(popup) : null;
            if (style) {
                return style.display !== 'none' && style.visibility !== 'hidden';
            }
        } catch (_) { /* no-op */ }

        return true;
    }

    function isFlashcardGuardActive() {
        return !!flashcardInteractionGuard.active && !!State.widgetActive && isFlashcardPopupVisible();
    }

    function getFlashcardCloseConfirmMessage() {
        const messages = (root.llToolsFlashcardsMessages && typeof root.llToolsFlashcardsMessages === 'object')
            ? root.llToolsFlashcardsMessages
            : {};
        const raw = messages.closeQuizConfirm || messages.close_quiz_confirm;
        return String(raw || 'Exit this activity? Completed rounds are saved, but this activity will restart.');
    }

    function getMessage(key, fallback) {
        return (Util && typeof Util.getMessage === 'function')
            ? Util.getMessage(key, fallback)
            : String(fallback || '').trim();
    }

    function pushFlashcardHistoryState() {
        if (!root.history || typeof root.history.pushState !== 'function') {
            return false;
        }

        flashcardInteractionGuard.historyToken += 1;

        try {
            const currentState = (root.history.state && typeof root.history.state === 'object')
                ? Object.assign({}, root.history.state)
                : {};
            currentState.llFlashcardPopupGuard = flashcardInteractionGuard.historyToken;
            root.history.pushState(currentState, root.document ? root.document.title : '', root.location.href);
            flashcardInteractionGuard.historyActive = true;
            return true;
        } catch (_) {
            return false;
        }
    }

    function consumeFlashcardHistoryState() {
        if (!flashcardInteractionGuard.historyActive || !root.history || typeof root.history.back !== 'function') {
            flashcardInteractionGuard.historyActive = false;
            clearFlashcardPopstateSuppression();
            return false;
        }

        flashcardInteractionGuard.historyActive = false;
        flashcardInteractionGuard.suppressNextPopstate = true;
        scheduleFlashcardPopstateSuppressionReset();

        try {
            root.history.back();
            return true;
        } catch (_) {
            clearFlashcardPopstateSuppression();
            return false;
        }
    }

    function confirmAndCloseFlashcardFromGuard(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        let shouldClose = true;

        try {
            shouldClose = root.confirm(getFlashcardCloseConfirmMessage());
        } catch (_) {
            shouldClose = true;
        }

        if (shouldClose) {
            closeFlashcard({
                historyAlreadyHandled: !!opts.historyAlreadyHandled
            });
            return true;
        }

        if (opts.rearmHistory) {
            pushFlashcardHistoryState();
        }

        return false;
    }

    function onFlashcardGuardPopstate() {
        if (flashcardInteractionGuard.suppressNextPopstate) {
            clearFlashcardPopstateSuppression();
            return;
        }

        if (!isFlashcardGuardActive()) {
            flashcardInteractionGuard.historyActive = false;
            return;
        }

        if (Util.isPreReader?.()) {
            pushFlashcardHistoryState();
            return;
        }

        confirmAndCloseFlashcardFromGuard({
            historyAlreadyHandled: true,
            rearmHistory: true
        });
    }

    function onFlashcardGuardKeydown(e) {
        if (!isFlashcardGuardActive() || e.defaultPrevented || e.key !== 'Backspace') {
            return;
        }

        if (isEditableEventTarget(e.target)) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();
        if (!Util.isPreReader?.()) confirmAndCloseFlashcardFromGuard();
    }

    function onFlashcardGuardContextMenu(e) {
        if (!isFlashcardGuardActive()) {
            return;
        }

        const target = e.target;
        if (!target || typeof target.closest !== 'function' || !target.closest('#ll-tools-flashcard-popup img')) {
            return;
        }

        e.preventDefault();
    }

    function onFlashcardGuardDragstart(e) {
        if (!isFlashcardGuardActive()) {
            return;
        }

        const target = e.target;
        if (!target || typeof target.closest !== 'function' || !target.closest('#ll-tools-flashcard-popup img')) {
            return;
        }

        e.preventDefault();
    }

    function onFlashcardGuardWheel(e) {
        if (!isFlashcardGuardActive() || !e.ctrlKey) {
            return;
        }

        e.preventDefault();
    }

    function getFlashcardGuardViewportScale() {
        if (root.visualViewport && typeof root.visualViewport.scale === 'number' && isFinite(root.visualViewport.scale) && root.visualViewport.scale > 0) {
            return root.visualViewport.scale;
        }

        return 1;
    }

    function flashcardGuardViewportIsZoomed() {
        return getFlashcardGuardViewportScale() > 1.01;
    }

    function getFlashcardGuardTouchDistance(touches) {
        if (!touches || touches.length < 2) {
            return 0;
        }

        const first = touches[0];
        const second = touches[1];
        const dx = (Number(second.clientX) || 0) - (Number(first.clientX) || 0);
        const dy = (Number(second.clientY) || 0) - (Number(first.clientY) || 0);
        return Math.sqrt((dx * dx) + (dy * dy));
    }

    function resetFlashcardGuardPinchDistance() {
        flashcardInteractionGuard.pinchDistance = 0;
    }

    function onFlashcardGuardTouchStart(e) {
        if (!isFlashcardGuardActive() || !e.touches || e.touches.length < 2) {
            resetFlashcardGuardPinchDistance();
            return;
        }

        flashcardInteractionGuard.pinchDistance = getFlashcardGuardTouchDistance(e.touches);
        if (!flashcardGuardViewportIsZoomed()) {
            e.preventDefault();
        }
    }

    function onFlashcardGuardTouchMove(e) {
        if (!isFlashcardGuardActive() || !e.touches || e.touches.length < 2) {
            resetFlashcardGuardPinchDistance();
            return;
        }

        const currentDistance = getFlashcardGuardTouchDistance(e.touches);
        const previousDistance = flashcardInteractionGuard.pinchDistance;
        flashcardInteractionGuard.pinchDistance = currentDistance;

        if (!flashcardGuardViewportIsZoomed()) {
            e.preventDefault();
            return;
        }

        if (previousDistance > 0 && currentDistance > (previousDistance + 4)) {
            e.preventDefault();
        }
    }

    function onFlashcardGuardTouchEnd(e) {
        if (!isFlashcardGuardActive() || !e.touches || e.touches.length < 2) {
            resetFlashcardGuardPinchDistance();
            return;
        }

        flashcardInteractionGuard.pinchDistance = getFlashcardGuardTouchDistance(e.touches);
    }

    function onFlashcardGuardGesture(e) {
        if (!isFlashcardGuardActive()) {
            return;
        }

        if (!flashcardGuardViewportIsZoomed()) {
            e.preventDefault();
            return;
        }

        if (e.type === 'gesturechange' && typeof e.scale === 'number' && isFinite(e.scale) && e.scale >= 1) {
            e.preventDefault();
        }
    }

    function onFlashcardGuardDoubleClick(e) {
        if (!isFlashcardGuardActive()) {
            return;
        }

        const target = e.target;
        if (!target || typeof target.closest !== 'function' || !target.closest('#ll-tools-flashcard-popup')) {
            return;
        }

        e.preventDefault();
    }

    function bindFlashcardInteractionGuard() {
        if (flashcardInteractionGuard.listenersBound || !root.document) {
            return;
        }

        flashcardInteractionGuard.listenersBound = true;
        root.addEventListener('popstate', onFlashcardGuardPopstate);
        root.document.addEventListener('keydown', onFlashcardGuardKeydown, true);
        root.document.addEventListener('contextmenu', onFlashcardGuardContextMenu, true);
        root.document.addEventListener('dragstart', onFlashcardGuardDragstart, true);
        root.document.addEventListener('wheel', onFlashcardGuardWheel, { passive: false, capture: true });
        root.document.addEventListener('touchstart', onFlashcardGuardTouchStart, { passive: false, capture: true });
        root.document.addEventListener('touchmove', onFlashcardGuardTouchMove, { passive: false, capture: true });
        root.document.addEventListener('touchend', onFlashcardGuardTouchEnd, true);
        root.document.addEventListener('touchcancel', onFlashcardGuardTouchEnd, true);
        root.document.addEventListener('gesturestart', onFlashcardGuardGesture, true);
        root.document.addEventListener('gesturechange', onFlashcardGuardGesture, true);
        root.document.addEventListener('gestureend', onFlashcardGuardGesture, true);
        root.document.addEventListener('dblclick', onFlashcardGuardDoubleClick, true);
    }

    function activateFlashcardInteractionGuard() {
        bindFlashcardInteractionGuard();
        if (flashcardInteractionGuard.active) {
            return;
        }

        flashcardInteractionGuard.active = true;
        setQuizGuardPageClass(true);
        if (!flashcardInteractionGuard.historyActive) {
            pushFlashcardHistoryState();
        }
    }

    function deactivateFlashcardInteractionGuard(options) {
        const opts = (options && typeof options === 'object') ? options : {};

        flashcardInteractionGuard.active = false;
        resetFlashcardGuardPinchDistance();
        setQuizGuardPageClass(false);

        if (opts.historyAlreadyHandled) {
            flashcardInteractionGuard.historyActive = false;
            clearFlashcardPopstateSuppression();
            return;
        }

        consumeFlashcardHistoryState();
    }

    function warmupVisualizerContext() {
        try {
            const viz = root.LLFlashcards && root.LLFlashcards.AudioVisualizer;
            if (!viz || typeof viz.warmup !== 'function') { return; }
            const p = viz.warmup();
            if (p && typeof p.catch === 'function') {
                p.catch(function () { return false; });
            }
        } catch (_) { /* no-op */ }
    }

    function normalizeStarMode(mode) {
        const val = (mode || '').toString();
        return (val === 'only' || val === 'normal' || val === 'weighted') ? val : 'normal';
    }

    function parseOptionalStarMode(mode) {
        const val = (mode || '').toString();
        if (val === 'only' || val === 'normal' || val === 'weighted') {
            return val;
        }
        return null;
    }

    function setStarModeOverride(mode) {
        const normalized = mode && Util.allowsStars?.() !== false ? normalizeStarMode(mode) : null;
        State.starModeOverride = normalized;
        if (root.llToolsFlashcardsData) {
            root.llToolsFlashcardsData.starModeOverride = normalized;
        }
        return normalized;
    }

    function getSessionStarModeOverride() {
        if (Util.allowsStars?.() === false) return null;
        const data = root.llToolsFlashcardsData || {};
        const raw = (typeof data.sessionStarModeOverride !== 'undefined')
            ? data.sessionStarModeOverride
            : data.session_star_mode_override;
        return parseOptionalStarMode(raw);
    }

    function getEffectiveRuntimeStarMode() {
        if (State && State.starModeOverride) {
            return normalizeStarMode(State.starModeOverride);
        }
        const sessionOverride = getSessionStarModeOverride();
        if (sessionOverride) {
            return normalizeStarMode(sessionOverride);
        }
        return 'normal';
    }

    function getCurrentWordsetKey() {
        const data = root.llToolsFlashcardsData || {};
        const ws = (typeof data.wordset !== 'undefined')
            ? data.wordset
            : '';
        const fallback = (typeof data.wordsetFallback !== 'undefined')
            ? !!data.wordsetFallback
            : true;
        const sessionRaw = Array.isArray(data.sessionWordIds)
            ? data.sessionWordIds
            : (Array.isArray(data.session_word_ids) ? data.session_word_ids : []);
        const sessionKey = sessionRaw
            .map(function (id) { return parseInt(id, 10) || 0; })
            .filter(function (id) { return id > 0; })
            .sort(function (a, b) { return a - b; })
            .join(',');
        return String(ws || '') + '|' + (fallback ? '1' : '0') + '|' + (sessionKey || 'all');
    }

    function resetWordsetScopedCachesIfNeeded() {
        const current = getCurrentWordsetKey();
        if (current === __LastWordsetKey) { return; }
        __LastWordsetKey = current;

        try {
            if (root.FlashcardLoader && typeof root.FlashcardLoader.resetCacheForNewWordset === 'function') {
                root.FlashcardLoader.resetCacheForNewWordset();
            }

            const state = root.LLFlashcards && root.LLFlashcards.State;
            if (state && state.wordsByCategory) {
                Object.keys(state.wordsByCategory).forEach(k => delete state.wordsByCategory[k]);
            }
            if (state && state.categoryRoundCount) {
                Object.keys(state.categoryRoundCount).forEach(k => delete state.categoryRoundCount[k]);
            }
            if (state && Array.isArray(state.initialCategoryNames)) {
                state.initialCategoryNames.length = 0;
            }
            if (state && Array.isArray(state.categoryNames)) {
                state.categoryNames.length = 0;
            }
            if (root.wordsByCategory && typeof root.wordsByCategory === 'object') {
                Object.keys(root.wordsByCategory).forEach(k => delete root.wordsByCategory[k]);
            }
            if (root.optionWordsByCategory && typeof root.optionWordsByCategory === 'object') {
                Object.keys(root.optionWordsByCategory).forEach(k => delete root.optionWordsByCategory[k]);
            }
            if (root.categoryRoundCount && typeof root.categoryRoundCount === 'object') {
                Object.keys(root.categoryRoundCount).forEach(k => delete root.categoryRoundCount[k]);
            }
            if (root.categoryNames && Array.isArray(root.categoryNames)) {
                root.categoryNames.length = 0;
            }
        } catch (e) {
            console.warn('Wordset cache reset failed', e);
        }
    }

    function clearPrompt(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const preserveStarSlot = !!opts.preserveStarSlot;
        try {
            const $prompt = $('#ll-tools-prompt');
            if (!$prompt.length) return;

            if (preserveStarSlot) {
                const $starRow = $prompt.children('.ll-prompt-star-row').first();
                if ($starRow.length) {
                    $starRow.children().not('.ll-quiz-star-inline.image-inline, .ll-quiz-star-spacer').remove();
                    $prompt.show();
                    return;
                }
            }

            $prompt.hide().empty();
        } catch (_) {
            try {
                const el = document.getElementById('ll-tools-prompt');
                if (el) {
                    el.style.display = 'none';
                    el.innerHTML = '';
                }
            } catch (_) { /* no-op */ }
        }
    }

    function newSession() {
        __LLSession++;
        root.FlashcardLoader?.cancelPendingLoads?.();
        root.LLFlashcards?.Modes?.SelfCheck?.stopActiveRound?.();
        loadingRoundMedia = null;
        logicalSessionContinuationPromise = null;
        clearInitialCategoryWarmupRetry();
        __LLTimers.forEach(id => clearTimeout(id));
        __LLTimers.clear();
        firstRoundRecoveryAttempts = 0;
        sessionWordFilterRecoveryAttempts = 0;
        practiceProgressMinDisplayRatio = 0;
        clearPrompt();
        try { Dom.clearRepeatButtonBinding && Dom.clearRepeatButtonBinding(); } catch (_) { /* no-op */ }
        try { Dom.setSoundGateRequired && Dom.setSoundGateRequired(false); } catch (_) { /* no-op */ }
        setStarModeOverride(null);
        try { State.modeSessionCompleteTracked = false; } catch (_) { /* no-op */ }

        // IMPORTANT: pause the *previous* audio session (snapshot the id now)
        try {
            var sid = (window.FlashcardAudio && typeof window.FlashcardAudio.getCurrentSessionId === 'function')
                ? window.FlashcardAudio.getCurrentSessionId()
                : undefined;
            window.FlashcardAudio.pauseAllAudio(sid);
        } catch (_) { /* no-op */ }
    }

    // Reset per-launch quiz state without touching cached loaded words.
    // Dashboard chunk repeat relaunches keep the popup open and call initFlashcardWidget
    // directly, so these fields must be cleared manually to avoid carrying over
    // used/completed markers from the prior session.
    function resetRoundStateForLaunch() {
        State.clearActiveTimeouts();
        State.abortAllOperations = false;
        practiceProgressMinDisplayRatio = 0;

        State.usedWordIDs = [];
        State.categoryRoundCount = {};
        State.completedCategories = {};
        State.starPlayCounts = {};
        State.wrongIndexes = [];
        State.currentCategory = null;
        State.currentCategoryName = null;
        State.firstCategoryName = '';
        State.currentCategoryRoundCount = 0;
        State.isFirstRound = true;
        State.currentOptionType = 'image';
        State.currentPromptType = 'audio';
        State.categoryRepetitionQueues = {};
        State.practiceForcedReplays = {};
        State.userClickedCorrectAnswer = false;
        State.quizResults = { correctOnFirstTry: 0, incorrect: [], wordAttempts: {} };
        State.modeSessionCompleteTracked = false;
        State.hadWrongAnswerThisTurn = false;
        State.lastWordShownId = null;
        State.soundGateRequired = false;
        State.soundGateActive = false;

        State.wordsLinear = [];
        State.listenIndex = 0;
        State.listeningCurrentTarget = null;
        State.listeningHistory = [];
        State.introducedWordIDs = [];
        State.wordIntroductionProgress = {};
        State.wordCorrectCounts = {};
        State.wordsToIntroduce = [];
        State.totalWordCount = 0;
        State.wrongAnswerQueue = [];
        State.isIntroducingWord = false;
        State.currentIntroductionAudio = null;
        State.currentIntroductionRound = 0;
        State.learningModeOptionsCount = 2;
        State.learningModeConsecutiveCorrect = 0;
        State.wordsAnsweredSinceLastIntro = new Set();
        State.learningModeRepetitionQueue = [];
        State.learningWordSets = [];
        State.learningWordSetIndex = 0;
        State.learningWordSetSignature = '';
    }

    function roundRequiresAudio(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const promptType = String(opts.promptType || State.currentPromptType || '');
        const optionType = String(opts.optionType || State.currentOptionType || '');

        if (State.isSelfCheckMode) {
            return false;
        }
        if (State.isListeningMode || State.isGenderMode) {
            return true;
        }
        if (State.isLearningMode) {
            return promptTypeHasAudio(promptType) || optionType === 'audio' || optionType === 'text_audio';
        }
        return promptTypeHasAudio(promptType) || optionType === 'audio' || optionType === 'text_audio';
    }

    function applyRoundSoundRequirement(required) {
        const needsAudio = !!required;
        State.soundGateRequired = needsAudio;
        if (!needsAudio) {
            State.soundGateActive = false;
        }
        if (Dom && typeof Dom.setSoundGateRequired === 'function') {
            Dom.setSoundGateRequired(needsAudio);
        }
        if (Dom && typeof Dom.isSoundGateActive === 'function') {
            State.soundGateActive = !!Dom.isSoundGateActive();
        }
        if (!needsAudio && Dom && typeof Dom.hideAutoplayBlockedOverlay === 'function') {
            Dom.hideAutoplayBlockedOverlay();
        }
    }

    // Restore the full category list for a fresh session (e.g., after completion)
    function restoreCategorySelection() {
        const source = (Array.isArray(State.initialCategoryNames) && State.initialCategoryNames.length)
            ? State.initialCategoryNames
            : Object.keys(State.wordsByCategory || {});
        const categories = Array.from(new Set((source || []).filter(Boolean)));
        if (!categories.length) { return []; }
        State.categoryNames = categories.slice();
        root.categoryNames = State.categoryNames;
        State.firstCategoryName = State.categoryNames[0] || '';
        return State.categoryNames;
    }


    function setGuardedTimeout(fn, ms) {
        const sessionAtSchedule = __LLSession;
        const id = setTimeout(() => {
            __LLTimers.delete(id);
            if (sessionAtSchedule !== __LLSession) return;
            try { fn(); } catch (e) { console.error('Timeout error:', e); }
        }, ms);
        __LLTimers.add(id);
        return id;
    }

    function isInteractiveQuizRoundState() {
        return !!(
            State &&
            typeof State.is === 'function' &&
            (
                State.is(STATES.SHOWING_QUESTION) ||
                State.is(STATES.PROCESSING_ANSWER)
            )
        );
    }

    function canStartDeferredQuizRound() {
        if (!State.widgetActive || isInteractiveQuizRoundState()) {
            return false;
        }
        if (typeof State.is !== 'function') {
            return true;
        }
        return State.is(STATES.LOADING) || State.is(STATES.QUIZ_READY);
    }

    function tryRecoverFirstRoundLoad() {
        const names = Array.isArray(State.categoryNames)
            ? State.categoryNames.filter(Boolean)
            : [];
        if (!names.length) {
            return false;
        }
        const maxAttempts = Math.max(2, names.length * 2);
        if (firstRoundRecoveryAttempts >= maxAttempts) {
            return false;
        }
        firstRoundRecoveryAttempts += 1;

        const categoryToLoad = names.find(function (name) {
            const rows = State.wordsByCategory ? State.wordsByCategory[name] : null;
            return !Array.isArray(rows) || rows.length === 0;
        });

        const retryRound = function () {
            setGuardedTimeout(function () {
                if (!State.widgetActive) { return; }
                if (!canStartDeferredQuizRound()) { return; }
                if (!State.isFirstRound) {
                    runQuizRound();
                    return;
                }
                startQuizRound();
            }, 80);
        };

        if (categoryToLoad &&
            root.FlashcardLoader &&
            typeof root.FlashcardLoader.loadResourcesForCategory === 'function') {
            root.FlashcardLoader.loadResourcesForCategory(categoryToLoad, retryRound, { earlyCallback: true });
            return true;
        }

        retryRound();
        return true;
    }

    function getSessionWordIdsFromData(data) {
        const raw = Array.isArray(data && data.sessionWordIds)
            ? data.sessionWordIds
            : (Array.isArray(data && data.session_word_ids) ? data.session_word_ids : []);
        return raw
            .map(function (value) { return parseInt(value, 10) || 0; })
            .filter(function (id) { return id > 0; });
    }

    function clearWordCachesForSessionRetry() {
        try {
            if (State.wordsByCategory && typeof State.wordsByCategory === 'object') {
                Object.keys(State.wordsByCategory).forEach(function (key) {
                    delete State.wordsByCategory[key];
                });
            }
            if (root.wordsByCategory && typeof root.wordsByCategory === 'object') {
                Object.keys(root.wordsByCategory).forEach(function (key) {
                    delete root.wordsByCategory[key];
                });
            }
            if (root.optionWordsByCategory && typeof root.optionWordsByCategory === 'object') {
                Object.keys(root.optionWordsByCategory).forEach(function (key) {
                    delete root.optionWordsByCategory[key];
                });
            }
            if (State.categoryRoundCount && typeof State.categoryRoundCount === 'object') {
                Object.keys(State.categoryRoundCount).forEach(function (key) {
                    delete State.categoryRoundCount[key];
                });
            }
        } catch (_) { /* no-op */ }
    }

    function tryRecoverSessionWordFilter() {
        if (!State.isFirstRound) {
            return false;
        }
        if (sessionWordFilterRecoveryAttempts > 0) {
            return false;
        }

        const flashData = root.llToolsFlashcardsData || {};
        const activeSessionWordIds = getSessionWordIdsFromData(flashData);
        const plan = flashData.lastLaunchPlan || flashData.last_launch_plan || {};
        if (!activeSessionWordIds.length || (plan.details && plan.details.curriculum_exact)) {
            return false;
        }

        sessionWordFilterRecoveryAttempts += 1;

        flashData.sessionWordIds = [];
        flashData.session_word_ids = [];
        if (flashData.lastLaunchPlan && typeof flashData.lastLaunchPlan === 'object') {
            flashData.lastLaunchPlan.session_word_ids = [];
        }
        if (flashData.last_launch_plan && typeof flashData.last_launch_plan === 'object') {
            flashData.last_launch_plan.session_word_ids = [];
        }
        root.llToolsFlashcardsData = flashData;

        clearWordCachesForSessionRetry();

        try {
            if (root.FlashcardLoader && typeof root.FlashcardLoader.resetCacheForNewWordset === 'function') {
                root.FlashcardLoader.resetCacheForNewWordset();
            }
        } catch (_) { /* no-op */ }

        const movedToLoading = State.transitionTo(STATES.LOADING, 'Retrying without session word filter');
        if (!movedToLoading) {
            State.forceTransitionTo(STATES.LOADING, 'Forcing retry without session word filter');
        }

        setGuardedTimeout(function () {
            if (!State.widgetActive) { return; }
            startQuizRound();
        }, 80);

        return true;
    }

    function shouldAutoplayOptionAudio() {
        if (!State || State.isListeningMode) return false;
        if (State.soundGateActive) return false;
        const opt = State.currentOptionType;
        const prompt = State.currentPromptType;
        if (prompt !== 'image') return false;
        if (typeof State.is === 'function' && !State.is(State.STATES.SHOWING_QUESTION)) return false;

        const hasAudioOptions = $('#ll-tools-flashcard .flashcard-container.audio-option').length > 0;
        if (!hasAudioOptions) return false;
        if (opt === 'audio') return true;
        if (opt !== 'text_audio') return false;

        const flashData = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
            ? root.llToolsFlashcardsData
            : {};

        return !!(flashData.autoplayTextAudioAnswerOptions || flashData.autoplay_text_audio_answer_options);
    }

    function autoplayOptionAudioSequence(initialDelayMs = 700, gapMs = 200) {
        if (!shouldAutoplayOptionAudio()) return;
        const $cards = $('#ll-tools-flashcard .flashcard-container.audio-option');
        const sequence = $cards.toArray().map(el => {
            const $el = $(el);
            return {
                $card: $el,
                url: $el.data('audioUrl') || $el.attr('data-audio-url') || ''
            };
        }).filter(item => !!item.url);
        if (!sequence.length) return;

        let idx = 0;
        const scheduleNext = function () {
            if (!shouldAutoplayOptionAudio()) return;
            if (idx >= sequence.length) return;
            const { $card, url } = sequence[idx++];
            const fauxWord = { audio: url };
            Cards.playOptionAudio(fauxWord, $card).then(function () {
                if (!shouldAutoplayOptionAudio()) return;
                const tid = setTimeout(scheduleNext, gapMs);
                State.addTimeout && State.addTimeout(tid);
            }).catch(function () {
                if (!shouldAutoplayOptionAudio()) return;
                const tid = setTimeout(scheduleNext, gapMs);
                State.addTimeout && State.addTimeout(tid);
            });
        };

        const first = setTimeout(function () {
            if (!shouldAutoplayOptionAudio()) return;
            scheduleNext();
        }, initialDelayMs);
        State.addTimeout && State.addTimeout(first);
    }

    function scheduleAutoplayAfterOptionsReady() {
        if (!shouldAutoplayOptionAudio()) return;
        let started = false;
        const start = function () {
            if (started) return;
            started = true;
            $(document).off('.llAutoplayReady');
            autoplayOptionAudioSequence();
        };
        $(document).off('.llAutoplayReady').on('ll-tools-options-ready.llAutoplayReady', start);
        const fallback = setTimeout(start, 1500);
        State.addTimeout && State.addTimeout(fallback);
    }

    function playPromptAfterReveal(promptType, isStaleRound, loadingHidden) {
        if (!promptTypeHasAudio(promptType)) return;
        const audioApi = root.FlashcardAudio;
        const expectedAudio = (audioApi && typeof audioApi.getCurrentTargetAudio === 'function')
            ? audioApi.getCurrentTargetAudio()
            : null;

        return loadingHidden.then(function () {
            if (typeof isStaleRound === 'function' && isStaleRound()) {
                return;
            }

            if (!audioApi || typeof audioApi.getCurrentTargetAudio !== 'function') {
                return;
            }

            const audio = audioApi.getCurrentTargetAudio();
            if (!audio) {
                return;
            }
            if (expectedAudio && audio !== expectedAudio) {
                return;
            }

            const hasPlayed = (typeof audioApi.getTargetAudioHasPlayed === 'function')
                ? !!audioApi.getTargetAudioHasPlayed()
                : false;
            const alreadyStarted = !!(
                hasPlayed ||
                (!audio.paused && !audio.ended) ||
                ((typeof audio.currentTime === 'number') && audio.currentTime > 0.02)
            );
            if (alreadyStarted) {
                return;
            }

            if (typeof audioApi.playAudio === 'function') {
                return Promise.resolve(audioApi.playAudio(audio)).catch(function () { return; });
            }

            try {
                const fallbackPlay = audio.play();
                if (fallbackPlay && typeof fallbackPlay.catch === 'function') {
                    return fallbackPlay.catch(function () { return; });
                }
            } catch (_) { /* no-op */ }
            return;
        });
    }

    function parseBool(val) {
        if (val === undefined || val === null) return undefined;
        if (typeof val === 'boolean') return val;
        if (typeof val === 'number') return val > 0;
        if (typeof val === 'string') {
            const lowered = val.toLowerCase();
            if (['1', 'true', 'yes', 'on'].includes(lowered)) return true;
            if (['0', 'false', 'no', 'off', ''].includes(lowered)) return false;
        }
        return !!val;
    }

    function parseBooleanFlag(raw) {
        if (typeof raw === 'boolean') return raw;
        if (typeof raw === 'number') return raw > 0;
        if (typeof raw === 'string') {
            const normalized = raw.trim().toLowerCase();
            if (normalized === '1' || normalized === 'true' || normalized === 'yes' || normalized === 'on') return true;
            if (normalized === '0' || normalized === 'false' || normalized === 'no' || normalized === 'off' || normalized === '') return false;
        }
        return !!raw;
    }

    function isUserLoggedIn() {
        const data = root.llToolsFlashcardsData || {};
        return !!parseBool(data.isUserLoggedIn);
    }

    function isOfflineRuntime() {
        const data = root.llToolsFlashcardsData || {};
        return String(data.runtimeMode || data.runtime_mode || 'wp').trim().toLowerCase() === 'offline';
    }

    function canUseStudyPrefsRuntime() {
        return isUserLoggedIn() || isOfflineRuntime();
    }

    function normalizeStudyPrefIds(list) {
        const seen = {};
        const ids = Array.isArray(list) ? list : [];
        return ids.map(function (id) {
            return parseInt(id, 10) || 0;
        }).filter(function (id) {
            return id > 0 && !seen[id] && (seen[id] = true);
        });
    }

    function getOfflineStudyPrefsStorageKey() {
        const data = root.llToolsFlashcardsData || {};
        const userState = (data.userStudyState && typeof data.userStudyState === 'object') ? data.userStudyState : {};
        const wordsetId = parseInt(
            userState.wordset_id || data.genderWordsetId || (Array.isArray(data.wordsetIds) ? data.wordsetIds[0] : 0),
            10
        ) || 0;
        if (wordsetId > 0) {
            return 'lltools_offline_study_prefs_v1::wordset:' + String(wordsetId);
        }
        const slug = String(data.wordset || '').trim().toLowerCase();
        return slug ? ('lltools_offline_study_prefs_v1::slug:' + slug) : 'lltools_offline_study_prefs_v1::default';
    }

    function parseTimestampMs(raw, fallbackMs) {
        if (typeof raw === 'number' && isFinite(raw) && raw > 0) {
            return raw;
        }
        if (typeof raw === 'string') {
            const text = raw.trim();
            if (text !== '') {
                if (/^\d+$/.test(text)) {
                    const numeric = parseInt(text, 10);
                    if (numeric > 0) {
                        return numeric;
                    }
                }
                const parsed = Date.parse(text);
                if (isFinite(parsed) && parsed > 0) {
                    return parsed;
                }
            }
        }
        return Math.max(1, parseInt(fallbackMs, 10) || Date.now());
    }

    function getOfflineStudyPrefsStoreSnapshot() {
        if (!isOfflineRuntime()) {
            return null;
        }
        const key = getOfflineStudyPrefsStorageKey();
        try {
            const raw = root.localStorage.getItem(key);
            let snapshot = raw === null ? null : JSON.parse(raw);
            if (raw !== null && (!snapshot || typeof snapshot !== 'object' || Array.isArray(snapshot))) {
                return undefined;
            }
            if (pendingOfflinePrefWrites.has(key)) {
                const pending = pendingOfflinePrefWrites.get(key);
                const tracker = getProgressTracker();
                // Older bundles can have a progress snapshot without a separate
                // preference record. Read that baseline before applying a local edit.
                if (!snapshot && pending.studyState && tracker && tracker.getLocalIdentity) {
                    if (!tracker.getLocalIdentity().device_id) return undefined;
                    snapshot = tracker.getStoredStudyState();
                }
                const fallback = pending.studyState ? {
                    starred_word_ids: pending.studyState.starred_word_ids,
                    fast_transitions: pending.studyState.fast_transitions
                } : {};
                snapshot = Object.assign(fallback, snapshot, pending.fields);
                if (pending.stars.size) {
                    const starred = new Set(normalizeStudyPrefIds(snapshot.starred_word_ids));
                    pending.stars.forEach((enabled, id) => {
                        if (enabled) starred.add(id);
                        else starred.delete(id);
                    });
                    snapshot.starred_word_ids = Array.from(starred);
                }
                root.localStorage.setItem(key, JSON.stringify(snapshot));
                pendingOfflinePrefWrites.delete(key);
                if (pending.studyState) {
                    const merged = Object.assign({}, pending.studyState, {
                        starred_word_ids: snapshot.starred_word_ids,
                        fast_transitions: snapshot.fast_transitions
                    });
                    if (tracker && tracker.saveStudyState) tracker.saveStudyState(merged);
                    applySavedStudyState(merged);
                }
            }
            return snapshot;
        } catch (_) {
            // Only a confirmed missing record may be initialized from a remote snapshot.
            return undefined;
        }
    }

    function loadOfflineStudyPrefsState() {
        if (!isOfflineRuntime()) {
            return null;
        }
        try {
            const decoded = getOfflineStudyPrefsStoreSnapshot();
            const tracker = root.LLFlashcards && root.LLFlashcards.ProgressTracker;
            const trackerState = (tracker && typeof tracker.getStoredStudyState === 'function')
                ? tracker.getStoredStudyState()
                : null;
            if (!decoded && !trackerState) {
                return null;
            }
            const merged = Object.assign({}, decoded || {});
            if (trackerState && typeof trackerState === 'object') {
                if (typeof trackerState.wordset_id !== 'undefined') {
                    merged.wordset_id = trackerState.wordset_id;
                }
                if (Array.isArray(trackerState.category_ids)) {
                    merged.category_ids = trackerState.category_ids.slice();
                }
                if (Array.isArray(trackerState.starred_word_ids)) {
                    merged.starred_word_ids = trackerState.starred_word_ids.slice();
                }
                if (typeof trackerState.star_mode !== 'undefined') {
                    merged.star_mode = trackerState.star_mode;
                }
                if (typeof trackerState.fast_transitions !== 'undefined') {
                    merged.fast_transitions = trackerState.fast_transitions;
                }
            }
            return {
                wordset_id: parseInt(merged.wordset_id, 10) || 0,
                category_ids: normalizeStudyPrefIds(merged.category_ids || []),
                starred_word_ids: normalizeStudyPrefIds(merged.starred_word_ids || merged.starredWordIds || []),
                star_mode: normalizeStarMode(merged.star_mode || merged.starMode || 'normal'),
                fast_transitions: parseBool(merged.fast_transitions ?? merged.fastTransitions)
            };
        } catch (_) {
            return null;
        }
    }

    function saveOfflineStudyPrefsPatch(patch, studyState, starChange) {
        if (!isOfflineRuntime()) {
            return false;
        }
        const key = getOfflineStudyPrefsStorageKey();
        const pending = pendingOfflinePrefWrites.get(key) || { fields: {}, stars: new Map(), studyState: null };
        Object.assign(pending.fields, patch);
        if (patch.starred_word_ids) pending.stars.clear();
        if (studyState) pending.studyState = studyState;
        if (starChange) pending.stars.set(starChange.wordId, starChange.enabled);
        pendingOfflinePrefWrites.set(key, pending);
        return getOfflineStudyPrefsStoreSnapshot() !== undefined;
    }

    function saveOfflineStudyPrefsState(rawState, options) {
        const state = (rawState && typeof rawState === 'object') ? rawState : {};
        const opts = (options && typeof options === 'object') ? options : {};
        if (opts.localEdit && !opts.starChange && !opts.speedEdited && pendingOfflinePrefWrites.has(getOfflineStudyPrefsStorageKey())) {
            return getOfflineStudyPrefsStoreSnapshot() !== undefined;
        }
        const patch = {
            starred_word_ids: normalizeStudyPrefIds(state.starred_word_ids || state.starredWordIds || []),
            star_mode: normalizeStarMode(state.star_mode || state.starMode || 'normal'),
            fast_transitions: parseBool(state.fast_transitions ?? state.fastTransitions),
            updated_at: parseTimestampMs(opts.updatedAt, Date.now()),
            sync_pending: typeof opts.syncPending === 'undefined' || !!opts.syncPending
        };
        if (typeof opts.lastSyncedAt !== 'undefined') patch.last_synced_at = String(opts.lastSyncedAt || '');
        if (typeof opts.lastSyncError !== 'undefined') patch.last_sync_error = String(opts.lastSyncError || '');
        if (opts.starChange || opts.speedEdited) {
            // The visible stars/speed can still be export defaults after a failed
            // initial read. Apply only the learner's edits to the recovered record.
            delete patch.starred_word_ids;
            if (!opts.speedEdited) delete patch.fast_transitions;
        }
        return saveOfflineStudyPrefsPatch(patch, opts.localEdit ? state : null, opts.starChange);
    }

    function hasMeaningfulOfflineStudyPrefs(rawState) {
        const state = (rawState && typeof rawState === 'object') ? rawState : {};
        const starred = normalizeStudyPrefIds(state.starred_word_ids || state.starredWordIds || []);
        const starMode = normalizeStarMode(state.star_mode || state.starMode || 'normal');
        const fastTransitions = parseBool(state.fast_transitions ?? state.fastTransitions, false);
        return starred.length > 0 || starMode !== 'normal' || fastTransitions;
    }

    function markOfflineStudyPrefsSynced(savedState) {
        if (!isOfflineRuntime()) {
            return;
        }
        saveOfflineStudyPrefsState(savedState || buildStudyPrefsPayload(), {
            syncPending: false,
            updatedAt: Date.now(),
            lastSyncedAt: new Date().toISOString(),
            lastSyncError: ''
        });
    }

    function markOfflineStudyPrefsSyncFailed() {
        if (!isOfflineRuntime()) {
            return;
        }
        saveOfflineStudyPrefsPatch({
            sync_pending: true,
            updated_at: Date.now(),
            last_sync_error: 'request_failed'
        });
    }

    function getStudyPrefsAjaxContext() {
        const ajaxUrl = (root.llToolsFlashcardsData && root.llToolsFlashcardsData.ajaxurl) || '';
        const nonce = root.llToolsFlashcardsData && root.llToolsFlashcardsData.userStudyNonce;
        if (!ajaxUrl || !nonce || !isUserLoggedIn() || !$ || typeof $.post !== 'function') {
            return null;
        }
        return {
            ajaxUrl: ajaxUrl,
            nonce: nonce
        };
    }

    function postStudyPrefs(ajaxContext, payload) {
        const request = $.Deferred();
        const data = Object.assign({ action: 'll_user_study_save', nonce: ajaxContext.nonce }, payload);

        function send(attempt) {
            $.post(ajaxContext.ajaxUrl, data).done(function (response) {
                request.resolve(response);
            }).fail(function (xhr) {
                const error = xhr && xhr.responseJSON && xhr.responseJSON.data;
                const retryAfter = Math.max(1, Number(error && error.retry_after) || 1);
                // The shared progress lock can refuse a save before any write occurs.
                // Retry only that explicit response, in the existing save order.
                if (xhr && xhr.status === 503 && error && error.retryable === true
                    && error.code === 'user_data_mutation_lock_unavailable'
                    && retryAfter <= 5 && attempt < 4) {
                    root.setTimeout(function () { send(attempt + 1); }, retryAfter * 1000);
                    return;
                }
                request.reject(xhr);
            });
        }

        send(1);
        return request.promise();
    }

    function ensureStudyPrefs() {
        const payloadState = (root.llToolsStudyData && root.llToolsStudyData.payload && root.llToolsStudyData.payload.state) || null;
        const flashState = root.llToolsFlashcardsData || {};
        const offlineState = loadOfflineStudyPrefsState();

        if (!root.llToolsStudyPrefs && offlineState) {
            root.llToolsStudyPrefs = {
                starredWordIds: offlineState.starred_word_ids.slice(),
                starred_word_ids: offlineState.starred_word_ids.slice(),
                starMode: offlineState.star_mode,
                star_mode: offlineState.star_mode,
                fastTransitions: parseBool(offlineState.fast_transitions),
                fast_transitions: parseBool(offlineState.fast_transitions)
            };
        }

        if (!root.llToolsStudyPrefs && payloadState) {
            root.llToolsStudyPrefs = {
                starredWordIds: Array.isArray(payloadState.starred_word_ids) ? payloadState.starred_word_ids.slice() : [],
                starMode: payloadState.star_mode || 'normal',
                fastTransitions: parseBool(payloadState.fast_transitions),
                fast_transitions: parseBool(payloadState.fast_transitions)
            };
        }
        if (!root.llToolsStudyPrefs && !payloadState) {
            const starredFromFlash = Array.isArray(flashState.starredWordIds)
                ? flashState.starredWordIds.slice()
                : (Array.isArray(flashState.starred_word_ids) ? flashState.starred_word_ids.slice() : []);
            const starModeFromFlash = flashState.starMode || flashState.star_mode;
            const fastFromFlash = flashState.fastTransitions ?? flashState.fast_transitions;
            if (starredFromFlash.length || starModeFromFlash || typeof fastFromFlash !== 'undefined') {
                root.llToolsStudyPrefs = {
                    starredWordIds: starredFromFlash,
                    starMode: starModeFromFlash || 'normal',
                    fastTransitions: parseBool(fastFromFlash),
                    fast_transitions: parseBool(fastFromFlash)
                };
            }
        }

        root.llToolsStudyPrefs = root.llToolsStudyPrefs || {};
        const prefs = root.llToolsStudyPrefs;

        if (Util.allowsStars?.() === false) {
            prefs.starredWordIds = prefs.starred_word_ids = [];
            prefs.starMode = prefs.star_mode = 'normal';
        }

        if (!Array.isArray(prefs.starredWordIds)) {
            prefs.starredWordIds = [];
        }
        if (typeof prefs.starMode === 'undefined' && payloadState) {
            prefs.starMode = payloadState.star_mode || 'normal';
        }

        if (typeof prefs.fastTransitions === 'undefined') {
            const flashDataFastRaw = root.llToolsFlashcardsData && (root.llToolsFlashcardsData.fastTransitions ?? root.llToolsFlashcardsData.fast_transitions);
            const payloadFast = payloadState ? parseBool(payloadState.fast_transitions) : undefined;
            const flashFast = parseBool(flashDataFastRaw);
            if (payloadFast !== undefined) {
                prefs.fastTransitions = payloadFast;
            } else if (flashFast !== undefined) {
                prefs.fastTransitions = flashFast;
            } else {
                prefs.fastTransitions = false;
            }
        }
        if (typeof prefs.fast_transitions === 'undefined') {
            prefs.fast_transitions = prefs.fastTransitions;
        }

        const normalizedStarMode = normalizeStarMode(prefs.starMode || prefs.star_mode || 'normal');
        prefs.starMode = normalizedStarMode;
        prefs.star_mode = normalizedStarMode;

        return prefs;
    }

    // If "starred only" is selected but no starred words exist in the current quiz
    // selection, temporarily fall back to normal mode for this quiz session only
    // without changing the saved user preference.
    function maybeFallbackStarModeForSingleCategoryQuiz(reason) {
        try {
            const prefs = ensureStudyPrefs();
            const flashState = root.llToolsFlashcardsData || {};
            const starMode = normalizeStarMode(
                State && State.starModeOverride
                    ? State.starModeOverride
                    : (prefs.starMode || prefs.star_mode || flashState.starMode || flashState.star_mode || 'normal')
            );
            if (starMode !== 'only') return;

            const canUse = canUseStarOnlyForCurrentSelection();
            if (!canUse) {
                setStarModeOverride('normal');
                State.completedCategories = {};
                restoreCategorySelection();
                if (State.isLearningMode) {
                    const learning = root.LLFlashcards?.Modes?.Learning;
                    if (learning && typeof learning.initialize === 'function') {
                        State.wordsToIntroduce = [];
                        try { learning.initialize(); } catch (err) { console.warn('Learning mode reinit failed', err); }
                    }
                }
                console.warn('LL Tools: No starred words available for this quiz; using normal mode for this quiz only.', reason || '');
                return true;
            }
        } catch (e) {
            console.warn('LL Tools: Star-mode fallback failed', e);
        }
        return false;
    }

    // Determine whether "starred only" should be available for the current selection
    // (at least one starred word exists in the loaded categories).
    function canUseStarOnlyForCurrentSelection() {
        try {
            const prefs = ensureStudyPrefs();
            const starred = Array.isArray(prefs.starredWordIds) ? prefs.starredWordIds : [];
            const starredSet = new Set(
                starred
                    .map(function (v) { return parseInt(v, 10) || 0; })
                    .filter(function (n) { return n > 0; })
            );
            if (!starredSet.size) return false; // no starred words at all

            const cats = Array.isArray(State.categoryNames) ? State.categoryNames.filter(Boolean) : [];
            const wordsByCat = State.wordsByCategory || {};
            let inspected = false;

            for (let i = 0; i < cats.length; i++) {
                const list = Array.isArray(wordsByCat[cats[i]]) ? wordsByCat[cats[i]] : [];
                if (list.length) inspected = true;
                for (let j = 0; j < list.length; j++) {
                    const id = parseInt((list[j] && list[j].id), 10) || 0;
                    if (id > 0 && starredSet.has(id)) {
                        return true;
                    }
                }
            }

            // If nothing was inspected (data not loaded yet), do not disable the option.
            if (!inspected) return true;
            return false;
        } catch (e) {
            return true;
        }
    }

    function prefersFastTransitions() {
        const prefs = ensureStudyPrefs();
        if (typeof prefs.fastTransitions !== 'undefined') {
            return !!prefs.fastTransitions;
        }
        if (typeof prefs.fast_transitions !== 'undefined') {
            return !!prefs.fast_transitions;
        }
        return false;
    }

    function ensureQuizResultsShape() {
        State.quizResults = State.quizResults || { correctOnFirstTry: 0, incorrect: [], wordAttempts: {} };
        State.quizResults.wordAttempts = State.quizResults.wordAttempts || {};
        State.quizResults.incorrect = Array.isArray(State.quizResults.incorrect) ? State.quizResults.incorrect : [];
        return State.quizResults;
    }

    function recomputeQuizResultTotals() {
        const results = ensureQuizResultsShape();
        const stats = results.wordAttempts || {};
        let correctCount = 0;
        const incorrectSet = new Set();

        Object.keys(stats).forEach(function (key) {
            const info = stats[key] || {};
            const seen = info.seen || 0;
            const clean = info.clean || 0;
            const hadWrong = !!info.hadWrong;
            if (seen <= 0) return;
            if (!hadWrong && clean === seen) {
                correctCount += 1;
            } else {
                const numId = parseInt(key, 10);
                incorrectSet.add(Number.isNaN(numId) ? key : numId);
            }
        });

        results.correctOnFirstTry = correctCount;
        results.incorrect = Array.from(incorrectSet);
        return results;
    }

    function recordWordResult(wordId, hadWrongThisTurn) {
        const idNum = parseInt(wordId, 10);
        if (!idNum) return;
        const key = String(idNum);
        const results = ensureQuizResultsShape();
        const stats = results.wordAttempts[key] || { seen: 0, clean: 0, hadWrong: false, needsCleanReplay: false };
        stats.seen += 1;
        if (!hadWrongThisTurn) {
            stats.clean += 1;
            stats.needsCleanReplay = false;
        } else {
            stats.hadWrong = true;
            stats.needsCleanReplay = true;
        }
        results.wordAttempts[key] = stats;
        recomputeQuizResultTotals();
    }

    function markPracticeProgressNeedsCleanReplay(wordId) {
        const idNum = parseInt(wordId, 10);
        if (!idNum) return;
        const key = String(idNum);
        const results = ensureQuizResultsShape();
        const stats = results.wordAttempts[key] || { seen: 0, clean: 0, hadWrong: false, needsCleanReplay: false };
        stats.hadWrong = true;
        stats.needsCleanReplay = true;
        results.wordAttempts[key] = stats;
    }

    function getPracticeProgressStarMode() {
        if (State && State.starModeOverride) {
            return normalizeStarMode(State.starModeOverride);
        }
        const prefs = ensureStudyPrefs();
        const data = root.llToolsFlashcardsData || {};
        return normalizeStarMode(
            prefs.starMode ||
            prefs.star_mode ||
            data.starMode ||
            data.star_mode ||
            'normal'
        );
    }

    function getPracticeProgressStarredLookup() {
        const prefs = ensureStudyPrefs();
        const ids = Array.isArray(prefs.starredWordIds) ? prefs.starredWordIds : [];
        const lookup = {};
        ids.forEach(function (id) {
            const num = parseInt(id, 10);
            if (num > 0) {
                lookup[num] = true;
            }
        });
        return lookup;
    }

    function isPracticeProgressEligibleWord(word) {
        if (!word || typeof word !== 'object') return false;
        if (Selection && typeof Selection.isWordBlockedFromPromptRounds === 'function') {
            try {
                if (Selection.isWordBlockedFromPromptRounds(word)) {
                    return false;
                }
            } catch (_) { /* no-op */ }
        }
        return true;
    }

    function getPracticeProgressCategoryNames() {
        const sourceNames = (Array.isArray(State.initialCategoryNames) && State.initialCategoryNames.length)
            ? State.initialCategoryNames
            : (Array.isArray(State.categoryNames) ? State.categoryNames : []);
        const seen = {};
        return sourceNames.filter(function (name) {
            const key = String(name || '').trim();
            if (!key || seen[key]) {
                return false;
            }
            seen[key] = true;
            return true;
        });
    }

    function findPracticeProgressCategoryConfig(categoryName) {
        const target = String(categoryName || '').trim().toLowerCase();
        if (!target) {
            return null;
        }

        const categories = (root.llToolsFlashcardsData && Array.isArray(root.llToolsFlashcardsData.categories))
            ? root.llToolsFlashcardsData.categories
            : [];
        const matched = categories.find(function (category) {
            if (!category || typeof category !== 'object') {
                return false;
            }
            const name = String(category.name || '').trim().toLowerCase();
            const slug = String(category.slug || '').trim().toLowerCase();
            return (name && name === target) || (slug && slug === target);
        });

        return matched && typeof matched === 'object' ? matched : null;
    }

    function getPracticeProgressSessionWordIds() {
        const data = root.llToolsFlashcardsData || {};
        const logical = getSessionWordIdsFromData({
            sessionWordIds: Array.isArray(data.logicalSessionWordIds)
                ? data.logicalSessionWordIds
                : data.logical_session_word_ids
        });
        if (logical.length) {
            return logical;
        }
        const direct = getSessionWordIdsFromData(data);
        if (direct.length) {
            return direct;
        }
        return getSessionWordIdsFromData(getLastLaunchPlan());
    }

    function getPracticeProgressSessionTotalCount(answeredUniqueCount) {
        const sessionWordIds = getPracticeProgressSessionWordIds();
        if (!sessionWordIds.length) {
            return 0;
        }

        const answeredUnique = Math.max(0, parseInt(answeredUniqueCount, 10) || 0);
        const starMode = getPracticeProgressStarMode();
        if (starMode !== 'only') {
            return Math.max(answeredUnique, sessionWordIds.length);
        }

        const starredLookup = getPracticeProgressStarredLookup();
        const starredCount = sessionWordIds.filter(function (wordId) {
            return !!starredLookup[wordId];
        }).length;
        return Math.max(answeredUnique, starredCount);
    }

    function getPracticeProgressConfiguredCategoryTotalCount(categoryNames, answeredUniqueCount) {
        const names = Array.isArray(categoryNames) ? categoryNames.filter(Boolean) : [];
        if (!names.length || getPracticeProgressStarMode() === 'only') {
            return 0;
        }

        const answeredUnique = Math.max(0, parseInt(answeredUniqueCount, 10) || 0);
        let matchedCount = 0;
        let total = 0;

        names.forEach(function (name) {
            const category = findPracticeProgressCategoryConfig(name);
            const count = parseInt(category && category.word_count, 10);
            if (!Number.isFinite(count) || count < 0) {
                return;
            }
            matchedCount += 1;
            const limit = root.FlashcardLoader && typeof root.FlashcardLoader.getQuestionLimit === 'function'
                ? root.FlashcardLoader.getQuestionLimit(name) : 0;
            total += limit ? Math.min(count, limit) : count;
        });

        if (matchedCount !== names.length || total <= 0) {
            return 0;
        }

        return Math.max(answeredUnique, total);
    }

    function areAllPracticeProgressCategoriesLoaded(categoryNames) {
        const names = Array.isArray(categoryNames) ? categoryNames.filter(Boolean) : [];
        if (!names.length) {
            return false;
        }

        const loader = root.FlashcardLoader || {};
        // The loader owns scoped cache keys, including ordered-launch variants.
        // Reconstructing those keys here can discard complete category data and
        // fall back to the bootstrap's capped launch-eligibility word count.
        if (typeof loader.isCategoryLoaded === 'function') {
            return names.every(function (name) {
                return !!loader.isCategoryLoaded(name);
            });
        }
        const loadedCategories = Array.isArray(loader.loadedCategories) ? loader.loadedCategories : [];
        if (!loadedCategories.length) {
            return false;
        }

        const cachePrefix = getCurrentWordsetKey() + '::';
        const loadedLookup = {};
        loadedCategories.forEach(function (entry) {
            const key = String(entry || '').trim();
            if (!key) {
                return;
            }
            if (key.indexOf(cachePrefix) === 0) {
                loadedLookup[key.slice(cachePrefix.length)] = true;
                return;
            }
            loadedLookup[key] = true;
        });

        return names.every(function (name) {
            return !!loadedLookup[String(name || '').trim()];
        });
    }

    function getPracticeProgressLoadedTotalCount(categoryNames, answeredUniqueCount) {
        const names = Array.isArray(categoryNames) ? categoryNames.filter(Boolean) : [];
        if (!names.length) return 0;

        const starMode = getPracticeProgressStarMode();
        const starredLookup = getPracticeProgressStarredLookup();
        const seenWordIds = {};
        const answeredUnique = Math.max(0, parseInt(answeredUniqueCount, 10) || 0);
        let total = 0;

        names.forEach(function (name) {
            const words = (State.wordsByCategory && Array.isArray(State.wordsByCategory[name]))
                ? State.wordsByCategory[name]
                : [];
            words.forEach(function (word) {
                const wordId = parseInt(word && word.id, 10) || 0;
                if (!wordId || seenWordIds[wordId]) return;
                seenWordIds[wordId] = true;
                if (!isPracticeProgressEligibleWord(word)) return;
                if (starMode === 'only' && !starredLookup[wordId]) return;
                total += 1;
            });
        });

        return Math.max(answeredUnique, total);
    }

    function getPracticeProgressTotalCount(answeredUniqueCount) {
        const categoryNames = getPracticeProgressCategoryNames();
        if (!categoryNames.length) {
            return 0;
        }

        const answeredUnique = Math.max(0, parseInt(answeredUniqueCount, 10) || 0);
        const sessionTotal = getPracticeProgressSessionTotalCount(answeredUnique);
        if (sessionTotal > 0) {
            return sessionTotal;
        }

        const loadedTotal = getPracticeProgressLoadedTotalCount(categoryNames, answeredUnique);
        if (loadedTotal > 0 && areAllPracticeProgressCategoriesLoaded(categoryNames)) {
            return loadedTotal;
        }

        const configuredTotal = getPracticeProgressConfiguredCategoryTotalCount(categoryNames, answeredUnique);
        if (configuredTotal > 0) {
            return configuredTotal;
        }

        return loadedTotal;
    }

    function getPracticeProgressPendingCleanReplayWordIds() {
        const results = ensureQuizResultsShape();
        const attempts = results.wordAttempts || {};
        const pending = {};
        Object.keys(attempts).forEach(function (key) {
            const info = attempts[key] || {};
            const id = parseInt(key, 10) || 0;
            if (id > 0 && info.needsCleanReplay) {
                pending[id] = true;
            }
        });

        const forced = (State.practiceForcedReplays && typeof State.practiceForcedReplays === 'object')
            ? State.practiceForcedReplays
            : {};
        Object.keys(forced).forEach(function (key) {
            const id = parseInt(key, 10) || 0;
            const count = parseInt(forced[key], 10) || 0;
            if (id > 0 && count > 0) {
                pending[id] = true;
            }
        });

        const queues = (State.categoryRepetitionQueues && typeof State.categoryRepetitionQueues === 'object')
            ? State.categoryRepetitionQueues
            : {};
        Object.keys(queues).forEach(function (categoryName) {
            const queue = queues[categoryName];
            if (!Array.isArray(queue)) return;
            queue.forEach(function (item) {
                const id = parseInt(item && item.wordData && item.wordData.id, 10) || 0;
                if (id > 0 && item && item.needsCleanReplay) {
                    pending[id] = true;
                }
            });
        });

        return pending;
    }

    function getPracticeProgressAnsweredUniqueCount() {
        const results = ensureQuizResultsShape();
        const attempts = results.wordAttempts || {};
        const pendingCleanReplay = getPracticeProgressPendingCleanReplayWordIds();
        let count = 0;
        Object.keys(attempts).forEach(function (key) {
            const info = attempts[key] || {};
            const clean = parseInt(info.clean, 10) || 0;
            const id = parseInt(key, 10) || 0;
            if (clean > 0 && !(id > 0 && pendingCleanReplay[id])) {
                count += 1;
            }
        });
        return count;
    }

    function updatePracticeModeProgress() {
        const isPracticeMode = !State.isLearningMode && !State.isListeningMode && !State.isGenderMode && !State.isSelfCheckMode;
        if (!isPracticeMode) return;
        if (!Dom || typeof Dom.updateSimpleProgress !== 'function') return;

        const answeredUnique = getPracticeProgressAnsweredUniqueCount();
        const total = getPracticeProgressTotalCount(answeredUnique);
        if (total <= 0) return;

        const safeTotal = Math.max(1, total);
        const rawRatio = Math.max(0, Math.min(1, answeredUnique / safeTotal));
        const hasPendingCleanReplay = Object.keys(getPracticeProgressPendingCleanReplayWordIds()).length > 0;
        // Categories load asynchronously in practice mode; keep display monotonic
        // so late category loads cannot make progress appear to move backwards.
        // A wrong-answer replay is different: it reopens a word until a clean
        // replay round, so progress must be allowed to drop below its prior peak.
        practiceProgressMinDisplayRatio = hasPendingCleanReplay
            ? Math.min(practiceProgressMinDisplayRatio, rawRatio)
            : Math.max(practiceProgressMinDisplayRatio, rawRatio);
        try {
            Dom.updateSimpleProgress(answeredUnique, total, {
                minDisplayRatio: practiceProgressMinDisplayRatio
            });
        } catch (_) { /* no-op */ }
    }

    // --- Study star helpers (shared across wordset/study surfaces) ---
    const StarManager = (function () {
        let currentWord = null;
        let $starRow = null;
        let $starButton = null;
        let $listeningSlot = null;
        let listeningSlotObserver = null;
        let delegatedBound = false;
        const pendingStars = new Map();
        const failedStars = new Map();

        function ensurePrefs() {
            return ensureStudyPrefs();
        }

        function normalizeIds(list) {
            const seen = {};
            const ids = Array.isArray(list) ? list : [];
            return ids.map(id => parseInt(id, 10) || 0)
                .filter(id => id > 0 && !seen[id] && (seen[id] = true));
        }

        function getStarMode() {
            if (State && State.starModeOverride) {
                return normalizeStarMode(State.starModeOverride);
            }
            const prefs = ensurePrefs();
            const modeFromPrefs = prefs.starMode || prefs.star_mode;
            const modeFromFlash = (root.llToolsFlashcardsData && (root.llToolsFlashcardsData.starMode || root.llToolsFlashcardsData.star_mode)) || null;
            const mode = modeFromPrefs || modeFromFlash || 'normal';
            return normalizeStarMode(mode);
        }

        function isStarred(wordId) {
            if (!wordId) return false;
            const prefs = ensurePrefs();
            const ids = normalizeIds(prefs.starredWordIds);
            prefs.starredWordIds = ids;
            return ids.includes(parseInt(wordId, 10));
        }

        function setStarState(wordId, desiredState) {
            const prefs = ensurePrefs();
            const ids = normalizeIds(prefs.starredWordIds);
            const targetId = parseInt(wordId, 10);
            if (!targetId) { prefs.starredWordIds = ids; return false; }
            const has = ids.includes(targetId);
            const shouldStar = (typeof desiredState === 'boolean') ? desiredState : !has;
            let next = ids;
            if (shouldStar && !has) {
                next = ids.concat([targetId]);
            } else if (!shouldStar && has) {
                next = ids.filter(id => id !== targetId);
            }
            prefs.starredWordIds = normalizeIds(next);
            prefs.starred_word_ids = prefs.starredWordIds.slice();
            if (root.llToolsFlashcardsData) {
                const synced = prefs.starredWordIds.slice();
                root.llToolsFlashcardsData.starredWordIds = synced;
                root.llToolsFlashcardsData.starred_word_ids = synced;
                if (root.llToolsFlashcardsData.userStudyState) {
                    root.llToolsFlashcardsData.userStudyState.starred_word_ids = synced;
                }
            }
            if (root.llToolsStudyData && root.llToolsStudyData.payload && root.llToolsStudyData.payload.state) {
                root.llToolsStudyData.payload.state.starred_word_ids = prefs.starredWordIds.slice();
            }
            return shouldStar;
        }

        function broadcastStarChange(wordId, starred) {
            try {
                $(document).trigger('lltools:star-changed', [{ wordId: wordId, starred: starred }]);
            } catch (_) { /* no-op */ }
            try { syncSettingsPanelSelections(); } catch (_) { /* no-op */ }
        }

        function reflectSavedStar(wordId, starred) {
            if (isStarred(wordId) === starred) return;
            setStarState(wordId, starred);
            broadcastStarChange(wordId, starred);
            if ($starButton && Number($starButton.attr('data-word-id')) === wordId) {
                $starButton.attr('aria-pressed', String(starred)).text(starred ? '★' : '☆').toggleClass('active', starred);
            }
        }

        function renderStarSaveError() {
            const $notice = $('#ll-quiz-star-save-error');
            if (!failedStars.size) { $notice.remove(); return; }
            if ($notice.length) return;
            const $message = $('<div>', { id: 'll-quiz-star-save-error', role: 'alert' });
            $('<span>').text(getMessage('starSaveError', 'Unable to save right now.')).appendTo($message);
            $('<button>', { type: 'button', text: getMessage('retry', 'Retry') }).on('click', function () {
                for (const [id, desired] of Array.from(failedStars)) {
                    const previous = isStarred(id);
                    reflectSavedStar(id, desired);
                    saveOnlineStar(id, desired, previous);
                }
            }).appendTo($message);
            $message.appendTo(document.body);
        }

        async function saveOnlineStar(wordId, starred, previous) {
            const entry = pendingStars.get(wordId) || { confirmed: previous, revision: 0 };
            const revision = ++entry.revision;
            pendingStars.set(wordId, entry);
            failedStars.delete(wordId);
            renderStarSaveError();
            try {
                const savedIds = await root.LLToolsStarSave.save([{ wordId, starred }], getStudyPrefsAjaxContext());
                entry.confirmed = savedIds.includes(wordId);
            } catch (_) {
                if (entry.revision === revision) failedStars.set(wordId, starred);
            }
            // A later tap already owns the visible star. Keep the last acknowledged value
            // so that even two failed toggles can roll back to the original saved state.
            if (entry.revision !== revision) return;
            pendingStars.delete(wordId);
            reflectSavedStar(wordId, entry.confirmed);
            renderStarSaveError();
        }

        function getStarButton() {
            if ($starButton && $starButton.length) return $starButton;
            $starButton = $('<button>', {
                type: 'button',
                class: 'll-word-star ll-quiz-star-btn ll-tools-star-button',
                'aria-pressed': 'false',
                'aria-label': getMessage('starWord')
            }).text('☆');
            return $starButton;
        }

        function bindDelegatedClick() {
            if (delegatedBound) return;
            delegatedBound = true;
            $(document).off('click.llStarBtn').on('click.llStarBtn', '.ll-quiz-star-btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const targetId = parseInt($(this).attr('data-word-id'), 10) || (currentWord && currentWord.id) || 0;
                if (!targetId) return;
                const found = findWordInState(targetId);
                const wordObj = found ? found.word : (Number(currentWord?.id) === targetId ? currentWord : null);
                applyStarChange(wordObj || { id: targetId }, !isStarred(targetId));
            });
        }

        function getStarRow() {
            if ($starRow && $starRow.length) return $starRow;
            const $content = $('#ll-tools-flashcard-content');
            if (!$content.length) return null;
            $starRow = $('<div>', { id: 'll-quiz-star-row', class: 'll-quiz-star-row', style: 'display:none;' });
            $content.prepend($starRow);
            return $starRow;
        }

        function getListeningSlot() {
            const $controls = $('#ll-tools-listening-controls');
            if (!$controls || !$controls.length) {
                $listeningSlot = null;
                return null;
            }

            // Prefer an existing slot already in the DOM
            let $slot = $controls.find('.ll-listening-star-slot').first();
            if (!$slot.length && $listeningSlot && $listeningSlot.length) {
                const attached = $listeningSlot.closest('#ll-tools-listening-controls').length;
                if (!attached) {
                    try { $controls.prepend($listeningSlot); } catch (_) { /* no-op */ }
                }
                $slot = $listeningSlot;
            }

            if (!$slot || !$slot.length) {
                $slot = $('<div>', { class: 'll-listening-star-slot', style: 'display:none;' });
                $controls.prepend($slot);
            }

            $listeningSlot = $slot;
            return $slot;
        }

        function stopListeningSlotObserver() {
            if (listeningSlotObserver && typeof listeningSlotObserver.disconnect === 'function') {
                try { listeningSlotObserver.disconnect(); } catch (_) { /* no-op */ }
            }
            listeningSlotObserver = null;
        }

        function watchForListeningSlot(word, attempt) {
            stopListeningSlotObserver();
            if (typeof MutationObserver === 'undefined' || !word || !word.id) return;
            const targetNode = document.getElementById('ll-tools-flashcard-content')
                || document.getElementById('ll-tools-flashcard')
                || document.body;
            if (!targetNode) return;
            const maxAttempts = 5;
            if (attempt >= maxAttempts) return;
            try {
                listeningSlotObserver = new MutationObserver(function () {
                    if (!State || !State.isListeningMode) { stopListeningSlotObserver(); return; }
                    const controls = document.getElementById('ll-tools-listening-controls');
                    if (controls) {
                        stopListeningSlotObserver();
                        try {
                            updateForWord(word, { variant: 'listening', retryAttempt: (attempt || 0) + 1 });
                        } catch (_) { /* no-op */ }
                    }
                });
                listeningSlotObserver.observe(targetNode, { childList: true, subtree: true });
            } catch (_) {
                stopListeningSlotObserver();
            }
        }

        function ensureAudioInlineRow() {
            const $stack = $('#ll-tools-category-stack');
            const $repeat = $('#ll-tools-repeat-flashcard');
            if (!$stack.length || !$repeat.length) return null;
            let $row = $stack.find('.ll-quiz-star-audio-row');
            if (!$row.length) {
                $row = $('<div>', { class: 'll-quiz-star-audio-row' });
                $repeat.detach();
                $row.append($repeat);
                $stack.append($row);
            }
            $row.css('display', 'flex');
            $repeat.show();
            return $row;
        }

        function ensureImageInlineRow() {
            const $prompt = $('#ll-tools-prompt');
            if (!$prompt.length) return null;
            const $stack = $prompt.find('.ll-prompt-stack').first();
            const $imgWrap = $prompt.find('.ll-prompt-image-wrap').first();
            const $promptContent = $stack.length ? $stack : $imgWrap;
            if (!$promptContent.length) return null;

            let $row = $prompt.find('.ll-prompt-star-row');
            if (!$row.length) {
                $row = $('<div>', { class: 'll-prompt-star-row' });
                $promptContent.detach();
                $row.append($('<div>', { class: 'll-quiz-star-inline image-inline', style: 'display:none;' }));
                $row.append($promptContent);
                $row.append($('<div>', { class: 'll-quiz-star-spacer' }));
                $prompt.empty().append($row);
            } else if (!$row.find($promptContent).length) {
                const $existing = $row.find('.ll-prompt-stack, .ll-prompt-image-wrap').first();
                if ($existing.length) {
                    $existing.detach();
                }
                $promptContent.detach();
                const $inline = $row.find('.ll-quiz-star-inline.image-inline').first();
                if ($inline.length) {
                    $inline.after($promptContent);
                } else {
                    $row.append($promptContent);
                }
            }

            let $wrap = $row.find('.ll-quiz-star-inline.image-inline').first();
            if (!$wrap.length) {
                $wrap = $('<div>', { class: 'll-quiz-star-inline image-inline', style: 'display:none;' });
                $row.prepend($wrap);
            }
            if (!$row.find('.ll-quiz-star-spacer').length) {
                $row.append($('<div>', { class: 'll-quiz-star-spacer' }));
            }
            return $wrap;
        }

        function mountButton($target, variant) {
            const $btn = getStarButton();
            if (!$btn) return;
            $btn.toggleClass('listening-variant', variant === 'listening');
            if ($target && $target.length && !$target.has($btn).length) {
                $btn.detach();
                if ($target.hasClass('ll-quiz-star-audio-row')) {
                    $target.prepend($btn);
                } else {
                    $target.append($btn);
                }
            }
        }

        function setLoadingState(isLoading) {
            const $btn = getStarButton();
            if (!$btn || !$btn.length) return;
            const loading = !!isLoading;
            $btn
                .toggleClass('ll-round-loading', loading)
                .prop('disabled', loading)
                .attr('aria-disabled', loading ? 'true' : 'false');
        }

        function hide() {
            stopListeningSlotObserver();
            setLoadingState(false);
            if ($starButton) { $starButton.hide(); }
            $('#ll-tools-flashcard .ll-study-check-star-slot').prop('hidden', true);
            if ($starRow && $starRow.length) { $starRow.hide(); }
            if ($listeningSlot && $listeningSlot.length) { $listeningSlot.hide(); }
            try {
                const $audioRow = $('.ll-quiz-star-audio-row');
                if ($audioRow.length) { $audioRow.find('.ll-quiz-star-btn').hide(); }
                const $imageRow = $('.ll-quiz-star-inline.image-inline');
                if ($imageRow.length) { $imageRow.hide(); }
                const $spacers = $('.ll-quiz-star-spacer');
                if ($spacers.length) { $spacers.hide(); }
            } catch (_) { /* no-op */ }
        }

        function findWordInState(wordId) {
            const idStr = String(wordId);
            if (Array.isArray(State.categoryNames)) {
                for (const cat of State.categoryNames) {
                    const list = State.wordsByCategory && State.wordsByCategory[cat];
                    if (!Array.isArray(list)) continue;
                    const match = list.find(w => String(w.id) === idStr);
                    if (match) return { word: match, category: cat };
                }
            }
            return null;
        }

        function queueStarReplay(wordObj, categoryName) {
            const cname = categoryName || State.currentCategoryName;
            if (!cname || !wordObj) return;
            const queue = (State.categoryRepetitionQueues[cname] = State.categoryRepetitionQueues[cname] || []);
            const exists = queue.some(item => item && item.wordData && item.wordData.id === wordObj.id);
            if (exists) return;
            const base = State.categoryRoundCount[cname] || 0;
            const offset = (Util && typeof Util.randomInt === 'function') ? Util.randomInt(2, 3) : (Math.floor(Math.random() * 2) + 2);
            queue.push({ wordData: wordObj, reappearRound: base + offset, forceReplay: true });
        }

        function adjustPractice(wordId, isStarredFlag, starMode) {
            if (starMode === 'normal') return;
            if (!isStarredFlag) {
                const queues = State.categoryRepetitionQueues || {};
                Object.keys(queues).forEach(function (cat) {
                    const list = queues[cat];
                    if (Array.isArray(list)) {
                        queues[cat] = list.filter(item => item && item.wordData && item.wordData.id !== wordId);
                    }
                });
                if (State.practiceForcedReplays) {
                    delete State.practiceForcedReplays[String(wordId)];
                }
            }
            if (isStarredFlag) {
                const idx = State.usedWordIDs.indexOf(wordId);
                if (idx !== -1) State.usedWordIDs.splice(idx, 1);
                if (starMode === 'weighted') {
                    const found = findWordInState(wordId);
                    const wordObj = found ? found.word : currentWord;
                    const cat = found ? found.category : State.currentCategoryName;
                    queueStarReplay(wordObj, cat);
                }
            } else if (starMode === 'only' && !State.usedWordIDs.includes(wordId)) {
                State.usedWordIDs.push(wordId);
            }
        }

        function adjustLearning(wordId, isStarredFlag, starMode) {
            if (!State.isLearningMode) return;
            State.wordsToIntroduce = Array.isArray(State.wordsToIntroduce) ? State.wordsToIntroduce : [];
            State.introducedWordIDs = Array.isArray(State.introducedWordIDs) ? State.introducedWordIDs : [];
            State.wrongAnswerQueue = Array.isArray(State.wrongAnswerQueue) ? State.wrongAnswerQueue : [];
            State.learningWordSets = Array.isArray(State.learningWordSets) ? State.learningWordSets : [];
            State.learningWordSetIndex = parseInt(State.learningWordSetIndex, 10) || 0;
            State.wordCorrectCounts = State.wordCorrectCounts || {};
            State.wordIntroductionProgress = State.wordIntroductionProgress || {};
            if (starMode !== 'only') return;

            const recalcLearningWordSetSignature = function () {
                const seen = {};
                const allIds = [];
                (State.learningWordSets || []).forEach(function (set) {
                    (Array.isArray(set) ? set : []).forEach(function (id) {
                        const num = parseInt(id, 10);
                        if (!num || seen[num]) return;
                        seen[num] = true;
                        allIds.push(num);
                    });
                });
                State.learningWordSetSignature = allIds.sort(function (a, b) { return a - b; }).join(',');
            };

            if (!isStarredFlag) {
                State.wordsToIntroduce = State.wordsToIntroduce.filter(id => id !== wordId);
                State.introducedWordIDs = State.introducedWordIDs.filter(id => id !== wordId);
                State.wrongAnswerQueue = State.wrongAnswerQueue.filter(item => item && item.id !== wordId);
                delete State.wordCorrectCounts[wordId];
                delete State.wordIntroductionProgress[wordId];
                if (State.wordsAnsweredSinceLastIntro && typeof State.wordsAnsweredSinceLastIntro.delete === 'function') {
                    State.wordsAnsweredSinceLastIntro.delete(wordId);
                }
                if (State.learningWordSets.length) {
                    State.learningWordSets = State.learningWordSets.map(function (set) {
                        return (Array.isArray(set) ? set : []).filter(function (id) { return id !== wordId; });
                    }).filter(function (set) { return set.length > 0; });
                    if (!State.learningWordSets.length) {
                        State.learningWordSetIndex = 0;
                        State.wordsToIntroduce = [];
                    } else {
                        State.learningWordSetIndex = Math.max(0, Math.min(State.learningWordSetIndex, State.learningWordSets.length - 1));
                        State.wordsToIntroduce = State.learningWordSets[State.learningWordSetIndex].slice();
                    }
                    recalcLearningWordSetSignature();
                }
            } else {
                if (!State.wordsToIntroduce.includes(wordId) && !State.introducedWordIDs.includes(wordId)) {
                    State.wordsToIntroduce.push(wordId);
                }
                if (State.learningWordSets.length) {
                    const alreadyPresent = State.learningWordSets.some(function (set) {
                        return Array.isArray(set) && set.indexOf(wordId) !== -1;
                    });
                    if (!alreadyPresent) {
                        const idx = Math.max(0, Math.min(State.learningWordSetIndex, State.learningWordSets.length - 1));
                        State.learningWordSets[idx] = Array.isArray(State.learningWordSets[idx]) ? State.learningWordSets[idx] : [];
                        State.learningWordSets[idx].push(wordId);
                        State.wordsToIntroduce = State.learningWordSets[idx].slice();
                        recalcLearningWordSetSignature();
                    }
                }
            }
            const total = new Set([...(State.wordsToIntroduce || []), ...(State.introducedWordIDs || [])]).size;
            State.totalWordCount = total;
        }

        function adjustListening(wordId, isStarredFlag, starMode) {
            const listening = root.LLFlashcards && root.LLFlashcards.Modes && root.LLFlashcards.Modes.Listening;
            if (listening && typeof listening.onStarChange === 'function') {
                try {
                    return !!listening.onStarChange(wordId, isStarredFlag, starMode);
                } catch (_) {
                    return false;
                }
            }
            return false;
        }

        function applyStarChange(word, desiredState) {
            if (Util.allowsStars?.() === false || !canUseStudyPrefsRuntime()) return;
            const wordId = word && word.id ? parseInt(word.id, 10) : 0;
            if (!wordId) return;
            currentWord = word;
            const previouslyStarred = isStarred(wordId);
            const starredNow = setStarState(wordId, desiredState);
            let starMode = getStarMode();
            if (starMode === 'only' && !starredNow) {
                if (maybeFallbackStarModeForSingleCategoryQuiz('star-change')) {
                    starMode = getStarMode();
                }
            }
            State.starPlayCounts = State.starPlayCounts || {};
            if (State.starPlayCounts[wordId] === undefined) {
                State.starPlayCounts[wordId] = 0;
            }
            if (!starredNow && State.starPlayCounts[wordId] > 1) {
                State.starPlayCounts[wordId] = 1;
            }
            if (starredNow) {
                const foundCat = findWordInState(wordId);
                const catName = foundCat ? foundCat.category : State.currentCategoryName;
                State.completedCategories = State.completedCategories || {};
                if (catName) {
                    State.completedCategories[catName] = false;
                    if (Array.isArray(State.categoryNames) && !State.categoryNames.includes(catName)) {
                        State.categoryNames.push(catName);
                    }
                }
            }
            // Do not force-advance here; keep the current round intact and apply star effects on subsequent picks.
            if (!State.isLearningMode && !State.isListeningMode) {
                adjustPractice(wordId, starredNow, starMode);
            } else if (State.isListeningMode) {
                adjustListening(wordId, starredNow, starMode);
            } else {
                adjustLearning(wordId, starredNow, starMode);
            }
            broadcastStarChange(wordId, starredNow);
            if (isOfflineRuntime()) persistStudyPrefsDebounced({ immediate: true, starChange: { wordId, enabled: starredNow } });
            else saveOnlineStar(wordId, starredNow, previouslyStarred);
            updateForWord(currentWord, { variant: State.isListeningMode ? 'listening' : 'content' });
        }

        function updateForWord(word, options) {
            currentWord = word || null;
            if (Util.allowsStars?.() === false || !canUseStudyPrefsRuntime()) {
                hide();
                return;
            }
            const prefs = ensurePrefs();
            if (!prefs) {
                hide();
                return;
            }
            if (Util && typeof Util.isPromptCard === 'function' && Util.isPromptCard(word)) {
                hide();
                return;
            }
            const retryAttempt = parseInt((options && options.retryAttempt) || 0, 10) || 0;
            const variant = options && options.variant === 'listening' ? 'listening' : 'content';
            if (!word || !word.id || (!Array.isArray(prefs.starredWordIds) && !prefs.starMode)) {
                hide();
                return;
            }
            const isListening = variant === 'listening';
            let $container = null;
            if (isListening) {
                $container = getListeningSlot();
                if (!$container || !$container.length) {
                    hide();
                    watchForListeningSlot(word, retryAttempt);
                    if (retryAttempt < 4 && word && word.id) {
                        setTimeout(function () {
                            try {
                                if (!State || !State.isListeningMode) return;
                                if (!currentWord || String(currentWord.id) !== String(word.id)) return;
                                updateForWord(word, { variant: 'listening', retryAttempt: retryAttempt + 1 });
                            } catch (_) { /* no-op */ }
                        }, 40 * (retryAttempt + 1));
                    }
                    return;
                }
                stopListeningSlotObserver();
            } else if (State.isSelfCheckMode) {
                stopListeningSlotObserver();
                $container = $('#ll-tools-flashcard .ll-study-check-star-slot').first();
            } else {
                stopListeningSlotObserver();
                const promptType = State && State.currentPromptType ? State.currentPromptType : (root.LLFlashcards && root.LLFlashcards.Selection && typeof root.LLFlashcards.Selection.getCategoryPromptType === 'function'
                    ? root.LLFlashcards.Selection.getCategoryPromptType(State.currentCategoryName)
                    : 'audio');
                if (promptTypeHasImage(promptType)) {
                    $container = ensureImageInlineRow() || getStarRow();
                    if ($container && !$container.hasClass('ll-quiz-star-inline')) {
                        $container = ensureImageInlineRow();
                    }
                } else {
                    $container = ensureAudioInlineRow() || getStarRow();
                }
            }
            if (!$container || !$container.length) {
                hide();
                return;
            }
            const $btn = getStarButton();
            if (!$btn) { hide(); return; }
            bindDelegatedClick();
            mountButton($container, variant);
            const active = isStarred(word.id);
            $btn.attr('aria-pressed', active ? 'true' : 'false')
                .text(active ? '★' : '☆')
                .toggleClass('active', active)
                .attr('data-word-id', word.id);
            setLoadingState(false);
            $btn.show();
            if (State.isSelfCheckMode) {
                $container.prop('hidden', false);
            } else if (isListening) {
                $container.show();
            } else if ($container.hasClass('ll-quiz-star-inline')) {
                $container.show();
                try { $container.closest('.ll-prompt-star-row').find('.ll-quiz-star-spacer').show(); } catch (_) {}
            } else {
                $container.show();
            }
        }

        return {
            updateForWord,
            hide,
            setLoadingState,
            isStarred,
            applyStarChange,
            getStarMode,
            getCurrentWord: function () { return currentWord; }
        };
    })();
    root.LLFlashcards.StarManager = StarManager;

    // Init audio
    root.FlashcardAudio.initializeAudio();
    root.FlashcardLoader.loadAudio(root.FlashcardAudio.getCorrectAudioURL());
    root.FlashcardLoader.loadAudio(root.FlashcardAudio.getWrongAudioURL());


    function isModeAllowed(mode) {
        const allowed = (root.llToolsFlashcardsData || {}).availableModes;
        return !Array.isArray(allowed) || allowed.indexOf(mode) !== -1;
    }

    function isListeningSupportedForCategories(categoryNames) {
        if (!isModeAllowed('listening')) return false;
        if (Selection && typeof Selection.isListeningSupportedForCategories === 'function') {
            return Selection.isListeningSupportedForCategories(categoryNames);
        }
        return (Array.isArray(categoryNames) ? categoryNames : []).some(function (name) {
            const cfg = findCategoryConfigByName(name);
            return !!(cfg && cfg.listening_supported);
        });
    }

    function resolveAllowedMode(mode, categoryNames, preserveGenderPlan) {
        const requested = isSelfCheckMode(mode) ? 'self-check' : mode;
        const supported = function (candidate) {
            if (!isModeAllowed(candidate)) return false;
            if (candidate === 'learning') return isLearningSupportedForCategories(categoryNames);
            if (candidate === 'self-check') return isSelfCheckSupportedForCategories(categoryNames);
            if (candidate === 'gender') return !!preserveGenderPlan || isGenderSupportedForSelection(categoryNames);
            if (candidate === 'listening') return isListeningSupportedForCategories(categoryNames);
            return candidate === 'practice' && (Selection?.isPracticeSupportedForCategories?.(categoryNames) ?? true);
        };
        if (supported(requested)) return requested;
        return ['practice', 'learning', 'self-check', 'gender', 'listening'].find(supported) || '';
    }

    function isLearningSupportedForCategories(categoryNames) {
        if (!isModeAllowed('learning')) return false;
        const names = Array.isArray(categoryNames) ? categoryNames : [];
        try {
            if (Selection && typeof Selection.isLearningSupportedForCategories === 'function') {
                return Selection.isLearningSupportedForCategories(names);
            }
            if (!Selection || typeof Selection.getCategoryConfig !== 'function') return true;
            if (!names.length) return true;
            return names.every(function (name) {
                const cfg = Selection.getCategoryConfig(name);
                return cfg.learning_supported !== false;
            });
        } catch (e) {
            return true;
        }
    }

    function isLearningSupportedForCurrentSelection() {
        return isLearningSupportedForCategories(State.categoryNames);
    }

    function isSelfCheckSupportedForCategories(categoryNames) {
        if (!isModeAllowed('self-check')) return false;
        const names = Array.isArray(categoryNames) ? categoryNames : [];
        try {
            if (Selection && typeof Selection.isSelfCheckSupportedForCategories === 'function') {
                return Selection.isSelfCheckSupportedForCategories(names);
            }
            if (!Selection || typeof Selection.getCategoryConfig !== 'function') return true;
            if (!names.length) return true;
            return names.every(function (name) {
                const cfg = Selection.getCategoryConfig(name);
                return cfg.self_check_supported !== false;
            });
        } catch (e) {
            return true;
        }
    }

    function isSelfCheckSupportedForCurrentSelection() {
        return isSelfCheckSupportedForCategories(State.categoryNames);
    }

    function isGenderSupportedForSelection(categoryNames) {
        if (!isModeAllowed('gender')) return false;
        try {
            if (Selection && typeof Selection.isGenderSupportedForCategories === 'function') {
                return Selection.isGenderSupportedForCategories(categoryNames);
            }
            if (!Selection || typeof Selection.getCategoryConfig !== 'function') return false;
            const names = Array.isArray(categoryNames) ? categoryNames : [];
            if (!names.length) return false;
            return names.some(function (name) {
                const cfg = Selection.getCategoryConfig(name);
                if (!cfg || !Object.prototype.hasOwnProperty.call(cfg, 'gender_supported')) {
                    return false;
                }
                return parseBooleanFlag(cfg.gender_supported);
            });
        } catch (e) {
            return false;
        }
    }

    function isGenderSupportedForCurrentSelection() {
        return isGenderSupportedForSelection(State.categoryNames);
    }

    function isSelfCheckMode(mode) {
        const normalized = String(mode || '').trim().toLowerCase();
        return normalized === 'self-check' || normalized === 'self_check';
    }

    function getCurrentModeKey() {
        if (State.isGenderMode) { return 'gender'; }
        if (State.isListeningMode) { return 'listening'; }
        if (State.isLearningMode) { return 'learning'; }
        if (State.isSelfCheckMode) { return 'self-check'; }
        return 'practice';
    }

    function getProgressTracker() {
        return root.LLFlashcards && root.LLFlashcards.ProgressTracker
            ? root.LLFlashcards.ProgressTracker
            : null;
    }

    function categoryNamesToIds(categoryNames) {
        const names = Array.isArray(categoryNames) ? categoryNames : [];
        const seen = {};
        const out = [];
        names.forEach(function (name) {
            const cfg = findCategoryConfigByName(name);
            const id = cfg ? (parseInt(cfg.id, 10) || 0) : 0;
            if (!id || seen[id]) { return; }
            seen[id] = true;
            out.push(id);
        });
        return out;
    }

    function normalizeCategoryNameList(categoryNames) {
        const list = Array.isArray(categoryNames)
            ? categoryNames
            : (categoryNames ? [categoryNames] : []);
        const seen = {};
        const out = [];
        list.forEach(function (name) {
            const normalized = String(name || '').trim();
            if (!normalized) { return; }
            const dedupeKey = normalized.toLowerCase();
            if (seen[dedupeKey]) { return; }
            seen[dedupeKey] = true;
            out.push(normalized);
        });
        return out;
    }

    function getLastLaunchPlan() {
        const data = root.llToolsFlashcardsData || {};
        if (data.lastLaunchPlan && typeof data.lastLaunchPlan === 'object') {
            return data.lastLaunchPlan;
        }
        if (data.last_launch_plan && typeof data.last_launch_plan === 'object') {
            return data.last_launch_plan;
        }
        return {};
    }

    // Wordset multi-select practice launches can intentionally mix image/text categories
    // because each round keeps its answer pool inside the active category.
    function shouldPreserveMixedPresentationForLaunch() {
        const lastPlan = getLastLaunchPlan();
        const details = (lastPlan.details && typeof lastPlan.details === 'object')
            ? lastPlan.details
            : {};
        const raw = details.preserve_mixed_presentation;
        if (raw === true || raw === 1) {
            return true;
        }
        if (typeof raw === 'string') {
            const normalized = raw.trim().toLowerCase();
            return normalized === '1' || normalized === 'true' || normalized === 'yes' || normalized === 'on';
        }
        return false;
    }

    function findCategoryConfigByName(categoryName) {
        const target = String(categoryName || '').trim();
        if (!target) {
            return null;
        }
        const categories = (root.llToolsFlashcardsData && Array.isArray(root.llToolsFlashcardsData.categories))
            ? root.llToolsFlashcardsData.categories
            : [];
        const lowered = target.toLowerCase();
        return categories.find(function (cat) {
            if (!cat) { return false; }
            const name = String(cat.name || '').trim();
            const slug = String(cat.slug || '').trim();
            if (!name && !slug) { return false; }
            if (name === target || slug === target) { return true; }
            return (name && name.toLowerCase() === lowered) || (slug && slug.toLowerCase() === lowered);
        }) || null;
    }

    function getCategoryAspectBucketByName(categoryName) {
        const cat = findCategoryConfigByName(categoryName);
        if (!cat) {
            return 'no-image';
        }
        const bucket = String(cat.aspect_bucket || cat.aspectBucket || '').trim();
        return bucket || 'no-image';
    }

    function filterCategoryNamesByAspectBucket(categoryNames, options) {
        const names = normalizeCategoryNameList(categoryNames);
        if (names.length < 2) {
            return names;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const bucketByName = {};
        const groups = {};
        names.forEach(function (name) {
            const bucket = getCategoryAspectBucketByName(name);
            bucketByName[name] = bucket;
            if (!groups[bucket]) {
                groups[bucket] = [];
            }
            groups[bucket].push(name);
        });

        const bucketKeys = Object.keys(groups);
        if (bucketKeys.length < 2) {
            return names;
        }

        const preferredName = String(opts.preferCategoryName || names[0] || '').trim();
        let preferredBucket = preferredName ? (bucketByName[preferredName] || '') : '';
        if (!preferredBucket || !groups[preferredBucket] || !groups[preferredBucket].length) {
            preferredBucket = bucketKeys[0] || '';
        }
        if (!preferredBucket || !groups[preferredBucket] || !groups[preferredBucket].length) {
            return names;
        }

        const filtered = names.filter(function (name) {
            return bucketByName[name] === preferredBucket;
        });
        return filtered.length ? filtered : names;
    }

    function resolveWordsetIdForProgress() {
        const data = root.llToolsFlashcardsData || {};
        const userState = data.userStudyState || {};
        const fromState = parseInt(userState.wordset_id, 10) || 0;
        if (fromState > 0) {
            return fromState;
        }
        if (Array.isArray(data.wordsetIds) && data.wordsetIds.length) {
            const first = parseInt(data.wordsetIds[0], 10) || 0;
            if (first > 0) {
                return first;
            }
        }
        return 0;
    }

    function resolveCategoryIdByName(categoryName) {
        const target = String(categoryName || '').trim();
        if (!target) {
            return 0;
        }
        const categories = (root.llToolsFlashcardsData && Array.isArray(root.llToolsFlashcardsData.categories))
            ? root.llToolsFlashcardsData.categories
            : [];
        const lowered = target.toLowerCase();
        const found = categories.find(function (cat) {
            if (!cat) { return false; }
            const name = String(cat.name || '').toLowerCase();
            const slug = String(cat.slug || '').toLowerCase();
            return (name && name === lowered) || (slug && slug === lowered);
        });
        return found ? (parseInt(found.id, 10) || 0) : 0;
    }

    function resolveCategoryForWordProgress(targetWord, fallbackCategoryName) {
        const word = targetWord || {};
        const categoryName = (Selection && typeof Selection.getTargetCategoryName === 'function')
            ? (Selection.getTargetCategoryName(word) || fallbackCategoryName || State.currentCategoryName || '')
            : (fallbackCategoryName || State.currentCategoryName || '');
        const config = findCategoryConfigByName(categoryName);
        return {
            category_id: resolveCategoryIdByName(categoryName),
            category_name: config ? String(config.name || categoryName || '') : categoryName
        };
    }

    function getPromptCardIdForProgress(targetWord) {
        if (Util && typeof Util.isPromptCard === 'function' && Util.isPromptCard(targetWord)) {
            return (Util && typeof Util.getPromptCardId === 'function')
                ? Util.getPromptCardId(targetWord)
                : (parseInt(targetWord && targetWord.id, 10) || 0);
        }
        return 0;
    }

    function getProgressWordIdForProgress(targetWord) {
        if (Util && typeof Util.getProgressWordId === 'function') {
            return Util.getProgressWordId(targetWord);
        }
        return parseInt(targetWord && targetWord.id, 10) || 0;
    }

    function updateProgressTrackerContext(modeOverride, categoryNamesOverride) {
        const tracker = getProgressTracker();
        if (!tracker || typeof tracker.setContext !== 'function') {
            return;
        }
        const names = Array.isArray(categoryNamesOverride) && categoryNamesOverride.length
            ? categoryNamesOverride
            : (Array.isArray(State.categoryNames) ? State.categoryNames : []);
        tracker.setContext({
            mode: modeOverride || getCurrentModeKey(),
            wordsetId: resolveWordsetIdForProgress(),
            categoryIds: categoryNamesToIds(names)
        });
    }

    function incrementLocalPracticeExposureCount(targetWord) {
        if ((!isUserLoggedIn() && !isOfflineRuntime()) || getCurrentModeKey() !== 'practice' || !targetWord || typeof targetWord !== 'object') {
            return;
        }

        const raw = parseInt(targetWord.practice_exposure_count, 10);
        const current = Number.isFinite(raw) && raw > 0 ? raw : 0;
        targetWord.practice_exposure_count = current + 1;
    }

    function trackWordExposureForProgress(targetWord, fallbackCategoryName) {
        const promptCardId = getPromptCardIdForProgress(targetWord);
        const progressWordId = getProgressWordIdForProgress(targetWord);
        if (!targetWord || (!progressWordId && !promptCardId)) {
            return;
        }

        incrementLocalPracticeExposureCount(targetWord);

        const tracker = getProgressTracker();
        if (!tracker || typeof tracker.trackWordExposure !== 'function') {
            return;
        }
        const cat = resolveCategoryForWordProgress(targetWord, fallbackCategoryName);
        const payload = promptCardId > 0 ? { prompt_card_id: promptCardId } : {};
        tracker.trackWordExposure({
            mode: getCurrentModeKey(),
            word: targetWord,
            wordId: progressWordId,
            categoryId: cat.category_id,
            categoryName: cat.category_name,
            wordsetId: resolveWordsetIdForProgress(),
            payload: payload
        });
        if (!promptCardId && typeof tracker.hydrateWords === 'function') {
            tracker.hydrateWords([targetWord]);
        }
    }

    function normalizePracticeRecordingTypeForProgress(value) {
        return String(value || '')
            .trim()
            .toLowerCase()
            .replace(/[\s_]+/g, '-')
            .replace(/[^a-z0-9-]/g, '');
    }

    function getPracticeRecordingTypesForProgress(targetWord) {
        const types = Array.isArray(targetWord && targetWord.practice_recording_types)
            ? targetWord.practice_recording_types
            : [];
        const seen = {};
        return types.map(function (type) {
            return normalizePracticeRecordingTypeForProgress(type);
        }).filter(function (type) {
            if (!type || seen[type]) {
                return false;
            }
            seen[type] = true;
            return true;
        });
    }

    function getPracticeAudioTimingForProgress() {
        const audioApi = root.FlashcardAudio;
        if (!audioApi || typeof audioApi.getCurrentTargetAudio !== 'function') {
            return {};
        }

        const audio = audioApi.getCurrentTargetAudio();
        if (!audio) {
            return {};
        }

        const duration = (typeof audio.duration === 'number' && isFinite(audio.duration) && audio.duration > 0)
            ? audio.duration
            : 0;
        const currentTime = Math.max(0, (typeof audio.currentTime === 'number' && isFinite(audio.currentTime)) ? audio.currentTime : 0);
        const ratio = (duration > 0)
            ? Math.max(0, Math.min(1, currentTime / duration))
            : (audio.ended ? 1 : 0);
        const answeredBeforeAudioEnd = !audio.ended && (duration <= 0 || currentTime < (duration - 0.02));

        return {
            audio_progress_ratio: Number(ratio.toFixed(3)),
            answered_before_audio_end: answeredBeforeAudioEnd
        };
    }

    function trackWordOutcomeForProgress(targetWord, isCorrect, hadWrongBefore, fallbackCategoryName, payload) {
        const tracker = getProgressTracker();
        const promptCardId = getPromptCardIdForProgress(targetWord);
        const progressWordId = getProgressWordIdForProgress(targetWord);
        if (!tracker || typeof tracker.trackWordOutcome !== 'function' || !targetWord || (!progressWordId && !promptCardId)) {
            return;
        }
        const cat = resolveCategoryForWordProgress(targetWord, fallbackCategoryName);
        const nextPayload = (payload && typeof payload === 'object') ? Object.assign({}, payload) : {};
        if (promptCardId > 0) {
            nextPayload.prompt_card_id = promptCardId;
        }
        if (getCurrentModeKey() === 'learning') {
            const source = root.LLFlashcards.Modes?.Learning?.dailyOutcomeSource?.(targetWord.id);
            if (source) nextPayload.event_source = source;
        }
        if (getCurrentModeKey() === 'practice') {
            const recordingType = normalizePracticeRecordingTypeForProgress(targetWord.__practiceRecordingType);
            const availableRecordingTypes = getPracticeRecordingTypesForProgress(targetWord);
            if (recordingType) {
                nextPayload.recording_type = recordingType;
            }
            if (availableRecordingTypes.length) {
                nextPayload.available_recording_types = availableRecordingTypes.slice();
            }
            Object.assign(nextPayload, getPracticeAudioTimingForProgress());
        }
        tracker.trackWordOutcome({
            mode: getCurrentModeKey(),
            word: targetWord,
            wordId: progressWordId,
            categoryId: cat.category_id,
            categoryName: cat.category_name,
            wordsetId: resolveWordsetIdForProgress(),
            isCorrect: !!isCorrect,
            hadWrongBefore: !!hadWrongBefore,
            payload: nextPayload
        });
        if (!promptCardId && typeof tracker.hydrateWords === 'function') {
            tracker.hydrateWords([targetWord]);
        }
    }

    function triggerSelfCheckFlowFromFlashcard() {
        const dashboardApi = root.LLToolsStudyDashboard;
        if (!dashboardApi || typeof dashboardApi.startSelfCheck !== 'function') {
            return false;
        }

        Promise.resolve(closeFlashcard())
            .catch(function () { return undefined; })
            .finally(function () {
                try {
                    dashboardApi.startSelfCheck();
                } catch (err) {
                    console.warn('LL Tools: failed to open self-check flow', err);
                }
            });
        return true;
    }



    function getActiveModeModule() {
        const Modes = root.LLFlashcards && root.LLFlashcards.Modes;
        if (!Modes) return null;
        if (State.isGenderMode && Modes.Gender) return Modes.Gender;
        if (State.isListeningMode && Modes.Listening) return Modes.Listening;
        if (State.isLearningMode && Modes.Learning) return Modes.Learning;
        if (State.isSelfCheckMode && Modes.SelfCheck) return Modes.SelfCheck;
        return Modes.Practice || null;
    }

    function cancelListeningCategoryPrefetch() {
        const Modes = root.LLFlashcards && root.LLFlashcards.Modes;
        if (!Modes || !Modes.Listening || typeof Modes.Listening.cancelPendingCategoryLoads !== 'function') {
            return;
        }
        try {
            Modes.Listening.cancelPendingCategoryLoads();
        } catch (_) { /* no-op */ }
    }

    function callModeHook(name, ...args) {
        const module = getActiveModeModule();
        if (module && typeof module[name] === 'function') {
            try {
                return module[name](...args);
            } catch (err) {
                console.error(`Mode hook ${name} failed:`, err);
            }
        }
        return undefined;
    }

    function getSettingsElements() {
        return {
            $wrap: $('#ll-tools-settings-control'),
            $panel: $('#ll-tools-settings-panel'),
            $button: $('#ll-tools-settings-button')
        };
    }

    function syncStarModeButtons($buttons, options) {
        if (!$buttons || !$buttons.length) return;
        const starMode = getEffectiveRuntimeStarMode();
        const defaultCanUse = canUseStarOnlyForCurrentSelection();
        const hasOverride = options && Object.prototype.hasOwnProperty.call(options, 'canUseStarOnly');
        const override = hasOverride ? options.canUseStarOnly : null;

        $buttons.each(function () {
            const $btn = $(this);
            const val = String($btn.data('star-mode') || '');
            if (!val) { return; }
            let allowOnly = defaultCanUse;
            if (typeof override === 'function') {
                try {
                    allowOnly = !!override(this, $btn);
                } catch (_) {
                    allowOnly = defaultCanUse;
                }
            } else if (typeof override === 'boolean') {
                allowOnly = override;
            }

            const isActive = val === starMode;
            const shouldDisable = (val === 'only') && !allowOnly;

            $btn.toggleClass('active', isActive).attr('aria-pressed', isActive ? 'true' : 'false');

            if (shouldDisable) {
                $btn.prop('disabled', true)
                    .attr('aria-disabled', 'true')
                    .removeClass('active')
                    .attr('aria-pressed', 'false');
            } else {
                $btn.prop('disabled', false)
                    .attr('aria-disabled', 'false');
            }
        });
    }

    function syncSettingsPanelSelections() {
        const { $panel } = getSettingsElements();
        if (!$panel.length) return;
        const fast = !!prefersFastTransitions();
        syncStarModeButtons($panel.find('[data-star-mode]'));

        $panel.find('[data-speed]').each(function () {
            const val = String($(this).data('speed') || '');
            const isFast = val === 'fast';
            const isActive = isFast === fast || (!isFast && !fast && val !== 'fast');
            $(this).toggleClass('active', isActive).attr('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    function setSettingsOpen(isOpen) {
        const { $panel, $button } = getSettingsElements();
        if (!$panel.length || !$button.length) return;
        const open = !!isOpen;
        $panel.attr('aria-hidden', open ? 'false' : 'true');
        $button.attr('aria-expanded', open ? 'true' : 'false');
        if (open) {
            syncSettingsPanelSelections();
        }
    }

    function updateStudyPrefs(updates) {
        const prefs = ensureStudyPrefs();
        if (updates && typeof updates === 'object') {
            if (typeof updates.fastTransitions === 'boolean') {
                prefs.fastTransitions = updates.fastTransitions;
                prefs.fast_transitions = updates.fastTransitions;
            }
        }
        root.llToolsStudyPrefs = prefs;
        if (root.llToolsFlashcardsData) {
            root.llToolsFlashcardsData.starMode = 'normal';
            root.llToolsFlashcardsData.star_mode = 'normal';
            if (typeof prefs.fastTransitions !== 'undefined') {
                root.llToolsFlashcardsData.fastTransitions = !!prefs.fastTransitions;
                root.llToolsFlashcardsData.fast_transitions = !!prefs.fastTransitions;
            }
            if (root.llToolsFlashcardsData.userStudyState) {
                const state = root.llToolsFlashcardsData.userStudyState;
                state.star_mode = 'normal';
                state.fast_transitions = typeof prefs.fastTransitions !== 'undefined'
                    ? !!prefs.fastTransitions
                    : state.fast_transitions;
                if (Array.isArray(prefs.starredWordIds)) {
                    state.starred_word_ids = prefs.starredWordIds.slice();
                }
            }
        }
        if (root.llToolsStudyData && root.llToolsStudyData.payload && root.llToolsStudyData.payload.state) {
            const state = root.llToolsStudyData.payload.state;
            state.star_mode = 'normal';
            state.fast_transitions = typeof prefs.fastTransitions !== 'undefined'
                ? !!prefs.fastTransitions
                : state.fast_transitions;
            if (Array.isArray(prefs.starredWordIds)) {
                state.starred_word_ids = prefs.starredWordIds.slice();
            }
        }
        return prefs;
    }

    function buildStudyPrefsPayload() {
        const prefs = ensureStudyPrefs();
        const data = root.llToolsFlashcardsData || {};
        const baseState = data.userStudyState || {};
        const normalizeIds = function (list) {
            const seen = {};
            return (Array.isArray(list) ? list : []).map(function (val) { return parseInt(val, 10) || 0; })
                .filter(function (id) { return id > 0 && !seen[id] && (seen[id] = true); });
        };

        const fastTransitions = prefs.fastTransitions ?? prefs.fast_transitions ?? data.fastTransitions ?? data.fast_transitions ?? false;

        return {
            wordset_id: parseInt(baseState.wordset_id, 10) || 0,
            category_ids: normalizeIds(baseState.category_ids || []),
            starred_word_ids: normalizeIds(prefs.starredWordIds || prefs.starred_word_ids || []),
            star_mode: 'normal',
            fast_transitions: !!fastTransitions
        };
    }

    function applySavedStudyState(savedState) {
        if (!savedState || typeof savedState !== 'object') {
            return;
        }

        const prefs = ensureStudyPrefs();
        // Online star edits have their own acknowledgement. A settings response may
        // have captured its list before a newer star tap, even on this page.
        const normalizedIds = normalizeStudyPrefIds(isOfflineRuntime() ? savedState.starred_word_ids : prefs.starredWordIds);
        const normalizedState = Object.assign({}, savedState, { star_mode: 'normal', starred_word_ids: normalizedIds });

        prefs.starredWordIds = normalizedIds;
        prefs.starred_word_ids = normalizedIds.slice();
        prefs.starMode = 'normal';
        prefs.star_mode = 'normal';
        prefs.fastTransitions = parseBool(savedState.fast_transitions);
        prefs.fast_transitions = prefs.fastTransitions;
        root.llToolsStudyPrefs = prefs;

        if (root.llToolsFlashcardsData) {
            root.llToolsFlashcardsData.userStudyState = normalizedState;
            root.llToolsFlashcardsData.starredWordIds = normalizedIds.slice();
            root.llToolsFlashcardsData.starred_word_ids = normalizedIds.slice();
            root.llToolsFlashcardsData.starMode = 'normal';
            root.llToolsFlashcardsData.star_mode = 'normal';
            root.llToolsFlashcardsData.fastTransitions = !!prefs.fastTransitions;
            root.llToolsFlashcardsData.fast_transitions = !!prefs.fastTransitions;
        }
        if (root.llToolsStudyData && root.llToolsStudyData.payload) {
            root.llToolsStudyData.payload.state = Object.assign(
                {},
                root.llToolsStudyData.payload.state || {},
                normalizedState
            );
        }
    }

    function mergeOfflineStudyPrefsFromRemoteState(remoteState) {
        if (!isOfflineRuntime() || !remoteState || typeof remoteState !== 'object') {
            return false;
        }
        const existing = getOfflineStudyPrefsStoreSnapshot();
        if (existing === undefined || (existing && (parseBool(existing.sync_pending, false) || hasMeaningfulOfflineStudyPrefs(existing)))) {
            return false;
        }

        const mergedPrefs = {
            starred_word_ids: normalizeStudyPrefIds(remoteState.starred_word_ids || []),
            star_mode: 'normal',
            fast_transitions: parseBool(remoteState.fast_transitions, false)
        };
        saveOfflineStudyPrefsState(mergedPrefs, {
            syncPending: false,
            updatedAt: parseTimestampMs(remoteState.updated_at, Date.now()),
            lastSyncedAt: new Date().toISOString(),
            lastSyncError: ''
        });

        const currentPayload = buildStudyPrefsPayload();
        applySavedStudyState(Object.assign({}, currentPayload, mergedPrefs));
        return true;
    }

    function flushOfflineStudyPrefsSync(force) {
        if (!isOfflineRuntime()) {
            return Promise.resolve({ skipped: true });
        }
        const snapshot = getOfflineStudyPrefsStoreSnapshot();
        if (snapshot === undefined) {
            return Promise.resolve({ deferred: true, local_storage_failed: true });
        }
        if (!snapshot) {
            return Promise.resolve({ skipped: true });
        }
        if (!force && !parseBool(snapshot.sync_pending, false)) {
            return Promise.resolve({ skipped: true });
        }
        if (savePrefsInFlightRequest) {
            savePrefsQueued = true;
            return Promise.resolve({ in_flight: true });
        }

        const ajaxContext = getStudyPrefsAjaxContext();
        if (!ajaxContext) {
            return Promise.resolve({ deferred: true });
        }

        const payload = buildStudyPrefsPayload();
        savePrefsQueued = false;
        const requestToken = ++savePrefsRequestToken;
        savePrefsLatestToken = requestToken;

        savePrefsInFlightRequest = postStudyPrefs(ajaxContext, payload).done(function (res) {
            if (savePrefsQueued || requestToken !== savePrefsLatestToken) {
                return;
            }
            if (res && res.success && res.data && res.data.state) {
                applySavedStudyState(res.data.state);
                markOfflineStudyPrefsSynced(res.data.state);
            } else {
                markOfflineStudyPrefsSynced(payload);
            }
        }).fail(function (err) {
            console.warn('LL Tools: failed to sync offline study prefs', err);
            markOfflineStudyPrefsSyncFailed();
        }).always(function () {
            savePrefsInFlightRequest = null;
            if (savePrefsQueued) {
                queueStudyPrefsSave();
            }
        });

        return Promise.resolve(savePrefsInFlightRequest).then(function () {
            return { synced: true };
        }, function () {
            return { failed: true };
        });
    }

    function queueStudyPrefsSave(options) {
        if (isOfflineRuntime()) {
            const payload = buildStudyPrefsPayload();
            const saved = saveOfflineStudyPrefsState(payload, {
                syncPending: true,
                updatedAt: Date.now(),
                lastSyncError: '',
                localEdit: true,
                starChange: options && options.starChange,
                speedEdited: offlineSpeedEdited
            });
            offlineSpeedEdited = false;
            if (!saved) {
                if (savePrefsInFlightRequest) savePrefsQueued = true;
                return;
            }
            if (!getStudyPrefsAjaxContext()) {
                return;
            }
        } else if (!getStudyPrefsAjaxContext()) {
            return;
        }

        savePrefsQueued = true;
        if (savePrefsInFlightRequest) {
            return;
        }

        savePrefsQueued = false;
        const requestToken = ++savePrefsRequestToken;
        savePrefsLatestToken = requestToken;
        const payload = buildStudyPrefsPayload();
        const ajaxContext = getStudyPrefsAjaxContext();
        if (!ajaxContext) {
            return;
        }

        if (!isOfflineRuntime()) delete payload.starred_word_ids;
        // Serialize successive changes to the other study preferences.
        savePrefsInFlightRequest = postStudyPrefs(ajaxContext, payload).done(function (res) {
            if (savePrefsQueued || requestToken !== savePrefsLatestToken) {
                return;
            }
            if (res && res.success && res.data && res.data.state) {
                applySavedStudyState(res.data.state);
                if (isOfflineRuntime()) {
                    markOfflineStudyPrefsSynced(res.data.state);
                }
            }
        }).fail(function (err) {
            console.warn('LL Tools: failed to save study prefs', err);
            if (isOfflineRuntime()) {
                markOfflineStudyPrefsSyncFailed();
            }
        }).always(function () {
            savePrefsInFlightRequest = null;
            if (savePrefsQueued) {
                queueStudyPrefsSave();
            }
        });
    }

    function persistStudyPrefsDebounced(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (savePrefsTimer) {
            clearTimeout(savePrefsTimer);
            savePrefsTimer = null;
        }
        if (opts.immediate) {
            queueStudyPrefsSave(opts);
            return;
        }
        savePrefsTimer = setTimeout(function () {
            savePrefsTimer = null;
            queueStudyPrefsSave();
        }, 250);
    }

    function applyStudyPrefsFromUI(updates) {
        const nextUpdates = (updates && typeof updates === 'object') ? Object.assign({}, updates) : {};
        const requestedStarMode = Object.prototype.hasOwnProperty.call(nextUpdates, 'starMode')
            ? normalizeStarMode(nextUpdates.starMode)
            : '';
        if (requestedStarMode) {
            delete nextUpdates.starMode;
        }
        const prefs = updateStudyPrefs(nextUpdates);
        if (requestedStarMode) {
            setStarModeOverride(requestedStarMode);
        }
        syncSettingsPanelSelections();
        if (requestedStarMode) {
            maybeFallbackStarModeForSingleCategoryQuiz();
        }
        setSettingsOpen($('#ll-tools-settings-panel').attr('aria-hidden') === 'false');
        if (Object.prototype.hasOwnProperty.call(nextUpdates, 'fastTransitions')) {
            offlineSpeedEdited = isOfflineRuntime();
            persistStudyPrefsDebounced();
        }
        return prefs;
    }

    function refreshSettingsPanel() {
        bindSettingsPanel();
        syncSettingsPanelSelections();
    }

    function bindSettingsPanel() {
        const { $wrap, $panel, $button } = getSettingsElements();
        if (!$wrap.length || !$button.length || !$panel.length) return;

        if (!canUseStudyPrefsRuntime()) {
            $button.hide();
            $panel.hide();
            $(document).off('.llSettings');
            settingsHandlersBound = false;
            return;
        }

        $wrap.addClass('ll-has-settings');
        $button.show();
        $panel.show().attr('aria-hidden', 'true');
        syncSettingsPanelSelections();

        if (settingsHandlersBound) return;
        settingsHandlersBound = true;

        $button.off('.llSettings').on('click.llSettings', function (e) {
            e.preventDefault();
            const open = $panel.attr('aria-hidden') === 'false';
            setSettingsOpen(!open);
        });

        $panel.off('.llSettings')
            .on('click.llSettings', '[data-star-mode]', function (e) {
                e.preventDefault();
                if ($(this).is(':disabled') || $(this).attr('aria-disabled') === 'true') return;
                const mode = String($(this).data('star-mode') || '');
                if (!mode) return;
                applyStudyPrefsFromUI({ starMode: mode });
            })
            .on('click.llSettings', '[data-speed]', function (e) {
                e.preventDefault();
                const speed = String($(this).data('speed') || '');
                applyStudyPrefsFromUI({ fastTransitions: speed === 'fast' });
            });

        $(document).off('.llSettings').on('pointerdown.llSettings', function (e) {
            if ($panel.attr('aria-hidden') === 'true') return;
            if ($(e.target).closest('#ll-tools-settings-control').length) return;
            setSettingsOpen(false);
        }).on('keydown.llSettings', function (e) {
            if (e.key === 'Escape') {
                setSettingsOpen(false);
            }
        });
    }

    function switchMode(newMode, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const preserveGenderPlan = !!opts.preserveGenderPlan;
        // Validate against the same lesson restoreCategorySelection will restart.
        const categories = State.initialCategoryNames?.length ? State.initialCategoryNames : State.categoryNames;
        newMode = resolveAllowedMode(newMode, categories, preserveGenderPlan);
        if (!newMode) return;
        if (!State.canSwitchMode()) {
            console.warn('Cannot switch mode in state:', State.getState());
            return;
        }

        // Mode changes happen from user interaction; use that gesture window to
        // unlock the analyser AudioContext for listen-mode visualizer updates.
        if (newMode === 'listening') warmupVisualizerContext();

        if (!preserveGenderPlan) {
            const flashData = root.llToolsFlashcardsData || {};
            try { delete flashData.boundedSessionContinuation; } catch (_) { /* no-op */ }
            try { delete flashData.bounded_session_continuation; } catch (_) { /* no-op */ }
            try { delete flashData.genderSessionPlan; } catch (_) { /* no-op */ }
            try { delete flashData.genderSessionPlanArmed; } catch (_) { /* no-op */ }
            try { delete flashData.gender_session_plan_armed; } catch (_) { /* no-op */ }
            root.llToolsFlashcardsData = flashData;
            try {
                $(document).trigger('lltools:flashcard-mode-switching', [{ mode: newMode }]);
            } catch (_) { /* no-op */ }
            const gender = root.LLFlashcards && root.LLFlashcards.Modes
                ? root.LLFlashcards.Modes.Gender
                : null;
            if (gender && typeof gender.clearBoundedSessionState === 'function') {
                try { gender.clearBoundedSessionState(); } catch (_) { /* no-op */ }
            }
        }
        if (isSelfCheckMode(newMode)) {
            if (triggerSelfCheckFlowFromFlashcard()) {
                return;
            }
            newMode = 'self-check';
        }
        setQuizModePresentation(newMode);
        try {
            const tracker = getProgressTracker();
            if (tracker && typeof tracker.flush === 'function') {
                tracker.flush();
            }
        } catch (_) { /* no-op */ }

        try {
            if (root.FlashcardAudio && typeof root.FlashcardAudio.suspendPlayback === 'function') {
                root.FlashcardAudio.suspendPlayback();
            }
        } catch (_) { /* no-op */ }


        // Hide any listening-mode specific UI when switching away
        try {
            $('#ll-tools-listening-controls').remove();
            $('#ll-tools-listening-visualizer').remove();
        } catch (_) { /* no-op */ }
        clearPrompt();

        State.transitionTo(STATES.SWITCHING_MODE, 'User requested mode switch');

        // Stop anything in-flight right now.
        cancelListeningCategoryPrefetch();
        State.abortAllOperations = true;
        State.clearActiveTimeouts();
        newSession();
        const switchSession = __LLSession;
        $('#ll-tools-learning-progress').hide().empty();

        root.FlashcardAudio.startNewSession().then(function () {
            if (switchSession !== __LLSession) return;
            const targetMode = newMode || (State.isLearningMode ? 'practice' : 'learning');

            // Full reset for a clean session
            practiceProgressMinDisplayRatio = 0;
            State.reset();
            // Reset clears widgetActive, but mode switches keep the popup session alive.
            State.widgetActive = true;

            // IMPORTANT: allow operations again before we start the next round
            State.abortAllOperations = false;

            State.isSelfCheckMode = (targetMode === 'self-check');
            State.isLearningMode = (targetMode === 'learning');
            State.isListeningMode = (targetMode === 'listening');
            State.isGenderMode = (targetMode === 'gender');
            // Self-check should always review all words once, independent of star prefs.
            setStarModeOverride(targetMode === 'self-check' ? 'normal' : getSessionStarModeOverride());
            restoreCategorySelection();
            if (root.FlashcardLoader && root.FlashcardLoader.beginQuizAttempt) {
                root.FlashcardLoader.beginQuizAttempt(targetMode);
            }
            updateProgressTrackerContext(targetMode);

            const activeModule = getActiveModeModule();
            if (activeModule && typeof activeModule.initialize === 'function') {
                try { activeModule.initialize(); } catch (err) { console.error('Mode initialization failed:', err); }
            }

            if (root.LLFlashcards?.Results?.hideResults) {
                root.LLFlashcards.Results.hideResults();
            }

            $('#ll-tools-flashcard').empty();
            Dom.restoreHeaderUI();
            refreshSettingsPanel();

            // Kick off fresh load
            State.transitionTo(STATES.LOADING, 'Mode switch complete, reloading');
            startQuizRound();

        }).catch(function (err) {
            if (switchSession !== __LLSession) return;
            console.error('Error during mode switch:', err);
            State.forceTransitionTo(STATES.IDLE, 'Mode switch error');
        });
    }

    function onGenderAnswer(targetWord, $selectedCard, selectionMeta) {
        if (!State.canProcessAnswer()) {
            console.warn('Cannot process gender answer in state:', State.getState());
            return;
        }
        if (State.userClickedCorrectAnswer) return;
        ensureQuizResultsShape();

        const modeModule = getActiveModeModule();
        if (!State.isGenderMode || !modeModule || typeof modeModule.handleAnswer !== 'function') {
            const isCorrectFallback = !!(selectionMeta && selectionMeta.isCorrect);
            if (isCorrectFallback) {
                onCorrectAnswer(targetWord, $selectedCard);
            } else {
                onWrongAnswer(targetWord, selectionMeta && selectionMeta.optionIndex, $selectedCard);
            }
            return;
        }

        State.transitionTo(STATES.PROCESSING_ANSWER, 'Gender answer');
        State.userClickedCorrectAnswer = true;

        const answerSession = __LLSession;
        const isCurrentAnswer = () => answerSession === __LLSession && State.is(STATES.PROCESSING_ANSWER);
        const fallbackCategoryName = State.currentCategoryName;
        const selection = (selectionMeta && typeof selectionMeta === 'object') ? selectionMeta : {};

        Promise.resolve(modeModule.handleAnswer({
            targetWord: targetWord,
            $card: $selectedCard,
            isCorrect: !!selection.isCorrect,
            isDontKnow: !!selection.isDontKnow,
            selectedValue: selection.selectedValue || '',
            selectedLabel: selection.selectedLabel || '',
            optionIndex: selection.optionIndex
        })).then(async function (outcome) {
            if (!isCurrentAnswer()) return;
            if (!outcome || outcome.ignored) {
                State.userClickedCorrectAnswer = false;
                State.transitionTo(STATES.SHOWING_QUESTION, 'Gender answer ignored');
                return;
            }

            const isCorrect = !!outcome.isCorrect;
            const hadWrongThisTurn = (typeof outcome.hadWrongThisTurn === 'boolean')
                ? outcome.hadWrongThisTurn
                : !isCorrect;

            trackWordOutcomeForProgress(
                targetWord,
                isCorrect,
                hadWrongThisTurn,
                fallbackCategoryName,
                (outcome.progressPayload && typeof outcome.progressPayload === 'object') ? outcome.progressPayload : {}
            );

            recordWordResult(targetWord.id, hadWrongThisTurn);
            State.isFirstRound = false;
            State.hadWrongAnswerThisTurn = false;
            await outcome.feedbackFinished;
            if (!isCurrentAnswer()) return;
            State.userClickedCorrectAnswer = false;

            if (outcome.completed) {
                if (
                    typeof modeModule.shouldAutoContinue === 'function'
                    && modeModule.shouldAutoContinue()
                    && tryContinueLogicalSession()
                ) {
                    return;
                }
                State.transitionTo(STATES.SHOWING_RESULTS, 'Gender session complete');
                Results.showResults();
                return;
            }

            State.transitionTo(STATES.QUIZ_READY, 'Gender next question');
            startQuizRound();
        }).catch(function (err) {
            if (!isCurrentAnswer()) return;
            console.error('Gender answer handling failed:', err);
            State.userClickedCorrectAnswer = false;
            State.forceTransitionTo(STATES.QUIZ_READY, 'Gender answer error recovery');
            startQuizRound();
        });
    }

    function onCorrectAnswer(targetWord, $correctCard) {
        if (!State.canProcessAnswer()) {
            console.warn('Cannot process answer in state:', State.getState());
            return;
        }
        if (State.userClickedCorrectAnswer) return;

        State.transitionTo(STATES.PROCESSING_ANSWER, 'Correct answer');
        $correctCard.addClass('correct-answer');

        const rect = $correctCard[0].getBoundingClientRect();
        Effects.startConfetti({
            particleCount: 20,
            angle: 90,
            spread: 60,
            origin: {
                x: (rect.left + rect.width / 2) / window.innerWidth,
                y: (rect.top + rect.height / 2) / window.innerHeight
            },
            duration: 50
        });

        State.userClickedCorrectAnswer = true;
        const isPracticeMode = !State.isLearningMode && !State.isListeningMode;
        const useFastTransitions = prefersFastTransitions() && (isPracticeMode || State.isLearningMode);
        const recordResultForWord = function () {
            recordWordResult(targetWord.id, State.hadWrongAnswerThisTurn);
            updatePracticeModeProgress();
        };

        if (!State.hadWrongAnswerThisTurn) {
            trackWordExposureForProgress(targetWord, State.currentCategoryName);
        }
        trackWordOutcomeForProgress(targetWord, true, State.hadWrongAnswerThisTurn, State.currentCategoryName);

        callModeHook('onCorrectAnswer', {
            targetWord,
            $correctCard,
            hadWrongThisTurn: State.hadWrongAnswerThisTurn
        });

        const goToNextRound = function () {
            State.isFirstRound = false;
            State.userClickedCorrectAnswer = false;
            State.transitionTo(STATES.QUIZ_READY, 'Ready for next question');
            startQuizRound();
        };

        const fadeOtherCards = function () {
            $('.flashcard-container').not($correctCard).addClass('fade-out');
        };

        if (useFastTransitions) {
            recordResultForWord();
            const feedbackSession = __LLSession;
            let feedbackPlayback;
            try {
                if (root.FlashcardAudio) {
                    if (typeof root.FlashcardAudio.fadeOutAllAudio === 'function') {
                        root.FlashcardAudio.fadeOutAllAudio(180);
                    } else if (typeof root.FlashcardAudio.pauseAllAudio === 'function') {
                        root.FlashcardAudio.pauseAllAudio();
                    }
                    if (typeof root.FlashcardAudio.playFeedback === 'function') {
                        feedbackPlayback = root.FlashcardAudio.playFeedback(true, null, null);
                    }
                }
            } catch (_) { /* no-op */ }

            fadeOtherCards();
            const finishFastAnswer = function () {
                if (feedbackSession !== __LLSession || !State.is(STATES.PROCESSING_ANSWER)) return;
                // Mobile buffering can outlast the whole fast transition. Start
                // its timers after playback starts (or the bounded audio fallback).
                if (root.FlashcardAudio && typeof root.FlashcardAudio.fadeOutFeedbackAudio === 'function') {
                    setGuardedTimeout(function () {
                        root.FlashcardAudio.fadeOutFeedbackAudio(140, 'correct');
                    }, 210);
                }
                setGuardedTimeout(function () {
                    $correctCard.addClass('fade-out');
                }, 120);
                setGuardedTimeout(goToNextRound, 360);
            };
            Promise.resolve(feedbackPlayback).then(finishFastAnswer, finishFastAnswer);
            return;
        }

        const advanceOnce = (function () {
            let done = false;
            return function () {
                if (done) return;
                done = true;
                recordResultForWord();
                fadeOtherCards();
                setGuardedTimeout(goToNextRound, 600);
            };
        })();

        const audioApi = root.FlashcardAudio;
        if (audioApi && typeof audioApi.playFeedback === 'function') {
            try {
                const feedbackSession = __LLSession;
                const feedbackPlayback = audioApi.playFeedback(true, null, advanceOnce);
                Promise.resolve(feedbackPlayback).then(function () {
                    if (feedbackSession === __LLSession && State.is(STATES.PROCESSING_ANSWER)) {
                        setGuardedTimeout(advanceOnce, 1000);
                    }
                }, function () {
                    if (feedbackSession === __LLSession && State.is(STATES.PROCESSING_ANSWER)) advanceOnce();
                });
                return;
            } catch (_) {
                // continue to fallback below
            }
        }
        advanceOnce();
    }

    function onWrongAnswer(targetWord, index, $wrong) {
        if (!State.canProcessAnswer()) {
            console.warn('Cannot process answer in state:', State.getState());
            return;
        }
        if (State.userClickedCorrectAnswer) return;
        ensureQuizResultsShape();

        callModeHook('onWrongAnswer', {
            targetWord,
            index,
            $wrong
        });

        const hadWrongAlready = !!State.hadWrongAnswerThisTurn;
        State.hadWrongAnswerThisTurn = true;
        root.FlashcardAudio.playFeedback(false, targetWord.audio, null);
        const isAudioLineLayout = promptTypeHasImage(State.currentPromptType) &&
            (State.currentOptionType === 'audio' || State.currentOptionType === 'text_audio');
        const removeWrongCard = function () {
            let removed = false;
            const finalizeRemove = function () {
                if (removed) return;
                removed = true;
                $wrong.remove();
            };
            $wrong.addClass('fade-out').one('transitionend webkitTransitionEnd oTransitionEnd', finalizeRemove);
            setGuardedTimeout(finalizeRemove, 360);
        };

        if (isAudioLineLayout) {
            $wrong.addClass('ll-option-disabled').attr('aria-disabled', 'true').off('.llCardSelect');
        } else {
            removeWrongCard();
        }

        const wrongId = parseInt(targetWord.id, 10) || targetWord.id;
        if (!State.quizResults.incorrect.includes(wrongId)) State.quizResults.incorrect.push(wrongId);
        State.wrongIndexes.push(index);
        if (!hadWrongAlready) {
            trackWordExposureForProgress(targetWord, State.currentCategoryName);
        }
        trackWordOutcomeForProgress(targetWord, false, false, State.currentCategoryName);
        if (!State.isLearningMode && !State.isListeningMode && !State.isGenderMode && !State.isSelfCheckMode) {
            markPracticeProgressNeedsCleanReplay(targetWord.id);
            updatePracticeModeProgress();
        }

        if (!isAudioLineLayout && State.wrongIndexes.length === 2) {
            $('.flashcard-container').not(function () {
                const id = String($(this).data('wordId') || $(this).attr('data-word-id') || '');
                return id === String(targetWord.id);
            }).remove();
        }
    }

    function startQuizRound(number_of_options) {
        if (isInteractiveQuizRoundState()) {
            console.warn('Ignoring quiz round start while a question is active:', State.getState());
            return;
        }

        State.modeSessionCompleteTracked = false;
        if (State.isFirstRound) {
            if (!State.is(STATES.LOADING)) {
                const transitioned = State.transitionTo(STATES.LOADING, 'First round initialization');
                if (!transitioned) {
                    State.forceTransitionTo(STATES.LOADING, 'Forced first round initialization');
                }
            }

            const activeSessionWordIds = getSessionWordIdsFromData(root.llToolsFlashcardsData || {});
            const isSessionFilteredPracticeBootstrap = activeSessionWordIds.length > 0 &&
                !State.isLearningMode &&
                !State.isListeningMode &&
                !State.isGenderMode &&
                !State.isSelfCheckMode;
            const streamingLevel = State.isListeningMode && root.llToolsFlashcardsData?.lastLaunchPlan?.details?.curriculum_listening_stream;
            const initialCategoryLimit = streamingLevel ? 1 : (isSessionFilteredPracticeBootstrap ? 5 : 3);

            let initialCategories = State.categoryNames.slice(0, initialCategoryLimit).filter(Boolean);
            if (!initialCategories.length) {
                const flashData = root.llToolsFlashcardsData || {};
                const fallbackFromData = Array.isArray(flashData.categories)
                    ? flashData.categories.map(function (cat) {
                        if (typeof cat === 'string') {
                            return String(cat || '').trim();
                        }
                        if (cat && typeof cat === 'object') {
                            return String(cat.name || '').trim();
                        }
                        return '';
                    }).filter(Boolean)
                    : [];
                const fallbackCategories = fallbackFromData.slice(0, initialCategoryLimit);
                if (fallbackCategories.length) {
                    State.categoryNames = fallbackCategories.slice();
                    State.initialCategoryNames = fallbackCategories.slice();
                    root.categoryNames = State.categoryNames;
                    State.firstCategoryName = fallbackCategories[0] || '';
                    initialCategories = fallbackCategories.slice();
                    console.warn('Flashcards: Recovered missing categories from launch data.', fallbackCategories);
                }
            }
            if (!initialCategories.length) {
                console.error('Flashcards: No categories available to start quiz round');
                showLoadingError();
                return;
            }

            const bootstrapFirstRound = function () {
                if (!canStartDeferredQuizRound()) {
                    return;
                }
                // Ensure "starred only" can't accidentally produce a no-words error for single-category popups.
                maybeFallbackStarModeForSingleCategoryQuiz();

                root.FlashcardOptions.initializeOptionsCount(number_of_options);

                callModeHook('onFirstRoundStart', {
                    numberOfOptions: number_of_options
                });

                refreshSettingsPanel();
                if (!State.is(STATES.QUIZ_READY)) {
                    const ready = State.transitionTo(STATES.QUIZ_READY, 'Resources loaded');
                    if (!ready) {
                        if (!canStartDeferredQuizRound()) {
                            return;
                        }
                        State.forceTransitionTo(STATES.QUIZ_READY, 'Forced ready state after load');
                    }
                }
                if (!State.canStartQuizRound()) {
                    return;
                }
                runQuizRound();
            };
            const categoryLoadOptions = State.isListeningMode
                ? { earlyCallback: true, skipCategoryPreload: true }
                : { earlyCallback: true };

            const shouldLoadAllCategoriesBeforeBootstrap = State.isGenderMode || (
                State.isLearningMode &&
                activeSessionWordIds.length > 0 &&
                Array.isArray(State.categoryNames) &&
                State.categoryNames.filter(Boolean).length > 1
            );

            if (shouldLoadAllCategoriesBeforeBootstrap) {
                // Gender mode and session-filtered learning mode need every selected category loaded
                // before first round, otherwise learning can start on a partial subset (e.g. 5 then 2).
                const allCategories = Array.from(new Set(State.categoryNames.slice().filter(Boolean)));
                if (!allCategories.length) {
                    bootstrapFirstRound();
                    return;
                }
                let pending = allCategories.length;
                let bootstrapped = false;
                const bootstrapOnce = function () {
                    if (bootstrapped) return;
                    bootstrapped = true;
                    bootstrapFirstRound();
                };
                const fallbackTimer = setGuardedTimeout(bootstrapOnce, 7000);
                const onCategoryReady = function () {
                    pending -= 1;
                    if (pending <= 0) {
                        clearTimeout(fallbackTimer);
                        bootstrapOnce();
                    }
                };
                allCategories.forEach(function (categoryName) {
                    root.FlashcardLoader.loadResourcesForCategory(categoryName, onCategoryReady, categoryLoadOptions);
                });
                return;
            }

            if (State.isListeningMode && root.FlashcardLoader.hasPartialListeningPage?.(initialCategories[0])) {
                bootstrapFirstRound();
            } else {
                root.FlashcardLoader.loadResourcesForCategory(initialCategories[0], bootstrapFirstRound, categoryLoadOptions);
            }

            for (let i = 1; i < initialCategories.length; i++) {
                root.FlashcardLoader.loadResourcesForCategory(
                    initialCategories[i],
                    null,
                    State.isListeningMode ? { skipCategoryPreload: true } : undefined
                );
            }
        } else {
            if (!State.is(STATES.QUIZ_READY)) {
                const ready = State.transitionTo(STATES.QUIZ_READY, 'Continuing quiz round');
                if (!ready) {
                    if (!canStartDeferredQuizRound()) {
                        return;
                    }
                    State.forceTransitionTo(STATES.QUIZ_READY, 'Forced continuation state');
                }
            }
            runQuizRound();
        }
    }

    function normalizeRoundWordId(value) {
        const parsed = parseInt(value, 10);
        if (Number.isFinite(parsed) && parsed > 0) return parsed;
        if (value === null || typeof value === 'undefined' || value === '') return null;
        return value;
    }

    function waitForImageElementReady(imageElement, timeoutMs) {
        return new Promise(function (resolve) {
            if (!imageElement) {
                resolve(false);
                return;
            }
            if (imageElement.complete) {
                resolve(imageElement.naturalWidth > 0);
                return;
            }
            let settled = false;
            let timeoutId = null;
            const done = function (ready) {
                if (settled) return;
                settled = true;
                if (timeoutId) {
                    clearTimeout(timeoutId);
                    timeoutId = null;
                }
                try { imageElement.removeEventListener('load', onLoad); } catch (_) { /* no-op */ }
                try { imageElement.removeEventListener('error', onError); } catch (_) { /* no-op */ }
                resolve(!!ready);
            };
            const onLoad = function () { done(true); };
            const onError = function () { done(false); };
            try { imageElement.addEventListener('load', onLoad, { once: true }); } catch (_) { }
            try { imageElement.addEventListener('error', onError, { once: true }); } catch (_) { }
            timeoutId = setTimeout(function () {
                done(!!(imageElement.complete && imageElement.naturalWidth > 0));
            }, Math.max(500, timeoutMs));
        });
    }

    function getRenderedQuizImages() {
        const doc = root.document;
        if (!doc || !doc.querySelectorAll) return [];
        return Array.from(doc.querySelectorAll('#ll-tools-flashcard img, #ll-tools-prompt img'));
    }

    function isImageElementReady(imageElement) {
        return !!(imageElement && imageElement.complete && imageElement.naturalWidth > 0);
    }

    function getRenderedImageWordId(imageElement) {
        if (!imageElement || typeof imageElement.closest !== 'function') {
            return '';
        }
        const card = imageElement.closest('.flashcard-container');
        if (!card || typeof card.getAttribute !== 'function') {
            return '';
        }
        return String(card.getAttribute('data-word-id') || '').trim();
    }

    function getRenderedImageDetails(imageElement) {
        if (!imageElement) {
            return {
                url: '',
                wordId: '',
                context: 'unknown',
                ready: false
            };
        }
        const url = String(
            imageElement.currentSrc ||
            imageElement.src ||
            (imageElement.getAttribute ? imageElement.getAttribute('src') : '') ||
            ''
        ).trim();
        return {
            url: url,
            wordId: getRenderedImageWordId(imageElement),
            context: (imageElement.closest && imageElement.closest('#ll-tools-prompt')) ? 'prompt' : 'option',
            ready: isImageElementReady(imageElement)
        };
    }

    function getUnreadyRenderedImageDetails() {
        return getRenderedQuizImages()
            .filter(function (imageElement) {
                return !isImageElementReady(imageElement);
            })
            .map(getRenderedImageDetails);
    }

    function recoverRoundFromUnreadyDistractorImages(targetWord) {
        const failedImages = getRenderedQuizImages().filter(function (imageElement) {
            return !isImageElementReady(imageElement);
        });
        const failedDetails = failedImages.map(getRenderedImageDetails);
        const targetWordId = normalizeRoundWordId(targetWord && targetWord.id);
        const targetKey = targetWordId === null ? '' : String(targetWordId);
        const failedCards = [];
        const failedWordIds = [];
        // Only replace images with a completed failure. An unfinished download
        // keeps its option and uses the same-round Retry UI after the deadline.
        let distractorOnly = failedImages.length > 0 && !!targetKey
            && failedImages.every(function (imageElement) { return imageElement.complete; });

        failedImages.forEach(function (imageElement, index) {
            const detail = failedDetails[index] || {};
            const failedWordId = normalizeRoundWordId(detail.wordId);
            const failedKey = failedWordId === null ? '' : String(failedWordId);
            const card = imageElement && typeof imageElement.closest === 'function'
                ? imageElement.closest('.flashcard-container')
                : null;

            if (detail.context !== 'option' || !failedKey || failedKey === targetKey || !card) {
                distractorOnly = false;
                return;
            }
            if (failedCards.indexOf(card) === -1) {
                failedCards.push(card);
            }
            if (failedWordIds.indexOf(failedKey) === -1) {
                failedWordIds.push(failedKey);
            }
        });

        if (!distractorOnly || !failedCards.length) {
            return {
                distractorOnly: false,
                recovered: false,
                remainingCount: 0,
                failedWordIds: failedWordIds,
                failedImages: failedDetails
            };
        }

        const doc = root.document;
        const renderedCards = doc && doc.querySelectorAll
            ? Array.from(doc.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
            : [];
        const remainingCards = renderedCards.filter(function (card) {
            return failedCards.indexOf(card) === -1;
        });
        const remainingWordKeys = remainingCards.map(function (card) {
            if (!card || typeof card.getAttribute !== 'function') return '';
            const cardWordId = normalizeRoundWordId(card.getAttribute('data-word-id'));
            return cardWordId === null ? '' : String(cardWordId);
        });
        const distinctRemainingWordKeys = remainingWordKeys.filter(function (wordKey, index, values) {
            return !!wordKey && values.indexOf(wordKey) === index;
        });
        const targetCardPresent = remainingCards.some(function (card) {
            if (!card || typeof card.getAttribute !== 'function') return false;
            const cardWordId = normalizeRoundWordId(card.getAttribute('data-word-id'));
            return cardWordId !== null && String(cardWordId) === targetKey;
        });
        const remainingCardsReady = remainingCards.every(function (card) {
            if (!card || typeof card.querySelectorAll !== 'function') return false;
            const cardImages = Array.from(card.querySelectorAll('img'));
            return cardImages.length > 0 && cardImages.every(isImageElementReady);
        });
        const remainingImagesReady = getRenderedQuizImages().every(function (imageElement) {
            return failedCards.some(function (card) {
                return card && typeof card.contains === 'function' && card.contains(imageElement);
            }) || isImageElementReady(imageElement);
        });
        const recovered = targetCardPresent &&
            remainingWordKeys.every(Boolean) &&
            distinctRemainingWordKeys.length >= 2 &&
            remainingCardsReady &&
            remainingImagesReady;

        if (recovered) {
            failedCards.forEach(function (card) {
                try { card.remove(); } catch (_) {
                    try {
                        if (card.parentNode) card.parentNode.removeChild(card);
                    } catch (__) { /* no-op */ }
                }
            });
            try {
                if (Cards && typeof Cards.fitImageAnswerOptionCardsForViewport === 'function') {
                    Cards.fitImageAnswerOptionCardsForViewport();
                }
            } catch (_) { /* no-op */ }
        }

        return {
            distractorOnly: true,
            recovered: recovered,
            remainingCount: distinctRemainingWordKeys.length,
            targetCardPresent: targetCardPresent,
            remainingCardsReady: remainingCardsReady,
            remainingImagesReady: remainingImagesReady,
            failedWordIds: failedWordIds,
            failedImages: failedDetails
        };
    }

    function resetRenderedImageSource(imageElement, url) {
        if (!imageElement || !url) {
            return;
        }
        try {
            imageElement.removeAttribute('src');
        } catch (_) { /* no-op */ }
        try {
            imageElement.src = url;
        } catch (_) {
            try { imageElement.setAttribute('src', url); } catch (__) { /* no-op */ }
        }
    }

    function waitForRenderedImagesReady(timeoutMs) {
        const images = getRenderedQuizImages();
        if (!images.length) return Promise.resolve(true);
        const waits = images.map(function (img) {
            return waitForImageElementReady(img, timeoutMs);
        });
        return Promise.all(waits).then(function (results) {
            return results.every(Boolean);
        });
    }

    function retryRenderedImageElement(imageElement, timeoutMs) {
        if (isImageElementReady(imageElement)) {
            return Promise.resolve(true);
        }

        const detail = getRenderedImageDetails(imageElement);
        const url = detail.url;
        if (!url) {
            return Promise.resolve(false);
        }

        const loader = root.FlashcardLoader;
        if (!loader || typeof loader.loadImage !== 'function') {
            resetRenderedImageSource(imageElement, url);
            return waitForImageElementReady(imageElement, timeoutMs);
        }

        return Promise.resolve(
            loader.loadImage(url, {
                forceRetry: true,
                maxRetries: 2,
                timeoutMs: Math.max(1200, timeoutMs)
            })
        ).then(function (result) {
            if (!result || !result.ready) {
                return false;
            }
            if (isImageElementReady(imageElement)) {
                return true;
            }
            resetRenderedImageSource(imageElement, url);
            return waitForImageElementReady(imageElement, Math.max(700, Math.floor(timeoutMs / 2)));
        }).catch(function () {
            return false;
        });
    }

    function retryRenderedImagesForRound(timeoutMs) {
        const images = getRenderedQuizImages().filter(function (imageElement) {
            return !isImageElementReady(imageElement);
        });
        if (!images.length) {
            return Promise.resolve(true);
        }

        return Promise.all(images.map(function (imageElement) {
            return retryRenderedImageElement(imageElement, timeoutMs);
        })).then(function () {
            return waitForRenderedImagesReady(Math.max(700, Math.floor(timeoutMs / 2)));
        }).catch(function () {
            return false;
        });
    }

    function waitForTargetAudioReady(promptType, timeoutMs) {
        if (!promptTypeHasAudio(promptType)) return Promise.resolve(true);
        const audioApi = root.FlashcardAudio;
        if (!audioApi || typeof audioApi.getCurrentTargetAudio !== 'function') return Promise.resolve(false);
        const audio = audioApi.getCurrentTargetAudio();
        // A freshly mounted native element may still be selecting its source.
        // NETWORK_NO_SOURCE alone is transient until the next browser task.
        if (!audio || audio.error) return Promise.resolve(false);
        if (audioApi && typeof audioApi.waitForAudioPlayable === 'function') {
            return Promise.resolve(audioApi.waitForAudioPlayable(audio, {
                minReadyState: 3,
                timeoutMs: Math.max(1200, timeoutMs)
            })).then(function (ready) {
                return !!ready;
            }).catch(function () {
                return !!(audio.readyState >= 2 && !audio.error);
            });
        }
        if (audio.readyState >= 2 && !audio.error) return Promise.resolve(true);

        return new Promise(function (resolve) {
            let settled = false;
            let timerId = null;

            const finish = function (ready) {
                if (settled) return;
                settled = true;
                if (timerId) {
                    clearTimeout(timerId);
                    timerId = null;
                }
                try { audio.removeEventListener('canplaythrough', onReady); } catch (_) { /* no-op */ }
                try { audio.removeEventListener('canplay', onReady); } catch (_) { /* no-op */ }
                try { audio.removeEventListener('loadeddata', onReady); } catch (_) { /* no-op */ }
                try { audio.removeEventListener('error', onFail); } catch (_) { /* no-op */ }
                try { audio.removeEventListener('stalled', onFail); } catch (_) { /* no-op */ }
                try { audio.removeEventListener('abort', onFail); } catch (_) { /* no-op */ }
                resolve(!!ready);
            };

            const onReady = function () { finish(true); };
            const onFail = function () { finish(false); };

            try { audio.addEventListener('canplaythrough', onReady, { once: true }); } catch (_) { }
            try { audio.addEventListener('canplay', onReady, { once: true }); } catch (_) { }
            try { audio.addEventListener('loadeddata', onReady, { once: true }); } catch (_) { }
            try { audio.addEventListener('error', onFail, { once: true }); } catch (_) { }
            try { audio.addEventListener('stalled', onFail, { once: true }); } catch (_) { }
            try { audio.addEventListener('abort', onFail, { once: true }); } catch (_) { }

            timerId = setTimeout(function () {
                finish(!!(audio.readyState >= 2 && !audio.error));
            }, Math.max(700, timeoutMs));
        });
    }

    function waitForRoundMediaReadiness(promptType, options) {
        const opts = options || {};
        const imageTimeout = Math.max(900, parseInt(opts.imageTimeoutMs, 10) || 4500);
        const audioTimeout = Math.max(1200, parseInt(opts.audioTimeoutMs, 10) || 5500);
        return Promise.all([
            waitForRenderedImagesReady(imageTimeout),
            waitForTargetAudioReady(promptType, audioTimeout)
        ]).then(function (results) {
            return {
                imagesReady: !!results[0],
                targetAudioReady: !!results[1]
            };
        });
    }

    function getExplicitPromptCardAudioUrl(targetWord) {
        if (!targetWord || typeof targetWord !== 'object') {
            return '';
        }
        const isPromptCard = !!(Util && typeof Util.isPromptCard === 'function' && Util.isPromptCard(targetWord));
        if (!isPromptCard) {
            return '';
        }
        return String(targetWord.__runtimePromptAudio || targetWord.prompt_audio || '').trim();
    }

    function retryPromptAudioForRound(targetWord) {
        const explicitPromptAudioUrl = getExplicitPromptCardAudioUrl(targetWord);
        const promptAudioUrl = explicitPromptAudioUrl || ((Util && typeof Util.getPromptAudioUrl === 'function')
            ? Util.getPromptAudioUrl(targetWord)
            : String((targetWord && targetWord.audio) || '').trim());
        if (!targetWord || !promptAudioUrl || !root.FlashcardAudio || typeof root.FlashcardAudio.setTargetWordAudio !== 'function') {
            return Promise.resolve(false);
        }

        const mountedAudio = root.FlashcardAudio.getCurrentTargetAudio
            ? root.FlashcardAudio.getCurrentTargetAudio()
            : null;
        if (mountedAudio && !mountedAudio.error && mountedAudio.networkState !== 3 && mountedAudio.readyState >= 2) {
            return Promise.resolve(true);
        }

        const audioOptions = { autoplay: false, retryPrompt: true };
        if (explicitPromptAudioUrl) {
            audioOptions.audioUrl = explicitPromptAudioUrl;
        }
        // Retry the actual foreground element. A separate loader probe may use
        // metadata-only preloading on constrained connections and cannot prove
        // whether the element the round will play is ready.
        return Promise.resolve(root.FlashcardAudio.setTargetWordAudio(targetWord, audioOptions))
            .then(function () {
                try {
                    const targetAudioEl = root.FlashcardAudio.getCurrentTargetAudio
                        ? root.FlashcardAudio.getCurrentTargetAudio()
                        : null;
                    if (Dom.bindRepeatButtonAudio) Dom.bindRepeatButtonAudio(targetAudioEl);
                } catch (_) { /* no-op */ }
                return waitForTargetAudioReady('audio', 5200);
            })
            .catch(function () { return false; });
    }

    function escapeErrorText(raw) {
        return String(raw === null || raw === undefined ? '' : raw)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function runQuizRound() {
        if (!State.canStartQuizRound()) {
            console.warn('Cannot start quiz round in state:', State.getState());
            return;
        }
        const currentRoundGeneration = ++roundMediaGeneration;
        loadingRoundMedia = null;

        updateProgressTrackerContext();

        State.clearActiveTimeouts();
        clearPrompt({ preserveStarSlot: true });
        try { StarManager && StarManager.setLoadingState && StarManager.setLoadingState(true); } catch (_) { /* no-op */ }
        const $flashcardContainer = $('#ll-tools-flashcard');

        $flashcardContainer.show();
        $flashcardContainer.empty();
        Dom.restoreHeaderUI({
            preserveProgress: !State.isLearningMode && !State.isListeningMode && !State.isGenderMode && !State.isSelfCheckMode
        });

        root.FlashcardAudio.pauseAllAudio();
        Dom.showLoading();
        root.FlashcardAudio.setTargetAudioHasPlayed(false);
        State.hadWrongAnswerThisTurn = false;

        const modeModule = getActiveModeModule();

        if (modeModule && typeof modeModule.runRound === 'function') {
            applyRoundSoundRequirement(roundRequiresAudio());
            modeModule.runRound({
                setGuardedTimeout,
                startQuizRound,
                runQuizRound,
                showLoadingError,
                showCategoryRetry: retry => showCategoryRetryError(null, __LLSession, retry, true),
                tryRecoverSessionWordFilter,
                Dom,
                Cards,
                Results,
                FlashcardLoader: root.FlashcardLoader,
                FlashcardAudio: root.FlashcardAudio,
                tryContinueLogicalSession,
                flashcardContainer: $flashcardContainer
            });
            return;
        }

        let target = null;
        if (modeModule && typeof modeModule.selectTargetWord === 'function') {
            target = modeModule.selectTargetWord({
                hasLogicalSessionContinuation: !!getLogicalSessionContinuation()
            });
        } else {
            target = Selection.selectTargetWordAndCategory();
        }

        if (!target) {
            const handled = modeModule && typeof modeModule.handleNoTarget === 'function'
                ? Boolean(modeModule.handleNoTarget({
                    showLoadingError,
                    Results,
                    State,
                    runQuizRound,
                    startQuizRound,
                    updatePracticeModeProgress,
                    tryContinueLogicalSession,
                    FlashcardLoader: root.FlashcardLoader,
                    Dom,
                    setGuardedTimeout
                }))
                : false;

            if (handled) {
                return;
            }

            if (tryContinueLogicalSession()) {
                return;
            }

            if (State.isFirstRound) {
                let hasWords = false;
                for (let catName of State.categoryNames) {
                    if (State.wordsByCategory[catName] && State.wordsByCategory[catName].length > 0) {
                        hasWords = true;
                        break;
                    }
                }
                if (!hasWords) {
                    if (tryRecoverSessionWordFilter()) {
                        return;
                    }
                    if (tryRecoverFirstRoundLoad()) {
                        return;
                    }
                    showLoadingError();
                    return;
                }
            }
            updatePracticeModeProgress();
            applyRoundSoundRequirement(false);
            State.transitionTo(STATES.SHOWING_RESULTS, 'Quiz complete');
            Results.showResults();
            return;
        }

        const categoryTarget = Array.isArray(target) ? target[0] : target;
        const targetCategoryName = (Selection && typeof Selection.getTargetCategoryName === 'function')
            ? Selection.getTargetCategoryName(categoryTarget)
            : ((categoryTarget && categoryTarget.__categoryName) || State.currentCategoryName);
        const categoryNameForRound = targetCategoryName || State.currentCategoryName;
        const isPracticeRound = getCurrentModeKey() === 'practice';
        if (categoryNameForRound) {
            if (categoryNameForRound !== State.currentCategoryName) {
                State.currentCategoryName = categoryNameForRound;
                State.currentCategory = State.wordsByCategory[categoryNameForRound] || State.currentCategory;
            }
            try {
                // Let fillQuizOptions publish the heading with the mounted choices.
                // Learning introductions still show their category immediately.
                Dom.updateCategoryNameDisplay(categoryNameForRound, {
                    pendingQuestion: (isPracticeRound || State.isLearningMode) && !Array.isArray(target)
                });
            } catch (_) { /* no-op */ }
        }

        if (modeModule && typeof modeModule.handlePostSelection === 'function') {
            const handled = modeModule.handlePostSelection(target, {
                setGuardedTimeout,
                startQuizRound,
                runQuizRound,
                showLoadingError,
                Dom,
                Cards,
                FlashcardLoader: root.FlashcardLoader,
                FlashcardAudio: root.FlashcardAudio
            });
            if (handled) {
                return;
            }
        }
        updatePracticeModeProgress();
        updateProgressTrackerContext(getCurrentModeKey());

        const categoryConfig = (Selection && typeof Selection.getCategoryConfig === 'function')
            ? Selection.getCategoryConfig(categoryNameForRound)
            : {};
        const displayMode = categoryConfig.option_type ||
            (Selection && typeof Selection.getCategoryDisplayMode === 'function'
                ? Selection.getCategoryDisplayMode(categoryNameForRound)
                : Selection.getCurrentDisplayMode());
        const promptType = categoryConfig.prompt_type || 'audio';
        State.currentOptionType = displayMode;
        State.currentPromptType = promptType;
        applyRoundSoundRequirement(roundRequiresAudio({
            promptType: promptType,
            optionType: displayMode
        }));
        const roundSessionToken = __LLSession;
        const media = { interrupted: document.hidden || quizPageHidden, onReturn: null };
        loadingRoundMedia = media;
        let distractorRefillGeneration = 0;
        const isStaleRound = function () {
            return roundSessionToken !== __LLSession || !State.widgetActive
                || currentRoundGeneration !== roundMediaGeneration;
        };

        if (target && typeof target === 'object') {
            delete target.__runtimePromptAudio;
            delete target.__promptRecordingType;
            delete target.__practiceRecordingType;
            delete target.__practiceRecordingText;
        }

        if (modeModule && typeof modeModule.configureTargetAudio === 'function') {
            modeModule.configureTargetAudio(target);
        }

        root.FlashcardLoader.loadResourcesForWord(target, displayMode, categoryNameForRound, categoryConfig, {
            audioSource: 'prompt',
            // The mounted target element below is the authoritative prompt-audio
            // loader. Avoid blocking its creation on a redundant background probe,
            // while preserving this call's image preload.
            skipAudioPreload: true
        }).then(function (targetMediaStatus) {
            if (isStaleRound()) { return; }
            if (modeModule && typeof modeModule.beforeOptionsFill === 'function') {
                modeModule.beforeOptionsFill(target);
            }
            let markOptionsRendered = function () { };
            const optionsRenderedPromise = new Promise(function (resolve) {
                markOptionsRendered = resolve;
            });
            const optionMediaPromise = Promise.resolve().then(function () {
                const fillResult = Selection.fillQuizOptions(target);
                markOptionsRendered();
                return fillResult;
            }).catch(function (err) {
                markOptionsRendered();
                if (err && err.code === 'LL_MINIMUM_OPTIONS_VIOLATION') {
                    return {
                        ready: false,
                        failedWordIds: [],
                        errorCode: err.code,
                        errorMessage: err.message || '',
                        details: (err && err.details && typeof err.details === 'object') ? err.details : {}
                    };
                }
                console.error('Error while building quiz options:', err);
                return {
                    ready: false,
                    failedWordIds: [],
                    errorCode: 'LL_OPTIONS_BUILD_FAILED',
                    errorMessage: (err && err.message) ? String(err.message) : '',
                    details: (err && err.details && typeof err.details === 'object') ? err.details : {}
                };
            });
            try {
                StarManager.updateForWord(target, { variant: State.isListeningMode ? 'listening' : 'content' });
            } catch (_) { /* no-op */ }

            const promptLoadStartedAt = Date.now();
            if (promptTypeHasAudio(promptType)) {
                root.FlashcardAudio.setTargetAudioHasPlayed(false);
                const targetAudioOptions = { autoplay: false };
                const explicitPromptAudioUrl = getExplicitPromptCardAudioUrl(target);
                if (explicitPromptAudioUrl) {
                    targetAudioOptions.audioUrl = explicitPromptAudioUrl;
                }
                root.FlashcardAudio.setTargetWordAudio(target, targetAudioOptions);
                Dom.enableRepeatButton();
                try {
                    const targetAudioEl = root.FlashcardAudio.getCurrentTargetAudio
                        ? root.FlashcardAudio.getCurrentTargetAudio()
                        : null;
                    if (Dom.bindRepeatButtonAudio) Dom.bindRepeatButtonAudio(targetAudioEl);
                } catch (_) { /* no-op */ }
            } else {
                root.FlashcardAudio.setTargetAudioHasPlayed(true);
                Dom.disableRepeatButton();
                try { Dom.bindRepeatButtonAudio && Dom.bindRepeatButtonAudio(null); } catch (_) { /* no-op */ }
            }

            const needsPromptAudio = promptTypeHasAudio(promptType) && !!(
                Util && typeof Util.getPromptAudioUrl === 'function'
                    ? Util.getPromptAudioUrl(target)
                    : String((target && target.audio) || '').trim()
            );

            // A background timeout describes the suspended page, not the media a
            // learner can use now. Recheck the mounted round before any reveal,
            // distractor replacement or error. Only a new hide can arm it again.
            function recoverInterruptedMedia() {
                if (!media.interrupted) return false;
                if (document.hidden || quizPageHidden) {
                    media.onReturn = function () {
                        if (!isStaleRound()) recoverInterruptedMedia();
                    };
                } else {
                    media.interrupted = false;
                    retryMountedMedia(true);
                }
                return true;
            }

            async function recoverPendingPromptAudio(reason, details) {
                let ready = false;
                try {
                    const audio = root.FlashcardAudio.getCurrentTargetAudio?.();
                    // Give a slow transfer time to finish before replacing it. Mobile
                    // browsers can stay in NETWORK_LOADING indefinitely without an error.
                    if (audio && !audio.error && audio.networkState !== 3 && audio.readyState < 2) {
                        ready = await waitForTargetAudioReady('audio', 5200);
                    }
                    if (isStaleRound() || recoverInterruptedMedia()) return;
                    const failed = !!audio?.error;
                    if (!ready) ready = await retryPromptAudioForRound(target);
                    if (isStaleRound() || recoverInterruptedMedia()) return;
                    // Two native errors can arrive milliseconds apart during a connection
                    // change. Give the network time to recover once, without restarting
                    // a slow download or selecting another question.
                    if (!ready && failed && root.FlashcardAudio.getCurrentTargetAudio?.()?.error
                        && Date.now() - promptLoadStartedAt < 5000) {
                        setGuardedTimeout(function () {
                            if (isStaleRound() || loadingRoundMedia !== media || recoverInterruptedMedia()) return;
                            retryMountedMedia(false);
                        }, 1400);
                        return;
                    }
                } catch (error) {
                    console.warn('Unable to recover quiz prompt audio', error);
                }
                if (ready) finalizeQuestionDisplay();
                else showRoundMediaRetry(target, reason, details);
            }

            async function retryMountedMedia(afterInterruption) {
                try {
                    if (afterInterruption) {
                        // Keep an ongoing download for a full foreground readiness
                        // window. A stalled or failed request can then be remounted.
                        await waitForRoundMediaReadiness(promptType, { audioTimeoutMs: 5200, imageTimeoutMs: 1200 });
                        if (isStaleRound() || recoverInterruptedMedia()) return;
                    }
                    const ready = await Promise.all([
                        retryRenderedImagesForRound(6200),
                        needsPromptAudio ? retryPromptAudioForRound(target) : Promise.resolve(true)
                    ]);
                    if (isStaleRound()) return;
                    if (!ready.every(Boolean)) {
                        showRoundMediaRetry(target, afterInterruption ? 'foreground-media-retry' : 'explicit-media-retry');
                        return;
                    }
                    if (needsPromptAudio) Dom.enableRepeatButton();
                    finalizeQuestionDisplay();
                } catch (_) {
                    showRoundMediaRetry(target, 'same-round-media-retry-exception');
                }
            }

            const finalizeQuestionDisplay = function () {
                if (isStaleRound() || recoverInterruptedMedia()) return;
                loadingRoundMedia = null;
                const loadingHidden = Promise.resolve(Dom.hideLoading?.()).catch(function () {});
                State.transitionTo(STATES.SHOWING_QUESTION, 'Question displayed');
                const handledAfterRender = modeModule && typeof modeModule.afterQuestionShown === 'function'
                    ? !!modeModule.afterQuestionShown({
                        targetWord: target,
                        categoryName: categoryNameForRound,
                        promptType: promptType,
                        optionType: displayMode,
                        setGuardedTimeout: setGuardedTimeout,
                        startQuizRound: startQuizRound,
                        runQuizRound: runQuizRound
                    })
                    : false;
                if (!handledAfterRender) {
                    playPromptAfterReveal(promptType, isStaleRound, loadingHidden);
                    scheduleAutoplayAfterOptionsReady();
                }
            };

            const showRoundMediaRetry = function (word, reason, details) {
                if (isStaleRound() || isInteractiveQuizRoundState() || recoverInterruptedMedia()) return;
                console.warn('Quiz media unavailable; retaining the current round for Retry', {
                    wordId: word && word.id, reason: reason, details: details || {}
                });
                const messages = root.llToolsFlashcardsMessages || {};
                const progressWasVisible = $('#ll-tools-learning-progress').is(':visible');
                const audio = needsPromptAudio ? root.FlashcardAudio.getCurrentTargetAudio?.() : null;
                const images = getRenderedQuizImages();
                const audioUnavailable = needsPromptAudio && (!audio || audio.error || audio.readyState < 2)
                    && images.every(isImageElementReady);
                showLoadingError({
                    reason: 'round-media-retry',
                    preserveRoundMedia: true,
                    retryMessage: audioUnavailable ? messages.promptAudioError : ''
                });
                const $retry = prepareRestartButton(messages);
                const $retainedMedia = $(images).add(audio);
                loadingRoundMedia = media;

                function resumeRound() {
                    if (isStaleRound() || loadingRoundMedia !== media || !State.is(STATES.SHOWING_RESULTS)) return;
                    $retainedMedia.off('.llRoundMediaReady');
                    media.onReturn = null;
                    media.interrupted = false;
                    $retry.off('.llRoundMediaRetry').prop('disabled', true).hide();
                    $('#ll-tools-flashcard-quiz-popup, #quiz-results').removeClass('ll-tools-error-state');
                    $('#quiz-results').hide();
                    Dom.restoreHeaderUI({ preserveProgress: true });
                    $('#ll-tools-learning-progress').toggle(progressWasVisible);
                    if (!isPracticeRound) Dom.updateCategoryNameDisplay(categoryNameForRound);
                    $('#ll-tools-flashcard').show();
                    State.forceTransitionTo(STATES.QUIZ_READY, 'Resuming the same round media');
                    applyRoundSoundRequirement(roundRequiresAudio({ promptType: promptType, optionType: displayMode }));
                    Dom.showLoading();
                    retryMountedMedia(false);
                }

                function resumeWhenReady() {
                    if (isStaleRound() || loadingRoundMedia !== media) return;
                    // A late load can arrive with the dialog already open or the phone asleep.
                    // Check the actual elements together before making the held choices playable.
                    media.onReturn = resumeWhenReady;
                    if (document.hidden || quizPageHidden || !images.every(isImageElementReady)) return;
                    if (needsPromptAudio && !(audio && !audio.error && audio.readyState >= 2)) return;
                    resumeRound();
                }

                $retry.on('click.llRoundMediaRetry', function (event) {
                    event.preventDefault();
                    resumeRound();
                });
                if (reason !== 'same-round-media-retry-exception') {
                    $retainedMedia.on('load.llRoundMediaReady loadeddata.llRoundMediaReady canplay.llRoundMediaReady', resumeWhenReady);
                    resumeWhenReady();
                }
            };

            Promise.all([
                optionMediaPromise,
                optionsRenderedPromise.then(function () {
                    return waitForRoundMediaReadiness(promptType, {
                        audioTimeoutMs: 5600,
                        imageTimeoutMs: 4700
                    });
                })
            ]).then(function (roundStatuses) {
                if (isStaleRound()) { return; }
                const optionStatus = roundStatuses[0] || {};
                const renderedStatus = roundStatuses[1] || {};
                if (optionStatus && optionStatus.errorCode === 'LL_MINIMUM_OPTIONS_VIOLATION') {
                    console.error('Minimum options invariant violated for quiz round:', optionStatus.details || optionStatus);
                    showLoadingError({
                        reason: 'minimum-options',
                        errorMessage: optionStatus.errorMessage || '',
                        details: optionStatus.details || {}
                    });
                    return;
                }
                if (optionStatus && optionStatus.errorCode) {
                    console.error('Failed to build quiz options for round:', optionStatus);
                    showLoadingError({
                        reason: 'options-build',
                        errorMessage: optionStatus.errorMessage || '',
                        details: optionStatus.details || {}
                    });
                    return;
                }
                if (recoverInterruptedMedia()) return;
                const continueAfterImagesReady = function (latestRenderedStatus) {
                    const readyRenderedStatus = latestRenderedStatus || renderedStatus;
                    let mountedTargetAudioReady = false;
                    let mountedTargetAudioAvailable = false;
                    try {
                        const mountedTargetAudio = root.FlashcardAudio && typeof root.FlashcardAudio.getCurrentTargetAudio === 'function'
                            ? root.FlashcardAudio.getCurrentTargetAudio()
                            : null;
                        mountedTargetAudioAvailable = !!mountedTargetAudio;
                        mountedTargetAudioReady = !!(
                            mountedTargetAudio &&
                            mountedTargetAudio.readyState >= 2 &&
                            !mountedTargetAudio.error
                        );
                    } catch (_) { /* no-op */ }
                    const targetElementAudioReady = mountedTargetAudioAvailable
                        ? mountedTargetAudioReady
                        : !!readyRenderedStatus.targetAudioReady;
                    // The mounted target element is the audio the round will actually play.
                    // Treat its readiness as authoritative: the independent preload probe is
                    // only an optimization and can remain metadata-only on reduced-data
                    // connections even after the mounted element is playable.
                    const promptAudioReady = !needsPromptAudio || targetElementAudioReady;

                    if (needsPromptAudio && !promptAudioReady) {
                        recoverPendingPromptAudio('prompt-audio-not-ready', {
                            targetMediaStatus: targetMediaStatus,
                            optionStatus: optionStatus,
                            renderedStatus: readyRenderedStatus
                        });
                        return;
                    }

                    finalizeQuestionDisplay();
                };

                const continueAfterImageRetry = function (latestRenderedStatus) {
                    const retryStatus = latestRenderedStatus || renderedStatus;
                    waitForTargetAudioReady(promptType, 1200).then(function (audioReadyAfterImageRetry) {
                        if (isStaleRound()) { return; }
                        const refreshedStatus = Object.assign({}, retryStatus, {
                            targetAudioReady: !!audioReadyAfterImageRetry
                        });
                        continueAfterImagesReady(refreshedStatus);
                    }).catch(function () {
                        if (isStaleRound()) { return; }
                        continueAfterImagesReady(Object.assign({}, retryStatus, {
                            targetAudioReady: false
                        }));
                    });
                };

                const showDistractorMediaRetry = function (recovery, errorMessage, errorDetails) {
                    const recoveryDetails = (recovery && typeof recovery === 'object') ? recovery : {};
                    const suppliedDetails = (errorDetails && typeof errorDetails === 'object') ? errorDetails : {};
                    showRoundMediaRetry(target, 'distractor-images-not-ready', {
                        errorMessage: errorMessage || '',
                        details: Object.assign({
                            chosenCount: Math.max(0, parseInt(recoveryDetails.remainingCount, 10) || 0),
                            minimumRequired: 2,
                            failedWordIds: Array.isArray(recoveryDetails.failedWordIds) ? recoveryDetails.failedWordIds : [],
                            targetCardPresent: !!recoveryDetails.targetCardPresent,
                            remainingImagesReady: !!recoveryDetails.remainingImagesReady
                        }, suppliedDetails)
                    });
                };

                const refillFailedDistractorOptions = function (initialRecovery) {
                    const recovery = (initialRecovery && typeof initialRecovery === 'object') ? initialRecovery : {};
                    const excludedWordIds = Array.isArray(recovery.failedWordIds)
                        ? recovery.failedWordIds.slice()
                        : [];
                    const refillGeneration = ++distractorRefillGeneration;
                    let refillOptionPromise;

                    // Keep the original complete option set until its replacement
                    // has passed construction. A failed refill can leave only the
                    // target mounted; Retry must never reveal that one-card set.
                    const originalPreparing = $flashcardContainer.hasClass('ll-options-preparing');
                    const originalRevealToken = $flashcardContainer.attr('data-ll-option-reveal-token');
                    const $originalOptions = $flashcardContainer.children().detach();
                    const restoreOriginalOptions = function () {
                        $flashcardContainer.empty().append($originalOptions)
                            .toggleClass('ll-options-preparing', originalPreparing);
                        if (originalRevealToken) {
                            $flashcardContainer.attr('data-ll-option-reveal-token', originalRevealToken);
                        } else {
                            $flashcardContainer.removeAttr('data-ll-option-reveal-token');
                        }
                    };
                    Dom.showLoading();

                    try {
                        refillOptionPromise = Promise.resolve(Selection.fillQuizOptions(target, {
                            excludedOptionWordIds: excludedWordIds
                        }));
                    } catch (refillBuildError) {
                        if (refillBuildError && refillBuildError.code === 'LL_MINIMUM_OPTIONS_VIOLATION') {
                            restoreOriginalOptions();
                            showDistractorMediaRetry(
                                recovery,
                                refillBuildError.message || '',
                                refillBuildError.details || {}
                            );
                            return;
                        }
                        console.error('Failed to refill quiz distractors:', refillBuildError);
                        showLoadingError({
                            reason: 'options-build',
                            errorMessage: (refillBuildError && refillBuildError.message) ? String(refillBuildError.message) : '',
                            details: (refillBuildError && refillBuildError.details && typeof refillBuildError.details === 'object')
                                ? refillBuildError.details
                                : {}
                        });
                        return;
                    }

                    Promise.all([
                        refillOptionPromise,
                        waitForRoundMediaReadiness(promptType, {
                            audioTimeoutMs: 5600,
                            imageTimeoutMs: 4700
                        })
                    ]).then(function (refillStatuses) {
                        if (isStaleRound() || refillGeneration !== distractorRefillGeneration) { return; }
                        const refillOptionStatus = refillStatuses[0] || {};
                        const refillRenderedStatus = refillStatuses[1] || {};

                        if (refillOptionStatus && refillOptionStatus.errorCode === 'LL_MINIMUM_OPTIONS_VIOLATION') {
                            restoreOriginalOptions();
                            showDistractorMediaRetry(
                                recovery,
                                refillOptionStatus.errorMessage || '',
                                refillOptionStatus.details || {}
                            );
                            return;
                        }
                        if (refillOptionStatus && refillOptionStatus.errorCode) {
                            showLoadingError({
                                reason: 'options-build',
                                errorMessage: refillOptionStatus.errorMessage || '',
                                details: refillOptionStatus.details || {}
                            });
                            return;
                        }
                        if (media.interrupted) {
                            restoreOriginalOptions();
                            recoverInterruptedMedia();
                            return;
                        }
                        $originalOptions.remove();
                        if (refillRenderedStatus.imagesReady) {
                            continueAfterImageRetry(refillRenderedStatus);
                            return;
                        }

                        retryRenderedImagesForRound(6200).then(function (refillImagesReadyAfterRetry) {
                            if (
                                isStaleRound() ||
                                refillGeneration !== distractorRefillGeneration ||
                                recoverInterruptedMedia()
                            ) {
                                return;
                            }
                            const retriedRefillStatus = Object.assign({}, refillRenderedStatus, {
                                imagesReady: !!refillImagesReadyAfterRetry
                            });
                            if (refillImagesReadyAfterRetry) {
                                continueAfterImageRetry(retriedRefillStatus);
                                return;
                            }

                            const finalRecovery = recoverRoundFromUnreadyDistractorImages(target);
                            if (finalRecovery.recovered) {
                                retriedRefillStatus.imagesReady = true;
                                continueAfterImageRetry(retriedRefillStatus);
                                return;
                            }
                            if (finalRecovery.distractorOnly) {
                                showDistractorMediaRetry(finalRecovery);
                                return;
                            }
                            showRoundMediaRetry(target, 'round-images-not-ready-after-distractor-refill', {
                                initialRecovery: recovery,
                                optionStatus: refillOptionStatus,
                                renderedStatus: retriedRefillStatus,
                                unreadyImages: getUnreadyRenderedImageDetails()
                            });
                        }).catch(function (refillRetryError) {
                            if (isStaleRound() || refillGeneration !== distractorRefillGeneration || recoverInterruptedMedia()) return;
                            console.warn('Round distractor refill image retry failed', refillRetryError);
                            const exceptionRecovery = recoverRoundFromUnreadyDistractorImages(target);
                            if (exceptionRecovery.distractorOnly) {
                                showDistractorMediaRetry(exceptionRecovery);
                                return;
                            }
                            showRoundMediaRetry(target, 'round-distractor-refill-retry-exception', {
                                initialRecovery: recovery,
                                unreadyImages: getUnreadyRenderedImageDetails()
                            });
                        });
                    }).catch(function (refillError) {
                        if (isStaleRound() || refillGeneration !== distractorRefillGeneration) { return; }
                        if (refillError && refillError.code === 'LL_MINIMUM_OPTIONS_VIOLATION') {
                            restoreOriginalOptions();
                            showDistractorMediaRetry(
                                recovery,
                                refillError.message || '',
                                refillError.details || {}
                            );
                            return;
                        }
                        console.error('Failed while waiting for refilled quiz distractors:', refillError);
                        showLoadingError({
                            reason: 'options-build',
                            errorMessage: (refillError && refillError.message) ? String(refillError.message) : '',
                            details: (refillError && refillError.details && typeof refillError.details === 'object')
                                ? refillError.details
                                : {}
                        });
                    });
                };

                if (!renderedStatus.imagesReady) {
                    retryRenderedImagesForRound(6200).then(function (imagesReadyAfterRetry) {
                        if (isStaleRound() || recoverInterruptedMedia()) return;
                        const retryRenderedStatus = Object.assign({}, renderedStatus, {
                            imagesReady: !!imagesReadyAfterRetry
                        });
                        if (!imagesReadyAfterRetry) {
                            const distractorRecovery = recoverRoundFromUnreadyDistractorImages(target);
                            if (distractorRecovery.recovered) {
                                retryRenderedStatus.imagesReady = true;
                                continueAfterImageRetry(retryRenderedStatus);
                                return;
                            }
                            if (distractorRecovery.distractorOnly) {
                                refillFailedDistractorOptions(distractorRecovery);
                                return;
                            }
                            showRoundMediaRetry(target, 'round-images-not-ready', {
                                targetMediaStatus: targetMediaStatus,
                                optionStatus: optionStatus,
                                renderedStatus: retryRenderedStatus,
                                unreadyImages: getUnreadyRenderedImageDetails()
                            });
                            return;
                        }
                        continueAfterImageRetry(retryRenderedStatus);
                    });
                    return;
                }

                continueAfterImagesReady(renderedStatus);
            }).catch(function (waitErr) {
                if (isStaleRound() || recoverInterruptedMedia()) return;
                console.warn('Round media readiness wait failed', waitErr);
                if (needsPromptAudio) {
                    recoverPendingPromptAudio('prompt-audio-readiness-exception');
                    return;
                }
                finalizeQuestionDisplay();
            });
        }).catch(function (err) {
            if (isStaleRound()) return;
            console.error('Error in runQuizRound:', err);
            showLoadingError({
                reason: 'round-runtime',
                errorMessage: (err && err.message) ? String(err.message) : '',
                details: (err && err.details && typeof err.details === 'object') ? err.details : {}
            });
        });
    }

    function showLoadingError(options) {
        loadingRoundMedia = null;
        if (State.isSelfCheckMode) { root.LLFlashcards?.Modes?.SelfCheck?.stopActiveRound?.(); }
        const opts = (options && typeof options === 'object') ? options : {};
        const reason = String(opts.reason || '').toLowerCase();
        const isBoundedSessionContinuationError = reason === 'bounded-session-continuation';
        const msgs = root.llToolsFlashcardsMessages || {};
        applyRoundSoundRequirement(false);
        try { State.clearActiveTimeouts(); } catch (_) { /* no-op */ }
        try {
            if (root.FlashcardAudio && typeof root.FlashcardAudio.pauseAllAudio === 'function') {
                root.FlashcardAudio.pauseAllAudio();
                root.FlashcardAudio.pauseAllAudio(-1);
            }
            if (!opts.preserveRoundMedia && root.FlashcardAudio && typeof root.FlashcardAudio.setTargetWordAudio === 'function') {
                root.FlashcardAudio.setTargetWordAudio(null);
            }
            // Retrying a continuation plays the next prompt in this same audio session.
            if (!opts.preserveRoundMedia && !isBoundedSessionContinuationError && root.FlashcardAudio && typeof root.FlashcardAudio.suspendPlayback === 'function') {
                root.FlashcardAudio.suspendPlayback();
            }
        } catch (_) { /* no-op */ }
        const isMinimumOptionsError = reason === 'minimum-options';
        const isInitialCategoryRetryError = reason === 'initial-category-retry';
        const title = isMinimumOptionsError
            ? (msgs.optionsInvariantErrorTitle || msgs.loadingError || 'Loading Error')
            : (msgs.loadingError || 'Loading Error');
        $('#quiz-results-title').text(title);
        const detailLine = String(opts.errorMessage || '').trim();
        const detailPrefix = String(msgs.errorDetailsLabel || 'Error details');
        let detailHtml = '';
        if (detailLine) {
            detailHtml = '<strong>' + escapeErrorText(detailPrefix) + ':</strong> ' + escapeErrorText(detailLine) + '<br>';
        }

        let errorMessage = '';
        if (isMinimumOptionsError) {
            const details = (opts.details && typeof opts.details === 'object') ? opts.details : {};
            const chosenCount = Math.max(0, parseInt(details.chosenCount, 10) || 0);
            const minimumRequired = Math.max(2, parseInt(details.minimumRequired, 10) || 2);
            const summaryTemplate = String(msgs.minimumOptionsRoundSummary || 'Round setup: %1$d of %2$d required options are available.');
            const summaryLine = summaryTemplate
                .replace('%1$d', String(chosenCount))
                .replace('%2$d', String(minimumRequired));
            errorMessage = detailHtml +
                escapeErrorText(summaryLine) +
                '<br>' +
                escapeErrorText(msgs.minimumOptionsInvariantMessage || msgs.noContentAvailable || 'No content available.');
        } else if (isBoundedSessionContinuationError || isInitialCategoryRetryError || reason === 'round-media-retry') {
            errorMessage = detailHtml
                ? detailHtml.replace(/<br>$/, '')
                : escapeErrorText(opts.retryMessage || msgs.sessionContinuationError || msgs.somethingWentWrong || 'Please try again.');
        } else {
            errorMessage = detailHtml +
                escapeErrorText(msgs.noContentAvailable || msgs.noWordsFound || 'No content available.');
        }

        $('#ll-tools-flashcard-quiz-popup').addClass('ll-tools-error-state');
        $('#quiz-results').addClass('ll-tools-error-state');
        $('#quiz-results-message').html(errorMessage).show();
        $('#quiz-results').show();
        $('#correct-count').parent().hide();
        $('#restart-quiz').hide();
        $('#quiz-mode-buttons').hide();
        Dom.hideLoading();
        $('#ll-tools-repeat-flashcard').hide();
        $('#ll-tools-category-stack, #ll-tools-category-display').hide();
        $('#ll-tools-learning-progress').hide();
        State.forceTransitionTo(STATES.SHOWING_RESULTS, 'Error state');
    }

    function getLogicalSessionContinuation() {
        const data = root.llToolsFlashcardsData || {};
        const continuation = data.boundedSessionContinuation || data.bounded_session_continuation ||
            data.requestLogicalSessionContinuation || data.request_logical_session_continuation;
        return typeof continuation === 'function' ? continuation : null;
    }

    // Startup, round media and continuation retries share the Replay button.
    // Never inherit the previous operation's disabled state, label or listener.
    function prepareRestartButton(retryMessages) {
        const $button = $('#restart-quiz');
        if (!$button.length) return $button;
        if ($button.data('llReplayLabel') === undefined) {
            $button.data('llReplayLabel', $button.text());
        }
        $button.off('click').prop('disabled', false).removeAttr('aria-busy');
        return retryMessages
            ? $button.text(retryMessages.retry || 'Retry').show()
            : $button.text($button.data('llReplayLabel')).hide();
    }

    function showLogicalSessionContinuationError() {
        const messages = root.llToolsFlashcardsMessages || {};
        showLoadingError({
            reason: 'bounded-session-continuation',
            errorMessage: messages.sessionContinuationError || messages.somethingWentWrong || ''
        });

        prepareRestartButton(messages)
            .on('click.llLogicalSessionRetry', function (event) {
                event.preventDefault();
                $('#ll-tools-flashcard-quiz-popup, #quiz-results').removeClass('ll-tools-error-state');
                $('#quiz-results').hide();
                $('#ll-tools-flashcard').show();
                State.forceTransitionTo(STATES.QUIZ_READY, 'Retrying bounded session continuation');
                tryContinueLogicalSession();
            });
    }

    function appendBoundedSelectionChunk(categoryNames) {
        const loader = root.FlashcardLoader;
        const names = normalizeCategoryNameList(categoryNames);
        const data = root.llToolsFlashcardsData || {};
        const currentSession = __LLSession;
        const isListeningContinuation = !!State.isListeningMode;
        const isSelfCheckContinuation = !!State.isSelfCheckMode;
        const isGenderContinuation = !!State.isGenderMode;
        const isDailyLearnContinuation = State.isLearningMode && data.lastLaunchPlan?.details?.daily_goal_reason === 'learn';

        if (!State.widgetActive || (State.isLearningMode && !isDailyLearnContinuation)) {
            return Promise.reject(new Error('A bounded quiz continuation is not active.'));
        }
        if (!names.length || !loader || typeof loader.consumeBoundedPreloadedCategoryData !== 'function') {
            return Promise.reject(new Error('The bounded quiz continuation data is unavailable.'));
        }

        // Practice can revisit earlier targets after a later batch supplies a bridge round.
        const keepPracticeOptions = !State.isLearningMode && !isListeningContinuation && !isSelfCheckContinuation && !isGenderContinuation;
        return Promise.resolve(loader.consumeBoundedPreloadedCategoryData(names, keepPracticeOptions)).then(function (result) {
            if (currentSession !== __LLSession || !State.widgetActive) {
                const staleError = new Error('The bounded quiz continuation is stale.');
                staleError.code = 'll_flashcard_stale_continuation';
                throw staleError;
            }
            if (!result || result.success !== true) {
                throw new Error('The bounded quiz continuation was not accepted.');
            }

            const availableNames = names.filter(function (name) {
                return State.wordsByCategory && Array.isArray(State.wordsByCategory[name]) && State.wordsByCategory[name].length > 0;
            });
            if (!availableNames.length) {
                throw new Error('The bounded quiz continuation has no playable words.');
            }

            State.completedCategories = State.completedCategories || {};
            State.categoryRoundCount = State.categoryRoundCount || {};
            State.categoryRepetitionQueues = State.categoryRepetitionQueues || {};
            State.initialCategoryNames = Array.isArray(State.initialCategoryNames) ? State.initialCategoryNames : [];
            State.categoryNames = Array.isArray(State.categoryNames) ? State.categoryNames : [];

            availableNames.forEach(function (name) {
                State.completedCategories[name] = false;
                State.categoryRoundCount[name] = 0;
                if (!Array.isArray(State.categoryRepetitionQueues[name])) {
                    State.categoryRepetitionQueues[name] = [];
                }
                if (State.initialCategoryNames.indexOf(name) === -1) {
                    State.initialCategoryNames.push(name);
                }
                if (State.categoryNames.indexOf(name) === -1) {
                    State.categoryNames.push(name);
                }
            });

            State.currentCategoryName = availableNames[0];
            State.currentCategory = State.wordsByCategory[State.currentCategoryName];
            State.currentCategoryRoundCount = 0;
            // The previous Practice choices can still be visible during a bounded handoff.
            if (!keepPracticeOptions) {
                try { Dom.updateCategoryNameDisplay(State.currentCategoryName); } catch (_) { /* no-op */ }
            }
            State.isFirstRound = false;

            if (isListeningContinuation) {
                const listening = root.LLFlashcards && root.LLFlashcards.Modes
                    ? root.LLFlashcards.Modes.Listening
                    : null;
                if (!listening || typeof listening.appendBoundedSelectionChunk !== 'function') {
                    throw new Error('The bounded listening continuation is unavailable.');
                }
                if (listening.appendBoundedSelectionChunk(availableNames) !== true) {
                    throw new Error('The bounded listening continuation has no playable words.');
                }
            }

            if (isSelfCheckContinuation) {
                const selfCheck = root.LLFlashcards && root.LLFlashcards.Modes
                    ? root.LLFlashcards.Modes.SelfCheck
                    : null;
                if (!selfCheck || typeof selfCheck.appendBoundedSelectionChunk !== 'function') {
                    throw new Error('The bounded self-check continuation is unavailable.');
                }
                if (selfCheck.appendBoundedSelectionChunk(availableNames) !== true) {
                    throw new Error('The bounded self-check continuation has no playable words.');
                }
            }

            if (isGenderContinuation) {
                const gender = root.LLFlashcards && root.LLFlashcards.Modes
                    ? root.LLFlashcards.Modes.Gender
                    : null;
                if (!gender || typeof gender.appendBoundedSelectionChunk !== 'function') {
                    throw new Error('The bounded gender continuation is unavailable.');
                }
                if (gender.appendBoundedSelectionChunk(availableNames) !== true) {
                    throw new Error('The bounded gender continuation has no playable words.');
                }
            }

            if (isDailyLearnContinuation) {
                // Learning introduces and tests one compatible set at a time.
                State.categoryNames = availableNames;
                getActiveModeModule().initialize();
            } else {
                State.totalWordCount = Math.max(
                    State.totalWordCount || 0,
                    parseInt(data.logicalSessionTotal || data.logical_session_total, 10) || 0
                );
                if (keepPracticeOptions) updatePracticeModeProgress();
            }
            root.categoryNames = State.categoryNames;

            return {
                success: true,
                categories: availableNames.slice(),
                sessionWordIds: getSessionWordIdsFromData(data)
            };
        });
    }

    function tryContinueLogicalSession() {
        const continuation = getLogicalSessionContinuation();
        if (!continuation) {
            return false;
        }
        if (logicalSessionContinuationPromise) {
            return true;
        }

        const currentSession = __LLSession;
        const movedToLoading = State.transitionTo(STATES.LOADING, 'Loading bounded quiz continuation');
        if (!movedToLoading) {
            State.forceTransitionTo(STATES.LOADING, 'Forcing bounded quiz continuation load');
        }
        Dom.showLoading();

        let continuationPromise = null;
        const clearContinuationPromise = function () {
            if (logicalSessionContinuationPromise === continuationPromise) {
                logicalSessionContinuationPromise = null;
            }
        };
        continuationPromise = Promise.resolve().then(function () {
            return continuation();
        }).then(function (result) {
            if (currentSession !== __LLSession || !State.widgetActive) {
                return;
            }
            if (!result || result.success !== true) {
                throw new Error('The bounded quiz continuation did not load.');
            }
            const ready = State.transitionTo(STATES.QUIZ_READY, 'Bounded quiz continuation ready');
            if (!ready) {
                State.forceTransitionTo(STATES.QUIZ_READY, 'Forcing bounded quiz continuation ready');
            }
            clearContinuationPromise();

            runQuizRound();
        }).catch(function (error) {
            if (currentSession !== __LLSession || !State.widgetActive) {
                clearContinuationPromise();
                return;
            }
            console.error('Failed to continue bounded quiz session:', error);
            clearContinuationPromise();
            showLogicalSessionContinuationError();
        });
        logicalSessionContinuationPromise = continuationPromise;

        return true;
    }

    function createInitialCategoryLoadError(message, result) {
        const error = new Error(message);
        error.code = 'll_flashcard_initial_category_load_failed';
        error.result = result || null;
        return error;
    }

    function isRetryableInitialCategoryWarmupTimeout(error) {
        const result = error && error.result && typeof error.result === 'object'
            ? error.result
            : null;
        return !!(
            result
            && String(result.code || '').trim().toLowerCase() === 'cache_warming_timeout'
            && parseBooleanFlag(result.retryable)
        );
    }

    function clearInitialCategoryWarmupRetry() {
        initialCategoryWarmupRetryToken++;
        try {
            $('#restart-quiz').off('.llInitialCategoryWarmupRetry');
        } catch (_) { /* no-op */ }
    }

    function hideInitialCategoryWarmupLoading() {
        try {
            if (Dom && typeof Dom.hideLoadingImmediately === 'function') {
                Dom.hideLoadingImmediately();
            } else if (Dom && typeof Dom.hideLoading === 'function') {
                Dom.hideLoading();
            }
        } catch (_) { /* no-op */ }

        // Keep this explicit fallback in sync with Dom.applyLoadingVisibility().
        // It also clears launchers that marked the popup busy before main.js ran.
        try {
            $('#ll-tools-flashcard-quiz-popup')
                .removeClass('ll-round-media-pending ll-round-loading-active ll-round-loading-instant')
                .removeAttr('aria-busy');
            $('#ll-tools-loading-status').prop('hidden', true);
            $('#ll-tools-loading-animation').hide();
        } catch (_) { /* no-op */ }
    }

    function showInitialCategoryRetryError(error, selectedCategories, mode, launchSession) {
        const retryCategories = normalizeCategoryNameList(selectedCategories);
        showCategoryRetryError(error, launchSession, () =>
            initFlashcardWidget(retryCategories, mode, { preserveSample: true }));
    }

    function showCategoryRetryError(error, launchSession, retryLoad, preserveRoundMedia = false) {
        if (launchSession !== __LLSession || !State.widgetActive || !isFlashcardPopupVisible()) {
            clearInitialCategoryWarmupRetry();
            return;
        }

        hideInitialCategoryWarmupLoading();

        const result = error && error.result && typeof error.result === 'object'
            ? error.result
            : {};
        const messages = root.llToolsFlashcardsMessages || {};
        const errorMessage = String(
            result.message
            || messages.sessionContinuationError
            || messages.somethingWentWrong
            || 'Please try again.'
        ).trim();

        showLoadingError({
            reason: 'initial-category-retry',
            errorMessage: errorMessage,
            preserveRoundMedia
        });
        hideInitialCategoryWarmupLoading();

        const retrySession = __LLSession;
        const retryToken = ++initialCategoryWarmupRetryToken;
        prepareRestartButton(messages)
            .on('click.llInitialCategoryWarmupRetry', function (event) {
                event.preventDefault();
                if (
                    retryToken !== initialCategoryWarmupRetryToken
                    || retrySession !== __LLSession
                    || !State.widgetActive
                ) {
                    return;
                }

                clearInitialCategoryWarmupRetry();
                const $button = $(this);
                $button.prop('disabled', true).attr('aria-busy', 'true').hide();
                $('#ll-tools-flashcard-quiz-popup, #quiz-results').removeClass('ll-tools-error-state');
                $('#quiz-results').hide();
                $('#ll-tools-flashcard').show();
                try {
                    if (Dom && typeof Dom.showLoading === 'function') {
                        Dom.showLoading();
                    }
                } catch (_) { /* no-op */ }

                Promise.resolve().then(retryLoad).catch(function (retryError) {
                    console.error('Failed to retry flashcard category load:', retryError);
                    showCategoryRetryError(retryError, __LLSession, retryLoad, preserveRoundMedia);
                });
            });
    }

    function prepareInitialCategoryLoad(categoryNames) {
        const loader = root.FlashcardLoader;
        const names = normalizeCategoryNameList(categoryNames);
        const firstCategoryName = names[0] || '';
        if (!loader || typeof loader.loadResourcesForCategory !== 'function') {
            return Promise.reject(createInitialCategoryLoadError('The flashcard category loader is unavailable.'));
        }
        if (!firstCategoryName) {
            return Promise.reject(createInitialCategoryLoadError('No category is available for the initial flashcard load.'));
        }

        const data = root.llToolsFlashcardsData || {};
        const boundedSelectionPlan = parseBooleanFlag(
            (typeof data.boundedSelectionPlan !== 'undefined')
                ? data.boundedSelectionPlan
                : data.bounded_selection_plan
        );
        let preparation = Promise.resolve({ success: true });
        if (boundedSelectionPlan) {
            if (typeof loader.consumeBoundedPreloadedCategoryData !== 'function') {
                return Promise.reject(createInitialCategoryLoadError(
                    'The bounded flashcard category handoff is unavailable.'
                ));
            }
            preparation = Promise.resolve().then(function () {
                return loader.consumeBoundedPreloadedCategoryData(names);
            }).then(function (result) {
                if (!result || result.success !== true) {
                    throw createInitialCategoryLoadError(
                        'The bounded flashcard category handoff was not accepted.',
                        result
                    );
                }
                return result;
            });
        }

        return preparation.then(function () {
            if (State.isListeningMode && data.lastLaunchPlan?.details?.curriculum_listening_stream) {
                const session = __LLSession;
                return loader.loadResourcesForCategory(firstCategoryName, null, {
                    firstListeningPage: true, skipCategoryPreload: true,
                    signal: root.LLFlashcards?.Modes?.Listening?.getCategoryLoadSignal?.(),
                    isRequestCurrent: () => session === __LLSession && State.widgetActive
                });
            }
            return loader.loadResourcesForCategory(firstCategoryName);
        }).then(function (result) {
            const succeeded = !!(
                result
                && (result.success === true || result.cached === true)
                && result.cancelled !== true
                && result.stale !== true
            );
            if (!succeeded) {
                throw createInitialCategoryLoadError(
                    'The first flashcard category did not load successfully.',
                    result
                );
            }
            return result;
        });
    }

    function initFlashcardWidget(selectedCategories, mode, attemptOptions) {
        // Launch is user-initiated (button click). Warm up visualizer AudioContext
        // here so listening autoplay can use analyser data instead of fallback waves.
        if (mode === 'listening') warmupVisualizerContext();

        // Deduplicate concurrent init calls; reuse in-flight promise
        if (initInProgressPromise) {
            return initInProgressPromise;
        }

        const proceed = () => {
            const preserveVisibleResults = $('#quiz-results').is(':visible');
            activateInlineQuizDialog('#ll-tools-flashcard-quiz-popup');
            setQuizModePresentation(mode || 'practice');
            // Protect the visible loading state immediately. Resource hydration
            // may still be in flight, but back navigation, selection, and zoom
            // guards must behave like the active quiz from the moment it opens.
            activateFlashcardInteractionGuard();
            resetWordsetScopedCachesIfNeeded();
            newSession();
            const launchSession = __LLSession;

            // Clear any leftover overlay from a previous popup session.
            try {
                if (root.LLFlashcards?.Dom?.hideAutoplayBlockedOverlay) {
                    root.LLFlashcards.Dom.hideAutoplayBlockedOverlay();
                }
            } catch (_) { }
            $('#ll-tools-flashcard').css('pointer-events', 'auto');

            $('#ll-tools-learning-progress').hide().empty();

            if (State.is(STATES.CLOSING)) {
                State.forceTransitionTo(STATES.IDLE, 'Reopening during close');
            } else if (!State.canTransitionTo(STATES.LOADING)) {
                State.forceTransitionTo(STATES.IDLE, 'Resetting before initialization');
            }

            // Ensure every relaunch starts from a clean round state, even if the popup stays open.
            resetRoundStateForLaunch();

            if (!State.is(STATES.LOADING)) {
                const movedToLoading = State.transitionTo(STATES.LOADING, 'Widget initialization');
                if (!movedToLoading) {
                    State.forceTransitionTo(STATES.LOADING, 'Forcing loading state during init');
                }
            }

            // A cold category/audio load can take time. Keep the first launch
            // visibly busy and closable before either asynchronous step starts.
            // A replacement chunk retains its existing results until ready.
            State.widgetActive = true;
            $('#ll-tools-close-flashcard').off('click').on('click', closeFlashcard);
            if (!preserveVisibleResults) {
                Dom.showLoading();
            }

            return root.FlashcardAudio.startNewSession().then(function () {
                if (launchSession !== __LLSession || !State.widgetActive) { return; }
                const requestedCategoriesRaw = normalizeCategoryNameList(selectedCategories);
                let requestedMode = mode;
                if (isSelfCheckMode(requestedMode)) {
                    requestedMode = 'self-check';
                }
                const requestedCategories = shouldPreserveMixedPresentationForLaunch()
                    ? requestedCategoriesRaw.slice()
                    : filterCategoryNamesByAspectBucket(requestedCategoriesRaw, {
                        preferCategoryName: requestedCategoriesRaw[0] || ''
                    });
                const launchFlashData = root.llToolsFlashcardsData || {};
                const launchGenderPlan = launchFlashData.genderSessionPlan;
                const hasArmedGenderPlan = !!(
                    launchFlashData.genderSessionPlanArmed
                    || launchFlashData.gender_session_plan_armed
                );
                const hasExplicitGenderPlan = !!(
                    hasArmedGenderPlan
                    && launchGenderPlan
                    && typeof launchGenderPlan === 'object'
                    && parseInt(launchGenderPlan.level, 10) >= 1
                    && parseInt(launchGenderPlan.level, 10) <= 3
                    && Array.isArray(launchGenderPlan.word_ids)
                    && launchGenderPlan.word_ids.length > 0
                );
                requestedMode = resolveAllowedMode(requestedMode, requestedCategories, hasExplicitGenderPlan);
                if (!requestedMode) {
                    closeFlashcard();
                    return;
                }
                setQuizModePresentation(requestedMode);
                if (requestedMode === 'gender') {
                    const flashData = root.llToolsFlashcardsData || {};
                    const launchSource = String(flashData.genderLaunchSource || 'direct');
                    const hasArmedPlan = !!(flashData.genderSessionPlanArmed || flashData.gender_session_plan_armed);
                    const keepDashboardPlan = launchSource === 'dashboard' && hasArmedPlan;
                    if (!keepDashboardPlan) {
                        try { delete flashData.genderSessionPlan; } catch (_) { /* no-op */ }
                        try { delete flashData.genderSessionPlanArmed; } catch (_) { /* no-op */ }
                        try { delete flashData.gender_session_plan_armed; } catch (_) { /* no-op */ }
                        root.llToolsFlashcardsData = flashData;
                    }
                }

                cancelListeningCategoryPrefetch();
                State.isLearningMode = false;
                State.isListeningMode = false;
                State.isGenderMode = false;
                State.isSelfCheckMode = false;
                if (requestedMode === 'learning') {
                    State.isLearningMode = true;
                } else if (requestedMode === 'listening') {
                    State.isListeningMode = true;
                } else if (requestedMode === 'gender') {
                    State.isGenderMode = true;
                } else if (requestedMode === 'self-check') {
                    State.isSelfCheckMode = true;
                }
                // Self-check should always review all words once, independent of star prefs.
                setStarModeOverride(State.isSelfCheckMode ? 'normal' : getSessionStarModeOverride());
                updateProgressTrackerContext(requestedMode);
                if (root.FlashcardLoader && root.FlashcardLoader.beginQuizAttempt) {
                    root.FlashcardLoader.beginQuizAttempt(requestedMode, attemptOptions);
                }

                if (State.widgetActive) {
                    State.clearActiveTimeouts();
                    $('#ll-tools-flashcard').empty();
                }
                State.widgetActive = true;

                const cleanedCategories = requestedCategories.slice();
                const flashData = root.llToolsFlashcardsData || {};
                const preserveCategoryOrder = parseBooleanFlag(
                    (typeof flashData.preserveCategoryOrder !== 'undefined')
                        ? flashData.preserveCategoryOrder
                        : flashData.preserve_category_order
                );
                State.initialCategoryNames = preserveCategoryOrder
                    ? cleanedCategories.slice()
                    : Util.randomlySort(cleanedCategories);
                State.categoryNames = State.initialCategoryNames.slice();
                root.categoryNames = State.categoryNames;
                State.firstCategoryName = State.categoryNames[0] || State.firstCategoryName;
                updateProgressTrackerContext(requestedMode, State.categoryNames);
                // Ensure mode-local session state is reset on every launch.
                // Gender mode keeps a module-level session object, so without this
                // it can reuse the first launched category across later launches.
                const activeModule = getActiveModeModule();
                if (activeModule && typeof activeModule.initialize === 'function') {
                    try { activeModule.initialize(); } catch (err) { console.error('Mode initialization failed:', err); }
                }
                return prepareInitialCategoryLoad(State.categoryNames).then(function () {
                    if (launchSession !== __LLSession || !State.widgetActive) { return; }
                    // Keep the completed-session results visible until the replacement
                    // chunk is fully validated and ready. If bounded handoff or the first
                    // category load rejects, callers can leave the same retry controls on
                    // screen instead of exposing an empty popup.
                    if (root.LLFlashcards?.Results?.hideResults) {
                        root.LLFlashcards.Results.hideResults();
                    }
                    Dom.updateCategoryNameDisplay(State.firstCategoryName, { pendingQuestion: requestedMode === 'practice' });

                $('body').addClass('ll-tools-flashcard-open');
                activateFlashcardInteractionGuard();
                try {
                    $(document).trigger('lltools:flashcard-opened', [{
                        mode: requestedMode,
                        categories: cleanedCategories.slice()
                    }]);
                } catch (_) { /* no-op */ }
                $('#ll-tools-close-flashcard').off('click').on('click', closeFlashcard);
                $('#ll-tools-flashcard-header').show();

                $('#ll-tools-repeat-flashcard').off('click').on('click', function () {
                    const audio = root.FlashcardAudio.getCurrentTargetAudio();
                    if (!audio) return;
                    if (!audio.paused && !audio.ended) {
                        try { audio.pause(); audio.currentTime = 0; } catch (_) { /* ignore */ }
                        Dom.setRepeatButton && Dom.setRepeatButton('play');
                    } else {
                        try { audio.currentTime = 0; } catch (_) { /* no-op */ }
                        const playPromise = (root.FlashcardAudio && typeof root.FlashcardAudio.playAudio === 'function')
                            ? root.FlashcardAudio.playAudio(audio)
                            : audio.play();
                        if (playPromise && typeof playPromise.catch === 'function') {
                            playPromise.catch(() => { });
                        }
                        Dom.setRepeatButton && Dom.setRepeatButton('stop');
                    }
                });

                // Initialize quiz settings and results actions.
                refreshSettingsPanel();
                $('#restart-practice-mode').off('click').on('click', () => switchMode('practice'));
                $('#restart-learning-mode').off('click').on('click', () => {
                    if (!continueLearningSetIfAvailable()) {
                        switchMode('learning');
                    }
                });
                $('#restart-self-check-mode').off('click').on('click', () => switchMode('self-check'));
                $('#restart-gender-mode').off('click').on('click', () => {
                    let preserveGenderPlan = false;
                    try {
                        const gender = root.LLFlashcards && root.LLFlashcards.Modes && root.LLFlashcards.Modes.Gender;
                        if (State.isGenderMode && gender && typeof gender.queueResultsAction === 'function') {
                            preserveGenderPlan = !!gender.queueResultsAction('primary');
                        }
                    } catch (_) { /* no-op */ }
                    switchMode('gender', { preserveGenderPlan: preserveGenderPlan });
                });
                $('#ll-gender-next-activity').off('click').on('click', () => {
                    let preserveGenderPlan = false;
                    try {
                        const gender = root.LLFlashcards && root.LLFlashcards.Modes && root.LLFlashcards.Modes.Gender;
                        if (gender && typeof gender.queueResultsAction === 'function') {
                            preserveGenderPlan = !!gender.queueResultsAction('primary');
                        }
                    } catch (_) { /* no-op */ }
                    switchMode('gender', { preserveGenderPlan: preserveGenderPlan });
                });
                $('#ll-gender-next-chunk').off('click').on('click', () => {
                    let preserveGenderPlan = false;
                    try {
                        const gender = root.LLFlashcards && root.LLFlashcards.Modes && root.LLFlashcards.Modes.Gender;
                        if (gender && typeof gender.queueResultsAction === 'function') {
                            preserveGenderPlan = !!gender.queueResultsAction('secondary');
                        }
                    } catch (_) { /* no-op */ }
                    switchMode('gender', { preserveGenderPlan: preserveGenderPlan });
                });
                $('#restart-listening-mode').off('click').on('click', () => switchMode('listening'));
                prepareRestartButton().on('click', restartQuiz);

                Dom.showLoading();
                refreshSettingsPanel();
                startQuizRound();

                // One-time "kick" to start audio on first user gesture if autoplay was blocked
                $('#ll-tools-flashcard-content')
                    .off('.llAutoplayKick')
                    .on('pointerdown.llAutoplayKick keydown.llAutoplayKick', function () {
                        const $content = $('#ll-tools-flashcard-content');
                        if (State.isListeningMode) warmupVisualizerContext();
                        try {
                            const audioApi = root.FlashcardAudio;
                            const audio = audioApi && typeof audioApi.getCurrentTargetAudio === 'function'
                                ? audioApi.getCurrentTargetAudio()
                                : null;
                            const alreadyPlayed = audioApi && typeof audioApi.getTargetAudioHasPlayed === 'function'
                                ? audioApi.getTargetAudioHasPlayed()
                                : false;

                            if (!audio || alreadyPlayed) {
                                $content.off('.llAutoplayKick');
                                return;
                            }

                            if (!audio.paused && !audio.ended) {
                                $content.off('.llAutoplayKick');
                                return;
                            }

                            const done = () => $content.off('.llAutoplayKick');
                            const playPromise = (audioApi && typeof audioApi.playAudio === 'function')
                                ? audioApi.playAudio(audio)
                                : audio.play();
                            if (playPromise && typeof playPromise.finally === 'function') {
                                playPromise.catch(() => { }).finally(done);
                            } else if (playPromise && typeof playPromise.then === 'function') {
                                playPromise.then(done).catch(done);
                            } else {
                                done();
                            }
                        } catch (_) {
                            $content.off('.llAutoplayKick');
                        }
                    });
                });
            }).catch(function (err) {
                if (launchSession !== __LLSession || !State.widgetActive) { return; }
                if (isRetryableInitialCategoryWarmupTimeout(err)) {
                    console.warn('Flashcard category cache is still warming; waiting for user retry.', err.result);
                    showInitialCategoryRetryError(err, selectedCategories, mode, launchSession);
                    return;
                }
                if (!preserveVisibleResults && isFlashcardPopupVisible()) {
                    // First-launch failures have no previous results to fall
                    // back to. Keep the same scoped launch available for Retry.
                    showInitialCategoryRetryError(err, selectedCategories, mode, launchSession);
                    return;
                }
                console.error('Failed to initialize flashcard widget:', err);
                hideInitialCategoryWarmupLoading();
                State.forceTransitionTo(STATES.IDLE, 'Initialization error');
                throw err;
            });
        };

        // If a close is still cleaning up, wait, then proceed once
        const kickoff = (closingCleanupPromise
            ? closingCleanupPromise.catch(err => {
                console.warn('Waiting for previous flashcard cleanup before reopening', err);
            }).then(proceed)
            : Promise.resolve().then(proceed)
        );

        // Track in-flight init; clear when finished (success or failure)
        const trackedInit = kickoff.finally(() => {
            if (initInProgressPromise === trackedInit) {
                initInProgressPromise = null;
            }
        });
        initInProgressPromise = trackedInit;

        return initInProgressPromise;
    }

    function restorePageScroll() {
        // Remove class and clear overflow inline styles on both body/html
        const clear = function (el) {
            if (!el) return;
            try {
                if (el.classList) {
                    el.classList.remove('ll-tools-flashcard-open', 'll-qpg-popup-active', 'll-tools-quiz-guard-active');
                }
                el.style && (el.style.overflow = '');
            } catch (_) { /* ignore */ }
        };
        try { clear(document.body); clear(document.documentElement); } catch (_) { /* ignore */ }
        try {
            $('body').removeClass('ll-tools-flashcard-open ll-qpg-popup-active ll-tools-quiz-guard-active').css('overflow', '');
            $('html').removeClass('ll-tools-quiz-guard-active').css('overflow', '');
        } catch (_) { /* ignore */ }
    }

    function closeFlashcard(options) {
        if (closingCleanupPromise) {
            return closingCleanupPromise;
        }

        const closeOptions = (options && typeof options === 'object') ? options : {};
        // A pending resource request belongs to the closing session. It must
        // neither block a new launch nor clear its in-flight promise later.
        initInProgressPromise = null;
        root.__LL_QPG_OPEN_IN_PROGRESS = false;
        root.__LL_QPG_OPEN_PROMISE = null;

        try {
            const tracker = getProgressTracker();
            if (tracker && typeof tracker.flush === 'function') {
                tracker.flush();
            }
        } catch (_) { /* no-op */ }

        try {
            if (root.FlashcardAudio && typeof root.FlashcardAudio.suspendPlayback === 'function') {
                root.FlashcardAudio.suspendPlayback();
            }
        } catch (_) { /* no-op */ }

        deactivateFlashcardInteractionGuard(closeOptions);

        // Immediately restore scrolling (belt-and-suspenders)
        restorePageScroll();

        if (!State.is(STATES.CLOSING)) {
            State.transitionTo(STATES.CLOSING, 'User closed widget');
        }

        cancelListeningCategoryPrefetch();
        State.abortAllOperations = true;
        State.clearActiveTimeouts();
        try {
            const gender = root.LLFlashcards && root.LLFlashcards.Modes
                ? root.LLFlashcards.Modes.Gender
                : null;
            if (gender && typeof gender.clearBoundedSessionState === 'function') {
                gender.clearBoundedSessionState();
            }
        } catch (_) { /* no-op */ }
        try {
            const flashData = root.llToolsFlashcardsData || {};
            delete flashData.genderSessionPlan;
            delete flashData.genderSessionPlanArmed;
            delete flashData.gender_session_plan_armed;
            root.llToolsFlashcardsData = flashData;
        } catch (_) { /* no-op */ }
        newSession();
        try { StarManager && StarManager.hide(); } catch (_) { /* no-op */ }

        // Clean up any overlay/gesture hooks immediately
        try {
            if (root.LLFlashcards?.Dom?.hideAutoplayBlockedOverlay) {
                root.LLFlashcards.Dom.hideAutoplayBlockedOverlay();
            }
        } catch (_) { }
        $('#ll-tools-flashcard-content').off('.llAutoplayKick');
        $('#ll-tools-flashcard').css('pointer-events', 'auto');
        try {
            if (Dom && typeof Dom.hideLoadingImmediately === 'function') {
                Dom.hideLoadingImmediately();
            } else if (Dom && typeof Dom.hideLoading === 'function') {
                Dom.hideLoading();
            }
        } catch (_) { /* no-op */ }

        // Ensure any confetti canvas is removed when closing the widget
        try {
            if (Effects && typeof Effects.resetConfetti === 'function') {
                Effects.resetConfetti();
            } else {
                const confettiCanvas = document.getElementById('confetti-canvas');
                if (confettiCanvas && confettiCanvas.parentNode) {
                    confettiCanvas.parentNode.removeChild(confettiCanvas);
                }
                if (root.confetti && typeof root.confetti.reset === 'function') {
                    root.confetti.reset();
                }
            }
        } catch (_) { }

        try {
            if (root.FlashcardAudio?.setTargetWordAudio) {
                // Clear any current target audio element immediately to avoid late playback
                root.FlashcardAudio.setTargetWordAudio(null);
            }
        } catch (_) { }

        const stopAudioPromise = (() => {
            if (!root.FlashcardAudio) return Promise.resolve();

            const audioApi = root.FlashcardAudio;
            const tasks = [];

            try {
                if (typeof audioApi.flushAllAudioSessions === 'function') {
                    tasks.push(audioApi.flushAllAudioSessions());
                } else {
                    if (typeof audioApi.pauseAllAudio === 'function') {
                        tasks.push(audioApi.pauseAllAudio());
                        tasks.push(audioApi.pauseAllAudio(-1));
                    }
                }

                if (typeof audioApi.setTargetAudioHasPlayed === 'function') {
                    audioApi.setTargetAudioHasPlayed(true);
                }
            } catch (_) { }

            if (!tasks.length) return Promise.resolve();
            return Promise.all(tasks.map(p => Promise.resolve(p).catch(() => undefined))).then(() => undefined);
        })();

        const cleanupPromise = Promise.resolve(stopAudioPromise)
            .catch(function (err) {
                console.warn('Failed to pause audio before cleanup:', err);
            })
            .then(function () {
                if (root.FlashcardAudio && typeof root.FlashcardAudio.startNewSession === 'function') {
                    return root.FlashcardAudio.startNewSession();
                }
            })
            .then(function () {
                if (root.FlashcardAudio && typeof root.FlashcardAudio.suspendPlayback === 'function') {
                    return root.FlashcardAudio.suspendPlayback();
                }
            })
            .catch(function (err) {
                console.error('Failed to start audio cleanup session:', err);
            })
            .then(function () {
                if (root.LLFlashcards?.Results?.hideResults) {
                    root.LLFlashcards.Results.hideResults();
                }

                if (State && typeof State.reset === 'function') {
                State.reset();
                State.categoryNames = [];
            } else {
                console.warn('Flashcard State unavailable during cleanup');
            }
            $('#ll-tools-flashcard').empty();
            $('#ll-tools-flashcard-header').hide();
            $('#ll-tools-flashcard-quiz-popup').hide().removeAttr('data-ll-active-quiz-mode');
            $('#ll-tools-flashcard-popup').hide();
            $('#ll-tools-listening-controls').remove();

            setSettingsOpen(false);
            $('#ll-tools-learning-progress').hide().empty();
            restorePageScroll();

            State.transitionTo(STATES.IDLE, 'Cleanup complete');
        })
            .catch(function (err) {
                console.error('Flashcard cleanup encountered an error:', err);
                State.forceTransitionTo(STATES.IDLE, 'Cleanup error');
            });

        closingCleanupPromise = cleanupPromise.finally(function () {
            deactivateInlineQuizDialog();
            try {
                $(document).trigger('lltools:flashcard-closed');
            } catch (_) { /* no-op */ }
            closingCleanupPromise = null;
        });

        return closingCleanupPromise;
    }

    function restartQuiz() {
        try {
            const tracker = getProgressTracker();
            if (tracker && typeof tracker.flush === 'function') {
                tracker.flush();
            }
        } catch (_) { /* no-op */ }

        newSession();
        $('#ll-tools-learning-progress').hide().empty();
        // Remove any listening-mode specific UI
        $('#ll-tools-listening-controls').remove();
        const wasLearning = State.isLearningMode;
        const wasListening = State.isListeningMode;
        const wasGender = State.isGenderMode;
        const wasSelfCheck = State.isSelfCheckMode;
        practiceProgressMinDisplayRatio = 0;
        State.reset();
        // Reset clears widgetActive, but restart stays inside the active popup session.
        State.widgetActive = true;
        State.abortAllOperations = false;
        State.isLearningMode = wasLearning;
        State.isListeningMode = wasListening;
        State.isGenderMode = wasGender;
        State.isSelfCheckMode = wasSelfCheck;
        restoreCategorySelection();
        if (root.FlashcardLoader && root.FlashcardLoader.beginQuizAttempt) {
            root.FlashcardLoader.beginQuizAttempt(wasLearning ? 'learning' : wasListening ? 'listening' : wasGender ? 'gender' : wasSelfCheck ? 'self-check' : 'practice');
        }
        const module = getActiveModeModule();
        if (module && typeof module.initialize === 'function') {
            try { module.initialize(); } catch (err) { console.error('Mode initialization failed during restart:', err); }
        }
        root.LLFlashcards.Results.hideResults();
        $('#ll-tools-flashcard').empty();
        Dom.restoreHeaderUI();
        refreshSettingsPanel();
        State.transitionTo(STATES.QUIZ_READY, 'Quiz restarted');
        startQuizRound();
    }

    function continueLearningSetIfAvailable() {
        if (!State.isLearningMode) return false;
        const learning = root.LLFlashcards && root.LLFlashcards.Modes && root.LLFlashcards.Modes.Learning;
        if (!learning || typeof learning.hasNextSet !== 'function' || typeof learning.startNextSet !== 'function') {
            return false;
        }
        if (!learning.hasNextSet()) return false;
        if (!learning.startNextSet()) return false;

        State.clearActiveTimeouts();
        clearPrompt();
        try {
            if (root.FlashcardAudio && typeof root.FlashcardAudio.pauseAllAudio === 'function') {
                root.FlashcardAudio.pauseAllAudio();
            }
        } catch (_) { /* no-op */ }

        State.quizResults = { correctOnFirstTry: 0, incorrect: [], wordAttempts: {} };
        State.wrongIndexes = [];
        State.hadWrongAnswerThisTurn = false;
        State.userClickedCorrectAnswer = false;
        State.isFirstRound = false;

        if (root.LLFlashcards?.Results?.hideResults) {
            root.LLFlashcards.Results.hideResults();
        }
        $('#ll-tools-flashcard').empty();
        Dom.restoreHeaderUI();
        refreshSettingsPanel();

        const ready = State.transitionTo(STATES.QUIZ_READY, 'Continue learning set');
        if (!ready) {
            State.forceTransitionTo(STATES.QUIZ_READY, 'Continue learning set');
        }
        startQuizRound();
        return true;
    }

    if (root.llToolsFlashcardsData && root.llToolsFlashcardsData.categoriesPreselected) {
        root.FlashcardLoader.processFetchedWordData(root.llToolsFlashcardsData.firstCategoryData, State.firstCategoryName);
        root.FlashcardLoader.preloadCategoryResources(State.firstCategoryName);
    }

    if ($ && typeof $.fn !== 'undefined' && typeof document !== 'undefined') {
        $(document).on('lltools:remote-sync-snapshot', function (_event, payload) {
            const snapshot = (payload && typeof payload === 'object') ? payload : {};
            if (snapshot.state && typeof snapshot.state === 'object') {
                mergeOfflineStudyPrefsFromRemoteState(snapshot.state);
                flushOfflineStudyPrefsSync(false);
            }
        });
        $(document).on('lltools:offline-auth-context-updated', function () {
            flushOfflineStudyPrefsSync(false);
        });
    }

    root.LLFlashcards = root.LLFlashcards || {};
    root.LLFlashcards.OfflineStudyPrefsSync = {
        flush: flushOfflineStudyPrefsSync,
        getStatus: function () {
            const snapshot = getOfflineStudyPrefsStoreSnapshot();
            return {
                available: isOfflineRuntime(),
                local_storage_failed: snapshot === undefined,
                sync_pending: parseBool(snapshot && snapshot.sync_pending, false) || pendingOfflinePrefWrites.has(getOfflineStudyPrefsStorageKey()),
                last_synced_at: String(snapshot && snapshot.last_synced_at || ''),
                last_sync_error: String(snapshot && snapshot.last_sync_error || '')
            };
        },
        mergeRemoteState: mergeOfflineStudyPrefsFromRemoteState
    };
    root.LLFlashcards.StudySettings = {
        normalizeStarMode: normalizeStarMode,
        syncStarModeButtons: syncStarModeButtons,
        getStarMode: function () {
            return getEffectiveRuntimeStarMode();
        },
        applyStarMode: function (mode) {
            const normalized = normalizeStarMode(mode);
            if (!normalized) return;
            applyStudyPrefsFromUI({ starMode: normalized });
        },
        canUseStarOnlyForCurrentSelection: canUseStarOnlyForCurrentSelection
    };
    root.LLFlashcards.Main = {
        initFlashcardWidget,
        appendBoundedSelectionChunk,
        tryContinueLogicalSession,
        startQuizRound,
        runQuizRound,
        onCorrectAnswer,
        onWrongAnswer,
        onGenderAnswer,
        closeFlashcard,
        restartQuiz,
        switchMode
    };
    root.initFlashcardWidget = initFlashcardWidget;
})(window, jQuery);
