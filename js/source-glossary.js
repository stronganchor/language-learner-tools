(() => {
    'use strict';
    const size = 12;
    const fold = text => text.normalize('NFD').toLowerCase().replace(/\p{M}/gu, '')
        .replace(/ı/g, 'i').replace(/[‘’ʼʿʾ']/g, '').replace(/\s+/g, ' ').trim();
    function element(tag, text, className) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    function card(root, row) {
        const article = element('article', '', 'll-sg__card');
        const heading = element('h3');
        const word = element('a', row.ortho);
        const url = new URL(root.dataset.dictionary);
        url.searchParams.set('ll_dictionary_entry', row.id);
        word.href = url.href;
        word.lang = 'zza';
        word.setAttribute('data-ll-zza', '');
        const reference = root.dataset.page + ' ' + row.page;
        heading.append(word, element('small', reference));
        const original = element('div', row.lerch, 'll-sg__original');
        original.lang = 'zza';
        original.setAttribute('data-ll-zza-skip', '');
        const meaning = element('div', row[root.dataset.lang]);
        meaning.lang = root.dataset.lang;
        const full = element('a', '', 'll-sg__scan');
        full.href = root.dataset.base + row.row + '.png';
        full.target = '_blank';
        full.rel = 'noopener noreferrer';
        const img = element('img');
        img.alt = row.lerch + ' · ' + reference;
        img.width = row.width;
        img.height = row.height;
        img.loading = 'lazy';
        img.decoding = 'async';
        img.src = full.href;
        full.append(img);
        article.append(heading, original, meaning, full);
        return article;
    }
    async function browse(root) {
        const response = await fetch(root.dataset.base + 'entries.json', {credentials: 'omit'});
        if (!response.ok) throw new Error('Glossary unavailable');
        const rows = await response.json();
        if (!Array.isArray(rows) || !rows.length || rows.some(row =>
            !Number.isSafeInteger(row.id) || row.id <= 0 || !/^[a-zA-Z0-9_-]+$/.test(row.row)
            || !Number.isInteger(row.page) || !row.ortho || !row.lerch || !row[root.dataset.lang])) return;
        const search = root.querySelector('input');
        const pages = root.querySelector('select');
        const status = root.querySelector('[role=status]');
        const list = root.querySelector('.ll-sg__results');
        const nav = root.querySelector('.ll-sg__nav');
        const index = rows.map(row => fold([row.ortho, window.LLZazaki?.display(row.ortho),
            row.lerch, row.tr, row.en, row.de].join(' ')));
        for (const page of new Set(rows.map(r => r.page))) {
            pages.add(new Option(root.dataset.page + ' ' + page, String(page)));
        }
        let offset = 0;
        let results = rows;
        function render() {
            const end = Math.min(results.length, offset + size);
            status.textContent = end ? (offset + 1) + '–' + end + ' / ' + results.length : root.dataset.empty;
            list.replaceChildren(...results.slice(offset, end).map(row => card(root, row)));
            nav.hidden = results.length <= size;
            nav.querySelector('span').textContent = (offset / size + 1) + ' / ' + Math.ceil(results.length / size);
            nav.querySelector('[data-step="-1"]').disabled = !offset;
            nav.querySelector('[data-step="1"]').disabled = end >= results.length;
        }
        function filter() {
            const query = fold(search.value);
            results = rows.filter((row, i) => (!pages.value || row.page === Number(pages.value)) && index[i].includes(query));
            offset = 0;
            render();
        }
        search.addEventListener('input', filter);
        pages.addEventListener('change', filter);
        nav.querySelectorAll('button').forEach(button => button.addEventListener('click', () => {
            offset += size * Number(button.dataset.step);
            render();
            list.focus({preventScroll: true});
            list.scrollIntoView({block: 'start'});
        }));
        filter();
        root.querySelector('.ll-sg__browser').hidden = false;
    }
    function init() {
        document.querySelectorAll('.ll-sg[data-base]').forEach(root => browse(root).catch(() => {
            // Keep the server-rendered link to the filtered dictionary available.
            root.querySelector('.ll-sg__browser').hidden = true;
        }));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
    else init();
})();
