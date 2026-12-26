(function (root) {
    'use strict';

    const VALID_IMAGE_SIZES = ['small', 'medium', 'large'];

    const namespace = (root.LLFlashcards = root.LLFlashcards || {});
    const State = namespace.State || {};
    const Dom = namespace.Dom || {};
    const Cards = namespace.Cards || {};
    const Results = namespace.Results || {};
    const Util = namespace.Util || {};
    const FlashcardAudio = root.FlashcardAudio;
    const FlashcardLoader = root.FlashcardLoader;
    const STATES = State.STATES || {};
    let lastListeningConfettiAt = -Infinity;
    let listeningActivityCredited = false;
    let listeningPlayedFullRound = false;

    function bindListeningCelebration(surface, isCurrentRound) {
        surface.addEventListener('click', function (event) {
            if (!isCurrentRound() || event.target?.closest?.('button, a, input, select, textarea, [role="button"]')) return;
            const now = root.performance.now();
            if (now - lastListeningConfettiAt < 350) return;
            lastListeningConfettiAt = now;

            namespace.Effects?.startConfetti?.({
                particleCount: 24,
                angle: 90,
                spread: 85,
                duration: 0,
                origin: {x: event.clientX / root.innerWidth, y: event.clientY / root.innerHeight},
            });
        });
    }

    function getProgressTracker() {
        return root.LLFlashcards && root.LLFlashcards.ProgressTracker
            ? root.LLFlashcards.ProgressTracker
            : null;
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

    function getListeningControlLabel(key) {
        return Util && typeof Util.getMessage === 'function'
            ? Util.getMessage(key, '')
            : '';
    }

    function normalizeStarMode(mode) {
        const val = (mode || '').toString();
        return (val === 'only' || val === 'normal' || val === 'weighted') ? val : 'normal';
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

    function getOrderedListeningWordIds() {
        const data = root.llToolsFlashcardsData || {};
        const plan = getLastLaunchPlan();
        if (plan.mode === 'listening' && plan.details?.curriculum_exact) {
            return normalizeWordIdList(data.logicalSessionWordIds || plan.session_word_ids || data.sessionWordIds);
        }
        const explicitOrder = normalizeWordIdList(
            data.orderedWordIds || data.ordered_word_ids || plan.orderedWordIds || plan.ordered_word_ids
        );
        if (explicitOrder.length) {
            return explicitOrder;
        }

        const preserveWordOrder = parseBooleanFlag(
            (typeof data.preserveWordOrder !== 'undefined') ? data.preserveWordOrder : data.preserve_word_order,
            false
        );
        if (preserveWordOrder || isRapidListeningMode()) {
            return normalizeWordIdList(data.sessionWordIds || data.session_word_ids || plan.sessionWordIds || plan.session_word_ids);
        }
        return [];
    }

    function getOrderedListeningWordRankMap() {
        const orderedIds = getOrderedListeningWordIds();
        const rank = {};
        orderedIds.forEach(function (wordId, idx) {
            rank[wordId] = idx;
        });
        return rank;
    }

    function compareWordsByOrderedIds(a, b, rankMap, fallbackIndexMap) {
        const aId = parseInt(a && a.id, 10);
        const bId = parseInt(b && b.id, 10);
        const aRank = rankMap[aId] ?? rankMap[a?.progress_word_id] ?? Number.MAX_SAFE_INTEGER;
        const bRank = rankMap[bId] ?? rankMap[b?.progress_word_id] ?? Number.MAX_SAFE_INTEGER;
        if (aRank !== bRank) {
            return aRank - bRank;
        }
        const aFallback = fallbackIndexMap && Object.prototype.hasOwnProperty.call(fallbackIndexMap, aId) ? fallbackIndexMap[aId] : Number.MAX_SAFE_INTEGER;
        const bFallback = fallbackIndexMap && Object.prototype.hasOwnProperty.call(fallbackIndexMap, bId) ? fallbackIndexMap[bId] : Number.MAX_SAFE_INTEGER;
        return aFallback - bFallback;
    }

    function sortWordsByOrderedIds(words, rankMap) {
        const list = Array.isArray(words) ? words.slice() : [];
        const ranks = rankMap || getOrderedListeningWordRankMap();
        if (!Object.keys(ranks).length) {
            return list;
        }
        const fallbackIndexMap = {};
        list.forEach(function (word, idx) {
            const wordId = parseInt(word && word.id, 10);
            if (wordId > 0 && !Object.prototype.hasOwnProperty.call(fallbackIndexMap, wordId)) {
                fallbackIndexMap[wordId] = idx;
            }
        });
        return list.sort(function (a, b) {
            return compareWordsByOrderedIds(a, b, ranks, fallbackIndexMap);
        });
    }

    function getRapidListeningGapMs() {
        const data = root.llToolsFlashcardsData || {};
        const raw = (typeof data.rapidListeningGapMs !== 'undefined')
            ? data.rapidListeningGapMs
            : data.rapid_listening_gap_ms;
        const parsed = parseInt(raw, 10);
        const fallback = 750;
        if (!isFinite(parsed)) {
            return fallback;
        }
        return Math.max(250, Math.min(2000, parsed));
    }

    function isChildListening() {
        return Util.isPreReader?.() || parseBooleanFlag(root.llToolsFlashcardsData?.childListening, false);
    }

    function getInitialRapidListeningMode() {
        if (isChildListening()) return false;
        const data = root.llToolsFlashcardsData || {};
        const plan = getLastLaunchPlan();
        const raw = (typeof data.listeningRapidMode !== 'undefined')
            ? data.listeningRapidMode
            : ((typeof data.listening_rapid_mode !== 'undefined')
                ? data.listening_rapid_mode
                : ((typeof plan.listeningRapidMode !== 'undefined') ? plan.listeningRapidMode : plan.listening_rapid_mode));
        return parseBooleanFlag(raw, false);
    }

    function isRapidListeningMode() {
        return !!(State && State.listeningRapidMode);
    }

    function storeRapidListeningMode(enabled) {
        const data = root.llToolsFlashcardsData;
        if (data && typeof data === 'object') {
            data.listeningRapidMode = !!enabled;
            data.listening_rapid_mode = !!enabled;
        }
    }

    // Match learning-mode pause between repetitions
    const INTRO_GAP_MS = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData.introSilenceMs === 'number')
        ? root.llToolsFlashcardsData.introSilenceMs
        : 800;
    const REPEAT_GAP_MS = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData.listeningRepeatGapMs === 'number')
        ? root.llToolsFlashcardsData.listeningRepeatGapMs
        : 700;
    const LISTENING_PREFETCH_BATCH_SIZE = (function () {
        const raw = root.llToolsFlashcardsData && parseInt(root.llToolsFlashcardsData.listeningPreloadBatchSize, 10);
        const fallback = 16;
        const size = (typeof raw === 'number' && isFinite(raw)) ? raw : fallback;
        return Math.max(10, Math.min(20, size));
    })();
    const LISTENING_PREFETCH_TRIGGER_RATIO = 0.5;
    const LISTENING_PREFETCH_CONCURRENCY = 1;
    const LISTENING_PREFETCH_DELAY_MS = 120;
    const LISTENING_PREFETCH_FIRST_BATCH_DELAY_MS = 600;

    let listeningPrefetchQueue = Promise.resolve();
    let listeningPrefetchWindowStart = 0;
    let listeningPrefetchWindowEnd = 0;
    let listeningPrefetchCursor = 0;
    let listeningPrefetchSeenWordIds = {};
    let listeningPrefetchRoundSerial = 0;
    let listeningCategoryOrder = [];
    let listeningCategoryLoadGeneration = 0;
    let categoryLoadController = null;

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

    function isPromptEligibleWord(word) {
        if (!word || typeof word !== 'object') return false;
        const selectionApi = root.LLFlashcards && root.LLFlashcards.Selection;
        if (selectionApi && typeof selectionApi.isWordBlockedFromPromptRounds === 'function') {
            try {
                if (selectionApi.isWordBlockedFromPromptRounds(word)) return false;
            } catch (_) { /* no-op */ }
        }
        return true;
    }

    function isPromptCard(word) {
        return !!(Util && typeof Util.isPromptCard === 'function' && Util.isPromptCard(word));
    }

    function getListeningPromptAudioUrl(target, preferredTypes) {
        if (!target) {
            return '';
        }
        if (isPromptCard(target)) {
            return String((target && target.prompt_audio) || '').trim();
        }
        if (FlashcardAudio && typeof FlashcardAudio.selectBestAudio === 'function') {
            const selected = FlashcardAudio.selectBestAudio(target, preferredTypes || ['isolation', 'question', 'introduction']);
            if (selected) {
                return String(selected).trim();
            }
        }
        if (Util && typeof Util.getPromptAudioUrl === 'function') {
            return String(Util.getPromptAudioUrl(target) || '').trim();
        }
        return '';
    }

    function getListeningAnswerAudioUrl(target, preferredTypes) {
        if (!target) {
            return '';
        }
        const answerAudio = (Util && typeof Util.getAnswerAudioUrl === 'function')
            ? String(Util.getAnswerAudioUrl(target) || '').trim()
            : String((target && target.audio) || '').trim();
        if (answerAudio) {
            return answerAudio;
        }
        if (FlashcardAudio && typeof FlashcardAudio.selectBestAudio === 'function') {
            const selected = FlashcardAudio.selectBestAudio(target, preferredTypes || ['isolation', 'introduction', 'question']);
            if (selected) {
                return String(selected).trim();
            }
        }
        return '';
    }

    function getJQuery() {
        if (root.jQuery) return root.jQuery;
        if (typeof window !== 'undefined' && window.jQuery) return window.jQuery;
        return null;
    }

    function scheduleTimeout(context, fn, delay) {
        if (context && typeof context.setGuardedTimeout === 'function') {
            return context.setGuardedTimeout(fn, delay);
        }
        return setTimeout(fn, delay);
    }

    // Helper: determine the base practice-mode text card dimensions (e.g., 250x150)
    function getPracticeTextBaseDims() {
        const $jq = getJQuery();
        if (!$jq) return { w: 250, h: 150, ratio: (250 / 150) };
        const $probe = $jq('<div>', { class: 'flashcard-container text-based' })
            .css({ position: 'absolute', top: -9999, left: -9999, visibility: 'hidden', display: 'block' })
            .appendTo('body');
        let w = Math.max(1, Math.round($probe.innerWidth()));
        let h = Math.max(1, Math.round($probe.innerHeight()));
        $probe.remove();
        if (!w || !h) { w = 250; h = 150; }
        return { w: w, h: h, ratio: w / h };
    }

    const LISTENING_RATIO_MIN = 0.55;
    const LISTENING_RATIO_MAX = 2.5;
    const LISTENING_RATIO_DEFAULT = 1;

    function clampAspectRatio(val) {
        const n = Number(val);
        if (!n || !isFinite(n) || n <= 0) return null;
        return Math.min(LISTENING_RATIO_MAX, Math.max(LISTENING_RATIO_MIN, n));
    }

    function getFallbackAspectRatio(hasImage) {
        const cached = clampAspectRatio(State.listeningLastAspectRatio);
        if (hasImage && cached) return cached;
        const base = getPracticeTextBaseDims();
        const baseRatio = clampAspectRatio(base.ratio || (250 / 150));
        return baseRatio || LISTENING_RATIO_DEFAULT;
    }

    function resetListeningHistory() {
        State.listeningHistory = [];
    }

    function getListeningHistory() {
        if (!Array.isArray(State.listeningHistory)) {
            State.listeningHistory = [];
        }
        return State.listeningHistory;
    }

    // Track a resumable action for the current listening round so pause/play doesn't skip ahead
    const ListeningPlayback = (function () {
        let resumeFn = null;
        let roundToken = 0;

        function startNewRound() {
            roundToken += 1;
            resumeFn = null;
            return roundToken;
        }

        function setResume(fn, token) {
            if (token !== roundToken) return;
            if (typeof fn !== 'function') {
                resumeFn = null;
                return;
            }
            const capturedToken = token;
            resumeFn = function () {
                if (capturedToken !== roundToken) return false;
                fn();
                return true;
            };
        }

        function clear(token) {
            if (typeof token !== 'undefined' && token !== roundToken) return;
            resumeFn = null;
        }

        function resume() {
            if (typeof resumeFn !== 'function') return false;
            const fn = resumeFn;
            resumeFn = null;
            try {
                return !!fn();
            } catch (e) {
                console.error('Listening resume failed:', e);
                return false;
            }
        }

        return {
            startNewRound,
            setResume,
            clear,
            resume,
            getToken: function () { return roundToken; }
        };
    })();

    // Simple wake lock manager (best-effort)
    // Keeps the screen awake while listening mode is actively playing.
    const WakeLock = (function () {
        let sentinel = null;
        let boundVisibilityHandler = null;
        let unsubscribeStateListener = null;

        function isResultsPage() {
            try {
                return (State && State.getFlowState && State.STATES) ?
                    (State.getFlowState() === State.STATES.SHOWING_RESULTS) : false;
            } catch (_) { return false; }
        }

        function shouldHold() {
            try {
                // Hold only while actively playing in listening mode (SHOWING_QUESTION),
                // not paused, and definitely not on results.
                const isPlayingState = (State && State.getFlowState && State.STATES)
                    ? (State.getFlowState() === State.STATES.SHOWING_QUESTION)
                    : false;
                return !!(State && State.isListeningMode && isPlayingState && !State.listeningPaused && !isResultsPage());
            } catch (_) { return false; }
        }

        async function acquire() {
            if (!('wakeLock' in navigator)) return false;
            if (sentinel) return true;
            try {
                sentinel = await navigator.wakeLock.request('screen');
                if (sentinel && typeof sentinel.addEventListener === 'function') {
                    sentinel.addEventListener('release', function () {
                        sentinel = null;
                        // If we still should be holding when a release happens (e.g., tab switch), try to reacquire
                        if (shouldHold()) { acquire().catch(function () { /* no-op */ }); }
                    });
                }
                return true;
            } catch (err) {
                // Permission or unsupported scenario; fail silently
                return false;
            }
        }

        async function release() {
            try {
                if (sentinel && typeof sentinel.release === 'function') {
                    await sentinel.release();
                }
            } catch (_) { /* no-op */ }
            sentinel = null;
            return true;
        }

        async function update() {
            if (shouldHold()) {
                await acquire();
            } else if (sentinel) {
                await release();
            }
        }

        function bind() {
            if (typeof document !== 'undefined' && !boundVisibilityHandler) {
                boundVisibilityHandler = function () {
                    if (!document.hidden) {
                        // On visibility restore, try to reacquire if appropriate
                        update();
                    }
                };
                document.addEventListener('visibilitychange', boundVisibilityHandler);
            }

            if (State && typeof State.onStateChange === 'function' && !unsubscribeStateListener) {
                unsubscribeStateListener = State.onStateChange(function () {
                    // React to results page and other transitions
                    update();
                });
            }
        }

        function unbind() {
            if (boundVisibilityHandler && typeof document !== 'undefined') {
                document.removeEventListener('visibilitychange', boundVisibilityHandler);
            }
            boundVisibilityHandler = null;
            if (typeof unsubscribeStateListener === 'function') {
                try { unsubscribeStateListener(); } catch (_) { }
            }
            unsubscribeStateListener = null;
        }

        return {
            update,
            bind,
            unbind,
            release
        };
    })();

    // Track in-flight category loads so listening mode can wait for all selected categories
    const pendingCategoryLoads = {};
    const failedCategoryLoads = new Set();

    function hasWordsReady() {
        if (!Array.isArray(State.wordsLinear) || !State.wordsLinear.length) {
            return false;
        }
        const pointer = Math.max(0, parseInt(State.listenIndex, 10) || 0);
        return pointer < State.wordsLinear.length;
    }

    function getWordsetCacheKey() {
        const data = root.llToolsFlashcardsData || {};
        const ws = (typeof data.wordset !== 'undefined') ? data.wordset : '';
        const fallback = (typeof data.wordsetFallback === 'undefined') ? true : !!data.wordsetFallback;
        return String(ws || '') + '|' + (fallback ? '1' : '0');
    }

    function getCategoryCacheKey(name) {
        return getWordsetCacheKey() + '::' + String(name || '');
    }

    function buildWeightedSequence(words, starredLookup, starMode) {
        // rebuildWordsLinear already filtered and deduplicated the lesson.
        if (starMode !== 'weighted') return shuffleArray(words);
        const repeats = words.filter(word => starredLookup[parseInt(word.id, 10)]);
        const seq = shuffleArray(words.concat(repeats));
        // Each word occurs at most twice. A duplicate can always trade places
        // with its next neighbor. At the end, move it to the front instead.
        for (let i = 1; i < seq.length; i++) {
            if (seq[i] !== seq[i - 1]) continue;
            if (i + 1 < seq.length) {
                [seq[i], seq[i + 1]] = [seq[i + 1], seq[i]];
            } else {
                seq.unshift(seq.pop());
            }
        }
        return seq;
    }

    function shuffleArray(values) {
        const out = Array.isArray(values) ? values.slice() : [];
        for (let i = out.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            const tmp = out[i];
            out[i] = out[j];
            out[j] = tmp;
        }
        return out;
    }

    function getSelectedCategoryNames() {
        const seen = {};
        const names = [];
        (Array.isArray(State.categoryNames) ? State.categoryNames : []).forEach(function (rawName) {
            const name = String(rawName || '');
            if (!name || seen[name]) { return; }
            seen[name] = true;
            names.push(name);
        });
        return names;
    }

    function resolveListeningCategoryOrder(forceReshuffle) {
        const names = getSelectedCategoryNames();
        if (!names.length) {
            listeningCategoryOrder = [];
            return [];
        }

        if (isRapidListeningMode() || getLastLaunchPlan().details?.curriculum_listening_stream) {
            listeningCategoryOrder = names.slice();
            return listeningCategoryOrder.slice();
        }

        if (forceReshuffle || !Array.isArray(listeningCategoryOrder) || !listeningCategoryOrder.length) {
            listeningCategoryOrder = shuffleArray(names);
            return listeningCategoryOrder.slice();
        }

        const nameLookup = {};
        names.forEach(function (name) {
            nameLookup[name] = true;
        });

        const next = listeningCategoryOrder.filter(function (name) {
            return !!nameLookup[name];
        });
        const seen = {};
        next.forEach(function (name) {
            seen[name] = true;
        });
        const missing = names.filter(function (name) {
            return !seen[name];
        });
        if (missing.length) {
            next.push.apply(next, shuffleArray(missing));
        }
        listeningCategoryOrder = next;
        return listeningCategoryOrder.slice();
    }

    function resetListeningCategoryOrder() {
        listeningCategoryOrder = [];
    }

    function mergeListeningHistoryWithSequence(sequence) {
        const seq = Array.isArray(sequence) ? sequence.slice() : [];
        const history = getListeningHistory().slice();
        if (!history.length) {
            return seq;
        }
        if (!seq.length) {
            return history;
        }

        // Preserve already-heard words at the front when rebuilding so new category
        // arrivals cannot push early words back into the future queue.
        const pendingHistoryCounts = {};
        const historyId = getLastLaunchPlan().details?.curriculum_listening_stream
            ? word => FlashcardLoader.curriculumProgressWordId(word)
            : word => parseInt(word && word.id, 10);
        history.forEach(function (word) {
            const wordId = historyId(word);
            if (!wordId) { return; }
            pendingHistoryCounts[wordId] = (pendingHistoryCounts[wordId] || 0) + 1;
        });

        const remaining = [];
        seq.forEach(function (word) {
            const wordId = historyId(word);
            if (wordId && pendingHistoryCounts[wordId] > 0) {
                pendingHistoryCounts[wordId] -= 1;
                return;
            }
            remaining.push(word);
        });

        return history.concat(remaining);
    }

    function rebuildWordsLinear() {
        const seq = [];
        if (State.categoryNames && State.wordsByCategory) {
            const starredLookup = getStarredLookup();
            const starMode = getStarMode();
            const rapidMode = isRapidListeningMode();
            const plan = getLastLaunchPlan();
            const levelStream = !!plan.details?.curriculum_listening_stream;
            const orderedSequence = rapidMode || (plan.mode === 'listening' && plan.details?.curriculum_exact);
            const orderedRankMap = orderedSequence ? getOrderedListeningWordRankMap() : {};
            const globalSeenWordIds = {};
            const categoryOrder = resolveListeningCategoryOrder(false);

            for (const name of categoryOrder) {
                const list = Array.isArray(State.wordsByCategory[name]) ? State.wordsByCategory[name] : [];
                if (!list.length) {
                    continue;
                }
                const categoryWords = [];
                const categorySeenWordIds = {};

                for (const w of list) {
                    if (!w) continue;
                    const wordId = parseInt(w.id, 10);
                    if (!wordId) continue;
                    if (!isPromptEligibleWord(w)) continue;
                    const targetId = levelStream ? FlashcardLoader.curriculumProgressWordId(w) : wordId;
                    if (!targetId || (levelStream && !getListeningPromptAudioUrl(w))) continue;
                    if (globalSeenWordIds[targetId] || categorySeenWordIds[targetId]) continue;
                    if (starMode === 'only' && !starredLookup[wordId]) continue;
                    try { w.__categoryName = name; } catch (_) { /* no-op */ }
                    categorySeenWordIds[targetId] = true;
                    globalSeenWordIds[targetId] = true;
                    categoryWords.push(w);
                }

                if (!categoryWords.length) {
                    continue;
                }
                const weightedCategory = levelStream ? categoryWords : orderedSequence
                    ? sortWordsByOrderedIds(categoryWords, orderedRankMap)
                    : buildWeightedSequence(categoryWords, starredLookup, starMode);
                if (weightedCategory.length) {
                    weightedCategory.forEach(function (word) { seq.push(word); });
                }
            }

            if (levelStream && plan.details.preserve_category_order) {
                // While the full level is still cold, prefer the least recent of the available recordings.
                seq.sort((left, right) => String(left.progress_last_seen_at || '').localeCompare(String(right.progress_last_seen_at || '')));
            }
            if (orderedSequence && Object.keys(orderedRankMap).length > 0 && seq.length > 1) {
                const fallbackIndexMap = {};
                seq.forEach(function (word, idx) {
                    const wordId = parseInt(word && word.id, 10);
                    if (wordId > 0 && !Object.prototype.hasOwnProperty.call(fallbackIndexMap, wordId)) {
                        fallbackIndexMap[wordId] = idx;
                    }
                });
                seq.sort(function (a, b) {
                    return compareWordsByOrderedIds(a, b, orderedRankMap, fallbackIndexMap);
                });
            }
        }

        State.wordsLinear = mergeListeningHistoryWithSequence(seq);
        const clampedListenIndex = Math.max(
            0,
            Math.min(
                parseInt(State.listenIndex, 10) || 0,
                (State.wordsLinear || []).length
            )
        );
        State.listenIndex = clampedListenIndex;
        State.totalWordCount = (State.wordsLinear || []).length || 0;
        return State.totalWordCount;
    }

    function appendBoundedSelectionChunk(categoryNames) {
        const names = Array.isArray(categoryNames)
            ? categoryNames.map(function (name) { return String(name || '').trim(); }).filter(Boolean)
            : [];
        if (!State.isListeningMode || !names.length) {
            return false;
        }

        State.categoryNames = Array.isArray(State.categoryNames) ? State.categoryNames : [];
        names.forEach(function (name) {
            if (State.categoryNames.indexOf(name) === -1) {
                State.categoryNames.push(name);
            }
        });

        const previousIndex = Math.max(0, parseInt(State.listenIndex, 10) || 0);
        rebuildWordsLinear();
        resetListeningPrefetchPlanner();
        updateControlsState();
        return Array.isArray(State.wordsLinear) && State.wordsLinear.length > previousIndex;
    }

    function onStarChange(wordId, isStarredFlag, starMode) {
        if (starMode === 'only') {
            const starredLookup = getStarredLookup();

            if (!isStarredFlag && Array.isArray(State.wordsLinear) && State.wordsLinear.length) {
                State.wordsLinear = State.wordsLinear.filter(function (w) {
                    const id = parseInt(w && w.id, 10);
                    return id && starredLookup[id] && isPromptEligibleWord(w);
                });
                State.totalWordCount = (State.wordsLinear || []).length || 0;
            } else {
                rebuildWordsLinear();
            }

            if (Array.isArray(State.listeningHistory) && State.listeningHistory.length) {
                const pointer = Math.max(0, State.listenIndex || 0);
                let removedBefore = 0;
                const nextHistory = [];
                State.listeningHistory.forEach(function (w, idx) {
                    const id = parseInt(w && w.id, 10);
                    if (id && starredLookup[id] && isPromptEligibleWord(w)) {
                        nextHistory.push(w);
                    } else if (idx < pointer) {
                        removedBefore += 1;
                    }
                });
                if (nextHistory.length !== State.listeningHistory.length) {
                    State.listeningHistory = nextHistory;
                    if (removedBefore > 0) {
                        State.listenIndex = Math.max(0, pointer - removedBefore);
                    }
                }
            }

            resetListeningPrefetchPlanner();
            updateControlsState();
            if (!isStarredFlag && State.listeningCurrentTarget && String(State.listeningCurrentTarget.id) === String(wordId)) {
                return true;
            }
            return false;
        }

        rebuildWordsLinear();
        const total = Array.isArray(State.wordsLinear) ? State.wordsLinear.length : 0;
        if (State.listenIndex > total) {
            State.listenIndex = total;
        }
        resetListeningPrefetchPlanner();
        updateControlsState();
        return false;
    }

    function isCategoryLoaded(name, loader) {
        if (loader?.hasPartialListeningPage?.(name)) return false;
        if (typeof loader?.isCategoryLoaded === 'function') return loader.isCategoryLoaded(name);
        const words = State.wordsByCategory && State.wordsByCategory[name];
        if (Array.isArray(words) && words.length > 0) return true;
        const loaded = loader && Array.isArray(loader.loadedCategories) ? loader.loadedCategories : [];
        const key = getCategoryCacheKey(name);
        return loaded.includes(key) || loaded.includes(name);
    }

    function ensureCategoryLoad(name, loader) {
        const key = getCategoryCacheKey(name);
        if (!name) return Promise.resolve('');
        if (pendingCategoryLoads[key]) return pendingCategoryLoads[key];
        if (isCategoryLoaded(name, loader)) return Promise.resolve(key);

        const generation = listeningCategoryLoadGeneration;
        const promise = (async function () {
            let result;
            try {
                result = await loader.loadResourcesForCategory(name, function () {
                    if (generation === listeningCategoryLoadGeneration && State.isListeningMode && !State.abortAllOperations) {
                        rebuildWordsLinear();
                    }
                }, {
                    earlyCallback: true,
                    skipCategoryPreload: true,
                    signal: categoryLoadController?.signal,
                    isRequestCurrent: function () {
                        return generation === listeningCategoryLoadGeneration
                            && !!State.isListeningMode
                            && !State.abortAllOperations;
                    }
                });
            } catch (_) {
                result = {success: false};
            }
            // The loader has already exhausted automatic retries. Keep
            // playing other lessons and ask once at the end of the queue.
            if (generation === listeningCategoryLoadGeneration && result?.success === false) {
                failedCategoryLoads.add(name);
            }
            return key;
        })().finally(function () {
            if (pendingCategoryLoads[key] === promise) {
                delete pendingCategoryLoads[key];
            }
        });
        pendingCategoryLoads[key] = promise;
        return promise;
    }

    function getCategoryLoadWindowSize() {
        const data = root.llToolsFlashcardsData || {};
        const tuning = data.preloadTuning && typeof data.preloadTuning === 'object' ? data.preloadTuning : {};
        return Math.max(1, Math.min(5, parseInt(tuning.listeningCategoryLoadWindow, 10) || 3));
    }

    function queueSelectedCategoryWindow(loader) {
        if (!loader || typeof loader.loadResourcesForCategory !== 'function') return;
        const names = resolveListeningCategoryOrder(false);
        const windowSize = getCategoryLoadWindowSize();
        let occupied = 0;
        for (const name of names) {
            if (failedCategoryLoads.has(name) || isCategoryLoaded(name, loader)) {
                continue;
            }
            const key = getCategoryCacheKey(name);
            if (pendingCategoryLoads[key]) {
                occupied += 1;
                if (occupied >= windowSize) break;
                continue;
            }
            ensureCategoryLoad(name, loader);
            occupied += 1;
            if (occupied >= windowSize) break;
        }
    }

    function cancelPendingCategoryLoads() {
        listeningCategoryLoadGeneration += 1;
        failedCategoryLoads.clear();
        resetListeningPrefetchPlanner();
        categoryLoadController?.abort();
        categoryLoadController = null;
        Object.keys(pendingCategoryLoads).forEach(function (key) {
            delete pendingCategoryLoads[key];
        });
    }

    function hasPendingCategoryLoads(loader) {
        if (pendingCategoryLoads && Object.keys(pendingCategoryLoads).length > 0) return true;
        const names = Array.isArray(State.categoryNames) ? State.categoryNames : [];
        return names.some(name => !failedCategoryLoads.has(name) && !isCategoryLoaded(name, loader));
    }

    // Wait until at least one pending category finishes (or a timeout), instead of waiting for all.
    function waitForNextAvailableWords(loader, isCurrent, timeoutMs = 2500) {
        queueSelectedCategoryWindow(loader);
        if (hasWordsReady()) return Promise.resolve(true);

        const pending = Object.values(pendingCategoryLoads || {});
        if (!pending.length) return Promise.resolve(false);

        return new Promise(function (resolve) {
            let settled = false;
            const signal = categoryLoadController?.signal;
            const cancel = () => done(false);
            const done = function (hasWords) {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                signal?.removeEventListener('abort', cancel);
                resolve(!!hasWords);
            };
            const checkNow = function () {
                if (settled) return;
                if (!isCurrent()) return done(false);
                if (!hasWordsReady()) rebuildWordsLinear();
                if (hasWordsReady()) {
                    done(true);
                } else if (!hasPendingCategoryLoads(loader)) {
                    done(false);
                }
            };

            const timer = setTimeout(function () {
                checkNow();
                if (!settled) done(hasWordsReady());
            }, Math.max(500, timeoutMs));
            signal?.addEventListener('abort', cancel, {once: true});
            pending.forEach(p => Promise.resolve(p).then(checkNow, checkNow));
        });
    }

    function resetListeningPrefetchPlanner() {
        listeningPrefetchQueue = Promise.resolve();
        listeningPrefetchWindowStart = 0;
        listeningPrefetchWindowEnd = 0;
        listeningPrefetchCursor = 0;
        listeningPrefetchSeenWordIds = {};
        listeningPrefetchRoundSerial += 1;
    }

    function getListeningCategoryConfig(categoryName) {
        const selectionApi = root.LLFlashcards && root.LLFlashcards.Selection;
        if (selectionApi && typeof selectionApi.getCategoryConfig === 'function') {
            const config = selectionApi.getCategoryConfig(categoryName);
            if (config && typeof config === 'object') {
                return config;
            }
        }
        return { prompt_type: 'audio', option_type: 'image' };
    }

    function collectListeningPrefetchWords(startIndex, batchSize) {
        const words = Array.isArray(State.wordsLinear) ? State.wordsLinear : [];
        const total = words.length;
        if (!total || batchSize <= 0) {
            return [];
        }
        const maxUnique = Math.min(total, batchSize);
        const start = ((Math.max(0, startIndex) % total) + total) % total;
        const out = [];
        const seen = {};

        for (let step = 0; step < total && out.length < maxUnique; step += 1) {
            const idx = (start + step) % total;
            const word = words[idx];
            const wordId = parseInt(word && word.id, 10);
            if (!word || !wordId) {
                continue;
            }
            if (seen[wordId] || listeningPrefetchSeenWordIds[wordId]) {
                continue;
            }
            seen[wordId] = true;
            out.push(word);
        }

        return out;
    }

    function queueListeningPrefetchBatch(loader, words, roundSerial) {
        if (!loader || typeof loader.loadResourcesForWord !== 'function' || !Array.isArray(words) || !words.length) {
            return;
        }
        const batchSerial = (typeof roundSerial === 'number') ? roundSerial : listeningPrefetchRoundSerial;

        listeningPrefetchQueue = listeningPrefetchQueue.then(function () {
            let cursor = 0;
            const workerCount = Math.max(1, Math.min(LISTENING_PREFETCH_CONCURRENCY, words.length));
            const workers = [];

            const runWorker = function () {
                if (batchSerial !== listeningPrefetchRoundSerial) {
                    return Promise.resolve();
                }
                if (cursor >= words.length) {
                    return Promise.resolve();
                }
                const index = cursor;
                cursor += 1;
                const word = words[index];
                const wordId = parseInt(word && word.id, 10);
                if (wordId > 0) {
                    listeningPrefetchSeenWordIds[wordId] = true;
                }
                const categoryName = String((word && word.__categoryName) || State.currentCategoryName || '');
                const categoryConfig = getListeningCategoryConfig(categoryName);
                const optionType = String(categoryConfig.option_type || 'image');
                const promptType = String(categoryConfig.prompt_type || 'audio');
                const skipImagePreload = Util.promptTypeHasAudio ? Util.promptTypeHasAudio(promptType) : (promptType === 'audio');

                return Promise.resolve(
                    loader.loadResourcesForWord(word, optionType, categoryName, categoryConfig, {
                        skipImagePreload: skipImagePreload,
                        audioSource: 'prompt'
                    })
                ).catch(function () {
                    return [];
                }).then(runWorker);
            };

            for (let i = 0; i < workerCount; i += 1) {
                workers.push(runWorker());
            }
            return Promise.all(workers);
        }).catch(function () {
            return [];
        });
    }

    function maybeQueueListeningPrefetch(loader, force, roundSerial) {
        if (!loader || typeof loader.loadResourcesForWord !== 'function') {
            return;
        }
        if (typeof roundSerial === 'number' && roundSerial !== listeningPrefetchRoundSerial) {
            return;
        }
        const total = Array.isArray(State.wordsLinear) ? State.wordsLinear.length : 0;
        if (!total) {
            return;
        }

        const consumedIndex = Math.max(0, (parseInt(State.listenIndex, 10) || 1) - 1);
        if (!force && listeningPrefetchWindowEnd > listeningPrefetchWindowStart) {
            const windowSize = Math.max(1, listeningPrefetchWindowEnd - listeningPrefetchWindowStart);
            const triggerOffset = Math.max(1, Math.floor(windowSize * LISTENING_PREFETCH_TRIGGER_RATIO));
            const triggerIndex = listeningPrefetchWindowStart + triggerOffset;
            if (consumedIndex < triggerIndex) {
                return;
            }
        }

        const startIndex = Math.max(consumedIndex + 1, listeningPrefetchCursor);
        const batchWords = collectListeningPrefetchWords(startIndex, LISTENING_PREFETCH_BATCH_SIZE);
        if (!batchWords.length) {
            return;
        }

        listeningPrefetchWindowStart = startIndex;
        listeningPrefetchWindowEnd = startIndex + batchWords.length;
        listeningPrefetchCursor = listeningPrefetchWindowEnd;
        queueListeningPrefetchBatch(loader, batchWords, roundSerial);
    }

    function initialize() {
        listeningActivityCredited = false;
        listeningPlayedFullRound = false;
        cancelPendingCategoryLoads();
        categoryLoadController = typeof AbortController === 'function' ? new AbortController() : null;
        State.isLearningMode = false;
        State.isListeningMode = true;
        State.listeningPaused = false;
        State.lastWordShownId = null;
        resetListeningHistory();
        ListeningPlayback.startNewRound();
        State.listeningLoop = false;
        State.listeningRapidMode = getInitialRapidListeningMode();
        storeRapidListeningMode(State.listeningRapidMode);
        resetListeningCategoryOrder();
        resolveListeningCategoryOrder(true);
        rebuildWordsLinear();
        // Defer bulk category AJAX queueing until the first listening word is already
        // loading. Queueing every selected category during initialize can place the
        // first-category bootstrap request behind a long serialized queue.
        State.listenIndex = 0;
        // Start listening for state/visibility changes and ensure proper wake lock state
        try { WakeLock.bind(); WakeLock.update(); } catch (_) { }
        return true;
    }

    function getChoiceCount() {
        // No choices in listening mode
        return 0;
    }

    function recordAnswerResult() {
        // Listen has no quiz answers to grade.
        return {};
    }

    function selectTargetWord() {
        const history = getListeningHistory();
        const pointer = Math.max(0, State.listenIndex || 0);

        if (history.length && pointer < history.length) {
            const previous = history[pointer] || null;
            State.listenIndex = pointer + 1;
            if (previous && previous.id) {
                State.lastWordShownId = previous.id;
            }
            return previous;
        }

        if (!Array.isArray(State.wordsLinear)) {
            rebuildWordsLinear();
            State.listenIndex = 0;
        }
        if (!State.wordsLinear.length) return null;
        if ((State.listenIndex || 0) >= State.wordsLinear.length) return null;

        let attempts = 0;
        let word = State.wordsLinear[State.listenIndex] || null;
        while (
            !isRapidListeningMode() &&
            State.wordsLinear.length > 1 &&
            attempts < State.wordsLinear.length &&
            word &&
            State.lastWordShownId === word.id
        ) {
            const nextIndex = (State.listenIndex || 0) + 1;
            if (nextIndex >= State.wordsLinear.length) {
                return null;
            }
            State.listenIndex = nextIndex;
            attempts++;
            word = State.wordsLinear[State.listenIndex] || null;
        }
        if (!word) return null;

        State.listenIndex++;
        if (word && word.id) {
            State.lastWordShownId = word.id;
            history.push(word);
        }
        return word;
    }

    function onFirstRoundStart() {
        initialize();
        return true;
    }

    function onCorrectAnswer() { return true; }
    function onWrongAnswer() { return true; }

    function getListeningLaunchEstimatedTotal() {
        const data = root.llToolsFlashcardsData || {};
        const plan = (data.lastLaunchPlan && typeof data.lastLaunchPlan === 'object')
            ? data.lastLaunchPlan
            : ((data.last_launch_plan && typeof data.last_launch_plan === 'object') ? data.last_launch_plan : {});
        const plannedEstimate = Math.max(0, parseInt(plan.estimated_results_total, 10) || 0);
        if (plannedEstimate > 0) {
            return plannedEstimate;
        }

        const sessionWordIds = Array.isArray(data.sessionWordIds)
            ? data.sessionWordIds
            : (Array.isArray(data.session_word_ids) ? data.session_word_ids : []);
        if (Array.isArray(sessionWordIds) && sessionWordIds.length) {
            return 0;
        }

        const cats = Array.isArray(data.categories) ? data.categories : [];
        if (cats.length <= 1) {
            return 0;
        }

        const fallbackEstimate = cats.reduce(function (sum, cat) {
            return sum + Math.max(0, parseInt(cat && cat.count, 10) || 0);
        }, 0);
        return Math.max(0, fallbackEstimate);
    }

    function getProgressDisplayState(loader) {
        const historyLen = Array.isArray(State.listeningHistory) ? State.listeningHistory.length : 0;
        const wordsTotal = Array.isArray(State.wordsLinear) ? State.wordsLinear.length : 0;
        let total = Math.max(historyLen, wordsTotal);
        const data = root.llToolsFlashcardsData || {};
        const logicalSessionTotal = Math.max(
            0,
            parseInt(data.logicalSessionTotal || data.logical_session_total, 10) || 0
        );
        if (logicalSessionTotal > total) {
            total = logicalSessionTotal;
        }
        const categoryCount = getSelectedCategoryNames().length;
        let pendingLoads = false;

        try {
            pendingLoads = failedCategoryLoads.size > 0 || hasPendingCategoryLoads(loader || FlashcardLoader);
        } catch (_) {
            pendingLoads = false;
        }

        // Fast-start listening may only have a subset of categories loaded at first.
        // Use the launch estimate as a temporary denominator so the bar doesn't jump
        // ahead and then move backwards when more categories finish loading.
        const awaitingTotal = pendingLoads && (categoryCount > 1 || !!getLastLaunchPlan().details?.curriculum_listening_stream);
        if (awaitingTotal) {
            const estimatedTotal = getListeningLaunchEstimatedTotal();
            if (estimatedTotal > total) {
                total = estimatedTotal;
            }
        }

        const cur = Math.max(0, Math.min((State.listenIndex || 0) - 1, Math.max(0, total - 1)));
        return {
            current: total > 0 ? (cur + 1) : 0,
            total: total,
            index: cur,
            historyLen: historyLen,
            wordsTotal: wordsTotal,
            deferProgressUi: awaitingTotal
        };
    }

    function toggleDisabled($jq, $btn, disabled) {
        if (!$jq || !$btn || !$btn.length) return;
        if (disabled) $btn.addClass('disabled').attr('aria-disabled', 'true');
        else $btn.removeClass('disabled').removeAttr('aria-disabled');
    }

    function updateControlsState() {
        const $jq = getJQuery();
        if (!$jq) return;
        const progress = getProgressDisplayState(FlashcardLoader);
        const historyLen = Math.max(0, parseInt(progress.historyLen, 10) || 0);
        const total = Math.max(0, parseInt(progress.total, 10) || 0);
        const cur = Math.max(0, parseInt(progress.index, 10) || 0);
        const deferProgressUi = !!(progress && progress.deferProgressUi);
        if (State && State.isListeningMode) {
            try {
                if (deferProgressUi) {
                    const $progress = $jq('#ll-tools-learning-progress');
                    if ($progress && $progress.length) {
                        $progress.hide();
                    }
                } else if (Dom && typeof Dom.updateSimpleProgress === 'function') {
                    Dom.updateSimpleProgress(Math.max(0, parseInt(progress.current, 10) || 0), total);
                }
            } catch (_) { /* no-op */ }
        }
        const canBack = cur > 0 && historyLen > 0; // never go before first
        const canFwd = total > 0; // keep next enabled even on the last item
        toggleDisabled($jq, $jq('#ll-listen-back'), !canBack);
        toggleDisabled($jq, $jq('#ll-listen-forward'), !canFwd);
        $jq('#ll-listen-rapid')
            .toggleClass('active', isRapidListeningMode())
            .attr('aria-pressed', String(isRapidListeningMode()));
        $jq('#ll-listen-loop')
            .toggleClass('active', !!State.listeningLoop)
            .attr('aria-pressed', String(!!State.listeningLoop));
    }

    function ensureControls(utils) {
        const $jq = getJQuery();
        const $content = $jq ? $jq('#ll-tools-flashcard-content') : null;
        if (!$content || !$content.length) return;
        let $controls = $jq('#ll-tools-listening-controls');
        if (Util.isPreReader?.()) {
            $controls.remove();
            return;
        }
        const resultsApi = (utils && utils.Results) || Results;

        const refreshStarButton = function () {
            try {
                const sm = root.LLFlashcards && root.LLFlashcards.StarManager;
                const word = State && State.listeningCurrentTarget;
                if (sm && typeof sm.updateForWord === 'function' && word && word.id) {
                    sm.updateForWord(word, { variant: 'listening' });
                }
            } catch (_) { /* no-op */ }
        };

        const goToResults = function (reason) {
            if (utils && typeof utils.tryContinueLogicalSession === 'function') {
                try {
                    if (utils.tryContinueLogicalSession()) {
                        try { WakeLock.update(); } catch (_) { }
                        return;
                    }
                } catch (_) { /* fall through to final results */ }
            }
            State.forceTransitionTo(STATES.SHOWING_RESULTS, reason || 'Listening complete via next');
            try { resultsApi && typeof resultsApi.showResults === 'function' && resultsApi.showResults(); } catch (_) { }
            try { WakeLock.update(); } catch (_) { }
        };

        if (!$controls.length) {
            $controls = $jq('<div>', { id: 'll-tools-listening-controls', class: 'll-listening-controls' });
            const $starSlot = $jq('<div>', { class: 'll-listening-star-slot', style: 'display:none;' });

            const makeBtn = (id, label, svg) => $jq('<button>', {
                id,
                type: 'button',
                class: 'll-listen-btn',
                'aria-label': label,
                html: svg
            });

            const icon = (path) => `<svg class="ll-listen-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="${path}"/></svg>`;
            const playSVG = icon('M8 5l12 7-12 7V5z');
            const pauseSVG = icon('M9 5v14M15 5v14');
            const backSVG = icon('M5 6v12M19 6l-9 6 9 6V6z');
            const fwdSVG = icon('M19 6v12M5 6l9 6-9 6V6z');

            const $pause = makeBtn('ll-listen-toggle', getListeningControlLabel('listeningToggleAria'), pauseSVG).attr('data-state', 'playing');
            const $back = makeBtn('ll-listen-back', getListeningControlLabel('listeningBackAria'), backSVG);
            const $fwd = makeBtn('ll-listen-forward', getListeningControlLabel('listeningForwardAria'), fwdSVG);

            $controls.append($starSlot, $pause, $back, $fwd);
            $content.append($controls);

            // Events
            $pause.on('click', function () {
                const audioApi = utils.FlashcardAudio || {};
                const audio = (typeof audioApi.getCurrentTargetAudio === 'function') ? audioApi.getCurrentTargetAudio() : null;
                const $viz = $jq('#ll-tools-listening-visualizer');
                const countdownActive = $viz.length && ($viz.hasClass('countdown-active') || $viz.find('.ll-tools-listening-countdown').length > 0);
                const isPlaying = $jq(this).attr('data-state') === 'playing';
                State.listeningPaused = isPlaying;
                if (isPlaying) {
                    // Pause
                    try { audio && audio.pause && audio.pause(); } catch (_) {}
                    State.clearActiveTimeouts();
                    $jq(this).attr('data-state', 'paused').html(playSVG);
                    try { WakeLock.update(); } catch (_) { }
                } else {
                    // Resume
                    $jq(this).attr('data-state', 'playing').html(pauseSVG);
                    const resumedFlow = ListeningPlayback.resume();
                    let resumedAudio = false;
                    if (!countdownActive && audio && audio.paused && !audio.ended) {
                        resumedAudio = true;
                        const p = audio.play();
                        if (p && typeof p.catch === 'function') p.catch(() => {});
                    }
                    if (!resumedFlow && !resumedAudio) {
                        // If nothing to resume, restart the current word instead of skipping ahead
                        const $overlay = $jq('#ll-tools-flashcard .listening-overlay');
                        if ($overlay.length) {
                            $overlay.fadeOut(200, function () { $jq(this).remove(); });
                        }
                        ListeningPlayback.clear();
                        State.listenIndex = Math.max(0, (State.listenIndex || 1) - 1);
                        State.forceTransitionTo(STATES.QUIZ_READY, 'Listening resume restart');
                        if (typeof utils.runQuizRound === 'function') utils.runQuizRound();
                    }
                    try { WakeLock.update(); } catch (_) { }
                }
                updateControlsState();
            });

            $back.on('click', function () {
                const history = getListeningHistory();
                const total = Array.isArray(State.wordsLinear) ? State.wordsLinear.length : 0;
                if (!total && !history.length) { updateControlsState(); return; }
                // If already at first, do nothing
                if ((State.listenIndex || 0) <= 1 || !history.length) { updateControlsState(); return; }
                try { utils.FlashcardAudio && utils.FlashcardAudio.pauseAllAudio(); } catch (_) {}
                State.clearActiveTimeouts();
                // Move back one item relative to current selection without wrapping
                const targetIdx = Math.max(0, Math.min((State.listenIndex || 0) - 2, history.length - 1));
                State.listenIndex = targetIdx;
                State.forceTransitionTo(STATES.QUIZ_READY, 'Listening back');
                if (typeof utils.runQuizRound === 'function') utils.runQuizRound();
                updateControlsState();
                try { WakeLock.update(); } catch (_) { }
            });

            $fwd.on('click', function () {
                try { utils.FlashcardAudio && utils.FlashcardAudio.pauseAllAudio(); } catch (_) {}
                State.clearActiveTimeouts();
                // A streaming lesson can still have more words behind the current page.
                const total = Array.isArray(State.wordsLinear) ? State.wordsLinear.length : 0;
                const cur = Math.max(0, Math.min((State.listenIndex || 0) - 1, Math.max(0, total - 1)));
                if (!State.listeningLoop && cur >= total - 1 && !failedCategoryLoads.size
                    && !hasPendingCategoryLoads(utils.FlashcardLoader || FlashcardLoader)) {
                    goToResults('Listening complete via next');
                    updateControlsState();
                    return;
                }
                // Current listenIndex already points at next; just move on
                State.forceTransitionTo(STATES.QUIZ_READY, 'Listening forward');
                if (typeof utils.runQuizRound === 'function') utils.runQuizRound();
                updateControlsState();
                try { WakeLock.update(); } catch (_) { }
            });

            if (!isChildListening()) {
                const rapidSVG = icon('M13 3l-8 10h6l-1 8 9-11h-6V3z');
                const loopSVG = icon('M16 3l4 4-4 4m4-4H8a4 4 0 0 0-4 4v1M8 21l-4-4 4-4m-4 4h12a4 4 0 0 0 4-4v-1');
                const $rapid = makeBtn('ll-listen-rapid', getListeningControlLabel('listeningRapidAria'), rapidSVG).on('click', function () {
                    try { utils.FlashcardAudio && utils.FlashcardAudio.pauseAllAudio(); } catch (_) {}
                    State.clearActiveTimeouts();
                    ListeningPlayback.clear();
                    State.listeningRapidMode = !isRapidListeningMode();
                    storeRapidListeningMode(State.listeningRapidMode);
                    resetListeningCategoryOrder();
                    resetListeningHistory();
                    resetListeningPrefetchPlanner();
                    State.listenIndex = 0;
                    State.lastWordShownId = null;
                    rebuildWordsLinear();
                    State.forceTransitionTo(STATES.QUIZ_READY, isRapidListeningMode() ? 'Rapid listening enabled' : 'Rapid listening disabled');
                    if (typeof utils.runQuizRound === 'function') utils.runQuizRound();
                    updateControlsState();
                    try { WakeLock.update(); } catch (_) { }
                });
                const $loop = makeBtn('ll-listen-loop', getListeningControlLabel('listeningLoopAria'), loopSVG).on('click', function () {
                    State.listeningLoop = !State.listeningLoop;
                    updateControlsState();
                });
                $controls.append($rapid, $loop);
            }
            updateControlsState();
            refreshStarButton();
        } else {
            // Ensure a star slot exists even if controls persist across mode switches
            if (!$controls.find('.ll-listening-star-slot').length) {
                $controls.prepend($jq('<div>', { class: 'll-listening-star-slot', style: 'display:none;' }));
            }
            $controls.show();
            updateControlsState();
            refreshStarButton();
        }
    }

    function insertPlaceholder($container, opts) {
        const $jq = getJQuery();
        if (!$jq) return null;
        if (!$container || typeof $container.append !== 'function') return null;
        const options = opts || {};
        const baseClasses = ['flashcard-container', 'listening-placeholder'];
        // Keep the aspect ratio on the media row so the frame fits its available height.
        if (options.textBased) { baseClasses.push('text-based'); }
        const $ph = $jq('<div>', {
            class: baseClasses.join(' '),
            css: { display: 'flex' }
        });
        const $media = $jq('<div>', { class: 'll-listening-media' });
        if (options.textBased) {
            const base = getPracticeTextBaseDims();
            $media.css('--ll-listen-width', Math.round(base.w * 1.25) + 'px');
            $media.css('--ll-listen-ratio', base.ratio);
        } else {
            $media.css('--ll-listen-ratio', options.aspectRatio || LISTENING_RATIO_DEFAULT);
        }
        // Overlay to hide visual content until reveal
        const $overlay = $jq('<div>', { class: 'listening-overlay' });
        $ph.append($overlay);
        $container.append($media.append($ph));
        return $ph;
    }

    // Insert a dynamically sized text label into the placeholder
    function renderTextIntoPlaceholder($ph, labelText) {
        const $jq = getJQuery();
        if (!$jq || !$ph || !$ph.length) return null;
        if (Util.isPreReader?.()) {
            const count = /^\d{1,2}$/.test(labelText) ? Number(labelText) : 0;
            if (count > 0 && count <= 20) {
                const $dots = $jq('<div>', { class: 'll-listening-picture-symbol ll-listening-picture-symbol--count', role: 'img', 'aria-label': labelText });
                $dots.css('--ll-listening-dot-columns', Math.min(count, 5));
                for (let i = 0; i < count; i += 1) {
                    $dots.append($jq('<span>', {'aria-hidden': 'true'}));
                }
                return $dots.prependTo($ph);
            }
            return $jq('<div>', { class: 'll-listening-picture-symbol', 'aria-hidden': 'true' })
                .append('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M3 14v-3a9 9 0 1 1 18 0v3M3 14v4a2 2 0 0 0 2 2h2v-8H5a2 2 0 0 0-2 2Zm18 0v4a2 2 0 0 1-2 2h-2v-8h2a2 2 0 0 1 2 2Z"/></svg>')
                .prependTo($ph);
        }
        const $label = $jq('<div>', { text: labelText || '', class: 'quiz-text', dir: 'auto' });
        if (Cards && typeof Cards.applyAnswerOptionTextStyle === 'function') {
            Cards.applyAnswerOptionTextStyle($label, labelText || '');
        }

        // Measure text to fit within the placeholder box using the same aspect ratio
        // as practice mode's text card, but scaled slightly larger for listening.
        const base = getPracticeTextBaseDims();
        const ratio = base.ratio || (250 / 150);
        const phW = Math.max(1, Math.round($ph.innerWidth()));
        const phH = Math.max(1, Math.round(phW / ratio));

        // Off-DOM measurement container with constrained width to the placeholder width
        const $measure = $jq('<div>')
            .css({ position: 'absolute', top: -9999, left: -9999, visibility: 'hidden', display: 'block', width: phW + 'px' });
        const $measureLabel = $label.clone().appendTo($measure);
        $jq('body').append($measure);
        try {
            const boxH = phH - 15;
            const boxW = phW - 15;
            const fontFamily = getComputedStyle($measureLabel[0]).fontFamily || 'sans-serif';
            // Start a bit larger than standard text mode to make listening text more prominent
            for (let fs = 56; fs >= 14; fs--) {
                const w = (namespace.Util && typeof namespace.Util.measureTextWidth === 'function')
                    ? namespace.Util.measureTextWidth(labelText || '', fs + 'px ' + fontFamily)
                    : null;
                if (w && w > boxW) continue;
                $measureLabel.css({ fontSize: fs + 'px', lineHeight: fs + 'px', visibility: 'visible', position: 'relative', maxWidth: boxW + 'px' });
                if ($measureLabel.outerHeight() <= boxH) break;
            }
            // Apply the measured styles to the real label
            const styles = {
                fontSize: $measureLabel.css('font-size'),
                lineHeight: $measureLabel.css('line-height')
            };
            $label.css(styles);
        } catch (_) { /* no-op */ }
        $measure.remove();

        $ph.prepend($label);
        return $label;
    }

    function runRound(context) {
        const utils = context || {};
        const loader = (utils.FlashcardLoader && typeof utils.FlashcardLoader.loadResourcesForWord === 'function')
            ? utils.FlashcardLoader
            : FlashcardLoader;
        const audioApi = utils.FlashcardAudio || FlashcardAudio || {};
        const audioVisualizer = namespace.AudioVisualizer;
        const resultsApi = utils.Results || Results;
        const $container = utils.flashcardContainer;
        const $jq = getJQuery();
        const roundToken = ListeningPlayback.startNewRound();
        const generation = listeningCategoryLoadGeneration;
        const isActiveRound = () => !State.abortAllOperations && State.isListeningMode
            && generation === listeningCategoryLoadGeneration && roundToken === ListeningPlayback.getToken();
        const isStartupRound = !!State.isFirstRound;
        const rapidMode = isRapidListeningMode();
        const childListening = isChildListening();
        const setRoundResume = function (fn) { ListeningPlayback.setResume(fn, roundToken); };
        const restartRound = function (reason) {
            if (!isActiveRound()) return;
            State.forceTransitionTo(STATES.QUIZ_READY, reason || 'Listening retry');
            if (typeof utils.runQuizRound === 'function') {
                utils.runQuizRound();
            } else if (typeof utils.startQuizRound === 'function') {
                utils.startQuizRound();
            }
        };
        const scheduleRoundRetry = function (reason, delayMs) {
            const retryDelay = Math.max(180, (typeof delayMs === 'number') ? delayMs : 260);
            const retryId = scheduleTimeout(utils, function () {
                restartRound(reason || 'Listening waiting for pending categories');
            }, retryDelay);
            State.addTimeout && State.addTimeout(retryId);
        };
        const tryContinueListeningSequence = function () {
            if (failedCategoryLoads.size && typeof utils.showCategoryRetry === 'function') {
                utils.showCategoryRetry(function () {
                    if (!isActiveRound()) return;
                    failedCategoryLoads.clear();
                    restartRound('Retry listening lessons');
                });
                return true;
            }
            if (typeof utils.tryContinueLogicalSession === 'function') {
                try {
                    if (utils.tryContinueLogicalSession()) {
                        try { WakeLock.update(); } catch (_) { }
                        return true;
                    }
                } catch (_) { /* use the normal loop/results fallback */ }
            }
            return false;
        };
        const showFinalListeningResults = function (reason) {
            State.forceTransitionTo(STATES.SHOWING_RESULTS, reason || 'Listening complete');
            resultsApi && typeof resultsApi.showResults === 'function' && resultsApi.showResults();
            try { WakeLock.update(); } catch (_) { }
        };
        const finishListeningSequence = function (reason) {
            if (tryContinueListeningSequence()) {
                return true;
            }
            showFinalListeningResults(reason);
            return false;
        };

        if ($jq) {
            $jq('#ll-tools-prompt').hide();
        }

        if (!loader || typeof loader.loadResourcesForWord !== 'function') {
            console.warn('Listening mode loader unavailable');
            try { WakeLock.update(); } catch (_) { }
            return false;
        }

        // Build the listening sequence once per session; don't reshuffle every round
        if (!Array.isArray(State.wordsLinear) || !State.wordsLinear.length) {
            rebuildWordsLinear();
        }
        if (!isStartupRound) {
            queueSelectedCategoryWindow(loader);
        }

        if ((!State.wordsLinear || !State.wordsLinear.length) && hasPendingCategoryLoads(loader)) {
            if (Dom && typeof Dom.showLoading === 'function') Dom.showLoading();
            waitForNextAvailableWords(loader, isActiveRound).then(function (hasWords) {
                if (!isActiveRound()) return;
                const total = Array.isArray(State.wordsLinear) ? State.wordsLinear.length : 0;
                const hasMore = !!hasWords && total > 0 && (Math.max(0, State.listenIndex || 0) < total);
                const stillPending = hasPendingCategoryLoads(loader);
                if (!hasMore && stillPending) {
                    scheduleRoundRetry('Listening pending categories still loading');
                    return;
                }
                if (!hasMore) {
                    finishListeningSequence('Listening complete');
                    return;
                }
                restartRound('Listening data loaded');
            });
            try { WakeLock.update(); } catch (_) { }
            return true;
        }

        const target = selectTargetWord();
        State.listeningCurrentTarget = target || null;
        if (!target) {
            if (hasPendingCategoryLoads(loader)) {
                if (Dom && typeof Dom.showLoading === 'function') Dom.showLoading();
                waitForNextAvailableWords(loader, isActiveRound).then(function (hasWords) {
                    if (!isActiveRound()) return;
                    const total = Array.isArray(State.wordsLinear) ? State.wordsLinear.length : 0;
                    const hasMore = !!hasWords && total > 0 && (Math.max(0, State.listenIndex || 0) < total);
                    const stillPending = hasPendingCategoryLoads(loader);
                    if (!hasMore && stillPending) {
                        scheduleRoundRetry('Listening waiting for more words');
                        return;
                    }
                    if (!hasMore) {
                        finishListeningSequence('Listening complete');
                        return;
                    }
                    restartRound('Listening delayed until data ready');
                });
                return true;
            }
            if (tryContinueListeningSequence()) {
                return true;
            }
            if (State.listeningLoop && Array.isArray(State.wordsLinear) && State.wordsLinear.length > 0) {
                resetListeningHistory();
                resetListeningPrefetchPlanner();
                State.listenIndex = 0;
                restartRound('Loop listening after reaching end');
                return true;
            }
            if (State.isFirstRound) {
                const recoveredFromSessionFilter = utils && typeof utils.tryRecoverSessionWordFilter === 'function'
                    ? !!utils.tryRecoverSessionWordFilter()
                    : false;
                if (recoveredFromSessionFilter) {
                    try { WakeLock.update(); } catch (_) { }
                    return true;
                }
                if (typeof utils.showLoadingError === 'function') {
                    utils.showLoadingError();
                } else {
                    State.transitionTo(STATES.SHOWING_RESULTS, 'Listening complete');
                    resultsApi && typeof resultsApi.showResults === 'function' && resultsApi.showResults();
                }
                try { WakeLock.update(); } catch (_) { }
                return true;
            }
            showFinalListeningResults('Listening complete');
            return true;
        }

        // Update category header to reflect the current word's category
        (function updateHeaderForCurrentTarget() {
            try {
                let cat = (target && target.__categoryName) ? target.__categoryName : null;
                if (!cat && State && Array.isArray(State.categoryNames)) {
                    for (const name of State.categoryNames) {
                        const list = (State.wordsByCategory && State.wordsByCategory[name]) || [];
                        if (list && list.some(w => w && w.id === target.id)) { cat = name; break; }
                    }
                }
                if (cat) {
                    State.currentCategoryName = cat;
                    State.currentCategory = (State.wordsByCategory && State.wordsByCategory[cat]) || [];
                    if (Dom && typeof Dom.updateCategoryNameDisplay === 'function') {
                        Dom.updateCategoryNameDisplay(cat);
                    }
                }
            } catch (_) { /* no-op */ }
        })();

        const categoryName = State.currentCategoryName || '';
        const wordsetId = resolveWordsetIdForProgress();
        const isCurrentRound = () => isActiveRound() && State.listeningCurrentTarget === target;
        let trackedTarget = false;
        function trackPresentedTarget() {
            if (trackedTarget || !isCurrentRound()) return;
            trackedTarget = true;
            getProgressTracker()?.trackCategoryStudy?.({
                mode: 'listening',
                wordId: Util.getProgressWordId?.(target) ?? target.id,
                categoryName,
                wordsetId,
                units: 1
            });
        }

        try { WakeLock.update(); } catch (_) { }

        const selectionApi = root.LLFlashcards && root.LLFlashcards.Selection;
        const categoryConfig = selectionApi && typeof selectionApi.getCategoryConfig === 'function'
            ? selectionApi.getCategoryConfig(State.currentCategoryName || (target && target.__categoryName))
            : { prompt_type: 'audio', option_type: 'image' };
        const optionType = categoryConfig.option_type || 'image';
        const promptType = categoryConfig.prompt_type || 'audio';
        State.currentOptionType = optionType;
        State.currentPromptType = promptType;

        const audioUrl = getListeningPromptAudioUrl(target, ['isolation', 'question', 'introduction']);
        const promptCardAnswerAudioUrl = isPromptCard(target)
            ? getListeningAnswerAudioUrl(target, ['isolation', 'introduction', 'question'])
            : '';
        if (audioUrl) {
            target.__runtimePromptAudio = audioUrl;
        } else {
            delete target.__runtimePromptAudio;
        }

        State.isFirstRound = false;

        // Prepare UI: placeholder box + controls inside content area
        if ($container && typeof $container.empty === 'function') {
            $container.empty();
        } else if ($jq) {
            $jq('#ll-tools-flashcard').empty();
        }
        const hasImage = !!(target && target.image);
        const promptIsImage = (Util.promptTypeHasImage ? Util.promptTypeHasImage(promptType) : (promptType === 'image')) && hasImage;
        const optionHasAudio = (optionType === 'audio' || optionType === 'text_audio' || (Util.promptTypeHasAudio ? Util.promptTypeHasAudio(promptType) : (promptType === 'audio')));
        const showAnswerText = !Util.isPreReader?.() && /^text/.test(String(optionType || ''));
        const shouldUseVisualizerText = (!optionHasAudio && promptIsImage && showAnswerText);
        const answerLabel = (Util && typeof Util.getEffectiveOptionLabel === 'function')
            ? Util.getEffectiveOptionLabel(target, optionType, promptType, {
                promptRecordingType: target && (target.__promptRecordingType || target.__practiceRecordingType)
            })
            : (target.label || target.title || '');
        const placeholderAspect = hasImage ? getFallbackAspectRatio(true) : null;
        // Build a wrapper so placeholder and visualizer act as a single flex item
        let $stack = null;
        if ($jq) {
            $stack = $jq('<div>', { class: 'listening-stack' });
            if (childListening) {
                $stack.addClass('listening-stack--child');
                bindListeningCelebration($stack[0], isCurrentRound);
            }
        }
        const $ph = insertPlaceholder(
            $stack || ($container || ($jq && $jq('#ll-tools-flashcard'))),
            { textBased: !hasImage, aspectRatio: placeholderAspect }
        );
        if ($ph && ((promptIsImage && !childListening) || rapidMode)) {
            try { $ph.find('.listening-overlay').remove(); } catch (_) { /* no-op */ }
        }
        if (placeholderAspect) {
            const ar = clampAspectRatio(placeholderAspect);
            if (ar) State.listeningLastAspectRatio = ar;
        }
        // Text strip between prompt and visualizer for audio+text listening
        let $text = null;
        if ($jq) {
            $jq('#ll-tools-listening-text').remove();
            if (showAnswerText && !shouldUseVisualizerText && !optionHasAudio) {
                $text = $jq('<div>', {
                    id: 'll-tools-listening-text',
                    class: 'listening-text',
                    text: answerLabel
                });
                if (Cards && typeof Cards.applyAnswerOptionTextStyle === 'function') {
                    Cards.applyAnswerOptionTextStyle($text, answerLabel || '');
                }
                $text.css('opacity', rapidMode ? 1 : 0);
                ($stack || $container || $jq('#ll-tools-flashcard')).append($text);
            }
        }

        // Add a dedicated visualizer element BELOW the image/placeholder and ABOVE the controls
        let $viz = null;
        if ($jq) {
            // Remove any existing instance (fresh per round)
            $jq('#ll-tools-listening-visualizer').remove();
            $viz = $jq('<div>', {
                id: 'll-tools-listening-visualizer',
                class: 'll-tools-loading-animation ll-tools-loading-animation--visualizer',
                'aria-hidden': 'true'
            });
            // Reserve space by inserting the visualizer container even if hidden
            if (!optionHasAudio) {
                $viz.css('visibility', 'hidden');
            }
            if ($stack) {
                $stack.append($viz);
                ($container || $jq('#ll-tools-flashcard')).append($stack);
            } else {
                // Insert visualizer just after the placeholder box
                ($ph && typeof $ph.after === 'function') ? $ph.after($viz) : ($jq('#ll-tools-flashcard').append($viz));
            }
        }
        // Prepare the visualizer now that the element exists
        try {
            const viz = namespace.AudioVisualizer;
            if (viz && typeof viz.prepareForListening === 'function') viz.prepareForListening();
        } catch (_) {}
        // Loading overlay is controlled globally by Dom.showLoading()/hideLoading().
        // Ensure controls appear at the bottom (after placeholder and visualizer)
        ensureControls(utils);
        updateControlsState();
        try {
            if (root.LLFlashcards && root.LLFlashcards.StarManager && typeof root.LLFlashcards.StarManager.updateForWord === 'function') {
                root.LLFlashcards.StarManager.updateForWord(target, { variant: 'listening' });
                // Guard against timing races: re-run shortly after controls settle
                setTimeout(function () {
                    try {
                        if (isCurrentRound()) {
                            root.LLFlashcards.StarManager.updateForWord(target, { variant: 'listening', retryAttempt: 1 });
                        }
                    } catch (_) { /* no-op */ }
                }, 80);
            }
        } catch (_) { /* no-op */ }

        const deferImagePreload = Util.promptTypeHasAudio ? Util.promptTypeHasAudio(promptType) : (promptType === 'audio');
        const isFirstListeningWord = (State.listenIndex || 0) <= 1;
        const skipCurrentWordAudioPreload = isFirstListeningWord && (Util.promptTypeHasAudio ? Util.promptTypeHasAudio(promptType) : (promptType === 'audio'));
        const prefetchRoundSerial = (listeningPrefetchRoundSerial += 1);
        loader.loadResourcesForWord(target, optionType, State.currentCategoryName, categoryConfig, {
            skipImagePreload: deferImagePreload,
            skipAudioPreload: skipCurrentWordAudioPreload,
            audioSource: 'prompt'
        }).then(function () {
            if (!isCurrentRound()) return;
            if (isStartupRound) {
                const startupBulkQueueId = scheduleTimeout(utils, function () {
                    if (isCurrentRound()) queueSelectedCategoryWindow(loader);
                }, 0);
                State.addTimeout && State.addTimeout(startupBulkQueueId);
            }
            // Pre-render content inside placeholder for zero-layout-shift reveal
            try {
                if ($jq && $ph && target && !$ph.find('.quiz-image, .quiz-text, .ll-listening-picture-symbol').length) {
                    if (hasImage) {
                        const $img = $jq('<img>', { src: target.image, alt: '', 'aria-hidden': 'true', class: 'quiz-image' });
                        $img.on('load', function () {
                            if (!isCurrentRound()) return;
                            const fudge = 10;
                            if (this.naturalWidth > this.naturalHeight + fudge) $ph.addClass('landscape');
                            else if (this.naturalWidth + fudge < this.naturalHeight) $ph.addClass('portrait');

                            const ratio = clampAspectRatio(this.naturalWidth / this.naturalHeight);
                            if (ratio) {
                                $ph.parent().css('--ll-listen-ratio', ratio);
                                State.listeningLastAspectRatio = ratio;
                            }
                            if (!optionHasAudio && $ph.hasClass('listening-final') && this.naturalWidth > 0) {
                                trackPresentedTarget();
                            }
                        });
                        $ph.prepend($img);
                    } else {
                        renderTextIntoPlaceholder($ph, answerLabel);
                    }
                }
            } catch (_) {}

            Dom.disableRepeatButton && Dom.disableRepeatButton();
            State.transitionTo(STATES.SHOWING_QUESTION, 'Listening: playing audio');
            // Keep media preloading ahead in small batches so current playback is never blocked.
            const prefetchDelayMs = isFirstListeningWord
                ? LISTENING_PREFETCH_FIRST_BATCH_DELAY_MS
                : LISTENING_PREFETCH_DELAY_MS;
            const prefetchDelayId = scheduleTimeout(utils, function () {
                maybeQueueListeningPrefetch(loader, isFirstListeningWord, prefetchRoundSerial);
            }, prefetchDelayMs);
            State.addTimeout && State.addTimeout(prefetchDelayId);

            // Determine sequence. For image->audio (or audio+text), play intro then isolation only.
            const isoUrl = getListeningPromptAudioUrl(target, ['isolation']);
            const introUrl = getListeningPromptAudioUrl(target, ['introduction']);
            const questionUrl = getListeningPromptAudioUrl(target, ['question']);

            let sequence = [];
            const isImageAudioFlow = hasImage && (optionType === 'audio' || optionType === 'text_audio');
            const isPromptCardImageAudioFlow = isPromptCard(target) && isImageAudioFlow && !!promptIsImage;
            const isAudioPromptFlow = (!promptIsImage && (Util.promptTypeHasAudio ? Util.promptTypeHasAudio(promptType) : (promptType === 'audio')));
            const recordingGap = isAudioPromptFlow ? REPEAT_GAP_MS : INTRO_GAP_MS;
            if (rapidMode) {
                const rapidClip = isPromptCard(target)
                    ? (promptCardAnswerAudioUrl || isoUrl || questionUrl || introUrl || (target && target.__runtimePromptAudio) || null)
                    : (isoUrl || questionUrl || introUrl || (target && target.__runtimePromptAudio) || promptCardAnswerAudioUrl || null);
                if (rapidClip) {
                    sequence = [rapidClip];
                }
            } else if (isPromptCardImageAudioFlow) {
                if (promptCardAnswerAudioUrl) {
                    sequence = [promptCardAnswerAudioUrl];
                }
            } else if (isAudioPromptFlow) {
                const isolationClip = isoUrl || introUrl || questionUrl || (target && target.__runtimePromptAudio) || null;
                const introClip = introUrl || isolationClip;
                if (isolationClip) sequence.push(isolationClip);
                if (introClip) sequence.push(introClip);
                if (isolationClip) sequence.push(isolationClip);
                // Fall back to at least two plays
                if (sequence.length < 2 && isolationClip) sequence.push(isolationClip);
            } else {
                if (isoUrl && introUrl && isoUrl !== introUrl) {
                    sequence = [isoUrl, introUrl];
                } else if (introUrl) {
                    sequence = [introUrl, introUrl];
                } else if (isoUrl) {
                    sequence = [isoUrl, isoUrl];
                } else {
                    const fallbackUrl = questionUrl || (target && target.__runtimePromptAudio) || null;
                    if (fallbackUrl) sequence = [fallbackUrl, fallbackUrl];
                }
            }

            let loadingReleasedForRound = false;
            let loadingReleasePromise = null;
            const releaseRoundLoading = function () {
                if (loadingReleasePromise) return loadingReleasePromise;
                loadingReleasedForRound = true;
                if (Dom && typeof Dom.hideLoading === 'function') {
                    loadingReleasePromise = Promise.resolve(Dom.hideLoading()).catch(function () { return; });
                    return loadingReleasePromise;
                }
                loadingReleasePromise = Promise.resolve();
                return loadingReleasePromise;
            };

            const followCurrentTarget = function () {
                const a = (audioApi && typeof audioApi.getCurrentTargetAudio === 'function')
                    ? audioApi.getCurrentTargetAudio() : null;
                if (a && Dom && typeof Dom.bindRepeatButtonAudio === 'function') {
                    Dom.bindRepeatButtonAudio(a);
                }
                if (a && audioVisualizer && typeof audioVisualizer.followAudio === 'function') {
                    audioVisualizer.followAudio(a);
                }
                try { if (a && !a.paused && Dom.setRepeatButton) Dom.setRepeatButton('stop'); } catch (_) {}
                return a;
            };

            let requestedClips = 0;
            let completedClips = 0;
            function creditPlayedRound() {
                if (!completedClips || completedClips !== requestedClips
                    || !isCurrentRound() || State.is?.(STATES.SHOWING_RESULTS)) return;
                listeningPlayedFullRound = true;
                if (!listeningActivityCredited) {
                    listeningActivityCredited = !!getProgressTracker()?.trackListeningActivity?.({categoryName, wordsetId});
                }
            }

            const setAndPlayUntilEnd = function (url, playbackOptions) {
                const playOpts = (playbackOptions && typeof playbackOptions === 'object') ? playbackOptions : {};
                if (!isCurrentRound()) return Promise.resolve();
                // A resume during this recording should play the paused media, not repeat the previous gap.
                setRoundResume(null);
                requestedClips++;
                if (playOpts.asPrompt !== false) {
                    target.__runtimePromptAudio = String(url || '').trim();
                }
                return Promise.resolve(releaseRoundLoading()).then(function () {
                    if (!isCurrentRound()) return;
                    const p = (audioApi && typeof audioApi.setTargetWordAudio === 'function')
                        ? audioApi.setTargetWordAudio(target, { autoplay: false, audioUrl: url })
                        : Promise.resolve();
                    return Promise.resolve(p).then(function () {
                        if (!isCurrentRound()) return;
                        const a = followCurrentTarget();
                        return new Promise(function (resolve) {
                            if (!a) {
                                resolve();
                                return;
                            }

                            // The learner can start this clip manually after autoplay is blocked.
                            let started = false;
                            a.addEventListener('playing', function () {
                                started = true;
                                trackPresentedTarget();
                            }, { once: true });

                            let settled = false;
                            let onEnded = null;
                            let onError = null;
                            const cleanup = function () {
                                if (onEnded) {
                                    try { a.removeEventListener('ended', onEnded); } catch (_) { /* no-op */ }
                                }
                                if (onError) {
                                    try { a.removeEventListener('error', onError); } catch (_) { /* no-op */ }
                                }
                                onEnded = null;
                                onError = null;
                            };
                            const finish = function () {
                                if (settled) return;
                                settled = true;
                                cleanup();
                                resolve();
                            };

                            onEnded = function () {
                                if (started) {
                                    completedClips++;
                                    if (playOpts.lastClip) creditPlayedRound();
                                }
                                finish();
                            };
                            onError = finish;
                            try { a.addEventListener('ended', onEnded, { once: true }); } catch (_) { /* no-op */ }
                            try { a.addEventListener('error', onError, { once: true }); } catch (_) { /* no-op */ }

                            if (audioApi && typeof audioApi.playAudio === 'function') {
                                Promise.resolve(audioApi.playAudio(a)).catch(function () {
                                    // Keep this recording in place while the browser waits for a tap to enable sound.
                                    if (!childListening || rapidMode || !Dom.isSoundGateActive?.()) finish();
                                });
                                return;
                            }

                            try {
                                const fallbackPlay = a.play();
                                if (fallbackPlay && typeof fallbackPlay.catch === 'function') {
                                    fallbackPlay.catch(function () { finish(); });
                                }
                            } catch (_) {
                                finish();
                            }
                        });
                    });
                }).catch(function (e) {
                    console.warn('Listening: failed to set/play audio', e);
                    return Promise.resolve();
                });
            };

            const revealContent = function () {
                if (!$jq) return;
                const $overlay = $ph ? $ph.find('.listening-overlay') : $jq('#ll-tools-flashcard .listening-overlay');
                if ($overlay.length) {
                    if (childListening) {
                        const picture = $ph?.find('.quiz-image')[0];
                        const fadeIn = () => {
                            if (isCurrentRound()) $overlay.addClass('listening-overlay--fading');
                        };
                        if (picture && !picture.complete) {
                            $jq(picture).one('load error', fadeIn);
                        } else {
                            fadeIn();
                        }
                    } else {
                        $overlay.fadeOut(200, function () { $jq(this).remove(); });
                    }
                }
                try { $ph && $ph.addClass('listening-final'); } catch (_) {}
                if (!optionHasAudio && ((showAnswerText && String(answerLabel || '').trim()) || $ph?.find('.quiz-image')[0]?.naturalWidth > 0)) {
                    trackPresentedTarget();
                }
            };

            const scheduleAdvance = function (delayMs) {
                if (!isCurrentRound()) return;
                // A prompt-only round also has to reach its answer reveal.
                creditPlayedRound();
                const advanceTimeoutId = scheduleTimeout(utils, function () {
                    if (!isCurrentRound()) return;
                    if (State.listeningPaused) {
                        setRoundResume(function () { scheduleAdvance(delayMs); });
                        return;
                    }
                    const total = Array.isArray(State.wordsLinear) ? State.wordsLinear.length : 0;
                    const atEnd = total > 0 ? ((State.listenIndex || 0) >= total) : true;
                    const pending = hasPendingCategoryLoads(loader);

                    if (atEnd && pending) {
                        if (Dom && typeof Dom.showLoading === 'function') Dom.showLoading();
                        waitForNextAvailableWords(loader, isCurrentRound).then(function (hasWords) {
                            if (!isCurrentRound()) return;
                            const hasMore = hasWords && (State.wordsLinear || []).length > 0 && (State.listenIndex || 0) < (State.wordsLinear || []).length;
                            const stillPending = hasPendingCategoryLoads(loader);
                            if (!hasMore && stillPending) {
                                const retryAdvanceId = scheduleTimeout(utils, function () {
                                    scheduleAdvance(320);
                                }, 320);
                                State.addTimeout && State.addTimeout(retryAdvanceId);
                                return;
                            }
                            if (!hasMore && !stillPending) {
                                if (tryContinueListeningSequence()) {
                                    return;
                                }
                                if (State.listeningLoop) {
                                    try {
                                        rebuildWordsLinear();
                                    } catch (_) { }
                                    resetListeningHistory();
                                    resetListeningPrefetchPlanner();
                                    State.listenIndex = 0;
                                    State.forceTransitionTo(STATES.QUIZ_READY, 'Loop listening after preload');
                                    if (typeof utils.runQuizRound === 'function') {
                                        utils.runQuizRound();
                                    } else if (typeof utils.startQuizRound === 'function') {
                                        utils.startQuizRound();
                                    }
                                } else {
                                    showFinalListeningResults('Listening complete');
                                }
                                return;
                            }
                            State.forceTransitionTo(STATES.QUIZ_READY, 'Listening continue after preload');
                            if (typeof utils.runQuizRound === 'function') {
                                utils.runQuizRound();
                            } else if (typeof utils.startQuizRound === 'function') {
                                utils.startQuizRound();
                            }
                        });
                        return;
                    }

                    if (atEnd) {
                        if (tryContinueListeningSequence()) {
                            return;
                        }
                        if (State.listeningLoop) {
                            const $jq = getJQuery();
                            const doRestart = function () {
                                if (!isCurrentRound()) return;
                                try {
                                    rebuildWordsLinear();
                                } catch (_) {}
                                resetListeningHistory();
                                resetListeningPrefetchPlanner();
                                State.listenIndex = 0;
                                State.forceTransitionTo(STATES.QUIZ_READY, 'Loop listening');
                                if (typeof utils.runQuizRound === 'function') utils.runQuizRound();
                            };
                            if ($jq) {
                                const $content = $jq('#ll-tools-flashcard-content');
                                const $ov = $jq('<div>', { class: 'll-listening-loop-overlay' }).css({ display: 'none' });
                                $content.append($ov);
                                $ov.fadeIn(180, function () {
                                    doRestart();
                                    $ov.fadeOut(220, function () { $ov.remove(); });
                                });
                            } else {
                                doRestart();
                            }
                        } else {
                            showFinalListeningResults('Listening complete');
                        }
                    } else {
                        State.forceTransitionTo(STATES.QUIZ_READY, 'Next listening item');
                        if (typeof utils.runQuizRound === 'function') {
                            utils.runQuizRound();
                        } else if (typeof utils.startQuizRound === 'function') {
                            utils.startQuizRound();
                        }
                    }
                }, (typeof delayMs === 'number') ? delayMs : 800);
                State.addTimeout(advanceTimeoutId);
                setRoundResume(function () { scheduleAdvance(delayMs); });
            };

            const showVisualizerAnswerText = function () {
                if (!$jq || !$viz || !$viz.length || !shouldUseVisualizerText) return;
                let $label = $viz.find('.listening-visualizer-text');
                if (!$label.length) {
                    $label = $jq('<div>', { class: 'listening-visualizer-text', text: answerLabel });
                    $viz.append($label);
                } else {
                    $label.text(answerLabel);
                }
                $label.css('opacity', 1);
                $viz.css('visibility', 'visible');
            };

            const maybeShowAnswerText = function () {
                if (!$jq || !$ph || !showAnswerText) return;
                if (optionType === 'text') {
                    $ph.empty();
                }
                if (shouldUseVisualizerText) {
                    showVisualizerAnswerText();
                } else {
                    const existingText = $ph.find('.quiz-text');
                    if (existingText.length) {
                        existingText.text(answerLabel);
                    } else {
                        renderTextIntoPlaceholder($ph, answerLabel);
                    }
                }
            };

            // Countdown helper: show 3-2-1 to the side of the prompt
            const startCountdown = function () {
                return new Promise(function (resolve) {
                    if (!$jq || !isCurrentRound()) { resolve(); return; }
                    let $vizEl = ($viz && $viz.length) ? $viz : $jq('#ll-tools-listening-visualizer');
                    if (!$vizEl.length) {
                        $vizEl = $jq('<div>', { id: 'll-tools-listening-visualizer', class: 'll-tools-loading-animation ll-tools-loading-animation--visualizer' });
                        ($stack || $jq('#ll-tools-flashcard')).append($vizEl);
                    }
                    $viz = $vizEl;
                    $vizEl.addClass('countdown-active').css('visibility', 'visible');
                    const $bars = $vizEl.find('.ll-tools-visualizer-bar');
                    if ($bars && $bars.length) { $bars.css({ opacity: 0, display: 'none' }); }

                    let $cd = $vizEl.find('.ll-tools-listening-countdown');
                    if (!$cd.length) {
                        $cd = $jq('<div>', { class: 'll-tools-listening-countdown listening-countdown' });
                        $vizEl.append($cd);
                    }
                    const countdownState = { current: 3, done: false };
                    const render = function () {
                        $cd.empty().append($jq('<span>', { class: 'digit', text: String(countdownState.current) }));
                    };
                    const finish = function () {
                        if (countdownState.done) return;
                        countdownState.done = true;
                        setRoundResume(null);
                        if ($cd && $cd.length) { $cd.remove(); }
                        if ($vizEl && $vizEl.length) {
                            $vizEl.removeClass('countdown-active');
                            if ($bars && $bars.length) { $bars.css({ opacity: optionHasAudio ? 1 : 0, display: optionHasAudio ? '' : 'none' }); }
                            if (!optionHasAudio && !shouldUseVisualizerText) { $vizEl.css('visibility', 'hidden'); }
                        }
                        resolve();
                    };
                    const scheduleStep = function (delayMs) {
                        const delay = (typeof delayMs === 'number') ? delayMs : 900;
                        setRoundResume(function () { scheduleStep(delay); });
                        const tid = scheduleTimeout(utils, function () {
                            if (State.listeningPaused) {
                                setRoundResume(function () { scheduleStep(delay); });
                                return;
                            }
                            countdownState.current -= 1;
                            if (countdownState.current <= 0) {
                                const finTid = scheduleTimeout(utils, finish, 200);
                                State.addTimeout && State.addTimeout(finTid);
                                setRoundResume(function () { finish(); });
                                return;
                            }
                            render();
                            scheduleStep(900);
                        }, delay);
                        State.addTimeout && State.addTimeout(tid);
                    };
                    render();
                    scheduleStep(900);
                });
            };

            function scheduleSequenceFrom(idx, delay) {
                if (!isCurrentRound()) return;
                const goNext = function () {
                    if (!State.listeningPaused) playSequenceFrom(idx);
                };
                setRoundResume(goNext);
                if (!State.listeningPaused) {
                    State.addTimeout(scheduleTimeout(utils, goNext, delay));
                }
            }

            function playSequenceFrom(idx) {
                if (!isCurrentRound()) return;
                if (!sequence.length || idx >= sequence.length) {
                    const finishSequence = function () {
                        Dom.setRepeatButton && Dom.setRepeatButton('play');
                        scheduleAdvance(rapidMode ? getRapidListeningGapMs() : undefined);
                    };
                    const t = scheduleTimeout(utils, finishSequence, rapidMode ? 0 : 300);
                    State.addTimeout(t);
                    setRoundResume(function () {
                        const tid = scheduleTimeout(utils, finishSequence, rapidMode ? 0 : 200);
                        State.addTimeout && State.addTimeout(tid);
                    });
                    return;
                }
                setAndPlayUntilEnd(sequence[idx], {
                    asPrompt: !isPromptCardImageAudioFlow || rapidMode,
                    lastClip: idx === sequence.length - 1
                }).then(function () {
                    const isTwoClipImageAudio = (sequence.length === 2 && isImageAudioFlow);
                    const delay = rapidMode
                        ? 0
                        : isTwoClipImageAudio
                        ? INTRO_GAP_MS
                        : idx === 1 ? recordingGap : 150; // default small gap
                    scheduleSequenceFrom(idx + 1, delay);
                }).catch(function () { playSequenceFrom(idx + 1); });
            }

            const revealAndContinue = function (nextIndex = 0, playedCue = false) {
                if (State.listeningPaused) {
                    setRoundResume(function () { revealAndContinue(nextIndex, playedCue); });
                    return;
                }
                if (childListening && optionHasAudio) {
                    maybeShowAnswerText();
                } else if (showAnswerText && $jq) {
                    if (shouldUseVisualizerText) {
                        showVisualizerAnswerText();
                    } else {
                        const $t = $jq('#ll-tools-listening-text');
                        if ($t.length) { $t.css('opacity', 1); }
                    }
                }
                revealContent();
                if (!optionHasAudio && $jq && !shouldUseVisualizerText) {
                    $jq('#ll-tools-listening-visualizer').hide();
                }
                if (optionHasAudio && sequence.length) {
                    if (playedCue && nextIndex < sequence.length) {
                        scheduleSequenceFrom(nextIndex, recordingGap);
                    } else {
                        playSequenceFrom(nextIndex);
                    }
                } else {
                    releaseRoundLoading();
                    const finishNoAudio = function () {
                        Dom.setRepeatButton && Dom.setRepeatButton('play');
                        scheduleAdvance();
                    };
                    const t = scheduleTimeout(utils, finishNoAudio, 600);
                    State.addTimeout(t);
                    setRoundResume(function () {
                        const tid = scheduleTimeout(utils, finishNoAudio, 250);
                        State.addTimeout && State.addTimeout(tid);
                    });
                }
            };

            if (rapidMode) {
                const $viz = $jq ? $jq('#ll-tools-listening-visualizer') : null;
                if ($viz && $viz.length) {
                    const $bars = $viz.find('.ll-tools-visualizer-bar');
                    if ($bars && $bars.length) {
                        $bars.css({ opacity: sequence.length ? 1 : 0, display: sequence.length ? '' : 'none' });
                    }
                    if (!sequence.length && !shouldUseVisualizerText) {
                        $viz.css('visibility', 'hidden');
                    }
                }

                Promise.resolve(releaseRoundLoading()).catch(function () { return; }).then(function () {
                    if (State.listeningPaused) {
                        setRoundResume(function () {
                            if (sequence.length) {
                                playSequenceFrom(0);
                            } else {
                                scheduleAdvance(getRapidListeningGapMs());
                            }
                        });
                        return;
                    }
                    if (showAnswerText) {
                        maybeShowAnswerText();
                    }
                    revealContent();
                    if (sequence.length) {
                        playSequenceFrom(0);
                        return;
                    }
                    Dom.setRepeatButton && Dom.setRepeatButton('play');
                    scheduleAdvance(getRapidListeningGapMs());
                });
            } else if (childListening) {
                const promptClip = isPromptCardImageAudioFlow && audioUrl;
                const cue = promptClip || (optionHasAudio ? sequence[0] : '');
                const nextIndex = cue && !promptClip ? 1 : 0;
                const startCue = function () {
                    if (!isCurrentRound()) return;
                    if (State.listeningPaused) {
                        setRoundResume(startCue);
                        return;
                    }
                    const cueFinished = cue ? setAndPlayUntilEnd(cue) : Promise.resolve();
                    cueFinished.then(function () {
                        if (isCurrentRound()) revealAndContinue(nextIndex, !!cue);
                    });
                };
                releaseRoundLoading().then(startCue);
            } else if (isPromptCardImageAudioFlow) {
                const $viz = $jq ? $jq('#ll-tools-listening-visualizer') : null;
                if ($viz && $viz.length) {
                    const $bars = $viz.find('.ll-tools-visualizer-bar');
                    if ($bars && $bars.length) { $bars.css({ opacity: 1, display: '' }); }
                }

                Promise.resolve(releaseRoundLoading()).catch(function () { return; }).then(function () {
                    revealContent();
                    if (!audioUrl) {
                        return Promise.resolve();
                    }
                    return setAndPlayUntilEnd(audioUrl, { asPrompt: true });
                }).then(function () {
                    return startCountdown();
                }).then(function () {
                    const playAnswer = function () {
                        if (State.listeningPaused) {
                            setRoundResume(function () { playAnswer(); });
                            return;
                        }
                        if (sequence.length) {
                            setAndPlayUntilEnd(sequence[0], { asPrompt: false, lastClip: true }).then(function () {
                                const finishPromptCardRound = function () {
                                    Dom.setRepeatButton && Dom.setRepeatButton('play');
                                    scheduleAdvance();
                                };
                                const t = scheduleTimeout(utils, finishPromptCardRound, 300);
                                State.addTimeout && State.addTimeout(t);
                                setRoundResume(function () {
                                    const tid = scheduleTimeout(utils, finishPromptCardRound, 200);
                                    State.addTimeout && State.addTimeout(tid);
                                });
                            });
                            return;
                        }
                        Dom.setRepeatButton && Dom.setRepeatButton('play');
                        scheduleAdvance();
                    };
                    playAnswer();
                });
            } else if (promptIsImage || !sequence.length) {
                const $viz = $jq ? $jq('#ll-tools-listening-visualizer') : null;
                if ($viz && $viz.length) {
                    const $bars = $viz.find('.ll-tools-visualizer-bar');
                    if ($bars && $bars.length) { $bars.css({ opacity: 0, display: 'none' }); }
                }
                // For image-prompt/no-audio startup, show the listening UI/countdown instead of
                // keeping the generic loading spinner visible for the entire countdown window.
                Promise.resolve(releaseRoundLoading()).catch(function () { return; });
                const launchCountdown = function () {
                    setRoundResume(null);
                    Promise.resolve(releaseRoundLoading()).catch(function () { return; }).then(function () {
                        return startCountdown();
                    }).then(revealAndContinue);
                };
                const delayBeforeCountdown = scheduleTimeout(utils, launchCountdown, 700);
                State.addTimeout && State.addTimeout(delayBeforeCountdown);
                setRoundResume(function () {
                    const tid = scheduleTimeout(utils, launchCountdown, 250);
                    State.addTimeout && State.addTimeout(tid);
                });
            } else {
                // Audio-first flow: play once, then countdown, then finish sequence
                setAndPlayUntilEnd(sequence[0]).catch(function () { }).then(function () {
                    return startCountdown();
                }).then(function () {
                    const afterAudioPrompt = function () {
                        if (State.listeningPaused) {
                            setRoundResume(function () { afterAudioPrompt(); });
                            return;
                        }
                        if (showAnswerText) {
                            maybeShowAnswerText();
                        }
                        revealContent();
                        playSequenceFrom(1);
                    };
                    afterAudioPrompt();
                });
            }
        }).catch(function (err) {
            if (!isCurrentRound()) return;
            console.error('Error in listening run:', err);
            if (audioVisualizer && typeof audioVisualizer.stop === 'function') {
                audioVisualizer.stop();
            }
            if (Dom && typeof Dom.hideLoading === 'function') {
                Dom.hideLoading();
            }
            State.forceTransitionTo(STATES.QUIZ_READY, 'Listening error recovery');
            try { WakeLock.update(); } catch (_) { }
        });
        return true;
    }

    root.LLFlashcards = root.LLFlashcards || {};
    root.LLFlashcards.Modes = root.LLFlashcards.Modes || {};
    root.LLFlashcards.Modes.Listening = {
        initialize,
        getChoiceCount,
        getPromptAudioUrl: getListeningPromptAudioUrl,
        recordAnswerResult,
        selectTargetWord,
        onFirstRoundStart,
        onCorrectAnswer,
        onWrongAnswer,
        runRound,
        appendBoundedSelectionChunk,
        queueCategoryPrefetch: function (loader) { return queueSelectedCategoryWindow(loader || FlashcardLoader); },
        cancelPendingCategoryLoads,
        getCategoryLoadSignal: () => categoryLoadController?.signal,
        onStarChange,
        hasPlayedFullRound: () => listeningPlayedFullRound,
        getTotalCount: function () { return (State.wordsLinear || []).length; },
        getProgressDisplayState: function () { return getProgressDisplayState(FlashcardLoader); }
    };

})(window);
