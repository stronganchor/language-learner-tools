/* global window, document */
(function () {
    'use strict';

    const icons = {
        close: '<path d="M6 6 18 18M6 18 18 6"/>',
        sound: '<path d="M9 18V6l11-3v13M9 10l11-3"/><ellipse cx="6" cy="18" rx="3" ry="2.5"/><ellipse cx="17" cy="16" rx="3" ry="2.5"/>',
        replayAudio: '<path d="M3 9h4l5-4v14l-5-4H3z" fill="currentColor"/><path d="M16 9q3 3 0 6m3-9q6 6 0 12"/>',
        play: '<path d="M6 4v16l14-8z" fill="currentColor"/>',
        again: '<path d="M4 10a8 8 0 1 1 1 7M4 4v6h6"/>',
        egg: '<path d="M12 2C8 2 4 10 4 14a8 8 0 0 0 16 0C20 10 16 2 12 2Z" fill="currentColor"/><path d="m8 14 3 3 5-6" stroke="#17475b"/>'
    };
    const icon = key => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"'
        + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + icons[key] + '</svg>';

    const colors = ['#37e4ad','#e29aff','#ffb637','#68dfff'];
    const introGap = 800;

    // Match Learning's buildIntroductionAudioPattern for each new picture.
    function introduction({intro, audio}) {
        if (!intro || intro === audio) return [audio, audio, audio];
        return Math.random() < .5 ? [intro, audio, intro] : [audio, intro, audio];
    }

    function shuffled(list) {
        const items = list.slice();
        for (let i = items.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [items[i], items[j]] = [items[j], items[i]];
        }
        return items;
    }

    // All introduced words remain answer options, even after hatching. Check
    // every pair against the launcher's recording and image exclusions.
    function plan(words, size, canPair) {
        const pool = shuffled(words.filter(word => word.audio && word.image));
        // Priority affects which cards enter the round. Randomize ties before
        // choosing a compatible set, then deal it in an independent order.
        const priority = word => Number(word.game_priority) || 0;
        pool.sort((a,b) => priority(b) - priority(a));
        let best = [];
        // Launchers bound this deck to 36 cards. The only compatible pair
        // can be near the end, especially with shared picture exclusions.
        for (const first of pool) {
            const group = [first];
            for (const word of pool) {
                if (group.every(other => other.id !== word.id && other.audio !== word.audio
                    && other.image !== word.image && canPair(other, word))) {
                    group.push(word);
                    if (group.length === size) return shuffled(group);
                }
            }
            if (group.length > best.length) best = group;
        }
        return shuffled(best);
    }

    function open({words, canPair, text, onClose, onAnswer, roundSize, assets}) {
        const size = Math.min(4, Math.max(2, Math.floor(Number(roundSize)) || 4));
        const dialog = document.createElement('dialog');
        const controller = new AbortController();
        const previous = document.activeElement;
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        dialog.className = 'll-dragon';
        dialog.setAttribute('aria-label',text.title);
        dialog.innerHTML = `
            <canvas class="ll-dragon__sky" aria-hidden="true"></canvas>
            <canvas class="ll-dragon__valley" aria-hidden="true"></canvas>
            <div class="ll-dragon__glitter" aria-hidden="true"></div>
            <div class="ll-dragon__bar">
                <button type="button" data-dragon-sound aria-pressed="true"></button>
                <button type="button" data-dragon-audio disabled></button>
                <button type="button" data-dragon-close></button>
            </div>
            <div class="ll-dragon__board"></div>
            <div class="ll-dragon__progress" role="progressbar" aria-valuemin="0"></div>
            <div class="ll-dragon__notice">
                <span class="ll-game-loading-indicator" aria-hidden="true"></span>
                <strong role="status"></strong>
                <button type="button" data-dragon-again hidden></button>
            </div>
            <audio></audio>`;
        const get = selector => dialog.querySelector(selector);
        const exit = get('[data-dragon-close]'), listen = get('[data-dragon-audio]');
        const sound = get('[data-dragon-sound]'), again = get('[data-dragon-again]');
        const progress = get('[role="progressbar"]'), board = get('.ll-dragon__board');
        const status = get('[role="status"]'), notice = get('.ll-dragon__notice');
        const audio = get('audio');
        const unavailable = new Set();
        let eggs, target, soundContext, soundOn = true, closed = false;
        let timer, mediaTimeout, playback = 0, resume;
        const canvas = get('.ll-dragon__sky'), backdrop = get('.ll-dragon__valley');
        const suffix = '?ver=' + encodeURIComponent(assets.version || '');
        const asset = file => assets.base + 'media/dragon-hatchery/' + file + suffix;
        let scene, sceneReady, frame, previousFrame = 0, flight = 0, dirty = true;
        let slowFrames = 0, maxPixels = 1460000;
        const observer = new ResizeObserver(() => { dirty = true; });
        observer.observe(dialog);

        // Accessible image buttons are the projection anchors. Use their real
        // bounds on resize, rotation, and each time a new egg joins the row.
        function draw(now) {
            if (!scene || closed) return;
            frame = requestAnimationFrame(draw);
            const interval = now-previousFrame;
            if (!dirty && (reduced || interval < (slowFrames>=3 ? 104 : 33))) return;
            if (!dialog.clientWidth || !dialog.clientHeight) return;
            if (!reduced && !dirty && previousFrame && interval > 124 && slowFrames < 3 && ++slowFrames===3) {
                maxPixels = 560000;
                scene.reduceLoad();
            }
            previousFrame = now;
            dirty = false;
            const w = dialog.clientWidth, h = dialog.clientHeight;
            const ratio = Math.min(window.devicePixelRatio || 1, 2, Math.sqrt(maxPixels/(w*h)));
            const items = eggs.map(egg => {
                if (egg.el.hidden) return null;
                const rect = egg.art.getBoundingClientRect();
                return {
                    x:(rect.left+.5*rect.width)/w, y:(rect.top+.5*rect.height)/h,
                    width:rect.width/h, lift:rect.width*.32/h,
                    intro:egg.el.classList.contains('introducing'), missed:egg.missed,
                    hits:egg.hits, age:!egg.changed || reduced ? 10 : Math.max(0,now-egg.changed)/1000
                };
            });
            scene.draw(Math.round(w*ratio), Math.round(h*ratio), items, reduced ? 0 : now/1000,
                flight ? (reduced ? 3 : (now-flight)/1000) : 0, reduced);
        }
        function staticView() {
            if (closed) return;
            cancelAnimationFrame(frame);
            scene?.dispose();
            scene = null;
            dialog.dataset.renderer = 'fallback';
            canvas.hidden = backdrop.hidden = true;
            dialog.style.backgroundImage = 'url("' + asset('valley.webp') + '")';
            eggs.forEach(setStill);
        }
        function setStill(egg,i) {
            if (dialog.dataset.renderer !== 'fallback') return;
            const file = i + '-' + (flight ? 4 : egg.hits) + (reduced ? '.webp' : '-motion.webp');
            egg.art.style.backgroundImage = 'url("' + asset(file) + '")';
        }
        canvas.addEventListener('webglcontextlost', staticView);
        async function loadScene() {
            if (dialog.dataset.renderer) return;
            let deadline;
            const request = new AbortController();
            controller.signal.addEventListener('abort', () => request.abort(), {once:true});
            try {
                if (!canvas.getContext('webgl2',{alpha:true,antialias:true,powerPreference:'low-power'})) {
                    staticView();
                    return;
                }
                const load = Promise.all([
                    import(assets.base + 'js/dragon-hatchery-scene.js' + suffix),
                    fetch(asset('hatchery.bin'),{signal:request.signal}).then(response => {
                        if (!response.ok) throw Error('hatchery');
                        return response.arrayBuffer();
                    })
                ]);
                const [lib,bytes] = await Promise.race([load, new Promise((_,reject) => {
                    deadline = setTimeout(reject,10000);
                })]);
                if (closed) return;
                scene = lib.createScene(canvas,bytes,false,backdrop);
                dialog.dataset.renderer = 'webgl';
                draw(performance.now());
            } catch (_) {
                request.abort();
                staticView();
            } finally {
                clearTimeout(deadline);
            }
        }

        function button(el, key, label = text[key]) {
            el.innerHTML = icon(key);
            el.title = label;
            el.setAttribute('aria-label',label);
        }
        button(exit, 'close');
        button(sound, 'sound');
        button(listen, 'replayAudio');
        progress.setAttribute('aria-label',text.progress);
        get('.ll-dragon__glitter').innerHTML = Array.from({length:24}, (_,i) =>
            `<i style="left:${(i*41+4)%100}%;top:${(i*37+12)%100}%;animation-delay:-${i*.27}s"></i>`
        ).join('');

        function after(ms, next) {
            clearTimeout(timer);
            timer = setTimeout(() => { if (!closed) next(); }, ms);
        }
        function state(name) {
            dialog.dataset.state = name;
            dirty = true;
            if (name === 'flying') flight = performance.now();
            if (name === 'loading') flight = 0;
            eggs.forEach(setStill);
            listen.disabled = name !== 'ready';
            for (const egg of eggs) egg.el.disabled = name !== 'ready' || egg.missed;
        }
        function effect(notes, interval = .095) {
            if (!soundOn || closed || !window.AudioContext) return;
            try {
                const ctx = soundContext || (soundContext = new AudioContext());
                if (ctx.state === 'suspended') ctx.resume().catch(() => {});
                notes.forEach((note, i) => {
                    const voice = ctx.createOscillator(), volume = ctx.createGain();
                    const time = ctx.currentTime + i * interval;
                    voice.type = 'sine';
                    voice.frequency.setValueAtTime(note, time);
                    voice.frequency.exponentialRampToValueAtTime(note * 1.05, time + .15);
                    volume.gain.setValueAtTime(0, time);
                    volume.gain.linearRampToValueAtTime(.13, time + .015);
                    volume.gain.exponentialRampToValueAtTime(.001, time + .28);
                    voice.connect(volume).connect(ctx.destination);
                    voice.start(time);
                    voice.stop(time + .3);
                });
            } catch (_) { /* Keep the recorded vocabulary playable without effects. */ }
        }
        function stop() {
            ++playback;
            clearTimeout(mediaTimeout);
            audio.onended = audio.onerror = null;
            audio.pause();
            listen.classList.remove('playing','waiting');
            resume = null;
        }
        function message(key, action, handler = start) {
            notice.hidden = false;
            get('.ll-game-loading-indicator').hidden = key !== 'loading';
            status.classList.toggle('ll-game-loading-label', key === 'loading');
            status.textContent = text[key];
            again.hidden = !action;
            if (action) {
                again.onclick = handler;
                button(again, 'again', text[action]);
                again.focus({preventScroll:true});
            }
        }
        function fail(retry) {
            stop();
            state('error');
            message('error','retry', retry);
        }
        function play(clips, done) {
            stop();
            const url = clips.find(clip => clip && !unavailable.has(clip));
            if (!url) {
                // Preserve the current prompt or teaching repetition on Retry,
                // including all the eggs the learner has already hatched.
                return fail(() => {
                    notice.hidden = true;
                    clips.forEach(clip => unavailable.delete(clip));
                    state(done ? 'intro' : 'prompt');
                    play(clips, done);
                });
            }
            const id = playback;
            const failed = err => {
                if (id !== playback || closed) return;
                stop();
                if (err?.name === 'NotAllowedError') {
                    listen.disabled = false;
                    button(listen, 'play', text.replayAudio);
                    listen.classList.add('waiting');
                    resume = () => play(clips, done);
                } else {
                    unavailable.add(url);
                    play(clips, done);
                }
            };
            button(listen, 'replayAudio');
            listen.disabled = true;
            listen.classList.add('playing');
            mediaTimeout = setTimeout(failed, 16000);
            audio.onended = () => {
                if (closed || id !== playback) return;
                stop();
                if (done) done();
                else if (dialog.dataset.state === 'prompt') state('ready');
            };
            audio.onerror = failed;
            if (audio.error || audio.getAttribute('src') !== url) audio.src = url;
            // play() rewinds a finished recording. Seeking it first can
            // make WebKit immediately pause the second repetition.
            else if (!audio.ended) audio.currentTime = 0;
            audio.play().then(() => {
                if (!closed && id === playback && !done) state('ready');
            }).catch(failed);
        }

        function makeEgg(word, i) {
            const el = document.createElement('button');
            el.type = 'button';
            el.className = 'll-dragon__egg';
            el.dataset.dragonEgg = i;
            el.dataset.wordId = word.id;
            el.dataset.stage = '0';
            el.style.setProperty('--tint', colors[i]);
            el.setAttribute('aria-label', word.label || text.title + ' ' + (i + 1));
            el.innerHTML = '<span class="ll-dragon__picture"><img alt="" draggable="false"></span>'
                + '<span class="ll-dragon__art" aria-hidden="true"></span><span class="ll-dragon__burst" aria-hidden="true">'
                + Array.from({length:10}, (_,j) => `<i style="--angle:${j * 36}deg"></i>`).join('') + '</span>';
            const img = el.querySelector('img');
            img.src = word.image;
            el.hidden = true;
            el.disabled = true;
            board.appendChild(el);
            const egg = {el, word, img, art:el.querySelector('.ll-dragon__art'), hits:0, missed:false};
            el.onclick = () => choose(egg);
            return egg;
        }

        function announce(egg, done) {
            state('intro');
            egg.el.hidden = false;
            board.dataset.count = eggs.filter(item => !item.el.hidden).length;
            egg.el.classList.add('introducing');
            const {intro, audio} = egg.word;
            const sequence = introduction(egg.word);
            let index = 0;
            function repeat() {
                play([sequence[index], audio, intro], () => {
                    if (++index < sequence.length) return after(introGap, repeat);
                    after(520, () => {
                        egg.el.classList.remove('introducing');
                        done();
                    });
                });
            }
            after(280, repeat);
        }
        function playQuestion() {
            // Only the question and isolation clips are checked against
            // all answer choices. Keep introductions in the teaching phase.
            const {question, audio} = target.word;
            play([question, audio]);
        }
        function ask() {
            state('prompt');
            after(340, playQuestion);
        }
        function next(justIntroduced = false) {
            const active = eggs.filter(egg => !egg.el.hidden);
            // Start with a pair, then introduce one new word only when each
            // active picture has been recalled at least once.
            if (active.length < eggs.length && active.every(egg => egg.hits > 0)) {
                announce(eggs[active.length], () => next(true));
                return;
            }
            const unhatched = active.filter(egg => egg.hits < 3);
            if (!unhatched.length) {
                state('flying');
                effect([523,659,784,1047,988,1175,1568], .15);
                after(reduced ? 300 : 2650, () => {
                    state('won');
                    message('win','again');
                });
                return;
            }
            // Teaching already spaces out the questions. Give every unhatched
            // egg equal odds directly afterwards, even the previous target.
            // Between introductions space repeats and favor less practiced eggs.
            let candidates = unhatched;
            if (!justIntroduced && unhatched.length > 1) {
                const spaced = unhatched.filter(egg => egg !== target);
                const lowest = Math.min(...spaced.map(egg => egg.hits));
                candidates = spaced.filter(egg => egg.hits === lowest);
            }
            target = candidates[Math.floor(Math.random() * candidates.length)];
            ask();
        }
        function choose(egg) {
            if (closed || dialog.dataset.state !== 'ready' || egg.el.hidden || egg.missed) return;
            stop();
            state('feedback');
            const word = target.word;
            onAnswer?.({
                word, selectedWord: egg.word, correct: egg === target,
                firstAttempt: !eggs.some(item => item.missed),
                recordingType: word.question && audio.getAttribute('src') === word.question
                    ? 'question' : (word.prompt?.recordingType || 'isolation')
            });
            if (egg !== target) {
                egg.missed = true;
                egg.el.classList.add('missed');
                effect([274,183]);
                after(500, ask);
                return;
            }
            egg.changed = performance.now();
            egg.el.dataset.stage = ++egg.hits;
            setStill(egg, eggs.indexOf(egg));
            egg.el.classList.add('reward');
            effect(egg.hits === 3 ? [659,831,988,1319] : [523,784]);
            const hatched = eggs.filter(item => item.hits === 3).length;
            progress.setAttribute('aria-valuenow',hatched);
            progress.children[eggs.indexOf(egg)].classList.toggle('hatched',egg.hits === 3);
            // Let the 24, 30 and 36-frame Blender actions finish before
            // introducing a picture or rearranging the nests.
            after(reduced ? 480 : egg.hits * 250 + 750, () => {
                egg.el.classList.remove('reward');
                eggs.forEach(item => {
                    item.missed = false;
                    item.el.classList.remove('missed');
                });
                next();
            });
        }

        async function start() {
            stop();
            unavailable.clear();
            target = null;
            message('loading');
            const broken = new Set();
            const deadline = new Promise((_, reject) => { timer = setTimeout(reject, 12000); });
            try {
                // Redeal once without broken pictures. Both hands share the
                // same deadline and scene so Retry cannot start a second loop.
                for (let attempt = 0; attempt < 2; attempt++) {
                    board.replaceChildren();
                    eggs = plan(words.filter(w => !broken.has(w.image)), size, canPair).map(makeEgg);
                    state('loading');
                    progress.setAttribute('aria-valuemax',eggs.length);
                    progress.setAttribute('aria-valuenow',0);
                    progress.innerHTML = icon('egg').repeat(eggs.length);
                    if (eggs.length < 2) return fail();
                    sceneReady = sceneReady || loadScene();
                    const pictures = eggs.map(egg => egg.img.decode().catch(() => broken.add(egg.word.image)));
                    await Promise.race([Promise.all([sceneReady, ...pictures]), deadline]);
                    if (closed) return;
                    if (!eggs.some(egg => broken.has(egg.word.image))) break;
                    if (attempt) return fail();
                }
            } catch (_) {
                if (!closed) fail();
                return;
            } finally {
                clearTimeout(timer);
            }
            notice.hidden = true;
            announce(eggs[0], () => announce(eggs[1], () => next(true)));
        }
        function close() {
            if (closed) return;
            closed = true;
            controller.abort();
            observer.disconnect();
            cancelAnimationFrame(frame);
            scene?.dispose();
            scene = null;
            stop();
            clearTimeout(timer);
            audio.removeAttribute('src');
            audio.load();
            soundContext?.close().catch(() => {});
            dialog.close();
            dialog.remove();
            previous?.focus({preventScroll:true});
            onClose();
        }
        listen.onclick = () => {
            if (resume) resume();
            else if (dialog.dataset.state === 'ready') playQuestion();
        };
        sound.onclick = () => {
            soundOn = !soundOn;
            sound.setAttribute('aria-pressed', String(soundOn));
            if (soundOn) effect([659,988]);
            else soundContext?.suspend().catch(() => {});
        };
        exit.onclick = close;
        dialog.addEventListener('cancel', e => { e.preventDefault(); close(); });
        document.addEventListener('keydown', e => {
            if (dialog.open && !e.defaultPrevented && !e.repeat && !e.ctrlKey && !e.metaKey && !e.altKey && /^[1-4]$/.test(e.key)) {
                const egg = eggs[Number(e.key) - 1];
                if (egg) choose(egg);
            }
        }, {signal:controller.signal});
        document.body.appendChild(dialog);
        dialog.showModal();
        start();
        return close;
    }
    window.LLDragonHatchery = {open};
})();
