(function () {
    'use strict';

    const cfg = window.llWordsetPageData;
    const page = document.querySelector('[data-ll-wordset-page]');
    if (page && cfg?.view === 'games') {
        window.LLWordsetGames?.init(page, cfg);
    }
})();
