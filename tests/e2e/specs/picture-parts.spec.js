const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const pluginRoot = path.resolve(__dirname, '../../..');
const origin = 'https://picture-parts.test';
const fixtures = {};
const launch = mode => `[data-ll-picture-parts-launch="${mode}"]`;
const regionById = id => `.ll-picture-parts__region[data-region-id="${id}"]`;

// Points on the artwork in the original image's pixel coordinates.
const treePoints = {
  leaves: [350, 220], branch: [965, 411], bark: [746, 667], roots: [837, 905]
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
  const scene = config.LLToolsPictureParts;
  const gamesPath = scenario === 'zazacaogren' ? '/bingol-merkez/games/' : '/starter/games/';
  const files = new Set([
    '/css/wordset-pages.css', '/css/wordset-games.css', ...Object.values(assets),
    new URL(scene.imageUrl).pathname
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
  return scene;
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
  await expect(dialog.locator('.ll-picture-parts__region')).toHaveCount(4);

  const leaves = dialog.getByRole('button', { name: 'Leaves', exact: true });
  await leaves.focus();
  await page.keyboard.press('Space');
  await expect(prompt).toHaveText('Leaves');
  await expect(leaves).toHaveAttribute('data-feedback', 'learn');
  await expect(leaves).not.toHaveCSS('fill', 'rgba(0, 0, 0, 0)');
  await expect(progress).toHaveText('1 / 4');
  expect(await page.evaluate(() => window.spokenParts)).toEqual([{ text: 'Leaves', language: scene.speechLang }]);

  await page.keyboard.press('Space');
  await expect(progress).toHaveText('1 / 4');
  const bark = dialog.getByRole('button', { name: 'Bark', exact: true });
  await bark.focus();
  await page.keyboard.press('Enter');
  await expect(prompt).toHaveText('Bark');
  await expect(bark).toHaveAttribute('data-feedback', 'learn');
  await expect(leaves).not.toHaveAttribute('data-feedback', 'learn');
  await expect(progress).toHaveText('2 / 4');

  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(learn).toBeFocused();
});

test.describe('mobile tree practice', () => {
  test.use({ viewport: { width: 375, height: 667 }, isMobile: true, hasTouch: true });

  test('taps follow the scaled picture, misses stay on the prompt, and replay resets the round', async ({ page }) => {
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
    const scene = await visitGames(page, 'zazacaogren');
    expect(scene.speechLang).toBeUndefined();
    expect(scene.regions.map(({id, label}) => [id, label])).toEqual([
      ['leaves', 'Pel'], ['branch', 'Şak'], ['bark', 'Twale'], ['roots', 'Rıstım']
    ]);
    await page.locator(launch('practice')).tap();
    const dialog = page.getByRole('dialog', { name: scene.title });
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

    const prompt = dialog.locator('.ll-picture-parts__prompt');
    const status = dialog.locator('.ll-picture-parts__status');
    const progress = dialog.locator('.ll-picture-parts__progress');
    await expect(prompt).toHaveAttribute('lang', 'zza');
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
    await expect(progress).toHaveText('0 / 4');

    const seen = new Set();
    for (const [index] of scene.regions.entries()) {
      const word = await prompt.innerText();
      const target = scene.regions.find(region => region.label === word);
      expect(target, `Unknown practice prompt ${word}`).toBeDefined();
      expect(seen.has(word), `Practice repeated ${word}`).toBe(false);
      seen.add(word);
      expect(await page.evaluate(() => window.playedNativeRecordings.at(-1))).toBe(target.audioUrl);
      await tapPart(target.id);
      await expect(status).toHaveText(scene.i18n.correct);
      await expect(dialog.locator(regionById(target.id))).toHaveAttribute('data-feedback', 'correct');
      await expect(progress).toHaveText(`${index + 1} / 4`);
      await expect(prompt).not.toHaveText(word);
    }

    await expect(status).toHaveText(scene.i18n.complete);
    await dialog.getByRole('button', { name: scene.i18n.replay }).tap();
    await expect(progress).toHaveText('0 / 4');
    await expect(prompt).not.toBeEmpty();
    await expect(dialog.getByRole('button', { name: scene.i18n.replay })).toBeHidden();
  });
});
