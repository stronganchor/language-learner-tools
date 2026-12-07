(function () {
    'use strict';

    const mount = document.getElementById('ll-gender-game');
    const config = window.llGenderGameConfig;
    if (!mount || !config) return;

    const t = config.i18n;
    const variants = ['sentence', 'picture', 'text'];
    const audioTimeoutMs = 9000;
    const choiceGapMs = 550;
    const feedbackDwellMs = 700;
    const svgNS = 'http://www.w3.org/2000/svg';
    const iconPaths = {
        back: 'm12 5-7 7 7 7M5 12h15',
        audio: 'M4 9v6h4l5 4V5L8 9H4Zm12 0a4 4 0 0 1 0 6m2.5-8a7 7 0 0 1 0 10',
        check: 'M5.5 12.6l3.8 3.8 9-9',
        quizCheck: 'M4.5 12.5l5 5L19.5 7',
        close: 'm6 6 12 12M18 6 6 18',
        repeat: 'M19 10a7 7 0 1 0-1 7M19 4v6h-6',
        masculine: 'M14.2 9.8 20 4m-5.2 0H20v5.2m-4.2 4.2a5.9 5.9 0 1 1-11.8 0 5.9 5.9 0 0 1 11.8 0Z',
        feminine: 'M18 8.5a6 6 0 1 1-12 0 6 6 0 0 1 12 0ZM12 15v7m-3.3-3.6h6.6'
    };

    function element(tag, className = '', text = '') {
        const node = document.createElement(tag);
        node.className = className;
        if (text) node.textContent = text;
        return node;
    }

    function icon(name) {
        const svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(svgNS, 'path');
        path.setAttribute('d', iconPaths[name]);
        svg.append(path);
        return svg;
    }

    function correctMark() {
        // Match the main quiz check in flashcard/base.css, with the stroke inherited from the answer.
        const mark = icon('quizCheck');
        mark.setAttribute('viewBox', '-4 -4 32 32');
        mark.classList.add('ll-gender-game__correct-mark');
        mark.dataset.llGenderCorrectMark = '';
        const stroke = mark.firstElementChild;
        stroke.setAttribute('stroke-width', '4.3');
        const halo = stroke.cloneNode();
        halo.setAttribute('stroke', '#fff');
        halo.setAttribute('stroke-width', '6.8');
        const filter = document.createElementNS(svgNS, 'filter');
        filter.id = 'll-gender-game-check-glow';
        filter.setAttribute('filterUnits', 'userSpaceOnUse');
        filter.setAttribute('x', '-4');
        filter.setAttribute('y', '-4');
        filter.setAttribute('width', '32');
        filter.setAttribute('height', '32');
        const blur = document.createElementNS(svgNS, 'feGaussianBlur');
        blur.setAttribute('stdDeviation', '1.45');
        filter.append(blur);
        halo.setAttribute('filter', 'url(#ll-gender-game-check-glow)');
        mark.prepend(filter, halo);
        return mark;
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
    const playable = items.filter(item => matchingFoils(item).length);
    const available = new Set(playable.map(item => item.wordId)).size >= variants.length;

    const shell = element('div', 'll-gender-game__shell');
    const header = element('header', 'll-gender-game__header');
    const title = element('h1', 'll-gender-game__sr', t.title);
    title.id = 'll-gender-game-title';
    mount.setAttribute('aria-labelledby', title.id);
    const back = element('a', 'll-gender-game__back');
    back.href = config.backUrl;
    back.setAttribute('aria-label', t.close || t.back);
    back.append(icon('close'));
    header.append(back, title);
    const stage = element('div', 'll-gender-game__stage');
    const audioStatus = element('p', 'll-gender-game__sr');
    audioStatus.setAttribute('role', 'status');
    const audioRetry = button(t.retryAudio || t.audioError, 'll-gender-game__control ll-gender-game__audio-retry', 'llGenderAudioRetry', () => {
        if (failedPlayback) listen(failedPlayback.clips, failedPlayback.options);
    }, 'repeat');
    audioRetry.hidden = true;
    shell.append(header, stage, audioRetry, audioStatus);
    mount.replaceChildren(shell);

    // Safari grants sound playback to the element used on the launch tap.
    const audio = new Audio();
    audio.preload = 'none';
    let playback = null;
    let failedPlayback = null;
    let audioTimeout = 0;
    let gapTimer = 0;
    let advanceTimer = 0;
    let resumeWhenVisible = null;
    let deck = [];
    let roundIndex = 0;
    let correctCount = 0;

    function stopAudio() {
        playback?.current?.control?.setAttribute('aria-pressed', 'false');
        window.clearTimeout(audioTimeout);
        window.clearTimeout(gapTimer);
        playback = null;
        audio.pause();
    }

    function clearAudioError() {
        failedPlayback = null;
        audioRetry.hidden = true;
        audioStatus.textContent = '';
    }

    function showAudioError(sequence, clip, error) {
        if (sequence !== playback || clip !== sequence.current) return;
        if (sequence.options.skipErrors) {
            finishClip(sequence);
            return;
        }
        failedPlayback = {clips: [clip, ...sequence.clips], options: sequence.options};
        stopAudio();
        if (error?.name === 'NotAllowedError' && sequence.options.onBlocked) {
            sequence.options.onBlocked();
            return;
        }
        audioRetry.hidden = false;
        audioStatus.textContent = t.audioError;
    }

    function watchAudioProgress(sequence, clip) {
        window.clearTimeout(audioTimeout);
        audioTimeout = window.setTimeout(() => showAudioError(sequence, clip), sequence.options.timeout || audioTimeoutMs);
    }

    function playNext(sequence) {
        if (sequence !== playback) return;
        const clip = sequence.clips.shift();
        if (!clip) {
            stopAudio();
            sequence.options.onComplete?.();
            return;
        }
        sequence.current = clip;
        sequence.lastAudioTime = 0;
        clip.control?.setAttribute('aria-pressed', 'true');
        audio.src = clip.url;
        watchAudioProgress(sequence, clip);
        audio.play()?.catch(error => showAudioError(sequence, clip, error));
    }

    function finishClip(sequence) {
        window.clearTimeout(audioTimeout);
        sequence.current?.control?.setAttribute('aria-pressed', 'false');
        sequence.current = null;
        if (sequence.clips.length && sequence.options.gap) {
            gapTimer = window.setTimeout(() => playNext(sequence), sequence.options.gap);
        } else playNext(sequence);
    }

    function listen(clips, options = {}) {
        stopAudio();
        clearAudioError();
        const queued = clips.filter(clip => clip.url);
        if (document.hidden) {
            resumeWhenVisible = () => listen(queued, options);
            return;
        }
        playback = {clips: queued, options, current: null};
        playNext(playback);
    }

    audio.addEventListener('timeupdate', () => {
        if (!playback?.current || audio.currentTime <= playback.lastAudioTime) return;
        playback.lastAudioTime = audio.currentTime;
        watchAudioProgress(playback, playback.current);
    });
    audio.addEventListener('ended', () => { if (playback?.current) finishClip(playback); });
    audio.addEventListener('error', () => { if (playback?.current) showAudioError(playback, playback.current); });

    function suspend() {
        if (playback) {
            const sequence = playback;
            const remaining = sequence.current ? [sequence.current, ...sequence.clips] : sequence.clips.slice();
            resumeWhenVisible = () => listen(remaining, sequence.options);
            stopAudio();
        } else if (advanceTimer) {
            window.clearTimeout(advanceTimer);
            advanceTimer = 0;
            resumeWhenVisible = scheduleAdvance;
        }
    }

    function resume() {
        if (document.hidden || !mount.open) return;
        const action = resumeWhenVisible;
        resumeWhenVisible = null;
        action?.();
    }

    window.addEventListener('pagehide', suspend);
    window.addEventListener('pageshow', resume);
    document.addEventListener('visibilitychange', () => { if (document.hidden) suspend(); else resume(); });

    function audioButton(label, key, className, action, withWave = false, gap = false) {
        const control = button(label, 'll-gender-game__control ' + className, key, () => action(control), 'audio');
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

    function image(src) {
        const picture = element('img', 'll-gender-game__image');
        picture.src = src;
        picture.alt = '';
        picture.loading = 'eager';
        picture.decoding = 'async';
        picture.draggable = false;
        return picture;
    }

    function answerLine(text) {
        const line = element('span', 'll-gender-game__line');
        line.lang = 'zza';
        const parts = text.split('{blank}');
        parts.forEach((part, index) => {
            if (index > 0) {
                const blank = element('span', 'll-gender-game__blank');
                blank.dataset.llGenderBlank = '';
                blank.setAttribute('aria-hidden', 'true');
                line.append(blank);
            }
            line.append(document.createTextNode(part));
        });
        return line;
    }

    function genderIcon(gender) {
        const badge = element('span', 'll-gender-game__gender-icon');
        badge.setAttribute('role', 'img');
        badge.setAttribute('aria-label', t[gender] || gender);
        badge.append(icon(gender));
        return badge;
    }

    function confetti(card) {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const pieceGroup = element('span', 'll-gender-game__confetti');
        pieceGroup.dataset.llGenderConfetti = '';
        pieceGroup.setAttribute('aria-hidden', 'true');
        for (let index = 0; index < 14; index += 1) {
            const angle = index * Math.PI * 2 / 14;
            const distance = 45 + (index % 4) * 15;
            const piece = element('i');
            piece.style.setProperty('--ll-gender-confetti-x', `${Math.round(Math.cos(angle) * distance)}px`);
            piece.style.setProperty('--ll-gender-confetti-y', `${Math.round(Math.sin(angle) * distance) - 20}px`);
            piece.style.setProperty('--ll-gender-confetti-rotate', `${140 + index * 43}deg`);
            pieceGroup.append(piece);
        }
        card.append(pieceGroup);
    }

    function start(moveFocus = false) {
        const seen = new Set();
        deck = shuffle(playable).filter(item => {
            if (seen.has(item.wordId)) return false;
            seen.add(item.wordId);
            return true;
        });
        roundIndex = 0;
        correctCount = 0;
        renderRound(moveFocus);
    }

    function scheduleAdvance() {
        window.clearTimeout(advanceTimer);
        if (document.hidden) {
            resumeWhenVisible = scheduleAdvance;
            return;
        }
        advanceTimer = window.setTimeout(() => {
            advanceTimer = 0;
            advance();
        }, feedbackDwellMs);
    }

    function renderRound(moveFocus = true) {
        const target = deck[roundIndex];
        const foil = shuffle(matchingFoils(target))[0];
        const variant = variants[roundIndex % variants.length];
        const opening = roundIndex === 0;
        const round = element('section', 'll-gender-game__round');
        round.dataset.llGenderRound = variant;
        const heading = element('h2', 'll-gender-game__sr', {sentence: t.chooseSentence, picture: t.choosePicture, text: t.chooseText}[variant]);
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
        choices.hidden = true;
        const promptClips = [];
        let caption;
        if (opening) {
            const openingPhoto = button(t.isolation, 'll-gender-game__opening-prompt', 'llGenderIsolation', () => {
                if (choices.hidden) playPrompt();
                else listen(promptClips);
            });
            openingPhoto.setAttribute('aria-pressed', 'false');
            const badge = element('span', 'll-gender-game__opening-badge');
            caption = element('span', 'll-gender-game__opening-caption', t.listen);
            caption.hidden = true;
            badge.append(icon('audio'), caption);
            openingPhoto.append(image(target.image), badge);
            prompt.append(openingPhoto);
            promptClips.push({url: target.isolation, control: openingPhoto});
        } else if (variant !== 'picture') {
            prompt.append(image(target.image));
            if (variant === 'sentence') addPromptAudio(t.isolation, 'llGenderIsolation', target.isolation);
        }
        if (variant !== 'sentence') {
            addPromptAudio(t.listen, 'llGenderClue', variant === 'picture' ? target.nounClip : target.agreementClip, true);
        }
        if (controls.childElementCount) prompt.append(controls);

        const feedback = element('div', 'll-gender-game__feedback');
        feedback.dataset.llGenderFeedback = '';
        feedback.hidden = true;
        const message = element('p', 'll-gender-game__sr');
        message.setAttribute('role', 'status');
        const badge = element('span', 'll-gender-game__feedback-icon');
        badge.setAttribute('aria-hidden', 'true');
        const replay = audioButton(t.replay, 'llGenderReplay', '', control => {
            window.clearTimeout(advanceTimer);
            advanceTimer = 0;
            listen([{url: target.sentence, control}], {onComplete: scheduleAdvance, skipErrors: true});
        });
        feedback.append(message, badge, replay);
        let answered = false;
        const answers = shuffle([
            {item: target, correct: true},
            {item: foil, correct: false}
        ]).map(({item, correct}, index) => createChoice(item, correct, index));

        function addPromptAudio(label, key, url, wave = false) {
            const control = audioButton(label, key, wave ? 'll-gender-game__clue' : '', button => listen([{url, control: button}]), wave, wave);
            control.disabled = true;
            promptClips.push({url, control});
            controls.append(control);
        }

        function createChoice(item, correct, index) {
            const panel = element('div', 'll-gender-game__option');
            panel.dataset.llGenderOption = '';
            const number = index + 1;
            const gender = item.gender;
            const pick = element('label', 'll-gender-game__choose');
            const input = element('input', 'll-gender-game__radio');
            input.type = 'radio';
            input.name = 'll-gender-answer';
            input.dataset.llGenderSelect = '';
            input.setAttribute('aria-label', `${t.choose} ${number}`);
            input.disabled = true;
            input.addEventListener('change', () => { if (input.checked) select(answer); });
            const audioUrl = variant === 'sentence' ? item.nounClip
                : (variant === 'picture' ? item.isolation : (correct ? target.agreementChoice : target.alternateAgreementChoice));
            const preview = audioButton(`${variant === 'picture' ? t.isolation : t.listen} ${number}`, 'llGenderPreview',
                variant === 'picture' ? '' : 'll-gender-game__option-audio', control => listen([{url: audioUrl, control}]),
                variant !== 'picture', variant === 'sentence');
            preview.disabled = true;
            const result = element('span', 'll-gender-game__choice-result');
            result.hidden = true;
            result.setAttribute('aria-hidden', 'true');
            const genderBadge = genderIcon(gender);
            genderBadge.hidden = true;
            if (variant === 'picture') {
                pick.classList.add('ll-gender-game__choose-image');
                pick.append(image(item.image), input, genderBadge, result);
                panel.append(pick, preview);
            } else {
                const text = variant === 'sentence' ? (item.nounMaskedText || '{blank}')
                    : (correct ? target.sentenceText : target.alternateText);
                const line = answerLine(text);
                line.id = `ll-gender-game-answer-${number}`;
                input.setAttribute('aria-describedby', line.id);
                pick.append(input, line, genderBadge, result);
                panel.append(pick, preview);
            }
            choices.append(panel);
            const answer = {panel, pick, input, preview, result, genderBadge, gender, correct, audioUrl};
            return answer;
        }

        function select(chosen) {
            if (answered) return;
            answered = true;
            promptClips.forEach(clip => { clip.control.disabled = true; });
            for (const answer of answers) {
                answer.input.disabled = true;
                answer.preview.disabled = true;
                answer.panel.dataset.gender = answer.gender;
                answer.panel.dataset.revealed = '';
                answer.genderBadge.hidden = false;
                if (answer.correct || answer === chosen) {
                    answer.panel.classList.add(answer.correct ? 'is-correct' : 'is-missed');
                    if (chosen.correct) {
                        answer.pick.append(correctMark());
                    } else {
                        answer.result.append(icon(answer.correct ? 'check' : 'close'));
                        answer.result.hidden = false;
                    }
                }
            }
            feedback.hidden = false;
            feedback.dataset.result = chosen.correct ? 'correct' : 'incorrect';
            if (chosen.correct) badge.hidden = true;
            else badge.append(icon('close'));
            message.textContent = chosen.correct ? t.correct : (t.incorrect || t.model);
            replay.dataset.gender = target.gender;
            replay.dataset.revealed = '';
            const marker = genderIcon(target.gender);
            replay.append(marker);
            progress.value = roundIndex + 1;
            if (chosen.correct) {
                correctCount += 1;
                confetti(chosen.panel);
            }
            listen([
                {url: chosen.correct ? config.feedback?.correct : config.feedback?.incorrect},
                {url: target.sentence, control: replay}
            ], {onComplete: scheduleAdvance, gap: 180, skipErrors: true, timeout: 5000});
        }

        function enableAnswers() {
            promptClips.forEach(clip => { clip.control.disabled = false; });
            for (const answer of answers) {
                answer.preview.disabled = false;
                answer.input.disabled = false;
            }
            audioStatus.textContent = heading.textContent;
        }

        function showAnswers() {
            choices.hidden = false;
            if (variant === 'picture') {
                enableAnswers();
                return;
            }
            promptClips.forEach(clip => { clip.control.disabled = true; });
            listen(answers.map(answer => ({url: answer.audioUrl, control: answer.preview})),
                {gap: choiceGapMs, onComplete: enableAnswers});
        }

        function playPrompt() {
            if (caption) {
                caption.hidden = true;
                round.removeAttribute('data-ll-gender-pending');
            }
            listen(promptClips, {gap: 180, onComplete: showAnswers, onBlocked: opening ? () => {
                caption.hidden = false;
                round.dataset.llGenderPending = '';
            } : undefined});
        }

        round.append(progress, heading, prompt, choices, feedback);
        stage.replaceChildren(round);
        mount.scrollTop = 0;
        if (moveFocus) heading.focus({preventScroll: true});
        playPrompt();
    }

    function advance() {
        stopAudio();
        roundIndex += 1;
        if (roundIndex < deck.length) {
            renderRound();
            return;
        }
        clearAudioError();
        renderResults();
    }

    function renderResults() {
        const ratio = correctCount / deck.length;
        const celebrate = ratio >= 0.7;
        const titleText = ratio === 1 ? t.perfect : celebrate ? t.goodJob : t.keepPracticingTitle;
        const results = element('section', 'll-gender-game__results');
        results.dataset.llGenderResults = '';
        const heading = element('h2', 'll-gender-game__results-title', titleText || t.complete);
        heading.id = 'll-gender-game-results-title';
        heading.tabIndex = -1;
        results.setAttribute('aria-labelledby', heading.id);
        results.append(heading);
        if (config.category) results.append(element('p', 'll-gender-game__results-category', config.category));

        const summary = element('div', 'll-gender-game__results-summary');
        const score = element('p', 'll-gender-game__results-score', `${correctCount} / ${deck.length}`);
        score.dataset.llGenderScore = '';
        const meter = element('div', 'll-gender-game__results-meter');
        meter.setAttribute('aria-hidden', 'true');
        meter.style.setProperty('--ll-gender-score-width', `${ratio * 100}%`);
        meter.append(element('span', 'll-gender-game__results-correct'), element('span', 'll-gender-game__results-missed'));
        summary.append(element('p', 'll-gender-game__results-score-label', t.scoreCorrect), score, meter);

        const actions = element('div', 'll-gender-game__results-actions');
        const playAgain = button(t.playAgain, 'll-gender-game__control ll-gender-game__primary', 'llGenderStart', () => start(true), 'repeat');
        playAgain.append(element('span', '', t.playAgain));
        const returnLink = element('a', 'll-gender-game__control');
        returnLink.href = back.href;
        returnLink.append(icon('back'), element('span', '', t.back));
        returnLink.addEventListener('click', handleBackLink);
        actions.append(playAgain, returnLink);

        results.append(summary, actions);
        stage.replaceChildren(results);
        mount.scrollTop = 0;
        heading.focus({preventScroll: true});
        if (celebrate) confetti(results);
    }

    const catalogue = mount.hasAttribute('data-ll-gender-embedded') && document.querySelector('[data-ll-gender-catalogue]');
    const launch = catalogue && catalogue.querySelector('[data-ll-gender-game-card] a');

    function showGame() {
        if (mount.open) return;
        mount.showModal();
        if (available) start(true);
        else stage.append(element('p', 'll-gender-game__splash', t.unavailable));
    }

    function closeGame() {
        if (!mount.open) return;
        stopAudio();
        clearAudioError();
        window.clearTimeout(advanceTimer);
        advanceTimer = 0;
        resumeWhenVisible = null;
        stage.replaceChildren();
        mount.close();
        launch?.focus({preventScroll: true});
    }

    function closeFromCatalogue() {
        if (!launch || !window.history.state?.llGenderGame || !mount.open) return false;
        closeGame();
        window.history.back();
        return true;
    }

    function handleBackLink(event) {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        if (closeFromCatalogue()) event.preventDefault();
    }

    back.addEventListener('click', handleBackLink);
    mount.addEventListener('cancel', event => {
        event.preventDefault();
        if (!closeFromCatalogue()) window.location.assign(back.href);
    });

    if (launch && available) {
        launch.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            window.history.pushState({llGenderGame: true}, '', launch.href);
            showGame();
        });
        window.addEventListener('popstate', event => {
            if (event.state?.llGenderGame) showGame();
            else closeGame();
        });
        if (window.history.state?.llGenderGame) showGame();
    } else if (!catalogue) showGame();
})();
