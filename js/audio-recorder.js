(function () {
    'use strict';

    let mediaRecorder = null;
    let audioChunks = [];
    let currentImageIndex = 0;
    let exhaustedCategories = new Set();
    let recordingStartTime = 0;
    let timerInterval = null;
    let currentBlob = null;
    let newWordMode = false;
    let newWordStage = 'inactive';
    let newWordUsingPanel = false;
    let newWordPrepared = false;
    let newWordTranscriptionDone = false;
    let newWordTranscriptionInFlight = false;
    let newWordTranslationInFlight = false;
    let newWordAutoCancelled = false;
    let newWordTranscribeAbort = null;
    let newWordTranslateAbort = null;
    let newWordAutoHideTimer = null;
    let suppressNextScroll = false;
    let newWordCategoryTypeCache = {};
    let newWordCategoryTypeAbort = null;
    let newWordCategoryTypeRequest = null;
    let newWordCategoryTypeRequestGeneration = 0;
    let newWordLastSaved = { target: '', translation: '' };
    let newWordTextSavePromise = null;
    let newWordTextSaveTimer = null;
    let newWordTextSaveGeneration = 0;
    let newWordPreparationUncertain = false;
    let newWordSubmitInFlight = false;
    let newWordUploadTransition = false;
    let newWordPreparationRequest = null;
    let newWordTextRevision = '';
    let newWordTextConflict = null;
    let newWordTextRecoveryBusy = false;
    let newWordDraftBeforeRecording = {
        target: '',
        translation: '',
        targetManual: '',
        translationManual: ''
    };
    let lastTranslationSource = '';
    let activeRecordingControls = null;
    let savedExistingState = null;
    let lastNewWordCategory = null;
    let processingState = null;
    let processingAudioContext = null;
    let micLevelVisualizerState = null;
    let hiddenWordsPanelOpen = false;
    let uploadLockState = null;
    let displayLoadToken = 0;
    let categorySelectResizeBound = false;
    let categorySelectObserver = null;
    let categorySelectDocumentBound = false;
    let recordingStartToken = 0;
    let pendingRecordingStart = null;
    let pendingRecordingStop = null;
    let activeRecordingSession = null;
    let keepMicOn = false;
    let idleMic = null;
    const MIC_IDLE_TIMEOUT_MS = 60000;
    let recordingContextLock = null;
    let recordingContextMutationDepth = 0;
    const discardedRecordingSessions = new WeakSet();
    let categoryQueuePagination = null;
    let pendingCategoryQueuePageRequest = null;
    let categoryQueueRequestGeneration = 0;
    let categoryOverviewRequest = null;
    let categoryOverviewObserver = null;
    let categoryOverviewRetryTimer = 0;
    let categoryOverviewGeneration = '';
    let categoryOverviewNeedsSelection = false;
    let categoryOverviewRequiresReload = false;
    const completedCategoryOverviewSlugs = new Set();
    const RECORDER_DIALOG_FOCUSABLE_SELECTOR = [
        'a[href]',
        'button:not([disabled])',
        'input:not([disabled]):not([type="hidden"])',
        'select:not([disabled])',
        'textarea:not([disabled])',
        'audio[controls]',
        'video[controls]',
        '[tabindex]:not([tabindex="-1"])'
    ].join(',');
    let activeRecorderDialog = null;
    let recorderDialogFocusGuard = false;

    const images = window.ll_recorder_data?.images || [];
    const ajaxUrl = window.ll_recorder_data?.ajax_url;
    const nonce = window.ll_recorder_data?.nonce;
    const requireAll = !!window.ll_recorder_data?.require_all_types;
    const allowNewWords = !!window.ll_recorder_data?.allow_new_words;
    const i18n = window.ll_recorder_data?.i18n || {};
    const recorderView = String(window.ll_recorder_data?.view || 'category') === 'overview'
        ? 'overview'
        : 'category';
    const categoryOverviewConfig = (window.ll_recorder_data?.category_overview && typeof window.ll_recorder_data.category_overview === 'object')
        ? window.ll_recorder_data.category_overview
        : {};
    const categoryOverviewEnabled = !!categoryOverviewConfig.enabled;
    const categoryOverviewCatalogComplete = categoryOverviewConfig.catalog_complete !== false;
    const categoryOverviewShowAllCategories = categoryOverviewConfig.show_all_categories === true;
    categoryOverviewGeneration = String(categoryOverviewConfig.generation || '');
    const categoryOverviewBatchSize = Math.max(1, Math.min(20, parseInt(categoryOverviewConfig.batch_size, 10) || 6));
    const categoryOverviewMaxAutoRetries = Math.max(1, Math.min(30, parseInt(categoryOverviewConfig.max_auto_retries, 10) || 12));
    const requestLocale = String(window.ll_recorder_data?.sort_locale || '').trim();
    const localeSort = (window.LLToolsLocaleSort && typeof window.LLToolsLocaleSort.createTextComparer === 'function')
        ? window.LLToolsLocaleSort
        : null;
    const localeTextCompare = localeSort
        ? localeSort.createTextComparer(window.ll_recorder_data?.sort_locale || document.documentElement.lang || '')
        : function (left, right, options) {
            const a = String(left || '');
            const b = String(right || '');
            if (a === b) { return 0; }
            try {
                return a.localeCompare(b, undefined, Object.assign({
                    numeric: true,
                    sensitivity: 'base'
                }, (options && typeof options === 'object') ? options : {}));
            } catch (_) {
                return a < b ? -1 : (a > b ? 1 : 0);
            }
        };
    const autoProcessEnabled = !!window.ll_recorder_data?.auto_process_recordings;
    const preserveOriginalAudio = !!window.ll_recorder_data?.preserve_original_audio;
    const hasAssemblyAI = !!window.ll_recorder_data?.assembly_enabled;
    const hasDeepl = !!window.ll_recorder_data?.deepl_enabled;
    const recordingTypeOrder = Array.isArray(window.ll_recorder_data?.recording_type_order)
        ? window.ll_recorder_data.recording_type_order
        : ['isolation', 'introduction', 'question', 'sentence'];
    categoryQueuePagination = normalizeCategoryQueuePagination(
        window.ll_recorder_data?.category_queue,
        window.ll_recorder_data?.initial_category || ''
    );
    const recordingTypeIcons = (window.ll_recorder_data && typeof window.ll_recorder_data.recording_type_icons === 'object' && window.ll_recorder_data.recording_type_icons !== null)
        ? window.ll_recorder_data.recording_type_icons
        : {};
    const transcribePollAttemptsRaw = parseInt(window.ll_recorder_data?.transcribe_poll_attempts, 10);
    const transcribePollIntervalRaw = parseInt(window.ll_recorder_data?.transcribe_poll_interval_ms, 10);
    const transcribePollAttempts = Number.isFinite(transcribePollAttemptsRaw) && transcribePollAttemptsRaw > 0
        ? transcribePollAttemptsRaw
        : 20;
    const transcribePollIntervalMs = Number.isFinite(transcribePollIntervalRaw) && transcribePollIntervalRaw >= 250
        ? transcribePollIntervalRaw
        : 1200;
    const recordingStopDelayMsRaw = parseInt(window.ll_recorder_data?.stop_delay_ms, 10);
    const recordingStopDelayMs = Number.isFinite(recordingStopDelayMsRaw) && recordingStopDelayMsRaw >= 0
        ? recordingStopDelayMsRaw
        : 500;
    const uploadRequestTimeoutMsRaw = parseInt(window.ll_recorder_data?.upload_timeout_ms, 10);
    const uploadRequestTimeoutMs = Number.isFinite(uploadRequestTimeoutMsRaw) && uploadRequestTimeoutMsRaw >= 50
        ? uploadRequestTimeoutMsRaw
        : 120000;
    const verifyRequestTimeoutMsRaw = parseInt(window.ll_recorder_data?.verify_timeout_ms, 10);
    const verifyRequestTimeoutMs = Number.isFinite(verifyRequestTimeoutMsRaw) && verifyRequestTimeoutMsRaw >= 50
        ? verifyRequestTimeoutMsRaw
        : 20000;
    const requestTimeoutMsRaw = parseInt(window.ll_recorder_data?.request_timeout_ms, 10);
    const requestTimeoutMs = Number.isFinite(requestTimeoutMsRaw) && requestTimeoutMsRaw >= 50
        ? Math.min(120000, requestTimeoutMsRaw)
        : 30000;
    const newWordCategoryTypeRequestTimeoutMs = Math.min(120000, Math.max(50, verifyRequestTimeoutMs));
    const processingDefaults = {
        enableTrim: true,
        enableNoise: true,
        enableLoudness: true
    };
    let hiddenWords = Array.isArray(window.ll_recorder_data?.hidden_words)
        ? window.ll_recorder_data.hidden_words.slice()
        : [];

    function protectMaqafNoBreak(value) {
        const text = (value === null || value === undefined) ? '' : String(value);
        if (!text) { return ''; }
        if (text.indexOf('\u05BE') === -1 && text.indexOf('\u2060') === -1) { return text; }
        return text.replace(/\u2060*\u05BE\u2060*/gu, '\u2060\u05BE\u2060');
    }

    function normalizeImageRecordingTypeState(item) {
        if (!item || typeof item !== 'object') return item;
        const missingTypes = sortRecordingTypes(Array.isArray(item.missing_types) ? item.missing_types : []);
        const existingTypes = sortRecordingTypes(Array.isArray(item.existing_types) ? item.existing_types : []);
        const promptFromPayload = Array.isArray(item.prompt_types) && item.prompt_types.length
            ? sortRecordingTypes(item.prompt_types)
            : [];
        const promptTypes = promptFromPayload.length
            ? promptFromPayload
            : sortRecordingTypes(missingTypes.concat(existingTypes));
        const myExistingTypes = Array.isArray(item.my_existing_types)
            ? sortRecordingTypes(item.my_existing_types)
            : [];
        const recordingPrompts = (item.recording_prompts && typeof item.recording_prompts === 'object' && !Array.isArray(item.recording_prompts))
            ? item.recording_prompts
            : {};
        const normalizedPrompts = {};
        Object.keys(recordingPrompts).forEach(slug => {
            const key = String(slug || '').trim();
            const text = String(recordingPrompts[slug] || '').trim();
            if (key && text) {
                normalizedPrompts[key] = text;
            }
        });

        item.missing_types = missingTypes;
        item.existing_types = existingTypes;
        item.prompt_types = promptTypes;
        item.my_existing_types = promptTypes.length
            ? sortRecordingTypes(myExistingTypes.filter(slug => promptTypes.includes(slug)))
            : myExistingTypes;
        item.recording_prompts = normalizedPrompts;
        return item;
    }

    images.forEach(normalizeImageRecordingTypeState);

    if (images.length === 0 && !allowNewWords && hiddenWords.length === 0 && !categoryQueuePagination?.hasMore && !categoryOverviewEnabled) return;

    const icons = {
        record: '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="white"><circle cx="12" cy="12" r="8"/></svg>',
        stop: '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="white"><rect x="6" y="6" width="12" height="12" rx="2"/></svg>',
        loading: '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="none"><circle cx="12" cy="12" r="8" stroke="white" stroke-opacity="0.35" stroke-width="3"/><path d="M20 12a8 8 0 0 0-8-8" stroke="white" stroke-linecap="round" stroke-width="3"/></svg>',
        check: '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="white"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>',
        redo: '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="white"><path d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/></svg>',
        skip: '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="white"><path d="M6 18l8.5-6L6 6v12zM16 6v12h2V6h-2z"/></svg>',
        play: '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>',
        hide: '<svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" fill="none"><path d="M6 32 C14 26, 22 22, 32 22 C42 22, 50 26, 58 32 C50 38, 42 42, 32 42 C22 42, 14 38, 6 32Z" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><circle cx="32" cy="32" r="7" fill="currentColor"/><path d="M16 16 L48 48" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"/></svg>',
        unhide: '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="currentColor"><path d="M12 5c5.8 0 9.8 4.6 11.3 6.8a1 1 0 0 1 0 1.1C21.8 15 17.8 19.5 12 19.5S2.2 15 0.7 12.9a1 1 0 0 1 0-1.1C2.2 9.6 6.2 5 12 5Zm0 2C7.5 7 4.2 10.4 2.8 12 4.2 13.6 7.5 17 12 17s7.8-3.4 9.2-5C19.8 10.4 16.5 7 12 7Zm0 2.2a2.8 2.8 0 1 1 0 5.6 2.8 2.8 0 0 1 0-5.6Z"/></svg>',
    };

    function runRecorderWhenDomReady(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback, { once: true });
            return;
        }

        // Optimizers can inject this footer asset after DOMContentLoaded. Defer
        // one task so the IIFE finishes initializing its constants first.
        window.setTimeout(callback, 0);
    }

    runRecorderWhenDomReady(init);

    function appendRequestLocale(formData) {
        if (!formData || !requestLocale) return;
        formData.append('ll_locale', requestLocale);
    }

    function normalizePositiveInteger(value, fallback) {
        const parsed = parseInt(value, 10);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : fallback;
    }

    function normalizeCategoryQueuePagination(raw, fallbackCategory) {
        if (!raw || typeof raw !== 'object') return null;
        const category = String(raw.category || fallbackCategory || '').trim();
        const page = normalizePositiveInteger(raw.page, 1);
        const perPage = normalizePositiveInteger(raw.per_page || raw.perPage, 0);

        return {
            category,
            page,
            perPage,
            nextPage: normalizePositiveInteger(raw.next_page || raw.nextPage, page + 1),
            cursorToken: String(raw.cursor_token || raw.cursorToken || ''),
            isContinuation: !!(raw.is_continuation || raw.isContinuation),
            resetQueue: !!(raw.reset_queue || raw.resetQueue),
            cursorRebased: !!(raw.cursor_rebased || raw.cursorRebased),
            hasMore: !!(raw.has_more || raw.hasMore),
            count: normalizePositiveInteger(raw.count, 0),
            countIsLowerBound: !!(raw.count_is_lower_bound || raw.countIsLowerBound)
        };
    }

    function setCategoryQueuePagination(raw, fallbackCategory) {
        categoryQueuePagination = normalizeCategoryQueuePagination(raw, fallbackCategory);
        if (window.ll_recorder_data) {
            window.ll_recorder_data.category_queue = raw || null;
        }
        return categoryQueuePagination;
    }

    function hasCategoryQueueContinuation(category) {
        if (!categoryQueuePagination?.hasMore) return false;
        const requestedCategory = String(category || '').trim();
        return !requestedCategory
            || !categoryQueuePagination.category
            || categoryQueuePagination.category === requestedCategory;
    }

    function isCategoryQueueRequestGenerationCurrent(generation) {
        return generation === categoryQueueRequestGeneration;
    }

    function isCategoryQueueRequestCurrent(category, generation) {
        if (!isCategoryQueueRequestGenerationCurrent(generation)) return false;
        const selectedCategory = String(
            window.llRecorder?.categorySelect?.value || categoryQueuePagination?.category || ''
        ).trim();
        return selectedCategory === String(category || '').trim();
    }

    function staleCategoryQueueLoadResult() {
        return { stale: true, resetQueue: false };
    }

    function appendRecordingCategoryRequest(formData, category, page, cursorToken) {
        formData.append('action', 'll_get_images_for_recording');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('category', category);
        formData.append('category_page', String(Math.max(1, page || 1)));
        formData.append('wordset_ids', JSON.stringify(window.ll_recorder_data?.wordset_ids || []));
        formData.append('include_types', window.ll_recorder_data?.include_types || '');
        formData.append('exclude_types', window.ll_recorder_data?.exclude_types || '');
        if (cursorToken) {
            formData.append('queue_cursor', String(cursorToken));
        }
    }

    function fetchWithDeadline(url, options = {}, timeoutMs = requestTimeoutMs) {
        const requestOptions = { ...options };
        const upstreamSignal = requestOptions.signal || null;
        const controller = typeof AbortController === 'function' ? new AbortController() : null;
        let upstreamAbort = null;
        let timeoutId = null;

        if (controller) {
            requestOptions.signal = controller.signal;
            if (upstreamSignal) {
                upstreamAbort = () => controller.abort();
                if (upstreamSignal.aborted) {
                    controller.abort();
                } else {
                    upstreamSignal.addEventListener('abort', upstreamAbort, { once: true });
                }
            }
        }

        const timeoutPromise = new Promise((resolve, reject) => {
            timeoutId = window.setTimeout(() => {
                if (controller) controller.abort();
                const error = new Error(i18n.request_failed || 'Request failed');
                error.name = 'TimeoutError';
                reject(error);
            }, Math.max(50, Math.min(120000, Number(timeoutMs) || requestTimeoutMs)));
        });

        return Promise.race([
            fetch(url, requestOptions),
            timeoutPromise,
        ]).finally(() => {
            if (timeoutId !== null) window.clearTimeout(timeoutId);
            if (upstreamSignal && upstreamAbort) {
                upstreamSignal.removeEventListener('abort', upstreamAbort);
            }
        });
    }

    function fetchJsonWithDeadline(url, options = {}, timeoutMs = requestTimeoutMs) {
        const requestOptions = { ...options };
        const upstreamSignal = requestOptions.signal || null;
        const controller = typeof AbortController === 'function' ? new AbortController() : null;
        let upstreamAbort = null;
        let timeoutId = null;

        if (controller) {
            requestOptions.signal = controller.signal;
            if (upstreamSignal) {
                upstreamAbort = () => controller.abort();
                if (upstreamSignal.aborted) {
                    controller.abort();
                } else {
                    upstreamSignal.addEventListener('abort', upstreamAbort, { once: true });
                }
            }
        }

        const requestPromise = (async () => {
            const response = await fetch(url, requestOptions);
            const payload = await response.json();
            return { response, payload };
        })();
        const timeoutPromise = new Promise((resolve, reject) => {
            timeoutId = window.setTimeout(() => {
                if (controller) controller.abort();
                const error = new Error(i18n.request_failed || 'Request failed');
                error.name = 'TimeoutError';
                reject(error);
            }, Math.max(50, Math.min(120000, Number(timeoutMs) || requestTimeoutMs)));
        });

        return Promise.race([requestPromise, timeoutPromise]).finally(() => {
            if (timeoutId !== null) window.clearTimeout(timeoutId);
            if (upstreamSignal && upstreamAbort) {
                upstreamSignal.removeEventListener('abort', upstreamAbort);
            }
        });
    }

    function fetchCommitSensitiveRequest(url, options = {}) {
        // A browser timeout or abort cannot cancel PHP after it has started.
        // These requests create a draft, start a billable external job, or
        // persist editable text, so an automatic retry could duplicate work or
        // let an older write land after a newer edit. Keep them unbounded until
        // the server provides an atomic idempotency/sequence ledger.
        return fetch(url, options);
    }

    async function requestRecordingCategoryPage(category, page, cursorToken) {
        const formData = new FormData();
        appendRecordingCategoryRequest(formData, category, page, cursorToken);

        const { response, payload } = await fetchJsonWithDeadline(ajaxUrl, { method: 'POST', body: formData });
        if (!response.ok) {
            const error = new Error(`HTTP ${response.status}: ${response.statusText}`);
            const message = getAjaxErrorMessage(payload);
            if (message) error.llToolsUserMessage = message;
            throw error;
        }

        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            throw new Error(i18n.invalid_response || 'Server returned invalid response format');
        }

        return payload;
    }

    function recorderServerError(payload, fallback = '') {
        const error = new Error('recorder_request_failed');
        error.llToolsUserMessage = getAjaxErrorMessage(payload, fallback);
        return error;
    }

    function getRecorderReadErrorMessage(error) {
        return error?.llToolsUserMessage || i18n.category_read_failed || i18n.switch_failed_message || i18n.request_failed || '';
    }

    function getRecorderMutationErrorMessage(error, fallback) {
        return error?.llToolsUserMessage || fallback || i18n.request_failed || '';
    }

    function applyRecordingCategoryPagePayload(payload, category, replace) {
        if (typeof payload?.hide_recorder_text === 'boolean') {
            window.ll_recorder_data.hide_recorder_text = payload.hide_recorder_text;
            window.ll_recorder_data.hide_name = payload.hide_recorder_text;
        } else if (typeof payload?.hide_name === 'boolean') {
            window.ll_recorder_data.hide_recorder_text = payload.hide_name;
            window.ll_recorder_data.hide_name = payload.hide_name;
        }

        const pagination = payload?.pagination || null;
        const resetQueue = !!(pagination?.reset_queue || pagination?.resetQueue);
        const shouldReplace = !!replace || resetQueue;
        const newImages = Array.isArray(payload?.images) ? payload.images : [];
        newImages.forEach(normalizeImageRecordingTypeState);
        if (shouldReplace) {
            images.length = 0;
        }
        images.push(...newImages);
        if (resetQueue) {
            currentImageIndex = 0;
        }
        window.ll_recorder_data.images = images;
        setCategoryQueuePagination(pagination, category);

        const newTypes = sortRecordingTypes(payload?.recording_types || []);
        if (shouldReplace || newTypes.length > 0) {
            updateRecordingTypeOptions(newTypes);
        }

        if (window.llRecorder?.totalNum) {
            window.llRecorder.totalNum.textContent = String(images.length);
        }

        return {
            images: newImages,
            resetQueue
        };
    }

    async function loadNextCategoryQueuePage(requestGeneration = categoryQueueRequestGeneration) {
        const el = window.llRecorder;
        const category = String(el?.categorySelect?.value || categoryQueuePagination?.category || '').trim();
        if (!category || !categoryQueuePagination || categoryQueuePagination.category !== category || !categoryQueuePagination.hasMore) {
            return false;
        }

        if (!isCategoryQueueRequestCurrent(category, requestGeneration)) {
            return staleCategoryQueueLoadResult();
        }

        if (
            pendingCategoryQueuePageRequest
            && pendingCategoryQueuePageRequest.category === category
            && pendingCategoryQueuePageRequest.generation === requestGeneration
        ) {
            return pendingCategoryQueuePageRequest.promise;
        }

        const requestState = {
            category,
            generation: requestGeneration,
            promise: null
        };
        requestState.promise = (async () => {
            const requestedContinuations = new Set();
            let resetQueue = false;

            while (hasCategoryQueueContinuation(category)) {
                if (!isCategoryQueueRequestCurrent(category, requestGeneration)) {
                    return staleCategoryQueueLoadResult();
                }
                showStatus(i18n.loading_more_category || 'Loading more words in this category...', 'info');
                const nextPage = Math.max(1, categoryQueuePagination.nextPage || (categoryQueuePagination.page + 1));
                const cursorToken = categoryQueuePagination.cursorToken;
                const continuationKey = `${nextPage}\u0000${cursorToken}`;
                if (requestedContinuations.has(continuationKey)) {
                    throw new Error(i18n.invalid_response || 'Server returned invalid response format');
                }
                requestedContinuations.add(continuationKey);

                const data = await requestRecordingCategoryPage(category, nextPage, cursorToken);
                if (!isCategoryQueueRequestCurrent(category, requestGeneration)) {
                    return staleCategoryQueueLoadResult();
                }
                if (!data?.success) {
                    const error = new Error('recorder_category_read_failed');
                    error.llToolsUserMessage = getAjaxErrorMessage(data);
                    throw error;
                }

                const appliedPage = applyRecordingCategoryPagePayload(data.data || {}, category, false);
                resetQueue = resetQueue || appliedPage.resetQueue;
                if (appliedPage.images.length > 0) {
                    return { resetQueue };
                }
            }

            return false;
        })();
        pendingCategoryQueuePageRequest = requestState;

        try {
            return await requestState.promise;
        } catch (err) {
            if (!isCategoryQueueRequestCurrent(category, requestGeneration)) {
                return staleCategoryQueueLoadResult();
            }
            console.error('Category page load error:', err);
            showStatus(getRecorderReadErrorMessage(err), 'error');
            return null;
        } finally {
            if (pendingCategoryQueuePageRequest === requestState) {
                pendingCategoryQueuePageRequest = null;
            }
        }
    }

    function init() {
        setupElements();
        setupFocusedWorkspace();
        hiddenWords = normalizeHiddenWords(hiddenWords);
        renderHiddenWordsList();
        setupRecordingTypeChoices();
        setupWordsetSelector();
        setupCategorySelector();
        setupCategoryOverview();
        if (!categoryOverviewEnabled && document.querySelector('[data-ll-recording-remaining][aria-busy="true"]')) {
            refreshRecordingTotal(1000);
        }
        setupNewWordMode();
        if (recorderView === 'overview') {
            if (window.llRecorder?.mainScreen) window.llRecorder.mainScreen.style.display = 'none';
            if (window.llRecorder?.completeScreen) window.llRecorder.completeScreen.style.display = 'none';
        } else if (images.length > 0) {
            loadImage(0);
        } else if (hasCategoryQueueContinuation()) {
            loadImage(0);
        } else {
            showComplete();
        }
        setupEventListeners();

        if (window.llRecorder && window.llRecorder.recordBtn) {
            window.llRecorder.recordBtn.innerHTML = icons.record;
        }
        if (window.llRecorder && window.llRecorder.newWordRecordBtn) {
            window.llRecorder.newWordRecordBtn.innerHTML = icons.record;
        }
        if (window.llRecorder && window.llRecorder.reviewRedoBtn) {
            window.llRecorder.reviewRedoBtn.innerHTML = icons.redo;
        }
        if (window.llRecorder && window.llRecorder.reviewSubmitBtn) {
            window.llRecorder.reviewSubmitBtn.innerHTML = icons.check;
        }
        if (window.llRecorder && window.llRecorder.newWordRedoBtn) {
            window.llRecorder.newWordRedoBtn.innerHTML = icons.redo;
        }
        if (window.llRecorder && window.llRecorder.newWordStartBtn) {
            window.llRecorder.newWordStartBtn.innerHTML = icons.check;
        }
        if (window.llRecorder && window.llRecorder.hideBtn) {
            window.llRecorder.hideBtn.innerHTML = icons.hide;
        }
        syncOverlayScrollLock();
    }

    function setupElements() {
        window.llRecorder = {
            interfaceRoot: document.querySelector('.ll-recording-interface'),
            workspace: document.querySelector('.ll-recorder-workspace'),
            image: document.getElementById('ll-current-image'),
            imageContainer: document.querySelector('.ll-recording-image-container'),
            title: document.getElementById('ll-image-title'),
            translation: document.getElementById('ll-image-translation'),
            recordBtn: document.getElementById('ll-record-btn'),
            hideBtn: document.getElementById('ll-hide-btn'),
            indicator: document.getElementById('ll-recording-indicator'),
            recordingLevelMeter: document.getElementById('ll-recording-meter'),
            timer: document.getElementById('ll-recording-timer'),
            playbackControls: document.getElementById('ll-playback-controls'),
            playbackAudio: document.getElementById('ll-playback-audio'),
            redoBtn: document.getElementById('ll-redo-btn'),
            submitBtn: document.getElementById('ll-submit-btn'),
            skipBtn: document.getElementById('ll-skip-btn'),
            status: document.getElementById('ll-upload-status'),
            hiddenToggleBtn: document.getElementById('ll-hidden-words-toggle'),
            hiddenCount: document.getElementById('ll-hidden-words-count'),
            hiddenOverlay: document.getElementById('ll-hidden-words-overlay'),
            hiddenBackdrop: document.getElementById('ll-hidden-words-backdrop'),
            hiddenPanel: document.getElementById('ll-hidden-words-panel'),
            hiddenList: document.getElementById('ll-hidden-words-list'),
            hiddenEmpty: document.getElementById('ll-hidden-words-empty'),
            hiddenCloseBtn: document.getElementById('ll-hidden-words-close'),
            currentNum: document.querySelector('.ll-current-num'),
            totalNum: document.querySelector('.ll-total-num'),
            completeScreen: document.querySelector('.ll-recording-complete'),
            completedCount: document.querySelector('.ll-completed-count'),
            mainScreen: document.querySelector('.ll-recording-main'),
            categorySelect: document.getElementById('ll-category-select'),
            categoryOverview: document.querySelector('[data-ll-recorder-category-overview]'),
            categoryOverviewGrid: document.querySelector('[data-ll-recorder-category-grid]'),
            categoryOverviewStatus: document.querySelector('[data-ll-recorder-category-status]'),
            categoryOverviewEmpty: document.querySelector('[data-ll-recorder-category-empty]'),
            categoryOverviewRetry: document.querySelector('[data-ll-recorder-category-retry]'),
            categoryOverviewMore: document.querySelector('[data-ll-recorder-category-more]'),
            wordsetSelect: document.getElementById('ll-wordset-select'),
            recordingTypeSelector: document.querySelector('.ll-recording-type-selector'),
            recordingTypeSelect: document.getElementById('ll-recording-type'),
            recordingTypeChoices: null,
            recordingPrompt: document.getElementById('ll-recording-prompt'),
            newWordToggle: document.getElementById('ll-new-word-toggle'),
            newWordOverlay: document.getElementById('ll-new-word-overlay'),
            newWordBackdrop: document.querySelector('.ll-new-word-overlay-backdrop'),
            newWordPanel: document.querySelector('.ll-new-word-panel'),
            newWordStatus: document.getElementById('ll-new-word-status'),
            newWordAutoStatus: document.getElementById('ll-new-word-auto-status'),
            newWordAutoIcon: document.querySelector('#ll-new-word-auto-status .ll-new-word-auto-icon'),
            newWordAutoSpinner: document.querySelector('#ll-new-word-auto-status .ll-new-word-auto-spinner'),
            newWordAutoCancel: document.getElementById('ll-new-word-auto-cancel'),
            newWordCategoryRow: document.getElementById('ll-new-word-category-row'),
            newWordCategory: document.getElementById('ll-new-word-category'),
            newWordCreateCategory: document.getElementById('ll-new-word-create-category'),
            newWordCategoryName: document.getElementById('ll-new-word-category-name'),
            newWordCreateFields: document.querySelector('.ll-new-word-create-fields'),
            newWordTypesWrap: document.querySelector('.ll-new-word-types'),
            newWordTextTarget: document.getElementById('ll-new-word-text-target'),
            newWordTextTranslation: document.getElementById('ll-new-word-text-translation'),
            newWordStartBtn: document.getElementById('ll-new-word-start'),
            newWordBackBtn: document.getElementById('ll-new-word-back'),
            newWordRecordBtn: document.getElementById('ll-new-word-record-btn'),
            newWordRecordingIndicator: document.getElementById('ll-new-word-recording-indicator'),
            newWordRecordingLevelMeter: document.getElementById('ll-new-word-recording-meter'),
            newWordRecordingTimer: document.getElementById('ll-new-word-recording-timer'),
            newWordRecordingType: document.getElementById('ll-new-word-recording-type'),
            newWordRecordingTypeLabel: document.getElementById('ll-new-word-recording-type-label'),
            newWordPlaybackControls: document.getElementById('ll-new-word-playback-controls'),
            newWordPlaybackAudio: document.getElementById('ll-new-word-playback-audio'),
            newWordRedoBtn: document.getElementById('ll-new-word-redo-btn'),
            processingReview: document.getElementById('ll-recording-review'),
            processingReviewOverlay: document.getElementById('ll-recording-review-overlay'),
            processingReviewBackdrop: document.querySelector('.ll-recording-review-overlay-backdrop'),
            processingReviewDialog: document.querySelector('.ll-recording-review-shell'),
            reviewContainer: document.getElementById('ll-review-files-container'),
            reviewRedoBtn: document.getElementById('ll-review-redo'),
            reviewSubmitBtn: document.getElementById('ll-review-submit'),
            uploadFeedback: document.getElementById('ll-upload-feedback'),
            uploadFeedbackLabel: document.getElementById('ll-upload-feedback-label'),
            uploadFeedbackValue: document.getElementById('ll-upload-feedback-value'),
            uploadProgressBar: document.getElementById('ll-upload-progress-bar'),
            uploadProgressFill: document.getElementById('ll-upload-progress-fill'),
        };
        if (window.llRecorder.interfaceRoot && !window.llRecorder.interfaceRoot.dataset.llRecordingContextGuard) {
            window.llRecorder.interfaceRoot.dataset.llRecordingContextGuard = '1';
            window.llRecorder.interfaceRoot.addEventListener('change', guardRecordingContextChange, true);
        }
    }

    function isOverlayVisible(element) {
        return !!element && !element.hasAttribute('hidden');
    }

    function isRecorderDialogFocusable(element) {
        if (!(element instanceof HTMLElement) || element.hasAttribute('disabled')) return false;
        if (element.closest('[hidden], [inert]')) return false;
        const styles = window.getComputedStyle(element);
        return styles.display !== 'none'
            && styles.visibility !== 'hidden'
            && element.getClientRects().length > 0;
    }

    function getRecorderDialogFocusables(dialog) {
        if (!(dialog instanceof HTMLElement)) return [];
        return Array.from(dialog.querySelectorAll(RECORDER_DIALOG_FOCUSABLE_SELECTOR))
            .filter(isRecorderDialogFocusable);
    }

    function focusRecorderDialog(dialog, preferLast, preferredTarget) {
        if (!(dialog instanceof HTMLElement)) return;
        const focusables = getRecorderDialogFocusables(dialog);
        const preferred = preferredTarget instanceof HTMLElement && isRecorderDialogFocusable(preferredTarget)
            ? preferredTarget
            : null;
        const target = preferred || (focusables.length
            ? (preferLast ? focusables[focusables.length - 1] : focusables[0])
            : dialog);
        try {
            target.focus({ preventScroll: true });
        } catch (_) {
            target.focus();
        }
    }

    function restoreRecorderDialogBackground(records) {
        (Array.isArray(records) ? records : []).forEach(record => {
            const element = record && record.element;
            if (!(element instanceof HTMLElement)) return;
            if (record.hadInert) {
                element.setAttribute('inert', record.inertValue || '');
            } else {
                element.removeAttribute('inert');
            }
            if (record.hadAriaHidden) {
                element.setAttribute('aria-hidden', record.ariaHiddenValue || '');
            } else {
                element.removeAttribute('aria-hidden');
            }
        });
    }

    function isolateRecorderDialogBackground(dialog, backdrop) {
        const records = [];
        let branch = dialog;
        while (branch instanceof HTMLElement && branch.parentElement) {
            const parent = branch.parentElement;
            Array.from(parent.children).forEach(sibling => {
                if (sibling === branch || sibling === backdrop) return;
                records.push({
                    element: sibling,
                    hadInert: sibling.hasAttribute('inert'),
                    inertValue: sibling.getAttribute('inert'),
                    hadAriaHidden: sibling.hasAttribute('aria-hidden'),
                    ariaHiddenValue: sibling.getAttribute('aria-hidden')
                });
                sibling.setAttribute('inert', '');
                sibling.setAttribute('aria-hidden', 'true');
            });
            if (parent === document.body) break;
            branch = parent;
        }
        return records;
    }

    function activateRecorderDialog(kind, dialog, opener, backdrop, initialFocus) {
        if (!(dialog instanceof HTMLElement)) return;
        if (activeRecorderDialog && activeRecorderDialog.dialog === dialog) {
            return;
        }
        if (activeRecorderDialog) {
            deactivateRecorderDialog(activeRecorderDialog.dialog, false);
        }
        activeRecorderDialog = {
            kind: String(kind || ''),
            dialog,
            opener: opener instanceof HTMLElement
                ? opener
                : (document.activeElement instanceof HTMLElement ? document.activeElement : null),
            isolation: isolateRecorderDialogBackground(dialog, backdrop)
        };
        focusRecorderDialog(dialog, false, initialFocus);
    }

    function deactivateRecorderDialog(dialog, restoreFocus = true, fallbackFocus = null) {
        if (!activeRecorderDialog || activeRecorderDialog.dialog !== dialog) return;
        const state = activeRecorderDialog;
        activeRecorderDialog = null;
        restoreRecorderDialogBackground(state.isolation);
        const focusTarget = isRecorderDialogFocusable(state.opener) && state.opener.isConnected
            ? state.opener
            : (isRecorderDialogFocusable(fallbackFocus) && fallbackFocus.isConnected ? fallbackFocus : null);
        if (restoreFocus && focusTarget) {
            try {
                focusTarget.focus({ preventScroll: true });
            } catch (_) {
                focusTarget.focus();
            }
        }
    }

    function containRecorderDialogFocus(event) {
        if (!activeRecorderDialog || recorderDialogFocusGuard) return;
        const dialog = activeRecorderDialog.dialog;
        if (!(dialog instanceof HTMLElement) || dialog.contains(event.target)) return;
        recorderDialogFocusGuard = true;
        focusRecorderDialog(dialog, false);
        recorderDialogFocusGuard = false;
    }

    function trapRecorderDialogTab(event) {
        if (!activeRecorderDialog || !event || event.key !== 'Tab') return false;
        const dialog = activeRecorderDialog.dialog;
        const focusables = getRecorderDialogFocusables(dialog);
        if (!focusables.length) {
            event.preventDefault();
            focusRecorderDialog(dialog, false);
            return true;
        }
        const active = document.activeElement;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (event.shiftKey && (active === first || !dialog.contains(active))) {
            event.preventDefault();
            focusRecorderDialog(dialog, true);
            return true;
        }
        if (!event.shiftKey && (active === last || !dialog.contains(active))) {
            event.preventDefault();
            focusRecorderDialog(dialog, false);
            return true;
        }
        return false;
    }

    function isAnyOverlayOpen() {
        const el = window.llRecorder;
        if (!el) return false;
        if (hiddenWordsPanelOpen) return true;
        if (isOverlayVisible(el.newWordOverlay)) return true;
        if (isOverlayVisible(el.processingReviewOverlay)) return true;
        return false;
    }

    function syncOverlayScrollLock() {
        const lock = !!window.llRecorder?.workspace?.hasAttribute('open') || isAnyOverlayOpen();
        const root = document.documentElement;
        const body = document.body;
        if (root) root.classList.toggle('ll-recorder-overlay-open', lock);
        if (body) body.classList.toggle('ll-recorder-overlay-open', lock);
    }

    function setupFocusedWorkspace() {
        const workspace = window.llRecorder.workspace;
        if (!workspace) return;
        const back = workspace.querySelector('[data-ll-recorder-category-back]');
        const menu = workspace.querySelector('.ll-recorder-workspace-menu');
        const toggle = menu?.querySelector('summary');

        if (typeof workspace.showModal === 'function') {
            workspace.removeAttribute('open');
            try {
                workspace.showModal();
            } catch (_) {
                workspace.setAttribute('open', '');
            }
        }
        workspace.addEventListener('cancel', event => {
            event.preventDefault();
            if (activeRecorderDialog) return;
            if (menu?.open) {
                menu.open = false;
                toggle?.focus();
            } else if (!isRecordingContextLocked() && !uploadLockState) {
                back?.click();
            }
        });
        workspace.addEventListener('pointerdown', event => {
            if (!activeRecorderDialog && menu?.open && !menu.contains(event.target)) {
                menu.open = false;
            }
        });
        menu?.addEventListener('toggle', () => {
            if (!menu.open) menu.querySelector('[data-ll-recording-history]')?.removeAttribute('open');
        });
    }

    function isNewWordPanelActive() {
        return newWordMode && newWordUsingPanel;
    }

    function getVisualizerBars(container) {
        return container ? Array.from(container.querySelectorAll('.ll-recording-meter-bar')) : [];
    }

    function getActiveControls() {
        const el = window.llRecorder;
        const isNewWord = isNewWordPanelActive();
        if (isNewWord) {
            return {
                isNewWordPanel: true,
                recordBtn: el.newWordRecordBtn,
                indicator: el.newWordRecordingIndicator,
                visualizer: el.newWordRecordingLevelMeter,
                visualizerBars: getVisualizerBars(el.newWordRecordingLevelMeter),
                timer: el.newWordRecordingTimer,
                playbackControls: el.newWordPlaybackControls,
                playbackAudio: el.newWordPlaybackAudio,
                redoBtn: el.newWordRedoBtn,
                skipBtn: null,
                hideBtn: null,
            };
        }
        return {
            isNewWordPanel: false,
            recordBtn: el.recordBtn,
            indicator: el.indicator,
            visualizer: el.recordingLevelMeter,
            visualizerBars: getVisualizerBars(el.recordingLevelMeter),
            timer: el.timer,
            playbackControls: el.playbackControls,
            playbackAudio: el.playbackAudio,
            redoBtn: el.redoBtn,
            skipBtn: el.skipBtn,
            hideBtn: el.hideBtn,
        };
    }

    function revokeAudioBlobUrl(audio) {
        if (!audio) return;
        const url = String(audio.dataset?.blobUrl || '');
        if (url) {
            try { URL.revokeObjectURL(url); } catch (_) { /* no-op */ }
            delete audio.dataset.blobUrl;
        }
        audio.removeAttribute('src');
    }

    function setAudioBlob(audio, blob) {
        if (!audio || !blob) return '';
        revokeAudioBlobUrl(audio);
        const url = URL.createObjectURL(blob);
        audio.dataset.blobUrl = url;
        audio.src = url;
        return url;
    }

    function revokeRecorderBlobUrls() {
        const el = window.llRecorder || {};
        revokeAudioBlobUrl(el.playbackAudio);
        revokeAudioBlobUrl(el.newWordPlaybackAudio);
        if (el.reviewContainer) {
            el.reviewContainer.querySelectorAll('audio').forEach(revokeAudioBlobUrl);
        }
    }

    function getRecordingContextElements() {
        const el = window.llRecorder || {};
        const elements = [
            el.categorySelect,
            el.wordsetSelect,
            el.recordingTypeSelect,
            el.newWordToggle,
            el.newWordBackBtn,
            el.newWordCategory,
            el.newWordCreateCategory,
            el.newWordCategoryName,
        ].filter(Boolean);

        if (el.newWordTypesWrap) {
            elements.push(...el.newWordTypesWrap.querySelectorAll('input, select, button'));
        }

        return Array.from(new Set(elements));
    }

    function lockRecordingContext() {
        if (recordingContextLock) return;

        const entries = new Map();
        getRecordingContextElements().forEach(element => {
            entries.set(element, {
                disabled: !!element.disabled,
                value: 'value' in element ? element.value : undefined,
                checked: 'checked' in element ? !!element.checked : undefined,
            });
            element.disabled = true;
        });
        recordingContextLock = { entries };
        renderRecordingTypeChoices();
        syncCategorySelectorUi();
    }

    function restoreLockedRecordingContextValues() {
        if (!recordingContextLock) return;

        recordingContextLock.entries.forEach((state, element) => {
            if (state.value !== undefined && 'value' in element) {
                element.value = state.value;
            }
            if (state.checked !== undefined && 'checked' in element) {
                element.checked = state.checked;
            }
            element.disabled = true;
        });
        renderRecordingTypeChoices();
        syncCategorySelectorUi();
    }

    function mutateLockedRecordingContext(callback) {
        recordingContextMutationDepth += 1;
        try {
            return callback();
        } finally {
            recordingContextMutationDepth = Math.max(0, recordingContextMutationDepth - 1);
        }
    }

    function syncLockedRecordingContextValues() {
        if (!recordingContextLock) return;

        recordingContextLock.entries.forEach((state, element) => {
            if (state.value !== undefined && 'value' in element) {
                state.value = element.value;
            }
            if (state.checked !== undefined && 'checked' in element) {
                state.checked = !!element.checked;
            }
            element.disabled = true;
        });
        renderRecordingTypeChoices();
        syncCategorySelectorUi();
    }

    function unlockRecordingContext() {
        if (!recordingContextLock) return;

        const lock = recordingContextLock;
        recordingContextLock = null;
        lock.entries.forEach((state, element) => {
            if (element && element.isConnected) {
                element.disabled = state.disabled;
            }
        });
        renderRecordingTypeChoices();
        syncCategorySelectorUi();
    }

    function guardRecordingContextChange(event) {
        if (
            recordingContextMutationDepth > 0
            || !recordingContextLock
            || !recordingContextLock.entries.has(event.target)
        ) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        restoreLockedRecordingContextValues();
    }

    function isRecordingContextLocked() {
        return !!recordingContextLock;
    }

    function resetMicLevelIndicator(controls) {
        if (!controls) {
            return;
        }

        const bars = Array.isArray(controls.visualizerBars) ? controls.visualizerBars : [];
        bars.forEach((bar) => {
            bar.style.setProperty('--level', '0');
        });

        if (controls.indicator) {
            controls.indicator.classList.remove('is-live');
            controls.indicator.style.removeProperty('--ll-recorder-activity');
        }
    }

    function stopMicLevelVisualizer(controls) {
        const state = micLevelVisualizerState;
        micLevelVisualizerState = null;

        if (state && state.rafId) {
            cancelAnimationFrame(state.rafId);
        }

        if (state && state.source && state.analyser) {
            try {
                state.source.disconnect(state.analyser);
            } catch (_) {
                // Ignore disconnect failures from already-detached nodes.
            }
        }

        if (state && state.audioContext && typeof state.audioContext.close === 'function') {
            state.audioContext.close().catch(() => {});
        }

        if (state && state.controls) {
            resetMicLevelIndicator(state.controls);
        }
        if (controls && (!state || controls !== state.controls)) {
            resetMicLevelIndicator(controls);
        }
    }

    function updateMicLevelVisualizer() {
        const state = micLevelVisualizerState;
        if (!state) {
            return;
        }

        if (!state.audioContext || state.audioContext.state === 'closed') {
            stopMicLevelVisualizer();
            return;
        }

        if (state.audioContext.state !== 'running') {
            state.rafId = requestAnimationFrame(updateMicLevelVisualizer);
            return;
        }

        state.analyser.getByteFrequencyData(state.frequencyData);
        state.analyser.getByteTimeDomainData(state.timeData);

        const slice = Math.max(1, Math.floor(state.frequencyData.length / state.bars.length));
        let sumSquares = 0;

        for (let i = 0; i < state.timeData.length; i++) {
            const deviation = state.timeData[i] - 128;
            sumSquares += deviation * deviation;
        }

        const rms = Math.min(1, Math.sqrt(sumSquares / state.timeData.length) / 36);
        let maxLevel = 0;

        for (let i = 0; i < state.bars.length; i++) {
            let sum = 0;
            for (let j = 0; j < slice; j++) {
                sum += state.frequencyData[(i * slice) + j] || 0;
            }

            const avg = sum / slice;
            const normalized = Math.max(0, (avg - 16) / 132);
            const combined = Math.min(1, (normalized * 0.7) + (rms * 1.08));
            const boosted = Math.min(1, combined * 1.78);
            const target = Math.pow(boosted, 1.08);
            const previous = state.levels[i] || 0;
            const smoothing = target > previous ? 0.52 : 0.22;
            const level = previous + ((target - previous) * smoothing);

            state.levels[i] = level;
            state.bars[i].style.setProperty('--level', level.toFixed(3));
            if (level > maxLevel) {
                maxLevel = level;
            }
        }

        if (state.controls && state.controls.indicator) {
            state.controls.indicator.style.setProperty('--ll-recorder-activity', maxLevel.toFixed(3));
        }

        state.rafId = requestAnimationFrame(updateMicLevelVisualizer);
    }

    function startMicLevelVisualizer(stream, controls) {
        stopMicLevelVisualizer(controls);

        if (!stream || !controls || !Array.isArray(controls.visualizerBars) || controls.visualizerBars.length === 0) {
            return;
        }

        const AudioContextCtor = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextCtor) {
            return;
        }

        try {
            const audioContext = new AudioContextCtor();
            const analyser = audioContext.createAnalyser();
            const source = audioContext.createMediaStreamSource(stream);

            analyser.fftSize = 256;
            analyser.smoothingTimeConstant = 0.72;
            source.connect(analyser);

            if (audioContext.state === 'suspended' && typeof audioContext.resume === 'function') {
                audioContext.resume().catch(() => {});
            }

            micLevelVisualizerState = {
                audioContext,
                analyser,
                source,
                controls,
                bars: controls.visualizerBars,
                levels: controls.visualizerBars.map(() => 0),
                frequencyData: new Uint8Array(analyser.frequencyBinCount),
                timeData: new Uint8Array(analyser.fftSize),
                rafId: 0,
            };

            if (controls.indicator) {
                controls.indicator.classList.add('is-live');
            }

            updateMicLevelVisualizer();
        } catch (error) {
            console.warn('Recorder mic visualizer unavailable:', error);
            stopMicLevelVisualizer(controls);
        }
    }

    function beginRecordingStartup(controls) {
        if (!controls || !controls.recordBtn || pendingRecordingStart) return 0;

        const token = ++recordingStartToken;
        pendingRecordingStart = { token, controls };
        lockRecordingContext();

        if (controls.isNewWordPanel) {
            clearNewWordStatus();
        }

        controls.recordBtn.disabled = true;
        controls.recordBtn.innerHTML = icons.loading;
        controls.recordBtn.classList.remove('recording', 'stopping');
        controls.recordBtn.classList.add('starting');
        resetMicLevelIndicator(controls);

        if (controls.indicator) {
            controls.indicator.classList.add('is-starting');
            controls.indicator.style.display = 'flex';
        }
        if (controls.timer) {
            controls.timer.textContent = i18n.recording_starting || 'Starting...';
        }
        if (controls.skipBtn) {
            controls.skipBtn.disabled = true;
        }
        if (controls.hideBtn) {
            controls.hideBtn.disabled = true;
        }
        if (controls.redoBtn) {
            controls.redoBtn.disabled = true;
        }

        return token;
    }

    function clearRecordingStartup(options = {}) {
        if (!pendingRecordingStart) return;

        const token = typeof options.token === 'number' ? options.token : null;
        if (token !== null && pendingRecordingStart.token !== token) {
            return;
        }

        const controls = pendingRecordingStart.controls;
        if (controls.recordBtn) {
            controls.recordBtn.classList.remove('starting');
            if (!options.keepIcon) {
                controls.recordBtn.innerHTML = icons.record;
            }
            if (!options.keepDisabled) {
                controls.recordBtn.disabled = false;
            }
        }
        if (controls.indicator) {
            controls.indicator.classList.remove('is-starting');
            if (!options.keepIndicator) {
                controls.indicator.style.display = 'none';
                controls.indicator.classList.remove('is-live');
            }
        }
        if (controls.timer && !options.keepIndicator) {
            controls.timer.textContent = '0:00';
        }
        if (!options.keepIndicator) {
            resetMicLevelIndicator(controls);
        }

        pendingRecordingStart = null;
    }

    function isRecordingStartupPending() {
        return !!pendingRecordingStart;
    }

    function clearPendingRecordingStop(options = {}) {
        if (!pendingRecordingStop) return;

        clearTimeout(pendingRecordingStop.timerId);

        const controls = pendingRecordingStop.controls;
        if (controls?.recordBtn) {
            controls.recordBtn.classList.remove('stopping');
            if (!options.keepDisabled) {
                controls.recordBtn.disabled = false;
            }
        }
        if (controls?.isNewWordPanel && window.llRecorder?.newWordBackBtn && !options.keepDisabled) {
            window.llRecorder.newWordBackBtn.disabled = false;
        }

        pendingRecordingStop = null;
    }

    function isRecordingStopPending() {
        return !!pendingRecordingStop;
    }

    function queueRecordingStop(controls) {
        if (!controls || pendingRecordingStop) return;

        if (controls.recordBtn) {
            controls.recordBtn.disabled = true;
            controls.recordBtn.classList.add('stopping');
        }
        if (controls.isNewWordPanel && window.llRecorder?.newWordBackBtn) {
            window.llRecorder.newWordBackBtn.disabled = true;
        }

        // Give speakers a brief grace window so an early tap does not clip the ending.
        pendingRecordingStop = {
            controls,
            timerId: window.setTimeout(() => {
                const pending = pendingRecordingStop;
                if (!pending) return;

                clearPendingRecordingStop({ keepDisabled: true });
                stopRecordingNow(pending.controls);
            }, recordingStopDelayMs)
        };
    }

    function isCompactCategoryViewport() {
        if (window.matchMedia) {
            try {
                return window.matchMedia('(max-width: 480px)').matches;
            } catch (_) { /* no-op */ }
        }
        return (window.innerWidth || document.documentElement.clientWidth || 0) <= 480;
    }

    function buildCompactCategoryOptionLabel(fullLabel) {
        const raw = String(fullLabel || '').trim();
        if (!raw) return '';

        const countMatch = raw.match(/\s+\(\d+\)$/u);
        const suffix = countMatch ? countMatch[0] : '';
        const base = countMatch ? raw.slice(0, -suffix.length).trim() : raw;
        const maxBaseLength = suffix ? 18 : 22;
        if (base.length <= maxBaseLength) {
            return base + suffix;
        }
        return base.slice(0, Math.max(0, maxBaseLength - 1)).trimEnd() + '…' + suffix;
    }

    function shouldUseCustomCategorySelector() {
        if (window.matchMedia) {
            try {
                return window.matchMedia('(max-width: 768px)').matches;
            } catch (_) { /* no-op */ }
        }
        return (window.innerWidth || document.documentElement.clientWidth || 0) <= 768;
    }

    function applyResponsiveCategorySelectLabels() {
        const el = window.llRecorder;
        const select = el && el.categorySelect;
        if (!select || !select.options) return;

        const useCompactLabels = isCompactCategoryViewport();
        Array.from(select.options).forEach(option => {
            if (!option) return;
            if (!option.dataset.llFullLabel) {
                option.dataset.llFullLabel = option.textContent || '';
            }
            const fullLabel = String(option.dataset.llFullLabel || '');
            option.textContent = useCompactLabels
                ? buildCompactCategoryOptionLabel(fullLabel)
                : fullLabel;
            option.title = fullLabel;
        });
    }

    function getCategorySelectorRoot() {
        const el = window.llRecorder;
        if (!el || !el.categorySelect || !el.categorySelect.closest) return null;
        return el.categorySelect.closest('.ll-category-selector');
    }

    function getMobileCategorySelector() {
        const root = getCategorySelectorRoot();
        if (!root || typeof root.querySelector !== 'function') return null;
        return root.querySelector('.ll-category-selector-mobile');
    }

    function closeMobileCategorySelector() {
        const mobile = getMobileCategorySelector();
        if (!mobile) return;
        const trigger = mobile.querySelector('.ll-category-selector-mobile__trigger');
        const panel = mobile.querySelector('.ll-category-selector-mobile__panel');
        mobile.classList.remove('is-open');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
        if (panel) panel.hidden = true;
    }

    function buildMobileCategorySelector() {
        const root = getCategorySelectorRoot();
        const el = window.llRecorder;
        const select = el && el.categorySelect;
        if (!root || !select) return null;

        let mobile = getMobileCategorySelector();
        if (mobile) return mobile;

        mobile = document.createElement('div');
        mobile.className = 'll-category-selector-mobile';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'll-category-selector-mobile__trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const triggerLabel = document.createElement('span');
        triggerLabel.className = 'll-category-selector-mobile__label';
        trigger.appendChild(triggerLabel);

        const triggerIcon = document.createElement('span');
        triggerIcon.className = 'll-category-selector-mobile__icon';
        triggerIcon.setAttribute('aria-hidden', 'true');
        triggerIcon.innerHTML = '<svg viewBox="0 0 20 20" focusable="false" aria-hidden="true"><path d="M5.25 7.5 10 12.25 14.75 7.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        trigger.appendChild(triggerIcon);

        const panel = document.createElement('div');
        panel.className = 'll-category-selector-mobile__panel';
        panel.hidden = true;

        const options = document.createElement('div');
        options.className = 'll-category-selector-mobile__options';
        options.setAttribute('role', 'listbox');
        panel.appendChild(options);

        trigger.addEventListener('click', function () {
            if (select.disabled) return;
            const shouldOpen = !mobile.classList.contains('is-open');
            closeMobileCategorySelector();
            if (!shouldOpen) return;
            mobile.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            panel.hidden = false;
        });

        panel.addEventListener('click', function (event) {
            const optionBtn = event.target && event.target.closest
                ? event.target.closest('.ll-category-selector-mobile__option')
                : null;
            if (!optionBtn || optionBtn.disabled) return;
            const value = String(optionBtn.getAttribute('data-category-value') || '');
            if (!value) {
                closeMobileCategorySelector();
                return;
            }
            if (value !== select.value) {
                select.value = value;
                closeMobileCategorySelector();
                syncCategorySelectorUi();
                select.dispatchEvent(new Event('change', { bubbles: true }));
                return;
            }
            closeMobileCategorySelector();
        });

        mobile.appendChild(trigger);
        mobile.appendChild(panel);
        root.appendChild(mobile);
        return mobile;
    }

    function syncCategorySelectorUi() {
        const el = window.llRecorder;
        const select = el && el.categorySelect;
        if (!select || !select.options) return;

        applyResponsiveCategorySelectLabels();
        const mobile = buildMobileCategorySelector();
        if (!mobile) return;

        const trigger = mobile.querySelector('.ll-category-selector-mobile__trigger');
        const triggerLabel = mobile.querySelector('.ll-category-selector-mobile__label');
        const optionsHost = mobile.querySelector('.ll-category-selector-mobile__options');
        const selectedOption = select.options[select.selectedIndex] || select.options[0] || null;
        const selectedFullLabel = selectedOption
            ? String(selectedOption.dataset.llFullLabel || selectedOption.textContent || selectedOption.value || '')
            : '';

        if (trigger) {
            trigger.disabled = !!select.disabled;
            trigger.title = selectedFullLabel;
            trigger.setAttribute('aria-label', selectedFullLabel);
        }
        if (triggerLabel) {
            triggerLabel.textContent = selectedFullLabel;
        }

        if (optionsHost) {
            optionsHost.innerHTML = '';
            Array.from(select.options).forEach(option => {
                if (!option) return;
                const fullLabel = String(option.dataset.llFullLabel || option.textContent || option.value || '');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'll-category-selector-mobile__option';
                btn.setAttribute('role', 'option');
                btn.setAttribute('data-category-value', option.value);
                btn.setAttribute('aria-selected', option.value === select.value ? 'true' : 'false');
                btn.textContent = fullLabel;
                btn.title = fullLabel;
                if (option.value === select.value) {
                    btn.classList.add('is-selected');
                }
                optionsHost.appendChild(btn);
            });
        }

        mobile.classList.toggle('is-disabled', !!select.disabled);
        mobile.classList.toggle('is-active', shouldUseCustomCategorySelector());
        if (!shouldUseCustomCategorySelector() || select.disabled) {
            closeMobileCategorySelector();
        }
        syncCategoryOverviewSelection();
    }

    function getCategoryOverviewPlaceholders() {
        const grid = window.llRecorder?.categoryOverviewGrid;
        return grid
            ? Array.from(grid.querySelectorAll('[data-ll-recorder-queue-summary-placeholder="true"]'))
            : [];
    }

    function getCategoryOverviewPlaceholder(slug) {
        const normalizedSlug = String(slug || '');
        return getCategoryOverviewPlaceholders().find(placeholder => (
            String(placeholder.getAttribute('data-recorder-queue-category') || '') === normalizedSlug
        )) || null;
    }

    function getLoadedCategoryOverviewCards() {
        const grid = window.llRecorder?.categoryOverviewGrid;
        return grid
            ? Array.from(grid.querySelectorAll('.ll-recorder-category-card[data-recorder-queue-category]'))
            : [];
    }

    function syncCategoryOverviewPlaceholderVisibility() {
        const el = window.llRecorder;
        const placeholders = getCategoryOverviewPlaceholders();
        placeholders.forEach((placeholder, index) => {
            placeholder.hidden = !categoryOverviewShowAllCategories && index >= 3;
        });
        if (el?.categoryOverviewMore) {
            el.categoryOverviewMore.hidden = categoryOverviewShowAllCategories || placeholders.length <= 3;
        }
    }

    function syncCategoryOverviewSelection() {
        const el = window.llRecorder;
        if (!el?.categoryOverviewGrid || !el.categorySelect) return;
        const selectedSlug = String(el.categorySelect.value || '');
        getLoadedCategoryOverviewCards().forEach(card => {
            const selected = String(card.getAttribute('data-recorder-queue-category') || '') === selectedSlug;
            card.classList.toggle('is-selected', selected);
            if (card.tagName === 'BUTTON') {
                card.setAttribute('aria-pressed', selected ? 'true' : 'false');
                card.disabled = !!el.categorySelect.disabled;
            } else {
                card.removeAttribute('aria-pressed');
            }
        });
    }

    function setCategoryOverviewState(state) {
        const el = window.llRecorder;
        if (!el?.categoryOverview) return;
        syncCategoryOverviewPlaceholderVisibility();
        const placeholders = getCategoryOverviewPlaceholders();
        const loadedCards = getLoadedCategoryOverviewCards();
        const hasExhaustedPlaceholders = placeholders.some(placeholder => (
            getCategoryOverviewRetryCount(placeholder) > categoryOverviewMaxAutoRetries
        ));
        const effectiveState = state === 'idle' && hasExhaustedPlaceholders ? 'error' : state;
        const isLoading = effectiveState === 'loading';
        const hasError = effectiveState === 'error';
        el.categoryOverview.classList.toggle('is-loading', isLoading);
        el.categoryOverview.classList.toggle('has-error', hasError);
        el.categoryOverview.setAttribute(
            'aria-busy',
            isLoading ? 'true' : 'false'
        );
        if (el.categoryOverviewStatus) {
            if (isLoading) {
                el.categoryOverviewStatus.textContent = i18n.category_overview_loading || '';
            } else if (hasError) {
                el.categoryOverviewStatus.textContent = i18n.category_overview_error || '';
            } else {
                el.categoryOverviewStatus.textContent = placeholders.length > 0
                    ? ''
                    : (i18n.category_overview_loaded || '');
            }
        }
        if (el.categoryOverviewRetry) {
            el.categoryOverviewRetry.hidden = !hasError;
            el.categoryOverviewRetry.disabled = isLoading;
        }
        if (el.categoryOverviewEmpty) {
            el.categoryOverviewEmpty.hidden = hasError
                || !categoryOverviewCatalogComplete
                || placeholders.length > 0
                || loadedCards.length > 0;
        }
    }

    function updateCategoryOverviewOption(card) {
        const select = window.llRecorder?.categorySelect;
        if (!select || !card) return;
        const slug = String(card.slug || '');
        if (!slug || completedCategoryOverviewSlugs.has(slug)) return;
        let option = Array.from(select.options).find(candidate => candidate.value === slug) || null;
        if (!option) {
            option = document.createElement('option');
            option.value = slug;
            select.appendChild(option);
        }
        const label = String(card.optionLabel || card.name || slug);
        option.dataset.llFullLabel = label;
        option.textContent = label;
        option.title = label;
        if (window.ll_recorder_data?.available_categories) {
            window.ll_recorder_data.available_categories[slug] = String(card.name || slug);
        }
    }

    function removeCategoryOverviewOption(slug) {
        const select = window.llRecorder?.categorySelect;
        const normalizedSlug = String(slug || '');
        if (!select || !normalizedSlug) return;
        const wasSelected = select.value === normalizedSlug;
        const option = Array.from(select.options).find(candidate => candidate.value === normalizedSlug) || null;
        if (option) option.remove();
        if (window.ll_recorder_data?.available_categories) {
            delete window.ll_recorder_data.available_categories[normalizedSlug];
        }
        if (wasSelected) {
            categoryOverviewNeedsSelection = true;
        }
    }

    function selectFirstLoadedCategoryOverviewCard() {
        if (!categoryOverviewNeedsSelection) return false;
        const el = window.llRecorder;
        const card = getLoadedCategoryOverviewCards()[0] || null;
        if (!el?.categorySelect || !card) return false;
        const slug = String(card.getAttribute('data-recorder-queue-category') || '');
        if (!slug) return false;
        categoryOverviewNeedsSelection = false;
        el.categorySelect.value = slug;
        el.categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    }

    function prepareCategoryOverviewCard(card) {
        const slug = String(card?.slug || '');
        const html = String(card?.html || '');
        const placeholder = getCategoryOverviewPlaceholder(slug);
        const existingCard = getLoadedCategoryOverviewCards().find(candidate => (
            candidate.getAttribute('data-recorder-queue-category') === slug
        )) || null;
        const replaceTarget = placeholder || existingCard;
        if (!slug || !html || !replaceTarget) return null;
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        const cardElement = template.content.firstElementChild;
        if (
            !cardElement
            || !cardElement.classList.contains('ll-recorder-category-card')
            || String(cardElement.getAttribute('data-recorder-queue-category') || '') !== slug
            || cardElement.tagName !== replaceTarget.tagName
            || (cardElement.tagName === 'A' && !String(cardElement.getAttribute('href') || '').trim())
        ) {
            return null;
        }
        return { slug, replaceTarget, cardElement };
    }

    function replaceCategoryOverviewCard(card, preparedCard = null) {
        const slug = String(card?.slug || '');
        const placeholder = getCategoryOverviewPlaceholder(slug);
        const existingCard = getLoadedCategoryOverviewCards().find(candidate => (
            candidate.getAttribute('data-recorder-queue-category') === slug
        )) || null;
        if (completedCategoryOverviewSlugs.has(slug)) {
            placeholder?.remove();
            existingCard?.remove();
            removeCategoryOverviewOption(slug);
            return false;
        }
        const prepared = preparedCard || prepareCategoryOverviewCard(card);
        if (!prepared) return false;
        const { replaceTarget, cardElement } = prepared;
        const activeElement = document.activeElement;
        const shouldRestoreFocus = activeElement === replaceTarget
            || (activeElement && replaceTarget.contains(activeElement));
        replaceTarget.replaceWith(cardElement);
        if (shouldRestoreFocus && typeof cardElement.focus === 'function') {
            try {
                cardElement.focus({ preventScroll: true });
            } catch (error) {
                cardElement.focus();
            }
        }
        updateCategoryOverviewOption(card);
        return true;
    }

    function categoryOverviewElementIsNearViewport(element) {
        if (!element || typeof element.getBoundingClientRect !== 'function') return false;
        if (element.hidden) return false;
        if (typeof element.getClientRects === 'function' && element.getClientRects().length === 0) return false;
        const rect = element.getBoundingClientRect();
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        return rect.top <= viewportHeight + 720 && rect.bottom >= -720;
    }

    function getCategoryOverviewRetryCount(placeholder) {
        return Math.max(
            0,
            parseInt(placeholder?.getAttribute('data-ll-recorder-queue-summary-retries'), 10) || 0
        );
    }

    function getCategoryOverviewRequestCandidates(options = {}) {
        const el = window.llRecorder;
        const selectedSlug = String(el?.categorySelect?.value || '');
        const placeholders = getCategoryOverviewPlaceholders().filter(placeholder => (
            placeholder.getAttribute('data-ll-recorder-queue-summary-loading') !== 'true'
        ));
        if (options.resetRetries) {
            placeholders.forEach(placeholder => {
                placeholder.removeAttribute('data-ll-recorder-queue-summary-retries');
            });
        }

        const requestable = placeholders.filter(placeholder => (
            getCategoryOverviewRetryCount(placeholder) <= categoryOverviewMaxAutoRetries
        ));
        const nearby = requestable.filter(categoryOverviewElementIsNearViewport);
        const selected = requestable.find(placeholder => (
            String(placeholder.getAttribute('data-recorder-queue-category') || '') === selectedSlug
        )) || null;
        const pool = nearby.slice();
        if (options.allowOffscreen && selected && !pool.includes(selected)) pool.unshift(selected);
        if (!pool.length && options.allowOffscreen) {
            pool.push(...requestable.slice(0, categoryOverviewBatchSize));
        }

        const documentOrder = new Map(placeholders.map((placeholder, index) => [placeholder, index]));
        return pool
            .sort((left, right) => {
                const retryDifference = getCategoryOverviewRetryCount(left) - getCategoryOverviewRetryCount(right);
                if (retryDifference !== 0) return retryDifference;
                const leftSelected = left === selected;
                const rightSelected = right === selected;
                if (leftSelected !== rightSelected) return leftSelected ? -1 : 1;
                return (documentOrder.get(left) || 0) - (documentOrder.get(right) || 0);
            })
            .slice(0, categoryOverviewBatchSize);
    }

    function observeNextCategoryOverviewPlaceholder() {
        if (categoryOverviewObserver) {
            categoryOverviewObserver.disconnect();
        }
        const placeholders = getCategoryOverviewPlaceholders().filter(placeholder => (
            getCategoryOverviewRetryCount(placeholder) <= categoryOverviewMaxAutoRetries
        ));
        if (!placeholders.length || categoryOverviewRequest) return;
        if (typeof window.IntersectionObserver !== 'function') {
            setCategoryOverviewState('idle');
            return;
        }
        categoryOverviewObserver = new window.IntersectionObserver(entries => {
            if (entries.some(entry => entry?.isIntersecting)) {
                requestCategoryOverviewBatch();
            }
        }, {
            root: null,
            rootMargin: '720px 0px',
            threshold: 0.01,
        });
        placeholders.forEach(placeholder => categoryOverviewObserver.observe(placeholder));
    }

    async function requestCategoryOverviewBatch(options = {}) {
        const el = window.llRecorder;
        if (!categoryOverviewEnabled || !el?.categoryOverview || categoryOverviewRequest) return;

        const requested = getCategoryOverviewRequestCandidates(options);
        if (!getCategoryOverviewPlaceholders().length) {
            setCategoryOverviewState('idle');
            return;
        }
        if (!requested.length) {
            setCategoryOverviewState('idle');
            observeNextCategoryOverviewPlaceholder();
            return;
        }
        const slugs = requested.map(placeholder => {
            placeholder.setAttribute('data-ll-recorder-queue-summary-loading', 'true');
            return String(placeholder.getAttribute('data-recorder-queue-category') || '');
        }).filter(Boolean);
        if (!slugs.length) return;

        if (categoryOverviewObserver) categoryOverviewObserver.disconnect();
        if (categoryOverviewRetryTimer) {
            clearTimeout(categoryOverviewRetryTimer);
            categoryOverviewRetryTimer = 0;
        }
        setCategoryOverviewState('loading');

        const formData = new FormData();
        formData.append('action', String(categoryOverviewConfig.action || 'll_tools_recorder_queue_summaries'));
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('wordset_ids', JSON.stringify(window.ll_recorder_data?.wordset_ids || []));
        formData.append('include_recording_types', String(window.ll_recorder_data?.include_types || ''));
        formData.append('exclude_recording_types', String(window.ll_recorder_data?.exclude_types || ''));
        const categoryUrlBase = String(categoryOverviewConfig.category_url_base || '').trim();
        if (categoryUrlBase) formData.append('category_url_base', categoryUrlBase);
        slugs.forEach(slug => formData.append('category_slugs[]', slug));

        let stopAutomaticLoading = false;
        categoryOverviewRequest = fetchJsonWithDeadline(ajaxUrl, { method: 'POST', body: formData });
        try {
            const { response, payload } = await categoryOverviewRequest;
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            if (!payload?.success || !payload.data) throw new Error('invalid_response');
            const data = payload.data;
            if (data.catalogComplete === false) {
                // Category discovery is not authoritative yet. Preserve every
                // unresolved shell and wait for an explicit retry instead of
                // resolving missing slugs or looping through partial batches.
                categoryOverviewRequiresReload = true;
                throw new Error('incomplete_catalog');
            }
            const responseGeneration = String(data.generation || '');
            if (categoryOverviewGeneration && responseGeneration && categoryOverviewGeneration !== responseGeneration) {
                categoryOverviewRequiresReload = true;
                throw new Error('stale_generation');
            }
            if (responseGeneration) categoryOverviewGeneration = responseGeneration;

            const requestedSlugs = new Set(slugs);
            const returnedCards = (Array.isArray(data.cards) ? data.cards : []).filter(card => (
                requestedSlugs.has(String(card?.slug || ''))
            ));
            const preparedCards = returnedCards.map(card => ({
                card,
                prepared: prepareCategoryOverviewCard(card),
            }));
            if (preparedCards.some(item => !item.prepared)) {
                throw new Error('invalid_card');
            }
            const resolvedSlugs = new Set((Array.isArray(data.resolvedSlugs) ? data.resolvedSlugs : [])
                .map(String)
                .filter(slug => requestedSlugs.has(slug)));
            const pendingSlugs = new Set((Array.isArray(data.pendingSlugs) ? data.pendingSlugs : [])
                .map(String)
                .filter(slug => requestedSlugs.has(slug)));
            const classifiedSlugs = new Set([
                ...preparedCards.map(item => String(item.card.slug || '')),
                ...resolvedSlugs,
                ...pendingSlugs,
            ]);
            if (slugs.some(slug => !classifiedSlugs.has(slug))) {
                throw new Error('incomplete_response');
            }

            const renderedSlugs = new Set();
            preparedCards.forEach(({ card, prepared }) => {
                if (!replaceCategoryOverviewCard(card, prepared)) throw new Error('invalid_card');
                renderedSlugs.add(String(card.slug || ''));
            });
            resolvedSlugs.forEach(slug => {
                if (!slug || renderedSlugs.has(slug)) return;
                const placeholder = getCategoryOverviewPlaceholder(slug);
                if (placeholder) placeholder.remove();
                removeCategoryOverviewOption(slug);
            });

            slugs.forEach(slug => {
                const placeholder = getCategoryOverviewPlaceholder(slug);
                if (!placeholder) return;
                placeholder.removeAttribute('data-ll-recorder-queue-summary-loading');
                if (!pendingSlugs.has(slug)) return;
                const retries = getCategoryOverviewRetryCount(placeholder) + 1;
                placeholder.setAttribute('data-ll-recorder-queue-summary-retries', String(retries));
            });
            const remainingPlaceholders = getCategoryOverviewPlaceholders();
            if (!remainingPlaceholders.length) refreshRecordingTotal();
            const hasExhaustedPlaceholders = remainingPlaceholders.some(placeholder => (
                getCategoryOverviewRetryCount(placeholder) > categoryOverviewMaxAutoRetries
            ));
            stopAutomaticLoading = remainingPlaceholders.length > 0 && remainingPlaceholders.every(placeholder => (
                getCategoryOverviewRetryCount(placeholder) > categoryOverviewMaxAutoRetries
            ));
            if (!selectFirstLoadedCategoryOverviewCard()) {
                syncCategorySelectorUi();
            }
            setCategoryOverviewState(hasExhaustedPlaceholders ? 'error' : 'idle');
        } catch (error) {
            stopAutomaticLoading = true;
            slugs.forEach(slug => {
                getCategoryOverviewPlaceholder(slug)?.removeAttribute('data-ll-recorder-queue-summary-loading');
            });
            setCategoryOverviewState('error');
        } finally {
            categoryOverviewRequest = null;
            if (stopAutomaticLoading) return;
            if (getCategoryOverviewRequestCandidates().length) {
                categoryOverviewRetryTimer = window.setTimeout(() => {
                    categoryOverviewRetryTimer = 0;
                    requestCategoryOverviewBatch();
                }, 180);
                return;
            }
            observeNextCategoryOverviewPlaceholder();
        }
    }

    let recordingTotalTimer = 0;
    let recordingTotalGeneration = 0;
    function refreshRecordingTotal(delay = 0) {
        const element = document.querySelector('[data-ll-recording-remaining]');
        if (!element) return;
        const generation = ++recordingTotalGeneration;
        window.clearTimeout(recordingTotalTimer);
        element.setAttribute('aria-busy', 'true');
        element.textContent = '…';
        recordingTotalTimer = window.setTimeout(async () => {
            const data = new FormData();
            data.append('action', 'll_tools_recorder_queue_summaries');
            data.append('nonce', nonce);
            appendRequestLocale(data);
            data.append('wordset_ids', JSON.stringify(window.ll_recorder_data.wordset_ids));
            data.append('include_recording_types', window.ll_recorder_data.include_types || '');
            data.append('exclude_recording_types', window.ll_recorder_data.exclude_types || '');
            data.append('recording_total_only', '1');
            try {
                const { response, payload } = await fetchJsonWithDeadline(ajaxUrl, { method: 'POST', body: data });
                if (generation !== recordingTotalGeneration) return;
                if (response.ok && payload?.success && Number.isInteger(payload.data.total)) {
                    element.textContent = payload.data.formatted;
                    element.setAttribute('aria-busy', 'false');
                    return;
                }
                if (response.status === 403) return;
            } catch (_) {
                if (generation !== recordingTotalGeneration) return;
            }
            refreshRecordingTotal(Math.min(30000, Math.max(1500, delay * 2)));
        }, delay);
    }

    function setupCategoryOverview() {
        const el = window.llRecorder;
        if (!categoryOverviewEnabled || !el?.categoryOverview || !el.categoryOverviewGrid) return;
        const settlePreviewImage = event => {
            const image = event.target;
            if (!(image instanceof HTMLImageElement)) return;
            image.closest('[data-ll-recorder-preview-loading="true"]')?.removeAttribute('data-ll-recorder-preview-loading');
        };
        el.categoryOverviewGrid.addEventListener('load', settlePreviewImage, true);
        el.categoryOverviewGrid.addEventListener('error', settlePreviewImage, true);
        el.categoryOverviewGrid.querySelectorAll('img').forEach(image => {
            if (image.complete) settlePreviewImage({ target: image });
        });
        el.categoryOverviewGrid.addEventListener('click', event => {
            const card = event.target?.closest?.('.ll-recorder-category-card[data-recorder-queue-category]');
            if (!card || card.disabled) return;
            if (
                card.tagName === 'A'
                || event.button !== 0
                || event.metaKey
                || event.ctrlKey
                || event.shiftKey
                || event.altKey
            ) return;
            const slug = String(card.getAttribute('data-recorder-queue-category') || '');
            if (!slug) return;
            event.preventDefault();
            try {
                const nextUrl = new URL(window.location.href);
                nextUrl.searchParams.set('ll_record_category', slug);
                nextUrl.searchParams.delete('ll_record_word');
                window.location.assign(nextUrl.toString());
            } catch (_) {
                window.location.href = '?ll_record_category=' + encodeURIComponent(slug);
            }
        });
        if (el.categoryOverviewRetry) {
            el.categoryOverviewRetry.addEventListener('click', () => {
                if (!categoryOverviewCatalogComplete || categoryOverviewRequiresReload) {
                    window.location.reload();
                    return;
                }
                requestCategoryOverviewBatch({ resetRetries: true, allowOffscreen: true });
            });
        }
        syncCategoryOverviewPlaceholderVisibility();
        if (!categoryOverviewCatalogComplete) {
            setCategoryOverviewState('error');
            return;
        }
        setCategoryOverviewState('idle');
        requestCategoryOverviewBatch({ allowOffscreen: true });
    }

    function removeCompletedCategoryOverview(slug, nextSlug = '') {
        if (!categoryOverviewEnabled) return;
        const normalizedSlug = String(slug || '');
        if (!normalizedSlug) return;
        completedCategoryOverviewSlugs.add(normalizedSlug);
        getLoadedCategoryOverviewCards().forEach(card => {
            if (card.getAttribute('data-recorder-queue-category') === normalizedSlug) {
                card.remove();
            }
        });
        getCategoryOverviewPlaceholders().forEach(placeholder => {
            if (placeholder.getAttribute('data-recorder-queue-category') === normalizedSlug) {
                placeholder.remove();
            }
        });

        removeCategoryOverviewOption(normalizedSlug);
        categoryOverviewNeedsSelection = false;

        const select = window.llRecorder?.categorySelect;
        const normalizedNextSlug = String(nextSlug || '');
        if (select && normalizedNextSlug) {
            const nextOption = Array.from(select.options).find(candidate => candidate.value === normalizedNextSlug) || null;
            if (nextOption) select.value = normalizedNextSlug;
        }
        syncCategorySelectorUi();
        setCategoryOverviewState('idle');
    }

    function setupCategorySelector() {
        const el = window.llRecorder;
        if (el.categorySelect?.tagName === 'SELECT') {
            el.categorySelect.addEventListener('change', function () {
                syncCategorySelectorUi();
            });
            el.categorySelect.addEventListener('change', switchCategory);
            syncCategorySelectorUi();
            if (!categorySelectResizeBound) {
                categorySelectResizeBound = true;
                window.addEventListener('resize', syncCategorySelectorUi, { passive: true });
                window.addEventListener('orientationchange', syncCategorySelectorUi, { passive: true });
            }
            if (!categorySelectObserver && typeof MutationObserver !== 'undefined') {
                categorySelectObserver = new MutationObserver(function () {
                    syncCategorySelectorUi();
                });
                categorySelectObserver.observe(el.categorySelect, {
                    attributes: true,
                    attributeFilter: ['disabled']
                });
            }
            if (!categorySelectDocumentBound) {
                categorySelectDocumentBound = true;
                document.addEventListener('click', function (event) {
                    const root = getCategorySelectorRoot();
                    if (!root || root.contains(event.target)) return;
                    closeMobileCategorySelector();
                });
                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') {
                        closeMobileCategorySelector();
                    }
                });
            }
        }
    }

    function setupWordsetSelector() {
        const el = window.llRecorder;
        if (!el.wordsetSelect) return;

        el.wordsetSelect.addEventListener('change', function () {
            const selectedWordset = String(el.wordsetSelect.value || '').trim();
            if (!selectedWordset) return;

            const currentWordsetIds = Array.isArray(window.ll_recorder_data?.wordset_ids)
                ? window.ll_recorder_data.wordset_ids.map(id => String(id))
                : [];
            if (currentWordsetIds.length === 1 && currentWordsetIds[0] === selectedWordset) {
                return;
            }

            try {
                const nextUrl = new URL(window.location.href);
                nextUrl.searchParams.set('ll_record_wordset', selectedWordset);
                nextUrl.searchParams.delete('ll_record_category');
                nextUrl.searchParams.delete('ll_record_word');
                window.location.assign(nextUrl.toString());
            } catch (_) {
                window.location.href = '?ll_record_wordset=' + encodeURIComponent(selectedWordset);
            }
        });
    }

    function setupNewWordMode() {
        if (!allowNewWords) return;
        const el = window.llRecorder;
        if (el.newWordCategory && lastNewWordCategory === null) {
            lastNewWordCategory = el.newWordCategory.value || 'uncategorized';
        }
        if (el.newWordToggle) {
            el.newWordToggle.addEventListener('click', () => enterNewWordMode(false));
        }
        if (el.newWordBackBtn) {
            el.newWordBackBtn.addEventListener('click', exitNewWordMode);
        }
        if (el.newWordBackdrop) {
            el.newWordBackdrop.addEventListener('click', maybeDismissNewWordOverlay);
        }
        if (el.newWordStartBtn) {
            el.newWordStartBtn.addEventListener('click', handleNewWordSave);
        }
        if (el.newWordRecordBtn) {
            el.newWordRecordBtn.addEventListener('click', handleNewWordRecordToggle);
        }
        if (el.newWordRedoBtn) {
            el.newWordRedoBtn.addEventListener('click', redo);
        }
        if (el.newWordAutoCancel) {
            el.newWordAutoCancel.addEventListener('click', cancelNewWordAuto);
        }
        if (el.newWordCreateCategory) {
            el.newWordCreateCategory.addEventListener('change', toggleNewCategoryFields);
        }
        if (el.newWordCategory) {
            el.newWordCategory.addEventListener('change', () => {
                lastNewWordCategory = el.newWordCategory.value || lastNewWordCategory;
                updateNewWordRecordingTypeLabel();
                if (!el.newWordCreateCategory?.checked && el.newWordCategory.value) {
                    requestNewWordCategoryTypes(el.newWordCategory.value);
                }
            });
        }
        if (el.newWordTypesWrap) {
            el.newWordTypesWrap.addEventListener('change', event => {
                if (event.target && event.target.matches('input[type="checkbox"]')) {
                    updateNewWordRecordingTypeLabel();
                }
            });
        }
        if (el.newWordTextTarget) {
            el.newWordTextTarget.addEventListener('input', () => {
                setNewWordFieldManualState(el.newWordTextTarget, true);
                clearNewWordFieldError(el.newWordTextTarget);
                scheduleNewWordTextSave();
            });
            el.newWordTextTarget.addEventListener('blur', handleTargetBlur);
        }
        if (el.newWordTextTranslation) {
            el.newWordTextTranslation.addEventListener('input', () => {
                setNewWordFieldManualState(el.newWordTextTranslation, true);
                clearNewWordFieldError(el.newWordTextTranslation);
                scheduleNewWordTextSave();
            });
            el.newWordTextTranslation.addEventListener('blur', handleTranslationBlur);
        }
        if (el.newWordCategoryName) {
            el.newWordCategoryName.addEventListener('input', () => {
                clearNewWordFieldError(el.newWordCategoryName);
            });
        }
    }

    function canSafelyDismissNewWordOverlay() {
        const el = window.llRecorder;
        if (!isNewWordPanelActive() || newWordStage !== 'setup') return false;
        if (uploadLockState || currentBlob || processingState) return false;
        if (newWordTranscriptionInFlight || newWordTranslationInFlight) return false;
        if (isRecordingContextLocked() || isRecordingStartupPending() || isRecordingStopPending()) return false;
        if (mediaRecorder && mediaRecorder.state === 'recording') return false;
        if (el?.processingReview && el.processingReview.style.display !== 'none') return false;
        if (el?.newWordPlaybackControls && el.newWordPlaybackControls.style.display !== 'none') return false;
        return !el?.newWordBackBtn?.disabled;
    }

    function maybeDismissNewWordOverlay() {
        if (!canSafelyDismissNewWordOverlay()) return false;
        exitNewWordMode();
        return true;
    }

    function decodeEntities(text) {
        if (text === null || text === undefined) return '';
        const div = document.createElement('div');
        div.innerHTML = text;
        return div.textContent || div.innerText || '';
    }

    function sanitizeHideKey(raw) {
        if (raw === null || raw === undefined) return '';
        const key = String(raw).trim().toLowerCase().replace(/[^a-z0-9:_-]/g, '');
        if (!key) return '';
        if (key.startsWith('word:') || key.startsWith('image:') || key.startsWith('title:') || key.startsWith('prompt_card:')) {
            return key;
        }
        return '';
    }

    function normalizeHideTitle(title) {
        const decoded = decodeEntities(title || '');
        const normalized = decoded
            .toLowerCase()
            .trim()
            .replace(/\s+/g, ' ')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
        if (normalized) return normalized;
        if (!decoded.trim()) return '';
        // Keep deterministic fallback for non-Latin titles.
        let hash = 0;
        for (let i = 0; i < decoded.length; i += 1) {
            hash = ((hash << 5) - hash + decoded.charCodeAt(i)) | 0;
        }
        return `t${Math.abs(hash)}`;
    }

    function buildHideKey(wordId, imageId, title, promptCardId) {
        const pcid = Number.isFinite(promptCardId) ? Number(promptCardId) : parseInt(promptCardId, 10) || 0;
        const wid = Number.isFinite(wordId) ? Number(wordId) : parseInt(wordId, 10) || 0;
        const iid = Number.isFinite(imageId) ? Number(imageId) : parseInt(imageId, 10) || 0;
        if (pcid > 0) return `prompt_card:${pcid}`;
        if (wid > 0) return `word:${wid}`;
        if (iid > 0) return `image:${iid}`;
        const normalizedTitle = normalizeHideTitle(title || '');
        return normalizedTitle ? `title:${normalizedTitle}` : '';
    }

    function getItemHideKeys(item) {
        if (!item || typeof item !== 'object') return [];
        const keys = [];
        const explicit = sanitizeHideKey(item.hide_key);
        if (explicit) keys.push(explicit);

        const promptCardId = parseInt(item.prompt_card_id, 10) || 0;
        const wordId = parseInt(item.word_id, 10) || 0;
        const imageId = parseInt(item.id || item.image_id, 10) || 0;
        if (promptCardId > 0) keys.push(`prompt_card:${promptCardId}`);
        if (wordId > 0) keys.push(`word:${wordId}`);
        if (imageId > 0) keys.push(`image:${imageId}`);

        const titleCandidates = [];
        if (typeof item.word_title === 'string' && item.word_title.trim()) {
            titleCandidates.push(item.word_title);
        }
        if (typeof item.title === 'string' && item.title.trim()) {
            titleCandidates.push(item.title);
        }
        titleCandidates.forEach(candidate => {
            const key = buildHideKey(0, 0, candidate);
            if (key) keys.push(key);
        });

        return Array.from(new Set(keys));
    }

    function normalizeHiddenWordEntry(entry) {
        if (!entry || typeof entry !== 'object') return null;
        const promptCardId = parseInt(entry.prompt_card_id, 10) || 0;
        const wordId = parseInt(entry.word_id, 10) || 0;
        const imageId = parseInt(entry.image_id, 10) || 0;
        const title = decodeEntities(entry.title || '');
        const categoryName = decodeEntities(entry.category_name || '');
        const categorySlug = String(entry.category_slug || '').trim();
        let key = sanitizeHideKey(entry.key || '');
        if (!key) {
            key = buildHideKey(wordId, imageId, title, promptCardId);
        }
        if (!key) return null;

        return {
            key,
            prompt_card_id: promptCardId,
            word_id: wordId,
            image_id: imageId,
            title: title || key.replace(/^title:/, '').replace(/-/g, ' '),
            category_name: categoryName,
            category_slug: categorySlug,
            hidden_at: String(entry.hidden_at || ''),
        };
    }

    function normalizeHiddenWords(list) {
        if (!Array.isArray(list)) return [];
        const byKey = new Map();
        list.forEach(entry => {
            const normalized = normalizeHiddenWordEntry(entry);
            if (!normalized) return;
            byKey.set(normalized.key, normalized);
        });
        const normalizedList = Array.from(byKey.values());
        normalizedList.sort((left, right) => {
            const leftTime = Date.parse(left.hidden_at || '') || 0;
            const rightTime = Date.parse(right.hidden_at || '') || 0;
            if (leftTime !== rightTime) return rightTime - leftTime;
            return localeTextCompare(left.title || '', right.title || '');
        });
        return normalizedList;
    }

    function setHiddenWordsFromServer(payload) {
        const maybeList = Array.isArray(payload)
            ? payload
            : (Array.isArray(payload?.hidden_words) ? payload.hidden_words : null);
        if (!maybeList) return;
        hiddenWords = normalizeHiddenWords(maybeList);
        renderHiddenWordsList();
    }

    function getPrimaryHideKeyForItem(item) {
        const keys = getItemHideKeys(item);
        return keys.length ? keys[0] : '';
    }

    function itemMatchesHideKeySet(item, keySet) {
        const keys = getItemHideKeys(item);
        return keys.some(key => keySet.has(key));
    }

    function renderHiddenWordsList() {
        const el = window.llRecorder;
        if (!el) return;

        if (el.hiddenCount) {
            el.hiddenCount.textContent = String(hiddenWords.length);
        }
        if (!hiddenWordsPanelOpen) return;
        if (el.hiddenList) {
            el.hiddenList.innerHTML = '';
            hiddenWords.forEach(entry => {
                const row = document.createElement('li');
                row.className = 'll-hidden-word-item';

                const main = document.createElement('div');
                main.className = 'll-hidden-word-main';

                const title = document.createElement('span');
                title.className = 'll-hidden-word-title';
                title.textContent = protectMaqafNoBreak(entry.title || entry.key);
                main.appendChild(title);

                if (entry.category_name) {
                    const category = document.createElement('span');
                    category.className = 'll-hidden-word-category';
                    category.textContent = protectMaqafNoBreak(entry.category_name);
                    main.appendChild(category);
                }

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'll-btn ll-hidden-word-unhide';
                btn.dataset.hideKey = entry.key;
                btn.title = i18n.unhide || 'Unhide';
                btn.setAttribute('aria-label', i18n.unhide || 'Unhide');
                btn.innerHTML = icons.unhide;

                row.appendChild(main);
                row.appendChild(btn);
                el.hiddenList.appendChild(row);
            });
        }

        if (el.hiddenEmpty) {
            el.hiddenEmpty.style.display = hiddenWords.length ? 'none' : '';
        }
    }

    function setHiddenWordsPanelOpen(open) {
        const el = window.llRecorder;
        if (!el || !el.hiddenPanel || !el.hiddenToggleBtn) return;
        if (open) releaseIdleMic();
        hiddenWordsPanelOpen = !!open;
        if (el.hiddenOverlay) {
            if (hiddenWordsPanelOpen) {
                el.hiddenOverlay.removeAttribute('hidden');
            } else {
                el.hiddenOverlay.setAttribute('hidden', 'hidden');
            }
        }
        if (hiddenWordsPanelOpen) {
            renderHiddenWordsList();
            el.hiddenPanel.removeAttribute('hidden');
            el.hiddenPanel.scrollTop = 0;
        } else {
            el.hiddenPanel.setAttribute('hidden', 'hidden');
        }
        el.hiddenToggleBtn.setAttribute('aria-expanded', hiddenWordsPanelOpen ? 'true' : 'false');
        if (hiddenWordsPanelOpen) {
            activateRecorderDialog('hidden-words', el.hiddenPanel, el.hiddenToggleBtn, el.hiddenBackdrop, el.hiddenCloseBtn);
        } else {
            deactivateRecorderDialog(el.hiddenPanel, true);
        }
        syncOverlayScrollLock();
    }

    function cloneImages(list) {
        return list.map(item => ({
            ...item,
            missing_types: Array.isArray(item.missing_types) ? item.missing_types.slice() : [],
            existing_types: Array.isArray(item.existing_types) ? item.existing_types.slice() : [],
            prompt_types: Array.isArray(item.prompt_types) ? item.prompt_types.slice() : [],
            my_existing_types: Array.isArray(item.my_existing_types) ? item.my_existing_types.slice() : [],
            recording_prompts: (item.recording_prompts && typeof item.recording_prompts === 'object' && !Array.isArray(item.recording_prompts))
                ? { ...item.recording_prompts }
                : {},
        }));
    }

    function setSelectOptionDisplayText(option, text) {
        if (!option) return;
        const safeText = String(text || '');
        // Keep mirrored surfaces in sync. Set textContent last because some engines
        // normalize option.text and may strip leading icon glyphs.
        option.dataset.llDisplayText = safeText;
        try { option.label = safeText; } catch (_) { /* no-op */ }
        try { option.setAttribute('label', safeText); } catch (_) { /* no-op */ }
        try { option.text = safeText; } catch (_) { /* no-op */ }
        option.textContent = safeText;
    }

    function getRecordingTypeOptionDisplayText(option) {
        if (!option) return '';
        const fromDataset = option.dataset && option.dataset.llDisplayText
            ? String(option.dataset.llDisplayText).trim()
            : '';
        if (fromDataset) return fromDataset;
        const fromLabel = option.label ? String(option.label).trim() : '';
        if (fromLabel) return fromLabel;
        return String(option.textContent || option.value || '').trim();
    }

    function getPromptTypesForImage(img) {
        if (!img || typeof img !== 'object') {
            return [];
        }
        normalizeImageRecordingTypeState(img);
        if (Array.isArray(img.prompt_types) && img.prompt_types.length) {
            return sortRecordingTypes(img.prompt_types);
        }
        const fallback = [];
        if (Array.isArray(img.missing_types)) {
            fallback.push(...img.missing_types);
        }
        if (Array.isArray(img.existing_types)) {
            fallback.push(...img.existing_types);
        }
        return sortRecordingTypes(fallback);
    }

    function syncRecordingTypeSelectOptionsForImage(img, preferredValue = '') {
        const el = window.llRecorder;
        if (!el?.recordingTypeSelect) return '';

        const select = el.recordingTypeSelect;
        const selectableSlugs = getPromptTypesForImage(img);
        const currentValue = String(select.value || '');
        select.innerHTML = '';

        selectableSlugs.forEach(slug => {
            const display = getRecordingTypeDisplay(slug, window.ll_recorder_data?.recording_types || []);
            const option = document.createElement('option');
            option.value = slug;
            setSelectOptionDisplayText(option, display.selectText || display.text || display.label || slug);
            select.appendChild(option);
        });

        let nextValue = '';
        if (preferredValue && selectableSlugs.includes(preferredValue)) {
            nextValue = preferredValue;
        } else if (currentValue && selectableSlugs.includes(currentValue)) {
            nextValue = currentValue;
        } else {
            const missingTypes = Array.isArray(img?.missing_types) ? img.missing_types : [];
            const firstMissing = missingTypes.find(slug => selectableSlugs.includes(slug));
            nextValue = firstMissing || selectableSlugs[0] || '';
        }

        if (nextValue) {
            select.value = nextValue;
        }
        return nextValue;
    }

    function getRecordingPromptForType(img, typeSlug) {
        if (!img || !typeSlug || typeof img.recording_prompts !== 'object' || Array.isArray(img.recording_prompts)) {
            return '';
        }

        return String(img.recording_prompts[typeSlug] || '').trim();
    }

    function updateRecordingPrompt() {
        const el = window.llRecorder;
        if (!el?.recordingPrompt) return;

        const img = images[currentImageIndex];
        const typeSlug = String(el.recordingTypeSelect?.value || '').trim();
        const prompt = getRecordingPromptForType(img, typeSlug);

        if (!prompt) {
            el.recordingPrompt.textContent = '';
            el.recordingPrompt.setAttribute('hidden', 'hidden');
            return;
        }

        el.recordingPrompt.textContent = `${i18n.recording_prompt_label || 'Say:'} ${prompt}`;
        el.recordingPrompt.removeAttribute('hidden');
    }

    function getRecordingTypeChoiceStateLabel(isActive, isRecordedByMe, isNeeded) {
        if (isActive) return i18n.type_state_active || 'Selected';
        if (isRecordedByMe) return i18n.type_state_recorded_by_me || 'Recorded by you';
        if (isNeeded) return i18n.type_state_needed || 'Needs recording';
        return i18n.type_state_optional || 'Available';
    }

    function getRecordingTypeChoiceAriaLabel(typeLabel, stateLabel) {
        const cleanType = String(typeLabel || '').trim();
        const cleanState = String(stateLabel || '').trim();
        const template = String(i18n.type_chip_aria_template || '').trim();
        if (template && template.includes('%1$s') && template.includes('%2$s')) {
            return template.replace(/%1\$s/g, cleanType).replace(/%2\$s/g, cleanState);
        }
        if (cleanType && cleanState) {
            return `${cleanType} (${cleanState})`;
        }
        return cleanType || cleanState;
    }

    function tokenLooksLikeIcon(token) {
        const value = String(token || '').trim();
        if (!value) return false;
        if (/[A-Za-z0-9]/.test(value)) return false;
        return value.length <= 8;
    }

    function usesCanonicalRecordingIcon(slug) {
        const key = String(slug || '').trim();
        return key === 'question'
            || key === 'isolation'
            || key === 'introduction'
            || key === 'sentence';
    }

    function getCustomRecordingTypeChoiceIcon(display, fallbackText) {
        const fallback = String(fallbackText || '').trim();
        if (fallback) {
            const firstToken = fallback.split(/\s+/)[0] || '';
            if (tokenLooksLikeIcon(firstToken)) {
                return firstToken;
            }
        }
        const explicit = String(display?.icon || '').trim();
        if (explicit) {
            return explicit;
        }
        return String(recordingTypeIcons.default || '🎙️').trim() || '🎙️';
    }

    function renderRecordingTypeChoices() {
        const el = window.llRecorder;
        if (!el?.recordingTypeSelect || !el.recordingTypeChoices) return;

        const currentImage = images[currentImageIndex];
        if (currentImage) {
            normalizeImageRecordingTypeState(currentImage);
        }
        const selectedValue = String(el.recordingTypeSelect.value || '');
        const disabled = !!el.recordingTypeSelect.disabled;
        const options = Array.from(el.recordingTypeSelect.options);
        const missingSet = new Set(Array.isArray(currentImage?.missing_types) ? currentImage.missing_types : []);
        const recordedByMeSet = new Set(Array.isArray(currentImage?.my_existing_types) ? currentImage.my_existing_types : []);

        el.recordingTypeChoices.innerHTML = '';
        options.forEach(option => {
            const value = String(option.value || '');
            if (!value) return;
            const display = getRecordingTypeDisplay(value, window.ll_recorder_data?.recording_types || []);
            const fallbackText = getRecordingTypeOptionDisplayText(option) || String(value || '');
            const typeLabel = String(display.label || fallbackText).trim() || fallbackText;
            const useCanonicalIcon = usesCanonicalRecordingIcon(value);
            const customIcon = useCanonicalIcon ? '' : getCustomRecordingTypeChoiceIcon(display, fallbackText);
            const isActive = value === selectedValue;
            const isRecordedByMe = recordedByMeSet.has(value);
            const isNeeded = missingSet.has(value);
            const stateLabel = getRecordingTypeChoiceStateLabel(isActive, isRecordedByMe, isNeeded);
            const ariaLabel = getRecordingTypeChoiceAriaLabel(typeLabel, stateLabel);

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'll-recording-type-choice';
            const safeTypeClass = value.replace(/[^a-z0-9_-]/gi, '').toLowerCase();
            if (safeTypeClass) {
                button.classList.add(`ll-study-recording-btn--${safeTypeClass}`);
            }
            if (isActive) button.classList.add('is-active');
            if (!isActive) button.classList.add('is-collapsed');
            if (isRecordedByMe) button.classList.add('is-recorded-by-me');
            if (isNeeded) button.classList.add('is-needed');
            if (!isRecordedByMe && !isNeeded) button.classList.add('is-optional');
            button.setAttribute('data-recording-type-value', value);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
            if (isActive) {
                button.setAttribute('aria-current', 'true');
            } else {
                button.removeAttribute('aria-current');
            }
            button.setAttribute('aria-label', ariaLabel);
            button.title = ariaLabel;
            button.disabled = disabled;

            const icon = document.createElement('span');
            icon.className = 'll-recording-type-choice-icon ll-study-recording-icon';
            icon.setAttribute('aria-hidden', 'true');
            if (customIcon) {
                icon.classList.add('has-custom-icon');
                icon.textContent = customIcon;
            }

            const label = document.createElement('span');
            label.className = 'll-recording-type-choice-label';
            label.textContent = typeLabel;

            const check = document.createElement('span');
            check.className = 'll-recording-type-choice-check';
            check.setAttribute('aria-hidden', 'true');
            check.textContent = '✓';

            button.appendChild(icon);
            button.appendChild(label);
            button.appendChild(check);
            el.recordingTypeChoices.appendChild(button);
        });
        updateRecordingPrompt();
    }

    function setupRecordingTypeChoices() {
        const el = window.llRecorder;
        if (!el?.recordingTypeSelector || !el.recordingTypeSelect) return;

        let choices = el.recordingTypeSelector.querySelector('.ll-recording-type-choices');
        if (!choices) {
            choices = document.createElement('div');
            choices.className = 'll-recording-type-choices';
            el.recordingTypeSelector.appendChild(choices);
        }
        el.recordingTypeChoices = choices;
        el.recordingTypeSelector.classList.add('ll-recording-type-selector--enhanced');

        choices.addEventListener('click', event => {
            const trigger = event.target && event.target.closest
                ? event.target.closest('.ll-recording-type-choice')
                : null;
            if (!trigger || trigger.disabled || isRecordingContextLocked()) return;
            const value = String(trigger.getAttribute('data-recording-type-value') || '');
            if (!value || value === el.recordingTypeSelect.value) return;
            el.recordingTypeSelect.value = value;
            el.recordingTypeSelect.dispatchEvent(new Event('change', { bubbles: true }));
            renderRecordingTypeChoices();
        });

        el.recordingTypeSelect.addEventListener('change', renderRecordingTypeChoices);
        setTypeForCurrentImage();
    }

    function captureExistingState() {
        const el = window.llRecorder;
        return {
            images: cloneImages(images),
            index: currentImageIndex,
            category: el.categorySelect ? el.categorySelect.value : '',
            recordingTypeOptions: el.recordingTypeSelect
                ? Array.from(el.recordingTypeSelect.options).map(opt => ({
                    value: opt.value,
                    text: opt.label || opt.textContent || opt.value,
                }))
                : [],
        };
    }

    function enterNewWordMode(skipSave) {
        if (!allowNewWords || isRecordingContextLocked()) return;
        setHiddenWordsPanelOpen(false);
        if (!skipSave && !savedExistingState) {
            savedExistingState = captureExistingState();
        }
        newWordMode = true;
        newWordStage = 'setup';
        newWordUsingPanel = true;
        newWordPrepared = false;
        newWordTranscriptionDone = false;
        newWordTranscriptionInFlight = false;
        newWordTranslationInFlight = false;
        newWordAutoCancelled = false;
        newWordLastSaved = { target: '', translation: '' };
        newWordDraftBeforeRecording = {
            target: '',
            translation: '',
            targetManual: '',
            translationManual: ''
        };
        lastTranslationSource = '';
        activeRecordingControls = null;
        showNewWordPanel();
    }

    function exitNewWordMode() {
        if (isRecordingContextLocked()) return;
        releaseIdleMic();
        const el = window.llRecorder;
        newWordMode = false;
        newWordStage = 'inactive';
        newWordUsingPanel = false;
        newWordPrepared = false;
        resetNewWordTextSave();
        newWordTranscriptionDone = false;
        newWordTranscriptionInFlight = false;
        newWordTranslationInFlight = false;
        newWordAutoCancelled = false;
        newWordLastSaved = { target: '', translation: '' };
        newWordDraftBeforeRecording = {
            target: '',
            translation: '',
            targetManual: '',
            translationManual: ''
        };
        activeRecordingControls = null;
        resetNewWordAutoState();
        clearNewWordStatus();
        syncProcessingReviewSlot();
        if (el.newWordOverlay) el.newWordOverlay.setAttribute('hidden', 'hidden');
        if (el.newWordPanel) el.newWordPanel.style.display = 'none';
        if (el.newWordToggle) {
            el.newWordToggle.disabled = false;
            el.newWordToggle.setAttribute('aria-expanded', 'false');
        }
        if (el.categorySelect) el.categorySelect.disabled = false;
        if (el.wordsetSelect) el.wordsetSelect.disabled = false;
        deactivateRecorderDialog(el.newWordPanel, true);
        syncOverlayScrollLock();

        if (recorderView === 'overview') {
            savedExistingState = null;
            if (el.mainScreen) el.mainScreen.style.display = 'none';
            if (el.completeScreen) el.completeScreen.style.display = 'none';
            return;
        }

        if (!savedExistingState) {
            if (el.mainScreen) el.mainScreen.style.display = images.length ? 'flex' : 'none';
            if (images.length > 0) {
                loadImage(0);
            } else {
                showComplete();
            }
            return;
        }

        const restored = savedExistingState;
        savedExistingState = null;

        const restoredImages = cloneImages(restored.images);
        window.ll_recorder_data.images = restoredImages;
        images.length = 0;
        images.push(...restoredImages);
        currentImageIndex = restored.index || 0;

        if (el.recordingTypeSelect) {
            el.recordingTypeSelect.innerHTML = '';
            restored.recordingTypeOptions.forEach(opt => {
                const option = document.createElement('option');
                option.value = opt.value;
                setSelectOptionDisplayText(option, opt.text);
                el.recordingTypeSelect.appendChild(option);
            });
            renderRecordingTypeChoices();
        }

        if (el.categorySelect && restored.category) {
            el.categorySelect.value = restored.category;
            syncCategorySelectorUi();
        }

        if (images.length > 0) {
            if (el.mainScreen) el.mainScreen.style.display = 'flex';
            loadImage(currentImageIndex);
        } else {
            if (el.mainScreen) el.mainScreen.style.display = 'none';
            showComplete();
        }
    }

    function showNewWordPanel() {
        const el = window.llRecorder;
        newWordUsingPanel = true;
        if (el.mainScreen) el.mainScreen.style.display = 'none';
        if (el.completeScreen) el.completeScreen.style.display = 'none';
        if (el.newWordOverlay) el.newWordOverlay.removeAttribute('hidden');
        if (el.newWordPanel) el.newWordPanel.style.display = 'block';
        if (el.categorySelect) el.categorySelect.disabled = true;
        if (el.wordsetSelect) el.wordsetSelect.disabled = true;
        if (el.newWordToggle) {
            el.newWordToggle.disabled = true;
            el.newWordToggle.setAttribute('aria-expanded', 'true');
        }
        resetNewWordForm();
        syncProcessingReviewSlot();
        if (el.newWordPanel) el.newWordPanel.scrollTop = 0;
        activateRecorderDialog('new-word', el.newWordPanel, el.newWordToggle, el.newWordBackdrop, el.newWordBackBtn);
        syncOverlayScrollLock();
    }

    function resetNewWordForm() {
        const el = window.llRecorder;
        resetNewWordTextSave();
        newWordPreparationUncertain = false;
        newWordPrepared = false;
        newWordTranscriptionDone = false;
        newWordTranscriptionInFlight = false;
        newWordTranslationInFlight = false;
        newWordAutoCancelled = false;
        activeRecordingControls = null;
        currentBlob = null;
        audioChunks = [];
        processingState = null;
        lastTranslationSource = '';
        newWordLastSaved = { target: '', translation: '' };
        newWordDraftBeforeRecording = {
            target: '',
            translation: '',
            targetManual: '',
            translationManual: ''
        };
        resetNewWordAutoState();
        clearNewWordStatus();
        if (el.newWordTextTarget) {
            el.newWordTextTarget.value = '';
            delete el.newWordTextTarget.dataset.llZzaOriginal;
            clearNewWordFieldManualState(el.newWordTextTarget);
            clearNewWordFieldError(el.newWordTextTarget);
        }
        if (el.newWordTextTranslation) {
            el.newWordTextTranslation.value = '';
            clearNewWordFieldManualState(el.newWordTextTranslation);
            clearNewWordFieldError(el.newWordTextTranslation);
        }
        if (el.newWordCategoryName) {
            el.newWordCategoryName.value = '';
            clearNewWordFieldError(el.newWordCategoryName);
        }
        if (el.newWordCreateCategory) {
            el.newWordCreateCategory.checked = false;
        }
        if (el.newWordCreateFields) {
            el.newWordCreateFields.style.display = 'none';
        }
        if (el.newWordCategoryRow) {
            el.newWordCategoryRow.hidden = false;
        }
        if (el.newWordCategory) {
            el.newWordCategory.disabled = false;
            const options = Array.from(el.newWordCategory.options).map(opt => opt.value);
            const preferred = lastNewWordCategory || 'uncategorized';
            if (options.includes(preferred)) {
                el.newWordCategory.value = preferred;
            } else if (options.includes('uncategorized')) {
                el.newWordCategory.value = 'uncategorized';
            } else if (options.length > 0) {
                el.newWordCategory.value = options[0];
            }
        }
        if (el.newWordTypesWrap) {
            const checks = el.newWordTypesWrap.querySelectorAll('input[type="checkbox"]');
            checks.forEach(chk => {
                chk.checked = (chk.value === 'isolation');
            });
        }
        if (el.newWordRecordBtn) {
            el.newWordRecordBtn.style.display = 'inline-flex';
            el.newWordRecordBtn.classList.remove('recording');
            el.newWordRecordBtn.disabled = false;
            el.newWordRecordBtn.innerHTML = icons.record;
        }
        if (el.newWordRecordingIndicator) {
            el.newWordRecordingIndicator.style.display = 'none';
        }
        if (el.newWordRecordingTimer) {
            el.newWordRecordingTimer.textContent = '0:00';
        }
        if (el.newWordRecordingType) {
            el.newWordRecordingType.style.display = 'none';
        }
        if (el.newWordRecordingTypeLabel) {
            el.newWordRecordingTypeLabel.textContent = '';
        }
        if (el.newWordPlaybackControls) {
            el.newWordPlaybackControls.style.display = 'none';
        }
        if (el.newWordPlaybackAudio) {
            revokeAudioBlobUrl(el.newWordPlaybackAudio);
        }
        if (el.newWordStartBtn) el.newWordStartBtn.disabled = true;
        if (el.newWordBackBtn) el.newWordBackBtn.disabled = false;
        updateNewWordRecordingTypeLabel();
    }

    function toggleNewCategoryFields() {
        const el = window.llRecorder;
        const enabled = !!el.newWordCreateCategory?.checked;
        if (el.newWordCreateFields) {
            el.newWordCreateFields.style.display = enabled ? 'block' : 'none';
        }
        if (el.newWordCategoryRow) {
            el.newWordCategoryRow.hidden = enabled;
        }
        if (el.newWordCategory) {
            el.newWordCategory.disabled = enabled;
        }
        if (enabled && el.newWordCategoryName) {
            el.newWordCategoryName.focus();
        } else if (el.newWordCategoryName) {
            clearNewWordFieldError(el.newWordCategoryName);
        }
        updateNewWordRecordingTypeLabel();
    }

    function markNewWordFieldError(field) {
        if (!field) return;
        field.classList.add('ll-field-error');
        field.setAttribute('aria-invalid', 'true');
        field.focus();
    }

    function clearNewWordFieldError(field) {
        if (!field) return;
        field.classList.remove('ll-field-error');
        field.removeAttribute('aria-invalid');
    }

    function setNewWordFieldManualState(field, isManual) {
        if (!field) return;
        field.dataset.llManual = isManual ? '1' : '0';
        field.__llManual = !!isManual;
    }

    function clearNewWordFieldManualState(field) {
        if (!field) return;
        delete field.dataset.llManual;
        try {
            delete field.__llManual;
        } catch (_) {
            field.__llManual = undefined;
        }
    }

    function isNewWordFieldManual(field) {
        if (!field) return false;
        if (field.__llManual === true) {
            return true;
        }
        return field.dataset.llManual === '1';
    }

    function setNewWordTextFieldsDisabled(disabled) {
        const el = window.llRecorder;
        const locked = !!disabled || !!uploadLockState || newWordSubmitInFlight || newWordUploadTransition;
        if (el.newWordTextTarget) el.newWordTextTarget.disabled = locked;
        if (el.newWordTextTranslation) el.newWordTextTranslation.disabled = locked;
    }

    function clearNewWordAutoTimer() {
        if (newWordAutoHideTimer) {
            clearTimeout(newWordAutoHideTimer);
            newWordAutoHideTimer = null;
        }
    }

    function hideNewWordAutoStatus() {
        const el = window.llRecorder;
        if (!el.newWordAutoStatus) return;
        el.newWordAutoStatus.style.display = 'none';
        el.newWordAutoStatus.classList.remove('is-loading', 'is-error', 'is-success');
        el.newWordAutoStatus.removeAttribute('aria-label');
        el.newWordAutoStatus.removeAttribute('title');
        el.newWordAutoStatus.setAttribute('aria-busy', 'false');
    }

    function updateNewWordAutoUI() {
        const el = window.llRecorder;
        if (!el.newWordAutoStatus) return;

        const busy = (newWordTranscriptionInFlight || newWordTranslationInFlight) && !newWordAutoCancelled;
        if (!busy) {
            setNewWordTextFieldsDisabled(false);
            if (
                !newWordTranscriptionInFlight
                && !newWordTranslationInFlight
                && !el.newWordAutoStatus.classList.contains('is-error')
                && !el.newWordAutoStatus.classList.contains('is-success')
            ) {
                hideNewWordAutoStatus();
            }
            return;
        }

        clearNewWordAutoTimer();
        const label = newWordTranscriptionInFlight
            ? (i18n.transcribing || 'Transcribing...')
            : (i18n.translating || 'Translating...');

        el.newWordAutoStatus.style.display = 'inline-flex';
        el.newWordAutoStatus.classList.add('is-loading');
        el.newWordAutoStatus.classList.remove('is-error', 'is-success');
        el.newWordAutoStatus.setAttribute('aria-busy', 'true');
        if (label) {
            el.newWordAutoStatus.setAttribute('aria-label', label);
            el.newWordAutoStatus.title = label;
        }
        if (el.newWordAutoSpinner) el.newWordAutoSpinner.style.display = 'inline-block';
        if (el.newWordAutoCancel) el.newWordAutoCancel.style.display = 'inline-flex';
        setNewWordTextFieldsDisabled(true);
    }

    function flashNewWordAutoStatus(state, label, timeout = 2400) {
        const el = window.llRecorder;
        if (!el.newWordAutoStatus) return;

        clearNewWordAutoTimer();
        el.newWordAutoStatus.style.display = 'inline-flex';
        el.newWordAutoStatus.classList.remove('is-loading', 'is-error', 'is-success');
        if (state) el.newWordAutoStatus.classList.add(`is-${state}`);
        el.newWordAutoStatus.setAttribute('aria-busy', 'false');
        if (label) {
            el.newWordAutoStatus.setAttribute('aria-label', label);
            el.newWordAutoStatus.title = label;
            if (state === 'error') {
                showNewWordStatus(label, 'error');
            }
        }
        if (el.newWordAutoSpinner) el.newWordAutoSpinner.style.display = 'none';
        if (el.newWordAutoCancel) el.newWordAutoCancel.style.display = 'none';

        if (timeout > 0) {
            newWordAutoHideTimer = setTimeout(() => {
                if (!newWordTranscriptionInFlight && !newWordTranslationInFlight) {
                    hideNewWordAutoStatus();
                }
            }, timeout);
        }
    }

    function cancelNewWordAuto() {
        newWordAutoCancelled = true;
        if (newWordTranscriptionInFlight) {
            newWordTranscriptionDone = true;
        }
        if (newWordTranscribeAbort) {
            newWordTranscribeAbort.abort();
            newWordTranscribeAbort = null;
        }
        if (newWordTranslateAbort) {
            newWordTranslateAbort.abort();
            newWordTranslateAbort = null;
        }
        newWordTranscriptionInFlight = false;
        newWordTranslationInFlight = false;
        updateNewWordAutoUI();
    }

    function cancelPendingNewWordAutoForSubmit() {
        if (!newWordTranscriptionInFlight && !newWordTranslationInFlight) {
            return;
        }

        cancelNewWordAuto();
        clearNewWordAutoTimer();
        hideNewWordAutoStatus();
        setNewWordTextFieldsDisabled(false);
    }

    function resetNewWordAutoState() {
        clearNewWordAutoTimer();
        if (newWordTranscribeAbort) {
            newWordTranscribeAbort.abort();
            newWordTranscribeAbort = null;
        }
        if (newWordTranslateAbort) {
            newWordTranslateAbort.abort();
            newWordTranslateAbort = null;
        }
        hideNewWordAutoStatus();
        setNewWordTextFieldsDisabled(false);
    }

    function scrollToTop() {
        // Intentionally no-op: recorder actions must not change page scroll position.
        return;
    }

    function getReviewSlots() {
        return {
            main: document.getElementById('ll-recording-review-slot'),
            newWord: document.getElementById('ll-new-word-review-slot'),
        };
    }

    function toggleReviewSubmitVisibility(hide) {
        const el = window.llRecorder;
        if (!el.reviewSubmitBtn) return;
        el.reviewSubmitBtn.style.display = hide ? 'none' : '';
    }

    function syncNewWordProcessingReviewState() {
        const el = window.llRecorder;
        if (!el?.newWordPanel || !el?.processingReview) return;

        const slots = getReviewSlots();
        const inNewWordSlot = !!slots.newWord && slots.newWord.contains(el.processingReview);
        const isVisible = inNewWordSlot && el.processingReview.style.display !== 'none';

        el.processingReview.classList.toggle('ll-recording-review--new-word-panel', inNewWordSlot);
        el.newWordPanel.classList.toggle('ll-new-word-panel--processing-review', isVisible);
    }

    function moveProcessingReviewToNewWordSlot() {
        const el = window.llRecorder;
        if (!el?.processingReview) return;
        const slots = getReviewSlots();
        if (!slots.newWord) return;
        if (!slots.newWord.contains(el.processingReview)) {
            slots.newWord.appendChild(el.processingReview);
        }
        toggleReviewSubmitVisibility(false);
        syncNewWordProcessingReviewState();
    }

    function moveProcessingReviewToMainSlot() {
        const el = window.llRecorder;
        if (!el?.processingReview) return;
        const slots = getReviewSlots();
        if (!slots.main) return;
        if (!slots.main.contains(el.processingReview)) {
            slots.main.appendChild(el.processingReview);
        }
        toggleReviewSubmitVisibility(false);
        syncNewWordProcessingReviewState();
    }

    function syncProcessingReviewSlot() {
        if (newWordMode && newWordUsingPanel) {
            moveProcessingReviewToNewWordSlot();
            if (window.llRecorder?.processingReviewOverlay) {
                window.llRecorder.processingReviewOverlay.setAttribute('hidden', 'hidden');
            }
            deactivateRecorderDialog(window.llRecorder?.processingReviewDialog, false);
        } else {
            moveProcessingReviewToMainSlot();
        }
        syncNewWordProcessingReviewState();
        syncOverlayScrollLock();
    }

    async function handleNewWordRecordToggle() {
        if (newWordUploadTransition || newWordSubmitInFlight || newWordPreparationUncertain) return;
        if (isRecordingStopPending()) {
            return;
        }
        if (mediaRecorder && mediaRecorder.state === 'recording') {
            stopRecording();
            return;
        }

        const el = window.llRecorder;
        if (el.newWordCreateCategory?.checked && !(el.newWordCategoryName?.value || '').trim()) {
            markNewWordFieldError(el.newWordCategoryName);
            flashNewWordAutoStatus('error', i18n.new_word_missing_category || 'Enter a category name or disable "Create new category".');
            return;
        }

        if (isRecordingStartupPending()) {
            return;
        }

        newWordStage = 'recording';
        captureNewWordDraftBeforeRecording();
        await startRecording();
    }

    async function handleNewWordSave() {
        submitAndNext();
    }

    function handleTargetBlur(event) {
        const el = window.llRecorder;
        if (!el.newWordTextTarget) return;
        if (newWordTranscriptionInFlight || newWordTranslationInFlight) return;
        const text = recorderTargetSource(el.newWordTextTarget);
        if (newWordPrepared) {
            maybeUpdateNewWordText();
        }
        if (!text || !hasDeepl) return;
        const translationField = el.newWordTextTranslation;
        if (!translationField) return;
        const nextFocusTarget = event && event.relatedTarget ? event.relatedTarget : document.activeElement;
        if (nextFocusTarget === translationField) return;
        if ((translationField.value || '').trim() !== '') return;
        if (isNewWordFieldManual(translationField)) return;
        if (text === lastTranslationSource) return;
        maybeTranslateTargetText(text);
    }

    function handleTranslationBlur() {
        if (newWordTranscriptionInFlight || newWordTranslationInFlight) return;
        if (newWordPrepared) {
            maybeUpdateNewWordText();
        }
    }

    function canAutoPopulateNewWordField(field) {
        if (!field) return false;
        const value = (field.value || '').trim();
        return value === '' || field.__llManual === false || field.dataset.llManual === '0';
    }

    function captureNewWordDraftBeforeRecording() {
        const el = window.llRecorder;
        newWordDraftBeforeRecording = {
            target: el.newWordTextTarget?.value || '',
            translation: el.newWordTextTranslation?.value || '',
            targetManual: isNewWordFieldManual(el.newWordTextTarget) ? '1' : (el.newWordTextTarget?.dataset.llManual || ''),
            translationManual: isNewWordFieldManual(el.newWordTextTranslation) ? '1' : (el.newWordTextTranslation?.dataset.llManual || '')
        };
    }

    function restoreNewWordDraftAfterRedo() {
        const el = window.llRecorder;

        if (el.newWordTextTarget && (newWordDraftBeforeRecording.target || '').trim() !== '') {
            el.newWordTextTarget.value = newWordDraftBeforeRecording.target || '';
            setNewWordFieldManualState(el.newWordTextTarget, true);
        }

        if (el.newWordTextTranslation && (newWordDraftBeforeRecording.translation || '').trim() !== '') {
            el.newWordTextTranslation.value = newWordDraftBeforeRecording.translation || '';
            setNewWordFieldManualState(el.newWordTextTranslation, true);
        }
    }

    function resetNewWordTextSave() {
        newWordTextSaveGeneration += 1;
        newWordUploadTransition = false;
        newWordPreparationRequest = null;
        newWordTextRevision = '';
        newWordTextConflict = null;
        newWordTextRecoveryBusy = false;
        removeNewWordRecoveryControls();
        window.clearTimeout(newWordTextSaveTimer);
        newWordTextSaveTimer = null;
        // The server may still commit the old word. Its response must never
        // update a newly opened word or the restored existing-word queue.
        newWordTextSavePromise = null;
    }

    function scheduleNewWordTextSave() {
        if (!newWordPrepared) return;
        window.clearTimeout(newWordTextSaveTimer);
        if (newWordTextConflict) {
            newWordTextSaveTimer = null;
            return;
        }
        showNewWordStatus(i18n.new_word_saving || '', 'info');
        newWordTextSaveTimer = window.setTimeout(() => maybeUpdateNewWordText(), 250);
    }

    function syncNewWordSaveButton() {
        const el = window.llRecorder;
        if (isNewWordPanelActive() && el?.newWordStartBtn) {
            el.newWordStartBtn.disabled = !currentBlob || !!uploadLockState
                || newWordSubmitInFlight || newWordPreparationUncertain
                || !!newWordTextConflict || newWordTextRecoveryBusy;
        }
    }

    function getPositiveRecorderWordId(value) {
        if (typeof value !== 'number' && !(typeof value === 'string' && /^[0-9]+$/.test(value))) return 0;
        const id = Number(value);
        return Number.isSafeInteger(id) && id > 0 ? id : 0;
    }

    // Only a known Zazaki target can be edited in the alternate alphabet.
    // Receipts, retained drafts for upload, and revision comparisons all use source spelling.
    function recorderAlphabet() {
        const ids = window.ll_recorder_data?.wordset_ids;
        const alphabet = window.LLZazaki;
        return alphabet?.isBedirxan() && Array.isArray(ids) && ids.length && ids.every(id => alphabet.isTargetWordset(id))
            ? alphabet : null;
    }

    function recorderTargetSource(field) {
        const text = (field?.value || '').trim();
        return recorderAlphabet()?.toSource(text, field?.dataset.llZzaOriginal || newWordLastSaved.target) ?? text;
    }

    function showRecorderTarget(field, source) {
        const alphabet = recorderAlphabet();
        if (alphabet) alphabet.bindInput(field, source);
        else field.value = source;
    }

    function getNewWordTextDraft() {
        const el = window.llRecorder;
        return {
            target: recorderTargetSource(el.newWordTextTarget),
            translation: (el.newWordTextTranslation?.value || '').trim()
        };
    }

    function newWordTextMatches(left, right) {
        return left.target === right.target && left.translation === right.translation;
    }

    function normalizeRecorderTextReceipt(payload, wordId) {
        if (!payload || getPositiveRecorderWordId(payload.word_id) !== wordId
            || typeof payload.word_text_target !== 'string' || typeof payload.word_translation !== 'string'
            || typeof payload.text_revision !== 'string' || !payload.text_revision || payload.text_revision.length > 256) return null;
        return {
            word_id: wordId,
            word_text_target: payload.word_text_target,
            word_translation: payload.word_translation,
            post_title: typeof payload.post_title === 'string' ? payload.post_title : payload.word_text_target,
            store_in_title: payload.store_in_title !== false,
            text_revision: payload.text_revision
        };
    }

    function acknowledgeNewWordText(receipt, updateVisible) {
        newWordTextRevision = receipt.text_revision;
        newWordLastSaved = { target: receipt.word_text_target, translation: receipt.word_translation };
        if (!updateVisible) return;
        const el = window.llRecorder;
        if (el.newWordTextTarget) showRecorderTarget(el.newWordTextTarget, receipt.word_text_target);
        if (el.newWordTextTranslation) el.newWordTextTranslation.value = receipt.word_translation;
        applyNewWordTextToState({
            targetText: receipt.word_text_target,
            translationText: receipt.word_translation,
            postTitle: receipt.post_title,
            savedTranslation: receipt.word_translation,
            storeInTitle: receipt.store_in_title
        });
        images[currentImageIndex].text_revision = receipt.text_revision;
        refreshCurrentImageDisplay();
    }

    function removeNewWordRecoveryControls() {
        const panel = window.llRecorder?.newWordPanel?.querySelector('[data-ll-new-word-recovery]');
        const download = panel?.querySelector('[data-ll-new-word-download]');
        if (download) URL.revokeObjectURL(download.href);
        panel?.remove();
    }

    function renderNewWordRecoveryControls() {
        removeNewWordRecoveryControls();
        const el = window.llRecorder;
        if (!el?.newWordPanel || (!newWordTextConflict && !newWordPreparationUncertain)) return;
        const panel = document.createElement('div');
        panel.className = 'll-new-word-recovery';
        panel.dataset.llNewWordRecovery = '1';
        panel.setAttribute('role', 'group');
        const addButton = (key, attribute, callback, primary) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'll-btn ll-new-word-recovery-action ' + (primary ? 'll-btn-primary' : 'll-btn-secondary');
            button.textContent = i18n[key] || '';
            button.setAttribute(attribute, '1');
            button.disabled = newWordTextRecoveryBusy || newWordSubmitInFlight || !!newWordTextSavePromise;
            button.addEventListener('click', callback);
            panel.appendChild(button);
        };
        if (newWordPreparationUncertain) {
            if (newWordPreparationRequest && newWordPreparationRequest.retryable !== false) {
                addButton('new_word_prepare_retry', 'data-ll-new-word-retry-prepare', submitAndNext, true);
            } else if (currentBlob?.size && i18n.new_word_download_recording) {
                const download = document.createElement('a');
                download.className = 'll-btn ll-btn-secondary ll-new-word-recovery-action';
                download.dataset.llNewWordDownload = '1';
                download.textContent = i18n.new_word_download_recording;
                download.download = 'recording' + getBlobExtension(currentBlob.type);
                download.href = URL.createObjectURL(currentBlob);
                panel.appendChild(download);
            }
        } else if (newWordTextConflict.current) {
            const current = newWordTextConflict.current;
            const label = document.createElement('strong');
            label.className = 'll-new-word-recovery-label';
            label.textContent = i18n.new_word_saved_text || '';
            panel.appendChild(label);
            const preview = document.createElement('pre');
            preview.className = 'll-new-word-recovery-text';
            preview.textContent = (recorderAlphabet()?.display(current.word_text_target) ?? current.word_text_target)
                + '\n' + current.word_translation;
            panel.appendChild(preview);
            addButton('new_word_use_saved_text', 'data-ll-new-word-use-saved', () => {
                if (newWordTextRecoveryBusy || newWordSubmitInFlight || newWordTextSavePromise) return;
                newWordTextConflict = null;
                acknowledgeNewWordText(current, true);
                removeNewWordRecoveryControls();
                showNewWordStatus(i18n.new_word_saved || '', 'success');
                syncNewWordSaveButton();
            });
            addButton('new_word_save_my_changes', 'data-ll-new-word-save-local', () => {
                if (newWordTextRecoveryBusy || newWordSubmitInFlight || newWordTextSavePromise) return;
                // This revision is exactly the server text shown for review.
                // A second writer still causes another conflict, never a force write.
                newWordTextRevision = current.text_revision;
                newWordTextConflict = null;
                removeNewWordRecoveryControls();
                maybeUpdateNewWordText(true);
            }, true);
        } else {
            addButton('new_word_check_saved_text', 'data-ll-new-word-check-saved', checkCurrentNewWordText, true);
        }
        if (!panel.children.length) return;
        if (el.newWordStatus) el.newWordStatus.insertAdjacentElement('afterend', panel);
        else el.newWordPanel.prepend(panel);
    }

    function requireNewWordTextReview(current, message) {
        window.clearTimeout(newWordTextSaveTimer);
        newWordTextSaveTimer = null;
        newWordTextConflict = { current };
        const el = window.llRecorder;
        if (newWordMode && !newWordUsingPanel && el?.newWordPanel) {
            // Later recording types use the main recorder. Bring the same
            // prepared form back for review without resetting its audio or text.
            newWordUsingPanel = true;
            if (el.newWordOverlay) el.newWordOverlay.removeAttribute('hidden');
            el.newWordPanel.style.display = 'block';
            if (el.mainScreen) el.mainScreen.style.display = 'none';
            if (el.newWordToggle) el.newWordToggle.setAttribute('aria-expanded', 'true');
            activateRecorderDialog('new-word', el.newWordPanel, el.newWordToggle, el.newWordBackdrop, el.newWordBackBtn);
            syncProcessingReviewSlot();
            if (currentBlob && !processingState?.reviewReady) {
                const controls = getActiveControls();
                setAudioBlob(controls.playbackAudio, currentBlob);
                if (controls.playbackControls) controls.playbackControls.style.display = 'block';
                if (controls.recordBtn) controls.recordBtn.style.setProperty('display', 'none', 'important');
                activeRecordingControls = controls;
            }
            syncOverlayScrollLock();
        }
        flashNewWordAutoStatus('error', message || i18n.new_word_text_conflict || '');
        syncNewWordSaveButton();
        renderNewWordRecoveryControls();
    }

    async function fetchCurrentNewWordText(wordId) {
        const formData = new FormData();
        formData.append('action', 'll_get_new_word_text');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('word_id', wordId);
        const { response, payload } = await fetchJsonWithDeadline(ajaxUrl, { method: 'POST', body: formData });
        if (!response.ok || !payload?.success) throw recorderServerError(payload, i18n.new_word_text_read_failed);
        const current = normalizeRecorderTextReceipt(payload.data, wordId);
        if (!current) throw new Error('invalid_recorder_text_receipt');
        return current;
    }

    async function checkCurrentNewWordText() {
        if (newWordTextRecoveryBusy || newWordSubmitInFlight || newWordTextSavePromise || !newWordPrepared) return;
        const generation = newWordTextSaveGeneration;
        const wordId = getPositiveRecorderWordId(images[currentImageIndex]?.word_id);
        const isCurrent = () => generation === newWordTextSaveGeneration && newWordPrepared
            && getPositiveRecorderWordId(images[currentImageIndex]?.word_id) === wordId;
        newWordTextRecoveryBusy = true;
        showNewWordStatus(i18n.new_word_prepare_recovering || '', 'info');
        renderNewWordRecoveryControls();
        try {
            const current = await fetchCurrentNewWordText(wordId);
            if (!isCurrent()) return;
            const saved = { target: current.word_text_target, translation: current.word_translation };
            if (newWordTextMatches(saved, getNewWordTextDraft())) {
                newWordTextConflict = null;
                acknowledgeNewWordText(current, true);
                showNewWordStatus(i18n.new_word_saved || '', 'success');
            } else {
                requireNewWordTextReview(current);
            }
        } catch (error) {
            if (isCurrent()) requireNewWordTextReview(null, getRecorderMutationErrorMessage(error, i18n.new_word_text_read_failed));
        } finally {
            if (isCurrent()) {
                newWordTextRecoveryBusy = false;
                syncNewWordSaveButton();
                renderNewWordRecoveryControls();
            }
        }
    }

    function maybeUpdateNewWordText(force) {
        window.clearTimeout(newWordTextSaveTimer);
        newWordTextSaveTimer = null;
        if (!newWordPrepared) return Promise.resolve(true);
        if (newWordTextSavePromise) return newWordTextSavePromise;
        if (newWordTextConflict) {
            renderNewWordRecoveryControls();
            return Promise.resolve(false);
        }

        const el = window.llRecorder;
        const generation = newWordTextSaveGeneration;
        const wordId = images[currentImageIndex]?.word_id || 0;
        const isCurrentWord = () => generation === newWordTextSaveGeneration
            && newWordMode && newWordPrepared && images[currentImageIndex]?.word_id === wordId;
        if (!wordId) {
            flashNewWordAutoStatus('error', i18n.new_word_failed || '');
            return Promise.resolve(false);
        }

        const save = async () => {
            if (!newWordTextRevision) {
                // Legacy markup may not carry a revision. Only bootstrap from
                // the known original baseline; never adopt a newer writer silently.
                try {
                    const current = await fetchCurrentNewWordText(wordId);
                    if (!isCurrentWord()) return false;
                    if (!newWordTextMatches(newWordLastSaved, { target: current.word_text_target, translation: current.word_translation })) {
                        requireNewWordTextReview(current);
                        return false;
                    }
                    newWordTextRevision = current.text_revision;
                } catch (error) {
                    if (isCurrentWord()) requireNewWordTextReview(null, getRecorderMutationErrorMessage(error, i18n.new_word_text_read_failed));
                    return false;
                }
            }
            let mustSave = !!force;
            while (isCurrentWord()) {
                const targetText = recorderTargetSource(el.newWordTextTarget);
                const translationText = (el.newWordTextTranslation?.value || '').trim();
                if (!mustSave && targetText === newWordLastSaved.target && translationText === newWordLastSaved.translation) {
                    window.clearTimeout(newWordTextSaveTimer);
                    newWordTextSaveTimer = null;
                    showNewWordStatus(i18n.new_word_saved || '', 'success');
                    return true;
                }
                mustSave = false;
                showNewWordStatus(i18n.new_word_saving || '', 'info');
                const formData = new FormData();
                formData.append('action', 'll_update_new_word_text');
                formData.append('nonce', nonce);
                appendRequestLocale(formData);
                formData.append('word_id', wordId);
                formData.append('word_text_target', targetText);
                formData.append('word_text_translation', translationText);
                formData.append('expected_text_revision', newWordTextRevision);

                try {
                    const { response, payload: data } = await fetchJsonWithDeadline(ajaxUrl, { method: 'POST', body: formData });
                    if (!response.ok || !data?.success) {
                        const error = recorderServerError(data, i18n.new_word_update_text_failed);
                        error.llToolsConflict = data?.data?.code === 'recorder_text_conflict';
                        error.llToolsCurrent = data?.data?.current;
                        throw error;
                    }
                    if (!isCurrentWord()) return false;
                    const receipt = normalizeRecorderTextReceipt(data.data, wordId);
                    if (!receipt) throw new Error('invalid_recorder_text_receipt');
                    const draftUnchanged = recorderTargetSource(el.newWordTextTarget) === targetText
                        && (el.newWordTextTranslation?.value || '').trim() === translationText;
                    acknowledgeNewWordText(receipt, draftUnchanged);
                    // Read the latest fields only after the prior write settled.
                    // Save also awaits this loop, including a newer queued draft.
                } catch (err) {
                    if (!isCurrentWord()) return false;
                    const current = normalizeRecorderTextReceipt(err?.llToolsCurrent, wordId);
                    requireNewWordTextReview(current, err?.llToolsConflict
                        ? (i18n.new_word_text_conflict || '')
                        : getRecorderMutationErrorMessage(err, i18n.new_word_update_text_failed));
                    return false;
                }
            }
            return false;
        };
        const pending = save().finally(() => {
            if (newWordTextSavePromise === pending) {
                newWordTextSavePromise = null;
                syncNewWordSaveButton();
                renderNewWordRecoveryControls();
            }
        });
        newWordTextSavePromise = pending;
        return pending;
    }

    function applyNewWordTextToState(payload) {
        const img = images[currentImageIndex];
        if (!img) return;

        const targetText = payload?.targetText || '';
        const translationText = payload?.translationText || '';
        const postTitle = payload?.postTitle || '';
        const savedTranslation = payload?.savedTranslation;
        const storeInTitle = typeof payload?.storeInTitle === 'boolean' ? payload.storeInTitle : null;

        const resolvedTitle = postTitle
            || (storeInTitle === false ? (translationText || targetText) : (targetText || translationText));

        if (resolvedTitle) {
            img.title = resolvedTitle;
            img.word_title = resolvedTitle;
        }

        img.word_text_target = targetText;
        img.word_text_translation = typeof savedTranslation === 'string' ? savedTranslation : translationText;
        if (typeof savedTranslation === 'string' && savedTranslation !== '') {
            img.word_translation = savedTranslation;
        } else if (typeof translationText === 'string') {
            img.word_translation = translationText;
        }

        img.use_word_display = true;
    }

    function getBlobExtension(mimeType) {
        const blobTypeRaw = (mimeType || '').toLowerCase();
        const blobType = blobTypeRaw.split(';', 1)[0].trim();

        // Prefer container hints over codec hints so "audio/webm;codecs=pcm"
        // still uploads as .webm instead of being mislabeled as .wav.
        if (blobType.includes('webm')) return '.webm';
        if (blobType.includes('ogg')) return '.ogg';
        if (blobType.includes('wav') || blobType.includes('wave')) return '.wav';
        if (blobType.includes('mpeg') || blobType.includes('mp3')) return '.mp3';
        if (blobType.includes('m4a')) return '.m4a';
        if (blobType.includes('mp4')) return '.mp4';
        if (blobType.includes('aac')) return '.aac';
        if (blobType.includes('pcm')) return '.wav';
        return '.webm';
    }

    function createAbortError() {
        const err = new Error('Request aborted');
        err.name = 'AbortError';
        return err;
    }

    function waitForDuration(ms, signal) {
        if (!ms || ms <= 0) {
            return Promise.resolve();
        }

        return new Promise((resolve, reject) => {
            let settled = false;
            const onAbort = () => {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                if (signal) {
                    signal.removeEventListener('abort', onAbort);
                }
                reject(createAbortError());
            };
            const timer = setTimeout(() => {
                if (settled) return;
                settled = true;
                if (signal) {
                    signal.removeEventListener('abort', onAbort);
                }
                resolve();
            }, ms);

            if (signal) {
                if (signal.aborted) {
                    onAbort();
                    return;
                }
                signal.addEventListener('abort', onAbort, { once: true });
            }
        });
    }

    async function pollNewWordTranscription(transcriptId, wordsetIds, wordsetLegacy, signal) {
        if (!transcriptId) {
            throw recorderServerError(null, i18n.transcription_timeout);
        }

        for (let attempt = 0; attempt < transcribePollAttempts; attempt++) {
            if (signal?.aborted || newWordAutoCancelled) {
                throw createAbortError();
            }

            if (attempt > 0) {
                await waitForDuration(transcribePollIntervalMs, signal);
            }

            const formData = new FormData();
            formData.append('action', 'll_transcribe_recording_status');
            formData.append('nonce', nonce);
            appendRequestLocale(formData);
            formData.append('transcript_id', transcriptId);
            formData.append('wordset_ids', JSON.stringify(wordsetIds));
            formData.append('wordset', wordsetLegacy);

            const { response, payload: data } = await fetchJsonWithDeadline(ajaxUrl, {
                method: 'POST',
                body: formData,
                signal
            });
            if (!response.ok || !data?.success) {
                throw recorderServerError(data, i18n.transcription_request_failed);
            }

            const payload = data.data || {};
            if (!payload.pending) {
                return payload;
            }
        }

        throw recorderServerError(null, i18n.transcription_timeout);
    }

    async function maybeTranslateTargetText(text) {
        const el = window.llRecorder;
        if (!hasDeepl || !text) return;
        if (newWordTranslationInFlight) return;

        newWordAutoCancelled = false;
        newWordTranslationInFlight = true;
        if (newWordTranslateAbort) {
            newWordTranslateAbort.abort();
        }
        const translateController = new AbortController();
        newWordTranslateAbort = translateController;
        updateNewWordAutoUI();

        const wordsetIds = Array.isArray(window.ll_recorder_data?.wordset_ids) ? window.ll_recorder_data.wordset_ids : [];
        const wordsetLegacy = window.ll_recorder_data?.wordset || '';

        const formData = new FormData();
        formData.append('action', 'll_translate_recording_text');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('text', text);
        formData.append('wordset_ids', JSON.stringify(wordsetIds));
        formData.append('wordset', wordsetLegacy);

        try {
            const response = await fetchCommitSensitiveRequest(ajaxUrl, {
                method: 'POST',
                body: formData,
                signal: translateController.signal
            });
            const data = await response.json();
            if (!response.ok || !data?.success) {
                throw recorderServerError(data, i18n.translation_request_failed);
            }

            if (newWordAutoCancelled || translateController.signal.aborted) {
                return;
            }

            const translation = data.data?.translation || '';
            if (translation && el.newWordTextTranslation) {
                if (canAutoPopulateNewWordField(el.newWordTextTranslation)) {
                    el.newWordTextTranslation.value = translation;
                    setNewWordFieldManualState(el.newWordTextTranslation, false);
                }
            }
            lastTranslationSource = text;
            if (newWordPrepared) {
                await maybeUpdateNewWordText(true);
            }
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            flashNewWordAutoStatus('error', getRecorderMutationErrorMessage(err, i18n.translation_request_failed));
        } finally {
            newWordTranslationInFlight = false;
            if (newWordTranslateAbort === translateController) {
                newWordTranslateAbort = null;
            }
            updateNewWordAutoUI();
        }
    }

    async function maybeTranscribeNewWordRecording(blob) {
        if (!blob || !isNewWordPanelActive() || newWordTranscriptionDone || newWordTranscriptionInFlight) return;
        const el = window.llRecorder;

        if (!hasAssemblyAI) {
            newWordTranscriptionDone = true;
            return;
        }

        newWordAutoCancelled = false;
        newWordTranscriptionInFlight = true;
        if (newWordTranscribeAbort) {
            newWordTranscribeAbort.abort();
        }
        const transcribeController = new AbortController();
        newWordTranscribeAbort = transcribeController;
        updateNewWordAutoUI();

        const wordsetIds = Array.isArray(window.ll_recorder_data?.wordset_ids) ? window.ll_recorder_data.wordset_ids : [];
        const wordsetLegacy = window.ll_recorder_data?.wordset || '';
        const filename = `recording${getBlobExtension(blob?.type || '')}`;

        const formData = new FormData();
        formData.append('action', 'll_transcribe_recording');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('audio', blob, filename);
        formData.append('wordset_ids', JSON.stringify(wordsetIds));
        formData.append('wordset', wordsetLegacy);

        try {
            const response = await fetchCommitSensitiveRequest(ajaxUrl, {
                method: 'POST',
                body: formData,
                signal: transcribeController.signal
            });
            const data = await response.json();
            if (!response.ok || !data?.success) {
                throw recorderServerError(data, i18n.transcription_request_failed);
            }

            let resultData = data.data || {};
            if (resultData.pending) {
                resultData = await pollNewWordTranscription(
                    resultData.transcript_id || '',
                    wordsetIds,
                    wordsetLegacy,
                    transcribeController.signal
                );
            }

            if (newWordAutoCancelled || transcribeController.signal.aborted) {
                return;
            }

            const transcript = (resultData.transcript || '').trim();
            const translation = (resultData.translation || '').trim();

            if (transcript && el.newWordTextTarget) {
                if (canAutoPopulateNewWordField(el.newWordTextTarget)) {
                    showRecorderTarget(el.newWordTextTarget, transcript);
                    setNewWordFieldManualState(el.newWordTextTarget, false);
                }
            }

            if (translation && el.newWordTextTranslation) {
                if (canAutoPopulateNewWordField(el.newWordTextTranslation)) {
                    el.newWordTextTranslation.value = translation;
                    setNewWordFieldManualState(el.newWordTextTranslation, false);
                }
            }

            if (newWordPrepared) {
                await maybeUpdateNewWordText(true);
            }

            newWordTranscriptionDone = true;
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            flashNewWordAutoStatus('error', getRecorderMutationErrorMessage(err, i18n.transcription_request_failed));
        } finally {
            newWordTranscriptionInFlight = false;
            if (newWordTranscribeAbort === transcribeController) {
                newWordTranscribeAbort = null;
            }
            updateNewWordAutoUI();
        }
    }

    function getRecordingTypeSlug(item) {
        if (typeof item === 'string') {
            return item;
        }
        return item?.slug || '';
    }

    function getRecordingTypeOrderIndex(slug) {
        if (!slug) return Number.MAX_SAFE_INTEGER;
        const idx = recordingTypeOrder.indexOf(slug);
        return idx === -1 ? Number.MAX_SAFE_INTEGER : idx;
    }

    function compareRecordingTypes(left, right) {
        const leftSlug = getRecordingTypeSlug(left);
        const rightSlug = getRecordingTypeSlug(right);
        const orderDiff = getRecordingTypeOrderIndex(leftSlug) - getRecordingTypeOrderIndex(rightSlug);
        if (orderDiff !== 0) {
            return orderDiff;
        }
        return localeTextCompare(leftSlug, rightSlug);
    }

    function sortRecordingTypes(list) {
        if (!Array.isArray(list)) return [];
        const sorted = list.slice().sort(compareRecordingTypes);
        const seen = new Set();
        const deduped = [];
        sorted.forEach(item => {
            const slug = getRecordingTypeSlug(item);
            if (!slug || seen.has(slug)) return;
            seen.add(slug);
            deduped.push(item);
        });
        return deduped;
    }

    function getRecordingTypeIcon(slug) {
        if (slug && recordingTypeIcons[slug]) {
            return recordingTypeIcons[slug];
        }
        return recordingTypeIcons.default || '';
    }

    function humanizeRecordingTypeSlug(rawValue) {
        return String(rawValue || '')
            .split(/[-_]+/)
            .filter(Boolean)
            .map(part => part.charAt(0).toUpperCase() + part.slice(1))
            .join(' ');
    }

    function getRecordingTypeEntry(slug, typeList) {
        if (!slug) return null;
        const normalizedSlug = String(slug);
        const localTypes = Array.isArray(typeList) ? typeList : [];
        const localMatch = localTypes.find(item => getRecordingTypeSlug(item) === normalizedSlug);
        if (localMatch && typeof localMatch === 'object') {
            return localMatch;
        }

        const globalTypes = Array.isArray(window.ll_recorder_data?.recording_types)
            ? window.ll_recorder_data.recording_types
            : [];
        const globalMatch = globalTypes.find(item => getRecordingTypeSlug(item) === normalizedSlug);
        if (globalMatch && typeof globalMatch === 'object') {
            return globalMatch;
        }
        return null;
    }

    function getRecordingTypeLabel(slug, typeList) {
        if (!slug) return '';
        const entry = getRecordingTypeEntry(slug, typeList);
        if (entry) {
            const name = (typeof entry.name === 'string') ? entry.name.trim() : '';
            if (name) {
                return name;
            }

            const rawLabel = (typeof entry.label === 'string') ? entry.label.trim() : '';
            if (rawLabel) {
                const icon = (typeof entry.icon === 'string') ? entry.icon.trim() : '';
                if (icon && rawLabel.indexOf(icon) === 0) {
                    const labelWithoutIcon = rawLabel.slice(icon.length).trim();
                    if (labelWithoutIcon) {
                        return labelWithoutIcon;
                    }
                }
                return rawLabel;
            }
        }

        const types = Array.isArray(typeList) && typeList.length
            ? typeList
            : (Array.isArray(window.ll_recorder_data?.recording_types)
                ? window.ll_recorder_data.recording_types
                : []);
        const match = types.find(item => getRecordingTypeSlug(item) === slug);
        if (typeof match === 'string') {
            return humanizeRecordingTypeSlug(match);
        }
        return humanizeRecordingTypeSlug(slug);
    }

    function getRecordingTypeDisplay(slug, typeList) {
        const entry = getRecordingTypeEntry(slug, typeList);
        const label = getRecordingTypeLabel(slug, typeList);
        const iconFromEntry = (entry && typeof entry.icon === 'string') ? entry.icon.trim() : '';
        const icon = iconFromEntry || getRecordingTypeIcon(slug);
        const decorated = icon ? `${icon} ${label}` : label;
        return {
            icon,
            label,
            text: decorated,
            selectText: decorated
        };
    }

    function getNewWordCreateCategoryTypes() {
        const el = window.llRecorder;
        if (!el?.newWordTypesWrap) return { types: [], selected: [] };
        const inputs = Array.from(el.newWordTypesWrap.querySelectorAll('input[type="checkbox"]'));
        const types = inputs
            .map(input => {
                const name = (input.dataset.typeName || '').trim();
                return { slug: input.value, name };
            })
            .filter(type => type.slug);
        const selected = inputs
            .filter(input => input.checked)
            .map(input => input.value)
            .filter(Boolean);
        return { types, selected };
    }

    function getNewWordCategoryTypeCacheKey(categorySlug) {
        const wordsetIds = Array.isArray(window.ll_recorder_data?.wordset_ids)
            ? window.ll_recorder_data.wordset_ids.map(id => String(id)).filter(Boolean).sort()
            : [];
        const legacyWordset = String(window.ll_recorder_data?.wordset || '').trim();
        return `${wordsetIds.join(',')}|${legacyWordset}|${categorySlug}`;
    }

    function requestNewWordCategoryTypes(categorySlug) {
        const normalizedCategory = String(categorySlug || '').trim();
        const fallbackMessage = i18n.request_failed || 'Request failed';
        if (!ajaxUrl || !nonce || !normalizedCategory) {
            return Promise.resolve({ ready: false, invalid: true, message: fallbackMessage });
        }

        const cacheKey = getNewWordCategoryTypeCacheKey(normalizedCategory);
        const cachedTypes = newWordCategoryTypeCache[cacheKey];
        if (Array.isArray(cachedTypes) && cachedTypes.length > 0) {
            return Promise.resolve({
                ready: true,
                category: normalizedCategory,
                cacheKey,
                types: cachedTypes.slice(),
                cached: true,
            });
        }

        if (
            newWordCategoryTypeRequest
            && newWordCategoryTypeRequest.cacheKey === cacheKey
            && newWordCategoryTypeRequest.promise
        ) {
            return newWordCategoryTypeRequest.promise;
        }

        if (newWordCategoryTypeAbort) {
            newWordCategoryTypeAbort.abort();
        }

        const controller = new AbortController();
        const requestGeneration = ++newWordCategoryTypeRequestGeneration;
        const requestState = {
            cacheKey,
            category: normalizedCategory,
            controller,
            generation: requestGeneration,
            promise: null,
        };
        newWordCategoryTypeAbort = controller;

        const formData = new FormData();
        formData.append('action', 'll_get_recording_types_for_category');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('category', normalizedCategory);
        formData.append('wordset_ids', JSON.stringify(window.ll_recorder_data?.wordset_ids || []));
        formData.append('wordset', window.ll_recorder_data?.wordset || '');
        formData.append('include_types', window.ll_recorder_data?.include_types || '');
        formData.append('exclude_types', window.ll_recorder_data?.exclude_types || '');

        requestState.promise = (async () => {
            let timeoutId = null;
            let timedOut = false;
            try {
                const timeoutPromise = new Promise((resolve, reject) => {
                    timeoutId = setTimeout(() => {
                        timedOut = true;
                        controller.abort();
                        reject(new Error(fallbackMessage));
                    }, newWordCategoryTypeRequestTimeoutMs);
                });
                const response = await Promise.race([
                    fetch(ajaxUrl, { method: 'POST', body: formData, signal: controller.signal }),
                    timeoutPromise,
                ]);
                if (!response.ok) {
                    throw new Error(fallbackMessage);
                }
                const contentType = response.headers.get('content-type') || '';
                if (!contentType.includes('application/json')) {
                    throw new Error(i18n.invalid_response || fallbackMessage);
                }
                const data = await response.json();
                if (
                    controller.signal.aborted
                    || requestGeneration !== newWordCategoryTypeRequestGeneration
                    || newWordCategoryTypeRequest !== requestState
                ) {
                    return {
                        ready: false,
                        stale: true,
                        category: normalizedCategory,
                        cacheKey,
                    };
                }
                if (!data.success) {
                    return {
                        ready: false,
                        category: normalizedCategory,
                        cacheKey,
                        message: getAjaxErrorMessage(data, fallbackMessage),
                    };
                }

                const types = sortRecordingTypes(
                    Array.isArray(data.data?.recording_types) ? data.data.recording_types : []
                );
                if (!types.length) {
                    return {
                        ready: false,
                        category: normalizedCategory,
                        cacheKey,
                        message: fallbackMessage,
                    };
                }

                newWordCategoryTypeCache[cacheKey] = types;
                const currentCategory = String(window.llRecorder?.newWordCategory?.value || '').trim();
                if (getNewWordCategoryTypeCacheKey(currentCategory) === cacheKey) {
                    updateNewWordRecordingTypeLabel();
                }
                return {
                    ready: true,
                    category: normalizedCategory,
                    cacheKey,
                    types: types.slice(),
                };
            } catch (err) {
                if (timedOut) {
                    return {
                        ready: false,
                        timedOut: true,
                        category: normalizedCategory,
                        cacheKey,
                        message: fallbackMessage,
                    };
                }
                if (
                    (err && err.name === 'AbortError')
                    || controller.signal.aborted
                    || requestGeneration !== newWordCategoryTypeRequestGeneration
                ) {
                    return {
                        ready: false,
                        stale: true,
                        aborted: true,
                        category: normalizedCategory,
                        cacheKey,
                    };
                }
                return {
                    ready: false,
                    category: normalizedCategory,
                    cacheKey,
                    message: fallbackMessage,
                };
            } finally {
                if (timeoutId !== null) {
                    clearTimeout(timeoutId);
                }
                if (newWordCategoryTypeRequest === requestState) {
                    newWordCategoryTypeRequest = null;
                }
                if (newWordCategoryTypeAbort === controller) {
                    newWordCategoryTypeAbort = null;
                }
            }
        })();
        newWordCategoryTypeRequest = requestState;

        return requestState.promise;
    }

    async function waitForNewWordCategoryTypeBeforeCapture(startupToken, controls) {
        if (!controls?.isNewWordPanel || !isNewWordPanelActive() || newWordPrepared) {
            return { ready: true };
        }

        const el = window.llRecorder;
        if (el.newWordCreateCategory?.checked) {
            return { ready: true };
        }

        const category = String(el.newWordCategory?.value || '').trim();
        const cacheKey = getNewWordCategoryTypeCacheKey(category);
        const result = await requestNewWordCategoryTypes(category);
        if (!pendingRecordingStart || pendingRecordingStart.token !== startupToken) {
            return { ready: false, cancelled: true };
        }

        const currentCategory = String(el.newWordCategory?.value || '').trim();
        const contextIsCurrent = isNewWordPanelActive()
            && !newWordPrepared
            && !el.newWordCreateCategory?.checked
            && currentCategory === category
            && getNewWordCategoryTypeCacheKey(currentCategory) === cacheKey;
        if (
            !contextIsCurrent
            || !result
            || result.stale
            || result.cacheKey !== cacheKey
            || result.category !== category
        ) {
            return { ready: false, stale: true };
        }
        if (!result.ready || !Array.isArray(result.types) || !result.types.length) {
            return {
                ready: false,
                message: result.message || i18n.request_failed || 'Request failed',
            };
        }

        updateNewWordRecordingTypeLabel();
        return {
            ready: true,
            category,
            cacheKey,
            recordingType: getRecordingTypeSlug(result.types[0]),
        };
    }

    function updateNewWordRecordingTypeLabel() {
        const el = window.llRecorder;
        if (!el?.newWordRecordingType || !el.newWordRecordingTypeLabel) return;

        if (!isNewWordPanelActive()) {
            el.newWordRecordingType.style.display = 'none';
            return;
        }

        let slug = '';
        let labelText = '';

        if (newWordPrepared) {
            const img = images[currentImageIndex];
            const missing = Array.isArray(img?.missing_types) ? img.missing_types : [];
            slug = el.recordingTypeSelect?.value || missing[0] || '';
            labelText = getRecordingTypeDisplay(slug).text;
        } else if (el.newWordCreateCategory?.checked) {
            const { types, selected } = getNewWordCreateCategoryTypes();
            const ordered = selected.length ? sortRecordingTypes(selected) : sortRecordingTypes(types);
            const first = ordered[0];
            slug = typeof first === 'string' ? first : first?.slug || '';
            labelText = getRecordingTypeDisplay(slug, types).text;
        } else {
            const categorySlug = el.newWordCategory?.value || lastNewWordCategory || 'uncategorized';
            const cached = newWordCategoryTypeCache[getNewWordCategoryTypeCacheKey(categorySlug)];
            if (Array.isArray(cached) && cached.length) {
                const ordered = sortRecordingTypes(cached);
                const first = ordered[0];
                slug = typeof first === 'string' ? first : first?.slug || '';
                labelText = getRecordingTypeDisplay(slug, cached).text;
            } else if (categorySlug) {
                requestNewWordCategoryTypes(categorySlug);
            }
        }

        if (!labelText) {
            el.newWordRecordingType.style.display = 'none';
            return;
        }

        el.newWordRecordingTypeLabel.textContent = labelText;
        el.newWordRecordingType.style.display = 'inline-flex';
    }

    function updateRecordingTypeOptions(types) {
        const el = window.llRecorder;
        if (!el?.recordingTypeSelect) return;
        const orderedTypes = sortRecordingTypes(types);
        if (orderedTypes.length && typeof orderedTypes[0] === 'object') {
            window.ll_recorder_data.recording_types = orderedTypes;
        }
        setTypeForCurrentImage();
    }

    function createNewWordPreparationId() {
        if (!window.crypto || typeof window.crypto.getRandomValues !== 'function') return '';
        const random = new Uint8Array(16);
        try { window.crypto.getRandomValues(random); } catch (_) { return ''; }
        return Math.floor(Date.now() / 1000) + '-'
            + Array.from(random, value => value.toString(16).padStart(2, '0')).join('');
    }

    async function prepareNewWordRecording(options = {}) {
        const { keepPanel = false, preserveCurrentRecording = false } = options;
        const el = window.llRecorder;
        if (!el.newWordPanel || !allowNewWords) return false;
        if (newWordPrepared) return true;
        if (newWordPreparationUncertain && !newWordPreparationRequest) {
            flashNewWordAutoStatus('error', i18n.new_word_prepare_unknown || i18n.new_word_prepare_failed || '');
            return false;
        }

        const createCategory = !!el.newWordCreateCategory?.checked;
        const newCategoryName = (el.newWordCategoryName?.value || '').trim();
        if (!newWordPreparationRequest && createCategory && !newCategoryName) {
            markNewWordFieldError(el.newWordCategoryName);
            flashNewWordAutoStatus('error', i18n.new_word_missing_category || 'Enter a category name or disable "Create new category".');
            return false;
        }

        const targetText = recorderTargetSource(el.newWordTextTarget);
        const translationText = (el.newWordTextTranslation?.value || '').trim();
        const category = el.newWordCategory?.value || 'uncategorized';
        lastNewWordCategory = category;

        const wordsetIds = Array.isArray(window.ll_recorder_data?.wordset_ids) ? window.ll_recorder_data.wordset_ids : [];
        const wordsetLegacy = window.ll_recorder_data?.wordset || '';
        const includeTypes = window.ll_recorder_data?.include_types || '';
        const excludeTypes = window.ll_recorder_data?.exclude_types || '';

        let formData = new FormData();
        formData.append('action', 'll_prepare_new_word_recording');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('category', category);
        formData.append('create_category', createCategory ? '1' : '0');
        formData.append('new_category_name', newCategoryName);
        formData.append('word_text_target', targetText);
        formData.append('word_text_translation', translationText);
        formData.append('wordset_ids', JSON.stringify(wordsetIds));
        formData.append('wordset', wordsetLegacy);
        formData.append('include_types', includeTypes);
        formData.append('exclude_types', excludeTypes);

        if (createCategory && el.newWordTypesWrap) {
            const selected = Array.from(el.newWordTypesWrap.querySelectorAll('input[type="checkbox"]:checked'))
                .map(input => input.value)
                .filter(Boolean);
            selected.forEach(slug => {
                formData.append('new_category_types[]', slug);
            });
        }

        const recovering = newWordPreparationUncertain;
        if (newWordPreparationRequest) {
            // The receipt is bound to this exact payload. New text typed while
            // recovering is retained locally and saved conditionally afterward.
            formData = new FormData();
            newWordPreparationRequest.entries.forEach(([key, value]) => formData.append(key, value));
        } else {
            const preparationId = createNewWordPreparationId();
            if (!preparationId) {
                flashNewWordAutoStatus('error', i18n.request_failed || i18n.new_word_prepare_failed || '');
                return false;
            }
            formData.append('preparation_id', preparationId);
            newWordPreparationRequest = { entries: Array.from(formData.entries()), target: targetText, translation: translationText };
        }
        const generation = newWordTextSaveGeneration;
        const request = newWordPreparationRequest;
        const isCurrentPreparation = () => generation === newWordTextSaveGeneration && newWordMode;
        if (el.newWordStartBtn) el.newWordStartBtn.disabled = true;
        if (el.newWordBackBtn) el.newWordBackBtn.disabled = true;
        if (el.newWordRecordBtn) el.newWordRecordBtn.disabled = true;
        newWordPreparationUncertain = true;
        showNewWordStatus(recovering ? (i18n.new_word_prepare_recovering || '') : (i18n.new_word_preparing || ''), 'info');
        removeNewWordRecoveryControls();
        try {
            const { response, payload: data } = await fetchJsonWithDeadline(ajaxUrl, { method: 'POST', body: formData });
            if (!isCurrentPreparation()) return false;
            if (!data?.success || !response.ok) {
                if (data?.success === false && data.safe_to_retry === true) {
                    newWordPreparationUncertain = false;
                    newWordPreparationRequest = null;
                } else if (data?.data?.retryable === false) {
                    request.retryable = false;
                } else if (['recorder_preparation_expired', 'recorder_preparation_mismatch',
                    'recorder_preparation_incomplete', 'recorder_preparation_unavailable',
                    'recorder_receipt_invalid'].includes(data?.data?.code)) {
                    request.retryable = false;
                }
                throw recorderServerError(data, i18n.new_word_prepare_failed);
            }

            const word = data.data?.word;
            const preparedWordId = getPositiveRecorderWordId(word?.word_id);
            if (!word || typeof word !== 'object' || Array.isArray(word)
                || !Number.isSafeInteger(preparedWordId) || preparedWordId <= 0) {
                throw new Error(i18n.new_word_missing_data || 'Missing word data');
            }
            word.word_id = preparedWordId;
            const recordingTypes = sortRecordingTypes(data.data?.recording_types || []);
            normalizeImageRecordingTypeState(word);

            mutateLockedRecordingContext(() => {
                if (data.data?.category?.slug && el.newWordCategory) {
                    const slug = data.data.category.slug;
                    const name = data.data.category.name || slug;
                    const exists = Array.from(el.newWordCategory.options).some(opt => opt.value === slug);
                    if (!exists) {
                        const opt = document.createElement('option');
                        opt.value = slug;
                        opt.textContent = name;
                        el.newWordCategory.appendChild(opt);
                    }
                    el.newWordCategory.value = slug;
                    lastNewWordCategory = slug;
                }

                window.ll_recorder_data.images = [word];
                images.length = 0;
                images.push(word);
                currentImageIndex = 0;
                updateRecordingTypeOptions(recordingTypes);
            });
            syncLockedRecordingContextValues();

            newWordPrepared = true;
            newWordPreparationUncertain = false;
            newWordTextRevision = typeof word.text_revision === 'string' && word.text_revision.length <= 256 ? word.text_revision : '';
            newWordStage = 'recording';
            newWordUsingPanel = !!keepPanel;
            newWordTranscriptionDone = false;
            newWordTranscriptionInFlight = false;
            newWordLastSaved = {
                target: typeof word.word_text_target === 'string' ? word.word_text_target : request.target,
                translation: typeof word.word_translation === 'string' ? word.word_translation : request.translation
            };

            if (el.categorySelect) el.categorySelect.disabled = true;
            if (el.wordsetSelect) el.wordsetSelect.disabled = true;
            if (el.newWordToggle) el.newWordToggle.disabled = true;

            if (keepPanel) {
                if (el.newWordOverlay) el.newWordOverlay.removeAttribute('hidden');
                if (el.newWordPanel) el.newWordPanel.style.display = 'block';
                if (el.mainScreen) el.mainScreen.style.display = 'none';
                if (el.newWordToggle) el.newWordToggle.setAttribute('aria-expanded', 'true');
                activateRecorderDialog('new-word', el.newWordPanel, el.newWordToggle, el.newWordBackdrop, el.newWordBackBtn);
            } else {
                if (el.newWordOverlay) el.newWordOverlay.setAttribute('hidden', 'hidden');
                if (el.newWordPanel) el.newWordPanel.style.display = 'none';
                if (el.mainScreen) el.mainScreen.style.display = 'flex';
                if (el.newWordToggle) el.newWordToggle.setAttribute('aria-expanded', 'false');
                deactivateRecorderDialog(el.newWordPanel, true, el.recordBtn);
            }
            syncProcessingReviewSlot();

            if (preserveCurrentRecording) {
                renderCurrentImageDisplay(word);
            } else {
                loadImage(0);
            }
            return true;
        } catch (err) {
            if (!isCurrentPreparation()) return false;
            flashNewWordAutoStatus('error', newWordPreparationUncertain
                ? (err?.llToolsUserMessage || i18n.new_word_prepare_unknown || i18n.new_word_prepare_failed || '')
                : getRecorderMutationErrorMessage(err, i18n.new_word_prepare_failed));
            return false;
        } finally {
            if (isCurrentPreparation()) {
                syncNewWordSaveButton();
                if (el.newWordBackBtn) el.newWordBackBtn.disabled = newWordPreparationUncertain;
                if (el.newWordRecordBtn) el.newWordRecordBtn.disabled = newWordPreparationUncertain;
                if (el.newWordRedoBtn) el.newWordRedoBtn.disabled = newWordPreparationUncertain;
                renderNewWordRecoveryControls();
            }
        }
    }

    // Fit text inside its container for text-only cards
    function fitTextToContainer(el, attempt = 0) {
        if (!el) return;
        const card = el.closest('.flashcard-container');
        if (!card) return;

        const rect = card.getBoundingClientRect();
        if (rect.width <= 5 || rect.height <= 5) {
            if (attempt < 4) {
                requestAnimationFrame(() => fitTextToContainer(el, attempt + 1));
            }
            return;
        }

        const computed = getComputedStyle(el);
        const paddingX = (parseFloat(computed.paddingLeft) || 0) + (parseFloat(computed.paddingRight) || 0);
        const paddingY = (parseFloat(computed.paddingTop) || 0) + (parseFloat(computed.paddingBottom) || 0);

        // Match quiz sizing: measure available box and shrink until it fits
        const boxH = Math.max(1, rect.height - paddingY);
        const boxW = Math.max(1, rect.width - paddingX);
        const fontFamily = (window.LLFlashcards && LLFlashcards.Util && typeof LLFlashcards.Util.measureTextWidth === 'function')
            ? null
            : (getComputedStyle(el).fontFamily || 'sans-serif');

        const measureWidth = (text, fs, nowrap) => {
            if (window.LLFlashcards && LLFlashcards.Util && typeof LLFlashcards.Util.measureTextWidth === 'function') {
                return LLFlashcards.Util.measureTextWidth(text, fs + 'px ' + (fontFamily || getComputedStyle(el).fontFamily || 'sans-serif'));
            }
            // Fallback: approximate using a hidden clone
            const clone = el.cloneNode(true);
            clone.style.visibility = 'hidden';
            clone.style.position = 'absolute';
            clone.style.fontSize = fs + 'px';
            clone.style.lineHeight = fs + 'px';
            clone.style.whiteSpace = nowrap ? 'nowrap' : 'normal';
            clone.style.maxWidth = nowrap ? 'none' : rect.width + 'px';
            clone.style.width = 'auto';
            card.appendChild(clone);
            const w = clone.scrollWidth;
            card.removeChild(clone);
            return w;
        };

        const text = el.textContent || '';
        const words = text.trim().split(/\s+/).filter(Boolean);
        const maxSize = 56;
        const minSize = 12;
        for (let fs = maxSize; fs >= minSize; fs--) {
            const longestWordWidth = words.length
                ? Math.max(...words.map(word => measureWidth(word, fs, true)))
                : measureWidth(text, fs, true);
            if (longestWordWidth > boxW) continue;
            el.style.fontSize = fs + 'px';
            el.style.lineHeight = fs + 'px';
            el.style.maxWidth = rect.width + 'px';
            el.style.whiteSpace = 'normal';
            el.style.wordBreak = 'normal';
            el.style.overflowWrap = 'break-word';
            if ((el.scrollHeight - paddingY) <= boxH) {
                break;
            }
        }
    }

    function setTypeForCurrentImage() {
        const el = window.llRecorder;
        if (!el.recordingTypeSelect) return;

        const img = images[currentImageIndex];
        if (img) {
            normalizeImageRecordingTypeState(img);
        }

        const previousValue = String(el.recordingTypeSelect.value || '');
        const preferredValue = (img && Array.isArray(img.missing_types) && img.missing_types.length)
            ? img.missing_types[0]
            : previousValue;
        const nextValue = syncRecordingTypeSelectOptionsForImage(img, preferredValue);

        if (!nextValue) {
            renderRecordingTypeChoices();
            updateNewWordRecordingTypeLabel();
            return;
        }

        if (previousValue !== nextValue) {
            // Trigger dependent listeners so mirrored UI and labels stay in sync.
            el.recordingTypeSelect.dispatchEvent(new Event('change', { bubbles: true }));
            return;
        }

        renderRecordingTypeChoices();
        updateNewWordRecordingTypeLabel();
    }

    function showStatus(message, type) {
        const el = window.llRecorder;
        if (!el) return;
        if (isNewWordPanelActive()) {
            if (showNewWordStatus(message, type)) {
                return;
            }
            if (type === 'error') {
                flashNewWordAutoStatus('error', message);
            }
            return;
        }
        if (!el.status) return;
        el.status.textContent = message;
        el.status.className = 'll-upload-status';
        if (type) el.status.classList.add(type);
    }

    function showNewWordStatus(message, type) {
        const el = window.llRecorder;
        if (!el?.newWordStatus) return false;

        const text = String(message || '').trim();
        if (!text) {
            clearNewWordStatus();
            return true;
        }

        el.newWordStatus.hidden = false;
        el.newWordStatus.textContent = text;
        el.newWordStatus.className = 'll-new-word-status';
        if (type) el.newWordStatus.classList.add(type);
        return true;
    }

    function clearNewWordStatus() {
        const el = window.llRecorder;
        if (!el?.newWordStatus) return;

        el.newWordStatus.hidden = true;
        el.newWordStatus.textContent = '';
        el.newWordStatus.className = 'll-new-word-status';
    }

    function clearUploadFeedback() {
        const el = window.llRecorder;
        if (!el?.uploadFeedback) return;
        el.uploadFeedback.hidden = true;
        el.uploadFeedback.classList.remove('is-indeterminate');
        el.uploadFeedback.setAttribute('aria-busy', 'false');
        if (el.uploadFeedbackLabel) {
            el.uploadFeedbackLabel.textContent = '';
        }
        if (el.uploadFeedbackValue) {
            el.uploadFeedbackValue.textContent = '';
            el.uploadFeedbackValue.hidden = true;
        }
        if (el.uploadProgressBar) {
            el.uploadProgressBar.setAttribute('aria-valuenow', '0');
            el.uploadProgressBar.removeAttribute('aria-label');
        }
        if (el.uploadProgressFill) {
            el.uploadProgressFill.style.width = '0%';
        }
    }

    function setUploadFeedback(message, progress = null, options = {}) {
        const el = window.llRecorder;
        if (!el?.uploadFeedback || !el.uploadFeedbackLabel || !el.uploadProgressBar || !el.uploadProgressFill) return;

        const hasProgress = Number.isFinite(progress);
        const clampedProgress = hasProgress
            ? Math.max(0, Math.min(100, Math.round(progress)))
            : null;

        el.uploadFeedback.hidden = false;
        el.uploadFeedback.classList.toggle('is-indeterminate', !hasProgress || !!options.indeterminate);
        el.uploadFeedback.setAttribute('aria-busy', options.busy === false ? 'false' : 'true');
        el.uploadFeedbackLabel.textContent = String(message || i18n.uploading || 'Uploading...');
        el.uploadProgressBar.setAttribute('aria-label', el.uploadFeedbackLabel.textContent);

        if (hasProgress) {
            el.uploadProgressBar.setAttribute('aria-valuenow', String(clampedProgress));
            el.uploadProgressFill.style.width = `${clampedProgress}%`;
            if (el.uploadFeedbackValue) {
                el.uploadFeedbackValue.hidden = false;
                el.uploadFeedbackValue.textContent = `${clampedProgress}%`;
            }
            return;
        }

        el.uploadProgressBar.removeAttribute('aria-valuenow');
        el.uploadProgressFill.style.width = '';
        if (el.uploadFeedbackValue) {
            el.uploadFeedbackValue.textContent = '';
            el.uploadFeedbackValue.hidden = true;
        }
    }

    function beginUploadLock() {
        const el = window.llRecorder;
        if (!el) return;
        if (uploadLockState) return;

        const controls = [
            el.categorySelect,
            el.wordsetSelect,
            el.recordingTypeSelect,
            el.recordBtn,
            el.skipBtn,
            el.hideBtn,
            el.submitBtn,
            el.redoBtn,
            el.reviewSubmitBtn,
            el.reviewRedoBtn,
            el.newWordToggle,
            el.hiddenToggleBtn,
            el.newWordStartBtn,
            el.newWordBackBtn,
            el.newWordRecordBtn,
            el.newWordRedoBtn,
            el.newWordTextTarget,
            el.newWordTextTranslation,
        ].filter(Boolean);

        uploadLockState = controls.map(control => ({
            control,
            disabled: !!control.disabled,
        }));

        uploadLockState.forEach(entry => {
            entry.control.disabled = true;
        });

        if (el.status) {
            el.status.textContent = '';
            el.status.className = 'll-upload-status';
        }
        renderRecordingTypeChoices();
    }

    function endUploadLock() {
        if (Array.isArray(uploadLockState)) {
            uploadLockState.forEach(entry => {
                if (entry?.control) {
                    entry.control.disabled = !!entry.disabled;
                }
            });
        }
        uploadLockState = null;
        clearUploadFeedback();
        renderRecordingTypeChoices();
    }

    function postFormDataWithUploadProgress(formData, onProgress) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', ajaxUrl, true);
            xhr.responseType = 'text';
            xhr.timeout = uploadRequestTimeoutMs;

            xhr.upload.addEventListener('progress', event => {
                if (typeof onProgress !== 'function') return;
                if (event.lengthComputable && event.total > 0) {
                    onProgress({
                        loaded: event.loaded,
                        total: event.total,
                        percent: (event.loaded / event.total) * 100,
                        lengthComputable: true,
                    });
                    return;
                }
                onProgress({
                    loaded: event.loaded || 0,
                    total: event.total || 0,
                    percent: null,
                    lengthComputable: false,
                });
            });

            xhr.addEventListener('load', () => {
                if (typeof onProgress === 'function') {
                    onProgress({
                        loaded: 1,
                        total: 1,
                        percent: 100,
                        lengthComputable: true,
                    });
                }

                const contentType = xhr.getResponseHeader('content-type') || '';
                let data = null;
                if (contentType.includes('application/json')) {
                    try {
                        data = JSON.parse(xhr.responseText || 'null');
                    } catch (_) {
                        data = null;
                    }
                }

                resolve({
                    ok: xhr.status >= 200 && xhr.status < 300,
                    status: xhr.status,
                    statusText: xhr.statusText,
                    contentType,
                    data,
                });
            });

            const fail = () => {
                reject(new Error(i18n.request_failed || 'Request failed'));
            };

            xhr.addEventListener('error', fail);
            xhr.addEventListener('abort', fail);
            xhr.addEventListener('timeout', fail);
            xhr.send(formData);
        });
    }

    function getRecordingTypeSlugSet(list) {
        const slugs = new Set();
        sortRecordingTypes(Array.isArray(list) ? list : []).forEach(item => {
            const slug = getRecordingTypeSlug(item);
            if (slug) {
                slugs.add(slug);
            }
        });
        return slugs;
    }

    function getRemainingTypesAfterSuccessfulUpload(recordingType, remaining, item) {
        const recordedSlug = getRecordingTypeSlug(recordingType);
        const pendingBeforeUpload = getRecordingTypeSlugSet(item?.missing_types || []);
        const hasPendingBeforeUpload = pendingBeforeUpload.size > 0;

        return sortRecordingTypes(Array.isArray(remaining) ? remaining : [])
            .filter(type => {
                const slug = getRecordingTypeSlug(type);
                if (!slug || slug === recordedSlug) return false;
                if (hasPendingBeforeUpload && !pendingBeforeUpload.has(slug)) return false;
                return true;
            });
    }

    function handleSuccessfulUpload(recordingType, remaining, autoProcessed) {
        const el = window.llRecorder;
        unlockRecordingContext();
        const currentImage = images[currentImageIndex];
        normalizeImageRecordingTypeState(currentImage);
        const remainingTypes = getRemainingTypesAfterSuccessfulUpload(recordingType, remaining, currentImage);
        if (!Array.isArray(currentImage.existing_types)) {
            currentImage.existing_types = [];
        }
        if (recordingType && !currentImage.existing_types.includes(recordingType)) {
            currentImage.existing_types.push(recordingType);
            currentImage.existing_types = sortRecordingTypes(currentImage.existing_types);
        }
        if (!Array.isArray(currentImage.my_existing_types)) {
            currentImage.my_existing_types = [];
        }
        if (recordingType && !currentImage.my_existing_types.includes(recordingType)) {
            currentImage.my_existing_types.push(recordingType);
            currentImage.my_existing_types = sortRecordingTypes(currentImage.my_existing_types);
        }
        if (!Array.isArray(currentImage.prompt_types)) {
            currentImage.prompt_types = [];
        }
        if (recordingType && !currentImage.prompt_types.includes(recordingType)) {
            currentImage.prompt_types.push(recordingType);
            currentImage.prompt_types = sortRecordingTypes(currentImage.prompt_types);
        }
        currentImage.missing_types = remainingTypes;
        refreshRecordingTotal(300);

        if (requireAll && remainingTypes.length > 0) {
            newWordUploadTransition = false;
            setNewWordTextFieldsDisabled(false);
            if (isNewWordPanelActive() && recorderView !== 'overview' && el.mainScreen) {
                newWordUsingPanel = false;
                if (el.newWordOverlay) el.newWordOverlay.setAttribute('hidden', 'hidden');
                if (el.newWordPanel) el.newWordPanel.style.display = 'none';
                if (el.newWordToggle) el.newWordToggle.setAttribute('aria-expanded', 'false');
                el.mainScreen.style.display = 'flex';
                deactivateRecorderDialog(el.newWordPanel, true, el.recordBtn);
                syncProcessingReviewSlot();
            }
            setTypeForCurrentImage();
            resetRecordingState();
            refreshCurrentImageDisplay();
            if (images[currentImageIndex]?.is_text_only && window.llRecorder?.textDisplay) {
                requestAnimationFrame(() => fitTextToContainer(window.llRecorder.textDisplay));
            }
            scrollToTop();
            showStatus(i18n.saved_next_type || 'Saved. Next type selected.', 'success');
            return true; // Signal that we're staying on this image
        }

        const successMessage = autoProcessed
            ? (i18n.success_processed || 'Success! Recording published.')
            : (i18n.success || 'Success! Recording will be processed later.');
        newWordUploadTransition = newWordMode;
        setNewWordTextFieldsDisabled(newWordUploadTransition);
        const completedGeneration = newWordTextSaveGeneration;
        resetRecordingState();
        showStatus(successMessage, 'success');
        if (newWordUploadTransition) {
            [el.newWordRecordBtn, el.newWordRedoBtn, el.newWordBackBtn,
                el.recordBtn, el.redoBtn, el.skipBtn, el.hideBtn].filter(Boolean).forEach(control => { control.disabled = true; });
        }
        setTimeout(() => {
            if (completedGeneration !== newWordTextSaveGeneration || images[currentImageIndex] !== currentImage) return;
            loadImage(currentImageIndex + 1);
        }, 800);
        return false; // Signal that we're moving to next image
    }

    function setupEventListeners() {
        const el = window.llRecorder;
        const micControls = document.querySelectorAll('.ll-keep-mic-input');
        // Start from the account default even when the browser restores form state.
        keepMicOn = micControls[0]?.defaultChecked === true;
        micControls.forEach(input => {
            input.checked = keepMicOn;
            input.addEventListener('change', () => {
                keepMicOn = input.checked;
                if (!keepMicOn) releaseIdleMic();
                syncMicControls();
            });
        });
        // A history or review player must not feed the next take through the speaker.
        el.interfaceRoot?.addEventListener('play', event => {
            if (pendingRecordingStart || mediaRecorder?.state === 'recording') event.target.pause?.();
        }, true);
        el.workspace?.addEventListener('close', interruptRecording);
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) interruptRecording();
        });
        if (el.recordBtn) el.recordBtn.addEventListener('click', toggleRecording);
        if (el.redoBtn) el.redoBtn.addEventListener('click', redo);
        if (el.submitBtn) el.submitBtn.addEventListener('click', submitAndNext);
        if (el.skipBtn) el.skipBtn.addEventListener('click', skipToNext);
        if (el.hideBtn) el.hideBtn.addEventListener('click', hideCurrentItem);
        if (el.reviewRedoBtn) {
            el.reviewRedoBtn.addEventListener('click', redo);
        }
        if (el.reviewSubmitBtn) {
            el.reviewSubmitBtn.addEventListener('click', submitAndNext);
        }
        if (el.hiddenToggleBtn) {
            el.hiddenToggleBtn.addEventListener('click', () => {
                setHiddenWordsPanelOpen(!hiddenWordsPanelOpen);
            });
        }
        if (el.hiddenCloseBtn) {
            el.hiddenCloseBtn.addEventListener('click', () => {
                setHiddenWordsPanelOpen(false);
            });
        }
        if (el.hiddenBackdrop) {
            el.hiddenBackdrop.addEventListener('click', () => {
                setHiddenWordsPanelOpen(false);
            });
        }
        if (el.hiddenList) {
            el.hiddenList.addEventListener('click', handleHiddenListClick);
        }
        if (el.recordingTypeSelect) {
            el.recordingTypeSelect.addEventListener('change', updateNewWordRecordingTypeLabel);
        }
        document.addEventListener('focusin', containRecorderDialogFocus, true);
        document.addEventListener('keydown', event => {
            if (event.key === 'Tab' && trapRecorderDialogTab(event)) {
                event.stopPropagation();
                return;
            }
            if (event.key !== 'Escape' || !activeRecorderDialog) return;

            event.preventDefault();
            event.stopPropagation();
            if (activeRecorderDialog.kind === 'hidden-words') {
                setHiddenWordsPanelOpen(false);
                return;
            }
            if (activeRecorderDialog.kind === 'new-word') {
                maybeDismissNewWordOverlay();
            }
            // Processing-review Escape is intentionally a no-op: closing it
            // implicitly would discard a recording that has not been saved.
        });
        window.addEventListener('pagehide', event => {
            interruptRecording();
            if (!event || event.persisted !== true) {
                revokeRecorderBlobUrls();
                removeNewWordRecoveryControls();
            }
        });
        document.addEventListener('lltools:zza-before-switch', event => {
            if (isRecordingContextLocked() || isRecordingStartupPending() || isRecordingStopPending()
                || uploadLockState || currentBlob || processingState || newWordSubmitInFlight
                || newWordPreparationUncertain || newWordTextConflict || newWordTextSavePromise || newWordTextSaveTimer
                || (newWordMode && !newWordTextMatches(getNewWordTextDraft(), newWordLastSaved))) event.preventDefault();
        });
        window.addEventListener('beforeunload', event => {
            const el = window.llRecorder;
            const unsavedWorkspaceAudio = el.workspace && (isRecordingContextLocked() || uploadLockState);
            if (!unsavedWorkspaceAudio) {
                if (!newWordPrepared && !newWordPreparationUncertain) return;
                if (!newWordPreparationUncertain && !newWordTextConflict && !newWordTextSavePromise && !newWordTextSaveTimer
                    && recorderTargetSource(el.newWordTextTarget) === newWordLastSaved.target
                    && (el.newWordTextTranslation?.value || '').trim() === newWordLastSaved.translation) return;
            }
            event.preventDefault();
            event.returnValue = '';
        });
    }

    // Proactively surface likely microphone issues so users know what to fix
    runRecorderWhenDomReady(() => {
        preflightMicCheck().catch(() => { /* ignore */ });
    });

    async function preflightMicCheck() {
        // Only run if the UI exists
        if (!window.llRecorder || !window.llRecorder.status) return;

        // Insecure context cannot access mic; advise immediately
        if (!window.isSecureContext) {
            showStatus((i18n.insecure_context || 'Microphone requires a secure connection. Please use HTTPS or localhost.'), 'error');
            return;
        }

        // If Permissions API is available, warn if previously denied
        try {
            if (navigator.permissions && navigator.permissions.query) {
                const p = await navigator.permissions.query({ name: 'microphone' });
                if (p && p.state === 'denied') {
                    showStatus(
                        (i18n.mic_permission_blocked || 'Microphone permission is blocked for this site. Click the lock icon in the address bar → Site settings → allow Microphone, then reload.'),
                        'error'
                    );
                    return;
                }
            }
        } catch (_) { /* ignore */ }

        // If no audio inputs are detected, surface that
        try {
            if (navigator.mediaDevices && navigator.mediaDevices.enumerateDevices) {
                const devices = await navigator.mediaDevices.enumerateDevices();
                const inputs = devices.filter(d => d.kind === 'audioinput');
                if (inputs.length === 0) {
                    showStatus((i18n.no_mic_devices || 'No microphone input devices detected. Check Windows microphone privacy and Sound settings.'), 'error');
                }
            }
        } catch (_) { /* ignore */ }
    }

    function getRecorderPromptText(img) {
        const data = window.ll_recorder_data || {};
        const canonical = typeof img?.word_text_target === 'string';
        const target = canonical ? img.word_text_target : (img?.use_word_display ? img.word_title : '');
        const helper = img?.word_text_translation ?? (canonical || img?.use_word_display ? img.word_translation : '');
        const targetText = decodeEntities(target || '').trim();
        const translationText = decodeEntities(helper || '').trim();
        const fallbackTitle = (img?.use_word_display && img.word_title) || img?.title || '';
        const title = targetText || translationText || decodeEntities(fallbackTitle).trim();
        return {
            title: protectMaqafNoBreak(targetText && ((translationText && translationText !== title) || newWordMode)
                ? (recorderAlphabet()?.display(title) ?? title) : title),
            titleLanguage: (targetText || !translationText ? data.target_text_language : data.translation_text_language) || '',
            translation: translationText !== title ? protectMaqafNoBreak(translationText) : '',
            translationLanguage: data.translation_text_language || '',
        };
    }

    function shouldHideRecorderTextForItem(img) {
        const hideSetting = !!(window.ll_recorder_data?.hide_recorder_text || window.ll_recorder_data?.hide_name);
        if (!hideSetting) return false;

        // Text-only queue items have no image to record from, so keep their prompt visible.
        return !(img && img.is_text_only);
    }

    function getSelectedNewWordCategoryData() {
        const el = window.llRecorder;
        const fallbackName = i18n.uncategorized || 'Uncategorized';
        const createCategory = !!el?.newWordCreateCategory?.checked;
        const createdName = (el?.newWordCategoryName?.value || '').trim();

        if (createCategory && createdName) {
            return {
                slug: 'uncategorized',
                name: createdName,
            };
        }

        const categorySlug = el?.newWordCategory?.value || lastNewWordCategory || 'uncategorized';
        const selectedOption = el?.newWordCategory
            ? Array.from(el.newWordCategory.options).find(option => option.value === categorySlug)
            : null;

        return {
            slug: categorySlug || 'uncategorized',
            name: (selectedOption?.textContent || '').trim() || fallbackName,
        };
    }

    function getPendingNewWordDisplayItem() {
        const el = window.llRecorder;
        const targetText = recorderTargetSource(el?.newWordTextTarget);
        const translationText = (el?.newWordTextTranslation?.value || '').trim();
        const category = getSelectedNewWordCategoryData();
        const displayTitle = targetText || translationText || i18n.new_word_label || 'New word';

        return {
            id: 0,
            title: displayTitle,
            word_title: displayTitle,
            word_text_target: targetText,
            word_text_translation: translationText,
            word_translation: translationText,
            use_word_display: true,
            image_url: '',
            category_name: category.name,
            category_slug: category.slug,
            is_text_only: true,
        };
    }

    function getCurrentReviewItem() {
        if (newWordMode && !newWordPrepared) {
            return getPendingNewWordDisplayItem();
        }

        return images[currentImageIndex] || {};
    }

    function refreshCurrentImageDisplay() {
        const el = window.llRecorder;
        const img = images[currentImageIndex];
        if (!el || !img) return;

        renderRecorderPromptText(el, img);
        if (img.is_text_only && el.textDisplay) {
            requestAnimationFrame(() => fitTextToContainer(el.textDisplay));
        }
    }

    function renderRecorderPromptText(el, img) {
        const prompt = getRecorderPromptText(img);
        const hideText = shouldHideRecorderTextForItem(img);
        if (el.title) {
            el.title.textContent = hideText ? '' : prompt.title;
            el.title.lang = prompt.titleLanguage;
            el.title.style.display = hideText || img.is_text_only ? 'none' : '';
        }
        if (el.translation) {
            el.translation.textContent = hideText ? '' : prompt.translation;
            el.translation.lang = prompt.translationLanguage;
            el.translation.hidden = hideText || !prompt.translation;
        }
        if (el.image) {
            el.image.alt = hideText ? '' : prompt.title;
            el.image.lang = prompt.titleLanguage;
        }
        if (img.is_text_only && el.textDisplay) {
            el.textDisplay.textContent = prompt.title;
            el.textDisplay.lang = prompt.titleLanguage;
        }
    }

    function getCurrentCategoryDisplayElement() {
        return document.getElementById('ll-image-category');
    }

    function getImageCardElement() {
        const el = window.llRecorder;
        if (!el || !el.imageContainer || typeof el.imageContainer.querySelector !== 'function') {
            return null;
        }
        return el.imageContainer.querySelector('.flashcard-container');
    }

    function clearCurrentWordDisplay() {
        const el = window.llRecorder;
        if (!el) return;

        if (el.image) {
            try { el.image.removeAttribute('src'); } catch (_) { /* no-op */ }
            el.image.alt = '';
            el.image.style.display = 'none';
        }

        if (el.textDisplay) {
            el.textDisplay.textContent = '';
            el.textDisplay.style.display = 'none';
        }

        if (el.title) {
            el.title.textContent = '';
        }
        if (el.translation) {
            el.translation.textContent = '';
            el.translation.hidden = true;
        }

        const categoryEl = getCurrentCategoryDisplayElement();
        if (categoryEl) {
            categoryEl.textContent = '';
        }
    }

    function setDisplayLoadingState(isLoading, token) {
        const el = window.llRecorder;
        if (!el || !el.imageContainer) return;
        if (typeof token === 'number' && token !== displayLoadToken) return;

        const card = getImageCardElement();
        const categoryEl = getCurrentCategoryDisplayElement();

        if (isLoading) {
            el.imageContainer.classList.add('is-loading');
            el.imageContainer.setAttribute('aria-busy', 'true');
            if (card) card.setAttribute('aria-hidden', 'true');
            if (el.title) el.title.setAttribute('aria-hidden', 'true');
            if (categoryEl) categoryEl.setAttribute('aria-hidden', 'true');
            clearCurrentWordDisplay();
            return;
        }

        el.imageContainer.classList.remove('is-loading');
        el.imageContainer.removeAttribute('aria-busy');
        if (card) card.removeAttribute('aria-hidden');
        if (el.title) el.title.removeAttribute('aria-hidden');
        if (categoryEl) categoryEl.removeAttribute('aria-hidden');
    }

    function beginDisplayLoading() {
        const token = ++displayLoadToken;
        setDisplayLoadingState(true, token);
        return token;
    }

    function endDisplayLoading(token) {
        if (typeof token === 'number' && token !== displayLoadToken) {
            return;
        }
        requestAnimationFrame(function () {
            setDisplayLoadingState(false, token);
        });
    }

    function waitForImageDisplayReady(imageEl, token) {
        if (!imageEl || !imageEl.getAttribute('src')) {
            endDisplayLoading(token);
            return;
        }

        const finish = function () {
            endDisplayLoading(token);
        };

        if (typeof imageEl.decode === 'function') {
            imageEl.decode().catch(function () {
                return;
            }).finally(finish);
            return;
        }

        if (imageEl.complete) {
            finish();
            return;
        }

        const cleanup = function () {
            try { imageEl.removeEventListener('load', handleDone); } catch (_) { /* no-op */ }
            try { imageEl.removeEventListener('error', handleDone); } catch (_) { /* no-op */ }
        };
        const handleDone = function () {
            cleanup();
            finish();
        };

        try { imageEl.addEventListener('load', handleDone, { once: true }); } catch (_) { /* no-op */ }
        try { imageEl.addEventListener('error', handleDone, { once: true }); } catch (_) { /* no-op */ }
    }

    function renderCurrentImageDisplay(img) {
        const el = window.llRecorder;
        if (!el || !img) return;

        normalizeImageRecordingTypeState(img);

        if (el.currentNum) {
            el.currentNum.textContent = images.length ? String(currentImageIndex + 1) : '0';
        }
        if (el.totalNum) {
            el.totalNum.textContent = String(images.length);
        }

        const card = el.imageContainer ? el.imageContainer.querySelector('.flashcard-container') : null;
        if (img.is_text_only) {
            if (el.image) {
                el.image.style.display = 'none';
                el.image.removeAttribute('src');
                el.image.alt = '';
            }
            if (!el.textDisplay && card) {
                el.textDisplay = document.createElement('div');
                el.textDisplay.className = 'quiz-text ll-text-display';
                el.textDisplay.dir = 'auto';
                card.appendChild(el.textDisplay);
            }
            if (el.textDisplay) {
                el.textDisplay.style.display = 'block';
            }
            if (card) {
                card.classList.add('text-based');
            }
        } else {
            if (el.textDisplay) {
                el.textDisplay.style.display = 'none';
                el.textDisplay.textContent = '';
            }
            if (el.image) {
                el.image.style.display = 'block';
                el.image.src = img.image_url || '';
            }
            if (card) {
                card.classList.remove('text-based');
            }
        }

        renderRecorderPromptText(el, img);

        let categoryEl = getCurrentCategoryDisplayElement();
        if (!categoryEl && el.title?.parentNode) {
            categoryEl = document.createElement('p');
            categoryEl.id = 'll-image-category';
            categoryEl.className = 'll-image-category';
            el.title.parentNode.insertBefore(categoryEl, el.title.nextSibling);
        }
        if (categoryEl) {
            categoryEl.textContent = (i18n.category || 'Category:') + ' ' +
                protectMaqafNoBreak(img.category_name || i18n.uncategorized || 'Uncategorized');
        }

        if (el.hideBtn) {
            const hasHideKey = !!getPrimaryHideKeyForItem(img);
            el.hideBtn.style.display = hasHideKey ? 'inline-flex' : 'none';
            el.hideBtn.disabled = !hasHideKey;
            el.hideBtn.innerHTML = icons.hide;
        }

        setTypeForCurrentImage();
    }

    function loadImage(index) {
        if (index >= images.length) {
            const loadToken = beginDisplayLoading();
            loadNextCategoryQueuePage().then(loaded => {
                endDisplayLoading(loadToken);
                if (loaded?.stale) {
                    return;
                }
                if (loaded && typeof loaded === 'object') {
                    loadImage(loaded.resetQueue ? currentImageIndex : index);
                    return;
                }
                if (loaded === false) {
                    showComplete();
                } else if (loaded === null && images[currentImageIndex]) {
                    // The loading shell cleared the display, but a failed
                    // continuation must keep the buffered prompt and draft.
                    renderCurrentImageDisplay(images[currentImageIndex]);
                }
            });
            return;
        }

        const loadToken = beginDisplayLoading();
        currentImageIndex = index;
        if (suppressNextScroll) {
            suppressNextScroll = false;
        } else {
            scrollToTop();
        }
        const img = images[index];
        normalizeImageRecordingTypeState(img);
        const el = window.llRecorder;
        syncProcessingReviewSlot();

        renderCurrentImageDisplay(img);
        resetRecordingState();
        if (img.is_text_only && el.textDisplay) {
            requestAnimationFrame(() => {
                try {
                    fitTextToContainer(el.textDisplay);
                } finally {
                    endDisplayLoading(loadToken);
                }
            });
        } else {
            waitForImageDisplayReady(el.image, loadToken);
        }
    }

    function resetRecordingState() {
        const el = window.llRecorder;
        stopMicLevelVisualizer();
        discardActiveRecordingCapture();
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
        clearNewWordStatus();
        if (el.recordBtn) {
            el.recordBtn.style.display = 'inline-flex';
            el.recordBtn.innerHTML = icons.record;
            el.recordBtn.classList.remove('recording', 'starting', 'stopping');
            el.recordBtn.disabled = false;
        }
        if (el.skipBtn) el.skipBtn.disabled = false;
        if (el.hideBtn) {
            const currentItem = images[currentImageIndex] || null;
            const hasHideKey = !newWordMode && !!getPrimaryHideKeyForItem(currentItem);
            el.hideBtn.style.display = hasHideKey ? 'inline-flex' : 'none';
            el.hideBtn.disabled = !hasHideKey;
            el.hideBtn.innerHTML = icons.hide;
        }
        if (el.redoBtn) el.redoBtn.disabled = false;
        if (el.submitBtn) el.submitBtn.disabled = false;
        if (el.indicator) el.indicator.style.display = 'none';
        if (el.playbackControls) el.playbackControls.style.display = 'none';
        revokeAudioBlobUrl(el.playbackAudio);
        if (el.status) {
            el.status.textContent = '';
            el.status.className = 'll-upload-status';
        }
        clearUploadFeedback();
        if (el.newWordRecordBtn) {
            el.newWordRecordBtn.style.display = 'inline-flex';
            el.newWordRecordBtn.innerHTML = icons.record;
            el.newWordRecordBtn.classList.remove('recording', 'starting', 'stopping');
            el.newWordRecordBtn.disabled = false;
        }
        if (el.newWordRecordingIndicator) {
            el.newWordRecordingIndicator.classList.remove('is-starting');
            el.newWordRecordingIndicator.style.display = 'none';
        }
        if (el.indicator) {
            el.indicator.classList.remove('is-starting');
        }
        if (el.newWordPlaybackControls) el.newWordPlaybackControls.style.display = 'none';
        revokeAudioBlobUrl(el.newWordPlaybackAudio);
        if (el.newWordStartBtn && isNewWordPanelActive()) el.newWordStartBtn.disabled = true;
        if (el.processingReview) {
            el.processingReview.style.display = 'none';
        }
        if (el.processingReviewOverlay) {
            el.processingReviewOverlay.setAttribute('hidden', 'hidden');
        }
        if (el.reviewContainer) {
            el.reviewContainer.querySelectorAll('audio').forEach(revokeAudioBlobUrl);
            el.reviewContainer.innerHTML = '';
        }
        if (el.reviewSubmitBtn) {
            el.reviewSubmitBtn.disabled = false;
        }
        if (el.reviewRedoBtn) {
            el.reviewRedoBtn.disabled = false;
        }
        if (newWordMode) {
            if (newWordUsingPanel) {
                if (el.newWordOverlay) el.newWordOverlay.removeAttribute('hidden');
                if (el.newWordPanel) el.newWordPanel.style.display = 'block';
                if (el.mainScreen) el.mainScreen.style.display = 'none';
                if (el.newWordToggle) el.newWordToggle.setAttribute('aria-expanded', 'true');
                activateRecorderDialog('new-word', el.newWordPanel, el.newWordToggle, el.newWordBackdrop, el.newWordBackBtn);
            } else if (el.mainScreen) {
                if (el.newWordOverlay) el.newWordOverlay.setAttribute('hidden', 'hidden');
                el.mainScreen.style.display = 'flex';
                if (el.newWordPanel) el.newWordPanel.style.display = 'none';
                if (el.newWordToggle) el.newWordToggle.setAttribute('aria-expanded', 'false');
                deactivateRecorderDialog(el.newWordPanel, true, el.recordBtn);
            }
        } else if (el.mainScreen) {
            if (el.newWordOverlay) el.newWordOverlay.setAttribute('hidden', 'hidden');
            el.mainScreen.style.display = 'flex';
            if (el.newWordPanel) el.newWordPanel.style.display = 'none';
            if (el.newWordToggle) el.newWordToggle.setAttribute('aria-expanded', 'false');
            deactivateRecorderDialog(el.newWordPanel, true, el.recordBtn);
        }
        deactivateRecorderDialog(el.processingReviewDialog, true);
        currentBlob = null;
        audioChunks = [];
        processingState = null;
        activeRecordingControls = null;
        unlockRecordingContext();
        syncNewWordProcessingReviewState();
        syncOverlayScrollLock();
    }

    async function toggleRecording() {
        if (isRecordingStartupPending() || isRecordingStopPending()) {
            return;
        }
        if (mediaRecorder && mediaRecorder.state === 'recording') {
            stopRecording();
        } else {
            await startRecording();
        }
    }

    function syncMicControls() {
        const text = idleMic ? i18n.mic_ready : i18n.keep_mic_on;
        document.querySelectorAll('.ll-keep-mic-input').forEach(input => {
            input.checked = keepMicOn;
            const label = input.closest('.ll-keep-mic');
            label.classList.toggle('is-ready', !!idleMic);
            const caption = label.querySelector('.ll-keep-mic-label');
            if (text && caption.textContent !== text) caption.textContent = text;
        });
    }

    function closeMic(stream) {
        stream?.getTracks().forEach(track => track.stop());
    }

    function watchMic(stream, onInterrupt) {
        const tracks = stream.getTracks();
        tracks.forEach(track => {
            track.addEventListener?.('ended', onInterrupt);
            track.addEventListener?.('mute', onInterrupt);
        });
        return () => tracks.forEach(track => {
            track.removeEventListener?.('ended', onInterrupt);
            track.removeEventListener?.('mute', onInterrupt);
        });
    }

    function usableMic(stream) {
        return stream.active !== false && stream.getTracks().some(track =>
            track.readyState !== 'ended' && !track.muted && track.enabled !== false
        );
    }

    // Only the input stream can outlive a take. Never reuse a recorder or its chunks.
    function releaseIdleMic(reuse = false) {
        if (!idleMic) return null;
        const { stream, timer, unwatch } = idleMic;
        idleMic = null;
        clearTimeout(timer);
        unwatch();
        syncMicControls();
        if (reuse && keepMicOn && !document.hidden && usableMic(stream)) return stream;
        closeMic(stream);
        return null;
    }

    function parkMic(stream) {
        if (!keepMicOn || document.hidden || !usableMic(stream)) {
            closeMic(stream);
            return;
        }
        const release = () => {
            if (idleMic?.stream === stream) releaseIdleMic();
        };
        idleMic = {
            stream,
            unwatch: watchMic(stream, release),
            timer: window.setTimeout(release, MIC_IDLE_TIMEOUT_MS),
        };
        syncMicControls();
    }

    async function requestMicrophone(token) {
        try {
            // Prefer natural speech without phone-call gain ramps or speech gates.
            return await navigator.mediaDevices.getUserMedia({ audio: {
                autoGainControl: { ideal: false },
                noiseSuppression: { ideal: false },
                echoCancellation: { ideal: false },
            } });
        } catch (error) {
            // Older implementations can reject the constraints object. Never retry a denial.
            if (pendingRecordingStart?.token !== token || document.hidden ||
                !['OverconstrainedError', 'ConstraintNotSatisfiedError', 'TypeError'].includes(error?.name)) {
                throw error;
            }
            return navigator.mediaDevices.getUserMedia({ audio: true });
        }
    }

    function interruptRecording() {
        releaseIdleMic();
        if (pendingRecordingStart) {
            resetRecordingState();
        } else if (activeRecordingSession && !activeRecordingSession.finished) {
            // Preserve the part already recorded for review, even when interrupted mid-tail.
            clearPendingRecordingStop();
            stopRecordingNow(activeRecordingSession.controls, true);
        }
    }

    async function startRecording() {
        const controls = getActiveControls();
        if (!controls || !controls.recordBtn || document.hidden) return;

        const startupToken = beginRecordingStartup(controls);
        if (!startupToken) return;
        window.llRecorder.interfaceRoot?.querySelectorAll('audio').forEach(audio => audio.pause());

        let typeReadiness;
        try {
            typeReadiness = await waitForNewWordCategoryTypeBeforeCapture(startupToken, controls);
        } catch (_) {
            typeReadiness = { ready: false, message: i18n.request_failed || 'Request failed' };
        }
        if (!pendingRecordingStart || pendingRecordingStart.token !== startupToken) {
            return;
        }
        if (!typeReadiness?.ready) {
            discardActiveRecordingCapture();
            unlockRecordingContext();
            if (controls.isNewWordPanel && !typeReadiness?.cancelled) {
                newWordStage = 'setup';
                flashNewWordAutoStatus(
                    'error',
                    typeReadiness?.message || i18n.request_failed || 'Request failed'
                );
            }
            return;
        }

        let stream = null;

        try {
            stream = releaseIdleMic(true) || await requestMicrophone(startupToken);

            if (!pendingRecordingStart || pendingRecordingStart.token !== startupToken) {
                closeMic(stream);
                return;
            }
            if (document.hidden) {
                closeMic(stream);
                resetRecordingState();
                return;
            }

            // Prioritize formats by audio processing quality
            // Avoid Opus (generic webm) - causes issues with noise reduction/processing
            const options = {};

            // Best: uncompressed WAV (lossless, ideal for processing)
            if (MediaRecorder.isTypeSupported('audio/wav')) {
                options.mimeType = 'audio/wav';
            }
            // Second best: WebM with PCM (lossless)
            else if (MediaRecorder.isTypeSupported('audio/webm;codecs=pcm')) {
                options.mimeType = 'audio/webm;codecs=pcm';
            }
            // Good: MP3 (lossy but mature codec, excellent tool support)
            else if (MediaRecorder.isTypeSupported('audio/mpeg') || MediaRecorder.isTypeSupported('audio/mp3')) {
                options.mimeType = MediaRecorder.isTypeSupported('audio/mpeg') ? 'audio/mpeg' : 'audio/mp3';
            }
            // iOS fallback: MP4 (usually AAC - lossy but good processing support)
            else if (MediaRecorder.isTypeSupported('audio/mp4')) {
                options.mimeType = 'audio/mp4';
            }
            // iOS alternate: AAC (good processing support)
            else if (MediaRecorder.isTypeSupported('audio/aac')) {
                options.mimeType = 'audio/aac';
            }
            // Last resort: allow Opus/webm so we record something instead of failing silently
            else if (MediaRecorder.isTypeSupported('audio/webm')) {
                options.mimeType = 'audio/webm';
                console.warn('Falling back to audio/webm (Opus); processing quality may be lower.');
            }
            else {
                console.error('No suitable audio format supported by this browser');
                throw new Error(i18n.recording_format_unsupported || 'Browser does not support required audio formats for recording');
            }

            const recorder = new MediaRecorder(stream, options);
            const sessionChunks = [];
            const session = {
                recorder,
                stream,
                chunks: sessionChunks,
                controls,
                finished: false,
                unwatch: watchMic(stream, interruptRecording),
            };
            activeRecordingSession = session;
            mediaRecorder = recorder;
            audioChunks = sessionChunks;
            recorder.ondataavailable = (e) => {
                if (!discardedRecordingSessions.has(session)) {
                    sessionChunks.push(e.data);
                }
            };
            recorder.onstop = () => handleRecordingStopped(session);
            recorder.onerror = () => {
                if (activeRecordingSession === session) interruptRecording();
            };

            recorder.start();
            recordingStartTime = Date.now();

            activeRecordingControls = controls;
            clearRecordingStartup({
                token: startupToken,
                keepIcon: true,
                keepIndicator: true,
                keepDisabled: true,
            });
            controls.recordBtn.innerHTML = icons.stop;
            controls.recordBtn.disabled = false;
            controls.recordBtn.classList.remove('starting', 'stopping');
            controls.recordBtn.classList.add('recording');
            if (controls.indicator) {
                controls.indicator.classList.remove('is-starting');
                controls.indicator.style.display = 'flex';
            }
            if (controls.timer) {
                controls.timer.textContent = '0:00';
            }
            if (controls.skipBtn) {
                controls.skipBtn.disabled = true;
            }
            if (controls.hideBtn) {
                controls.hideBtn.disabled = true;
            }

            timerInterval = setInterval(updateTimer, 100);
            startMicLevelVisualizer(stream, controls);

        } catch (err) {
            if (stream && activeRecordingSession?.stream !== stream) closeMic(stream);
            const startupIsCurrent = !!pendingRecordingStart && pendingRecordingStart.token === startupToken;
            if (!startupIsCurrent) {
                return;
            }
            stopMicLevelVisualizer(controls);

            console.error('Error accessing microphone:', err);
            console.error('Error name:', err?.name);
            console.error('Error message:', err?.message);

            discardActiveRecordingCapture();
            unlockRecordingContext();
            const message = await buildMicErrorMessage(err);
            showStatus(message, 'error');
            activeRecordingControls = null;
            // Make sure UI remains usable after failure
            if (controls.recordBtn) controls.recordBtn.disabled = false;
            if (controls.skipBtn) controls.skipBtn.disabled = false;
            if (controls.hideBtn) controls.hideBtn.disabled = false;
        }
    }

    async function buildMicErrorMessage(err) {
        const name = err && err.name ? String(err.name) : '';
        const isSecure = !!window.isSecureContext;

        let permState = 'unknown';
        try {
            if (navigator.permissions && navigator.permissions.query) {
                const p = await navigator.permissions.query({ name: 'microphone' });
                permState = p?.state || 'unknown';
            }
        } catch (_) { /* ignore */ }

        let inputCount = -1;
        try {
            if (navigator.mediaDevices && navigator.mediaDevices.enumerateDevices) {
                const devices = await navigator.mediaDevices.enumerateDevices();
                inputCount = devices.filter(d => d.kind === 'audioinput').length;
            }
        } catch (_) { /* ignore */ }

        // Default fallback
        let msg = i18n.microphone_error || 'Error: Could not access microphone';

        // Insecure context
        if (!isSecure) {
            return i18n.mic_error_insecure || 'Microphone requires a secure connection. Open this page over HTTPS or localhost and try again.';
        }

        // Tailored messages by error name
        switch (name) {
            case 'NotAllowedError':
            case 'PermissionDeniedError':
                if (permState === 'denied') {
                    msg = i18n.mic_error_permission_blocked || 'Microphone permission is blocked for this site. Click the lock icon → Site settings → set Microphone to Allow, then reload the page.';
                } else {
                    msg = i18n.mic_error_permission_not_granted || 'Microphone access was not granted. If no browser prompt appears, open Site settings from the lock icon and allow Microphone for this site, then reload.';
                }
                break;
            case 'NotReadableError':
                msg = i18n.mic_error_in_use || 'Microphone is in use by another app or blocked by the OS. Close apps that use the mic (Zoom/Teams/Discord), then try again.';
                break;
            case 'NotFoundError':
            case 'DevicesNotFoundError':
                msg = i18n.mic_error_not_found || 'No microphone found. Connect a microphone and check Windows Privacy & Sound settings.';
                break;
            case 'OverconstrainedError':
            case 'ConstraintNotSatisfiedError':
                msg = i18n.mic_error_constraints || 'The selected microphone doesn’t meet the requested constraints. Set your default input device in system settings and try again.';
                break;
            case 'SecurityError':
                msg = i18n.mic_error_security || 'Browser blocked access due to security policy. Ensure you are on HTTPS and try again.';
                break;
            case 'AbortError':
                msg = i18n.mic_error_abort || 'Audio capture aborted unexpectedly. Try again.';
                break;
            default:
                // Keep default
                break;
        }

        // Augment with quick Windows/Chrome hints
        const hints = [];
        if (permState === 'denied') {
            hints.push(i18n.mic_hint_permission || 'Windows/Chrome: Click the lock icon → Site settings → Microphone: Allow.');
        }
        if (inputCount === 0) {
            hints.push(i18n.mic_hint_no_inputs || 'No input devices detected: Windows Settings → Privacy & Security → Microphone → allow apps and desktop apps; then check Sound settings for the default input.');
        }

        if (hints.length) {
            msg += ' ' + hints.join(' ');
        }

        return msg;
    }

    function stopRecordingNow(controlsOverride, interrupted = false) {
        const controls = controlsOverride || activeRecordingControls || getActiveControls();
        stopMicLevelVisualizer(controls);

        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }

        const session = activeRecordingSession;
        if (!session || session.finished) return;
        session.finished = true;
        session.unwatch();
        try {
            if (session.recorder.state === 'recording') session.recorder.stop();
        } catch (_) {
            // A device can disappear while the delayed stop is pending.
            closeMic(session.stream);
            resetRecordingState();
            showStatus(i18n.mic_interrupted || i18n.microphone_error, 'error');
            return;
        }
        if (interrupted || activeRecordingSession !== session) closeMic(session.stream);
        else parkMic(session.stream);
    }

    function discardActiveRecordingCapture() {
        recordingStartToken += 1;
        clearRecordingStartup();
        clearPendingRecordingStop({ keepDisabled: true });

        const session = activeRecordingSession;
        const recorder = session?.recorder || mediaRecorder;
        if (session) {
            discardedRecordingSessions.add(session);
        }
        if (recorder && !session?.finished) {
            session?.unwatch();
            try {
                if (recorder.state === 'recording') {
                    recorder.stop();
                }
            } catch (_) { /* recorder may already be stopping */ }
            closeMic(session?.stream || recorder.stream);
        }

        activeRecordingSession = null;
        mediaRecorder = null;
        activeRecordingControls = null;
        audioChunks = [];
    }

    function stopRecording() {
        const controls = activeRecordingControls || getActiveControls();
        if (!mediaRecorder || mediaRecorder.state !== 'recording') {
            return;
        }
        if (isRecordingStopPending()) {
            return;
        }
        if (recordingStopDelayMs > 0) {
            queueRecordingStop(controls);
            return;
        }
        stopRecordingNow(controls);
    }

    function updateTimer() {
        const elapsed = (Date.now() - recordingStartTime) / 1000;
        const minutes = Math.floor(elapsed / 60);
        const seconds = Math.floor(elapsed % 60);
        const controls = activeRecordingControls || getActiveControls();
        if (controls && controls.timer) {
            controls.timer.textContent = `${minutes}:${seconds.toString().padStart(2, '0')}`;
        }
    }

    async function handleRecordingStopped(session) {
        if (!session || discardedRecordingSessions.has(session) || activeRecordingSession !== session) {
            return;
        }
        if (!session.finished) interruptRecording();
        const el = window.llRecorder;
        const controls = session.controls || activeRecordingControls || getActiveControls();
        stopMicLevelVisualizer(controls);

        const mimeType = session.recorder.mimeType || 'audio/webm';
        const recordedBlob = new Blob(session.chunks, { type: mimeType });
        if (!recordedBlob.size) {
            releaseIdleMic();
            resetRecordingState();
            showStatus(i18n.mic_interrupted || i18n.microphone_error, 'error');
            return;
        }
        currentBlob = recordedBlob;

        if (controls.recordBtn) {
            controls.recordBtn.classList.remove('recording', 'stopping');
            // Override the theme-resistant .ll-btn display rule during playback.
            controls.recordBtn.style.setProperty('display', 'none', 'important');
            controls.recordBtn.disabled = true;
        }
        if (controls.indicator) {
            controls.indicator.style.display = 'none';
        }
        if (controls.skipBtn) {
            controls.skipBtn.disabled = false;
        }
        if (controls.hideBtn) {
            controls.hideBtn.disabled = false;
        }
        if (isNewWordPanelActive() && el.newWordStartBtn) {
            syncNewWordSaveButton();
        }
        if (isNewWordPanelActive() && el.newWordBackBtn && !isRecordingContextLocked()) {
            el.newWordBackBtn.disabled = false;
        }

        if (isNewWordPanelActive()) {
            maybeTranscribeNewWordRecording(recordedBlob);
        }

        if (!autoProcessEnabled) {
            showRawPlayback(recordedBlob, controls);
            return;
        }

        showStatus(i18n.processing || 'Processing audio...', 'info');
        if (el.reviewSubmitBtn) el.reviewSubmitBtn.disabled = true;
        if (el.reviewRedoBtn) el.reviewRedoBtn.disabled = true;

        try {
            const processed = await processRecordedBlob(recordedBlob, { ...processingDefaults });
            if (discardedRecordingSessions.has(session) || activeRecordingSession !== session) {
                return;
            }
            processingState = {
                originalBuffer: processed.originalBuffer,
                processedBuffer: processed.processedBuffer,
                trimStart: processed.trimStart,
                trimEnd: processed.trimEnd,
                options: { ...processingDefaults },
                manualBoundaries: false,
                reviewReady: false
            };
            showProcessingReview();
            showStatus(i18n.processing_ready || 'Review the processed audio below.', 'success');
        } catch (error) {
            if (discardedRecordingSessions.has(session) || activeRecordingSession !== session) {
                return;
            }
            console.error('Audio processing failed:', error);
            processingState = null;
            showStatus(i18n.processing_failed || 'Audio processing failed. You can upload the raw recording instead.', 'error');
            showRawPlayback(currentBlob);
        } finally {
            if (!discardedRecordingSessions.has(session) && activeRecordingSession === session) {
                if (el.reviewSubmitBtn) el.reviewSubmitBtn.disabled = false;
                if (el.reviewRedoBtn) el.reviewRedoBtn.disabled = false;
            }
        }
    }

    function showRawPlayback(blob, controlsOverride) {
        const el = window.llRecorder;
        const controls = controlsOverride || getActiveControls();
        if (el.processingReview) {
            el.processingReview.style.display = 'none';
        }
        if (el.processingReviewOverlay) {
            el.processingReviewOverlay.setAttribute('hidden', 'hidden');
        }
        if (el.reviewContainer) {
            el.reviewContainer.querySelectorAll('audio').forEach(revokeAudioBlobUrl);
            el.reviewContainer.innerHTML = '';
        }
        if (!controls.isNewWordPanel && el.mainScreen) {
            el.mainScreen.style.display = 'flex';
        }
        if (!controls.playbackControls || !controls.playbackAudio) {
            deactivateRecorderDialog(el.processingReviewDialog, true);
            syncNewWordProcessingReviewState();
            syncOverlayScrollLock();
            return;
        }

        setAudioBlob(controls.playbackAudio, blob);
        controls.playbackControls.style.display = 'block';

        if (controls.redoBtn) {
            controls.redoBtn.innerHTML = icons.redo;
            controls.redoBtn.disabled = false;
        }
        if (!controls.isNewWordPanel && el.submitBtn) {
            el.submitBtn.innerHTML = icons.check;
        }

        if (!document.hidden) controls.playbackAudio.play().catch(() => {});
        deactivateRecorderDialog(el.processingReviewDialog, true);
        syncNewWordProcessingReviewState();
        syncOverlayScrollLock();
    }

    function showProcessingReview() {
        const el = window.llRecorder;
        if (!el.processingReview || !el.reviewContainer || !processingState) {
            showRawPlayback(currentBlob);
            return;
        }

        syncProcessingReviewSlot();
        el.reviewContainer.querySelectorAll('audio').forEach(revokeAudioBlobUrl);
        el.reviewContainer.innerHTML = '';
        const reviewFile = createReviewFileElement(processingState);
        el.reviewContainer.appendChild(reviewFile);
        el.processingReview.style.display = 'block';
        processingState.reviewReady = true;
        if (!isNewWordPanelActive() && el.mainScreen) {
            const reviewOpener = activeRecordingControls?.recordBtn || el.recordBtn;
            el.mainScreen.style.display = 'none';
            if (el.processingReviewOverlay) {
                el.processingReviewOverlay.removeAttribute('hidden');
            }
            activateRecorderDialog(
                'processing-review',
                el.processingReviewDialog,
                reviewOpener,
                el.processingReviewBackdrop,
                el.reviewRedoBtn
            );
        }
        if (el.playbackControls) {
            el.playbackControls.style.display = 'none';
        }
        syncOverlayScrollLock();
        syncNewWordProcessingReviewState();

        const review = processingState;
        requestAnimationFrame(() => {
            if (processingState !== review || !reviewFile.isConnected) return;
            renderWaveform(reviewFile, processingState.originalBuffer, processingState.trimStart, processingState.trimEnd);
            setupAudioPlayback(reviewFile, processingState.processedBuffer);
            setupBoundaryDragging(reviewFile, processingState.originalBuffer);
            const audio = reviewFile.querySelector('audio');
            if (audio && !document.hidden) {
                audio.play().catch(() => {});
            }
        });
    }

    async function processRecordedBlob(blob, options) {
        if (!processingAudioContext) {
            processingAudioContext = new (window.AudioContext || window.webkitAudioContext)();
        }
        if (processingAudioContext.state === 'suspended') {
            await processingAudioContext.resume();
        }

        const arrayBuffer = await blob.arrayBuffer();
        const originalBuffer = await processingAudioContext.decodeAudioData(arrayBuffer.slice(0));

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

    function redo() {
        if (newWordMode && (newWordUploadTransition || newWordSubmitInFlight || newWordPreparationUncertain)) return;
        if (newWordMode) {
            captureNewWordDraftBeforeRecording();
            newWordTranscriptionDone = false;
            newWordTranscriptionInFlight = false;
            newWordTranslationInFlight = false;
            newWordAutoCancelled = true;
            lastTranslationSource = '';
            resetNewWordAutoState();
        }
        resetRecordingState();
        restoreNewWordDraftAfterRedo();
        requestAnimationFrame(restoreNewWordDraftAfterRedo);
    }

    async function skipToNext() {
        resetRecordingState();
        showStatus(i18n.skipped_word || 'Word skipped. Moving to next item.', 'info');
        loadImage(currentImageIndex + 1);
    }

    async function handleHiddenListClick(event) {
        const trigger = event.target && event.target.closest
            ? event.target.closest('.ll-hidden-word-unhide')
            : null;
        if (!trigger) return;

        const hideKey = sanitizeHideKey(trigger.dataset.hideKey || '');
        if (!hideKey) return;

        trigger.disabled = true;
        try {
            await unhideItemByKey(hideKey);
        } finally {
            trigger.disabled = false;
        }
    }

    async function unhideItemByKey(hideKey) {
        if (!hideKey || !ajaxUrl || !nonce) return;

        const formData = new FormData();
        formData.append('action', 'll_unhide_recording_word');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('hide_key', hideKey);

        try {
            const response = await fetchWithDeadline(ajaxUrl, { method: 'POST', body: formData });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            const data = await response.json();
            if (!data?.success) {
                const message = (typeof data?.data === 'string' ? data.data : data?.data?.message) || (i18n.request_failed || 'Request failed');
                throw new Error(message);
            }

            setHiddenWordsFromServer(data.data);
            refreshRecordingTotal();
            showStatus(i18n.unhide_success || 'Word unhidden.', 'success');

            if (images.length === 0 && !newWordMode) {
                window.location.reload();
            }
        } catch (err) {
            const detail = err?.message || '';
            showStatus(`${i18n.unhide_failed || 'Unhide failed:'} ${detail}`.trim(), 'error');
        }
    }

    async function hideCurrentItem() {
        if (newWordMode) return;
        if (!ajaxUrl || !nonce) return;
        if (mediaRecorder && mediaRecorder.state === 'recording') {
            showStatus(i18n.hide_while_recording || 'Stop recording before hiding this word.', 'error');
            return;
        }

        const el = window.llRecorder;
        const img = images[currentImageIndex];
        if (!img) return;

        const hideKey = getPrimaryHideKeyForItem(img);
        if (!hideKey) {
            showStatus(i18n.hide_failed || 'Hide failed:', 'error');
            return;
        }

        showStatus(i18n.hiding || 'Hiding...', 'info');
        if (el?.hideBtn) el.hideBtn.disabled = true;

        const formData = new FormData();
        formData.append('action', 'll_hide_recording_word');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('hide_key', hideKey);
        formData.append('image_id', img.id || 0);
        formData.append('word_id', img.word_id || 0);
        formData.append('prompt_card_id', img.prompt_card_id || 0);
        formData.append('title', img.word_title || img.title || '');
        formData.append('category_name', img.category_name || '');
        formData.append('category_slug', img.category_slug || '');

        try {
            const response = await fetchWithDeadline(ajaxUrl, { method: 'POST', body: formData });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            const data = await response.json();
            if (!data?.success) {
                const message = (typeof data?.data === 'string' ? data.data : data?.data?.message) || (i18n.request_failed || 'Request failed');
                throw new Error(message);
            }

            setHiddenWordsFromServer(data.data);

            refreshRecordingTotal();
            const hiddenKeySet = new Set(getItemHideKeys(img));
            const serverKey = sanitizeHideKey(data?.data?.entry?.key || hideKey);
            if (serverKey) hiddenKeySet.add(serverKey);
            let removedBeforeCurrent = 0;
            for (let idx = images.length - 1; idx >= 0; idx -= 1) {
                if (itemMatchesHideKeySet(images[idx], hiddenKeySet)) {
                    if (idx < currentImageIndex) {
                        removedBeforeCurrent += 1;
                    }
                    images.splice(idx, 1);
                }
            }

            currentImageIndex = Math.max(0, currentImageIndex - removedBeforeCurrent);
            showStatus(i18n.hidden_success || 'Word hidden. Moving to the next item.', 'success');
            loadImage(currentImageIndex);
        } catch (err) {
            const detail = err?.message || '';
            showStatus(`${i18n.hide_failed || 'Hide failed:'} ${detail}`.trim(), 'error');
            if (el?.hideBtn) el.hideBtn.disabled = false;
        }
    }

    function getAjaxErrorMessage(payload, fallback = '') {
        if (!payload || typeof payload !== 'object') return fallback;
        if (typeof payload.data === 'string' && payload.data.trim()) {
            return payload.data.trim();
        }
        if (payload.data && typeof payload.data === 'object' && typeof payload.data.message === 'string' && payload.data.message.trim()) {
            return payload.data.message.trim();
        }
        if (typeof payload.message === 'string' && payload.message.trim()) {
            return payload.message.trim();
        }
        return fallback;
    }

    function showUploadError(detail) {
        const prefix = i18n.upload_failed || 'Upload failed:';
        if (!detail) {
            showStatus(prefix, 'error');
            return;
        }
        showStatus(`${prefix} ${detail}`.trim(), 'error');
    }

    async function submitAndNext() {
        if (uploadLockState || newWordSubmitInFlight) return;
        const isNewWordSubmission = newWordMode;
        if (isNewWordSubmission) {
            newWordSubmitInFlight = true;
            syncNewWordSaveButton();
            setNewWordTextFieldsDisabled(false);
        }
        try {
            await submitAndNextInternal();
        } finally {
            if (isNewWordSubmission) {
                newWordSubmitInFlight = false;
                syncNewWordSaveButton();
                setNewWordTextFieldsDisabled(false);
                renderNewWordRecoveryControls();
            }
        }
    }

    async function submitAndNextInternal() {
        if (uploadLockState) {
            return;
        }

        if (!currentBlob) {
            const msg = newWordMode
                ? (i18n.new_word_missing_recording || 'Record audio before saving this word.')
                : (i18n.no_blob || 'No audio captured. Please record before saving.');
            console.error(msg);
            showStatus(msg, 'error');
            return;
        }

        const el = window.llRecorder;
        if (newWordMode) {
            if (!newWordPrepared) {
                const prepared = await prepareNewWordRecording({
                    keepPanel: true,
                    preserveCurrentRecording: true
                });
                restoreLockedRecordingContextValues();
                if (!prepared) {
                    return;
                }
            }
            cancelPendingNewWordAutoForSubmit();
            const updated = await maybeUpdateNewWordText(true);
            if (!updated) {
                return;
            }
        }

        const img = images[currentImageIndex];
        if (!img) {
            showStatus(i18n.upload_failed || 'Upload failed:', 'error');
            return;
        }
        const recordingType = el.recordingTypeSelect?.value || 'isolation';
        if (autoProcessEnabled && processingState && !processingState.reviewReady) {
            if (el.processingReview && el.reviewContainer) {
                showProcessingReview();
                showStatus(i18n.processing_ready || 'Review the processed audio below.', 'info');
                return;
            }
        }
        const autoProcessed = autoProcessEnabled && !!processingState?.processedBuffer && !!processingState?.reviewReady;
        const uploadBlob = autoProcessed ? audioBufferToWav(processingState.processedBuffer) : currentBlob;

        const wordsetIds = Array.isArray(window.ll_recorder_data?.wordset_ids) ? window.ll_recorder_data.wordset_ids : [];
        const wordsetLegacy = window.ll_recorder_data?.wordset || '';
        const includeTypes = window.ll_recorder_data?.include_types || '';
        const excludeTypes = window.ll_recorder_data?.exclude_types || '';
        const activeCategory = isNewWordPanelActive()
            ? (img.category_slug || el.newWordCategory?.value || '')
            : (el.categorySelect?.value || '');

        beginUploadLock();
        setUploadFeedback(i18n.uploading || 'Uploading...', 0);

        const formData = new FormData();
        formData.append('action', 'll_upload_recording');
        formData.append('nonce', nonce);
        appendRequestLocale(formData);
        formData.append('image_id', img.id || 0);
        formData.append('word_id', img.word_id || 0);
        formData.append('prompt_card_id', img.prompt_card_id || 0);
        formData.append('recording_type', recordingType);
        formData.append('wordset_ids', JSON.stringify(wordsetIds));
        formData.append('wordset', wordsetLegacy);
        formData.append('include_types', includeTypes);
        formData.append('exclude_types', excludeTypes);
        formData.append('word_title', img.word_title || img.title || '');
        formData.append('active_category', activeCategory);

        // Extension detection - prioritize quality formats
        const extension = getBlobExtension(uploadBlob.type);

        formData.append('audio', uploadBlob, `${img.title}${extension}`);
        if (autoProcessed) {
            formData.append('auto_processed', '1');
            if (preserveOriginalAudio && currentBlob) {
                formData.append('original_audio', currentBlob, `${img.title}_original${getBlobExtension(currentBlob.type)}`);
            }
        }

        try {
            const response = await postFormDataWithUploadProgress(formData, progress => {
                if (progress?.lengthComputable) {
                    setUploadFeedback(i18n.uploading || 'Uploading...', progress.percent);
                    return;
                }
                setUploadFeedback(i18n.uploading || 'Uploading...', null, { indeterminate: true });
            });

            const data = response.data;

            if (response.ok && data?.success) {
                endUploadLock();
                if (data.data?.word_id && !img.word_id) {
                    img.word_id = data.data.word_id;
                }
                const remaining = Array.isArray(data.data?.remaining_types) ? data.data.remaining_types : [];
                handleSuccessfulUpload(data.data?.recording_type || recordingType, remaining, autoProcessed);
                return;
            }

            const uploadErrorMessage = getAjaxErrorMessage(data);
            if (data && uploadErrorMessage !== '' && response.status < 500) {
                endUploadLock();
                showUploadError(uploadErrorMessage);
                return;
            }

            await verifyAfterError({
                img,
                recordingType,
                wordsetIds,
                wordsetLegacy,
                includeTypes,
                excludeTypes,
                autoProcessed,
                uploadErrorMessage
            });
        } catch (err) {
            await verifyAfterError({
                img,
                recordingType,
                wordsetIds,
                wordsetLegacy,
                includeTypes,
                excludeTypes,
                autoProcessed,
                uploadErrorMessage: err?.message || ''
            });
        }
    }

    async function verifyAfterError({ img, recordingType, wordsetIds, wordsetLegacy, includeTypes, excludeTypes, autoProcessed, uploadErrorMessage = '' }) {
        const el = window.llRecorder;
        const activeCategory = isNewWordPanelActive()
            ? (img?.category_slug || el?.newWordCategory?.value || '')
            : (el?.categorySelect?.value || '');
        const verifyController = typeof AbortController === 'function' ? new AbortController() : null;
        let verifyTimeoutId = null;
        setUploadFeedback(i18n.checking_upload || 'Checking upload...', null, { indeterminate: true });
        try {
            const fd = new FormData();
            fd.append('action', 'll_verify_recording');
            fd.append('nonce', nonce);
            appendRequestLocale(fd);
            fd.append('image_id', img.id || 0);
            fd.append('word_id', img.word_id || 0);
            fd.append('prompt_card_id', img.prompt_card_id || 0);
            fd.append('recording_type', recordingType);
            fd.append('wordset_ids', JSON.stringify(wordsetIds));
            fd.append('wordset', wordsetLegacy);
            fd.append('include_types', includeTypes);
            fd.append('exclude_types', excludeTypes);
            fd.append('word_title', img.word_title || img.title || '');
            fd.append('active_category', activeCategory);

            const verifyTimeout = new Promise((resolve, reject) => {
                verifyTimeoutId = setTimeout(() => {
                    if (verifyController) {
                        verifyController.abort();
                    }
                    reject(new Error(i18n.request_failed || 'Request failed'));
                }, verifyRequestTimeoutMs);
            });
            const verifyRequest = fetch(ajaxUrl, {
                method: 'POST',
                body: fd,
                ...(verifyController ? { signal: verifyController.signal } : {}),
            });
            const verifyResp = await Promise.race([verifyRequest, verifyTimeout]);
            if (!verifyResp.ok) throw new Error(`HTTP ${verifyResp.status}: ${verifyResp.statusText}`);
            const verifyData = await verifyResp.json();

            if (verifyData?.success && verifyData.data?.found_audio_post_id) {
                endUploadLock();
                const remaining = Array.isArray(verifyData.data.remaining_types) ? verifyData.data.remaining_types : [];
                handleSuccessfulUpload(verifyData.data?.recording_type || recordingType, remaining, autoProcessed);
                return;
            }

            showUploadError(uploadErrorMessage || (i18n.verify_no_recording_found || 'HTTP 500 (no recording found)'));
        } catch (e) {
            console.error('Verify error:', e);
            showUploadError(uploadErrorMessage || e.message || (i18n.verify_failed || 'Verify failed'));
        } finally {
            if (verifyTimeoutId !== null) {
                clearTimeout(verifyTimeoutId);
            }
            endUploadLock();
        }
    }

    // Auto-processing review helpers
    function createReviewFileElement(data) {
        const div = document.createElement('div');
        div.className = 'll-review-file';

        const img = getCurrentReviewItem();
        const hideText = shouldHideRecorderTextForItem(img);
        const prompt = getRecorderPromptText(img);
        const displayTitle = hideText
            ? ''
            : (prompt.title || window.llRecorder?.title?.textContent || img.title || '');
        const imageUrl = img.image_url || '';
        const categoryLabel = img.category_name || i18n.uncategorized || 'Uncategorized';
        const imageHtml = (!img.is_text_only && imageUrl)
            ? `<img src="${escapeHtml(imageUrl)}" alt="${escapeHtml(displayTitle)}" class="ll-review-thumbnail">`
            : '';
        const titleHtml = displayTitle
            ? `<h3 class="ll-review-title" lang="${escapeHtml(prompt.titleLanguage)}" dir="auto">${escapeHtml(displayTitle)}</h3>`
            : '';
        const translationHtml = !hideText && prompt.translation
            ? `<p class="ll-review-translation" lang="${escapeHtml(prompt.translationLanguage)}" dir="auto">${escapeHtml(prompt.translation)}</p>`
            : '';
        const categoryHtml = `<span class="ll-review-category"><strong>${escapeHtml(i18n.category || 'Category:')}</strong> ${escapeHtml(categoryLabel)}</span>`;
        const playLabel = escapeHtml(i18n.play || 'Play');
        div.innerHTML = `
            <div class="ll-review-header">
                <div class="ll-review-title-section">
                    ${imageHtml}
                    <div class="ll-review-title-info">
                        ${titleHtml}
                        ${translationHtml}
                        <div class="ll-review-metadata">
                            ${categoryHtml}
                        </div>
                    </div>
                </div>
            </div>
            <div class="ll-waveform-container">
                <canvas class="ll-waveform-canvas"></canvas>
            </div>
            <div class="ll-playback-controls">
                <button type="button" class="ll-btn ll-btn-secondary ll-review-play" title="${playLabel}" aria-label="${playLabel}"></button>
                <audio controls preload="auto"></audio>
            </div>
        `;

        const playButton = div.querySelector('.ll-review-play');
        if (playButton) {
            playButton.innerHTML = icons.play;
            playButton.addEventListener('click', () => {
                const audio = div.querySelector('audio');
                if (!audio) return;
                audio.currentTime = 0;
                audio.play().catch(() => {});
            });
        }

        return div;
    }

    function getProcessingContext() {
        if (!processingAudioContext) {
            processingAudioContext = new (window.AudioContext || window.webkitAudioContext)();
        }
        if (processingAudioContext.state === 'suspended') {
            processingAudioContext.resume().catch(() => {});
        }
        return processingAudioContext;
    }

    function renderWaveform(container, audioBuffer, trimStart, trimEnd) {
        const canvas = container.querySelector('.ll-waveform-canvas');
        const waveformContainer = container.querySelector('.ll-waveform-container');
        if (!canvas || !waveformContainer) return;

        const rect = waveformContainer.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) {
            return;
        }

        const dpr = window.devicePixelRatio || 1;
        canvas.width = rect.width * dpr;
        canvas.height = rect.height * dpr;
        canvas.style.width = rect.width + 'px';
        canvas.style.height = rect.height + 'px';

        const ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);

        const channelData = audioBuffer.getChannelData(0);
        const samplesPerPixel = Math.floor(channelData.length / rect.width);
        const centerY = rect.height / 2;

        ctx.fillStyle = '#2ecc71';
        ctx.strokeStyle = '#27ae60';
        ctx.lineWidth = 1;

        for (let x = 0; x < rect.width; x++) {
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

        addTrimBoundaries(waveformContainer, trimStart, trimEnd, audioBuffer.length);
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
        setAudioBlob(audio, blob);
    }

    function setupBoundaryDragging(container, audioBuffer) {
        const waveformContainer = container.querySelector('.ll-waveform-container');
        if (!waveformContainer) return;

        const startBoundary = waveformContainer.querySelector('.ll-trim-boundary.ll-start');
        const endBoundary = waveformContainer.querySelector('.ll-trim-boundary.ll-end');
        if (!startBoundary || !endBoundary) return;

        let isDragging = false;
        let currentBoundary = null;
        let containerRect = null;

        const startDrag = (e, boundary) => {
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

            const newTrimStart = parseInt(startBoundary.dataset.position, 10);
            const newTrimEnd = parseInt(endBoundary.dataset.position, 10);

            if (processingState) {
                processingState.trimStart = newTrimStart;
                processingState.trimEnd = newTrimEnd;
                processingState.manualBoundaries = true;
                updateProcessedAudio(container);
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

        const observer = new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                mutation.removedNodes.forEach((node) => {
                    if (node === container) {
                        document.removeEventListener('mousemove', onDrag);
                        document.removeEventListener('mouseup', endDrag);
                        document.removeEventListener('touchmove', onDrag);
                        document.removeEventListener('touchend', endDrag);
                        observer.disconnect();
                    }
                });
            });
        });
        if (!container.parentNode) {
            return;
        }
        observer.observe(container.parentNode, { childList: true });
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

    async function updateProcessedAudio(container) {
        if (!processingState) return;

        const audioElement = container.querySelector('audio');
        if (!audioElement) return;

        audioElement.style.opacity = '0.5';
        try {
            const enableTrimControl = container.querySelector('.ll-file-trim');
            const enableNoiseControl = container.querySelector('.ll-file-noise');
            const enableLoudnessControl = container.querySelector('.ll-file-loudness');
            const enableTrim = enableTrimControl ? enableTrimControl.checked : true;
            const enableNoise = enableNoiseControl ? enableNoiseControl.checked : true;
            const enableLoudness = enableLoudnessControl ? enableLoudnessControl.checked : true;

            let processedBuffer = processingState.originalBuffer;

            if (enableTrim) {
                processedBuffer = trimSilence(processingState.originalBuffer, processingState.trimStart, processingState.trimEnd);
            }

            if (enableNoise) {
                processedBuffer = await reduceNoise(processedBuffer);
            }

            if (enableLoudness) {
                processedBuffer = await normalizeLoudness(processedBuffer);
            }

            processingState.processedBuffer = processedBuffer;
            processingState.options = { enableTrim, enableNoise, enableLoudness };

            setupAudioPlayback(container, processedBuffer);
        } catch (error) {
            console.error('Error updating processed audio:', error);
        } finally {
            audioElement.style.opacity = '1';
        }
    }

    async function reprocessCurrentRecording(container) {
        if (!processingState) return;

        const enableTrimControl = container.querySelector('.ll-file-trim');
        const enableNoiseControl = container.querySelector('.ll-file-noise');
        const enableLoudnessControl = container.querySelector('.ll-file-loudness');
        const enableTrim = enableTrimControl ? enableTrimControl.checked : true;
        const enableNoise = enableNoiseControl ? enableNoiseControl.checked : true;
        const enableLoudness = enableLoudnessControl ? enableLoudnessControl.checked : true;

        const reprocessBtn = container.querySelector('.ll-reprocess-btn');
        const originalText = reprocessBtn ? reprocessBtn.textContent : '';
        if (reprocessBtn) {
            reprocessBtn.textContent = i18n.processing_short || 'Processing...';
            reprocessBtn.disabled = true;
        }

        try {
            let trimStart = processingState.trimStart;
            let trimEnd = processingState.trimEnd;

            if (enableTrim && !processingState.manualBoundaries) {
                const detected = detectSilenceBoundaries(processingState.originalBuffer);
                trimStart = detected.start;
                trimEnd = detected.end;
            }

            let processedBuffer = processingState.originalBuffer;

            if (enableTrim) {
                processedBuffer = trimSilence(processingState.originalBuffer, trimStart, trimEnd);
            }

            if (enableNoise) {
                processedBuffer = await reduceNoise(processedBuffer);
            }

            if (enableLoudness) {
                processedBuffer = await normalizeLoudness(processedBuffer);
            }

            processingState.processedBuffer = processedBuffer;
            processingState.trimStart = trimStart;
            processingState.trimEnd = trimEnd;
            processingState.options = { enableTrim, enableNoise, enableLoudness };

            const waveformContainer = container.querySelector('.ll-waveform-container');
            if (waveformContainer) {
                waveformContainer.querySelectorAll('.ll-trim-boundary, .ll-trimmed-region').forEach(el => el.remove());
            }
            renderWaveform(container, processingState.originalBuffer, trimStart, trimEnd);
            setupAudioPlayback(container, processedBuffer);
            setupBoundaryDragging(container, processingState.originalBuffer);
        } catch (error) {
            console.error('Error reprocessing audio:', error);
            showStatus(i18n.processing_failed || 'Audio processing failed. You can upload the raw recording instead.', 'error');
        } finally {
            if (reprocessBtn) {
                reprocessBtn.textContent = originalText;
                reprocessBtn.disabled = false;
            }
        }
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
        const context = getProcessingContext();
        const trimmedBuffer = context.createBuffer(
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
        return await offlineContext.startRendering();
    }

    async function normalizeLoudness(audioBuffer) {
        const currentLUFS = calculateLUFS(audioBuffer);
        const targetGain = Math.pow(10, (-18.0 - currentLUFS) / 20);

        const context = getProcessingContext();
        const normalizedBuffer = context.createBuffer(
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

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function renderNextCategoryButtonContents(button, categoryName) {
        if (!button) return;

        button.replaceChildren();
        const label = document.createElement('span');
        label.textContent = String(categoryName || '');

        const svgNamespace = 'http://www.w3.org/2000/svg';
        const arrow = document.createElementNS(svgNamespace, 'svg');
        arrow.setAttribute('viewBox', '0 0 24 24');
        arrow.setAttribute('aria-hidden', 'true');
        arrow.setAttribute('focusable', 'false');
        arrow.style.width = '24px';
        arrow.style.height = '24px';
        arrow.style.marginLeft = '8px';

        const path = document.createElementNS(svgNamespace, 'path');
        path.setAttribute('d', 'M12 4l-1.41 1.41L16.17 11H4v2h12.17l-5.58 5.59L12 20l8-8z');
        path.setAttribute('fill', 'currentColor');
        arrow.appendChild(path);

        button.append(label, arrow);
    }

    async function switchCategory() {
        const el = window.llRecorder;
        if (!el.categorySelect) return;
        if (newWordMode) return;
        if (isRecordingContextLocked()) {
            restoreLockedRecordingContextValues();
            return;
        }

        const newCategory = el.categorySelect.value;
        if (!newCategory) return;
        releaseIdleMic();
        const requestGeneration = ++categoryQueueRequestGeneration;
        const previousIndex = currentImageIndex;
        const previousCategory = String((images[previousIndex] && images[previousIndex].category_slug) || '');

        showStatus(i18n.switching_category || 'Switching category...', 'info');
        beginDisplayLoading();
        el.categorySelect.disabled = true;
        if (el.wordsetSelect) el.wordsetSelect.disabled = true;
        if (el.recordingTypeSelect) el.recordingTypeSelect.disabled = true;
        renderRecordingTypeChoices();
        el.recordBtn.disabled = true;
        el.skipBtn.disabled = true;
        if (el.hideBtn) el.hideBtn.disabled = true;

        try {
            const data = await requestRecordingCategoryPage(newCategory, 1);
            if (!isCategoryQueueRequestCurrent(newCategory, requestGeneration)) {
                return;
            }

            if (data.success) {
                const appliedPage = applyRecordingCategoryPagePayload(data.data || {}, newCategory, true);
                const newImages = appliedPage.images;
                if (newImages.length === 0 && hasCategoryQueueContinuation(newCategory)) {
                    const continuationLoaded = await loadNextCategoryQueuePage(requestGeneration);
                    if (continuationLoaded === null || continuationLoaded?.stale) {
                        endDisplayLoading();
                        return;
                    }
                }

                if (images.length === 0) {
                    window.ll_recorder_data.images = [];
                    images.length = 0;
                    currentImageIndex = 0;
                    if (el.currentNum) el.currentNum.textContent = '0';
                    if (el.totalNum) el.totalNum.textContent = '0';
                    if (el.mainScreen) el.mainScreen.style.display = 'none';
                    showComplete();
                    endDisplayLoading();
                    showStatus(i18n.no_images_in_category || 'No images need audio in this category.', 'error');
                    return;
                }

                currentImageIndex = 0;

                // Reset and load first image
                if (el.completeScreen) el.completeScreen.style.display = 'none';
                if (el.mainScreen) el.mainScreen.style.display = 'flex';
                loadImage(0);

                showStatus(i18n.category_switched || 'Category switched. Ready to record.', 'success');
            } else {
                const errorMsg = getAjaxErrorMessage(data) || getRecorderReadErrorMessage(null);
                if (previousCategory) {
                    el.categorySelect.value = previousCategory;
                    syncCategorySelectorUi();
                }
                if (images[previousIndex]) {
                    loadImage(previousIndex);
                } else {
                    endDisplayLoading();
                }
                showStatus(errorMsg, 'error');
            }
        } catch (err) {
            if (!isCategoryQueueRequestCurrent(newCategory, requestGeneration)) {
                return;
            }
            console.error('Category switch error:', err);
            if (previousCategory) {
                el.categorySelect.value = previousCategory;
                syncCategorySelectorUi();
            }
            if (images[previousIndex]) {
                loadImage(previousIndex);
            } else {
                endDisplayLoading();
            }
            showStatus(getRecorderReadErrorMessage(err), 'error');
        } finally {
            if (isCategoryQueueRequestGenerationCurrent(requestGeneration)) {
                el.categorySelect.disabled = false;
                if (el.wordsetSelect) el.wordsetSelect.disabled = false;
                if (el.recordingTypeSelect) el.recordingTypeSelect.disabled = false;
                renderRecordingTypeChoices();
                el.recordBtn.disabled = false;
                el.skipBtn.disabled = false;
                if (el.hideBtn) el.hideBtn.disabled = false;
            }
        }
    }

    function showComplete() {
        const el = window.llRecorder;
        if (newWordMode && newWordStage === 'recording') {
            newWordStage = 'setup';
            showNewWordPanel();
            return;
        }

        const currentCategory = el.categorySelect?.value;
        if (hasCategoryQueueContinuation(currentCategory)) {
            loadImage(images.length);
            return;
        }

        releaseIdleMic();
        setHiddenWordsPanelOpen(false);
        if (el.newWordOverlay) el.newWordOverlay.setAttribute('hidden', 'hidden');
        if (el.processingReviewOverlay) el.processingReviewOverlay.setAttribute('hidden', 'hidden');
        if (el.newWordToggle) el.newWordToggle.setAttribute('aria-expanded', 'false');
        deactivateRecorderDialog(el.newWordPanel, true);
        deactivateRecorderDialog(el.processingReviewDialog, true);
        if (el.mainScreen) el.mainScreen.style.display = 'none';

        let nextCategory = null;

        // Determine the next category before removing the completed category
        // from the selector and overview.
        if (currentCategory) {
            exhaustedCategories.add(currentCategory);
            nextCategory = getNextCategory();
            removeCompletedCategoryOverview(currentCategory, nextCategory?.slug || '');
        }

        if (el.completeScreen) {
            el.completeScreen.style.display = 'block';
            if (el.completedCount) el.completedCount.textContent = images.length;

            // Add next category button if there are other categories
            let nextCategoryBtn = el.completeScreen.querySelector('.ll-next-category-btn');

            if (nextCategory) {
                if (!nextCategoryBtn) {
                    nextCategoryBtn = document.createElement('button');
                    nextCategoryBtn.className = 'll-btn ll-btn-primary ll-next-category-btn';
                    nextCategoryBtn.style.marginTop = '20px';
                    el.completeScreen.querySelector('p').insertAdjacentElement('afterend', nextCategoryBtn);
                }
                renderNextCategoryButtonContents(nextCategoryBtn, nextCategory.name);
                nextCategoryBtn.setAttribute('data-category-slug', nextCategory.slug);
                nextCategoryBtn.onclick = () => {
                    const targetSlug = String(nextCategoryBtn.getAttribute('data-category-slug') || '');
                    if (el.categorySelect && targetSlug) {
                        el.categorySelect.value = targetSlug;
                        syncCategorySelectorUi();
                        el.categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                };
            } else if (nextCategoryBtn) {
                // Remove button if no next category
                nextCategoryBtn.remove();
            }
        } else {
            const p = document.createElement('p');
            p.textContent = i18n.all_complete || 'All recordings completed for the selected set. Thank you!';
            document.querySelector('.ll-recording-wrapper')?.appendChild(p);
        }
        syncOverlayScrollLock();
    }

    function getNextCategory() {
        const el = window.llRecorder;
        if (!el.categorySelect) return null;

        const availableCategories = window.ll_recorder_data?.available_categories || {};
        const categoryEntries = Object.entries(availableCategories);

        if (categoryEntries.length <= 1) return null;

        const currentCategory = el.categorySelect.value;
        const currentIndex = categoryEntries.findIndex(([slug]) => slug === currentCategory);

        if (currentIndex === -1) return null;

        // Search for next non-exhausted category
        let attempts = 0;
        let nextIndex = currentIndex;

        while (attempts < categoryEntries.length) {
            nextIndex = (nextIndex + 1) % categoryEntries.length;
            const [slug, name] = categoryEntries[nextIndex];

            // Skip if this is the current category or if it's exhausted
            if (slug !== currentCategory && !exhaustedCategories.has(slug)) {
                return { slug, name };
            }

            attempts++;
        }

        // All categories are exhausted
        return null;
    }

})();
