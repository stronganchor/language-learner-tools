(() => {
    'use strict';

    const icons = {
        close: '<path d="M5 5l14 14M19 5L5 19"/>',
        check: '<path d="M4 12l5 5L20 6"/>',
        streak: '<path d="M11 2c2 6-7 7-7 13a8 8 0 0 0 16 0c0-5-3-9-9-13Z"/><path d="M9 21c-2-4 1-6 4-9 0 3 5 5 2 9"/>',
        play: '<path fill="currentColor" d="M6 4v16l13-8Z"/>',
        pause: '<path stroke-width="4" d="M8 5v14M16 5v14"/>',
        end: '<rect x="5" y="5" width="14" height="14" rx="2" fill="currentColor"/>',
        timed: '<circle cx="12" cy="14" r="8"/><path d="M10 2h4M12 10v4l3 1M18 8l2-2"/>',
        endless: '<path d="M12 12C7 4 2 6 2 12s5 8 10 0 10-6 10 0-5 8-10 0Z"/>'
    };

    function icon(key) {
        return '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            + 'stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round">' + icons[key] + '</svg>';
    }

    function mount(text, onClose) {
        const root = document.createElement('dialog');
        root.id = 'll-wordrush';
        root.setAttribute('aria-label', text.title);
        root.setAttribute('aria-describedby', 'wr-instructions');
        root.innerHTML = `
            <section class="game">
                <header>
                    <div class="brand" aria-hidden="true"><span class="mark"></span><span class="name"></span></div>
                    <div class="ready meta" id="wr-lang"></div>
                    <div class="live digits" hidden>
                        <span class="num" role="img" data-label="correct">${icon('check')}<b id="wr-hits">0</b></span>
                        <span class="num" role="img" data-label="streak">${icon('streak')}<b id="wr-streak">0</b></span>
                        <span class="num" role="timer" id="wr-clock">1:00</span>
                        <button type="button" class="pause" id="wr-stop" data-label="pause">${icon('pause')}</button>
                    </div>
                    <button type="button" class="wr-close" id="wr-close" data-label="back">${icon('close')}</button>
                </header>
                <div class="field">
                    <p id="wr-instructions" data-copy="instructions"></p>
                    <canvas aria-hidden="true"></canvas>
                    <div class="lanes" role="group" data-label="instructions"></div>
                    <div class="banner" hidden></div>
                    <div class="sheet">
                        <div class="recap">
                            <div class="meta" id="wr-caption"></div>
                            <h2 id="wr-result" data-copy="loading"></h2>
                            <div id="wr-detail"></div>
                            <div class="review" hidden>
                                <div class="meta" id="wr-review-heading"></div>
                                <div id="wr-review"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <footer>
                    <div class="ready controls">
                        <div class="switch" role="group" data-label="length">
                            <button type="button" aria-pressed="true" id="wr-timed">${icon('timed')}<span data-copy="timed"></span></button>
                            <button type="button" aria-pressed="false" id="wr-free">${icon('endless')}<span data-copy="endless"></span></button>
                        </div>
                        <button type="button" class="go" id="wr-start" disabled>${icon('play')}<span data-copy="play"></span></button>
                    </div>
                    <div class="live controls" hidden>
                        <div class="open">
                            <span class="wave" aria-hidden="true"></span>
                            <div class="dots" role="img" data-label="pending"></div>
                        </div>
                        <div class="meta pace"><span id="wr-gear" data-copy="pace"></span><span class="meter" aria-hidden="true"></span></div>
                    </div>
                    <div class="paused controls" hidden>
                        <button type="button" class="end" id="wr-end">${icon('end')}<span data-copy="end"></span></button>
                        <button type="button" class="go" id="wr-resume">${icon('play')}<span data-copy="resume"></span></button>
                    </div>
                </footer>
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
        // Leave Enter available for starting play rather than activating Close while loading.
        root.focus({preventScroll: true});
        return root;
    }

    window.LLWordRushUI = { mount };
})();
