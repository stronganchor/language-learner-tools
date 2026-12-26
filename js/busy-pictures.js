(() => {
    'use strict';

    let config = window.llToolsBusyPictures;
    const launchers = [...document.querySelectorAll('[data-ll-busy-pictures-open]')];
    const createAudio = window.LLToolsBusyPicturesAudio?.create;
    if ((!config?.scenes?.length && !config?.request) || !launchers.length || !createAudio || typeof HTMLDialogElement === 'undefined') return;

    let scenes = config.scenes;
    const preReader = config.preReader === true;
    let launchRequest;
    let loadedDate;
    const {text} = config;
    const touchScreen = window.matchMedia('(pointer: coarse)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const MIN_VISIBLE_FRACTION = .5;
    const MIN_SCENE_AREA = .45;
    const FOCUS_MARGIN_PERCENT = 4;
    // Hit regions and highlight shapes share this normalized drawing space.
    const CONTOUR_DRAW_SCALE = 1000;

    function element(tag, className, content) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (content) node.textContent = content;
        return node;
    }

    function button(label, className, onClick) {
        const control = element('button', className);
        control.type = 'button';
        control.setAttribute('aria-label', label);
        control.addEventListener('click', onClick);
        return control;
    }

    function svgElement(tag, attributes) {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (const [name, value] of Object.entries(attributes)) node.setAttribute(name, value);
        return node;
    }

    function addIcon(control, paths) {
        control.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            + paths + '</svg>';
    }

    const shell = element('div', 'll-busy-shell');
    const dialog = element('dialog', 'll-busy-dialog');
    if (preReader) dialog.setAttribute('closedby', 'none');
    dialog.setAttribute('aria-label', text.title);
    const world = element('div', 'll-busy-world');
    const frame = element('div', 'll-busy-frame');
    const mount = launchers[0].closest('.ll-wordset-games-page') || document.body;
    const close = button(text.close, 'll-busy-control ll-busy-close', () => closeGame());
    addIcon(close, '<path d="m6 6 12 12M18 6 6 18"/>');
    const fallbackNext = button(text.next, 'll-busy-control ll-busy-fallback-next', advanceScene);
    addIcon(fallbackNext, '<path d="m9 5 7 7-7 7"/>');
    fallbackNext.hidden = true;
    const status = element('p', 'll-busy-status', text.listen);
    status.setAttribute('role', 'status');
    status.setAttribute('aria-atomic', 'true');
    const indicator = button(text.enableMic, 'll-busy-control ll-busy-indicator', () => controller.toggleMic());
    const micOn = element('span', 'll-busy-mic-symbol');
    const micOff = element('span', 'll-busy-mic-symbol');
    const micDownload = element('span', 'll-busy-mic-symbol');
    addIcon(micOn, '<rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3M9 21h6"/>');
    addIcon(micOff, '<path d="m3 3 18 18M9 8v4a3 3 0 0 0 4.4 2.6M9.4 4.5A3 3 0 0 1 15 6v4M5 11a7 7 0 0 0 7 7 7 7 0 0 0 4.6-1.7M19 11a7.3 7.3 0 0 1-.6 3M12 18v3M9 21h6"/>');
    addIcon(micDownload, '<rect x="6" y="3" width="6" height="12" rx="3"/><path d="M2 11a7 7 0 0 0 12 4.9M9 18v3M6 21h6M18.5 5v10m-3-3 3 3 3-3M16 19h5"/>');
    const micSpinner = element('span', 'll-busy-spinner ll-busy-mic-spinner');
    micSpinner.setAttribute('aria-hidden', 'true');
    const meter = element('span', 'll-busy-mic-meter');
    const meterPattern = [.44, .75, .92, 1, .87, .69, .51];
    const bars = meterPattern.map(() => element('i'));
    meter.append(...bars);
    indicator.append(micOn, micOff, micDownload, micSpinner, meter);
    indicator.hidden = true;
    world.append(frame, close, fallbackNext, indicator, status);
    dialog.append(world);
    shell.append(dialog);
    mount.append(shell);

    let sceneIndex = 0;
    let sceneReady = false;
    let renderGeneration = 0;
    let openedBy;
    let highlightedRegions = [];
    let glowLayer;
    const glowFilterId = 'll-busy-contour-glow-' + document.querySelectorAll('.ll-busy-dialog').length;
    let selectedRegion;
    let activeTargetTimer;
    let plane;
    let artwork;
    let exit;
    let exitButton;
    let exitRegions = [];
    let inactiveRegions = [];
    let sceneBounds;
    let sceneChanging = false;
    let sceneAnimation;
    let tapEffectUsed = false;
    let tapEffect;
    const targetRegions = new Map();
    let visibleTargets = [];
    let questionTargets = [];
    let history = {seen: [], last: ''};
    let fullscreenPending = false;
    let landscapeLock;
    let screenWakeLock;
    let screenWakeLockRequest;
    const storageKey = config.rotationKey ? 'll-tools:busy-pictures:' + config.rotationKey : '';

    function currentScene() {
        return scenes[sceneIndex];
    }

    const controller = createAudio({
        text,
        yesUrl: config.yesUrl,
        noUrl: config.noUrl,
        correctSoundUrl: config.correctSoundUrl,
        transitionSoundUrl: config.transitionSoundUrl,
        progress: config.progress,
        micKey: config.rotationKey,
        getTargets: () => sceneReady ? visibleTargets : [],
        getQuestionTargets: () => sceneReady ? questionTargets : [],
        onStatus(message) { status.textContent = message; },
        onTarget: highlightTarget,
        onExplore: exploreTapEffect,
        onMicState: showMicState,
        onMicLevel: showMicLevel,
    });

    function exploreTapEffect(target) {
        const scene = currentScene();
        const effect = scene.tapEffect;
        if (tapEffectUsed || effect?.wordId !== target.id || !selectedRegion) return;

        tapEffectUsed = true;
        const region = targetRegions.get(target.id).find(item => sameInstance(selectedRegion, item));
        const animate = window.LLToolsBusyPicturesEffects?.[effect.type];
        if (!reducedMotion.matches && region && animate) {
            return {...effect, onStart() {
                tapEffect = animate(plane, region, effect);
                if (tapEffect) clearHighlight();
            }};
        }
        return effect;
    }

    function pickScene() {
        if (storageKey) {
            try {
                const saved = JSON.parse(localStorage.getItem(storageKey));
                if (Array.isArray(saved?.seen)) history = saved;
            } catch (_) { /* Use session history when storage is unavailable. */ }
        }
        const ids = new Set(scenes.map(scene => scene.id));
        let seen = history.seen.filter(id => ids.has(id));
        let choices = scenes.filter(scene => !seen.includes(scene.id));
        if (!choices.length) {
            seen = [];
            choices = scenes.length > 1 ? scenes.filter(scene => scene.id !== history.last) : scenes;
        }
        const highestCount = Math.max(...choices.map(scene => scene.learnedCount || 0));
        const preferred = choices.filter(scene => (scene.learnedCount || 0) === highestCount);
        const pick = preferred[Math.floor(Math.random() * preferred.length)];
        history = {seen: [...seen, pick.id], last: pick.id};
        if (storageKey) {
            try {
                localStorage.setItem(storageKey, JSON.stringify(history));
            } catch (_) { /* The in-memory rotation still advances. */ }
        }
        return scenes.indexOf(pick);
    }

    function clearHighlight() {
        window.clearTimeout(activeTargetTimer);
        glowLayer?.remove();
        glowLayer = undefined;
        for (const region of highlightedRegions) {
            region.path.removeAttribute('data-feedback');
            region.glowPath = undefined;
            region.celebration?.remove();
            region.celebration = undefined;
        }
        highlightedRegions = [];
    }

    function confetti(region, particleCount) {
        if (reducedMotion.matches) return;
        const sprinkles = element('span', 'll-busy-celebration');
        sprinkles.setAttribute('aria-hidden', 'true');
        setBox(sprinkles, region.box);
        region.path.ownerSVGElement.after(sprinkles);
        region.celebration = sprinkles;
        const radius = Math.max(78, Math.min(192, Math.max(sprinkles.clientWidth, sprinkles.clientHeight) * 0.78));
        const colors = ['#ffde56', '#7dfa9b', '#67e1ff', '#ff8cad', '#ffd381', '#fefaea'];
        for (let i = 0; i < particleCount; i++) {
            const piece = element('i');
            const angle = 2 * Math.PI * i / particleCount + .1 * (i % 3);
            const distance = radius * (.63 + .15 * (i % 5));
            piece.style.setProperty('--ll-busy-confetti-x', Math.round(Math.cos(angle) * distance) + 'px');
            piece.style.setProperty('--ll-busy-confetti-y', Math.round(Math.sin(angle) * distance) + 'px');
            piece.style.setProperty('--ll-busy-confetti-color', colors[i % colors.length]);
            piece.style.setProperty('--ll-busy-confetti-delay', (i % 4) * 25 + 'ms');
            piece.style.setProperty('--ll-busy-confetti-spin', (i % 2 ? 280 : -230) + 'deg');
            sprinkles.append(piece);
        }
    }

    function highlightTarget(id, state) {
        if (!['tap', 'match'].includes(state)) return;
        clearHighlight();
        const visible = visibleRegions(id);
        const regions = selectedRegion?.id === id
            ? visible.filter(region => !region.voiceOnly && sameInstance(selectedRegion, region)) : visible;
        if (!regions.length) return;
        highlightedRegions = regions;
        const contours = regions[0].path.ownerSVGElement;
        const match = state === 'match';
        const glowDuration = match ? 2000 : 1000;
        // The filter uses CSS pixels even when the picture is cropped or rotated.
        glowLayer = svgElement('svg', {class: 'll-busy-glow ll-busy-glow--' + state, 'aria-hidden': 'true', focusable: 'false'});
        glowLayer.style.setProperty('--ll-busy-glow-duration', glowDuration + 'ms');
        const filter = svgElement('filter', {
            id: glowFilterId, filterUnits: 'userSpaceOnUse', x: '0', y: '0', width: '100%', height: '100%',
            'color-interpolation-filters': 'sRGB',
        });
        // Local coverage distinguishes a broad edge from a narrow stem even within one plant.
        // Blend the two sides through a soft silhouette so polygon corners leave no hard seam.
        const edgeFade = svgElement('feComponentTransfer', {});
        edgeFade.append(svgElement('feFuncA', {type: 'table',
            tableValues: '0 0 0 0 0 .01 .04 .12 .27 .42 .50 .48 .42 .35 .28 .21 .15 .10 .055 .02 0'}));
        filter.append(
            svgElement('feGaussianBlur', {in: 'SourceAlpha', stdDeviation: 2}),
            svgElement('feComposite', {in2: 'SourceAlpha', operator: 'over', result: 'silhouette'}),
            svgElement('feMorphology', {in: 'SourceAlpha', operator: 'dilate', radius: match ? 5 : 3}),
            svgElement('feGaussianBlur', {stdDeviation: match ? 10 : 7}),
            svgElement('feComposite', {in2: 'silhouette', operator: 'out', result: 'outer'}),
            svgElement('feGaussianBlur', {in: 'SourceAlpha', stdDeviation: match ? 10 : 8}),
            edgeFade,
            svgElement('feComposite', {in2: 'silhouette', operator: 'in'}),
            svgElement('feComposite', {in2: 'outer', operator: 'arithmetic', k2: 1, k3: 1, result: 'glowMask'}),
            svgElement('feFlood', {'flood-color': match ? '#ffdf83' : '#ffedb9'}),
            svgElement('feComposite', {in2: 'glowMask', operator: 'in'})
        );
        const light = svgElement('g', {filter: 'url(#' + glowFilterId + ')'});
        const drawing = svgElement('svg', {viewBox: contours.getAttribute('viewBox'), preserveAspectRatio: 'none', focusable: 'false'});
        light.append(drawing);
        glowLayer.append(filter, light);
        contours.before(glowLayer);
        const particleCount = Math.min(36, Math.floor(144 / regions.length));
        for (const region of regions) {
            region.path.dataset.feedback = state;
            region.glowPath = contourPath(region, 'll-busy-glow-shape');
            drawing.append(region.glowPath);
            if (match) confetti(region, particleCount);
        }
        activeTargetTimer = window.setTimeout(clearHighlight, glowDuration);
    }

    function showMicState(info = {}) {
        const {state, label} = info;
        const metering = state === 'recording' || state === 'paused';
        const starting = state === 'starting';
        const download = state === 'download';
        const enabled = metering || starting;
        indicator.hidden = !state || state === 'unavailable';
        indicator.dataset.microphone = state;
        indicator.setAttribute('aria-pressed', String(enabled));
        indicator.setAttribute('aria-label', label || (download ? text.downloadWithoutSize : enabled ? text.muteMic : text.enableMic));
        micOn.hidden = !enabled;
        micOff.hidden = enabled || download;
        micDownload.hidden = !download;
        micSpinner.hidden = !starting;
        meter.hidden = !metering;
        if (state !== 'recording') showMicLevel(0);
    }

    function showMicLevel(level) {
        const amplitude = Number.isFinite(level) ? Math.max(0, Math.min(1, level)) : 0;
        bars.forEach((bar, index) => {
            bar.style.setProperty('--ll-busy-mic-level', (.18 + amplitude * .82 * meterPattern[index]).toFixed(3));
        });
    }

    function setBox(control, box) {
        const [left, top, width, height] = box;
        Object.assign(control.style, {
            left: left + '%', top: top + '%', width: width + '%', height: height + '%',
        });
    }

    function boxOutline(box) {
        const [left, top, width, height] = box.map(value => value / 100);
        return [[left, top], [left + width, top], [left + width, top + height], [left, top + height]];
    }

    function outlineBounds(outline) {
        const x = outline.map(point => point[0]);
        const y = outline.map(point => point[1]);
        const left = Math.min(...x);
        const top = Math.min(...y);
        return [left, top, Math.max(...x) - left, Math.max(...y) - top].map(value => value * 100);
    }

    function ringArea(ring) {
        if (ring.length < 3) return 0;
        let area = 0;
        let previous = ring[ring.length - 1];
        for (const point of ring) {
            area += previous[0] * point[1] - point[0] * previous[1];
            previous = point;
        }
        return Math.abs(area) / 2;
    }

    function insideOutline([x, y], outline) {
        let inside = false;
        let [previousX, previousY] = outline[outline.length - 1];
        for (const [nextX, nextY] of outline) {
            if ((nextY > y) !== (previousY > y)
                && x < nextX + (previousX - nextX) * (y - nextY) / (previousY - nextY)) {
                inside = !inside;
            }
            [previousX, previousY] = [nextX, nextY];
        }
        return inside;
    }

    function nearestEdge([x, y], outline, width, height) {
        let shortest = Infinity;
        let closest;
        let [previousX, previousY] = outline[outline.length - 1];
        for (const [nextX, nextY] of outline) {
            const dx = (nextX - previousX) * width;
            const dy = (nextY - previousY) * height;
            const offsetX = (x - previousX) * width;
            const offsetY = (y - previousY) * height;
            const projection = (offsetX * dx + offsetY * dy) / (dx * dx + dy * dy || 1);
            const along = Math.max(0, Math.min(1, projection));
            const distance = (offsetX - along * dx) ** 2 + (offsetY - along * dy) ** 2;
            if (distance < shortest) {
                shortest = distance;
                closest = [previousX + along * (nextX - previousX), previousY + along * (nextY - previousY)];
            }
            [previousX, previousY] = [nextX, nextY];
        }
        return {point: closest, distance: Math.sqrt(shortest)};
    }

    function pointerInPicture(event) {
        // The portrait fallback rotates the picture by 90 degrees. Use CSS pixels
        // from the displayed image so the same finger tolerance works at every crop.
        const rect = plane.getBoundingClientRect();
        const rotated = getComputedStyle(world).transform !== 'none';
        const width = rotated ? rect.height : rect.width;
        const height = rotated ? rect.width : rect.height;
        const point = rotated
            ? [(event.clientY - rect.top) / width, (rect.right - event.clientX) / height]
            : [(event.clientX - rect.left) / width, (event.clientY - rect.top) / height];
        if (!point.every(value => value >= 0 && value <= 1)) return undefined;
        const touch = event.pointerType === 'touch' || touchScreen.matches;
        return {point, width, height, radius: touch ? 22 : 12};
    }

    function insideRegion(point, region) {
        return insideOutline(point, region.outline) && !region.holes.some(hole => insideOutline(point, hole));
    }

    function isExitPoint(point) {
        return !!exitButton && exitRegions.some(region => insideRegion(point, region));
    }

    function narrowAtEdge(region, edge, {point, width, height, radius}) {
        // Area divided by length catches small objects and thin diagonal shapes,
        // even at their ends. A broad object may still have a slender handle.
        const length = Math.max(region.box[2] * width, region.box[3] * height) / 100;
        if (region.area * width * height <= length * radius * 2) return true;
        if (!edge.distance) return false;
        const probe = pixels => edge.point.map((value, index) =>
            value + (value - point[index]) * pixels / edge.distance);
        return insideRegion(probe(1), region) && !insideRegion(probe(radius * 2), region);
    }

    function nearbyForeground(pointer, exact) {
        if (!pointer) return undefined;
        const {point, width, height, radius} = pointer;
        let nearest = radius;
        let best;
        for (const regions of targetRegions.values()) {
            for (const region of regions) {
                if (region.voiceOnly || region.path.hasAttribute('hidden') || region.id === exact?.id) continue;
                // Preserve a direct hit on a neighboring object. Only a much larger
                // surface under this silhouette (such as the table) can give way.
                if (exact && region.area * 4 >= exact.area) continue;
                const [left, top, w, h] = region.box;
                if (Math.max(left / 100 - point[0], point[0] - (left + w) / 100) * width > nearest
                    || Math.max(top / 100 - point[1], point[1] - (top + h) / 100) * height > nearest) continue;
                const edge = nearestEdge(point, region.outline, width, height);
                if (edge.distance > nearest || isExitPoint(edge.point)
                    || region.holes.some(hole => insideOutline(point, hole))) continue;
                if (exact && !insideRegion(edge.point, exact)) {
                    // A tabletop silhouette can have the objects on it precisely cut out.
                    const sitsOnSurface = exact.target.acceptedAnswerRegions?.some(([wordId, childIndex, surfaceIndex]) =>
                        wordId === region.id && childIndex === region.index && surfaceIndex === exact.index);
                    if (!sitsOnSurface) continue;
                }
                if (!narrowAtEdge(region, edge, pointer)) continue;
                best = region;
                nearest = edge.distance;
            }
        }
        return best;
    }

    function questionRegionAt(target, clickedRegion, pointer) {
        const regions = visibleRegions(target.id).filter(region => !region.voiceOnly);
        if (!regions.length) return undefined;
        if (clickedRegion) {
            const authored = target.acceptedAnswerRegions?.find(([wordId, index]) =>
                wordId === clickedRegion.id && index === clickedRegion.index);
            const authoredRegion = authored && targetRegions.get(target.id)[authored[2]];
            return regions.find(region => sameInstance(authoredRegion, region)) || regions.find(region =>
                clickedRegion.outerArea < region.outerArea &&
                clickedRegion.outline.every(point => insideOutline(point, region.outline)));
        }

        if (!pointer) return undefined;
        const {point, width, height, radius} = pointer;
        let bestDistance = radius;
        let best;
        for (const region of regions) {
            if (region.holes.some(hole => insideOutline(point, hole))) continue;
            const {distance} = nearestEdge(point, region.outline, width, height);
            if (distance <= bestDistance) {
                bestDistance = distance;
                best = region;
            }
        }
        return best;
    }

    function tapTarget(target, region, event) {
        if (!sceneReady) return;
        const fromPointer = event && (event.detail > 0 || event.pointerType);
        const pointer = fromPointer && pointerInPicture(event);
        // Treat the opening as navigation before resolving object or nearby taps.
        if (pointer && isExitPoint(pointer.point)) {
            advanceScene(event);
            return;
        }
        if (pointer && inactiveRegions.some(inactive => insideRegion(pointer.point, inactive))) return;
        if (region?.path.hasAttribute('hidden')) return;
        const nearby = nearbyForeground(pointer, region);
        if (nearby) {
            target = nearby.target;
            region = nearby;
        }
        selectedRegion = region;
        try {
            controller.selectTarget(target, fromPointer ? expected => {
                selectedRegion = questionRegionAt(expected, region, pointer);
                return !!selectedRegion;
            } : undefined);
        } finally {
            selectedRegion = undefined;
        }
    }

    frame.addEventListener('click', event => {
        if (event.target instanceof Element && !event.target.closest('.ll-busy-target, .ll-busy-control')) {
            tapTarget(undefined, undefined, event);
        }
    });

    function shapeGeometry(shape) {
        const outline = shape.outline || boxOutline(shape.box);
        const holes = shape.holes || [];
        const outerArea = ringArea(outline);
        return {outline, holes, outerArea, box: shape.box || outlineBounds(outline),
            area: outerArea - holes.reduce((total, hole) => total + ringArea(hole), 0)};
    }

    function contourPath({outline, holes}, className) {
        const pathRing = ring => 'M' + ring.map(point => point.map(value => value * CONTOUR_DRAW_SCALE).join(' ')).join(' L') + ' Z';
        return svgElement('path', {
            class: className,
            d: [outline, ...holes].map(pathRing).join(' '),
            'fill-rule': 'evenodd',
            'vector-effect': 'non-scaling-stroke',
        });
    }

    function contourButton(control, label, activate) {
        control.setAttribute('role', 'button');
        control.setAttribute('tabindex', '0');
        control.setAttribute('aria-label', label);
        control.addEventListener('click', activate);
        control.addEventListener('keydown', event => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            if (event.key === 'Enter' && !event.repeat) activate(event);
        });
        control.addEventListener('keyup', event => {
            if (event.key !== ' ') return;
            event.preventDefault();
            activate(event);
        });
    }

    function createRegion(target, shape, index) {
        const geometry = shapeGeometry(shape);
        const path = contourPath(geometry, 'll-busy-target ll-busy-object');
        const region = {...geometry, id: target.id, target, path, index, instance: shape.instance, voiceOnly: shape.voiceOnly === true};
        if (region.voiceOnly) {
            path.setAttribute('aria-hidden', 'true');
        } else {
            contourButton(path, target.label, event => tapTarget(target, region, event));
        }
        return region;
    }

    function visibleRegions(id) {
        return (targetRegions.get(id) || []).filter(region => !region.path.hasAttribute('hidden'));
    }

    function sameInstance(first, second) {
        return first === second || (first?.instance && first.instance === second.instance);
    }

    function getSceneBounds(focus) {
        const boxes = focus ? [focus]
            : [...targetRegions.values()].flatMap(regions => regions.map(region => region.box));
        if (exitButton) boxes.push(exit.box);
        const margin = focus ? FOCUS_MARGIN_PERCENT : 0;
        const left = Math.max(0, Math.min(...boxes.map(box => box[0])) - margin);
        const top = Math.max(0, Math.min(...boxes.map(box => box[1])) - margin);
        const right = Math.min(100, Math.max(...boxes.map(box => box[0] + box[2])) + margin);
        const bottom = Math.min(100, Math.max(...boxes.map(box => box[1] + box[3])) + margin);
        return [left, top, right - left, bottom - top];
    }

    function cropOffset(viewLength, pictureLength, axis, focus) {
        const span = viewLength / pictureLength * 100;
        const center = focus ? focus[axis] + focus[axis + 2] / 2 : 50;
        let start = center - span / 2;
        if (sceneBounds[axis + 2] <= span + 1e-7) {
            start = Math.min(sceneBounds[axis], Math.max(start, sceneBounds[axis] + sceneBounds[axis + 2] - span));
        } else if (exitButton) {
            // Fullscreen can require a tighter crop on this axis. Keep the passage
            // inside it, with as much of its surrounding frame as will fit.
            const exitStart = exit.box[axis];
            const spare = span - exit.box[axis + 2];
            if (spare < 0) {
                start = exitStart - spare / 2;
            } else {
                const margin = focus ? Math.min(FOCUS_MARGIN_PERCENT, spare / 2) : 0;
                start = Math.min(exitStart - margin, Math.max(start, exitStart - spare + margin));
            }
        }
        return -Math.max(0, Math.min(start, 100 - span)) / 100 * pictureLength;
    }

    function clipRing(ring, axis, edge, direction) {
        if (!ring.length) return ring;
        const clipped = [];
        let previous = ring[ring.length - 1];
        let previousInside = direction * (previous[axis] - edge) >= 0;
        for (const point of ring) {
            const inside = direction * (point[axis] - edge) >= 0;
            if (inside !== previousInside) {
                const fraction = (edge - previous[axis]) / (point[axis] - previous[axis]);
                const otherAxis = 1 - axis;
                const intersection = [];
                intersection[axis] = edge;
                intersection[otherAxis] = previous[otherAxis] + fraction * (point[otherAxis] - previous[otherAxis]);
                clipped.push(intersection);
            }
            if (inside) clipped.push(point);
            previous = point;
            previousInside = inside;
        }
        return clipped;
    }

    function clippedRingArea(ring, [left, top, right, bottom]) {
        const horizontal = clipRing(clipRing(ring, 0, left, 1), 0, right, -1);
        return ringArea(clipRing(clipRing(horizontal, 1, top, 1), 1, bottom, -1));
    }

    function visibleRegionArea(region, viewport) {
        const [left, top, width, height] = region.box.map(value => value / 100);
        const [viewLeft, viewTop, viewRight, viewBottom] = viewport;
        if (left + width <= viewLeft || top + height <= viewTop || left >= viewRight || top >= viewBottom) return 0;
        if (left >= viewLeft && top >= viewTop && left + width <= viewRight && top + height <= viewBottom) return region.area;
        const visibleArea = clippedRingArea(region.outline, viewport) - region.holes.reduce(
            (area, hole) => area + clippedRingArea(hole, viewport), 0);
        return Math.max(0, Math.min(region.area, visibleArea));
    }

    function updateVisibleTargets(scene, viewport) {
        const previousQuestions = questionTargets;
        questionTargets = [];
        visibleTargets = scene.targets.filter(target => {
            let hasVisibleRegion = false;
            let canTap = false;
            const focusableInstances = new Set();
            for (const region of targetRegions.get(target.id)) {
                const area = visibleRegionArea(region, viewport);
                const visible = area > 0 && area >= region.area * (MIN_VISIBLE_FRACTION - 1e-9);
                region.path.toggleAttribute('hidden', !visible);
                region.glowPath?.toggleAttribute('hidden', !visible);
                if (region.celebration) region.celebration.hidden = !visible;
                if (!region.voiceOnly) {
                    const focusable = visible && !focusableInstances.has(region.instance);
                    region.path.setAttribute('tabindex', focusable ? '0' : '-1');
                    if (focusable && region.instance) focusableInstances.add(region.instance);
                    canTap ||= visible;
                }
                hasVisibleRegion ||= visible;
            }
            if (canTap) questionTargets.push(target);
            return hasVisibleRegion;
        });
        let useFallbackExit = !exitButton;
        if (exitButton) {
            const area = exitRegions.reduce((total, region) => total + region.area, 0);
            const visible = exitRegions.reduce((total, region) => total + visibleRegionArea(region, viewport), 0);
            // A small visible part still owns its taps. Offer Next too if the opening is hard to spot.
            exitButton.toggleAttribute('hidden', visible <= 0);
            useFallbackExit = visible <= 0 || visible < area * MIN_VISIBLE_FRACTION;
        }
        fallbackNext.hidden = scenes.length < 2 || !useFallbackExit;
        if (sceneReady && (previousQuestions.length !== questionTargets.length
            || previousQuestions.some((target, index) => target !== questionTargets[index]))) {
            controller.targetsChanged?.();
        }
    }

    function layoutScene() {
        if (!dialog.open || !plane || !frame.clientWidth || !frame.clientHeight) return;
        const scene = currentScene();
        const width = frame.clientWidth;
        const height = frame.clientHeight;
        const cover = Math.max(width / scene.width, height / scene.height);
        const focus = scene.focusBox;
        // Keep some of the wider setting in view. An area limit lets a wider
        // screen reveal more scenery at its sides while preserving fullscreen cover.
        const scale = focus ? Math.max(cover, Math.min(
            width / (scene.width * sceneBounds[2] / 100),
            height / (scene.height * sceneBounds[3] / 100),
            Math.sqrt(width * height / (scene.width * scene.height * MIN_SCENE_AREA))
        )) : cover;
        const pictureWidth = scene.width * scale;
        const pictureHeight = scene.height * scale;
        const left = cropOffset(width, pictureWidth, 0, focus);
        const top = cropOffset(height, pictureHeight, 1, focus);
        Object.assign(plane.style, {
            width: pictureWidth + 'px', height: pictureHeight + 'px',
            left: left + 'px', top: top + 'px',
        });
        updateVisibleTargets(scene, [-left / pictureWidth, -top / pictureHeight,
            (width - left) / pictureWidth, (height - top) / pictureHeight]);
    }

    function setSceneChanging(changing) {
        sceneChanging = changing;
        frame.toggleAttribute('data-transitioning', changing);
        fallbackNext.disabled = changing;
        if (artwork) artwork.inert = changing;
    }

    async function animateScene(keyframes, timing) {
        const animation = artwork.animate(keyframes, timing);
        sceneAnimation = animation;
        try {
            await animation.finished;
        } catch (_) {
            return false;
        }
        return sceneAnimation === animation && dialog.open;
    }

    function zoomTowardExit() {
        const width = frame.clientWidth;
        const height = frame.clientHeight;
        const exitBox = exitButton && !exitButton.hasAttribute('hidden') ? exit.box : null;
        const [left, top, boxWidth, boxHeight] = exitBox || [];
        const x = exitBox ? plane.offsetLeft + plane.clientWidth * (left + boxWidth / 2) / 100 : width * .86;
        const y = exitBox ? plane.offsetTop + plane.clientHeight * (top + boxHeight / 2) / 100 : height * .75;
        const origin = x + 'px ' + y + 'px';
        const dx = (width / 2 - x) * .62;
        const dy = (height / 2 - y) * .62;
        return animateScene([
            {opacity: 1, transformOrigin: origin, transform: 'scale(1)'},
            {opacity: .94, offset: .61, transformOrigin: origin, transform: 'translate(' + dx + 'px, ' + dy + 'px) scale(1.26)'},
            {opacity: 0, transformOrigin: origin, transform: 'translate(' + dx * 1.3 + 'px, ' + dy * 1.3 + 'px) scale(1.38)'},
        ], {duration: 500, easing: 'ease-in-out', fill: 'forwards'});
    }

    async function advanceScene(event) {
        if (sceneChanging || !sceneReady || !controller.canNavigate()) return;
        const linked = scenes.findIndex(scene => scene.id === exit?.nextId);
        const index = linked >= 0 && linked !== sceneIndex ? linked : (sceneIndex + 1) % scenes.length;
        const keyboard = event instanceof KeyboardEvent || (event.detail === 0 && !event.pointerType);
        const fadeIn = !reducedMotion.matches && typeof artwork.animate === 'function';
        const finish = () => {
            showScene(index, fadeIn);
            if (keyboard) close.focus();
        };
        if (!fadeIn) {
            controller.playTransition();
            finish();
            return;
        }

        controller.cancel();
        clearHighlight();
        sceneReady = false;
        setSceneChanging(true);
        const incoming = new Image();
        incoming.src = scenes[index].imageUrl;
        controller.playTransition();
        if (await zoomTowardExit()) finish();
    }

    function showScene(index, fadeIn = false) {
        controller.cancel();
        clearHighlight();
        tapEffect?.remove();
        tapEffect = undefined;
        tapEffectUsed = false;
        sceneAnimation?.cancel();
        sceneAnimation = undefined;
        sceneReady = false;
        targetRegions.clear();
        visibleTargets = [];
        questionTargets = [];
        sceneIndex = index;
        const scene = currentScene();
        frame.dataset.sceneId = scene.id;
        exit = scene.exit;
        exitRegions = exit ? (exit.regions?.length ? exit.regions : [{box: exit.box}]).map(shapeGeometry) : [];
        inactiveRegions = (scene.inactiveRegions || []).map(shapeGeometry);
        exitButton = undefined;
        fallbackNext.hidden = true;

        artwork = element('div', 'll-busy-artwork');
        setSceneChanging(fadeIn);
        plane = element('div', 'll-busy-plane');
        const picture = element('img', 'll-busy-image');
        picture.alt = scene.title;
        picture.width = scene.width;
        picture.height = scene.height;
        picture.decoding = 'async';
        const overlay = element('div', 'll-busy-hotspots');
        overlay.hidden = true;
        const loading = loadingIndicator();
        plane.append(picture, overlay);
        artwork.append(plane);
        frame.replaceChildren(artwork, loading);

        const contours = svgElement('svg', {class: 'll-busy-contours',
            viewBox: `0 0 ${CONTOUR_DRAW_SCALE} ${CONTOUR_DRAW_SCALE}`, preserveAspectRatio: 'none'});
        const layers = [];
        for (const target of scene.targets) {
            const shapes = target.regions?.length ? target.regions : [{box: target.box}];
            const regions = shapes.map((shape, index) => createRegion(target, shape, index));
            targetRegions.set(target.id, regions);
            const area = regions.reduce((total, region) => total + region.area, 0);
            layers.push({area, regions});
        }
        // Draw the room and furniture first so their outlines cannot catch a tap on a small object in front.
        for (const {regions} of layers.sort((left, right) => right.area - left.area)) {
            contours.append(...regions.map(region => region.path));
        }
        overlay.append(contours);
        // The visible opening owns taps even where an object's contour extends behind it.
        if (exit && scenes.length > 1) {
            if (exit.regions?.length) {
                exitButton = svgElement('g', {class: 'll-busy-target ll-busy-exit'});
                contourButton(exitButton, exit.label || text.next, advanceScene);
                exitButton.append(...exitRegions.map(region => contourPath(region, 'll-busy-exit-region')));
                contours.append(exitButton);
            } else {
                exitButton = button(exit.label || text.next, 'll-busy-target ll-busy-exit', advanceScene);
                setBox(exitButton, exit.box);
                overlay.append(exitButton);
            }
        }
        sceneBounds = getSceneBounds(scene.focusBox);

        const generation = ++renderGeneration;
        picture.addEventListener('load', async () => {
            if (generation !== renderGeneration) return;
            loading.hidden = true;
            if (fadeIn && !reducedMotion.matches) {
                const finished = await animateScene([
                    {opacity: 0, transform: 'scale(1.035)'},
                    {opacity: 1, transform: 'scale(1)'},
                ], {duration: 360, easing: 'ease-out'});
                if (!finished || generation !== renderGeneration) return;
            }
            sceneAnimation = undefined;
            setSceneChanging(false);
            overlay.hidden = false;
            sceneReady = true;
            status.textContent = text.listen;
            controller.sceneChanged();
        });
        picture.addEventListener('error', () => {
            if (generation !== renderGeneration) return;
            setSceneChanging(false);
            showLoadError(loading, text.imageFailed, () => showScene(sceneIndex));
        });
        status.textContent = text.loading;
        picture.src = scene.imageUrl;
        layoutScene();
    }

    function loadingIndicator() {
        const loading = element('div', 'll-busy-picture-status');
        const spinner = element('span', 'll-busy-spinner');
        spinner.setAttribute('aria-hidden', 'true');
        loading.append(spinner);
        return loading;
    }

    function showLoadError(loading, message, retryLoad) {
        status.textContent = message;
        const retry = button(text.tryAgain, 'll-busy-control', retryLoad);
        addIcon(retry, '<path d="M3 10a9 9 0 1 1 2 7m-2-7V4m0 6h6"/>');
        loading.replaceChildren(retry);
    }

    async function fetchScenes(signal) {
        const {url, wordsetId, locale} = config.request;
        for (let attempt = 0; attempt < 2; attempt++) {
            const response = await fetch(url, {
                method: 'POST', credentials: 'same-origin', signal,
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                body: new URLSearchParams({action: 'll_busy_pictures_load', wordset_id: wordsetId,
                    nonce: config.request.nonce, scope: config.rotationKey, locale}),
            });
            const payload = await response.json();
            if (response.ok && payload.success && payload.data?.scenes?.length) return payload.data;
            if (signal.aborted) throw new Error();
            if (response.status === 404 && payload.data?.code === 'game_unavailable') return null;
            if (response.status === 409 && payload.data?.code === 'profile_changed') window.location.reload();
            if (response.status !== 403 || payload.data?.code !== 'invalid_nonce' || !payload.data.nonce) break;
            config.request.nonce = payload.data.nonce;
        }
        throw new Error();
    }

    function updateCardStatus(label) {
        for (const launcher of launchers) {
            const status = launcher.closest('[data-ll-busy-pictures-card]')?.querySelector('[data-ll-busy-pictures-status]');
            if (status) {
                status.textContent = label;
                status.hidden = false;
            }
        }
    }

    async function startGame() {
        const today = new Date().toDateString();
        if (config.request && today !== loadedDate) scenes = undefined;
        if (!scenes?.length) {
            // Prime the existing audio elements in the user gesture, before fullscreen or a network wait consumes it.
            controller.primePlayback();
            const request = new AbortController();
            launchRequest = request;
            const timeout = setTimeout(() => request.abort(), 30000);
            const loading = loadingIndicator();
            frame.replaceChildren(loading);
            status.textContent = text.loading;
            try {
                const loaded = await fetchScenes(request.signal);
                if (launchRequest !== request) return;
                if (!loaded) {
                    status.textContent = text.unavailable;
                    const message = element('span', '', preReader ? '' : text.unavailable);
                    if (preReader) addIcon(message, '<path d="M12 3 2 21h20L12 3Zm0 6v5m0 3v1"/>');
                    loading.replaceChildren(message);
                    updateCardStatus(text.unavailable);
                    for (const launcher of launchers) launcher.disabled = true;
                    return;
                }
                // Keep the page's launch credentials and labels. A refreshed roster can withdraw recordings.
                config = {...loaded, request: config.request, text};
                window.llToolsBusyPictures = config;
                scenes = config.scenes;
                loadedDate = today;
                if (loaded.sceneCountLabel) updateCardStatus(loaded.sceneCountLabel);
            } catch (_) {
                if (launchRequest === request) showLoadError(loading, text.audioFailed, startGame);
                return;
            } finally {
                clearTimeout(timeout);
                if (launchRequest === request) launchRequest = undefined;
            }
        }
        showScene(pickScene());
        controller.open(config);
    }

    async function lockLandscape() {
        const orientation = screen.orientation;
        if (!touchScreen.matches || document.fullscreenElement !== shell || !orientation?.lock) return;
        let lock;
        try {
            lock = orientation.lock('landscape');
            landscapeLock = lock;
            await lock;
        } catch (_) {
            if (landscapeLock === lock) landscapeLock = undefined;
        }
    }

    function releaseLandscape() {
        if (!landscapeLock) return;
        landscapeLock = undefined;
        try {
            screen.orientation?.unlock?.();
        } catch (_) { /* The browser can release the lock as fullscreen exits. */ }
    }

    async function exitGameFullscreen() {
        if (document.fullscreenElement !== shell) return;
        try {
            await document.exitFullscreen();
        } catch (_) { /* Fullscreen may already be exiting. */ }
    }

    async function enterGameFullscreen() {
        if (fullscreenPending || document.fullscreenElement || !shell.requestFullscreen) return;
        fullscreenPending = true;
        try {
            await shell.requestFullscreen({navigationUI: 'hide'});
            if (dialog.open) lockLandscape();
            else await exitGameFullscreen();
        } catch (_) { /* The in-page landscape layout still works. */ }
        finally { fullscreenPending = false; }
    }

    async function releaseWakeLock(lock) {
        if (!lock || lock.released) return;
        try {
            await lock.release();
        } catch (_) { /* The browser may have already released it. */ }
    }

    function clearWakeLock() {
        const lock = screenWakeLock;
        screenWakeLock = undefined;
        screenWakeLockRequest = undefined;
        releaseWakeLock(lock);
    }

    async function keepScreenAwake() {
        const wakeLock = navigator.wakeLock;
        if (!dialog.open || document.hidden || typeof wakeLock?.request !== 'function' ||
            screenWakeLockRequest || (screenWakeLock && !screenWakeLock.released)) return;

        const request = {};
        screenWakeLockRequest = request;
        try {
            const lock = await wakeLock.request('screen');
            if (screenWakeLockRequest === request && dialog.open && !document.hidden) {
                screenWakeLock = lock;
            } else {
                await releaseWakeLock(lock);
            }
        } catch (_) {
            // Wake locks are optional and can be denied by the browser or device.
        } finally {
            if (screenWakeLockRequest === request) screenWakeLockRequest = undefined;
        }
    }

    function closeGame() {
        launchRequest?.abort();
        launchRequest = undefined;
        clearWakeLock();
        renderGeneration += 1;
        sceneReady = false;
        clearHighlight();
        tapEffect?.remove();
        tapEffect = undefined;
        sceneAnimation?.cancel();
        sceneAnimation = undefined;
        setSceneChanging(false);
        controller.close();
        if (dialog.open) dialog.close();
        frame.replaceChildren();
        targetRegions.clear();
        visibleTargets = [];
        questionTargets = [];
        exitRegions = [];
        artwork = undefined;
        plane = undefined;
        exitButton = undefined;
        releaseLandscape();
        const launcher = openedBy;
        openedBy = undefined;
        const restoreFocus = () => {
            if (!dialog.open) launcher?.focus();
        };
        if (document.fullscreenElement === shell) exitGameFullscreen().then(restoreFocus);
        else restoreFocus();
    }

    document.addEventListener('fullscreenchange', () => {
        if (document.fullscreenElement !== shell) releaseLandscape();
        layoutScene();
    });
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (!preReader || !event.cancelable) closeGame();
    });
    dialog.addEventListener('pointerdown', event => {
        dialog.setAttribute('data-pointer-input', '');
        if (!sceneChanging && event.target instanceof Element && !event.target.closest('.ll-busy-control')) controller.activity();
    });
    dialog.addEventListener('keydown', event => {
        if (['Tab', 'Enter', ' '].includes(event.key)) dialog.removeAttribute('data-pointer-input');
    }, true);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) loadedDate = undefined;
        if (!dialog.open) return;
        if (document.hidden) {
            clearWakeLock();
            controller.cancel();
            clearHighlight();
            tapEffect?.remove();
        } else {
            keepScreenAwake();
            if (sceneReady) controller.resume();
        }
    });
    window.addEventListener('pagehide', () => {
        loadedDate = undefined;
        if (dialog.open) closeGame();
    });
    if (typeof ResizeObserver === 'function') new ResizeObserver(layoutScene).observe(frame);
    window.addEventListener('resize', layoutScene);

    for (const launcher of launchers) {
        launcher.addEventListener('click', () => {
            if (dialog.open) return;
            openedBy = launcher;
            dialog.showModal();
            startGame();
            enterGameFullscreen();
            keepScreenAwake();
        });
    }
})();
