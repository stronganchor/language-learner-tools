(function (root) {
    'use strict';

    // Namespaces
    root.LLFlashcards = root.LLFlashcards || {};
    const State = (root.LLFlashcards.State = root.LLFlashcards.State || {});
    const Selection = (root.LLFlashcards.Selection = root.LLFlashcards.Selection || {});
    const Util = (root.LLFlashcards.Util = root.LLFlashcards.Util || {});
    const Dom = (root.LLFlashcards.Dom = root.LLFlashcards.Dom || {});
    const Cards = (root.LLFlashcards.Cards = root.LLFlashcards.Cards || {});
    const Results = (root.LLFlashcards.Results = root.LLFlashcards.Results || {});
    const FlashcardAudio = root.FlashcardAudio;
    const FlashcardLoader = root.FlashcardLoader;
    const STATES = State.STATES || {};

    function normalizeStarMode(mode) {
        const val = (mode || '').toString();
        return (val === 'only' || val === 'normal' || val === 'weighted') ? val : 'normal';
    }

    const INTRO_GAP_MS = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData.introSilenceMs === 'number')
        ? root.llToolsFlashcardsData.introSilenceMs : 800;
    const INTRO_WORD_GAP_MS = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData.introWordSilenceMs === 'number')
        ? root.llToolsFlashcardsData.introWordSilenceMs : 800;
    const INTRO_NO_AUDIO_READ_MS = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData.introNoAudioReadMs === 'number')
        ? root.llToolsFlashcardsData.introNoAudioReadMs : 1400;
    const INTRO_AUDIO_RETRY_LIMIT = 2;
    const INTRO_CLICK_CONFETTI_COOLDOWN_MS = 180;
    const INTRO_CLICK_DUPLICATE_GUARD_MS = 450;
    const LEARNING_SET_SPLIT_THRESHOLD = 15;
    const LEARNING_SET_MAX_SIZE = 12;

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

    function normalizeWordId(value) {
        const id = parseInt(value, 10);
        return id > 0 ? id : 0;
    }

    function isPromptEligibleWord(word) {
        if (!word || typeof word !== 'object') return false;
        if (Selection && typeof Selection.isWordBlockedFromPromptRounds === 'function') {
            try {
                if (Selection.isWordBlockedFromPromptRounds(word)) return false;
            } catch (_) { /* no-op */ }
        }
        return true;
    }

    function pickWeightedId(ids, avoidId) {
        const list = Array.isArray(ids) ? ids.slice() : [];
        if (!list.length) return null;
        const lookup = getStarredLookup();
        const mode = getStarMode();
        let pool = list;
        if (avoidId) {
            const filtered = pool.filter(id => id !== avoidId);
            if (filtered.length) pool = filtered;
        }
        if (mode === 'only') {
            pool = pool.filter(id => lookup[id]);
            if (!pool.length) return null;
        }
        if (mode === 'weighted') {
            const weighted = [];
            pool.forEach(id => {
                const w = lookup[id] ? 2 : 1;
                for (let i = 0; i < w; i++) weighted.push(id);
            });
            if (!weighted.length) return null;
            return weighted[Math.floor(Math.random() * weighted.length)];
        }
        return pool[Math.floor(Math.random() * pool.length)];
    }

    // ---- helpers (learning-specific) ----
    function ensureDefaults() {
        if (!State.wordsAnsweredSinceLastIntro) State.wordsAnsweredSinceLastIntro = new Set();
        if (!State.wordCorrectCounts) State.wordCorrectCounts = {};
        if (!Array.isArray(State.wrongAnswerQueue)) State.wrongAnswerQueue = [];
        if (typeof State.turnIndex !== 'number') State.turnIndex = 0;
        if (typeof State.learningCorrectStreak !== 'number') State.learningCorrectStreak = 0;
        if (typeof State.learningChoiceCount !== 'number') State.learningChoiceCount = 2;
        if (typeof State.MIN_CHOICE_COUNT !== 'number') State.MIN_CHOICE_COUNT = 2;
        if (typeof State.MAX_CHOICE_COUNT !== 'number') State.MAX_CHOICE_COUNT = 6;
        if (typeof State.MIN_CORRECT_COUNT !== 'number') State.MIN_CORRECT_COUNT = 3;
        if (!Array.isArray(State.introducedWordIDs)) State.introducedWordIDs = [];
        if (!Array.isArray(State.learningReviewWordIDs)) State.learningReviewWordIDs = [];
        if (!State.wordIntroductionProgress) State.wordIntroductionProgress = {};
        if (!Array.isArray(State.learningWordSets)) State.learningWordSets = [];
        if (typeof State.learningWordSetIndex !== 'number') State.learningWordSetIndex = 0;
        if (typeof State.learningWordSetSignature !== 'string') State.learningWordSetSignature = '';

        // Back-compat: if wrongAnswerQueue is an array of IDs, convert to objects with randomized dueTurn
        if (State.wrongAnswerQueue.length && typeof State.wrongAnswerQueue[0] !== 'object') {
            State.wrongAnswerQueue = State.wrongAnswerQueue.map(id => ({
                id,
                dueTurn: State.turnIndex + randomDelay()
            }));
        }
    }

    function isDailyLearn() {
        return root.llToolsFlashcardsData?.lastLaunchPlan?.details?.daily_goal_reason === 'learn';
    }

    function isShortDailyLearn() {
        return isDailyLearn() && State.wordsToIntroduce?.length > 0 && State.wordsToIntroduce.length < 4;
    }

    function dailyOutcomeSource(wordId) {
        if (!isShortDailyLearn()) return '';
        return State.learningReviewWordIDs.includes(normalizeWordId(wordId)) ? 'daily_learn_review' : 'daily_learn_round';
    }

    function completedDailyLearnWords() {
        return isDailyLearn() ? Number(root.llToolsFlashcardsData.logicalSessionCompletedBefore) || 0 : 0;
    }

    function syncProgressUI() {
        if (!Dom || typeof Dom.updateLearningProgress !== 'function') return;
        const total = isDailyLearn() ? Number(root.llToolsFlashcardsData.logicalSessionTotal) || State.totalWordCount : State.totalWordCount;
        Dom.updateLearningProgress(
            State.introducedWordIDs.length,
            total,
            State.wordCorrectCounts,
            State.wordIntroductionProgress,
            completedDailyLearnWords()
        );
    }

    function getDailyLearnResults() {
        if (!isDailyLearn()) return null;
        const completedBefore = completedDailyLearnWords();
        const mastered = Object.values(State.wordCorrectCounts).filter(count => count >= State.MIN_CORRECT_COUNT).length;
        return {
            total: completedBefore + State.wordsToIntroduce.length,
            correct: completedBefore + mastered
        };
    }

    function getCurrentDisplayMode() {
        return (Selection && Selection.getCurrentDisplayMode)
            ? Selection.getCurrentDisplayMode()
            : 'image';
    }

    function applyConstraints(desiredCount) {
        const mode = getCurrentDisplayMode();
        let maxCount = (root.llToolsFlashcardsData && root.llToolsFlashcardsData.maxOptionsOverride)
            ? parseInt(root.llToolsFlashcardsData.maxOptionsOverride, 10)
            : 9;

        if (mode === 'text' || mode === 'text_audio') maxCount = Math.min(maxCount, 4);

        const cfg = (Selection && typeof Selection.getCategoryConfig === 'function')
            ? Selection.getCategoryConfig(State.currentCategoryName)
            : null;
        const promptType = cfg ? cfg.prompt_type : null;
        const optionType = cfg ? (cfg.option_type || cfg.mode) : mode;
        const isImagePromptAudio = (Util.promptTypeHasImage ? Util.promptTypeHasImage(promptType) : (promptType === 'image'))
            && (optionType === 'audio' || optionType === 'text_audio');
        if (isImagePromptAudio) {
            maxCount = Math.min(maxCount, 4);
        }

        const introducedCount = State.introducedWordIDs.length + State.learningReviewWordIDs.length;
        maxCount = Math.min(maxCount, introducedCount);
        maxCount = Math.max(2, maxCount);

        return Math.min(desiredCount, maxCount);
    }

    // ----- WRONG-ANSWER SCHEDULING (randomized, like original behavior) -----
    function randomDelay() {
        return (Util && typeof Util.randomInt === 'function')
            ? Util.randomInt(1, 3)
            : (1 + Math.floor(Math.random() * 3)); // 1..3
    }

    function findWrongObj(id) {
        for (let i = 0; i < State.wrongAnswerQueue.length; i++) {
            const it = State.wrongAnswerQueue[i];
            if (it && it.id === id) return it;
        }
        return null;
    }

    function scheduleWrong(id, baseTurn) {
        const normalizedId = parseInt(id, 10) || id;
        const obj = findWrongObj(normalizedId);
        const due = (typeof baseTurn === 'number' ? baseTurn : State.turnIndex) + randomDelay();
        if (obj) {
            obj.dueTurn = due; // reschedule
        } else {
            State.wrongAnswerQueue.push({ id: normalizedId, dueTurn: due });
        }
    }

    function removeFromWrongQueue(id) {
        const normalizedId = parseInt(id, 10) || id;
        State.wrongAnswerQueue = State.wrongAnswerQueue.filter(function (x) {
            return x && x.id !== normalizedId;
        });
    }

    function readyWrongs() {
        const now = State.turnIndex;
        return State.wrongAnswerQueue.filter(x => x.dueTurn <= now);
    }

    function pickReadyWrongWithSpacing(readyList) {
        const ready = Array.isArray(readyList) ? readyList : readyWrongs();
        if (!ready.length) return { id: null, fallbackId: null };

        // Prefer not to repeat last shown
        const notRepeat = ready.filter(x => x.id !== State.lastWordShownId);
        const pool = notRepeat.length ? notRepeat : ready;

        // Random pick among ready pool
        const pick = pool[Math.floor(Math.random() * pool.length)];
        if (notRepeat.length) {
            return { id: pick ? pick.id : null, fallbackId: pick ? pick.id : null };
        }

        // If we'd repeat immediately, defer but remember a fallback in case nothing else is available
        return { id: null, fallbackId: pick ? pick.id : null };
    }

    function getLearningCategoryScanOrder() {
        const ordered = [];
        const seen = {};
        const fromState = Array.isArray(State.categoryNames) ? State.categoryNames : [];
        fromState.forEach(function (name) {
            const key = String(name || '').trim();
            if (!key || seen[key]) return;
            seen[key] = true;
            ordered.push(key);
        });
        const byCategory = (State.wordsByCategory && typeof State.wordsByCategory === 'object')
            ? Object.keys(State.wordsByCategory)
            : [];
        byCategory.forEach(function (name) {
            const key = String(name || '').trim();
            if (!key || seen[key]) return;
            seen[key] = true;
            ordered.push(key);
        });
        return ordered;
    }

    function wordObjectById(wordId) {
        const normalizedId = normalizeWordId(wordId);
        if (!normalizedId) return null;

        for (let name of getLearningCategoryScanOrder()) {
            const words = (State.wordsByCategory && State.wordsByCategory[name]) || [];
            const word = words.find(function (item) {
                return normalizeWordId(item && item.id) === normalizedId && isPromptEligibleWord(item);
            });
            if (word) {
                try { word.__categoryName = name; } catch (_) { /* no-op */ }
                State.currentCategoryName = name;
                State.currentCategory = words;
                return word;
            }
        }
        return null;
    }

    function findWordObjectById(wordId) {
        const normalizedId = normalizeWordId(wordId);
        if (!normalizedId) return null;

        for (let name of getLearningCategoryScanOrder()) {
            const words = (State.wordsByCategory && State.wordsByCategory[name]) || [];
            const word = words.find(function (item) {
                return normalizeWordId(item && item.id) === normalizedId && isPromptEligibleWord(item);
            });
            if (word) {
                return word;
            }
        }
        return null;
    }

    function normalizeWordIdList(input) {
        const seen = new Set();
        const out = [];
        (Array.isArray(input) ? input : []).forEach(function (value) {
            const id = parseInt(value, 10);
            if (!id || seen.has(id)) return;
            seen.add(id);
            out.push(id);
        });
        return out;
    }

    function learningWordLastSeenAt(word) {
        const raw = String((word && word.progress_last_seen_at) || '').trim();
        if (!raw) return 0;
        // Progress timestamps are MySQL UTC strings. Never interpret them in
        // the device's local timezone when ordering fresh Learning sets.
        const utc = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(raw)
            ? raw.replace(' ', 'T') + 'Z'
            : raw;
        if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,3})?Z$/.test(utc)) return 0;
        const timestamp = Date.parse(utc);
        return Number.isFinite(timestamp) ? Math.max(0, timestamp) : 0;
    }

    function collectAllLearningWordIds() {
        const seen = new Set();
        const allIds = [];
        const lastSeenById = {};
        for (const name of (State.categoryNames || [])) {
            const list = (State.wordsByCategory && State.wordsByCategory[name]) || [];
            for (const w of list) {
                if (!isPromptEligibleWord(w)) continue;
                const id = normalizeWordId(w && w.id);
                if (!id) continue;
                // The same word may have separate copies in several selected
                // categories. Its newest known study time owns its priority.
                lastSeenById[id] = Math.max(lastSeenById[id] || 0, learningWordLastSeenAt(w));
                if (seen.has(id)) continue;
                seen.add(id);
                allIds.push(id);
            }
        }
        return allIds.map(function (id, index) {
            return { id: id, index: index, lastSeenAt: lastSeenById[id] || 0 };
        }).sort(function (left, right) {
            return left.lastSeenAt - right.lastSeenAt || left.index - right.index;
        }).map(function (entry) { return entry.id; });
    }

    function buildWordIdSignature(ids) {
        return normalizeWordIdList(ids)
            .slice()
            .sort(function (a, b) { return a - b; })
            .join(',');
    }

    function buildLearningWordSets(allIds) {
        const ids = normalizeWordIdList(allIds);
        if (!ids.length) return [];
        if (ids.length <= LEARNING_SET_SPLIT_THRESHOLD) {
            return [ids];
        }

        const setCount = Math.ceil(ids.length / LEARNING_SET_MAX_SIZE);
        const baseSize = Math.floor(ids.length / setCount);
        const remainder = ids.length % setCount;
        const sets = [];
        let offset = 0;

        for (let i = 0; i < setCount; i++) {
            const size = baseSize + (i < remainder ? 1 : 0);
            sets.push(ids.slice(offset, offset + size));
            offset += size;
        }

        return sets.filter(function (set) { return Array.isArray(set) && set.length > 0; });
    }

    function getLearningWordSets() {
        return Array.isArray(State.learningWordSets) ? State.learningWordSets : [];
    }

    function getLearningWordSetIndex() {
        const sets = getLearningWordSets();
        if (!sets.length) return 0;
        const raw = parseInt(State.learningWordSetIndex, 10);
        if (!Number.isFinite(raw)) return 0;
        return Math.max(0, Math.min(raw, sets.length - 1));
    }

    function getCurrentLearningWordSetIds() {
        const sets = getLearningWordSets();
        if (!sets.length) return [];
        return normalizeWordIdList(sets[getLearningWordSetIndex()]);
    }

    function resetCurrentLearningSetProgress() {
        State.introducedWordIDs = [];
        State.wordIntroductionProgress = {};
        State.wordCorrectCounts = {};
        State.wrongAnswerQueue = [];
        State.wordsAnsweredSinceLastIntro = new Set();
        State.lastWordShownId = null;
        State.learningTurnsSinceReview = 0;
        State.turnIndex = 0;
        State.learningCorrectStreak = 0;
        State.learningChoiceCount = State.MIN_CHOICE_COUNT || 2;
        State.currentChoiceCount = State.learningChoiceCount;
        State.isIntroducingWord = false;
    }

    function buildWeightedOrder(ids, avoidId) {
        const pool = Array.isArray(ids) ? ids.slice() : [];
        const order = [];
        let avoid = avoidId;

        while (pool.length) {
            const picked = pickWeightedId(pool, avoid);
            if (picked === null) break;
            order.push(picked);
            const idx = pool.indexOf(picked);
            if (idx > -1) {
                pool.splice(idx, 1);
            } else {
                break;
            }
            avoid = null;
        }

        return order;
    }

    function wordsConflictForOptions(leftWord, rightWord) {
        if (!leftWord || !rightWord) return false;
        if (Selection && typeof Selection.wordsConflictForOptions === 'function') {
            return Selection.wordsConflictForOptions(leftWord, rightWord);
        }
        return false;
    }

    function selectBootstrapIntroIds(notYetIntroduced, takeCount) {
        const take = parseInt(takeCount, 10);
        if (!Array.isArray(notYetIntroduced) || !notYetIntroduced.length || !take) {
            return [];
        }

        const orderedIds = buildWeightedOrder(notYetIntroduced);
        if (!orderedIds.length) return [];

        const lockedWords = (State.introducedWordIDs || [])
            .map(id => findWordObjectById(id))
            .filter(Boolean);

        if (take >= 2 && lockedWords.length === 0) {
            for (let i = 0; i < orderedIds.length; i++) {
                const firstId = orderedIds[i];
                const firstWord = findWordObjectById(firstId);
                if (!firstWord) continue;

                for (let j = i + 1; j < orderedIds.length; j++) {
                    const secondId = orderedIds[j];
                    const secondWord = findWordObjectById(secondId);
                    if (!secondWord) continue;
                    if (wordsConflictForOptions(firstWord, secondWord)) continue;
                    return [firstId, secondId];
                }
            }
        }

        const selected = [];
        const selectedWords = [];
        for (const candidateId of orderedIds) {
            if (selected.length >= take) break;
            const candidateWord = findWordObjectById(candidateId);
            if (!candidateWord) continue;

            const conflictsLocked = lockedWords.some(existing => wordsConflictForOptions(existing, candidateWord));
            const conflictsSelected = selectedWords.some(existing => wordsConflictForOptions(existing, candidateWord));
            if (conflictsLocked || conflictsSelected) continue;

            selected.push(candidateId);
            selectedWords.push(candidateWord);
        }

        if (selected.length) return selected;
        // Keep learning flow moving even when every remaining intro word conflicts.
        return orderedIds.slice(0, Math.max(1, take));
    }

    function pickNextIntroId(notYetIntroduced, avoidId) {
        if (!Array.isArray(notYetIntroduced) || !notYetIntroduced.length) return null;
        const orderedIds = buildWeightedOrder(notYetIntroduced, avoidId);
        if (!orderedIds.length) return null;

        const introducedWords = (State.introducedWordIDs || [])
            .map(id => findWordObjectById(id))
            .filter(Boolean);

        for (const candidateId of orderedIds) {
            const candidateWord = findWordObjectById(candidateId);
            if (!candidateWord) continue;
            const conflictsIntroduced = introducedWords.some(existing => wordsConflictForOptions(existing, candidateWord));
            if (!conflictsIntroduced) {
                return candidateId;
            }
        }

        return orderedIds[0];
    }

    // ---- initialization (called from Selection.initializeLearningMode) ----
    function initialize() {
        ensureDefaults();
        const starMode = getStarMode();
        const starredLookup = getStarredLookup();
        let allIds = collectAllLearningWordIds();
        State.learningReviewWordIDs = [];
        const data = root.llToolsFlashcardsData;
        const targets = isDailyLearn() ? normalizeWordIdList(data.dailyLearnTargetWordIds) : [];
        const savedCounts = {};
        if (targets.length) {
            // The planner uses the answer word's ID. The player may show a prompt card instead.
            const session = normalizeWordIdList(data.sessionWordIds);
            allIds = allIds.filter(id => {
                const word = findWordObjectById(id);
                const progressId = Util.getProgressWordId?.(word) ?? normalizeWordId(word?.progress_word_id ?? id);
                if (targets.includes(progressId)) {
                    const count = Number(data.lastLaunchPlan.details.daily_learn_correct?.[progressId]);
                    if (count > 0 && count < State.MIN_CORRECT_COUNT) savedCounts[id] = count;
                    return true;
                }
                if (session.includes(progressId)) State.learningReviewWordIDs.push(id);
                return false;
            });
        }
        const filteredAllIds = (starMode === 'only')
            ? allIds.filter(function (id) { return !!starredLookup[id]; })
            : allIds;
        const nextSignature = buildWordIdSignature(filteredAllIds);
        const needsRebuild =
            !getLearningWordSets().length ||
            State.learningWordSetSignature !== nextSignature;

        if (needsRebuild) {
            State.learningWordSets = buildLearningWordSets(filteredAllIds);
            State.learningWordSetIndex = 0;
            State.learningWordSetSignature = nextSignature;
            resetCurrentLearningSetProgress();
            Object.assign(State.wordCorrectCounts, savedCounts);
        }

        State.wordsToIntroduce = getCurrentLearningWordSetIds();
        State.totalWordCount = State.wordsToIntroduce.length;

        const eligibleLookup = {};
        filteredAllIds.forEach(function (id) {
            const normalizedId = normalizeWordId(id);
            if (normalizedId) eligibleLookup[normalizedId] = true;
        });
        const isEligibleWordId = function (value) {
            const normalizedId = normalizeWordId(value);
            return !!(normalizedId && eligibleLookup[normalizedId]);
        };
        State.introducedWordIDs = (State.introducedWordIDs || []).filter(isEligibleWordId);
        State.wrongAnswerQueue = (State.wrongAnswerQueue || []).filter(function (item) {
            return !!(item && isEligibleWordId(item.id));
        });
        State.wordsToIntroduce = (State.wordsToIntroduce || []).filter(isEligibleWordId);
        State.totalWordCount = State.wordsToIntroduce.length;

        if (State.wordsAnsweredSinceLastIntro && typeof State.wordsAnsweredSinceLastIntro.forEach === 'function') {
            const nextAnswered = [];
            State.wordsAnsweredSinceLastIntro.forEach(function (id) {
                if (isEligibleWordId(id)) nextAnswered.push(normalizeWordId(id));
            });
            State.wordsAnsweredSinceLastIntro = new Set(nextAnswered);
        }

        if (State.wordCorrectCounts && typeof State.wordCorrectCounts === 'object') {
            Object.keys(State.wordCorrectCounts).forEach(function (rawId) {
                if (!isEligibleWordId(rawId)) {
                    delete State.wordCorrectCounts[rawId];
                }
            });
        }
        if (State.wordIntroductionProgress && typeof State.wordIntroductionProgress === 'object') {
            Object.keys(State.wordIntroductionProgress).forEach(function (rawId) {
                if (!isEligibleWordId(rawId)) {
                    delete State.wordIntroductionProgress[rawId];
                }
            });
        }

        // When in starred-only mode, purge any unstarred items from in-progress tracking.
        if (starMode === 'only') {
            const lookup = getStarredLookup();
            State.introducedWordIDs = State.introducedWordIDs.filter(function (id) { return !!lookup[id]; });
            State.wrongAnswerQueue = (State.wrongAnswerQueue || []).filter(function (item) {
                return item && lookup[item.id];
            });
            State.wordsToIntroduce = (State.wordsToIntroduce || []).filter(function (id) { return !!lookup[id]; });
            State.totalWordCount = State.wordsToIntroduce.length;
        }

        State.isLearningMode = true;
        State.isListeningMode = false;
        return true;
    }

    function getSetProgress() {
        ensureDefaults();
        const sets = getLearningWordSets();
        if (!sets.length) {
            return { current: 0, total: 0, hasNext: false };
        }
        const idx = getLearningWordSetIndex();
        return {
            current: idx + 1,
            total: sets.length,
            hasNext: idx < (sets.length - 1)
        };
    }

    function hasNextSet() {
        return !!getSetProgress().hasNext;
    }

    function startNextSet() {
        ensureDefaults();
        const sets = getLearningWordSets();
        if (!sets.length) return false;

        let nextIndex = getLearningWordSetIndex() + 1;
        while (nextIndex < sets.length) {
            const nextIds = normalizeWordIdList(sets[nextIndex]);
            if (nextIds.length) {
                State.learningWordSetIndex = nextIndex;
                resetCurrentLearningSetProgress();
                State.wordsToIntroduce = nextIds;
                State.totalWordCount = nextIds.length;
                syncProgressUI();
                return true;
            }
            nextIndex++;
        }

        return false;
    }

    // ---- choice count API (used by main.js) ----
    function getChoiceCount() {
        ensureDefaults();
        return applyConstraints(State.learningChoiceCount);
    }

    // ---- answer bookkeeping (used by main.js on click) ----
    function recordAnswerResult(wordId, isCorrect, hadWrongThisTurn = false) {
        ensureDefaults();
        const normalizedWordId = parseInt(wordId, 10) || wordId;
        // Keep a same-page fresh launch current even before progress sync has
        // returned. This stays on the existing current-wordset word objects;
        // server and offline progress persistence retain their own ownership.
        const answeredWord = findWordObjectById(normalizedWordId);
        if (answeredWord) {
            answeredWord.progress_last_seen_at = new Date().toISOString().slice(0, 19).replace('T', ' ');
        }

        // Familiar questions still record ordinary study outcomes. They never
        // add a mastery requirement, a delayed retry or a tick on the new-word bar.
        if (State.learningReviewWordIDs.includes(normalizedWordId)) return;
        if (isCorrect && State.learningReviewWordIDs.length) State.learningTurnsSinceReview++;

        if (isCorrect) {
            // Only count toward mastery on first try
            if (!hadWrongThisTurn) {
                State.wordCorrectCounts[normalizedWordId] = (State.wordCorrectCounts[normalizedWordId] || 0) + 1;
                removeFromWrongQueue(normalizedWordId);
                syncProgressUI();
            }
            State.wordsAnsweredSinceLastIntro.add(normalizedWordId);

            // streak up => maybe increase choices
            if (!hadWrongThisTurn || !isShortDailyLearn()) State.learningCorrectStreak += 1;
            const t = State.learningCorrectStreak;
            // A short round has only three passes. Grow its choices on each clean pass.
            const target = isShortDailyLearn() ? Math.min(4, 2 + t) :
                (t >= 13) ? 6 :
                    (t >= 10) ? 5 :
                        (t >= 6) ? 4 :
                            (t >= 3) ? 3 : 2;

            State.learningChoiceCount = applyConstraints(Math.min(target, State.MAX_CHOICE_COUNT));
        } else {
            // Wrong: schedule with randomized reappear turn (1–3 turns later)
            scheduleWrong(normalizedWordId, State.turnIndex);
            State.learningCorrectStreak = 0;
            State.learningChoiceCount = applyConstraints(Math.max(State.MIN_CHOICE_COUNT, State.learningChoiceCount - 1));
        }

        State.currentChoiceCount = State.learningChoiceCount;
    }

    // --- helpers to avoid immediate repeats when only one hard word remains ---
    function pickSprinkleFiller(excludeId) {
        const mastered = State.introducedWordIDs.filter(id => id !== excludeId && (State.wordCorrectCounts[id] || 0) >= State.MIN_CORRECT_COUNT);
        const others = State.introducedWordIDs.filter(id => id !== excludeId);

        const pool = mastered.length ? mastered : others;
        if (!pool.length) return null;

        const pickId = pool[Math.floor(Math.random() * pool.length)];
        return wordObjectById(pickId);
    }

    // ---- selection (introduce or pick next quiz target) ----
    function selectTargetWord() {
        ensureDefaults();
        State.turnIndex++;

        const readyWrongEntries = readyWrongs();
        const hasReadyWrongs = readyWrongEntries.length > 0;
        const hasPendingWrongs = (State.wrongAnswerQueue && State.wrongAnswerQueue.length > 0);
        const everyoneAnsweredThisCycle =
            State.introducedWordIDs.length > 0 &&
            State.introducedWordIDs.every(id => State.wordsAnsweredSinceLastIntro.has(id));

        const notYetIntroduced = (State.wordsToIntroduce || []).filter(id => !State.introducedWordIDs.includes(id));
        const nothingLeftToIntroduce = notYetIntroduced.length === 0;

        // FINISH condition
        const allIntroducedMastered =
            State.introducedWordIDs.length > 0 &&
            State.introducedWordIDs.every(id => (State.wordCorrectCounts[id] || 0) >= State.MIN_CORRECT_COUNT);

        if (nothingLeftToIntroduce && !hasReadyWrongs && !hasPendingWrongs && allIntroducedMastered) {
            State.isIntroducingWord = false;
            return null; // main.js will show results
        }

        // Small daily batches introduce their new words together, then go straight to practice.
        const shortDaily = isShortDailyLearn();
        if ((shortDaily || State.introducedWordIDs.length < 2) && notYetIntroduced.length > 0) {
            const take = Math.min(2 - State.introducedWordIDs.length, notYetIntroduced.length);
            const ids = shortDaily ? notYetIntroduced : selectBootstrapIntroIds(notYetIntroduced, take);
            if (!ids.length) {
                State.isIntroducingWord = false;
                return null;
            }
            const words = ids.map(id => wordObjectById(id)).filter(Boolean);
            if (words.length) {
                State.isIntroducingWord = true;
                State.wordsAnsweredSinceLastIntro.clear();
                return words; // main.js handleWordIntroduction([...])
            }
        }

        // May we introduce a NEW word this turn?
        // Do not hard-cap introductions by a fixed number, or larger sets can get stuck forever.
        const mayIntroduce = !hasReadyWrongs && !hasPendingWrongs && everyoneAnsweredThisCycle && !nothingLeftToIntroduce;

        if (mayIntroduce) {
            const nextId = pickNextIntroId(notYetIntroduced, State.lastWordShownId);
            const word = wordObjectById(nextId);
            if (word) {
                State.isIntroducingWord = true;
                State.wordsAnsweredSinceLastIntro.clear();
                return [word]; // introduce exactly one after the bootstrap
            }
        }

        // Otherwise, choose a PRACTICE target within the introduced set
        State.isIntroducingWord = false;

        // Space successive passes with a familiar prompt. As new words finish,
        // shorten the gap so a single remaining target never repeats immediately.
        if (State.learningReviewWordIDs.length) {
            const remaining = State.introducedWordIDs.filter(id => (State.wordCorrectCounts[id] || 0) < State.MIN_CORRECT_COUNT);
            if (State.learningTurnsSinceReview >= Math.max(1, remaining.length)) {
                const id = State.learningReviewWordIDs.shift();
                State.learningReviewWordIDs.push(id);
                State.learningTurnsSinceReview = 0;
                const word = wordObjectById(id);
                if (word) {
                    State.lastWordShownId = id;
                    return word;
                }
            }
        }

        // Priority 1: a READY wrong (randomized schedule, avoid immediate repeat)
        const { id: readyWrongId, fallbackId: fallbackReadyWrongId } = pickReadyWrongWithSpacing(readyWrongEntries);
        if (readyWrongId) {
            const wrongWord = wordObjectById(readyWrongId);
            if (wrongWord) {
                // After showing a ready wrong, reschedule it again if answered wrong later (handled in recordAnswerResult)
                State.lastWordShownId = wrongWord.id;
                return wrongWord;
            }
        }

        // Priority 2: those not yet answered in this cycle
        const poolNotAnswered = State.introducedWordIDs.filter(id => !State.wordsAnsweredSinceLastIntro.has(id));
        if (poolNotAnswered.length) {
            const pick = pickWeightedId(poolNotAnswered, State.lastWordShownId);
            const word = wordObjectById(pick);
            if (word) {
                State.lastWordShownId = word.id;
                return word;
            }
        }

        // Priority 3: least-known (below mastery) — avoid immediate repeat via sprinkle
        const needPractice = State.introducedWordIDs.filter(id => (State.wordCorrectCounts[id] || 0) < State.MIN_CORRECT_COUNT);
        if (needPractice.length) {
            // if exactly one hard word remains and was just shown, sprinkle a filler
            if (needPractice.length === 1 && State.lastWordShownId === needPractice[0]) {
                const filler = pickSprinkleFiller(needPractice[0]);
                if (filler) {
                    State.lastWordShownId = filler.id;
                    return filler;
                }
            }
            const min = Math.min(...needPractice.map(id => State.wordCorrectCounts[id] || 0));
            const pool = needPractice.filter(id => (State.wordCorrectCounts[id] || 0) === min);
            const pick = pickWeightedId(pool, State.lastWordShownId);
            const word = wordObjectById(pick);
            if (word) {
                // try to avoid immediate repeat with a quick sprinkle
                if (word.id === State.lastWordShownId) {
                    const filler = pickSprinkleFiller(word.id);
                    if (filler) {
                        State.lastWordShownId = filler.id;
                        return filler;
                    }
                }
                State.lastWordShownId = word.id;
                return word;
            }
        }

        // Fallback: any introduced (try to avoid repeat)
        if (State.introducedWordIDs.length) {
            const id = pickWeightedId(State.introducedWordIDs, State.lastWordShownId);
            const word = wordObjectById(id);
            if (word) {
                State.lastWordShownId = word.id;
                return word;
            }
        }

        // If nothing else fit but a ready wrong was waiting, allow it now
        if (fallbackReadyWrongId) {
            const wrongFallback = wordObjectById(fallbackReadyWrongId);
            if (wrongFallback) {
                State.lastWordShownId = wrongFallback.id;
                return wrongFallback;
            }
        }

        // Nothing viable
        return null;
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

    function unbindIntroductionTapConfetti($jq) {
        if (!$jq || typeof $jq !== 'function') return;
        const $container = $jq('#ll-tools-flashcard');
        if ($container && $container.length) {
            $container.off('.llIntroTapConfetti');
        }
    }

    function startIntroductionTapConfetti($card, event) {
        const effectsApi = root.LLFlashcards && root.LLFlashcards.Effects;
        if (!effectsApi || typeof effectsApi.startConfetti !== 'function') return;

        const viewportWidth = Math.max(1, root.innerWidth || 1);
        const viewportHeight = Math.max(1, root.innerHeight || 1);
        const sourceEvent = event && event.originalEvent ? event.originalEvent : event;
        const touchPoint = sourceEvent && sourceEvent.changedTouches && sourceEvent.changedTouches[0];

        let clientX = null;
        let clientY = null;
        if (touchPoint) {
            clientX = touchPoint.clientX;
            clientY = touchPoint.clientY;
        } else if (sourceEvent && typeof sourceEvent.clientX === 'number' && typeof sourceEvent.clientY === 'number') {
            clientX = sourceEvent.clientX;
            clientY = sourceEvent.clientY;
        }

        if (!Number.isFinite(clientX) || !Number.isFinite(clientY)) {
            const cardEl = $card && typeof $card.get === 'function' ? $card.get(0) : null;
            const rect = cardEl && typeof cardEl.getBoundingClientRect === 'function'
                ? cardEl.getBoundingClientRect()
                : null;
            if (rect) {
                clientX = rect.left + (rect.width / 2);
                clientY = rect.top + (rect.height / 2);
            } else {
                clientX = viewportWidth / 2;
                clientY = viewportHeight * 0.45;
            }
        }

        const origin = {
            x: Math.max(0, Math.min(1, clientX / viewportWidth)),
            y: Math.max(0, Math.min(1, clientY / viewportHeight))
        };

        effectsApi.startConfetti({
            particleCount: 4,
            spread: 24,
            angle: 90,
            origin: origin,
            duration: 20
        });
    }

    function bindIntroductionTapConfetti($jq) {
        if (!$jq || typeof $jq !== 'function') return;
        const $container = $jq('#ll-tools-flashcard');
        if (!$container.length) return;

        let lastPointerHandledAt = 0;
        let lastConfettiAt = 0;
        const maybeCelebrateTap = function (e) {
            if (State.abortAllOperations || !State.isIntroducing || !State.isIntroducing()) return;
            if ($jq(e.target).closest('.ll-audio-play').length) return;
            const $card = $jq(this);
            if (!$card.hasClass('introducing-active')) return;
            const now = Date.now();
            if ((now - lastConfettiAt) < INTRO_CLICK_CONFETTI_COOLDOWN_MS) return;
            lastConfettiAt = now;
            startIntroductionTapConfetti($card, e);
        };

        unbindIntroductionTapConfetti($jq);
        $container
            .on('pointerdown.llIntroTapConfetti', '.flashcard-container.introducing', function (e) {
                e.stopPropagation();
            })
            .on('pointerup.llIntroTapConfetti', '.flashcard-container.introducing', function (e) {
                lastPointerHandledAt = Date.now();
                maybeCelebrateTap.call(this, e);
            })
            .on('click.llIntroTapConfetti', '.flashcard-container.introducing', function (e) {
                if (lastPointerHandledAt > 0 && (Date.now() - lastPointerHandledAt) < INTRO_CLICK_DUPLICATE_GUARD_MS) {
                    return;
                }
                maybeCelebrateTap.call(this, e);
            });
    }

    function restartIntroductionPulseAnimation($allCards, $card) {
        if (!$card || !$card.length) return;
        if ($allCards && $allCards.length) {
            $allCards.removeClass('introducing-active');
        } else {
            $card.removeClass('introducing-active');
        }

        // Force a reflow so the CSS animation restarts for repeated clips on the same card.
        const cardEl = $card.get(0);
        if (cardEl) {
            try { void cardEl.offsetWidth; } catch (_) { /* no-op */ }
        }

        $card.addClass('introducing-active');
    }

    function releaseIntroLoading() {
        if (State.learningIntroLoadingReleased) return Promise.resolve();
        State.learningIntroLoadingReleased = true;
        if (Dom && typeof Dom.hideLoading === 'function') {
            return Promise.resolve(Dom.hideLoading()).catch(function () { return; });
        }
        return Promise.resolve();
    }

    function categoryConfigRequiresAudio(config) {
        const cfg = (config && typeof config === 'object') ? config : {};
        const promptType = String(cfg.prompt_type || 'audio');
        const optionType = String(cfg.option_type || cfg.mode || '');
        const promptHasAudio = (Util && typeof Util.promptTypeHasAudio === 'function')
            ? Util.promptTypeHasAudio(promptType)
            : (promptType === 'audio' || promptType === 'image_audio');
        return promptHasAudio || optionType === 'audio' || optionType === 'text_audio';
    }

    function getIntroductionOptionType(config, fallbackMode) {
        const cfg = (config && typeof config === 'object') ? config : {};
        return String(cfg.option_type || cfg.mode || fallbackMode || '');
    }

    function isTextToTextIntroduction(config, fallbackMode) {
        const cfg = (config && typeof config === 'object') ? config : {};
        const promptType = String(cfg.prompt_type || 'audio');
        const optionType = getIntroductionOptionType(cfg, fallbackMode);

        if (Util && typeof Util.isTextToTextQuizPresentation === 'function') {
            return Util.isTextToTextQuizPresentation(promptType, optionType);
        }

        const promptHasText = Util && typeof Util.promptTypeHasText === 'function'
            ? Util.promptTypeHasText(promptType)
            : (promptType === 'text_translation' || promptType === 'text_title');
        const promptHasImage = Util && typeof Util.promptTypeHasImage === 'function'
            ? Util.promptTypeHasImage(promptType)
            : false;
        const plainTextOption = Util && typeof Util.isPlainTextOptionType === 'function'
            ? Util.isPlainTextOptionType(optionType)
            : (optionType === 'text' || optionType === 'text_title' || optionType === 'text_translation');

        return promptHasText && !promptHasImage && plainTextOption;
    }

    function getIntroductionPromptText(word, promptType) {
        if (!word || typeof word !== 'object') return '';

        const promptLabel = String(word.prompt_label || '').trim();
        if (promptLabel) return promptLabel;

        const promptTextType = Util && typeof Util.getPromptTextType === 'function'
            ? Util.getPromptTextType(promptType)
            : '';

        if (promptTextType === 'text_translation') {
            const translation = String(word.translation || '').trim();
            if (translation) return translation;
        }

        if (promptTextType === 'text_title') {
            const title = String(word.title || '').trim();
            if (title) return title;
        }

        const label = String(word.label || '').trim();
        if (label) return label;

        return String(word.title || word.translation || '').trim();
    }

    function getIntroductionAnswerText(word, optionType, promptType) {
        if (Util && typeof Util.getEffectiveOptionLabel === 'function') {
            return Util.getEffectiveOptionLabel(word, optionType, promptType);
        }
        if (!word || typeof word !== 'object') return '';
        return String(word.label || word.title || word.translation || '').trim();
    }

    function appendTextPairIntroductionCard($jq, word, config, fallbackMode) {
        if (!$jq || typeof $jq !== 'function') return null;

        const cfg = (config && typeof config === 'object') ? config : {};
        const promptType = String(cfg.prompt_type || 'audio');
        const optionType = getIntroductionOptionType(cfg, fallbackMode);
        const rawPrompt = getIntroductionPromptText(word, promptType);
        const promptText = Util.displayWordText && Util.getPromptTextType?.(promptType) !== 'text_translation'
            ? Util.displayWordText(word, rawPrompt) : rawPrompt;
        const answerText = getIntroductionAnswerText(word, optionType, promptType);
        const title = String((word && word.title) || '').trim();
        const wordId = word && word.id ? word.id : '';
        const label = promptText && answerText
            ? promptText + ' / ' + answerText
            : (promptText || answerText || title);

        const $card = $jq('<div>', {
            class: 'flashcard-container text-based ll-learning-intro-pair-card',
            'data-word': title,
            'data-word-id': wordId,
            'data-learning-intro-pair': '1',
            'aria-label': label
        });

        $jq('<div>', {
            text: promptText,
            class: 'll-learning-intro-pair-prompt',
            dir: 'auto'
        }).appendTo($card);

        $jq('<div>', {
            class: 'll-learning-intro-pair-divider',
            'aria-hidden': 'true'
        }).appendTo($card);

        $jq('<div>', {
            text: answerText,
            class: 'll-learning-intro-pair-answer',
            dir: 'auto'
        }).appendTo($card);

        $jq('#ll-tools-flashcard').append($card);
        return $card;
    }

    function buildIntroductionAudioPattern(word, requiresAudio) {
        if (!requiresAudio) {
            return [];
        }

        const introAudio = FlashcardAudio && typeof FlashcardAudio.selectBestAudio === 'function'
            ? FlashcardAudio.selectBestAudio(word, ['introduction'])
            : '';
        const isoAudio = FlashcardAudio && typeof FlashcardAudio.selectBestAudio === 'function'
            ? FlashcardAudio.selectBestAudio(word, ['isolation'])
            : '';

        if (introAudio && isoAudio && introAudio !== isoAudio) {
            const useIntroFirst = Math.random() < 0.5;
            return useIntroFirst ? [introAudio, isoAudio, introAudio] : [isoAudio, introAudio, isoAudio];
        }

        const singleAudio = introAudio || isoAudio || (word && word.audio);
        return [singleAudio, singleAudio, singleAudio];
    }

    function introduceWords(words, context) {
        if (!State.isIntroducing()) {
            console.warn('introduceWords called but not in INTRODUCING_WORDS state');
            return;
        }

        const wordsArray = Array.isArray(words) ? words : [words];
        const $jq = getJQuery();
        State.learningIntroLoadingReleased = false;

        if ($jq) {
            unbindIntroductionTapConfetti($jq);
            $jq('#ll-tools-flashcard').removeClass('audio-line-layout').empty();
            $jq('#ll-tools-flashcard-content').removeClass('audio-line-mode');
        } else if (typeof document !== 'undefined') {
            const container = document.getElementById('ll-tools-flashcard');
            if (container) {
                container.classList && container.classList.remove('audio-line-layout');
                container.innerHTML = '';
            }
            const content = document.getElementById('ll-tools-flashcard-content');
            if (content && content.classList) {
                content.classList.remove('audio-line-mode');
            }
        }

        Dom.restoreHeaderUI && Dom.restoreHeaderUI();
        Dom.disableRepeatButton && Dom.disableRepeatButton();
        syncProgressUI();

        const mode = getCurrentDisplayMode();
        const cfg = (Selection && typeof Selection.getCategoryConfig === 'function')
            ? Selection.getCategoryConfig(State.currentCategoryName)
            : {};
        const introMode = (cfg && (Util.promptTypeHasImage ? Util.promptTypeHasImage(cfg.prompt_type) : (cfg.prompt_type === 'image')) && (mode === 'audio' || mode === 'text_audio'))
            ? 'image'
            : mode;
        const introRequiresAudio = categoryConfigRequiresAudio(cfg);
        const introUsesTextPair = isTextToTextIntroduction(cfg, mode);

        Promise.all(wordsArray.map(word => FlashcardLoader.loadResourcesForWord(word, introMode, State.currentCategoryName, cfg))).then(function () {
            if (!State.isIntroducing()) {
                console.warn('State changed during word loading, aborting introduction');
                return;
            }

            wordsArray.forEach((word, index) => {
                const $card = introUsesTextPair
                    ? appendTextPairIntroductionCard($jq, word, cfg, mode)
                    : Cards.appendWordToContainer(word, introMode, cfg.prompt_type || 'audio');
                if ($card && typeof $card.attr === 'function') {
                    $card.attr('data-word-index', index);
                }

                const audioPattern = buildIntroductionAudioPattern(word, introRequiresAudio);

                if ($card && typeof $card.attr === 'function') {
                    $card.attr('data-audio-required', introRequiresAudio ? '1' : '0');
                    $card.attr('data-audio-pattern', JSON.stringify(audioPattern));
                }
            });

            if ($jq) {
                const $introCards = $jq('.flashcard-container');
                const showIntroCards = function () {
                    if (Cards && typeof Cards.fitImageAnswerOptionCardsForViewport === 'function') {
                        Cards.fitImageAnswerOptionCardsForViewport();
                    }
                    $introCards.hide().css('visibility', 'visible');
                    $introCards.addClass('introducing');
                    $introCards.fadeIn(600);
                    bindIntroductionTapConfetti($jq);
                };
                $introCards.css({ display: '', visibility: 'hidden' });
                if (Cards && typeof Cards.prepareTextAnswerOptionCardsForReveal === 'function') {
                    Cards.prepareTextAnswerOptionCardsForReveal().then(showIntroCards);
                } else {
                    showIntroCards();
                }
            }

            const timeoutId = scheduleTimeout(context, function () {
                playIntroductionSequence(wordsArray, 0, 0, context, 0);
            }, 650);
            State.addTimeout(timeoutId);
        }).catch(function (err) {
            console.error('Error preparing introductions:', err);
            if ($jq) {
                unbindIntroductionTapConfetti($jq);
            }
            if (context && typeof context.showLoadingError === 'function') {
                context.showLoadingError({
                    reason: 'learning-introduction',
                    errorMessage: (err && err.message) ? String(err.message) : ''
                });
                return;
            }
            State.forceTransitionTo(STATES.QUIZ_READY, 'Introduction error');
        });
    }

    function continueIntroductionSequence(words, wordIndex, repetition, context, options) {
        const opts = options || {};
        const currentWord = words[wordIndex];
        const countProgress = opts.countProgress !== false;
        const normalizedCurrentId = parseInt(currentWord && currentWord.id, 10) || (currentWord && currentWord.id);

        if (countProgress && normalizedCurrentId) {
            State.wordIntroductionProgress[normalizedCurrentId] =
                (State.wordIntroductionProgress[normalizedCurrentId] || 0) + 1;
            syncProgressUI();
        }

        if (repetition < State.AUDIO_REPETITIONS - 1) {
            const nextTimeoutId = scheduleTimeout(context, function () {
                if (!State.abortAllOperations) {
                    playIntroductionSequence(words, wordIndex, repetition + 1, context, 0);
                }
            }, INTRO_GAP_MS);
            State.addTimeout(nextTimeoutId);
            return;
        }

        if (normalizedCurrentId && !State.introducedWordIDs.includes(normalizedCurrentId)) {
            State.introducedWordIDs.push(normalizedCurrentId);
            const wordId = Util.getProgressWordId?.(currentWord) ?? normalizedCurrentId;
            if (wordId > 0 && opts.recordStudy !== false && State.wordIntroductionProgress[normalizedCurrentId] > 0
                && !State.abortAllOperations && State.isIntroducing()) {
                const tracker = root.LLFlashcards.ProgressTracker;
                const study = { mode: 'learning', wordId, categoryName: currentWord.__categoryName || State.currentCategoryName || '' };
                if (isDailyLearn()) {
                    const source = isShortDailyLearn() ? 'daily_learn_round' : 'learning_introduction';
                    tracker?.trackWordExposure?.({ ...study, word: currentWord, payload: { event_source: source } });
                } else {
                    tracker?.trackCategoryStudy?.({ ...study, units: 1 });
                }
            }
        }
        const nextTimeoutId = scheduleTimeout(context, function () {
            if (!State.abortAllOperations) {
                playIntroductionSequence(words, wordIndex + 1, 0, context, 0);
            }
        }, INTRO_WORD_GAP_MS);
        State.addTimeout(nextTimeoutId);
    }

    function playIntroductionSequence(words, wordIndex, repetition, context, retryCount) {
        const $jq = getJQuery();

        if (State.abortAllOperations || !State.isIntroducing()) {
            if ($jq) {
                unbindIntroductionTapConfetti($jq);
            }
            return;
        }

        if (wordIndex >= words.length) {
            Dom.enableRepeatButton && Dom.enableRepeatButton();
            if ($jq) {
                unbindIntroductionTapConfetti($jq);
                $jq('.flashcard-container').removeClass('introducing introducing-active').addClass('fade-out');
            }
            State.isIntroducingWord = false;

            const timeoutId = scheduleTimeout(context, function () {
                if (!State.abortAllOperations) {
                    State.transitionTo(STATES.QUIZ_READY, 'Introduction complete');
                    if (context && typeof context.startQuizRound === 'function') {
                        context.startQuizRound();
                    }
                }
            }, 300);
            State.addTimeout(timeoutId);
            return;
        }

        const currentWord = words[wordIndex];
        const currentCategoryName = String((currentWord && currentWord.__categoryName) || '').trim();
        if (currentCategoryName) {
            State.currentCategoryName = currentCategoryName;
            State.currentCategory = (State.wordsByCategory && State.wordsByCategory[currentCategoryName]) || State.currentCategory;
            try {
                if (Dom && typeof Dom.updateCategoryNameDisplay === 'function') {
                    Dom.updateCategoryNameDisplay(currentCategoryName);
                }
            } catch (_) { /* no-op */ }
        }
        let $currentCard = null;
        let $introCards = null;
        if ($jq) {
            $introCards = $jq('.flashcard-container');
            $currentCard = $jq('.flashcard-container[data-word-index="' + wordIndex + '"]');
            if (!$currentCard.length) {
                console.warn('Card disappeared during introduction');
                return;
            }

            restartIntroductionPulseAnimation($introCards, $currentCard);
        }

        const timeoutId = scheduleTimeout(context, function () {
            if (State.abortAllOperations || !State.isIntroducing()) return;

            let audioPattern = [];
            if ($currentCard && typeof $currentCard.attr === 'function') {
                const raw = $currentCard.attr('data-audio-pattern') || '[]';
                try { audioPattern = JSON.parse(raw); } catch (_) { audioPattern = []; }
            }
            const audioUrl = audioPattern[repetition] || audioPattern[0];
            const retriesUsed = Math.max(0, parseInt(retryCount, 10) || 0);
            const audioRequired = $currentCard && typeof $currentCard.attr === 'function'
                ? ($currentCard.attr('data-audio-required') !== '0')
                : true;
            if (!audioRequired) {
                releaseIntroLoading().then(function () {
                    const readTimeoutId = scheduleTimeout(context, function () {
                        if (State.abortAllOperations || !State.isIntroducing()) return;
                        const card = $currentCard?.[0];
                        const visibleContent = card && (card.textContent.trim() || card.querySelector('.quiz-image')?.naturalWidth > 0);
                        continueIntroductionSequence(words, wordIndex, repetition, context, {
                            countProgress: true,
                            recordStudy: !!visibleContent
                        });
                    }, INTRO_NO_AUDIO_READ_MS);
                    State.addTimeout(readTimeoutId);
                });
                return;
            }
            if (!audioUrl) {
                console.error('Failed to create introduction audio');
                releaseIntroLoading();
                continueIntroductionSequence(words, wordIndex, repetition, context, { countProgress: false });
                return;
            }
            const managedAudio = FlashcardAudio.createIntroductionAudio
                ? FlashcardAudio.createIntroductionAudio(audioUrl)
                : null;

            if (!managedAudio) {
                console.error('Failed to create introduction audio');
                releaseIntroLoading();
                continueIntroductionSequence(words, wordIndex, repetition, context, { countProgress: false });
                return;
            }

            if (Dom && typeof Dom.bindRepeatButtonAudio === 'function') {
                Dom.bindRepeatButtonAudio(managedAudio.audio || null);
                if (Dom.setRepeatButton) Dom.setRepeatButton('stop');
            }

            releaseIntroLoading().then(function () {
                return managedAudio.playUntilEnd();
            })
                .then(() => {
                    if (State.abortAllOperations || !managedAudio.isValid() || !State.isIntroducing()) {
                        managedAudio.cleanup();
                        return;
                    }
                    managedAudio.cleanup();
                    continueIntroductionSequence(words, wordIndex, repetition, context, { countProgress: true });
                })
                .catch(err => {
                    console.warn('Audio play failed during introduction:', err);
                    managedAudio.cleanup();
                    if (retriesUsed < INTRO_AUDIO_RETRY_LIMIT) {
                        const retryDelay = 180 * (retriesUsed + 1);
                        const retryTimeoutId = scheduleTimeout(context, function () {
                            if (!State.abortAllOperations) {
                                playIntroductionSequence(words, wordIndex, repetition, context, retriesUsed + 1);
                            }
                        }, retryDelay);
                        State.addTimeout(retryTimeoutId);
                        return;
                    }
                    console.warn('Skipping failed introduction clip after retries', {
                        wordId: currentWord && currentWord.id ? currentWord.id : null,
                        repetition: repetition
                    });
                    continueIntroductionSequence(words, wordIndex, repetition, context, { countProgress: false });
                });
        }, 100);
        State.addTimeout(timeoutId);
    }

    function onFirstRoundStart() {
        ensureDefaults();
        const hasProgress =
            (Array.isArray(State.introducedWordIDs) && State.introducedWordIDs.length > 0) ||
            (State.wordCorrectCounts && Object.keys(State.wordCorrectCounts).length > 0) ||
            (Array.isArray(State.wrongAnswerQueue) && State.wrongAnswerQueue.length > 0);
        if (!hasProgress) {
            initialize();
        }
        syncProgressUI();
        return true;
    }

    function onCorrectAnswer(ctx) {
        if (!ctx || !ctx.targetWord) return;
        recordAnswerResult(ctx.targetWord.id, true, ctx.hadWrongThisTurn);
        State.isIntroducingWord = false;
        return true;
    }

    function onWrongAnswer(ctx) {
        if (!ctx || !ctx.targetWord) return;
        recordAnswerResult(ctx.targetWord.id, false);
        return true;
    }

    function handleNoTarget(utils) {
        ensureDefaults();
        if (State.isFirstRound && State.totalWordCount === 0) {
            if (utils && typeof utils.showLoadingError === 'function') {
                utils.showLoadingError();
            }
            return true;
        }
        if (isDailyLearn() && utils?.tryContinueLogicalSession?.()) return true;
        State.transitionTo(STATES.SHOWING_RESULTS, 'Quiz complete');
        if (Results && typeof Results.showResults === 'function') {
            Results.showResults();
        }
        return true;
    }

    function handlePostSelection(selection, context) {
        ensureDefaults();
        syncProgressUI();

        if (State.isIntroducingWord) {
            if (!State.canIntroduceWords()) {
                console.warn('Cannot introduce words in current state:', State.getState ? State.getState() : '');
                State.isIntroducingWord = false;
                return false;
            }
            State.transitionTo(STATES.INTRODUCING_WORDS, 'Starting word introduction');
            introduceWords(selection, context);
            return true;
        }
        return false;
    }

    function beforeOptionsFill() {
        ensureDefaults();
        const choiceCount = getChoiceCount();
        State.currentChoiceCount = choiceCount;
        if (root.FlashcardOptions && typeof root.FlashcardOptions.initializeOptionsCount === 'function') {
            root.FlashcardOptions.initializeOptionsCount(choiceCount);
        }
        syncProgressUI();
        return true;
    }

    function normalizeRecordingType(value) {
        return String(value || '')
            .trim()
            .toLowerCase()
            .replace(/[\s_]+/g, '-')
            .replace(/[^a-z0-9-]/g, '');
    }

    function selectPromptAudioEntry(word, preferredTypes) {
        if (!word || typeof word !== 'object') {
            return null;
        }

        const files = Array.isArray(word.audio_files) ? word.audio_files : [];
        const orderedTypes = [];
        const seenTypes = {};
        preferredTypes.forEach(function (type) {
            const key = normalizeRecordingType(type);
            if (!key || seenTypes[key]) {
                return;
            }
            seenTypes[key] = true;
            orderedTypes.push(key);
        });

        const preferredSpeaker = parseInt(word.preferred_speaker_user_id, 10) || 0;
        const hasUrl = function (entry) {
            return !!(entry && typeof entry.url === 'string' && entry.url.trim() !== '');
        };

        for (let i = 0; i < orderedTypes.length; i += 1) {
            const type = orderedTypes[i];

            if (preferredSpeaker > 0) {
                const sameSpeaker = files.find(function (entry) {
                    return hasUrl(entry)
                        && normalizeRecordingType(entry.recording_type) === type
                        && (parseInt(entry.speaker_user_id, 10) || 0) === preferredSpeaker;
                });
                if (sameSpeaker) {
                    return {
                        type: type,
                        url: String(sameSpeaker.url).trim()
                    };
                }
            }

            const anySpeaker = files.find(function (entry) {
                return hasUrl(entry) && normalizeRecordingType(entry.recording_type) === type;
            });
            if (anySpeaker) {
                return {
                    type: type,
                    url: String(anySpeaker.url).trim()
                };
            }
        }

        const fallback = files.find(hasUrl);
        if (fallback) {
            return {
                type: normalizeRecordingType(fallback.recording_type) || (orderedTypes[0] || ''),
                url: String(fallback.url).trim()
            };
        }

        const directAudio = typeof word.audio === 'string' ? word.audio.trim() : '';
        if (!directAudio) {
            return null;
        }

        return {
            type: orderedTypes[0] || '',
            url: directAudio
        };
    }

    function configureTargetAudio(target) {
        if (State.isIntroducingWord || !target) return;
        const promptType = State.currentPromptType || 'audio';
        if (!(Util.promptTypeHasAudio ? Util.promptTypeHasAudio(promptType) : (promptType === 'audio'))) {
            delete target.__runtimePromptAudio;
            delete target.__promptRecordingType;
            return;
        }

        if (Util && typeof Util.isPromptCard === 'function' && Util.isPromptCard(target) && typeof Util.getPromptAudioUrl === 'function' && Util.getPromptAudioUrl(target)) {
            target.__runtimePromptAudio = Util.getPromptAudioUrl(target);
            delete target.__promptRecordingType;
            return;
        }

        const questionAudio = selectPromptAudioEntry(target, ['question', 'isolation', 'introduction']);
        if (questionAudio && questionAudio.url) {
            target.__runtimePromptAudio = questionAudio.url;
        }

        if (questionAudio && questionAudio.type) {
            target.__promptRecordingType = questionAudio.type;
        } else {
            delete target.__promptRecordingType;
        }
    }

    // Public API
    root.LLFlashcards.Modes = root.LLFlashcards.Modes || {};
    root.LLFlashcards.Modes.Learning = {
        initialize,
        getChoiceCount,
        recordAnswerResult,
        selectTargetWord,
        getSetProgress,
        getDailyLearnResults,
        dailyOutcomeSource,
        hasNextSet,
        startNextSet,
        onCorrectAnswer,
        onWrongAnswer,
        onFirstRoundStart,
        handleNoTarget,
        handlePostSelection,
        beforeOptionsFill,
        configureTargetAudio
    };

    // Back-compat alias for existing calls in main.js
    root.LLFlashcards.LearningMode = root.LLFlashcards.Modes.Learning;

})(window);
