(function () {
    'use strict';

    const mount = document.getElementById('ll-gender-game');
    const config = window.llGenderGameConfig;
    if (!mount || !config) return;

    const t = config.i18n;
    const dailyHome = mount.hasAttribute('data-ll-gender-daily-home');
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
        feminine: 'M18 8.5a6 6 0 1 1-12 0 6 6 0 0 1 12 0ZM12 15v7m-3.3-3.6h6.6',
        neutral: 'M20 12a8 8 0 1 1-16 0 8 8 0 0 1 16 0ZM9 12h6'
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

    function oppositeGender(genders, key) {
        const role = genders.get(key).role;
        if (!['masculine', 'feminine'].includes(role)) return null;
        const opposite = role === 'masculine' ? 'feminine' : 'masculine';
        return Array.from(genders.values()).find(option => option.role === opposite)?.key;
    }

    function genderText(text, language) {
        return window.LLZazaki && /^(zza|diq|kiu)$/i.test(language) ? window.LLZazaki.display(text) : text;
    }

    function prepareGame(settings) {
        const genders = new Map(['masculine', 'feminine'].map(key => [key, {key, role: key, label: t[key]}]));
        if (Array.isArray(settings.genderOptions)) {
            genders.clear();
            for (const gender of settings.genderOptions) {
                if (gender?.key && gender.label) genders.set(gender.key, gender);
            }
        }
        const items = (Array.isArray(settings.items) ? settings.items : [])
            .filter(item => item?.wordId && genders.has(item.gender));
        const allowedTargets = Array.isArray(settings.targetWordIds) ? new Set(settings.targetWordIds.map(String)) : null;
        const targets = new Map();
        for (const item of items) {
            const id = String(item.wordId);
            if (allowedTargets && !allowedTargets.has(id)) continue;
            if (genders.size < 2 || !(item.image || item.wordText || item.isolation)) continue;
            if (!targets.has(id)) targets.set(id, {item, formats: {}, attempt: 1});
            const entry = targets.get(id);
            if (!item.sentence) continue;

            const opposites = items.filter(foil => foil.gender !== item.gender && String(foil.wordId) !== id);
            if (item.nounClip) {
                const sentenceFoils = opposites.filter(foil => foil.nounClip && foil.frame === item.frame);
                if (item.isolation && sentenceFoils.length) entry.formats.sentence = {item, foils: sentenceFoils};

                const pictureFoils = opposites.filter(foil => foil.image && foil.isolation && foil.image !== item.image);
                if (item.image && item.isolation && pictureFoils.length) entry.formats.picture = {item, foils: pictureFoils};
            }
            if (item.agreementClip && item.agreementChoice && item.alternateAgreementChoice && item.sentenceText && item.alternateText
                && (!window.LLZazaki?.isBedirxan() || genderText(item.sentenceText, settings.wordLanguage || 'zza')
                    !== genderText(item.alternateText, settings.wordLanguage || 'zza'))
                && oppositeGender(genders, item.gender)) {
                entry.formats.text = {item, foils: []};
            }
        }
        return {settings, genders, targets: Array.from(targets.values())};
    }

    const shell = element('div', 'll-gender-game__shell');
    const header = element('header', 'll-gender-game__header');
    const title = element('h1', 'll-gender-game__sr', t.title);
    title.id = 'll-gender-game-title';
    mount.setAttribute('aria-labelledby', title.id);
    const back = element(dailyHome ? 'button' : 'a', 'll-gender-game__back');
    if (dailyHome) back.type = 'button';
    else back.href = config.backUrl;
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
    let firstTryCount = 0;
    let nextVariant = 0;
    let game = null;
    let onAnswer = null;
    let onClose = null;
    let restoreFocus = null;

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

    function answerLine(text, language) {
        const line = element('span', 'll-gender-game__line');
        if (language) line.lang = language;
        const parts = text.split('{blank}');
        parts.forEach((part, index) => {
            if (index > 0) {
                const blank = element('span', 'll-gender-game__blank');
                blank.dataset.llGenderBlank = '';
                blank.setAttribute('aria-hidden', 'true');
                line.append(blank);
            }
            line.append(document.createTextNode(genderText(part, language)));
        });
        return line;
    }

    function genderRole(gender) {
        const role = game.genders.get(gender).role;
        return ['masculine', 'feminine'].includes(role) ? role : 'neutral';
    }

    function genderIcon(gender) {
        const {label} = game.genders.get(gender);
        const badge = element('span', 'll-gender-game__gender-icon');
        badge.setAttribute('role', 'img');
        badge.setAttribute('aria-label', label || gender);
        badge.append(icon(genderRole(gender)));
        return badge;
    }

    function roundChoices(target, foil, variant, samples) {
        if (variant === 'agreement' || variant === 'gender') {
            return Array.from(game.genders.values()).filter(({key}) => !samples || samples[key]?.url)
                .map(({key, label}) => ({
                    gender: key,
                    text: samples?.[key]?.text || label,
                    audioUrl: samples?.[key]?.url,
                    correct: key === target.gender
                }));
        }
        if (variant === 'text') {
            return [
                {gender: target.gender, correct: true, text: target.sentenceText, audioUrl: target.agreementChoice},
                {gender: oppositeGender(game.genders, target.gender), correct: false, text: target.alternateText, audioUrl: target.alternateAgreementChoice}
            ];
        }
        return [target, foil].map(item => {
            const correct = target === item;
            const choice = {gender: item.gender, correct};
            if (variant === 'picture') return {...choice, image: item.image, audioUrl: item.isolation};
            return {...choice, text: item.nounMaskedText || '{blank}', audioUrl: item.nounClip};
        });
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
        deck = shuffle(game.targets);
        roundIndex = 0;
        correctCount = 0;
        firstTryCount = 0;
        nextVariant = 0;
        renderRound(moveFocus);
    }

    function pickRound(entry) {
        const options = variants.filter(variant => entry.formats[variant]);
        if (options.length > 1 && options.includes(entry.previousVariant)) {
            options.splice(options.indexOf(entry.previousVariant), 1);
        }
        for (let offset = 0; offset < variants.length; offset++) {
            const index = (nextVariant + offset) % variants.length;
            const variant = variants[index];
            if (!options.includes(variant)) continue;
            const {item, foils} = entry.formats[variant];
            nextVariant = (index + 1) % variants.length;
            return {item, variant, foil: shuffle(foils)[0], samples: null};
        }

        const {item} = entry;
        const configuredSamples = game.settings.agreementSamples;
        const samples = item.agreementSampleEligible && configuredSamples?.[item.gender]?.url
            && Array.from(game.genders.keys()).some(key => key !== item.gender && configuredSamples[key]?.url)
            ? configuredSamples : null;
        return {item, variant: samples ? 'agreement' : 'gender', foil: null, samples};
    }

    function queueRetry(entry, variant) {
        const wait = Math.min(3, deck.length);
        const position = wait + Math.floor(Math.random() * (deck.length - wait + 1));
        deck.splice(position, 0, {...entry, previousVariant: variant, attempt: entry.attempt + 1});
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
        const entry = deck.shift();
        const {item: target, variant, foil, samples} = pickRound(entry);
        const opening = roundIndex === 0 && target.image && target.isolation && !['picture', 'text'].includes(variant);
        const promptGap = variant === 'text' && target.agreementPromptIsolation ? 0 : 180;
        const wordLanguage = game.settings.wordLanguage || (variant !== 'gender' ? 'zza' : '');
        const instructions = {
            sentence: t.chooseSentence,
            picture: t.choosePicture,
            text: t.chooseText,
            agreement: t.chooseAgreement || t.chooseSentence,
            gender: t.chooseGender || t.chooseText
        };
        const round = element('section', 'll-gender-game__round');
        round.dataset.llGenderRound = variant;
        const heading = element('h2', 'll-gender-game__sr', instructions[variant]);
        heading.id = 'll-gender-game-instruction';
        heading.tabIndex = -1;
        round.setAttribute('aria-labelledby', heading.id);

        const progress = element('progress', 'll-gender-game__progress');
        progress.max = game.targets.length;
        progress.value = correctCount;
        progress.setAttribute('aria-label', t.progress.replace('{current}', correctCount + 1).replace('{total}', progress.max));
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
            if (target.image) prompt.append(image(target.image));
            if (target.wordText && (!target.image || !target.isolation)) {
                const word = element('p', 'll-gender-game__prompt-word', target.wordTextFromIsolation
                    ? genderText(target.wordText, wordLanguage) : target.wordText);
                if (wordLanguage) word.lang = wordLanguage;
                prompt.append(word);
            }
            if (target.isolation && variant !== 'text') addPromptAudio(t.isolation, 'llGenderIsolation', target.isolation);
        }
        if (variant === 'picture' || variant === 'text') {
            const clips = variant === 'picture' ? [target.nounClip] : (
                target.agreementPromptIsolation ? [target.isolation, target.agreementClip] : [target.agreementClip]
            );
            addPromptAudio(t.listen, 'llGenderClue', clips, true);
        }
        if (controls.childElementCount) prompt.append(controls);

        const feedback = element('div', 'll-gender-game__feedback');
        feedback.dataset.llGenderFeedback = '';
        feedback.hidden = true;
        const message = element('p', 'll-gender-game__sr');
        message.setAttribute('role', 'status');
        const badge = element('span', 'll-gender-game__feedback-icon');
        badge.setAttribute('aria-hidden', 'true');
        const sentence = variant === 'agreement' ? target.question : target.sentence;
        const modelAudio = sentence || samples?.[target.gender]?.url || target.isolation;
        const replay = modelAudio && audioButton(sentence ? t.replay : (t.replayWord || t.listen), 'llGenderReplay', '', control => {
            window.clearTimeout(advanceTimer);
            advanceTimer = 0;
            listen([{url: modelAudio, control}], {onComplete: scheduleAdvance, skipErrors: true});
        });
        feedback.append(message, badge);
        if (replay) feedback.append(replay);
        let answered = false;
        const answers = shuffle(roundChoices(target, foil, variant, samples)).map(createChoice);

        function addPromptAudio(label, key, urls, wave = false) {
            const sequence = Array.isArray(urls) ? urls : [urls];
            const control = audioButton(label, key, wave ? 'll-gender-game__clue' : '', () => listen(clips, {gap: promptGap}), wave, wave);
            control.disabled = true;
            const clips = sequence.filter(Boolean).map(url => ({url, control}));
            promptClips.push(...clips);
            controls.append(control);
        }

        function createChoice({gender, text, audioUrl, image: choiceImage, correct}, index) {
            const panel = element('div', 'll-gender-game__option');
            panel.dataset.llGenderOption = '';
            const number = index + 1;
            const pick = element('label', 'll-gender-game__choose');
            const input = element('input', 'll-gender-game__radio');
            input.type = 'radio';
            input.name = 'll-gender-answer';
            input.dataset.llGenderSelect = '';
            input.setAttribute('aria-label', `${t.choose} ${number}`);
            input.disabled = true;
            input.addEventListener('change', () => { if (input.checked) select(answer); });
            const preview = audioUrl && audioButton(`${variant === 'picture' ? t.isolation : t.listen} ${number}`, 'llGenderPreview',
                variant === 'picture' ? '' : 'll-gender-game__option-audio', control => listen([{url: audioUrl, control}]),
                variant !== 'picture', variant === 'sentence');
            if (preview) preview.disabled = true;
            const result = element('span', 'll-gender-game__choice-result');
            result.hidden = true;
            result.setAttribute('aria-hidden', 'true');
            const genderBadge = genderIcon(gender);
            genderBadge.hidden = variant !== 'gender';
            if (variant === 'picture') {
                pick.classList.add('ll-gender-game__choose-image');
                pick.append(image(choiceImage), input, genderBadge, result);
            } else {
                const line = answerLine(text, variant === 'gender' ? '' : wordLanguage);
                line.id = `ll-gender-game-answer-${number}`;
                input.setAttribute('aria-describedby', line.id);
                pick.append(input, line, genderBadge, result);
            }
            panel.append(pick);
            if (preview) panel.append(preview);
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
                if (answer.preview) answer.preview.disabled = true;
                answer.panel.dataset.gender = genderRole(answer.gender);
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
            if (replay) {
                replay.dataset.gender = genderRole(target.gender);
                replay.dataset.revealed = '';
                replay.append(genderIcon(target.gender));
            }
            if (chosen.correct) {
                correctCount += 1;
                if (entry.attempt === 1) firstTryCount += 1;
                progress.value = correctCount;
                confetti(chosen.panel);
            } else {
                queueRetry(entry, variant);
            }
            listen([
                {url: chosen.correct ? game.settings.feedback?.correct : game.settings.feedback?.incorrect},
                {url: modelAudio, control: replay}
            ], {onComplete: scheduleAdvance, gap: 180, skipErrors: true, timeout: 5000});
            onAnswer?.(target, chosen.correct, entry.attempt);
        }

        function enableAnswers() {
            promptClips.forEach(clip => { clip.control.disabled = false; });
            for (const answer of answers) {
                if (answer.preview) answer.preview.disabled = false;
                answer.input.disabled = false;
            }
            audioStatus.textContent = heading.textContent;
        }

        function showAnswers() {
            choices.hidden = false;
            if (variant === 'picture' || variant === 'gender') {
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
            listen(promptClips, {gap: promptGap, onComplete: showAnswers, onBlocked: opening ? () => {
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
        if (deck.length) {
            renderRound();
            return;
        }
        clearAudioError();
        renderResults();
    }

    function renderResults() {
        const total = game.targets.length;
        const ratio = firstTryCount / total;
        const celebrate = ratio >= 0.7;
        const titleText = ratio === 1 ? t.perfect : celebrate ? t.goodJob : t.keepPracticingTitle;
        const results = element('section', 'll-gender-game__results');
        results.dataset.llGenderResults = '';
        const heading = element('h2', 'll-gender-game__results-title', titleText || t.complete);
        heading.id = 'll-gender-game-results-title';
        heading.tabIndex = -1;
        results.setAttribute('aria-labelledby', heading.id);
        results.append(heading);
        if (game.settings.category) results.append(element('p', 'll-gender-game__results-category', game.settings.category));

        const summary = element('div', 'll-gender-game__results-summary');
        const score = element('p', 'll-gender-game__results-score', `${firstTryCount} / ${total}`);
        score.dataset.llGenderScore = '';
        const meter = element('div', 'll-gender-game__results-meter');
        meter.setAttribute('aria-hidden', 'true');
        meter.style.setProperty('--ll-gender-score-width', `${ratio * 100}%`);
        meter.append(element('span', 'll-gender-game__results-correct'), element('span', 'll-gender-game__results-missed'));
        const scoreLabel = firstTryCount === total ? t.scoreCorrect : (t.scoreFirstTry || t.scoreCorrect);
        summary.append(element('p', 'll-gender-game__results-score-label', scoreLabel), score, meter);

        const actions = element('div', 'll-gender-game__results-actions');
        if (!dailyHome) {
            const playAgain = button(t.playAgain, 'll-gender-game__control ll-gender-game__primary', 'llGenderStart', () => start(true), 'repeat');
            playAgain.append(element('span', '', t.playAgain));
            actions.append(playAgain);
        }
        const returnLink = element(dailyHome ? 'button' : 'a', 'll-gender-game__control');
        if (dailyHome) returnLink.type = 'button';
        else returnLink.href = back.href;
        returnLink.append(icon('back'), element('span', '', dailyHome ? (t.backToGoals || t.close) : t.back));
        returnLink.addEventListener('click', handleBackLink);
        actions.append(returnLink);

        results.append(summary, actions);
        stage.replaceChildren(results);
        mount.scrollTop = 0;
        heading.focus({preventScroll: true});
        if (celebrate) confetti(results);
    }

    const catalogue = mount.hasAttribute('data-ll-gender-embedded') && document.querySelector('[data-ll-gender-catalogue]');

    function showGame(nextGame, callbacks = {}) {
        if (mount.open) return false;
        game = nextGame;
        onAnswer = callbacks.onAnswer || null;
        onClose = callbacks.onClose || null;
        restoreFocus = callbacks.restoreFocus || document.activeElement;
        mount.showModal();
        if (game.targets.length) start(true);
        else stage.replaceChildren(element('p', 'll-gender-game__splash', t.unavailable));
        return true;
    }

    function closeGame() {
        if (!mount.open) return false;
        stopAudio();
        clearAudioError();
        window.clearTimeout(advanceTimer);
        advanceTimer = 0;
        resumeWhenVisible = null;
        stage.replaceChildren();
        mount.close();
        restoreFocus?.focus({preventScroll: true});
        restoreFocus = null;
        onAnswer = null;
        game = null;
        const callback = onClose;
        onClose = null;
        callback?.();
        return true;
    }

    function closeFromCatalogue() {
        if (!catalogue || !window.history.state?.llGenderGame || !closeGame()) return false;
        window.history.back();
        return true;
    }

    function isPlainClick(event) {
        return event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;
    }

    function handleBackLink(event) {
        if (dailyHome || (isPlainClick(event) && closeFromCatalogue())) {
            event.preventDefault();
            if (dailyHome) closeGame();
        }
    }

    back.addEventListener('click', handleBackLink);
    mount.addEventListener('cancel', event => {
        event.preventDefault();
        if (dailyHome) closeGame();
        else if (!closeFromCatalogue()) window.location.assign(back.href);
    });

    if (dailyHome) {
        window.LLGenderGrammar = {
            launch(gameConfig, answerCallback, closeCallback) {
                const nextGame = prepareGame({...config, ...gameConfig});
                return Boolean(nextGame.targets.length) && showGame(nextGame, {onAnswer: answerCallback, onClose: closeCallback});
            }
        };
    } else if (catalogue) {
        const card = catalogue.querySelector('[data-ll-gender-game-card]');
        const link = card?.querySelector('[data-ll-gender-default-launch]')
            || card?.querySelector('a.ll-wordset-game-card__launch, a:not([data-ll-gender-category])');
        const nextGame = prepareGame(config);
        if (link && nextGame.targets.length) {
            const open = () => showGame(nextGame, {restoreFocus: link});
            link.addEventListener('click', event => {
                if (event.defaultPrevented || !isPlainClick(event)) return;
                event.preventDefault();
                window.history.pushState({llGenderGame: true}, '', link.href);
                open();
            });
            window.addEventListener('popstate', event => {
                if (event.state?.llGenderGame) open();
                else closeGame();
            });
            if (window.history.state?.llGenderGame) open();
        }
    } else showGame(prepareGame(config));
})();
