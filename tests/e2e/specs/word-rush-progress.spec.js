const {test, expect} = require('@playwright/test');
const path = require('path');

async function mount(page, {loggedIn = true, failFirst = false} = {}) {
    const batches = [];
    const base = 'https://word-rush.example.test/';
    await page.route(base, route => route.fulfill({
        contentType: 'text/html',
        body: '<main><section data-ll-wordset-games-root><canvas data-ll-wordset-game-canvas></canvas></section></main>'
    }));
    await page.route(base + 'ajax', async route => {
        const form = new URLSearchParams(route.request().postData());
        batches.push({action: form.get('action'), nonce: form.get('nonce'), events: JSON.parse(form.get('events'))});
        await route.fulfill({json: {success: !(failFirst && batches.length === 1), data: {}}});
    });
    await page.goto(base);
    await page.addScriptTag({path: require.resolve('jquery')});
    for (const file of ['flashcard-widget/progress-tracker.js', 'wordset-games.js']) {
        await page.addScriptTag({path: path.resolve(__dirname, '../../../js', file)});
    }
    await page.evaluate(isLoggedIn => {
        window.LLWordsetGames.init(document.querySelector('main'), {
            wordsetId: 77, visibleCategoryIds: [64], isLoggedIn,
            ajaxUrl: '/ajax', nonce: 'study', progressStorageScope: 'a'.repeat(32)
        });
    }, loggedIn);
    return batches;
}

test('Word Rush saves a single practice exposure per answered prompt, including an out-of-order correction', async ({page}) => {
    const batches = await mount(page);
    const result = await page.evaluate(async () => {
        const game = window.LLWordsetGames.createWordRushProgress({wordsetId: 77});
        const apple = {id: 101, category_id: 64, category_name: 'Fruit', practice_recording_types: ['isolation', 'question']};
        const fire = {...apple, id: 103};
        game.expose(apple);
        game.outcome(apple, false, false);
        game.expose(fire);
        game.outcome(fire, true, false);
        game.outcome(apple, true, true);
        const saved = await game.destroy();
        return {queued: saved.queued, late: game.outcome(fire, true, false)};
    });
    expect(result).toEqual({queued: 0, late: null});
    expect(batches).toHaveLength(1);
    expect(batches[0]).toMatchObject({action: 'll_user_study_progress_batch', nonce: 'study'});
    const {events} = batches[0];
    expect(events.map(e => [e.word_id, e.event_type])).toEqual([
        [101, 'word_exposure'], [101, 'word_outcome'],
        [103, 'word_exposure'], [103, 'word_outcome'], [101, 'word_outcome']
    ]);
    for (const event of events) {
        expect(event).toMatchObject({
            mode: 'practice', wordset_id: 77, category_id: 64, category_name: 'Fruit',
            payload: {game_slug: 'word-rush', event_source: 'word_rush', recording_type: 'isolation',
                available_recording_types: ['isolation', 'question']}
        });
    }
    expect(events[1]).toMatchObject({is_correct: false, payload: {wrong_hit: true}});
    expect(events[3]).toMatchObject({is_correct: true, had_wrong_before: false});
    expect(events[4]).toMatchObject({is_correct: true, had_wrong_before: true});
});

test('Word Rush refuses mismatched contexts and flushes the same event IDs after a failed batch', async ({page}) => {
    const batches = await mount(page, {failFirst: true});
    const result = await page.evaluate(async () => {
        const {createWordRushProgress} = window.LLWordsetGames;
        const wrongWordset = createWordRushProgress({wordsetId: 78});
        const game = createWordRushProgress({wordsetId: 77});
        const target = {id: 201, category_id: 64};
        game.expose(target);
        game.outcome(target, true, false);
        const first = await game.flush();
        const last = await game.destroy();
        return {wrongWordset, failed: first.failed, pending: first.queued, left: last.queued};
    });
    expect(result).toEqual({wrongWordset: null, failed: true, pending: 2, left: 0});
    expect(batches).toHaveLength(2);
    expect(batches[1]).toEqual(batches[0]);
});

test('Word Rush has no scoring adapter for a guest', async ({page}) => {
    const batches = await mount(page, {loggedIn: false});
    expect(await page.evaluate(() => window.LLWordsetGames.createWordRushProgress({wordsetId: 77}))).toBeNull();
    expect(batches).toHaveLength(0);
});
