const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const origin = 'https://preview.test/';
const games = ['hungry-monsters', 'dragon-hatchery'];
const words = Array.from({length: 8}, (_, n) => ({
    id: n + 1, image: origin + n + '.svg', gender: n % 2 ? 'masculine' : 'feminine',
    label: 'Animal ' + n, audio: origin + n + '.mp3', intro: origin + n + '-intro.mp3',
    audio_files: [{url: origin + n + '.mp3', recording_type: 'isolation'}],
}));
const assets = {masculine: origin + 'ho-ho-ho.mp3', feminine: origin + 'ha-ha-ha.mp3'};
test.use({video: 'off', reducedMotion: 'reduce', viewport: {width: 390, height: 844}});

async function mount(page) {
    await page.route(origin + '**', route => {
        if (route.request().url() === origin) {
            return route.fulfill({contentType: 'text/html', body: `<!doctype html><meta charset="UTF-8">
                <div data-ll-wordset-games-root>
                <a href="/adventure/" data-zo-adventure><img src="/1.svg"><strong>Adventure</strong></a>
                <section data-ll-game-demos>${games.map(game => `<article data-ll-demo-card="${game}">
                    <img src="/2.svg"><h3 class="ll-wordset-game-card__title">${game}</h3>
                    <button data-ll-demo-play>Play</button></article>`).join('')}</section></div>`});
        }
        if (route.request().url().endsWith('.svg')) {
            return route.fulfill({contentType: 'image/svg+xml', body:
                '<svg width="200" height="200" xmlns="http://www.w3.org/2000/svg"><circle cx="100" cy="100" r="70"/></svg>'});
        }
        return route.fulfill({path: path.join(root, 'media/daily-transcription-audio-prime.mp3')});
    });
    await page.goto(origin);
    await page.evaluate(config => {
        window.LLToolsGameDemos = config;
        window.heard = [];
        HTMLMediaElement.prototype.play = function () {
            const url = this.src;
            window.heard.push(url);
            setTimeout(() => {
                if (url === this.src) this.dispatchEvent(new Event('ended'));
            }, 50);
            return Promise.resolve();
        };
    }, {words, assets, text: {play: 'Play', 'hungry-monsters': 'Monsters', 'dragon-hatchery': 'Dragons'}});
    await page.addScriptTag({path: path.join(root, 'js/flashcard-widget/option-conflicts.js')});
    for (const name of [...games, 'wordset-game-demos']) {
        await page.addStyleTag({path: path.join(root, 'css/' + name + '.css')});
        await page.addScriptTag({path: path.join(root, 'js/' + name + '.js')});
    }
    await expect(page.locator('[data-ll-game-demos] [data-zo-adventure]')).toHaveAttribute('href', '/adventure/');
    expect(await page.locator('[data-ll-demo-card]').evaluateAll(cards => cards.map(c => c.dataset.llDemoCard)))
        .toEqual([...games, 'adventure']);
}

test('each monster laughs after the noun and introduces it only after a correct meal', async ({page}) => {
    await mount(page);
    const play = page.locator('[data-ll-demo-play]').first();
    await play.click();
    const scene = page.locator('dialog.ll-hungry');
    const genders = new Set();
    const expected = [];
    for (let i = 0; i < 6; i++) {
        await expect(scene).toHaveAttribute('data-state', 'ready');
        const id = Number(await scene.locator('[data-word-id]').getAttribute('data-word-id'));
        const word = words[id - 1];
        genders.add(word.gender);
        expected.push(word.audio, assets[word.gender]);
        if (!i) {
            await scene.locator('[data-monster]:not([data-monster="' + word.gender + '"])').click();
            await expect(scene).toHaveAttribute('data-state', 'ready');
            expected.push(word.audio, assets[word.gender]);
        }
        expect(await page.evaluate(() => window.heard)).toEqual(expected);
        await scene.locator('[data-monster="' + word.gender + '"]').click();
        expected.push(word.intro);
    }
    await expect(scene).toHaveAttribute('data-state', 'won');
    expect(await page.evaluate(() => window.heard)).toEqual(expected);
    expect(genders.size).toBe(2);
    await scene.locator('[data-monsters-close]').click();
    await expect(play).toBeFocused();
});

test('each egg needs three recalls before the final flight', async ({page}) => {
    await mount(page);
    await page.locator('[data-ll-demo-play]').last().click();
    const scene = page.locator('dialog.ll-dragon');
    for (let turn = 0; turn < 12; turn++) {
        await expect(scene).toHaveAttribute('data-state', 'ready');
        const url = await scene.locator('audio').getAttribute('src');
        const word = words.find(row => row.audio === url);
        const target = scene.locator('[data-word-id="' + word.id + '"]');
        if (!turn) {
            await expect(scene.locator('[data-dragon-egg]:visible')).toHaveCount(2);
            await scene.locator('[data-dragon-egg]:visible:not([data-word-id="' + word.id + '"])').click();
            await expect(scene).toHaveAttribute('data-state', 'ready');
            await expect(scene.locator('audio')).toHaveAttribute('src', url);
            await expect(target).toHaveAttribute('data-stage', '0');
        }
        const stage = Number(await target.getAttribute('data-stage'));
        await target.click();
        await expect(target).toHaveAttribute('data-stage', String(stage + 1));
    }
    await expect(scene).toHaveAttribute('data-state', 'won');
    await expect(scene.locator('[data-stage="3"]')).toHaveCount(4);
    await scene.locator('[data-dragon-again]').click();
    await expect(scene.locator('[data-stage="0"]')).toHaveCount(4);
    await page.keyboard.press('Escape');
    await expect(scene).toHaveCount(0);
});
