/* global window, document */
(function () {
    'use strict';

    const icons = {
        close: '<path d="M6 6 18 18M6 18 18 6"/>',
        sound: '<path d="M9 18V6l11-3v13M9 10l11-3"/><ellipse cx="6" cy="18" rx="3" ry="2.5"/><ellipse cx="17" cy="16" rx="3" ry="2.5"/>',
        replayAudio: '<path d="M3 9h4l5-4v14l-5-4H3z" fill="currentColor"/><path d="M16 9q3 3 0 6m3-9q6 6 0 12"/>',
        play: '<path d="M6 4v16l14-8z" fill="currentColor"/>',
        again: '<path d="M4 10a8 8 0 1 1 1 7M4 4v6h6"/>',
        egg: '<path d="M12 2C8 2 4 10 4 14a8 8 0 0 0 16 0C20 10 16 2 12 2Z" fill="currentColor"/><path d="m8 14 3 3 5-6" stroke="#17475b"/>'
    };
    const icon = key => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"'
        + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + icons[key] + '</svg>';

    // The distant peaks and the floating islands use separate view boxes so the
    // scenery can fill a tall phone without stretching the eggs or the dragons.
    const valley = `
        <svg class="ll-dragon__sky" viewBox="0 0 1440 880" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
            <defs>
                <linearGradient id="lld-sky" x2="0" y2="1">
                    <stop stop-color="#347cc7"/><stop offset=".35" stop-color="#64cbe5"/>
                    <stop offset=".67" stop-color="#ffe4aa"/><stop offset="1" stop-color="#ffa58c"/>
                </linearGradient>
                <radialGradient id="lld-sun">
                    <stop stop-color="#fff9d2"/><stop offset="1" stop-color="#ffe4ac" stop-opacity="0"/>
                </radialGradient>
                <linearGradient id="lld-cliff" x2=".2" y2="1">
                    <stop stop-color="#778cc0"/><stop offset="1" stop-color="#e5b1c2"/>
                </linearGradient>
                <linearGradient id="lld-cloud" x2="0" y2="1">
                    <stop stop-color="#fffcea"/><stop offset="1" stop-color="#ffcbae"/>
                </linearGradient>
                <path id="lld-puff" d="M0 38Q16 20 37 25C45-6 84-9 102 16Q141-5 152 27Q176 24 190 40Z"/>
                <g id="lld-peak">
                    <path fill="url(#lld-cliff)" d="M0 320 88 115 112 125 165 0 212 71 224 66 355 320Z"/>
                    <path fill="#535eae" opacity=".36" d="M165 0 212 71 224 66 355 320H165L139 142 177 99Z"/>
                    <path fill="#fff1e0" d="M111 128 165 0 212 71 224 66 258 132 224 101 210 123 168 76 147 113 135 103Z"/>
                    <path fill="#d7d6ee" d="M165 0 212 71 224 66 258 132 224 101 210 123 168 76Z"/>
                </g>
                <path id="lld-fir" d="M0 0 -8 23 -4 21 -14 45 -7 42 -20 70 -2 68 -2 75 3 75 3 68 21 70 8 42 14 45 5 21 9 23Z"/>
                <g id="lld-grove">
                    <use href="#lld-fir" transform="translate(0 32)"/><use href="#lld-fir" transform="translate(38 4) scale(1.7)"/>
                    <use href="#lld-fir" transform="translate(78 43) scale(1.05)"/><use href="#lld-fir" transform="translate(106 22) scale(1.3)"/>
                </g>
            </defs>
            <path fill="url(#lld-sky)" d="M0 0h1440v880H0Z"/>
            <circle cx="730" cy="442" r="390" fill="url(#lld-sun)"/>
            <g fill="#fff8db" opacity=".58">
                <use href="#lld-puff" transform="translate(-100 109) scale(2)"/>
                <use href="#lld-puff" transform="translate(422 186) scale(.65)"/>
                <use href="#lld-puff" transform="translate(890 103) scale(1.15)"/>
                <use href="#lld-puff" transform="translate(1115 232) scale(2.4)"/>
                <use href="#lld-puff" transform="translate(270 390) scale(1.4)"/>
            </g>
            <g fill="none" stroke="#3271a6" stroke-width="3" stroke-linecap="round">
                <path d="M204 259q14-2 18 10 5-12 19-11m-6-26q12-1 15 7 6-9 14-8m-85 13q8 1 11 7 5-7 12-6"/>
                <path d="M1098 192q10-1 15 8 8-10 17-9m-53-14q6 0 9 5 5-6 12-6"/>
            </g>
            <g opacity=".64">
                <use href="#lld-peak" x="220" y="435"/><use href="#lld-peak" x="395" y="520"/>
                <use href="#lld-peak" x="686" y="506"/><use href="#lld-peak" x="902" y="387"/>
                <use href="#lld-peak" transform="translate(-144 284) scale(1.55)"/>
                <use href="#lld-peak" transform="translate(1050 335) scale(1.45)"/>
            </g>
            <path fill="url(#lld-cloud)" d="M0 470Q85 437 127 517Q195 479 234 564Q267 532 313 580Q387 510 464 595Q532 568 562 633Q678 578 758 675Q828 593 905 622Q966 547 1046 579Q1085 523 1164 550Q1199 488 1260 520Q1325 425 1440 453V880H0Z"/>
            <path fill="#6496b2" d="M0 542Q175 517 281 672T604 778Q826 808 1118 654T1440 574V880H0Z"/>
            <g fill="#427e9f">
                <use href="#lld-grove" transform="translate(0 443) scale(1.9)"/><use href="#lld-grove" x="205" y="600"/>
                <use href="#lld-grove" transform="translate(1175 461) scale(2.3)"/><use href="#lld-grove" x="1000" y="611"/>
                <path d="M0 571Q161 570 289 683T733 797Q976 716 1185 591L1440 561V880H0Z"/>
            </g>
            <g fill="#235571">
                <use href="#lld-grove" transform="translate(0 412) scale(2.7)"/><use href="#lld-grove" x="290" y="680"/>
                <use href="#lld-grove" transform="translate(1200 441) scale(2.45)"/><use href="#lld-grove" x="1050" y="650"/>
                <path d="M0 634Q135 586 340 752T809 830Q1085 713 1440 602V880H0Z"/>
            </g>
            <path fill="#163e5c" d="M0 689Q347 841 533 810T967 829Q1050 848 1440 695V880H0Z"/>
        </svg>`;

    const colors = [
        ['#caffe7', '#37e4ad', '#03a28c', '#17577e'],
        ['#ffe3fc', '#e29aff', '#9757df', '#53479e'],
        ['#fff0a3', '#ffb637', '#f36a37', '#a03e61'],
        ['#daffff', '#68dfff', '#349dec', '#3c48a9']
    ];

    function dragon(index) {
        const [light, base, shade, dark] = colors[index];
        const id = 'lld-' + index;
        // Gradients are local to each hatchling. The same illustration leaves
        // its nest and joins the flock, including its blinking eyes and wings.
        return `
        <svg class="ll-dragon__art" viewBox="0 0 240 224" aria-hidden="true">
            <defs>
                <radialGradient id="${id}-gem" cx=".34" cy=".19" r=".81">
                    <stop stop-color="${light}"/><stop offset=".31" stop-color="${base}"/>
                    <stop offset=".8" stop-color="${shade}"/><stop offset="1" stop-color="${dark}"/>
                </radialGradient>
                <radialGradient id="${id}-shell" href="#${id}-gem" gradientUnits="userSpaceOnUse" cx="94" cy="58" r="116"/>
                <linearGradient id="${id}-gold" x2=".15" y2="1">
                    <stop stop-color="#fffec6"/><stop offset=".55" stop-color="#ffc951"/><stop offset="1" stop-color="#e27930"/>
                </linearGradient>
                <linearGradient id="${id}-rock" x2=".89" y2=".53">
                    <stop stop-color="#bd7785"/><stop offset=".35" stop-color="#774f75"/><stop offset=".8" stop-color="#523e69"/><stop offset="1" stop-color="#322f59"/>
                </linearGradient>
                <linearGradient id="${id}-grass" x2="0" y2="1">
                    <stop stop-color="#e5f888"/><stop offset=".62" stop-color="#86d749"/><stop offset="1" stop-color="#309575"/>
                </linearGradient>
                <g id="${id}-wing">
                    <path d="M82 105Q57 63 16 71Q34 81 17 108Q40 103 38 125Q56 110 67 136L87 131Z" fill="url(#${id}-gold)" stroke="${dark}" stroke-width="4"/>
                    <path d="M82 112Q56 77 19 72Q64 57 88 104Z" fill="${base}"/>
                    <path d="M65 88Q46 79 18 106M69 92Q49 91 39 123" fill="none" stroke="#dd743e" stroke-width="3"/>
                </g>
                <g id="${id}-eye">
                    <ellipse rx="14" ry="18" fill="#fff"/><ellipse cx="1" cy="-1" rx="12" ry="16" fill="#1b2340"/>
                    <path fill="#4868a5" d="M-8 7Q0 12 10 6Q1 22-8 7"/>
                    <circle cx="-3" cy="-7" r="5" fill="white"/><circle cx="5" cy="1" r="2.5" fill="white"/>
                </g>
                <path id="${id}-bottom" d="M57 85 77 106 91 82 116 107 139 86 161 108 183 84Q198 166 120 171Q43 166 57 85Z"/>
                <path id="${id}-top" d="M57 85C74-15 165-15 183 84L161 108 139 86 116 107 91 82 77 106Z"/>
            </defs>
            <g class="ll-dragon__isle">
                <path d="M25 162 51 198 78 195 95 211 124 205 146 220 164 206 192 201 216 162Z" fill="url(#${id}-rock)"/>
                <path d="M41 176 51 198 79 194 61 173M78 195 95 211 101 188M124 205 145 220 159 186Z" fill="#362f5a" opacity=".62"/>
                <path d="M55 182 51 198 76 194 65 186M112 184 127 205 141 189" fill="#a66888"/>
                <path d="M18 153Q35 131 118 133T222 153Q223 174 206 170Q193 194 162 181Q146 202 127 185Q94 199 84 182Q54 189 49 174Q14 179 18 153Z" fill="#1b7569"/>
                <path d="M17 151Q33 130 106 131T221 148Q224 171 203 165Q183 185 159 174Q148 189 118 177Q92 194 79 173Q50 182 45 167Q23 174 17 151Z" fill="url(#${id}-grass)"/>
                <path d="M52 156Q7 157 10 120Q33 122 45 142Q34 117 49 106Q63 126 52 156M187 158Q193 119 225 119Q222 141 201 149Q221 138 236 147Q227 166 187 158" fill="url(#${id}-grass)" stroke="#329776" stroke-width="2"/>
                <g fill="#fff1b2"><circle cx="32" cy="154" r="5"/><circle cx="42" cy="160" r="3"/><circle cx="200" cy="151" r="4"/><circle cx="176" cy="172" r="3"/></g>
                <ellipse cx="120" cy="154" rx="76" ry="21" fill="#305948" opacity=".6"/>
                <ellipse cx="120" cy="147" rx="75" ry="24" fill="#734055" stroke="#ba6741" stroke-width="7"/>
                <path d="M46 139Q80 114 174 132M192 142Q147 115 68 136" fill="none" stroke="#ffbd50" stroke-width="5"/>
            </g>
            <g class="ll-dragon__baby">
                <g class="ll-dragon__wings">
                    <use href="#${id}-wing"/><use href="#${id}-wing" transform="translate(240 0) scale(-1 1)"/>
                </g>
                <path d="M124 148Q173 162 197 118Q205 164 150 166Z" fill="url(#${id}-gem)" stroke="${dark}" stroke-width="3"/>
                <ellipse cx="120" cy="128" rx="39" ry="36" fill="url(#${id}-gem)" stroke="${dark}" stroke-width="3"/>
                <ellipse cx="120" cy="136" rx="25" ry="26" fill="url(#${id}-gold)"/>
                <path d="M96 132Q120 142 144 132M98 144Q120 154 142 144" fill="none" stroke="#df8542" stroke-width="3"/>
                <g fill="url(#${id}-gem)" stroke="${dark}" stroke-width="3">
                    <ellipse cx="89" cy="151" rx="18" ry="13"/><ellipse cx="151" cy="151" rx="18" ry="13"/>
                    <path d="M87 108Q75 134 94 134Q106 133 102 112M153 108Q165 134 146 134Q134 133 138 112"/>
                </g>
                <g class="ll-dragon__head">
                    <path d="M92 42Q65 31 71 6Q90 18 103 18L101 38M148 42Q175 31 169 6Q150 18 137 18L139 38M109 23 119 4 134 26" fill="url(#${id}-gold)" stroke="${dark}" stroke-width="3"/>
                    <path d="M79 55Q61 33 42 43Q41 67 68 72M161 55Q179 33 198 43Q199 67 172 72" fill="${base}" stroke="${dark}" stroke-width="4"/>
                    <path d="M77 55 50 48Q53 62 74 65M163 55 190 48Q187 62 166 65" fill="${shade}"/>
                    <path d="M120 19Q70 20 65 67Q52 88 74 104Q119 132 166 104Q188 88 175 67Q170 20 120 19Z" fill="url(#${id}-gem)" stroke="${dark}" stroke-width="3"/>
                    <path d="M84 44Q94 33 103 34M137 34Q150 34 156 44" fill="none" stroke="${dark}" stroke-width="4" stroke-linecap="round"/>
                    <g class="ll-dragon__eyes"><use href="#${id}-eye" x="90" y="66"/><use href="#${id}-eye" x="150" y="66"/></g>
                    <g fill="#ff96a1"><ellipse cx="78" cy="86" rx="10" ry="5"/><ellipse cx="162" cy="86" rx="10" ry="5"/></g>
                    <ellipse cx="120" cy="93" rx="35" ry="22" fill="${light}"/>
                    <g fill="${dark}"><circle cx="110" cy="86" r="3.5"/><circle cx="130" cy="86" r="3.5"/></g>
                    <path d="M99 94Q119 101 141 94Q120 129 99 94Z" fill="#632a52"/>
                    <path d="M109 105Q119 98 131 105Q120 115 109 105Z" fill="#ff758a"/>
                    <path d="M104 96 111 97 108 103M136 96 129 97 132 103" fill="white"/>
                    <path d="M114 34 120 26 126 34 120 44Z" fill="url(#${id}-gold)"/>
                </g>
            </g>
            <g class="ll-dragon__shell">
                <g class="ll-dragon__cap">
                    <use href="#${id}-top" fill="url(#${id}-shell)" stroke="url(#${id}-shell)" stroke-width="2"/>
                    <path d="M79 61Q87 36 108 29" fill="none" stroke="white" stroke-width="9" stroke-linecap="round" opacity=".7"/>
                    <g fill="${dark}" opacity=".42"><ellipse cx="149" cy="59" rx="14" ry="16"/><circle cx="124" cy="42" r="7"/><ellipse cx="87" cy="78" rx="12" ry="8"/></g>
                    <path d="M107 70 114 57 121 70 114 82Z" fill="url(#${id}-gold)"/>
                </g>
                <use href="#${id}-bottom" fill="url(#${id}-shell)"/>
                <g fill="${dark}" opacity=".45"><circle cx="84" cy="123" r="12"/><ellipse cx="159" cy="125" rx="15" ry="12"/><circle cx="133" cy="139" r="8"/></g>
                <circle cx="105" cy="133" r="6" fill="#fff5b7"/><circle cx="167" cy="115" r="4" fill="#fff5b7"/>
                <path class="ll-dragon__crack" d="M57 85 77 106 91 82 116 107 139 86 161 108 183 84M116 107 108 116 122 125" fill="none" stroke="#563d63" stroke-width="6" stroke-linejoin="round"/>
            </g>
            <g class="ll-dragon__straw" fill="none" stroke-linecap="round">
                <path d="M49 147Q109 175 191 147Q144 192 49 147Z" fill="#a04e3d" stroke="#9b523f" stroke-width="10"/>
                <path d="M50 144Q123 173 176 153M193 143Q136 174 71 159M85 167Q110 176 154 167" stroke="#fda84a" stroke-width="5"/>
                <path d="M58 145 87 158M137 165 180 145M101 166 125 157" stroke="#ffe686" stroke-width="4"/>
            </g>
        </svg>`;
    }

    function shuffled(list) {
        const items = list.slice();
        for (let i = items.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [items[i], items[j]] = [items[j], items[i]];
        }
        return items;
    }

    // All introduced words remain answer options, even after hatching. Check
    // every pair against the launcher's recording and image exclusions.
    function plan(words, size, canPair) {
        const pool = shuffled(words.filter(word => word.audio && word.image));
        let best = [];
        for (const first of pool.slice(0, 12)) {
            const group = [first];
            for (const word of pool) {
                if (group.every(other => other.id !== word.id && other.audio !== word.audio
                    && other.image !== word.image && canPair(other, word))) {
                    group.push(word);
                    if (group.length === size) return group;
                }
            }
            if (group.length > best.length) best = group;
        }
        return best;
    }

    function open({words, canPair, text, onClose, roundSize}) {
        const size = Math.min(4, Math.max(2, Math.floor(Number(roundSize)) || 4));
        const dialog = document.createElement('dialog');
        const controller = new AbortController();
        const previous = document.activeElement;
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        dialog.className = 'll-dragon';
        dialog.setAttribute('aria-label',text.title);
        dialog.innerHTML = valley + `
            <div class="ll-dragon__glitter" aria-hidden="true"></div>
            <div class="ll-dragon__bar">
                <button type="button" data-dragon-sound aria-pressed="true"></button>
                <button type="button" data-dragon-audio disabled></button>
                <button type="button" data-dragon-close></button>
            </div>
            <div class="ll-dragon__board"></div>
            <div class="ll-dragon__progress" role="progressbar" aria-valuemin="0"></div>
            <div class="ll-dragon__notice">
                <strong role="status"></strong>
                <button type="button" data-dragon-again hidden></button>
            </div>
            <audio></audio>`;
        const get = selector => dialog.querySelector(selector);
        const exit = get('[data-dragon-close]'), listen = get('[data-dragon-audio]');
        const sound = get('[data-dragon-sound]'), again = get('[data-dragon-again]');
        const progress = get('[role="progressbar"]'), board = get('.ll-dragon__board');
        const status = get('[role="status"]'), notice = get('.ll-dragon__notice');
        const audio = get('audio');
        let eggs, target, soundContext, soundOn = true, closed = false;
        let timer, mediaTimeout, playback = 0, resume;

        function button(el, key, label = text[key]) {
            el.innerHTML = icon(key);
            el.title = label;
            el.setAttribute('aria-label',label);
        }
        button(exit, 'close');
        button(sound, 'sound');
        button(listen, 'replayAudio');
        progress.setAttribute('aria-label',text.progress);
        get('.ll-dragon__glitter').innerHTML = Array.from({length:24}, (_,i) =>
            `<i style="left:${(i*41+4)%100}%;top:${(i*37+12)%100}%;animation-delay:-${i*.27}s"></i>`
        ).join('');

        function after(ms, next) {
            clearTimeout(timer);
            timer = setTimeout(() => { if (!closed) next(); }, ms);
        }
        function state(name) {
            dialog.dataset.state = name;
            listen.disabled = name !== 'ready';
            for (const egg of eggs) egg.el.disabled = name !== 'ready' || egg.missed;
        }
        function effect(notes, interval = .095) {
            if (!soundOn || closed || !window.AudioContext) return;
            try {
                const ctx = soundContext || (soundContext = new AudioContext());
                if (ctx.state === 'suspended') ctx.resume().catch(() => {});
                notes.forEach((note, i) => {
                    const voice = ctx.createOscillator(), volume = ctx.createGain();
                    const time = ctx.currentTime + i * interval;
                    voice.type = 'sine';
                    voice.frequency.setValueAtTime(note, time);
                    voice.frequency.exponentialRampToValueAtTime(note * 1.05, time + .15);
                    volume.gain.setValueAtTime(0, time);
                    volume.gain.linearRampToValueAtTime(.13, time + .015);
                    volume.gain.exponentialRampToValueAtTime(.001, time + .28);
                    voice.connect(volume).connect(ctx.destination);
                    voice.start(time);
                    voice.stop(time + .3);
                });
            } catch (_) { /* Keep the recorded vocabulary playable without effects. */ }
        }
        function stop() {
            ++playback;
            clearTimeout(mediaTimeout);
            audio.onended = audio.onerror = null;
            audio.pause();
            listen.classList.remove('playing','waiting');
            resume = null;
        }
        function message(key, action) {
            notice.hidden = false;
            status.textContent = text[key];
            again.hidden = !action;
            if (action) {
                button(again, 'again', text[action]);
                again.focus({preventScroll:true});
            }
        }
        function fail() {
            stop();
            state('error');
            message('error','retry');
        }
        function play(url, done, fallback) {
            stop();
            const id = playback;
            const failed = err => {
                if (id !== playback || closed) return;
                stop();
                if (err?.name === 'NotAllowedError') {
                    listen.disabled = false;
                    button(listen, 'play', text.replayAudio);
                    listen.classList.add('waiting');
                    resume = () => play(url, done, fallback);
                } else if (fallback && fallback !== url) {
                    play(fallback, () => done(true));
                } else {
                    fail();
                }
            };
            button(listen, 'replayAudio');
            listen.disabled = true;
            listen.classList.add('playing');
            mediaTimeout = setTimeout(failed, 16000);
            audio.onended = () => {
                if (closed || id !== playback) return;
                stop();
                if (done) done();
            };
            audio.onerror = failed;
            if (audio.getAttribute('src') !== url) audio.src = url;
            audio.currentTime = 0;
            audio.play().then(() => {
                if (!closed && id === playback && !done) state('ready');
            }).catch(failed);
        }

        function makeEgg(word, i) {
            const el = document.createElement('button');
            el.type = 'button';
            el.className = 'll-dragon__egg';
            el.dataset.dragonEgg = i;
            el.dataset.wordId = word.id;
            el.dataset.stage = '0';
            el.style.setProperty('--delay', i * -.47 + 's');
            el.style.setProperty('--tint', colors[i][1]);
            el.setAttribute('aria-label', word.label || text.title + ' ' + (i + 1));
            el.innerHTML = '<span class="ll-dragon__picture"><img alt="" draggable="false"></span>'
                + dragon(i) + '<span class="ll-dragon__burst" aria-hidden="true">'
                + Array.from({length:10}, (_,j) => `<i style="--angle:${j * 36}deg"></i>`).join('') + '</span>';
            const img = el.querySelector('img');
            img.src = word.image;
            el.hidden = true;
            el.disabled = true;
            board.appendChild(el);
            const egg = {el, word, img, hits:0, missed:false};
            el.onclick = () => choose(egg);
            return egg;
        }

        function announce(egg, done) {
            state('intro');
            egg.el.hidden = false;
            board.dataset.count = eggs.filter(item => !item.el.hidden).length;
            egg.el.classList.add('introducing');
            const {intro, audio} = egg.word;
            after(280, () => play(intro || audio, usedFallback => {
                const finish = () => after(450, () => {
                    egg.el.classList.remove('introducing');
                    done();
                });
                if (!usedFallback && intro && intro !== audio) after(220, () => play(audio, finish));
                else finish();
            }, audio));
        }
        function ask() {
            state('prompt');
            after(340, () => play(target.word.audio));
        }
        function next(justIntroduced = false) {
            const active = eggs.filter(egg => !egg.el.hidden);
            // Start with a pair, then introduce one new word only when each
            // active picture has been recalled at least once.
            if (active.length < eggs.length && active.every(egg => egg.hits > 0)) {
                announce(eggs[active.length], () => next(true));
                return;
            }
            const options = active.filter(egg => egg.hits < 3 && egg !== target);
            if (!options.length) {
                state('flying');
                effect([523,659,784,1047,988,1175,1568], .15);
                after(reduced ? 300 : 1950, () => {
                    state('won');
                    message('win','again');
                });
                return;
            }
            // Mix a familiar word in after an introduction, so learners cannot
            // simply tap the newest picture. Otherwise favor the least practiced.
            const lowest = Math.min(...options.map(egg => egg.hits));
            const candidates = options.filter(egg => justIntroduced ? egg.hits < 2 : egg.hits === lowest);
            target = candidates[Math.floor(Math.random() * candidates.length)];
            ask();
        }
        function choose(egg) {
            if (closed || dialog.dataset.state !== 'ready' || egg.el.hidden || egg.missed) return;
            stop();
            state('feedback');
            if (egg !== target) {
                egg.missed = true;
                egg.el.classList.add('missed');
                effect([274,183]);
                after(500, ask);
                return;
            }
            egg.el.dataset.stage = ++egg.hits;
            egg.el.classList.add('reward');
            effect(egg.hits === 3 ? [659,831,988,1319] : [523,784]);
            const hatched = eggs.filter(item => item.hits === 3).length;
            progress.setAttribute('aria-valuenow',hatched);
            progress.children[eggs.indexOf(egg)].classList.toggle('hatched',egg.hits === 3);
            after(egg.hits === 3 ? 1220 : 780, () => {
                egg.el.classList.remove('reward');
                eggs.forEach(item => {
                    item.missed = false;
                    item.el.classList.remove('missed');
                });
                next();
            });
        }

        async function start() {
            stop();
            target = null;
            board.replaceChildren();
            eggs = plan(words, size, canPair).map(makeEgg);
            state('loading');
            message('loading');
            progress.setAttribute('aria-valuemax',eggs.length);
            progress.setAttribute('aria-valuenow',0);
            progress.innerHTML = icon('egg').repeat(eggs.length);
            if (eggs.length < 2) return fail();
            try {
                await Promise.race([
                    Promise.all(eggs.map(egg => egg.img.decode())),
                    new Promise((_, reject) => { timer = setTimeout(reject, 12000); })
                ]);
            } catch (_) {
                if (!closed) fail();
                return;
            } finally {
                clearTimeout(timer);
            }
            if (closed) return;
            notice.hidden = true;
            announce(eggs[0], () => announce(eggs[1], next));
        }
        function close() {
            if (closed) return;
            closed = true;
            controller.abort();
            stop();
            clearTimeout(timer);
            audio.removeAttribute('src');
            audio.load();
            soundContext?.close().catch(() => {});
            dialog.close();
            dialog.remove();
            previous?.focus({preventScroll:true});
            onClose();
        }
        listen.onclick = () => {
            if (resume) resume();
            else if (dialog.dataset.state === 'ready') play(target.word.audio);
        };
        sound.onclick = () => {
            soundOn = !soundOn;
            sound.setAttribute('aria-pressed', String(soundOn));
            if (soundOn) effect([659,988]);
            else soundContext?.suspend().catch(() => {});
        };
        again.onclick = start;
        exit.onclick = close;
        dialog.addEventListener('cancel', e => { e.preventDefault(); close(); });
        document.addEventListener('keydown', e => {
            if (dialog.open && !e.defaultPrevented && !e.repeat && !e.ctrlKey && !e.metaKey && !e.altKey && /^[1-4]$/.test(e.key)) {
                const egg = eggs[Number(e.key) - 1];
                if (egg) choose(egg);
            }
        }, {signal:controller.signal});
        document.body.appendChild(dialog);
        dialog.showModal();
        start();
        return close;
    }
    window.LLDragonHatchery = {open};
})();
