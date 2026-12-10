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

async function mountProcessor(page, workTab = 'queue') {
  await page.setViewportSize({ width: 360, height: 780 });
  await page.route('https://audio-processor.test/**', route => route.fulfill({ body: '<!doctype html>' }));
  await page.goto('https://audio-processor.test/bingol-merkez/settings/?ll_wordset_tool=audio-processor');
  await page.setContent(`
    <main class="ll-audio-processor-wrap ll-audio-processor-frontend">
      <div class="ll-processing-options">
        <input type="checkbox" id="ll-enable-trim" checked>
        <input type="checkbox" id="ll-enable-noise" checked>
        <input type="checkbox" id="ll-enable-loudness" checked>
      </div>
      <div id="ll-processor-status" style="display:none">
        <div class="ll-progress-fill"></div><span class="ll-status-text"></span>
      </div>
      <p id="ll-delete-status" role="status"></p>
      <div class="ll-audio-processor-tabs" data-initial-tab="queue" data-auto-select-work="true">
        <button class="ll-audio-processor-tab is-active" data-tab="queue">Queue</button>
        <button class="ll-audio-processor-tab" data-tab="duplicates">Duplicates</button>
        <button class="ll-audio-processor-tab" data-tab="reprocess">Reprocess</button>
      </div>
      ${queuePanel('queue', true)}
      ${queuePanel('duplicates')}
      ${queuePanel('reprocess')}
      <div id="ll-review-interface" class="ll-review-interface" style="display:none">
        <p id="ll-save-status" role="status"></p>
        <div id="ll-review-files-container"></div>
        <div class="ll-review-actions">
          <button id="ll-cancel-review" type="button">Back</button>
          <button id="ll-save-all" type="button">Save and continue</button>
        </div>
      </div>
    </main>
  `);

  await page.addStyleTag({ path: path.join(assets, 'css/audio-processor.css') });
  await page.evaluate((workTab) => {
    class AudioBufferFixture {
      constructor(length, sampleRate, withSignal = false) {
        this.length = length;
        this.sampleRate = sampleRate;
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
    window.processorCalls = { queue: [], save: [] };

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
          id, token, wordset, trimStart: Number(params.get('trim_start')),
          audioSize: audio instanceof Blob ? audio.size : 0,
          audioBytes: audio instanceof Blob
            ? Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', await audio.arrayBuffer())))
            : [],
        });
        if (!saved.has(id)) {
          saved.add(id);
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
      const queue = tab === workTab ? recordings.filter(recording => !saved.has(recording.id)) : [];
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
  }, workTab);
  await page.addScriptTag({ path: path.join(assets, 'js/audio-processor.js') });
  await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true })));
}

test('a mobile processor keeps one recording until its save is confirmed', async ({ page, browserName }) => {
  await mountProcessor(page);
  await page.locator('#ll-enable-noise').uncheck();
  await page.locator('#ll-enable-loudness').uncheck();
  const row = page.locator('.ll-recordings-list.is-active .ll-recording-item');
  await expect(row).toHaveCount(1);
  await expect(row).toHaveAttribute('data-id', '101');
  await row.locator('.ll-frontend-process-recording').click();
  const review = page.locator('.ll-review-file');
  await expect(review).toHaveCount(1);
  await expect(review).toContainText('Birinci');

  const start = review.getByRole('slider').first();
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

  const save = page.locator('#ll-save-all');
  await save.click();
  await expect(review).toHaveAttribute('data-post-id', '101');
  await expect(review.locator('.ll-review-save-error')).toBeVisible();
  await expect(save).toBeEnabled();
  await save.click();
  await expect(page.locator('#ll-review-interface')).toBeHidden();
  await expect(row).toHaveCount(1);
  await expect(row).toHaveAttribute('data-id', '102');

  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.queue.every(call => call.wordset === '78')).toBe(true);
  expect(calls.save).toHaveLength(2);
  expect(calls.save[0]).toEqual(calls.save[1]);
  expect(calls.save[0]).toMatchObject({ id: 101, wordset: '78' });
  expect(calls.save[0].token).toMatch(/^[a-f0-9]{32}$/);
  expect(calls.save[0].trimStart).toBeGreaterThan(draggedPosition);
  expect(calls.save[0].audioSize).toBeGreaterThan(0);
});

test('the default entry finds duplicates when the new-recording queue is empty', async ({ page }) => {
  await mountProcessor(page, 'duplicates');
  await expect(page.locator('.ll-audio-processor-tab.is-active')).toHaveAttribute('data-tab', 'duplicates');
  await expect(page.locator('.ll-recordings-list.is-active .ll-recording-item')).toHaveCount(1);
  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.queue.map(call => call.tab)).toEqual(['queue', 'duplicates']);
  expect(calls.save).toEqual([]);
});
