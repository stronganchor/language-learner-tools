(function () {
    'use strict';

    const state = {
        recordings: [],
        selected: new Set(),
        processing: false,
        deleting: false,
        saving: false,
        audioContext: null,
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
    const i18n = (window.llAudioProcessor && window.llAudioProcessor.i18n && typeof window.llAudioProcessor.i18n === 'object')
        ? window.llAudioProcessor.i18n
        : {};
    const deleteConcurrency = Math.max(1, Math.min(8, parseInt(window.llAudioProcessor && window.llAudioProcessor.deleteConcurrency, 10) || 4));
    const deleteRequestTimeoutMs = Math.max(25, Math.min(120000, parseInt(window.llAudioProcessor && window.llAudioProcessor.deleteRequestTimeoutMs, 10) || 15000));
    const processRequestTimeoutMs = Math.max(25, Math.min(120000, parseInt(window.llAudioProcessor && window.llAudioProcessor.processRequestTimeoutMs, 10) || 30000));
    const saveRequestTimeoutMs = 45000;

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
        if (!state.saving && !state.deleting) {
            return undefined;
        }
        const warning = state.saving
            ? t('beforeUnloadWarning', 'Saving is still in progress. Leaving this page will interrupt uploads.')
            : t('deleteBeforeUnloadWarning', 'Deletion is still in progress. Leaving this page may interrupt it.');
        event.preventDefault();
        event.returnValue = warning;
        return warning;
    }

    function setSavingState(isSaving) {
        state.saving = !!isSaving;

        document.body.classList.toggle('ll-audio-save-in-progress', state.saving);
        const reviewFiles = document.getElementById('ll-review-files-container');
        if (reviewFiles) {
            reviewFiles.inert = state.saving;
        }

        if (state.saving) {
            document.querySelectorAll('.ll-audio-processor-wrap audio').forEach(audio => {
                try {
                    audio.pause();
                } catch (error) {
                    // no-op
                }
            });
            window.addEventListener('beforeunload', handleBeforeUnload);
        } else {
            window.removeEventListener('beforeunload', handleBeforeUnload);
        }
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

        if (state.deleting) {
            window.addEventListener('beforeunload', handleBeforeUnload);
        } else if (!state.saving) {
            window.removeEventListener('beforeunload', handleBeforeUnload);
        }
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

    function openWordEditor(block) {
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
        const inputEl = block.querySelector('.ll-word-title-input');
        if (inputEl) {
            inputEl.focus();
            inputEl.select();
        }
    }

    function closeWordEditor(block) {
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
    }

    async function saveWordDetails(parentWordId, wordText, translationText) {
        const response = await fetch(window.llAudioProcessor.ajaxUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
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

            getWordBlocks(parentWordId).forEach(closeWordEditor);
        } catch (error) {
            alert(error && error.message ? error.message : t('wordSaveFailed', 'Could not update word details.'));
        } finally {
            state.wordSavingWordIds.delete(parentWordId);
            setWordControlsDisabled(parentWordId, false);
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
        wireEventListeners();
        initTabs();
        localizeRecordingDates();
        enhanceSplitWordLinks();
        updateSelectedCount();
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
            link.addEventListener('click', () => {
                const splitWordUrl = String(link.dataset.splitWordUrl || '').trim();
                const returnBaseUrl = String(link.dataset.returnBaseUrl || '').trim();

                if (!splitWordUrl || !returnBaseUrl) {
                    return;
                }

                try {
                    const tab = getSplitWordLinkTab(link);
                    const item = link.closest('.ll-recording-item');
                    const recordingId = item ? parseInt(item.dataset.id, 10) : 0;
                    const returnUrl = new URL(returnBaseUrl, window.location.origin);
                    const splitUrl = new URL(splitWordUrl, window.location.origin);

                    if (tab) {
                        returnUrl.searchParams.set('ll_ap_tab', tab);
                    }

                    if (Number.isInteger(recordingId) && recordingId > 0) {
                        returnUrl.searchParams.set('ll_ap_focus_recording', String(recordingId));
                    }

                    const list = link.closest('.ll-recordings-list');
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
    }

    function setActiveTab(tab, options = {}) {
        if (!tab) {
            return;
        }

        if (tab === state.activeTab) {
            ensureQueuePageLoaded(tab);
            return;
        }

        state.activeTab = tab;
        state.recordings = Array.isArray(state.queueRecordings[tab]) ? state.queueRecordings[tab] : [];

        document.querySelectorAll('.ll-audio-processor-tab').forEach(btn => {
            const isActive = btn.dataset.tab === tab;
            btn.classList.toggle('is-active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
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
        if (text) {
            text.textContent = message;
        }
        if (retry) {
            retry.hidden = mode !== 'error';
        }
    }

    function ensureQueuePageLoaded(tab) {
        const list = getQueueList(tab);
        if (!list) {
            return;
        }

        // Support fixture/legacy markup that already contains server-rendered cards.
        if (!list.querySelector('.ll-queue-items')) {
            wireRecordingCheckboxes(list);
            restoreReturnedRecordingFocus();
            return;
        }

        if (list.dataset.loaded !== 'true' && list.dataset.loading !== 'true') {
            loadQueuePage(tab, parseInt(list.dataset.page || '1', 10) || 1);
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
        const cursorMap = state.queueCursors[tab] instanceof Map
            ? state.queueCursors[tab]
            : new Map([[1, '']]);
        state.queueCursors[tab] = cursorMap;
        const currentDatasetPage = Math.max(1, parseInt(list.dataset.page || '1', 10) || 1);
        if (currentDatasetPage > 1 && !cursorMap.has(currentDatasetPage)) {
            cursorMap.set(currentDatasetPage, String(list.dataset.cursor || '').trim());
        }
        const requestCursor = page <= 1
            ? ''
            : (
                typeof options.cursor === 'string'
                    ? options.cursor
                    : String(cursorMap.get(page) || '').trim()
            );
        list.dataset.loading = 'true';
        list.dataset.loaded = 'false';
        clearSelections();
        items.innerHTML = '';
        items.setAttribute('aria-busy', 'true');
        if (pagination) {
            pagination.hidden = true;
        }
        setQueueStatus(list, t('queueLoading', 'Loading recordings...'), 'loading');

        try {
            const response = await fetch(window.llAudioProcessor.ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: new URLSearchParams({
                    action: 'll_audio_processor_load_queue_page',
                    nonce: window.llAudioProcessor.nonce,
                    tab,
                    page: String(page),
                    cursor: requestCursor
                })
            });
            const payload = await response.json();
            if (!response.ok || !payload || !payload.success || !payload.data) {
                throw new Error('queue_load_failed');
            }

            const data = payload.data;
            const recordings = Array.isArray(data.recordings) ? data.recordings : [];
            state.queueRecordings[tab] = recordings;
            if (state.activeTab === tab) {
                state.recordings = recordings;
            }

            items.innerHTML = typeof data.html === 'string' ? data.html : '';
            list.dataset.page = String(data.page || page);
            list.dataset.cursor = requestCursor;
            list.dataset.loaded = 'true';
            const hasMore = data.hasMore === true;
            const currentPage = Math.max(1, parseInt(data.page, 10) || page);
            const nextCursor = typeof data.nextCursor === 'string' ? data.nextCursor.trim() : '';
            cursorMap.set(currentPage, requestCursor);
            if (hasMore && nextCursor) {
                cursorMap.set(currentPage + 1, nextCursor);
            } else {
                cursorMap.delete(currentPage + 1);
            }
            const previous = list.querySelector('.ll-queue-page-previous');
            const next = list.querySelector('.ll-queue-page-next');
            const pageLabel = list.querySelector('.ll-queue-page-label');
            if (previous) {
                previous.disabled = currentPage <= 1;
            }
            if (next) {
                next.disabled = !hasMore;
            }
            if (pageLabel) {
                pageLabel.textContent = formatText(t('queuePageTemplate', 'Page %d'), [currentPage]);
            }
            if (pagination) {
                pagination.hidden = currentPage <= 1 && !hasMore;
            }

            if (recordings.length === 0) {
                setQueueStatus(list, getQueueEmptyMessage(tab), 'empty');
            } else {
                setQueueStatus(list, '', 'ready');
            }

            localizeRecordingDates(items);
            enhanceSplitWordLinks(items);
            wireRecordingCheckboxes(items);
            restoreReturnedRecordingFocus();

            const tabsWrapper = document.querySelector('.ll-audio-processor-tabs');
            const shouldFindFirstWorkTab = !options.skipAutoSelect
                && tab === 'queue'
                && currentPage === 1
                && recordings.length === 0
                && tabsWrapper
                && tabsWrapper.dataset.autoSelectWork === 'true';
            if (shouldFindFirstWorkTab) {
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
            setQueueStatus(list, t('queueLoadFailed', 'Could not load recordings. Please try again.'), 'error');
            return null;
        } finally {
            list.dataset.loading = 'false';
            items.removeAttribute('aria-busy');
        }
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

        if (enableTrim) {
            enableTrim.addEventListener('change', (e) => {
                state.globalOptions.enableTrim = e.target.checked;
            });
        }
        if (enableNoise) {
            enableNoise.addEventListener('change', (e) => {
                state.globalOptions.enableNoise = e.target.checked;
            });
        }
        if (enableLoudness) {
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
            if (e.target.closest && e.target.closest('.ll-queue-retry')) {
                if (queueList) {
                    loadQueuePage(queueList.dataset.tab || state.activeTab, parseInt(queueList.dataset.page || '1', 10) || 1);
                }
            } else if (e.target.closest && e.target.closest('.ll-queue-page-previous')) {
                if (queueList) {
                    const page = Math.max(1, (parseInt(queueList.dataset.page || '1', 10) || 1) - 1);
                    loadQueuePage(queueList.dataset.tab || state.activeTab, page);
                }
            } else if (e.target.closest && e.target.closest('.ll-queue-page-next')) {
                if (queueList) {
                    const page = (parseInt(queueList.dataset.page || '1', 10) || 1) + 1;
                    loadQueuePage(queueList.dataset.tab || state.activeTab, page);
                }
            } else if (e.target.id === 'll-save-all') {
                saveAllProcessedAudio();
            } else if (e.target.id === 'll-cancel-review') {
                cancelReview();
            } else if (e.target.id === 'll-delete-all-review') {
                deleteAllReviewRecordings();
            } else if (e.target.classList.contains('ll-remove-review-btn') || e.target.closest('.ll-remove-review-btn')) {
                const btn = e.target.classList.contains('ll-remove-review-btn') ? e.target : e.target.closest('.ll-remove-review-btn');
                const postId = parseInt(btn.dataset.postId);
                removeReviewRecording(postId);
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
                openWordEditor(block);
            } else if (e.target.classList.contains('ll-cancel-word-title-btn') || e.target.closest('.ll-cancel-word-title-btn')) {
                const btn = e.target.classList.contains('ll-cancel-word-title-btn') ? e.target : e.target.closest('.ll-cancel-word-title-btn');
                const block = btn.closest('.ll-word-title-block');
                closeWordEditor(block);
            } else if (e.target.classList.contains('ll-save-word-title-btn') || e.target.closest('.ll-save-word-title-btn')) {
                const btn = e.target.classList.contains('ll-save-word-title-btn') ? e.target : e.target.closest('.ll-save-word-title-btn');
                const block = btn.closest('.ll-word-title-block');
                saveWordDetailsFromBlock(block);
            }
        });

        document.addEventListener('change', (e) => {
            if (state.saving && e.target.closest('.ll-review-file')) return;
            if (e.target.classList.contains('ll-file-trim') ||
                e.target.classList.contains('ll-file-noise') ||
                e.target.classList.contains('ll-file-loudness')) {
                const container = e.target.closest('.ll-review-file');
                if (container) {
                    const postId = parseInt(container.dataset.postId);
                    const data = state.reviewData.get(postId);
                    if (data) {
                        updateProcessedAudio(postId, data);
                    }
                }
            } else if (e.target.classList.contains('ll-recording-type-select')) {
                const postId = parseInt(e.target.dataset.postId);
                const data = state.reviewData.get(postId);
                if (data) {
                    data.selectedRecordingType = e.target.value;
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
                closeWordEditor(block);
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

        const processBtn = document.getElementById('ll-process-selected');
        const statusDiv = document.getElementById('ll-processor-status');
        const progressBar = statusDiv.querySelector('.ll-progress-fill');
        const statusText = statusDiv.querySelector('.ll-status-text');

        if (statusDiv) statusDiv.style.display = 'block';
        if (!state.audioContext) {
            try {
                state.audioContext = new (window.AudioContext || window.webkitAudioContext)();
            } catch (error) {
                statusText.textContent = t('processingUnavailable', 'Audio processing is unavailable. Open this page in a browser that supports Web Audio and try again.');
                return;
            }
        }
        setProcessingState(true);
        if (processBtn) processBtn.disabled = true;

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

                state.reviewData.set(recording.id, {
                    recording: recording,
                    originalBuffer: processedData.originalBuffer,
                    processedBuffer: processedData.processedBuffer,
                    trimStart: processedData.trimStart,
                    trimEnd: processedData.trimEnd,
                    options: { ...state.globalOptions },
                    selectedRecordingType: recording.recordingType || ''
                });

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

    async function processAudioFile(url, options) {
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
        let originalBuffer;

        try {
            originalBuffer = await Promise.race([work, deadline]);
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
        let timeoutId;
        const deadline = new Promise((_, reject) => {
            timeoutId = window.setTimeout(() => {
                const error = new Error('audio_processing_timeout');
                error.code = 'audio_processing_timeout';
                reject(error);
            }, processRequestTimeoutMs);
        });
        try {
            return await Promise.race([offlineContext.startRendering(), deadline]);
        } finally {
            window.clearTimeout(timeoutId);
        }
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

    function showReviewInterface() {
        const reviewInterface = document.getElementById('ll-review-interface');
        const container = document.getElementById('ll-review-files-container');
        if (!reviewInterface || !container) return;

        state.retryingSaves = false;
        announceReviewSaveStatus('');
        updateReviewSaveButton();
        container.querySelectorAll('.ll-review-file').forEach(releaseReviewPlayback);
        container.replaceChildren();

        state.reviewData.forEach((data, postId) => {
            const fileDiv = createReviewFileElement(postId, data);
            container.appendChild(fileDiv);
        });

        const recordingsList = document.querySelector('.ll-recordings-list');
        const tabs = document.querySelector('.ll-audio-processor-tabs');
        const processorControls = document.querySelector('.ll-processor-controls');
        const processingOptions = document.querySelector('.ll-processing-options');

        if (recordingsList) {
            document.querySelectorAll('.ll-recordings-list').forEach(list => {
                list.style.display = 'none';
            });
        }
        if (tabs) tabs.style.display = 'none';
        if (processorControls) processorControls.style.display = 'none';
        if (processingOptions) processingOptions.style.display = 'none';

        reviewInterface.style.display = 'block';
        reviewInterface.scrollIntoView({ behavior: 'smooth' });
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
                                <span class="ll-word-title-display-text">
                                    <h3 class="ll-review-title ll-recording-title-text" dir="auto">${escapeHtml(wordText)}</h3>
                                    <span class="ll-recording-translation-text" dir="auto"${translationHidden}>${escapeHtml(translationText)}</span>
                                </span>
                                <button type="button" class="ll-edit-word-title-btn button-link">${escapeHtml(editWordButtonLabel)}</button>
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
                <div class="ll-review-header-actions">
                    <div class="ll-file-options">
                        <label>
                            <input type="checkbox" class="ll-file-trim" ${options.enableTrim ? 'checked' : ''}>
                            ${escapeHtml(t('trimLabel', 'Trim'))}
                        </label>
                        <label>
                            <input type="checkbox" class="ll-file-noise" ${options.enableNoise ? 'checked' : ''}>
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
                    <button class="ll-btn-secondary ll-remove-review-btn" data-post-id="${postId}" type="button" title="${escapeHtml(t('removeFromBatchTitle', 'Remove from this batch'))}">
                        ${escapeHtml(t('removeFromBatchButton', 'Remove'))}
                    </button>
                    <button class="button button-link-delete ll-delete-review-btn" data-post-id="${postId}" title="${escapeHtml(t('deleteRecordingTitle', 'Delete this recording'))}">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor">
                            <path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12zM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4z"/>
                        </svg>
                        ${escapeHtml(t('deleteRecordingButton', 'Delete'))}
                    </button>
                </div>
            </div>
            <p class="ll-review-save-error" hidden></p>
            <div class="ll-waveform-container" data-post-id="${postId}">
                <canvas class="ll-waveform-canvas"></canvas>
            </div>
            <div class="ll-playback-controls">
                <audio controls preload="auto"></audio>
            </div>
            <p class="notice notice-error inline ll-review-preview-error" role="status" hidden></p>
        `;

        setTimeout(() => {
            if (!div.isConnected || state.reviewData.get(postId) !== data) return;
            renderWaveform(div, originalBuffer, data.trimStart, data.trimEnd);
            if (!data.previewRender) {
                setupAudioPlayback(div, data.processedBuffer);
            }
            setupBoundaryDragging(div, postId, originalBuffer);
            setupWaveformResizeSync(div, postId, originalBuffer);
        }, 0);

        return div;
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
        const previousUrl = audio.getAttribute('src');
        const url = URL.createObjectURL(blob);
        audio.src = url;
        if (previousUrl?.startsWith('blob:')) {
            URL.revokeObjectURL(previousUrl);
        }
    }

    function releaseReviewPlayback(container) {
        const audio = container.querySelector('audio');
        const url = audio?.getAttribute('src');
        if (url?.startsWith('blob:')) {
            audio.removeAttribute('src');
            audio.load();
            URL.revokeObjectURL(url);
        }
    }

    function setupBoundaryDragging(container, postId, audioBuffer) {
        const waveformContainer = container.querySelector('.ll-waveform-container');
        if (!waveformContainer) return;

        const startBoundary = waveformContainer.querySelector('.ll-trim-boundary.ll-start');
        const endBoundary = waveformContainer.querySelector('.ll-trim-boundary.ll-end');
        if (!startBoundary || !endBoundary) return;

        let pointerId = null;
        let currentBoundary = null;
        let initialX = 0;
        let initialPercent = 0;
        let initialSample = 0;
        let waveformWidth = 0;

        waveformContainer.onpointerdown = (e) => {
            const boundary = e.target.closest('.ll-trim-boundary');
            if (state.saving || state.reviewData.get(postId)?.saveForm || !boundary || pointerId !== null || e.button !== 0) return;

            pointerId = e.pointerId;
            currentBoundary = boundary;
            initialX = e.clientX;
            initialPercent = parseFloat(boundary.style.left);
            initialSample = Number(boundary.dataset.position);
            waveformWidth = waveformContainer.getBoundingClientRect().width;
            waveformContainer.setPointerCapture(pointerId);
            waveformContainer.style.cursor = 'ew-resize';
            e.preventDefault();
        };

        waveformContainer.onpointermove = (e) => {
            if (state.saving || e.pointerId !== pointerId || !waveformWidth) return;

            // The user can grab anywhere on the grip without shifting the cut on contact.
            const percent = initialPercent + (e.clientX - initialX) / waveformWidth * 100;
            const isStart = currentBoundary === startBoundary;
            const otherBoundary = isStart ? endBoundary : startBoundary;
            const otherPercent = parseFloat(otherBoundary.style.left);
            const constrainedPercent = isStart
                ? Math.max(0, Math.min(percent, otherPercent - 1))
                : Math.min(100, Math.max(percent, otherPercent + 1));

            currentBoundary.style.left = constrainedPercent + '%';
            const samplePosition = Math.floor((constrainedPercent / 100) * audioBuffer.length);
            currentBoundary.dataset.position = samplePosition;

            updateTrimmedRegions(waveformContainer, startBoundary, endBoundary);
            e.preventDefault();
        };

        const restoreBoundary = () => {
            currentBoundary.style.left = initialPercent + '%';
            currentBoundary.dataset.position = initialSample;
            updateTrimmedRegions(waveformContainer, startBoundary, endBoundary);
        };

        waveformContainer.onpointerup = (e) => {
            if (e.pointerId !== pointerId) return;
            pointerId = null;
            waveformContainer.style.cursor = '';
            if (state.saving) {
                restoreBoundary();
                return;
            }
            const data = state.reviewData.get(postId);
            if (data && Number(currentBoundary.dataset.position) !== initialSample) {
                data.trimStart = Number(startBoundary.dataset.position);
                data.trimEnd = Number(endBoundary.dataset.position);
                data.manualBoundaries = true;
                updateProcessedAudio(postId, data);
            }
        };

        waveformContainer.onlostpointercapture = waveformContainer.onpointercancel = (e) => {
            if (e.pointerId !== pointerId) return;
            pointerId = null;
            waveformContainer.style.cursor = '';
            restoreBoundary();
        };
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

    function updateProcessedAudio(postId, data) {
        const container = document.querySelector(`.ll-review-file[data-post-id="${postId}"]`);
        const audioElement = container?.querySelector('audio');
        const previewError = container?.querySelector('.ll-review-preview-error');
        if (!audioElement || !previewError) return Promise.resolve(false);

        const enableTrim = container.querySelector('.ll-file-trim').checked;
        const enableNoise = container.querySelector('.ll-file-noise').checked;
        const enableLoudness = container.querySelector('.ll-file-loudness').checked;
        const shouldRedetectTrim = enableTrim && !data.manualBoundaries && !data.options?.enableTrim;
        const { trimStart: currentTrimStart, trimEnd: currentTrimEnd } = data;

        data.previewFailed = false;
        previewError.hidden = true;
        audioElement.style.opacity = '0.5';
        const renderIsCurrent = () => data.previewRender === render && state.reviewData.get(postId) === data && container.isConnected;
        const render = Promise.resolve().then(async () => {
            if (!renderIsCurrent()) return false;
            try {
                let trimStart = currentTrimStart;
                let trimEnd = currentTrimEnd;
                if (shouldRedetectTrim) {
                    const detected = detectSilenceBoundaries(data.originalBuffer);
                    trimStart = detected.start;
                    trimEnd = detected.end;
                }

                let processedBuffer = enableTrim ? trimSilence(data.originalBuffer, trimStart, trimEnd) : data.originalBuffer;
                if (enableNoise) {
                    processedBuffer = await reduceNoise(processedBuffer);
                    if (!renderIsCurrent()) return false;
                }
                if (enableLoudness) {
                    processedBuffer = await normalizeLoudness(processedBuffer);
                }
                if (!renderIsCurrent()) return false;

                setupAudioPlayback(container, processedBuffer);
                data.trimStart = trimStart;
                data.trimEnd = trimEnd;
                data.processedBuffer = processedBuffer;
                data.options = { enableTrim, enableNoise, enableLoudness };
                if (shouldRedetectTrim) {
                    renderWaveform(container, data.originalBuffer, trimStart, trimEnd);
                    setupBoundaryDragging(container, postId, data.originalBuffer);
                }
                return true;
            } catch (error) {
                if (renderIsCurrent()) {
                    data.previewFailed = true;
                    console.error('Error updating processed audio:', error);
                    previewError.textContent = error?.code === 'audio_processing_timeout'
                        ? t('requestTimedOut', 'The request timed out. Please try again.')
                        : formatText(t('processingErrorTemplate', 'Error processing %1$s: %2$s'), [
                            data.recording.title, error?.message || ''
                        ]);
                    previewError.hidden = false;
                }
                return false;
            } finally {
                if (renderIsCurrent()) audioElement.style.opacity = '1';
            }
        });
        data.previewRender = render;
        return render;
    }

    function audioBufferToWav(audioBuffer) {
        const numChannels = audioBuffer.numberOfChannels;
        const sampleRate = audioBuffer.sampleRate;
        const format = 1;
        const bitDepth = 16;
        const bytesPerSample = bitDepth / 8;
        const blockAlign = numChannels * bytesPerSample;

        const data = [];
        for (let i = 0; i < audioBuffer.length; i++) {
            for (let channel = 0; channel < numChannels; channel++) {
                const sample = Math.max(-1, Math.min(1, audioBuffer.getChannelData(channel)[i]));
                data.push(sample < 0 ? sample * 0x8000 : sample * 0x7FFF);
            }
        }

        const dataLength = data.length * bytesPerSample;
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
        for (let i = 0; i < data.length; i++) {
            view.setInt16(offset, data[i], true);
            offset += 2;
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
            body: new URLSearchParams({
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

        const item = document.querySelector(`.ll-recording-item[data-id="${postId}"]`);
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
            state.reviewData.delete(postId);
            releaseReviewPlayback(reviewFile);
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
        releaseReviewPlayback(reviewFile);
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
                        releaseReviewPlayback(reviewFile);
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
                <span>${escapeHtml(t('recordingTypeLabel', 'Recording Type'))}</span>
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
            control.disabled = keepSettings;
        });
    }

    function removeSavedReviewRecording(postId) {
        state.reviewData.delete(postId);
        const row = reviewSaveRow(postId);
        if (row) {
            releaseReviewPlayback(row);
            row.remove();
        }
        const item = document.querySelector(`.ll-recording-item[data-id="${postId}"]`);
        if (item) {
            item.classList.add('ll-processed');
            const checkbox = item.querySelector('.ll-recording-checkbox');
            if (checkbox) checkbox.disabled = true;
        }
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
                const rendered = data.previewFailed ? await updateProcessedAudio(postId, data) : await data.previewRender;
                if (rendered === false) return t('savePrepareError', 'Could not prepare this recording. Try again.');
                let finalBuffer = data.processedBuffer;
                if (data.options.enableLoudness) finalBuffer = await normalizeLoudness(finalBuffer);
                data.saveForm = await buildProcessedAudioSaveForm(postId, data, finalBuffer);
            } catch (error) {
                console.error(`Failed to prepare ${data.recording.title} for saving:`, error);
                return t('savePrepareError', 'Could not prepare this recording. Try again.');
            }
        }

        const controller = typeof AbortController === 'function' ? new AbortController() : null;
        let timer;
        try {
            const request = fetch(window.llAudioProcessor.ajaxUrl, {
                method: 'POST',
                body: data.saveForm,
                signal: controller?.signal
            });
            const {response, result} = await Promise.race([
                request.then(async response => ({response, result: await response.json()})),
                new Promise((_, reject) => {
                    timer = setTimeout(() => {
                        controller?.abort();
                        reject(new Error('audio_processor_save_timeout'));
                    }, saveRequestTimeoutMs);
                })
            ]);
            const receipt = result?.data;
            if (response.ok && result?.success === true
                && receipt?.audio_post_id === postId
                && receipt?.save_request_id === data.saveForm.get('save_request_id')
                && typeof receipt?.file_path === 'string' && receipt.file_path !== '') {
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
