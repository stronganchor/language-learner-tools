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
    enableMic: 'Enable microphone', muteMic: 'Mute microphone', recording: 'Microphone recording…',
    downloadWithoutSize: 'Enable speaking',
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
    window.__busyLog = { audio: [], presentation: [], animations: [] };
    const animate = Element.prototype.animate;
    Element.prototype.animate = function (frames, timing) {
      if (this.classList.contains('ll-busy-artwork')) window.__busyLog.animations.push(frames);
      return animate.call(this, frames, timing);
    };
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
      create({ onStatus, onTarget, onMicState, onMicLevel, getTargets, micKey }) {
        const log = (kind, id) => window.__busyLog.audio.push([kind, id ?? null]);
        let micState = options.download ? 'download' : options.listen ? 'recording' : 'unavailable';
        const showMic = () => onMicState({ state: micState, label: micState === 'download' ? options.download : undefined });
        window.__busyFeedback = (id, state) => onTarget(id, state);
        window.__busyMicState = state => { micState = state; showMic(); };
        window.__busyMicLevel = onMicLevel;
        return {
          open() {
            log('open');
            log('micKey', micKey);
            showMic();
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
          toggleMic() {
            if (micState === 'download') {
              micState = 'starting';
            } else {
              micState = ['starting', 'recording', 'paused'].includes(micState) ? 'off' : 'recording';
            }
            log('toggleMic', micState);
            showMic();
          },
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

test('a question never gives away its answer, correction pulses, and a match celebrates', async ({ page }) => {
  await load(page);
  await launch(page);
  const bread = page.getByRole('button', { name: 'Bread' });
  await expect(bread).toBeVisible();
  await page.evaluate(() => window.__busyFeedback(3, 'question'));
  await expect(bread).not.toHaveAttribute('data-feedback');
  await page.evaluate(() => window.__busyFeedback(3, 'correction'));
  await expect(bread).toHaveAttribute('data-feedback', 'correction');
  await expect(bread).toHaveCSS('animation-name', 'll-busy-correct-target');
  await expect(bread.locator('.ll-busy-celebration')).toHaveCount(0);
  await page.evaluate(() => window.__busyFeedback(3, 'match'));
  await expect(bread).toHaveAttribute('data-feedback', 'match');
  await expect(bread.locator('.ll-busy-success-halo')).toHaveCount(1);
  await expect(bread.locator('.ll-busy-celebration i')).toHaveCount(36);
});

test('zooms toward the exit, then fades in once, and blocks clicks on the departing scene', async ({ page }) => {
  await load(page);
  await launch(page);
  await expect(page.getByRole('button', { name: 'Go through the door' })).toBeVisible();
  const guarded = await page.evaluate(() => {
    const exit = document.querySelector('.ll-busy-exit');
    const target = document.querySelector('.ll-busy-target:not(.ll-busy-exit)');
    exit.click();
    exit.click();
    target.click();
    return document.querySelector('.ll-busy-artwork').inert;
  });
  expect(guarded).toBe(true);
  await expect(page.getByRole('button', { name: 'Take the lane' })).toBeVisible();
  await expect(frame(page)).not.toHaveAttribute('data-transitioning');
  const motion = await page.evaluate(() => window.__busyLog.animations);
  expect(motion).toHaveLength(2);
  expect(motion[0][0].transformOrigin).toMatch(/px .*px/);
  expect(motion[0][1].transform).toMatch(/translate\(-[\d.]+px, .*\) scale\(1\.26\)/);
  expect(motion[0].at(-1).opacity).toBe(0);
  expect(motion[1].map(frame => frame.opacity)).toEqual([0, 1]);
  const events = await log(page);
  expect(events.filter(([kind]) => kind === 'scene')).toEqual([['scene', [3]], ['scene', [1, 2]]]);
  expect(events).not.toContainEqual(['tap', 3]);
});

test('reduced motion keeps the match highlight, and visibility restores the idle activity', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await load(page);
  await launch(page);
  const bread = page.getByRole('button', { name: 'Bread' });
  await expect(bread).toBeVisible();
  await page.evaluate(() => window.__busyFeedback(3, 'match'));
  await expect(bread).toHaveAttribute('data-feedback', 'match');
  await expect(bread.locator('.ll-busy-celebration')).toHaveCount(0);

  await page.evaluate(() => {
    let hidden = true;
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden });
    document.dispatchEvent(new Event('visibilitychange'));
    hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
  });
  expect((await log(page)).slice(-2)).toEqual([['cancel', null], ['resume', null]]);
  await page.getByRole('button', { name: 'Go through the door' }).click();
  await expect(page.getByRole('button', { name: 'Take the lane' })).toBeVisible();
  expect(await page.evaluate(() => window.__busyLog.animations)).toEqual([]);
});

test('the red microphone meter responds to real levels and can mute and resume via an icon-only toggle', async ({ page }) => {
  await load(page, { listen: true });
  await launch(page);
  const meter = page.locator('.ll-busy-indicator');
  await expect(meter).toHaveAttribute('aria-pressed', 'true');
  await expect(meter).toHaveCSS('color', 'rgb(255, 118, 112)');
  await page.evaluate(() => window.__busyMicLevel(.85));
  const level = meter.locator('.ll-busy-mic-meter i').nth(3);
  await expect.poll(() => level.evaluate(node => Number(node.style.getPropertyValue('--ll-busy-mic-level')))).toBeGreaterThan(.75);
  await page.evaluate(() => window.__busyMicState('paused'));
  await expect(meter).toHaveAttribute('aria-pressed', 'true');
  await expect.poll(() => level.evaluate(node => Number(node.style.getPropertyValue('--ll-busy-mic-level')))).toBe(.18);
  await page.getByRole('button', { name: 'Mute microphone' }).click();
  const enable = page.getByRole('button', { name: 'Enable microphone' });
  await expect(enable).toHaveAttribute('aria-pressed', 'false');
  await expect(enable.locator('.ll-busy-mic-meter')).toBeHidden();
  await page.getByRole('button', { name: 'Bread' }).click();
  expect(await log(page)).toContainEqual(['tap', 3]);
  await enable.click();
  await expect(meter).toHaveAttribute('aria-pressed', 'true');
  const dialog = page.getByRole('dialog');
  const remainingText = await dialog.evaluate(node => {
    const clone = node.cloneNode(true);
    clone.querySelector('.ll-busy-status').remove();
    return clone.textContent;
  });
  expect(remainingText.trim()).toBe('');
});

test('the speech download is an explicit icon action and can be canceled', async ({ page }) => {
  const downloadLabel = 'Enable speaking (45 MB)';
  await load(page, { download: downloadLabel });
  await launch(page);
  const mic = page.locator('.ll-busy-indicator');
  await expect(mic).toHaveAttribute('aria-pressed', 'false');
  await expect(mic.locator('.ll-busy-mic-symbol svg').filter({ visible: true })).toHaveCount(1);
  expect(await log(page)).toContainEqual(['micKey', config.rotationKey]);
  expect(await log(page)).not.toContainEqual(['toggleMic', 'starting']);
  await page.getByRole('button', { name: downloadLabel }).click();
  await expect(mic).toHaveAttribute('aria-pressed', 'true');
  await expect(mic.locator('.ll-busy-mic-spinner')).toBeVisible();
  await page.getByRole('button', { name: 'Mute microphone' }).click();
  await expect(mic).toHaveAttribute('aria-pressed', 'false');
  await expect(mic.locator('.ll-busy-mic-spinner')).toBeHidden();
  expect(await log(page)).toContainEqual(['toggleMic', 'off']);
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
