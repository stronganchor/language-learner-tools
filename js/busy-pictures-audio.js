(() => {
    'use strict';

    const IDLE_MS = 5200;
    const PLAYBACK_LIMIT_MS = 16000;
    const CHIME_LIMIT_MS = 2500;
    const TRANSITION_LIMIT_MS = 900;
    const MATCH_LIMIT_MS = 18000;
    const MIC_TAIL_MS = 260;
    const SILENT_CLIP = 'data:audio/wav;base64,UklGRnQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YVAAAACAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgA==';

    function create({text, yesUrl, noUrl, correctSoundUrl, transitionSoundUrl, micKey, progress, getTargets, getQuestionTargets = getTargets,
        onTarget, onExplore, onStatus, onMicState, onMicLevel}) {
        const audio = new Audio();
        audio.preload = 'none';
        const chime = correctSoundUrl ? new Audio() : null;
        if (chime) chime.preload = 'auto';
        const transitionSound = transitionSoundUrl ? new Audio() : null;
        if (transitionSound) transitionSound.preload = 'auto';
        const tapIntroductions = new Set();
        const heardRecordingTypes = new Map();
        const voiceScores = new Map();
        const studiedThisPage = new Set();
        let tracker = progress?.signedIn ? window.LLFlashcards?.ProgressTracker : null;
        const storageKey = micKey ? 'll-tools:busy-pictures-mic:' + micKey : '';
        let allowAutoMic = true;
        try {
            if (storageKey) allowAutoMic = localStorage.getItem(storageKey) !== 'off';
        } catch (_) { /* The toggle still works in this page. */ }

        let isOpen = false;
        let sceneReady = false;
        let epoch = 0;
        let session = 0;
        let idleTimer;
        let lastQuestion;
        let pendingQuestion;
        let playback;
        let voiceClip;
        let chimeClip;
        let transitionClip;
        let playbackPrimed = false;
        let chimePrimed = false;
        let permission;
        let micOffer;
        let mic;
        let recognizing;
        let micTailTimer;
        let quietForPlayback = false;

        function speech() {
            return window.LLToolsBusyPicturesSpeech;
        }

        function progressEntry(mode, target, payload = {}) {
            if (!tracker || !target.categoryId) return null;
            return {
                mode, wordId: target.id, wordsetId: progress.wordsetId,
                categoryId: target.categoryId, categoryName: target.categoryName,
                payload: {game_slug: 'busy-pictures', ...payload},
            };
        }

        function recordExposure(entry) {
            if (!entry) return;
            try {
                if (tracker.trackWordExposure(entry)) studiedThisPage.add(entry.wordId);
            } catch (_) { /* Progress storage must not interrupt play. */ }
        }

        function recordOutcome(entry) {
            try {
                tracker.trackWordOutcome(entry);
            } catch (_) { /* Progress storage must not interrupt play. */ }
        }

        function recordListening(target) {
            if (target.isNew && !studiedThisPage.has(target.id)) {
                recordExposure(progressEntry('listening', target));
            }
        }

        function practiceEntry(target, recordingType) {
            const payload = {recording_type: recordingType};
            if (target.practiceRecordingTypes?.length) {
                payload.available_recording_types = target.practiceRecordingTypes;
            }
            return progressEntry('practice', target, payload);
        }

        function recordQuestionAnswer(round, isCorrect, early) {
            const {target, hadWrong} = round;
            const entry = practiceEntry(target, 'question');
            if (entry) {
                if (!hadWrong) recordExposure(entry);
                const timing = {};
                if (early) {
                    timing.answered_before_audio_end = true;
                    if (Number.isFinite(audio.duration) && audio.duration > 0 && Number.isFinite(audio.currentTime)) {
                        const ratio = Math.min(1, Math.max(0, audio.currentTime / audio.duration));
                        timing.audio_progress_ratio = Number(ratio.toFixed(3));
                    }
                }
                recordOutcome({
                    ...entry, payload: {...entry.payload, ...timing}, isCorrect, hadWrongBefore: isCorrect && hadWrong,
                });
            }
            if (!isCorrect) round.hadWrong = true;
        }

        function recordFreeSpeech(target, grade) {
            const recordingType = heardRecordingTypes.get(target.id);
            const mode = recordingType ? 'practice' : 'self-check';
            if (voiceScores.get(target.id) === mode) return;
            const entry = recordingType
                ? practiceEntry(target, recordingType)
                : progressEntry(mode, target, {
                    self_check_result: grade, self_check_bucket: grade, forced_prompt: 'image',
                });
            if (!entry) return;
            voiceScores.set(target.id, mode);
            recordExposure(entry);
            recordOutcome({...entry, isCorrect: true, hadWrongBefore: !recordingType && grade === 'close'});
        }

        function showMic() {
            let state = 'unavailable';
            let label;
            if (isOpen && mic) {
                state = !mic.ready ? 'starting' : mic.listening ? 'recording' : 'paused';
            } else if (isOpen && micOffer?.state === 'ready') {
                state = 'off';
            } else if (isOpen && micOffer?.state === 'download') {
                state = 'download';
                const size = micOffer.downloadBytes > 0 ? new Intl.NumberFormat(document.documentElement.lang || undefined, {
                    style: 'unit', unit: 'megabyte', unitDisplay: 'short',
                }).format(Math.ceil(micOffer.downloadBytes / 1000000)) : '';
                label = size ? text.download?.replace('%s', () => size) : text.downloadWithoutSize;
            }
            onMicState({state, label, progress: mic?.progress});
        }

        function syncMic() {
            const listening = !!(isOpen && sceneReady && !document.hidden && mic?.ready
                && !playback && !transitionClip && !quietForPlayback && !recognizing);
            if (mic?.capture && listening !== mic.listening) {
                mic.listening = listening;
                mic.capture.setListening(listening);
            }
            showMic();
        }

        function stopMic() {
            const previous = mic;
            mic = undefined;
            previous?.controller.abort();
            previous?.capture?.stop();
            onMicLevel?.(0);
            stopRecognition();
            showMic();
        }

        function stopRecognition() {
            const previous = recognizing;
            recognizing = undefined;
            previous?.abort();
        }

        function unlockPlayback() {
            if (!playbackPrimed && !voiceClip) {
                audio.src = SILENT_CLIP;
                audio.play().then(() => { playbackPrimed = true; }).catch(() => {});
            }
            if (chime && !chimePrimed && !chimeClip) {
                chime.src = SILENT_CLIP;
                chime.play().then(() => {
                    chimePrimed = true;
                    if (isOpen && !chimeClip) chime.src = correctSoundUrl;
                }).catch(() => {});
            }
        }

        function stopAudio() {
            voiceClip?.finish(false);
            chimeClip?.finish(false);
            voiceClip = undefined;
            chimeClip = undefined;
            audio.pause();
            chime?.pause();
        }

        function startClip(player, url, limit, onStart) {
            let finish;
            const completion = new Promise(resolve => {
                let settled = false;
                finish = (played) => {
                    if (settled) return;
                    settled = true;
                    clearTimeout(timer);
                    player.removeEventListener('ended', ended);
                    player.removeEventListener('error', failed);
                    resolve(played);
                };
                const ended = () => finish(true);
                const failed = () => finish(false);
                const timer = setTimeout(() => {
                    player.pause();
                    failed();
                }, limit);
                player.addEventListener('ended', ended);
                player.addEventListener('error', failed);
                if (player.src !== url || player.error) player.src = url;
                else player.currentTime = 0;
                player.play().then(() => {
                    if (player === audio) playbackPrimed = true;
                    else if (player === chime) chimePrimed = true;
                    onStart?.();
                }).catch(failed);
            });
            return {finish, completion};
        }

        async function playClip({url, target, recordingType, explore, onStart}) {
            stopTransition();
            clearTimeout(micTailTimer);
            quietForPlayback = true;
            syncMic();
            const clip = startClip(audio, url, PLAYBACK_LIMIT_MS, () => {
                if (voiceClip !== clip) return;
                onStart?.();
                if (!target) return;
                heardRecordingTypes.set(target.id, recordingType);
                if (explore) recordListening(target);
            });
            voiceClip = clip;
            const played = await clip.completion;
            if (voiceClip === clip) {
                voiceClip = undefined;
                micTailTimer = setTimeout(() => {
                    quietForPlayback = false;
                    syncMic();
                }, MIC_TAIL_MS);
            }
            return played;
        }

        async function playCorrectSound() {
            if (!chime) return;
            stopTransition();
            const clip = startClip(chime, correctSoundUrl, CHIME_LIMIT_MS);
            chimeClip = clip;
            await clip.completion;
            if (chimeClip === clip) chimeClip = undefined;
        }

        function stopTransition() {
            if (!transitionClip) return;
            transitionClip.finish(false);
            transitionClip = undefined;
            transitionSound.pause();
        }

        function playTransition() {
            if (!transitionSound || !isOpen || document.hidden || playback) return;
            stopTransition();
            const clip = startClip(transitionSound, transitionSoundUrl, TRANSITION_LIMIT_MS);
            transitionClip = clip;
            syncMic();
            clip.completion.then(() => {
                if (transitionClip !== clip) return;
                transitionClip = undefined;
                syncMic();
            });
        }

        function isCurrent(ticket) {
            return isOpen && !document.hidden && ticket === epoch;
        }

        async function playClips(clips, ticket) {
            for (const clip of clips) {
                if (!isCurrent(ticket)) return;
                if (clip.url && !await playClip(clip) && isCurrent(ticket)) onStatus(text.audioFailed);
            }
        }

        async function playAndResume(clips, ticket, {question, correct = false} = {}) {
            const sequence = {asking: false, earlyAnswer: null};
            playback = sequence;
            syncMic();
            try {
                if (correct) await playCorrectSound();
                await playClips(clips, ticket);
                if (!question || pendingQuestion?.target !== question || !isCurrent(ticket)) return;

                sequence.asking = true;
                const played = await playClip({url: question.questionUrl, target: question, recordingType: 'question'});
                sequence.asking = false;
                if (!isCurrent(ticket)) return;
                if (sequence.earlyAnswer) {
                    await playClips(confirmation(sequence.earlyAnswer), ticket);
                    await chimeClip?.completion;
                } else if (!played) {
                    pendingQuestion = undefined;
                    onStatus(text.audioFailed);
                }
            } finally {
                if (playback === sequence) {
                    playback = undefined;
                    syncMic();
                }
                if (isCurrent(ticket)) scheduleIdle();
            }
        }

        function scheduleIdle() {
            clearTimeout(idleTimer);
            if (!isOpen || !sceneReady || document.hidden || playback || recognizing || pendingQuestion) return;
            idleTimer = setTimeout(() => {
                const choices = getQuestionTargets().filter(target => target.questionUrl && target.introductionUrl);
                if (!choices.length || document.hidden) return;
                const fresh = choices.filter(target => target.id !== lastQuestion);
                const pool = fresh.length ? fresh : choices;
                const target = pool[Math.floor(Math.random() * pool.length)];
                pendingQuestion = {target, hadWrong: false};
                lastQuestion = target.id;
                playAndResume([], epoch, {question: target});
            }, IDLE_MS);
        }

        function interrupt() {
            epoch += 1;
            clearTimeout(idleTimer);
            playback = undefined;
            stopAudio();
            clearTimeout(micTailTimer);
            quietForPlayback = false;
            stopRecognition();
            syncMic();
        }

        function targetsChanged() {
            if (pendingQuestion && !getQuestionTargets().some(target => target.id === pendingQuestion.target.id)) {
                pendingQuestion = undefined;
                if (playback?.asking) interrupt();
            }
            scheduleIdle();
        }

        function selectTarget(target, matchesQuestion) {
            if (!isOpen || !sceneReady || document.hidden) return;
            if (playback && !playback.asking) return;
            const expected = pendingQuestion?.target;
            const answer = expected && (expected.id === target?.id || matchesQuestion?.(expected)) ? expected : target;
            if (!answer) return;
            if (playback) {
                if (answer === expected) {
                    answerQuestion(answer, {earlySequence: playback});
                }
                return;
            }
            interrupt();
            if (expected) {
                answerQuestion(answer);
                return;
            }
            const intro = tapIntroductions.has(target.id);
            if (intro) tapIntroductions.delete(target.id);
            else if (target.introductionUrl) tapIntroductions.add(target.id);
            onTarget(target.id, 'tap');
            onStatus(target.title || target.label);
            const clips = [{...wordClip(target, intro), explore: true}];
            const effect = onExplore?.(target);
            if (effect) {
                if (effect.soundUrl) {
                    clips.unshift({url: effect.soundUrl, onStart: effect.onStart});
                } else {
                    clips[0].onStart = effect.onStart;
                }
                if (effect.actionUrl) clips.push({url: effect.actionUrl});
            }
            playAndResume(clips, epoch);
        }

        function celebrate(target) {
            onTarget(target.id, 'match');
            onStatus(text.matched.replace('%s', () => target.title || target.label));
        }

        function wordClip(target, introduce = true) {
            const useIntroduction = introduce && !!target.introductionUrl;
            return {
                url: useIntroduction ? target.introductionUrl : target.audioUrl,
                target,
                recordingType: useIntroduction ? 'introduction' : 'isolation',
            };
        }

        function confirmation(target) {
            return [{url: yesUrl}, wordClip(target)];
        }

        function respondCorrectly(target, spokenWord = target) {
            celebrate(target);
            playAndResume(confirmation(spokenWord), epoch, {correct: true});
        }

        function answerQuestion(answer, {earlySequence, spokenWord = answer} = {}) {
            const expected = pendingQuestion.target;
            const isCorrect = answer.id === expected.id;
            recordQuestionAnswer(pendingQuestion, isCorrect, !!earlySequence);
            if (isCorrect) {
                pendingQuestion = undefined;
                if (earlySequence) {
                    earlySequence.earlyAnswer = expected;
                    celebrate(expected);
                    playCorrectSound();
                } else {
                    respondCorrectly(expected, spokenWord);
                }
                return;
            }
            onStatus(answer.title || answer.label);
            playAndResume([{url: noUrl}, wordClip(spokenWord)], epoch, {question: expected});
        }

        async function recognize(operation, utterance) {
            if (mic !== operation || !mic.listening || recognizing) return;
            const targets = getTargets();
            const attempt = new AbortController();
            const timeout = setTimeout(() => attempt.abort(), MATCH_LIMIT_MS);
            recognizing = attempt;
            clearTimeout(idleTimer);
            syncMic();
            let target;
            let grade;
            let spokenWord;
            try {
                const result = await speech().match(utterance, targets, {
                    signal: attempt.signal, preferredId: pendingQuestion?.target.id,
                });
                if (!attempt.signal.aborted && ['right', 'close'].includes(result?.grade)) {
                    target = targets.find(item => item.id === result.id);
                    grade = result.grade;
                    spokenWord = target?.voiceAliases?.find(alias => alias.id === result.aliasId);
                }
            } catch (_) { /* A missing or unrecognized word leaves the scene listening. */ }
            finally { clearTimeout(timeout); }
            if (recognizing !== attempt) return;
            recognizing = undefined;
            // The crop may have changed while recognition was running.
            if (target && !getTargets().some(visible => visible.id === target.id)) target = undefined;
            if (target && pendingQuestion) answerQuestion(target, {spokenWord});
            else if (target) {
                recordFreeSpeech(target, grade);
                respondCorrectly(target, spokenWord);
            }
            else scheduleIdle();
            syncMic();
        }

        async function startMic(download = false) {
            if (mic || !isOpen || document.hidden) return;
            const operation = {controller: new AbortController(), listening: false};
            mic = operation;
            showMic();
            try {
                operation.capture = await window.LLToolsBusyPicturesMic.start({
                    signal: operation.controller.signal,
                    onLevel: level => {
                        if (mic === operation) onMicLevel?.(level);
                    },
                    onSpeechStart: () => {
                        if (mic === operation && !pendingQuestion) scheduleIdle();
                    },
                    onUtterance: utterance => recognize(operation, utterance),
                });
                if (mic !== operation) return;
                await speech().prepare(progress => {
                    if (mic !== operation) return;
                    operation.progress = progress;
                    showMic();
                }, {download});
                if (mic !== operation) return;
                micOffer = {state: 'ready'};
                operation.ready = true;
                syncMic();
            } catch (_) {
                if (mic !== operation) return;
                stopMic();
                onStatus(text.audioFailed);
            }
        }

        function autoMic() {
            if (allowAutoMic && permission?.state === 'granted' && micOffer?.state === 'ready') startMic();
        }

        async function checkMic(ticket) {
            if (!speech() || !window.LLToolsBusyPicturesMic?.isSupported()) return;
            try {
                const offer = await speech().availability();
                if (session !== ticket) return;
                micOffer = offer;
                showMic();
            } catch (_) { return; }
            try {
                const current = await navigator.permissions?.query({name: 'microphone'});
                if (!current || session !== ticket) return;
                permission = current;
                permission.addEventListener('change', autoMic);
                autoMic();
            } catch (_) { /* Some browsers expose permission only during an explicit press. */ }
        }

        function toggleMic() {
            if (!isOpen || !['download', 'ready'].includes(micOffer?.state)) return;
            allowAutoMic = !mic;
            try {
                if (storageKey) localStorage.setItem(storageKey, allowAutoMic ? 'on' : 'off');
            } catch (_) { /* The toggle still works in this page. */ }
            if (allowAutoMic) {
                unlockPlayback();
                startMic(micOffer.state === 'download');
            } else {
                stopMic();
                if (!playback) scheduleIdle();
            }
        }

        return {
            primePlayback: unlockPlayback,
            open(loaded) {
                if (loaded) {
                    ({yesUrl, noUrl, progress} = loaded);
                    tracker = progress?.signedIn ? window.LLFlashcards?.ProgressTracker : null;
                }
                isOpen = true;
                micOffer = undefined;
                heardRecordingTypes.clear();
                voiceScores.clear();
                tracker?.setContext?.({
                    mode: 'practice', wordsetId: progress.wordsetId, categoryIds: progress.categoryIds,
                });
                unlockPlayback();
                if (transitionSound && !transitionSound.src) transitionSound.src = transitionSoundUrl;
                checkMic(++session);
            },
            sceneChanged() {
                interrupt();
                tapIntroductions.clear();
                lastQuestion = undefined;
                pendingQuestion = undefined;
                sceneReady = true;
                syncMic();
                scheduleIdle();
            },
            targetsChanged,
            selectTarget,
            toggleMic,
            playTransition,
            canNavigate() {
                return !playback;
            },
            activity() {
                if (playback || (pendingQuestion && !recognizing)) return;
                interrupt();
                scheduleIdle();
            },
            cancel() {
                pendingQuestion = undefined;
                sceneReady = false;
                interrupt();
                if (document.hidden) {
                    stopTransition();
                    stopMic();
                }
            },
            resume() {
                sceneReady = true;
                autoMic();
                syncMic();
                scheduleIdle();
            },
            close() {
                isOpen = false;
                sceneReady = false;
                pendingQuestion = undefined;
                session += 1;
                permission?.removeEventListener('change', autoMic);
                permission = undefined;
                interrupt();
                stopTransition();
                stopMic();
                tracker?.flush?.({immediate: true});
                clearTimeout(micTailTimer);
                quietForPlayback = false;
                audio.removeAttribute('src');
                audio.load();
            },
        };
    }

    window.LLToolsBusyPicturesAudio = {create};
})();
