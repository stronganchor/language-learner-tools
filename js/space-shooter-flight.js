// Space Shooter artwork. The game owns its clock, hit boxes, images and audio.
// Draw in logical stage pixels, on the canvas already managed by wordset-games.js.
(function (root) {
    'use strict';

    const scenes = new WeakMap();
    const reduced = root.matchMedia?.('(prefers-reduced-motion: reduce)');
    const { abs, cos, floor, max, min, PI, sin, sqrt } = Math;
    const turn = PI * 2;
    const clamp = (n, low = 0, high = 1) => min(high, max(low, n));

    function randomSequence(seed) {
        // Artwork has no effect on the game's random word or lane selection.
        return () => ((seed = seed * 16807 % 2147483647) - 1) / 2147483646;
    }

    function surface(width, height) {
        const canvas = document.createElement('canvas');
        canvas.width = max(1, Math.round(width));
        canvas.height = max(1, Math.round(height));
        return canvas;
    }

    function circle(pen, x, y, r, fill) {
        pen.beginPath();
        pen.arc(x, y, r, 0, turn);
        pen.fillStyle = fill;
        pen.fill();
    }

    function glow(pen, x, y, r, color) {
        const grad = pen.createRadialGradient(x, y, 0, x, y, r);
        grad.addColorStop(0, color);
        grad.addColorStop(1, 'transparent');
        pen.fillStyle = grad;
        pen.fillRect(x - r, y - r, 2 * r, 2 * r);
    }

    function line(pen, x, y, toX, toY, color, width) {
        pen.beginPath();
        pen.moveTo(x, y);
        pen.lineTo(toX, toY);
        pen.strokeStyle = color;
        pen.lineWidth = width;
        pen.stroke();
    }

    function polygon(pen, color, points) {
        pen.beginPath();
        pen.moveTo(points[0][0], points[0][1]);
        for (let i = 1; i < points.length; i++) pen.lineTo(points[i][0], points[i][1]);
        pen.closePath();
        pen.fillStyle = color;
        pen.fill();
    }

    function gradient(pen, y1, y2, stops) {
        const paint = pen.createLinearGradient(0, y1, 0, y2);
        stops.forEach(([y, color]) => paint.addColorStop(y, color));
        return paint;
    }

    // The distant clouds and planets are textured only on creation and resize.
    // Both texture grids have fixed upper bounds independent of screen density.
    let skyTexture, gasTexture;
    function nebula() {
        const size = 160, random = randomSequence(8733);
        const sky = surface(size, size);
        const pen = sky.getContext('2d');
        const field = Float32Array.from({ length: 128 * 128 }, random);
        const sample = (x, y) => field[(x & 127) + ((y & 127) << 7)];
        function noise(x, y) {
            const a = floor(x), b = floor(y), u = x - a, v = y - b;
            const s = u * u * (3 - 2 * u), t = v * v * (3 - 2 * v);
            return ((1 - s) * sample(a, b) + s * sample(a + 1, b)) * (1 - t)
                + ((1 - s) * sample(a, b + 1) + s * sample(a + 1, b + 1)) * t;
        }
        const pixels = pen.createImageData(size, size), data = pixels.data;
        for (let i = 0; i < data.length; i += 4) {
            const u = (i / 4 % size) / size, v = floor(i / 4 / size) / size;
            const x = 5.4 * u + noise(6 * v, u);
            const y = 5.8 * v + noise(u * 4, v * 3);
            const cloud = noise(x, y) * .5 + noise(3 * x, 3 * y) * .28
                + noise(7 * x, 7 * y) * .14 + noise(16 * x, 16 * y) * .08;
            const band = v + u * .54 - .738 + (cloud - .5) * .36;
            const mist = clamp((cloud - .19) * 1.4) * (.18 + .82 / (1 + 108 * band * band));
            const blues = clamp(1.4 - u * 2.2 + v * .2);
            data[i] = 6 + mist * (119 - blues * 95) + 10 * v;
            data[i + 1] = 12 + mist * (47 + blues * 68) + 7 * v;
            data[i + 2] = 37 + mist * (133 + blues * 24) + 23 * v;
            data[i + 3] = 255;
        }
        pen.putImageData(pixels, 0, 0);
        return sky;
    }

    function gasGiant() {
        const n = 214, tex = surface(n, n), pen = tex.getContext('2d');
        const pixels = pen.createImageData(n, n), data = pixels.data;
        for (let row = 0; row < n; row++) {
            const y = (row + .5) * 2 / n - 1;
            for (let col = 0; col < n; col++) {
                const x = (col + .5) * 2 / n - 1;
                const distance = x * x + y * y;
                if (distance >= 1) continue;
                const z = sqrt(1 - distance);
                const light = clamp(.48 - .78 * x - .62 * y - .25 * z);
                const rim = (1 - z) ** 4;
                const lat = y + .14 * z + .013 * sin(11 * x - 10 * y) * cos(10 * y);
                const ribbons = .42 * sin(19 * lat) + .24 * cos(47 * lat + x)
                    + .21 * sin(31 * lat) + .13 * sin(137 * lat + 1.4 * x);
                const shade = (.15 + .85 * light) * ribbons;
                const i = (row * n + col) * 4;
                data[i] = 40 + 213 * light + 31 * shade + 85 * rim;
                data[i + 1] = 25 + 145 * light ** 2 + 54 * shade + 81 * rim;
                data[i + 2] = 79 + 54 * light + 28 * shade + 96 * rim;
                data[i + 3] = min(255, (1 - distance) * n * 80);
            }
        }
        pen.putImageData(pixels, 0, 0);
        return tex;
    }

    function orbit(pen, x, y, radius) {
        pen.save();
        pen.translate(x, y);
        pen.rotate(-.36);
        glow(pen, 0, 0, radius * 1.56, '#de82a880');
        const rings = [
            [1.18, .06, '#f3aaba65'], [1.31, .15, '#ffd0b691'], [1.402, .017, '#fff0bf'],
            [1.48, .082, '#e0a1c686'], [1.6, .018, '#ffdaaeab'], [1.69, .036, '#fec2c051']
        ];
        function arcs(start) {
            for (const [size, width, color] of rings) {
                pen.beginPath();
                pen.ellipse(0, 0, radius * size, radius * size * .206, 0, start, start + PI);
                pen.strokeStyle = color;
                pen.lineWidth = max(.53, radius * width);
                pen.stroke();
            }
        }
        arcs(PI);
        if (!gasTexture) gasTexture = gasGiant();
        pen.drawImage(gasTexture, -radius, -radius, radius * 2, radius * 2);
        // The rings cast a narrow shadow across the clouds on the night side.
        pen.save();
        pen.beginPath();
        pen.arc(0, 0, radius, 0, turn);
        pen.clip();
        pen.beginPath();
        pen.ellipse(0, radius * .119, radius * 1.32, radius * .268, 0, 0, PI);
        pen.strokeStyle = '#1f0c464f';
        pen.lineWidth = radius * .087;
        pen.stroke();
        pen.restore();
        pen.beginPath();
        pen.arc(0, 0, radius * .99, PI * 1.06, PI * 1.64);
        pen.strokeStyle = '#ffe9bfcc';
        pen.lineWidth = max(.8, radius * .016);
        pen.stroke();
        arcs(0);
        pen.restore();
    }

    function backdrop(w, h, scale) {
        const canvas = surface(w * scale, h * scale);
        const pen = canvas.getContext('2d');
        pen.scale(canvas.width / w, canvas.height / h);
        if (!skyTexture) skyTexture = nebula();
        pen.drawImage(skyTexture, 0, 0, w, h);
        const random = randomSequence(312);
        const short = min(w, h);
        const starCount = min(880, 215 + Math.round(w * h / 1024));
        for (let i = 0; i < starCount; i++) {
            const x = random() * w, y = random() * h * .81;
            const bright = i % 31 === 0;
            const r = bright ? .78 + random() : .27 + random() ** 3 * .77;
            pen.globalAlpha = bright ? .96 : .15 + random() * .67;
            if (bright) {
                glow(pen, x, y, 9 * r, '#72c8ef77');
                line(pen, x, y - r * 3, x, y + r * 3, '#bfd8ffa3', .7);
                line(pen, x - r * 3, y, x + r * 3, y, '#fff1de88', .6);
            }
            circle(pen, x, y, r, i % 9 ? '#d3eeff' : '#ffddba');
        }
        pen.globalAlpha = 1;
        orbit(pen, w * .782, h * .153, short * .118);
        // A dusky satellite sits on the cold side of the frame.
        const moonX = .143 * w, moonY = .172 * h, moonR = .036 * short;
        const moon = pen.createRadialGradient(moonX + moonR * .46, moonY + moonR * .31, 0, moonX, moonY, moonR);
        moon.addColorStop(0, '#142350');
        moon.addColorStop(.61, '#2b3168');
        moon.addColorStop(.75, '#5669a5');
        moon.addColorStop(.88, '#83bddc');
        moon.addColorStop(1, '#beefff');
        glow(pen, moonX, moonY, moonR * 1.8, '#519bfa40');
        circle(pen, moonX, moonY, moonR, moon);
        circle(pen, moonX - moonR * .61, moonY - moonR * .15, moonR * .183, '#2a487643');
        circle(pen, moonX - moonR * .41, moonY + moonR * .16, moonR * .082, '#283b675d');
        circle(pen, moonX + moonR * .12, moonY - moonR * .69, moonR * .125, '#2a487643');

        // The curved night side of the home planet. The top rim remains a
        // gentle arc on tall phones and panoramic landscapes alike.
        const radius = w * w / (.92 * h) + h * .22;
        const cx = w * .486, horizon = h * .742, cy = horizon + radius;
        const band = short * .097;
        const atmosphere = pen.createRadialGradient(cx, cy, radius - band * .74, cx, cy, radius + band);
        atmosphere.addColorStop(0, '#063c71');
        atmosphere.addColorStop(.3, '#157cac');
        atmosphere.addColorStop(.408, '#77f7ff');
        atmosphere.addColorStop(.434, '#67e5ff');
        atmosphere.addColorStop(.48, '#238de3ac');
        atmosphere.addColorStop(.62, '#126cf04a');
        atmosphere.addColorStop(1, '#06499700');
        circle(pen, cx, cy, radius + band, atmosphere);
        circle(pen, cx, cy, radius - band * .05, gradient(pen, horizon, h, [
            [0, '#1a7da6'], [.12, '#124571'], [.36, '#101f48'], [.82, '#09132e'], [1, '#070d1b']
        ]));
        const surfaceAt = x => cy - sqrt(max(0, radius * radius - (x - cx) ** 2));
        for (let i = 0; i < 46; i++) {
            const x = random() * w, y = surfaceAt(x) + short * (.018 + .12 * random());
            pen.globalAlpha = .12 + .48 * random();
            for (let j = 0; j < 12; j++) {
                pen.fillStyle = j % 4 ? '#79c9e3' : '#ffdfa1';
                const dx = (random() - .5) * short * .14;
                pen.fillRect(x + dx, y + .2 * dx + 6 * random(), .7 + random() * 2.3, .55 + random() * .6);
            }
        }
        pen.globalAlpha = 1;
        const sunrise = .28 * w, crest = surfaceAt(sunrise);
        glow(pen, sunrise, crest, short * .185, '#81e3ffe0');
        glow(pen, sunrise, crest, short * .061, '#fffff5');
        pen.save();
        pen.translate(sunrise, crest);
        pen.rotate(-.2 * min(1, h / w));
        pen.scale(1, .026);
        glow(pen, 0, 0, short * .23, '#e9fffe');
        pen.restore();
        return canvas;
    }

    // Project every point from a single eye. A z of 1 is the cockpit
    // plane. The incoming formation, its hulls and our laser all use 1/z.
    function camera(run, state) {
        const { w, h, still } = state;
        const flight = run.prompt?.flight;
        const progress = flight?.progress || 0;
        const age = flight?.age || 0;
        // Rapid arrival out of hyperspace, followed by a slower coast. The
        // initial distance decays independently of the listening deadline.
        const coast = 1 + (.86 - .16 * clamp(1 - w / 600)) * (1 - progress);
        const z = still ? 1.06 : coast + 19 * Math.exp(-6 * age);
        const vx = w / 2 - (still ? 0 : (run.shipX - w / 2) * .054);
        const vy = min(h * .502, run.metrics.shotOriginY * .655);
        const unit = min(w, h);
        return { vx, vy, z, unit, w, h, progress, age };
    }

    // Each dock is a shallow box in the same formation. Its far face and
    // engine wake are projected separately, so its visible sides reverse
    // across the vanishing point. The picture plane stays square to the eye.
    function dock(cam, run, card) {
        const laneWidth = run.metrics.laneWidth;
        const dx = card.x - cam.w / 2;
        const across = abs(dx) / cam.w;
        const lift = min(cam.h * .217, cam.vy * .405);
        const dy = -lift * (1 - across * .92);
        const ratio = card.width / card.height;
        const width = min(laneWidth * .872, cam.h * .363 * ratio);
        return { dx, dy, width, height: width / ratio, z: cam.z };
    }

    function project(cam, box, z) {
        const q = 1 / z;
        return {
            x: cam.vx + box.dx * q, y: cam.vy + box.dy * q,
            width: box.width * q, height: box.height * q
        };
    }

    function transit(pen, state, cam) {
        const { vx, vy, unit, age } = cam;
        const t = state.t;
        const flash = state.still ? 0 : max(0, 1 - age / 1.1);
        const size = unit * (.074 + flash * .065);
        const color = cam.progress > .85 ? '#ffab56' : '#55ddff';
        pen.save();
        pen.translate(vx, vy);
        glow(pen, 0, 0, 3.35 * size, '#008df352');
        glow(pen, 0, 0, 1.62 * size, '#66f3ff6e');
        for (let i = 0; i < 3; i++) {
            const phase = (i / 3 + .31 * t) % 1;
            const r = size / (1 - phase * .84);
            pen.globalAlpha = (1 - phase) ** 2 * (.6 + .4 * flash);
            pen.strokeStyle = i === 0 ? '#9facff' : color;
            pen.lineWidth = .75 + phase * 1.2;
            pen.beginPath();
            pen.arc(0, 0, r, 0, turn);
            pen.stroke();
        }
        pen.globalAlpha = 1;
        circle(pen, 0, 0, size * .835, '#152553bb');
        glow(pen, 0, 0, size, '#4387ff97');
        for (let i = 0; i < 12; i++) {
            const angle = t * .34 + i * turn / 12;
            pen.beginPath();
            pen.arc(0, 0, size * .91, angle, angle + .36);
            pen.lineWidth = i % 3 ? 1.1 : 2.6;
            pen.strokeStyle = i % 3 ? '#98e4ff79' : color;
            pen.stroke();
        }
        pen.scale(1, .073);
        glow(pen, 0, 0, 3.3 * size, '#85e9ffcc');
        pen.restore();
    }

    function flyby(pen, state, cam) {
        const { vx, vy, w, h } = cam;
        for (let i = 0; i < 86; i++) {
            const phase = (i / 86 + state.t * (.135 + .024 * (i % 3))) % 1;
            const z = 1.13 - phase;
            const angle = i * 2.39996;
            const dx = w * .12 * cos(angle), dy = h * .12 * sin(angle);
            const x = vx + dx / z, y = vy + dy / z;
            if (x < 0 || x > w || y < 0 || y > h) continue;
            pen.globalAlpha = min(.78, phase * 1.04);
            const tailZ = z + (state.still ? .002 : .013 + .005 * (i % 4));
            line(pen, x, y, vx + dx / tailZ, vy + dy / tailZ, i % 6 ? '#9ce5ff' : '#ffdda2', .38 + phase);
        }
        pen.globalAlpha = 1;
    }

    function chassis(pen, cam, box, face, active) {
        const rear = project(cam, box, box.z + .24);
        const wake = project(cam, box, box.z + 1.4);
        const color = active ? '#5df8ff' : '#769dfc';
        for (const sign of [-1, 1]) {
            const point = (p, side, edge) => [p.x + side * p.width, p.y + edge * p.height];
            // Shadowed sidewalls and luminous thruster trails. All recede
            // toward the same optical center, never parallel to the screen.
            for (const edge of [-1, 1]) {
                const a = point(face, sign * .49, edge * .48);
                const b = point(rear, sign * .465, edge * .45);
                const tail = point(wake, sign * .36, edge * .31);
                const trail = pen.createLinearGradient(...a, ...tail);
                trail.addColorStop(0, active ? '#53ffffcf' : '#8ebfff8f');
                trail.addColorStop(1, '#4788ff00');
                polygon(pen, trail, [a, point(face, sign * .36, edge * .48), tail]);
                line(pen, ...a, ...b, color, 1.2);
            }
            polygon(pen, sign < 0 ? '#0f3864' : '#153d72', [
                point(face, sign * .48, -.46), point(rear, sign * .448, -.42),
                point(rear, sign * .448, .42), point(face, sign * .48, .46)
            ]);
            polygon(pen, sign < 0 ? '#82afd7' : '#152449', [
                point(face, -.455, sign * .48), point(rear, -.41, sign * .448),
                point(rear, .41, sign * .448), point(face, .455, sign * .48)
            ]);
            line(pen, ...point(rear, sign * .448, -.34), ...point(rear, sign * .448, .34), '#569dce', 1.1);
            line(pen, ...point(rear, sign * .29, .448), ...point(rear, sign * .10, .448), color, 2.4);
            if (face.width < 16) continue;
            // Recessed ion drives beneath the display. Their exhaust points
            // into the approach tunnel rather than straight down the board.
            const span = min(face.width, face.height);
            const y = face.y + face.height * .5 + span * .096;
            const x = face.x + sign * face.width * .332;
            const plume = point(wake, sign * .28, .55);
            const jet = pen.createLinearGradient(x, y, ...plume);
            jet.addColorStop(0, '#8affff');
            jet.addColorStop(.27, '#409bffba');
            jet.addColorStop(1, '#3149ff00');
            polygon(pen, jet, [[x - span * .063, y], [x + span * .063, y], plume]);
            polygon(pen, '#243d63', [
                [x - span * .15, y - span * .17], [x + span * .15, y - span * .17],
                [x + span * .084, y], [x - span * .084, y]
            ]);
            line(pen, x - span * .081, y, x + span * .081, y, '#9fffff', max(1, span * .026));
            glow(pen, x, y, span * .155, '#00caffcc');
        }
    }

    // A small perspective mesh in local coordinates (right, forward, up).
    // Roll changes depth as well as the silhouette. Pin the nose to the
    // projectile origin, even when crossing a lane at full bank.
    function shipPose(size, bank) {
        const sprite = surface(size, size), pen = sprite.getContext('2d');
        pen.setTransform(size / 112, 0, 0, size / 112, size / 2, size / 2);
        pen.lineJoin = 'round';
        const angle = bank * .37;
        const c = cos(angle), s = sin(angle);
        function project(x, y, z) {
            const height = z * c - x * s;
            const perspective = 410 / (410 + .66 * y - .75 * height);
            return [(x * c + z * s) * perspective, (.19 - .75 * y - .66 * height) * perspective];
        }
        function face(color, ...vertices) {
            const pts = vertices.map(v => project(...v));
            polygon(pen, color, pts);
            // Close the subpixel joins between adjoining plates.
            pen.strokeStyle = color;
            pen.lineWidth = .44;
            pen.stroke();
        }
        const shadow = '#162449', alloy = '#f4faff', navy = '#324e76';
        const white = '#e7f6ff', amber = '#ffb329', red = '#f85d2d';
        const nozzles = [];
        for (const side of [-1, 1]) {
            const tip = [side * 46, -8, 0], edge = [side * 46, -24, 0];
            const root = [side * 6, 29, 2], base = [side * 9, -18, -1];
            const ridge = [side * 39, -10, 2.7];
            // Swept wing, underwing spar, metallic leading edge, rescue stripes.
            face(shadow, root, tip, edge, [side * 26, -23, -3], base);
            face(side < 0 ? alloy : '#c4e0f2', root, tip, ridge, [side * 16, -9, 3], base);
            face(side < 0 ? '#9dbbd9' : '#7591b8', ridge, tip, edge, [side * 26, -17, 2], base, [side * 16, -9, 3]);
            face(navy, [side * 21, -5, 5], [side * 42, -14, 3], [side * 42, -17, 1], [side * 24, -12, 3]);
            face(red, [side * 27, 9, 3], [side * 38, -1, 3], [side * 37, -16, 2], [side * 27, -12, 3]);
            face(amber, [side * 30, 7, 4], [side * 37, 0, 4], [side * 36, -14, 3], [side * 30, -11, 3]);
            face('#ffe49c', [side * 30, 7, 4], [side * 37, 0, 4], [side * 37, -3, 4], [side * 30, 4, 4]);
            face('#95fff8', [side * 44, -10, 1], [side * 46, -8, 1], [side * 46, -15, 1], [side * 44, -17, 1]);

            const pt = (x, y, z) => [side * x, y, z];
            // Two turbojets with recessed intake, dorsal fin and nozzle bell.
            face(shadow, pt(9, 10, 0), pt(18, 18, 1), pt(24, 1, 2), pt(23, -28, 1), pt(17, -33, -1), pt(10, -30, 1));
            face('#405587', pt(10, 9, 1), pt(17, 18, 4), pt(24, 0, 3), pt(21, -21, 6), pt(10, -21, 6));
            face(side < 0 ? alloy : '#aac7e3', pt(11, 9, 7), pt(17, 18, 4), pt(20, 1, 7), pt(18, -13, 10), pt(11, -16, 7));
            face('#566c95', pt(17, 14, 6), pt(20, -17, 8), pt(15, -10, 9));
            face(amber, pt(10, -16, 7), pt(21, -16, 7), pt(21, -20, 6), pt(10, -20, 6));
            face(navy, pt(11, -23, 5), pt(21, -23, 5), pt(21, -30, 5), pt(11, -30, 5));
            face('#4ac8fc', pt(11, -29, 4), pt(21, -29, 4), pt(20, -32, 2), pt(12, -32, 2));
            face('#26467b', pt(19, -18, 9), pt(26, -21, 15), pt(29, -8, 24), pt(26, -8, 24));
            face(amber, pt(26, -8, 24), pt(29, -8, 24), pt(28, -13, 21), pt(25, -12, 20));
            nozzles.push(project(side * 16, -31, 2));
        }
        // Tapered titanium fuselage. Facets use a warm key and cool fill.
        const nose = [0, 69, 0], spine = [0, 7, 15], tail = [0, -24, 8];
        for (const side of [-1, 1]) {
            const shoulder = [side * 10, 12, 9], rear = [side * 9, -22, 6];
            face(side < 0 ? white : '#7e9fc9', nose, [side * 13, 1, 3], rear, tail);
            face(side < 0 ? alloy : '#bcd3ef', nose, shoulder, spine);
            face(side < 0 ? '#bed8f0' : '#8eaed2', spine, shoulder, rear, tail);
            face(side < 0 ? red : '#c7372c', [0, 65, 2], [side * 3.35, 46, 4], [0, 40, 6]);
            face('#294270', [0, 38, 8], [side * 8, 19, 11], [side * 6, 1, 12], [0, -4, 13]);
            face(side < 0 ? '#7eeeff' : '#228fcc', [0, 34, 9], [side * 6, 17, 14], [side * 4, 4, 14], [0, 2, 15]);
            face(side < 0 ? '#389ccb' : '#135886', [0, 17, 18], [side * 5.5, 14, 14], [side * 4, 4, 14], [0, 2, 15]);
            face(navy, [0, -6, 14], [side * 5, -13, 12], [side * 4, -22, 9], tail);
        }
        face('#f4ffff', [0, 33, 10], [-5, 16, 15], [-2, 20, 17]);
        return { sprite, nozzles };
    }

    function ship(pen, run, state, target) {
        const width = run.metrics.shipWidth;
        const key = Math.round(state.drift * 6);
        const poses = state.poses;
        // Quantized bank uses at most 13 tiny bitmaps per active run. No idle
        // allocation and no extra draw loop when the game is paused.
        if (!poses.has(key)) {
            poses.set(key, shipPose(clamp(Math.round(width * 2.4), 112, 264), key / 6));
        }
        const { sprite, nozzles } = poses.get(key);
        const x = run.shipX, y = run.metrics.shipY;
        pen.save();
        pen.translate(x, y);
        pen.scale(width / 100, width / 100);
        // Bank and yaw around the muzzle, so the first laser pixel stays
        // attached to the nose even as the fighter leaves the center lane.
        const room = min(x, state.w - x) / width - .5;
        const heading = Math.atan2(target.x - x, run.metrics.shotOriginY - target.y);
        const yaw = state.still ? 0 : clamp(heading, -.46, .46) * clamp(room * 3);
        pen.translate(0, -46.4);
        pen.rotate(yaw);
        pen.translate(0, 46.4);
        pen.save();
        pen.translate(0, 26);
        pen.scale(1, .32);
        glow(pen, 0, 0, 60, '#02081ddc');
        pen.restore();
        const t = state.t;
        for (const [dx, dy] of nozzles) {
            const pulse = 23 + 3 * sin(t * 32 + dx) + abs(state.drift) * 9;
            const jet = gradient(pen, dy, dy + pulse, [[0, '#d3ffff'], [.28, '#35ecff'], [1, '#0773f500']]);
            glow(pen, dx, dy + 6, 20, '#238ff0cb');
            polygon(pen, jet, [[dx - 5, dy - 1], [dx + 5, dy - 1], [dx + 4, dy + 6], [dx, dy + pulse], [dx - 4, dy + 6]]);
            polygon(pen, '#e5ffff', [[dx - 3, dy], [dx + 3, dy], [dx, dy + pulse * .61]]);
        }
        pen.drawImage(sprite, -56, -56, 112, 112);
        pen.restore();
    }

    function rounded(pen, x, y, w, h, r) {
        pen.beginPath();
        pen.moveTo(x + r, y);
        pen.arcTo(x + w, y, x + w, y + h, r);
        pen.arcTo(x + w, y + h, x, y + h, r);
        pen.arcTo(x, y + h, x, y, r);
        pen.arcTo(x, y, x + w, y, r);
        pen.closePath();
    }

    function pathTo(cam, formation, x) {
        const lock = formation.find(({ card }) => !card.exploding && abs(card.x - x) <= card.width / 2);
        if (!lock) return { x: cam.vx, y: cam.vy, z: 7 };
        // An aim offset in world space scales with the projected face.
        const { card, face } = lock;
        const offset = (x - card.x) / card.width;
        return { x: face.x + face.width * offset * .8, y: face.y, z: cam.z, lock };
    }

    function sight(pen, run, cam, formation) {
        const x = run.shipX, origin = run.metrics.shotOriginY;
        const target = pathTo(cam, formation, x);
        const aimed = !!target.lock;
        const warn = cam.progress > .85;
        const color = warn ? '#ffcc72' : '#8af6ff';
        pen.setLineDash(aimed ? [5, 6] : [2, 9]);
        line(pen, x, origin, target.x, target.y, aimed ? color + 'ad' : '#8dc1e173', aimed ? 1.45 : 1);
        pen.setLineDash([]);
        if (aimed) {
            const bottom = target.y + target.lock.face.height / 2;
            const u = clamp((bottom + 3 - target.y) / max(1, origin - target.y));
            target.lock.aim = target.x + (x - target.x) * u;
        }
        return target;
    }

    function frame(pen, card, aimX, image, drawPicture, now, reducedMotion) {
        const w = card.width, h = card.height;
        if (w < 1 || h < 1 || !(card.y + h / 2 > -10)) return;
        const aimed = aimX !== null;
        const radius = min(14, min(w, h) * .128);
        const left = -.5 * w, top = -.5 * h;
        const progress = card.exploding ? clamp(1 - (card.removeAt - now) / card.explosionDuration) : 0;
        const miss = card.explosionStyle === 'dramatic';
        pen.save();
        pen.translate(card.x, card.y);
        if (card.exploding) {
            pen.globalAlpha = 1 - progress;
            if (!reducedMotion) {
                const scale = 1 - progress * progress * .78;
                pen.scale(scale, scale);
                pen.rotate((miss ? -1 : 1) * progress * .21);
            }
        }
        const color = card.exploding ? (miss ? '#ff786d' : '#71ffc2') : (aimed ? '#70fcff' : '#8aaacb');
        // Keep the lit bevel outside the full photo. Pixel dimensions shrink
        // with distance while the playable width stays constant in lane space.
        const lip = clamp(w * .035, .45, 3.7);
        rounded(pen, left - lip, top - lip, w + 2 * lip, h + 2 * lip + 3, radius + lip);
        pen.fillStyle = '#10243c';
        pen.fill();
        rounded(pen, left - lip, top - lip, w + 2 * lip, h + 2 * lip, radius + lip);
        pen.fillStyle = gradient(pen, top - lip, -top + lip, [
            [0, '#e1f7ff'], [.22, color], [.74, aimed ? '#0b9eb7' : '#425784'], [1, color]
        ]);
        pen.fill();
        rounded(pen, left, top, w, h, radius);
        pen.fillStyle = '#fff';
        pen.fill();
        pen.save();
        pen.clip();
        if (!drawPicture(pen, image, left, top, w, h)) {
            pen.fillStyle = '#d6e9ef';
            pen.fillRect(left, top, w, h);
        }
        pen.restore();
        const foot = -top + lip, led = min(w * .132, 17);
        line(pen, -led, foot + 1, led, foot + 1, aimed ? '#94ffff' : '#6993bd', min(2.3, w * .05));
        if (aimed && w > 16) {
            // Four acquisition brackets and a sight mark. Keep strokes off
            // the picture even when all four lanes are packed on a phone.
            const d = lip + 1, len = min(radius + 4, w / 2);
            pen.lineWidth = 2.4;
            pen.strokeStyle = '#89ffff';
            for (const sign of [-1, 1]) {
                for (const dir of [-1, 1]) {
                    const x = (-left + d) * sign, y = (-top + d) * dir;
                    pen.beginPath();
                    pen.moveTo(x - sign * len, y);
                    pen.lineTo(x - sign * radius * .52, y);
                    pen.lineTo(x, y - dir * radius * .52);
                    pen.lineTo(x, y - dir * len);
                    pen.stroke();
                }
            }
            const mark = clamp(aimX - card.x, left + 5, -left - 5);
            polygon(pen, '#82faff', [[mark, foot + 4], [mark - 5, foot + 10], [mark + 5, foot + 10]]);
        }
        pen.restore();
    }

    function projectiles(pen, run, cam, formation, still) {
        const origin = run.metrics.shotOriginY;
        for (const bullet of run.bullets) {
            const target = pathTo(cam, formation, bullet.x);
            // Project the moving 3D bolt and a point behind it independently.
            // Its arrival when y / origin == progress is the collision test.
            const flight = max(.001, 1 - (target.lock ? cam.progress : 0));
            const u = clamp((1 - bullet.y / origin) / flight);
            function point(t) {
                const z = 1 + (target.z - 1) * t;
                const weight = t * target.z / z;
                return {
                    x: bullet.x + (target.x - bullet.x) * weight,
                    y: origin + (target.y - origin) * weight, z
                };
            }
            const head = point(u), tail = point(max(0, u - .12));
            const r = max(1.3, 4.1 / head.z);
            const beam = pen.createLinearGradient(head.x, head.y, tail.x, tail.y);
            beam.addColorStop(0, '#aeffff');
            beam.addColorStop(.31, '#28e6ff');
            beam.addColorStop(1, '#0c87ff00');
            line(pen, head.x, head.y, tail.x, tail.y, beam, r * 1.82);
            glow(pen, head.x, head.y, 5 * r, '#39edffb8');
            circle(pen, head.x, head.y, r, '#fff');
            if (!still && u < .22) glow(pen, bullet.x, origin, 19, '#94efffe5');
        }
    }

    function formationAt(state, cam, ctx, run, loadWordImage, dt) {
        const formation = [];
        for (const card of run.cards) {
            if (card.resolvedFalling || card.promptId !== run.prompt?.promptId) continue;
            let body = state.docks.get(card);
            if (!body || !card.exploding) {
                const box = dock(cam, run, card);
                const face = project(cam, box, box.z);
                body = { card, box, face, image: loadWordImage(ctx, card.word), aim: null };
                state.docks.set(card, body);
            }
            body.aim = null;
            formation.push(body);
        }
        for (const [card, body] of state.docks) {
            if (formation.includes(body)) continue;
            if (card.exploding || state.still) {
                state.docks.delete(card);
                continue;
            }
            // Fleeting fly-past for dismissed distractors and unanswered
            // formations. Do not retain them for the next listening prompt.
            body.exit = (body.exit || 0) + dt / .43;
            if (body.exit >= 1) state.docks.delete(card);
        }
        return formation;
    }

    function drawFormation(pen, state, cam, formation, drawPicture, now) {
        for (const body of state.docks.values()) {
            if (!body.exit) continue;
            const z = body.box.z * (1 - .9 * body.exit);
            const face = project(cam, body.box, z);
            pen.save();
            pen.globalAlpha = .72 * (1 - body.exit);
            frame(pen, face, null, body.image, drawPicture, now, false);
            pen.restore();
        }
        for (const body of formation) {
            if (!body.card.exploding) chassis(pen, cam, body.box, body.face, body.aim !== null);
        }
        for (const { card, face, aim, image } of formation) {
            frame(pen, card.exploding ? { ...card, ...face } : face, aim, image, drawPicture, now, state.still);
        }
    }

    function impacts(pen, state, formation, run, now) {
        for (const event of run.explosions) {
            let effect = state.effects.get(event);
            if (!effect) {
                const hit = formation.find(({ card }) => card.exploding &&
                    abs(card.x - event.x) <= 10 && abs(card.y - event.y) <= 10);
                if (!hit) continue;
                const { card, face } = hit;
                const scale = face.width / card.width;
                effect = {
                    ...event,
                    x: face.x + (event.x - card.x) * scale, y: face.y + (event.y - card.y) * scale,
                    radius: event.radius * scale, miss: card.explosionStyle === 'dramatic'
                };
                state.effects.set(event, effect);
            }
            impact(pen, effect, now, state.still);
        }
    }

    function impact(pen, event, now, still) {
        const burst = event.style === 'burst';
        const miss = event.miss;
        const secondary = miss && (!burst || event.spin < 0);
        const t = clamp((now - event.startedAt) / event.duration);
        const r = event.radius;
        const color = miss ? '#ff756c' : '#4bf4cc';
        pen.save();
        pen.translate(event.x, event.y);
        if (!still) {
            const fly = 1 - (1 - t) ** 2;
            pen.globalAlpha = (1 - t) * (secondary ? .32 : .86);
            pen.lineWidth = (1 - t) * (secondary ? 2 : 4) + .65;
            pen.strokeStyle = color;
            pen.beginPath();
            pen.arc(0, 0, r * (.18 + .75 * fly), 0, turn);
            pen.stroke();
            if (!secondary) {
                const count = miss ? 13 : 17;
                for (let i = 0; i < count; i++) {
                    const angle = turn * i / count + .16 * t;
                    const range = r * (.16 + fly * (.65 + .35 * sin(8.2 * i)));
                    const x = cos(angle) * range, y = sin(angle) * range + t * t * r * .21;
                    const d = min(5, .062 * r) * (1 - t * .55);
                    polygon(pen, i % 3 ? color : (miss ? '#ffcf65' : '#fff8ce'), [
                        [x + d, y], [x, y - d * 1.5], [x - d, y], [x, y + d * 1.5]
                    ]);
                }
            }
        }
        if (!secondary) {
            const badge = clamp(r * .326, 14, 33);
            pen.globalAlpha = clamp((1 - t) * 5);
            circle(pen, 0, 0, badge + 2.4, '#f6fbff');
            circle(pen, 0, 0, badge, miss ? '#bd334b' : '#00866f');
            pen.lineWidth = badge * .242;
            pen.lineCap = pen.lineJoin = 'round';
            pen.strokeStyle = '#fff';
            pen.beginPath();
            if (miss) {
                pen.moveTo(-badge * .37, -badge * .37);
                pen.lineTo(badge * .37, badge * .37);
                pen.moveTo(-badge * .37, badge * .37);
                pen.lineTo(badge * .37, -badge * .37);
            } else {
                pen.moveTo(-badge * .49, -.02 * badge);
                pen.lineTo(-badge * .13, .35 * badge);
                pen.lineTo(badge * .52, -.36 * badge);
            }
            pen.stroke();
        }
        pen.restore();
    }

    function render(ctx, run, now, loadWordImage, drawPicture) {
        const w = run.width, h = run.height, pen = ctx.canvasContext;
        if (!pen || !run.metrics || w < 2 || h < 2) return false;
        let state = scenes.get(run);
        if (state?.unavailable) return false;
        pen.save();
        try {
            const dpr = min(run.dpr || 1, 1.6, sqrt(1200000 / (w * h)));
            if (!state || state.w !== w || state.h !== h || state.dpr !== dpr) {
                state = {
                    w, h, dpr, poses: new Map(), last: now, lastX: run.shipX, t: state?.t || 0,
                    sky: backdrop(w, h, dpr), drift: 0, docks: new Map(), effects: new WeakMap()
                };
                scenes.set(run, state);
            }
            state.still = !!reduced?.matches;
            // Do not accumulate elapsed time in the pause dialog or after a
            // backgrounded tab resumes. No movement when preferences disallow it.
            const dt = clamp((now - state.last) / 1000, 0, .05);
            if (!run.paused && !state.still) {
                state.t += dt;
                const speed = (run.shipX - state.lastX) / max(1, run.metrics.shipSpeed * dt);
                state.drift += (clamp(speed, -1, 1) - state.drift) * (1 - Math.exp(-dt * 12));
            } else if (state.still) {
                state.drift = 0;
            }
            state.last = now;
            state.lastX = run.shipX;
            const margin = w * .012;
            const slide = state.still ? 0 : (run.shipX / w - .5) * 1.45 + state.drift * .24;
            pen.drawImage(state.sky, -margin * (1 + slide), 0, w + 2 * margin, h);
            const cam = camera(run, state);
            flyby(pen, state, cam);
            transit(pen, state, cam);
            if (run.practiceChoices === 1) {
                ship(pen, run, state, {x: w / 2, y: h / 2});
                return true;
            }
            const formation = formationAt(state, cam, ctx, run, loadWordImage, run.paused ? 0 : dt);
            const target = sight(pen, run, cam, formation);
            drawFormation(pen, state, cam, formation, drawPicture, now);
            projectiles(pen, run, cam, formation, state.still);
            impacts(pen, state, formation, run, now);
            ship(pen, run, state, target);
            return true;
        } catch (error) {
            // Keep the original in-game renderer available on constrained
            // browsers that cannot allocate the extra canvas backing store.
            scenes.set(run, { unavailable: true });
            root.console?.warn('Space Shooter canvas fallback', error);
            return false;
        } finally {
            pen.restore();
        }
    }

    root.LLToolsSpaceFlight = { render };
})(window);
