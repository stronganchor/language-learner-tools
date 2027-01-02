(function ($) {
    'use strict';

    const cfg = (window.llWordsetPageData && typeof window.llWordsetPageData === 'object')
        ? window.llWordsetPageData
        : {};

    const $root = $('[data-ll-wordset-page]');
    if (!$root.length) { return; }

    const view = String(cfg.view || 'main');
    const ajaxUrl = String(cfg.ajaxUrl || '');
    const nonce = String(cfg.nonce || '');
    const isLoggedIn = !!cfg.isLoggedIn;
    // Earned progress stars are independent of bookmarking individual words.
    const useProgressStars = cfg.youngChildHome || cfg.middleChildProfile;
    const allowStars = cfg.allowStars !== false && !cfg.youngChildHome;
    const allowDueReview = cfg.allowDueReview !== false && !cfg.youngChildHome;
    const allowAdvancedQuizzes = cfg.allowAdvancedQuizzes !== false && !cfg.youngChildHome;
    const wordsetId = parseInt(cfg.wordsetId, 10) || 0;
    const wordsetSlug = String(cfg.wordsetSlug || '');
    const initialMainCategorySort = String(cfg.initialMainCategorySort || '');
    const mainCategorySortCookieName = String(cfg.mainCategorySortCookieName || '');
    const modeUi = (cfg.modeUi && typeof cfg.modeUi === 'object') ? cfg.modeUi : {};
    const i18n = (cfg.i18n && typeof cfg.i18n === 'object') ? cfg.i18n : {};
    const genderCfg = (cfg.gender && typeof cfg.gender === 'object') ? cfg.gender : {};
    const progressResetCfg = (cfg.progressReset && typeof cfg.progressReset === 'object') ? cfg.progressReset : {};
    const progressIncludeHidden = !!cfg.progressIncludeHidden;
    const localeSort = (window.LLToolsLocaleSort && typeof window.LLToolsLocaleSort.createTextComparer === 'function')
        ? window.LLToolsLocaleSort
        : null;
    const localeTextCompare = localeSort
        ? localeSort.createTextComparer(cfg.sortLocale || document.documentElement.lang || '')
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
                if (a < b) { return -1; }
                if (a > b) { return 1; }
                return 0;
            }
        };

    const CHUNK_SIZE = 15;
    const MIN_ACTIVITY_WORDS = 5;
    const LEARNING_MIN_CHUNK_SIZE = Math.max(8, parseInt(cfg.learningMinChunkSize, 10) || 8);
    const HARD_WORD_DIFFICULTY_THRESHOLD = Math.max(1, parseInt(cfg.hardWordDifficultyThreshold, 10) || 4);
    const PROGRESS_WORD_PAGE_SIZE = Math.max(20, Math.min(250, parseInt(cfg.progressWordPageSize, 10) || 80));
    const SELECTION_LAUNCH_REQUEST_TIMEOUT_MS = Math.max(
        250,
        Math.min(120000, parseInt(cfg.selectionLaunchRequestTimeoutMs, 10) || 30000)
    );
    const PROGRESS_ANALYTICS_REQUEST_TIMEOUT_MS = Math.max(
        250,
        Math.min(120000, parseInt(cfg.progressAnalyticsRequestTimeoutMs, 10) || 30000)
    );
    const PROGRESS_ANALYTICS_IDLE_REFRESH_MS = 60 * 60 * 1000;
    const PROGRESS_ANALYTICS_RETURN_REFRESH_MS = 60 * 1000;
    const LARGE_PROGRESS_SELECTION_WORD_COUNT = 1000;
    const PROGRESS_WORD_AUTOLOAD_VIEWPORT_OFFSET_PX = 360;
    const RESULTS_FOLLOWUP_PREFETCH_PROGRESS_RATIO = 0.8;
    const RESULTS_FOLLOWUP_PREFETCH_UNKNOWN_TOTAL_TRIGGER = 8;
    const LAZY_CARDS_AUTOLOAD_VIEWPORT_OFFSET_PX = 720;
    const INLINE_SORT_WARM_ROWS = 2;
    const INLINE_SORT_SCROLL_ROWS = 1;
    const INLINE_SORT_AUTOLOAD_VIEWPORT_OFFSET_PX = 240;
    const lazyCardsCfg = (cfg.lazyCards && typeof cfg.lazyCards === 'object') ? cfg.lazyCards : {};
    const categorySearchCfg = (cfg.categorySearch && typeof cfg.categorySearch === 'object') ? cfg.categorySearch : {};
    const recorderQueueSummariesCfg = (cfg.recorderQueueSummaries && typeof cfg.recorderQueueSummaries === 'object')
        ? cfg.recorderQueueSummaries
        : {};

    let wordsByCategory = {};
    let candidateScopedWordsByCategory = {};
    let categories = normalizeCategories(cfg.categories || []);
    const cardSelfCheckSupport = new Map();
    let categoryOrderLookup = {};
    rebuildCategoryOrderLookup();
    let goals = normalizeGoals(cfg.goals || {});
    let state = normalizeState(cfg.state || {});
    let nextActivity = normalizeNextActivity(cfg.nextActivity || null);
    let recommendationQueue = normalizeRecommendationQueue(cfg.recommendationQueue || []);
    let summaryCounts = normalizeSummaryCounts(cfg.summaryCounts || {});
    let analytics = normalizeAnalytics(cfg.analytics || null);
    let summaryMetricsLoading = !!cfg.summaryCountsDeferred;
    let summaryMetricsLoadingToken = 0;
    let progressAnalyticsLoaded = (view !== 'progress') || !summaryMetricsLoading;
    let progressAnalyticsLoading = view === 'progress'
        && (!progressAnalyticsLoaded || !!analytics.wordsOmitted);
    let progressAnalyticsFailed = false;
    let cardProgressInitialLoading = (view === 'main' && summaryMetricsLoading);
    let selectedCategoryIds = [];
    let selectionFilter = '';
    let curriculum = null;
    let mainCategorySearchQuery = '';
    let mainCategorySearchRenderTimer = null;
    let mainCategorySearchLoadingTimer = null;
    let mainCategorySearchRenderToken = 0;
    let mainCategorySearchRequest = null;
    let mainCategorySearchRequestToken = 0;
    let mainCategorySearchPendingQuery = '';
    let mainCategorySearchRefreshingCredentials = false;
    let mainCategorySearchCredentialReplayQuery = '';
    let mainCategorySearchRetryTimer = null;
    let mainCategorySearchRetryQuery = '';
    let mainCategorySearchPausedForFlashcardLaunch = false;
    const mainCategorySearchCache = {};
    const mainCategorySearchFailedQueries = {};
    const mainCategorySearchErrorQueries = {};
    const mainCategorySearchFailureStatuses = {};
    const mainCategorySearchPreparationRetryCounts = {};
    const mainCategorySearchTransientRetryCounts = {};
    const mainCategorySearchPreparationStartedAt = {};
    let mainCategorySort = 'default';
    let mainCategorySortMenuOpen = false;
    let mainCategoryMetricsReady = !!isLoggedIn && !cfg.summaryCountsDeferred;
    let mainCategorySortLoading = false;
    let mainCategorySortRequestToken = 0;
    let inlineSortedPlaceholderScrollMode = false;
    let saveStateTimer = null;
    let stateSaveInFlightRequest = null;
    let stateSaveQueued = false;
    let stateSaveRequestToken = 0;
    let stateSaveLatestToken = 0;
    let stateSaveDraftRevision = 0;
    let stateSaveDirty = false;
    let stateSaveStatusTimer = null;
    let goalsSaveRequestToken = 0;
    const studyMutationQueue = [];
    let studyMutationRunning = false;
    let analyticsTimer = null;
    let analyticsTimerOptions = null;
    let analyticsRequestToken = 0;
    let progressPreparationDeadline = 0;
    let progressPreparationResumeAfter = 0;
    let analyticsInFlightRequest = null;
    let analyticsInFlightOptions = null;
    let queuedAnalyticsRefreshOptions = null;
    let progressAnalyticsFreshnessTimer = null;
    let progressAnalyticsLastSuccessfulRequestAt = null;
    let progressAnalyticsLastFreshnessAttemptAt = null;
    let analyticsTab = 'categories';
    const progressTabStorageKey = 'llToolsWordsetProgressTab:' + String(wordsetId || 0);
    let analyticsWordSearchQuery = '';
    let analyticsCategorySearchQuery = '';
    let analyticsWordSort = { key: '', direction: '' };
    let analyticsCategorySort = { key: '', direction: '' };
    let analyticsSummaryFilter = '';
    let analyticsProgressMode = '';
    let analyticsWordColumnFilters = {
        star: [],
        part_of_speech: [],
        status: [],
        last: [],
        difficulty: [],
        seen: [],
        wrong: []
    };
    let analyticsWordCategoryFilterIds = [];
    let progressSelectedWordIds = [];
    let progressSelectedAllWordFilterKey = '';
    let progressSelectedAllWordCount = 0;
    let progressSelectedAllWordCountIsExact = false;
    let progressSelectedAllWordCountPending = false;
    let progressPendingSelectionFilterKey = null;
    const ALL_PROGRESS_WORDS_FILTER_KEY = '__all_words__';
    let progressSelectionLaunchBusy = false;
    let progressSelectionLaunchMode = '';
    let progressSelectionLaunchStage = '';
    let progressSelectionLaunchRequest = null;
    let progressSelectionLaunchToken = 0;
    let progressSelectionFlashcardLaunchToken = 0;
    let progressSelectionLaunchRetrySpec = null;
    let progressSelectionLaunchCleanup = null;
    let progressSelectionLaunchDismissClickHandler = null;
    let progressSelectionLaunchDismissKeyHandler = null;
    let flashcardLaunchRequest = null;
    let pendingFlashcardAssetUi = null;
    let flashcardLaunchToken = 0;
    let flashcardLaunchOwner = '';
    let analyticsWordRenderTimer = null;
    let analyticsWordLoadingTimer = null;
    let analyticsWordRenderToken = 0;
    let progressWordChunkTask = null;
    let progressWordPagination = null;
    let progressWordPageLoading = false;
    let progressWordPageFailed = false;
    let progressWordPageRequestToken = 0;
    let progressWordRequestFilterKey = '';
    let progressWordPendingFilterKey = null;
    let progressWordIdsSnapshotSignature = '';
    let progressWordIdsSnapshotGeneration = 0;
    let progressWordIdsSnapshotRequestedAt = null;
    let progressWordAutoLoadTimer = 0;
    let analyticsCategoryRenderTimer = null;
    let analyticsCategoryLoadingTimer = null;
    let analyticsCategoryRenderToken = 0;
    let progressCategoryChunkTask = null;
    let pendingProgressAnalyticsRefreshAfterClose = false;
    let pendingProgressAnalyticsRefreshOptions = null;
    let chunkSession = null;
    let curriculumFilterSession = null;
    let lastFlashcardLaunch = null;
    let resultsFollowupPrefetchState = null;
    let resultsFollowupRefreshToken = 0;
    let queueItemWidthTimer = null;
    let selectAllAlignmentTimer = null;
    let hasInitialSelectAllAlignment = false;
    let progressKpiFeedbackTimer = null;
    let progressWordTableFxTimer = null;
    let nextCardRevealTimer = null;
    let nextCardWidthReleaseTimer = null;
    let progressMiniCountRaf = 0;
    let progressMiniCountCleanupTimer = null;
    let progressMiniCountPendingComplete = null;
    let progressMiniStickyHostEl = null;
    let progressMiniStickyRaf = 0;
    let progressMiniStickyHoldTimer = 0;
    let progressMiniStickyReleaseTimer = 0;
    let progressMiniStickyReleaseFinalize = null;
    let progressMiniStickySession = null;
    let progressTableStickyOffsetRaf = 0;
    let wordsetTextPreviewFitTimer = null;
    let progressWordAudio = null;
    let progressWordAudioButton = null;
    progressWordPagination = analytics.wordsPagination || null;

    function protectMaqafNoBreak(value) {
        const text = (value === null || value === undefined) ? '' : String(value);
        if (!text) { return ''; }
        if (text.indexOf('\u05BE') === -1 && text.indexOf('\u2060') === -1) { return text; }
        return text.replace(/\u2060*\u05BE\u2060*/gu, '\u2060\u05BE\u2060');
    }

    function normalizeSearchText(value) {
        let text = (value === null || value === undefined) ? '' : String(value);
        text = text.trim().toLowerCase();
        if (!text) { return ''; }
        try {
            text = text.normalize('NFD');
        } catch (_) { /* Keep the raw string if Unicode normalization is unavailable. */ }
        text = text.replace(/[\u0300-\u036f]/g, '');
        return text.replace(/[ıłđðþæœß]/g, function (match) {
            return {
                'ı': 'i',
                'ł': 'l',
                'đ': 'd',
                'ð': 'd',
                'þ': 'th',
                'æ': 'ae',
                'œ': 'oe',
                'ß': 'ss'
            }[match] || match;
        });
    }

    function normalizeBooleanFlag(value) {
        if (value === true || value === 1) {
            return true;
        }
        if (value === false || value === 0 || value === null || value === undefined) {
            return false;
        }

        const normalized = String(value).trim().toLowerCase();
        if (normalized === '1' || normalized === 'true' || normalized === 'yes') {
            return true;
        }
        if (normalized === '' || normalized === '0' || normalized === 'false' || normalized === 'no') {
            return false;
        }

        return !!value;
    }

    function stopProgressWordAudio() {
        const audio = progressWordAudio;
        const button = progressWordAudioButton;
        progressWordAudio = null;
        progressWordAudioButton = null;
        if (button) {
            $(button).removeClass('is-playing');
        }
        if (audio) {
            try {
                audio.pause();
            } catch (_) { /* no-op */ }
            try {
                audio.currentTime = 0;
            } catch (_) { /* no-op */ }
        }
    }

    function normalizeProgressWordAudioType(value) {
        const type = String(value || '').trim().toLowerCase();
        if (type === 'question' || type === 'introduction' || type === 'sentence') {
            return type;
        }
        if (type === 'in sentence' || type === 'in-sentence') {
            return 'sentence';
        }
        return 'isolation';
    }

    function progressWordTitle(row) {
        const title = String(row?.title || '').trim();
        const translation = String(row?.translation || '').trim();
        return translation && translation !== title && window.LLZazaki?.isTargetWordset(wordsetId)
            ? window.LLZazaki.display(title) : title;
    }

    function buildProgressWordAudioLabel(row) {
        const wordLabel = progressWordTitle(row) || String(row?.translation || '').trim();
        const playAudioFor = String(i18n.analyticsPlayAudioFor || '').trim();
        const playAudio = String(i18n.analyticsPlayAudio || '').trim();
        if (wordLabel) {
            return playAudioFor ? formatTemplate(playAudioFor, [wordLabel]) : wordLabel;
        }
        return playAudio;
    }

    function buildProgressWordAudioButton(row) {
        const audioUrl = String(row && row.audio_url || '').trim();
        if (!audioUrl) {
            return $();
        }
        const recordingType = normalizeProgressWordAudioType(row && row.audio_recording_type);
        const label = buildProgressWordAudioLabel(row);
        const $button = $('<button>', {
            type: 'button',
            class: 'll-wordset-progress-word-audio ll-study-recording-btn ll-study-recording-btn--' + recordingType,
            'data-ll-wordset-progress-word-audio': '1',
            'data-audio-url': audioUrl,
            'data-recording-type': recordingType,
            'aria-label': label,
            title: label
        });
        $('<span>', {
            class: 'll-study-recording-icon',
            'aria-hidden': 'true'
        }).appendTo($button);
        const $visualizer = $('<span>', {
            class: 'll-study-recording-visualizer',
            'aria-hidden': 'true'
        }).appendTo($button);
        for (let index = 0; index < 4; index += 1) {
            $('<span>', { class: 'bar' }).appendTo($visualizer);
        }
        return $button;
    }

    function handleProgressWordAudioClick(button) {
        if (!button) { return; }
        const url = String(button.getAttribute('data-audio-url') || '').trim();
        if (!url) { return; }

        if (progressWordAudio && progressWordAudioButton === button) {
            if (!progressWordAudio.paused) {
                progressWordAudio.pause();
                return;
            }
            progressWordAudio.play().catch(function () {
                stopProgressWordAudio();
            });
            return;
        }

        stopProgressWordAudio();

        const audio = new Audio(url);
        progressWordAudio = audio;
        progressWordAudioButton = button;

        audio.addEventListener('play', function () {
            if (progressWordAudio !== audio || progressWordAudioButton !== button) { return; }
            $(button).addClass('is-playing');
        });
        audio.addEventListener('pause', function () {
            if (progressWordAudio !== audio || progressWordAudioButton !== button) { return; }
            $(button).removeClass('is-playing');
        });
        audio.addEventListener('ended', function () {
            if (progressWordAudio !== audio || progressWordAudioButton !== button) { return; }
            stopProgressWordAudio();
        });
        audio.addEventListener('error', function () {
            if (progressWordAudio !== audio || progressWordAudioButton !== button) { return; }
            stopProgressWordAudio();
        });

        audio.play().catch(function () {
            stopProgressWordAudio();
        });
    }

    function copyTextWithSelectionFallback(value) {
        return new Promise(function (resolve, reject) {
            const probe = document.createElement('textarea');
            probe.value = value;
            probe.setAttribute('readonly', 'readonly');
            probe.style.position = 'fixed';
            probe.style.top = '-9999px';
            probe.style.opacity = '0';
            document.body.appendChild(probe);
            probe.focus();
            probe.select();

            try {
                if (document.execCommand('copy')) {
                    resolve();
                } else {
                    reject(new Error('copy_failed'));
                }
            } catch (error) {
                reject(error);
            } finally {
                document.body.removeChild(probe);
            }
        });
    }

    function copyTextToClipboard(text) {
        const value = String(text || '');
        if (!value) {
            return Promise.reject(new Error('empty_copy_value'));
        }

        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            return navigator.clipboard.writeText(value).catch(function () {
                return copyTextWithSelectionFallback(value);
            });
        }

        return copyTextWithSelectionFallback(value);
    }

    function setCopyButtonFeedback(button, text) {
        if (!button) { return; }
        const resetLabel = String(button.getAttribute('data-ll-copy-label') || button.textContent || '').trim();
        const feedbackLabel = String(text || '').trim();
        if (!feedbackLabel) { return; }

        button.textContent = feedbackLabel;
        if (button._llCopyFeedbackTimer) {
            window.clearTimeout(button._llCopyFeedbackTimer);
        }
        button._llCopyFeedbackTimer = window.setTimeout(function () {
            button.textContent = resetLabel;
            button._llCopyFeedbackTimer = 0;
        }, 1600);
    }

    function bindCopyTargetInteractions() {
        $root
            .off('click.llWordsetCopyTarget', '[data-ll-copy-target]')
            .on('click.llWordsetCopyTarget', '[data-ll-copy-target]', function (evt) {
                evt.preventDefault();
                const button = this;
                const targetId = String(button.getAttribute('data-ll-copy-target') || '').trim();
                if (!targetId) { return; }
                const target = document.getElementById(targetId);
                if (!target) { return; }

                const value = ('value' in target)
                    ? String(target.value || '')
                    : String(target.textContent || '');

                copyTextToClipboard(value).then(function () {
                    setCopyButtonFeedback(button, button.getAttribute('data-ll-copy-success'));
                }).catch(function () {
                    setCopyButtonFeedback(button, button.getAttribute('data-ll-copy-failure'));
                });
            });
    }

    function bindTeacherClassesInteractions() {
        const tables = Array.from($root[0].querySelectorAll('[data-ll-teacher-classes-progress-table]'));
        if (!tables.length) {
            return;
        }

        tables.forEach(function (table) {
            const tbody = table.tBodies && table.tBodies[0];
            const sortButtons = Array.from(table.querySelectorAll('[data-ll-teacher-classes-sort]'));
            if (!tbody || !sortButtons.length) {
                return;
            }

            Array.from(tbody.rows).forEach(function (row, index) {
                row.setAttribute('data-ll-teacher-classes-row-index', String(index));
            });

            function updateSortState(activeButton, direction) {
                sortButtons.forEach(function (button) {
                    const th = button.closest('th');
                    if (!th) { return; }
                    const isActive = button === activeButton;
                    th.setAttribute('aria-sort', isActive
                        ? (direction === 'desc' ? 'descending' : 'ascending')
                        : 'none');
                    button.classList.toggle('is-active', isActive);
                    if (isActive) {
                        button.setAttribute('data-sort-direction', direction);
                    } else {
                        button.removeAttribute('data-sort-direction');
                    }
                });
            }

            function getCellValue(row, cellIndex, type) {
                const cell = row && row.cells ? row.cells[cellIndex] : null;
                const raw = cell
                    ? String(
                        cell.hasAttribute('data-sort-value')
                            ? cell.getAttribute('data-sort-value')
                            : (cell.textContent || '')
                    ).trim()
                    : '';

                if (type === 'number') {
                    const numberValue = parseFloat(raw);
                    return Number.isFinite(numberValue) ? numberValue : null;
                }

                return raw;
            }

            function compareRows(leftRow, rightRow, cellIndex, type, direction) {
                const leftValue = getCellValue(leftRow, cellIndex, type);
                const rightValue = getCellValue(rightRow, cellIndex, type);
                const leftEmpty = (leftValue === null) || (leftValue === '');
                const rightEmpty = (rightValue === null) || (rightValue === '');

                if (leftEmpty || rightEmpty) {
                    if (leftEmpty && rightEmpty) {
                        return 0;
                    }
                    return leftEmpty ? 1 : -1;
                }

                let result = 0;
                if (type === 'number') {
                    result = (leftValue === rightValue) ? 0 : (leftValue < rightValue ? -1 : 1);
                } else {
                    result = localeTextCompare(leftValue, rightValue, {
                        numeric: true,
                        sensitivity: 'base'
                    });
                }

                if (result === 0) {
                    const leftIndex = parseInt(leftRow.getAttribute('data-ll-teacher-classes-row-index') || '0', 10) || 0;
                    const rightIndex = parseInt(rightRow.getAttribute('data-ll-teacher-classes-row-index') || '0', 10) || 0;
                    result = (leftIndex === rightIndex) ? 0 : (leftIndex < rightIndex ? -1 : 1);
                }

                return direction === 'desc' ? -result : result;
            }

            function sortTable(button, forceDirection) {
                const th = button.closest('th');
                if (!th) {
                    return;
                }

                const sortKey = String(button.getAttribute('data-ll-teacher-classes-sort') || '');
                const sortType = String(button.getAttribute('data-sort-type') || 'text');
                const defaultDirection = (String(button.getAttribute('data-sort-default') || 'asc') === 'desc') ? 'desc' : 'asc';
                const currentKey = String(table.getAttribute('data-sort-key') || '');
                const currentDirection = String(table.getAttribute('data-sort-direction') || '');
                const direction = forceDirection || (currentKey === sortKey
                    ? (currentDirection === 'asc' ? 'desc' : 'asc')
                    : defaultDirection);
                const rows = Array.from(tbody.rows);

                rows.sort(function (leftRow, rightRow) {
                    return compareRows(leftRow, rightRow, th.cellIndex, sortType, direction);
                });

                rows.forEach(function (row) {
                    tbody.appendChild(row);
                });

                table.setAttribute('data-sort-key', sortKey);
                table.setAttribute('data-sort-direction', direction);
                updateSortState(button, direction);
            }

            sortButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    sortTable(button, '');
                });
            });

            const initialButton = sortButtons.find(function (button) {
                return button.getAttribute('data-sort-initial') === '1';
            }) || null;

            if (initialButton) {
                sortTable(
                    initialButton,
                    String(initialButton.getAttribute('data-sort-default') || 'asc') === 'desc' ? 'desc' : 'asc'
                );
            } else {
                updateSortState(null, 'asc');
            }
        });
    }

    let progressMiniBurstCleanupTimer = null;
    let progressMiniCountToken = 0;
    let isFlashcardOpen = false;
    let pendingSummaryRefreshAfterClose = false;
    let categoryProgressVisibilityObserver = null;
    let categoryProgressVisibilityRaf = 0;
    let categoryProgressPostMetricsTimer = 0;
    let categoryProgressHoldForMetrics = false;
    let categoryProgressFallbackBound = false;
    let categoryProgressVisibilityEventBound = false;
    const pendingCategoryProgressUpdates = {};
    let lazyCardsLoadedCount = Math.max(0, parseInt(lazyCardsCfg.loaded, 10) || 0);
    const lazyCardsTotalCount = Math.max(0, parseInt(lazyCardsCfg.total, 10) || 0);
    const lazyCardsBatchSize = Math.max(1, parseInt(lazyCardsCfg.batchSize, 10) || 1);
    const lazyCardsEnabled = !!lazyCardsCfg.enabled && !!ajaxUrl && lazyCardsLoadedCount > 0 && lazyCardsLoadedCount < lazyCardsTotalCount && String(lazyCardsCfg.token || '') !== '';
    const lazyCardsNonce = String(lazyCardsCfg.nonce || '');
    const lazyCardsToken = String(lazyCardsCfg.token || '');
    const lazyCardsWordsetId = Math.max(0, parseInt(lazyCardsCfg.wordsetId, 10) || wordsetId || 0);
    const lazyCardsPreviewLimit = Math.max(1, parseInt(lazyCardsCfg.previewLimit, 10) || 2);
    const lazyCardsRequestIdBatchSize = Math.max(1, parseInt(lazyCardsCfg.requestIdBatchSize, 10) || 96);
    const lazyCardsShellBaseOffset = Math.max(0, parseInt(lazyCardsCfg.shellBaseOffset, 10) || Math.max(0, parseInt(lazyCardsCfg.initialCount, 10) || lazyCardsLoadedCount));
    const lazyCardShells = normalizeLazyCardShells(lazyCardsCfg.shells);
    const lazyContentCardShells = normalizeLazyCardShells(lazyCardsCfg.contentShells).filter(function (shell) {
        return shell && String(shell.type || '').toLowerCase() === 'content';
    });
    let categorySearchNonce = String(categorySearchCfg.nonce || '');
    let categorySearchToken = String(categorySearchCfg.token || '');
    const categorySearchWordsetId = Math.max(0, parseInt(categorySearchCfg.wordsetId, 10) || wordsetId || 0);
    const categorySearchMinQueryLength = Math.max(1, parseInt(categorySearchCfg.minQueryLength, 10) || 1);
    const categorySearchMaxRetries = Math.max(1, Math.min(120, parseInt(categorySearchCfg.maxRetries, 10) || 120));
    const categorySearchTransientMaxRetries = Math.max(1, Math.min(3, parseInt(categorySearchCfg.transientMaxRetries, 10) || 2));
    const categorySearchPreparationRetryWindowMs = Math.max(
        1000,
        Math.min(180000, parseInt(categorySearchCfg.preparationRetryWindowMs, 10) || 120000)
    );
    const categorySearchRequestTimeoutMs = Math.max(
        10000,
        Math.min(15000, parseInt(categorySearchCfg.requestTimeoutMs, 10) || 12000)
    );
    const categorySearchRetryBaseMs = Math.max(10, Math.min(2000, parseInt(categorySearchCfg.retryBaseMs, 10) || 250));
    const categorySearchEnabled = !!categorySearchCfg.enabled && !!ajaxUrl && !!categorySearchNonce && !!categorySearchToken && !!categorySearchWordsetId;
    const categorySearchRecoveryMaxAgeMs = 2 * 60 * 1000;
    const categorySearchRecoveryQueryKey = 'll_category_search_recovery';
    const categorySearchRecoveryQueryValue = '1';
    const categorySearchRecoveryStorageKey = 'llToolsWordsetCategorySearchRecovery:v1:' + String(categorySearchWordsetId);
    const categorySearchRecoveryReloadKey = categorySearchRecoveryStorageKey + ':reload';
    let lazyCardsRequest = null;
    let lazyCardsLoadAllPromise = null;
    let lazyCardsObserver = null;
    let lazyCardsAutoLoadRaf = 0;
    let lazyCardsAutoLoadPollTimer = 0;
    let lazyCardsPlaceholderCount = 0;
    let lazyCardsPlaceholderShellOffset = -1;
    let searchCardHydrationRequestToken = 0;
    const searchCardHydratedIds = {};
    const searchCardHydratingIds = {};
    const searchContentCardHydratedIds = {};
    const searchContentCardHydratingIds = {};
    let lazyCardsPlaceholderColumnCache = {
        width: 0,
        template: '',
        count: 0
    };
    const recorderQueueSummariesEnabled = !!recorderQueueSummariesCfg.enabled
        && !!ajaxUrl
        && String(recorderQueueSummariesCfg.nonce || '') !== ''
        && (parseInt(recorderQueueSummariesCfg.wordsetId, 10) || 0) > 0
        && (parseInt(recorderQueueSummariesCfg.recorderUserId, 10) || 0) > 0;
    const recorderQueueCatalogComplete = !Object.prototype.hasOwnProperty.call(recorderQueueSummariesCfg, 'catalogComplete')
        || !!recorderQueueSummariesCfg.catalogComplete;
    const recorderQueueSummaryBatchSize = Math.max(1, Math.min(20, parseInt(recorderQueueSummariesCfg.batchSize, 10) || 20));
    const recorderQueueSummaryInitialBatchSize = Math.max(1, Math.min(
        recorderQueueSummaryBatchSize,
        parseInt(recorderQueueSummariesCfg.initialBatchSize, 10) || 3
    ));
    const recorderQueueSummaryMaxAutoRetries = Math.max(1, Math.min(12, parseInt(recorderQueueSummariesCfg.maxAutoRetries, 10) || 6));
    const recorderQueueSummaryRequestTimeout = Math.max(10000, Math.min(60000, parseInt(recorderQueueSummariesCfg.requestTimeoutMs, 10) || 30000));
    let recorderQueueSummaryRequest = null;
    let recorderQueueSummaryObserver = null;
    let recorderQueueSummaryObserverGeneration = 0;
    let recorderQueueSummaryViewportRaf = 0;
    let recorderQueueSummaryRetryTimer = 0;
    let recorderQueueSummaryInitialBatchComplete = false;
    let recorderQueueSummaryReloadPending = false;
    let recorderQueueSummaryReloadTimer = 0;

    function applySelectionLaunchRequestDeadline(request, timeoutMs) {
        if (!request || typeof request.always !== 'function') {
            return request;
        }

        const parsed = parseInt(timeoutMs, 10);
        const deadlineMs = Number.isFinite(parsed)
            ? Math.max(250, Math.min(120000, parsed))
            : SELECTION_LAUNCH_REQUEST_TIMEOUT_MS;
        let settled = false;
        const timer = window.setTimeout(function () {
            if (settled) {
                return;
            }
            if (typeof request.abort === 'function') {
                try { request.abort('timeout'); } catch (_) { /* no-op */ }
            }
        }, deadlineMs);

        request.always(function () {
            settled = true;
            window.clearTimeout(timer);
        });
        return request;
    }

    function warmupFlashcardVisualizerContext() {
        try {
            const ll = window.LLFlashcards || (window.LLFlashcards = {});
            const viz = ll.AudioVisualizer;
            let p;
            if (viz && typeof viz.warmup === 'function') {
                p = viz.warmup();
            } else if (document.querySelector('template[data-ll-quiz-assets]')) {
                // Mobile browsers need the listening context resumed in the original gesture.
                const Context = window.AudioContext || window.webkitAudioContext;
                if (!Context) return;
                const ctx = ll.pendingVisualizerContext || (ll.pendingVisualizerContext = new Context());
                if (ctx.state !== 'running') p = ctx.resume();
            }
            if (p && typeof p.catch === 'function') {
                p.catch(function () { return false; });
            }
        } catch (_) { /* no-op */ }
    }

    const SUMMARY_COUNT_KEYS = ['mastered', 'studied', 'new', 'starred', 'hard'];
    const CATEGORY_PROGRESS_ANIMATION_DURATION_MS = 1520;
    const CATEGORY_PROGRESS_CENTER_BAND_RATIO = 0.3;
    const CATEGORY_PROGRESS_CENTER_MIN_BAND_PX = 120;
    const CATEGORY_PROGRESS_POST_METRICS_DELAY_MS = 40;
    const PROGRESS_MINI_STICKY_HOLD_AFTER_ANIMATION_MS = 1500;

    const $nextCard = $root.find('[data-ll-wordset-next]');
    const $nextShell = $root.find('[data-ll-wordset-next-shell]');
    const $nextText = $root.find('[data-ll-wordset-next-text]');
    const $nextIcon = $root.find('[data-ll-wordset-next-icon]');
    const $nextPreview = $root.find('[data-ll-wordset-next-preview]');
    const $nextCount = $root.find('[data-ll-wordset-next-count]');
    const $nextRemove = $root.find('[data-ll-wordset-next-remove]');
    const $topModeButtons = $root.find('[data-ll-wordset-start-mode]');
    const $grid = $root.find('[data-ll-wordset-main-grid]').first().length
        ? $root.find('[data-ll-wordset-main-grid]').first()
        : $root.find('.ll-wordset-grid').not('.ll-wordset-grid--content-lessons').first();
    let detachedAddCategoryCards = $();
    let addCategoryRestoreBeforeNode = null;
    const $selectAllButton = $root.find('[data-ll-wordset-select-all]');
    const $mainCategorySearchInput = $root.find('[data-ll-wordset-page-search]');
    const $mainCategorySearchClear = $root.find('[data-ll-wordset-page-search-clear]');
    const $mainCategorySearchLoading = $root.find('[data-ll-wordset-page-search-loading]');
    const $mainCategorySearchEmpty = $root.find('[data-ll-wordset-page-search-empty]');
    const $mainCategorySearchError = $root.find('[data-ll-wordset-page-search-error]');
    const $mainCategorySortRoot = $root.find('[data-ll-wordset-main-sort-root]').first();
    const $mainCategorySortToggle = $root.find('[data-ll-wordset-main-sort-toggle]').first();
    const $mainCategorySortMenu = $root.find('[data-ll-wordset-main-sort-menu]').first();
    const $mainCategorySortOptions = $root.find('[data-ll-wordset-main-sort-option]');
    const $lazyCardsRoot = $root.find('[data-ll-wordset-lazy-root]').first();
    const $lazyCardsButton = $root.find('[data-ll-wordset-load-more]').first();
    const $lazyCardsStatus = $root.find('[data-ll-wordset-load-more-status]').first();
    const $lazyCardsPlaceholders = $root.find('[data-ll-wordset-load-more-placeholders]').first();
    const $lazyCardsSentinel = $root.find('[data-ll-wordset-load-more-sentinel]').first();
    const $recorderQueueSummaryRoot = $root.find('[data-ll-recorder-queue-summary-root]').first();
    const $recorderQueueSummaryGrid = $recorderQueueSummaryRoot.find('[data-ll-recorder-queue-summary-grid]').first();
    const $recorderQueueSummaryStatus = $recorderQueueSummaryRoot.find('[data-ll-recorder-queue-summary-status]').first();
    const $recorderQueueSummaryRetry = $recorderQueueSummaryRoot.find('[data-ll-recorder-queue-summary-retry]').first();
    const $recorderQueueSummaryEmpty = $recorderQueueSummaryRoot.find('[data-ll-recorder-queue-summary-empty]').first();
    const $recorderQueueSummarySentinel = $recorderQueueSummaryRoot.find('[data-ll-recorder-queue-summary-sentinel]').first();
    const $selectionBar = $root.find('[data-ll-wordset-selection-bar]');
    const $selectionText = $root.find('[data-ll-wordset-selection-text]');
    const $selectionNewToggle = $selectionBar.find('[data-ll-wordset-selection-new-only]');
    const $selectionNewWrap = $selectionNewToggle.closest('.ll-wordset-selection-bar__priority-toggle');
    const $selectionPriorityToggle = $root.find('[data-ll-wordset-selection-priority-only]');
    const $selectionPriorityIcon = $root.find('[data-ll-wordset-selection-priority-icon]');
    const $selectionPriorityLabel = $root.find('[data-ll-wordset-selection-priority-label]');
    const $selectionPriorityWrap = $selectionPriorityToggle.closest('.ll-wordset-selection-bar__priority-toggle');
    const $selectionStarredToggle = $root.find('[data-ll-wordset-selection-starred-only]');
    const $selectionStarredIcon = $root.find('[data-ll-wordset-selection-starred-icon]');
    const $selectionStarredLabel = $root.find('[data-ll-wordset-selection-starred-label]');
    const $selectionStarredWrap = $selectionStarredToggle.closest('.ll-wordset-selection-bar__starred-toggle');
    const $selectionHardToggle = $root.find('[data-ll-wordset-selection-hard-only]');
    const $selectionHardIcon = $root.find('[data-ll-wordset-selection-hard-icon]');
    const $selectionHardLabel = $root.find('[data-ll-wordset-selection-hard-label]');
    const $selectionHardWrap = $selectionHardToggle.closest('.ll-wordset-selection-bar__hard-toggle');
    const $miniMastered = $root.find('[data-ll-progress-mini-mastered]');
    const $miniStudied = $root.find('[data-ll-progress-mini-studied]');
    const $miniNew = $root.find('[data-ll-progress-mini-new]');
    const $miniStarred = $root.find('[data-ll-progress-mini-starred]');
    const $miniHard = $root.find('[data-ll-progress-mini-hard]');
    const $miniDue = $root.find('[data-ll-progress-mini-due]');
    const $progressMiniChip = $root.find('[data-ll-wordset-progress-mini-root]').first();
    const $hiddenCount = $root.find('[data-ll-wordset-hidden-count]');
    const $hiddenLink = $root.find('[data-ll-wordset-hidden-link]');
    const $progressRoot = $root.find('[data-ll-wordset-progress-root]');
    const $progressScope = $root.find('[data-ll-wordset-progress-scope]');
    const $progressStatus = $root.find('[data-ll-wordset-progress-status]');
    const $progressRetry = $root.find('[data-ll-wordset-progress-retry]');
    const $progressSummary = $root.find('[data-ll-wordset-progress-summary]');
    const $progressGender = $root.find('[data-ll-wordset-progress-gender]');
    const $progressGenderToggle = $root.find('[data-ll-wordset-progress-gender-toggle]');
    const $progressGenderCards = $root.find('[data-ll-wordset-progress-gender-cards]');
    const $progressGenderOverview = $root.find('[data-ll-wordset-progress-gender-overview]');
    const $progressGenderCategories = $root.find('[data-ll-wordset-progress-gender-categories]');
    const $progressGraph = $root.find('[data-ll-wordset-progress-graph]');
    const $progressMobileLegend = $root.find('[data-ll-wordset-progress-mobile-legend]').first();
    const $progressMobileLegendPos = $root.find('[data-ll-wordset-progress-mobile-legend-pos]').first();
    const $progressMobileLegendPosText = $root.find('[data-ll-wordset-progress-mobile-legend-pos-text]').first();
    const $progressTabButtons = $root.find('[data-ll-wordset-progress-tab]');
    const $progressPanels = $root.find('[data-ll-wordset-progress-panel]');
    const $progressCategoryRows = $root.find('[data-ll-wordset-progress-categories-body]');
    const $progressWordRows = $root.find('[data-ll-wordset-progress-words-body]');
    const $progressWordSearchInput = $root.find('[data-ll-wordset-progress-search]');
    const $progressWordSearchLoading = $root.find('[data-ll-wordset-progress-search-loading]');
    const $progressClearFiltersButton = $root.find('[data-ll-wordset-progress-clear-filters]');
    const $progressSelectionSelect = $root.find('[data-ll-wordset-progress-select-all]');
    const $progressCategorySearchInput = $root.find('[data-ll-wordset-progress-category-search]');
    const $progressCategorySearchLoading = $root.find('[data-ll-wordset-progress-category-search-loading]');
    const $progressWordColumnFilterOptions = $root.find('[data-ll-wordset-progress-column-filter-options]');
    const $progressCategoryFilterOptions = $root.find('[data-ll-wordset-progress-category-filter-options]');
    const $progressSortButtons = $root.find('[data-ll-wordset-progress-sort]');
    const $progressSortHeaders = $root.find('[data-ll-wordset-progress-sort-th]');
    const $progressCategorySortButtons = $root.find('[data-ll-wordset-progress-category-sort]');
    const $progressCategorySortHeaders = $root.find('[data-ll-wordset-progress-category-sort-th]');
    const $progressTableWraps = $root.find('.ll-wordset-progress-table-wrap');
    const $progressWordTableWrap = $root.find('[data-ll-wordset-progress-panel="words"] .ll-wordset-progress-table-wrap').first();
    const $progressSelectionBar = $root.find('[data-ll-wordset-progress-selection-bar]');
    const $progressSelectionCount = $root.find('[data-ll-wordset-progress-selection-count]');
    const $progressSelectionModeButtons = $root.find('[data-ll-wordset-progress-selection-mode]');
    const $progressSelectionLaunchFeedback = $root.find('[data-ll-wordset-progress-launch-feedback]');
    const $progressSelectionLaunchMessage = $root.find('[data-ll-wordset-progress-launch-message]');
    const $progressSelectionLaunchRetry = $root.find('[data-ll-wordset-progress-launch-retry]');
    const $progressSelectionClear = $root.find('[data-ll-wordset-progress-selection-clear]');
    const $progressWordsMore = $root.find('[data-ll-wordset-progress-words-more]');
    const $progressWordsLoaded = $root.find('[data-ll-wordset-progress-words-loaded]');
    const $progressWordsLoadMore = $root.find('[data-ll-wordset-progress-words-load-more]');
    const $settingsQueueList = $root.find('[data-ll-wordset-queue-list]');
    const $settingsQueueEmpty = $root.find('[data-ll-wordset-queue-empty]');
    const PROGRESS_STATUS_SYMBOLS_ONLY_MAX_WIDTH = 860;
    const PROGRESS_POS_ABBREVIATIONS_MAX_WIDTH = 860;
    const PROGRESS_POS_HIDDEN_MAX_WIDTH = 320;
    const WORDSET_THUMB_IMAGE_SELECTOR = [
        '.ll-wordset-preview-item--image img',
        '.ll-wordset-queue-thumb--image img',
        '.ll-wordset-next-thumb--image img',
        '.ll-wordset-progress-word-thumb img',
        '.ll-wordset-progress-category-thumb.is-image img'
    ].join(', ');
    const WORDSET_THUMB_IMAGE_WRAPPER_SELECTOR = [
        '.ll-wordset-preview-item--image',
        '.ll-wordset-queue-thumb--image',
        '.ll-wordset-next-thumb--image',
        '.ll-wordset-progress-word-thumb',
        '.ll-wordset-progress-category-thumb.is-image'
    ].join(', ');

    function getProgressFilterTriggers() {
        return $root.find('[data-ll-wordset-progress-filter-trigger]');
    }

    function getProgressFilterPops() {
        return $root.find('[data-ll-wordset-progress-filter-pop]');
    }
    let wordsetThumbImageObserver = null;

    function getWordsetThumbImageWrapper(img) {
        if (!img || img.nodeType !== 1 || img.tagName !== 'IMG' || !img.closest) { return null; }
        return img.closest(WORDSET_THUMB_IMAGE_WRAPPER_SELECTOR);
    }

    function setWordsetThumbImagePending(img) {
        if (!img || img.nodeType !== 1 || img.tagName !== 'IMG') { return; }
        img.classList.remove('ll-image-loaded');
        img.classList.add('ll-image-load-pending');
        const wrapper = getWordsetThumbImageWrapper(img);
        if (wrapper) {
            wrapper.classList.remove('ll-image-loaded');
            wrapper.classList.add('ll-image-load-pending');
        }
    }

    function markWordsetThumbImageLoaded(img) {
        if (!img || img.nodeType !== 1 || img.tagName !== 'IMG') { return; }
        img.classList.remove('ll-image-load-pending');
        img.classList.add('ll-image-loaded');
        const wrapper = getWordsetThumbImageWrapper(img);
        if (wrapper) {
            wrapper.classList.remove('ll-image-load-pending');
            wrapper.classList.add('ll-image-loaded');
        }
    }

    function bindWordsetThumbImageLoadState(img) {
        if (!img || img.nodeType !== 1 || img.tagName !== 'IMG') { return; }
        if (img.dataset.llImgLoadBound === '1') {
            if (img.complete) {
                markWordsetThumbImageLoaded(img);
            }
            return;
        }
        img.dataset.llImgLoadBound = '1';
        if (img.complete) {
            markWordsetThumbImageLoaded(img);
            return;
        }
        setWordsetThumbImagePending(img);
        const finish = function () {
            markWordsetThumbImageLoaded(img);
        };
        img.addEventListener('load', finish, { once: true });
        img.addEventListener('error', finish, { once: true });
    }

    function scanWordsetThumbImages(rootNode) {
        if (!rootNode || rootNode.nodeType !== 1) { return; }
        if (rootNode.matches && rootNode.matches(WORDSET_THUMB_IMAGE_SELECTOR)) {
            bindWordsetThumbImageLoadState(rootNode);
        }
        if (rootNode.querySelectorAll) {
            rootNode.querySelectorAll(WORDSET_THUMB_IMAGE_SELECTOR).forEach(bindWordsetThumbImageLoadState);
        }
    }

    function initWordsetThumbImageLoadingState() {
        scanWordsetThumbImages($root[0]);
        if (!window.MutationObserver) { return; }
        wordsetThumbImageObserver = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                if (!mutation || !mutation.addedNodes) { return; }
                mutation.addedNodes.forEach(function (node) {
                    if (!node || node.nodeType !== 1) { return; }
                    scanWordsetThumbImages(node);
                });
            });
        });
        wordsetThumbImageObserver.observe($root[0], { childList: true, subtree: true });
    }

    initWordsetThumbImageLoadingState();

    const WORDSET_TEXT_PREVIEW_SELECTOR = [
        '.ll-wordset-next-thumb--text .ll-wordset-next-thumb__text'
    ].join(', ');

    function clampNumber(value, min, max, fallback) {
        const parsed = Number(value);
        if (!Number.isFinite(parsed)) {
            return fallback;
        }
        return Math.max(min, Math.min(max, parsed));
    }

    function getWordsetTextPreviewSlot(textEl) {
        if (!textEl || !textEl.closest) {
            return null;
        }
        return textEl.closest('.ll-wordset-preview-item--text, .ll-wordset-next-thumb--text');
    }

    function getWordsetTextPreviewConfig(textEl) {
        const slotEl = getWordsetTextPreviewSlot(textEl);
        const style = (slotEl && window.getComputedStyle) ? window.getComputedStyle(slotEl) : null;
        const baseFontSize = style ? parseFloat(style.getPropertyValue('--ll-wordset-text-preview-base-font-size')) : NaN;
        const minFontSize = style ? parseFloat(style.getPropertyValue('--ll-wordset-text-preview-min-font-size')) : NaN;
        const lineHeightRatio = style ? parseFloat(style.getPropertyValue('--ll-wordset-text-preview-line-height')) : NaN;
        const maxLines = style ? parseInt(style.getPropertyValue('--ll-wordset-text-preview-max-lines'), 10) : NaN;

        return {
            baseFontSize: clampNumber(baseFontSize, 10, 36, 16),
            minFontSize: clampNumber(minFontSize, 8, 24, 10),
            lineHeightRatio: clampNumber(lineHeightRatio, 1.05, 1.6, 1.14),
            maxLines: Math.max(1, Math.min(3, Number.isFinite(maxLines) ? maxLines : 2))
        };
    }

    function applyWordsetTextPreviewSize(textEl, fontSizePx, lineHeightRatio) {
        if (!textEl) { return; }
        const lineHeightPx = Math.round(fontSizePx * lineHeightRatio * 100) / 100;
        textEl.style.fontSize = String(fontSizePx) + 'px';
        textEl.style.lineHeight = String(lineHeightPx) + 'px';
    }

    function wordsetTextPreviewFits(textEl, maxLines) {
        const slotEl = getWordsetTextPreviewSlot(textEl);
        if (!slotEl) {
            return false;
        }

        const computed = window.getComputedStyle ? window.getComputedStyle(textEl) : null;
        const paddingY = computed
            ? (parseFloat(computed.paddingTop || '0') + parseFloat(computed.paddingBottom || '0'))
            : 0;
        const lineHeight = computed ? parseFloat(computed.lineHeight || '0') : 0;
        const clientWidth = Math.max(0, Math.ceil(textEl.clientWidth || 0));
        const scrollWidth = Math.max(0, Math.ceil(textEl.scrollWidth || 0));
        const contentHeight = Math.max(0, Math.ceil((textEl.scrollHeight || 0) - paddingY));
        const slotHeight = Math.max(0, Math.ceil(slotEl.clientHeight || 0));
        const maxContentHeight = Math.max(0, Math.ceil(lineHeight * maxLines) + 1);

        if (clientWidth <= 0 || lineHeight <= 0 || slotHeight <= 0) {
            return false;
        }

        return scrollWidth <= clientWidth + 1
            && contentHeight <= maxContentHeight
            && Math.ceil(textEl.scrollHeight || 0) <= slotHeight + 1;
    }

    function refitWordsetTextPreview(textEl) {
        const slotEl = getWordsetTextPreviewSlot(textEl);
        if (!slotEl || !textEl) {
            return;
        }

        const textValue = String(textEl.textContent || '').trim();
        if (!textValue) {
            return;
        }

        const cfg = getWordsetTextPreviewConfig(textEl);
        const availableWidth = Math.max(0, Math.floor(slotEl.clientWidth || 0));
        const availableHeight = Math.max(0, Math.floor(slotEl.clientHeight || 0));
        if (availableWidth < 40 || availableHeight < 18) {
            return;
        }

        textEl.style.whiteSpace = 'normal';
        textEl.style.wordBreak = 'normal';
        textEl.style.overflowWrap = 'normal';
        textEl.style.hyphens = 'none';

        let fontSize = cfg.baseFontSize;
        applyWordsetTextPreviewSize(textEl, fontSize, cfg.lineHeightRatio);

        if (wordsetTextPreviewFits(textEl, cfg.maxLines)) {
            return;
        }

        while (fontSize > cfg.minFontSize) {
            fontSize = Math.max(cfg.minFontSize, Math.round((fontSize - 0.25) * 100) / 100);
            applyWordsetTextPreviewSize(textEl, fontSize, cfg.lineHeightRatio);
            if (wordsetTextPreviewFits(textEl, cfg.maxLines) || fontSize === cfg.minFontSize) {
                break;
            }
        }
    }

    function refitWordsetTextPreviews(rootNode) {
        const scope = (rootNode && rootNode.nodeType === 1) ? rootNode : document;
        const elements = [];
        if (scope.matches && scope.matches(WORDSET_TEXT_PREVIEW_SELECTOR)) {
            elements.push(scope);
        }
        if (scope.querySelectorAll) {
            scope.querySelectorAll(WORDSET_TEXT_PREVIEW_SELECTOR).forEach(function (node) {
                elements.push(node);
            });
        }
        elements.forEach(refitWordsetTextPreview);
    }

    function scheduleWordsetTextPreviewRefit(delayMs, rootNode) {
        clearTimeout(wordsetTextPreviewFitTimer);
        wordsetTextPreviewFitTimer = window.setTimeout(function () {
            wordsetTextPreviewFitTimer = null;
            refitWordsetTextPreviews(rootNode || $root[0]);
        }, Math.max(0, parseInt(delayMs, 10) || 0));
    }

    function rebuildCategoryOrderLookup() {
        const nextLookup = {};
        categories.forEach(function (category, index) {
            const categoryId = parseInt(category && category.id, 10) || 0;
            if (!categoryId || Object.prototype.hasOwnProperty.call(nextLookup, categoryId)) {
                return;
            }
            nextLookup[categoryId] = index;
        });
        categoryOrderLookup = nextLookup;
    }

    function normalizeMainCategorySort(value) {
        const key = String(value || '').trim().toLowerCase();
        if (
            key === 'alpha-asc'
            || key === 'alpha-desc'
            || key === 'progress-desc'
            || key === 'progress-asc'
            || key === 'recent-desc'
            || key === 'recent-asc'
        ) {
            return key;
        }
        return 'default';
    }

    function mainCategorySortRequiresMetrics(sortKey) {
        const key = normalizeMainCategorySort(sortKey);
        return key === 'progress-desc'
            || key === 'progress-asc'
            || key === 'recent-desc'
            || key === 'recent-asc';
    }

    function getMainCategorySortStorageKey() {
        return 'llToolsWordsetMainSort:' + String(wordsetId || wordsetSlug || '0');
    }

    function getMainCategorySortCookieKey() {
        return String(mainCategorySortCookieName || '').trim();
    }

    function getMainCategorySortStorage() {
        try {
            return window.localStorage || null;
        } catch (_) {
            return null;
        }
    }

    function readMainCategorySortStorageValue() {
        const storage = getMainCategorySortStorage();
        if (!storage || typeof storage.getItem !== 'function') {
            return '';
        }
        try {
            const value = storage.getItem(getMainCategorySortStorageKey());
            return (typeof value === 'string') ? value : '';
        } catch (_) {
            return '';
        }
    }

    function readMainCategorySortCookieValue() {
        const cookieKey = getMainCategorySortCookieKey();
        if (!cookieKey || typeof document === 'undefined') {
            return '';
        }

        let rawCookie = '';
        try {
            rawCookie = String(document.cookie || '');
        } catch (_) {
            return '';
        }
        if (!rawCookie) {
            return '';
        }

        const entries = rawCookie.split(';');
        for (let index = 0; index < entries.length; index += 1) {
            const entry = String(entries[index] || '').trim();
            if (!entry) {
                continue;
            }

            const separatorIndex = entry.indexOf('=');
            const key = separatorIndex >= 0 ? entry.slice(0, separatorIndex).trim() : entry;
            if (key !== cookieKey) {
                continue;
            }

            const value = separatorIndex >= 0 ? entry.slice(separatorIndex + 1) : '';
            try {
                return decodeURIComponent(String(value || ''));
            } catch (_) {
                return String(value || '');
            }
        }

        return '';
    }

    function readMainCategorySortPreference() {
        const storageValue = readMainCategorySortStorageValue();
        if (storageValue !== '') {
            return normalizeMainCategorySort(storageValue);
        }

        const cookieValue = readMainCategorySortCookieValue();
        if (cookieValue !== '') {
            return normalizeMainCategorySort(cookieValue);
        }

        return normalizeMainCategorySort(initialMainCategorySort);
    }

    function writeMainCategorySortPreference(sortKey) {
        const normalizedSort = normalizeMainCategorySort(sortKey);
        const storage = getMainCategorySortStorage();
        if (!storage || typeof storage.setItem !== 'function') {
            // Continue and still try cookie persistence below.
        } else {
            try {
                storage.setItem(getMainCategorySortStorageKey(), normalizedSort);
            } catch (_) { /* no-op */ }
        }

        const cookieKey = getMainCategorySortCookieKey();
        if (!cookieKey || typeof document === 'undefined') {
            return;
        }

        try {
            document.cookie = cookieKey + '=' + encodeURIComponent(normalizedSort)
                + '; path=/; max-age=31536000; samesite=lax';
        } catch (_) { /* no-op */ }
    }

    function mainCategorySortLabel(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        return String(cat.name || cat.translation || '').trim();
    }

    function mainCategoryDefaultOrder(category) {
        return Math.max(0, parseInt(category && category.default_order, 10) || 0);
    }

    function mainCategoryPublicOrder(category) {
        return categoryIsPublic(category) ? 0 : 1;
    }

    function mainCategoryProgressValues(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        const totalWords = Math.max(0, parseInt(cat.count, 10) || 0);
        const masteredWords = Math.max(0, parseInt(cat.mastered_words, 10) || 0);
        const studiedTotal = Math.max(masteredWords, parseInt(cat.studied_words, 10) || 0);
        const studiedWords = Math.max(0, studiedTotal - masteredWords);
        const newWords = Math.max(0, parseInt(cat.new_words, 10) || Math.max(0, totalWords - studiedTotal));
        const progressScore = totalWords > 0
            ? (((masteredWords * 2) + studiedWords) / (totalWords * 2))
            : 0;

        return {
            totalWords: totalWords,
            masteredWords: masteredWords,
            studiedTotal: studiedTotal,
            studiedWords: studiedWords,
            newWords: newWords,
            progressScore: progressScore
        };
    }

    function mainCategoryLastSeenTimestamp(category) {
        const parsed = parseMysqlUtcDate(category && category.last_seen_at);
        return parsed ? parsed.getTime() : 0;
    }

    function compareMainCategories(leftCategory, rightCategory) {
        const left = (leftCategory && typeof leftCategory === 'object') ? leftCategory : {};
        const right = (rightCategory && typeof rightCategory === 'object') ? rightCategory : {};
        const currentSort = normalizeMainCategorySort(mainCategorySort);
        const compareDefault = function () {
            return mainCategoryDefaultOrder(left) - mainCategoryDefaultOrder(right);
        };
        const publicCompare = mainCategoryPublicOrder(left) - mainCategoryPublicOrder(right);
        if (publicCompare !== 0) {
            return publicCompare;
        }

        const currentNeedsMetrics = mainCategorySortRequiresMetrics(currentSort);
        if (currentNeedsMetrics && !mainCategoryMetricsReady) {
            return compareDefault();
        }

        if (currentSort === 'alpha-asc' || currentSort === 'alpha-desc') {
            const labelCompare = localeTextCompare(mainCategorySortLabel(left), mainCategorySortLabel(right), {
                usage: 'sort',
                sensitivity: 'base'
            });
            if (labelCompare !== 0) {
                return currentSort === 'alpha-desc' ? -labelCompare : labelCompare;
            }
            return compareDefault();
        }

        if (currentSort === 'progress-desc' || currentSort === 'progress-asc') {
            const leftProgress = mainCategoryProgressValues(left);
            const rightProgress = mainCategoryProgressValues(right);
            if (leftProgress.progressScore !== rightProgress.progressScore) {
                return currentSort === 'progress-asc'
                    ? (leftProgress.progressScore - rightProgress.progressScore)
                    : (rightProgress.progressScore - leftProgress.progressScore);
            }
            if (leftProgress.masteredWords !== rightProgress.masteredWords) {
                return currentSort === 'progress-asc'
                    ? (leftProgress.masteredWords - rightProgress.masteredWords)
                    : (rightProgress.masteredWords - leftProgress.masteredWords);
            }
            if (leftProgress.studiedTotal !== rightProgress.studiedTotal) {
                return currentSort === 'progress-asc'
                    ? (leftProgress.studiedTotal - rightProgress.studiedTotal)
                    : (rightProgress.studiedTotal - leftProgress.studiedTotal);
            }
            if (leftProgress.newWords !== rightProgress.newWords) {
                return currentSort === 'progress-asc'
                    ? (leftProgress.newWords - rightProgress.newWords)
                    : (rightProgress.newWords - leftProgress.newWords);
            }
            const recentCompare = mainCategoryLastSeenTimestamp(right) - mainCategoryLastSeenTimestamp(left);
            if (recentCompare !== 0) {
                return currentSort === 'progress-asc' ? -recentCompare : recentCompare;
            }
            const labelCompare = localeTextCompare(mainCategorySortLabel(left), mainCategorySortLabel(right), {
                usage: 'sort',
                sensitivity: 'base'
            });
            if (labelCompare !== 0) {
                return labelCompare;
            }
            return compareDefault();
        }

        if (currentSort === 'recent-desc' || currentSort === 'recent-asc') {
            const leftSeen = mainCategoryLastSeenTimestamp(left);
            const rightSeen = mainCategoryLastSeenTimestamp(right);
            if (leftSeen !== rightSeen) {
                return currentSort === 'recent-asc'
                    ? (leftSeen - rightSeen)
                    : (rightSeen - leftSeen);
            }
            const leftProgress = mainCategoryProgressValues(left);
            const rightProgress = mainCategoryProgressValues(right);
            if (leftProgress.progressScore !== rightProgress.progressScore) {
                return currentSort === 'recent-asc'
                    ? (leftProgress.progressScore - rightProgress.progressScore)
                    : (rightProgress.progressScore - leftProgress.progressScore);
            }
            const labelCompare = localeTextCompare(mainCategorySortLabel(left), mainCategorySortLabel(right), {
                usage: 'sort',
                sensitivity: 'base'
            });
            if (labelCompare !== 0) {
                return labelCompare;
            }
            return compareDefault();
        }

        return compareDefault();
    }

    function sortMainCategoriesInMemory() {
        categories = categories.slice().sort(compareMainCategories);
        rebuildCategoryOrderLookup();
    }

    function isInlineSortedMainCategoryPlaceholderElement(node) {
        return !!(
            node
            && node.nodeType === 1
            && node.hasAttribute
            && node.hasAttribute('data-ll-wordset-inline-placeholder')
        );
    }

    function shouldUseInlineSortedMainCategoryPlaceholders() {
        const currentSort = normalizeMainCategorySort(mainCategorySort);
        if (currentSort === 'default' || isMainCategorySearchActive() || (curriculum && curriculum.isScoped()) || !hasPendingLazyCards()) {
            return false;
        }
        if (mainCategorySortRequiresMetrics(currentSort) && !mainCategoryMetricsReady) {
            return false;
        }
        return true;
    }

    function buildLazyCategoryCardPlaceholderMarkup(category, options) {
        const cat = (category && typeof category === 'object') ? category : {};
        const categoryId = parseInt(cat.id, 10) || 0;
        const opts = (options && typeof options === 'object') ? options : {};
        const inline = !!opts.inline;
        if (inline && !categoryId) {
            return '';
        }
        const catName = categoryDisplayLabel(cat);
        const previewAspectRatio = wordsetCategoryPreviewAspect(cat);
        const previewStyle = previewAspectRatio
            ? ' style="--ll-wordset-preview-aspect: ' + escapeHtml(previewAspectRatio) + ';"'
            : '';
        const previewClass = (cat.has_images || cat.preview_requires_images) ? 'has-images' : 'has-text';
        const titleMarkup = catName
            ? '<span class="ll-wordset-card__heading" aria-label="' + escapeHtml(catName) + '"><h2 class="ll-wordset-card__title">' + escapeHtml(catName) + '</h2></span>'
            : '<span class="ll-wordset-card__title-skeleton ll-wordset-card__skeleton-line" aria-hidden="true"></span>';
        const shellIdAttr = categoryId
            ? (inline
                ? ' data-cat-id="' + categoryId + '"'
                : ' data-ll-wordset-lazy-shell-id="' + categoryId + '"')
            : '';

        return ''
            + '<article class="ll-wordset-card ll-wordset-card--lazy-placeholder' + (inline ? ' ll-wordset-card--inline-sort-placeholder' : ' ll-wordset-card--lazy-category-shell') + '" role="listitem"'
            + shellIdAttr
            + ' data-word-count="' + Math.max(0, parseInt(cat.count, 10) || 0) + '"'
            + (inline ? ' data-ll-wordset-inline-placeholder="true"' : ' data-ll-wordset-lazy-shell-type="category"')
            + (inline ? '' : ' data-ll-wordset-load-more-placeholder="true"')
            + ' aria-hidden="true">'
            + '  <div class="ll-wordset-card__top">'
            + '    <span class="ll-wordset-card__select-box" aria-hidden="true"></span>'
            + '    ' + titleMarkup
            + '    <span class="ll-wordset-card__hide-spacer ll-wordset-card__skeleton-block ll-wordset-card__skeleton-block--icon" aria-hidden="true"></span>'
            + '  </div>'
            + '  <div class="ll-wordset-card__preview ll-wordset-card__preview--lazy-placeholder ' + previewClass + '"' + previewStyle + ' aria-hidden="true">'
            + buildWordsetCategoryPreviewLoadingSlotsMarkup(cat, getWordsetCategoryPreviewSlotCount(cat))
            + '  </div>'
            + buildWordsetCardProgressPlaceholderMarkup()
            + '  <div class="ll-wordset-card__quiz-actions" aria-hidden="true">'
            + buildWordsetCategoryLoadingQuizActionsMarkup(cat)
            + '  </div>'
            + '</article>';
    }

    function buildInlineSortedMainCategoryPlaceholderMarkup(category) {
        return buildLazyCategoryCardPlaceholderMarkup(category, { inline: true });
    }

    function createInlineSortedMainCategoryPlaceholderElement(category) {
        const markup = buildInlineSortedMainCategoryPlaceholderMarkup(category);
        if (!markup) {
            return null;
        }
        const parsedNodes = $.parseHTML(String(markup), document, true) || [];
        for (let index = 0; index < parsedNodes.length; index += 1) {
            const node = parsedNodes[index];
            if (node && node.nodeType === 1 && node.hasAttribute('data-ll-wordset-inline-placeholder')) {
                return node;
            }
        }
        return null;
    }

    function getMainCategoryCardSlotByCategoryId(categoryId) {
        const id = parseInt(categoryId, 10) || 0;
        if (!id) {
            return $();
        }
        return $root.find('.ll-wordset-card[data-cat-id="' + id + '"]').first();
    }

    function reorderMainCategoryGridCards() {
        if (!$grid.length || !$grid[0]) {
            return;
        }

        const gridEl = $grid[0];
        const childElements = $grid.children().toArray();
        const useInlinePlaceholders = shouldUseInlineSortedMainCategoryPlaceholders();
        if (!childElements.length && !useInlinePlaceholders) {
            return;
        }

        const existingCategoryNodes = {};
        const existingPlaceholderNodes = {};
        childElements.forEach(function (child) {
            if (!child || child.nodeType !== 1) {
                return;
            }
            const categoryId = parseInt(child.getAttribute('data-cat-id') || '0', 10) || 0;
            if (!categoryId) {
                return;
            }
            if (isInlineSortedMainCategoryPlaceholderElement(child)) {
                if (!existingPlaceholderNodes[categoryId]) {
                    existingPlaceholderNodes[categoryId] = child;
                }
                return;
            }
            existingCategoryNodes[categoryId] = child;
        });

        const sortedCategoryNodes = categories.reduce(function (nodes, category) {
            const categoryId = parseInt(category && category.id, 10) || 0;
            if (!categoryId || isCategoryHidden(categoryId)) {
                return nodes;
            }

            if (existingCategoryNodes[categoryId]) {
                nodes.push(existingCategoryNodes[categoryId]);
                return nodes;
            }

            if (!useInlinePlaceholders) {
                return nodes;
            }

            const placeholderNode = existingPlaceholderNodes[categoryId] || createInlineSortedMainCategoryPlaceholderElement(category);
            if (placeholderNode) {
                nodes.push(placeholderNode);
            }
            return nodes;
        }, []);

        if (!sortedCategoryNodes.length) {
            if (childElements.length) {
                childElements.forEach(function (child) {
                    if (isInlineSortedMainCategoryPlaceholderElement(child) && child.parentNode === gridEl) {
                        child.parentNode.removeChild(child);
                    }
                });
            }
            return;
        }

        const baseChildElements = childElements.filter(function (child) {
            return useInlinePlaceholders || !isInlineSortedMainCategoryPlaceholderElement(child);
        });
        let nextCategoryIndex = 0;
        const orderedChildren = baseChildElements.reduce(function (nodes, child) {
            if (!child || child.nodeType !== 1) {
                nodes.push(child);
                return nodes;
            }

            const categoryId = parseInt(child.getAttribute('data-cat-id') || '0', 10) || 0;
            if (!categoryId) {
                nodes.push(child);
                return nodes;
            }

            const replacement = sortedCategoryNodes[nextCategoryIndex] || child;
            nextCategoryIndex += 1;
            nodes.push(replacement);
            return nodes;
        }, []);

        while (nextCategoryIndex < sortedCategoryNodes.length) {
            orderedChildren.push(sortedCategoryNodes[nextCategoryIndex]);
            nextCategoryIndex += 1;
        }

        const keepNodes = new Set(orderedChildren.filter(Boolean));
        childElements.forEach(function (child) {
            if (!child || child.parentNode !== gridEl || keepNodes.has(child)) {
                return;
            }
            child.parentNode.removeChild(child);
        });

        const fragment = document.createDocumentFragment();
        orderedChildren.forEach(function (child) {
            if (child) {
                fragment.appendChild(child);
            }
        });
        gridEl.appendChild(fragment);
        scheduleSelectAllAlignment();
    }

    function closeMainCategorySortMenu() {
        mainCategorySortMenuOpen = false;
        syncMainCategorySortUi();
    }

    function openMainCategorySortMenu() {
        if (!$mainCategorySortRoot.length) {
            return;
        }
        mainCategorySortMenuOpen = true;
        syncMainCategorySortUi();
    }

    function syncMainCategorySortUi() {
        if (!$mainCategorySortRoot.length) {
            return;
        }

        const currentSort = normalizeMainCategorySort(mainCategorySort);
        const waitingForMetrics = mainCategorySortRequiresMetrics(currentSort) && isLoggedIn
            && !mainCategoryMetricsReady && summaryMetricsLoading;
        const busy = waitingForMetrics || mainCategorySortLoading;
        $mainCategorySortRoot
            .toggleClass('is-open', mainCategorySortMenuOpen)
            .toggleClass('has-custom-sort', currentSort !== 'default')
            .toggleClass('is-pending-metrics', waitingForMetrics)
            .toggleClass('is-loading', mainCategorySortLoading);

        if ($mainCategorySortToggle.length) {
            $mainCategorySortToggle.attr('aria-expanded', mainCategorySortMenuOpen ? 'true' : 'false');
            if (busy) {
                $mainCategorySortToggle.attr('aria-busy', 'true');
            } else {
                $mainCategorySortToggle.removeAttr('aria-busy');
            }
        }

        if ($mainCategorySortMenu.length) {
            $mainCategorySortMenu.prop('hidden', !mainCategorySortMenuOpen);
        }

        if ($mainCategorySortOptions.length) {
            $mainCategorySortOptions.each(function () {
                const $option = $(this);
                const optionSort = normalizeMainCategorySort($option.attr('data-ll-wordset-main-sort-option') || '');
                const isActive = optionSort === currentSort;
                $option
                    .toggleClass('is-active', isActive)
                    .attr('aria-checked', isActive ? 'true' : 'false');
            });
        }
    }

    function refreshMainCategoryOrdering(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const shouldEnsureAllLoaded = !!opts.ensureAllLoaded && hasPendingLazyCards() && !(curriculum && curriculum.isScoped());
        const renderOrdering = function () {
            sortMainCategoriesInMemory();
            renderMainCategorySearch();
        };

        if (!shouldEnsureAllLoaded) {
            renderOrdering();
            return $.Deferred().resolve({
                ensuredAllLoaded: false
            }).promise();
        }

        const requestToken = ++mainCategorySortRequestToken;
        mainCategorySortLoading = true;
        syncMainCategorySortUi();

        return ensureAllMainCardsLoaded()
            .done(function () {
                if (requestToken !== mainCategorySortRequestToken) {
                    return;
                }
                renderOrdering();
            })
            .fail(function () {
                if (requestToken !== mainCategorySortRequestToken) {
                    return;
                }
                renderOrdering();
            })
            .always(function () {
                if (requestToken !== mainCategorySortRequestToken) {
                    return;
                }
                mainCategorySortLoading = false;
                syncMainCategorySortUi();
            });
    }

    function setMainCategorySort(sortKey, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const nextSort = normalizeMainCategorySort(sortKey);
        const changed = nextSort !== mainCategorySort;
        mainCategorySort = nextSort;
        if (changed) {
            inlineSortedPlaceholderScrollMode = false;
        }

        if (opts.persist !== false) {
            writeMainCategorySortPreference(mainCategorySort);
        }

        // A previous request may have timed out before the first metrics arrived.
        if (isLoggedIn && mainCategorySortRequiresMetrics(nextSort) && !mainCategoryMetricsReady && !summaryMetricsLoading) {
            refreshSummaryCounts({animate: false, syncAllCategoryProgressImmediately: true});
        }
        syncMainCategorySortUi();
        if (opts.closeMenu !== false) {
            closeMainCategorySortMenu();
        }

        if (opts.skipRender !== true) {
            return refreshMainCategoryOrdering({
                ensureAllLoaded: !!opts.ensureAllLoaded
            });
        }

        return $.Deferred().resolve({
            changed: changed,
            skipped: true
        }).promise();
    }

    function applyMainCategoryMetricsFromAnalytics(analyticsPayload) {
        const analyticsData = (analyticsPayload && typeof analyticsPayload === 'object') ? analyticsPayload : {};
        if (!Array.isArray(analyticsData.categories)) {
            return false;
        }

        const wasReady = !!mainCategoryMetricsReady;
        const metricsById = {};
        analyticsData.categories.forEach(function (row) {
            const source = (row && typeof row === 'object') ? row : {};
            const categoryId = parseInt(source.id, 10) || 0;
            if (!categoryId) {
                return;
            }
            metricsById[categoryId] = {
                mastered_words: Math.max(0, parseInt(source.mastered_words, 10) || 0),
                studied_words: Math.max(0, parseInt(source.studied_words, 10) || 0),
                new_words: Math.max(0, parseInt(source.new_words, 10) || 0),
                last_seen_at: String(source.last_seen_at || '')
            };
        });

        let changed = false;
        categories = categories.map(function (category) {
            const cat = (category && typeof category === 'object') ? category : {};
            const categoryId = parseInt(cat.id, 10) || 0;
            if (!categoryId) {
                return cat;
            }

            const fallbackCount = Math.max(0, parseInt(cat.count, 10) || 0);
            const nextMetrics = metricsById[categoryId] || {
                mastered_words: 0,
                studied_words: 0,
                new_words: fallbackCount,
                last_seen_at: ''
            };

            if (
                parseInt(cat.mastered_words, 10) !== nextMetrics.mastered_words
                || parseInt(cat.studied_words, 10) !== nextMetrics.studied_words
                || parseInt(cat.new_words, 10) !== nextMetrics.new_words
                || String(cat.last_seen_at || '') !== nextMetrics.last_seen_at
            ) {
                changed = true;
            }

            return Object.assign({}, cat, nextMetrics);
        });

        mainCategoryMetricsReady = !!isLoggedIn;
        $root.find('[data-ll-level-preview-category]').each(function () {
            const cat = getCategoryById(Number(this.dataset.llLevelPreviewCategory));
            if (!cat) return;
            const values = buildWordsetCardProgressPercentsFromAnalyticsRow(Object.assign({word_count:cat.count}, cat));
            const $card = $(this);
            setWordsetCardProgressPercents($card, values, {animate:false});
            setWordsetCardProgressResolvedState($card, true);
        });
        syncMainCategorySortUi();

        return changed || !wasReady;
    }

    function normalizeCategoryCardReferenceUrl(value) {
        const url = String(value || '').trim();
        if (!url || url.length > 2048 || /[\u0000-\u001F\u007F\\]/.test(url)) {
            return '';
        }

        try {
            if (url.charAt(0) === '/') {
                if (url.indexOf('//') === 0) {
                    return '';
                }
                return url;
            }

            const absolute = new URL(url);
            return (absolute.protocol === 'http:' || absolute.protocol === 'https:') ? url : '';
        } catch (error) {
            return '';
        }
    }

    function normalizeCategories(raw) {
        return (Array.isArray(raw) ? raw : []).map(function (cat, index) {
            const id = parseInt(cat && cat.id, 10) || 0;
            if (!id) { return null; }
            return {
                id: id,
                default_order: Math.max(0, parseInt(cat && cat.default_order, 10) || index),
                slug: String((cat && cat.slug) || ''),
                name: String((cat && cat.name) || ''),
                translation: String((cat && cat.translation) || (cat && cat.name) || ''),
                aspect_bucket: String((cat && cat.aspect_bucket) || 'no-image') || 'no-image',
                count: Math.max(0, parseInt(cat && cat.count, 10) || 0),
                url: String((cat && cat.url) || ''),
                card_reference_url: normalizeCategoryCardReferenceUrl(cat && cat.card_reference_url),
                card_reference_label: String((cat && cat.card_reference_label) || ''),
                lesson_activities: Array.isArray(cat?.lesson_activities) ? cat.lesson_activities : [],
                mode: String((cat && cat.mode) || 'image'),
                prompt_type: String((cat && cat.prompt_type) || 'audio'),
                option_type: String((cat && cat.option_type) || 'image'),
                question_limit: Math.max(0, parseInt(cat && cat.question_limit, 10) || 0),
                learning_prompt_type: String((cat && cat.learning_prompt_type) || ''),
                learning_option_type: String((cat && cat.learning_option_type) || ''),
                learning_supported: cat && Object.prototype.hasOwnProperty.call(cat, 'learning_supported')
                    ? normalizeBooleanFlag(cat.learning_supported)
                    : true,
                self_check_supported: cat && Object.prototype.hasOwnProperty.call(cat, 'self_check_supported')
                    ? normalizeBooleanFlag(cat.self_check_supported)
                    : true,
                listening_supported: normalizeBooleanFlag(cat && cat.listening_supported),
                sign_language_mode: normalizeBooleanFlag(cat && cat.sign_language_mode),
                gender_supported: normalizeBooleanFlag(cat && cat.gender_supported),
                is_public: cat && Object.prototype.hasOwnProperty.call(cat, 'is_public')
                    ? normalizeBooleanFlag(cat.is_public)
                    : true,
                public_note: String((cat && cat.public_note) || ''),
                public_note_label: String((cat && cat.public_note_label) || ''),
                hidden: normalizeBooleanFlag(cat && cat.hidden),
                has_images: normalizeBooleanFlag(cat && cat.has_images),
                search_text: String((cat && cat.search_text) || ''),
                mastered_words: Math.max(0, parseInt(cat && cat.mastered_words, 10) || 0),
                studied_words: Math.max(0, parseInt(cat && cat.studied_words, 10) || 0),
                new_words: cat && Object.prototype.hasOwnProperty.call(cat, 'new_words')
                    ? Math.max(0, parseInt(cat.new_words, 10) || 0)
                    : Math.max(0, parseInt(cat && cat.count, 10) || 0),
                last_seen_at: String((cat && cat.last_seen_at) || ''),
                wordset_id: parseInt(cat && cat.wordset_id, 10) || wordsetId,
                can_manage_inactive: normalizeBooleanFlag(cat && cat.can_manage_inactive),
                can_hide: normalizeBooleanFlag(cat && cat.can_hide),
                can_delete: normalizeBooleanFlag(cat && cat.can_delete),
                can_preview: normalizeBooleanFlag(cat && cat.can_preview),
                delete_reason: String((cat && cat.delete_reason) || ''),
                deletion_status: String((cat && cat.deletion_status) || ''),
                deletion_progress: (cat && cat.deletion_progress && typeof cat.deletion_progress === 'object')
                    ? {
                        processed: Math.max(0, parseInt(cat.deletion_progress.processed, 10) || 0),
                        total: Math.max(0, parseInt(cat.deletion_progress.total, 10) || 0),
                        percent: Math.max(0, Math.min(100, parseInt(cat.deletion_progress.percent, 10) || 0))
                    }
                    : { processed: 0, total: 0, percent: 0 },
                deletion_message: String((cat && cat.deletion_message) || ''),
                inactive_action_nonce: String((cat && cat.inactive_action_nonce) || ''),
                inactive_action_url: String((cat && cat.inactive_action_url) || ''),
                inactive_preview_url: String((cat && cat.inactive_preview_url) || ''),
                inactive_link_allowed: normalizeBooleanFlag(cat && cat.inactive_link_allowed),
                is_virtual_category: normalizeBooleanFlag(cat && cat.is_virtual_category),
                virtual_category_type: String((cat && cat.virtual_category_type) || ''),
                preview_deferred: normalizeBooleanFlag(cat && cat.preview_deferred),
                preview_limit: Math.max(1, parseInt(cat && cat.preview_limit, 10) || 2),
                preview_requires_images: normalizeBooleanFlag(cat && cat.preview_requires_images),
                preview_aspect_ratio: String((cat && cat.preview_aspect_ratio) || ''),
                preview: normalizeCategoryPreview(cat && cat.preview)
            };
        }).filter(Boolean);
    }

    function normalizeLazyCardShells(raw) {
        return (Array.isArray(raw) ? raw : []).map(function (entry) {
            const source = (entry && typeof entry === 'object') ? entry : {};
            const type = String(source.type || 'category').toLowerCase() === 'content' ? 'content' : 'category';
            if (type === 'content') {
                return {
                    type: 'content',
                    id: Math.max(0, parseInt(source.id, 10) || 0),
                    title: String(source.title || ''),
                    excerpt: String(source.excerpt || ''),
                    media_type: String(source.media_type || 'audio'),
                    media_label: String(source.media_label || ''),
                    category_count: Math.max(0, parseInt(source.category_count, 10) || 0)
                };
            }

            // Category shells are ordered references into the complete category
            // registry. Expanding absent fields into defaults here would
            // overwrite the real registry values when the shell is merged.
            return {
                type: 'category',
                id: Math.max(0, parseInt(source.id, 10) || 0)
            };
        });
    }

    function normalizeCategoryPreview(raw) {
        return (Array.isArray(raw) ? raw : []).slice(0, 4).map(function (item) {
            const source = (item && typeof item === 'object') ? item : {};
            const type = String(source.type || '').toLowerCase() === 'image' ? 'image' : 'text';
            if (type === 'image') {
                return {
                    type: 'image',
                    url: String(source.url || ''),
                    alt: String(source.alt || ''),
                    ratio: String(source.ratio || ''),
                    width: Math.max(0, parseInt(source.width, 10) || 0),
                    height: Math.max(0, parseInt(source.height, 10) || 0)
                };
            }
            return {
                type: 'text',
                label: String(source.label || '')
            };
        });
    }

    function normalizeGoals(raw) {
        const source = (raw && typeof raw === 'object') ? raw : {};
        const priorityFocus = normalizePriorityFocus(
            Object.prototype.hasOwnProperty.call(source, 'priority_focus')
                ? source.priority_focus
                : (
                    source.prioritize_new_words ? 'new'
                        : (source.prioritize_studied_words ? 'studied'
                            : (source.prioritize_learned_words ? 'learned'
                                : (source.prefer_starred_words ? 'starred'
                                    : (source.prefer_hard_words ? 'hard' : ''))))
                )
        );
        return {
            enabled_modes: uniqueModeList(source.enabled_modes || ['learning', 'practice', 'listening', 'gender', 'self-check']),
            ignored_category_ids: uniqueIntList(source.ignored_category_ids || []),
            preferred_wordset_ids: uniqueIntList(source.preferred_wordset_ids || []),
            placement_known_category_ids: uniqueIntList(source.placement_known_category_ids || []),
            daily_new_word_target: Math.max(0, Math.min(12, parseInt(source.daily_new_word_target, 10) || 0)),
            priority_focus: priorityFocus,
            prioritize_new_words: priorityFocus === 'new',
            prioritize_studied_words: priorityFocus === 'studied',
            prioritize_learned_words: priorityFocus === 'learned',
            prefer_starred_words: priorityFocus === 'starred',
            prefer_hard_words: priorityFocus === 'hard'
        };
    }

    function normalizePriorityFocus(value) {
        const key = String(value || '').trim().toLowerCase();
        if (key === 'starred' && !allowStars) { return ''; }
        if (key === 'new' || key === 'studied' || key === 'learned' || key === 'starred' || key === 'hard') {
            return key;
        }
        return '';
    }

    function normalizeState(raw) {
        const source = (raw && typeof raw === 'object') ? raw : {};
        return {
            wordset_id: parseInt(source.wordset_id, 10) || wordsetId,
            category_ids: uniqueIntList(source.category_ids || []),
            starred_word_ids: uniqueIntList(source.starred_word_ids || []),
            star_mode: normalizeStarMode(source.star_mode || source.starMode || 'normal'),
            fast_transitions: !!source.fast_transitions
        };
    }

    function normalizeSummaryCounts(raw) {
        const source = (raw && typeof raw === 'object') ? raw : {};
        return {
            mastered: Math.max(0, parseInt(source.mastered, 10) || 0),
            studied: Math.max(0, parseInt(source.studied, 10) || 0),
            new: Math.max(0, parseInt(source.new, 10) || 0),
            starred: Math.max(0, parseInt(source.starred, 10) || 0),
            hard: Math.max(0, parseInt(source.hard, 10) || 0)
        };
    }

    function normalizeProgressWordPagination(raw, loadedWordCount) {
        const source = (raw && typeof raw === 'object') ? raw : {};
        const loadedCount = Math.max(0, parseInt(loadedWordCount, 10) || 0);
        const total = Math.max(0, parseInt(source.total, 10) || loadedCount);
        const offset = Math.max(0, parseInt(source.offset, 10) || 0);
        const limit = Math.max(0, parseInt(source.limit, 10) || 0);
        const loaded = Math.max(loadedCount, Math.max(0, parseInt(source.loaded, 10) || loadedCount));
        const hasMore = normalizeBooleanFlag(source.has_more || source.hasMore);
        const rawNext = Object.prototype.hasOwnProperty.call(source, 'next_offset')
            ? source.next_offset
            : source.nextOffset;
        const nextOffset = (rawNext === null || rawNext === undefined || rawNext === '')
            ? null
            : Math.max(0, parseInt(rawNext, 10) || 0);
        return {
            enabled: normalizeBooleanFlag(source.enabled),
            total: total,
            unfilteredTotal: Math.max(total, Math.max(0, parseInt(source.unfiltered_total || source.unfilteredTotal, 10) || 0)),
            filtered: normalizeBooleanFlag(source.filtered || source.is_filtered || source.filter_active || source.filterActive),
            offset: offset,
            limit: limit,
            loaded: Math.min(total || loaded, loaded),
            nextOffset: hasMore ? (nextOffset !== null ? nextOffset : loaded) : null,
            hasMore: hasMore && (total <= 0 || loaded < total)
        };
    }

    function normalizeProgressFilterCountMap(raw) {
        const source = (raw && typeof raw === 'object' && !Array.isArray(raw)) ? raw : {};
        const out = {};
        Object.keys(source).forEach(function (key) {
            out[String(key)] = Math.max(0, parseInt(source[key], 10) || 0);
        });
        return out;
    }

    function normalizeProgressFilterFrequencyList(raw) {
        if (Array.isArray(raw)) {
            return raw.map(function (entry) {
                const item = (entry && typeof entry === 'object') ? entry : {};
                return {
                    value: Math.max(0, parseInt(item.value, 10) || 0),
                    count: Math.max(0, parseInt(item.count, 10) || 0)
                };
            }).filter(function (item) {
                return item.count > 0;
            });
        }

        if (raw && typeof raw === 'object') {
            return Object.keys(raw).map(function (key) {
                return {
                    value: Math.max(0, parseInt(key, 10) || 0),
                    count: Math.max(0, parseInt(raw[key], 10) || 0)
                };
            }).filter(function (item) {
                return item.count > 0;
            });
        }

        return [];
    }

    function normalizeProgressWordFilterCounts(raw) {
        const source = (raw && typeof raw === 'object') ? raw : {};
        const numericCounts = function (key) {
            const item = (source[key] && typeof source[key] === 'object') ? source[key] : {};
            return {
                hard: Math.max(0, parseInt(item.hard, 10) || 0),
                frequencies: normalizeProgressFilterFrequencyList(item.frequencies || item.frequency || {})
            };
        };
        const partOfSpeechRaw = Array.isArray(source.part_of_speech)
            ? source.part_of_speech
            : (Array.isArray(source.partOfSpeech) ? source.partOfSpeech : []);

        return {
            category: normalizeProgressFilterCountMap(source.category || source.categories || {}),
            star: normalizeProgressFilterCountMap(source.star || {}),
            status: normalizeProgressFilterCountMap(source.status || {}),
            part_of_speech: partOfSpeechRaw.map(function (entry) {
                const item = (entry && typeof entry === 'object') ? entry : {};
                const value = String(item.value || item.slug || '').trim();
                const label = String(item.label || value).trim();
                if (!value || !label) { return null; }
                return {
                    value: value,
                    label: label,
                    count: Math.max(0, parseInt(item.count, 10) || 0)
                };
            }).filter(Boolean),
            last: normalizeProgressFilterCountMap(source.last || {}),
            difficulty: numericCounts('difficulty'),
            seen: numericCounts('seen'),
            wrong: numericCounts('wrong')
        };
    }

    function normalizeAnalytics(raw) {
        const src = (raw && typeof raw === 'object') ? raw : {};
        const scopeRaw = (src.scope && typeof src.scope === 'object') ? src.scope : {};
        const summaryRaw = (src.summary && typeof src.summary === 'object') ? src.summary : {};
        const dailyRaw = (src.daily_activity && typeof src.daily_activity === 'object') ? src.daily_activity : {};
        const genderRaw = (src.gender_progress && typeof src.gender_progress === 'object') ? src.gender_progress : {};
        const categoriesRaw = Array.isArray(src.categories) ? src.categories : [];
        const genderCategoriesRaw = Array.isArray(genderRaw.categories) ? genderRaw.categories : [];
        const wordsRaw = Array.isArray(src.words) ? src.words : [];

        const dailyDays = (Array.isArray(dailyRaw.days) ? dailyRaw.days : []).map(function (entry) {
            const row = (entry && typeof entry === 'object') ? entry : {};
            const rounds = Math.max(0, parseInt(row.rounds, 10) || parseInt(row.events, 10) || 0);
            return {
                date: String(row.date || ''),
                rounds: rounds,
                events: rounds,
                unique_words: Math.max(0, parseInt(row.unique_words, 10) || 0),
                outcomes: Math.max(0, parseInt(row.outcomes, 10) || 0)
            };
        });

        const categories = categoriesRaw.map(function (entry) {
            const row = (entry && typeof entry === 'object') ? entry : {};
            const byModeRaw = (row.exposure_by_mode && typeof row.exposure_by_mode === 'object') ? row.exposure_by_mode : {};
            const categoryGenderRaw = (row.gender_progress && typeof row.gender_progress === 'object') ? row.gender_progress : {};
            return {
                id: parseInt(row.id, 10) || 0,
                label: String(row.label || ''),
                word_count: Math.max(0, parseInt(row.word_count, 10) || 0),
                studied_words: Math.max(0, parseInt(row.studied_words, 10) || 0),
                mastered_words: Math.max(0, parseInt(row.mastered_words, 10) || 0),
                new_words: Math.max(0, parseInt(row.new_words, 10) || 0),
                exposure_total: Math.max(0, parseInt(row.exposure_total, 10) || 0),
                exposure_by_mode: {
                    learning: Math.max(0, parseInt(byModeRaw.learning, 10) || 0),
                    practice: Math.max(0, parseInt(byModeRaw.practice, 10) || 0),
                    listening: Math.max(0, parseInt(byModeRaw.listening, 10) || 0),
                    gender: Math.max(0, parseInt(byModeRaw.gender, 10) || 0),
                    'self-check': Math.max(0, parseInt(byModeRaw['self-check'], 10) || 0)
                },
                last_seen_at: String(row.last_seen_at || ''),
                last_mode: normalizeMode(row.last_mode) || 'practice',
                gender_progress: {
                    tracked_word_total: Math.max(0, parseInt(categoryGenderRaw.tracked_word_total, 10) || 0),
                    not_started_words: Math.max(0, parseInt(categoryGenderRaw.not_started_words, 10) || 0),
                    level_1_words: Math.max(0, parseInt(categoryGenderRaw.level_1_words, 10) || 0),
                    level_2_words: Math.max(0, parseInt(categoryGenderRaw.level_2_words, 10) || 0),
                    level_3_words: Math.max(0, parseInt(categoryGenderRaw.level_3_words, 10) || 0),
                    last_seen_at: String(categoryGenderRaw.last_seen_at || '')
                }
            };
        }).filter(function (row) {
            return row.id > 0;
        });

        const genderProgress = {
            enabled: !!genderRaw.enabled,
            tracked_word_total: Math.max(0, parseInt(genderRaw.tracked_word_total, 10) || 0),
            not_started_words: Math.max(0, parseInt(genderRaw.not_started_words, 10) || 0),
            level_1_words: Math.max(0, parseInt(genderRaw.level_1_words, 10) || 0),
            level_2_words: Math.max(0, parseInt(genderRaw.level_2_words, 10) || 0),
            level_3_words: Math.max(0, parseInt(genderRaw.level_3_words, 10) || 0),
            categories: genderCategoriesRaw.map(function (entry) {
                const row = (entry && typeof entry === 'object') ? entry : {};
                return {
                    id: parseInt(row.id, 10) || 0,
                    label: String(row.label || ''),
                    tracked_word_total: Math.max(0, parseInt(row.tracked_word_total, 10) || 0),
                    not_started_words: Math.max(0, parseInt(row.not_started_words, 10) || 0),
                    level_1_words: Math.max(0, parseInt(row.level_1_words, 10) || 0),
                    level_2_words: Math.max(0, parseInt(row.level_2_words, 10) || 0),
                    level_3_words: Math.max(0, parseInt(row.level_3_words, 10) || 0),
                    last_gender_seen_at: String(row.last_gender_seen_at || '')
                };
            }).filter(function (row) {
                return row.id > 0 && row.tracked_word_total > 0;
            })
        };

        const words = wordsRaw.map(function (entry) {
            const row = (entry && typeof entry === 'object') ? entry : {};
            const status = String(row.status || 'new');
            const normalizedStatus = (status === 'mastered' || status === 'studied' || status === 'new') ? status : 'new';
            const wordGenderRaw = (row.gender_progress && typeof row.gender_progress === 'object') ? row.gender_progress : {};
            return {
                id: parseInt(row.id, 10) || 0,
                title: String(row.title || ''),
                translation: String(row.translation || ''),
                label: String(row.label || ''),
                image: String(row.image || ''),
                audio_url: String(row.audio_url || ''),
                audio_recording_type: String(row.audio_recording_type || ''),
                category_id: parseInt(row.category_id, 10) || 0,
                category_label: String(row.category_label || ''),
                category_url: String(row.category_url || ''),
                category_ids: uniqueIntList(row.category_ids || []),
                category_labels: Array.isArray(row.category_labels) ? row.category_labels.map(function (label) { return String(label || ''); }).filter(Boolean) : [],
                category_urls: Array.isArray(row.category_urls) ? row.category_urls.map(function (url) { return String(url || ''); }) : [],
                part_of_speech_slug: String(row.part_of_speech_slug || '').trim().toLowerCase(),
                part_of_speech_label: String(row.part_of_speech_label || ''),
                part_of_speech_abbreviation: String(row.part_of_speech_abbreviation || ''),
                status: normalizedStatus,
                difficulty_score: parseInt(row.difficulty_score, 10) || 0,
                total_coverage: Math.max(0, parseInt(row.total_coverage, 10) || 0),
                incorrect: Math.max(0, parseInt(row.incorrect, 10) || 0),
                lapse_count: Math.max(0, parseInt(row.lapse_count, 10) || 0),
                last_seen_at: String(row.last_seen_at || ''),
                last_reviewed_at: String(row.last_reviewed_at || row.last_seen_at || ''),
                review_in_context: !!row.review_in_context,
                review_due: typeof row.review_due === 'boolean' ? row.review_due : null,
                is_starred: !!row.is_starred,
                prompt_blocked: !!row.prompt_blocked,
                normalized_grammatical_gender: String(row.normalized_grammatical_gender || ''),
                gender_marked: !!row.gender_marked,
                gender_progress_tracked: !!row.gender_progress_tracked,
                gender_eligible: !!row.gender_eligible,
                gender_level: Math.max(0, parseInt(row.gender_level, 10) || 0),
                gender_seen_total: Math.max(0, parseInt(row.gender_seen_total, 10) || 0),
                gender_last_seen_at: String(row.gender_last_seen_at || ''),
                gender_progress: {
                    level: Math.max(0, parseInt(wordGenderRaw.level, 10) || 0),
                    confidence: parseInt(wordGenderRaw.confidence, 10) || 0,
                    intro_seen: !!wordGenderRaw.intro_seen,
                    quick_correct_streak: Math.max(0, parseInt(wordGenderRaw.quick_correct_streak, 10) || 0),
                    level1_passes: Math.max(0, parseInt(wordGenderRaw.level1_passes, 10) || 0),
                    level1_failures: Math.max(0, parseInt(wordGenderRaw.level1_failures, 10) || 0),
                    level2_correct: Math.max(0, parseInt(wordGenderRaw.level2_correct, 10) || 0),
                    level2_wrong: Math.max(0, parseInt(wordGenderRaw.level2_wrong, 10) || 0),
                    level3_correct: Math.max(0, parseInt(wordGenderRaw.level3_correct, 10) || 0),
                    level3_wrong: Math.max(0, parseInt(wordGenderRaw.level3_wrong, 10) || 0),
                    dont_know_count: Math.max(0, parseInt(wordGenderRaw.dont_know_count, 10) || 0),
                    seen_total: Math.max(0, parseInt(wordGenderRaw.seen_total, 10) || 0),
                    category_name: String(wordGenderRaw.category_name || ''),
                    last_seen_at: String(wordGenderRaw.last_seen_at || ''),
                    updated_at: Math.max(0, parseInt(wordGenderRaw.updated_at, 10) || 0)
                }
            };
        }).filter(function (row) {
            return row.id > 0;
        });

        const wordsPaginationRaw = (src.words_pagination && typeof src.words_pagination === 'object')
            ? src.words_pagination
            : ((src.wordsPagination && typeof src.wordsPagination === 'object') ? src.wordsPagination : {});
        const wordFilterCountsRaw = (src.word_filter_counts && typeof src.word_filter_counts === 'object')
            ? src.word_filter_counts
            : ((src.wordFilterCounts && typeof src.wordFilterCounts === 'object') ? src.wordFilterCounts : {});

        return {
            scope: {
                wordset_id: parseInt(scopeRaw.wordset_id, 10) || 0,
                category_ids: uniqueIntList(scopeRaw.category_ids || []),
                category_count: Math.max(0, parseInt(scopeRaw.category_count, 10) || 0),
                mode: (scopeRaw.mode === 'selected') ? 'selected' : 'all'
            },
            summary: {
                total_words: Math.max(0, parseInt(summaryRaw.total_words, 10) || 0),
                mastered_words: Math.max(0, parseInt(summaryRaw.mastered_words, 10) || 0),
                studied_words: Math.max(0, parseInt(summaryRaw.studied_words, 10) || 0),
                new_words: Math.max(0, parseInt(summaryRaw.new_words, 10) || 0),
                hard_words: Math.max(0, parseInt(summaryRaw.hard_words, 10) || 0),
                starred_words: Math.max(0, parseInt(summaryRaw.starred_words, 10) || 0),
                older_words: Math.max(0, parseInt(summaryRaw.older_words, 10) || 0)
            },
            daily_activity: {
                days: dailyDays,
                max_rounds: Math.max(0, parseInt(dailyRaw.max_rounds, 10) || parseInt(dailyRaw.max_events, 10) || 0),
                max_events: Math.max(0, parseInt(dailyRaw.max_rounds, 10) || parseInt(dailyRaw.max_events, 10) || 0),
                window_days: Math.max(0, parseInt(dailyRaw.window_days, 10) || dailyDays.length)
            },
            gender_progress: genderProgress,
            categories: categories,
            words: words,
            wordIds: uniqueIntList(src.word_ids || src.wordIds || []),
            wordFilterCounts: normalizeProgressWordFilterCounts(wordFilterCountsRaw),
            wordsOmitted: normalizeBooleanFlag(src.words_omitted),
            wordsPagination: normalizeProgressWordPagination(wordsPaginationRaw, words.length)
        };
    }

    function normalizeNextActivity(raw) {
        if (!raw || typeof raw !== 'object') { return null; }
        const mode = normalizeMode(raw.mode || '');
        if (!mode) { return null; }
        const details = (raw.details && typeof raw.details === 'object') ? raw.details : {};
        return {
            mode: mode,
            category_ids: uniqueIntList(raw.category_ids || []),
            session_word_ids: uniqueIntList(raw.session_word_ids || []),
            type: String(raw.type || ''),
            reason_code: String(raw.reason_code || ''),
            queue_id: String(raw.queue_id || ''),
            details: details
        };
    }

    function normalizeRecommendationQueue(raw) {
        const seen = {};
        return (Array.isArray(raw) ? raw : []).map(function (item) {
            const activity = normalizeNextActivity(item);
            if (!activity) { return null; }
            if (!activityHasMinimumWordPool(activity.mode, activity.category_ids, activity.session_word_ids)) {
                return null;
            }
            const queueId = String((item && item.queue_id) || activity.queue_id || '');
            activity.queue_id = queueId;
            if (queueId && seen[queueId]) {
                return null;
            }
            if (queueId) {
                seen[queueId] = true;
            }
            return activity;
        }).filter(Boolean);
    }

    function recommendationQueueHead(preferredMode) {
        const mode = normalizeMode(preferredMode || '');
        if (mode) {
            for (let idx = 0; idx < recommendationQueue.length; idx += 1) {
                const activity = normalizeNextActivity(recommendationQueue[idx]);
                if (activity && activity.mode === mode &&
                    activityHasMinimumWordPool(activity.mode, activity.category_ids, activity.session_word_ids)) {
                    return activity;
                }
            }
        }
        for (let idx = 0; idx < recommendationQueue.length; idx += 1) {
            const activity = normalizeNextActivity(recommendationQueue[idx]);
            if (activity &&
                activityHasMinimumWordPool(activity.mode, activity.category_ids, activity.session_word_ids)) {
                return activity;
            }
        }
        return null;
    }

    function buildStarterFallbackNextActivity() {
        const visibleIds = getVisibleCategoryIds();
        if (!visibleIds.length) {
            return null;
        }

        let learningCategoryId = 0;
        for (let idx = 0; idx < visibleIds.length; idx += 1) {
            const cat = getCategoryById(visibleIds[idx]);
            if (!cat) {
                continue;
            }
            if (!Object.prototype.hasOwnProperty.call(cat, 'learning_supported') || !!cat.learning_supported) {
                learningCategoryId = visibleIds[idx];
                break;
            }
        }

        const candidateActivities = [];
        if (learningCategoryId > 0) {
            candidateActivities.push({
                mode: 'learning',
                category_ids: [learningCategoryId],
                session_word_ids: [],
                type: 'starter',
                reason_code: 'starter_first_activity',
                details: {
                    starter: true,
                    fallback: true
                }
            });
        }

        const firstCategoryId = parseInt(visibleIds[0], 10) || 0;
        if (firstCategoryId > 0) {
            candidateActivities.push({
                mode: 'practice',
                category_ids: [firstCategoryId],
                session_word_ids: [],
                type: 'starter',
                reason_code: 'starter_first_activity',
                details: {
                    starter: true,
                    fallback: true
                }
            });
        }

        if (visibleIds.length > 1) {
            candidateActivities.push({
                mode: 'practice',
                category_ids: visibleIds.slice(),
                session_word_ids: [],
                type: 'starter',
                reason_code: 'starter_first_activity',
                details: {
                    starter: true,
                    fallback: true,
                    multi_category: true
                }
            });
        }

        let fallback = null;
        for (let idx = 0; idx < candidateActivities.length; idx += 1) {
            const candidate = normalizeNextActivity(candidateActivities[idx]);
            if (!candidate || !candidate.mode) {
                continue;
            }
            if (!fallback) {
                fallback = candidate;
            }
            if (activityHasMinimumWordPool(candidate.mode, candidate.category_ids, candidate.session_word_ids)) {
                return candidate;
            }
        }

        return fallback;
    }

    function resolvePreferredNextActivity(preferredMode) {
        const preferred = normalizeMode(preferredMode || '');
        const direct = normalizeNextActivity(nextActivity);
        const directAllowed = !!(direct &&
            activityHasMinimumWordPool(direct.mode, direct.category_ids, direct.session_word_ids));

        if (preferred) {
            if (directAllowed && direct.mode === preferred) {
                return direct;
            }
            return recommendationQueueHead(preferred);
        }

        if (directAllowed) {
            return direct;
        }

        return recommendationQueueHead() || buildStarterFallbackNextActivity();
    }

    function resolveQueueIdForActivity(activity) {
        const item = normalizeNextActivity(activity);
        if (!item || !item.mode) {
            return '';
        }
        const directId = String((activity && activity.queue_id) || item.queue_id || '').trim();
        if (directId) {
            return directId;
        }
        const mode = normalizeMode(item.mode);
        const targetCategoryIds = uniqueIntList(item.category_ids || []);
        if (!mode) {
            return '';
        }
        for (let idx = 0; idx < recommendationQueue.length; idx += 1) {
            const queued = normalizeNextActivity(recommendationQueue[idx]);
            if (!queued || normalizeMode(queued.mode) !== mode) {
                continue;
            }
            if (areCategorySetsEqual(queued.category_ids || [], targetCategoryIds)) {
                const queueId = String((recommendationQueue[idx] && recommendationQueue[idx].queue_id) || queued.queue_id || '').trim();
                if (queueId) {
                    return queueId;
                }
            }
        }
        return '';
    }

    function applyRecommendationPayload(data, options) {
        const payload = (data && typeof data === 'object') ? data : {};
        const opts = (options && typeof options === 'object') ? options : {};
        if (Object.prototype.hasOwnProperty.call(payload, 'recommendation_queue')) {
            recommendationQueue = normalizeRecommendationQueue(payload.recommendation_queue || []);
        }
        if (Object.prototype.hasOwnProperty.call(payload, 'next_activity')) {
            nextActivity = normalizeNextActivity(payload.next_activity);
        }
        if (nextActivity && !activityHasMinimumWordPool(nextActivity.mode, nextActivity.category_ids, nextActivity.session_word_ids)) {
            nextActivity = null;
        }
        if ((!nextActivity || !nextActivity.mode) && recommendationQueue.length) {
            const preferredMode = normalizeMode(opts.preferredMode || '');
            nextActivity = recommendationQueueHead(preferredMode);
        }
        renderNextCard();
        renderSettingsQueue();
    }

    function uniqueIntList(values) {
        const seen = {};
        return (Array.isArray(values) ? values : []).map(function (val) {
            return parseInt(val, 10) || 0;
        }).filter(function (id) {
            if (!id || seen[id]) { return false; }
            seen[id] = true;
            return true;
        });
    }

    function candidateScopedWordsKey(categoryId, candidateWordIds) {
        const cid = parseInt(categoryId, 10) || 0;
        const ids = uniqueIntList(candidateWordIds || []).slice().sort(function (a, b) {
            return a - b;
        });
        return cid > 0 && ids.length ? (String(cid) + '::' + ids.join(',')) : '';
    }

    function getCandidateScopedWords(categoryId, candidateWordIds) {
        const key = candidateScopedWordsKey(categoryId, candidateWordIds);
        return key && Array.isArray(candidateScopedWordsByCategory[key])
            ? candidateScopedWordsByCategory[key].slice()
            : [];
    }

    function hasCandidateScopedWords(categoryId, candidateWordIds) {
        const key = candidateScopedWordsKey(categoryId, candidateWordIds);
        return !!(key && Array.isArray(candidateScopedWordsByCategory[key]));
    }

    function setCandidateScopedWords(categoryId, candidateWordIds, rows, includesOptionPool = true) {
        const key = candidateScopedWordsKey(categoryId, candidateWordIds);
        if (!key) {
            return;
        }
        candidateScopedWordsByCategory[key] = Array.isArray(rows) ? rows.slice() : [];
        candidateScopedWordsByCategory[key].includesOptionPool = includesOptionPool;
    }

    function chunkIntList(values, chunkSize) {
        const ids = uniqueIntList(values || []);
        const size = Math.max(1, parseInt(chunkSize, 10) || ids.length || 1);
        const chunks = [];
        for (let index = 0; index < ids.length; index += size) {
            chunks.push(ids.slice(index, index + size));
        }
        return chunks;
    }

    function uniqueModeList(values) {
        const seen = {};
        return (Array.isArray(values) ? values : []).map(function (mode) {
            return normalizeMode(mode);
        }).filter(function (mode) {
            if (!mode || seen[mode]) { return false; }
            seen[mode] = true;
            return true;
        });
    }

    function normalizeStarMode(mode) {
        const value = String(mode || '').toLowerCase();
        if (value === 'weighted' || value === 'only' || value === 'normal') {
            return value;
        }
        return 'normal';
    }

    function normalizeMode(mode) {
        const key = String(mode || '').trim().toLowerCase();
        if (key === 'selfcheck') { return 'self-check'; }
        if (key === 'practice' || key === 'learning' || key === 'listening' || key === 'gender' || key === 'self-check') {
            return key;
        }
        return '';
    }

    function readProgressTabPreference() {
        if (!progressTabStorageKey || !window.localStorage) {
            return '';
        }
        try {
            const saved = String(window.localStorage.getItem(progressTabStorageKey) || '');
            return (saved === 'words' || saved === 'categories') ? saved : '';
        } catch (_) {
            return '';
        }
    }

    function writeProgressTabPreference(tab) {
        if (!progressTabStorageKey || !window.localStorage) {
            return;
        }
        const value = (tab === 'words') ? 'words' : 'categories';
        try {
            window.localStorage.setItem(progressTabStorageKey, value);
        } catch (_) { /* no-op */ }
    }

    function modeIconFallback(mode) {
        const key = normalizeMode(mode);
        if (key === 'practice') { return '❓'; }
        if (key === 'learning') { return '🎓'; }
        if (key === 'listening') { return '🎧'; }
        if (key === 'gender') { return '⚥'; }
        if (key === 'self-check') { return '✔✖'; }
        return '❓';
    }

    function modeLabel(mode) {
        const key = normalizeMode(mode);
        if (!key) { return ''; }
        if (key === 'practice') { return String(i18n.modePractice || ''); }
        if (key === 'learning') { return String(i18n.modeLearning || ''); }
        if (key === 'listening') { return String(i18n.modeListening || ''); }
        if (key === 'gender') { return String(i18n.modeGender || ''); }
        if (key === 'self-check') { return String(i18n.modeSelfCheck || ''); }
        return key;
    }

    function formatTemplate(template, values) {
        const text = String(template || '');
        const list = Array.isArray(values) ? values : [];
        let out = text;
        list.forEach(function (value, index) {
            const slot = index + 1;
            const safe = String(value === undefined || value === null ? '' : value);
            out = out.replace(new RegExp('%' + slot + '\\$s', 'g'), safe);
            out = out.replace(new RegExp('%' + slot + '\\$d', 'g'), safe);
        });
        if (list.length) {
            out = out.replace(/%s/g, String(list[0]));
            out = out.replace(/%d/g, String(list[0]));
        }
        return out;
    }

    function getModeIconMarkup(mode, className) {
        const key = normalizeMode(mode);
        const cfgMode = (key && modeUi[key] && typeof modeUi[key] === 'object') ? modeUi[key] : {};
        const cls = className || 'll-vocab-lesson-mode-icon';
        const svg = String(cfgMode.svg || '').trim();
        if (svg) {
            return '<span class="' + escapeHtml(cls) + '" aria-hidden="true">' + svg + '</span>';
        }
        const emoji = String(cfgMode.icon || modeIconFallback(key)).trim();
        return '<span class="' + escapeHtml(cls) + '" aria-hidden="true" data-emoji="' + escapeHtml(emoji) + '"></span>';
    }

    function getLoadingModeIconMarkup(className) {
        const cls = String(className || 'll-vocab-lesson-mode-icon').trim() || 'll-vocab-lesson-mode-icon';
        return '<span class="' + escapeHtml(cls + ' ll-vocab-lesson-mode-icon--loading') + '" aria-hidden="true">'
            + '<span class="ll-wordset-inline-skeleton"></span>'
            + '</span>';
    }

    function getLoadingResultsButtonLabelMarkup() {
        return '<span class="ll-vocab-lesson-mode-label ll-vocab-lesson-mode-label--loading" aria-hidden="true">'
            + '<span class="ll-wordset-inline-skeleton ll-wordset-inline-skeleton--line-1"></span>'
            + '<span class="ll-wordset-inline-skeleton ll-wordset-inline-skeleton--line-2"></span>'
            + '</span>';
    }

    function escapeHtml(text) {
        return String(text || '').replace(/[&<>"']/g, function (char) {
            if (char === '&') { return '&amp;'; }
            if (char === '<') { return '&lt;'; }
            if (char === '>') { return '&gt;'; }
            if (char === '"') { return '&quot;'; }
            return '&#39;';
        });
    }

    function normalizeSelectionTextKey(text) {
        const base = String(text || '').trim();
        if (!base) {
            return '';
        }
        const prepared = base.replace(/[I\u0130]/g, function (char) {
            return char === 'I' ? '\u0131' : 'i';
        });
        let lowered = prepared;
        try {
            lowered = prepared.toLocaleLowerCase('tr');
        } catch (_) {
            lowered = prepared.toLowerCase();
        }
        return lowered.replace(/\u0307/g, '');
    }

    function shuffleList(list) {
        const items = Array.isArray(list) ? list.slice() : [];
        for (let idx = items.length - 1; idx > 0; idx -= 1) {
            const swapIndex = Math.floor(Math.random() * (idx + 1));
            const temp = items[idx];
            items[idx] = items[swapIndex];
            items[swapIndex] = temp;
        }
        return items;
    }

    function isWordStarred(id) {
        const wid = parseInt(id, 10) || 0;
        if (!wid) { return false; }
        return uniqueIntList(state.starred_word_ids || []).indexOf(wid) !== -1;
    }

    function setProgressWordStarButtonState($button, starred) {
        if (!$button || !$button.length) { return; }
        const isStarred = !!starred;
        const label = isStarred ? (i18n.analyticsUnstarWord || '') : (i18n.analyticsStarWord || '');
        $button
            .toggleClass('active', isStarred)
            .attr('aria-pressed', isStarred ? 'true' : 'false')
            .attr('aria-label', label)
            .attr('title', label);
    }

    function syncProgressWordStarButtons(wordId) {
        const wid = parseInt(wordId, 10) || 0;
        if (!$root.length || !wid) { return; }
        const isStarred = isWordStarred(wid);
        $root.find('[data-ll-wordset-progress-word-star="' + String(wid) + '"]').each(function () {
            setProgressWordStarButtonState($(this), isStarred);
        });
    }

    function setAnalyticsWordStarred(wordId, starred) {
        const wid = parseInt(wordId, 10) || 0;
        if (!wid || !Array.isArray(analytics.words)) { return; }
        analytics.words.forEach(function (row) {
            if ((parseInt(row && row.id, 10) || 0) === wid) {
                row.is_starred = !!starred;
            }
        });
    }

    function adjustAnalyticsStarredSummary(delta) {
        const change = parseInt(delta, 10) || 0;
        if (!change) { return; }
        analytics.summary = (analytics.summary && typeof analytics.summary === 'object') ? analytics.summary : {};
        const current = Math.max(0, parseInt(analytics.summary.starred_words, 10) || 0);
        analytics.summary.starred_words = Math.max(0, current + change);
    }

    function applyProgressWordStarVisualUpdate(wordId, starred, delta) {
        const wid = parseInt(wordId, 10) || 0;
        if (!$progressRoot.length || !wid) { return; }
        invalidateProgressWordIdsSnapshot();
        setAnalyticsWordStarred(wid, starred);
        adjustAnalyticsStarredSummary(delta);
        syncProgressWordStarButtons(wid);
        renderProgressSummary();
        renderProgressWordColumnFilterOptions();
        renderProgressFilterTriggerStates();
    }

    function parseMysqlUtcDate(raw) {
        const val = String(raw || '').trim();
        if (!val) { return null; }
        let iso = val;
        if (iso.indexOf('T') === -1) {
            if (iso.length === 10) {
                iso += 'T00:00:00';
            } else {
                iso = iso.replace(' ', 'T');
            }
        }
        if (!/Z$/i.test(iso)) {
            iso += 'Z';
        }
        const parsed = new Date(iso);
        if (Number.isNaN(parsed.getTime())) {
            return null;
        }
        return parsed;
    }

    function formatAnalyticsDayLabel(rawDate) {
        const parsed = parseMysqlUtcDate(rawDate);
        if (!parsed) { return ''; }
        try {
            return parsed.toLocaleDateString(undefined, { month: 'numeric', day: 'numeric' });
        } catch (_) {
            return '';
        }
    }

    function formatAnalyticsLastSeen(rawDate) {
        const parsed = parseMysqlUtcDate(rawDate);
        if (!parsed) {
            return i18n.analyticsNever || '';
        }
        try {
            return parsed.toLocaleString(undefined, {
                month: 'short',
                day: 'numeric',
                hour: 'numeric',
                minute: '2-digit'
            });
        } catch (_) {
            return parsed.toISOString();
        }
    }

    function formatAnalyticsLastSeenDate(rawDate) {
        const parsed = parseMysqlUtcDate(rawDate);
        if (!parsed) {
            return i18n.analyticsNever || '';
        }
        try {
            return parsed.toLocaleDateString(undefined, {
                month: 'short',
                day: 'numeric'
            });
        } catch (_) {
            return formatAnalyticsLastSeen(rawDate);
        }
    }

    function normalizeProgressDisplayMode(value) {
        return String(value || '').trim().toLowerCase() === 'gender' ? 'gender' : '';
    }

    function hasGenderProgressTableData() {
        if (!allowAdvancedQuizzes) { return false; }
        const genderProgress = (analytics.gender_progress && typeof analytics.gender_progress === 'object')
            ? analytics.gender_progress
            : {};
        return !!genderProgress.enabled && (Math.max(0, parseInt(genderProgress.tracked_word_total, 10) || 0) > 0);
    }

    function isGenderProgressViewActive() {
        return analyticsProgressMode === 'gender' && hasGenderProgressTableData();
    }

    function normalizeGenderProgressLevel(value) {
        const level = parseInt(value, 10) || 0;
        if (level === 1 || level === 2 || level === 3) {
            return level;
        }
        return 0;
    }

    function formatGenderDisplayLabel(value) {
        const text = String(value || '').trim();
        if (!text) {
            return '';
        }
        if (/^[A-Za-z]/.test(text)) {
            return text.charAt(0).toUpperCase() + text.slice(1);
        }
        return text;
    }

    function stripGenderVariation(value) {
        return String(value === null || value === undefined ? '' : value).replace(/[\uFE0E\uFE0F]/g, '');
    }

    function normalizeGenderLookupKey(value) {
        const cleaned = stripGenderVariation(value).trim();
        return cleaned ? cleaned.toLowerCase() : '';
    }

    function getGenderRoleAliases() {
        return {
            masculine: ['masculine', 'masc', 'male', 'm', '♂'],
            feminine: ['feminine', 'fem', 'female', 'f', '♀']
        };
    }

    function normalizeGenderRole(role) {
        const cleaned = String(role || '').trim().toLowerCase();
        if (cleaned === 'masculine' || cleaned === 'feminine') {
            return cleaned;
        }
        return 'other';
    }

    function inferGenderRoleFromValue(value, index) {
        const key = normalizeGenderLookupKey(value);
        if (key) {
            const aliases = getGenderRoleAliases();
            const roles = Object.keys(aliases);
            for (let roleIndex = 0; roleIndex < roles.length; roleIndex += 1) {
                const role = roles[roleIndex];
                const variants = Array.isArray(aliases[role]) ? aliases[role] : [];
                for (let variantIndex = 0; variantIndex < variants.length; variantIndex += 1) {
                    if (normalizeGenderLookupKey(variants[variantIndex]) === key) {
                        return role;
                    }
                }
            }
        }
        if (index === 0) { return 'masculine'; }
        if (index === 1) { return 'feminine'; }
        return 'other';
    }

    function getProgressGenderVisualConfig() {
        return (genderCfg.visual_config && typeof genderCfg.visual_config === 'object')
            ? genderCfg.visual_config
            : {};
    }

    function findGenderVisualOption(configOptions, value) {
        const options = Array.isArray(configOptions) ? configOptions : [];
        const needle = normalizeGenderLookupKey(value);
        if (!needle) {
            return null;
        }
        for (let index = 0; index < options.length; index += 1) {
            const entry = options[index];
            if (!entry || typeof entry !== 'object') {
                continue;
            }
            const keys = [entry.normalized, entry.value, entry.label];
            for (let keyIndex = 0; keyIndex < keys.length; keyIndex += 1) {
                if (normalizeGenderLookupKey(keys[keyIndex]) === needle) {
                    return entry;
                }
            }
        }
        return null;
    }

    function hexToRgb(value) {
        let cleaned = String(value || '').trim().replace(/^#/, '');
        if (cleaned.length === 3) {
            cleaned = cleaned.charAt(0) + cleaned.charAt(0)
                + cleaned.charAt(1) + cleaned.charAt(1)
                + cleaned.charAt(2) + cleaned.charAt(2);
        }
        if (!/^[a-f0-9]{6}$/i.test(cleaned)) {
            return [107, 114, 128];
        }
        return [
            parseInt(cleaned.slice(0, 2), 16),
            parseInt(cleaned.slice(2, 4), 16),
            parseInt(cleaned.slice(4, 6), 16)
        ];
    }

    function buildGenderStyleString(color) {
        const fallback = '#6B7280';
        const normalized = /^#[a-f0-9]{3,6}$/i.test(String(color || '').trim())
            ? String(color || '').trim().toUpperCase()
            : fallback;
        const rgb = hexToRgb(normalized);
        return '--ll-gender-accent:' + normalized + ';'
            + '--ll-gender-bg:rgba(' + rgb[0] + ',' + rgb[1] + ',' + rgb[2] + ',0.14);'
            + '--ll-gender-border:rgba(' + rgb[0] + ',' + rgb[1] + ',' + rgb[2] + ',0.38);';
    }

    function applyGenderStyleVariables($el, styleText) {
        if (!$el || !$el.length || !$el[0] || !$el[0].style) {
            return;
        }
        const node = $el[0];
        ['--ll-gender-accent', '--ll-gender-bg', '--ll-gender-border'].forEach(function (prop) {
            try {
                node.style.removeProperty(prop);
            } catch (_) { /* no-op */ }
        });

        const raw = String(styleText || '').trim();
        if (!raw) {
            return;
        }
        raw.split(';').forEach(function (chunk) {
            const trimmed = String(chunk || '').trim();
            if (!trimmed) {
                return;
            }
            const separatorIndex = trimmed.indexOf(':');
            if (separatorIndex < 1) {
                return;
            }
            const prop = trimmed.slice(0, separatorIndex).trim();
            const val = trimmed.slice(separatorIndex + 1).trim();
            if (!prop || !val || prop.indexOf('--ll-gender-') !== 0) {
                return;
            }
            try {
                node.style.setProperty(prop, val);
            } catch (_) { /* no-op */ }
        });
    }

    function getProgressGenderVisual(value) {
        const displayLabel = formatGenderDisplayLabel(value);
        const visualConfig = getProgressGenderVisualConfig();
        const configOptions = Array.isArray(visualConfig.options) ? visualConfig.options : [];
        const optionVisual = findGenderVisualOption(configOptions, value);
        const defaultColors = {
            masculine: '#1D4D99',
            feminine: '#EC4899',
            other: '#6B7280'
        };
        const configuredColors = (visualConfig.colors && typeof visualConfig.colors === 'object')
            ? visualConfig.colors
            : {};
        const colors = Object.assign({}, defaultColors, configuredColors);
        const role = normalizeGenderRole(
            (optionVisual && optionVisual.role) || inferGenderRoleFromValue(value, -1)
        );
        let color = String((optionVisual && optionVisual.color) || colors[role] || colors.other || defaultColors.other).trim();
        if (!/^#[a-f0-9]{3,6}$/i.test(color)) {
            color = String(colors[role] || colors.other || defaultColors.other);
        }

        let style = String((optionVisual && optionVisual.style) || '').trim();
        if (!style) {
            style = buildGenderStyleString(color);
        }

        let symbol = null;
        let configuredSymbol = false;
        if (optionVisual && optionVisual.symbol && typeof optionVisual.symbol === 'object') {
            symbol = optionVisual.symbol;
            configuredSymbol = true;
        } else if (role === 'masculine' || role === 'feminine') {
            const configuredSymbols = (visualConfig.symbols && typeof visualConfig.symbols === 'object')
                ? visualConfig.symbols
                : {};
            if (configuredSymbols[role] && typeof configuredSymbols[role] === 'object') {
                symbol = configuredSymbols[role];
                configuredSymbol = true;
            }
        }

        let symbolType = symbol && symbol.type === 'svg' ? 'svg' : 'text';
        let symbolValue = String((symbol && symbol.value) || '').trim();
        if (symbolType === 'svg') {
            const lowered = symbolValue.toLowerCase();
            if (!(lowered.indexOf('<svg') !== -1 && lowered.indexOf('</svg>') !== -1)) {
                symbolType = 'text';
                symbolValue = '';
            }
        }
        if (symbolType !== 'svg') {
            symbolValue = formatGenderDisplayLabel(symbolValue);
        }
        if (!symbolValue) {
            configuredSymbol = false;
        }

        return {
            label: displayLabel,
            role: role,
            color: color,
            style: style,
            hasConfiguredSymbol: configuredSymbol,
            symbol: configuredSymbol
                ? {
                    type: symbolType,
                    value: symbolValue
                }
                : null
        };
    }

    function buildProgressGenderSymbolMarkup(visual, fallbackLabel) {
        const symbol = (visual && visual.symbol && typeof visual.symbol === 'object') ? visual.symbol : null;
        if (!symbol) {
            return '';
        }
        const symbolType = symbol.type === 'svg' ? 'svg' : 'text';
        const symbolValue = String(symbol.value || '').trim();
        if (symbolType === 'svg') {
            return '<span class="ll-gender-symbol ll-gender-symbol--svg" aria-hidden="true">' + symbolValue + '</span>';
        }
        return '<span class="ll-gender-symbol ll-gender-symbol--text" aria-hidden="true">'
            + escapeHtml(formatGenderDisplayLabel(symbolValue || fallbackLabel || '?'))
            + '</span>';
    }

    function analyticsWordGenderProgress(row) {
        const raw = (row && row.gender_progress && typeof row.gender_progress === 'object')
            ? row.gender_progress
            : {};
        return {
            level: normalizeGenderProgressLevel(raw.level || (row && row.gender_level) || 0),
            seen_total: Math.max(
                0,
                parseInt(raw.seen_total, 10) || 0,
                parseInt(row && row.gender_seen_total, 10) || 0
            ),
            last_seen_at: String(raw.last_seen_at || (row && row.gender_last_seen_at) || '')
        };
    }

    function analyticsWordGenderLevel(row) {
        if (!row || !row.gender_progress_tracked) {
            return 0;
        }
        return normalizeGenderProgressLevel(analyticsWordGenderProgress(row).level || row.gender_level || 0);
    }

    function analyticsWordGenderLevelKey(row) {
        if (!row || !row.gender_progress_tracked) {
            return '';
        }
        const level = analyticsWordGenderLevel(row);
        if (level === 1) { return 'level-1'; }
        if (level === 2) { return 'level-2'; }
        if (level === 3) { return 'level-3'; }
        return 'not-started';
    }

    function analyticsWordGenderLabel(row) {
        return formatGenderDisplayLabel(row && row.normalized_grammatical_gender);
    }

    function analyticsWordGenderLabelKey(row) {
        return String(analyticsWordGenderLabel(row) || '').trim().toLowerCase();
    }

    function analyticsWordGenderSeen(row) {
        return Math.max(0, parseInt(analyticsWordGenderProgress(row).seen_total, 10) || 0);
    }

    function analyticsWordGenderLastTimestamp(row) {
        const parsed = parseMysqlUtcDate(analyticsWordGenderProgress(row).last_seen_at);
        return parsed ? parsed.getTime() : 0;
    }

    function analyticsWordPartOfSpeechSlug(row) {
        return String(row && row.part_of_speech_slug || '').trim().toLowerCase();
    }

    function analyticsWordPartOfSpeechLabel(row) {
        return String(row && row.part_of_speech_label || '').trim();
    }

    function analyticsWordPartOfSpeechAbbreviation(row) {
        const abbreviation = String(row && row.part_of_speech_abbreviation || '').trim();
        if (abbreviation) {
            return abbreviation;
        }

        const label = analyticsWordPartOfSpeechLabel(row);
        if (!label) {
            return '';
        }

        return label.length > 4 ? label.slice(0, 4).toLowerCase() : label.toLowerCase();
    }

    function analyticsWordHasPartOfSpeech(row) {
        return analyticsWordPartOfSpeechSlug(row) !== '' || analyticsWordPartOfSpeechLabel(row) !== '';
    }

    function hasProgressPartOfSpeechData() {
        const rows = Array.isArray(analytics.words) ? analytics.words : [];
        return rows.some(function (row) {
            return analyticsWordHasPartOfSpeech(row);
        });
    }

    function getProgressPartOfSpeechLegendEntries() {
        const rows = Array.isArray(analytics.words) ? analytics.words : [];
        const entriesByKey = {};

        rows.forEach(function (row) {
            const label = analyticsWordPartOfSpeechLabel(row);
            const abbreviation = analyticsWordPartOfSpeechAbbreviation(row);
            const key = analyticsWordPartOfSpeechSlug(row) || label.toLowerCase();
            if (!label || !abbreviation || !key || entriesByKey[key]) {
                return;
            }

            entriesByKey[key] = {
                abbreviation: abbreviation,
                label: label
            };
        });

        return Object.keys(entriesByKey).sort(function (left, right) {
            return localeTextCompare(entriesByKey[left].label, entriesByKey[right].label);
        }).map(function (key) {
            return entriesByKey[key];
        });
    }

    function renderProgressPartOfSpeechLegend(hasPartOfSpeech) {
        if (!$progressMobileLegendPos.length || !$progressMobileLegendPosText.length) {
            return;
        }

        if (!hasPartOfSpeech) {
            $progressMobileLegendPos.prop('hidden', true).css('display', 'none');
            $progressMobileLegendPosText.text('');
            return;
        }

        const entries = getProgressPartOfSpeechLegendEntries();
        if (!entries.length) {
            $progressMobileLegendPos.prop('hidden', true).css('display', 'none');
            $progressMobileLegendPosText.text('');
            return;
        }

        const legendLabel = String(i18n.analyticsPartOfSpeech || '').trim() || '';
        $progressMobileLegendPosText.text(entries.map(function (entry) {
            return entry.abbreviation + ' = ' + entry.label;
        }).join(', '));
        $progressMobileLegendPosText.prepend(legendLabel + ': ');
        $progressMobileLegendPos.prop('hidden', false).css('display', '');
    }

    function progressLayoutMatchesMaxWidth(maxWidth) {
        const width = parseInt(maxWidth, 10) || 0;
        if (!width) {
            return false;
        }

        if (window.matchMedia) {
            return window.matchMedia('(max-width: ' + width + 'px)').matches;
        }

        return (window.innerWidth || 0) <= width;
    }

    function progressUsesStatusSymbolsOnlyLayout() {
        return progressLayoutMatchesMaxWidth(PROGRESS_STATUS_SYMBOLS_ONLY_MAX_WIDTH);
    }

    function progressUsesPartOfSpeechAbbreviationsLayout() {
        return progressLayoutMatchesMaxWidth(PROGRESS_POS_ABBREVIATIONS_MAX_WIDTH) &&
            !progressLayoutMatchesMaxWidth(PROGRESS_POS_HIDDEN_MAX_WIDTH);
    }

    function setProgressLegendItemVisibility(key, visible) {
        if (!$progressMobileLegend.length) {
            return;
        }

        $progressMobileLegend
            .find('.ll-wordset-progress-mobile-legend__item--' + key)
            .prop('hidden', !visible)
            .css('display', visible ? '' : 'none');
    }

    function renderProgressLegendState(hasPartOfSpeech) {
        const showStatusLegend = progressUsesStatusSymbolsOnlyLayout();

        setProgressLegendItemVisibility('mastered', showStatusLegend);
        setProgressLegendItemVisibility('studied', showStatusLegend);
        setProgressLegendItemVisibility('new', showStatusLegend);
        setProgressLegendItemVisibility('hard', true);
        setProgressLegendItemVisibility('seen', true);
        setProgressLegendItemVisibility('wrong', true);

        renderProgressPartOfSpeechLegend(hasPartOfSpeech && progressUsesPartOfSpeechAbbreviationsLayout());
    }

    function analyticsCategoryGenderProgress(row) {
        const raw = (row && row.gender_progress && typeof row.gender_progress === 'object')
            ? row.gender_progress
            : {};
        return {
            tracked_word_total: Math.max(0, parseInt(raw.tracked_word_total, 10) || 0),
            not_started_words: Math.max(0, parseInt(raw.not_started_words, 10) || 0),
            level_1_words: Math.max(0, parseInt(raw.level_1_words, 10) || 0),
            level_2_words: Math.max(0, parseInt(raw.level_2_words, 10) || 0),
            level_3_words: Math.max(0, parseInt(raw.level_3_words, 10) || 0),
            last_seen_at: String(raw.last_seen_at || '')
        };
    }

    function analyticsCategoryGenderProgressScore(row) {
        const progress = analyticsCategoryGenderProgress(row);
        const total = Math.max(0, parseInt(progress.tracked_word_total, 10) || 0);
        if (total <= 0) {
            return 0;
        }
        const weighted = (
            Math.max(0, progress.level_1_words) +
            (Math.max(0, progress.level_2_words) * 2) +
            (Math.max(0, progress.level_3_words) * 3)
        );
        return weighted / (total * 3);
    }

    function analyticsCategoryGenderLastTimestamp(row) {
        const parsed = parseMysqlUtcDate(analyticsCategoryGenderProgress(row).last_seen_at);
        return parsed ? parsed.getTime() : 0;
    }

    function buildProgressWordBaseRows() {
        let rows = Array.isArray(analytics.words) ? analytics.words.slice() : [];
        if (isGenderProgressViewActive()) {
            rows = rows.filter(function (row) {
                return !!(row && row.gender_progress_tracked);
            });
        }
        return rows;
    }

    function buildProgressCategoryRowsForDisplay() {
        let rows = Array.isArray(analytics.categories) ? analytics.categories.slice() : [];
        if (isGenderProgressViewActive()) {
            rows = rows.filter(function (row) {
                return analyticsCategoryGenderProgress(row).tracked_word_total > 0;
            });
        }
        rows = analyticsApplyCategorySearch(rows);
        rows = analyticsSortCategoryRows(rows);
        return rows;
    }

    function hardWordsIconSvgMarkup() {
        return '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="none">' +
            '<path d="M12 3.5L2.5 20.5H21.5L12 3.5Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"></path>' +
            '<line x1="12" y1="9" x2="12" y2="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"></line>' +
            '<circle cx="12" cy="17" r="1.2" fill="currentColor"></circle>' +
            '</svg>';
    }

    function progressHardIconSvgMarkup() {
        return '<svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg">' +
            '<path d="M32 8 L58 52 H6 Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"></path>' +
            '<line x1="32" y1="23" x2="32" y2="37" stroke="currentColor" stroke-width="5" stroke-linecap="round"></line>' +
            '<circle cx="32" cy="45" r="3.2" fill="currentColor"></circle>' +
            '</svg>';
    }

    function buildProgressIconMarkup(status, className) {
        const key = String(status || '').toLowerCase();
        const cls = String(className || 'll-wordset-progress-inline-icon');
        if (key === 'mastered') {
            return '<span class="' + escapeHtml(cls) + '" aria-hidden="true"><svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg"><polyline points="14,34 28,46 50,18" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"></polyline></svg></span>';
        }
        if (key === 'studied') {
            return '<span class="' + escapeHtml(cls) + '" aria-hidden="true"><svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg"><circle cx="32" cy="32" r="24" fill="none" stroke="currentColor" stroke-width="6"></circle><path fill="currentColor" fill-rule="evenodd" d="M32 8 A24 24 0 1 1 31.999 8 Z M32 32 L32 8 A24 24 0 0 0 8 32 Z"></path></svg></span>';
        }
        if (key === 'new') {
            return '<span class="' + escapeHtml(cls) + '" aria-hidden="true"><svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg"><line x1="16" y1="16" x2="48" y2="48" stroke="currentColor" stroke-width="6" stroke-linecap="round"></line><line x1="48" y1="16" x2="16" y2="48" stroke="currentColor" stroke-width="6" stroke-linecap="round"></line></svg></span>';
        }
        if (key === 'starred') {
            return '<span class="' + escapeHtml(cls) + ' ll-wordset-progress-star-glyph-icon" aria-hidden="true"></span>';
        }
        if (key === 'hard') {
            return '<span class="' + escapeHtml(cls) + '" aria-hidden="true">' + progressHardIconSvgMarkup() + '</span>';
        }
        if (key === 'older') {
            return '<span class="' + escapeHtml(cls) + '" aria-hidden="true"><svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg"><circle cx="32" cy="32" r="24" fill="none" stroke="currentColor" stroke-width="5"></circle><path d="M32 17v16l11 7" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"></path></svg></span>';
        }
        return '';
    }

    function progressResetIsEnabled() {
        const nonceValue = String(progressResetCfg.nonce || '').trim();
        const actionUrl = String(progressResetCfg.actionUrl || '').trim();
        const resetWordsetId = parseInt(progressResetCfg.wordsetId, 10) || 0;
        return !!progressResetCfg.enabled && nonceValue !== '' && actionUrl !== '' && resetWordsetId > 0;
    }

    function buildProgressResetIconMarkup(className) {
        const cls = String(className || 'll-wordset-progress-category-reset-icon');
        return '<svg class="' + escapeHtml(cls) + '" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            + ' fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"'
            + ' aria-hidden="true" focusable="false">'
            + '<circle cx="12" cy="12" r="9"></circle>'
            + '<path d="M9 9l6 6"></path>'
            + '<path d="M15 9l-6 6"></path>'
            + '</svg>';
    }

    function buildProgressSortIconMarkup(direction) {
        const dir = String(direction || 'both');
        if (dir === 'asc') {
            return '<svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg"><path d="M8 13V3" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M5.5 5.5L8 3l2.5 2.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        }
        if (dir === 'desc') {
            return '<svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg"><path d="M8 3v10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/><path d="M5.5 10.5L8 13l2.5-2.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        }
        return '<svg viewBox="0 0 16 16" xmlns="http://www.w3.org/2000/svg"><path d="M8 2.5v11" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M5.8 5L8 2.7 10.2 5" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/><path d="M5.8 11L8 13.3 10.2 11" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }

    function getProgressSummaryCounts() {
        const words = Array.isArray(analytics.words) ? analytics.words : [];
        let starredCount = 0;
        words.forEach(function (row) {
            if (isWordStarred(row.id)) {
                starredCount += 1;
            }
        });
        const summary = (analytics.summary && typeof analytics.summary === 'object') ? analytics.summary : {};
        const mastered = Math.max(0, parseInt(summary.mastered_words, 10) || 0);
        const studiedTotal = Math.max(0, parseInt(summary.studied_words, 10) || 0);
        const studied = Math.max(0, studiedTotal - mastered);
        const newWords = Math.max(0, parseInt(summary.new_words, 10) || 0);
        const hard = Math.max(0, parseInt(summary.hard_words, 10) || 0);
        const starred = Math.max(starredCount, Math.max(0, parseInt(summary.starred_words, 10) || 0));
        return {
            mastered: mastered,
            studied: studied,
            studiedTotal: studiedTotal,
            newWords: newWords,
            starred: starred,
            hard: hard,
            older: Math.max(0, parseInt(summary.older_words, 10) || 0)
        };
    }

    function buildProgressScopeText() {
        const scope = (analytics.scope && typeof analytics.scope === 'object') ? analytics.scope : {};
        const count = Math.max(0, parseInt(scope.category_count, 10) || 0);
        const template = (scope.mode === 'selected')
            ? (i18n.analyticsScopeSelected || '')
            : (i18n.analyticsScopeAll || '');
        return formatTemplate(template, [count]);
    }

    function analyticsStatusLabel(status) {
        if (status === 'mastered') { return i18n.analyticsWordStatusMastered || ''; }
        if (status === 'studied') { return i18n.analyticsWordStatusStudied || ''; }
        return i18n.analyticsWordStatusNew || '';
    }

    function categoryMetaById(categoryId) {
        const cid = parseInt(categoryId, 10) || 0;
        if (!cid) { return null; }
        for (let idx = 0; idx < categories.length; idx += 1) {
            const cat = categories[idx] || {};
            if ((parseInt(cat.id, 10) || 0) === cid) {
                return {
                    id: cid,
                    label: categoryDisplayLabel(cat),
                    name: String(cat.name || ''),
                    url: String(cat.url || ''),
                    preview: Array.isArray(cat.preview) ? cat.preview.slice(0, 2) : []
                };
            }
        }
        const rows = Array.isArray(analytics.categories) ? analytics.categories : [];
        for (let idx = 0; idx < rows.length; idx += 1) {
            const row = rows[idx] || {};
            if ((parseInt(row.id, 10) || 0) === cid) {
                return {
                    id: cid,
                    label: String(row.label || ''),
                    name: String(row.label || ''),
                    url: String(row.url || ''),
                    preview: []
                };
            }
        }
        return null;
    }

    function getQueuePreviewItems(categoryIds, limit) {
        const maxItems = Math.max(1, parseInt(limit, 10) || 2);
        const items = [];
        const seen = {};
        const ids = uniqueIntList(categoryIds || []);
        ids.forEach(function (catId) {
            if (items.length >= maxItems) { return; }
            const meta = categoryMetaById(catId);
            const preview = (meta && Array.isArray(meta.preview)) ? meta.preview : [];
            preview.forEach(function (rawItem) {
                if (items.length >= maxItems) { return; }
                const entry = (rawItem && typeof rawItem === 'object') ? rawItem : {};
                const type = (String(entry.type || '').toLowerCase() === 'image' && String(entry.url || '').trim() !== '')
                    ? 'image'
                    : 'text';
                if (type === 'image') {
                    const url = String(entry.url || '').trim();
                    if (!url) { return; }
                    const key = 'img:' + url;
                    if (seen[key]) { return; }
                    seen[key] = true;
                    items.push({
                        type: 'image',
                        url: url,
                        alt: String(entry.alt || '')
                    });
                    return;
                }
                const label = String(entry.label || '').trim();
                if (!label) { return; }
                const key = 'txt:' + label;
                if (seen[key]) { return; }
                seen[key] = true;
                items.push({
                    type: 'text',
                    label: label
                });
            });
        });
        return items;
    }

    function scheduleUniformQueueItemWidth() {
        if (!$settingsQueueList.length) { return; }
        clearTimeout(queueItemWidthTimer);
        queueItemWidthTimer = window.setTimeout(function () {
            const $rows = $settingsQueueList.find('.ll-wordset-queue-item');
            if (!$rows.length) {
                $settingsQueueList.css('--ll-wordset-queue-item-width', '');
                return;
            }

            $settingsQueueList.css('--ll-wordset-queue-item-width', 'fit-content');
            let maxWidth = 0;
            $rows.each(function () {
                const rowWidth = Math.ceil($(this).outerWidth() || 0);
                if (rowWidth > maxWidth) {
                    maxWidth = rowWidth;
                }
            });
            if (!Number.isFinite(maxWidth) || maxWidth <= 0) {
                return;
            }

            const listWidth = Math.max(0, Math.floor($settingsQueueList.innerWidth() || 0));
            if (listWidth > 0) {
                maxWidth = Math.min(maxWidth, listWidth);
            }
            $settingsQueueList.css('--ll-wordset-queue-item-width', String(maxWidth) + 'px');
        }, 70);
    }

    function analyticsWordDifficulty(row) {
        return Math.max(0, parseInt(row && row.difficulty_score, 10) || 0);
    }

    function analyticsWordIsDifficult(row) {
        const status = analyticsWordStatus(row);
        if (status === 'new') { return false; }
        return analyticsWordDifficulty(row) >= HARD_WORD_DIFFICULTY_THRESHOLD;
    }

    function analyticsWordStatus(row) {
        const status = String(row && row.status || '').trim().toLowerCase();
        if (status === 'mastered' || status === 'studied' || status === 'new') {
            return status;
        }
        return 'new';
    }

    function analyticsWordSeen(row) {
        return Math.max(0, parseInt(row && row.total_coverage, 10) || 0);
    }

    function analyticsWordWrong(row) {
        return Math.max(0, parseInt(row && row.incorrect, 10) || 0);
    }

    function analyticsWordLastTimestamp(row) {
        const parsed = parseMysqlUtcDate(row && (row.last_reviewed_at || row.last_seen_at));
        return parsed ? parsed.getTime() : 0;
    }

    function analyticsFormatRangeLabel(min, max) {
        const start = Math.max(0, parseInt(min, 10) || 0);
        const end = Math.max(start, parseInt(max, 10) || 0);
        return (start === end) ? String(start) : (String(start) + '-' + String(end));
    }

    function analyticsBuildNumericRanges(values, targetCount) {
        const nums = (Array.isArray(values) ? values : []).map(function (value) {
            return Math.max(0, parseInt(value, 10) || 0);
        });
        if (!nums.length) { return []; }
        nums.sort(function (left, right) {
            return left - right;
        });

        const frequencies = [];
        nums.forEach(function (value) {
            const last = frequencies.length ? frequencies[frequencies.length - 1] : null;
            if (last && last.value === value) {
                last.count += 1;
                return;
            }
            frequencies.push({
                value: value,
                count: 1
            });
        });

        return analyticsBuildNumericRangesFromFrequencies(frequencies, targetCount);
    }

    function analyticsBuildNumericRangesFromFrequencies(frequencyInput, targetCount) {
        const count = Math.max(1, parseInt(targetCount, 10) || 5);
        const frequencies = (Array.isArray(frequencyInput) ? frequencyInput : []).map(function (entry) {
            const item = (entry && typeof entry === 'object') ? entry : {};
            return {
                value: Math.max(0, parseInt(item.value, 10) || 0),
                count: Math.max(0, parseInt(item.count, 10) || 0)
            };
        }).filter(function (entry) {
            return entry.count > 0;
        }).sort(function (left, right) {
            return left.value - right.value;
        });

        if (!frequencies.length) {
            return [];
        }

        if (frequencies.length === 1) {
            const only = frequencies[0];
            return [{
                value: String(only.value) + ':' + String(only.value),
                label: String(only.value),
                count: only.count
            }];
        }

        const ranges = [];
        const bucketCount = Math.min(count, frequencies.length);
        let startIndex = 0;
        let remainingTotal = frequencies.reduce(function (sum, entry) {
            return sum + Math.max(0, parseInt(entry.count, 10) || 0);
        }, 0);

        for (let bucketIndex = 0; bucketIndex < bucketCount && startIndex < frequencies.length; bucketIndex += 1) {
            const bucketsLeft = bucketCount - bucketIndex;
            let endIndex = startIndex;
            let rangeCount = 0;

            if (bucketsLeft === 1) {
                for (endIndex = startIndex; endIndex < frequencies.length; endIndex += 1) {
                    rangeCount += frequencies[endIndex].count;
                }
                endIndex = frequencies.length - 1;
            } else {
                const bucketTarget = Math.max(1, Math.ceil(remainingTotal / bucketsLeft));
                for (endIndex = startIndex; endIndex < frequencies.length; endIndex += 1) {
                    rangeCount += frequencies[endIndex].count;
                    const distinctRemaining = frequencies.length - endIndex - 1;
                    const bucketsRemaining = bucketsLeft - 1;
                    const reachedTarget = rangeCount >= bucketTarget;
                    const mustReserveDistinctValues = distinctRemaining <= bucketsRemaining;

                    if ((reachedTarget && distinctRemaining >= bucketsRemaining) || mustReserveDistinctValues) {
                        break;
                    }
                }
            }

            const start = frequencies[startIndex].value;
            const end = frequencies[endIndex].value;
            ranges.push({
                value: String(start) + ':' + String(end),
                label: analyticsFormatRangeLabel(start, end),
                count: rangeCount
            });
            remainingTotal = Math.max(0, remainingTotal - rangeCount);
            startIndex = endIndex + 1;
        }
        return ranges;
    }

    function analyticsParseRangeToken(token) {
        const raw = String(token || '').trim();
        const match = raw.match(/^(-?\d+):(-?\d+)$/);
        if (!match) { return null; }
        const min = parseInt(match[1], 10);
        const max = parseInt(match[2], 10);
        if (!Number.isFinite(min) || !Number.isFinite(max)) { return null; }
        return {
            min: Math.min(min, max),
            max: Math.max(min, max)
        };
    }

    function analyticsWordMatchesRange(value, token) {
        const range = analyticsParseRangeToken(token);
        if (!range) { return true; }
        const number = Math.max(0, parseInt(value, 10) || 0);
        return number >= range.min && number <= range.max;
    }

    function normalizeSummaryFilter(value) {
        const key = String(value || '').trim().toLowerCase();
        if ((key === 'starred' && !allowStars) || (key === 'older' && !allowDueReview)) { return ''; }
        if (['mastered', 'studied', 'new', 'starred', 'hard', 'older'].indexOf(key) !== -1) {
            return key;
        }
        return '';
    }

    function buildProgressWordRequestFilter() {
        if (isGenderProgressViewActive()) {
            return null;
        }

        const summary = normalizeSummaryFilter(analyticsSummaryFilter);
        const search = String(analyticsWordSearchQuery || '').trim();
        const categoryIds = uniqueIntList(analyticsWordCategoryFilterIds || []);
        const columnFilters = {};
        ['star', 'part_of_speech', 'status', 'last', 'difficulty', 'seen', 'wrong'].forEach(function (key) {
            if (key === 'star' && !allowStars) { return; }
            const values = normalizeFilterSelectionList(analyticsWordColumnFilters[key] || []);
            if (values.length) {
                columnFilters[key] = values;
            }
        });

        const hasColumnFilters = Object.keys(columnFilters).length > 0;
        if (!summary && !search && !categoryIds.length && !hasColumnFilters) {
            return null;
        }

        return {
            summary: summary,
            search: search,
            category_ids: categoryIds,
            column_filters: columnFilters
        };
    }

    function getProgressWordRequestFilterKey(filterPayload) {
        if (!filterPayload) {
            return '';
        }

        return JSON.stringify(filterPayload);
    }

    function getCurrentProgressWordRequestFilterKey() {
        return getProgressWordRequestFilterKey(buildProgressWordRequestFilter());
    }

    function progressAllFilteredSelectionIsActive() {
        const currentKey = getCurrentProgressSelectionFilterKey();
        return !!(
            currentKey &&
            progressSelectedAllWordFilterKey &&
            progressSelectedAllWordFilterKey === currentKey
        );
    }

    function progressWordFilterRefreshIsPending() {
        return progressWordPendingFilterKey !== null && progressWordPendingFilterKey === getCurrentProgressWordRequestFilterKey();
    }

    function clearProgressAllFilteredSelection() {
        progressSelectedAllWordFilterKey = '';
        progressSelectedAllWordCount = 0;
        progressSelectedAllWordCountIsExact = false;
        progressSelectedAllWordCountPending = false;
    }

    function progressSelectionLaunchSpecSignature(spec) {
        const value = (spec && typeof spec === 'object') ? spec : {};
        return JSON.stringify([
            normalizeMode(value.mode || '') || 'practice',
            String(value.filterKey || ''),
            value.includeHidden ? 1 : 0,
            uniqueIntList(value.requestCategoryIds || []),
            uniqueIntList(value.launchCategoryIds || [])
        ]);
    }

    function progressSelectionWordIdsSnapshotSignature(filterKey, includeHidden, requestCategoryIds) {
        return JSON.stringify([
            String(filterKey || ''),
            includeHidden ? 1 : 0,
            uniqueIntList(requestCategoryIds || [])
        ]);
    }

    function progressSelectionWordIdsSnapshotSignatureForSpec(spec) {
        const value = (spec && typeof spec === 'object') ? spec : {};
        return progressSelectionWordIdsSnapshotSignature(
            value.filterKey,
            !!value.includeHidden,
            value.requestCategoryIds || []
        );
    }

    function progressWordFilterDependsOnTime(filterPayload) {
        const filter = (filterPayload && typeof filterPayload === 'object') ? filterPayload : {};
        if (normalizeSummaryFilter(filter.summary) === 'older') { return true; }
        const lastFilters = filter.column_filters && filter.column_filters.last;
        return normalizeFilterSelectionList(lastFilters || []).some(function (value) {
            return ['24h', '7d', '30d', 'older'].indexOf(value) !== -1;
        });
    }

    function progressWordIdsSnapshotIsFresh(filterPayload) {
        if (!progressWordFilterDependsOnTime(filterPayload)) { return true; }
        if (progressWordIdsSnapshotRequestedAt === null) { return false; }
        const age = Date.now() - progressWordIdsSnapshotRequestedAt;
        return age >= 0 && age < PROGRESS_ANALYTICS_RETURN_REFRESH_MS;
    }

    function progressSelectionLaunchSpecIsCurrent(spec) {
        if (!spec || typeof spec !== 'object' || !progressAllFilteredSelectionIsActive()) {
            return false;
        }
        const currentSpec = buildProgressAllFilteredSelectionLaunchSpec(spec.mode);
        return !!currentSpec
            && progressSelectionLaunchSpecSignature(currentSpec) === progressSelectionLaunchSpecSignature(spec);
    }

    function renderProgressSelectionLaunchState() {
        const state = progressSelectionLaunchBusy
            ? 'loading'
            : (progressSelectionLaunchRetrySpec ? 'error' : '');

        if ($progressSelectionBar.length) {
            $progressSelectionBar
                .attr('aria-busy', state === 'loading' ? 'true' : 'false')
                .attr('data-ll-wordset-progress-launch-stage', state === 'loading' ? progressSelectionLaunchStage : '');
        }
        if ($progressSelectionModeButtons.length) {
            $progressSelectionModeButtons.each(function () {
                const $button = $(this);
                const buttonMode = normalizeMode($button.attr('data-mode') || '');
                const isActive = state === 'loading' && buttonMode === progressSelectionLaunchMode;
                $button
                    .toggleClass('is-loading', isActive)
                    .attr('aria-busy', isActive ? 'true' : 'false');
            });
        }
        if (!$progressSelectionLaunchFeedback.length) {
            return;
        }

        $progressSelectionLaunchFeedback
            .prop('hidden', state === '')
            .toggleClass('is-loading', state === 'loading')
            .toggleClass('is-error', state === 'error');
        if ($progressSelectionLaunchMessage.length) {
            $progressSelectionLaunchMessage.text(state === 'loading'
                ? (i18n.analyticsLoading || '')
                : (state === 'error' ? (i18n.selectionLaunchError || i18n.analyticsUnavailable || '') : ''));
        }
        if ($progressSelectionLaunchRetry.length) {
            $progressSelectionLaunchRetry.prop('hidden', state !== 'error');
        }
    }

    function refreshProgressSelectionLaunchControls() {
        syncProgressSelectionControls(buildProgressWordRowsForDisplay());
        renderProgressSelectionLaunchState();
    }

    function setProgressSelectionLaunchState(state, spec) {
        const normalizedState = String(state || '');
        progressSelectionLaunchBusy = normalizedState === 'loading';
        progressSelectionLaunchMode = progressSelectionLaunchBusy
            ? (normalizeMode(spec && spec.mode || '') || 'practice')
            : '';
        if (!progressSelectionLaunchBusy) {
            progressSelectionLaunchStage = '';
        }
        progressSelectionLaunchRetrySpec = normalizedState === 'error' && spec
            ? Object.assign({}, spec, {
                filterPayload: Object.assign({}, spec.filterPayload || {}),
                requestCategoryIds: uniqueIntList(spec.requestCategoryIds || []),
                launchCategoryIds: uniqueIntList(spec.launchCategoryIds || [])
            })
            : null;
        refreshProgressSelectionLaunchControls();
    }

    function setProgressSelectionLaunchStage(stage) {
        if (!progressSelectionLaunchBusy) {
            return;
        }
        const normalizedStage = String(stage || '').trim().toLowerCase();
        progressSelectionLaunchStage = ['ids', 'plan', 'hydrate', 'commit'].indexOf(normalizedStage) !== -1
            ? normalizedStage
            : '';
        renderProgressSelectionLaunchState();
    }

    function invalidateProgressWordIdsSnapshot() {
        progressWordIdsSnapshotSignature = '';
        progressWordIdsSnapshotGeneration += 1;
        progressWordIdsSnapshotRequestedAt = null;
    }

    function cancelProgressSelectionLaunch(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const request = progressSelectionLaunchRequest;
        const cleanup = progressSelectionLaunchCleanup;
        const reservedFlashcardLaunchToken = progressSelectionFlashcardLaunchToken;
        unbindProgressSelectionLaunchDismissHandlers();
        progressSelectionLaunchToken += 1;
        progressSelectionFlashcardLaunchToken = 0;
        progressSelectionLaunchRequest = null;
        progressSelectionLaunchBusy = false;
        progressSelectionLaunchMode = '';
        progressSelectionLaunchStage = '';
        progressSelectionLaunchRetrySpec = null;
        progressSelectionLaunchCleanup = null;
        if (
            !opts.skipFlashcardLaunchCancel
            && reservedFlashcardLaunchToken
            && flashcardLaunchIsCurrent(reservedFlashcardLaunchToken)
        ) {
            cancelFlashcardLaunch({ skipProgressCleanup: true });
        }
        if (request && typeof request.abort === 'function') {
            try { request.abort(); } catch (_) { /* no-op */ }
        }
        if (typeof cleanup === 'function') {
            try { cleanup(); } catch (_) { /* no-op */ }
        }
        refreshProgressSelectionLaunchControls();
    }

    function unbindProgressSelectionLaunchDismissHandlers() {
        const closeButton = document.getElementById('ll-tools-close-flashcard');
        if (closeButton && progressSelectionLaunchDismissClickHandler) {
            closeButton.removeEventListener('click', progressSelectionLaunchDismissClickHandler, true);
        }
        if (progressSelectionLaunchDismissKeyHandler) {
            document.removeEventListener('keydown', progressSelectionLaunchDismissKeyHandler, true);
        }
        progressSelectionLaunchDismissClickHandler = null;
        progressSelectionLaunchDismissKeyHandler = null;
    }

    function bindProgressSelectionLaunchDismissHandlers(token) {
        unbindProgressSelectionLaunchDismissHandlers();
        const closeButton = document.getElementById('ll-tools-close-flashcard');
        progressSelectionLaunchDismissClickHandler = function (evt) {
            if (token !== progressSelectionLaunchToken || !progressSelectionLaunchBusy) {
                return;
            }
            evt.preventDefault();
            evt.stopImmediatePropagation();
            cancelProgressSelectionLaunch();
        };
        progressSelectionLaunchDismissKeyHandler = function (evt) {
            if (
                token !== progressSelectionLaunchToken
                || !progressSelectionLaunchBusy
                || String(evt.key || '') !== 'Escape'
            ) {
                return;
            }
            evt.preventDefault();
            evt.stopImmediatePropagation();
            cancelProgressSelectionLaunch();
        };
        if (closeButton) {
            closeButton.addEventListener('click', progressSelectionLaunchDismissClickHandler, true);
        }
        document.addEventListener('keydown', progressSelectionLaunchDismissKeyHandler, true);
    }

    function getProgressAllFilteredSelectionCount() {
        if (!progressAllFilteredSelectionIsActive()) {
            return 0;
        }
        const pagination = getProgressWordPagination();
        const total = Math.max(0, parseInt(pagination.total, 10) || 0);
        if (!progressSelectedAllWordCountIsExact
            && progressWordRequestFilterKey === getCurrentProgressWordRequestFilterKey()
            && !progressWordFilterRefreshIsPending() && !progressAnalyticsLoading && !progressAnalyticsFailed) {
            progressSelectedAllWordCount = total;
            progressSelectedAllWordCountPending = false;
        }
        return Math.max(0, parseInt(progressSelectedAllWordCount, 10) || 0);
    }

    function getCurrentProgressSelectionFilterKey() {
        return getCurrentProgressWordRequestFilterKey() || ALL_PROGRESS_WORDS_FILTER_KEY;
    }

    function progressSelectionLaunchRequestTimeoutMs(wordCount) {
        const normalizedWordCount = Math.max(0, parseInt(wordCount, 10) || 0);
        if (normalizedWordCount < LARGE_PROGRESS_SELECTION_WORD_COUNT) {
            return SELECTION_LAUNCH_REQUEST_TIMEOUT_MS;
        }

        // Cold exact-ID, planning, and first-chunk payload reads can each take
        // longer than the normal request deadline for production-sized filters.
        // Keep the scope bounded, but give those large launches time to finish.
        return Math.min(120000, Math.max(
            SELECTION_LAUNCH_REQUEST_TIMEOUT_MS,
            SELECTION_LAUNCH_REQUEST_TIMEOUT_MS * 3
        ));
    }

    function getProgressAllFilteredLaunchCategoryIds() {
        const filteredCategoryIds = uniqueIntList(analyticsWordCategoryFilterIds || []);
        if (filteredCategoryIds.length) {
            return filteredCategoryIds.filter(function (id) {
                return categoryIdIsLaunchable(id);
            });
        }
        if (analytics && analytics.scope && Array.isArray(analytics.scope.category_ids) && analytics.scope.category_ids.length) {
            return uniqueIntList(analytics.scope.category_ids).filter(function (id) {
                return categoryIdIsLaunchable(id);
            });
        }
        return getVisibleCategoryIds().filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
    }

    function appendProgressWordRequestFilter(requestData, filterPayload) {
        if (!requestData || typeof requestData !== 'object' || !filterPayload) {
            return;
        }

        requestData.word_filter = JSON.stringify(filterPayload);
    }

    function resetProgressTableFilters() {
        analyticsSummaryFilter = '';
        analyticsWordCategoryFilterIds = [];
        Object.keys(analyticsWordColumnFilters).forEach(function (key) {
            analyticsWordColumnFilters[key] = [];
        });
        closeProgressFilterPops('');
        clearProgressSelection();
    }

    function setProgressTableSortDefaults(mode) {
        const normalized = normalizeProgressDisplayMode(mode);
        if (normalized === 'gender') {
            analyticsWordSort = { key: 'difficulty', direction: 'asc' };
            analyticsCategorySort = { key: 'progress', direction: 'asc' };
            return;
        }
        analyticsWordSort = { key: '', direction: '' };
        analyticsCategorySort = { key: '', direction: '' };
    }

    function summaryFilterLabel(key) {
        const normalized = normalizeSummaryFilter(key);
        if (normalized === 'mastered') {
            return String(i18n.analyticsMastered || '');
        }
        if (normalized === 'studied') {
            return String(i18n.analyticsStudied || '');
        }
        if (normalized === 'new') {
            return String(i18n.analyticsNew || '');
        }
        if (normalized === 'starred') {
            return String(i18n.analyticsStarred || '');
        }
        if (normalized === 'hard') {
            return String(i18n.analyticsHard || '');
        }
        if (normalized === 'older') {
            return String(i18n.analyticsOlder || '');
        }
        return '';
    }

    function hasActiveWordColumnFilters() {
        return Object.keys(analyticsWordColumnFilters).some(function (key) {
            return normalizeFilterSelectionList(analyticsWordColumnFilters[key]).length > 0;
        });
    }

    function getProgressSelectAllContextLabel() {
        const summaryKey = normalizeSummaryFilter(analyticsSummaryFilter);
        if (summaryKey) {
            return summaryFilterLabel(summaryKey);
        }
        const hasSearch = String(analyticsWordSearchQuery || '').trim() !== '';
        const hasCategoryFilter = Array.isArray(analyticsWordCategoryFilterIds) && analyticsWordCategoryFilterIds.length > 0;
        if (hasSearch || hasCategoryFilter || hasActiveWordColumnFilters()) {
            return String(i18n.analyticsSelectAllContextFiltered || '');
        }
        return '';
    }

    function syncProgressSelectionOptions() {
        if (!$progressSelectionSelect.length) { return; }
        const hasFilter = !!getProgressSelectAllContextLabel();
        const optionKey = hasFilter ? 'filtered' : 'all';
        if ($progressSelectionSelect.attr('data-options-scope') === optionKey) { return; }
        $progressSelectionSelect.empty().attr('data-options-scope', optionKey);
        $('<option>', { value: '', text: i18n.analyticsSelect || '', disabled: true }).appendTo($progressSelectionSelect);
        $('<option>', { value: 'all', text: i18n.analyticsSelectAll || '' }).appendTo($progressSelectionSelect);
        if (hasFilter) {
            $('<option>', { value: 'filtered', text: i18n.analyticsSelectFiltered || '' }).appendTo($progressSelectionSelect);
        }
        ['mastered', 'studied', 'new', 'starred', 'hard', 'older'].forEach(function (key) {
            $('<option>', { value: key, text: summaryFilterLabel(key) }).appendTo($progressSelectionSelect);
        });
        $progressSelectionSelect.val('');
    }

    function selectProgressMatchingWords(rows) {
        const ids = uniqueIntList((Array.isArray(rows) ? rows : []).map(function (row) { return row.id; }));
        const pagination = getProgressWordPagination();
        const total = Math.max(0, parseInt(pagination.total, 10) || 0);
        // A complete unfiltered page can use the existing explicit-ID launch.
        // Paged scopes retain a selection descriptor until bounded launch lookup.
        if (isGenderProgressViewActive() || (!getCurrentProgressWordRequestFilterKey() && !pagination.hasMore && ids.length === total)) {
            progressSelectedWordIds = ids;
            clearProgressAllFilteredSelection();
            return;
        }
        progressSelectedWordIds = [];
        progressSelectedAllWordFilterKey = getCurrentProgressSelectionFilterKey();
        progressSelectedAllWordCountIsExact = false;
        progressSelectedAllWordCountPending = false;
        progressSelectedAllWordCount = total;
    }

    function requestProgressMatchingSelection() {
        progressPendingSelectionFilterKey = getCurrentProgressSelectionFilterKey();
        // Gender filters are local to the eligible rows. Other filters can
        // launch through the ID-only path without waiting for table analytics.
        if (isGenderProgressViewActive()) { return; }
        progressSelectedWordIds = [];
        progressSelectedAllWordFilterKey = progressPendingSelectionFilterKey;
        progressSelectedAllWordCount = 0;
        progressSelectedAllWordCountIsExact = false;
        progressSelectedAllWordCountPending = true;
        if (progressAnalyticsLoaded && !progressAnalyticsFailed
            && !String(analyticsWordSearchQuery || '').trim()
            && !analyticsWordCategoryFilterIds.length && !hasActiveWordColumnFilters()) {
            const key = normalizeSummaryFilter(analyticsSummaryFilter);
            const counts = getProgressSummaryCounts();
            progressSelectedAllWordCount = key
                ? counts[key === 'new' ? 'newWords' : key]
                : Math.max(0, parseInt(analytics.summary && analytics.summary.total_words, 10) || 0);
            progressSelectedAllWordCountPending = false;
        }
    }

    function selectProgressWordGroup(value) {
        const key = String(value || '');
        if (key !== 'all' && key !== 'filtered' && !normalizeSummaryFilter(key)) { return; }
        if (key === 'filtered' && !getProgressSelectAllContextLabel()) { return; }
        clearProgressSelection();
        if (key !== 'filtered') {
            resetProgressTableFilters();
            analyticsWordSearchQuery = '';
            $progressWordSearchInput.val('');
            if (key !== 'all' && isGenderProgressViewActive()) {
                analyticsProgressMode = '';
                setProgressTableSortDefaults('');
            }
            analyticsSummaryFilter = normalizeSummaryFilter(key);
        }
        requestProgressMatchingSelection();
        renderProgressSummary();
        renderProgressWordColumnFilterOptions();
        renderProgressCategoryFilterOptions();
        renderProgressFilterTriggerStates();
        setProgressTab('words', { skipRender: true });
        scheduleProgressWordTableRender({ showLoading: false });
    }

    function clearProgressSelection() {
        progressPendingSelectionFilterKey = null;
        cancelProgressSelectionLaunch();
        if (!progressSelectedWordIds.length && !progressSelectedAllWordFilterKey && progressSelectedAllWordCount <= 0) {
            return;
        }
        progressSelectedWordIds = [];
        clearProgressAllFilteredSelection();
    }

    function triggerProgressKpiFeedback($button) {
        if (!$button || !$button.length) { return; }
        const $cards = $progressSummary.find('[data-ll-wordset-progress-kpi-filter]');
        $cards.removeClass('is-click-feedback');
        if ($button[0]) {
            // Force reflow so repeated clicks still replay the animation.
            void $button[0].offsetWidth;
        }
        $button.addClass('is-click-feedback');
        clearTimeout(progressKpiFeedbackTimer);
        progressKpiFeedbackTimer = setTimeout(function () {
            $button.removeClass('is-click-feedback');
        }, 280);
    }

    function triggerProgressWordFilterAnimation() {
        if (!$progressWordTableWrap.length) { return; }
        clearTimeout(progressWordTableFxTimer);
        $progressWordTableWrap.removeClass('is-filtering');
        if ($progressWordTableWrap[0]) {
            // Force reflow so repeated clicks still replay the animation.
            void $progressWordTableWrap[0].offsetWidth;
        }
        $progressWordTableWrap.addClass('is-filtering');
        progressWordTableFxTimer = setTimeout(function () {
            $progressWordTableWrap.removeClass('is-filtering');
        }, 300);
    }

    function analyticsWordMatchesDifficultyFilter(row, filterValue) {
        const token = String(filterValue || '').trim().toLowerCase();
        if (!token) { return true; }
        if (token === 'hard') {
            return analyticsWordIsDifficult(row);
        }
        return analyticsWordMatchesRange(analyticsWordDifficulty(row), token);
    }

    function analyticsWordMatchesGenderValueFilter(row, filterValue) {
        const token = String(filterValue || '').trim().toLowerCase();
        if (!token) { return true; }
        return analyticsWordGenderLabelKey(row) === token;
    }

    function analyticsWordMatchesGenderLevelFilter(row, filterValue) {
        const token = String(filterValue || '').trim().toLowerCase();
        if (!token) { return true; }
        return analyticsWordGenderLevelKey(row) === token;
    }

    function analyticsWordMatchesPartOfSpeechFilter(row, filterValue) {
        const token = String(filterValue || '').trim().toLowerCase();
        if (!token) { return true; }
        return analyticsWordPartOfSpeechSlug(row) === token;
    }

    function analyticsWordMatchesStarFilter(row, filterValue) {
        const token = String(filterValue || '').trim().toLowerCase();
        if (!token) { return true; }
        const isStarred = isWordStarred(parseInt(row && row.id, 10) || 0);
        if (token === 'starred') {
            return isStarred;
        }
        if (token === 'unstarred') {
            return !isStarred;
        }
        return true;
    }

    function normalizeFilterSelectionList(values) {
        const seen = {};
        const list = Array.isArray(values) ? values : [values];
        return list.map(function (value) {
            return String(value || '').trim();
        }).filter(function (value) {
            if (!value || value === 'all' || seen[value]) { return false; }
            seen[value] = true;
            return true;
        });
    }

    function normalizeProgressFilterOptionCount(value) {
        return Math.max(0, parseInt(value, 10) || 0);
    }

    function buildProgressFilterOptionAriaLabel(label, count) {
        const text = String(label || '').trim();
        if (text === '') {
            return '';
        }
        const normalizedCount = normalizeProgressFilterOptionCount(count);
        return text + ' (' + String(normalizedCount) + ')';
    }

    function getProgressWordFilterCounts() {
        return (analytics && analytics.wordFilterCounts && typeof analytics.wordFilterCounts === 'object')
            ? analytics.wordFilterCounts
            : {};
    }

    function getProgressWordFilterCountMap(key) {
        const counts = getProgressWordFilterCounts();
        const map = counts && counts[key] && typeof counts[key] === 'object' && !Array.isArray(counts[key])
            ? counts[key]
            : null;
        return map;
    }

    function getProgressWordFilterCount(map, value) {
        if (!map || typeof map !== 'object') {
            return null;
        }
        const key = String(value);
        if (!Object.prototype.hasOwnProperty.call(map, key)) {
            return null;
        }
        return normalizeProgressFilterOptionCount(map[key]);
    }

    function getProgressPartOfSpeechFilterCountOptions() {
        const counts = getProgressWordFilterCounts();
        const options = Array.isArray(counts.part_of_speech) ? counts.part_of_speech : [];
        if (!options.length) {
            return null;
        }
        return options.map(function (entry) {
            const item = (entry && typeof entry === 'object') ? entry : {};
            const value = String(item.value || '').trim();
            const label = String(item.label || value).trim();
            if (!value || !label) { return null; }
            return {
                value: value,
                label: label,
                count: normalizeProgressFilterOptionCount(item.count)
            };
        }).filter(Boolean);
    }

    function getProgressNumericFilterCounts(key) {
        const counts = getProgressWordFilterCounts();
        const source = counts && counts[key] && typeof counts[key] === 'object' ? counts[key] : null;
        if (!source || !Array.isArray(source.frequencies)) {
            return null;
        }
        const normalized = {
            hard: normalizeProgressFilterOptionCount(source.hard),
            frequencies: source.frequencies.map(function (entry) {
                const item = (entry && typeof entry === 'object') ? entry : {};
                return {
                    value: Math.max(0, parseInt(item.value, 10) || 0),
                    count: normalizeProgressFilterOptionCount(item.count)
                };
            }).filter(function (item) {
                return item.count > 0;
            })
        };
        if (!normalized.frequencies.length && normalized.hard <= 0) {
            return null;
        }
        return normalized;
    }

    function getProgressFrequencyRangeCount(frequencies, token) {
        const range = analyticsParseRangeToken(token);
        if (!range) { return 0; }
        return (Array.isArray(frequencies) ? frequencies : []).reduce(function (sum, entry) {
            const item = (entry && typeof entry === 'object') ? entry : {};
            const value = Math.max(0, parseInt(item.value, 10) || 0);
            if (value < range.min || value > range.max) {
                return sum;
            }
            return sum + normalizeProgressFilterOptionCount(item.count);
        }, 0);
    }

    function appendSelectedNumericFallbackOptionsFromCounts(key, options, numericCounts) {
        const list = Array.isArray(options) ? options.slice() : [];
        const selectedValues = normalizeFilterSelectionList(analyticsWordColumnFilters[key] || []);
        const seenValues = {};
        list.forEach(function (item) {
            const value = String(item && item.value || '').trim();
            if (value) {
                seenValues[value] = true;
            }
        });
        selectedValues.forEach(function (value) {
            if (!value || seenValues[value]) {
                return;
            }
            let option = null;
            if (key === 'difficulty' && value === 'hard') {
                const label = String(i18n.analyticsFilterDifficultyHard || '');
                option = {
                    value: value,
                    label: label,
                    count: normalizeProgressFilterOptionCount(numericCounts && numericCounts.hard),
                    iconHtml: hardWordsIconSvgMarkup(),
                    ariaLabel: buildProgressFilterOptionAriaLabel(label, normalizeProgressFilterOptionCount(numericCounts && numericCounts.hard)),
                    optionClass: 'll-wordset-progress-filter-option--hard-range'
                };
            } else if (analyticsParseRangeToken(value)) {
                const range = analyticsParseRangeToken(value);
                option = {
                    value: value,
                    label: analyticsFormatRangeLabel(range.min, range.max),
                    count: getProgressFrequencyRangeCount(numericCounts && numericCounts.frequencies, value)
                };
            }
            if (option) {
                seenValues[value] = true;
                list.push(option);
            }
        });
        return list;
    }

    function appendProgressFilterOptionLabel($row, label, count) {
        const $label = $('<span>', {
            class: 'll-wordset-progress-filter-option__label'
        }).appendTo($row);
        $('<span>', {
            class: 'll-wordset-progress-filter-option__label-text',
            text: String(label || '').trim()
        }).appendTo($label);
        $('<span>', {
            class: 'll-wordset-progress-filter-option__count',
            text: ' (' + String(normalizeProgressFilterOptionCount(count)) + ')'
        }).appendTo($label);
        return $label;
    }

    function setProgressColumnFilterCheckboxOptions($container, key, options, selectedValues) {
        if (!$container || !$container.length) { return normalizeFilterSelectionList(selectedValues); }
        const list = (Array.isArray(options) ? options : []).map(function (option) {
            const item = (option && typeof option === 'object') ? option : {};
            const value = String(item.value || '').trim();
            const label = String(item.label || value).trim();
            if (!value || !label) { return null; }
            return {
                value: value,
                label: label,
                iconHtml: String(item.iconHtml || '').trim(),
                ariaLabel: String(item.ariaLabel || buildProgressFilterOptionAriaLabel(label, item.count)).trim(),
                optionClass: String(item.optionClass || '').trim(),
                count: normalizeProgressFilterOptionCount(item.count)
            };
        }).filter(Boolean);

        const allowed = {};
        list.forEach(function (item) {
            allowed[item.value] = true;
        });
        const selected = normalizeFilterSelectionList(selectedValues).filter(function (value) {
            return !!allowed[value];
        });
        const selectedLookup = {};
        selected.forEach(function (value) {
            selectedLookup[value] = true;
        });

        $container.empty();
        list.forEach(function (item, index) {
            const inputId = 'll-wordset-progress-filter-' + key + '-' + String(index + 1);
            const $row = $('<label>', {
                class: 'll-wordset-progress-filter-option' + (item.optionClass ? (' ' + item.optionClass) : ''),
                for: inputId
            });
            $('<input>', {
                id: inputId,
                type: 'checkbox',
                'data-ll-wordset-progress-column-filter-check': key,
                'data-ll-wordset-progress-filter-value': item.value,
                checked: !!selectedLookup[item.value],
                'aria-label': item.ariaLabel
            }).appendTo($row);
            if (item.iconHtml) {
                $('<span>', {
                    class: 'll-wordset-progress-filter-option__icon',
                    'aria-hidden': 'true',
                    html: item.iconHtml
                }).appendTo($row);
            }
            appendProgressFilterOptionLabel($row, item.label, item.count);
            $container.append($row);
        });
        return selected;
    }

    function analyticsWordMatchesLastFilter(row, filterValue) {
        const key = String(filterValue || 'all');
        if (key === 'all') { return true; }
        const timestamp = isGenderProgressViewActive()
            ? analyticsWordGenderLastTimestamp(row)
            : analyticsWordLastTimestamp(row);
        if (key === 'never') {
            return timestamp <= 0;
        }
        if (timestamp <= 0) {
            return false;
        }
        const now = Date.now();
        const age = Math.max(0, now - timestamp);
        const day = 24 * 60 * 60 * 1000;
        if (key === '24h') { return age <= day; }
        if (key === '7d') { return age <= 7 * day; }
        if (key === '30d') { return age <= 30 * day; }
        if (key === 'older') { return age > 30 * day; }
        return true;
    }

    function analyticsApplyWordColumnFilters(rows, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const excludeLookup = {};
        (Array.isArray(opts.excludeKeys) ? opts.excludeKeys : [opts.excludeKey]).forEach(function (key) {
            const normalized = String(key || '').trim().toLowerCase();
            if (normalized) {
                excludeLookup[normalized] = true;
            }
        });
        const starFilters = normalizeFilterSelectionList(analyticsWordColumnFilters.star || []);
        const partOfSpeechFilters = normalizeFilterSelectionList(analyticsWordColumnFilters.part_of_speech || []);
        const statusFilters = normalizeFilterSelectionList(analyticsWordColumnFilters.status || []);
        const lastFilters = normalizeFilterSelectionList(analyticsWordColumnFilters.last || []);
        const difficultyFilters = normalizeFilterSelectionList(analyticsWordColumnFilters.difficulty || []);
        const seenFilters = normalizeFilterSelectionList(analyticsWordColumnFilters.seen || []);
        const wrongFilters = normalizeFilterSelectionList(analyticsWordColumnFilters.wrong || []);

        return (Array.isArray(rows) ? rows : []).filter(function (row) {
            if (!excludeLookup.status && statusFilters.length) {
                if (isGenderProgressViewActive()) {
                    if (!statusFilters.some(function (value) {
                        return analyticsWordMatchesGenderValueFilter(row, value);
                    })) {
                        return false;
                    }
                } else {
                    const status = String(row && row.status || 'new');
                    if (statusFilters.indexOf(status) === -1) {
                        return false;
                    }
                }
            }
            if (!excludeLookup.star && starFilters.length && !starFilters.some(function (value) {
                return analyticsWordMatchesStarFilter(row, value);
            })) {
                return false;
            }
            if (!excludeLookup.category && !analyticsWordMatchesCategoryFilter(row)) {
                return false;
            }
            if (!excludeLookup.part_of_speech && partOfSpeechFilters.length && !partOfSpeechFilters.some(function (value) {
                return analyticsWordMatchesPartOfSpeechFilter(row, value);
            })) {
                return false;
            }
            if (!excludeLookup.last && lastFilters.length && !lastFilters.some(function (value) {
                return analyticsWordMatchesLastFilter(row, value);
            })) {
                return false;
            }
            if (!excludeLookup.difficulty && difficultyFilters.length && !difficultyFilters.some(function (value) {
                return isGenderProgressViewActive()
                    ? analyticsWordMatchesGenderLevelFilter(row, value)
                    : analyticsWordMatchesDifficultyFilter(row, value);
            })) {
                return false;
            }
            if (!excludeLookup.seen && seenFilters.length && !seenFilters.some(function (value) {
                const seenCount = isGenderProgressViewActive() ? analyticsWordGenderSeen(row) : analyticsWordSeen(row);
                return analyticsWordMatchesRange(seenCount, value);
            })) {
                return false;
            }
            if (!excludeLookup.wrong && wrongFilters.length && !wrongFilters.some(function (value) {
                return analyticsWordMatchesRange(analyticsWordWrong(row), value);
            })) {
                return false;
            }
            return true;
        });
    }

    function buildProgressWordFilterContextRows(excludeKey) {
        let rows = buildProgressWordBaseRows();
        rows = analyticsApplySummaryWordFilter(rows);
        rows = analyticsApplyWordSearch(rows);
        rows = analyticsApplyWordColumnFilters(rows, {
            excludeKey: excludeKey
        });
        return rows;
    }

    function analyticsApplySummaryWordFilter(rows) {
        if (isGenderProgressViewActive()) {
            return Array.isArray(rows) ? rows.slice() : [];
        }
        const key = normalizeSummaryFilter(analyticsSummaryFilter);
        if (!key) {
            return Array.isArray(rows) ? rows.slice() : [];
        }

        return (Array.isArray(rows) ? rows : []).filter(function (row) {
            if (key === 'mastered') {
                return String(row && row.status || '') === 'mastered';
            }
            if (key === 'studied') {
                return String(row && row.status || '') === 'studied';
            }
            if (key === 'new') {
                return String(row && row.status || '') === 'new';
            }
            if (key === 'starred') {
                return isWordStarred(parseInt(row && row.id, 10) || 0);
            }
            if (key === 'hard') {
                return analyticsWordIsDifficult(row);
            }
            if (key === 'older') {
                return row.review_due ?? (!row.review_in_context && analyticsWordMatchesLastFilter(row, 'older'));
            }
            return true;
        });
    }

    function analyticsSortWordRows(rows) {
        const key = String(analyticsWordSort.key || '');
        const dir = String(analyticsWordSort.direction || '');
        if (!key || (dir !== 'asc' && dir !== 'desc')) {
            return Array.isArray(rows) ? rows.slice() : [];
        }

        const rank = { new: 0, studied: 1, mastered: 2 };
        const direction = dir === 'asc' ? 1 : -1;
        const sorted = Array.isArray(rows) ? rows.slice() : [];
        sorted.sort(function (left, right) {
            let compare = 0;
            if (key === 'word') {
                compare = localeTextCompare(String(left && left.title || ''), String(right && right.title || ''));
                if (compare === 0) {
                    compare = localeTextCompare(String(left && left.translation || ''), String(right && right.translation || ''));
                }
            } else if (key === 'category') {
                compare = localeTextCompare(analyticsWordPrimaryCategoryLabel(left), analyticsWordPrimaryCategoryLabel(right));
            } else if (key === 'part_of_speech') {
                compare = localeTextCompare(analyticsWordPartOfSpeechLabel(left), analyticsWordPartOfSpeechLabel(right));
            } else if (key === 'status') {
                if (isGenderProgressViewActive()) {
                    compare = localeTextCompare(analyticsWordGenderLabel(left), analyticsWordGenderLabel(right));
                } else {
                    compare = (rank[String(left && left.status || 'new')] || 0) - (rank[String(right && right.status || 'new')] || 0);
                }
            } else if (key === 'difficulty') {
                compare = isGenderProgressViewActive()
                    ? (analyticsWordGenderLevel(left) - analyticsWordGenderLevel(right))
                    : (analyticsWordDifficulty(left) - analyticsWordDifficulty(right));
            } else if (key === 'seen') {
                compare = isGenderProgressViewActive()
                    ? (analyticsWordGenderSeen(left) - analyticsWordGenderSeen(right))
                    : (analyticsWordSeen(left) - analyticsWordSeen(right));
            } else if (key === 'wrong') {
                compare = analyticsWordWrong(left) - analyticsWordWrong(right);
            } else if (key === 'last') {
                compare = isGenderProgressViewActive()
                    ? (analyticsWordGenderLastTimestamp(left) - analyticsWordGenderLastTimestamp(right))
                    : (analyticsWordLastTimestamp(left) - analyticsWordLastTimestamp(right));
            }
            if (compare === 0) {
                if (isGenderProgressViewActive() && key === 'difficulty') {
                    compare = analyticsWordGenderSeen(left) - analyticsWordGenderSeen(right);
                }
            }
            if (compare === 0) {
                compare = localeTextCompare(String(left && left.title || ''), String(right && right.title || ''));
            }
            return compare * direction;
        });
        return sorted;
    }

    function renderProgressWordColumnFilterOptions() {
        if (!$progressWordColumnFilterOptions.length) { return; }
        const rangeToOptions = function (ranges) {
            const options = [];
            (Array.isArray(ranges) ? ranges : []).forEach(function (range) {
                if (!range || typeof range !== 'object') { return; }
                options.push({
                    value: String(range.value || ''),
                    label: String(range.label || range.value || ''),
                    count: normalizeProgressFilterOptionCount(range.count)
                });
            });
            return options;
        };
        const appendSelectedFallbackOptions = function (key, options, baseRows) {
            const list = Array.isArray(options) ? options.slice() : [];
            const selectedValues = normalizeFilterSelectionList(analyticsWordColumnFilters[key] || []);
            const seenValues = {};
            list.forEach(function (item) {
                const value = String(item && item.value || '').trim();
                if (value) {
                    seenValues[value] = true;
                }
            });
            selectedValues.forEach(function (value) {
                if (!value || seenValues[value]) {
                    return;
                }
                let option = null;
                if (key === 'difficulty') {
                    if (value === 'hard') {
                        const label = String(i18n.analyticsFilterDifficultyHard || '');
                        option = {
                            value: value,
                            label: label,
                            count: baseRows.filter(function (row) {
                                return analyticsWordIsDifficult(row);
                            }).length,
                            iconHtml: hardWordsIconSvgMarkup(),
                            ariaLabel: buildProgressFilterOptionAriaLabel(label, baseRows.filter(function (row) {
                                return analyticsWordIsDifficult(row);
                            }).length),
                            optionClass: 'll-wordset-progress-filter-option--hard-range'
                        };
                    } else {
                        const parsedRange = analyticsParseRangeToken(value);
                        if (parsedRange) {
                            option = {
                                value: value,
                                label: analyticsFormatRangeLabel(parsedRange.min, parsedRange.max),
                                count: baseRows.filter(function (row) {
                                    return analyticsWordMatchesDifficultyFilter(row, value);
                                }).length
                            };
                        }
                    }
                } else if (key === 'seen' || key === 'wrong') {
                    const parsedRange = analyticsParseRangeToken(value);
                    if (parsedRange) {
                        option = {
                            value: value,
                            label: analyticsFormatRangeLabel(parsedRange.min, parsedRange.max),
                            count: baseRows.filter(function (row) {
                                const number = (key === 'seen')
                                    ? (isGenderProgressViewActive() ? analyticsWordGenderSeen(row) : analyticsWordSeen(row))
                                    : analyticsWordWrong(row);
                                return analyticsWordMatchesRange(number, value);
                            }).length
                        };
                    }
                }
                if (option) {
                    seenValues[value] = true;
                    list.push(option);
                }
            });
            return list;
        };

        $progressWordColumnFilterOptions.each(function () {
            const $field = $(this);
            const key = String($field.attr('data-ll-wordset-progress-column-filter-options') || '');
            if (!Object.prototype.hasOwnProperty.call(analyticsWordColumnFilters, key)) {
                return;
            }
            const rows = buildProgressWordFilterContextRows(key);
            let options = [];
            if (key === 'part_of_speech') {
                const countedOptions = getProgressPartOfSpeechFilterCountOptions();
                if (countedOptions) {
                    options = countedOptions;
                } else {
                    const partOfSpeechValues = {};
                    rows.forEach(function (row) {
                        const value = analyticsWordPartOfSpeechSlug(row);
                        const label = analyticsWordPartOfSpeechLabel(row);
                        if (!value || !label || partOfSpeechValues[value]) {
                            return;
                        }
                        partOfSpeechValues[value] = {
                            value: value,
                            label: label
                        };
                    });
                    options = Object.keys(partOfSpeechValues).sort(function (left, right) {
                        return localeTextCompare(partOfSpeechValues[left].label, partOfSpeechValues[right].label);
                    }).map(function (value) {
                        const item = partOfSpeechValues[value];
                        return $.extend({}, item, {
                            count: rows.filter(function (row) {
                                return analyticsWordMatchesPartOfSpeechFilter(row, item.value);
                            }).length
                        });
                    });
                }
            } else if (key === 'status') {
                if (isGenderProgressViewActive()) {
                    const genderValues = {};
                    rows.forEach(function (row) {
                        const keyValue = analyticsWordGenderLabelKey(row);
                        const labelValue = analyticsWordGenderLabel(row);
                        if (!keyValue || !labelValue || genderValues[keyValue]) {
                            return;
                        }
                        genderValues[keyValue] = {
                            value: keyValue,
                            label: labelValue
                        };
                    });
                    options = Object.keys(genderValues).sort(function (left, right) {
                        return localeTextCompare(genderValues[left].label, genderValues[right].label);
                    }).map(function (value) {
                        const item = genderValues[value];
                        return $.extend({}, item, {
                            count: rows.filter(function (row) {
                                return analyticsWordMatchesGenderValueFilter(row, item.value);
                            }).length
                        });
                    });
                } else {
                    options = [
                        { value: 'mastered', label: i18n.analyticsWordStatusMastered || '' },
                        { value: 'studied', label: i18n.analyticsWordStatusStudied || '' },
                        { value: 'new', label: i18n.analyticsWordStatusNew || '' }
                    ].map(function (item) {
                        const counts = getProgressWordFilterCountMap('status');
                        const counted = getProgressWordFilterCount(counts, item.value);
                        return $.extend({}, item, {
                            count: counted !== null ? counted : rows.filter(function (row) {
                                return String(row && row.status || 'new') === item.value;
                            }).length
                        });
                    });
                }
            } else if (key === 'star') {
                options = [
                    { value: 'starred', label: i18n.analyticsFilterStarredOnly || '' },
                    { value: 'unstarred', label: i18n.analyticsFilterUnstarredOnly || '' }
                ].map(function (item) {
                    const counts = getProgressWordFilterCountMap('star');
                    const counted = getProgressWordFilterCount(counts, item.value);
                    return $.extend({}, item, {
                        count: counted !== null ? counted : rows.filter(function (row) {
                            return analyticsWordMatchesStarFilter(row, item.value);
                        }).length
                    });
                });
            } else if (key === 'last') {
                options = [
                    { value: '24h', label: i18n.analyticsFilterLast24h || '' },
                    { value: '7d', label: i18n.analyticsFilterLast7d || '' },
                    { value: '30d', label: i18n.analyticsFilterLast30d || '' },
                    { value: 'older', label: i18n.analyticsFilterLastOlder || '' },
                    { value: 'never', label: i18n.analyticsFilterLastNever || '' }
                ].map(function (item) {
                    const counts = getProgressWordFilterCountMap('last');
                    const counted = getProgressWordFilterCount(counts, item.value);
                    return $.extend({}, item, {
                        count: counted !== null ? counted : rows.filter(function (row) {
                            return analyticsWordMatchesLastFilter(row, item.value);
                        }).length
                    });
                });
            } else if (key === 'difficulty') {
                if (isGenderProgressViewActive()) {
                    options = [
                        { value: 'not-started', label: i18n.analyticsGenderNotStarted || '' },
                        { value: 'level-1', label: i18n.analyticsGenderLevel1 || '' },
                        { value: 'level-2', label: i18n.analyticsGenderLevel2 || '' },
                        { value: 'level-3', label: i18n.analyticsGenderLevel3 || '' }
                    ].map(function (item) {
                        return $.extend({}, item, {
                            count: rows.filter(function (row) {
                                return analyticsWordMatchesGenderLevelFilter(row, item.value);
                            }).length
                        });
                    });
                } else {
                    const countedDifficulty = getProgressNumericFilterCounts('difficulty');
                    if (countedDifficulty) {
                        const difficultyRanges = analyticsBuildNumericRangesFromFrequencies(countedDifficulty.frequencies, 4);
                        options = rangeToOptions(difficultyRanges);
                        if (countedDifficulty.hard > 0) {
                            const hardWordsLabel = String(i18n.analyticsFilterDifficultyHard || '');
                            options.push({
                                value: 'hard',
                                label: hardWordsLabel,
                                count: countedDifficulty.hard,
                                iconHtml: hardWordsIconSvgMarkup(),
                                ariaLabel: buildProgressFilterOptionAriaLabel(hardWordsLabel, countedDifficulty.hard),
                                optionClass: 'll-wordset-progress-filter-option--hard-range'
                            });
                        }
                        options = appendSelectedNumericFallbackOptionsFromCounts(key, options, countedDifficulty);
                    } else {
                        const hardRows = rows.filter(function (row) {
                            return analyticsWordIsDifficult(row);
                        });
                        const hardValues = hardRows.map(analyticsWordDifficulty);
                        let nonHardValues = rows.filter(function (row) {
                            return !analyticsWordIsDifficult(row);
                        }).map(analyticsWordDifficulty);
                        let hardMin = 0;
                        let hardMax = 0;
                        if (hardValues.length) {
                            hardMin = Math.min.apply(null, hardValues);
                            hardMax = Math.max.apply(null, hardValues);
                            nonHardValues = nonHardValues.filter(function (value) {
                                return value < hardMin || value > hardMax;
                            });
                        }
                        const difficultyRanges = analyticsBuildNumericRanges(nonHardValues, 4);
                        options = rangeToOptions(difficultyRanges);
                        if (hardValues.length) {
                            const hardWordsLabel = String(i18n.analyticsFilterDifficultyHard || '');
                            options.push({
                                value: 'hard',
                                label: hardWordsLabel,
                                count: hardRows.length,
                                iconHtml: hardWordsIconSvgMarkup(),
                                ariaLabel: buildProgressFilterOptionAriaLabel(hardWordsLabel, hardRows.length),
                                optionClass: 'll-wordset-progress-filter-option--hard-range'
                            });
                        }
                        options = appendSelectedFallbackOptions(key, options, rows);
                    }
                }
            } else if (key === 'seen') {
                const countedSeen = getProgressNumericFilterCounts('seen');
                if (countedSeen) {
                    const seenRanges = analyticsBuildNumericRangesFromFrequencies(countedSeen.frequencies, 5);
                    options = rangeToOptions(seenRanges);
                    options = appendSelectedNumericFallbackOptionsFromCounts(key, options, countedSeen);
                } else {
                    const seenRanges = analyticsBuildNumericRanges(rows.map(function (row) {
                        return isGenderProgressViewActive() ? analyticsWordGenderSeen(row) : analyticsWordSeen(row);
                    }), 5);
                    options = rangeToOptions(seenRanges);
                    options = appendSelectedFallbackOptions(key, options, rows);
                }
            } else if (key === 'wrong') {
                const countedWrong = getProgressNumericFilterCounts('wrong');
                if (countedWrong) {
                    const wrongRanges = analyticsBuildNumericRangesFromFrequencies(countedWrong.frequencies, 5);
                    options = rangeToOptions(wrongRanges);
                    options = appendSelectedNumericFallbackOptionsFromCounts(key, options, countedWrong);
                } else {
                    const wrongRanges = analyticsBuildNumericRanges(rows.map(analyticsWordWrong), 5);
                    options = rangeToOptions(wrongRanges);
                    options = appendSelectedFallbackOptions(key, options, rows);
                }
            }
            analyticsWordColumnFilters[key] = setProgressColumnFilterCheckboxOptions(
                $field,
                key,
                options,
                analyticsWordColumnFilters[key]
            );
        });
        positionOpenProgressFilterPop();
    }

    function renderProgressCategoryFilterOptions() {
        if (!$progressCategoryFilterOptions.length) { return; }
        const rows = buildProgressWordFilterContextRows('category');
        const selectedLookup = {};
        (Array.isArray(analyticsWordCategoryFilterIds) ? analyticsWordCategoryFilterIds : []).forEach(function (id) {
            const cid = parseInt(id, 10) || 0;
            if (cid > 0) { selectedLookup[cid] = true; }
        });
        $progressCategoryFilterOptions.empty();
        const serverCategoryCounts = getProgressWordFilterCountMap('category');
        const categoryCounts = {};
        rows.forEach(function (row) {
            const categoryIds = Array.isArray(row && row.category_ids) ? row.category_ids : [];
            const seenIds = {};
            categoryIds.forEach(function (id) {
                const cid = parseInt(id, 10) || 0;
                if (cid <= 0 || seenIds[cid]) {
                    return;
                }
                seenIds[cid] = true;
                categoryCounts[cid] = (categoryCounts[cid] || 0) + 1;
            });
        });

        const sorted = categories.slice().sort(function (left, right) {
            const a = String(left && (left.translation || left.name) || '');
            const b = String(right && (right.translation || right.name) || '');
            return localeTextCompare(a, b);
        });

        sorted.forEach(function (cat) {
            const cid = parseInt(cat && cat.id, 10) || 0;
            if (!cid) { return; }
            const label = categoryDisplayLabel(cat);
            if (!label) { return; }
            const counted = getProgressWordFilterCount(serverCategoryCounts, cid);
            const count = counted !== null ? counted : (categoryCounts[cid] || 0);
            const inputId = 'll-wordset-progress-category-filter-' + String(cid);
            const $row = $('<label>', {
                class: 'll-wordset-progress-filter-option ll-wordset-progress-category-filter-option',
                for: inputId
            });
            $('<input>', {
                id: inputId,
                type: 'checkbox',
                'data-ll-wordset-progress-category-filter-check': cid,
                checked: !!selectedLookup[cid],
                'aria-label': buildProgressFilterOptionAriaLabel(label, count)
            }).appendTo($row);
            appendProgressFilterOptionLabel($row, label, count);
            $progressCategoryFilterOptions.append($row);
        });
        positionOpenProgressFilterPop();
    }

    function renderProgressFilterTriggerStates() {
        let anyActive = !!normalizeSummaryFilter(analyticsSummaryFilter);
        const $triggers = getProgressFilterTriggers();
        if (!$triggers.length) { return; }
        $triggers.each(function () {
            const $trigger = $(this);
            const key = String($trigger.attr('data-ll-wordset-progress-filter-trigger') || '');
            let hasFilter = false;
            if (key === 'category') {
                hasFilter = Array.isArray(analyticsWordCategoryFilterIds) && analyticsWordCategoryFilterIds.length > 0;
            } else if (Object.prototype.hasOwnProperty.call(analyticsWordColumnFilters, key)) {
                hasFilter = normalizeFilterSelectionList(analyticsWordColumnFilters[key]).length > 0;
            }
            if (hasFilter) {
                anyActive = true;
            }
            $trigger.toggleClass('has-filter', hasFilter);
        });
        if ($progressClearFiltersButton.length) {
            $progressClearFiltersButton.prop('hidden', !anyActive);
        }
    }

    function renderProgressSortState() {
        if (!$progressSortButtons.length) { return; }
        const activeKey = String(analyticsWordSort.key || '');
        const activeDirection = String(analyticsWordSort.direction || '');
        const nextAsc = i18n.analyticsSortAsc || '';
        const nextDesc = i18n.analyticsSortDesc || '';

        $progressSortHeaders.attr('aria-sort', 'none');
        $progressSortButtons.each(function () {
            const $button = $(this);
            const key = String($button.attr('data-ll-wordset-progress-sort') || '');
            const isActive = key !== '' && key === activeKey && (activeDirection === 'asc' || activeDirection === 'desc');
            let ariaSort = 'none';
            let direction = '';
            let indicatorDirection = 'both';
            if (isActive) {
                direction = activeDirection;
                if (direction === 'asc') {
                    ariaSort = 'ascending';
                    indicatorDirection = 'asc';
                } else if (direction === 'desc') {
                    ariaSort = 'descending';
                    indicatorDirection = 'desc';
                }
            }
            $button.toggleClass('is-active', isActive);
            $button.attr('data-direction', direction);
            $button.attr('title', (isActive && direction === 'asc') ? nextDesc : nextAsc);
            $button.find('.ll-wordset-progress-sort-indicator').html(buildProgressSortIconMarkup(indicatorDirection));
            $button.closest('[data-ll-wordset-progress-sort-th]').attr('aria-sort', ariaSort);
        });
    }

    function renderProgressCategorySortState() {
        if (!$progressCategorySortButtons.length) { return; }
        const activeKey = String(analyticsCategorySort.key || '');
        const activeDirection = String(analyticsCategorySort.direction || '');
        const nextAsc = i18n.analyticsSortAsc || '';
        const nextDesc = i18n.analyticsSortDesc || '';

        $progressCategorySortHeaders.attr('aria-sort', 'none');
        $progressCategorySortButtons.each(function () {
            const $button = $(this);
            const key = String($button.attr('data-ll-wordset-progress-category-sort') || '');
            const isActive = key !== '' && key === activeKey && (activeDirection === 'asc' || activeDirection === 'desc');
            let ariaSort = 'none';
            let direction = '';
            let indicatorDirection = 'both';
            if (isActive) {
                direction = activeDirection;
                if (direction === 'asc') {
                    ariaSort = 'ascending';
                    indicatorDirection = 'asc';
                } else if (direction === 'desc') {
                    ariaSort = 'descending';
                    indicatorDirection = 'desc';
                }
            }
            $button.toggleClass('is-active', isActive);
            $button.attr('data-direction', direction);
            $button.attr('title', (isActive && direction === 'asc') ? nextDesc : nextAsc);
            $button.find('.ll-wordset-progress-sort-indicator').html(buildProgressSortIconMarkup(indicatorDirection));
            $button.closest('[data-ll-wordset-progress-category-sort-th]').attr('aria-sort', ariaSort);
        });
    }

    function analyticsApplyWordSearch(rows) {
        const query = normalizeSearchText(analyticsWordSearchQuery || '');
        if (!query) {
            return Array.isArray(rows) ? rows.slice() : [];
        }
        return (Array.isArray(rows) ? rows : []).filter(function (row) {
            const title = normalizeSearchText(row && row.title);
            const translation = normalizeSearchText(row && row.translation);
            const partOfSpeech = normalizeSearchText(analyticsWordPartOfSpeechLabel(row));
            return title.indexOf(query) !== -1 || translation.indexOf(query) !== -1 || partOfSpeech.indexOf(query) !== -1
                || normalizeSearchText(progressWordTitle(row)).indexOf(query) !== -1;
        });
    }

    function analyticsApplyCategorySearch(rows) {
        const query = normalizeSearchText(analyticsCategorySearchQuery || '');
        if (!query) {
            return Array.isArray(rows) ? rows.slice() : [];
        }
        return (Array.isArray(rows) ? rows : []).filter(function (row) {
            const label = normalizeSearchText(row && row.label);
            if (label.indexOf(query) !== -1) {
                return true;
            }
            const meta = categoryMetaById(row && row.id);
            const name = normalizeSearchText(meta && meta.name);
            return name.indexOf(query) !== -1;
        });
    }

    function setProgressWordLoading(isLoading) {
        if (!$progressWordSearchLoading.length) { return; }
        $progressWordSearchLoading.prop('hidden', !isLoading);
    }

    function setProgressCategoryLoading(isLoading) {
        if (!$progressCategorySearchLoading.length) { return; }
        $progressCategorySearchLoading.prop('hidden', !isLoading);
    }

    function buildProgressSkeletonBlock(modifier) {
        const suffix = String(modifier || '').trim();
        return $('<span>', {
            class: 'll-wordset-progress-skeleton' + (suffix ? ' ll-wordset-progress-skeleton--' + suffix : ''),
            'aria-hidden': 'true'
        });
    }

    function buildProgressSkeletonPill(modifier) {
        const suffix = String(modifier || '').trim();
        const $pill = $('<span>', {
            class: 'll-wordset-progress-skeleton-pill' + (suffix ? ' ll-wordset-progress-skeleton-pill--' + suffix : '')
        });
        $pill.append(buildProgressSkeletonBlock('icon'));
        $pill.append(buildProgressSkeletonBlock('pill-line'));
        return $pill;
    }

    function renderProgressDailyLoadingSkeleton() {
        if (!$progressGraph.length) { return; }
        const barHeights = [28, 48, 36, 62, 42, 55, 32, 68, 45, 58, 38, 64, 50, 34];
        const $bars = $('<div>', {
            class: 'll-wordset-progress-bars ll-wordset-progress-bars--skeleton',
            'data-ll-wordset-progress-graph-loading': '',
            'aria-hidden': 'true'
        });

        barHeights.forEach(function (height, index) {
            const $day = $('<span>', {
                class: 'll-wordset-progress-day ll-wordset-progress-day--skeleton',
                'data-ll-wordset-progress-graph-loading-bar': '',
                style: '--ll-progress-skeleton-height:' + height + 'px;'
                    + '--ll-progress-skeleton-delay:-' + (index * 90) + 'ms;'
            });
            $day.append(buildProgressSkeletonBlock('day-count'));
            $day.append(buildProgressSkeletonBlock('day-bar'));
            $day.append(buildProgressSkeletonBlock('day-label'));
            $bars.append($day);
        });

        $progressGraph
            .empty()
            .addClass('is-loading')
            .attr('aria-busy', 'true')
            .append($bars);
    }

    function buildProgressCategorySkeletonRow() {
        const $row = $('<tr>', {
            class: 'll-wordset-progress-skeleton-row ll-wordset-progress-skeleton-row--category',
            'data-ll-wordset-progress-loading-row': '',
            'data-ll-wordset-progress-loading-kind': 'categories',
            'aria-hidden': 'true'
        });
        const $categoryCell = $('<td>');
        const $category = $('<span>', { class: 'll-wordset-progress-skeleton-category' });
        const $thumbs = $('<span>', { class: 'll-wordset-progress-skeleton-thumbs' });
        $thumbs.append(buildProgressSkeletonBlock('category-thumb'));
        $thumbs.append(buildProgressSkeletonBlock('category-thumb'));
        $category.append($thumbs);
        $category.append(buildProgressSkeletonBlock('category-name'));
        $categoryCell.append($category).appendTo($row);

        const $progress = $('<td>');
        const $progressPills = $('<span>', { class: 'll-wordset-progress-skeleton-pills' });
        $progressPills.append(buildProgressSkeletonPill('progress'));
        $progressPills.append(buildProgressSkeletonPill('progress'));
        $progressPills.append(buildProgressSkeletonPill('progress'));
        $progress.append($progressPills).appendTo($row);

        const $activity = $('<td>');
        const $activityPills = $('<span>', { class: 'll-wordset-progress-skeleton-pills' });
        $activityPills.append(buildProgressSkeletonPill('activity'));
        $activityPills.append(buildProgressSkeletonPill('activity'));
        $activity.append($activityPills).appendTo($row);

        $('<td>').append(buildProgressSkeletonBlock('date')).appendTo($row);
        return $row;
    }

    function buildProgressWordSkeletonRow() {
        const $row = $('<tr>', {
            class: 'll-wordset-progress-skeleton-row ll-wordset-progress-skeleton-row--word',
            'data-ll-wordset-progress-loading-row': '',
            'data-ll-wordset-progress-loading-kind': 'words',
            'aria-hidden': 'true'
        });

        $('<td>').append(buildProgressSkeletonBlock('star')).appendTo($row);

        const $wordCell = $('<td>');
        const $word = $('<span>', { class: 'll-wordset-progress-skeleton-word' });
        $word.append(buildProgressSkeletonBlock('word-thumb'));
        const $wordCopy = $('<span>', { class: 'll-wordset-progress-skeleton-word-copy' });
        $wordCopy.append(buildProgressSkeletonBlock('word-primary'));
        $wordCopy.append(buildProgressSkeletonBlock('word-secondary'));
        $word.append($wordCopy);
        $wordCell.append($word).appendTo($row);

        $('<td>').append(buildProgressSkeletonBlock('category-name')).appendTo($row);
        $('<td>', { class: 'll-wordset-progress-col--part-of-speech' })
            .append(buildProgressSkeletonBlock('part-of-speech'))
            .appendTo($row);
        $('<td>').append(buildProgressSkeletonPill('status')).appendTo($row);
        $('<td>', { class: 'll-wordset-progress-num-cell' })
            .append(buildProgressSkeletonBlock('number'))
            .appendTo($row);
        $('<td>', { class: 'll-wordset-progress-num-cell' })
            .append(buildProgressSkeletonBlock('number'))
            .appendTo($row);
        $('<td>', { class: 'll-wordset-progress-num-cell ll-wordset-progress-col--wrong' })
            .append(buildProgressSkeletonBlock('number'))
            .appendTo($row);
        $('<td>').append(buildProgressSkeletonBlock('date')).appendTo($row);
        return $row;
    }

    function renderProgressTableLoadingSkeleton($body, kind) {
        if (!$body || !$body.length) { return; }
        const rowBuilder = String(kind || '').toLowerCase() === 'words'
            ? buildProgressWordSkeletonRow
            : buildProgressCategorySkeletonRow;
        $body.empty().attr('aria-busy', 'true');
        for (let index = 0; index < 5; index += 1) {
            $body.append(rowBuilder());
        }
    }

    function clearProgressTableLoadingSkeleton($body) {
        if (!$body || !$body.length || !$body.find('[data-ll-wordset-progress-loading-row]').length) {
            return;
        }
        $body.empty().removeAttr('aria-busy');
    }

    function cancelScheduledProgressTask(task) {
        if (!task || typeof task !== 'object') {
            return;
        }
        if (task.type === 'idle' && window.cancelIdleCallback) {
            window.cancelIdleCallback(task.id);
            return;
        }
        if (task.type === 'raf' && window.cancelAnimationFrame) {
            window.cancelAnimationFrame(task.id);
            return;
        }
        clearTimeout(task.id);
    }

    function scheduleProgressDeferredTask(callback, delayMs) {
        const delay = Math.max(0, parseInt(delayMs, 10) || 0);
        if (delay > 0) {
            return {
                type: 'timeout',
                id: setTimeout(callback, delay)
            };
        }
        if (window.requestIdleCallback) {
            return {
                type: 'idle',
                id: window.requestIdleCallback(function () {
                    callback();
                }, { timeout: 120 })
            };
        }
        if (window.requestAnimationFrame) {
            return {
                type: 'raf',
                id: window.requestAnimationFrame(function () {
                    callback();
                })
            };
        }
        return {
            type: 'timeout',
            id: setTimeout(callback, 16)
        };
    }

    function clearProgressWordChunkTask() {
        if (!progressWordChunkTask) {
            return;
        }
        cancelScheduledProgressTask(progressWordChunkTask.handle);
        progressWordChunkTask = null;
    }

    function clearProgressCategoryChunkTask() {
        if (!progressCategoryChunkTask) {
            return;
        }
        cancelScheduledProgressTask(progressCategoryChunkTask.handle);
        progressCategoryChunkTask = null;
    }

    function clearProgressWordChunkTaskForToken(token) {
        const currentToken = parseInt(token, 10) || 0;
        if (!progressWordChunkTask || progressWordChunkTask.token !== currentToken) {
            return;
        }
        cancelScheduledProgressTask(progressWordChunkTask.handle);
        progressWordChunkTask = null;
    }

    function clearProgressCategoryChunkTaskForToken(token) {
        const currentToken = parseInt(token, 10) || 0;
        if (!progressCategoryChunkTask || progressCategoryChunkTask.token !== currentToken) {
            return;
        }
        cancelScheduledProgressTask(progressCategoryChunkTask.handle);
        progressCategoryChunkTask = null;
    }

    function setProgressWordChunkTask(task, token) {
        const currentToken = parseInt(token, 10) || 0;
        if (!task) {
            if (!progressWordChunkTask || progressWordChunkTask.token === currentToken) {
                progressWordChunkTask = null;
            }
            return;
        }
        progressWordChunkTask = {
            token: currentToken,
            handle: task
        };
    }

    function setProgressCategoryChunkTask(task, token) {
        const currentToken = parseInt(token, 10) || 0;
        if (!task) {
            if (!progressCategoryChunkTask || progressCategoryChunkTask.token === currentToken) {
                progressCategoryChunkTask = null;
            }
            return;
        }
        progressCategoryChunkTask = {
            token: currentToken,
            handle: task
        };
    }

    function getProgressTableInitialRowCount(kind) {
        const key = String(kind || '').trim().toLowerCase();
        const viewport = Math.max(360, window.innerHeight || 0);
        if (key === 'categories') {
            return Math.max(12, Math.ceil(viewport / 72) + 6);
        }
        return Math.max(16, Math.ceil(viewport / 88) + 8);
    }

    function getProgressTableChunkSize(kind) {
        return String(kind || '').trim().toLowerCase() === 'categories' ? 20 : 28;
    }

    function renderProgressRowsProgressively(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const $body = opts.$body;
        const bodyEl = $body && $body.length ? $body[0] : null;
        const rows = Array.isArray(opts.rows) ? opts.rows : [];
        const buildRow = typeof opts.buildRow === 'function' ? opts.buildRow : null;
        const insertBatch = typeof opts.insertBatch === 'function'
            ? opts.insertBatch
            : function (fragment) { bodyEl.appendChild(fragment); };
        const onDone = typeof opts.onDone === 'function' ? opts.onDone : function () {};
        const getToken = typeof opts.getToken === 'function' ? opts.getToken : function () { return 0; };
        const clearAnyTask = typeof opts.clearAnyTask === 'function' ? opts.clearAnyTask : function () {};
        const clearTaskForToken = typeof opts.clearTaskForToken === 'function' ? opts.clearTaskForToken : function () {};
        const setTask = typeof opts.setTask === 'function' ? opts.setTask : function () {};
        const initialCount = Math.max(1, parseInt(opts.initialCount, 10) || 1);
        const chunkSize = Math.max(1, parseInt(opts.chunkSize, 10) || 1);
        const token = parseInt(opts.token, 10) || 0;

        if (!bodyEl || !buildRow) {
            onDone();
            return;
        }

        clearAnyTask();
        let index = 0;
        bodyEl.setAttribute('aria-busy', 'true');

        const finalize = function () {
            if (token === getToken() && bodyEl.getAttribute('aria-busy') === 'true') {
                bodyEl.removeAttribute('aria-busy');
            }
            clearTaskForToken(token);
            setTask(null, token);
            onDone();
        };

        const appendBatch = function (count) {
            if (token !== getToken()) {
                finalize();
                return false;
            }
            const fragment = document.createDocumentFragment();
            const max = Math.min(rows.length, index + Math.max(1, count));
            for (; index < max; index += 1) {
                const node = buildRow(rows[index], index);
                if (node) {
                    fragment.appendChild(node);
                }
            }
            insertBatch(fragment);
            if (index >= rows.length) {
                finalize();
                return false;
            }
            return true;
        };

        if (!appendBatch(initialCount)) {
            return;
        }

        const queueNext = function () {
            setTask(scheduleProgressDeferredTask(function () {
                setTask(null, token);
                if (!appendBatch(chunkSize)) {
                    return;
                }
                queueNext();
            }, 0), token);
        };

        queueNext();
    }

    function scheduleProgressWordTableRender(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const shouldShowLoading = !!opts.showLoading;
        const token = ++analyticsWordRenderToken;
        const loadingDelay = shouldShowLoading ? 80 : 0;
        const renderDelay = shouldShowLoading ? 95 : 0;
        const desiredFilterKey = getCurrentProgressWordRequestFilterKey();
        const needsAnalyticsRefresh = desiredFilterKey !== progressWordRequestFilterKey
            || progressAnalyticsFailed
            || (progressWordPendingFilterKey !== null && progressWordPendingFilterKey !== desiredFilterKey);
        clearTimeout(analyticsWordRenderTimer);
        clearTimeout(analyticsWordLoadingTimer);

        if (opts.selectFiltered && getProgressSelectAllContextLabel()) {
            requestProgressMatchingSelection();
        }

        if (needsAnalyticsRefresh) {
            progressWordPendingFilterKey = desiredFilterKey;
            syncProgressSelectionControls([]);
        }

        if (shouldShowLoading) {
            analyticsWordLoadingTimer = setTimeout(function () {
                if (token !== analyticsWordRenderToken) { return; }
                setProgressWordLoading(true);
            }, loadingDelay);
        } else {
            setProgressWordLoading(false);
        }

        analyticsWordRenderTimer = setTimeout(function () {
            if (token !== analyticsWordRenderToken) { return; }
            if (needsAnalyticsRefresh) {
                clearTimeout(analyticsWordLoadingTimer);
                analyticsWordLoadingTimer = null;
                refreshProgressAnalyticsNow({
                    silent: true,
                    showWordLoading: shouldShowLoading
                });
                return;
            }
            renderProgressWordTable({ token: token });
            clearTimeout(analyticsWordLoadingTimer);
            analyticsWordLoadingTimer = null;
            setProgressWordLoading(false);
        }, renderDelay);
    }

    function scheduleProgressCategoryTableRender(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const shouldShowLoading = !!opts.showLoading;
        const token = ++analyticsCategoryRenderToken;
        const loadingDelay = shouldShowLoading ? 80 : 0;
        const renderDelay = shouldShowLoading ? 95 : 0;
        clearTimeout(analyticsCategoryRenderTimer);
        clearTimeout(analyticsCategoryLoadingTimer);

        if (shouldShowLoading) {
            analyticsCategoryLoadingTimer = setTimeout(function () {
                if (token !== analyticsCategoryRenderToken) { return; }
                setProgressCategoryLoading(true);
            }, loadingDelay);
        } else {
            setProgressCategoryLoading(false);
        }

        analyticsCategoryRenderTimer = setTimeout(function () {
            if (token !== analyticsCategoryRenderToken) { return; }
            renderProgressCategoryTable({ token: token });
            clearTimeout(analyticsCategoryLoadingTimer);
            analyticsCategoryLoadingTimer = null;
            setProgressCategoryLoading(false);
        }, renderDelay);
    }

    function closeProgressFilterPops(exceptKey) {
        const keepKey = String(exceptKey || '');
        const $pops = getProgressFilterPops();
        const $triggers = getProgressFilterTriggers();
        $root.find('th.ll-wordset-progress-filter-open').removeClass('ll-wordset-progress-filter-open');
        $pops.each(function () {
            const $pop = $(this);
            const key = String($pop.attr('data-ll-wordset-progress-filter-pop') || '');
            const keepOpen = keepKey && key === keepKey;
            $pop.prop('hidden', !keepOpen);
            if (keepOpen) {
                $pop.addClass('ll-wordset-progress-filter-pop--floating');
            } else {
                $pop.removeClass('ll-wordset-progress-filter-pop--floating');
                $pop.css({ left: '', top: '' });
            }
        });
        $triggers.each(function () {
            const $trigger = $(this);
            const key = String($trigger.attr('data-ll-wordset-progress-filter-trigger') || '');
            const expanded = !!(keepKey && key === keepKey);
            $trigger.attr('aria-expanded', expanded ? 'true' : 'false');
            $trigger.toggleClass('is-active', expanded);
            $trigger.closest('th').toggleClass('ll-wordset-progress-filter-open', expanded);
        });
    }

    function getOpenProgressFilterKey() {
        let openKey = '';
        getProgressFilterTriggers().each(function () {
            if (openKey) { return; }
            const $trigger = $(this);
            if (String($trigger.attr('aria-expanded') || '') !== 'true') { return; }
            openKey = String($trigger.attr('data-ll-wordset-progress-filter-trigger') || '');
        });
        return openKey;
    }

    function positionProgressFilterPop(filterKey) {
        const key = String(filterKey || '');
        if (!key) { return; }
        const $trigger = getProgressFilterTriggers().filter('[data-ll-wordset-progress-filter-trigger="' + key + '"]').first();
        const $pop = getProgressFilterPops().filter('[data-ll-wordset-progress-filter-pop="' + key + '"]').first();
        if (!$trigger.length || !$pop.length || $pop.prop('hidden')) { return; }
        const triggerRect = $trigger[0].getBoundingClientRect();
        if (!triggerRect || (triggerRect.width === 0 && triggerRect.height === 0)) { return; }

        const viewportWidth = Math.max(0, window.innerWidth || document.documentElement.clientWidth || 0);
        const viewportHeight = Math.max(0, window.innerHeight || document.documentElement.clientHeight || 0);
        const margin = 8;
        const gap = 6;

        const popWidth = Math.ceil($pop.outerWidth() || 0);
        const popHeight = Math.ceil($pop.outerHeight() || 0);

        let left = triggerRect.left;
        let top = triggerRect.bottom + gap;

        if (popWidth > 0 && left + popWidth > viewportWidth - margin) {
            left = triggerRect.right - popWidth;
        }
        if (left < margin) {
            left = margin;
        }

        if (popHeight > 0 && top + popHeight > viewportHeight - margin) {
            top = triggerRect.top - popHeight - gap;
        }
        if (top < margin) {
            top = margin;
        }

        $pop.css({
            left: String(Math.round(left)) + 'px',
            top: String(Math.round(top)) + 'px'
        });
    }

    function positionOpenProgressFilterPop() {
        const key = getOpenProgressFilterKey();
        if (!key) { return; }
        positionProgressFilterPop(key);
    }

    function toggleProgressFilterPop(key) {
        const filterKey = String(key || '');
        if (!filterKey) {
            closeProgressFilterPops('');
            return;
        }
        const $pop = getProgressFilterPops().filter('[data-ll-wordset-progress-filter-pop="' + filterKey + '"]');
        if (!$pop.length) { return; }
        const isOpen = !$pop.prop('hidden');
        if (isOpen) {
            closeProgressFilterPops('');
        } else {
            closeProgressFilterPops(filterKey);
            positionProgressFilterPop(filterKey);
        }
    }

    function analyticsWordPrimaryCategoryLabel(row) {
        if (!row || typeof row !== 'object') { return ''; }
        if (Array.isArray(row.category_labels) && row.category_labels.length) {
            return String(row.category_labels[0] || '').trim();
        }
        return String(row.category_label || '').trim();
    }

    function analyticsWordMatchesCategoryFilter(row) {
        if (!Array.isArray(analyticsWordCategoryFilterIds) || !analyticsWordCategoryFilterIds.length) {
            return true;
        }
        const selectedLookup = {};
        analyticsWordCategoryFilterIds.forEach(function (id) {
            const cid = parseInt(id, 10) || 0;
            if (cid > 0) { selectedLookup[cid] = true; }
        });
        const rowIds = Array.isArray(row && row.category_ids) ? row.category_ids : [];
        return rowIds.some(function (id) {
            const cid = parseInt(id, 10) || 0;
            return cid > 0 && !!selectedLookup[cid];
        });
    }

    function analyticsCategoryActivityTotal(row) {
        const byMode = (row && row.exposure_by_mode && typeof row.exposure_by_mode === 'object')
            ? row.exposure_by_mode
            : {};
        let total = 0;
        ['learning', 'practice', 'listening', 'gender', 'self-check'].forEach(function (mode) {
            total += Math.max(0, parseInt(byMode[mode], 10) || 0);
        });
        return total;
    }

    function analyticsCategoryWordProgress(row) {
        const total = Math.max(0, parseInt(row && row.word_count, 10) || 0);
        const mastered = Math.max(0, parseInt(row && row.mastered_words, 10) || 0);
        const studiedTotal = Math.max(0, parseInt(row && row.studied_words, 10) || 0);
        const studied = Math.max(0, studiedTotal - mastered);
        const newWords = Math.max(0, total - studiedTotal);
        return {
            total: total,
            mastered: mastered,
            studied: studied,
            newWords: newWords
        };
    }

    function analyticsCategoryHasRecordedProgress(row) {
        if (!row || typeof row !== 'object') {
            return false;
        }
        const metrics = analyticsCategoryWordProgress(row);
        if (metrics.mastered > 0 || metrics.studied > 0) {
            return true;
        }
        if (analyticsCategoryActivityTotal(row) > 0) {
            return true;
        }
        return String(row.last_seen_at || '').trim() !== '';
    }

    function analyticsCategoryProgressScore(row) {
        const metrics = analyticsCategoryWordProgress(row);
        if (metrics.total <= 0) {
            return 0;
        }
        return ((metrics.mastered * 2) + metrics.studied) / (metrics.total * 2);
    }

    function analyticsSortCategoryRows(rows) {
        const key = String(analyticsCategorySort.key || '');
        const dir = String(analyticsCategorySort.direction || '');
        if (!key || (dir !== 'asc' && dir !== 'desc')) {
            return Array.isArray(rows) ? rows.slice() : [];
        }
        const direction = dir === 'asc' ? 1 : -1;
        const sorted = Array.isArray(rows) ? rows.slice() : [];
        sorted.sort(function (left, right) {
            let compare = 0;
            if (key === 'category') {
                compare = localeTextCompare(String(left && left.label || ''), String(right && right.label || ''));
            } else if (key === 'progress') {
                if (isGenderProgressViewActive()) {
                    compare = analyticsCategoryGenderProgressScore(left) - analyticsCategoryGenderProgressScore(right);
                    if (compare === 0) {
                        compare = analyticsCategoryGenderProgress(left).tracked_word_total - analyticsCategoryGenderProgress(right).tracked_word_total;
                    }
                } else {
                    compare = analyticsCategoryProgressScore(left) - analyticsCategoryProgressScore(right);
                    if (compare === 0) {
                        compare = (parseInt(left && left.mastered_words, 10) || 0) - (parseInt(right && right.mastered_words, 10) || 0);
                    }
                    if (compare === 0) {
                        compare = (parseInt(left && left.studied_words, 10) || 0) - (parseInt(right && right.studied_words, 10) || 0);
                    }
                }
            } else if (key === 'activity') {
                compare = isGenderProgressViewActive()
                    ? (analyticsCategoryGenderProgress(left).tracked_word_total - analyticsCategoryGenderProgress(right).tracked_word_total)
                    : (analyticsCategoryActivityTotal(left) - analyticsCategoryActivityTotal(right));
            } else if (key === 'last') {
                compare = isGenderProgressViewActive()
                    ? (analyticsCategoryGenderLastTimestamp(left) - analyticsCategoryGenderLastTimestamp(right))
                    : (analyticsWordLastTimestamp(left) - analyticsWordLastTimestamp(right));
            }
            if (compare === 0) {
                compare = localeTextCompare(String(left && left.label || ''), String(right && right.label || ''));
            }
            return compare * direction;
        });
        return sorted;
    }

    function renderProgressScope() {
        if (!$progressScope.length) { return; }
        $progressScope.text(buildProgressScopeText());
    }

    function progressSummaryIsLoading() {
        return view === 'progress' && !!summaryMetricsLoading;
    }

    function syncProgressSummaryLoadingState() {
        if (!$progressSummary.length) { return; }
        const loading = progressSummaryIsLoading();
        $progressSummary
            .toggleClass('is-loading', loading)
            .attr('aria-busy', loading ? 'true' : 'false');
        const $cards = $progressSummary.find('.ll-wordset-progress-kpi');
        $cards.toggleClass('is-loading', loading);
        $cards.filter('button')
            .prop('disabled', false)
            .attr('aria-disabled', 'false');
    }

    function renderProgressSummary() {
        if (!$progressSummary.length) { return; }
        $progressSummary.empty();

        const counts = getProgressSummaryCounts();
        const loading = progressSummaryIsLoading();
        summaryCounts = {
            mastered: counts.mastered,
            studied: counts.studied,
            new: counts.newWords,
            starred: counts.starred,
            hard: counts.hard
        };
        renderMiniCounts();

        const items = [
            { key: 'mastered', value: counts.mastered, label: i18n.analyticsMastered || '', icon: buildProgressIconMarkup('mastered', 'll-wordset-progress-kpi-icon') },
            { key: 'studied', value: counts.studied, label: i18n.analyticsStudied || '', icon: buildProgressIconMarkup('studied', 'll-wordset-progress-kpi-icon') },
            { key: 'new', value: counts.newWords, label: i18n.analyticsNew || '', icon: buildProgressIconMarkup('new', 'll-wordset-progress-kpi-icon') },
            { key: 'starred', value: counts.starred, label: i18n.analyticsStarred || '', icon: buildProgressIconMarkup('starred', 'll-wordset-progress-kpi-icon') },
            { key: 'hard', value: counts.hard, label: i18n.analyticsHard || '', icon: buildProgressIconMarkup('hard', 'll-wordset-progress-kpi-icon') },
            { key: 'older', value: counts.older, label: i18n.analyticsOlder || '', icon: buildProgressIconMarkup('older', 'll-wordset-progress-kpi-icon') }
        ];

        items.forEach(function (item) {
            if ((item.key === 'starred' && !allowStars) || (item.key === 'older' && !allowDueReview)) { return; }
            const isActive = normalizeSummaryFilter(analyticsSummaryFilter) === item.key;
            const $card = $('<button>', {
                type: 'button',
                class: 'll-wordset-progress-kpi ll-wordset-progress-kpi--' + item.key + (isActive ? ' is-active' : '') + (loading ? ' is-loading' : ''),
                'data-ll-wordset-progress-kpi-filter': item.key,
                'aria-pressed': isActive ? 'true' : 'false'
            });
            if (loading) {
                $card
                    .attr('aria-busy', 'true');
            }
            if (item.icon) {
                $('<span>', { class: 'll-wordset-progress-kpi-icon-wrap', html: item.icon }).appendTo($card);
            }
            $('<span>', { class: 'll-wordset-progress-kpi-value', text: loading ? '' : String(item.value) }).appendTo($card);
            $('<span>', { class: 'll-wordset-progress-kpi-label', text: item.label }).appendTo($card);
            $progressSummary.append($card);
        });
        syncProgressSummaryLoadingState();
    }

    function buildGenderProgressBar(total, counts, className) {
        const trackedTotal = Math.max(0, parseInt(total, 10) || 0);
        const $bar = $('<div>', {
            class: className || 'll-wordset-progress-gender-bar',
            'aria-hidden': 'true'
        });
        if (!trackedTotal) {
            $bar.addClass('is-empty');
            return $bar;
        }

        const segments = [
            {
                key: 'not-started',
                value: Math.max(0, parseInt(counts.not_started_words, 10) || 0),
                label: i18n.analyticsGenderNotStarted || ''
            },
            {
                key: 'level-1',
                value: Math.max(0, parseInt(counts.level_1_words, 10) || 0),
                label: i18n.analyticsGenderLevel1 || ''
            },
            {
                key: 'level-2',
                value: Math.max(0, parseInt(counts.level_2_words, 10) || 0),
                label: i18n.analyticsGenderLevel2 || ''
            },
            {
                key: 'level-3',
                value: Math.max(0, parseInt(counts.level_3_words, 10) || 0),
                label: i18n.analyticsGenderLevel3 || ''
            }
        ];

        segments.forEach(function (segment) {
            if (!segment.value) {
                return;
            }
            $('<span>', {
                class: 'll-wordset-progress-gender-bar__segment ll-wordset-progress-gender-bar__segment--' + segment.key,
                style: 'width:' + ((segment.value / trackedTotal) * 100).toFixed(3) + '%',
                title: segment.label + ': ' + String(segment.value)
            }).appendTo($bar);
        });

        return $bar;
    }

    function buildGenderProgressBreakdown(counts, options) {
        const data = (counts && typeof counts === 'object') ? counts : {};
        const opts = (options && typeof options === 'object') ? options : {};
        const compact = !!opts.compact;
        const $wrap = $('<div>', {
            class: 'll-wordset-progress-gender-breakdown' + (compact ? ' ll-wordset-progress-gender-breakdown--compact' : '')
        });
        [
            {
                key: 'not-started',
                shortLabel: 'NS',
                label: i18n.analyticsGenderNotStarted || '',
                value: Math.max(0, parseInt(data.not_started_words, 10) || 0)
            },
            {
                key: 'level-1',
                shortLabel: 'L1',
                label: i18n.analyticsGenderLevel1 || '',
                value: Math.max(0, parseInt(data.level_1_words, 10) || 0)
            },
            {
                key: 'level-2',
                shortLabel: 'L2',
                label: i18n.analyticsGenderLevel2 || '',
                value: Math.max(0, parseInt(data.level_2_words, 10) || 0)
            },
            {
                key: 'level-3',
                shortLabel: 'L3',
                label: i18n.analyticsGenderLevel3 || '',
                value: Math.max(0, parseInt(data.level_3_words, 10) || 0)
            }
        ].forEach(function (item) {
            const $pill = $('<span>', {
                class: 'll-wordset-progress-gender-breakdown__pill ll-wordset-progress-gender-breakdown__pill--' + item.key,
                title: item.label + ': ' + String(item.value)
            });
            $('<span>', {
                class: 'll-wordset-progress-gender-breakdown__short',
                text: item.shortLabel
            }).appendTo($pill);
            $('<span>', {
                class: 'll-wordset-progress-gender-breakdown__value',
                text: String(item.value)
            }).appendTo($pill);
            $wrap.append($pill);
        });
        return $wrap;
    }

    function buildGenderWordValuePill(text, className) {
        const label = String(text || '').trim();
        return $('<span>', {
            class: className,
            text: label || '\u2014'
        });
    }

    function buildGenderWordLabelPill(row) {
        const label = analyticsWordGenderLabel(row);
        const visual = getProgressGenderVisual(label);
        const role = normalizeGenderRole(visual.role || '');
        const $pill = $('<span>', {
            class: 'll-wordset-progress-word-gender-pill ll-wordset-progress-word-gender-pill--' + sanitizeHtmlClassToken(role || 'other'),
            title: label || '\u2014',
            'aria-label': label || '\u2014'
        });
        if (visual.hasConfiguredSymbol) {
            $pill.addClass('ll-wordset-progress-word-gender-pill--has-symbol');
            $pill.append(buildProgressGenderSymbolMarkup(visual, label));
        }
        $('<span>', {
            class: 'll-wordset-progress-word-gender-pill__label',
            text: label || '\u2014'
        }).appendTo($pill);
        applyGenderStyleVariables($pill, visual.style || '');
        return $pill;
    }

    function buildGenderLevelPill(row) {
        const levelKey = analyticsWordGenderLevelKey(row);
        if (levelKey === 'level-1') {
            return buildGenderWordValuePill(i18n.analyticsGenderLevel1 || '', 'll-wordset-progress-gender-level-pill ll-wordset-progress-gender-level-pill--level-1');
        }
        if (levelKey === 'level-2') {
            return buildGenderWordValuePill(i18n.analyticsGenderLevel2 || '', 'll-wordset-progress-gender-level-pill ll-wordset-progress-gender-level-pill--level-2');
        }
        if (levelKey === 'level-3') {
            return buildGenderWordValuePill(i18n.analyticsGenderLevel3 || '', 'll-wordset-progress-gender-level-pill ll-wordset-progress-gender-level-pill--level-3');
        }
        return buildGenderWordValuePill(i18n.analyticsGenderNotStarted || '', 'll-wordset-progress-gender-level-pill ll-wordset-progress-gender-level-pill--not-started');
    }

    function buildProgressPartOfSpeechPill(row) {
        const label = analyticsWordPartOfSpeechLabel(row);
        const abbreviation = analyticsWordPartOfSpeechAbbreviation(row);
        if (!label) {
            return $('<span>', {
                class: 'll-wordset-progress-pos-pill ll-wordset-progress-pos-pill--empty',
                text: '\u2014',
                'aria-hidden': 'true'
            });
        }

        const $pill = $('<span>', {
            class: 'll-wordset-progress-pos-pill ll-wordset-progress-pos-pill--' + sanitizeHtmlClassToken(analyticsWordPartOfSpeechSlug(row) || 'other'),
            title: label,
            'aria-label': label
        });
        $('<span>', {
            class: 'll-wordset-progress-pos-pill__full',
            text: label
        }).appendTo($pill);
        $('<span>', {
            class: 'll-wordset-progress-pos-pill__abbr',
            text: abbreviation || label
        }).appendTo($pill);
        return $pill;
    }

    function sanitizeHtmlClassToken(value) {
        return String(value || '')
            .trim()
            .toLowerCase()
            .replace(/[^a-z0-9_-]+/g, '-')
            .replace(/^-+|-+$/g, '') || 'default';
    }

    function renderProgressTableModeState() {
        if (!$progressRoot.length) { return; }
        if (analyticsProgressMode === 'gender' && !hasGenderProgressTableData()) {
            analyticsProgressMode = '';
        }

        const genderActive = isGenderProgressViewActive();
        const hasPartOfSpeech = hasProgressPartOfSpeechData();
        if (!hasPartOfSpeech) {
            analyticsWordColumnFilters.part_of_speech = [];
            if (analyticsWordSort.key === 'part_of_speech') {
                analyticsWordSort = { key: '', direction: '' };
            }
            if (getOpenProgressFilterKey() === 'part_of_speech') {
                closeProgressFilterPops('');
            }
        }

        $progressRoot.toggleClass('is-gender-view', genderActive);
        $progressRoot.toggleClass('has-part-of-speech', hasPartOfSpeech);
        renderProgressLegendState(hasPartOfSpeech);

        if ($progressGenderToggle.length) {
            $progressGenderToggle
                .toggleClass('is-active', genderActive)
                .attr('aria-pressed', genderActive ? 'true' : 'false')
                .attr('aria-label', genderActive
                    ? (i18n.analyticsGenderToggleAriaActive || '')
                    : (i18n.analyticsGenderToggleAria || ''));
        }

        const categoryLabels = genderActive
            ? {
                category: i18n.analyticsCategory || '',
                progress: i18n.analyticsGenderTableProgress || '',
                activity: i18n.analyticsGenderTracked || '',
                last: i18n.analyticsLast || ''
            }
            : {
                category: i18n.analyticsCategory || '',
                progress: i18n.analyticsWordProgress || '',
                activity: i18n.analyticsActivity || '',
                last: i18n.analyticsLast || ''
            };
        Object.keys(categoryLabels).forEach(function (key) {
            $root.find('[data-ll-wordset-progress-category-header-label="' + key + '"]').text(categoryLabels[key]);
        });
        $root.find('[data-ll-wordset-progress-category-header-label="progress"]').attr(
            'data-mobile-label',
            genderActive
                ? (i18n.analyticsGenderTableProgress || '')
                : (i18n.analyticsWordProgress || '')
        );

        const wordLabels = genderActive
            ? {
                word: i18n.analyticsWord || '',
                category: i18n.analyticsCategory || '',
                part_of_speech: i18n.analyticsPartOfSpeech || '',
                status: i18n.analyticsGenderTableGender || '',
                difficulty: i18n.analyticsGenderTableLevel || '',
                seen: i18n.analyticsFilterSeen || '',
                wrong: i18n.analyticsFilterWrong || '',
                last: i18n.analyticsLast || ''
            }
            : {
                word: i18n.analyticsWord || '',
                category: i18n.analyticsCategory || '',
                part_of_speech: i18n.analyticsPartOfSpeech || '',
                status: i18n.analyticsFilterStatus || '',
                difficulty: i18n.analyticsFilterDifficulty || '',
                seen: i18n.analyticsFilterSeen || '',
                wrong: i18n.analyticsFilterWrong || '',
                last: i18n.analyticsLast || ''
            };
        Object.keys(wordLabels).forEach(function (key) {
            $root.find('[data-ll-wordset-progress-word-header-label="' + key + '"]').text(wordLabels[key]);
        });

        $root.find('[data-ll-wordset-progress-sort-th="part_of_speech"]').attr('data-mobile-label', i18n.analyticsPartOfSpeechShort || '');
        $root.find('[data-ll-wordset-progress-sort-th="status"]').attr('data-mobile-label', wordLabels.status);
        $root.find('[data-ll-wordset-progress-sort-th="difficulty"]').attr('data-mobile-label', wordLabels.difficulty);
        $root.find('[data-ll-wordset-progress-sort-th="seen"]').attr('data-mobile-label', wordLabels.seen);
        $root.find('[data-ll-wordset-progress-sort-th="wrong"]').attr('data-mobile-label', wordLabels.wrong);

        $root.find('[data-ll-wordset-progress-filter-trigger="part_of_speech"]').attr(
            'aria-label',
            i18n.analyticsFilterPartOfSpeech || ''
        );
        $root.find('[data-ll-wordset-progress-filter-trigger="status"]').attr(
            'aria-label',
            genderActive
                ? (i18n.analyticsGenderFilterGender || '')
                : (i18n.analyticsFilterStatus || '')
        );
        $root.find('[data-ll-wordset-progress-filter-trigger="difficulty"]').attr(
            'aria-label',
            genderActive
                ? (i18n.analyticsGenderFilterLevel || '')
                : (i18n.analyticsFilterDifficulty || '')
        );

        const $statusLegend = $root.find('[data-ll-wordset-progress-filter-pop="status"] legend').first();
        if ($statusLegend.length) {
            $statusLegend.text(genderActive
                ? (i18n.analyticsGenderFilterGender || '')
                : (i18n.analyticsFilterStatus || ''));
        }
        const $partOfSpeechLegend = $root.find('[data-ll-wordset-progress-filter-pop="part_of_speech"] legend').first();
        if ($partOfSpeechLegend.length) {
            $partOfSpeechLegend.text(i18n.analyticsFilterPartOfSpeech || '');
        }
        const $difficultyLegend = $root.find('[data-ll-wordset-progress-filter-pop="difficulty"] legend').first();
        if ($difficultyLegend.length) {
            $difficultyLegend.text(genderActive
                ? (i18n.analyticsGenderFilterLevel || '')
                : (i18n.analyticsFilterDifficulty || ''));
        }

        if ($progressMobileLegend.length) {
            $progressMobileLegend.prop('hidden', genderActive);
        }
    }

    function renderProgressGenderSection() {
        if (!$progressGender.length) { return; }

        const genderProgress = (analytics.gender_progress && typeof analytics.gender_progress === 'object')
            ? analytics.gender_progress
            : {};
        const trackedTotal = Math.max(0, parseInt(genderProgress.tracked_word_total, 10) || 0);
        const visible = !!genderProgress.enabled && trackedTotal > 0;

        if (!visible) {
            $progressGender.prop('hidden', true).hide();
            $progressGenderCards.empty();
            $progressGenderOverview.empty();
            return;
        }

        $progressGender.prop('hidden', false).show();

        const cards = [
            { key: 'not-started', label: i18n.analyticsGenderNotStarted || '', value: genderProgress.not_started_words || 0 },
            { key: 'level-1', label: i18n.analyticsGenderLevel1 || '', value: genderProgress.level_1_words || 0 },
            { key: 'level-2', label: i18n.analyticsGenderLevel2 || '', value: genderProgress.level_2_words || 0 },
            { key: 'level-3', label: i18n.analyticsGenderLevel3 || '', value: genderProgress.level_3_words || 0 }
        ];

        $progressGenderCards.empty();
        cards.forEach(function (card) {
            const $card = $('<div>', {
                class: 'll-wordset-progress-gender-card ll-wordset-progress-gender-card--' + card.key
            });
            $('<span>', {
                class: 'll-wordset-progress-gender-card__value',
                text: String(Math.max(0, parseInt(card.value, 10) || 0))
            }).appendTo($card);
            $('<span>', {
                class: 'll-wordset-progress-gender-card__label',
                text: card.label
            }).appendTo($card);
            $progressGenderCards.append($card);
        });

        $progressGenderOverview.empty();
        $('<div>', {
            class: 'll-wordset-progress-gender-overview__total',
            text: formatTemplate(i18n.analyticsGenderTrackedWords || '', [trackedTotal])
        }).appendTo($progressGenderOverview);
        $progressGenderOverview.append(buildGenderProgressBar(trackedTotal, genderProgress, 'll-wordset-progress-gender-bar ll-wordset-progress-gender-bar--overview'));
    }

    function renderProgressDailyGraph() {
        if (!$progressGraph.length) { return; }
        $progressGraph.empty().removeClass('is-loading').removeAttr('aria-busy');
        const daily = (analytics.daily_activity && typeof analytics.daily_activity === 'object') ? analytics.daily_activity : {};
        const days = Array.isArray(daily.days) ? daily.days : [];
        if (progressAnalyticsLoading && !days.length) {
            renderProgressDailyLoadingSkeleton();
            return;
        }
        if (!days.length) {
            if (progressAnalyticsFailed && !progressAnalyticsLoaded) {
                return;
            }
            $('<p>', { class: 'll-wordset-progress-empty', text: i18n.analyticsDailyEmpty || '' }).appendTo($progressGraph);
            return;
        }

        const maxRounds = Math.max(1, parseInt(daily.max_rounds, 10) || parseInt(daily.max_events, 10) || 0);
        const $bars = $('<div>', { class: 'll-wordset-progress-bars' });
        days.forEach(function (entry) {
            const rounds = Math.max(0, parseInt(entry.rounds, 10) || parseInt(entry.events, 10) || 0);
            const uniqueWords = Math.max(0, parseInt(entry.unique_words, 10) || 0);
            const ratio = rounds > 0 ? Math.min(1, rounds / maxRounds) : 0;
            const label = formatAnalyticsDayLabel(entry.date);
            const title = formatTemplate(i18n.analyticsDayEvents || '', [rounds, uniqueWords]);

            const $day = $('<div>', {
                class: 'll-wordset-progress-day',
                title: title
            });
            $('<span>', { class: 'll-wordset-progress-day-count', text: String(rounds) }).appendTo($day);
            $('<span>', { class: 'll-wordset-progress-day-bar', style: '--ratio:' + ratio.toFixed(3) }).appendTo($day);
            $('<span>', { class: 'll-wordset-progress-day-label', text: label }).appendTo($day);
            $bars.append($day);
        });
        $progressGraph.append($bars);
    }

    function renderProgressActivityPills(row) {
        const byMode = (row && row.exposure_by_mode && typeof row.exposure_by_mode === 'object')
            ? row.exposure_by_mode
            : {};
        const order = ['learning', 'practice', 'listening', 'gender', 'self-check'];
        const $wrap = $('<div>', { class: 'll-wordset-progress-activity' });

        order.forEach(function (mode) {
            const count = Math.max(0, parseInt(byMode[mode], 10) || 0);
            if (!count) { return; }
            const label = modeLabel(mode);
            const $pill = $('<span>', {
                class: 'll-wordset-progress-activity-pill',
                title: label
            });
            $pill.append(getModeIconMarkup(mode, 'll-vocab-lesson-mode-icon ll-wordset-progress-activity-icon'));
            $('<span>', { text: String(count) }).appendTo($pill);
            $wrap.append($pill);
        });

        return $wrap;
    }

    function buildProgressCategoryRowElement(row, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const renderGenderTable = !!opts.renderGenderTable;
        const metrics = analyticsCategoryWordProgress(row);
        const genderMetrics = analyticsCategoryGenderProgress(row);
        const $tr = $('<tr>');
        const $categoryCell = $('<td>');
        const meta = categoryMetaById(row.id);
        const categoryUrl = String(meta && meta.url || '').trim();
        const categoryLabel = String(row.label || (meta && meta.label) || '').trim();
        const preview = (meta && Array.isArray(meta.preview)) ? meta.preview.slice(0, 2) : [];
        const $categoryWrap = $('<div>', { class: 'll-wordset-progress-category-cell' });
        const $thumbs = $('<span>', { class: 'll-wordset-progress-category-thumbs' });

        preview.forEach(function (item) {
            const entry = (item && typeof item === 'object') ? item : {};
            const type = String(entry.type || '').toLowerCase();
            const $thumb = $('<span>', {
                class: 'll-wordset-progress-category-thumb' + (type === 'image' && entry.url ? ' is-image' : '')
            });
            if (type === 'image' && entry.url) {
                const $img = $('<img>', {
                    src: String(entry.url),
                    alt: String(entry.alt || categoryLabel || ''),
                    loading: 'lazy',
                    decoding: 'async',
                    fetchpriority: 'low'
                });
                $img.appendTo($thumb);
                if ($img[0]) {
                    bindWordsetThumbImageLoadState($img[0]);
                }
            } else {
                $('<span>', {
                    class: 'll-wordset-progress-category-thumb-text',
                    dir: 'auto',
                    text: String(entry.label || '').trim().slice(0, 2)
                }).appendTo($thumb);
            }
            $thumbs.append($thumb);
        });

        if ($thumbs.children().length) {
            $categoryWrap.append($thumbs);
        }
        if (categoryUrl) {
            $('<a>', {
                class: 'll-wordset-progress-category-link',
                href: categoryUrl,
                dir: 'auto',
                text: categoryLabel
            }).appendTo($categoryWrap);
        } else {
            $('<span>', { dir: 'auto', text: categoryLabel }).appendTo($categoryWrap);
        }

        if (!renderGenderTable && progressResetIsEnabled() && row.id > 0 && analyticsCategoryHasRecordedProgress(row)) {
            const resetActionUrl = String(progressResetCfg.actionUrl || '').trim();
            const resetNonce = String(progressResetCfg.nonce || '').trim();
            const resetWordsetId = parseInt(progressResetCfg.wordsetId, 10) || 0;
            const resetCategoryId = parseInt(row.id, 10) || 0;
            if (resetActionUrl && resetNonce && resetWordsetId > 0 && resetCategoryId > 0) {
                const categoryNameForMessages = String(categoryLabel || (i18n.categoriesLabel || '')).trim() || 'category';
                const resetConfirmMessage = formatTemplate(
                    i18n.progressResetCategoryConfirm || '',
                    [categoryNameForMessages]
                );
                const resetAriaLabel = formatTemplate(
                    i18n.progressResetCategoryAria || '',
                    [categoryNameForMessages]
                );

                const $categoryResetForm = $('<form>', {
                    class: 'll-wordset-progress-category-reset-form',
                    method: 'post',
                    action: resetActionUrl,
                    'data-ll-wordset-progress-reset-form': '1',
                    'data-confirm': resetConfirmMessage
                });

                $('<input>', { type: 'hidden', name: 'll_wordset_progress_reset_action', value: 'category' }).appendTo($categoryResetForm);
                $('<input>', { type: 'hidden', name: 'll_wordset_progress_reset_nonce', value: resetNonce }).appendTo($categoryResetForm);
                $('<input>', { type: 'hidden', name: 'll_wordset_progress_reset_wordset_id', value: String(resetWordsetId) }).appendTo($categoryResetForm);
                $('<input>', { type: 'hidden', name: 'll_wordset_progress_reset_category_id', value: String(resetCategoryId) }).appendTo($categoryResetForm);

                $('<button>', {
                    type: 'submit',
                    class: 'll-wordset-progress-category-reset-button',
                    title: resetAriaLabel,
                    'aria-label': resetAriaLabel,
                    html: buildProgressResetIconMarkup('ll-wordset-progress-category-reset-icon')
                }).appendTo($categoryResetForm);

                $categoryWrap.append($categoryResetForm);
            }
        }
        $categoryCell.append($categoryWrap).appendTo($tr);

        const $progressCell = $('<td>');
        if (renderGenderTable) {
            $progressCell.append(buildGenderProgressBreakdown(genderMetrics, {
                compact: true
            }));
            $progressCell.appendTo($tr);
            $('<td>', {
                class: 'll-wordset-progress-num-cell ll-wordset-progress-num-cell--tracked',
                text: String(Math.max(0, parseInt(genderMetrics.tracked_word_total, 10) || 0))
            }).appendTo($tr);
        } else {
            const progressTitle = [
                String(metrics.mastered) + ' ' + (i18n.analyticsMastered || ''),
                String(metrics.studied) + ' ' + (i18n.analyticsStudied || ''),
                String(metrics.newWords) + ' ' + (i18n.analyticsNew || '')
            ].join(' · ');
            const $progressMini = $('<span>', {
                class: 'll-wordset-progress-mini ll-wordset-progress-mini--static',
                title: progressTitle
            });
            [
                { key: 'mastered', value: metrics.mastered },
                { key: 'studied', value: metrics.studied },
                { key: 'new', value: metrics.newWords }
            ].forEach(function (pill) {
                const icon = buildProgressIconMarkup(pill.key, 'll-wordset-progress-pill__icon');
                const $pill = $('<span>', {
                    class: 'll-wordset-progress-pill ll-wordset-progress-pill--' + pill.key
                });
                $pill.append(icon);
                $('<span>', { class: 'll-wordset-progress-pill__value', text: String(pill.value) }).appendTo($pill);
                $progressMini.append($pill);
            });
            $progressCell.append($progressMini);
            $progressCell.appendTo($tr);
            $('<td>').append(renderProgressActivityPills(row)).appendTo($tr);
        }

        const categoryLastSource = renderGenderTable ? genderMetrics.last_seen_at : row.last_seen_at;
        const categoryLastFull = formatAnalyticsLastSeen(categoryLastSource);
        const categoryLastDate = formatAnalyticsLastSeenDate(categoryLastSource);
        const $categoryLastCell = $('<td>', { class: 'll-wordset-progress-last-cell' });
        $('<span>', { class: 'll-wordset-progress-last-full', text: categoryLastFull }).appendTo($categoryLastCell);
        $('<span>', { class: 'll-wordset-progress-last-date', text: categoryLastDate }).appendTo($categoryLastCell);
        $categoryLastCell.appendTo($tr);

        return $tr[0];
    }

    function renderProgressCategoryTable(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const token = parseInt(opts.token, 10) || (++analyticsCategoryRenderToken);
        if (!$progressCategoryRows.length) { return; }

        clearTimeout(analyticsCategoryRenderTimer);
        analyticsCategoryRenderTimer = null;
        clearTimeout(analyticsCategoryLoadingTimer);
        analyticsCategoryLoadingTimer = null;
        clearProgressCategoryChunkTask();

        const rows = buildProgressCategoryRowsForDisplay();
        if (progressAnalyticsLoading && !rows.length) {
            renderProgressTableLoadingSkeleton($progressCategoryRows, 'categories');
            return;
        }

        $progressCategoryRows.empty().removeAttr('aria-busy');
        if (!rows.length) {
            if (progressAnalyticsFailed && !progressAnalyticsLoaded) {
                return;
            }
            $('<tr>').append(
                $('<td>', { colspan: 4, text: i18n.analyticsNoRows || '' })
            ).appendTo($progressCategoryRows);
            return;
        }

        const renderGenderTable = isGenderProgressViewActive();
        renderProgressRowsProgressively({
            $body: $progressCategoryRows,
            rows: rows,
            buildRow: function (row) {
                return buildProgressCategoryRowElement(row, {
                    renderGenderTable: renderGenderTable
                });
            },
            getToken: function () {
                return analyticsCategoryRenderToken;
            },
            clearAnyTask: clearProgressCategoryChunkTask,
            clearTaskForToken: clearProgressCategoryChunkTaskForToken,
            setTask: setProgressCategoryChunkTask,
            initialCount: getProgressTableInitialRowCount('categories'),
            chunkSize: getProgressTableChunkSize('categories'),
            token: token
        });
    }

    function buildProgressWordRowsForDisplay() {
        let rows = buildProgressWordBaseRows();
        rows = analyticsApplySummaryWordFilter(rows);
        rows = analyticsApplyWordSearch(rows);
        rows = analyticsApplyWordColumnFilters(rows);
        rows = analyticsSortWordRows(rows);
        return rows;
    }

    function normalizeProgressSelectedWordIds(values) {
        const availableLookup = {};
        (Array.isArray(analytics.words) ? analytics.words : []).forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (wordId > 0) {
                availableLookup[wordId] = true;
            }
        });

        return uniqueIntList(values || []).filter(function (wordId) {
            return !!availableLookup[wordId];
        });
    }

    function getProgressSelectedWordIds() {
        progressSelectedWordIds = normalizeProgressSelectedWordIds(progressSelectedWordIds);
        return progressSelectedWordIds.slice();
    }

    function getProgressSelectionCategoryIds(wordIds) {
        const selectedLookup = {};
        uniqueIntList(wordIds || []).forEach(function (id) {
            selectedLookup[id] = true;
        });

        if (!Object.keys(selectedLookup).length) {
            return [];
        }

        const categoryIds = [];
        (Array.isArray(analytics.words) ? analytics.words : []).forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (!wordId || !selectedLookup[wordId]) {
                return;
            }
            const rowCategoryIds = uniqueIntList((row && row.category_ids) || []);
            if (rowCategoryIds.length) {
                categoryIds.push.apply(categoryIds, rowCategoryIds);
                return;
            }
            const categoryId = parseInt(row && row.category_id, 10) || 0;
            if (categoryId > 0) {
                categoryIds.push(categoryId);
            }
        });

        return uniqueIntList(categoryIds);
    }

    function analyticsWordIsPromptBlocked(row) {
        return !!(row && row.prompt_blocked);
    }

    function getPromptEligibleProgressSelectedWordIds(wordIds) {
        const eligibleLookup = {};
        (Array.isArray(analytics.words) ? analytics.words : []).forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (!wordId || analyticsWordIsPromptBlocked(row)) {
                return;
            }
            eligibleLookup[wordId] = true;
        });

        return uniqueIntList(wordIds || []).filter(function (wordId) {
            return !!eligibleLookup[wordId];
        });
    }

    function getPromptEligibleAnalyticsRowsForCategory(categoryId) {
        const cid = parseInt(categoryId, 10) || 0;
        if (!cid) {
            return [];
        }

        return (Array.isArray(analytics.words) ? analytics.words : []).filter(function (row) {
            if (!row || analyticsWordIsPromptBlocked(row)) {
                return false;
            }
            return wordRowCategoryIds(row).indexOf(cid) !== -1;
        });
    }

    function getProgressCategoryOptionVarietyCount(categoryId) {
        const cid = parseInt(categoryId, 10) || 0;
        if (!cid) {
            return 0;
        }

        const cat = getCategoryById(cid);
        const optionType = String((cat && (cat.option_type || cat.mode)) || 'image').trim().toLowerCase();
        const rows = getPromptEligibleAnalyticsRowsForCategory(cid);
        if (!rows.length) {
            return 0;
        }

        const seen = {};
        let count = 0;

        rows.forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (!wordId) {
                return;
            }

            let key = '';
            if (optionType === 'image') {
                key = String((row && row.image) || '').trim();
            } else if (optionType === 'text' || optionType === 'text_title' || optionType === 'text_translation' || optionType === 'text_audio') {
                key = normalizeSelectionTextKey((row && (row.label || row.translation || row.title)) || '');
            } else if (optionType === 'audio') {
                key = String((row && row.audio_url) || '').trim();
            }

            if (!key) {
                key = 'id:' + String(wordId);
            }
            if (seen[key]) {
                return;
            }
            seen[key] = true;
            count += 1;
        });

        return count;
    }

    function filterProgressSelectedWordIdsByCategories(wordIds, categoryIds) {
        const ids = uniqueIntList(wordIds || []);
        const allowedCategoryIds = uniqueIntList(categoryIds || []);
        if (!ids.length || !allowedCategoryIds.length) {
            return [];
        }

        const allowedLookup = {};
        allowedCategoryIds.forEach(function (categoryId) {
            allowedLookup[categoryId] = true;
        });

        return ids.filter(function (wordId) {
            const row = (Array.isArray(analytics.words) ? analytics.words : []).find(function (entry) {
                return (parseInt(entry && entry.id, 10) || 0) === wordId;
            });
            if (!row || analyticsWordIsPromptBlocked(row)) {
                return false;
            }
            return wordRowCategoryIds(row).some(function (categoryId) {
                return !!allowedLookup[categoryId];
            });
        });
    }

    function buildProgressSelectionLaunchPlan(mode, selectedWordIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const normalizedMode = normalizeMode(mode) || 'practice';
        const scopedCategoryIds = uniqueIntList(opts.categoryIds || opts.category_ids || []);
        const sessionWordIds = scopedCategoryIds.length
            ? uniqueIntList(selectedWordIds || [])
            : getPromptEligibleProgressSelectedWordIds(selectedWordIds);
        if (!sessionWordIds.length) {
            return {
                categoryIds: [],
                sessionWordIds: [],
                details: {}
            };
        }

        const rawCategoryIds = scopedCategoryIds.length ? scopedCategoryIds : getProgressSelectionCategoryIds(sessionWordIds);
        // Signed-in Gender launches are validated against the exact server-side
        // noun/gender/media projection. Do not discard an otherwise visible
        // category because a stale lightweight shell lacks gender_supported.
        const categoryIds = normalizedMode === 'gender' && isLoggedIn && ajaxUrl && nonce
            ? uniqueIntList(rawCategoryIds).filter(categoryIdIsLaunchable)
            : filterCategoryIdsForMode(normalizedMode, rawCategoryIds, {
                skipCompatibilityFilter: true
            });
        if (!categoryIds.length) {
            return {
                categoryIds: [],
                sessionWordIds: sessionWordIds,
                details: {}
            };
        }

        if (scopedCategoryIds.length) {
            return {
                categoryIds: categoryIds,
                sessionWordIds: sessionWordIds,
                details: {
                    preserve_mixed_presentation: true,
                    allow_session_category_display: true,
                    preserve_category_order: true
                }
            };
        }

        const requestedOrder = {};
        rawCategoryIds.forEach(function (categoryId, index) {
            if (!Object.prototype.hasOwnProperty.call(requestedOrder, categoryId)) {
                requestedOrder[categoryId] = index;
            }
        });

        const categoryWordCounts = {};
        categoryIds.forEach(function (categoryId) {
            categoryWordCounts[categoryId] = filterProgressSelectedWordIdsByCategories(sessionWordIds, [categoryId]).length;
        });

        const representedCategoryIds = categoryIds.filter(function (categoryId) {
            return Math.max(0, parseInt(categoryWordCounts[categoryId], 10) || 0) > 0;
        }).sort(function (left, right) {
            const leftCount = Math.max(0, parseInt(categoryWordCounts[left], 10) || 0);
            const rightCount = Math.max(0, parseInt(categoryWordCounts[right], 10) || 0);
            if (rightCount !== leftCount) {
                return rightCount - leftCount;
            }

            const leftOrder = Object.prototype.hasOwnProperty.call(requestedOrder, left)
                ? requestedOrder[left]
                : Number.MAX_SAFE_INTEGER;
            const rightOrder = Object.prototype.hasOwnProperty.call(requestedOrder, right)
                ? requestedOrder[right]
                : Number.MAX_SAFE_INTEGER;
            if (leftOrder !== rightOrder) {
                return leftOrder - rightOrder;
            }

            return left - right;
        });

        const launchableCategoryIds = representedCategoryIds.filter(function (categoryId) {
            if (normalizedMode !== 'practice' && normalizedMode !== 'listening') {
                return true;
            }
            return getProgressCategoryOptionVarietyCount(categoryId) >= 2;
        });
        const launchableSessionWordIds = filterProgressSelectedWordIdsByCategories(sessionWordIds, launchableCategoryIds);

        return {
            categoryIds: launchableCategoryIds,
            sessionWordIds: launchableSessionWordIds,
            details: {
                preserve_mixed_presentation: true,
                allow_session_category_display: true,
                preserve_category_order: true
            }
        };
    }

    function syncProgressSelectionControls(visibleRows) {
        const rows = Array.isArray(visibleRows) ? visibleRows : [];
        const filterRefreshPending = progressWordFilterRefreshIsPending();
        if (progressPendingSelectionFilterKey !== null
            && progressPendingSelectionFilterKey === getCurrentProgressSelectionFilterKey()
            && progressWordRequestFilterKey === getCurrentProgressWordRequestFilterKey()
            && !filterRefreshPending && !progressAnalyticsLoading && !progressAnalyticsFailed
            && !progressSelectionLaunchBusy) {
            progressPendingSelectionFilterKey = null;
            selectProgressMatchingWords(rows);
        }
        const selectedWordIds = getProgressSelectedWordIds();
        const allFilteredSelected = progressAllFilteredSelectionIsActive();
        syncProgressSelectionOptions();
        if ($progressSelectionSelect.length) {
            const initialLoading = progressAnalyticsLoading && !progressAnalyticsLoaded;
            // Selecting a scope does not need the counts or rendered rows.
            // The launch resolves its exact IDs independently of analytics.
            const selectDisabled = progressSelectionLaunchBusy;
            $progressSelectionSelect
                .prop('disabled', selectDisabled)
                .toggleClass('is-loading', initialLoading)
                .attr('aria-busy', initialLoading ? 'true' : 'false')
                .attr('aria-disabled', selectDisabled ? 'true' : 'false');
        }

        if (!$progressSelectionBar.length) {
            return;
        }

        const selectedCount = allFilteredSelected ? getProgressAllFilteredSelectionCount() : selectedWordIds.length;
        const countPending = allFilteredSelected && progressSelectedAllWordCountPending;
        if (analyticsTab !== 'words') {
            $progressSelectionBar.prop('hidden', true);
            return;
        }
        if (selectedCount <= 0 && !countPending) {
            $progressSelectionBar.prop('hidden', true);
            if ($progressSelectionCount.length) {
                $progressSelectionCount.text(formatTemplate(i18n.analyticsSelectionCount || '', [0]));
            }
            if ($progressSelectionModeButtons.length) {
                $progressSelectionModeButtons
                    .prop('disabled', true)
                    .attr('aria-disabled', 'true')
                    .addClass('is-disabled');
            }
            if ($progressSelectionClear.length) {
                $progressSelectionClear.prop('disabled', true);
            }
            return;
        }

        $progressSelectionBar.prop('hidden', false);
        if ($progressSelectionCount.length) {
            $progressSelectionCount.text(countPending
                ? (i18n.analyticsLoading || '')
                : formatTemplate(i18n.analyticsSelectionCount || '', [selectedCount]));
        }

        const selectedCategoryIds = allFilteredSelected
            ? getProgressAllFilteredLaunchCategoryIds()
            : getProgressSelectionCategoryIds(getPromptEligibleProgressSelectedWordIds(selectedWordIds));
        const allowGender = selectionHasGenderSupport(selectedCategoryIds);
        const minimumWordCount = getSelectionMinimumWordCount();

        if ($progressSelectionModeButtons.length) {
            $progressSelectionModeButtons.each(function () {
                const $button = $(this);
                const mode = normalizeMode($button.attr('data-mode') || '');
                if (mode === 'listening' || mode === 'self-check') {
                    const supported = selectedCategoryIds.some(function (id) { return categorySupportsMode(mode, id); });
                    $button.prop('hidden', !supported).toggle(supported);
                }
                const launchPlan = (mode && !allFilteredSelected)
                    ? buildProgressSelectionLaunchPlan(mode, selectedWordIds)
                    : null;
                const launchableWordCount = allFilteredSelected
                    ? selectedCount
                    : (launchPlan ? uniqueIntList(launchPlan.sessionWordIds || []).length : 0);
                const hasLaunchPlan = allFilteredSelected
                    ? selectedCategoryIds.length > 0
                    : !!(launchPlan && Array.isArray(launchPlan.categoryIds) && launchPlan.categoryIds.length);
                const disabled = !mode
                    || progressSelectionLaunchBusy
                    || (!allFilteredSelected && (filterRefreshPending || progressAnalyticsLoading || progressAnalyticsFailed))
                    || !hasLaunchPlan
                    || (!countPending && launchableWordCount < minimumWordCount)
                    || (mode === 'gender' && !allowGender);
                $button
                    .prop('disabled', disabled)
                    .attr('aria-disabled', disabled ? 'true' : 'false')
                    .toggleClass('is-disabled', disabled)
                    .toggleClass('is-unavailable', mode === 'gender' && !allowGender);
            });
        }
        if ($progressSelectionClear.length) {
            $progressSelectionClear.prop('disabled', progressSelectionLaunchBusy);
        }
        renderProgressSelectionLaunchState();
    }

    function buildProgressAllFilteredSelectionLaunchSpec(mode) {
        const normalizedMode = normalizeMode(mode) || 'practice';
        const filterPayload = buildProgressWordRequestFilter();
        const filterKey = getProgressWordRequestFilterKey(filterPayload) || ALL_PROGRESS_WORDS_FILTER_KEY;
        const launchCategoryIds = getProgressAllFilteredLaunchCategoryIds();
        if (
            !filterKey
            || filterKey !== progressSelectedAllWordFilterKey
            || !launchCategoryIds.length
            || !ajaxUrl
            || !nonce
        ) {
            return null;
        }

        return {
            mode: normalizedMode,
            filterKey: filterKey,
            filterPayload: Object.assign({}, filterPayload),
            includeHidden: !!progressIncludeHidden,
            requestCategoryIds: progressIncludeHidden ? [] : getVisibleCategoryIds(),
            launchCategoryIds: launchCategoryIds
        };
    }

    function fetchProgressAllFilteredSelectionWordIds(spec, options) {
        const launchSpec = (spec && typeof spec === 'object') ? spec : null;
        const opts = (options && typeof options === 'object') ? options : {};
        const onRequest = typeof opts.onRequest === 'function' ? opts.onRequest : null;
        const parsedRequestTimeoutMs = parseInt(opts.requestTimeoutMs, 10);
        const requestTimeoutMs = Number.isFinite(parsedRequestTimeoutMs) && parsedRequestTimeoutMs > 0
            ? Math.max(250, Math.min(120000, parsedRequestTimeoutMs))
            : SELECTION_LAUNCH_REQUEST_TIMEOUT_MS;
        if (!launchSpec || !ajaxUrl || !nonce) {
            return $.Deferred().reject().promise();
        }

        const cachedWordIds = uniqueIntList(analytics && analytics.wordIds || []);
        const cachedPagination = getProgressWordPagination();
        const cachedTotal = Math.max(0, parseInt(cachedPagination.total, 10) || 0);
        if (
            progressWordIdsSnapshotSignature !== ''
            && progressWordIdsSnapshotSignature === progressSelectionWordIdsSnapshotSignatureForSpec(launchSpec)
            && progressWordIdsSnapshotIsFresh(launchSpec.filterPayload)
            && cachedWordIds.length > 0
            && cachedWordIds.length === cachedTotal
        ) {
            progressSelectedAllWordCount = cachedWordIds.length;
            progressSelectedAllWordCountIsExact = true;
            progressSelectedAllWordCountPending = false;
            return $.Deferred().resolve(cachedWordIds).promise();
        }

        const requestData = {
            action: 'll_user_study_analytics',
            nonce: nonce,
            wordset_id: wordsetId,
            days: 14,
            include_words: 0,
            include_word_ids: 1,
            selection_ids_only: 1,
            curriculum_review: 1,
            word_limit: 0,
            word_offset: 0
        };
        if (launchSpec.includeHidden) {
            requestData.include_ignored = 1;
            requestData.category_ids = [];
        } else {
            requestData.category_ids = uniqueIntList(launchSpec.requestCategoryIds || []);
        }
        appendProgressWordRequestFilter(requestData, launchSpec.filterPayload || {});

        const deferred = $.Deferred();
        const request = applySelectionLaunchRequestDeadline(
            $.post(ajaxUrl, requestData),
            requestTimeoutMs
        );
        if (onRequest) {
            onRequest(request);
        } else {
            progressSelectionLaunchRequest = request;
        }
        request.done(function (res) {
            if (!progressSelectionLaunchSpecIsCurrent(launchSpec)) {
                deferred.reject(null, 'abort');
                return;
            }
            if (!res || !res.success || !res.data || !res.data.analytics) {
                deferred.reject(res);
                return;
            }
            const payload = res.data.analytics;
            const ids = uniqueIntList(payload.word_ids || payload.wordIds || []);
            progressSelectedAllWordCount = ids.length;
            progressSelectedAllWordCountIsExact = true;
            progressSelectedAllWordCountPending = false;
            refreshProgressSelectionLaunchControls();
            deferred.resolve(ids);
        }).fail(function (xhr, statusText, errorThrown) {
            deferred.reject(xhr, statusText, errorThrown);
        }).always(function () {
            if (progressSelectionLaunchRequest === request) {
                progressSelectionLaunchRequest = null;
            }
        });

        return deferred.promise();
    }

    function launchProgressSelectionModeWithIds(mode, selectedWordIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const parsedRequestTimeoutMs = parseInt(opts.requestTimeoutMs, 10);
        const requestTimeoutMs = Number.isFinite(parsedRequestTimeoutMs) && parsedRequestTimeoutMs > 0
            ? Math.max(250, Math.min(120000, parsedRequestTimeoutMs))
            : SELECTION_LAUNCH_REQUEST_TIMEOUT_MS;
        const parsedContinuationRequestTimeoutMs = parseInt(opts.continuationRequestTimeoutMs, 10);
        const continuationRequestTimeoutMs = Number.isFinite(parsedContinuationRequestTimeoutMs)
            && parsedContinuationRequestTimeoutMs > 0
            ? Math.max(250, Math.min(120000, parsedContinuationRequestTimeoutMs))
            : requestTimeoutMs;
        const hasReservedLaunchToken = Object.prototype.hasOwnProperty.call(opts, 'launchToken');
        const reservedLaunchToken = hasReservedLaunchToken
            ? opts.launchToken
            : beginFlashcardLaunch({ owner: 'progress' });
        const normalizedMode = normalizeMode(mode) || 'practice';
        const providedLaunchUi = (opts.launchUi && typeof opts.launchUi === 'object') ? opts.launchUi : null;
        let launchUi = providedLaunchUi;
        let launchUiCleanup = typeof opts.launchUiCleanup === 'function' ? opts.launchUiCleanup : null;
        const externalIsLaunchCurrent = typeof opts.isLaunchCurrent === 'function'
            ? opts.isLaunchCurrent
            : function () { return true; };
        const isLaunchCurrent = function () {
            if (!flashcardLaunchIsCurrent(reservedLaunchToken)) {
                return false;
            }
            try {
                return externalIsLaunchCurrent() === true;
            } catch (_) {
                return false;
            }
        };
        const notifyLaunchCommitted = typeof opts.onLaunchCommitted === 'function'
            ? opts.onLaunchCommitted
            : function () {};
        const notifyLaunchStage = typeof opts.onLaunchStage === 'function'
            ? opts.onLaunchStage
            : function () {};
        const externalNotifyLaunchRequest = typeof opts.onLaunchRequest === 'function'
            ? opts.onLaunchRequest
            : function () {};
        const notifyLaunchRequest = function (request) {
            trackFlashcardLaunchRequest(reservedLaunchToken, request);
            externalNotifyLaunchRequest(request);
        };
        const notifyLaunchCanceled = typeof opts.onLaunchCanceled === 'function'
            ? opts.onLaunchCanceled
            : function () {};
        const notifyLaunchFailure = function (message) {
            if (typeof launchUiCleanup === 'function') {
                launchUiCleanup();
            }
            if (typeof opts.onLaunchFailure === 'function') {
                opts.onLaunchFailure(message || '');
                return;
            }
            if (message) {
                alert(message);
            }
        };
        const selectedIds = uniqueIntList(selectedWordIds || []);
        if (!selectedIds.length) {
            notifyLaunchFailure(i18n.noWordsInSelection || '');
            return;
        }
        const minimumWordCount = getSelectionMinimumWordCount();
        const initialLaunchPlan = buildProgressSelectionLaunchPlan(normalizedMode, selectedIds, opts);
        const initialSessionWordIds = uniqueIntList(initialLaunchPlan.sessionWordIds || []);
        if (!Array.isArray(initialLaunchPlan.categoryIds) || !initialLaunchPlan.categoryIds.length || initialSessionWordIds.length < minimumWordCount) {
            notifyLaunchFailure(i18n.noWordsInSelection || '');
            return;
        }

        if (!launchUi) {
            launchUi = openFlashcardLaunchLoadingState(normalizedMode);
        }
        if (!launchUiCleanup) {
            launchUiCleanup = createFlashcardLaunchLoadingCleanup(launchUi);
        }
        if (typeof opts.onLaunchCleanupReady === 'function') {
            opts.onLaunchCleanupReady(launchUiCleanup);
        }

        const needsBoundedSelectionPlan = normalizedMode !== 'learning' && (
            normalizedMode === 'gender'
            || initialSessionWordIds.length > CHUNK_SIZE
            || initialLaunchPlan.categoryIds.length > 8
        );
        const needsBoundedLearningPlan = normalizedMode === 'learning';
        if (
            (needsBoundedSelectionPlan || needsBoundedLearningPlan)
            && isLoggedIn
            && ajaxUrl
            && nonce
        ) {
            const abortBoundedProgressLaunch = function (message) {
                notifyLaunchFailure(message);
            };
            notifyLaunchStage('plan');
            requestSelectionLaunchPlan(initialLaunchPlan.categoryIds, '', normalizedMode, {
                candidateWordIds: initialSessionWordIds,
                randomize: opts.randomize,
                onRequest: notifyLaunchRequest,
                requestTimeoutMs: requestTimeoutMs
            }).done(function (serverPlan) {
                if (!isLaunchCurrent()) {
                    notifyLaunchCanceled();
                    return;
                }
                const launchOptions = {
                    mode: normalizedMode,
                    categoryIds: initialLaunchPlan.categoryIds,
                    candidateWordIds: initialSessionWordIds,
                    minimumWordCount: needsBoundedLearningPlan ? LEARNING_MIN_CHUNK_SIZE : minimumWordCount,
                    requestTimeoutMs: requestTimeoutMs,
                    continuationRequestTimeoutMs: continuationRequestTimeoutMs,
                    source: 'wordset_progress_bounded_start',
                    launchUi: launchUi,
                    launchUiCleanup: launchUiCleanup,
                    details: Object.assign({}, (opts.details && typeof opts.details === 'object') ? opts.details : {}, {
                        preserve_mixed_presentation: true,
                        allow_session_category_display: true,
                        preserve_category_order: true,
                        bounded_selection_plan: true,
                        progress_selection: true
                    }),
                    onEmpty: function (normalizedPlan) {
                        abortBoundedProgressLaunch(normalizedPlan && normalizedPlan.invalid
                            ? (i18n.selectionLaunchError || i18n.saveError || '')
                            : (i18n.noWordsInSelection || ''));
                    },
                    isLaunchCurrent: isLaunchCurrent,
                    onLaunchRequest: notifyLaunchRequest,
                    onLaunchCommitted: notifyLaunchCommitted,
                    onLaunchStage: notifyLaunchStage,
                    onLaunchFailure: function () {
                        notifyLaunchFailure(i18n.selectionLaunchError || i18n.saveError || '');
                    },
                    onLaunchCanceled: notifyLaunchCanceled,
                    launchToken: reservedLaunchToken
                };
                if (needsBoundedLearningPlan) {
                    launchBoundedLearningSelectionPlan(serverPlan, launchOptions);
                } else {
                    launchBoundedSelectionPlan(serverPlan, launchOptions);
                }
            }).fail(function () {
                if (!isLaunchCurrent()) {
                    notifyLaunchCanceled();
                    return;
                }
                abortBoundedProgressLaunch(i18n.selectionLaunchError || i18n.saveError || '');
            });
            return;
        }

        const needsLearningExpansion = normalizedMode === 'learning' && initialSessionWordIds.length < LEARNING_MIN_CHUNK_SIZE;
        const ensureOptions = needsLearningExpansion ? {} : {
            sessionWordIds: initialSessionWordIds
        };
        ensureOptions.rejectOnFailure = true;
        ensureOptions.requestTimeoutMs = requestTimeoutMs;
        ensureOptions.onRequest = notifyLaunchRequest;
        ensureOptions.isRequestCurrent = isLaunchCurrent;

        notifyLaunchStage('hydrate');
        ensureWordsForCategories(initialLaunchPlan.categoryIds, ensureOptions).done(function () {
            if (!isLaunchCurrent()) {
                notifyLaunchCanceled();
                return;
            }
            const launchPlan = buildProgressSelectionLaunchPlan(normalizedMode, selectedIds, opts);
            const launchSessionWordIds = uniqueIntList(launchPlan.sessionWordIds || []);
            if (!Array.isArray(launchPlan.categoryIds) || !launchPlan.categoryIds.length || launchSessionWordIds.length < minimumWordCount) {
                notifyLaunchFailure(i18n.noWordsInSelection || '');
                return;
            }

            chunkSession = null;
            const randomize = opts.randomize === true && boundedModeAutomaticallyContinues(normalizedMode);
            const launchWordIds = randomize ? shuffleList(launchSessionWordIds) : launchSessionWordIds;
            launchFlashcards(normalizedMode, launchPlan.categoryIds, launchWordIds, {
                source: 'wordset_progress_selection_start',
                chunked: false,
                sessionStarMode: 'normal',
                randomizeSessionCategoryOrder: randomize,
                allowSessionCategoryDisplay: true,
                skipCompatibilityFilter: true,
                details: Object.assign({}, launchPlan.details, { preserve_category_order: !randomize }),
                launchUi: launchUi,
                launchUiCleanup: launchUiCleanup,
                isLaunchCurrent: isLaunchCurrent,
                onLaunchRequest: notifyLaunchRequest,
                suppressFailureAlert: typeof opts.onLaunchFailure === 'function',
                onLaunchCommitted: notifyLaunchCommitted,
                onLaunchStage: notifyLaunchStage,
                onLaunchFailure: function () {
                    notifyLaunchFailure(i18n.selectionLaunchError || i18n.saveError || '');
                },
                onLaunchCanceled: notifyLaunchCanceled,
                launchToken: reservedLaunchToken
            });
        }).fail(function (_xhr, statusText) {
            if (!isLaunchCurrent() || String(statusText || '').toLowerCase() === 'abort') {
                notifyLaunchCanceled();
                return;
            }
            notifyLaunchFailure(i18n.selectionLaunchError || i18n.saveError || '');
        });
    }

    function finishProgressSelectionLaunch(token, state, spec, options) {
        if (token !== progressSelectionLaunchToken) {
            return;
        }
        const opts = (options && typeof options === 'object') ? options : {};
        const cleanup = progressSelectionLaunchCleanup;
        const reservedFlashcardLaunchToken = progressSelectionFlashcardLaunchToken;
        unbindProgressSelectionLaunchDismissHandlers();
        progressSelectionFlashcardLaunchToken = 0;
        progressSelectionLaunchRequest = null;
        progressSelectionLaunchCleanup = null;
        if (!opts.preserveLaunchUi && typeof cleanup === 'function') {
            cleanup();
        }
        if (reservedFlashcardLaunchToken) {
            finishFlashcardLaunch(reservedFlashcardLaunchToken);
        }
        setProgressSelectionLaunchState(state, spec);
    }

    function scheduleProgressSelectionLaunchWork(callback) {
        const run = typeof callback === 'function' ? callback : function () {};
        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(function () {
                window.setTimeout(run, 0);
            });
            return;
        }
        window.setTimeout(run, 0);
    }

    function startProgressAllFilteredSelectionLaunch(spec) {
        const launchSpec = (spec && typeof spec === 'object') ? spec : null;
        if (progressSelectionLaunchBusy || !progressSelectionLaunchSpecIsCurrent(launchSpec)) {
            return;
        }

        progressPendingSelectionFilterKey = null;
        const expectedWordCount = progressSelectedAllWordCountPending
            ? Math.max(0, parseInt(analytics.summary && analytics.summary.total_words, 10) || 0)
            : getProgressAllFilteredSelectionCount();
        const expectedRequestTimeoutMs = progressSelectionLaunchRequestTimeoutMs(expectedWordCount);

        const reservedFlashcardLaunchToken = beginFlashcardLaunch({ owner: 'progress' });
        const token = ++progressSelectionLaunchToken;
        progressSelectionFlashcardLaunchToken = reservedFlashcardLaunchToken;
        const progressLaunchIsCurrent = function () {
            return token === progressSelectionLaunchToken
                && flashcardLaunchIsCurrent(reservedFlashcardLaunchToken)
                && progressSelectionLaunchSpecIsCurrent(launchSpec);
        };
        const trackLaunchRequest = function (request) {
            if (!request || typeof request.abort !== 'function') {
                return;
            }
            if (!progressLaunchIsCurrent() || !progressSelectionLaunchBusy) {
                try { request.abort(); } catch (_) { /* no-op */ }
                return;
            }
            trackFlashcardLaunchRequest(reservedFlashcardLaunchToken, request);
            progressSelectionLaunchRequest = request;
            if (typeof request.always === 'function') {
                request.always(function () {
                    if (progressSelectionLaunchRequest === request) {
                        progressSelectionLaunchRequest = null;
                    }
                });
            }
        };
        const launchUi = openFlashcardLaunchLoadingState(launchSpec.mode);
        const launchUiCleanup = createFlashcardLaunchLoadingCleanup(launchUi);
        progressSelectionLaunchCleanup = launchUiCleanup;
        setProgressSelectionLaunchState('loading', launchSpec);
        setProgressSelectionLaunchStage('ids');
        bindProgressSelectionLaunchDismissHandlers(token);
        scheduleProgressSelectionLaunchWork(function () {
            if (!progressLaunchIsCurrent()) {
                finishProgressSelectionLaunch(token, '', null);
                return;
            }
            fetchProgressAllFilteredSelectionWordIds(launchSpec, {
                onRequest: trackLaunchRequest,
                requestTimeoutMs: expectedRequestTimeoutMs
            }).done(function (wordIds) {
                if (!progressLaunchIsCurrent()) {
                    finishProgressSelectionLaunch(token, '', null);
                    return;
                }
                if (!wordIds.length) {
                    finishProgressSelectionLaunch(token, '', null);
                    setProgressStatus(i18n.noWordsInSelection || '', '');
                    return;
                }
                launchProgressSelectionModeWithIds(launchSpec.mode, wordIds, {
                    categoryIds: launchSpec.launchCategoryIds,
                    randomize: true,
                    launchSpec: launchSpec,
                    launchUi: launchUi,
                    launchUiCleanup: launchUiCleanup,
                    requestTimeoutMs: progressSelectionLaunchRequestTimeoutMs(wordIds.length),
                    continuationRequestTimeoutMs: SELECTION_LAUNCH_REQUEST_TIMEOUT_MS,
                    launchToken: reservedFlashcardLaunchToken,
                    isLaunchCurrent: progressLaunchIsCurrent,
                    onLaunchRequest: trackLaunchRequest,
                    onLaunchCleanupReady: function (cleanup) {
                        if (!progressLaunchIsCurrent()) {
                            if (typeof cleanup === 'function') {
                                cleanup();
                            }
                            return;
                        }
                        progressSelectionLaunchCleanup = typeof cleanup === 'function' ? cleanup : null;
                    },
                    onLaunchCommitted: function () {
                        finishProgressSelectionLaunch(token, '', null, { preserveLaunchUi: true });
                    },
                    onLaunchStage: function (stage) {
                        if (progressLaunchIsCurrent()) {
                            setProgressSelectionLaunchStage(stage);
                        }
                    },
                    onLaunchFailure: function (message) {
                        finishProgressSelectionLaunch(token, message ? 'error' : '', message ? launchSpec : null);
                    },
                    onLaunchCanceled: function () {
                        finishProgressSelectionLaunch(token, '', null);
                    }
                });
            }).fail(function (_xhr, statusText) {
                if (!progressLaunchIsCurrent()) {
                    return;
                }
                if (String(statusText || '').toLowerCase() === 'abort') {
                    finishProgressSelectionLaunch(token, '', null);
                    return;
                }
                finishProgressSelectionLaunch(token, 'error', launchSpec);
            });
        });
    }

    function launchProgressSelectionMode(mode) {
        clearBoundedSessionContinuation(chunkSession);
        chunkSession = null;
        const normalizedMode = normalizeMode(mode) || 'practice';
        if (progressAllFilteredSelectionIsActive()) {
            const spec = buildProgressAllFilteredSelectionLaunchSpec(normalizedMode);
            if (!spec) {
                alert(i18n.noWordsInSelection || '');
                return;
            }
            startProgressAllFilteredSelectionLaunch(spec);
            return;
        }

        const reservedFlashcardLaunchToken = beginFlashcardLaunch({ owner: 'progress' });
        progressSelectionFlashcardLaunchToken = reservedFlashcardLaunchToken;
        const releaseProgressFlashcardLaunch = function () {
            if (progressSelectionFlashcardLaunchToken === reservedFlashcardLaunchToken) {
                progressSelectionFlashcardLaunchToken = 0;
                progressSelectionLaunchCleanup = null;
            }
            finishFlashcardLaunch(reservedFlashcardLaunchToken);
        };
        launchProgressSelectionModeWithIds(normalizedMode, getProgressSelectedWordIds(), {
            randomize: true,
            launchToken: reservedFlashcardLaunchToken,
            isLaunchCurrent: function () {
                return flashcardLaunchIsCurrent(reservedFlashcardLaunchToken);
            },
            onLaunchCleanupReady: function (cleanup) {
                if (!flashcardLaunchIsCurrent(reservedFlashcardLaunchToken)) {
                    if (typeof cleanup === 'function') {
                        cleanup();
                    }
                    return;
                }
                progressSelectionLaunchCleanup = typeof cleanup === 'function' ? cleanup : null;
            },
            onLaunchCommitted: releaseProgressFlashcardLaunch,
            onLaunchFailure: function (message) {
                releaseProgressFlashcardLaunch();
                if (message) {
                    alert(message);
                }
            },
            onLaunchCanceled: releaseProgressFlashcardLaunch
        });
    }

    function buildProgressWordRowElement(row, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const renderGenderTable = !!opts.renderGenderTable;
        const selectedLookup = (opts.selectedLookup && typeof opts.selectedLookup === 'object')
            ? opts.selectedLookup
            : {};
        const rowId = parseInt(row && row.id, 10) || 0;
        const isSelected = !!selectedLookup[rowId];
        const $tr = $('<tr>', {
            'data-word-id': rowId,
            class: isSelected ? 'is-selected' : ''
        });

        const $starCell = $('<td>');
        if (allowStars) {
            const isStarred = isWordStarred(rowId);
            const starLabel = isStarred ? (i18n.analyticsUnstarWord || '') : (i18n.analyticsStarWord || '');
            $('<button>', {
                type: 'button',
                class: 'll-wordset-progress-star ll-tools-star-button' + (isStarred ? ' active' : ''),
                'data-ll-wordset-progress-word-star': rowId,
                'aria-pressed': isStarred ? 'true' : 'false',
                'aria-label': starLabel,
                title: starLabel
            }).appendTo($starCell);
        } else {
            $starCell.attr('data-ll-wordset-progress-star-placeholder', '').prop('hidden', true);
        }
        $starCell.appendTo($tr);

        const primaryWord = progressWordTitle(row);
        const secondaryWord = String(row.translation || '').trim();
        const imageUrl = String(row.image || '').trim();
        const $wordCell = $('<td>');
        const $wordContent = $('<div>', {
            class: 'll-wordset-progress-word-cell'
                + (imageUrl ? ' ll-wordset-progress-word-cell--has-thumb' : ' ll-wordset-progress-word-cell--text-only')
        });
        if (imageUrl) {
            const $wordThumb = $('<span>', { class: 'll-wordset-progress-word-thumb' });
            const $img = $('<img>', {
                src: imageUrl,
                alt: primaryWord || secondaryWord || '',
                loading: 'lazy',
                decoding: 'async',
                fetchpriority: 'low'
            });
            $img.appendTo($wordThumb);
            if ($img[0]) {
                bindWordsetThumbImageLoadState($img[0]);
            }
            $wordContent.append($wordThumb);
        }
        const $wordBody = $('<div>', { class: 'll-wordset-progress-word-body' });
        const $wordMain = $('<div>', { class: 'll-wordset-progress-word-main' });
        $('<span>', {
            class: 'll-wordset-progress-word-main-text',
            dir: 'auto',
            text: protectMaqafNoBreak(primaryWord)
        }).appendTo($wordMain);
        $('<span>', {
            class: 'll-wordset-progress-word-main-sub',
            dir: 'auto',
            text: protectMaqafNoBreak(secondaryWord)
        }).appendTo($wordMain);
        $wordBody.append($wordMain);
        $wordContent.append($wordBody);
        const $audioButton = buildProgressWordAudioButton(row);
        if ($audioButton.length) {
            $('<div>', { class: 'll-wordset-progress-word-audio-row' })
                .append($audioButton)
                .appendTo($wordContent);
        }
        $wordCell.append($wordContent).appendTo($tr);

        const $categoryCell = $('<td>');
        const categoryIds = Array.isArray(row.category_ids) ? row.category_ids : [];
        const categoryLabels = Array.isArray(row.category_labels) ? row.category_labels : [];
        const categoryUrls = Array.isArray(row.category_urls) ? row.category_urls : [];
        let renderedCategories = 0;
        categoryIds.forEach(function (categoryId, index) {
            const cid = parseInt(categoryId, 10) || 0;
            if (!cid) { return; }
            const meta = categoryMetaById(cid);
            const label = String(categoryLabels[index] || (meta && meta.label) || '').trim();
            if (!label) { return; }
            if (renderedCategories > 0) {
                $categoryCell.append(document.createTextNode(', '));
            }
            const url = String(categoryUrls[index] || (meta && meta.url) || '').trim();
            if (url) {
                $('<a>', {
                    class: 'll-wordset-progress-category-link',
                    href: url,
                    dir: 'auto',
                    text: label
                }).appendTo($categoryCell);
            } else {
                $('<span>', { dir: 'auto', text: label }).appendTo($categoryCell);
            }
            renderedCategories += 1;
        });
        if (!renderedCategories) {
            const fallbackLabel = String(row.category_label || '').trim();
            const fallbackUrl = String(row.category_url || '').trim();
            if (fallbackLabel && fallbackUrl) {
                $('<a>', {
                    class: 'll-wordset-progress-category-link',
                    href: fallbackUrl,
                    dir: 'auto',
                    text: fallbackLabel
                }).appendTo($categoryCell);
            } else {
                $('<span>', { dir: 'auto', text: fallbackLabel }).appendTo($categoryCell);
            }
        }
        $categoryCell.appendTo($tr);

        $('<td>', {
            class: 'll-wordset-progress-col--part-of-speech'
        }).append(buildProgressPartOfSpeechPill(row)).appendTo($tr);

        const $statusCell = $('<td>');
        if (renderGenderTable) {
            $statusCell.append(buildGenderWordLabelPill(row));
        } else {
            const iconKey = (row.status === 'mastered') ? 'mastered' : ((row.status === 'studied') ? 'studied' : 'new');
            const statusHtml = buildProgressIconMarkup(iconKey, 'll-wordset-progress-status-icon');
            $('<span>', {
                class: 'll-wordset-progress-status-pill ll-wordset-progress-status-pill--' + iconKey,
                html: statusHtml + '<span class="ll-wordset-progress-status-label">' + escapeHtml(analyticsStatusLabel(row.status)) + '</span>'
            }).appendTo($statusCell);
        }
        $statusCell.appendTo($tr);

        if (renderGenderTable) {
            $('<td>', {
                class: 'll-wordset-progress-num-cell ll-wordset-progress-num-cell--difficulty ll-wordset-progress-num-cell--gender-level'
            }).append(buildGenderLevelPill(row)).appendTo($tr);
            $('<td>', {
                class: 'll-wordset-progress-num-cell ll-wordset-progress-num-cell--seen',
                text: analyticsWordGenderSeen(row)
            }).appendTo($tr);
            $('<td>', {
                class: 'll-wordset-progress-num-cell ll-wordset-progress-num-cell--wrong ll-wordset-progress-col--wrong',
                text: ''
            }).appendTo($tr);
        } else {
            const difficulty = analyticsWordDifficulty(row);
            $('<td>', {
                class: 'll-wordset-progress-num-cell ll-wordset-progress-num-cell--difficulty'
                    + (analyticsWordIsDifficult(row) ? ' is-difficult' : ''),
                text: difficulty
            }).appendTo($tr);
            $('<td>', {
                class: 'll-wordset-progress-num-cell ll-wordset-progress-num-cell--seen',
                text: analyticsWordSeen(row)
            }).appendTo($tr);
            $('<td>', {
                class: 'll-wordset-progress-num-cell ll-wordset-progress-num-cell--wrong ll-wordset-progress-col--wrong',
                text: analyticsWordWrong(row)
            }).appendTo($tr);
        }

        const lastSeenSource = renderGenderTable ? analyticsWordGenderProgress(row).last_seen_at : (row.last_reviewed_at || row.last_seen_at);
        const wordLastFull = formatAnalyticsLastSeen(lastSeenSource);
        const wordLastDate = formatAnalyticsLastSeenDate(lastSeenSource);
        const $wordLastCell = $('<td>', { class: 'll-wordset-progress-last-cell' });
        $('<span>', { class: 'll-wordset-progress-last-full', text: wordLastFull }).appendTo($wordLastCell);
        $('<span>', { class: 'll-wordset-progress-last-date', text: wordLastDate }).appendTo($wordLastCell);
        $wordLastCell.appendTo($tr);

        return $tr[0];
    }

    function captureProgressWordScrollAnchor() {
        const wrapEl = $progressWordTableWrap[0];
        const wrapRect = wrapEl ? wrapEl.getBoundingClientRect() : null;
        const viewportTop = Math.max(0, wrapRect ? wrapRect.top : 0);
        const viewportBottom = Math.min(window.innerHeight, wrapRect ? wrapRect.bottom : window.innerHeight);
        const row = Array.from($progressWordRows[0].children).find(function (node) {
            const rect = node.getBoundingClientRect();
            return rect.bottom > viewportTop && rect.top < viewportBottom;
        });
        return row ? { row: row, top: row.getBoundingClientRect().top, wrap: wrapEl } : null;
    }

    function restoreProgressWordScrollAnchor(anchor) {
        if (!anchor || !anchor.row.isConnected) { return; }
        const delta = anchor.row.getBoundingClientRect().top - anchor.top;
        if (anchor.wrap && anchor.wrap.scrollHeight > anchor.wrap.clientHeight + 8) {
            anchor.wrap.scrollTop += delta;
        } else if (delta) {
            window.scrollBy(0, delta);
        }
    }

    function setProgressWordColumnWidths(preserveRows) {
        const table = $progressWordRows.closest('table')[0];
        if (!table) { return; }
        if (!preserveRows) {
            table.classList.remove('has-paged-column-widths');
            return;
        }
        if (window.innerWidth <= 860 || table.classList.contains('has-paged-column-widths')) { return; }
        const firstRow = table.rows[0];
        const tableWidth = table.getBoundingClientRect().width;
        if (!firstRow || !tableWidth) { return; }
        Array.from(firstRow.cells).forEach(function (cell, index) {
            table.style.setProperty('--ll-progress-column-' + (index + 1),
                (100 * cell.getBoundingClientRect().width / tableWidth) + '%');
        });
        table.classList.add('has-paged-column-widths');
    }

    function renderProgressWordTable(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const preserveRows = !!opts.preserveRows && !analyticsWordRenderTimer;
        const token = parseInt(opts.token, 10) || (++analyticsWordRenderToken);
        if (!$progressWordRows.length) { return; }

        clearTimeout(analyticsWordRenderTimer);
        analyticsWordRenderTimer = null;
        clearTimeout(analyticsWordLoadingTimer);
        analyticsWordLoadingTimer = null;
        clearProgressWordChunkTask();

        if (!preserveRows) {
            stopProgressWordAudio();
        }
        const rows = buildProgressWordRowsForDisplay();
        if (progressAnalyticsLoading && (!!analytics.wordsOmitted || !rows.length)) {
            syncProgressSelectionControls([]);
            renderProgressTableLoadingSkeleton($progressWordRows, 'words');
            renderProgressWordPaginationControls();
            return;
        }

        const scrollAnchor = preserveRows ? captureProgressWordScrollAnchor() : null;
        const hadPartOfSpeech = $progressRoot.hasClass('has-part-of-speech');
        renderProgressTableModeState();
        if (hadPartOfSpeech !== $progressRoot.hasClass('has-part-of-speech')) {
            setProgressWordColumnWidths(false);
        }
        setProgressWordColumnWidths(preserveRows);
        if (!preserveRows) {
            $progressWordRows.empty();
        }
        $progressWordRows.removeAttr('aria-busy');
        const renderGenderTable = isGenderProgressViewActive();
        syncProgressSelectionControls(rows);
        const selectedLookup = {};
        if (progressAllFilteredSelectionIsActive()) {
            rows.forEach(function (row) {
                const wordId = parseInt(row && row.id, 10) || 0;
                if (wordId > 0) {
                    selectedLookup[wordId] = true;
                }
            });
        } else {
            getProgressSelectedWordIds().forEach(function (id) {
                selectedLookup[id] = true;
            });
        }

        if (!rows.length) {
            if (progressAnalyticsFailed && (!progressAnalyticsLoaded || !!analytics.wordsOmitted)) {
                renderProgressWordPaginationControls();
                return;
            }
            $('<tr>').append(
                $('<td>', { colspan: 9, text: i18n.analyticsNoRows || '' })
            ).appendTo($progressWordRows);
            renderProgressWordPaginationControls();
            return;
        }

        // Continuations retain the existing DOM and table height. Only build
        // missing rows, inserting them in the current client-side sort order.
        const existingRows = {};
        if (preserveRows) {
            $progressWordRows.children('[data-word-id]').each(function () {
                existingRows[this.getAttribute('data-word-id')] = this;
            });
        }
        const insertBeforeRows = {};
        let nextExistingRow = null;
        for (let index = rows.length - 1; index >= 0; index -= 1) {
            const wordId = rows[index].id;
            if (existingRows[wordId]) {
                nextExistingRow = existingRows[wordId];
            } else {
                insertBeforeRows[wordId] = nextExistingRow;
            }
        }
        const missingRows = rows.filter(function (row) { return !existingRows[row.id]; });

        renderProgressRowsProgressively({
            $body: $progressWordRows,
            rows: missingRows,
            insertBatch: preserveRows ? function (fragment) {
                const anchor = captureProgressWordScrollAnchor();
                while (fragment.firstChild) {
                    const node = fragment.firstChild;
                    $progressWordRows[0].insertBefore(node, insertBeforeRows[node.getAttribute('data-word-id')] || null);
                }
                restoreProgressWordScrollAnchor(anchor);
            } : null,
            buildRow: function (row) {
                return buildProgressWordRowElement(row, {
                    renderGenderTable: renderGenderTable,
                    selectedLookup: selectedLookup
                });
            },
            getToken: function () {
                return analyticsWordRenderToken;
            },
            clearAnyTask: clearProgressWordChunkTask,
            clearTaskForToken: clearProgressWordChunkTaskForToken,
            setTask: setProgressWordChunkTask,
            initialCount: getProgressTableInitialRowCount('words'),
            chunkSize: getProgressTableChunkSize('words'),
            token: token
        });
        renderProgressWordPaginationControls();
        restoreProgressWordScrollAnchor(scrollAnchor);
        scheduleProgressWordsAutoLoadCheck(140);
    }

    function setProgressTab(nextTab, options) {
        if (!$progressRoot.length) { return; }
        const opts = (options && typeof options === 'object') ? options : {};
        const previousTab = analyticsTab;
        analyticsTab = (nextTab === 'words') ? 'words' : 'categories';
        if (analyticsTab !== 'words') {
            stopProgressWordAudio();
        }
        if (analyticsTab === 'words') {
            clearTimeout(analyticsCategoryRenderTimer);
            analyticsCategoryRenderTimer = null;
            clearTimeout(analyticsCategoryLoadingTimer);
            analyticsCategoryLoadingTimer = null;
            analyticsCategoryRenderToken += 1;
            setProgressCategoryLoading(false);
            clearProgressCategoryChunkTask();
            $progressCategoryRows.removeAttr('aria-busy');
        } else {
            clearTimeout(analyticsWordRenderTimer);
            analyticsWordRenderTimer = null;
            clearTimeout(analyticsWordLoadingTimer);
            analyticsWordLoadingTimer = null;
            analyticsWordRenderToken += 1;
            setProgressWordLoading(false);
            clearProgressWordChunkTask();
            $progressWordRows.removeAttr('aria-busy');
        }
        $progressTabButtons.each(function () {
            const tab = String($(this).attr('data-ll-wordset-progress-tab') || '');
            const active = tab === analyticsTab;
            $(this)
                .toggleClass('active', active)
                .attr('aria-selected', active ? 'true' : 'false')
                .attr('tabindex', active ? '0' : '-1');
        });
        $progressPanels.each(function () {
            const panel = String($(this).attr('data-ll-wordset-progress-panel') || '');
            $(this).prop('hidden', panel !== analyticsTab);
        });
        if (!opts.skipPersist) {
            writeProgressTabPreference(analyticsTab);
        }
        if (analyticsTab !== 'words' && $progressSelectionBar.length) {
            $progressSelectionBar.prop('hidden', true);
        }
        if (opts.skipRender || previousTab === analyticsTab) {
            return;
        }
        if (analyticsTab === 'words') {
            renderProgressWordTable();
            scheduleProgressWordsAutoLoadCheck(120);
            return;
        }
        renderProgressCategoryTable();
    }

    function renderProgressAnalytics() {
        if (!$progressRoot.length) { return; }
        renderProgressScope();
        renderProgressSummary();
        renderProgressGenderSection();
        renderProgressTableModeState();
        renderProgressDailyGraph();
        renderProgressWordColumnFilterOptions();
        renderProgressCategoryFilterOptions();
        renderProgressFilterTriggerStates();
        renderProgressSortState();
        renderProgressCategorySortState();
        closeProgressFilterPops('');
        setProgressWordLoading(false);
        setProgressCategoryLoading(false);
        setProgressTab(analyticsTab, {
            skipPersist: true,
            skipRender: true
        });
        if (analyticsTab === 'words') {
            renderProgressWordTable();
            if (!progressAnalyticsLoading) {
                clearProgressTableLoadingSkeleton($progressCategoryRows);
            }
        } else {
            renderProgressCategoryTable();
            if (!progressAnalyticsLoading) {
                clearProgressTableLoadingSkeleton($progressWordRows);
            }
        }
        const hasRows = (Array.isArray(analytics.words) && analytics.words.length > 0) ||
            (Array.isArray(analytics.categories) && analytics.categories.length > 0);
        if (hasRows && !progressAnalyticsFailed && !progressWordPageFailed) {
            setProgressStatus('', '');
        }
    }

    function setAnalyticsProgressMode(mode, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const nextMode = (normalizeProgressDisplayMode(mode) === 'gender' && hasGenderProgressTableData())
            ? 'gender'
            : '';
        const changed = analyticsProgressMode !== nextMode;
        analyticsProgressMode = nextMode;

        if (!opts.preserveFilters) {
            resetProgressTableFilters();
        }
        if (!opts.preserveSorts) {
            setProgressTableSortDefaults(nextMode);
        }

        if (opts.preferTab === 'words' || opts.preferTab === 'categories') {
            analyticsTab = opts.preferTab;
        }
        renderProgressAnalytics();
        return changed;
    }

    function setProgressStatus(message, stateClass) {
        if (!$progressStatus.length) { return; }
        const text = String(message || '').trim();
        $progressStatus.removeClass('is-loading is-error');
        $progressRetry.prop('hidden', stateClass !== 'error');
        if (!text) {
            $progressStatus.text('').hide();
            return;
        }
        if (stateClass === 'loading') {
            $progressStatus.addClass('is-loading');
        } else if (stateClass === 'error') {
            $progressStatus.addClass('is-error');
        }
        $progressStatus.text(text).show();
    }

    function deferProgressAnalyticsRefreshUntilClose(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const preserveAllowedTimer = !!(
            analyticsTimer
            && analyticsTimerOptions
            && analyticsTimerOptions.allowWhileFlashcardOpen
        );
        const deferredOptions = preserveAllowedTimer
            ? opts
            : mergeProgressAnalyticsRefreshOptions(analyticsTimerOptions, opts);
        pendingProgressAnalyticsRefreshAfterClose = true;
        pendingProgressAnalyticsRefreshOptions = mergeProgressAnalyticsRefreshOptions(
            pendingProgressAnalyticsRefreshOptions,
            deferredOptions
        );
        if (!preserveAllowedTimer) {
            clearTimeout(analyticsTimer);
            analyticsTimer = null;
            analyticsTimerOptions = null;
        }
    }

    function flushDeferredProgressAnalyticsRefresh() {
        if (!pendingProgressAnalyticsRefreshAfterClose) {
            return;
        }

        const opts = Object.assign({}, pendingProgressAnalyticsRefreshOptions || {}, {
            silent: true
        });
        pendingProgressAnalyticsRefreshAfterClose = false;
        pendingProgressAnalyticsRefreshOptions = null;
        scheduleProgressAnalyticsRefresh(120, opts);
    }

    function mergeProgressAnalyticsRefreshOptions(current, incoming) {
        const next = (incoming && typeof incoming === 'object') ? incoming : null;
        if (!current || typeof current !== 'object') {
            return Object.assign({}, next || {});
        }
        if (!next) { return Object.assign({}, current); }
        const merged = Object.assign({}, current, next);
        merged.silent = !!current.silent && !!next.silent;
        merged.showWordLoading = !!current.showWordLoading || !!next.showWordLoading;
        merged.allowWhileFlashcardOpen = !!current.allowWhileFlashcardOpen || !!next.allowWhileFlashcardOpen;
        return merged;
    }

    function refreshProgressAnalyticsIfStale(maxAge) {
        if (document.visibilityState === 'hidden' || analyticsInFlightRequest || analyticsTimer
            || progressSelectionLaunchBusy || pendingProgressAnalyticsRefreshAfterClose) { return; }
        const now = Date.now();
        if (progressAnalyticsLastSuccessfulRequestAt !== null
            && now >= progressAnalyticsLastSuccessfulRequestAt
            && now - progressAnalyticsLastSuccessfulRequestAt < maxAge) { return; }
        // Returning focus/visibility events can arrive together. Keep failures
        // bounded too, while ordinary manual and study refreshes remain immediate.
        if (progressAnalyticsLastFreshnessAttemptAt !== null
            && now >= progressAnalyticsLastFreshnessAttemptAt
            && now - progressAnalyticsLastFreshnessAttemptAt < PROGRESS_ANALYTICS_RETURN_REFRESH_MS) { return; }
        progressAnalyticsLastFreshnessAttemptAt = now;
        scheduleProgressAnalyticsRefresh(80, { silent: true });
    }

    function scheduleProgressAnalyticsFreshnessCheck(delay) {
        if (!$progressRoot.length || !isLoggedIn) { return; }
        clearTimeout(progressAnalyticsFreshnessTimer);
        const delayMs = Number.isFinite(Number(delay)) ? Number(delay) : PROGRESS_ANALYTICS_IDLE_REFRESH_MS;
        progressAnalyticsFreshnessTimer = setTimeout(function () {
            progressAnalyticsFreshnessTimer = null;
            // The hourly retry also bounds a failed or hidden-page refresh.
            scheduleProgressAnalyticsFreshnessCheck(PROGRESS_ANALYTICS_IDLE_REFRESH_MS);
            refreshProgressAnalyticsIfStale(PROGRESS_ANALYTICS_IDLE_REFRESH_MS);
        }, Math.max(80, delayMs));
    }

    function requestProgressAnalytics(data) {
        const request = $.post(ajaxUrl, data);
        if (typeof request.abort === 'function') {
            const timer = setTimeout(() => request.abort('timeout'), PROGRESS_ANALYTICS_REQUEST_TIMEOUT_MS);
            request.always(() => clearTimeout(timer));
        }
        return request;
    }

    function readProgressWordPage(response, requestedOffset) {
        const raw = response?.success && response.data?.analytics;
        if (!Array.isArray(raw?.words)) return null;
        const page = normalizeAnalytics(raw);
        const pagination = page.wordsPagination;
        const end = requestedOffset + page.words.length;
        // Gaps silently skip words and a repeated offset can loop viewport autoload.
        if (page.wordsOmitted || pagination.offset !== requestedOffset || page.words.length !== raw.words.length
            || (pagination.hasMore && (!page.words.length || pagination.nextOffset !== end || end >= pagination.total))
            || (pagination.enabled && !pagination.hasMore && end < pagination.total)) {
            return null;
        }
        return page;
    }

    function failProgressAnalyticsRefresh() {
        progressPreparationDeadline = 0;
        progressPreparationResumeAfter = 0;
        progressWordPendingFilterKey = null;
        invalidateProgressWordIdsSnapshot();
        progressAnalyticsLoading = false;
        progressAnalyticsFailed = true;
        syncProgressSelectionControls(buildProgressWordRowsForDisplay());
        setSummaryMetricsLoadingState(false);
        if (!progressAnalyticsLoaded || analytics.wordsOmitted) {
            renderProgressAnalytics();
        }
        setProgressStatus(i18n.analyticsUnavailable || '', 'error');
    }

    function refreshProgressAnalyticsNow(options) {
        const requestedOptions = (options && typeof options === 'object') ? options : {};
        const opts = mergeProgressAnalyticsRefreshOptions(analyticsTimerOptions, requestedOptions);
        if (!$progressRoot.length || !isLoggedIn || !ajaxUrl || !nonce) {
            return $.Deferred().resolve(null).promise();
        }
        clearTimeout(analyticsTimer);
        analyticsTimer = null;
        analyticsTimerOptions = null;
        if (isFlashcardOpen && !opts.allowWhileFlashcardOpen) {
            deferProgressAnalyticsRefreshUntilClose(opts);
            return $.Deferred().resolve(null).promise();
        }
        if (analyticsInFlightRequest) {
            queuedAnalyticsRefreshOptions = mergeProgressAnalyticsRefreshOptions(
                mergeProgressAnalyticsRefreshOptions(
                    analyticsInFlightOptions,
                    queuedAnalyticsRefreshOptions
                ),
                opts
            );
            // The current response belongs to the state that was visible when
            // it started. A queued refresh means that state is already stale,
            // so do not render its payload or transient error before the
            // trailing request resolves.
            analyticsRequestToken += 1;
            return analyticsInFlightRequest;
        }
        const token = ++analyticsRequestToken;
        const requestStartedAt = Date.now();
        progressWordPageRequestToken += 1;
        progressWordPageFailed = false;
        setProgressWordPageLoading(false);
        pendingProgressAnalyticsRefreshAfterClose = false;
        pendingProgressAnalyticsRefreshOptions = null;
        const showInitialSectionLoading = view === 'progress'
            && (!progressAnalyticsLoaded || !!analytics.wordsOmitted);
        if (showInitialSectionLoading) {
            progressAnalyticsLoading = true;
            progressAnalyticsFailed = false;
            renderProgressDailyGraph();
            if (analyticsTab === 'words') {
                renderProgressWordTable();
            } else {
                renderProgressCategoryTable();
            }
        }
        const wordFilterPayload = buildProgressWordRequestFilter();
        const wordFilterKey = getProgressWordRequestFilterKey(wordFilterPayload);
        invalidateProgressWordIdsSnapshot();
        const wordIdsSnapshotGeneration = progressWordIdsSnapshotGeneration;
        if (wordFilterKey !== progressWordRequestFilterKey) {
            progressWordPendingFilterKey = wordFilterKey;
            syncProgressSelectionControls([]);
        }
        if (opts.showWordLoading) {
            setProgressWordLoading(true);
        }
        const showInitialProgressSummaryLoading = view === 'progress' && !progressAnalyticsLoaded && !opts.silent;
        if (showInitialProgressSummaryLoading) {
            setSummaryMetricsLoadingState(true);
            renderProgressSummary();
        }
        if (!opts.silent) {
            setProgressStatus(i18n.analyticsLoading || '', 'loading');
        }
        const analyticsRequestData = {
            action: 'll_user_study_analytics',
            curriculum_review: 1,
            nonce: nonce,
            wordset_id: wordsetId,
            days: 14,
            include_words: 1,
            include_word_ids: wordFilterKey ? 1 : 0,
            word_limit: PROGRESS_WORD_PAGE_SIZE,
            word_offset: 0
        };
        if (progressPreparationResumeAfter > 0) {
            analyticsRequestData.curriculum_resume_after = progressPreparationResumeAfter;
        }
        const analyticsRequestIncludesHidden = !!progressIncludeHidden;
        const analyticsRequestCategoryIds = analyticsRequestIncludesHidden ? [] : getVisibleCategoryIds();
        if (analyticsRequestIncludesHidden) {
            analyticsRequestData.include_ignored = 1;
            analyticsRequestData.category_ids = [];
        } else {
            analyticsRequestData.category_ids = analyticsRequestCategoryIds;
        }
        appendProgressWordRequestFilter(analyticsRequestData, wordFilterPayload);

        const request = requestProgressAnalytics(analyticsRequestData);
        analyticsInFlightRequest = request;
        analyticsInFlightOptions = Object.assign({}, opts);
        return request.done(function (res) {
            if (token !== analyticsRequestToken || wordFilterKey !== getCurrentProgressWordRequestFilterKey()) { return; }
            if (isFlashcardOpen && !opts.allowWhileFlashcardOpen) {
                deferProgressAnalyticsRefreshUntilClose(opts);
                return;
            }
            const firstPage = readProgressWordPage(res, 0);
            if (firstPage) {
                analytics = firstPage;
                // Freshness belongs to request start, so a stalled response
                // cannot extend the lifetime of a time-dependent selection.
                progressAnalyticsLastSuccessfulRequestAt = requestStartedAt;
                scheduleProgressAnalyticsFreshnessCheck(PROGRESS_ANALYTICS_IDLE_REFRESH_MS
                    - Math.max(0, Date.now() - requestStartedAt));
                progressAnalyticsLoading = false;
                progressAnalyticsFailed = false;
                progressWordPagination = analytics.wordsPagination || null;
                progressWordRequestFilterKey = wordFilterKey;
                progressWordPendingFilterKey = null;
                if (!progressSelectionLaunchBusy && progressSelectedAllWordFilterKey === (wordFilterKey || ALL_PROGRESS_WORDS_FILTER_KEY)) {
                    progressSelectedAllWordCountIsExact = false;
                }
                const filteredWordIds = uniqueIntList(analytics.wordIds || []);
                const filteredWordTotal = Math.max(0, parseInt(getProgressWordPagination().total, 10) || 0);
                progressWordIdsSnapshotSignature = progressWordIdsSnapshotGeneration === wordIdsSnapshotGeneration
                    && wordFilterKey
                    && filteredWordIds.length > 0
                    && filteredWordIds.length === filteredWordTotal
                    ? progressSelectionWordIdsSnapshotSignature(
                        wordFilterKey,
                        analyticsRequestIncludesHidden,
                        analyticsRequestCategoryIds
                    )
                    : '';
                progressWordIdsSnapshotRequestedAt = progressWordIdsSnapshotSignature ? requestStartedAt : null;
                progressAnalyticsLoaded = true;
                progressPreparationDeadline = 0;
                progressPreparationResumeAfter = 0;
                setSummaryMetricsLoadingState(false);
                renderProgressAnalytics();
                setProgressStatus('', '');
                return;
            }
            failProgressAnalyticsRefresh();
        }).fail(function (xhr) {
            if (token !== analyticsRequestToken || wordFilterKey !== getCurrentProgressWordRequestFilterKey()) { return; }
            if (isFlashcardOpen && !opts.allowWhileFlashcardOpen) {
                deferProgressAnalyticsRefreshUntilClose(opts);
                return;
            }
            if (xhr?.responseJSON?.data?.code === 'll_level_progress_preparing') {
                if (!progressPreparationDeadline) progressPreparationDeadline = Date.now() + 180000;
                if (Date.now() < progressPreparationDeadline) {
                    progressPreparationResumeAfter = parseInt(xhr.responseJSON.data.resume_after, 10) || 0;
                    progressAnalyticsLoading = false;
                    scheduleProgressAnalyticsRefresh(2000, opts);
                    return;
                }
            }
            failProgressAnalyticsRefresh();
        }).always(function () {
            const ownsInFlightRequest = analyticsInFlightRequest === request;
            if (ownsInFlightRequest) {
                analyticsInFlightRequest = null;
                analyticsInFlightOptions = null;
            }
            if (token === analyticsRequestToken && opts.showWordLoading) {
                setProgressWordLoading(false);
            }
            if (!ownsInFlightRequest || !queuedAnalyticsRefreshOptions) {
                return;
            }

            const queuedOptions = queuedAnalyticsRefreshOptions;
            queuedAnalyticsRefreshOptions = null;
            scheduleProgressAnalyticsRefresh(80, queuedOptions);
        });
    }

    function scheduleProgressAnalyticsRefresh(delay, options) {
        if (!$progressRoot.length) { return; }
        const ms = Math.max(80, parseInt(delay, 10) || 250);
        const opts = (options && typeof options === 'object') ? options : {};
        analyticsTimerOptions = mergeProgressAnalyticsRefreshOptions(analyticsTimerOptions, opts);
        clearTimeout(analyticsTimer);
        analyticsTimer = setTimeout(function () {
            const scheduledOptions = analyticsTimerOptions || {};
            analyticsTimer = null;
            analyticsTimerOptions = null;
            refreshProgressAnalyticsNow(scheduledOptions);
        }, ms);
    }

    function getProgressWordPagination() {
        const current = progressWordPagination || (analytics && analytics.wordsPagination) || null;
        return normalizeProgressWordPagination(current, Array.isArray(analytics.words) ? analytics.words.length : 0);
    }

    function progressWordsHaveMore() {
        const pagination = getProgressWordPagination();
        return !!(pagination && pagination.hasMore && pagination.nextOffset !== null);
    }

    function renderProgressWordPaginationControls() {
        if (!$progressWordsMore.length) { return; }
        const pagination = getProgressWordPagination();
        const total = Math.max(0, parseInt(pagination.total, 10) || 0);
        const loaded = Math.min(total || pagination.loaded, Math.max(0, parseInt(pagination.loaded, 10) || 0));
        const show = total > 0 && (pagination.enabled || pagination.hasMore || loaded < total);
        $progressWordsMore.prop('hidden', !show);
        if (!show) { return; }

        if ($progressWordsLoaded.length) {
            const template = pagination.filtered
                ? String(i18n.analyticsFilteredWordsLoaded || i18n.analyticsWordsLoaded || '')
                : String(i18n.analyticsWordsLoaded || '');
            $progressWordsLoaded.text(template ? formatTemplate(template, [loaded, total]) : (String(loaded) + ' / ' + String(total)));
        }
        if ($progressWordsLoadMore.length) {
            const hasMore = progressWordsHaveMore();
            const label = progressWordPageLoading
                ? (pagination.filtered
                    ? String(i18n.analyticsLoadingMoreMatchingWords || i18n.analyticsLoadingWords || i18n.analyticsLoading || '')
                    : String(i18n.analyticsLoadingWords || i18n.analyticsLoading || ''))
                : (pagination.filtered
                    ? String(i18n.analyticsLoadMoreMatchingWords || i18n.analyticsLoadMoreWords || '')
                    : String(i18n.analyticsLoadMoreWords || ''));
            $progressWordsLoadMore
                .prop('hidden', !hasMore)
                .prop('disabled', progressWordPageLoading || !hasMore)
                .text(label);
        }
    }

    function setProgressWordPageLoading(isLoading) {
        progressWordPageLoading = !!isLoading;
        setProgressWordLoading(progressWordPageLoading);
        renderProgressWordPaginationControls();
    }

    function mergeProgressWordPage(nextAnalytics) {
        const existingWords = Array.isArray(analytics.words) ? analytics.words.slice() : [];
        const seen = {};
        existingWords.forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (wordId > 0) {
                seen[wordId] = true;
            }
        });

        const appendedWords = [];
        (Array.isArray(nextAnalytics.words) ? nextAnalytics.words : []).forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (!wordId || seen[wordId]) {
                return;
            }
            seen[wordId] = true;
            appendedWords.push(row);
        });

        analytics = Object.assign({}, nextAnalytics, {
            words: existingWords.concat(appendedWords),
            // Later pages do not need to resend the complete filtered ID set.
            // Preserve the authoritative snapshot captured by page zero.
            wordIds: nextAnalytics.wordIds.length
                ? nextAnalytics.wordIds.slice()
                : uniqueIntList(analytics.wordIds || [])
        });
        progressWordPagination = Object.assign({}, nextAnalytics.wordsPagination || {}, {
            loaded: Math.max(
                parseInt(nextAnalytics.wordsPagination && nextAnalytics.wordsPagination.loaded, 10) || 0,
                analytics.words.length
            )
        });
        analytics.wordsPagination = progressWordPagination;
    }

    function loadMoreProgressWords() {
        if (!$progressRoot.length || !isLoggedIn || !ajaxUrl || !nonce || progressWordPageLoading
            || analyticsInFlightRequest || progressWordFilterRefreshIsPending()
            || progressAnalyticsLoading || progressAnalyticsFailed) {
            return $.Deferred().resolve(null).promise();
        }
        const pagination = getProgressWordPagination();
        if (!pagination.hasMore || pagination.nextOffset === null) {
            renderProgressWordPaginationControls();
            return $.Deferred().resolve(null).promise();
        }
        const wordFilterPayload = buildProgressWordRequestFilter();
        const wordFilterKey = getProgressWordRequestFilterKey(wordFilterPayload);
        if (wordFilterKey !== progressWordRequestFilterKey) {
            return refreshProgressAnalyticsNow({
                silent: true,
                showWordLoading: true
            });
        }

        const token = ++progressWordPageRequestToken;
        if (progressWordPageFailed) setProgressStatus('', '');
        progressWordPageFailed = false;
        setProgressWordPageLoading(true);
        const requestData = {
            action: 'll_user_study_analytics',
            curriculum_review: 1,
            nonce: nonce,
            wordset_id: wordsetId,
            days: 14,
            include_words: 1,
            word_limit: PROGRESS_WORD_PAGE_SIZE,
            word_offset: pagination.nextOffset
        };
        if (progressIncludeHidden) {
            requestData.include_ignored = 1;
            requestData.category_ids = [];
        } else {
            requestData.category_ids = getVisibleCategoryIds();
        }
        appendProgressWordRequestFilter(requestData, wordFilterPayload);

        const current = () => token === progressWordPageRequestToken && wordFilterKey === getCurrentProgressWordRequestFilterKey();
        const failPage = () => {
            if (!current()) return;
            progressWordPageFailed = true;
            setProgressStatus(i18n.analyticsUnavailable || '', 'error');
        };
        return requestProgressAnalytics(requestData).done(function (res) {
            if (!current()) return;
            const nextPage = readProgressWordPage(res, pagination.nextOffset);
            if (!nextPage) return failPage();
            mergeProgressWordPage(nextPage);
            if (analyticsTab === 'words') {
                renderProgressWordTable({ preserveRows: true });
            } else {
                renderProgressWordPaginationControls();
            }
            setProgressStatus('', '');
            scheduleProgressWordsAutoLoadCheck(80);
        }).fail(failPage).always(function () {
            if (token !== progressWordPageRequestToken) { return; }
            setProgressWordPageLoading(false);
        });
    }

    function checkProgressWordsAutoLoad() {
        progressWordAutoLoadTimer = 0;
        if (analyticsTab !== 'words' || !progressWordsHaveMore() || progressWordPageLoading || progressWordPageFailed
            || analyticsInFlightRequest || progressWordFilterRefreshIsPending()
            || progressAnalyticsLoading || progressAnalyticsFailed) {
            return;
        }

        let shouldLoad = false;
        const wrapEl = $progressWordTableWrap.length ? $progressWordTableWrap[0] : null;
        if (wrapEl && wrapEl.scrollHeight > wrapEl.clientHeight + 8) {
            shouldLoad = (wrapEl.scrollTop + wrapEl.clientHeight + PROGRESS_WORD_AUTOLOAD_VIEWPORT_OFFSET_PX) >= wrapEl.scrollHeight;
        } else if ($progressWordsMore.length && !$progressWordsMore.prop('hidden') && $progressWordsMore[0]) {
            const rect = $progressWordsMore[0].getBoundingClientRect();
            const viewportHeight = Math.max(0, window.innerHeight || document.documentElement.clientHeight || 0);
            shouldLoad = rect.top <= (viewportHeight + PROGRESS_WORD_AUTOLOAD_VIEWPORT_OFFSET_PX);
        }

        if (shouldLoad) {
            loadMoreProgressWords();
        }
    }

    function scheduleProgressWordsAutoLoadCheck(delay) {
        if (!$progressRoot.length) { return; }
        clearTimeout(progressWordAutoLoadTimer);
        progressWordAutoLoadTimer = setTimeout(checkProgressWordsAutoLoad, Math.max(0, parseInt(delay, 10) || 0));
    }

    function getIgnoredLookup() {
        const lookup = {};
        uniqueIntList(goals.ignored_category_ids || []).forEach(function (id) {
            lookup[id] = true;
        });
        return lookup;
    }

    function isCategoryHidden(catId) {
        const lookup = getIgnoredLookup();
        return !!lookup[parseInt(catId, 10) || 0];
    }

    function getCategoryById(catId) {
        const id = parseInt(catId, 10) || 0;
        if (!id) { return null; }
        for (let i = 0; i < categories.length; i++) {
            if (categories[i].id === id) {
                return categories[i];
            }
        }
        return null;
    }

    function categoryIsPublic(category) {
        const cat = (category && typeof category === 'object') ? category : null;
        if (!cat) { return false; }
        if (!Object.prototype.hasOwnProperty.call(cat, 'is_public')) {
            return true;
        }
        const value = cat.is_public;
        return !(value === false || value === 0 || value === '0' || String(value).toLowerCase() === 'false');
    }

    function categoryIdIsPublic(catId) {
        return categoryIsPublic(getCategoryById(catId));
    }

    function categoryIdIsLaunchable(catId) {
        const id = parseInt(catId, 10) || 0;
        return id > 0 && categoryIdIsPublic(id) && !isCategoryHidden(id);
    }

    function categoryUsesTextPreview(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        const preview = Array.isArray(cat.preview) ? cat.preview : [];
        if (preview.length) {
            return !preview.some(function (item) {
                return String(item && item.type || '').toLowerCase() === 'image'
                    && String(item && item.url || '').trim() !== '';
            });
        }

        const promptType = String(cat.prompt_type || '').trim().toLowerCase();
        const optionType = String(cat.option_type || '').trim().toLowerCase();
        return promptType.indexOf('text') !== -1
            || optionType.indexOf('text') === 0
            || !cat.has_images;
    }

    function getPreviewSlotCountForCategoryIds(categoryIds, fallbackCount) {
        const fallback = Math.max(1, parseInt(fallbackCount, 10) || 2);
        const ids = uniqueIntList(categoryIds || []);
        if (!ids.length) { return fallback; }

        const relevantCategories = ids.map(getCategoryById).filter(Boolean);
        if (!relevantCategories.length) { return fallback; }

        return relevantCategories.every(categoryUsesTextPreview) ? 1 : fallback;
    }

    function getCategoryAspectBucket(catId) {
        const cat = getCategoryById(catId);
        if (!cat) { return 'no-image'; }
        const bucket = String(cat.aspect_bucket || '').trim();
        return bucket || 'no-image';
    }

    function normalizePromptTypeForCompatibility(value) {
        const key = String(value || '').trim().toLowerCase();
        if (key === 'text_title' || key === 'text_translation') {
            return 'text';
        }
        if (key === 'audio_text_title' || key === 'audio_text_translation') {
            return 'audio_text';
        }
        if (key === 'image_text_title' || key === 'image_text_translation') {
            return 'image_text';
        }
        return key || 'audio';
    }

    function normalizeOptionTypeForCompatibility(value) {
        const key = String(value || '').trim().toLowerCase();
        if (key === 'text_title' || key === 'text_translation') {
            return 'text';
        }
        return key || 'image';
    }

    function getCategoryQuizPresentationKey(catId, options) {
        const cat = getCategoryById(catId);
        if (!cat) {
            return 'audio->image';
        }
        const opts = (options && typeof options === 'object') ? options : {};
        const useLearningPresentation = normalizeMode(opts.mode || '') === 'learning';
        const useSignLearningPresentation = useLearningPresentation && !!cat.sign_language_mode;
        const promptType = normalizePromptTypeForCompatibility(
            useLearningPresentation && cat.learning_prompt_type
                ? cat.learning_prompt_type
                : (useSignLearningPresentation ? 'image' : (cat.prompt_type || 'audio'))
        );
        const optionType = normalizeOptionTypeForCompatibility(
            useLearningPresentation && cat.learning_option_type
                ? cat.learning_option_type
                : (useSignLearningPresentation ? 'image' : (cat.option_type || cat.mode || 'image'))
        );
        return promptType + '->' + optionType;
    }

    function getCategoryCompatibilityKey(catId, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const requireMatchingPresentation = !!opts.requireMatchingPresentation;
        const aspectBucket = getCategoryAspectBucket(catId);
        if (!requireMatchingPresentation) {
            return aspectBucket;
        }
        return aspectBucket + '|' + getCategoryQuizPresentationKey(catId, opts);
    }

    function filterCategoryIdsByAspectBucket(categoryIds, options) {
        const ids = uniqueIntList(categoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        if (ids.length < 2) {
            return ids;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const bucketGroups = {};
        const bucketById = {};
        ids.forEach(function (id) {
            const bucket = getCategoryCompatibilityKey(id, opts);
            bucketById[id] = bucket;
            if (!bucketGroups[bucket]) {
                bucketGroups[bucket] = [];
            }
            bucketGroups[bucket].push(id);
        });

        const bucketKeys = Object.keys(bucketGroups);
        if (bucketKeys.length < 2) {
            return ids;
        }

        const preferredCategoryId = parseInt(opts.preferCategoryId, 10) || ids[0];
        let preferredBucket = bucketById[preferredCategoryId] || '';
        if (!preferredBucket || !bucketGroups[preferredBucket] || !bucketGroups[preferredBucket].length) {
            preferredBucket = bucketKeys[0];
        }
        if (!preferredBucket || !bucketGroups[preferredBucket] || !bucketGroups[preferredBucket].length) {
            return ids;
        }

        return ids.filter(function (id) {
            return bucketById[id] === preferredBucket;
        });
    }

    function selectCompatibleCategoryIdsByWordCounts(categoryIds, options) {
        const ids = uniqueIntList(categoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        if (ids.length < 2) {
            return ids;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const priorityCounts = (opts.priorityCounts && typeof opts.priorityCounts === 'object') ? opts.priorityCounts : {};
        const totalCounts = (opts.totalCounts && typeof opts.totalCounts === 'object') ? opts.totalCounts : {};
        const groups = {};
        const keyById = {};

        ids.forEach(function (id, index) {
            const key = getCategoryCompatibilityKey(id, opts);
            keyById[id] = key;
            if (!groups[key]) {
                groups[key] = {
                    key: key,
                    ids: [],
                    order: index,
                    priorityCount: 0,
                    totalCount: 0
                };
            }
            groups[key].ids.push(id);
            groups[key].priorityCount += Math.max(0, parseInt(priorityCounts[id], 10) || 0);
            groups[key].totalCount += Math.max(0, parseInt(totalCounts[id], 10) || 0);
        });

        const groupList = Object.keys(groups).map(function (key) { return groups[key]; });
        if (groupList.length < 2) {
            return ids;
        }

        const preferredCategoryId = parseInt(opts.preferCategoryId, 10) || ids[0] || 0;
        let best = null;
        groupList.forEach(function (group) {
            group.hasPreferred = group.ids.indexOf(preferredCategoryId) !== -1;
            if (!best) {
                best = group;
                return;
            }

            if (group.priorityCount !== best.priorityCount) {
                if (group.priorityCount > best.priorityCount) {
                    best = group;
                }
                return;
            }
            if (group.hasPreferred !== best.hasPreferred) {
                if (group.hasPreferred) {
                    best = group;
                }
                return;
            }
            if (group.totalCount !== best.totalCount) {
                if (group.totalCount > best.totalCount) {
                    best = group;
                }
                return;
            }
            if (group.order < best.order) {
                best = group;
            }
        });

        if (!best || !Array.isArray(best.ids) || !best.ids.length) {
            return ids;
        }

        return ids.filter(function (id) {
            return keyById[id] === best.key;
        });
    }

    // Keep the original name for quiz requests and use the UI language for labels.
    function categoryDisplayLabel(cat) {
        if (!cat) { return ''; }
        return String(cat.translation || '').trim() || String(cat.name || '').trim();
    }

    function getCategoryLabel(catId) {
        return categoryDisplayLabel(getCategoryById(catId));
    }

    function priorityFocusLabel(focus) {
        const key = normalizePriorityFocus(focus);
        if (key === 'new') { return String(i18n.priorityFocusNew || ''); }
        if (key === 'studied') { return String(i18n.priorityFocusStudied || ''); }
        if (key === 'learned') { return String(i18n.priorityFocusLearned || ''); }
        if (key === 'starred') { return String(i18n.priorityFocusStarred || ''); }
        if (key === 'hard') { return String(i18n.priorityFocusHard || ''); }
        return '';
    }

    function normalizeSelectionPriorityFilterFocus(value) {
        const key = normalizePriorityFocus(value);
        return (key === 'new' || key === 'studied' || key === 'learned') ? key : '';
    }

    function getSelectionPriorityFilterFocus() {
        return normalizeSelectionPriorityFilterFocus(goals.priority_focus || '');
    }

    function selectionPriorityOnlyLabel(focus) {
        const key = normalizeSelectionPriorityFilterFocus(focus);
        if (key === 'new') { return String(i18n.selectionNewOnly || ''); }
        if (key === 'studied') { return String(i18n.selectionStudiedOnly || ''); }
        if (key === 'learned') { return String(i18n.selectionLearnedOnly || ''); }
        return '';
    }

    function selectionPriorityOnlyEmptyMessage(focus) {
        const key = normalizeSelectionPriorityFilterFocus(focus);
        if (key === 'new') { return String(i18n.noNewWordsInSelection || ''); }
        if (key === 'studied') { return String(i18n.noStudiedWordsInSelection || ''); }
        if (key === 'learned') { return String(i18n.noLearnedWordsInSelection || ''); }
        return String(i18n.noWordsInSelection || '');
    }

    function selectionPriorityIconStatus(focus) {
        const key = normalizeSelectionPriorityFilterFocus(focus);
        if (key === 'learned') {
            return 'mastered';
        }
        return key;
    }

    function selectionPriorityIconMarkup(focus) {
        const status = selectionPriorityIconStatus(focus);
        return status ? buildProgressIconMarkup(status, 'll-wordset-selection-bar__priority-icon') : '';
    }

    function selectionWordMatchesPriorityFocus(row, focus) {
        const key = normalizeSelectionPriorityFilterFocus(focus);
        if (!key) {
            return false;
        }
        const status = analyticsWordStatus(row);
        if (key === 'learned') {
            return status === 'mastered';
        }
        return status === key;
    }

    function wordRowCategoryIds(row) {
        const ids = uniqueIntList((row && row.category_ids) || []);
        if (!ids.length) {
            const categoryId = parseInt(row && row.category_id, 10) || 0;
            if (categoryId > 0) {
                ids.push(categoryId);
            }
        }
        return ids;
    }

    function resolveSelectionCriteriaKey(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const starOnly = !!opts.starOnly;
        const hardOnly = !!opts.hardOnly;
        const priorityFocus = normalizeSelectionPriorityFilterFocus(opts.priorityFocus || '');
        const priorityOnly = !!opts.priorityOnly && !!priorityFocus;
        if (starOnly && hardOnly) { return 'starred'; }
        if (starOnly) { return 'starred'; }
        if (hardOnly) { return 'hard'; }
        if (priorityOnly) { return priorityFocus; }
        return '';
    }

    function resolveSelectionCriteriaLabel(criteriaKey) {
        const key = normalizePriorityFocus(criteriaKey);
        if (!key) {
            return '';
        }
        return priorityFocusLabel(key);
    }

    function resolveLearningCategoryLabelOverride(mode, categoryIds, details, fallbackFocus) {
        const normalizedMode = normalizeMode(mode);
        if (normalizedMode !== 'learning') {
            return '';
        }

        const ids = uniqueIntList(categoryIds || []);
        if (ids.length < 2) {
            return '';
        }

        const detailData = (details && typeof details === 'object') ? details : {};
        const focus = normalizePriorityFocus(detailData.priority_focus || fallbackFocus || '');
        if (!focus) {
            return '';
        }
        return priorityFocusLabel(focus);
    }

    function activityCategoryText(activity) {
        const item = (activity && typeof activity === 'object') ? activity : {};
        const details = (item.details && typeof item.details === 'object') ? item.details : {};
        const focusLabel = priorityFocusLabel(details.priority_focus || '');
        if (focusLabel) {
            return focusLabel;
        }
        const labels = uniqueIntList(item.category_ids || []).map(getCategoryLabel).filter(Boolean);
        if (labels.length) {
            return labels.join(', ');
        }
        return String(i18n.categoriesLabel || '');
    }

    function getVisibleCategoryIds() {
        const ignored = getIgnoredLookup();
        return categories.map(function (cat) {
            return parseInt(cat && cat.id, 10) || 0;
        }).filter(function (id) {
            return id > 0 && !ignored[id] && categoryIdIsPublic(id);
        });
    }

    function getKnownVisibleCategoryIds(rawIds) {
        return uniqueIntList(rawIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id) && !!getCategoryById(id);
        });
    }

    function resolveLaunchCategoryIds(categoryIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const requestedIds = getKnownVisibleCategoryIds(categoryIds || []);
        const fallbackIds = getKnownVisibleCategoryIds(opts.fallbackCategoryIds || []);
        const baseIds = requestedIds.length ? requestedIds : fallbackIds;
        if (!baseIds.length) {
            return [];
        }
        if (opts.skipCompatibilityFilter) {
            return baseIds.slice();
        }
        const launchMode = normalizeMode(opts.mode || '');
        return filterCategoryIdsByAspectBucket(baseIds, {
            preferCategoryId: parseInt(opts.preferCategoryId, 10) || baseIds[0] || 0,
            requireMatchingPresentation: launchMode === 'learning',
            mode: launchMode
        });
    }

    function selectionHasGenderSupport(categoryIds) {
        const ids = uniqueIntList(categoryIds || []);
        if (!ids.length || !genderCfg.enabled) { return false; }
        for (let i = 0; i < ids.length; i++) {
            const cat = getCategoryById(ids[i]);
            if (cat && cat.gender_supported) {
                return true;
            }
        }
        return false;
    }

    function wordsetHasGenderSupport() {
        return selectionHasGenderSupport(getVisibleCategoryIds());
    }

    function getSelectionMinimumWordCount() {
        return Math.max(MIN_ACTIVITY_WORDS, parseInt(genderCfg.min_count, 10) || 1);
    }

    function getSelectionFilteredMinimumWordCount() {
        return Math.max(getSelectionMinimumWordCount(), LEARNING_MIN_CHUNK_SIZE);
    }

    function countActivityWordsFromLoadedCategories(categoryIds, sessionWordIds) {
        const ids = uniqueIntList(categoryIds || []);
        if (!ids.length) {
            return { count: 0, fullyLoaded: false };
        }

        const explicitSessionIds = uniqueIntList(sessionWordIds || []);
        const explicitLookup = {};
        explicitSessionIds.forEach(function (id) {
            explicitLookup[id] = true;
        });
        const useExplicit = explicitSessionIds.length > 0;

        const seen = {};
        let count = 0;
        let fullyLoaded = true;
        ids.forEach(function (categoryId) {
            const rows = Array.isArray(wordsByCategory[categoryId]) ? wordsByCategory[categoryId] : null;
            if (!rows) {
                fullyLoaded = false;
                return;
            }
            rows.forEach(function (row) {
                const wordId = parseInt(row && row.id, 10) || 0;
                if (!wordId || seen[wordId]) { return; }
                if (useExplicit && !explicitLookup[wordId]) { return; }
                seen[wordId] = true;
                count += 1;
            });
        });

        return { count: count, fullyLoaded: fullyLoaded };
    }

    function estimateActivityWordPool(mode, categoryIds, sessionWordIds) {
        const normalizedMode = normalizeMode(mode);
        if (!normalizedMode) {
            return 0;
        }

        const ids = filterCategoryIdsForMode(normalizedMode, categoryIds || []);
        if (!ids.length) {
            return 0;
        }

        const explicitSessionIds = uniqueIntList(sessionWordIds || []);
        const fromLoaded = countActivityWordsFromLoadedCategories(ids, explicitSessionIds);
        if (fromLoaded.fullyLoaded) {
            return fromLoaded.count;
        }
        if (explicitSessionIds.length) {
            return explicitSessionIds.length;
        }

        return ids.reduce(function (sum, categoryId) {
            const cat = getCategoryById(categoryId);
            return sum + Math.max(0, parseInt(cat && cat.count, 10) || 0);
        }, 0);
    }

    function activityHasMinimumWordPool(mode, categoryIds, sessionWordIds) {
        return estimateActivityWordPool(mode, categoryIds, sessionWordIds) >= getSelectionMinimumWordCount();
    }

    function hasActiveCategorySelection() {
        const ids = uniqueIntList(selectedCategoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        return ids.length > 0;
    }

    function buildSelectionHardWordLookup(categoryIds) {
        const ids = uniqueIntList(categoryIds || []);
        if (!ids.length) {
            return {};
        }

        const categoryLookup = {};
        ids.forEach(function (id) {
            categoryLookup[id] = true;
        });

        const lookup = {};
        const rows = Array.isArray(analytics.words) ? analytics.words : [];
        rows.forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (!wordId || !analyticsWordIsDifficult(row)) { return; }
            const rowCategoryIds = wordRowCategoryIds(row);
            const inSelection = !rowCategoryIds.length || rowCategoryIds.some(function (id) {
                return !!categoryLookup[id];
            });
            if (inSelection) {
                lookup[wordId] = true;
            }
        });

        return lookup;
    }

    function buildSelectionPriorityWordLookup(categoryIds, focus) {
        const ids = uniqueIntList(categoryIds || []);
        const key = normalizeSelectionPriorityFilterFocus(focus);
        if (!ids.length || !key) {
            return {};
        }

        const categoryLookup = {};
        ids.forEach(function (id) {
            categoryLookup[id] = true;
        });

        const lookup = {};
        const rows = Array.isArray(analytics.words) ? analytics.words : [];
        rows.forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (!wordId || !selectionWordMatchesPriorityFocus(row, key)) { return; }
            const rowCategoryIds = wordRowCategoryIds(row);
            const inSelection = !rowCategoryIds.length || rowCategoryIds.some(function (id) {
                return !!categoryLookup[id];
            });
            if (inSelection) {
                lookup[wordId] = true;
            }
        });

        return lookup;
    }

    function buildSelectionWordMetrics(categoryIds) {
        const ids = uniqueIntList(categoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        const metrics = { total: 0, mastered: 0, studied: 0, new: 0, starred: 0, hard: 0, starredHard: 0 };
        if (!ids.length) {
            return metrics;
        }

        const categoryLookup = {};
        ids.forEach(function (id) {
            categoryLookup[id] = true;
        });
        const starredLookup = {};
        uniqueIntList(state.starred_word_ids || []).forEach(function (id) {
            starredLookup[id] = true;
        });
        const hardLookup = buildSelectionHardWordLookup(ids);
        const seen = {};
        const selectionMatchesVisibleScope = areCategorySetsEqual(ids, getVisibleCategoryIds());
        const analyticsScopeCategoryIds = uniqueIntList(
            analytics && analytics.scope && typeof analytics.scope === 'object'
                ? (analytics.scope.category_ids || [])
                : []
        );
        const analyticsScopeLookup = {};
        analyticsScopeCategoryIds.forEach(function (id) {
            analyticsScopeLookup[id] = true;
        });
        const analyticsCoversSelection = !analytics.wordsOmitted && analytics.words.length > 0
            && analyticsScopeCategoryIds.length > 0 && ids.every(id => analyticsScopeLookup[id]);
        const applyWord = function (wordId, row) {
            if (!wordId || seen[wordId]) { return; }
            seen[wordId] = true;
            metrics.total += 1;

            const status = analyticsWordStatus(row);
            const isStarred = !!starredLookup[wordId];
            const isHard = !!hardLookup[wordId] || analyticsWordIsDifficult(row);
            if (status === 'mastered') {
                metrics.mastered += 1;
            } else if (status === 'studied') {
                metrics.studied += 1;
            } else {
                metrics.new += 1;
            }
            if (isStarred) {
                metrics.starred += 1;
            }
            if (isHard) {
                metrics.hard += 1;
            }
            if (isStarred && isHard) {
                metrics.starredHard += 1;
            }
        };

        // Logged-in dashboards usually have this ready; keep it as the primary source.
        const analyticsRows = Array.isArray(analytics.words) ? analytics.words : [];
        analyticsRows.forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (!wordId || seen[wordId]) { return; }
            const rowCategoryIds = uniqueIntList((row && row.category_ids) || []);
            if (!rowCategoryIds.length) {
                const categoryId = parseInt(row && row.category_id, 10) || 0;
                if (categoryId > 0) {
                    rowCategoryIds.push(categoryId);
                }
            }
            const inSelection = rowCategoryIds.some(function (id) {
                return !!categoryLookup[id];
            });
            if (!inSelection) { return; }
            applyWord(wordId, row);
        });
        if (analyticsCoversSelection) {
            return metrics;
        }

        // Fallback for logged-out selection flows where analytics words are often empty.
        let loadedCategoryCount = 0;
        ids.forEach(function (categoryId) {
            const rows = Array.isArray(wordsByCategory[categoryId]) ? wordsByCategory[categoryId] : [];
            if (!Array.isArray(wordsByCategory[categoryId])) { return; }
            loadedCategoryCount += 1;
            rows.forEach(function (row) {
                applyWord(parseInt(row && row.id, 10) || 0, row);
            });
        });
        // The main page loads progress summaries without word rows. Quiz rows can
        // lack a status, so prefer the learner's counts over those cached rows.
        if (mainCategoryMetricsReady && !analyticsRows.length) {
            metrics.new = selectionMatchesVisibleScope ? summaryCounts.new : categories.reduce(function (sum, cat) {
                return categoryLookup[cat.id] ? sum + cat.new_words : sum;
            }, 0);
        }
        if (selectionMatchesVisibleScope) {
            const summary = normalizeSummaryCounts(summaryCounts || {});
            if (summary.mastered > metrics.mastered) {
                metrics.mastered = summary.mastered;
            }
            if (summary.studied > metrics.studied) {
                metrics.studied = summary.studied;
            }
            if (summary.new > metrics.new) {
                metrics.new = summary.new;
            }
            if (summary.starred > metrics.starred) {
                metrics.starred = summary.starred;
            }
            if (summary.hard > metrics.hard) {
                metrics.hard = summary.hard;
            }
        }
        if (loadedCategoryCount === ids.length) {
            return metrics;
        }

        // Last resort: estimate from category totals so selection actions stay usable.
        // Avoid returning partial cached-word counts (common on the main view where
        // analytics.words is intentionally not bootstrapped and only some categories
        // may have been fetched yet).
        metrics.total = ids.reduce(function (sum, id) {
            const cat = getCategoryById(id);
            return sum + Math.max(0, parseInt(cat && cat.count, 10) || 0);
        }, 0);
        if (selectionMatchesVisibleScope) {
            const summary = normalizeSummaryCounts(summaryCounts || {});
            metrics.mastered = Math.max(metrics.mastered, summary.mastered);
            metrics.studied = Math.max(metrics.studied, summary.studied);
            metrics.new = Math.max(metrics.new, summary.new);
            metrics.starred = Math.max(metrics.starred, summary.starred);
            metrics.hard = Math.max(metrics.hard, summary.hard);
        }

        return metrics;
    }

    function getSelectionPriorityMetricCount(metrics, focus) {
        const data = (metrics && typeof metrics === 'object') ? metrics : {};
        const key = normalizeSelectionPriorityFilterFocus(focus);
        if (key === 'new') {
            return Math.max(0, parseInt(data.new, 10) || 0);
        }
        if (key === 'studied') {
            return Math.max(0, parseInt(data.studied, 10) || 0);
        }
        if (key === 'learned') {
            return Math.max(0, parseInt(data.mastered, 10) || 0);
        }
        return 0;
    }

    function getSelectionEffectiveWordCount(metrics) {
        const data = (metrics && typeof metrics === 'object') ? metrics : { total: 0, mastered: 0, studied: 0, new: 0, starred: 0, hard: 0, starredHard: 0 };
        if (selectionFilter === 'starred') { return data.starred; }
        if (selectionFilter === 'hard') { return data.hard; }
        return selectionFilter ? getSelectionPriorityMetricCount(data, selectionFilter) : data.total;
    }

    function getSelectableCategoryIdsFromUI() {
        if (Array.isArray(categories) && categories.length) {
            const ids = [];
            const query = String(mainCategorySearchQuery || '').trim();
            categories.forEach(function (category) {
                const id = parseInt(category && category.id, 10) || 0;
                if (!id || !categoryIdIsLaunchable(id)) {
                    return;
                }
                if (curriculum && !curriculum.allows('category', id)) { return; }
                if (query && !mainCategoryMatchesSearch(category, query)) {
                    return;
                }
                ids.push(id);
            });
            return uniqueIntList(ids);
        }

        const ids = [];
        $root.find('[data-ll-wordset-select]').each(function () {
            const id = parseInt($(this).val(), 10) || 0;
            const $card = $(this).closest('.ll-wordset-card');
            if ($card.length && $card.prop('hidden')) {
                return;
            }
            if (categoryIdIsLaunchable(id)) {
                ids.push(id);
            }
        });
        return uniqueIntList(ids);
    }

    function getMainCategorySearchQueryKey(query) {
        return normalizeSearchText(query || '').replace(/\s+/gu, ' ');
    }

    function getMainCategorySearchRecoveryPath() {
        return String(window.location.pathname || '');
    }

    function getMainCategorySearchRecoveryUrl() {
        const recoveryUrl = new URL(window.location.href);
        recoveryUrl.search = '';
        recoveryUrl.hash = '';
        recoveryUrl.searchParams.set(categorySearchRecoveryQueryKey, categorySearchRecoveryQueryValue);
        return recoveryUrl.href;
    }

    function removeMainCategorySearchRecoveryMarkerFromUrl() {
        if (!window.history || typeof window.history.replaceState !== 'function') {
            return;
        }

        try {
            const url = new URL(window.location.href);
            if (url.searchParams.get(categorySearchRecoveryQueryKey) !== categorySearchRecoveryQueryValue) {
                return;
            }
            url.searchParams.delete(categorySearchRecoveryQueryKey);
            window.history.replaceState(window.history.state, '', url.href);
        } catch (_) { /* no-op */ }
    }

    function navigateMainCategorySearchRecovery() {
        window.location.assign(getMainCategorySearchRecoveryUrl());
    }

    async function fetchWordsetRecoveryCredentials(marker, expectedWordsetId, controller = new AbortController()) {
        const timeout = setTimeout(function () { controller.abort(); }, categorySearchRequestTimeoutMs);
        try {
            const response = await window.fetch(getMainCategorySearchRecoveryUrl(), {
                mode: 'same-origin',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                signal: controller.signal
            });
            if (response.ok) {
                const template = document.createElement('template');
                template.innerHTML = await response.text();
                const markers = template.content.querySelectorAll('script[type="application/json"][' + marker + ']');
                for (const node of markers) {
                    const data = JSON.parse(node.textContent);
                    if (
                        data && data.wordsetId === expectedWordsetId
                        && typeof data.nonce === 'string' && data.nonce
                        && typeof data.token === 'string' && data.token
                    ) {
                        return data;
                    }
                }
            }
        } catch (_) {
            // Fall back to the caller's existing recovery behavior.
        } finally {
            clearTimeout(timeout);
        }
        return null;
    }

    async function refreshMainCategorySearchCredentials(failureStatus) {
        const controller = new AbortController();
        // Take over the active request before the failed search finishes its cleanup.
        const requestToken = ++mainCategorySearchRequestToken;
        mainCategorySearchRequest = controller;
        mainCategorySearchRefreshingCredentials = true;
        const credentials = await fetchWordsetRecoveryCredentials('data-ll-wordset-page-search-credentials', categorySearchWordsetId, controller);
        if (requestToken !== mainCategorySearchRequestToken) {
            return;
        }

        mainCategorySearchRequest = null;
        mainCategorySearchPendingQuery = '';
        mainCategorySearchRefreshingCredentials = false;
        const key = getMainCategorySearchQueryKey(mainCategorySearchQuery);
        if (credentials) {
            categorySearchNonce = credentials.nonce;
            categorySearchToken = credentials.token;
            mainCategorySearchCredentialReplayQuery = key;
        } else if (key.length >= categorySearchMinQueryLength && !getMainCategorySearchLookup(key)) {
            markMainCategorySearchFailed(key, failureStatus);
        }
        renderMainCategorySearch();
    }

    function readMainCategorySearchRecoveryRecord(storageKey) {
        try {
            const parsed = JSON.parse(String(window.sessionStorage.getItem(storageKey) || ''));
            return parsed && typeof parsed === 'object' ? parsed : null;
        } catch (_) {
            return null;
        }
    }

    function removeMainCategorySearchRecoveryRecord(storageKey) {
        try {
            window.sessionStorage.removeItem(storageKey);
        } catch (_) { /* no-op */ }
    }

    function clearMainCategorySearchRecovery() {
        removeMainCategorySearchRecoveryRecord(categorySearchRecoveryStorageKey);
        removeMainCategorySearchRecoveryRecord(categorySearchRecoveryReloadKey);
    }

    function restoreMainCategorySearchRecoveryQuery() {
        const recovery = readMainCategorySearchRecoveryRecord(categorySearchRecoveryStorageKey);
        removeMainCategorySearchRecoveryRecord(categorySearchRecoveryStorageKey);
        if (!recovery) {
            return '';
        }

        const storedAt = Math.max(0, parseInt(recovery.storedAt, 10) || 0);
        const query = String(recovery.query || '').slice(0, 120);
        if (
            !storedAt
            || Date.now() - storedAt < 0
            || Date.now() - storedAt > categorySearchRecoveryMaxAgeMs
            || String(recovery.path || '') !== getMainCategorySearchRecoveryPath()
            || Math.max(0, parseInt(recovery.wordsetId, 10) || 0) !== categorySearchWordsetId
            || !query.trim()
        ) {
            return '';
        }
        return query;
    }

    function reloadMainCategorySearchWithFreshCredentials(query) {
        const path = getMainCategorySearchRecoveryPath();
        const now = Date.now();
        const previousReload = readMainCategorySearchRecoveryRecord(categorySearchRecoveryReloadKey);
        if (
            previousReload
            && String(previousReload.path || '') === path
            && Math.max(0, parseInt(previousReload.wordsetId, 10) || 0) === categorySearchWordsetId
            && now - (parseInt(previousReload.storedAt, 10) || 0) >= 0
            && now - (parseInt(previousReload.storedAt, 10) || 0) < categorySearchRecoveryMaxAgeMs
        ) {
            return 'fenced';
        }

        try {
            const recovery = {
                query: String(query || '').slice(0, 120),
                path: path,
                wordsetId: categorySearchWordsetId,
                storedAt: now
            };
            const reloadFence = {
                path: path,
                wordsetId: categorySearchWordsetId,
                storedAt: now
            };
            window.sessionStorage.setItem(categorySearchRecoveryStorageKey, JSON.stringify(recovery));
            window.sessionStorage.setItem(categorySearchRecoveryReloadKey, JSON.stringify(reloadFence));
        } catch (_) {
            return 'storage-unavailable';
        }
        navigateMainCategorySearchRecovery();
        return 'reloading';
    }

    function retryMainCategorySearchWithFreshCredentials(query) {
        const recoveryResult = reloadMainCategorySearchWithFreshCredentials(query);
        if (recoveryResult === 'storage-unavailable') {
            navigateMainCategorySearchRecovery();
        }
    }

    function getMainCategorySearchLookup(query) {
        const key = getMainCategorySearchQueryKey(query);
        if (!key || !Object.prototype.hasOwnProperty.call(mainCategorySearchCache, key)) {
            return null;
        }
        const cached = mainCategorySearchCache[key];
        if (cached && typeof cached === 'object' && cached.lookup && typeof cached.lookup === 'object') {
            return cached.lookup;
        }
        return (cached && typeof cached === 'object') ? cached : null;
    }

    function getMainCategorySearchWordMatches(query) {
        const key = getMainCategorySearchQueryKey(query);
        if (!key || !Object.prototype.hasOwnProperty.call(mainCategorySearchCache, key)) {
            return {};
        }
        const cached = mainCategorySearchCache[key];
        if (cached && typeof cached === 'object' && cached.wordMatches && typeof cached.wordMatches === 'object') {
            return cached.wordMatches;
        }
        return {};
    }

    function normalizeMainCategorySearchWordMatches(raw) {
        const source = (raw && typeof raw === 'object') ? raw : {};
        const normalized = {};
        Object.keys(source).forEach(function (categoryId) {
            const id = parseInt(categoryId, 10) || 0;
            const rows = Array.isArray(source[categoryId]) ? source[categoryId] : [];
            if (!id || !rows.length) {
                return;
            }
            normalized[id] = rows.map(function (row) {
                const item = (row && typeof row === 'object') ? row : {};
                return {
                    id: parseInt(item.id, 10) || 0,
                    title: String(item.title || ''),
                    translation: String(item.translation || ''),
                    image: String(item.image || item.image_url || ''),
                    match_rank: Math.max(0, parseInt(item.match_rank, 10) || 0),
                    match_field: String(item.match_field || '')
                };
            }).filter(function (item) {
                return item.id > 0 && (item.title || item.translation);
            });
        });
        return normalized;
    }

    function getSearchTextMatchStrength(value, normalizedQuery) {
        const query = getMainCategorySearchQueryKey(normalizedQuery || '');
        if (!query) {
            return 0;
        }
        const text = getMainCategorySearchQueryKey(value || '');
        if (!text) {
            return 0;
        }
        if (text === query) {
            return 400;
        }
        const tokens = text.split(/[^\p{L}\p{N}]+/u).filter(Boolean);
        if (tokens.some(function (token) { return token === query; })) {
            return 300;
        }
        if (tokens.some(function (token) { return token.indexOf(query) === 0; })) {
            return 200;
        }
        return text.indexOf(query) !== -1 ? 100 : 0;
    }

    function getCategoryLabelSearchRank(category, normalizedQuery) {
        const cat = (category && typeof category === 'object') ? category : {};
        return Math.max(
            getSearchTextMatchStrength(cat.translation || '', normalizedQuery),
            getSearchTextMatchStrength(cat.name || '', normalizedQuery)
        );
    }

    function getCategoryWordSearchRank(categoryId, normalizedQuery) {
        const matches = getMainCategorySearchWordMatches(normalizedQuery);
        const rows = Array.isArray(matches[categoryId]) ? matches[categoryId] : [];
        if (rows.length) {
            return Math.max.apply(null, rows.map(function (row) {
                const suppliedRank = Math.max(0, parseInt(row && row.match_rank, 10) || 0);
                return suppliedRank || Math.max(
                    getSearchTextMatchStrength(row && row.title || '', normalizedQuery),
                    getSearchTextMatchStrength(row && row.translation || '', normalizedQuery)
                );
            }));
        }

        const cat = getCategoryById(categoryId);
        const legacySearchText = getMainCategorySearchQueryKey(cat && cat.search_text || '');
        if (legacySearchText && legacySearchText.indexOf(normalizedQuery) !== -1) {
            return getSearchTextMatchStrength(legacySearchText, normalizedQuery);
        }
        return 0;
    }

    function getCategorySearchRank(category, query) {
        const normalizedQuery = getMainCategorySearchQueryKey(query || '');
        if (!normalizedQuery) {
            return 0;
        }
        const categoryId = parseInt(category && category.id, 10) || 0;
        const labelRank = getCategoryLabelSearchRank(category, normalizedQuery);
        const wordRank = categoryId > 0 ? getCategoryWordSearchRank(categoryId, normalizedQuery) : 0;
        const strongestRank = Math.max(labelRank, wordRank);
        // Match strength comes first; category labels break equal-strength ties.
        return strongestRank > 0 ? strongestRank * 10 + (labelRank === strongestRank ? 1 : 0) : 0;
    }

    function mainCategoryLabelMatchesSearch(category, normalizedQuery) {
        return getCategoryLabelSearchRank(category, normalizedQuery) > 0;
    }

    function mainCategoryWordIndexMatchesSearch(category, normalizedQuery) {
        const cat = (category && typeof category === 'object') ? category : {};
        const categoryId = parseInt(cat.id, 10) || 0;
        const lookup = getMainCategorySearchLookup(normalizedQuery);
        if (lookup && categoryId > 0 && !!lookup[categoryId]) {
            return true;
        }

        const legacySearchText = getMainCategorySearchQueryKey(cat.search_text || '');
        return legacySearchText !== '' && legacySearchText.indexOf(normalizedQuery) !== -1;
    }

    function mainCategoryMatchesSearch(category, query) {
        const normalizedQuery = getMainCategorySearchQueryKey(query || '');
        if (!normalizedQuery) {
            return true;
        }
        return mainCategoryLabelMatchesSearch(category, normalizedQuery)
            || mainCategoryWordIndexMatchesSearch(category, normalizedQuery);
    }

    function isMainCategorySearchRequestPending(query) {
        const key = getMainCategorySearchQueryKey(query || '');
        return !!key && mainCategorySearchPendingQuery === key && !!mainCategorySearchRequest;
    }

    function cancelMainCategorySearchActivity() {
        mainCategorySearchRenderToken += 1;
        clearTimeout(mainCategorySearchRenderTimer);
        mainCategorySearchRenderTimer = null;
        clearTimeout(mainCategorySearchLoadingTimer);
        mainCategorySearchLoadingTimer = null;
        $root.removeClass('is-category-search-filtering');

        if (mainCategorySearchRetryTimer) {
            clearTimeout(mainCategorySearchRetryTimer);
        }
        mainCategorySearchRetryTimer = null;
        mainCategorySearchRetryQuery = '';

        const request = mainCategorySearchRequest;
        mainCategorySearchRequestToken += 1;
        mainCategorySearchRequest = null;
        mainCategorySearchPendingQuery = '';
        mainCategorySearchRefreshingCredentials = false;
        if (request && typeof request.abort === 'function') {
            try {
                request.abort();
            } catch (_) { /* no-op */ }
        }

        setMainCategorySearchLoading(false);
    }

    function pauseMainCategorySearchForFlashcardLaunch() {
        const key = getMainCategorySearchQueryKey(mainCategorySearchQuery || '');
        mainCategorySearchPausedForFlashcardLaunch = !!(
            categorySearchEnabled
            && key.length >= categorySearchMinQueryLength
            && !Object.prototype.hasOwnProperty.call(mainCategorySearchCache, key)
            && !Object.prototype.hasOwnProperty.call(mainCategorySearchFailedQueries, key)
        );
        if (mainCategorySearchPausedForFlashcardLaunch) {
            cancelMainCategorySearchActivity();
        }
    }

    function resumeMainCategorySearchAfterFlashcardClose() {
        if (!mainCategorySearchPausedForFlashcardLaunch) {
            return;
        }
        mainCategorySearchPausedForFlashcardLaunch = false;

        const key = getMainCategorySearchQueryKey(mainCategorySearchQuery || '');
        if (
            !categorySearchEnabled
            || key.length < categorySearchMinQueryLength
            || Object.prototype.hasOwnProperty.call(mainCategorySearchCache, key)
            || Object.prototype.hasOwnProperty.call(mainCategorySearchFailedQueries, key)
        ) {
            return;
        }
        scheduleMainCategorySearchRender({ showLoading: true });
    }

    function getMainCategorySearchRetryAfterSeconds(xhr) {
        return xhr && typeof xhr.getResponseHeader === 'function'
            ? Math.max(0, parseInt(xhr.getResponseHeader('Retry-After'), 10) || 0)
            : 0;
    }

    function markMainCategorySearchFailed(key, status) {
        mainCategorySearchFailedQueries[key] = true;
        mainCategorySearchErrorQueries[key] = true;
        mainCategorySearchFailureStatuses[key] = status;
    }

    function mainCategorySearchFailureRetryClass(xhr, status, responseData) {
        const payload = (responseData && typeof responseData === 'object') ? responseData : {};
        if (Object.prototype.hasOwnProperty.call(payload, 'retry')) {
            return payload.retry ? 'preparation' : '';
        }

        const httpStatus = Math.max(0, parseInt(xhr && xhr.status, 10) || 0);
        if (status === 'timeout' || status === 'parsererror') {
            return 'transport';
        }
        if (httpStatus === 0 && xhr) {
            return 'transport';
        }
        if (httpStatus === 429) {
            return '';
        }
        return [408, 425, 500, 502, 503, 504].indexOf(httpStatus) !== -1 ? 'transport' : '';
    }

    function mainCategorySearchPreparationRetryDelay(key, retryDelay, retryClass) {
        if (retryClass !== 'preparation') {
            return retryDelay;
        }

        const now = Date.now();
        if (!Object.prototype.hasOwnProperty.call(mainCategorySearchPreparationStartedAt, key)) {
            mainCategorySearchPreparationStartedAt[key] = now;
        }
        const elapsed = Math.max(0, now - mainCategorySearchPreparationStartedAt[key]);
        const remaining = Math.max(0, categorySearchPreparationRetryWindowMs - elapsed);
        if (remaining <= 0) {
            return -1;
        }
        return Math.min(retryDelay, remaining);
    }

    function requestMainCategorySearchMatches(query) {
        const key = getMainCategorySearchQueryKey(query || '');
        if (
            !categorySearchEnabled
            || key.length < categorySearchMinQueryLength
            || Object.prototype.hasOwnProperty.call(mainCategorySearchCache, key)
            || Object.prototype.hasOwnProperty.call(mainCategorySearchFailedQueries, key)
        ) {
            return false;
        }

        if (mainCategorySearchRetryTimer && mainCategorySearchRetryQuery === key) {
            return true;
        }
        if (mainCategorySearchRetryTimer && mainCategorySearchRetryQuery !== key) {
            clearTimeout(mainCategorySearchRetryTimer);
            mainCategorySearchRetryTimer = null;
            mainCategorySearchRetryQuery = '';
        }

        if (mainCategorySearchRefreshingCredentials || isMainCategorySearchRequestPending(key)) {
            return true;
        }

        const previousRequest = mainCategorySearchRequest;
        const requestToken = ++mainCategorySearchRequestToken;
        mainCategorySearchRequest = null;
        mainCategorySearchPendingQuery = '';
        if (previousRequest && typeof previousRequest.abort === 'function') {
            try {
                previousRequest.abort();
            } catch (_) { /* no-op */ }
        }

        let retryScheduled = false;
        mainCategorySearchPendingQuery = key;
        mainCategorySearchRequest = $.ajax({
            url: ajaxUrl,
            method: 'POST',
            dataType: 'json',
            timeout: categorySearchRequestTimeoutMs,
            data: {
                action: 'll_tools_wordset_page_category_search',
                nonce: categorySearchNonce,
                token: categorySearchToken,
                wordset_id: categorySearchWordsetId,
                query: query
            }
        }).done(function (response) {
            if (requestToken !== mainCategorySearchRequestToken) {
                return;
            }

            const payload = (response && response.success && response.data && typeof response.data === 'object')
                ? response.data
                : null;
            if (!payload) {
                markMainCategorySearchFailed(key, 0);
                return;
            }

            const responseKey = getMainCategorySearchQueryKey(payload.query || key);
            const categoryIds = uniqueIntList(payload.categoryIds || payload.category_ids || []);
            const lookup = {};
            categoryIds.forEach(function (categoryId) {
                lookup[categoryId] = true;
            });
            const cachedSearch = {
                lookup: lookup,
                wordMatches: normalizeMainCategorySearchWordMatches(payload.wordMatches || payload.word_matches || {})
            };
            mainCategorySearchCache[key] = cachedSearch;
            mainCategorySearchCredentialReplayQuery = '';
            clearMainCategorySearchRecovery();
            delete mainCategorySearchPreparationRetryCounts[key];
            delete mainCategorySearchTransientRetryCounts[key];
            delete mainCategorySearchPreparationStartedAt[key];
            delete mainCategorySearchFailedQueries[key];
            delete mainCategorySearchErrorQueries[key];
            delete mainCategorySearchFailureStatuses[key];
            if (responseKey && responseKey !== key) {
                mainCategorySearchCache[responseKey] = cachedSearch;
            }
        }).fail(function (xhr, status) {
            if (requestToken !== mainCategorySearchRequestToken || status === 'abort') {
                return;
            }

            const responseData = xhr
                && xhr.responseJSON
                && xhr.responseJSON.data
                && typeof xhr.responseJSON.data === 'object'
                ? xhr.responseJSON.data
                : {};
            const currentKey = getMainCategorySearchQueryKey(mainCategorySearchQuery || '');
            if (currentKey !== key) {
                return;
            }
            const failureStatus = Math.max(0, parseInt(xhr && xhr.status, 10) || 0);
            if (failureStatus === 403 || failureStatus === 410) {
                if (
                    mainCategorySearchCredentialReplayQuery === key
                    || typeof window.fetch !== 'function'
                    || typeof AbortController !== 'function'
                ) {
                    markMainCategorySearchFailed(key, failureStatus);
                } else {
                    refreshMainCategorySearchCredentials(failureStatus);
                }
                return;
            }
            const retryAfterHeader = getMainCategorySearchRetryAfterSeconds(xhr);
            const retryClass = mainCategorySearchFailureRetryClass(xhr, status, responseData);
            const retryCounts = retryClass === 'preparation'
                ? mainCategorySearchPreparationRetryCounts
                : mainCategorySearchTransientRetryCounts;
            const retryLimit = retryClass === 'preparation'
                ? categorySearchMaxRetries
                : categorySearchTransientMaxRetries;
            const retryCount = parseInt(retryCounts[key], 10) || 0;
            let retryDelay = retryAfterHeader > 0
                ? Math.min(5000, retryAfterHeader * 1000)
                : Math.min(3000, categorySearchRetryBaseMs * Math.pow(1.6, retryCount));
            retryDelay = mainCategorySearchPreparationRetryDelay(key, retryDelay, retryClass);
            if (retryClass && retryCount < retryLimit && retryDelay >= 0) {
                retryCounts[key] = retryCount + 1;
                mainCategorySearchRetryQuery = key;
                retryScheduled = true;
                mainCategorySearchRetryTimer = setTimeout(function () {
                    mainCategorySearchRetryTimer = null;
                    mainCategorySearchRetryQuery = '';
                    if (getMainCategorySearchQueryKey(mainCategorySearchQuery || '') !== key) {
                        return;
                    }
                    setMainCategorySearchLoading(true, { showSpinner: true });
                    renderMainCategorySearch({ keepLoading: true });
                }, retryDelay);
                return;
            }

            markMainCategorySearchFailed(key, failureStatus);
        }).always(function () {
            if (requestToken !== mainCategorySearchRequestToken) {
                return;
            }
            mainCategorySearchRequest = null;
            mainCategorySearchPendingQuery = '';
            renderMainCategorySearch({ keepLoading: retryScheduled });
            setMainCategorySearchLoading(retryScheduled, { showSpinner: true });
        });

        return true;
    }

    function syncMainCategorySearchError(query) {
        const key = getMainCategorySearchQueryKey(query || '');
        const hasError = !!key && Object.prototype.hasOwnProperty.call(mainCategorySearchErrorQueries, key);
        $root.toggleClass('is-category-search-error', hasError);
        if ($mainCategorySearchError.length) {
            $mainCategorySearchError.prop('hidden', !hasError);
        }
        if ($mainCategorySearchInput.length) {
            if (hasError) {
                $mainCategorySearchInput.attr('aria-invalid', 'true');
            } else {
                $mainCategorySearchInput.removeAttr('aria-invalid');
            }
        }
        return hasError;
    }

    function setMainCategorySearchLoading(isLoading, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const loading = !!isLoading;
        const showSpinner = loading && opts.showSpinner !== false;
        $root.toggleClass('is-category-search-loading', loading);
        if ($mainCategorySearchLoading.length) {
            $mainCategorySearchLoading.prop('hidden', !showSpinner);
        }
        if (loading) {
            if ($mainCategorySearchEmpty.length) {
                $mainCategorySearchEmpty.prop('hidden', true);
            }
            return;
        }
        if ($mainCategorySearchLoading.length) {
            $mainCategorySearchLoading.prop('hidden', true);
        }
    }

    function hasPendingLazyCards() {
        return lazyCardsEnabled && lazyCardsLoadedCount < lazyCardsTotalCount;
    }

    function setLazyCardsStatus(message) {
        if (!$lazyCardsStatus.length) {
            return;
        }
        $lazyCardsStatus.text(String(message || '').trim());
    }

    function isMainCategorySearchActive() {
        return String(mainCategorySearchQuery || '').trim() !== '';
    }

    function syncMainCategorySearchClearButton() {
        if (!$mainCategorySearchClear.length) {
            return;
        }
        const isActive = isMainCategorySearchActive();
        $mainCategorySearchClear
            .prop('hidden', !isActive)
            .attr('aria-hidden', isActive ? 'false' : 'true');
    }

    function getCategoryOrderIndex(categoryId) {
        const id = parseInt(categoryId, 10) || 0;
        if (!id || !Object.prototype.hasOwnProperty.call(categoryOrderLookup, id)) {
            return Number.MAX_SAFE_INTEGER;
        }
        return categoryOrderLookup[id];
    }

    function buildCategoryProgressLookupFromAnalytics() {
        const lookup = {};
        const rows = Array.isArray(analytics.categories) ? analytics.categories : [];
        rows.forEach(function (row) {
            const categoryId = parseInt(row && row.id, 10) || 0;
            if (!categoryId) {
                return;
            }
            lookup[categoryId] = buildWordsetCardProgressPercentsFromAnalyticsRow(row);
        });
        return lookup;
    }

    function buildCategoryProgressLookupForMainGrid() {
        const lookup = buildCategoryProgressLookupFromAnalytics();
        categories.forEach(function (category) {
            const categoryId = parseInt(category && category.id, 10) || 0;
            if (!categoryId || lookup[categoryId]) {
                return;
            }

            lookup[categoryId] = buildWordsetCardProgressPercentsFromAnalyticsRow({
                word_count: parseInt(category && category.count, 10) || 0,
                mastered_words: parseInt(category && category.mastered_words, 10) || 0,
                studied_words: parseInt(category && category.studied_words, 10) || 0,
                new_words: category.new_words,
                last_seen_at: category.last_seen_at
            });
        });
        return lookup;
    }

    function buildCategoryStarredLookupFromAnalytics() {
        const lookup = {};
        const rows = Array.isArray(analytics.words) ? analytics.words : [];
        rows.forEach(function (row) {
            const wordId = parseInt(row && row.id, 10) || 0;
            if (!wordId || (!isWordStarred(wordId) && !(row && row.is_starred))) {
                return;
            }

            const categoryIds = uniqueIntList(
                (row && Array.isArray(row.category_ids) && row.category_ids.length)
                    ? row.category_ids
                    : [parseInt(row && row.category_id, 10) || 0]
            );
            categoryIds.forEach(function (categoryId) {
                if (!categoryId) {
                    return;
                }
                lookup[categoryId] = (lookup[categoryId] || 0) + 1;
            });
        });
        return lookup;
    }

    function buildCategoryStarredLookupForMainGrid() {
        const lookup = buildCategoryStarredLookupFromAnalytics();
        categories.forEach(function (category) {
            const categoryId = parseInt(category && category.id, 10) || 0;
            if (!categoryId || lookup[categoryId]) {
                return;
            }

            const starredWords = Math.max(0, parseInt(category && category.starred_words, 10) || 0);
            if (starredWords > 0) {
                lookup[categoryId] = starredWords;
            }
        });
        return lookup;
    }

    function getWordsetCategoryPreviewSlotCount(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        const previewItems = Array.isArray(cat.preview) ? cat.preview : [];
        const configuredLimit = Math.max(0, parseInt(cat.preview_limit, 10) || 0);
        const defaultSlotCount = (cat.has_images || cat.preview_requires_images) ? 2 : 4;
        return Math.max(previewItems.length, configuredLimit || defaultSlotCount, 1);
    }

    function wordsetCategoryPreviewAspect(category) {
        const ratio = String(category.preview_aspect_ratio || '').trim();
        if (ratio) { return ratio; }
        // The compact lesson registry already carries this ratio before media hydration.
        const dimensions = /^ratio:([1-9]\d*):([1-9]\d*)$/.exec(category.aspect_bucket || '');
        return dimensions ? dimensions[1] + ' / ' + dimensions[2] : '';
    }

    function buildWordsetCategoryPreviewLoadingSlotMarkup() {
        return '<span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton" aria-hidden="true"></span>';
    }

    function buildWordsetCategoryPreviewLoadingSlotsMarkup(category, count) {
        const slotCount = Math.max(1, parseInt(count, 10) || getWordsetCategoryPreviewSlotCount(category));
        let html = '';
        for (let index = 0; index < slotCount; index += 1) {
            html += buildWordsetCategoryPreviewLoadingSlotMarkup();
        }
        return html;
    }

    function getDefaultWordsetCategoryCardModes() {
        const modes = ['learning', 'practice'];
        if (!allowAdvancedQuizzes) { return modes; }
        if (!!genderCfg.enabled) {
            modes.push('gender');
        }
        modes.push('self-check');
        return modes;
    }

    // The catalog knows the prompt format. The server checks the recordings
    // only for the current slice, which may arrive after a search or level opens.
    function rememberCardSelfCheckSupport(card) {
        const flag = card.querySelector('[data-ll-self-check-supported]')?.dataset.llSelfCheckSupported;
        const id = Number(card.dataset.catId);
        if (id && flag !== undefined) cardSelfCheckSupport.set(id, flag === '1');
    }

    function getWordsetCategoryCardModes(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        const cardModes = [];
        if (!categoryIsPublic(cat)) {
            return cardModes;
        }
        if (cat.learning_supported !== false) {
            cardModes.push('learning');
        }
        if (cat.practice_supported !== false) {
            cardModes.push('practice');
        }
        if (cat.listening_supported === true) {
            cardModes.push('listening');
        }
        if (allowAdvancedQuizzes && !!genderCfg.enabled && !!cat.gender_supported) {
            cardModes.push('gender');
        }
        if (allowAdvancedQuizzes && cat.self_check_supported !== false && cardSelfCheckSupport.get(cat.id) !== false) {
            cardModes.push('self-check');
        }
        return cardModes;
    }

    function buildWordsetCategoryLoadingQuizActionsMarkup(category) {
        const modes = category ? getWordsetCategoryCardModes(category) : getDefaultWordsetCategoryCardModes();
        if (!modes.length) {
            return ''
                + '<span class="ll-wordset-card__quiz-btn ll-wordset-card__quiz-btn--lazy-skeleton"></span>'
                + '<span class="ll-wordset-card__quiz-btn ll-wordset-card__quiz-btn--lazy-skeleton"></span>'
                + '<span class="ll-wordset-card__quiz-btn ll-wordset-card__quiz-btn--lazy-skeleton"></span>';
        }

        return modes.map(function (mode) {
            return '<button type="button" class="ll-wordset-card__quiz-btn ll-wordset-card__quiz-btn--loading-preview" data-mode="' + escapeHtml(mode) + '" disabled tabindex="-1" aria-hidden="true">'
                + getModeIconMarkup(mode, 'll-wordset-card__quiz-icon')
                + '</button>';
        }).join('');
    }

    function buildWordsetCategoryPreviewMarkup(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        const previewItems = Array.isArray(cat.preview) ? cat.preview : [];
        const previewSlotCount = getWordsetCategoryPreviewSlotCount(cat);
        const useLoadingSlots = !!cat.preview_deferred;
        let html = '';

        for (let index = 0; index < previewSlotCount; index += 1) {
            const preview = (previewItems[index] && typeof previewItems[index] === 'object') ? previewItems[index] : null;
            if (!preview) {
                html += useLoadingSlots
                    ? buildWordsetCategoryPreviewLoadingSlotMarkup()
                    : '<span class="ll-wordset-preview-item ll-wordset-preview-item--empty" aria-hidden="true"></span>';
                continue;
            }

            if (String(preview.type || '').toLowerCase() === 'image' && String(preview.url || '').trim() !== '') {
                const width = Math.max(0, parseInt(preview.width, 10) || 0);
                const height = Math.max(0, parseInt(preview.height, 10) || 0);
                const ratio = String(preview.ratio || '').trim() || (width && height ? width + ' / ' + height : '');
                const ratioStyle = ratio ? ' style="aspect-ratio: ' + escapeHtml(ratio) + ' !important;"' : '';
                html += '<span class="ll-wordset-preview-item ll-wordset-preview-item--image"' + ratioStyle + '>'
                    + '<img src="' + escapeHtml(String(preview.url || '')) + '" alt="' + escapeHtml(String(preview.alt || '')) + '"'
                    + (width > 0 ? ' width="' + width + '"' : '')
                    + (height > 0 ? ' height="' + height + '"' : '')
                    + ' loading="lazy" decoding="async" fetchpriority="low" />'
                    + '</span>';
                continue;
            }

            if (useLoadingSlots && String(preview.label || '').trim() === '') {
                html += buildWordsetCategoryPreviewLoadingSlotMarkup();
                continue;
            }

            if (cfg.youngChildHome) {
                html += '<span class="ll-wordset-preview-item ll-wordset-preview-item--audio" aria-hidden="true">'
                    + getModeIconMarkup('listening', 'mode-icon') + '</span>';
                continue;
            }
            html += '<span class="ll-wordset-preview-item ll-wordset-preview-item--text">'
                + '<span class="ll-wordset-preview-text" dir="auto">' + escapeHtml(String(preview.label || '')) + '</span>'
                + '</span>';
        }

        return html;
    }

    function buildWordsetHideIconMarkup() {
        return '<svg class="ll-wordset-hide-icon" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="none" aria-hidden="true" focusable="false"><path d="M1.5 12s3.8-6.5 10.5-6.5S22.5 12 22.5 12 18.7 18.5 12 18.5 1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"></path><circle cx="12" cy="12" r="3.2" stroke="currentColor" stroke-width="1.8"></circle><path d="M3 21 21 3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"></path></svg>';
    }

    function buildWordsetTrashIconMarkup() {
        return '<svg class="ll-wordset-trash-icon" viewBox="0 0 875 1000" width="18" height="20" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path d="M0 281.296l0 -68.355q1.953 -37.107 29.295 -62.496t64.449 -25.389l93.744 0l0 -31.248q0 -39.06 27.342 -66.402t66.402 -27.342l312.48 0q39.06 0 66.402 27.342t27.342 66.402l0 31.248l93.744 0q37.107 0 64.449 25.389t29.295 62.496l0 68.355q0 25.389 -18.553 43.943t-43.943 18.553l0 531.216q0 52.731 -36.13 88.862t-88.862 36.13l-499.968 0q-52.731 0 -88.862 -36.13t-36.13 -88.862l0 -531.216q-25.389 0 -43.943 -18.553t-18.553 -43.943zm62.496 0l749.952 0l0 -62.496q0 -13.671 -8.789 -22.46t-22.46 -8.789l-687.456 0q-13.671 0 -22.46 8.789t-8.789 22.46l0 62.496zm62.496 593.712q0 25.389 18.553 43.943t43.943 18.553l499.968 0q25.389 0 43.943 -18.553t18.553 -43.943l0 -531.216l-624.96 0l0 531.216zm62.496 -31.248l0 -406.224q0 -13.671 8.789 -22.46t22.46 -8.789l62.496 0q13.671 0 22.46 8.789t8.789 22.46l0 406.224q0 13.671 -8.789 22.46t-22.46 8.789l-62.496 0q-13.671 0 -22.46 -8.789t-8.789 -22.46zm31.248 0l62.496 0l0 -406.224l-62.496 0l0 406.224zm31.248 -718.704l374.976 0l0 -31.248q0 -13.671 -8.789 -22.46t-22.46 -8.789l-312.48 0q-13.671 0 -22.46 8.789t-8.789 22.46l0 31.248zm124.992 718.704l0 -406.224q0 -13.671 8.789 -22.46t22.46 -8.789l62.496 0q13.671 0 22.46 8.789t8.789 22.46l0 406.224q0 13.671 -8.789 22.46t-22.46 8.789l-62.496 0q-13.671 0 -22.46 -8.789t-8.789 -22.46zm31.248 0l62.496 0l0 -406.224l-62.496 0l0 406.224zm156.24 0l0 -406.224q0 -13.671 8.789 -22.46t22.46 -8.789l62.496 0q13.671 0 22.46 8.789t8.789 22.46l0 406.224q0 13.671 -8.789 22.46t-22.46 8.789l-62.496 0q-13.671 0 -22.46 -8.789t-8.789 -22.46zm31.248 0l62.496 0l0 -406.224l-62.496 0l0 406.224z"></path></svg>';
    }

    function buildInactiveCategoryHiddenActionForm(category, action, formClass) {
        const cat = (category && typeof category === 'object') ? category : {};
        const categoryId = parseInt(cat.id, 10) || 0;
        const wordsetId = parseInt(cat.wordset_id, 10) || 0;
        const nonce = String(cat.inactive_action_nonce || '').trim();
        const actionUrl = String(cat.inactive_action_url || '').trim();
        const actionName = String(action || '').trim();
        const className = String(formClass || 'll-wordset-card__inactive-preview-form').replace(/[^A-Za-z0-9_-]/g, '');
        if (!categoryId || !wordsetId || !actionName || !nonce || !actionUrl || !className) {
            return '';
        }

        return '<form class="' + escapeHtml(className) + '" method="post" action="' + escapeHtml(actionUrl) + '" data-ll-wordset-card-action-form data-ll-wordset-inactive-preview-form hidden>'
            + '<input type="hidden" name="ll_wordset_inactive_category_action" value="' + escapeHtml(actionName) + '" />'
            + '<input type="hidden" name="ll_wordset_inactive_category_wordset_id" value="' + wordsetId + '" />'
            + '<input type="hidden" name="ll_wordset_inactive_category_id" value="' + categoryId + '" />'
            + '<input type="hidden" name="ll_wordset_inactive_category_nonce" value="' + escapeHtml(nonce) + '" />'
            + '</form>';
    }

    function buildInactiveCategoryIconActionForm(category, action, label, iconMarkup, enabled, modifier, disabledReason, confirmMessage) {
        const cat = (category && typeof category === 'object') ? category : {};
        const categoryId = parseInt(cat.id, 10) || 0;
        const wordsetId = parseInt(cat.wordset_id, 10) || 0;
        const nonce = String(cat.inactive_action_nonce || '').trim();
        const actionUrl = String(cat.inactive_action_url || '').trim();
        const actionName = String(action || '').trim();
        const buttonClass = 'll-wordset-card__inactive-action' + (modifier ? ' ll-wordset-card__inactive-action--' + String(modifier).replace(/[^A-Za-z0-9_-]/g, '') : '');
        const ariaLabel = String(label || '').trim();
        const iconHtml = String(iconMarkup || '').trim();
        const disabledTitle = String(disabledReason || '').trim();
        if (!categoryId || !wordsetId || !actionName || !ariaLabel || !iconHtml) {
            return '';
        }
        if (!enabled || !nonce || !actionUrl) {
            return '<button type="button" class="' + escapeHtml(buttonClass) + '" disabled aria-label="' + escapeHtml(ariaLabel) + '"'
                + (disabledTitle ? ' title="' + escapeHtml(disabledTitle) + '"' : '')
                + '>' + iconHtml + '</button>';
        }

        return '<form class="ll-wordset-card__inactive-action-form" method="post" action="' + escapeHtml(actionUrl) + '" data-ll-wordset-card-action-form'
            + (confirmMessage ? ' data-ll-wordset-card-confirm="' + escapeHtml(String(confirmMessage)) + '"' : '')
            + '>'
            + '<input type="hidden" name="ll_wordset_inactive_category_action" value="' + escapeHtml(actionName) + '" />'
            + '<input type="hidden" name="ll_wordset_inactive_category_wordset_id" value="' + wordsetId + '" />'
            + '<input type="hidden" name="ll_wordset_inactive_category_id" value="' + categoryId + '" />'
            + '<input type="hidden" name="ll_wordset_inactive_category_nonce" value="' + escapeHtml(nonce) + '" />'
            + '<button type="submit" class="' + escapeHtml(buttonClass) + '" aria-label="' + escapeHtml(ariaLabel) + '">' + iconHtml + '</button>'
            + '</form>';
    }

    function canRenderInactiveCategoryActions(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        return !categoryIsPublic(cat)
            && !!cat.can_manage_inactive
            && String(cat.inactive_action_nonce || '').trim() !== ''
            && String(cat.inactive_action_url || '').trim() !== '';
    }

    function buildInactiveCategoryActionsMarkup(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        if (!canRenderInactiveCategoryActions(cat)) {
            return '';
        }

        const catName = categoryDisplayLabel(cat);
        const hideAria = formatTemplate(i18n.hideCategoryAria || '', [catName]);
        const deletionStatus = String(cat.deletion_status || '').trim();
        const deletionActive = deletionStatus === 'running' || deletionStatus === 'failed';
        const deleteAria = deletionActive
            ? String(deletionStatus === 'failed' ? (i18n.retryDeletionLabel || '') : (i18n.continueDeletionLabel || '')).trim() + ': ' + catName
            : formatTemplate(i18n.deleteCategoryAria || '', [catName]);
        let html = '  <div class="ll-wordset-card__inactive-actions" role="group" aria-label="' + escapeHtml(formatTemplate(i18n.categoryManagementAria || '', [catName])) + '">';
        html += buildInactiveCategoryIconActionForm(cat, 'hide', hideAria, buildWordsetHideIconMarkup(), !deletionActive && !!cat.can_hide, 'hide', '', '');
        html += buildInactiveCategoryIconActionForm(
            cat,
            'delete',
            deleteAria,
            buildWordsetTrashIconMarkup(),
            !!cat.can_delete,
            'delete',
            String(cat.delete_reason || ''),
            deletionActive ? '' : (i18n.inactiveDeleteConfirm || '')
        );
        html += '  </div>';

        return html;
    }

    function wordsetCardProgressLabels(counts) {
        const names = {mastered: i18n.analyticsMastered, studied: i18n.analyticsStudied, new: i18n.analyticsNew};
        return Object.keys(names).map(function (status) {
            const name = names[status] || '';
            return counts ? counts[status].toLocaleString(document.documentElement.lang || undefined) + ' ' + name : name;
        });
    }

    function buildWordsetCardProgressMarkup(values, isLoading) {
        if (useProgressStars) { return buildWordsetCardStarsMarkup(values, isLoading); }
        const labels = wordsetCardProgressLabels(values.counts);
        const description = escapeHtml(labels.join(', '));
        const segments = ['mastered', 'studied', 'new'].map(function (status) {
            return '<span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--' + status
                + '" style="width: ' + formatProgressPercent(values[status]) + ';">'
                + buildProgressIconMarkup(status, 'll-wordset-progress-pill__icon ll-wordset-card__progress-icon') + '</span>';
        });
        const legend = ['mastered', 'studied', 'new'].map(function (status, index) {
            return '<span class="ll-wordset-card__progress-key"><i aria-hidden="true" class="ll-wordset-progress-pill--' + status
                + '"></i><span>' + escapeHtml(labels[index]) + '</span></span>';
        });
        return '<details class="ll-wordset-card__progress"' + (isLoading ? ' inert' : '') + '>'
            + '<summary class="ll-wordset-card__progress-toggle" title="' + description + '" aria-label="' + description + '">'
            + '<span class="ll-wordset-card__progress-track' + (isLoading ? ' is-loading' : '') + '" aria-hidden="true">'
            + segments.join('') + '</span></summary><div class="ll-wordset-card__progress-legend">' + legend.join(' ') + '</div></details>';
    }

    const lessonStarGoal = 5;

    function wordsetCardStarsValueText(stars) {
        return formatTemplate(i18n.lessonProgressStars || '%1$d of %2$d stars', [stars, lessonStarGoal]);
    }

    function buildWordsetCardStarsMarkup(values, isLoading) {
        const stars = values.stars || 0;
        const icons = Array.from({length: lessonStarGoal}, function (_, index) {
            return '<span class="ll-wordset-card__progress-star' + (index < stars ? ' is-earned' : '') + '" aria-hidden="true"></span>';
        });
        return '<div class="ll-wordset-card__progress ll-wordset-card__progress-stars' + (isLoading ? ' is-loading' : '') + '"'
            + ' data-ll-lesson-progress-stars role="meter" aria-label="' + escapeHtml(i18n.lessonProgressLabel || 'Progress') + '"'
            + ' aria-valuemin="0" aria-valuemax="' + lessonStarGoal + '" aria-valuenow="' + stars + '"'
            + ' aria-valuetext="' + escapeHtml(wordsetCardStarsValueText(stars)) + '"' + (isLoading ? ' aria-busy="true"' : '') + '>'
            + icons.join('') + '</div>';
    }

    function buildWordsetCardProgressPlaceholderMarkup() {
        return useProgressStars ? buildWordsetCardStarsMarkup({}, true)
            : '<div class="ll-wordset-card__progress" aria-hidden="true">'
                + '<span class="ll-wordset-card__progress-track ll-wordset-card__progress-track--lazy-skeleton"></span></div>';
    }

    function buildLessonActivityLink(activity) {
        if (activity?.placement === 'level-card') return '';
        const url = normalizeCategoryCardReferenceUrl(activity?.url);
        const label = String(activity?.label || '').trim();
        if (!url || !label || (url[0] !== '/' && new URL(url).origin !== window.location.origin)) return '';
        const icon = cfg.lessonActivityIcons?.[activity.icon] || '';
        const aria = formatTemplate(i18n.playLessonActivity || '', [label]) || label;
        return '<a class="ll-lesson-activity ll-lesson-activity--chip" data-ll-lesson-activity="' + escapeHtml(activity.id)
            + '" href="' + escapeHtml(url) + '" aria-label="' + escapeHtml(aria) + '">'
            + '<span class="ll-lesson-activity__icon" aria-hidden="true">' + icon + '</span>'
            + '<span class="ll-lesson-activity__label">' + escapeHtml(label) + '</span></a>';
    }

    // Use the real board and game pieces, with one Hebrew tile in flight.
    function mapCardIllustration() {
        return '<svg class="ll-lesson-game-demo" viewBox="0 0 340 168" aria-hidden="true" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            + '<path d="M67 57l10 56" stroke="#fffaf0" stroke-width="6"/><path d="M67 57l10 56" stroke="#11344b" stroke-width="3"/>'
            + '<path d="M77 104l9 9-9 9-9-9z" stroke="#fff" stroke-width="3" fill="#11344b"/>'
            + '<rect x="19" y="22" width="96" height="53" rx="13" fill="#11344b" opacity=".45"/>'
            + '<rect x="19" y="18" width="96" height="53" rx="13" fill="#fffdf2" stroke="#11344b" stroke-width="3"/>'
            + '<rect x="26" y="25" width="82" height="39" rx="8" stroke="#365875" stroke-dasharray="5 5" stroke-width="2"/>'
            + '<text x="67" y="54" text-anchor="middle" font-family="system-ui,sans-serif" font-size="27" fill="#11344b" font-weight="800">3</text>'
            + '<path d="M207 77Q179 25 133 45" stroke="#fff" stroke-width="9"/>'
            + '<path d="M207 77Q179 25 133 45" stroke="#11344b" stroke-width="5" stroke-dasharray="6 10"/>'
            + '<path d="M145 30l-18 17 24 7" stroke="#fff" stroke-width="10"/><path d="M145 30l-18 17 24 7" stroke="#11344b" stroke-width="5"/>'
            + '<g transform="rotate(-6 222 97)"><rect x="150" y="72" width="140" height="57" rx="14" fill="#78451a"/>'
            + '<rect x="150" y="66" width="140" height="57" rx="14" fill="#ffd66a" stroke="#613911" stroke-width="3"/>'
            + '<text x="220" y="104" text-anchor="middle" direction="rtl" lang="he" font-size="37" font-family="Times New Roman,serif" font-weight="bold" fill="#11344b">מִצְרַיִם</text></g>'
            + '<path d="M265 143l-12-14c-5-6 1-12 7-8l5 4v-20a5 5 0 0 1 10 0v13a5 5 0 0 1 10 0v2a5 5 0 0 1 10 0v4a5 5 0 0 1 10 0v10q0 9-6 16h-28z" fill="#fff" stroke="#11344b" stroke-width="3"/>'
            + '</svg>';
    }

    function buildLessonActivityCard(activity, level) {
        const quizUrl = activity?.id === 'map-labels' && activity.quiz_level === level && activity.quiz_url;
        const url = normalizeCategoryCardReferenceUrl(quizUrl || activity?.url);
        const image = normalizeCategoryCardReferenceUrl(activity?.image);
        const label = String(activity?.label || '').trim();
        if (!url || !image || !label || activity.placement !== 'level-card' || !Number.isInteger(level) || level < 1) return null;
        const target = new URL(url, location.href);
        if (target.origin !== location.origin || !['map-labels', 'family-tree'].includes(activity.id)) return null;
        const isMap = activity.id === 'map-labels';
        if (isMap && !quizUrl) target.searchParams.set('ll_activity_level', String(level));
        const title = activity.title || label;
        const levelText = cfg.curriculumLevels.i18n.level.replace(/%d/g, level);
        const play = formatTemplate(i18n.playLessonActivity || '', [label]) || label;
        const card = document.createElement('article');
        card.className = 'll-wordset-card ll-lesson-game-card';
        card.setAttribute('role', 'listitem');
        card.dataset.llLevelGame = activity.id;
        card.dataset.llWordsetCardType = 'lesson-game';
        card.innerHTML = '<div class="ll-wordset-card__top">'
            + '<span class="ll-lesson-game-symbol" aria-hidden="true">' + (cfg.lessonActivityIcons?.[activity.icon] || '') + '</span>'
            + '<div class="ll-wordset-card__heading"><h2 class="ll-wordset-card__title">' + escapeHtml(title) + '</h2>'
            + '<span class="ll-wordset-level-badge">' + escapeHtml(levelText) + '</span></div></div>'
            + '<div class="ll-lesson-game-art" aria-hidden="true"><img alt="" decoding="async" src="' + escapeHtml(image) + '">'
            + (isMap ? mapCardIllustration() : '') + '</div>'
            + '<div class="ll-wordset-card__quiz-actions"><a class="ll-lesson-activity ll-lesson-activity--chip" data-ll-lesson-activity="' + activity.id
            + '" href="' + escapeHtml(target.href) + '" aria-label="' + escapeHtml(title === label ? play : title + ' · ' + play) + '">'
            + '<span class="ll-lesson-activity__icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5Q6 2 8 3l13 8q1.5 1 0 2L8 21q-2 1-2-.5z" fill="currentColor"/></svg></span>'
            + '<span class="ll-lesson-activity__label">' + escapeHtml(title === label ? play : label) + '</span></a></div>';
        return card;
    }

    function buildWordsetCategoryCardMarkup(category, options) {
        const cat = (category && typeof category === 'object') ? category : {};
        const categoryId = parseInt(cat.id, 10) || 0;
        if (!categoryId) {
            return '';
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const progressLookup = (opts.progressLookup && typeof opts.progressLookup === 'object') ? opts.progressLookup : {};
        const starredLookup = (opts.starredLookup && typeof opts.starredLookup === 'object') ? opts.starredLookup : {};
        const temporarySearchCard = !!opts.temporarySearchCard;
        const catName = categoryDisplayLabel(cat);
        const rawCatUrl = String(cat.url || '').trim();
        const catUrl = rawCatUrl || '#';
        const isVirtualCategory = !!cat.is_virtual_category;
        const virtualCategoryType = String(cat.virtual_category_type || '').trim();
        const isPublic = categoryIsPublic(cat);
        const cardReferenceUrl = normalizeCategoryCardReferenceUrl(cat.card_reference_url);
        const cardReferenceLabel = String(cat.card_reference_label || i18n.referenceLabel || '').trim();
        const deletionStatus = String(cat.deletion_status || '').trim();
        const deletionActive = deletionStatus === 'running' || deletionStatus === 'failed';
        const canPreviewInactive = !deletionActive && !isPublic && canRenderInactiveCategoryActions(cat) && !!cat.can_preview;
        const inactiveDirectLinkAllowed = !deletionActive && !isPublic && rawCatUrl !== '' && !!cat.inactive_link_allowed;
        const inactivePreviewUrl = canPreviewInactive ? String(cat.inactive_preview_url || '').trim() : '';
        const inactiveLinkUrl = inactiveDirectLinkAllowed ? rawCatUrl : inactivePreviewUrl;
        const inactiveLinkHref = inactiveLinkUrl || '#';
        const inactiveLinkUsesPreview = !inactiveDirectLinkAllowed && inactivePreviewUrl !== '';
        const canLinkInactive = !isPublic && inactiveLinkUrl !== '';
        const publicNote = String((deletionActive ? cat.deletion_message : '') || cat.public_note || i18n.categoryNotPublicDefaultNote || '').trim();
        const publicNoteLabel = String(cat.public_note_label || i18n.notPublicLabel || '').trim();
        const progressValues = progressLookup[categoryId] || buildWordsetCardProgressPercentsFromAnalyticsRow({word_count:cat.count});
        const starredCount = Math.max(0, parseInt(starredLookup[categoryId], 10) || 0);
        const previewAspectRatio = wordsetCategoryPreviewAspect(cat);
        const previewStyle = previewAspectRatio
            ? ' style="--ll-wordset-preview-aspect: ' + escapeHtml(previewAspectRatio) + ';"'
            : '';
        const selectAria = formatTemplate(i18n.selectCategoryAria || '', [catName]);
        const hideAria = formatTemplate(i18n.hideCategoryAria || '', [catName]);
        const starredAria = formatTemplate(i18n.starredWordsCategoryAria || '', [catName]);
        const quizModesAria = formatTemplate(i18n.quizModesCategoryAria || '', [catName]);
        const checkingReferences = lazyCardsEnabled && !cardSelfCheckSupport.has(categoryId) && categoryNeedsSearchCardHydration(cat);
        const cardModes = getWordsetCategoryCardModes(cat).filter(mode => mode !== 'self-check' || !checkingReferences);

        let html = '<article class="ll-wordset-card' + (isPublic ? '' : ' ll-wordset-card--inactive') + (canPreviewInactive ? ' ll-wordset-card--inactive-previewable' : '') + (deletionActive ? ' ll-wordset-card--deleting' : '') + (isVirtualCategory ? ' ll-wordset-card--virtual' : '') + '" role="listitem" data-cat-id="' + categoryId + '" data-word-count="' + Math.max(0, parseInt(cat.count, 10) || 0) + '" data-ll-wordset-public="' + (isPublic ? '1' : '0') + '"';
        if (canPreviewInactive) {
            html += ' data-ll-wordset-inactive-preview-card="true"';
        }
        if (deletionActive) {
            html += ' data-ll-wordset-deletion-status="' + escapeHtml(deletionStatus) + '"';
        }
        if (isVirtualCategory) {
            html += ' data-ll-wordset-virtual-category="' + escapeHtml(virtualCategoryType) + '"';
        }
        if (temporarySearchCard) {
            html += ' data-ll-wordset-search-rendered="true"';
        }
        html += '>';
        const hideTitle = !!cfg.middleChildProfile;
        if (hideTitle) {
            html += '<h2 class="screen-reader-text">' + escapeHtml(catName) + '</h2>';
        }
        html += '<div class="ll-wordset-card__top">';
        if (cfg.youngChildHome && isPublic) {
            html += '<h2 class="screen-reader-text">' + escapeHtml(catName) + '</h2>';
        } else if (isPublic) {
            html += '  <label class="ll-wordset-card__select" aria-label="' + escapeHtml(selectAria) + '">';
            html += '    <input type="checkbox" value="' + categoryId + '" data-ll-wordset-select />';
            html += '    <span class="ll-wordset-card__select-box" aria-hidden="true"></span>';
            html += '  </label>';
            if (!hideTitle) {
                html += '<a class="ll-wordset-card__heading" href="' + escapeHtml(catUrl) + '" aria-label="' + escapeHtml(catName) + '">'
                    + '<h2 class="ll-wordset-card__title">' + escapeHtml(catName) + '</h2></a>';
            }
        } else {
            html += '  <span class="ll-wordset-card__select ll-wordset-card__select--inactive" aria-hidden="true"><span class="ll-wordset-card__select-box"></span></span>';
            if (!hideTitle) {
                if (canLinkInactive) {
                    html += '  <a class="ll-wordset-card__heading ll-wordset-card__heading--inactive-link' + (inactiveLinkUsesPreview ? ' ll-wordset-card__heading--inactive-preview' : '') + '" href="' + escapeHtml(inactiveLinkHref) + '" aria-label="' + escapeHtml(catName) + '"'
                        + (inactiveLinkUsesPreview ? ' data-ll-wordset-inactive-preview-trigger' : '')
                        + '>';
                    html += '    <h2 class="ll-wordset-card__title">' + escapeHtml(catName) + '</h2>';
                    html += '  </a>';
                } else {
                    html += '  <div class="ll-wordset-card__heading' + (canPreviewInactive ? ' ll-wordset-card__heading--inactive-preview' : '') + '" aria-label="' + escapeHtml(catName) + '"'
                        + (canPreviewInactive ? ' role="button" tabindex="0" data-ll-wordset-inactive-preview-trigger' : '')
                        + '>';
                    html += '    <h2 class="ll-wordset-card__title">' + escapeHtml(catName) + '</h2>';
                    html += '  </div>';
                }
            }
        }
        if (isPublic && isLoggedIn && !cfg.youngChildHome) {
            html += '  <button type="button" class="ll-wordset-card__hide" data-ll-wordset-hide data-cat-id="' + categoryId + '" aria-label="' + escapeHtml(hideAria) + '">'
                + buildWordsetHideIconMarkup()
                + '  </button>';
        } else if (canRenderInactiveCategoryActions(cat)) {
            html += buildInactiveCategoryActionsMarkup(cat);
        } else {
            html += '  <span class="ll-wordset-card__hide-spacer" aria-hidden="true"></span>';
        }
        html += '</div>';
        if (cfg.youngChildHome && isPublic) {
            html += '<div class="ll-wordset-card__lesson-link">';
        } else if (isPublic) {
            html += '<a class="ll-wordset-card__lesson-link" href="' + escapeHtml(catUrl) + '" aria-label="' + escapeHtml(catName) + '">';
        } else if (canLinkInactive) {
            html += '<a class="ll-wordset-card__lesson-link ll-wordset-card__lesson-link--inactive ll-wordset-card__lesson-link--inactive-link' + (inactiveLinkUsesPreview ? ' ll-wordset-card__lesson-link--inactive-preview' : '') + '" href="' + escapeHtml(inactiveLinkHref) + '" aria-label="' + escapeHtml(catName) + '"'
                + (inactiveLinkUsesPreview ? ' data-ll-wordset-inactive-preview-trigger' : '')
                + '>';
        } else {
            html += '<div class="ll-wordset-card__lesson-link ll-wordset-card__lesson-link--inactive' + (canPreviewInactive ? ' ll-wordset-card__lesson-link--inactive-preview' : '') + '" aria-label="' + escapeHtml(catName) + '"'
                + (canPreviewInactive ? ' role="button" tabindex="0" data-ll-wordset-inactive-preview-trigger' : '')
                + '>';
        }
        const imagePreview = cat.has_images || (cat.preview_deferred && cat.preview_requires_images);
        html += '  <div class="ll-wordset-card__preview ' + (imagePreview ? 'has-images' : 'has-text') + '"' + previewStyle + '>';
        if (allowStars && isPublic && starredCount > 0) {
            html += '    <span class="ll-wordset-card__starred-pill ll-wordset-progress-pill ll-wordset-progress-pill--starred" aria-label="' + escapeHtml(starredAria) + '">'
                + buildProgressIconMarkup('starred', 'll-wordset-progress-pill__icon ll-wordset-card__starred-icon')
                + '<span class="ll-wordset-progress-pill__value ll-wordset-card__starred-value">' + starredCount + '</span>'
                + '</span>';
        }
        html += buildWordsetCategoryPreviewMarkup(cat);
        html += '  </div>';
        html += (!cfg.youngChildHome && (isPublic || canLinkInactive)) ? '</a>' : '</div>';
        if (!cfg.youngChildHome && isPublic && !isVirtualCategory && cardReferenceUrl) {
            html += '<a class="ll-wordset-card__reference-link" href="' + escapeHtml(cardReferenceUrl) + '">'
                + '<span class="ll-wordset-card__reference-label">' + escapeHtml(cardReferenceLabel) + '</span>'
                + '<span class="ll-wordset-card__reference-icon" aria-hidden="true"></span>'
                + '</a>';
        }
        if (!isPublic) {
            html += '<div class="ll-wordset-card__public-note" role="' + (deletionActive ? 'status' : 'note') + '"' + (deletionActive ? ' aria-live="polite"' : '') + '>'
                + '<span class="ll-wordset-card__public-note-label">' + escapeHtml(publicNoteLabel) + '</span>'
                + '<span class="ll-wordset-card__public-note-text">' + escapeHtml(publicNote) + '</span>'
                + '</div>';
            if (canPreviewInactive) {
                html += buildInactiveCategoryHiddenActionForm(cat, 'preview', 'll-wordset-card__inactive-preview-form');
            }
            html += '</article>';
            return html;
        }
        const progressLoading = summaryMetricsLoading || cardProgressInitialLoading;
        html += buildWordsetCardProgressMarkup(progressValues, progressLoading);
        html += '<div class="ll-wordset-card__quiz-actions" role="group" aria-label="' + escapeHtml(quizModesAria) + '">';
        cardModes.forEach(function (mode) {
            const ariaLabel = formatTemplate(i18n.modeCategoryAria || '', [modeLabel(mode), catName]);
            html += '  <button type="button" class="ll-wordset-card__quiz-btn" data-ll-wordset-category-mode data-mode="' + escapeHtml(mode) + '" data-cat-id="' + categoryId + '" aria-label="' + escapeHtml(ariaLabel) + '">'
                + getModeIconMarkup(mode, 'll-wordset-card__quiz-icon')
                + '  </button>';
        });
        if (!cfg.youngChildHome && !isVirtualCategory && !cat.hidden && !deletionActive) {
            html += (cat.lesson_activities || []).map(buildLessonActivityLink).join('');
        }
        html += '</div>';
        html += '</article>';

        return html;
    }

    function repairInactiveCategoryActionControls($scope) {
        const $container = ($scope && $scope.length) ? $scope : $grid;
        if (!$container || !$container.length) {
            return;
        }

        const $cards = $container
            .filter('.ll-wordset-card--inactive[data-cat-id], .ll-wordset-card[data-ll-wordset-public="0"][data-cat-id]')
            .add($container.find('.ll-wordset-card--inactive[data-cat-id], .ll-wordset-card[data-ll-wordset-public="0"][data-cat-id]'));
        if (!$cards.length) {
            return;
        }

        $cards.each(function () {
            const $card = $(this);
            if ($card.find('.ll-wordset-card__inactive-actions').length) {
                return;
            }

            const categoryId = parseInt($card.attr('data-cat-id'), 10) || 0;
            const cat = getCategoryById(categoryId);
            const actionsMarkup = buildInactiveCategoryActionsMarkup(cat);
            if (!actionsMarkup) {
                return;
            }

            const $top = $card.find('.ll-wordset-card__top').first();
            if (!$top.length) {
                return;
            }

            const parsedNodes = $.parseHTML(String(actionsMarkup), document, true) || [];
            const $actions = $(parsedNodes).filter('.ll-wordset-card__inactive-actions').first();
            if (!$actions.length) {
                return;
            }

            const $spacer = $top.find('.ll-wordset-card__hide-spacer').first();
            if ($spacer.length) {
                $spacer.replaceWith($actions);
            } else {
                $top.append($actions);
            }
        });
    }

    function setInactiveCategoryActionFormBusy($form, busy, statusMessage) {
        const $targetForm = ($form && $form.length) ? $form.first() : $();
        if (!$targetForm.length) {
            return;
        }

        const $button = $targetForm.find('.ll-wordset-card__inactive-action').first();
        const $card = $targetForm.closest('.ll-wordset-card--inactive[data-cat-id]').first();
        const $previewTriggers = $card.find('[data-ll-wordset-inactive-preview-trigger]');
        const $note = $card.find('.ll-wordset-card__public-note').first();
        $targetForm.toggleClass('is-submitting', !!busy);
        $card.toggleClass('is-preparing-preview', !!busy).attr('aria-busy', busy ? 'true' : null);
        $previewTriggers.attr('aria-disabled', busy ? 'true' : null);

        if ($note.length && String(statusMessage || '').trim() !== '') {
            if (typeof $note.data('llPreviewOriginalHtml') === 'undefined') {
                $note.data('llPreviewOriginalHtml', $note.html());
                $note.data('llPreviewOriginalRole', $note.attr('role') || '');
                $note.data('llPreviewOriginalLive', $note.attr('aria-live') || '');
            }
            $note.attr({ role: 'status', 'aria-live': 'polite' });
            $note.find('.ll-wordset-card__public-note-label').text(i18n.previewPreparingLabel || i18n.notPublicLabel || '');
            $note.find('.ll-wordset-card__public-note-text').text(String(statusMessage || '').trim());
        } else if (!busy && $note.length && typeof $note.data('llPreviewOriginalHtml') !== 'undefined') {
            const originalRole = String($note.data('llPreviewOriginalRole') || '');
            const originalLive = String($note.data('llPreviewOriginalLive') || '');
            $note.html($note.data('llPreviewOriginalHtml'));
            $note.attr('role', originalRole || 'note');
            if (originalLive) {
                $note.attr('aria-live', originalLive);
            } else {
                $note.removeAttr('aria-live');
            }
            $note.removeData('llPreviewOriginalHtml llPreviewOriginalRole llPreviewOriginalLive');
        }

        if ($button.length) {
            if (busy) {
                $button.prop('disabled', true).attr('aria-busy', 'true');
            } else {
                $button.prop('disabled', false).removeAttr('aria-busy');
            }
        }
    }

    function getInactiveCategoryActionErrorMessage(response) {
        const payload = (response && response.data && typeof response.data === 'object') ? response.data : null;
        if (payload && String(payload.message || '').trim() !== '') {
            return String(payload.message || '').trim();
        }
        const xhrPayload = (response && response.responseJSON && response.responseJSON.data && typeof response.responseJSON.data === 'object')
            ? response.responseJSON.data
            : null;
        if (xhrPayload && String(xhrPayload.message || '').trim() !== '') {
            return String(xhrPayload.message || '').trim();
        }
        return i18n.saveError || '';
    }

    function removeInactiveCategoryCardFromGrid(categoryId) {
        const id = parseInt(categoryId, 10) || 0;
        if (!id) {
            scheduleSelectAllAlignment();
            return;
        }

        const $cards = $grid.find('.ll-wordset-card[data-cat-id="' + id + '"]');
        if (!$cards.length) {
            scheduleSelectAllAlignment();
            return;
        }

        $cards.addClass('is-removing');
        window.setTimeout(function () {
            animateGridReflowAfterCardRemoval($cards);
            if (isMainCategorySearchActive()) {
                renderMainCategorySearch();
            }
        }, prefersReducedMotion() ? 0 : 120);
    }

    function getInactiveCategoryPreviewForm($trigger) {
        const $source = ($trigger && $trigger.length) ? $trigger.first() : $();
        if (!$source.length) {
            return $();
        }
        return $source.closest('.ll-wordset-card--inactive[data-cat-id]').find('[data-ll-wordset-inactive-preview-form]').first();
    }

    function isInactiveCategoryPreviewActivationBlocked($trigger) {
        const $source = ($trigger && $trigger.length) ? $trigger.first() : $();
        if (!$source.length) {
            return true;
        }
        if (String($source.attr('aria-disabled') || '') === 'true') {
            return true;
        }
        return false;
    }

    function submitInactiveCategoryPreviewForm($form) {
        const formEl = ($form && $form.length) ? $form.get(0) : null;
        if (!formEl) {
            return;
        }
        if (ajaxUrl) {
            submitInactiveCategoryActionForm($form);
            return;
        }
        if (typeof formEl.requestSubmit === 'function') {
            formEl.requestSubmit();
            return;
        }
        $form.trigger('submit');
    }

    function applyInactiveCategoryActionResult(payload, fallbackAction, fallbackCategoryId) {
        const data = (payload && typeof payload === 'object') ? payload : {};
        const action = String(data.result || fallbackAction || '').trim();
        const categoryId = parseInt(data.category_id, 10) || parseInt(fallbackCategoryId, 10) || 0;
        if (!categoryId) {
            return;
        }

        if (action === 'preview' && String(data.preview_url || '').trim() !== '') {
            window.location.assign(String(data.preview_url || '').trim());
            return;
        }

        if (action === 'preparing') {
            const message = String(data.message || i18n.previewPreparing || '').trim();
            setInactiveCategoryActionFormBusy(
                $('.ll-wordset-card[data-cat-id="' + categoryId + '"] [data-ll-wordset-inactive-preview-form]').first(),
                true,
                message
            );
            return;
        }

        if (action === 'deleting') {
            let updatedCategory = null;
            categories = categories.map(function (cat) {
                if (parseInt(cat && cat.id, 10) !== categoryId) {
                    return cat;
                }
                updatedCategory = Object.assign({}, cat, {
                    can_hide: false,
                    can_preview: false,
                    can_delete: true,
                    delete_reason: '',
                    deletion_status: String(data.deletion_status || 'running'),
                    deletion_progress: (data.deletion_progress && typeof data.deletion_progress === 'object')
                        ? data.deletion_progress
                        : { processed: 0, total: 0, percent: 0 },
                    deletion_message: String(data.deletion_message || data.message || ''),
                    public_note: String(data.deletion_message || data.message || cat.public_note || '')
                });
                return updatedCategory;
            });

            if (updatedCategory) {
                const progressLookup = buildCategoryProgressLookupForMainGrid();
                const starredLookup = buildCategoryStarredLookupForMainGrid();
                let $mounted = $();
                $grid.find('.ll-wordset-card[data-cat-id="' + categoryId + '"]').each(function () {
                    const markup = buildWordsetCategoryCardMarkup(updatedCategory, {
                        progressLookup: progressLookup,
                        starredLookup: starredLookup
                    });
                    const parsedNodes = $.parseHTML(String(markup || ''), document, true) || [];
                    const $replacement = $(parsedNodes).filter('.ll-wordset-card[data-cat-id]').first();
                    if ($replacement.length) {
                        $(this).replaceWith($replacement);
                        $mounted = $mounted.add($replacement);
                    }
                });
                finalizeInsertedMainGridCards($mounted);
                if (isMainCategorySearchActive()) {
                    renderMainCategorySearch();
                }
            } else {
                setInactiveCategoryActionFormBusy($('.ll-wordset-card[data-cat-id="' + categoryId + '"] .ll-wordset-card__inactive-action-form').first(), false);
            }
            return;
        }

        if (action === 'hidden') {
            const ignored = uniqueIntList((goals.ignored_category_ids || []).concat([categoryId]));
            goals.ignored_category_ids = ignored;
            categories = categories.map(function (cat) {
                if (cat.id === categoryId) {
                    return Object.assign({}, cat, { hidden: true });
                }
                return cat;
            });
        } else if (action === 'deleted') {
            categories = categories.filter(function (cat) {
                return parseInt(cat && cat.id, 10) !== categoryId;
            });
            goals.ignored_category_ids = uniqueIntList((goals.ignored_category_ids || []).filter(function (id) {
                return id !== categoryId;
            }));
            rebuildCategoryOrderLookup();
        } else {
            return;
        }

        state.category_ids = uniqueIntList((state.category_ids || []).filter(function (value) {
            return value !== categoryId;
        }));
        removeHiddenCategoryFromSelection(categoryId);
        removeInactiveCategoryCardFromGrid(categoryId);
        renderHiddenCount({
            pulse: action === 'hidden',
            scrollIntoView: false
        });
        renderSelectionBar();
        syncSelectAllButton();
        saveStateDebounced();
    }

    function submitInactiveCategoryActionForm($form) {
        const $targetForm = ($form && $form.length) ? $form.first() : $();
        if (!$targetForm.length || !ajaxUrl) {
            return $.Deferred().reject().promise();
        }
        if ($targetForm.hasClass('is-submitting')) {
            return $.Deferred().reject().promise();
        }

        const actionName = String($targetForm.find('input[name="ll_wordset_inactive_category_action"]').val() || '').trim();
        const categoryId = parseInt($targetForm.find('input[name="ll_wordset_inactive_category_id"]').val(), 10) || 0;
        if (actionName !== 'hide' && actionName !== 'delete' && actionName !== 'preview') {
            return $.Deferred().reject().promise();
        }

        const data = $targetForm.serializeArray();
        data.push({
            name: 'action',
            value: 'll_tools_wordset_inactive_category_action'
        });
        setInactiveCategoryActionFormBusy(
            $targetForm,
            true,
            actionName === 'preview' ? (i18n.previewPreparing || '') : ''
        );

        return $.ajax({
            type: 'POST',
            url: ajaxUrl,
            data: $.param(data),
            dataType: 'json',
            timeout: 30000
        }).done(function (response) {
            if (!response || !response.success) {
                alert(getInactiveCategoryActionErrorMessage(response));
                setInactiveCategoryActionFormBusy($targetForm, false);
                return;
            }
            const responseData = response.data || {};
            applyInactiveCategoryActionResult(responseData, actionName, categoryId);
            if (String(responseData.result || '') === 'preparing') {
                $targetForm.removeClass('is-submitting');
                const retryAfterMs = Math.max(
                    250,
                    Math.min(5000, (parseInt(responseData.retry_after, 10) || 1) * 1000)
                );
                window.setTimeout(function () {
                    submitInactiveCategoryActionForm($targetForm);
                }, retryAfterMs);
            }
        }).fail(function (xhr) {
            alert(getInactiveCategoryActionErrorMessage(xhr));
            setInactiveCategoryActionFormBusy($targetForm, false);
        });
    }

    function insertCategoryCardIntoGrid($card, categoryId) {
        const $node = ($card && $card.length) ? $card.first() : $();
        const targetId = parseInt(categoryId, 10) || 0;
        if (!$node.length || !$grid.length || !targetId) {
            return $();
        }

        const $existingSlot = getMainCategoryCardSlotByCategoryId(targetId);
        if ($existingSlot.length) {
            if ($existingSlot.is('[data-ll-wordset-search-rendered="true"], [data-ll-wordset-inline-placeholder="true"]')) {
                const progress = $existingSlot.find('details.ll-wordset-card__progress')[0];
                const restoreFocus = progress && progress.contains(document.activeElement);
                $node.insertBefore($existingSlot);
                $existingSlot.remove();
                const replacement = $node.find('details.ll-wordset-card__progress')[0];
                if (progress && replacement) {
                    replacement.open = progress.open;
                    if (restoreFocus) { replacement.querySelector('summary').focus({preventScroll:true}); }
                }
                return $node;
            }
            $node.remove();
            return $existingSlot;
        }

        const targetOrder = getCategoryOrderIndex(targetId);
        let inserted = false;
        $grid.children('.ll-wordset-card[data-cat-id]').each(function () {
            const existingId = parseInt(this.getAttribute('data-cat-id'), 10) || 0;
            if (!existingId) {
                return;
            }
            if (getCategoryOrderIndex(existingId) > targetOrder) {
                $node.insertBefore(this);
                inserted = true;
                return false;
            }
        });

        if (!inserted) {
            const $categoryCards = $grid.children('.ll-wordset-card[data-cat-id]');
            if ($categoryCards.length) {
                $node.insertAfter($categoryCards.last());
            } else {
                $grid.prepend($node);
            }
        }

        return $node;
    }

    function finalizeInsertedMainGridCards($nodes) {
        const $inserted = ($nodes && $nodes.length) ? $nodes : $();
        if (!$inserted.length) {
            return;
        }

        repairInactiveCategoryActionControls($inserted);
        syncLazyCardsCheckboxState($inserted);
        const $insertedCards = $inserted.filter('.ll-wordset-card[data-cat-id]');
        $insertedCards.each(function () {
            rememberCardSelfCheckSupport(this);
            syncWordsetCardProgressSegmentVisualState($(this));
        });
        syncInsertedWordsetCardProgressState($insertedCards);
        scheduleWordsetTextPreviewRefit(0, $grid[0]);
        observeCategoryCardsForProgressVisibility($insertedCards);
        schedulePendingCategoryProgressVisibilityCheck();

        if (selectedCategoryIds.length) {
            renderSelectionBar();
        } else {
            syncSelectAllButton();
            scheduleSelectAllAlignment();
        }
    }

    function syncInsertedWordsetCardProgressState($cards) {
        const $targetCards = ($cards && $cards.length) ? $cards : $();
        if (!$targetCards.length || summaryMetricsLoading || cardProgressInitialLoading) {
            return;
        }

        const progressLookup = buildCategoryProgressLookupForMainGrid();
        $targetCards.each(function () {
            const $card = $(this);
            const categoryId = parseInt($card.attr('data-cat-id'), 10) || 0;
            if (!categoryId) { return; }

            const progressValues = progressLookup[categoryId];
            const isPending = isWordsetCardProgressPendingResolution($card);
            if (progressValues && typeof progressValues === 'object') {
                if (isPending || mainCategoryMetricsReady) {
                    setWordsetCardProgressPercents($card, progressValues, { animate: false });
                    setWordsetCardProgressResolvedState($card, true);
                }
                return;
            }

            if (isPending) {
                setWordsetCardProgressResolvedState($card, true);
            }
        });
    }

    function removeTemporarySearchResultCards(visibleLookup) {
        const lookup = (visibleLookup && typeof visibleLookup === 'object') ? visibleLookup : null;
        const $cards = $grid.find('.ll-wordset-card[data-ll-wordset-search-rendered="true"]');
        if (!$cards.length) {
            return false;
        }

        let removed = false;
        $cards.each(function () {
            const categoryId = parseInt(this.getAttribute('data-cat-id'), 10) || 0;
            if (!categoryId) {
                $(this).remove();
                removed = true;
                return;
            }
            if (lookup && lookup[categoryId]) {
                return;
            }
            $(this).remove();
            removed = true;
        });

        return removed;
    }

    function categoryNeedsSearchCardHydration(category) {
        const cat = (category && typeof category === 'object') ? category : {};
        if (!cat.preview_deferred) {
            return false;
        }
        const previewItems = Array.isArray(cat.preview) ? cat.preview : [];
        return !previewItems.some(function (item) {
            const entry = (item && typeof item === 'object') ? item : {};
            if (String(entry.type || '').toLowerCase() === 'image') {
                return String(entry.url || '').trim() !== '';
            }
            return String(entry.label || '').trim() !== '';
        });
    }

    function getContentLessonCardById(lessonId) {
        const id = parseInt(lessonId, 10) || 0;
        if (!id) {
            return $();
        }
        return $root.find('.ll-wordset-card[data-ll-wordset-card-type="content"][data-lesson-id="' + id + '"]').first();
    }

    function contentLessonTextMatchesSearch(values, query) {
        const normalizedQuery = normalizeSearchText(query || '');
        if (!normalizedQuery) {
            return true;
        }
        const text = normalizeSearchText((Array.isArray(values) ? values : []).join(' '));
        return text.indexOf(normalizedQuery) !== -1;
    }

    function contentLessonShellMatchesSearch(shell, query) {
        const source = (shell && typeof shell === 'object') ? shell : {};
        return contentLessonTextMatchesSearch([
            source.title || '',
            source.excerpt || '',
            source.media_label || ''
        ], query);
    }

    function contentLessonCardMatchesSearch($card, query) {
        const $node = ($card && $card.length) ? $card.first() : $();
        if (!$node.length) {
            return false;
        }
        return contentLessonTextMatchesSearch([
            $node.find('.ll-wordset-card__title').first().text(),
            $node.find('.ll-wordset-card__content-excerpt').first().text(),
            $node.find('.ll-wordset-card__content-pill').text(),
            curriculum ? $node.clone().find('[data-ll-level-badge]').remove().end().text() : $node.text()
        ], query);
    }

    function getSearchMatchingLazyContentLessonIds(query) {
        const normalizedQuery = normalizeSearchText(query || '');
        if (!normalizedQuery || !lazyContentCardShells.length) {
            return [];
        }

        const ids = [];
        const seen = {};
        lazyContentCardShells.forEach(function (shell) {
            const lessonId = parseInt(shell && shell.id, 10) || 0;
            if (!lessonId || seen[lessonId]) {
                return;
            }
            seen[lessonId] = true;
            if (!contentLessonShellMatchesSearch(shell, normalizedQuery)) {
                return;
            }
            ids.push(lessonId);
        });
        return ids;
    }

    function requestHydratedSearchMatchCards(categoryIds, contentIds) {
        if (!lazyCardsEnabled || !ajaxUrl || !lazyCardsNonce || !lazyCardsToken) {
            return;
        }

        const ids = uniqueIntList(categoryIds || []).filter(function (categoryId) {
            return categoryId > 0 && !searchCardHydratedIds[categoryId] && !searchCardHydratingIds[categoryId];
        });
        const lessonIds = uniqueIntList(contentIds || []).filter(function (lessonId) {
            return lessonId > 0 && !searchContentCardHydratedIds[lessonId] && !searchContentCardHydratingIds[lessonId];
        });
        if (!ids.length && !lessonIds.length) {
            return;
        }

        const requestToken = ++searchCardHydrationRequestToken;
        const categoryChunks = chunkIntList(ids, lazyCardsRequestIdBatchSize);
        const contentChunks = chunkIntList(lessonIds, lazyCardsRequestIdBatchSize);
        const requestCount = Math.max(categoryChunks.length, contentChunks.length);
        ids.forEach(function (categoryId) {
            searchCardHydratingIds[categoryId] = true;
        });
        lessonIds.forEach(function (lessonId) {
            searchContentCardHydratingIds[lessonId] = true;
        });

        for (let chunkIndex = 0; chunkIndex < requestCount; chunkIndex += 1) {
            requestHydratedSearchMatchCardsChunk(
                categoryChunks[chunkIndex] || [],
                contentChunks[chunkIndex] || [],
                requestToken
            );
        }
    }

    function requestWordsetCardsById(ids, lessonIds, previewLimit) {
        const requestData = {
            action: 'll_tools_wordset_page_lazy_cards',
            page_locale: cfg.sortLocale || '',
            nonce: lazyCardsNonce,
            token: lazyCardsToken,
            wordset_id: lazyCardsWordsetId,
            preview_limit: previewLimit
        };
        if (ids.length) {
            requestData.category_ids = ids.join(',');
        }
        if (lessonIds.length) {
            requestData.content_ids = lessonIds.join(',');
        }

        return $.ajax({
            url: ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: requestData
        });
    }

    function requestHydratedSearchMatchCardsChunk(ids, lessonIds, requestToken) {
        return requestWordsetCardsById(ids, lessonIds, lazyCardsPreviewLimit).done(function (response) {
            const payload = (response && response.success && response.data && typeof response.data === 'object')
                ? response.data
                : null;
            if (!payload) {
                return;
            }

            const payloadIds = uniqueIntList(payload.categoryIds || payload.category_ids || []);
            const hydratedIds = payloadIds.length ? payloadIds : ids;
            hydratedIds.forEach(function (categoryId) {
                searchCardHydratedIds[categoryId] = true;
            });
            const payloadLessonIds = uniqueIntList(payload.contentIds || payload.content_ids || []);
            const hydratedLessonIds = payloadLessonIds.length ? payloadLessonIds : lessonIds;
            hydratedLessonIds.forEach(function (lessonId) {
                searchContentCardHydratedIds[lessonId] = true;
            });

            if (payload.html) {
                appendLazyCardsMarkup(payload.html);
            }
        }).always(function () {
            ids.forEach(function (categoryId) {
                delete searchCardHydratingIds[categoryId];
            });
            lessonIds.forEach(function (lessonId) {
                delete searchContentCardHydratingIds[lessonId];
            });
            if (requestToken === searchCardHydrationRequestToken && isMainCategorySearchActive()) {
                syncLazyCardsUi({
                    loading: !!lazyCardsRequest,
                    error: $lazyCardsRoot.hasClass('is-error')
                });
            }
        });
    }

    function ensureSearchMatchCardsRendered(visibleLookup, query, levelContentIds) {
        const normalizedQuery = String(query || '').trim().toLowerCase();
        if ((!normalizedQuery && !levelContentIds) || !$grid.length) {
            removeTemporarySearchResultCards();
            return {
                insertedCount: 0,
                pendingMatches: false
            };
        }

        const lookup = (visibleLookup && typeof visibleLookup === 'object') ? visibleLookup : {};
        removeTemporarySearchResultCards(lookup);

        const progressLookup = buildCategoryProgressLookupFromAnalytics();
        const starredLookup = buildCategoryStarredLookupFromAnalytics();
        const hydrateCategoryIds = [];
        const hydrateContentIds = [];
        const pendingContentIds = [];
        let $inserted = $();

        categories.forEach(function (category) {
            const categoryId = parseInt(category && category.id, 10) || 0;
            if (!categoryId || !lookup[categoryId]) {
                return;
            }

            const needsHydration = categoryNeedsSearchCardHydration(category);
            const $existingCard = getWordsetCardByCategoryId(categoryId);
            if ($existingCard.length) {
                if (needsHydration && $existingCard.is('[data-ll-wordset-search-rendered="true"]')) {
                    hydrateCategoryIds.push(categoryId);
                }
                return;
            }

            const markup = buildWordsetCategoryCardMarkup(category, {
                progressLookup: progressLookup,
                starredLookup: starredLookup,
                temporarySearchCard: true
            });
            if (!markup) {
                return;
            }

            const parsedNodes = $.parseHTML(String(markup), document, true) || [];
            const $card = $(parsedNodes).filter('.ll-wordset-card[data-cat-id]').first();
            if (!$card.length) {
                return;
            }

            const $mounted = insertCategoryCardIntoGrid($card, categoryId);
            if ($mounted.length) {
                $inserted = $inserted.add($mounted);
            }

            if (needsHydration) {
                hydrateCategoryIds.push(categoryId);
            }
        });

        (levelContentIds || getSearchMatchingLazyContentLessonIds(normalizedQuery)).forEach(function (lessonId) {
            if (getContentLessonCardById(lessonId).length || searchContentCardHydratedIds[lessonId]) {
                return;
            }
            pendingContentIds.push(lessonId);
            if (!searchContentCardHydratingIds[lessonId]) {
                hydrateContentIds.push(lessonId);
            }
        });

        finalizeInsertedMainGridCards($inserted);
        requestHydratedSearchMatchCards(hydrateCategoryIds, hydrateContentIds);
        return {
            insertedCount: $inserted.length,
            pendingMatches: pendingContentIds.length > 0
        };
    }

    function highlightSearchMatchText(value, normalizedQuery) {
        const raw = String(value || '');
        const query = String(normalizedQuery || '').trim();
        if (!raw || !query) {
            return escapeHtml(raw);
        }

        let normalized = '';
        const normalizedToOriginal = [];
        for (let index = 0; index < raw.length; index += 1) {
            const normalizedChar = normalizeSearchText(raw.charAt(index));
            for (let charIndex = 0; charIndex < normalizedChar.length; charIndex += 1) {
                normalizedToOriginal.push(index);
            }
            normalized += normalizedChar;
        }

        const matchIndex = normalized.indexOf(query);
        if (matchIndex < 0 || !normalizedToOriginal.length) {
            return '<mark>' + escapeHtml(raw) + '</mark>';
        }

        const start = normalizedToOriginal[matchIndex];
        const end = (normalizedToOriginal[matchIndex + query.length - 1] || start) + 1;
        return escapeHtml(raw.slice(0, start))
            + '<mark>' + escapeHtml(raw.slice(start, end)) + '</mark>'
            + escapeHtml(raw.slice(end));
    }

    function buildSearchWordMatchMarkup(match, query) {
        const source = (match && typeof match === 'object') ? match : {};
        const normalizedQuery = getMainCategorySearchQueryKey(query || '');
        let title = String(source.title || '').trim();
        let translation = String(source.translation || '').trim();
        if (window.LLZazaki && title && translation && title !== translation) {
            if (categorySearchCfg.zzaField === 'title') title = window.LLZazaki.display(title);
            if (categorySearchCfg.zzaField === 'translation') translation = window.LLZazaki.display(translation);
        }
        const image = String(source.image || '').trim();
        const titleMatches = getSearchTextMatchStrength(title, normalizedQuery) > 0;
        const translationMatches = getSearchTextMatchStrength(translation, normalizedQuery) > 0;
        const titleHtml = titleMatches ? highlightSearchMatchText(title, normalizedQuery) : escapeHtml(title);
        const translationHtml = translationMatches ? highlightSearchMatchText(translation, normalizedQuery) : escapeHtml(translation);

        let html = '<div class="ll-wordset-card__search-match" data-ll-wordset-search-match>';
        if (image) {
            html += '<span class="ll-wordset-card__search-match-thumb"><img src="' + escapeHtml(image) + '" alt="" loading="lazy" decoding="async"></span>';
        }
        html += '<span class="ll-wordset-card__search-match-copy">';
        if (title) {
            html += '<span class="ll-wordset-card__search-match-title">' + titleHtml + '</span>';
        }
        if (translation) {
            html += '<span class="ll-wordset-card__search-match-translation">' + translationHtml + '</span>';
        }
        html += '</span></div>';
        return html;
    }

    function syncSearchWordMatchCards(query, visibleLookup) {
        const normalizedQuery = getMainCategorySearchQueryKey(query || '');
        const lookup = (visibleLookup && typeof visibleLookup === 'object') ? visibleLookup : {};
        const matches = getMainCategorySearchWordMatches(normalizedQuery);

        $root.find('[data-ll-wordset-search-match]').remove();
        if (!normalizedQuery) {
            return;
        }

        Object.keys(matches).forEach(function (categoryId) {
            const id = parseInt(categoryId, 10) || 0;
            if (!id || !lookup[id]) {
                return;
            }
            const rows = Array.isArray(matches[categoryId]) ? matches[categoryId] : [];
            if (!rows.length) {
                return;
            }
            const $card = getWordsetCardByCategoryId(id);
            if (!$card.length) {
                return;
            }
            const markup = buildSearchWordMatchMarkup(rows[0], normalizedQuery);
            if (!markup) {
                return;
            }
            const $progress = $card.children('.ll-wordset-card__progress').first();
            if ($progress.length) {
                $(markup).insertBefore($progress);
            } else {
                $card.append(markup);
            }
        });
    }

    function reorderMainCategorySearchResults(query, visibleLookup) {
        if (!$grid.length || !$grid[0]) {
            return;
        }
        const normalizedQuery = getMainCategorySearchQueryKey(query || '');
        if (!normalizedQuery) {
            return;
        }
        const lookup = (visibleLookup && typeof visibleLookup === 'object') ? visibleLookup : {};
        const ranked = categories
            .map(function (category) {
                const id = parseInt(category && category.id, 10) || 0;
                return {
                    id: id,
                    category: category,
                    rank: id && lookup[id] ? getCategorySearchRank(category, normalizedQuery) : 0
                };
            })
            .filter(function (entry) {
                return entry.id > 0 && lookup[entry.id] && entry.rank > 0;
            })
            .sort(function (left, right) {
                if (left.rank !== right.rank) {
                    return right.rank - left.rank;
                }
                return getCategoryOrderIndex(left.id) - getCategoryOrderIndex(right.id);
            });

        const fragment = document.createDocumentFragment();
        ranked.forEach(function (entry) {
            const node = getMainCategoryCardSlotByCategoryId(entry.id)[0];
            if (node) {
                fragment.appendChild(node);
            }
        });
        if (fragment.childNodes.length) {
            $grid[0].appendChild(fragment);
        }
    }

    function getAddCategoryCardsInGrid() {
        if (!$grid.length) {
            return $();
        }
        return $grid.children('.ll-wordset-card[data-ll-wordset-card-type="add-category"]');
    }

    function detachAddCategoryCardsForSearch() {
        const $cards = getAddCategoryCardsInGrid();
        if (!$cards.length) {
            return;
        }

        const lastCard = $cards.last()[0] || null;
        addCategoryRestoreBeforeNode = lastCard ? lastCard.nextSibling : null;
        detachedAddCategoryCards = detachedAddCategoryCards.add($cards);
        $cards
            .prop('hidden', true)
            .addClass('is-search-filtered-out')
            .attr('aria-hidden', 'true')
            .detach();
    }

    function restoreAddCategoryCardsAfterSearch() {
        if (!$grid.length || !detachedAddCategoryCards.length) {
            return;
        }

        const fragment = document.createDocumentFragment();
        detachedAddCategoryCards.each(function () {
            this.hidden = false;
            if (this.classList) {
                this.classList.remove('is-search-filtered-out');
            }
            this.setAttribute('aria-hidden', 'false');
            fragment.appendChild(this);
        });

        if (addCategoryRestoreBeforeNode && addCategoryRestoreBeforeNode.parentNode === $grid[0]) {
            $grid[0].insertBefore(fragment, addCategoryRestoreBeforeNode);
        } else {
            $grid[0].insertBefore(fragment, $grid[0].firstChild);
        }

        detachedAddCategoryCards = $();
        addCategoryRestoreBeforeNode = null;
    }

    function syncAddCategoryCardSearchState(searchActive) {
        if (searchActive) {
            detachAddCategoryCardsForSearch();
            return;
        }

        restoreAddCategoryCardsAfterSearch();
        getAddCategoryCardsInGrid()
            .prop('hidden', false)
            .removeClass('is-search-filtered-out')
            .attr('aria-hidden', 'false');
    }

    function getLazyCardsPlaceholderColumnCount() {
        if (!$grid.length) {
            return 1;
        }

        const gridEl = $grid[0];
        if (gridEl && window.getComputedStyle && typeof window.getComputedStyle === 'function') {
            const gridRect = gridEl.getBoundingClientRect ? gridEl.getBoundingClientRect() : null;
            const gridWidth = gridRect ? Math.round(gridRect.width || 0) : 0;
            const gridStyles = window.getComputedStyle(gridEl);
            const template = gridStyles ? String(gridStyles.gridTemplateColumns || '') : '';
            if (gridWidth > 0 && template && template !== 'none') {
                if (
                    lazyCardsPlaceholderColumnCache.width === gridWidth
                    && lazyCardsPlaceholderColumnCache.template === template
                    && lazyCardsPlaceholderColumnCache.count > 0
                ) {
                    return lazyCardsPlaceholderColumnCache.count;
                }

                const columnCount = template.split(/\s+/).filter(function (column) {
                    return column && column !== '0px';
                }).length;
                if (columnCount > 0) {
                    lazyCardsPlaceholderColumnCache = {
                        width: gridWidth,
                        template: template,
                        count: Math.max(1, columnCount)
                    };
                    return lazyCardsPlaceholderColumnCache.count;
                }
            }
        }

        let firstRowTop = null;
        let columnCount = 0;
        const cards = $grid.children('.ll-wordset-card:not(.ll-wordset-card--lazy-placeholder):not([data-ll-wordset-inline-placeholder])').toArray();
        for (let index = 0; index < cards.length; index += 1) {
            const cardEl = cards[index];
            if (!cardEl || cardEl.hidden) {
                continue;
            }
            if (cardEl.classList && cardEl.classList.contains('is-search-filtered-out')) {
                continue;
            }
            if (window.getComputedStyle && typeof window.getComputedStyle === 'function') {
                const computed = window.getComputedStyle(cardEl);
                if (computed && (computed.display === 'none' || computed.visibility === 'hidden')) {
                    continue;
                }
            }
            if (!cardEl.getBoundingClientRect) {
                continue;
            }

            const rect = cardEl.getBoundingClientRect();
            if (!rect || rect.width <= 0 || rect.height <= 0) {
                continue;
            }

            if (firstRowTop === null) {
                firstRowTop = rect.top;
            }

            if (Math.abs(rect.top - firstRowTop) <= 6) {
                columnCount += 1;
                continue;
            }

            if (columnCount > 0) {
                break;
            }
        }

        return Math.max(1, columnCount);
    }

    function getLazyCardShellOffset() {
        return Math.max(0, lazyCardsLoadedCount - lazyCardsShellBaseOffset);
    }

    function getLazyCardPlaceholderShells(count) {
        const placeholderCount = Math.max(0, parseInt(count, 10) || 0);
        if (!placeholderCount || !lazyCardShells.length) {
            return [];
        }

        const start = getLazyCardShellOffset();
        return lazyCardShells.slice(start, start + placeholderCount);
    }

    function buildLazyContentCardPlaceholderMarkup(shell) {
        const source = (shell && typeof shell === 'object') ? shell : {};
        const title = String(source.title || '').trim();
        const titleMarkup = title
            ? '<span class="ll-wordset-card__heading" aria-label="' + escapeHtml(title) + '"><h2 class="ll-wordset-card__title">' + escapeHtml(title) + '</h2></span>'
            : '<span class="ll-wordset-card__title-skeleton ll-wordset-card__skeleton-line" aria-hidden="true"></span>';
        const mediaLabel = String(source.media_label || '').trim();
        const mainLessonLabel = String(i18n.mainLessonLabel || '').trim();
        const openLessonLabel = String(i18n.openLessonLabel || '').trim();

        return ''
            + '<article class="ll-wordset-card ll-wordset-card--content ll-wordset-card--lazy-placeholder ll-wordset-card--lazy-content-shell" role="listitem" data-ll-wordset-lazy-shell-type="content" data-ll-wordset-load-more-placeholder="true" aria-hidden="true">'
            + '  <div class="ll-wordset-card__top">'
            + '    <span class="ll-wordset-card__content-top-spacer" aria-hidden="true"></span>'
            + '    ' + titleMarkup
            + '    <span class="ll-wordset-card__content-badge">' + escapeHtml(mainLessonLabel) + '</span>'
            + '  </div>'
            + '  <div class="ll-wordset-card__preview ll-wordset-card__preview--content ll-wordset-card__preview--lazy-placeholder has-text" aria-hidden="true">'
            + '    <div class="ll-wordset-card__content-stage">'
            + '      <span class="ll-wordset-card__content-icon-wrap ll-wordset-card__skeleton-block" aria-hidden="true"></span>'
            + '      <div class="ll-wordset-card__content-copy">'
            + '        <div class="ll-wordset-card__content-pills">'
            + (mediaLabel ? '          <span class="ll-wordset-card__content-pill ll-wordset-card__content-pill--media">' + escapeHtml(mediaLabel) + '</span>' : '')
            + '          <span class="ll-wordset-card__content-pill ll-wordset-card__skeleton-line" aria-hidden="true"></span>'
            + '        </div>'
            + '        <span class="ll-wordset-card__skeleton-line" aria-hidden="true"></span>'
            + '        <span class="ll-wordset-card__skeleton-line ll-wordset-card__skeleton-line--short" aria-hidden="true"></span>'
            + '      </div>'
            + '    </div>'
            + '  </div>'
            + '  <div class="ll-wordset-card__quiz-actions" aria-hidden="true">'
            + '    <span class="ll-wordset-card__content-open ll-wordset-card__content-open--loading-preview">' + escapeHtml(openLessonLabel) + '</span>'
            + '  </div>'
            + '</article>';
    }

    function buildLazyCardShellPlaceholderMarkup(shell) {
        const source = (shell && typeof shell === 'object') ? shell : null;
        if (!source) {
            return '';
        }
        if (String(source.type || '').toLowerCase() === 'content') {
            return buildLazyContentCardPlaceholderMarkup(source);
        }

        const category = getCategoryById(parseInt(source.id, 10) || 0);
        const merged = Object.assign({}, category || {}, source);
        return buildLazyCategoryCardPlaceholderMarkup(merged);
    }

    function buildGenericLazyCardPlaceholderMarkup() {
        return ''
            + '<article class="ll-wordset-card ll-wordset-card--lazy-placeholder" data-ll-wordset-load-more-placeholder="true" aria-hidden="true">'
            + '  <div class="ll-wordset-card__top">'
            + '    <span class="ll-wordset-card__select-box ll-wordset-card__skeleton-block" aria-hidden="true"></span>'
            + '    <span class="ll-wordset-card__title-skeleton ll-wordset-card__skeleton-line" aria-hidden="true"></span>'
            + '    <span class="ll-wordset-card__hide-spacer ll-wordset-card__skeleton-block ll-wordset-card__skeleton-block--icon" aria-hidden="true"></span>'
            + '  </div>'
            + '  <div class="ll-wordset-card__preview ll-wordset-card__preview--lazy-placeholder" aria-hidden="true">'
            + '    <span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span>'
            + '    <span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span>'
            + '  </div>'
            + buildWordsetCardProgressPlaceholderMarkup()
            + '  <div class="ll-wordset-card__quiz-actions" aria-hidden="true">'
            + buildWordsetCategoryLoadingQuizActionsMarkup(null)
            + '  </div>'
            + '</article>';
    }

    function buildLazyCardsPlaceholderMarkup(count) {
        const placeholderCount = Math.max(0, parseInt(count, 10) || 0);
        if (!placeholderCount) {
            return '';
        }

        const shellPlaceholders = getLazyCardPlaceholderShells(placeholderCount);
        let html = '';
        for (let i = 0; i < placeholderCount; i += 1) {
            html += buildLazyCardShellPlaceholderMarkup(shellPlaceholders[i]) || buildGenericLazyCardPlaceholderMarkup();
        }

        return html;
    }

    function removeLazyCardsLoadMorePlaceholders() {
        if ($grid.length) {
            $grid.children('[data-ll-wordset-load-more-placeholder="true"]').remove();
        }
    }

    function clearLazyCardsPlaceholders() {
        lazyCardsPlaceholderCount = 0;
        lazyCardsPlaceholderShellOffset = -1;
        removeLazyCardsLoadMorePlaceholders();
        if ($lazyCardsPlaceholders.length) {
            $lazyCardsPlaceholders
                .empty()
                .prop('hidden', true)
                .removeAttr('data-placeholder-count');
        }
    }

    function renderLazyCardsPlaceholdersInMainGrid(count) {
        if (!$grid.length) {
            return;
        }

        const markup = buildLazyCardsPlaceholderMarkup(count);
        if (!markup) {
            return;
        }

        const parsedNodes = $.parseHTML(String(markup), document, true) || [];
        if (!parsedNodes.length) {
            return;
        }

        const fragment = document.createDocumentFragment();
        parsedNodes.forEach(function (node) {
            if (node && node.nodeType === 1) {
                fragment.appendChild(node);
            }
        });
        if (fragment.childNodes.length) {
            $grid[0].appendChild(fragment);
        }
    }

    function syncLazyCardsPlaceholders(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const hasError = !!opts.error;
        const searchActive = isMainCategorySearchActive() || !!(curriculum && curriculum.isScoped());
        const inlineSortedPlaceholders = shouldUseInlineSortedMainCategoryPlaceholders();
        const hasMore = hasPendingLazyCards();

        if (!hasMore || hasError || searchActive || inlineSortedPlaceholders) {
            clearLazyCardsPlaceholders();
            return;
        }

        const remaining = Math.max(0, lazyCardsTotalCount - lazyCardsLoadedCount);
        const nextCount = Math.max(1, Math.min(remaining, getLazyCardsPlaceholderColumnCount()));
        const shellOffset = getLazyCardShellOffset();
        const renderedCount = $grid.length
            ? $grid.children('[data-ll-wordset-load-more-placeholder="true"]').length
            : 0;
        if (nextCount !== lazyCardsPlaceholderCount || shellOffset !== lazyCardsPlaceholderShellOffset || renderedCount !== nextCount) {
            removeLazyCardsLoadMorePlaceholders();
            renderLazyCardsPlaceholdersInMainGrid(nextCount);
            lazyCardsPlaceholderCount = nextCount;
            lazyCardsPlaceholderShellOffset = shellOffset;
        }

        if ($lazyCardsPlaceholders.length) {
            $lazyCardsPlaceholders
                .empty()
                .prop('hidden', true)
                .attr('data-placeholder-count', String(nextCount));
        }
    }

    function stopLazyCardsAutoLoadPolling() {
        if (!lazyCardsAutoLoadPollTimer) {
            return;
        }
        window.clearInterval(lazyCardsAutoLoadPollTimer);
        lazyCardsAutoLoadPollTimer = 0;
    }

    function startLazyCardsAutoLoadPolling() {
        if (lazyCardsAutoLoadPollTimer || !lazyCardsEnabled || !hasPendingLazyCards()) {
            return;
        }
        if (typeof window.IntersectionObserver === 'function' && $lazyCardsSentinel.length) {
            return;
        }
        lazyCardsAutoLoadPollTimer = window.setInterval(function () {
            scheduleLazyCardsAutoLoadCheck();
        }, 700);
    }

    function syncLazyCardsUi(options) {
        if (!$lazyCardsRoot.length) {
            return;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const isLoading = !!opts.loading;
        const hasError = !!opts.error;
        const hasMore = hasPendingLazyCards();
        const searchActive = isMainCategorySearchActive() || !!(curriculum && curriculum.isScoped());
        const inlineSortedPlaceholders = shouldUseInlineSortedMainCategoryPlaceholders();

        $lazyCardsRoot.toggleClass('has-inline-sort-placeholders', inlineSortedPlaceholders);

        if (!hasMore) {
            $lazyCardsRoot.prop('hidden', true).removeClass('is-loading is-error');
            if (lazyCardsObserver && typeof lazyCardsObserver.disconnect === 'function') {
                lazyCardsObserver.disconnect();
            }
            $(window).off('.llWordsetLazyCards');
            cancelLazyCardsAutoLoadCheck();
            stopLazyCardsAutoLoadPolling();
            setLazyCardsStatus('');
            syncLazyCardsPlaceholders({ error: hasError });
            return;
        }

        if (searchActive) {
            $lazyCardsRoot.prop('hidden', true)
                .toggleClass('is-loading', isLoading)
                .toggleClass('is-error', hasError);
            cancelLazyCardsAutoLoadCheck();
            stopLazyCardsAutoLoadPolling();
            setLazyCardsStatus('');
            syncLazyCardsPlaceholders({ error: hasError });
            return;
        }

        $lazyCardsRoot.prop('hidden', false)
            .toggleClass('is-loading', isLoading)
            .toggleClass('is-error', hasError);
        syncLazyCardsPlaceholders({ error: hasError });

        if (hasError) {
            stopLazyCardsAutoLoadPolling();
        } else {
            startLazyCardsAutoLoadPolling();
        }

        if ($lazyCardsButton.length) {
            $lazyCardsButton
                .prop('hidden', !hasError)
                .prop('disabled', isLoading)
                .attr('aria-disabled', isLoading ? 'true' : 'false')
                .text(isLoading ? (i18n.loadingMoreCards || '') : (i18n.loadMoreCards || ''));
        }

        if (hasError) {
            setLazyCardsStatus(i18n.loadMoreCardsError || '');
        } else if (isLoading) {
            setLazyCardsStatus(i18n.loadingMoreCards || '');
        } else {
            setLazyCardsStatus('');
        }
    }

    function syncLazyCardsCheckboxState($scope) {
        const $container = ($scope && $scope.length) ? $scope : $grid;
        if (!$container || !$container.length || !selectedCategoryIds.length) {
            return;
        }

        const selectedLookup = {};
        uniqueIntList(selectedCategoryIds || []).forEach(function (id) {
            selectedLookup[id] = true;
        });

        $container.find('[data-ll-wordset-select]').each(function () {
            const id = parseInt($(this).val(), 10) || 0;
            if (!id || !selectedLookup[id]) {
                return;
            }
            $(this).prop('checked', true);
        });
    }

    function appendLazyCardsMarkup(html) {
        if (!$grid.length || !html) {
            return;
        }

        const focus = document.activeElement;
        const focusedCard = curriculum && focus && $grid[0].contains(focus) && focus.closest('.ll-wordset-card');
        clearLazyCardsPlaceholders();

        const parsedNodes = $.parseHTML(String(html), document, true) || [];
        if (!parsedNodes.length) {
            return;
        }

        let $inserted = $();
        $(parsedNodes).each(function () {
            if (!this || this.nodeType !== 1) {
                return;
            }

            const $node = $(this);
            const categoryId = parseInt($node.attr('data-cat-id'), 10) || 0;
            if (!categoryId) {
                $grid.append($node);
                $inserted = $inserted.add($node);
                return;
            }

            const $mounted = insertCategoryCardIntoGrid($node, categoryId);
            if ($mounted.length) {
                $inserted = $inserted.add($mounted);
            }
        });
        finalizeInsertedMainGridCards($inserted);

        if ((curriculum && curriculum.isScoped()) || String(mainCategorySearchQuery || '').trim() !== '') {
            renderMainCategorySearch();
            if (focusedCard && document.activeElement === document.body) {
                const replacement = focusedCard.dataset.catId ? getWordsetCardByCategoryId(focusedCard.dataset.catId)[0] :
                    getContentLessonCardById(focusedCard.dataset.lessonId)[0];
                if (replacement && !replacement.hidden) {
                    const selector = focus.matches('[data-ll-wordset-select]') ? '[data-ll-wordset-select]' : 'a.ll-wordset-card__heading, a[href]';
                    const target = focus.isConnected ? focus : replacement.querySelector(selector);
                    if (target) target.focus({preventScroll:true});
                }
            }
            scheduleLazyCardsAutoLoadCheck();
            return;
        }

        scheduleLazyCardsAutoLoadCheck();
    }

    function getInlineSortedMainCategoryWarmSlotCount() {
        if (!shouldUseInlineSortedMainCategoryPlaceholders()) {
            return 0;
        }

        const visibleCategoryCount = categories.reduce(function (count, category) {
            const categoryId = parseInt(category && category.id, 10) || 0;
            if (!categoryId || isCategoryHidden(categoryId)) {
                return count;
            }
            return count + 1;
        }, 0);
        if (!visibleCategoryCount) {
            return 0;
        }

        const columnCount = Math.max(1, getLazyCardsPlaceholderColumnCount());
        return Math.min(visibleCategoryCount, Math.max(1, columnCount * INLINE_SORT_WARM_ROWS));
    }

    function getInlineSortedMainCategoryScrollBatchCount() {
        if (!shouldUseInlineSortedMainCategoryPlaceholders()) {
            return 0;
        }

        return Math.max(1, getLazyCardsPlaceholderColumnCount() * INLINE_SORT_SCROLL_ROWS);
    }

    function getInlineSortedMainCategoryPlaceholderElements() {
        if (!$grid.length) {
            return [];
        }

        return $grid.children('.ll-wordset-card[data-ll-wordset-inline-placeholder="true"]').toArray().filter(function (node) {
            if (!node || node.hidden) {
                return false;
            }
            if (node.classList && node.classList.contains('is-search-filtered-out')) {
                return false;
            }
            if (window.getComputedStyle && typeof window.getComputedStyle === 'function') {
                const computed = window.getComputedStyle(node);
                if (computed && (computed.display === 'none' || computed.visibility === 'hidden')) {
                    return false;
                }
            }

            return true;
        });
    }

    function getVisibleInlineSortedMainCategoryPlaceholderElements() {
        return getInlineSortedMainCategoryPlaceholderElements().filter(function (node) {
            if (!node || !node.getBoundingClientRect) {
                return false;
            }
            const rect = node.getBoundingClientRect();
            return !!rect && rect.width > 0 && rect.height > 0;
        });
    }

    function isInlineSortedPlaceholderNearViewport() {
        const placeholders = getVisibleInlineSortedMainCategoryPlaceholderElements();
        if (!placeholders.length) {
            return false;
        }

        const rect = placeholders[0].getBoundingClientRect();
        if (!rect) {
            return false;
        }

        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        return rect.top <= (viewportHeight + INLINE_SORT_AUTOLOAD_VIEWPORT_OFFSET_PX);
    }

    function materializeInlineSortedMainCategoryCards(options) {
        if (!$grid.length) {
            return 0;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const slotCount = Math.max(0, parseInt(opts.count, 10) || getInlineSortedMainCategoryWarmSlotCount());
        if (!slotCount) {
            return 0;
        }

        const placeholderElements = getInlineSortedMainCategoryPlaceholderElements();
        if (!placeholderElements.length) {
            return 0;
        }

        const targetCategoryIds = placeholderElements.slice(0, slotCount).map(function (node) {
            return parseInt(node && node.getAttribute && node.getAttribute('data-cat-id'), 10) || 0;
        }).filter(function (categoryId) {
            return !!categoryId;
        });
        if (!targetCategoryIds.length) {
            return 0;
        }

        const categoryLookup = {};
        categories.forEach(function (category) {
            const categoryId = parseInt(category && category.id, 10) || 0;
            if (categoryId) {
                categoryLookup[categoryId] = category;
            }
        });
        const progressLookup = buildCategoryProgressLookupForMainGrid();
        const starredLookup = buildCategoryStarredLookupForMainGrid();
        let $inserted = $();

        targetCategoryIds.forEach(function (categoryId) {
            const category = categoryLookup[categoryId];
            if (!category || isCategoryHidden(categoryId)) {
                return;
            }
            if (!getWordsetCardByCategoryId(categoryId).length) {
                const markup = buildWordsetCategoryCardMarkup(category, {
                    progressLookup: progressLookup,
                    starredLookup: starredLookup
                });
                if (markup) {
                    const parsedNodes = $.parseHTML(String(markup), document, true) || [];
                    const $card = $(parsedNodes).filter('.ll-wordset-card[data-cat-id]').first();
                    if ($card.length) {
                        const $mounted = insertCategoryCardIntoGrid($card, categoryId);
                        if ($mounted.length) {
                            $inserted = $inserted.add($mounted);
                        }
                    }
                }
            }
        });

        finalizeInsertedMainGridCards($inserted);
        return $inserted.length;
    }

    function cancelLazyCardsAutoLoadCheck() {
        if (!lazyCardsAutoLoadRaf) {
            return;
        }
        if (window.cancelAnimationFrame && typeof window.cancelAnimationFrame === 'function') {
            window.cancelAnimationFrame(lazyCardsAutoLoadRaf);
        } else {
            window.clearTimeout(lazyCardsAutoLoadRaf);
        }
        lazyCardsAutoLoadRaf = 0;
    }

    function isLazyCardsSentinelNearViewport() {
        if (!$lazyCardsSentinel.length || !$lazyCardsSentinel[0] || !$lazyCardsSentinel[0].getBoundingClientRect) {
            return false;
        }

        const rect = $lazyCardsSentinel[0].getBoundingClientRect();
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        return rect.top <= (viewportHeight + LAZY_CARDS_AUTOLOAD_VIEWPORT_OFFSET_PX);
    }

    function maybeAutoLoadLazyCards() {
        if ((curriculum && curriculum.isScoped()) || isMainCategorySearchActive() || !lazyCardsEnabled || !hasPendingLazyCards() || lazyCardsRequest || $lazyCardsRoot.hasClass('is-error')) {
            return;
        }

        const inlinePlaceholderNearViewport = (
            inlineSortedPlaceholderScrollMode
            && shouldUseInlineSortedMainCategoryPlaceholders()
            && isInlineSortedPlaceholderNearViewport()
        );
        if (inlinePlaceholderNearViewport) {
            const materializedCount = materializeInlineSortedMainCategoryCards({
                count: getInlineSortedMainCategoryScrollBatchCount()
            });
            if (materializedCount > 0) {
                syncLazyCardsUi({ loading: false });
                scheduleLazyCardsAutoLoadCheck();
                return;
            }
        }

        if (!isLazyCardsSentinelNearViewport()) {
            return;
        }

        loadNextLazyCardsBatch({ count: lazyCardsBatchSize })
            .done(function () {
                scheduleLazyCardsAutoLoadCheck();
            });
    }

    function scheduleLazyCardsAutoLoadCheck() {
        if (!lazyCardsEnabled || !hasPendingLazyCards()) {
            cancelLazyCardsAutoLoadCheck();
            return;
        }
        if (lazyCardsAutoLoadRaf) {
            return;
        }

        const runCheck = function () {
            lazyCardsAutoLoadRaf = 0;
            maybeAutoLoadLazyCards();
        };

        if (window.requestAnimationFrame && typeof window.requestAnimationFrame === 'function') {
            lazyCardsAutoLoadRaf = window.requestAnimationFrame(runCheck);
            return;
        }

        lazyCardsAutoLoadRaf = window.setTimeout(runCheck, 16);
    }

    function requestLazyCardsBatch(count) {
        if (!hasPendingLazyCards()) {
            return $.Deferred().resolve(null).promise();
        }
        if (lazyCardsRequest) {
            return lazyCardsRequest;
        }

        const deferred = $.Deferred();
        const requestedCount = Math.max(1, parseInt(count, 10) || lazyCardsBatchSize);
        lazyCardsRequest = deferred.promise();
        syncLazyCardsUi({ loading: true });

        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'll_tools_wordset_page_lazy_cards',
                page_locale: cfg.sortLocale || '',
                nonce: lazyCardsNonce,
                token: lazyCardsToken,
                wordset_id: lazyCardsWordsetId,
                preview_limit: lazyCardsPreviewLimit,
                offset: lazyCardsLoadedCount,
                count: requestedCount
            }
        }).done(function (response) {
            const payload = (response && response.success && response.data && typeof response.data === 'object')
                ? response.data
                : null;
            if (!payload) {
                syncLazyCardsUi({ loading: false, error: true });
                deferred.reject(response);
                return;
            }

            lazyCardsLoadedCount = Math.max(
                lazyCardsLoadedCount,
                parseInt(payload.loaded, 10) || parseInt(payload.nextOffset, 10) || lazyCardsLoadedCount
            );
            if (!payload.hasMore) {
                lazyCardsLoadedCount = Math.max(lazyCardsLoadedCount, lazyCardsTotalCount);
            }
            appendLazyCardsMarkup(payload.html || '');
            syncLazyCardsUi({ loading: false });
            deferred.resolve(payload);
        }).fail(function (xhr) {
            syncLazyCardsUi({ loading: false, error: true });
            deferred.reject(xhr);
        }).always(function () {
            lazyCardsRequest = null;
        });

        return lazyCardsRequest;
    }

    function loadNextLazyCardsBatch(options) {
        if (curriculum && curriculum.isScoped()) return $.Deferred().resolve(null).promise();
        const opts = (options && typeof options === 'object') ? options : {};
        if (!hasPendingLazyCards()) {
            syncLazyCardsUi({ loading: false });
            return $.Deferred().resolve(null).promise();
        }
        return requestLazyCardsBatch(opts.count || lazyCardsBatchSize);
    }

    function ensureAllMainCardsLoaded(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (!hasPendingLazyCards()) {
            return $.Deferred().resolve(null).promise();
        }
        if (lazyCardsLoadAllPromise) {
            return lazyCardsLoadAllPromise;
        }

        const deferred = $.Deferred();
        const batchCount = Math.max(lazyCardsBatchSize, parseInt(opts.count, 10) || lazyCardsBatchSize);
        lazyCardsLoadAllPromise = deferred.promise();

        const loadRemaining = function () {
            if (!hasPendingLazyCards()) {
                deferred.resolve(null);
                return;
            }

            loadNextLazyCardsBatch({ count: batchCount })
                .done(function () {
                    loadRemaining();
                })
                .fail(function (error) {
                    deferred.reject(error);
                });
        };

        loadRemaining();

        return lazyCardsLoadAllPromise.always(function () {
            lazyCardsLoadAllPromise = null;
        });
    }

    function bindLazyCards() {
        if (!lazyCardsEnabled || !$lazyCardsRoot.length) {
            syncLazyCardsUi({ loading: false });
            return;
        }

        syncLazyCardsUi({ loading: false });

        if ($lazyCardsButton.length) {
            $lazyCardsButton.on('click', function (event) {
                event.preventDefault();
                loadNextLazyCardsBatch();
            });
        }

        $(window)
            .off('.llWordsetLazyCards')
            .on('scroll.llWordsetLazyCards resize.llWordsetLazyCards orientationchange.llWordsetLazyCards load.llWordsetLazyCards', function (event) {
                if (event && event.type === 'scroll') {
                    inlineSortedPlaceholderScrollMode = true;
                }
                if (event && event.type !== 'scroll') {
                    syncLazyCardsPlaceholders({ error: $lazyCardsRoot.hasClass('is-error') });
                }
                scheduleLazyCardsAutoLoadCheck();
            });

        if (typeof window.IntersectionObserver === 'function' && $lazyCardsSentinel.length) {
            lazyCardsObserver = new window.IntersectionObserver(function (entries) {
                (Array.isArray(entries) ? entries : []).forEach(function (entry) {
                    if (!entry || !entry.isIntersecting) {
                        return;
                    }
                    loadNextLazyCardsBatch();
                });
            }, {
                root: null,
                rootMargin: '560px 0px',
                threshold: 0
            });

            lazyCardsObserver.observe($lazyCardsSentinel[0]);
        }

        scheduleLazyCardsAutoLoadCheck();
    }

    function renderMainCategorySearch(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (!$grid.length) {
            if (!opts.keepLoading) {
                setMainCategorySearchLoading(false);
            }
            return {
                query: '',
                visibleCount: 0,
                totalMatchingCount: 0,
                pendingMatches: false
            };
        }

        const rawQuery = String(mainCategorySearchQuery || '').trim();
        const query = getMainCategorySearchQueryKey(rawQuery);
        $root.toggleClass('is-category-search-active', !!query);
        const searchRequestPending = query ? requestMainCategorySearchMatches(rawQuery) : false;
        syncMainCategorySearchClearButton();
        const visibleLookup = {};
        const scoped = curriculum && curriculum.isScoped();
        const pageLimit = scoped ? curriculum.pageLimit() : Infinity;
        let totalMatchingCount = 0;
        categories.forEach(function (category) {
            const id = parseInt(category && category.id, 10) || 0;
            if (!id || isCategoryHidden(id)) {
                return;
            }
            const matches = (!curriculum || curriculum.allows('category', id)) && mainCategoryMatchesSearch(category, query);
            visibleLookup[id] = matches && totalMatchingCount < pageLimit;
            if (matches) {
                totalMatchingCount += 1;
            }
        });

        const levelContentIds = scoped ? curriculum.contentIds() : [];
        const pageContentIds = levelContentIds.slice(0, Math.max(0, pageLimit - totalMatchingCount));
        const contentOnPage = new Set(pageContentIds);
        syncAddCategoryCardSearchState(!!query || !!scoped);
        if (!query && !scoped) {
            removeTemporarySearchResultCards();
        }
        reorderMainCategoryGridCards();
        if (!query) {
            materializeInlineSortedMainCategoryCards();
        }
        let searchRenderResult = {
            insertedCount: 0,
            pendingMatches: false
        };
        if (query) {
            searchRenderResult = ensureSearchMatchCardsRendered(visibleLookup, query) || searchRenderResult;
            syncSearchWordMatchCards(query, visibleLookup);
            reorderMainCategorySearchResults(query, visibleLookup);
        } else {
            if (scoped) ensureSearchMatchCardsRendered(visibleLookup, '', pageContentIds);
            syncSearchWordMatchCards('', {});
        }
        if (curriculum) curriculum.badges($grid[0]);

        const previousSelectedIds = uniqueIntList(selectedCategoryIds || []);
        selectedCategoryIds = curriculum?.selectedLevelCategories() ?? previousSelectedIds.filter(function (id) {
            return (scoped ? curriculum.allows('category', id) : !!visibleLookup[id]) && categoryIdIsLaunchable(id);
        });
        const selectedLookup = {};
        selectedCategoryIds.forEach(function (id) {
            selectedLookup[id] = true;
        });

        let visibleCount = 0;
        $root.find('.ll-wordset-card[data-cat-id]').each(function () {
            const $card = $(this);
            const categoryId = parseInt($card.attr('data-cat-id'), 10) || 0;
            const isVisible = !!visibleLookup[categoryId];
            $card
                .prop('hidden', !isVisible)
                .toggleClass('is-search-filtered-out', !isVisible)
                .attr('aria-hidden', isVisible ? 'false' : 'true');

            if (!isVisible) {
                const $checkbox = $card.find('[data-ll-wordset-select]').first();
                if ($checkbox.length && $checkbox.prop('checked')) {
                    $checkbox.prop('checked', false);
                }
                return;
            }
            const $checkbox = $card.find('[data-ll-wordset-select]').first();
            if ($checkbox.length) {
                $checkbox.prop('checked', !!selectedLookup[categoryId]);
            }
            visibleCount += 1;
        });

        $root.find('.ll-wordset-card[data-ll-wordset-card-type="content"]').each(function () {
            const $card = $(this);
            const shouldShow = scoped ? contentOnPage.has(Number($card.attr('data-lesson-id'))) : (!query || contentLessonCardMatchesSearch($card, query));
            $card
                .prop('hidden', !shouldShow)
                .toggleClass('is-search-filtered-out', !shouldShow)
                .attr('aria-hidden', shouldShow ? 'false' : 'true');
            if (shouldShow) {
                visibleCount += 1;
            }
        });

        $root.find('.ll-wordset-card[data-ll-wordset-card-type="add-category"]').each(function () {
            const $card = $(this);
            const shouldShow = !query && !scoped;
            $card
                .prop('hidden', !shouldShow)
                .toggleClass('is-search-filtered-out', !shouldShow)
                .attr('aria-hidden', shouldShow ? 'false' : 'true');
        });

        if (curriculum) curriculum.updateMore(totalMatchingCount + levelContentIds.length, visibleCount);
        const searchHasError = syncMainCategorySearchError(query);
        const pendingMatches = !!(searchRenderResult && searchRenderResult.pendingMatches) || searchRequestPending;

        if (selectedCategoryIds.length !== previousSelectedIds.length) {
            renderSelectionBar();
        } else {
            syncSelectAllButton();
            scheduleSelectAllAlignment();
        }

        const shouldShowEmpty = !!query && visibleCount === 0 && !pendingMatches && !searchHasError;
        if ($mainCategorySearchEmpty.length) {
            $mainCategorySearchEmpty.prop('hidden', !shouldShowEmpty);
        }
        $root.toggleClass('is-category-search-empty', shouldShowEmpty);

        if (!opts.keepLoading && !searchRequestPending) {
            setMainCategorySearchLoading(false);
        }
        syncLazyCardsUi({
            loading: !!lazyCardsRequest,
            error: $lazyCardsRoot.hasClass('is-error')
        });

        return {
            query: query,
            visibleCount: visibleCount,
            totalMatchingCount: totalMatchingCount,
            pendingMatches: pendingMatches,
            searchRequestPending: searchRequestPending
        };
    }

    function scheduleMainCategorySearchRender(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const shouldShowLoading = !!opts.showLoading;
        const token = ++mainCategorySearchRenderToken;
        clearTimeout(mainCategorySearchRenderTimer);
        clearTimeout(mainCategorySearchLoadingTimer);

        if (shouldShowLoading) {
            // The filter transition is brief; async index warming must leave provisional matches usable.
            $root.addClass('is-category-search-filtering');
            setMainCategorySearchLoading(true, { showSpinner: false });
            mainCategorySearchLoadingTimer = setTimeout(function () {
                if (token !== mainCategorySearchRenderToken) { return; }
                setMainCategorySearchLoading(true, { showSpinner: true });
            }, 80);
        } else {
            $root.removeClass('is-category-search-filtering');
            setMainCategorySearchLoading(false);
        }

        mainCategorySearchRenderTimer = setTimeout(function () {
            if (token !== mainCategorySearchRenderToken) { return; }
            const result = renderMainCategorySearch({ keepLoading: shouldShowLoading });
            $root.removeClass('is-category-search-filtering');
            clearTimeout(mainCategorySearchLoadingTimer);
            mainCategorySearchLoadingTimer = null;
            if (!result || !result.searchRequestPending) {
                setMainCategorySearchLoading(false);
            }
        }, shouldShowLoading ? 95 : 0);
    }

    function setSummaryMetricsLoadingState(isLoading) {
        summaryMetricsLoading = !!isLoading;

        if ($progressMiniChip.length) {
            $progressMiniChip
                .toggleClass('is-loading', summaryMetricsLoading)
                .attr('aria-busy', summaryMetricsLoading ? 'true' : 'false');
        }

        syncProgressSummaryLoadingState();
        syncSelectAllButton();
        syncMainCategorySortUi();
    }

    function syncSelectAllButton() {
        if (!$selectAllButton.length) { return; }
        if (!selectedCategoryIds.length) {
            $selectAllButton.prop('hidden', true);
            return;
        }
        const levelScope = curriculum?.levelBulkSelection();
        const allIds = levelScope ? [] : getSelectableCategoryIdsFromUI();
        const count = levelScope ? levelScope.count : allIds.length;
        const selectedLookup = new Set(selectedCategoryIds);
        const allSelected = levelScope ? levelScope.allSelected : allIds.every(id => selectedLookup.has(id));
        const summaryLoading = !levelScope && !!summaryMetricsLoading;
        $selectAllButton
            .prop('hidden', count === 0)
            .toggleClass('is-loading', summaryLoading)
            .prop('disabled', summaryLoading)
            .attr('aria-disabled', summaryLoading ? 'true' : 'false')
            .attr('aria-busy', summaryLoading ? 'true' : null)
            .attr('aria-pressed', allSelected ? 'true' : 'false')
            .text(allSelected ? (i18n.deselectAll || '') : (i18n.selectAll || ''));
    }

    function getVisibleCategoryCardRects() {
        const cards = [];
        $root.find('.ll-wordset-card[data-cat-id]').each(function () {
            const card = this;
            if (!card || !card.getBoundingClientRect) { return; }
            const style = window.getComputedStyle ? window.getComputedStyle(card) : null;
            if (style && style.display === 'none') { return; }
            const rect = card.getBoundingClientRect();
            if (!rect || rect.width <= 0) { return; }
            cards.push(rect);
        });
        return cards;
    }

    function syncSingleCategoryLayoutState(cardRects) {
        const cards = Array.isArray(cardRects) ? cardRects : getVisibleCategoryCardRects();
        const count = cards.length;
        $root
            .toggleClass('ll-wordset-page--single-category', count === 1)
            .attr('data-ll-visible-category-count', String(count));
        return cards;
    }

    function syncSelectAllAlignment() {
        if (!$grid.length) {
            $root.removeClass('ll-wordset-page--single-category').attr('data-ll-visible-category-count', '0');
            $root.css('--ll-wordset-grid-right-offset', '0px');
            return;
        }

        const gridEl = $grid.get(0);
        if (!gridEl || !gridEl.getBoundingClientRect) {
            $root.removeClass('ll-wordset-page--single-category').attr('data-ll-visible-category-count', '0');
            $root.css('--ll-wordset-grid-right-offset', '0px');
            return;
        }

        const visibleCardRects = syncSingleCategoryLayoutState();
        if (visibleCardRects.length <= 1) {
            $root.css('--ll-wordset-grid-right-offset', '0px');
            return;
        }

        let maxRight = null;
        visibleCardRects.forEach(function (rect) {
            maxRight = (maxRight === null) ? rect.right : Math.max(maxRight, rect.right);
        });

        if (maxRight === null) {
            $root.css('--ll-wordset-grid-right-offset', '0px');
            return;
        }

        const gridRect = gridEl.getBoundingClientRect();
        const offset = Math.max(0, Math.round(gridRect.right - maxRight));
        $root.css('--ll-wordset-grid-right-offset', String(offset) + 'px');
    }

    function scheduleSelectAllAlignment() {
        if (!hasInitialSelectAllAlignment) {
            // Run the first alignment sync immediately so the tool row offset is set before paint.
            hasInitialSelectAllAlignment = true;
            syncSelectAllAlignment();
            return;
        }
        if (selectAllAlignmentTimer) {
            clearTimeout(selectAllAlignmentTimer);
        }
        selectAllAlignmentTimer = setTimeout(function () {
            syncSelectAllAlignment();
        }, 0);
    }

    function syncPrimaryActionState() {
        const active = hasActiveCategorySelection();
        if ($topModeButtons.length) {
            $topModeButtons.each(function () {
                $(this)
                    .prop('disabled', active)
                    .attr('aria-disabled', active ? 'true' : 'false')
                    .toggleClass('is-disabled', active);
            });
        }
        if ($nextCard.length) {
            if (active) {
                $nextCard.addClass('is-disabled').attr('aria-disabled', 'true').prop('disabled', true);
            } else {
                $nextCard.prop('disabled', false);
                const next = resolvePreferredNextActivity();
                const hasNext = !!(next && next.mode);
                $nextCard.toggleClass('is-disabled', !hasNext).attr('aria-disabled', hasNext ? 'false' : 'true');
            }
        }
    }

    function syncGlobalPrefs() {
        window.llToolsStudyPrefs = window.llToolsStudyPrefs || {};
        window.llToolsStudyPrefs.starMode = state.star_mode;
        window.llToolsStudyPrefs.star_mode = state.star_mode;
        window.llToolsStudyPrefs.fastTransitions = !!state.fast_transitions;
        window.llToolsStudyPrefs.fast_transitions = !!state.fast_transitions;
        window.llToolsStudyPrefs.starredWordIds = uniqueIntList(state.starred_word_ids || []);
        window.llToolsStudyPrefs.starred_word_ids = uniqueIntList(state.starred_word_ids || []);

        if (!window.llToolsFlashcardsData || typeof window.llToolsFlashcardsData !== 'object') {
            if (window.llToolsStudyData && window.llToolsStudyData.payload && window.llToolsStudyData.payload.state) {
                window.llToolsStudyData.payload.state.wordset_id = wordsetId;
                window.llToolsStudyData.payload.state.category_ids = uniqueIntList(state.category_ids || []);
                window.llToolsStudyData.payload.state.starred_word_ids = uniqueIntList(state.starred_word_ids || []);
                window.llToolsStudyData.payload.state.star_mode = state.star_mode;
                window.llToolsStudyData.payload.state.fast_transitions = !!state.fast_transitions;
            }
            return;
        }
        window.llToolsFlashcardsData.starMode = state.star_mode;
        window.llToolsFlashcardsData.star_mode = state.star_mode;
        window.llToolsFlashcardsData.fastTransitions = !!state.fast_transitions;
        window.llToolsFlashcardsData.fast_transitions = !!state.fast_transitions;
        window.llToolsFlashcardsData.starredWordIds = window.llToolsStudyPrefs.starredWordIds;
        window.llToolsFlashcardsData.starred_word_ids = window.llToolsStudyPrefs.starred_word_ids;

        const userStudy = window.llToolsFlashcardsData.userStudyState || {};
        userStudy.wordset_id = wordsetId;
        userStudy.category_ids = uniqueIntList(state.category_ids || []);
        userStudy.starred_word_ids = uniqueIntList(state.starred_word_ids || []);
        userStudy.star_mode = state.star_mode;
        userStudy.fast_transitions = !!state.fast_transitions;
        window.llToolsFlashcardsData.userStudyState = userStudy;

        if (window.llToolsStudyData && window.llToolsStudyData.payload && window.llToolsStudyData.payload.state) {
            window.llToolsStudyData.payload.state.wordset_id = wordsetId;
            window.llToolsStudyData.payload.state.category_ids = uniqueIntList(state.category_ids || []);
            window.llToolsStudyData.payload.state.starred_word_ids = uniqueIntList(state.starred_word_ids || []);
            window.llToolsStudyData.payload.state.star_mode = state.star_mode;
            window.llToolsStudyData.payload.state.fast_transitions = !!state.fast_transitions;
        }
    }

    function applyExternalStarChange(detail) {
        const info = (detail && typeof detail === 'object') ? detail : {};
        const wordId = parseInt(info.wordId || info.word_id, 10) || 0;
        if (!wordId) {
            return false;
        }

        const starred = !!info.starred;
        const nextStarredIds = uniqueIntList(state.starred_word_ids || []);
        const existingIndex = nextStarredIds.indexOf(wordId);
        if (starred && existingIndex === -1) {
            nextStarredIds.push(wordId);
        } else if (!starred && existingIndex !== -1) {
            nextStarredIds.splice(existingIndex, 1);
        } else {
            syncGlobalPrefs();
            return false;
        }

        state.starred_word_ids = uniqueIntList(nextStarredIds);
        syncGlobalPrefs();

        if (view === 'main') {
            renderSelectionBar();
            renderNextCard();
        } else if (view === 'progress') {
            applyProgressWordStarVisualUpdate(wordId, starred, starred ? 1 : -1);
        }

        return true;
    }

    // A lock refusal means the server has not performed this mutation. Retry
    // only that explicit response; replaying a lost response could duplicate
    // an action. Serialize this page's settings writes to preserve click order.
    function postStudyMutation(payload) {
        const deferred = $.Deferred();
        studyMutationQueue.push({ payload: payload, deferred: deferred, attempts: 0 });
        runNextStudyMutation();
        return deferred.promise();
    }

    function runNextStudyMutation() {
        if (studyMutationRunning || !studyMutationQueue.length) { return; }
        studyMutationRunning = true;
        const job = studyMutationQueue[0];
        const finish = function (success, args) {
            studyMutationQueue.shift();
            if (success) {
                job.deferred.resolve.apply(job.deferred, args);
            } else {
                job.deferred.reject.apply(job.deferred, args);
            }
            studyMutationRunning = false;
            runNextStudyMutation();
        };
        const send = function () {
            job.attempts += 1;
            $.ajax({ url: ajaxUrl, type: 'POST', data: job.payload, timeout: 30000 })
                .done(function (res) {
                    finish(!!(res && res.success), [res]);
                })
                .fail(function (xhr, status, error) {
                    const delay = window.llToolsStudyMutationRetryDelay?.(xhr, job.attempts);
                    if (delay) {
                        window.setTimeout(send, delay);
                        return;
                    }
                    finish(false, [xhr, status, error]);
                });
        };
        send();
    }

    function setStateSaveStatus(status) {
        clearTimeout(stateSaveStatusTimer);
        let $status = $root.find('[data-ll-wordset-state-save-status]').first();
        if (!$status.length) {
            $status = $('<div>', {
                class: 'll-wordset-study-save-status',
                'data-ll-wordset-state-save-status': '1',
                role: 'status',
                'aria-live': 'polite'
            });
            $('<span>', { class: 'll-wordset-study-save-status__message' }).appendTo($status);
            $('<button>', {
                type: 'button',
                class: 'll-study-btn tiny ll-wordset-study-save-status__retry',
                'data-ll-wordset-state-save-retry': '1',
                text: i18n.saveRetry || 'Retry'
            }).appendTo($status);
            const $settingsCard = $root.find('[data-ll-wordset-transition]').first().closest('.ll-wordset-settings-card');
            if ($settingsCard.length) { $settingsCard.append($status); }
            else { $status.addClass('ll-wordset-study-save-status--page').prependTo($root.first()); }
        }
        const messages = {
            saving: i18n.saveSaving || 'Saving...',
            saved: i18n.saveSaved || 'Saved',
            error: i18n.saveError || 'Unable to save right now.'
        };
        $status.attr('data-state', status).removeAttr('hidden');
        $status.find('.ll-wordset-study-save-status__message').text(messages[status] || '');
        $status.find('[data-ll-wordset-state-save-retry]').prop('hidden', status !== 'error');
        if (status === 'saved') {
            stateSaveStatusTimer = setTimeout(function () {
                if (!stateSaveDirty) { $status.attr('hidden', 'hidden'); }
            }, 1600);
        }
    }

    function saveStateDebounced(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (!isLoggedIn || !ajaxUrl || !nonce) { return; }

        // Fence responses as soon as the draft changes, including the debounce
        // interval before a newer snapshot has been submitted.
        stateSaveDraftRevision += 1;
        stateSaveDirty = true;
        setStateSaveStatus('saving');
        if (stateSaveInFlightRequest) { stateSaveQueued = true; }

        const runStateSave = function () {
            clearTimeout(saveStateTimer);
            saveStateTimer = null;
            stateSaveQueued = true;
            if (stateSaveInFlightRequest) {
                return;
            }

            stateSaveQueued = false;
            const requestToken = ++stateSaveRequestToken;
            const draftRevision = stateSaveDraftRevision;
            stateSaveLatestToken = requestToken;
            stateSaveInFlightRequest = postStudyMutation({
                action: 'll_user_study_save',
                nonce: nonce,
                wordset_id: wordsetId,
                category_ids: uniqueIntList(state.category_ids || []),
                star_mode: normalizeStarMode(state.star_mode),
                fast_transitions: state.fast_transitions ? 1 : 0
            }).done(function (res) {
                // Ignore stale responses when a newer save is queued or has already run.
                if (stateSaveQueued || requestToken !== stateSaveLatestToken || draftRevision !== stateSaveDraftRevision) {
                    return;
                }
                if (res && res.success && res.data && res.data.state) {
                    // A transition or category save can finish after a separate star tap.
                    state = normalizeState(Object.assign({}, state, res.data.state, { starred_word_ids: state.starred_word_ids }));
                    if (Object.prototype.hasOwnProperty.call(res.data, 'next_activity') || Object.prototype.hasOwnProperty.call(res.data, 'recommendation_queue')) {
                        applyRecommendationPayload(res.data);
                    }
                    syncSettingsButtons();
                    syncGlobalPrefs();
                    renderProgressAnalytics();
                    scheduleProgressAnalyticsRefresh(180, { silent: true });
                    stateSaveDirty = false;
                    setStateSaveStatus('saved');
                } else {
                    setStateSaveStatus('error');
                }
            }).fail(function () {
                // Keep the latest local choices. A lost response may already
                // have committed; only an explicit Retry submits them again.
                if (!stateSaveQueued && draftRevision === stateSaveDraftRevision) {
                    setStateSaveStatus('error');
                }
            }).always(function () {
                stateSaveInFlightRequest = null;
                if (stateSaveQueued) {
                    runStateSave();
                }
            });
        };

        clearTimeout(saveStateTimer);
        if (opts.immediate) {
            runStateSave();
            return;
        }
        saveStateTimer = setTimeout(runStateSave, 250);
    }

    $root.on('click', '[data-ll-wordset-state-save-retry]', function (event) {
        event.preventDefault();
        saveStateDebounced({ immediate: true });
    });
    $(window).on('beforeunload.llWordsetStateSave', function (event) {
        if (!stateSaveDirty) { return; }
        event.preventDefault();
        if (event.originalEvent) { event.originalEvent.returnValue = ''; }
        return '';
    });

    function isLatestGoalsSaveRequest(token) {
        const requestToken = parseInt(token, 10) || 0;
        return requestToken > 0 && requestToken === goalsSaveRequestToken;
    }

    function saveGoalsNow() {
        if (!isLoggedIn || !ajaxUrl || !nonce) {
            const rejected = $.Deferred().reject().promise();
            rejected.llToolsRequestToken = 0;
            return rejected;
        }

        const requestToken = ++goalsSaveRequestToken;
        const settings = Object.assign({}, goals);
        delete settings.ignored_category_ids;
        const request = postStudyMutation({
            action: 'll_user_study_save_goals',
            nonce: nonce,
            wordset_id: wordsetId,
            category_ids: getVisibleCategoryIds(),
            keep_hidden_categories: 1,
            goals: JSON.stringify(settings)
        }).done(function (res) {
            if (!isLatestGoalsSaveRequest(requestToken)) {
                return;
            }
            if (res && res.success && res.data) {
                if (res.data.goals && typeof res.data.goals === 'object') {
                    goals = normalizeGoals(Object.assign({}, goals, res.data.goals));
                    renderHiddenCount();
                }
                applyRecommendationPayload(res.data);
                syncSettingsButtons();
            }
        });
        request.llToolsRequestToken = requestToken;
        return request;
    }

    function getMiniCountElements() {
        return {
            mastered: $miniMastered,
            studied: $miniStudied,
            new: $miniNew,
            starred: $miniStarred,
            hard: $miniHard
        };
    }

    function getRenderedMiniCountValues() {
        const elements = getMiniCountElements();
        const fallback = normalizeSummaryCounts(summaryCounts || {});
        const current = {};

        SUMMARY_COUNT_KEYS.forEach(function (key) {
            const $target = elements[key];
            if (!$target || !$target.length) {
                current[key] = fallback[key];
                return;
            }

            const rawText = String($target.text() || '').trim();
            const parsed = parseInt(rawText.replace(/[^\d-]/g, ''), 10);
            if (!Number.isFinite(parsed)) {
                current[key] = fallback[key];
                return;
            }
            current[key] = Math.max(0, parsed);
        });

        return normalizeSummaryCounts(current);
    }

    function clearMiniCountAnimationState() {
        if (typeof progressMiniCountPendingComplete === 'function') {
            const pendingComplete = progressMiniCountPendingComplete;
            progressMiniCountPendingComplete = null;
            try {
                pendingComplete();
            } catch (_) { /* no-op */ }
        }
        if (progressMiniCountRaf) {
            const cancelFrame = window.cancelAnimationFrame || window.clearTimeout;
            cancelFrame(progressMiniCountRaf);
            progressMiniCountRaf = 0;
        }
        if (progressMiniCountCleanupTimer) {
            window.clearTimeout(progressMiniCountCleanupTimer);
            progressMiniCountCleanupTimer = null;
        }
        if (progressMiniBurstCleanupTimer) {
            window.clearTimeout(progressMiniBurstCleanupTimer);
            progressMiniBurstCleanupTimer = null;
        }
    }

    function clearMiniProgressBurstParticles() {
        if (!$progressMiniChip.length) { return; }
        $progressMiniChip.find('.ll-wordset-progress-burst-dot').remove();
    }

    function clearProgressMiniStickyTimers() {
        if (progressMiniStickyRaf) {
            const cancelFrame = window.cancelAnimationFrame || window.clearTimeout;
            cancelFrame(progressMiniStickyRaf);
            progressMiniStickyRaf = 0;
        }
        if (progressMiniStickyHoldTimer) {
            window.clearTimeout(progressMiniStickyHoldTimer);
            progressMiniStickyHoldTimer = 0;
        }
        if (progressMiniStickyReleaseTimer) {
            window.clearTimeout(progressMiniStickyReleaseTimer);
            progressMiniStickyReleaseTimer = 0;
        }
        if (typeof progressMiniStickyReleaseFinalize === 'function') {
            const finalize = progressMiniStickyReleaseFinalize;
            progressMiniStickyReleaseFinalize = null;
            try {
                finalize();
            } catch (_) { /* no-op */ }
        }
    }

    function getViewportTopOcclusionOffsetPx() {
        const adminBar = document.getElementById('wpadminbar');
        if (!adminBar || typeof adminBar.getBoundingClientRect !== 'function') {
            return 0;
        }
        const style = window.getComputedStyle ? window.getComputedStyle(adminBar) : null;
        if (style && (style.display === 'none' || style.visibility === 'hidden')) {
            return 0;
        }
        const rect = adminBar.getBoundingClientRect();
        if (!rect || rect.height <= 0) {
            return 0;
        }
        if (rect.bottom <= 0) {
            return 0;
        }
        return Math.max(0, rect.bottom);
    }

    function getProgressMiniStickyAdminOffsetPx() {
        return getViewportTopOcclusionOffsetPx();
    }

    function applyProgressTableStickyHeaderOffset() {
        if (!$root.length) {
            return;
        }
        const offsetPx = getViewportTopOcclusionOffsetPx();
        $root.each(function () {
            if (!this || !this.style) {
                return;
            }
            this.style.setProperty('--ll-wordset-progress-sticky-top', offsetPx + 'px');
        });
    }

    function scheduleProgressTableStickyHeaderOffsetUpdate() {
        if (!$root.length || progressTableStickyOffsetRaf) {
            return;
        }
        const raf = window.requestAnimationFrame || function (callback) {
            return window.setTimeout(callback, 16);
        };
        progressTableStickyOffsetRaf = raf(function () {
            progressTableStickyOffsetRaf = 0;
            applyProgressTableStickyHeaderOffset();
        });
    }

    function isRectMeaningfullyVisibleToUser(rect) {
        if (!rect) { return false; }
        const viewportWidth = window.innerWidth || document.documentElement.clientWidth || 0;
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        const topOcclusion = getViewportTopOcclusionOffsetPx();

        const horizontalVisible = rect.right >= 0 && rect.left <= viewportWidth;
        if (!horizontalVisible) {
            return false;
        }

        const visibleTop = Math.max(rect.top, topOcclusion);
        const visibleBottom = Math.min(rect.bottom, viewportHeight);
        const visibleHeight = Math.max(0, visibleBottom - visibleTop);
        if (visibleHeight <= 0) {
            return false;
        }

        const rectHeight = Math.max(1, rect.height || (rect.bottom - rect.top) || 1);
        const minVisibleHeight = Math.min(rectHeight, Math.max(14, rectHeight * 0.55));
        return visibleHeight >= minVisibleHeight;
    }

    function bindProgressMiniPacking() {
        const chip = $progressMiniChip.get(0);
        if (!chip || !chip.classList.contains('ll-wordset-progress-mini--with-due')) { return; }

        // Progress animations briefly move the chip into a floating host.
        const container = chip.parentElement;
        const pills = Array.from(chip.children);
        let frame = 0;

        const horizontalPadding = style => parseFloat(style.paddingLeft) + parseFloat(style.paddingRight);
        const horizontalBorder = style => parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth);
        const pillWidth = function (pill) {
            const style = window.getComputedStyle(pill);
            return parseFloat(style.width) + (style.boxSizing === 'border-box' ? 0 : horizontalPadding(style) + horizontalBorder(style));
        };

        function pack() {
            frame = 0;
            chip.classList.remove('is-compact', 'is-balanced');
            const containerStyle = window.getComputedStyle(container);
            const available = parseFloat(containerStyle.width) - (containerStyle.boxSizing === 'border-box'
                ? horizontalPadding(containerStyle) + horizontalBorder(containerStyle) : 0);
            if (!(available > 0)) { return; }

            const visiblePills = pills.filter(pill => !pill.hidden);
            let chipStyle = window.getComputedStyle(chip);
            let pillWidths = visiblePills.map(pillWidth);
            function widthForColumns(columns) {
                const widths = Array(columns).fill(0);
                pillWidths.forEach(function (width, index) {
                    const column = index % columns;
                    widths[column] = Math.max(widths[column], width);
                });
                return widths.reduce((width, next) => width + next, 0) +
                    (columns - 1) * parseFloat(chipStyle.columnGap) + horizontalPadding(chipStyle) + horizontalBorder(chipStyle);
            }

            if (widthForColumns(visiblePills.length) <= available) { return; }
            chip.classList.add('is-compact');
            chipStyle = window.getComputedStyle(chip);
            pillWidths = visiblePills.map(pillWidth);
            if (widthForColumns(visiblePills.length) <= available) { return; }

            // A second row should start with a group of pills, not a single leftover.
            let columns = Math.ceil(visiblePills.length / 2);
            while (columns > 1 && widthForColumns(columns) > available) { columns--; }
            chip.style.setProperty('--ll-wordset-progress-columns', String(columns));
            chip.classList.add('is-balanced');
        }

        function schedulePack() {
            if (!frame) { frame = window.requestAnimationFrame(pack); }
        }

        if (typeof window.ResizeObserver === 'function') {
            const observer = new window.ResizeObserver(schedulePack);
            observer.observe(container);
            pills.forEach(pill => observer.observe(pill));
        }
        window.addEventListener('resize', schedulePack);
        pack();
    }

    function ensureProgressMiniStickyHost() {
        if (progressMiniStickyHostEl && progressMiniStickyHostEl.parentNode) {
            return progressMiniStickyHostEl;
        }
        const rootEl = ($root && $root.length) ? $root.get(0) : null;
        const mountTarget = (rootEl && rootEl.nodeType === 1) ? rootEl : document.body;
        if (!mountTarget) {
            return null;
        }
        const hostEl = document.createElement('div');
        hostEl.className = 'll-wordset-progress-mini-sticky-host';
        hostEl.setAttribute('aria-hidden', 'true');
        hostEl.setAttribute('inert', '');
        mountTarget.appendChild(hostEl);
        progressMiniStickyHostEl = hostEl;
        return progressMiniStickyHostEl;
    }

    function releaseStickyProgressMiniForMetricsAnimation(session, options) {
        const target = (session && typeof session === 'object') ? session : progressMiniStickySession;
        if (!target || target.released) {
            return;
        }

        target.released = true;
        if (progressMiniStickySession === target) {
            progressMiniStickySession = null;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const immediate = !!opts.immediate || prefersReducedMotion();
        clearProgressMiniStickyTimers();
        let finalized = false;

        const finalize = function () {
            if (finalized) { return; }
            finalized = true;
            if (progressMiniStickyReleaseFinalize === finalize) {
                progressMiniStickyReleaseFinalize = null;
            }
            const chipEl = target.chipEl;
            const placeholderEl = target.placeholderEl;
            const hostEl = target.hostEl;
            let restoreParent = null;
            let restoreBefore = null;

            if (placeholderEl && placeholderEl.parentNode) {
                restoreParent = placeholderEl.parentNode;
                restoreBefore = placeholderEl;
            } else if (target.sourceParent) {
                restoreParent = target.sourceParent;
                restoreBefore = (target.sourceNextSibling && target.sourceNextSibling.parentNode === restoreParent)
                    ? target.sourceNextSibling
                    : null;
            }

            if (chipEl) {
                if (restoreParent && chipEl.parentNode !== restoreParent) {
                    if (restoreBefore && restoreBefore.parentNode === restoreParent) {
                        restoreParent.insertBefore(chipEl, restoreBefore);
                    } else {
                        restoreParent.appendChild(chipEl);
                    }
                }
                chipEl.classList.remove('ll-wordset-progress-mini--sticky-floating');
            }

            if (placeholderEl && placeholderEl.parentNode) {
                placeholderEl.parentNode.removeChild(placeholderEl);
            }

            if (hostEl && hostEl.classList) {
                hostEl.classList.remove('is-active');
                if (!hostEl.childNodes.length) {
                    hostEl.classList.remove('is-mounted');
                }
            }
        };

        if (target.hostEl && target.hostEl.classList) {
            target.hostEl.classList.remove('is-active');
        }

        if (immediate) {
            finalize();
            return;
        }

        progressMiniStickyReleaseFinalize = finalize;
        progressMiniStickyReleaseTimer = window.setTimeout(function () {
            progressMiniStickyReleaseTimer = 0;
            finalize();
        }, 240);
    }

    function scheduleStickyProgressMiniReleaseForMetricsAnimation(session, options) {
        const target = (session && typeof session === 'object') ? session : progressMiniStickySession;
        if (!target || target.released) {
            return;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const immediate = !!opts.immediate || prefersReducedMotion();
        const holdMs = immediate ? 0 : Math.max(0, parseInt(opts.holdMs, 10) || PROGRESS_MINI_STICKY_HOLD_AFTER_ANIMATION_MS);

        if (progressMiniStickyHoldTimer) {
            window.clearTimeout(progressMiniStickyHoldTimer);
            progressMiniStickyHoldTimer = 0;
        }

        if (holdMs <= 0) {
            releaseStickyProgressMiniForMetricsAnimation(target, { immediate: immediate });
            return;
        }

        progressMiniStickyHoldTimer = window.setTimeout(function () {
            progressMiniStickyHoldTimer = 0;
            releaseStickyProgressMiniForMetricsAnimation(target, { immediate: immediate });
        }, holdMs);
    }

    function showStickyProgressMiniForMetricsAnimationIfOffscreen() {
        if (!$progressMiniChip.length) {
            return null;
        }
        const chipEl = $progressMiniChip.get(0);
        if (!chipEl || !chipEl.parentNode || typeof chipEl.getBoundingClientRect !== 'function') {
            return null;
        }

        const rect = chipEl.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0 || isRectMeaningfullyVisibleToUser(rect)) {
            return null;
        }

        if (progressMiniStickySession) {
            releaseStickyProgressMiniForMetricsAnimation(progressMiniStickySession, { immediate: true });
        }

        const hostEl = ensureProgressMiniStickyHost();
        if (!hostEl) {
            return null;
        }

        clearProgressMiniStickyTimers();

        const placeholderEl = document.createElement('span');
        placeholderEl.className = 'll-wordset-progress-mini-sticky-placeholder';
        placeholderEl.setAttribute('aria-hidden', 'true');
        placeholderEl.style.display = 'inline-block';
        placeholderEl.style.width = Math.round(rect.width) + 'px';
        placeholderEl.style.height = Math.round(rect.height) + 'px';

        const sourceParent = chipEl.parentNode;
        const sourceNextSibling = chipEl.nextSibling;
        sourceParent.insertBefore(placeholderEl, chipEl);

        const adminOffsetPx = getProgressMiniStickyAdminOffsetPx();
        const enterTravelPx = adminOffsetPx > 0 ? 10 : 18;
        const enterOffsetY = '-' + enterTravelPx + 'px';

        hostEl.style.setProperty('--ll-wordset-progress-mini-sticky-admin-offset', adminOffsetPx + 'px');
        hostEl.style.setProperty('--ll-wordset-progress-mini-sticky-enter-y', enterOffsetY);
        hostEl.classList.remove('is-active');
        hostEl.classList.add('is-mounted');

        chipEl.classList.add('ll-wordset-progress-mini--sticky-floating');
        hostEl.appendChild(chipEl);

        const session = {
            chipEl: chipEl,
            hostEl: hostEl,
            placeholderEl: placeholderEl,
            sourceParent: sourceParent,
            sourceNextSibling: sourceNextSibling,
            released: false
        };
        progressMiniStickySession = session;

        const raf = window.requestAnimationFrame || function (cb) { return window.setTimeout(cb, 0); };
        progressMiniStickyRaf = raf(function () {
            progressMiniStickyRaf = 0;
            if (progressMiniStickySession !== session || session.released || !session.hostEl) {
                return;
            }
            session.hostEl.classList.add('is-active');
        });

        return session;
    }

    function buildMiniCountAnimationPlan(from, to, celebratePerfect) {
        const start = Math.max(0, parseInt(from, 10) || 0);
        const end = Math.max(0, parseInt(to, 10) || 0);
        const delta = Math.abs(end - start);
        if (!delta) {
            return null;
        }

        let maxVisibleSteps = 12;
        if (delta <= 6) {
            maxVisibleSteps = delta;
        } else if (delta <= 20) {
            maxVisibleSteps = 8;
        } else if (delta <= 80) {
            maxVisibleSteps = 10;
        }

        const stepSize = Math.max(1, Math.ceil(delta / Math.max(1, maxVisibleSteps)));
        const stepCount = Math.max(1, Math.ceil(delta / stepSize));
        const perStepMs = (delta <= 6) ? 190 : ((delta <= 20) ? 145 : 100);
        const maxDuration = celebratePerfect ? 1060 : 920;
        const duration = Math.max(460, Math.min(maxDuration, stepCount * perStepMs));

        return {
            from: start,
            to: end,
            delta: delta,
            stepSize: stepSize,
            stepCount: stepCount,
            direction: end > start ? 1 : -1,
            duration: duration,
            lastStep: 0,
            lastValue: start
        };
    }

    function triggerMiniCountTickPop($target) {
        if (!$target || !$target.length || prefersReducedMotion()) { return; }
        const el = $target.get(0);
        if (!el) { return; }
        $target.removeClass('is-count-tick');
        void el.offsetWidth;
        $target.addClass('is-count-tick');
    }

    function applyMiniCountValues(counts) {
        const normalized = normalizeSummaryCounts(counts || {});
        const elements = getMiniCountElements();
        SUMMARY_COUNT_KEYS.forEach(function (key) {
            const $target = elements[key];
            if ($target && $target.length) {
                $target.text(String(normalized[key]));
            }
        });
    }

    function launchMiniProgressConfetti() {
        if (!$progressMiniChip.length || prefersReducedMotion() || typeof window.confetti !== 'function') {
            return;
        }
        const chipEl = $progressMiniChip.get(0);
        if (!chipEl || typeof chipEl.getBoundingClientRect !== 'function') {
            return;
        }
        const rect = chipEl.getBoundingClientRect();
        const viewportWidth = Math.max(1, window.innerWidth || document.documentElement.clientWidth || 1);
        const viewportHeight = Math.max(1, window.innerHeight || document.documentElement.clientHeight || 1);
        const clamp = function (value, min, max) {
            return Math.min(max, Math.max(min, value));
        };
        const origin = {
            x: clamp((rect.left + (rect.width * 0.5)) / viewportWidth, 0.04, 0.96),
            y: clamp((rect.top + (rect.height * 0.55)) / viewportHeight, 0.04, 0.9)
        };

        try {
            window.confetti({
                particleCount: 34,
                spread: 62,
                startVelocity: 36,
                gravity: 1.05,
                scalar: 0.84,
                ticks: 90,
                zIndex: 1001,
                origin: origin
            });
            window.confetti({
                particleCount: 20,
                angle: 78,
                spread: 48,
                startVelocity: 31,
                gravity: 1.1,
                scalar: 0.68,
                ticks: 84,
                zIndex: 1001,
                origin: { x: Math.max(0.02, origin.x - 0.09), y: origin.y }
            });
            window.confetti({
                particleCount: 20,
                angle: 102,
                spread: 48,
                startVelocity: 31,
                gravity: 1.1,
                scalar: 0.68,
                ticks: 84,
                zIndex: 1001,
                origin: { x: Math.min(0.98, origin.x + 0.09), y: origin.y }
            });
        } catch (_) { /* no-op */ }
    }

    function spawnMiniProgressBurstParticles() {
        if (!$progressMiniChip.length || prefersReducedMotion()) { return; }
        const chipEl = $progressMiniChip.get(0);
        if (!chipEl) { return; }

        clearMiniProgressBurstParticles();

        const count = 14;
        for (let idx = 0; idx < count; idx += 1) {
            const dot = document.createElement('span');
            const angle = ((Math.PI * 2) * (idx / count)) + ((Math.random() - 0.5) * 0.32);
            const distance = 18 + (Math.random() * 24);
            const offsetX = Math.cos(angle) * distance;
            const offsetY = Math.sin(angle) * distance;
            const delay = Math.random() * 0.12;
            const size = 4 + (Math.random() * 4.6);

            dot.className = 'll-wordset-progress-burst-dot';
            dot.style.setProperty('--ll-burst-x', offsetX.toFixed(2) + 'px');
            dot.style.setProperty('--ll-burst-y', offsetY.toFixed(2) + 'px');
            dot.style.setProperty('--ll-burst-delay', delay.toFixed(3) + 's');
            dot.style.setProperty('--ll-burst-size', size.toFixed(2) + 'px');
            chipEl.appendChild(dot);
        }

        if (progressMiniBurstCleanupTimer) {
            window.clearTimeout(progressMiniBurstCleanupTimer);
        }
        progressMiniBurstCleanupTimer = window.setTimeout(function () {
            clearMiniProgressBurstParticles();
            progressMiniBurstCleanupTimer = null;
        }, 1180);
    }

    function animateMiniCountTransition(previousCounts, nextCounts, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const before = normalizeSummaryCounts(previousCounts || {});
        const after = normalizeSummaryCounts(nextCounts || {});
        const shouldAnimate = !!opts.animate && !prefersReducedMotion();
        const celebratePerfect = !!opts.celebratePerfect && !prefersReducedMotion();
        const onComplete = (typeof opts.onComplete === 'function') ? opts.onComplete : null;
        let didSignalComplete = false;
        const signalComplete = function () {
            if (didSignalComplete) { return; }
            didSignalComplete = true;
            if (progressMiniCountPendingComplete === signalComplete) {
                progressMiniCountPendingComplete = null;
            }
            if (!onComplete) { return; }
            try {
                onComplete();
            } catch (_) { /* no-op */ }
        };
        const elements = getMiniCountElements();
        const pills = {};
        SUMMARY_COUNT_KEYS.forEach(function (key) {
            const $target = elements[key];
            pills[key] = ($target && $target.length)
                ? $target.closest('.ll-wordset-progress-pill').first()
                : $();
        });

        clearMiniCountAnimationState();
        progressMiniCountPendingComplete = signalComplete;
        clearMiniProgressBurstParticles();

        if ($progressMiniChip.length) {
            $progressMiniChip.removeClass('is-syncing is-perfect-burst');
        }
        SUMMARY_COUNT_KEYS.forEach(function (key) {
            const $pill = pills[key];
            if ($pill && $pill.length) {
                $pill.removeClass('is-updating is-rising is-falling is-steady');
            }
            const $target = elements[key];
            if ($target && $target.length) {
                $target.removeClass('is-count-tick');
            }
        });

        if (!shouldAnimate) {
            applyMiniCountValues(after);
            if (celebratePerfect && $progressMiniChip.length) {
                if ($progressMiniChip[0]) {
                    void $progressMiniChip[0].offsetWidth;
                }
                $progressMiniChip.addClass('is-perfect-burst');
                spawnMiniProgressBurstParticles();
                launchMiniProgressConfetti();
                progressMiniCountCleanupTimer = window.setTimeout(function () {
                    $progressMiniChip.removeClass('is-perfect-burst');
                    clearMiniProgressBurstParticles();
                    progressMiniCountCleanupTimer = null;
                    signalComplete();
                }, 980);
                return;
            }
            signalComplete();
            return;
        }

        const settleDelay = celebratePerfect ? 980 : 340;
        const token = ++progressMiniCountToken;
        const raf = window.requestAnimationFrame || function (cb) {
            return window.setTimeout(function () { cb(Date.now()); }, 16);
        };
        const nowMs = function () {
            if (window.performance && typeof window.performance.now === 'function') {
                return window.performance.now();
            }
            return Date.now();
        };

        applyMiniCountValues(before);

        if ($progressMiniChip.length) {
            if ($progressMiniChip[0]) {
                void $progressMiniChip[0].offsetWidth;
            }
            $progressMiniChip.addClass('is-syncing');
        }

        const finalizeSequence = function () {
            if (token !== progressMiniCountToken) { return; }
            progressMiniCountRaf = 0;
            applyMiniCountValues(after);
            SUMMARY_COUNT_KEYS.forEach(function (key) {
                const $target = elements[key];
                if ($target && $target.length) {
                    $target.removeClass('is-count-tick');
                }
            });

            if (celebratePerfect && $progressMiniChip.length) {
                if ($progressMiniChip[0]) {
                    void $progressMiniChip[0].offsetWidth;
                }
                $progressMiniChip.addClass('is-perfect-burst');
                spawnMiniProgressBurstParticles();
                launchMiniProgressConfetti();
            }

            progressMiniCountCleanupTimer = window.setTimeout(function () {
                if (token !== progressMiniCountToken) { return; }
                if ($progressMiniChip.length) {
                    $progressMiniChip.removeClass('is-syncing is-perfect-burst');
                }
                SUMMARY_COUNT_KEYS.forEach(function (key) {
                    const $pill = pills[key];
                    if ($pill && $pill.length) {
                        $pill.removeClass('is-updating is-rising is-falling is-steady');
                    }
                    const $target = elements[key];
                    if ($target && $target.length) {
                        $target.removeClass('is-count-tick');
                    }
                });
                clearMiniProgressBurstParticles();
                progressMiniCountCleanupTimer = null;
                signalComplete();
            }, settleDelay);
        };

        const plans = {};
        const activeKeys = [];
        SUMMARY_COUNT_KEYS.forEach(function (key) {
            const $target = elements[key];
            const $pill = pills[key];
            const from = before[key];
            const to = after[key];

            if (!$target || !$target.length) {
                return;
            }

            if (!$pill || !$pill.length || from === to) {
                $target.text(String(to));
                return;
            }

            const plan = buildMiniCountAnimationPlan(from, to, celebratePerfect);
            if (!plan) {
                $target.text(String(to));
                return;
            }

            plans[key] = plan;
            activeKeys.push(key);
        });

        if (!activeKeys.length) {
            finalizeSequence();
            return;
        }

        activeKeys.forEach(function (key) {
            const plan = plans[key];
            const $pill = pills[key];
            if (!plan || !$pill || !$pill.length) {
                return;
            }
            $pill.removeClass('is-updating is-rising is-falling is-steady');
            $pill.addClass('is-updating').addClass(plan.direction > 0 ? 'is-rising' : 'is-falling');
            plan.completed = false;
        });

        const animationStartTs = nowMs();
        const tick = function (timestamp) {
            if (token !== progressMiniCountToken) { return; }
            const ts = Number.isFinite(timestamp) ? timestamp : nowMs();
            let hasActivePlan = false;

            activeKeys.forEach(function (key) {
                const plan = plans[key];
                const $target = elements[key];
                const $pill = pills[key];
                if (!plan || plan.completed || !$target || !$target.length) {
                    return;
                }

                hasActivePlan = true;
                const elapsed = Math.max(0, ts - animationStartTs);
                const progress = Math.max(0, Math.min(1, elapsed / plan.duration));
                let desiredStep = Math.floor(progress * plan.stepCount);
                if (progress >= 1) {
                    desiredStep = plan.stepCount;
                }

                if (desiredStep > plan.lastStep) {
                    const moved = Math.min(plan.delta, desiredStep * plan.stepSize);
                    let value = plan.from + (plan.direction * moved);
                    if (plan.direction > 0) {
                        value = Math.min(plan.to, value);
                    } else {
                        value = Math.max(plan.to, value);
                    }

                    if (value !== plan.lastValue) {
                        plan.lastValue = value;
                        $target.text(String(value));
                        triggerMiniCountTickPop($target);
                    }
                    plan.lastStep = desiredStep;
                }

                if (progress < 1) {
                    return;
                }

                if (plan.lastValue !== plan.to) {
                    plan.lastValue = plan.to;
                    $target.text(String(plan.to));
                    triggerMiniCountTickPop($target);
                }
                plan.completed = true;
                if ($pill && $pill.length) {
                    $pill.removeClass('is-updating is-rising is-falling is-steady');
                }
            });

            if (hasActivePlan) {
                progressMiniCountRaf = raf(tick);
                return;
            }

            progressMiniCountRaf = 0;
            finalizeSequence();
        };

        progressMiniCountRaf = raf(tick);
    }

    function renderMiniCounts(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const previousCounts = Object.prototype.hasOwnProperty.call(opts, 'previousCounts')
            ? normalizeSummaryCounts(opts.previousCounts || {})
            : normalizeSummaryCounts(summaryCounts || {});
        const nextCounts = normalizeSummaryCounts(summaryCounts || {});
        animateMiniCountTransition(previousCounts, nextCounts, {
            animate: !!opts.animate,
            celebratePerfect: !!opts.celebratePerfect,
            onComplete: (typeof opts.onComplete === 'function') ? opts.onComplete : null
        });
    }

    function summaryCountsChanged(leftCounts, rightCounts) {
        const left = normalizeSummaryCounts(leftCounts || {});
        const right = normalizeSummaryCounts(rightCounts || {});
        return SUMMARY_COUNT_KEYS.some(function (key) {
            return left[key] !== right[key];
        });
    }

    function shouldCelebrateNewWordCompletion(previousCounts, nextCounts) {
        const previous = normalizeSummaryCounts(previousCounts || {});
        const next = normalizeSummaryCounts(nextCounts || {});
        return previous.new > 0 && next.new === 0;
    }

    function normalizeFlashcardResultSummary(detail) {
        if (!detail || typeof detail !== 'object') {
            return null;
        }
        const mode = normalizeMode(detail.mode || '');
        if (!mode) {
            return null;
        }
        const total = Math.max(0, parseInt(detail.total, 10) || 0);
        const correct = Math.max(0, parseInt(detail.correct, 10) || 0);
        return {
            mode: mode,
            total: total,
            correct: correct
        };
    }

    function getHiddenCountValue() {
        const ignored = getIgnoredLookup();
        let count = 0;
        categories.forEach(function (cat) {
            const id = parseInt(cat && cat.id, 10) || 0;
            if (id > 0 && ignored[id]) {
                count += 1;
            }
        });
        return count;
    }

    function pulseHiddenLinkAttention(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const allowScroll = opts.scrollIntoView !== false;
        if (!$hiddenLink.length) { return; }

        const el = $hiddenLink.get(0);
        if (!el) { return; }

        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        const rect = el.getBoundingClientRect();
        const inView = rect.bottom >= 0 && rect.top <= viewportHeight;
        if (allowScroll && !inView && typeof el.scrollIntoView === 'function') {
            el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
        }

        $hiddenLink.removeClass('is-updated');
        const raf = window.requestAnimationFrame || function (cb) { return window.setTimeout(cb, 0); };
        raf(function () {
            $hiddenLink.addClass('is-updated');
        });

        if (pulseHiddenLinkAttention.timer) {
            window.clearTimeout(pulseHiddenLinkAttention.timer);
        }
        pulseHiddenLinkAttention.timer = window.setTimeout(function () {
            $hiddenLink.removeClass('is-updated');
        }, 1100);
    }

    function renderHiddenCount(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const count = getHiddenCountValue();
        if ($hiddenCount.length) {
            $hiddenCount.text(String(count));
        }
        if ($hiddenLink.length) {
            const label = String(i18n.hiddenCountLabel || '');
            $hiddenLink.attr('aria-label', label ? label + ': ' + String(count) : String(count));
            const hasHiddenCategories = count > 0;
            $hiddenLink.prop('hidden', !hasHiddenCategories);
            if (!hasHiddenCategories) {
                $hiddenLink.removeClass('is-updated');
            }
        }
        if (opts.pulse && count > 0) {
            pulseHiddenLinkAttention({ scrollIntoView: opts.scrollIntoView });
        }
    }

    function prefersReducedMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function isRectInViewport(rect) {
        if (!rect) { return false; }
        const viewportWidth = window.innerWidth || document.documentElement.clientWidth || 0;
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        return rect.bottom >= 0 && rect.top <= viewportHeight && rect.right >= 0 && rect.left <= viewportWidth;
    }

    function isRectNearViewportCenter(rect) {
        if (!rect) { return false; }
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        if (viewportHeight <= 0) { return false; }
        const centerY = rect.top + (rect.height * 0.5);
        const viewportCenterY = viewportHeight * 0.5;
        const allowedDistance = Math.max(CATEGORY_PROGRESS_CENTER_MIN_BAND_PX, viewportHeight * CATEGORY_PROGRESS_CENTER_BAND_RATIO);
        return Math.abs(centerY - viewportCenterY) <= allowedDistance;
    }

    function isRectInCategoryProgressFocusZone(rect) {
        return isRectInViewport(rect) && isRectNearViewportCenter(rect);
    }

    function clampProgressPercent(value) {
        const numeric = Number(value);
        if (!Number.isFinite(numeric)) { return 0; }
        return Math.max(0, Math.min(100, numeric));
    }

    function roundProgressPercent(value) {
        return Math.round(clampProgressPercent(value) * 100) / 100;
    }

    function formatProgressPercent(value) {
        return roundProgressPercent(value).toFixed(2) + '%';
    }

    function parseCardProgressSegmentPercent($segment) {
        if (!$segment || !$segment.length) { return 0; }
        const segmentEl = $segment.get(0);
        if (!segmentEl) { return 0; }

        const cached = parseFloat(segmentEl.getAttribute('data-ll-progress-pct') || '');
        if (Number.isFinite(cached)) {
            return roundProgressPercent(cached);
        }

        const inline = String(segmentEl.style.width || '').trim();
        if (inline.slice(-1) === '%') {
            const parsedInline = parseFloat(inline.slice(0, -1));
            if (Number.isFinite(parsedInline)) {
                return roundProgressPercent(parsedInline);
            }
        }

        const styleAttr = String($segment.attr('style') || '');
        const match = styleAttr.match(/width\s*:\s*([0-9.]+)%/i);
        if (match && Number.isFinite(parseFloat(match[1]))) {
            return roundProgressPercent(parseFloat(match[1]));
        }
        return 0;
    }

    function setCardProgressSegmentPercent($segment, value) {
        if (!$segment || !$segment.length) { return; }
        const segmentEl = $segment.get(0);
        if (!segmentEl) { return; }
        const normalized = roundProgressPercent(value);
        segmentEl.style.width = formatProgressPercent(normalized);
        segmentEl.setAttribute('data-ll-progress-pct', normalized.toFixed(2));
    }

    function getWordsetCardByCategoryId(categoryId) {
        const id = parseInt(categoryId, 10) || 0;
        if (!id) { return $(); }
        return $root.find('.ll-wordset-card[data-cat-id="' + id + '"]:not([data-ll-wordset-inline-placeholder="true"])').first();
    }

    // Snapshot only mounted cards for this pass. Sort and lazy hydration can replace them between updates.
    function mountedProgressCards() {
        return $root.find('.ll-wordset-card[data-cat-id]:not([data-ll-wordset-inline-placeholder="true"])');
    }

    function indexProgressCards($cards) {
        const cards = new Map();
        $cards.each(function () {
            const id = Number(this.dataset.catId);
            if (id && !cards.has(id)) { cards.set(id, this); }
        });
        return cards;
    }

    function getWordsetCardProgressSegments($card) {
        const $source = ($card && $card.length) ? $card : $();
        const $track = $source.find('.ll-wordset-card__progress-track').first();
        return {
            track: $track,
            stars: $source.find('[data-ll-lesson-progress-stars]').first(),
            mastered: $track.find('.ll-wordset-card__progress-segment--mastered').first(),
            studied: $track.find('.ll-wordset-card__progress-segment--studied').first(),
            new: $track.find('.ll-wordset-card__progress-segment--new').first()
        };
    }

    function setWordsetCardProgressLoadingState(isLoading) {
        const loading = !!isLoading;
        $root.find('.ll-wordset-card .ll-wordset-card__progress-track').toggleClass('is-loading', loading)
            .closest('details.ll-wordset-card__progress').prop('inert', loading);
        $root.find('.ll-wordset-card [data-ll-lesson-progress-stars]').toggleClass('is-loading', loading)
            .attr('aria-busy', loading ? 'true' : null);
    }

    function isWordsetCardProgressPendingResolution($card) {
        const segments = getWordsetCardProgressSegments($card);
        return segments.track.hasClass('is-loading') || segments.stars.hasClass('is-loading');
    }

    function setWordsetCardProgressResolvedState($card, isResolved) {
        const segments = getWordsetCardProgressSegments($card);
        segments.track.toggleClass('is-loading', !isResolved).closest('details.ll-wordset-card__progress').prop('inert', !isResolved);
        segments.stars.toggleClass('is-loading', !isResolved).attr('aria-busy', isResolved ? null : 'true');
    }

    function shouldAllowNativeLinkActivation(e) {
        const $target = e && e.currentTarget ? $(e.currentTarget) : $();
        if (!$target.length || !$target.is('a[href]')) {
            return false;
        }

        const originalEvent = e && e.originalEvent ? e.originalEvent : e;
        if (originalEvent && (originalEvent.metaKey || originalEvent.ctrlKey || originalEvent.shiftKey || originalEvent.altKey)) {
            return true;
        }

        const button = originalEvent && typeof originalEvent.button === 'number'
            ? originalEvent.button
            : (e && typeof e.button === 'number' ? e.button : 0);
        if (button !== 0) {
            return true;
        }

        const which = e && typeof e.which === 'number' ? e.which : 1;
        if (which > 1) {
            return true;
        }

        const target = String($target.attr('target') || '').trim().toLowerCase();
        return target !== '' && target !== '_self';
    }

    function clearInitialWordsetCardProgressLoading() {
        if (!cardProgressInitialLoading) { return; }
        cardProgressInitialLoading = false;
    }

    function syncWordsetCardProgressSegmentVisualState($card) {
        const segments = getWordsetCardProgressSegments($card);
        const ordered = [segments.mastered, segments.studied, segments.new].filter(function ($segment) {
            return !!($segment && $segment.length);
        });
        if (!ordered.length) { return; }

        ordered.forEach(function ($segment) {
            $segment.removeClass('is-visible-edge-left is-visible-edge-right has-left-divider is-progress-hidden');
        });

        const visible = [];
        ordered.forEach(function ($segment) {
            const pct = parseCardProgressSegmentPercent($segment);
            if (pct > 0.001) {
                visible.push($segment);
            } else {
                $segment.addClass('is-progress-hidden');
            }
        });

        if (!visible.length) { return; }

        visible[0].addClass('is-visible-edge-left');
        visible[visible.length - 1].addClass('is-visible-edge-right');
        for (let i = 1; i < visible.length; i++) {
            visible[i].addClass('has-left-divider');
        }
    }

    function syncAllWordsetCardProgressSegmentVisualState() {
        $root.find('.ll-wordset-card').each(function () {
            syncWordsetCardProgressSegmentVisualState($(this));
        });
    }

    function readWordsetCardProgressPercents($card) {
        const segments = getWordsetCardProgressSegments($card);
        if (segments.stars.length) {
            return {stars: Number(segments.stars.attr('aria-valuenow'))};
        }
        return {
            mastered: parseCardProgressSegmentPercent(segments.mastered),
            studied: parseCardProgressSegmentPercent(segments.studied),
            new: parseCardProgressSegmentPercent(segments.new)
        };
    }

    function buildWordsetCardProgressPercentsFromAnalyticsRow(row) {
        const source = (row && typeof row === 'object') ? row : {};
        const masteredWords = Math.max(0, parseInt(source.mastered_words, 10) || 0);
        const studiedTotal = Math.max(masteredWords, parseInt(source.studied_words, 10) || 0);
        const studiedWords = Math.max(0, studiedTotal - masteredWords);
        const totalFromRow = Math.max(0, parseInt(source.word_count, 10) || 0);
        const explicitNewWords = parseInt(source.new_words, 10);
        const newWords = Number.isFinite(explicitNewWords)
            ? Math.max(0, explicitNewWords)
            : Math.max(0, totalFromRow - studiedTotal);
        const fallbackTotal = masteredWords + studiedWords + newWords;
        const totalWords = Math.max(1, totalFromRow, fallbackTotal);

        const masteredPct = roundProgressPercent((masteredWords * 100) / totalWords);
        const studiedPct = roundProgressPercent(Math.min(100 - masteredPct, (studiedWords * 100) / totalWords));
        const newPct = roundProgressPercent(Math.max(0, 100 - masteredPct - studiedPct));
        const hasStudied = studiedTotal > 0 || !!source.last_seen_at;

        return {
            mastered: masteredPct,
            studied: studiedPct,
            new: newPct,
            stars: hasStudied ? Math.max(1, Math.floor(lessonStarGoal * masteredWords / totalWords)) : 0,
            counts: {mastered: masteredWords, studied: studiedWords, new: newWords}
        };
    }

    function syncWordsetCardProgressLabels($card, counts) {
        const $toggle = $card.find('.ll-wordset-card__progress-toggle');
        if (!$toggle.length || !counts) { return; }
        const labels = wordsetCardProgressLabels(counts);
        const description = labels.join(', ');
        if ($toggle.attr('aria-label') === description) { return; }
        $toggle.attr({'aria-label': description, title: description});
        $toggle.next().find('.ll-wordset-card__progress-key > span').each(function (index) {
            this.textContent = labels[index];
        });
    }

    function hasWordsetCardProgressDelta(current, next) {
        const left = (current && typeof current === 'object') ? current : {};
        const right = (next && typeof next === 'object') ? next : {};
        if (left.stars !== undefined) { return left.stars !== right.stars; }
        const tolerance = 0.09;
        return ['mastered', 'studied', 'new'].some(function (key) {
            const from = roundProgressPercent(left[key]);
            const to = roundProgressPercent(right[key]);
            return Math.abs(to - from) > tolerance;
        });
    }

    function setWordsetCardProgressPercents($card, values, options) {
        const segments = getWordsetCardProgressSegments($card);
        const next = (values && typeof values === 'object') ? values : {};
        if (segments.stars.length) {
            const stars = next.stars || 0;
            segments.stars.attr({'aria-valuenow': stars, 'aria-valuetext': wordsetCardStarsValueText(stars)})
                .children('.ll-wordset-card__progress-star').each(function (index) {
                    this.classList.toggle('is-earned', index < stars);
                });
            return;
        }
        if (!segments.track.length) { return; }

        const opts = (options && typeof options === 'object') ? options : {};
        const shouldAnimate = !!opts.animate && !prefersReducedMotion();
        const trackEl = segments.track.get(0);
        if (!trackEl) { return; }

        if (trackEl.__llProgressAnimTimer) {
            window.clearTimeout(trackEl.__llProgressAnimTimer);
            trackEl.__llProgressAnimTimer = 0;
        }

        const applyNow = function () {
            setCardProgressSegmentPercent(segments.mastered, next.mastered);
            setCardProgressSegmentPercent(segments.studied, next.studied);
            setCardProgressSegmentPercent(segments.new, next.new);
            syncWordsetCardProgressLabels($card, next.counts);
            syncWordsetCardProgressSegmentVisualState($card);
        };

        if (!shouldAnimate) {
            segments.track.removeClass('is-progress-updating');
            applyNow();
            return;
        }

        segments.track.removeClass('is-progress-updating');
        void trackEl.offsetWidth;
        segments.track.addClass('is-progress-updating');

        const raf = window.requestAnimationFrame || function (cb) {
            return window.setTimeout(function () { cb(); }, 16);
        };
        raf(function () {
            raf(applyNow);
        });

        trackEl.__llProgressAnimTimer = window.setTimeout(function () {
            segments.track.removeClass('is-progress-updating');
            trackEl.__llProgressAnimTimer = 0;
        }, CATEGORY_PROGRESS_ANIMATION_DURATION_MS);
    }

    function schedulePendingCategoryProgressVisibilityCheck() {
        if (categoryProgressVisibilityRaf) { return; }
        const raf = window.requestAnimationFrame || function (cb) {
            return window.setTimeout(function () { cb(); }, 16);
        };
        categoryProgressVisibilityRaf = raf(function () {
            categoryProgressVisibilityRaf = 0;
            processVisiblePendingCategoryProgressUpdates();
        });
    }

    function normalizePendingCategoryProgressEntry(rawEntry) {
        if (!rawEntry || typeof rawEntry !== 'object') {
            return null;
        }
        if (rawEntry.values && typeof rawEntry.values === 'object') {
            return {
                values: rawEntry.values,
                awaitNextView: !!rawEntry.awaitNextView
            };
        }
        return {
            values: rawEntry,
            awaitNextView: false
        };
    }

    function setPendingCategoryProgressEntry(categoryId, values, options) {
        const id = parseInt(categoryId, 10) || 0;
        if (!id || !values || typeof values !== 'object') { return; }
        const opts = (options && typeof options === 'object') ? options : {};
        pendingCategoryProgressUpdates[id] = {
            values: values,
            awaitNextView: !!opts.awaitNextView
        };
    }

    function applyPendingCategoryProgressForCard($card, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const force = !!opts.force;
        const cardEl = $card && $card.length ? $card.get(0) : null;
        if (!cardEl || typeof cardEl.getBoundingClientRect !== 'function') { return false; }

        const categoryId = parseInt($card.attr('data-cat-id'), 10) || 0;
        if (!categoryId) { return false; }

        const pending = normalizePendingCategoryProgressEntry(pendingCategoryProgressUpdates[categoryId]);
        if (!pending || !pending.values || typeof pending.values !== 'object') {
            return false;
        }

        if (pending.awaitNextView) {
            return false;
        }

        if (categoryProgressHoldForMetrics && !force) {
            return false;
        }

        if (!isRectInCategoryProgressFocusZone(cardEl.getBoundingClientRect())) {
            return false;
        }

        const current = readWordsetCardProgressPercents($card);
        if (!hasWordsetCardProgressDelta(current, pending.values)) {
            delete pendingCategoryProgressUpdates[categoryId];
            return false;
        }

        setWordsetCardProgressPercents($card, pending.values, { animate: true });
        setWordsetCardProgressResolvedState($card, true);
        delete pendingCategoryProgressUpdates[categoryId];
        return true;
    }

    function processVisiblePendingCategoryProgressUpdates() {
        const ids = Object.keys(pendingCategoryProgressUpdates);
        if (!ids.length) { return; }

        const cards = indexProgressCards(mountedProgressCards());
        ids.forEach(function (rawId) {
            const categoryId = parseInt(rawId, 10) || 0;
            if (!categoryId) {
                delete pendingCategoryProgressUpdates[rawId];
                return;
            }
            const card = cards.get(categoryId);
            const pending = normalizePendingCategoryProgressEntry(pendingCategoryProgressUpdates[categoryId]);
            if (!card || !pending) {
                delete pendingCategoryProgressUpdates[categoryId];
                return;
            }

            if (pending.awaitNextView) {
                if (!isRectInViewport(card.getBoundingClientRect())) {
                    pending.awaitNextView = false;
                    pendingCategoryProgressUpdates[categoryId] = pending;
                }
                return;
            }

            applyPendingCategoryProgressForCard($(card));
        });
    }

    function getTopRowCategoryCardEntries() {
        const entries = [];
        let minTop = null;

        $root.find('.ll-wordset-card[data-cat-id]').each(function () {
            const cardEl = this;
            if (!cardEl || typeof cardEl.getBoundingClientRect !== 'function') { return; }

            const categoryId = parseInt(cardEl.getAttribute('data-cat-id'), 10) || 0;
            if (!categoryId) { return; }

            const rect = cardEl.getBoundingClientRect();
            if (!rect || rect.width <= 0 || rect.height <= 0) { return; }

            minTop = (minTop === null) ? rect.top : Math.min(minTop, rect.top);
            entries.push({
                id: categoryId,
                rect: rect
            });
        });

        if (!entries.length || minTop === null) {
            return [];
        }

        const topRowTolerancePx = 18;
        return entries.filter(function (entry) {
            return Math.abs(entry.rect.top - minTop) <= topRowTolerancePx;
        });
    }

    function scheduleTopRowCategoryProgressAfterMetrics() {
        if (categoryProgressPostMetricsTimer) {
            window.clearTimeout(categoryProgressPostMetricsTimer);
            categoryProgressPostMetricsTimer = 0;
        }

        // Defer briefly so the metrics chip animation can finish before firing the card update.
        categoryProgressPostMetricsTimer = window.setTimeout(function () {
            categoryProgressPostMetricsTimer = 0;

            const topRowEntries = getTopRowCategoryCardEntries();
            if (topRowEntries.length) {
                topRowEntries.forEach(function (entry) {
                    const categoryId = parseInt(entry && entry.id, 10) || 0;
                    if (!categoryId || !isRectInCategoryProgressFocusZone(entry.rect)) {
                        return;
                    }

                    const pending = normalizePendingCategoryProgressEntry(pendingCategoryProgressUpdates[categoryId]);
                    if (!pending || !pending.awaitNextView) {
                        return;
                    }

                    pending.awaitNextView = false;
                    pendingCategoryProgressUpdates[categoryId] = pending;
                    applyPendingCategoryProgressForCard(getWordsetCardByCategoryId(categoryId), { force: true });
                });
            }

            // Release "next view" deferrals so cards do not get stuck waiting for a full leave/re-enter cycle.
            Object.keys(pendingCategoryProgressUpdates).forEach(function (rawId) {
                const categoryId = parseInt(rawId, 10) || 0;
                if (!categoryId) { return; }
                const pending = normalizePendingCategoryProgressEntry(pendingCategoryProgressUpdates[categoryId]);
                if (!pending || !pending.awaitNextView) {
                    return;
                }
                pending.awaitNextView = false;
                pendingCategoryProgressUpdates[categoryId] = pending;
            });

            categoryProgressHoldForMetrics = false;
            schedulePendingCategoryProgressVisibilityCheck();
        }, CATEGORY_PROGRESS_POST_METRICS_DELAY_MS);
    }

    function observeCategoryCardsForProgressVisibility($cards) {
        if (!categoryProgressVisibilityObserver || typeof categoryProgressVisibilityObserver.observe !== 'function') {
            return;
        }
        $cards.each(function () {
            if (!this) { return; }
            try {
                categoryProgressVisibilityObserver.observe(this);
            } catch (_) { /* no-op */ }
        });
    }

    function ensureCategoryProgressVisibilityTracking($cards = mountedProgressCards()) {
        if (!categoryProgressVisibilityEventBound && typeof document !== 'undefined' && document.addEventListener) {
            categoryProgressVisibilityEventBound = true;
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'visible') {
                    schedulePendingCategoryProgressVisibilityCheck();
                }
            });
        }

        if (!categoryProgressFallbackBound) {
            categoryProgressFallbackBound = true;
            $(window)
                .off('scroll.llWordsetProgressVisibility resize.llWordsetProgressVisibility')
                .on('scroll.llWordsetProgressVisibility resize.llWordsetProgressVisibility', function () {
                    schedulePendingCategoryProgressVisibilityCheck();
                });
        }

        if (categoryProgressVisibilityObserver) {
            observeCategoryCardsForProgressVisibility($cards);
            return;
        }

        if (typeof window.IntersectionObserver === 'function') {
            categoryProgressVisibilityObserver = new window.IntersectionObserver(function (entries) {
                (Array.isArray(entries) ? entries : []).forEach(function (entry) {
                    if (!entry || !entry.target) { return; }
                    const $card = $(entry.target);
                    if (!$card.length) { return; }

                    const categoryId = parseInt($card.attr('data-cat-id'), 10) || 0;
                    const pending = normalizePendingCategoryProgressEntry(pendingCategoryProgressUpdates[categoryId]);
                    if (categoryId && pending && !entry.isIntersecting && (entry.intersectionRatio || 0) <= 0) {
                        if (pending.awaitNextView) {
                            pending.awaitNextView = false;
                            pendingCategoryProgressUpdates[categoryId] = pending;
                        }
                        return;
                    }
                    if (!entry.isIntersecting && (entry.intersectionRatio || 0) <= 0) { return; }
                    applyPendingCategoryProgressForCard($card);
                });
            }, {
                root: null,
                threshold: [0, 0.12, 0.35]
            });
            observeCategoryCardsForProgressVisibility($cards);
            return;
        }
    }

    function queueCategoryProgressUpdatesFromAnalytics(analyticsPayload, options) {
        const analyticsData = (analyticsPayload && typeof analyticsPayload === 'object') ? analyticsPayload : {};
        const opts = (options && typeof options === 'object') ? options : {};
        const deferVisible = !!opts.deferVisible;
        const syncAllImmediately = !!opts.syncAllImmediately;
        const animateCards = opts.animateCards !== false;
        const starsToCelebrate = [];
        const rows = Array.isArray(analyticsData.categories) ? analyticsData.categories : [];
        if (!rows.length) { return false; }

        let hasCategoryProgressChanges = false;

        const $cards = mountedProgressCards();
        const cards = indexProgressCards($cards);
        ensureCategoryProgressVisibilityTracking($cards);

        rows.forEach(function (row) {
            const source = (row && typeof row === 'object') ? row : {};
            const categoryId = parseInt(source.id, 10) || 0;
            if (!categoryId) { return; }

            const card = cards.get(categoryId);
            if (!card) {
                delete pendingCategoryProgressUpdates[categoryId];
                return;
            }

            const $card = $(card);
            const nextValues = buildWordsetCardProgressPercentsFromAnalyticsRow(source);
            const currentValues = readWordsetCardProgressPercents($card);
            const hasDelta = hasWordsetCardProgressDelta(currentValues, nextValues);
            if (isWordsetCardProgressPendingResolution($card)) {
                setWordsetCardProgressPercents($card, nextValues, { animate: false });
                setWordsetCardProgressResolvedState($card, true);
                delete pendingCategoryProgressUpdates[categoryId];
                if (hasDelta) {
                    hasCategoryProgressChanges = true;
                }
                return;
            }

            if (!hasDelta) {
                syncWordsetCardProgressLabels($card, nextValues.counts);
                delete pendingCategoryProgressUpdates[categoryId];
                return;
            }
            hasCategoryProgressChanges = true;

            if (currentValues.stars !== undefined) {
                setWordsetCardProgressPercents($card, nextValues);
                delete pendingCategoryProgressUpdates[categoryId];
                if (opts.celebrateStars && nextValues.stars > currentValues.stars) {
                    starsToCelebrate.push([getWordsetCardProgressSegments($card).stars.get(0), currentValues.stars, nextValues.stars]);
                }
                return;
            }

            if (syncAllImmediately) {
                setWordsetCardProgressPercents($card, nextValues, { animate: animateCards });
                setWordsetCardProgressResolvedState($card, true);
                delete pendingCategoryProgressUpdates[categoryId];
                return;
            }

            const cardEl = $card.get(0);
            const cardRect = (cardEl && typeof cardEl.getBoundingClientRect === 'function')
                ? cardEl.getBoundingClientRect()
                : null;
            const isVisible = isRectInViewport(cardRect);
            const isInFocusZone = isRectInCategoryProgressFocusZone(cardRect);
            if (isInFocusZone && !deferVisible) {
                setWordsetCardProgressPercents($card, nextValues, { animate: true });
                setWordsetCardProgressResolvedState($card, true);
                delete pendingCategoryProgressUpdates[categoryId];
            } else {
                setPendingCategoryProgressEntry(categoryId, nextValues, {
                    awaitNextView: deferVisible && isVisible
                });
            }
        });

        starsToCelebrate.forEach(award => window.LLToolsLessonStars?.celebrate(...award));
        schedulePendingCategoryProgressVisibilityCheck();
        return hasCategoryProgressChanges;
    }

    function scrollToHiddenChipForHideFlight() {
        if (!$hiddenLink.length) { return; }
        const linkEl = $hiddenLink.get(0);
        if (!linkEl || typeof linkEl.getBoundingClientRect !== 'function') { return; }
        const rect = linkEl.getBoundingClientRect();
        if (!rect || isRectInViewport(rect)) { return; }
        if (typeof linkEl.scrollIntoView !== 'function') { return; }
        linkEl.scrollIntoView({
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
            block: 'start',
            inline: 'nearest'
        });
    }

    function getHiddenChipAnimationTargetRect() {
        const viewportWidth = window.innerWidth || document.documentElement.clientWidth || 0;
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        const fallbackWidth = 44;
        const fallbackHeight = 36;
        const fallbackLeft = Math.max(14, viewportWidth - fallbackWidth - 14);
        const fallbackTop = 14;

        if ($hiddenLink.length) {
            const linkEl = $hiddenLink.get(0);
            if (linkEl && typeof linkEl.getBoundingClientRect === 'function') {
                const rect = linkEl.getBoundingClientRect();
                if (rect && rect.width > 0 && rect.height > 0) {
                    const width = rect.width;
                    const height = rect.height;
                    const minLeft = 14;
                    const minTop = 14;
                    const maxLeft = Math.max(minLeft, viewportWidth - width - 14);
                    const maxTop = Math.max(minTop, viewportHeight - height - 14);
                    return {
                        left: Math.min(maxLeft, Math.max(minLeft, rect.left)),
                        top: Math.min(maxTop, Math.max(minTop, rect.top)),
                        width: width,
                        height: height
                    };
                }
            }
        }

        return {
            left: fallbackLeft,
            top: fallbackTop,
            width: fallbackWidth,
            height: fallbackHeight
        };
    }

    function animateGridReflowAfterCardRemoval($card) {
        const $remainingCards = $grid.find('.ll-wordset-card').not($card);
        if (!$card.length) {
            scheduleSelectAllAlignment();
            return;
        }

        if (prefersReducedMotion()) {
            $card.remove();
            scheduleSelectAllAlignment();
            return;
        }

        const firstRects = new Map();
        $remainingCards.each(function () {
            if (this && typeof this.getBoundingClientRect === 'function') {
                firstRects.set(this, this.getBoundingClientRect());
            }
        });

        $card.remove();
        scheduleSelectAllAlignment();

        const movingCards = [];
        $remainingCards.each(function () {
            const first = firstRects.get(this);
            if (!first || !this || !this.isConnected || typeof this.getBoundingClientRect !== 'function') {
                return;
            }
            const last = this.getBoundingClientRect();
            const deltaX = first.left - last.left;
            const deltaY = first.top - last.top;
            if (Math.abs(deltaX) < 1 && Math.abs(deltaY) < 1) {
                return;
            }
            this.style.transition = 'none';
            this.style.transform = 'translate(' + deltaX + 'px, ' + deltaY + 'px)';
            this.style.willChange = 'transform';
            movingCards.push(this);
        });

        if (!movingCards.length) {
            return;
        }

        const raf = window.requestAnimationFrame || function (cb) { return window.setTimeout(cb, 0); };
        raf(function () {
            movingCards.forEach(function (el) {
                el.style.transition = 'transform 360ms cubic-bezier(0.22, 1, 0.36, 1)';
                el.style.transform = 'translate(0px, 0px)';
            });
            window.setTimeout(function () {
                movingCards.forEach(function (el) {
                    el.style.transition = '';
                    el.style.transform = '';
                    el.style.willChange = '';
                });
            }, 390);
        });
    }

    function animateHiddenCardRemoval($card) {
        if (!$card.length) {
            scheduleSelectAllAlignment();
            return;
        }

        const cardEl = $card.get(0);
        if (!cardEl || typeof cardEl.getBoundingClientRect !== 'function') {
            $card.remove();
            scheduleSelectAllAlignment();
            return;
        }

        const reducedMotion = prefersReducedMotion();
        const sourceRect = cardEl.getBoundingClientRect();
        let cloneEl = null;

        if (!reducedMotion && sourceRect.width > 0 && sourceRect.height > 0) {
            scrollToHiddenChipForHideFlight();
            const targetRect = getHiddenChipAnimationTargetRect();
            const sourceCenterX = sourceRect.left + (sourceRect.width / 2);
            const sourceCenterY = sourceRect.top + (sourceRect.height / 2);
            const targetCenterX = targetRect.left + (targetRect.width / 2);
            const targetCenterY = targetRect.top + (targetRect.height / 2);
            const flightX = Math.round(targetCenterX - sourceCenterX);
            const flightY = Math.round(targetCenterY - sourceCenterY);
            const midX = Math.round(flightX * 0.58);
            const lift = Math.max(44, Math.min(120, sourceRect.height * 0.8));
            const midY = Math.round((flightY * 0.5) - lift);

            cloneEl = cardEl.cloneNode(true);
            cloneEl.classList.add('ll-wordset-card--hide-flight-clone');
            cloneEl.setAttribute('aria-hidden', 'true');
            cloneEl.removeAttribute('id');
            cloneEl.style.left = sourceRect.left + 'px';
            cloneEl.style.top = sourceRect.top + 'px';
            cloneEl.style.width = sourceRect.width + 'px';
            cloneEl.style.height = sourceRect.height + 'px';
            cloneEl.style.setProperty('--ll-wordset-hide-flight-x', flightX + 'px');
            cloneEl.style.setProperty('--ll-wordset-hide-flight-y', flightY + 'px');
            cloneEl.style.setProperty('--ll-wordset-hide-flight-x-mid', midX + 'px');
            cloneEl.style.setProperty('--ll-wordset-hide-flight-y-mid', midY + 'px');
            document.body.appendChild(cloneEl);

            const raf = window.requestAnimationFrame || function (cb) { return window.setTimeout(cb, 0); };
            raf(function () {
                if (cloneEl) {
                    cloneEl.classList.add('is-animating');
                }
            });

            window.setTimeout(function () {
                if (cloneEl && cloneEl.parentNode) {
                    cloneEl.parentNode.removeChild(cloneEl);
                }
            }, 700);
        }

        $card.addClass('is-removing');
        window.setTimeout(function () {
            animateGridReflowAfterCardRemoval($card);
        }, reducedMotion ? 0 : 140);
    }

    function refreshSummaryCounts(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const animate = opts.animate !== false;
        const stickyMiniWhenOffscreen = !!opts.stickyMiniWhenOffscreen;
        const syncAllCategoryProgressImmediately = !!opts.syncAllCategoryProgressImmediately;
        const deferVisibleCategoryProgress = !!opts.deferVisibleCategoryProgress
            || categoryProgressHoldForMetrics
            || !!categoryProgressPostMetricsTimer;
        const onComplete = (typeof opts.onComplete === 'function') ? opts.onComplete : null;
        let stickyMiniSession = null;
        const complete = function (detail) {
            if (!onComplete) { return; }
            try {
                onComplete((detail && typeof detail === 'object') ? detail : {});
            } catch (_) { /* no-op */ }
        };
        if (categoryProgressPostMetricsTimer) {
            window.clearTimeout(categoryProgressPostMetricsTimer);
            categoryProgressPostMetricsTimer = 0;
        }
        categoryProgressHoldForMetrics = deferVisibleCategoryProgress;
        if (!isLoggedIn || !ajaxUrl || !nonce) {
            setSummaryMetricsLoadingState(false);
            categoryProgressHoldForMetrics = false;
            clearInitialWordsetCardProgressLoading();
            complete({ hasCountChanges: false, skipped: true });
            return;
        }

        const metricsLoadingToken = ++summaryMetricsLoadingToken;
        setSummaryMetricsLoadingState(true);
        const finishMetricsLoading = function () {
            if (metricsLoadingToken !== summaryMetricsLoadingToken) { return; }
            setSummaryMetricsLoadingState(false);
        };

        const stableCountsBefore = normalizeSummaryCounts(summaryCounts || {});
        const renderedCountsBefore = getRenderedMiniCountValues();
        const finishStarUpdate = opts.celebrateStars && useProgressStars ? window.LLToolsLessonStars?.beginUpdate() : null;

        requestProgressAnalytics({
            action: 'll_user_study_analytics',
            nonce: nonce,
            wordset_id: wordsetId,
            category_ids: getVisibleCategoryIds(),
            days: 14,
            summary_only: 1,
            card_metrics_only: 1,
            include_words: 0
        }).done(function (res) {
            if (metricsLoadingToken !== summaryMetricsLoadingToken) { return; }
            const analytics = (res && res.success && res.data && res.data.analytics && typeof res.data.analytics === 'object')
                ? res.data.analytics
                : null;
            if (!analytics || !analytics.summary || typeof analytics.summary !== 'object') {
                finishMetricsLoading();
                categoryProgressHoldForMetrics = false;
                clearInitialWordsetCardProgressLoading();
                complete({ hasCountChanges: false, skipped: true });
                return;
            }
            const categoryMetricsChanged = applyMainCategoryMetricsFromAnalytics(analytics);
            if (categoryMetricsChanged && mainCategorySortRequiresMetrics(mainCategorySort)) {
                refreshMainCategoryOrdering();
            }
            const hasCategoryProgressChanges = queueCategoryProgressUpdatesFromAnalytics(analytics, {
                deferVisible: deferVisibleCategoryProgress,
                syncAllImmediately: syncAllCategoryProgressImmediately,
                animateCards: animate,
                celebrateStars: !!finishStarUpdate
            });
            clearInitialWordsetCardProgressLoading();
            const summary = analytics.summary;
            const mastered = Math.max(0, parseInt(summary.mastered_words, 10) || 0);
            const studiedTotal = Math.max(0, parseInt(summary.studied_words, 10) || 0);
            const newWords = Math.max(0, parseInt(summary.new_words, 10) || 0);
            const starredWords = Math.max(0, parseInt(summary.starred_words, 10) || 0);
            const hardWords = Math.max(0, parseInt(summary.hard_words, 10) || 0);
            const nextCounts = {
                mastered: mastered,
                studied: Math.max(0, studiedTotal - mastered),
                new: newWords,
                starred: starredWords,
                hard: hardWords
            };
            const stableChanged = summaryCountsChanged(stableCountsBefore, nextCounts);
            const renderedChanged = summaryCountsChanged(renderedCountsBefore, nextCounts);
            const hasCountChanges = stableChanged || renderedChanged;
            const shouldCelebrateCompletion = shouldCelebrateNewWordCompletion(stableCountsBefore, nextCounts);
            const shouldSurfaceMetricsUpdate = hasCountChanges || !!hasCategoryProgressChanges;
            summaryCounts = nextCounts;
            finishMetricsLoading();
            if (selectedCategoryIds.length) {
                renderSelectionBar();
            }
            if (stickyMiniWhenOffscreen && shouldSurfaceMetricsUpdate) {
                stickyMiniSession = showStickyProgressMiniForMetricsAnimationIfOffscreen();
            }
            renderMiniCounts({
                previousCounts: renderedCountsBefore,
                animate: animate && (renderedChanged || (stickyMiniWhenOffscreen && !!hasCategoryProgressChanges)),
                celebratePerfect: shouldCelebrateCompletion,
                onComplete: function () {
                    if (deferVisibleCategoryProgress) {
                        scheduleTopRowCategoryProgressAfterMetrics();
                    }
                    if (stickyMiniSession) {
                        scheduleStickyProgressMiniReleaseForMetricsAnimation(stickyMiniSession);
                        stickyMiniSession = null;
                    }
                }
            });
            complete({
                hasCountChanges: hasCountChanges,
                hasCategoryProgressChanges: !!hasCategoryProgressChanges
            });
        }).fail(function () {
            if (metricsLoadingToken !== summaryMetricsLoadingToken) { return; }
            finishMetricsLoading();
            categoryProgressHoldForMetrics = false;
            clearInitialWordsetCardProgressLoading();
            if (stickyMiniSession) {
                releaseStickyProgressMiniForMetricsAnimation(stickyMiniSession, { immediate: true });
                stickyMiniSession = null;
            }
            complete({ hasCountChanges: false, failed: true });
        }).always(() => finishStarUpdate?.());
    }

    function getRecommendedPreviewItems(next, limit) {
        const max = Math.max(1, parseInt(limit, 10) || 2);
        if (!next || typeof next !== 'object') { return []; }

        const ids = uniqueIntList(next.category_ids || []);
        const out = [];
        const seen = {};

        function pushImage(url, altText) {
            if (out.length >= max) { return; }
            const imageUrl = String(url || '').trim();
            if (!imageUrl) { return; }
            const key = 'img:' + imageUrl;
            if (seen[key]) { return; }
            seen[key] = true;
            out.push({
                type: 'image',
                url: imageUrl,
                alt: String(altText || '')
            });
        }

        function pushText(labelText) {
            if (out.length >= max) { return; }
            const label = String(labelText || '').trim();
            if (!label) { return; }
            const key = 'txt:' + label.toLowerCase();
            if (seen[key]) { return; }
            seen[key] = true;
            out.push({
                type: 'text',
                label: label
            });
        }

        ids.forEach(function (id) {
            if (out.length >= max) { return; }
            const cat = getCategoryById(id);
            if (!cat || !Array.isArray(cat.preview) || !cat.preview.length) { return; }
            cat.preview.forEach(function (item) {
                if (out.length >= max) { return; }
                const source = (item && typeof item === 'object') ? item : {};
                const type = String(source.type || '').toLowerCase() === 'image' ? 'image' : 'text';
                if (type === 'image') {
                    pushImage(source.url, source.alt);
                    return;
                }
                pushText(source.label);
            });
        });

        if (out.length < max) {
            ids.forEach(function (id) {
                if (out.length >= max) { return; }
                pushText(getCategoryLabel(id));
            });
        }

        return out;
    }

    function renderNextPreview(next) {
        if (!$nextPreview.length) { return; }

        const previewSlotCount = getPreviewSlotCountForCategoryIds(next && next.category_ids, 2);
        const textOnlyLayout = previewSlotCount === 1;
        const preview = getRecommendedPreviewItems(next, previewSlotCount);
        const slots = [];

        $nextPreview.toggleClass('ll-wordset-next-card__preview--text-only', textOnlyLayout);

        preview.forEach(function (item) {
            const source = (item && typeof item === 'object') ? item : {};
            if (String(source.type || '') === 'image' && String(source.url || '') !== '') {
                slots.push(
                    '<span class="ll-wordset-next-thumb ll-wordset-next-thumb--image">'
                    + '<img src="' + escapeHtml(String(source.url || '')) + '" alt="" loading="lazy" decoding="async" fetchpriority="low" />'
                    + '</span>'
                );
                return;
            }

            const label = String(source.label || '').trim();
            if (label) {
                slots.push(
                    '<span class="ll-wordset-next-thumb ll-wordset-next-thumb--text'
                    + (textOnlyLayout ? ' ll-wordset-next-thumb--text-only' : '')
                    + '">'
                    + '<span class="ll-wordset-next-thumb__text" dir="auto">' + escapeHtml(label) + '</span>'
                    + '</span>'
                );
            }
        });

        $nextPreview.html(slots.join(''));
        scheduleWordsetTextPreviewRefit(0, $nextPreview[0]);
    }

    function setNextCardText(primaryText, secondaryText) {
        if (!$nextText.length) { return; }
        const primary = String(primaryText || '').trim();
        const secondary = String(secondaryText || '').trim();
        if (!primary && !secondary) {
            $nextText.empty();
            return;
        }
        if (secondary) {
            $nextText.html(
                '<span class="ll-wordset-next-card__line" dir="auto">' + escapeHtml(primary) + '</span>'
                + '<span class="ll-wordset-next-card__line ll-wordset-next-card__line--muted" dir="auto">' + escapeHtml(secondary) + '</span>'
            );
            return;
        }
        $nextText.html('<span class="ll-wordset-next-card__line" dir="auto">' + escapeHtml(primary) + '</span>');
    }

    function setNextCardLoadingSkeletonText() {
        if (!$nextText.length) { return; }
        $nextText.html(
            '<span class="ll-wordset-next-card__line ll-wordset-next-card__line--skeleton ll-wordset-next-card__line--skeleton-primary" aria-hidden="true"></span>'
            + '<span class="ll-wordset-next-card__line ll-wordset-next-card__line--skeleton ll-wordset-next-card__line--skeleton-secondary" aria-hidden="true"></span>'
        );
    }

    function clearNextCardLoadingSkeletonWidths() {
        if (!$nextText.length) { return; }
        $nextText.css('--ll-wordset-next-skeleton-primary-width', '');
        $nextText.css('--ll-wordset-next-skeleton-secondary-width', '');
    }

    function setNextCardLoadingSkeletonWidths() {
        if (!$nextCard.length || !$nextText.length) { return; }
        const cardEl = $nextCard[0];
        const textEl = $nextText[0];
        if (!cardEl || !textEl || !cardEl.getBoundingClientRect || !textEl.getBoundingClientRect) {
            clearNextCardLoadingSkeletonWidths();
            return;
        }

        const cardRect = cardEl.getBoundingClientRect();
        const textRect = textEl.getBoundingClientRect();
        if (!cardRect.width || !textRect.width) {
            clearNextCardLoadingSkeletonWidths();
            return;
        }

        const styles = window.getComputedStyle ? window.getComputedStyle(cardEl) : null;
        const paddingRight = styles ? (parseFloat(styles.paddingRight) || 0) : 0;
        const textStart = textRect.left - cardRect.left;
        const availableRaw = cardRect.width - paddingRight - textStart - 10;
        const available = Math.max(48, Math.floor(availableRaw));
        const primary = Math.max(42, Math.floor(available * 0.84));
        const secondary = Math.max(34, Math.floor(Math.min(primary - 10, available * 0.62)));

        $nextText.css('--ll-wordset-next-skeleton-primary-width', String(primary) + 'px');
        $nextText.css('--ll-wordset-next-skeleton-secondary-width', String(secondary) + 'px');
    }

    function buildLoadingNextPreviewMarkup() {
        return '<span class="ll-wordset-next-thumb ll-wordset-next-thumb--empty ll-wordset-next-thumb--loading" aria-hidden="true"></span>'
            + '<span class="ll-wordset-next-thumb ll-wordset-next-thumb--empty ll-wordset-next-thumb--loading" aria-hidden="true"></span>';
    }

    function clearNextCardTransitionTimers() {
        if (nextCardRevealTimer) {
            clearTimeout(nextCardRevealTimer);
            nextCardRevealTimer = null;
        }
        if (nextCardWidthReleaseTimer) {
            clearTimeout(nextCardWidthReleaseTimer);
            nextCardWidthReleaseTimer = null;
        }
    }

    function lockNextCardDimensions() {
        if (!$nextCard.length) { return; }
        const shellWidth = Math.ceil(($nextShell.length ? $nextShell.outerWidth() : 0) || $nextCard.outerWidth() || 0);
        const cardHeight = Math.ceil($nextCard.outerHeight() || 0);

        if ($nextShell.length && shellWidth > 0) {
            $nextShell
                .attr('data-ll-wordset-next-lock', '1')
                .attr('data-ll-wordset-next-lock-width', String(shellWidth))
                .addClass('is-dimension-locked')
                .css({
                    width: String(shellWidth) + 'px',
                    minWidth: String(shellWidth) + 'px',
                    maxWidth: String(shellWidth) + 'px'
                });
        }
        if (cardHeight > 0) {
            $nextCard.css('min-height', String(cardHeight) + 'px');
        }
        $nextCard.css({
            width: '100%',
            maxWidth: '100%'
        });
    }

    function measureNaturalNextCardWidth() {
        if (!$nextCard.length) { return 0; }
        const $probe = $nextCard.clone(false);
        $probe
            .removeClass('is-loading')
            .css({
                position: 'absolute',
                visibility: 'hidden',
                left: '-9999px',
                top: '-9999px',
                width: 'auto',
                maxWidth: 'none',
                minWidth: '0',
                minHeight: '0',
                display: 'inline-flex'
            });
        $('body').append($probe);
        const naturalWidth = Math.ceil($probe.outerWidth() || 0);
        $probe.remove();
        return naturalWidth;
    }

    function triggerNextCardReadyPulse() {
        if (!$nextShell.length) { return; }
        $nextShell.removeClass('is-ready-pulse');
        try { void $nextShell[0].offsetWidth; } catch (_) { /* no-op */ }
        $nextShell.addClass('is-ready-pulse');
        clearNextCardTransitionTimers();
        nextCardRevealTimer = setTimeout(function () {
            $nextShell.removeClass('is-ready-pulse');
            nextCardRevealTimer = null;
        }, 380);
    }

    function releaseNextCardDimensionLockWithMotion() {
        if (!$nextShell.length || !$nextCard.length) { return; }
        if (String($nextShell.attr('data-ll-wordset-next-lock') || '') !== '1') { return; }

        const lockedWidth = parseInt($nextShell.attr('data-ll-wordset-next-lock-width') || '0', 10) || 0;
        const parentWidth = Math.ceil(($nextShell.parent().innerWidth && $nextShell.parent().innerWidth()) || 0);
        const isNearParentWidth = parentWidth > 0 && lockedWidth >= (parentWidth - 2);
        const naturalWidthRaw = measureNaturalNextCardWidth();
        const naturalWidth = (parentWidth > 0)
            ? Math.min(naturalWidthRaw || lockedWidth, parentWidth)
            : (naturalWidthRaw || lockedWidth);

        const finalizeUnlock = function () {
            clearNextCardTransitionTimers();
            $nextShell
                .removeClass('is-width-transition is-dimension-locked')
                .removeAttr('data-ll-wordset-next-lock')
                .removeAttr('data-ll-wordset-next-lock-width')
                .css({
                    width: '',
                    minWidth: '',
                    maxWidth: ''
                });
            $nextCard.css({
                width: '',
                maxWidth: '',
                minWidth: '',
                minHeight: ''
            });
            triggerNextCardReadyPulse();
        };

        if (!lockedWidth || !naturalWidth || isNearParentWidth || Math.abs(naturalWidth - lockedWidth) < 2) {
            finalizeUnlock();
            return;
        }

        clearNextCardTransitionTimers();
        $nextShell
            .addClass('is-width-transition')
            .css({
                width: String(lockedWidth) + 'px',
                minWidth: '',
                maxWidth: ''
            });
        try { void $nextShell[0].offsetWidth; } catch (_) { /* no-op */ }
        $nextShell.css('width', String(naturalWidth) + 'px');
        nextCardWidthReleaseTimer = setTimeout(finalizeUnlock, 280);
    }

    function clearNextCardLoadingState(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const preserveLock = !!opts.preserveLock;
        clearNextCardLoadingSkeletonWidths();
        if ($nextShell.length) {
            $nextShell.removeClass('is-loading').removeAttr('aria-busy');
            if (!preserveLock) {
                clearNextCardTransitionTimers();
                $nextShell
                    .removeClass('is-dimension-locked is-width-transition is-ready-pulse')
                    .removeAttr('data-ll-wordset-next-lock')
                    .removeAttr('data-ll-wordset-next-lock-width')
                    .css({
                        width: '',
                        minWidth: '',
                        maxWidth: ''
                    });
            }
        }
        if ($nextCard.length) {
            $nextCard.removeClass('is-loading');
            if (preserveLock) {
                $nextCard.css({
                    width: '100%',
                    maxWidth: '100%',
                    minWidth: ''
                });
            } else {
                $nextCard.css({
                    minWidth: '',
                    minHeight: '',
                    width: '',
                    maxWidth: ''
                });
            }
        }
        if ($nextRemove.length) {
            $nextRemove.removeClass('is-loading');
        }
    }

    function setNextCardLoadingState(options) {
        if (!$nextCard.length) { return; }
        const opts = (options && typeof options === 'object') ? options : {};
        const lockDimensions = !!opts.lockDimensions;
        const loadingText = String(i18n.nextLoading || '');
        clearNextCardTransitionTimers();
        if (lockDimensions) {
            lockNextCardDimensions();
        } else if ($nextShell.length) {
            $nextShell
                .removeAttr('data-ll-wordset-next-lock')
                .removeAttr('data-ll-wordset-next-lock-width')
                .removeClass('is-dimension-locked is-width-transition is-ready-pulse')
                .css({ width: '', minWidth: '', maxWidth: '' });
            $nextCard.css({ width: '', maxWidth: '', minHeight: '' });
        }
        if ($nextShell.length) {
            $nextShell.addClass('is-loading').attr('aria-busy', 'true');
        }
        $nextCard
            .addClass('is-loading is-disabled')
            .attr('aria-disabled', 'true')
            .prop('disabled', true)
            .attr('aria-label', loadingText);
        setNextCardLoadingSkeletonText();
        if ($nextIcon.length) {
            $nextIcon.html(getLoadingModeIconMarkup('ll-vocab-lesson-mode-icon'));
        }
        if ($nextPreview.length) {
            $nextPreview.removeClass('ll-wordset-next-card__preview--text-only');
            $nextPreview.html(buildLoadingNextPreviewMarkup());
        }
        if ($nextCount.length) {
            $nextCount.prop('hidden', true).text('');
        }
        if ($nextRemove.length) {
            $nextRemove
                .prop('hidden', false)
                .prop('disabled', true)
                .removeClass('is-loading');
        }
        if (window.requestAnimationFrame) {
            window.requestAnimationFrame(function () {
                setNextCardLoadingSkeletonWidths();
            });
        } else {
            setNextCardLoadingSkeletonWidths();
        }
    }

    function renderNextCard() {
        if (!$nextCard.length || !$nextText.length) { return; }
        const releaseLockedDimensions = $nextShell.length && String($nextShell.attr('data-ll-wordset-next-lock') || '') === '1';
        clearNextCardLoadingState({ preserveLock: releaseLockedDimensions });
        const selectionActive = hasActiveCategorySelection();
        if (selectionActive) {
            $nextCard
                .addClass('is-disabled')
                .attr('aria-disabled', 'true')
                .prop('disabled', true);
            if ($nextCount.length) {
                $nextCount.prop('hidden', true).text('');
            }
            if ($nextRemove.length) {
                $nextRemove.prop('hidden', true).prop('disabled', true).attr('data-queue-id', '');
            }
            if (releaseLockedDimensions) {
                releaseNextCardDimensionLockWithMotion();
            }
            return;
        }

        const next = resolvePreferredNextActivity();
        if (!next || !next.mode) {
            $nextCard.addClass('is-disabled').attr('aria-disabled', 'true').prop('disabled', true);
            setNextCardText('', '');
            $nextCard.attr('aria-label', String(i18n.nextLoading || ''));
            if ($nextIcon.length) {
                $nextIcon.empty();
            }
            if ($nextCount.length) {
                $nextCount.prop('hidden', true).text('');
            }
            if ($nextRemove.length) {
                $nextRemove.prop('hidden', true).prop('disabled', true).attr('data-queue-id', '');
            }
            renderNextPreview(null);
            if (releaseLockedDimensions) {
                releaseNextCardDimensionLockWithMotion();
            }
            return;
        }

        const categoryText = activityCategoryText(next);
        const modeText = modeLabel(next.mode);
        const wordCount = uniqueIntList(next.session_word_ids || []).length;
        const queueId = resolveQueueIdForActivity(next);
        const template = wordCount > 0
            ? (i18n.nextReady || '')
            : (i18n.nextReadyNoCount || '');
        const message = formatTemplate(template, [modeText, categoryText, wordCount]);

        $nextCard
            .removeClass('is-disabled')
            .attr('aria-disabled', 'false')
            .prop('disabled', false);
        setNextCardText(modeText, categoryText);
        $nextCard.attr('aria-label', message);
        if ($nextIcon.length) {
            $nextIcon.html(getModeIconMarkup(next.mode, 'll-vocab-lesson-mode-icon'));
        }
        if ($nextCount.length) {
            if (wordCount > 0) {
                $nextCount
                    .prop('hidden', false)
                    .text(String(wordCount))
                    .attr('title', formatTemplate(i18n.queueWordCount || '', [wordCount]));
            } else {
                $nextCount.prop('hidden', true).text('');
            }
        }
        if ($nextRemove.length) {
            $nextRemove
                .prop('hidden', false)
                .prop('disabled', !queueId)
                .attr('data-queue-id', queueId);
        }
        renderNextPreview(next);
        if (releaseLockedDimensions) {
            releaseNextCardDimensionLockWithMotion();
        }
    }

    function renderSettingsQueue() {
        if (!$settingsQueueList.length) { return; }
        $settingsQueueList.empty();
        const queue = normalizeRecommendationQueue(recommendationQueue || []);
        recommendationQueue = queue.slice();
        if (!queue.length) {
            if ($settingsQueueEmpty.length) {
                $settingsQueueEmpty.prop('hidden', false).text(i18n.queueEmpty || '');
            }
            $settingsQueueList.css('--ll-wordset-queue-item-width', '');
            return;
        }

        queue.forEach(function (activity) {
            const item = normalizeNextActivity(activity);
            if (!item || !item.mode) { return; }
            const queueId = String(activity.queue_id || item.queue_id || '');
            const categoryText = activityCategoryText(item);
            const wordCount = uniqueIntList(item.session_word_ids || []).length;

            const $row = $('<li>', {
                class: 'll-wordset-queue-item',
                'data-ll-wordset-queue-item': '',
                'data-queue-id': queueId
            });
            $('<span>', {
                class: 'll-wordset-queue-item__mode ll-wordset-card__quiz-btn',
                html: getModeIconMarkup(item.mode, 'll-wordset-card__quiz-icon')
            }).appendTo($row);

            const previewItems = getQueuePreviewItems(item.category_ids || [], 2);
            const $preview = $('<span>', {
                class: 'll-wordset-queue-item__preview',
                'aria-hidden': 'true'
            });
            for (let idx = 0; idx < 2; idx += 1) {
                const preview = previewItems[idx] || null;
                if (preview && preview.type === 'image' && preview.url) {
                    const $thumbImage = $('<span>', { class: 'll-wordset-queue-thumb ll-wordset-queue-thumb--image' });
                    $('<img>', {
                        src: String(preview.url),
                        alt: '',
                        loading: 'lazy',
                        decoding: 'async',
                        fetchpriority: 'low'
                    }).appendTo($thumbImage);
                    $preview.append($thumbImage);
                    continue;
                }
                if (preview && preview.type === 'text') {
                    const $thumbText = $('<span>', { class: 'll-wordset-queue-thumb ll-wordset-queue-thumb--text' });
                    $('<span>', {
                        class: 'll-wordset-queue-thumb__text',
                        text: String(preview.label || '')
                    }).appendTo($thumbText);
                    $preview.append($thumbText);
                    continue;
                }
                $preview.append($('<span>', { class: 'll-wordset-queue-thumb ll-wordset-queue-thumb--empty' }));
            }
            $row.append($preview);

            const $text = $('<span>', { class: 'll-wordset-queue-item__text' });
            $('<span>', {
                class: 'll-wordset-queue-item__line',
                text: modeLabel(item.mode)
            }).appendTo($text);
            $('<span>', {
                class: 'll-wordset-queue-item__line ll-wordset-queue-item__line--muted',
                text: categoryText
            }).appendTo($text);
            $row.append($text);

            if (wordCount > 0) {
                $('<span>', {
                    class: 'll-wordset-queue-item__count',
                    text: String(wordCount),
                    title: formatTemplate(i18n.queueWordCount || '', [wordCount])
                }).appendTo($row);
            }

            $('<button>', {
                type: 'button',
                class: 'll-wordset-queue-item__remove',
                'data-ll-wordset-queue-remove': '',
                'data-queue-id': queueId,
                'aria-label': i18n.queueRemove || ''
            }).append($('<span>', { 'aria-hidden': 'true', text: '×' })).appendTo($row);
            $settingsQueueList.append($row);
        });

        if ($settingsQueueEmpty.length) {
            $settingsQueueEmpty.prop('hidden', true);
        }
        scheduleUniformQueueItemWidth();
    }

    function syncSettingsButtons() {
        const selectedFocus = normalizePriorityFocus(goals.priority_focus || '');
        const selectionPriorityFocus = getSelectionPriorityFilterFocus();
        const selectionPriorityLabelText = selectionPriorityOnlyLabel(selectionPriorityFocus);
        $root.find('[data-ll-wordset-priority-focus]').each(function () {
            const value = String($(this).attr('data-ll-wordset-priority-focus') || '');
            const active = normalizePriorityFocus(value) === selectedFocus && selectedFocus !== '';
            $(this).toggleClass('active', active).attr('aria-pressed', active ? 'true' : 'false');
        });

        $root.find('[data-ll-wordset-transition]').each(function () {
            const speed = String($(this).attr('data-ll-wordset-transition') || 'slow');
            const active = (speed === 'fast') ? !!state.fast_transitions : !state.fast_transitions;
            $(this).toggleClass('active', active).attr('aria-pressed', active ? 'true' : 'false');
        });

        const enabledModes = uniqueModeList(goals.enabled_modes || []);
        const genderAvailableForWordset = wordsetHasGenderSupport();
        $root.find('[data-ll-wordset-goal-mode]').each(function () {
            const $btn = $(this);
            const mode = normalizeMode($btn.attr('data-ll-wordset-goal-mode') || '');
            const available = !!mode && (mode !== 'gender' || genderAvailableForWordset);
            const active = available && enabledModes.indexOf(mode) !== -1;
            $btn
                .toggleClass('active', active)
                .toggleClass('is-unavailable', !available)
                .attr('aria-pressed', active ? 'true' : 'false')
                .prop('disabled', !available)
                .attr('aria-disabled', available ? 'false' : 'true');
        });

        const newOnly = selectionFilter === 'new' && selectionPriorityFocus !== 'new';
        const priorityOnly = !!selectionPriorityFocus && selectionFilter === selectionPriorityFocus;
        $selectionNewToggle.prop('checked', newOnly);
        $selectionNewWrap.toggleClass('is-active', newOnly);
        $selectionPriorityToggle.prop('checked', priorityOnly);
        $selectionPriorityWrap
            .toggleClass('is-active', priorityOnly)
            .toggleClass('ll-wordset-selection-bar__priority-toggle--new', selectionPriorityFocus === 'new')
            .toggleClass('ll-wordset-selection-bar__priority-toggle--studied', selectionPriorityFocus === 'studied')
            .toggleClass('ll-wordset-selection-bar__priority-toggle--learned', selectionPriorityFocus === 'learned')
            .attr('aria-label', selectionPriorityLabelText || '');
        if ($selectionPriorityIcon.length) {
            $selectionPriorityIcon.html(selectionPriorityIconMarkup(selectionPriorityFocus));
        }
        if ($selectionPriorityLabel.length) {
            $selectionPriorityLabel.text(selectionPriorityLabelText);
        }
        $selectionStarredToggle.prop('checked', selectionFilter === 'starred');
        $selectionStarredWrap.toggleClass('is-active', selectionFilter === 'starred');
        $selectionStarredIcon.text(selectionFilter === 'starred' ? '★' : '☆');
        if ($selectionStarredLabel.length) {
            $selectionStarredLabel.text(i18n.selectionStarredOnly || '');
        }
        $selectionHardToggle.prop('checked', selectionFilter === 'hard');
        $selectionHardWrap.toggleClass('is-active', selectionFilter === 'hard');
        if ($selectionHardIcon.length) {
            $selectionHardIcon.html(hardWordsIconSvgMarkup());
        }
        if ($selectionHardLabel.length) {
            $selectionHardLabel.text(i18n.selectionHardOnly || '');
        }
    }

    function focusChoiceFromGoals() {
        return normalizePriorityFocus(goals.priority_focus || '');
    }

    function applyFocusChoice(choice) {
        const selected = normalizePriorityFocus(choice);
        goals.priority_focus = selected;
        goals.prioritize_new_words = selected === 'new';
        goals.prioritize_studied_words = selected === 'studied';
        goals.prioritize_learned_words = selected === 'learned';
        goals.prefer_starred_words = selected === 'starred';
        goals.prefer_hard_words = selected === 'hard';
    }

    function renderSelectionBar() {
        if (!$selectionBar.length) { return; }

        const selectedIds = uniqueIntList(selectedCategoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        selectedCategoryIds = selectedIds.slice();

        const categoryCount = selectedIds.length;
        const active = categoryCount > 0;
        $root.toggleClass('ll-wordset-selection-active', active);
        syncSelectAllButton();
        scheduleSelectAllAlignment();

        if (!active) {
            $selectionBar.prop('hidden', true);
            if ($selectionText.length) {
                $selectionText.text(i18n.selectionLabel || '');
            }
            selectionFilter = '';
            $selectionNewWrap.add($selectionPriorityWrap).add($selectionStarredWrap).add($selectionHardWrap).prop('hidden', true);
            syncSelectionModeButtons();
            syncSettingsButtons();
            syncPrimaryActionState();
            renderNextCard();
            return;
        }

        const metrics = buildSelectionWordMetrics(selectedIds);
        const selectionPriorityFocus = getSelectionPriorityFilterFocus();
        const filteredMinimumWords = getSelectionFilteredMinimumWordCount();
        // Selection filters are user-specific and should stay unavailable for guests.
        const showNewOnly = isLoggedIn && metrics.new > 0;
        const showPriorityOnly = selectionPriorityFocus === 'new' ? showNewOnly : isLoggedIn
            && selectionPriorityFocus !== ''
            && getSelectionPriorityMetricCount(metrics, selectionPriorityFocus) >= filteredMinimumWords;
        const showStarredOnly = allowStars && isLoggedIn && metrics.starred >= filteredMinimumWords;
        const showHardOnly = isLoggedIn && metrics.hard >= Math.max(5, getSelectionMinimumWordCount());

        // The priority control already represents New when that is the saved focus.
        $selectionNewWrap.prop('hidden', !showNewOnly || selectionPriorityFocus === 'new');
        $selectionPriorityWrap.prop('hidden', !showPriorityOnly);
        $selectionStarredWrap.prop('hidden', !showStarredOnly);
        $selectionHardWrap.prop('hidden', !showHardOnly);
        const filterAvailable = (selectionFilter === 'new' && showNewOnly)
            || (selectionFilter === selectionPriorityFocus && showPriorityOnly)
            || (selectionFilter === 'starred' && showStarredOnly)
            || (selectionFilter === 'hard' && showHardOnly);
        if (!filterAvailable) {
            selectionFilter = '';
        }

        const effectiveWordCount = getSelectionEffectiveWordCount(metrics);
        $selectionBar.prop('hidden', false);
        if ($selectionText.length) {
            const template = (effectiveWordCount === 1 && i18n.selectionOneWord) || i18n.selectionWordsOnly || '';
            $selectionText.text(formatTemplate(template, [effectiveWordCount]));
        }
        syncSelectionModeButtons({
            categoryIds: selectedIds,
            effectiveWordCount: effectiveWordCount,
            totalWordCount: Math.max(0, parseInt(metrics.total, 10) || 0)
        });
        syncSettingsButtons();
        syncPrimaryActionState();
    }

    function syncSelectionModeButtons(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const ids = uniqueIntList(opts.categoryIds || selectedCategoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        const hasSelection = ids.length > 0;
        const allowGender = selectionHasGenderSupport(ids);
        const effectiveWordCount = Math.max(0, parseInt(opts.effectiveWordCount, 10) || 0);
        const totalWordCount = Math.max(0, parseInt(opts.totalWordCount, 10) || effectiveWordCount);
        const newOnly = selectionFilter === 'new';
        const hasEnoughWords = effectiveWordCount >= (newOnly ? 1 : getSelectionMinimumWordCount());
        const isUnfilteredLearningCategory = ids.length === 1
            && categorySupportsMode('learning', ids[0])
            && !selectionFilter;
        const hasEnoughLearningWords = hasEnoughWords
            && (newOnly || isUnfilteredLearningCategory || totalWordCount >= LEARNING_MIN_CHUNK_SIZE);

        $root.find('[data-ll-wordset-selection-mode]').each(function () {
            const $btn = $(this);
            const mode = normalizeMode($btn.attr('data-mode') || '');
            if (mode === 'listening' || mode === 'self-check') {
                const supported = ids.some(function (id) { return categorySupportsMode(mode, id); });
                $btn.prop('hidden', !supported).toggle(!hasSelection || supported);
            }
            const disabled = !hasSelection ||
                !hasEnoughWords ||
                (mode === 'learning' && !hasEnoughLearningWords) ||
                (mode === 'gender' && !allowGender);
            $btn
                .prop('disabled', disabled)
                .attr('aria-disabled', disabled ? 'true' : 'false')
                .toggleClass('is-disabled', disabled);
            if (mode === 'gender') {
                $btn.toggleClass('is-unavailable', hasSelection && !allowGender);
            }
        });
    }

    function clearCategorySelection(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        selectedCategoryIds = [];
        curriculum?.clearLevelSelection();
        $root.find('[data-ll-wordset-select]').prop('checked', false);
        renderSelectionBar();
        if (opts.refreshRecommendation) {
            refreshRecommendation({ forceRefresh: true });
        }
    }

    function removeHiddenCategoryFromSelection(catId) {
        const id = parseInt(catId, 10) || 0;
        if (!id) { return; }
        selectedCategoryIds = uniqueIntList((selectedCategoryIds || []).filter(function (value) {
            return value !== id;
        }));
        $root.find('[data-ll-wordset-select][value="' + id + '"]').prop('checked', false);
    }

    function getRecommendationScopeIds() {
        return getVisibleCategoryIds();
    }

    function refreshRecommendation(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (curriculum && !opts.explicitActivity) return $.Deferred().resolve(null).promise();
        const preferredMode = normalizeMode(opts.preferredMode || '');
        const forceRefresh = !!opts.forceRefresh;
        const isRequestCurrent = typeof opts.isRequestCurrent === 'function'
            ? opts.isRequestCurrent
            : function () { return true; };
        const onRequest = typeof opts.onRequest === 'function' ? opts.onRequest : null;
        if (!isLoggedIn || !ajaxUrl || !nonce) {
            renderNextCard();
            return $.Deferred().resolve(null).promise();
        }
        const payload = {
            action: 'll_user_study_recommendation',
            nonce: nonce,
            wordset_id: wordsetId,
            category_ids: getRecommendationScopeIds(),
            refresh: forceRefresh ? 1 : 0
        };
        if (preferredMode) {
            payload.preferred_mode = preferredMode;
        }
        const request = $.post(ajaxUrl, payload);
        if (onRequest) {
            onRequest(request);
        }
        return request.done(function (res) {
            if (isRequestCurrent() && res && res.success && res.data) {
                applyRecommendationPayload(res.data, { preferredMode: preferredMode });
            }
        });
    }

    function cancelFlashcardLaunch(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const request = flashcardLaunchRequest;
        const shouldCancelProgressLaunch = flashcardLaunchOwner === 'progress' && !opts.skipProgressCleanup;
        flashcardLaunchToken += 1;
        flashcardLaunchRequest = null;
        flashcardLaunchOwner = '';
        if (pendingFlashcardAssetUi) closeFlashcardLaunchLoadingState(pendingFlashcardAssetUi);
        if (shouldCancelProgressLaunch) {
            cancelProgressSelectionLaunch({ skipFlashcardLaunchCancel: true });
        }
        if (request && typeof request.abort === 'function') {
            try { request.abort(); } catch (_) { /* no-op */ }
        }
    }

    function beginFlashcardLaunch(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        cancelFlashcardLaunch();
        flashcardLaunchOwner = String(opts.owner || '');
        return flashcardLaunchToken;
    }

    function flashcardLaunchIsCurrent(token) {
        return token === flashcardLaunchToken;
    }

    function trackFlashcardLaunchRequest(token, request) {
        if (!flashcardLaunchIsCurrent(token)) {
            if (request && typeof request.abort === 'function') {
                try { request.abort(); } catch (_) { /* no-op */ }
            }
            return;
        }
        flashcardLaunchRequest = request;
        if (request && typeof request.always === 'function') {
            request.always(function () {
                clearFlashcardLaunchRequest(token, request);
            });
        }
    }

    function clearFlashcardLaunchRequest(token, request) {
        if (
            flashcardLaunchIsCurrent(token)
            && (!request || flashcardLaunchRequest === request)
        ) {
            flashcardLaunchRequest = null;
        }
    }

    function finishFlashcardLaunch(token) {
        if (flashcardLaunchIsCurrent(token)) {
            flashcardLaunchOwner = '';
        }
    }

    function ensureWordsForCategories(categoryIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const ids = uniqueIntList(categoryIds || []);
        const candidateWordIds = uniqueIntList(opts.sessionWordIds || opts.session_word_ids || opts.candidateWordIds || opts.candidate_word_ids || []);
        const rejectOnFailure = !!opts.rejectOnFailure;
        const onRequest = typeof opts.onRequest === 'function' ? opts.onRequest : null;
        const parsedRequestTimeoutMs = parseInt(opts.requestTimeoutMs, 10);
        const requestTimeoutMs = Number.isFinite(parsedRequestTimeoutMs) && parsedRequestTimeoutMs > 0
            ? Math.max(250, Math.min(120000, parsedRequestTimeoutMs))
            : 0;
        const isRequestCurrent = typeof opts.isRequestCurrent === 'function'
            ? opts.isRequestCurrent
            : function () { return true; };
        const rejectStaleRequest = function () {
            const stale = $.Deferred();
            stale.reject({ status: 0, llToolsLaunchCanceled: true }, 'abort', 'abort');
            return stale.promise();
        };
        if (!ids.length) {
            return $.Deferred().resolve(wordsByCategory).promise();
        }

        const missing = ids.filter(function (id) {
            if (candidateWordIds.length) {
                const cached = candidateScopedWordsByCategory[candidateScopedWordsKey(id, candidateWordIds)];
                return !Array.isArray(cached) || (opts.includeOptionPool !== false && cached.includesOptionPool === false);
            }
            return !Array.isArray(wordsByCategory[id]);
        });
        if (!missing.length) {
            return $.Deferred().resolve(wordsByCategory).promise();
        }

        if (!ajaxUrl) {
            return $.Deferred().resolve(wordsByCategory).promise();
        }

        {
            const publicWarmingMaxRetries = 2;
            const payloadWarmingMaxRetries = 60;
            const transportMaxRetries = 2;
            const publicRetryDelayMs = function (xhr) {
                let retryAfter = 0;
                const responseData = xhr
                    && xhr.responseJSON
                    && xhr.responseJSON.data
                    && typeof xhr.responseJSON.data === 'object'
                    ? xhr.responseJSON.data
                    : {};
                retryAfter = Number(responseData.retry_after || 0);
                if (!(retryAfter > 0) && xhr && typeof xhr.getResponseHeader === 'function') {
                    retryAfter = Number(xhr.getResponseHeader('Retry-After') || 0);
                }
                return Math.max(250, Math.min(5000, retryAfter > 0 ? retryAfter * 1000 : 1000));
            };
            const transportRetryDelayMs = function (xhr, attempt) {
                let retryAfter = 0;
                if (xhr && typeof xhr.getResponseHeader === 'function') {
                    retryAfter = Number(xhr.getResponseHeader('Retry-After') || 0);
                }
                if (retryAfter > 0) {
                    return Math.max(250, Math.min(5000, retryAfter * 1000));
                }
                return Math.min(3000, 500 * Math.pow(2, Math.max(0, parseInt(attempt, 10) || 0)));
            };
            const isTransientTransportFailure = function (xhr, textStatus) {
                if (xhr && xhr.llToolsLaunchCanceled) {
                    return false;
                }
                const statusText = String(textStatus || '').toLowerCase();
                if (statusText === 'abort') {
                    return false;
                }
                if (statusText === 'timeout' || statusText === 'parsererror') {
                    return true;
                }
                const status = Number(xhr && xhr.status);
                return status === 0 || [408, 425, 500, 502, 503, 504].indexOf(status) !== -1;
            };
            const waitForPublicRetry = function (delayMs) {
                const delay = $.Deferred();
                window.setTimeout(function () {
                    if (isRequestCurrent()) {
                        delay.resolve();
                    } else {
                        delay.reject({ status: 0, llToolsLaunchCanceled: true }, 'abort', 'abort');
                    }
                }, delayMs);
                return delay.promise();
            };
            const requestPublicCategory = function (payload, attempt, accumulatedRows, restartCount, transportAttempt) {
                if (!isRequestCurrent()) {
                    return rejectStaleRequest();
                }
                const attemptNumber = Math.max(0, parseInt(attempt, 10) || 0);
                const transportAttemptNumber = Math.max(0, parseInt(transportAttempt, 10) || 0);
                const rows = Array.isArray(accumulatedRows) ? accumulatedRows : [];
                const restarts = Math.max(0, parseInt(restartCount, 10) || 0);
                const rawRequest = $.post(ajaxUrl, payload);
                const request = requestTimeoutMs > 0
                    ? applySelectionLaunchRequestDeadline(rawRequest, requestTimeoutMs)
                    : rawRequest;
                if (onRequest) {
                    onRequest(request);
                }
                return request.then(function (res) {
                    if (!isRequestCurrent()) {
                        return rejectStaleRequest();
                    }
                    if (
                        res
                        && res.success
                        && res.data
                        && typeof res.data === 'object'
                        && !Array.isArray(res.data)
                        && Array.isArray(res.data.rows)
                    ) {
                        const mergedRows = rows.concat(res.data.rows);
                        const nextCursor = String(res.data.next_cursor || '').trim();
                        if (nextCursor) {
                            const nextPayload = Object.assign({}, payload, { cursor: nextCursor });
                            return requestPublicCategory(nextPayload, 0, mergedRows, restarts, 0);
                        }
                        return {
                            success: true,
                            data: mergedRows
                        };
                    }
                    return res;
                }, function (xhr, textStatus) {
                    if (!isRequestCurrent()) {
                        return rejectStaleRequest();
                    }
                    const responseData = xhr
                        && xhr.responseJSON
                        && xhr.responseJSON.data
                        && typeof xhr.responseJSON.data === 'object'
                        ? xhr.responseJSON.data
                        : {};
                    const isWarming = Number(xhr && xhr.status) === 429
                        && String(responseData.code || '') === 'cache_warming';
                    const usesMaterializedOptionPool = String(responseData.reason || '') === 'option_pool_materializing';
                    const retryLimit = String(payload.action || '') === 'll_get_flashcard_payload_page'
                        || usesMaterializedOptionPool
                        ? payloadWarmingMaxRetries
                        : publicWarmingMaxRetries;
                    if (isWarming && attemptNumber < retryLimit) {
                        return waitForPublicRetry(publicRetryDelayMs(xhr)).then(function () {
                            return requestPublicCategory(
                                payload,
                                attemptNumber + 1,
                                rows,
                                restarts,
                                transportAttemptNumber
                            );
                        });
                    }
                    if (
                        Number(xhr && xhr.status) === 409
                        && String(responseData.code || '') === 'restart_required'
                        && restarts < 1
                    ) {
                        const restartPayload = Object.assign({}, payload);
                        delete restartPayload.cursor;
                        return requestPublicCategory(restartPayload, 0, [], restarts + 1, 0);
                    }
                    if (
                        isTransientTransportFailure(xhr, textStatus)
                        && transportAttemptNumber < transportMaxRetries
                    ) {
                        return waitForPublicRetry(transportRetryDelayMs(xhr, transportAttemptNumber)).then(function () {
                            return requestPublicCategory(
                                payload,
                                attemptNumber,
                                rows,
                                restarts,
                                transportAttemptNumber + 1
                            );
                        });
                    }

                    const rejected = $.Deferred();
                    rejected.reject(xhr);
                    return rejected.promise();
                });
            };
            // Anonymous category reads share a server lease. Signed-in level quizzes can
            // hydrate two independent lessons together when the mode needs both up front.
            const concurrency = isLoggedIn && opts.parallelLevelReads ? Math.min(2, missing.length) : 1;
            const chains = Array.from({length: concurrency}, () => $.Deferred().resolve().promise());
            missing.forEach(function (categoryId, index) {
                const lane = index % concurrency;
                chains[lane] = chains[lane].then(function () {
                    const cat = getCategoryById(categoryId);
                    if (!cat || !cat.name) {
                        if (!Array.isArray(wordsByCategory[categoryId])) {
                            wordsByCategory[categoryId] = [];
                        }
                        return undefined;
                    }

                    const optionType = String(cat.option_type || cat.mode || 'image');
                    const promptType = String(cat.prompt_type || 'audio');
                    const wordsetSpec = wordsetSlug || String(wordsetId || '');

                    const publicPayload = {
                        action: candidateWordIds.length ? 'll_get_words_by_category' : 'll_get_flashcard_payload_page',
                        category: String(cat.name || ''),
                        category_id: parseInt(cat.id, 10) || categoryId,
                        category_slug: String(cat.slug || ''),
                        display_mode: optionType,
                        wordset: wordsetSpec,
                        wordset_fallback: 0,
                        prompt_type: promptType,
                        option_type: optionType,
                        locale: String(cfg.sortLocale || document.documentElement.lang || ''),
                        page_size: 200
                    };
                    if (candidateWordIds.length) {
                        publicPayload.candidate_word_ids = candidateWordIds.join(',');
                        if (opts.includeOptionPool !== false) {
                            publicPayload.include_option_pool = '1';
                            publicPayload.option_pool_limit = '12';
                        }
                    }

                    return requestPublicCategory(publicPayload, 0, [], 0, 0).then(function (res) {
                        if (res && res.success && Array.isArray(res.data)) {
                            if (candidateWordIds.length) {
                                setCandidateScopedWords(categoryId, candidateWordIds, res.data, opts.includeOptionPool !== false);
                            } else {
                                wordsByCategory[categoryId] = res.data.slice();
                            }
                        } else if (candidateWordIds.length) {
                            if (rejectOnFailure) {
                                delete candidateScopedWordsByCategory[candidateScopedWordsKey(categoryId, candidateWordIds)];
                                const rejected = $.Deferred();
                                rejected.reject(res);
                                return rejected.promise();
                            }
                            setCandidateScopedWords(categoryId, candidateWordIds, []);
                        } else if (rejectOnFailure) {
                            delete wordsByCategory[categoryId];
                            const rejected = $.Deferred();
                            rejected.reject(res);
                            return rejected.promise();
                        } else if (!Array.isArray(wordsByCategory[categoryId])) {
                            wordsByCategory[categoryId] = [];
                        }
                    }, function (xhr) {
                        if (!isRequestCurrent() || (xhr && xhr.llToolsLaunchCanceled)) {
                            return rejectStaleRequest();
                        }
                        if (candidateWordIds.length) {
                            if (rejectOnFailure) {
                                delete candidateScopedWordsByCategory[candidateScopedWordsKey(categoryId, candidateWordIds)];
                            } else {
                                setCandidateScopedWords(categoryId, candidateWordIds, []);
                            }
                        } else if (rejectOnFailure) {
                            delete wordsByCategory[categoryId];
                        } else if (!Array.isArray(wordsByCategory[categoryId])) {
                            wordsByCategory[categoryId] = [];
                        }
                        if (rejectOnFailure) {
                            const rejected = $.Deferred();
                            rejected.reject(xhr);
                            return rejected.promise();
                        }
                        return undefined;
                    });
                });
            });

            // A retry can reuse either completed lane. Wait for both before returning an error.
            let failedRequest;
            let failed = false;
            const settled = chains.map(chain => chain.then(null, xhr => {
                failed = true;
                failedRequest = xhr;
            }));
            return $.when.apply($, settled).then(function () {
                if (!failed) return wordsByCategory;
                const xhr = failedRequest;
                if (!isRequestCurrent() || (xhr && xhr.llToolsLaunchCanceled)) {
                    return rejectStaleRequest();
                }
                if (rejectOnFailure) {
                    const rejected = $.Deferred();
                    rejected.reject(xhr);
                    return rejected.promise();
                }
                return wordsByCategory;
            });
        }
    }

    function requestSelectionLaunchPlan(categoryIds, criteria, mode, options) {
        const ids = uniqueIntList(categoryIds || []);
        const opts = (options && typeof options === 'object') ? options : {};
        const candidateWordIds = uniqueIntList(
            opts.candidateWordIds || opts.candidate_word_ids || []
        );
        if (!isLoggedIn || !ajaxUrl || !nonce || !ids.length) {
            const unavailable = $.Deferred();
            unavailable.reject();
            return unavailable.promise();
        }

        const request = {
            action: 'll_user_study_selection_launch_plan',
            nonce: nonce,
            wordset_id: wordsetId,
            category_ids: ids,
            criteria: normalizePriorityFocus(criteria || ''),
            mode: normalizeMode(mode) || 'practice'
        };
        if (candidateWordIds.length) {
            // Keep the exact selection in one form variable. Array serialization
            // can be truncated by PHP's max_input_vars on large progress queues.
            request.candidate_word_ids = candidateWordIds.join(',');
        }
        if (opts.randomize === true) {
            request.randomize = 1;
        }
        if (request.criteria === 'starred' && request.mode === 'self-check') {
            const tracker = window.LLFlashcards && window.LLFlashcards.ProgressTracker;
            if (tracker && typeof tracker.getPendingWordOutcomeIds === 'function') {
                const recentIds = tracker.getPendingWordOutcomeIds(wordsetId, request.mode, Date.now() - 86400000);
                if (recentIds.length) {
                    request.pending_outcome_word_ids = JSON.stringify(recentIds);
                }
            }
        }

        const parsedRequestTimeoutMs = parseInt(opts.requestTimeoutMs, 10);
        const requestTimeoutMs = Number.isFinite(parsedRequestTimeoutMs) && parsedRequestTimeoutMs > 0
            ? Math.max(250, Math.min(120000, parsedRequestTimeoutMs))
            : 0;
        const rawRequest = $.post(ajaxUrl, request);
        const ajaxRequest = requestTimeoutMs > 0
            ? applySelectionLaunchRequestDeadline(rawRequest, requestTimeoutMs)
            : rawRequest;
        if (typeof opts.onRequest === 'function') {
            opts.onRequest(ajaxRequest);
        }
        return ajaxRequest.then(function (response) {
            const plan = response
                && response.success
                && response.data
                && response.data.plan
                && typeof response.data.plan === 'object'
                ? response.data.plan
                : null;
            if (plan) {
                return plan;
            }
            const invalid = $.Deferred();
            invalid.reject(response);
            return invalid.promise();
        });
    }

    function buildWordIdListsByCategory(categoryIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const ids = uniqueIntList(categoryIds || []);
        const starOnly = !!opts.starOnly;
        const hardOnly = !!opts.hardOnly;
        const criteriaKey = resolveSelectionCriteriaKey(opts);
        const priorityFocus = normalizeSelectionPriorityFilterFocus(criteriaKey);
        const starredLookup = {};
        uniqueIntList(state.starred_word_ids || []).forEach(function (id) {
            starredLookup[id] = true;
        });
        const hardLookup = hardOnly ? buildSelectionHardWordLookup(ids) : {};
        const priorityLookup = priorityFocus ? buildSelectionPriorityWordLookup(ids, priorityFocus) : {};

        const out = {
            categoryIds: ids,
            allByCategory: {},
            filteredByCategory: {},
            totalCountByCategory: {},
            filteredCountByCategory: {},
            allWordIds: [],
            filteredWordIds: []
        };

        const seenAllGlobal = {};
        const seenFilteredGlobal = {};

        ids.forEach(function (categoryId) {
            const rows = Array.isArray(wordsByCategory[categoryId]) ? wordsByCategory[categoryId] : [];
            const allIds = [];
            const filteredIds = [];
            const seenLocal = {};

            rows.forEach(function (word) {
                const wordId = parseInt(word && word.id, 10) || 0;
                if (!wordId || seenLocal[wordId]) { return; }
                seenLocal[wordId] = true;
                allIds.push(wordId);

                if (starOnly && !starredLookup[wordId]) { return; }
                if (hardOnly && !hardLookup[wordId] && !analyticsWordIsDifficult(word)) { return; }
                if (priorityFocus && !priorityLookup[wordId] && !selectionWordMatchesPriorityFocus(word, priorityFocus)) { return; }
                filteredIds.push(wordId);
            });

            out.allByCategory[categoryId] = allIds;
            out.filteredByCategory[categoryId] = filteredIds;
            out.totalCountByCategory[categoryId] = allIds.length;
            out.filteredCountByCategory[categoryId] = filteredIds.length;

            allIds.forEach(function (wordId) {
                if (!seenAllGlobal[wordId]) {
                    seenAllGlobal[wordId] = true;
                    out.allWordIds.push(wordId);
                }
            });
            filteredIds.forEach(function (wordId) {
                if (!seenFilteredGlobal[wordId]) {
                    seenFilteredGlobal[wordId] = true;
                    out.filteredWordIds.push(wordId);
                }
            });
        });

        return out;
    }

    function appendUniqueWordIds(baseWordIds, candidateWordIds, minimumCount) {
        const target = uniqueIntList(baseWordIds || []);
        const limit = Math.max(0, parseInt(minimumCount, 10) || 0);
        if (!limit || target.length >= limit) {
            return target;
        }

        const seen = {};
        target.forEach(function (id) {
            seen[id] = true;
        });

        const candidates = Array.isArray(candidateWordIds) ? candidateWordIds : [];
        for (let idx = 0; idx < candidates.length; idx += 1) {
            const wordId = parseInt(candidates[idx], 10) || 0;
            if (!wordId || seen[wordId]) {
                continue;
            }
            seen[wordId] = true;
            target.push(wordId);
            if (target.length >= limit) {
                break;
            }
        }

        return target;
    }

    function rankCategoryIdsByCounts(categoryIds, options) {
        const ids = uniqueIntList(categoryIds || []);
        if (ids.length < 2) {
            return ids.slice();
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const priorityCounts = (opts.priorityCounts && typeof opts.priorityCounts === 'object') ? opts.priorityCounts : {};
        const totalCounts = (opts.totalCounts && typeof opts.totalCounts === 'object') ? opts.totalCounts : {};
        const preferredCategoryId = parseInt(opts.preferCategoryId, 10) || ids[0] || 0;
        const orderLookup = {};

        ids.forEach(function (id, index) {
            orderLookup[id] = index;
        });

        return ids.slice().sort(function (left, right) {
            const leftPriority = Math.max(0, parseInt(priorityCounts[left], 10) || 0);
            const rightPriority = Math.max(0, parseInt(priorityCounts[right], 10) || 0);
            if (rightPriority !== leftPriority) {
                return rightPriority - leftPriority;
            }

            const leftTotal = Math.max(0, parseInt(totalCounts[left], 10) || 0);
            const rightTotal = Math.max(0, parseInt(totalCounts[right], 10) || 0);
            if (rightTotal !== leftTotal) {
                return rightTotal - leftTotal;
            }

            if (left === preferredCategoryId || right === preferredCategoryId) {
                return left === preferredCategoryId ? -1 : 1;
            }

            return (orderLookup[left] || 0) - (orderLookup[right] || 0);
        });
    }

    function buildLearningSelectionLaunchPlan(categoryIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const ids = uniqueIntList(categoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        const minimumWords = Math.max(
            getSelectionMinimumWordCount(),
            parseInt(opts.minimumWords, 10) || LEARNING_MIN_CHUNK_SIZE
        );
        const criteriaKey = resolveSelectionCriteriaKey(opts);
        if (!ids.length) {
            return {
                categoryIds: [],
                sessionWordIds: [],
                criteriaKey: criteriaKey,
                categoryLabelOverride: ''
            };
        }

        const wordLists = buildWordIdListsByCategory(ids, opts);
        let compatibleCategoryIds = selectCompatibleCategoryIdsByWordCounts(ids, {
            preferCategoryId: parseInt(opts.preferCategoryId, 10) || ids[0] || 0,
            requireMatchingPresentation: true,
            mode: 'learning',
            priorityCounts: wordLists.filteredCountByCategory,
            totalCounts: wordLists.totalCountByCategory
        });
        if (!compatibleCategoryIds.length) {
            compatibleCategoryIds = ids.slice();
        }

        const rankedCategoryIds = rankCategoryIdsByCounts(compatibleCategoryIds, {
            preferCategoryId: parseInt(opts.preferCategoryId, 10) || compatibleCategoryIds[0] || 0,
            priorityCounts: wordLists.filteredCountByCategory,
            totalCounts: wordLists.totalCountByCategory
        });
        const standaloneEligibleIds = rankedCategoryIds.filter(function (categoryId) {
            const filteredCount = Math.max(0, parseInt(wordLists.filteredCountByCategory[categoryId], 10) || 0);
            const totalCount = Math.max(0, parseInt(wordLists.totalCountByCategory[categoryId], 10) || 0);
            return filteredCount > 0 && totalCount >= minimumWords;
        });

        let plannedCategoryIds = [];
        let sessionWordIds = [];

        if (standaloneEligibleIds.length) {
            const singleCategoryId = standaloneEligibleIds[0];
            plannedCategoryIds = [singleCategoryId];
            sessionWordIds = appendUniqueWordIds(
                wordLists.filteredByCategory[singleCategoryId] || [],
                wordLists.allByCategory[singleCategoryId] || [],
                minimumWords
            );
        } else {
            rankedCategoryIds.forEach(function (categoryId) {
                if (sessionWordIds.length >= minimumWords) {
                    return;
                }

                const filteredIds = uniqueIntList(wordLists.filteredByCategory[categoryId] || []);
                if (!filteredIds.length) {
                    return;
                }

                const expanded = appendUniqueWordIds(sessionWordIds, filteredIds, minimumWords);
                if (expanded.length > sessionWordIds.length) {
                    sessionWordIds = expanded;
                    plannedCategoryIds.push(categoryId);
                }
            });

            if (sessionWordIds.length && sessionWordIds.length < minimumWords) {
                plannedCategoryIds.forEach(function (categoryId) {
                    if (sessionWordIds.length >= minimumWords) {
                        return;
                    }
                    sessionWordIds = appendUniqueWordIds(
                        sessionWordIds,
                        wordLists.allByCategory[categoryId] || [],
                        minimumWords
                    );
                });
            }

            if (sessionWordIds.length && sessionWordIds.length < minimumWords) {
                rankedCategoryIds.forEach(function (categoryId) {
                    if (sessionWordIds.length >= minimumWords || plannedCategoryIds.indexOf(categoryId) !== -1) {
                        return;
                    }

                    const expanded = appendUniqueWordIds(
                        sessionWordIds,
                        wordLists.allByCategory[categoryId] || [],
                        minimumWords
                    );
                    if (expanded.length > sessionWordIds.length) {
                        sessionWordIds = expanded;
                        plannedCategoryIds.push(categoryId);
                    }
                });
            }
        }

        const categoryWordLookup = {};
        sessionWordIds.forEach(function (wordId) {
            categoryWordLookup[wordId] = true;
        });
        const effectiveCategoryIds = (plannedCategoryIds.length ? plannedCategoryIds : compatibleCategoryIds).filter(function (categoryId) {
            const idsForCategory = (wordLists.allByCategory && Array.isArray(wordLists.allByCategory[categoryId]))
                ? wordLists.allByCategory[categoryId]
                : [];
            return idsForCategory.some(function (wordId) {
                return !!categoryWordLookup[wordId];
            });
        });

        const resolvedCategoryIds = effectiveCategoryIds.length
            ? effectiveCategoryIds
            : (plannedCategoryIds.length ? plannedCategoryIds : compatibleCategoryIds);
        const categoryLabelOverride = resolveLearningCategoryLabelOverride(
            'learning',
            resolvedCategoryIds,
            { priority_focus: criteriaKey },
            criteriaKey
        ) || resolveSelectionCriteriaLabel(criteriaKey);

        return {
            categoryIds: resolvedCategoryIds,
            sessionWordIds: sessionWordIds,
            criteriaKey: criteriaKey,
            categoryLabelOverride: categoryLabelOverride
        };
    }

    function buildSelectionPracticeLaunchPlan(categoryIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const ids = uniqueIntList(categoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        if (!ids.length) {
            return {
                categoryIds: [],
                sessionWordIds: [],
                filteredWordCount: 0
            };
        }

        const minimumWords = Math.max(1, parseInt(opts.minimumWords, 10) || getSelectionMinimumWordCount());
        const criteriaKey = resolveSelectionCriteriaKey(opts);
        const lists = buildWordIdListsByCategory(ids, {
            starOnly: !!opts.starOnly,
            hardOnly: !!opts.hardOnly,
            priorityOnly: !!opts.priorityOnly,
            priorityFocus: opts.priorityFocus || ''
        });
        const filteredWordIds = uniqueIntList(lists.filteredWordIds || []);
        if (filteredWordIds.length < minimumWords) {
            return {
                categoryIds: [],
                sessionWordIds: [],
                filteredWordCount: filteredWordIds.length
            };
        }

        const filteredCategoryIds = ids.filter(function (categoryId) {
            return Math.max(0, parseInt(lists.filteredCountByCategory[categoryId], 10) || 0) > 0;
        });
        if (!filteredCategoryIds.length) {
            return {
                categoryIds: [],
                sessionWordIds: [],
                filteredWordCount: filteredWordIds.length
            };
        }

        return {
            categoryIds: filteredCategoryIds,
            sessionWordIds: criteriaKey ? filteredWordIds : [],
            filteredWordCount: filteredWordIds.length
        };
    }

    function buildChunkList(wordIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const chunkSize = Math.max(1, parseInt(opts.chunkSize, 10) || CHUNK_SIZE);
        const minimumChunkSize = Math.max(0, parseInt(opts.minChunkSize, 10) || 0);
        const ids = shuffleList(uniqueIntList(wordIds || []));
        if (!ids.length) { return []; }
        const total = ids.length;
        if (total <= chunkSize) {
            return [ids];
        }

        let chunkCount = Math.max(1, Math.ceil(total / chunkSize));
        if (minimumChunkSize > 1) {
            while (chunkCount > 1 && Math.floor(total / chunkCount) < minimumChunkSize) {
                chunkCount -= 1;
            }
        }
        if (chunkCount <= 1) {
            return [ids];
        }

        const baseSize = Math.floor(total / chunkCount);
        const remainder = total % chunkCount;
        const chunks = [];
        let cursor = 0;
        for (let idx = 0; idx < chunkCount; idx += 1) {
            const nextSize = baseSize + (idx < remainder ? 1 : 0);
            if (nextSize <= 0) { continue; }
            chunks.push(ids.slice(cursor, cursor + nextSize));
            cursor += nextSize;
        }

        if (minimumChunkSize > 1 && chunks.length > 1) {
            const hasTooSmallChunk = chunks.some(function (chunk) {
                return !Array.isArray(chunk) || chunk.length < minimumChunkSize;
            });
            if (hasTooSmallChunk) {
                return [ids];
            }
        }

        return chunks.length ? chunks : [ids];
    }

    function setResultsButtonContent($button, iconMarkup, label, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (!$button || !$button.length) { return; }
        const labelMarkup = opts.loading
            ? getLoadingResultsButtonLabelMarkup()
            : ('<span class="ll-vocab-lesson-mode-label">' + escapeHtml(label) + '</span>');
        $button
            .removeClass('quiz-mode-button')
            .removeClass('ghost')
            .removeClass('is-loading')
            .addClass('ll-study-btn ll-vocab-lesson-mode-button ll-study-followup-mode-button')
            .attr('data-ll-results-mode', normalizeMode(opts.mode) || null)
            .html((iconMarkup || '') + labelMarkup);
        if (opts.loading) {
            $button
                .addClass('is-loading')
                .attr('aria-busy', 'true')
                .attr('aria-label', String(opts.loadingAriaLabel || i18n.nextLoading || ''));
        } else {
            $button.removeAttr('aria-busy');
            if (label) {
                $button.removeAttr('aria-label');
            }
        }
    }

    function isModeEnabledForResultsActions(mode) {
        const key = normalizeMode(mode);
        if (!key) { return false; }
        if (key === 'gender' && !genderCfg.enabled) { return false; }
        const enabledModes = uniqueModeList(goals.enabled_modes || []);
        if (enabledModes.length && enabledModes.indexOf(key) === -1) {
            return false;
        }
        return true;
    }

    function categorySupportsMode(mode, categoryId) {
        const key = normalizeMode(mode);
        const cat = getCategoryById(categoryId);
        if (!cat) { return false; }
        if (key === 'gender') {
            return !!(genderCfg.enabled && cat.gender_supported);
        }
        if (key === 'learning') {
            return cat.learning_supported !== false;
        }
        if (key === 'self-check') {
            return cat.self_check_supported !== false && cardSelfCheckSupport.get(cat.id) !== false;
        }
        if (key === 'listening') {
            return cat.listening_supported === true;
        }
        return true;
    }

    function filterCategoryIdsForMode(mode, categoryIds, options) {
        const key = normalizeMode(mode);
        const opts = (options && typeof options === 'object') ? options : {};
        const ids = uniqueIntList(categoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        if (!key) { return []; }
        const byMode = ids.filter(function (id) {
            return categorySupportsMode(key, id);
        });
        if (opts.skipCompatibilityFilter) {
            return byMode;
        }
        return filterCategoryIdsByAspectBucket(byMode, {
            preferCategoryId: byMode[0] || ids[0] || 0,
            requireMatchingPresentation: key === 'learning',
            mode: key
        });
    }

    function areCategorySetsEqual(left, right) {
        const a = uniqueIntList(left || []).slice().sort(function (x, y) { return x - y; });
        const b = uniqueIntList(right || []).slice().sort(function (x, y) { return x - y; });
        if (a.length !== b.length) { return false; }
        for (let idx = 0; idx < a.length; idx += 1) {
            if (a[idx] !== b[idx]) {
                return false;
            }
        }
        return true;
    }

    function arePlansDuplicate(left, right) {
        if (!left || !right) { return false; }
        const leftMode = normalizeMode(left.mode);
        const rightMode = normalizeMode(right.mode);
        if (!leftMode || !rightMode || leftMode !== rightMode) {
            return false;
        }
        return areCategorySetsEqual(left.category_ids || [], right.category_ids || []);
    }

    function buildResultsFollowupPlanKey(planLike) {
        const plan = (planLike && typeof planLike === 'object') ? planLike : {};
        const mode = normalizeMode(plan.mode || '');
        if (!mode) {
            return '';
        }
        const categoryIds = uniqueIntList(plan.category_ids || []).slice().sort(function (a, b) { return a - b; });
        const sessionWordIds = uniqueIntList(plan.session_word_ids || []).slice().sort(function (a, b) { return a - b; });
        const starMode = normalizeStarMode(plan.session_star_mode || plan.sessionStarMode || 'normal');
        return [
            mode,
            'c:' + categoryIds.join(','),
            'w:' + (sessionWordIds.length ? sessionWordIds.join(',') : '*'),
            's:' + starMode
        ].join('|');
    }

    function estimateFlashcardResultsWordCount(mode, sessionWordIds, selectedCats, effectiveLookup) {
        const explicitCount = uniqueIntList(sessionWordIds || []).length;
        if (explicitCount > 0) {
            return explicitCount;
        }

        const categoryList = Array.isArray(selectedCats) ? selectedCats : [];
        const seenWordIds = {};
        let count = 0;

        categoryList.forEach(function (cat) {
            const categoryId = parseInt(cat && cat.id, 10) || 0;
            if (!categoryId) { return; }
            const rows = Array.isArray(wordsByCategory[categoryId]) ? wordsByCategory[categoryId] : [];
            rows.forEach(function (row) {
                const wordId = parseInt(row && row.id, 10) || 0;
                if (!wordId || seenWordIds[wordId]) { return; }
                if (effectiveLookup && !effectiveLookup[wordId]) { return; }
                seenWordIds[wordId] = true;
                count += 1;
            });
        });

        return count;
    }

    function resetResultsFollowupPrefetchState() {
        resultsFollowupPrefetchState = null;
    }

    function initializeResultsFollowupPrefetchStateForLaunch(launchPlan) {
        const plan = (launchPlan && typeof launchPlan === 'object') ? launchPlan : null;
        const launchKey = buildResultsFollowupPlanKey(plan);
        if (!plan || !launchKey || Number.isInteger(plan.details && plan.details.curriculum_level)) {
            resetResultsFollowupPrefetchState();
            return;
        }

        const estimatedTotal = Math.max(0, parseInt(
            plan.estimated_results_total ||
            plan.estimatedResultsTotal,
            10
        ) || 0);
        const thresholdCount = estimatedTotal > 0
            ? Math.max(1, Math.ceil(estimatedTotal * RESULTS_FOLLOWUP_PREFETCH_PROGRESS_RATIO))
            : RESULTS_FOLLOWUP_PREFETCH_UNKNOWN_TOTAL_TRIGGER;

        resultsFollowupPrefetchState = {
            launchKey: launchKey,
            mode: normalizeMode(plan.mode || '') || 'practice',
            chunked: !!plan.chunked,
            estimatedTotal: estimatedTotal,
            thresholdCount: thresholdCount,
            answeredWordIds: {},
            answeredCount: 0,
            correctCount: 0,
            prefetchStarted: false,
            prefetchReady: false,
            prefetchFailed: false,
            prefetchRequestedAt: 0,
            prefetchCompletedAt: 0,
            inFlightPromise: null
        };
    }

    function getResultsFollowupPrefetchStateForPlan(planLike) {
        const key = buildResultsFollowupPlanKey(planLike);
        if (!key || !resultsFollowupPrefetchState) {
            return null;
        }
        return resultsFollowupPrefetchState.launchKey === key ? resultsFollowupPrefetchState : null;
    }

    function startResultsFollowupPrefetch(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const session = resultsFollowupPrefetchState;
        if (!session || session.chunked || !isLoggedIn || !ajaxUrl || !nonce) {
            return $.Deferred().resolve(null).promise();
        }

        if (session.prefetchReady && !opts.forceRefresh) {
            return $.Deferred().resolve(session).promise();
        }

        if (session.inFlightPromise) {
            return session.inFlightPromise;
        }

        session.prefetchStarted = true;
        session.prefetchFailed = false;
        session.prefetchRequestedAt = Date.now();

        const dfd = $.Deferred();
        session.inFlightPromise = dfd.promise();

        const preferredMode = normalizeMode(opts.preferredMode || session.mode || '') || session.mode || 'practice';
        const finalizeRequest = function () {
            const request = refreshRecommendation({
                explicitActivity: true,
                preferredMode: preferredMode,
                forceRefresh: true
            });

            request.done(function () {
                if (resultsFollowupPrefetchState !== session) { return; }
                session.prefetchReady = true;
                session.prefetchCompletedAt = Date.now();
            }).fail(function () {
                if (resultsFollowupPrefetchState !== session) { return; }
                session.prefetchFailed = true;
            }).always(function () {
                if (resultsFollowupPrefetchState === session) {
                    session.inFlightPromise = null;
                }
                dfd.resolve(session);
            });
        };

        let flushPromise = null;
        try {
            const tracker = window.LLFlashcards && window.LLFlashcards.ProgressTracker;
            if (tracker && typeof tracker.flush === 'function') {
                flushPromise = tracker.flush();
            }
        } catch (_) {
            flushPromise = null;
        }

        if (flushPromise && typeof flushPromise.then === 'function' && typeof Promise !== 'undefined' && typeof Promise.resolve === 'function') {
            Promise.resolve(flushPromise).catch(function () {
                return null;
            }).then(finalizeRequest);
        } else {
            finalizeRequest();
        }

        return session.inFlightPromise;
    }

    function noteResultsFollowupPrefetchOutcome(detail) {
        const session = resultsFollowupPrefetchState;
        if (!session || session.chunked || !isFlashcardOpen) {
            return;
        }

        const info = (detail && typeof detail === 'object') ? detail : {};
        const mode = normalizeMode(info.mode || '');
        if (mode && mode !== session.mode) {
            return;
        }

        const wordId = parseInt(info.word_id || info.wordId, 10) || 0;
        if (!wordId || session.answeredWordIds[wordId]) {
            return;
        }

        session.answeredWordIds[wordId] = true;
        session.answeredCount += 1;
        if (info.is_correct) {
            session.correctCount += 1;
        }

        const threshold = session.thresholdCount > 0
            ? session.thresholdCount
            : RESULTS_FOLLOWUP_PREFETCH_UNKNOWN_TOTAL_TRIGGER;
        if (session.answeredCount < threshold) {
            return;
        }

        if (session.prefetchReady || session.inFlightPromise) {
            return;
        }

        startResultsFollowupPrefetch({
            preferredMode: session.mode,
            forceRefresh: true
        });
    }

    function buildCurrentResultsPlan(resultMode) {
        const mode = normalizeMode(resultMode || (lastFlashcardLaunch && lastFlashcardLaunch.mode) || '');
        if (!mode) {
            return null;
        }
        const launch = (lastFlashcardLaunch && typeof lastFlashcardLaunch === 'object') ? lastFlashcardLaunch : {};
        const data = (window.llToolsFlashcardsData && typeof window.llToolsFlashcardsData === 'object')
            ? window.llToolsFlashcardsData
            : {};
        const baseCategoryIds = uniqueIntList(launch.category_ids && launch.category_ids.length
            ? launch.category_ids
            : ((data.userStudyState && data.userStudyState.category_ids) || state.category_ids || []));
        const sessionWordIds = uniqueIntList(launch.session_word_ids || data.session_word_ids || data.sessionWordIds || []);
        const launchDetails = (launch.details && typeof launch.details === 'object') ? launch.details : {};
        const categoryIds = filterCategoryIdsForMode(
            mode,
            baseCategoryIds.length ? baseCategoryIds : getVisibleCategoryIds(),
            {
                skipCompatibilityFilter: !!launchDetails.preserve_mixed_presentation
            }
        );
        if (!categoryIds.length) {
            return null;
        }
        return {
            mode: mode,
            category_ids: categoryIds,
            session_word_ids: sessionWordIds,
            details: launchDetails,
            source: String(launch.source || ''),
            session_star_mode: normalizeStarMode(launch.session_star_mode || launch.sessionStarMode || 'normal'),
            category_label_override: String(launch.category_label_override || launch.categoryLabelOverride || '')
        };
    }

    function buildDifferentCategoryResultsPlan(currentPlan) {
        if (!currentPlan || !currentPlan.mode) { return null; }
        const mode = normalizeMode(currentPlan.mode);
        if (!mode) { return null; }
        const currentIds = uniqueIntList(currentPlan.category_ids || []);
        const currentLookup = {};
        currentIds.forEach(function (id) {
            currentLookup[id] = true;
        });

        const pickCandidateCategoryIds = function (rawIds) {
            const eligible = filterCategoryIdsForMode(mode, rawIds);
            const different = eligible.filter(function (id) {
                return !currentLookup[id];
            });
            if (!different.length) {
                return [];
            }
            return [different[0]];
        };

        const queueItems = normalizeRecommendationQueue(recommendationQueue || []);
        for (let idx = 0; idx < queueItems.length; idx += 1) {
            const activity = normalizeNextActivity(queueItems[idx]);
            if (!activity || normalizeMode(activity.mode) !== mode) { continue; }
            const baseIds = uniqueIntList(activity.category_ids || []);
            const categoryIds = pickCandidateCategoryIds(baseIds.length ? baseIds : getVisibleCategoryIds());
            if (!categoryIds.length) { continue; }
            if (!activityHasMinimumWordPool(mode, categoryIds, [])) {
                continue;
            }
            return {
                mode: mode,
                category_ids: categoryIds,
                session_word_ids: [],
                details: (activity.details && typeof activity.details === 'object') ? activity.details : {},
                source: 'wordset_results_different_queue'
            };
        }

        const fallbackIds = pickCandidateCategoryIds(getVisibleCategoryIds());
        if (!fallbackIds.length) {
            return null;
        }
        if (!activityHasMinimumWordPool(mode, fallbackIds, [])) {
            return null;
        }
        return {
            mode: mode,
            category_ids: fallbackIds,
            session_word_ids: [],
            details: {},
            source: 'wordset_results_different_fallback'
        };
    }

    function buildRecommendedResultsPlan(currentPlan) {
        if (!currentPlan || !currentPlan.mode) { return null; }
        const currentMode = normalizeMode(currentPlan.mode);
        const currentCategoryIds = uniqueIntList(currentPlan.category_ids || []);

        const candidates = [];
        const next = normalizeNextActivity(nextActivity);
        if (next) {
            candidates.push(next);
        }
        normalizeRecommendationQueue(recommendationQueue || []).forEach(function (item) {
            const activity = normalizeNextActivity(item);
            if (!activity) { return; }
            const duplicateNext = next && normalizeMode(activity.mode) === normalizeMode(next.mode)
                && areCategorySetsEqual(activity.category_ids || [], next.category_ids || []);
            if (!duplicateNext) {
                candidates.push(activity);
            }
        });

        for (let idx = 0; idx < candidates.length; idx += 1) {
            const activity = candidates[idx];
            if (!activityHasMinimumWordPool(activity.mode, activity.category_ids, activity.session_word_ids)) {
                continue;
            }
            const mode = normalizeMode(activity.mode);
            if (!mode || mode === currentMode || !isModeEnabledForResultsActions(mode)) {
                continue;
            }
            const baseCategoryIds = uniqueIntList(activity.category_ids || []);
            const categoryIds = filterCategoryIdsForMode(mode, baseCategoryIds.length ? baseCategoryIds : getVisibleCategoryIds());
            if (!categoryIds.length || areCategorySetsEqual(categoryIds, currentCategoryIds)) {
                continue;
            }
            return {
                mode: mode,
                category_ids: categoryIds,
                session_word_ids: uniqueIntList(activity.session_word_ids || []),
                details: (activity.details && typeof activity.details === 'object') ? activity.details : {},
                source: 'wordset_results_recommended'
            };
        }
        return null;
    }

    function buildDifferentResultsLabel(plan) {
        const fallback = String(i18n.resultsDifferentChunk || i18n.categoriesLabel || '');
        if (!plan || !plan.category_ids || !plan.category_ids.length) {
            return fallback;
        }
        const categoryText = activityCategoryText({
            category_ids: plan.category_ids,
            details: plan.details || {}
        });
        if (categoryText) {
            return categoryText;
        }
        const count = uniqueIntList(plan.category_ids || []).length;
        if (count > 1) {
            return fallback + ' (' + String(count) + ')';
        }
        return fallback;
    }

    function buildRecommendedResultsLabel(plan) {
        const fallback = String(i18n.categoriesLabel || '');
        if (!plan) {
            return fallback;
        }
        const categoryText = activityCategoryText({
            category_ids: uniqueIntList(plan.category_ids || []),
            details: (plan.details && typeof plan.details === 'object') ? plan.details : {}
        });
        if (categoryText) {
            return categoryText;
        }
        const count = uniqueIntList(plan.category_ids || []).length;
        if (count > 1) {
            return fallback + ' (' + String(count) + ')';
        }
        return fallback;
    }

    function launchResultsPlan(plan, options) {
        const item = (plan && typeof plan === 'object') ? plan : null;
        if (!item || !item.mode) {
            return;
        }
        const opts = (options && typeof options === 'object') ? options : {};
        const categoryIds = uniqueIntList(item.category_ids || []);
        if (!categoryIds.length) {
            return;
        }
        const includeSessionWords = !opts.ignoreSessionWords;
        const sessionWordIds = includeSessionWords ? uniqueIntList(item.session_word_ids || []) : [];
        const details = (item.details && typeof item.details === 'object') ? item.details : {};
        const categoryLabelOverride = String(
            opts.categoryLabelOverride ||
            item.category_label_override ||
            resolveLearningCategoryLabelOverride(item.mode, categoryIds, details, '')
        ).trim();
        // Repeat the exact new-word batch even when it is shorter than a normal quiz.
        const repeatExact = !!details.curriculum_exact
            || (details.bounded_selection_plan && details.priority_focus === 'new' && sessionWordIds.length > 0);
        chunkSession = null;
        launchFlashcards(item.mode, categoryIds, sessionWordIds, {
            source: String(opts.source || item.source || 'wordset_results_action'),
            chunked: false,
            sessionStarMode: normalizeStarMode(opts.sessionStarMode || item.session_star_mode || 'normal'),
            details: details,
            categoryLabelOverride: categoryLabelOverride,
            allowSessionCategoryDisplay: !!details.allow_session_category_display,
            skipCompatibilityFilter: !!details.preserve_mixed_presentation,
            boundedSelectionPlan: repeatExact,
            rejectOnLoadFailure: repeatExact
        });
    }

    function hideWordsetResultsActions() {
        if (curriculumFilterSession) curriculumFilterSession.resultRequest = null;
        const $actions = $('#ll-study-results-actions');
        const $same = $('#ll-study-results-same-chunk');
        const $different = $('#ll-study-results-different-chunk');
        const $next = $('#ll-study-results-next-chunk');
        const $suggestion = $('#ll-study-results-suggestion');

        if ($suggestion.length) {
            $suggestion.hide().text('');
        }
        if ($same.length) {
            $same.hide().off('click');
        }
        if ($different.length) {
            $different.hide().off('click');
        }
        if ($next.length) {
            $next.hide().off('click');
        }
        if ($actions.length) {
            $actions.hide();
        }
    }

    function hideChunkResultsActions() {
        hideWordsetResultsActions();
    }

    function updateWordsetResultsActionButtons(currentPlan, differentPlan, nextPlan, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const $actions = $('#ll-study-results-actions');
        const $same = $('#ll-study-results-same-chunk');
        const $different = $('#ll-study-results-different-chunk');
        const $next = $('#ll-study-results-next-chunk');
        const $suggestion = $('#ll-study-results-suggestion');
        if (!$actions.length || !$same.length || !$different.length || !$next.length) {
            return;
        }
        $same.off('click');
        $different.off('click');
        $next.off('click');

        const showSame = !!currentPlan;
        const showDifferent = !!differentPlan && !arePlansDuplicate(differentPlan, currentPlan);
        const showNext = !!nextPlan &&
            normalizeMode(nextPlan.mode) !== normalizeMode(currentPlan && currentPlan.mode) &&
            !arePlansDuplicate(nextPlan, currentPlan) &&
            !(showDifferent && arePlansDuplicate(nextPlan, differentPlan));
        const showDifferentLoading = !showDifferent && !!opts.showDifferentLoading;
        const showNextLoading = !showNext && !!opts.showNextLoading;

        if (showSame) {
            setResultsButtonContent(
                $same,
                '<span class="ll-vocab-lesson-mode-icon" aria-hidden="true" data-emoji="↻"></span>',
                String(i18n.repeatLabel || '')
            );
            $same.show().prop('disabled', false).off('click.llWordsetResults').on('click.llWordsetResults', function (evt) {
                evt.preventDefault();
                evt.stopImmediatePropagation();
                launchResultsPlan(currentPlan, {
                    source: 'wordset_results_repeat',
                    sessionStarMode: currentPlan.session_star_mode || 'normal'
                });
            });
        } else {
            $same.hide().off('click.llWordsetResults');
        }

        if (showDifferent) {
            setResultsButtonContent($different, getModeIconMarkup(currentPlan.mode, 'll-vocab-lesson-mode-icon'), buildDifferentResultsLabel(differentPlan), {mode: currentPlan.mode});
            $different.show().prop('disabled', false).off('click.llWordsetResults').on('click.llWordsetResults', function (evt) {
                evt.preventDefault();
                evt.stopImmediatePropagation();
                launchResultsPlan(differentPlan, { source: 'wordset_results_different_category' });
            });
        } else if (showDifferentLoading) {
            setResultsButtonContent(
                $different,
                getLoadingModeIconMarkup('ll-vocab-lesson-mode-icon'),
                '',
                {
                    loading: true,
                    loadingAriaLabel: String(i18n.nextLoading || '')
                }
            );
            $different.show().prop('disabled', true).off('click.llWordsetResults');
        } else {
            $different.hide().off('click.llWordsetResults');
        }

        if (showNext) {
            setResultsButtonContent($next, getModeIconMarkup(nextPlan.mode, 'll-vocab-lesson-mode-icon'), buildRecommendedResultsLabel(nextPlan), {mode: nextPlan.mode});
            $next.show().prop('disabled', false).off('click.llWordsetResults').on('click.llWordsetResults', function (evt) {
                evt.preventDefault();
                evt.stopImmediatePropagation();
                launchResultsPlan(nextPlan, { source: 'wordset_results_recommended' });
            });
        } else if (showNextLoading) {
            setResultsButtonContent(
                $next,
                getLoadingModeIconMarkup('ll-vocab-lesson-mode-icon'),
                '',
                {
                    loading: true,
                    loadingAriaLabel: String(i18n.nextLoading || '')
                }
            );
            $next.show().prop('disabled', true).off('click.llWordsetResults');
        } else {
            $next.hide().off('click.llWordsetResults');
        }

        if ($suggestion.length) {
            $suggestion.text('').hide();
        }

        if (showSame || showDifferent || showDifferentLoading || showNext || showNextLoading) {
            $('#quiz-mode-buttons').hide();
            $('#ll-gender-results-actions').hide();
            $('#restart-quiz').hide();
            $actions.show();
        } else {
            $actions.hide();
        }
    }

    function showCurriculumFilteredResultsAction($button, details) {
        const session = curriculumFilterSession;
        if (!session || session.level !== details.curriculum_level || session.filter !== details.curriculum_filter) return;
        const finished = uniqueIntList([...session.finished, ...(lastFlashcardLaunch?.session_word_ids || [])]);
        const completed = new Set(finished);
        const xhr = session.request('launch', {
            level: session.level, launch_mode: session.filter, fast_start: 1, finished_word_ids: finished.join(',')
        });
        session.resultRequest = xhr;
        xhr.done(function (response) {
            if (curriculumFilterSession !== session || session.resultRequest !== xhr) return;
            const plan = response?.success && response.data;
            const ids = uniqueIntList(plan?.category_ids || []);
            const words = uniqueIntList(plan?.session_word_ids || []);
            if (plan?.mode !== 'practice' || !ids.length || !words.length || words.some(id => completed.has(id))
                || !ids.every(id => categoryIdIsLaunchable(id) && curriculum.containsCategory(session.level, id))
                || !curriculumExactTargetsAreBounded(plan, words)) return;

            setResultsButtonContent($button, getModeIconMarkup('practice', 'll-vocab-lesson-mode-icon'), i18n.nextSetLabel, {mode: 'practice'});
            const scopeLabel = curriculum.filterScopeLabel(session.level, session.filter);
            const accessibleName = [i18n.nextSetLabel, scopeLabel].join(' · ');
            $button.attr('aria-label', accessibleName).show().prop('disabled', false).off('click')
                .on('click.llWordsetResults', function (event) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    if (session.resultRequest !== xhr) return;
                    $button.prop('disabled', true);
                    launchCurriculumPlan(session.level, 'launch', session.filter, 'practice', session.request, function () {
                        $button.prop('disabled', false);
                        session.error();
                    }, {
                        finished,
                        error: session.error,
                        onUnavailable: () => $button.hide().off('click.llWordsetResults')
                    });
                });
        });
    }

    function showCurriculumResultAction($button, details, categoryIds) {
        if (!curriculum || !Number.isInteger(details && details.curriculum_level)) return false;
        if (details.curriculum_filter) {
            showCurriculumFilteredResultsAction($button, details);
            return true;
        }
        const action = curriculum.resultAction(details.curriculum_level, categoryIds);
        setResultsButtonContent($button, getModeIconMarkup('learning', 'll-vocab-lesson-mode-icon'), action.label, {mode: 'learning'});
        $button.show().prop('disabled', false).off('click').on('click.llWordsetResults', function (event) {
            event.preventDefault();
            event.stopImmediatePropagation();
            action.run();
        });
        return true;
    }

    function renderStandardResultsActions(resultMode) {
        const flashData = (window.llToolsFlashcardsData && typeof window.llToolsFlashcardsData === 'object')
            ? window.llToolsFlashcardsData
            : {};
        const launchContext = String(flashData.launchContext || flashData.launch_context || '').trim().toLowerCase();
        if (launchContext !== 'dashboard') {
            return false;
        }

        const currentPlan = buildCurrentResultsPlan(resultMode);
        if (!currentPlan) {
            return false;
        }
        if (cfg.youngChildHome) {
            // Returning to the lesson grid rechecks which prerequisites the learner just completed.
            updateWordsetResultsActionButtons(currentPlan, null, null);
            return true;
        }

        if (curriculum && Number.isInteger(currentPlan.details.curriculum_level)) {
            ++resultsFollowupRefreshToken;
            updateWordsetResultsActionButtons(currentPlan, null, null);
            showCurriculumResultAction($('#ll-study-results-next-chunk'), currentPlan.details, currentPlan.category_ids);
            return true;
        }
        const prefetchState = getResultsFollowupPrefetchStateForPlan(currentPlan);
        const followupsReady = !!(prefetchState && prefetchState.prefetchReady);
        let differentPlan = followupsReady ? buildDifferentCategoryResultsPlan(currentPlan) : null;
        let nextPlan = followupsReady ? buildRecommendedResultsPlan(currentPlan) : null;
        updateWordsetResultsActionButtons(currentPlan, differentPlan, nextPlan, {
            showDifferentLoading: !followupsReady,
            showNextLoading: !followupsReady
        });

        if (followupsReady) {
            return true;
        }

        const refreshToken = ++resultsFollowupRefreshToken;
        startResultsFollowupPrefetch({
            preferredMode: currentPlan.mode,
            forceRefresh: true
        }).always(function () {
            if (refreshToken !== resultsFollowupRefreshToken) { return; }
            differentPlan = buildDifferentCategoryResultsPlan(currentPlan);
            nextPlan = buildRecommendedResultsPlan(currentPlan);
            updateWordsetResultsActionButtons(currentPlan, differentPlan, nextPlan, {
                showDifferentLoading: false,
                showNextLoading: false
            });
        });

        return true;
    }

    function getChunkSessionEntry(sessionLike, index) {
        const session = (sessionLike && typeof sessionLike === 'object') ? sessionLike : null;
        if (!session || !Array.isArray(session.chunks) || !session.chunks.length) {
            return null;
        }

        const position = parseInt(index, 10);
        if (position < 0 || position >= session.chunks.length) {
            return null;
        }

        const fallbackCategoryIds = uniqueIntList(session.category_ids || []);
        const fallbackCategoryLabel = String(session.category_label_override || '').trim();
        const fallbackDetails = (session.details && typeof session.details === 'object')
            ? Object.assign({}, session.details)
            : {};
        const rawEntry = session.chunks[position];

        if (Array.isArray(rawEntry)) {
            const sessionWordIds = uniqueIntList(rawEntry);
            if (!sessionWordIds.length) {
                return null;
            }
            return {
                category_ids: fallbackCategoryIds,
                session_word_ids: sessionWordIds,
                category_label_override: fallbackCategoryLabel,
                details: fallbackDetails
            };
        }

        const entry = (rawEntry && typeof rawEntry === 'object') ? rawEntry : {};
        const categoryIds = uniqueIntList(entry.category_ids || fallbackCategoryIds);
        const sessionWordIds = uniqueIntList(entry.session_word_ids || entry.word_ids || []);
        if (!categoryIds.length || !sessionWordIds.length) {
            return null;
        }

        return {
            category_ids: categoryIds,
            session_word_ids: sessionWordIds,
            category_label_override: String(entry.category_label_override || fallbackCategoryLabel).trim(),
            details: (entry.details && typeof entry.details === 'object')
                ? Object.assign({}, fallbackDetails, entry.details)
                : fallbackDetails
        };
    }

    function clearBoundedSessionContinuation(sessionLike) {
        const session = (sessionLike && typeof sessionLike === 'object') ? sessionLike : null;
        if (session?.levelPrefetchRequests) {
            session.levelPrefetchRequests.forEach(request => request.abort());
            session.levelPrefetchRequests.clear();
        }
        const flashData = (window.llToolsFlashcardsData && typeof window.llToolsFlashcardsData === 'object')
            ? window.llToolsFlashcardsData
            : {};
        const current = flashData.boundedSessionContinuation || flashData.bounded_session_continuation;
        if (!session || !session.continuation || current === session.continuation) {
            delete flashData.boundedSessionContinuation;
            delete flashData.bounded_session_continuation;
            window.llToolsFlashcardsData = flashData;
        }
    }

    function boundedModeAutomaticallyContinues(mode) {
        const normalizedMode = normalizeMode(mode);
        return normalizedMode === 'practice'
            || normalizedMode === 'listening'
            || normalizedMode === 'self-check';
    }

    function boundedModeSupportsContinuation(mode) {
        const normalizedMode = normalizeMode(mode);
        return boundedModeAutomaticallyContinues(normalizedMode)
            || normalizedMode === 'gender';
    }

    // Fetch only the next batch while this one plays. The player still owns
    // advancement, results and cancellation at the normal round boundary.
    function prefetchNextLevelBatch(session) {
        if (!session.continuous || chunkSession !== session) return;
        const next = getChunkSessionEntry(session, session.index + 1);
        if (!next?.details?.curriculum_exact) return;
        const requests = new Set();
        session.levelPrefetchRequests = requests;
        session.levelPrefetch = Promise.resolve(ensureWordsForCategories(next.category_ids, {
            sessionWordIds: next.session_word_ids,
            includeOptionPool: session.mode === 'practice' || session.mode === 'learning',
            rejectOnFailure: true,
            requestTimeoutMs: session.request_timeout_ms,
            parallelLevelReads: true,
            onRequest: request => {
                requests.add(request);
                request.always(() => requests.delete(request));
            },
            isRequestCurrent: () => chunkSession === session
        })).catch(function () { /* The foreground continuation can retry. */ });
    }

    function createBoundedSessionContinuation(session) {
        return function () {
            if (chunkSession !== session || !session || !session.supports_continuation) {
                return Promise.reject(new Error('The bounded quiz session is no longer active.'));
            }
            if (session.pending_promise && typeof session.pending_promise.then === 'function') {
                return session.pending_promise;
            }

            const nextIndex = session.index + 1;
            const nextEntry = getChunkSessionEntry(session, nextIndex);
            if (!nextEntry) {
                clearBoundedSessionContinuation(session);
                return Promise.reject(new Error('The next bounded quiz batch is unavailable.'));
            }

            const isLearning = session.mode === 'learning';
            const details = isLearning ? Object.assign({}, nextEntry.details, {
                logical_session_completed_before: session.chunks.slice(0, nextIndex)
                    .reduce((total, chunk) => total + chunk.target_word_ids.length, 0)
            }) : nextEntry.details;
            const continuationLaunchToken = beginFlashcardLaunch();
            session.pending_index = nextIndex;
            session.pending_promise = Promise.resolve(session.levelPrefetch).then(function () {
                if (
                    !flashcardLaunchIsCurrent(continuationLaunchToken)
                    || chunkSession !== session
                    || session.supports_continuation !== true
                    || session.pending_index !== nextIndex
                ) {
                    delete session.pending_index;
                    delete session.pending_promise;
                    throw new Error('The bounded quiz continuation was canceled.');
                }
                return new Promise(function (resolve, reject) {
                    launchFlashcards(session.mode, nextEntry.category_ids, nextEntry.session_word_ids, {
                        source: 'wordset_chunk_continuation',
                        requestTimeoutMs: session.request_timeout_ms,
                        chunked: true,
                        sessionStarMode: session.star_mode || 'normal',
                        randomizeSessionCategoryOrder: !isLearning,
                        allowSessionCategoryDisplay: true,
                        skipCompatibilityFilter: true,
                        preserveCategoryOrder: isLearning,
                        categoryLabelOverride: nextEntry.category_label_override || session.category_label_override,
                        details: details,
                        boundedSelectionPlan: true,
                        rejectOnLoadFailure: true,
                        appendToLogicalSession: true,
                        logicalSessionWordIds: session.session_word_ids,
                        logicalSessionCategoryIds: session.category_ids,
                        suppressFailureAlert: true,
                        launchToken: continuationLaunchToken,
                        isLaunchCurrent: function () {
                            return chunkSession === session &&
                                session.supports_continuation === true &&
                                session.pending_index === nextIndex;
                        },
                        onLaunchCommitted: function () {
                            if (chunkSession !== session || session.pending_index !== nextIndex) {
                                reject(new Error('The bounded quiz continuation became stale.'));
                                return;
                            }
                            session.index = nextIndex;
                            delete session.pending_index;
                            delete session.pending_promise;
                            if (session.index >= session.chunks.length - 1) {
                                clearBoundedSessionContinuation(session);
                            } else {
                                prefetchNextLevelBatch(session);
                            }
                            resolve({
                                success: true,
                                index: nextIndex,
                                chunk_count: session.chunks.length
                            });
                        },
                        onLaunchFailure: function () {
                            if (chunkSession === session && session.pending_index === nextIndex) {
                                delete session.pending_index;
                                delete session.pending_promise;
                            }
                            reject(new Error('The bounded quiz continuation failed to load.'));
                        },
                        onLaunchCanceled: function () {
                            if (session.pending_index === nextIndex) {
                                delete session.pending_index;
                                delete session.pending_promise;
                            }
                            reject(new Error('The bounded quiz continuation was canceled.'));
                        }
                    });
                });
            });

            return session.pending_promise;
        };
    }

    function launchContinuousChunkSession(session, options) {
        const activeSession = (session && typeof session === 'object') ? session : null;
        const opts = (options && typeof options === 'object') ? options : {};
        const externalIsLaunchCurrent = typeof opts.isLaunchCurrent === 'function'
            ? opts.isLaunchCurrent
            : null;
        const firstEntry = getChunkSessionEntry(activeSession, 0);
        if (!activeSession || !activeSession.supports_continuation || !firstEntry) {
            return false;
        }

        activeSession.index = 0;
        delete activeSession.pending_index;
        delete activeSession.pending_promise;
        activeSession.continuation = createBoundedSessionContinuation(activeSession);

        launchFlashcards(activeSession.mode, firstEntry.category_ids, firstEntry.session_word_ids, {
            source: String(opts.source || 'wordset_chunk_start'),
            requestTimeoutMs: opts.requestTimeoutMs || activeSession.request_timeout_ms,
            chunked: true,
            sessionStarMode: activeSession.star_mode || 'normal',
            randomizeSessionCategoryOrder: activeSession.mode === 'practice',
            allowSessionCategoryDisplay: true,
            skipCompatibilityFilter: true,
            preserveCategoryOrder: activeSession.mode === 'listening' || activeSession.mode === 'learning',
            categoryLabelOverride: firstEntry.category_label_override || activeSession.category_label_override,
            details: firstEntry.details,
            launchUi: opts.launchUi,
            launchUiCleanup: opts.launchUiCleanup,
            launchToken: opts.launchToken,
            boundedSelectionPlan: true,
            rejectOnLoadFailure: true,
            suppressFailureAlert: typeof opts.onLaunchFailure === 'function',
            logicalSessionWordIds: activeSession.session_word_ids,
            logicalSessionCategoryIds: activeSession.category_ids,
            boundedSessionContinuation: activeSession.chunks.length > 1 ? activeSession.continuation : null,
            isLaunchCurrent: function () {
                if (chunkSession !== activeSession || activeSession.supports_continuation !== true) {
                    return false;
                }
                return !externalIsLaunchCurrent || externalIsLaunchCurrent() === true;
            },
            onLaunchRequest: typeof opts.onLaunchRequest === 'function' ? opts.onLaunchRequest : null,
            onLaunchCommitted: function () {
                prefetchNextLevelBatch(activeSession);
                if (typeof opts.onLaunchCommitted === 'function') {
                    opts.onLaunchCommitted();
                }
            },
            onLaunchStage: typeof opts.onLaunchStage === 'function' ? opts.onLaunchStage : null,
            onLaunchFailure: function () {
                clearBoundedSessionContinuation(activeSession);
                if (typeof opts.onLaunchFailure === 'function') {
                    opts.onLaunchFailure();
                }
            },
            onLaunchCanceled: function () {
                clearBoundedSessionContinuation(activeSession);
                delete activeSession.pending_index;
                delete activeSession.pending_promise;
                delete activeSession.repeat_pending;
                if (typeof opts.onLaunchCanceled === 'function') {
                    opts.onLaunchCanceled();
                }
            }
        });
        return true;
    }

    function normalizeBoundedSelectionPlanChunks(serverPlan, fallbackDetails, selectedIds, minimumWordCount, mode) {
        const plan = (serverPlan && typeof serverPlan === 'object' && !Array.isArray(serverPlan))
            ? serverPlan
            : null;
        const normalizedMode = normalizeMode(mode || (plan && plan.mode) || '') || 'practice';
        const minimumCount = Math.max(1, parseInt(minimumWordCount, 10) || 1);
        const chunkMinimumCount = (normalizedMode === 'gender' || normalizedMode === 'self-check')
            ? 1
            : minimumCount;
        const allowedCategoryLookup = {};
        uniqueIntList(selectedIds || []).forEach(function (categoryId) {
            allowedCategoryLookup[categoryId] = true;
        });
        const invalidResult = function () {
            return {
                chunks: [],
                hasChunkContract: !!(plan && Array.isArray(plan.chunks)),
                invalid: true
            };
        };
        const strictCount = function (value) {
            return (typeof value === 'number' && Number.isSafeInteger(value) && value >= 0)
                ? value
                : null;
        };
        const strictIdList = function (value, maxItems, requireAllowedCategory) {
            if (!Array.isArray(value) || value.length > maxItems) {
                return null;
            }
            const ids = [];
            const seen = {};
            for (let index = 0; index < value.length; index++) {
                const id = value[index];
                if (typeof id !== 'number' || !Number.isSafeInteger(id) || id <= 0 || seen[id]) {
                    return null;
                }
                if (requireAllowedCategory && (!allowedCategoryLookup[id] || !categoryIdIsLaunchable(id))) {
                    return null;
                }
                seen[id] = true;
                ids.push(id);
            }
            return ids;
        };
        const sameIdList = function (left, right) {
            if (!Array.isArray(left) || !Array.isArray(right) || left.length !== right.length) {
                return false;
            }
            for (let index = 0; index < left.length; index++) {
                if (left[index] !== right[index]) {
                    return false;
                }
            }
            return true;
        };

        if (
            !plan
            || normalizeMode(plan.mode || '') !== normalizedMode
            || !Array.isArray(plan.chunks)
            || plan.truncated !== false
        ) {
            return invalidResult();
        }
        const matchedCount = strictCount(plan.matched_count);
        const plannedCount = strictCount(plan.planned_count);
        const chunkCount = strictCount(plan.chunk_count);
        const aliasCategoryIds = strictIdList(plan.category_ids, 8, true);
        const aliasWordIds = strictIdList(plan.word_ids, 30, false);
        if (
            matchedCount === null
            || plannedCount === null
            || chunkCount === null
            || aliasCategoryIds === null
            || aliasWordIds === null
            || chunkCount !== plan.chunks.length
        ) {
            return invalidResult();
        }

        const rawChunks = plan.chunks;
        const seenWordIds = {};
        const chunks = [];
        let invalid = false;
        let containsUndersizedChunk = false;

        rawChunks.forEach(function (rawChunk) {
            if (invalid) { return; }
            if (!rawChunk || typeof rawChunk !== 'object' || Array.isArray(rawChunk)) {
                invalid = true;
                return;
            }
            const categoryIds = strictIdList(rawChunk.category_ids, 8, true);
            const sessionWordIds = strictIdList(rawChunk.word_ids, 30, false);
            if (!categoryIds || !categoryIds.length || !sessionWordIds || !sessionWordIds.length) {
                invalid = true;
                return;
            }
            const rawDetails = (rawChunk.details && typeof rawChunk.details === 'object' && !Array.isArray(rawChunk.details))
                ? rawChunk.details
                : {};
            if (
                normalizedMode === 'gender'
                && (
                    typeof rawDetails.gender_level !== 'number'
                    || !Number.isSafeInteger(rawDetails.gender_level)
                    || rawDetails.gender_level < 1
                    || rawDetails.gender_level > 3
                )
            ) {
                invalid = true;
                return;
            }
            if (
                normalizedMode === 'gender'
                && sessionWordIds.length > (rawDetails.gender_level === 1 ? 10 : 15)
            ) {
                invalid = true;
                return;
            }
            if (sessionWordIds.length < chunkMinimumCount) {
                containsUndersizedChunk = true;
            }

            sessionWordIds.forEach(function (wordId) {
                if (seenWordIds[wordId]) {
                    invalid = true;
                    return;
                }
                seenWordIds[wordId] = true;
            });
            if (!invalid) {
                chunks.push({
                    category_ids: categoryIds,
                    session_word_ids: sessionWordIds,
                    category_label_override: String(rawChunk.category_label_override || '').trim(),
                    details: Object.keys(rawDetails).length
                        ? Object.assign({}, fallbackDetails || {}, rawDetails)
                        : Object.assign({}, fallbackDetails || {})
                });
            }
        });

        const plannedWordCount = Object.keys(seenWordIds).length;
        const firstChunk = chunks.length ? chunks[0] : null;
        if (
            invalid
            || plannedCount !== matchedCount
            || matchedCount !== plannedWordCount
            || (firstChunk && (
                !sameIdList(aliasCategoryIds, firstChunk.category_ids)
                || !sameIdList(aliasWordIds, firstChunk.session_word_ids)
            ))
            || (!firstChunk && (aliasCategoryIds.length || aliasWordIds.length))
        ) {
            invalid = true;
        }
        if (!invalid && matchedCount < minimumCount) {
            return {
                chunks: [],
                hasChunkContract: true,
                invalid: false
            };
        }
        if (!invalid && containsUndersizedChunk) {
            invalid = true;
        }

        return {
            chunks: invalid ? [] : chunks,
            hasChunkContract: true,
            invalid: invalid
        };
    }

    function launchBoundedSelectionPlan(serverPlan, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const normalizedMode = normalizeMode(
            opts.mode || (serverPlan && serverPlan.mode) || 'practice'
        ) || 'practice';
        const selectedIds = uniqueIntList(opts.categoryIds || opts.category_ids || []);
        const minimumWordCount = Math.max(1, parseInt(opts.minimumWordCount, 10) || 1);
        const launchDetails = (opts.details && typeof opts.details === 'object')
            ? Object.assign({}, opts.details)
            : {};
        const normalizedPlan = normalizeBoundedSelectionPlanChunks(
            serverPlan,
            launchDetails,
            selectedIds,
            minimumWordCount,
            normalizedMode
        );
        const planChunks = normalizedPlan.chunks;
        if (!planChunks.length) {
            chunkSession = null;
            if (typeof opts.onEmpty === 'function') {
                opts.onEmpty(normalizedPlan);
            }
            return false;
        }

        if (normalizedMode === 'gender') {
            let completedBefore = 0;
            planChunks.forEach(function (entry) {
                entry.details = Object.assign({}, entry.details || {}, {
                    logical_session_completed_before: completedBefore
                });
                completedBefore += uniqueIntList(entry.session_word_ids || []).length;
            });
        }

        const logicalSessionWordIds = [];
        const logicalSessionCategoryIds = [];
        planChunks.forEach(function (entry) {
            uniqueIntList(entry.session_word_ids || []).forEach(function (wordId) {
                logicalSessionWordIds.push(wordId);
            });
            uniqueIntList(entry.category_ids || []).forEach(function (categoryId) {
                if (logicalSessionCategoryIds.indexOf(categoryId) === -1) {
                    logicalSessionCategoryIds.push(categoryId);
                }
            });
        });

        const categoryLabelOverride = String(opts.categoryLabelOverride || '').trim();
        const source = String(opts.source || 'wordset_progress_bounded_start');
        const firstEntry = planChunks[0];
        if (planChunks.length > 1) {
            chunkSession = {
                mode: normalizedMode,
                chunks: planChunks,
                index: 0,
                matched_count: logicalSessionWordIds.length,
                session_word_ids: logicalSessionWordIds,
                category_ids: logicalSessionCategoryIds,
                star_mode: 'normal',
                details: launchDetails,
                category_label_override: categoryLabelOverride,
                request_timeout_ms: opts.continuationRequestTimeoutMs || opts.requestTimeoutMs,
                bounded_selection_plan: true,
                continuous: boundedModeAutomaticallyContinues(normalizedMode),
                supports_continuation: boundedModeSupportsContinuation(normalizedMode)
            };
            const activeSession = chunkSession;
            if (activeSession.supports_continuation) {
                launchContinuousChunkSession(activeSession, {
                    source: source,
                    requestTimeoutMs: opts.requestTimeoutMs,
                    launchUi: opts.launchUi,
                    launchUiCleanup: opts.launchUiCleanup,
                    launchToken: opts.launchToken,
                    isLaunchCurrent: typeof opts.isLaunchCurrent === 'function' ? opts.isLaunchCurrent : null,
                    onLaunchRequest: typeof opts.onLaunchRequest === 'function' ? opts.onLaunchRequest : null,
                    onLaunchCommitted: function () {
                        if (typeof opts.onLaunchCommitted === 'function') {
                            opts.onLaunchCommitted();
                        }
                    },
                    onLaunchStage: typeof opts.onLaunchStage === 'function' ? opts.onLaunchStage : null,
                    onLaunchFailure: function () {
                        if (chunkSession === activeSession) {
                            chunkSession = null;
                        }
                        if (typeof opts.onLaunchFailure === 'function') {
                            opts.onLaunchFailure();
                        }
                    },
                    onLaunchCanceled: typeof opts.onLaunchCanceled === 'function' ? opts.onLaunchCanceled : null
                });
                return true;
            }

            launchFlashcards(normalizedMode, firstEntry.category_ids, firstEntry.session_word_ids, {
                source: source,
                requestTimeoutMs: opts.requestTimeoutMs,
                chunked: true,
                sessionStarMode: 'normal',
                randomizeSessionCategoryOrder: false,
                allowSessionCategoryDisplay: true,
                skipCompatibilityFilter: true,
                preserveCategoryOrder: true,
                categoryLabelOverride: firstEntry.category_label_override || categoryLabelOverride,
                details: firstEntry.details,
                launchUi: opts.launchUi,
                launchUiCleanup: opts.launchUiCleanup,
                launchToken: opts.launchToken,
                boundedSelectionPlan: true,
                rejectOnLoadFailure: true,
                suppressFailureAlert: typeof opts.onLaunchFailure === 'function',
                isLaunchCurrent: typeof opts.isLaunchCurrent === 'function' ? opts.isLaunchCurrent : null,
                onLaunchRequest: typeof opts.onLaunchRequest === 'function' ? opts.onLaunchRequest : null,
                onLaunchCommitted: function () {
                    if (typeof opts.onLaunchCommitted === 'function') {
                        opts.onLaunchCommitted();
                    }
                },
                onLaunchStage: typeof opts.onLaunchStage === 'function' ? opts.onLaunchStage : null,
                onLaunchFailure: function () {
                    if (chunkSession === activeSession) {
                        chunkSession = null;
                    }
                    if (typeof opts.onLaunchFailure === 'function') {
                        opts.onLaunchFailure();
                    }
                },
                onLaunchCanceled: typeof opts.onLaunchCanceled === 'function' ? opts.onLaunchCanceled : null
            });
            return true;
        }

        chunkSession = null;
        launchFlashcards(normalizedMode, firstEntry.category_ids, firstEntry.session_word_ids, {
            source: source,
            requestTimeoutMs: opts.requestTimeoutMs,
            chunked: false,
            sessionStarMode: 'normal',
            randomizeSessionCategoryOrder: normalizedMode === 'practice',
            allowSessionCategoryDisplay: true,
            skipCompatibilityFilter: true,
            preserveCategoryOrder: normalizedMode !== 'practice',
            categoryLabelOverride: firstEntry.category_label_override || categoryLabelOverride,
            details: firstEntry.details,
            launchUi: opts.launchUi,
            launchUiCleanup: opts.launchUiCleanup,
            launchToken: opts.launchToken,
            boundedSelectionPlan: true,
            rejectOnLoadFailure: true,
            suppressFailureAlert: typeof opts.onLaunchFailure === 'function',
            logicalSessionWordIds: normalizedMode === 'practice' ? logicalSessionWordIds : firstEntry.session_word_ids,
            logicalSessionCategoryIds: normalizedMode === 'practice' ? logicalSessionCategoryIds : firstEntry.category_ids,
            onLaunchFailure: function () {
                if (typeof opts.onLaunchFailure === 'function') {
                    opts.onLaunchFailure();
                }
            },
            onLaunchCanceled: typeof opts.onLaunchCanceled === 'function' ? opts.onLaunchCanceled : null,
            isLaunchCurrent: typeof opts.isLaunchCurrent === 'function' ? opts.isLaunchCurrent : null,
            onLaunchRequest: typeof opts.onLaunchRequest === 'function' ? opts.onLaunchRequest : null,
            onLaunchCommitted: function () {
                if (typeof opts.onLaunchCommitted === 'function') {
                    opts.onLaunchCommitted();
                }
            },
            onLaunchStage: typeof opts.onLaunchStage === 'function' ? opts.onLaunchStage : null
        });
        return true;
    }

    function normalizeBoundedLearningSelectionPlanChunks(serverPlan, fallbackDetails, selectedCategoryIds, candidateWordIds) {
        const plan = (serverPlan && typeof serverPlan === 'object' && !Array.isArray(serverPlan))
            ? serverPlan
            : null;
        const allowedCategoryLookup = {};
        uniqueIntList(selectedCategoryIds || []).forEach(function (categoryId) {
            allowedCategoryLookup[categoryId] = true;
        });
        const candidateWordLookup = {};
        uniqueIntList(candidateWordIds || []).forEach(function (wordId) {
            candidateWordLookup[wordId] = true;
        });
        const hasCandidateScope = Object.keys(candidateWordLookup).length > 0;
        const invalidResult = function () {
            return {
                chunks: [],
                matchedCount: 0,
                plannedCount: 0,
                hasChunkContract: !!(plan && Array.isArray(plan.chunks)),
                invalid: true
            };
        };
        const strictCount = function (value) {
            return (typeof value === 'number' && Number.isSafeInteger(value) && value >= 0)
                ? value
                : null;
        };
        const strictIdList = function (value, maxItems, requireAllowedCategory) {
            if (!Array.isArray(value) || value.length > maxItems) {
                return null;
            }
            const ids = [];
            const seen = {};
            for (let index = 0; index < value.length; index += 1) {
                const id = value[index];
                if (typeof id !== 'number' || !Number.isSafeInteger(id) || id <= 0 || seen[id]) {
                    return null;
                }
                if (requireAllowedCategory && (!allowedCategoryLookup[id] || !categoryIdIsLaunchable(id))) {
                    return null;
                }
                seen[id] = true;
                ids.push(id);
            }
            return ids;
        };
        const sameIdList = function (left, right) {
            if (!Array.isArray(left) || !Array.isArray(right) || left.length !== right.length) {
                return false;
            }
            for (let index = 0; index < left.length; index += 1) {
                if (left[index] !== right[index]) {
                    return false;
                }
            }
            return true;
        };

        if (
            !plan
            || normalizeMode(plan.mode || '') !== 'learning'
            || !Array.isArray(plan.chunks)
            || plan.truncated !== false
        ) {
            return invalidResult();
        }

        const matchedCount = strictCount(plan.matched_count);
        const plannedCount = strictCount(plan.planned_count);
        const expandedCount = strictCount(plan.expanded_count);
        const chunkCount = strictCount(plan.chunk_count);
        const aliasCategoryIds = strictIdList(plan.category_ids, 8, true);
        const aliasWordIds = strictIdList(plan.word_ids, CHUNK_SIZE, false);
        const aliasTargetWordIds = strictIdList(plan.target_word_ids, CHUNK_SIZE, false);
        const aliasCompatibilityKey = String(plan.compatibility_key || '').trim();
        if (
            matchedCount === null
            || plannedCount === null
            || expandedCount === null
            || chunkCount === null
            || aliasCategoryIds === null
            || aliasWordIds === null
            || aliasTargetWordIds === null
            || plannedCount !== matchedCount + expandedCount
            || chunkCount !== plan.chunks.length
        ) {
            return invalidResult();
        }

        // Level and daily plans specify their exact targets independently of ordinary Learn.
        const exactLevelQuiz = fallbackDetails.curriculum_exact === true && hasCandidateScope;
        const dailyLearn = exactLevelQuiz && fallbackDetails.daily_goal_reason === 'learn';
        if (exactLevelQuiz && ((!dailyLearn && (chunkCount !== 1 || expandedCount !== 0))
            || plannedCount !== Object.keys(candidateWordLookup).length)) {
            return invalidResult();
        }
        // A New-only launch may have a single target. Never accept filler words
        // or apply this exception to a Progress or curriculum candidate list.
        const newOnly = !hasCandidateScope && fallbackDetails.priority_focus === 'new';
        if (newOnly && (plan.criteria !== 'new' || expandedCount !== 0)) {
            return invalidResult();
        }
        // An ordinary short Learn plan must cover the entire unfiltered category in one chunk.
        const shortCategoryPlan = !exactLevelQuiz && plan.minimum_words === MIN_ACTIVITY_WORDS;
        if (shortCategoryPlan && (
            Object.keys(allowedCategoryLookup).length !== 1
            || hasCandidateScope
            || plan.criteria !== ''
            || normalizePriorityFocus(fallbackDetails.priority_focus || '') !== ''
            || chunkCount !== 1
            || expandedCount !== 0
            || plannedCount >= LEARNING_MIN_CHUNK_SIZE
        )) {
            return invalidResult();
        }
        const minimumWords = Math.max(
            dailyLearn ? 2 : (exactLevelQuiz || newOnly) ? 1 : (shortCategoryPlan ? getSelectionMinimumWordCount() : LEARNING_MIN_CHUNK_SIZE),
            Number(fallbackDetails.recommended_learn_minimum) || 0
        );

        const seenLaunchWordIds = {};
        const seenTargetWordIds = {};
        const chunks = [];
        let invalid = false;

        plan.chunks.forEach(function (rawChunk) {
            if (invalid) { return; }
            if (!rawChunk || typeof rawChunk !== 'object' || Array.isArray(rawChunk)) {
                invalid = true;
                return;
            }

            const categoryIds = strictIdList(rawChunk.category_ids, 8, true);
            const sessionWordIds = strictIdList(rawChunk.word_ids, CHUNK_SIZE, false);
            const targetWordIds = strictIdList(rawChunk.target_word_ids, CHUNK_SIZE, false);
            const compatibilityKey = String(rawChunk.compatibility_key || '').trim();
            if (
                !categoryIds
                || !categoryIds.length
                || !sessionWordIds
                || sessionWordIds.length < minimumWords
                || !targetWordIds
                || !targetWordIds.length
                || !compatibilityKey
            ) {
                invalid = true;
                return;
            }

            const sessionLookup = {};
            sessionWordIds.forEach(function (wordId) {
                if (seenLaunchWordIds[wordId] || (exactLevelQuiz && !candidateWordLookup[wordId])) {
                    invalid = true;
                    return;
                }
                sessionLookup[wordId] = true;
                seenLaunchWordIds[wordId] = true;
            });
            targetWordIds.forEach(function (wordId) {
                if (
                    !sessionLookup[wordId]
                    || seenTargetWordIds[wordId]
                    || (hasCandidateScope && !candidateWordLookup[wordId])
                ) {
                    invalid = true;
                    return;
                }
                seenTargetWordIds[wordId] = true;
            });
            if (invalid) { return; }

            // Only a short daily batch may bring familiar peers from its own target lessons.
            if (dailyLearn && sessionWordIds.length > targetWordIds.length) {
                const owners = fallbackDetails.word_category_ids;
                const targetLessons = new Set(targetWordIds.map(id => owners[id]));
                if (sessionWordIds.length > 4 || sessionWordIds.some(id => !targetLessons.has(owners[id]))) {
                    invalid = true;
                    return;
                }
            }

            const computedCompatibilityKey = getCategoryCompatibilityKey(categoryIds[0], {
                mode: 'learning',
                requireMatchingPresentation: true
            });
            if (
                !computedCompatibilityKey
                || compatibilityKey !== computedCompatibilityKey
                || categoryIds.some(function (categoryId) {
                    return getCategoryCompatibilityKey(categoryId, {
                        mode: 'learning',
                        requireMatchingPresentation: true
                    }) !== computedCompatibilityKey;
                })
            ) {
                invalid = true;
                return;
            }

            chunks.push({
                category_ids: categoryIds,
                session_word_ids: sessionWordIds,
                target_word_ids: targetWordIds,
                compatibility_key: compatibilityKey,
                category_label_override: String(rawChunk.category_label_override || '').trim(),
                details: (rawChunk.details && typeof rawChunk.details === 'object' && !Array.isArray(rawChunk.details))
                    ? Object.assign({}, fallbackDetails || {}, rawChunk.details, { target_word_ids: targetWordIds.slice() })
                    : Object.assign({}, fallbackDetails || {}, { target_word_ids: targetWordIds.slice() })
            });
        });

        const firstChunk = chunks.length ? chunks[0] : null;
        if (
            invalid
            || matchedCount !== Object.keys(seenTargetWordIds).length
            || plannedCount !== Object.keys(seenLaunchWordIds).length
            || (firstChunk && (
                !sameIdList(aliasCategoryIds, firstChunk.category_ids)
                || !sameIdList(aliasWordIds, firstChunk.session_word_ids)
                || !sameIdList(aliasTargetWordIds, firstChunk.target_word_ids)
                || aliasCompatibilityKey !== firstChunk.compatibility_key
            ))
            || (!firstChunk && (
                aliasCategoryIds.length
                || aliasWordIds.length
                || aliasTargetWordIds.length
                || aliasCompatibilityKey
            ))
        ) {
            return invalidResult();
        }

        if (!matchedCount) {
            return {
                chunks: [],
                matchedCount: 0,
                plannedCount: 0,
                hasChunkContract: true,
                invalid: false
            };
        }
        if (!chunks.length || matchedCount < 1 || plannedCount < minimumWords) {
            return invalidResult();
        }

        return {
            chunks: chunks,
            matchedCount: matchedCount,
            plannedCount: plannedCount,
            hasChunkContract: true,
            invalid: false
        };
    }

    function launchBoundedLearningSelectionPlan(serverPlan, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const selectedCategoryIds = uniqueIntList(opts.categoryIds || opts.category_ids || []);
        const candidateWordIds = uniqueIntList(opts.candidateWordIds || opts.candidate_word_ids || []);
        const launchDetails = (opts.details && typeof opts.details === 'object')
            ? Object.assign({}, opts.details)
            : {};
        const normalizedPlan = normalizeBoundedLearningSelectionPlanChunks(
            serverPlan,
            launchDetails,
            selectedCategoryIds,
            candidateWordIds
        );
        const planChunks = normalizedPlan.chunks;
        if (!planChunks.length) {
            chunkSession = null;
            if (typeof opts.onEmpty === 'function') {
                opts.onEmpty(normalizedPlan);
            }
            return false;
        }

        const dailyLearn = launchDetails.daily_goal_reason === 'learn';
        const plannedSessionWordIds = [];
        const plannedCategoryIds = [];
        planChunks.forEach(function (entry) {
            uniqueIntList(dailyLearn ? entry.target_word_ids : entry.session_word_ids).forEach(function (wordId) {
                plannedSessionWordIds.push(wordId);
            });
            uniqueIntList(entry.category_ids || []).forEach(function (categoryId) {
                if (plannedCategoryIds.indexOf(categoryId) === -1) {
                    plannedCategoryIds.push(categoryId);
                }
            });
        });

        const categoryLabelOverride = String(opts.categoryLabelOverride || '').trim();
        const source = String(opts.source || 'wordset_progress_bounded_start');
        const firstEntry = planChunks[0];
        if (planChunks.length > 1) {
            chunkSession = {
                mode: 'learning',
                chunks: planChunks,
                index: 0,
                matched_count: normalizedPlan.matchedCount,
                planned_count: normalizedPlan.plannedCount,
                session_word_ids: plannedSessionWordIds,
                category_ids: plannedCategoryIds,
                star_mode: 'normal',
                details: launchDetails,
                category_label_override: categoryLabelOverride,
                request_timeout_ms: opts.continuationRequestTimeoutMs || opts.requestTimeoutMs,
                bounded_selection_plan: true,
                continuous: dailyLearn,
                supports_continuation: dailyLearn
            };
        } else {
            chunkSession = null;
        }

        const activeSession = chunkSession;
        const onLaunchFailure = function () {
            if (activeSession && chunkSession === activeSession) {
                chunkSession = null;
            }
            if (typeof opts.onLaunchFailure === 'function') {
                opts.onLaunchFailure();
            }
        };
        if (activeSession?.supports_continuation) {
            return launchContinuousChunkSession(activeSession, Object.assign({}, opts, { source, onLaunchFailure }));
        }

        launchFlashcards('learning', firstEntry.category_ids, firstEntry.session_word_ids, {
            source: source,
            requestTimeoutMs: opts.requestTimeoutMs,
            chunked: planChunks.length > 1,
            sessionStarMode: 'normal',
            randomizeSessionCategoryOrder: false,
            allowSessionCategoryDisplay: true,
            skipCompatibilityFilter: true,
            preserveCategoryOrder: true,
            categoryLabelOverride: firstEntry.category_label_override || categoryLabelOverride,
            details: firstEntry.details,
            launchUi: opts.launchUi,
            launchUiCleanup: opts.launchUiCleanup,
            launchToken: opts.launchToken,
            boundedSelectionPlan: true,
            rejectOnLoadFailure: true,
            suppressFailureAlert: typeof opts.onLaunchFailure === 'function',
            isLaunchCurrent: typeof opts.isLaunchCurrent === 'function' ? opts.isLaunchCurrent : null,
            onLaunchRequest: typeof opts.onLaunchRequest === 'function' ? opts.onLaunchRequest : null,
            onLaunchCommitted: function () {
                if (typeof opts.onLaunchCommitted === 'function') {
                    opts.onLaunchCommitted();
                }
            },
            onLaunchStage: typeof opts.onLaunchStage === 'function' ? opts.onLaunchStage : null,
            onLaunchFailure: onLaunchFailure,
            onLaunchCanceled: typeof opts.onLaunchCanceled === 'function' ? opts.onLaunchCanceled : null
        });
        return true;
    }

    function getChunkContinueLabel() {
        if (!chunkSession || !Array.isArray(chunkSession.chunks) || !chunkSession.chunks.length) {
            return i18n.continueLabel || '';
        }
        const nextPosition = Math.min(chunkSession.chunks.length, chunkSession.index + 2);
        return String(i18n.continueLabel || '') + ' \u00b7 ' + nextPosition + '/' + chunkSession.chunks.length;
    }

    function renderChunkResultsActions() {
        if (!chunkSession || !chunkSession.chunks || !chunkSession.chunks.length) {
            return false;
        }

        hideWordsetResultsActions();
        $('#quiz-results').show();

        const $actions = $('#ll-study-results-actions');
        const $same = $('#ll-study-results-same-chunk');
        const $different = $('#ll-study-results-different-chunk');
        const $next = $('#ll-study-results-next-chunk');
        const $suggestion = $('#ll-study-results-suggestion');
        const isContinuousSession = !!chunkSession.continuous;
        const isGenderSession = normalizeMode(chunkSession.mode) === 'gender';
        const hasNext = chunkSession.index < (chunkSession.chunks.length - 1)
            && (!isContinuousSession || isGenderSession);

        if (!$actions.length || !$same.length || !$next.length) {
            return false;
        }

        $('#quiz-mode-buttons').hide();
        if (!isGenderSession) {
            $('#ll-gender-results-actions').hide();
        }
        $('#restart-quiz').hide();

        const matchedCount = Math.max(0, parseInt(chunkSession.matched_count, 10) || 0);
        if ($suggestion.length && matchedCount > 0) {
            $suggestion.text(formatTemplate(i18n.selectionWordsOnly || '', [matchedCount])).show();
        }

        setResultsButtonContent($same, '<span class="ll-vocab-lesson-mode-icon" aria-hidden="true" data-emoji="↻"></span>', i18n.repeatLabel || '');
        if (isGenderSession) {
            // Gender owns its adaptive same-set action (advance, retry, or
            // fallback). The generic transport contributes only exact-scope
            // Continue so those two decisions remain distinct.
            $same.hide().off('click.llWordsetChunk');
        } else {
            $same.show().prop('disabled', false).off('click').on('click.llWordsetChunk', function (e) {
                e.preventDefault();
                e.stopImmediatePropagation();
                if (!chunkSession || chunkSession.repeat_pending) { return; }
                const activeSession = chunkSession;
                if (activeSession.continuous) {
                    activeSession.repeat_pending = true;
                    $same.prop('disabled', true);
                    launchContinuousChunkSession(activeSession, {
                        source: 'wordset_logical_session_repeat',
                        requestTimeoutMs: activeSession.request_timeout_ms,
                        onLaunchCommitted: function () {
                            if (chunkSession === activeSession) {
                                delete activeSession.repeat_pending;
                            }
                        },
                        onLaunchFailure: function () {
                            if (chunkSession !== activeSession) { return; }
                            delete activeSession.repeat_pending;
                            renderChunkResultsActions();
                        }
                    });
                    return;
                }
                const currentEntry = getChunkSessionEntry(activeSession, activeSession.index);
                if (!currentEntry) { return; }
                activeSession.repeat_pending = true;
                $same.prop('disabled', true);
                launchFlashcards(activeSession.mode, currentEntry.category_ids, currentEntry.session_word_ids, {
                    source: 'wordset_chunk_repeat',
                    requestTimeoutMs: activeSession.request_timeout_ms,
                    chunked: true,
                    sessionStarMode: activeSession.star_mode || 'normal',
                    categoryLabelOverride: currentEntry.category_label_override,
                    details: currentEntry.details,
                    boundedSelectionPlan: !!activeSession.bounded_selection_plan,
                    logicalSessionWordIds: activeSession.session_word_ids,
                    logicalSessionCategoryIds: activeSession.category_ids,
                    boundedSessionContinuation: activeSession.supports_continuation
                        && activeSession.index < activeSession.chunks.length - 1
                        ? activeSession.continuation
                        : null,
                    rejectOnLoadFailure: !!activeSession.bounded_selection_plan,
                    suppressFailureAlert: !!activeSession.bounded_selection_plan,
                    onLaunchCommitted: function () {
                        if (chunkSession !== activeSession) { return; }
                        delete activeSession.repeat_pending;
                    },
                    onLaunchFailure: function () {
                        if (chunkSession !== activeSession) { return; }
                        delete activeSession.repeat_pending;
                        renderChunkResultsActions();
                    },
                    onLaunchCanceled: function () {
                        delete activeSession.repeat_pending;
                    }
                });
            });
        }

        if ($different.length) {
            $different.hide().off('click.llWordsetChunk');
        }

        if (hasNext) {
            setResultsButtonContent($next, getModeIconMarkup(chunkSession.mode, 'll-vocab-lesson-mode-icon'), getChunkContinueLabel(), {mode: chunkSession.mode});
            $next.show().prop('disabled', false).off('click').on('click.llWordsetChunk', function (e) {
                e.preventDefault();
                e.stopImmediatePropagation();
                if (!chunkSession) { return; }
                if (chunkSession.index >= chunkSession.chunks.length - 1) { return; }
                if (Number.isFinite(parseInt(chunkSession.pending_index, 10))) { return; }
                const activeSession = chunkSession;
                const previousIndex = activeSession.index;
                const nextIndex = previousIndex + 1;
                const nextEntry = getChunkSessionEntry(activeSession, nextIndex);
                if (!nextEntry) { return; }
                if (isGenderSession && activeSession.supports_continuation) {
                    const main = window.LLFlashcards && window.LLFlashcards.Main;
                    $next.prop('disabled', true);
                    if (!main || typeof main.tryContinueLogicalSession !== 'function' || !main.tryContinueLogicalSession()) {
                        $next.prop('disabled', false);
                    }
                    return;
                }
                activeSession.pending_index = nextIndex;
                $next.prop('disabled', true);
                launchFlashcards(chunkSession.mode, nextEntry.category_ids, nextEntry.session_word_ids, {
                    source: 'wordset_chunk_continue',
                    requestTimeoutMs: activeSession.request_timeout_ms,
                    chunked: true,
                    sessionStarMode: chunkSession.star_mode || 'normal',
                    categoryLabelOverride: nextEntry.category_label_override,
                    details: nextEntry.details,
                    boundedSelectionPlan: !!chunkSession.bounded_selection_plan,
                    rejectOnLoadFailure: !!chunkSession.bounded_selection_plan,
                    suppressFailureAlert: !!chunkSession.bounded_selection_plan,
                    onLaunchCommitted: function () {
                        if (chunkSession !== activeSession) { return; }
                        activeSession.index = nextIndex;
                        delete activeSession.pending_index;
                    },
                    onLaunchFailure: function () {
                        if (chunkSession !== activeSession) { return; }
                        activeSession.index = previousIndex;
                        delete activeSession.pending_index;
                        renderChunkResultsActions();
                    },
                    onLaunchCanceled: function () {
                        if (activeSession.pending_index === nextIndex) {
                            delete activeSession.pending_index;
                        }
                    }
                });
            });
        } else if (!showCurriculumResultAction($next, chunkSession.details, chunkSession.category_ids)) {
            $next.hide().off('click.llWordsetChunk');
        }

        if (isGenderSession && !hasNext) {
            $actions.hide();
        } else {
            $actions.show();
        }
        return true;
    }

    function openFlashcardLaunchLoadingState(mode) {
        // Progress resolves IDs and media before launchFlashcards. Resume the
        // listening context now while the selection or Retry click is active.
        if (view === 'progress' && mode === 'listening') warmupFlashcardVisualizerContext();
        $('#ll-wordset-quiz-reload').remove();
        pauseMainCategorySearchForFlashcardLaunch();
        const $popup = $('#ll-tools-flashcard-popup');
        const $quizPopup = $('#ll-tools-flashcard-quiz-popup');
        const wasVisible = $popup.is(':visible') || $quizPopup.is(':visible');
        const $loading = $('#ll-tools-loading-animation');
        const $loadingStatus = $('#ll-tools-loading-status');
        const quizPopupHadAriaHidden = $quizPopup.is('[aria-hidden]');
        const quizPopupAriaHidden = $quizPopup.attr('aria-hidden');
        const previousQuizMode = $quizPopup.attr('data-ll-active-quiz-mode');
        const loadingStatusWasHidden = $loadingStatus.length ? $loadingStatus.prop('hidden') : true;

        $('body').addClass('ll-tools-flashcard-open');
        $popup.show();
        $quizPopup
            .attr('data-ll-active-quiz-mode', mode)
            .show()
            .addClass('ll-round-loading-active ll-round-loading-instant')
            .attr('aria-hidden', 'false')
            .attr('aria-busy', 'true');

        if ($loadingStatus.length) {
            $loadingStatus.prop('hidden', false);
        }

        if ($loading.length) {
            const $body = $('body');
            if ($body.length && $loading.parent()[0] !== $body[0]) {
                $loading.appendTo($body);
            }
            $loading.show();
        }

        if (window.LLFlashcards && window.LLFlashcards.Dom && typeof window.LLFlashcards.Dom.showLoading === 'function') {
            try { window.LLFlashcards.Dom.showLoading(); } catch (_) { /* no-op */ }
        }

        const ui = {
            $popup: $popup,
            $quizPopup: $quizPopup,
            $loadingStatus: $loadingStatus,
            wasVisible: wasVisible,
            quizPopupHadAriaHidden: quizPopupHadAriaHidden,
            quizPopupAriaHidden: quizPopupAriaHidden,
            previousQuizMode: previousQuizMode,
            loadingStatusWasHidden: loadingStatusWasHidden
        };
        const assets = document.querySelector('template[data-ll-quiz-assets]');
        if (assets) {
            pendingFlashcardAssetUi = ui;
            ui.trigger = document.activeElement;
            $quizPopup.addClass('ll-wordset-quiz-assets-pending');
            $loading.addClass('ll-wordset-quiz-loader');
            const close = $quizPopup.find('#ll-tools-close-flashcard')[0];
            if (close) close.focus();
            const handlePendingInput = function (event) {
                if (event.type === 'keydown' && event.key === 'Tab' && close) {
                    event.preventDefault();
                    close.focus();
                    return;
                }
                if (event.type === 'keydown' && event.key !== 'Escape') return;
                event.preventDefault();
                event.stopImmediatePropagation();
                cancelFlashcardLaunch();
            };
            if (close) close.addEventListener('click', handlePendingInput, true);
            document.addEventListener('keydown', handlePendingInput, true);
            let assetTimer;
            ui.releaseAssetFeedback = function () {
                window.clearTimeout(assetTimer);
                $quizPopup.removeClass('ll-wordset-quiz-assets-pending');
                $loading.removeClass('ll-wordset-quiz-loader');
                if (close) close.removeEventListener('click', handlePendingInput, true);
                document.removeEventListener('keydown', handlePendingInput, true);
                pendingFlashcardAssetUi = null;
                ui.releaseAssetFeedback = null;
                ui.waitForAssets = null;
            };
            // Start immediately. A long daily plan can still be preparing after
            // 30s. Only time out when the missing assets actually block launch.
            const load = window.llToolsLoadFlashcardAssets;
            const ready = typeof load === 'function' ? load(assets).catch(function (error) {
                // Successful tags have left the template. Retry only the unfinished
                // part, once, while this launch still owns the popup.
                if (pendingFlashcardAssetUi !== ui || !assets.isConnected) throw error;
                return load(assets);
            }).then(() => true, () => false) : Promise.resolve(false);
            ui.waitForAssets = function () {
                return new Promise(function (resolve) {
                    assetTimer = window.setTimeout(() => resolve('timeout'), 30000);
                    ready.then(resolve);
                });
            };
        }
        return ui;
    }

    function closeFlashcardLaunchLoadingState(launchUi) {
        const ui = (launchUi && typeof launchUi === 'object') ? launchUi : {};
        if (ui.releaseAssetFeedback) ui.releaseAssetFeedback();
        const $popup = (ui.$popup && ui.$popup.length) ? ui.$popup : $('#ll-tools-flashcard-popup');
        const $quizPopup = (ui.$quizPopup && ui.$quizPopup.length) ? ui.$quizPopup : $('#ll-tools-flashcard-quiz-popup');
        const $loadingStatus = (ui.$loadingStatus && ui.$loadingStatus.length)
            ? ui.$loadingStatus
            : $('#ll-tools-loading-status');

        if (window.LLFlashcards && window.LLFlashcards.Dom && typeof window.LLFlashcards.Dom.hideLoading === 'function') {
            try { window.LLFlashcards.Dom.hideLoading(); } catch (_) { /* no-op */ }
        }

        $('#ll-tools-loading-animation').hide();
        $quizPopup
            .removeClass('ll-round-loading-active ll-round-loading-instant')
            .removeAttr('aria-busy')
            .attr('data-ll-active-quiz-mode', ui.previousQuizMode || null);
        if (ui.quizPopupHadAriaHidden) {
            $quizPopup.attr('aria-hidden', String(ui.quizPopupAriaHidden || ''));
        } else {
            $quizPopup.removeAttr('aria-hidden');
        }
        if ($loadingStatus.length) {
            $loadingStatus.prop('hidden', ui.loadingStatusWasHidden !== false);
        }

        if (!ui.wasVisible) {
            $('body').removeClass('ll-tools-flashcard-open ll-qpg-popup-active').css('overflow', '');
            $('html').css('overflow', '');
            $quizPopup.hide();
            $popup.hide();
            resumeMainCategorySearchAfterFlashcardClose();
            if (ui.trigger && ui.trigger.isConnected) ui.trigger.focus();
        }
    }

    function createFlashcardLaunchLoadingCleanup(launchUi) {
        let cleaned = false;
        return function () {
            if (cleaned) {
                return;
            }
            cleaned = true;
            closeFlashcardLaunchLoadingState(launchUi);
        };
    }

    function launchFlashcards(mode, categoryIds, sessionWordIds, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const hasReservedLaunchToken = Number.isInteger(opts.launchToken) && opts.launchToken >= 0;
        const reservedLaunchToken = hasReservedLaunchToken
            ? opts.launchToken
            : beginFlashcardLaunch();
        // Run inside the original user-gesture click stack when possible so
        // listening-mode visualizer can use analyser-driven bars instead of fallback waves.
        const normalizedMode = normalizeMode(mode) || 'practice';
        if (normalizedMode === 'listening') warmupFlashcardVisualizerContext();

        const sessionStarModeOverride = normalizeStarMode(opts.sessionStarMode || 'normal');
        const randomizeSessionCategoryOrder = !!opts.randomizeSessionCategoryOrder;
        const boundedSelectionPlan = !!opts.boundedSelectionPlan;
        const rejectOnLoadFailure = !!opts.rejectOnLoadFailure;
        const appendToLogicalSession = !!opts.appendToLogicalSession;
        const launchDetails = (opts.details && typeof opts.details === 'object') ? Object.assign({}, opts.details) : {};
        const allowSessionCategoryDisplay = !!(opts.allowSessionCategoryDisplay || launchDetails.allow_session_category_display);
        const preserveCategoryOrder = !!(opts.preserveCategoryOrder || launchDetails.preserve_category_order);
        const requestedCategoryLabelOverride = String(opts.categoryLabelOverride || '').trim();
        const hasLogicalSessionWordIds = Object.prototype.hasOwnProperty.call(opts, 'logicalSessionWordIds');
        const hasLogicalSessionCategoryIds = Object.prototype.hasOwnProperty.call(opts, 'logicalSessionCategoryIds');
        const logicalSessionWordIds = hasLogicalSessionWordIds
            ? uniqueIntList(opts.logicalSessionWordIds || [])
            : [];
        const logicalSessionCategoryIds = hasLogicalSessionCategoryIds
            ? uniqueIntList(opts.logicalSessionCategoryIds || [])
            : [];
        const boundedSessionContinuation = typeof opts.boundedSessionContinuation === 'function'
            ? opts.boundedSessionContinuation
            : null;
        const externalIsLaunchCurrent = typeof opts.isLaunchCurrent === 'function'
            ? opts.isLaunchCurrent
            : null;
        const launchIsCurrent = function () {
            if (!flashcardLaunchIsCurrent(reservedLaunchToken)) {
                return false;
            }
            if (!externalIsLaunchCurrent) {
                return true;
            }
            try {
                return externalIsLaunchCurrent() === true;
            } catch (_) {
                return false;
            }
        };
        let boundedSessionWordIdsByCategoryId = null;
        const onLaunchCommitted = typeof opts.onLaunchCommitted === 'function' ? opts.onLaunchCommitted : null;
        const onLaunchFailure = typeof opts.onLaunchFailure === 'function' ? opts.onLaunchFailure : null;
        const onLaunchCanceled = typeof opts.onLaunchCanceled === 'function' ? opts.onLaunchCanceled : null;
        const onLaunchStage = typeof opts.onLaunchStage === 'function' ? opts.onLaunchStage : null;
        const onLaunchRequest = typeof opts.onLaunchRequest === 'function' ? opts.onLaunchRequest : null;
        const notifyLaunchStage = function (stage) {
            if (launchIsCurrent() && onLaunchStage) {
                try { onLaunchStage(stage); } catch (_) { /* no-op */ }
            }
        };
        const noteLaunchRequest = function (request) {
            trackFlashcardLaunchRequest(reservedLaunchToken, request);
            if (launchIsCurrent() && onLaunchRequest) {
                try { onLaunchRequest(request); } catch (_) { /* no-op */ }
            }
        };
        let launchOutcomeNotified = false;
        const notifyLaunchCommitted = function () {
            if (launchOutcomeNotified) { return; }
            if (!launchIsCurrent()) {
                notifyLaunchCanceled();
                return;
            }
            launchOutcomeNotified = true;
            finishFlashcardLaunch(reservedLaunchToken);
            if (onLaunchCommitted) {
                try { onLaunchCommitted(); } catch (_) { /* no-op */ }
            }
        };
        const notifyLaunchFailure = function () {
            if (launchOutcomeNotified) { return; }
            if (!launchIsCurrent()) {
                notifyLaunchCanceled();
                return;
            }
            launchOutcomeNotified = true;
            finishFlashcardLaunch(reservedLaunchToken);
            if (onLaunchFailure) {
                try { onLaunchFailure(); } catch (_) { /* no-op */ }
            }
        };
        const notifyLaunchCanceled = function () {
            if (launchOutcomeNotified) { return; }
            launchOutcomeNotified = true;
            finishFlashcardLaunch(reservedLaunchToken);
            if (onLaunchCanceled) {
                try { onLaunchCanceled(); } catch (_) { /* no-op */ }
            }
        };
        const rejectStaleLaunch = function () {
            notifyLaunchCanceled();
        };
        if (!launchIsCurrent()) {
            rejectStaleLaunch();
            return;
        }
        const requestedIds = uniqueIntList(categoryIds || []);
        const ids = resolveLaunchCategoryIds(requestedIds, {
            preferCategoryId: requestedIds[0] || 0,
            fallbackCategoryIds: opts.fallbackCategoryIds || [],
            mode: normalizedMode,
            skipCompatibilityFilter: !!(opts.skipCompatibilityFilter || launchDetails.preserve_mixed_presentation)
        });

        if (!ids.length) {
            notifyLaunchFailure();
            if (!opts.suppressFailureAlert) {
                alert(i18n.noCategoriesSelected || '');
            }
            return;
        }

        const hasExplicitBoundedGenderPlan = normalizedMode === 'gender'
            && boundedSelectionPlan
            && Number.isSafeInteger(parseInt(launchDetails.gender_level, 10))
            && parseInt(launchDetails.gender_level, 10) >= 1
            && parseInt(launchDetails.gender_level, 10) <= 3;
        const finalMode = (
            normalizedMode === 'gender'
            && !hasExplicitBoundedGenderPlan
            && !selectionHasGenderSupport(ids)
        ) ? 'practice' : normalizedMode;
        const exactLevelSelection = boundedSelectionPlan && launchDetails.curriculum_exact === true;
        const singleTargetAllowed = (finalMode === 'listening' && launchDetails.curriculum_listening_stream) || (boundedSelectionPlan && (
            finalMode === 'gender' || finalMode === 'self-check' || exactLevelSelection || launchDetails.priority_focus === 'new'
        ));
        const launchChunkMinimum = Math.max(
            singleTargetAllowed ? 1 : getSelectionMinimumWordCount(),
            Number(launchDetails.recommended_learn_minimum) || 0
        );
        const sessionIds = uniqueIntList(sessionWordIds || []);
        const incrementalPractice = opts.incrementalPractice === true && finalMode === 'practice'
            && !sessionIds.length && !boundedSelectionPlan && !appendToLogicalSession;
        const providedLaunchUi = (opts.launchUi && typeof opts.launchUi === 'object') ? opts.launchUi : null;
        const hasProvidedLaunchUi = !!(providedLaunchUi &&
            providedLaunchUi.$popup && providedLaunchUi.$popup.length &&
            providedLaunchUi.$quizPopup && providedLaunchUi.$quizPopup.length);
        const launchUi = hasProvidedLaunchUi ? providedLaunchUi : openFlashcardLaunchLoadingState(finalMode);
        launchUi.$quizPopup.attr('data-ll-active-quiz-mode', finalMode);
        const launchUiCleanup = typeof opts.launchUiCleanup === 'function'
            ? opts.launchUiCleanup
            : createFlashcardLaunchLoadingCleanup(launchUi);
        const abortLaunch = function (message) {
            if (!launchIsCurrent()) {
                rejectStaleLaunch();
                return;
            }
            launchUiCleanup();
            notifyLaunchFailure();
            if (message && !opts.suppressFailureAlert) {
                alert(message);
            }
        };
        const invalidateBoundedLaunchHydration = function (categoryIdsToClear, wordIdsToClear) {
            if (!boundedSelectionPlan) {
                return;
            }

            const scopedWordIds = uniqueIntList(wordIdsToClear || []);
            uniqueIntList(categoryIdsToClear || []).forEach(function (categoryId) {
                const key = candidateScopedWordsKey(categoryId, scopedWordIds);
                if (key) {
                    delete candidateScopedWordsByCategory[key];
                }
            });

            const flashData = (window.llToolsFlashcardsData && typeof window.llToolsFlashcardsData === 'object')
                ? window.llToolsFlashcardsData
                : {};
            delete flashData.boundedSelectionPlan;
            delete flashData.bounded_selection_plan;
            delete flashData.boundedCandidateRowsByCategoryId;
            delete flashData.bounded_candidate_rows_by_category_id;
            delete flashData.sessionWordIdsByCategoryId;
            delete flashData.session_word_ids_by_category_id;
            window.llToolsFlashcardsData = flashData;
        };

        const getCanonicalPlanWordIdsForRow = function (word) {
            if (exactLevelSelection) {
                const trackedId = window.FlashcardLoader?.curriculumProgressWordId?.(word);
                return trackedId > 0 ? [trackedId] : [];
            }
            const ids = [];
            const seen = {};
            [word && word.id, word && word.answer_word_id, word && word.progress_word_id].forEach(function (value) {
                const wordId = parseInt(value, 10) || 0;
                if (wordId > 0 && !seen[wordId]) {
                    seen[wordId] = true;
                    ids.push(wordId);
                }
            });
            return ids;
        };
        const getWordRowsForCategory = function (categoryId, lookup, candidateIds) {
            const scopedCandidateIds = uniqueIntList(candidateIds || []);
            const rows = lookup && hasCandidateScopedWords(categoryId, scopedCandidateIds)
                ? getCandidateScopedWords(categoryId, scopedCandidateIds)
                : (Array.isArray(wordsByCategory[categoryId]) ? wordsByCategory[categoryId] : []);
            if (!rows.length) { return []; }
            if (!lookup) { return rows.slice(); }
            return rows.filter(function (word) {
                return getCanonicalPlanWordIdsForRow(word).some(function (wordId) {
                    return !!lookup[wordId];
                });
            });
        };
        const hasWordRowsForCategory = function (categoryId, lookup, candidateIds) {
            return getWordRowsForCategory(categoryId, lookup, candidateIds).length > 0;
        };

        const commitFlashcardLaunch = function (selectedCats, effectiveSessionIds, effectiveRequestedCategoryLabelOverride, effectiveLookup) {
            notifyLaunchStage('commit');
            if (!launchIsCurrent()) {
                rejectStaleLaunch();
                return;
            }
            if (!Array.isArray(selectedCats) || !selectedCats.length) {
                abortLaunch(i18n.noWordsInSelection || '');
                return;
            }

            const effectiveCategoryIds = uniqueIntList(selectedCats.map(function (cat) {
                return parseInt(cat.id, 10) || 0;
            }));
            const effectiveLogicalSessionWordIds = hasLogicalSessionWordIds && logicalSessionWordIds.length
                ? logicalSessionWordIds.slice()
                : effectiveSessionIds.slice();
            const dailyLearnTargets = finalMode === 'learning' && exactLevelSelection && launchDetails.daily_goal_reason === 'learn'
                ? uniqueIntList(launchDetails.target_word_ids)
                : null;
            // Repeat needs all playable rows, while progress counts only new words, even in a single batch.
            const progressWordIds = dailyLearnTargets && !hasLogicalSessionWordIds ? dailyLearnTargets : effectiveLogicalSessionWordIds;
            const effectiveLogicalCategoryIds = hasLogicalSessionCategoryIds && logicalSessionCategoryIds.length
                ? logicalSessionCategoryIds.slice()
                : effectiveCategoryIds.slice();
            const logicalSelectedCats = categories.filter(function (cat) {
                return effectiveLogicalCategoryIds.indexOf(cat.id) !== -1 && categoryIdIsLaunchable(cat.id);
            });
            const resolvedCategoryLabelOverride = effectiveRequestedCategoryLabelOverride ||
                resolveLearningCategoryLabelOverride(finalMode, effectiveCategoryIds, launchDetails, '');
            const hideCategoryDisplay = !allowSessionCategoryDisplay &&
                !resolvedCategoryLabelOverride &&
                effectiveSessionIds.length > 0 &&
                effectiveCategoryIds.length > 1;
            let estimatedResultsTotal = estimateFlashcardResultsWordCount(
                finalMode,
                effectiveSessionIds,
                selectedCats,
                effectiveLookup
            );
            if (incrementalPractice || (estimatedResultsTotal <= 0 && !effectiveSessionIds.length)) {
                estimatedResultsTotal = selectedCats.reduce(function (sum, cat) {
                    return sum + Math.max(0, parseInt(cat && cat.count, 10) || 0);
                }, 0);
            }
            if (estimatedResultsTotal < launchChunkMinimum) {
                abortLaunch(i18n.noWordsInSelection || '');
                return;
            }

            if (!appendToLogicalSession) {
                lastFlashcardLaunch = {
                    mode: finalMode,
                    category_ids: effectiveLogicalCategoryIds.slice(),
                    session_word_ids: effectiveLogicalSessionWordIds.slice(),
                    source: String(opts.source || ''),
                    session_star_mode: sessionStarModeOverride,
                    details: launchDetails,
                    category_label_override: resolvedCategoryLabelOverride,
                    hide_category_display: hideCategoryDisplay,
                    estimated_results_total: dailyLearnTargets ? progressWordIds.length : Math.max(estimatedResultsTotal, effectiveLogicalSessionWordIds.length),
                    chunked: !!opts.chunked
                };
                initializeResultsFollowupPrefetchStateForLaunch(lastFlashcardLaunch);
            }

            const firstCategory = selectedCats[0];
            let firstCategoryLookup = effectiveLookup;
            if (boundedSelectionPlan && boundedSessionWordIdsByCategoryId) {
                firstCategoryLookup = {};
                uniqueIntList(boundedSessionWordIdsByCategoryId[String(firstCategory.id)] || []).forEach(function (wordId) {
                    firstCategoryLookup[wordId] = true;
                });
            }
            const firstRows = shuffleList(getWordRowsForCategory(firstCategory.id, firstCategoryLookup, effectiveSessionIds));

            const flashData = (window.llToolsFlashcardsData && typeof window.llToolsFlashcardsData === 'object')
                ? window.llToolsFlashcardsData
                : {};
            const previousFlashData = appendToLogicalSession
                ? Object.assign({}, flashData, {
                    userStudyState: flashData.userStudyState && typeof flashData.userStudyState === 'object'
                        ? Object.assign({}, flashData.userStudyState)
                        : flashData.userStudyState
                })
                : null;
            const restorePreviousFlashData = function () {
                if (!previousFlashData) {
                    return;
                }
                Object.keys(flashData).forEach(function (key) {
                    delete flashData[key];
                });
                Object.keys(previousFlashData).forEach(function (key) {
                    flashData[key] = previousFlashData[key];
                });
                window.llToolsFlashcardsData = flashData;
            };

            // Wordset-page launches should start with a fresh gender plan scope.
            // Otherwise a stale armed plan from a previous gender results action can
            // override the requested category for card-level launches.
            try { delete flashData.genderSessionPlan; } catch (_) { /* no-op */ }
            try { delete flashData.genderSessionPlanArmed; } catch (_) { /* no-op */ }
            try { delete flashData.gender_session_plan_armed; } catch (_) { /* no-op */ }
            flashData.genderLaunchSource = effectiveCategoryIds.length > 1 ? 'dashboard' : 'direct';
            const plannedGenderLevel = parseInt(launchDetails.gender_level, 10) || 0;
            if (
                finalMode === 'gender'
                && effectiveSessionIds.length > 0
                && plannedGenderLevel >= 1
                && plannedGenderLevel <= 3
            ) {
                flashData.genderSessionPlan = {
                    level: plannedGenderLevel,
                    word_ids: effectiveSessionIds.slice(),
                    launch_source: 'dashboard',
                    reason_code: 'bounded_level_chunk'
                };
                flashData.genderSessionPlanArmed = true;
                flashData.gender_session_plan_armed = true;
                flashData.genderLaunchSource = 'dashboard';
            }

            flashData.launchContext = 'dashboard';
            flashData.launch_context = 'dashboard';
            if (!appendToLogicalSession) {
                flashData.categories = hasLogicalSessionCategoryIds && logicalSelectedCats.length
                    ? logicalSelectedCats.slice()
                    : selectedCats.slice();
            }
            flashData.categoriesPreselected = true;
            flashData.firstCategoryName = String(firstCategory.name || '');
            flashData.firstCategoryData = firstRows;
            flashData.incrementalPractice = incrementalPractice;
            flashData.levelListeningStarterPage = opts.levelListeningStarterPage || null;
            flashData.wordset = wordsetSlug || String(wordsetId || '');
            flashData.wordsetIds = wordsetId > 0 ? [wordsetId] : [];
            flashData.wordsetFallback = false;
            flashData.quiz_mode = finalMode;
            flashData.starMode = state.star_mode;
            flashData.star_mode = state.star_mode;
            flashData.sessionStarModeOverride = sessionStarModeOverride;
            flashData.session_star_mode_override = sessionStarModeOverride;
            flashData.fastTransitions = !!state.fast_transitions;
            flashData.fast_transitions = !!state.fast_transitions;
            flashData.sessionWordIds = effectiveSessionIds.slice();
            flashData.session_word_ids = effectiveSessionIds.slice();
            if (dailyLearnTargets) {
                flashData.dailyLearnTargetWordIds = dailyLearnTargets;
            } else {
                delete flashData.dailyLearnTargetWordIds;
            }
            if (dailyLearnTargets || hasLogicalSessionWordIds || hasLogicalSessionCategoryIds || boundedSessionContinuation || appendToLogicalSession) {
                flashData.logicalSessionWordIds = progressWordIds.slice();
                flashData.logical_session_word_ids = progressWordIds.slice();
                flashData.logicalSessionCategoryIds = effectiveLogicalCategoryIds.slice();
                flashData.logical_session_category_ids = effectiveLogicalCategoryIds.slice();
                flashData.logicalSessionTotal = progressWordIds.length;
                flashData.logical_session_total = progressWordIds.length;
                flashData.logicalSessionCompletedBefore = Math.max(
                    0,
                    parseInt(launchDetails.logical_session_completed_before, 10) || 0
                );
                flashData.logical_session_completed_before = flashData.logicalSessionCompletedBefore;
            } else if (!appendToLogicalSession) {
                delete flashData.logicalSessionWordIds;
                delete flashData.logical_session_word_ids;
                delete flashData.logicalSessionCategoryIds;
                delete flashData.logical_session_category_ids;
                delete flashData.logicalSessionTotal;
                delete flashData.logical_session_total;
                delete flashData.logicalSessionCompletedBefore;
                delete flashData.logical_session_completed_before;
            }
            if (boundedSessionContinuation) {
                flashData.boundedSessionContinuation = boundedSessionContinuation;
                flashData.bounded_session_continuation = boundedSessionContinuation;
            } else if (!appendToLogicalSession) {
                delete flashData.boundedSessionContinuation;
                delete flashData.bounded_session_continuation;
            }
            if (boundedSelectionPlan && boundedSessionWordIdsByCategoryId) {
                const boundedCandidateRowsByCategoryId = {};
                effectiveCategoryIds.forEach(function (categoryId) {
                    boundedCandidateRowsByCategoryId[String(categoryId)] = getCandidateScopedWords(
                        categoryId,
                        effectiveSessionIds
                    );
                });
                flashData.boundedSelectionPlan = true;
                flashData.bounded_selection_plan = true;
                flashData.boundedCandidateRowsByCategoryId = boundedCandidateRowsByCategoryId;
                flashData.sessionWordIdsByCategoryId = Object.assign({}, boundedSessionWordIdsByCategoryId);
            } else {
                delete flashData.boundedSelectionPlan;
                delete flashData.bounded_selection_plan;
                delete flashData.boundedCandidateRowsByCategoryId;
                delete flashData.sessionWordIdsByCategoryId;
            }
            if (!appendToLogicalSession) {
                flashData.lastLaunchPlan = Object.assign({}, lastFlashcardLaunch);
                flashData.last_launch_plan = Object.assign({}, lastFlashcardLaunch);
            }
            if (preserveCategoryOrder) {
                flashData.preserveCategoryOrder = true;
                flashData.preserve_category_order = true;
            } else {
                delete flashData.preserveCategoryOrder;
                delete flashData.preserve_category_order;
            }
            if (resolvedCategoryLabelOverride) {
                flashData.categoryDisplayOverride = resolvedCategoryLabelOverride;
                flashData.category_display_override = resolvedCategoryLabelOverride;
            } else {
                delete flashData.categoryDisplayOverride;
                delete flashData.category_display_override;
            }
            if (hideCategoryDisplay) {
                flashData.hideCategoryDisplay = true;
                flashData.hide_category_display = true;
            } else {
                delete flashData.hideCategoryDisplay;
                delete flashData.hide_category_display;
            }
            flashData.userStudyState = flashData.userStudyState || {};
            flashData.userStudyState.wordset_id = wordsetId;
            flashData.userStudyState.category_ids = effectiveLogicalCategoryIds.slice();
            flashData.userStudyState.starred_word_ids = uniqueIntList(state.starred_word_ids || []);
            flashData.userStudyState.star_mode = state.star_mode;
            flashData.userStudyState.fast_transitions = !!state.fast_transitions;

            flashData.genderEnabled = !!genderCfg.enabled;
            flashData.genderWordsetId = wordsetId;
            flashData.genderOptions = Array.isArray(genderCfg.options) ? genderCfg.options.slice() : [];
            flashData.genderMinCount = Math.max(2, parseInt(genderCfg.min_count, 10) || 2);

            window.llToolsFlashcardsData = flashData;
            syncGlobalPrefs();

            hideChunkResultsActions();

            const catNames = selectedCats.map(function (cat) {
                return String(cat.name || '');
            }).filter(Boolean);

            const $popup = launchUi.$popup;
            const $quizPopup = launchUi.$quizPopup;
            $popup.show();
            $quizPopup.show();

            const abortCommittedLaunch = function () {
                if (!launchIsCurrent()) {
                    rejectStaleLaunch();
                    return;
                }
                invalidateBoundedLaunchHydration(effectiveCategoryIds, effectiveSessionIds);
                restorePreviousFlashData();
                abortLaunch(i18n.selectionLaunchError || i18n.saveError || '');
            };

            if (appendToLogicalSession) {
                const main = window.LLFlashcards && window.LLFlashcards.Main;
                if (!main || typeof main.appendBoundedSelectionChunk !== 'function') {
                    abortCommittedLaunch();
                    return;
                }
                try {
                    const appendResult = main.appendBoundedSelectionChunk(catNames);
                    Promise.resolve(appendResult).then(function () {
                        if (launchIsCurrent()) {
                            notifyLaunchCommitted();
                        } else {
                            rejectStaleLaunch();
                        }
                    }, function () {
                        abortCommittedLaunch();
                    });
                } catch (_) {
                    abortCommittedLaunch();
                }
                return;
            }

            if (typeof window.initFlashcardWidget !== 'function') {
                abortCommittedLaunch();
                return;
            }

            try {
                const initRes = window.initFlashcardWidget(catNames, finalMode);
                if (initRes && typeof initRes.then === 'function') {
                    initRes.then(function () {
                        if (launchIsCurrent()) {
                            notifyLaunchCommitted();
                        } else {
                            rejectStaleLaunch();
                        }
                    }, function () {
                        abortCommittedLaunch();
                    });
                } else {
                    if (launchIsCurrent()) {
                        notifyLaunchCommitted();
                    } else {
                        rejectStaleLaunch();
                    }
                }
            } catch (_) {
                abortCommittedLaunch();
            }
        };

        const whenLaunchAssetsReady = function (onReady) {
            if (!launchUi.waitForAssets) {
                onReady();
                return;
            }
            launchUi.waitForAssets().then(function (ready) {
                if (!launchIsCurrent()) {
                    rejectStaleLaunch();
                    return;
                }
                if (ready === 'timeout') {
                    abortLaunch('');
                    const notice = $('<div>', { id: 'll-wordset-quiz-reload', class: 'll-wordset-early-quiz-status', role: 'alert' })
                        .text(i18n.quizAssetTimeout || i18n.selectionLaunchError || '').appendTo('body');
                    const reload = $('<button>', { type: 'button', class: 'll-wordset-quiz-reload-button' })
                        .text(i18n.reload || '').on('click', () => window.location.reload()).appendTo(notice);
                    reload.trigger('focus');
                    return;
                }
                if (!ready) {
                    abortLaunch(i18n.selectionLaunchError || i18n.saveError || '');
                    return;
                }
                if (launchUi.releaseAssetFeedback) launchUi.releaseAssetFeedback();
                onReady();
            });
        };
        const shouldFastStartListeningWithoutSession = finalMode === 'listening' && sessionIds.length === 0;
        if (shouldFastStartListeningWithoutSession || incrementalPractice) {
            let selectedCats = ids.map(getCategoryById).filter(cat => cat && categoryIdIsLaunchable(cat.id));
            if (!selectedCats.length) {
                abortLaunch(i18n.noCategoriesSelected || '');
                return;
            }

            if (!preserveCategoryOrder) selectedCats = shuffleList(selectedCats);
            // Do not trigger the dashboard's bulk word fetch here.
            // The flashcard widget will load categories incrementally; a parallel bulk
            // fetch can monopolize the server and delay first audio on large selections.

            whenLaunchAssetsReady(() => commitFlashcardLaunch(selectedCats, [], requestedCategoryLabelOverride, null));
            return;
        }

        const learningCriteriaKeyForInitialFetch = normalizePriorityFocus(launchDetails.priority_focus || '');
        const learningPriorityFocusForInitialFetch = normalizeSelectionPriorityFilterFocus(learningCriteriaKeyForInitialFetch);
        const learningCriteriaFilteredForInitialFetch = learningCriteriaKeyForInitialFetch === 'starred' ||
            learningCriteriaKeyForInitialFetch === 'hard' ||
            learningPriorityFocusForInitialFetch !== '';
        const learningMinimumWordsForInitialFetch = learningCriteriaFilteredForInitialFetch
            ? LEARNING_MIN_CHUNK_SIZE
            : getSelectionMinimumWordCount();
        const needsFullRowsForLearningPlan = !boundedSelectionPlan && finalMode === 'learning' && (
            learningCriteriaFilteredForInitialFetch ||
            (sessionIds.length > 0 && sessionIds.length < learningMinimumWordsForInitialFetch)
        );
        const launchEnsureOptions = needsFullRowsForLearningPlan ? {} : {
            sessionWordIds: sessionIds,
            rejectOnFailure: rejectOnLoadFailure
        };
        launchEnsureOptions.requestTimeoutMs = opts.requestTimeoutMs;
        launchEnsureOptions.includeOptionPool = !(exactLevelSelection && ['listening', 'self-check', 'gender'].includes(finalMode));
        launchEnsureOptions.parallelLevelReads = exactLevelSelection;
        launchEnsureOptions.onRequest = noteLaunchRequest;
        launchEnsureOptions.isRequestCurrent = launchIsCurrent;

        let retriedIncompleteContinuation = false;
        function hydrateLaunchBatch() {
            // Read words in parallel with the widget. Even cached rows need
            // FlashcardLoader's progress IDs to validate exact level and daily targets.
            ensureWordsForCategories(ids, launchEnsureOptions).done(function () {
                whenLaunchAssetsReady(launchHydratedBatch);
            }).fail(function () {
                if (!launchIsCurrent()) {
                    rejectStaleLaunch();
                    return;
                }
                abortLaunch(i18n.selectionLaunchError || i18n.saveError || '');
            });
        }

        function launchHydratedBatch() {
            if (!launchIsCurrent()) {
                rejectStaleLaunch();
                return;
            }
            let launchCategoryIds = ids.slice();
            let effectiveSessionIds = sessionIds.slice();
            let effectiveRequestedCategoryLabelOverride = requestedCategoryLabelOverride;
            if (finalMode === 'learning') {
                const criteriaKey = normalizePriorityFocus(launchDetails.priority_focus || '');
                const selectionPriorityFocus = normalizeSelectionPriorityFilterFocus(criteriaKey);
                const isCriteriaFiltered = criteriaKey === 'starred' || criteriaKey === 'hard' || selectionPriorityFocus !== '';
                const minimumWords = isCriteriaFiltered
                    ? LEARNING_MIN_CHUNK_SIZE
                    : getSelectionMinimumWordCount();
                const shouldRebuildLearningPlan = !boundedSelectionPlan && (isCriteriaFiltered || (
                    effectiveSessionIds.length > 0 && effectiveSessionIds.length < minimumWords
                ));

                if (shouldRebuildLearningPlan) {
                    const learningPlan = buildLearningSelectionLaunchPlan(launchCategoryIds, {
                        starOnly: criteriaKey === 'starred',
                        hardOnly: criteriaKey === 'hard',
                        priorityOnly: selectionPriorityFocus !== '',
                        priorityFocus: selectionPriorityFocus,
                        preferCategoryId: launchCategoryIds[0] || 0,
                        minimumWords: minimumWords
                    });
                    const plannedCategoryIds = uniqueIntList(learningPlan.categoryIds || []);
                    const plannedSessionWordIds = uniqueIntList(learningPlan.sessionWordIds || []);
                    if (plannedCategoryIds.length) {
                        launchCategoryIds = plannedCategoryIds;
                    }
                    if (plannedSessionWordIds.length) {
                        effectiveSessionIds = plannedSessionWordIds;
                    }
                    if (!effectiveRequestedCategoryLabelOverride) {
                        effectiveRequestedCategoryLabelOverride = String(learningPlan.categoryLabelOverride || '').trim();
                    }
                }
            }

            if (boundedSelectionPlan && effectiveSessionIds.length) {
                const plannedWordLookup = {};
                const assignedWordLookup = {};
                const ownedWordIdsByCategoryId = {};
                const plannedOwners = launchDetails.curriculum_exact && launchDetails.word_category_ids;
                let categoryOwnershipIsComplete = true;
                effectiveSessionIds.forEach(function (wordId) {
                    plannedWordLookup[wordId] = true;
                });
                launchCategoryIds.forEach(function (categoryId) {
                    const ownedWordIds = [];
                    getWordRowsForCategory(categoryId, plannedWordLookup, effectiveSessionIds).forEach(function (word) {
                        getCanonicalPlanWordIdsForRow(word).forEach(function (wordId) {
                            if (plannedWordLookup[wordId] && !assignedWordLookup[wordId] &&
                                (!plannedOwners || Number(plannedOwners[wordId]) === categoryId)) {
                                assignedWordLookup[wordId] = true;
                                ownedWordIds.push(wordId);
                            }
                        });
                    });
                    ownedWordIdsByCategoryId[String(categoryId)] = ownedWordIds;
                    if (!ownedWordIds.length) {
                        categoryOwnershipIsComplete = false;
                    }
                });
                const hydrationIsComplete = categoryOwnershipIsComplete && effectiveSessionIds.every(function (wordId) {
                    return !!assignedWordLookup[wordId];
                });
                if (!hydrationIsComplete) {
                    launchCategoryIds.forEach(function (categoryId) {
                        delete candidateScopedWordsByCategory[candidateScopedWordsKey(categoryId, effectiveSessionIds)];
                    });
                    if (appendToLogicalSession && !retriedIncompleteContinuation) {
                        retriedIncompleteContinuation = true;
                        hydrateLaunchBatch();
                        return;
                    }
                    abortLaunch(i18n.selectionLaunchError || i18n.saveError || '');
                    return;
                }
                boundedSessionWordIdsByCategoryId = ownedWordIdsByCategoryId;
            }

            let selectedCats = categories.filter(function (cat) {
                return launchCategoryIds.indexOf(cat.id) !== -1 && categoryIdIsLaunchable(cat.id);
            });
            if (!selectedCats.length) {
                abortLaunch(i18n.noCategoriesSelected || '');
                return;
            }
            if (effectiveSessionIds.length) {
                const sessionLookup = {};
                effectiveSessionIds.forEach(function (id) {
                    sessionLookup[id] = true;
                });

                const withMatches = [];
                const withoutMatches = [];
                selectedCats.forEach(function (cat) {
                    const hasMatch = getWordRowsForCategory(cat.id, sessionLookup, effectiveSessionIds).length > 0;
                    if (hasMatch) {
                        withMatches.push(cat);
                    } else {
                        withoutMatches.push(cat);
                    }
                });

                if (withMatches.length) {
                    // Keep a matched category first so first-round loading has eligible words.
                    selectedCats = withMatches.concat(withoutMatches);
                } else {
                    // Stale/invalid session ids: fall back to normal category-based launch.
                    effectiveSessionIds = [];
                }
            }

            // Exclude categories that would contribute zero words for this launch.
            let effectiveLookup = null;
            if (effectiveSessionIds.length) {
                effectiveLookup = {};
                effectiveSessionIds.forEach(function (id) {
                    effectiveLookup[id] = true;
                });
            }
            selectedCats = selectedCats.filter(function (cat) {
                return hasWordRowsForCategory(cat.id, effectiveLookup, effectiveSessionIds);
            });

            // If session filtering made every category empty, retry without session filter.
            if (!selectedCats.length && effectiveSessionIds.length) {
                effectiveSessionIds = [];
                selectedCats = categories.filter(function (cat) {
                    return launchCategoryIds.indexOf(cat.id) !== -1 && categoryIdIsLaunchable(cat.id) && hasWordRowsForCategory(cat.id, null);
                });
            }

            if (!selectedCats.length) {
                abortLaunch(i18n.noWordsInSelection || '');
                return;
            }

            const availableWordCount = estimateFlashcardResultsWordCount(
                finalMode,
                effectiveSessionIds,
                selectedCats,
                effectiveLookup
            );
            if (availableWordCount < launchChunkMinimum) {
                abortLaunch(i18n.noWordsInSelection || '');
                return;
            }

            const priorityFocus = normalizePriorityFocus(launchDetails.priority_focus || '');
            const shouldImplicitlyRandomizeSessionCategoryOrder = !preserveCategoryOrder &&
                finalMode === 'practice' &&
                effectiveSessionIds.length > 0 &&
                !randomizeSessionCategoryOrder &&
                priorityFocus === 'hard';

            if (preserveCategoryOrder) {
                const categoryOrder = {};
                launchCategoryIds.forEach(function (categoryId, index) {
                    if (!Object.prototype.hasOwnProperty.call(categoryOrder, categoryId)) {
                        categoryOrder[categoryId] = index;
                    }
                });
                selectedCats = selectedCats.slice().sort(function (left, right) {
                    const leftOrder = Object.prototype.hasOwnProperty.call(categoryOrder, left.id)
                        ? categoryOrder[left.id]
                        : Number.MAX_SAFE_INTEGER;
                    const rightOrder = Object.prototype.hasOwnProperty.call(categoryOrder, right.id)
                        ? categoryOrder[right.id]
                        : Number.MAX_SAFE_INTEGER;
                    if (leftOrder !== rightOrder) {
                        return leftOrder - rightOrder;
                    }
                    return (parseInt(left.id, 10) || 0) - (parseInt(right.id, 10) || 0);
                });
            } else if (effectiveSessionIds.length && !randomizeSessionCategoryOrder && !shouldImplicitlyRandomizeSessionCategoryOrder) {
                selectedCats = selectedCats
                    .map(function (cat, index) {
                        return {
                            cat: cat,
                            index: index,
                            count: getWordRowsForCategory(cat.id, effectiveLookup, effectiveSessionIds).length
                        };
                    })
                    .sort(function (left, right) {
                        if (right.count !== left.count) {
                            return right.count - left.count;
                        }
                        return left.index - right.index;
                    })
                    .map(function (entry) {
                        return entry.cat;
                    });
            } else {
                selectedCats = shuffleList(selectedCats);
            }
            commitFlashcardLaunch(selectedCats, effectiveSessionIds, effectiveRequestedCategoryLabelOverride, effectiveLookup);
        }
        notifyLaunchStage('hydrate');
        hydrateLaunchBatch();
    }

    function launchSelectionMode(mode, options) {
        const selectionOptions = (options && typeof options === 'object') ? options : {};
        clearBoundedSessionContinuation(chunkSession);
        chunkSession = null;
        const launchToken = beginFlashcardLaunch();
        const isSelectionLaunchCurrent = function () {
            return flashcardLaunchIsCurrent(launchToken);
        };
        const noteSelectionLaunchRequest = function (request) {
            trackFlashcardLaunchRequest(launchToken, request);
        };
        const withSelectionLaunchGuards = function (options) {
            const guarded = Object.assign({}, options, {
                requestTimeoutMs: SELECTION_LAUNCH_REQUEST_TIMEOUT_MS,
                launchToken: launchToken,
                isLaunchCurrent: isSelectionLaunchCurrent
            });
            guarded.details = selectionLaunchDetails(guarded.details);
            return guarded;
        };
        function selectionLaunchDetails(details) {
            if (Number.isInteger(selectionOptions.curriculumLevel)) {
                details = Object.assign({}, details, {curriculum_level: selectionOptions.curriculumLevel});
            }
            if (selectionOptions.minimumWords) {
                details = Object.assign({}, details, {recommended_learn_minimum: selectionOptions.minimumWords});
            }
            return details;
        }
        const normalizedMode = normalizeMode(mode) || 'practice';
        const requestedCategoryIds = Array.isArray(selectionOptions.categoryIds)
            ? selectionOptions.categoryIds
            : selectedCategoryIds;
        const selectedIds = uniqueIntList(requestedCategoryIds || []).filter(function (id) {
            return categoryIdIsLaunchable(id);
        });
        const ignoreSelectionFilters = !!selectionOptions.ignoreSelectionFilters;
        const criteriaKey = selectionOptions.learnNewFromGame && isLoggedIn ? 'new'
            : (ignoreSelectionFilters ? '' : selectionFilter);
        const minimumWordCount = Math.max(criteriaKey === 'new' ? 1 : getSelectionMinimumWordCount(), selectionOptions.minimumWords || 0);
        const selectionPriorityFocus = normalizeSelectionPriorityFilterFocus(criteriaKey);
        const priorityOnlyActive = !!selectionPriorityFocus;
        const starredOnlyActive = criteriaKey === 'starred';
        const hardOnlyActive = criteriaKey === 'hard';
        const resolveEmptyMessage = function () {
            if (priorityOnlyActive) {
                return selectionPriorityOnlyEmptyMessage(selectionPriorityFocus);
            }
            if (starredOnlyActive) {
                return i18n.noStarredWordsInSelection || '';
            }
            if (hardOnlyActive) {
                return i18n.noHardWordsInSelection || '';
            }
            return i18n.noWordsInSelection || '';
        };

        if (!selectedIds.length) {
            alert(i18n.noCategoriesSelected || '');
            return;
        }

        if (normalizedMode === 'listening' && !criteriaKey) {
            const ids = filterCategoryIdsByAspectBucket(selectedIds, {
                preferCategoryId: selectedIds[0] || 0
            });
            if (!ids.length) {
                alert(i18n.noCategoriesSelected || '');
                return;
            }
            chunkSession = null;
            launchFlashcards(normalizedMode, ids, [], withSelectionLaunchGuards({
                source: String(selectionOptions.source || 'wordset_selection_start'),
                chunked: false,
                sessionStarMode: 'normal'
            }));
            return;
        }

        const launchUi = openFlashcardLaunchLoadingState(normalizedMode);
        const abortSelectionLaunch = function (message) {
            if (!isSelectionLaunchCurrent()) {
                return;
            }
            closeFlashcardLaunchLoadingState(launchUi);
            if (message) {
                alert(message);
            }
        };

        const shouldUseBoundedSelectionPlan = isLoggedIn
            && !!ajaxUrl
            && !!nonce;
        // Only the progress-aware planner can reliably distinguish unseen words
        // from quiz rows that have no status. Do not expand to the whole lesson.
        if (criteriaKey === 'new' && !shouldUseBoundedSelectionPlan) {
            abortSelectionLaunch(i18n.selectionLaunchError || i18n.saveError || '');
            return;
        }
        if (shouldUseBoundedSelectionPlan) {
            requestSelectionLaunchPlan(selectedIds, criteriaKey, normalizedMode, {
                requestTimeoutMs: SELECTION_LAUNCH_REQUEST_TIMEOUT_MS,
                onRequest: noteSelectionLaunchRequest
            }).done(function (serverPlan) {
                if (!isSelectionLaunchCurrent()) {
                    return;
                }
                const launchDetails = selectionLaunchDetails({
                    preserve_mixed_presentation: true,
                    allow_session_category_display: true,
                    bounded_selection_plan: true
                });
                if (criteriaKey) {
                    launchDetails.priority_focus = criteriaKey;
                }

                const launchOptions = withSelectionLaunchGuards({
                    mode: normalizedMode,
                    categoryIds: selectedIds,
                    minimumWordCount: normalizedMode === 'learning' && criteriaKey !== 'new' ? LEARNING_MIN_CHUNK_SIZE : minimumWordCount,
                    requestTimeoutMs: SELECTION_LAUNCH_REQUEST_TIMEOUT_MS,
                    source: String(selectionOptions.source || 'wordset_selection_bounded_start'),
                    launchUi: launchUi,
                    details: launchDetails,
                    categoryLabelOverride: criteriaKey ? resolveSelectionCriteriaLabel(criteriaKey) : '',
                    onEmpty: function (normalizedPlan) {
                        abortSelectionLaunch(normalizedPlan && normalizedPlan.invalid
                            ? (i18n.selectionLaunchError || i18n.saveError || '')
                            : resolveEmptyMessage());
                    },
                    onLaunchRequest: noteSelectionLaunchRequest,
                    onLaunchFailure: function () {
                        abortSelectionLaunch(i18n.selectionLaunchError || i18n.saveError || '');
                    }
                });
                if (normalizedMode === 'learning') {
                    launchBoundedLearningSelectionPlan(serverPlan, launchOptions);
                } else {
                    launchBoundedSelectionPlan(serverPlan, launchOptions);
                }
            }).fail(function (_xhr, statusText) {
                if (!isSelectionLaunchCurrent()) {
                    return;
                }
                if (String(statusText || '').toLowerCase() === 'abort') {
                    return;
                }
                abortSelectionLaunch(i18n.selectionLaunchError || i18n.saveError || '');
            });
            return;
        }

        // The guest wordset and lesson buttons have no word-level selection to resolve.
        // Hand the eligible categories to the widget once. It fetches the first
        // question's category and prepares subsequent ones as play progresses.
        if (!isLoggedIn && normalizedMode === 'practice' && !criteriaKey
            && ['wordset_top_start_fallback', 'wordset_category_start'].includes(selectionOptions.source)) {
            const practiceIds = filterCategoryIdsForMode('practice', selectedIds, { skipCompatibilityFilter: true });
            const counts = practiceIds.map(id => parseInt(getCategoryById(id)?.count, 10));
            // One category must meet the minimum by itself. Smaller categories
            // may share words and need the existing exact, deduplicated check.
            if (counts.every(count => count > 0) && counts.some(count => count >= minimumWordCount)) {
                launchFlashcards(normalizedMode, practiceIds, [], withSelectionLaunchGuards({
                    source: 'wordset_selection_start',
                    incrementalPractice: true,
                    details: { preserve_mixed_presentation: true, allow_session_category_display: true },
                    launchUi: launchUi
                }));
                return;
            }
        }

        ensureWordsForCategories(selectedIds, {
            requestTimeoutMs: SELECTION_LAUNCH_REQUEST_TIMEOUT_MS,
            rejectOnFailure: true,
            isRequestCurrent: function () {
                return isSelectionLaunchCurrent();
            },
            onRequest: noteSelectionLaunchRequest
        }).done(function () {
            if (!isSelectionLaunchCurrent()) {
                return;
            }
            if (normalizedMode === 'learning') {
                const learningPlan = buildLearningSelectionLaunchPlan(selectedIds, {
                    starOnly: starredOnlyActive,
                    hardOnly: hardOnlyActive,
                    priorityOnly: priorityOnlyActive,
                    priorityFocus: selectionPriorityFocus,
                    preferCategoryId: selectedIds[0] || 0,
                    minimumWords: LEARNING_MIN_CHUNK_SIZE
                });
                const learningCategoryIds = uniqueIntList(learningPlan.categoryIds || []);
                const learningWordIds = uniqueIntList(learningPlan.sessionWordIds || []);
                if (!learningCategoryIds.length || !learningWordIds.length) {
                    abortSelectionLaunch(resolveEmptyMessage());
                    return;
                }
                if (learningWordIds.length < minimumWordCount) {
                    abortSelectionLaunch(i18n.noWordsInSelection || '');
                    return;
                }

                const chunks = buildChunkList(learningWordIds, {
                    minChunkSize: LEARNING_MIN_CHUNK_SIZE
                });
                if (!chunks.length) {
                    abortSelectionLaunch(i18n.noWordsInSelection || '');
                    return;
                }

                const categoryLabelOverride = resolveLearningCategoryLabelOverride(
                    normalizedMode,
                    learningCategoryIds,
                    { priority_focus: criteriaKey },
                    criteriaKey
                ) || String(learningPlan.categoryLabelOverride || '').trim();
                const launchDetails = criteriaKey ? { priority_focus: criteriaKey } : {};
                if (Number.isInteger(selectionOptions.curriculumLevel)) launchDetails.curriculum_level = selectionOptions.curriculumLevel;

                if (chunks.length > 1) {
                    chunkSession = {
                        mode: normalizedMode,
                        category_ids: learningCategoryIds.slice(),
                        chunks: chunks,
                        index: 0,
                        star_mode: starredOnlyActive ? 'only' : 'normal',
                        category_label_override: categoryLabelOverride,
                        details: launchDetails
                    };
                    launchFlashcards(chunkSession.mode, chunkSession.category_ids, chunkSession.chunks[0], withSelectionLaunchGuards({
                        source: 'wordset_chunk_start',
                        chunked: true,
                        sessionStarMode: chunkSession.star_mode,
                        randomizeSessionCategoryOrder: true,
                        details: launchDetails,
                        categoryLabelOverride: chunkSession.category_label_override,
                        launchUi: launchUi
                    }));
                    return;
                }

                chunkSession = null;
                launchFlashcards(normalizedMode, learningCategoryIds, chunks[0], withSelectionLaunchGuards({
                    source: 'wordset_selection_start',
                    chunked: false,
                    sessionStarMode: starredOnlyActive ? 'only' : 'normal',
                    randomizeSessionCategoryOrder: true,
                    details: launchDetails,
                    categoryLabelOverride: categoryLabelOverride,
                    launchUi: launchUi
                }));
                return;
            }

            const launchPlan = buildSelectionPracticeLaunchPlan(selectedIds, {
                starOnly: starredOnlyActive,
                hardOnly: hardOnlyActive,
                priorityOnly: priorityOnlyActive,
                priorityFocus: selectionPriorityFocus,
                minimumWords: minimumWordCount
            });
            const practiceCategoryIds = uniqueIntList(launchPlan.categoryIds || []);
            const practiceSessionWordIds = uniqueIntList(launchPlan.sessionWordIds || []);

            if (!practiceCategoryIds.length) {
                const filteredWordCount = Math.max(0, parseInt(launchPlan.filteredWordCount, 10) || 0);
                abortSelectionLaunch(filteredWordCount > 0
                    ? (i18n.noWordsInSelection || '')
                    : resolveEmptyMessage());
                return;
            }
            chunkSession = null;
            const launchDetails = {
                preserve_mixed_presentation: true,
                allow_session_category_display: true
            };
            if (criteriaKey) {
                launchDetails.priority_focus = criteriaKey;
            }
            launchFlashcards(normalizedMode, practiceCategoryIds, practiceSessionWordIds, withSelectionLaunchGuards({
                source: 'wordset_selection_start',
                chunked: false,
                sessionStarMode: starredOnlyActive ? 'only' : 'normal',
                randomizeSessionCategoryOrder: true,
                allowSessionCategoryDisplay: true,
                skipCompatibilityFilter: true,
                details: launchDetails,
                launchUi: launchUi
            }));
        }).fail(function (_xhr, statusText) {
            if (!isSelectionLaunchCurrent()) {
                return;
            }
            if (String(statusText || '').toLowerCase() === 'abort') {
                return;
            }
            abortSelectionLaunch(i18n.selectionLaunchError || i18n.saveError || '');
        });
    }

    function launchRecommendedMode(mode) {
        clearBoundedSessionContinuation(chunkSession);
        chunkSession = null;
        const launchToken = beginFlashcardLaunch();
        const recommendationLaunchIsCurrent = function () {
            return flashcardLaunchIsCurrent(launchToken);
        };
        const preferredMode = normalizeMode(mode) || 'practice';
        const recommendationScopeIds = getRecommendationScopeIds();
        // Top mode buttons choose the mode explicitly; filter recommendation scopes to
        // categories that can actually run that mode (prevents gender -> practice fallback).
        const preferredFallbackCategoryIds = filterCategoryIdsForMode(
            preferredMode,
            recommendationScopeIds.length ? recommendationScopeIds : getVisibleCategoryIds()
        );
        if (preferredMode === 'listening') {
            if (!recommendationLaunchIsCurrent()) { return; }
            chunkSession = null;
            launchFlashcards(preferredMode, recommendationScopeIds, [], {
                source: 'wordset_top_start_listening_full',
                chunked: false,
                fallbackCategoryIds: recommendationScopeIds,
                launchToken: launchToken
            });
            return;
        }
        const launchWithActivity = function (activity, source) {
            if (!recommendationLaunchIsCurrent()) { return; }
            const item = normalizeNextActivity(activity);
            const rawCategoryIds = item && item.category_ids && item.category_ids.length
                ? uniqueIntList(item.category_ids)
                : getVisibleCategoryIds();
            let categoryIds = preferredMode === 'gender' && isLoggedIn && ajaxUrl && nonce
                ? uniqueIntList(rawCategoryIds).filter(categoryIdIsLaunchable)
                : filterCategoryIdsForMode(preferredMode, rawCategoryIds);
            if (!categoryIds.length && preferredFallbackCategoryIds.length) {
                categoryIds = preferredFallbackCategoryIds.slice();
            }
            if (!categoryIds.length) {
                categoryIds = getVisibleCategoryIds();
            }
            const sessionWordIds = item && item.session_word_ids && item.session_word_ids.length
                ? uniqueIntList(item.session_word_ids)
                : [];
            const details = (item && item.details && typeof item.details === 'object') ? item.details : {};
            if (
                sessionWordIds.length
                && (preferredMode === 'learning' || preferredMode === 'gender')
                && isLoggedIn
                && ajaxUrl
                && nonce
            ) {
                launchProgressSelectionModeWithIds(preferredMode, sessionWordIds, {
                    categoryIds: categoryIds,
                    details: details,
                    launchToken: launchToken,
                    isLaunchCurrent: recommendationLaunchIsCurrent
                });
                return;
            }
            chunkSession = null;
            launchFlashcards(preferredMode, categoryIds, sessionWordIds, {
                source: source || 'wordset_top_start_recommended',
                chunked: false,
                fallbackCategoryIds: preferredFallbackCategoryIds.length
                    ? preferredFallbackCategoryIds
                    : recommendationScopeIds,
                details: details,
                launchToken: launchToken
            });
        };

        const queued = resolvePreferredNextActivity(preferredMode);
        if (queued) {
            launchWithActivity(queued, 'wordset_top_start_queue');
            return;
        }

        // A cold hub may also need the recommended activity. Start its quiz download
        // and show the dismissible loading state while that request is in flight.
        const recommendationUi = document.querySelector('template[data-ll-quiz-assets]')
            ? openFlashcardLaunchLoadingState() : null;
        refreshRecommendation({
            explicitActivity: true,
            preferredMode: preferredMode,
            forceRefresh: true,
            isRequestCurrent: recommendationLaunchIsCurrent,
            onRequest: function (request) {
                trackFlashcardLaunchRequest(launchToken, request);
            }
        }).always(function () {
            if (!recommendationLaunchIsCurrent()) { return; }
            if (recommendationUi) closeFlashcardLaunchLoadingState(recommendationUi);
            const refreshed = resolvePreferredNextActivity(preferredMode);
            if (refreshed) {
                launchWithActivity(refreshed, 'wordset_top_start_refreshed');
                return;
            }
            launchSelectionMode(preferredMode, {
                categoryIds: getVisibleCategoryIds(),
                ignoreSelectionFilters: true,
                source: 'wordset_top_start_fallback'
            });
        });
    }

    function saveCategoryHidden(id, hidden) {
        if (!id || !isLoggedIn || !ajaxUrl || !nonce) {
            return $.Deferred().reject().promise();
        }
        return postStudyMutation({
            action: 'll_user_study_set_category_hidden',
            nonce: nonce,
            wordset_id: wordsetId,
            category_id: id,
            hidden: hidden ? 1 : 0
        }).then(function (res) {
            const data = res && res.data;
            if (!data || data.hidden !== hidden || !Array.isArray(data.ignored_category_ids)) {
                return $.Deferred().reject().promise();
            }
            goals.ignored_category_ids = uniqueIntList(data.ignored_category_ids);
            const ignored = getIgnoredLookup();
            categories.forEach(function (category) {
                category.hidden = !!ignored[category.id];
            });
            renderHiddenCount();
            return data;
        });
    }

    function hideCategory(catId, $button) {
        const id = parseInt(catId, 10) || 0;
        if (!id || !isLoggedIn || isCategoryHidden(id) || $button.prop('disabled')) { return; }
        $button.prop('disabled', true);
        saveCategoryHidden(id, true).done(function () {
            state.category_ids = uniqueIntList((state.category_ids || []).filter(function (value) {
                return value !== id;
            }));
            saveStateDebounced();
            removeHiddenCategoryFromSelection(id);
            const $card = $root.find('.ll-wordset-card[data-cat-id="' + id + '"]');
            if ($card.length) {
                animateHiddenCardRemoval($card);
            }
            window.setTimeout(function () {
                renderHiddenCount({ pulse: true, scrollIntoView: false });
            }, prefersReducedMotion() ? 0 : 430);
            renderSelectionBar();
            refreshRecommendation({ forceRefresh: true });
        }).fail(function () {
            $button.prop('disabled', false);
            alert(i18n.saveError || '');
        });
    }

    function renderHiddenManagementCard($card, hidden) {
        const $button = $card.find('[data-ll-wordset-hidden-toggle]');
        const status = hidden ? i18n.hiddenCategoryHidden : i18n.hiddenCategoryVisible;
        $card.attr('data-hidden', hidden ? '1' : '0');
        $card.find('[data-ll-wordset-hidden-status]').removeClass('is-error').text(status);
        $button.attr('aria-label', formatTemplate(hidden ? i18n.unhideCategoryAria : i18n.hideCategoryAria, [$card.attr('data-cat-name')]));
        $button.find('[data-ll-wordset-hidden-toggle-label]').text(hidden ? i18n.hiddenCategoryUnhide : i18n.hiddenCategoryHide);
        $button.find('[data-ll-wordset-hidden-toggle-icon]').each(function () {
            this.hidden = this.getAttribute('data-ll-wordset-hidden-toggle-icon') !== (hidden ? 'hidden' : 'visible');
        });
    }

    function removeQueueActivity(queueId) {
        const id = String(queueId || '').trim();
        if (!id || !isLoggedIn || !ajaxUrl || !nonce) {
            return $.Deferred().reject().promise();
        }
        return postStudyMutation({
            action: 'll_user_study_queue_remove',
            nonce: nonce,
            wordset_id: wordsetId,
            queue_id: id
        }).done(function (res) {
            if (res && res.success && res.data) {
                applyRecommendationPayload(res.data);
            }
        });
    }

    function removeCurrentNextActivityWithTransition() {
        const next = resolvePreferredNextActivity();
        const queueId = resolveQueueIdForActivity(next);
        if (!queueId) {
            return;
        }
        if (($nextShell.length && $nextShell.hasClass('is-loading')) || $nextCard.hasClass('is-loading')) {
            return;
        }
        setNextCardLoadingState({ lockDimensions: true });
        removeQueueActivity(queueId).done(function (res) {
            if (!(res && res.success && res.data)) {
                clearNextCardLoadingState();
                renderNextCard();
            }
        }).fail(function () {
            clearNextCardLoadingState();
            renderNextCard();
            alert(i18n.saveError || '');
        });
    }

    function bindSettingsControls() {
        $root.on('click', '[data-ll-wordset-transition]', function (e) {
            e.preventDefault();
            const speed = String($(this).attr('data-ll-wordset-transition') || 'slow');
            state.fast_transitions = speed === 'fast';
            syncSettingsButtons();
            syncGlobalPrefs();
            saveStateDebounced();
        });

        $root.on('click', '[data-ll-wordset-goal-mode]', function (e) {
            e.preventDefault();
            const mode = normalizeMode($(this).attr('data-ll-wordset-goal-mode') || '');
            if (!mode) { return; }
            if (mode === 'gender' && !wordsetHasGenderSupport()) { return; }

            const prevEnabledModes = uniqueModeList(goals.enabled_modes || []);
            const nextEnabledModes = prevEnabledModes.slice();
            const idx = nextEnabledModes.indexOf(mode);

            if (idx === -1) {
                nextEnabledModes.push(mode);
            } else if (nextEnabledModes.length > 1) {
                nextEnabledModes.splice(idx, 1);
            } else {
                return;
            }

            goals.enabled_modes = uniqueModeList(nextEnabledModes);
            syncSettingsButtons();
            const saveRequest = saveGoalsNow();
            const saveToken = parseInt(saveRequest && saveRequest.llToolsRequestToken, 10) || 0;
            saveRequest.fail(function () {
                if (saveToken > 0 && !isLatestGoalsSaveRequest(saveToken)) {
                    return;
                }
                goals.enabled_modes = prevEnabledModes;
                syncSettingsButtons();
                alert(i18n.saveError || '');
            });
        });

        $root.on('click', '[data-ll-wordset-priority-focus]', function (e) {
            e.preventDefault();
            const value = normalizePriorityFocus($(this).attr('data-ll-wordset-priority-focus') || '');
            if (!value) { return; }
            const previousChoice = focusChoiceFromGoals();
            const nextChoice = (value === previousChoice) ? '' : value;
            applyFocusChoice(nextChoice);
            syncSettingsButtons();
            renderSelectionBar();
            const saveRequest = saveGoalsNow();
            const saveToken = parseInt(saveRequest && saveRequest.llToolsRequestToken, 10) || 0;
            saveRequest.fail(function () {
                if (saveToken > 0 && !isLatestGoalsSaveRequest(saveToken)) {
                    return;
                }
                applyFocusChoice(previousChoice);
                syncSettingsButtons();
                renderSelectionBar();
                alert(i18n.saveError || '');
            });
        });

        $root.on('click', '[data-ll-wordset-queue-remove]', function (e) {
            e.preventDefault();
            const queueId = String($(this).attr('data-queue-id') || '');
            if (!queueId) { return; }
            removeQueueActivity(queueId).fail(function () {
                alert(i18n.saveError || '');
            });
        });
    }

    function launchCurriculumActivity(level, action, categoryId, request, error, catalogFallback, goalReason, goalDay) {
        const goal = action === 'review' && level === 0 && goalReason ? { reason: goalReason, day: goalDay } : null;
        const mode = action === 'learn' || goal?.reason === 'learn' ? 'learning'
            : action === 'suggest_gender' || goal?.reason === 'gender' ? 'gender'
                : goal?.reason === 'self_check' ? 'self-check' : 'practice';
        if (!isLoggedIn || catalogFallback) {
            if (categoryIdIsLaunchable(categoryId)) {
                const minimumWords = mode === 'learning' ? (cfg.curriculumLevels?.recommendedLearnMinimum || 5) : undefined;
                launchSelectionMode(mode, {categoryIds: [categoryId], ignoreSelectionFilters: true, source: 'wordset_level_start', curriculumLevel: level, minimumWords});
            }
            return;
        }
        launchCurriculumPlan(level, 'launch', action, mode, request, error, null, goal);
    }

    function curriculumExactTargetsAreBounded(plan, wordIds) {
        const bounded = plan.bounded;
        if (bounded?.planned_count !== wordIds.length || !Array.isArray(bounded.chunks) || !bounded.chunks.length) return false;
        const remaining = new Set(wordIds);
        for (const chunk of bounded.chunks) {
            if (!Array.isArray(chunk?.category_ids) || !Array.isArray(chunk.word_ids) || !chunk.word_ids.length) return false;
            for (const id of chunk.word_ids) {
                if (!chunk.category_ids.includes(plan.word_category_ids?.[id]) || !remaining.delete(id)) return false;
            }
        }
        return remaining.size === 0;
    }

    function launchDailyGenderGrammar(activity, onClose) {
        const study = activity.study;
        if (!ajaxUrl || Number(study?.wordsetId) !== wordsetId || !study.action || !study.sessionId || !study.day
            || !study.targets || !window.LLGenderGrammar?.launch) {
            return false;
        }
        const writes = [];
        let saveFailed = false;
        return window.LLGenderGrammar.launch(activity, function (item, correct, attempt) {
            const target = study.targets[item.wordId];
            if (!target) return;
            const write = postStudyMutation({
                action: study.action,
                wordset_id: study.wordsetId,
                day: study.day,
                session_id: study.sessionId,
                word_id: item.wordId,
                category_id: target.categoryId,
                nonce: target.nonce,
                attempt: attempt,
                is_correct: correct ? '1' : '0'
            });
            writes.push(write.then(null, function () { saveFailed = true; }));
        }, function () {
            $.when(...writes).always(function () {
                onClose(saveFailed ? i18n.saveError : '');
            });
        });
    }

    function launchCurriculumPlan(level, operation, action, requestedMode, request, error, continuation, goal) {
        const filtered = operation === 'launch' && level > 0 && ['due', 'hard', 'starred'].includes(action);
        if (requestedMode === 'listening') warmupFlashcardVisualizerContext();
        const previousChunkSession = continuation ? chunkSession : null;
        if (!continuation) {
            clearBoundedSessionContinuation(chunkSession);
            chunkSession = null;
        }
        const token = beginFlashcardLaunch();
        const ui = openFlashcardLaunchLoadingState(requestedMode);
        const cleanup = createFlashcardLaunchLoadingCleanup(ui);
        function reportLaunchError() {
            if (!chunkSession && previousChunkSession) chunkSession = previousChunkSession;
            error();
        }
        function fail() {
            if (!flashcardLaunchIsCurrent(token)) return;
            cleanup();
            finishFlashcardLaunch(token);
            reportLaunchError();
        }
        function refreshChangedGoal() {
            cleanup();
            finishFlashcardLaunch(token);
            curriculum.refreshDailyGoals();
        }
        function streamListening(ids, starterPage) {
            launchFlashcards('listening', ids, [], {
                source: 'wordset_level_start', skipCompatibilityFilter: true, preserveCategoryOrder: isLoggedIn,
                levelListeningStarterPage: starterPage,
                details: {curriculum_level: level, curriculum_listening_stream: true,
                    preserve_category_order: isLoggedIn, preserve_mixed_presentation: true},
                launchToken: token, launchUi: ui, launchUiCleanup: cleanup, onLaunchFailure: error
            });
        }
        if (operation === 'quiz' && requestedMode === 'listening' && !isLoggedIn) {
            const ids = categories.filter(cat => cat.listening_supported && categoryIdIsLaunchable(cat.id)
                && curriculum.containsCategory(level, cat.id)).map(cat => cat.id);
            if (ids.length) streamListening(ids);
            else fail();
            return;
        }
        const daily = level === 0 && operation === 'launch' && action === 'review';
        const preparationDeadline = Date.now() + 180000;
        let resumeAfter = 0;
        let transportRetries = 0;
        function requestPlan() {
            if (!flashcardLaunchIsCurrent(token)) return;
            if (Date.now() >= preparationDeadline) { fail(); return; }
            const params = {level: level, launch_mode: action, fast_start: 1};
            if (resumeAfter) params.resume_after = resumeAfter;
            if (continuation) params.finished_word_ids = continuation.finished.join(',');
            if (goal) {
                params.goal_reason = goal.reason;
                params.goal_day = goal.day;
            }
            const xhr = request(operation, params);
            trackFlashcardLaunchRequest(token, xhr);
            xhr.done(startPlan).fail(function (response, status) {
                if (!flashcardLaunchIsCurrent(token)) return;
                const data = response.responseJSON?.data || {};
                if (goal && response.status === 409 && data.code === 'll_level_goal_changed') {
                    refreshChangedGoal();
                    return;
                }
                if (continuation && response.status === 409 && data.code === 'll_level_no_activity') {
                    cleanup();
                    finishFlashcardLaunch(token);
                    continuation.onUnavailable();
                    return;
                }
                const preparing = response.status === 503 && data.code === 'll_level_progress_preparing';
                const busy = response.status === 429 && ['cache_warming', 'rate_limited'].includes(data.code);
                // An interrupted connection between preparation batches must not
                // discard the last confirmed cursor or select a different goal.
                const interrupted = daily && status !== 'abort' && navigator.onLine !== false
                    && !data.code && [0, 408, 502, 503, 504].includes(response.status)
                    && transportRetries < 2;
                if ((operation === 'quiz' || daily) && (preparing || busy || interrupted)) {
                    if (daily && preparing) resumeAfter = Number(data.resume_after) || 0;
                    if (interrupted) transportRetries++;
                    const retryAfter = response.getResponseHeader('Retry-After');
                    const headerSeconds = Number.isFinite(Number(retryAfter)) ? Number(retryAfter)
                        : (Date.parse(retryAfter) - Date.now()) / 1000 || 0;
                    const delay = 1000 * Math.max(interrupted ? transportRetries : 1,
                        Number(data.retry_after) || 0, headerSeconds);
                    if (Date.now() + delay < preparationDeadline) {
                        const timer = window.setTimeout(requestPlan, delay);
                        trackFlashcardLaunchRequest(token, {abort: () => window.clearTimeout(timer)});
                        return;
                    }
                }
                fail();
            });
        }
        function startPlan(response) {
            if (!flashcardLaunchIsCurrent(token)) return;
            const plan = response && response.success && response.data;
            if (goal && plan && plan.reason !== goal.reason) {
                refreshChangedGoal();
                return;
            }
            // A reasonless launch from a cached older page uses the first unfinished goal.
            const mode = !goal && daily && ['gender', 'learning', 'self-check'].includes(plan?.mode) ? plan.mode : requestedMode;
            const minimumWords = mode === 'learning' ? Number(plan?.recommended_learn_minimum) || undefined : undefined;
            if (daily && mode === 'gender' && plan?.reason === 'gender' && plan.gender_grammar) {
                cleanup();
                finishFlashcardLaunch(token);
                if (!launchDailyGenderGrammar(plan.gender_grammar, message => curriculum.returnFromDailyGoal(message))) {
                    reportLaunchError();
                }
                return;
            }
            const dailyLearn = daily && mode === 'learning' && plan?.reason === 'learn';
            const ids = uniqueIntList(plan && plan.category_ids || []);
            const wordIds = uniqueIntList(plan && plan.session_word_ids || []);
            const inScope = ids.every(id => categoryIdIsLaunchable(id) && (!level || curriculum.containsCategory(level,id)));
            if (operation === 'quiz' && mode === 'listening' && plan?.mode === mode && plan.stream_categories === true
                && ids.length && inScope && !wordIds.length && ids.every(id => getCategoryById(id)?.listening_supported)) {
                streamListening(ids, plan.starter_page);
                return;
            }
            if (!plan || !ids.length || !inScope || plan.mode !== mode || (!wordIds.length && (mode !== 'learning' || daily || operation === 'quiz'))
                || (continuation && wordIds.some(id => continuation.finished.includes(id)))) {
                fail();
                return;
            }
            if (!wordIds.length) {
                cleanup();
                finishFlashcardLaunch(token);
                launchSelectionMode(mode, {categoryIds: ids, ignoreSelectionFilters: true, source: 'wordset_level_start', curriculumLevel: level, minimumWords});
                return;
            }
            const bounded = plan.bounded;
            if (!curriculumExactTargetsAreBounded(plan, wordIds)) {
                fail();
                return;
            }
            const first = bounded.chunks[0];
            if (mode === 'listening' && first?.category_ids.length === 1 && first.word_ids.length <= 4
                && Array.isArray(plan.starter_rows) && plan.starter_rows.length) {
                setCandidateScopedWords(first.category_ids[0], first.word_ids, plan.starter_rows, false);
            }
            const launch = mode === 'learning' ? launchBoundedLearningSelectionPlan : launchBoundedSelectionPlan;
            if (previousChunkSession) clearBoundedSessionContinuation(previousChunkSession);
            launch(bounded, {
                mode: mode,
                categoryIds: ids,
                candidateWordIds: wordIds,
                minimumWordCount: 1,
                requestTimeoutMs: SELECTION_LAUNCH_REQUEST_TIMEOUT_MS,
                launchToken: token,
                launchUi: ui,
                launchUiCleanup: cleanup,
                source: 'wordset_level_start',
                details: Object.assign({}, plan.details || {}, {
                    curriculum_exact: true, curriculum_level: level, preserve_mixed_presentation: true,
                    word_category_ids: plan.word_category_ids
                }, operation === 'launch' && level > 0 && action === 'practice' && plan.rotation_turn ? {level_rotation_turn: plan.rotation_turn} : {},
                minimumWords ? {recommended_learn_minimum: minimumWords} : {},
                filtered ? {curriculum_filter: action} : {}, dailyLearn ? {daily_goal_reason: 'learn'} : {}),
                onLaunchCommitted: filtered ? function () {
                    curriculumFilterSession = {
                        level, filter: action, request, error: continuation?.error || error,
                        finished: continuation?.finished || []
                    };
                } : null,
                onEmpty: fail,
                onLaunchFailure: reportLaunchError
            });
        }
        requestPlan();
    }

    function buildLevelQuizButtons(level, modes, levelLabel, expired, launch) {
        const headingId = 'll-level-quiz-heading-' + wordsetId + '-' + level;
        const $section = $('<section>', {
            class: 'll-level-quiz-section',
            'aria-labelledby': headingId
        });
        $('<h3>', {id: headingId, class: 'll-level-detail-title', text: i18n.quizModesTitle}).appendTo($section);
        const $buttons = $('<div>', {class: 'll-level-quiz-modes'}).appendTo($section);
        ['learning', 'practice', 'listening', 'gender', 'self-check'].forEach(function (mode) {
            if (!allowAdvancedQuizzes && (mode === 'gender' || mode === 'self-check')) { return; }
            const supported = Array.isArray(modes) && modes.includes(mode);
            const label = modeLabel(mode);
            const name = formatTemplate(i18n.modeCategoryAria, [label, levelLabel]);
            const $button = $('<button>', {
                type: 'button',
                class: 'll-level-button',
                'aria-label': name,
                title: supported ? name : [name, i18n.noWordsInSelection].filter(Boolean).join(' · '),
                'data-ll-level-quiz-mode': mode,
                'data-ll-focus-key': 'quiz-' + level + '-' + mode,
                disabled: expired || !supported
            });
            $button.html(getModeIconMarkup(mode, 'll-level-mode-icon')).append($('<span>', {text: label}));
            $button.on('click', function () { launch(mode); });
            $buttons.append($button);
        });
        return $section[0];
    }

    function buildLevelProgress(stats, isLoading, complete) {
        if (complete && useProgressStars) {
            return $(buildWordsetCardStarsMarkup({stars: lessonStarGoal}, false))[0];
        }
        const values = stats && stats.total > 0 ? buildWordsetCardProgressPercentsFromAnalyticsRow({
            mastered_words: stats.mastered, studied_words: Number(stats.mastered) + Number(stats.working),
            new_words: stats.new, word_count: stats.total, last_seen_at: stats.last_studied_at
        }) : {mastered: 0, studied: 0, new: isLoggedIn ? 0 : 100, counts: stats ? {mastered:0, studied:0, new:0} : null};
        const $progress = $(buildWordsetCardProgressMarkup(values, isLoading));
        syncWordsetCardProgressSegmentVisualState($progress);
        return $progress[0];
    }

    const levelLessonRequests = new Map();

    function showLevelLessonPreviews(group, container) {
        if (container.dataset.loaded) return;
        container.dataset.loaded = 'true';
        container.replaceChildren();
        const entries = [];
        for (const category of categories) {
            if (!group.categoryIds.has(category.id) || !categoryIsPublic(category) || isCategoryHidden(category.id)) continue;
            entries.push({id:category.id, category});
            if (entries.length === 2) break;
        }
        for (const id of group.contentIds) {
            if (entries.length === 2) break;
            entries.push({id});
        }
        function mount(entry, original) {
            if (!original) return;
            if (entry.category) rememberCardSelfCheckSupport(original);
            const mountedPreview = entry.card?.querySelector('.ll-wordset-card__preview');
            if (mountedPreview) {
                // Keep lesson links, keyboard focus and open progress legends while photos arrive.
                const fresh = original.querySelector('.ll-wordset-card__preview');
                const items = fresh ? fresh.childNodes : original.querySelectorAll('.ll-wordset-preview-item--image,.ll-wordset-preview-item--text');
                mountedPreview.replaceChildren(...Array.from(items, node => node.cloneNode(true)));
                if (entry.category && original.querySelector('[data-ll-self-check-supported]')) {
                    const selector = '[data-ll-wordset-category-mode][data-mode="self-check"]';
                    const button = original.querySelector(selector);
                    const current = entry.card.querySelector(selector);
                    if (!button) current?.remove();
                    else if (!current) entry.card.querySelector('.ll-wordset-card__quiz-actions')?.append(button.cloneNode(true));
                }
                return;
            }
            const card = original.cloneNode(true);
            card.querySelectorAll('img[data-ll-img-load-bound]').forEach(img => img.removeAttribute('data-ll-img-load-bound'));
            // Keep the main grid the sole owner of selection and management for this lesson.
            card.className = 'll-wordset-card' + (entry.category ? '' : ' ll-wordset-card--content');
            card.removeAttribute('data-cat-id');
            card.removeAttribute('data-lesson-id');
            card.removeAttribute('style');
            card.hidden = false;
            card.querySelectorAll('.ll-wordset-card__select,.ll-wordset-card__hide,.ll-wordset-card__hide-spacer,[data-ll-level-badge]').forEach(node => node.remove());
            if (entry.category) {
                card.dataset.llLevelPreviewCategory = String(entry.id);
                const progress = card.querySelector('.ll-wordset-card__progress');
                if (progress) {
                    const cat = getCategoryById(entry.id);
                    const values = buildWordsetCardProgressPercentsFromAnalyticsRow(Object.assign({word_count:cat.count}, cat));
                    progress.outerHTML = buildWordsetCardProgressMarkup(values, isLoggedIn && !mainCategoryMetricsReady);
                    syncWordsetCardProgressSegmentVisualState($(card));
                }
            }
            if (entry.card) entry.card.replaceWith(card);
            else {
                const next = entries.slice(entries.indexOf(entry) + 1).find(item => item.card);
                container.insertBefore(card, next ? next.card : null);
            }
            entry.card = card;
        }
        const missingCategories = [], missingLessons = [];
        for (const entry of entries) {
            const actual = entry.category ? getWordsetCardByCategoryId(entry.id)[0] : getContentLessonCardById(entry.id)[0];
            if (entry.category) {
                mount(entry, actual || $(buildWordsetCategoryCardMarkup(entry.category))[0]);
                if (entry.card.querySelector('.ll-wordset-preview-item--lazy-skeleton') || (!actual && categoryNeedsSearchCardHydration(entry.category))) missingCategories.push(entry.id);
            } else {
                mount(entry, actual);
                if (!actual) missingLessons.push(entry.id);
            }
        }
        if ((!missingCategories.length && !missingLessons.length) || !lazyCardsEnabled || !ajaxUrl || !lazyCardsNonce || !lazyCardsToken) return;
        const key = missingCategories.join(',') + '/' + missingLessons.join(',');
        if (!levelLessonRequests.has(key)) {
            const request = requestWordsetCardsById(missingCategories, missingLessons, 2);
            levelLessonRequests.set(key, request);
            request.fail(() => levelLessonRequests.delete(key));
        }
        levelLessonRequests.get(key).done(response => {
            if (!response?.success || !response.data?.html) {
                levelLessonRequests.delete(key);
                delete container.dataset.loaded;
                return;
            }
            const template = document.createElement('template');
            template.innerHTML = response.data.html;
            for (const entry of entries) {
                const attr = entry.category ? 'data-cat-id' : 'data-lesson-id';
                mount(entry, template.content.querySelector('article[' + attr + '="' + entry.id + '"]'));
            }
        }).fail(() => { delete container.dataset.loaded; });
    }

    function bindWordsetMenu() {
        const menu = $root[0].querySelector('.ll-wordset-menu');
        const summary = menu?.querySelector(':scope > summary');
        const content = menu?.querySelector(':scope > .ll-wordset-menu__content');
        if (!summary || typeof content?.animate !== 'function') return;

        let motion = null;
        let targetOpen = menu.open;
        summary.addEventListener('click', function (event) {
            if (!motion && prefersReducedMotion()) return;
            event.preventDefault();
            targetOpen = motion ? !targetOpen : !menu.open;
            const from = menu.open ? content.getBoundingClientRect().height : 0;
            if (motion) {
                motion.onfinish = null;
                motion.cancel();
            }
            menu.open = true;
            const to = targetOpen ? content.getBoundingClientRect().height : 0;

            function settle() {
                menu.open = targetOpen;
                motion?.cancel();
                motion = null;
                summary.removeAttribute('aria-expanded');
                content.classList.remove('is-animating');
                content.inert = false;
            }

            if (!targetOpen && content.contains(document.activeElement)) {
                summary.focus({ preventScroll: true });
            }
            if (from === to || prefersReducedMotion()) {
                settle();
                return;
            }

            summary.setAttribute('aria-expanded', String(targetOpen));
            content.classList.add('is-animating');
            content.inert = !targetOpen;
            motion = content.animate(
                [{ height: from + 'px' }, { height: to + 'px' }],
                { duration: 220, easing: 'ease-in-out', fill: 'both' }
            );
            motion.onfinish = settle;
        });
    }

    // Keep the course in place until the browser commits the real Games page.
    // A temporary catalogue cannot predict the learner's available games or lessons.
    function bindGamesNavigation() {
        const link = $root[0].querySelector('a.ll-wordset-link-chip--games[href]');
        if (!link) return;
        let timer;
        function reset() {
            window.clearTimeout(timer);
            link.removeAttribute('aria-busy');
        }
        link.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey
                || event.shiftKey || event.altKey || link.hash || link.hasAttribute('download')
                || (link.target && link.target.toLowerCase() !== '_self') || link.origin !== location.origin) return;
            if (link.getAttribute('aria-busy') === 'true') {
                event.preventDefault();
                return;
            }
            link.setAttribute('aria-busy', 'true');
            // Native navigation can be stopped without a pagehide event.
            timer = window.setTimeout(reset, 10000);
        });
        window.addEventListener('pagehide', reset);
        window.addEventListener('keydown', event => {
            if (event.key === 'Escape') reset();
        });
    }

    function bindMainInteractions() {
        bindGamesNavigation();
        bindWordsetMenu();
        bindProgressMiniPacking();
        if (cfg.curriculumLevels && window.LLWordsetLevels) {
            curriculum = window.LLWordsetLevels.create({
                root: $root[0], config: cfg.curriculumLevels, signedIn: isLoggedIn, wordsetId: wordsetId,
                lessonActivityIcons: cfg.lessonActivityIcons,
                lessonActivityCard: buildLessonActivityCard,
                lessonActivityCategories: categories.filter(cat => cat.lesson_activities?.some(a => a?.placement === 'level-card')),
                lessonActivityLabel: label => formatTemplate(i18n.playLessonActivity || '', [label]) || label,
                ajaxUrl: ajaxUrl, category: getCategoryById, launch: launchCurriculumActivity,
                recoveryParam: categorySearchRecoveryQueryKey,
                fetchRecoveryCredentials: () => fetchWordsetRecoveryCredentials('data-ll-wordset-level-credentials', wordsetId),
                updateDue: function (due, unavailable) {
                    if (!$miniDue.length) return;
                    const ready = Number.isInteger(due) && due >= 0;
                    const value = ready ? due.toLocaleString(document.documentElement.lang || undefined) : '';
                    const label = cfg.curriculumLevels.i18n.dueLabel;
                    const description = ready ? label + ' · ' + value : label;
                    $miniDue.text(value).parent()
                        .toggleClass('is-loading', !ready && !unavailable)
                        .prop('hidden', !ready && unavailable)
                        .attr('title', description);
                    if (ready) $progressMiniChip.attr('aria-description', description);
                    else $progressMiniChip.removeAttr('aria-description');
                },
                selection: $selectionBar.length ? {
                    label: level => formatTemplate(i18n.selectCategoryAria, [level]),
                    accepts: categoryIdIsLaunchable,
                    clear: clearCategorySelection,
                    update: function (ids) {
                        selectedCategoryIds = ids;
                        renderSelectionBar();
                    }
                } : null,
                modeLabel: modeLabel, modeIcon: getModeIconMarkup, progressIcon: buildProgressIconMarkup,
                progress: buildLevelProgress, quizButtons: buildLevelQuizButtons, showLessons: showLevelLessonPreviews,
                launchQuiz: function (level, mode, request, error) {
                    launchCurriculumPlan(level, 'quiz', mode, mode, request, error);
                },
                thumbnails: function (id) {
                    return getWordsetCardByCategoryId(id).find('.ll-wordset-preview-item--image img')
                        .map(function () { return this.getAttribute('src'); }).get();
                },
                loadThumbnails: function (ids) {
                    if (!lazyCardsEnabled || !ajaxUrl || !lazyCardsNonce || !lazyCardsToken) return null;
                    return requestWordsetCardsById(ids, [], 2).then(function (response) {
                        const thumbnails = {};
                        if (!response || !response.success || !response.data || !response.data.html) return thumbnails;
                        const template = document.createElement('template');
                        template.innerHTML = response.data.html;
                        template.content.querySelectorAll('.ll-wordset-card[data-cat-id]').forEach(function (card) {
                            thumbnails[card.dataset.catId] = Array.from(card.querySelectorAll('.ll-wordset-preview-item--image img'),
                                img => img.getAttribute('src')).filter(Boolean);
                        });
                        return thumbnails;
                    });
                },
                change: function (query) {
                    if (mainCategorySearchQuery !== query) cancelMainCategorySearchActivity();
                    mainCategorySearchQuery = query;
                    const result = renderMainCategorySearch();
                    if (result.searchRequestPending) setMainCategorySearchLoading(true, { showSpinner: true });
                }
            });
        }
        syncSettingsButtons();
        renderNextCard();
        renderSettingsQueue();
        renderMiniCounts();
        renderHiddenCount();
        ensureCategoryProgressVisibilityTracking();
        schedulePendingCategoryProgressVisibilityCheck();
        clearCategorySelection({ refreshRecommendation: false });
        syncGlobalPrefs();
        mainCategorySort = cfg.youngChildHome ? 'default' : readMainCategorySortPreference();
        if (!isLoggedIn && mainCategorySortRequiresMetrics(mainCategorySort)) {
            mainCategorySort = 'default';
        }
        writeMainCategorySortPreference(mainCategorySort);
        syncMainCategorySortUi();
        refreshMainCategoryOrdering();
        repairInactiveCategoryActionControls($grid);
        $grid.find('.ll-wordset-card[data-cat-id]').each(function () { rememberCardSelfCheckSupport(this); });
        scheduleSelectAllAlignment();
        $(window).off('resize.llWordsetSelectAllAlign').on('resize.llWordsetSelectAllAlign', function () {
            scheduleSelectAllAlignment();
        });

        if ($mainCategorySearchInput.length) {
            removeMainCategorySearchRecoveryMarkerFromUrl();
            const recoveredQuery = restoreMainCategorySearchRecoveryQuery();
            if (recoveredQuery) {
                $mainCategorySearchInput.val(recoveredQuery);
            }
            mainCategorySearchQuery = String($mainCategorySearchInput.val() || '');
            syncMainCategorySearchClearButton();
            if (curriculum) curriculum.init(mainCategorySearchQuery);
            else renderMainCategorySearch();
        } else if (curriculum) {
            curriculum.init('');
        }

        if ($mainCategorySortToggle.length) {
            $root.on('click', '[data-ll-wordset-main-sort-toggle]', function (event) {
                event.preventDefault();
                event.stopPropagation();
                if (mainCategorySortLoading) {
                    return;
                }
                if (mainCategorySortMenuOpen) {
                    closeMainCategorySortMenu();
                    return;
                }
                openMainCategorySortMenu();
            });
        }

        if ($mainCategorySortOptions.length) {
            $root.on('click', '[data-ll-wordset-main-sort-option]', function (event) {
                const $option = $(this);
                if ($option.prop('disabled') || mainCategorySortLoading) {
                    return;
                }
                event.preventDefault();
                event.stopPropagation();
                setMainCategorySort($option.attr('data-ll-wordset-main-sort-option') || 'default');
            });
        }

        $(document)
            .off('click.llWordsetMainSort')
            .on('click.llWordsetMainSort', function (event) {
                if (!mainCategorySortMenuOpen) {
                    return;
                }
                const target = event && event.target ? event.target : null;
                if (target && $(target).closest('[data-ll-wordset-main-sort-root]').length) {
                    return;
                }
                closeMainCategorySortMenu();
            })
            .off('keydown.llWordsetMainSort')
            .on('keydown.llWordsetMainSort', function (event) {
                if (!mainCategorySortMenuOpen || !event || event.key !== 'Escape') {
                    return;
                }
                event.preventDefault();
                closeMainCategorySortMenu();
                if ($mainCategorySortToggle.length) {
                    $mainCategorySortToggle.trigger('focus');
                }
            });

        $root.on('change', '[data-ll-wordset-select]', function () {
            const categoryId = parseInt($(this).val(), 10) || 0;
            if (!categoryId) {
                renderSelectionBar();
                return;
            }
            if ($(this).is(':checked')) {
                selectedCategoryIds = uniqueIntList((selectedCategoryIds || []).concat([categoryId]));
            } else {
                selectedCategoryIds = uniqueIntList((selectedCategoryIds || []).filter(function (id) {
                    return id !== categoryId;
                }));
            }
            renderSelectionBar();
        });

        $root.on('input search', '[data-ll-wordset-page-search]', function () {
            const value = String($(this).val() || '');
            if (curriculum?.input(value)) return;
            mainCategorySearchQuery = value;
            if (mainCategorySearchRefreshingCredentials && !mainCategorySearchQuery.trim()) {
                cancelMainCategorySearchActivity();
            }
            syncMainCategorySearchClearButton();
            scheduleMainCategorySearchRender({ showLoading: true });
        });

        $root.on('click', '.ll-wordset-card a[href]:not([data-ll-wordset-inactive-preview-trigger])', function (event) {
            if (shouldAllowNativeLinkActivation(event)) {
                return;
            }
            mainCategorySearchPausedForFlashcardLaunch = false;
            cancelMainCategorySearchActivity();
        });

        $(window)
            .off('pagehide.llWordsetPageCategorySearch')
            .on('pagehide.llWordsetPageCategorySearch', function () {
                mainCategorySearchPausedForFlashcardLaunch = false;
                cancelMainCategorySearchActivity();
            });

        $root.on('click', '[data-ll-wordset-page-search-clear]', function (event) {
            event.preventDefault();
            if (!$mainCategorySearchInput.length) {
                return;
            }
            $mainCategorySearchInput.val('').trigger('input').trigger('focus');
        });

        $root.on('click', '[data-ll-wordset-page-search-retry]', function (event) {
            event.preventDefault();
            const key = getMainCategorySearchQueryKey(mainCategorySearchQuery || '');
            if (!key) {
                return;
            }
            const failureStatus = Math.max(0, parseInt(mainCategorySearchFailureStatuses[key], 10) || 0);
            if (failureStatus === 403 || failureStatus === 410) {
                retryMainCategorySearchWithFreshCredentials(mainCategorySearchQuery);
                return;
            }
            delete mainCategorySearchFailedQueries[key];
            delete mainCategorySearchErrorQueries[key];
            delete mainCategorySearchFailureStatuses[key];
            delete mainCategorySearchPreparationRetryCounts[key];
            delete mainCategorySearchTransientRetryCounts[key];
            delete mainCategorySearchPreparationStartedAt[key];
            if (mainCategorySearchRetryTimer && mainCategorySearchRetryQuery === key) {
                clearTimeout(mainCategorySearchRetryTimer);
                mainCategorySearchRetryTimer = null;
                mainCategorySearchRetryQuery = '';
            }
            syncMainCategorySearchError('');
            scheduleMainCategorySearchRender({ showLoading: true });
        });

        function bindSelectionFilter($toggle, filter) {
            $toggle.on('change', function () {
                selectionFilter = this.checked ? (filter === 'priority' ? getSelectionPriorityFilterFocus() : filter) : '';
                renderSelectionBar();
            });
        }
        bindSelectionFilter($selectionNewToggle, 'new');
        bindSelectionFilter($selectionPriorityToggle, 'priority');
        bindSelectionFilter($selectionStarredToggle, 'starred');
        bindSelectionFilter($selectionHardToggle, 'hard');

        $root.on('click', '[data-ll-wordset-select-all]', function (e) {
            e.preventDefault();
            const $button = $(this);
            if ($button.prop('disabled') || $button.prop('hidden') || !selectedCategoryIds.length) {
                return;
            }

            if (curriculum?.levelBulkSelection()) {
                curriculum.toggleLevelSelection();
                return;
            }

            const allIds = getSelectableCategoryIdsFromUI();
            if (!allIds.length) { return; }
            const selectedLookup = new Set(selectedCategoryIds);
            if (allIds.every(id => selectedLookup.has(id))) {
                clearCategorySelection();
                return;
            }

            const allLookup = new Set(allIds);
            $root.find('[data-ll-wordset-select]').each(function () {
                $(this).prop('checked', allLookup.has(parseInt($(this).val(), 10)));
            });
            selectedCategoryIds = allIds;
            renderSelectionBar();
        });

        $root.on('click', '[data-ll-wordset-selection-clear]', function (e) {
            e.preventDefault();
            clearCategorySelection({ refreshRecommendation: true });
        });

        $root.on('click', '[data-ll-wordset-hide]', function (e) {
            e.preventDefault();
            hideCategory($(this).attr('data-cat-id'), $(this));
        });

        $root.on('click', '[data-ll-wordset-inactive-preview-trigger]', function (e) {
            if (shouldAllowNativeLinkActivation(e)) {
                return;
            }
            e.preventDefault();
            const $trigger = $(this);
            if (isInactiveCategoryPreviewActivationBlocked($trigger)) {
                return;
            }
            submitInactiveCategoryPreviewForm(getInactiveCategoryPreviewForm($trigger));
        });

        $root.on('keydown', '[data-ll-wordset-inactive-preview-trigger]', function (e) {
            const key = e.key || '';
            if (key !== 'Enter' && key !== ' ') {
                return;
            }
            e.preventDefault();
            const $trigger = $(this);
            if (isInactiveCategoryPreviewActivationBlocked($trigger)) {
                return;
            }
            submitInactiveCategoryPreviewForm(getInactiveCategoryPreviewForm($trigger));
        });

        $root.on('submit', '[data-ll-wordset-card-action-form]', function (e) {
            const $form = $(this);
            const message = String($form.attr('data-ll-wordset-card-confirm') || '').trim();
            if (message && !window.confirm(message)) {
                e.preventDefault();
                return;
            }

            const actionName = String($form.find('input[name="ll_wordset_inactive_category_action"]').val() || '').trim();
            if (actionName !== 'hide' && actionName !== 'delete' && actionName !== 'preview') {
                return;
            }
            if (!ajaxUrl) {
                return;
            }

            e.preventDefault();
            submitInactiveCategoryActionForm($form);
        });

        $root.on('click', '[data-ll-wordset-start-mode]', function (e) {
            e.preventDefault();
            if (hasActiveCategorySelection() || $(this).prop('disabled')) {
                return;
            }
            const mode = normalizeMode($(this).attr('data-mode') || 'practice') || 'practice';
            launchRecommendedMode(mode);
        });

        $root.on('click', '[data-ll-wordset-category-mode]', function (e) {
            e.preventDefault();
            const mode = normalizeMode($(this).attr('data-mode') || 'practice') || 'practice';
            const catId = parseInt($(this).attr('data-cat-id'), 10) || 0;
            if (!catId) { return; }
            if (!categoryIdIsLaunchable(catId)) { return; }
            launchSelectionMode(mode, {
                categoryIds: [catId],
                ignoreSelectionFilters: true,
                source: 'wordset_category_start'
            });
        });

        $root.on('click', '[data-ll-wordset-selection-mode]', function (e) {
            e.preventDefault();
            const mode = normalizeMode($(this).attr('data-mode') || 'practice') || 'practice';
            launchSelectionMode(mode);
        });

        if ($nextCard.length) {
            $nextCard.on('click', function (e) {
                e.preventDefault();
                if (hasActiveCategorySelection() || $nextCard.hasClass('is-disabled') || String($nextCard.attr('aria-disabled') || '') === 'true') {
                    return;
                }
                const next = resolvePreferredNextActivity();
                if (!next || !next.mode) {
                    refreshRecommendation({ forceRefresh: true });
                    return;
                }
                const nextIds = uniqueIntList((next.category_ids && next.category_ids.length)
                    ? next.category_ids
                    : getRecommendationScopeIds());
                const recommendationScopeIds = getRecommendationScopeIds();
                const nextDetails = (next.details && typeof next.details === 'object') ? next.details : {};
                chunkSession = null;
                launchFlashcards(next.mode, nextIds, next.session_word_ids || [], {
                    source: 'wordset_next_start',
                    chunked: false,
                    fallbackCategoryIds: recommendationScopeIds,
                    details: nextDetails
                });
            });
        }

        $root.on('click', '[data-ll-wordset-next-remove]', function (e) {
            e.preventDefault();
            e.stopPropagation();
            removeCurrentNextActivityWithTransition();
        });

        $(document).on('lltools:flashcard-results-shown.llWordsetPage', function (_evt, detail) {
            const summary = normalizeFlashcardResultSummary(detail);
            const mode = normalizeMode(summary && summary.mode ? summary.mode : (detail && detail.mode ? detail.mode : ''));
            if (renderChunkResultsActions()) {
                return;
            }
            renderStandardResultsActions(mode);
        });

        $(document).on('lltools:flashcard-word-outcome-queued.llWordsetPage', function (_evt, detail) {
            noteResultsFollowupPrefetchOutcome(detail);
        });

        $(document).on('lltools:flashcard-opened.llWordsetPage', function (_evt, detail) {
            isFlashcardOpen = true;
            pendingSummaryRefreshAfterClose = false;
            if (analyticsTimer && !(analyticsTimerOptions && analyticsTimerOptions.allowWhileFlashcardOpen)) {
                deferProgressAnalyticsRefreshUntilClose(analyticsTimerOptions || {});
            }
            // Clear launch-time category selection immediately once the popup is
            // confirmed open so a delayed/missed close cleanup cannot strand
            // checked cards behind a hidden selection bar.
            if (selectedCategoryIds.length || $root.find('[data-ll-wordset-select]:checked').length) {
                clearCategorySelection({ refreshRecommendation: false });
            }
            if (resultsFollowupPrefetchState) {
                const info = (detail && typeof detail === 'object') ? detail : {};
                const openedMode = normalizeMode(info.mode || '');
                if (openedMode && openedMode !== resultsFollowupPrefetchState.mode) {
                    resetResultsFollowupPrefetchState();
                }
            }
            hideChunkResultsActions();
        });

        $(document).on('lltools:flashcard-mode-switching.llWordsetPage', function () {
            curriculumFilterSession = null;
            cancelFlashcardLaunch({ skipProgressCleanup: true });
            clearBoundedSessionContinuation(chunkSession);
            chunkSession = null;
            hideChunkResultsActions();
        });

        $(document).on('lltools:flashcard-closed.llWordsetPage', function () {
            curriculumFilterSession = null;
            isFlashcardOpen = false;
            resumeMainCategorySearchAfterFlashcardClose();
            clearBoundedSessionContinuation(chunkSession);
            chunkSession = null;
            hideChunkResultsActions();
            if (selectedCategoryIds.length || $root.find('[data-ll-wordset-select]:checked').length) {
                clearCategorySelection({ refreshRecommendation: true });
            }
            if (pendingSummaryRefreshAfterClose) {
                pendingSummaryRefreshAfterClose = false;
                refreshSummaryCounts({
                    animate: true,
                    deferVisibleCategoryProgress: true,
                    stickyMiniWhenOffscreen: true,
                    celebrateStars: true
                });
            }
            flushDeferredProgressAnalyticsRefresh();
        });

        $(document).on('lltools:progress-updated.llWordsetPage', function (_evt, detail) {
            const info = detail || {};
            if (Object.prototype.hasOwnProperty.call(info, 'next_activity') || Object.prototype.hasOwnProperty.call(info, 'recommendation_queue')) {
                applyRecommendationPayload(info);
            } else {
                refreshRecommendation({ forceRefresh: true });
            }
            if (isFlashcardOpen) {
                pendingSummaryRefreshAfterClose = true;
                return;
            }
            refreshSummaryCounts({
                animate: true,
                deferVisibleCategoryProgress: true,
                celebrateStars: true
            });
        });
    }

    function bindHiddenPageInteractions() {
        const paging = cfg.hiddenPaging || {};
        const remaining = uniqueIntList(paging.remaining || []);
        const $pager = $root.find('[data-ll-hidden-pager]');
        const $grid = $root.find('.ll-wordset-hidden-list');
        $pager.on('click', '[data-ll-hidden-load-more]', function () {
            const $button = $(this);
            if (!remaining.length || $button.attr('aria-disabled') === 'true') { return; }
            const ids = remaining.slice(0, paging.batchSize);
            const $status = $pager.find('[data-ll-hidden-load-status]');
            const failed = function () {
                $status.text(i18n.loadMoreCardsError);
                $button.text(i18n.saveRetry);
            };
            $status.empty();
            $button.attr('aria-disabled', 'true').text(i18n.loadingMoreCards);
            $.ajax({
                url: ajaxUrl, type: 'POST', dataType: 'json', timeout: 30000,
                data: {
                    action: 'll_tools_wordset_page_hidden_cards', nonce: nonce,
                    wordset_id: wordsetId, category_ids: ids, preview_limit: paging.previewLimit
                }
            }).done(function (response) {
                const data = response && response.success && response.data;
                if (!data || typeof data.html !== 'string' || !Number.isInteger(data.consumed)
                    || data.consumed < 1 || data.consumed > ids.length) {
                    failed();
                    return;
                }
                // An ID can legitimately disappear after an access or goal change.
                // Commit the cursor only after validating the entire returned batch.
                const $cards = $($.parseHTML(data.html)).filter(function () { return this.nodeType === 1; });
                let previous = -1;
                const valid = $cards.toArray().every(function (card) {
                    const index = ids.indexOf(Number(card.getAttribute('data-cat-id')));
                    if (!card.hasAttribute('data-ll-hidden-row') || index <= previous || index >= data.consumed) {
                        return false;
                    }
                    previous = index;
                    return true;
                });
                if (!valid || (data.html.trim() && !$cards.length)) {
                    failed();
                    return;
                }
                remaining.splice(0, data.consumed);
                $grid.append($cards);
                scheduleWordsetTextPreviewRefit(0, $grid[0]);
                $button.text(i18n.loadMoreCards);
                if (!remaining.length) {
                    $pager.prop('hidden', true);
                }
                if ($button.is(':focus') || !remaining.length) {
                    $cards.find('a, button').first().trigger('focus');
                }
            }).fail(failed).always(function () {
                $button.removeAttr('aria-disabled');
            });
        });

        $root.on('click', '[data-ll-wordset-hidden-toggle]', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $card = $button.closest('[data-ll-hidden-row]');
            const id = parseInt($card.attr('data-cat-id'), 10) || 0;
            if (!id || $button.attr('aria-disabled') === 'true') { return; }
            const hidden = $card.attr('data-hidden') !== '1';
            const $status = $card.find('[data-ll-wordset-hidden-status]');
            $button.attr('aria-disabled', 'true');
            $status.removeClass('is-error').text(i18n.saveSaving);
            saveCategoryHidden(id, hidden).done(function () {
                renderHiddenManagementCard($card, hidden);
            }).fail(function () {
                $status.addClass('is-error').text(i18n.saveError);
            }).always(function () {
                $button.removeAttr('aria-disabled');
            });
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                window.location.reload();
            }
        });
    }

    function bindWordsetEditorInteractions() {
        const $editor = $root.find('[data-ll-wordset-editor]').first();
        if (!$editor.length) {
            return;
        }

        const categoryBulkActions = ['add_category', 'remove_category', 'move_category'];
        const categoryCreateActions = ['add_category', 'move_category'];
        const $splitForm = $editor.find('[data-ll-wordset-editor-split-form]').first();

        const syncSplitDestination = function () {
            if (!$splitForm.length) { return; }
            const isNew = $splitForm.find('[data-ll-wordset-editor-split-target-mode]').val() !== 'existing';
            $splitForm.find('[data-ll-wordset-editor-split-new]').prop('hidden', !isNew)
                .find('input').prop('disabled', !isNew);
            $splitForm.find('input[name="ll_wordset_editor_new_category_name"]').prop('required', isNew);
            $splitForm.find('[data-ll-wordset-editor-split-existing]').prop('hidden', isNew)
                .find('select').prop('disabled', isNew).prop('required', !isNew);
            $splitForm.find('[data-ll-wordset-editor-split-error]').prop('hidden', true);
        };

        const syncBulkCategoryTarget = function ($form) {
            if (!$form || !$form.length) { return; }
            const action = String($form.find('[data-ll-wordset-editor-bulk-action]').first().val() || '');
            const shouldShow = categoryBulkActions.indexOf(action) !== -1;
            $form.find('[data-ll-wordset-editor-category-target-field]').first().prop('hidden', !shouldShow);
            $form.find('[data-ll-wordset-editor-new-category-target-field]').first().prop('hidden', categoryCreateActions.indexOf(action) === -1);
        };

        const syncCategoryFilterSummary = function (dropdown) {
            const $dropdown = $(dropdown);
            if (!$dropdown.length) { return; }
            const selectedLabels = [];
            $dropdown.find('[data-ll-wordset-editor-category-filter-input]:checked').each(function () {
                const $option = $(this).closest('[data-ll-wordset-editor-category-filter-option]');
                const label = String($option.find('[data-ll-wordset-editor-category-filter-label]').first().text() || '').trim();
                if (label) {
                    selectedLabels.push(label);
                }
            });

            const allLabel = String($dropdown.attr('data-ll-wordset-editor-category-all-label') || 'All');
            const countLabel = String($dropdown.attr('data-ll-wordset-editor-category-count-label') || '%d categories');
            const nextLabel = selectedLabels.length === 0
                ? allLabel
                : (selectedLabels.length === 1 ? selectedLabels[0] : countLabel.replace('%d', String(selectedLabels.length)));
            $dropdown.find('[data-ll-wordset-editor-category-filter-summary]').first().text(nextLabel);
        };

        const updateSelectionState = function () {
            const $checks = $editor.find('[data-ll-wordset-editor-word]');
            const $checked = $checks.filter(':checked');
            const checkedCount = $checked.length;
            const singularLabel = String($editor.attr('data-ll-wordset-editor-selected-singular') || '1 selected');
            const pluralTemplate = String($editor.attr('data-ll-wordset-editor-selected-plural') || '%d selected');
            const allFiltered = !!$editor.find('[data-ll-wordset-editor-all-filtered]').is(':checked');
            $splitForm.find('[data-ll-wordset-editor-split-submit]').prop('disabled', !checkedCount && !allFiltered);
            $splitForm.find('[data-ll-wordset-editor-split-error]').prop('hidden', true);
            if (allFiltered) {
                $editor.find('[data-ll-wordset-editor-selected-count]').text(
                    String($editor.attr('data-ll-wordset-editor-all-filtered') || '')
                );
                if ($splitForm.length) {
                    $editor.find('[data-ll-wordset-editor-select-all]').prop('checked', true).prop('indeterminate', false);
                    $checks.prop('checked', true);
                }
                return;
            }
            $editor.find('[data-ll-wordset-editor-selected-count]').text(
                checkedCount === 1 ? singularLabel : pluralTemplate.replace('%d', String(checkedCount))
            );
            $editor.find('[data-ll-wordset-editor-select-all]').each(function () {
                this.checked = checkedCount > 0 && checkedCount === $checks.length;
                this.indeterminate = checkedCount > 0 && checkedCount < $checks.length;
            });
        };

        $root.on('change', '[data-ll-wordset-editor-select-all]', function () {
            const checked = !!$(this).is(':checked');
            if ($splitForm.length) {
                $editor.find('[data-ll-wordset-editor-all-filtered]').prop('checked', false);
            }
            $editor.find('[data-ll-wordset-editor-word]').prop('checked', checked);
            updateSelectionState();
        });

        $root.on('change', '[data-ll-wordset-editor-word]', function () {
            if ($splitForm.length) {
                $editor.find('[data-ll-wordset-editor-all-filtered]').prop('checked', false);
            }
            updateSelectionState();
        });

        $root.on('change', '[data-ll-wordset-editor-all-filtered]', updateSelectionState);
        $root.on('change', '[data-ll-wordset-editor-split-target-mode]', syncSplitDestination);
        $root.on('input change', '[data-ll-wordset-editor-split-form] input[name="ll_wordset_editor_new_category_name"], [data-ll-wordset-editor-split-form] select[name="ll_wordset_editor_target_category"]', function () {
            $splitForm.find('[data-ll-wordset-editor-split-error]').prop('hidden', true);
        });
        syncSplitDestination();

        $editor.find('[data-ll-wordset-editor-bulk-form]').each(function () {
            syncBulkCategoryTarget($(this));
        });

        $editor.find('[data-ll-wordset-editor-category-filter]').each(function () {
            syncCategoryFilterSummary(this);
        });

        $root.on('change', '[data-ll-wordset-editor-bulk-action]', function () {
            syncBulkCategoryTarget($(this).closest('[data-ll-wordset-editor-bulk-form]'));
        });

        $root.on('change', '[data-ll-wordset-editor-category-filter-input]', function () {
            syncCategoryFilterSummary($(this).closest('[data-ll-wordset-editor-category-filter]'));
        });

        $root.on('click', '[data-ll-wordset-editor-open-word-edit]', function (evt) {
            evt.preventDefault();
            const $button = $(this);
            const wordId = parseInt($button.attr('data-word-id'), 10) || 0;
            if (!wordId) {
                return;
            }

            const fallbackUrl = String($button.attr('data-ll-wordset-editor-edit-url') || '');
            const opener = window.LLToolsWordEditModal && window.LLToolsWordEditModal.open;
            if (typeof opener === 'function') {
                const wordsetId = parseInt($editor.attr('data-ll-wordset-id'), 10) || 0;
                const categoryId = parseInt($editor.attr('data-ll-wordset-editor-category-id'), 10) || 0;
                Promise.resolve(opener({
                    wordId: wordId,
                    wordsetId: wordsetId,
                    categoryId: categoryId
                })).catch(function () {
                    if (fallbackUrl) {
                        window.location.href = fallbackUrl;
                    }
                });
                return;
            }

            const $modalGrid = $editor.find('[data-ll-wordset-editor-modal-grid] [data-ll-word-grid]').first();
            const $wordItem = $modalGrid.find('.word-item[data-word-id="' + wordId + '"]').first();
            const $toggle = $wordItem.find('[data-ll-word-edit-toggle]').first();
            if ($toggle.length) {
                $toggle.trigger('click');
                return;
            }

            if (fallbackUrl) {
                window.location.href = fallbackUrl;
            }
        });

        $root.on('click', '[data-ll-wordset-editor-audio]', function (evt) {
            evt.preventDefault();
            evt.stopPropagation();
            handleProgressWordAudioClick(this);
        });

        const updateExistingEditorField = function ($row, key, value) {
            const cleanKey = String(key || '').trim();
            if (!cleanKey) { return; }
            const text = String(value || '').trim();
            const $field = $row.find('[data-ll-wordset-editor-field="' + cleanKey + '"]').first();
            if (!$field.length) { return; }
            $field.toggle(text !== '');
            $field.find('[data-ll-wordset-editor-field-value="' + cleanKey + '"]').first().text(text);
        };

        const upsertEditorTextField = function ($row, key, value, label) {
            const cleanKey = String(key || '').trim();
            const text = String(value || '').trim();
            const cleanLabel = String(label || '').trim();
            if (!cleanKey) { return; }

            let $field = $row.find('[data-ll-wordset-editor-field="' + cleanKey + '"]').first();
            if ($field.length) {
                if (text !== '') {
                    $field.show();
                    $field.find('[data-ll-wordset-editor-field-value="' + cleanKey + '"]').first().text(text);
                    return;
                }

                const $fields = $field.closest('.ll-wordset-editor-word-fields');
                const $details = $field.closest('.ll-wordset-editor-row__details--word');
                $field.remove();
                if ($fields.length && !$fields.children('[data-ll-wordset-editor-field]').length) {
                    $fields.remove();
                }
                if ($details.length && !$details.find('.ll-wordset-editor-word-details').first().children().length) {
                    $details.remove();
                }
                return;
            }

            if (text === '' || cleanLabel === '') { return; }

            let $details = $row.children('.ll-wordset-editor-row__details--word').first();
            let $wordDetails = $details.find('.ll-wordset-editor-word-details').first();
            if (!$details.length) {
                $details = $('<div>', {
                    class: 'll-wordset-editor-row__details ll-wordset-editor-row__details--word',
                    role: 'cell',
                    'aria-colspan': '4',
                    'data-label': String($editor.attr('data-ll-wordset-editor-word-details-label') || '')
                });
                $wordDetails = $('<div>', { class: 'll-wordset-editor-word-details' }).appendTo($details);
                const $nextDetails = $row.children('.ll-wordset-editor-row__details').first();
                if ($nextDetails.length) {
                    $details.insertBefore($nextDetails);
                } else {
                    $row.append($details);
                }
            } else if (!$wordDetails.length) {
                $wordDetails = $('<div>', { class: 'll-wordset-editor-word-details' }).appendTo($details);
            }

            let $fields = $wordDetails.children('.ll-wordset-editor-word-fields').first();
            if (!$fields.length) {
                $fields = $('<dl>', { class: 'll-wordset-editor-word-fields' }).appendTo($wordDetails);
            }
            $field = $('<div>', {
                class: 'll-wordset-editor-word-field',
                'data-ll-wordset-editor-field': cleanKey
            }).append(
                $('<dt>', { text: cleanLabel }),
                $('<dd>', {
                    'data-ll-wordset-editor-field-value': cleanKey,
                    text: text
                })
            );
            $fields.append($field);
        };

        const updateExistingRecordingField = function ($row, recId, key, value) {
            const id = parseInt(recId, 10) || 0;
            const cleanKey = String(key || '').trim();
            if (!id || !cleanKey) { return; }
            const text = String(value || '').trim();
            const $rec = $row.find('[data-ll-wordset-editor-recording][data-recording-id="' + id + '"]').first();
            if (!$rec.length) { return; }
            const $field = $rec.find('[data-ll-wordset-editor-recording-field="' + cleanKey + '"]').first();
            if (!$field.length) { return; }
            $field.toggle(text !== '');
            $field.find('[data-ll-wordset-editor-recording-field-value="' + cleanKey + '"]').first().text(text);
        };

        $(document).off('lltools:word-grid-word-updated.llWordsetEditor').on('lltools:word-grid-word-updated.llWordsetEditor', function (_evt, detail) {
            const payload = detail && typeof detail === 'object' ? detail : {};
            const data = payload.data && typeof payload.data === 'object' ? payload.data : payload;
            const wordId = parseInt(payload.wordId || payload.word_id || data.word_id, 10) || 0;
            if (!wordId) {
                return;
            }

            const $row = $editor.find('[data-ll-wordset-editor-row][data-word-id="' + wordId + '"]').first();
            if (!$row.length) {
                return;
            }

            if (typeof data.word_text === 'string') {
                if (window.LLZazaki) {
                    const translation = data.word_translation ?? $row.find('.ll-wordset-editor-word-translation').first().text();
                    const paired = window.LLZazaki.isTargetPair($editor.attr('data-ll-wordset-id') || wordsetId, data.word_text, translation);
                    $row.find('.ll-wordset-editor-word-title, [data-ll-wordset-editor-field-value="word_text"]')
                        .attr('data-ll-zza', paired ? '' : null);
                }
                $row.find('.ll-wordset-editor-word-title').first().text(data.word_text);
                updateExistingEditorField($row, 'word_text', data.word_text);
            }
            if (typeof data.word_translation === 'string') {
                const $translation = $row.find('.ll-wordset-editor-word-translation').first();
                if ($translation.length) {
                    $translation.text(data.word_translation).toggle(data.word_translation !== '');
                } else if (data.word_translation !== '') {
                    $('<span>', { class: 'll-wordset-editor-word-translation', text: data.word_translation })
                        .insertAfter($row.find('.ll-wordset-editor-word-title').first());
                }
                updateExistingEditorField($row, 'word_translation', data.word_translation);
            }
            if (typeof data.word_note === 'string') {
                updateExistingEditorField($row, 'word_note', data.word_note);
            }
            if (Array.isArray(data.recordings)) {
                data.recordings.forEach(function (rec) {
                    const recId = parseInt(rec && rec.id, 10) || 0;
                    if (!recId) { return; }
                    if (typeof rec.recording_text === 'string') {
                        updateExistingRecordingField($row, recId, 'recording_text', rec.recording_text);
                    }
                    if (typeof rec.recording_translation === 'string') {
                        updateExistingRecordingField($row, recId, 'recording_translation', rec.recording_translation);
                    }
                    if (typeof rec.recording_ipa === 'string') {
                        updateExistingRecordingField($row, recId, 'recording_ipa', rec.recording_ipa);
                    }
                });
            }
            if (data.image && typeof data.image === 'object') {
                const imageUrl = String(data.image.url || '').trim();
                const imageAlt = String(data.image.alt || data.word_text || $row.find('.ll-wordset-editor-word-title').first().text() || '').trim();
                const $layout = $row.find('.ll-wordset-editor-word-layout').first();
                let $thumb = $row.find('[data-ll-wordset-editor-thumb]').first();
                if (imageUrl) {
                    if (!$thumb.length) {
                        $thumb = $('<span>', {
                            class: 'll-wordset-editor-thumb',
                            'data-ll-wordset-editor-thumb': ''
                        });
                        if ($layout.length) {
                            $layout.prepend($thumb);
                        }
                    }
                    let $img = $thumb.find('img').first();
                    if (!$img.length) {
                        $img = $('<img>', {
                            loading: 'lazy',
                            decoding: 'async'
                        }).appendTo($thumb);
                    }
                    $img.attr({
                        src: imageUrl,
                        alt: imageAlt
                    });
                } else {
                    $thumb.remove();
                }

                const $imageStatus = $row.find('[data-ll-wordset-editor-image-status]').first();
                if ($imageStatus.length) {
                    const readyTitle = String($imageStatus.attr('data-ready-title') || $imageStatus.attr('title') || '');
                    const missingTitle = String($imageStatus.attr('data-missing-title') || $imageStatus.attr('title') || '');
                    $imageStatus
                        .toggleClass('is-ready', !!imageUrl)
                        .toggleClass('is-missing', !imageUrl)
                        .attr('title', imageUrl ? readyTitle : missingTitle);
                }
            }
        });

        $(document).off('lltools:internal-review-note-updated.llWordsetEditor').on('lltools:internal-review-note-updated.llWordsetEditor', function (_evt, detail) {
            const payload = detail && typeof detail === 'object' ? detail : {};
            const objectId = parseInt(payload.objectId || payload.object_id, 10) || 0;
            const objectType = String(payload.objectType || payload.object_type || '').trim();
            const wordsetId = parseInt(payload.wordsetId || payload.wordset_id, 10) || 0;
            const editorWordsetId = parseInt($editor.attr('data-ll-wordset-id'), 10) || 0;
            if (!objectId || objectType !== 'word' || (wordsetId && editorWordsetId && wordsetId !== editorWordsetId)) {
                return;
            }

            const $row = $editor.find('[data-ll-wordset-editor-row][data-word-id="' + objectId + '"]').first();
            if (!$row.length) {
                return;
            }

            const note = typeof payload.note === 'string' ? payload.note : '';
            $row.data('llInternalReviewNote', note);
            upsertEditorTextField(
                $row,
                'internal_review_note',
                note,
                $editor.attr('data-ll-wordset-editor-review-note-label')
            );
        });

        $root.on('submit', '[data-ll-wordset-editor-split-form]', function (evt) {
            const selectedCount = $editor.find('[data-ll-wordset-editor-word]:checked').length;
            const allFiltered = $editor.find('[data-ll-wordset-editor-all-filtered]').is(':checked');
            const isNew = $splitForm.find('[data-ll-wordset-editor-split-target-mode]').val() !== 'existing';
            const hasDestination = isNew
                ? String($splitForm.find('input[name="ll_wordset_editor_new_category_name"]').val() || '').trim().length > 0
                : (parseInt($splitForm.find('select[name="ll_wordset_editor_target_category"]').val(), 10) || 0) > 0;
            if ((!selectedCount && !allFiltered) || !hasDestination) {
                evt.preventDefault();
                const messageAttribute = (!selectedCount && !allFiltered)
                    ? 'data-ll-wordset-editor-empty-selection' : 'data-ll-wordset-editor-category-required';
                $splitForm.find('[data-ll-wordset-editor-split-error]')
                    .text(String($splitForm.attr(messageAttribute) || '')).prop('hidden', false);
                return;
            }
            // One explicit move; never replay an uncertain POST.
            $splitForm.find('[data-ll-wordset-editor-split-submit]').prop('disabled', true);
        });

        $root.on('submit', '[data-ll-wordset-editor-bulk-form]', function (evt) {
            const $form = $(this);
            const selectedCount = $editor.find('[data-ll-wordset-editor-word]:checked').length;
            const allFiltered = !!$form.find('[data-ll-wordset-editor-all-filtered]').is(':checked');
            if (!selectedCount && !allFiltered) {
                evt.preventDefault();
                alert(String($form.attr('data-ll-wordset-editor-empty-selection') || 'Select at least one visible word first.'));
                return;
            }

            const action = String($form.find('select[name="ll_wordset_manager_editor_action"]').val() || '');
            if (categoryBulkActions.indexOf(action) !== -1) {
                const targetCategory = parseInt($form.find('select[name="ll_wordset_editor_target_category"]').val(), 10) || 0;
                const newCategory = categoryCreateActions.indexOf(action) !== -1
                    ? String($form.find('input[name="ll_wordset_editor_new_category_name"]').val() || '').trim()
                    : '';
                if (!targetCategory && !newCategory) {
                    evt.preventDefault();
                    alert(String($form.attr('data-ll-wordset-editor-category-required') || 'Choose a category target for this action.'));
                    return;
                }
            }
            if (action === 'trash') {
                const message = String($form.attr('data-ll-wordset-editor-trash-confirm') || '').trim();
                if (message && !window.confirm(message)) {
                    evt.preventDefault();
                }
            }
        });

        $root.on('submit', '[data-ll-wordset-editor-confirm]', function (evt) {
            const message = String($(this).attr('data-ll-wordset-editor-confirm') || '').trim();
            if (message && !window.confirm(message)) {
                evt.preventDefault();
            }
        });

        updateSelectionState();
    }

    function getRecorderQueueAutosaveState($form) {
        let state = $form.data('llRecorderQueueAutosaveState');
        if (!state || typeof state !== 'object') {
            state = {
                timer: 0,
                saving: false,
                queued: false,
                pendingSignature: '',
                lastSavedSignature: getRecorderQueueFormSignature($form)
            };
            $form.data('llRecorderQueueAutosaveState', state);
        }

        return state;
    }

    function getRecorderQueueFormSignature($form) {
        return String($form.serialize() || '');
    }

    function setRecorderQueueAutosaveStatus($form, status, message) {
        if (!$form || !$form.length) { return; }

        const cleanStatus = String(status || '');
        const $status = $form.find('[data-ll-recorder-queue-save-status]').first();
        const text = String(message || (
            cleanStatus === 'saving'
                ? (i18n.recorderQueueSaving || '')
                : (cleanStatus === 'saved'
                    ? (i18n.recorderQueueSaved || '')
                    : (cleanStatus === 'error' ? (i18n.recorderQueueSaveError || '') : '')
                )
        ));

        $form
            .removeClass('is-autosave-saving is-autosave-saved is-autosave-error')
            .toggleClass('is-autosave-saving', cleanStatus === 'saving')
            .toggleClass('is-autosave-saved', cleanStatus === 'saved')
            .toggleClass('is-autosave-error', cleanStatus === 'error');

        if ($status.length) {
            $status.text(text).prop('hidden', text === '');
        }
    }

    function buildRecorderQueueAutosavePayload($form) {
        const payload = $form.serializeArray();
        payload.push({
            name: 'action',
            value: 'll_tools_wordset_recorder_queue_save'
        });

        return payload;
    }

    function recorderQueueAutosaveFormsAreSettled() {
        let settled = true;
        $root.find('[data-ll-recorder-queue-autosave]').each(function () {
            const $form = $(this);
            const state = getRecorderQueueAutosaveState($form);
            if (
                state.timer
                || state.saving
                || state.queued
                || getRecorderQueueFormSignature($form) !== state.lastSavedSignature
            ) {
                settled = false;
                return false;
            }
            return undefined;
        });
        return settled;
    }

    function maybeReloadRecorderQueueSummariesWhenSettled() {
        if (!recorderQueueSummaryReloadPending) {
            return;
        }
        if (recorderQueueSummaryReloadTimer) {
            clearTimeout(recorderQueueSummaryReloadTimer);
        }
        recorderQueueSummaryReloadTimer = setTimeout(function () {
            recorderQueueSummaryReloadTimer = 0;
            if (!recorderQueueSummaryReloadPending || !recorderQueueAutosaveFormsAreSettled()) {
                return;
            }
            recorderQueueSummaryReloadPending = false;
            window.location.reload();
        }, 80);
    }

    function saveRecorderQueueAutosaveForm($form, options) {
        const opts = options && typeof options === 'object' ? options : {};
        const state = getRecorderQueueAutosaveState($form);
        const signature = getRecorderQueueFormSignature($form);

        if (state.timer) {
            clearTimeout(state.timer);
            state.timer = 0;
        }

        if (!ajaxUrl) {
            return $.Deferred().reject().promise();
        }

        if (!opts.force && signature === state.lastSavedSignature && !state.queued) {
            setRecorderQueueAutosaveStatus($form, '');
            maybeReloadRecorderQueueSummariesWhenSettled();
            return $.Deferred().resolve().promise();
        }

        if (state.saving) {
            state.queued = true;
            setRecorderQueueAutosaveStatus($form, 'saving');
            return $.Deferred().resolve().promise();
        }

        state.saving = true;
        state.queued = false;
        state.pendingSignature = signature;
        setRecorderQueueAutosaveStatus($form, 'saving');

        let succeeded = false;
        return $.post(ajaxUrl, buildRecorderQueueAutosavePayload($form))
            .done(function (response) {
                if (!response || !response.success) {
                    const errorMessage = response && response.data && response.data.message
                        ? String(response.data.message)
                        : (i18n.recorderQueueSaveError || i18n.saveError || '');
                    setRecorderQueueAutosaveStatus($form, 'error', errorMessage);
                    return;
                }

                succeeded = true;
                state.lastSavedSignature = state.pendingSignature;
                if (
                    recorderQueueSummariesEnabled
                    && response.data
                    && String(response.data.result || '') === 'settings'
                ) {
                    recorderQueueSummaryReloadPending = true;
                }
                if (getRecorderQueueFormSignature($form) === state.lastSavedSignature) {
                    setRecorderQueueAutosaveStatus($form, 'saved');
                } else {
                    state.queued = true;
                }
            })
            .fail(function () {
                setRecorderQueueAutosaveStatus($form, 'error', i18n.recorderQueueSaveError || i18n.saveError || '');
            })
            .always(function () {
                state.saving = false;
                if (succeeded && (state.queued || getRecorderQueueFormSignature($form) !== state.lastSavedSignature)) {
                    state.queued = false;
                    scheduleRecorderQueueAutosave($form, 20);
                    maybeReloadRecorderQueueSummariesWhenSettled();
                    return;
                }
                maybeReloadRecorderQueueSummariesWhenSettled();
            });
    }

    function scheduleRecorderQueueAutosave($form, delay) {
        if (!$form || !$form.length || !ajaxUrl) { return; }

        const state = getRecorderQueueAutosaveState($form);
        const signature = getRecorderQueueFormSignature($form);
        if (state.timer) {
            clearTimeout(state.timer);
            state.timer = 0;
        }
        if (signature === state.lastSavedSignature && !state.saving) {
            setRecorderQueueAutosaveStatus($form, '');
            maybeReloadRecorderQueueSummariesWhenSettled();
            return;
        }

        setRecorderQueueAutosaveStatus($form, 'saving');
        state.timer = setTimeout(function () {
            saveRecorderQueueAutosaveForm($form);
        }, Math.max(0, parseInt(delay, 10) || 0));
    }

    function getRecorderQueueSummaryPlaceholders() {
        if (!$recorderQueueSummaryGrid.length) {
            return $();
        }
        return $recorderQueueSummaryGrid.find('[data-ll-recorder-queue-summary-placeholder]');
    }

    function getRecorderQueueSummaryPlaceholder(slug) {
        const normalizedSlug = String(slug || '');
        return getRecorderQueueSummaryPlaceholders().filter(function () {
            return String($(this).attr('data-recorder-queue-category') || '') === normalizedSlug;
        }).first();
    }

    function getRecorderQueueSummaryLoadedCount() {
        if (!$recorderQueueSummaryGrid.length) {
            return 0;
        }
        return $recorderQueueSummaryGrid
            .find('.ll-wordset-recorder-queue-category-card')
            .not('[data-ll-recorder-queue-summary-placeholder]')
            .length;
    }

    function setRecorderQueueSummaryState(state, message) {
        if (!$recorderQueueSummaryRoot.length) {
            return;
        }

        const pendingCount = getRecorderQueueSummaryPlaceholders().length;
        const loadedCount = getRecorderQueueSummaryLoadedCount();
        const cleanState = String(state || '');
        let statusMessage = String(message || '');
        if (!statusMessage) {
            if (cleanState === 'loading') {
                statusMessage = String(i18n.recorderQueueLoading || '');
            } else if (cleanState === 'error') {
                statusMessage = String(i18n.recorderQueueLoadError || i18n.saveError || '');
            } else if (pendingCount === 0) {
                statusMessage = String(i18n.recorderQueueLoadedAll || '');
            }
        }

        $recorderQueueSummaryRoot
            .toggleClass('is-loading', cleanState === 'loading')
            .toggleClass('has-load-error', cleanState === 'error')
            .attr('aria-busy', cleanState === 'loading' ? 'true' : 'false');
        if ($recorderQueueSummaryStatus.length) {
            $recorderQueueSummaryStatus
                .text(statusMessage)
                .toggleClass('is-visible', cleanState === 'error');
        }
        if ($recorderQueueSummaryRetry.length) {
            $recorderQueueSummaryRetry
                .text(String(i18n.recorderQueueRetry || i18n.retry || ''))
                .prop('disabled', cleanState !== 'error')
                .prop('hidden', cleanState !== 'error' || pendingCount === 0);
        }
        if ($recorderQueueSummaryEmpty.length) {
            $recorderQueueSummaryEmpty.prop('hidden', pendingCount > 0 || loadedCount > 0);
        }
    }

    function recorderQueueSummaryElementIsNearViewport(element) {
        if (!element || typeof element.getBoundingClientRect !== 'function') {
            return false;
        }
        const rect = element.getBoundingClientRect();
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
        return rect.top <= viewportHeight + 160 && rect.bottom >= 0;
    }

    function disconnectRecorderQueueSummaryObserver() {
        recorderQueueSummaryObserverGeneration += 1;
        if (recorderQueueSummaryObserver) {
            recorderQueueSummaryObserver.disconnect();
            recorderQueueSummaryObserver = null;
        }
    }

    function recorderQueueSummaryCanAutoLoad() {
        return recorderQueueSummariesEnabled
            && $recorderQueueSummaryRoot.length
            && !$recorderQueueSummaryRoot.hasClass('has-load-error')
            && !recorderQueueSummaryRequest
            && document.visibilityState !== 'hidden'
            && getRecorderQueueSummaryPlaceholders().length > 0;
    }

    function scheduleRecorderQueueSummaryViewportCheck() {
        if (recorderQueueSummaryViewportRaf) {
            return;
        }
        recorderQueueSummaryViewportRaf = window.requestAnimationFrame(function () {
            recorderQueueSummaryViewportRaf = 0;
            const sentinel = $recorderQueueSummarySentinel.get(0);
            if (recorderQueueSummaryCanAutoLoad() && recorderQueueSummaryElementIsNearViewport(sentinel)) {
                requestRecorderQueueSummaryBatch();
            }
        });
    }

    function observeNextRecorderQueueSummaryPlaceholder() {
        disconnectRecorderQueueSummaryObserver();
        const sentinel = $recorderQueueSummarySentinel.get(0);
        if (!sentinel || !recorderQueueSummaryCanAutoLoad()) {
            return;
        }

        if (typeof window.IntersectionObserver !== 'function') {
            setRecorderQueueSummaryState('idle');
            scheduleRecorderQueueSummaryViewportCheck();
            return;
        }
        const observerGeneration = recorderQueueSummaryObserverGeneration;
        recorderQueueSummaryObserver = new window.IntersectionObserver(function (entries) {
            const sentinelEntry = Array.isArray(entries)
                ? entries.filter(function (entry) { return entry && entry.target === sentinel; }).pop()
                : null;
            if (
                observerGeneration !== recorderQueueSummaryObserverGeneration
                || !recorderQueueSummaryCanAutoLoad()
                || !sentinelEntry
                || !sentinelEntry.isIntersecting
                || !recorderQueueSummaryElementIsNearViewport(sentinel)
            ) {
                return;
            }
            requestRecorderQueueSummaryBatch();
        }, {
            root: null,
            rootMargin: '0px 0px 160px',
            threshold: 0.01
        });
        recorderQueueSummaryObserver.observe(sentinel);
    }

    function promoteRecorderQueueSummaryPlaceholder($placeholder) {
        if (!$placeholder || !$placeholder.length) {
            return $placeholder;
        }
        $placeholder.prop('hidden', false);
        if ($placeholder.hasClass('ll-wordset-recorder-queue-category-card')) {
            return $placeholder;
        }

        const slug = String($placeholder.attr('data-recorder-queue-category') || '');
        const loadingLabel = String(i18n.recorderQueueLoadingCategory || i18n.recorderQueueLoading || '');
        const retries = String($placeholder.attr('data-ll-recorder-queue-summary-retries') || '');
        const $card = $('<article>')
            .addClass('ll-wordset-card ll-wordset-card--lazy-placeholder ll-wordset-recorder-queue-category-card ll-wordset-recorder-queue-category-card--loading')
            .attr({
                'data-recorder-queue-category': slug,
                'data-ll-recorder-queue-summary-placeholder': 'true',
                'aria-busy': 'true'
            });
        if (loadingLabel) {
            $card.attr('aria-label', loadingLabel);
        }
        if (retries) {
            $card.attr('data-ll-recorder-queue-summary-retries', retries);
        }

        const $top = $('<span>').addClass('ll-wordset-card__top ll-wordset-recorder-queue-category-card__top');
        $top.append(
            $('<span>')
                .addClass('ll-wordset-card__title ll-wordset-recorder-queue-category__name ll-wordset-recorder-queue-category-card__title-skeleton')
                .attr('aria-hidden', 'true'),
            $('<span>')
                .addClass('ll-wordset-settings-card__pill ll-wordset-recorder-queue-category-card__count-skeleton')
                .attr('aria-hidden', 'true')
        );
        const $preview = $('<span>')
            .addClass('ll-wordset-card__lesson-link ll-wordset-recorder-queue-category-card__preview-link')
            .attr('aria-hidden', 'true')
            .append(
                $('<span>')
                    .addClass('ll-wordset-card__preview ll-wordset-recorder-queue-category__preview has-images')
                    .append(
                        $('<span>').addClass('ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton'),
                        $('<span>').addClass('ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton')
                    )
            );
        $card.append($top, $preview);
        $placeholder.replaceWith($card);
        return $card;
    }

    function requestRecorderQueueSummaryBatch(options) {
        const opts = options && typeof options === 'object' ? options : {};
        if (!recorderQueueSummariesEnabled || !$recorderQueueSummaryRoot.length || recorderQueueSummaryRequest) {
            return;
        }

        disconnectRecorderQueueSummaryObserver();

        const $available = getRecorderQueueSummaryPlaceholders().filter(function () {
            return String($(this).attr('data-ll-recorder-queue-summary-loading') || '') !== 'true';
        });
        if (opts.resetRetries) {
            $available.removeAttr('data-ll-recorder-queue-summary-retries');
        }
        const pendingNodes = $available.get().sort(function (left, right) {
            const leftRetries = Math.max(0, parseInt($(left).attr('data-ll-recorder-queue-summary-retries'), 10) || 0);
            const rightRetries = Math.max(0, parseInt($(right).attr('data-ll-recorder-queue-summary-retries'), 10) || 0);
            return leftRetries - rightRetries;
        });
        const requestBatchSize = recorderQueueSummaryInitialBatchComplete
            ? recorderQueueSummaryBatchSize
            : recorderQueueSummaryInitialBatchSize;
        const $pending = $(pendingNodes.slice(0, requestBatchSize));
        if (!$pending.length) {
            setRecorderQueueSummaryState('idle');
            return;
        }

        const slugs = [];
        $pending.each(function () {
            const $placeholder = promoteRecorderQueueSummaryPlaceholder($(this));
            const slug = String($placeholder.attr('data-recorder-queue-category') || '');
            if (slug) {
                slugs.push(slug);
                $placeholder
                    .attr('data-ll-recorder-queue-summary-loading', 'true')
                    .attr('aria-busy', 'true');
            }
        });
        if (!slugs.length) {
            setRecorderQueueSummaryState('idle');
            return;
        }

        if (recorderQueueSummaryRetryTimer) {
            clearTimeout(recorderQueueSummaryRetryTimer);
            recorderQueueSummaryRetryTimer = 0;
        }
        setRecorderQueueSummaryState('loading');

        let retryPendingAutomatically = false;
        const retryDelayMs = 500;
        let pauseAutomaticLoading = false;
        recorderQueueSummaryRequest = $.ajax({
            url: ajaxUrl,
            method: 'POST',
            timeout: recorderQueueSummaryRequestTimeout,
            data: {
                action: 'll_tools_wordset_recorder_queue_summaries',
                nonce: String(recorderQueueSummariesCfg.nonce || ''),
                wordset_id: parseInt(recorderQueueSummariesCfg.wordsetId, 10) || 0,
                recorder_user_id: parseInt(recorderQueueSummariesCfg.recorderUserId, 10) || 0,
                generation: String(recorderQueueSummariesCfg.generation || ''),
                back_url: String(recorderQueueSummariesCfg.backUrl || ''),
                category_slugs: slugs
            }
        }).done(function (response) {
            if (!response || !response.success || !response.data) {
                pauseAutomaticLoading = true;
                slugs.forEach(function (slug) {
                    getRecorderQueueSummaryPlaceholder(slug)
                        .removeAttr('data-ll-recorder-queue-summary-loading')
                        .attr('aria-busy', 'false');
                });
                setRecorderQueueSummaryState('error');
                return;
            }

            const data = response.data;
            const requestedGeneration = String(recorderQueueSummariesCfg.generation || '');
            const responseGeneration = String(data.generation || '');
            if (requestedGeneration && responseGeneration && responseGeneration !== requestedGeneration) {
                pauseAutomaticLoading = true;
                slugs.forEach(function (slug) {
                    getRecorderQueueSummaryPlaceholder(slug)
                        .removeAttr('data-ll-recorder-queue-summary-loading')
                        .attr('aria-busy', 'false');
                });
                setRecorderQueueSummaryState('error');
                recorderQueueSummaryReloadPending = true;
                maybeReloadRecorderQueueSummariesWhenSettled();
                return;
            }
            const responseCards = Array.isArray(data.cards) ? data.cards : [];
            const responseResolvedSlugs = Array.isArray(data.resolvedSlugs) ? data.resolvedSlugs : [];
            const responsePendingSlugs = Array.isArray(data.pendingSlugs) ? data.pendingSlugs : [];
            const classifiedSlugs = {};
            responseCards.forEach(function (card) {
                const slug = String(card && card.slug || '');
                const html = String(card && card.html || '');
                if (slug && html) {
                    classifiedSlugs[slug] = true;
                }
            });
            responseResolvedSlugs.concat(responsePendingSlugs).forEach(function (slug) {
                const normalizedSlug = String(slug || '');
                if (normalizedSlug) {
                    classifiedSlugs[normalizedSlug] = true;
                }
            });
            if (data.catalogComplete === false || slugs.some(function (slug) { return !classifiedSlugs[slug]; })) {
                pauseAutomaticLoading = true;
                slugs.forEach(function (slug) {
                    getRecorderQueueSummaryPlaceholder(slug)
                        .removeAttr('data-ll-recorder-queue-summary-loading')
                        .attr('aria-busy', 'false');
                });
                setRecorderQueueSummaryState('error');
                return;
            }
            recorderQueueSummaryInitialBatchComplete = true;
            const cardSlugs = {};
            responseCards.forEach(function (card) {
                const slug = String(card && card.slug || '');
                const html = String(card && card.html || '');
                if (!slug || !html) {
                    return;
                }
                const $placeholder = getRecorderQueueSummaryPlaceholder(slug);
                if (!$placeholder.length) {
                    return;
                }
                cardSlugs[slug] = true;
                $placeholder.replaceWith(html);
            });

            responseResolvedSlugs.forEach(function (slug) {
                const normalizedSlug = String(slug || '');
                if (!normalizedSlug || cardSlugs[normalizedSlug]) {
                    return;
                }
                getRecorderQueueSummaryPlaceholder(normalizedSlug).remove();
            });

            const pendingLookup = {};
            responsePendingSlugs.forEach(function (slug) {
                const normalizedSlug = String(slug || '');
                if (normalizedSlug) {
                    pendingLookup[normalizedSlug] = true;
                }
            });
            slugs.forEach(function (slug) {
                const $placeholder = getRecorderQueueSummaryPlaceholder(slug);
                if (!$placeholder.length) {
                    return;
                }
                $placeholder
                    .removeAttr('data-ll-recorder-queue-summary-loading')
                    .attr('aria-busy', 'false');
                if (!pendingLookup[slug]) {
                    return;
                }
                const retries = Math.max(0, parseInt($placeholder.attr('data-ll-recorder-queue-summary-retries'), 10) || 0) + 1;
                $placeholder.attr('data-ll-recorder-queue-summary-retries', String(retries));
            });

            const remainingRetries = getRecorderQueueSummaryPlaceholders().map(function () {
                return Math.max(0, parseInt($(this).attr('data-ll-recorder-queue-summary-retries'), 10) || 0);
            }).get();
            const hasUntouchedCategory = remainingRetries.some(function (retries) { return retries === 0; });
            const retryableCounts = remainingRetries.filter(function (retries) {
                return retries > 0 && retries <= recorderQueueSummaryMaxAutoRetries;
            });
            retryPendingAutomatically = !hasUntouchedCategory && retryableCounts.length > 0;
            if (remainingRetries.length > 0 && remainingRetries.every(function (retries) {
                return retries > recorderQueueSummaryMaxAutoRetries;
            })) {
                pauseAutomaticLoading = true;
            }

            setRecorderQueueSummaryState(pauseAutomaticLoading ? 'error' : 'idle');
        }).fail(function () {
            pauseAutomaticLoading = true;
            slugs.forEach(function (slug) {
                getRecorderQueueSummaryPlaceholder(slug)
                    .removeAttr('data-ll-recorder-queue-summary-loading')
                    .attr('aria-busy', 'false');
            });
            setRecorderQueueSummaryState('error');
        }).always(function () {
            recorderQueueSummaryRequest = null;
            if (pauseAutomaticLoading) {
                return;
            }
            if (retryPendingAutomatically) {
                recorderQueueSummaryRetryTimer = setTimeout(function () {
                    recorderQueueSummaryRetryTimer = 0;
                    observeNextRecorderQueueSummaryPlaceholder();
                }, retryDelayMs);
                return;
            }
            observeNextRecorderQueueSummaryPlaceholder();
        });
    }

    function bindRecorderQueueSummaryInteractions() {
        $root.on('change', '[data-ll-recorder-queue-switcher]', function () {
            const url = String($(this).find('option:selected').attr('data-url') || '');
            if (url) {
                window.location.assign(url);
            }
        });

        if (!recorderQueueCatalogComplete) {
            const retryKey = [
                'll-tools-recorder-catalog-retry',
                String(recorderQueueSummariesCfg.wordsetId || ''),
                String(recorderQueueSummariesCfg.recorderUserId || '')
            ].join(':');
            let lastRetryAt = 0;
            let retryStorageAvailable = true;
            try {
                lastRetryAt = parseInt(window.sessionStorage.getItem(retryKey), 10) || 0;
            } catch (_) {
                retryStorageAvailable = false;
            }
            if (retryStorageAvailable && (!lastRetryAt || Date.now() - lastRetryAt >= 60000)) {
                try {
                    window.sessionStorage.setItem(retryKey, String(Date.now()));
                } catch (_) {
                    return;
                }
                window.setTimeout(function () {
                    window.location.reload();
                }, 900);
            }
            return;
        }
        if (!recorderQueueSummariesEnabled || !$recorderQueueSummaryRoot.length) {
            return;
        }
        $root.on('click', '[data-ll-recorder-queue-summary-retry]', function () {
            if (!$recorderQueueSummaryRoot.hasClass('has-load-error')) {
                return;
            }
            requestRecorderQueueSummaryBatch({
                resetRetries: true
            });
        });
        $(document).on('visibilitychange.llRecorderQueueSummary', function () {
            if (document.visibilityState === 'hidden') {
                disconnectRecorderQueueSummaryObserver();
                return;
            }
            observeNextRecorderQueueSummaryPlaceholder();
        });
        if (typeof window.IntersectionObserver !== 'function') {
            $(window).on('scroll.llRecorderQueueSummary resize.llRecorderQueueSummary', scheduleRecorderQueueSummaryViewportCheck);
        }
        setRecorderQueueSummaryState('idle');
        if (getRecorderQueueSummaryPlaceholders().length) {
            requestRecorderQueueSummaryBatch();
        }
    }

    function bindRecorderQueueAutosaveInteractions() {
        const $forms = $root.find('[data-ll-recorder-queue-autosave]');
        if (!$forms.length || !ajaxUrl) {
            return;
        }

        $root.addClass('is-recorder-queue-autosave-ready');
        $forms.each(function () {
            const $form = $(this);
            getRecorderQueueAutosaveState($form);
            setRecorderQueueAutosaveStatus($form, '');
        });

        $root.on('input', '[data-ll-recorder-queue-autosave] textarea, [data-ll-recorder-queue-autosave] input[type="text"]', function () {
            scheduleRecorderQueueAutosave($(this).closest('[data-ll-recorder-queue-autosave]'), 650);
        });

        $root.on('change', '[data-ll-recorder-queue-autosave] input, [data-ll-recorder-queue-autosave] textarea, [data-ll-recorder-queue-autosave] select', function () {
            scheduleRecorderQueueAutosave($(this).closest('[data-ll-recorder-queue-autosave]'), 120);
        });

        $root.on('focusout', '[data-ll-recorder-queue-autosave] input, [data-ll-recorder-queue-autosave] textarea, [data-ll-recorder-queue-autosave] select', function () {
            scheduleRecorderQueueAutosave($(this).closest('[data-ll-recorder-queue-autosave]'), 0);
        });

        $root.on('submit', '[data-ll-recorder-queue-autosave]', function (evt) {
            evt.preventDefault();
            saveRecorderQueueAutosaveForm($(this), { force: true });
        });
    }

    function bindSettingsPageInteractions() {
        syncSettingsButtons();
        syncGlobalPrefs();
        renderSettingsQueue();
        bindWordsetEditorInteractions();
        bindRecorderQueueSummaryInteractions();
        bindRecorderQueueAutosaveInteractions();
        scheduleUniformQueueItemWidth();
        $(window).off('resize.llWordsetQueueWidth').on('resize.llWordsetQueueWidth', function () {
            scheduleUniformQueueItemWidth();
        });
    }

    function bindProgressPageInteractions() {
        if (!$progressRoot.length) { return; }
        const preferredTab = readProgressTabPreference();
        if (preferredTab === 'words' || preferredTab === 'categories') {
            analyticsTab = preferredTab;
        }
        setProgressTab(analyticsTab, {
            skipPersist: true,
            skipRender: true
        });
        renderProgressAnalytics();

        if ($progressWordSearchInput.length) {
            $progressWordSearchInput.val(analyticsWordSearchQuery);
        }
        if ($progressCategorySearchInput.length) {
            $progressCategorySearchInput.val(analyticsCategorySearchQuery);
        }

        $root.on('submit', '[data-ll-wordset-progress-reset-form]', function (evt) {
            const message = String($(this).attr('data-confirm') || '').trim();
            if (!message) {
                return;
            }
            if (!window.confirm(message)) {
                evt.preventDefault();
            }
        });

        $root.on('click', '[data-ll-wordset-progress-tab]', function () {
            const tab = String($(this).attr('data-ll-wordset-progress-tab') || '');
            setProgressTab(tab);
        });

        $root.on('keydown', '[data-ll-wordset-progress-tab]', function (evt) {
            const key = String((evt && evt.key) || '');
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(key)) {
                return;
            }
            evt.preventDefault();
            const tabs = $progressTabButtons.toArray();
            const currentIndex = Math.max(0, tabs.indexOf(this));
            let nextIndex = currentIndex;
            if (key === 'Home') {
                nextIndex = 0;
            } else if (key === 'End') {
                nextIndex = tabs.length - 1;
            } else if (key === 'ArrowRight') {
                nextIndex = (currentIndex + 1) % tabs.length;
            } else {
                nextIndex = (currentIndex - 1 + tabs.length) % tabs.length;
            }
            const nextTab = tabs[nextIndex];
            if (!nextTab) {
                return;
            }
            setProgressTab(String($(nextTab).attr('data-ll-wordset-progress-tab') || ''));
            nextTab.focus();
        });

        $root.on('click', '[data-ll-wordset-progress-retry]', function () {
            if (progressWordPageFailed && analyticsTab === 'words' && !isFlashcardOpen) {
                loadMoreProgressWords();
            } else {
                refreshProgressAnalyticsNow();
            }
        });

        $root.on('click', '[data-ll-wordset-progress-gender-toggle]', function (evt) {
            evt.preventDefault();
            const nextMode = isGenderProgressViewActive() ? '' : 'gender';
            setAnalyticsProgressMode(nextMode, {
                preferTab: analyticsTab
            });
        });

        $root.on('keydown', '[data-ll-wordset-progress-gender-toggle]', function (evt) {
            const key = String((evt && evt.key) || '');
            if (key !== 'Enter' && key !== ' ') {
                return;
            }
            evt.preventDefault();
            const nextMode = isGenderProgressViewActive() ? '' : 'gender';
            setAnalyticsProgressMode(nextMode, {
                preferTab: analyticsTab
            });
        });

        $root.on('click', '[data-ll-wordset-progress-kpi-filter]', function () {
            const $button = $(this);
            const key = normalizeSummaryFilter($(this).attr('data-ll-wordset-progress-kpi-filter'));
            if (!key) { return; }
            if (isGenderProgressViewActive()) {
                analyticsProgressMode = '';
                setProgressTableSortDefaults('');
            }
            analyticsSummaryFilter = (analyticsSummaryFilter === key) ? '' : key;
            if (analyticsSummaryFilter) {
                analyticsWordCategoryFilterIds = [];
                Object.keys(analyticsWordColumnFilters).forEach(function (filterKey) {
                    analyticsWordColumnFilters[filterKey] = [];
                });
                renderProgressWordColumnFilterOptions();
                renderProgressCategoryFilterOptions();
            }
            clearProgressSelection();
            renderProgressSummary();
            renderProgressFilterTriggerStates();
            setProgressTab('words', { skipRender: true });
            triggerProgressKpiFeedback($button);
            triggerProgressWordFilterAnimation();
            scheduleProgressWordTableRender({ showLoading: false, selectFiltered: true });
        });

        $root.on('input', '[data-ll-wordset-progress-search]', function () {
            analyticsWordSearchQuery = String($(this).val() || '');
            clearProgressSelection();
            renderProgressWordColumnFilterOptions();
            renderProgressCategoryFilterOptions();
            renderProgressFilterTriggerStates();
            scheduleProgressWordTableRender({ showLoading: true, selectFiltered: true });
        });

        $root.on('input', '[data-ll-wordset-progress-category-search]', function () {
            analyticsCategorySearchQuery = String($(this).val() || '');
            scheduleProgressCategoryTableRender({ showLoading: true });
        });

        $root.on('click', '[data-ll-wordset-progress-filter-trigger]', function (evt) {
            evt.preventDefault();
            evt.stopPropagation();
            toggleProgressFilterPop($(this).attr('data-ll-wordset-progress-filter-trigger'));
        });

        $root.on('change', '[data-ll-wordset-progress-column-filter-check]', function () {
            const key = String($(this).attr('data-ll-wordset-progress-column-filter-check') || '');
            if (!Object.prototype.hasOwnProperty.call(analyticsWordColumnFilters, key)) {
                return;
            }
            const selected = [];
            $root.find('[data-ll-wordset-progress-column-filter-check="' + key + '"]:checked').each(function () {
                const value = String($(this).attr('data-ll-wordset-progress-filter-value') || '').trim();
                if (value) {
                    selected.push(value);
                }
            });
            analyticsWordColumnFilters[key] = normalizeFilterSelectionList(selected);
            clearProgressSelection();
            renderProgressWordColumnFilterOptions();
            renderProgressCategoryFilterOptions();
            renderProgressFilterTriggerStates();
            scheduleProgressWordTableRender({ showLoading: false, selectFiltered: true });
        });

        $root.on('change', '[data-ll-wordset-progress-category-filter-check]', function () {
            const selected = [];
            $root.find('[data-ll-wordset-progress-category-filter-check]:checked').each(function () {
                const cid = parseInt($(this).attr('data-ll-wordset-progress-category-filter-check'), 10) || 0;
                if (cid > 0) {
                    selected.push(cid);
                }
            });
            analyticsWordCategoryFilterIds = uniqueIntList(selected);
            clearProgressSelection();
            renderProgressWordColumnFilterOptions();
            renderProgressCategoryFilterOptions();
            renderProgressFilterTriggerStates();
            scheduleProgressWordTableRender({ showLoading: false, selectFiltered: true });
        });

        $root.on('click', '[data-ll-wordset-progress-clear-filters]', function (evt) {
            evt.preventDefault();
            closeProgressFilterPops('');
            resetProgressTableFilters();
            renderProgressSummary();
            renderProgressWordColumnFilterOptions();
            renderProgressCategoryFilterOptions();
            renderProgressFilterTriggerStates();
            triggerProgressWordFilterAnimation();
            scheduleProgressWordTableRender({ showLoading: false, selectFiltered: true });
        });

        $root.on('change', '[data-ll-wordset-progress-select-all]', function () {
            const value = String($(this).val() || '');
            $(this).val('');
            if ($(this).prop('disabled')) { return; }
            selectProgressWordGroup(value);
        });

        $root.on('click', '[data-ll-wordset-progress-selection-clear]', function (evt) {
            evt.preventDefault();
            clearProgressSelection();
            renderProgressWordTable();
        });

        $root.on('click', '[data-ll-wordset-progress-words-load-more]', function (evt) {
            evt.preventDefault();
            loadMoreProgressWords();
        });

        $root.on('click', '[data-ll-wordset-progress-selection-mode]', function (evt) {
            evt.preventDefault();
            const mode = normalizeMode($(this).attr('data-mode') || '');
            if (!mode || progressSelectionLaunchBusy || $(this).prop('disabled')) {
                return;
            }
            launchProgressSelectionMode(mode);
        });

        $root.on('click', '[data-ll-wordset-progress-launch-retry]', function (evt) {
            evt.preventDefault();
            const retrySpec = progressSelectionLaunchRetrySpec;
            if (progressSelectionLaunchBusy || !progressSelectionLaunchSpecIsCurrent(retrySpec)) {
                cancelProgressSelectionLaunch();
                refreshProgressSelectionLaunchControls();
                return;
            }
            startProgressAllFilteredSelectionLaunch(retrySpec);
        });

        $root.on('click', '[data-ll-wordset-progress-sort]', function () {
            const key = String($(this).attr('data-ll-wordset-progress-sort') || '');
            if (['word', 'category', 'part_of_speech', 'status', 'difficulty', 'seen', 'wrong', 'last'].indexOf(key) === -1) {
                return;
            }
            if (analyticsWordSort.key !== key) {
                analyticsWordSort.key = key;
                analyticsWordSort.direction = (key === 'difficulty' || key === 'seen' || key === 'wrong' || key === 'last') ? 'desc' : 'asc';
            } else {
                analyticsWordSort.direction = analyticsWordSort.direction === 'asc' ? 'desc' : 'asc';
            }
            renderProgressSortState();
            scheduleProgressWordTableRender({ showLoading: false });
        });

        $root.on('click', '[data-ll-wordset-progress-category-sort]', function () {
            const key = String($(this).attr('data-ll-wordset-progress-category-sort') || '');
            if (['category', 'progress', 'activity', 'last'].indexOf(key) === -1) {
                return;
            }
            if (analyticsCategorySort.key !== key) {
                analyticsCategorySort.key = key;
                analyticsCategorySort.direction = (key === 'category') ? 'asc' : 'desc';
            } else {
                analyticsCategorySort.direction = analyticsCategorySort.direction === 'asc' ? 'desc' : 'asc';
            }
            renderProgressCategorySortState();
            scheduleProgressCategoryTableRender({ showLoading: false });
        });

        $root.on('keydown', function (evt) {
            if ((evt && evt.key) === 'Escape') {
                closeProgressFilterPops('');
            }
        });

        $(window)
            .off('resize.llWordsetProgressFiltersPosition scroll.llWordsetProgressFiltersPosition')
            .on('resize.llWordsetProgressFiltersPosition scroll.llWordsetProgressFiltersPosition', function () {
                positionOpenProgressFilterPop();
            });

        $(window)
            .off('load.llWordsetProgressStickyHeader resize.llWordsetProgressStickyHeader scroll.llWordsetProgressStickyHeader orientationchange.llWordsetProgressStickyHeader')
            .on('load.llWordsetProgressStickyHeader resize.llWordsetProgressStickyHeader scroll.llWordsetProgressStickyHeader orientationchange.llWordsetProgressStickyHeader', function () {
                scheduleProgressTableStickyHeaderOffsetUpdate();
                scheduleProgressWordsAutoLoadCheck(80);
            });

        $(window)
            .off('resize.llWordsetProgressLegend orientationchange.llWordsetProgressLegend')
            .on('resize.llWordsetProgressLegend orientationchange.llWordsetProgressLegend', function () {
                renderProgressLegendState(hasProgressPartOfSpeechData());
            });

        if ($progressTableWraps.length) {
            $progressTableWraps
                .off('scroll.llWordsetProgressFiltersPosition')
                .on('scroll.llWordsetProgressFiltersPosition', function () {
                    positionOpenProgressFilterPop();
                    scheduleProgressWordsAutoLoadCheck(80);
                });
        }

        $(document).on('click.llWordsetProgressFilters', function (evt) {
            const $target = $(evt.target);
            if ($target.closest('[data-ll-wordset-progress-filter-pop]').length) { return; }
            if ($target.closest('[data-ll-wordset-progress-filter-trigger]').length) { return; }
            closeProgressFilterPops('');
        });

        $root.on('click', '[data-ll-wordset-progress-word-star]', function () {
            const wordId = parseInt($(this).attr('data-ll-wordset-progress-word-star'), 10) || 0;
            if (!wordId) { return; }
            const change = { wordId, starred: !isWordStarred(wordId) };
            window.LLToolsStarSave.fromButton(this, [change], { ajaxUrl, nonce }, i18n.saveError, () => {
                $(document).trigger('lltools:star-changed', [change]);
            });
        });

        $root.on('click', '[data-ll-wordset-progress-word-audio]', function (evt) {
            evt.preventDefault();
            evt.stopPropagation();
            handleProgressWordAudioClick(this);
        });

        $(document).on('lltools:flashcard-opened.llWordsetProgress', function () {
            isFlashcardOpen = true;
            pendingSummaryRefreshAfterClose = false;
            if (analyticsTimer && !(analyticsTimerOptions && analyticsTimerOptions.allowWhileFlashcardOpen)) {
                deferProgressAnalyticsRefreshUntilClose(analyticsTimerOptions || {});
            }
        });

        $(document).on('lltools:flashcard-closed.llWordsetProgress', function () {
            isFlashcardOpen = false;
            flushDeferredProgressAnalyticsRefresh();
        });

        $(document).on('lltools:progress-updated.llWordsetProgress', function () {
            invalidateProgressWordIdsSnapshot();
            // Server-acknowledged rounds should update the Progress view even
            // when its activity modal is still open above the page.
            scheduleProgressAnalyticsRefresh(220, {
                silent: true,
                allowWhileFlashcardOpen: true
            });
        });

        $(window).on('focus.llWordsetProgressFreshness pageshow.llWordsetProgressFreshness', function () {
            refreshProgressAnalyticsIfStale(PROGRESS_ANALYTICS_RETURN_REFRESH_MS);
        });
        $(document).on('visibilitychange.llWordsetProgressFreshness', function () {
            if (document.visibilityState === 'visible') {
                refreshProgressAnalyticsIfStale(PROGRESS_ANALYTICS_RETURN_REFRESH_MS);
            }
        });
        scheduleProgressAnalyticsFreshnessCheck(PROGRESS_ANALYTICS_IDLE_REFRESH_MS);

        const hasBootstrapAnalytics = (Array.isArray(analytics.words) && analytics.words.length > 0)
            || (Array.isArray(analytics.categories) && analytics.categories.length > 0);
        scheduleProgressTableStickyHeaderOffsetUpdate();
        if (hasBootstrapAnalytics) {
            scheduleProgressAnalyticsRefresh(120, { silent: true });
        } else {
            refreshProgressAnalyticsNow();
        }
    }

    $(window).off('resize.llWordsetTextPreviewFit').on('resize.llWordsetTextPreviewFit', function () {
        scheduleWordsetTextPreviewRefit(80);
    });

    scheduleWordsetTextPreviewRefit(0);
    if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
        document.fonts.ready
            .then(function () {
                scheduleWordsetTextPreviewRefit(0);
            })
            .catch(function () { /* no-op */ });
    }

    bindCopyTargetInteractions();

    $(document).on('lltools:star-changed.llWordsetPage', function (_evt, detail) {
        applyExternalStarChange(detail);
    });
    if (view === 'main') {
        document.addEventListener('lltools:stars-saved', () => {
            if (isFlashcardOpen) pendingSummaryRefreshAfterClose = true;
            else refreshSummaryCounts({ animate: false, deferVisibleCategoryProgress: true });
        });
    }

    $(document)
        .off('click.llWordsetFlashcardLaunch', '#ll-tools-close-flashcard')
        .on('click.llWordsetFlashcardLaunch', '#ll-tools-close-flashcard', function () {
            cancelFlashcardLaunch();
        })
        .off('lltools:flashcard-closed.llWordsetFlashcardLaunch')
        .on('lltools:flashcard-closed.llWordsetFlashcardLaunch', function () {
            cancelFlashcardLaunch();
        });

    if (view === 'main') {
        setWordsetCardProgressLoadingState(cardProgressInitialLoading);
        setSummaryMetricsLoadingState(summaryMetricsLoading);
        syncAllWordsetCardProgressSegmentVisualState();
        bindSettingsControls();
        bindMainInteractions();
        bindLazyCards();
        // Reuse the normal bounded learning planner, without modifying the
        // learner's saved selection, filters or curriculum rotation.
        const learnAfterGame = function (played) {
            const eligible = getVisibleCategoryIds().filter(id =>
                categoryIdIsLaunchable(id) && categorySupportsMode('learning', id));
            if (!eligible.length) return;
            const next = eligible.find(id => !played.includes(id)) || eligible[0];
            launchSelectionMode('learning', {
                categoryIds: isLoggedIn ? eligible : [next],
                source: 'wordset_game_learning',
                ignoreSelectionFilters: true,
                learnNewFromGame: true
            });
        };
        window.addEventListener('lltools:game-learn', function (event) {
            if (event.detail?.wordsetId === wordsetId) learnAfterGame(uniqueIntList(event.detail.categoryIds || []));
        });
        const fromGame = /^#ll-learn-new(?:=(\d+))?$/.exec(window.location.hash);
        if (fromGame) {
            window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
            // The theme can print the deferred quiz template after this footer script.
            // Wait until the loader and its template are available before reserving a launch.
            const startLearning = () => learnAfterGame(fromGame[1] ? [Number(fromGame[1])] : []);
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', startLearning, {once: true});
            } else {
                startLearning();
            }
        }
        refreshSummaryCounts({
            animate: false,
            deferVisibleCategoryProgress: false,
            syncAllCategoryProgressImmediately: true
        });
    }

    if (view === 'hidden-categories') {
        bindHiddenPageInteractions();
    }

    if (view === 'progress') {
        bindProgressPageInteractions();
    }

    if (view === 'settings') {
        bindSettingsControls();
        bindSettingsPageInteractions();
    }

    if ((view === 'games' || cfg.games?.directPictureGame) && window.LLWordsetGames && typeof window.LLWordsetGames.init === 'function') {
        window.LLWordsetGames.init($root[0], cfg);
    }

    if (view === 'classes') {
        bindTeacherClassesInteractions();
    }

    if (view === 'main') {
        refreshRecommendation({ forceRefresh: false });
    }

    if (view === 'settings' && $settingsQueueList.length) {
        refreshRecommendation({ forceRefresh: false });
    }
})(jQuery);
