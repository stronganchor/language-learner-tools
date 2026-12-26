/**
 * flashcard-loader.js
 *
 * Handles loading of resources (audio, images) for flashcards.
 */
(function ($) {
    const Util = (window.LLFlashcards = window.LLFlashcards || {}).Util || {};
    /**
     * FlashcardLoader Module
     * 
     * Manages the loading of audio and image resources for flashcards, ensuring efficient preloading and organization by category.
     */
    const FlashcardLoader = (function () {
        // Tracks loaded categories and resources
        const loadedCategories = [];
        const loadedResources = Object.create(null);
        const inFlightRequests = {};
        let practiceReplayOptions = new WeakMap();
        // A level's first Listen lesson can resume from this verified response cursor after audio starts.
        const partialListeningPages = new Map();
        const inFlightMediaLoads = new Map();
        let loadScope = createLoadScope();
        const categoryAjaxQueue = [];
        let activeCategoryAjaxRequests = 0;
        let categoryAjaxQueueTimerId = null;
        let lastCategoryAjaxStartedAt = 0;
        let requestSerial = 0;
        let lastWordsetKey = null;
        const defaultConfig = { prompt_type: 'audio', option_type: 'image' };
        const SESSION_OPTION_POOL_LIMIT = 12;
        const AUDIO_LOAD_TIMEOUT_MS = 4500;
        const AUDIO_LOAD_MAX_RETRIES = 1;
        const IMAGE_LOAD_TIMEOUT_MS = 3500;
        const IMAGE_LOAD_MAX_RETRIES = 1;

        function getUtil() {
            const liveUtil = window.LLFlashcards && window.LLFlashcards.Util;
            return (liveUtil && typeof liveUtil === 'object') ? liveUtil : Util;
        }

        function normalizeCategoryLookupKey(value) {
            return String(value || '').trim().toLowerCase();
        }

        function findCategoryConfigFallback(name) {
            const target = normalizeCategoryLookupKey(name);
            const categories = (window.llToolsFlashcardsData && Array.isArray(window.llToolsFlashcardsData.categories))
                ? window.llToolsFlashcardsData.categories
                : [];
            if (!target) {
                return null;
            }

            for (let idx = 0; idx < categories.length; idx += 1) {
                const category = categories[idx];
                if (!category || typeof category !== 'object') {
                    continue;
                }

                const categoryName = normalizeCategoryLookupKey(category.name);
                const categorySlug = normalizeCategoryLookupKey(category.slug);
                if ((categorySlug && categorySlug === target) || (categoryName && categoryName === target)) {
                    return category;
                }
            }

            return null;
        }

        function getAllowedWordsetIds() {
            const ids = (window.llToolsFlashcardsData && Array.isArray(window.llToolsFlashcardsData.wordsetIds))
                ? window.llToolsFlashcardsData.wordsetIds
                : [];
            return ids.map(function (v) { return parseInt(v, 10); }).filter(function (v) { return v > 0 && isFinite(v); });
        }
        function getSessionWordLookup() {
            const data = window.llToolsFlashcardsData || {};
            const raw = Array.isArray(data.sessionWordIds)
                ? data.sessionWordIds
                : (Array.isArray(data.session_word_ids) ? data.session_word_ids : []);
            const lookup = {};
            let count = 0;
            raw.forEach(function (value) {
                const id = parseInt(value, 10);
                if (id > 0 && isFinite(id) && !lookup[id]) {
                    lookup[id] = true;
                    count++;
                }
            });
            return count > 0 ? lookup : null;
        }

        function parseBooleanFlag(value, fallback) {
            if (typeof value === 'boolean') {
                return value;
            }
            if (typeof value === 'number') {
                return value !== 0;
            }
            if (typeof value === 'string') {
                const normalized = value.trim().toLowerCase();
                if (normalized === '1' || normalized === 'true' || normalized === 'yes' || normalized === 'on') {
                    return true;
                }
                if (normalized === '0' || normalized === 'false' || normalized === 'no' || normalized === 'off') {
                    return false;
                }
            }
            return !!fallback;
        }

        function normalizeWordIdList(raw) {
            let values = [];
            if (Array.isArray(raw)) {
                values = raw;
            } else if (typeof raw === 'string' && raw.trim() !== '') {
                const trimmed = raw.trim();
                if (trimmed.charAt(0) === '[') {
                    try {
                        const parsed = JSON.parse(trimmed);
                        if (Array.isArray(parsed)) {
                            values = parsed;
                        }
                    } catch (_) {
                        values = [];
                    }
                }
                if (!values.length) {
                    values = trimmed.split(/[\s,|]+/);
                }
            }

            const seen = {};
            const ids = [];
            values.forEach(function (value) {
                const id = parseInt(value, 10);
                if (id > 0 && isFinite(id) && !seen[id]) {
                    seen[id] = true;
                    ids.push(id);
                }
            });
            return ids;
        }

        function createWordIdLookup(raw) {
            const lookup = {};
            normalizeWordIdList(raw).forEach(function (id) {
                lookup[id] = true;
            });
            return lookup;
        }

        function getCanonicalSessionWordIds(word) {
            if (!word || typeof word !== 'object') {
                return [];
            }
            return normalizeWordIdList([
                word.id,
                word.answer_word_id,
                word.progress_word_id
            ]);
        }

        function getMatchingCanonicalWordId(word, lookup) {
            if (!lookup || typeof lookup !== 'object') {
                return 0;
            }
            const ids = getCanonicalSessionWordIds(word);
            for (let idx = 0; idx < ids.length; idx += 1) {
                if (Object.prototype.hasOwnProperty.call(lookup, ids[idx])) {
                    return ids[idx];
                }
            }
            return 0;
        }

        function rowMatchesWordLookup(word, lookup) {
            return getMatchingCanonicalWordId(word, lookup) > 0;
        }

        // Level reviews promise to update the selected words. A prompt may use
        // a word as its answer while tracking only the exercise itself.
        function curriculumProgressWordId(row) {
            if (!row || isPromptCardSupportOnlyWord(row) || isSpecificWrongOnlyWord(row)) return 0;
            if (Object.prototype.hasOwnProperty.call(row, 'progress_word_id')) {
                return Math.max(0, parseInt(row.progress_word_id, 10) || 0);
            }
            if (parseBooleanFlag(row.is_prompt_card, false) || parseInt(row.prompt_card_id, 10) > 0) return 0;
            return Math.max(0, parseInt(row.id, 10) || 0);
        }

        function isPromptCardSupportOnlyWord(word) {
            if (!word || typeof word !== 'object') return false;
            if (Object.prototype.hasOwnProperty.call(word, 'is_prompt_card_support_only')) {
                return parseBooleanFlag(word.is_prompt_card_support_only, false);
            }
            return false;
        }

        function isSpecificWrongOnlyWord(word) {
            if (!word || typeof word !== 'object') return false;
            if (Object.prototype.hasOwnProperty.call(word, 'is_specific_wrong_answer_only')) {
                const raw = word.is_specific_wrong_answer_only;
                return typeof raw === 'number' ? raw > 0 : parseBooleanFlag(raw, typeof raw === 'string' ? !!raw.trim() : !!raw);
            }
            const ownerIds = Array.isArray(word.specific_wrong_answer_owner_ids) ? word.specific_wrong_answer_owner_ids.filter(Boolean) : [];
            const ownIds = Array.isArray(word.specific_wrong_answer_ids) ? word.specific_wrong_answer_ids.filter(Boolean) : [];
            const ownTexts = Array.isArray(word.specific_wrong_answer_texts) ? word.specific_wrong_answer_texts.filter(Boolean) : [];
            return ownerIds.length > 0 && ownIds.length === 0 && ownTexts.length === 0;
        }

        function isBoundedSelectionPlan() {
            const data = window.llToolsFlashcardsData || {};
            return parseBooleanFlag(
                (typeof data.boundedSelectionPlan !== 'undefined')
                    ? data.boundedSelectionPlan
                    : data.bounded_selection_plan,
                false
            );
        }

        function getBoundedDataMap(camelKey, snakeKey) {
            const data = window.llToolsFlashcardsData || {};
            const value = (data[camelKey] && typeof data[camelKey] === 'object')
                ? data[camelKey]
                : ((data[snakeKey] && typeof data[snakeKey] === 'object') ? data[snakeKey] : null);
            return value && !Array.isArray(value) ? value : null;
        }

        function createBoundedPreloadError(message, details) {
            const error = new Error(message);
            error.code = 'll_bounded_preload_invalid';
            error.details = details || {};
            return error;
        }

        function getLastLaunchPlan() {
            const data = window.llToolsFlashcardsData || {};
            if (data.lastLaunchPlan && typeof data.lastLaunchPlan === 'object') {
                return data.lastLaunchPlan;
            }
            if (data.last_launch_plan && typeof data.last_launch_plan === 'object') {
                return data.last_launch_plan;
            }
            return {};
        }

        function shouldPreserveWordOrder() {
            const data = window.llToolsFlashcardsData || {};
            return parseBooleanFlag(
                (typeof data.preserveWordOrder !== 'undefined') ? data.preserveWordOrder : data.preserve_word_order,
                false
            ) || parseBooleanFlag(
                (typeof data.listeningRapidMode !== 'undefined') ? data.listeningRapidMode : data.listening_rapid_mode,
                false
            );
        }

        function getOrderedWordIdsForCurrentLaunch() {
            const data = window.llToolsFlashcardsData || {};
            const plan = getLastLaunchPlan();
            const explicitOrder = normalizeWordIdList(
                data.orderedWordIds || data.ordered_word_ids || plan.orderedWordIds || plan.ordered_word_ids
            );
            if (explicitOrder.length) {
                return explicitOrder;
            }
            if (shouldPreserveWordOrder()) {
                return normalizeWordIdList(data.sessionWordIds || data.session_word_ids || plan.sessionWordIds || plan.session_word_ids);
            }
            return [];
        }

        function getOrderedWordIdRankMap() {
            const rank = {};
            getOrderedWordIdsForCurrentLaunch().forEach(function (wordId, idx) {
                rank[wordId] = idx;
            });
            return rank;
        }

        function orderWordsForCurrentLaunch(words) {
            const list = Array.isArray(words) ? words.slice() : [];
            if (!shouldPreserveWordOrder() || list.length < 2) {
                return list;
            }
            const rankMap = getOrderedWordIdRankMap();
            if (!Object.keys(rankMap).length) {
                return list;
            }
            return list.sort(function (a, b) {
                const aId = getMatchingCanonicalWordId(a, rankMap);
                const bId = getMatchingCanonicalWordId(b, rankMap);
                const aRank = aId > 0 && Object.prototype.hasOwnProperty.call(rankMap, aId) ? rankMap[aId] : Number.MAX_SAFE_INTEGER;
                const bRank = bId > 0 && Object.prototype.hasOwnProperty.call(rankMap, bId) ? rankMap[bId] : Number.MAX_SAFE_INTEGER;
                return aRank - bRank;
            });
        }

        function getRuntimeMode() {
            const data = window.llToolsFlashcardsData || {};
            return String(data.runtimeMode || data.runtime_mode || 'wp').trim().toLowerCase();
        }

        function getOfflineCategoryData() {
            const data = window.llToolsFlashcardsData || {};
            if (data.offlineCategoryData && typeof data.offlineCategoryData === 'object') {
                return data.offlineCategoryData;
            }
            if (window.llToolsOfflineData && window.llToolsOfflineData.categoryData && typeof window.llToolsOfflineData.categoryData === 'object') {
                return window.llToolsOfflineData.categoryData;
            }
            return {};
        }

        function decorateOfflineWords(words) {
            const tracker = window.LLFlashcards && window.LLFlashcards.ProgressTracker;
            if (!tracker || typeof tracker.decorateWordsForLocalProgress !== 'function') {
                return Array.isArray(words) ? words : [];
            }
            return tracker.decorateWordsForLocalProgress(Array.isArray(words) ? words : []);
        }

        function hydrateProgressWords(words) {
            const tracker = window.LLFlashcards && window.LLFlashcards.ProgressTracker;
            if (!tracker || typeof tracker.hydrateWords !== 'function') {
                return Array.isArray(words) ? words : [];
            }
            return tracker.hydrateWords(Array.isArray(words) ? words : []);
        }

        function getCategoryConfig(name) {
            if (typeof window.getCategoryConfig === 'function') {
                const liveConfig = window.getCategoryConfig(name);
                if (liveConfig && typeof liveConfig === 'object') {
                    return Object.assign({}, defaultConfig, liveConfig);
                }
            }
            const util = getUtil();
            const found = (util && typeof util.getCategoryConfig === 'function')
                ? (util.getCategoryConfig(name) || findCategoryConfigFallback(name))
                : findCategoryConfigFallback(name);
            return Object.assign({}, defaultConfig, found || {});
        }

        function categoryRequiresAudio(config) {
            const util = getUtil();
            const opt = config.option_type || config.mode;
            return (util.promptTypeHasAudio ? util.promptTypeHasAudio(config.prompt_type) : (config.prompt_type === 'audio'))
                || opt === 'audio'
                || opt === 'text_audio';
        }

        function categoryRequiresImage(config, displayMode) {
            const util = getUtil();
            const opt = displayMode || config.option_type || config.mode;
            return (util.promptTypeHasImage ? util.promptTypeHasImage(config.prompt_type) : (config.prompt_type === 'image'))
                || (util.optionTypeHasImage ? util.optionTypeHasImage(opt) : (opt === 'image'));
        }

        function getPromptImageUrl(word) {
            const util = getUtil();
            if (util && typeof util.getPromptImageUrl === 'function') {
                return util.getPromptImageUrl(word);
            }
            return String((word && word.image) || '').trim();
        }

        function getAnswerImageUrl(word) {
            const util = getUtil();
            if (util && typeof util.getAnswerImageUrl === 'function') {
                return util.getAnswerImageUrl(word);
            }
            return String((word && word.image) || '').trim();
        }

        let quizSampleSeed = '';
        let quizAttemptMode = '';

        function beginQuizAttempt(mode, options) {
            partialListeningPages.clear();
            quizAttemptMode = mode || 'practice';
            if (!(options && options.preserveSample) || !quizSampleSeed) {
                const bytes = new Uint8Array(16);
                if (window.crypto && window.crypto.getRandomValues) {
                    window.crypto.getRandomValues(bytes);
                } else {
                    bytes.forEach(function (_, i) { bytes[i] = Math.floor(Math.random() * 256); });
                }
                quizSampleSeed = Array.from(bytes, function (byte) { return byte.toString(16).padStart(2, '0'); }).join('');
            }
        }

        function getQuestionLimit(categoryName) {
            const data = window.llToolsFlashcardsData || {};
            if (quizAttemptMode !== 'practice' || isBoundedSelectionPlan()
                || normalizeWordIdList(data.sessionWordIds || data.session_word_ids || []).length) {
                return 0;
            }
            const limit = parseInt(getCategoryConfig(categoryName).question_limit, 10) || 0;
            return limit >= 5 ? limit : 0;
        }

        function getOfflineSampleIds(words, limit) {
            // The offline export already contains the bank. A seeded shuffle
            // keeps a failed launch stable without narrowing its answer pool.
            let seed = parseInt(quizSampleSeed.slice(0, 8), 16) || 1;
            const targets = words.filter(function (word) {
                return !isPromptCardSupportOnlyWord(word) && !word.is_specific_wrong_answer_only;
            }).map(function (word) { return parseInt(word.id, 10); });
            for (let i = targets.length - 1; i > 0; i--) {
                seed ^= seed << 13; seed ^= seed >>> 17; seed ^= seed << 5;
                const j = Math.floor((seed >>> 0) / 4294967296 * (i + 1));
                [targets[i], targets[j]] = [targets[j], targets[i]];
            }
            return targets.slice(0, limit);
        }

        function getWordsetKey() {
            const ws = (window.llToolsFlashcardsData && typeof window.llToolsFlashcardsData.wordset !== 'undefined')
                ? window.llToolsFlashcardsData.wordset
                : '';
            const fallback = (window.llToolsFlashcardsData && typeof window.llToolsFlashcardsData.wordsetFallback !== 'undefined')
                ? !!window.llToolsFlashcardsData.wordsetFallback
                : true;
            const sessionRaw = (window.llToolsFlashcardsData && Array.isArray(window.llToolsFlashcardsData.sessionWordIds))
                ? window.llToolsFlashcardsData.sessionWordIds
                : ((window.llToolsFlashcardsData && Array.isArray(window.llToolsFlashcardsData.session_word_ids))
                    ? window.llToolsFlashcardsData.session_word_ids
                    : []);
            const sessionKey = sessionRaw
                .map(function (id) { return parseInt(id, 10) || 0; })
                .filter(function (id) { return id > 0; })
                .sort(function (a, b) { return a - b; })
                .join(',');
            const orderKey = shouldPreserveWordOrder()
                ? getOrderedWordIdsForCurrentLaunch().join(',')
                : '';
            const categories = (window.llToolsFlashcardsData || {}).categories || [];
            const hasSampling = !sessionKey && !isBoundedSelectionPlan() && categories.some(function (cat) {
                return (parseInt(cat.question_limit, 10) || 0) >= 5;
            });
            return String(ws || '') + '|' + (fallback ? '1' : '0') + '|' + (sessionKey || 'all') + '|' + (orderKey || 'random')
                + (hasSampling ? '|' + quizAttemptMode + '|' + quizSampleSeed : '');
        }

        function createLoadScope() {
            return typeof AbortController === 'function' ? new AbortController() : {};
        }

        // Changing attempts may reuse completed data, but the old attempt must
        // release the serial request queue and stop all background preloading.
        function cancelPendingLoads() {
            const previous = loadScope;
            loadScope = createLoadScope();
            clearTimeout(categoryAjaxQueueTimerId);
            categoryAjaxQueueTimerId = null;
            for (const job of categoryAjaxQueue.splice(0)) {
                job.resolve({ cancelled: true, category: job.category });
            }
            Object.keys(inFlightRequests).forEach(function (k) { delete inFlightRequests[k]; });
            inFlightMediaLoads.clear();
            previous.abort?.();
        }

        function resetCacheForNewWordset(keepPracticeOptions = false) {
            cancelPendingLoads();
            if (!keepPracticeOptions) practiceReplayOptions = new WeakMap();
            partialListeningPages.clear();
            loadedCategories.length = 0;
            Object.keys(loadedResources).forEach(function (k) { delete loadedResources[k]; });
            if (!keepPracticeOptions && window.optionWordsByCategory && typeof window.optionWordsByCategory === 'object') {
                Object.keys(window.optionWordsByCategory).forEach(function (k) { delete window.optionWordsByCategory[k]; });
            }
            lastWordsetKey = null;
        }

        function ensureWordsetCacheKey(keepPracticeOptions = false) {
            const key = getWordsetKey();
            if (key !== lastWordsetKey) {
                resetCacheForNewWordset(keepPracticeOptions);
                lastWordsetKey = key;
            }
            return key;
        }

        /**
         * Randomly sorts an array.
         *
         * @param {Array} inputArray - The array to sort.
         * @returns {Array} A new randomly sorted array.
         */
        function randomlySort(inputArray) {
            if (!Array.isArray(inputArray)) {
                return inputArray;
            }
            const items = inputArray.slice();
            for (let idx = items.length - 1; idx > 0; idx -= 1) {
                const swapIndex = Math.floor(Math.random() * (idx + 1));
                const current = items[idx];
                items[idx] = items[swapIndex];
                items[swapIndex] = current;
            }
            return items;
        }

        function getRetryCount(raw, fallback) {
            const parsed = parseInt(raw, 10);
            if (!Number.isFinite(parsed)) return fallback;
            return Math.max(0, Math.min(parsed, 5));
        }

        function getTimeoutMs(raw, fallback, min, max) {
            const parsed = parseInt(raw, 10);
            if (!Number.isFinite(parsed)) return fallback;
            return Math.max(min, Math.min(parsed, max));
        }

        function getRetryDelayMs(attempt) {
            const step = Math.max(1, parseInt(attempt, 10) || 1);
            return Math.min(1200, (170 * step) + Math.round(Math.random() * 140));
        }

        function getClampedInt(raw, fallback, min, max) {
            const parsed = parseInt(raw, 10);
            if (!Number.isFinite(parsed)) {
                return fallback;
            }
            return Math.max(min, Math.min(max, parsed));
        }

        function getPreloadTuning() {
            const tuning = (window.llToolsFlashcardsData && window.llToolsFlashcardsData.preloadTuning && typeof window.llToolsFlashcardsData.preloadTuning === 'object')
                ? window.llToolsFlashcardsData.preloadTuning
                : {};

            return {
                categoryAjaxConcurrency: getClampedInt(tuning.categoryAjaxConcurrency, 1, 1, 4),
                categoryAjaxSpacingMs: getClampedInt(tuning.categoryAjaxSpacingMs, 220, 0, 6000),
                categoryAjaxTimeoutMs: getClampedInt(tuning.categoryAjaxTimeoutMs, 30000, 250, 120000),
                categoryAjaxMaxRetriesOn429: getClampedInt(tuning.categoryAjaxMaxRetriesOn429, 2, 0, 6),
                categoryPayloadWarmingMaxRetries: getClampedInt(tuning.categoryPayloadWarmingMaxRetries, 60, 1, 120),
                categoryPayloadWarmingDeadlineMs: getClampedInt(tuning.categoryPayloadWarmingDeadlineMs, 15000, 1000, 120000),
                categoryAjaxRetryBaseMs: getClampedInt(tuning.categoryAjaxRetryBaseMs, 900, 100, 30000),
                categoryAjaxRetryMaxMs: getClampedInt(tuning.categoryAjaxRetryMaxMs, 10000, 500, 90000),
                categoryMediaChunkSize: getClampedInt(tuning.categoryMediaChunkSize, 8, 1, 30),
                categoryMediaChunkDelayMs: getClampedInt(tuning.categoryMediaChunkDelayMs, 100, 0, 10000),
                categoryMediaChunkConcurrency: getClampedInt(tuning.categoryMediaChunkConcurrency, 2, 1, 8)
            };
        }

        function shouldReduceBackgroundPreloading() {
            const nav = (typeof navigator !== 'undefined' && navigator) ? navigator : null;
            const connection = nav && nav.connection && typeof nav.connection === 'object'
                ? nav.connection
                : null;
            const effectiveType = connection && typeof connection.effectiveType === 'string'
                ? connection.effectiveType.toLowerCase()
                : '';
            const saveData = !!(connection && connection.saveData);
            const deviceMemory = nav && typeof nav.deviceMemory === 'number'
                ? nav.deviceMemory
                : 0;

            if (saveData) {
                return true;
            }

            if (effectiveType === 'slow-2g' || effectiveType === '2g' || effectiveType === '3g') {
                return true;
            }

            return deviceMemory > 0 && deviceMemory <= 2;
        }

        function getNextCategoryPreloadCount(requestedCount) {
            const parsed = parseInt(requestedCount, 10);
            const configured = Number.isFinite(parsed) ? parsed : 1;
            if (shouldReduceBackgroundPreloading()) {
                return 0;
            }
            return Math.max(0, configured);
        }

        function wait(ms, ...signals) {
            return new Promise(function (resolve) {
                if (signals.some(signal => signal?.aborted)) { resolve(); return; }
                const finish = () => {
                    clearTimeout(timer);
                    signals.forEach(signal => signal?.removeEventListener('abort', finish));
                    resolve();
                };
                const timer = setTimeout(finish, Math.max(0, parseInt(ms, 10) || 0));
                signals.forEach(signal => signal?.addEventListener('abort', finish, {once: true}));
            });
        }

        function scheduleCategoryAjaxQueuePump(delayMs) {
            if (categoryAjaxQueueTimerId) {
                return;
            }
            categoryAjaxQueueTimerId = setTimeout(function () {
                categoryAjaxQueueTimerId = null;
                pumpCategoryAjaxQueue();
            }, Math.max(0, parseInt(delayMs, 10) || 0));
        }

        function pumpCategoryAjaxQueue() {
            if (!categoryAjaxQueue.length) {
                return;
            }

            const tuning = getPreloadTuning();
            if (activeCategoryAjaxRequests >= tuning.categoryAjaxConcurrency) {
                return;
            }

            const now = Date.now();
            const spacingMs = Math.max(0, tuning.categoryAjaxSpacingMs || 0);
            const nextAllowedStart = lastCategoryAjaxStartedAt + spacingMs;
            if (spacingMs > 0 && nextAllowedStart > now) {
                scheduleCategoryAjaxQueuePump(nextAllowedStart - now);
                return;
            }

            const job = categoryAjaxQueue.shift();
            if (!job || typeof job.run !== 'function') {
                pumpCategoryAjaxQueue();
                return;
            }

            activeCategoryAjaxRequests += 1;
            lastCategoryAjaxStartedAt = Date.now();

            Promise.resolve()
                .then(job.run)
                .then(job.resolve, job.reject)
                .finally(function () {
                    activeCategoryAjaxRequests = Math.max(0, activeCategoryAjaxRequests - 1);
                    pumpCategoryAjaxQueue();
                });

            if (activeCategoryAjaxRequests < tuning.categoryAjaxConcurrency) {
                pumpCategoryAjaxQueue();
            }
        }

        function enqueueCategoryAjaxRequest(category, run) {
            return new Promise(function (resolve, reject) {
                categoryAjaxQueue.push({
                    category,
                    run: run,
                    resolve: resolve,
                    reject: reject
                });
                pumpCategoryAjaxQueue();
            });
        }

        function parseRetryAfterMs(xhr) {
            const responseData = xhr
                && xhr.responseJSON
                && xhr.responseJSON.data
                && typeof xhr.responseJSON.data === 'object'
                ? xhr.responseJSON.data
                : {};
            const jsonMilliseconds = Number(responseData.retry_after_ms || 0);
            if (jsonMilliseconds > 0) {
                return Math.max(0, Math.round(jsonMilliseconds));
            }
            const jsonSeconds = Number(responseData.retry_after || 0);
            if (jsonSeconds > 0) {
                return Math.max(0, Math.round(jsonSeconds * 1000));
            }
            if (!xhr || typeof xhr.getResponseHeader !== 'function') {
                return 0;
            }
            let raw = '';
            try {
                raw = String(xhr.getResponseHeader('Retry-After') || '').trim();
            } catch (_) {
                raw = '';
            }
            if (!raw) {
                return 0;
            }
            const seconds = parseFloat(raw);
            if (Number.isFinite(seconds)) {
                return Math.max(0, Math.round(seconds * 1000));
            }
            const retryAt = Date.parse(raw);
            if (!Number.isFinite(retryAt)) {
                return 0;
            }
            return Math.max(0, retryAt - Date.now());
        }

        function getCategoryAjaxRetryDelayMs(xhr, attempt) {
            const tuning = getPreloadTuning();
            const retryAfterMs = parseRetryAfterMs(xhr);
            if (retryAfterMs > 0) {
                return Math.min(tuning.categoryAjaxRetryMaxMs, retryAfterMs);
            }
            const step = Math.max(1, parseInt(attempt, 10) || 1);
            const base = Math.max(100, tuning.categoryAjaxRetryBaseMs || 900);
            const jitter = Math.round(Math.random() * 250);
            return Math.min(tuning.categoryAjaxRetryMaxMs, (base * Math.pow(2, step - 1)) + jitter);
        }

        function performAudioLoadAttempt(audioURL, timeoutMs, signal) {
            return new Promise((resolve) => {
                let audio = document.createElement('audio');
                let settled = false;
                let timeoutId = null;

                const onPlayable = function () { settle(true); };
                const onFailure = function () { settle(false); };

                const detach = function () {
                    signal?.removeEventListener('abort', onFailure);
                    try { audio.removeEventListener('canplaythrough', onPlayable); } catch (_) { /* no-op */ }
                    try { audio.removeEventListener('canplay', onPlayable); } catch (_) { /* no-op */ }
                    try { audio.removeEventListener('loadeddata', onPlayable); } catch (_) { /* no-op */ }
                    try { audio.removeEventListener('error', onFailure); } catch (_) { /* no-op */ }
                    try { audio.removeEventListener('abort', onFailure); } catch (_) { /* no-op */ }
                };

                const settle = function (ready) {
                    if (settled) { return; }
                    settled = true;
                    if (timeoutId) {
                        clearTimeout(timeoutId);
                        timeoutId = null;
                    }
                    detach();
                    cleanupAudio(audio);
                    audio = null;
                    resolve(!!ready);
                };

                audio.crossOrigin = 'anonymous';
                audio.preload = shouldReduceBackgroundPreloading() ? 'metadata' : 'auto';

                audio.addEventListener('canplaythrough', onPlayable, { once: true });
                audio.addEventListener('canplay', onPlayable, { once: true });
                audio.addEventListener('loadeddata', onPlayable, { once: true });
                audio.addEventListener('error', onFailure, { once: true });
                // `stalled` is a transient buffering signal, not a terminal media error.
                // Keep waiting for a playable/error/abort event or the bounded timeout;
                // otherwise healthy audio can be rejected while the browser is still
                // filling its buffer (especially for cached/range-backed media).
                audio.addEventListener('abort', onFailure, { once: true });
                signal?.addEventListener('abort', onFailure, { once: true });

                timeoutId = setTimeout(function () {
                    const canPlay = !!(audio && typeof audio.readyState === 'number' && audio.readyState >= 2 && !audio.error);
                    settle(canPlay);
                }, timeoutMs);

                try {
                    audio.src = audioURL;
                    audio.load();
                    if (audio.readyState >= 2 && !audio.error) {
                        settle(true);
                    }
                } catch (_) {
                    settle(false);
                }
            });
        }

        // A forced foreground retry owns cache publication even when the
        // earlier background probe finishes last. Share the retry with later
        // callers and never let a superseded probe clear its result.
        function loadMedia(url, options, performAttempt, defaultRetries, timeoutMs) {
            if (!url) return Promise.resolve({ ready: false, missing: true, attempts: 0, url: '' });
            if (options?.forceRetry !== true) {
                if (inFlightMediaLoads.has(url)) return inFlightMediaLoads.get(url);
                if (loadedResources[url]) {
                    return Promise.resolve({ ready: true, cached: true, attempts: 0, url });
                }
            }

            const scope = loadScope;
            const maxRetries = getRetryCount(options?.maxRetries, defaultRetries);
            let attempts = 0;
            const run = async function () {
                while (scope === loadScope) {
                    attempts++;
                    const ready = await performAttempt(url, timeoutMs, scope.signal);
                    if (ready || attempts > maxRetries || inFlightMediaLoads.get(url) !== promise) {
                        return ready;
                    }
                    await wait(getRetryDelayMs(attempts), scope.signal);
                    if (inFlightMediaLoads.get(url) !== promise) break;
                }
                return false;
            };
            const promise = run().catch(() => false).then(ready => {
                if (inFlightMediaLoads.get(url) === promise) {
                    inFlightMediaLoads.delete(url);
                    if (ready) loadedResources[url] = true;
                    else delete loadedResources[url];
                }
                return { ready, attempts, url };
            });
            inFlightMediaLoads.set(url, promise);
            return promise;
        }

        function loadAudio(audioURL, options) {
            return loadMedia(audioURL, options, performAudioLoadAttempt, AUDIO_LOAD_MAX_RETRIES,
                getTimeoutMs(options?.timeoutMs, AUDIO_LOAD_TIMEOUT_MS, 900, 20000));
        }

        /**
         * Cleans up an Audio object to free memory.
         *
         * @param {HTMLAudioElement} audio - The audio element to clean up.
         */
        function cleanupAudio(audio) {
            if (!audio) return;
            try { audio.pause(); } catch (_) { /* no-op */ }
            try { audio.removeAttribute('src'); } catch (_) { /* no-op */ }
            try { audio.load(); } catch (_) { /* no-op */ }
            // If for any reason it was added to the DOM, remove it.
            if (audio.parentNode) {
                audio.parentNode.removeChild(audio);
            }
        }

        function performImageLoadAttempt(imageURL, timeoutMs, signal) {
            return new Promise((resolve) => {
                let img = new Image();
                let settled = false;
                let timeoutId = null;

                const detach = function () {
                    signal?.removeEventListener('abort', cancel);
                    img.onload = null;
                    img.onerror = null;
                };

                const cancel = function () {
                    settle(false);
                    img.removeAttribute?.('src');
                };

                const settle = function (ready) {
                    if (settled) { return; }
                    settled = true;
                    if (timeoutId) {
                        clearTimeout(timeoutId);
                        timeoutId = null;
                    }
                    detach();
                    resolve(!!ready);
                };

                img.onload = function () { settle(true); };
                img.onerror = function () { settle(false); };
                signal?.addEventListener('abort', cancel, { once: true });
                timeoutId = setTimeout(function () {
                    const ready = !!(img && img.complete && img.naturalWidth > 0);
                    settle(ready);
                }, timeoutMs);

                try {
                    img.src = imageURL;
                    if (img.complete && img.naturalWidth > 0) {
                        settle(true);
                    }
                } catch (_) {
                    settle(false);
                }
            });
        }

        function loadImage(imageURL, options) {
            return loadMedia(imageURL, options, performImageLoadAttempt, IMAGE_LOAD_MAX_RETRIES,
                getTimeoutMs(options?.timeoutMs, IMAGE_LOAD_TIMEOUT_MS, 800, 15000));
        }

        /**
         * Processes fetched word data and organizes it by category.
         *
         * @param {Array} wordData - Array of word objects.
         * @param {string} categoryName - The name of the category.
         */
        function processFetchedWordData(wordData, categoryName, options) {
            // IMPORTANT: Replace existing data instead of appending to avoid mixing wordsets
            window.wordsByCategory[categoryName] = [];
            window.optionWordsByCategory = window.optionWordsByCategory || {};
            window.optionWordsByCategory[categoryName] = [];

            if (!window.categoryRoundCount[categoryName]) {
                window.categoryRoundCount[categoryName] = 0;
            }

            const allowedWordsetIds = getAllowedWordsetIds();
            const hasWordsetFilter = allowedWordsetIds.length > 0;
            const processingOptions = options || {};
            const hasScopedSessionWordIds = Object.prototype.hasOwnProperty.call(processingOptions, 'sessionWordIds');
            const scopedSessionWordIds = hasScopedSessionWordIds
                ? normalizeWordIdList(processingOptions.sessionWordIds)
                : [];
            const sessionWordLookup = hasScopedSessionWordIds
                ? createWordIdLookup(scopedSessionWordIds)
                : getSessionWordLookup();

            const cfg = getCategoryConfig(categoryName);
            const needsAudio = categoryRequiresAudio(cfg);
            const optionType = cfg.option_type || cfg.mode || '';
            const optionRequiresAudio = optionType === 'audio' || optionType === 'text_audio';
            // Filter out words that do not have a resolvable audio URL
            const filteredByCategory = Array.isArray(wordData) ? wordData.map(function (w) {
                const url = resolvePlayableAudio(w);
                if (url) {
                    w.audio = url;
                    w.has_audio = true;
                } else {
                    w.has_audio = !!w.audio;
                }
                w.has_image = w.has_image || !!w.image;
                return w;
            }).filter(function (w) {
                if (needsAudio && !w.audio) {
                    const util = getUtil();
                    const allowPromptOnly = !optionRequiresAudio && !!(
                        util && typeof util.getPromptAudioUrl === 'function'
                            ? util.getPromptAudioUrl(w)
                            : String((w && w.audio) || '').trim()
                    );
                    const allowWrongOnlyNoAudio = !optionRequiresAudio && isSpecificWrongOnlyWord(w);
                    if (!allowWrongOnlyNoAudio && !allowPromptOnly) return false;
                }
                if (hasWordsetFilter) {
                    const ids = Array.isArray(w.wordset_ids) ? w.wordset_ids : [];
                    const match = ids.some(function (id) { return allowedWordsetIds.indexOf(parseInt(id, 10)) !== -1; });
                    if (!match) return false;
                }
                return true;
            }) : [];
            hydrateProgressWords(filteredByCategory);

            const tracker = window.LLFlashcards && window.LLFlashcards.ProgressTracker;
            if (tracker && typeof tracker.applyLocalProgressToWords === 'function') {
                tracker.applyLocalProgressToWords(filteredByCategory);
            }

            const filteredByPromptTargets = filteredByCategory.filter(function (w) {
                return !isPromptCardSupportOnlyWord(w);
            });

            const exactTargets = Object.prototype.hasOwnProperty.call(processingOptions, 'targetItemIds')
                ? new Set(normalizeWordIdList(processingOptions.targetItemIds)) : null;
            let filteredBySession = exactTargets
                ? filteredByPromptTargets.filter(function (w) { return exactTargets.has(parseInt(w.id, 10)); })
                : sessionWordLookup
                ? filteredByPromptTargets.filter(function (w) {
                    return rowMatchesWordLookup(w, sessionWordLookup);
                })
                : filteredByPromptTargets.slice();

            if (processingOptions.curriculumReview) {
                const seen = new Set();
                filteredBySession = filteredBySession.filter(function (row) {
                    const id = curriculumProgressWordId(row);
                    if (!id || !sessionWordLookup[id] || seen.has(id)) return false;
                    if (processingOptions.quizMode === 'gender' && Number(row.id) !== id) return false;
                    if (processingOptions.quizMode === 'listening' && !window.LLFlashcards?.Modes?.Listening?.getPromptAudioUrl?.(row)) return false;
                    seen.add(id);
                    return true;
                });
            }

            decorateOfflineWords(filteredByCategory);
            decorateOfflineWords(filteredBySession);

            // Both ordering helpers return a new array. Spreading a large
            // category into push() can exceed the engine's argument limit.
            const order = shouldPreserveWordOrder() ? orderWordsForCurrentLaunch : randomlySort;
            window.optionWordsByCategory[categoryName] = order(filteredByCategory);
            window.wordsByCategory[categoryName] = order(filteredBySession);
        }

        /**
         * Validates and installs the exact per-category rows prepared by a bounded launch.
         * A bounded plan must never fall back to category AJAX because that can both fan out
         * requests and silently widen or shrink the verified session selection.
         *
         * @param {Array<string>} categoryNames Category names selected for this launch.
         * @param {boolean} keepPracticeOptions Earlier batches in this Practice session can still supply replay rounds.
         * @returns {Promise<Object>} Resolves after every category is installed and cached.
         */
        function consumeBoundedPreloadedCategoryData(categoryNames, keepPracticeOptions = false) {
            return Promise.resolve().then(function () {
                if (!isBoundedSelectionPlan()) {
                    throw createBoundedPreloadError('Bounded category data was requested without an active bounded selection plan.');
                }

                const requestedNames = [];
                const seenNames = {};
                (Array.isArray(categoryNames) ? categoryNames : []).forEach(function (value) {
                    const name = String(value || '').trim();
                    const key = normalizeCategoryLookupKey(name);
                    if (name && key && !seenNames[key]) {
                        seenNames[key] = true;
                        requestedNames.push(name);
                    }
                });
                if (!requestedNames.length) {
                    throw createBoundedPreloadError('Bounded category data has no requested categories.');
                }

                const rowsByCategoryId = getBoundedDataMap(
                    'boundedCandidateRowsByCategoryId',
                    'bounded_candidate_rows_by_category_id'
                );
                const ownedIdsByCategoryId = getBoundedDataMap(
                    'sessionWordIdsByCategoryId',
                    'session_word_ids_by_category_id'
                );
                if (!rowsByCategoryId || !ownedIdsByCategoryId) {
                    throw createBoundedPreloadError('Bounded category data is incomplete.', {
                        hasRows: !!rowsByCategoryId,
                        hasOwnership: !!ownedIdsByCategoryId
                    });
                }

                const data = window.llToolsFlashcardsData || {};
                const boundedQuizMode = String(data.quiz_mode || data.quizMode || '').trim().toLowerCase();
                const curriculumReview = !!(getLastLaunchPlan().details || {}).curriculum_exact;
                const levelListening = curriculumReview && boundedQuizMode === 'listening';
                const requiresPracticeOptionPool = boundedQuizMode !== 'self-check' && boundedQuizMode !== 'gender' && !levelListening;
                const sessionWordIds = normalizeWordIdList(data.sessionWordIds || data.session_word_ids || []);
                if (!sessionWordIds.length) {
                    throw createBoundedPreloadError('Bounded category data has no session word IDs.');
                }
                const sessionLookup = createWordIdLookup(sessionWordIds);
                const unionLookup = {};
                const categoryPlans = [];

                requestedNames.forEach(function (categoryName) {
                    const config = getCategoryConfig(categoryName) || {};
                    const categoryId = parseInt(config.id || config.category_id || config.term_id, 10) || 0;
                    const mapKey = String(categoryId);
                    if (!categoryId) {
                        throw createBoundedPreloadError('Bounded category data cannot resolve a category ID.', {
                            category: categoryName
                        });
                    }
                    if (!Object.prototype.hasOwnProperty.call(rowsByCategoryId, mapKey) || !Array.isArray(rowsByCategoryId[mapKey])) {
                        throw createBoundedPreloadError('Bounded category rows are missing for a requested category.', {
                            category: categoryName,
                            categoryId: categoryId
                        });
                    }
                    if (!Object.prototype.hasOwnProperty.call(ownedIdsByCategoryId, mapKey) || !Array.isArray(ownedIdsByCategoryId[mapKey])) {
                        throw createBoundedPreloadError('Bounded category ownership is missing for a requested category.', {
                            category: categoryName,
                            categoryId: categoryId
                        });
                    }

                    const rows = rowsByCategoryId[mapKey];
                    const ownedIds = normalizeWordIdList(ownedIdsByCategoryId[mapKey]);
                    if (!ownedIds.length) {
                        throw createBoundedPreloadError('Bounded category ownership is empty for a requested category.', {
                            category: categoryName,
                            categoryId: categoryId
                        });
                    }
                    const targetRows = rows.filter(function (row) {
                        return !isPromptCardSupportOnlyWord(row);
                    });

                    ownedIds.forEach(function (wordId) {
                        if (!sessionLookup[wordId]) {
                            throw createBoundedPreloadError('Bounded category ownership includes a word outside the session.', {
                                category: categoryName,
                                categoryId: categoryId,
                                wordId: wordId
                            });
                        }
                        if (unionLookup[wordId]) {
                            throw createBoundedPreloadError('A bounded session word is owned by more than one category.', {
                                category: categoryName,
                                categoryId: categoryId,
                                wordId: wordId
                            });
                        }
                        const wordLookup = {};
                        wordLookup[wordId] = true;
                        if (!targetRows.some(function (row) { return rowMatchesWordLookup(row, wordLookup); })) {
                            throw createBoundedPreloadError('Bounded category rows do not cover an owned session word.', {
                                category: categoryName,
                                categoryId: categoryId,
                                wordId: wordId
                            });
                        }
                        unionLookup[wordId] = true;
                    });

                    categoryPlans.push({
                        categoryName: categoryName,
                        categoryId: categoryId,
                        rows: rows,
                        ownedIds: ownedIds
                    });
                });

                const unionIds = Object.keys(unionLookup).map(function (value) { return parseInt(value, 10); });
                if (
                    unionIds.length !== sessionWordIds.length
                    || sessionWordIds.some(function (wordId) { return !unionLookup[wordId]; })
                ) {
                    throw createBoundedPreloadError('Bounded category ownership does not exactly match the session word IDs.', {
                        sessionCount: sessionWordIds.length,
                        ownedCount: unionIds.length
                    });
                }

                window.wordsByCategory = window.wordsByCategory || {};
                window.optionWordsByCategory = window.optionWordsByCategory || {};
                window.categoryRoundCount = window.categoryRoundCount || {};
                const wordsetKey = ensureWordsetCacheKey(keepPracticeOptions);
                const previousState = {};
                categoryPlans.forEach(function (plan) {
                    const name = plan.categoryName;
                    previousState[name] = {
                        hadWords: Object.prototype.hasOwnProperty.call(window.wordsByCategory, name),
                        words: window.wordsByCategory[name],
                        hadOptions: Object.prototype.hasOwnProperty.call(window.optionWordsByCategory, name),
                        options: window.optionWordsByCategory[name],
                        hadRoundCount: Object.prototype.hasOwnProperty.call(window.categoryRoundCount, name),
                        roundCount: window.categoryRoundCount[name]
                    };
                });

                try {
                    categoryPlans.forEach(function (plan) {
                        const clonedRows = plan.rows.map(function (row) {
                            return row && typeof row === 'object' ? Object.assign({}, row) : row;
                        });
                        processFetchedWordData(clonedRows, plan.categoryName, {
                            sessionWordIds: plan.ownedIds,
                            curriculumReview: curriculumReview,
                            quizMode: boundedQuizMode
                        });
                        const activeRows = window.wordsByCategory[plan.categoryName] || [];
                        const missingOwnedId = plan.ownedIds.find(function (wordId) {
                            const lookup = {};
                            lookup[wordId] = true;
                            return !activeRows.some(function (row) {
                                return curriculumReview ? curriculumProgressWordId(row) === wordId : rowMatchesWordLookup(row, lookup);
                            });
                        });
                        if (missingOwnedId) {
                            throw createBoundedPreloadError('A bounded session word did not survive runtime filtering.', {
                                category: plan.categoryName,
                                categoryId: plan.categoryId,
                                wordId: missingOwnedId
                            });
                        }

                        const optionRows = window.optionWordsByCategory[plan.categoryName] || [];
                        const distinctOptionIds = {};
                        optionRows.forEach(function (row) {
                            // A prompt-card row and its canonical answer/support row
                            // represent the same answer identity even though their post
                            // IDs differ. Counting both would allow an indistinguishable
                            // two-card round through this preload boundary.
                            const canonicalAnswerId = parseInt(row && row.answer_word_id, 10) || 0;
                            const optionId = canonicalAnswerId > 0
                                ? String(canonicalAnswerId)
                                : (row && row.id !== undefined && row.id !== null
                                    ? String(row.id).trim()
                                    : '');
                            if (optionId !== '') {
                                distinctOptionIds[optionId] = true;
                            }
                        });
                        if (requiresPracticeOptionPool && Object.keys(distinctOptionIds).length < 2) {
                            const categoryConfig = getCategoryConfig(plan.categoryName) || {};
                            const optionType = String(categoryConfig.option_type || categoryConfig.mode || '').trim().toLowerCase();
                            const textFallbackIsSupported = [
                                'text',
                                'text_title',
                                'text_translation'
                            ].indexOf(optionType) !== -1;
                            const normalizeFallbackText = function (value) {
                                const base = (value === null || value === undefined) ? '' : String(value).trim();
                                if (base === '') return '';
                                const prepared = base.replace(/[I\u0130]/g, function (character) {
                                    return character === 'I' ? '\u0131' : 'i';
                                });
                                let lowered = prepared;
                                try {
                                    lowered = prepared.toLocaleLowerCase('tr');
                                } catch (_) {
                                    lowered = prepared.toLowerCase();
                                }
                                return lowered.replace(/\u0307/g, '');
                            };
                            const everyTargetHasTextFallback = textFallbackIsSupported && activeRows.length > 0 && activeRows.every(function (row) {
                                const renderedTargetTexts = {};
                                [row && row.title, row && row.label].forEach(function (value) {
                                    const key = normalizeFallbackText(value);
                                    if (key) renderedTargetTexts[key] = true;
                                });
                                if (optionType === 'text_translation') {
                                    [row && row.translation].forEach(function (value) {
                                        const key = normalizeFallbackText(value);
                                        if (key) renderedTargetTexts[key] = true;
                                    });
                                    const recordingTranslations = row && row.recording_translations_by_type;
                                    if (recordingTranslations && typeof recordingTranslations === 'object') {
                                        Object.keys(recordingTranslations).forEach(function (recordingType) {
                                            const key = normalizeFallbackText(recordingTranslations[recordingType]);
                                            if (key) renderedTargetTexts[key] = true;
                                        });
                                    }
                                    (Array.isArray(row && row.audio_files) ? row.audio_files : []).forEach(function (audioFile) {
                                        const key = normalizeFallbackText(audioFile && audioFile.recording_translation);
                                        if (key) renderedTargetTexts[key] = true;
                                    });
                                }
                                return Array.isArray(row && row.specific_wrong_answer_texts)
                                    && row.specific_wrong_answer_texts.some(function (value) {
                                        const normalizedValue = normalizeFallbackText(value);
                                        return normalizedValue !== '' && !renderedTargetTexts[normalizedValue];
                                    });
                            });
                            if (!everyTargetHasTextFallback) {
                                throw createBoundedPreloadError('Bounded category data has fewer than two usable quiz options.', {
                                    category: plan.categoryName,
                                    categoryId: plan.categoryId,
                                    availableOptions: Object.keys(distinctOptionIds).length,
                                    requiredOptions: 2
                                });
                            }
                        }
                    });
                } catch (error) {
                    categoryPlans.forEach(function (plan) {
                        const name = plan.categoryName;
                        const previous = previousState[name] || {};
                        if (previous.hadWords) window.wordsByCategory[name] = previous.words;
                        else delete window.wordsByCategory[name];
                        if (previous.hadOptions) window.optionWordsByCategory[name] = previous.options;
                        else delete window.optionWordsByCategory[name];
                        if (previous.hadRoundCount) window.categoryRoundCount[name] = previous.roundCount;
                        else delete window.categoryRoundCount[name];
                    });
                    throw error;
                }

                categoryPlans.forEach(function (plan) {
                    // A later batch can replace this lesson's options while a missed target
                    // still needs its original distractors. Only that queued target uses them.
                    const priorOptions = previousState[plan.categoryName].options;
                    const queue = window.LLFlashcards?.State?.categoryRepetitionQueues?.[plan.categoryName];
                    if (keepPracticeOptions && Array.isArray(priorOptions) && Array.isArray(queue)) {
                        queue.forEach(entry => {
                            const target = entry?.wordData;
                            if (target && typeof target === 'object' && !practiceReplayOptions.has(target)) {
                                practiceReplayOptions.set(target, priorOptions);
                            }
                        });
                    }
                    const cacheKey = wordsetKey + '::' + plan.categoryName;
                    if (!loadedCategories.includes(cacheKey)) {
                        loadedCategories.push(cacheKey);
                    }
                });

                return {
                    success: true,
                    boundedPreloaded: true,
                    categories: requestedNames.slice(),
                    sessionWordIds: sessionWordIds.slice()
                };
            });
        }

        /**
         * Loads resources for a specific category via AJAX.
         *
         * @param {string} categoryName - The name of the category.
         * @param {function} callback - Callback to execute after loading.
         */
        function loadResourcesForCategory(categoryName, callback, options) {
            const opts = options || {};
            const earlyCallback = opts.earlyCallback === true;
            // Keep background categories from downloading every recording and
            // picture ahead of the current prompt. Each round loads its own media.
            const skipCategoryPreload = opts.skipCategoryPreload === true
                || (quizAttemptMode === 'practice' && window.llToolsFlashcardsData?.incrementalPractice === true);
            const wordsetKey = ensureWordsetCacheKey();
            const scope = loadScope;
            const requestIsCurrent = function () {
                return scope === loadScope && !opts.signal?.aborted
                    && (typeof opts.isRequestCurrent !== 'function' || opts.isRequestCurrent() !== false);
            };
            const cacheKey = wordsetKey + '::' + categoryName;

            if (!requestIsCurrent()) {
                return Promise.resolve({ cancelled: true, category: categoryName });
            }
            if (loadedCategories.includes(cacheKey)) {
                if (typeof callback === 'function') callback();
                return Promise.resolve({ cached: true, category: categoryName });
            }

            if (isBoundedSelectionPlan()) {
                if (typeof callback === 'function') callback();
                return Promise.resolve({
                    success: false,
                    category: categoryName,
                    boundedPreloadRequired: true,
                    code: 'll_bounded_preload_required'
                });
            }

            if (getRuntimeMode() === 'offline') {
                const offlineCategoryData = getOfflineCategoryData();
                const offlineCategoryKey = categoryName;
                const offlineFallbackKey = String((getCategoryConfig(categoryName) || {}).name || '').trim();
                const words = Array.isArray(offlineCategoryData[offlineCategoryKey])
                    ? offlineCategoryData[offlineCategoryKey]
                    : (Array.isArray(offlineCategoryData[offlineFallbackKey]) ? offlineCategoryData[offlineFallbackKey] : null);
                let callbackInvoked = false;
                const invokeCallbackOnce = function () {
                    if (callbackInvoked) {
                        return;
                    }
                    callbackInvoked = true;
                    if (typeof callback === 'function') {
                        try { callback(); } catch (_) { /* no-op */ }
                    }
                };

                if (!words) {
                    console.error('Offline flashcard data missing category:', categoryName);
                    invokeCallbackOnce();
                    return Promise.resolve({ success: false, category: categoryName, offline: true, missing: true });
                }

                const offlineLimit = getQuestionLimit(categoryName);
                processFetchedWordData(words, categoryName, offlineLimit
                    ? { targetItemIds: getOfflineSampleIds(words, offlineLimit) } : undefined);
                if (!loadedCategories.includes(cacheKey)) {
                    loadedCategories.push(cacheKey);
                }

                if (earlyCallback) {
                    invokeCallbackOnce();
                    if (!skipCategoryPreload && requestIsCurrent()) {
                        preloadCategoryResources(categoryName);
                    }
                } else if (!skipCategoryPreload) {
                    preloadCategoryResources(categoryName, invokeCallbackOnce);
                } else {
                    invokeCallbackOnce();
                }

                return Promise.resolve({ success: true, category: categoryName, offline: true });
            }

            const displayMode = window.getCategoryDisplayMode(categoryName);
            const cfg = getCategoryConfig(categoryName);
            const wordset = window.llToolsFlashcardsData?.wordset || '';
            const wsFallback = !!(window.llToolsFlashcardsData && window.llToolsFlashcardsData.wordsetFallback);
            const nonce = (window.llToolsFlashcardsData && (window.llToolsFlashcardsData.ajaxNonce || window.llToolsFlashcardsData._ajax_nonce || window.llToolsFlashcardsData.nonce)) || '';
            const candidateWordIds = normalizeWordIdList(
                (window.llToolsFlashcardsData && (window.llToolsFlashcardsData.sessionWordIds || window.llToolsFlashcardsData.session_word_ids)) || []
            );

            const payload = {
                action: candidateWordIds.length ? 'll_get_words_by_category' : 'll_get_flashcard_payload_page',
                category: String(cfg.name || categoryName || '').trim(),
                category_slug: String(cfg.slug || '').trim(),
                category_id: parseInt(cfg.id, 10) || 0,
                display_mode: displayMode,
                wordset: wordset,  // This ensures wordset is always passed
                wordset_fallback: wsFallback ? '1' : '0',
                prompt_type: cfg.prompt_type || 'audio',
                option_type: cfg.option_type || displayMode,
                locale: String(window.llToolsFlashcardsData && window.llToolsFlashcardsData.sortLocale || ''),
                page_size: '200'
            };
            if (nonce) {
                payload._ajax_nonce = nonce;
            }
            const questionLimit = getQuestionLimit(categoryName);
            if (questionLimit) {
                payload.sample_seed = quizSampleSeed;
            }
            if (candidateWordIds.length) {
                payload.candidate_word_ids = candidateWordIds.join(',');
                payload.include_option_pool = '1';
                payload.option_pool_limit = String(SESSION_OPTION_POOL_LIMIT);
            }
            const requestId = ++requestSerial;
            const categoryLoadStartedAt = Date.now();
            let callbackInvoked = false;
            const usesPagedPayload = candidateWordIds.length === 0;
            const firstListeningPage = usesPagedPayload && opts.firstListeningPage === true && !questionLimit;
            const resume = usesPagedPayload && partialListeningPages.get(cacheKey);
            if (resume) payload.cursor = resume.cursor;
            else if (firstListeningPage) payload.page_size = '12';
            const seenCursors = new Set();
            let pageGeneration = resume?.generation || '';
            let accumulatedPageRows = resume ? resume.rows.slice() : [];
            let accumulatedSampleIds = [];
            let sampleTotal = null;
            let pageRestartCount = 0;
            let payloadWarmingDeadlineAt = 0;
            let lastPayloadWarmingFailure = null;

            function hasValidRows(rows) {
                return Array.isArray(rows) && rows.every(row => row && typeof row === 'object' && !Array.isArray(row));
            }

            function acceptListeningStarter(rows, nextCursor) {
                processFetchedWordData(rows, categoryName);
                const listening = window.LLFlashcards?.Modes?.Listening;
                if (nextCursor) {
                    if (!window.wordsByCategory[categoryName].some(row =>
                        curriculumProgressWordId(row) && listening?.getPromptAudioUrl(row))) return false;
                    partialListeningPages.set(cacheKey, {cursor: nextCursor, rows, generation: pageGeneration});
                } else {
                    partialListeningPages.delete(cacheKey);
                    loadedCategories.push(cacheKey);
                }
                invokeCallbackOnce();
                return true;
            }

            if (firstListeningPage && !resume && requestIsCurrent()) {
                const starter = window.llToolsFlashcardsData.levelListeningStarterPage;
                delete window.llToolsFlashcardsData.levelListeningStarterPage;
                if (starter?.category_id === payload.category_id && hasValidRows(starter.rows)
                    && starter.rows.length > 0 && starter.rows.length <= 12 && typeof starter.next_cursor === 'string') {
                    pageGeneration = starter.generation || '';
                    if (acceptListeningStarter(starter.rows, starter.next_cursor)) {
                        return Promise.resolve({success: true, category: categoryName, partial: !!starter.next_cursor});
                    }
                    accumulatedPageRows = starter.rows.slice();
                    payload.cursor = starter.next_cursor;
                    payload.page_size = '200';
                }
            }

            function invokeCallbackOnce() {
                if (callbackInvoked) {
                    return;
                }
                callbackInvoked = true;
                if (typeof callback === 'function') {
                    try { callback(); } catch (_) { /* no-op */ }
                }
            }

            function isStaleRequest() {
                return !requestIsCurrent() || wordsetKey !== getWordsetKey() || inFlightRequests[cacheKey] !== requestId;
            }

            function invalidPayload(code = 'invalid_flashcard_payload') {
                delete inFlightRequests[cacheKey];
                if (partialListeningPages.delete(cacheKey)) {
                    // The retry needs a fresh first page. Leaving starter rows
                    // without their cursor would look like a complete lesson.
                    delete window.wordsByCategory[categoryName];
                    delete window.optionWordsByCategory[categoryName];
                }
                recordAjaxFailure(null, 'error', code, {retrying: false, code});
                invokeCallbackOnce();
                return {success: false, category: categoryName, code};
            }

            function recordAjaxStart(attempt) {
                try {
                    window.__LL_LAST_WORDS_AJAX = {
                        startedAt: Date.now(),
                        category: categoryName,
                        attempt: attempt,
                        url: (window.llToolsFlashcardsData && window.llToolsFlashcardsData.ajaxurl) ? window.llToolsFlashcardsData.ajaxurl : '',
                        page: window.location && window.location.href ? window.location.href : '',
                        payload: Object.assign({}, payload)
                    };
                } catch (_) {}
            }

            function recordAjaxCompletion(response) {
                try {
                    if (window.__LL_LAST_WORDS_AJAX) {
                        window.__LL_LAST_WORDS_AJAX.endedAt = Date.now();
                        window.__LL_LAST_WORDS_AJAX.response = response;
                    }
                } catch (_) {}
            }

            function recordAjaxFailure(xhr, status, error, extra) {
                try {
                    if (window.__LL_LAST_WORDS_AJAX) {
                        window.__LL_LAST_WORDS_AJAX.endedAt = Date.now();
                        window.__LL_LAST_WORDS_AJAX.error = Object.assign({
                            status: status,
                            error: error,
                            httpStatus: xhr && typeof xhr.status !== 'undefined' ? xhr.status : null,
                            responseText: xhr && typeof xhr.responseText === 'string' ? xhr.responseText : ''
                        }, extra || {});
                    }
                } catch (_) {}
            }

            function finishPayloadWarmingTimeout(attemptNumber) {
                const failure = lastPayloadWarmingFailure || {};
                const xhr = failure.xhr || null;
                const status = failure.status || 'error';
                const error = failure.error || 'cache_warming_timeout';
                const httpStatus = xhr && typeof xhr.status !== 'undefined'
                    ? xhr.status
                    : 429;

                if (inFlightRequests[cacheKey] === requestId) {
                    delete inFlightRequests[cacheKey];
                }
                delete payload.cursor;
                recordAjaxFailure(xhr, status, error, {
                    retrying: false,
                    code: 'cache_warming_timeout',
                    retryable: true,
                    timedOut: true,
                    attempt: attemptNumber
                });
                console.warn('Flashcard payload warming timed out for category:', categoryName, {
                    attempt: attemptNumber,
                    httpStatus: httpStatus
                });
                invokeCallbackOnce();

                return {
                    success: false,
                    category: categoryName,
                    httpStatus: httpStatus,
                    code: 'cache_warming_timeout',
                    retryable: true,
                    timedOut: true
                };
            }

            function runAjaxAttempt(attempt) {
                const attemptNumber = Math.max(1, parseInt(attempt, 10) || 1);
                if (!requestIsCurrent()) {
                    if (inFlightRequests[cacheKey] === requestId) {
                        delete inFlightRequests[cacheKey];
                    }
                    return Promise.resolve({ cancelled: true, category: categoryName });
                }
                if (loadedCategories.includes(cacheKey)) {
                    if (inFlightRequests[cacheKey] === requestId) {
                        delete inFlightRequests[cacheKey];
                    }
                    invokeCallbackOnce();
                    return Promise.resolve({ cached: true, category: categoryName });
                }

                if (wordsetKey !== getWordsetKey()) {
                    if (inFlightRequests[cacheKey] === requestId) {
                        delete inFlightRequests[cacheKey];
                    }
                    return Promise.resolve({ stale: true, category: categoryName });
                }
                if (payloadWarmingDeadlineAt > 0 && Date.now() >= payloadWarmingDeadlineAt) {
                    return Promise.resolve(finishPayloadWarmingTimeout(attemptNumber));
                }

                inFlightRequests[cacheKey] = requestId;
                recordAjaxStart(attemptNumber);

                const attemptTuning = getPreloadTuning();
                let requestTimeoutMs = attemptTuning.categoryAjaxTimeoutMs;
                let warmingDeadlineBoundRequest = false;
                if (payloadWarmingDeadlineAt > 0) {
                    const remainingDeadlineMs = Math.max(1, payloadWarmingDeadlineAt - Date.now());
                    if (remainingDeadlineMs < requestTimeoutMs) {
                        requestTimeoutMs = remainingDeadlineMs;
                        warmingDeadlineBoundRequest = true;
                    }
                }

                return new Promise(function (resolve) {
                    const xhr = $.ajax({
                        url: llToolsFlashcardsData.ajaxurl,
                        method: 'POST',
                        dataType: 'json',
                        timeout: requestTimeoutMs,
                        data: payload,
                        success: function (response) {
                            // Ignore stale responses from previous wordset/session requests.
                            if (isStaleRequest()) {
                                if (inFlightRequests[cacheKey] === requestId) {
                                    delete inFlightRequests[cacheKey];
                                }
                                resolve({ stale: true, category: categoryName });
                                return;
                            }
                            if (response?.success) {
                                let fetchedRows = response.data;
                                if (usesPagedPayload && !Array.isArray(response.data)) {
                                    const page = response.data;
                                    const nextCursor = String(page?.next_cursor || '').trim();
                                    if (payload.cursor) seenCursors.add(payload.cursor);
                                    if (!hasValidRows(page?.rows)
                                        || (pageGeneration && page.generation !== pageGeneration)
                                        || (nextCursor && seenCursors.has(nextCursor))
                                        || (typeof page.complete === 'boolean' && page.complete === !!nextCursor)) {
                                        resolve(invalidPayload());
                                        return;
                                    }
                                    pageGeneration = page.generation || '';
                                    for (const row of page.rows) accumulatedPageRows.push(row);
                                    if (questionLimit) {
                                        if (!Array.isArray(page.sample_target_ids)
                                            || !Number.isInteger(page.sample_total)
                                            || (sampleTotal !== null && sampleTotal !== page.sample_total)) {
                                            resolve(invalidPayload('invalid_quiz_sample'));
                                            return;
                                        }
                                        sampleTotal = page.sample_total;
                                        for (const id of page.sample_target_ids) accumulatedSampleIds.push(id);
                                    }
                                    if (nextCursor) {
                                        if (firstListeningPage) {
                                            if (acceptListeningStarter(accumulatedPageRows, nextCursor)) {
                                                delete inFlightRequests[cacheKey];
                                                recordAjaxCompletion(response);
                                                resolve({success: true, category: categoryName, partial: true});
                                                return;
                                            }
                                            payload.page_size = '200';
                                        }
                                        payload.cursor = nextCursor;
                                        resolve(runAjaxAttempt(1));
                                        return;
                                    }
                                    fetchedRows = accumulatedPageRows;
                                } else if (payload.cursor || !hasValidRows(fetchedRows)) {
                                    // Legacy array responses are valid only as a single page.
                                    resolve(invalidPayload());
                                    return;
                                }
                                if (questionLimit) {
                                    const ids = new Set(accumulatedSampleIds);
                                    if (sampleTotal === null || ids.size !== sampleTotal || accumulatedSampleIds.length !== sampleTotal) {
                                        resolve(invalidPayload('invalid_quiz_sample'));
                                        return;
                                    }
                                    fetchedRows = Array.from(new Map(fetchedRows.map(function (row) { return [row.id, row]; })).values());
                                }
                                delete payload.cursor;
                                partialListeningPages.delete(cacheKey);
                                delete inFlightRequests[cacheKey];
                                recordAjaxCompletion(response);
                                processFetchedWordData(fetchedRows, categoryName, questionLimit
                                    ? { targetItemIds: accumulatedSampleIds } : undefined);
                                if (!loadedCategories.includes(cacheKey)) {
                                    loadedCategories.push(cacheKey);
                                }
                                if (earlyCallback) {
                                    // Let the caller continue as soon as data is available; optional preload continues in background.
                                    invokeCallbackOnce();
                                    if (!skipCategoryPreload && requestIsCurrent()) {
                                        preloadCategoryResources(categoryName);
                                    }
                                } else if (!skipCategoryPreload) {
                                    preloadCategoryResources(categoryName, invokeCallbackOnce);
                                } else {
                                    invokeCallbackOnce();
                                }
                            } else {
                                delete inFlightRequests[cacheKey];
                                recordAjaxCompletion(response);
                                console.error('Failed to load words for category:', categoryName, response);
                                invokeCallbackOnce();
                            }
                            resolve({ success: !!response?.success, category: categoryName });
                        },
                        error: function (xhr, status, error) {
                            if (isStaleRequest()) {
                                if (inFlightRequests[cacheKey] === requestId) {
                                    delete inFlightRequests[cacheKey];
                                }
                                resolve({ stale: true, category: categoryName });
                                return;
                            }

                            const httpStatus = xhr && typeof xhr.status !== 'undefined' ? xhr.status : null;
                            const retryCfg = attemptTuning;
                            const responseData = xhr
                                && xhr.responseJSON
                                && xhr.responseJSON.data
                                && typeof xhr.responseJSON.data === 'object'
                                ? xhr.responseJSON.data
                                : {};
                            const responseCode = String(responseData.code || '');
                            const isTypedPayloadWarming = usesPagedPayload
                                && httpStatus === 429
                                && responseCode === 'cache_warming';

                            if (
                                payloadWarmingDeadlineAt > 0
                                && warmingDeadlineBoundRequest
                                && String(status || '').toLowerCase() === 'timeout'
                            ) {
                                lastPayloadWarmingFailure = { xhr: xhr, status: status, error: error };
                                resolve(finishPayloadWarmingTimeout(attemptNumber));
                                return;
                            }

                            if (isTypedPayloadWarming) {
                                lastPayloadWarmingFailure = { xhr: xhr, status: status, error: error };
                                if (payloadWarmingDeadlineAt <= 0) {
                                    payloadWarmingDeadlineAt = categoryLoadStartedAt + retryCfg.categoryPayloadWarmingDeadlineMs;
                                }

                                const retryDelayMs = getCategoryAjaxRetryDelayMs(xhr, attemptNumber);
                                const remainingDeadlineMs = payloadWarmingDeadlineAt - Date.now();
                                const canRetryWarming = attemptNumber <= retryCfg.categoryPayloadWarmingMaxRetries
                                    && remainingDeadlineMs > retryDelayMs;
                                if (canRetryWarming) {
                                    recordAjaxFailure(xhr, status, error, {
                                        retrying: true,
                                        retryDelayMs: retryDelayMs,
                                        warmingDeadlineAt: payloadWarmingDeadlineAt
                                    });
                                    console.warn('AJAX rate-limited for category; retrying with backoff:', categoryName, {
                                        attempt: attemptNumber,
                                        retryDelayMs: retryDelayMs,
                                        httpStatus: httpStatus
                                    });
                                    resolve(wait(retryDelayMs, scope.signal, opts.signal).then(function () {
                                        return runAjaxAttempt(attemptNumber + 1);
                                    }));
                                    return;
                                }

                                resolve(finishPayloadWarmingTimeout(attemptNumber));
                                return;
                            }

                            const canRetry429 = httpStatus === 429
                                && attemptNumber <= retryCfg.categoryAjaxMaxRetriesOn429;
                            if (canRetry429) {
                                const retryDelayMs = getCategoryAjaxRetryDelayMs(xhr, attemptNumber);
                                recordAjaxFailure(xhr, status, error, {
                                    retrying: true,
                                    retryDelayMs: retryDelayMs
                                });
                                console.warn('AJAX rate-limited for category; retrying with backoff:', categoryName, {
                                    attempt: attemptNumber,
                                    retryDelayMs: retryDelayMs,
                                    httpStatus: httpStatus
                                });
                                resolve(wait(retryDelayMs, scope.signal, opts.signal).then(function () {
                                    return runAjaxAttempt(attemptNumber + 1);
                                }));
                                return;
                            }
                            if (
                                usesPagedPayload
                                && httpStatus === 409
                                && responseCode === 'restart_required'
                                && pageRestartCount < 1
                            ) {
                                pageRestartCount += 1;
                                seenCursors.clear();
                                pageGeneration = '';
                                accumulatedPageRows = [];
                                accumulatedSampleIds = [];
                                sampleTotal = null;
                                delete payload.cursor;
                                resolve(runAjaxAttempt(1));
                                return;
                            }

                            delete inFlightRequests[cacheKey];
                            recordAjaxFailure(xhr, status, error);
                            console.error('AJAX request failed for category:', categoryName, {
                                status: status,
                                error: error,
                                httpStatus: httpStatus,
                                responseText: xhr && typeof xhr.responseText === 'string' ? xhr.responseText : ''
                            });
                            invokeCallbackOnce();
                            resolve({
                                success: false,
                                category: categoryName,
                                httpStatus: httpStatus,
                                timedOut: String(status || '').toLowerCase() === 'timeout'
                            });
                        }
                    });
                    if (xhr?.abort && xhr?.always) {
                        const abort = () => xhr.abort();
                        scope.signal?.addEventListener('abort', abort, {once: true});
                        opts.signal?.addEventListener('abort', abort, {once: true});
                        xhr.always(() => {
                            scope.signal?.removeEventListener('abort', abort);
                            opts.signal?.removeEventListener('abort', abort);
                        });
                    }
                });
            }

            return enqueueCategoryAjaxRequest(categoryName, function () {
                if (!requestIsCurrent()) {
                    return Promise.resolve({ cancelled: true, category: categoryName });
                }
                if (loadedCategories.includes(cacheKey)) {
                    invokeCallbackOnce();
                    return Promise.resolve({ cached: true, category: categoryName });
                }
                return runAjaxAttempt(1);
            }).catch(function (err) {
                if (!requestIsCurrent()) return { cancelled: true, category: categoryName };
                console.error('Category request queue failed for category:', categoryName, err);
                if (inFlightRequests[cacheKey] === requestId) {
                    delete inFlightRequests[cacheKey];
                }
                invokeCallbackOnce();
                return { success: false, category: categoryName };
            });
        }

        /**
         * Preloads resources for a category in chunks to optimize performance,
         * but doesn't block the user from starting the quiz after the first chunk.
         *
         * @param {string} categoryName - The name of the category.
         * @param {function} onFirstChunkLoaded - Callback invoked once the first chunk has finished loading.
         */
        function preloadCategoryResources(categoryName, onFirstChunkLoaded) {
            const scope = loadScope;
            const words = window.wordsByCategory[categoryName] || [];
            const totalWords = words.length;
            if (totalWords === 0) {
                if (typeof onFirstChunkLoaded === 'function') {
                    onFirstChunkLoaded();
                }
                return;
            }

            const tuning = getPreloadTuning();
            const chunkSize = Math.max(1, Math.min(totalWords, tuning.categoryMediaChunkSize));
            const chunkDelayMs = Math.max(0, tuning.categoryMediaChunkDelayMs || 0);
            let currentIndex = 0;
            const displayMode = window.getCategoryDisplayMode(categoryName);
            const cfg = getCategoryConfig(categoryName);
            const needsAudio = categoryRequiresAudio(cfg);
            const needsImage = categoryRequiresImage(cfg, displayMode);

            let hasTriggeredFirstChunkLoad = false; // Ensure we only fire onFirstChunkLoaded once

            function loadNextChunk() {
                if (scope !== loadScope || currentIndex >= totalWords) {
                    // All chunks loaded, we're done.
                    return;
                }

                // Get the slice of words for this chunk
                const end = Math.min(currentIndex + chunkSize, totalWords);
                const chunk = words.slice(currentIndex, end);

                const chunkWorkerCount = Math.max(1, Math.min(chunk.length, tuning.categoryMediaChunkConcurrency));
                let chunkCursor = 0;

                const loadChunk = function () {
                    const workers = [];
                    const runWorker = function () {
                        if (scope !== loadScope || chunkCursor >= chunk.length) {
                            return Promise.resolve();
                        }
                        const index = chunkCursor;
                        chunkCursor += 1;
                        const word = chunk[index];
                        return Promise.all([
                            (needsAudio && word && word.audio ? loadAudio(word.audio) : Promise.resolve()),
                            (needsImage && getPromptImageUrl(word) ? loadImage(getPromptImageUrl(word)) : Promise.resolve()),
                            (needsImage && getAnswerImageUrl(word) && getAnswerImageUrl(word) !== getPromptImageUrl(word) ? loadImage(getAnswerImageUrl(word)) : Promise.resolve())
                        ]).catch(function () {
                            return [];
                        }).then(runWorker);
                    };

                    for (let i = 0; i < chunkWorkerCount; i += 1) {
                        workers.push(runWorker());
                    }
                    return Promise.all(workers);
                };

                // Once all items in the chunk are loaded (or failed), move to the next chunk
                Promise.resolve(loadChunk()).catch(function () {
                    return [];
                }).then(() => {
                    if (scope !== loadScope) return;
                    currentIndex = end;

                    // After loading the first chunk, proceed with the callback function
                    if (!hasTriggeredFirstChunkLoad) {
                        hasTriggeredFirstChunkLoad = true;
                        if (typeof onFirstChunkLoaded === 'function') {
                            onFirstChunkLoaded();
                        }

                    }

                    // Continue loading subsequent chunks in the background
                    if (scope !== loadScope || currentIndex >= totalWords) return;
                    if (chunkDelayMs > 0) {
                        wait(chunkDelayMs, scope.signal).then(loadNextChunk);
                    } else {
                        loadNextChunk();
                    }
                });
            }

            // Start loading the first chunk
            loadNextChunk();
        }

        /**
         * Preloads the next set of categories.
         *
         * @param {number} numberToPreload - Number of categories to preload.
         */
        function preloadNextCategories(numberToPreload = 1) {
            numberToPreload = getNextCategoryPreloadCount(numberToPreload);
            if (numberToPreload <= 0) {
                return;
            }
            const prefix = ensureWordsetCacheKey() + '::';
            const loaded = new Set(loadedCategories);
            for (const categoryName of window.categoryNames) {
                const cacheKey = prefix + categoryName;
                if (!loaded.has(cacheKey) && !inFlightRequests[cacheKey]) {
                    loaded.add(cacheKey);
                    loadResourcesForCategory(categoryName);
                    if (--numberToPreload <= 0) break;
                }
            }
        }

        function isCategoryLoaded(categoryName) {
            const name = String(categoryName || '').trim();
            if (!name) {
                return false;
            }
            const rows = window.wordsByCategory && window.wordsByCategory[name];
            if (Array.isArray(rows) && rows.length > 0) {
                return true;
            }
            const cacheKey = ensureWordsetCacheKey() + '::' + name;
            return loadedCategories.includes(cacheKey) || loadedCategories.includes(name);
        }

        function isCategoryLoading(categoryName) {
            const name = String(categoryName || '').trim();
            if (!name) {
                return false;
            }
            const cacheKey = ensureWordsetCacheKey() + '::' + name;
            return !!inFlightRequests[cacheKey];
        }

        /**
         * Loads resources for a specific word based on display mode.
         *
         * @param {Object} word - The word object.
         * @param {string} displayMode - The display mode ('image' or 'text').
         * @returns {Promise<Object>} Resolves with per-media readiness.
         */
        function loadResourcesForWord(word, displayMode, categoryName, categoryConfig, options) {
            if (!word) {
                return Promise.resolve({
                    ready: false,
                    missingWord: true,
                    audioReady: false,
                    imageReady: false
                });
            }
            const opts = options || {};
            const cfg = categoryConfig || getCategoryConfig(categoryName || (window.LLFlashcards && window.LLFlashcards.State && window.LLFlashcards.State.currentCategoryName) || '');
            const needsAudio = categoryRequiresAudio(cfg);
            const needsImage = categoryRequiresImage(cfg, displayMode);
            const shouldPreloadAudio = needsAudio && !opts.skipAudioPreload;
            const shouldPreloadImage = needsImage && !opts.skipImagePreload;
            const audioSource = String(opts.audioSource || 'answer').trim().toLowerCase();
            const util = getUtil();
            const audioURL = audioSource === 'prompt'
                ? ((util && typeof util.getPromptAudioUrl === 'function')
                    ? util.getPromptAudioUrl(word)
                    : ((typeof word.audio === 'string') ? word.audio : ''))
                : ((util && typeof util.getAnswerAudioUrl === 'function')
                    ? util.getAnswerAudioUrl(word)
                    : ((typeof word.audio === 'string') ? word.audio : ''));
            const imageSource = String(opts.imageSource || (audioSource === 'prompt' ? 'prompt' : 'answer')).trim().toLowerCase();
            const imageURL = imageSource === 'prompt' ? getPromptImageUrl(word) : getAnswerImageUrl(word);
            const audioPromise = shouldPreloadAudio
                ? (audioURL
                    ? loadAudio(audioURL, {
                        maxRetries: opts.audioRetryCount,
                        timeoutMs: opts.audioTimeoutMs,
                        forceRetry: opts.forceAudioRetry === true
                    })
                    : Promise.resolve({
                        ready: false,
                        missing: true,
                        attempts: 0,
                        url: ''
                    }))
                : Promise.resolve({
                    ready: true,
                    skipped: true,
                    attempts: 0,
                    url: audioURL
                });
            const imagePromise = shouldPreloadImage
                ? (imageURL
                    ? loadImage(imageURL, {
                        maxRetries: opts.imageRetryCount,
                        timeoutMs: opts.imageTimeoutMs,
                        forceRetry: opts.forceImageRetry === true
                    })
                    : Promise.resolve({
                        ready: false,
                        missing: true,
                        attempts: 0,
                        url: ''
                    }))
                : Promise.resolve({
                    ready: true,
                    skipped: true,
                    attempts: 0,
                    url: imageURL
                });
            const preloader = Promise.all([
                audioPromise,
                imagePromise
            ]).then(function (results) {
                const audioResult = results[0] || { ready: !needsAudio };
                const imageResult = results[1] || { ready: !shouldPreloadImage };
                const audioReady = !shouldPreloadAudio || !!audioResult.ready;
                const imageReady = !shouldPreloadImage || !!imageResult.ready;

                return {
                    ready: audioReady && imageReady,
                    audioReady: audioReady,
                    imageReady: imageReady,
                    audio: audioResult,
                    image: imageResult,
                    wordId: parseInt(word.id, 10) || word.id
                };
            });
            // Never let a single media preload failure block rendering of the round.
            // Other callers invoke this without `.catch()`.
            return preloader.catch(function () {
                return {
                    ready: false,
                    audioReady: !needsAudio,
                    imageReady: !shouldPreloadImage,
                    wordId: parseInt(word.id, 10) || word.id
                };
            });
        }

        function resolvePlayableAudio(word) {
            if (!word || typeof word !== 'object') return '';

            const trimString = (value) => (typeof value === 'string') ? value.trim() : '';
            const sanitize = (value) => {
                const trimmed = trimString(value);
                if (!trimmed) return '';
                const lowered = trimmed.toLowerCase();
                if (lowered === 'null' || lowered === 'undefined' || lowered === '#') {
                    return '';
                }
                return trimmed;
            };

            const primaryAudio = sanitize(word.audio);
            if (primaryAudio) {
                word.audio = primaryAudio;
                return primaryAudio;
            }

            let selectedAudio = '';

            try {
                if (window.FlashcardAudio && typeof window.FlashcardAudio.selectBestAudio === 'function') {
                    const preferredOrder = ['question', 'isolation', 'introduction', 'in sentence'];
                    selectedAudio = sanitize(window.FlashcardAudio.selectBestAudio(word, preferredOrder));
                }
            } catch (err) {
                console.warn('FlashcardLoader: Failed to select best audio', err);
            }

            if (!selectedAudio && Array.isArray(word.audio_files)) {
                const fallback = word.audio_files.find(file => file && sanitize(file.url));
                if (fallback) {
                    selectedAudio = sanitize(fallback.url);
                }
            }

            if (selectedAudio) {
                word.audio = selectedAudio;
                return selectedAudio;
            }

            return '';
        }

        return {
            loadedCategories,
            beginQuizAttempt,
            getQuestionLimit,
            loadedResources,
            loadAudio,
            loadImage,
            loadResourcesForCategory,
            preloadCategoryResources,
            preloadNextCategories,
            isCategoryLoaded,
            isCategoryLoading,
            hasPartialListeningPage: name => partialListeningPages.size > 0 && partialListeningPages.has(getWordsetKey() + '::' + name),
            loadResourcesForWord,
            processFetchedWordData,
            curriculumProgressWordId,
            getPracticeReplayOptions: word => practiceReplayOptions.get(word),
            consumeBoundedPreloadedCategoryData,
            randomlySort,
            cancelPendingLoads,
            resetCacheForNewWordset,
        };
    })();

    // Expose FlashcardLoader globally
    window.FlashcardLoader = FlashcardLoader;

})(jQuery);
