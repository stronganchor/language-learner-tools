(function () {
    'use strict';

    const state = {
        recordings: [],
        selected: new Set(),
        processing: false,
        deleting: false,
        saving: false,
        audioContext: null,
        frontendDialog: null,
        frontendProgress: null,
        frontendLookahead: null,
        frontendQueueEnd: null,
        // Signed cursors locate pending work, not recordings that have since
        // been approved. Remember visited cards without retaining audio buffers.
        frontendHistory: { queue: new Map(), duplicates: new Map(), reprocess: new Map() },
        deferring: false,
        frontendUploads: new Map(),
        frontendUploadRunning: false,
        reviewData: new Map(),
        retryingSaves: false,
        // Track last clicked checkbox index for shift-click range selection
        lastSelectedIndexByTab: {
            queue: null,
            duplicates: null,
            reprocess: null
        },
        activeTab: '',
        queueRecordings: {
            queue: [],
            duplicates: [],
            reprocess: []
        },
        queueCursors: {
            queue: new Map([[1, '']]),
            duplicates: new Map([[1, '']]),
            reprocess: new Map([[1, '']])
        },
        globalOptions: {
            enableTrim: true,
            enableNoise: true,
            enableLoudness: true
        },
        recordingTypes: [],
        recordingTypeIcons: {},
        wordSavingWordIds: new Set()
    };

    const TARGET_LUFS = -18.0;
    const frontendWordsetId = parseInt(window.llAudioProcessor?.frontendWordsetId, 10) || 0;
    const i18n = (window.llAudioProcessor && window.llAudioProcessor.i18n && typeof window.llAudioProcessor.i18n === 'object')
        ? window.llAudioProcessor.i18n
        : {};
    const deleteConcurrency = Math.max(1, Math.min(8, parseInt(window.llAudioProcessor && window.llAudioProcessor.deleteConcurrency, 10) || 4));
    const deleteRequestTimeoutMs = Math.max(25, Math.min(120000, parseInt(window.llAudioProcessor && window.llAudioProcessor.deleteRequestTimeoutMs, 10) || 15000));
    const processRequestTimeoutMs = Math.max(25, Math.min(120000, parseInt(window.llAudioProcessor && window.llAudioProcessor.processRequestTimeoutMs, 10) || 30000));
    const saveRequestTimeoutMs = 45000;
    const queueRequestTimeoutMs = 15000;
    const frontendUploadLimit = 4;

    function scopedRequestParams(params) {
        if (frontendWordsetId) params.wordset_id = String(frontendWordsetId);
        return new URLSearchParams(params);
    }

    document.addEventListener('DOMContentLoaded', init);

    function t(key, fallback) {
        if (Object.prototype.hasOwnProperty.call(i18n, key) && typeof i18n[key] === 'string' && i18n[key] !== '') {
            return i18n[key];
        }
        return fallback;
    }

    function formatText(template, values = []) {
        let output = String(template || '');

        output = output.replace(/%(\d+)\$[sd]/g, (match, index) => {
            const mappedIndex = parseInt(index, 10) - 1;
            if (!Number.isInteger(mappedIndex) || mappedIndex < 0 || typeof values[mappedIndex] === 'undefined') {
                return '';
            }
            return String(values[mappedIndex]);
        });

        let nextIndex = 0;
        output = output.replace(/%[sd]/g, () => {
            if (typeof values[nextIndex] === 'undefined') {
                nextIndex += 1;
                return '';
            }
            const value = values[nextIndex];
            nextIndex += 1;
            return String(value);
        });

        return output;
    }

    function announceDeleteStatus(message) {
        const status = document.getElementById('ll-delete-status');
        if (status) {
            status.textContent = String(message || '');
        }
    }

    function getSaveOverlayElements() {
        return {
            overlay: document.getElementById('ll-save-progress-overlay'),
            fill: document.getElementById('ll-save-progress-fill'),
            current: document.getElementById('ll-save-progress-current'),
            count: document.getElementById('ll-save-progress-count')
        };
    }

    function setSaveOverlayState(message, completed, total, tone = '') {
        const elements = getSaveOverlayElements();
        if (!elements.overlay) {
            return;
        }

        elements.overlay.classList.remove('is-success', 'is-error');
        if (tone === 'success') {
            elements.overlay.classList.add('is-success');
        } else if (tone === 'error') {
            elements.overlay.classList.add('is-error');
        }

        if (elements.current) {
            elements.current.textContent = message;
        }

        if (elements.fill) {
            const progress = total > 0 ? Math.max(0, Math.min(100, (completed / total) * 100)) : 0;
            elements.fill.style.width = `${progress}%`;
        }

        if (elements.count) {
            const countTemplate = t('saveCountTemplate', '%1$d of %2$d attempted');
            elements.count.textContent = formatText(countTemplate, [completed, total]);
        }
    }

    function showSaveOverlay(total) {
        const elements = getSaveOverlayElements();
        if (!elements.overlay) {
            return;
        }
        elements.overlay.hidden = false;
        elements.overlay.setAttribute('aria-hidden', 'false');
        setSaveOverlayState(t('savePreparing', 'Preparing uploads...'), 0, total);
    }

    function hideSaveOverlay() {
        const elements = getSaveOverlayElements();
        if (!elements.overlay) {
            return;
        }
        elements.overlay.hidden = true;
        elements.overlay.setAttribute('aria-hidden', 'true');
        elements.overlay.classList.remove('is-success', 'is-error');
    }

    function handleBeforeUnload(event) {
        const hasUploads = state.saving || state.frontendUploads.size > 0;
        if (!hasUploads && !state.deleting) {
            return undefined;
        }
        const warning = hasUploads
            ? t('beforeUnloadWarning', 'Saving is still in progress. Leaving this page will interrupt uploads.')
            : t('deleteBeforeUnloadWarning', 'Deletion is still in progress. Leaving this page may interrupt it.');
        event.preventDefault();
        event.returnValue = warning;
        return warning;
    }

    function syncBeforeUnloadGuard() {
        if (state.saving || state.deleting || state.frontendUploads.size) {
            window.addEventListener('beforeunload', handleBeforeUnload);
        } else {
            window.removeEventListener('beforeunload', handleBeforeUnload);
        }
    }

    function setSavingState(isSaving) {
        state.saving = !!isSaving;

        document.body.classList.toggle('ll-audio-save-in-progress', state.saving);

        if (state.saving) {
            document.querySelectorAll('.ll-audio-processor-wrap audio').forEach(audio => {
                try {
                    audio.pause();
                } catch (error) {
                    // no-op
                }
            });
        }
        syncBeforeUnloadGuard();
    }

    function setDeletingState(isDeleting) {
        state.deleting = !!isDeleting;
        document.body.classList.toggle('ll-audio-delete-in-progress', state.deleting);

        const processor = document.querySelector('.ll-audio-processor-wrap');
        if (processor) {
            processor.setAttribute('aria-busy', state.deleting ? 'true' : 'false');
        }

        document.querySelectorAll('#ll-save-all, #ll-cancel-review, #ll-delete-all-review, .ll-delete-review-btn, .ll-remove-review-btn, .ll-delete-recording').forEach(button => {
            button.disabled = state.deleting;
        });
        updateSelectedCount();

        syncBeforeUnloadGuard();
    }

    function setProcessingState(isProcessing) {
        state.processing = !!isProcessing;

        document.querySelectorAll('#ll-delete-all-review, .ll-delete-review-btn, .ll-remove-review-btn, .ll-delete-recording').forEach(button => {
            if (state.processing) {
                button.dataset.llProcessingWasDisabled = button.disabled ? '1' : '0';
                button.disabled = true;
                return;
            }

            if (Object.prototype.hasOwnProperty.call(button.dataset, 'llProcessingWasDisabled')) {
                const wasDisabled = button.dataset.llProcessingWasDisabled === '1';
                delete button.dataset.llProcessingWasDisabled;
                if (!wasDisabled && !state.deleting && !state.saving) {
                    button.disabled = false;
                }
            }
        });
        updateSelectedCount();
    }

    function setIndividualDeleteButtonBusy(button, isBusy) {
        if (!button) {
            return;
        }
        if (isBusy) {
            if (typeof button.__llDeleteOriginalHtml !== 'string') {
                button.__llDeleteOriginalHtml = button.innerHTML;
            }
            button.disabled = true;
            button.style.opacity = '0.5';
            button.setAttribute('aria-busy', 'true');
            button.textContent = t('deleteButtonDeleting', 'Deleting...');
            return;
        }

        if (typeof button.__llDeleteOriginalHtml === 'string') {
            button.innerHTML = button.__llDeleteOriginalHtml;
            delete button.__llDeleteOriginalHtml;
        }
        button.disabled = false;
        button.style.opacity = '1';
        button.removeAttribute('aria-busy');
    }

    function getWordBlocks(parentWordId) {
        if (!Number.isInteger(parentWordId) || parentWordId <= 0) {
            return [];
        }
        return Array.from(document.querySelectorAll(`.ll-word-title-block[data-parent-word-id="${parentWordId}"]`));
    }

    function getWordBlockValues(block) {
        if (!block) {
            return {
                wordText: '',
                translationText: '',
                storeInTitle: true
            };
        }

        return {
            wordText: String(block.dataset.wordText || '').trim(),
            translationText: String(block.dataset.translationText || '').trim(),
            storeInTitle: block.dataset.storeInTitle !== '0'
        };
    }

    function resetWordEditor(block) {
        if (!block) {
            return;
        }
        const values = getWordBlockValues(block);
        const wordInput = block.querySelector('.ll-word-title-input');
        const translationInput = block.querySelector('.ll-word-translation-input');

        if (wordInput) {
            wordInput.value = values.wordText;
        }
        if (translationInput) {
            translationInput.value = values.translationText;
        }
    }

    function openWordEditor(block, focusTranslation = false) {
        if (!block || state.saving) {
            return;
        }
        const editor = block.querySelector('.ll-word-title-editor');
        if (!editor) {
            return;
        }
        resetWordEditor(block);
        block.classList.add('is-editing');
        editor.hidden = false;
        const inputEl = block.querySelector(focusTranslation ? '.ll-word-translation-input' : '.ll-word-title-input');
        if (inputEl) {
            inputEl.focus();
            inputEl.select();
        }
    }

    function closeWordEditor(block, focusTitle = false) {
        if (!block) {
            return;
        }
        const editor = block.querySelector('.ll-word-title-editor');
        if (!editor) {
            return;
        }
        resetWordEditor(block);
        editor.hidden = true;
        block.classList.remove('is-editing');
        if (focusTitle) block.querySelector('.ll-frontend-edit-word')?.focus({ preventScroll: true });
    }

    function setWordControlsDisabled(parentWordId, disabled) {
        const blocks = getWordBlocks(parentWordId);
        blocks.forEach(block => {
            const wordInput = block.querySelector('.ll-word-title-input');
            const translationInput = block.querySelector('.ll-word-translation-input');
            const saveBtn = block.querySelector('.ll-save-word-title-btn');
            const cancelBtn = block.querySelector('.ll-cancel-word-title-btn');
            const editBtn = block.querySelector('.ll-edit-word-title-btn');

            if (wordInput) {
                wordInput.disabled = !!disabled;
            }
            if (translationInput) {
                translationInput.disabled = !!disabled;
            }
            if (cancelBtn) {
                cancelBtn.disabled = !!disabled;
            }
            if (editBtn) {
                editBtn.disabled = !!disabled;
            }
            if (saveBtn) {
                if (disabled) {
                    if (!saveBtn.dataset.originalText) {
                        saveBtn.dataset.originalText = saveBtn.textContent;
                    }
                    saveBtn.textContent = t('wordSaving', 'Saving...');
                } else if (saveBtn.dataset.originalText) {
                    saveBtn.textContent = saveBtn.dataset.originalText;
                }
                saveBtn.disabled = !!disabled;
            }
        });
    }

    function applyWordDetailsToDom(parentWordId, nextWordText, nextTranslationText, storeInTitle = true) {
        if (!Number.isInteger(parentWordId) || parentWordId <= 0) {
            return;
        }
        const safeWordText = String(nextWordText || '').trim();
        if (!safeWordText) {
            return;
        }
        const safeTranslationText = String(nextTranslationText || '').trim();

        getWordBlocks(parentWordId).forEach(block => {
            block.dataset.wordText = safeWordText;
            block.dataset.translationText = safeTranslationText;
            block.dataset.storeInTitle = storeInTitle ? '1' : '0';

            const titleEls = block.querySelectorAll('.ll-recording-title-text');
            titleEls.forEach(el => {
                el.textContent = safeWordText;
            });

            const translationEls = block.querySelectorAll('.ll-recording-translation-text');
            translationEls.forEach(el => {
                el.textContent = safeTranslationText;
                el.hidden = safeTranslationText === '';
            });

            const wordInput = block.querySelector('.ll-word-title-input');
            if (wordInput) {
                wordInput.value = safeWordText;
            }

            const translationInput = block.querySelector('.ll-word-translation-input');
            if (translationInput) {
                translationInput.value = safeTranslationText;
            }
        });
    }

    function syncWordDetailsAcrossState(parentWordId, nextWordText, nextTranslationText, storeInTitle = true) {
        if (!Number.isInteger(parentWordId) || parentWordId <= 0) {
            return;
        }
        const safeWordText = String(nextWordText || '').trim();
        if (!safeWordText) {
            return;
        }
        const safeTranslationText = String(nextTranslationText || '').trim();

        const updateRecording = recording => {
            if (recording && parseInt(recording.parentWordId, 10) === parentWordId) {
                recording.title = safeWordText;
                recording.wordText = safeWordText;
                recording.translationText = safeTranslationText;
                recording.storeInTitle = !!storeInTitle;
            }
        };

        Object.values(state.queueRecordings).forEach(recordings => {
            if (Array.isArray(recordings)) {
                recordings.forEach(updateRecording);
            }
        });
        Object.values(state.frontendHistory).forEach(history => {
            history.forEach(entry => updateRecording(entry.data.recordings[0]));
        });

        // Legacy/server-rendered fixtures may not share an array with the
        // active tab cache.
        if (!Object.values(state.queueRecordings).includes(state.recordings)) {
            state.recordings.forEach(updateRecording);
        }

        state.reviewData.forEach(data => {
            if (data && data.recording && parseInt(data.recording.parentWordId, 10) === parentWordId) {
                data.recording.title = safeWordText;
                data.recording.wordText = safeWordText;
                data.recording.translationText = safeTranslationText;
                data.recording.storeInTitle = !!storeInTitle;
            }
        });

        const lookahead = state.frontendLookahead;
        if (lookahead) {
            lookahead.request = lookahead.request.then(page => {
                page?.recordings?.forEach(updateRecording);
                return page;
            });
        }
    }

    async function saveWordDetails(parentWordId, wordText, translationText) {
        const response = await fetch(window.llAudioProcessor.ajaxUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: scopedRequestParams({
                action: 'll_audio_processor_update_word_text',
                nonce: window.llAudioProcessor.nonce,
                word_id: parentWordId,
                word_text: wordText,
                translation_text: translationText
            })
        });

        const result = await response.json();
        if (!result.success) {
            const fallback = t('wordSaveFailed', 'Could not update word details.');
            const detail = typeof result.data === 'string'
                ? result.data
                : (result.data && typeof result.data.message === 'string' ? result.data.message : fallback);
            throw new Error(detail || fallback);
        }

        if (!result.data || typeof result.data.wordText !== 'string') {
            return {
                wordText,
                translationText,
                storeInTitle: true
            };
        }

        return result.data;
    }

    async function saveWordDetailsFromBlock(block) {
        if (!block || state.saving) {
            return;
        }

        const parentWordId = parseInt(block.dataset.parentWordId, 10);
        const wordInput = block.querySelector('.ll-word-title-input');
        const translationInput = block.querySelector('.ll-word-translation-input');
        if (!Number.isInteger(parentWordId) || parentWordId <= 0 || !wordInput || !translationInput) {
            return;
        }

        const wordText = wordInput.value.trim();
        const translationText = translationInput.value.trim();
        const storeInTitle = block.dataset.storeInTitle !== '0';

        if (!wordText) {
            alert(t('wordRequired', 'Word cannot be empty.'));
            wordInput.focus();
            return;
        }

        if (!storeInTitle && !translationText) {
            alert(t('translationRequired', 'Translation cannot be empty for this word.'));
            translationInput.focus();
            return;
        }

        if (state.wordSavingWordIds.has(parentWordId)) {
            return;
        }

        state.wordSavingWordIds.add(parentWordId);
        setWordControlsDisabled(parentWordId, true);

        try {
            const payload = await saveWordDetails(parentWordId, wordText, translationText);
            const nextWordText = (payload && typeof payload.wordText === 'string' && payload.wordText.trim() !== '')
                ? payload.wordText.trim()
                : wordText;
            const nextTranslationText = (payload && typeof payload.translationText === 'string')
                ? payload.translationText.trim()
                : translationText;
            const nextStoreInTitle = payload && typeof payload.storeInTitle === 'boolean'
                ? payload.storeInTitle
                : storeInTitle;

            syncWordDetailsAcrossState(parentWordId, nextWordText, nextTranslationText, nextStoreInTitle);
            applyWordDetailsToDom(parentWordId, nextWordText, nextTranslationText, nextStoreInTitle);

            getWordBlocks(parentWordId).forEach(wordBlock => closeWordEditor(wordBlock));
        } catch (error) {
            alert(error && error.message ? error.message : t('wordSaveFailed', 'Could not update word details.'));
        } finally {
            state.wordSavingWordIds.delete(parentWordId);
            setWordControlsDisabled(parentWordId, false);
            if (!block.classList.contains('is-editing')) {
                block.querySelector('.ll-frontend-edit-word')?.focus({ preventScroll: true });
            }
        }
    }

    function init() {
        if (!window.llAudioProcessor) {
            return;
        }
        state.recordings = Array.isArray(window.llAudioProcessor.recordings) ? window.llAudioProcessor.recordings : [];
        state.queueRecordings.queue = state.recordings;
        state.recordingTypes = Array.isArray(window.llAudioProcessor.recordingTypes) ? window.llAudioProcessor.recordingTypes : [];
        state.recordingTypeIcons = (window.llAudioProcessor.recordingTypeIcons && typeof window.llAudioProcessor.recordingTypeIcons === 'object')
            ? window.llAudioProcessor.recordingTypeIcons
            : {};
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (AudioContext) state.audioContext = new AudioContext();
        if (frontendWordsetId) {
            if (!(window.OfflineAudioContext || window.webkitOfflineAudioContext)) state.globalOptions.enableNoise = false;
            initFrontendDialog();
            initFrontendProgress();
        }
        wireExclusivePlayback();
        wireEventListeners();
        initTabs();
        localizeRecordingDates();
        enhanceSplitWordLinks();
        updateSelectedCount();
    }

    function wireExclusivePlayback() {
        const processor = document.querySelector('.ll-audio-processor-wrap');
        let playingAudio;
        processor?.addEventListener('play', (event) => {
            const audio = event.target;
            if (!(audio instanceof HTMLAudioElement) || audio === playingAudio) return;
            playingAudio?.pause();
            playingAudio = audio;
        }, true);
    }

    function initFrontendDialog() {
        const dialog = document.getElementById('ll-audio-processor-dialog');
        if (!dialog) return;
        state.frontendDialog = dialog;
        initFrontendUploadFeedback(dialog);
        const close = dialog.querySelector('[data-ll-audio-processor-close]');
        const openDialog = () => {
            if (dialog.hasAttribute('open')) return;
            if (typeof dialog.showModal === 'function') {
                try {
                    dialog.showModal();
                    return;
                } catch (error) {
                    // Keep the full-screen editor usable without a native modal.
                }
            }
            dialog.setAttribute('open', '');
        };
        close?.addEventListener('click', (event) => {
            if (state.deferring || state.saving || state.deleting || state.wordSavingWordIds.size || !confirmDiscardFrontendReview()) {
                event.preventDefault();
                return;
            }
            // Keep the editor open if the browser's upload warning is canceled.
            if (state.frontendUploads.size) return;
            cancelFrontendQueueEnd();
            resetFrontendReview();
            if (typeof dialog.close === 'function') dialog.close();
            else dialog.removeAttribute('open');
        });
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            close?.click();
        });
        openDialog();
        window.addEventListener('pageshow', (event) => {
            if (!event.persisted || dialog.hasAttribute('open')) return;
            openDialog();
            ensureQueuePageLoaded(state.activeTab);
        });
    }

    function initFrontendProgress() {
        const header = state.frontendDialog?.querySelector('.ll-audio-processor-frontend__header');
        const close = header?.querySelector('[data-ll-audio-processor-close]');
        if (!close) return;

        const wrapper = document.createElement('div');
        wrapper.className = 'll-frontend-queue-progress';
        const bar = document.createElement('progress');
        bar.hidden = true;
        bar.setAttribute('aria-label', t('frontendProgress', 'Progress'));
        const count = document.createElement('span');
        count.className = 'll-frontend-queue-count';
        count.setAttribute('aria-live', 'polite');
        const saving = document.createElement('span');
        saving.id = 'll-frontend-upload-status';
        saving.setAttribute('role', 'status');
        wrapper.append(bar, count, saving);
        close.before(wrapper);

        const pending = Number(state.frontendDialog.dataset.pendingTotal);
        state.frontendProgress = {
            bar,
            count,
            saving,
            totals: { pending: Number.isSafeInteger(pending) && pending >= 0 ? pending : null, reprocess: null },
            loading: false,
            confirmed: { pending: new Set(), reprocess: new Set() }
        };
    }

    async function fetchFrontendProgressCounts() {
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), queueRequestTimeoutMs);
        try {
            const response = await fetch(window.llAudioProcessor.ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: scopedRequestParams({
                    action: 'll_audio_processor_load_queue_counts',
                    nonce: window.llAudioProcessor.nonce
                }),
                signal: controller.signal
            });
            if (!response.ok) return null;
            const payload = await response.json();
            return payload?.success ? payload.data : null;
        } catch (error) {
            // A counts failure does not interrupt queue navigation or editing.
            return null;
        } finally {
            window.clearTimeout(timer);
        }
    }

    async function loadFrontendProgressCounts() {
        const progress = state.frontendProgress;
        if (!progress || progress.loading) return;

        // Reprocess and older or incomplete page responses use the independent count endpoint.
        const valid = count => Number.isSafeInteger(count) && count >= 0;
        progress.loading = true;
        try {
            for (let attempt = 0; attempt < 2; attempt++) {
                const lane = state.activeTab === 'reprocess' ? 'reprocess' : 'pending';
                if (progress.totals[lane] !== null || !state.frontendDialog.hasAttribute('open')) break;
                if (attempt) await new Promise(resolve => window.setTimeout(resolve, 750));
                const alreadyDone = progress.confirmed.pending.size;
                const { queue, duplicates, reprocess } = await fetchFrontendProgressCounts() || {};
                if (progress.totals.pending === null && valid(queue) && valid(duplicates)) {
                    progress.totals.pending = alreadyDone + queue + duplicates;
                }
                if (progress.totals.reprocess === null && valid(reprocess)) {
                    progress.totals.reprocess = reprocess;
                }
                updateFrontendProgress();
            }
        } finally {
            progress.loading = false;
        }
    }

    function confirmFrontendProgress(tab, postId) {
        if (!state.frontendProgress || !Number.isInteger(postId) || postId <= 0) return;
        const lane = tab === 'reprocess' ? 'reprocess' : 'pending';
        state.frontendProgress.confirmed[lane].add(postId);
        updateFrontendProgress();
    }

    function updateFrontendProgress() {
        const progress = state.frontendProgress;
        if (!progress) return;

        const lane = state.activeTab === 'reprocess' ? 'reprocess' : 'pending';
        const confirmed = progress.confirmed[lane].size;
        const initialTotal = progress.totals[lane];
        const total = initialTotal === null ? null : Math.max(initialTotal, confirmed);
        progress.count.textContent = `${confirmed.toLocaleString()}/${total === null ? '…' : total.toLocaleString()}`;
        progress.bar.hidden = !total;
        if (!total) return;

        progress.bar.max = total;
        progress.bar.value = confirmed;
    }

    function getRecordingDateFormatter(includeTimeZoneName = false) {
        if (typeof Intl !== 'object' || typeof Intl.DateTimeFormat !== 'function') {
            return null;
        }

        try {
            return new Intl.DateTimeFormat(undefined, includeTimeZoneName
                ? { dateStyle: 'medium', timeStyle: 'short', timeZoneName: 'short' }
                : { dateStyle: 'medium', timeStyle: 'short' });
        } catch (error) {
            try {
                return new Intl.DateTimeFormat(undefined, includeTimeZoneName
                    ? {
                        year: 'numeric',
                        month: 'short',
                        day: 'numeric',
                        hour: 'numeric',
                        minute: '2-digit',
                        timeZoneName: 'short'
                    }
                    : {
                        year: 'numeric',
                        month: 'short',
                        day: 'numeric',
                        hour: 'numeric',
                        minute: '2-digit'
                    });
            } catch (innerError) {
                return null;
            }
        }
    }

    function formatRecordingDate(timestampMs, includeTimeZoneName = false) {
        if (!Number.isFinite(timestampMs) || timestampMs <= 0) {
            return '';
        }

        const formatter = getRecordingDateFormatter(includeTimeZoneName);
        if (!formatter) {
            return '';
        }

        try {
            return formatter.format(timestampMs);
        } catch (error) {
            return '';
        }
    }

    function formatRelativeRecordingDate(timestampMs) {
        if (
            !Number.isFinite(timestampMs) ||
            timestampMs <= 0 ||
            typeof Intl !== 'object' ||
            typeof Intl.RelativeTimeFormat !== 'function'
        ) {
            return '';
        }

        const deltaSeconds = Math.round((timestampMs - Date.now()) / 1000);
        const absSeconds = Math.abs(deltaSeconds);
        let value = deltaSeconds;
        let unit = 'second';

        if (absSeconds >= 604800) {
            value = Math.round(deltaSeconds / 604800);
            unit = 'week';
        } else if (absSeconds >= 86400) {
            value = Math.round(deltaSeconds / 86400);
            unit = 'day';
        } else if (absSeconds >= 3600) {
            value = Math.round(deltaSeconds / 3600);
            unit = 'hour';
        } else if (absSeconds >= 60) {
            value = Math.round(deltaSeconds / 60);
            unit = 'minute';
        }

        try {
            return new Intl.RelativeTimeFormat(undefined, {
                numeric: 'auto',
                style: 'short'
            }).format(value, unit);
        } catch (error) {
            return '';
        }
    }

    function localizeRecordingDates(scope = document) {
        scope.querySelectorAll('.ll-recording-date[data-upload-timestamp]').forEach((element) => {
            const timestampSeconds = parseInt(element.dataset.uploadTimestamp, 10);
            if (!Number.isInteger(timestampSeconds) || timestampSeconds <= 0) {
                return;
            }

            const timestampMs = timestampSeconds * 1000;
            const localLabel = formatRecordingDate(timestampMs);
            const localTitle = formatRecordingDate(timestampMs, true);
            const relativeLabel = formatRelativeRecordingDate(timestampMs);
            const titleParts = [];

            if (localLabel) {
                element.textContent = localLabel;
            } else if (relativeLabel) {
                element.textContent = relativeLabel;
            }

            if (localTitle) {
                titleParts.push(localTitle);
            } else if (localLabel) {
                titleParts.push(localLabel);
            }

            if (relativeLabel) {
                titleParts.push(relativeLabel);
            }

            if (titleParts.length > 0) {
                const titleText = titleParts.join(' | ');
                element.title = titleText;
                element.setAttribute('aria-label', titleText);
            }
        });
    }

    function getSplitWordLinkTab(link) {
        if (!link) {
            return state.activeTab;
        }

        const list = link.closest('.ll-recordings-list');
        if (list && typeof list.dataset.tab === 'string' && list.dataset.tab !== '') {
            return list.dataset.tab;
        }

        return state.activeTab;
    }

    function enhanceSplitWordLinks(scope = document) {
        scope.querySelectorAll('.ll-split-word-link[data-split-word-url][data-return-base-url]').forEach(link => {
            if (link.dataset.llSplitWordBound === 'true') {
                return;
            }
            link.dataset.llSplitWordBound = 'true';
            link.addEventListener('click', (event) => {
                const review = frontendWordsetId && link.closest('.ll-review-file');
                if (review && (frontendNavigationBlocked() || !confirmDiscardFrontendReview())) {
                    event.preventDefault();
                    return;
                }
                const splitWordUrl = String(link.dataset.splitWordUrl || '').trim();
                const returnBaseUrl = String(link.dataset.returnBaseUrl || '').trim();

                if (!splitWordUrl || !returnBaseUrl) {
                    return;
                }

                try {
                    const tab = getSplitWordLinkTab(link);
                    const item = link.closest('.ll-recording-item');
                    const recordingId = parseInt(review ? review.dataset.postId : item?.dataset.id, 10);
                    const returnUrl = new URL(returnBaseUrl, window.location.origin);
                    const splitUrl = new URL(splitWordUrl, window.location.origin);

                    if (frontendWordsetId) {
                        const current = new URLSearchParams(window.location.search);
                        if (current.get('ll_ap_from') === 'wordset') {
                            returnUrl.searchParams.set('ll_ap_from', 'wordset');
                        }
                        const back = current.get('ll_wordset_back');
                        if (back) returnUrl.searchParams.set('ll_wordset_back', back);
                    }

                    if (tab) {
                        returnUrl.searchParams.set('ll_ap_tab', tab);
                    }

                    if (Number.isInteger(recordingId) && recordingId > 0) {
                        returnUrl.searchParams.set('ll_ap_focus_recording', String(recordingId));
                    }

                    const list = review ? getQueueList(tab) : link.closest('.ll-recordings-list');
                    const queuePage = list ? parseInt(list.dataset.page, 10) : 1;
                    if (Number.isInteger(queuePage) && queuePage > 1) {
                        returnUrl.searchParams.set('ll_ap_page', String(queuePage));
                        const queueCursor = list ? String(list.dataset.cursor || '').trim() : '';
                        if (queueCursor) {
                            returnUrl.searchParams.set('ll_ap_cursor', queueCursor);
                        } else {
                            returnUrl.searchParams.delete('ll_ap_cursor');
                        }
                    } else {
                        returnUrl.searchParams.delete('ll_ap_page');
                        returnUrl.searchParams.delete('ll_ap_cursor');
                    }

                    splitUrl.searchParams.set('ll_return_to', returnUrl.toString());
                    link.href = splitUrl.toString();
                } catch (error) {
                    // Keep the server-rendered href as the fallback navigation target.
                }
            });
        });
    }

    function restoreReturnedRecordingFocus() {
        let url;
        try {
            url = new URL(window.location.href);
        } catch (error) {
            return;
        }

        const focusRecordingId = parseInt(url.searchParams.get('ll_ap_focus_recording'), 10);
        if (!Number.isInteger(focusRecordingId) || focusRecordingId <= 0) {
            return;
        }

        const target = document.querySelector(`.ll-recording-item[data-id="${focusRecordingId}"]`);

        if (!target) {
            return;
        }

        if (window.history && typeof window.history.replaceState === 'function') {
            url.searchParams.delete('ll_ap_focus_recording');
            url.searchParams.delete('ll_ap_page');
            url.searchParams.delete('ll_ap_cursor');
            window.history.replaceState({}, document.title, url.toString());
        }

        if (frontendWordsetId) return;
        window.requestAnimationFrame(() => {
            target.classList.add('is-return-focus');
            target.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });

            window.setTimeout(() => {
                target.classList.remove('is-return-focus');
            }, 3200);
        });
    }

    function initTabs() {
        const tabsWrapper = document.querySelector('.ll-audio-processor-tabs');
        const tabButtons = document.querySelectorAll('.ll-audio-processor-tab');

        if (!tabsWrapper || tabButtons.length === 0) {
            return;
        }

        const initialTab = tabsWrapper.dataset.initialTab || tabButtons[0].dataset.tab || 'queue';
        setActiveTab(initialTab, { skipClear: true });

        tabButtons.forEach(btn => {
            btn.addEventListener('click', () => {
                const tab = btn.dataset.tab;
                if (!tab) {
                    return;
                }
                setActiveTab(tab);
            });
        });

        if (frontendWordsetId) {
            const buttons = Array.from(tabButtons);
            tabsWrapper.addEventListener('keydown', event => {
                const index = buttons.indexOf(event.target);
                if (index < 0 || frontendNavigationBlocked()) return;
                let next;
                switch (event.key) {
                    case 'Home': next = 0; break;
                    case 'End': next = buttons.length - 1; break;
                    case 'ArrowLeft': next = (index + buttons.length - 1) % buttons.length; break;
                    case 'ArrowRight': next = (index + 1) % buttons.length; break;
                    default: return;
                }
                event.preventDefault();
                if (setActiveTab(buttons[next].dataset.tab)) buttons[next].focus();
            });
        }
    }

    function setActiveTab(tab, options = {}) {
        if (!tab || frontendNavigationBlocked()) {
            return false;
        }

        if (tab === state.activeTab) {
            ensureQueuePageLoaded(tab);
            return true;
        }

        if (frontendWordsetId) {
            if (!confirmDiscardFrontendReview()) return false;
            cancelFrontendQueueEnd();
            resetFrontendReview();
            state.frontendDialog.dataset.activeTab = tab;
        }

        state.activeTab = tab;
        state.recordings = Array.isArray(state.queueRecordings[tab]) ? state.queueRecordings[tab] : [];
        updateFrontendProgress();
        loadFrontendProgressCounts();

        document.querySelectorAll('.ll-audio-processor-tab').forEach(btn => {
            const isActive = btn.dataset.tab === tab;
            btn.classList.toggle('is-active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
            if (frontendWordsetId) btn.tabIndex = isActive ? 0 : -1;
        });

        document.querySelectorAll('.ll-recordings-list').forEach(list => {
            const isActive = list.dataset.tab === tab;
            list.classList.toggle('is-active', isActive);
            list.setAttribute('aria-hidden', isActive ? 'false' : 'true');
        });

        state.lastSelectedIndexByTab[tab] = null;

        if (!options.skipClear) {
            clearSelections();
        }

        ensureQueuePageLoaded(tab);
        return true;
    }

    function getQueueList(tab) {
        return document.querySelector(`.ll-recordings-list[data-tab="${tab}"]`);
    }

    function getQueueEmptyMessage(tab) {
        if (tab === 'duplicates') {
            return t('duplicatesEmpty', 'No duplicates found.');
        }
        if (tab === 'reprocess') {
            return t('reprocessEmpty', 'No recordings with preserved original audio are ready to reprocess.');
        }
        return t('queueEmpty', 'No unique recordings in the queue. Check the duplicates tab for additional recordings.');
    }

    function setQueueStatus(list, message, mode = '') {
        const status = list ? list.querySelector('.ll-queue-status') : null;
        if (!status) {
            return;
        }

        const text = status.querySelector('.ll-queue-status-text');
        const retry = status.querySelector('.ll-queue-retry');
        status.hidden = mode === 'ready';
        status.classList.toggle('is-loading', mode === 'loading');
        status.classList.toggle('is-error', mode === 'error');
        status.classList.toggle('is-empty', mode === 'empty');
        status.classList.toggle('is-moving-to-duplicates', mode === 'duplicates');
        if (text) {
            text.textContent = message;
        }
        if (retry) {
            retry.hidden = mode !== 'error';
        }
    }

    function cancelFrontendQueueEnd() {
        const end = state.frontendQueueEnd;
        if (!end) return;
        state.frontendQueueEnd = null;
        window.clearTimeout(end.timer);
        setQueueStatus(end.list, getQueueEmptyMessage('queue'), 'empty');
    }

    function hasPendingQueueUploads() {
        return [...state.frontendUploads.values()].some(upload => upload.tab === 'queue');
    }

    async function continueFrontendQueue() {
        const end = state.frontendQueueEnd;
        if (!end || end.checking || hasPendingQueueUploads()) return;
        end.checking = true;

        // An exhausted cursor can still have earlier takes passed over with Next.
        // A final save can also change which take counts as a duplicate.
        if (end.recheck) {
            loadQueuePage('queue', 1, { resumePage: Number(end.list.dataset.page) });
            return;
        }

        setQueueStatus(end.list, t('queueLoading', 'Loading recordings...'));
        const duplicates = await loadQueuePage('duplicates');
        if (state.frontendQueueEnd !== end) return;
        if (!duplicates) {
            end.checking = false;
            setQueueStatus(end.list, t('queueLoadFailed', 'Could not load recordings. Please try again.'), 'error');
            return;
        }
        if (!duplicates.recordings?.length) {
            state.frontendQueueEnd = null;
            setQueueStatus(end.list, t('frontendQueueComplete', 'No recordings left to process.'), 'empty');
            return;
        }

        setQueueStatus(end.list, t('movingToDuplicates', 'Moving on to duplicates…'), 'duplicates');
        end.timer = window.setTimeout(() => {
            if (state.frontendQueueEnd === end && state.frontendDialog.hasAttribute('open')) {
                setActiveTab('duplicates');
            }
        }, 1000);
    }

    function ensureQueuePageLoaded(tab) {
        const list = getQueueList(tab);
        if (!list) {
            return;
        }

        if (frontendWordsetId && list.dataset.loading === 'true') {
            showFrontendLoading(list);
            return;
        }

        // Support fixture/legacy markup that already contains server-rendered cards.
        if (!list.querySelector('.ll-queue-items')) {
            wireRecordingCheckboxes(list);
            restoreReturnedRecordingFocus();
            return;
        }

        const current = state.queueRecordings[tab][0];
        const pendingRecording = frontendWordsetId && !current?.approval && state.frontendUploads.has(Number(current?.id));
        if ((list.dataset.loaded !== 'true' || pendingRecording) && list.dataset.loading !== 'true') {
            loadQueuePage(tab, parseInt(list.dataset.page || '1', 10) || 1);
        } else if (frontendWordsetId && list.dataset.loaded === 'true' && state.reviewData.size === 0) {
            openFrontendRecording(tab);
        }
    }

    async function fetchProcessorQueuePage(tab, page, cursor) {
        const controller = frontendWordsetId ? new AbortController() : null;
        const timeout = controller && window.setTimeout(() => controller.abort(), queueRequestTimeoutMs);
        try {
            const response = await fetch(window.llAudioProcessor.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: scopedRequestParams({
                    action: 'll_audio_processor_load_queue_page',
                    nonce: window.llAudioProcessor.nonce,
                    tab,
                    page: String(page),
                    cursor
                }),
                signal: controller?.signal
            });
            const payload = await response.json();
            if (!response.ok || !payload?.success || !payload.data) {
                throw new Error('queue_load_failed');
            }
            return payload.data;
        } finally {
            if (timeout) window.clearTimeout(timeout);
        }
    }

    function prefetchFrontendPage(tab, page, cursor) {
        if (!cursor || state.activeTab !== tab || state.frontendHistory[tab].has(page)) return;
        const current = state.frontendLookahead;
        if (current?.tab === tab && current.page === page && current.cursor === cursor) return;

        const lookahead = { tab, page, cursor, originalBuffer: null };
        state.frontendLookahead = lookahead;
        lookahead.request = fetchProcessorQueuePage(tab, page, cursor).then(data => {
            const recording = data.recordings?.[0];
            if (state.frontendLookahead === lookahead && recording?.audioUrl &&
                !state.frontendUploads.has(Number(recording.id))) {
                lookahead.originalBuffer = decodeAudioFile(recording.audioUrl).catch(() => null);
                if (recording.imageUrl) {
                    lookahead.image = new Image();
                    lookahead.image.src = recording.imageUrl;
                }
            }
            return data;
        }).catch(() => null);
    }

    async function loadAvailableFrontendPage(tab, page, cursor) {
        const pending = new Set(state.frontendUploads.keys());
        const skipped = new Set();
        while (true) {
            const lookahead = state.frontendLookahead;
            const hasLookahead = lookahead?.tab === tab && lookahead.page === page && lookahead.cursor === cursor;
            const prefetched = hasLookahead ? await lookahead.request : null;
            if (hasLookahead && state.frontendLookahead === lookahead) state.frontendLookahead = null;
            const data = prefetched || await fetchProcessorQueuePage(tab, page, cursor);
            const id = Number(data.recordings?.[0]?.id);
            if (!pending.has(id) && !state.frontendUploads.has(id)) {
                return { data, cursor, originalBuffer: prefetched ? lookahead.originalBuffer : null };
            }
            // Continue by signed cursor, since a save can remove rows at any time.
            if (!data.hasMore || !data.nextCursor || skipped.has(id)) {
                return { data: { ...data, recordings: [], html: '', hasMore: false, nextCursor: '' }, cursor };
            }
            skipped.add(id);
            cursor = data.nextCursor;
            page = (parseInt(data.page, 10) || page) + 1;
        }
    }

    async function loadQueuePage(tab, requestedPage = 1, options = {}) {
        const list = getQueueList(tab);
        if (!list || list.dataset.loading === 'true') {
            return;
        }

        const items = list.querySelector('.ll-queue-items');
        const pagination = list.querySelector('.ll-queue-pagination');
        if (!items) {
            return;
        }

        const page = Math.max(1, parseInt(requestedPage, 10) || 1);
        const pendingApproval = frontendWordsetId && tab === 'queue' && hasPendingQueueUploads();
        const cursorMap = state.queueCursors[tab] instanceof Map
            ? state.queueCursors[tab]
            : new Map([[1, '']]);
        state.queueCursors[tab] = cursorMap;
        const currentDatasetPage = Math.max(1, parseInt(list.dataset.page || '1', 10) || 1);
        if (currentDatasetPage > 1 && !cursorMap.has(currentDatasetPage)) {
            cursorMap.set(currentDatasetPage, String(list.dataset.cursor || '').trim());
        }
        let requestCursor = page <= 1
            ? ''
            : (
                typeof options.cursor === 'string'
                    ? options.cursor
                    : String(cursorMap.get(page) || '').trim()
            );
        list.dataset.loading = 'true';
        list.dataset.loaded = 'false';
        if (frontendWordsetId) {
            if (tab === 'queue') cancelFrontendQueueEnd();
            list.dataset.page = String(page);
            list.dataset.cursor = requestCursor;
            showFrontendLoading(list);
        }
        clearSelections();
        items.innerHTML = '';
        items.setAttribute('aria-busy', 'true');
        if (pagination && !frontendWordsetId) {
            pagination.hidden = true;
        }
        setQueueStatus(list, t('queueLoading', 'Loading recordings...'), 'loading');

        try {
            const visited = frontendWordsetId && options.visit && state.frontendHistory[tab].get(page);
            const { data, cursor, originalBuffer } = visited || (frontendWordsetId
                ? await loadAvailableFrontendPage(tab, page, requestCursor)
                : { data: await fetchProcessorQueuePage(tab, page, requestCursor), cursor: requestCursor });
            requestCursor = cursor;
            const recordings = Array.isArray(data.recordings) ? data.recordings : [];
            state.queueRecordings[tab] = recordings;
            if (state.activeTab === tab) {
                state.recordings = recordings;
            }

            items.innerHTML = typeof data.html === 'string' ? data.html : '';
            // The server checks the last cursor again for new work. Give the
            // result its own slot so Previous can still reach the last approval.
            const serverPage = Math.max(1, parseInt(data.page, 10) || page);
            const currentPage = options.resumePage || (options.afterLast ? page + 1 : serverPage);
            list.dataset.page = String(currentPage);
            list.dataset.cursor = requestCursor;
            list.dataset.loaded = 'true';
            const hasMore = data.hasMore === true || (!!visited && state.frontendHistory[tab].has(currentPage + 1));
            const nextCursor = typeof data.nextCursor === 'string' ? data.nextCursor.trim() : '';
            cursorMap.set(currentPage, requestCursor);
            if (hasMore && nextCursor) {
                cursorMap.set(currentPage + 1, nextCursor);
            } else {
                cursorMap.delete(currentPage + 1);
            }
            updateQueuePagination(list, currentPage, hasMore);
            if (frontendWordsetId) {
                list.dataset.hasMore = hasMore ? 'true' : 'false';
                const recording = recordings[0];
                if (recording) {
                    state.frontendHistory[tab].set(currentPage, { data: { ...data, page: currentPage }, cursor: requestCursor });
                    addFrontendQueueActions(items, recording);
                }
            }

            const tabsWrapper = document.querySelector('.ll-audio-processor-tabs');
            const shouldFindFirstWorkTab = !options.skipAutoSelect
                && tab === 'queue'
                && serverPage === 1
                && recordings.length === 0
                && tabsWrapper?.dataset.autoSelectWork === 'true';
            const checkDuplicates = frontendWordsetId && tab === 'queue' && !recordings.length &&
                state.activeTab === tab && state.frontendDialog.hasAttribute('open') &&
                (shouldFindFirstWorkTab || options.afterReview || options.resumePage);
            if (checkDuplicates) {
                tabsWrapper.dataset.autoSelectWork = 'false';
                state.frontendQueueEnd = { list, recheck: !options.resumePage && (serverPage > 1 || pendingApproval) };
                setQueueStatus(list, '', 'ready');
            } else if (recordings.length === 0) {
                setQueueStatus(list, getQueueEmptyMessage(tab), 'empty');
            } else {
                setQueueStatus(list, '', 'ready');
            }

            localizeRecordingDates(items);
            enhanceSplitWordLinks(items);
            wireRecordingCheckboxes(items);
            if (frontendWordsetId && tab === state.activeTab && recordings.length > 0) {
                restoreReturnedRecordingFocus();
                openFrontendRecording(tab, originalBuffer);
                if (hasMore) prefetchFrontendPage(tab, currentPage + 1, nextCursor);
            } else if (frontendWordsetId && options.focus && state.activeTab === tab) {
                const focusTarget = list.querySelector('.ll-queue-page-previous:not(:disabled)');
                focusTarget?.focus();
            } else {
                restoreReturnedRecordingFocus();
            }

            if (!frontendWordsetId && shouldFindFirstWorkTab) {
                tabsWrapper.dataset.autoSelectWork = 'false';
                for (const candidateTab of ['duplicates', 'reprocess']) {
                    const candidateData = await loadQueuePage(candidateTab, 1, { skipAutoSelect: true });
                    if (
                        candidateData
                        && Array.isArray(candidateData.recordings)
                        && candidateData.recordings.length > 0
                        && state.activeTab === 'queue'
                    ) {
                        setActiveTab(candidateTab);
                        break;
                    }
                }
            }

            return data;
        } catch (error) {
            if (pagination) pagination.hidden = true;
            setQueueStatus(list, t('queueLoadFailed', 'Could not load recordings. Please try again.'), 'error');
            return null;
        } finally {
            list.dataset.loading = 'false';
            items.removeAttribute('aria-busy');
            if (frontendWordsetId && tab === state.activeTab && !state.processing && !state.reviewData.size) {
                resetFrontendReview();
                if (tab === 'queue') continueFrontendQueue();
            }
        }
    }

    function updateQueuePagination(list, page, hasMore, loading = false) {
        const pagination = list.querySelector('.ll-queue-pagination');
        if (!pagination) return;
        const previous = pagination.querySelector('.ll-queue-page-previous');
        const next = pagination.querySelector('.ll-queue-page-next');
        const label = pagination.querySelector('.ll-queue-page-label');
        if (previous) previous.disabled = loading || page <= 1;
        if (next) next.disabled = loading || !hasMore;
        const text = formatText(t('queuePageTemplate', 'Page %d'), [page]);
        if (label && label.textContent !== text) label.textContent = text;
        pagination.hidden = page <= 1 && !hasMore;
    }

    function frontendNavigationBlocked() {
        return frontendWordsetId && (state.processing || state.saving || state.deleting || state.wordSavingWordIds.size > 0);
    }

    function addFrontendQueueActions(items, recording) {
        const item = items.querySelector('.ll-recording-item');
        if (!item) return;

        const checkbox = item.querySelector('.ll-recording-checkbox');
        if (checkbox) checkbox.hidden = true;
        const actions = document.createElement('div');
        actions.className = 'll-frontend-queue-actions';
        const process = document.createElement('button');
        process.className = 'button ll-btn-save-all ll-frontend-process-recording';
        process.type = 'button';
        process.textContent = t('queueRetry', 'Retry');
        process.addEventListener('click', () => processFrontendRecording(recording, process));

        const remove = document.createElement('button');
        remove.className = 'button ll-delete-recording';
        remove.type = 'button';
        remove.dataset.postId = recording.id;
        remove.innerHTML = `<span class="ll-btn-label">${escapeHtml(t('deleteRecordingButton', 'Delete'))}</span>`;
        actions.append(process, remove);
        item.append(actions);
    }

    function openFrontendRecording(tab, originalBuffer = null) {
        if (state.activeTab !== tab || frontendNavigationBlocked()) return;
        const list = getQueueList(tab);
        const recording = state.queueRecordings[tab][0];
        if (!recording) return;
        const retryButton = list?.querySelector('.ll-frontend-process-recording');
        processFrontendRecording(recording, retryButton, originalBuffer);
    }

    function frontendTrimMinGap(length, sampleRate) {
        return Math.min(length, Math.max(1, Math.round(sampleRate * 0.02)));
    }

    function frontendReviewTrim(trim, { length, sampleRate }) {
        if (!trim) return null;
        const { startMs, endMs, durationMs } = trim;
        if (![startMs, endMs, durationMs].every(Number.isSafeInteger) ||
            startMs < 0 || endMs <= startMs || endMs > durationMs) return null;

        // Allow for millisecond rounding and small decoder padding differences.
        const toleranceMs = Math.max(1, Math.min(50, durationMs * 0.02));
        if (Math.abs(length * 1000 / sampleRate - durationMs) > toleranceMs) return null;

        const start = Math.round(startMs * sampleRate / 1000);
        const end = Math.min(length, Math.round(endMs * sampleRate / 1000));
        return end - start >= frontendTrimMinGap(length, sampleRate) ? { start, end } : null;
    }

    async function processFrontendRecording(recording, button, preloadedBuffer = null) {
        const dialogClosed = () => state.frontendDialog && !state.frontendDialog.hasAttribute('open');
        if (frontendNavigationBlocked() || dialogClosed()) return;
        const approval = recording.approval;
        if (!approval && state.frontendUploads.has(Number(recording.id))) return;
        const activeList = getQueueList(state.activeTab);
        const items = activeList?.querySelector('.ll-queue-items');
        const status = document.querySelector('#ll-processor-status');
        const statusText = status?.querySelector('.ll-status-text');
        const options = { ...(approval?.options || state.globalOptions) };

        showFrontendLoading(activeList);
        setProcessingState(true);
        if (button) button.disabled = true;
        if (items) items.hidden = true;
        activeList?.setAttribute('aria-busy', 'true');
        activeList?.querySelector('audio')?.pause();
        try {
            const originalBuffer = (preloadedBuffer && await preloadedBuffer) || await decodeAudioFile(recording.audioUrl);
            if (dialogClosed()) return;
            const reviewTrim = approval && approval.length === originalBuffer.length && approval.sampleRate === originalBuffer.sampleRate
                ? { start: approval.trimStart, end: approval.trimEnd }
                : frontendReviewTrim(recording.reviewTrim, originalBuffer);
            const { start, end } = reviewTrim || (options.enableTrim ? detectSilenceBoundaries(originalBuffer) : {
                start: 0,
                end: originalBuffer.length
            });
            const data = createReviewData(recording, {
                originalBuffer,
                processedBuffer: options.enableTrim ? trimSilence(originalBuffer, start, end) : originalBuffer,
                manualBoundaries: !!reviewTrim,
                trimStart: start,
                trimEnd: end
            }, options);
            state.reviewData.set(recording.id, data);
            if (status) status.style.display = 'none';
            showReviewInterface();
        } catch (error) {
            resetFrontendReview();
            console.error(`Failed to process ${recording.title}:`, error);
            if (statusText) statusText.textContent = t('frontendProcessFailed', 'Could not prepare this recording.');
            if (status) status.classList.add('is-error');
            if (status) status.style.display = 'block';
        } finally {
            activeList?.removeAttribute('aria-busy');
            if (activeList) updateQueuePagination(activeList, Number(activeList.dataset.page), activeList.dataset.hasMore === 'true');
            if (button) button.disabled = false;
            setProcessingState(false);
            updateReviewSaveButton();
        }
        if (!state.reviewData.size) button?.focus({ preventScroll: true });
    }

    function createReviewData(recording, processed, options) {
        return {
            ...processed,
            recording,
            options,
            selectedRecordingType: recording.recordingType || ''
        };
    }

    function clearSelections() {
        document.querySelectorAll('.ll-recording-checkbox').forEach(cb => {
            cb.checked = false;
        });
        state.selected.clear();
        updateSelectedCount();
    }

    function getActiveCheckboxes() {
        const list = document.querySelector(`.ll-recordings-list[data-tab="${state.activeTab}"]`);
        if (!list) {
            return [];
        }
        return Array.from(list.querySelectorAll('.ll-recording-checkbox'));
    }

    function wireRecordingCheckboxes(scope = document) {
        scope.querySelectorAll('.ll-recording-checkbox').forEach(cb => {
            if (cb.dataset.llSelectionBound === 'true') {
                return;
            }
            cb.dataset.llSelectionBound = 'true';

            cb.addEventListener('change', (e) => {
                const id = parseInt(e.target.value, 10);
                if (e.target.checked) {
                    state.selected.add(id);
                } else {
                    state.selected.delete(id);
                }
                updateSelectedCount();
            });

            cb.addEventListener('click', (e) => {
                const list = e.currentTarget.closest('.ll-recordings-list');
                const tab = list && list.dataset.tab ? list.dataset.tab : state.activeTab;
                const cbArray = list ? Array.from(list.querySelectorAll('.ll-recording-checkbox')) : [];
                const currentIndex = cbArray.indexOf(e.currentTarget);
                const lastIndex = Number.isInteger(state.lastSelectedIndexByTab[tab])
                    ? state.lastSelectedIndexByTab[tab]
                    : null;

                if (e.shiftKey && lastIndex !== null && lastIndex !== -1) {
                    const start = Math.min(lastIndex, currentIndex);
                    const end = Math.max(lastIndex, currentIndex);
                    const shouldCheck = e.currentTarget.checked;

                    for (let i = start; i <= end; i++) {
                        const targetCb = cbArray[i];
                        if (!targetCb) continue;

                        targetCb.checked = shouldCheck;
                        const id = parseInt(targetCb.value, 10);
                        if (shouldCheck) {
                            state.selected.add(id);
                        } else {
                            state.selected.delete(id);
                        }
                    }

                    updateSelectedCount();
                }

                state.lastSelectedIndexByTab[tab] = currentIndex;
            });
        });
    }

    function wireEventListeners() {
        const selectAll = document.getElementById('ll-select-all');
        const deselectAll = document.getElementById('ll-deselect-all');
        const processBtn = document.getElementById('ll-process-selected');
        const deleteBtn = document.getElementById('ll-delete-selected');

        const enableTrim = document.getElementById('ll-enable-trim');
        const enableNoise = document.getElementById('ll-enable-noise');
        const enableLoudness = document.getElementById('ll-enable-loudness');

        if (frontendWordsetId) {
            document.addEventListener('play', event => {
                const processor = event.target.closest?.('.ll-audio-processor-frontend');
                processor?.querySelectorAll('audio').forEach(audio => {
                    if (audio !== event.target) audio.pause();
                });
            }, true);
        }

        if (enableTrim) {
            if (frontendWordsetId) state.globalOptions.enableTrim = enableTrim.checked;
            enableTrim.addEventListener('change', (e) => {
                state.globalOptions.enableTrim = e.target.checked;
            });
        }
        if (enableNoise) {
            if (frontendWordsetId) {
                if (!(window.OfflineAudioContext || window.webkitOfflineAudioContext)) {
                    enableNoise.checked = false;
                    enableNoise.disabled = true;
                }
                state.globalOptions.enableNoise = enableNoise.checked;
            }
            enableNoise.addEventListener('change', (e) => {
                state.globalOptions.enableNoise = e.target.checked;
            });
        }
        if (enableLoudness) {
            if (frontendWordsetId) state.globalOptions.enableLoudness = enableLoudness.checked;
            enableLoudness.addEventListener('change', (e) => {
                state.globalOptions.enableLoudness = e.target.checked;
            });
        }

        if (selectAll) {
            selectAll.addEventListener('click', () => {
                const activeCheckboxes = getActiveCheckboxes();
                activeCheckboxes.forEach(cb => {
                    cb.checked = true;
                    state.selected.add(parseInt(cb.value));
                });
                updateSelectedCount();
            });
        }

        if (deselectAll) {
            deselectAll.addEventListener('click', () => {
                const activeCheckboxes = getActiveCheckboxes();
                activeCheckboxes.forEach(cb => {
                    cb.checked = false;
                    state.selected.delete(parseInt(cb.value));
                });
                updateSelectedCount();
            });
        }

        wireRecordingCheckboxes();

        if (processBtn) {
            processBtn.addEventListener('click', processSelectedRecordings);
        }

        if (deleteBtn) {
            deleteBtn.addEventListener('click', deleteSelectedRecordings);
        }

        document.addEventListener('click', (e) => {
            const queueList = e.target.closest ? e.target.closest('.ll-recordings-list') : null;
            if (frontendWordsetId && queueList && e.target.closest('.ll-queue-pagination, .ll-queue-retry')) {
                if (!e.target.closest('button:enabled') || frontendNavigationBlocked() || !confirmDiscardFrontendReview()) return;
                resetFrontendReview();
            }
            if (e.target.closest && e.target.closest('.ll-queue-retry')) {
                if (state.frontendQueueEnd?.list === queueList) {
                    continueFrontendQueue();
                } else if (queueList) {
                    loadQueuePage(queueList.dataset.tab || state.activeTab, parseInt(queueList.dataset.page || '1', 10) || 1, { afterReview: true });
                }
            } else if (e.target.closest && e.target.closest('.ll-queue-page-previous')) {
                if (queueList) {
                    const tab = queueList.dataset.tab || state.activeTab;
                    const page = Math.max(1, (parseInt(queueList.dataset.page || '1', 10) || 1) - 1);
                    const knownPage = !frontendWordsetId || state.frontendHistory[tab].has(page) || state.queueCursors[tab]?.has(page);
                    loadQueuePage(tab, knownPage ? page : 1, { focus: !!frontendWordsetId, visit: true });
                }
            } else if (e.target.closest && e.target.closest('.ll-queue-page-next')) {
                if (queueList) {
                    const page = (parseInt(queueList.dataset.page || '1', 10) || 1) + 1;
                    loadQueuePage(queueList.dataset.tab || state.activeTab, page, { focus: !!frontendWordsetId, visit: true });
                }
            } else if (e.target.closest('#ll-save-all')) {
                if (frontendWordsetId) saveFrontendRecording();
                else saveAllProcessedAudio();
            } else if (e.target.id === 'll-cancel-review') {
                if (frontendWordsetId) leaveFrontendReview();
                else cancelReview();
            } else if (e.target.id === 'll-delete-all-review') {
                deleteAllReviewRecordings();
            } else if (e.target.classList.contains('ll-remove-review-btn') || e.target.closest('.ll-remove-review-btn')) {
                const btn = e.target.classList.contains('ll-remove-review-btn') ? e.target : e.target.closest('.ll-remove-review-btn');
                const postId = parseInt(btn.dataset.postId);
                if (frontendWordsetId) deferFrontendRecording(postId);
                else removeReviewRecording(postId);
            } else if (e.target.classList.contains('ll-delete-review-btn') || e.target.closest('.ll-delete-review-btn')) {
                const btn = e.target.classList.contains('ll-delete-review-btn') ? e.target : e.target.closest('.ll-delete-review-btn');
                const postId = parseInt(btn.dataset.postId);
                deleteReviewRecording(postId);
            } else if (e.target.classList.contains('ll-delete-recording') || e.target.closest('.ll-delete-recording')) {
                const btn = e.target.classList.contains('ll-delete-recording') ? e.target : e.target.closest('.ll-delete-recording');
                const postId = parseInt(btn.dataset.postId || btn.dataset.id);
                deleteRecording(postId, btn);
            } else if (e.target.classList.contains('ll-edit-word-title-btn') || e.target.closest('.ll-edit-word-title-btn')) {
                const btn = e.target.classList.contains('ll-edit-word-title-btn') ? e.target : e.target.closest('.ll-edit-word-title-btn');
                const block = btn.closest('.ll-word-title-block');
                const focusTranslation = !!e.target.closest('.ll-frontend-edit-word .ll-recording-translation-text');
                openWordEditor(block, focusTranslation);
            } else if (e.target.classList.contains('ll-cancel-word-title-btn') || e.target.closest('.ll-cancel-word-title-btn')) {
                const btn = e.target.classList.contains('ll-cancel-word-title-btn') ? e.target : e.target.closest('.ll-cancel-word-title-btn');
                const block = btn.closest('.ll-word-title-block');
                closeWordEditor(block, true);
            } else if (e.target.classList.contains('ll-save-word-title-btn') || e.target.closest('.ll-save-word-title-btn')) {
                const btn = e.target.classList.contains('ll-save-word-title-btn') ? e.target : e.target.closest('.ll-save-word-title-btn');
                const block = btn.closest('.ll-word-title-block');
                saveWordDetailsFromBlock(block);
            }
        });

        document.addEventListener('change', (e) => {
            if (e.target.classList.contains('ll-file-trim') ||
                e.target.classList.contains('ll-file-noise') ||
                e.target.classList.contains('ll-file-loudness')) {
                const container = e.target.closest('.ll-review-file');
                if (container) {
                    const postId = parseInt(container.dataset.postId);
                    const data = state.reviewData.get(postId);
                    if (data) {
                        if (frontendWordsetId) data.frontendDirty = true;
                        updateProcessedAudio(postId, data);
                    }
                }
            } else if (e.target.classList.contains('ll-recording-type-select')) {
                const postId = parseInt(e.target.dataset.postId);
                const data = state.reviewData.get(postId);
                if (data) {
                    data.selectedRecordingType = e.target.value;
                    if (frontendWordsetId) data.frontendDirty = true;
                }
            }
        });

        document.addEventListener('keydown', (e) => {
            if (!e.target || !e.target.classList) {
                return;
            }

            if (!e.target.classList.contains('ll-word-title-input') && !e.target.classList.contains('ll-word-translation-input')) {
                return;
            }

            if (e.key === 'Enter') {
                e.preventDefault();
                const block = e.target.closest('.ll-word-title-block');
                saveWordDetailsFromBlock(block);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                const block = e.target.closest('.ll-word-title-block');
                closeWordEditor(block, true);
            }
        });
    }

    function updateSelectedCount() {
        const countEl = document.getElementById('ll-selected-count');
        const processBtn = document.getElementById('ll-process-selected');
        const deleteBtn = document.getElementById('ll-delete-selected');
        const deleteCountEl = document.getElementById('ll-delete-selected-count');
        const isBusy = state.processing || state.deleting || state.saving;
        if (countEl) {
            countEl.textContent = state.selected.size;
        }
        if (deleteCountEl) {
            deleteCountEl.textContent = state.selected.size;
        }
        if (processBtn) {
            processBtn.disabled = state.selected.size === 0 || isBusy;
        }
        if (deleteBtn) {
            deleteBtn.disabled = state.selected.size === 0 || isBusy;
        }
    }

    async function processSelectedRecordings() {
        if (state.processing || state.deleting || state.saving || state.selected.size === 0) return;

        document.querySelectorAll('.ll-recordings-list audio').forEach(audio => {
            if (!audio.paused) audio.pause();
        });
        setProcessingState(true);
        const processBtn = document.getElementById('ll-process-selected');
        const statusDiv = document.getElementById('ll-processor-status');
        const progressBar = statusDiv.querySelector('.ll-progress-fill');
        const statusText = statusDiv.querySelector('.ll-status-text');

        if (processBtn) processBtn.disabled = true;
        if (statusDiv) statusDiv.style.display = 'block';

        const selectedRecordings = state.recordings.filter(r => state.selected.has(r.id));
        let completed = 0;
        let failed = 0;

        for (const recording of selectedRecordings) {
            try {
                if (statusText) {
                    statusText.textContent = formatText(
                        t('processingStatusTemplate', 'Processing: %1$s (%2$d/%3$d)'),
                        [recording.title, completed + 1, selectedRecordings.length]
                    );
                }

                const processedData = await processAudioFile(recording.audioUrl, state.globalOptions);

                state.reviewData.set(recording.id, createReviewData(recording, processedData, { ...state.globalOptions }));

                completed++;
                if (progressBar) {
                    progressBar.style.width = `${(completed / selectedRecordings.length) * 100}%`;
                }
            } catch (error) {
                failed++;
                console.error(`Failed to process ${recording.title}:`, error);
                if (statusText) {
                    statusText.textContent = error && error.code === 'audio_processing_timeout'
                        ? formatText(
                            t('processingTimeoutTemplate', 'Processing %s took too long. It was skipped; select it and try again.'),
                            [recording.title]
                        )
                        : formatText(
                            t('processingErrorTemplate', 'Error processing %1$s: %2$s'),
                            [recording.title, error && error.message ? error.message : '']
                        );
                }
                await new Promise(resolve => setTimeout(resolve, 2000));
            }
        }

        if (statusText) {
            statusText.textContent = completed === 0
                ? t('processingNoneCompleted', 'No recordings were processed. The skipped recordings remain selected; try again.')
                : failed > 0
                ? formatText(
                    t('processingPartialTemplate', 'Processed %1$d recording(s); skipped %2$d. Review the completed recordings, then retry the skipped items.'),
                    [completed, failed]
                )
                : t('processingComplete', 'Processing complete! Review the results below.');
        }

        if (completed === 0) {
            setProcessingState(false);
            return;
        }

        setTimeout(() => {
            if (statusDiv) statusDiv.style.display = 'none';
            try {
                showReviewInterface();
            } finally {
                setProcessingState(false);
            }
        }, 1500);
    }

    async function decodeAudioFile(url) {
        if (!state.audioContext) throw new Error('audio_processing_unavailable');
        const controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;
        let timeoutId = 0;
        let timedOut = false;
        const work = fetch(url, {
            signal: controller ? controller.signal : undefined
        }).then(response => {
            if (!response || response.ok === false) {
                throw new Error('audio_processing_fetch_failed');
            }
            return response.arrayBuffer();
        }).then(arrayBuffer => state.audioContext.decodeAudioData(arrayBuffer.slice(0)));
        const deadline = new Promise((resolve, reject) => {
            timeoutId = window.setTimeout(() => {
                timedOut = true;
                if (controller) {
                    controller.abort();
                }
                reject(new Error('audio_processing_timeout'));
            }, processRequestTimeoutMs);
        });
        try {
            return await Promise.race([work, deadline]);
        } catch (error) {
            if (timedOut) {
                const timeoutError = new Error('audio_processing_timeout');
                timeoutError.code = 'audio_processing_timeout';
                throw timeoutError;
            }
            throw error;
        } finally {
            window.clearTimeout(timeoutId);
        }
    }

    async function processAudioFile(url, options) {
        const originalBuffer = await decodeAudioFile(url);
        let processedBuffer = originalBuffer;
        let trimStart = 0;
        let trimEnd = originalBuffer.length;

        if (options.enableTrim) {
            const trimResult = detectSilenceBoundaries(originalBuffer);
            trimStart = trimResult.start;
            trimEnd = trimResult.end;
            processedBuffer = trimSilence(originalBuffer, trimStart, trimEnd);
        }

        if (options.enableNoise) {
            processedBuffer = await reduceNoise(processedBuffer);
        }

        if (options.enableLoudness) {
            processedBuffer = await normalizeLoudness(processedBuffer);
        }

        return {
            originalBuffer,
            processedBuffer,
            trimStart,
            trimEnd
        };
    }

    function detectSilenceBoundaries(audioBuffer) {
        const channelData = audioBuffer.getChannelData(0);
        const sampleRate = audioBuffer.sampleRate;
        const threshold = 0.02;
        const windowSize = Math.floor(0.01 * sampleRate);

        let startIndex = 0;
        for (let i = 0; i < channelData.length - windowSize; i++) {
            let sum = 0;
            for (let j = 0; j < windowSize; j++) {
                sum += Math.abs(channelData[i + j]);
            }
            const average = sum / windowSize;
            if (average > threshold) {
                startIndex = Math.max(0, i - Math.floor(0.1 * sampleRate));
                break;
            }
        }

        let endIndex = channelData.length;
        for (let i = channelData.length - windowSize; i >= 0; i--) {
            let sum = 0;
            for (let j = 0; j < windowSize; j++) {
                sum += Math.abs(channelData[i + j]);
            }
            const average = sum / windowSize;
            if (average > threshold) {
                endIndex = Math.min(channelData.length, i + windowSize + Math.floor(0.3 * sampleRate));
                break;
            }
        }

        return { start: startIndex, end: endIndex };
    }

    function trimSilence(audioBuffer, startIndex, endIndex) {
        if (endIndex <= startIndex) {
            return audioBuffer;
        }

        const trimmedLength = endIndex - startIndex;
        const trimmedBuffer = state.audioContext.createBuffer(
            audioBuffer.numberOfChannels,
            trimmedLength,
            audioBuffer.sampleRate
        );

        for (let channel = 0; channel < audioBuffer.numberOfChannels; channel++) {
            const sourceData = audioBuffer.getChannelData(channel);
            const targetData = trimmedBuffer.getChannelData(channel);
            for (let i = 0; i < trimmedLength; i++) {
                targetData[i] = sourceData[startIndex + i];
            }
        }

        return trimmedBuffer;
    }

    async function reduceNoise(audioBuffer) {
        const OfflineAudioContext = window.OfflineAudioContext || window.webkitOfflineAudioContext;
        const offlineContext = new OfflineAudioContext(
            audioBuffer.numberOfChannels,
            audioBuffer.length,
            audioBuffer.sampleRate
        );

        const source = offlineContext.createBufferSource();
        source.buffer = audioBuffer;

        const highpass = offlineContext.createBiquadFilter();
        highpass.type = 'highpass';
        highpass.frequency.value = 80;

        const lowpass = offlineContext.createBiquadFilter();
        lowpass.type = 'lowpass';
        lowpass.frequency.value = 8000;

        source.connect(highpass);
        highpass.connect(lowpass);
        lowpass.connect(offlineContext.destination);

        source.start();
        return await offlineContext.startRendering();
    }

    async function normalizeLoudness(audioBuffer) {
        const currentLUFS = calculateLUFS(audioBuffer);
        const targetGain = Math.pow(10, (TARGET_LUFS - currentLUFS) / 20);

        const normalizedBuffer = state.audioContext.createBuffer(
            audioBuffer.numberOfChannels,
            audioBuffer.length,
            audioBuffer.sampleRate
        );

        for (let channel = 0; channel < audioBuffer.numberOfChannels; channel++) {
            const sourceData = audioBuffer.getChannelData(channel);
            const targetData = normalizedBuffer.getChannelData(channel);
            for (let i = 0; i < sourceData.length; i++) {
                targetData[i] = Math.max(-1, Math.min(1, sourceData[i] * targetGain));
            }
        }

        return normalizedBuffer;
    }

    function calculateLUFS(audioBuffer) {
        const sampleRate = audioBuffer.sampleRate;
        const channelData = audioBuffer.getChannelData(0);

        const blockSize = Math.floor(0.4 * sampleRate);
        const hopSize = Math.floor(0.1 * sampleRate);

        const gatingThreshold = -70;
        const relativeThreshold = -10;

        let blockLoudnesses = [];

        for (let i = 0; i + blockSize < channelData.length; i += hopSize) {
            let sumSquares = 0;
            for (let j = 0; j < blockSize; j++) {
                const sample = channelData[i + j];
                sumSquares += sample * sample;
            }

            const meanSquare = sumSquares / blockSize;
            const loudness = -0.691 + 10 * Math.log10(meanSquare);

            if (loudness > gatingThreshold) {
                blockLoudnesses.push(loudness);
            }
        }

        if (blockLoudnesses.length === 0) {
            return -70;
        }

        const avgLoudness = blockLoudnesses.reduce((a, b) => a + b, 0) / blockLoudnesses.length;
        const relThreshold = avgLoudness + relativeThreshold;

        const gatedLoudnesses = blockLoudnesses.filter(l => l >= relThreshold);

        if (gatedLoudnesses.length === 0) {
            return avgLoudness;
        }

        const gatedAvg = gatedLoudnesses.reduce((a, b) => a + b, 0) / gatedLoudnesses.length;
        return gatedAvg;
    }

    // The page request and audio decode share one loading card. Inactive tab
    // prefetches must never replace the editor the reviewer is using.
    function showFrontendLoading(list) {
        const dialog = state.frontendDialog;
        if (!dialog?.hasAttribute('open') || !list || list.dataset.tab !== state.activeTab) return;
        const review = dialog.querySelector('#ll-review-interface');
        const files = dialog.querySelector('#ll-review-files-container');
        if (!review || !files) return;
        updateQueuePagination(list, Number(list.dataset.page), list.dataset.hasMore !== 'false', true);
        if (review.classList.contains('is-loading')) return;

        const status = dialog.querySelector('#ll-processor-status');
        if (status) {
            status.style.display = 'none';
            status.classList.remove('is-error');
        }
        const card = document.createElement('div');
        card.className = 'll-review-file';
        const type = '<span class="ll-frontend-placeholder ll-frontend-loading-type" aria-hidden="true"></span>';
        card.innerHTML = `
            <div class="ll-review-header">
                <div class="ll-review-title-section" aria-hidden="true">
                    <span class="ll-review-thumbnail ll-frontend-placeholder ll-frontend-loading-image"></span>
                    <div class="ll-review-title-info">
                        <span class="ll-frontend-placeholder ll-frontend-loading-title"></span>
                        <span class="ll-frontend-placeholder ll-frontend-loading-translation"></span>
                        <span class="ll-frontend-placeholder ll-frontend-loading-meta"></span>
                    </div>
                </div>
                ${renderReviewHeaderActions('', state.globalOptions, type)}
            </div>
            <div class="ll-waveform-container ll-frontend-placeholder" aria-hidden="true">
                <svg viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round">
                    <path d="M4 17v6 M12 10v20 M20 4v32 M28 12v16 M36 16v8"/>
                </svg>
            </div>
            <div class="ll-playback-controls">${renderFrontendAudioButton()}</div>`;
        const split = list.querySelector('.ll-split-word-link');
        if (split) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = split.textContent.trim();
            card.querySelector('.ll-review-header-actions').append(button);
        }
        card.querySelectorAll('button, input').forEach(control => {
            control.disabled = true;
            control.removeAttribute('data-post-id');
        });
        files.replaceChildren(card);
        files.setAttribute('aria-busy', 'true');
        review.classList.add('is-loading');
        review.style.display = 'flex';
        announceReviewSaveStatus(t('frontendProcessing', 'Preparing preview…'));
        updateReviewSaveButton();
    }

    function showReviewInterface() {
        const reviewInterface = document.getElementById('ll-review-interface');
        const container = document.getElementById('ll-review-files-container');
        if (!reviewInterface || !container) return;

        state.retryingSaves = false;
        announceReviewSaveStatus('');
        reviewInterface.classList.remove('is-loading');
        container.removeAttribute('aria-busy');
        updateReviewSaveButton();
        container.innerHTML = '';

        state.reviewData.forEach((data, postId) => {
            const fileDiv = createReviewFileElement(postId, data);
            container.appendChild(fileDiv);
        });

        if (frontendWordsetId) {
            reviewInterface.style.display = 'flex';
            const body = reviewInterface.closest('.ll-audio-processor-frontend__body');
            if (body) body.scrollTop = 0;
            const heading = reviewInterface.querySelector('.ll-review-title');
            if (heading) {
                heading.tabIndex = -1;
                heading.focus({ preventScroll: true });
            }
        } else {
            document.querySelectorAll('.ll-recordings-list, .ll-audio-processor-tabs, .ll-processor-controls, .ll-processing-options').forEach(element => {
                element.style.display = 'none';
            });
            reviewInterface.style.display = 'block';
            reviewInterface.scrollIntoView({ behavior: 'smooth' });
        }
    }

    function renderReviewHeaderActions(postId, options, recordingTypeSelect) {
        const canSkip = !frontendWordsetId || (!state.reviewData.get(postId)?.recording.approval &&
            getQueueList(state.activeTab)?.dataset.hasMore === 'true');
        const skipLabel = frontendWordsetId ? t('frontendSkip', 'Skip') : t('removeFromBatchButton', 'Remove');
        const skipTitle = frontendWordsetId ? t('frontendSkipTitle', 'Move to the end of this queue') : t('removeFromBatchTitle', 'Remove from this batch');
        return `<div class="ll-review-header-actions">
            <div class="ll-file-options">
                <label>
                    <input type="checkbox" class="ll-file-trim" ${options.enableTrim ? 'checked' : ''}>
                    ${escapeHtml(t('trimLabel', 'Trim'))}
                </label>
                <label>
                    <input type="checkbox" class="ll-file-noise" ${options.enableNoise ? 'checked' : ''}${frontendWordsetId && !(window.OfflineAudioContext || window.webkitOfflineAudioContext) ? ' disabled' : ''}>
                    ${escapeHtml(t('noiseReductionLabel', 'Noise Reduction'))}
                </label>
                <label>
                    <input type="checkbox" class="ll-file-loudness" ${options.enableLoudness ? 'checked' : ''}>
                    ${escapeHtml(t('loudnessLabel', 'Loudness'))}
                </label>
            </div>
            <div class="ll-review-options">
                ${recordingTypeSelect}
            </div>
            ${canSkip ? `<button class="ll-btn-secondary ll-remove-review-btn" data-post-id="${postId}" type="button" title="${escapeHtml(skipTitle)}">${escapeHtml(skipLabel)}</button>` : ''}
            <button class="button button-link-delete ll-delete-review-btn" type="button" data-post-id="${postId}" title="${escapeHtml(t('deleteRecordingTitle', 'Delete this recording'))}">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
                    <path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/>
                </svg>
                ${escapeHtml(t('deleteRecordingButton', 'Delete'))}
            </button>
        </div>`;
    }

    function createReviewFileElement(postId, data) {
        const div = document.createElement('div');
        div.className = 'll-review-file';
        div.dataset.postId = postId;
        div.dataset.parentWordId = data && data.recording ? parseInt(data.recording.parentWordId, 10) || '' : '';

        const { recording, originalBuffer, options } = data;

        const imageHtml = recording.imageUrl
            ? `<img src="${escapeHtml(recording.imageUrl)}" alt="${escapeHtml(recording.title)}" class="ll-review-thumbnail">`
            : '';

        const selectedRecordingType = data.selectedRecordingType || recording.recordingType || '';
        const recordingTypeSelect = renderRecordingTypeSelect(selectedRecordingType, postId);

        const wordsetHtml = recording.wordsets && recording.wordsets.length > 0
            ? `<span class="ll-review-wordset"><strong>${escapeHtml(t('wordsetLabel', 'Wordset:'))}</strong> ${escapeHtml(recording.wordsets.join(', '))}</span>`
            : '';

        const categoryHtml = recording.categories && recording.categories.length > 0
            ? `<span class="ll-review-category"><strong>${escapeHtml(t('categoryLabel', 'Category:'))}</strong> ${escapeHtml(recording.categories.join(', '))}</span>`
            : '';

        const wordInputLabel = t('wordInputLabel', 'Word');
        const wordInputPlaceholder = t('wordInputPlaceholder', 'Enter word');
        const translationInputLabel = t('translationInputLabel', 'Translation');
        const translationInputPlaceholder = t('translationInputPlaceholder', 'Enter translation');
        const editWordButtonLabel = t('editWordButton', 'Edit word');
        const saveWordButtonLabel = t('saveWordButton', 'Save changes');
        const cancelWordButtonLabel = t('cancelWordButton', 'Cancel');
        const wordText = String(recording.wordText || recording.title || '').trim();
        const translationText = String(recording.translationText || '').trim();
        const storeInTitle = typeof recording.storeInTitle === 'boolean' ? recording.storeInTitle : true;
        const translationHidden = translationText === '' ? ' hidden' : '';
        const playbackHtml = frontendWordsetId ? renderFrontendAudioButton() : '<audio controls preload="metadata"></audio>';
        const translationHtml = `<span class="ll-recording-translation-text" dir="auto"${translationHidden}>${escapeHtml(translationText)}</span>`;
        const wordDisplay = frontendWordsetId
            ? `<h3 class="ll-review-title">
                <button type="button" class="ll-edit-word-title-btn ll-frontend-edit-word" title="${escapeHtml(editWordButtonLabel)}">
                    <span class="ll-word-title-display-text">
                        <span class="ll-recording-title-text" dir="auto">${escapeHtml(wordText)}</span>
                        ${translationHtml}
                        <span class="screen-reader-text">${escapeHtml(editWordButtonLabel)}</span>
                    </span>
                    <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="m14.5 5.5 4 4M4 20l4.5-1L19 8.5a2.83 2.83 0 0 0-4-4L4.5 15 4 20Z"/>
                    </svg>
                </button>
            </h3>`
            : `<span class="ll-word-title-display-text">
                <h3 class="ll-review-title ll-recording-title-text" dir="auto">${escapeHtml(wordText)}</h3>
                ${translationHtml}
            </span>
            <button type="button" class="ll-edit-word-title-btn button-link">${escapeHtml(editWordButtonLabel)}</button>`;

        div.innerHTML = `
            <div class="ll-review-header">
                <div class="ll-review-title-section">
                    ${imageHtml}
                    <div class="ll-review-title-info">
                        <div
                            class="ll-word-title-block"
                            data-parent-word-id="${parseInt(recording.parentWordId, 10) || ''}"
                            data-word-text="${escapeHtml(wordText)}"
                            data-translation-text="${escapeHtml(translationText)}"
                            data-store-in-title="${storeInTitle ? '1' : '0'}"
                        >
                            <div class="ll-word-title-display-row">
                                ${wordDisplay}
                            </div>
                            <div class="ll-word-title-editor" hidden>
                                <div class="ll-word-editor-field">
                                    <label for="ll-review-word-title-input-${postId}">${escapeHtml(wordInputLabel)}</label>
                                    <input
                                        id="ll-review-word-title-input-${postId}"
                                        type="text"
                                        class="ll-word-title-input"
                                        value="${escapeHtml(wordText)}"
                                        placeholder="${escapeHtml(wordInputPlaceholder)}"
                                        maxlength="200"
                                        dir="auto"
                                    >
                                </div>
                                <div class="ll-word-editor-field">
                                    <label for="ll-review-word-translation-input-${postId}">${escapeHtml(translationInputLabel)}</label>
                                    <input
                                        id="ll-review-word-translation-input-${postId}"
                                        type="text"
                                        class="ll-word-translation-input"
                                        value="${escapeHtml(translationText)}"
                                        placeholder="${escapeHtml(translationInputPlaceholder)}"
                                        dir="auto"
                                    >
                                </div>
                                <div class="ll-word-editor-actions">
                                    <button type="button" class="button button-small ll-save-word-title-btn">${escapeHtml(saveWordButtonLabel)}</button>
                                    <button type="button" class="button button-small ll-cancel-word-title-btn">${escapeHtml(cancelWordButtonLabel)}</button>
                                </div>
                            </div>
                        </div>
                        <div class="ll-review-metadata">
                            ${categoryHtml}
                            ${wordsetHtml}
                        </div>
                    </div>
                </div>
                ${renderReviewHeaderActions(postId, options, recordingTypeSelect)}
            </div>
            <p class="ll-review-save-error"${frontendWordsetId ? ' role="alert"' : ''} hidden></p>
            <div class="ll-waveform-container" data-post-id="${postId}">
                <canvas class="ll-waveform-canvas"></canvas>
            </div>
            <div class="ll-playback-controls">
                ${playbackHtml}
            </div>
        `;

        if (frontendWordsetId) {
            configureFrontendReview(div);
            if (!data.previewRevision) data.previewUpdating = true;
        }

        setTimeout(() => {
            if (frontendWordsetId && !div.isConnected) return;
            renderWaveform(div, originalBuffer, data.trimStart, data.trimEnd);
            wireTrimBoundaries(div, postId, originalBuffer);
            setupWaveformResizeSync(div, postId, originalBuffer);
            if (frontendWordsetId) {
                if (!data.previewRevision) updateProcessedAudio(postId, data, { play: true });
            } else {
                setupAudioPlayback(div, data.processedBuffer);
            }
        }, 0);

        return div;
    }

    function renderFrontendAudioButton() {
        return `<div class="ll-frontend-audio">
            <button type="button" class="ll-frontend-play-clip" aria-pressed="false" disabled>
                <svg class="ll-frontend-review-paused-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="currentColor">
                    <path d="M6 3v18l15-9z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
                </svg>
                <svg class="ll-frontend-review-playing-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="currentColor" hidden>
                    <rect x="5" y="3" width="5" height="18" rx="1"/>
                    <rect x="14" y="3" width="5" height="18" rx="1"/>
                </svg>
                <span>${escapeHtml(t('playAudio', 'Play audio'))}</span>
            </button>
            <audio hidden class="ll-frontend-clip-audio" preload="metadata"></audio>
        </div>`;
    }

    function configureFrontendReview(review) {
        // A slow thumbnail can finish after the clip is ready. Reserve its slot
        // without making the reviewer wait for an optional image.
        const image = review.querySelector('.ll-review-thumbnail');
        if (image && !image.complete) {
            const finish = () => image.classList.remove('ll-frontend-placeholder');
            image.classList.add('ll-frontend-placeholder');
            image.addEventListener('load', finish, { once: true });
            image.addEventListener('error', finish, { once: true });
        }

        // Keep retry messages with the scrollable details, above the fixed tap targets.
        const feedback = state.frontendDialog?.querySelector('.ll-frontend-upload-feedback');
        if (feedback) review.querySelector('.ll-review-header').prepend(feedback);
        const splitLink = getQueueList(state.activeTab)?.querySelector('.ll-split-word-link');
        if (splitLink) {
            const reviewLink = splitLink.cloneNode(true);
            delete reviewLink.dataset.llSplitWordBound;
            review.querySelector('.ll-review-header-actions').append(reviewLink);
            enhanceSplitWordLinks(review);
        }

        const button = review.querySelector('.ll-frontend-play-clip');
        const audio = review.querySelector('.ll-frontend-clip-audio');
        const syncPlaying = (playing) => {
            button.setAttribute('aria-pressed', playing ? 'true' : 'false');
            button.querySelector('.ll-frontend-review-playing-icon').toggleAttribute('hidden', !playing);
            button.querySelector('.ll-frontend-review-paused-icon').toggleAttribute('hidden', playing);
        };
        audio.addEventListener('play', () => syncPlaying(true));
        ['pause', 'ended', 'emptied', 'error'].forEach(event => {
            audio.addEventListener(event, () => syncPlaying(false));
        });
        button.addEventListener('click', () => {
            if (review.querySelector('.ll-trim-boundary:is(.is-dragging, .is-key-adjusting)')) return;
            if (audio.paused) playFrontendAudio(audio);
            else audio.pause();
        });
    }

    function playFrontendAudio(audio) {
        // Browser autoplay policies can reject this attempt; the playback
        // button uses the same clip for a direct tap.
        audio?.play()?.catch(() => {});
    }

    function drawWaveformCanvas(container, audioBuffer) {
        const canvas = container.querySelector('.ll-waveform-canvas');
        const waveformContainer = container.querySelector('.ll-waveform-container');
        if (!canvas || !waveformContainer || !audioBuffer) return false;

        const dpr = window.devicePixelRatio || 1;
        const rect = waveformContainer.getBoundingClientRect();
        const width = Math.max(1, Math.round(rect.width));
        const height = Math.max(1, Math.round(rect.height));

        canvas.width = Math.max(1, Math.round(width * dpr));
        canvas.height = Math.max(1, Math.round(height * dpr));
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';

        const ctx = canvas.getContext('2d');
        if (!ctx) return false;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        const channelData = audioBuffer.getChannelData(0);
        const samplesPerPixel = Math.max(1, Math.floor(channelData.length / width));
        const centerY = height / 2;

        ctx.fillStyle = '#2ecc71';
        ctx.strokeStyle = '#27ae60';
        ctx.lineWidth = 1;

        for (let x = 0; x < width; x++) {
            const start = x * samplesPerPixel;
            const end = start + samplesPerPixel;
            let min = 1;
            let max = -1;

            for (let i = start; i < end && i < channelData.length; i++) {
                const sample = channelData[i];
                if (sample < min) min = sample;
                if (sample > max) max = sample;
            }

            const yTop = centerY - (max * centerY);
            const yBottom = centerY - (min * centerY);
            const height = yBottom - yTop;

            ctx.fillRect(x, yTop, 1, height);
        }

        return true;
    }

    function renderWaveform(container, audioBuffer, trimStart, trimEnd) {
        const waveformContainer = container.querySelector('.ll-waveform-container');
        if (!waveformContainer || !drawWaveformCanvas(container, audioBuffer)) return;

        addTrimBoundaries(waveformContainer, trimStart, trimEnd, audioBuffer.length);
    }

    function setupWaveformResizeSync(container, postId, audioBuffer) {
        const waveformContainer = container.querySelector('.ll-waveform-container');
        if (!waveformContainer) return;

        if (typeof waveformContainer._llWaveformResizeCleanup === 'function') {
            waveformContainer._llWaveformResizeCleanup();
        }

        let frame = null;
        let resizeObserver = null;
        let removalObserver = null;

        const redraw = () => {
            frame = null;
            if (!container.isConnected) {
                cleanup();
                return;
            }

            const data = state.reviewData.get(parseInt(postId, 10));
            drawWaveformCanvas(container, data && data.originalBuffer ? data.originalBuffer : audioBuffer);
        };

        const scheduleRedraw = () => {
            if (frame !== null) return;
            frame = window.requestAnimationFrame(redraw);
        };

        const cleanup = () => {
            if (frame !== null) {
                window.cancelAnimationFrame(frame);
                frame = null;
            }
            if (resizeObserver) {
                resizeObserver.disconnect();
                resizeObserver = null;
            }
            if (removalObserver) {
                removalObserver.disconnect();
                removalObserver = null;
            }
            window.removeEventListener('resize', scheduleRedraw);
            delete waveformContainer._llWaveformResizeCleanup;
        };

        waveformContainer._llWaveformResizeCleanup = cleanup;

        if (typeof ResizeObserver === 'function') {
            resizeObserver = new ResizeObserver(scheduleRedraw);
            resizeObserver.observe(waveformContainer);
        }

        window.addEventListener('resize', scheduleRedraw);

        if (container.parentNode) {
            removalObserver = new MutationObserver((mutations) => {
                mutations.forEach((mutation) => {
                    mutation.removedNodes.forEach((node) => {
                        if (node === container) {
                            cleanup();
                        }
                    });
                });
            });
            removalObserver.observe(container.parentNode, { childList: true });
        }
    }

    function addTrimBoundaries(container, trimStart, trimEnd, totalSamples) {
        const startPercent = (trimStart / totalSamples) * 100;
        const endPercent = (trimEnd / totalSamples) * 100;

        container.querySelectorAll('.ll-trim-boundary, .ll-trimmed-region').forEach(el => el.remove());

        const startBoundary = document.createElement('div');
        startBoundary.className = 'll-trim-boundary ll-start';
        startBoundary.style.left = startPercent + '%';
        startBoundary.dataset.position = trimStart;
        container.appendChild(startBoundary);

        const endBoundary = document.createElement('div');
        endBoundary.className = 'll-trim-boundary ll-end';
        endBoundary.style.left = endPercent + '%';
        endBoundary.dataset.position = trimEnd;
        container.appendChild(endBoundary);

        if (trimStart > 0) {
            const startRegion = document.createElement('div');
            startRegion.className = 'll-trimmed-region ll-start';
            startRegion.style.width = startPercent + '%';
            container.appendChild(startRegion);
        }

        if (trimEnd < totalSamples) {
            const endRegion = document.createElement('div');
            endRegion.className = 'll-trimmed-region ll-end';
            endRegion.style.left = endPercent + '%';
            endRegion.style.width = (100 - endPercent) + '%';
            container.appendChild(endRegion);
        }
    }

    function setupAudioPlayback(container, audioBuffer) {
        const audio = container.querySelector('audio');
        if (!audio) return;

        const blob = audioBufferToWav(audioBuffer);
        const url = URL.createObjectURL(blob);
        const previousUrl = audio.src;
        audio.pause();
        audio.src = url;
        if (previousUrl.startsWith('blob:')) URL.revokeObjectURL(previousUrl);
    }

    function wireTrimBoundaries(container, postId, audioBuffer) {
        if (frontendWordsetId) setupFrontendTrimBoundaries(container, postId, audioBuffer);
        else setupBoundaryDragging(container, postId, audioBuffer);
    }

    function setupFrontendTrimBoundaries(container, postId, { length, sampleRate }) {
        const waveform = container.querySelector('.ll-waveform-container');
        const start = waveform?.querySelector('.ll-trim-boundary.ll-start');
        const end = waveform?.querySelector('.ll-trim-boundary.ll-end');
        if (!start || !end) return;

        const minGap = frontendTrimMinGap(length, sampleRate);
        const keyStep = Math.max(1, Math.round(sampleRate * 0.01));
        const position = boundary => Number(boundary.dataset.position);
        const lowerLimit = boundary => boundary === start ? 0 : Math.min(length, position(start) + minGap);
        const upperLimit = boundary => boundary === start ? Math.max(0, position(end) - minGap) : length;
        const setLabels = () => {
            for (const boundary of [start, end]) {
                const seconds = (position(boundary) / sampleRate).toFixed(2);
                boundary.setAttribute('aria-valuemin', String(lowerLimit(boundary)));
                boundary.setAttribute('aria-valuemax', String(upperLimit(boundary)));
                boundary.setAttribute('aria-valuenow', boundary.dataset.position);
                boundary.setAttribute('aria-valuetext', formatText(t('frontendTrimSecondsTemplate', '%s seconds'), [seconds]));
            }
        };
        const place = (boundary, sample) => {
            const constrained = Math.max(lowerLimit(boundary), Math.min(upperLimit(boundary), Math.round(sample)));
            if (constrained === position(boundary)) return false;
            boundary.dataset.position = String(constrained);
            boundary.style.left = `${(constrained / length) * 100}%`;
            updateTrimmedRegions(waveform, start, end);
            setLabels();
            return true;
        };
        const canAdjust = () => {
            const data = state.reviewData.get(postId);
            return data && !state.saving && !state.deleting && !data.saveForm;
        };
        const commit = () => {
            const data = state.reviewData.get(postId);
            if (!data || (data.trimStart === position(start) && data.trimEnd === position(end))) return;
            data.trimStart = position(start);
            data.trimEnd = position(end);
            data.manualBoundaries = true;
            data.frontendDirty = true;
            container.querySelector('.ll-file-trim').checked = true;
            updateProcessedAudio(postId, data, { play: true });
        };
        const audio = container.querySelector('.ll-frontend-clip-audio');
        let drag = null;
        for (const boundary of [start, end]) {
            boundary.tabIndex = 0;
            boundary.setAttribute('role', 'slider');
            boundary.setAttribute('aria-label', boundary === start ? t('frontendAdjustStart', 'Trim start') : t('frontendAdjustEnd', 'Trim end'));
            boundary.addEventListener('pointerdown', event => {
                if (drag || event.button !== 0 || !canAdjust()) return;
                const rect = waveform.getBoundingClientRect();
                if (rect.width <= 0) return;
                drag = { id: event.pointerId, initial: position(boundary), clientX: event.clientX, width: rect.width };
                boundary.setPointerCapture(event.pointerId);
                boundary.classList.add('is-dragging');
                boundary.focus({ preventScroll: true });
                event.preventDefault();
            });
            boundary.addEventListener('pointermove', event => {
                if (drag?.id !== event.pointerId) return;
                const changed = place(boundary, drag.initial + (event.clientX - drag.clientX) * length / drag.width);
                if (changed && !drag.changed) {
                    drag.changed = true;
                    audio?.pause();
                }
            });
            const finishDrag = (event, cancelled) => {
                if (drag?.id !== event.pointerId) return;
                const { initial } = drag;
                drag = null;
                boundary.classList.remove('is-dragging');
                if (cancelled) place(boundary, initial);
                else commit();
            };
            boundary.addEventListener('pointerup', event => finishDrag(event, false));
            boundary.addEventListener('pointercancel', event => finishDrag(event, true));
            boundary.addEventListener('lostpointercapture', event => finishDrag(event, true));
            const adjustmentKeys = new Set();
            const finishKeyboardAdjustment = () => {
                adjustmentKeys.clear();
                boundary.classList.remove('is-key-adjusting');
                commit();
            };
            boundary.addEventListener('keydown', event => {
                if (!canAdjust() || drag) return;
                let sample = position(boundary);
                const step = event.shiftKey ? keyStep * 10 : keyStep;
                switch (event.key) {
                    case 'ArrowLeft': case 'ArrowDown': sample -= step; break;
                    case 'ArrowRight': case 'ArrowUp': sample += step; break;
                    case 'Home': sample = lowerLimit(boundary); break;
                    case 'End': sample = upperLimit(boundary); break;
                    default: return;
                }
                event.preventDefault();
                if (place(boundary, sample)) {
                    if (adjustmentKeys.size === 0) audio?.pause();
                    adjustmentKeys.add(event.key);
                    boundary.classList.add('is-key-adjusting');
                }
            });
            boundary.addEventListener('keyup', event => {
                if (adjustmentKeys.delete(event.key) && adjustmentKeys.size === 0) finishKeyboardAdjustment();
            });
            boundary.addEventListener('blur', () => {
                if (adjustmentKeys.size > 0) finishKeyboardAdjustment();
            });
        }
        setLabels();
    }

    function setupBoundaryDragging(container, postId, audioBuffer) {
        const waveformContainer = container.querySelector('.ll-waveform-container');
        if (!waveformContainer) return;

        if (typeof waveformContainer._llBoundaryDragCleanup === 'function') {
            waveformContainer._llBoundaryDragCleanup();
        }

        const startBoundary = waveformContainer.querySelector('.ll-trim-boundary.ll-start');
        const endBoundary = waveformContainer.querySelector('.ll-trim-boundary.ll-end');
        if (!startBoundary || !endBoundary) return;

        let isDragging = false;
        let currentBoundary = null;
        let containerRect = null;
        let removalObserver = null;

        const startDrag = (e, boundary) => {
            if (state.saving || state.reviewData.get(postId)?.saveForm) return;
            isDragging = true;
            currentBoundary = boundary;
            containerRect = waveformContainer.getBoundingClientRect();
            waveformContainer.style.cursor = 'ew-resize';
            e.preventDefault();
        };

        const onDrag = (e) => {
            if (!isDragging || !currentBoundary || !containerRect) return;

            const clientX = e.type.includes('touch') ? e.touches[0].clientX : e.clientX;
            const relativeX = clientX - containerRect.left;
            const percent = Math.max(0, Math.min(100, (relativeX / containerRect.width) * 100));

            const isStart = currentBoundary.classList.contains('ll-start');
            const otherBoundary = isStart ? endBoundary : startBoundary;
            const otherPercent = parseFloat(otherBoundary.style.left);

            let constrainedPercent = percent;
            if (isStart && percent >= otherPercent - 1) {
                constrainedPercent = otherPercent - 1;
            } else if (!isStart && percent <= otherPercent + 1) {
                constrainedPercent = otherPercent + 1;
            }

            currentBoundary.style.left = constrainedPercent + '%';
            const samplePosition = Math.floor((constrainedPercent / 100) * audioBuffer.length);
            currentBoundary.dataset.position = samplePosition;

            updateTrimmedRegions(waveformContainer, startBoundary, endBoundary);
            e.preventDefault();
        };

        const endDrag = () => {
            if (!isDragging) return;
            isDragging = false;
            waveformContainer.style.cursor = '';

            const newTrimStart = parseInt(startBoundary.dataset.position);
            const newTrimEnd = parseInt(endBoundary.dataset.position);

            const data = state.reviewData.get(postId);
            if (data) {
                data.trimStart = newTrimStart;
                data.trimEnd = newTrimEnd;
                data.manualBoundaries = true;
                updateProcessedAudio(postId, data);
            }

            currentBoundary = null;
            containerRect = null;
        };

        startBoundary.addEventListener('mousedown', (e) => startDrag(e, startBoundary));
        endBoundary.addEventListener('mousedown', (e) => startDrag(e, endBoundary));
        document.addEventListener('mousemove', onDrag);
        document.addEventListener('mouseup', endDrag);

        startBoundary.addEventListener('touchstart', (e) => startDrag(e, startBoundary));
        endBoundary.addEventListener('touchstart', (e) => startDrag(e, endBoundary));
        document.addEventListener('touchmove', onDrag, { passive: false });
        document.addEventListener('touchend', endDrag);

        const cleanup = () => {
            document.removeEventListener('mousemove', onDrag);
            document.removeEventListener('mouseup', endDrag);
            document.removeEventListener('touchmove', onDrag);
            document.removeEventListener('touchend', endDrag);
            if (removalObserver) {
                removalObserver.disconnect();
                removalObserver = null;
            }
            delete waveformContainer._llBoundaryDragCleanup;
        };

        waveformContainer._llBoundaryDragCleanup = cleanup;

        removalObserver = new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.removedNodes.forEach((node) => {
                    if (node === container) {
                        cleanup();
                    }
                });
            });
        });
        if (container.parentNode) {
            removalObserver.observe(container.parentNode, { childList: true });
        }
    }

    function updateTrimmedRegions(container, startBoundary, endBoundary) {
        const startPercent = parseFloat(startBoundary.style.left);
        const endPercent = parseFloat(endBoundary.style.left);

        container.querySelectorAll('.ll-trimmed-region').forEach(el => el.remove());

        if (startPercent > 0) {
            const startRegion = document.createElement('div');
            startRegion.className = 'll-trimmed-region ll-start';
            startRegion.style.width = startPercent + '%';
            container.appendChild(startRegion);
        }

        if (endPercent < 100) {
            const endRegion = document.createElement('div');
            endRegion.className = 'll-trimmed-region ll-end';
            endRegion.style.left = endPercent + '%';
            endRegion.style.width = (100 - endPercent) + '%';
            container.appendChild(endRegion);
        }
    }

    async function updateProcessedAudio(postId, data, { play = false } = {}) {
        const container = document.querySelector(`.ll-review-file[data-post-id="${postId}"]`);
        if (!container) return;

        const audioElement = container.querySelector('audio');
        if (!audioElement) return;

        const previewButton = frontendWordsetId ? container.querySelector('.ll-frontend-play-clip') : null;
        const revision = data.previewRevision = (data.previewRevision || 0) + 1;
        if (frontendWordsetId) {
            data.previewUpdating = true;
            data.previewFailed = false;
            audioElement.pause();
            if (previewButton) previewButton.disabled = true;
            audioElement.parentElement.setAttribute('aria-busy', 'true');
            const error = container.querySelector('.ll-review-save-error');
            if (error) error.hidden = true;
            updateReviewSaveButton();
        }
        audioElement.style.opacity = '0.5';

        try {
            const enableTrim = container.querySelector('.ll-file-trim').checked;
            const enableNoise = container.querySelector('.ll-file-noise').checked;
            const enableLoudness = container.querySelector('.ll-file-loudness').checked;

            let trimStart = data.trimStart;
            let trimEnd = data.trimEnd;
            let shouldRerender = false;

            if (enableTrim && !data.manualBoundaries && (!data.options || !data.options.enableTrim)) {
                const detected = detectSilenceBoundaries(data.originalBuffer);
                trimStart = detected.start;
                trimEnd = detected.end;
                data.trimStart = trimStart;
                data.trimEnd = trimEnd;
                shouldRerender = true;
            }

            let processedBuffer = data.originalBuffer;

            if (enableTrim) {
                processedBuffer = trimSilence(data.originalBuffer, trimStart, trimEnd);
            }

            if (enableNoise) {
                processedBuffer = await reduceNoise(processedBuffer);
            }

            if (enableLoudness) {
                processedBuffer = await normalizeLoudness(processedBuffer);
            }

            if (revision !== data.previewRevision || !container.isConnected) return;

            data.processedBuffer = processedBuffer;
            data.options = { enableTrim, enableNoise, enableLoudness };

            if (shouldRerender) {
                const waveformContainer = container.querySelector('.ll-waveform-container');
                if (waveformContainer) {
                    waveformContainer.querySelectorAll('.ll-trim-boundary, .ll-trimmed-region').forEach(el => el.remove());
                    renderWaveform(container, data.originalBuffer, trimStart, trimEnd);
                    wireTrimBoundaries(container, postId, data.originalBuffer);
                }
            }

            setupAudioPlayback(container, processedBuffer);
            if (frontendWordsetId && play && !container.querySelector('.ll-trim-boundary:is(.is-dragging, .is-key-adjusting)')) {
                playFrontendAudio(audioElement);
            }
        } catch (error) {
            console.error('Error updating processed audio:', error);
            if (frontendWordsetId && revision === data.previewRevision && container.isConnected) {
                data.previewFailed = true;
                showReviewSaveError(postId, t('frontendPreviewFailed', 'Could not update the preview. Change a setting or adjust the trim to try again.'), false);
            }
        } finally {
            if (revision === data.previewRevision) {
                data.previewUpdating = false;
                audioElement.style.opacity = '1';
                if (frontendWordsetId) {
                    audioElement.parentElement.removeAttribute('aria-busy');
                    if (previewButton) previewButton.disabled = data.previewFailed;
                    updateReviewSaveButton();
                }
            }
        }
    }

    function audioBufferToWav(audioBuffer) {
        const numChannels = audioBuffer.numberOfChannels;
        const sampleRate = audioBuffer.sampleRate;
        const format = 1;
        const bitDepth = 16;
        const bytesPerSample = bitDepth / 8;
        const blockAlign = numChannels * bytesPerSample;

        const channels = Array.from({ length: numChannels }, (_, channel) => audioBuffer.getChannelData(channel));
        const dataLength = audioBuffer.length * blockAlign;
        const buffer = new ArrayBuffer(44 + dataLength);
        const view = new DataView(buffer);

        const writeString = (offset, string) => {
            for (let i = 0; i < string.length; i++) {
                view.setUint8(offset + i, string.charCodeAt(i));
            }
        };

        writeString(0, 'RIFF');
        view.setUint32(4, 36 + dataLength, true);
        writeString(8, 'WAVE');
        writeString(12, 'fmt ');
        view.setUint32(16, 16, true);
        view.setUint16(20, format, true);
        view.setUint16(22, numChannels, true);
        view.setUint32(24, sampleRate, true);
        view.setUint32(28, sampleRate * blockAlign, true);
        view.setUint16(32, blockAlign, true);
        view.setUint16(34, bitDepth, true);
        writeString(36, 'data');
        view.setUint32(40, dataLength, true);

        let offset = 44;
        for (let i = 0; i < audioBuffer.length; i++) {
            for (const channel of channels) {
                const sample = Math.max(-1, Math.min(1, channel[i]));
                view.setInt16(offset, sample < 0 ? sample * 0x8000 : sample * 0x7FFF, true);
                offset += bytesPerSample;
            }
        }

        return new Blob([buffer], { type: 'audio/wav' });
    }

    async function deleteSelectedRecordings() {
        if (state.deleting || state.processing || state.saving || state.selected.size === 0) return;

        const postIds = Array.from(state.selected);

        if (!confirm(formatText(t('deleteSelectedConfirmTemplate', 'Delete %d recording(s)? This action cannot be undone.'), [postIds.length]))) {
            return;
        }

        const deleteBtn = document.getElementById('ll-delete-selected');
        const deleteBtnLabel = deleteBtn ? deleteBtn.querySelector('.ll-btn-label') : null;

        setDeletingState(true);
        if (deleteBtnLabel) {
            deleteBtnLabel.textContent = t('deleteButtonDeleting', 'Deleting...');
        }
        updateSelectedCount();

        let deleted = 0;
        let failed = 0;
        let completed = 0;
        announceDeleteStatus(formatText(
            t('deleteProgressTemplate', 'Deleting %1$d of %2$d...'),
            [completed, postIds.length]
        ));

        try {
            await runBoundedDeleteQueue(postIds, (postId, success) => {
                completed++;
                if (success) {
                    deleted++;
                    removeRecordingItem(postId);
                } else {
                    failed++;
                }
                announceDeleteStatus(formatText(
                    t('deleteProgressTemplate', 'Deleting %1$d of %2$d...'),
                    [completed, postIds.length]
                ));
            });
        } finally {
            setDeletingState(false);
        }
        if (deleteBtnLabel) {
            deleteBtnLabel.textContent = t('deleteSelectedButtonDefault', 'Delete Selected');
        }
        updateSelectedCount();

        if (deleted > 0 && failed === 0) {
            const message = formatText(t('deleteSuccessTemplate', 'Deleted %d recording(s).'), [deleted]);
            announceDeleteStatus(message);
            alert(message);
        } else if (failed > 0) {
            const message = formatText(t('deletePartialTemplate', 'Deleted %1$d recording(s). Failed to delete %2$d.'), [deleted, failed]);
            announceDeleteStatus(formatText(
                t('deleteFailureRetryStatusTemplate', 'Deletion finished: %1$d deleted and %2$d failed. %3$d failed deletion(s) are ready to retry.'),
                [deleted, failed, failed]
            ));
            alert(message);
        }

        const remainingItems = document.querySelectorAll('.ll-recording-item');
        if (remainingItems.length === 0) {
            location.reload();
        }
    }

    async function deleteRecordingById(postId) {
        const controller = typeof AbortController === 'function' ? new AbortController() : null;
        let timeoutId = 0;
        const request = fetch(window.llAudioProcessor.ajaxUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: scopedRequestParams({
                action: 'll_delete_audio_recording',
                nonce: window.llAudioProcessor.nonce,
                post_id: postId
            }),
            signal: controller ? controller.signal : undefined
        }).then(response => response.json());
        const deadline = new Promise((resolve, reject) => {
            timeoutId = window.setTimeout(() => {
                if (controller) {
                    controller.abort();
                }
                reject(new Error('audio_delete_timeout'));
            }, deleteRequestTimeoutMs);
        });

        try {
            const data = await Promise.race([request, deadline]);
            if (data && data.success) {
                return true;
            }
            const message = data && typeof data.data === 'string' && data.data !== ''
                ? data.data
                : t('deleteFailed', 'Failed to delete recording');
            throw new Error(message);
        } finally {
            window.clearTimeout(timeoutId);
        }
    }

    async function runBoundedDeleteQueue(postIds, onSettled) {
        const ids = Array.isArray(postIds) ? postIds.slice() : [];
        let nextIndex = 0;

        async function worker() {
            while (nextIndex < ids.length) {
                const postId = ids[nextIndex];
                nextIndex += 1;
                let success = false;
                try {
                    success = await deleteRecordingById(postId);
                } catch (error) {
                    success = false;
                }
                if (typeof onSettled === 'function') {
                    onSettled(postId, success);
                }
            }
        }

        const workers = Array.from(
            { length: Math.min(deleteConcurrency, ids.length) },
            () => worker()
        );
        await Promise.all(workers);
    }

    function removeRecordingItem(postId) {
        const item = document.querySelector(`.ll-recording-item[data-id="${postId}"]`);
        if (item) {
            item.remove();
        }
        state.selected.delete(postId);
        state.recordings = state.recordings.filter(recording => recording.id !== postId);
        state.reviewData.delete(postId);
    }

    function getIndividualRemovalFocusTarget(container, itemSelector, actionSelector) {
        const parent = container && container.parentElement;
        if (!parent) {
            return null;
        }
        const items = Array.from(parent.children).filter(child => child.matches(itemSelector));
        const index = items.indexOf(container);
        const neighbor = index >= 0 ? (items[index + 1] || items[index - 1] || null) : null;
        return neighbor ? (neighbor.querySelector(actionSelector) || neighbor.querySelector('button, input, select, a[href]')) : null;
    }

    function restoreFocusAfterIndividualRemoval(target) {
        const fallback = document.getElementById('ll-delete-status')
            || document.querySelector('.ll-audio-processor-tab.is-active');
        const focusTarget = target && target.isConnected ? target : fallback;
        if (!focusTarget || typeof focusTarget.focus !== 'function') {
            return;
        }
        if (focusTarget === fallback && !focusTarget.hasAttribute('tabindex')) {
            focusTarget.setAttribute('tabindex', '-1');
        }
        focusTarget.focus({ preventScroll: true });
    }

    async function deleteRecording(postId, button) {
        if (state.processing || state.saving || state.deleting) return;
        if (frontendNavigationBlocked() || state.frontendUploads.has(postId)) return;

        const tab = state.activeTab;
        const list = frontendWordsetId ? getQueueList(tab) : document;
        const item = list?.querySelector(`.ll-recording-item[data-id="${postId}"]`);
        if (!item) return;

        const title = item.querySelector('strong')?.textContent || t('recordingFallbackLabel', 'this recording');

        if (!confirm(formatText(t('deleteSingleConfirmTemplate', 'Delete "%s"? This action cannot be undone.'), [title]))) {
            return;
        }

        const shouldRestoreFocus = item.contains(document.activeElement);
        const focusTarget = shouldRestoreFocus
            ? getIndividualRemovalFocusTarget(item, '.ll-recording-item', '.ll-delete-recording')
            : null;
        setIndividualDeleteButtonBusy(button, true);
        setDeletingState(true);
        announceDeleteStatus(formatText(t('deleteProgressTemplate', 'Deleting %1$d of %2$d...'), [0, 1]));

        let success = false;
        let failureMessage = t('deleteFailed', 'Failed to delete recording');
        try {
            success = await deleteRecordingById(postId);
        } catch (error) {
            console.error('Delete error:', error);
            failureMessage = error && error.message === 'audio_delete_timeout'
                ? t('deleteTimeout', 'Deletion timed out. It may still finish; retry this recording to confirm.')
                : (error && error.message ? error.message : failureMessage);
        } finally {
            setDeletingState(false);
        }

        if (success) {
            if (frontendWordsetId) {
                confirmFrontendProgress(tab, postId);
                announceDeleteStatus(t('deleteSingleSuccess', 'Recording deleted.'));
                browseFrontendRecording(false);
                return;
            }
            removeRecordingItem(postId);
            announceDeleteStatus(t('deleteSingleSuccess', 'Recording deleted.'));
            if (shouldRestoreFocus) {
                restoreFocusAfterIndividualRemoval(focusTarget);
            }
            if (document.querySelectorAll('.ll-recording-item').length === 0) {
                window.setTimeout(() => location.reload(), 300);
            }
            return;
        }

        announceDeleteStatus(formatText(
            t('deleteFailureRetryStatusTemplate', 'Deletion finished: %1$d deleted and %2$d failed. %3$d failed deletion(s) are ready to retry.'),
            [0, 1, 1]
        ));
        alert(formatText(t('deleteErrorTemplate', 'Error deleting recording: %s'), [failureMessage]));
        setIndividualDeleteButtonBusy(button, false);
    }

    async function deleteReviewRecording(postId) {
        if (state.processing || state.saving || state.deleting) return;
        if (frontendNavigationBlocked() || state.frontendUploads.has(postId)) return;

        const tab = state.activeTab;
        const reviewFile = document.querySelector(`.ll-review-file[data-post-id="${postId}"]`);
        if (!reviewFile) return;

        const data = state.reviewData.get(postId);
        const title = data ? data.recording.title : t('recordingFallbackLabel', 'this recording');

        if (!confirm(formatText(t('deleteSingleConfirmTemplate', 'Delete "%s"? This action cannot be undone.'), [title]))) {
            return;
        }

        const deleteBtn = reviewFile.querySelector('.ll-delete-review-btn');
        const shouldRestoreFocus = reviewFile.contains(document.activeElement);
        const focusTarget = shouldRestoreFocus
            ? getIndividualRemovalFocusTarget(reviewFile, '.ll-review-file', '.ll-delete-review-btn')
            : null;
        setIndividualDeleteButtonBusy(deleteBtn, true);
        setDeletingState(true);
        if (frontendWordsetId) reviewFile.querySelectorAll('audio').forEach(audio => audio.pause());
        announceDeleteStatus(formatText(t('deleteProgressTemplate', 'Deleting %1$d of %2$d...'), [0, 1]));

        let success = false;
        let failureMessage = t('deleteFailed', 'Failed to delete recording');
        try {
            success = await deleteRecordingById(postId);
        } catch (error) {
            console.error('Delete error:', error);
            failureMessage = error && error.message === 'audio_delete_timeout'
                ? t('deleteTimeout', 'Deletion timed out. It may still finish; retry this recording to confirm.')
                : (error && error.message ? error.message : failureMessage);
        } finally {
            setDeletingState(false);
        }

        if (success) {
            if (frontendWordsetId) {
                confirmFrontendProgress(tab, postId);
                resetFrontendReview();
                announceDeleteStatus(t('deleteSingleSuccess', 'Recording deleted.'));
                browseFrontendRecording(false);
                return;
            }
            state.reviewData.delete(postId);
            reviewFile.remove();
            updateReviewSaveButton();
            announceDeleteStatus(t('deleteSingleSuccess', 'Recording deleted.'));
            if (shouldRestoreFocus) {
                restoreFocusAfterIndividualRemoval(focusTarget);
            }
            if (state.reviewData.size === 0) {
                window.setTimeout(() => location.reload(), 300);
            }
            return;
        }

        announceDeleteStatus(formatText(
            t('deleteFailureRetryStatusTemplate', 'Deletion finished: %1$d deleted and %2$d failed. %3$d failed deletion(s) are ready to retry.'),
            [0, 1, 1]
        ));
        alert(formatText(t('deleteErrorTemplate', 'Error deleting recording: %s'), [failureMessage]));
        setIndividualDeleteButtonBusy(deleteBtn, false);
    }

    function removeReviewRecording(postId) {
        if (state.processing || state.saving || state.deleting) return;

        const reviewFile = document.querySelector(`.ll-review-file[data-post-id="${postId}"]`);
        if (!reviewFile) return;

        const data = state.reviewData.get(postId);
        const title = data ? data.recording.title : t('recordingFallbackLabel', 'this recording');

        if (!confirm(formatText(t('removeFromBatchConfirmTemplate', 'Remove "%s" from this batch? It will remain unprocessed.'), [title]))) {
            return;
        }

        // Update the authoritative batch immediately. The visual transition is
        // deliberately secondary so Delete All can never snapshot this item.
        state.reviewData.delete(postId);
        updateReviewSaveButton();

        const reducedMotion = typeof window.matchMedia === 'function'
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const removalDelayMs = reducedMotion ? 0 : 300;
        if (reducedMotion) {
            reviewFile.style.transition = 'none';
        } else {
            reviewFile.style.transition = 'all 0.3s ease';
            reviewFile.style.opacity = '0';
            reviewFile.style.transform = 'translateY(-10px)';
        }
        reviewFile.setAttribute('aria-hidden', 'true');
        reviewFile.querySelectorAll('button, input, select, audio').forEach(control => {
            control.disabled = true;
        });

        const batchIsEmpty = state.reviewData.size === 0;

        setTimeout(() => {
            reviewFile.remove();
            if (batchIsEmpty) {
                location.reload();
            }
        }, removalDelayMs);
    }

    async function deleteAllReviewRecordings() {
        if (state.processing || state.saving || state.deleting) return;

        const count = state.reviewData.size;
        if (count === 0) return;

        if (!confirm(formatText(t('deleteSelectedConfirmTemplate', 'Delete %d recording(s)? This action cannot be undone.'), [count]))) {
            return;
        }

        const deleteBtn = document.getElementById('ll-delete-all-review');
        const postIds = Array.from(state.reviewData.keys());
        let deleted = 0;
        let failed = 0;
        let completed = 0;

        setDeletingState(true);
        announceDeleteStatus(formatText(
            t('deleteProgressTemplate', 'Deleting %1$d of %2$d...'),
            [completed, postIds.length]
        ));
        if (deleteBtn) {
            deleteBtn.disabled = true;
            deleteBtn.textContent = formatText(
                t('deleteProgressTemplate', 'Deleting %1$d of %2$d...'),
                [completed, postIds.length]
            );
        }

        try {
            await runBoundedDeleteQueue(postIds, (postId, success) => {
                completed++;
                if (success) {
                    deleted++;
                    state.reviewData.delete(postId);
                    const reviewFile = document.querySelector(`.ll-review-file[data-post-id="${postId}"]`);
                    if (reviewFile) {
                        reviewFile.remove();
                    }
                } else {
                    failed++;
                }
                if (deleteBtn) {
                    deleteBtn.textContent = formatText(
                        t('deleteProgressTemplate', 'Deleting %1$d of %2$d...'),
                        [completed, postIds.length]
                    );
                }
                announceDeleteStatus(formatText(
                    t('deleteProgressTemplate', 'Deleting %1$d of %2$d...'),
                    [completed, postIds.length]
                ));
            });
        } finally {
            setDeletingState(false);
            updateReviewSaveButton();
        }

        if (failed === 0) {
            const message = formatText(t('deleteAllSuccessTemplate', 'Successfully deleted %d recording(s)'), [deleted]);
            announceDeleteStatus(message);
            alert(message);
            location.reload();
            return;
        }

        const message = formatText(t('deletePartialTemplate', 'Deleted %1$d recording(s). Failed to delete %2$d.'), [deleted, failed]);
        announceDeleteStatus(formatText(
            t('deleteFailureRetryStatusTemplate', 'Deletion finished: %1$d deleted and %2$d failed. %3$d failed deletion(s) are ready to retry.'),
            [deleted, failed, state.reviewData.size]
        ));
        alert(message);
        if (deleteBtn) {
            deleteBtn.disabled = false;
            deleteBtn.textContent = formatText(
                t('deleteRetryTemplate', 'Retry %d failed deletion(s)'),
                [state.reviewData.size]
            );
        }
    }

    function escapeHtml(text) {
        return String(text || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getRecordingTypeIcon(slug) {
        if (slug && state.recordingTypeIcons[slug]) {
            return state.recordingTypeIcons[slug];
        }
        return state.recordingTypeIcons.default || '';
    }

    function getRecordingTypeDisplay(type) {
        if (!type || typeof type !== 'object') {
            return '';
        }
        if (type.label) {
            return String(type.label);
        }
        const icon = type.icon || getRecordingTypeIcon(type.slug);
        const label = type.name || type.slug || '';
        return icon ? `${icon} ${label}` : String(label);
    }

    function renderRecordingTypeSelect(selectedType, postId) {
        const options = [];

        if (state.recordingTypes.length === 0) {
            options.push(`<option value="">${escapeHtml(t('recordingTypeNoneFound', 'No recording types found'))}</option>`);
        } else {
            options.push(`<option value="">${escapeHtml(t('recordingTypeSelectPlaceholder', 'Select type'))}</option>`);
            state.recordingTypes.forEach(type => {
                const isSelected = type.slug === selectedType;
                const display = getRecordingTypeDisplay(type);
                options.push(`<option value="${escapeHtml(type.slug)}" ${isSelected ? 'selected' : ''}>${escapeHtml(display)}</option>`);
            });

            const slugExists = state.recordingTypes.some(type => type.slug === selectedType);
            if (selectedType && !slugExists) {
                const fallbackType = {
                    slug: selectedType,
                    name: selectedType,
                    icon: getRecordingTypeIcon(selectedType)
                };
                options.push(`<option value="${escapeHtml(selectedType)}" selected>${escapeHtml(getRecordingTypeDisplay(fallbackType))}</option>`);
            }
        }

        return `
            <label class="ll-recording-type-label">
                <span${frontendWordsetId ? ' class="screen-reader-text"' : ''}>${escapeHtml(t('recordingTypeLabel', 'Recording Type'))}</span>
                <select class="ll-recording-type-select" data-post-id="${postId}">
                    ${options.join('')}
                </select>
            </label>
        `;
    }

    function announceReviewSaveStatus(message) {
        const status = document.getElementById('ll-save-status');
        if (status) status.textContent = message;
    }

    function updateReviewSaveButton() {
        const button = document.getElementById('ll-save-all');
        if (!button) return;
        if (frontendWordsetId) {
            const data = state.reviewData.values().next().value;
            const uploading = data && state.frontendUploads.has(Number(data.recording.id));
            button.disabled = !data || uploading || state.processing || state.deleting || data.previewUpdating || data.previewFailed ||
                state.frontendUploads.size >= frontendUploadLimit;
            if (data) {
                const remove = reviewSaveRow(data.recording.id)?.querySelector('.ll-delete-review-btn');
                if (remove) remove.disabled = uploading || state.deleting || state.processing;
            }
            return;
        }
        button.disabled = state.saving || state.deleting || state.reviewData.size === 0;
        button.textContent = state.retryingSaves
            ? formatText(t('saveRetryTemplate', 'Retry remaining (%d)'), [state.reviewData.size])
            : t('saveButtonDefault', 'Save All Changes');
    }

    function reviewSaveRow(postId) {
        return document.querySelector(`.ll-review-file[data-post-id="${postId}"]`);
    }

    function showReviewSaveError(postId, message, keepSettings) {
        const row = reviewSaveRow(postId);
        const error = row?.querySelector('.ll-review-save-error');
        if (error) {
            error.textContent = message;
            error.hidden = false;
        }
        row?.querySelectorAll('.ll-file-options input, .ll-recording-type-select').forEach(control => {
            control.disabled = keepSettings || (frontendWordsetId && control.classList.contains('ll-file-noise') &&
                !(window.OfflineAudioContext || window.webkitOfflineAudioContext));
        });
    }

    function removeSavedReviewRecording(postId) {
        state.reviewData.delete(postId);
        reviewSaveRow(postId)?.remove();
        const item = document.querySelector(`.ll-recording-item[data-id="${postId}"]`);
        if (item) {
            item.classList.add('ll-processed');
            const checkbox = item.querySelector('.ll-recording-checkbox');
            if (checkbox) checkbox.disabled = true;
        }
    }

    function resetFrontendReview() {
        const review = document.getElementById('ll-review-interface');
        const files = document.getElementById('ll-review-files-container');
        // Retry must also be available between recordings and when the queue is empty.
        const feedback = files?.querySelector('.ll-frontend-upload-feedback');
        if (feedback) review.before(feedback);
        files?.querySelectorAll('audio').forEach(audio => {
            audio.pause();
            if (audio.src.startsWith('blob:')) URL.revokeObjectURL(audio.src);
        });
        files?.replaceChildren();
        files?.removeAttribute('aria-busy');
        review?.classList.remove('is-loading');
        announceReviewSaveStatus('');
        state.reviewData.clear();
        state.retryingSaves = false;
        if (review) review.style.display = 'none';
        document.querySelectorAll('.ll-queue-items[hidden]').forEach(items => { items.hidden = false; });
    }

    function browseFrontendRecording(advance) {
        const list = getQueueList(state.activeTab);
        if (!list) return;

        const history = state.frontendHistory[state.activeTab];
        const page = Math.max(1, parseInt(list.dataset.page, 10) || 1);
        if (!advance) {
            // Skip and Delete move the successor into this slot.
            for (const key of history.keys()) {
                if (key >= page) history.delete(key);
            }
            state.frontendLookahead = null;
        }
        const hasMore = list.dataset.hasMore === 'true';
        if (advance && state.activeTab === 'reprocess' && !hasMore) {
            history.clear();
            list.dataset.loaded = 'false';
            list.dataset.page = '1';
            list.dataset.cursor = '';
            state.queueCursors.reprocess = new Map([[1, '']]);
            setActiveTab('queue');
            return;
        }
        loadQueuePage(state.activeTab, advance && hasMore ? page + 1 : page, {
            focus: true, visit: advance && hasMore, afterLast: advance && !hasMore, afterReview: true
        });
    }

    function confirmDiscardFrontendReview() {
        const data = state.reviewData.values().next().value;
        const wordEditor = document.querySelector('.ll-review-file .ll-word-title-block.is-editing');
        return !(data?.frontendDirty || data?.saveForm || frontendWordEditorHasChanges(wordEditor)) ||
            confirm(t('frontendDiscardPreview', 'Leave this recording without saving the preview?'));
    }

    function frontendWordEditorHasChanges(editor) {
        if (!editor) return false;
        const values = getWordBlockValues(editor);
        return editor.querySelector('.ll-word-title-input').value.trim() !== values.wordText ||
            editor.querySelector('.ll-word-translation-input').value.trim() !== values.translationText;
    }

    function leaveFrontendReview() {
        if (frontendNavigationBlocked() || !confirmDiscardFrontendReview()) return;
        resetFrontendReview();
        getQueueList(state.activeTab)?.querySelector('.ll-frontend-process-recording')?.focus({ preventScroll: true });
    }

    async function deferFrontendRecording(postId) {
        const data = state.reviewData.get(postId);
        const row = reviewSaveRow(postId);
        if (!data || data.recording.approval || !row || frontendNavigationBlocked() || !confirmDiscardFrontendReview()) return;

        const tab = state.activeTab;
        const error = row.querySelector('.ll-review-save-error');
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), queueRequestTimeoutMs);
        state.deferring = true;
        setProcessingState(true);
        updateReviewSaveButton();
        row.inert = true;
        row.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(window.llAudioProcessor.ajaxUrl, {
                method: 'POST',
                body: scopedRequestParams({
                    action: 'll_audio_processor_defer_recording',
                    nonce: window.llAudioProcessor.nonce,
                    tab,
                    post_id: String(postId),
                    save_base: data.recording.saveBase
                }),
                signal: controller.signal
            });
            const result = await response.json();
            if (!response.ok || !result?.success || Number(result.data?.id) !== postId) {
                throw new Error('defer_failed');
            }
        } catch {
            if (error) {
                error.classList.add('ll-frontend-skip-error');
                error.textContent = t('frontendSkipFailed', 'Could not skip this recording. Try again or refresh the queue.');
                error.hidden = false;
            }
            return;
        } finally {
            window.clearTimeout(timeout);
            row.inert = false;
            row.removeAttribute('aria-busy');
            state.deferring = false;
            setProcessingState(false);
            updateReviewSaveButton();
        }

        resetFrontendReview();
        browseFrontendRecording(false);
    }

    function initFrontendUploadFeedback(dialog) {
        const review = dialog.querySelector('#ll-review-interface');
        if (!review) return;
        const feedback = document.createElement('div');
        feedback.className = 'll-frontend-upload-feedback';
        feedback.hidden = true;
        const status = document.createElement('p');
        status.id = 'll-frontend-upload-error';
        status.setAttribute('role', 'status');
        const retry = document.createElement('button');
        retry.id = 'll-frontend-retry-upload';
        retry.type = 'button';
        retry.addEventListener('click', () => {
            state.frontendUploads.forEach(upload => { upload.error = ''; });
            updateFrontendUploadFeedback();
            scheduleFrontendUploads();
        });
        feedback.append(status, retry);
        review.before(feedback);
    }

    function updateFrontendUploadFeedback() {
        const uploads = [...state.frontendUploads.values()];
        const errors = uploads.filter(upload => upload.error);
        // Keep routine saves in the header so their completion cannot move the review buttons.
        const saving = state.frontendProgress?.saving;
        if (saving) {
            const message = t('saveButtonSaving', 'Saving...');
            saving.textContent = uploads.length && !errors.length
                ? message + (uploads.length > 1 ? ' (' + uploads.length + ')' : '')
                : '';
        }
        const status = document.getElementById('ll-frontend-upload-error');
        const retry = document.getElementById('ll-frontend-retry-upload');
        if (status && retry) {
            status.parentElement.hidden = !errors.length;
            if (errors.length) {
                const { data, error } = errors[0];
                status.textContent = data.recording.title + ' · ' + error;
                retry.textContent = errors.length > 1
                    ? formatText(t('saveRetryTemplate', 'Retry remaining (%d)'), [errors.length])
                    : t('queueRetry', 'Retry');
            }
        }
        syncBeforeUnloadGuard();
        updateReviewSaveButton();
    }

    function scheduleFrontendUploads() {
        if (state.frontendUploadRunning || ![...state.frontendUploads.values()].some(upload => !upload.error)) return;

        state.frontendUploadRunning = true;
        // Give the browser a frame before preparing audio on the main thread. A
        // timer still starts uploads if the browser throttles animation frames.
        let started = false;
        const start = () => {
            if (started) return;
            started = true;
            flushFrontendUploads();
        };
        const deadline = window.setTimeout(start, 80);
        window.requestAnimationFrame(() => {
            window.clearTimeout(deadline);
            window.setTimeout(start, 0);
        });
    }

    async function flushFrontendUploads() {
        try {
            for (const [postId, upload] of state.frontendUploads) {
                if (upload.error) continue;
                try {
                    upload.error = await saveProcessedAudio(postId, upload.data) || '';
                } catch (error) {
                    console.error('Could not confirm the recording save:', error);
                    upload.error = t('saveUnconfirmed', 'The server could not confirm this save. Retry to check or finish saving it.');
                }
                if (!upload.error) {
                    if (upload.data.nextSaveBase) upload.recording.saveBase = upload.data.nextSaveBase;
                    state.frontendUploads.delete(postId);
                    confirmFrontendProgress(upload.tab, postId);
                    Object.entries(state.queueRecordings).forEach(([tab, recordings]) => {
                        if ((tab === upload.tab && recordings.length === 0) ||
                            recordings.some(recording => recording !== upload.recording && Number(recording.id) === postId)) {
                            const list = getQueueList(tab);
                            if (list) list.dataset.loaded = 'false';
                        }
                    });
                    announceDeleteStatus(t('frontendSaved', 'Recording saved.'));
                }
                updateFrontendUploadFeedback();
            }
        } finally {
            state.frontendUploadRunning = false;
            continueFrontendQueue();
            scheduleFrontendUploads();
        }
    }

    async function saveFrontendRecording() {
        if (frontendNavigationBlocked() || state.frontendUploads.size >= frontendUploadLimit) return;
        const entry = state.reviewData.entries().next().value;
        if (!entry) return;
        const [postId, data] = entry;
        if (data.previewUpdating || data.previewFailed || state.frontendUploads.has(postId)) return;

        const wordEditor = reviewSaveRow(postId)?.querySelector('.ll-word-title-block.is-editing');
        if (frontendWordEditorHasChanges(wordEditor)) {
            await saveWordDetailsFromBlock(wordEditor);
            if (wordEditor.classList.contains('is-editing') || state.reviewData.get(postId) !== data ||
                data.previewUpdating || data.previewFailed) return;
        }

        const { length, sampleRate } = data.originalBuffer;
        data.recording.approval = {
            length, sampleRate, trimStart: data.trimStart, trimEnd: data.trimEnd, options: { ...data.options }
        };
        data.recording.recordingType = data.selectedRecordingType || data.recording.recordingType;
        state.frontendUploads.set(postId, {
            error: '',
            tab: state.activeTab,
            recording: data.recording,
            data: {
                recording: { ...data.recording },
                options: { ...data.options },
                selectedRecordingType: data.selectedRecordingType,
                processedBuffer: data.processedBuffer,
                originalBuffer: { length, sampleRate },
                trimStart: data.trimStart,
                trimEnd: data.trimEnd
            }
        });
        resetFrontendReview();
        updateFrontendUploadFeedback();
        browseFrontendRecording(true);
        scheduleFrontendUploads();
    }

    async function saveAllProcessedAudio() {
        if (state.saving || state.deleting || state.processing || state.reviewData.size === 0) return;

        const saveBtn = document.getElementById('ll-save-all');
        const cancelBtn = document.getElementById('ll-cancel-review');
        if (!saveBtn || !cancelBtn) return;

        const items = Array.from(state.reviewData);
        const total = items.length;
        const saveConfirmTemplate = t('saveConfirmTemplate', 'Save %d processed audio file(s)?');
        if (!confirm(formatText(saveConfirmTemplate, [total]))) return;

        setSavingState(true);
        showSaveOverlay(total);
        announceReviewSaveStatus('');
        saveBtn.disabled = true;
        cancelBtn.disabled = true;
        saveBtn.textContent = t('saveButtonSaving', 'Saving...');

        try {
            for (const [index, [postId, data]] of items.entries()) {
                const title = data.recording.title;
                const savingTemplate = t('saveStatusTemplate', 'Saving: %1$s (%2$d/%3$d)');
                const message = formatText(savingTemplate, [title, index + 1, total]);
                setSaveOverlayState(message, index, total);

                const error = await saveProcessedAudio(postId, data);
                if (error === null) {
                    removeSavedReviewRecording(postId);
                } else {
                    showReviewSaveError(postId, error, !!data.saveForm);
                }
                setSaveOverlayState(message, index + 1, total);
            }
        } finally {
            const remaining = state.reviewData.size;
            const saved = total - remaining;
            if (remaining === 0) {
                const successTemplate = t('saveSuccessTemplate', 'Success! Saved %1$d of %2$d files.');
                setSaveOverlayState(formatText(successTemplate, [saved, total]), total, total, 'success');
                setTimeout(() => {
                    setSavingState(false);
                    location.reload();
                }, 900);
            } else {
                const summary = t('saveReviewSummaryTemplate', '%1$d of %2$d recordings confirmed saved. %3$d need attention.');
                const message = formatText(summary, [saved, total, remaining]);
                announceReviewSaveStatus(message);
                setSavingState(false);
                hideSaveOverlay();
                state.retryingSaves = true;
                cancelBtn.disabled = false;
                updateReviewSaveButton();
                saveBtn.focus();
            }
        }
    }

    async function saveProcessedAudio(postId, data) {
        if (!data.saveForm) {
            try {
                let finalBuffer = data.processedBuffer;
                // The frontend saves the exact preview, which already applies loudness normalization.
                if (!frontendWordsetId && data.options.enableLoudness) finalBuffer = await normalizeLoudness(finalBuffer);
                data.saveForm = await buildProcessedAudioSaveForm(postId, data, finalBuffer);
            } catch (error) {
                console.error(`Failed to prepare ${data.recording.title} for saving:`, error);
                return t('savePrepareError', 'Could not prepare this recording. Try again.');
            }
        }

        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), saveRequestTimeoutMs);
        try {
            const response = await fetch(window.llAudioProcessor.ajaxUrl, {
                method: 'POST',
                body: data.saveForm,
                signal: controller.signal
            });
            const result = await response.json();
            const receipt = result?.data;
            if (response.ok && result?.success === true
                && receipt?.audio_post_id === postId
                && receipt?.save_request_id === data.saveForm.get('save_request_id')
                && typeof receipt?.file_path === 'string' && receipt.file_path !== '') {
                if (frontendWordsetId) data.nextSaveBase = receipt.save_base;
                return null;
            }

            if (result?.success === false) {
                const legacyRejection = response.status < 500 && typeof receipt === 'string';
                if (legacyRejection || receipt?.definitive === true) data.saveForm = null;
                const message = legacyRejection ? receipt : receipt?.message;
                if (typeof message === 'string' && message !== '') return message;
            }
        } catch (error) {
            console.error(`Could not confirm the save for ${data.recording.title}:`, error);
        } finally {
            clearTimeout(timer);
        }

        // Keep the exact upload and request ID until the server can confirm its outcome.
        return t('saveUnconfirmed', 'The server could not confirm this save. Retry to check or finish saving it.');
    }

    async function buildProcessedAudioSaveForm(postId, data, finalBuffer) {
        const { recording } = data;

        let audioBlob;
        let filename;

        if (window.lamejs) {
            audioBlob = await encodeToMP3(finalBuffer);
            filename = `${sanitizeFilename(recording.title)}_processed.mp3`;
        } else {
            audioBlob = audioBufferToWav(finalBuffer);
            filename = `${sanitizeFilename(recording.title)}_processed.wav`;
        }

        const formData = new FormData();
        formData.append('action', 'll_save_processed_audio');
        formData.append('nonce', window.llAudioProcessor.nonce);
        formData.append('post_id', postId);
        if (frontendWordsetId) formData.append('wordset_id', frontendWordsetId);
        formData.append('audio', audioBlob, filename);

        const recordingType = data.selectedRecordingType || data.recording.recordingType || '';
        formData.append('recording_type', recordingType);
        formData.append('trim_start', Math.max(0, parseInt(data.trimStart, 10) || 0));
        formData.append('trim_end', Math.max(0, parseInt(data.trimEnd, 10) || 0));
        formData.append('source_samples', data.originalBuffer ? Math.max(0, parseInt(data.originalBuffer.length, 10) || 0) : 0);
        formData.append('sample_rate', data.originalBuffer ? Math.max(0, parseInt(data.originalBuffer.sampleRate, 10) || 0) : 0);
        formData.append('enable_trim', data.options && data.options.enableTrim ? '1' : '0');
        formData.append('enable_noise', data.options && data.options.enableNoise ? '1' : '0');
        formData.append('enable_loudness', data.options && data.options.enableLoudness ? '1' : '0');
        formData.append('used_original_source', data.recording && data.recording.usesOriginalAudio ? '1' : '0');

        const requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)),
            byte => byte.toString(16).padStart(2, '0')).join('');
        formData.append('save_request_id', requestId);
        formData.append('save_base', recording.saveBase || '');
        return formData;
    }

    async function encodeToMP3(audioBuffer) {
        if (!window.lamejs) {
            await loadLameJS();
        }

        const channels = audioBuffer.numberOfChannels;
        const sampleRate = audioBuffer.sampleRate;
        const samples = audioBuffer.length;

        const left = new Int16Array(samples);
        const right = new Int16Array(samples);

        const leftChannel = audioBuffer.getChannelData(0);
        const rightChannel = channels > 1 ? audioBuffer.getChannelData(1) : leftChannel;

        for (let i = 0; i < samples; i++) {
            left[i] = Math.max(-32768, Math.min(32767, leftChannel[i] * 32767));
            right[i] = Math.max(-32768, Math.min(32767, rightChannel[i] * 32767));
        }

        const mp3encoder = new lamejs.Mp3Encoder(channels, sampleRate, 128);
        const mp3Data = [];
        const sampleBlockSize = 1152;

        for (let i = 0; i < samples; i += sampleBlockSize) {
            const leftChunk = left.subarray(i, i + sampleBlockSize);
            const rightChunk = right.subarray(i, i + sampleBlockSize);
            const mp3buf = mp3encoder.encodeBuffer(leftChunk, rightChunk);
            if (mp3buf.length > 0) {
                mp3Data.push(mp3buf);
            }
        }

        const mp3buf = mp3encoder.flush();
        if (mp3buf.length > 0) {
            mp3Data.push(mp3buf);
        }

        return new Blob(mp3Data, { type: 'audio/mp3' });
    }

    function loadLameJS() {
        return new Promise((resolve, reject) => {
            if (window.lamejs) {
                resolve();
                return;
            }

            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/lamejs@1.2.1/lame.min.js';
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    function sanitizeFilename(filename) {
        return filename
            .replace(/[^a-z0-9_\-]/gi, '_')
            .replace(/_{2,}/g, '_')
            .replace(/^_+|_+$/g, '');
    }

    function cancelReview() {
        if (state.saving || state.deleting) {
            return;
        }
        if (confirm(t('cancelReviewConfirm', 'Are you sure you want to cancel? All processing will be lost.'))) {
            location.reload();
        }
    }
})();
