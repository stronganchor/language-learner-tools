const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const origin = 'https://hatchery.test/';
test.use({
    video: 'off', contextOptions: {reducedMotion: 'reduce'},
    launchOptions: {args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader']},
});

for (const mode of ['webgl', 'fallback', 'stable buffer']) {
    test(`Dragon Hatchery keeps the egg in front of a glowing picture (${mode})`, async ({page}) => {
        const renderer = mode === 'fallback' ? 'fallback' : 'webgl';
        if (mode === 'stable buffer') {
            // Exercise the WebKit resize path in the standard Chromium suite.
            await page.addInitScript(() => Object.defineProperty(navigator, 'vendor', {value: 'Apple Computer, Inc.'}));
        }
        await page.route(origin + '**', route => {
            const file = new URL(route.request().url()).pathname.slice(1);
            if (!file) return route.fulfill({contentType: 'text/html', body:
                '<!doctype html><style>button {overflow:hidden}</style><body></body>'});
            if (file.endsWith('.svg')) return route.fulfill({contentType: 'image/svg+xml', body:
                '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200"><rect width="200" height="200" fill="red"/></svg>'});
            if (file.endsWith('.mp3')) return route.fulfill({path: path.join(root, 'media/daily-transcription-audio-prime.mp3')});
            if (file.startsWith('media/dragon-hatchery/') || file.startsWith('js/')) {
                return route.fulfill({path: path.join(root, file)});
            }
            return route.abort();
        });
        await page.goto(origin);
        await page.addStyleTag({path: path.join(root, 'css/dragon-hatchery.css')});
        await page.addScriptTag({path: path.join(root, 'js/dragon-hatchery.js')});
        await page.evaluate(({origin, renderer}) => {
            if (renderer === 'fallback') {
                const get = HTMLCanvasElement.prototype.getContext;
                HTMLCanvasElement.prototype.getContext = function (type, ...args) {
                    return type === 'webgl2' ? null : get.call(this, type, ...args);
                };
            }
            // Hold the first introduction, including its halo, for both layouts.
            HTMLMediaElement.prototype.play = function () {
                this.onerror = null;
                return Promise.resolve();
            };
            window.LLDragonHatchery.open({
                words: [1, 2].map(id => ({id, image: origin + id + '.svg', audio: origin + id + '.mp3'})),
                text: {}, assets: {base: origin}, canPair: () => true, onClose() {},
            });
        }, {origin, renderer});
        const egg = page.locator('.ll-dragon__egg.introducing');
        await expect(egg).toBeVisible();
        await expect(page.locator('dialog.ll-dragon')).toHaveAttribute('data-renderer', renderer);
        const sizes = () => page.locator('.ll-dragon canvas').evaluateAll(nodes => nodes.map(el => [el.width, el.height]));
        const initial = await sizes();
        for (const viewport of [{width:390, height:844}, {width:1280, height:760}]) {
            await page.setViewportSize(viewport);
            await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
            if (mode === 'stable buffer') {
                expect(await sizes()).toEqual(initial);
                expect(initial[0]).toEqual(initial[1]);
                expect(initial[0][0]).toBeLessThanOrEqual(1024);
            }
            const box = await egg.boundingBox();
            const sample = (offset, x = .5) => page.screenshot({clip: {
                x: Math.round(box.x + box.width*x) - 4, y: Math.round(box.y + offset*box.width) - 4,
                width: 8, height: 8,
            }});
            // Sample above the picture, clear of the replay control.
            const halo = await sample(-.15, .7);
            const hide = await page.addStyleTag({content: '.ll-dragon__egg::before {display:none}'});
            expect((await sample(-.15, .7)).equals(halo), 'halo extends past the top edge of the button').toBe(false);
            await hide.evaluate(el => el.remove());

            // Force an overlap greater than a normal hop. The opaque egg
            // must occlude the red photo while taps still reach the button.
            const front = await sample(1.15);
            const overlap = await page.addStyleTag({content: '.ll-dragon__picture {translate:0 100%}'});
            expect((await sample(1.15)).equals(front), 'picture must stay behind the egg').toBe(true);
            await overlap.evaluate(el => el.remove());
            expect(await egg.evaluate(el => {
                const art = el.querySelector('.ll-dragon__art').getBoundingClientRect();
                return document.elementFromPoint(art.x + art.width/2, art.y + art.height/2).closest('button') === el;
            })).toBe(true);
        }
        await page.keyboard.press('Escape');
    });
}
