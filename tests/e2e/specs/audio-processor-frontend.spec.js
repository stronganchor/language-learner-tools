const { test, expect } = require('@playwright/test');
const path = require('path');

const assets = path.resolve(__dirname, '../../..');

test.use({ hasTouch: true });

function queuePanel(tab, active = false) {
  return `
    <div class="ll-recordings-list ${active ? 'is-active' : ''}" data-tab="${tab}" data-page="1" data-cursor="" data-loaded="false">
      <div class="ll-queue-status is-loading">
        <span class="ll-queue-status-text"></span>
        <button class="ll-queue-retry" type="button" hidden>Retry</button>
      </div>
      <div class="ll-queue-items"></div>
      <div class="ll-queue-pagination" hidden>
        <button class="ll-queue-page-previous" type="button">Previous</button>
        <span class="ll-queue-page-label"></span>
        <button class="ll-queue-page-next" type="button">Next</button>
      </div>
    </div>`;
}

async function mountProcessor(page, {
  workTab = 'queue',
  blockFirstPlay = false,
  interruptFirstSave = true,
} = {}) {
  await page.setViewportSize({ width: 360, height: 780 });
  await page.route('https://audio-processor.test/**', route => route.fulfill({ body: '<!doctype html>' }));
  await page.goto('https://audio-processor.test/bingol-merkez/settings/?ll_wordset_tool=audio-processor');
  await page.setContent(`
    <main style="min-height: 160vh"><button>Word Set Tools</button></main>
    <dialog id="ll-audio-processor-dialog" class="ll-audio-processor-wrap ll-audio-processor-frontend"
        aria-labelledby="ll-audio-processor-title" aria-busy="false">
      <div class="ll-audio-processor-frontend__layout">
        <header class="ll-audio-processor-frontend__header">
          <h2 id="ll-audio-processor-title">Audio Processor</h2>
          <a class="ll-audio-processor-frontend__close" data-ll-audio-processor-close href="../" aria-label="Close">×</a>
        </header>
        <div class="ll-audio-processor-frontend__tools">
          <div class="ll-audio-processor-tabs" role="tablist" aria-label="Recordings" data-initial-tab="queue" data-auto-select-work="true">
            <button class="ll-audio-processor-tab is-active" role="tab" data-tab="queue">Queue</button>
            <button class="ll-audio-processor-tab" role="tab" data-tab="duplicates">Duplicates</button>
            <button class="ll-audio-processor-tab" role="tab" data-tab="reprocess">Reprocess</button>
          </div>
          <details class="ll-audio-processor-frontend__options">
            <summary>Processing Options</summary>
            <div class="ll-processing-options">
              <input type="checkbox" id="ll-enable-trim" checked>
              <input type="checkbox" id="ll-enable-noise">
              <input type="checkbox" id="ll-enable-loudness">
            </div>
          </details>
        </div>
        <div class="ll-audio-processor-frontend__body">
          <div id="ll-processor-status" class="ll-processor-status" style="display:none">
            <div class="ll-progress-fill"></div><span class="ll-status-text"></span>
          </div>
          <p id="ll-delete-status" class="screen-reader-text" role="status"></p>
          ${queuePanel('queue', true)}
          ${queuePanel('duplicates')}
          ${queuePanel('reprocess')}
          <div id="ll-review-interface" class="ll-review-interface">
            <p id="ll-save-status" class="ll-review-save-status" role="status"></p>
            <div id="ll-review-files-container"></div>
            <div class="ll-review-actions">
              <button id="ll-save-all" type="button" class="ll-btn-save-all">Save and continue</button>
            </div>
          </div>
        </div>
      </div>
    </dialog>
  `);

  await page.addStyleTag({ path: path.join(assets, 'css/language-learner-tools.css') });
  await page.addStyleTag({ path: path.join(assets, 'css/audio-processor.css') });
  await page.evaluate(({ workTab, blockFirstPlay, interruptFirstSave }) => {
    class AudioBufferFixture {
      constructor(length, sampleRate, withSignal = false) {
        this.length = length;
        this.sampleRate = sampleRate;
        this.duration = length / sampleRate;
        this.numberOfChannels = 1;
        this.samples = new Float32Array(length);
        if (withSignal) {
          for (let index = 2000; index < 8000; index++) {
            this.samples[index] = index % 2 === 0 ? 0.45 : -0.45;
          }
        }
      }
      getChannelData() { return this.samples; }
    }
    const AudioContextFixture = class {
      decodeAudioData() { return Promise.resolve(new AudioBufferFixture(10000, 1000, true)); }
      createBuffer(channels, length, sampleRate) { return new AudioBufferFixture(length, sampleRate); }
    };
    window.AudioContext = AudioContextFixture;
    window.webkitAudioContext = AudioContextFixture;
    window.llAudioProcessor = {
      ajaxUrl: '/wp-admin/admin-ajax.php',
      nonce: 'frontend-test-nonce',
      frontendWordsetId: 78,
      recordings: [],
      recordingTypes: [],
      recordingTypeIcons: {},
      i18n: {},
    };
    window.processorCalls = { queue: [], save: [], play: [] };
    HTMLMediaElement.prototype.play = function () {
      const reviewFile = this.closest('.ll-review-file');
      window.processorCalls.play.push({
        id: Number(reviewFile?.dataset.postId),
        original: this.classList.contains('ll-frontend-original-audio'),
      });
      if (blockFirstPlay && window.processorCalls.play.length === 1) {
        return Promise.reject(new DOMException('Autoplay blocked', 'NotAllowedError'));
      }
      return Promise.resolve().then(() => this.dispatchEvent(new Event('play')));
    };

    const saved = new Set();
    const recordings = [
      { id: 101, title: 'First recording', wordText: 'First recording', translationText: 'Birinci', parentWordId: 501 },
      { id: 102, title: 'Second recording', wordText: 'Second recording', translationText: 'İkinci', parentWordId: 502 },
    ].map(recording => ({
      ...recording,
      audioUrl: '/fake-audio.wav',
      saveBase: 'b'.repeat(64),
      categories: ['Test'],
      wordsets: [],
    }));
    window.fetch = async (url, options) => {
      if (url === '/fake-audio.wav') {
        return new Response(new Uint8Array(16));
      }
      const params = options.body instanceof FormData ? options.body : new URLSearchParams(options.body);
      const wordset = params.get('wordset_id');
      if (params.get('action') === 'll_save_processed_audio') {
        const id = Number(params.get('post_id'));
        const token = params.get('save_request_id');
        const audio = params.get('audio');
        window.processorCalls.save.push({
          id, token, wordset, trimStart: Number(params.get('trim_start')), trimEnd: Number(params.get('trim_end')),
          audioSize: audio instanceof Blob ? audio.size : 0,
          audioBytes: audio instanceof Blob
            ? Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', await audio.arrayBuffer())))
            : [],
        });
        const isFirstSave = !saved.has(id);
        saved.add(id);
        if (interruptFirstSave && isFirstSave) {
          return new Response('<html>Connection interrupted</html>', { status: 503 });
        }
        return Response.json({ success: true, data: {
          audio_post_id: id, save_request_id: token, file_path: '/uploads/processed.wav',
        } });
      }

      const tab = params.get('tab');
      const page = Number(params.get('page'));
      const cursor = params.get('cursor') || '';
      window.processorCalls.queue.push({ tab, page, cursor, wordset });
      let queue = [];
      if (tab === workTab) {
        queue = tab === 'reprocess' ? recordings.slice(0, 1) : recordings.filter(recording => !saved.has(recording.id));
      }
      const index = cursor && queue.some(recording => recording.id === Number(cursor)) ? 1 : 0;
      const current = queue[index];
      return Response.json({ success: true, data: {
        tab, page, perPage: 1, hasMore: queue.length > index + 1,
        nextCursor: current ? String(current.id) : '',
        knownCount: queue.length,
        recordings: current ? [current] : [],
        html: current ? '<div class="ll-recording-item" data-id="' + current.id + '">' +
          '<h3>' + current.title + '</h3><audio controls></audio></div>' : '',
      } });
    };
  }, { workTab, blockFirstPlay, interruptFirstSave });
  await page.addScriptTag({ path: path.join(assets, 'js/audio-processor.js') });
  await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true })));
}

async function expectFirstTrimEditor(page) {
  const dialog = page.getByRole('dialog', { name: 'Audio Processor' });
  await expect(dialog).toBeVisible();
  expect(await dialog.evaluate(element => element.matches(':modal'))).toBe(true);
  const review = dialog.locator('.ll-review-file');
  await expect(review).toHaveCount(1);
  await expect(review).toHaveAttribute('data-post-id', '101');
  await expect(review).toContainText('Birinci');
  await expect(review.getByRole('slider', { name: 'Trim start' })).toBeVisible();
  await expect(review.getByRole('slider', { name: 'Trim end' })).toBeVisible();
  return review;
}

async function expectDialogFillsViewport(dialog, { width, height }) {
  await expect.poll(async () => {
    const { x, y, width: dialogWidth, height: dialogHeight } = await dialog.boundingBox();
    return Math.abs(x) <= 1 && Math.abs(y) <= 1
      && Math.abs(dialogWidth - width) <= 1 && Math.abs(dialogHeight - height) <= 1;
  }).toBe(true);
}

const getPlaybackAttempts = page => page.evaluate(() => window.processorCalls.play);

test('the mobile trim editor opens directly, plays once, and keeps the recording until its save is confirmed', async ({ page, browserName }) => {
  await mountProcessor(page);
  const review = await expectFirstTrimEditor(page);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, original: true }]);

  const dialog = page.getByRole('dialog');
  await expectDialogFillsViewport(dialog, { width: 360, height: 780 });
  const body = dialog.locator('.ll-audio-processor-frontend__body');
  await expect.poll(() => body.evaluate(element =>
    element.scrollHeight <= element.clientHeight + 1 && element.scrollWidth <= element.clientWidth + 1
  )).toBe(true);
  const waveform = await review.locator('.ll-waveform-container').boundingBox();
  expect(waveform.width).toBeGreaterThan(280);
  expect(waveform.height).toBeGreaterThan(140);

  const start = review.getByRole('slider', { name: 'Trim start' });
  const originalPosition = Number(await start.getAttribute('aria-valuenow'));
  const handle = await start.boundingBox();
  expect(handle.width).toBeGreaterThanOrEqual(40);
  expect(await page.locator('body').evaluate(body => body.scrollWidth)).toBeLessThanOrEqual(360);
  const x = Math.round(handle.x + handle.width / 2);
  const y = Math.round(handle.y + handle.height / 2);
  if (browserName === 'chromium') {
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] });
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x + 22, y }] });
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  } else {
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x + 22, y, { steps: 3 });
    await page.mouse.up();
  }
  await expect.poll(async () => Number(await start.getAttribute('aria-valuenow'))).toBeGreaterThan(originalPosition);
  const draggedPosition = Number(await start.getAttribute('aria-valuenow'));
  await start.press('ArrowRight');
  await expect.poll(async () => Number(await start.getAttribute('aria-valuenow'))).toBeGreaterThan(draggedPosition);

  const end = review.getByRole('slider', { name: 'Trim end' });
  const originalEnd = Number(await end.getAttribute('aria-valuenow'));
  await end.press('ArrowLeft');
  await expect.poll(async () => Number(await end.getAttribute('aria-valuenow'))).toBeLessThan(originalEnd);

  const save = page.locator('#ll-save-all');
  await save.click();
  await expect(review).toHaveAttribute('data-post-id', '101');
  await expect(review.locator('.ll-review-save-error')).toBeVisible();
  expect(await getPlaybackAttempts(page)).toEqual([{ id: 101, original: true }]);
  await expect(save).toBeEnabled();
  await save.click();
  await expect(review).toHaveCount(1);
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect(review.getByRole('slider', { name: 'Trim start' })).toBeVisible();
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([
    { id: 101, original: true },
    { id: 102, original: true },
  ]);

  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.queue.every(call => call.wordset === '78')).toBe(true);
  expect(calls.save).toHaveLength(2);
  expect(calls.save[0]).toEqual(calls.save[1]);
  expect(calls.save[0]).toMatchObject({ id: 101, wordset: '78' });
  expect(calls.save[0].token).toMatch(/^[a-f0-9]{32}$/);
  expect(calls.save[0].trimStart).toBeGreaterThan(draggedPosition);
  expect(calls.save[0].trimEnd).toBeLessThan(originalEnd);
  expect(calls.save[0].audioSize).toBeGreaterThan(0);
});

test('the original recording can be replayed if the browser blocks autoplay', async ({ page }) => {
  await mountProcessor(page, { blockFirstPlay: true });
  const review = await expectFirstTrimEditor(page);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, original: true }]);
  await review.locator('.ll-frontend-replay-original').click();
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([
    { id: 101, original: true },
    { id: 101, original: true },
  ]);

  await page.setViewportSize({ width: 800, height: 400 });
  const dialog = page.getByRole('dialog');
  await expectDialogFillsViewport(dialog, { width: 800, height: 400 });
  await expect.poll(() => dialog.locator('.ll-audio-processor-frontend__body')
    .evaluate(element => element.scrollHeight <= element.clientHeight + 1)).toBe(true);

  await page.setViewportSize({ width: 700, height: 330 });
  await expectDialogFillsViewport(dialog, { width: 700, height: 330 });
  await page.locator('#ll-save-all').scrollIntoViewIfNeeded();
  await expect(page.locator('#ll-save-all')).toBeInViewport();
  expect(await getPlaybackAttempts(page)).toHaveLength(2);
});

test('the default entry finds duplicates when the new-recording queue is empty', async ({ page }) => {
  await mountProcessor(page, { workTab: 'duplicates' });
  await expect(page.locator('.ll-audio-processor-tab.is-active')).toHaveAttribute('data-tab', 'duplicates');
  await expectFirstTrimEditor(page);
  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.queue.map(call => call.tab)).toEqual(['queue', 'duplicates']);
  expect(calls.save).toEqual([]);
});

test('saving the last Reprocess recording returns to Queue without replaying it', async ({ page }) => {
  await mountProcessor(page, { workTab: 'reprocess', interruptFirstSave: false });
  const dialog = page.getByRole('dialog', { name: 'Audio Processor' });
  await dialog.getByRole('tab', { name: 'Reprocess' }).click();
  const review = await expectFirstTrimEditor(page);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, original: true }]);

  await dialog.getByRole('button', { name: 'Save and continue' }).click();
  await expect(dialog.locator('.ll-audio-processor-tab.is-active')).toHaveAttribute('data-tab', 'queue');
  await expect(review).toHaveCount(0);
  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.save.map(call => call.id)).toEqual([101]);
  expect(calls.queue.filter(call => call.tab === 'reprocess')).toHaveLength(1);
  expect(calls.play).toEqual([{ id: 101, original: true }]);

  await dialog.getByRole('tab', { name: 'Reprocess' }).click();
  await expectFirstTrimEditor(page);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([
    { id: 101, original: true },
    { id: 101, original: true },
  ]);
  expect(await page.evaluate(() => window.processorCalls.queue.filter(call => call.tab === 'reprocess').length)).toBe(2);
});
