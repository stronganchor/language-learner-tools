/* Guest reading and listening on iOS 10. Keep ES5 and plain DOM APIs throughout. */
(function (w, d) {
    'use strict';

    var labels, panel, stage, exit, audio, nowPlaying, lastSource;
    var icons = {
        back: 'M15 5l-7 7 7 7', next: 'M9 5l7 7-7 7',
        listen: 'M4 14v-3a8 8 0 0 1 16 0v3M4 13h4v7H5a1 1 0 0 1-1-1zM20 13h-4v7h3a1 1 0 0 0 1-1z',
        sound: 'M3 9h4l5-4v14l-5-4H3zM16 8a6 6 0 0 1 0 8M19 5a10 10 0 0 1 0 14',
        play: 'M7 4l12 8-12 8z', practice: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 18l2 2 5-6',
        ok: 'M4 12l5 5L20 6', no: 'M5 5l14 14M5 19L19 5',
        book: 'M2 5q5-2 10 1 5-3 10-1v14q-5-2-10 1-5-3-10-1zM12 6v14',
        repeat: 'M4 10a8 8 0 1 1 1 7M4 4v6h6'
    };

    function el(tag, cls, text) {
        var node = d.createElement(tag);
        if (cls) node.className = 'lls-' + cls;
        if (text !== undefined) node.textContent = text;
        return node;
    }
    function icon(name) {
        var ns = 'http://www.w3.org/2000/svg';
        var svg = d.createElementNS(ns, 'svg'), path = d.createElementNS(ns, 'path');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        path.setAttribute('d', icons[name]);
        svg.appendChild(path);
        return svg;
    }
    function text(parent, selector) {
        var node = parent && parent.querySelector(selector);
        return node ? node.textContent.replace(/\s+/g, ' ').trim() : '';
    }
    function plainTitle(node) {
        if (!node) return '';
        var tmp = node.cloneNode(true), sub = tmp.querySelector('.ll-zza-subtitle');
        if (sub) sub.parentNode.removeChild(sub);
        return tmp.textContent.trim();
    }
    function button(cls, label, symbol, handler, showLabel) {
        var b = el('button', cls);
        b.type = 'button';
        b.setAttribute('aria-label', label);
        if (symbol) b.appendChild(icon(symbol));
        if (showLabel) b.appendChild(el('span', '', label));
        b.onclick = handler;
        return b;
    }
    function simpleLink(url, cls) {
        var link = el('a', cls);
        if (!url) return null;
        link.href = url;
        if (link.protocol !== w.location.protocol || link.host !== w.location.host) return null;
        link.hash = '';
        link.search = (link.search ? link.search + '&' : '?') + 'll_simple=1';
        return link;
    }
    function shell(title, parent, subtitle) {
        var header = el('div', 'header'), back = simpleLink(parent, 'back'), caption = el('div', 'caption');
        if (back) {
            back.setAttribute('aria-label', labels.back);
            back.appendChild(icon('back'));
            header.appendChild(back);
        } else {
            header.appendChild(icon('book'));
        }
        caption.appendChild(el('h1', '', title));
        if (subtitle && subtitle !== title) caption.appendChild(el('small', '', subtitle));
        header.appendChild(caption);
        panel = el('main', 'app');
        panel.appendChild(header);
        stage = panel.appendChild(el('div', 'stage'));
        exit = el('a', 'standard', labels.standard);
        exit.href = w.location.href.replace(/([?&])ll_simple=1(?=&|#|$)/, '$1ll_simple=0');
        panel.appendChild(exit);
    }
    function row(url, title, sub, count) {
        var a = simpleLink(url, 'row');
        if (!a || !title) return null;
        var name = a.appendChild(el('span', 'name', title));
        if (sub) name.appendChild(el('small', '', sub));
        if (count) a.appendChild(el('span', 'count', count));
        a.appendChild(icon('next'));
        return a;
    }
    function courses() {
        var items = d.querySelectorAll('a.ll-wordset-buttons-shortcode__button[href]');
        if (!items.length) return;
        shell(labels.site, '', text(d, '.ll-tools-compact-site-header__title .ll-zza-subtitle'));
        exit.href = '#ll-standard';
        exit.onclick = function () {
            try { w.sessionStorage.setItem('llStandardView', '1'); } catch (ignore) {}
            d.body.classList.remove('lls-active');
            panel.parentNode.removeChild(panel);
        };
        Array.prototype.forEach.call(items, function (item) {
            var link = row(item.href, plainTitle(item.querySelector('.ll-wordset-buttons-shortcode__label')),
                text(item, '.ll-zza-subtitle'), text(item, '.ll-wordset-buttons-shortcode__count'));
            if (link) stage.appendChild(link);
        });
    }
    function course(cfg) {
        var levels = (cfg.curriculumLevels || {}).levels || [], byId = {}, ranked = [], seen = {};
        var list = el('div', 'list'), controls = el('div', 'filters'), search = el('input', 'search');
        var pick = el('select', 'levels'), key = 'llSimpleLevel-' + cfg.wordsetId;
        var all = cfg.categories || [], hidden = (cfg.hiddenCategoryIds || []).map(Number);
        all.forEach(function (entry) {
            if (entry && entry.url && hidden.indexOf(Number(entry.id)) < 0) byId[entry.id] = entry;
        });
        function add(id, level) {
            if (byId[id] && !seen[id]) {
                seen[id] = true;
                ranked.push({ item: byId[id], level: level });
            }
        }
        pick.appendChild(el('option', '', labels.all)).value = '';
        levels.forEach(function (group) {
            var level = String(group.level), size = ranked.length;
            (group.categoryIds || []).forEach(function (id) { add(id, level); });
            if (ranked.length > size) pick.appendChild(el('option', '', labels.level.replace('%d', level))).value = level;
        });
        all.forEach(function (entry) { if (entry) add(entry.id, ''); });
        if (!ranked.length) return;
        shell(cfg.wordsetName, labels.home, text(d, '.ll-wordset-menu__title .ll-zza-subtitle'));
        var back = panel.querySelector('.lls-back');
        if (back) back.href = labels.home + '#ll-simple';
        if (pick.options.length > 1) {
            pick.setAttribute('aria-label', labels.all);
            pick.selectedIndex = 1;
            try {
                var saved = w.sessionStorage.getItem(key);
                if (saved !== null) pick.value = saved;
                if (pick.selectedIndex < 0) pick.selectedIndex = 1;
            } catch (ignore) {}
            controls.appendChild(pick);
        }
        search.type = 'search';
        search.setAttribute('aria-label', labels.search);
        search.placeholder = labels.search;
        controls.appendChild(search);
        stage.appendChild(controls);
        stage.appendChild(list);
        function filter() {
            var query = normalized(search.value), level = pick.value;
            list.textContent = '';
            ranked.forEach(function (r) {
                var item = r.item;
                if (query ? normalized(String(item.name)).indexOf(query) === -1 : level && level !== r.level) return;
                var link = row(item.url, item.name, '', Number(item.count));
                if (link) list.appendChild(link);
            });
            if (!list.firstChild) list.appendChild(button('reset', labels.all, 'repeat', function () {
                pick.value = ''; pick.onchange();
            }, true));
        }
        pick.onchange = function () {
            try { w.sessionStorage.setItem(key, pick.value); } catch (ignore) {}
            search.value = '';
            filter();
        };
        search.oninput = filter;
        filter();
    }

    function stop() {
        if (nowPlaying) nowPlaying.classList.remove('lls-playing');
        nowPlaying = null;
        if (audio) audio.pause();
    }
    function speak(src, btn) {
        stop();
        if (!src) return;
        if (!audio) audio = new Audio();
        function complete() {
            if (nowPlaying === btn) {
                btn.classList.remove('lls-playing');
                nowPlaying = null;
            }
        }
        function fail() {
            if (nowPlaying !== btn || lastSource !== src) return;
            complete();
            btn.classList.add('lls-error');
            btn.setAttribute('aria-label', labels.unavailable + '. ' + labels.retry);
            if (!btn.querySelector('.lls-alert')) btn.appendChild(el('span', 'alert', '!'));
        }
        nowPlaying = btn;
        btn.classList.remove('lls-error');
        btn.classList.add('lls-playing');
        var alert = btn.querySelector('.lls-alert');
        if (alert) btn.removeChild(alert);
        if (!btn.hasAttribute('data-label')) btn.setAttribute('data-label', btn.getAttribute('aria-label'));
        btn.setAttribute('aria-label', btn.getAttribute('data-label'));
        audio.onended = complete;
        audio.onerror = fail;
        try {
            if (src !== lastSource || audio.error) {
                audio.src = src;
                lastSource = src;
            } else { audio.currentTime = 0; }
            // Request playback synchronously within the tap on iOS 10.
            var request = audio.play();
            if (request && request.catch) request.catch(function (err) {
                if (!err || err.name !== 'AbortError') fail();
            });
        } catch (err) { fail(); }
    }
    function readWord(item) {
        if (item.getAttribute('data-ll-word-status') !== 'publish' || item.hidden ||
            item.getAttribute('aria-hidden') === 'true' ||
            item.hasAttribute('data-ll-word-presentation-hidden') ||
            /ll-word-item--(presentation-hidden|draft|staff-inactive-image)|ll-vocab-prompt-card-word-item|ll-vocab-lesson-skeleton-card/.test(item.className)) return null;
        var word = text(item, '.ll-word-text'), gloss = text(item, '.ll-word-translation');
        if (!word && !gloss) return null;
        var img = item.querySelector('.word-image'), url = '', original = '';
        if (img) {
            original = img.getAttribute('data-lazy-src') || img.getAttribute('src') || '';
            url = img.getAttribute('data-ll-simple-image') || (/\.(png|jpe?g|gif)(\?|$)/i.test(original) ? original : '');
        }
        var entries = [], source = '';
        Array.prototype.forEach.call(item.querySelectorAll('button.ll-word-grid-recording-btn[data-audio-url]'), function (rec) {
            if (rec.disabled || rec.hidden || rec.hasAttribute('data-ll-recording-secondary') ||
                rec.hasAttribute('data-ll-recording-visibility-note') ||
                rec.classList.contains('ll-word-grid-recording-btn--secondary')) return;
            var holder = rec.closest('.ll-word-recording-row'), src = rec.getAttribute('data-audio-url');
            if (!src || (holder && holder.querySelector('[data-ll-recording-visibility-note]'))) return;
            if (!source && rec.getAttribute('data-recording-type') === 'isolation') {
                source = src;
            } else {
                entries.push({ src: src, title: text(holder, '.ll-word-recording-text-main') || rec.getAttribute('aria-label') || labels.play });
            }
        });
        return { word: word, gloss: gloss, img: url, original: original, src: source, entries: entries };
    }
    function picture(parent, card) {
        if (!card.img) return;
        var img = el('img', 'photo');
        img.alt = '';
        img.onerror = function () {
            card.img = '';
            if (img.parentNode) img.parentNode.removeChild(img);
            parent.classList.remove('lls-with-photo');
        };
        img.src = card.img;
        parent.insertBefore(img, parent.firstChild);
        parent.classList.add('lls-with-photo');
    }
    function shuffle(values) {
        var a = values.slice(), n = a.length, k, tmp;
        while (n > 1) {
            k = Math.floor(Math.random() * n--);
            tmp = a[n]; a[n] = a[k]; a[k] = tmp;
        }
        return a;
    }
    function normalized(s) {
        return s.trim().toLowerCase().replace(/i\u0307/g, 'i').replace(/[.,!?]+$/g, '');
    }
    function distinct(a, b) {
        return a.src !== b.src && normalized(a.word) !== normalized(b.word) &&
            normalized(a.gloss) !== normalized(b.gloss) &&
            (!a.img || a.img !== b.img) && (!a.original || a.original !== b.original);
    }

    function lesson(main) {
        var parent = main.querySelector('a.ll-vocab-lesson-back');
        var deferred = main.querySelector('.ll-vocab-lesson-grid-shell');
        var nodes = main.querySelectorAll('[data-ll-lesson-study-content] .ll-word-grid .word-item[data-word-id]');
        if (deferred ? !w.llSimpleLoadGrid : !nodes.length) return;
        var cards = [], deck = [], index = 0, queue, score, total, nextPage, notice;
        shell(text(main, '.ll-vocab-lesson-title'), parent && parent.href, text(main, '.ll-vocab-lesson-back__label'));
        function show(mode) {
            stop();
            stage.textContent = '';
            var tabs = stage.appendChild(el('div', 'tabs'));
            var listen = tabs.appendChild(button('tab', labels.listen, 'listen', function () { study(true); }, true));
            listen.setAttribute('aria-pressed', String(!mode));
            if (deck.length > 1) {
                var play = tabs.appendChild(button('tab', labels.practice, 'practice', start, true));
                play.setAttribute('aria-pressed', String(mode));
            }
            if (panel.parentNode) w.scrollTo(0, 0);
        }
        function pages() {
            if (notice) stage.appendChild(el('small', 'notice', notice));
            if (nextPage) stage.appendChild(button('more', labels.nextPage, 'next', function () {
                loading(); nextPage();
            }, true));
        }
        function study(autoplay) {
            show(false);
            var card = cards[index], face = el(card.src ? 'button' : 'div', 'face');
            if (card.src) {
                face.type = 'button';
                face.onclick = function () { speak(card.src, face); };
                face.setAttribute('aria-label', labels.play + ' ' + card.word);
                face.appendChild(icon('sound'));
            }
            face.appendChild(el('strong', '', card.word));
            if (card.gloss) face.appendChild(el('small', '', card.gloss));
            picture(face, card);
            stage.appendChild(face);
            var nav = stage.appendChild(el('div', 'nav'));
            nav.appendChild(button('prev', labels.prev, 'back', function () {
                index = (index + cards.length - 1) % cards.length;
                study(true);
            }));
            nav.appendChild(el('span', 'position', (index + 1) + ' / ' + cards.length));
            nav.appendChild(button('next', labels.next, 'next', function () {
                index = (index + 1) % cards.length;
                study(true);
            }));
            card.entries.forEach(function (rec) {
                var btn = button('extra', rec.title, 'play', function () { speak(rec.src, btn); }, true);
                stage.appendChild(btn);
            });
            pages();
            if (autoplay && card.src) speak(card.src, face);
        }
        function start() {
            queue = shuffle(deck);
            score = 0;
            total = queue.length;
            turn();
        }
        function turn() {
            show(true);
            if (!queue.length) {
                var summary = stage.appendChild(el('div', 'summary'));
                summary.setAttribute('role', 'status');
                summary.appendChild(icon('ok'));
                summary.appendChild(el('small', '', labels.score));
                summary.appendChild(el('strong', '', score + ' / ' + total));
                stage.appendChild(button('again', labels.again, 'repeat', start, true));
                pages();
                return;
            }
            var target = queue.pop(), choices = [target], clean = true, solved = false;
            shuffle(deck).some(function (card) {
                if (choices.every(function (other) { return distinct(card, other); })) choices.push(card);
                return choices.length === 4;
            });
            var usePictures = choices.every(function (c) { return !!c.img; });
            var top = stage.appendChild(el('div', 'prompt'));
            var play = top.appendChild(button('speaker', labels.play, 'sound', function () { speak(target.src, play); }));
            var status = top.appendChild(el('div', 'feedback', (total - queue.length) + ' / ' + total));
            status.setAttribute('role', 'status');
            var next = top.appendChild(button('skip', labels.skip, 'next', turn));
            var board = stage.appendChild(el('div', 'choices'));
            shuffle(choices).forEach(function (card) {
                var b = button('choice', card.gloss, '', function () {
                    if (solved || b.disabled) return;
                    b.disabled = true;
                    if (card !== target) {
                        clean = false;
                        b.classList.add('lls-wrong');
                        b.appendChild(icon('no'));
                        status.textContent = labels.retry;
                        speak(target.src, play);
                        return;
                    }
                    solved = true;
                    if (clean) score++;
                    b.classList.add('lls-correct');
                    b.appendChild(icon('ok'));
                    next.className = 'lls-next';
                    next.setAttribute('aria-label', labels.next);
                    status.textContent = target.word;
                    status.appendChild(el('small', '', target.gloss));
                    status.setAttribute('aria-label', labels.correct + ' ' + target.word + ' ' + target.gloss);
                    speak(target.src, play);
                    next.focus();
                });
                b.appendChild(el('span', 'meaning', card.gloss));
                if (usePictures) picture(b, card);
                board.appendChild(b);
            });
            speak(target.src, play);
        }
        function loading() {
            stop();
            stage.textContent = '';
            var spinner = stage.appendChild(el('div', 'loading'));
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-label', labels.loading);
        }
        function receive(error, items, more) {
            cards = [];
            nextPage = more;
            if (!error) Array.prototype.forEach.call(items || [], function (item) {
                var card = readWord(item);
                if (card) cards.push(card);
            });
            if (!cards.length) {
                stage.textContent = '';
                stage.appendChild(button('again', labels.retry, 'repeat', function () { w.location.reload(); }, true));
                pages();
                return;
            }
            index = 0;
            notice = items.length ? text(items[0].parentNode, '.ll-word-grid-provisional-notice') : '';
            // Only the isolated word is a reliable quiz prompt. Keep variants
            // available to listen to, but never use them as competing answers.
            var eligible = cards.filter(function (c) { return c.word && c.src && c.gloss; });
            deck = eligible.filter(function (c) { return eligible.some(function (other) { return distinct(c, other); }); });
            study(false);
        }
        if (deferred) {
            loading();
            w.llSimpleLoadGrid(receive, function (fraction) {
                var spinner = stage.querySelector('.lls-loading');
                if (spinner && fraction > 0) spinner.textContent = Math.round(fraction * 100) + '%';
            });
        } else {
            receive(false, nodes, null);
        }
    }

    function mount() {
        labels = w.llSimpleView;
        var home = d.body.classList.contains('home') && (w.llSimpleHome || w.location.hash === '#ll-simple');
        if (!labels || (!home && !/(?:\?|&)ll_simple=1(?:&|$)/.test(w.location.search)) ||
            d.body.classList.contains('logged-in') || d.querySelector('.lls-app')) return;
        var main = d.querySelector('main.ll-vocab-lesson-page');
        if (main) lesson(main);
        else if (d.querySelector('main.ll-wordset-page--main') && w.llWordsetPageData) course(w.llWordsetPageData);
        else if (d.body.classList.contains('home')) courses();
        if (!panel || !stage.firstChild) return;
        var original = d.getElementById('page') || main || d.querySelector('main.ll-wordset-page--main') ||
            d.querySelector('.ll-wordset-buttons-shortcode');
        if (!original || original === d.body) return;
        original.parentNode.insertBefore(panel, original);
        original.classList.add('lls-original');
        d.body.classList.add('lls-active');
        w.addEventListener('pagehide', stop);
    }
    if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', mount);
    else w.setTimeout(mount, 0);
})(window, document);
