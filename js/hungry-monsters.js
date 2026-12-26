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

    function shuffle(items) {
        const deck = items.slice();
        for (let i = deck.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [deck[i], deck[j]] = [deck[j], deck[i]];
        }
        return deck;
    }

    // Each monster uses every take before reshuffling. Avoid repeats across
    // the boundary too, and never choose the intonation from the answer.
    function voicePicker(sources) {
        const takes = [].concat(sources);
        let remaining = [], last;
        return () => {
            if (!remaining.length) {
                remaining = shuffle(takes);
                if (remaining.length > 1 && remaining[0] === last) remaining.push(remaining.shift());
            }
            last = remaining.shift();
            return last;
        };
    }

    function deal(words, count) {
        // Choose review targets within each gender, then hide the selection
        // order so neither the first monster nor a fixed pattern gives a hint.
        const ranked = shuffle(words).sort((a,b) => (b.game_priority || 0) - (a.game_priority || 0));
        const half = Math.floor(count / 2);
        const deck = genders.flatMap(gender => ranked.filter(word => word.gender === gender).slice(0, half));
        if (count % 2) deck.push(ranked.find(word => !deck.includes(word)));
        return shuffle(deck);
    }

    function open({words, assets, text, onClose, onAnswer, roundSize = 6}) {
        const pool = words.filter(w => genders.includes(w.gender) && w.audio && w.intro && (w.image || w.label));
        const pairs = Math.min(...genders.map(gender => pool.filter(word => word.gender === gender).length));
        if (!pairs) throw new Error('not_enough_compatible_words');
        const size = Math.min(Math.max(2, Math.floor(Number(roundSize) || 6)), pool.length, 2 * pairs + 1, 10);
        const previous = document.activeElement;
        const dialog = document.createElement('dialog');
        dialog.className = 'll-hungry';
        dialog.setAttribute('aria-label', text.title);
        dialog.innerHTML = `
            <canvas class="ll-hungry__world" aria-hidden="true"></canvas>
            <img class="ll-hungry__still" hidden alt="">
            <div class="ll-hungry__loading">
                <span class="ll-game-loading-indicator" aria-hidden="true"></span>
                <span class="ll-game-loading-label" role="status"></span>
            </div>
            <div class="ll-hungry__bar">
                <div class="ll-hungry__progress" role="progressbar" aria-valuemin="0"></div>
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
                <svg class="ll-hungry__arrows" hidden aria-hidden="true" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path/><path/>
                </svg>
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
        const arrows = get('.ll-hungry__arrows');
        const monsters = Array.from(dialog.querySelectorAll('[data-monster]'));
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        const audio = new Audio();
        const voices = Object.fromEntries(genders.map(gender => [gender, voicePicker(assets[gender])]));
        let deck, index, retry, drag, stopClip, flight, hintTimer, closed = false;
        let firstAttempt, recordingType;
        const target = () => deck[index];
        const match = () => monsters.find(button => button.dataset.monster === target().gender);
        const canFeed = () => ['retrieve', 'isolation', 'voice', 'ready'].includes(dialog.dataset.state);

        const canvas = get('canvas');
        const still = get('.ll-hungry__still');
        const controller = new AbortController();
        const {signal} = controller;
        const media = assets.base + 'media/hungry-monsters/';
        const version = '?ver=' + encodeURIComponent(assets.version);
        const bounds = new Map();
        let scene, frame, hover, active, speaking, sceneTimeout;
        let lastFrame = 0, lastPhase, picture;

        function measureCard() {
            const {left,top,width,height} = replay.getBoundingClientRect();
            picture = {x:left+width/2, y:top+height/2, width, height};
        }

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
                phase, picture, gender: speaking || active, hover: canFeed() ? hover : null,
                voiceTime: speaking || phase === 'chew' ? audio.currentTime : 0,
                voiceDuration: speaking ? audio.duration : 0
            });
            for (const button of monsters) position(button, scene.bounds(button.dataset.monster));
            if (!arrows.hasAttribute('hidden')) placeArrows();
        }

        // A WebGL-free browser gets a still from the same 3D scene. Project
        // both tap regions into the actual letterboxed image on every resize.
        function fitStill() {
            const width = dialog.clientWidth, height = dialog.clientHeight;
            const tall = width <= 1.1 * height;
            const ratio = tall ? .55 : 1.6;
            const w = Math.min(width, height * ratio), h = w / ratio;
            const pointing = ['present','present-voice'].includes(dialog.dataset.state);
            const url = media + (tall ? 'tall' : 'wide') + (pointing ? '-' + active : '') + '.webp' + version;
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
            measureCard();
            if (scene) {
                scene.resize();
                lastFrame = 0;
            } else if (dialog.dataset.renderer === 'fallback') {
                fitStill();
                if (!arrows.hasAttribute('hidden')) placeArrows();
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
                dialog.dataset.renderer = 'webgl';
                measureCard();
                draw(performance.now());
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
            if (dialog.dataset.state === 'ready') clearHint();
            dialog.dataset.state = name;
            lastFrame = 0;
            if (dialog.dataset.renderer === 'fallback') fitStill();
            for (const button of monsters) button.setAttribute('aria-disabled', String(!canFeed()));
            replay.setAttribute('aria-disabled', String(name !== 'ready'));
            if (name === 'ready') scheduleHint();
        }

        // Both paths use the same styling and the two projected mouths.
        // Nothing about these arrows depends on the gender of the noun.
        function placeArrows() {
            const {x,y,width:w,height:h} = picture;
            const tall = dialog.clientWidth <= 1.1*dialog.clientHeight;
            const paths = monsters.map((monster,i) => {
                const box = bounds.get(monster);
                if (!box) return '';
                const side = i ? 1 : -1;
                const sx = x + side*w*(tall ? .24 : .39);
                const sy = y + h*(tall ? .65 : .53);
                const ex = box.mouthX - side*box.width*(tall ? .05 : .21);
                const ey = tall ? box.top + box.height*.06 : box.mouthY + box.height*.075;
                const cx = tall ? ex : sx+side*w*.26;
                const cy = tall ? sy+(ey-sy)*.22 : Math.min(dialog.clientHeight*.93,Math.max(sy,ey)+h*.54);
                const angle = Math.atan2(ey-cy,ex-cx);
                const length = Math.min(26, Math.max(10, w*.099), Math.hypot(ex-sx,ey-sy)*.34);
                const head = a => (ex-length*Math.cos(a))+' '+(ey-length*Math.sin(a));
                return 'M'+sx+' '+sy+' Q'+cx+' '+cy+' '+ex+' '+ey+
                    ' M'+head(angle-.68)+' L'+ex+' '+ey+' '+head(angle+.68);
            });
            for (const path of arrows.children) path.setAttribute('d',paths.join(' '));
        }

        function scheduleHint() {
            clearTimeout(hintTimer);
            hintTimer = setTimeout(() => {
                if (closed || drag || dialog.dataset.state !== 'ready') return;
                measureCard();
                placeArrows();
                arrows.removeAttribute('hidden');
                if (target().question) clip(target().question, () => {}, {optional:true});
            }, 4000);
        }
        function clearHint() {
            clearTimeout(hintTimer);
            arrows.setAttribute('hidden', '');
            if (dialog.dataset.state === 'ready') stopClip?.(null);
        }

        function noticeFor(action, needsGesture = false) {
            notice.hidden = false;
            retry = action;
            state(action ? 'retry' : 'won');
            const status = notice.querySelector('[role="status"]');
            status.hidden = needsGesture;
            status.textContent = needsGesture ? '' : (action ? text.error : text.win);
            again.setAttribute('aria-label', needsGesture ? text.play : (action ? text.retry : text.again));
            again.innerHTML = icon(action ? 'play' : 'again');
            again.focus({preventScroll:true});
        }

        // A failed or gesture-blocked clip resumes at that clip. No wrong
        // replay, audio failure or interrupted introduction earns a star.
        function clip(url, onDone, options = {}) {
            if (closed) return;
            const {speaker, optional} = options;
            if (!url && optional) return onDone();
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
                lastFrame = 0;
                if (closed || result === null) return;
                if (result || optional) onDone();
                else noticeFor(() => {
                    state(phase);
                    clip(url, onDone, options);
                }, needsGesture);
            }
            function watch() {
                clearTimeout(deadline);
                deadline = setTimeout(() => finish(false), optional ? 3500 : 15000);
            }
            stopClip = finish;
            audio.onended = () => finish(true);
            audio.onerror = () => finish(false);
            audio.onplaying = () => {
                if (phase === 'isolation') recordingType = 'isolation';
                if (phase === 'ready' && url === target().question) recordingType = 'question';
                lastFrame = 0;
                speaking = speaker?.dataset.monster;
                speaker?.classList.add('speaking');
            };
            audio.ontimeupdate = watch;
            audio.src = url;
            watch();
            audio.play().catch(error => finish(false, error?.name === 'NotAllowedError'));
        }

        function voice(button, onDone) {
            clip(voices[button.dataset.monster](), onDone, {speaker:button});
        }

        // Unless the learner has already answered, give both cues in a
        // fixed order. During recall neither monster signals the answer.
        function prompt() {
            active = null;
            state('isolation');
            clip(target().audio, () => {
                state('voice');
                voice(monsters[0], () => voice(monsters[1], () => state('ready')));
            });
        }

        function showPicture(container, word) {
            container.textContent = word.label || '';
            if (!word.image) return;
            const img = new Image();
            img.draggable = false;
            img.alt = word.label || '';
            img.onerror = () => {
                if (!container.contains(img)) return;
                if (word.label) container.textContent = word.label;
                else container.innerHTML = icon('audio');
            };
            container.replaceChildren(img);
            img.src = word.image;
        }

        function showCard() {
            replay.dataset.wordId = String(target().id);
            card.style.visibility = '';
            showPicture(card, target());
        }

        async function move(frames, duration) {
            if (reduced.matches) return;
            flight = card.animate(frames, {duration, easing:'ease-in-out', fill:'forwards'});
            await flight.finished.catch(() => {});
        }

        // Store each picture in the same slot from which it will be dealt.
        // The remaining queue stays visible until those cards are eaten.
        function slotTransform(slot) {
            const dest = slot.getBoundingClientRect();
            const src = replay.getBoundingClientRect();
            const dx = dest.left + dest.width/2 - src.left - src.width/2;
            const dy = dest.top + dest.height/2 - src.top - src.height/2;
            return 'translate('+dx+'px,'+dy+'px) scale('+dest.width/src.width+')';
        }

        async function storeCard() {
            active = null;
            state('store');
            const slot = progress.children[index];
            await move([{transform:'none'}, {transform:slotTransform(slot)}], 440);
            if (closed) return;
            slot.classList.add('waiting');
            card.style.visibility = 'hidden';
            flight?.cancel();
            index++;
            if (index < deck.length) present();
            else {
                index = 0;
                next();
            }
        }

        function present() {
            showCard();
            active = target().gender;
            state('present');
            const button = match();
            clip(target().intro, () => {
                state('present-voice');
                voice(button, storeCard);
            });
        }

        async function retrieve(frames, duration) {
            active = null;
            state('retrieve');
            await move(frames, duration);
            // An early choice cancels this flight and starts a new one.
            // Its animation and audio now belong to feed().
            if (closed || dialog.dataset.state !== 'retrieve') return;
            flight?.cancel();
            prompt();
        }

        function next() {
            active = null;
            firstAttempt = true;
            // A learner can answer during retrieval, before either cue plays.
            recordingType = '';
            progress.setAttribute('aria-valuenow', String(index));
            if (index === deck.length) {
                noticeFor(null);
                return;
            }
            const slot = progress.children[index];
            slot.classList.add('current');
            showCard();
            retrieve([{transform:slotTransform(slot)}, {transform:'none'}], 330);
        }

        function start() {
            deck = deal(pool, size);
            index = 0;
            measureCard();
            progress.setAttribute('aria-valuenow', '0');
            progress.replaceChildren(...deck.map(word => {
                const slot = document.createElement('span');
                slot.className = 'll-hungry__slot';
                slot.setAttribute('aria-hidden','true');
                slot.innerHTML = icon('star') + '<span></span>';
                showPicture(slot.lastElementChild, word);
                return slot;
            }));
            present();
        }

        function dragOffset(event) {
            return 'translate(' + (event.clientX - drag.x) + 'px,' + (event.clientY - drag.y) + 'px)';
        }

        // Animate to the mouth in viewport coordinates, including a card
        // released mid-drag on a small screen.
        async function feed(button) {
            if (closed || !canFeed()) return;
            const from = getComputedStyle(card).transform;
            stopClip?.(null);
            flight?.cancel();
            active = button.dataset.monster;
            state('eating');
            const right = button === match();
            onAnswer?.({word: target(), correct: right, firstAttempt, recordingType});
            firstAttempt = false;
            drag = null;
            card.style.transform = '';
            const meal = card.getBoundingClientRect();
            const mouth = bounds.get(button);
            const dx = mouth.mouthX - meal.left - meal.width/2;
            const dy = mouth.mouthY - meal.top - meal.height/2;
            const bite = 'translate(' + dx + 'px,' + dy + 'px) scale(.1) rotate(16deg)';
            await move([{transform:from}, {transform:bite}], 410);
            if (closed) return;
            card.style.visibility = 'hidden';
            flight?.cancel();
            state(right ? 'chew' : 'spit');
            button.classList.add(dialog.dataset.state);
            if (right) {
                clip(assets.munch, () => {
                    active = null;
                    button.classList.remove('chew');
                    state('reward');
                    const slot = progress.children[index];
                    slot.classList.remove('waiting','current');
                    slot.classList.add('filled');
                    clip(assets.correct, () => {
                        // Both monsters rest while the narrator repeats the introduction.
                        state('intro');
                        clip(target().intro, () => { index++; next(); });
                    }, {optional:true});
                }, {optional:true});
            } else {
                await new Promise(resolve => setTimeout(resolve, reduced.matches ? 90 : 550));
                if (closed) return;
                button.classList.remove('spit');
                card.style.visibility = '';
                retrieve([{transform:bite}, {transform:'translateY(-12%) scale(1.05)'}, {transform:'none'}], 400);
            }
        }

        function close() {
            if (closed) return;
            closed = true;
            clearHint();
            controller.abort();
            clearTimeout(sceneTimeout);
            cancelAnimationFrame(frame);
            observer.disconnect();
            scene?.dispose();
            stopClip?.(null);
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
            if (!canFeed() || drag || !event.isPrimary || event.button !== 0) return;
            clearHint();
            if (dialog.dataset.state === 'retrieve') flight?.cancel();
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
            if (button) {
                card.style.transform = dragOffset(event);
                feed(button);
            } else if (dialog.dataset.state === 'ready') scheduleHint();
            card.style.transform = '';
            drag = null;
        };
        replay.onpointercancel = () => {
            drag = null;
            card.style.transform = '';
            if (dialog.dataset.state === 'ready') scheduleHint();
        };
        dialog.oncancel = event => { event.preventDefault(); close(); };
        dialog.onkeydown = event => {
            if (event.repeat || event.ctrlKey || event.metaKey || event.altKey) return;
            if (event.key === '1' || event.key === '2') feed(monsters[Number(event.key) - 1]);
        };
        document.body.append(dialog);
        get('.ll-game-loading-label').textContent = text.loading;
        dialog.showModal();
        load();
        return close;
    }

    window.LLHungryMonsters = {open};
})();
