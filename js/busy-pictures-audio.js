(() => {
    'use strict';

    const IDLE_MS = 5200;
    const PLAYBACK_LIMIT_MS = 16000;
    const RECORD_LIMIT_MS = 9000;
    const MATCH_LIMIT_MS = 18000;
    const SILENT_CLIP = 'data:audio/wav;base64,UklGRnQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YVAAAACAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgA==';

    function create({text, yesUrl, getTargets, onTarget, onStatus, onMicState}) {
        const audio = new Audio();
        audio.preload = 'none';
        const tapIntroductions = new Set();
        let isOpen = false;
        let sceneReady = false;
        let epoch = 0;
        let session = 0;
        let idleTimer;
        let lastQuestion;
        let finishClip;
        let playbackPrimed = false;
        let permissionStatus;
        let hadPermission = false;
        let waitingForPermission;
        let offer;
        let modelTask;
        let recording;

        function speech() {
            return window.LLToolsBusyPicturesSpeech;
        }

        function micAllowed() {
            return permissionStatus ? permissionStatus.state === 'granted' : hadPermission;
        }

        function showMic() {
            if (!isOpen || !offer || offer.state === 'unavailable') {
                onMicState({state: 'unavailable'});
            } else if (recording?.phase === 'recording') {
                onMicState({state: 'recording', label: text.stop});
            } else if (recording?.phase === 'matching') {
                onMicState({state: 'matching', label: text.recognizing});
            } else if (modelTask || recording || waitingForPermission) {
                onMicState({state: 'preparing', label: modelTask ? text.downloading : text.permission, progress: modelTask?.progress});
            } else if (offer.state === 'download') {
                const size = offer.downloadBytes > 0
                    ? new Intl.NumberFormat(document.documentElement.lang || undefined, {
                        style: 'unit', unit: 'megabyte', unitDisplay: 'short',
                    }).format(Math.ceil(offer.downloadBytes / 1000000))
                    : '';
                onMicState({state: 'download', label: size ? text.download.replace('%s', () => size) : text.downloadWithoutSize});
            } else {
                onMicState({state: micAllowed() ? 'ready' : 'enable', label: micAllowed() ? text.say : text.enableMic});
            }
        }

        function unlockPlayback() {
            if (playbackPrimed || finishClip) return;
            audio.src = SILENT_CLIP;
            audio.play().then(() => { playbackPrimed = true; }).catch(() => {});
        }

        function stopAudio() {
            finishClip?.(false);
            audio.pause();
        }

        function playClip(url) {
            return new Promise(resolve => {
                function done(played) {
                    if (finishClip !== done) return;
                    finishClip = undefined;
                    clearTimeout(timer);
                    audio.removeEventListener('ended', ended);
                    audio.removeEventListener('error', failed);
                    resolve(played);
                }
                const ended = () => done(true);
                const failed = () => done(false);
                const timer = setTimeout(failed, PLAYBACK_LIMIT_MS);
                finishClip = done;
                audio.addEventListener('ended', ended);
                audio.addEventListener('error', failed);
                audio.src = url;
                audio.play().then(() => { playbackPrimed = true; }).catch(failed);
            });
        }

        async function playSequence(urls, ticket, resumeIdle) {
            for (const url of urls.filter(Boolean)) {
                if (!isOpen || document.hidden || epoch !== ticket) return;
                if (!await playClip(url)) {
                    if (epoch === ticket) onStatus(text.audioFailed);
                    break;
                }
            }
            if (epoch === ticket && resumeIdle) scheduleIdle();
        }

        function scheduleIdle() {
            clearTimeout(idleTimer);
            if (!isOpen || !sceneReady || document.hidden || recording || waitingForPermission || modelTask) return;
            idleTimer = setTimeout(() => {
                const choices = getTargets().filter(target => target.questionUrl && target.introductionUrl);
                if (!choices.length || document.hidden) return;
                const fresh = choices.filter(target => target.id !== lastQuestion);
                const pool = fresh.length ? fresh : choices;
                const target = pool[Math.floor(Math.random() * pool.length)];
                lastQuestion = target.id;
                onTarget(target.id, 'question');
                playSequence([target.questionUrl, yesUrl, target.introductionUrl], epoch, false);
            }, IDLE_MS);
        }

        function release(stream) {
            stream?.getTracks().forEach(track => track.stop());
        }

        function cleanRecording(operation) {
            clearTimeout(operation.timer);
            clearTimeout(operation.resultTimer);
            operation.recorder?.removeEventListener('stop', operation.stopped);
            if (operation.recorder?.state === 'recording') {
                try { operation.recorder.stop(); } catch (_) { /* The device may have disconnected. */ }
            }
            release(operation.stream);
        }

        function interrupt() {
            epoch += 1;
            clearTimeout(idleTimer);
            stopAudio();
            if (recording) {
                const operation = recording;
                recording = undefined;
                operation.controller.abort();
                cleanRecording(operation);
            }
            waitingForPermission = undefined;
            showMic();
        }

        function selectTarget(target) {
            interrupt();
            const intro = tapIntroductions.has(target.id);
            if (intro) tapIntroductions.delete(target.id);
            else if (target.introductionUrl) tapIntroductions.add(target.id);
            onTarget(target.id, 'tap');
            onStatus(target.title || target.label);
            playSequence([intro ? target.introductionUrl : target.audioUrl], epoch, true);
        }

        function respond(operation, matched) {
            if (recording !== operation || !isOpen) return;
            recording = undefined;
            operation.controller.abort();
            cleanRecording(operation);
            showMic();
            const target = operation.target;
            onTarget(target.id, matched ? 'match' : 'tap');
            const label = target.title || target.label;
            onStatus(matched ? text.matched.replace('%s', () => label) : label, matched);
            const reply = matched ? [yesUrl, target.introductionUrl || target.audioUrl] : [target.audioUrl];
            playSequence(reply, epoch, true);
        }

        async function evaluate(operation) {
            if (recording !== operation) return;
            release(operation.stream);
            operation.stream = undefined;
            const blob = new Blob(operation.chunks, {type: operation.recorder.mimeType || operation.chunks[0]?.type || ''});
            if (!blob.size) {
                respond(operation, false);
                return;
            }
            try {
                if (!await operation.prepared || recording !== operation) {
                    respond(operation, false);
                    return;
                }
                const result = await speech().match(blob, getTargets(), {
                    signal: operation.controller.signal, expectedId: operation.target.id,
                });
                respond(operation, result?.id === operation.target.id && ['right', 'close'].includes(result.grade));
            } catch (_) {
                respond(operation, false);
            }
        }

        function stopHold() {
            const operation = recording;
            if (!operation || operation.phase === 'matching') return;
            clearTimeout(operation.timer);
            if (operation.phase !== 'recording') {
                respond(operation, false);
                return;
            }
            operation.phase = 'matching';
            operation.resultTimer = setTimeout(() => respond(operation, false), MATCH_LIMIT_MS);
            showMic();
            try { operation.recorder.stop(); } catch (_) { respond(operation, false); }
        }

        async function capture(operation, stream) {
            try {
                stream ||= await navigator.mediaDevices.getUserMedia({audio: true});
                if (recording !== operation) {
                    release(stream);
                    return;
                }
                hadPermission = true;
                operation.stream = stream;
                operation.recorder = new MediaRecorder(stream);
                operation.recorder.addEventListener('dataavailable', event => {
                    if (event.data.size && recording === operation) operation.chunks.push(event.data);
                });
                operation.stopped = () => evaluate(operation);
                operation.recorder.addEventListener('stop', operation.stopped, {once: true});
                operation.recorder.addEventListener('error', () => respond(operation, false), {once: true});
                operation.recorder.start();
                operation.phase = 'recording';
                operation.timer = setTimeout(stopHold, RECORD_LIMIT_MS);
                showMic();
            } catch (_) {
                if (recording === operation) {
                    hadPermission = false;
                    respond(operation, false);
                }
            }
        }

        function startHold(target, stream) {
            if (!isOpen || !sceneReady || offer?.state !== 'ready' || (!micAllowed() && !stream)
                || !target?.recording_ipa) return false;
            interrupt();
            unlockPlayback();
            const operation = {
                phase: 'starting', target, chunks: [], controller: new AbortController(),
                prepared: speech().prepare().then(() => true, () => false),
            };
            recording = operation;
            showMic();
            capture(operation, stream);
            return true;
        }

        async function askPermission(target) {
            interrupt();
            unlockPlayback();
            const request = {};
            waitingForPermission = request;
            showMic();
            try {
                const stream = await navigator.mediaDevices.getUserMedia({audio: true});
                if (waitingForPermission !== request) {
                    release(stream);
                    return;
                }
                waitingForPermission = undefined;
                hadPermission = true;
                if (target && startHold(target, stream)) return;
                release(stream);
            } catch (_) {
                if (waitingForPermission !== request) return;
                waitingForPermission = undefined;
                hadPermission = false;
                onStatus(text.micDenied);
            }
            showMic();
            scheduleIdle();
        }

        async function downloadModel() {
            interrupt();
            unlockPlayback();
            const task = {};
            modelTask = task;
            showMic();
            try {
                await speech().prepare(progress => {
                    if (modelTask !== task) return;
                    task.progress = progress;
                    showMic();
                }, {download: true});
                if (modelTask === task) offer = {state: 'ready'};
            } catch (_) {
                if (modelTask === task) onStatus(text.modelUnavailable);
            } finally {
                if (modelTask === task) {
                    modelTask = undefined;
                    showMic();
                    scheduleIdle();
                }
            }
        }

        async function checkAvailability(ticket) {
            if (!speech() || typeof MediaRecorder !== 'function' || !navigator.mediaDevices?.getUserMedia) return;
            try {
                const checked = await speech().availability();
                if (session !== ticket) return;
                offer = checked;
                showMic();
            } catch (_) { /* Listening stays available. */ }
            try {
                const status = await navigator.permissions?.query({name: 'microphone'});
                if (status && session === ticket) {
                    permissionStatus?.removeEventListener('change', showMic);
                    permissionStatus = status;
                    permissionStatus.addEventListener('change', showMic);
                    showMic();
                }
            } catch (_) { /* Older browsers use the last successful permission in this page. */ }
        }

        return {
            open() {
                isOpen = true;
                unlockPlayback();
                checkAvailability(++session);
            },
            sceneChanged() {
                interrupt();
                tapIntroductions.clear();
                lastQuestion = undefined;
                sceneReady = true;
                scheduleIdle();
            },
            selectTarget,
            startHold: target => startHold(target),
            stopHold,
            activity() {
                interrupt();
                scheduleIdle();
            },
            cancel() {
                interrupt();
                sceneReady = false;
            },
            resume() {
                sceneReady = true;
                scheduleIdle();
            },
            close() {
                isOpen = false;
                sceneReady = false;
                modelTask = undefined;
                session += 1;
                permissionStatus?.removeEventListener('change', showMic);
                interrupt();
                audio.removeAttribute('src');
                audio.load();
            },
            speak(target) {
                if (recording) stopHold();
                else if (offer?.state === 'download' && !modelTask) downloadModel();
                else if (offer?.state === 'ready' && !waitingForPermission) {
                    if (!micAllowed()) askPermission(target);
                    else if (target) startHold(target);
                    else onStatus(text.listen);
                }
            },
        };
    }

    window.LLToolsBusyPicturesAudio = {create};
})();
