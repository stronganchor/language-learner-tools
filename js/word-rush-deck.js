(() => {
    'use strict';

    // The server walks the learner's progress once, one page at a time.
    // Keep only the board, a small refill queue and a single page of metadata.
    const conflicts = window.LLToolsOptionConflicts;
    const context = { imageOptions: true, promptRecordingType: 'isolation' };
    function clashes(a, b) {
        return (
            a.id === b.id ||
            a.image === b.image ||
            a.audio === b.audio ||
            Number(a.similar_word_id) === Number(b.id) ||
            Number(b.similar_word_id) === Number(a.id) ||
            conflicts.wordsConflictForOptions(a, b, context) ||
            conflicts.promptAudioBlocksOption(a.clip, b, true) ||
            conflicts.promptAudioBlocksOption(b.clip, a, true)
        );
    }

    function create(options, ac) {
        const ready = [],
            waiting = [],
            controllers = new Set();
        let cursor = '',
            more = true,
            closed = false,
            filling = null,
            failed = false,
            heard = 0;
        let retries = 0,
            loaded = 0;

        async function request(url, init, read) {
            const controller = new AbortController();
            controllers.add(controller);
            const timer = setTimeout(() => controller.abort(), 14000);
            try {
                const response = await fetch(url, { ...init, signal: controller.signal });
                if (!response.ok) throw new Error('Word Rush request failed');
                return await read(response);
            } finally {
                controllers.delete(controller);
                clearTimeout(timer);
            }
        }

        async function page() {
            const body = new URLSearchParams({
                action: 'll_tools_word_rush_deck',
                nonce: options.nonce,
                wordset_id: options.wordsetId,
                cursor,
            });
            const result = await request(
                options.ajaxUrl,
                { method: 'POST', body, credentials: 'same-origin', cache: 'no-store' },
                (r) => r.json()
            );
            const data = result.data;
            if (
                !result.success ||
                !Array.isArray(data?.words) ||
                (data.more && (!data.cursor || cursor === data.cursor))
            ) {
                throw new Error('Invalid Word Rush page');
            }
            cursor = data.cursor || '';
            more = !!data.more;
            retries = 0;
            waiting.push(...data.words);
        }

        function picture(url) {
            const image = new Image();
            image.alt = '';
            image.draggable = false;
            const controller = new AbortController();
            controllers.add(controller);
            controller.signal.onabort = () => image.removeAttribute('src');
            const timeout = setTimeout(() => controller.abort(), 12000);
            image.src = url;
            return image
                .decode()
                .then(() => image)
                .finally(() => {
                    clearTimeout(timeout);
                    controllers.delete(controller);
                });
        }

        async function preload(word) {
            if (closed || !word.id || !word.image || !word.audio) return;
            try {
                const [pic, buffer] = await Promise.all([
                    picture(word.image),
                    request(word.audio, {}, async (r) => ac.decodeAudioData(await r.arrayBuffer())),
                ]);
                if (closed) return;
                const pcm = buffer.getChannelData(0);
                let peak = 0;
                for (let n = 0; n < pcm.length; n++) peak = Math.max(peak, Math.abs(pcm[n]));
                const clip = conflicts.findPromptAudioEntry(word, word.audio, 'isolation');
                loaded++;
                ready.push({
                    ...word,
                    clip,
                    pic,
                    buffer,
                    gain: Math.min(3, 0.88 / Math.max(0.01, peak)),
                    called: 0,
                });
            } catch {
                // Broken media is skipped before it can be presented or scored.
            }
        }

        async function load(target, onLoad) {
            // Keep one cursor owner. Do not stop at sparse progress windows.
            // A deadline limits consecutive unavailable windows or broken files.
            const deadline = performance.now() + 30000;
            while (!closed && ready.length < target && performance.now() < deadline) {
                if (!waiting.length) {
                    if (!more) break;
                    await page();
                }
                const batch = waiting.splice(0, target - ready.length);
                async function worker() {
                    while (!closed && batch.length) {
                        await preload(batch.shift());
                        if (!closed) onLoad?.(ready.length, target);
                    }
                }
                await Promise.all(Array.from({ length: Math.min(5, batch.length) }, worker));
            }
        }

        function pump() {
            if (closed || filling || failed || ready.length >= 20) return;
            if (!more && !waiting.length) {
                // A long run can traverse the whole course. Start another pass
                // rather than circulating only its final page. Tiny decks stay local.
                if (loaded <= 48) return;
                loaded = 0;
                more = true;
            }
            filling = load(28)
                .catch(() => {
                    failed = ++retries >= 2;
                })
                .finally(() => {
                    filling = null;
                });
        }

        return {
            async prepare(count, onLoad) {
                await load(count + 4, onLoad);
                if (!closed && ready.length < 6) throw new Error(options.text.empty);
            },
            take(board) {
                let choice = -1;
                for (let i = 0; i < ready.length; i++) {
                    const card = ready[i];
                    if (board.some((s) => s.item && clashes(card, s.item))) continue;
                    if (choice === -1 || ready[choice].called > card.called) choice = i;
                    if (!card.called) break;
                }
                const next = choice === -1 ? null : ready.splice(choice, 1)[0];
                pump();
                return next;
            },
            call(card) {
                card.called = ++heard;
            },
            release(card) {
                if (!card || closed) return;
                if (failed || (!more && !waiting.length && loaded <= 48) || (!card.called && ready.length < 28))
                    ready.push(card);
                pump();
            },
            close() {
                closed = true;
                controllers.forEach((controller) => controller.abort());
                waiting.length = ready.length = 0;
            },
        };
    }

    window.LLWordRushDeck = { create };
})();
