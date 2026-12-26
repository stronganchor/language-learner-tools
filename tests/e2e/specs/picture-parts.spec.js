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
const bodyExamples = {
  body: 'head', face: 'eye', mouth: 'tongue', hand: 'index-finger',
  foot: 'heel', organs: 'brain', skeleton: 'skull', details: 'mole'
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
    '/css/wordset-pages.css', '/css/wordset-games.css', ...Object.values(assets), ...images,
    '/media/picture-parts-tree-thumbnail.webp'
  ]);
  if (pictureParts?.incorrectAudioUrl) files.add(new URL(pictureParts.incorrectAudioUrl).pathname);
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
      constructor(src) { this.src = src; }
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

async function expectScreenReaderText(locator) {
  const size = await locator.evaluate(node => node.getBoundingClientRect().toJSON());
  expect(size.width).toBeLessThanOrEqual(1);
  expect(size.height).toBeLessThanOrEqual(1);
}

async function holdFixtureImage(page, imageUrl) {
  let resume;
  const wait = new Promise(resolve => { resume = resolve; });
  await page.route(imageUrl, async route => {
    await wait;
    await route.fallback();
  }, {times: 1});
  return resume;
}

async function startPracticeWith(page, activity, ...openingRegions) {
  const ids = [...new Set(activity.views.flatMap(view => view.regions.filter(region => region.audioUrl).map(region => region.id)))];
  for (const id of openingRegions) expect(ids).toContain(id);
  const order = [...openingRegions, ...ids.filter(id => !openingRegions.includes(id))];
  // Generate the random choices that put the requested targets at the start of the shuffle.
  const randomValues = Array.from({length: ids.length - 1}, (_, offset) => {
    const index = ids.length - 1 - offset;
    const swap = ids.indexOf(order[index]);
    [ids[index], ids[swap]] = [ids[swap], ids[index]];
    return (swap + 0.5) / (index + 1);
  });
  await page.evaluate(values => {
    const random = Math.random;
    Math.random = () => values.shift() ?? random();
  }, randomValues);
  await page.locator(launch('practice', 'body')).click();
}

test('gallery uses a thumbnail and a stalled practice scene can be retried inside the dialog', async ({ page }) => {
  const requests = [];
  page.on('request', request => requests.push(request.url()));
  const { activities, i18n } = await visitGames(page);
  const scene = activities.tree.views[0];
  await expect(page.locator('.ll-wordset-game-card__thumbnail')).toHaveJSProperty('naturalWidth', 204);
  expect(requests).not.toContain(scene.imageUrl);
  await page.clock.install();
  const resumeImage = await holdFixtureImage(page, scene.imageUrl);
  try {
    await page.locator(launch('practice')).click();
    const dialog = page.getByRole('dialog', { name: activities.tree.title });
    const stage = dialog.locator('.ll-picture-parts__scene');
    await expect(stage).toHaveAttribute('aria-busy', 'true');
    await page.clock.fastForward(15000);
    await expect(dialog.locator('.ll-picture-parts__status')).toHaveText(i18n.imageError);
    await expect(stage).not.toHaveAttribute('aria-busy', 'true');
    const retry = dialog.getByRole('button', { name: i18n.retryImage });
    await retry.focus();
    await page.keyboard.press('Enter');
    resumeImage();
    await expect(stage).toHaveAttribute('data-image-state', 'ready');
    await expect(dialog.locator('.ll-picture-parts__prompt')).not.toBeEmpty();
    await expect(retry).toBeHidden();
    await expect(dialog.getByRole('button', { name: i18n.close })).toBeFocused();
  } finally {
    resumeImage();
  }
});

test('Games offers both modes and Learn highlights each selected part', async ({ page }) => {
  await page.addInitScript(() => {
    // CSS fullscreen must work on browsers that cannot enter the native Fullscreen API.
    Element.prototype.requestFullscreen = undefined;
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
  const viewport = page.viewportSize();
  const modalBounds = await dialog.boundingBox();
  expect(modalBounds.x).toBeCloseTo(0, 0);
  expect(modalBounds.y).toBeCloseTo(0, 0);
  expect(modalBounds.width).toBeCloseTo(viewport.width, 0);
  expect(modalBounds.height).toBeCloseTo(viewport.height, 0);
  const prompt = dialog.locator('.ll-picture-parts__prompt');
  const progress = dialog.locator('.ll-picture-parts__progress');
  await expect(prompt).toHaveText(i18n.learnInstruction);
  await expectScreenReaderText(prompt);
  await expectScreenReaderText(dialog.getByRole('heading', { name: scene.title }));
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
  await expect(progress).toHaveJSProperty('value', 1);
  expect(await page.evaluate(() => window.spokenParts)).toEqual([{ text: 'Leaves', language: scene.speechLang }]);

  await page.keyboard.press('Space');
  await expect(progress).toHaveJSProperty('value', 1);
  const trunk = dialog.getByRole('button', { name: 'Trunk', exact: true });
  await trunk.focus();
  await page.keyboard.press('Enter');
  await expect(prompt).toHaveText('Trunk');
  await expect(trunk).toHaveAttribute('data-feedback', 'learn');
  await expect(leaves).not.toHaveAttribute('data-feedback', 'learn');
  await expect(progress).toHaveJSProperty('value', 2);

  await dialog.getByRole('button', { name: i18n.close, exact: true }).click();
  await expect(dialog).toBeHidden();
  await expect(learn).toBeFocused();
});

test('staff can switch all body views in Learn and Practice advances to the matching image', async ({ page }) => {
  await mockNativePlayback(page);
  const { activities, i18n } = await visitGames(page, 'native-body');
  const { title, views } = activities.body;
  const dialog = page.getByRole('dialog', { name: title });
  const prompt = dialog.locator('.ll-picture-parts__prompt');
  const image = dialog.locator('.ll-picture-parts__image');
  const progress = dialog.locator('.ll-picture-parts__progress');

  await page.locator(launch('learn', 'body')).click();
  await expect(page.locator('.ll-picture-parts__shell:fullscreen')).toHaveCount(1);
  const selectors = dialog.locator('.ll-picture-parts__view');
  await expect(selectors).toHaveCount(8);
  expect(views.map(view => view.id)).toEqual(Object.keys(bodyPoints));
  for (const view of views) {
    const control = dialog.getByRole('button', { name: view.title, exact: true });
    await control.click();
    await expect(control).toHaveAttribute('aria-pressed', 'true');
    await expect(control.locator('img')).toBeVisible();
    await expect(image).toHaveAttribute('src', view.imageUrl);
    await selectImagePoint(page, dialog, view, bodyPoints[view.id]);
    await expect(prompt).toHaveText(view.regions.find(region => region.id === bodyExamples[view.id]).label);
  }
  await expect(progress).toHaveJSProperty('value', 8);
  await dialog.getByRole('button', { name: 'Full body', exact: true }).click();
  await selectImagePoint(page, dialog, views[0], [452, 164]);
  await expect(prompt).toHaveText('Mıl');
  await expectScreenReaderText(prompt);
  const fitted = await image.boundingBox();
  const zoom = dialog.getByRole('button', { name: i18n.zoom, exact: true });
  await zoom.click();
  await expect(zoom).toHaveAttribute('aria-pressed', 'true');
  expect((await image.boundingBox()).width).toBeCloseTo(2 * fitted.width, 0);
  await zoom.click();
  await expect(zoom).toHaveAttribute('aria-pressed', 'false');
  await dialog.getByRole('button', { name: i18n.close, exact: true }).click();
  await expect(page.locator('.ll-picture-parts__shell:fullscreen')).toHaveCount(0);

  await startPracticeWith(page, activities.body, 'head', 'eye');
  await expect(selectors).toHaveCount(0);
  const firstView = views.find(view => view.id === 'body');
  await expect(prompt).toHaveText('Sare');
  await expect(image).toHaveAttribute('src', firstView.imageUrl);
  await selectImagePoint(page, dialog, firstView, bodyPoints[firstView.id]);
  await expect(dialog.locator('.ll-picture-parts__status')).toHaveText(i18n.correct);
  await expect(prompt).toHaveText('Çim');
  const secondView = views.find(view => view.id === 'face');
  await expect(image).toHaveAttribute('src', secondView.imageUrl);
  await selectImagePoint(page, dialog, secondView, bodyPoints[secondView.id]);
  await expect(progress).toHaveJSProperty('value', 2);
});

test('a slow next Practice picture shows delayed motion and clears on load or close', async ({ page }) => {
  await page.emulateMedia({reducedMotion: 'no-preference'});
  await mockNativePlayback(page);
  await page.addInitScript(() => {
    window.pictureLoaderDelays = [];
    let loadingStarted;
    new MutationObserver(changes => {
      for (const {target, attributeName} of changes) {
        if (attributeName === 'aria-busy' && target.matches('.ll-picture-parts__scene[aria-busy="true"]')) {
          loadingStarted = performance.now();
        } else if (attributeName === 'hidden' && target.matches('.ll-picture-parts__loader:not([hidden])')) {
          window.pictureLoaderDelays.push(performance.now() - loadingStarted);
        }
      }
    }).observe(document, {subtree: true, attributes: true, attributeFilter: ['aria-busy', 'hidden']});
  });
  const { activities, i18n } = await visitGames(page, 'native-body');
  const body = activities.body.views.find(view => view.id === 'body');
  const hand = activities.body.views.find(view => view.id === 'hand');
  const face = activities.body.views.find(view => view.id === 'face');
  const resumeHand = await holdFixtureImage(page, hand.imageUrl);
  const resumeFace = await holdFixtureImage(page, face.imageUrl);
  const dialog = page.getByRole('dialog', { name: activities.body.title });
  const scene = dialog.locator('.ll-picture-parts__scene');
  const prompt = dialog.locator('.ll-picture-parts__prompt');
  const status = dialog.locator('.ll-picture-parts__status');
  const progress = dialog.locator('.ll-picture-parts__progress');
  // Scope to the mounted dialog even after its accessible role is hidden by closing.
  const mount = page.locator('[data-ll-picture-parts-dialog]');
  const loader = mount.locator('.ll-picture-parts__loader');
  const close = dialog.getByRole('button', { name: i18n.close, exact: true });

  try {
    await startPracticeWith(page, activities.body, 'head', 'index-finger', 'eye');
    await selectImagePoint(page, dialog, body, bodyPoints.body);
    await expect(prompt).toHaveText('Gıştê şaadêt');
    await expect(scene).toHaveAttribute('aria-busy', 'true');
    await expect(loader).toBeVisible();
    await expect(loader).toHaveAttribute('aria-hidden', 'true');
    await expect(loader).toBeEmpty();
    expect(await loader.evaluate(node => node.getAnimations().length)).toBeGreaterThan(0);
    const delays = await page.evaluate(() => window.pictureLoaderDelays);
    // Account for observer dispatch while still requiring the intended 160ms delay.
    expect(delays.at(-1)).toBeGreaterThanOrEqual(140);
    await expect(status).toHaveText(i18n.loadingImage);
    await expectScreenReaderText(status);
    await expectScreenReaderText(prompt);
    await expect(scene.locator('.ll-picture-parts__artwork')).toBeHidden();
    await expect(scene.locator(regionById('index-finger'))).toBeHidden();
    await expect(progress).toHaveJSProperty('value', 1);

    resumeHand();
    await expect(scene).toHaveAttribute('data-image-state', 'ready');
    await expect(scene).not.toHaveAttribute('aria-busy', 'true');
    await expect(loader).toBeHidden();
    await expect(status).toBeEmpty();
    await selectImagePoint(page, dialog, hand, [1264, 250]);
    await expect(progress).toHaveJSProperty('value', 2);

    await expect(prompt).toHaveText('Çim');
    await expect(loader).toBeVisible();
    await close.click();
    await expect(mount).toBeHidden();
    await expect(loader).toHaveAttribute('hidden', '');
    await expect(mount.locator('.ll-picture-parts__scene')).not.toHaveAttribute('aria-busy', 'true');

    resumeFace();
    await expect(mount.locator('.ll-picture-parts__image')).toHaveJSProperty('naturalWidth', face.width);
    await expect(mount.locator('.ll-picture-parts__scene')).not.toHaveAttribute('data-image-state', 'ready');
    await expect(mount.locator('.ll-picture-parts__status')).toBeEmpty();
  } finally {
    resumeHand();
    resumeFace();
  }
});

test('bone practice accepts different visible bones and a skeleton miss stays quiet', async ({ page }) => {
  await mockNativePlayback(page);
  const { activities, i18n } = await visitGames(page, 'native-body');
  const dialog = page.getByRole('dialog', { name: activities.body.title });
  const prompt = dialog.locator('.ll-picture-parts__prompt');
  const progress = dialog.locator('.ll-picture-parts__progress');
  const skeletonView = activities.body.views.find(view => view.id === 'skeleton');

  await startPracticeWith(page, activities.body, 'skeleton');
  await expect(prompt).toHaveText('Iskelet');
  const plays = await page.evaluate(() => window.playedNativeRecordings.length);
  await selectImagePoint(page, dialog, skeletonView, [1320, 875]);
  await expect(dialog.locator('.ll-picture-parts__glow')).toHaveCount(0);
  await expect(dialog.locator('.ll-picture-parts__status')).toBeEmpty();
  await expect(progress).toHaveJSProperty('value', 0);
  expect(await page.evaluate(() => window.playedNativeRecordings.length)).toBe(plays);
  await dialog.getByRole('button', { name: i18n.close, exact: true }).click();

  for (const point of [[137, 551], [248, 760], [687, 610]]) {
    await startPracticeWith(page, activities.body, 'bone');
    await expect(prompt).toHaveText('Este');
    await selectImagePoint(page, dialog, skeletonView, point);
    await expect(dialog.locator('.ll-picture-parts__status')).toHaveText(i18n.correct);
    await expect(progress).toHaveJSProperty('value', 1);
    await dialog.getByRole('button', { name: i18n.close, exact: true }).click();
  }
});

test('underarm and chest prompts both accept a point in their shared boundary', async ({ page }) => {
  await mockNativePlayback(page);
  const { activities, i18n } = await visitGames(page, 'native-body');
  const dialog = page.getByRole('dialog', { name: activities.body.title });
  const body = activities.body.views.find(view => view.id === 'body');
  const prompt = dialog.locator('.ll-picture-parts__prompt');
  const status = dialog.locator('.ll-picture-parts__status');

  await startPracticeWith(page, activities.body, 'underarm');
  await expect(prompt).toHaveText('Bin çêng');
  const overlap = await dialog.locator('.ll-picture-parts__overlay').evaluate(overlay => {
    const underarm = overlay.querySelector('[data-region-id="underarm"]');
    const chest = overlay.querySelector('[data-region-id="chest"]');
    for (let y = 257; y <= 291; y += 2) {
      for (let x = 345; x <= 371; x += 2) {
        const point = new DOMPoint(x, y);
        if (underarm.isPointInFill(point) && chest.isPointInFill(point)) return [x, y];
      }
    }
    return null;
  });
  expect(overlap, 'Visible left underarm and chest have a shared boundary').not.toBeNull();
  await selectImagePoint(page, dialog, body, overlap);
  await expect(status).toHaveText(i18n.correct);
  await dialog.getByRole('button', { name: i18n.close, exact: true }).click();

  await startPracticeWith(page, activities.body, 'chest');
  await expect(prompt).toHaveText('Sine');
  await selectImagePoint(page, dialog, body, overlap);
  await expect(status).toHaveText(i18n.correct);
});

test('retired pilot stays unavailable to staff on the original host', async ({ page }) => {
  expect(await visitGames(page, 'zazacaogren')).toBeUndefined();
  await expect(page.locator('[data-ll-picture-parts-card]')).toHaveCount(0);
  await expect(page.locator('script[src*="picture-parts.js"], link[href*="picture-parts.css"]')).toHaveCount(0);
});

test('guests receive neither staff preview cards nor Picture Parts assets', async ({ page }) => {
  expect(await visitGames(page, 'guest')).toBeUndefined();
  await expect(page.locator('[data-ll-picture-parts-card]')).toHaveCount(0);
  await expect(page.locator('[data-ll-picture-parts-dialog]')).toHaveCount(0);
  await expect(page.locator('script[src*="picture-parts.js"], link[href*="picture-parts.css"]')).toHaveCount(0);
  expect(await page.evaluate(() => window.LLToolsPictureParts)).toBeUndefined();
});

test.describe('mobile Picture Parts', () => {
  test.use({ viewport: { width: 375, height: 667 }, isMobile: true, hasTouch: true });

  test('the index-finger prompt accepts taps on both pictured hands', async ({ page }) => {
    await mockNativePlayback(page);
    const { activities, i18n } = await visitGames(page, 'native-body');
    const hand = activities.body.views.find(view => view.id === 'hand');
    const dialog = page.getByRole('dialog', { name: activities.body.title });
    const prompt = dialog.locator('.ll-picture-parts__prompt');
    const status = dialog.locator('.ll-picture-parts__status');
    const progress = dialog.locator('.ll-picture-parts__progress');
    const close = dialog.getByRole('button', { name: i18n.close, exact: true });

    // Palm-side index, back-of-hand index, and the nail that overlaps that index.
    for (const [index, point] of [[267, 200], [1264, 250], [1279, 110]].entries()) {
      await startPracticeWith(page, activities.body, 'index-finger');
      await expect(prompt).toHaveText('Gıştê şaadêt');
      if (index === 0) {
        await selectImagePoint(page, dialog, hand, [404, 240], true);
        await expect(status).toHaveText(i18n.retry);
        await expect(dialog.locator(regionById('finger'))).toHaveAttribute('data-feedback', 'incorrect');
        await expect(progress).toHaveJSProperty('value', 0);
      }
      await selectImagePoint(page, dialog, hand, point, true);
      await expect(status).toHaveText(i18n.correct);
      await expect(dialog.locator(regionById('index-finger'))).toHaveAttribute('data-feedback', 'correct');
      await expect(progress).toHaveJSProperty('value', 1);
      await close.tap();
      await expect(dialog).toBeHidden();
    }
  });

  test('taps follow the scaled picture, misses stay on the prompt, and replay resets the round', async ({ page }) => {
    await mockNativePlayback(page);
    const { activities, i18n, incorrectAudioUrl } = await visitGames(page, 'native-tree');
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
    await expect(progress).toHaveJSProperty('value', 1);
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
    const playable = scene.regions.filter(region => region.audioUrl);
    const wrong = playable.find(region => region.label !== initial);
    await tapPart(wrong.id);
    await expect(status).toHaveText(i18n.retry);
    await expectScreenReaderText(status);
    await expect(dialog.locator(regionById(wrong.id))).toHaveAttribute('data-feedback', 'incorrect');
    await expect(prompt).toHaveText(initial);
    await expect(progress).toHaveJSProperty('value', 0);
    await expect(progress).toHaveJSProperty('max', 3);
    const playedAfterMiss = await page.evaluate(() => window.playedNativeRecordings);
    expect(playedAfterMiss.at(-1)).toBe(incorrectAudioUrl);
    expect(playedAfterMiss.at(-2)).toBe(playable.find(region => region.label === initial).audioUrl);

    const seen = new Set();
    for (const [index] of playable.entries()) {
      const word = await prompt.innerText();
      const target = playable.find(region => region.label === word);
      expect(target, `Unknown practice prompt ${word}`).toBeDefined();
      expect(seen.has(word), `Practice repeated ${word}`).toBe(false);
      seen.add(word);
      if (index > 0) {
        expect(await page.evaluate(() => window.playedNativeRecordings.at(-1))).toBe(target.audioUrl);
      }
      await tapPart(target.id);
      await expect(status).toHaveText(i18n.correct);
      await expect(dialog.locator(regionById(target.id))).toHaveAttribute('data-feedback', 'correct');
      await expect(progress).toHaveJSProperty('value', index + 1);
      await expect(prompt).not.toHaveText(word);
    }

    await expect(status).toHaveText(i18n.complete);
    await dialog.getByRole('button', { name: i18n.replay }).tap();
    await expect(progress).toHaveJSProperty('value', 0);
    await expect(prompt).not.toBeEmpty();
    await expect(dialog.getByRole('button', { name: i18n.replay })).toBeHidden();
  });
});
