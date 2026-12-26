(() => {
    'use strict';

    const icons = {
        close: '<path d="M5 5l14 14M19 5L5 19"/>',
        streak: '<path d="M11 2c2 6-7 7-7 13a8 8 0 0 0 16 0c0-5-3-9-9-13Z"/><path d="M9 21c-2-4 1-6 4-9 0 3 5 5 2 9"/>',
        play: '<path fill="currentColor" d="M6 4v16l13-8Z"/>',
        speaker: '<path fill="currentColor" d="M3 9h4l5-4v14l-5-4H3Z"/><path d="M16 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14"/>',
        retry: '<path d="M3 10a9 9 0 1 1 2 8M3 4v6h6"/>',
        upload: '<path d="M6 18a5 5 0 0 1-1-9.9 7 7 0 0 1 13.5 1.4A4.4 4.4 0 0 1 18 18M12 21V11m-4 4 4-4 4 4"/>',
        pause: '<path stroke-width="4" d="M8 5v14M16 5v14"/>',
    };

    function icon(key) {
        return '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            + 'stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round">' + icons[key] + '</svg>';
    }

    const gem = `<svg class="wr-gem" aria-hidden="true" focusable="false" viewBox="0 0 32 32">
        <path fill="#21cfda" d="M2 12 9 4h14l7 8-14 17Z"/>
        <path fill="#a1fff3" d="M2 12 9 4h14l7 8Z"/>
        <path fill="#fff" d="m2 12 7-8 2 8Z"/>
        <path fill="#46eadb" d="m11 12 5-8 5 8Z"/>
        <path fill="#09a4ce" d="M2 12h9l5 17Z"/>
        <path fill="#2765cc" d="M30 12h-9l-5 17Z"/>
        <path fill="none" stroke="#bafff9" stroke-width="1.6" stroke-linejoin="round" d="M2 12 9 4h14l7 8-14 17Z"/>
    </svg>`;

    function mount(text, onClose) {
        const root = document.createElement('dialog');
        root.id = 'll-wordrush';
        root.setAttribute('aria-label', text.title);
        root.setAttribute('aria-describedby', 'wr-instructions');
        root.innerHTML = `
            <section class="game">
                <header>
                    <div class="brand" aria-hidden="true"><span class="mark"></span><span class="name"></span></div>
                    <button type="button" class="go" id="wr-start" hidden>${icon('retry')}</button>
                    <div class="digits" hidden>
                        <span class="num" role="img" data-label="score">${gem}<b id="wr-score">0</b></span>
                        <span class="num" role="img" data-label="streak">${icon('streak')}<b id="wr-streak">0</b><b id="wr-multiplier" hidden></b></span>
                    </div>
                    <div class="dots" role="img" data-label="pending" hidden></div>
                    <div class="meter" role="img" data-label="pace" hidden></div>
                    <button type="button" class="pause" id="wr-stop" data-label="pause" hidden>${icon('pause')}</button>
                    <button type="button" class="wr-close" id="wr-close" data-label="back">${icon('close')}</button>
                </header>
                <div class="field">
                    <p id="wr-instructions" data-copy="instructions"></p>
                    <canvas aria-hidden="true"></canvas>
                    <div class="lanes" role="group" data-label="instructions"></div>
                    <div class="wr-feedback" aria-hidden="true"></div>
                    <div class="sheet">
                        <div class="recap">
                            <div class="wr-loader" aria-hidden="true">
                                <span class="wr-spinner"><span class="mark"></span></span>
                                <span class="wr-track"><span class="wr-progress"></span></span>
                            </div>
                            <h2 id="wr-result" hidden></h2>
                            <button type="button" class="go" id="wr-unlock" data-label="play" hidden>${icon('speaker')}</button>
                            <button type="button" class="go" id="wr-resume" data-label="resume" hidden>${icon('play')}</button>
                            <div id="wr-detail"></div>
                        </div>
                        <div class="wr-coin-shower" aria-hidden="true"></div>
                        <div class="wr-summary" hidden>
                            <div class="wr-emblem" aria-hidden="true">
                                <svg viewBox="0 0 150 112" focusable="false">
                                    <defs>
                                        <linearGradient id="wr-metal">
                                            <stop stop-color="#ec8515"/><stop offset=".28" stop-color="#ffdc53"/>
                                            <stop offset=".45" stop-color="#fff9ac"/><stop offset=".75" stop-color="#ffbd25"/>
                                            <stop offset="1" stop-color="#de6708"/>
                                        </linearGradient>
                                    </defs>
                                    <g stroke-linejoin="round" stroke-linecap="round">
                                        <path d="M46 23H27Q29 53 56 55M104 23H123Q121 53 94 55" fill="none" stroke="#ffc537" stroke-width="7"/>
                                        <path d="M44 16H106Q105 61 80 68L81 80L94 87H56L69 80L70 68Q45 61 44 16Z" fill="url(#wr-metal)" stroke="#ffcd50" stroke-width="2"/>
                                        <path d="M42 15H108M55 88H95" stroke="#fff4a7" stroke-width="6"/>
                                        <path d="M75 26L80 36L91 38L83 46L85 57L75 52L65 57L67 46L59 38L70 36Z" fill="#de790b" stroke="#ffed89" stroke-width="2"/>
                                        <rect x="51" y="90" width="48" height="11" rx="3" fill="#b26118"/>
                                        <rect x="55" y="90" width="40" height="7" rx="2" fill="url(#wr-metal)"/>
                                        <path d="M22 56L25 65L34 68L25 71L22 80L19 71L10 68L19 65Z M121 2L123 8L129 10L123 12L121 18L119 12L113 10L119 8Z" fill="#fff7b0"/>
                                        <path d="M127 58L130 67L139 70L130 73L127 82L124 73L115 70L124 67Z M30 2L32 8L38 10L32 12L30 18L28 12L22 10L28 8Z" fill="#61ffdc"/>
                                    </g>
                                </svg>
                            </div>
                            <span class="wr-spinner wr-checking" aria-hidden="true" hidden></span>
                            <h2 id="wr-record-label"></h2>
                            <span class="sr" data-copy="score"></span>
                            <div class="wr-total">${gem}<b id="wr-final-score"></b></div>
                            <div class="wr-earnings">
                                <span class="wr-family-coin" aria-hidden="true"></span>
                                <span class="sr" data-copy="coins"></span>
                                <b id="wr-coins" dir="ltr"></b>
                                <span id="wr-queued" role="img" data-label="queued" hidden>${icon('upload')}</span>
                            </div>
                            <div class="wr-stats">
                                <div><b id="wr-hits"></b><span data-copy="correct"></span></div>
                                <div><b id="wr-peak"></b><span data-copy="peak"></span></div>
                                <div hidden>${gem}<b id="wr-best"></b><span id="wr-best-label"></span></div>
                            </div>
                            <button type="button" id="wr-retry-score" data-copy="retry" hidden></button>
                            <button type="button" class="go" id="wr-done" data-copy="back"></button>
                        </div>
                    </div>
                </div>
                <div role="status" aria-live="polite" class="sr"></div>
            </section>`;

        // Only the fixed icons and interface structure above are HTML.
        const words = text.title.trim().split(/\s+/);
        const accent = document.createElement('span');
        accent.textContent = words.pop();
        root.querySelector('.name').append(words.length ? words.join(' ') + ' ' : '', accent);
        root.querySelectorAll('[data-copy]').forEach(el => { el.textContent = text[el.dataset.copy]; });
        root.querySelectorAll('[data-label]').forEach(el => {
            const label = text[el.dataset.label];
            el.setAttribute('aria-label', label);
            if (el.tagName === 'BUTTON') el.title = label;
        });
        root.querySelector('#wr-close').addEventListener('click', () => onClose());
        root.addEventListener('cancel', event => {
            event.preventDefault();
            onClose();
        });
        document.body.append(root);
        root.showModal();
        // Avoid putting initial focus on the close button during loading.
        root.focus({preventScroll: true});
        return root;
    }

    // Stagger small wins and fire large ones rapidly. Only create coins in
    // flight so even an endless run needs a bounded number of elements.
    function showerCoins(root, count, reduced) {
        if (!count || reduced.matches || !root.animate) return;
        const layer = root.querySelector('.wr-coin-shower');
        const interval = Math.max(16, Math.min(92, 1750 / count));
        let launched = 0, next = 0;
        function launch(now) {
            if (!root.isConnected || reduced.matches) return;
            // Limit catch-up after a slow frame or a backgrounded tab.
            next = next ? Math.max(next, now - 2 * interval) : now;
            const {clientWidth, clientHeight} = layer;
            while (launched < count && next <= now) {
                const coin = document.createElement('span');
                coin.className = 'wr-family-coin';
                const side = launched % 2 ? 1 : -1;
                const offset = 10 + 32 * Math.random();
                const drift = side * (18 + Math.random() * 28 - offset) * clientWidth / 100;
                const height = clientHeight * (0.66 + Math.random() * 0.37);
                const size = 0.72 + Math.random() * 0.52;
                const turns = 1 + Math.floor(Math.random() * 2);
                coin.style.left = 50 + side * offset + '%';
                layer.append(coin);
                const arc = Array.from({length: 17}, (_, i) => {
                    const t = i / 16;
                    const x = drift * t;
                    const y = -4 * height * t * (1 - t);
                    const lean = side * (t - 0.5) * 70;
                    return {transform: `translate(${x}px, ${y}px) rotate(${lean}deg) rotateY(${t * 360 * turns}deg) scale(${size})`};
                });
                const flight = coin.animate(arc, 1120 + Math.random() * 440);
                flight.onfinish = () => coin.remove();
                launched++;
                next += interval;
            }
            if (launched < count) requestAnimationFrame(launch);
        }
        requestAnimationFrame(launch);
    }

    // Two short showers arc up from the corners, behind the score and controls.
    function celebrate(root, reduced) {
        if (reduced.matches) return;
        const canvas = document.createElement('canvas');
        canvas.className = 'wr-confetti';
        canvas.setAttribute('aria-hidden', 'true');
        root.querySelector('.sheet').prepend(canvas);
        const ctx = canvas.getContext('2d');
        const w = canvas.clientWidth, h = canvas.clientHeight;
        const ratio = Math.min(2, window.devicePixelRatio || 1);
        canvas.width = Math.round(w * ratio);
        canvas.height = Math.round(h * ratio);
        ctx.scale(ratio, ratio);
        const palette = ['#ffce42', '#5bffe0', '#fa879e', '#b19aff', '#fff9b5'];
        const pieces = Array.from({length: 92}, (_, i) => ({
            side: i % 2, delay: Math.random() * 0.17,
            vx: w * (0.05 + Math.random() * 0.49), vy: h * (1.65 + Math.random() * 1.05),
            spin: (Math.random() - 0.5) * 18, phase: Math.random() * Math.PI,
            size: Math.random() * 4 + 4, color: palette[i % palette.length],
        }));
        let frame;
        const stop = () => {
            cancelAnimationFrame(frame);
            canvas.remove();
        };
        const start = performance.now();
        function draw(now) {
            const elapsed = (now - start) / 1000;
            if (elapsed >= 2.1 || !root.isConnected || reduced.matches) return stop();
            ctx.clearRect(0, 0, w, h);
            ctx.globalAlpha = Math.min(1, (2.1 - elapsed) * 3);
            for (const p of pieces) {
                const t = elapsed - p.delay;
                if (t < 0) continue;
                const angle = p.phase + t * p.spin;
                const x = w * 0.05 + p.vx * t + 8 * Math.sin(6 * t + p.phase);
                const y = h * 0.88 - p.vy * t + h * 1.48 * t * t;
                ctx.save();
                ctx.translate(p.side ? w - x : x, y);
                ctx.rotate(angle);
                ctx.fillStyle = p.color;
                ctx.fillRect(-p.size / 2, -p.size, p.size * Math.cos(angle), p.size * 1.7);
                ctx.restore();
            }
            frame = requestAnimationFrame(draw);
        }
        frame = requestAnimationFrame(draw);
        return stop;
    }

    window.LLWordRushUI = { mount, showerCoins, celebrate };
})();
