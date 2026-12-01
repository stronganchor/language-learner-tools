(() => {
    'use strict';

    const IDLE_MS = 5200;
    const PLAYBACK_LIMIT_MS = 16000;
    const CHIME_LIMIT_MS = 2500;
    const MATCH_LIMIT_MS = 18000;
    const MIC_TAIL_MS = 260;
    const SILENT_CLIP = 'data:audio/wav;base64,UklGRnQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YVAAAACAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgA==';

    function create({text, yesUrl, noUrl, correctSoundUrl, micKey, getTargets, onTarget, onStatus, onMicState, onMicLevel}) {
        const audio = new Audio();
        audio.preload = 'none';
        const chime = correctSoundUrl ? new Audio() : null;
        if (chime) {
            chime.preload = 'auto';
            chime.volume = 0.4;
        }
        const tapIntroductions = new Set();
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
                && !playback && !quietForPlayback && !recognizing);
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

        function startClip(player, url, limit) {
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
                    else chimePrimed = true;
                }).catch(failed);
            });
            return {finish, completion};
        }

        async function playClip(url) {
            clearTimeout(micTailTimer);
            quietForPlayback = true;
            syncMic();
            const clip = startClip(audio, url, PLAYBACK_LIMIT_MS);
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
            const clip = startClip(chime, correctSoundUrl, CHIME_LIMIT_MS);
            chimeClip = clip;
            await clip.completion;
            if (chimeClip === clip) chimeClip = undefined;
        }

        function isCurrent(ticket) {
            return isOpen && !document.hidden && ticket === epoch;
        }

        async function playClips(urls, ticket) {
            for (const url of urls.filter(Boolean)) {
                if (!isCurrent(ticket)) return;
                if (!await playClip(url) && isCurrent(ticket)) onStatus(text.audioFailed);
            }
        }

        async function playAndResume(urls, ticket, {question, correct = false} = {}) {
            const sequence = {asking: false, earlyAnswer: null};
            playback = sequence;
            syncMic();
            try {
                if (correct) await playCorrectSound();
                await playClips(urls, ticket);
                if (!question || !isCurrent(ticket)) return;

                sequence.asking = true;
                const played = await playClip(question.questionUrl);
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
                const choices = getTargets().filter(target => target.questionUrl && target.introductionUrl);
                if (!choices.length || document.hidden) return;
                const fresh = choices.filter(target => target.id !== lastQuestion);
                const pool = fresh.length ? fresh : choices;
                const target = pool[Math.floor(Math.random() * pool.length)];
                pendingQuestion = target;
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

        function selectTarget(target) {
            if (!isOpen || !sceneReady || document.hidden) return;
            if (playback) {
                if (playback.asking && pendingQuestion?.id === target.id) {
                    playback.earlyAnswer = pendingQuestion;
                    pendingQuestion = undefined;
                    celebrate(playback.earlyAnswer);
                    playCorrectSound();
                }
                return;
            }
            interrupt();
            if (pendingQuestion) {
                answerQuestion(target);
                return;
            }
            const intro = tapIntroductions.has(target.id);
            if (intro) tapIntroductions.delete(target.id);
            else if (target.introductionUrl) tapIntroductions.add(target.id);
            onTarget(target.id, 'tap');
            onStatus(target.title || target.label);
            playAndResume([intro ? target.introductionUrl : target.audioUrl], epoch);
        }

        function celebrate(target) {
            onTarget(target.id, 'match');
            onStatus(text.matched.replace('%s', () => target.title || target.label));
        }

        function confirmation(target) {
            return [yesUrl, target.introductionUrl || target.audioUrl];
        }

        function respondCorrectly(target) {
            celebrate(target);
            playAndResume(confirmation(target), epoch, {correct: true});
        }

        function answerQuestion(answer) {
            if (answer.id === pendingQuestion.id) {
                const expected = pendingQuestion;
                pendingQuestion = undefined;
                respondCorrectly(expected);
                return;
            }
            onStatus(answer.title || answer.label);
            playAndResume([noUrl, answer.introductionUrl || answer.audioUrl], epoch, {question: pendingQuestion});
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
            try {
                const result = await speech().match(utterance, targets, {
                    signal: attempt.signal, preferredId: pendingQuestion?.id,
                });
                if (!attempt.signal.aborted && ['right', 'close'].includes(result?.grade)) {
                    target = targets.find(item => item.id === result.id);
                }
            } catch (_) { /* A missing or unrecognized word leaves the scene listening. */ }
            finally { clearTimeout(timeout); }
            if (recognizing !== attempt) return;
            recognizing = undefined;
            if (target && pendingQuestion) answerQuestion(target);
            else if (target) respondCorrectly(target);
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
                micOffer = {state: 'ready'};
                if (mic !== operation) return;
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
            open() {
                isOpen = true;
                unlockPlayback();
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
            selectTarget,
            toggleMic,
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
                if (document.hidden) stopMic();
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
                stopMic();
                clearTimeout(micTailTimer);
                quietForPlayback = false;
                audio.removeAttribute('src');
                audio.load();
            },
        };
    }

    window.LLToolsBusyPicturesAudio = {create};
})();
