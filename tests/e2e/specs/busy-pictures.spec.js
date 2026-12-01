const { test, expect } = require('@playwright/test');
const path = require('node:path');

const origin = 'https://busy-pictures.test';
const root = path.resolve(__dirname, '../../..');
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jQ1sAAAAASUVORK5CYII=', 'base64');

const words = [
  { id: 1, title: 'Pısing', label: 'Cat', box: [10, 10, 30, 30] },
  { id: 2, title: 'Munga', label: 'Cow', box: [60, 20, 30, 40] },
  { id: 3, title: 'Nun', label: 'Bread', box: [15, 20, 40, 40] },
];
for (const word of words) {
  word.audioUrl = origin + '/audio/' + word.id + '.mp3';
  word.recording_ipa = 'test';
}

const config = {
  rotationKey: '77.profile-a',
  scenes: [
    { id: 'yard', title: 'Farmyard', imageUrl: origin + '/yard.png', width: 600, height: 400, targets: words.slice(0, 2), learnedCount: 1 },
    { id: 'kitchen', title: 'Kitchen', imageUrl: origin + '/kitchen.png', width: 600, height: 400, targets: [words[2]], learnedCount: 2 },
    { id: 'market', title: 'Market', imageUrl: origin + '/market.png', width: 600, height: 400, targets: [words[2]], learnedCount: 0 },
  ],
  text: {
    title: 'Busy Pictures', close: 'Close', scenes: 'Choose a scene', previous: 'Previous scene', next: 'Next scene',
    replay: 'Replay', listen: 'Tap a picture to hear its word.', say: 'Say a word', stop: 'Stop', download: 'Enable speaking (%s)',
    downloadWithoutSize: 'Enable speaking', downloading: 'Downloading…', preparing: 'Preparing the speech model…',
    permission: 'Waiting for microphone permission…', recording: 'Say one word, then stop.', recognizing: 'Listening for a match…',
    matched: 'Good! %s', noMatch: 'Try a word you see.', microphoneUnavailable: 'Microphone unavailable. You can tap.',
    modelUnavailable: 'Speaking is unavailable.', loading: 'Loading picture…', imageFailed: 'Could not load the picture.',
    tryAgain: 'Try again', audioFailed: 'Tap Replay to hear the word.',
  },
};

async function load(page, options = {}) {
  await page.route(origin + '/**', async route => {
    if (route.request().resourceType() === 'image') {
      await route.fulfill({ contentType: 'image/png', body: png });
    } else {
      await route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><body><main class="ll-wordset-games-page"><button data-ll-busy-pictures-open>Play Busy Pictures</button></main></body></html>' });
    }
  });
  await page.goto(origin);
  await page.evaluate(({ config, options }) => {
    window.llToolsBusyPictures = { ...config, ...options.config };
    window.__busyLog = { plays: [], pauses: 0, prepares: [], matches: [], released: 0 };
    window.Audio = class {
      play() {
        if (!this.src.startsWith('data:audio/')) window.__busyLog.plays.push(this.src);
        return Promise.resolve();
      }
      pause() { window.__busyLog.pauses += 1; }
      removeAttribute() { this.src = ''; }
      load() {}
    };
    window.MediaRecorder = class extends EventTarget {
      state = 'inactive';
      mimeType = 'audio/webm';
      start() { this.state = 'recording'; }
      stop() {
        this.state = 'inactive';
        queueMicrotask(() => {
          const data = new Event('dataavailable');
          data.data = new Blob(['test'], { type: this.mimeType });
          this.dispatchEvent(data);
          this.dispatchEvent(new Event('stop'));
        });
      }
    };
    Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: {
      async getUserMedia() {
        if (options.denied) throw new Error('Microphone denied');
        return { getTracks: () => [{ stop: () => window.__busyLog.released++ }] };
      },
    } });
    if (options.speech) {
      window.LLToolsBusyPicturesSpeech = {
        availability: async () => ({ state: options.speech, downloadBytes: 56000000 }),
        prepare: async (progress, settings) => {
          window.__busyLog.prepares.push(settings?.download === true);
          progress?.(0.5);
        },
        match: async (_blob, targets, { signal }) => {
          window.__busyLog.matches.push({ ids: targets.map(item => item.id), signal });
          return new Promise(resolve => {
            window.__busyCompleteMatch = id => resolve({ id, grade: 'exact' });
          });
        },
      };
    }
  }, { config, options });
  await page.addStyleTag({ path: path.join(root, 'css/busy-pictures.css') });
  await page.addScriptTag({ path: path.join(root, 'js/busy-pictures.js') });
}

const open = page => page.getByRole('button', {name: 'Play Busy Pictures'}).click();
const scene = page => page.locator('.ll-busy-frame');
const close = page => page.getByRole('button', {name: 'Close', exact: true}).click();

test('shows scene controls and plays, replays, and pauses hotspot audio on mobile', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await load(page);
  await open(page);
  const dialog = page.getByRole('dialog', {name: 'Busy Pictures'});
  await expect(dialog).toBeVisible();
  await expect(scene(page)).toHaveAttribute('data-scene-id', 'kitchen');
  await dialog.getByRole('combobox', {name: 'Choose a scene'}).selectOption('yard');
  const card = dialog.getByRole('button', {name: 'Cat'});
  await expect(card).toBeVisible();
  const area = await card.boundingBox();
  const frame = await scene(page).boundingBox();
  expect(Math.round(area.width)).toBe(Math.round(frame.width * 0.3));
  expect(Math.round(area.x)).toBe(Math.round(frame.x + frame.width * 0.1));
  await card.focus();
  await page.keyboard.press('Enter');
  await expect(dialog.getByRole('status')).toHaveText('Pısing');
  await expect(card).toHaveClass(/is-selected/);
  await dialog.getByRole('button', {name: 'Replay'}).click();
  expect(await page.evaluate(() => window.__busyLog.plays)).toEqual([words[0].audioUrl, words[0].audioUrl]);
  await dialog.getByRole('button', {name: 'Next scene'}).click();
  await expect(dialog.getByRole('button', {name: 'Replay'})).toBeDisabled();
  expect(await page.evaluate(() => window.__busyLog.pauses)).toBeGreaterThan(2);
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(page.getByRole('button', {name: 'Play Busy Pictures'})).toBeFocused();
});

test('starts with the most familiar remaining scene and persists launch rotation per profile', async ({ page }) => {
  await load(page);
  for (const firstScene of ['kitchen', 'yard']) {
    await open(page);
    await expect(scene(page)).toHaveAttribute('data-scene-id', firstScene);
    await close(page);
  }
  await load(page);
  await open(page);
  await expect(scene(page)).toHaveAttribute('data-scene-id', 'market');
  await close(page);
  await open(page);
  await expect(scene(page)).toHaveAttribute('data-scene-id', 'kitchen');
  await close(page);
  await load(page, {config: {rotationKey: '77.profile-b'}});
  await open(page);
  await expect(scene(page)).toHaveAttribute('data-scene-id', 'kitchen');
});

test('requires download consent and plays only recognized words from the active scene', async ({ page }) => {
  await load(page, { speech: 'download' });
  await open(page);
  const dialog = page.getByRole('dialog');
  const download = dialog.getByRole('button', {name: 'Enable speaking (56 MB)'});
  await expect(download).toBeVisible();
  expect(await page.evaluate(() => window.__busyLog.prepares)).toEqual([]);
  await download.click();
  await dialog.getByRole('combobox').selectOption('yard');
  await dialog.getByRole('button', {name: 'Say a word'}).click();
  await dialog.getByRole('button', {name: 'Stop', exact: true}).click();
  await expect.poll(() => page.evaluate(() => window.__busyLog.matches.map(entry => entry.ids))).toEqual([[1, 2]]);
  await page.evaluate(() => window.__busyCompleteMatch(2));
  await expect(dialog.getByRole('status')).toHaveText('Good! Munga');
  await expect(dialog.getByRole('button', {name: 'Cow'})).toHaveClass(/is-matched/);
  expect(await page.evaluate(() => window.__busyLog.plays)).toEqual([words[1].audioUrl]);
  expect(await page.evaluate(() => window.__busyLog.prepares)).toEqual([true, false]);

  await dialog.getByRole('button', {name: 'Say a word'}).click();
  await dialog.getByRole('button', {name: 'Stop', exact: true}).click();
  await expect.poll(() => page.evaluate(() => window.__busyLog.matches.length)).toBe(2);
  await page.evaluate(() => window.__busyCompleteMatch(3));
  await expect(dialog.getByRole('status')).toHaveText(config.text.noMatch);
  expect(await page.evaluate(() => window.__busyLog.plays)).toEqual([words[1].audioUrl]);
});

test('ignores stale recognition after changing scenes and keeps touch playback', async ({ page }) => {
  await load(page, { speech: 'ready' });
  await open(page);
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('button', {name: 'Say a word'}).click();
  await dialog.getByRole('button', {name: 'Stop', exact: true}).click();
  await expect.poll(() => page.evaluate(() => window.__busyLog.matches.length)).toBe(1);
  await dialog.getByRole('combobox').selectOption('yard');
  await page.evaluate(() => window.__busyCompleteMatch(3));
  expect(await page.evaluate(() => window.__busyLog.matches[0].signal.aborted)).toBe(true);
  expect(await page.evaluate(() => window.__busyLog.plays)).toEqual([]);
  await dialog.getByRole('button', {name: 'Cat'}).click();
  await expect(dialog.getByRole('status')).toHaveText('Pısing');
  expect(await page.evaluate(() => window.__busyLog.released)).toBeGreaterThan(0);
});

test('mic denial keeps the active scene available by touch', async ({ page }) => {
  await load(page, { speech: 'ready', denied: true });
  await open(page);
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('button', {name: 'Say a word'}).click();
  await expect(dialog.getByRole('status')).toHaveText(config.text.microphoneUnavailable);
  await dialog.getByRole('button', {name: 'Bread'}).click();
  await expect(dialog.getByRole('status')).toHaveText('Nun');
});
