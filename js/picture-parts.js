(() => {
    'use strict';

    const config = window.LLToolsPictureParts;
    const dialog = document.querySelector('[data-ll-picture-parts-dialog]');
    if (!config?.regions?.length || typeof dialog?.showModal !== 'function') return;

    const {i18n, regions, speechLang} = config;
    const svgNamespace = 'http://www.w3.org/2000/svg';
    const audio = new Audio();
    const synthesis = speechLang && window.SpeechSynthesisUtterance ? window.speechSynthesis : null;
    const visited = new Set();
    let speech;
    let playbackRequest = 0;
    let opener;
    let highlighted;
    let word;
    let questions = [];
    let questionIndex = 0;
    let nextTimer;
    let cancelImageLoad;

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
    const title = element('h2', 'title', config.title);
    title.id = 'll-picture-parts-title';
    dialog.setAttribute('aria-labelledby', title.id);
    const progress = element('span', 'progress');
    const close = button('close', i18n.close, () => dialog.close(), 'm6 6 12 12M18 6 6 18');
    close.setAttribute('autofocus', '');
    header.append(title, progress, close);

    const controls = element('div', 'controls');
    const cue = element('div', 'cue');
    const instruction = element('span', 'instruction', i18n.practiceInstruction);
    const prompt = element('strong', 'prompt');
    prompt.setAttribute('role', 'status');
    cue.append(instruction, prompt);
    const listen = button('listen', i18n.listen, playCurrentWord, 'M11 5 6 9H3v6h3l5 4zM15 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14');
    listen.hidden = true;
    controls.append(cue, listen);

    const scene = element('div', 'scene');
    scene.style.setProperty('--ll-picture-parts-aspect', config.width / config.height);
    const overlay = svgElement('svg', {
        class: 'll-picture-parts__overlay', viewBox: `0 0 ${config.width} ${config.height}`,
    });

    const feedback = element('div', 'feedback');
    const status = element('p', 'status');
    status.setAttribute('role', 'status');
    const replay = button('replay', i18n.replay, () => {
        close.focus();
        start('practice');
    });
    replay.hidden = true;
    const retryImage = button('retry', i18n.retryImage, () => {
        close.focus();
        loadImage();
    });
    retryImage.hidden = true;
    feedback.append(status, replay, retryImage);

    const paths = regions.map((region, index) => {
        const path = svgElement('path', {
            class: 'll-picture-parts__region', d: region.path, role: 'button', tabindex: 0,
            'vector-effect': 'non-scaling-stroke', 'fill-rule': 'evenodd', 'data-region-id': region.id,
        });
        path.addEventListener('click', () => chooseRegion(region, path));
        path.addEventListener('keydown', event => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            if (!event.repeat) chooseRegion(region, path);
        });
        overlay.append(path);
        return {region, path, practiceLabel: region.keyboardLabel || i18n.regionLabel.replace(/%(?:1\$)?d/, index + 1)};
    });
    scene.append(overlay);
    const panel = element('div', 'panel');
    panel.append(header, controls, scene, feedback);
    dialog.append(panel);

    function canPlay(region) {
        return !!(region?.audioUrl || (region && synthesis));
    }

    function stopAudio() {
        playbackRequest += 1;
        audio.pause();
        if (speech) {
            speech = undefined;
            synthesis.cancel();
        }
    }

    function speak(region) {
        if (!synthesis) return;
        const utterance = new SpeechSynthesisUtterance(region.label);
        utterance.lang = speechLang;
        const finish = () => {
            if (speech === utterance) speech = undefined;
        };
        utterance.addEventListener('end', finish);
        utterance.addEventListener('error', finish);
        speech = utterance;
        synthesis.speak(utterance);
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
        if (region && speechLang) prompt.lang = speechLang;
        else prompt.removeAttribute('lang');
        listen.hidden = !canPlay(region);
    }

    function setProgress(value) {
        progress.textContent = i18n.progress.replace(/%([12])\$d/g, (_, index) => index === '1' ? value : regions.length);
    }

    function setFeedback(message, state) {
        status.textContent = message;
        status.dataset.feedback = state;
    }

    function highlight(path, state) {
        highlighted?.removeAttribute('data-feedback');
        highlighted = path;
        if (path) path.dataset.feedback = state;
    }

    function nextQuestion() {
        const target = questions[questionIndex];
        highlight();
        setWord(target);
        if (target) {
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

    function chooseRegion(region, path) {
        if (!dialog.open || scene.dataset.imageState !== 'ready' || nextTimer !== undefined) return;
        if (dialog.dataset.mode === 'learn') {
            visited.add(region.id);
            setProgress(visited.size);
            highlight(path, 'learn');
            setWord(region);
            playCurrentWord();
            return;
        }
        if (!word) return;
        if (region !== word) {
            highlight(path, 'incorrect');
            setFeedback(i18n.retry, 'incorrect');
            return;
        }
        highlight(path, 'correct');
        setFeedback(i18n.correct, 'correct');
        questionIndex += 1;
        setProgress(questionIndex);
        nextTimer = window.setTimeout(() => {
            nextTimer = undefined;
            if (dialog.open) nextQuestion();
        }, 850);
    }

    function start(mode) {
        window.clearTimeout(nextTimer);
        nextTimer = undefined;
        stopAudio();
        dialog.dataset.mode = mode;
        replay.hidden = true;
        overlay.removeAttribute('hidden');
        highlight();
        setFeedback('', '');
        setProgress(0);
        visited.clear();
        for (const {region, path, practiceLabel} of paths) {
            path.setAttribute('aria-label', mode === 'learn' ? region.label : practiceLabel);
            if (mode === 'learn' && speechLang) path.setAttribute('lang', speechLang);
            else path.removeAttribute('lang');
        }

        if (mode === 'practice') {
            questions = [...regions];
            for (let index = questions.length - 1; index > 0; index -= 1) {
                const other = Math.floor(Math.random() * (index + 1));
                [questions[index], questions[other]] = [questions[other], questions[index]];
            }
            questionIndex = 0;
            if (scene.dataset.imageState === 'ready') nextQuestion();
            else setWord();
        } else {
            setWord();
        }
    }

    function loadImage() {
        if (cancelImageLoad) cancelImageLoad();
        retryImage.hidden = true;
        scene.dataset.imageState = 'loading';
        scene.setAttribute('aria-busy', 'true');
        setFeedback('', '');
        const image = element('img', 'image');
        image.alt = '';
        image.width = config.width;
        image.height = config.height;
        image.draggable = false;
        scene.prepend(image);
        const loadingCue = window.setTimeout(() => setFeedback(i18n.loading, ''), 250);
        const deadline = window.setTimeout(() => finish(false), 15000);
        function clear() {
            image.onload = null;
            image.onerror = null;
            window.clearTimeout(loadingCue);
            window.clearTimeout(deadline);
            scene.removeAttribute('aria-busy');
            cancelImageLoad = undefined;
        }
        cancelImageLoad = () => {
            clear();
            image.removeAttribute('src');
            image.remove();
        };
        function finish(ready) {
            if (!ready) cancelImageLoad();
            else clear();
            scene.dataset.imageState = ready ? 'ready' : 'error';
            retryImage.hidden = ready;
            setFeedback(ready ? '' : i18n.imageError, ready ? '' : 'incorrect');
            if (ready && dialog.open && dialog.dataset.mode === 'practice') nextQuestion();
        }
        image.onload = () => finish(true);
        image.onerror = () => finish(false);
        image.src = config.imageUrl;
    }

    document.addEventListener('click', event => {
        const launcher = event.target.closest('[data-ll-picture-parts-launch]');
        const mode = launcher?.dataset.llPicturePartsLaunch;
        if ((mode !== 'learn' && mode !== 'practice') || dialog.open) return;
        opener = launcher;
        dialog.showModal();
        start(mode);
        if (scene.dataset.imageState !== 'ready') loadImage();
    });

    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        if (cancelImageLoad) cancelImageLoad();
        window.clearTimeout(nextTimer);
        nextTimer = undefined;
        stopAudio();
        opener?.focus();
        opener = undefined;
    });
})();
