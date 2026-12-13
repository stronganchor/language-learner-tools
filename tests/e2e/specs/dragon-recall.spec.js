const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const origin = 'https://hatchery.test/';
test.use({video: 'off', contextOptions: {reducedMotion: 'reduce'}});

async function mount(page, draws) {
    await page.route(origin + '**', route => {
        const file = new URL(route.request().url()).pathname.slice(1);
        if (!file) return route.fulfill({contentType: 'text/html', body: '<!doctype html><body></body>'});
        if (file.endsWith('.svg')) return route.fulfill({contentType: 'image/svg+xml', body:
            '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><circle cx="40" cy="40" r="30"/></svg>'});
        if (file.endsWith('.mp3')) return route.fulfill({path: path.join(root, 'media/frog-pond/hop.mp3')});
        return route.abort();
    });
    await page.goto(origin);
    await page.addScriptTag({path: path.join(root, 'js/dragon-hatchery.js')});
    await page.clock.install();
    await page.clock.pauseAt(new Date(await page.evaluate(() => Date.now() + 1000)));
    await page.evaluate(({origin, draws}) => {
        HTMLCanvasElement.prototype.getContext = () => null;
        // No alternate teaching clips, so the only random draws during an
        // introduction select the next question. Force a nontrivial deal.
        Math.random = () => document.querySelector('dialog')?.dataset.state === 'intro' ? draws.shift() : 0;
        HTMLMediaElement.prototype.play = function () {
            if (this.src.endsWith('6-question.mp3')) return Promise.reject(new Error('Missing question'));
            setTimeout(() => this.dispatchEvent(new Event('ended')), 20);
            return Promise.resolve();
        };
        window.answers = [];
        window.LLDragonHatchery.open({
            words: [1, 2, 3, 4, 5, 6].map(id => ({
                id, image: origin + id + '.svg', audio: origin + id + '-isolation.mp3',
                question: origin + id + '-question.mp3', game_priority: id,
            })),
            canPair: (a, b) => a.id + b.id !== 11, // 5 and 6 cannot appear together.
            text: {}, assets: {base: origin}, onClose() {},
            onAnswer({word, selectedWord, correct, firstAttempt, recordingType}) {
                window.answers.push([word.id, selectedWord.id, correct, firstAttempt, recordingType]);
            },
        });
    }, {origin, draws});
    const game = page.locator('dialog.ll-dragon');
    await expect(game).toHaveAttribute('data-state', 'intro');
    return game;
}

// Exercise every slot in the first draw after two, three and four pictures.
// This includes drawing the previous target and a twice-practiced egg.
for (const slots of [[0, 0, 0], [0, 1, 1], [1, 2, 2], [1, 1, 3]]) {
    test('Dragon Hatchery draws from all unhatched eggs after teaching ' + slots.join('/'), async ({page}) => {
        const game = await mount(page, slots.map((slot, index) => (slot + .5) / (index + 2)));
        const order = await game.locator('[data-dragon-egg]').evaluateAll(eggs => eggs.map(egg => Number(egg.dataset.wordId)));
        expect(order.slice().sort()).toEqual([2, 3, 4, 6]);
        expect(order).not.toEqual([6, 4, 3, 2]);
        const expected = [];
        let previousCount = 0, previousId;
        for (let i = 0; i < 12; i++) {
            await page.clock.runFor(6500);
            await expect(game).toHaveAttribute('data-state', 'ready');
            const count = await game.locator('[data-dragon-egg]:visible').count();
            const id = Number((await game.locator('audio').getAttribute('src')).match(/(\d+)-\w+\.mp3$/)[1]);
            const index = order.indexOf(id);
            if (count !== previousCount) {
                expect(count).toBe(previousCount ? previousCount + 1 : 2);
                expect(index).toBe(slots[count - 2]);
                await expect(game.locator('.introducing')).toHaveCount(0);
            } else expect(id).not.toBe(previousId);
            const type = id === 6 ? 'isolation' : 'question';
            if (i === 0) {
                await page.keyboard.press(String(2 - index));
                expected.push([id, order[1 - index], false, true, type]);
                await page.clock.runFor(1100);
                await game.locator('[data-dragon-audio]').evaluate(el => el.click());
                await page.clock.runFor(100);
            }
            await page.keyboard.press(String(index + 1));
            expected.push([id, id, true, i > 0, type]);
            previousCount = count;
            previousId = id;
        }
        await page.clock.runFor(1000);
        await expect(game).toHaveAttribute('data-state', 'won');
        await expect(game.locator('[data-stage="3"]')).toHaveCount(4);
        expect(await page.evaluate(() => window.answers)).toEqual(expected);
        await page.keyboard.press('Escape');
    });
}
