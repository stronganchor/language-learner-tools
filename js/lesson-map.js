(() => {
    'use strict';
    const root = document.getElementById('ll-lesson-map');
    const options = window.LLLessonMap;
    if (!root || !options?.boards?.length) return;
    const {boards, text, returnUrl} = options;
    const total = boards.reduce((sum, board) => sum + board.places.length, 0);
    const el = (tag, cls, label) => {
        const node = document.createElement(tag);
        if (cls) node.className = cls;
        if (label) node.textContent = label;
        return node;
    };
    function control(label, cls, action) {
        const b = el('button', cls, label);
        b.type = 'button';
        b.addEventListener('click', action);
        return b;
    }
    const icons = {
        back: 'M20 12H4m7-7-7 7 7 7',
        hint: 'M9 17h6m-5 4h4M9 14c0-2-4-3-4-7a7 7 0 0 1 14 0c0 4-4 5-4 7',
        next: 'M4 12h16m-7-7 7 7-7 7',
        replay: 'M4 10a8 8 0 1 1 1 7M4 4v6h6',
        check: 'M4 12l5 5L20 6',
    };
    function icon(name) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(svg.namespaceURI, 'path');
        path.setAttribute('d', icons[name]);
        svg.append(path);
        return svg;
    }
    function hebrew(label) {
        const word = el('bdi', '', label);
        word.lang = 'he';
        word.dir = 'rtl';
        return word;
    }
    const top = el('header', 'lm-top');
    const close = el('a', 'lm-round');
    close.href = returnUrl;
    close.setAttribute('aria-label', text.close);
    close.title = text.close;
    close.append(icon('back'));
    const heading = el('div', 'lm-heading');
    const title = el('h1');
    heading.append(el('span', '', text.title), title);
    const count = el('output', 'lm-count');
    const progress = el('progress');
    progress.max = total;
    progress.setAttribute('aria-label', text.title);
    top.append(close, heading, count);
    const field = el('section', 'lm-field');
    const scene = el('div', 'lm-scene');
    const rail = el('div', 'lm-rail');
    const caption = el('div', 'lm-caption');
    const status = el('strong');
    status.setAttribute('role', 'status');
    const guide = el('p', 'lm-guide', text.how);
    const tray = el('div', 'lm-tray');
    const hint = control('', 'lm-round lm-hint', suggest);
    hint.setAttribute('aria-label', text.hint);
    hint.title = text.hint;
    hint.append(icon('hint'));
    caption.append(status, hint);
    rail.append(caption, guide, tray);
    field.append(scene, rail);
    const credits = el('details', 'lm-credits');
    credits.append(el('summary', '', text.credits), el('p', '',
        'Natural Earth · Mapzen Terrain Tiles (AWS Open Data) · Global GMTED2010 and SRTM terrain data courtesy of the U.S. Geological Survey. Global ETOPO1 terrain data U.S. National Oceanic and Atmospheric Administration.'));
    root.replaceChildren(top, progress, field, credits);
    let index = 0, completed = 0, first = 0, selected = null, target = null, generation = 0;
    let reviewing = false, drag = null, suppressClick = false;
    let spots, labels, placed, missed, failures, pins;
    const shuffle = ids => {
        for (let i = ids.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [ids[i], ids[j]] = [ids[j], ids[i]];
        }
        return ids;
    };
    function progressUpdate() {
        count.textContent = completed + ' / ' + total;
        progress.value = completed;
    }
    function refresh() {
        spots.forEach((spot, id) => {
            spot.setAttribute('aria-pressed', String(id === target));
            labels[id].setAttribute('aria-pressed', String(id === selected));
            spot.classList.remove('is-hint', 'is-miss');
            pins[id].classList.toggle('is-on', id === target);
        });
        status.textContent = selected === null ? text.choose : text.place;
    }
    function suggest() {
        const id = selected ?? target ?? labels.findIndex(label => !label.disabled);
        if (id < 0) return;
        missed.add(id);
        selected = id;
        target = null;
        refresh();
        spots[id].classList.add('is-hint');
        pins[id].classList.add('is-on');
        status.textContent = text.place + ' · ' + text.spot + ' ' + (id + 1);
    }
    function match(label, place) {
        if (placed.has(label) || placed.has(place)) return;
        const byKey = document.activeElement === spots[place] || document.activeElement === labels[label];
        if (label !== place) {
            missed.add(label);
            failures[label]++;
            selected = label;
            target = null;
            refresh();
            void spots[place].offsetWidth;
            spots[place].classList.add('is-miss');
            status.textContent = text.miss;
            if (failures[label] >= 2) suggest();
            return;
        }
        if (!missed.has(label)) first++;
        placed.add(label);
        completed++;
        progressUpdate();
        selected = target = null;
        refresh();
        fill(label);
        status.textContent = text.correct;
        if (placed.size === spots.length) finish();
        else if (byKey) labels.find(b => !b.disabled)?.focus({preventScroll: true});
    }
    function choose(id) {
        if (target !== null) return match(id, target);
        selected = selected === id ? null : id;
        refresh();
    }
    function pick(id) {
        if (selected !== null) return match(selected, id);
        target = target === id ? null : id;
        refresh();
    }
    function fill(id) {
        const word = boards[index].places[id][0];
        spots[id].replaceChildren(hebrew(word));
        spots[id].classList.add('is-filled');
        spots[id].setAttribute('aria-label', text.spot + ' ' + (id + 1) + ' · ' + word);
        spots[id].disabled = labels[id].disabled = true;
        pins[id].classList.add('is-filled');
        labels[id].replaceChildren(icon('check'));
    }
    function finish() {
        const last = index === boards.length - 1;
        hint.hidden = true;
        status.textContent = reviewing ? text.overview : last ? text.finish : text.done;
        guide.textContent = last || reviewing ? text.first + ' · ' + first + ' / ' + total : boards[index + 1].name;
        const next = control(last ? text.again : text.next, 'lm-action', () => {
            if (last) {
                completed = first = index = 0;
                reviewing = false;
            } else { index++; }
            start();
        });
        next.append(icon(last ? 'replay' : 'next'));
        tray.replaceChildren(next);
        if (last) tray.append(control(text.overview, 'lm-action is-light', () => {
            reviewing = true;
            index = 0;
            start();
        }));
        next.focus({preventScroll: true});
    }
    function dropAt(x, y) {
        const node = document.elementFromPoint(x, y)?.closest('[data-lm-slot]');
        if (node && scene.contains(node) && !placed.has(+node.dataset.lmSlot)) return +node.dataset.lmSlot;

        // The tile floats above the finger. Accept a visible overlap too, with
        // numbered boxes taking priority over the smaller map pins.
        const tile = drag.ghost.getBoundingClientRect();
        for (const targets of [spots, pins]) {
            let best = null, score = 0;
            targets.forEach((target, id) => {
                if (placed.has(id)) return;
                const box = target.getBoundingClientRect();
                const width = Math.min(tile.right, box.right) - Math.max(tile.left, box.left);
                const height = Math.min(tile.bottom, box.bottom) - Math.max(tile.top, box.top);
                if (width <= 0 || height <= 0) return;
                const coverage = width * height / (Math.min(tile.width, box.width) * Math.min(tile.height, box.height));
                // Ignore incidental corner contact. Break ties by proximity.
                if (coverage < .2) return;
                const distance = Math.hypot(tile.left + tile.right - box.left - box.right, tile.top + tile.bottom - box.top) / 2;
                const weight = coverage / (1 + distance / box.width);
                if (weight > score) { best = id; score = weight; }
            });
            if (best !== null) return best;
        }
        return null;
    }
    function release() {
        if (!drag) return;
        drag.ghost?.remove();
        drag.node.classList.remove('is-dragging');
        spots.forEach(b => b.classList.remove('is-over'));
        pins.forEach(b => b.classList.remove('is-over'));
        drag = null;
    }
    function draggable(button, id) {
        button.addEventListener('pointerdown', event => {
            if (button.disabled || event.button !== 0 || !event.isPrimary || drag) return;
            suppressClick = false;
            drag = {id, node: button, x: event.clientX, y: event.clientY, pointer: event.pointerId};
            button.setPointerCapture(event.pointerId);
        });
        function move(event) {
            const x = event.clientX, y = event.clientY;
            if (!drag.ghost) {
                if (Math.hypot(x - drag.x, y - drag.y) < 7) return null;
                selected = id;
                target = null;
                refresh();
                button.classList.add('is-dragging');
                drag.ghost = el('div', 'lm-ghost');
                drag.ghost.setAttribute('aria-hidden', 'true');
                drag.ghost.append(hebrew(boards[index].places[id][0]));
                root.append(drag.ghost);
            }
            drag.ghost.style.left = x + 'px';
            drag.ghost.style.top = y + 'px';
            const over = dropAt(x, y);
            spots.forEach((b, i) => b.classList.toggle('is-over', i === over));
            pins.forEach((pin, i) => pin.classList.toggle('is-over', i === over));
            return over;
        }
        button.addEventListener('pointermove', event => {
            if (drag?.pointer === event.pointerId && drag.node === button) move(event);
        });
        button.addEventListener('pointerup', event => {
            if (!drag || drag.pointer !== event.pointerId || drag.node !== button) return;
            // Some touch devices deliver the final coordinates only on release.
            const destination = move(event);
            const moved = !!drag.ghost;
            release();
            if (moved) {
                suppressClick = true;
                if (destination !== null) match(id, destination);
                else {
                    selected = null;
                    refresh();
                }
            } else if (event.pointerType === 'touch') {
                // A tap immediately after a drag may not produce a native click.
                // Handle it here and ignore only the matching compatibility click.
                suppressClick = true;
                choose(id);
            }
        });
        for (const type of ['lostpointercapture', 'pointercancel']) {
            button.addEventListener(type, event => {
                if (drag?.pointer === event.pointerId) release();
            });
        }
    }
    function marker(place, id) {
        const [word, x, y, sx, sy] = place;
        const button = control('', 'lm-slot', () => pick(id));
        const pin = el('span', 'lm-pin');
        pin.dataset.lmSlot = button.dataset.lmSlot = id;
        pin.setAttribute('aria-hidden', 'true');
        pin.style.left = x + '%';
        pin.style.top = y + '%';
        const line = el('span', 'lm-line');
        line.style.left = x + '%';
        line.style.top = y + '%';
        line.style.width = Math.hypot(sx - x, sy - y) + '%';
        line.style.transform = 'rotate(' + Math.atan2(sy - y, sx - x) + 'rad)';
        button.style.left = sx + '%';
        button.style.top = sy + '%';
        button.setAttribute('aria-label', text.spot + ' ' + (id + 1));
        button.append(el('span', '', String(id + 1)));
        pin.addEventListener('click', () => { if (!button.disabled) pick(id); });
        const label = control('', 'lm-label', event => {
            if (!event.detail || !suppressClick) choose(id);
            suppressClick = false;
        });
        label.append(hebrew(word));
        draggable(label, id);
        labels.push(label);
        spots.push(button);
        pins.push(pin);
        scene.append(line, pin, button);
        if (reviewing) fill(id);
    }
    function start() {
        const current = ++generation, board = boards[index];
        release();
        spots = []; labels = []; pins = [];
        placed = new Set(); missed = new Set(); failures = board.places.map(() => 0);
        selected = target = null;
        title.textContent = board.name;
        title.tabIndex = -1;
        title.focus({preventScroll: true});
        hint.hidden = true;
        status.textContent = guide.textContent = '';
        progressUpdate();
        scene.replaceChildren(el('span', 'lm-spinner'));
        tray.replaceChildren();
        scene.setAttribute('aria-busy', 'true');
        const image = el('img', 'lm-art');
        image.alt = board.name;
        image.draggable = false;
        image.onload = () => {
            if (generation !== current) return;
            scene.setAttribute('aria-busy', 'false');
            scene.replaceChildren(image);
            board.places.forEach(marker);
            if (reviewing) return finish();
            hint.hidden = false;
            guide.textContent = text.how;
            tray.replaceChildren(...shuffle(labels.slice()));
            refresh();
        };
        image.onerror = () => {
            if (generation !== current) return;
            scene.removeAttribute('aria-busy');
            scene.replaceChildren(control(text.retry, 'lm-action', start));
            status.textContent = text.error;
        };
        image.src = board.image;
    }
    window.addEventListener('pagehide', release);
    root.addEventListener('keydown', event => {
        if (event.key === 'Escape' && placed.size < spots.length && !reviewing) {
            release();
            selected = target = null;
            refresh();
        }
    });
    start();
})();
