/* global window, document, Audio */
(function () {
    'use strict';

    const genders = ['masculine', 'feminine'];
    const icons = {
        close: '<path d="m6 6 12 12M6 18 18 6"/>',
        audio: '<path fill="currentColor" d="M3 9h4l5-4v14l-5-4H3z"/><path d="M16 8q4 4 0 8m3-11q7 7 0 14"/>',
        play: '<path fill="currentColor" d="M6 4v16l14-8z"/>',
        again: '<path d="M4 10a8 8 0 1 1 1 7M4 4v6h6"/>',
        star: '<path fill="currentColor" d="m12 2 3.1 6.3L22 9l-5 5 1.2 7-6.2-3.3L5.8 21 7 14 2 9l6.9-.7z"/>',
        heart: '<path fill="currentColor" stroke="#fff8ef" stroke-width="1.5" d="M12 21C-10 9 6-3 12 6C18-3 34 9 12 21Z"/>'
    };

    function icon(key) {
        return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">'
            + icons[key] + '</svg>';
    }

    // Original vector characters. Both eyes, hands and mouth have independent
    // pivots so the same faces can laugh, chew, spit and talk at any scale.
    function monster(gender) {
        const boy = gender === 'masculine';
        const id = 'll-hungry-' + gender;
        const paint = name => 'url(#' + id + '-' + name + ')';
        const edge = boy ? '#134891' : '#b61d65';
        const shadow = boy ? '#0769c0' : '#df227d';
        const light = boy ? '#81edff' : '#ffb1e6';
        const pupil = boy ? '#0a2359' : '#441342';
        const pair = shape => shape + '<g transform="translate(300) scale(-1 1)">' + shape + '</g>';
        const eye = x => `
            <g transform="translate(${x},117)">
                <g class="ll-hungry__eye">
                    <ellipse cy="2" rx="35" ry="40" fill="${edge}" opacity=".38"/>
                    <ellipse rx="34" ry="38" fill="${paint('eye')}" stroke="${pupil}" stroke-width="2"/>
                    <g transform="translate(${(boy ? 4 : -4) + (150 - x) * .08} 4)">
                        <ellipse rx="23" ry="27" fill="${pupil}"/>
                        <ellipse cy="3" rx="20" ry="22" fill="${boy ? '#209dda' : '#b45bd1'}"/>
                        <ellipse cy="-1" rx="18" ry="22" fill="#211535"/>
                        <circle cx="-7" cy="-10" r="8" fill="white"/>
                        <circle cx="7" cy="4" r="3.6" fill="white"/>
                    </g>
                </g>
            </g>`;
        return `<svg aria-hidden="true" focusable="false" viewBox="0 0 300 300">
            <defs>
                <radialGradient id="${id}-fur" cx=".42" cy=".27" r=".74">
                    <stop stop-color="${light}"/><stop offset=".62" stop-color="${boy ? '#1abaff' : '#ff62bc'}"/>
                    <stop offset=".89" stop-color="${shadow}"/><stop offset="1" stop-color="${edge}"/>
                </radialGradient>
                <radialGradient id="${id}-eye" cx=".45" cy=".35" r=".74">
                    <stop offset=".58" stop-color="white"/><stop offset="1" stop-color="#b6b4dd"/>
                </radialGradient>
                <linearGradient id="${id}-horn" x2=".8" y2=".5">
                    <stop stop-color="#fff6c6"/><stop offset=".64" stop-color="#ffd872"/><stop offset="1" stop-color="#fd9440"/>
                </linearGradient>
            </defs>
            ${pair(`<g fill="${paint('fur')}" stroke="${edge}" stroke-width="3">
                <path d="M77 237c-11 11-24 26-17 37 6 11 60 12 69 1l2-35z"/>
                <path fill="#ffedcb" stroke-width="2" d="M60 274q-4-21 14-11l4 9q-2-24 17-12l5 12q0-20 14-13l7 14z"/>
            </g>`)}
            <g class="ll-hungry__body">
                ${pair(`<path d="M93 63Q59 56 47 20Q23 56 55 89Z" stroke="#a15034" stroke-linejoin="round" stroke-width="3" fill="${paint('horn')}"/>
                <path d="M42 38Q47 43 59 43M39 53Q56 64 74 56" stroke="#faac42" stroke-width="5" fill="none"/>`)}
                <path d="M32 174Q17 161 14 143Q26 147 34 142Q16 128 18 110L39 114Q44 69 99 51Q117 45 131 45L113 21Q139 21 149 34Q154 14 178 12L168 43Q250 48 261 114L282 110Q284 128 266 142Q274 147 286 143Q283 161 268 174Q280 263 150 266Q20 263 32 174Z"
                    stroke="${edge}" stroke-width="3.5" stroke-linejoin="round" fill="${paint('fur')}"/>
                <path d="M55 103Q62 69 115 56Q72 72 55 103M142 39L125 27Q139 30 142 39" fill="#fff" opacity=".55"/>
                ${pair(`<g fill="${shadow}" opacity=".65"><ellipse cx="54" cy="127" rx="8" ry="11"/><circle cx="63" cy="144" r="5"/>
                    <circle cx="45" cy="146" r="4"/></g>
                    <ellipse cx="72" cy="164" rx="18" ry="11" fill="${boy ? '#6ce4ff' : '#fe2475'}"/>
                    <path d="m65 165 4-5m5 5 4-5" stroke="#ffe6e5" stroke-width="3" stroke-linecap="round" opacity=".8"/>`)}
                <path d="M72 234Q87 212 150 215T228 234Q214 259 150 261T72 234" fill="${light}" opacity=".8"/>
                <path d="M134 241q16 9 32 0" fill="none" stroke="${shadow}" stroke-width="4" stroke-linecap="round"/>
                ${boy ? pair(`<path d="M74 86Q95 49 132 66L128 77Q98 69 74 86" fill="${pupil}"/>`)
                      : pair(`<path d="M89 105Q69 100 63 86Q78 94 89 92Q78 86 76 74Q89 86 100 85L98 71L112 86Z" fill="${pupil}"/>`)}
                ${eye(113)}${eye(187)}
                <g class="ll-hungry__mouth">
                    <path d="M84 171Q150 188 216 171C217 251 83 251 84 171Z" fill="#4a163a" stroke="${edge}" stroke-width="4" stroke-linejoin="round"/>
                    <path d="M112 215Q119 193 150 200Q178 193 188 215Q151 239 112 215" fill="#ff5368"/>
                    <path d="M122 211Q127 204 140 205" stroke="#ff9d99" stroke-width="5" stroke-linecap="round" fill="none"/>
                    ${pair('<path d="M94 175Q101 215 118 180ZM191 217Q183 192 176 224Z" fill="#fff9e8"/>')}
                </g>
                ${boy ? `<path d="M150 161C134 139 95 184 79 151C73 173 106 193 150 170C194 193 227 173 221 151C205 184 166 139 150 161Z"
                                fill="#102d61" stroke="#0c254c" stroke-width="2"/>
                        <path d="M88 165Q96 171 113 166M212 165Q204 171 187 166" fill="none" stroke="#326298" stroke-linecap="round" stroke-width="4"/>`
                      : `<g transform="translate(217 55) rotate(15)" stroke="#a32165" stroke-width="3">
                            <path d="M0 0Q-46-51-49-19Q-57 38-31 26ZM0 0Q46-51 49-19Q57 38 31 26Z" fill="#f72161"/>
                            <path d="M-11 0-34-8-22 3-29 12ZM11 0 34-8 22 3 29 12Z" fill="#ad1249" stroke="none"/>
                            <circle r="14" fill="#ff526b"/>
                            <path d="M-41-11Q-40-23-32-19M-6-4Q-4-8 0-8M29-17Q41-27 41-12" fill="none" stroke="#ffacc3" stroke-width="5" stroke-linecap="round"/>
                        </g>`}
                <ellipse cx="150" cy="153" rx="15" ry="10" fill="${boy ? '#1963aa' : '#dc1676'}" stroke="${edge}" stroke-width="2"/>
                <ellipse cx="145" cy="150" rx="6" ry="3" fill="white" opacity=".68"/>
                ${pair(`<g class="ll-hungry__paw">
                    <path d="M42 180C7 184 6 224 38 236C65 253 87 235 72 225C92 227 90 204 73 204C85 194 66 181 54 197L60 177"
                          fill="${paint('fur')}" stroke="${edge}" stroke-width="3" stroke-linecap="round"/>
                    <ellipse cx="44" cy="217" rx="13" ry="10" fill="${light}"/>
                </g>`)}
            </g>
        </svg>`;
    }

    function meadow() {
        return `<svg class="ll-hungry__meadow" viewBox="0 0 1200 740" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient id="ll-hungry-grass" x2="0" y2="1">
                    <stop stop-color="#d7f889"/><stop offset="1" stop-color="#78cf59"/>
                </linearGradient>
                <g id="ll-hungry-bush">
                    <path d="M0 30Q8-2 26 8C32-36 79-25 73 1Q100-8 112 30Z" fill="currentColor"/>
                    <ellipse cx="43" cy="-10" rx="6" ry="3" fill="#fff9b2" opacity=".45"/>
                </g>
                <g id="ll-hungry-flower">
                    <path d="M0 0v38q-23 0-24-23Q-4 19 0 38Q2 17 23 12Q19 37 0 38" stroke="#459d65" stroke-width="4" fill="#459d65"/>
                    <path d="M0-6C13-34 28-4 10-1C32 14 2 25 0 10C-10 30-27 6-10 0C-31-6-11-30 0-6" fill="currentColor"/>
                    <circle r="7" fill="#ffc331"/>
                </g>
            </defs>
            <path class="ll-hungry__clouds" fill="#fff" opacity=".8" d="M-20 191V78Q10 60 55 96C79 19 191 62 188 117Q248 76 264 146Q326 122 340 168ZM1250 134L856 181Q851 136 923 138Q950 75 1004 104C1019 19 1135 2 1152 90L1250 80Z"/>
            <path fill="#80d5c8" d="M0 240Q123 219 320 417Q522 240 700 391Q961 421 1200 209V610H0Z"/>
            <path fill="#5ec0a0" d="M0 363Q84 230 303 428Q601 322 851 414Q1120 263 1200 294V610H0Z"/>
            ${[0,160,306,472,624,795,930,1085].map((x,i) => `<use href="#ll-hungry-bush" transform="translate(${x - 70} ${428 - Math.abs(4-i)*16}) scale(2.1)" color="${i%2 ? '#8bd866' : '#7bce77'}"/>`).join('')}
            <path d="M0 433Q480 385 1200 446V740H0Z" fill="url(#ll-hungry-grass)"/>
            <path d="M0 670Q325 756 642 699T1200 673V740H0Z" fill="#65bf5d"/>
            <g color="#42a96b"><use href="#ll-hungry-bush" transform="translate(-70 672) scale(3)"/>
            <use href="#ll-hungry-bush" transform="translate(962 707) scale(3)"/></g>
            ${[[61,654],[103,672],[216,625],[319,681],[785,674],[1000,674],[1051,700],[1153,646]].map(([x,y],i) =>
                `<g transform="translate(${x} ${y}) scale(${i%2 ? .68 : 1})"><use href="#ll-hungry-flower" class="ll-hungry__flower" color="${i%3 ? '#ff9476' : '#fffceb'}"/></g>`).join('')}
        </svg>`;
    }

    // Give both voices a turn when the supplied pool contains both genders.
    function deal(words, count) {
        const deck = words.slice();
        for (let i = deck.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [deck[i], deck[j]] = [deck[j], deck[i]];
        }
        const different = deck.findIndex(word => word.gender !== deck[0].gender);
        if (different >= count && count > 1) deck[count - 1] = deck[different];
        return deck.slice(0, count);
    }

    function open({words, assets, text, onClose, roundSize = 6}) {
        const pool = words.filter(w => genders.includes(w.gender) && w.audio && w.intro && (w.image || w.label));
        const size = Math.max(1, Math.min(Number(roundSize) || 6, pool.length, 10));
        const previous = document.activeElement;
        const dialog = document.createElement('dialog');
        dialog.className = 'll-hungry';
        dialog.setAttribute('aria-label', text.title);
        dialog.innerHTML = meadow() + `
            <div class="ll-hungry__bar">
                <div class="ll-hungry__progress" role="progressbar" aria-valuemin="0">${icon('star').repeat(size)}</div>
                <button type="button" data-monsters-close>${icon('close')}</button>
            </div>
            <div class="ll-hungry__scene">
                ${genders.map(gender => `<button type="button" data-monster="${gender}">
                    ${monster(gender)}
                    <span class="ll-hungry__reaction">${icon('heart')}${icon('star')}${icon('close')}</span>
                </button>`).join('')}
                <div class="ll-hungry__tray">
                    <button type="button" data-monsters-replay>
                        <span class="ll-hungry__card"></span>
                        <span class="ll-hungry__listen">${icon('audio')}</span>
                    </button>
                </div>
            </div>
            <div class="ll-hungry__status" hidden>
                <strong role="status"></strong>
                <button type="button" data-monsters-again>${icon('again')}</button>
            </div>`;
        const get = selector => dialog.querySelector(selector);
        const exit = get('[data-monsters-close]');
        const replay = get('[data-monsters-replay]');
        const card = get('.ll-hungry__card');
        const notice = get('.ll-hungry__status');
        const again = get('[data-monsters-again]');
        const progress = get('[role="progressbar"]');
        const stars = Array.from(progress.children);
        const monsters = Array.from(dialog.querySelectorAll('[data-monster]'));
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        const audio = new Audio();
        let deck, index, retry, drag, stopClip, flight, closed = false;
        const target = () => deck[index];
        const match = () => monsters.find(button => button.dataset.monster === target().gender);

        function state(name) {
            dialog.dataset.state = name;
            for (const button of monsters) button.setAttribute('aria-disabled', String(name !== 'ready'));
            replay.setAttribute('aria-disabled', String(name !== 'ready'));
        }

        function fillStars() {
            progress.setAttribute('aria-valuenow', String(index));
            stars.forEach((star, i) => star.classList.toggle('filled', i < index));
        }

        function noticeFor(action, needsGesture = false) {
            notice.hidden = false;
            retry = action;
            state(action ? 'retry' : 'won');
            get('[role="status"]').textContent = needsGesture ? text.title : (action ? text.error : text.win);
            again.setAttribute('aria-label', needsGesture ? text.play : (action ? text.retry : text.again));
            again.innerHTML = icon(action ? 'play' : 'again');
            again.focus({preventScroll:true});
        }

        // A failed or gesture-blocked clip resumes at that clip. No wrong
        // replay, audio failure or interrupted introduction earns a star.
        function clip(url, onDone, speaking) {
            const phase = dialog.dataset.state;
            let deadline;
            function finish(result, needsGesture = false) {
                if (stopClip !== finish) return;
                clearTimeout(deadline);
                audio.onended = audio.onerror = audio.onplaying = audio.ontimeupdate = null;
                audio.pause();
                stopClip = null;
                speaking?.classList.remove('speaking');
                if (closed) return;
                if (result) onDone();
                else noticeFor(() => {
                    state(phase);
                    clip(url, onDone, speaking);
                }, needsGesture);
            }
            function watch() {
                clearTimeout(deadline);
                deadline = setTimeout(() => finish(false), 15000);
            }
            stopClip = finish;
            audio.onended = () => finish(true);
            audio.onerror = () => finish(false);
            audio.onplaying = () => speaking?.classList.add('speaking');
            audio.ontimeupdate = watch;
            audio.src = url;
            watch();
            audio.play().catch(error => finish(false, error?.name === 'NotAllowedError'));
        }

        function prompt() {
            state('isolation');
            clip(target().audio, () => {
                state('laugh');
                clip(assets[target().gender], () => state('ready'), match());
            });
        }

        function next() {
            fillStars();
            if (index === deck.length) {
                noticeFor(null);
                return;
            }
            const word = target();
            state('loading');
            card.style.visibility = '';
            replay.dataset.wordId = String(word.id);
            card.textContent = word.label || '';
            if (word.image) {
                const img = new Image();
                img.draggable = false;
                img.alt = word.label || '';
                img.onerror = () => {
                    if (!card.contains(img)) return;
                    if (word.label) card.textContent = word.label;
                    else card.innerHTML = icon('audio');
                };
                card.replaceChildren(img);
                img.src = word.image;
            }
            prompt();
        }

        function start() {
            if (!pool.length) { noticeFor(start); return; }
            deck = deal(pool, size);
            index = 0;
            next();
        }

        function dragOffset(event) {
            return 'translate(' + (event.clientX - drag.x) + 'px,' + (event.clientY - drag.y) + 'px)';
        }

        // Animate to the mouth in viewport coordinates, including a card
        // released mid-drag on a small screen.
        async function feed(button, from = 'none') {
            if (closed || dialog.dataset.state !== 'ready') return;
            state('eating');
            drag = null;
            card.style.transform = '';
            const meal = card.getBoundingClientRect();
            const mouth = button.querySelector('.ll-hungry__mouth').getBoundingClientRect();
            const dx = mouth.left + mouth.width/2 - meal.left - meal.width/2;
            const dy = mouth.top + mouth.height/2 - meal.top - meal.height/2;
            const bite = 'translate(' + dx + 'px,' + dy + 'px) scale(.1) rotate(16deg)';
            button.classList.add('eating');
            async function move(frames, duration) {
                flight = card.animate(frames, {duration:reduced.matches ? 40 : duration, easing:'ease-in-out', fill:'forwards'});
                await flight.finished.catch(() => {});
            }
            await move([{transform:from}, {transform:bite}], 410);
            if (closed) return;
            const right = button === match();
            card.style.visibility = 'hidden';
            flight.cancel();
            button.classList.remove('eating');
            button.classList.add(right ? 'chew' : 'spit');
            await new Promise(resolve => setTimeout(resolve, reduced.matches ? 90 : 550));
            if (closed) return;
            button.classList.remove('chew','spit');
            if (right) {
                state('intro');
                clip(target().intro, () => { index++; next(); }, button);
            } else {
                card.style.visibility = '';
                await move([{transform:bite}, {transform:'translateY(-12%) scale(1.05)'}, {transform:'none'}], 400);
                if (closed) return;
                flight.cancel();
                prompt();
            }
        }

        function close() {
            if (closed) return;
            closed = true;
            stopClip?.(false);
            audio.removeAttribute('src');
            audio.load();
            flight?.cancel();
            dialog.close();
            dialog.remove();
            previous?.focus({preventScroll:true});
            onClose();
        }

        progress.setAttribute('aria-label', text.progress);
        progress.setAttribute('aria-valuemax', String(size));
        exit.setAttribute('aria-label', text.close);
        exit.onclick = close;
        replay.setAttribute('aria-label', text.replayAudio);
        replay.onclick = () => { if (dialog.dataset.state === 'ready') prompt(); };
        again.onclick = () => {
            notice.hidden = true;
            if (retry) retry();
            else start();
        };
        for (const button of monsters) {
            button.setAttribute('aria-label', text[button.dataset.monster]);
            button.onclick = () => feed(button);
        }

        replay.onpointerdown = event => {
            if (dialog.dataset.state !== 'ready' || drag || !event.isPrimary || event.button !== 0) return;
            drag = {x:event.clientX, y:event.clientY};
            replay.setPointerCapture(event.pointerId);
        };
        replay.onpointermove = event => {
            if (!drag || !event.isPrimary) return;
            card.style.transform = dragOffset(event);
        };
        replay.onpointerup = event => {
            if (!drag || !event.isPrimary) return;
            const button = monsters.find(monster => {
                const box = monster.getBoundingClientRect();
                return event.clientX >= box.left && event.clientX < box.right
                    && event.clientY >= box.top && event.clientY < box.bottom;
            });
            if (button) feed(button, dragOffset(event));
            card.style.transform = '';
            drag = null;
        };
        replay.onpointercancel = () => { drag = null; card.style.transform = ''; };
        dialog.oncancel = event => { event.preventDefault(); close(); };
        dialog.onkeydown = event => {
            if (event.repeat || event.ctrlKey || event.metaKey || event.altKey) return;
            if (event.key === '1' || event.key === '2') feed(monsters[Number(event.key) - 1]);
        };
        document.body.append(dialog);
        dialog.showModal();
        start();
        return close;
    }

    window.LLHungryMonsters = {open};
})();
