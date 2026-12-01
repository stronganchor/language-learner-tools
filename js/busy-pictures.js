(() => {
    'use strict';

    const config = window.llToolsBusyPictures;
    const launchers = [...document.querySelectorAll('[data-ll-busy-pictures-open]')];
    const createAudio = window.LLToolsBusyPicturesAudio?.create;
    if (!config?.scenes?.length || !launchers.length || !createAudio || typeof HTMLDialogElement === 'undefined') return;

    const {scenes, text} = config;
    const HOLD_MS = 450;
    const MOVE_THRESHOLD = 12;
    const mobile = window.matchMedia('(pointer: coarse)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    function element(tag, className, content) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (content) node.textContent = content;
        return node;
    }

    function button(label, className, onClick) {
        const control = element('button', className);
        control.type = 'button';
        control.setAttribute('aria-label', label);
        control.addEventListener('click', onClick);
        return control;
    }

    const shell = element('div', 'll-busy-shell');
    const dialog = element('dialog', 'll-busy-dialog');
    dialog.setAttribute('aria-label', text.title);
    const world = element('div', 'll-busy-world');
    const frame = element('div', 'll-busy-frame');
    const mount = launchers[0].closest('.ll-wordset-games-page') || document.body;
    const close = button(text.close, 'll-busy-control ll-busy-close', () => closeGame());
    close.append(element('span', '', '×'));
    const micSymbol = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3M9 21h6"/></svg>';
    const mic = button(text.say, 'll-busy-control ll-busy-mic', handleMic);
    mic.innerHTML = micSymbol;
    mic.hidden = true;
    const fallbackNext = button(text.next, 'll-busy-control ll-busy-fallback-next', () => advanceScene());
    fallbackNext.append(element('span', '', '›'));
    fallbackNext.hidden = true;
    const status = element('p', 'll-busy-status', text.listen);
    status.setAttribute('role', 'status');
    status.setAttribute('aria-atomic', 'true');
    const indicator = element('div', 'll-busy-indicator');
    indicator.innerHTML = micSymbol;
    indicator.setAttribute('aria-hidden', 'true');
    const indicatorLabel = element('span', 'll-busy-indicator-label');
    indicator.append(indicatorLabel);
    indicator.hidden = true;
    const downloadPanel = element('div', 'll-busy-download');
    const downloadConfirm = button(text.downloadWithoutSize, 'll-busy-control ll-busy-download-confirm', () => {
        downloadPanel.hidden = true;
        mic.focus();
        controller.speak(selected);
    });
    const downloadDismiss = button(text.close, 'll-busy-control ll-busy-download-dismiss', () => {
        downloadPanel.hidden = true;
        mic.focus();
    });
    downloadDismiss.append(element('span', '', '×'));
    downloadPanel.append(downloadConfirm, downloadDismiss);
    downloadPanel.hidden = true;
    const notice = element('p', 'll-busy-notice');
    notice.setAttribute('aria-hidden', 'true');
    notice.hidden = true;
    world.append(frame, close, mic, fallbackNext, indicator, downloadPanel, notice, status);
    dialog.append(world);
    shell.append(dialog);
    mount.append(shell);

    let sceneIndex = 0;
    let sceneReady = false;
    let renderGeneration = 0;
    let openedBy;
    let selected;
    let activeTarget;
    let activeTargetTimer;
    let press;
    let plane;
    let backdrop;
    let exit;
    let micState;
    let noticeTimer;
    let activeButtons = new Map();
    let history = {seen: [], last: ''};
    let ownedFullscreen = false;
    let ownedOrientation = false;
    let fullscreenSession = 0;
    const storageKey = config.rotationKey ? 'll-tools:busy-pictures:' + config.rotationKey : '';

    function currentScene() {
        return scenes[sceneIndex];
    }

    const controller = createAudio({
        text,
        yesUrl: config.yesUrl,
        getTargets: () => sceneReady ? currentScene().targets : [],
        onStatus,
        onTarget: highlightTarget,
        onMicState: showMicState,
    });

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

    function clearHighlight() {
        window.clearTimeout(activeTargetTimer);
        activeTarget?.removeAttribute('data-feedback');
        activeTarget?.querySelector('.ll-busy-confetti')?.remove();
        activeTarget = undefined;
    }

    function confetti(control) {
        if (reducedMotion.matches) return;
        const sprinkles = element('span', 'll-busy-confetti');
        sprinkles.setAttribute('aria-hidden', 'true');
        const radius = Math.max(38, Math.min(120, Math.max(control.clientWidth, control.clientHeight) * 0.68));
        for (let i = 0; i < 12; i++) {
            const piece = element('i');
            const angle = Math.PI * i / 6;
            const distance = radius * (i % 2 === 0 ? 1 : 0.72);
            piece.style.setProperty('--ll-busy-confetti-x', Math.round(Math.cos(angle) * distance) + 'px');
            piece.style.setProperty('--ll-busy-confetti-y', Math.round(Math.sin(angle) * distance) + 'px');
            piece.style.setProperty('--ll-busy-confetti-color', ['#f5c745', '#a4ebad', '#64d0dc', '#ff987c'][i % 4]);
            sprinkles.append(piece);
        }
        control.append(sprinkles);
    }

    function highlightTarget(id, state) {
        clearHighlight();
        const target = activeButtons.get(id);
        if (!target) return;
        target.dataset.feedback = state;
        activeTarget = target;
        if (state === 'match') confetti(target);
        activeTargetTimer = window.setTimeout(clearHighlight, state === 'match' ? 1400 : 1200);
    }

    function showMicState(info = {}) {
        const state = info.state;
        micState = state;
        const recording = state === 'recording';
        const processing = state === 'matching' || state === 'preparing';
        mic.hidden = !state || state === 'unavailable';
        mic.disabled = processing;
        mic.toggleAttribute('data-recording', recording);
        mic.setAttribute('aria-label', state === 'download' ? text.downloadWithoutSize : info.label || (recording ? text.stop : text.say));
        mic.title = mic.getAttribute('aria-label');
        const label = recording ? text.recording : info.label || text.recognizing;
        const progress = Number.isFinite(info.progress)
            ? new Intl.NumberFormat(document.documentElement.lang || undefined, {style: 'percent'}).format(info.progress)
            : '';
        indicatorLabel.textContent = progress ? label + ' ' + progress : label;
        indicator.toggleAttribute('data-recording', recording);
        indicator.hidden = !recording && !processing;
        if (state === 'download') {
            downloadConfirm.textContent = info.label || text.downloadWithoutSize;
            downloadConfirm.setAttribute('aria-label', downloadConfirm.textContent);
        } else {
            downloadPanel.hidden = true;
        }
    }

    function handleMic() {
        if (micState !== 'download') {
            controller.speak(selected);
            return;
        }
        downloadPanel.hidden = !downloadPanel.hidden;
        if (!downloadPanel.hidden) downloadConfirm.focus();
    }

    function onStatus(message) {
        status.textContent = message;
        if (![text.micDenied, text.microphoneUnavailable, text.modelUnavailable, text.audioFailed].includes(message)) return;
        window.clearTimeout(noticeTimer);
        notice.textContent = message;
        notice.hidden = false;
        noticeTimer = window.setTimeout(() => { notice.hidden = true; }, 4000);
    }

    function setBox(control, box) {
        const [left, top, width, height] = box;
        Object.assign(control.style, {
            left: left + '%', top: top + '%', width: width + '%', height: height + '%',
        });
    }

    function boundsForScene(scene) {
        const boxes = scene.targets.map(target => target.box);
        if (scene.exit && scenes.length > 1) boxes.push(scene.exit.box);
        return {
            left: Math.min(...boxes.map(box => box[0])) / 100 * scene.width,
            top: Math.min(...boxes.map(box => box[1])) / 100 * scene.height,
            right: Math.max(...boxes.map(box => box[0] + box[2])) / 100 * scene.width,
            bottom: Math.max(...boxes.map(box => box[1] + box[3])) / 100 * scene.height,
        };
    }

    function positionAxis(visible, scaled, from, to) {
        if (scaled <= visible) return (visible - scaled) / 2;
        const min = Math.max(visible - scaled, -from);
        const max = Math.min(0, visible - to);
        return Math.max(min, Math.min(max, (visible - scaled) / 2));
    }

    function layoutScene() {
        if (!dialog.open || !plane || !frame.clientWidth || !frame.clientHeight) return;
        const scene = currentScene();
        const bounds = boundsForScene(scene);
        const width = frame.clientWidth;
        const height = frame.clientHeight;
        const cover = Math.max(width / scene.width, height / scene.height);
        // On unusually wide or narrow screens, use the largest plane that preserves every authored target.
        const scale = Math.min(cover, width / (bounds.right - bounds.left), height / (bounds.bottom - bounds.top));
        const pictureWidth = scene.width * scale;
        const pictureHeight = scene.height * scale;
        plane.style.width = pictureWidth + 'px';
        plane.style.height = pictureHeight + 'px';
        plane.style.left = positionAxis(width, pictureWidth, bounds.left * scale, bounds.right * scale) + 'px';
        plane.style.top = positionAxis(height, pictureHeight, bounds.top * scale, bounds.bottom * scale) + 'px';
        backdrop.hidden = pictureWidth >= width - 1 && pictureHeight >= height - 1;
    }

    function clearPress(cancel) {
        const previous = press;
        if (!previous) return;
        press = undefined;
        window.clearTimeout(previous.timer);
        if (!previous.holding) return;
        if (cancel) controller.activity();
        else controller.stopHold();
    }

    function addHoldEvents(control, target) {
        let suppressClick = false;
        control.addEventListener('pointerdown', event => {
            if (!event.isPrimary || event.button !== 0 || press) return;
            suppressClick = false;
            const operation = {control, pointerId: event.pointerId, x: event.clientX, y: event.clientY};
            press = operation;
            control.setPointerCapture?.(event.pointerId);
            operation.timer = window.setTimeout(() => {
                if (press !== operation) return;
                selected = target;
                operation.holding = controller.startHold(target);
                suppressClick = operation.holding;
            }, HOLD_MS);
        });
        control.addEventListener('pointermove', event => {
            if (press?.control !== control || press.pointerId !== event.pointerId) return;
            if (Math.hypot(event.clientX - press.x, event.clientY - press.y) > MOVE_THRESHOLD) {
                suppressClick = true;
                clearPress(true);
            }
        });
        control.addEventListener('pointerup', event => {
            if (press?.control === control && press.pointerId === event.pointerId) clearPress(false);
        });
        for (const eventName of ['pointercancel', 'lostpointercapture']) {
            control.addEventListener(eventName, event => {
                if (press?.control !== control || press.pointerId !== event.pointerId) return;
                suppressClick = true;
                clearPress(true);
            });
        }
        control.addEventListener('contextmenu', event => event.preventDefault());
        control.addEventListener('click', event => {
            if (suppressClick && (event.detail > 0 || event.pointerType)) return;
            selected = target;
            controller.selectTarget(target);
        });
    }

    function advanceScene(event) {
        const linked = scenes.findIndex(scene => scene.id === exit?.nextId);
        showScene(linked >= 0 && linked !== sceneIndex ? linked : (sceneIndex + 1) % scenes.length);
        if (event?.detail === 0) close.focus();
    }

    function showScene(index) {
        clearPress(true);
        controller.cancel();
        clearHighlight();
        downloadPanel.hidden = true;
        notice.hidden = true;
        sceneReady = false;
        selected = undefined;
        activeButtons = new Map();
        sceneIndex = index;
        const scene = currentScene();
        frame.dataset.sceneId = scene.id;
        exit = scene.exit;
        fallbackNext.hidden = !!exit || scenes.length < 2;

        plane = element('div', 'll-busy-plane');
        backdrop = element('img', 'll-busy-backdrop');
        backdrop.alt = '';
        backdrop.setAttribute('aria-hidden', 'true');
        const picture = element('img', 'll-busy-image');
        picture.alt = scene.title;
        picture.width = scene.width;
        picture.height = scene.height;
        picture.decoding = 'async';
        const overlay = element('div', 'll-busy-hotspots');
        overlay.hidden = true;
        const loading = element('div', 'll-busy-picture-status', text.loading);
        plane.append(picture, overlay);
        frame.replaceChildren(backdrop, plane, loading);

        for (const target of scene.targets) {
            const hotspot = element('button', 'll-busy-target');
            hotspot.type = 'button';
            hotspot.setAttribute('aria-label', target.label);
            setBox(hotspot, target.box);
            addHoldEvents(hotspot, target);
            activeButtons.set(target.id, hotspot);
            overlay.append(hotspot);
        }
        if (exit && scenes.length > 1) {
            const hotspot = button(exit.label || text.next, 'll-busy-target ll-busy-exit', advanceScene);
            setBox(hotspot, exit.box);
            overlay.prepend(hotspot);
        }

        const generation = ++renderGeneration;
        picture.addEventListener('load', () => {
            if (generation !== renderGeneration) return;
            loading.hidden = true;
            overlay.hidden = false;
            sceneReady = true;
            controller.sceneChanged();
        });
        picture.addEventListener('error', () => {
            if (generation !== renderGeneration) return;
            loading.replaceChildren(
                element('span', '', text.imageFailed),
                button(text.tryAgain, 'll-busy-control', () => showScene(sceneIndex)),
            );
        });
        status.textContent = text.listen;
        picture.src = scene.imageUrl;
        backdrop.src = scene.imageUrl;
        layoutScene();
    }

    function releaseOrientation() {
        if (!ownedOrientation) return;
        ownedOrientation = false;
        screen.orientation?.unlock?.();
    }

    function enterFullscreen(session) {
        if (!shell.requestFullscreen) return;
        shell.requestFullscreen().then(async () => {
            if (session !== fullscreenSession || !dialog.open) {
                if (document.fullscreenElement === shell) await document.exitFullscreen();
                return;
            }
            if (!mobile.matches || !screen.orientation?.lock) return;
            await screen.orientation.lock('landscape');
            ownedOrientation = true;
            if (session !== fullscreenSession || !dialog.open) releaseOrientation();
        }).catch(() => { /* The viewport-filling portrait rotation remains available. */ });
    }

    function closeGame() {
        const closedSession = ++fullscreenSession;
        renderGeneration += 1;
        sceneReady = false;
        clearPress(true);
        clearHighlight();
        window.clearTimeout(noticeTimer);
        controller.close();
        if (dialog.open) dialog.close();
        frame.replaceChildren();
        activeButtons.clear();
        plane = undefined;
        backdrop = undefined;
        releaseOrientation();
        const launcher = openedBy;
        openedBy = undefined;
        const restoreFocus = () => {
            if (fullscreenSession === closedSession) launcher?.focus();
        };
        if (document.fullscreenElement === shell) document.exitFullscreen().then(restoreFocus, restoreFocus);
        else restoreFocus();
    }

    document.addEventListener('fullscreenchange', () => {
        if (document.fullscreenElement === shell) {
            ownedFullscreen = true;
        } else if (ownedFullscreen) {
            ownedFullscreen = false;
            releaseOrientation();
            if (dialog.open) closeGame();
        }
    });
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        closeGame();
    });
    dialog.addEventListener('pointerdown', event => {
        if (event.target instanceof Element && !event.target.closest('.ll-busy-control')) controller.activity();
    });
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Tab' && micState !== 'recording') controller.activity();
    });
    document.addEventListener('visibilitychange', () => {
        if (!dialog.open) return;
        if (document.hidden) {
            clearPress(true);
            controller.cancel();
            clearHighlight();
        } else if (sceneReady) {
            controller.resume();
        }
    });
    window.addEventListener('pagehide', () => {
        if (dialog.open) closeGame();
    });
    if (typeof ResizeObserver === 'function') new ResizeObserver(layoutScene).observe(frame);
    window.addEventListener('resize', layoutScene);

    for (const launcher of launchers) {
        launcher.addEventListener('click', () => {
            if (dialog.open) return;
            openedBy = launcher;
            enterFullscreen(++fullscreenSession);
            dialog.showModal();
            showScene(pickScene());
            controller.open();
        });
    }
})();
