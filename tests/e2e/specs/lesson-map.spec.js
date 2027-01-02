const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const fs = require('node:fs');
const base = path.resolve(__dirname, '../../..');
const config = JSON.parse(execFileSync(process.env.PHP_BIN || 'php', ['-r', [
    "define('ABSPATH', __DIR__); define('LL_TOOLS_BASE_URL', 'https://lesson.example/');",
    "function __($value,$domain){return $value;} function get_permalink($id){return '/lesson';}",
    "require 'includes/pages/lesson-map.php'; echo json_encode(ll_tools_lesson_map_options(42));"
].join(' ')], { cwd: base, encoding: 'utf8' }));
async function setup(page, fail = false) {
    await page.route('https://lesson.example/**', route => {
        if (fail) { fail = false; return route.abort(); }
        const name = path.basename(route.request().url());
        return route.fulfill({path: path.join(base, 'media/lesson-maps', name), contentType:'image/webp'});
    });
    await page.setContent('<meta name="viewport" content="width=device-width, initial-scale=1"><body class="ll-map-page"><main id="ll-lesson-map"></main></body>');
    await page.addStyleTag({path: path.join(base, 'css/lesson-map.css')});
    await page.evaluate(options => { window.LLLessonMap = options; }, config);
    await page.addScriptTag({path: path.join(base, 'js/lesson-map.js')});
}
async function snap(page, name) {
    if (process.env.LL_MAP_SHOTS) await page.screenshot({ path: path.join(process.env.LL_MAP_SHOTS, name + '.png'), fullPage: true });
}
async function fit(page) {
    const overflows = await page.locator('.lm-slot,.lm-label').evaluateAll(els => els.filter(e => {
        const box = e.getBoundingClientRect();
        const word = e.querySelector('bdi')?.getBoundingClientRect();
        return box.x < 0 || box.right > window.innerWidth || box.bottom > window.innerHeight + 1
            || (word && (word.left < box.left || word.right > box.right || word.bottom > box.bottom));
    }).map(e => e.outerHTML));
    expect(overflows).toEqual([]);
}
function answers(page, stage, i) {
    return [page.locator('.lm-label').getByText(config.boards[stage].places[i][0],{exact:true}),page.locator('.lm-slot').nth(i)];
}
test('drag, reverse selection, hint, keyboard, score, review and replay', async ({page}) => {
    await page.setViewportSize({width:1280,height:800});
    await setup(page);
    await expect(page.locator('.lm-label')).toHaveCount(5);
    await snap(page, 'desktop');
    await fit(page);
    const [a, target] = answers(page, 0, 0);
    await a.dragTo(target);
    await expect(target).toBeDisabled({timeout:3000});
    const [b, target2] = answers(page, 0, 1);
    await target2.click();
    await b.click();
    const [c, target3] = answers(page, 0, 2);
    await c.click();
    await page.locator('.lm-slot').nth(4).click();
    await page.locator('.lm-slot').nth(4).click();
    await expect(target3).toHaveClass(/is-hint/);
    await target3.click();
    for (const i of [3,4]) {
        const [label, spot] = answers(page, 0, i);
        await label.locator('..').press('Enter');
        await spot.press('Space');
    }
    await page.getByRole('button',{name:'Next map'}).click();
    for (let i=0; i<5; i++) {
        const [word, spot] = answers(page, 1, i);
        await word.click(); await spot.click();
    }
    await expect(page.locator('.lm-guide')).toContainText('9 / 10');
    await page.getByRole('button',{name:'Review maps'}).click();
    await expect(page.locator('.lm-slot.is-filled')).toHaveCount(5);
    await page.getByRole('button',{name:'Next map'}).click();
    await page.getByRole('button',{name:'Play again'}).click();
    await expect(page.locator('.lm-count')).toHaveText('0 / 10');
    await expect(page.locator('.lm-label:enabled')).toHaveCount(5);
});
test.describe('touch', () => {
    test.use({ hasTouch:true, isMobile:true, reducedMotion:'reduce' });
    for (const [width,height] of [[390,844],[320,568],[844,390]]) {
        test('ten Hebrew labels fit '+width+' x '+height, async ({page}) => {
            await page.setViewportSize({width,height});
            await setup(page);
            for (let stage=0; stage<2;stage++) {
                await expect(page.locator('.lm-label:enabled')).toHaveCount(5);
                await snap(page, 'phone'+width+'-'+stage);
                await fit(page);
                for (let i=0;i<5;i++) {
                    const [label,spot]=answers(page,stage,i);
                    await label.tap();await spot.tap();
                }
                await snap(page, 'placed'+width+'-'+stage);
                await fit(page);
                if (!stage) await page.getByRole('button',{name:'Next map'}).tap();
            }
            await expect(page.locator('.lm-guide')).toContainText('10 / 10');
        });
    }
});
test('map unavailable has a working retry and a way back',async ({page})=>{
    await setup(page,true);
    await expect(page.getByRole('link',{name:'Back to lesson'})).toHaveAttribute('href','/lesson');
    await page.getByRole('button',{name:'Try again'}).click();
    await expect(page.locator('.lm-slot')).toHaveCount(5);
    expect(fs.statSync(path.join(base,'media/lesson-maps/jordan.webp')).size).toBeLessThan(300000);
});
