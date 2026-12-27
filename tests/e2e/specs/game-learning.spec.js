const {test, expect} = require('@playwright/test');
const path = require('node:path');

test.beforeEach(async ({page}) => {
    const origin = 'https://picture-game.example.test/';
    await page.route(origin, route => route.fulfill({contentType: 'text/html', body: '<!doctype html>'}));
    await page.goto(origin);
    await page.addScriptTag({path: path.resolve(__dirname, '../../../js/game-learning.js')});
    await page.evaluate(() => {
        window.card = (id, category_id = 20) => ({id, category_id, image: 'pic-' + id,
            audio_files: ['isolation', 'introduction'].map(recording_type => ({recording_type, url: id + recording_type}))});
        window.learned = [];
        window.make = options => window.LLGameLearning.create({
            scope: 'learner-a', lesson: 20, wordsetId: 7, slug: 'bubble-pop',
            load: () => [card(1), card(2)], learned: word => learned.push(word.id), ...options
        });
        window.advance = async (game, n) => {
            for (let i = 0; i < n; ++i) game.normal();
            await new Promise(resolve => setTimeout(resolve, 0));
            return game.due();
        };
    });
});

test('a partial sequence resumes only for that learner and completed words carry across games', async ({page}) => {
    const result = await page.evaluate(async () => {
        // One prompt, then three. The retry redraws a repeated three to two.
        const draws = [0, 0.99, 0.99, 0.5, 0];
        Math.random = () => draws.shift();
        const a = make();
        const first = await advance(a, 10);
        a.settle(first, true);
        const pair = await advance(a, 1);
        a.settle(pair, true);
        a.settle(pair, true);
        await advance(a, 1);
        a.close();
        const b = make();
        const nearing = [b.nearing()];
        const notYet = await advance(b, 1);
        nearing.push(b.nearing());
        const triad = await advance(b, 1);
        b.settle(triad, false);
        const earlyRetry = await advance(b, 1);
        const retry = await advance(b, 1);
        b.settle(retry, true);
        const last = await advance(b, 1);
        const before = learned.slice();
        b.settle(last, true);
        b.settle(last, true);
        const delay = await advance(b, 9);
        const next = await advance(b, 1);
        const other = await advance(make({slug: 'word-rush'}), 10);
        const sibling = await advance(make({scope: 'learner-b'}), 10);
        return {before, learned, nearing, notYet, earlyRetry, delay,
            choices: [first, pair, triad, retry, last].map(turn => turn.choices),
            next: [next, other, sibling].map(turn => turn.word.id)};
    });
    expect(result).toEqual({before: [], learned: [1], nearing: [false, true], notYet: null, earlyRetry: null, delay: null,
        choices: [1, 2, 3, 3, 4], next: [2, 2, 1]});
});

test('a legacy save keeps its two-prompt interval until the next check', async ({page}) => {
    const result = await page.evaluate(async () => {
        localStorage.setItem('ll-in-game-words:1:learner-a:7:bubble-pop:20',
            JSON.stringify({id: 2, correct: 1, ordinary: 1}));
        Math.random = () => 0;
        const game = make();
        const before = await advance(game, 0);
        const triad = await advance(game, 1);
        game.settle(triad, false);
        game.close();
        const retry = await advance(make(), 1);
        return {before, steps: [triad, retry].map(t => [t.word.id, t.choices]), learned};
    });
    expect(result).toEqual({before: null, steps: [[2, 3], [2, 3]], learned: []});
});

test('lesson, media, excluded words, changed access and stale responses cannot award a word', async ({page}) => {
    const result = await page.evaluate(async () => {
        const game = make({exclude: [1], load: () => [card(1), card(2, 27),
            {...card(3), audio_files: []}, {...card(4), image: ''}, card(5)]});
        const first = await advance(game, 10);
        game.settle(first, true);
        game.close();
        const resume = make();
        const afterRemoval = await advance(resume, 3);
        const afterNormal = await advance(resume, 10);
        let finish;
        const slow = make({slug: 'space-shooter', load: () => new Promise(resolve => { finish = resolve; })});
        const pending = await advance(slow, 10);
        slow.close();
        finish([card(7)]);
        const stale = await advance(slow, 1);
        const empty = await advance(make({slug: 'word-rush', load: () => []}), 30);
        const failed = await advance(make({scope: 'b', load: () => Promise.reject(new Error('offline'))}), 30);
        return {first: first.word.id, afterRemoval, next: afterNormal.kind, pending, stale, empty, failed, learned};
    });
    expect(result).toEqual({first: 5, afterRemoval: null, next: 'intro', pending: null,
        stale: null, empty: null, failed: null, learned: []});
});
