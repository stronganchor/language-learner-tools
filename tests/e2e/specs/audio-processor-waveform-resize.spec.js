const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const audioProcessorCssSource = fs.readFileSync(
  path.resolve(__dirname, '../../../css/audio-processor.css'),
  'utf8'
);
const audioProcessorJsPath = path.resolve(__dirname, '../../../js/audio-processor.js');
const longWord = 'LongUnbrokenRecordingTitle'.repeat(5);

function buildAudioProcessorMarkup() {
  return `
    <!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
    <div class="wrap ll-audio-processor-wrap">
      <div class="ll-processing-options">
        <label><input type="checkbox" id="ll-enable-trim" checked> Trim</label>
        <label><input type="checkbox" id="ll-enable-noise" checked> Noise</label>
        <label><input type="checkbox" id="ll-enable-loudness" checked> Loudness</label>
      </div>
      <div class="ll-processor-controls">
        <button id="ll-select-all" type="button">Select All</button>
        <button id="ll-deselect-all" type="button">Deselect All</button>
        <button id="ll-process-selected" type="button" disabled>Process Selected (<span id="ll-selected-count">0</span>)</button>
        <button id="ll-delete-selected" type="button" disabled>Delete Selected (<span id="ll-delete-selected-count">0</span>)</button>
      </div>
      <div id="ll-processor-status" class="ll-processor-status" style="display:none;">
        <div class="ll-progress-bar"><div class="ll-progress-fill" style="width:0%"></div></div>
        <p class="ll-status-text">Processing...</p>
      </div>
      <div class="ll-audio-processor-tabs" role="tablist" data-initial-tab="queue">
        <button type="button" class="ll-audio-processor-tab is-active" data-tab="queue">Queue <span class="ll-tab-count">1,234</span></button>
        <button type="button" class="ll-audio-processor-tab" data-tab="duplicates">Duplicates <span class="ll-tab-count">56</span></button>
        <button type="button" class="ll-audio-processor-tab" data-tab="reprocess">Reprocess <span class="ll-tab-count">789</span></button>
      </div>
      <div class="ll-recordings-list is-active" data-tab="queue" role="tabpanel">
        <div class="ll-recording-item" data-id="101">
          <div class="ll-recording-label">
            <input id="select-recording" class="ll-recording-checkbox" type="checkbox" value="101">
            <div class="ll-recording-info">
              <div class="ll-word-title-block" data-parent-word-id="501" data-word-text="${longWord}">
                <div class="ll-word-title-display-row">
                  <label for="select-recording" class="ll-recording-title-text">${longWord}</label>
                  <button class="ll-edit-word-title-btn">Edit word</button>
                </div>
                <div class="ll-word-title-editor" hidden>
                  <div class="ll-word-editor-field"><input class="ll-word-title-input"></div>
                  <div class="ll-word-editor-field"><input class="ll-word-translation-input"></div>
                  <div class="ll-word-editor-actions"><button class="ll-cancel-word-title-btn">Cancel</button></div>
                </div>
              </div>
            </div>
          </div>
          <audio controls></audio>
        </div>
      </div>
      <div id="ll-review-interface" class="ll-review-interface" style="display:none;">
        <p id="ll-save-status" role="status"></p>
        <div id="ll-review-files-container"></div>
        <div class="ll-review-actions">
          <button id="ll-save-all" class="ll-btn-save-all">Save All Changes</button>
          <button id="ll-delete-all-review">Delete All</button>
          <button id="ll-cancel-review" class="ll-btn-cancel">Cancel</button>
        </div>
      </div>
      <div id="ll-save-progress-overlay" class="ll-save-progress-overlay" hidden>
        <p id="ll-save-progress-current" role="status"></p>
      </div>
    </div>
  `;
}

async function installAudioProcessorFakes(page) {
  await page.evaluate((word) => {
    class FakeAudioBuffer {
      constructor(length = 10000, sampleRate = 1000, withSignal = false) {
        this.length = length;
        this.sampleRate = sampleRate;
        this.numberOfChannels = 1;
        this._data = new Float32Array(length);

        if (withSignal) {
          for (let i = 2000; i < 8000; i += 1) {
            this._data[i] = i % 2 === 0 ? 0.45 : -0.45;
          }
        }
      }

      getChannelData() {
        return this._data;
      }
    }

    class FakeAudioContext {
      decodeAudioData() {
        return Promise.resolve(new FakeAudioBuffer(10000, 1000, true));
      }

      createBuffer(channels, length, sampleRate) {
        return new FakeAudioBuffer(length, sampleRate, false);
      }
    }

    window.AudioContext = FakeAudioContext;
    window.webkitAudioContext = FakeAudioContext;
    window.audioTest = { renders: [], uploads: [], revokedUrls: [] };
    window.OfflineAudioContext = class {
      constructor(channels, length, sampleRate) {
        this.buffer = new FakeAudioBuffer(length, sampleRate, true);
      }

      createBufferSource() { return { connect() {}, start() {} }; }
      createBiquadFilter() { return { frequency: {}, connect() {} }; }

      startRendering() {
        return new Promise(resolve => {
          window.audioTest.renders.push(() => resolve(this.buffer));
        });
      }
    };
    const revoke = URL.revokeObjectURL.bind(URL);
    URL.revokeObjectURL = url => {
      window.audioTest.revokedUrls.push(url);
      revoke(url);
    };
    window.fetch = async (url, options) => {
      if (options?.body?.get('action') === 'll_save_processed_audio') {
        const form = options.body;
        const wav = new DataView(await form.get('audio').arrayBuffer());
        window.audioTest.uploads.push({
          trim: form.get('enable_trim'),
          noise: form.get('enable_noise'),
          samples: wav.getUint32(40, true) / 2,
        });
        return Response.json({ success: true, data: {
          audio_post_id: Number(form.get('post_id')),
          save_request_id: form.get('save_request_id'),
          file_path: '/uploads/processed.wav'
        } });
      }
      return { arrayBuffer: async () => new ArrayBuffer(16) };
    };
    window.confirm = () => true;
    window.llAudioProcessor = {
      ajaxUrl: '/wp-admin/admin-ajax.php',
      nonce: 'test-nonce',
      recordingTypes: [{slug: 'example', name: word}],
      recordingTypeIcons: {},
      recordings: [
        {
          id: 101,
          title: word,
          wordText: word,
          translationText: word,
          imageUrl: 'data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=',
          storeInTitle: true,
          parentWordId: 501,
          audioUrl: '/fake-audio.wav',
          categories: ['Test'],
          wordsets: [],
          recordingType: '',
        },
      ],
      i18n: {},
    };
  }, longWord);
}

async function mountQueue(page, width = 900) {
  await page.setViewportSize({ width, height: 720 });
  await page.goto('about:blank');
  await page.setContent(buildAudioProcessorMarkup());
  await page.addStyleTag({
    content: `
      html,
      body {
        margin: 0;
        padding: 0;
      }

      body {
        min-height: 100vh;
      }
      .wrap { margin-inline: 10px; }
    `,
  });
  await page.addStyleTag({ content: audioProcessorCssSource });
  await installAudioProcessorFakes(page);
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/audio-loudness.js') });
  await page.addScriptTag({ path: audioProcessorJsPath });
  await page.evaluate(() => {
    document.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true }));
  });
}

async function processRecording(page) {
  await page.locator('#ll-enable-noise').setChecked(false);
  await page.locator('#ll-enable-loudness').setChecked(false);
  await page.locator('.ll-recording-checkbox').check();
  await page.locator('#ll-process-selected').click();
  await expect(page.locator('.ll-review-file')).toBeVisible({ timeout: 5000 });
  await expect(page.locator('.ll-trim-boundary.ll-start')).toBeVisible();
  await expect(page.locator('.ll-trim-boundary.ll-end')).toBeVisible();
}

async function getWaveformMetrics(page) {
  return page.locator('.ll-waveform-container').evaluate((container) => {
    const canvas = container.querySelector('.ll-waveform-canvas');
    const start = container.querySelector('.ll-trim-boundary.ll-start');
    const end = container.querySelector('.ll-trim-boundary.ll-end');
    const containerRect = container.getBoundingClientRect();
    const canvasRect = canvas.getBoundingClientRect();
    const startRect = start.getBoundingClientRect();
    const endRect = end.getBoundingClientRect();

    return {
      containerWidth: containerRect.width,
      canvasWidth: canvasRect.width,
      startOffset: startRect.left - containerRect.left,
      endOffset: endRect.left - containerRect.left,
      expectedStartOffset: (parseFloat(start.style.left) / 100) * canvasRect.width,
      expectedEndOffset: (parseFloat(end.style.left) / 100) * canvasRect.width,
    };
  });
}

test('audio processor waveform redraws to the resized review width without drifting from trim boundaries', async ({ page }) => {
  await mountQueue(page);
  await processRecording(page);

  const initial = await getWaveformMetrics(page);
  expect(initial.containerWidth).toBeGreaterThan(700);
  expect(Math.abs(initial.canvasWidth - initial.containerWidth)).toBeLessThanOrEqual(1);

  await page.setViewportSize({ width: 520, height: 720 });

  await expect
    .poll(async () => {
      const metrics = await getWaveformMetrics(page);
      return Math.abs(metrics.canvasWidth - metrics.containerWidth);
    })
    .toBeLessThanOrEqual(1);

  const resized = await getWaveformMetrics(page);
  expect(resized.containerWidth).toBeLessThan(initial.containerWidth);
  expect(Math.abs(resized.startOffset - resized.expectedStartOffset)).toBeLessThanOrEqual(1.5);
  expect(Math.abs(resized.endOffset - resized.expectedEndOffset)).toBeLessThanOrEqual(1.5);
});

test('a short spoken word keeps its dynamics and the upload matches the normalized preview', async ({ page }) => {
  await mountQueue(page);
  await page.evaluate(() => {
    const normalize = window.llToolsNormalizeLoudness;
    window.audioTest.normalizations = 0;
    window.llToolsNormalizeLoudness = (...args) => {
      window.audioTest.normalizations++;
      return normalize(...args);
    };
    window.AudioContext.prototype.decodeAudioData = async function () {
      const audio = this.createBuffer(1, 2400, 8000); // 300 ms
      const samples = audio.getChannelData(0);
      for (let i = 0; i < samples.length; ++i) {
        samples[i] = (i % 2 ? -1 : 1) * (i < 1200 ? 0.25 : 0.5);
      }
      return audio;
    };
    const createUrl = URL.createObjectURL.bind(URL);
    URL.createObjectURL = blob => {
      window.audioTest.preview = blob;
      return createUrl(blob);
    };
    const fetch = window.fetch;
    window.fetch = (url, options) => {
      if (options.body?.get('action') === 'll_save_processed_audio') {
        window.audioTest.upload = options.body.get('audio');
      }
      return fetch(url, options);
    };
  });
  await page.locator('#ll-enable-trim').uncheck();
  await page.locator('#ll-enable-noise').uncheck();
  await page.locator('.ll-recording-checkbox').check();
  await page.locator('#ll-process-selected').click();
  await expect(page.locator('.ll-review-file')).toBeVisible({ timeout: 5000 });
  const preview = await page.evaluate(async () => {
    const wav = new DataView(await window.audioTest.preview.arrayBuffer());
    return [wav.getInt16(44, true), wav.getInt16(44 + 1200 * 2, true)];
  });
  expect(preview[0]).toBeGreaterThan(2500);
  expect(preview[0]).toBeLessThan(3000);
  expect(Math.abs(preview[1] - 2 * preview[0])).toBeLessThanOrEqual(1);
  await page.locator('#ll-save-all').click();
  await expect(page.locator('.ll-review-file')).toHaveCount(0);
  expect(await page.evaluate(() => window.audioTest.normalizations)).toBe(1);
  expect(await page.evaluate(async () => {
    const { preview, upload } = window.audioTest;
    const before = new Uint8Array(await preview.arrayBuffer());
    const after = new Uint8Array(await upload.arrayBuffer());
    return before.length === after.length && before.every((value, i) => value === after[i]);
  })).toBe(true);
});

test('shared trim matches the original sample order, threshold and edge padding with bounded silence scans', async ({ page }) => {
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/audio-loudness.js') });
  const result = await page.evaluate(() => {
    const { detectSilenceBoundaries } = window.LLRecordingAudio;
    const mismatches = [];
    const check = (samples, sampleRate) => {
      // Independent reference, intentionally summing each window from scratch.
      const size = Math.floor(sampleRate * 0.01);
      const active = offset => {
        let sum = 0;
        for (let i = 0; i < size; i++) sum += Math.abs(samples[offset + i]);
        return sum / size > 0.02;
      };
      let start = 0;
      let end = samples.length;
      for (let i = 0; i < samples.length - size; i++) {
        if (active(i)) { start = Math.max(0, i - Math.floor(0.1 * sampleRate)); break; }
      }
      for (let i = samples.length - size; i >= 0; i--) {
        if (active(i)) { end = Math.min(samples.length, i + size + Math.floor(0.3 * sampleRate)); break; }
      }
      const actual = detectSilenceBoundaries({ sampleRate, getChannelData: () => samples });
      if (actual.start !== start || actual.end !== end) mismatches.push({ sampleRate, start, end, actual });
    };
    for (const rate of [8000, 44100, 48000]) {
      const size = Math.floor(rate / 100);
      for (const n of [1, size - 1, size, size + 1]) check(new Float32Array(n).fill(-0.5), rate);
      const mixed = new Float32Array(rate);
      for (let i = rate / 4; i < rate / 2; i++) mixed[i] = Math.sin(i * 0.1) * 0.1;
      check(mixed, rate);
    }
    const threshold = new Float32Array(10000);
    threshold[2000] = 1;
    threshold[2001] = -1; // Exactly 0.02 for 100 samples.
    threshold[9997] = threshold[9998] = threshold[9999] = 1;
    check(threshold, 10000);
    threshold[2002] = 1e-12;
    check(threshold, 10000);
    let reads = 0;
    const silence = new Proxy({ length: 48000 }, {
      get: (target, key) => key === 'length' ? target.length : (++reads, 0)
    });
    const full = detectSilenceBoundaries({ sampleRate: 48000, getChannelData: () => silence });
    return { mismatches, full, reads };
  });
  expect(result.mismatches).toEqual([]);
  expect(result.full).toEqual({ start: 0, end: 48000 });
  expect(result.reads).toBeLessThanOrEqual(3 * 48000);
});

test('shared PCM helpers preserve stereo samples, interleave signed WAV data and include the waveform tail', async ({ page }) => {
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/audio-loudness.js') });
  const result = await page.evaluate(async () => {
    const { trim, toWav, drawWaveform } = window.LLRecordingAudio;
    const context = new OfflineAudioContext(2, 8, 8000);
    const input = context.createBuffer(2, 8, 8000);
    input.getChannelData(0).set([0, -1, 0.5, 1.5, 0, 0, 0, 0]);
    input.getChannelData(1).set([0, 1, -0.5, -1.5, 0, 0, 0, 0]);
    const clip = trim(context, input, 1, 4);
    const wav = new DataView(await toWav(clip).arrayBuffer());
    const columns = [];
    const context2d = { fillRect: (...args) => columns.push(args) };
    drawWaveform(context2d, [0, 0, 0, -0.5, 1], 2, 20);
    drawWaveform(context2d, [0.5], 3, 20);
    return {
      unchanged: input === trim(context, input, 0, input.length),
      channels: wav.getUint16(22, true), rate: wav.getUint32(24, true), dataLength: wav.getUint32(40, true),
      samples: Array.from({ length: 6 }, (_, i) => wav.getInt16(44 + 2 * i, true)), columns
    };
  });
  expect(result).toEqual({
    unchanged: true, channels: 2, rate: 8000, dataLength: 12,
    samples: [-32768, 32767, 16383, -16384, 32767, -32768],
    columns: [[0, 10, 1, 1], [1, 0, 1, 15], [0, 5, 1, 1], [1, 5, 1, 1], [2, 5, 1, 1]]
  });
});

test('shared loudness control handles a 400 ms stereo clip, faint noise and isolated peaks', async ({ page }) => {
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/audio-loudness.js') });
  const values = await page.evaluate(() => {
    const context = new OfflineAudioContext(2, 3200, 8000);
    const input = context.createBuffer(2, 3200, 8000);
    const right = input.getChannelData(1);
    const normalize = () => window.llToolsNormalizeLoudness(context, input).getChannelData(1);
    right.fill(0.5);
    const word = normalize()[0];
    const original = right[0];
    right.fill(0.0001);
    const noise = normalize()[0];
    right.fill(0.01);
    right[100] = 0.75;
    right[101] = -0.375;
    const peaks = normalize();
    return { word, original, noise, peak: peaks[100], half: peaks[101] };
  });
  expect(values.original).toBe(0.5);
  expect(values.word).toBeCloseTo(0.1363, 3);
  expect(values.noise).toBeCloseTo(0.0001, 7);
  expect(values.peak).toBeCloseTo(1, 6);
  expect(values.half).toBeCloseTo(-0.5, 6);
});

test('initial processing uses one snapshot of the displayed settings for both audio and review', async ({ page }) => {
  await mountQueue(page);
  // A browser can restore a checkbox without dispatching change.
  await page.locator('#ll-enable-trim').evaluate(input => { input.checked = false; });
  await page.locator('.ll-recording-checkbox').check();
  await page.locator('#ll-process-selected').click();
  await expect.poll(() => page.evaluate(() => window.audioTest.renders.length)).toBe(1);
  await expect(page.locator('#ll-enable-noise')).toBeDisabled({ timeout: 1500 });
  await page.evaluate(() => {
    const noise = document.querySelector('#ll-enable-noise');
    noise.checked = false;
    noise.dispatchEvent(new Event('change'));
    window.audioTest.renders[0]();
  });
  await expect(page.locator('.ll-file-noise')).toBeChecked({ timeout: 5000 });
  await expect(page.locator('.ll-file-trim')).not.toBeChecked();
  await page.locator('#ll-save-all').click();
  await expect.poll(() => page.evaluate(() => window.audioTest.uploads)).toEqual([
    { trim: '0', noise: '1', samples: 10000 },
  ]);
});

test('a late review render cannot replace the current playback or its saved settings', async ({ page }) => {
  await mountQueue(page);
  await processRecording(page);
  const row = page.locator('.ll-review-file');
  const audio = row.locator('audio');
  await expect(audio).toHaveAttribute('src', /^blob:/);
  const original = await audio.getAttribute('src');
  await row.locator('.ll-file-noise').check();
  await expect.poll(() => page.evaluate(() => window.audioTest.renders.length)).toBe(1);
  await row.locator('.ll-file-trim').uncheck();
  await expect.poll(() => page.evaluate(() => window.audioTest.renders.length)).toBe(2);

  await page.evaluate(() => window.audioTest.renders[1]());
  await expect(audio).not.toHaveAttribute('src', original);
  const latest = await audio.getAttribute('src');
  await page.evaluate(() => window.audioTest.renders[0]());
  await expect(audio).toHaveAttribute('src', latest);
  await page.locator('#ll-save-all').click();
  await expect.poll(() => page.evaluate(() => window.audioTest.uploads)).toEqual([
    { trim: '0', noise: '1', samples: 10000 },
  ]);
  await expect(row).toHaveCount(0);
  expect(await page.evaluate(() => window.audioTest.revokedUrls)).toEqual([original, latest]);
});

test('Save All waits for the current preview and retries a timed-out render on request', async ({ page }) => {
  await mountQueue(page);
  await processRecording(page);
  await page.clock.install();
  const row = page.locator('.ll-review-file');
  const audio = row.locator('audio');
  const files = page.locator('#ll-review-files-container');
  const save = page.locator('#ll-save-all');
  const trimmed = await row.locator('.ll-waveform-container').evaluate(waveform =>
    Number(waveform.querySelector('.ll-trim-boundary.ll-end').dataset.position) -
    Number(waveform.querySelector('.ll-trim-boundary.ll-start').dataset.position)
  );

  await row.locator('.ll-file-noise').check();
  await expect.poll(() => page.evaluate(() => window.audioTest.renders.length)).toBe(1);
  const previous = await audio.getAttribute('src');
  await save.click();
  await expect(files).toHaveAttribute('inert', '');
  expect(await page.evaluate(() => window.audioTest.uploads)).toEqual([]);
  await page.clock.fastForward(30_100);
  await expect(row.locator('.ll-review-preview-error')).toHaveText('The request timed out. Please try again.');
  await expect(page.locator('#ll-save-status')).toHaveText('0 of 1 recordings confirmed saved. 1 need attention.');
  await expect(save).toBeEnabled();
  await expect(files).not.toHaveAttribute('inert', '');
  await expect(audio).toHaveAttribute('src', previous);
  expect(await page.evaluate(() => window.audioTest.uploads)).toEqual([]);

  await save.click();
  await expect.poll(() => page.evaluate(() => window.audioTest.renders.length)).toBe(2);
  expect(await page.evaluate(() => window.audioTest.uploads)).toEqual([]);
  await page.evaluate(() => window.audioTest.renders[1]());
  await expect.poll(() => page.evaluate(() => window.audioTest.uploads)).toEqual([
    { trim: '1', noise: '1', samples: trimmed },
  ]);
  await expect(row).toHaveCount(0);
});

test('removing a review row releases its preview and discards pending renders', async ({ page }) => {
  await mountQueue(page);
  await processRecording(page);
  const row = page.locator('.ll-review-file');
  const audio = row.locator('audio');
  await expect(audio).toHaveAttribute('src', /^blob:/);
  const previous = await audio.getAttribute('src');
  await row.locator('.ll-file-noise').check();
  await expect.poll(() => page.evaluate(() => window.audioTest.renders.length)).toBe(1);
  await page.clock.install();
  await row.locator('.ll-remove-review-btn').click();
  await page.evaluate(() => window.audioTest.renders[0]());
  await expect(audio).not.toHaveAttribute('src', /.+/);
  expect(await page.evaluate(() => window.audioTest.revokedUrls)).toEqual([previous]);
});

async function expectControlsToFit(page) {
  const width = page.viewportSize().width;
  const layout = () => page.locator('.ll-audio-processor-wrap').evaluate(root => {
    const { left, right } = root.getBoundingClientRect();
    const controls = root.querySelectorAll('button, input, select, label, audio, .ll-waveform-container');
    const overflow = Array.from(controls).filter(element => {
      const box = element.getBoundingClientRect();
      return box.width && (box.left < left - 1 || box.right > right + 1);
    }).map(element => {
      const box = element.getBoundingClientRect();
      return { element: element.id || element.className || element.tagName, left: box.left, right: box.right };
    });
    return { width: document.documentElement.scrollWidth, overflow };
  });
  await expect.poll(layout, { message: `Processor layout at ${width}px` }).toEqual({ width, overflow: [] });
}

test.describe('phone audio processor', () => {
  test.use({ hasTouch: true, isMobile: true });

  test('a browser without Web Audio can still select and edit queued recordings', async ({ page }) => {
    await mountQueue(page, 360);
    await page.evaluate(() => { window.AudioContext = window.webkitAudioContext = undefined; });
    await page.locator('.ll-recording-checkbox').check();
    await page.locator('#ll-process-selected').tap();
    await expect(page.locator('.ll-status-text')).toContainText('Audio processing is unavailable');
    await expect(page.locator('.ll-recording-checkbox')).toBeChecked();
    await page.locator('.ll-edit-word-title-btn').tap();
    await expect(page.locator('.ll-word-title-input')).toBeFocused();
  });

  test('queue and review controls fit during word editing and rotation', async ({ page }) => {
    await mountQueue(page, 320);
    const queue = page.locator('.ll-recordings-list.is-active');
    await queue.locator('.ll-edit-word-title-btn').tap();
    await expect(queue.locator('.ll-word-title-input')).toBeFocused();
    await expectControlsToFit(page);
    await queue.locator('.ll-cancel-word-title-btn').tap();
    await processRecording(page);

    const review = page.locator('.ll-review-file');
    await review.locator('.ll-edit-word-title-btn').tap();
    await expect(review.locator('.ll-word-title-input')).toBeFocused();
    for (const width of [320, 390, 844]) {
      await page.setViewportSize({ width, height: width === 844 ? 390 : 844 });
      await expectControlsToFit(page);
    }
    await page.setViewportSize({ width: 360, height: 800 });
    await review.locator('.ll-cancel-word-title-btn').tap();
    await review.locator('select').selectOption('example');
    await expect(review.locator('select')).toHaveValue('example');
    await expectControlsToFit(page);
  });

  test('touch grips move both cuts by the drag distance and discard a canceled gesture', async ({ page, browserName }) => {
    test.skip(browserName !== 'chromium', 'Native touch drags use the Chromium DevTools protocol.');
    await mountQueue(page, 360);
    await processRecording(page);
    const waveform = page.locator('.ll-waveform-container');
    await waveform.scrollIntoViewIfNeeded();
    const box = await waveform.boundingBox();
    const touch = await page.context().newCDPSession(page);
    try {
      for (const [side, direction, finish] of [['start', 1, 'touchCancel'], ['start', 1, 'touchEnd'], ['end', -1, 'touchEnd']]) {
        const handle = waveform.locator('.ll-trim-boundary.ll-' + side);
        const startPercent = await handle.evaluate(el => parseFloat(el.style.left));
        const x = box.x + box.width * startPercent / 100 + 18 * direction;
        const y = box.y + box.height * (side === 'start' ? 0.25 : 0.75);
        const distance = 24 * direction;
        await touch.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] });
        await touch.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x + distance, y }] });
        await touch.send('Input.dispatchTouchEvent', { type: finish, touchPoints: [] });
        const endPercent = await handle.evaluate(el => parseFloat(el.style.left));
        const moved = (endPercent - startPercent) * box.width / 100;
        expect(Math.abs(moved - (finish === 'touchCancel' ? 0 : distance))).toBeLessThan(1);
      }
    } finally {
      await touch.detach();
    }
  });
});


test('starting a second admin preview stops the first preview', async ({ page }) => {
  await mountQueue(page);
  await processRecording(page);
  const pauses = await page.locator('.ll-review-file audio').evaluate(first => {
    const second = document.createElement('audio');
    first.after(second);
    let pauses = 0;
    first.pause = () => { pauses++; };
    first.dispatchEvent(new Event('play'));
    second.dispatchEvent(new Event('play'));
    return pauses;
  });
  expect(pauses).toBe(1);
});
