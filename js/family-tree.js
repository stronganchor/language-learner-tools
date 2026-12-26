(() => {
    'use strict';
    const ns = 'http://www.w3.org/2000/svg';
    const paths = {
        explore: 'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0M16.6 7.4l-3.1 6.1-6.1 3.1 3.1-6.1z',
        listen: 'M3 14v-2a9 9 0 0 1 18 0v2M3 13h4v8H5a2 2 0 0 1-2-2zM21 13h-4v8h2a2 2 0 0 0 2-2z',
        close: 'M6 6l12 12M6 18 18 6',
        zoomOut: 'M5 12h14',
        zoomIn: 'M5 12h14M12 5v14',
        home: 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10',
        fit: 'M9 4H4v5m11-5h5v5M4 15v5h5m6 0h5v-5M8 12h8m-4 0v-3m-4 3v3m8-3v3',
        replay: 'M3 9h4l5-5v16l-5-5H3zM16 8q4 4 0 8m3-11q7 7 0 14',
        pause: 'M7 5v14M17 5v14',
        resume: 'M7 4l12 8-12 8z',
        next: 'M6 5l10 7-10 7zM19 5v14',
        previous: 'M18 5 8 12l10 7zM5 5v14',
        retry: 'M20 11a8 8 0 1 0-2 6M20 4v7h-7',
        speaker: 'M6 9l6 6 6-6',
        check: 'M4 12l5 5L20 6',
        heart: 'M12 20C9 18 2 13 2 8a5.5 5.5 0 0 1 10-3 5.5 5.5 0 0 1 10 3c0 5-7 10-10 12z',
        pin: 'M19 10q0 5-7 12Q5 15 5 10a7 7 0 1 1 14 0M12 8a2 2 0 1 0 0 4 2 2 0 1 0 0-4',
        more: 'M4 5h3q3 0 5 7t5 7h3m-3-3 3 3-3 3M4 19h3q2 0 3-3m4-8q1-3 3-3h3m-3-3 3 3-3 3',
    };
    const icon = (key) =>
        '<svg class="ft-icon" viewBox="0 0 24 24" stroke-width="2.1" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' +
        paths[key] +
        '"/></svg>';
    const clamp = (v, min, max) => Math.min(max, Math.max(min, v));
    const point = (x, y) => ({ x, y });
    const line = (ps) => ps.map((p, i) => (i ? 'L' : 'M') + p.x + ' ' + p.y).join(' ');
    function shape(el, tag, attrs) {
        const v = document.createElementNS(ns, tag);
        for (const [k, value] of Object.entries(attrs)) v.setAttribute(k, value);
        el.append(v);
        return v;
    }
    function node(el, tag, cls) {
        const n = document.createElement(tag);
        n.className = cls;
        el.append(n);
        return n;
    }
    // Use the same junctions to draw the tree and to trace a spoken relationship.
    // Parents meet at the couple line and siblings share a horizontal branch.
    function buildGraph(people, families, wires) {
        const graph = new Map();
        function link(a, b, dashed = false) {
            if (a === b) return;
            for (const [s, t] of [
                [a, b],
                [b, a],
            ]) {
                if (!graph.has(s)) graph.set(s, []);
                graph.get(s).push(t);
            }
            shape(wires, 'path', { d: line([a, b]), class: dashed ? 'ft-dashed' : '' });
        }
        for (const f of families) {
            const [p, q] = f.parents.map((id) => people[id]),
                children = f.children.map((id) => people[id]);
            const joint = q ? point((p.x + q.x) / 2, p.y) : p;
            if (q) {
                link(p, joint, !!f.kind);
                link(joint, q, !!f.kind);
                const mark = shape(wires, 'g', {
                    class: 'ft-joint',
                    transform: 'translate(' + joint.x + ' ' + joint.y + ')',
                });
                shape(mark, 'circle', { r: 14 });
                shape(mark, 'path', { d: paths.heart, transform: 'translate(-9 -9) scale(.75)' });
            }
            if (!children.length) continue;
            const y = (p.y + children[0].y) / 2;
            const branch = [...new Set([joint.x, ...children.map((v) => v.x)])]
                .sort((a, b) => a - b)
                .map((x) => point(x, y));
            for (let i = 1; i < branch.length; i++) link(branch[i - 1], branch[i]);
            for (const c of [joint, ...children])
                link(
                    c,
                    branch.find((v) => v.x === c.x)
                );
        }
        function route(a, b) {
            const start = people[a],
                end = people[b],
                queue = [[start]],
                seen = new Set([start]);
            for (const path of queue) {
                const last = path[path.length - 1];
                if (last === end) return path;
                for (const v of graph.get(last) || [])
                    if (!seen.has(v)) {
                        seen.add(v);
                        queue.push([...path, v]);
                    }
            }
            return [];
        }
        return route;
    }
    function bounds(list) {
        const x = list.map((p) => p.x),
            y = list.map((p) => p.y);
        const l = Math.min(...x) - 60,
            t = Math.min(...y) - 60,
            w = Math.max(...x) - l + 60,
            h = Math.max(...y) - t + 60;
        return { l, t, w, h, x: l + w / 2, y: t + h / 2 };
    }
    function portrait(el, p) {
        const box = node(el, 'span', 'ft-photo'),
            img = node(box, 'img', 'ft-image');
        const [x, y, width] = p.crop;
        img.draggable = false;
        img.alt = '';
        img.style.width = 10000 / width + '%';
        img.style.left = 50 - (100 * x) / width + '%';
        img.style.top = 50 - (100 * y) / width + '%';
        img.src = p.image;
        return img;
    }
    function open({ data, text, practiceIcon, correctSoundUrl, wrongSoundUrl, onClose }) {
        if (document.querySelector('#ll-family-tree')) return;
        const root = document.createElement('dialog');
        root.id = 'll-family-tree';
        root.setAttribute('aria-label', text.title);
        root.innerHTML = `
  <div class="ft-stage">
   <div class="ft-world">
    <svg class="ft-wires" aria-hidden="true"><g class="ft-tree"></g><g class="ft-arrows"></g></svg>
   </div>
  </div>
  <div class="ft-upper">
   <div class="ft-switch"></div>
   <div class="ft-modes ft-strip" role="group"></div>
   <div class="ft-exit"></div>
   <div class="ft-options ft-strip" hidden></div>
  </div>
  <div class="ft-footer">
   <button class="ft-map" type="button"><svg aria-hidden="true"></svg></button>
   <div class="ft-controls ft-strip"></div>
   <div class="ft-zoom ft-strip"></div>
  </div>
  <div class="ft-meter" hidden></div>
  <div class="ft-unlock" hidden></div>
  <span class="ft-status" role="status" aria-live="polite"></span>
  <audio preload="auto"></audio>`;
        document.body.append(root);
        const $ = (sel) => root.querySelector(sel);
        const stage = $('.ft-stage'),
            world = $('.ft-world'),
            arrows = $('.ft-arrows'),
            mini = $('.ft-map'),
            options = $('.ft-options'),
            status = $('.ft-status'),
            audio = $('audio'),
            meter = $('.ft-meter');
        const reduced = matchMedia('(prefers-reduced-motion: reduce)');
        const controller = new AbortController();
        const on = (el, type, fn, opts = {}) =>
            el.addEventListener(type, fn, { ...opts, signal: controller.signal });
        const people = Object.fromEntries(
            Object.entries(data.people).map(([key, v]) => [key, { ...v, id: key, x: v.x * 100, y: v.y * 100 }])
        );
        const all = Object.values(people),
            total = bounds(all),
            route = buildGraph(people, data.families, $('.ft-tree'));
        const speakers = data.speakers,
            cues = data.cues.filter((c) => c.audio),
            choices = {},
            buttons = {};
        // Context cards outside the main family are separate illustrations.
        const main = new Set(all.filter((p) => route(speakers[0], p.id).length).map((p) => p.id));
        let mode = 'explore',
            speaker = speakers[0],
            current,
            playlist = [],
            index = 0,
            paused = false,
            closed = false,
            waiting = false;
        let turn = 0,
            timer,
            frame,
            panTimer,
            camFrame,
            tourTimer,
            hideTimer,
            loadTimeout,
            locked = false,
            pressed = null,
            misses = 0,
            correct = 0;
        let lastTarget = '',
            attempts = [],
            previousId = '',
            variant = 0,
            targets = [],
            pointerMoved = false;
        const pointers = new Map();
        function label(btn, key) {
            btn.setAttribute('aria-label', text[key]);
            btn.title = text[key];
        }
        function control(parent, key) {
            const b = node($(parent), 'button', 'ft-control');
            b.type = 'button';
            b.dataset.action = key;
            label(b, key);
            if (key === 'practice') b.innerHTML = practiceIcon || '<span aria-hidden="true">?</span>';
            else b.innerHTML = icon(key === 'sound' ? 'replay' : key);
            buttons[key] = b;
            return b;
        }
        const picker = control('.ft-switch', 'speaker');
        picker.setAttribute('aria-expanded', 'false');
        picker.hidden = speakers.length < 2;
        for (const id of speakers) {
            const b = node(options, 'button', 'ft-choice');
            b.type = 'button';
            b.dataset.view = id;
            b.setAttribute('aria-label', text.person.replace('%d', all.indexOf(people[id]) + 1));
            portrait(b, people[id]);
            choices[id] = b;
        }
        const modes = ['explore', 'practice', 'listen'];
        modes.forEach((m) => control('.ft-modes', m));
        if (onClose) control('.ft-exit', 'close');
        else control('.ft-exit', 'home');
        ['previous', 'replay', 'pause', 'next', 'more'].forEach((k) => control('.ft-controls', k));
        ['zoomOut', 'fit', 'zoomIn'].forEach((k) => control('.ft-zoom', k));
        if (onClose) control('.ft-zoom', 'home');
        control('.ft-unlock', 'sound');
        const map = mini.firstElementChild;
        label(mini, 'home');
        map.setAttribute('viewBox', [total.l, total.t, total.w, total.h].join(' '));
        map.setAttribute('preserveAspectRatio', 'none');
        const viewport = shape(map, 'rect', { class: 'ft-viewport', rx: 28 });
        for (const p of all) {
            const b = node(world, 'button', 'ft-person');
            p.el = b;
            b.type = 'button';
            b.dataset.id = p.id;
            b.style.left = p.x + 'px';
            b.style.top = p.y + 'px';
            b.setAttribute('aria-label', text.person.replace('%d', all.indexOf(p) + 1));
            const img = portrait(b, p);
            on(img, 'error', () => b.classList.add('ft-broken'));
            on(img, 'load', () => b.classList.remove('ft-broken'));
            const badge = node(b, 'span', 'ft-badge');
            badge.innerHTML = icon('pin');
            const result = node(b, 'span', 'ft-result');
            result.innerHTML = icon('check');
            p.dot = shape(map, 'rect', { x: p.x - 32, y: p.y - 32, width: 64, height: 64, rx: 22 });
        }
        let W = 0,
            H = 0,
            cam = { x: 0, y: 0, z: 1 };
        const minZoom = () => Math.min((W - 16) / total.w, (H - 16) / total.h, 1);
        function update(pos) {
            const z = clamp(pos.z, minZoom(), 2.3);
            const x = clamp(pos.x, total.l + 40, total.l + total.w - 40),
                y = clamp(pos.y, total.t + 40, total.t + total.h - 40);
            cam = { x, y, z };
            world.style.transform =
                'translate(' + (W / 2 - x * z) + 'px,' + (H / 2 - y * z) + 'px) scale(' + z + ')';
            for (const [attr, val] of Object.entries({
                x: x - W / 2 / z,
                y: y - H / 2 / z,
                width: W / z,
                height: H / z,
            }))
                viewport.setAttribute(attr, val);
            buttons.zoomIn.disabled = z >= 2.29;
            buttons.zoomOut.disabled = z <= minZoom() + 0.001;
        }
        function move(pos, smooth = true) {
            cancelAnimationFrame(camFrame);
            if (!smooth || reduced.matches) {
                update(pos);
                return;
            }
            const start = performance.now(),
                a = cam;
            const tick = (now) => {
                const f = 1 - Math.pow(1 - clamp((now - start) / 325, 0, 1), 3);
                update({ x: a.x + (pos.x - a.x) * f, y: a.y + (pos.y - a.y) * f, z: a.z + (pos.z - a.z) * f });
                if (f < 1 && !closed) camFrame = requestAnimationFrame(tick);
            };
            camFrame = requestAnimationFrame(tick);
        }
        function fitBox(box, limit = 2.3) {
            return { ...box, z: Math.min((W - 28) / box.w, (H - 32) / box.h, limit) };
        }
        function startView() {
            const home = new Set(speakers);
            // A small vocabulary may have only one playable answer in the core
            // family for a parent. Include that speaker's nearest relatives too.
            const answers = [...new Set(cues.filter((c) => c.from === speaker && !c.tourOnly).map((c) => c.to[0]))];
            if (answers.filter((id) => home.has(id)).length < 2) {
                const distance = (id) => Math.hypot(people[id].x - people[speaker].x, people[id].y - people[speaker].y);
                answers.sort((a, b) => distance(a) - distance(b)).slice(0, 3).forEach((id) => home.add(id));
            }
            const box = bounds([...home].map((s) => people[s]));
            return fitBox(box, Math.min(1.56, Math.max(1.22, W / 720)));
        }
        const fits = (p) =>
            Math.abs(p.x - cam.x) * cam.z + 50 * cam.z <= W / 2 - 1 &&
            Math.abs(p.y - cam.y) * cam.z + 50 * cam.z <= H / 2 - 1;
        function origins(c) {
            return c.alsoFrom ? [c.from, c.alsoFrom] : [c.from];
        }
        const tourViews = new Map();
        function planTour() {
            // Choose examples before sorting. Keep the selected speaker's version
            // of a word even when another speaker has a shorter route.
            const seen = new Set();
            const stops = [...cues.filter((c) => c.from === speaker), ...cues.filter((c) => c.from !== speaker)]
                .filter((c) => {
                    if (seen.has(c.word)) return false;
                    seen.add(c.word);
                    return true;
                });
            const core = data.families.find((f) =>
                f.parents.length === 2 && f.parents.every((id) => speakers.includes(id)) &&
                f.children.some((id) => speakers.includes(id))
            );
            const child = core?.children.find((id) => speakers.includes(id));
            const middle = core ? (people[core.parents[0]].x + people[core.parents[1]].x) / 2 : 0;
            const locations = new Map();
            for (const p of all) {
                if (!main.has(p.id)) {
                    // Each detached example has its own family and its own view.
                    const first = all.findIndex((v) => !main.has(v.id) && route(p.id, v.id).length);
                    locations.set(p.id, { branch: 4 + first, distance: 0 });
                } else if (core && !speakers.includes(p.id)) {
                    // The path from a child identifies the parent's branch even
                    // when a spouse or cousin is drawn on the other side.
                    const path = route(child, p.id);
                    const side = core.parents.findIndex((id) => path.includes(people[id]));
                    const family = data.families.find((f) => f.parents.includes(p.id)) ||
                        data.families.find((f) => f.children.includes(p.id));
                    const household = family?.parents.map((id) => people[id]) || [p];
                    locations.set(p.id, { branch: side === 1 ? 3 : 1, distance: Math.abs(bounds(household).x - middle) });
                }
            }
            const rows = stops.map((cue) => {
                const places = [...origins(cue), ...cue.to].map((id) => locations.get(id)).filter(Boolean);
                const sides = new Set(places.map((v) => v.branch));
                // Examples spanning both branches make a natural bridge between them.
                const branch = sides.size > 1 ? 2 : places[0]?.branch || 0;
                const distance = Math.max(0, ...places.map((v) => v.distance));
                const points = origins(cue).flatMap((from) =>
                    [people[from], ...cue.to.flatMap((to) => [people[to], ...route(from, to)])]
                );
                return { cue, branch, distance, points };
            });
            rows.sort((a, b) => a.branch - b.branch || a.distance - b.distance);
            playlist = rows.map((row) => row.cue);
            return rows;
        }
        let tourRows = [];
        function frameTour() {
            // Hold a shared frame across consecutive examples. On narrow screens
            // separate the outer households so closer faces stay readable.
            tourViews.clear();
            const limit = Math.min(1.36, W / 315, H / 316);
            let branch, view, points, outer;
            for (const row of tourRows) {
                const next = row.branch === branch ? fitBox(bounds([...points, ...row.points]), limit) : null;
                // At 48px per face, start one wider view for the rest of the
                // branch. Never bounce back in for a shorter arrow in that view.
                if (!next || (!outer && next.z < 0.48)) {
                    outer = !!next || fitBox(bounds(row.points), limit).z < 0.48;
                    branch = row.branch;
                    view = {};
                    points = new Set();
                }
                for (const p of row.points) points.add(p);
                Object.assign(view, fitBox(bounds([...points]), limit));
                tourViews.set(row.cue, view);
            }
        }
        function centerOn(c, smooth = true) {
            const view = tourViews.get(c);
            move(view, smooth && (cam.x !== view.x || cam.y !== view.y || cam.z !== view.z));
        }
        function resize() {
            const initial = !W;
            W = stage.clientWidth;
            H = stage.clientHeight;
            if (!W || !H) return;
            if (initial) move(startView(), false);
            else if (mode === 'listen' && current) {
                frameTour();
                centerOn(current, false);
            }
            else {
                move(cam, false);
                reconsider();
            }
        }
        function zoom(factor, x = W / 2, y = H / 2, smooth = true) {
            const z = clamp(cam.z * factor, minZoom(), 2.3),
                d = 1 / cam.z - 1 / z;
            move({ x: cam.x + (x - W / 2) * d, y: cam.y + (y - H / 2) * d, z }, smooth);
            reconsider(smooth ? 360 : 180);
        }
        function menu(show) {
            options.hidden = !show;
            picker.setAttribute('aria-expanded', String(show));
        }
        function select(id) {
            speaker = id;
            menu(false);
            picker.querySelector('.ft-photo')?.remove();
            portrait(picker, people[speaker]);
            for (const other of speakers) choices[other].setAttribute('aria-pressed', String(id === other));
            for (const p of all) {
                p.el.classList.toggle('ft-speaker', p.id === id);
                p.dot.classList.toggle('ft-from', p.id === id);
            }
        }
        function clearTrace() {
            cancelAnimationFrame(frame);
            arrows.replaceChildren();
            for (const p of all) {
                p.el.classList.remove('ft-hit', 'ft-miss', 'ft-source', 'ft-destination', 'ft-via');
                p.dot.classList.remove('ft-to');
            }
        }
        function trace(c) {
            const traces = [];
            for (const from of origins(c)) {
                people[from].el.classList.add('ft-source');
                for (const id of c.to) {
                    const dest = people[id];
                    dest.el.classList.add('ft-destination');
                    dest.dot.classList.add('ft-to');
                    const ps = route(from, id);
                    if (ps.length < 2) continue;
                    for (const p of ps.slice(1, -1)) if (p.el) p.el.classList.add('ft-via');
                    const path = shape(arrows, 'path', { d: line(ps), class: 'ft-trail' });
                    const len = path.getTotalLength();
                    const head = shape(arrows, 'path', { d: 'M0 0L-21 -12L-17 0L-21 12Z', class: 'ft-arrowhead' });
                    traces.push({ path, len, head });
                }
            }
            function advance(completed = false) {
                const progress =
                    completed || reduced.matches
                        ? 1
                        : clamp((audio.currentTime / (audio.duration || 1)) * 1.18, 0, 1);
                for (const { path, head, len } of traces) {
                    const d = 44 + (len - 101) * progress;
                    const a = path.getPointAtLength(d - 1),
                        b = path.getPointAtLength(d);
                    head.setAttribute(
                        'transform',
                        'translate(' +
                            b.x +
                            ' ' +
                            b.y +
                            ') rotate(' +
                            (Math.atan2(b.y - a.y, b.x - a.x) * 180) / Math.PI +
                            ')'
                    );
                    path.setAttribute('stroke-dasharray', d + ' ' + len);
                }
                if (!audio.paused && progress < 1 && !closed) frame = requestAnimationFrame(() => advance());
            }
            advance();
            return () => advance(true);
        }
        function progress() {
            meter.hidden = mode === 'explore';
            meter.replaceChildren();
            if (mode === 'listen') {
                const bar = node(meter, 'i', 'ft-bar');
                bar.style.width = ((index + 1) / playlist.length) * 100 + '%';
            } else if (mode === 'practice') {
                for (let i = 0; i < 5; i++) {
                    const dot = node(meter, 'i', 'ft-star');
                    dot.classList.toggle('ft-earned', i < correct);
                    dot.innerHTML =
                        '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 2 3 6.5 7.5.8-5.6 5 1.6 7.1-6.5-3.6-6.5 3.6 1.6-7.1-5.6-5 7.5-.8Z"/></svg>';
                }
            }
        }
        function controls() {
            root.dataset.mode = mode;
            root.dataset.speaker = speaker;
            picker.hidden = speakers.length < 2 || mode === 'listen';
            for (const m of modes) buttons[m].setAttribute('aria-pressed', String(m === mode));
            for (const k of ['pause', 'next', 'previous']) buttons[k].hidden = mode !== 'listen';
            buttons.more.hidden = mode !== 'explore' || targets.length < 2;
            buttons.replay.disabled = !current;
            label(buttons.pause, paused ? 'resume' : 'pause');
            buttons.pause.innerHTML = icon(paused ? 'resume' : 'pause');
            progress();
        }
        function stop() {
            ++turn;
            clearTimeout(timer);
            clearTimeout(tourTimer);
            clearTimeout(hideTimer);
            clearTimeout(loadTimeout);
            audio.onplaying = audio.onended = audio.onerror = null;
            audio.pause();
            waiting = false;
            $('.ft-unlock').hidden = true;
            root.classList.remove('ft-playing', 'ft-busy');
            clearTrace();
        }
        function play(c, show = true, done = null) {
            stop();
            current = c;
            // A second tap before the prompt starts is not another guess.
            waiting = !show;
            controls();
            const token = turn;
            const button = buttons.sound;
            button.onclick = null;
            let finishPath,
                started = false;
            const blocked = (retry) => {
                if (token !== turn) return;
                clearTimeout(hideTimer);
                clearTimeout(loadTimeout);
                waiting = true;
                root.classList.remove('ft-busy', 'ft-playing');
                $('.ft-unlock').hidden = false;
                button.innerHTML = icon(retry ? 'retry' : 'replay');
                label(button, retry ? 'retry' : 'sound');
                status.textContent = text[retry ? 'retry' : 'sound'];
                button.onclick = () => {
                    if (turn === token) play(c, show, done);
                };
            };
            if (document.hidden) {
                waiting = true;
                const visible = () => {
                    if (document.hidden) return;
                    document.removeEventListener('visibilitychange', visible);
                    if (token === turn) play(c, show, done);
                };
                on(document, 'visibilitychange', visible);
                return;
            }
            audio.dataset.recording = String(c.recording);
            audio.src = c.audio;
            hideTimer = setTimeout(() => root.classList.add('ft-busy'), 200);
            // A stalled media request needn't leave the learner looking at a spinner indefinitely.
            loadTimeout = setTimeout(() => {
                if (token === turn && !started) {
                    audio.pause();
                    blocked(true);
                }
            }, 9000);
            audio.onplaying = () => {
                if (token !== turn) return;
                clearTimeout(hideTimer);
                clearTimeout(loadTimeout);
                root.classList.remove('ft-busy');
                root.classList.add('ft-playing');
                if (started) return;
                started = true;
                waiting = false;
                $('.ft-unlock').hidden = true;
                status.textContent = show ? c.label : text.practice;
                if (show) finishPath = trace(c);
            };
            audio.onerror = () => blocked(true);
            audio.onended = () => {
                if (token !== turn) return;
                clearTimeout(hideTimer);
                clearTimeout(loadTimeout);
                root.classList.remove('ft-playing', 'ft-busy');
                cancelAnimationFrame(frame);
                finishPath?.();
                if (done) done();
            };
            audio.play().catch((err) => {
                if (token === turn) blocked(err.name !== 'NotAllowedError');
            });
        }
        // Never change the selected viewpoint on a portrait tap. Where the source
        // card describes a whole group, replay that example from its correct origin.
        function related(id) {
            const direct = cues.filter((c) => c.from === speaker && c.to.includes(id));
            const third = cues.filter((c) => !speakers.includes(c.from) && c.to.includes(id));
            // In the main family only play the chosen person's relationships.
            // The sole exception is another person's own fixed example (e.g. fiancé).
            if (main.has(id)) {
                if (direct.length) return direct.sort((a, b) => a.to.length - b.to.length);
                return cues.some((c) => speakers.includes(c.from) && c.to.includes(id)) ? [] : third;
            }
            let items = third;
            if (!items.length) items = cues.filter((c) => c.from === id && !speakers.includes(c.from));
            if (!items.length) {
                // A supporting portrait in an example (e.g. a shared parent).
                const examples = cues.filter((c) => !speakers.includes(c.from) && route(c.from, id).length);
                items = examples.filter((c) => c.to.some((t) => route(c.from, t).includes(people[id])));
                if (!items.length)
                    items = examples
                        .sort((a, b) => route(a.from, id).length - route(b.from, id).length)
                        .slice(0, 1);
            }
            return items.sort((a, b) => a.to.length - b.to.length);
        }
        function explore(id, cycle = false) {
            if (id === speaker && !cycle) {
                menu(true);
                return;
            }
            const list = related(id);
            if (!list.length) {
                menu(true);
                return;
            }
            variant = previousId === id ? (variant + 1) % list.length : 0;
            previousId = id;
            targets = list;
            play(list[variant]);
        }
        function practicePool() {
            return cues.filter(
                (c) =>
                    c.from === speaker &&
                    !c.tourOnly &&
                    c.to.length === 1 &&
                    fits(people[c.to[0]]) &&
                    !people[c.to[0]].el.classList.contains('ft-broken')
            );
        }
        function eligible(c, id) {
            return (
                c &&
                cues.some(
                    (other) =>
                        other.from === speaker && !other.tourOnly && other.group === c.group && other.to[0] === id
                )
            );
        }
        function resetHint() {
            misses = 0;
            $('.ft-hint')?.classList.remove('ft-hint');
        }
        function question() {
            stop();
            resetHint();
            locked = false;
            current = null;
            const pool = practicePool();
            const ids = [...new Set(pool.map((c) => c.to[0]))];
            for (const p of all) p.el.classList.toggle('ft-unavailable', !ids.includes(p.id) && p.id !== speaker);
            const empty = ids.length < 2;
            root.classList.toggle('ft-empty', empty);
            if (empty) {
                status.textContent = text.home;
                controls();
                return;
            }
            let candidates = pool.filter((c) => !attempts.includes(c.group));
            if (!candidates.length) {
                attempts = attempts.slice(-1);
                candidates = pool.filter((c) => !attempts.includes(c.group));
            }
            if (!candidates.length) candidates = pool;
            const fresh = candidates.filter((c) => c.to[0] !== lastTarget);
            if (fresh.length) candidates = fresh;
            const pick = candidates[Math.floor(Math.random() * candidates.length)];
            lastTarget = pick.to[0];
            attempts.push(pick.group);
            attempts = attempts.slice(-10);
            if (correct === 5) correct = 0;
            play(pick, false);
        }
        // Reuse the unlocked player. Only a correct answer traces the spoken word.
        function playFeedback(url, replay) {
            if (!url) return replay();
            const token = turn;
            let finished = false;
            function finish(delay) {
                if (finished || token !== turn) return;
                finished = true;
                clearTimeout(timer);
                audio.onended = audio.onerror = null;
                audio.pause();
                timer = setTimeout(replay, delay);
            }
            delete audio.dataset.recording;
            audio.onended = () => finish(180);
            audio.onerror = () => finish(0);
            // A missing or stalled effect must never hold up a practice round.
            timer = setTimeout(() => finish(0), 1800);
            audio.src = url;
            audio.play().catch(() => finish(0));
        }
        function answer(id) {
            if (current && !current.to.some((t) => fits(people[t])) && !locked) {
                question();
                return;
            }
            if (
                locked ||
                waiting ||
                !current ||
                !fits(people[id]) ||
                id === speaker ||
                people[id].el.classList.contains('ft-unavailable')
            )
                return;
            const b = people[id].el;
            stop();
            if (!eligible(current, id)) {
                waiting = true;
                misses++;
                b.classList.add('ft-miss');
                status.textContent = text.again;
                // Hint at one visible example. Other people in the same group still count.
                if (misses >= 2) people[current.to[0]].el.classList.add('ft-hint');
                playFeedback(wrongSoundUrl, () => play(current, false));
                return;
            }
            resetHint();
            locked = true;
            correct++;
            lastTarget = id;
            progress();
            b.classList.add('ft-hit');
            status.textContent = text.correct;
            // If the same word describes two cousins, trace the one the learner chose.
            const chosen = { ...current, to: [id] };
            playFeedback(correctSoundUrl, () => {
                play(chosen, true, () => {
                    timer = setTimeout(question, correct === 5 ? 1250 : 500);
                });
                b.classList.add('ft-hit');
            });
        }
        function listen(at, delay = true) {
            stop();
            index = (at + playlist.length) % playlist.length;
            current = playlist[index];
            paused = false;
            controls();
            centerOn(current, delay);
            const cue = current;
            const start = () =>
                play(cue, true, () => {
                    tourTimer = setTimeout(() => listen(index + 1), 850);
                });
            if (delay && !reduced.matches) tourTimer = setTimeout(start, 350);
            else start();
        }
        function togglePause() {
            if (paused) {
                listen(index, false);
                return;
            }
            paused = true;
            ++turn;
            cancelAnimationFrame(frame);
            buttons.sound.onclick = null;
            $('.ft-unlock').hidden = true;
            clearTimeout(tourTimer);
            clearTimeout(hideTimer);
            clearTimeout(loadTimeout);
            audio.pause();
            root.classList.remove('ft-playing', 'ft-busy');
            controls();
        }
        function setMode(next) {
            stop();
            resetHint();
            menu(false);
            cancelAnimationFrame(camFrame);
            mode = next;
            current = null;
            previousId = '';
            targets = [];
            attempts = [];
            correct = 0;
            locked = false;
            paused = false;
            clearTimeout(panTimer);
            root.classList.remove('ft-empty');
            for (const p of all) p.el.classList.remove('ft-unavailable');
            if (mode === 'listen') {
                tourRows = planTour();
                frameTour();
                listen(0, false);
            } else if (mode === 'practice') {
                question();
            } else {
                const first = cues.find((c) => c.from === speaker && !c.tourOnly && fits(people[c.to[0]]));
                for (const p of all)
                    if (main.has(p.id) && p.id !== speaker && !related(p.id).length)
                        p.el.classList.add('ft-unavailable');
                if (first) {
                    explore(first.to[0]);
                    previousId = '';
                } else controls();
            }
        }
        function reconsider(ms = 160) {
            if (mode !== 'practice') return;
            clearTimeout(panTimer);
            panTimer = setTimeout(() => {
                if (mode !== 'practice' || locked || closed) return;
                const pool = practicePool();
                if (!current || !pool.includes(current) || new Set(pool.map((c) => c.to[0])).size < 2) question();
                else
                    for (const p of all)
                        p.el.classList.toggle(
                            'ft-unavailable',
                            p.id !== speaker && !pool.some((c) => c.to[0] === p.id)
                        );
            }, ms);
        }
        function home() {
            if (mode === 'listen') {
                move(startView(), false);
                setMode('explore');
                return;
            }
            move(startView());
            reconsider(360);
        }
        function action(key) {
            if (key === 'speaker') {
                menu(options.hidden);
                return;
            }
            menu(false);
            if (modes.includes(key)) {
                if (mode !== key) setMode(key);
                return;
            }
            switch (key) {
                case 'home':
                    home();
                    break;
                case 'fit':
                    move(fitBox(total));
                    reconsider(360);
                    break;
                case 'zoomIn':
                case 'zoomOut':
                    zoom(key === 'zoomIn' ? 1.45 : 1 / 1.45);
                    break;
                case 'pause':
                    togglePause();
                    break;
                case 'previous':
                    listen(index - 1);
                    break;
                case 'next':
                    listen(index + 1);
                    break;
                case 'replay':
                    if (mode === 'listen') listen(index, false);
                    else if (current && !locked && !waiting) play(current, mode === 'explore');
                    break;
                case 'more':
                    if (current) {
                        previousId = previousId || current.to[0];
                        explore(previousId, true);
                    }
                    break;
                case 'close':
                    finish();
                    break;
            }
        }
        // Keep gestures in the canvas. A drag or a pinch never counts as an answer.
        on(stage, 'pointerdown', (e) => {
            if (e.button !== 0) return;
            cancelAnimationFrame(camFrame);
            menu(false);
            if (!pointers.size) {
                pointerMoved = false;
                pressed = point(e.clientX, e.clientY);
            }
            pointers.set(e.pointerId, point(e.clientX, e.clientY));
            if (pointers.size > 1) pointerMoved = true;
            (e.target.closest('button') || stage).setPointerCapture(e.pointerId);
        });
        function fingers() {
            const [a, b] = pointers.values();
            return b
                ? { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, d: Math.max(1, Math.hypot(a.x - b.x, a.y - b.y)) }
                : { ...a, d: 1 };
        }
        on(stage, 'pointermove', (e) => {
            if (!pointers.has(e.pointerId)) return;
            if (!pointerMoved && Math.hypot(e.clientX - pressed.x, e.clientY - pressed.y) < 6) return;
            pointerMoved = true;
            const before = fingers();
            pointers.set(e.pointerId, point(e.clientX, e.clientY));
            const after = fingers(),
                r = stage.getBoundingClientRect();
            const z = clamp((cam.z * after.d) / before.d, minZoom(), 2.3);
            update({
                x: cam.x + (before.x - r.left - W / 2) / cam.z - (after.x - r.left - W / 2) / z,
                y: cam.y + (before.y - r.top - H / 2) / cam.z - (after.y - r.top - H / 2) / z,
                z,
            });
            stage.classList.add('ft-dragging');
        });
        function up(e) {
            pointers.delete(e.pointerId);
            if (pointers.size) return;
            stage.classList.remove('ft-dragging');
            if (pointerMoved) reconsider(80);
        }
        on(stage, 'pointerup', up);
        on(stage, 'pointercancel', up);
        on(
            stage,
            'wheel',
            (e) => {
                e.preventDefault();
                const r = stage.getBoundingClientRect();
                zoom(Math.exp(-clamp(e.deltaY, -150, 150) * 0.0025), e.clientX - r.left, e.clientY - r.top, false);
            },
            { passive: false }
        );
        on(mini, 'click', (e) => {
            const r = mini.firstElementChild.getBoundingClientRect();
            if (!e.detail) {
                home();
                return;
            }
            const x = total.l + (total.w * (e.clientX - r.left)) / r.width,
                y = total.t + (total.h * (e.clientY - r.top)) / r.height;
            move({ x, y, z: Math.max(cam.z, startView().z * 0.8) });
            reconsider(380);
        });
        on(root, 'click', (e) => {
            const btn = e.target.closest('button');
            if (!btn) return;
            const { action: key, view, id } = btn.dataset;
            if (view) {
                select(view);
                move(startView(), false);
                setMode(mode);
                picker.focus({ preventScroll: true });
                return;
            }
            if (key) {
                action(key);
                return;
            }
            if (!id || (pointerMoved && e.detail)) return;
            if (btn.classList.contains('ft-broken')) {
                const img = btn.querySelector('img');
                img.src = people[id].image;
                return;
            }
            if (mode === 'practice') answer(id);
            else if (mode === 'listen') {
                const at = playlist.findIndex((c) => c.to.includes(id));
                const offset =
                    at >= 0
                        ? at
                        : playlist.findIndex(
                              (c) =>
                                  route(c.from, id).length &&
                                  c.to.some((t) => route(c.from, t).includes(people[id]))
                          );
                if (offset >= 0) listen(offset);
            } else explore(id);
        });
        on(root, 'keydown', (e) => {
            if (e.key === 'Escape' && !options.hidden) {
                e.preventDefault();
                menu(false);
                picker.focus();
                return;
            }
            const dir = { ArrowUp: [0, -1], ArrowDown: [0, 1], ArrowLeft: [-1, 0], ArrowRight: [1, 0] }[e.key];
            if (dir) {
                e.preventDefault();
                move({ x: cam.x + (dir[0] * 110) / cam.z, y: cam.y + (dir[1] * 110) / cam.z, z: cam.z });
                reconsider(370);
            } else if (e.key === 'Home') {
                e.preventDefault();
                home();
            } else if (e.key === '+' || e.key === '=') zoom(1.45);
            else if (e.key === '-') zoom(1 / 1.45);
        });
        on(world, 'focusin', (e) => {
            const p = people[e.target.dataset.id];
            if (p && e.target.matches(':focus-visible') && !fits(p)) {
                move({ ...p, z: cam.z }, false);
                reconsider();
            }
        });
        on(document, 'visibilitychange', () => {
            if (!document.hidden) return;
            if (mode === 'listen' && !paused) togglePause();
            else if (mode !== 'listen' && !audio.paused) {
                audio.pause();
                if (locked) {
                    locked = false;
                    question();
                }
            }
        });
        const observer = new ResizeObserver(resize);
        function finish() {
            if (closed) return;
            closed = true;
            stop();
            clearTimeout(panTimer);
            cancelAnimationFrame(camFrame);
            controller.abort();
            observer.disconnect();
            audio.removeAttribute('src');
            audio.load();
            root.close();
            root.remove();
            onClose?.();
        }
        on(root, 'cancel', (e) => {
            e.preventDefault();
            if (onClose) finish();
        });
        on(root, 'close', finish);
        root.showModal();
        select(speaker);
        resize();
        observer.observe(stage);
        setMode('explore');
        root.focus({ preventScroll: true });
        return { close: finish };
    }
    window.LLFamilyTree = { open };
})();
