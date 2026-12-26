const { test, expect, devices } = require('@playwright/test');
const path = require('node:path');

const origin = 'https://busy-pictures.test';
const root = path.resolve(__dirname, '../../..');
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jQ1sAAAAASUVORK5CYII=', 'base64');
const paintedScene = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGO4U2wBAAO2AYgHZrluAAAAAElFTkSuQmCC';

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
    loading: 'Loading…', imageFailed: 'This picture could not load.', tryAgain: 'Try again', unavailable: 'Game is unavailable right now.',
  },
};

const detailedSceneConfig = {
  ...config,
  scenes: config.scenes.map(scene => scene.id === 'kitchen' ? {
    ...scene,
    targets: [
      {
        ...words[2],
        regions: [
          {
            outline: [[.12, .17], [.52, .17], [.52, .33], [.36, .33], [.36, .61], [.12, .61]],
            holes: [[[.16, .24], [.24, .24], [.24, .32], [.16, .32]]],
          },
          { box: [47, 65, 17, 17] },
        ],
      },
      { id: 4, title: 'Fincan', label: 'Cup', box: [70, 63, 12, 14] },
      { id: 5, title: 'Dezgah', label: 'Workbench', box: [8, 60, 80, 24] },
      { id: 6, title: 'Ber', label: 'Door', box: [72, 55, 8, 15] },
    ],
  } : scene),
};

async function load(page, options = {}) {
  await page.route(origin + '/**', async route => {
    if (route.request().resourceType() === 'image') {
      await route.fulfill({ contentType: 'image/png', body: options.scenePicture ? Buffer.from(options.scenePicture, 'base64') : png });
    } else {
      await route.fulfill({
        contentType: 'text/html',
        body: '<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><main class="ll-wordset-games-page"><article data-ll-busy-pictures-card><p data-ll-busy-pictures-status hidden></p><button data-ll-busy-pictures-open>Play Busy Pictures</button></article></main></body></html>',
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
    const fullscreenMode = options.fullscreen || 'unavailable';
    if (fullscreenMode !== 'real') {
      const calls = window.__busyLog.presentation;
      let fullscreen = fullscreenMode === 'external' ? document.querySelector('main') : null;
      const requests = [];
      const setFullscreen = element => {
        fullscreen = element;
        document.dispatchEvent(new Event('fullscreenchange'));
      };
      window.__busyGrantFullscreen = () => {
        const grant = requests.shift();
        if (grant) grant();
        return !!grant;
      };
      window.__busyExitFullscreen = () => setFullscreen(null);
      Object.defineProperties(document, {
        fullscreenElement: { get: () => fullscreen },
        fullscreenEnabled: { value: fullscreenMode !== 'unavailable' },
      });
      Element.prototype.requestFullscreen = fullscreenMode === 'unavailable' ? undefined : async function (settings) {
        calls.push(['request', navigator.userActivation?.isActive ?? null, settings?.navigationUI]);
        if (fullscreenMode === 'reject') throw new Error('Fullscreen denied');
        if (fullscreenMode === 'pending') await new Promise(resolve => requests.push(resolve));
        setFullscreen(this);
      };
      document.exitFullscreen = async () => {
        calls.push(['exit']);
        setFullscreen(null);
      };
      Object.defineProperty(screen, 'orientation', { value: {
        async lock(mode) {
          calls.push(['lock', mode]);
          if (options.rejectLock) throw new Error('Orientation lock denied');
        },
        unlock() { calls.push(['unlock']); },
      } });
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
          primePlayback() { log('prime', navigator.userActivation.isActive); },
          open() {
            log('open');
            log('micKey', micKey);
            showMic();
          },
          close() { log('close'); },
          sceneChanged() { log('scene', getTargets().map(target => target.id)); },
          cancel() { log('cancel'); },
          canNavigate() { return !window.__busyNarrating; },
          playTransition() {
            log('cue', 'transition');
            return window.__busyTransitionPending;
          },
          activity() { log('activity'); },
          resume() { log('resume'); },
          selectTarget(target) {
            if (!target) return;
            log('tap', target.id);
            onTarget(target.id, window.__busyTapFeedback || 'tap');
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
const presentationLog = page => page.evaluate(() => window.__busyLog.presentation);

test('loads scenes on Play, preserves activation, retries errors and reuses the successful roster', async ({ page }) => {
  const request = {url: origin + '/scenes', wordsetId: 77, locale: 'tr_TR', nonce: 'test'};
  await load(page, {config: {scenes: [], request}, fullscreen: 'grant'});
  let requests = 0;
  let release;
  const pending = new Promise(resolve => { release = resolve; });
  await page.route(request.url, async route => {
    requests++;
    const fields = new URLSearchParams(route.request().postData());
    expect(Object.fromEntries(fields)).toEqual({action: 'll_busy_pictures_load', wordset_id: '77', nonce: 'test', scope: config.rotationKey, locale: 'tr_TR'});
    if (requests === 1) {
      await pending;
      await route.fulfill({status: 503});
    } else {
      await route.fulfill({json: {success: true, data: {...config, sceneCountLabel: '2 scenes'}}});
    }
  });
  expect(requests).toBe(0);
  try {
    await launch(page);
    await expect(page.getByRole('dialog').locator('.ll-busy-spinner:visible')).toHaveCount(1);
    expect(await log(page)).toContainEqual(['prime', true]);
    expect((await presentationLog(page))[0]).toEqual(['request', true, 'hide']);
  } finally {
    release();
  }
  await page.getByRole('button', {name: 'Try again'}).click();
  await expect(page.getByRole('button', {name: 'Bread'})).toBeVisible();
  await close(page);
  await expect(page.locator('[data-ll-busy-pictures-status]')).toHaveText('2 scenes');
  await launch(page);
  await expect(page.getByRole('button', {name: 'Cat'})).toBeVisible();
  expect(requests).toBe(2);
});

test('an authored game that lost its playable words reports its state without reloading the card', async ({page}) => {
  const request = {url: origin + '/scenes', wordsetId: 77, locale: 'en', nonce: 'test'};
  await load(page, {config: {scenes: [], request}});
  await page.route(request.url, route => route.fulfill({status:404, json:{success:false, data:{code:'game_unavailable'}}}));
  await launch(page);
  await expect(frame(page)).toContainText(config.text.unavailable);
  await close(page);
  await expect(page.locator('[data-ll-busy-pictures-open]')).toBeDisabled();
  await expect(page.locator('[data-ll-busy-pictures-status]')).toHaveText(config.text.unavailable);
});

test('closing a pending launch aborts it and a fresh launch can still select a scene', async ({ page }) => {
  const request = {url: origin + '/scenes', wordsetId: 77, locale: 'en', nonce: 'test'};
  await load(page, {config: {scenes: [], request}});
  let requests = 0;
  let release;
  const pending = new Promise(resolve => { release = resolve; });
  await page.route(request.url, async route => {
    if (++requests === 1) await pending;
    await route.fulfill({json: {success: true, data: config}});
  });
  try {
    await launch(page);
    await expect.poll(() => requests).toBe(1);
    await close(page);
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await launch(page);
    await expect(page.getByRole('button', {name: 'Bread'})).toBeVisible();
  } finally {
    release();
  }
  expect(requests).toBe(2);
  expect((await log(page)).filter(([event]) => event === 'open')).toHaveLength(1);
});

test('renews an expired launch once and refreshes the roster when the same page stays open overnight', async ({ page }) => {
  const request = {url: origin + '/scenes', wordsetId: 77, locale: 'en', nonce: 'expired'};
  await load(page, {config: {scenes: [], request}});
  await page.clock.setFixedTime(new Date('2026-10-14T12:00:00Z'));
  const nonces = [];
  await page.route(request.url, async route => {
    const nonce = new URLSearchParams(route.request().postData()).get('nonce');
    nonces.push(nonce);
    if (nonce === 'expired') {
      await route.fulfill({status: 403, json: {success: false, data: {code: 'invalid_nonce', nonce: 'fresh'}}});
    } else {
      const recordings = nonces.length === 2 ? {yesUrl: '/old-yes.mp3', noUrl: '/old-no.mp3'} : {};
      await route.fulfill({json: {success: true, data: {...config, ...recordings}}});
    }
  });
  await launch(page);
  await expect(page.getByRole('button', {name: 'Bread'})).toBeVisible();
  expect(await page.evaluate(() => window.llToolsBusyPictures.yesUrl)).toBe('/old-yes.mp3');
  await close(page);
  await page.clock.setFixedTime(new Date('2026-10-15T12:00:00Z'));
  await launch(page);
  await expect(page.getByRole('button', {name: 'Cat'})).toBeVisible();
  expect(nonces).toEqual(['expired', 'fresh', 'fresh']);
  expect(await page.evaluate(() => [window.llToolsBusyPictures.yesUrl, window.llToolsBusyPictures.noUrl])).toEqual(
    [undefined, undefined]);
});

test('refreshes the catalog after a profile switch instead of opening stale scenes', async ({ page }) => {
  const request = {url: origin + '/scenes', wordsetId: 77, locale: 'en', nonce: 'test'};
  await load(page, {config: {scenes: [], request}});
  await page.route(request.url, route => route.fulfill({status:409, json:{success:false, data:{code:'profile_changed'}}}));
  await Promise.all([page.waitForEvent('domcontentloaded'), launch(page)]);
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(page.getByRole('button', {name: 'Play Busy Pictures'})).toBeVisible();
});

function scenePoint(page, x, y) {
  return page.locator('.ll-busy-contours').evaluate((svg, [x, y]) => {
    // WebKit's SVG screen matrix can omit the rotated HTML ancestor.
    const { left, top, width, height } = svg.getBoundingClientRect();
    const rotated = getComputedStyle(svg.closest('.ll-busy-world')).transform !== 'none';
    return rotated
      ? { x: left + width * (1 - y), y: top + height * x }
      : { x: left + width * x, y: top + height * y };
  }, [x, y]);
}

async function screenshotCenter(page) {
  const screenshot = await page.screenshot();
  return page.evaluate(async base64 => {
    const picture = new Image();
    picture.src = 'data:image/png;base64,' + base64;
    await picture.decode();
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(picture, Math.floor(picture.width / 2), Math.floor(picture.height / 2), 1, 1, 0, 0, 1, 1);
    return Array.from(ctx.getImageData(0, 0, 1, 1).data);
  }, screenshot.toString('base64'));
}

test('the warm glow fades inward on broad edges and stays outside thin objects on a phone', async ({ page }) => {
  await page.setViewportSize({width: 960, height: 432});
  await page.emulateMedia({reducedMotion: 'reduce'});
  const broad = words[2];
  const thin = {id: 9, label: 'Fork handle', title: 'Fork handle', box: [68, 20, .6, 40]};
  const small = {id: 10, label: 'Pea', title: 'Pea', box: [82, 63, .95, 1.7]};
  const kitchen = {...config.scenes[1], targets: [broad, thin, small]};
  await load(page, {fullscreen: 'reject', scenePicture: paintedScene, config: {scenes: [kitchen]}});
  await launch(page);
  async function sample(bounds) {
    const strip = {x: Math.round(bounds.x) - 36, y: Math.round(bounds.y + bounds.height / 2),
      width: 38 + Math.floor(bounds.width / 2), height: 1};
    const png = await page.screenshot({clip: strip, scale: 'css'});
    return page.evaluate(async base64 => {
      const image = new Image();
      image.src = 'data:image/png;base64,' + base64;
      await image.decode();
      const canvas = document.createElement('canvas');
      canvas.width = image.width;
      const ctx = canvas.getContext('2d');
      ctx.drawImage(image, 0, 0);
      const center = image.width - 2;
      // Sample each side of the contour at x=36 without crossing a thin object's far edge.
      return [-30, -12, -7, -4, -2, -1, 0, 1, 2, 7, 11, center - 36]
        .map(offset => ctx.getImageData(Math.min(36 + offset, center), 0, 1, 1).data[2]);
    }, png.toString('base64'));
  }
  for (const word of kitchen.targets) {
    const bounds = await page.getByRole('button', {name: word.label}).boundingBox();
    if (word === small) {
      expect(bounds.width).toBeLessThan(11);
      expect(bounds.height).toBeLessThan(13);
    }
    const untouched = await sample(bounds);
    for (const state of ['tap', 'match']) {
      await page.evaluate(([id, state]) => window.__busyFeedback(id, state), [word.id, state]);
      const values = (await sample(bounds)).map((value, i) => value - untouched[i]);
      const [far, distant, halo, near, rim, beforeEdge, edge, afterEdge, innerEdge, innerFade, inside, middle] = values;
      expect(far, word.label + ' ' + state + ' blue-channel changes: ' + values.join(', ')).toBeLessThan(distant);
      expect(halo).toBeGreaterThan(distant);
      expect(near).toBeGreaterThan(halo);
      if (word !== broad) {
        expect(innerEdge).toBeLessThanOrEqual(3);
      } else {
        expect(rim).toBeGreaterThan(near);
        // Catch a halo that stops abruptly at the polygon, leaving a visible outline.
        expect(Math.max(Math.abs(beforeEdge - edge), Math.abs(edge - afterEdge))).toBeLessThan(rim * .3);
        expect(innerEdge).toBeGreaterThan(rim * .45);
        expect(innerEdge).toBeLessThan(rim);
        expect(innerEdge).toBeGreaterThan(innerFade);
        expect(innerFade).toBeGreaterThan(inside);
        expect(distant).toBeGreaterThan(inside);
      }
      expect(middle).toBeLessThanOrEqual(3);
    }
  }
});

test('fullscreen rejection leaves a text-free, usable scene and restores focus', async ({ page }) => {
  await load(page, { fullscreen: 'reject', scenePicture: paintedScene });
  let releasePicture;
  const pictureReady = new Promise(resolve => { releasePicture = resolve; });
  await page.route(origin + '/*.png', async route => {
    await pictureReady;
    await route.fallback();
  });
  const dialog = page.getByRole('dialog', { name: 'Busy Pictures' });
  try {
    await launch(page);
    await expect(dialog.locator('.ll-busy-picture-status .ll-busy-spinner')).toBeVisible();
    await expect(dialog).toHaveText('Loading…');
    await expect(dialog.getByRole('status')).toHaveCSS('clip-path', 'inset(50%)');
    expect((await presentationLog(page)).map(([event]) => event)).toEqual(['request']);
    expect(await page.evaluate(() => document.fullscreenElement ?? null)).toBeNull();
  } finally {
    releasePicture();
  }
  await expect(page.getByRole('button', { name: 'Bread' })).toBeVisible();
  expect(await screenshotCenter(page)).toEqual([220, 115, 56, 255]);
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();
  expect((await presentationLog(page)).map(([event]) => event)).toEqual(['request']);
});

test('the youngest Busy Pictures player keeps playing after a browser dismiss gesture', async ({ page }) => {
  await load(page, { config: { preReader: true } });
  await launch(page);
  const dialog = page.getByRole('dialog', { name: 'Busy Pictures' });
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'kitchen');

  await page.keyboard.press('Escape');
  await expect(dialog).toBeVisible();
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'kitchen');

  await close(page);
  await expect(dialog).toBeHidden();
  await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();
});

test('native Chromium fullscreen paints the foreground artwork', async ({ page, browserName }) => {
  test.skip(browserName !== 'chromium', 'Exercises the native fullscreen compositor in Chromium.');
  await load(page, { fullscreen: 'real', scenePicture: paintedScene });
  await launch(page);
  await expect.poll(() => page.evaluate(() => (
    document.fullscreenElement?.contains(document.querySelector('.ll-busy-dialog')) || false
  ))).toBe(true);
  await expect(page.getByRole('button', { name: 'Bread' })).toBeVisible();
  expect(await screenshotCenter(page)).toEqual([220, 115, 56, 255]);
  await close(page);
  await expect.poll(() => page.evaluate(() => document.fullscreenElement)).toBeNull();
  await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();
});

test('an existing browser fullscreen element stays owned by its original page', async ({ page }) => {
  await load(page, { fullscreen: 'external' });
  await launch(page);
  const dialog = page.getByRole('dialog', { name: 'Busy Pictures' });
  await expect(dialog.getByRole('button', { name: 'Bread' })).toBeVisible();
  await close(page);
  await expect(dialog).toBeHidden();
  expect(await page.evaluate(() => document.fullscreenElement === document.querySelector('main'))).toBe(true);
  expect(await presentationLog(page)).toEqual([]);
});

test('a late fullscreen grant is released on close and can still serve a reopened game', async ({ page }) => {
  await load(page, { fullscreen: 'pending' });
  await launch(page);
  const dialog = page.getByRole('dialog', { name: 'Busy Pictures' });
  await expect(dialog.getByRole('button', { name: 'Bread' })).toBeVisible();
  await close(page);
  await expect(dialog).toBeHidden();
  expect(await page.evaluate(() => window.__busyGrantFullscreen())).toBe(true);
  await expect.poll(async () => (await presentationLog(page)).map(([event]) => event)).toEqual(['request', 'exit']);
  expect(await page.evaluate(() => document.fullscreenElement)).toBeNull();
  await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();

  await launch(page);
  await expect(dialog.getByRole('button', { name: 'Cat' })).toBeVisible();
  await close(page);
  await launch(page);
  await expect(dialog.getByRole('button', { name: 'Bread' })).toBeVisible();
  expect((await presentationLog(page)).map(([event]) => event)).toEqual(['request', 'exit', 'request']);
  expect(await page.evaluate(() => window.__busyGrantFullscreen())).toBe(true);
  await expect.poll(() => page.evaluate(() => (
    document.fullscreenElement?.contains(document.querySelector('.ll-busy-dialog')) || false
  ))).toBe(true);
  await expect(dialog).toBeVisible();
  await close(page);
  await expect.poll(() => page.evaluate(() => document.fullscreenElement)).toBeNull();
  await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();
});

async function mockScreenWakeLock(page, { deferFirst = false, reject = false } = {}) {
  await page.evaluate(({ deferFirst, reject }) => {
    let visible = true;
    const requests = [];
    const locks = [];
    const grant = id => {
      const lock = new EventTarget();
      lock.released = false;
      lock.type = 'screen';
      lock.release = async () => {
        if (lock.released) return;
        lock.released = true;
        lock.dispatchEvent(new Event('release'));
      };
      locks.push({ id, lock });
      return lock;
    };
    Object.defineProperties(document, {
      hidden: { configurable: true, get: () => !visible },
      visibilityState: { configurable: true, get: () => visible ? 'visible' : 'hidden' },
    });
    let grantFirst;
    Object.defineProperty(navigator, 'wakeLock', {
      configurable: true,
      value: {
        async request(type) {
          const id = requests.push(type);
          if (reject) throw new DOMException('Screen wake lock denied', 'NotAllowedError');
          if (deferFirst && id === 1) return new Promise(resolve => { grantFirst = () => resolve(grant(id)); });
          return grant(id);
        },
      },
    });
    window.__busyWakeTest = {
      grantFirst: () => grantFirst(),
      setVisible(next) {
        visible = next;
        document.dispatchEvent(new Event('visibilitychange'));
      },
      state: () => ({
        requests,
        held: locks.filter(({ lock }) => !lock.released).map(({ id }) => id).sort(),
        released: locks.filter(({ lock }) => lock.released).map(({ id }) => id).sort(),
      }),
    };
  }, { deferFirst, reject });
}

function expectScreenWakeLock(page, count, held, released) {
  return expect.poll(() => page.evaluate(() => window.__busyWakeTest.state()))
    .toEqual({ requests: Array(count).fill('screen'), held, released });
}

test('Busy Pictures keeps the screen awake through voice play and scene changes while visible', async ({ page }) => {
  await load(page, { listen: true });
  await mockScreenWakeLock(page);
  await launch(page);
  await expectScreenWakeLock(page, 1, [1], []);
  await expect(page.getByRole('button', { name: 'Mute microphone' })).toBeVisible();
  const bread = page.getByRole('button', { name: 'Bread' });
  await expect(bread).toBeVisible();
  await page.evaluate(() => window.__busyFeedback(3, 'match'));
  await expect(bread).toHaveAttribute('data-feedback', 'match');
  await expectScreenWakeLock(page, 1, [1], []);

  await page.getByRole('button', { name: 'Go through the door' }).click();
  await expect(page.getByRole('button', { name: 'Cat' })).toBeVisible();
  await expectScreenWakeLock(page, 1, [1], []);
  await page.evaluate(() => window.__busyWakeTest.setVisible(false));
  await expectScreenWakeLock(page, 1, [], [1]);
  await page.evaluate(() => window.__busyWakeTest.setVisible(true));
  await expectScreenWakeLock(page, 2, [2], [1]);
  await close(page);
  await expectScreenWakeLock(page, 2, [], [1, 2]);

  await launch(page);
  await expectScreenWakeLock(page, 3, [3], [1, 2]);
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true })));
  await expectScreenWakeLock(page, 3, [], [1, 2, 3]);
  await expect(page.getByRole('dialog')).toBeHidden();
});

test('a late screen wake lock grant from a closed game is released after reopening', async ({ page }) => {
  await load(page);
  await mockScreenWakeLock(page, { deferFirst: true });
  await launch(page);
  await expectScreenWakeLock(page, 1, [], []);
  await close(page);
  await launch(page);
  await page.evaluate(() => window.__busyWakeTest.grantFirst());
  await expectScreenWakeLock(page, 2, [2], [1]);
  await close(page);
  await expectScreenWakeLock(page, 2, [], [1, 2]);
});

test('Busy Pictures stays playable with a denied or unavailable screen wake lock', async ({ page }) => {
  await load(page);
  await mockScreenWakeLock(page, { reject: true });
  await launch(page);
  await expectScreenWakeLock(page, 1, [], []);
  await page.getByRole('button', { name: 'Bread' }).click();
  expect(await log(page)).toContainEqual(['tap', 3]);
  await close(page);

  await page.evaluate(() => Object.defineProperty(navigator, 'wakeLock', { value: undefined }));
  await launch(page);
  await page.getByRole('button', { name: 'Cat' }).click();
  expect(await log(page)).toContainEqual(['tap', 1]);
  await expectScreenWakeLock(page, 1, [], []);
  await close(page);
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

const cropRoom = {
  id: 'room', title: 'Room', width: 1536, height: 1024, learnedCount: 2,
  imageUrl: 'data:image/svg+xml,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" width="1536" height="1024"><rect width="1536" height="1024" fill="beige"/></svg>'
  ),
  targets: [
    { id: 21, title: 'Lamp', label: 'Lamp', box: [12, 1, 10, 12] },
    { id: 22, title: 'Rug', label: 'Rug', box: [57, 28, 11, 21] },
    {
      id: 23, title: 'Hammer', label: 'Hammer',
      regions: [{ outline: [
        [.63, .04], [.77, .04], [.77, .21], [.715, .21], [.715, .61], [.705, .61], [.705, .21], [.63, .21],
      ] }],
    },
    { id: 24, title: 'Cup', label: 'Cup', regions: [{ box: [46, 1, 9, 13] }, { box: [46, 45, 9, 11] }] },
    { id: 25, title: 'Chair', label: 'Chair', box: [12, 50, 10, 13] },
  ],
  exit: { box: [79, 34, 12, 34], label: 'Leave room', nextId: 'yard' },
};

for (const display of [
  { name: '16:9 desktop', viewport: { width: 1280, height: 720 }, touch: false },
  { name: 'rotated portrait phone', viewport: { width: 390, height: 844 }, touch: true },
  { name: 'ultrawide desktop', viewport: { width: 2560, height: 720 }, touch: false },
  { name: 'tall desktop window', viewport: { width: 750, height: 1040 }, touch: false },
]) {
  test.describe(display.name, () => {
    test.use({ viewport: display.viewport, hasTouch: display.touch });

    test('covers the viewport at the original proportions and keeps clickable geometry aligned', async ({ page }) => {
      await page.emulateMedia({ reducedMotion: 'reduce' });
      await load(page, { config: { scenes: [cropRoom, config.scenes[0]] } });
      await launch(page);
      await expect(page.getByRole('button', { name: 'Rug' })).toBeVisible();
      const dimensions = await page.locator('.ll-busy-image').evaluate(node => {
        const { left, top, right, bottom } = node.getBoundingClientRect();
        const contours = node.closest('.ll-busy-plane').querySelector('.ll-busy-contours').getBoundingClientRect();
        return {
          gutters: [left, top, innerWidth - right, innerHeight - bottom],
          misalignment: [left - contours.left, top - contours.top, right - contours.right, bottom - contours.bottom],
          aspect: node.clientWidth / node.clientHeight,
          naturalAspect: node.naturalWidth / node.naturalHeight,
        };
      });
      expect(Math.max(...dimensions.gutters)).toBeLessThanOrEqual(1);
      expect(Math.max(...dimensions.misalignment.map(Math.abs))).toBeLessThanOrEqual(1);
      expect(dimensions.aspect).toBeCloseTo(dimensions.naturalAspect, 2);
      await expect(page.getByRole('button', { name: 'Leave room' })).toBeInViewport({ ratio: .99 });

      for (const [x, y, id] of [[.63, .42, 22], [.50, .50, 24], [.85, .55, null]]) {
        const point = await scenePoint(page, x, y);
        if (display.touch) await page.touchscreen.tap(point.x, point.y);
        else await page.mouse.click(point.x, point.y);
        if (id) expect((await log(page)).filter(([event]) => event === 'tap').at(-1)).toEqual(['tap', id]);
        else await expect(frame(page)).toHaveAttribute('data-scene-id', 'yard');
      }
    });
  });
}

test('focus framing zooms when it fits and measures cropped area across both axes', async ({page}) => {
  await page.setViewportSize({width: 1200, height: 800});
  await load(page, {config: {scenes: [{
    ...cropRoom,
    exit: undefined,
    focusBox: [15, 15, 70, 70],
    targets: [
      {id: 31, label: 'Corner', box: [3, 3, 22, 22]},
      {id: 32, label: 'Middle', box: [43, 43, 14, 14]},
      {id: 33, label: 'Far corner', box: [84, 84, 12, 12]},
    ],
  }, config.scenes[0]]}});
  await launch(page);
  await expect(page.getByRole('button', {name: 'Middle'})).toBeVisible();
  const framed = await page.locator('.ll-busy-image').boundingBox();
  expect(framed.width).toBeGreaterThan(1200);
  expect(framed.x).toBeLessThan(0);
  expect(framed.y).toBeLessThan(0);
  expect(framed.width / framed.height).toBeCloseTo(1.5, 2);
  await expect.poll(() => log(page)).toContainEqual(['scene', [32]]);
  await expect(page.getByRole('button', {name: 'Corner', exact: true})).toHaveCount(0);
});

test('a market stall keeps its fruit and doorway in view and gives the stall some surrounding space', async ({page}) => {
  const scene = {...cropRoom, width: 1800, height: 900, focusBox: [31, 33, 41, 43],
    exit: {...cropRoom.exit, box: [64.26, 46, 5.07, 20.41]},
    targets: [{id: 31, label: 'Fruit', box: [45, 49, 9, 9]}, {id: 32, label: 'Rock', box: [3, 80, 4, 4]}]};
  await page.setViewportSize({width: 1000, height: 560});
  await load(page, {config: {scenes: [scene, config.scenes[0]]}});
  await launch(page);
  let previousVisibleWidth = 0;
  for (const width of [1000, 1440, 1920]) {
    await page.setViewportSize({width, height: 560});
    await expect.poll(async () => {
      const plane = await page.locator('.ll-busy-plane').boundingBox();
      const visibleArea = width * 560 / (plane.width * plane.height);
      return plane.x <= 1 && plane.x + plane.width >= width - 1 && visibleArea >= .449
        && plane.x + plane.width * .27 >= -1 && plane.x + plane.width * .76 <= width + 1;
    }).toBe(true);
    const plane = await page.locator('.ll-busy-plane').boundingBox();
    const visibleWidth = width / plane.width;
    expect(visibleWidth).toBeGreaterThan(previousVisibleWidth);
    previousVisibleWidth = visibleWidth;
    const fruit = await scenePoint(page, .49, .53);
    const tapsBefore = (await log(page)).length;
    await page.mouse.click(fruit.x, fruit.y);
    expect((await log(page)).slice(tapsBefore)).toContainEqual(['tap', 31]);
    await expect(page.getByRole('button', {name: 'Leave room'})).toBeInViewport({ratio: .99});
  }
});

for (const [name, width, height] of [
  ['landscape phone', 960, 432], ['rotated phone', 390, 844], ['tablet', 1024, 768],
]) {
  test.describe('orchard on a ' + name, () => {
    test.use({hasTouch: true, viewport: {width, height}});
    test('the fruit baskets and the exit gate are visible and tappable', async ({page}) => {
      // Bingöl Merkez orchard geometry. The gate is to the right of the authored focus box.
      const orchard = {...cropRoom, id: 'orchard', focusBox: [27, 43, 53, 29],
        targets: [
          {id: 4775, label: 'Cherries', box: [29.177, 57.297, 5.581, 8.711]},
          {id: 4747, label: 'Grapes', box: [48.458, 57.042, 5.976, 9.979]},
        ],
        exit: {box: [81.89, 45.708, 6.878, 9.556], label: 'Go to the river', nextId: 'river'},
      };
      await page.emulateMedia({reducedMotion: 'reduce'});
      await load(page, {config: {scenes: [orchard, {...config.scenes[0], id: 'river'}]}});
      await launch(page);
      await expect(frame(page)).toHaveAttribute('data-scene-id', 'orchard');
      for (const [x, wordId] of [[.32, 4775], [.51, 4747]]) {
        const point = await scenePoint(page, x, .62);
        await page.touchscreen.tap(point.x, point.y);
        expect((await log(page)).filter(([event]) => event === 'tap').at(-1)).toEqual(['tap', wordId]);
      }
      await expect(page.getByRole('button', {name: 'Go to the river'})).toBeInViewport({ratio: .99});
      const gate = await scenePoint(page, .85, .50);
      await page.touchscreen.tap(gate.x, gate.y);
      await expect(frame(page)).toHaveAttribute('data-scene-id', 'river');
    });
  });
}

test('switching to a narrow window keeps an off-center exit tappable even when the full focus cannot fit', async ({page}) => {
  await page.emulateMedia({reducedMotion: 'reduce'});
  const room = {...cropRoom, focusBox: [12, 24, 54, 53]};
  await load(page, {config: {scenes: [room, config.scenes[0]]}});
  await launch(page);
  await page.setViewportSize({width: 680, height: 1000});
  const exit = page.getByRole('button', {name: 'Leave room'});
  await expect(exit).toBeInViewport({ratio: .99});
  const tap = await scenePoint(page, .85, .51);
  await page.mouse.click(tap.x, tap.y);
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'yard');
});

test('the visible part of an outlined doorway opens the next scene over a voice-only object', async ({page}) => {
  await page.setViewportSize({width: 1200, height: 800});
  await page.emulateMedia({reducedMotion: 'reduce'});
  const exit = {...cropRoom.exit, box: [43, 25, 23, 45], nextId: 'market', regions: [{
    outline: [[.43, .25], [.66, .29], [.66, .70], [.43, .70]],
  }]};
  const tree = {id: 103, label: 'Tree outside', regions: [{box: [45, 37, 14, 22], voiceOnly: true}]};
  await load(page, {config: {scenes: [{...cropRoom, exit, targets: [tree]}, config.scenes[2]]}});
  await launch(page);
  await expect(page.getByRole('button', {name: tree.label})).toHaveCount(0);
  await expect.poll(() => log(page)).toContainEqual(['scene', [103]]);
  await page.evaluate(() => window.__busyFeedback(103, 'match'));
  await expect(frame(page).locator('.ll-busy-object[aria-hidden="true"]')).toHaveAttribute('data-feedback', 'match');
  const throughDoor = await scenePoint(page, .52, .45);
  await page.mouse.click(throughDoor.x, throughDoor.y);
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'market');
});

test.describe('doorway taps over unmarked objects', () => {
  test.use({ hasTouch: true });
  for (const outlined of [false, true]) {
    test(`a ${outlined ? 'polygonal' : 'box'} doorway takes the tap over a jar after narration ends`, async ({page}) => {
      await page.setViewportSize({width: 1200, height: 800});
      await page.emulateMedia({reducedMotion: 'reduce'});
      const exit = {...cropRoom.exit, box: [45, 30, 20, 40], nextId: 'market'};
      if (outlined) {
        exit.regions = [{
          outline: [[.45, .35], [.65, .3], [.65, .7], [.45, .7]],
          holes: [[[.49, .5], [.53, .5], [.53, .55], [.49, .55]]],
        }];
      }
      const targets = [
        {id: 103, label: 'Jar', box: [41, 42, 18, 16]},
        {id: 104, label: 'Window', box: [25, 35, 12, 23]},
        {id: 105, label: 'Tree behind glass', regions: [{box: [27, 39, 8, 10], voiceOnly: true}]},
      ];
      await load(page, {config: {scenes: [{...cropRoom, exit, targets}, config.scenes[2]]}});
      await launch(page);
      await expect.poll(() => log(page)).toContainEqual(['scene', [103, 104, 105]]);
      const clickAt = async (x, y) => {
        const point = await scenePoint(page, x, y);
        await page.mouse.click(point.x, point.y);
      };
      await clickAt(.31, .44); // The pane owns the tap on the tree behind it.
      await clickAt(outlined ? .51 : .43, .52); // The jar is reachable in a real hole or outside the box.
      await page.evaluate(() => { window.__busyNarrating = true; });
      await clickAt(.55, .46);
      await expect(frame(page)).toHaveAttribute('data-scene-id', 'room');
      expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([['tap', 104], ['tap', 103]]);
      await page.evaluate(() => { window.__busyNarrating = false; });
      const point = await scenePoint(page, .55, .46);
      await page.touchscreen.tap(point.x, point.y);
      await expect(frame(page)).toHaveAttribute('data-scene-id', 'market');
      expect((await log(page)).filter(([event]) => event === 'tap')).toHaveLength(2);
    });
  }
});

test('a clipped word needs one mostly visible contour to remain tappable and in the audio roster', async ({ page }) => {
  await page.setViewportSize({ width: 2560, height: 720 });
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await load(page, { config: { scenes: [cropRoom, config.scenes[0]] } });
  await launch(page);
  await expect.poll(() => log(page)).toContainEqual(['scene', [22, 24, 25]]);
  await expect(page.getByRole('button', { name: 'Lamp' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Hammer' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Rug' })).toHaveCount(1);
  const cups = page.getByRole('button', { name: 'Cup' });
  await expect(cups).toHaveCount(1);

  // The handle is in view, but most of this hammer's actual silhouette is above the crop.
  const handle = await scenePoint(page, .71, .40);
  await page.mouse.click(handle.x, handle.y);
  expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([]);

  await page.evaluate(() => window.__busyFeedback(24, 'match'));
  await expect(cups).toHaveAttribute('data-feedback', 'match');
  await expect(frame(page).locator('[data-feedback="match"]')).toHaveCount(1);
});

test('a cropped exit can still lead to its authored destination through Next scene', async ({ page }) => {
  // A short landscape viewport crops this tall exit on both touch and desktop layouts.
  await page.setViewportSize({ width: 1200, height: 300 });
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const room = { ...cropRoom, exit: { ...cropRoom.exit, box: [40, 4, 20, 92], nextId: 'market' } };
  await load(page, { config: { scenes: [room, config.scenes[0], config.scenes[2]] } });
  await launch(page);
  const next = page.getByRole('button', { name: 'Next scene', exact: true });
  await expect(next).toBeVisible();
  await next.click();
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'market');
});

for (const touch of [false, true]) {
  test.describe(touch ? 'rotated touchscreen' : 'wide desktop', () => {
    test.use({hasTouch: touch, viewport: touch ? {width: 300, height: 1200} : {width: 1200, height: 300}});

    test('a partially cropped gateway still takes taps over a path', async ({page}) => {
      await page.emulateMedia({reducedMotion: 'reduce'});
      const exit = {...cropRoom.exit, box: [40, 4, 20, 92], nextId: 'market', regions: [{
        outline: [[.41, .04], [.6, .04], [.59, .96], [.4, .96]],
      }]};
      const path = {id: 106, label: 'Path', box: [35, 44, 30, 13]};
      await load(page, {config: {scenes: [{...cropRoom, exit, targets: [path]}, config.scenes[2]]}});
      await launch(page);
      await expect(page.getByRole('button', {name: 'Next scene', exact: true})).toBeVisible();
      await expect.poll(() => log(page)).toContainEqual(['scene', [106]]);

      const tap = async (x, y) => {
        const point = await scenePoint(page, x, y);
        if (touch) await page.touchscreen.tap(point.x, point.y);
        else await page.mouse.click(point.x, point.y);
      };
      await tap(.37, .51);
      expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([['tap', 106]]);
      await tap(.50, .53);
      expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([['tap', 106]]);
      await expect(frame(page)).toHaveAttribute('data-scene-id', 'market', {timeout: 3000});
    });
  });
}

test('a thin object in a doorway cannot capture a tap on the path outside it', async ({page}) => {
  await page.setViewportSize({width: 1200, height: 800});
  await page.emulateMedia({reducedMotion: 'reduce'});
  const exit = {...cropRoom.exit, box: [45, 30, 20, 40], nextId: 'market'};
  const targets = [
    {id: 106, label: 'Path', box: [38, 40, 28, 25]},
    {id: 107, label: 'Branch through the doorway', box: [45.1, 44, 1, 13]},
  ];
  await load(page, {config: {scenes: [{...cropRoom, exit, targets}, config.scenes[2]]}});
  await launch(page);
  await expect.poll(() => log(page)).toContainEqual(['scene', [106, 107]]);

  const outside = await scenePoint(page, .445, .51);
  await page.mouse.click(outside.x, outside.y);
  expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([['tap', 106]]);

  const inside = await scenePoint(page, .455, .51);
  await page.mouse.click(inside.x, inside.y);
  expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([['tap', 106]]);
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'market');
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

test('a question never gives away its answer and a match celebrates', async ({ page }) => {
  await load(page);
  await launch(page);
  const bread = page.getByRole('button', { name: 'Bread' });
  await expect(bread).toBeVisible();
  await page.evaluate(() => window.__busyFeedback(3, 'question'));
  await expect(bread).not.toHaveAttribute('data-feedback');
  await page.evaluate(() => window.__busyFeedback(3, 'correction'));
  await expect(bread).not.toHaveAttribute('data-feedback');
  await expect(frame(page).locator('.ll-busy-celebration')).toHaveCount(0);
  await page.evaluate(() => window.__busyFeedback(3, 'match'));
  await expect(bread).toHaveAttribute('data-feedback', 'match');
  await expect(frame(page).locator('.ll-busy-glow--match')).toBeVisible();
  await expect(frame(page).locator('.ll-busy-celebration i')).toHaveCount(36);
});

test('tap and voice highlights fade in and out and replace the previous glow', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await load(page);
  await launch(page);

  const bread = page.getByRole('button', { name: 'Bread', exact: true });
  const glow = frame(page).locator('.ll-busy-glow');
  async function verifyFade() {
    const opacities = await glow.evaluate(layer => {
      const animation = layer.getAnimations()[0];
      animation.pause();
      const duration = animation.effect.getComputedTiming().activeDuration;
      return [0, .04, .5, .8, 1].map(fraction => {
        animation.currentTime = duration * fraction;
        return Number(getComputedStyle(layer).opacity);
      });
    });
    expect(opacities[0]).toBe(0);
    expect(opacities[1]).toBeGreaterThan(0);
    expect(opacities[1]).toBeLessThan(opacities[2]);
    expect(opacities[2]).toBe(1);
    expect(opacities[3]).toBeGreaterThan(0);
    expect(opacities[3]).toBeLessThan(opacities[2]);
    expect(opacities[4]).toBe(0);
  }

  await bread.press('Enter');
  await expect(bread).toHaveAttribute('data-feedback', 'tap');
  const firstGlow = await glow.elementHandle();
  await verifyFade();

  await page.evaluate(() => window.__busyFeedback(3, 'match'));
  await expect(bread).toHaveAttribute('data-feedback', 'match');
  await expect(glow).toHaveCount(1);
  expect(await firstGlow.evaluate(layer => layer.isConnected)).toBe(false);
  await verifyFade();

  await expect(glow).toHaveCount(0);
  await expect(bread).not.toHaveAttribute('data-feedback');
});

test('object outlines exclude open space and distinguish multiple instances of the same word', async ({ page }) => {
  await page.setViewportSize({ width: 1119, height: 630 });
  await load(page, { config: detailedSceneConfig });
  await launch(page);
  const loaves = page.getByRole('button', { name: 'Bread', exact: true });
  await expect(loaves).toHaveCount(2);
  await expect(loaves.first()).toHaveAttribute('fill-rule', 'evenodd');
  await expect(loaves.first()).toHaveCSS('stroke', 'none');
  for (const [x, y] of [[.20, .28], [.45, .51]]) {
    const point = await scenePoint(page, x, y);
    await page.mouse.click(point.x, point.y);
  }
  expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([]);

  const firstLoaf = await scenePoint(page, .29, .40);
  await page.mouse.click(firstLoaf.x, firstLoaf.y);
  await expect(loaves.first()).toHaveAttribute('data-feedback', 'tap');
  await expect(frame(page).locator('.ll-busy-glow')).toHaveCSS('pointer-events', 'none');
  await expect(loaves.last()).not.toHaveAttribute('data-feedback');

  await page.evaluate(() => { window.__busyTapFeedback = 'match'; });
  await loaves.last().focus();
  await page.keyboard.press('Space');
  await expect(loaves.first()).not.toHaveAttribute('data-feedback');
  await expect(loaves.last()).toHaveAttribute('data-feedback', 'match');
  expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([['tap', 3], ['tap', 3]]);

  await page.evaluate(() => window.__busyFeedback(3, 'match'));
  await expect(loaves.first()).toHaveAttribute('data-feedback', 'match');
  await expect(loaves.last()).toHaveAttribute('data-feedback', 'match');
  await expect(page.getByRole('button', { name: 'Cup' })).not.toHaveAttribute('data-feedback');
  await expect(frame(page).locator('.ll-busy-celebration i')).toHaveCount(72);
  expect((await log(page)).filter(([event]) => event === 'tap')).toHaveLength(2);

  await page.evaluate(() => { window.__busyTapFeedback = 'tap'; });
  for (const [x, y, id] of [[.76, .735, 4], [.81, .82, 5], [.75, .61, 6]]) {
    const point = await scenePoint(page, x, y);
    await page.mouse.click(point.x, point.y);
    expect((await log(page)).filter(([event]) => event === 'tap').at(-1)).toEqual(['tap', id]);
  }
  const openDoor = await scenePoint(page, .67, .35);
  await page.mouse.click(openDoor.x, openDoor.y);
  await expect(frame(page)).toHaveAttribute('data-scene-id', 'yard');
});

test('a wide crop retains the playable area and a tap highlights the visible pieces of one object', async ({ page }) => {
  await page.setViewportSize({ width: 900, height: 300 });
  await load(page, {
    config: {
      scenes: [{
        ...config.scenes[1],
        targets: [{
          ...words[2],
          regions: [
            { box: [20, 68, 20, 10], instance: 1 },
            { box: [58, 68, 20, 10], instance: 1 },
            { box: [38, 32, 20, 15] },
          ],
        }],
      }],
    },
  });
  await launch(page);
  const pieces = page.getByRole('button', { name: 'Bread', exact: true });
  await expect(pieces).toHaveCount(3);
  const bottom = await scenePoint(page, .70, .78);
  expect(bottom.y).toBeLessThanOrEqual(300);
  const point = await scenePoint(page, .70, .75);
  await page.mouse.click(point.x, point.y);
  await expect(pieces.nth(0)).toHaveAttribute('data-feedback', 'tap');
  await expect(pieces.nth(1)).toHaveAttribute('data-feedback', 'tap');
  await expect(pieces.nth(2)).not.toHaveAttribute('data-feedback');
  await expect(pieces.nth(0)).toHaveAttribute('tabindex', '0');
  await expect(pieces.nth(1)).toHaveAttribute('tabindex', '-1');
  await expect(pieces.nth(2)).toHaveAttribute('tabindex', '0');

  const gap = await scenePoint(page, .48, .75);
  await page.mouse.click(gap.x, gap.y);
  expect((await log(page)).filter(([kind]) => kind === 'tap')).toEqual([['tap', 3]]);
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
    target.dispatchEvent(new MouseEvent('click', { bubbles: true }));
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
  expect(events.filter(([kind]) => ['scene', 'cue'].includes(kind))).toEqual([
    ['scene', [3]], ['cue', 'transition'], ['scene', [1, 2]],
  ]);
  expect(events).not.toContainEqual(['tap', 3]);
});

test.describe('doorway focus indicators', () => {
  test.use({ hasTouch: true, viewport: { width: 1200, height: 800 } });

  for (const outlined of [false, true]) {
    test(`a ${outlined ? 'touch on an outlined' : 'click on a rectangular'} doorway only shows the keyboard outline when navigating by keyboard`, async ({ page }) => {
      const exit = { ...config.scenes[1].exit };
      if (outlined) {
        exit.regions = [{ outline: [[.63, .17], [.87, .17], [.87, .59], [.63, .59]] }];
      }
      await load(page, { config: { scenes: [config.scenes[0], { ...config.scenes[1], exit }] } });
      await launch(page);
      const door = page.getByRole('button', { name: exit.label });
      await expect(door).toBeVisible();
      const bread = page.getByRole('button', { name: 'Bread' });
      const ring = outlined ? door.locator('.ll-busy-exit-region') : door;
      const style = outlined ? 'stroke' : 'outline-style';
      const keyboardValue = outlined ? 'rgb(255, 255, 255)' : 'solid';
      await bread.press('Tab');
      await expect(door).toBeFocused();
      await expect(ring).toHaveCSS(style, keyboardValue);

      // A tap during narration leaves enough time to detect any stuck focus or vocabulary glow.
      await page.evaluate(() => { window.__busyNarrating = true; });
      const point = await scenePoint(page, .75, .38);
      if (outlined) await page.touchscreen.tap(point.x, point.y);
      else await page.mouse.click(point.x, point.y);
      await expect(frame(page)).toHaveAttribute('data-scene-id', 'kitchen');
      await expect(ring).toHaveCSS(style, 'none');
      if (!outlined) await expect(ring).toHaveCSS('box-shadow', 'none');
      await expect(frame(page).locator('.ll-busy-glow')).toHaveCount(0);

      await bread.press('Tab');
      await expect(door).toBeFocused();
      await expect(ring).toHaveCSS(style, keyboardValue);
      await page.evaluate(() => { window.__busyNarrating = false; });
      await door.press('Enter');
      await expect(frame(page)).toHaveAttribute('data-scene-id', 'yard');
    });
  }
});

for (const child of [false, true]) {
  test(`a ${child ? 'child' : 'standard'} profile hears one exit cue and advances immediately with reduced motion`, async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await load(page);
    await page.evaluate(child => {
      if (child) {
        window.LLToolsChildFeedback = { play(cue) { window.__busyLog.audio.push(['cue', cue]); return 180; } };
      }
      // The scene change cannot depend on playback completing or on a motion timer.
      window.__busyTransitionPending = new Promise(() => {});
    }, child);
    await launch(page);
    await expect(page.getByRole('button', { name: 'Go through the door' })).toBeVisible();
    const scenes = await page.evaluate(() => {
      const exit = document.querySelector('.ll-busy-exit');
      const frame = document.querySelector('.ll-busy-frame');
      window.__busyNarrating = true;
      exit.click();
      const whileNarrating = frame.dataset.sceneId;
      window.__busyNarrating = false;
      exit.click();
      exit.click();
      return [whileNarrating, frame.dataset.sceneId];
    });
    expect(scenes).toEqual(['kitchen', 'yard']);
    await expect(page.getByRole('button', { name: 'Take the lane' })).toBeVisible();
    const sounds = (await log(page)).filter(([kind]) => ['scene', 'cue'].includes(kind));
    expect(sounds).toEqual([['scene', [3]], ['cue', 'transition'], ['scene', [1, 2]]]);
    expect(await page.evaluate(() => window.__busyLog.animations)).toHaveLength(0);
  });
}

test('reduced motion keeps steady highlights, and visibility restores the idle activity', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await load(page);
  await launch(page);
  const bread = page.getByRole('button', { name: 'Bread' });
  await expect(bread).toBeVisible();
  await bread.press('Enter');
  const tapGlow = frame(page).locator('.ll-busy-glow--tap');
  await expect(tapGlow).toHaveCSS('opacity', '1');
  expect(await tapGlow.evaluate(layer => layer.getAnimations().length)).toBe(0);
  await page.evaluate(() => window.__busyFeedback(3, 'match'));
  await expect(bread).toHaveAttribute('data-feedback', 'match');
  const matchGlow = frame(page).locator('.ll-busy-glow--match');
  await expect(matchGlow).toHaveCSS('opacity', '1');
  expect(await matchGlow.evaluate(layer => layer.getAnimations().length)).toBe(0);
  await expect(frame(page).locator('.ll-busy-celebration')).toHaveCount(0);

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

test('native fullscreen locks phone landscape and releases it on close or browser exit', async ({ browser, browserName }) => {
  const page = await phonePage(browser, browserName);
  try {
    await load(page, { fullscreen: 'native' });
    await launch(page);
    const dialog = page.getByRole('dialog', { name: 'Busy Pictures' });
    await expect.poll(async () => (await presentationLog(page)).map(([event]) => event)).toEqual(['request', 'lock']);
    const [request, lock] = await presentationLog(page);
    expect(request[2]).toBe('hide');
    if (browserName === 'chromium') expect(request[1]).toBe(true);
    expect(lock).toEqual(['lock', 'landscape']);
    expect(await page.evaluate(() => document.fullscreenElement?.contains(document.querySelector('.ll-busy-dialog')))).toBe(true);
    await page.setViewportSize({ width: 844, height: 390 });
    const art = frame(page);
    await expect.poll(() => art.boundingBox()).toEqual({ x: 0, y: 0, width: 844, height: 390 });
    await close(page);
    await expect.poll(async () => (await presentationLog(page)).map(([event]) => event)).toEqual(['request', 'lock', 'unlock', 'exit']);
    expect(await page.evaluate(() => document.fullscreenElement)).toBeNull();
    await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();

    await page.setViewportSize({ width: 390, height: 844 });
    await launch(page);
    await expect.poll(async () => (await presentationLog(page)).at(-1)).toEqual(['lock', 'landscape']);
    await page.evaluate(() => window.__busyExitFullscreen());
    await expect.poll(async () => (await presentationLog(page)).at(-1)).toEqual(['unlock']);
    await expect(dialog).toBeVisible();
    await expect.poll(() => art.evaluate(node => [node.clientWidth, node.clientHeight])).toEqual([844, 390]);
    await dialog.getByRole('button', { name: 'Cat' }).tap();
    await expect.poll(() => log(page)).toContainEqual(['tap', 1]);
    await close(page);
    expect((await presentationLog(page)).map(([event]) => event)).toEqual([
      'request', 'lock', 'unlock', 'exit', 'request', 'lock', 'unlock',
    ]);
  } finally {
    await page.close();
  }
});

test('phone portrait uses CSS rotation if the native orientation lock is denied', async ({ browser, browserName }) => {
  const page = await phonePage(browser, browserName);
  try {
    await load(page, { fullscreen: 'native', rejectLock: true });
    await launch(page);
    await expect.poll(async () => (await presentationLog(page)).at(-1)).toEqual(['lock', 'landscape']);
    await expect.poll(() => frame(page).evaluate(node => [node.clientWidth, node.clientHeight])).toEqual([844, 390]);
    await page.getByRole('button', { name: 'Bread' }).tap();
    await expect.poll(() => log(page)).toContainEqual(['tap', 3]);
    await close(page);
    expect((await presentationLog(page)).map(([event]) => event)).toEqual(['request', 'lock', 'exit']);
  } finally {
    await page.close();
  }
});

test('phone portrait rotates the picture without native APIs and restores focus on close', async ({ browser, browserName }) => {
  const page = await phonePage(browser, browserName);
  try {
    await load(page, { config: detailedSceneConfig });
    await launch(page);
    const art = page.locator('.ll-busy-frame');
    await expect.poll(() => art.evaluate(node => [node.clientWidth, node.clientHeight])).toEqual([844, 390]);
    const box = await art.boundingBox();
    expect(Math.round(box.width)).toBe(390);
    expect(Math.round(box.height)).toBe(844);
    const hole = await scenePoint(page, .2, .28);
    await page.touchscreen.tap(hole.x, hole.y);
    expect((await log(page)).filter(([event]) => event === 'tap')).toEqual([]);
    const loaf = await scenePoint(page, .29, .40);
    await page.touchscreen.tap(loaf.x, loaf.y);
    await expect.poll(() => log(page)).toContainEqual(['tap', 3]);
    const loaves = page.getByRole('button', { name: 'Bread', exact: true });
    await expect(loaves.first()).toHaveAttribute('data-feedback', 'tap');
    await expect(loaves.last()).not.toHaveAttribute('data-feedback');
    await page.setViewportSize({ width: 844, height: 390 });
    await expect.poll(() => art.evaluate(node => [node.clientWidth, node.clientHeight])).toEqual([844, 390]);
    await expect.poll(() => art.boundingBox()).toEqual({ x: 0, y: 0, width: 844, height: 390 });
    const secondLoaf = await scenePoint(page, .55, .73);
    await page.touchscreen.tap(secondLoaf.x, secondLoaf.y);
    await expect(loaves.last()).toHaveAttribute('data-feedback', 'tap');
    await expect(loaves.first()).not.toHaveAttribute('data-feedback');
    await page.getByRole('button', { name: 'Go through the door' }).tap();
    await expect(frame(page)).toHaveAttribute('data-scene-id', 'yard');
    await page.getByRole('button', { name: 'Cat' }).tap();
    await expect.poll(() => log(page)).toContainEqual(['tap', 1]);
    await page.getByRole('button', { name: 'Close', exact: true }).tap();
    await expect(page.getByRole('dialog', { name: 'Busy Pictures' })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Play Busy Pictures' })).toBeFocused();
    expect(await page.evaluate(() => window.__busyLog.presentation)).toEqual([]);
  } finally {
    await page.close();
  }
});

for (const touch of [false, true]) {
  test.describe('thin objects on ' + (touch ? 'a rotated phone' : 'desktop'), () => {
    test.use({hasTouch: touch, viewport: touch ? {width: 390, height: 844} : {width: 1200, height: 800}});
    test('resolves a close tap to the foreground silhouette and leaves direct hits and holes alone', async ({page}) => {
      const targets = [
        {id: 31, label: 'Table', acceptedAnswerRegions: [[32, 0, 0]], regions: [{
          outline: [[.10,.22],[.90,.22],[.90,.77],[.10,.77]],
          holes: [[[.306,.406],[.465,.406],[.465,.42],[.306,.42]]], // Cutout around the pencil.
        }]},
        {id: 32, label: 'Pencil', box: [31, 41, 15, .4]},
        {id: 33, label: 'Brush', box: [31, 45, 15, .4]},
        {id: 34, label: 'Cup', box: [47, 40, 5, 7]},
        {id: 35, label: 'Swing', regions: [{outline: [
          [.59, .28], [.594, .28], [.594, .53], [.72, .53], [.72, .64], [.59, .64],
        ]}]},
        {id: 36, label: 'Thin frame', regions: [{
          outline: [[.28,.57],[.39,.57],[.39,.67],[.28,.67]],
          holes: [[[.284,.574],[.386,.574],[.386,.666],[.284,.666]]],
        }]},
      ];
      await load(page, {config: {scenes: [{...config.scenes[1], exit: undefined, targets}]}});
      await launch(page);
      await expect.poll(() => log(page)).toContainEqual(['scene', targets.map(t => t.id)]);
      const tap = async (x, y, dx = 0, dy = 0) => {
        const point = await scenePoint(page, x, y);
        if (touch) await page.touchscreen.tap(point.x - dy, point.y + dx);
        else await page.mouse.click(point.x + dx, point.y + dy);
        return (await log(page)).filter(([kind]) => kind === 'tap').at(-1);
      };
      // Offsets are measured in displayed CSS pixels along the image axes.
      expect(await tap(.38, .41, 0, touch ? -16 : -8)).toEqual(['tap', 32]);
      expect(await tap(.38, .45, 0, -5)).toEqual(['tap', 33]); // Closest of the two thin objects.
      expect(await tap(.47, .425, 1)).toEqual(['tap', 34]); // Exact neighboring cup.
      expect(await tap(.59, .40, touch ? -15 : -8)).toEqual(['tap', 35]); // Next to a swing rope.
      expect(await tap(.284, .62, 3)).toEqual(['tap', 31]); // Inside the authored hole.
      expect(await tap(.38, .41, 0, touch ? -35 : -25)).toEqual(['tap', 31]);
      expect(await tap(.60, .72)).toEqual(['tap', 31]);
    });

    test('ignores authored inactive areas even beside a thin target', async ({page}) => {
      const targets = [
        {id: 31, label: 'Bookcase', regions: [{
          outline: [[.10,.22],[.90,.22],[.90,.77],[.10,.77]],
          holes: [[[.306,.39],[.465,.39],[.465,.41],[.306,.41]]],
        }]},
        {id: 32, label: 'Book', box: [31, 41, 15, .4]},
      ];
      const inactiveRegions = [{outline: [[.306,.39],[.465,.39],[.465,.41],[.306,.41]]}];
      const yard = {...config.scenes[0], targets, inactiveRegions,
        exit: {box: [41, 39, 3, 2], label: 'Exit', nextId: 'kitchen'}};
      await load(page, {config: {scenes: [yard, {...config.scenes[1], learnedCount: 0}]}});
      await launch(page);
      await expect.poll(() => log(page)).toContainEqual(['scene', targets.map(target => target.id)]);
      const tap = async (x, y, offset = 0) => {
        const point = await scenePoint(page, x, y);
        if (touch) await page.touchscreen.tap(point.x - offset, point.y);
        else await page.mouse.click(point.x, point.y + offset);
      };

      await tap(.38, .41, -8);
      expect((await log(page)).filter(([kind]) => kind === 'tap')).toEqual([]);
      await tap(.52, .60);
      expect((await log(page)).filter(([kind]) => kind === 'tap')).toEqual([['tap', 31]]);
      await tap(.38, .412);
      expect((await log(page)).filter(([kind]) => kind === 'tap')).toEqual([['tap', 31], ['tap', 32]]);
      await tap(.425, .40);
      await expect(page.locator('.ll-busy-frame')).toHaveAttribute('data-scene-id', 'kitchen');
    });
  });
}
