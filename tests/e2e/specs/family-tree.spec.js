const {test, expect} = require('@playwright/test');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
test.use({viewport: {width: 430, height: 844}, contextOptions: {reducedMotion: 'reduce'}, video: 'off'});

async function mount(page, state = 'ready') {
    await page.clock.install();
    await page.addStyleTag({path: path.join(root, 'css/family-tree.css')});
    await page.addScriptTag({path: path.join(root, 'js/family-tree.js')});
    await page.evaluate(initial => {
        const photo = (x, y = 0) => ({x, y, crop: [50, 50, 100],
            image: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"/>'});
        const cue = (word, to, group, from = 'child') =>
            ({word, recording: word, from, to: [to], group, audio: word + '.wav', label: group});
        const data = {
            speakers: ['child', 'parent'],
            people: {child: photo(0), parent: photo(0, -2), left: photo(-1.2), right: photo(1.2), far: photo(8)},
            families: [{parents: ['parent'], children: ['child', 'left', 'right', 'far']}],
            cues: [cue(1, 'far', 'brother'), cue(2, 'left', 'sister'), cue(2, 'right', 'sister'),
                cue(3, 'parent', 'mother'), cue(4, 'child', 'son', 'parent')],
        };
        const text = new Proxy({person: 'Member %d'}, {get: (obj, key) => obj[key] || key});
        Math.random = () => 0; // First eligible prompt. The far brother is outside the initial viewport.
        window.heard = [];
        window.audioState = initial;
        const proto = HTMLMediaElement.prototype;
        Object.defineProperty(proto, 'src', {set(value) { this.clip = value; }});
        Object.defineProperty(proto, 'paused', {get() { return !this.active; }});
        proto.pause = function () { this.active = false; };
        proto.play = function () {
            window.heard.push(this.clip);
            if (window.audioState === 'blocked') return Promise.reject(new DOMException('', 'NotAllowedError'));
            if (window.audioState === 'pending') return new Promise((_, reject) => { window.fail = reject; });
            this.active = true;
            this.dispatchEvent(new Event('playing'));
            return Promise.resolve();
        };
        window.LLFamilyTree.open({data, text, onClose() { window.exits = (window.exits || 0) + 1; }});
    }, state);
}

test('portrait taps trace the spoken path without switching the speaker', async ({page}) => {
    await mount(page);
    await page.locator('[data-id="parent"]').click();
    await expect(page.locator('.ft-source')).toHaveAttribute('data-id', 'child');
    await expect(page.locator('.ft-destination')).toHaveAttribute('data-id', 'parent');
    await expect(page.locator('.ft-arrowhead')).toHaveCount(1);
    expect(await page.evaluate(() => window.heard.at(-1))).toBe('3.wav');
    await page.locator('[data-action="speaker"]').click();
    await page.locator('[data-view="parent"]').click();
    await expect(page.getByRole('dialog')).toHaveAttribute('data-speaker', 'parent');
    await expect(page.locator('.ft-destination')).toHaveAttribute('data-id', 'child');
});

test('the arrow advances with the recording time, not the wall clock', async ({page}) => {
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await mount(page);
    const arrow = page.locator('.ft-arrowhead');
    const start = await arrow.getAttribute('transform');
    await page.clock.runFor(500);
    await expect(arrow).toHaveAttribute('transform', start);
    await page.locator('audio').evaluate(audio => Object.defineProperty(audio, 'currentTime', {value: 0.7}));
    await page.clock.runFor(50);
    await expect(arrow).not.toHaveAttribute('transform', start);
});

test('practice hides the answer, asks about visible people and accepts either sister', async ({page}) => {
    await mount(page);
    for (const id of ['right', 'left']) {
        await page.locator('[data-action="practice"]').click();
        expect(await page.evaluate(() => window.heard.at(-1))).toBe('2.wav');
        await expect(page.locator('.ft-destination, .ft-trail, .ft-arrowhead, .ft-to')).toHaveCount(0);
        await expect(page.getByRole('status')).toHaveText('practice');
        await page.locator('[data-id="parent"]').click();
        await expect(page.locator('.ft-earned, .ft-destination')).toHaveCount(0);
        await page.locator('[data-id="' + id + '"]').click();
        await expect(page.locator('.ft-hit.ft-destination')).toHaveAttribute('data-id', id);
        await expect(page.locator('.ft-earned')).toHaveCount(1);
        await page.locator('[data-action="explore"]').click();
    }
});

test('listening pauses, replays the interrupted word and advances once per card', async ({page}) => {
    await mount(page);
    await page.locator('[data-action="listen"]').click();
    const pause = page.locator('[data-action="pause"]');
    await pause.click();
    await expect(pause).toHaveAccessibleName('resume');
    await expect(page.locator('audio')).toHaveJSProperty('paused', true);
    await page.clock.runFor(1500);
    expect(await page.evaluate(() => window.heard.slice(1))).toEqual(['1.wav']);
    await pause.click();
    for (let i = 0; i < 2; i++) {
        await page.locator('audio').dispatchEvent('ended');
        await page.clock.runFor(1500);
    }
    expect(await page.evaluate(() => window.heard.slice(1))).toEqual(['1.wav', '1.wav', '2.wav', '3.wav']);
});

test('blocked sound can be retried and a late failure after close cannot restart the game', async ({page}) => {
    await mount(page, 'blocked');
    await page.evaluate(() => { window.audioState = 'pending'; });
    await page.locator('[data-action="sound"]').click();
    await page.clock.runFor(500);
    await expect(page.locator('.ft-busy')).toHaveCount(1);
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.evaluate(() => window.fail(new Error('late failure')));
    await page.clock.runFor(2000);
    expect(await page.evaluate(() => [window.exits, ...window.heard])).toEqual([1, '2.wav', '2.wav']);
    await expect(page.getByRole('dialog')).toHaveCount(0);
});
