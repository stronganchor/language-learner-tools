(function () {
    'use strict';

    const mount = document.getElementById('ll-gender-game');
    const config = window.llGenderGameConfig;
    if (!mount || !config) return;

    const t = config.i18n;
    const variants = ['sentence', 'picture', 'text'];
    const iconPaths = {
        back: 'm12 5-7 7 7 7M5 12h15',
        audio: 'M4 9v6h4l5 4V5L8 9H4Zm12 0a4 4 0 0 1 0 6m2.5-8a7 7 0 0 1 0 10',
        play: 'm9 5 11 7-11 7z',
        check: 'm5 12 4 4L19 6',
        next: 'M4 12h15m-6-6 6 6-6 6'
    };

    function element(tag, className = '', text = '') {
        const node = document.createElement(tag);
        node.className = className;
        if (text) node.textContent = text;
        return node;
    }

    function icon(name) {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(ns, 'path');
        path.setAttribute('d', iconPaths[name]);
        svg.append(path);
        return svg;
    }

    function button(label, className, key, action, glyph, iconOnly = false) {
        const node = element('button', className);
        node.type = 'button';
        node.dataset[key] = '';
        if (glyph) node.append(icon(glyph));
        if (iconOnly) node.setAttribute('aria-label', label);
        else node.append(document.createTextNode(label));
        node.addEventListener('click', action);
        return node;
    }

    function shuffle(items) {
        const result = items.slice();
        for (let i = result.length - 1; i > 0; i -= 1) {
            const j = Math.floor(Math.random() * (i + 1));
            [result[i], result[j]] = [result[j], result[i]];
        }
        return result;
    }

    function hasRecordings(item) {
        return item && ['masculine', 'feminine'].includes(item.gender) && item.wordId && item.frame
            && item.image && item.isolation && item.sentence && item.nounClip && item.agreementClip
            && item.sentenceText && item.alternateText;
    }

    const items = (Array.isArray(config.items) ? config.items : []).filter(hasRecordings);
    function matchingFoils(target) {
        return items.filter(item => item.frame === target.frame && item.gender !== target.gender && item.wordId !== target.wordId);
    }

    const shell = element('div', 'll-gender-game__shell');
    const header = element('header', 'll-gender-game__header');
    const title = element('h1', 'll-gender-game__title', t.title);
    const back = element('a', 'll-gender-game__back');
    back.href = config.backUrl;
    back.setAttribute('aria-label', t.back);
    back.append(icon('back'));
    header.append(back, title);
    const stage = element('div', 'll-gender-game__stage');
    const audioStatus = element('p', 'll-gender-game__audio-status');
    audioStatus.setAttribute('role', 'status');
    shell.append(header, stage, audioStatus);
    mount.replaceChildren(shell);

    // Keep the same audio element through the session, including consecutive clips on iOS.
    const audio = new Audio();
    audio.preload = 'none';
    let playback = null;
    let deck = [];
    let roundIndex = 0;

    function stopAudio() {
        if (playback?.control) playback.control.setAttribute('aria-pressed', 'false');
        playback = null;
        audio.pause();
    }

    function showAudioError(sequence) {
        if (sequence !== playback) return;
        stopAudio();
        audioStatus.textContent = t.audioError;
    }

    function playNext(sequence) {
        if (sequence !== playback) return;
        const url = sequence.urls.shift();
        if (!url) {
            stopAudio();
            return;
        }
        audio.src = url;
        audio.play()?.catch(() => showAudioError(sequence));
    }

    function listen(urls, control) {
        stopAudio();
        audioStatus.textContent = '';
        playback = {urls: urls.slice(), control};
        control?.setAttribute('aria-pressed', 'true');
        playNext(playback);
    }

    audio.addEventListener('ended', () => { if (playback) playNext(playback); });
    audio.addEventListener('error', () => { if (playback) showAudioError(playback); });
    window.addEventListener('pagehide', stopAudio);
    document.addEventListener('visibilitychange', () => { if (document.hidden) stopAudio(); });

    function audioButton(label, key, className, urls, iconOnly = false) {
        const control = button(label, className, key, () => listen(urls, control), 'audio', iconOnly);
        control.setAttribute('aria-pressed', 'false');
        return control;
    }

    function image(src, label = '') {
        const picture = element('img', 'll-gender-game__image');
        picture.src = src;
        picture.alt = label;
        picture.loading = 'eager';
        picture.decoding = 'async';
        picture.draggable = false;
        return picture;
    }

    function start() {
        const eligible = shuffle(items.filter(item => matchingFoils(item).length));
        const seen = new Set();
        deck = eligible.filter(item => {
            if (seen.has(item.wordId)) return false;
            seen.add(item.wordId);
            return true;
        });
        roundIndex = 0;
        renderRound();
    }

    function renderRound() {
        const target = deck[roundIndex];
        const foil = shuffle(matchingFoils(target))[0];
        const variant = variants[roundIndex % variants.length];
        const hints = {sentence: t.chooseSentence, picture: t.choosePicture, text: t.chooseText};
        const round = element('section', 'll-gender-game__round');
        round.dataset.llGenderRound = variant;
        const heading = element('h2', 'll-gender-game__instruction', hints[variant]);
        heading.id = 'll-gender-game-instruction';
        heading.tabIndex = -1;
        round.setAttribute('aria-labelledby', heading.id);

        const progress = element('progress', 'll-gender-game__progress');
        progress.max = deck.length;
        progress.value = roundIndex + 1;
        progress.setAttribute('aria-label', t.progress.replace('{current}', roundIndex + 1).replace('{total}', deck.length));
        const prompt = element('div', 'll-gender-game__prompt');
        const controls = element('div', 'll-gender-game__prompt-controls');
        if (variant !== 'picture') {
            prompt.append(image(target.image));
            controls.append(audioButton(t.isolation, 'llGenderIsolation', 'll-gender-game__listen', [target.isolation], variant === 'sentence'));
        }
        if (variant !== 'sentence') {
            const muted = variant === 'picture' ? target.nounClip : target.agreementClip;
            controls.append(audioButton(t.listen, 'llGenderClue', 'll-gender-game__listen ll-gender-game__clue', [muted]));
        }
        prompt.append(controls);

        const choices = element('div', 'll-gender-game__choices');
        const feedback = element('div', 'll-gender-game__feedback');
        feedback.dataset.llGenderFeedback = '';
        feedback.hidden = true;
        const message = element('p', 'll-gender-game__message');
        message.setAttribute('role', 'status');
        const replay = audioButton(t.replay, 'llGenderReplay', 'll-gender-game__listen', [target.sentence]);
        const next = button(t.next, 'll-gender-game__primary', 'llGenderNext', () => { if (answered) advance(); }, 'next');
        next.hidden = true;
        feedback.append(message, replay, next);
        const answers = shuffle([{item: target, correct: true}, {item: foil, correct: false}]);
        let answered = false;

        function select(panel, correct) {
            if (answered) return;
            feedback.hidden = false;
            feedback.dataset.result = correct ? 'correct' : 'model';
            message.textContent = correct ? t.correct : t.model;
            panel.classList.toggle('is-correct', correct);
            if (correct) {
                answered = true;
                choices.querySelectorAll('[data-ll-gender-select]').forEach(choice => { choice.disabled = true; });
                next.hidden = false;
                next.focus({preventScroll: true});
            }
            listen([target.sentence], replay);
        }

        answers.forEach(({item, correct}, index) => {
            const panel = element('div', 'll-gender-game__option');
            panel.dataset.llGenderOption = '';
            const optionNumber = String(index + 1);
            const choiceLabel = `${t.choose} ${optionNumber}`;
            const choose = () => select(panel, correct);
            if (variant === 'sentence') {
                panel.append(audioButton(`${t.listen} ${optionNumber}`, 'llGenderPreview', 'll-gender-game__option-audio', [item.nounClip], true));
                panel.append(button(choiceLabel, 'll-gender-game__choose', 'llGenderSelect', choose));
            } else if (variant === 'picture') {
                const imageChoice = button(choiceLabel, 'll-gender-game__choose-image', 'llGenderSelect', choose);
                imageChoice.replaceChildren(image(item.image));
                imageChoice.setAttribute('aria-label', choiceLabel);
                panel.append(imageChoice, audioButton(`${t.isolation} ${optionNumber}`, 'llGenderPreview', 'll-gender-game__listen', [item.isolation], true));
            } else {
                const line = correct ? target.sentenceText : target.alternateText;
                panel.append(button(line, 'll-gender-game__choose-text', 'llGenderSelect', choose));
            }
            choices.append(panel);
        });

        round.append(progress, heading, prompt, choices, feedback);
        stage.replaceChildren(round);
        heading.focus({preventScroll: true});
        if (variant === 'picture') listen([target.nounClip], controls.querySelector('[data-ll-gender-clue]'));
        else if (variant === 'text') listen([target.isolation, target.agreementClip]);
        else listen([target.isolation], controls.firstElementChild);
    }

    function advance() {
        stopAudio();
        roundIndex += 1;
        if (roundIndex < deck.length) {
            renderRound();
            return;
        }
        const results = element('section', 'll-gender-game__splash');
        results.dataset.llGenderResults = '';
        results.append(icon('check'), element('h2', '', t.complete), button(t.playAgain, 'll-gender-game__primary', 'llGenderStart', start, 'play'));
        stage.replaceChildren(results);
        results.querySelector('button').focus({preventScroll: true});
    }

    const ready = element('div', 'll-gender-game__splash');
    if (new Set(items.filter(item => matchingFoils(item).length).map(item => item.wordId)).size >= variants.length) {
        ready.append(icon('audio'), button(t.start, 'll-gender-game__primary', 'llGenderStart', start, 'play'));
    } else ready.append(element('p', '', t.unavailable));
    stage.append(ready);
})();
