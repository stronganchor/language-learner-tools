const {test, expect} = require('@playwright/test');
const path = require('node:path');
const fs = require('node:fs');
const root = path.resolve(__dirname, '../../..');
const practiceIcon = fs.readFileSync(path.join(root, 'media/practice-symbol.svg'), 'utf8').trim();
test.use({viewport: {width: 430, height: 844}, contextOptions: {reducedMotion: 'reduce'}, video: 'off'});

async function mount(page, state = 'ready') {
    await page.clock.install();
    await page.addStyleTag({path: path.join(root, 'css/family-tree.css')});
    await page.addScriptTag({path: path.join(root, 'js/family-tree.js')});
    await page.evaluate(({initial, practiceIcon}) => {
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
        if (initial === 'branches') {
            data.speakers = ['child', 'dad', 'mom'];
            data.people = {child: photo(0), dad: photo(-0.74, -2), mom: photo(0.74, -2),
                a: photo(-3, -4), b: photo(3, -4), c: photo(-2.5, -2), d: photo(2.5, -2)};
            data.families = [
                {parents: ['dad', 'mom'], children: ['child']},
                {parents: ['a'], children: ['dad', 'c']},
                {parents: ['b'], children: ['mom', 'd']},
            ];
            data.cues = [cue(1, 'mom', 'mother'), cue(2, 'b', 'grandma'), cue(3, 'a', 'grandpa'),
                cue(4, 'dad', 'father'), cue(5, 'd', 'aunt'), cue(6, 'c', 'uncle'), cue(7, 'child', 'son', 'dad')];
        }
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
        window.LLFamilyTree.open({data, text, practiceIcon, correctSoundUrl: 'right-answer.mp3',
            wrongSoundUrl: 'wrong-answer.mp3',
            onClose() { window.exits = (window.exits || 0) + 1; }});
    }, {initial: state, practiceIcon});
}

test('the Games page launches Family Tree without a demo section and restores keyboard focus', async ({page}) => {
    const origin = 'https://tree.test/course/games/';
    await page.route(origin + '**', route => route.fulfill({
        contentType: 'text/html',
        body: '<article data-ll-family-tree-card><h2>Family tree</h2><button data-ll-family-tree-play>Play</button></article>'
    }));
    async function visit(query) {
        await page.goto(origin + query);
        await page.evaluate(() => {
            window.LLToolsFamilyTree = {data: {speakers: ['child']}, text: {title: 'Aile ağacı'}};
            window.launches = [];
            window.LLFamilyTree = {open(options) { window.launches.push(options); }};
        });
        await page.addScriptTag({path: path.join(root, 'js/family-tree-launch.js')});
    }
    for (const key of ['ll_game', 'll_demo']) {
        await visit('?' + key + '=family-tree&keep=1');
        await expect(page).toHaveURL(origin + '?keep=1');
        expect(await page.evaluate(() => window.launches.map(o => [o.text.title, o.data.speakers])))
            .toEqual([['Aile ağacı', ['child']]]);
        await page.evaluate(() => window.launches[0].onClose());
        await expect(page.locator('[data-ll-family-tree-play]')).toBeFocused();
        await page.keyboard.press('Enter');
        await page.getByRole('heading').click();
        expect(await page.evaluate(() => window.launches.length)).toBe(3);
    }
    for (const query of ['', '?ll_demo=family-tree&ll_game=frog-pond', '?ll_demo=family-tree#ll_game=bubble-pop',
        '?ll_game=family-tree#ll_level_game=space-shooter']) {
        await visit(query);
        expect(await page.evaluate(() => window.launches)).toEqual([]);
        await expect(page).toHaveURL(origin + query);
    }
});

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
    const mark = page.locator('[data-action="practice"] .ll-quiz-mode-glyph path');
    await expect(mark).toHaveCount(2);
    await expect(mark.first()).toHaveAttribute('d', practiceIcon.match(/<path d="([^"]+)"/)[1]);
    for (const id of ['right', 'left']) {
        await page.locator('[data-action="practice"]').click();
        await expect(mark.first()).toHaveCSS('fill', 'rgb(255, 255, 255)');
        expect(await page.evaluate(() => window.heard.at(-1))).toBe('2.wav');
        await expect(page.locator('.ft-destination, .ft-trail, .ft-arrowhead, .ft-to')).toHaveCount(0);
        await expect(page.getByRole('status')).toHaveText('practice');
        await page.locator('[data-id="' + id + '"]').click();
        await expect(page.locator('.ft-hit')).toHaveAttribute('data-id', id);
        await expect(page.locator('.ft-trail')).toHaveCount(0);
        await page.locator('[data-id="' + id + '"]').click();
        expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['2.wav', 'right-answer.mp3']);
        await page.locator('audio').dispatchEvent('ended');
        await page.clock.runFor(210);
        expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['right-answer.mp3', '2.wav']);
        await expect(page.locator('.ft-hit.ft-destination')).toHaveAttribute('data-id', id);
        await expect(page.locator('.ft-earned')).toHaveCount(1);
        await page.locator('[data-action="explore"]').click();
    }
});

test('practice replays the prompt after each miss and hints only after two separate tries', async ({page}) => {
    await mount(page);
    await page.locator('[data-action="practice"]').click();
    const audio = page.locator('audio');
    const wrong = page.locator('[data-id="parent"]');
    const hint = page.locator('.ft-person.ft-hint');
    for (const attempt of [1, 2]) {
        await wrong.click();
        // A second tap during feedback is still part of the same attempt.
        await wrong.click();
        expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['2.wav', 'wrong-answer.mp3']);
        await audio.dispatchEvent('ended');
        await page.clock.runFor(210);
        expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['wrong-answer.mp3', '2.wav']);
        await expect(page.locator('.ft-earned, .ft-destination, .ft-trail')).toHaveCount(0);
        await expect(hint).toHaveCount(attempt - 1);
    }
    await expect(hint).toHaveAttribute('data-id', 'left');
    const isPulsing = () => hint.evaluate(el => el.getAnimations({subtree: true})
        .some(anim => anim.effect.getTiming().iterations === Infinity));
    expect(await isPulsing()).toBe(false);
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await expect.poll(isPulsing).toBe(true);
    await page.emulateMedia({reducedMotion: 'reduce'});
    await page.locator('[data-action="replay"]').click();
    expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['2.wav', '2.wav']);
    await expect(hint).toHaveAttribute('data-id', 'left');

    // The other sister remains a valid choice even with a hint.
    await page.locator('[data-id="right"]').click();
    await expect(hint).toHaveCount(0);
    await expect(page.locator('.ft-earned')).toHaveCount(1);
    await audio.dispatchEvent('ended');
    await page.clock.runFor(210);
    await audio.dispatchEvent('ended');
    await page.clock.runFor(600);
    expect(await page.evaluate(() => window.heard.at(-1))).toBe('3.wav');
    await page.locator('[data-id="left"]').click();
    await audio.dispatchEvent('ended');
    await page.clock.runFor(210);
    expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['wrong-answer.mp3', '3.wav']);
    await expect(hint).toHaveCount(0);
});

test('unavailable wrong-answer audio allows retries and switching modes cancels the pending retry', async ({page}) => {
    await mount(page);
    await page.locator('[data-action="practice"]').click();
    const wrong = page.locator('[data-id="parent"]');
    await wrong.click();
    await page.locator('audio').dispatchEvent('error');
    await page.clock.runFor(30);
    expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['wrong-answer.mp3', '2.wav']);
    await wrong.click();
    await page.clock.runFor(1900);
    await expect(page.locator('.ft-hint')).toHaveAttribute('data-id', 'left');
    expect(await page.evaluate(() => window.heard.slice(-3))).toEqual(['2.wav', 'wrong-answer.mp3', '2.wav']);
    await wrong.click();
    await page.locator('[data-action="listen"]').click();
    await page.clock.runFor(2000);
    await expect(page.locator('.ft-hint')).toHaveCount(0);
    expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['wrong-answer.mp3', '1.wav']);
});

test('failed or stalled correct audio cannot block practice or replay after a mode change', async ({page}) => {
    await mount(page);
    const practice = page.locator('[data-action="practice"]');
    const choose = page.locator('[data-id="left"]');
    await practice.click();
    await page.evaluate(() => { window.audioState = 'pending'; });
    await choose.click();
    await page.evaluate(() => { window.audioState = 'ready'; });
    await page.clock.runFor(1900);
    await expect(page.locator('.ft-hit.ft-destination')).toHaveAttribute('data-id', 'left');
    await page.locator('audio').dispatchEvent('ended');
    await page.clock.runFor(600);
    expect(await page.evaluate(() => window.heard.slice(-3))).toEqual(['right-answer.mp3', '2.wav', '3.wav']);
    await page.locator('[data-id="parent"]').click();
    await page.locator('audio').dispatchEvent('error');
    await page.clock.runFor(30);
    await expect(page.locator('.ft-hit.ft-destination')).toHaveAttribute('data-id', 'parent');
    await page.locator('audio').dispatchEvent('ended');
    await page.clock.runFor(600);
    await page.evaluate(() => { window.audioState = 'pending'; });
    await choose.click();
    await page.evaluate(() => { window.audioState = 'ready'; });
    await page.locator('[data-action="listen"]').click();
    await page.evaluate(() => window.fail(new Error('late rejection')));
    await page.clock.runFor(2000);
    expect(await page.evaluate(() => window.heard.slice(-2))).toEqual(['right-answer.mp3', '1.wav']);
});

test('listening keeps a steady view across the core and each parent’s branch', async ({page}) => {
    await mount(page, 'branches');
    await page.locator('[data-action="listen"]').click();
    const frames = [];
    for (let i = 0; i < 7; i++) {
        if (i) await page.locator('[data-action="next"]').click();
        frames.push(await page.locator('.ft-world').evaluate(world => world.style.transform));
    }
    expect(await page.evaluate(() => window.heard.slice(1))).toEqual(
        ['1.wav', '4.wav', '7.wav', '3.wav', '6.wav', '2.wav', '5.wav']);
    expect(new Set(frames).size).toBe(3);
    expect(frames).toEqual([frames[0], frames[0], frames[0], frames[3], frames[3], frames[5], frames[5]]);
    await page.locator('[data-action="next"]').click();
    await expect(page.locator('.ft-destination')).toHaveAttribute('data-id', 'mom');
    await page.locator('[data-action="previous"]').click();
    await expect(page.locator('.ft-destination')).toHaveAttribute('data-id', 'd');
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
