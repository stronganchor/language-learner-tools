(() => {
    'use strict';

    const crowDuration = 2850;
    const lifts = [[0, 0], [.04, 0], [.09, .6], [.14, .18], [.19, .75], [.23, .34],
        [.32, 1], [.55, .8], [.74, 1], [.93, 0], [1, 0]];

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

    function neckColumns(picture, region, neckOutline) {
        const {naturalWidth: width, naturalHeight: height} = picture;
        const [x, y, w, h] = region.box;
        const left = (x + w * .48) * width / 100;
        const right = (x + w) * width / 100;
        const anchor = (y + h * .59) * height / 100;
        const maxLift = h * height / 100 * .045;
        const outlines = neckOutline ? [neckOutline] : [region.outline, ...region.holes];
        const rings = outlines.map(ring => ring.map(([u, v]) => [u * width, v * height]));
        const columns = [];
        for (let col = Math.ceil(left); col < Math.floor(right); col++) {
            const [top, bottom] = verticalCrossings(rings, col + .5);
            const length = Math.min(anchor, bottom) - top;
            if (!(length > 1)) continue;
            const taper = Math.min(1, (col - left) / ((right - left) * .22));
            columns.push({col, top, length, lift: Math.min(maxLift, length * .19) * taper});
        }
        return columns;
    }

    function animateNeck(canvas, picture, region, neckOutline, effect) {
        const columns = neckColumns(picture, region, neckOutline);
        const context = canvas.getContext('2d');
        if (!context || !columns.length) return;

        const left = columns[0].col;
        const top = Math.max(0, Math.floor(Math.min(...columns.map(column => column.top - column.lift))));
        canvas.width = columns[columns.length - 1].col - left + 1;
        canvas.height = Math.ceil(Math.max(...columns.map(column => column.top + column.length))) - top;
        Object.assign(canvas.style, {
            left: left / picture.naturalWidth * 100 + '%',
            top: top / picture.naturalHeight * 100 + '%',
            width: canvas.width / picture.naturalWidth * 100 + '%',
            height: canvas.height / picture.naturalHeight * 100 + '%',
        });

        const start = performance.now();
        function render(now) {
            if (!effect.isConnected) return;
            const progress = Math.max(0, (now - start) / crowDuration);
            if (progress >= 1) {
                effect.remove();
                return;
            }
            const next = lifts.findIndex(([until]) => until > progress);
            const [beforeTime, beforeLift] = lifts[next - 1];
            const [afterTime, afterLift] = lifts[next];
            const fraction = (progress - beforeTime) / (afterTime - beforeTime);
            const ease = (1 - Math.cos(Math.PI * fraction)) / 2;
            const strength = beforeLift + (afterLift - beforeLift) * ease;
            context.clearRect(0, 0, canvas.width, canvas.height);
            // Extend the filled neck upward from its original base. Each slice
            // covers its original pixels, leaving the painted scene beneath it still.
            for (const column of columns) {
                const rise = column.lift * strength;
                context.drawImage(picture, column.col, column.top, 1, column.length,
                    column.col - left, column.top - top - rise, 1, column.length + rise);
            }
            requestAnimationFrame(render);
        }
        requestAnimationFrame(render);
    }

    function crow(plane, region, neckOutline) {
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
        if (picture?.naturalWidth) animateNeck(effect.firstElementChild, picture, region, neckOutline, effect);
        return effect;
    }

    window.LLToolsBusyPicturesEffects = {crow};
})();
