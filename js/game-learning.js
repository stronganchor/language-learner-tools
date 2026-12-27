/* Shared cadence for the picture games. Only regular game prompts advance the clock. */
(function (root) {
    'use strict';
    const BETWEEN_WORDS = 10;
    const BETWEEN_CHECKS = 2;
    const LIMIT = 48;

    function prepareWord(raw) {
        if (!Number.isSafeInteger(Number(raw?.id)) || Number(raw.id) < 1 || !raw.image || !Array.isArray(raw.audio_files)) return null;
        const clips = raw.audio_files.filter(clip => clip?.url);
        const isolated = clips.filter(clip => clip.recording_type === 'isolation');
        const introductions = clips.filter(clip => clip.recording_type === 'introduction');
        if (!isolated.length || !introductions.length) return null;
        const pair = isolated.find(clip => introductions.some(intro => intro.speaker_user_id === clip.speaker_user_id)) || isolated[0];
        const intro = introductions.find(clip => clip.speaker_user_id === pair.speaker_user_id) || introductions[0];
        if (pair.url === intro.url) return null;
        return {...raw, id: Number(raw.id), isolationUrl: pair.url, introductionUrl: intro.url};
    }

    function create(options) {
        if (!options?.wordsetId || !options.slug || (!options.load && (!options.nonce || !options.ajaxUrl))) return null;
        const {wordsetId, slug, scope, lesson} = options;
        const prefix = scope ? 'll-in-game-words:1:' + scope + ':' + wordsetId : '';
        const key = prefix + ':' + slug + ':' + (lesson || 0);
        function read(name) {
            if (!prefix) return null;
            try { return JSON.parse(root.localStorage.getItem(name)); } catch { return null; }
        }
        function write(name, value) {
            if (prefix) {
                try { root.localStorage.setItem(name, JSON.stringify(value)); } catch { /* Session play still works. */ }
            }
        }
        function completed() {
            const recent = read(prefix);
            return Array.isArray(recent) ? recent.filter(Number.isSafeInteger).slice(-LIMIT) : [];
        }
        const saved = read(key);
        const excludeIds = new Set(completed());
        const controller = new AbortController();
        const {signal} = controller;
        let ordinary = Math.max(0, Math.min(BETWEEN_WORDS, Number(saved?.ordinary) | 0));
        let activeId = Number.isSafeInteger(saved?.id) ? saved.id : 0;
        let correct = activeId ? Math.max(0, Math.min(2, Number(saved?.correct) | 0)) : 0;
        let pool = [], turn = null, pending = null, exhausted = false;

        // Store IDs and counts only. A resumed card must pass current access and media checks again.
        function persist() {
            if (!signal.aborted) write(key, {id: activeId, correct, ordinary});
        }
        function exclude(ids) {
            for (const value of ids) {
                const id = Number(value);
                if (Number.isSafeInteger(id) && id > 0) excludeIds.add(id);
            }
        }
        function reset() {
            turn = null;
            ordinary = correct = activeId = 0;
            persist();
        }
        async function load() {
            if (options.load) return options.load({wordsetId, slug, lesson, signal});
            const body = new URLSearchParams({action: 'll_game_learning_candidates', wordset_id: wordsetId,
                game_slug: slug, nonce: options.nonce});
            if (lesson) body.set('ll_game_category', lesson);
            if (activeId) body.set('resume_word_id', activeId);
            if (excludeIds.size) body.set('exclude_word_ids', [...excludeIds].slice(-LIMIT).join(','));
            const response = await root.fetch(options.ajaxUrl, {method: 'POST', credentials: 'same-origin',
                cache: 'no-store', body, signal});
            if (!response.ok) return [];
            const value = await response.json();
            if (!value?.success || Number(value.data?.wordset_id) !== Number(wordsetId) ||
                value.data.game_slug !== slug) return [];
            return value.data.words;
        }
        function refill() {
            if (signal.aborted || pending || exhausted) return;
            pending = Promise.resolve().then(load).then(words => {
                if (signal.aborted) return;
                pool = (Array.isArray(words) ? words : []).map(prepareWord)
                    .filter(word => word && !excludeIds.has(word.id) && (!lesson ||
                        Number(word.category_id) === Number(lesson) || word.category_ids?.includes(Number(lesson))));
                exhausted = !pool.length;
            }).catch(() => { exhausted = true; }).finally(() => { pending = null; });
        }
        function normal() {
            if (signal.aborted || turn) return;
            ordinary = Math.min(ordinary + 1, activeId ? BETWEEN_CHECKS : BETWEEN_WORDS);
            persist();
            if (ordinary >= 5 && !pool.length) refill();
        }
        function nearing() {
            return !signal.aborted && !exhausted && ordinary + 1 >= (activeId ? BETWEEN_CHECKS : BETWEEN_WORDS);
        }
        function due() {
            if (signal.aborted) return null;
            if (turn) return turn;
            if (ordinary < (activeId ? BETWEEN_CHECKS : BETWEEN_WORDS) || pending || exhausted) return null;
            exclude(completed());
            pool = pool.filter(word => !excludeIds.has(word.id));
            if (activeId && !pool.some(word => word.id === activeId)) {
                // A different activity may have taught or removed this word.
                reset();
                return null;
            }
            if (!pool.length) { refill(); return null; }
            const word = activeId ? pool.find(item => item.id === activeId) : pool[0];
            const step = activeId ? correct + 1 : 0;
            turn = {kind: step ? 'check' : 'intro', word, step, choices: step + 1};
            return turn;
        }
        function skip(item) {
            if (!turn || turn !== item || signal.aborted) return;
            exclude([turn.word.id]);
            pool = pool.filter(word => !excludeIds.has(word.id));
            reset();
            // Keep play moving after an unavailable image or clip. Try another card later.
            ordinary = BETWEEN_WORDS - BETWEEN_CHECKS;
            persist();
            if (!pool.length) refill();
        }
        function settle(item, clean) {
            if (!turn || turn !== item || signal.aborted) return {learned: false};
            if (!activeId && !clean) { skip(item); return {learned: false}; }
            const word = turn.word;
            turn = null;
            ordinary = 0;
            if (!activeId) activeId = word.id;
            else if (clean) correct++;
            if (correct < 3) {
                persist();
                return {learned: false};
            }
            exclude([word.id]);
            pool = pool.filter(item => !excludeIds.has(item.id));
            write(prefix, [...new Set([...completed(), word.id])].slice(-LIMIT));
            reset();
            options.learned?.(word);
            return {learned: true};
        }

        exclude(options.exclude || []);
        if (activeId || ordinary >= 5) refill();
        return {normal, nearing, due, skip, settle, exclude, close() { controller.abort(); turn = null; }};
    }
    root.LLGameLearning = {create};
})(window);
