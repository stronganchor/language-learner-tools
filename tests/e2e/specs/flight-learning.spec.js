const {test, expect} = require('@playwright/test');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
test.use({viewport: {width: 390, height: 844}, hasTouch: true, reducedMotion: 'reduce'});

async function mount(page, {level = 3, signed = true, saved, broken} = {}) {
    const origin = 'https://flight.example.test/';
    await page.route(origin, route => route.fulfill({contentType: 'text/html', body:
        '<article data-ll-listening-card="flight"><select><option value="11">Lesson</option></select>' +
        '<button data-level="' + level + '" aria-pressed="true">Level</button>' +
        '<button data-ll-listening-play>Play</button></article>'}));
    await page.goto(origin);
    await page.addStyleTag({path: path.join(root, 'css/listening-games.css')});
    for (const script of ['flashcard-widget/option-conflicts', 'game-learning', 'listening-flight']) {
        await page.addScriptTag({path: path.join(root, 'js/' + script + '.js')});
    }
    await page.evaluate(({signed, saved, broken}) => {
        const ids = [1, 2, 3, 4, 5, 6, 7], scope = signed ? 'flight-test' : 'guest';
        const words = ids.map(id => ({
            id, title: 'Word ' + id, translation: 'Item ' + id, category_id: 11, wordset_ids: [77],
            image: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="125" height="125">' +
                '<text x="46" y="83" font-size="60">' + id + '</text></svg>',
            is_new: signed ? id > 4 : null,
            audio: 'audio-' + id, introduction: 'intro-' + id, question: 'question-' + id,
            audio_files: [
                {recording_type: 'isolation', url: 'audio-' + id, speaker_user_id: 5, option_blocked_ids: id > 4 ? [4] : []},
                {recording_type: 'introduction', url: 'intro-' + id, speaker_user_id: 5}
            ]
        }));
        window.saveKey = 'll-in-game-words:1:' + scope + ':77:flight:11';
        if (saved) localStorage.setItem(saveKey, JSON.stringify(saved));
        window.llWordsetPageData = {wordsetId: 77, ajaxUrl: '/ajax', publicGamesNonce: 'public',
            ...(signed ? {nonce: 'private', progressStorageScope: scope} : {})};
        window.LLListeningConfig = {wordset: 77, speaker: 5, audioOnly: true,
            decks: {11: {ids, colors: {}}}, flightDeckAction: 'll_listening_flight_deck',
            text: new Proxy({}, {get: (_, key) => key}), three: 'data:text/javascript,throw new Error()'};
        window.learned = [];
        window.LLWordsetGames = {recordFlightLearning: (set, cat, word) => learned.push([set, cat, word.id])};
        window.fetch = async (url, opts) => {
            if (url !== '/ajax') return new Response(url, {status: broken && url.startsWith(broken) && +url.at(-1) > 4 ? 404 : 200});
            window.requested = Object.fromEntries(opts.body);
            return Response.json({success: true, data: {wordset_id: 77, game: {launchable: true, category_ids: [11], words}}});
        };
        // Reserve enough of the 18-call route to include a retry.
        const create = LLGameLearning.create;
        LLGameLearning.create = options => {
            const coach = create(options), settle = coach.settle;
            coach.settle = (...args) => {
                const old = Math.random;
                Math.random = () => 0;
                try { return settle(...args); } finally { Math.random = old; }
            };
            return coach;
        };
        const start = AudioBufferSourceNode.prototype.start, clips = new WeakMap();
        window.played = [];
        AudioContext.prototype.decodeAudioData = async function (bytes) {
            const url = new TextDecoder().decode(bytes);
            const buffer = this.createBuffer(1, +url.at(-1) > 4 ? 16800 : 1200, 24000);
            clips.set(buffer, url);
            return buffer;
        };
        AudioBufferSourceNode.prototype.start = function (...args) {
            const clip = {url: clips.get(this.buffer), start: this.context.currentTime};
            this.addEventListener('ended', () => { clip.end = this.context.currentTime; });
            played.push(clip);
            return start.apply(this, args);
        };
    }, {signed, saved, broken});
    await page.addScriptTag({path: path.join(root, 'js/listening-games.js')});
    await page.getByRole('button', {name: 'Play'}).tap();
    let index = 0;
    async function heard() {
        await page.waitForFunction(n => window.played.length > n, index, {timeout: 6000});
        return page.evaluate(n => window.played[n].url, index++);
    }
    const gate = id => page.locator('.fl-gate[aria-label$="Item ' + id + '"]');
    async function regular(n) {
        for (let i = 0; i < n; ++i) {
            const url = await heard();
            expect(url).toMatch(/^(audio|question)-[1-4]$/);
            await gate(url.at(-1)).tap();
        }
    }
    return {regular, heard, gate, points: page.locator('.ll-listening-hud strong b')};
}

test('Flight holds an early tap through both clips and rewards just three clean checks', async ({page}) => {
    const {regular, heard, gate, points} = await mount(page);
    await regular(10);
    expect(await page.evaluate(() => requested)).toMatchObject({action: 'll_listening_flight_deck', game_slug: 'flight'});
    const solo = await heard();
    expect(solo).toMatch(/^intro-[5-7]$/);
    const id = solo.at(-1), target = gate(id);
    await expect(page.locator('.fl-gate')).toHaveCount(1);
    expect((await target.boundingBox()).width).toBeGreaterThan(190);
    await target.tap();
    await expect(target).toHaveClass(/confirmed/);
    await page.locator('[data-action=pause]').tap();
    expect(await page.evaluate(() => played.at(-1).end)).toBeUndefined();
    await page.locator('[data-action=resume]').tap();
    expect(await heard()).toBe('audio-' + id);
    await expect(target).toBeVisible();
    await expect(points).toHaveText('1050');
    const checks = page.locator('.fl-study svg.done');
    for (const [count, mistake] of [[2, true], [2, false], [3, false], [4, false]]) {
        await regular(1);
        expect(await heard()).toBe('audio-' + id);
        await expect(page.locator('.fl-gate')).toHaveCount(count);
        await expect(gate(4)).toHaveCount(0);
        await expect(checks).toHaveCount(count - 2);
        const score = await points.innerText();
        if (mistake) await page.locator('.fl-gate').filter({hasNotText: 'Item ' + id}).first().tap();
        await target.tap();
        expect(await page.evaluate(() => learned)).toEqual([]);
        if (mistake) await page.waitForFunction(() => !!document.querySelector('.fl-gates.passing'));
        await expect(checks).toHaveCount(count - (mistake ? 2 : 1));
        await expect(points).toHaveText(score);
    }
    expect(await page.evaluate(() => learned)).toEqual([[77, 11, +id]]);
    await regular(4);
    await expect(page.locator('.ll-listening-panel strong')).toHaveText('1950');
    await expect(page.locator('.ll-listening-review button')).toHaveCount(0);
    const clips = await page.evaluate(() => played.filter(c => +c.url.at(-1) > 4));
    expect(clips).toHaveLength(6);
    for (const clip of clips) expect(clip.end - clip.start).toBeGreaterThan(0.64);
});

test('Flight resumes a guest check with live motion and no account write', async ({page}) => {
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await page.setViewportSize({width: 740, height: 360});
    const {heard, gate} = await mount(page, {level: 1, signed: false, saved: {id: 6, correct: 2, gap: 3, ordinary: 3}});
    expect(await heard()).toBe('audio-6');
    await expect(page.locator('.fl-gate')).toHaveCount(4);
    await expect(page.locator('.fl-study svg.done')).toHaveCount(2);
    const target = gate(6);
    await expect(target).toBeInViewport({ratio: 1});
    await page.keyboard.press(await target.getAttribute('aria-keyshortcuts'));
    // The wingtip lights only last part of a second. Sample on animation frames.
    await page.waitForFunction(() => document.querySelector('.fl-glint')?.offsetWidth > 0, null, {timeout: 4000});
    await expect(page.locator('.fl-study svg.done')).toHaveCount(3);
    expect(await page.evaluate(() => JSON.parse(localStorage.getItem('ll-in-game-words:1:guest:77')))).toEqual([6]);
    expect(await page.evaluate(() => learned)).toEqual([]);
});

for (const broken of ['intro', 'audio']) {
    test('Flight skips an unavailable study ' + broken + ' clip without awarding progress', async ({page}) => {
        const {regular, heard} = await mount(page, {broken, saved: {ordinary: 9}});
        await regular(1);
        if (broken === 'audio') {
            expect(await heard()).toMatch(/^intro-/);
            await page.locator('.fl-gate').tap();
        }
        await regular(1);
        expect(await page.evaluate(() => JSON.parse(localStorage[saveKey]))).toMatchObject({id: 0, correct: 0});
        expect(await page.evaluate(() => learned)).toEqual([]);
    });
}

test('Flight stops a pending early tap when the dialog closes', async ({page}) => {
    const {regular, heard} = await mount(page, {saved: {ordinary: 9}});
    await regular(1);
    expect(await heard()).toMatch(/^intro-/);
    await page.locator('.fl-gate').tap();
    await page.locator('[data-action=close]').tap();
    await page.waitForTimeout(1050);
    expect(await page.evaluate(() => played.length)).toBe(2);
    expect(await page.evaluate(() => JSON.parse(localStorage[saveKey]))).toMatchObject({id: 0, ordinary: 10});
    await expect(page.locator('#ll-listening')).toHaveCount(0);
});
