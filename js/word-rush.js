(() => {
    'use strict';
    function open(options) {
        if (document.getElementById('ll-wordrush')) return;
        const text = options.text;
        const root = window.LLWordRushUI.mount(text, close),
            $ = (s) => root.querySelector(s);
        const game = $('.game'),
            field = $('.field'),
            lanes = $('.lanes'),
            canvas = $('canvas'),
            gfx = canvas.getContext('2d');
        const reduced = matchMedia('(prefers-reduced-motion: reduce)');
        const wave = $('.wave'),
            dots = $('.dots'),
            meter = $('.meter'),
            announcement = $('[role=status]'),
            sheet = $('.sheet');
        const go = $('#wr-start'),
            timedBtn = $('#wr-timed'),
            freeBtn = $('#wr-free');
        const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
        function parts(el, n) {
            for (let j = 0; j < n; j++) el.append(document.createElement('i'));
            return [...el.children];
        }
        const bars = parts(wave, 7),
            signals = parts(dots, 4),
            levels = parts(meter, 8);
        const format = (t) => Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0');
        let W = 0,
            H = 0,
            D = 0,
            cols = 4,
            rows = 4,
            ac = null,
            listener = null,
            analyser = null,
            audioBins = null;
        let mode = 'loading',
            timed = true,
            run = null,
            slots = [],
            raf = 0,
            particles = [],
            sparks = [],
            streams = [],
            lastTick = 0,
            reviewAudio = null;
        let best = [],
            deck = null,
            progress = null,
            closed = false,
            stamp = 0;
        const key = 'll-word-rush-v1:' + options.userId + ':' + options.wordsetId;
        function loadState() {
            try {
                const saved = JSON.parse(window.localStorage.getItem(key));
                if (
                    Array.isArray(saved?.best) &&
                    saved.best.length <= 240 &&
                    saved.best.every((n) => Number.isFinite(n) && n >= 0 && n < 90)
                )
                    best = saved.best;
                timed = saved?.timed !== false;
            } catch {
                /* Device storage can be disabled. */
            }
        }
        function storeState() {
            try {
                localStorage.setItem(key, JSON.stringify({ best, timed }));
            } catch {}
        }
        function showMode() {
            timedBtn.setAttribute('aria-pressed', String(timed));
            freeBtn.setAttribute('aria-pressed', String(!timed));
            $('#wr-lang').textContent = best.length && timed ? text.best + ' · ' + best.length : '';
        }
        timedBtn.onclick = () => {
            timed = true;
            showMode();
            storeState();
        };
        freeBtn.onclick = () => {
            timed = false;
            showMode();
            storeState();
        };
        loadState();
        function screen(newMode) {
            mode = newMode;
            root.dataset.mode = mode;
            const playing = mode === 'play',
                paused = mode === 'paused';
            for (const item of root.querySelectorAll('.ready')) item.hidden = playing || paused;
            for (const item of root.querySelectorAll('.live')) item.hidden = !playing;
            $('.paused').hidden = !paused;
            game.classList.toggle('playing', playing);
            if (!playing) game.classList.remove('rush');
            sheet.hidden = !(mode === 'loading' || paused || mode === 'done' || mode === 'error');
            for (const s of slots) s.el.disabled = !playing || !s.item;
            if (!playing) $('.banner').hidden = true;
            go.disabled = mode === 'loading';
            $('header .meta').textContent = paused ? text.paused : '';
            if (!paused) showMode();
            $('#wr-start span').textContent =
                mode === 'done'
                    ? text.again
                    : mode === 'loading'
                      ? text.loading
                      : mode === 'error'
                        ? text.retry
                        : text.play;
        }
        function size() {
            const width = field.clientWidth,
                height = field.clientHeight;
            if (!width || !height) return;
            W = width;
            H = height;
            const step = H / rows;
            const ratio = Math.min(2, devicePixelRatio || 1);
            D = Math.floor(Math.min((W / cols) * 0.84, step * 0.91));
            canvas.width = Math.round(W * ratio);
            canvas.height = Math.round(H * ratio);
            gfx.setTransform(ratio, 0, 0, ratio, 0, 0);
            for (const s of slots) s.el.style.width = s.el.style.height = D + 'px';
            if (run) {
                position();
                paint();
            }
        }
        function makeSlot(lane, y) {
            const el = document.createElement('button');
            el.type = 'button';
            el.className = 'orb';
            el.style.width = el.style.height = D + 'px';
            el.disabled = true;
            lanes.append(el);
            const s = { el, lane, y, x: 0, item: null, prompt: null, after: 0, phase: Math.random() * 6.28 };
            el.addEventListener('pointerdown', (e) => {
                if (e.button !== 0 || mode !== 'play') return;
                e.preventDefault();
                hit(s);
            });
            el.addEventListener('click', (e) => {
                if (!e.detail) hit(s);
            });
            return s;
        }
        function refill(s) {
            const word = deck.take(slots);
            if (!word) {
                s.el.hidden = true;
                s.el.disabled = true;
                s.after = run.elapsed + 0.35;
                return;
            }
            s.item = word;
            s.prompt = null;
            s.after = 0;
            s.appeared = run.elapsed;
            s.el.hidden = false;
            s.el.disabled = mode !== 'play';
            // Masked URLs can be non-cacheable. Mount the decoded node so
            // every target is visible immediately, including during refills.
            s.el.replaceChildren(word.pic);
            s.el.setAttribute('aria-label', word.translation || word.title);
        }
        function reset() {
            cancelAnimationFrame(raf);
            lanes.replaceChildren();
            slots = [];
            sparks = [];
            streams = [];
            particles = [];
            run = {
                time: 0,
                elapsed: 0,
                pace: 0,
                hits: 0,
                clean: 0,
                retries: 0,
                wrong: 0,
                miss: 0,
                streak: 0,
                peak: 0,
                open: [],
                missed: [],
                next: 0,
                audioEnd: 0,
                lastBad: -1,
                lastInput: 0,
                anim: 0,
                noticeUntil: 0,
                catchTimes: [],
                heatFx: 0,
                lastTap: null,
                idleSince: 0,
            };
            size();
            for (let row = 0; row <= rows; row++) {
                for (let lane = 0; lane < cols; lane++) {
                    const slot = makeSlot(lane, (row + 0.5) / rows);
                    slot.offset = (lane % 2 ? 1 : -1) * 0.036 + Math.sin(lane * 4) * 0.009;
                    slots.push(slot);
                }
            }
            for (const s of slots) refill(s);
            if (slots.filter((s) => s.item).length < 6) throw new Error(text.empty);
            for (let n = 0; n < 98; n++)
                particles.push({ x: Math.random(), y: Math.random(), r: Math.random() ** 3, b: Math.random() });
            position();
            paint();
            hud();
        }
        function position() {
            const wiggle = reduced.matches ? 0 : Math.min(7, (W / cols - D) * 0.29);
            for (const s of slots) {
                s.x = ((s.lane + 0.5) * W) / cols + Math.sin(s.phase + run.time * 0.97) * wiggle;
                const scale =
                    !s.appeared || reduced.matches ? 1 : clamp(0.64 + (run.elapsed - s.appeared) * 3, 0.64, 1);
                s.el.style.transform =
                    'translate3d(' +
                    (s.x - D * 0.5).toFixed(1) +
                    'px,' +
                    (s.y * H - D * 0.5).toFixed(1) +
                    'px,0) scale(' +
                    scale +
                    ')';
            }
        }
        function paint() {
            const g = gfx,
                t = run.elapsed,
                flash = Math.max(0, run.heatFx - t);
            g.clearRect(0, 0, W, H);
            if (!reduced.matches && run.pace >= 7) {
                const grad = g.createLinearGradient(0, 0, W, 0);
                grad.addColorStop(0, '#58ffe532');
                grad.addColorStop(0.1, '#58ffe500');
                grad.addColorStop(0.9, '#996cff00');
                grad.addColorStop(1, '#a659ff40');
                g.fillStyle = grad;
                g.fillRect(0, 0, W, H);
            }
            for (const p of particles) {
                const x = p.x * W,
                    y = ((p.y - run.time * (0.016 + p.r * 0.037) + 100) % 1) * H,
                    r = 0.45 + 1.4 * p.r;
                g.fillStyle = 'rgba(153,233,255,' + (0.07 + p.b * 0.36) + ')';
                g.beginPath();
                g.ellipse(x, y, r, r + (run.pace > 5 ? p.r * run.pace * 0.68 : 0), 0, 0, Math.PI * 2);
                g.fill();
            }
            for (const f of streams) {
                const k = (t - f.t) / 0.33;
                if (k > 1) continue;
                g.save();
                g.globalAlpha = (1 - k) * 0.86;
                g.lineWidth = 4 - 3 * k;
                g.lineCap = 'round';
                g.strokeStyle = '#95f8ff';
                g.shadowColor = '#16ede4';
                g.shadowBlur = 10;
                g.beginPath();
                g.moveTo(f.x, f.y);
                g.quadraticCurveTo((f.x + f.xx) / 2, (f.y + f.yy) / 2 - 28, f.xx, f.yy);
                g.stroke();
                g.restore();
            }
            streams = streams.filter((f) => t - f.t < 0.33);
            for (const f of sparks) {
                const k = (t - f.t) / 0.36;
                if (k >= 1) continue;
                g.save();
                g.translate(f.x, f.y);
                g.globalAlpha = 1 - k * k;
                g.strokeStyle = f.ok ? '#68ffe1' : '#ff797e';
                g.fillStyle = g.strokeStyle;
                g.lineWidth = 4 * (1 - k) + 1;
                g.lineCap = 'round';
                if (!reduced.matches) {
                    g.beginPath();
                    const side = D * (0.74 + k * 0.36);
                    if (g.roundRect) g.roundRect(-side / 2, -side / 2, side, side, side * 0.2);
                    else g.rect(-side / 2, -side / 2, side, side);
                    g.stroke();
                    for (let n = 0; n < 11; n++) {
                        const theta = n * 2.4,
                            dist = D * (0.38 + (0.31 + 0.18 * Math.cos(n * 3)) * k);
                        g.beginPath();
                        g.arc(Math.sin(theta) * dist, Math.cos(theta) * dist, 3.1 * (1 - k), 0, Math.PI * 2);
                        g.fill();
                    }
                }
                g.lineWidth = 4.5;
                g.beginPath();
                if (f.ok) {
                    g.moveTo(-11, 0);
                    g.lineTo(-3, 8);
                    g.lineTo(12, -10);
                } else {
                    g.moveTo(-9, -9);
                    g.lineTo(9, 9);
                    g.moveTo(9, -9);
                    g.lineTo(-9, 9);
                }
                g.stroke();
                g.restore();
            }
            sparks = sparks.filter((f) => t - f.t < 0.36);
            if (flash > 0 && !reduced.matches) {
                g.fillStyle = 'rgba(72,255,210,' + flash * 0.17 + ')';
                g.fillRect(0, 0, W, H);
            }
        }
        function hud() {
            const r = run;
            $('#wr-clock').textContent = format(
                timed ? Math.max(0, Math.ceil(60 - r.elapsed)) : Math.floor(r.elapsed)
            );
            $('#wr-hits').textContent = r.hits;
            $('#wr-streak').textContent = r.streak;
            $('#wr-hits').parentElement.setAttribute('aria-label', text.correct + ' ' + r.hits);
            $('#wr-streak').parentElement.setAttribute('aria-label', text.streak + ' ' + r.streak);
            game.classList.toggle('rush', r.pace === 8 && mode === 'play');
            signals.forEach((s, i) => s.classList.toggle('on', i < r.open.length));
            dots.setAttribute('aria-label', text.pending + ' ' + r.open.length);
            levels.forEach((s, i) => s.classList.toggle('on', i < r.pace));
            let gap = '';
            if (timed && best.length && r.elapsed >= 2) {
                const n = r.clean - best.filter((t) => t <= r.elapsed).length;
                gap = (n > 0 ? '+' : '') + n + ' ' + text.vsBest;
            }
            $('#wr-gear').textContent =
                timed && r.elapsed >= 60 ? text.last : gap || (r.pace === 8 ? text.rush : text.pace);
        }
        function sound(w) {
            const src = ac.createBufferSource(),
                gain = ac.createGain();
            src.buffer = w.buffer;
            gain.gain.value = w.gain;
            src.connect(gain);
            gain.connect(analyser);
            src.start();
            return src;
        }
        function blip(ok) {
            const osc = ac.createOscillator(),
                gain = ac.createGain(),
                t = ac.currentTime;
            const note = ok ? [587, 660, 784, 880, 988, 1175][(run.streak - 1) % 6] : 177;
            osc.type = 'sine';
            osc.frequency.setValueAtTime(note, t);
            osc.frequency.exponentialRampToValueAtTime(ok ? note * 1.32 : 98, t + 0.059);
            gain.gain.setValueAtTime(0.001, t);
            gain.gain.linearRampToValueAtTime(ok ? 0.055 : 0.078, t + 0.005);
            gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.103);
            osc.connect(gain);
            gain.connect(ac.destination);
            osc.start(t);
            osc.stop(t + 0.108);
        }
        function stopVoice() {
            if (listener) {
                try {
                    listener.stop();
                } catch {}
                listener = null;
            }
            if (reviewAudio) {
                try {
                    reviewAudio.stop();
                } catch {}
                reviewAudio = null;
            }
        }
        function note(text, time = 0.65) {
            const banner = $('.banner');
            banner.textContent = text;
            banner.hidden = false;
            run.noticeUntil = run.elapsed + time;
            announcement.textContent = text;
        }
        function nextCall() {
            const r = run;
            if (r.open.length >= 4 || r.elapsed < r.next || ac.currentTime < r.audioEnd + 0.025) return;
            const available = slots.filter(
                (s) =>
                    s.item &&
                    !s.prompt &&
                    s.y < 1 - (D * 0.39) / H &&
                    s.y > 0.04 &&
                    r.elapsed - s.appeared >= (s.appeared ? 0.2 : 0)
            );
            // Reserve enough travel time at full speed. Long isolation clips
            // start near the entrance and can temporarily limit the scroll rate.
            const choices = available.filter(
                (s) =>
                    (s.y + (D * 0.42) / H) * 6.1 >=
                        Math.min(5, Math.max(2.85 - 0.085 * r.pace, s.item.buffer.duration + 1.4)) &&
                    (!timed || r.elapsed + s.item.buffer.duration <= 60)
            );
            if (!choices.length) {
                if (!r.idleSince) r.idleSince = r.elapsed;
                if (r.elapsed - r.idleSince > 12) fail(text.error);
                return;
            }
            r.idleSince = 0;
            const oldest = Math.min(...choices.map((s) => s.item.called));
            const pool = choices.filter((s) => s.item.called === oldest);
            const s = pool[Math.floor(Math.random() * pool.length)];
            const duration = s.item.buffer.duration;
            listener = sound(s.item);
            s.prompt = { errors: 0, until: r.elapsed + duration + 1.4 };
            r.open.push(s);
            deck.call(s.item);
            r.audioEnd = ac.currentTime + duration;
            const gap = Math.max(0.025, 0.8 - r.pace * 0.102);
            r.next = r.elapsed + duration + gap;
            hud();
        }
        function scheduleChange(delta) {
            const r = run,
                prior = r.pace;
            r.pace = clamp(prior + delta, 0, 8);
            if (r.pace !== prior) r.next = Math.max(r.elapsed, r.next) - (r.pace - prior) * 0.102;
            if (prior < 8 && r.pace === 8) {
                r.heatFx = r.elapsed + 0.5;
                note(text.rush, 0.7);
            }
        }
        function drop(s) {
            run.open = run.open.filter((b) => b !== s);
            s.prompt = null;
            deck.release(s.item);
            s.item = null;
            s.el.disabled = true;
            s.el.hidden = true;
            s.after = run.elapsed + 0.55;
        }
        function remember(w) {
            run.missed = run.missed.filter((item) => item.id !== w.id).slice(-3);
            run.missed.push(w);
        }
        function miss(s) {
            const r = run,
                w = s.item;
            r.miss++;
            remember(w);
            r.streak = 0;
            r.lastTap = null;
            scheduleChange(-1);
            drop(s);
            note([w.title, w.translation].filter(Boolean).join(' · '), 0.95);
            hud();
        }
        function hit(s) {
            if (mode !== 'play' || !s.item || !run.open.length) return;
            const r = run,
                t = r.elapsed,
                ok = !!s.prompt;
            if (!ok && t - r.lastBad < 0.15) return;
            // Only deliberate attempts can affect saved Practice. Each heard word
            // keeps its own retry state, even if another prompt is answered first.
            const target = ok ? s : r.open[0];
            if (
                (!target.prompt.errors && !progress.expose(target.item)) ||
                !progress.outcome(target.item, ok, target.prompt.errors > 0)
            ) {
                fail(text.sync);
                return;
            }
            const p = { x: s.x, y: s.y * H, t, ok };
            r.lastInput = t;
            sparks.push(p);
            if (ok) {
                r.hits++;
                if (s.prompt.errors) {
                    r.retries++;
                } else {
                    r.clean++;
                    r.catchTimes.push(t);
                    if (!timed && r.catchTimes.length > 3) r.catchTimes.shift();
                }
                r.streak++;
                r.peak = Math.max(r.peak, r.streak);
                scheduleChange(1);
                if (!reduced.matches && r.lastTap && t - r.lastTap.t < 1.2) {
                    streams.push({ ...r.lastTap, t, xx: p.x, yy: p.y });
                }
                r.lastTap = p;
                if (r.streak % 10 === 0) note(text.streak + ' ' + r.streak);
                if (
                    r.streak >= 3 &&
                    r.catchTimes.length >= 3 &&
                    t - r.catchTimes.at(-3) < 1.23 &&
                    !s.prompt.errors
                ) {
                    note(text.triple, 0.55);
                    r.heatFx = t + 0.5;
                }
            } else {
                target.prompt.errors++;
                r.wrong++;
                r.lastBad = t;
                r.lastTap = null;
                r.streak = 0;
                remember(target.item);
                scheduleChange(-2);
            }
            blip(ok);
            drop(s);
            hud();
            paint();
        }
        function frame() {
            if (mode !== 'play') return;
            const r = run,
                t = ac.currentTime;
            const dt = Math.min(0.1, Math.max(0, t - lastTick));
            lastTick = t;
            r.elapsed += dt;
            let speed = 1 / (9.3 - 0.4 * r.pace);
            for (const target of r.open) {
                const remaining = target.prompt.until - r.elapsed;
                if (remaining > 0) speed = Math.min(speed, Math.max(0, target.y + (D * 0.42) / H) / remaining);
            }
            r.time += dt * speed * 9;
            for (const s of slots) {
                const stagger = Math.min(1, r.elapsed / 1.6) - Math.min(1, (r.elapsed - dt) / 1.6);
                s.y += s.offset * stagger - dt * speed;
                if (s.y < -(D * 0.5) / H) {
                    if (s.prompt) miss(s);
                    if (s.item) deck.release(s.item);
                    s.item = null;
                    s.y += 1 + 1 / rows;
                    refill(s);
                } else if (!s.item && r.elapsed >= s.after && s.y > 0.22) refill(s);
            }
            if (timed && r.elapsed >= 60 && !r.open.length) {
                finish(true);
                return;
            }
            if (!timed && r.elapsed - r.lastInput > 22) {
                pause();
                return;
            }
            position();
            paint();
            nextCall();
            if (mode !== 'play') return;
            analyser.getByteFrequencyData(audioBins);
            bars.forEach((b, i) => {
                b.style.transform =
                    'scaleY(' + (0.14 + 0.83 * Math.pow(audioBins[[2, 4, 6, 3, 5, 8, 11][i]] / 255, 2)) + ')';
            });
            if (r.noticeUntil < r.elapsed) $('.banner').hidden = true;
            if (Math.floor(r.elapsed * 5) !== r.anim) {
                r.anim = Math.floor(r.elapsed * 5);
                hud();
            }
            raf = requestAnimationFrame(frame);
        }
        function summary(title, head, detail) {
            $('#wr-caption').textContent = title;
            $('#wr-result').textContent = head;
            $('#wr-detail').textContent = detail;
            announcement.textContent = title + '. ' + head + '. ' + detail;
        }

        function save() {
            if (!run.hits && !run.wrong) return;
            const target = $('#wr-caption'),
                caption = target.textContent;
            const current = ++stamp;
            const status = (msg) => {
                if (current === stamp && !closed) target.textContent = caption + ' · ' + msg;
            };
            status(text.saving);
            progress
                .flush()
                .then((result) => {
                    const pending =
                        result?.failed ||
                        result?.partial_failure ||
                        result?.deferred ||
                        result?.stale_context ||
                        result?.queued;
                    status(pending ? text.queued : text.saved);
                })
                .catch(() => status(text.queued));
        }
        function pause() {
            if (mode !== 'play') return;
            cancelAnimationFrame(raf);
            screen('paused');
            ac.suspend().catch(() => {});
            summary(
                text.paused,
                text.correct + ' ' + run.hits,
                text.streak + ' ' + run.streak + ' · ' + text.pending + ' ' + run.open.length
            );
            save();
        }
        async function resume() {
            if (mode !== 'paused') return;
            try {
                await ac.resume();
                if (closed || mode !== 'paused') return;
                run.lastInput = run.elapsed;
                lastTick = ac.currentTime;
                screen('play');
                hud();
                frame();
            } catch {
                fail(text.audioError);
            }
        }
        function finish(full) {
            cancelAnimationFrame(raf);
            stopVoice();
            const r = run;
            screen('done');
            const record = full && timed && r.clean > best.length;
            if (record) {
                best = r.catchTimes.slice();
                storeState();
                showMode();
            }
            const label = record ? text.record : full ? text.timeUp : text.done;
            summary(
                label + ' · ' + text.peak + ' ' + r.peak,
                text.clean + ' ' + r.clean,
                text.corrected +
                    ' ' +
                    r.retries +
                    ' · ' +
                    text.wrong +
                    ' ' +
                    r.wrong +
                    ' · ' +
                    text.missed +
                    ' ' +
                    r.miss
            );
            save();
            $('.review').hidden = !r.missed.length;
            $('#wr-review-heading').textContent = text.againAudio;
            $('#wr-review').replaceChildren();
            for (const item of r.missed) {
                const b = document.createElement('button');
                b.type = 'button';
                b.setAttribute('aria-label', text.againAudio + ' ' + item.title);
                const im = item.pic.cloneNode();
                im.alt = item.translation || '';
                b.append(im, document.createTextNode(item.title));
                b.onclick = async () => {
                    try {
                        await ac.resume();
                        if (closed || mode !== 'done') return;
                        stopVoice();
                        const a = sound(item);
                        reviewAudio = a;
                        for (const k of $('#wr-review').children) k.classList.toggle('hearing', k === b);
                        a.onended = () => {
                            if (reviewAudio === a) b.classList.remove('hearing');
                        };
                    } catch {
                        fail(text.audioError);
                    }
                };
                $('#wr-review').append(b);
            }
        }
        function fail(reason) {
            if (closed) return;
            stamp++;
            cancelAnimationFrame(raf);
            stopVoice();
            deck?.close();
            $('.review').hidden = true;
            screen('error');
            summary('', reason, '');
        }
        async function prepare() {
            try {
                stamp++;
                screen('loading');
                summary('', text.loading, '');
                deck?.close();
                if (!ac) {
                    ac = new (window.AudioContext || window.webkitAudioContext)();
                    analyser = ac.createAnalyser();
                    analyser.fftSize = 256;
                    analyser.smoothingTimeConstant = 0.55;
                    audioBins = new Uint8Array(analyser.frequencyBinCount);
                    analyser.connect(ac.destination);
                }
                cols = field.clientWidth < 500 ? 4 : 5;
                const aspect = field.clientHeight / field.clientWidth;
                rows = aspect > 1.34 ? 5 : aspect < 0.63 ? 3 : 4;
                deck = window.LLWordRushDeck.create(options, ac);
                await deck.prepare(cols * rows, (loaded, total) => {
                    if (!closed) $('#wr-detail').textContent = loaded + ' / ' + total;
                });
                if (closed) return;
                reset();
                screen('ready');
            } catch (err) {
                fail(err.message === text.empty ? text.empty : text.error);
            }
        }
        async function begin() {
            if (closed || go.disabled || !['ready', 'done', 'error'].includes(mode)) return;
            const startFresh = mode !== 'ready';
            stopVoice();
            $('.review').hidden = true;
            go.disabled = true;
            try {
                // Resume synchronously from the Play gesture before any network wait.
                await ac.resume();
                if (closed) return;
                if (startFresh) {
                    await prepare();
                    if (mode !== 'ready' || closed) return;
                }
                progress ??= window.LLWordsetGames?.createWordRushProgress({ wordsetId: options.wordsetId });
                if (!progress) {
                    fail(text.sync);
                    return;
                }
                lastTick = ac.currentTime;
                screen('play');
                hud();
                frame();
            } catch {
                fail(text.audioError);
            }
        }
        function visibility() {
            if (document.hidden) pause();
        }
        function close() {
            if (closed) return;
            closed = true;
            stamp++;
            cancelAnimationFrame(raf);
            stopVoice();
            deck?.close();
            observer.disconnect();
            document.removeEventListener('visibilitychange', visibility);
            window.removeEventListener('pagehide', close);
            ac?.close().catch(() => {});
            progress?.destroy().catch(() => {});
            root.close();
            root.remove();
            options.onClose?.();
        }
        go.onclick = begin;
        $('#wr-stop').onclick = pause;
        $('#wr-end').onclick = () => finish(false);
        $('#wr-resume').onclick = resume;
        document.addEventListener('visibilitychange', visibility);
        window.addEventListener('pagehide', close);
        const observer = new ResizeObserver(size);
        observer.observe(field);
        prepare();
    }
    window.LLWordRush = { open };
})();
