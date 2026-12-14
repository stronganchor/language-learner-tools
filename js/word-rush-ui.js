(() => {
    'use strict';

    const icons = {
        close: '<path d="M5 5l14 14M19 5L5 19"/>',
        streak: '<path d="M11 2c2 6-7 7-7 13a8 8 0 0 0 16 0c0-5-3-9-9-13Z"/><path d="M9 21c-2-4 1-6 4-9 0 3 5 5 2 9"/>',
        play: '<path fill="currentColor" d="M6 4v16l13-8Z"/>',
        pause: '<path stroke-width="4" d="M8 5v14M16 5v14"/>',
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
                    <button type="button" class="go" id="wr-start" hidden>${icon('play')}<span data-copy="play"></span></button>
                    <div class="digits" hidden>
                        <span class="num" role="img" data-label="correct"><span class="wr-gold" aria-hidden="true"></span><b id="wr-hits">0</b></span>
                        <span class="num" role="img" data-label="streak">${icon('streak')}<b id="wr-streak">0</b></span>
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
                            <h2 id="wr-result" data-copy="loading"></h2>
                            <button type="button" class="go" id="wr-resume" data-label="resume" hidden>${icon('play')}</button>
                            <div id="wr-detail"></div>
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

    window.LLWordRushUI = { mount };
})();
