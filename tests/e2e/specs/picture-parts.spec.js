const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const pluginRoot = path.resolve(__dirname, '../../..');
const origin = 'https://picture-parts.test';
const fixtures = {};
const launch = (mode, activity = 'tree') => `[data-ll-picture-parts-launch="${mode}"][data-ll-picture-parts-activity="${activity}"]`;
const regionById = id => `.ll-picture-parts__region[data-region-id="${id}"]`;

// Points on the artwork in the original image's pixel coordinates.
const treePoints = {
  leaves: [350, 220], branch: [965, 411], trunk: [746, 667], roots: [837, 905]
};

const bodyPoints = {
  body: [451, 70], face: [641, 442], mouth: [351, 539], hand: [1257, 235],
  foot: [618, 732], organs: [298, 270], skeleton: [209, 68], details: [1315, 505]
};

function renderFixture(scenario) {
  const renderer = 'tests/e2e/fixtures/picture-parts-games-shell.php';
  const options = { cwd: pluginRoot, encoding: 'utf8', timeout: 20000 };
  let output;
  try {
    output = execFileSync(process.env.PHP_BIN || 'php', [renderer, scenario], options);
  } catch (error) {
    if (error.code !== 'ENOENT') throw error;
    const bash = process.platform === 'win32'
      ? path.join(process.env.ProgramFiles || 'C:\\Program Files', 'Git/bin/bash.exe')
      : (process.env.BASH || 'bash');
    output = execFileSync(bash, ['tests/bin/php-local.sh', renderer, scenario], options);
  }
  return JSON.parse(output);
}

async function visitGames(page, scenario = 'english') {
  fixtures[scenario] ??= renderFixture(scenario);
  const { assets, config, html } = fixtures[scenario];
  const pictureParts = config.LLToolsPictureParts;
  const images = Object.values(pictureParts?.activities || {}).flatMap(activity => activity.views.map(view => new URL(view.imageUrl).pathname));
  const gamesPath = scenario === 'english' ? '/starter/games/' : '/bingol-merkez/games/';
  const files = new Set([
    '/css/wordset-pages.css', '/css/wordset-games.css', ...Object.values(assets), ...images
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
      body: `<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        ${links}<main class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="games">${html}</main>
        <script>Object.assign(window, ${localized});</script>${scripts}</html>`
    });
  });
  await page.goto(origin + gamesPath);
  return pictureParts;
}

async function mockNativePlayback(page) {
  await page.addInitScript(() => {
    window.playedNativeRecordings = [];
    window.Audio = class {
      getAttribute(name) { return this[name]; }
      pause() {}
      play() {
        window.playedNativeRecordings.push(this.src);
        return Promise.resolve();
      }
    };
  });
}

async function selectImagePoint(page, dialog, view, [x, y], touch = false) {
  await expect(dialog.locator('.ll-picture-parts__scene')).toHaveAttribute('data-image-state', 'ready');
  const bounds = await dialog.locator('.ll-picture-parts__image').boundingBox();
  const pageX = bounds.x + bounds.width * x / view.width;
  const pageY = bounds.y + bounds.height * y / view.height;
  if (touch) await page.touchscreen.tap(pageX, pageY);
  else await page.mouse.click(pageX, pageY);
}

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
  const { activities, i18n } = await visitGames(page);
  const scene = activities.tree;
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
  await expect(prompt).toHaveText(i18n.learnInstruction);
  await expect(dialog.locator('.ll-picture-parts__region')).toHaveCount(4);

  const leaves = dialog.getByRole('button', { name: 'Leaves', exact: true });
  await leaves.focus();
  await page.keyboard.press('Space');
  await expect(prompt).toHaveText('Leaves');
  await expect(leaves).toHaveAttribute('data-feedback', 'learn');
  const glow = dialog.locator('.ll-picture-parts__glow');
  await expect(glow).toBeVisible();
  await expect(glow.locator('g')).toHaveAttribute('filter', 'url(#ll-picture-parts-contour-glow)');
  await expect(glow.locator('filter feMorphology')).toHaveAttribute('operator', 'dilate');
  await expect(glow.locator('g path')).toHaveAttribute('d', await leaves.getAttribute('d'));
  await expect(progress).toHaveText('1 / 4');
  expect(await page.evaluate(() => window.spokenParts)).toEqual([{ text: 'Leaves', language: scene.speechLang }]);

  await page.keyboard.press('Space');
  await expect(progress).toHaveText('1 / 4');
  const trunk = dialog.getByRole('button', { name: 'Trunk', exact: true });
  await trunk.focus();
  await page.keyboard.press('Enter');
  await expect(prompt).toHaveText('Trunk');
  await expect(trunk).toHaveAttribute('data-feedback', 'learn');
  await expect(leaves).not.toHaveAttribute('data-feedback', 'learn');
  await expect(progress).toHaveText('2 / 4');

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(learn).toBeFocused();
});

test('staff can switch all body views in Learn and Practice advances to the matching image', async ({ page }) => {
  await mockNativePlayback(page);
  const { activities, i18n } = await visitGames(page, 'zazacaogren');
  const { title, views } = activities.body;
  const dialog = page.getByRole('dialog', { name: title });
  const prompt = dialog.locator('.ll-picture-parts__prompt');
  const image = dialog.locator('.ll-picture-parts__image');
  const progress = dialog.locator('.ll-picture-parts__progress');

  await page.locator(launch('learn', 'body')).click();
  const selectors = dialog.locator('.ll-picture-parts__view');
  await expect(selectors).toHaveCount(8);
  expect(views.map(view => view.id)).toEqual(Object.keys(bodyPoints));
  for (const view of views) {
    const control = dialog.getByRole('button', { name: view.title, exact: true });
    await control.click();
    await expect(control).toHaveAttribute('aria-pressed', 'true');
    await expect(image).toHaveAttribute('src', view.imageUrl);
    await selectImagePoint(page, dialog, view, bodyPoints[view.id]);
    await expect(prompt).toHaveText(view.regions[0].label);
  }
  await expect(progress).toHaveText('8 / 8');
  await page.keyboard.press('Escape');

  await page.locator(launch('practice', 'body')).click();
  await expect(selectors).toHaveCount(0);
  const firstWord = await prompt.innerText();
  const firstView = views.find(view => view.regions[0].label === firstWord);
  await expect(image).toHaveAttribute('src', firstView.imageUrl);
  await selectImagePoint(page, dialog, firstView, bodyPoints[firstView.id]);
  await expect(dialog.locator('.ll-picture-parts__status')).toHaveText(i18n.correct);
  await expect(prompt).not.toHaveText(firstWord);
  const secondWord = await prompt.innerText();
  const secondView = views.find(view => view.regions[0].label === secondWord);
  await expect(image).toHaveAttribute('src', secondView.imageUrl);
  await selectImagePoint(page, dialog, secondView, bodyPoints[secondView.id]);
  await expect(progress).toHaveText('2 / 8');
});

test('guests receive neither staff preview cards nor Picture Parts assets', async ({ page }) => {
  expect(await visitGames(page, 'guest')).toBeUndefined();
  await expect(page.locator('[data-ll-picture-parts-card]')).toHaveCount(0);
  await expect(page.locator('[data-ll-picture-parts-dialog]')).toHaveCount(0);
  await expect(page.locator('script[src*="picture-parts.js"], link[href*="picture-parts.css"]')).toHaveCount(0);
  expect(await page.evaluate(() => window.LLToolsPictureParts)).toBeUndefined();
});

test.describe('mobile tree practice', () => {
  test.use({ viewport: { width: 375, height: 667 }, isMobile: true, hasTouch: true });

  test('taps follow the scaled picture, misses stay on the prompt, and replay resets the round', async ({ page }) => {
    await mockNativePlayback(page);
    const { activities, i18n } = await visitGames(page, 'zazacaogren');
    const { title, views: [scene], speechLang } = activities.tree;
    expect(speechLang).toBeUndefined();
    expect(scene.regions.map(({id, label}) => [id, label])).toEqual([
      ['leaves', 'Pel'], ['branch', 'Şak'], ['trunk', 'Sate'], ['roots', 'Rıstım']
    ]);
    const dialog = page.getByRole('dialog', { name: title });
    const prompt = dialog.locator('.ll-picture-parts__prompt');
    const progress = dialog.locator('.ll-picture-parts__progress');
    await page.locator(launch('learn')).tap();
    for (const canopyPoint of [[350, 220], [1160, 46], [1450, 218], [1400, 400], [1030, 567]]) {
      await selectImagePoint(page, dialog, scene, canopyPoint, true);
      await expect(dialog.locator(regionById('leaves'))).toHaveAttribute('data-feedback', 'learn');
      await expect(prompt).toHaveText('Pel');
    }
    await expect(progress).toHaveText('1 / 4');
    await selectImagePoint(page, dialog, scene, treePoints.trunk, true);
    await expect(prompt).toHaveText('Sate');
    await expect(dialog.getByRole('button', { name: i18n.listen, exact: true })).toBeHidden();
    await dialog.getByRole('button', { name: i18n.close, exact: true }).tap();

    await page.locator(launch('practice')).tap();
    await expect(dialog.locator('.ll-picture-parts__scene')).toHaveAttribute('data-image-state', 'ready');
    await expect(dialog.getByRole('button', { name: 'Pel', exact: true })).toHaveCount(0);

    const image = dialog.locator('.ll-picture-parts__image');
    const overlay = dialog.locator('.ll-picture-parts__overlay');
    expect(await image.evaluate(img => [img.naturalWidth, img.naturalHeight])).toEqual([scene.width, scene.height]);
    const imageBounds = await image.boundingBox();
    const overlayBounds = await overlay.boundingBox();
    for (const edge of ['x', 'y', 'width', 'height']) {
      expect(overlayBounds[edge]).toBeCloseTo(imageBounds[edge], 0);
    }

    const status = dialog.locator('.ll-picture-parts__status');
    await expect(prompt).toHaveAttribute('lang', 'zza');
    const tapPart = id => selectImagePoint(page, dialog, scene, treePoints[id], true);

    const initial = await prompt.innerText();
    const wrong = scene.regions.find(region => region.label !== initial);
    await tapPart(wrong.id);
    await expect(status).toHaveText(i18n.retry);
    await expect(dialog.locator(regionById(wrong.id))).toHaveAttribute('data-feedback', 'incorrect');
    await expect(prompt).toHaveText(initial);
    await expect(progress).toHaveText('0 / 4');

    const seen = new Set();
    for (const [index] of scene.regions.entries()) {
      const word = await prompt.innerText();
      const target = scene.regions.find(region => region.label === word);
      expect(target, `Unknown practice prompt ${word}`).toBeDefined();
      expect(seen.has(word), `Practice repeated ${word}`).toBe(false);
      seen.add(word);
      if (target.audioUrl) {
        expect(await page.evaluate(() => window.playedNativeRecordings.at(-1))).toBe(target.audioUrl);
      }
      await tapPart(target.id);
      await expect(status).toHaveText(i18n.correct);
      await expect(dialog.locator(regionById(target.id))).toHaveAttribute('data-feedback', 'correct');
      await expect(progress).toHaveText(`${index + 1} / 4`);
      await expect(prompt).not.toHaveText(word);
    }

    await expect(status).toHaveText(i18n.complete);
    await dialog.getByRole('button', { name: i18n.replay }).tap();
    await expect(progress).toHaveText('0 / 4');
    await expect(prompt).not.toBeEmpty();
    await expect(dialog.getByRole('button', { name: i18n.replay })).toBeHidden();
  });
});
