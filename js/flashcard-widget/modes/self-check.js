(function (root) {
    'use strict';

    root.LLFlashcards = root.LLFlashcards || {};
    root.LLFlashcards.Modes = root.LLFlashcards.Modes || {};

    const State = (root.LLFlashcards.State = root.LLFlashcards.State || {});
    const Selection = (root.LLFlashcards.Selection = root.LLFlashcards.Selection || {});
    const Results = (root.LLFlashcards.Results = root.LLFlashcards.Results || {});
    const Util = (root.LLFlashcards.Util = root.LLFlashcards.Util || {});
    const STATES = State.STATES || {};
    const SelfCheckShared = root.LLToolsSelfCheckShared || {};
    const $ = root.jQuery;
    let currentPromptAudio = null;
    let currentPromptAudioButton = null;
    let cancelPromptAudio = null;
    let disposeActiveRound = null;
    let roundGeneration = 0;
    let microphoneUnavailableForSession = false;
    const SELF_CHECK_AUTO_ADVANCE_DELAY_MS = 700;
    const SELF_CHECK_AUDIO_FAIL_DELAY_MS = 900;
    const SELF_CHECK_AUDIO_TIMEOUT_MS = 10000;
    const SELF_CHECK_RECORDING_LIMIT_MS = 10000;
    const SELF_CHECK_SCORE_LIMIT_MS = 7000;
    const SELF_CHECK_ACTION_DONT_KNOW = {
        value: 'idk', labelKey: 'selfCheckDontKnow', fallback: "I don't know it", className: 'll-study-check-btn--idk'
    };
    const SELF_CHECK_ACTIONS_RESULT = [
        { value: 'wrong', labelKey: 'selfCheckGotWrong', fallback: 'I got it wrong', className: 'll-study-check-btn--wrong' },
        { value: 'close', labelKey: 'selfCheckGotClose', fallback: 'I got close', className: 'll-study-check-btn--close' },
        { value: 'right', labelKey: 'selfCheckGotRight', fallback: 'I got it right', className: 'll-study-check-btn--right' }
    ];
    const SELF_CHECK_SPEECH_GLYPHS = {
        record: '<rect x="9" y="2" width="6" height="13" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2m-7 9v3m-3 0h6"/>',
        stop: '<rect x="5" y="5" width="14" height="14" rx="2"/>',
        play: '<path d="m7 4 14 8-14 8Z" fill="currentColor"/>'
    };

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

    function ensureQuizResultsShape() {
        State.quizResults = State.quizResults || { correctOnFirstTry: 0, incorrect: [], wordAttempts: {} };
        State.quizResults.wordAttempts = State.quizResults.wordAttempts || {};
        State.quizResults.incorrect = Array.isArray(State.quizResults.incorrect) ? State.quizResults.incorrect : [];
        State.quizResults.selfCheckRoundAttempts = State.quizResults.selfCheckRoundAttempts || {};
        return State.quizResults;
    }

    function normalizeStarMode(mode) {
        const val = String(mode || '').trim().toLowerCase();
        return (val === 'normal' || val === 'weighted' || val === 'only') ? val : 'normal';
    }

    function getStarredLookup() {
        const prefs = root.llToolsStudyPrefs || {};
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

    function getEffectiveStarMode() {
        if (State && State.starModeOverride) {
            return normalizeStarMode(State.starModeOverride);
        }
        const prefs = root.llToolsStudyPrefs || {};
        const data = root.llToolsFlashcardsData || {};
        return normalizeStarMode(
            prefs.starMode ||
            prefs.star_mode ||
            data.starMode ||
            data.star_mode ||
            'normal'
        );
    }

    function getCategoryDisplayLabel(categoryName) {
        const fallback = String(categoryName || '').trim();
        const util = (root.LLFlashcards && root.LLFlashcards.Util) || {};
        if (util && typeof util.getCategoryDisplayLabel === 'function') {
            const resolved = util.getCategoryDisplayLabel(categoryName, fallback);
            if (resolved) {
                return resolved;
            }
        }
        return fallback;
    }

    function normalizeWordId(value) {
        const id = parseInt(value, 10);
        return id > 0 ? id : 0;
    }

    function getAnsweredWordLookup() {
        const results = ensureQuizResultsShape();
        const attempts = results.wordAttempts || {};
        const lookup = {};

        Object.keys(attempts).forEach(function (key) {
            const wordId = normalizeWordId(key);
            const stats = attempts[key] || {};
            if (wordId && (parseInt(stats.seen, 10) || 0) > 0) {
                lookup[wordId] = true;
            }
        });

        return lookup;
    }

    function getAnsweredWordCount() {
        return Object.keys(getAnsweredWordLookup()).length;
    }

    function getLogicalSessionTotal() {
        const data = root.llToolsFlashcardsData || {};
        return Math.max(
            0,
            parseInt(data.logicalSessionTotal || data.logical_session_total, 10) || 0
        );
    }

    function getSelfCheckImageIdentity(word) {
        if (SelfCheckShared && typeof SelfCheckShared.getWordImageIdentity === 'function') {
            return SelfCheckShared.getWordImageIdentity(word);
        }
        const conflicts = root.LLToolsOptionConflicts || null;
        if (conflicts && typeof conflicts.getWordImageIdentity === 'function') {
            return conflicts.getWordImageIdentity(word);
        }
        return '';
    }

    function isPromptEligibleWord(word) {
        if (!word || typeof word !== 'object') {
            return false;
        }
        if (Util && typeof Util.isPromptCard === 'function' && Util.isPromptCard(word)) {
            return false;
        }
        const selectionApi = root.LLFlashcards && root.LLFlashcards.Selection;
        if (selectionApi && typeof selectionApi.isWordBlockedFromPromptRounds === 'function') {
            return !selectionApi.isWordBlockedFromPromptRounds(word);
        }
        return true;
    }

    function sortSelfCheckRoundWords(words) {
        return (Array.isArray(words) ? words.slice() : []).sort(function (left, right) {
            const leftText = getWordText(left);
            const rightText = getWordText(right);
            if (leftText && rightText) {
                const textCompare = leftText.localeCompare(rightText, undefined, { sensitivity: 'base' });
                if (textCompare !== 0) {
                    return textCompare;
                }
            } else if (leftText || rightText) {
                return leftText ? -1 : 1;
            }

            return normalizeWordId(left && left.id) - normalizeWordId(right && right.id);
        });
    }

    function getEligibleSelfCheckWordsForCategory(categoryName) {
        const name = String(categoryName || '').trim();
        const categoryWords = (State.wordsByCategory && Array.isArray(State.wordsByCategory[name]))
            ? State.wordsByCategory[name]
            : ((State.currentCategoryName === name && Array.isArray(State.currentCategory)) ? State.currentCategory : []);

        return categoryWords.filter(isPromptEligibleWord);
    }

    function buildSelfCheckGroupKey(word, categoryName) {
        const categoryKey = String(categoryName || '').trim();
        const imageIdentity = getSelfCheckImageIdentity(word);
        if (imageIdentity) {
            return categoryKey + '::image::' + imageIdentity;
        }

        const wordId = normalizeWordId(word && word.id);
        return categoryKey + '::word::' + String(wordId || getWordText(word) || 'unknown');
    }

    function collectSelfCheckRoundGroups() {
        const sourceNames = (Array.isArray(State.initialCategoryNames) && State.initialCategoryNames.length)
            ? State.initialCategoryNames
            : (Array.isArray(State.categoryNames) ? State.categoryNames : []);
        const categoryNames = Array.from(new Set(sourceNames.filter(Boolean)));
        const claimedWordIds = {};
        const groups = [];

        categoryNames.forEach(function (categoryName) {
            const categoryGroups = {};
            getEligibleSelfCheckWordsForCategory(categoryName).forEach(function (word) {
                const wordId = normalizeWordId(word && word.id);
                if (!wordId || claimedWordIds[wordId]) {
                    return;
                }

                const groupKey = buildSelfCheckGroupKey(word, categoryName);
                if (!categoryGroups[groupKey]) {
                    categoryGroups[groupKey] = {
                        key: groupKey,
                        categoryName: categoryName,
                        words: []
                    };
                }
                categoryGroups[groupKey].words.push(word);
                claimedWordIds[wordId] = true;
            });

            Object.keys(categoryGroups).forEach(function (groupKey) {
                const group = categoryGroups[groupKey];
                group.words = sortSelfCheckRoundWords(group.words);
                group.promptWord = group.words[0] || null;
                groups.push(group);
            });
        });

        return groups;
    }

    function buildSelfCheckRound(targetWord, categoryName) {
        const roundCategory = String(categoryName || (targetWord && targetWord.__categoryName) || State.currentCategoryName || '').trim();
        const targetId = normalizeWordId(targetWord && targetWord.id);
        const imageIdentity = getSelfCheckImageIdentity(targetWord);
        const answeredWordIds = getAnsweredWordLookup();
        const seenWordIds = {};
        let roundWords = getEligibleSelfCheckWordsForCategory(roundCategory).filter(function (word) {
            const wordId = normalizeWordId(word && word.id);
            if (!wordId || seenWordIds[wordId] || answeredWordIds[wordId]) {
                return false;
            }
            seenWordIds[wordId] = true;

            if (imageIdentity) {
                return getSelfCheckImageIdentity(word) === imageIdentity;
            }

            return wordId === targetId;
        });

        if (!roundWords.length && targetWord && targetId && !answeredWordIds[targetId]) {
            roundWords = [targetWord];
        }

        roundWords = sortSelfCheckRoundWords(roundWords);
        roundWords.forEach(function (word) {
            try { word.__categoryName = roundCategory; } catch (_) { /* no-op */ }
        });

        return {
            key: buildSelfCheckGroupKey(targetWord || roundWords[0], roundCategory),
            categoryName: roundCategory,
            promptWord: targetWord || roundWords[0] || null,
            words: roundWords,
            isGrouped: roundWords.length > 1
        };
    }

    function markSelfCheckRoundWordsPlayed(roundWords) {
        State.starPlayCounts = State.starPlayCounts || {};
        State.usedWordIDs = Array.isArray(State.usedWordIDs) ? State.usedWordIDs : [];

        (Array.isArray(roundWords) ? roundWords : []).forEach(function (word) {
            const wordId = normalizeWordId(word && word.id);
            if (!wordId) {
                return;
            }
            State.starPlayCounts[wordId] = Math.max(1, parseInt(State.starPlayCounts[wordId], 10) || 0);
            if (State.usedWordIDs.indexOf(wordId) === -1) {
                State.usedWordIDs.push(wordId);
            }
        });
    }

    function getEstimatedRoundTotal() {
        return collectSelfCheckRoundGroups().length;
    }

    function getAnsweredRoundCount() {
        const results = ensureQuizResultsShape();
        const rounds = results.selfCheckRoundAttempts || {};
        let count = 0;

        Object.keys(rounds).forEach(function (key) {
            const info = rounds[key] || {};
            const seen = parseInt(info.seen, 10) || 0;
            if (seen > 0) {
                count += 1;
            }
        });

        if (count > 0) {
            return count;
        }

        const attempts = results.wordAttempts || {};
        let fallbackCount = 0;
        Object.keys(attempts).forEach(function (key) {
            const info = attempts[key] || {};
            const seen = parseInt(info.seen, 10) || 0;
            fallbackCount += Math.max(0, seen);
        });
        return fallbackCount;
    }

    function buildRoundMeta(categoryName, roundWords) {
        const msgs = root.llToolsFlashcardsMessages || {};
        const logicalTotal = getLogicalSessionTotal();
        let total = getEstimatedRoundTotal();
        let answered = getAnsweredRoundCount();
        let current = total > 0 ? Math.min(total, answered + 1) : 0;

        if (logicalTotal > 0) {
            const answeredWordIds = getAnsweredWordLookup();
            const pendingWordIds = {};
            (Array.isArray(roundWords) ? roundWords : []).forEach(function (word) {
                const wordId = normalizeWordId(word && word.id);
                if (wordId && !answeredWordIds[wordId]) {
                    pendingWordIds[wordId] = true;
                }
            });
            total = logicalTotal;
            answered = getAnsweredWordCount();
            current = Math.min(total, answered + Math.max(1, Object.keys(pendingWordIds).length));
        }

        return {
            title: msgs.selfCheckTitle || 'Self check',
            categoryLabel: getCategoryDisplayLabel(categoryName),
            progressText: (total > 0) ? (String(current) + ' / ' + String(total)) : '',
            progressCurrent: current,
            progressTotal: total
        };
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
            if (seen <= 0) { return; }
            if (!hadWrong && clean === seen) {
                correctCount += 1;
            } else {
                const numId = parseInt(key, 10);
                incorrectSet.add(Number.isNaN(numId) ? key : numId);
            }
        });

        results.correctOnFirstTry = correctCount;
        results.incorrect = Array.from(incorrectSet);
    }

    function recordSelfCheckResult(wordId, confidence, bucket) {
        const idNum = normalizeWordId(wordId);
        if (!idNum) { return; }
        const key = String(idNum);
        const results = ensureQuizResultsShape();
        const stats = results.wordAttempts[key] || { seen: 0, clean: 0, hadWrong: false };
        if ((parseInt(stats.seen, 10) || 0) > 0) {
            return;
        }
        const confidenceKey = String(confidence || '').toLowerCase();
        const bucketKey = String(bucket || '').toLowerCase();

        let knowsWord = false;
        let hadWrongBefore = true;
        if (bucketKey === 'right') {
            knowsWord = true;
            hadWrongBefore = false;
        } else if (bucketKey === 'close') {
            knowsWord = true;
            hadWrongBefore = true;
        } else if (bucketKey === 'idk') {
            knowsWord = false;
            hadWrongBefore = true;
        } else if (confidenceKey === 'idk') {
            knowsWord = false;
            hadWrongBefore = true;
        }

        stats.seen += 1;
        if (knowsWord) {
            stats.clean += 1;
        }
        if (hadWrongBefore) {
            stats.hadWrong = true;
        }
        results.wordAttempts[key] = stats;
        recomputeQuizResultTotals();
    }

    function recordSelfCheckRoundAttempt(groupKey) {
        const key = String(groupKey || '').trim();
        if (!key) {
            return;
        }
        const results = ensureQuizResultsShape();
        const rounds = results.selfCheckRoundAttempts || {};
        const stats = rounds[key] || { seen: 0 };
        stats.seen += 1;
        rounds[key] = stats;
        results.selfCheckRoundAttempts = rounds;
    }

    function getWordText(word) {
        if (SelfCheckShared && typeof SelfCheckShared.getWordText === 'function') {
            return SelfCheckShared.getWordText(word);
        }
        if (!word) { return ''; }
        const label = (typeof word.label === 'string') ? word.label.trim() : '';
        if (label) { return label; }
        const title = (typeof word.title === 'string') ? word.title.trim() : '';
        if (title) { return title; }
        return '';
    }

    function isTextMode(mode) {
        if (SelfCheckShared && typeof SelfCheckShared.isTextOptionType === 'function') {
            return SelfCheckShared.isTextOptionType(mode);
        }
        return mode === 'text' || mode === 'text_title' || mode === 'text_translation' || mode === 'text_audio';
    }

    function isAudioMode(mode) {
        if (SelfCheckShared && typeof SelfCheckShared.isAudioOptionType === 'function') {
            return SelfCheckShared.isAudioOptionType(mode);
        }
        return mode === 'audio' || mode === 'text_audio';
    }

    function getAudioUrl(word) {
        if (SelfCheckShared && typeof SelfCheckShared.getWordAudioUrl === 'function') {
            return SelfCheckShared.getWordAudioUrl(word);
        }
        if (!word) { return ''; }
        if (word.audio) { return String(word.audio); }
        const files = Array.isArray(word.audio_files) ? word.audio_files : [];
        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            if (file && file.url) {
                return String(file.url);
            }
        }
        return '';
    }

    function getIsolationAudioUrl(word) {
        if (SelfCheckShared && typeof SelfCheckShared.getIsolationAudioUrl === 'function') {
            return SelfCheckShared.getIsolationAudioUrl(word, { fallbackToAnyAudio: false });
        }
        return '';
    }

    function getSelfCheckRenderOptions(msgs, ctx, onManualPlayback) {
        const messages = msgs || {};
        return {
            emptyLabel: messages.noContentAvailable || messages.noWordsFound || '',
            playAudioLabel: messages.selfCheckPlayAudio || 'Play audio',
            playAudioType: messages.playAudioType || 'Play %s recording',
            recordingIsolation: messages.recordingIsolation || 'Isolation',
            recordingIntroduction: messages.recordingIntroduction || 'Introduction',
            recordingsLabel: messages.recordingsLabel || 'Recordings',
            onPlayAudio: function (audioUrl, buttonEl) {
                onManualPlayback();
                playAudioUrl(audioUrl, ctx, buttonEl);
            }
        };
    }

    function stopPromptAudio() {
        if (cancelPromptAudio) {
            const cancel = cancelPromptAudio;
            cancelPromptAudio = null;
            cancel();
        }
        if (currentPromptAudio) {
            try {
                currentPromptAudio.pause();
                currentPromptAudio.currentTime = 0;
            } catch (_) { /* no-op */ }
        }
        if (currentPromptAudioButton && $) {
            $(currentPromptAudioButton).removeClass('is-playing');
        }
        currentPromptAudio = null;
        currentPromptAudioButton = null;
    }

    function playAudioUrl(audioUrl, ctx, buttonEl) {
        if (!audioUrl) { return; }

        if (currentPromptAudio && buttonEl && currentPromptAudioButton === buttonEl && !currentPromptAudio.paused) {
            stopPromptAudio();
            return;
        }
        stopPromptAudio();

        try {
            if (ctx.FlashcardAudio && typeof ctx.FlashcardAudio.pauseAllAudio === 'function') {
                ctx.FlashcardAudio.pauseAllAudio();
            }
        } catch (_) { /* no-op */ }

        const promptAudio = new Audio(audioUrl);
        currentPromptAudio = promptAudio;
        currentPromptAudioButton = buttonEl || null;

        if (buttonEl && $) {
            $(buttonEl).addClass('is-playing');
        }
        promptAudio.addEventListener('play', function () {
            if (currentPromptAudio !== promptAudio) { return; }
            if (currentPromptAudioButton && $) {
                $(currentPromptAudioButton).addClass('is-playing');
            }
        });
        promptAudio.addEventListener('pause', function () {
            if (currentPromptAudio !== promptAudio) { return; }
            if (currentPromptAudioButton && $) {
                $(currentPromptAudioButton).removeClass('is-playing');
            }
        });
        promptAudio.addEventListener('ended', function () {
            if (currentPromptAudio !== promptAudio) { return; }
            stopPromptAudio();
        });
        promptAudio.addEventListener('error', function () {
            if (currentPromptAudio !== promptAudio) { return; }
            stopPromptAudio();
        });

        promptAudio.play().catch(function () {
            if (currentPromptAudio === promptAudio) { stopPromptAudio(); }
        });
    }

    function playRoundAudio(audioUrl, ctx, buttonEl) {
        if (!audioUrl) {
            return Promise.resolve(false);
        }
        stopPromptAudio();
        try {
            if (ctx && ctx.FlashcardAudio && typeof ctx.FlashcardAudio.pauseAllAudio === 'function') {
                ctx.FlashcardAudio.pauseAllAudio();
            }
        } catch (_) { /* no-op */ }

        return new Promise(function (resolve) {
            let done = false;
            const promptAudio = new Audio(audioUrl);
            currentPromptAudio = promptAudio;
            currentPromptAudioButton = buttonEl || null;
            if (buttonEl) { $(buttonEl).addClass('is-playing'); }
            const timeoutId = setTimeout(function () {
                finish(true);
            }, SELF_CHECK_AUDIO_TIMEOUT_MS);

            const finish = function (played) {
                if (done) { return; }
                done = true;
                clearTimeout(timeoutId);
                promptAudio.removeEventListener('ended', onEnded);
                promptAudio.removeEventListener('error', onError);
                if (buttonEl) { $(buttonEl).removeClass('is-playing'); }
                try {
                    if (!promptAudio.paused) {
                        promptAudio.pause();
                    }
                } catch (_) { /* no-op */ }
                if (currentPromptAudio === promptAudio) {
                    currentPromptAudio = null;
                    currentPromptAudioButton = null;
                }
                if (cancelPromptAudio === onError) { cancelPromptAudio = null; }
                resolve(!!played);
            };

            const onEnded = function () { finish(true); };
            const onError = function () { finish(false); };
            cancelPromptAudio = onError;
            promptAudio.addEventListener('ended', onEnded);
            promptAudio.addEventListener('error', onError);
            if (promptAudio.play) {
                promptAudio.play().catch(function () {
                    finish(false);
                });
            } else {
                finish(false);
            }
        });
    }

    async function playReviewSequence(words, ctx, stillPlaying, attemptUrl, attemptButton) {
        const queue = new Set(words.map(getIsolationAudioUrl).filter(Boolean));
        if (attemptUrl && stillPlaying()) {
            await playRoundAudio(attemptUrl, ctx, attemptButton);
        }
        let playedAny = false;
        for (const url of queue) {
            if (!stillPlaying()) { break; }
            playedAny = await playRoundAudio(url, ctx) || playedAny;
        }
        return playedAny;
    }

    function warmupSpeechRecognition() {
        Promise.resolve().then(() => root.LLToolsSelfCheckSpeech?.warmup?.()).catch(() => {});
    }

    function releaseMicrophone(stream) {
        stream.getTracks().forEach((track) => track.stop());
    }

    function createRecording(stream, onComplete) {
        const recorder = new root.MediaRecorder(stream);
        const chunks = [];
        let active = true;
        let timeout;

        function release() {
            active = false;
            clearTimeout(timeout);
            recorder.ondataavailable = recorder.onstop = recorder.onerror = null;
            releaseMicrophone(stream);
        }

        function finish() {
            if (!active || recorder.state === 'inactive') { return; }
            try {
                recorder.stop();
            } catch (_) {
                release();
                onComplete(null);
            }
        }

        recorder.ondataavailable = function (event) {
            if (event.data && event.data.size) { chunks.push(event.data); }
        };
        recorder.onstop = function () {
            const blob = chunks.length ? new Blob(chunks, { type: recorder.mimeType || chunks[0].type }) : null;
            release();
            onComplete(blob);
        };
        recorder.onerror = function () {
            release();
            onComplete(null);
        };
        recorder.start();
        timeout = setTimeout(finish, SELF_CHECK_RECORDING_LIMIT_MS);
        return {
            finish: finish,
            discard: function () {
                release();
                if (recorder.state !== 'inactive') {
                    try { recorder.stop(); } catch (_) { /* The tracks have already stopped. */ }
                }
            }
        };
    }

    function stopActiveRound() {
        roundGeneration += 1;
        if (disposeActiveRound) {
            disposeActiveRound();
            disposeActiveRound = null;
        }
        stopPromptAudio();
    }

    function appendDisplayContentFallback($host, displayMode, word, ctx) {
        if (!$host || !$host.length || !word) { return; }
        $host.empty();
        const mode = String(displayMode || '');
        const text = getWordText(word);
        const audioUrl = getAudioUrl(word);
        const util = root.LLFlashcards && root.LLFlashcards.Util ? root.LLFlashcards.Util : null;
        const showImage = mode === 'image' || mode === 'image_text_translation';
        const imageCaption = (util && typeof util.getImageOptionCaption === 'function')
            ? String(util.getImageOptionCaption(word, mode) || '').trim()
            : ((mode === 'image_text_translation') ? String((word && word.translation) || '').trim() : '');
        const $inner = $('<div>', { class: 'll-study-check-prompt-inner' });

        let hasContent = false;
        const cardsApi = root.LLFlashcards && root.LLFlashcards.Cards ? root.LLFlashcards.Cards : null;
        if (showImage && word.image) {
            const $imgWrap = $('<div>', { class: 'll-study-check-image' });
            $('<img>', {
                src: word.image,
                alt: text || '',
                draggable: false
            }).appendTo($imgWrap);
            $inner.append($imgWrap);
            hasContent = true;

            if (imageCaption) {
                const $caption = $('<div>', { class: 'll-study-check-text ll-study-check-image-caption', text: imageCaption, dir: 'auto' });
                if (cardsApi && typeof cardsApi.applyAnswerOptionTextStyle === 'function') {
                    cardsApi.applyAnswerOptionTextStyle($caption, imageCaption);
                }
                $inner.append($caption);
            }
        }

        if (isTextMode(mode) && text) {
            const $text = $('<div>', { class: 'll-study-check-text', text: text });
            if (cardsApi && typeof cardsApi.applyAnswerOptionTextStyle === 'function') {
                cardsApi.applyAnswerOptionTextStyle($text, text);
            }
            $text.appendTo($inner);
            hasContent = true;
        }

        if (isAudioMode(mode) && audioUrl) {
            const label = (root.llToolsFlashcardsMessages && root.llToolsFlashcardsMessages.selfCheckPlayAudio) || 'Play audio';
            const $audioBtn = $('<button>', {
                type: 'button',
                class: 'll-study-check-audio-btn',
                text: label
            });
            $audioBtn.on('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                playAudioUrl(audioUrl, ctx);
            });
            $inner.append($audioBtn);
            hasContent = true;
        }

        if (!hasContent && text) {
            const $text = $('<div>', { class: 'll-study-check-text', text: text });
            if (cardsApi && typeof cardsApi.applyAnswerOptionTextStyle === 'function') {
                cardsApi.applyAnswerOptionTextStyle($text, text);
            }
            $text.appendTo($inner);
            hasContent = true;
        }

        if (!hasContent) {
            const fallbackMessages = root.llToolsFlashcardsMessages || {};
            const fallback = fallbackMessages.noContentAvailable || fallbackMessages.noWordsFound || '';
            $('<div>', { class: 'll-study-check-empty', text: fallback }).appendTo($inner);
        }

        $host.append($inner);
    }

    function appendDisplayContent($host, displayMode, word, ctx) {
        if (!$host || !$host.length || !word) { return; }
        if (SelfCheckShared && typeof SelfCheckShared.renderPromptDisplay === 'function') {
            const msgs = root.llToolsFlashcardsMessages || {};
            SelfCheckShared.renderPromptDisplay($host, displayMode, word, {
                emptyLabel: msgs.noContentAvailable || msgs.noWordsFound || '',
                playAudioLabel: msgs.selfCheckPlayAudio || 'Play audio',
                onPlayAudio: function (audioUrl, buttonEl) {
                    playAudioUrl(audioUrl, ctx, buttonEl);
                }
            });
            return;
        }
        appendDisplayContentFallback($host, displayMode, word, ctx);
    }

    function buildActionIcon(choiceValue) {
        const key = String(choiceValue || '').toLowerCase();
        const isCross = (key === 'idk' || key === 'wrong');
        const isCheck = key === 'right';
        const speechGlyph = Object.hasOwn(SELF_CHECK_SPEECH_GLYPHS, key) && SELF_CHECK_SPEECH_GLYPHS[key];
        const isClose = (key === 'close');
        if (!isCross && !isCheck && !speechGlyph && !isClose) { return null; }

        const $icon = $('<span>', { class: 'll-study-check-icon', 'aria-hidden': 'true' });
        if (isCross) {
            $icon.append($(`
                <svg width="64" height="64" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg">
                    <line x1="16" y1="16" x2="48" y2="48" stroke="currentColor" stroke-width="6" stroke-linecap="round"></line>
                    <line x1="48" y1="16" x2="16" y2="48" stroke="currentColor" stroke-width="6" stroke-linecap="round"></line>
                </svg>
            `));
            return $icon;
        }

        if (speechGlyph) {
            $icon.append($('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg">' + speechGlyph + '</svg>'));
            return $icon;
        }

        if (isClose) {
            $icon.append($(`
                <svg width="64" height="64" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="32" cy="32" r="24" fill="none" stroke="currentColor" stroke-width="6"></circle>
                    <path fill="currentColor" fill-rule="evenodd" d="M32 8 A24 24 0 1 1 31.999 8 Z M32 32 L32 8 A24 24 0 0 0 8 32 Z"></path>
                </svg>
            `));
            return $icon;
        }

        $icon.append($(`
            <svg width="64" height="64" viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg">
                <polyline points="14,34 28,46 50,18" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"></polyline>
            </svg>
        `));
        return $icon;
    }

    function setActionsDisabled($actions, disabled) {
        if (!$actions || !$actions.length) { return; }
        $actions.find('button').prop('disabled', !!disabled).toggleClass('disabled', !!disabled);
    }

    function renderPromptAndAnswerDisplays($front, $back, roundData, ctx, msgs, onManualPlayback) {
        if (!$front || !$front.length || !$back || !$back.length) {
            return;
        }
        const promptWord = roundData && roundData.promptWord ? roundData.promptWord : roundData;
        const roundWords = (roundData && Array.isArray(roundData.words) && roundData.words.length)
            ? roundData.words
            : (promptWord ? [promptWord] : []);
        const renderOptions = getSelfCheckRenderOptions(msgs, ctx, onManualPlayback);

        if (SelfCheckShared && typeof SelfCheckShared.renderSelfCheckPromptDisplay === 'function' && typeof SelfCheckShared.renderSelfCheckAnswerDisplay === 'function') {
            SelfCheckShared.renderSelfCheckPromptDisplay($front, promptWord, Object.assign({}, renderOptions, {
                displayType: 'image',
                answerCount: roundWords.length,
                messages: renderOptions
            }));
            SelfCheckShared.renderSelfCheckAnswerDisplay($back, promptWord, Object.assign({}, renderOptions, {
                displayType: 'image',
                answerWords: roundWords,
                recordingTypes: ['isolation', 'introduction'],
                isolationFallbackToAnyAudio: false,
                introductionFallbackToAnyAudio: false,
                messages: renderOptions
            }));
            return;
        }

        appendDisplayContent($front, 'image', promptWord, ctx);
        appendDisplayContent($back, 'image', promptWord, ctx);
    }

    function buildRound(roundData, ctx, meta) {
        const msgs = root.llToolsFlashcardsMessages || {};
        const $flashcard = (ctx && ctx.flashcardContainer && ctx.flashcardContainer.length)
            ? ctx.flashcardContainer
            : $('#ll-tools-flashcard');
        const promptWord = roundData && roundData.promptWord ? roundData.promptWord : null;
        const roundWords = (roundData && Array.isArray(roundData.words) && roundData.words.length)
            ? roundData.words.slice()
            : (promptWord ? [promptWord] : []);
        const roundKey = String((roundData && roundData.key) || '');
        const roundCategoryName = String((roundData && roundData.categoryName) || State.currentCategoryName || '');
        const uniqueRoundWords = [];
        const roundWordIds = {};

        roundWords.forEach(function (word) {
            const wordId = normalizeWordId(word && word.id);
            if (!wordId || roundWordIds[wordId]) {
                return;
            }
            roundWordIds[wordId] = true;
            uniqueRoundWords.push(word);
        });

        if (!$flashcard || !$flashcard.length || !promptWord) { return; }
        stopPromptAudio();
        $flashcard.empty();

        const roundMeta = meta || {};
        const $shell = $('<div>', { class: 'll-study-check-card ll-study-check-card--flashcard' });
        const $header = $('<div>', { class: 'll-study-check-header' });
        const $headerTitleWrap = $('<div>');
        const $headerMeta = $('<div>', { class: 'll-study-check-meta' });
        const $round = $('<div>', { class: 'll-study-check-round' });
        const $card = $('<div>', { class: 'll-study-check-flip-card' });
        const $inner = $('<div>', { class: 'll-study-check-card-inner' });
        const $front = $('<div>', { class: 'll-study-check-prompt ll-study-check-face ll-study-check-face--front' });
        const $back = $('<div>', { class: 'll-study-check-prompt ll-study-check-face ll-study-check-face--back' });
        const $actions = $('<div>', { class: 'll-study-check-actions', tabindex: -1 });
        const $speechTools = $('<div>', { class: 'll-study-check-speech-tools' });
        const $speechStatus = $('<span>', { class: 'll-study-check-speech-status', role: 'status' }).appendTo($speechTools);

        $('<span>', {
            class: 'll-study-check-title',
            text: roundMeta.title || (msgs.selfCheckTitle || 'Self check')
        }).appendTo($headerTitleWrap);
        if (roundMeta.categoryLabel) {
            $('<span>', {
                class: 'll-study-check-category',
                text: roundMeta.categoryLabel
            }).appendTo($headerTitleWrap);
        }
        if (roundMeta.progressText) {
            $('<span>', {
                class: 'll-study-check-progress',
                text: roundMeta.progressText
            }).appendTo($headerMeta);
        }
        $header.append($headerTitleWrap, $headerMeta);

        let answered = false;
        let phase = 'recall';
        let recording = null;
        let attemptUrl = '';
        let advanceTimer;
        let scoreTimer;
        let scoreController;
        let actionToken = 0;
        let comparisonInterrupted = false;
        const canRecord = !!(root.navigator.mediaDevices?.getUserMedia && root.MediaRecorder
            && root.URL?.createObjectURL);

        // Keep the native recordings with the answers and let manual replay take over from autoplay.
        renderPromptAndAnswerDisplays($front, $back, roundData, ctx, msgs, () => { comparisonInterrupted = true; });

        const clearAdvanceTimer = function () {
            if (advanceTimer) {
                clearTimeout(advanceTimer);
                advanceTimer = null;
            }
        };
        const bumpActionToken = function () {
            actionToken += 1;
            return actionToken;
        };
        const isActionTokenCurrent = function (token) {
            return !answered && token === actionToken;
        };
        const setFlipped = function (isFlipped) {
            $card.toggleClass('is-flipped', !!isFlipped);
            $front.attr('aria-hidden', String(isFlipped)).prop('inert', isFlipped);
            $back.attr('aria-hidden', String(!isFlipped)).prop('inert', !isFlipped);
        };

        function resetSpeechTools() {
            $speechStatus.text('');
            $speechTools.find('button').remove();
        }

        function disposeCapture() {
            if (recording) { recording.discard(); }
            recording = null;
        }

        function disposeRound() {
            bumpActionToken();
            clearAdvanceTimer();
            disposeCapture();
            clearTimeout(scoreTimer);
            scoreController?.abort();
            if (attemptUrl) { root.URL.revokeObjectURL(attemptUrl); }
            attemptUrl = '';
            root.document.removeEventListener('visibilitychange', handleVisibilityChange);
        }

        function makeActionButton(opt, onSelect) {
            const label = msgs[opt.labelKey] || opt.fallback;
            const $btn = $('<button>', {
                type: 'button',
                class: 'll-study-btn ll-study-check-btn ' + opt.className,
                'data-ll-check-choice': opt.value
            });
            const $icon = buildActionIcon(opt.value);
            if ($icon) { $btn.append($icon); }
            $btn.append($('<span>', { class: 'll-study-check-btn-text', text: label }));
            return $btn.on('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                onSelect();
            });
        }

        const renderActions = function (options, onSelect) {
            $actions.empty();
            (Array.isArray(options) ? options : []).forEach(function (opt) {
                const $btn = makeActionButton(opt, function () {
                    onSelect(opt.value);
                });
                $btn.appendTo($actions);
            });
        };

        const finalizeRound = function (confidence, result) {
            if (answered) { return; }
            answered = true;
            stopActiveRound();

            const confidenceKey = String(confidence || '').toLowerCase();
            const resultKey = String(result || '').toLowerCase();
            let bucket = 'wrong';
            let isCorrect = false;
            let hadWrongBefore = true;

            if (confidenceKey === 'idk') {
                bucket = 'idk';
                isCorrect = false;
                hadWrongBefore = true;
            } else if (resultKey === 'right') {
                bucket = 'right';
                isCorrect = true;
                hadWrongBefore = false;
            } else if (resultKey === 'close') {
                bucket = 'close';
                isCorrect = true;
                hadWrongBefore = true;
            } else {
                bucket = 'wrong';
                isCorrect = false;
                hadWrongBefore = true;
            }

            try {
                const tracker = getProgressTracker();
                uniqueRoundWords.forEach(function (word) {
                    const wordId = normalizeWordId(word && word.id);
                    if (!wordId) {
                        return;
                    }
                    const wordCategoryName = String((word && word.__categoryName) || roundCategoryName || State.currentCategoryName || '');

                    if (tracker && typeof tracker.trackWordExposure === 'function') {
                        tracker.trackWordExposure({
                            mode: 'self-check',
                            wordId: wordId,
                            categoryName: wordCategoryName,
                            wordsetId: resolveWordsetIdForProgress()
                        });
                    }
                    if (tracker && typeof tracker.trackWordOutcome === 'function') {
                        tracker.trackWordOutcome({
                            mode: 'self-check',
                            wordId: wordId,
                            categoryName: wordCategoryName,
                            wordsetId: resolveWordsetIdForProgress(),
                            isCorrect: isCorrect,
                            hadWrongBefore: hadWrongBefore,
                            payload: {
                                self_check_confidence: confidenceKey,
                                self_check_result: resultKey || bucket,
                                self_check_bucket: bucket,
                                self_check_group_key: roundKey,
                                self_check_group_size: uniqueRoundWords.length,
                                forced_prompt: 'image'
                            }
                        });
                    }
                });
            } catch (_) { /* no-op */ }

            if (roundKey) {
                recordSelfCheckRoundAttempt(roundKey);
            }
            uniqueRoundWords.forEach(function (word) {
                recordSelfCheckResult(word && word.id, confidenceKey, bucket);
            });
            State.isFirstRound = false;
            State.hadWrongAnswerThisTurn = hadWrongBefore;

            try {
                if (ctx.FlashcardAudio && typeof ctx.FlashcardAudio.pauseAllAudio === 'function') {
                    ctx.FlashcardAudio.pauseAllAudio();
                }
            } catch (_) { /* no-op */ }

            if (!State || !State.widgetActive) {
                return;
            }

            if (State.forceTransitionTo) {
                State.forceTransitionTo(STATES.QUIZ_READY, 'Self check next word');
            } else if (State.transitionTo) {
                State.transitionTo(STATES.QUIZ_READY, 'Self check next word');
            }
            if (ctx && typeof ctx.startQuizRound === 'function') {
                ctx.startQuizRound();
            }
        };

        function showSpeechFeedback(blob, token) {
            const speech = root.LLToolsSelfCheckSpeech;
            if (!blob || uniqueRoundWords.length !== 1 || typeof speech?.score !== 'function') { return; }
            scoreController = new AbortController();
            const signal = scoreController.signal;
            scoreTimer = setTimeout(() => scoreController.abort(), SELF_CHECK_SCORE_LIMIT_MS);
            Promise.resolve().then(() => speech.score(blob, uniqueRoundWords[0], roundCategoryName, { signal })).then((feedback) => {
                if (!isActionTokenCurrent(token) || signal.aborted || !feedback) { return; }
                const parts = [];
                if (feedback.grade === 'right') {
                    parts.push(msgs.selfCheckSpeechMatched || 'Matched');
                    $actions.find('[data-ll-check-choice="right"]')
                        .addClass('ll-study-check-btn--matched')
                        .find('.ll-study-check-btn-text').text(msgs.selfCheckSpeechContinue || 'Continue');
                }
                if (Number.isFinite(feedback.similarity)) {
                    const scoreText = msgs.selfCheckSpeechSimilarity || '%s%% similarity';
                    parts.push(scoreText.replace('%s', Math.round(feedback.similarity)).replace('%%', '%'));
                }
                if (feedback.heard) {
                    parts.push((msgs.selfCheckSpeechHeard || 'Heard: %s').replace('%s', feedback.heard));
                }
                $speechStatus.text(parts.join(' · '));
                scheduleLayoutFitCheck($shell);
            }).catch(() => {
                // Recording playback and self-rating are available if recognition fails.
            }).finally(() => clearTimeout(scoreTimer));
        }

        function openResultPhase(confidence, blob) {
            if (answered || phase === 'result') { return; }
            phase = 'result';
            const token = bumpActionToken();
            disposeCapture();
            resetSpeechTools();

            if (confidence === 'idk') {
                setActionsDisabled($actions, true);
                playReviewSequence(roundWords, ctx, () => isActionTokenCurrent(token) && !root.document.hidden).then(function (played) {
                    if (!isActionTokenCurrent(token)) { return; }
                    advanceTimer = setTimeout(function () {
                        if (isActionTokenCurrent(token)) { finalizeRound('idk', 'idk'); }
                    }, played ? SELF_CHECK_AUTO_ADVANCE_DELAY_MS : SELF_CHECK_AUDIO_FAIL_DELAY_MS);
                });
                return;
            }

            let attemptButton = null;
            const hadActionFocus = $actions[0].contains(root.document.activeElement);
            setFlipped(true);
            renderActions(SELF_CHECK_ACTIONS_RESULT, (choice) => finalizeRound(confidence, choice));
            if (blob) {
                attemptUrl = root.URL.createObjectURL(blob);
                const $play = makeActionButton({
                    value: 'play', labelKey: 'selfCheckPlayAttempt', fallback: 'Play my recording', className: 'll-study-check-btn--play'
                }, () => {
                    comparisonInterrupted = true;
                    playAudioUrl(attemptUrl, ctx, attemptButton);
                }).prependTo($speechTools);
                attemptButton = $play[0];
            }
            if (hadActionFocus) { (attemptButton || $actions[0]).focus({ preventScroll: true }); }
            showSpeechFeedback(blob, token);
            playReviewSequence(roundWords, ctx, () => isActionTokenCurrent(token)
                && !comparisonInterrupted && !root.document.hidden, attemptUrl, attemptButton);
            scheduleLayoutFitCheck($shell);
        }

        function openCapturePhase(microphoneUnavailable) {
            phase = 'recall';
            setFlipped(false);
            resetSpeechTools();
            const actions = [SELF_CHECK_ACTION_DONT_KNOW];
            if (microphoneUnavailable || microphoneUnavailableForSession || !canRecord) {
                $speechStatus.text(msgs.selfCheckRecordingUnavailable || 'Microphone unavailable');
                actions.unshift({
                    value: 'reveal', labelKey: 'selfCheckRevealAnswer', fallback: 'Reveal answer', className: 'll-study-check-btn--record'
                });
            } else {
                actions.unshift({
                    value: 'record', labelKey: 'selfCheckRecord', fallback: 'Say the word', className: 'll-study-check-btn--record'
                });
            }
            renderActions(actions, function (choice) {
                if (choice === 'record') { startCapture(); }
                else { openResultPhase(choice === 'idk' ? 'idk' : 'think'); }
            });
            scheduleLayoutFitCheck($shell);
        }

        function handleVisibilityChange() {
            if (!root.document.hidden) { return; }
            stopPromptAudio();
            if (phase === 'opening' || phase === 'recording') {
                bumpActionToken();
                disposeCapture();
                openCapturePhase(false);
            }
        }

        async function startCapture() {
            phase = 'opening';
            const token = bumpActionToken();
            warmupSpeechRecognition();
            $actions.find('[data-ll-check-choice="record"]').prop('disabled', true);
            $speechStatus.text(msgs.selfCheckMicPending || 'Opening microphone…');
            scheduleLayoutFitCheck($shell);
            let stream = null;
            try {
                stream = await root.navigator.mediaDevices.getUserMedia({ audio: true, video: false });
                if (!isActionTokenCurrent(token)) {
                    releaseMicrophone(stream);
                    return;
                }
                recording = createRecording(stream, function (blob) {
                    if (!isActionTokenCurrent(token)) { return; }
                    recording = null;
                    if (blob) { openResultPhase('think', blob); }
                    else { openCapturePhase(true); }
                });
                phase = 'recording';
                resetSpeechTools();
                renderActions([{
                    value: 'stop', labelKey: 'selfCheckStopRecording', fallback: 'Done speaking', className: 'll-study-check-btn--stop'
                }, SELF_CHECK_ACTION_DONT_KNOW], function (choice) {
                    if (choice === 'idk') { openResultPhase('idk'); }
                    else { recording?.finish(); }
                });
                $actions.find('[data-ll-check-choice="stop"]').trigger('focus');
                scheduleLayoutFitCheck($shell);
            } catch (error) {
                if (stream) { releaseMicrophone(stream); }
                if (!isActionTokenCurrent(token)) { return; }
                microphoneUnavailableForSession = ['NotAllowedError', 'SecurityError', 'NotFoundError'].includes(error?.name);
                openCapturePhase(true);
                $actions.find('[data-ll-check-choice="reveal"]').trigger('focus');
            }
        }

        $card.append($inner.append($front, $back));
        $round.append($card, $speechTools, $actions);
        $shell.append($header, $round);
        $flashcard.append($shell);
        disposeActiveRound = disposeRound;
        root.document.addEventListener('visibilitychange', handleVisibilityChange);
        openCapturePhase(false);
    }

    function syncLayoutFit() {
        const doc = root.document;
        if (!doc) { return; }
        const popup = doc.getElementById('ll-tools-flashcard-quiz-popup');
        const content = doc.getElementById('ll-tools-flashcard-content');
        const actions = popup ? popup.querySelector('.ll-study-check-actions') : null;
        if (!popup || !content || !actions) { return; }
        const contentRect = content.getBoundingClientRect();
        const actionsRect = actions.getBoundingClientRect();
        const needsScroll = actionsRect.bottom > (contentRect.bottom - 6);
        popup.classList.toggle('ll-self-check-needs-scroll', needsScroll);
    }

    function scheduleLayoutFitCheck($scope) {
        const run = function () {
            try { syncLayoutFit(); } catch (_) { /* no-op */ }
        };
        if (typeof root.requestAnimationFrame === 'function') {
            root.requestAnimationFrame(run);
            root.requestAnimationFrame(run);
        } else {
            setTimeout(run, 0);
        }
        setTimeout(run, 120);
        setTimeout(run, 320);
        if ($ && $scope && $scope.length) {
            $scope.find('img').off('.llSelfCheckFit').on('load.llSelfCheckFit error.llSelfCheckFit', run);
        }
    }

    function ensureSelfCheckLayout(ctx) {
        const domApi = (ctx && ctx.Dom) || (root.LLFlashcards && root.LLFlashcards.Dom);
        if (domApi && typeof domApi.setSelfCheckLayout === 'function') {
            try {
                domApi.setSelfCheckLayout(true);
            } catch (_) { /* no-op */ }
        }
        if (!$) { return; }
        $('#ll-tools-flashcard-quiz-popup, #ll-tools-flashcard-content, #ll-tools-flashcard-header').addClass('ll-self-check-active');
        $('#ll-tools-flashcard-quiz-popup').removeClass('ll-self-check-needs-scroll');
        $('#ll-tools-category-stack, #ll-tools-category-display, #ll-tools-repeat-flashcard').hide();
        $('#ll-tools-flashcard, #ll-tools-flashcard-content').removeClass('audio-line-layout audio-line-mode');
    }

    function hasAnyWords() {
        const names = Array.isArray(State.categoryNames) ? State.categoryNames : [];
        for (let i = 0; i < names.length; i++) {
            const list = State.wordsByCategory && State.wordsByCategory[names[i]];
            if (Array.isArray(list) && list.length > 0) {
                return true;
            }
        }
        return false;
    }

    function appendBoundedSelectionChunk(categoryNames) {
        const names = [];
        const seenNames = {};
        (Array.isArray(categoryNames) ? categoryNames : []).forEach(function (value) {
            const name = String(value || '').trim();
            if (!name || seenNames[name]) {
                return;
            }
            seenNames[name] = true;
            names.push(name);
        });
        if (!State.isSelfCheckMode || !names.length) {
            return false;
        }

        State.categoryNames = Array.isArray(State.categoryNames) ? State.categoryNames : [];
        State.initialCategoryNames = Array.isArray(State.initialCategoryNames) ? State.initialCategoryNames : [];
        names.forEach(function (name) {
            if (State.categoryNames.indexOf(name) === -1) {
                State.categoryNames.push(name);
            }
            if (State.initialCategoryNames.indexOf(name) === -1) {
                State.initialCategoryNames.push(name);
            }
        });

        const answeredWordIds = getAnsweredWordLookup();
        return names.some(function (name) {
            return getEligibleSelfCheckWordsForCategory(name).some(function (word) {
                const wordId = normalizeWordId(word && word.id);
                return wordId > 0 && !answeredWordIds[wordId];
            });
        });
    }

    function handleNoTarget(ctx) {
        stopActiveRound();
        if (State.isFirstRound && !hasAnyWords()) {
            if (ctx && typeof ctx.showLoadingError === 'function') {
                ctx.showLoadingError();
            }
            return true;
        }
        if (ctx && typeof ctx.tryContinueLogicalSession === 'function') {
            try {
                if (ctx.tryContinueLogicalSession()) {
                    return true;
                }
            } catch (_) { /* fall through to final results */ }
        }
        if (State.transitionTo) {
            State.transitionTo(STATES.SHOWING_RESULTS, 'Self check complete');
        }
        if (Results && typeof Results.showResults === 'function') {
            Results.showResults();
        }
        return true;
    }

    function initialize() {
        stopActiveRound();
        microphoneUnavailableForSession = false;
        ensureSelfCheckLayout();
        warmupSpeechRecognition();
        // Self-check always runs "all words once" regardless of starred preferences.
        State.starModeOverride = 'normal';
        if (root.llToolsFlashcardsData) {
            root.llToolsFlashcardsData.starModeOverride = 'normal';
        }
        State.isLearningMode = false;
        State.isListeningMode = false;
        State.isGenderMode = false;
        State.isSelfCheckMode = true;
        State.completedCategories = {};
        State.categoryRepetitionQueues = {};
        State.practiceForcedReplays = {};
        return true;
    }

    function onFirstRoundStart() {
        return true;
    }

    function runRound(ctx) {
        stopActiveRound();
        const generation = roundGeneration;
        ensureSelfCheckLayout(ctx);
        if ($) {
            try { $('#ll-tools-prompt').hide().empty(); } catch (_) { /* no-op */ }
            try { $('#ll-tools-flashcard, #ll-tools-flashcard-content').removeClass('audio-line-layout audio-line-mode'); } catch (_) { /* no-op */ }
        }

        const targetWord = Selection.selectTargetWordAndCategory ? Selection.selectTargetWordAndCategory() : null;
        if (!targetWord) {
            handleNoTarget(ctx);
            return;
        }

        const targetCategoryName = (Selection && typeof Selection.getTargetCategoryName === 'function')
            ? Selection.getTargetCategoryName(targetWord)
            : ((targetWord && targetWord.__categoryName) || State.currentCategoryName);
        const categoryNameForRound = targetCategoryName || State.currentCategoryName;
        const roundData = buildSelfCheckRound(targetWord, categoryNameForRound);

        if (categoryNameForRound) {
            if (categoryNameForRound !== State.currentCategoryName) {
                State.currentCategoryName = categoryNameForRound;
                State.currentCategory = (State.wordsByCategory && State.wordsByCategory[categoryNameForRound]) || State.currentCategory;
            }
            if (ctx.Dom && typeof ctx.Dom.updateCategoryNameDisplay === 'function') {
                try { ctx.Dom.updateCategoryNameDisplay(categoryNameForRound); } catch (_) { /* no-op */ }
            }
        }

        markSelfCheckRoundWordsPlayed(roundData.words);

        const categoryConfig = (Selection && typeof Selection.getCategoryConfig === 'function')
            ? Selection.getCategoryConfig(categoryNameForRound)
            : {};
        const optionType = categoryConfig.option_type ||
            (Selection && typeof Selection.getCategoryDisplayMode === 'function'
                ? Selection.getCategoryDisplayMode(categoryNameForRound)
                : (State.currentOptionType || State.DEFAULT_DISPLAY_MODE || 'image'));
        const promptType = categoryConfig.prompt_type || 'audio';

        State.currentOptionType = optionType;
        State.currentPromptType = promptType;

        try {
            const tracker = getProgressTracker();
            if (tracker && typeof tracker.setContext === 'function') {
                tracker.setContext({
                    mode: 'self-check',
                    wordsetId: resolveWordsetIdForProgress()
                });
            }
        } catch (_) { /* no-op */ }

        if (ctx.FlashcardAudio) {
            try {
                if (ctx.Dom && typeof ctx.Dom.disableRepeatButton === 'function') {
                    ctx.Dom.disableRepeatButton();
                    if (ctx.Dom && typeof ctx.Dom.bindRepeatButtonAudio === 'function') {
                        ctx.Dom.bindRepeatButtonAudio(null);
                    }
                }
                if (typeof ctx.FlashcardAudio.setTargetAudioHasPlayed === 'function') {
                    ctx.FlashcardAudio.setTargetAudioHasPlayed(true);
                }
            } catch (_) { /* no-op */ }
        }

        const roundMeta = buildRoundMeta(categoryNameForRound, roundData.words);
        if (ctx.Dom && typeof ctx.Dom.updateSimpleProgress === 'function') {
            try {
                ctx.Dom.updateSimpleProgress(roundMeta.progressCurrent, roundMeta.progressTotal);
            } catch (_) { /* no-op */ }
        }

        const loader = ctx.FlashcardLoader;
        if (!loader || typeof loader.loadResourcesForWord !== 'function') {
            buildRound(roundData, ctx, roundMeta);
            if (ctx.Dom && typeof ctx.Dom.hideLoading === 'function') {
                ctx.Dom.hideLoading();
            }
            if (State.transitionTo) {
                State.transitionTo(STATES.SHOWING_QUESTION, 'Self check question displayed');
            }
            return;
        }

        loader.loadResourcesForWord(targetWord, optionType, categoryNameForRound, categoryConfig).then(function () {
            if (generation !== roundGeneration) { return; }
            buildRound(roundData, ctx, roundMeta);
            if (ctx.Dom && typeof ctx.Dom.hideLoading === 'function') {
                ctx.Dom.hideLoading();
            }
            if (State.transitionTo) {
                State.transitionTo(STATES.SHOWING_QUESTION, 'Self check question displayed');
            }
        }).catch(function (err) {
            if (generation !== roundGeneration) { return; }
            console.error('Self check round failed:', err);
            // Degrade gracefully instead of leaving a spinner-only screen when a
            // specific resource (image/audio) cannot be loaded for the target word.
            buildRound(roundData, ctx, roundMeta);
            if (ctx.Dom && typeof ctx.Dom.hideLoading === 'function') {
                ctx.Dom.hideLoading();
            }
            if (State.forceTransitionTo) {
                State.forceTransitionTo(STATES.SHOWING_QUESTION, 'Self check fallback question displayed');
            } else if (State.transitionTo) {
                State.transitionTo(STATES.SHOWING_QUESTION, 'Self check fallback question displayed');
            }
        });
    }

    root.addEventListener('pagehide', function (event) {
        if (!event.persisted) { stopActiveRound(); }
    });
    root.LLFlashcards.Modes.SelfCheck = {
        initialize: initialize,
        onFirstRoundStart: onFirstRoundStart,
        runRound: runRound,
        stopActiveRound: stopActiveRound,
        handleNoTarget: handleNoTarget,
        appendBoundedSelectionChunk: appendBoundedSelectionChunk
    };
})(window);
