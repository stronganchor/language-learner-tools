/* global window, document, Audio */
(function () {
    'use strict';

    const genders = ['masculine', 'feminine'];
    const icons = {
        close: '<path d="m6 6 12 12M6 18 18 6"/>',
        audio: '<path fill="currentColor" d="M3 9h4l5-4v14l-5-4H3z"/><path d="M16 8q4 4 0 8m3-11q7 7 0 14"/>',
        play: '<path fill="currentColor" d="M6 4v16l14-8z"/>',
        again: '<path d="M4 10a8 8 0 1 1 1 7M4 4v6h6"/>',
        star: '<path fill="currentColor" d="m12 2 3.1 6.3L22 9l-5 5 1.2 7-6.2-3.3L5.8 21 7 14 2 9l6.9-.7z"/>',
        heart: '<path fill="currentColor" stroke="#fff8ef" stroke-width="1.5" d="M12 21C-10 9 6-3 12 6C18-3 34 9 12 21Z"/>'
    };

    function icon(key) {
        return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">'
            + icons[key] + '</svg>';
    }

    // Vowel peaks in the recorded laughter, in seconds.
    const laughPeaks = {masculine: [.14, .438, .925], feminine: [.185, .49, .83]};

    function deal(words, count) {
        const deck = words.slice();
        for (let i = deck.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [deck[i], deck[j]] = [deck[j], deck[i]];
        }
        const different = deck.findIndex(word => word.gender !== deck[0].gender);
        if (different >= count && count > 1) deck[count - 1] = deck[different];
        return deck.slice(0, count);
    }

    function open({words, assets, text, onClose, roundSize = 6}) {
        const pool = words.filter(w => genders.includes(w.gender) && w.audio && w.intro && (w.image || w.label));
        const size = Math.max(1, Math.min(Number(roundSize) || 6, pool.length, 10));
        const previous = document.activeElement;
        const dialog = document.createElement('dialog');
        dialog.className = 'll-hungry';
        dialog.setAttribute('aria-label', text.title);
        dialog.innerHTML = `
            <canvas class="ll-hungry__world" aria-hidden="true"></canvas>
            <img class="ll-hungry__still" hidden alt="">
            <div class="ll-hungry__loading" role="status"></div>
            <div class="ll-hungry__bar">
                <div class="ll-hungry__progress" role="progressbar" aria-valuemin="0">${icon('star').repeat(size)}</div>
                <button type="button" data-monsters-close>${icon('close')}</button>
            </div>
            <div class="ll-hungry__scene">
                ${genders.map(gender => `<button type="button" data-monster="${gender}">
                    <span class="ll-hungry__voice">${icon('audio')}</span>
                    <span class="ll-hungry__reaction">${icon('heart')}${icon('star')}${icon('close')}</span>
                </button>`).join('')}
                <div class="ll-hungry__tray">
                    <button type="button" data-monsters-replay>
                        <span class="ll-hungry__card"></span>
                        <span class="ll-hungry__listen">${icon('audio')}</span>
                    </button>
                </div>
            </div>
            <div class="ll-hungry__status" hidden>
                <strong role="status"></strong>
                <button type="button" data-monsters-again>${icon('again')}</button>
            </div>`;
        const get = selector => dialog.querySelector(selector);
        const exit = get('[data-monsters-close]');
        const replay = get('[data-monsters-replay]');
        const card = get('.ll-hungry__card');
        const notice = get('.ll-hungry__status');
        const again = get('[data-monsters-again]');
        const progress = get('[role="progressbar"]');
        const stars = Array.from(progress.children);
        const monsters = Array.from(dialog.querySelectorAll('[data-monster]'));
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        const audio = new Audio();
        let deck, index, retry, drag, stopClip, flight, closed = false;
        const target = () => deck[index];
        const match = () => monsters.find(button => button.dataset.monster === target().gender);

        const canvas = get('canvas');
        const still = get('.ll-hungry__still');
        const controller = new AbortController();
        const {signal} = controller;
        const media = assets.base + 'media/hungry-monsters/';
        const version = '?ver=' + encodeURIComponent(assets.version);
        const bounds = new Map();
        let scene, frame, hover, active, speaking, sceneTimeout;
        let lastFrame = 0, lastPhase;

        function position(button, box) {
            bounds.set(button, box);
            for (const key of ['left', 'top', 'width', 'height']) {
                const px = Math.round(box[key]) + 'px';
                if (button.style[key] !== px) button.style[key] = px;
            }
        }

        function draw(time) {
            if (!scene || closed) return;
            frame = requestAnimationFrame(draw);
            const phase = dialog.dataset.state;
            // Reduced motion only needs a new frame after a change or resize.
            if (lastFrame && phase === lastPhase && (reduced.matches || time - lastFrame < 28)) return;
            lastFrame = time;
            lastPhase = phase;
            scene.render(time, {
                phase, gender: speaking || active, hover: phase === 'ready' ? hover : null,
                voiceTime: speaking ? audio.currentTime : 0,
                voiceDuration: speaking ? audio.duration : 0,
                beats: speaking ? laughPeaks[speaking] : null
            });
            for (const button of monsters) position(button, scene.bounds(button.dataset.monster));
        }

        // A WebGL-free browser gets a still from the same 3D scene. Project
        // both tap regions into the actual letterboxed image on every resize.
        function fitStill() {
            const width = dialog.clientWidth, height = dialog.clientHeight;
            const tall = width <= 1.1 * height;
            const ratio = tall ? .55 : 1.6;
            const w = Math.min(width, height * ratio), h = w / ratio;
            const url = media + (tall ? 'tall.webp' : 'wide.webp') + version;
            if (still.getAttribute('src') !== url) still.src = url;
            for (const [i, button] of monsters.entries()) {
                const x = (width - w) / 2 + w * (tall ? (.248 + .504 * i) : (.205 + .59 * i));
                const y = (height - h) / 2 + h * (tall ? .706 : .54);
                const bw = w * (tall ? .47 : .36), bh = h * (tall ? .267 : .58);
                position(button, {
                    left: x - bw/2, top: y - bh/2, width: bw, height: bh,
                    mouthX: x + (i ? -.007 : .007) * w, mouthY: y + bh * .22
                });
            }
        }

        function resize() {
            if (scene) {
                scene.resize();
                lastFrame = 0;
            } else if (dialog.dataset.renderer === 'fallback') {
                fitStill();
            }
        }

        function fallback() {
            if (closed || dialog.dataset.renderer === 'fallback') return;
            clearTimeout(sceneTimeout);
            cancelAnimationFrame(frame);
            const initial = !dialog.dataset.renderer;
            dialog.dataset.renderer = 'fallback';
            controller.abort();
            scene?.dispose();
            scene = null;
            canvas.hidden = true;
            still.hidden = false;
            fitStill();
            if (initial) start();
        }

        async function load() {
            state('loading');
            sceneTimeout = setTimeout(fallback, 15000);
            try {
                const {createScene} = await import(assets.base + 'js/hungry-monsters-scene.js' + version);
                if (closed || dialog.dataset.renderer) return;
                const nextScene = await createScene(canvas, {
                    assets: assets.base, signal, reduced: reduced.matches
                });
                if (closed || dialog.dataset.renderer) {
                    nextScene.dispose();
                    return;
                }
                clearTimeout(sceneTimeout);
                scene = nextScene;
                scene.resize();
                draw(performance.now());
                dialog.dataset.renderer = 'webgl';
            } catch (_) {
                if (!closed) fallback();
                return;
            }
            start();
        }

        const observer = new ResizeObserver(resize);
        observer.observe(dialog);
        canvas.addEventListener('webglcontextlost', fallback, {signal});

        function state(name) {
            dialog.dataset.state = name;
            for (const button of monsters) button.setAttribute('aria-disabled', String(name !== 'ready'));
            replay.setAttribute('aria-disabled', String(name !== 'ready'));
        }

        function fillStars() {
            progress.setAttribute('aria-valuenow', String(index));
            stars.forEach((star, i) => star.classList.toggle('filled', i < index));
        }

        function noticeFor(action, needsGesture = false) {
            notice.hidden = false;
            retry = action;
            state(action ? 'retry' : 'won');
            get('[role="status"]').textContent = needsGesture ? text.title : (action ? text.error : text.win);
            again.setAttribute('aria-label', needsGesture ? text.play : (action ? text.retry : text.again));
            again.innerHTML = icon(action ? 'play' : 'again');
            again.focus({preventScroll:true});
        }

        // A failed or gesture-blocked clip resumes at that clip. No wrong
        // replay, audio failure or interrupted introduction earns a star.
        function clip(url, onDone, speaker) {
            const phase = dialog.dataset.state;
            let deadline;
            function finish(result, needsGesture = false) {
                if (stopClip !== finish) return;
                clearTimeout(deadline);
                audio.onended = audio.onerror = audio.onplaying = audio.ontimeupdate = null;
                audio.pause();
                stopClip = null;
                speaker?.classList.remove('speaking');
                speaking = null;
                if (closed) return;
                if (result) onDone();
                else noticeFor(() => {
                    state(phase);
                    clip(url, onDone, speaker);
                }, needsGesture);
            }
            function watch() {
                clearTimeout(deadline);
                deadline = setTimeout(() => finish(false), 15000);
            }
            stopClip = finish;
            audio.onended = () => finish(true);
            audio.onerror = () => finish(false);
            audio.onplaying = () => {
                speaking = speaker?.dataset.monster;
                speaker?.classList.add('speaking');
            };
            audio.ontimeupdate = watch;
            audio.src = url;
            watch();
            audio.play().catch(error => finish(false, error?.name === 'NotAllowedError'));
        }

        // Every noun gets the same two cues in the same order. The gender
        // of the word is only consulted once the player feeds a monster.
        function prompt() {
            active = null;
            state('isolation');
            clip(target().audio, () => {
                state('laugh');
                clip(assets.masculine, () => {
                    clip(assets.feminine, () => state('ready'), monsters[1]);
                }, monsters[0]);
            });
        }

        function next() {
            active = null;
            fillStars();
            if (index === deck.length) {
                noticeFor(null);
                return;
            }
            const word = target();
            state('loading');
            card.style.visibility = '';
            replay.dataset.wordId = String(word.id);
            card.textContent = word.label || '';
            if (word.image) {
                const img = new Image();
                img.draggable = false;
                img.alt = word.label || '';
                img.onerror = () => {
                    if (!card.contains(img)) return;
                    if (word.label) card.textContent = word.label;
                    else card.innerHTML = icon('audio');
                };
                card.replaceChildren(img);
                img.src = word.image;
            }
            prompt();
        }

        function start() {
            if (!pool.length) { noticeFor(start); return; }
            deck = deal(pool, size);
            index = 0;
            next();
        }

        function dragOffset(event) {
            return 'translate(' + (event.clientX - drag.x) + 'px,' + (event.clientY - drag.y) + 'px)';
        }

        // Animate to the mouth in viewport coordinates, including a card
        // released mid-drag on a small screen.
        async function feed(button, from = 'none') {
            if (closed || dialog.dataset.state !== 'ready') return;
            active = button.dataset.monster;
            state('eating');
            drag = null;
            card.style.transform = '';
            const meal = card.getBoundingClientRect();
            const mouth = bounds.get(button);
            const dx = mouth.mouthX - meal.left - meal.width/2;
            const dy = mouth.mouthY - meal.top - meal.height/2;
            const bite = 'translate(' + dx + 'px,' + dy + 'px) scale(.1) rotate(16deg)';
            async function move(frames, duration) {
                flight = card.animate(frames, {duration:reduced.matches ? 40 : duration, easing:'ease-in-out', fill:'forwards'});
                await flight.finished.catch(() => {});
            }
            await move([{transform:from}, {transform:bite}], 410);
            if (closed) return;
            const right = button === match();
            card.style.visibility = 'hidden';
            flight.cancel();
            state(right ? 'chew' : 'spit');
            button.classList.add(dialog.dataset.state);
            await new Promise(resolve => setTimeout(resolve, reduced.matches ? 90 : 550));
            if (closed) return;
            button.classList.remove('chew','spit');
            if (right) {
                state('intro');
                clip(target().intro, () => { index++; next(); }, button);
            } else {
                card.style.visibility = '';
                await move([{transform:bite}, {transform:'translateY(-12%) scale(1.05)'}, {transform:'none'}], 400);
                if (closed) return;
                flight.cancel();
                prompt();
            }
        }

        function close() {
            if (closed) return;
            closed = true;
            controller.abort();
            clearTimeout(sceneTimeout);
            cancelAnimationFrame(frame);
            observer.disconnect();
            scene?.dispose();
            stopClip?.(false);
            audio.removeAttribute('src');
            audio.load();
            flight?.cancel();
            dialog.close();
            dialog.remove();
            previous?.focus({preventScroll:true});
            onClose();
        }

        progress.setAttribute('aria-label', text.progress);
        progress.setAttribute('aria-valuemax', String(size));
        exit.setAttribute('aria-label', text.close);
        exit.onclick = close;
        replay.setAttribute('aria-label', text.replayAudio);
        replay.onclick = () => { if (dialog.dataset.state === 'ready') prompt(); };
        again.onclick = () => {
            notice.hidden = true;
            if (retry) retry();
            else start();
        };
        for (const button of monsters) {
            button.setAttribute('aria-label', text[button.dataset.monster]);
            button.onpointerenter = event => {
                if (event.pointerType === 'mouse') hover = button.dataset.monster;
            };
            button.onpointerleave = () => { hover = null; };
            button.onclick = () => feed(button);
        }

        replay.onpointerdown = event => {
            if (dialog.dataset.state !== 'ready' || drag || !event.isPrimary || event.button !== 0) return;
            drag = {x:event.clientX, y:event.clientY};
            replay.setPointerCapture(event.pointerId);
        };
        replay.onpointermove = event => {
            if (!drag || !event.isPrimary) return;
            card.style.transform = dragOffset(event);
        };
        replay.onpointerup = event => {
            if (!drag || !event.isPrimary) return;
            const button = monsters.find(monster => {
                const box = monster.getBoundingClientRect();
                return event.clientX >= box.left && event.clientX < box.right
                    && event.clientY >= box.top && event.clientY < box.bottom;
            });
            if (button) feed(button, dragOffset(event));
            card.style.transform = '';
            drag = null;
        };
        replay.onpointercancel = () => { drag = null; card.style.transform = ''; };
        dialog.oncancel = event => { event.preventDefault(); close(); };
        dialog.onkeydown = event => {
            if (event.repeat || event.ctrlKey || event.metaKey || event.altKey) return;
            if (event.key === '1' || event.key === '2') feed(monsters[Number(event.key) - 1]);
        };
        document.body.append(dialog);
        get('.ll-hungry__loading').textContent = text.loading;
        dialog.showModal();
        load();
        return close;
    }

    window.LLHungryMonsters = {open};
})();
