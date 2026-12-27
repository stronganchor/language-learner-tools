/* Full-screen host for the two listening games. Only three successful Flight
 * checks can record a learned word. Regular play stays outside course scoring. */
(() => {
    'use strict';
    // wp_localize_script converts top-level scalars to strings. Nested lesson IDs stay numeric.
    const raw = window.LLListeningConfig;
    const page = window.llWordsetPageData;
    if (!raw || !page) return;
    const cfg = {...raw, wordset: Number(raw.wordset), speaker: Number(raw.speaker),
        audioOnly: raw.audioOnly === true || String(raw.audioOnly) === '1'};
    if (!cfg.wordset || !cfg.speaker || Number(page.wordsetId) !== cfg.wordset) return;
    const text = cfg.text;
    let active;
    const icons = {
        close: 'M10 5 3 12l7 7M4 12h17',
        hear: 'M3 9h4l5-5v16l-5-5H3z M16 8q4 4 0 8 M19 5q7 7 0 14',
        pause: 'M8 5v14M16 5v14',
        resume: 'M7 4v16l13-8z',
        replay: 'M4 11a8 8 0 1 1 2 7M4 5v6h6',
        slow: 'M3 16c1-10 13-10 14 0zM16 13l3-4a2 2 0 1 1 2 3l-3 4M6 17v2m8-2v2',
        effects: 'M3 10v4m5-9v14m5-11v8m5-13v18m4-11v4',
        score: 'M7 4h10v5q0 6-5 6T7 9zM7 6H3q0 6 5 6m9-6h4q0 6-5 6M12 15v5m-4 0h8'
    };
    function icon(name) {
        return '<svg viewBox="0 0 24 24" aria-hidden="true" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linejoin="round" stroke-linecap="round"><path d="' + icons[name] + '"/></svg>';
    }
    function button(name, art = name) {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = 'll-listening-action';
        el.dataset.action = name;
        el.setAttribute('aria-label', text[name]);
        el.title = text[name];
        el.innerHTML = icon(art);
        return el;
    }
    function shuffle(items) {
        const result = items.slice();
        for (let i = result.length - 1; i > 0; --i) {
            const j = Math.floor(Math.random() * (i + 1));
            [result[i], result[j]] = [result[j], result[i]];
        }
        return result;
    }

    async function deckFor(id, slug, level, signal) {
        const deck = cfg.decks[id];
        const flight = slug === 'flight' && cfg.flightDeckAction;
        const response = await fetch(page.ajaxUrl, {
            method: 'POST', signal, credentials: 'same-origin',
            body: new URLSearchParams({
                action: flight || 'll_wordset_games_launch', wordset_id: cfg.wordset,
                nonce: page.nonce || page.publicGamesNonce, ll_game_category: id, game_slug: flight ? 'flight' : 'bubble-pop'
            })
        });
        if (!response.ok) throw Error('Lesson unavailable');
        const {success, data} = await response.json();
        const game = data?.game;
        if (!success || !game?.launchable || game.category_ids?.length !== 1 || Number(game.category_ids[0]) !== id ||
            (flight && Number(data.wordset_id) !== cfg.wordset)) {
            throw Error('Lesson unavailable');
        }
        const cards = [], seen = new Set();
        for (const word of game.words) {
            const key = Number(word.id);
            if (!deck.ids.includes(key) || Number(word.category_id) !== id || word.wordset_ids?.length !== 1 ||
                Number(word.wordset_ids[0]) !== cfg.wordset || !word.image || word.image_is_animated_webp ||
                word.option_groups?.length || word.option_blocked_ids?.length || !word.title || !word.translation) continue;
            const unique = [key, word.image, word.title, word.translation];
            if (unique.some(value => seen.has(value))) continue;
            const clips = (word.audio_files || []).filter(a => Number(a.speaker_user_id) === cfg.speaker && a.url);
            const audio = flight ? word.audio : clips.find(a => a.recording_type === 'isolation' &&
                (!a.recording_text || a.recording_text === word.title))?.url;
            if (!audio) continue;
            const question = flight ? word.question : clips.find(a => a.recording_type === 'question')?.url;
            unique.forEach(value => seen.add(value));
            cards.push({id: key, tr: word.translation, z: cfg.audioOnly ? '' : word.title,
                image: word.image, audio, question, color: deck.colors[key],
                ...(flight ? {raw: word, intro: word.introduction} : {})});
        }
        // Market uses at most 6, 10 or 14 pictures. Avoid fetching the entire produce aisle.
        const pool = shuffle(cards).slice(0, slug === 'market' ? [0, 6, 10, 14][level] : cards.length);
        const ready = await Promise.all(pool.map(async card => {
            if (card.color) return card;
            const photo = new Image();
            photo.src = card.image;
            try { await photo.decode(); return card; } catch { return null; }
        }));
        const valid = ready.filter(Boolean);
        if (valid.length < 6) throw Error('Insufficient distinct pictures');
        return valid;
    }

    function flightLesson(cards, lesson, signal) {
        const scheduler = window.LLGameLearning;
        if (!cfg.flightDeckAction || !scheduler || page.games?.inGameLearning === false) return {cards};
        const signed = !!page.nonce;
        const paired = card => card.intro && card.intro !== card.audio &&
            (signed ? card.raw.is_new === true : card.raw.is_new !== false);
        const candidates = cards.filter(paired);
        if (!candidates.length) return {cards};

        // A new learner still needs four different ordinary gates. Pick the
        // same starter pictures across launches so an unfinished word stays
        // out of the regular deal even when the route is shorter than the gap.
        const order = cfg.decks[lesson].ids;
        const needed = Math.max(0, 4 - (cards.length - candidates.length));
        candidates.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
        const fresh = new Map(candidates.slice(needed).map(card => [card.id, card]));
        const coach = scheduler.create({
            wordsetId: cfg.wordset, slug: 'flight', lesson,
            scope: signed ? page.progressStorageScope : 'guest',
            load: () => shuffle([...fresh.values()]).map(card => card.raw),
            learned(word) {
                if (signed && !signal.aborted) window.LLWordsetGames?.recordFlightLearning?.(cfg.wordset, lesson, word);
            }
        });
        for (const id of coach.completed()) fresh.delete(id);
        const regular = cards.filter(card => !fresh.has(card.id));
        if (!fresh.size || regular.length < 4) {
            coach.close();
            return {cards};
        }
        signal.addEventListener('abort', () => coach.close(), {once: true});
        return {
            cards: regular, coach,
            studyCard(word) {
                const match = fresh.get(word.id);
                return match ? {...match, learning: true} : null;
            }
        };
    }

    // One audio context per open dialog. A replay supersedes the previous clip, even while decoding.
    function makeSound(context, signal, hear, fail) {
        let source, release, sequence = 0, playing = Promise.resolve(), last;
        const clips = new Map();
        function hush() {
            ++sequence;
            if (source) { source.stop(); source = null; }
            release?.(false);
            release = null;
            hear.classList.remove('is-speaking');
        }
        function decode(url) {
            if (!clips.has(url)) {
                clips.set(url, fetch(url, {signal}).then(response => {
                    if (!response.ok) throw Error('Recording unavailable');
                    return response.arrayBuffer();
                }).then(bytes => context.decodeAudioData(bytes)));
            }
            return clips.get(url);
        }
        async function voice(card, kind) {
            hush();
            const step = sequence;
            try {
                const buffer = await decode(card[kind] || card.audio);
                if (signal.aborted || step !== sequence) return false;
                source = context.createBufferSource();
                source.buffer = buffer;
                source.playbackRate.value = sound.slow ? 0.84 : 1;
                source.connect(context.destination);
                hear.classList.add('is-speaking');
                return await new Promise(resolve => {
                    release = resolve;
                    source.onended = () => {
                        if (sequence !== step) return;
                        hear.classList.remove('is-speaking');
                        release = null;
                        source = null;
                        resolve(true);
                    };
                    source.start();
                });
            } catch {
                if (signal.aborted || step !== sequence) return false;
                if (card.learning) return false;
                if (kind !== 'audio') return voice(card, 'audio');
                fail();
                return false;
            }
        }
        const sound = {
            slow: false, effects: true, hush,
            say(card, kind = 'audio') {
                last = [card, kind];
                return playing = voice(card, kind);
            },
            repeat() { if (last) sound.say(...last); },
            async idle() {
                let current;
                do { current = playing; await current; } while (current !== playing && !signal.aborted);
            },
            fx(kind) {
                if (!sound.effects || signal.aborted || context.state !== 'running') return;
                const [from, to, duration] = ({
                    tap: [370,235,.06], miss: [210,94,.15], hit: [515,890,.115],
                    win: [430,1200,.27], move: [210,370,.09]
                })[kind] || [490,380,.06];
                const osc = context.createOscillator(), gain = context.createGain(), t = context.currentTime;
                osc.frequency.setValueAtTime(from,t);
                osc.frequency.exponentialRampToValueAtTime(to,t+duration);
                gain.gain.setValueAtTime(.0001,t);
                gain.gain.exponentialRampToValueAtTime(source ? .014 : .065,t+.009);
                gain.gain.exponentialRampToValueAtTime(.0001,t+duration);
                osc.connect(gain); gain.connect(context.destination);
                osc.start(); osc.stop(t+duration+.01);
            }
        };
        signal.addEventListener('abort', hush, {once:true});
        return sound;
    }

    function clock(signal) {
        let start = performance.now(), stopped = null;
        const listeners = new Set();
        function pause(flag) {
            if (flag === (stopped !== null)) return;
            if (flag) stopped = performance.now();
            else { start += performance.now() - stopped; stopped = null; }
            for (const callback of [...listeners]) callback(flag);
        }
        function later(fn, delay) {
            if (signal.aborted) return () => {};
            let timer, since;
            function cancel() {
                clearTimeout(timer);
                listeners.delete(toggle);
                signal.removeEventListener('abort', cancel);
            }
            function toggle(flag) {
                if (flag) {
                    clearTimeout(timer);
                    delay -= performance.now() - since;
                } else {
                    since = performance.now();
                    timer = setTimeout(() => { cancel(); if (!signal.aborted) fn(); }, Math.max(0, delay));
                }
            }
            listeners.add(toggle);
            signal.addEventListener('abort', cancel, {once:true});
            if (stopped === null) toggle(false);
            return cancel;
        }
        return {later, pause, listeners, now: () => (stopped ?? performance.now()) - start,
            get paused() { return stopped !== null; }};
    }

    function open(card) {
        if (active) return;
        const slug = card.dataset.llListeningCard;
        const lesson = Number(card.querySelector('select').value);
        const level = Number(card.querySelector('[aria-pressed="true"]').dataset.level);
        const dialog = document.createElement('dialog');
        active = dialog;
        dialog.id = 'll-listening';
        dialog.setAttribute('aria-label', text[slug]);
        dialog.innerHTML = '<header class="ll-listening-hud"><span></span><b></b><strong></strong></header>' +
            '<div class="ll-listening-field"></div><div class="ll-listening-panel"></div>';
        const hud = dialog.querySelector('header'), field = dialog.querySelector('.ll-listening-field');
        const panel = dialog.querySelector('.ll-listening-panel'), title = hud.querySelector('span');
        const progress = hud.querySelector('b'), score = hud.querySelector('strong');
        const back = button('close'), hear = button('hear'), pause = button('pause');
        const controller = new AbortController(), {signal} = controller;
        const turn = new AbortController();
        let sound, context, ticker, teardown, replay, points = 0, ended = false;
        const review = new Map();
        title.textContent = text[slug];
        score.innerHTML = icon('score') + '<b>0</b>';
        score.setAttribute('aria-label', text.score);
        hud.prepend(back);
        hud.append(hear, pause);
        hear.disabled = pause.disabled = true;
        panel.innerHTML = '<i role="status" class="ll-listening-wait"></i>';
        panel.firstChild.setAttribute('aria-label', text.loading);
        document.body.append(dialog);
        document.documentElement.classList.add('ll-listening-open');
        dialog.showModal();

        function retire() {
            if (turn.signal.aborted) return;
            turn.abort();
            teardown?.();
            field.replaceChildren();
            hear.disabled = pause.disabled = true;
        }
        function close() {
            if (signal.aborted) return;
            clearTimeout(timeout);
            controller.abort();
            retire();
            context?.close().catch(() => {});
            dialog.close();
            dialog.remove();
            active = null;
            document.documentElement.classList.remove('ll-listening-open');
            card.querySelector('[data-ll-listening-play]').focus({preventScroll:true});
        }
        function restart() { close(); open(card); }
        function overlay(...nodes) {
            panel.replaceChildren(...nodes);
            panel.hidden = false;
            field.inert = true;
            panel.querySelector('button')?.focus({preventScroll:true});
        }
        function hidePanel() {
            field.inert = false;
            panel.hidden = true;
            panel.replaceChildren();
        }
        function fail() {
            if (signal.aborted) return;
            clearTimeout(timeout);
            retire();
            const alert = document.createElement('p'), retry = button('retry', 'replay');
            alert.setAttribute('role', 'alert');
            alert.textContent = text.error;
            retry.onclick = restart;
            overlay(alert, retry);
        }
        function pauseGame() {
            if (!ticker || ended || ticker.paused || turn.signal.aborted) return;
            ticker.pause(true);
            context.suspend().catch(() => {});
            const play = button('resume'), slow = button('slow'), effects = button('effects');
            for (const el of [slow, effects]) {
                const name = el.dataset.action;
                el.setAttribute('aria-pressed', String(sound[name]));
                el.onclick = () => {
                    sound[name] = !sound[name];
                    el.setAttribute('aria-pressed', String(sound[name]));
                };
            }
            play.onclick = async () => {
                await context.resume().catch(() => {});
                if (context.state !== 'running' || turn.signal.aborted) return;
                ticker.pause(false);
                hidePanel();
            };
            overlay(play, slow, effects);
        }
        function finish() {
            if (ended || signal.aborted) return;
            ended = true;
            retire();
            const total = document.createElement('strong'), again = button('replay');
            total.setAttribute('aria-label', text.finish + ' · ' + points);
            total.innerHTML = icon('score') + points;
            again.onclick = restart;
            const list = document.createElement('div');
            list.className = 'll-listening-review';
            list.setAttribute('role', 'group');
            list.setAttribute('aria-label', text.review);
            for (const word of review.values()) {
                const el = document.createElement('button'), image = new Image();
                image.alt = word.tr;
                image.src = word.image;
                el.type = 'button';
                el.append(image);
                el.setAttribute('aria-label', text.hear + ' · ' + word.tr);
                el.onclick = () => { context.resume().catch(() => {}); sound.say(word); };
                list.append(el);
            }
            overlay(total, again, list);
        }
        function bonus(n) {
            points += Math.round(n);
            score.querySelector('b').textContent = String(points);
        }
        function start(cards) {
            if (signal.aborted || turn.signal.aborted) return;
            if (context.state !== 'running') {
                const unlock = button('unlock', 'hear');
                unlock.onclick = () => context.resume().then(() => start(cards)).catch(fail);
                overlay(unlock);
                return;
            }
            hidePanel();
            ticker = clock(turn.signal);
            hear.disabled = pause.disabled = false;
            try {
                const deck = slug === 'flight' ? flightLesson(cards, lesson, turn.signal) : {cards};
                teardown = window.LLListeningGames[slug]({
                    root: field, signal: turn.signal, ...deck, level, text, shuffle, rng: Math.random,
                    reduced: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
                    get paused() { return ticker.paused; },
                    pause: callback => ticker.listeners.add(callback),
                    later: ticker.later, now: ticker.now, say: sound.say, fx: sound.fx,
                    afterSpeech: fn => sound.idle().then(() => ticker.later(fn, 0)),
                    replay: fn => { replay = fn; },
                    bonus, finish,
                    progress(n, max) { progress.textContent = n + ' / ' + max; },
                    record(word, correct, earned = 0, assisted = false) {
                        if (!correct || assisted) review.set(word.id, word);
                        bonus(earned);
                    }
                });
                if (document.hidden) pauseGame();
            } catch (error) { console.error(error); fail(); }
        }
        back.onclick = close;
        hear.onclick = () => {
            if (!ticker?.paused && !ended) {
                context.resume().catch(() => {});
                (replay || sound.repeat)();
            }
        };
        pause.onclick = pauseGame;
        dialog.addEventListener('cancel', event => { event.preventDefault(); close(); }, {signal});
        window.addEventListener('pagehide', close, {signal});
        document.addEventListener('visibilitychange', () => { if (document.hidden) pauseGame(); }, {signal});
        const timeout = setTimeout(fail, 35000);
        try {
            const Audio = window.AudioContext || window.webkitAudioContext;
            context = new Audio();
            context.resume().catch(() => {});
            sound = makeSound(context, signal, hear, fail);
            const renderer = slug === 'flight' && !window.LLListeningThree
                ? import(cfg.three).then(module => { window.LLListeningThree = module; }).catch(() => {}) : null;
            Promise.all([deckFor(lesson, slug, level, turn.signal), renderer]).then(([cards]) => {
                clearTimeout(timeout);
                start(cards);
            }).catch(() => { if (!turn.signal.aborted) fail(); });
        } catch { fail(); }
    }

    const url = new URL(location.href);
    const handoff = new URLSearchParams(url.hash.slice(1));
    for (const card of document.querySelectorAll('[data-ll-listening-card]')) {
        card.addEventListener('click', event => {
            const choice = event.target.closest('[data-level]');
            if (choice) {
                for (const item of card.querySelectorAll('[data-level]')) {
                    item.setAttribute('aria-pressed', String(item === choice));
                }
            } else if (!event.target.closest('select, option, .ll-listening-level')) {
                open(card);
            }
        });
        if (!handoff.has('ll_level_game') && !handoff.has('ll_game') &&
            url.searchParams.get('ll_game') === card.dataset.llListeningCard) {
            url.searchParams.delete('ll_game');
            window.history.replaceState(window.history.state, '', url.href);
            open(card);
        }
    }
})();
