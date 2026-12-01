(() => {
    'use strict';

    const config = window.llToolsBusyPictures;
    const launchers = [...document.querySelectorAll('[data-ll-busy-pictures-open]')];
    if (!config?.scenes?.length || !launchers.length || typeof HTMLDialogElement === 'undefined') {
        return;
    }

    const {scenes, text} = config;
    const audio = new Audio();
    audio.preload = 'none';
    const silentClip = 'data:audio/wav;base64,UklGRnQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YVAAAACAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgA==';

    function element(tag, className, content) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (content) node.textContent = content;
        return node;
    }

    function button(label, className, onClick) {
        const control = element('button', className, label);
        control.type = 'button';
        control.addEventListener('click', onClick);
        return control;
    }

    function arrow(glyph, label, onClick) {
        const control = button(glyph, 'll-busy-control ll-busy-arrow', onClick);
        control.setAttribute('aria-label', label);
        return control;
    }

    const dialog = element('dialog', 'll-busy-dialog');
    dialog.setAttribute('aria-labelledby', 'll-busy-dialog-heading');
    const header = element('header', 'll-busy-header');
    const heading = element('h2', 'll-busy-heading', text.title);
    heading.id = 'll-busy-dialog-heading';
    const close = arrow('×', text.close, () => closeGame());
    header.append(heading, close);

    const navigation = element('div', 'll-busy-navigation');
    const chooser = element('select', 'll-busy-chooser');
    chooser.setAttribute('aria-label', text.scenes);
    for (const scene of scenes) {
        const option = element('option', '', scene.title);
        option.value = scene.id;
        chooser.append(option);
    }
    const previous = arrow('‹', text.previous, () => showScene(sceneIndex - 1));
    const next = arrow('›', text.next, () => showScene(sceneIndex + 1));
    chooser.addEventListener('change', () => showScene(chooser.selectedIndex));
    navigation.append(previous, chooser, next);
    navigation.hidden = scenes.length < 2;

    const frame = element('div', 'll-busy-frame');
    const controls = element('div', 'll-busy-controls');
    const speak = button(text.say, 'll-busy-control ll-busy-speak', handleSpeech);
    speak.hidden = true;
    const replay = button(text.replay, 'll-busy-control ll-busy-replay', () => {
        cancelSpeech();
        if (selected) playTarget(selected, selectionMatch);
    });
    replay.disabled = true;
    controls.append(speak, replay);
    const status = element('p', 'll-busy-status', text.listen);
    status.setAttribute('role', 'status');
    status.setAttribute('aria-atomic', 'true');
    dialog.append(header, navigation, frame, controls, status);
    (launchers[0].closest('.ll-wordset-games-page') || document.body).append(dialog);

    let sceneIndex = 0;
    let session = 0;
    let startingControl;
    let selected;
    let selectionMatch;
    let playbackVersion = 0;
    let playbackPrimed = false;
    let offer;
    let activeSpeech;
    let modelTask;
    let activeButtons = new Map();
    let history = {seen: [], last: ''};
    const storageKey = config.rotationKey ? 'll-tools:busy-pictures:' + config.rotationKey : '';

    function pickScene() {
        if (storageKey) {
            try {
                const saved = JSON.parse(localStorage.getItem(storageKey));
                if (Array.isArray(saved?.seen)) history = saved;
            } catch (_) { /* Use session history when storage is unavailable. */ }
        }
        const ids = new Set(scenes.map(scene => scene.id));
        let seen = history.seen.filter(id => ids.has(id));
        let choices = scenes.filter(scene => !seen.includes(scene.id));
        if (!choices.length) {
            seen = [];
            choices = scenes.length > 1 ? scenes.filter(scene => scene.id !== history.last) : scenes;
        }
        const highestCount = Math.max(...choices.map(scene => scene.learnedCount || 0));
        const preferred = choices.filter(scene => (scene.learnedCount || 0) === highestCount);
        const pick = preferred[Math.floor(Math.random() * preferred.length)];
        history = {seen: [...seen, pick.id], last: pick.id};
        if (storageKey) {
            try {
                localStorage.setItem(storageKey, JSON.stringify(history));
            } catch (_) { /* The in-memory rotation still advances. */ }
        }
        return scenes.indexOf(pick);
    }

    function sayStatus(message, isMatch = false) {
        status.textContent = message;
        status.classList.toggle('ll-busy-status--matched', isMatch);
    }

    function stopAudio() {
        playbackVersion += 1;
        audio.pause();
        audio.removeAttribute('src');
        audio.load();
    }

    function primeSpokenReplay() {
        if (playbackPrimed) return;
        // Reuse this audio element after asynchronous recognition, including on iOS.
        audio.src = silentClip;
        audio.play().then(() => { playbackPrimed = true; }).catch(() => {});
    }

    function playTarget(target, isMatch = false) {
        if (target !== selected) activeButtons.get(selected?.id)?.classList.remove('is-selected', 'is-matched');
        const control = activeButtons.get(target.id);
        control?.classList.add('is-selected');
        control?.classList.toggle('is-matched', isMatch);
        selected = target;
        selectionMatch = isMatch;
        replay.disabled = false;
        const word = target.title || target.label;
        const message = isMatch ? text.matched.replace('%s', () => word) : word;
        sayStatus(message, isMatch);
        stopAudio();
        audio.src = target.audioUrl;
        const version = playbackVersion;
        audio.play().then(() => { playbackPrimed = true; }).catch(() => {
            if (version === playbackVersion) sayStatus(message + ' ' + text.audioFailed, isMatch);
        });
    }

    function showScene(index) {
        cancelSpeech();
        stopAudio();
        selected = undefined;
        replay.disabled = true;
        activeButtons = new Map();
        sceneIndex = (index + scenes.length) % scenes.length;
        chooser.selectedIndex = sceneIndex;
        const scene = scenes[sceneIndex];
        frame.dataset.sceneId = scene.id;
        const picture = element('img', 'll-busy-image');
        picture.alt = scene.title;
        picture.width = scene.width;
        picture.height = scene.height;
        picture.decoding = 'async';
        const overlay = element('div', 'll-busy-hotspots');
        const loading = element('div', 'll-busy-picture-status', text.loading);
        overlay.hidden = true;
        frame.style.setProperty('--ll-busy-ratio', String(scene.width / scene.height));
        frame.replaceChildren(picture, overlay, loading);

        for (const target of scene.targets) {
            const hotspot = button('', 'll-busy-target', () => {
                cancelSpeech();
                playTarget(target);
            });
            hotspot.setAttribute('aria-label', target.label);
            const [left, top, width, height] = target.box;
            Object.assign(hotspot.style, {
                left: left + '%', top: top + '%', width: width + '%', height: height + '%',
            });
            activeButtons.set(target.id, hotspot);
            overlay.append(hotspot);
        }
        picture.addEventListener('load', () => {
            loading.hidden = true;
            overlay.hidden = false;
        });
        picture.addEventListener('error', () => {
            if (!picture.isConnected) return;
            loading.replaceChildren(
                element('span', '', text.imageFailed),
                button(text.tryAgain, 'll-busy-control', () => showScene(sceneIndex)),
            );
        });
        picture.src = scene.imageUrl;
        sayStatus(text.listen);
        updateSpeakButton();
    }

    function updateSpeakButton() {
        const phase = activeSpeech?.phase;
        const hasSpeechTargets = scenes[sceneIndex].targets.some(target => target.recording_ipa);
        speak.hidden = !hasSpeechTargets || !offer || offer.state === 'unavailable';
        speak.disabled = Boolean(modelTask || (phase && phase !== 'recording'));
        speak.toggleAttribute('data-recording', phase === 'recording');
        if (phase === 'recording') {
            speak.textContent = text.stop;
        } else if (offer?.state === 'download') {
            const size = offer.downloadBytes > 0
                ? new Intl.NumberFormat(document.documentElement.lang || undefined, {
                    style: 'unit', unit: 'megabyte', unitDisplay: 'short',
                }).format(Math.ceil(offer.downloadBytes / 1000000))
                : '';
            speak.textContent = size ? text.download.replace('%s', () => size) : text.downloadWithoutSize;
        } else {
            speak.textContent = text.say;
        }
    }

    function releaseCapture(operation) {
        clearTimeout(operation.recordTimeout);
        operation.stream?.getTracks().forEach(track => track.stop());
        operation.stream = undefined;
    }

    function cancelSpeech() {
        const operation = activeSpeech;
        if (!operation) return;
        activeSpeech = undefined;
        operation.controller.abort();
        clearTimeout(operation.matchTimeout);
        try {
            if (operation.recorder && operation.recorder.state !== 'inactive') operation.recorder.stop();
        } catch (_) {
            // The recorder may have ended on its own during cancellation.
        } finally {
            releaseCapture(operation);
        }
        updateSpeakButton();
    }

    function closeGame() {
        session += 1;
        cancelSpeech();
        stopAudio();
        modelTask = undefined;
        offer = undefined;
        if (dialog.open) dialog.close();
        startingControl?.focus();
        startingControl = undefined;
    }

    function normalSpeechSupported() {
        return window.LLToolsBusyPicturesSpeech
            && typeof window.MediaRecorder === 'function'
            && typeof navigator.mediaDevices?.getUserMedia === 'function';
    }

    async function checkAvailability(sessionId) {
        if (!normalSpeechSupported()) return;
        let result;
        try {
            result = await window.LLToolsBusyPicturesSpeech.availability();
        } catch (_) {
            result = {state: 'unavailable'};
        }
        if (session !== sessionId) return;
        offer = result;
        updateSpeakButton();
    }

    async function offerDownload() {
        const task = {};
        modelTask = task;
        sayStatus(text.downloading);
        updateSpeakButton();
        try {
            await window.LLToolsBusyPicturesSpeech.prepare((progress) => {
                if (modelTask !== task) return;
                const percentage = Number.isFinite(progress)
                    ? new Intl.NumberFormat(document.documentElement.lang || undefined, {style: 'percent'}).format(progress)
                    : '';
                sayStatus(percentage ? text.downloading + ' ' + percentage : text.downloading);
            }, {download: true});
            if (modelTask !== task) return;
            offer = {state: 'ready'};
            sayStatus(text.listen);
        } catch (_) {
            if (modelTask === task) sayStatus(text.modelUnavailable);
        } finally {
            if (modelTask === task) {
                modelTask = undefined;
                updateSpeakButton();
            }
        }
    }

    function finishRecording(operation) {
        if (activeSpeech !== operation || operation.phase !== 'recording') return;
        operation.phase = 'matching';
        try {
            operation.recorder.stop();
        } catch (_) {
            cancelSpeech();
            sayStatus(text.microphoneUnavailable);
            return;
        }
        releaseCapture(operation);
        sayStatus(text.recognizing);
        updateSpeakButton();
    }

    async function recognize(operation, chunks) {
        if (activeSpeech !== operation) return;
        const {signal} = operation.controller;
        const targets = scenes[sceneIndex].targets;
        const speechTargets = targets.filter(target => target.recording_ipa);
        const recording = new Blob(chunks, {type: operation.recorder.mimeType || chunks[0]?.type || ''});
        operation.matchTimeout = setTimeout(() => {
            if (activeSpeech !== operation) return;
            cancelSpeech();
            sayStatus(text.noMatch);
        }, 20000);
        try {
            const result = recording.size && speechTargets.length
                ? await window.LLToolsBusyPicturesSpeech.match(recording, speechTargets, {signal})
                : null;
            if (activeSpeech !== operation) return;
            const target = speechTargets.find(item => item.id === result?.id);
            if (target) playTarget(target, true);
            else sayStatus(text.noMatch);
        } catch (_) {
            if (activeSpeech === operation) sayStatus(text.noMatch);
        } finally {
            if (activeSpeech === operation) cancelSpeech();
        }
    }

    async function startRecording() {
        const operation = {phase: 'preparing', controller: new AbortController()};
        activeSpeech = operation;
        sayStatus(text.preparing);
        updateSpeakButton();
        try {
            await window.LLToolsBusyPicturesSpeech.prepare();
        } catch (_) {
            if (activeSpeech === operation) {
                cancelSpeech();
                sayStatus(text.modelUnavailable);
                checkAvailability(session);
            }
            return;
        }
        if (activeSpeech !== operation) return;
        sayStatus(text.permission);
        try {
            const stream = await navigator.mediaDevices.getUserMedia({audio: true});
            if (activeSpeech !== operation) {
                stream.getTracks().forEach(track => track.stop());
                return;
            }
            operation.stream = stream;
            const recorder = new MediaRecorder(stream);
            operation.recorder = recorder;
            const chunks = [];
            recorder.addEventListener('dataavailable', event => {
                if (event.data.size && activeSpeech === operation) chunks.push(event.data);
            });
            recorder.addEventListener('stop', () => recognize(operation, chunks), {once: true});
            recorder.addEventListener('error', () => {
                if (activeSpeech !== operation) return;
                cancelSpeech();
                sayStatus(text.microphoneUnavailable);
            }, {once: true});
            recorder.start();
            operation.phase = 'recording';
            operation.recordTimeout = setTimeout(() => finishRecording(operation), 15000);
            sayStatus(text.recording);
            updateSpeakButton();
        } catch (_) {
            if (activeSpeech !== operation) return;
            cancelSpeech();
            sayStatus(text.microphoneUnavailable);
        }
    }

    function handleSpeech() {
        if (activeSpeech?.phase === 'recording') {
            finishRecording(activeSpeech);
        } else if (!activeSpeech && !modelTask && offer?.state === 'download') {
            offerDownload();
        } else if (!activeSpeech && !modelTask && offer?.state === 'ready') {
            stopAudio();
            primeSpokenReplay();
            startRecording();
        }
    }

    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        closeGame();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && dialog.open) {
            stopAudio();
            cancelSpeech();
            sayStatus(text.listen);
        }
    });
    window.addEventListener('pagehide', () => {
        if (dialog.open) closeGame();
    });

    for (const launcher of launchers) {
        launcher.addEventListener('click', () => {
            if (dialog.open) return;
            startingControl = launcher;
            dialog.showModal();
            showScene(pickScene());
            checkAvailability(++session);
        });
    }
})();
