/* Reader-only Zazaki on mixed-language pages and the separate Atlas plugin. */
(function () {
    'use strict';

    const alphabet = window.LLZazaki;
    if (!alphabet?.isBedirxan()) return;

    function mark(node) {
        if (node.closest('[data-ll-zza], [contenteditable], .ll-ipa, .ll-phon-ipa, .zda-ipa')
            || node.querySelector('[data-ll-zza], input, textarea, select, audio, [contenteditable]')) return;
        node.setAttribute('data-ll-zza', '');
        alphabet.project(node);
    }

    function projectArticle() {
        // Only known modern examples. Other <em> elements can be Turkish or
        // a discussion of the original spelling and must remain verbatim.
        document.querySelectorAll([
            '.ll-ezafe-paradigm tbody td > em',
            '.ll-ezafe-double-raising tbody td > em',
            '.ll-ezafe-example-table .ll-interlinear-shortcode__token-row--word td',
            '.ll-ezafe-example-table .ll-interlinear-shortcode__token-row--morph td',
            '.ll-ezafe-example-table .ll-interlinear-shortcode__token-row--lemma td',
            '.ll-ezafe-example-table .ll-interlinear-shortcode__sentence td',
        ].join(',')).forEach(mark);
    }

    function projectAtlas(root) {
        // Historical collections, editing, and research classification use
        // the original orthography, even when hosted in the same installation.
        const config = root.querySelector(':scope > script.zda-config');
        let cfg;
        try {
            cfg = config ? JSON.parse(config.textContent) : window.ZDA;
        } catch (error) {
            return;
        }
        if (cfg?.project?.dataset_id !== 'zazaki-survey' || cfg.review_mode || cfg.collection_id) return;

        const selectors = [
            '.zda-pronunciation-text > .zda-form',
            '.zda-alternative > strong',
            '.zda-pronunciation-group .zda-group-heading h4',
            '.zda-legend > span > i + b',
            '.zda-form-cell',
            '.zda-map-form-segment[data-map-form]',
        ].join(',');

        function apply(node) {
            // Keep data-map-form, group keys, colors, locations and the API
            // untouched. A map segment can instead show a feature label.
            if (node.hasAttribute('data-map-form') && node.textContent !== node.dataset.mapForm) return;
            if (node.classList.contains('zda-form')
                && !node.closest('.zda-pronunciation')?.querySelector('[data-play-recording], .zda-ipa')) return;
            mark(node);
        }

        function visit(element) {
            if (element.matches(selectors)) apply(element);
            element.querySelectorAll(selectors).forEach(apply);
        }

        visit(root);
        // The Atlas replaces map labels and response cards when browsing.
        // Restrict observations to this instance rather than the whole page.
        new MutationObserver(records => {
            for (const record of records) {
                for (const node of record.addedNodes) {
                    if (node.nodeType === Node.ELEMENT_NODE && root.contains(node)) visit(node);
                }
            }
        }).observe(root, { childList: true, subtree: true });
    }

    function start() {
        projectArticle();
        document.querySelectorAll('[data-zda-root]:not([data-collection]), #zda-app:not([data-collection])').forEach(projectAtlas);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
}());
