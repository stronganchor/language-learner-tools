const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const origin = 'https://preview.test/';
const games = ['hungry-monsters', 'dragon-hatchery'];
const words = Array.from({length: 8}, (_, n) => ({
    id: n + 1, image: origin + n + '.svg', gender: n % 2 ? 'masculine' : 'feminine',
    label: 'Animal ' + n, audio: origin + n + '.mp3', intro: origin + n + '-intro.mp3',
    question: origin + n + '-question.mp3',
    audio_files: [{url: origin + n + '.mp3', recording_type: 'isolation'}],
}));
const assets = {base: origin, version: 'test', masculine: origin + 'oh.mp3', feminine: origin + 'ah.mp3',
    munch: origin + 'munch.mp3', correct: origin + 'correct.mp3'};
test.use({
    video: 'off', contextOptions: {reducedMotion: 'reduce'}, viewport: {width: 390, height: 844},
    launchOptions: {args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader']},
});

async function renderPrivateSection(page, {adventure = false, explorer = false, say = false, rush = false, tree = false} = {}) {
    await page.setContent(`
        <div data-ll-wordset-games-root>
            ${adventure ? '<a href="/adventure/" data-zo-adventure><img src="/1.svg"><strong>Adventure</strong></a>' : ''}
            <section data-ll-game-demos>
                <h2>Private demos</h2>
                <div class="ll-wordset-games-catalog">
                    ${rush ? '<article data-ll-demo-card="word-rush"><button data-ll-demo-play>Play</button></article>' : ''}
                    ${say ? '<article data-ll-demo-card="do-what-i-say"><img alt=""><button data-ll-demo-play>Play</button></article>' : ''}
                    ${tree ? '<article data-ll-demo-card="family-tree"><img alt=""><button data-ll-demo-play>Play</button></article>' : ''}
                    ${explorer ? '<article data-ll-demo-card="explorer">Explore</article>' : ''}
                </div>
            </section>
        </div>`);
    await page.evaluate(() => {
        window.LLToolsGameDemos = {text: {play: 'Play'}, say: {text: {title: 'Dediğimi Yap'}, assets: {version: 'test'}}};
        window.launches = [];
        window.LLToolsGameDemos.rush = {text: {title: 'Word Rush'}, wordsetId: 7970};
        window.LLWordRush = {open(options) { window.launches.push(options); }};
        window.LLDoWhatISay = {open(options) { window.launches.push(options); }};
        window.LLToolsGameDemos.tree = {text: {title: 'Aile ağacı'}, data: {speakers: ['child']}};
        window.LLFamilyTree = {open(options) { window.launches.push(options); }};
    });
    await page.addScriptTag({path: path.join(root, 'js/wordset-game-demos.js')});
    return page.locator('[data-ll-game-demos]');
}

test('the private section prepends the authorized adventure without public games', async ({page}) => {
    const section = await renderPrivateSection(page, {adventure: true, explorer: true});
    const link = section.getByRole('link', {name: 'Play Adventure'});
    await expect(link).toHaveAttribute('href', '/adventure/');
    await expect(section.locator('[data-ll-demo-card="adventure"] img')).toHaveAttribute('src', '/1.svg');
    await expect(section.locator('h3')).toHaveText('Adventure');
    expect(await section.locator('[data-ll-demo-card]').evaluateAll(cards => cards.map(c => c.dataset.llDemoCard)))
        .toEqual(['adventure', 'explorer']);
});

test('the private launcher leaves old Word Rush shortcuts to the public catalog even on cached demo markup', async ({page}) => {
    await page.route(origin + '**', route => route.fulfill({body: '', contentType: 'text/html'}));
    await page.goto(origin + '?ll_demo=word-rush&keep=1');
    const section = await renderPrivateSection(page, {rush: true, say: true, adventure: true});
    await expect(page).toHaveURL(origin + '?ll_demo=word-rush&keep=1');
    await section.locator('[data-ll-demo-card="word-rush"] button').dispatchEvent('click');
    expect(await page.evaluate(() => window.launches)).toEqual([]);
});

test('the command game consumes only its owner shortcut', async ({page}) => {
    await page.route(origin + '**', route => route.fulfill({body: '', contentType: 'text/html'}));
    await page.goto(origin + '?ll_demo=do-what-i-say&keep=1');
    const section = await renderPrivateSection(page, {adventure: true, explorer: true, say: true});
    expect(await section.locator('[data-ll-demo-card]').evaluateAll(cards => cards.map(c => c.dataset.llDemoCard)))
        .toEqual(['do-what-i-say', 'adventure', 'explorer']);
    await expect(page).toHaveURL(origin + '?keep=1');
    expect(await page.evaluate(() => window.launches.map(o => [o.text.title, o.assets.version]))).toEqual([['Dediğimi Yap', 'test']]);
    await page.evaluate(() => window.launches[0].onClose());
    await expect(section.locator('[data-ll-demo-play]')).toBeFocused();
    await page.keyboard.press('Enter');
    await section.locator('[data-ll-demo-card="do-what-i-say"] img').dispatchEvent('click');
    expect(await page.evaluate(() => window.launches.length)).toBe(3);
});

test('the family tree opens only from its own private card and returns focus there', async ({page}) => {
    await page.route(origin + '**', route => route.fulfill({body: '', contentType: 'text/html'}));
    await page.goto(origin + '?ll_demo=family-tree&keep=1');
    const section = await renderPrivateSection(page, {say: true, tree: true});
    await expect(page).toHaveURL(origin + '?keep=1');
    expect(await page.evaluate(() => window.launches.map(o => [o.text.title, o.data.speakers])))
        .toEqual([['Aile ağacı', ['child']]]);
    await page.evaluate(() => window.launches[0].onClose());
    await expect(section.locator('[data-ll-demo-card="family-tree"] button')).toBeFocused();
    await page.keyboard.press('Enter');
    expect(await page.evaluate(() => window.launches.length)).toBe(2);
    await page.goto(origin + '?ll_demo=family-tree&ll_game=frog-pond');
    await renderPrivateSection(page, {tree: true});
    expect(await page.evaluate(() => window.launches)).toEqual([]);
});

test('the private section hides only when there are no remaining demos', async ({page}) => {
    await expect(await renderPrivateSection(page)).toBeHidden();
    await expect(await renderPrivateSection(page, {explorer: true})).toBeVisible();
    const section = await renderPrivateSection(page, {adventure: true});
    await expect(section.getByRole('link', {name: 'Play Adventure'})).toBeVisible();
});

for (const [slug, engine] of [
    ['do-what-i-say', 'LLDoWhatISay'], ['frog-pond', 'LLFrogPond'],
    ['dragon-hatchery', 'LLDragonHatchery'], ['hungry-monsters', 'LLHungryMonsters'],
]) {
    test(slug + ' shows a spinner and announces loading while scene assets are pending', async ({page}) => {
        await page.setContent('<button>Play</button>');
        await page.route(origin + '**', () => {}); // Leave the scene and media pending until close.
        for (const name of ['wordset-pages', slug]) {
            await page.addStyleTag({path: path.join(root, 'css', name + '.css')});
        }
        await page.addScriptTag({path: path.join(root, 'js', slug + '.js')});
        await page.evaluate(({engine, words, assets}) => {
            document.querySelector('button').onclick = () => window[engine].open({
                words, assets: engine === 'LLFrogPond' ? assets.base : assets, onClose() {},
                canPair: (a,b) => a.id !== b.id, text: {title: 'Game', loading: 'Preparing game...'}
            });
        }, {engine, words, assets});
        await page.getByRole('button', {name: 'Play'}).click();
        const game = page.getByRole('dialog');
        const spinner = game.locator('.ll-game-loading-indicator');
        const animation = () => spinner.evaluate(el => getComputedStyle(el, '::before').animationName);
        await expect(spinner).toBeVisible();
        await expect(game.getByRole('status')).toHaveText('Preparing game...');
        await expect(game.getByRole('status')).toHaveCSS('clip-path', 'inset(50%)');
        expect(await animation()).toBe('none');
        await page.emulateMedia({reducedMotion: 'no-preference'});
        expect(await animation()).not.toBe('none');
        await page.keyboard.press('Escape');
        await expect(game).toHaveCount(0);
    });
}

async function mount(page) {
    await page.route(origin + '**', route => {
        if (route.request().url() === origin) {
            return route.fulfill({contentType: 'text/html', body: `<!doctype html><meta charset="UTF-8">
                <button id="monsters">Monsters</button><button id="dragons">Dragons</button>`});
        }
        const file = new URL(route.request().url()).pathname.slice(1);
        if (/^js\/(?:vendor\/three-[\d.]+\.module|(?:hungry-monsters|dragon-hatchery)-scene)\.js$/.test(file)
            || /^media\/(?:hungry-monsters|dragon-hatchery)\/[\w-]+\.(?:bin|webp)$/.test(file)) {
            return route.fulfill({path: path.join(root, file)});
        }
        if (route.request().url().endsWith('.svg')) {
            return route.fulfill({contentType: 'image/svg+xml', body:
                '<svg width="200" height="200" xmlns="http://www.w3.org/2000/svg"><circle cx="100" cy="100" r="70"/></svg>'});
        }
        return route.fulfill({path: path.join(root, 'media/daily-transcription-audio-prime.mp3')});
    });
    await page.goto(origin);
    await page.evaluate(config => {
        window.gameFixture = config;
        window.heard = [];
        window.speakers = [];
        window.narration = [];
        HTMLMediaElement.prototype.play = function () {
            const url = this.src;
            window.heard.push(url);
            this.dispatchEvent(new Event('playing'));
            if (url.endsWith('-intro.mp3')) {
                window.narration.push([document.querySelector('dialog').dataset.state,
                    !!document.querySelector('[data-monster].speaking')]);
            }
            if (url === config.assets.masculine || url === config.assets.feminine) {
                window.speakers.push(document.querySelector('[data-monster].speaking')?.dataset.monster);
            }
            setTimeout(() => {
                if (url === this.src) this.dispatchEvent(new Event('ended'));
            }, 50);
            return Promise.resolve();
        };
    }, {words, dragonWords: words, assets});
    for (const name of games) {
        await page.addStyleTag({path: path.join(root, 'css/' + name + '.css')});
        await page.addScriptTag({path: path.join(root, 'js/' + name + '.js')});
    }
    // Exercise each engine independently of the catalog and the remaining owner demos.
    await page.evaluate(() => {
        const config = window.gameFixture;
        const options = {assets: config.assets, onClose() {}};
        document.querySelector('#monsters').onclick = () => window.LLHungryMonsters.open({
            ...options, words: config.words, text: {title: 'Monsters'}, roundSize: 6,
        });
        document.querySelector('#dragons').onclick = () => window.LLDragonHatchery.open({
            ...options, words: config.dragonWords, text: {title: 'Dragons'}, roundSize: 4,
            canPair: (a, b) => a.id !== b.id,
        });
    });
}

test('Hungry Monsters prioritizes review words within each half of a six-card round', async ({page}) => {
    await mount(page);
    await page.evaluate(() => {
        Math.random = () => .9999;
        for (const word of window.gameFixture.words) {
            word.game_priority = word.gender === 'feminine' ? 2 : Number(word.id === 8);
        }
    });
    await page.locator('#monsters').click();
    const queue = page.locator('.ll-hungry__slot img');
    await expect(queue).toHaveCount(6);
    expect(await queue.evaluateAll(images => images.map(img => img.src).sort()))
        .toEqual([1, 2, 3, 4, 5, 8].map(id => words[id - 1].image));
    await page.keyboard.press('Escape');
});

test('Hungry Monsters shortens sparse rounds to keep the split within one card', async ({page}) => {
    await mount(page);
    for (const [blue, pink, count] of [[2, 6, 5], [7, 1, 3], [2, 2, 4]]) {
        await page.evaluate(({words, blue, pink}) => {
            window.gameFixture.words = words.slice(0, blue + pink).map((word, i) => ({
                ...word, gender: i < blue ? 'masculine' : 'feminine',
            }));
        }, {words, blue, pink});
        await page.locator('#monsters').click();
        const queue = page.locator('.ll-hungry__slot img');
        await expect(queue).toHaveCount(count);
        await expect(page.getByRole('progressbar')).toHaveAttribute('aria-valuemax', String(count));
        const images = await queue.evaluateAll(items => items.map(img => img.src));
        expect(new Set(images).size).toBe(count);
        expect(words.slice(0, blue).filter(word => images.includes(word.image))).toHaveLength(Math.min(blue, Math.ceil(count / 2)));
        await page.keyboard.press('Escape');
    }
});

test('the opening teaches the deck in order, then every prompt gets both voices and correct meals get narration', async ({page}) => {
    await mount(page);
    await page.evaluate(() => {
        window.answers = [];
        const open = window.LLHungryMonsters.open;
        window.LLHungryMonsters.open = options => open({...options, onAnswer({word, correct, firstAttempt, recordingType}) {
            window.answers.push([word.id, correct, firstAttempt, recordingType]);
        }});
    });
    const play = page.locator('#monsters');
    await play.click();
    const scene = page.locator('dialog.ll-hungry');
    await expect(scene).toHaveAttribute('data-renderer', 'webgl');
    await expect(scene).toHaveAttribute('data-state', 'ready');
    const queue = scene.locator('.ll-hungry__slot');
    const order = await queue.locator('img').evaluateAll(images => images.map(img => img.src));
    const deck = order.map(src => words.find(w => w.image === src));
    expect(new Set(order).size).toBe(6);
    const expected = deck.flatMap(w => [w.intro, assets[w.gender]]);
    for (let i = 0; i < 6; i++) {
        await expect(scene).toHaveAttribute('data-state', 'ready');
        const id = Number(await scene.locator('[data-word-id]').getAttribute('data-word-id'));
        const word = words[id - 1];
        expect(word).toEqual(deck[i]);
        await expect(scene.locator('.ll-hungry__slot.waiting')).toHaveCount(6-i);
        await expect(scene.locator('.ll-hungry__slot.filled')).toHaveCount(i);
        await expect(queue.nth(i)).toHaveClass(/current/);
        expected.push(word.audio, assets.masculine, assets.feminine);
        if (!i) {
            await scene.locator('[data-monsters-replay]').click();
            await expect(scene).toHaveAttribute('data-state', 'ready');
            expect(await page.evaluate(() => window.answers)).toEqual([]);
            expected.push(word.audio, assets.masculine, assets.feminine);
            await scene.locator('[data-monster]:not([data-monster="' + word.gender + '"])').click();
            await expect(scene).toHaveAttribute('data-state', 'ready');
            expected.push(word.audio, assets.masculine, assets.feminine);
            await page.setViewportSize({width: 810, height: 520});
        }
        await expect(scene.locator('[data-monster].speaking')).toHaveCount(0);
        expect(await page.evaluate(() => window.heard)).toEqual(expected);
        await scene.locator('[data-monster="' + word.gender + '"]').click();
        expected.push(assets.munch, assets.correct, word.intro);
    }
    await expect(scene).toHaveAttribute('data-state', 'won');
    expect(await page.evaluate(() => window.answers)).toEqual([
        [deck[0].id, false, true, 'isolation'], ...deck.map((word, i) => [word.id, true, i > 0, 'isolation'])
    ]);
    expect(await page.evaluate(() => window.heard)).toEqual(expected);
    expect(deck.filter(word => word.gender === 'feminine')).toHaveLength(3);
    await expect(scene.locator('.ll-hungry__slot.filled')).toHaveCount(6);
    expect(await page.evaluate(() => window.speakers)).toEqual([
        ...deck.map(w => w.gender), ...Array(8).fill(['masculine', 'feminine']).flat(),
    ]);
    expect(await page.evaluate(() => window.narration)).toEqual([
        ...Array(6).fill(['present', false]), ...Array(6).fill(['intro', false]),
    ]);
    // Even when every high-priority choice favors blue, Play Again deals 3+3.
    await page.evaluate(() => {
        for (const word of window.gameFixture.words) word.game_priority = Number(word.gender === 'masculine');
    });
    await scene.locator('[data-monsters-again]').click();
    await expect(scene.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '0');
    const replay = await queue.locator('img').evaluateAll(images => images.map(img => img.src));
    expect(new Set(replay).size).toBe(6);
    expect(words.filter(word => word.gender === 'masculine' && replay.includes(word.image))).toHaveLength(3);
    await scene.locator('[data-monsters-close]').click();
    await expect(play).toBeFocused();
});

test('each voice cycles through four takes without adjacent repeats or changing the order of the cue', async ({page}) => {
    await mount(page);
    const voices = {};
    for (const gender of ['masculine', 'feminine']) {
        voices[gender] = ['', '-2', '-3', '-4'].map(suffix => assets[gender].replace('.mp3',suffix + '.mp3'));
    }
    await page.evaluate(takes => Object.assign(window.gameFixture.assets,takes), voices);
    const scene = page.locator('dialog.ll-hungry');
    await page.locator('#monsters').click();
    for (let n = 0; n < 8; n++) {
        if (n) await scene.locator('[data-monsters-replay]').click();
        await expect(scene).toHaveAttribute('data-state','ready');
        const pair = await page.evaluate(() => window.heard.slice(-2));
        expect(voices.masculine).toContain(pair[0]);
        expect(voices.feminine).toContain(pair[1]);
    }
    const log = await page.evaluate(() => window.heard);
    for (const bank of Object.values(voices)) {
        const played = log.filter(url => bank.includes(url));
        expect(played.length).toBeGreaterThanOrEqual(8);
        for (let i=0; i<played.length; i++) {
            if (i) expect(played[i]).not.toBe(played[i-1]);
            if (i%4 === 0) expect(new Set(played.slice(i,i+4)).size).toBe(Math.min(4,played.length-i));
        }
    }
    await page.keyboard.press('Escape');
});

test.describe('early monster answers', () => {
    test.use({hasTouch: true});

    test('a tap can interrupt the word or either voice, and dragging works during the word', async ({page}) => {
        await mount(page);
        await page.evaluate(() => {
            // Keep each choice open indefinitely. A sound that ends on its own
            // could let Playwright silently wait for the old answer gate.
            const holds = ['present','isolation','chew','masculine','chew','feminine','chew','isolation','chew'];
            const play = HTMLMediaElement.prototype.play;
            HTMLMediaElement.prototype.play = function () {
                const phase = document.querySelector('dialog').dataset.state;
                const cue = phase === 'voice' ? (this.src === window.gameFixture.assets.masculine ? 'masculine' : 'feminine') : phase;
                if (cue !== holds[0]) return play.call(this);
                window.held = holds.shift();
                window.heard.push(this.src);
                this.dispatchEvent(new Event('playing'));
                window.release = this.onended;
                return Promise.resolve();
            };
        });
        const scene = page.locator('dialog.ll-hungry');
        const card = scene.locator('[data-monsters-replay]');
        const held = cue => page.waitForFunction(name => window.held === name, cue, {timeout: 7000});
        await page.locator('#monsters').click();
        await held('present');
        await expect(scene.locator('[data-monster][aria-disabled="true"]')).toHaveCount(2);
        await page.keyboard.press('1');
        await expect(scene).toHaveAttribute('data-state','present');
        await page.evaluate(() => window.release());

        const expected = [];
        for (const [i, cue] of ['isolation','masculine','feminine','isolation'].entries()) {
            await held(cue);
            const word = words[Number(await card.getAttribute('data-word-id')) - 1];
            const target = scene.locator('[data-monster="' + word.gender + '"]');
            expected.push(word.audio);
            if (cue !== 'isolation') expected.push(assets.masculine);
            if (cue === 'feminine') expected.push(assets.feminine);
            await expect(scene.locator('[data-monster][aria-disabled="false"]')).toHaveCount(2);
            await page.evaluate(() => { window.lateEnd = window.release; });
            if (i === 3) await card.dragTo(target);
            else await target.tap();
            await held('chew');
            // A late callback and a second answer must leave the same meal in progress.
            await page.evaluate(() => window.lateEnd());
            await page.keyboard.press('2');
            await expect(scene).toHaveAttribute('data-state','chew');
            await expect(scene.locator('[data-monster].speaking')).toHaveCount(0);
            await page.evaluate(() => window.release());
            expected.push(assets.munch, assets.correct, word.intro);
        }
        await expect(scene).toHaveAttribute('data-state','ready');
        await expect(scene.locator('.ll-hungry__slot.filled')).toHaveCount(4);
        const next = words[Number(await card.getAttribute('data-word-id')) - 1];
        expected.push(next.audio, assets.masculine, assets.feminine);
        // The opening contributes one introduction and one voice per picture.
        expect(await page.evaluate(() => window.heard.slice(12))).toEqual(expected);
        await page.keyboard.press('Escape');
    });

    test('a keypress can intercept the incoming picture before its word starts', async ({page}) => {
        await page.emulateMedia({reducedMotion: 'no-preference'});
        await mount(page);
        await page.evaluate(() => {
            const animate = Element.prototype.animate;
            Element.prototype.animate = function (...args) {
                const animation = animate.apply(this, args);
                if (!window.incoming && document.querySelector('dialog').dataset.state === 'retrieve') {
                    window.incoming = animation;
                    animation.pause();
                }
                return animation;
            };
        });
        const scene = page.locator('dialog.ll-hungry');
        await page.locator('#monsters').click();
        await page.waitForFunction(() => !!window.incoming, null, {timeout: 12000});
        const word = words[Number(await scene.locator('[data-word-id]').getAttribute('data-word-id')) - 1];
        await page.keyboard.press(word.gender === 'masculine' ? '1' : '2');
        await expect(scene).toHaveAttribute('data-state','ready');
        const next = words[Number(await scene.locator('[data-word-id]').getAttribute('data-word-id')) - 1];
        expect(await page.evaluate(() => window.heard.slice(12))).toEqual([
            assets.munch, assets.correct, word.intro, next.audio, assets.masculine, assets.feminine,
        ]);
        await expect(scene.locator('.ll-hungry__slot.filled')).toHaveCount(1);
        await page.keyboard.press('Escape');
    });
});

for (const hasQuestion of [true,false]) {
    test('idle arrows point both ways and a learner can answer ' + (hasQuestion ? 'during the question' : 'without a question'), async ({page}) => {
        await mount(page);
        await page.evaluate(hasQuestion => {
            if (!hasQuestion) window.gameFixture.words.forEach(w => w.question = '');
            const play = HTMLMediaElement.prototype.play;
            HTMLMediaElement.prototype.play = function () {
                if (!this.src.endsWith('-question.mp3')) return play.call(this);
                window.heard.push(this.src);
                // Hold the question open to check answering interrupts it.
                return Promise.resolve();
            };
        },hasQuestion);
        const scene = page.locator('.ll-hungry');
        await page.locator('#monsters').click();
        await expect(scene).toHaveAttribute('data-state','ready');
        const arrows = scene.locator('.ll-hungry__arrows');
        await expect(arrows).toBeHidden();
        const word = words[Number(await scene.locator('[data-word-id]').getAttribute('data-word-id'))-1];
        const heard = await page.evaluate(() => window.heard);
        await expect(arrows).toBeVisible();
        const path = await arrows.locator('path').first().getAttribute('d');
        expect(path.match(/Q/g)).toHaveLength(2);
        expect(path).not.toContain('NaN');
        expect(await page.evaluate(() => window.heard)).toEqual(hasQuestion ? [...heard,word.question] : heard);
        await scene.locator('[data-monster="'+word.gender+'"]').click();
        await expect(arrows).toBeHidden();
        await expect(scene.locator('.ll-hungry__slot.filled')).toHaveCount(1);
        await expect(scene).toHaveAttribute('data-state','ready');
        await page.keyboard.press('Escape');
        await expect(scene).toHaveCount(0);
    });
}

test('3D eggs and dragons move through hatching and flight, with still poses for reduced motion', async ({page}) => {
    await mount(page);
    const changes = await page.evaluate(async () => {
        // A transparent scene excludes the moving valley and clouds. Sample
        // above the nest at fixed times, independent of screen refresh rate.
        const {createScene} = await import('/js/dragon-hatchery-scene.js');
        const bytes = await (await fetch('/media/dragon-hatchery/hatchery.bin')).arrayBuffer();
        const canvas = document.createElement('canvas');
        const scene = createScene(canvas, bytes, true);
        const gl = canvas.getContext('webgl2');
        scene.reduceLoad();
        function frame(hits, flight, time, still, age) {
            scene.draw(192, 192, [{x: .5, y: .5, width: 1, lift: 0, age, hits}], time, flight, still);
            const pixels = new Uint8Array(192 * 128 * 4);
            gl.readPixels(0, 64, 192, 128, gl.RGBA, gl.UNSIGNED_BYTE, pixels);
            return pixels;
        }
        function changedPixels(a, b) {
            let count = 0;
            for (let i = 0; i < a.length; i += 4) {
                if (Math.abs(a[i] - b[i]) + Math.abs(a[i+1] - b[i+1]) + Math.abs(a[i+2] - b[i+2]) > 60) count++;
            }
            return count;
        }
        try {
            return [0, 1, 2, 3, 4].map(stage => {
                const hits = Math.min(stage, 3);
                const loop = (time, still) => frame(hits, stage === 4 ? 3 + time : 0, time, still, 10 + time);
                const settled = loop(.67, false);
                const early = frame(hits, stage === 4 ? .25 : 0, .67, false, stage === 4 ? 10 : .25);
                return {
                    transition: changedPixels(early, settled),
                    moving: changedPixels(loop(.1, false), settled),
                    still: changedPixels(loop(.1, true), loop(.67, true)),
                };
            });
        } finally {
            scene.dispose();
        }
    });
    changes.forEach(({transition, moving, still}, stage) => {
        if (stage > 0) expect(transition, 'entering stage ' + stage).toBeGreaterThan(100);
        expect(moving, 'animation at stage ' + stage).toBeGreaterThan(100);
        expect(still, 'reduced motion at stage ' + stage).toBe(0);
    });
});

test('dragon introductions resume at the blocked repetition and missing audio falls back to isolation', async ({page}) => {
    await mount(page);
    await page.evaluate(() => {
        const config = window.gameFixture;
        config.dragonWords = config.dragonWords.slice(0, 2).map((word, i) => ({...word, intro: i ? word.intro : ''}));
        const play = HTMLMediaElement.prototype.play;
        let blocked = false;
        HTMLMediaElement.prototype.play = function () {
            if (this.src.endsWith('-intro.mp3') || this.src.endsWith('-question.mp3')) {
                return Promise.reject(new DOMException('Missing clip', 'NotSupportedError'));
            }
            if (!blocked && window.heard.length === 1) {
                blocked = true;
                return Promise.reject(new DOMException('Tap to continue', 'NotAllowedError'));
            }
            return play.call(this);
        };
    });
    await page.locator('#dragons').click();
    const scene = page.locator('dialog.ll-dragon');
    const speaker = scene.locator('[data-dragon-audio]');
    await expect(speaker).toHaveClass(/waiting/);
    await expect(scene.locator('.introducing')).toHaveCount(1);
    await expect(scene.locator('[data-dragon-egg]:enabled')).toHaveCount(0);
    await speaker.click();
    await expect(scene).toHaveAttribute('data-state', 'ready');
    const order = await scene.locator('[data-dragon-egg]').evaluateAll(eggs => eggs.map(egg => Number(egg.dataset.wordId)));
    const heard = await page.evaluate(() => window.heard);
    expect(order).toHaveLength(2);
    expect(heard.slice(0, 6)).toEqual(order.flatMap(id => Array(3).fill(words[id - 1].audio)));
    expect(order.map(id => words[id - 1].audio)).toContain(heard[6]);
    await speaker.click();
    expect(await page.evaluate(() => window.heard)).toEqual([...heard, heard[6]]);
    await page.keyboard.press('Escape');
});

test('replaying or missing a moving egg leaves it intact until the correct recall', async ({page}) => {
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await mount(page);
    const play = page.locator('#dragons');
    await play.click();
    const scene = page.locator('dialog.ll-dragon');
    await expect(scene).toHaveAttribute('data-renderer', 'webgl');
    await expect(scene).toHaveAttribute('data-state', 'ready');
    const prompt = await scene.locator('audio').getAttribute('src');
    const id = words.find(word => word.question === prompt).id;
    const target = scene.locator('[data-word-id="' + id + '"]');
    const wrong = scene.locator('[data-dragon-egg]:visible:not([data-word-id="' + id + '"])');
    const heard = await page.evaluate(() => window.heard);
    await scene.locator('[data-dragon-audio]').click();
    await wrong.click();
    await expect(scene).toHaveAttribute('data-state', 'ready');
    expect(await page.evaluate(() => window.heard)).toEqual([...heard, prompt, prompt]);
    await expect(wrong).toBeDisabled();
    await expect(scene.locator('[data-stage="0"]')).toHaveCount(4);
    await target.click();
    await expect(target).toHaveAttribute('data-stage', '1');
    await expect(scene.locator('[data-stage="0"]')).toHaveCount(3);
    await scene.locator('[data-dragon-close]').click();
    await expect(scene).toHaveCount(0);
    await expect(play).toBeFocused();
});

test('each egg gets three alternating introductions and needs three correct questions before flight', async ({page}) => {
    await mount(page);
    await page.locator('#dragons').click();
    const scene = page.locator('dialog.ll-dragon');
    await expect(scene).toHaveAttribute('data-renderer', 'webgl');
    for (let turn = 0; turn < 12; turn++) {
        await expect(scene).toHaveAttribute('data-state', 'ready');
        const url = await scene.locator('audio').getAttribute('src');
        const word = words.find(row => row.question === url);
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
    const heard = await page.evaluate(() => window.heard);
    const introductions = heard.filter(url => !url.endsWith('-question.mp3'));
    expect(heard).toHaveLength(12 + 13); // 12 teaching clips, 12 questions and a miss.
    expect(introductions).toHaveLength(12);
    expect(heard.slice(0, 6)).toEqual(introductions.slice(0, 6));
    const order = await scene.locator('[data-dragon-egg]').evaluateAll(eggs => eggs.map(egg => Number(egg.dataset.wordId)));
    order.forEach((id, index) => {
        const {intro, audio} = words[id - 1];
        const clips = introductions.slice(3 * index, 3 * index + 3);
        expect([[intro, audio, intro], [audio, intro, audio]]).toContainEqual(clips);
    });
    await scene.locator('[data-dragon-again]').click();
    await expect(scene.locator('[data-stage="0"]')).toHaveCount(4);
    await page.keyboard.press('Escape');
    await expect(scene).toHaveCount(0);
});

test('a gesture-blocked second voice resumes at the same clip after retry', async ({page}) => {
    await mount(page);
    await page.evaluate(() => {
        const play = HTMLMediaElement.prototype.play;
        let blocked = false;
        HTMLMediaElement.prototype.play = function () {
            if (!blocked && document.querySelector('dialog').dataset.state === 'voice' && this.src === window.gameFixture.assets.feminine) {
                blocked = true;
                return Promise.reject(new DOMException('Gesture required', 'NotAllowedError'));
            }
            return play.call(this);
        };
    });
    await page.locator('#monsters').click();
    const scene = page.locator('dialog.ll-hungry');
    await expect(scene).toHaveAttribute('data-state', 'retry');
    await expect(scene.locator('[data-monster][aria-disabled="true"]')).toHaveCount(2);
    await page.keyboard.press('1');
    const cue = await page.evaluate(() => window.heard);
    expect(cue.length).toBe(14);
    expect(cue.at(-1)).toBe(assets.masculine);
    await scene.locator('[data-monsters-again]').click();
    await expect(scene).toHaveAttribute('data-state', 'ready');
    expect(await page.evaluate(() => window.heard)).toEqual([...cue, assets.feminine]);
    await expect(scene.locator('[role="progressbar"]')).toHaveAttribute('aria-valuenow', '0');
    await page.keyboard.press('Escape');
});

test('both games have a playable fallback without WebGL', async ({page}) => {
    await mount(page);
    await page.evaluate(() => {
        const original = HTMLCanvasElement.prototype.getContext;
        HTMLCanvasElement.prototype.getContext = function (type, ...args) {
            return type.startsWith('webgl') ? null : original.call(this, type, ...args);
        };
    });
    await page.locator('#monsters').click();
    const scene = page.locator('dialog.ll-hungry');
    await expect(scene).toHaveAttribute('data-renderer', 'fallback');
    await expect(scene).toHaveAttribute('data-state', 'ready');
    expect(await page.evaluate(() => window.heard.slice(-2))).toEqual([assets.masculine, assets.feminine]);
    await expect.poll(() => scene.locator('.ll-hungry__still').evaluate(img => img.naturalWidth)).toBeGreaterThan(0);
    await scene.locator('[data-monsters-close]').click();
    await page.locator('#dragons').click();
    await expect(page.locator('dialog.ll-dragon')).toHaveAttribute('data-renderer', 'fallback');
    await expect(page.locator('dialog.ll-dragon')).toHaveAttribute('data-state', 'ready');
    const egg = page.locator('[data-dragon-egg="0"] .ll-dragon__art');
    await expect(egg).toHaveCSS('background-image', /0-0\.webp/);
    await page.keyboard.press('Escape');
    await expect(page.locator('dialog[open]')).toHaveCount(0);

    await page.emulateMedia({reducedMotion: 'no-preference'});
    const [animation] = await Promise.all([
        page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/0-0-motion.webp')),
        page.locator('#dragons').click(),
    ]);
    await expect(egg).toHaveCSS('background-image', /0-0-motion\.webp/);
    expect((await animation.body()).includes('ANMF')).toBe(true);
    await page.keyboard.press('Escape');
});
