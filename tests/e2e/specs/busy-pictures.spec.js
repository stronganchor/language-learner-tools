const { test, expect, devices } = require('@playwright/test');
const path = require('node:path');

const origin = 'https://busy-pictures.test';
const root = path.resolve(__dirname, '../../..');
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jQ1sAAAAASUVORK5CYII=', 'base64');

const words = [
  { id: 1, title: 'Pısing', label: 'Cat', box: [10, 12, 27, 24] },
  { id: 2, title: 'Munga', label: 'Cow', box: [60, 35, 27, 35] },
  { id: 3, title: 'Nun', label: 'Bread', box: [15, 20, 40, 40] },
];
const config = {
  rotationKey: '77.profile-a',
  scenes: [
    { id: 'yard', title: 'Farmyard', imageUrl: origin + '/yard.png', width: 600, height: 400, targets: words.slice(0, 2), learnedCount: 1,
      exit: { box: [40, 22, 14, 16], label: 'Take the lane', nextId: 'market' } },
    { id: 'kitchen', title: 'Kitchen', imageUrl: origin + '/kitchen.png', width: 600, height: 400, targets: [words[2]], learnedCount: 2,
      exit: { box: [63, 17, 24, 42], label: 'Go through the door', nextId: 'yard' } },
    { id: 'market', title: 'Market', imageUrl: origin + '/market.png', width: 600, height: 400, targets: [words[2]], learnedCount: 0,
      exit: { box: [65, 20, 20, 24], label: 'Leave the stall', nextId: 'kitchen' } },
  ],
  text: {
    title: 'Busy Pictures', close: 'Close', next: 'Next scene', listen: 'Tap something to hear its word.',
    say: 'Say a word', stop: 'Done speaking', downloadWithoutSize: 'Enable speaking', recording: 'Microphone recording…',
    recognizing: 'Listening for a match…', microphoneUnavailable: 'Microphone unavailable', micDenied: 'Microphone access was denied.',
    modelUnavailable: 'Speech recognition is unavailable. Tap to hear words.', audioFailed: 'Tap to hear the word again.',
    loading: 'Loading…', imageFailed: 'This picture could not load.', tryAgain: 'Try again',
  },
};

async function load(page, options = {}) {
  await page.route(origin + '/**', async route => {
    if (route.request().resourceType() === 'image') {
      await route.fulfill({ contentType: 'image/png', body: options.scenePicture ? Buffer.from(options.scenePicture, 'base64') : png });
    } else {
      await route.fulfill({
        contentType: 'text/html',
        body: '<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><main class="ll-wordset-games-page"><button data-ll-busy-pictures-open>Play Busy Pictures</button></main></body></html>',
      });
    }
  });
  await page.goto(origin);
  await page.evaluate(({ config, options }) => {
    window.llToolsBusyPictures = { ...config, ...options.config };
    window.__busyLog = { audio: [], presentation: [] };
    if (options.native) {
      let fullscreen;
      Object.defineProperty(document, 'fullscreenElement', { get: () => fullscreen });
      HTMLElement.prototype.requestFullscreen = async function () {
        fullscreen = this;
        window.__busyLog.presentation.push(['request', this.className]);
        document.dispatchEvent(new Event('fullscreenchange'));
      };
      document.exitFullscreen = async function () {
        fullscreen = null;
        window.__busyLog.presentation.push(['exit']);
        document.dispatchEvent(new Event('fullscreenchange'));
      };
      Object.defineProperty(screen, 'orientation', { value: {
        async lock(mode) { window.__busyLog.presentation.push(['lock', mode]); },
        unlock() { window.__busyLog.presentation.push(['unlock']); },
      } });
    } else if (!options.realFullscreen) {
      HTMLElement.prototype.requestFullscreen = undefined;
    }
    window.LLToolsBusyPicturesAudio = {
      create({ onStatus, onTarget, onMicState, getTargets }) {
        const log = (kind, id) => window.__busyLog.audio.push([kind, id ?? null]);
        let current;
        return {
          open() {
            log('open');
            if (options.download) {
              onMicState({ state: 'download', label: 'Download 56 MB' });
            }
          },
          close() { log('close'); },
          sceneChanged() { log('scene', getTargets().map(target => target.id)); },
          cancel() { log('cancel'); },
          activity() { log('activity'); },
          resume() { log('resume'); },
          selectTarget(target) {
            log('tap', target.id);
            onTarget(target.id, 'tap');
            onStatus(target.title);
          },
          startHold(target) {
            log('hold', target.id);
            if (!options.allowHold) return false;
            current = target;
            onMicState({ state: 'recording', label: 'Done speaking' });
            return true;
          },
          stopHold() {
            log('release', current.id);
            onMicState({ state: 'ready' });
            onTarget(current.id, 'match');
          },
          speak(target) { log('speak', target?.id); },
        };
      },
    };
  }, { config, options });
  await page.addStyleTag({ path: path.join(root, 'css/busy-pictures.css') });
  await page.addScriptTag({ path: path.join(root, 'js/busy-pictures.js') });
}

const launch = page => page.getByRole('button', { name: 'Play Busy Pictures' }).click();
const frame = page => page.locator('.ll-busy-frame');
const close = page => page.getByRole('button', { name: 'Close', exact: true }).click();
const log = page => page.evaluate(() => window.__busyLog.audio);

test('native Chromium fullscreen paints the foreground artwork', async ({ page, browserName }) => {
  test.skip(browserName !== 'chromium', 'Native fullscreen compositor exercised in desktop Chromium.');
  await load(page, {
    realFullscreen: true,
    scenePicture: 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGO4U2wBAAO2AYgHZrluAAAAAElFTkSuQmCC',
  });
  await launch(page);
  await expect.poll(() => page.evaluate(() => document.fullscreenElement?.className)).toBe('ll-busy-shell');
  await expect(page.getByRole('button', { name: 'Bread' })).toBeVisible();
  const screenshot = await page.screenshot();
  const center = await page.evaluate(async base64 => {
    const picture = new Image();
    picture.src = 'data:image/png;base64,' + base64;
    await picture.decode();
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(picture, Math.floor(picture.width / 2), Math.floor(picture.height / 2), 1, 1, 0, 0, 1, 1);
    return Array.from(ctx.getImageData(0, 0, 1, 1).data);
  }, screenshot.toString('base64'));
  expect(center).toEqual([220, 115, 56, 255]);
});

test('fills the desktop viewport with clean art and follows the authored scene exits', async ({ page }) => {
  await page.setViewportSize({ width: 1119, height: 630 });
  await load(page);
  await launch(page);
  const dialog = page.getByRole('dialog', { name: 'Busy Pictures' });
  await expect(dialog).toBeVisible();
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'kitchen');
  const rect = await frame(page).boundingBox();
  expect(rect).toEqual({ x: 0, y: 0, width: 1119, height: 630 });
  await expect(dialog.locator('select')).toHaveCount(0);
  const bread = dialog.getByRole('button', { name: 'Bread' });
  await expect(bread).toBeVisible();
  expect(await bread.evaluate(button => getComputedStyle(button, '::after').content)).toBe('none');
  await bread.focus();
  await page.keyboard.press('Enter');
  await expect(dialog.getByRole('status')).toHaveText('Nun');
  expect(await log(page)).toContainEqual(['tap', 3]);
  await dialog.getByRole('button', { name: 'Go through the door' }).click();
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'yard');
  await dialog.getByRole('button', { name: 'Take the lane' }).click();
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'market');
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();
});

test('keeps launch rotation across reopen, reload, and separate profiles', async ({ page }) => {
  await load(page);
  for (const firstScene of ['kitchen', 'yard']) {
    await launch(page);
    await expect(frame(page)).toHaveAttribute('data-scene-id', firstScene);
    await close(page);
  }
  await load(page);
  await launch(page);
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'market');
  await close(page);
  await launch(page);
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'kitchen');
  await close(page);
  await load(page, { config: { rotationKey: '77.profile-b' } });
  await launch(page);
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'kitchen');
});

test('holding a word consumes the tap, ends on release and shows match confetti', async ({ page }) => {
  await load(page, { allowHold: true });
  await launch(page);
  const bread = page.getByRole('button', { name: 'Bread' });
  const rect = await bread.boundingBox();
  await page.mouse.move(rect.x + rect.width / 2, rect.y + rect.height / 2);
  await page.mouse.down();
  await expect(page.locator('.ll-busy-indicator')).toBeVisible();
  await expect(page.locator('.ll-busy-indicator')).toHaveText(config.text.recording);
  await page.mouse.up();
  await expect(page.locator('.ll-busy-indicator')).toBeHidden();
  await expect(bread).toHaveAttribute('data-feedback', 'match');
  await expect(bread.locator('.ll-busy-confetti i')).toHaveCount(12);
  expect(await log(page)).toContainEqual(['hold', 3]);
  expect(await log(page)).toContainEqual(['release', 3]);
  expect(await log(page)).not.toContainEqual(['tap', 3]);
});

test('reduced motion keeps the match highlight, and visibility restores the idle activity', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await load(page, { allowHold: true });
  await launch(page);
  const bread = page.getByRole('button', { name: 'Bread' });
  const rect = await bread.boundingBox();
  await page.mouse.move(rect.x + rect.width / 2, rect.y + rect.height / 2);
  await page.mouse.down();
  await expect(page.locator('.ll-busy-indicator')).toBeVisible();
  await page.mouse.up();
  await expect(bread).toHaveAttribute('data-feedback', 'match');
  await expect(bread.locator('.ll-busy-confetti')).toHaveCount(0);

  await page.evaluate(() => {
    let hidden = true;
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden });
    document.dispatchEvent(new Event('visibilitychange'));
    hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
  });
  expect((await log(page)).slice(-2)).toEqual([['cancel', null], ['resume', null]]);
});

test('a hold without mic permission falls through to a tap and model downloads require explicit consent', async ({ page }) => {
  await load(page, { download: true });
  await launch(page);
  const bread = page.getByRole('button', { name: 'Bread' });
  const rect = await bread.boundingBox();
  await page.mouse.move(rect.x + rect.width / 2, rect.y + rect.height / 2);
  await page.mouse.down();
  await expect.poll(() => log(page)).toContainEqual(['hold', 3]);
  await page.mouse.up();
  await expect.poll(() => log(page)).toContainEqual(['tap', 3]);
  expect(await log(page)).not.toContainEqual(['release', 3]);
  await page.getByRole('button', { name: 'Enable speaking' }).click();
  expect(await log(page)).not.toContainEqual(['speak', 3]);
  await page.getByRole('button', { name: 'Download 56 MB' }).click();
  expect(await log(page)).toContainEqual(['speak', 3]);
});

async function phonePage(browser, browserName) {
  const profile = devices[browserName === 'webkit' ? 'iPhone 13' : 'Pixel 7'];
  return browser.newPage({ ...profile, viewport: { width: 390, height: 844 } });
}

test('phone portrait fallback rotates the picture and keeps tap targets registered to the art', async ({ browser, browserName }) => {
  const page = await phonePage(browser, browserName);
  try {
    await load(page);
    await launch(page);
    const art = page.locator('.ll-busy-frame');
    await expect.poll(() => art.evaluate(node => [node.clientWidth, node.clientHeight])).toEqual([844, 390]);
    const box = await art.boundingBox();
    expect(Math.round(box.width)).toBe(390);
    expect(Math.round(box.height)).toBe(844);
    await page.getByRole('button', { name: 'Bread' }).tap();
    await expect.poll(() => log(page)).toContainEqual(['tap', 3]);
    await page.getByRole('button', { name: 'Go through the door' }).tap();
    await expect(frame(page)).toHaveAttribute('data-scene-id', 'yard');
    await page.setViewportSize({ width: 844, height: 390 });
    await expect.poll(() => art.evaluate(node => [node.clientWidth, node.clientHeight])).toEqual([844, 390]);
    await expect.poll(() => art.boundingBox()).toEqual({ x: 0, y: 0, width: 844, height: 390 });
    // All authored targets remain tappable even if the responsive art cover would trim one.
    await page.getByRole('button', { name: 'Cat' }).tap();
    await expect.poll(() => log(page)).toContainEqual(['tap', 1]);
  } finally {
    await page.close();
  }
});

test('uses native landscape on a phone when available and restores the browser on close', async ({ browser, browserName }) => {
  const page = await phonePage(browser, browserName);
  try {
    await load(page, { native: true });
    await launch(page);
    await expect.poll(() => page.evaluate(() => window.__busyLog.presentation)).toEqual([
      ['request', 'll-busy-shell'], ['lock', 'landscape'],
    ]);
    await close(page);
    await expect.poll(() => page.evaluate(() => window.__busyLog.presentation)).toEqual([
      ['request', 'll-busy-shell'], ['lock', 'landscape'], ['unlock'], ['exit'],
    ]);
    await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();
  } finally {
    await page.close();
  }
});
