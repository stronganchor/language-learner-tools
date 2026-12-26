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
    let updateRoundVisibility = null;
    let roundGeneration = 0;
    let microphoneStream = null;
    let microphoneRequest = null;
    let microphoneUnavailableForSession = false;
    const SELF_CHECK_AUTO_ADVANCE_DELAY_MS = 3000;
    const SELF_CHECK_AUDIO_TIMEOUT_MS = 10000;
    const SELF_CHECK_CUE_TIMEOUT_MS = 1800;
    const SELF_CHECK_RECORDING_LIMIT_MS = 7000;
    const SELF_CHECK_COUNTDOWN_STEP_MS = 1000;
    const SELF_CHECK_MIC_OPEN_LIMIT_MS = 12000;
    const SELF_CHECK_MIC_RETRY_DELAY_MS = 250;
    const SELF_CHECK_MIC_MUTE_LIMIT_MS = 900;
    const SELF_CHECK_MIC_SAMPLE_MS = 70;
    const SELF_CHECK_QUIET_LEVEL = 0.003;
    const SELF_CHECK_SPEECH_START_LEVEL = 0.025;
    const SELF_CHECK_SPEECH_CONTINUE_LEVEL = 0.018;
    const SELF_CHECK_SPEECH_START_SAMPLES = 3;
    const SELF_CHECK_TRAILING_SILENCE_MS = 1050;
    const SELF_CHECK_RECORDING_BAR_PATTERN = [.44, .75, .92, 1, .87, .69, .51];
    const SELF_CHECK_SCORE_LIMIT_MS = 7000;
    const SELF_CHECK_ACTION_DONT_KNOW = {
        value: 'idk', labelKey: 'selfCheckDontKnow', fallback: "I don't know it", className: 'll-study-check-btn--idk'
    };
    const SELF_CHECK_ACTIONS_RESULT = [
        { value: 'wrong', labelKey: 'selfCheckGotWrong', fallback: 'I got it wrong', className: 'll-study-check-btn--wrong' },
        { value: 'close', labelKey: 'selfCheckGotClose', fallback: 'I got close', className: 'll-study-check-btn--close' },
        { value: 'right', labelKey: 'selfCheckGotRight', fallback: 'I got it right', className: 'll-study-check-btn--right' }
    ];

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
        if (!SelfCheckShared.getReviewedIsolationReference?.(word)) {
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

        if (!roundWords.length && targetId && !answeredWordIds[targetId] && isPromptEligibleWord(targetWord)) {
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

    function updateRoundProgress(ctx) {
        if (!ctx.Dom || typeof ctx.Dom.updateSimpleProgress !== 'function') { return; }
        const logicalTotal = getLogicalSessionTotal();
        ctx.Dom.updateSimpleProgress(
            logicalTotal ? getAnsweredWordCount() : getAnsweredRoundCount(),
            logicalTotal || getEstimatedRoundTotal()
        );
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
        return SelfCheckShared.getReviewedIsolationReference(word)?.url || '';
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

    function playRoundAudio(audioUrl, ctx, buttonEl, timeoutMs = SELF_CHECK_AUDIO_TIMEOUT_MS) {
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
            }, timeoutMs);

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

    async function playReviewSequence(words, ctx, stillPlaying, nativeButtons) {
        const queue = new Set(words.map(getIsolationAudioUrl).filter(Boolean));
        let playedAny = false;
        for (const url of queue) {
            if (!stillPlaying()) { break; }
            playedAny = await playRoundAudio(url, ctx, nativeButtons?.get(url)) || playedAny;
        }
        return playedAny;
    }

    function isPositiveSpeechResult(feedback) {
        return feedback?.grade === 'right' || feedback?.grade === 'close'
            || (Number.isFinite(feedback?.similarity) && Math.round(feedback.similarity) >= 100);
    }

    function warmupSpeechRecognition() {
        Promise.resolve().then(() => root.LLToolsSelfCheckSpeech?.warmup?.()).catch(() => {});
    }

    function releaseMicrophone(stream) {
        stream?.getTracks().forEach((track) => track.stop());
    }

    function hasLiveMicrophone(stream) {
        return stream?.getAudioTracks().some(track => track.readyState === 'live');
    }

    function releaseSessionMicrophone() {
        const stream = microphoneStream;
        microphoneStream = null;
        microphoneRequest = null;
        releaseMicrophone(stream);
    }

    function requestSessionMicrophone() {
        if (hasLiveMicrophone(microphoneStream)) { return Promise.resolve(microphoneStream); }
        if (microphoneRequest) { return microphoneRequest; }
        releaseSessionMicrophone();

        // The browser permission request cannot be canceled. Ignore and stop late streams
        // after that request has been replaced or its quiz has closed.
        const request = root.navigator.mediaDevices.getUserMedia({ audio: true, video: false }).then(stream => {
            if (microphoneRequest !== request || root.document.hidden) {
                releaseMicrophone(stream);
                throw new DOMException('Microphone request is inactive', 'AbortError');
            }
            if (!hasLiveMicrophone(stream)) {
                releaseMicrophone(stream);
                throw new DOMException('No live audio track', 'NotReadableError');
            }
            microphoneStream = stream;
            return stream;
        }).finally(() => {
            if (microphoneRequest === request) { microphoneRequest = null; }
        });
        microphoneRequest = request;
        return request;
    }

    function createRecording(stream, onLevel, onComplete) {
        const recorder = new root.MediaRecorder(stream);
        const tracks = stream.getAudioTracks();
        const chunks = [];
        let active = true;
        let timeout;
        let meterTimer;
        let muteTimer;
        let audioContext;
        let source;
        let peakLevel = null;
        let lastVoiceAt = null;
        let voiceSamples = 0;

        function stopMeter() {
            clearInterval(meterTimer);
            source?.disconnect?.();
            source = null;
            if (audioContext) {
                Promise.resolve(audioContext.close?.()).catch(() => {});
                audioContext = null;
            }
        }

        function release() {
            active = false;
            clearTimeout(timeout);
            clearTimeout(muteTimer);
            stopMeter();
            recorder.ondataavailable = recorder.onstop = recorder.onerror = null;
            tracks.forEach(track => {
                track.removeEventListener?.('ended', watchMicrophone);
                track.removeEventListener?.('mute', watchMicrophone);
                track.removeEventListener?.('unmute', watchMicrophone);
            });
        }

        function discard() {
            release();
            if (recorder.state !== 'inactive') {
                try {
                    recorder.stop();
                } catch (_) {
                    // A failed recorder must not keep reading from the warm stream.
                    if (recorder.state !== 'inactive' && stream === microphoneStream) { releaseSessionMicrophone(); }
                }
            }
        }

        function interrupt() {
            if (!active) { return; }
            discard();
            onComplete(null);
        }

        function microphoneIsMuted() {
            return tracks.every(track => track.muted || track.readyState !== 'live');
        }

        function watchMicrophone() {
            clearTimeout(muteTimer);
            if (!active) { return; }
            if (!hasLiveMicrophone(stream)) {
                interrupt();
            } else if (microphoneIsMuted()) {
                muteTimer = setTimeout(() => {
                    if (microphoneIsMuted()) { interrupt(); }
                }, SELF_CHECK_MIC_MUTE_LIMIT_MS);
            }
        }

        function finish() {
            if (!active || recorder.state === 'inactive') { return; }
            stopMeter();
            try {
                recorder.stop();
            } catch (_) {
                interrupt();
            }
        }

        recorder.ondataavailable = function (event) {
            if (event.data && event.data.size) { chunks.push(event.data); }
        };
        recorder.onstop = function () {
            const blob = chunks.length ? new Blob(chunks, { type: recorder.mimeType || chunks[0].type }) : null;
            const quiet = peakLevel !== null && peakLevel < SELF_CHECK_QUIET_LEVEL;
            const interrupted = !hasLiveMicrophone(stream) || (quiet && microphoneIsMuted());
            release();
            onComplete(interrupted ? null : blob, quiet && !interrupted);
        };
        recorder.onerror = interrupt;
        recorder.start();
        tracks.forEach(track => {
            track.addEventListener?.('ended', watchMicrophone);
            track.addEventListener?.('mute', watchMicrophone);
            track.addEventListener?.('unmute', watchMicrophone);
        });
        timeout = setTimeout(finish, SELF_CHECK_RECORDING_LIMIT_MS);
        try {
            const AudioContext = root.AudioContext || root.webkitAudioContext;
            audioContext = new AudioContext();
            const analyser = audioContext.createAnalyser();
            analyser.fftSize = 1024;
            source = audioContext.createMediaStreamSource(stream);
            source.connect(analyser);
            if (audioContext.state === 'suspended') {
                Promise.resolve(audioContext.resume?.()).catch(() => {});
            }
            const samples = new Uint8Array(analyser.fftSize);
            meterTimer = setInterval(() => {
                if (audioContext.state !== 'running') { return; }
                analyser.getByteTimeDomainData(samples);
                let sumSquares = 0;
                for (const sample of samples) {
                    const normalized = (sample - 128) / 128;
                    sumSquares += normalized * normalized;
                }
                const rms = Math.sqrt(sumSquares / samples.length);
                peakLevel = Math.max(peakLevel ?? 0, rms);
                onLevel(Math.min(1, rms * 12));
                const now = root.performance.now();
                if (lastVoiceAt === null) {
                    // A tap can peak briefly before the learner starts speaking.
                    voiceSamples = rms >= SELF_CHECK_SPEECH_START_LEVEL ? voiceSamples + 1 : 0;
                    if (voiceSamples >= SELF_CHECK_SPEECH_START_SAMPLES) { lastVoiceAt = now; }
                } else if (rms >= SELF_CHECK_SPEECH_CONTINUE_LEVEL) {
                    lastVoiceAt = now;
                } else if (now - lastVoiceAt >= SELF_CHECK_TRAILING_SILENCE_MS) {
                    finish();
                }
            }, SELF_CHECK_MIC_SAMPLE_MS);
        } catch (_) {
            // MediaRecorder can still capture until the time limit without a live audio meter.
            stopMeter();
        }
        // Defer checking the initial track until the caller owns this recorder.
        queueMicrotask(watchMicrophone);
        return { discard };
    }

    function stopActiveRound() {
        roundGeneration += 1;
        updateRoundVisibility = null;
        if (disposeActiveRound) {
            disposeActiveRound();
            disposeActiveRound = null;
        }
        stopPromptAudio();
    }

    function stopSession() {
        stopActiveRound();
        releaseSessionMicrophone();
    }

    function syncMicrophoneVisibility(hidden) {
        updateRoundVisibility?.(hidden);
        if (hidden) { releaseSessionMicrophone(); }
    }

    function appendDisplayContentFallback($host, displayMode, word, ctx, imageCaption) {
        if (!$host || !$host.length || !word) { return; }
        $host.empty();
        const mode = String(displayMode || '');
        const text = getWordText(word);
        const audioUrl = getAudioUrl(word);
        const showImage = mode === 'image' || mode === 'image_text_translation';
        const $inner = $('<div>', { class: 'll-study-check-prompt-inner' });

        let hasContent = false;
        const cardsApi = root.LLFlashcards && root.LLFlashcards.Cards ? root.LLFlashcards.Cards : null;
        if (showImage && word.image) {
            const $imgWrap = $('<div>', { class: 'll-study-check-image' });
            $('<img>', {
                src: word.image,
                alt: imageCaption ? '' : text,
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

    function appendDisplayContent($host, displayMode, word, ctx, imageCaption) {
        if (!$host || !$host.length || !word) { return; }
        if (SelfCheckShared && typeof SelfCheckShared.renderPromptDisplay === 'function') {
            const msgs = root.llToolsFlashcardsMessages || {};
            SelfCheckShared.renderPromptDisplay($host, displayMode, word, {
                imageCaption,
                emptyLabel: msgs.noContentAvailable || msgs.noWordsFound || '',
                playAudioLabel: msgs.selfCheckPlayAudio || 'Play audio',
                onPlayAudio: function (audioUrl, buttonEl) {
                    playAudioUrl(audioUrl, ctx, buttonEl);
                }
            });
            return;
        }
        appendDisplayContentFallback($host, displayMode, word, ctx, imageCaption);
    }

    function buildActionIcon(choiceValue) {
        const key = String(choiceValue || '').toLowerCase();
        const isCross = (key === 'idk' || key === 'wrong');
        const isCheck = key === 'right';
        const isClose = (key === 'close');
        if (!isCross && !isCheck && !isClose) { return null; }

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
        // Choice labels can fall back to the target spelling. Recall only gets actual translations.
        const imageCaption = roundData?.showImageTranslation && promptWord?.image
            ? Array.from(new Set(roundWords.map(word => String(word.translation || '').trim()).filter(Boolean))).join(' · ')
            : '';

        if (typeof SelfCheckShared.renderSelfCheckPromptDisplay === 'function') {
            const options = Object.assign({}, renderOptions, {
                displayType: 'image',
                imageCaption,
                answerCount: roundWords.length,
                messages: renderOptions
            });
            SelfCheckShared.renderSelfCheckPromptDisplay($front, promptWord, options);
            SelfCheckShared.renderSelfCheckPromptDisplay($back, promptWord, options);
            return;
        }

        appendDisplayContent($front, 'image', promptWord, ctx, imageCaption);
        appendDisplayContent($back, 'image', promptWord, ctx, imageCaption);
    }

    function buildRound(roundData, ctx) {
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

        const $shell = $('<div>', { class: 'll-study-check-card ll-study-check-card--flashcard' });
        const $round = $('<div>', { class: 'll-study-check-round' });
        const $card = $('<div>', { class: 'll-study-check-flip-card' });
        const $starSlot = $('<span>', { class: 'll-study-check-star-slot', hidden: true });
        const $inner = $('<div>', { class: 'll-study-check-card-inner' });
        const $front = $('<div>', { class: 'll-study-check-prompt ll-study-check-face ll-study-check-face--front' });
        const $back = $('<div>', { class: 'll-study-check-prompt ll-study-check-face ll-study-check-face--back' });
        const $actions = $('<div>', { class: 'll-study-check-actions', tabindex: -1 });
        const $speechTools = $('<div>', { class: 'll-study-check-speech-tools' });
        const $speechStatus = $('<span>', { class: 'll-study-check-speech-status', role: 'status' }).appendTo($speechTools);
        const $comparison = $('<div>', { class: 'll-study-check-comparison', 'data-ll-self-check-comparison': '', hidden: true });
        const $playbacks = $('<div>', { class: 'll-study-check-playbacks' }).appendTo($comparison);
        const $heard = $('<div>', { class: 'll-study-check-answer-word', 'data-ll-self-check-heard': '', dir: 'auto', 'aria-live': 'polite' });
        const $score = $('<div>', {
            class: 'll-study-check-score',
            'data-ll-self-check-score': '',
            role: 'meter',
            'aria-label': msgs.selfCheckSpeechScore || 'Similarity',
            'aria-valuemin': 0,
            'aria-valuemax': 100,
            hidden: true
        }).appendTo($comparison);
        const $scoreTrack = $('<span>', { class: 'll-study-check-score-track', 'aria-hidden': 'true' }).appendTo($score);
        $('<span>', { class: 'll-study-check-score-fill' }).appendTo($scoreTrack);
        const $scoreValue = $('<span>', { class: 'll-study-check-score-value', 'aria-hidden': 'true' }).appendTo($score);
        const nativeButtons = new Map();
        const $recordingMeter = $('<span>', {
            class: 'll-study-check-recording-meter',
            'aria-hidden': 'true',
            hidden: true
        }).appendTo($speechTools);
        const $recordingBars = $('<span>', { class: 'll-study-check-recording-bars' });
        const recordingBars = SELF_CHECK_RECORDING_BAR_PATTERN.map(() => $('<i>', {
            class: 'll-study-check-recording-bar'
        }).appendTo($recordingBars)[0]);
        $recordingMeter.append(buildActionIcon('record'), $recordingBars);
        const $countdown = $('<span>', {
            class: 'll-study-check-countdown',
            'aria-hidden': 'true',
            hidden: true
        }).appendTo($speechTools);
        const countdownDots = Array.from({
            length: Math.ceil(SELF_CHECK_RECORDING_LIMIT_MS / SELF_CHECK_COUNTDOWN_STEP_MS)
        }, () => $('<span>', { class: 'll-study-check-countdown-dot' }).appendTo($countdown)[0]);

        let answered = false;
        let phase = 'recall';
        let recording = null;
        let attemptUrl = '';
        let advanceTimer;
        let countdownTimer;
        let microphoneTimer;
        let scoreTimer;
        let scoreController;
        let actionToken = 0;
        let comparisonInterrupted = false;
        const canRecord = !!(root.navigator.mediaDevices?.getUserMedia && root.MediaRecorder
            && root.URL?.createObjectURL);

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
            clearTimeout(microphoneTimer);
            if (recording) { recording.discard(); }
            recording = null;
            $recordingMeter.prop('hidden', true).removeAttr('data-ll-self-check-mic');
        }

        function stopCountdown() {
            clearTimeout(countdownTimer);
            countdownTimer = null;
            $countdown.prop('hidden', true);
        }

        function startCountdown(deadline, duration) {
            stopCountdown();
            const dotCount = Math.ceil(duration / SELF_CHECK_COUNTDOWN_STEP_MS);
            countdownDots.forEach((dot, index) => { dot.hidden = index >= dotCount; });
            $countdown.prop('hidden', false);

            function tick() {
                const remaining = Math.max(0, deadline - root.performance.now());
                const seconds = Math.ceil(remaining / SELF_CHECK_COUNTDOWN_STEP_MS);
                countdownDots.forEach((dot, index) => dot.classList.toggle('is-spent', index >= seconds));
                if (seconds > 0) {
                    countdownTimer = setTimeout(tick, remaining - (seconds - 1) * SELF_CHECK_COUNTDOWN_STEP_MS);
                }
            }

            tick();
        }

        function disposeRound() {
            bumpActionToken();
            clearAdvanceTimer();
            stopCountdown();
            disposeCapture();
            clearTimeout(scoreTimer);
            scoreController?.abort();
            if (attemptUrl) { root.URL.revokeObjectURL(attemptUrl); }
            attemptUrl = '';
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
                releaseSessionMicrophone();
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

        function compareAudioButton(url, label, type) {
            return SelfCheckShared.buildAudioButton({
                audioUrl: url,
                label,
                recordingType: type,
                onActivate: (audioUrl, button) => {
                    comparisonInterrupted = true;
                    playAudioUrl(audioUrl, ctx, button);
                }
            });
        }

        function populateComparison(hasFeedback) {
            let attemptButton = null;
            if (attemptUrl || hasFeedback) {
                const $attempt = $('<div>', { class: 'll-study-check-clip ll-study-check-clip--attempt' }).appendTo($playbacks);
                if (attemptUrl) {
                    attemptButton = compareAudioButton(attemptUrl, msgs.selfCheckPlayAttempt || 'Play my recording', 'attempt')
                        .attr('data-ll-check-choice', 'play').appendTo($attempt)[0];
                }
                $attempt.append($heard);
            }
            const $references = $('<div>', { class: 'll-study-check-reference-clips' }).appendTo($playbacks);
            const options = getSelfCheckRenderOptions(msgs, ctx, () => { comparisonInterrupted = true; });
            for (const word of uniqueRoundWords) {
                const reference = SelfCheckShared.getReviewedIsolationReference(word);
                if (!reference) { continue; }
                const $clip = $('<div>', { class: 'll-study-check-clip ll-study-check-answer-item' }).appendTo($references);
                const label = SelfCheckShared.formatRecordingLabel(options, 'isolation', options.playAudioLabel);
                const $button = compareAudioButton(reference.url, label, 'isolation').appendTo($clip);
                if (!nativeButtons.has(reference.url)) nativeButtons.set(reference.url, $button[0]);
                $('<div>', {
                    class: 'll-study-check-answer-word',
                    'data-ll-self-check-expected': '',
                    text: root.LLZazaki?.display(reference.text) ?? reference.text,
                    dir: 'auto'
                }).appendTo($clip);
            }
            $comparison.prop('hidden', false);
            return attemptButton;
        }

        function writeSpelling($caption, text, segments) {
            if (!segments) {
                $caption.text(text);
                return;
            }
            $caption.empty();
            for (const { character, changed } of segments) {
                $caption.append(changed
                    ? $('<mark>', { class: 'll-study-check-letter-difference', text: character })
                    : root.document.createTextNode(character));
            }
        }

        function requestSpeechFeedback(blob) {
            const speech = root.LLToolsSelfCheckSpeech;
            if (uniqueRoundWords.length !== 1 || typeof speech?.score !== 'function') {
                return Promise.resolve(null);
            }
            const controller = new AbortController();
            const signal = controller.signal;
            scoreController = controller;
            const timer = setTimeout(() => controller.abort(), SELF_CHECK_SCORE_LIMIT_MS);
            scoreTimer = timer;
            const cancelled = new Promise(resolve => {
                signal.addEventListener('abort', () => resolve(null), { once: true });
            });
            const result = Promise.resolve()
                .then(() => speech.score(blob, uniqueRoundWords[0], roundCategoryName, { signal }))
                .catch(() => null);
            return Promise.race([result, cancelled]).finally(() => clearTimeout(timer));
        }

        function showSpeechFeedback(feedbackPromise, token) {
            if (!feedbackPromise) { return; }
            $heard.addClass('is-loading').attr('aria-busy', 'true');
            $score.addClass('is-loading').attr('aria-hidden', 'true').prop('hidden', false);
            feedbackPromise.then((feedback) => {
                if (!isActionTokenCurrent(token)) { return; }
                $heard.removeClass('is-loading').removeAttr('aria-busy');
                $score.removeClass('is-loading').removeAttr('aria-hidden').prop('hidden', true);
                const $expected = $comparison.find('[data-ll-self-check-expected]').first();
                const transcript = String(feedback?.heard || '').trim();
                const heard = root.LLZazaki?.display(transcript) ?? transcript;
                const expected = $expected.text().trim();
                if (heard) {
                    const differences = expected ? SelfCheckShared.spellingDifferences(heard, expected) : null;
                    writeSpelling($heard, heard, differences?.heard);
                    writeSpelling($expected, expected, differences?.expected);
                } else if (feedback?.similarity === 0) {
                    $heard.text('—');
                }
                if (Number.isFinite(feedback?.similarity)) {
                    const percent = Math.max(0, Math.min(100, Math.round(feedback.similarity)));
                    const tone = percent === 100 ? 'right' : percent >= 70 ? 'close' : 'wrong';
                    const scoreText = msgs.selfCheckSpeechSimilarity || '%s%% similarity';
                    $score.attr({
                        'data-score-tone': tone,
                        'aria-valuenow': percent,
                        'aria-valuetext': scoreText.replace('%s', percent).replace('%%', '%')
                    });
                    $score[0].style.setProperty('--ll-study-check-score-width', percent + '%');
                    $scoreValue.text(new Intl.NumberFormat(undefined, { style: 'percent' }).format(percent / 100));
                    $score.prop('hidden', false);
                }
                scheduleLayoutFitCheck($shell);
            });
        }

        async function playComparisonAudio(feedbackPromise, positiveAtReveal, token) {
            const stillPlaying = () => isActionTokenCurrent(token) && !comparisonInterrupted && !root.document.hidden;
            const cue = ctx?.FlashcardAudio?.getCorrectAudioURL?.();
            if (cue && positiveAtReveal && stillPlaying()) {
                await playRoundAudio(cue, ctx, null, SELF_CHECK_CUE_TIMEOUT_MS);
            }
            await playReviewSequence(roundWords, ctx, stillPlaying, nativeButtons);
            // A late score should leave the reference free to play while transcription finishes.
            if (cue && !positiveAtReveal && isPositiveSpeechResult(await feedbackPromise) && stillPlaying()) {
                await playRoundAudio(cue, ctx, null, SELF_CHECK_CUE_TIMEOUT_MS);
            }
        }

        function openResultPhase(confidence, blob, feedbackPromise, positiveAtReveal = false) {
            if (answered || phase === 'result') { return; }
            phase = 'result';
            const token = bumpActionToken();
            clearAdvanceTimer();
            stopCountdown();
            disposeCapture();
            resetSpeechTools();

            if (confidence === 'idk') {
                scoreController?.abort();
                setActionsDisabled($actions, true);
                playReviewSequence(roundWords, ctx, () => isActionTokenCurrent(token) && !root.document.hidden).then(function () {
                    if (!isActionTokenCurrent(token)) { return; }
                    startCountdown(root.performance.now() + SELF_CHECK_AUTO_ADVANCE_DELAY_MS, SELF_CHECK_AUTO_ADVANCE_DELAY_MS);
                    scheduleLayoutFitCheck($shell);
                    advanceTimer = setTimeout(function () {
                        if (isActionTokenCurrent(token)) { finalizeRound('idk', 'idk'); }
                    }, SELF_CHECK_AUTO_ADVANCE_DELAY_MS);
                });
                return;
            }

            const hadActionFocus = $actions[0].contains(root.document.activeElement);
            setFlipped(true);
            $actions.addClass('ll-study-check-actions--rating');
            renderActions(SELF_CHECK_ACTIONS_RESULT, (choice) => finalizeRound(confidence, choice));
            if (blob) { attemptUrl = root.URL.createObjectURL(blob); }
            const attemptButton = populateComparison(!!feedbackPromise);
            if (hadActionFocus) { (attemptButton || $actions[0]).focus({ preventScroll: true }); }
            showSpeechFeedback(feedbackPromise, token);
            playComparisonAudio(feedbackPromise, positiveAtReveal, token);
            scheduleLayoutFitCheck($shell);
        }

        function showRecordingMeter(state, status) {
            recordingBars.forEach((bar) => bar.style.removeProperty('--ll-self-check-mic-level'));
            $recordingMeter.attr('data-ll-self-check-mic', state).prop('hidden', false);
            $speechStatus.text(status);
        }

        function reviewRecording(blob, token, deadline) {
            phase = 'checking';
            const feedback = requestSpeechFeedback(blob);
            const reveal = (positiveAtReveal = false) => {
                if (isActionTokenCurrent(token)) openResultPhase('think', blob, feedback, positiveAtReveal);
            };
            const remaining = deadline - root.performance.now();
            if (remaining <= 0) {
                reveal();
                return;
            }
            disposeCapture();
            $speechStatus.text(msgs.selfCheckSpeechChecking || 'Checking your word…');
            scheduleLayoutFitCheck($shell);
            advanceTimer = setTimeout(reveal, remaining);
            // A clear match can reveal early. Other attempts keep the original recording deadline.
            feedback.then(result => {
                if (isPositiveSpeechResult(result)) reveal(true);
            });
        }

        function openCapturePhase(fallbackStatus) {
            phase = 'recall';
            setFlipped(false);
            stopCountdown();
            resetSpeechTools();
            const cannotRecord = microphoneUnavailableForSession || !canRecord;
            const actions = [SELF_CHECK_ACTION_DONT_KNOW];
            if (fallbackStatus || cannotRecord) {
                $recordingMeter.prop('hidden', true).removeAttr('data-ll-self-check-mic');
                $speechStatus.text(fallbackStatus || (msgs.selfCheckRecordingUnavailable || 'Microphone unavailable'));
                actions.unshift({
                    value: 'reveal', labelKey: 'selfCheckRevealAnswer', fallback: 'Reveal answer', className: 'll-study-check-btn--record'
                });
            }
            renderActions(actions, function (choice) {
                openResultPhase(choice === 'idk' ? 'idk' : 'think');
            });
            if (!fallbackStatus && !cannotRecord) {
                if (root.document.hidden) {
                    showRecordingMeter('paused', '');
                } else {
                    startCapture();
                }
            }
            scheduleLayoutFitCheck($shell);
        }

        function handleVisibilityChange(hidden) {
            if (hidden) {
                stopPromptAudio();
                if (phase === 'result') { comparisonInterrupted = true; }
                if (phase === 'opening' || phase === 'recording') {
                    bumpActionToken();
                    disposeCapture();
                    stopCountdown();
                    phase = 'recall';
                    showRecordingMeter('paused', '');
                }
            } else if (phase === 'recall' && $recordingMeter.attr('data-ll-self-check-mic') === 'paused') {
                startCapture();
            }
        }

        function recoverCapture(token, retry) {
            if (!isActionTokenCurrent(token)) { return; }
            disposeCapture();
            stopCountdown();
            if (!retry) {
                openCapturePhase(msgs.selfCheckRecordingUnavailable || 'Microphone unavailable');
                return;
            }
            phase = 'opening';
            showRecordingMeter('opening', msgs.selfCheckMicPending || 'Opening microphone…');
            microphoneTimer = setTimeout(() => {
                if (isActionTokenCurrent(token)) { startCapture(false); }
            }, SELF_CHECK_MIC_RETRY_DELAY_MS);
        }

        async function startCapture(allowRetry = true) {
            phase = 'opening';
            const token = bumpActionToken();
            warmupSpeechRecognition();
            showRecordingMeter('opening', msgs.selfCheckMicPending || 'Opening microphone…');
            scheduleLayoutFitCheck($shell);
            microphoneTimer = setTimeout(() => {
                if (!isActionTokenCurrent(token)) { return; }
                const expiredToken = bumpActionToken();
                releaseSessionMicrophone();
                recoverCapture(expiredToken, false);
            }, SELF_CHECK_MIC_OPEN_LIMIT_MS);
            let stream = null;
            try {
                stream = await requestSessionMicrophone();
                if (!isActionTokenCurrent(token) || root.document.hidden) { return; }
                clearTimeout(microphoneTimer);
                if (!hasLiveMicrophone(stream)) {
                    throw new DOMException('No live audio track', 'NotReadableError');
                }
                const deadline = root.performance.now() + SELF_CHECK_RECORDING_LIMIT_MS;
                recording = createRecording(stream, function (amplitude) {
                    recordingBars.forEach((bar, index) => {
                        const scale = .18 + amplitude * .82 * SELF_CHECK_RECORDING_BAR_PATTERN[index];
                        bar.style.setProperty('--ll-self-check-mic-level', scale.toFixed(3));
                    });
                }, function (blob, quiet) {
                    if (!isActionTokenCurrent(token)) { return; }
                    recording = null;
                    if (quiet) {
                        openResultPhase('think', blob, Promise.resolve({ similarity: 0 }));
                    } else if (blob) {
                        reviewRecording(blob, token, deadline);
                    } else {
                        releaseSessionMicrophone();
                        recoverCapture(token, allowRetry);
                    }
                });
                phase = 'recording';
                showRecordingMeter('recording', msgs.selfCheckListening || 'Listening…');
                startCountdown(deadline, SELF_CHECK_RECORDING_LIMIT_MS);
                scheduleLayoutFitCheck($shell);
            } catch (error) {
                if (!isActionTokenCurrent(token)) { return; }
                if (stream && stream === microphoneStream) { releaseSessionMicrophone(); }
                microphoneUnavailableForSession = ['NotAllowedError', 'SecurityError'].includes(error?.name);
                const transient = ['NotReadableError', 'AbortError', 'InvalidStateError'].includes(error?.name);
                recoverCapture(token, allowRetry && transient);
            }
        }

        $card.append($inner.append($front, $back), $starSlot);
        $round.append($card, $speechTools, $comparison, $actions);
        $shell.append($round);
        $flashcard.append($shell);
        root.LLFlashcards.StarManager?.updateForWord?.(promptWord);
        disposeActiveRound = disposeRound;
        updateRoundVisibility = handleVisibilityChange;
        openCapturePhase();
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
        $('#ll-tools-category-stack').show().addClass('ll-no-repeat-btn');
        $('#ll-tools-repeat-flashcard').hide();
        $('#ll-tools-flashcard, #ll-tools-flashcard-content').removeClass('audio-line-layout audio-line-mode');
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
        if (ctx && typeof ctx.tryContinueLogicalSession === 'function') {
            try {
                if (ctx.tryContinueLogicalSession()) {
                    return true;
                }
            } catch (_) { /* fall through to final results */ }
        }
        releaseSessionMicrophone();
        if (State.isFirstRound && !getEstimatedRoundTotal()) {
            if (ctx && typeof ctx.showLoadingError === 'function') {
                ctx.showLoadingError();
            }
            return true;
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
        stopSession();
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
        updateRoundProgress(ctx);
        if ($) {
            try { $('#ll-tools-prompt').hide().empty(); } catch (_) { /* no-op */ }
            try { $('#ll-tools-flashcard, #ll-tools-flashcard-content').removeClass('audio-line-layout audio-line-mode'); } catch (_) { /* no-op */ }
        }

        const targetWord = Selection.selectTargetWordAndCategory ? Selection.selectTargetWordAndCategory() : null;
        if (!isPromptEligibleWord(targetWord)) {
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
        roundData.showImageTranslation = optionType === 'image_text_translation' || promptType === 'image_text_translation';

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

        const loader = ctx.FlashcardLoader;
        if (!loader || typeof loader.loadResourcesForWord !== 'function') {
            buildRound(roundData, ctx);
            if (ctx.Dom && typeof ctx.Dom.hideLoading === 'function') {
                ctx.Dom.hideLoading();
            }
            if (State.transitionTo) {
                State.transitionTo(STATES.SHOWING_QUESTION, 'Self check question displayed');
            }
            return;
        }

        // The generic category audio can be a different recording than the reviewed reference.
        loader.loadResourcesForWord(targetWord, optionType, categoryNameForRound, categoryConfig, {
            skipAudioPreload: true
        }).then(function () {
            if (generation !== roundGeneration) { return; }
            buildRound(roundData, ctx);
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
            buildRound(roundData, ctx);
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

    root.document.addEventListener('visibilitychange', () => syncMicrophoneVisibility(root.document.hidden));
    root.addEventListener('pagehide', function (event) {
        if (event.persisted) { syncMicrophoneVisibility(true); }
        else { stopSession(); }
    });
    root.addEventListener('pageshow', function (event) {
        if (event.persisted && !root.document.hidden) { syncMicrophoneVisibility(false); }
    });
    root.LLFlashcards.Modes.SelfCheck = {
        initialize: initialize,
        onFirstRoundStart: onFirstRoundStart,
        runRound: runRound,
        stopActiveRound: stopSession,
        handleNoTarget: handleNoTarget,
        appendBoundedSelectionChunk: appendBoundedSelectionChunk
    };
})(window);
