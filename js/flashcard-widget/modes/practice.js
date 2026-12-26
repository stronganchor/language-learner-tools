(function (root) {
    'use strict';

    root.LLFlashcards = root.LLFlashcards || {};
    root.LLFlashcards.Modes = root.LLFlashcards.Modes || {};

    const State = (root.LLFlashcards.State = root.LLFlashcards.State || {});
    const Selection = (root.LLFlashcards.Selection = root.LLFlashcards.Selection || {});
    const FlashcardOptions = root.FlashcardOptions || {};
    const Results = (root.LLFlashcards.Results = root.LLFlashcards.Results || {});
    const Util = (root.LLFlashcards.Util = root.LLFlashcards.Util || {});
    const STATES = State.STATES || {};
    const PRACTICE_PROMPT_ORDER = ['question', 'isolation', 'introduction', 'sentence', 'in-sentence'];
    const PRACTICE_CATEGORY_PREFETCH_BATCH_SIZE = 2;
    const PRACTICE_CATEGORY_PREFETCH_TRIGGER_ROUND = 2;
    const PRACTICE_CATEGORY_RECOVERY_MAX_BATCHES = 3;
    const pendingCategoryLoads = {};
    let practiceSessionGeneration = 0;

    function normalizeStarMode(mode) {
        const val = (mode || '').toString();
        return (val === 'only' || val === 'normal' || val === 'weighted') ? val : 'normal';
    }

    function getSessionWordIds() {
        const data = root.llToolsFlashcardsData || {};
        const raw = Array.isArray(data.sessionWordIds)
            ? data.sessionWordIds
            : (Array.isArray(data.session_word_ids) ? data.session_word_ids : []);
        return raw
            .map(function (id) { return parseInt(id, 10) || 0; })
            .filter(function (id) { return id > 0; });
    }

    function hasSessionWordFilter() {
        return getSessionWordIds().length > 0;
    }

    function getPracticeCategoryPrefetchBatchSize() {
        return hasSessionWordFilter() ? 4 : PRACTICE_CATEGORY_PREFETCH_BATCH_SIZE;
    }

    function getPracticeCategoryPrefetchTriggerRound() {
        return hasSessionWordFilter() ? 1 : PRACTICE_CATEGORY_PREFETCH_TRIGGER_ROUND;
    }

    function getPracticeCategoryLoadedFloor() {
        return hasSessionWordFilter() ? 2 : 1;
    }

    function getWordsetCacheKey() {
        const data = root.llToolsFlashcardsData || {};
        const ws = (typeof data.wordset !== 'undefined') ? data.wordset : '';
        const fallback = (typeof data.wordsetFallback === 'undefined') ? true : !!data.wordsetFallback;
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

    function getCategoryCacheKey(categoryName) {
        return getWordsetCacheKey() + '::' + String(categoryName || '');
    }

    function getCategoryLoadDeadlineMs() {
        const data = root.llToolsFlashcardsData || {};
        const tuning = (data.preloadTuning && typeof data.preloadTuning === 'object')
            ? data.preloadTuning
            : {};
        const parsed = parseInt(tuning.categoryAjaxTimeoutMs, 10);
        const requestTimeoutMs = Number.isFinite(parsed)
            ? Math.max(250, Math.min(120000, parsed))
            : 30000;

        // Let the loader's own AJAX timeout settle first, then release any
        // compatibility poll/callback that did not observe that settlement.
        return Math.min(120500, requestTimeoutMs + 250);
    }

    function isCategoryLoaded(categoryName, loader) {
        const name = String(categoryName || '');
        if (!name) {
            return false;
        }
        const api = loader || root.FlashcardLoader;
        if (api && typeof api.isCategoryLoaded === 'function') {
            return !!api.isCategoryLoaded(name);
        }
        const rows = State.wordsByCategory && State.wordsByCategory[name];
        if (Array.isArray(rows) && rows.length > 0) {
            return true;
        }
        const loaded = api && Array.isArray(api.loadedCategories) ? api.loadedCategories : [];
        const key = getCategoryCacheKey(name);
        return loaded.indexOf(key) !== -1 || loaded.indexOf(name) !== -1;
    }

    function isCategoryLoading(categoryName, loader) {
        const name = String(categoryName || '').trim();
        const api = loader || root.FlashcardLoader;
        if (!name || !api) {
            return false;
        }
        if (typeof api.isCategoryLoading === 'function') {
            return !!api.isCategoryLoading(name);
        }
        return false;
    }

    function getRemainingCategoryOrder() {
        const completed = (State.completedCategories && typeof State.completedCategories === 'object')
            ? State.completedCategories
            : {};
        const seen = {};
        const ordered = [];
        const sources = [
            Array.isArray(State.categoryNames) ? State.categoryNames : [],
            Array.isArray(State.initialCategoryNames) ? State.initialCategoryNames : []
        ];

        sources.forEach(function (list) {
            (Array.isArray(list) ? list : []).forEach(function (rawName) {
                const name = String(rawName || '').trim();
                if (!name || seen[name] || completed[name]) {
                    return;
                }
                seen[name] = true;
                ordered.push(name);
            });
        });

        return ordered;
    }

    function clearPendingCategoryLoads() {
        Object.keys(pendingCategoryLoads).forEach(function (key) {
            delete pendingCategoryLoads[key];
        });
    }

    function queueCategoryLoad(categoryName, loader) {
        const name = String(categoryName || '').trim();
        const api = loader || root.FlashcardLoader;
        if (!name || !api || typeof api.loadResourcesForCategory !== 'function') {
            return Promise.resolve('');
        }

        const cacheKey = getCategoryCacheKey(name);
        if (pendingCategoryLoads[cacheKey]) {
            return pendingCategoryLoads[cacheKey];
        }
        if (isCategoryLoaded(name, api)) {
            return Promise.resolve(cacheKey);
        }
        if (isCategoryLoading(name, api)) {
            let waitForInFlight;
            waitForInFlight = new Promise(function (resolve) {
                let settled = false;
                let pollTimer = 0;
                let deadlineTimer = 0;
                const finish = function () {
                    if (settled) {
                        return;
                    }
                    settled = true;
                    if (pollTimer) {
                        root.clearTimeout(pollTimer);
                    }
                    root.clearTimeout(deadlineTimer);
                    resolve(cacheKey);
                };
                deadlineTimer = root.setTimeout(function () {
                    finish();
                }, getCategoryLoadDeadlineMs());
                const poll = function () {
                    if (isCategoryLoaded(name, api) || !isCategoryLoading(name, api)) {
                        finish();
                        return;
                    }
                    pollTimer = root.setTimeout(poll, 80);
                };
                poll();
            }).finally(function () {
                if (pendingCategoryLoads[cacheKey] === waitForInFlight) {
                    delete pendingCategoryLoads[cacheKey];
                }
            });
            pendingCategoryLoads[cacheKey] = waitForInFlight;
            return waitForInFlight;
        }

        let promise;
        promise = new Promise(function (resolve) {
            let settled = false;
            let deadlineTimer = 0;
            const finish = function () {
                if (settled) {
                    return;
                }
                settled = true;
                root.clearTimeout(deadlineTimer);
                resolve(cacheKey);
            };
            deadlineTimer = root.setTimeout(function () {
                finish();
            }, getCategoryLoadDeadlineMs());
            try {
                const loadResult = api.loadResourcesForCategory(name, function () {
                    finish();
                }, { earlyCallback: true });
                if (loadResult && typeof loadResult.then === 'function') {
                    Promise.resolve(loadResult).then(function (result) {
                        if (
                            isCategoryLoaded(name, api)
                            || (result && (
                                result.success === false
                                || result.cancelled === true
                                || result.stale === true
                            ))
                        ) {
                            finish();
                        }
                    }).catch(finish);
                }
            } catch (_) {
                finish();
            }
        }).finally(function () {
            if (pendingCategoryLoads[cacheKey] === promise) {
                delete pendingCategoryLoads[cacheKey];
            }
        });

        pendingCategoryLoads[cacheKey] = promise;
        return promise;
    }

    function getPendingCategoryNames(loader) {
        const api = loader || root.FlashcardLoader;
        return getRemainingCategoryOrder().filter(function (categoryName) {
            return !isCategoryLoaded(categoryName, api);
        });
    }

    function hasPendingOrUnloadedCategories(loader) {
        if (Object.keys(pendingCategoryLoads).length > 0) {
            return true;
        }
        const pendingNames = getPendingCategoryNames(loader);
        if (pendingNames.length > 0) {
            return true;
        }
        return getRemainingCategoryOrder().some(function (categoryName) {
            return isCategoryLoading(categoryName, loader);
        });
    }

    function maybeQueueCategoryPrefetch(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const loader = opts.loader || root.FlashcardLoader;
        if (!loader || typeof loader.loadResourcesForCategory !== 'function') {
            return Promise.resolve([]);
        }

        const pendingNames = getPendingCategoryNames(loader);
        if (!pendingNames.length) {
            return Promise.resolve([]);
        }

        const loadedRemainingCount = getRemainingCategoryOrder().filter(function (categoryName) {
            return isCategoryLoaded(categoryName, loader);
        }).length;
        const roundsInCurrentCategory = Math.max(0, parseInt(State.currentCategoryRoundCount, 10) || 0);
        const shouldQueue = !!opts.force ||
            loadedRemainingCount <= getPracticeCategoryLoadedFloor() ||
            roundsInCurrentCategory >= getPracticeCategoryPrefetchTriggerRound();

        if (!shouldQueue) {
            return Promise.resolve([]);
        }

        const count = Math.max(1, parseInt(opts.count, 10) || getPracticeCategoryPrefetchBatchSize());
        const promises = pendingNames.slice(0, count).map(function (categoryName) {
            return queueCategoryLoad(categoryName, loader);
        });
        return Promise.all(promises).catch(function () {
            return [];
        });
    }

    function waitForPendingCategories(loader, isCurrent) {
        const requestIsCurrent = typeof isCurrent === 'function'
            ? isCurrent
            : function () { return true; };
        const attempted = {};
        const batchSize = getPracticeCategoryPrefetchBatchSize();

        const hasLoadedWords = function () {
            return Object.keys(attempted).some(function (categoryName) {
                const rows = State.wordsByCategory && State.wordsByCategory[categoryName];
                return Array.isArray(rows) && rows.length > 0;
            });
        };

        const runBatch = function (batchNumber) {
            if (!requestIsCurrent()) {
                return Promise.resolve(false);
            }
            if (hasLoadedWords()) {
                return Promise.resolve(true);
            }
            if (batchNumber >= PRACTICE_CATEGORY_RECOVERY_MAX_BATCHES) {
                return Promise.resolve(false);
            }

            const categoryNames = getPendingCategoryNames(loader).filter(function (categoryName) {
                return !attempted[categoryName];
            }).slice(0, batchSize);
            if (!categoryNames.length) {
                return Promise.resolve(false);
            }

            const pending = categoryNames.map(function (categoryName) {
                attempted[categoryName] = true;
                return queueCategoryLoad(categoryName, loader);
            });
            return Promise.all(pending).catch(function () {
                return [];
            }).then(function () {
                if (hasLoadedWords()) {
                    return true;
                }
                return runBatch(batchNumber + 1);
            });
        };

        return runBatch(0);
    }

    function canStartDeferredPracticeRound(expectedGeneration, expectedWordsetKey) {
        if (
            expectedGeneration !== practiceSessionGeneration
            || expectedWordsetKey !== getWordsetCacheKey()
            || !State.widgetActive
            || State.abortAllOperations
            || State.isLearningMode
            || State.isListeningMode
            || State.isGenderMode
            || State.isSelfCheckMode
        ) {
            return false;
        }
        if (typeof State.is === 'function' && (
            State.is(STATES.SHOWING_QUESTION) ||
            State.is(STATES.PROCESSING_ANSWER) ||
            State.is(STATES.SHOWING_RESULTS) ||
            State.is(STATES.CLOSING)
        )) {
            return false;
        }
        if (typeof State.canStartQuizRound === 'function') {
            return State.canStartQuizRound();
        }
        return true;
    }

    function getStarredLookup() {
        const prefs = root.llToolsStudyPrefs || {};
        const ids = Array.isArray(prefs.starredWordIds) ? prefs.starredWordIds : [];
        const map = {};
        ids.forEach(function (id) {
            const n = parseInt(id, 10);
            if (n > 0) { map[n] = true; }
        });
        return map;
    }

    function getStarMode() {
        if (State && State.starModeOverride) {
            return normalizeStarMode(State.starModeOverride);
        }
        const prefs = root.llToolsStudyPrefs || {};
        const modeFromPrefs = prefs.starMode || prefs.star_mode;
        const modeFromFlash = (root.llToolsFlashcardsData && (root.llToolsFlashcardsData.starMode || root.llToolsFlashcardsData.star_mode)) || null;
        const mode = modeFromPrefs || modeFromFlash || 'normal';
        return normalizeStarMode(mode);
    }

    function isStarred(wordId) {
        if (!wordId) { return false; }
        const lookup = getStarredLookup();
        return !!lookup[wordId];
    }

    function findWordAndCategoryById(wordId) {
        if (!wordId || !State || !State.wordsByCategory) return null;
        const idStr = String(wordId);
        for (const catName in State.wordsByCategory) {
            if (!Object.prototype.hasOwnProperty.call(State.wordsByCategory, catName)) continue;
            const list = State.wordsByCategory[catName];
            if (!Array.isArray(list)) continue;
            const word = list.find(function (w) { return String(w.id) === idStr; });
            if (word) {
                return { word, categoryName: catName };
            }
        }
        return null;
    }

    function normalizeRecordingType(type) {
        return String(type || '')
            .trim()
            .toLowerCase()
            .replace(/[\s_]+/g, '-')
            .replace(/[^a-z0-9-]/g, '');
    }

    function isUserLoggedIn() {
        const data = root.llToolsFlashcardsData || {};
        return !!data.isUserLoggedIn;
    }

    function canUseTrackedPracticeProgress() {
        if (isUserLoggedIn()) {
            return true;
        }
        const tracker = root.LLFlashcards && root.LLFlashcards.ProgressTracker;
        return !!(tracker && typeof tracker.canPersistLocally === 'function' && tracker.canPersistLocally());
    }

    function sortRecordingTypes(types) {
        const seen = {};
        const extras = [];
        PRACTICE_PROMPT_ORDER.forEach(function (type) {
            const key = normalizeRecordingType(type);
            if (key) {
                seen[key] = false;
            }
        });

        (Array.isArray(types) ? types : []).forEach(function (type) {
            const key = normalizeRecordingType(type);
            if (!key || Object.prototype.hasOwnProperty.call(seen, key) && seen[key] === true) {
                return;
            }
            if (Object.prototype.hasOwnProperty.call(seen, key)) {
                seen[key] = true;
                return;
            }
            if (extras.indexOf(key) === -1) {
                extras.push(key);
            }
        });

        const ordered = [];
        PRACTICE_PROMPT_ORDER.forEach(function (type) {
            const key = normalizeRecordingType(type);
            if (key && seen[key] === true) {
                ordered.push(key);
            }
        });
        extras.sort();
        return ordered.concat(extras);
    }

    function getAvailableRecordingTypes(word) {
        if (!word || typeof word !== 'object') {
            return [];
        }

        const explicit = Array.isArray(word.practice_recording_types)
            ? word.practice_recording_types
            : [];
        if (explicit.length) {
            return sortRecordingTypes(explicit);
        }

        const files = Array.isArray(word.audio_files) ? word.audio_files : [];
        const collected = files.map(function (entry) {
            return entry && entry.recording_type;
        });
        return sortRecordingTypes(collected);
    }

    function getCorrectRecordingTypes(word) {
        if (!word || typeof word !== 'object' || !Array.isArray(word.practice_correct_recording_types)) {
            return [];
        }
        return sortRecordingTypes(word.practice_correct_recording_types);
    }

    function setCorrectRecordingTypes(word, types) {
        if (!word || typeof word !== 'object') {
            return;
        }
        word.practice_correct_recording_types = sortRecordingTypes(types);
    }

    function getPracticeExposureCount(word) {
        if (!word || typeof word !== 'object') {
            return 0;
        }

        const raw = parseInt(word.practice_exposure_count, 10);
        return Number.isFinite(raw) && raw > 0 ? raw : 0;
    }

    function normalizeRecordingTypesInOrder(types) {
        const seen = {};
        const ordered = [];

        (Array.isArray(types) ? types : []).forEach(function (type) {
            const key = normalizeRecordingType(type);
            if (!key || seen[key]) {
                return;
            }
            seen[key] = true;
            ordered.push(key);
        });

        return ordered;
    }

    function getRecordingTextForType(word, recordingType) {
        const key = normalizeRecordingType(recordingType);
        if (!word || typeof word !== 'object' || !key) {
            return '';
        }

        const textMap = (word.recording_texts_by_type && typeof word.recording_texts_by_type === 'object')
            ? word.recording_texts_by_type
            : null;
        if (textMap) {
            const entries = Object.keys(textMap);
            for (let i = 0; i < entries.length; i += 1) {
                const entryKey = normalizeRecordingType(entries[i]);
                if (entryKey === key) {
                    return String(textMap[entries[i]] || '').trim();
                }
            }
        }

        const files = Array.isArray(word.audio_files) ? word.audio_files : [];
        for (let i = 0; i < files.length; i += 1) {
            const entry = files[i] || {};
            if (normalizeRecordingType(entry.recording_type) !== key) {
                continue;
            }
            return String(entry.recording_text || '').trim();
        }

        return '';
    }

    function selectAudioEntryForTypes(word, preferredTypes) {
        if (!word || typeof word !== 'object') {
            return null;
        }

        const files = Array.isArray(word.audio_files) ? word.audio_files : [];
        const orderedTypes = normalizeRecordingTypesInOrder(preferredTypes);
        const preferredSpeaker = parseInt(word.preferred_speaker_user_id, 10) || 0;
        const hasUrl = function (entry) {
            return !!(entry && typeof entry.url === 'string' && entry.url.trim() !== '');
        };

        for (let i = 0; i < orderedTypes.length; i += 1) {
            const key = orderedTypes[i];

            if (preferredSpeaker > 0) {
                const sameSpeaker = files.find(function (entry) {
                    return hasUrl(entry)
                        && normalizeRecordingType(entry.recording_type) === key
                        && (parseInt(entry.speaker_user_id, 10) || 0) === preferredSpeaker;
                });
                if (sameSpeaker) {
                    return {
                        type: key,
                        url: String(sameSpeaker.url).trim(),
                        recordingText: String(sameSpeaker.recording_text || '').trim()
                    };
                }
            }

            const anySpeaker = files.find(function (entry) {
                return hasUrl(entry) && normalizeRecordingType(entry.recording_type) === key;
            });
            if (anySpeaker) {
                return {
                    type: key,
                    url: String(anySpeaker.url).trim(),
                    recordingText: String(anySpeaker.recording_text || '').trim()
                };
            }
        }

        const fallback = files.find(hasUrl);
        if (fallback) {
            return {
                type: normalizeRecordingType(fallback.recording_type) || (orderedTypes[0] || ''),
                url: String(fallback.url).trim(),
                recordingText: String(fallback.recording_text || '').trim()
            };
        }

        const directAudio = typeof word.audio === 'string' ? word.audio.trim() : '';
        if (!directAudio) {
            return null;
        }

        const fallbackType = orderedTypes[0] || '';
        return {
            type: fallbackType,
            url: directAudio,
            recordingText: getRecordingTextForType(word, fallbackType)
        };
    }

    function resolvePracticePromptAudio(word) {
        const availableTypes = getAvailableRecordingTypes(word);
        const correctTypes = canUseTrackedPracticeProgress() ? getCorrectRecordingTypes(word) : [];
        let selectedType = '';

        if (canUseTrackedPracticeProgress() && availableTypes.length) {
            const progressIndex = Math.max(getPracticeExposureCount(word), correctTypes.length);
            selectedType = availableTypes[progressIndex % availableTypes.length] || '';
        }

        if (!selectedType && canUseTrackedPracticeProgress()) {
            selectedType = availableTypes.find(function (type) {
                return correctTypes.indexOf(type) === -1;
            }) || '';
        }

        if (!selectedType) {
            selectedType = PRACTICE_PROMPT_ORDER.find(function (type) {
                return availableTypes.indexOf(type) !== -1;
            }) || availableTypes[0] || '';
        }

        const preferredOrder = [];
        if (selectedType) {
            preferredOrder.push(selectedType);
        }
        availableTypes.forEach(function (type) {
            if (preferredOrder.indexOf(type) === -1) {
                preferredOrder.push(type);
            }
        });

        const entry = selectAudioEntryForTypes(word, preferredOrder);
        if (entry && entry.type) {
            selectedType = entry.type;
        }

        return {
            selectedType: selectedType,
            entry: entry
        };
    }

    function markRecordingTypeCorrect(word) {
        const type = normalizeRecordingType(word && word.__practiceRecordingType);
        if (!word || !type) {
            return;
        }

        const correctTypes = getCorrectRecordingTypes(word);
        if (correctTypes.indexOf(type) === -1) {
            correctTypes.push(type);
            setCorrectRecordingTypes(word, correctTypes);
        }
    }

    function initialize() {
        practiceSessionGeneration += 1;
        State.isLearningMode = false;
        State.isListeningMode = false;
        State.completedCategories = {};
        State.categoryRepetitionQueues = {};
        State.practiceForcedReplays = {};
        clearPendingCategoryLoads();
        return true;
    }

    function queueForRepetition(targetWord, options) {
        const categoryName = State.currentCategoryName;
        if (!categoryName || !targetWord) return;
        const queue = (State.categoryRepetitionQueues[categoryName] = State.categoryRepetitionQueues[categoryName] || []);
        const force = !!(options && options.force);

        const existing = queue.find(item => String(item.wordData.id) === String(targetWord.id));
        if (existing && (!force || existing.replayGap)) return;
        // Optional weighted-star replays are limited to two plays per target.
        if (!force && (State.starPlayCounts?.[targetWord.id] || 0) >= 2) return;

        const maxGap = force ? 4 : 3;
        const gap = typeof Util.randomInt === 'function' ? Util.randomInt(2, maxGap) : 2 + Math.floor(Math.random() * (maxGap - 1));
        if (force) {
            // Several wrong taps and the eventual correct tap belong to one round.
            // A miss on the replay itself schedules a new gap.
            const entry = existing || { wordData: targetWord };
            entry.forceReplay = true;
            entry.needsCleanReplay = true;
            entry.replayGap = gap;
            entry.interveningWordIds = [];
            if (!existing) queue.push(entry);
            State.practiceForcedReplays = State.practiceForcedReplays || {};
            State.practiceForcedReplays[targetWord.id] = 1;
            return;
        }
        const base = State.categoryRoundCount[categoryName] || 0;
        queue.push({
            wordData: targetWord,
            reappearRound: base + gap,
            forceReplay: false,
            needsCleanReplay: false
        });
    }

    function onCorrectAnswer(ctx) {
        if (!ctx || !ctx.targetWord) return;
        markRecordingTypeCorrect(ctx.targetWord);
        if (Object.keys(State.practiceForcedReplays || {}).length) {
            const answeredId = String(ctx.targetWord.id);
            Object.values(State.categoryRepetitionQueues).forEach(function (queue) {
                queue.forEach(function (entry) {
                    const ids = entry.interveningWordIds;
                    if (ids && ids.length < entry.replayGap && String(entry.wordData.id) !== answeredId && !ids.includes(answeredId)) {
                        ids.push(answeredId);
                    }
                });
            });
        }
        if (State.wrongIndexes.length === 0) return;
        queueForRepetition(ctx.targetWord, { force: true });
    }

    function onWrongAnswer(ctx) {
        if (!ctx || !ctx.targetWord) return;
        queueForRepetition(ctx.targetWord, { force: true });
    }

    function onFirstRoundStart() {
        maybeQueueCategoryPrefetch({
            loader: root.FlashcardLoader
        });
        return true;
    }

    function selectTargetWord(ctx) {
        const picked = Selection.selectTargetWordAndCategory({
            hasLogicalSessionContinuation: !!(ctx && ctx.hasLogicalSessionContinuation)
        });
        const targetCategoryName = (picked && picked.__categoryName)
            ? String(picked.__categoryName)
            : State.currentCategoryName;
        FlashcardOptions.calculateNumberOfOptions(
            State.wrongIndexes,
            State.isFirstRound,
            targetCategoryName,
            picked
        );
        const starMode = getStarMode();
        if (picked && starMode === 'weighted' && isStarred(picked.id)) {
            queueForRepetition(picked);
        }
        // handleNoTarget owns pending category loads when nothing was picked.
        if (picked) maybeQueueCategoryPrefetch({ loader: root.FlashcardLoader });
        return picked;
    }

    function handleNoTarget(ctx) {
        const context = (ctx && typeof ctx === 'object') ? ctx : {};
        const loader = context.FlashcardLoader || root.FlashcardLoader;
        const restartAfterPendingLoad = function (canReplayCoveredWords) {
            const sessionGeneration = practiceSessionGeneration;
            const sessionWordsetKey = getWordsetCacheKey();
            if (!canStartDeferredPracticeRound(sessionGeneration, sessionWordsetKey)) {
                return false;
            }
            if (context.Dom && typeof context.Dom.showLoading === 'function') {
                try { context.Dom.showLoading(); } catch (_) { /* no-op */ }
            }
            waitForPendingCategories(loader, function () {
                return canStartDeferredPracticeRound(sessionGeneration, sessionWordsetKey);
            }).then(function (hasLoadedWords) {
                if (!canStartDeferredPracticeRound(sessionGeneration, sessionWordsetKey)) {
                    return;
                }
                const loadedEmpty = canReplayCoveredWords && !getPendingCategoryNames(loader).length;
                if ((hasLoadedWords || loadedEmpty) && typeof context.startQuizRound === 'function') {
                    context.startQuizRound();
                    return;
                }
                if (!hasLoadedWords && typeof context.showLoadingError === 'function') {
                    context.showLoadingError();
                }
            });
            return true;
        };

        if (State.isFirstRound) {
            const hasWords = (State.categoryNames || []).some(name => {
                const words = State.wordsByCategory && State.wordsByCategory[name];
                return Array.isArray(words) && words.length > 0;
            });
            if (!hasWords) {
                if (hasPendingOrUnloadedCategories(loader)) {
                    return restartAfterPendingLoad();
                }
                if (context && typeof context.showLoadingError === 'function') {
                    context.showLoadingError();
                }
                return true;
            }
        }

        const queues = State.categoryRepetitionQueues || {};
        const queuedCategories = [];
        const queuedIds = new Set();
        let hasSpacedMiss = false;
        Object.keys(queues).forEach(function (cat) {
            const list = queues[cat];
            if (Array.isArray(list) && list.length) {
                queuedCategories.push(cat);
                list.forEach(function (item) {
                    const id = item && item.wordData && item.wordData.id;
                    if (id) queuedIds.add(String(id));
                    if (item && item.replayGap) hasSpacedMiss = true;
                });
            }
        });

        const outstanding = (State.practiceForcedReplays = State.practiceForcedReplays || {});
        Object.keys(outstanding).forEach(function (id) {
            if ((outstanding[id] || 0) <= 0) return;
            const key = String(id);
            if (queuedIds.has(key)) return;
            const found = findWordAndCategoryById(id);
            if (!found) return;
            const prevCategory = State.currentCategoryName;
            State.currentCategoryName = found.categoryName;
            queueForRepetition(found.word, { force: true });
            State.currentCategoryName = prevCategory;
            queuedIds.add(key);
            if (!queuedCategories.includes(found.categoryName)) {
                queuedCategories.push(found.categoryName);
            }
        });

        // The spaced selector returns no target only when it needs fresh
        // content or when the last word has no legal alternative. In both
        // cases the normal load/continue/finish path below is sufficient.
        if (queuedCategories.length && !hasSpacedMiss) {
            const lastShownKey = String(State.lastWordShownId || '');
            const queuedOnlyLastShown = !!lastShownKey && queuedIds.size === 1 && queuedIds.has(lastShownKey);
            const hasBridgeWord = !!(
                queuedOnlyLastShown &&
                Selection &&
                typeof Selection.hasPracticeBridgeWordAvailable === 'function' &&
                Selection.hasPracticeBridgeWordAvailable(State.lastWordShownId, State.currentCategoryName)
            );

            if (queuedOnlyLastShown && !hasBridgeWord) {
                if (ctx && typeof ctx.tryContinueLogicalSession === 'function' && ctx.tryContinueLogicalSession()) {
                    return true;
                }
                if (ctx && typeof ctx.updatePracticeModeProgress === 'function') {
                    ctx.updatePracticeModeProgress();
                }
                State.transitionTo && State.transitionTo(STATES.SHOWING_RESULTS, 'Practice replay deadlock avoided');
                Results.showResults && Results.showResults();
                return true;
            }

            State.completedCategories = State.completedCategories || {};
            queuedCategories.forEach(function (cat) {
                State.completedCategories[cat] = false;
                if (!State.categoryNames.includes(cat)) {
                    State.categoryNames.push(cat);
                }
            });
            State.isFirstRound = false;
            maybeQueueCategoryPrefetch({
                loader: loader,
                force: true
            });
            if (context && typeof context.startQuizRound === 'function') {
                const sessionGeneration = practiceSessionGeneration;
                const sessionWordsetKey = getWordsetCacheKey();
                setTimeout(function () {
                    if (canStartDeferredPracticeRound(sessionGeneration, sessionWordsetKey)) {
                        context.startQuizRound();
                    }
                }, 0);
            }
            return true;
        }

        if (hasSpacedMiss ? getPendingCategoryNames(loader).length : hasPendingOrUnloadedCategories(loader)) {
            return restartAfterPendingLoad(hasSpacedMiss);
        }

        if (context && typeof context.tryContinueLogicalSession === 'function' && context.tryContinueLogicalSession()) {
            return true;
        }

        if (context && typeof context.updatePracticeModeProgress === 'function') {
            context.updatePracticeModeProgress();
        }
        State.transitionTo && State.transitionTo(STATES.SHOWING_RESULTS, 'Quiz complete');
        Results.showResults && Results.showResults();
        return true;
    }

    function beforeOptionsFill() {
        return true;
    }

    function getConfiguredPromptCardAudio(target) {
        if (!target || typeof target !== 'object') {
            return '';
        }
        return String(target.prompt_audio || '').trim();
    }

    function configureTargetAudio(target) {
        if (!target) return true;
        const promptType = State.currentPromptType || 'audio';
        if (!(Util.promptTypeHasAudio ? Util.promptTypeHasAudio(promptType) : (promptType === 'audio'))) {
            delete target.__runtimePromptAudio;
            delete target.__promptRecordingType;
            delete target.__practiceRecordingType;
            delete target.__practiceRecordingText;
            return true;
        }

        if (Util && typeof Util.isPromptCard === 'function' && Util.isPromptCard(target)) {
            const promptCardAudio = getConfiguredPromptCardAudio(target);
            if (promptCardAudio) {
                target.__runtimePromptAudio = promptCardAudio;
            } else {
                delete target.__runtimePromptAudio;
            }
            delete target.__promptRecordingType;
            delete target.__practiceRecordingType;
            delete target.__practiceRecordingText;
            return true;
        }

        const resolved = resolvePracticePromptAudio(target);
        if (resolved.entry && resolved.entry.url) {
            target.__runtimePromptAudio = resolved.entry.url;
        }

        if (resolved.selectedType) {
            target.__promptRecordingType = resolved.selectedType;
            target.__practiceRecordingType = resolved.selectedType;
            target.__practiceRecordingText = resolved.entry && resolved.entry.recordingText
                ? resolved.entry.recordingText
                : getRecordingTextForType(target, resolved.selectedType);
        } else {
            delete target.__promptRecordingType;
            delete target.__practiceRecordingType;
            delete target.__practiceRecordingText;
        }

        return true;
    }

    root.LLFlashcards.Modes.Practice = {
        initialize,
        getChoiceCount: function () { return null; },
        recordAnswerResult: function () { },
        onCorrectAnswer,
        onWrongAnswer,
        onFirstRoundStart,
        selectTargetWord,
        handleNoTarget,
        beforeOptionsFill,
        configureTargetAudio,
        queueCategoryLoad
    };
})(window);
