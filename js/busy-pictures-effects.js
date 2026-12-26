(() => {
    'use strict';

    const crowDuration = 2850;
    const crowLifts = [[0, 0], [.04, 0], [.09, .6], [.14, .18], [.19, .75], [.23, .34],
        [.32, 1], [.55, .8], [.74, 1], [.93, 0], [1, 0]];
    const rabbitLifts = [
        [[0, 0], [.08, 0], [.23, 1], [.42, .12], [.58, .72], [.8, 0], [1, 0]],
        [[0, 0], [.18, 0], [.35, .87], [.51, .16], [.64, 1], [.89, 0], [1, 0]],
    ];

    function verticalCrossings(rings, x) {
        const crossings = [];
        for (const ring of rings) {
            for (let i = 0; i < ring.length; i++) {
                const [ax, ay] = ring[i];
                const [bx, by] = ring[(i + 1) % ring.length];
                if ((ax > x) !== (bx > x)) {
                    crossings.push(ay + (by - ay) * (x - ax) / (bx - ax));
                }
            }
        }
        crossings.sort((a, b) => a - b);
        return crossings;
    }

    function imageRing(picture, ring) {
        return ring.map(([x, y]) => [x * picture.naturalWidth, y * picture.naturalHeight]);
    }

    function liftedColumns(rings, {left, right, anchor, maxLift, stretchLimit, taperWidth = 0}) {
        const columns = [];
        for (let col = Math.ceil(left); col < Math.floor(right); col++) {
            const [top, bottom] = verticalCrossings(rings, col + .5);
            const length = Math.min(anchor, bottom) - top;
            if (!(length > 1)) continue;
            const taper = taperWidth ? Math.min(1, (col - left) / taperWidth) : 1;
            columns.push({col, top, length, lift: Math.min(maxLift, length * stretchLimit) * taper});
        }
        return columns;
    }

    function neckColumns(picture, region, neckOutline) {
        const {naturalWidth: width, naturalHeight: height} = picture;
        const [x, y, w, h] = region.box;
        const outlines = neckOutline ? [neckOutline] : [region.outline, ...region.holes];
        const rings = outlines.map(ring => imageRing(picture, ring));
        // Only a dedicated neck outline is precise enough for a full head lift.
        const left = neckOutline ? Math.min(...rings[0].map(([u]) => u)) : (x + w * .48) * width / 100;
        const right = neckOutline ? Math.max(...rings[0].map(([u]) => u)) : (x + w) * width / 100;
        const anchor = neckOutline ? Math.max(...rings[0].map(([, v]) => v)) : (y + h * .59) * height / 100;
        const maxLift = h * height / 100 * (neckOutline ? .16 : .045);
        const stretchLimit = neckOutline ? .45 : .19;
        return liftedColumns(rings, {left, right, anchor, maxLift, stretchLimit, taperWidth: (right - left) * .22});
    }

    function liftAt(poses, progress) {
        const next = poses.findIndex(([until]) => until > progress);
        const [beforeTime, beforeLift] = poses[next - 1];
        const [afterTime, afterLift] = poses[next];
        const fraction = (progress - beforeTime) / (afterTime - beforeTime);
        const ease = (1 - Math.cos(Math.PI * fraction)) / 2;
        return beforeLift + (afterLift - beforeLift) * ease;
    }

    function animateLift(canvas, picture, effect, duration, parts) {
        const bounds = parts.flatMap(({columns, sideways}) => columns.map(({col, top, length, lift}) =>
            sideways ? [top - lift, col, top + length, col + 1] : [col, top - lift, col + 1, top + length]));
        const context = canvas.getContext('2d');
        if (!context || !bounds.length) return false;

        const left = Math.max(0, Math.floor(Math.min(...bounds.map(box => box[0]))));
        const top = Math.max(0, Math.floor(Math.min(...bounds.map(box => box[1]))));
        canvas.width = Math.ceil(Math.max(...bounds.map(box => box[2]))) - left;
        canvas.height = Math.ceil(Math.max(...bounds.map(box => box[3]))) - top;
        Object.assign(canvas.style, {
            left: left / picture.naturalWidth * 100 + '%',
            top: top / picture.naturalHeight * 100 + '%',
            width: canvas.width / picture.naturalWidth * 100 + '%',
            height: canvas.height / picture.naturalHeight * 100 + '%',
        });

        const start = performance.now();
        function render(now) {
            if (!effect.isConnected) return;
            const progress = Math.max(0, (now - start) / duration);
            if (progress >= 1) {
                effect.remove();
                return;
            }
            context.clearRect(0, 0, canvas.width, canvas.height);
            // Extend each part away from its original base. Each slice
            // covers its original pixels, leaving the painted scene beneath it still.
            for (const part of parts) {
                const strength = liftAt(part.poses, progress);
                if (!strength) continue;
                for (const {col, top: start, length, lift} of part.columns) {
                    const extension = lift * strength;
                    if (part.sideways) {
                        context.drawImage(picture, start, col, length, 1,
                            start - left - extension, col - top, length + extension, 1);
                    } else {
                        context.drawImage(picture, col, start, 1, length,
                            col - left, start - top - extension, 1, length + extension);
                    }
                }
            }
            requestAnimationFrame(render);
        }
        requestAnimationFrame(render);
        return true;
    }

    function crow(plane, region, {neckOutline}) {
        const picture = plane.querySelector('.ll-busy-image');
        const [x, y, width, height] = region.box;
        const effect = document.createElement('div');
        effect.className = 'll-busy-rooster';
        effect.setAttribute('aria-hidden', 'true');
        effect.innerHTML = '<canvas class="ll-busy-rooster-neck"></canvas>'
            + '<svg class="ll-busy-rooster-call" viewBox="0 0 44 34">'
            + '<path d="M7 13 14 4M14 20l15-9M19 28l19-2"/></svg>';

        const call = effect.lastElementChild;
        Object.assign(call.style, {
            left: (x + width * .89) + '%', top: (y - height * .23) + '%',
            width: width * .74 + '%', height: height * .57 + '%',
        });
        call.addEventListener('animationend', () => effect.remove(), {once: true});
        plane.append(effect);
        if (picture?.naturalWidth) {
            const columns = neckColumns(picture, region, neckOutline);
            animateLift(effect.firstElementChild, picture, effect, crowDuration, [{columns, poses: crowLifts}]);
        }
        return effect;
    }

    function rabbitEars(plane, _region, {earOutlines}) {
        const picture = plane.querySelector('.ll-busy-image');
        if (!picture?.naturalWidth || earOutlines?.length !== 2) return;
        const parts = earOutlines.map((outline, index) => {
            const sideways = index === 0;
            // The slanted ear flicks left to keep the space above it clear.
            const pixels = imageRing(picture, outline);
            const ring = sideways ? pixels.map(([x, y]) => [y, x]) : pixels;
            const left = Math.min(...ring.map(([x]) => x));
            const right = Math.max(...ring.map(([x]) => x));
            const anchor = Math.max(...ring.map(([, y]) => y));
            const top = Math.min(...ring.map(([, y]) => y));
            const maxLift = (anchor - top) * (sideways ? .32 : .46);
            const columns = liftedColumns([ring], {left, right, anchor, maxLift, stretchLimit: .7});
            return {columns, poses: rabbitLifts[index], sideways};
        });
        const effect = document.createElement('div');
        effect.className = 'll-busy-rabbit';
        effect.setAttribute('aria-hidden', 'true');
        const ears = document.createElement('canvas');
        ears.className = 'll-busy-rabbit-ears';
        effect.append(ears);
        if (!animateLift(ears, picture, effect, 1400, parts)) return;
        plane.append(effect);
        return effect;
    }

    function fishBubbles(plane, region) {
        const [x, y, width, height] = region.box;
        const effect = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        effect.classList.add('ll-busy-fish-bubbles');
        effect.setAttribute('aria-hidden', 'true');
        effect.setAttribute('viewBox', '0 0 96 90');
        effect.setAttribute('preserveAspectRatio', 'none');
        effect.innerHTML = '<ellipse class="ll-busy-fish-ripple" cx="27" cy="76" rx="24" ry="7"/>'
            + '<g><circle cx="25" cy="72" r="5"/><circle cx="23.5" cy="70.5" r="1"/></g>'
            + '<g><circle cx="26" cy="72" r="8"/><circle cx="23.5" cy="69" r="1.5"/></g>'
            + '<g><circle cx="26" cy="72" r="5"/><circle cx="24.5" cy="70.5" r="1"/></g>'
            + '<g><circle cx="26" cy="72" r="10"/><circle cx="23" cy="68" r="2"/></g>';
        Object.assign(effect.style, {
            left: (x + width * .76) + '%', top: (y - height * .9) + '%',
            width: width * .68 + '%', height: height * 1.6 + '%',
        });
        effect.lastElementChild.addEventListener('animationend', () => effect.remove(), {once: true});
        plane.append(effect);
        return effect;
    }

    window.LLToolsBusyPicturesEffects = {'rooster-crow': crow, 'fish-bubbles': fishBubbles, 'rabbit-ears': rabbitEars};
})();
