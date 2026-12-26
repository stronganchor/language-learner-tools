/* global window, document */
(function () {
    'use strict';

    const version = document.currentScript?.src?.split('?')[1] || 'pond=1';
    const icons = {
        close: '<path d="m6 6 12 12M6 18 18 6"/>',
        sound: '<path d="M9 18V5l11-2v13M9 9l11-2"/><ellipse cx="6" cy="18" rx="3" ry="2.7"/><ellipse cx="17" cy="16" rx="3" ry="2.7"/>',
        replayAudio: '<path fill="currentColor" d="M3 9h4l5-4v14l-5-4H3z"/><path d="M16 8q4 4 0 8m3-11q7 7 0 14"/>',
        play: '<path fill="currentColor" d="M6 4v16l14-8z"/>',
        mode: '<path d="M4 11a8 8 0 0 1 14-5l2 3M15 9h5V4M20 13A8 8 0 0 1 6 18l-2-3M9 15H4v5"/>',
        flag: '<path d="M5 22V3m0 0q4-2 8 0t8 0v11q-4 2-8 0t-8 0z" fill="#ff684c"/>',
        check: '<path d="m4 12 5 5L20 6"/>',
        gameOver: '<path d="M2 13q2.5-3 5 0t5 0 5 0 5 0M2 19q2.5-3 5 0t5 0 5 0 5 0"/><circle cx="9" cy="6" r="2"/><circle cx="16" cy="8" r="1"/>',
        error: '<path d="M12 3 2 21h20zM12 10v4m0 3v.1"/>',
        again: '<path d="M4 10a8 8 0 1 1 1 7M4 4v6h6"/>'
    };
    const svg = key => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + icons[key] + '</svg>';

    function shuffle(items) {
        const result = items.slice();
        for (let i = result.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [result[i], result[j]] = [result[j], result[i]];
        }
        return result;
    }

    // Use the bounded launch pool. A valid target needs two mutually compatible
    // distractors, including the exclusions for the recording actually heard.
    function planner(words, canPair) {
        const allowed = new Map();
        const pair = (a,b) => {
            const key = a.id + '/' + b.id;
            if (!allowed.has(key)) {
                allowed.set(key, a.id !== b.id && a.image !== b.image && a.audio !== b.audio
                    && (!a.label || !b.label || a.label.normalize().toLowerCase() !== b.label.normalize().toLowerCase())
                    && canPair(a,b));
            }
            return allowed.get(key);
        };
        return function plan(excluded, recent, withWords) {
            const pool = shuffle(words.filter(w => !excluded.has(w) && (!withWords || w.label)));
            // Use each playable target before repeating, with outstanding
            // goals first. The distractors and the landing lane stay random.
            const order = pool.slice().sort((a,b) => recent.lastIndexOf(a) - recent.lastIndexOf(b)
                || (b.game_priority || 0) - (a.game_priority || 0));
            for (const target of order) {
                const compatible = pool.filter(w => pair(target,w));
                for (const first of compatible) {
                    const second = compatible.find(w => pair(first,w));
                    if (second) return {target, row:shuffle([target,first,second])};
                }
            }
            return null;
        };
    }

    function imageFor(word) {
        const img = new Image();
        img.alt = '';
        img.draggable = false;
        img.src = word.image;
        return img;
    }

    function open({words, canPair, text, assets, roundSize, onClose, onAnswer, preReader = false, mistakeLimit = 1}) {
        const dialog = document.createElement('dialog');
        const previous = document.activeElement;
        const controller = new AbortController();
        const signal = controller.signal;
        let mediaDeadline = 0;
        const plan = planner(words, canPair);
        const blocked = new Set();
        const recent = [];
        const count = Math.max(1, Math.min(6, Number(roundSize) || 6));
        const missed = new Set();
        const initial = {
            step:0, lane:0, standing:0, jump:0, shore:0, wrong:-1, miss:0, won:false,
            mistakes:0, sinking:false, lost:false, reveal:-1
        };
        const state = {
            ...initial, count, missed,
            reduced:window.matchMedia('(prefers-reduced-motion: reduce)').matches
        };
        const asset = file => assets + 'media/frog-pond/' + file + '?' + version;
        const audio = new Audio();
        const sounds = {};
        let enabled = true, closed = false, request = 0, sequence = 0, mode = 0;
        let scene, frame, current, animation, lastRender = 0, dirty = true;
        let width = 0, height = 0, playId = 0, positionChoices = false;
        let maxPixels = 1450000, slowFrames = 0;
        const modes = ['audioPrompt','imagePrompt','wordPrompt'];
        dialog.className = 'll-frog';
        dialog.dataset.state = 'loading';
        dialog.setAttribute('aria-label',text.title);
        dialog.innerHTML = '<canvas aria-hidden="true"></canvas>'
            + '<canvas class="ll-frog__water" aria-hidden="true"></canvas>'
            + '<div class="ll-frog__bar"><button type="button" data-frog-sound aria-pressed="true"></button>'
            + '<button type="button" data-frog-mode hidden></button>'
            + '<div class="ll-frog__progress" role="progressbar"></div>'
            + '<button type="button" data-frog-close></button></div>'
            + '<div class="ll-frog__stage" hidden><div class="ll-frog__prompt"></div>'
            + '<button type="button" data-frog-audio></button>'
            + '<div class="ll-frog__pads"></div></div>'
            + '<div class="ll-frog__notice"><span class="ll-game-loading-indicator" aria-hidden="true"></span>'
            + '<strong id="ll-frog-status" role="status"></strong>'
            + '<button type="button" data-frog-again aria-describedby="ll-frog-status" hidden></button></div>';
        const get = query => dialog.querySelector(query);
        const canvas = get('canvas'), stage = get('.ll-frog__stage'), prompt = get('.ll-frog__prompt');
        const notice = get('.ll-frog__notice'), again = get('[data-frog-again]');
        const status = get('[role="status"]');
        if (preReader) {
            notice.classList.add('ll-frog__notice--picture');
            status.insertAdjacentHTML('afterend', '<span aria-hidden="true"></span>');
        }
        const bar = get('.ll-frog__progress'), pads = get('.ll-frog__pads');
        const toggle = get('[data-frog-sound]'), switcher = get('[data-frog-mode]');
        const listen = get('[data-frog-audio]'), exit = get('[data-frog-close]');
        function button(el, key, title = text[key]) {
            el.innerHTML = svg(key);
            el.title = title;
            el.setAttribute('aria-label',title);
        }
        button(exit,'close');
        button(toggle,'sound');
        button(switcher,'mode');
        button(listen,'replayAudio');
        bar.setAttribute('aria-label',text.progress);
        bar.setAttribute('aria-valuemin','0');
        bar.setAttribute('aria-valuemax',String(count));
        const dots = Array.from({length:count}, () => bar.appendChild(document.createElement('i')));
        bar.insertAdjacentHTML('beforeend',svg('flag'));
        const choices = Array.from({length:3}, (_,i) => {
            const el = document.createElement('button');
            el.type = 'button';
            el.className = 'll-frog__choice';
            el.addEventListener('click',() => choose(i));
            return pads.appendChild(el);
        });
        function progress() {
            bar.setAttribute('aria-valuenow',String(state.step));
            dots.forEach((dot,i) => dot.classList.toggle('filled',i<state.step));
        }
        function message(key,action) {
            stage.hidden = !(key==='gameOver' && state.reveal>=0);
            notice.hidden = false;
            const loading = key === 'loading';
            get('.ll-game-loading-indicator').hidden = !loading;
            status.classList.toggle('ll-game-loading-label', loading);
            status.textContent = text[key];
            if (preReader) status.nextElementSibling.innerHTML = loading ? '' : svg(key === 'win' ? 'check' : key);
            again.hidden = !action;
            if (action) {
                if (preReader) button(again,'again',text[action]);
                else again.textContent = text[action];
                again.focus({preventScroll:true});
            }
        }
        function restartClip(clip) {
            // play() restarts an ended clip. Seeking first can make WebKit
            // silently pause the automatic answer replay at zero seconds.
            if (!clip.ended) clip.currentTime = 0;
            return clip.play();
        }
        function effect(name) {
            if (!enabled || closed) return;
            restartClip(sounds[name])?.catch(() => {});
        }
        function stopEffects() {
            Object.values(sounds).forEach(clip => clip.pause());
        }
        function stopAudio() {
            ++playId;
            clearTimeout(mediaDeadline);
            audio.pause();
            listen.classList.remove('playing','waiting');
        }
        function play() {
            const reviewing = state.lost && state.reveal>=0;
            if (closed || mode || (!reviewing && dialog.dataset.state !== 'ready')) return;
            stopAudio();
            // On reduced motion a jump finishes before its splash or landing
            // sound. Keep the next word clear even when replay starts early.
            stopEffects();
            const id = playId;
            if (audio.error || audio.src !== current.target.audio) audio.src = current.target.audio;
            listen.classList.add('playing');
            button(listen,'replayAudio');
            if (!reviewing) mediaDeadline = setTimeout(() => { if (playId===id && !closed) error(); },15000);
            Promise.resolve(restartClip(audio)).then(() => {
                if (playId!==id || closed) return;
                clearTimeout(mediaDeadline);
                if (!reviewing) choices.forEach((el,i)=>el.disabled=missed.has(i));
            }).catch(err => {
                if (id !== playId || closed) return;
                clearTimeout(mediaDeadline);
                listen.classList.remove('playing');
                if (reviewing || err.name === 'NotAllowedError') {
                    button(listen,'play',text.replayAudio);
                    listen.classList.add('waiting');
                    return;
                }
                // A departed recording must not leave three unanswerable options.
                blocked.add(current.target);
                next();
            });
        }
        audio.onended = () => listen.classList.remove('playing');

        function error() {
            if (closed) return;
            stopAudio();
            dialog.dataset.state = 'error';
            message('error','retry');
        }
        // WebKit can stop presenting WebGL frames after resizing the drawing
        // buffer. Keep a bounded square there, as in Dragon Hatchery. The
        // camera and the answer buttons still use the actual viewport.
        const stableBuffer = navigator.vendor === 'Apple Computer, Inc.';
        let bufferReady = false;
        function resize() {
            width = dialog.clientWidth;
            height = dialog.clientHeight;
            const scale = Math.min(window.devicePixelRatio || 1, 2, Math.sqrt(maxPixels / Math.max(1,width*height)));
            if (!stableBuffer) {
                canvas.width = Math.round(width*scale);
                canvas.height = Math.round(height*scale);
            } else if (!bufferReady && width && height) {
                const side = Math.min(1024, Math.round(Math.max(width,height)*scale));
                canvas.width = canvas.height = side;
                bufferReady = true;
            }
            dirty = positionChoices = true;
        }
        function draw(now) {
            if (closed || !frame) return;
            request = requestAnimationFrame(draw);
            const interval = now-lastRender;
            const idle = !animation;
            if (!width || !height) return;
            if (!dirty && idle && (state.reduced || !scene || interval<(slowFrames>=2 ? 145 : 60))) return;
            // Lower resolution and cadence together on slow GPUs, keeping the
            // pictures and their leaves on the same animation clock.
            if (!dirty && scene && !state.reduced && lastRender && slowFrames<2) {
                slowFrames = interval>125 ? slowFrames+1 : 0;
                if (!stableBuffer && slowFrames===2 && width*height>300000) {
                    maxPixels = 300000;
                    resize();
                }
            }
            if (!dirty && animation && interval<(slowFrames>=2 ? 85 : 25)) return;
            lastRender = now;
            dirty = false;
            if (animation) {
                const a = animation;
                const elapsed = Math.max(0,now-a.start);
                const p = Math.min(a.end,elapsed/a.duration);
                if (!state.reduced) state[a.key] = p;
                if (a.key !== 'miss') {
                    if (!a.launched && p>=.13) {
                        a.launched = true;
                        effect('hop');
                    }
                    if (!a.landed && p>=.71) {
                        a.landed = true;
                        if (a.key==='jump') effect(state.sinking ? 'splash' : 'land');
                    }
                }
                if (p===a.end) {
                    state[a.key] = 0;
                    animation = null;
                    a.done();
                }
            }
            const layout = frame(width,height,state,state.reduced ? .6 : now/1000);
            if (!(state.reduced && animation)) scene?.render(layout,state);
            if (stage.hidden || !layout.lanes.length || (state.reduced && animation)) return;
            // The fallback has a fixed camera. It shares the immersion clock
            // with the live scene, but its pads stay in their original lanes.
            const reposition = positionChoices || state.jump || state.lost;
            let points = layout.lanes;
            if (!scene && reposition) {
                const portrait = window.matchMedia('(orientation: portrait)').matches;
                points = frame(portrait ? 504 : 1080,portrait ? 1008 : 670,
                    {...initial, count:6},.58).lanes;
            }
            if (positionChoices) {
                const targetWidth = (points[1].left-points[0].left)*width*.91;
                pads.style.setProperty('--pond-target',targetWidth+'px');
                if (mode===1) choices.forEach(fitLabel);
                if (mode===2) fitLabel(prompt);
                positionChoices = false;
            }
            choices.forEach((el,i) => {
                const pad = layout.lanes[i];
                if (reposition) {
                    el.style.left = points[i].left*100 + '%';
                    el.style.top = (scene ? points[i].top : state.lost ? .765 : points[i].top)*100 + '%';
                }
                // Only the tile bobs. The button stays still until the row is locked.
                const bob = scene ? pad.bob : 0;
                el.style.setProperty('--pond-bob', (bob*height).toFixed(2)+'px');
                if (pad.card || pad.phase) {
                    el.style.setProperty('--pond-dive',pad.card.toFixed(4));
                    el.style.setProperty('--pond-roll',pad.roll.toFixed(4)+'rad');
                    el.style.setProperty('--pond-leaf',pad.sink.toFixed(4));
                    el.classList.toggle('immersing',pad.card>0 && pad.card<1);
                    el.classList.toggle('dipped',pad.card===1);
                    el.classList.toggle('submerged',pad.card===1 && pad.sink===1);
                }
            });
        }
        function animate(key,duration,done,end=1) {
            animation = {key,duration:state.reduced ? 260/end : duration,end,done,start:performance.now()};
        }
        function choose(i) {
            if (closed || dialog.dataset.state !== 'ready' || choices[i].disabled) return;
            stopAudio();
            choices.forEach(el=>el.disabled=true);
            switcher.disabled = true;
            const wrong = current.row[i] !== current.target;
            onAnswer?.({
                word: current.target, selectedWord: current.row[i], correct: !wrong,
                firstAttempt: !missed.size,
                recordingType: mode ? '' : (current.target.prompt?.recordingType || 'isolation')
            });
            if (wrong) state.mistakes++;
            state.sinking = wrong && mistakeLimit > 0 && state.mistakes >= mistakeLimit;
            if (wrong && !state.sinking) {
                dialog.dataset.state = 'wrong';
                missed.add(i);
                choices[i].classList.add('missed');
                state.wrong = i;
                effect('splash');
                animate('miss',1080,() => {
                    state.wrong = -1;
                    choices.forEach((el,j)=>el.disabled=missed.has(j));
                    switcher.disabled = false;
                    dialog.dataset.state = 'ready';
                    play();
                });
                return;
            }
            state.lane = i-1;
            const duration = 1120 + 105*Math.abs(state.lane-state.standing);
            if (state.sinking) {
                // Only the single-miss group sees the solution on a loss.
                if (mistakeLimit===1) state.reveal=current.row.indexOf(current.target);
                dialog.dataset.state = 'sinking';
                // Give the frog time to hit the leaf, sink and leave a ring of bubbles.
                animate('jump',duration,() => {
                    state.lost = true;
                    dialog.dataset.state = 'lost';
                    switcher.hidden = true;
                    if (state.reveal>=0) {
                        const correct=choices[state.reveal];
                        correct.classList.add('correct');
                        correct.insertAdjacentHTML('beforeend','<span class="ll-frog__check">'+svg('check')+'</span>');
                        if (current.target.label) correct.setAttribute('aria-label',current.target.label);
                        dialog.classList.toggle('ll-frog--right',state.reveal===2);
                        dialog.classList.add('ll-frog--review');
                        positionChoices=true;
                    }
                    message('gameOver','playAgain');
                    if (state.reveal>=0 && !mode) play();
                },1.65);
                return;
            }
            recent.push(current.target);
            dialog.dataset.state = 'jumping';
            choices[i].classList.add('correct');
            animate('jump',duration,() => {
                state.step++;
                state.standing = state.lane;
                missed.clear();
                state.lane = 0;
                progress();
                if (state.step < count) {
                    next();
                    return;
                }
                stage.hidden = true;
                animate('shore',1120 + 105*Math.abs(state.standing),() => {
                    state.standing = 0;
                    state.won = true;
                    state.step++;
                    dialog.dataset.state = 'won';
                    switcher.hidden = true;
                    message('win','playAgain');
                    effect('win');
                });
            });
        }
        function fitLabel(el) {
            el.style.fontSize = '';
            if (!el.textContent) return;
            const size = parseFloat(getComputedStyle(el).fontSize);
            // Measure the letters alone. The larger transparent tap target
            // intentionally extends below the button over the lily pad.
            const content = el.querySelector('.ll-frog__tile > span') || el;
            const box = content.parentElement.classList.contains('ll-frog__tile') ? content.parentElement : el;
            for (let px = size; px > 12 && (content.scrollHeight > box.clientHeight || content.scrollWidth > box.clientWidth); px -= 1) {
                el.style.fontSize = (px-1) + 'px';
            }
        }
        function display() {
            const {target,row} = current;
            stage.hidden = false;
            dialog.classList.toggle('ll-frog--right', !!scene && state.standing===1);
            notice.hidden = true;
            prompt.replaceChildren();
            prompt.hidden = !mode;
            if (mode === 1) prompt.append(imageFor(target));
            if (mode === 2) prompt.textContent = target.label;
            listen.hidden = !!mode;
            switcher.hidden = !row.every(w => w.label);
            switcher.disabled = false;
            button(switcher,'mode',text.mode + ' · ' + text[modes[(mode+1)%3]]);
            stage.setAttribute('aria-label',text[modes[mode]]);
            choices.forEach((el,i) => {
                const word = row[i];
                el.classList.toggle('missed',missed.has(i));
                el.classList.remove('correct','immersing','dipped');
                el.classList.toggle('submerged',missed.has(i));
                for (const prop of ['--pond-roll','--pond-dive','--pond-leaf']) el.style.removeProperty(prop);
                // The first recording may be slow or require an explicit tap.
                // Never charge a learner for a guess before the clue starts.
                el.disabled = !mode || missed.has(i);
                const tile = document.createElement('span');
                tile.className = 'll-frog__tile';
                if (mode===1) tile.appendChild(document.createElement('span')).textContent = word.label;
                else tile.append(imageFor(word));
                const surface = document.createElement('span');
                surface.className = 'll-frog__surface';
                surface.append(tile);
                el.replaceChildren(surface);
                el.setAttribute('aria-label',mode===1 ? word.label : text.choice+' '+(i+1));
            });
            dialog.dataset.state = 'ready';
            dirty = positionChoices = true;
            play();
        }

        async function next() {
            const id = ++sequence;
            stage.hidden = true;
            dialog.dataset.state = 'loading';
            missed.clear();
            const slow = setTimeout(() => {
                if (!closed && id===sequence && dialog.dataset.state==='loading') message('loading');
            },380);
            try {
                // Bound recovery work for stale media and stop a bad lesson cleanly.
                for (let attempt=0;attempt<4;attempt++) {
                    const candidate = plan(blocked,recent,!!mode);
                    if (!candidate) break;
                    await Promise.all(candidate.row.map(async word => {
                        const img = imageFor(word);
                        let deadline;
                        try {
                            await Promise.race([img.decode(),new Promise((_,reject) => { deadline=setTimeout(reject,9000); })]);
                        } catch (_) { blocked.add(word); }
                        finally { clearTimeout(deadline); }
                    }));
                    if (closed || id !== sequence) return;
                    if (candidate.row.some(w=>blocked.has(w))) continue;
                    current = candidate;
                    display();
                    return;
                }
                error();
            } finally {
                clearTimeout(slow);
            }
        }

        function close() {
            if (closed) return;
            closed = true;
            ++sequence;
            controller.abort();
            cancelAnimationFrame(request);
            resizeObserver.disconnect();
            stopAudio();
            for (const clip of [audio,...Object.values(sounds)]) {
                clip.pause();
                clip.removeAttribute('src');
                clip.load();
            }
            scene?.dispose();
            dialog.close();
            dialog.remove();
            previous?.focus({preventScroll:true});
            onClose();
        }
        async function start() {
            stopAudio();
            dialog.classList.remove('ll-frog--review');
            message('loading');
            dialog.dataset.state = 'loading';
            blocked.clear();
            recent.length = 0;
            Object.assign(state,initial);
            dirty = true;
            progress();
            try {
                if (!frame) {
                    let deadline;
                    const loading = Promise.all([
                        import(assets+'js/frog-pond-scene.js?'+version),
                        fetch(asset('pond.bin'),{signal}).then(resp => {
                            if (!resp.ok) throw Error('pond');
                            return resp.arrayBuffer();
                        })
                    ]);
                    const [renderer,bytes] = await Promise.race([
                        loading, new Promise((_,reject)=>{ deadline = setTimeout(reject,20000); })
                    ]).finally(()=>clearTimeout(deadline));
                    if (closed) return;
                    try { scene = renderer.createScene(canvas,bytes,get('.ll-frog__water')); }
                    catch (_) { scene = null; }
                    if (!scene) dialog.classList.add('no-webgl');
                    frame = renderer.frame;
                    resize();
                    request = requestAnimationFrame(draw);
                }
                await next();
            } catch (_) { error(); }
        }
        dialog.addEventListener('cancel',e => { e.preventDefault(); close(); });
        // Disabling a selected button or hiding the replay control can move
        // focus back to the body. Keep shortcuts available for the entire run.
        document.addEventListener('keydown',e => {
            if (!dialog.open || e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey) return;
            if (e.key==='Escape') { e.preventDefault(); close(); }
            if (!e.repeat && ['1','2','3'].includes(e.key)) choose(Number(e.key)-1);
        },{signal});
        canvas.addEventListener('webglcontextlost',() => {
            if (closed) return;
            dialog.classList.add('no-webgl');
            scene = null;
            dialog.classList.toggle('ll-frog--right',state.lost && state.reveal===2);
            choices.forEach(el=>el.style.removeProperty('--pond-bob'));
            dirty = positionChoices = true;
        });
        exit.onclick = close;
        listen.onclick = play;
        toggle.onclick = () => {
            enabled = !enabled;
            toggle.setAttribute('aria-pressed',String(enabled));
            if (!enabled) stopEffects();
        };
        switcher.onclick = () => {
            if (dialog.dataset.state!=='ready') return;
            stopAudio();
            mode = (mode+1)%3;
            display();
        };
        again.onclick = start;
        const resizeObserver = new ResizeObserver(resize);
        for (const key of ['hop','land','splash','win']) sounds[key] = new Audio(asset(key+'.mp3'));
        document.body.appendChild(dialog);
        dialog.showModal();
        resizeObserver.observe(dialog);
        start();
        return close;
    }
    window.LLFrogPond = {open};
})();
