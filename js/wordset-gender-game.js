(function () {
    'use strict';

    const mount = document.getElementById('ll-gender-game');
    const config = window.llGenderGameConfig;
    if (!mount || !config) return;

    const t = config.i18n;
    const variants = ['sentence', 'picture', 'text'];
    const audioTimeoutMs = 9000;
    const iconPaths = {
        back: 'm12 5-7 7 7 7M5 12h15',
        audio: 'M4 9v6h4l5 4V5L8 9H4Zm12 0a4 4 0 0 1 0 6m2.5-8a7 7 0 0 1 0 10',
        play: 'm8.5 5 11 7-11 7z',
        check: 'M5.5 12.6l3.8 3.8 9-9',
        next: 'M4 12h15m-6-6 6 6-6 6',
        repeat: 'M19 10a7 7 0 1 0-1 7M19 4v6h-6',
        transcript: 'M5 3h10l4 4v14H5V3Zm10 0v5h4M8 12h8m-8 4h6'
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
        if (name === 'play') svg.classList.add('ll-gender-game__play-glyph');
        const path = document.createElementNS(ns, 'path');
        path.setAttribute('d', iconPaths[name]);
        svg.append(path);
        return svg;
    }

    function button(label, className, key, action, glyph) {
        const node = element('button', className);
        node.type = 'button';
        node.dataset[key] = '';
        node.setAttribute('aria-label', label);
        node.title = label;
        if (glyph) node.append(icon(glyph));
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
            && item.agreementChoice && item.alternateAgreementChoice && item.sentenceText && item.alternateText;
    }

    const items = (Array.isArray(config.items) ? config.items : []).filter(hasRecordings);
    function matchingFoils(target) {
        return items.filter(item => item.frame === target.frame && item.gender !== target.gender && item.wordId !== target.wordId);
    }

    const shell = element('div', 'll-gender-game__shell');
    const header = element('header', 'll-gender-game__header');
    const title = element('h1', 'll-gender-game__sr', t.title);
    const back = element('a', 'll-gender-game__back');
    back.href = config.backUrl;
    back.setAttribute('aria-label', t.back);
    back.append(icon('back'));
    header.append(back, title);
    const stage = element('div', 'll-gender-game__stage');
    const audioStatus = element('p', 'll-gender-game__sr');
    audioStatus.setAttribute('role', 'status');
    const audioRetry = button(t.audioError, 'll-gender-game__control ll-gender-game__audio-retry', 'llGenderAudioRetry', () => {
        if (failedPlayback) listen(failedPlayback.clips, failedPlayback.onComplete);
    }, 'repeat');
    audioRetry.hidden = true;
    shell.append(header, stage, audioRetry, audioStatus);
    mount.replaceChildren(shell);

    // Keep the same audio element through the session, including consecutive clips on iOS.
    const audio = new Audio();
    audio.preload = 'none';
    let playback = null;
    let failedPlayback = null;
    let audioTimeout = 0;
    let deck = [];
    let roundIndex = 0;

    function stopAudio() {
        if (playback?.control) playback.control.setAttribute('aria-pressed', 'false');
        window.clearTimeout(audioTimeout);
        playback = null;
        audio.pause();
    }

    function showAudioError(sequence) {
        if (sequence !== playback) return;
        failedPlayback = {clips: [sequence.current, ...sequence.clips], onComplete: sequence.onComplete};
        stopAudio();
        audioRetry.hidden = false;
        audioStatus.textContent = t.audioError;
    }

    function playNext(sequence) {
        if (sequence !== playback) return;
        const clip = sequence.clips.shift();
        if (!clip) {
            stopAudio();
            sequence.onComplete?.();
            return;
        }
        sequence.control?.setAttribute('aria-pressed', 'false');
        sequence.current = clip;
        sequence.control = clip.control;
        clip.control?.setAttribute('aria-pressed', 'true');
        audio.src = clip.url;
        window.clearTimeout(audioTimeout);
        audioTimeout = window.setTimeout(() => showAudioError(sequence), audioTimeoutMs);
        audio.play()?.catch(() => showAudioError(sequence));
    }

    function listen(clips, onComplete) {
        stopAudio();
        failedPlayback = null;
        audioRetry.hidden = true;
        audioStatus.textContent = '';
        playback = {clips: clips.slice(), onComplete};
        playNext(playback);
    }

    audio.addEventListener('ended', () => { if (playback) playNext(playback); });
    audio.addEventListener('error', () => { if (playback) showAudioError(playback); });
    window.addEventListener('pagehide', stopAudio);
    document.addEventListener('visibilitychange', () => { if (document.hidden) stopAudio(); });

    function audioButton(label, key, className, url, withWave = false, gap = false) {
        const control = button(label, 'll-gender-game__control ' + className, key, () => listen([{url, control}]), 'audio');
        control.setAttribute('aria-pressed', 'false');
        if (withWave) {
            const wave = element('span', 'll-gender-game__wave');
            wave.setAttribute('aria-hidden', 'true');
            for (const height of [28, 52, 84, 64, 100, 70, 42]) {
                const bar = element('i');
                const isGap = gap && height === 64;
                if (isGap) bar.className = 'll-gender-game__gap';
                bar.style.setProperty('--ll-gender-bar-height', (isGap ? 84 : height) + '%');
                wave.append(bar);
            }
            control.append(wave);
        }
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

    function start(autoplay = false) {
        const eligible = shuffle(items.filter(item => matchingFoils(item).length));
        const seen = new Set();
        deck = eligible.filter(item => {
            if (seen.has(item.wordId)) return false;
            seen.add(item.wordId);
            return true;
        });
        roundIndex = 0;
        renderRound(autoplay);
    }

    function renderRound(autoplay = true) {
        const target = deck[roundIndex];
        const foil = shuffle(matchingFoils(target))[0];
        const variant = variants[roundIndex % variants.length];
        const opening = roundIndex === 0;
        const hints = {sentence: t.chooseSentence, picture: t.choosePicture, text: t.chooseText};
        const round = element('section', 'll-gender-game__round');
        round.dataset.llGenderRound = variant;
        const heading = element('h2', 'll-gender-game__sr', hints[variant]);
        heading.id = 'll-gender-game-instruction';
        heading.tabIndex = -1;
        round.setAttribute('aria-labelledby', heading.id);

        const progress = element('progress', 'll-gender-game__progress');
        progress.max = deck.length;
        progress.value = roundIndex;
        progress.setAttribute('aria-label', t.progress.replace('{current}', roundIndex + 1).replace('{total}', deck.length));
        const prompt = element('div', 'll-gender-game__prompt');
        const controls = element('div', 'll-gender-game__prompt-controls');
        const choices = element('div', 'll-gender-game__choices');
        choices.id = 'll-gender-game-choices';
        choices.hidden = opening;
        let isolation;
        let clue;
        let finishOpening;
        if (opening) {
            const caption = element('span', 'll-gender-game__opening-caption', t.listen);
            const playBadge = element('span', 'll-gender-game__opening-badge');
            playBadge.append(icon('play'), caption);
            finishOpening = () => {
                if (!choices.hidden) return;
                choices.hidden = false;
                caption.hidden = true;
                isolation.setAttribute('aria-label', t.isolation);
                isolation.title = t.isolation;
                isolation.removeAttribute('aria-controls');
                isolation.removeAttribute('aria-expanded');
                audioStatus.textContent = t.chooseSentence;
            };
            isolation = button(t.listen, 'll-gender-game__opening-prompt', 'llGenderIsolation', () => {
                listen([{url: target.isolation, control: isolation}], finishOpening);
            });
            isolation.setAttribute('aria-pressed', 'false');
            isolation.setAttribute('aria-controls', choices.id);
            isolation.setAttribute('aria-expanded', 'false');
            isolation.append(image(target.image), playBadge);
            prompt.append(isolation);
        } else if (variant !== 'picture') {
            prompt.append(image(target.image));
            isolation = audioButton(t.isolation, 'llGenderIsolation', '', target.isolation);
            controls.append(isolation);
        }
        if (variant !== 'sentence') {
            const muted = variant === 'picture' ? target.nounClip : target.agreementClip;
            clue = audioButton(t.listen, 'llGenderClue', 'll-gender-game__clue', muted, true, true);
            controls.append(clue);
        }
        if (controls.childElementCount) prompt.append(controls);

        const feedback = element('div', 'll-gender-game__feedback');
        feedback.dataset.llGenderFeedback = '';
        feedback.hidden = true;
        const message = element('p', 'll-gender-game__sr');
        message.setAttribute('role', 'status');
        const badge = element('span', 'll-gender-game__feedback-icon');
        badge.setAttribute('aria-hidden', 'true');
        const replay = audioButton(t.replay, 'llGenderReplay', '', target.sentence);
        const next = button(t.next, 'll-gender-game__control ll-gender-game__primary', 'llGenderNext', () => { if (answered) advance(); }, 'next');
        next.hidden = true;
        feedback.append(message, badge, replay, next);
        const answers = shuffle([{item: target, correct: true}, {item: foil, correct: false}]);
        let answered = false;

        if (variant === 'text') {
            const toggle = button(t.transcript, 'll-gender-game__control ll-gender-game__transcript', 'llGenderTranscript', () => {
                const revealed = toggle.getAttribute('aria-expanded') === 'true';
                toggle.setAttribute('aria-expanded', String(!revealed));
                choices.querySelectorAll('[data-ll-gender-line]').forEach(line => { line.hidden = revealed; });
            }, 'transcript');
            toggle.setAttribute('aria-controls', choices.id);
            toggle.setAttribute('aria-expanded', 'false');
            controls.append(toggle);
        }

        function select(panel, correct) {
            if (answered) return;
            feedback.hidden = false;
            feedback.dataset.result = correct ? 'correct' : 'model';
            message.textContent = correct ? t.correct : t.model;
            badge.replaceChildren(icon(correct ? 'check' : 'repeat'));
            choices.querySelector('.is-missed')?.classList.remove('is-missed');
            panel.classList.toggle('is-correct', correct);
            panel.classList.toggle('is-missed', !correct);
            if (correct) {
                answered = true;
                progress.value = roundIndex + 1;
                choices.querySelectorAll('[data-ll-gender-select]').forEach(choice => { choice.disabled = true; });
                next.hidden = false;
                next.focus({preventScroll: true});
            }
            listen([{url: target.sentence, control: replay}]);
        }

        answers.forEach(({item, correct}, index) => {
            const panel = element('div', 'll-gender-game__option');
            panel.dataset.llGenderOption = '';
            const optionNumber = String(index + 1);
            const choiceLabel = `${t.choose} ${optionNumber}`;
            const choose = () => select(panel, correct);
            if (variant === 'picture') {
                const imageChoice = button(choiceLabel, 'll-gender-game__control ll-gender-game__choose-image', 'llGenderSelect', choose);
                imageChoice.append(image(item.image));
                panel.append(imageChoice, audioButton(`${t.isolation} ${optionNumber}`, 'llGenderPreview', '', item.isolation));
            } else {
                const choiceAudio = variant === 'sentence' ? item.nounClip
                    : (correct ? target.agreementChoice : target.alternateAgreementChoice);
                const preview = audioButton(`${t.listen} ${optionNumber}`, 'llGenderPreview', 'll-gender-game__option-audio', choiceAudio, true, variant === 'sentence');
                const selectOption = button(choiceLabel, 'll-gender-game__control ll-gender-game__choose', 'llGenderSelect', choose, 'check');
                selectOption.disabled = opening;
                preview.addEventListener('click', () => {
                    choices.querySelector('.is-previewed')?.classList.remove('is-previewed');
                    panel.classList.add('is-previewed');
                    if (!answered) selectOption.disabled = false;
                });
                panel.append(preview, selectOption);
                if (variant === 'text') {
                    const line = element('p', 'll-gender-game__line', correct ? target.sentenceText : target.alternateText);
                    line.lang = 'zza';
                    line.hidden = true;
                    line.dataset.llGenderLine = '';
                    panel.append(line);
                }
            }
            choices.append(panel);
        });

        round.append(progress, heading, prompt, choices, feedback);
        stage.replaceChildren(round);
        if (!autoplay) return;
        heading.focus({preventScroll: true});
        if (variant === 'picture') listen([{url: target.nounClip, control: clue}]);
        else if (variant === 'text') listen([{url: target.isolation, control: isolation}, {url: target.agreementClip, control: clue}]);
        else listen([{url: target.isolation, control: isolation}], finishOpening);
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
        results.append(icon('check'), element('h2', 'll-gender-game__sr', t.complete),
            button(t.playAgain, 'll-gender-game__control ll-gender-game__primary', 'llGenderStart', () => start(true), 'repeat'));
        stage.replaceChildren(results);
        results.querySelector('button').focus({preventScroll: true});
    }

    const playable = items.filter(item => matchingFoils(item).length);
    if (new Set(playable.map(item => item.wordId)).size >= variants.length) {
        start();
    } else stage.append(element('p', 'll-gender-game__splash', t.unavailable));
})();
