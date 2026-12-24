(() => {
    'use strict';
    const card = document.querySelector('[data-ll-family-tree-card]');
    const play = card?.querySelector('[data-ll-family-tree-play]');
    if (!play) return;
    const options = window.LLToolsFamilyTree;
    const game = window.LLFamilyTree;
    if (!options || typeof game?.open !== 'function') {
        play.disabled = true;
        return;
    }
    const launch = () => game.open({
        ...options,
        onClose() { play.focus({preventScroll: true}); }
    });
    card.addEventListener('click', launch);

    // Keep links from the original preview working without taking over another game.
    const url = new URL(window.location.href);
    const handoff = new URLSearchParams(url.hash.slice(1));
    if (handoff.has('ll_level_game') || handoff.has('ll_game')) return;
    const slug = url.searchParams.get('ll_game') ?? url.searchParams.get('ll_demo');
    if (slug !== 'family-tree') return;
    url.searchParams.delete('ll_game');
    url.searchParams.delete('ll_demo');
    window.history.replaceState(window.history.state, '', url.href);
    launch();
})();
