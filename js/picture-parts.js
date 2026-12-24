(() => {
    'use strict';

    const config = window.LLToolsPictureParts;
    const dialog = document.querySelector('[data-ll-picture-parts-dialog]');
    if (!config || typeof dialog?.showModal !== 'function') return;

    const {i18n} = config;
    // Older cached Games markup can still contain the original single-picture payload.
    const activities = config.activities ?? (config.regions?.length ? {tree: {...config, views: [config]}} : {});
    const svgNamespace = 'http://www.w3.org/2000/svg';
    const advanceDelay = 850;
    const loadingDelay = 160;
    const imageTimeout = 15000;
    const glowFilterId = 'll-picture-parts-contour-glow';
    const glowColors = {learn: '#ffedb9', correct: '#ffdf83', incorrect: '#ff866a'};
    const audio = new Audio();
    const missAudio = config.incorrectAudioUrl ? new Audio() : null;
    if (missAudio) {
        missAudio.preload = 'none';
        missAudio.src = config.incorrectAudioUrl;
    }
    const visited = new Set();
    const regionPaths = new Map();
    let fullscreenPending = false;
    let zoomed = false;
    let zoomDrag;
    let ignoreClickUntil = 0;
    let activity;
    let currentView;
    let overlay;
    let practicePath;
    let totalWords = 0;
    let speech;
    let playbackRequest = 0;
    let opener;
    let highlighted;
    let glowLayer;
    let glowTimer;
    let loadingTimer;
    let imageDeadline;
    let word;
    let questions = [];
    let questionIndex = 0;
    let nextTimer;

    function element(tag, name, text) {
        const node = document.createElement(tag);
        node.className = 'll-picture-parts__' + name;
        if (text) node.textContent = text;
        return node;
    }

    function svgElement(tag, attributes) {
        const node = document.createElementNS(svgNamespace, tag);
        for (const [name, value] of Object.entries(attributes)) node.setAttribute(name, value);
        return node;
    }

    function button(name, label, action, iconPath) {
        const node = element('button', name, iconPath ? '' : label);
        node.classList.add('ll-picture-parts__button');
        node.type = 'button';
        node.addEventListener('click', action);
        if (iconPath) {
            node.setAttribute('aria-label', label);
            node.append(svgElement('svg', {
                viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor',
                'stroke-width': 1.8, 'stroke-linecap': 'round', 'stroke-linejoin': 'round',
                'aria-hidden': 'true', focusable: 'false',
            }));
            node.firstChild.append(svgElement('path', {d: iconPath}));
        }
        return node;
    }

    const header = element('header', 'header');
    const title = element('h2', 'title');
    title.id = 'll-picture-parts-title';
    dialog.setAttribute('aria-labelledby', title.id);
    const progress = element('progress', 'progress');
    const close = button('close', i18n.close, () => dialog.close(), 'm6 6 12 12M18 6 6 18');
    close.setAttribute('autofocus', '');

    const viewSelector = element('div', 'views');
    viewSelector.setAttribute('role', 'group');
    if (i18n.views) viewSelector.setAttribute('aria-label', i18n.views);

    const prompt = element('strong', 'prompt');
    prompt.setAttribute('role', 'status');
    prompt.tabIndex = -1;
    const listen = button('listen', i18n.listen, playCurrentWord, 'M11 5 6 9H3v6h3l5 4zM15 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14');
    listen.hidden = true;
    header.append(title, listen, progress, close);

    const scene = element('div', 'scene');
    const artwork = element('div', 'artwork');
    scene.append(artwork);
    const zoomInIcon = 'M20 20l-4.4-4.4M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0ZM7.5 10.5h6m-3-3v6';
    const zoomOutIcon = 'M20 20l-4.4-4.4M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0ZM7.5 10.5h6';
    const zoom = button('zoom', i18n.zoom, () => {
        setZoom(!zoomed);
        sizeArtwork(true);
    }, zoomInIcon);
    zoom.hidden = !i18n.zoom;

    const feedback = element('div', 'feedback');
    const status = element('p', 'status');
    status.setAttribute('role', 'status');
    const loader = element('span', 'loader');
    loader.setAttribute('aria-hidden', 'true');
    loader.hidden = true;
    const retryImage = button('retry-image', i18n.retryImage || i18n.retry, () => {
        close.focus();
        showView(currentView);
    }, 'M19 7v5h-5M19 12a7 7 0 1 0-2 5');
    retryImage.hidden = true;
    const replay = button('replay', i18n.replay, () => {
        close.focus();
        start(activity, 'practice');
    }, 'M19 7v5h-5M19 12a7 7 0 1 0-2 5');
    replay.hidden = true;
    feedback.append(status, loader, retryImage, replay);

    const panel = element('div', 'panel');
    panel.append(header, scene, viewSelector, zoom, prompt, feedback);
    dialog.append(panel);

    // Fullscreen is requested on a wrapper because a dialog cannot be the fullscreen element.
    const shell = element('div', 'shell');
    dialog.before(shell);
    shell.append(dialog);

    function setZoom(value) {
        zoomed = value;
        scene.dataset.zoomed = String(value);
        scene.tabIndex = value ? 0 : -1;
        zoom.setAttribute('aria-pressed', String(value));
        if (i18n.zoom) zoom.querySelector('path').setAttribute('d', value ? zoomOutIcon : zoomInIcon);
    }

    function sizeArtwork(recenter = false) {
        if (!currentView || !dialog.open) return;
        const {width, height} = currentView;
        const fit = Math.min(scene.clientWidth / width, scene.clientHeight / height);
        const scale = fit * (zoomed ? 2 : 1);
        artwork.style.width = (width * scale) + 'px';
        artwork.style.height = (height * scale) + 'px';
        if (recenter) {
            scene.scrollLeft = (scene.scrollWidth - scene.clientWidth) / 2;
            scene.scrollTop = (scene.scrollHeight - scene.clientHeight) / 2;
        }
    }

    const sceneResize = new ResizeObserver(() => sizeArtwork(true));
    sceneResize.observe(scene);

    async function exitFullscreen() {
        if (document.fullscreenElement !== shell) return;
        try {
            await document.exitFullscreen();
        } catch (_) { /* Fullscreen may already be exiting. */ }
    }

    async function enterFullscreen() {
        if (fullscreenPending || document.fullscreenElement || !shell.requestFullscreen) return;
        fullscreenPending = true;
        try {
            await shell.requestFullscreen({navigationUI: 'hide'});
            if (!dialog.open) await exitFullscreen();
        } catch (_) { /* The dialog already fills the available viewport. */ }
        finally { fullscreenPending = false; }
    }

    scene.addEventListener('pointerdown', event => {
        // Touch panning is native scrolling. Mouse dragging offers the same affordance.
        if (!zoomed || event.pointerType !== 'mouse' || event.button !== 0) return;
        zoomDrag = {x: event.clientX, y: event.clientY, left: scene.scrollLeft, top: scene.scrollTop};
    });
    scene.addEventListener('pointermove', event => {
        if (!zoomDrag || event.pointerType !== 'mouse' || !(event.buttons & 1)) return;
        const x = zoomDrag.x - event.clientX;
        const y = zoomDrag.y - event.clientY;
        if (!zoomDrag.active && Math.hypot(x, y) < 5) return;
        if (!zoomDrag.active) {
            zoomDrag.active = true;
            scene.setPointerCapture(event.pointerId);
        }
        scene.scrollLeft = zoomDrag.left + x;
        scene.scrollTop = zoomDrag.top + y;
    });
    function endZoomDrag() {
        if (zoomDrag?.active) ignoreClickUntil = performance.now() + 200;
        zoomDrag = undefined;
    }
    scene.addEventListener('pointerup', endZoomDrag);
    scene.addEventListener('pointercancel', endZoomDrag);
    scene.addEventListener('click', event => {
        if (performance.now() < ignoreClickUntil) {
            event.stopPropagation();
        } else if (!event.target.closest('[data-region-id]') && nextTimer === undefined) {
            playCurrentWord();
        }
    }, true);
    scene.addEventListener('keydown', event => {
        if (event.target === scene && event.key === ' ') {
            event.preventDefault();
            if (nextTimer === undefined) playCurrentWord();
        }
    });

    function canSpeak(selectedActivity = activity) {
        return !!(selectedActivity?.speechLang && window.SpeechSynthesisUtterance && window.speechSynthesis);
    }

    function canPlay(region, selectedActivity) {
        return !!(region?.audioUrl || (region && canSpeak(selectedActivity)));
    }

    function stopAudio() {
        playbackRequest += 1;
        audio.pause();
        missAudio?.pause();
        if (speech) {
            speech = undefined;
            window.speechSynthesis.cancel();
        }
    }

    function speak(region) {
        if (!canSpeak()) return;
        const utterance = new SpeechSynthesisUtterance(region.label);
        utterance.lang = activity.speechLang;
        const finish = () => {
            if (speech === utterance) speech = undefined;
        };
        utterance.addEventListener('end', finish);
        utterance.addEventListener('error', finish);
        speech = utterance;
        window.speechSynthesis.speak(utterance);
    }

    function playCurrentWord() {
        if (!canPlay(word)) return;
        stopAudio();
        const region = word;
        if (!region.audioUrl) {
            speak(region);
            return;
        }
        const request = playbackRequest;
        if (audio.getAttribute('src') !== region.audioUrl) audio.src = region.audioUrl;
        audio.currentTime = 0;
        audio.play().catch(() => {
            if (request === playbackRequest) speak(region);
        });
    }

    function playMissSound() {
        if (!missAudio) return;
        stopAudio();
        missAudio.currentTime = 0;
        missAudio.play().catch(() => {});
    }

    function setWord(region) {
        word = region;
        practicePath = undefined;
        const practice = dialog.dataset.mode === 'practice';
        prompt.textContent = region ? region.label : (practice ? '' : i18n.learnInstruction);
        const lang = activity.lang || activity.speechLang;
        if (region && lang) prompt.lang = lang;
        else prompt.removeAttribute('lang');
        listen.hidden = !canPlay(region);
    }

    function setProgress(value) {
        progress.max = totalWords || 1;
        progress.value = value;
        progress.setAttribute('aria-label', i18n.progress.replace(/%([12])\$d/g, (_, index) => index === '1' ? value : totalWords));
    }

    function setFeedback(message, state) {
        status.textContent = message;
        status.dataset.feedback = state;
    }

    function clearImageLoading() {
        window.clearTimeout(loadingTimer);
        window.clearTimeout(imageDeadline);
        loader.hidden = true;
        scene.removeAttribute('aria-busy');
    }

    function clearHighlight() {
        window.clearTimeout(glowTimer);
        glowLayer?.remove();
        glowLayer = undefined;
        highlighted?.removeAttribute('data-feedback');
        highlighted = undefined;
    }

    function highlight(region, path, state) {
        clearHighlight();
        highlighted = path;
        path.dataset.feedback = state;
        const match = state === 'correct';
        const duration = match ? advanceDelay : 1000;
        glowLayer = svgElement('svg', {
            class: 'll-picture-parts__glow', 'aria-hidden': 'true', focusable: 'false',
        });
        glowLayer.style.setProperty('--ll-picture-parts-glow-duration', duration + 'ms');
        const filter = svgElement('filter', {
            id: glowFilterId, filterUnits: 'userSpaceOnUse', x: '0', y: '0', width: '100%', height: '100%',
            'color-interpolation-filters': 'sRGB',
        });
        // Match the Busy Pictures blend of inner and outer light in CSS pixels.
        const edgeFade = svgElement('feComponentTransfer', {});
        edgeFade.append(svgElement('feFuncA', {
            type: 'table', tableValues: '0 0 0 0 0 .01 .04 .12 .27 .42 .50 .48 .42 .35 .28 .21 .15 .10 .055 .02 0',
        }));
        filter.append(
            svgElement('feGaussianBlur', {in: 'SourceAlpha', stdDeviation: 2}),
            svgElement('feComposite', {in2: 'SourceAlpha', operator: 'over', result: 'silhouette'}),
            svgElement('feMorphology', {in: 'SourceAlpha', operator: 'dilate', radius: match ? 5 : 3}),
            svgElement('feGaussianBlur', {stdDeviation: match ? 10 : 7}),
            svgElement('feComposite', {in2: 'silhouette', operator: 'out', result: 'outer'}),
            svgElement('feGaussianBlur', {in: 'SourceAlpha', stdDeviation: match ? 10 : 8}),
            edgeFade,
            svgElement('feComposite', {in2: 'silhouette', operator: 'in'}),
            svgElement('feComposite', {in2: 'outer', operator: 'arithmetic', k2: 1, k3: 1, result: 'glowMask'}),
            svgElement('feFlood', {'flood-color': glowColors[state]}),
            svgElement('feComposite', {in2: 'glowMask', operator: 'in'})
        );
        const light = svgElement('g', {filter: 'url(#' + glowFilterId + ')'});
        const drawing = svgElement('svg', {viewBox: overlay.getAttribute('viewBox'), focusable: 'false'});
        drawing.append(svgElement('path', {d: region.highlightPath || region.path, 'fill-rule': 'evenodd'}));
        light.append(drawing);
        glowLayer.append(filter, light);
        overlay.before(glowLayer);
        glowTimer = window.setTimeout(clearHighlight, duration);
    }

    function nextQuestion() {
        const target = questions[questionIndex];
        clearHighlight();
        setWord(target?.region);
        if (target) {
            showView(target.view);
            practicePath = regionPaths.get(word.id);
            setFeedback('', '');
            playCurrentWord();
        } else {
            stopAudio();
            setFeedback(i18n.complete, 'correct');
            replay.hidden = false;
            if (overlay?.contains(document.activeElement)) replay.focus();
            overlay?.setAttribute('hidden', '');
        }
    }

    function showView(view) {
        if (view === currentView && scene.dataset.imageState !== 'error') return false;
        const restoreHotspotFocus = overlay?.contains(document.activeElement);
        clearHighlight();
        clearImageLoading();
        currentView = view;
        setZoom(false);
        endZoomDrag();
        const practice = dialog.dataset.mode === 'practice';
        const lang = activity.lang || activity.speechLang;
        for (const control of viewSelector.children) {
            control.setAttribute('aria-pressed', String(control.dataset.viewId === view.id));
        }
        retryImage.hidden = true;
        setFeedback('', '');
        scene.dataset.imageState = 'loading';
        scene.setAttribute('aria-busy', 'true');
        const image = element('img', 'image');
        image.alt = '';
        image.width = view.width;
        image.height = view.height;
        image.draggable = false;
        const isActiveImage = () => dialog.open && image.parentElement === artwork;
        image.addEventListener('load', () => {
            if (!isActiveImage()) return;
            clearImageLoading();
            scene.dataset.imageState = 'ready';
            setFeedback('', '');
        });
        function failImage() {
            if (!isActiveImage() || scene.dataset.imageState !== 'loading') return;
            clearImageLoading();
            // Detach first so a late response cannot replace the retry state.
            image.remove();
            image.removeAttribute('src');
            scene.dataset.imageState = 'error';
            setFeedback(i18n.imageError, 'incorrect');
            retryImage.hidden = false;
        }
        image.addEventListener('error', failImage);
        overlay = svgElement('svg', {
            class: 'll-picture-parts__overlay', viewBox: `0 0 ${view.width} ${view.height}`,
        });
        regionPaths.clear();
        for (const [index, region] of view.regions.entries()) {
            const label = practice
                ? region.keyboardLabel || i18n.regionLabel.replace(/%(?:1\$)?d/, index + 1)
                : region.label;
            const path = svgElement('path', {
                class: 'll-picture-parts__region', d: region.path, role: 'button', tabindex: 0,
                'vector-effect': 'non-scaling-stroke', 'fill-rule': 'evenodd',
                'data-region-id': region.id, 'aria-label': label,
            });
            if (!practice && lang) path.setAttribute('lang', lang);
            if (region.hitStroke > 0) {
                path.style.setProperty('--ll-picture-parts-hit-stroke', region.hitStroke + 'px');
                path.classList.add('ll-picture-parts__region--hit-stroke');
            }
            path.addEventListener('click', event => chooseHit(region, path, event));
            path.addEventListener('keydown', event => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                if (!event.repeat) chooseRegion(region, path);
            });
            overlay.append(path);
            regionPaths.set(region.id, path);
        }
        artwork.replaceChildren(image, overlay);
        practicePath = practice && word ? regionPaths.get(word.id) : undefined;
        sizeArtwork(true);
        if (restoreHotspotFocus) prompt.focus();
        loadingTimer = window.setTimeout(() => {
            if (!isActiveImage() || scene.dataset.imageState !== 'loading') return;
            loader.hidden = false;
            setFeedback(i18n.loadingImage || '', '');
        }, loadingDelay);
        imageDeadline = window.setTimeout(failImage, imageTimeout);
        image.src = view.imageUrl;
        return true;
    }

    function chooseHit(region, path, event) {
        const expected = practicePath;
        if (event.detail > 0 && expected && expected !== path && expected.isPointInFill) {
            const transform = expected.getScreenCTM();
            if (transform) {
                const point = new DOMPoint(event.clientX, event.clientY).matrixTransform(transform.inverse());
                if (expected.isPointInFill(point) || (word.hitStroke > 0 && expected.isPointInStroke?.(point))) {
                    chooseRegion(word, expected);
                    return;
                }
            }
        }
        chooseRegion(region, path);
    }

    function chooseRegion(region, path) {
        if (!dialog.open || path.ownerSVGElement !== overlay || scene.dataset.imageState !== 'ready' || nextTimer !== undefined) return;
        if (dialog.dataset.mode === 'learn') {
            visited.add(region.id);
            setProgress(visited.size);
            highlight(region, path, 'learn');
            setWord(region);
            if (canPlay(region)) playCurrentWord();
            else stopAudio();
            return;
        }
        if (!word) return;
        if (region !== word && !word.acceptHits?.includes(region.id)) {
            if (word.silentMiss === true) return;
            highlight(region, path, 'incorrect');
            setFeedback(i18n.retry, 'incorrect');
            playMissSound();
            return;
        }
        missAudio?.pause();
        highlight(region, path, 'correct');
        setFeedback(i18n.correct, 'correct');
        questionIndex += 1;
        setProgress(questionIndex);
        nextTimer = window.setTimeout(() => {
            nextTimer = undefined;
            if (dialog.open) nextQuestion();
        }, advanceDelay);
    }

    function start(selectedActivity, mode) {
        window.clearTimeout(nextTimer);
        nextTimer = undefined;
        ignoreClickUntil = 0;
        stopAudio();
        activity = selectedActivity;
        currentView = undefined;
        dialog.dataset.mode = mode;
        replay.hidden = true;
        visited.clear();
        const views = activity.views.filter(view => view.regions?.length);
        const targets = new Map();
        for (const view of views) {
            for (const region of view.regions) {
                if (mode === 'practice' && !canPlay(region)) continue;
                if (!targets.has(region.id)) targets.set(region.id, {view, region});
            }
        }
        totalWords = targets.size;
        setProgress(0);

        const showViewButtons = mode === 'learn' && views.length > 1;
        viewSelector.hidden = !showViewButtons;
        viewSelector.replaceChildren();
        if (showViewButtons) {
            for (const view of views) {
                const control = button('view', '', () => {
                    if (!showView(view)) return;
                    stopAudio();
                    setWord();
                });
                control.dataset.viewId = view.id;
                control.setAttribute('aria-label', view.title);
                const thumbnail = element('img', 'thumbnail');
                thumbnail.src = view.imageUrl;
                thumbnail.alt = '';
                thumbnail.loading = 'lazy';
                thumbnail.decoding = 'async';
                control.append(thumbnail);
                viewSelector.append(control);
            }
        }
        if (mode === 'practice') {
            questions = [...targets.values()];
            for (let index = questions.length - 1; index > 0; index -= 1) {
                const other = Math.floor(Math.random() * (index + 1));
                [questions[index], questions[other]] = [questions[other], questions[index]];
            }
            questionIndex = 0;
            nextQuestion();
        } else {
            setWord();
            showView(views[0]);
        }
    }

    document.addEventListener('click', event => {
        const launcher = event.target.closest?.('[data-ll-picture-parts-launch]');
        const mode = launcher?.dataset.llPicturePartsLaunch;
        if ((mode !== 'learn' && mode !== 'practice') || dialog.open) return;
        const selectedActivity = activities[launcher.dataset.llPicturePartsActivity || 'tree'];
        if (!selectedActivity?.views?.some(view => view.regions?.length)) return;
        if (mode === 'practice' && !selectedActivity.views.some(view => view.regions?.some(region => canPlay(region, selectedActivity)))) {
            launcher.disabled = true;
            return;
        }
        opener = launcher;
        title.textContent = selectedActivity.title;
        dialog.showModal();
        start(selectedActivity, mode);
        enterFullscreen();
    });

    dialog.addEventListener('close', async () => {
        if (dialog.open) return;
        window.clearTimeout(nextTimer);
        nextTimer = undefined;
        stopAudio();
        clearHighlight();
        clearImageLoading();
        scene.removeAttribute('data-image-state');
        setFeedback('', '');
        endZoomDrag();
        const launcher = opener;
        opener = undefined;
        await exitFullscreen();
        if (!dialog.open) launcher?.focus();
    });
})();
