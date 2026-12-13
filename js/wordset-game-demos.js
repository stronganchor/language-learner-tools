(() => {
    'use strict';
    const section = document.querySelector('[data-ll-game-demos]');
    const grid = section?.querySelector('.ll-wordset-games-catalog');
    const config = window.LLToolsGameDemos;
    if (!grid || !config) return;
    const say = grid.querySelector('[data-ll-demo-card="do-what-i-say"]');

    // Reuse only the authorized adventure link and its localized artwork.
    const adventure = section.closest('[data-ll-wordset-games-root]')?.querySelector('a[data-zo-adventure]');
    const picture = adventure?.querySelector('img');
    const title = adventure?.querySelector('strong')?.textContent;
    if (picture && title) {
        const card = document.createElement('article');
        card.className = 'll-wordset-game-card is-launchable';
        card.dataset.llDemoCard = 'adventure';
        card.innerHTML = `
            <div class="ll-wordset-game-card__preview"></div>
            <div class="ll-wordset-game-card__body"><h3 class="ll-wordset-game-card__title"></h3></div>
            <div class="ll-wordset-game-card__actions"></div>`;
        card.querySelector('.ll-wordset-game-card__preview').append(picture);
        card.querySelector('.ll-wordset-game-card__title').textContent = title;
        adventure.className = 'll-wordset-game-card__launch';
        adventure.textContent = config.text.play;
        adventure.setAttribute('aria-label', config.text.play + ' ' + title);
        card.querySelector('.ll-wordset-game-card__actions').append(adventure);
        if (say) say.after(card);
        else grid.prepend(card);
    }
    section.hidden = !grid.childElementCount;

    const play = say?.querySelector('[data-ll-demo-play]');
    if (!play || !config.say) return;
    if (typeof window.LLDoWhatISay?.open !== 'function') {
        play.disabled = true;
        play.textContent = config.say.text.error;
        play.removeAttribute('aria-label');
        return;
    }
    function launch() {
        window.LLDoWhatISay.open({
            ...config.say,
            onClose() { play.focus({preventScroll: true}); }
        });
    }
    say.addEventListener('click', launch);

    // The private shortcut is never a catalog or progress request.
    const url = new URL(window.location.href);
    const handoff = new URLSearchParams(url.hash.slice(1));
    if (url.searchParams.get('ll_demo') === 'do-what-i-say' && !url.searchParams.has('ll_game')
        && !handoff.has('ll_game') && !handoff.has('ll_level_game')) {
        url.searchParams.delete('ll_demo');
        window.history.replaceState(window.history.state, '', url.href);
        launch();
    }
})();
