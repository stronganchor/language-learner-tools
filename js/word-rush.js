(() => {
    'use strict';
    // Negative speeds are recovery steps below the normal starting pace.
    const recovery = {
        '-1': { limit: 2, gap: 1.45, travel: 12.5 },
        '-2': { limit: 1, gap: 2.2, travel: 15.5 },
    };

    // Reserve the average isolation length for short clips. The original audio
    // plays once at normal speed, leaving the remainder silent before the pace gap.
    const normalSeconds = 1.4;
    const callDuration = (item) => Math.max(normalSeconds, item.buffer.duration);
    const minimumGap = 0.25;
    const responseSeconds = 1.4;
    const openingRows = 2;

    const multiplier = (streak) => Math.min(5, 1 + Math.floor(streak / 5));

    function open(options) {
        if (document.getElementById('ll-wordrush')) return;
        const text = options.text;
        const guest = options.guest === true;
        const root = window.LLWordRushUI.mount(text, finish),
            $ = (s) => root.querySelector(s);
        const game = $('.game'),
            field = $('.field'),
            lanes = $('.lanes'),
            feedback = $('.wr-feedback'),
            canvas = $('canvas'),
            gfx = canvas.getContext('2d');
        const reduced = matchMedia('(prefers-reduced-motion: reduce)');
        const dots = $('.dots'),
            meter = $('.meter'),
            announcement = $('[role=status]'),
            retry = $('#wr-start'),
            unlock = $('#wr-unlock'),
            fill = $('.wr-progress'),
            resumeButton = $('#wr-resume'),
            detail = $('#wr-detail'),
            exit = $('#wr-close'),
            done = $('#wr-done'),
            retryScore = $('#wr-retry-score');
        const points = new Intl.NumberFormat();
        const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
        function parts(el, n) {
            for (let j = 0; j < n; j++) el.append(document.createElement('i'));
            return [...el.children];
        }
        const signals = parts(dots, 4),
            levels = parts(meter, 8);
        const gauge = document.createElement('div');
        gauge.className = 'wr-study-stars';
        gauge.setAttribute('aria-hidden', 'true');
        gauge.hidden = true;
        field.insertBefore(gauge, lanes);
        const stars = parts(gauge, 3);
        function showChecks(n) {
            stars.forEach((star, index) => star.classList.toggle('wr-earned', index < n));
            gauge.hidden = false;
        }
        let W = 0,
            H = 0,
            D = 0,
            cols = 4,
            rows = 4,
            ac = null,
            listener = null;
        let mode = 'loading',
            run = null,
            slots = [],
            raf = 0,
            particles = [],
            streams = [],
            lastTick = 0,
            deck = null,
            coach = null,
            progress = null,
            closed = false,
            released = false,
            waitingToStart = false,
            reloadOnRetry = false,
            stopCelebration = null,
            stopWatching = null,
            stamp = 0;

        function screen(newMode, message = '') {
            mode = newMode;
            root.dataset.mode = mode;
            const playing = mode === 'play',
                paused = mode === 'paused';
            $('.brand').hidden = playing || paused;
            $('.digits').hidden = !playing && !paused;
            $('#wr-stop').hidden = !playing;
            dots.hidden = meter.hidden = !playing;
            $('.sheet').hidden = playing;
            $('.wr-loader').hidden = mode !== 'loading';
            lanes.setAttribute('aria-busy', String(mode === 'loading'));
            $('.recap').hidden = mode === 'result';
            $('.wr-summary').hidden = mode !== 'result';
            exit.title = playing || paused ? text.finish : text.back;
            exit.setAttribute('aria-label', exit.title);
            $('#wr-result').hidden = !message;
            $('#wr-result').textContent = message;
            detail.textContent = '';
            announcement.textContent = mode === 'loading' ? text.loading : message;
            for (const s of slots) s.el.disabled = !playing || !s.item || (!!run.study && !run.open.length);
            retry.hidden = mode !== 'error';
            retry.title = reloadOnRetry ? text.reload : text.retry;
            retry.setAttribute('aria-label', retry.title);
            unlock.hidden = mode !== 'ready';
            resumeButton.hidden = !paused;
            if (paused) resumeButton.focus({ preventScroll: true });
            if (!unlock.hidden) unlock.focus({ preventScroll: true });
            if (!retry.hidden) retry.focus({ preventScroll: true });
        }
        function size() {
            const width = field.clientWidth,
                height = field.clientHeight;
            if (!width || !height) return;
            W = width;
            H = height;
            const step = H / rows;
            const ratio = Math.min(2, devicePixelRatio || 1);
            D = Math.floor(Math.min((W / cols) * 0.94, step * 0.97));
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
            el.hidden = true;
            el.disabled = true;
            lanes.append(el);
            const s = { el, lane, y, x: 0, item: null, prompt: null, after: Infinity, phase: Math.random() * 6.28 };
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
                s.el.replaceChildren();
                s.after = run.elapsed + 0.35;
                return;
            }
            fillSlot(s, word);
        }
        function fillSlot(s, word) {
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
            lanes.style.opacity = '';
            slots = [];
            feedback.replaceChildren();
            streams = [];
            particles = [];
            run = {
                time: 0,
                elapsed: 0,
                pace: 0,
                started: false,
                hits: 0,
                coins: 0,
                score: 0,
                streak: 0,
                peak: 0,
                slips: 0,
                open: [],
                effects: [],
                callEnd: -1,
                scrollScale: 1,
                audioEnd: -1,
                holdUntil: 0,
                lastBad: -1,
                lastHit: 0,
                heatFx: 0,
                lastTap: null,
                idleSince: 0,
                pending: null,
                study: null,
            };
            size();
            for (let row = 0; row <= rows; row++) {
                for (let lane = 0; lane < cols; lane++) {
                    const slot = makeSlot(lane, (row + 0.5) / rows);
                    slot.offset = (lane % 2 ? 1 : -1) * 0.036 + Math.sin(lane * 4) * 0.009;
                    slots.push(slot);
                }
            }
            // Deal only the bottom two rows. Empty rows stay hidden until they
            // wrap underneath, so new pictures never pop into the open space.
            // Shuffle lanes and give the highest-ranked cards the most travel.
            for (let row = rows - 1; row >= rows - openingRows; row--) {
                const available = slots.slice(row * cols, (row + 1) * cols);
                while (available.length) {
                    const lane = Math.floor(Math.random() * available.length);
                    refill(available.splice(lane, 1)[0]);
                }
            }
            if (slots.filter((s) => s.item).length < 6) throw new Error(text.empty);
            for (let n = 0; n < 98; n++)
                particles.push({ x: Math.random(), y: Math.random(), r: Math.random() ** 3, b: Math.random() });
            position();
            paint();
            hud();
        }
        function tileSize() {
            const count = slots.length;
            if (!run.study?.board || count >= 4) return D;
            if (count === 1) return Math.min(W * 0.68, H * 0.6, D * 2.5);
            return Math.min(W * 0.9 / count, H * 0.42, D * 2);
        }
        function position() {
            const staged = run.study?.board;
            const diameter = tileSize();
            const wiggle = reduced.matches ? 0 : Math.min(7, (W / cols - D) * 0.29);
            for (const s of slots) {
                s.x = staged ? (s.lane + 0.5) * W / slots.length :
                    ((s.lane + 0.5) * W) / cols + Math.sin(s.phase + run.time * 0.97) * wiggle;
                const scale = staged ? diameter / D :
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
        // Effects live above the moving tiles, independent of the emptied slot.
        // Using game time keeps them in sync across pause and resume.
        function showFeedback(s, earned) {
            const ok = earned > 0;
            const el = document.createElement('div');
            el.className = ok ? 'wr-points' : 'wr-wrong';
            if (ok) {
                const gain = document.createElement('b');
                gain.textContent = '+' + earned;
                el.append($('.digits .wr-gem').cloneNode(true), gain);
            }
            const size = ok ? clamp(D * 0.46, 36, 68) : Math.min(D * 0.78, 108);
            const x = s.x - size / 2;
            const y = clamp(s.y * H - size / 2, size * (ok ? 0.55 : 0.06), H - size * 1.08);
            el.style.fontSize = size + 'px';
            feedback.append(el);
            run.effects.push({ el, ok, x, y, size, start: run.elapsed });
        }
        function paintFeedback() {
            const effects = run.effects;
            for (let i = effects.length - 1; i >= 0; i--) {
                const { el, ok, x, y, size, start } = effects[i];
                const k = (run.elapsed - start) / (ok ? 0.72 : 0.5);
                if (k >= 1) {
                    el.remove();
                    effects.splice(i, 1);
                    continue;
                }
                let dx = 0, dy = 0, scale = 1;
                if (!reduced.matches && ok) {
                    const lift = Math.min(size * 1.85, y - size * 0.08);
                    dy = -lift * k * (2 - k);
                    scale = 0.9 + 0.15 * Math.sin(Math.PI * k);
                    el.firstChild.style.transform = 'rotate(' + (12 * Math.sin(2 * Math.PI * k)) + 'deg)';
                } else if (!reduced.matches) {
                    dx = size * 0.085 * Math.sin(6 * Math.PI * k) * (1 - k) ** 2;
                }
                el.style.transform = 'translate3d(' + (x + dx) + 'px,' + (y + dy) + 'px,0) scale(' + scale + ')';
                el.style.opacity = Math.min(1, (1 - k) * 3.5);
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
                    y = ((p.y + 1 - ((run.time * (0.016 + p.r * 0.037)) % 1)) % 1) * H,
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
            paintFeedback();
            if (flash > 0 && !reduced.matches) {
                g.fillStyle = 'rgba(72,255,210,' + flash * 0.17 + ')';
                g.fillRect(0, 0, W, H);
            }
        }
        function hud() {
            const r = run;
            const factor = multiplier(r.streak);
            const badge = $('#wr-multiplier');
            badge.hidden = factor === 1;
            badge.textContent = '×' + factor;
            $('#wr-score').textContent = points.format(r.score);
            $('#wr-streak').textContent = r.streak;
            $('#wr-score').parentElement.setAttribute('aria-label', text.score + ' ' + r.score);
            $('#wr-streak').parentElement.setAttribute('aria-label',
                text.streak + ' ' + r.streak + (badge.hidden ? '' : ' ' + badge.textContent));
            game.classList.toggle('rush', r.pace === 8 && mode === 'play');
            signals.forEach((s, i) => s.classList.toggle('on', i < r.open.length));
            dots.setAttribute('aria-label', text.pending + ' ' + r.open.length);
            levels.forEach((s, i) => s.classList.toggle('on', i < r.pace));
            meter.setAttribute('aria-label', text.pace + ' ' + Math.max(0, r.pace));
        }
        function speak(s, w = s.item) {
            const src = ac.createBufferSource(),
                gain = ac.createGain();
            src.buffer = w.buffer;
            gain.gain.value = w.gain;
            src.connect(gain);
            gain.connect(ac.destination);
            src.start();
            listener = src;
            const duration = w === s.item ? callDuration(w) : w.buffer.duration;
            run.audioEnd = ac.currentTime + duration;
            run.callEnd = run.elapsed + duration;
            // The board travels one ordinary word's distance during a long clip,
            // even if a quick tap removes its picture before the recording ends.
            run.scrollScale = normalSeconds / duration;
            s.prompt.callEnd = run.callEnd;
        }
        function blip(ok) {
            const osc = ac.createOscillator(),
                gain = ac.createGain(),
                t = ac.currentTime;
            const note = ok ? [587, 660, 784, 880, 988, 1175][Math.max(0, run.streak - 1) % 6] : 177;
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
        }

        // Decode while the last call is still playing. No new prompts enter
        // the queue once a turn is due. Existing calls remain playable.
        function queueStudy() {
            const r = run;
            if (!coach || r.pending || r.study) return;
            const turn = coach.due();
            if (!turn) return;
            const pending = r.pending = { turn, deadline: r.elapsed + 5 };
            deck.study(turn.word).then(
                card => { pending.card = card; },
                () => { pending.card = null; }
            );
        }
        function beginStudy() {
            const r = run, pending = r.pending;
            if (r.open.length) return;
            const { turn, card } = pending;
            if (card === undefined && r.elapsed < pending.deadline) return;
            r.pending = null;
            if (coach.due() !== turn) return;
            const row = card && deck.studyRow(card, slots, turn.choices);
            if (!row) return coach.skip(turn);
            for (const s of slots) s.el.disabled = true;
            r.study = { turn, card, row, intro: turn.kind === 'intro', start: r.elapsed };
        }
        // Borrow decoded images without drawing new cards or changing the
        // ordinary board's positions, priorities or remaining travel time.
        function dealStudy(study) {
            study.board = slots;
            if (!study.intro) showChecks(study.turn.step - 1);
            for (const s of slots) s.el.hidden = true;
            slots = study.row.map((item, lane) => {
                const s = makeSlot(lane, study.intro ? 0.5 : 0.74);
                fillSlot(s, item);
                s.el.disabled = true;
                if (item === study.card) study.target = s;
                if (study.intro) s.el.classList.add('wr-intro');
                return s;
            });
            position();
        }
        function restoreBoard(study) {
            const r = run;
            gauge.hidden = true;
            for (const s of slots) s.el.remove();
            slots = study.board;
            for (const s of slots) {
                s.el.style.width = s.el.style.height = D + 'px';
                if (!s.item) continue;
                if (!s.el.contains(s.item.pic)) s.el.replaceChildren(s.item.pic);
                s.el.hidden = s.el.disabled = false;
            }
            r.study = null;
            r.holdUntil = Math.max(r.holdUntil, r.elapsed + 0.25);
            lanes.style.opacity = '';
            if (!reduced.matches) lanes.animate([{ opacity: 0 }, { opacity: 1 }], 200);
            hud();
        }
        function markStudy(s) {
            const r = run, study = r.study;
            study.clean = !s.prompt.errors;
            study.hold = r.elapsed + 0.5;
            r.open = [];
            for (const tile of slots) tile.el.disabled = true;
            s.el.classList.add('wr-picked');
            // Save a resolved check even if the learner exits during feedback.
            if (!study.intro) {
                if (study.clean) showChecks(study.turn.step);
                coach.settle(study.turn, study.clean);
            }
        }
        function moveStudy(dt, speed) {
            const r = run, study = r.study;
            const fade = reduced.matches ? 0 : 0.18;
            const age = r.elapsed - study.start;
            if (age < fade) {
                lanes.style.opacity = 1 - age / fade;
                return;
            }
            if (!study.board) dealStudy(study);
            if (age < fade * 2) {
                lanes.style.opacity = age / fade - 1;
                return;
            }
            const s = study.target;
            if (!s.prompt) {
                lanes.style.opacity = '';
                for (const tile of slots) tile.el.disabled = false;
                s.prompt = { errors: 0 };
                r.open.push(s);
                speak(s, study.intro ? s.item.intro : s.item);
                hud();
                return;
            }
            const quiet = ac.currentTime >= r.audioEnd + minimumGap && r.elapsed >= r.callEnd;
            if (study.intro && !study.second && quiet) {
                study.second = true;
                speak(s);
                return;
            }
            if (study.clean === undefined && !study.intro) {
                // The final row moves exactly like the normal field. Earlier
                // rows give the learner a little more time to recognise it.
                const dy = dt * speed * slots.length / 4;
                for (const tile of slots) tile.y -= dy;
                if (s.y < -tileSize() * 0.5 / H) {
                    coach.settle(study.turn, false);
                    study.clean = false;
                    study.hold = r.elapsed;
                    r.open = [];
                    hud();
                }
            }
            if (!quiet || study.clean === undefined || r.elapsed < study.hold) return;
            if (!study.end) {
                if (study.intro) coach.settle(study.turn, true);
                study.end = r.elapsed;
            }
            if (r.elapsed - study.end < fade) lanes.style.opacity = 1 - (r.elapsed - study.end) / fade;
            else restoreBoard(study);
        }

        // Below the starting pace, give the learner time to catch up. Existing
        // calls stay playable in any order, even when the new limit is lower.
        function nextCall() {
            const r = run;
            const limit = recovery[r.pace]?.limit ?? 4;
            const gap = recovery[r.pace]?.gap ?? Math.max(minimumGap, 0.8 - r.pace * 0.102);
            if (r.open.length >= limit || r.elapsed < r.holdUntil ||
                r.elapsed < r.callEnd + gap || ac.currentTime < r.audioEnd + minimumGap) return;
            queueStudy();
            if (r.pending) return beginStudy();
            // Choose on the playback frame, leaving room below halfway for
            // sound output latency and recognition. Allow for clientHeight rounding.
            const available = slots.filter(
                (s) =>
                    s.item &&
                    !s.prompt &&
                    s.y * H >= H * 0.6 + 1 &&
                    s.y * H + D * 0.5 <= H - 1 &&
                    r.elapsed - s.appeared >= (s.appeared ? 0.2 : 0)
            );
            // Reserve enough travel time at full speed. Long isolation clips
            // start near the entrance and can temporarily limit the scroll rate.
            const choices = available.filter(
                (s) =>
                    (s.y + (D * 0.42) / H) * 6.1 >=
                    Math.min(5, Math.max(2.85 - 0.085 * r.pace, callDuration(s.item) + responseSeconds))
            );
            if (!choices.length) {
                // A small deck may need a full pass before a new picture
                // arrives. Only treat an empty board as a failed download.
                if (slots.some((s) => s.item)) r.idleSince = 0;
                else if (!r.idleSince) r.idleSince = r.elapsed;
                else if (r.elapsed - r.idleSince > 12) fail(text.error);
                return;
            }
            r.idleSince = 0;
            const s = deck.pickTarget(choices);
            s.prompt = { errors: 0 };
            speak(s);
            r.open.push(s);
            deck.call(s.item);
            hud();
        }
        function setPace(pace) {
            if (pace === run.pace) return;
            run.pace = pace;
            if (pace === 8) run.heatFx = run.elapsed + 0.5;
        }
        function slowDown(penalty) {
            const r = run;
            r.streak = 0;
            r.lastTap = null;
            r.slips++;
            setPace(r.slips >= 2 || r.pace < 0 ? -2 : Math.max(-1, r.pace - penalty));
            r.holdUntil = r.elapsed + (recovery[r.pace]?.gap ?? 1.2);
        }
        function drop(s) {
            run.open = run.open.filter((b) => b !== s);
            if (s.prompt && coach && !run.study) {
                coach.normal();
                queueStudy();
            }
            s.prompt = null;
            if (!run.study) deck.release(s.item);
            s.item = null;
            s.el.disabled = true;
            s.el.hidden = true;
            s.el.replaceChildren();
            // A tapped slot travels empty until it wraps below the field.
            s.after = Infinity;
        }
        function hit(s) {
            if (mode !== 'play' || !s.item || !run.open.length) return;
            const r = run,
                t = r.elapsed,
                ok = !!s.prompt;
            if (!ok && t - r.lastBad < 0.15) return;
            // The solo picture and smaller choice sets award stars, leaving
            // ordinary score, streak, practice credit and speed unchanged.
            if (r.study) {
                if (ok) markStudy(s);
                else {
                    r.open[0].prompt.errors++;
                    r.lastBad = t;
                    showFeedback(s, 0);
                    drop(s);
                }
                if (!r.study.intro) blip(ok);
                hud();
                paint();
                return;
            }
            // Only deliberate attempts can affect saved Practice. Each heard word
            // keeps its own retry state, even if another prompt is answered first.
            const target = ok ? s : r.open[0];
            // The main page counts each Practice exposure as one coin. Count it
            // here once, even if the first tap was wrong and a correction follows.
            if (progress && !target.prompt.errors) {
                if (!progress.expose(target.item)) return fail(text.sync);
                r.coins++;
            }
            if (progress && !progress.outcome(target.item, ok, target.prompt.errors > 0)) return fail(text.sync);
            let earned = 0;
            if (ok) {
                const p = { x: s.x, y: s.y * H, t };
                s.item.game_priority = 0;
                r.hits++;
                // A correction earns credit without affecting a new clean streak
                // that may have started on other calls since the wrong tap.
                if (s.prompt.errors) {
                    earned = 5;
                } else {
                    r.streak++;
                    r.peak = Math.max(r.peak, r.streak);
                    earned = 10 * multiplier(r.streak);
                }
                r.score += earned;
                r.lastHit = t;
                r.slips = 0;
                setPace(Math.min(8, r.pace + 1));
                if (!reduced.matches && r.lastTap && t - r.lastTap.t < 1.2) {
                    streams.push({ ...r.lastTap, t, xx: p.x, yy: p.y });
                }
                r.lastTap = p;
            } else {
                target.prompt.errors++;
                r.lastBad = t;
                slowDown(2);
            }
            showFeedback(s, earned);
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
            // A queue with no recent hit is a warning even before anything
            // scrolls away. Count from the end of the call, including its silence.
            if (r.open.length >= 2) {
                const waiting = r.elapsed - Math.max(r.lastHit, r.open[0].prompt.callEnd);
                if (waiting >= 5 && r.pace !== -2) {
                    setPace(-2);
                    hud();
                } else if (waiting >= 2.6 && r.open.length >= 3 && r.pace >= 0) {
                    setPace(-1);
                    hud();
                }
            }
            let speed = 1 / (recovery[r.pace]?.travel ?? (9.3 - 0.4 * r.pace));
            if (r.elapsed - dt < r.callEnd) speed *= r.scrollScale;
            for (const target of r.open) {
                const remaining = target.prompt.callEnd + responseSeconds - r.elapsed;
                if (remaining > 0) speed = Math.min(speed, Math.max(0, target.y + (D * 0.42) / H) / remaining);
            }
            r.time += dt * speed * 9;
            if (r.study) moveStudy(dt, speed);
            else moveBoard(dt, speed);
            position();
            paint();
            if (!r.study) nextCall();
            if (mode !== 'play') return;
            raf = requestAnimationFrame(frame);
        }
        function moveBoard(dt, speed) {
            const r = run;
            for (const s of slots) {
                const stagger = Math.min(1, r.elapsed / 1.6) - Math.min(1, (r.elapsed - dt) / 1.6);
                s.y += s.offset * stagger - dt * speed;
                if (s.y < -(D * 0.5) / H) {
                    if (s.prompt) {
                        const draining = r.pending;
                        drop(s);
                        if (!draining) slowDown(1);
                        hud();
                    }
                    if (s.item) deck.release(s.item);
                    s.item = null;
                    s.y += 1 + 1 / rows;
                    refill(s);
                } else if (!s.item && s.y >= 1 + (D * 0.5) / H && r.elapsed >= s.after) {
                    // A media retry may fill an incoming slot only before it appears.
                    refill(s);
                }
            }
        }
        function pause() {
            if (mode !== 'play') return;
            cancelAnimationFrame(raf);
            // Freeze both parts of an introduction at their exact sample.
            if (!run.study) stopVoice();
            screen('paused');
            ac.suspend().catch(() => {});
            const current = ++stamp;
            const queued = () => {
                if (current === stamp && mode === 'paused' && !closed) detail.textContent = text.queued;
            };
            progress?.flush().then((result) => {
                if (result?.failed || result?.partial_failure || result?.deferred ||
                    result?.stale_context || result?.queued) queued();
            }).catch(queued);
        }
        async function resume() {
            if (mode !== 'paused') return;
            try {
                await ac.resume();
                if (closed || mode !== 'paused') return;
                if (document.hidden) {
                    ac.suspend().catch(() => {});
                    return;
                }
                // Reuse the newest unanswered call, including any earlier wrong taps.
                const last = run.open.at(-1);
                if (last && !run.study) speak(last);
                lastTick = ac.currentTime;
                screen('play');
                hud();
                frame();
            } catch {
                fail(text.audioError);
            }
        }
        function fail(reason) {
            if (closed) return;
            gauge.hidden = true;
            stamp++;
            cancelAnimationFrame(raf);
            stopVoice();
            deck?.close();
            coach?.close();
            coach = null;
            waitingToStart = false;
            screen('error', reason);
        }
        async function prepare() {
            try {
                stamp++;
                screen('loading');
                fill.style.transform = 'scaleX(0)';
                deck?.close();
                ac ??= new (window.AudioContext || window.webkitAudioContext)();
                // Request audio in the original click. A blocked resume can stay
                // pending until a gesture, so let media preparation proceed.
                ac.onstatechange = startWhenReady;
                ac.resume().catch(() => {});
                cols = field.clientWidth < 500 ? 4 : 5;
                const aspect = field.clientHeight / field.clientWidth;
                rows = aspect > 1.34 ? 5 : aspect < 0.63 ? 3 : 4;
                coach = options.learning && window.LLGameLearning?.create(options.learning);
                deck = window.LLWordRushDeck.create(options, ac, coach);
                await deck.prepare(cols * openingRows, (loaded, total) => {
                    if (!closed) fill.style.transform = 'scaleX(' + loaded / total + ')';
                });
                if (closed) return;
                reset();
                waitingToStart = true;
                startWhenReady();
            } catch (err) {
                // A stale session or nonce requires a fresh Games page.
                reloadOnRetry = [400, 401, 403].includes(err.status);
                if (reloadOnRetry) return fail(text.sessionError);
                if (err.message === text.empty) return fail(text.empty);
                fail(err.status || err.message === text.loadError ? text.loadError : text.error);
            }
        }
        function startWhenReady() {
            if (!waitingToStart || closed || document.hidden) return;
            if (ac.state !== 'running') {
                if (mode !== 'ready') screen('ready');
                return;
            }
            waitingToStart = false;
            ac.onstatechange = null;
            try {
                if (!guest) {
                    progress ??= window.LLWordsetGames?.createWordRushProgress({ wordsetId: options.wordsetId });
                    if (!progress) return fail(text.sync);
                }
                run.started = true;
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
            else startWhenReady();
        }
        function releaseGame() {
            if (released) return;
            released = true;
            stamp++;
            cancelAnimationFrame(raf);
            stopVoice();
            deck?.close();
            coach?.close();
            coach = null;
            observer.disconnect();
            document.removeEventListener('visibilitychange', visibility);
            if (ac) ac.onstatechange = null;
            ac?.close().catch(() => {});
            progress?.destroy().catch(() => {});
            gauge.hidden = true;
            feedback.replaceChildren();
            lanes.replaceChildren();
            slots = [];
            if (run) {
                run.effects = [];
                run.open = [];
                run.study = run.pending = null;
                streams = [];
                run.heatFx = 0;
                paint();
            }
        }
        function recordStatus(status, label, previous = 0) {
            root.dataset.record = status;
            $('.wr-checking').hidden = status !== 'pending';
            $('#wr-record-label').hidden = status === 'pending';
            $('#wr-record-label').textContent = label;
            $('#wr-best-label').textContent = status === 'new' ? text.previous : text.best;
            $('#wr-best').textContent = points.format(previous);
            $('#wr-best').parentElement.hidden = previous === 0;
            retryScore.hidden = status !== 'error';
            announcement.textContent = text.score + ' ' + run.score + '. ' + text.coins + ' ' + run.coins + '. ' + label;
        }
        async function saveScore() {
            const score = run.score;
            recordStatus('pending', text.checking);
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 12000);
            try {
                // Keep this request alive if the player immediately returns to Games.
                const response = await fetch(options.ajaxUrl, {
                    method: 'POST', credentials: 'same-origin', signal: controller.signal, keepalive: true,
                    body: new URLSearchParams({
                        action: 'll_tools_word_rush_score', nonce: options.nonce, wordset_id: options.wordsetId, score,
                    }),
                });
                const result = await response.json();
                if (closed) return;
                const { previous, best, record } = result.data || {};
                if (!response.ok || !result.success || !Number.isInteger(previous) || previous < 0 ||
                    best !== Math.max(score, previous) || record !== (score > previous)) {
                    throw new Error(text.scoreError);
                }
                if (record) {
                    recordStatus('new', text.record, previous);
                    stopCelebration = window.LLWordRushUI.celebrate(root, reduced);
                } else if (!best) {
                    recordStatus('none', text.none);
                } else if (score === best) {
                    recordStatus('tie', text.tied, best);
                } else {
                    recordStatus('below', text.below, best);
                }
            } catch {
                if (!closed) recordStatus('error', text.scoreError);
            } finally {
                clearTimeout(timeout);
            }
        }
        function finish() {
            if (closed) return;
            if (!run?.started || mode === 'result') return close();
            releaseGame();
            screen('result');
            $('#wr-final-score').textContent = points.format(run.score);
            $('.wr-earnings').hidden = guest;
            $('#wr-coins').textContent = '+' + points.format(run.coins);
            if (run.coins) {
                const queued = $('#wr-queued');
                queued.title = text.queued;
                stopWatching = progress.watchPending(pending => { queued.hidden = !pending; });
            }
            $('#wr-hits').textContent = run.hits;
            $('#wr-peak').textContent = run.peak;
            done.focus({ preventScroll: true });
            if (guest) {
                $('#wr-record-label').textContent = text.score;
                announcement.textContent = text.score + ' ' + run.score;
                return;
            }
            saveScore();
            window.LLWordRushUI.showerCoins(root, run.coins, reduced);
        }
        function close() {
            if (closed) return;
            // Page navigation bypasses the scorecard. Send the run once on
            // pagehide, using the same keepalive request as a normal finish.
            if (!guest && run?.started && mode !== 'result') saveScore();
            closed = true;
            releaseGame();
            stopCelebration?.();
            stopWatching?.();
            window.removeEventListener('pagehide', close);
            root.close();
            root.remove();
            options.onClose?.();
        }
        retryScore.onclick = () => {
            if (root.dataset.record !== 'error') return;
            done.focus({ preventScroll: true });
            saveScore();
        };
        done.onclick = close;
        retry.onclick = () => {
            if (mode !== 'error') return;
            if (!reloadOnRetry) return prepare();
            // A fresh Games page renews the credentials for both the deck and Practice.
            const url = new URL(window.location.href);
            url.searchParams.set('ll_game', 'word-rush');
            window.location.replace(url.href);
        };
        unlock.onclick = () => {
            if (mode !== 'ready') return;
            ac.resume().then(startWhenReady).catch(() => {
                if (waitingToStart) fail(text.audioError);
            });
        };
        $('#wr-stop').onclick = pause;
        resumeButton.onclick = resume;
        document.addEventListener('visibilitychange', visibility);
        window.addEventListener('pagehide', close);
        const observer = new ResizeObserver(size);
        observer.observe(field);
        prepare();
        return close;
    }
    window.LLWordRush = { open };
})();
