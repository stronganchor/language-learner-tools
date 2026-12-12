const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const pluginRoot = path.resolve(__dirname, '../../..');
const origin = 'https://picture-parts.test';
const gamesPath = '/wordsets/starter/games/';
const launch = mode => `[data-ll-picture-parts-launch="${mode}"]`;
const regionById = id => `.ll-picture-parts__region[data-region-id="${id}"]`;

// Points on the artwork in the original image's pixel coordinates.
const treePoints = {
  leaves: [282, 212], apple: [1124, 205], branch: [1003, 436],
  trunk: [736, 620], roots: [836, 885]
};

let fixture;
test.beforeAll(() => {
  const renderer = 'tests/e2e/fixtures/picture-parts-games-shell.php';
  const options = { cwd: pluginRoot, encoding: 'utf8', timeout: 20000 };
  let output;
  try {
    output = execFileSync(process.env.PHP_BIN || 'php', [renderer], options);
  } catch (error) {
    if (error.code !== 'ENOENT') throw error;
    const bash = process.platform === 'win32'
      ? path.join(process.env.ProgramFiles || 'C:\\Program Files', 'Git/bin/bash.exe')
      : (process.env.BASH || 'bash');
    output = execFileSync(bash, ['tests/bin/php-local.sh', renderer], options);
  }
  fixture = JSON.parse(output);
});

async function visitGames(page) {
  const { assets, config, html } = fixture;
  const scene = config.LLToolsPictureParts;
  const files = new Set([
    '/css/wordset-pages.css', '/css/wordset-games.css', ...Object.values(assets),
    new URL(scene.imageUrl).pathname, '/media/picture-parts-tree-thumbnail.webp'
  ]);
  await page.route(`${origin}/**`, route => {
    const { pathname } = new URL(route.request().url());
    if (files.has(pathname)) return route.fulfill({ path: path.join(pluginRoot, pathname) });
    if (pathname !== gamesPath) return route.abort();

    const links = [...files].filter(file => file.endsWith('.css')).map(file => `<link rel="stylesheet" href="${file}">`).join('');
    const scripts = [...files].filter(file => file.endsWith('.js')).map(file => `<script src="${file}"></script>`).join('');
    const localized = JSON.stringify(config).replace(/</g, '\\u003c');
    return route.fulfill({
      contentType: 'text/html; charset=utf-8',
      body: `<!doctype html><html lang="en"><meta name="viewport" content="width=device-width, initial-scale=1">
        ${links}<main class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="games">${html}</main>
        <script>Object.assign(window, ${localized});</script>${scripts}</html>`
    });
  });
  await page.goto(origin + gamesPath);
  return scene;
}

test('gallery uses a thumbnail and a stalled practice scene can be retried inside the dialog', async ({ page }) => {
  const requests = [];
  page.on('request', request => requests.push(request.url()));
  const scene = await visitGames(page);
  await expect(page.locator('.ll-wordset-game-card__thumbnail')).toHaveJSProperty('naturalWidth', 204);
  expect(requests).not.toContain(scene.imageUrl);
  await page.clock.install();
  let heldRequest;
  await page.route(scene.imageUrl, route => { heldRequest = route; }, { times: 1 });
  await page.locator(launch('practice')).click();
  const dialog = page.getByRole('dialog', { name: scene.title });
  const status = dialog.locator('.ll-picture-parts__status');
  const stage = dialog.locator('.ll-picture-parts__scene');
  await expect(stage).toHaveAttribute('aria-busy', 'true');
  await page.clock.fastForward(400);
  await expect(status).toHaveText(scene.i18n.loading);
  await expect(dialog.locator('.ll-picture-parts__prompt')).toBeEmpty();
  await page.clock.fastForward(15000);
  await expect(status).toHaveText(scene.i18n.imageError);
  await expect(stage).not.toHaveAttribute('aria-busy', 'true');
  const retry = dialog.getByRole('button', { name: scene.i18n.retryImage });
  await retry.focus();
  await page.keyboard.press('Enter');
  await heldRequest.abort().catch(() => {});
  await expect(stage).toHaveAttribute('data-image-state', 'ready');
  await expect(dialog.locator('.ll-picture-parts__prompt')).not.toBeEmpty();
  await expect(retry).toBeHidden();
  await expect(dialog.getByRole('button', { name: scene.i18n.close })).toBeFocused();
});

test('Games offers both modes and Learn highlights each selected part', async ({ page }) => {
  await page.addInitScript(() => {
    window.spokenParts = [];
    Object.defineProperty(window, 'speechSynthesis', {
      value: {
        speak(utterance) { window.spokenParts.push({ text: utterance.text, language: utterance.lang }); },
        cancel() {}
      }
    });
  });
  const scene = await visitGames(page);
  const card = page.locator('[data-game-slug="picture-parts"]');
  const learn = card.locator(launch('learn'));
  await expect(card.getByRole('heading', { name: scene.title })).toBeVisible();
  await expect(card.locator(launch('practice'))).toBeEnabled();
  await expect(card.getByRole('button')).toHaveCount(2);

  await learn.focus();
  await page.keyboard.press('Enter');
  const dialog = page.getByRole('dialog', { name: scene.title });
  await expect(dialog.locator('.ll-picture-parts__scene')).toHaveAttribute('data-image-state', 'ready');
  const prompt = dialog.locator('.ll-picture-parts__prompt');
  const progress = dialog.locator('.ll-picture-parts__progress');
  await expect(prompt).toHaveText(scene.i18n.learnInstruction);

  const leaves = dialog.getByRole('button', { name: 'Leaves', exact: true });
  await leaves.focus();
  await page.keyboard.press('Space');
  await expect(prompt).toHaveText('Leaves');
  await expect(leaves).toHaveAttribute('data-feedback', 'learn');
  await expect(leaves).not.toHaveCSS('fill', 'rgba(0, 0, 0, 0)');
  await expect(progress).toHaveText('1 / 5');
  expect(await page.evaluate(() => window.spokenParts)).toEqual([{ text: 'Leaves', language: scene.speechLang }]);

  await page.keyboard.press('Space');
  await expect(progress).toHaveText('1 / 5');
  const apple = dialog.getByRole('button', { name: 'Apple', exact: true });
  await apple.focus();
  await page.keyboard.press('Enter');
  await expect(prompt).toHaveText('Apple');
  await expect(apple).toHaveAttribute('data-feedback', 'learn');
  await expect(leaves).not.toHaveAttribute('data-feedback', 'learn');
  await expect(progress).toHaveText('2 / 5');

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(learn).toBeFocused();
});

test.describe('mobile tree practice', () => {
  test.use({ viewport: { width: 375, height: 667 }, isMobile: true, hasTouch: true });

  test('taps follow the scaled picture, misses stay on the prompt, and replay resets the round', async ({ page }) => {
    const scene = await visitGames(page);
    await page.locator(launch('practice')).tap();
    const dialog = page.getByRole('dialog', { name: scene.title });
    await expect(dialog.locator('.ll-picture-parts__scene')).toHaveAttribute('data-image-state', 'ready');
    await expect(dialog.getByRole('button', { name: 'Apple', exact: true })).toHaveCount(0);

    const image = dialog.locator('.ll-picture-parts__image');
    const overlay = dialog.locator('.ll-picture-parts__overlay');
    expect(await image.evaluate(img => [img.naturalWidth, img.naturalHeight])).toEqual([scene.width, scene.height]);
    const imageBounds = await image.boundingBox();
    const overlayBounds = await overlay.boundingBox();
    for (const edge of ['x', 'y', 'width', 'height']) {
      expect(overlayBounds[edge]).toBeCloseTo(imageBounds[edge], 0);
    }

    const prompt = dialog.locator('.ll-picture-parts__prompt');
    const status = dialog.locator('.ll-picture-parts__status');
    const progress = dialog.locator('.ll-picture-parts__progress');
    const tapPart = async id => {
      const [x, y] = treePoints[id];
      const bounds = await image.boundingBox();
      await page.touchscreen.tap(bounds.x + bounds.width * x / scene.width, bounds.y + bounds.height * y / scene.height);
    };

    const initial = await prompt.innerText();
    const wrong = scene.regions.find(region => region.label !== initial);
    await tapPart(wrong.id);
    await expect(status).toHaveText(scene.i18n.retry);
    await expect(dialog.locator(regionById(wrong.id))).toHaveAttribute('data-feedback', 'incorrect');
    await expect(prompt).toHaveText(initial);
    await expect(progress).toHaveText('0 / 5');

    const seen = new Set();
    for (const [index] of scene.regions.entries()) {
      const word = await prompt.innerText();
      const target = scene.regions.find(region => region.label === word);
      expect(target, `Unknown practice prompt ${word}`).toBeDefined();
      expect(seen.has(word), `Practice repeated ${word}`).toBe(false);
      seen.add(word);
      await tapPart(target.id);
      await expect(status).toHaveText(scene.i18n.correct);
      await expect(dialog.locator(regionById(target.id))).toHaveAttribute('data-feedback', 'correct');
      await expect(progress).toHaveText(`${index + 1} / 5`);
      await expect(prompt).not.toHaveText(word);
    }

    await expect(status).toHaveText(scene.i18n.complete);
    await dialog.getByRole('button', { name: scene.i18n.replay }).tap();
    await expect(progress).toHaveText('0 / 5');
    await expect(prompt).not.toBeEmpty();
    await expect(dialog.getByRole('button', { name: scene.i18n.replay })).toBeHidden();
  });
});
