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
async function center(locator) {
    const {x,y,width,height} = await locator.boundingBox();
    return {x:x+width/2, y:y+height/2};
}
for (const touch of [false, true]) {
    test.describe(touch ? 'finger drag' : 'mouse drag', () => {
        test.use({hasTouch:touch, isMobile:touch, viewport:touch ? {width:390,height:844} : {width:1280,height:800}});
        test('accepts the pin, the numbered box and an overlapping label, then still allows clicks or taps', async ({page}) => {
            await setup(page);
            await expect(page.locator('.lm-label')).toHaveCount(5);
            const client = touch ? await page.context().newCDPSession(page) : null;
            const send = async (type, point) => {
                if (client) return client.send('Input.dispatchTouchEvent', {type, touchPoints:point ? [point] : []});
                if (point) await page.mouse.move(point.x, point.y);
                if (type === 'touchStart') await page.mouse.down();
                if (type === 'touchEnd') await page.mouse.up();
            };
            const ghost = page.locator('.lm-ghost');
            for (const i of [0,1,2]) {
                const [label, slot] = answers(page,0,i);
                const start = await center(label);
                const end = await center(i === 0 ? page.locator('.lm-pin').nth(i) : slot);
                await send('touchStart', start);
                const mid = {x:(start.x+end.x)/2, y:(start.y+end.y)/2};
                await send('touchMove', mid);
                await expect(ghost).toBeVisible({timeout:2000});
                if (i === 2) {
                    // Aim the visible tile across the right edge. Its center and the
                    // pointer are both outside the box, while much of the tile is in it.
                    const tile = await center(ghost);
                    const box = await slot.boundingBox();
                    end.x = box.x + box.width + 10 + mid.x - tile.x;
                    end.y += mid.y - tile.y;
                }
                await send('touchMove', end);
                await expect(slot).toHaveClass(/is-over/, {timeout:2000});
                await send('touchEnd');
                await expect(ghost).toHaveCount(0);
                await expect(slot).toBeDisabled({timeout:2000});
                await expect(slot).toHaveText(config.boards[0].places[i][0]);
                await expect(page.locator('.lm-count')).toHaveText((i+1)+' / 10');
            }
            // Moving away from the correct box before release must clear the
            // preview, without consuming an attempt or replacing a filled spot.
            const [label, slot] = answers(page,0,3);
            const filled = page.locator('.lm-slot').first();
            for (const end of [await center(page.locator('.lm-heading')), await center(filled)]) {
                await send('touchStart', await center(label));
                await send('touchMove', await center(slot));
                await expect(slot).toHaveClass(/is-over/, {timeout:2000});
                await send('touchMove', end);
                await expect(page.locator('.lm-slot.is-over')).toHaveCount(0, {timeout:2000});
                await send('touchEnd');
                await expect(ghost).toHaveCount(0);
                await expect(filled).toHaveText(config.boards[0].places[0][0]);
                await expect(page.locator('.lm-slot.is-miss')).toHaveCount(0);
                await expect(page.locator('.lm-count')).toHaveText('3 / 10');
            }
            // A generous drop area must still reject a different numbered box.
            const [wrongLabel] = answers(page,0,4);
            await send('touchStart', await center(wrongLabel));
            await send('touchMove', await center(slot));
            await expect(slot).toHaveClass(/is-over/, {timeout:2000});
            await send('touchEnd');
            await expect(slot).toHaveClass(/is-miss/, {timeout:2000});
            await expect(page.locator('.lm-count')).toHaveText('3 / 10');
            if (client) await client.detach();
            const activate = touch ? 'tap' : 'click';
            await label[activate]();
            await expect(label.locator('..')).toHaveAttribute('aria-pressed','true', {timeout:1500});
            await slot[activate]();
            await expect(slot).toBeDisabled({timeout:2000});
            await expect(page.locator('.lm-count')).toHaveText('4 / 10');
        });
    });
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
