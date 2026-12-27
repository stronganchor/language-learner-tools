const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const host = 'https://rush.example.test/';
const words = Array.from({length: 80}, (_, i) => ({
    id: i + 1, title: 'Word ' + (i + 1), translation: 'Meaning ' + (i + 1),
    category_id: 64, category_name: 'Food', practice_recording_types: ['isolation', 'question'],
    image: host + (i + 1) + '.svg', audio: host + (i + 1) + '.mp3',
    audio_files: [{url: host + (i + 1) + '.mp3', recording_type: 'isolation', option_blocked_ids: i % 2 ? [] : [i + 2]}]
}));

const shortPage = {json: {success: true, data: {
    words: words.filter(w => w.id % 2).slice(0, 8), cursor: 'second', more: true
}}};
const unavailable = {status: 503, json: {success: false, data: {code: 'deck_unavailable'}}};

async function serve(page, {hold, tiny, deckResponse, best = 0, failScore, holdScore, holdProgress} = {}) {
    const events = [], decks = [], scores = [], errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route(host + '**', async route => {
        const request = route.request();
        const file = new URL(request.url()).pathname.slice(1);
        if (!file) return route.fulfill({contentType: 'text/html', body:
            '<main><section data-ll-wordset-games-root><canvas data-ll-wordset-game-canvas></canvas></section></main>'});
        if (file === 'media/family-points-coin.svg') return route.fulfill({path: path.join(root, file)});
        if (file.endsWith('.svg')) return route.fulfill({contentType: 'image/svg+xml', headers: {'Cache-Control': 'no-store'}, body:
            '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128"><text y="64">' + file + '</text></svg>'});
        if (file.endsWith('.mp3')) return route.fulfill({path: path.join(root, 'media/daily-transcription-audio-prime.mp3')});
        const form = new URLSearchParams(request.postData());
        if (form.get('action') === 'll_tools_word_rush_deck') {
            decks.push(Object.fromEntries(form));
            if (hold) await hold;
            const override = await deckResponse?.(decks.length);
            if (override) return route.fulfill(override);
            const next = form.get('cursor') === 'second';
            return route.fulfill({json: {success: true, data: {
                words: tiny ? words.filter(w => w.id % 2).slice(0, 6) : next ? words.slice(48) : words.slice(0, 48),
                cursor: tiny || next ? '' : 'second', more: !tiny && !next
            }}});
        }
        if (form.get('action') === 'll_tools_word_rush_score') {
            expect(request.method()).toBe('POST');
            expect(Object.fromEntries(form)).toMatchObject({nonce: 'rush', wordset_id: '77'});
            expect(form.get('score')).toMatch(/^\d+$/);
            const score = Number(form.get('score'));
            scores.push(score);
            if (failScore && scores.length === 1) return route.fulfill({status: 503, json: {success: false}});
            if (holdScore) await holdScore;
            const previous = best;
            best = Math.max(previous, score);
            return route.fulfill({json: {success: true, data: {previous, best, record: score > previous}}});
        }
        if (form.get('action') === 'll_user_study_progress_batch') {
            expect(form.get('nonce')).toBe('study');
            events.push(...JSON.parse(form.get('events')));
            if (holdProgress) await holdProgress;
            return route.fulfill({json: {success: true, data: {}}});
        }
        return route.abort();
    });
    await page.goto(host);
    return {events, decks, scores, errors, game: page.locator('#ll-wordrush')};
}

async function mount(page, options) {
    const result = await serve(page, options);
    await page.addStyleTag({path: path.join(root, 'css/word-rush.css')});
    await page.addScriptTag({path: require.resolve('jquery')});
    for (const script of ['flashcard-widget/progress-tracker', 'wordset-games', 'flashcard-widget/option-conflicts', 'game-learning',
        'word-rush-ui', 'word-rush-deck', 'word-rush']) {
        await page.addScriptTag({path: path.join(root, 'js', script + '.js')});
    }
    await page.evaluate(({blockAudio, fromCard, clipSeconds, guest, candidates}) => {
        // Observe actual decoded clip starts, not a correct-answer flag supplied by the game.
        const urls = new WeakMap(), ids = new WeakMap();
        const decodeImage = HTMLImageElement.prototype.decode;
        const decoded = window.decoded = new WeakSet();
        HTMLImageElement.prototype.decode = async function () {
            await decodeImage.call(this);
            decoded.add(this);
        };
        const read = Response.prototype.arrayBuffer;
        Response.prototype.arrayBuffer = async function () {
            const bytes = await read.call(this);
            urls.set(bytes, this.url);
            return bytes;
        };
        const decode = AudioContext.prototype.decodeAudioData;
        AudioContext.prototype.decodeAudioData = async function (bytes) {
            const id = urls.has(bytes) ? parseInt(new URL(urls.get(bytes)).pathname.slice(1), 10) : null;
            const seconds = typeof clipSeconds === 'number' ? clipSeconds : clipSeconds?.[id] ?? clipSeconds?.default;
            const buffer = seconds
                ? this.createBuffer(1, Math.round(seconds * this.sampleRate), this.sampleRate)
                : await decode.call(this, bytes);
            if (id) ids.set(buffer, id);
            return buffer;
        };
        const start = AudioBufferSourceNode.prototype.start;
        window.heard = [];
        window.starts = [];
        AudioBufferSourceNode.prototype.start = function (...args) {
            if (ids.has(this.buffer)) {
                const id = ids.get(this.buffer);
                // Measure the actual moving square on the frame the learner hears the word.
                const field = document.querySelector('#ll-wordrush .field').getBoundingClientRect();
                const pictureId = candidates?.find(word => word.audio_files.some(
                    file => file.url === location.origin + '/' + id + '.mp3'))?.id || id;
                const tile = document.querySelector('.orb img[src="' + location.origin + '/' + pictureId + '.svg"]')
                    .parentElement.getBoundingClientRect();
                window.heard.push(id);
                window.starts.push({
                    time: this.context.currentTime, duration: this.buffer.duration, rate: this.playbackRate.value,
                    center: (tile.top + tile.height / 2 - field.top) / field.height,
                    bottom: tile.bottom - field.bottom
                });
            }
            return start.apply(this, args);
        };
        if (blockAudio) {
            // Keep a real context suspended until a gesture or a delayed browser permission.
            let allowed = false;
            document.addEventListener('click', event => {
                if (event.target.closest('#wr-unlock')) allowed = true;
            }, true);
            window.AudioContext = class extends AudioContext {
                constructor() {
                    super();
                    this.suspend();
                    window.allowAudio = () => { allowed = true; return super.resume(); };
                }
                resume() { return allowed ? super.resume() : new Promise(() => {}); }
            };
        }
        window.exits = 0;
        const rush = {
            text: new Proxy({title: 'Word Rush'}, {get: (text, key) => text[key] || String(key)}),
            wordsetId: 77, nonce: 'rush', ajaxUrl: '/ajax', onClose() { window.exits++; }
        };
        if (candidates) {
            window.learned = [];
            // Control only the scheduler's draws. Keep the real moving board,
            // card selection and answer positions independently random.
            const create = LLGameLearning.create;
            LLGameLearning.create = options => {
                const coach = create(options), settle = coach.settle;
                const draws = [0, 0.99, 0.5, 0.5]; // 1, 3, 2, 2 regular prompts
                coach.settle = (...args) => {
                    const original = Math.random, draw = draws.shift() ?? 0.5;
                    Math.random = () => draw;
                    try { return settle(...args); } finally { Math.random = original; }
                };
                return coach;
            };
            rush.learning = {
                wordsetId: 77, slug: 'word-rush',
                load: async () => candidates,
                learned: word => window.learned.push(word.id)
            };
        }
        if (fromCard) {
            document.querySelector('[data-ll-wordset-games-root]').insertAdjacentHTML('afterbegin',
                '<div data-ll-wordset-games-catalog></div>');
        }
        LLWordsetGames.init(document.querySelector('main'), {
            wordsetId: 77, visibleCategoryIds: [64], isLoggedIn: !guest, ajaxUrl: '/ajax',
            nonce: guest ? '' : 'study', publicGamesNonce: guest ? 'public' : '', progressStorageScope: 'b'.repeat(32),
            games: fromCard ? {catalog: {'word-rush': {title: 'Word Rush'}}, wordRush: {text: rush.text, nonce: 'rush'}} : {}
        });
        if (!fromCard) LLWordRush.open({...rush, guest});
    }, {blockAudio: options?.blockAudio, fromCard: options?.fromCard, clipSeconds: options?.clipSeconds,
        guest: options?.guest, candidates: options?.candidates});
    if (options?.fromCard) {
        await page.locator('[data-game-slug="word-rush"] [data-ll-wordset-game-launch]').click();
    }
    return result;
}

async function answer(page, game, index) {
    await page.waitForFunction(i => window.heard.length > i, index);
    const id = await page.evaluate(i => window.heard[i], index);
    await game.locator('.orb:not([hidden]) img[src="' + host + id + '.svg"]').evaluate(img => img.parentElement.click());
}

function expectFreshTargets(calls) {
    for (const call of calls) {
        expect(call.center).toBeGreaterThanOrEqual(0.6);
        expect(call.bottom).toBeLessThanOrEqual(0);
    }
}

async function expectResult(game, state) {
    const label = {new: 'record', tie: 'tied', below: 'below', none: 'none', pending: 'checking', error: 'scoreError'};
    await expect(game).toHaveAttribute('data-mode', 'result');
    await expect(game).toHaveAttribute('data-record', state);
    await expect(game.locator('.wr-checking')).toBeVisible({visible: state === 'pending'});
    await expect(game.locator('#wr-record-label')).toBeVisible({visible: state !== 'pending'});
    await expect(game.locator('#wr-record-label')).toHaveText(label[state]);
}

async function mountLearning(page, options = {}) {
    const intro = {url: host + '82.mp3', recording_type: 'introduction'};
    const blocked = words.filter(w => w.id % 5 === 0).map(w => w.id);
    const candidates = [
        // The first candidate is part of the ordinary deck and must be excluded.
        {...words[0], audio_files: [...words[0].audio_files, {...intro, url: host + '83.mp3'}]},
        {id: 81, title: 'New', image: host + '81.svg', category_id: 64,
            audio_files: [intro, {url: host + '81.mp3', recording_type: 'isolation', option_blocked_ids: blocked}]}
    ];
    const result = await mount(page, {
        candidates, blockAudio: true, clipSeconds: {82: 2.6, 81: 1.7}, ...options
    });
    const {game} = result;
    // Step only the audio clock. Keep real decoding, rendering and pointer events.
    await page.evaluate(() => {
        window.gameTime = 1;
        Object.defineProperty(AudioContext.prototype, 'currentTime', {get: () => window.gameTime});
        window.advanceUntil = async condition => {
            for (let n = 0; n < 320 && !condition(); n++) {
                window.gameTime += 0.1;
                await new Promise(requestAnimationFrame);
            }
        };
    });
    await game.locator('#wr-unlock').click();
    await expect(game).toHaveAttribute('data-mode', 'play');
    let calls = 0;
    const next = () => page.evaluate(async index => {
        await window.advanceUntil(() => window.heard.length > index);
        return window.heard[index];
    }, calls++);
    const tile = id => game.locator('.orb:not([hidden]) img[src="' + host + id + '.svg"]').locator('..');
    const ordinary = async n => {
        for (let i = 0; i < n; i++) {
            const id = await next();
            expect(id).toBeLessThan(81);
            await tile(id).evaluate(el => el.click());
        }
    };
    return {...result, tile, ordinary, next, blocked};
}

test('new word rounds interleave calls, preserve both recordings, and require three clean checks', async ({page}) => {
    await page.setViewportSize({width: 390, height: 844});
    const {game, events, errors, scores, tile, ordinary, next, blocked} = await mountLearning(page);
    await ordinary(10);
    await expect(game.locator('#wr-score')).toHaveText('170');
    const regular = await game.locator('.orb:not([hidden])').first().evaluate(el => el.offsetWidth);
    expect(await next()).toBe(82);
    const choices = game.locator('.orb:not([hidden])');
    await expect(choices).toHaveCount(1);
    expect((await tile(81).boundingBox()).width).toBeGreaterThan(regular * 2);
    await tile(81).click();
    await expect(tile(81)).toBeDisabled();
    await game.locator('#wr-stop').click();
    await expect(game).toHaveAttribute('data-mode', 'paused');
    await game.locator('#wr-resume').click();
    await expect(game).toHaveAttribute('data-mode', 'play');
    expect(await next()).toBe(81);
    await expect(choices).toHaveCount(1);
    await expect(game.locator('#wr-score')).toHaveText('170');
    const check = async (gap, count, mistake = false) => {
        await ordinary(gap);
        expect(await next()).toBe(81);
        await expect(choices).toHaveCount(count);
        const stars = game.locator('.wr-study-stars .wr-earned');
        await expect(stars).toHaveCount(count - 2);
        const ids = await choices.locator('img').evaluateAll(imgs =>
            imgs.map(img => parseInt(new URL(img.src).pathname.slice(1), 10)));
        expect(ids.filter(id => blocked.includes(id))).toEqual([]);
        expect(new Set(ids).size).toBe(count);
        if (count === 4) expect((await tile(81).boundingBox()).width).toBeCloseTo(regular, 0);
        if (mistake) await tile(ids.find(id => id !== 81)).click();
        expect(await page.evaluate(() => window.learned)).toEqual([]);
        await tile(81).click();
        await expect(stars).toHaveCount(count - (mistake ? 2 : 1));
    };
    await check(1, 2, true);
    await check(3, 2);
    await check(2, 3);
    await check(2, 4);
    expect(await page.evaluate(() => window.learned)).toEqual([81]);
    const starts = await page.evaluate(() => window.starts);
    for (let i = 1; i < starts.length; i++) {
        expect(starts[i].time - starts[i - 1].time).toBeGreaterThanOrEqual(starts[i - 1].duration + 0.249);
    }
    await game.locator('#wr-close').click();
    await expectResult(game, 'new');
    await expect(game.locator('#wr-hits')).toHaveText('18');
    await expect(game.locator('#wr-coins')).toHaveText('+18');
    expect(scores).toEqual([450]);
    await expect.poll(() => events.filter(e => e.event_type === 'word_outcome').length).toBe(18);
    expect(events.some(e => e.word_id === 81)).toBe(false);
    expect(errors).toEqual([]);
});

test('new word rounds wait for an intro tap, survive rotation and retry missed checks', async ({page}) => {
    await page.emulateMedia({reducedMotion: 'reduce'});
    await page.setViewportSize({width: 844, height: 390});
    const {game, events, errors, tile, ordinary, next} = await mountLearning(page, {guest: true, tiny: true});
    await ordinary(10);
    expect(await next()).toBe(82);
    expect(await next()).toBe(81);
    await page.evaluate(() => {
        const until = window.gameTime + 3;
        return window.advanceUntil(() => window.gameTime >= until);
    });
    await page.setViewportSize({width: 390, height: 844});
    await expect(tile(81)).toBeInViewport({ratio: 1});
    await tile(81).click();
    for (const gap of [1, 3]) {
        await ordinary(gap);
        expect(await next()).toBe(81);
        await expect(game.locator('.orb:not([hidden])')).toHaveCount(2);
        // The first pair goes by untouched. The second must be another pair.
    }
    await tile(81).click();
    expect(await page.evaluate(() => window.learned)).toEqual([]);
    await game.locator('#wr-close').click();
    await expect(game).toHaveAttribute('data-mode', 'result');
    await expect(game.locator('#wr-hits')).toHaveText('14');
    expect(events).toEqual([]);
    expect(errors).toEqual([]);
});

test('new word rounds skip a broken introduction without blocking the ordinary game', async ({page}) => {
    const {game, errors, ordinary} = await mountLearning(page);
    let requests = 0;
    await page.route(host + '82.mp3', route => {
        requests++;
        return route.abort();
    });
    await ordinary(12);
    expect(requests).toBe(1);
    await expect(game.locator('#wr-streak')).toHaveText('12');
    expect(await page.evaluate(() => window.learned)).toEqual([]);
    expect(errors).toEqual([]);
});

test('a fractional phone height keeps the first picture in the bottom 40%', async ({page}) => {
    await page.setViewportSize({width: 390, height: 844});
    const {game} = await mount(page, {blockAudio: true});
    await expect(game.locator('#wr-unlock')).toBeVisible();
    await page.evaluate(() => {
        // The board is 776.484375 CSS pixels tall but clientHeight reports 776.
        // Freeze the opening frame and prefer the highest available row.
        Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => 1});
        Math.random = () => 0;
        window.allowAudio();
    });
    await page.waitForFunction(() => window.starts.length === 1);
    expectFreshTargets(await page.evaluate(() => window.starts));
});

for (const [width, height, columns] of [[390, 844, 4], [1366, 860, 5], [844, 390, 5]]) {
    test(`the first call is visible in exactly two rows at ${width}x${height} before more scroll in`, async ({page}) => {
        await page.setViewportSize({width, height});
        const {game, errors} = await mount(page, {blockAudio: true});
        await expect(game.locator('#wr-unlock')).toBeVisible();
        await page.evaluate(() => {
            window.gameTime = 1;
            Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => window.gameTime});
            window.allowAudio();
        });
        await page.waitForFunction(() => window.heard.length === 1);
        await expect(game.locator('.digits .wr-gem')).toBeVisible();
        await expect(game.locator('.digits .wr-family-coin')).toHaveCount(0);
        const opening = await game.evaluate(root => {
            const field = root.querySelector('.field').getBoundingClientRect();
            const rows = new Map();
            const tiles = [...root.querySelectorAll('.orb:not([hidden])')];
            let target = false;
            for (const tile of tiles) {
                const rect = tile.getBoundingClientRect();
                const image = tile.querySelector('img');
                if (tile.disabled || !decoded.has(image) || rect.top < field.top || rect.bottom > field.bottom) {
                    throw new Error('Every opening picture must be ready and fully visible');
                }
                rows.set(rect.top, (rows.get(rect.top) || 0) + 1);
                if (image.src === location.origin + '/' + window.heard[0] + '.svg') target = true;
            }
            return {target, rows: [...rows.values()], calls: window.starts};
        });
        expect(opening.rows).toEqual([columns, columns]);
        expect(opening.target).toBe(true);
        expectFreshTargets(opening.calls);
        // The remaining rows arrive from below. Never fill the blank upper area in place.
        const entering = await game.evaluate(async root => {
            const tiles = () => [...root.querySelectorAll('.orb:not([hidden])')];
            const first = new Set(tiles());
            for (let frame = 0; frame < 50; frame++) {
                window.gameTime += 0.1;
                await new Promise(requestAnimationFrame);
                const added = tiles().filter(el => !first.has(el));
                if (added.length) return added.every(el =>
                    el.getBoundingClientRect().top >= root.querySelector('.field').getBoundingClientRect().bottom - 1);
            }
            return false;
        });
        expect(entering).toBe(true);
        expect(errors).toEqual([]);
    });
}

test('a guest can play and pause from the public card without account writes or coin claims', async ({page}) => {
    const {game, decks, events, scores, errors} = await mount(page, {guest: true, fromCard: true, tiny: true});
    await answer(page, game, 0);
    await game.locator('#wr-stop').click();
    await game.locator('#wr-resume').click();
    await game.locator('#wr-close').click();
    await expect(game.locator('#wr-final-score')).toHaveText('10');
    await expect(game.locator('.wr-total .wr-gem')).toBeVisible();
    await expect(game.locator('.wr-earnings')).toBeHidden();
    await expect(game.locator('#wr-best')).toBeHidden();
    await expect(game.locator('#wr-retry-score')).toBeHidden();
    await game.locator('#wr-done').click();
    await expect(game).toHaveCount(0);
    expect(decks).toHaveLength(1);
    expect({events, scores, errors}).toEqual({events: [], scores: [], errors: []});
});

test('a learner with too few compatible pictures finishes the study pages before requesting a starter', async ({page}) => {
    const {game, decks, errors} = await mount(page, {deckResponse: n => ({json: {success: true, data: {
        words: n === 1 ? words.slice(0, 4) : n === 2 ? words.slice(4, 8) : words.slice(8, 24),
        more: n === 1, cursor: n === 1 ? 'second' : ''
    }}})});
    await expect(game).toHaveAttribute('data-mode', 'play');
    expect(decks.map(d => [d.cursor, d.starter])).toEqual([['', undefined], ['second', undefined], ['', '1']]);
    expect(errors).toEqual([]);
});

test('goals win the opening deal and spoken calls despite slow media and a conflicting goal', async ({page}) => {
    await page.setViewportSize({width: 390, height: 844});
    const ranked = words.slice(0, 24).map(word => ({
        ...word, game_priority: ({1: 14, 2: 9, 3: 8})[word.id] || 0
    }));
    await page.addInitScript(() => {
        // Make the best goal finish late and deal the first card on the right.
        Math.random = () => 0.999;
        let release, others = 0;
        const wait = new Promise(resolve => { release = resolve; });
        const decode = HTMLImageElement.prototype.decode;
        HTMLImageElement.prototype.decode = async function () {
            await decode.call(this);
            if (this.src.endsWith('/1.svg')) await wait;
            else if (++others === 6) release();
        };
    });
    const {game, errors} = await mount(page, {blockAudio: true, deckResponse: () =>
        ({json: {success: true, data: {words: ranked, cursor: '', more: false}}})});
    await expect(game.locator('#wr-unlock')).toBeVisible();
    await expect(game.locator('.orb img[src="' + host + '2.svg"]')).toHaveCount(0);
    const position = await game.locator('.orb img[src="' + host + '1.svg"]').boundingBox();
    expect(position.x).toBeGreaterThan(260);
    await page.evaluate(() => {
        // A random target would now favor the opposite side.
        Math.random = () => 0;
        window.gameTime = 1;
        Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => window.gameTime});
        window.allowAudio();
    });
    // Leave the first card on screen so its conflicting alternative stays excluded.
    await page.waitForFunction(() => window.heard.length === 1);
    await page.waitForFunction(() => {
        if (window.heard.length >= 2) return true;
        window.gameTime += 0.1;
    });
    expect(await page.evaluate(() => window.heard)).toEqual([1, 3]);
    expectFreshTargets(await page.evaluate(() => window.starts));
    expect(errors).toEqual([]);
});

test('a goal on a small deck waits its turn behind unheard cards when it returns', async ({page}) => {
    const ranked = words.filter(w => w.id % 2).slice(0, 6).map(w => ({...w, game_priority: w.id === 1 ? 8 : 0}));
    const {errors} = await serve(page, {deckResponse: () =>
        ({json: {success: true, data: {words: ranked, cursor: '', more: false}}})});
    for (const script of ['flashcard-widget/option-conflicts', 'word-rush-deck']) {
        await page.addScriptTag({path: path.join(root, 'js', script + '.js')});
    }
    const order = await page.evaluate(async () => {
        const ac = new AudioContext();
        const deck = LLWordRushDeck.create({wordsetId: 77, nonce: 'rush', ajaxUrl: '/ajax'}, ac);
        await deck.prepare(6);
        const goal = deck.take([]);
        deck.call(goal);
        deck.release(goal);
        const fresh = deck.take([]);
        const next = deck.pickTarget([{item: goal}, {item: fresh}]);
        deck.close();
        await ac.close();
        return [goal.id, fresh.id, next.item.id];
    });
    expect(order[0]).toBe(1);
    expect(order[1]).not.toBe(1);
    expect(order[2]).toBe(order[1]);
    expect(errors).toEqual([]);
});

test('the study deck continues beyond the initial batch without dealing conflicting isolation choices', async ({page}) => {
    const {decks, errors} = await serve(page);
    for (const script of ['flashcard-widget/option-conflicts', 'word-rush-deck']) {
        await page.addScriptTag({path: path.join(root, 'js', script + '.js')});
    }
    const visited = await page.evaluate(async () => {
        const ac = new AudioContext();
        const deck = LLWordRushDeck.create({wordsetId: 77, nonce: 'rush', ajaxUrl: '/ajax'}, ac);
        await deck.prepare(16);
        const board = [], ids = new Set();
        for (let frame = 0; frame < 200 && ![...ids].some(id => id > 48); frame++) {
            const item = deck.take(board);
            if (item) {
                board.push({item});
                if (board.some(other => item.id !== other.item.id && Math.ceil(item.id / 2) === Math.ceil(other.item.id / 2))) {
                    throw new Error('Conflicting isolation choices on the board');
                }
                ids.add(item.id);
                deck.call(item);
                if (board.length === 12) deck.release(board.shift().item);
            }
            await new Promise(resolve => requestAnimationFrame(resolve));
        }
        deck.close();
        await ac.close();
        return [...ids];
    });
    expect(decks.map(d => d.cursor)).toEqual(['', 'second']);
    expect(visited.some(id => id > 48)).toBe(true);
    expect(errors).toEqual([]);
});

for (const mobile of [false, true]) {
    test.describe(mobile ? 'Word Rush on phone' : 'Word Rush on desktop', () => {
        test.use(mobile ? {hasTouch: true, viewport: {width: 390, height: 844}} : {viewport: {width: 1366, height: 860}});
        test('new calls wait for a fresh picture when the last few drift too high', async ({page}) => {
            const {game, errors} = await mount(page, {tiny: true, blockAudio: true});
            await expect(game.locator('#wr-unlock')).toBeVisible();
            await page.evaluate(() => {
                window.gameTime = 1;
                Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => window.gameTime});
                Math.random = () => 0; // Exercise the highest eligible row first.
            });
            await page.evaluate(() => window.allowAudio());
            await expect(game).toHaveAttribute('data-mode', 'play');
            const result = await page.evaluate(async () => {
                const advance = async () => {
                    window.gameTime += 0.1;
                    await new Promise(requestAnimationFrame);
                };
                // All six initial tiles have crossed halfway before the third call is due.
                for (let i = 0; i < 50; i++) await advance();
                const beforeRefill = window.heard.length;
                for (let i = 0; i < 240 && window.heard.length < 3; i++) await advance();
                return {beforeRefill, calls: window.starts};
            });
            expect(result.beforeRefill).toBe(2);
            expect(result.calls).toHaveLength(3);
            expectFreshTargets(result.calls);
            expect(errors).toEqual([]);
        });

        test('rounded squares accept all open calls in any order and count one wrong attempt on the oldest', async ({page}) => {
            const {game, events, decks, scores, errors} = await mount(page, {blockAudio: true});
            await expect(game.locator('#wr-unlock')).toBeVisible();
            await expect(game.locator('#wr-timed,#wr-free,#wr-clock,#wr-end,.banner,footer')).toHaveCount(0);
            expect(await game.locator('.orb:not([hidden]) img').evaluateAll(images =>
                images.length >= 6 && images.every(img => decoded.has(img) && img.complete && img.naturalWidth > 0)
            )).toBe(true);
            expect(decks[0]).toMatchObject({wordset_id: '77', nonce: 'rush'});
            expect(events).toEqual([]);
            // Choose the lowest eligible first tile so it survives the two full intervals before tap three.
            await page.evaluate(() => {
                const random = Math.random;
                Math.random = () => {
                    if (!window.heard.length) return 0.999;
                    Math.random = random;
                    return random();
                };
            });
            await game.locator('#wr-unlock').click();
            await page.waitForFunction(() => window.heard.length >= 3, null, {timeout: 10000});
            await page.evaluate(() => new Promise(requestAnimationFrame));
            const [first, second, third] = await page.evaluate(() => window.heard);
            expect(new Set([first, second, third]).size).toBe(3);
            const shape = await game.evaluate((root, columns) => {
                const field = root.querySelector('.field');
                // The last row is waiting to enter below the screen.
                const rows = root.querySelectorAll('.orb').length / columns - 1;
                const buttons = [...field.querySelectorAll('.orb:not([hidden])')];
                const boxes = buttons.map(button => button.getBoundingClientRect());
                const overlap = boxes.some((a, i) => boxes.slice(i + 1).some(b =>
                    a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom));
                const img = buttons[0].querySelector('img');
                return {
                    overlap, cell: Math.min(field.clientWidth / columns, field.clientHeight / rows),
                    width: img.clientWidth, height: img.clientHeight, radius: getComputedStyle(img).borderRadius
                };
            }, mobile ? 4 : 5);
            expect(shape.overlap).toBe(false);
            expect(shape.width).toBeGreaterThanOrEqual(shape.cell * 0.89);
            expect(Math.abs(shape.width - shape.height)).toBeLessThan(2);
            expect(parseFloat(shape.radius)).toBeGreaterThan(0);
            expect(parseFloat(shape.radius)).toBeLessThan(shape.radius.includes('%') ? 50 : shape.width / 2);

            // The squares move continuously, so tap their current coordinates instead of waiting for stability.
            async function tap(id) {
                const p = await game.evaluate((root, target) => {
                    const rect = root.querySelector('.field').getBoundingClientRect();
                    for (const img of root.querySelectorAll('.orb:not([hidden]) img[src]')) {
                        const word = parseInt(new URL(img.src).pathname.slice(1), 10);
                        if (target ? word !== target : window.heard.includes(word)) continue;
                        const box = img.getBoundingClientRect();
                        const y = (Math.max(box.top, rect.top) + Math.min(box.bottom, rect.bottom)) / 2;
                        if (!target && y < rect.top + rect.height * 0.4) continue;
                        if (box.width && y > rect.top + 5 && y < rect.bottom - 5 && y > box.top && y < box.bottom) {
                            return {x: box.x + box.width / 2, y};
                        }
                    }
                }, id);
                expect(p).toBeTruthy();
                if (mobile) await page.touchscreen.tap(p.x, p.y);
                else await page.mouse.click(p.x, p.y);
            }
            // Capture the actual moving button nodes for both hit types.
            await game.evaluate(root => {
                window.selected = [];
                root.addEventListener('pointerdown', e => {
                    const tile = e.target.closest('.orb');
                    if (tile) selected.push(tile);
                }, true);
            });
            await tap(null);
            for (const id of [third, first, second]) await tap(id);
            // The correction gives partial credit without advancing or erasing the two clean hits.
            await expect(game.locator('#wr-score')).toHaveText('25');
            await expect(game.locator('#wr-streak')).toHaveText('2');
            await expect(game.locator('#wr-multiplier')).toBeHidden();
            // Three padded calls trigger backlog recovery before the wrong tap. Three hits then restore one bar.
            await expect(game.locator('.meter .on')).toHaveCount(1);
            // The old refill would pop a new image into each gap after 550 ms.
            await page.waitForTimeout(750);
            expect(await page.evaluate(() => selected.length === 4 && selected.every(tile =>
                tile.hidden && tile.disabled && !tile.childElementCount))).toBe(true);
            await game.locator('#wr-stop').click();
            await expect(game).toHaveAttribute('data-mode', 'paused');
            await expect(game.locator('#wr-resume')).toBeVisible();
            await expect.poll(() => events.length).toBe(7);
            expect(events.filter(e => e.event_type === 'word_exposure').map(e => e.word_id)).toEqual([first, third, second]);
            expect(events.filter(e => e.event_type === 'word_outcome').map(e => [e.word_id, e.is_correct, e.had_wrong_before]))
                .toEqual([[first, false, false], [third, true, false], [first, true, true], [second, true, false]]);
            for (const event of events) {
                expect(event).toMatchObject({mode: 'practice', wordset_id: 77, category_id: 64,
                    payload: {recording_type: 'isolation', game_slug: 'word-rush'}});
            }
            await game.locator('#wr-resume').click();
            await expect(game).toHaveAttribute('data-mode', 'play');
            await expect(game.locator('#wr-score')).toHaveText('25');
            expect(scores).toEqual([]);
            await game.locator('#wr-close').click();
            await expectResult(game, 'new');
            await expect(game.locator('#wr-final-score')).toHaveText('25');
            await expect(game.locator('.wr-total .wr-gem')).toBeVisible();
            await expect(game.locator('.wr-earnings .wr-family-coin')).toBeVisible();
            await expect(game.locator('#wr-coins')).toHaveText('+3');
            await expect(game.locator('#wr-hits')).toHaveText('3');
            await expect(game.locator('#wr-peak')).toHaveText('2');
            await expect(game.locator('#wr-best')).toBeHidden();
            await expect(game.locator('canvas.wr-confetti')).toBeVisible();
            expect(await page.evaluate(() => window.exits)).toBe(0);
            await game.locator('#wr-done').click();
            await expect(game).toHaveCount(0);
            expect(scores).toEqual([25]);
            expect(events).toHaveLength(7);
            expect(await page.evaluate(() => window.exits)).toBe(1);
            expect(errors).toEqual([]);
        });
    });
}

for (const clipSeconds of [0.25, 2]) {
    test('the next word waits for the full interval after a ' + clipSeconds + 's recording', async ({page}) => {
        const {game, errors} = await mount(page, {clipSeconds, blockAudio: true});
        await page.evaluate(() => {
            window.gameTime = 1;
            Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => window.gameTime});
        });
        await game.locator('#wr-unlock').click();
        await page.waitForFunction(() => {
            if (window.heard.length === 2) return true;
            window.gameTime += 0.05;
        }, null, {timeout: 5000});
        const [first, second] = await page.evaluate(() => window.starts);
        expect(first).toMatchObject({duration: clipSeconds, rate: 1});
        const expected = Math.max(1.4, clipSeconds) + 0.8; // Starting pace still adds its own gap.
        expect(second.time - first.time).toBeGreaterThanOrEqual(expected - 0.001);
        expect(second.time - first.time).toBeLessThan(expected + 0.051);
        expect(errors).toEqual([]);
    });
}

for (const quickTap of [false, true]) {
    test('a long clip limits board travel before a short word, quick tap = ' + quickTap, async ({page}) => {
        await page.setViewportSize({width: 390, height: 844});
        const ranked = words.map(word => ({...word, game_priority: word.id === 1 ? 10 : 0}));
        const {game, errors} = await mount(page, {
            blockAudio: true, clipSeconds: {1: 4.5, default: 0.25},
            deckResponse: () => ({json: {success: true, data: {words: ranked, cursor: '', more: false}}})
        });
        await expect(game.locator('#wr-unlock')).toBeVisible();
        await page.evaluate(() => {
            window.gameTime = 1;
            Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => window.gameTime});
            Math.random = () => 0;
            window.allowAudio();
        });
        await page.waitForFunction(() => window.heard.length === 1);
        expect(await page.evaluate(() => window.heard)).toEqual([1]);
        if (quickTap) await answer(page, game, 0);
        const {travel, calls} = await game.evaluate(async root => {
            const field = root.querySelector('.field').getBoundingClientRect();
            const tile = root.querySelector('.orb:not([hidden])');
            const y = () => tile.getBoundingClientRect().top / field.height;
            const start = y();
            for (let i = 0; i < 45; i++) {
                window.gameTime += 0.1;
                await new Promise(requestAnimationFrame);
            }
            const travel = start - y();
            for (let i = 0; i < 20 && window.heard.length < 2; i++) {
                window.gameTime += 0.1;
                await new Promise(requestAnimationFrame);
            }
            return {travel, calls: window.starts};
        });
        // 1.4 seconds of travel at the starting pace, including the opening lane stagger.
        expect(travel).toBeGreaterThan(0.1);
        expect(travel).toBeLessThan(0.21);
        expect(calls).toHaveLength(2);
        expect(calls[0]).toMatchObject({duration: 4.5, rate: 1});
        expect(calls[1]).toMatchObject({duration: 0.25, rate: 1});
        expect(calls[1].time - calls[0].time).toBeGreaterThanOrEqual(quickTap ? 5.197 : 5.299);
        expectFreshTargets(calls);
        expect(errors).toEqual([]);
    });
}

test('resuming replays only the newest unanswered recording and preserves retries', async ({page}) => {
    const {game, events, errors} = await mount(page, {blockAudio: true});
    await page.evaluate(() => {
        // Freeze at the second prompt so no new call can mask a missing or extra replay.
        window.gameTime = 1;
        Math.random = () => 0; // The first picture will be above halfway on replay.
        Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => window.gameTime});
        const start = AudioBufferSourceNode.prototype.start;
        window.offsets = [];
        AudioBufferSourceNode.prototype.start = function (...args) {
            window.offsets.push(args[1] ?? 0);
            return start.apply(this, args);
        };
    });
    await game.locator('#wr-unlock').click();
    await page.waitForFunction(() => {
        if (window.heard.length === 2) return true;
        window.gameTime += 0.1;
    });
    const [first, second] = await page.evaluate(() => window.heard);
    const resume = async (expected, pending) => {
        await expect(game).toHaveAttribute('data-mode', 'paused');
        await game.locator('#wr-resume').click();
        await expect(game).toHaveAttribute('data-mode', 'play');
        expect(await page.evaluate(() => window.heard)).toEqual(expected);
        await expect(game.locator('.dots .on')).toHaveCount(pending);
    };
    await game.locator('#wr-stop').click();
    await resume([first, second, second], 2);
    await answer(page, game, 1);
    await game.evaluate(root => {
        const wrong = [...root.querySelectorAll('.orb:not([hidden]) img')].find(img =>
            !window.heard.includes(parseInt(new URL(img.src).pathname.slice(1), 10)));
        wrong.parentElement.click();
        Object.defineProperty(document, 'hidden', {configurable: true, value: true});
        document.dispatchEvent(new Event('visibilitychange'));
        delete document.hidden;
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await resume([first, second, second, first], 1);
    expect(await page.evaluate(() => window.starts.at(-1).center)).toBeLessThan(0.5);
    await answer(page, game, 0);
    await game.locator('#wr-stop').click();
    await resume([first, second, second, first], 0);
    expect(await page.evaluate(() => window.offsets)).toEqual([0, 0, 0, 0]);
    await expect(game.locator('#wr-score')).toHaveText('15');
    await expect.poll(() => events.length).toBe(5);
    expect(events.at(-1)).toMatchObject({word_id: first, is_correct: true, had_wrong_before: true});
    expect(errors).toEqual([]);
});

for (const reducedMotion of ['no-preference', 'reduce']) {
    test('wrong taps show a cross and corrections show points separately from the one earned coin with motion set to ' + reducedMotion, async ({page}) => {
        await page.emulateMedia({reducedMotion});
        const {game, events, errors} = await mount(page, {blockAudio: true});
        // Hold game time between frames so a slow machine cannot miss brief feedback.
        await page.evaluate(() => {
            window.gameTime = 1;
            Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => window.gameTime});
        });
        await game.locator('#wr-unlock').click();
        await page.waitForFunction(() => window.heard.length === 1);
        const result = await game.evaluate(async root => {
            const advance = async frames => {
                for (let n = 0; n < frames; n++) {
                    window.gameTime += 0.05;
                    await new Promise(requestAnimationFrame);
                }
            };
            function feedback(selector) {
                return [...root.querySelectorAll(selector)].map(el => {
                    const box = el.getBoundingClientRect();
                    const x = box.x + box.width / 2, y = box.y + box.height / 2;
                    return {
                        x, y, visible: box.width > 0 && box.height > 0 && Number(getComputedStyle(el).opacity) > 0,
                        blocksTaps: el.contains(document.elementFromPoint(x, y))
                    };
                });
            }
            const field = root.querySelector('.field').getBoundingClientRect();
            const choices = [...root.querySelectorAll('.orb:not([hidden])')];
            const target = choices.find(el => parseInt(new URL(el.firstElementChild.src).pathname.slice(1), 10) === window.heard[0]);
            const distractor = choices.find(el => el !== target && el.getBoundingClientRect().bottom < field.bottom);
            distractor.click();
            await advance(1);
            const wrong = feedback('.wr-wrong'), unearned = feedback('.wr-points');
            target.click();
            await advance(1);
            const gain = root.querySelector('.wr-points .wr-gem + b')?.textContent;
            const points = feedback('.wr-points'), wrongLater = feedback('.wr-wrong');
            await advance(5);
            const later = feedback('.wr-points');
            await advance(14);
            return {
                wrong, wrongLater, unearned, gain, points, later, remaining: feedback('.wr-wrong, .wr-points'),
                gaps: [target, distractor].every(el => el.hidden && el.disabled && !el.childElementCount)
            };
        });
        expect(result.wrong).toEqual([expect.objectContaining({visible: true, blocksTaps: false})]);
        expect(result.unearned).toEqual([]);
        expect(result.gain).toBe('+5');
        expect(result.points).toEqual([expect.objectContaining({visible: true, blocksTaps: false})]);
        expect(result.later).toHaveLength(1);
        if (reducedMotion === 'reduce') {
            expect(result.wrongLater).toEqual(result.wrong);
            expect(result.later).toEqual(result.points);
        } else {
            expect(result.points[0].y - result.later[0].y).toBeGreaterThan(10);
        }
        expect(result.remaining).toEqual([]);
        expect(result.gaps).toBe(true);
        await expect(game.locator('#wr-score')).toHaveText('5');
        await expect(game.locator('#wr-streak')).toHaveText('0');
        await game.locator('#wr-close').click();
        await expectResult(game, 'new');
        await expect(game.locator('#wr-coins')).toHaveText('+1');
        await expect(game.locator('.wr-coin-shower .wr-family-coin')).toHaveCount(reducedMotion === 'reduce' ? 0 : 1);
        await expect(game.locator('canvas.wr-confetti')).toHaveCount(reducedMotion === 'reduce' ? 0 : 1);
        await game.locator('#wr-close').click();
        await expect(game).toHaveCount(0);
        await expect.poll(() => events.filter(e => e.event_type === 'word_outcome').map(e => e.is_correct))
            .toEqual([false, true]);
        expect(errors).toEqual([]);
    });
}

test('a phone recovers from truncated deck JSON without another tap', async ({page}) => {
    await page.setViewportSize({width: 390, height: 844});
    const {game, decks, events, scores, errors} = await mount(page, {
        tiny: true,
        deckResponse: n => n === 1 && {status: 200, contentType: 'application/json', body: '{"success":true,"data":{"words":['}
    });
    await expect(game).toHaveAttribute('data-mode', 'play', {timeout: 10000});
    await expect(game.locator('.dots .on')).toHaveCount(1);
    expect(decks.map(d => d.cursor)).toEqual(['', '']);
    expect({events, scores, errors}).toEqual({events: [], scores: [], errors: []});
});

test('a failed refill leaves the short first page playable and retries the same cursor', async ({page}) => {
    let release;
    const refill = new Promise(resolve => { release = resolve; });
    const {game, decks, events, scores, errors} = await mount(page, {
        deckResponse: n => n === 1 ? shortPage : n === 2 ? unavailable : refill
    });
    try {
        await expect(game).toHaveAttribute('data-mode', 'play', {timeout: 10000});
        await expect(game.locator('.orb:not([hidden]) img')).toHaveCount(8);
        await expect.poll(() => decks.map(d => d.cursor), {timeout: 10000}).toEqual(['', 'second', 'second']);
    } finally {
        release();
    }
    await page.waitForFunction(() => [...document.querySelectorAll('#ll-wordrush .orb img')]
        .some(img => parseInt(new URL(img.src).pathname.slice(1), 10) > 48), null, {timeout: 10000});
    await expect(game.locator('#wr-score')).toHaveText('0');
    expect({events, scores, errors}).toEqual({events: [], scores: [], errors: []});
});

test('a persistent deck outage stops after three attempts and Try again can recover', async ({page}) => {
    const {game, decks, events, scores, errors} = await mount(page, {
        tiny: true, deckResponse: n => n <= 3 && unavailable
    });
    await expect(game).toHaveAttribute('data-mode', 'error', {timeout: 10000});
    expect(decks).toHaveLength(3);
    await expect(game.locator('#wr-result')).toHaveText('loadError');
    await game.locator('#wr-start').click();
    await expect(game).toHaveAttribute('data-mode', 'play', {timeout: 10000});
    expect(decks).toHaveLength(4);
    expect({events, scores, errors}).toEqual({events: [], scores: [], errors: []});
});

test('a forbidden deck page neither retries nor exposes the partial board', async ({page}) => {
    const {game, decks, events, scores, errors} = await mount(page, {
        deckResponse: n => n === 1 ? shortPage : {status: 403, json: {success: false, data: {code: 'forbidden'}}}
    });
    await expect(game).toHaveAttribute('data-mode', 'error');
    expect(decks.map(d => d.cursor)).toEqual(['', 'second']);
    await expect(game.locator('.orb img')).toHaveCount(0);
    expect(await page.evaluate(() => window.heard)).toEqual([]);
    await expect(game.locator('#wr-result')).toHaveText('sessionError');
    await game.getByRole('button', {name: 'reload'}).click();
    await expect(page).toHaveURL(host + '?ll_game=word-rush');
    expect({events, scores, errors}).toEqual({events: [], scores: [], errors: []});
});

test('closing during a retry delay cancels the next deck request', async ({page}) => {
    // Keep the 500 ms retry window open even on a busy test machine.
    await page.clock.install({time: new Date('2026-01-01T12:00:00Z')});
    await page.clock.pauseAt(new Date('2026-01-01T12:01:00Z'));
    const first = page.waitForResponse(r => r.url() === host + 'ajax' && r.status() === 503);
    const {game, decks, events, scores, errors} = await mount(page, {deckResponse: () => unavailable});
    await (await first).finished();
    await page.clock.runFor(100);
    await game.locator('#wr-close').evaluate(button => button.click());
    await page.clock.runFor(700);
    await expect(game).toHaveCount(0);
    expect(decks).toHaveLength(1);
    expect({events, scores, errors}).toEqual({events: [], scores: [], errors: []});
});

test('one Games card click shows a visual loader then plays the first word once', async ({page}) => {
    let release;
    const hold = new Promise(resolve => { release = resolve; });
    const {game, events, scores, errors} = await mount(page, {hold, tiny: true, fromCard: true});
    try {
        await expect(game.locator('.wr-loader')).toBeVisible();
        await expect(game.locator('.wr-progress')).toBeAttached();
        expect(await game.locator('.wr-loader').evaluate(el => el.getAnimations({subtree: true}).length)).toBeGreaterThan(0);
        await expect(game.locator('[role=status]')).toHaveText('loading');
        expect((await game.locator('.sheet').innerText()).trim()).toBe('');
        expect(await page.evaluate(() => window.heard)).toEqual([]);
    } finally {
        release();
    }
    await expect(game.locator('.wr-loader')).toBeHidden();
    await expect(game.locator('#wr-unlock')).toBeHidden();
    await expect.poll(() => page.evaluate(() => window.heard.length)).toBe(1);
    await expect(game).toHaveAttribute('data-mode', 'play');
    await expect(game.locator('#wr-start')).toBeHidden();
    await expect(game.locator('.dots .on')).toHaveCount(1);
    await expect(game.locator('.orb:not([hidden])')).toHaveCount(6);
    await game.locator('#wr-close').click();
    await expectResult(game, 'none');
    await game.locator('#wr-done').click();
    expect(scores).toEqual([0]);
    expect(events).toEqual([]);
    expect(errors).toEqual([]);
});

test('a tab hidden during loading starts when visible without requiring a gesture', async ({page}) => {
    let release;
    const hold = new Promise(resolve => { release = resolve; });
    const {game, errors} = await mount(page, {hold, tiny: true});
    await page.evaluate(() => {
        Object.defineProperty(document, 'hidden', {configurable: true, value: true});
        document.dispatchEvent(new Event('visibilitychange'));
    });
    release();
    await expect(game.locator('.orb img')).toHaveCount(6);
    expect(await page.evaluate(() => window.heard)).toEqual([]);
    await page.evaluate(() => {
        delete document.hidden;
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await expect(game).toHaveAttribute('data-mode', 'play');
    await expect.poll(() => page.evaluate(() => window.heard.length)).toBe(1);
    expect(errors).toEqual([]);
});

for (const delayed of [false, true]) {
    test(delayed ? 'delayed audio permission starts play on its own' : 'blocked audio offers an accessible speaker icon',
        async ({page}) => {
            const {game, errors} = await mount(page, {tiny: true, blockAudio: true});
            const speaker = game.locator('#wr-unlock');
            await expect(speaker).toBeVisible();
            await expect(speaker).toHaveAccessibleName('play');
            await expect(speaker.locator('svg')).toBeVisible();
            expect((await speaker.innerText()).trim()).toBe('');
            expect(await page.evaluate(() => window.heard)).toEqual([]);
            if (delayed) await page.evaluate(() => window.allowAudio());
            else await speaker.press('Enter');
            await expect(game).toHaveAttribute('data-mode', 'play');
            await expect(speaker).toBeHidden();
            await expect.poll(() => page.evaluate(() => window.heard.length)).toBe(1);
            expect(errors).toEqual([]);
        });
}

test('two mistakes at top speed ease off immediately and the existing word still scores', async ({page}) => {
    const {game, events, scores, errors} = await mount(page, {best: 125});
    await expect(game).toHaveAttribute('data-mode', 'play');
    for (let n = 0; n < 8; n++) await answer(page, game, n);
    await expect(game.locator('.meter .on')).toHaveCount(8);
    await expect(game.locator('#wr-score')).toHaveText('120');
    await expect(game.locator('#wr-multiplier')).toHaveText('×2');
    await page.waitForFunction(() => window.heard.length === 9);
    // Even the fastest streak leaves the full short-clip padding and a quarter-second gap.
    expect(await page.evaluate(() => window.starts[8].time - window.starts[7].time)).toBeGreaterThanOrEqual(1.65 - 0.001);
    const distractor = () => game.evaluate(root => {
        const field = root.querySelector('.field').getBoundingClientRect();
        const img = [...root.querySelectorAll('.orb:not([hidden]) img')].find(pic => {
            const rect = pic.getBoundingClientRect();
            const id = parseInt(new URL(pic.src).pathname.slice(1), 10);
            return rect.top > field.top && rect.bottom < field.bottom && !window.heard.includes(id);
        });
        img.parentElement.click();
    });
    await distractor();
    await expect(game.locator('.meter .on')).toHaveCount(6);
    await expect(game.locator('#wr-streak')).toHaveText('0');
    await expect(game.locator('#wr-multiplier')).toBeHidden();
    await page.waitForTimeout(250);
    await distractor();
    await expect(game.locator('.meter .on')).toHaveCount(0);
    await page.waitForTimeout(1400);
    expect(await page.evaluate(() => window.heard.length)).toBe(9);
    await answer(page, game, 8);
    await expect(game.locator('#wr-score')).toHaveText('125');
    await game.locator('#wr-stop').click();
    await page.keyboard.press('Escape');
    await expectResult(game, 'tie');
    await expect(game.locator('#wr-hits')).toHaveText('9');
    await expect(game.locator('#wr-peak')).toHaveText('8');
    await expect(game.locator('#wr-best')).toHaveText('125');
    await expect(game.locator('.wr-confetti')).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(game).toHaveCount(0);
    expect(scores).toEqual([125]);
    await expect.poll(() => events.filter(e => e.event_type === 'word_outcome').length).toBe(11);
    expect(events.at(-1)).toMatchObject({is_correct: true, had_wrong_before: true});
    expect(errors).toEqual([]);
});

test('the multiplier rewards each clean milestone and an expired call resets it without hurting Practice', async ({page}) => {
    const {game, events, scores, errors} = await mount(page, {best: 750, blockAudio: true});
    await page.evaluate(() => {
        window.gameTime = 1;
        Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => window.gameTime});
    });
    await game.locator('#wr-unlock').click();
    await expect(game).toHaveAttribute('data-mode', 'play');
    const milestones = await game.evaluate(async root => {
        const advance = async () => {
            window.gameTime += 0.1;
            await new Promise(requestAnimationFrame);
        };
        const report = [];
        let caught = 0;
        // Tap each clip as it starts. Only the game clock is accelerated.
        for (let frame = 0; frame < 400 && caught < 21; frame++) {
            await advance();
            if (window.heard.length === caught) continue;
            const id = window.heard[caught++];
            const img = root.querySelector('.orb:not([hidden]) img[src="' + location.origin + '/' + id + '.svg"]');
            img.parentElement.click();
            if ([4, 5, 10, 15, 20, 21].includes(caught)) {
                const multiplier = root.querySelector('#wr-multiplier');
                report.push([caught, Number(root.querySelector('#wr-score').textContent),
                    multiplier.hidden ? null : multiplier.textContent]);
            }
        }
        for (let n = 0; n < 200 && root.querySelector('#wr-streak').textContent !== '0'; n++) await advance();
        return report;
    });
    expect(milestones).toEqual([
        [4, 40, null], [5, 60, '×2'], [10, 170, '×3'], [15, 330, '×4'], [20, 540, '×5'], [21, 590, '×5']
    ]);
    expectFreshTargets(await page.evaluate(() => window.starts));
    await expect(game.locator('#wr-streak')).toHaveText('0');
    await expect(game.locator('#wr-multiplier')).toBeHidden();
    await expect(game.locator('#wr-score')).toHaveText('590');
    await game.locator('#wr-close').click();
    await expectResult(game, 'below');
    await expect(game.locator('#wr-final-score')).toHaveText('590');
    await expect(game.locator('#wr-coins')).toHaveText('+21');
    await expect(game.locator('#wr-best')).toHaveText('750');
    await expect(game.locator('#wr-peak')).toHaveText('21');
    await expect(game.locator('.wr-confetti')).toHaveCount(0);
    await game.locator('#wr-done').click();
    expect(scores).toEqual([590]);
    await expect.poll(() => events.filter(e => e.event_type === 'word_outcome').map(e => e.is_correct))
        .toEqual(Array(21).fill(true));
    expect(errors).toEqual([]);
});

test('a failed score check can be retried without awarding points or Practice credit twice', async ({page}) => {
    let release;
    const holdProgress = new Promise(resolve => { release = resolve; });
    const {game, scores, events, errors} = await mount(page, {best: 5, failScore: true, holdProgress});
    await answer(page, game, 0);
    await page.keyboard.press('Escape');
    await expectResult(game, 'error');
    await expect(game.locator('#wr-coins')).toHaveText('+1');
    await expect(game.locator('#wr-queued')).toBeVisible();
    await expect(game.locator('#wr-final-score')).toHaveText('10');
    await expect(game.locator('.wr-confetti')).toHaveCount(0);
    await game.locator('#wr-retry-score').click();
    await expectResult(game, 'new');
    await expect(game.locator('#wr-best')).toHaveText('5');
    release();
    await expect(game.locator('#wr-queued')).toBeHidden();
    await expect(game.locator('#wr-coins')).toHaveText('+1');
    await expect(game.locator('#wr-final-score')).toHaveText('10');
    await expect(game.locator('.wr-confetti')).toHaveCount(1);
    await game.locator('#wr-done').click();
    expect(scores).toEqual([10, 10]);
    await expect.poll(() => events.map(e => e.event_type)).toEqual(['word_exposure', 'word_outcome']);
    expect(errors).toEqual([]);
});

test('dismissing a pending score never submits it twice or reopens the result', async ({page}) => {
    let release;
    const holdScore = new Promise(resolve => { release = resolve; });
    const {game, scores, errors} = await mount(page, {holdScore});
    await answer(page, game, 0);
    await game.locator('#wr-close').click();
    await expectResult(game, 'pending');
    await expect(game.locator('#wr-final-score')).toHaveText('10');
    await expect.poll(() => scores.length).toBe(1);
    await expect(game.locator('.wr-confetti')).toHaveCount(0);
    const saved = page.waitForResponse(r => r.request().postData()?.includes('ll_tools_word_rush_score'));
    await game.locator('#wr-close').click();
    release();
    await saved;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(game).toHaveCount(0);
    expect(await page.evaluate(() => window.exits)).toBe(1);
    expect(scores).toEqual([10]);
    expect(errors).toEqual([]);
});

test('leaving the page submits an active run once without showing a scorecard', async ({page}) => {
    const {game, scores, errors} = await mount(page);
    await answer(page, game, 0);
    await page.evaluate(() => {
        window.dispatchEvent(new Event('pagehide'));
        window.dispatchEvent(new Event('pagehide'));
    });
    await expect.poll(() => scores).toEqual([10]);
    await expect(game).toHaveCount(0);
    expect(await page.evaluate(() => window.exits)).toBe(1);
    expect(errors).toEqual([]);
});

test('a backlog slows the board, waits for one word at a time and keeps running past a minute', async ({page}) => {
    const {game, events, errors} = await mount(page, {blockAudio: true});
    await expect(game.locator('#wr-unlock')).toBeVisible();
    // Step only the game clock. Keep the real decoding, deck, moving buttons and Practice tracker.
    const report = await game.evaluate(async root => {
        const frame = window.requestAnimationFrame.bind(window);
        let now = 0, tick;
        Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => now});
        window.requestAnimationFrame = cb => { tick = cb; return 1; };
        try {
            root.querySelector('#wr-unlock').click();
            while (!tick) await new Promise(resolve => frame(resolve));
            function advance(seconds) {
                const count = Math.round(seconds * 20);
                for (let n = 0; n < count; n++) {
                    now += 0.05;
                    tick();
                }
            }
            function travel() {
                const tile = [...root.querySelectorAll('.orb:not([hidden])')].find(el =>
                    new DOMMatrix(el.style.transform).m42 > 100);
                const y = () => new DOMMatrix(tile.style.transform).m42;
                const before = y();
                advance(0.25);
                return (before - y()) / root.querySelector('.field').clientHeight;
            }
            advance(1.7);
            const initial = travel();
            advance(5); // Allow five seconds of waiting after the first word's padded interval.
            const slowed = travel();
            const open = () => root.querySelectorAll('.dots .on').length;
            let maxAfterRecovery = 0;
            for (let n = 0; n < 64; n++) {
                advance(1);
                if (now > 23) maxAfterRecovery = Math.max(maxAfterRecovery, open());
                if (n % 4 === 0) await new Promise(resolve => frame(resolve));
            }
            return {initial, slowed, maxAfterRecovery, mode: root.dataset.mode, heard: window.heard.length};
        } finally {
            window.requestAnimationFrame = frame;
            delete AudioContext.prototype.currentTime;
        }
    });
    expect(report.initial).toBeGreaterThan(0.02);
    expect(report.slowed).toBeGreaterThan(0);
    expect(report.slowed).toBeLessThan(report.initial * 0.75);
    expect(report.maxAfterRecovery).toBe(1);
    expect(report.mode).toBe('play');
    expect(report.heard).toBeGreaterThanOrEqual(6);
    await game.locator('#wr-stop').click();
    await game.locator('#wr-close').click();
    await expectResult(game, 'none');
    await expect(game.locator('#wr-final-score')).toHaveText('0');
    await expect(game.locator('#wr-coins')).toHaveText('+0');
    await expect(game.locator('.wr-coin-shower .wr-family-coin')).toHaveCount(0);
    await expect(game.locator('.wr-confetti')).toHaveCount(0);
    await game.locator('#wr-done').click();
    expect(await page.evaluate(() => LLFlashcards.ProgressTracker.getQueueSize())).toBe(0);
    expect(events).toEqual([]);
    expect(errors).toEqual([]);
});

test('a first wrong attempt earns its Practice coin even if the player exits before correcting it', async ({page}) => {
    const {game, events} = await mount(page);
    await page.waitForFunction(() => window.heard.length === 1);
    await game.evaluate(root => {
        const wrong = [...root.querySelectorAll('.orb:not([hidden]) img')].find(img =>
            !window.heard.includes(parseInt(new URL(img.src).pathname.slice(1), 10)));
        wrong.parentElement.click();
        root.querySelector('#wr-close').click();
    });
    await expectResult(game, 'none');
    await expect(game.locator('#wr-hits')).toHaveText('0');
    await expect(game.locator('#wr-coins')).toHaveText('+1');
    await expect.poll(() => events.map(e => e.event_type)).toEqual(['word_exposure', 'word_outcome']);
});

for (const count of [10, 100]) {
    test('a run earning ' + count + ' family coins launches exactly that many on exit', async ({page}) => {
        await page.setViewportSize({width: 390, height: 844});
        const {game, errors, events} = await mount(page, {tiny: true, blockAudio: true, best: 10000});
        await expect(game.locator('#wr-unlock')).toBeVisible();
        await game.evaluate(async (root, target) => {
            // Step the game clock until all the calls have been answered. Use
            // real time for the shower and count each coin as it enters the DOM.
            const frame = window.requestAnimationFrame.bind(window);
            let now = 0, tick, answered = 0;
            Object.defineProperty(AudioContext.prototype, 'currentTime', {configurable: true, get: () => now});
            window.requestAnimationFrame = cb => { tick = cb; return 1; };
            try {
                root.querySelector('#wr-unlock').click();
                while (!tick) await new Promise(resolve => frame(resolve));
                while (answered < target && now < target * 10) {
                    if (window.heard.length > answered) {
                        const src = location.origin + '/' + window.heard[answered++] + '.svg';
                        root.querySelector('.orb:not([hidden]) img[src="' + src + '"]').parentElement.click();
                    }
                    now += 0.1;
                    tick();
                }
            } finally {
                window.requestAnimationFrame = frame;
                delete AudioContext.prototype.currentTime;
            }
            window.launched = 0;
            const layer = root.querySelector('.wr-coin-shower');
            new MutationObserver(changes => {
                for (const change of changes) window.launched += change.addedNodes.length;
            }).observe(layer, {childList: true});
            root.querySelector('#wr-close').click();
        }, count);
        await expectResult(game, 'below');
        await expect(game.locator('#wr-coins')).toHaveText('+' + count);
        await expect(game.locator('.wr-earnings .wr-family-coin')).toHaveCSS('background-image', /family-points-coin\.svg/);
        await expect(game.locator('.wr-coin-shower')).toHaveCSS('pointer-events', 'none');
        await expect.poll(() => page.evaluate(() => window.launched)).toBe(count);
        await expect(game.locator('.wr-coin-shower .wr-family-coin')).toHaveCount(0);
        expect(await page.evaluate(() => window.launched)).toBe(count);
        await expect.poll(() => events.filter(e => e.event_type === 'word_exposure').length).toBe(count);
        expect(errors).toEqual([]);
    });
}

test('closing while the study deck is loading cannot reopen the game or queue answers', async ({page}) => {
    let release;
    const hold = new Promise(resolve => { release = resolve; });
    const {game, events, decks, scores, errors} = await mount(page, {hold});
    await expect.poll(() => decks.length).toBeGreaterThan(0);
    await game.locator('#wr-close').click();
    release();
    await expect(game).toHaveCount(0);
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    expect(await page.evaluate(() => [window.heard, window.exits])).toEqual([[], 1]);
    expect(scores).toEqual([]);
    expect(events).toEqual([]);
    expect(errors).toEqual([]);
});
