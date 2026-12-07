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
    const glowFilterId = 'll-picture-parts-contour-glow';
    const glowColors = {learn: '#ffedb9', correct: '#ffdf83', incorrect: '#ff866a'};
    const audio = new Audio();
    const visited = new Set();
    let activity;
    let currentView;
    let overlay;
    let totalWords = 0;
    let speech;
    let playbackRequest = 0;
    let opener;
    let highlighted;
    let glowLayer;
    let glowTimer;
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
    const progress = element('span', 'progress');
    const close = button('close', i18n.close, () => dialog.close(), 'm6 6 12 12M18 6 6 18');
    close.setAttribute('autofocus', '');
    header.append(title, progress, close);

    const viewSelector = element('div', 'views');
    viewSelector.setAttribute('role', 'group');
    if (i18n.views) viewSelector.setAttribute('aria-label', i18n.views);

    const controls = element('div', 'controls');
    const cue = element('div', 'cue');
    const instruction = element('span', 'instruction', i18n.practiceInstruction);
    const prompt = element('strong', 'prompt');
    prompt.setAttribute('role', 'status');
    prompt.tabIndex = -1;
    cue.append(instruction, prompt);
    const listen = button('listen', i18n.listen, playCurrentWord, 'M11 5 6 9H3v6h3l5 4zM15 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14');
    listen.hidden = true;
    controls.append(cue, listen);

    const scene = element('div', 'scene');

    const feedback = element('div', 'feedback');
    const status = element('p', 'status');
    status.setAttribute('role', 'status');
    const retryImage = button('retry-image', i18n.retryImage || i18n.retry, () => {
        close.focus();
        showView(currentView);
    });
    retryImage.hidden = true;
    const replay = button('replay', i18n.replay, () => {
        close.focus();
        start(activity, 'practice');
    });
    replay.hidden = true;
    feedback.append(status, retryImage, replay);

    const panel = element('div', 'panel');
    panel.append(header, viewSelector, controls, scene, feedback);
    dialog.append(panel);

    function canSpeak() {
        return !!(activity.speechLang && window.SpeechSynthesisUtterance && window.speechSynthesis);
    }

    function canPlay(region) {
        return !!(region?.audioUrl || (region && canSpeak()));
    }

    function stopAudio() {
        playbackRequest += 1;
        audio.pause();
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

    function setWord(region) {
        word = region;
        const practice = dialog.dataset.mode === 'practice';
        instruction.hidden = !practice || !region;
        prompt.textContent = region ? region.label : (practice ? '' : i18n.learnInstruction);
        const lang = activity.lang || activity.speechLang;
        if (region && lang) prompt.lang = lang;
        else prompt.removeAttribute('lang');
        listen.hidden = !canPlay(region);
    }

    function setProgress(value) {
        progress.textContent = i18n.progress.replace(/%([12])\$d/g, (_, index) => index === '1' ? value : totalWords);
    }

    function setFeedback(message, state) {
        status.textContent = message;
        status.dataset.feedback = state;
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
            setFeedback('', '');
            playCurrentWord();
        } else {
            stopAudio();
            setFeedback(i18n.complete, 'correct');
            replay.hidden = false;
            if (overlay.contains(document.activeElement)) replay.focus();
            overlay.setAttribute('hidden', '');
        }
    }

    function showView(view) {
        if (view === currentView && scene.dataset.imageState !== 'error') return false;
        const restoreHotspotFocus = overlay?.contains(document.activeElement);
        clearHighlight();
        currentView = view;
        const practice = dialog.dataset.mode === 'practice';
        const lang = activity.lang || activity.speechLang;
        for (const control of viewSelector.children) {
            control.setAttribute('aria-pressed', String(control.dataset.viewId === view.id));
        }
        retryImage.hidden = true;
        setFeedback('', '');
        scene.dataset.imageState = 'loading';
        scene.style.setProperty('--ll-picture-parts-aspect', view.width / view.height);
        const image = element('img', 'image');
        image.alt = '';
        image.width = view.width;
        image.height = view.height;
        image.draggable = false;
        image.addEventListener('load', () => {
            if (image.parentElement === scene) scene.dataset.imageState = 'ready';
        });
        image.addEventListener('error', () => {
            if (image.parentElement !== scene) return;
            scene.dataset.imageState = 'error';
            setFeedback(i18n.imageError, 'incorrect');
            retryImage.hidden = false;
        });
        overlay = svgElement('svg', {
            class: 'll-picture-parts__overlay', viewBox: `0 0 ${view.width} ${view.height}`,
        });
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
            path.addEventListener('click', () => chooseRegion(region, path));
            path.addEventListener('keydown', event => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                if (!event.repeat) chooseRegion(region, path);
            });
            overlay.append(path);
        }
        scene.replaceChildren(image, overlay);
        if (restoreHotspotFocus) prompt.focus();
        image.src = view.imageUrl;
        return true;
    }

    function chooseRegion(region, path) {
        if (!dialog.open || path.ownerSVGElement !== overlay || scene.dataset.imageState !== 'ready' || nextTimer !== undefined) return;
        if (dialog.dataset.mode === 'learn') {
            visited.add(region.id);
            setProgress(visited.size);
            highlight(region, path, 'learn');
            setWord(region);
            playCurrentWord();
            return;
        }
        if (!word) return;
        if (region !== word && !word.acceptHits?.includes(region.id)) {
            highlight(region, path, 'incorrect');
            setFeedback(i18n.retry, 'incorrect');
            return;
        }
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
                const control = button('view', view.title, () => {
                    if (!showView(view)) return;
                    stopAudio();
                    setWord();
                });
                control.dataset.viewId = view.id;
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
        opener = launcher;
        title.textContent = selectedActivity.title;
        dialog.showModal();
        start(selectedActivity, mode);
    });

    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        window.clearTimeout(nextTimer);
        nextTimer = undefined;
        stopAudio();
        clearHighlight();
        opener?.focus();
        opener = undefined;
    });
})();
