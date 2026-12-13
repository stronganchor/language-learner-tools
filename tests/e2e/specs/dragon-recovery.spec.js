const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const origin = 'https://hatchery.test/';
test.use({
    video: 'off', hasTouch: true, viewport: {width: 320, height: 568},
    contextOptions: {reducedMotion: 'reduce'},
});

async function mount(page, count, {failAt, introOnly} = {}) {
    await page.route(origin + '**', route => {
        const file = new URL(route.request().url()).pathname.slice(1);
        if (!file) return route.fulfill({contentType: 'text/html', body:
            '<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><button>Play</button>'});
        if (file === '3.svg') return route.fulfill({status: 404});
        if (file.endsWith('.svg')) return route.fulfill({contentType: 'image/svg+xml', body:
            '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><circle cx="50" cy="50" r="48"/></svg>'});
        if (file.endsWith('.mp3')) return route.fulfill({path: path.join(root, 'media/frog-pond/hop.mp3')});
        if (file.startsWith('media/dragon-hatchery/')) return route.fulfill({path: path.join(root, file)});
        return route.abort();
    });
    await page.goto(origin);
    await page.addStyleTag({path: path.join(root, 'css/dragon-hatchery.css')});
    await page.addScriptTag({path: path.join(root, 'js/dragon-hatchery.js')});
    await page.evaluate(({origin, count, failAt, introOnly}) => {
        // The only playable pair can occur late in the bounded launch deck.
        Math.random = () => .9999;
        HTMLCanvasElement.prototype.getContext = () => null;
        const play = HTMLMediaElement.prototype.play;
        window.heard = [];
        window.introOnly = introOnly;
        // WebKit can pause immediately when an ended clip is explicitly
        // rewound. Exercise real MP3 playback and detect that extra seek.
        const time = Object.getOwnPropertyDescriptor(HTMLMediaElement.prototype, 'currentTime');
        window.rewoundEndedClip = false;
        Object.defineProperty(HTMLMediaElement.prototype, 'currentTime', {...time, set(value) {
            if (this.ended) window.rewoundEndedClip = true;
            time.set.call(this, value);
        }});
        HTMLMediaElement.prototype.play = function () {
            window.heard.push(this.src);
            if (window.heard.length === failAt || (window.introOnly && !this.src.endsWith('-intro.mp3'))) {
                return Promise.reject(new DOMException('Temporary failure', 'NotSupportedError'));
            }
            return play.call(this);
        };
        document.querySelector('button').onclick = () => window.LLDragonHatchery.open({
            words: Array.from({length: count}, (_, i) => ({
                id: i + 1, image: origin + (i + 1) + '.svg', audio: origin + (i + 1) + '.mp3',
                ...(introOnly && {intro: origin + (i + 1) + '-intro.mp3', question: origin + (i + 1) + '-question.mp3'}),
            })),
            text: {title: 'Dragons', loading: 'Loading', error: 'Unavailable', retry: 'Try again', again: 'Play again'},
            assets: {base: origin}, canPair: (a, b) => count < 4 || Math.min(a.id, b.id) > count - 2,
            onClose() {},
        });
    }, {origin, count, failAt, introOnly});
    await page.getByText('Play', {exact: true}).click();
    return page.locator('dialog.ll-dragon');
}

test('Dragon Hatchery finds a compatible pair beyond the first twelve candidates', async ({page}) => {
    const game = await mount(page, 14);
    await expect(game).toHaveAttribute('data-state', 'intro');
    await expect(game.locator('[data-dragon-egg]')).toHaveCount(2);
    await expect(game.locator('[data-word-id="13"]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByText('Play', {exact: true})).toBeFocused();
});

test('a broken picture is skipped and a failed isolation prompt resumes with the first answer intact', async ({page}) => {
    const game = await mount(page, 3, {failAt: 8});
    const eggs = game.locator('[data-dragon-egg]');
    await expect(game).toHaveAttribute('data-state', 'ready');
    await expect(eggs).toHaveCount(2);
    await expect(game.getByRole('progressbar')).toHaveAttribute('aria-valuemax', '2');
    const heard = () => page.evaluate(() => window.heard);
    const one = origin + '1.mp3', two = origin + '2.mp3';
    expect(await heard()).toEqual([one, one, one, two, two, two, two]);
    expect(await page.evaluate(() => window.rewoundEndedClip)).toBe(false);
    await eggs.nth(1).tap();
    await expect(game).toHaveAttribute('data-state', 'error');
    await game.getByRole('button', {name: 'Try again'}).tap();
    await expect(game).toHaveAttribute('data-state', 'ready');
    expect((await heard()).slice(7)).toEqual([one, one]);
    await expect(eggs.nth(1)).toHaveAttribute('data-stage', '1');
    for (const key of ['1', '2', '1', '2', '1']) {
        await expect(game).toHaveAttribute('data-state', 'ready');
        await page.keyboard.press(key);
    }
    await expect(game).toHaveAttribute('data-state', 'won');
    await expect(game.locator('[data-stage="3"]')).toHaveCount(2);
    await game.getByRole('button', {name: 'Play again'}).tap();
    await expect(game).toHaveAttribute('data-state', 'intro');
    await page.keyboard.press('Escape');
    await expect(game).toHaveCount(0);
});

test('Dragon Hatchery retries the same question without substituting an unchecked introduction', async ({page}) => {
    const game = await mount(page, 2, {introOnly: true});
    await expect(game).toHaveAttribute('data-state', 'error');
    await page.evaluate(() => { window.introOnly = false; });
    await game.getByRole('button', {name: 'Try again'}).tap();
    await expect(game).toHaveAttribute('data-state', 'ready');
    await game.locator('[data-dragon-audio]').tap();
    const clips = await page.evaluate(() => window.heard.map(url => new URL(url).pathname));
    expect(clips).toEqual([
        '/1.mp3', '/1-intro.mp3', '/1-intro.mp3', '/1-intro.mp3',
        '/2.mp3', '/2-intro.mp3', '/2-intro.mp3', '/2-intro.mp3',
        '/2-question.mp3', '/2-question.mp3', '/2-question.mp3',
    ]);
    await game.locator('[data-dragon-close]').tap();
    await expect(game).toHaveCount(0);
});
