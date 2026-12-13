(() => {
    'use strict';
    const section = document.querySelector('[data-ll-game-demos]');
    const config = window.LLToolsGameDemos;
    if (!section || !config) return;

    // The site supplies its private adventure as a separate featured link.
    // Reuse the authorized URL, localized title and private artwork in the demo grid.
    const adventure = section.closest('[data-ll-wordset-games-root]')?.querySelector('a[data-zo-adventure]');
    const after = section.querySelector('[data-ll-demo-card="dragon-hatchery"]');
    const picture = adventure?.querySelector('img');
    const title = adventure?.querySelector('strong')?.textContent;
    if (after && picture && title) {
        const card = after.cloneNode(true);
        card.dataset.llDemoCard = 'adventure';
        card.querySelector('img').replaceWith(picture);
        card.querySelector('.ll-wordset-game-card__title').textContent = title;
        adventure.className = 'll-wordset-game-card__launch';
        adventure.textContent = config.text.play;
        adventure.setAttribute('aria-label', config.text.play + ' ' + title);
        card.querySelector('[data-ll-demo-play]').replaceWith(adventure);
        after.after(card);
    }

    function canPair(a, b) {
        const rules = window.LLToolsOptionConflicts;
        return a.id !== b.id && a.audio !== b.audio
            && Number(a.similar_word_id) !== b.id && Number(b.similar_word_id) !== a.id
            && (!a.question || a.question !== b.question)
            && ['isolation', 'question'].every(promptRecordingType =>
                !rules.wordsConflictForOptions(a, b, {imageOptions: true, promptRecordingType}))
            && !a.audio_files.some(clip => rules.promptAudioBlocksOption(clip, b, true))
            && !b.audio_files.some(clip => rules.promptAudioBlocksOption(clip, a, true));
    }

    let close = null;
    function launch(card) {
        if (close) return;
        const slug = card.dataset.llDemoCard;
        const monsters = slug === 'hungry-monsters';
        const game = monsters ? window.LLHungryMonsters : window.LLDragonHatchery;
        const {text, assets} = config;
        const words = monsters ? config.words : (config.dragonWords || config.words);
        close = game.open({
            words, assets, canPair, roundSize: monsters ? 6 : 4,
            text: {...text, title: text[slug], win: monsters ? text.winMonsters : text.winDragon},
            onClose() {
                close = null;
                card.querySelector('[data-ll-demo-play]').focus({preventScroll: true});
            },
        });
    }

    for (const button of section.querySelectorAll('[data-ll-demo-play]')) {
        const card = button.closest('[data-ll-demo-card]');
        card.addEventListener('click', () => launch(card));
        const requested = new URLSearchParams(location.search).get('ll_game');
        if (requested === card.dataset.llDemoCard) launch(card);
    }
    window.addEventListener('pagehide', () => close?.());
})();
