/* The alphabet choice is a per-page snapshot. Editors and readers never share mutable display values. */
(function (win, doc) {
    'use strict';
    const cfg = win.llZzaConfig;
    if (!cfg || win.LLZazaki) return;
    const guestKey = 'll_zza_alphabet_v1';
    let choice = cfg.stored;
    if (!cfg.account) {
        try { choice = win.localStorage.getItem(guestKey); } catch (_) { choice = null; }
    }
    const bedirxan = choice === 'bedirxan';
    choice = bedirxan ? 'bedirxan' : 'jacobson';
    const fromHouse = { 'i': 'î', 'ı': 'i', 'İ': 'Î', 'ğ': 'x', 'Ğ': 'X' };
    const toHouse = { 'i': 'ı', 'î': 'i', 'Î': 'İ' };
    const nfc = value => String(value ?? '').normalize('NFC');
    const projectText = value => nfc(value).replace(/[iıİğĞ]/gu, ch => fromHouse[ch]);
    const display = value => bedirxan ? projectText(value) : String(value ?? '');
    const houseLower = text => nfc(text).toLocaleLowerCase('tr');
    const readingLower = text => nfc(text).replace(/İ/g, 'i').toLowerCase();
    const lower = bedirxan ? readingLower : houseLower;
    const matches = (original, query) => houseLower(original).includes(houseLower(query)) ||
        readingLower(projectText(original)).includes(readingLower(query));

    // Track retained x's across insertions/deletions, including edits in the same word.
    // Bound the diff to the changed span. Never allocate a quadratic table for a long paste.
    function retainedLetters(oldText, edited) {
        const old = Array.from(readingLower(projectText(oldText)));
        const next = Array.from(readingLower(edited));
        const aligned = new Map();
        // An identical retained word takes priority over a shared initial x
        // in a deleted word. Never re-use a matched letter for an inserted x.
        const words = chars => {
            const result = new Map();
            let i = 0;
            while (i < chars.length) {
                if (!/[\p{L}\p{M}]/u.test(chars[i])) { ++i; continue; }
                const start = i;
                while (i < chars.length && /[\p{L}\p{M}]/u.test(chars[i])) ++i;
                const key = chars.slice(start, i).join('');
                result.set(key, result.has(key) ? -1 : start);
            }
            return result;
        };
        function anchored() {
            const originals = words(old), used = new Set(), exact = new Map();
            for (const [word, offset] of words(next)) {
                const prev = originals.get(word);
                if (!(prev >= 0) || offset < 0 || !/[xî]/u.test(word)) continue;
                Array.from(word).forEach((_, j) => {
                    exact.set(offset + j, prev + j);
                    used.add(prev + j);
                });
            }
            for (const [pos, prev] of aligned) {
                if (!exact.has(pos) && !used.has(prev)) exact.set(pos, prev);
            }
            return exact;
        }
        let start = 0, a = old.length, b = next.length;
        while (start < a && start < b && old[start] === next[start]) {
            aligned.set(start, start);
            ++start;
        }
        while (a > start && b > start && old[a - 1] === next[b - 1]) {
            aligned.set(--b, --a);
        }
        const m = a - start, n = b - start;
        if (!m || !n || m * n > 160000 || Math.max(m, n) > 1500) return anchored();
        const dp = Array.from({length: m + 1}, () => new Uint16Array(n + 1));
        for (let i = m - 1; i >= 0; i--) {
            for (let j = n - 1; j >= 0; j--) {
                dp[i][j] = old[start + i] === next[start + j]
                    ? 1 + dp[i + 1][j + 1] : Math.max(dp[i + 1][j], dp[i][j + 1]);
            }
        }
        let i = 0, j = 0;
        while (i < m && j < n) {
            if (old[start + i] === next[start + j]) {
                aligned.set(start + j++, start + i++);
            } else if (dp[i + 1][j] > dp[i][j + 1]) ++i;
            else ++j;
        }
        return anchored();
    }

    // Only previously reviewed, unchanged IPA may support a newly entered x.
    // A count mismatch inside a word or across the utterance is ambiguous.
    function ipaEvidence(chars, reviewedIpa) {
        const voiced = new Set();
        if (!reviewedIpa) return voiced;
        const ipa = nfc(reviewedIpa).trim().split(/\s+/u).filter(t => /\p{L}/u.test(t));
        const words = [];
        let word;
        for (let i = 0; i < chars.length; i++) {
            if (/\s/u.test(chars[i])) { word = undefined; continue; }
            if (!/\p{L}/u.test(chars[i])) continue;
            if (!word) { word = []; words.push(word); }
            if (/[xXğĞ]/u.test(chars[i])) word.push(i);
        }
        if (ipa.length !== words.length) return voiced;
        words.forEach((positions, k) => {
            const phones = ipa[k].match(/[χxʁɣ]/gu) || [];
            if (phones.length !== positions.length || /[|/()[\]?]/u.test(ipa[k])) return;
            positions.forEach((i, j) => {
                if (phones[j] === 'ʁ' || phones[j] === 'ɣ') voiced.add(i);
            });
        });
        return voiced;
    }

    function toSource(value, previous = '', reviewedIpa = '') {
        if (!bedirxan) return String(value ?? '');
        const edited = nfc(value), original = nfc(previous);
        if (edited === projectText(original)) return String(previous ?? '');
        const chars = Array.from(edited);
        const stored = Array.from(original);
        const retain = /[xXîÎ]/u.test(edited) ? retainedLetters(original, edited) : new Map();
        const voiced = ipaEvidence(chars, reviewedIpa);
        return chars.map((ch, i) => {
            // A few older records already have literal î. Leave retained letters intact.
            if (/[îÎ]/u.test(ch) && /[îÎ]/u.test(stored[retain.get(i)])) return ch;
            if (ch !== 'x' && ch !== 'X') return toHouse[ch] || ch;
            const useG = retain.has(i) ? /[ğĞ]/u.test(stored[retain.get(i)]) : voiced.has(i);
            return useG ? (ch === 'X' ? 'Ğ' : 'ğ') : ch;
        }).join('');
    }

    function bindInput(input, source) {
        input.dataset.llZzaOriginal = String(source ?? '');
        input.value = display(source);
        return input.value;
    }


    // Only project explicitly tagged text nodes. Never reparse HTML, attributes, IPA or input values.
    const shown = new WeakMap();
    const protectedSelector = 'input,select,textarea,script,style,code,[contenteditable],[data-ll-zza-skip],[lang="tr"],[lang="en"],[lang="de"],[lang*="fonipa"]';
    function project(container) {
        if (!bedirxan || !container) return;
        const root = container.nodeType === 3 ? container.parentElement : container;
        if (!root || typeof root.querySelectorAll !== 'function') return;
        const blocks = root.closest?.('[data-ll-zza]') ? [root] : root.querySelectorAll('[data-ll-zza]');
        for (const el of blocks) {
            const walker = doc.createTreeWalker(el, 4);
            for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                if (shown.get(node) === node.data || !/[iıİğĞ\u0307\u0306]/u.test(node.data)) continue;
                const parent = node.parentElement;
                const stop = parent.closest(protectedSelector);
                if (stop && parent.closest('[data-ll-zza]')?.contains(stop)) continue;
                const changed = projectText(node.data);
                shown.set(node, changed);
                if (changed !== node.data) node.data = changed;
            }
        }
    }

    let pending = false;
    function setPending(value) {
        pending = value;
        doc.querySelectorAll('[data-ll-zza-switch]').forEach(trigger => {
            if (value) trigger.setAttribute('aria-disabled', 'true');
            else trigger.removeAttribute('aria-disabled');
        });
    }
    const canSwitch = () => doc.dispatchEvent(new CustomEvent('lltools:zza-before-switch', { cancelable: true }));
    async function setChoice(next) {
        if (pending || next === choice) return;
        const restore = () => setPending(false);
        if (!canSwitch()) { restore(); win.alert(cfg.i18n.busy); return; }
        if (doc.querySelector('form#post') && win.wp?.autosave?.server?.postChanged?.() && !win.confirm(cfg.i18n.confirm)) {
            restore(); return;
        }
        setPending(true);
        try {
            if (cfg.account) {
                const abort = new AbortController();
                const timer = win.setTimeout(() => abort.abort(), 15000);
                try {
                    const response = await win.fetch(cfg.ajax, {
                        method: 'POST', credentials: 'same-origin', signal: abort.signal,
                        body: new URLSearchParams({action:'ll_zza_alphabet', nonce:cfg.nonce, alphabet:next})
                    });
                    const result = await response.json();
                    if (!response.ok || !result?.success || result.data?.alphabet !== next) throw new Error('save');
                } finally { win.clearTimeout(timer); }
            } else {
                win.localStorage.setItem(guestKey, next);
                if (win.localStorage.getItem(guestKey) !== next) throw new Error('storage');
            }
            if (!canSwitch()) { restore(); win.alert(cfg.i18n.busy); return; }
            win.location.reload();
            // Restore the controls when another module's beforeunload guard cancels navigation.
            win.setTimeout(restore, 1200);
        } catch (_) {
            restore();
            win.alert(cfg.i18n.error);
        }
    }

    // Keep the current choice on screen until its replacement has been saved and loaded.
    const alphabets = [
        ['jacobson', 'Jacobson', 'ı · i · ğ'],
        ['bedirxan', 'Bedirxan', 'i · î · x']
    ];
    function closeMenu(menu, returnFocus = false) {
        menu.open = false;
        if (returnFocus) menu.querySelector('summary').focus({ preventScroll: true });
    }
    function fitMenu(menu) {
        if (!menu.open) return;
        const panel = menu.querySelector('.ll-zza-menu__panel');
        // On phones the row, including any recorder shortcut, anchors both dropdowns.
        const anchor = panel.offsetParent;
        if (!anchor) return;
        const trigger = menu.querySelector('summary').getBoundingClientRect();
        const width = panel.offsetWidth;
        const start = win.getComputedStyle(menu).direction === 'rtl' ? trigger.left : trigger.right - width;
        const left = Math.max(12, Math.min(start, doc.documentElement.clientWidth - width - 12));
        panel.style.left = (left - anchor.getBoundingClientRect().left - anchor.clientLeft) + 'px';
    }
    function dismissOtherMenus(event) {
        doc.querySelectorAll('.ll-zza-menu[open]').forEach(menu => {
            if (!menu.contains(event.target)) closeMenu(menu);
        });
    }
    doc.addEventListener('click', dismissOtherMenus);
    doc.addEventListener('focusin', dismissOtherMenus);
    doc.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const menu = doc.querySelector('.ll-zza-menu[open]');
        if (menu) {
            event.preventDefault();
            closeMenu(menu, true);
        }
    });
    win.addEventListener('resize', () => doc.querySelectorAll('.ll-zza-menu[open]').forEach(fitMenu));

    function mount(container) {
        if (!container || container.querySelector('[data-ll-zza-switch]')) return;
        const menu = doc.createElement('details');
        menu.className = 'll-zza-menu';
        menu.setAttribute('data-ll-zza-skip', '');
        const trigger = doc.createElement('summary');
        trigger.setAttribute('data-ll-zza-switch', '');
        trigger.title = cfg.i18n.label + ' · ' + (bedirxan ? 'Bedirxan' : 'Jacobson');
        trigger.setAttribute('aria-label', trigger.title);
        trigger.textContent = bedirxan ? 'i · î' : 'ı · i';
        trigger.addEventListener('click', event => { if (pending) event.preventDefault(); });

        const panel = doc.createElement('div');
        panel.className = 'll-zza-menu__panel';
        panel.setAttribute('role', 'group');
        panel.setAttribute('aria-label', cfg.i18n.label);
        const options = alphabets.map(([id, name, letters]) => {
            const button = doc.createElement('button');
            button.type = 'button';
            button.className = 'll-zza-menu__option';
            button.value = id;
            button.setAttribute('aria-pressed', String(id === choice));
            const example = doc.createElement('span');
            example.textContent = letters;
            button.append(name, example);
            button.addEventListener('click', () => {
                closeMenu(menu, true);
                setChoice(id);
            });
            panel.append(button);
            return button;
        });
        menu.addEventListener('toggle', () => fitMenu(menu));
        menu.addEventListener('keydown', event => {
            if (pending || event.altKey || event.ctrlKey || event.metaKey) return;
            const i = options.indexOf(event.target);
            let next;
            switch (event.key) {
                case 'ArrowDown': next = (i + 1) % options.length; break;
                case 'ArrowUp': next = i <= 0 ? options.length - 1 : i - 1; break;
                case 'Home': next = 0; break;
                case 'End': next = options.length - 1; break;
                default: return;
            }
            event.preventDefault();
            if (!menu.open) trigger.click();
            fitMenu(menu);
            options[next].focus();
        });
        menu.append(trigger, panel);
        container.append(menu);
        return trigger;
    }
    const isTargetWordset = id => (cfg.targetSets || []).includes(Number(id));
    function isTargetPair(id, title, translation) {
        const target = nfc(title).trim(), other = nfc(translation).trim();
        return isTargetWordset(id) && !!target && !!other && target !== other;
    }
    win.LLZazaki = Object.freeze({
        display, toSource, matches, lower, project, bindInput, mount,
        isBedirxan: () => bedirxan,
        isTargetWordset, isTargetPair
    });
    function init() {
        doc.querySelectorAll('[data-ll-zza-slot]').forEach(mount);
        if (cfg.admin && !doc.querySelector('[data-ll-zza-switch]')) {
            const heading = doc.querySelector('.wrap h1');
            if (heading && (doc.body.classList.contains('tools_page_ll-ipa-keyboard') ||
                doc.querySelector('[id^="ll-ipa-"],[data-ll-word-grid],.ll-word-grid'))) {
                const slot = doc.createElement('span');
                slot.setAttribute('data-ll-zza-slot', '');
                heading.after(slot);
                mount(slot);
            }
        }
        win.addEventListener('pageshow', e => {
            if (e.persisted && canSwitch()) {
                try {
                    if (!cfg.account && (win.localStorage.getItem(guestKey) || 'jacobson') !== choice) win.location.reload();
                } catch (_) { /* Storage unavailable. */ }
            }
            if (e.persisted) {
                setPending(false);
                doc.querySelectorAll('.ll-zza-menu[open]').forEach(menu => closeMenu(menu));
            }
        });
        if (!bedirxan) return;
        project(doc);
        const observer = new MutationObserver(records => {
            const added = new Set();
            for (const mutation of records) {
                if (mutation.type === 'attributes' && mutation.target.hasAttribute('data-ll-zza')) added.add(mutation.target);
                if (mutation.type === 'characterData') {
                    if (shown.get(mutation.target) !== mutation.target.data && mutation.target.parentElement?.closest('[data-ll-zza]')) added.add(mutation.target.parentElement);
                    continue;
                }
                for (const node of mutation.addedNodes) {
                    if (node.nodeType === 1) added.add(node);
                    else if (node.nodeType === 3 && node.parentElement?.closest('[data-ll-zza]')) added.add(node.parentElement);
                }
            }
            for (const el of added) if (el.isConnected && !added.has(el.parentElement)) project(el);
        });
        observer.observe(doc.body, {subtree:true,childList:true,characterData:true,attributes:true,attributeFilter:['data-ll-zza']});
    }
    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', init, {once:true});
    else init();
})(window, document);
