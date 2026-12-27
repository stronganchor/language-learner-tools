(() => {
    'use strict';

    // The server walks the learner's progress once, one page at a time.
    // Keep only the board, a small refill queue and a single page of metadata.
    const conflicts = window.LLToolsOptionConflicts;
    const context = { imageOptions: true, promptRecordingType: 'isolation' };
    // Unheard cards come first. A high-ranked goal on a tiny board must
    // still take its turn before repeating.
    const byPriority = (a, b) => a.called - b.called || b.game_priority - a.game_priority;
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

    function create(options, ac, coach) {
        const ready = [],
            waiting = [],
            controllers = new Set();
        let cursor = '',
            more = true,
            closed = false,
            filling = null,
            failed = false,
            heard = 0;
        let starter = false,
            retries = 0,
            retryAt = 0,
            loaded = 0,
            studyCard = null;

        async function request(url, init, read, timeout = 14000) {
            const controller = new AbortController();
            controllers.add(controller);
            const timer = setTimeout(() => controller.abort(), timeout);
            try {
                const response = await fetch(url, { ...init, signal: controller.signal });
                if (!response.ok) {
                    const error = new Error('Word Rush request failed');
                    error.status = response.status;
                    error.retryAfter = response.headers.get('Retry-After');
                    throw error;
                }
                return await read(response);
            } finally {
                controllers.delete(controller);
                clearTimeout(timer);
            }
        }

        function openingCount(limit) {
            // Match the first deal. Decoded pictures can still conflict with each other.
            const board = [];
            for (const card of ready) {
                if (!board.some(other => clashes(card, other))) board.push(card);
                if (board.length === limit) break;
            }
            return board.length;
        }

        async function page(timeout) {
            const body = new URLSearchParams({
                action: 'll_tools_word_rush_deck',
                nonce: options.nonce,
                wordset_id: options.wordsetId,
                cursor,
            });
            if (starter) body.set('starter', '1');
            const result = await request(
                options.ajaxUrl,
                { method: 'POST', body, credentials: 'same-origin', cache: 'no-store' },
                (r) => r.json(),
                timeout
            );
            const data = result?.data;
            if (result === 0 || result === -1 || data?.code === 'forbidden') {
                throw Object.assign(new Error('Word Rush access denied'), { status: 403 });
            }
            if (
                !result?.success ||
                !Array.isArray(data?.words) ||
                (data.more && (!data.cursor || cursor === data.cursor))
            ) {
                throw new Error('Invalid Word Rush page');
            }
            cursor = data.cursor || '';
            more = !!data.more;
            retries = 0;
            retryAt = 0;
            coach?.exclude(data.words.map(word => Number(word.id)));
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

        // Decoding can finish in any order. Keep both the opening deal and
        // subsequent refills ranked, including cards returning to a small deck.
        function enqueue(card) {
            ready.push(card);
            ready.sort(byPriority);
        }

        async function recording(url) {
            const buffer = await request(url, {}, async (r) => ac.decodeAudioData(await r.arrayBuffer()));
            const pcm = buffer.getChannelData(0);
            let peak = 0;
            for (let n = 0; n < pcm.length; n++) peak = Math.max(peak, Math.abs(pcm[n]));
            return { buffer, gain: Math.min(3, 0.88 / Math.max(0.01, peak)) };
        }

        async function decode(word) {
            const [pic, sound] = await Promise.all([picture(word.image), recording(word.audio)]);
            return {
                ...word,
                game_priority: Number(word.game_priority) || 0,
                clip: conflicts.findPromptAudioEntry(word, word.audio, 'isolation'),
                pic,
                ...sound,
                called: 0,
            };
        }

        async function preload(word) {
            if (closed || !word?.id || !word.image || !word.audio) return;
            try {
                const card = await decode(word);
                if (closed) return;
                loaded++;
                enqueue(card);
            } catch {
                // Broken media is skipped before it can be presented or scored.
            }
        }

        // A page is read-only. Keep the same cursor until a complete response arrives.
        async function readPage(deadline, starting) {
            while (!closed) {
                const wait = retryAt - performance.now();
                if (wait > 0) await new Promise(resolve => setTimeout(resolve, wait));
                if (closed) return false;
                const remaining = deadline - performance.now();
                if (remaining <= 0) throw new Error(options.text.loadError);
                try {
                    await page(Math.min(14000, remaining));
                    return true;
                } catch (error) {
                    if (closed) return false;
                    if (error.status && ![408, 429, 500, 502, 503, 504].includes(error.status)) throw error;
                    const delay = [500, 1200][retries++];
                    if (delay === undefined) throw new Error(options.text.loadError);
                    const after = error.retryAfter;
                    const backoff = Number.isFinite(Number(after)) ? Number(after) * 1000 : Date.parse(after) - Date.now();
                    retryAt = performance.now() + Math.max(delay, backoff || 0);
                    if (retryAt >= deadline) throw new Error(options.text.loadError);
                    // Let the refill queue retry in the background if the first board can play.
                    if (starting && openingCount(6) === 6) return false;
                }
            }
            return false;
        }

        async function load(target, onLoad, starting = false) {
            // Keep one cursor owner. Do not stop at sparse progress windows.
            // A deadline limits consecutive unavailable windows or broken files.
            const deadline = performance.now() + 30000;
            // Decode just the opening rows. Allow bounded replacements for
            // conflicts without preloading a whole screen of pictures.
            const limit = starting ? 2 * target + 4 : target;
            while (!closed && ready.length < limit && performance.now() < deadline) {
                const count = starting ? openingCount(target) : ready.length;
                if (count >= target) break;
                if (!waiting.length) {
                    if (!more) {
                        // Keep an established learner's pool studied-only whenever
                        // possible. Only a genuinely exhausted small pool needs help.
                        if (!starting || count >= 6 || options.guest || starter) break;
                        starter = true;
                        cursor = '';
                    }
                    if (!(await readPage(deadline, starting))) break;
                }
                const batch = waiting.splice(0, Math.min(limit - ready.length, target - count));
                async function worker() {
                    while (!closed && batch.length) {
                        await preload(batch.shift());
                        if (!closed) onLoad?.(openingCount(target), target);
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
                if (loaded <= 48 || starter) return;
                loaded = 0;
                more = true;
            }
            filling = load(28)
                .catch(() => {
                    failed = true;
                })
                .finally(() => {
                    filling = null;
                });
        }

        return {
            async prepare(count, onLoad) {
                await load(count, onLoad, true);
                if (!closed && openingCount(6) < 6) throw new Error(options.text.empty);
            },
            // Keep a single new word outside the ordinary deal. Neither its
            // introduction nor a distractor can spend a goal's turn.
            async study(word) {
                if (studyCard?.id === word.id) return studyCard;
                if (!word.image || !word.isolationUrl || !word.introductionUrl) return null;
                const [card, intro] = await Promise.all([
                    decode({ ...word, audio: word.isolationUrl }),
                    recording(word.introductionUrl),
                ]);
                if (closed) return null;
                studyCard = { ...card, intro };
                return studyCard;
            },
            studyRow(card, board, count) {
                const row = [card];
                const pool = board.map(s => s.item).filter(Boolean).concat(ready);
                while (row.length < count && pool.length) {
                    const other = pool.splice(Math.floor(Math.random() * pool.length), 1)[0];
                    if (row.some(choice => clashes(choice, other))) continue;
                    row.splice(Math.floor(Math.random() * (row.length + 1)), 0, other);
                }
                return row.length === count ? row : null;
            },
            take(board) {
                const choice = ready.findIndex(card => !board.some(s => s.item && clashes(card, s.item)));
                const next = choice === -1 ? null : ready.splice(choice, 1)[0];
                pump();
                return next;
            },
            pickTarget(choices) {
                choices.sort((a, b) => byPriority(a.item, b.item));
                const pool = choices.filter(s => byPriority(s.item, choices[0].item) === 0);
                return pool[Math.floor(Math.random() * pool.length)];
            },
            call(card) {
                card.called = ++heard;
            },
            release(card) {
                if (!card || closed) return;
                if (failed || (!more && !waiting.length && (loaded <= 48 || starter)) || (!card.called && ready.length < 28)) {
                    enqueue(card);
                } else if (!card.called && byPriority(card, ready.at(-1)) < 0) {
                    // Keep an uncalled goal over a lower-ranked spare when the queue is full.
                    ready.pop();
                    enqueue(card);
                }
                pump();
            },
            close() {
                closed = true;
                studyCard = null;
                controllers.forEach((controller) => controller.abort());
                waiting.length = ready.length = 0;
            },
        };
    }

    window.LLWordRushDeck = { create };
})();
