const { test, expect } = require('@playwright/test');
const { mountNewWordRecorderFixture } = require('../helpers/audio-recorder-fixture');

test.describe.configure({ timeout: 240000 });

async function installFakeRecorderRuntime(page) {
  await page.addInitScript(() => {
    let resolveMicStart = null;
    window.__llTrackStopCount = 0;
    window.__llGetUserMediaCalls = 0;
    window.__llCaptureRequests = [];
    window.__llTakes = [];
    function microphone() {
      const track = Object.assign(new EventTarget(), {
        readyState: 'live',
        kind: 'audio',
        stop() {
          window.__llTrackStopCount += 1;
          this.readyState = 'ended';
        }
      });
      return {
        get active() { return track.readyState === 'live'; },
        getTracks: () => [track],
        getAudioTracks: () => [track]
      };
    }

    class FakeMediaRecorder {
      static isTypeSupported() {
        return true;
      }

      constructor(stream, options = {}) {
        this.stream = stream;
        this.take = window.__llTakes.push(this);
        this.mimeType = options.mimeType || 'audio/webm';
        this.state = 'inactive';
        this.ondataavailable = null;
        this.onstop = null;
      }

      start() {
        this.state = 'recording';
        window.__llActiveRecorder = this;
      }

      stop() {
        this.state = 'inactive';
        if (typeof this.ondataavailable === 'function') {
          this.ondataavailable({
            data: new Blob(['RIFF', this.take], { type: this.mimeType })
          });
        }
        if (typeof this.onstop === 'function') {
          this.onstop();
        }
      }
    }

    const mediaDevices = {
      getUserMedia(constraints) {
        window.__llGetUserMediaCalls += 1;
        window.__llCaptureRequests.push(constraints);
        if (window.__llNextMicError) {
          const error = new DOMException('Microphone unavailable', window.__llNextMicError);
          delete window.__llNextMicError;
          return Promise.reject(error);
        }
        return new Promise((resolve) => {
          resolveMicStart = resolve;
        });
      },
      enumerateDevices: async () => [{ kind: 'audioinput', deviceId: 'fake-mic', label: 'Fake Mic' }]
    };

    class FakeAnalyser {
      constructor() {
        this.fftSize = 256;
        this.frequencyBinCount = 128;
        this.smoothingTimeConstant = 0.65;
        this.__tick = 0;
      }

      connect() {}

      getByteFrequencyData(array) {
        this.__tick += 1;
        const peak = this.__tick % 2 === 0 ? 128 : 96;
        for (let i = 0; i < array.length; i++) {
          array[i] = i % 3 === 0 ? peak : Math.max(32, peak - 36);
        }
      }

      getByteTimeDomainData(array) {
        const amplitude = this.__tick % 2 === 0 ? 44 : 28;
        for (let i = 0; i < array.length; i++) {
          array[i] = 128 + (i % 2 === 0 ? amplitude : -amplitude);
        }
      }
    }

    class FakeMediaStreamSource {
      connect() {}
      disconnect() {}
    }

    class FakeAudioBuffer {
      constructor(length = 1200, sampleRate = 1000, withSignal = false) {
        this.length = length;
        this.sampleRate = sampleRate;
        this.numberOfChannels = 1;
        this.data = new Float32Array(length);
        if (withSignal) {
          for (let index = 100; index < length - 100; index += 1) {
            this.data[index] = index % 2 === 0 ? 0.35 : -0.35;
          }
        }
      }

      getChannelData() {
        return this.data;
      }
    }

    class FakeAudioContext {
      constructor() {
        this.state = 'running';
        this.destination = {};
      }

      createAnalyser() {
        return new FakeAnalyser();
      }

      createMediaStreamSource() {
        return new FakeMediaStreamSource();
      }

      createBuffer(channels, length, sampleRate) {
        return new FakeAudioBuffer(length, sampleRate, false);
      }

      decodeAudioData() {
        return Promise.resolve(new FakeAudioBuffer(1200, 1000, true));
      }

      resume() {
        this.state = 'running';
        return Promise.resolve();
      }

      close() {
        this.state = 'closed';
        return Promise.resolve();
      }
    }

    class FakeOfflineAudioContext {
      constructor(channels, length, sampleRate) {
        this.length = length;
        this.sampleRate = sampleRate;
        this.destination = {};
        this.source = null;
      }

      createBufferSource() {
        this.source = {
          buffer: null,
          connect() {},
          start() {}
        };
        return this.source;
      }

      createBiquadFilter() {
        return {
          type: '',
          frequency: { value: 0 },
          connect() {}
        };
      }

      startRendering() {
        return Promise.resolve(this.source?.buffer || new FakeAudioBuffer(this.length, this.sampleRate, true));
      }
    }

    try {
      Object.defineProperty(window, 'MediaRecorder', {
        value: FakeMediaRecorder,
        configurable: true
      });
    } catch (_) {
      window.MediaRecorder = FakeMediaRecorder;
    }

    try {
      Object.defineProperty(navigator, 'mediaDevices', {
        value: mediaDevices,
        configurable: true
      });
    } catch (_) {
      navigator.mediaDevices = mediaDevices;
    }

    try {
      Object.defineProperty(window, 'AudioContext', {
        value: FakeAudioContext,
        configurable: true
      });
    } catch (_) {
      window.AudioContext = FakeAudioContext;
    }

    try {
      Object.defineProperty(window, 'webkitAudioContext', {
        value: FakeAudioContext,
        configurable: true
      });
    } catch (_) {
      window.webkitAudioContext = FakeAudioContext;
    }

    try {
      Object.defineProperty(window, 'OfflineAudioContext', {
        value: FakeOfflineAudioContext,
        configurable: true
      });
    } catch (_) {
      window.OfflineAudioContext = FakeOfflineAudioContext;
    }

    window.__llResolveRecorderMic = () => {
      if (typeof resolveMicStart === 'function') {
        resolveMicStart(microphone());
        resolveMicStart = null;
      }
    };
  });
}

async function mountMicSession(page, options = {}) {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page, { mainRecorder: true, ...options });
  const button = page.locator('#ll-record-btn');
  const toggle = page.locator('.ll-recording-main .ll-keep-mic-input');
  const ready = page.locator('.ll-recording-main .ll-keep-mic.is-ready');
  const playback = page.locator('#ll-playback-controls');
  const redo = page.locator('#ll-redo-btn');
  const start = async () => {
    await button.click();
    await page.evaluate(() => window.__llResolveRecorderMic());
    await expect(button).toHaveClass(/recording/);
  };
  return { button, toggle, ready, playback, redo, start };
}

test('audio capture requests unprocessed sound, falls back once on unsupported constraints and releases by default', async ({ page }) => {
  const { button, toggle, start, playback } = await mountMicSession(page, { restoredMicChecked: true });
  await expect(toggle).not.toBeChecked();
  await page.evaluate(() => { window.__llNextMicError = 'OverconstrainedError'; });
  await start();
  expect(await page.evaluate(() => window.__llCaptureRequests)).toEqual([
    { audio: {
      autoGainControl: { ideal: false },
      noiseSuppression: { ideal: false },
      echoCancellation: { ideal: false }
    } },
    { audio: true }
  ]);
  await button.click();
  await expect(playback).toBeVisible();
  expect(await page.evaluate(() => window.__llTakes[0].stream.active)).toBe(false);
});

test('account mic default waits for Record, reuses the stream and lets the recorder switch it off', async ({ page }) => {
  const { button, toggle, ready, start, redo } = await mountMicSession(page, {
    keepMicOn: true,
    restoredMicChecked: false
  });
  await expect(toggle).toBeChecked();
  await expect(page.locator('.ll-keep-mic-input:not(:checked)')).toHaveCount(0);
  await expect(ready).toHaveCount(0);
  expect(await page.evaluate(() => window.__llGetUserMediaCalls)).toBe(0);
  await start();
  await button.click();
  await expect(ready).toBeVisible();
  await redo.click();
  await start();
  await button.click();
  await expect(ready).toBeVisible();
  expect(await page.evaluate(() => window.__llGetUserMediaCalls)).toBe(1);
  expect(await page.evaluate(() => window.__llTakes[0].stream === window.__llTakes[1].stream)).toBe(true);
  await toggle.uncheck();
  await expect(ready).toHaveCount(0);
  await expect(page.locator('.ll-keep-mic-input:checked')).toHaveCount(0);
  expect(await page.evaluate(() => window.__llTakes[1].stream.active)).toBe(false);
});

test('mic permission denial waits for another explicit tap', async ({ page }) => {
  const { button, start } = await mountMicSession(page);
  await page.evaluate(() => { window.__llNextMicError = 'NotAllowedError'; });
  await button.click();
  await expect(page.locator('#ll-upload-status')).toContainText(/microphone (access|permission)/i);
  expect(await page.evaluate(() => window.__llCaptureRequests.length)).toBe(1);
  await start();
  expect(await page.evaluate(() => window.__llCaptureRequests.length)).toBe(2);
});

test('optional warm mic keeps a single stream and separates retakes, playback and upload', async ({ page }) => {
  const { button, toggle, ready, start, playback, redo } = await mountMicSession(page);
  await page.evaluate(() => {
    const create = URL.createObjectURL.bind(URL);
    window.__llPlayback = [];
    URL.createObjectURL = blob => {
      window.__llPlayback.push(blob.text());
      return create(blob);
    };
  });
  await toggle.check();
  expect(await page.evaluate(() => window.__llCaptureRequests.length)).toBe(0);
  await start();
  await button.click();
  await expect(playback).toBeVisible();
  await expect(ready).toBeVisible();
  expect(await page.evaluate(() => window.__llTakes[0].state)).toBe('inactive');
  await redo.click();
  await start();
  await button.click();
  await expect(playback).toBeVisible();
  expect(await page.evaluate(async () => ({
    requests: window.__llCaptureRequests.length,
    states: window.__llTakes.map(take => take.state),
    reused: window.__llTakes[0].stream === window.__llTakes[1].stream,
    audio: await Promise.all(window.__llPlayback),
    uploads: window.__llStartupTestState.uploadRecordingTypes.length
  }))).toEqual({ requests: 1, states: ['inactive', 'inactive'], reused: true, audio: ['RIFF1', 'RIFF2'], uploads: 0 });
  await page.locator('#ll-submit-btn').click();
  await expect(page.locator('.ll-recording-complete')).toBeVisible();
  expect(await page.evaluate(() => window.__llStartupTestState.uploadRecordingTypes)).toEqual(['isolation']);
  expect(await page.evaluate(() => window.__llTakes[1].stream.active)).toBe(false);
});

test('mic idle deadline never stops a live take or skips its delayed stop', async ({ page }) => {
  await page.clock.install();
  const { button, toggle, ready, start, playback, redo } = await mountMicSession(page, { stopDelayMs: 500 });
  await toggle.check();
  await start();
  await button.click();
  await expect(button).toHaveClass(/stopping/);
  await page.clock.fastForward(510);
  await expect(playback).toBeVisible();
  await redo.click();
  await start();
  await page.clock.fastForward(61000);
  expect(await page.evaluate(() => window.__llTakes[1].stream.active)).toBe(true);
  await button.click();
  await page.clock.fastForward(510);
  await expect(ready).toBeVisible();
  await page.clock.fastForward(61000);
  await expect(ready).toHaveCount(0);
  await expect(playback).toBeVisible();
  expect(await page.evaluate(() => window.__llTakes[1].stream.active)).toBe(false);
});

test('an ended mic is replaced on retry and can be switched off from processed review', async ({ page }) => {
  const { button, toggle, ready, start } = await mountMicSession(page, { autoProcessRecordings: true });
  await toggle.check();
  await start();
  await button.click();
  const panel = page.locator('#ll-recording-review');
  await expect(panel).toBeVisible();
  await page.evaluate(() => {
    const [track] = window.__llTakes[0].stream.getTracks();
    track.readyState = 'ended';
    track.dispatchEvent(new Event('ended'));
  });
  await expect(ready).toHaveCount(0);
  await page.locator('#ll-review-redo').click();
  await start();
  await button.click();
  await expect(panel).toBeVisible();
  expect(await page.evaluate(() => window.__llCaptureRequests.length)).toBe(2);
  await panel.locator('.ll-keep-mic-input').uncheck();
  await expect(toggle).not.toBeChecked();
  expect(await page.evaluate(() => window.__llTakes[1].stream.active)).toBe(false);
  await expect(panel).toBeVisible();
});

test('an interrupted recorder without audio releases the mic and lets the user retry', async ({ page }) => {
  const { button, toggle, playback, start } = await mountMicSession(page);
  await toggle.check();
  await start();
  await page.evaluate(() => {
    const take = window.__llTakes[0];
    take.ondataavailable = null;
    take.stream.getTracks()[0].dispatchEvent(new Event('mute'));
  });
  await expect(page.locator('#ll-upload-status')).toContainText('Microphone disconnected');
  await expect(playback).toBeHidden();
  await expect(button).toBeEnabled();
  expect(await page.evaluate(() => window.__llTakes[0].stream.active)).toBe(false);
  await start();
  await button.click();
  await expect(playback).toBeVisible();
});

test('pagehide cancels pending microphone permission and releases the late stream', async ({ page }) => {
  const { button, toggle } = await mountMicSession(page);
  await toggle.check();
  await button.click();
  await expect(button).toHaveClass(/starting/);
  await page.evaluate(() => {
    window.dispatchEvent(new Event('pagehide'));
    window.__llResolveRecorderMic();
  });
  await expect.poll(() => page.evaluate(() => window.__llTrackStopCount)).toBeGreaterThan(0);
  expect(await page.evaluate(() => window.__llTakes.length)).toBe(0);
  await expect(button).toBeEnabled();
});

test('hiding a recording page ends capture immediately and retains the take for silent review', async ({ page }) => {
  const { toggle, playback, start } = await mountMicSession(page);
  await toggle.check();
  await start();
  await page.evaluate(() => {
    window.__llPlayCount = 0;
    HTMLMediaElement.prototype.play = async () => { window.__llPlayCount++; };
    Object.defineProperty(document, 'hidden', { value: true, configurable: true });
    Object.defineProperty(document, 'visibilityState', { value: 'hidden', configurable: true });
    document.dispatchEvent(new Event('visibilitychange'));
  });
  await expect(playback).toBeVisible();
  expect(await page.evaluate(() => ({
    active: window.__llTakes[0].stream.active,
    state: window.__llTakes[0].state,
    plays: window.__llPlayCount,
    uploads: window.__llStartupTestState.uploadRecordingTypes.length
  }))).toEqual({ active: false, state: 'inactive', plays: 0, uploads: 0 });
});

async function openNewWordPanel(page) {
  const overlay = page.locator('#ll-new-word-overlay');
  const newWordToggle = page.locator('#ll-new-word-toggle');
  await expect(overlay).toBeHidden();
  await expect(newWordToggle).toBeVisible();
  await expect(newWordToggle).toBeEnabled();
  await newWordToggle.click();
  await expect(overlay).toBeVisible();
}

test('recorder overview keeps the new-word panel closed until its button is clicked', async ({ page }) => {
  await mountNewWordRecorderFixture(page);

  await expect(page.locator('.ll-recording-progress')).toHaveCount(0);
  await expect(page.locator('.ll-current-num')).toHaveCount(0);
  await expect(page.locator('.ll-total-num')).toHaveCount(0);
  await openNewWordPanel(page);
});

test('recorder dialogs contain focus, isolate the page, and restore their openers', async ({ page }) => {
  await mountNewWordRecorderFixture(page);

  const outsideBefore = page.locator('#ll-recorder-outside-before');
  const hiddenToggle = page.locator('#ll-hidden-words-toggle');
  const hiddenPanel = page.locator('#ll-hidden-words-panel');
  const hiddenClose = page.locator('#ll-hidden-words-close');

  await hiddenToggle.focus();
  await hiddenToggle.click();
  await expect(hiddenPanel).toBeVisible();
  await expect(hiddenPanel).toHaveAttribute('role', 'dialog');
  await expect(hiddenPanel).toHaveAttribute('aria-modal', 'true');
  await expect(hiddenClose).toBeFocused();
  await expect(outsideBefore).toHaveAttribute('inert', '');
  await expect(outsideBefore).toHaveAttribute('aria-hidden', 'true');

  await page.evaluate(() => {
    const outside = document.getElementById('ll-recorder-outside-before');
    outside.removeAttribute('inert');
    outside.focus();
  });
  await expect(hiddenClose).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(hiddenPanel).toBeHidden();
  await expect(hiddenToggle).toBeFocused();
  await expect(hiddenToggle).toHaveAttribute('aria-expanded', 'false');
  await expect(outsideBefore).not.toHaveAttribute('inert', '');
  await expect(outsideBefore).not.toHaveAttribute('aria-hidden', 'true');

  const newWordToggle = page.locator('#ll-new-word-toggle');
  const newWordPanel = page.locator('#ll-new-word-panel');
  const newWordClose = page.locator('#ll-new-word-back');
  const newWordRecord = page.locator('#ll-new-word-record-btn');

  await newWordToggle.click();
  await expect(newWordPanel).toBeVisible();
  await expect(newWordPanel).toHaveAttribute('role', 'dialog');
  await expect(newWordPanel).toHaveAttribute('aria-modal', 'true');
  await expect(newWordToggle).toHaveAttribute('aria-expanded', 'true');
  await expect(newWordClose).toBeFocused();
  await expect(outsideBefore).toHaveAttribute('inert', '');

  const keepMic = newWordPanel.getByRole('checkbox', { name: 'Keep mic on between takes' });
  await newWordRecord.focus();
  await page.keyboard.press('Tab');
  await expect(keepMic).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(newWordClose).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(keepMic).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(newWordRecord).toBeFocused();

  await page.evaluate(() => {
    const outside = document.getElementById('ll-recorder-outside-after');
    outside.removeAttribute('inert');
    outside.focus();
  });
  await expect(newWordClose).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(page.locator('#ll-new-word-overlay')).toBeHidden();
  await expect(newWordToggle).toBeFocused();
  await expect(newWordToggle).toHaveAttribute('aria-expanded', 'false');
  await expect(outsideBefore).not.toHaveAttribute('inert', '');
});

test('new-word Escape never discards an active or completed recording', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page);
  await openNewWordPanel(page);

  const overlay = page.locator('#ll-new-word-overlay');
  const recordButton = page.locator('#ll-new-word-record-btn');
  await recordButton.click();
  await page.evaluate(() => window.__llResolveRecorderMic());
  await expect(recordButton).toHaveClass(/recording/);

  await page.keyboard.press('Escape');
  await expect(overlay).toBeVisible();
  await expect(recordButton).toHaveClass(/recording/);

  await recordButton.click();
  await expect(page.locator('#ll-new-word-playback-controls')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(overlay).toBeVisible();
  await expect(page.locator('#ll-new-word-playback-controls')).toBeVisible();
});

test('an empty capture keeps the draft and lets the speaker record again', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page);
  await openNewWordPanel(page);
  const recordButton = page.locator('#ll-new-word-record-btn');
  const target = page.locator('#ll-new-word-text-target');
  await target.fill('draft word');
  await recordButton.click();
  await page.evaluate(() => window.__llResolveRecorderMic());
  await expect(recordButton).toHaveClass(/recording/);
  await page.evaluate(() => { window.__llActiveRecorder.ondataavailable = null; });
  await recordButton.click();

  await expect(page.locator('#ll-new-word-status')).toContainText('No audio captured', { timeout: 3000 });
  await expect(page.locator('#ll-new-word-playback-controls')).toBeHidden();
  await expect(page.locator('#ll-new-word-start')).toBeDisabled();
  await expect(target).toHaveValue('draft word');
  await recordButton.click();
  await page.evaluate(() => window.__llResolveRecorderMic());
  await expect(recordButton).toHaveClass(/recording/);
  await page.evaluate(() => window.__llActiveRecorder.stop());
  await expect(page.locator('#ll-new-word-playback-controls')).toBeVisible();
});

test('when the browser ends a recording the timer stops and the captured audio stays playable', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page);
  await openNewWordPanel(page);
  await page.clock.install();
  const recordButton = page.locator('#ll-new-word-record-btn');
  await recordButton.click();
  await page.evaluate(() => window.__llResolveRecorderMic());
  await expect(recordButton).toHaveClass(/recording/);
  await page.evaluate(() => window.__llActiveRecorder.stop());
  await expect(page.locator('#ll-new-word-playback-controls')).toBeVisible();
  const timer = page.locator('#ll-new-word-recording-timer');
  const duration = await timer.textContent();
  await page.clock.fastForward(5000);
  expect(await timer.textContent()).toBe(duration);
  expect(await page.evaluate(() => window.__llTrackStopCount)).toBeGreaterThan(0);
});

test('processed-review dialog contains focus and ignores Escape until the user chooses an action', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page, {
    mainRecorder: true,
    autoProcessRecordings: true
  });

  const recordButton = page.locator('#ll-record-btn');
  const reviewOverlay = page.locator('#ll-recording-review-overlay');
  const reviewDialog = page.locator('.ll-recording-review-shell');
  const outsideBefore = page.locator('#ll-recorder-outside-before');

  await recordButton.click();
  await page.evaluate(() => window.__llResolveRecorderMic());
  await expect(recordButton).toHaveClass(/recording/);
  await recordButton.click();

  await expect(reviewOverlay).toBeVisible({ timeout: 10000 });
  await expect(reviewDialog).toHaveAttribute('role', 'dialog');
  await expect(reviewDialog).toHaveAttribute('aria-modal', 'true');
  await expect(reviewDialog).toHaveAccessibleName('Review Processed Audio');
  await expect(outsideBefore).toHaveAttribute('inert', '');
  await expect.poll(() => page.evaluate(() => (
    document.querySelector('.ll-recording-review-shell')?.contains(document.activeElement) || false
  ))).toBe(true);

  await page.keyboard.press('Escape');
  await expect(reviewOverlay).toBeVisible();
  await expect(page.locator('.ll-review-file')).toBeVisible();

  await page.evaluate(() => {
    const outside = document.getElementById('ll-recorder-outside-before');
    outside.removeAttribute('inert');
    outside.focus();
  });
  await expect.poll(() => page.evaluate(() => (
    document.querySelector('.ll-recording-review-shell')?.contains(document.activeElement) || false
  ))).toBe(true);

  await page.locator('#ll-review-redo').click();
  await expect(reviewOverlay).toBeHidden();
  await expect(recordButton).toBeVisible();
  await expect(recordButton).toBeFocused();
  await expect(outsideBefore).not.toHaveAttribute('aria-hidden', 'true');
});

async function mountRecorderTrimReview(page) {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page, { mainRecorder: true, autoProcessRecordings: true });
  await page.addStyleTag({ content: '.ll-waveform-container { width: 600px; height: 80px; }' });
  const record = page.locator('#ll-record-btn');
  await record.click();
  await page.evaluate(() => window.__llResolveRecorderMic());
  await expect(record).toHaveClass(/recording/);
  await record.click();
  const review = page.locator('.ll-review-file');
  const audio = review.locator('audio');
  const save = page.locator('#ll-review-submit');
  await expect(audio).toHaveAttribute('src', /^blob:/);
  const original = await audio.getAttribute('src');
  await page.evaluate(() => {
    window.renders = [];
    window.renderImmediately = window.OfflineAudioContext.prototype.startRendering;
    window.OfflineAudioContext.prototype.startRendering = function () {
      return new Promise(resolve => window.renders.push(() => resolve(this.source.buffer)));
    };
    const send = window.XMLHttpRequest.prototype.send;
    window.XMLHttpRequest.prototype.send = function (body) {
      window.uploadWavSize = body.get('audio').size;
      return send.call(this, body);
    };
  });
  const cut = fraction => review.locator('.ll-trim-boundary.ll-start').evaluate((handle, x) => {
    const rect = handle.parentElement.getBoundingClientRect();
    handle.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    document.dispatchEvent(new MouseEvent('mousemove', { clientX: rect.left + x * rect.width }));
    document.dispatchEvent(new MouseEvent('mouseup'));
  }, fraction);
  return { cut, save, review, audio, record, original };
}

test('manual trims only allow the newest completed recorder preview to be uploaded', async ({ page }) => {
  const { cut, save, review, audio, original } = await mountRecorderTrimReview(page);
  await cut(0.25);
  await cut(0.50);
  await expect(save).toBeDisabled({ timeout: 1500 });
  await page.evaluate(() => window.renders[1]());
  await expect(save).toBeEnabled();
  await expect(audio).not.toHaveAttribute('src', original);
  const newest = await audio.getAttribute('src');
  await page.evaluate(() => window.renders[0]());
  await expect(audio).toHaveAttribute('src', newest);
  await page.clock.install();
  await cut(0.75);
  await expect(save).toBeDisabled();
  await page.clock.fastForward(30100);
  await expect(save).toBeEnabled({ timeout: 2000 });
  await expect(review.locator('.ll-trim-status')).toHaveText('Unable to process audio.');
  await expect(review.locator('.ll-trim-boundary.ll-start')).toHaveAttribute('data-position', '600');
  await page.evaluate(() => window.renders[2]());
  await expect(audio).toHaveAttribute('src', newest);
  await save.click();
  expect(await page.evaluate(() => window.uploadWavSize)).toBe(44 + 600 * 2);
});

test('a discarded trim cannot replace the audio uploaded after recording again', async ({ page }) => {
  const { cut, save, record, audio } = await mountRecorderTrimReview(page);
  await cut(0.50);
  await expect(save).toBeDisabled();
  await page.locator('#ll-review-redo').click();
  await page.evaluate(() => { window.OfflineAudioContext.prototype.startRendering = window.renderImmediately; });
  await record.click();
  await page.evaluate(() => window.__llResolveRecorderMic());
  await expect(record).toHaveClass(/recording/);
  await record.click();
  await expect(audio).toHaveAttribute('src', /^blob:/);
  await page.evaluate(() => window.renders[0]());
  await save.click();
  expect(await page.evaluate(() => window.uploadWavSize)).toBe(44 + 1200 * 2);
});

test('new-word recorder shows startup state immediately and defers preparation until save', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page);

  await openNewWordPanel(page);

  const recordButton = page.locator('#ll-new-word-record-btn');
  const recordIndicator = page.locator('#ll-new-word-recording-indicator');
  const levelMeter = page.locator('#ll-new-word-recording-meter');

  await expect(recordButton).toBeVisible({ timeout: 30000 });
  await recordButton.click();

  await expect(recordButton).toHaveClass(/starting/);
  await expect(recordIndicator).toHaveClass(/is-starting/);
  await expect.poll(() => page.evaluate(() => window.__llStartupTestState.prepareRequests)).toBe(0);

  await page.evaluate(() => {
    if (typeof window.__llResolveRecorderMic === 'function') {
      window.__llResolveRecorderMic();
    }
  });

  await expect(recordButton).toHaveClass(/recording/);
  await expect(recordButton).not.toHaveClass(/starting/);
  await expect(recordIndicator).not.toHaveClass(/is-starting/);
  await expect(recordIndicator).toHaveClass(/is-live/);
  await expect(levelMeter).toBeVisible();
  await expect.poll(async () => {
    return await page.evaluate(() => {
      return Array.from(document.querySelectorAll('#ll-new-word-recording-meter .ll-recording-meter-bar'))
        .some((bar) => parseFloat(bar.style.getPropertyValue('--level') || '0') > 0.08);
    });
  }).toBe(true);
  await expect.poll(() => page.evaluate(() => window.__llStartupTestState.prepareRequests)).toBe(0);
});

test('new-word recording waits for the current category type and ignores an aborted stale lookup', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page, {
    recordingTypeOrder: ['introduction', 'isolation']
  });
  await page.evaluate(() => {
    const originalFetch = window.fetch;
    window.__llCategoryTypeRequests = [];
    window.fetch = (url, options = {}) => {
      const body = options.body;
      const action = body && typeof body.get === 'function' ? String(body.get('action') || '') : '';
      if (action !== 'll_get_recording_types_for_category') {
        return originalFetch(url, options);
      }

      const request = {
        category: String(body.get('category') || ''),
        aborted: false,
        resolve: null
      };
      const promise = new Promise((resolve) => {
        request.resolve = (types) => resolve({
          ok: true,
          status: 200,
          statusText: 'OK',
          headers: {
            get(name) {
              return String(name || '').toLowerCase() === 'content-type' ? 'application/json' : null;
            }
          },
          async json() {
            return { success: true, data: { recording_types: types } };
          }
        });
      });
      if (options.signal) {
        request.aborted = options.signal.aborted;
        options.signal.addEventListener('abort', () => {
          request.aborted = true;
        }, { once: true });
      }
      window.__llCategoryTypeRequests.push(request);
      return promise;
    };
  });

  await openNewWordPanel(page);
  await expect.poll(() => page.evaluate(() => window.__llCategoryTypeRequests.length)).toBe(1);
  await page.evaluate(() => {
    const select = document.getElementById('ll-new-word-category');
    const option = document.createElement('option');
    option.value = 'second-category';
    option.textContent = 'Second category';
    select.appendChild(option);
    select.value = option.value;
    select.dispatchEvent(new Event('change', { bubbles: true }));
  });
  await expect.poll(() => page.evaluate(() => window.__llCategoryTypeRequests.length)).toBe(2);
  expect(await page.evaluate(() => ({
    firstCategory: window.__llCategoryTypeRequests[0].category,
    firstAborted: window.__llCategoryTypeRequests[0].aborted,
    secondCategory: window.__llCategoryTypeRequests[1].category
  }))).toEqual({
    firstCategory: 'uncategorized',
    firstAborted: true,
    secondCategory: 'second-category'
  });

  const recordButton = page.locator('#ll-new-word-record-btn');
  await recordButton.click();
  await expect(recordButton).toHaveClass(/starting/);
  expect(await page.evaluate(() => ({
    typeRequests: window.__llCategoryTypeRequests.length,
    micRequests: window.__llGetUserMediaCalls
  }))).toEqual({ typeRequests: 2, micRequests: 0 });

  await page.evaluate(() => {
    window.__llCategoryTypeRequests[0].resolve([
      { slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }
    ]);
  });
  await page.waitForTimeout(100);
  expect(await page.evaluate(() => window.__llGetUserMediaCalls)).toBe(0);

  await page.evaluate(() => {
    window.__llCategoryTypeRequests[1].resolve([
      { slug: 'introduction', name: 'Introduction', label: 'Introduction', icon: '' }
    ]);
  });
  await expect.poll(() => page.evaluate(() => window.__llGetUserMediaCalls)).toBe(1);
  await expect(page.locator('#ll-new-word-recording-type-label')).toHaveText('Introduction');
  await expect(recordButton).toHaveClass(/starting/);

  await page.evaluate(() => window.__llResolveRecorderMic?.());
  await expect(recordButton).toHaveClass(/recording/);
});

for (const phase of ['headers', 'body']) {
  test(`new-word category type timeout at ${phase} aborts the lookup and restores a usable recorder`, async ({ page }) => {
    await checkCategoryTypeTimeout(page, phase);
  });
}

async function checkCategoryTypeTimeout(page, phase) {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page);
  await page.clock.install();
  await page.evaluate(phase => {
    const originalFetch = window.fetch;
    window.__llNeverResolvingCategoryTypeRequest = {
      aborted: false,
      requests: 0
    };
    window.fetch = (url, options = {}) => {
      const body = options.body;
      const action = body && typeof body.get === 'function' ? String(body.get('action') || '') : '';
      if (action !== 'll_get_recording_types_for_category') {
        return originalFetch(url, options);
      }

      window.__llNeverResolvingCategoryTypeRequest.requests += 1;
      if (options.signal) {
        window.__llNeverResolvingCategoryTypeRequest.aborted = options.signal.aborted;
        options.signal.addEventListener('abort', () => {
          window.__llNeverResolvingCategoryTypeRequest.aborted = true;
        }, { once: true });
      }
      if (phase === 'body') {
        return Promise.resolve({ ok: true, headers: { get: () => 'application/json' }, json: () => new Promise(() => {}) });
      }
      return new Promise(() => {});
    };
  }, phase);

  await openNewWordPanel(page);
  await expect.poll(() => page.evaluate(() => window.__llNeverResolvingCategoryTypeRequest.requests)).toBe(1);

  const recordButton = page.locator('#ll-new-word-record-btn');
  const categorySelect = page.locator('#ll-new-word-category');
  const status = page.locator('#ll-new-word-status');
  await recordButton.click();
  await expect(recordButton).toHaveClass(/starting/);
  await expect(categorySelect).toBeDisabled();
  expect(await page.evaluate(() => window.__llGetUserMediaCalls)).toBe(0);

  await page.clock.runFor(20001);

  await expect.poll(() => page.evaluate(() => window.__llNeverResolvingCategoryTypeRequest.aborted)).toBe(true);
  await expect(recordButton).not.toHaveClass(/starting/);
  await expect(recordButton).toBeEnabled();
  await expect(categorySelect).toBeEnabled();
  await expect(status).toBeVisible();
  await expect(status).toHaveText('Request failed');
  expect(await page.evaluate(() => window.__llGetUserMediaCalls)).toBe(0);

  await page.evaluate(() => {
    const originalFetch = window.fetch;
    window.fetch = (url, options = {}) => {
      const body = options.body;
      const action = body && typeof body.get === 'function' ? String(body.get('action') || '') : '';
      if (action !== 'll_get_recording_types_for_category') {
        return originalFetch(url, options);
      }
      return Promise.resolve({
        ok: true,
        status: 200,
        statusText: 'OK',
        headers: {
          get(name) {
            return String(name || '').toLowerCase() === 'content-type' ? 'application/json' : null;
          }
        },
        async json() {
          return {
            success: true,
            data: {
              recording_types: [
                { slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }
              ]
            }
          };
        }
      });
    };
  });

  await recordButton.click();
  await expect.poll(() => page.evaluate(() => window.__llGetUserMediaCalls)).toBe(1);
  await page.evaluate(() => window.__llResolveRecorderMic?.());
  await expect(recordButton).toHaveClass(/recording/);
}

test('new-word recording locks its category and type context until capture is discarded', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page, {
    recordingTypeOrder: ['introduction', 'isolation']
  });

  await openNewWordPanel(page);
  const recordButton = page.locator('#ll-new-word-record-btn');
  const backButton = page.locator('#ll-new-word-back');
  const categorySelect = page.locator('#ll-new-word-category');
  const createCategory = page.locator('#ll-new-word-create-category');
  const typeCheckbox = page.locator('.ll-new-word-types input[value="introduction"]');

  const initialCategory = await categorySelect.inputValue();
  const initialCreateState = await createCategory.isChecked();
  const initialTypeState = await typeCheckbox.isChecked();

  await recordButton.click();
  await expect(recordButton).toHaveClass(/starting/);
  await expect(backButton).toBeDisabled();
  await expect(categorySelect).toBeDisabled();
  await expect(createCategory).toBeDisabled();
  await expect(typeCheckbox).toBeDisabled();

  await page.evaluate(() => {
    const category = document.getElementById('ll-new-word-category');
    const create = document.getElementById('ll-new-word-create-category');
    const type = document.querySelector('.ll-new-word-types input[value="introduction"]');
    category.disabled = false;
    category.value = '__different_category__';
    category.dispatchEvent(new Event('change', { bubbles: true }));
    create.disabled = false;
    create.checked = !create.checked;
    create.dispatchEvent(new Event('change', { bubbles: true }));
    type.disabled = false;
    type.checked = !type.checked;
    type.dispatchEvent(new Event('change', { bubbles: true }));
  });

  await expect(categorySelect).toHaveValue(initialCategory);
  await expect(createCategory).toHaveJSProperty('checked', initialCreateState);
  await expect(typeCheckbox).toHaveJSProperty('checked', initialTypeState);
  await expect(categorySelect).toBeDisabled();
  await expect(createCategory).toBeDisabled();
  await expect(typeCheckbox).toBeDisabled();

  await page.evaluate(() => window.__llResolveRecorderMic?.());
  await expect(recordButton).toHaveClass(/recording/);
  await expect(backButton).toBeDisabled();
  await recordButton.click();

  await expect(page.locator('#ll-new-word-start')).toBeEnabled();
  await expect(backButton).toBeDisabled();
  await page.locator('#ll-new-word-redo-btn').click();
  await expect(backButton).toBeEnabled();
  await expect(categorySelect).toBeEnabled();
  await expect(typeCheckbox).toBeEnabled();
  await expect.poll(() => page.evaluate(() => window.__llTrackStopCount)).toBeGreaterThan(0);
});

test('redo revokes the retired recorder playback blob URL', async ({ page }) => {
  await page.addInitScript(() => {
    const createObjectUrl = URL.createObjectURL.bind(URL);
    const revokeObjectUrl = URL.revokeObjectURL.bind(URL);
    window.__llCreatedBlobUrls = [];
    window.__llRevokedBlobUrls = [];
    URL.createObjectURL = (blob) => {
      const url = createObjectUrl(blob);
      window.__llCreatedBlobUrls.push(url);
      return url;
    };
    URL.revokeObjectURL = (url) => {
      window.__llRevokedBlobUrls.push(String(url || ''));
      return revokeObjectUrl(url);
    };
  });
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page);
  await openNewWordPanel(page);

  const recordButton = page.locator('#ll-new-word-record-btn');
  await recordButton.click();
  await page.evaluate(() => window.__llResolveRecorderMic?.());
  await expect(recordButton).toHaveClass(/recording/);
  await recordButton.click();
  await expect.poll(() => page.evaluate(() => window.__llCreatedBlobUrls.length)).toBe(1);

  const activeUrl = await page.evaluate(() => window.__llCreatedBlobUrls[0]);
  expect(await page.evaluate(() => window.__llRevokedBlobUrls.length)).toBe(0);
  await page.locator('#ll-new-word-redo-btn').click();

  await expect.poll(() => page.evaluate(() => window.__llRevokedBlobUrls)).toEqual([activeUrl]);
  await expect(page.locator('#ll-new-word-playback-audio')).not.toHaveAttribute('src', /blob:/);
});

test('persisted pagehide preserves recorder playback until a real unload', async ({ page }) => {
  await page.addInitScript(() => {
    const createObjectUrl = URL.createObjectURL.bind(URL);
    const revokeObjectUrl = URL.revokeObjectURL.bind(URL);
    window.__llCreatedBlobUrls = [];
    window.__llRevokedBlobUrls = [];
    URL.createObjectURL = (blob) => {
      const url = createObjectUrl(blob);
      window.__llCreatedBlobUrls.push(url);
      return url;
    };
    URL.revokeObjectURL = (url) => {
      window.__llRevokedBlobUrls.push(String(url || ''));
      return revokeObjectUrl(url);
    };
  });
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page);
  await openNewWordPanel(page);

  const recordButton = page.locator('#ll-new-word-record-btn');
  const playbackAudio = page.locator('#ll-new-word-playback-audio');
  await recordButton.click();
  await page.evaluate(() => window.__llResolveRecorderMic?.());
  await expect(recordButton).toHaveClass(/recording/);
  await recordButton.click();
  await expect.poll(() => page.evaluate(() => window.__llCreatedBlobUrls.length)).toBe(1);

  const activeUrl = await page.evaluate(() => window.__llCreatedBlobUrls[0]);
  await expect(playbackAudio).toHaveAttribute('src', activeUrl);
  await page.evaluate(() => {
    const event = new Event('pagehide');
    Object.defineProperty(event, 'persisted', { value: true });
    window.dispatchEvent(event);
  });

  expect(await page.evaluate(() => window.__llRevokedBlobUrls.slice())).toEqual([]);
  await expect(playbackAudio).toHaveAttribute('src', activeUrl);

  await page.evaluate(() => {
    const event = new Event('pagehide');
    Object.defineProperty(event, 'persisted', { value: false });
    window.dispatchEvent(event);
  });
  await expect.poll(() => page.evaluate(() => window.__llRevokedBlobUrls)).toEqual([activeUrl]);
  await expect(playbackAudio).not.toHaveAttribute('src', /blob:/);
});

test('overview new-word recording submits the selected type and keeps later types in the panel', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page, {
    recordingTypeOrder: ['introduction', 'isolation'],
    remainingTypesAfterUpload: ['isolation']
  });

  await openNewWordPanel(page);

  await page.locator('#ll-new-word-create-category').check();
  await page.locator('#ll-new-word-category-name').fill('Two-type category');
  await page.locator('.ll-new-word-recording .ll-keep-mic-input').check();
  await page.locator('.ll-new-word-types input[value="introduction"]').check();

  const recordButton = page.locator('#ll-new-word-record-btn');
  await recordButton.click();
  await page.evaluate(() => window.__llResolveRecorderMic?.());
  await expect(recordButton).toHaveClass(/recording/);
  await recordButton.click();

  const saveButton = page.locator('#ll-new-word-start');
  await expect(saveButton).toBeVisible();
  await expect(saveButton).toBeEnabled();
  await saveButton.click();

  await expect.poll(() => page.evaluate(() => window.__llStartupTestState.uploadRecordingTypes)).toEqual([
    'introduction'
  ]);
  await expect(page.locator('#ll-new-word-overlay')).toBeVisible();
  await expect(page.locator('#ll-new-word-panel')).toBeVisible();
  await expect(page.locator('.ll-recording-main')).toHaveCount(0);
  await expect(page.locator('#ll-recording-type')).toBeHidden();
  await expect(page.locator('#ll-recording-type')).toHaveValue('isolation');
  await expect(page.locator('#ll-new-word-recording-type-label')).toHaveText('Isolation');
  await expect(recordButton).toBeVisible();
  await expect(recordButton).toBeEnabled();
  await recordButton.click();
  await expect(recordButton).toHaveClass(/recording/);
  expect(await page.evaluate(() => window.__llCaptureRequests.length)).toBe(1);
  await recordButton.click();
  await page.locator('#ll-new-word-redo-btn').click();
  await page.locator('#ll-new-word-back').click();
  expect(await page.evaluate(() => window.__llTakes[1].stream.active)).toBe(false);
});

test('new-word redo keeps entered text and translation intact', async ({ page }) => {
  await installFakeRecorderRuntime(page);
  await mountNewWordRecorderFixture(page, {
    transcribeData: {
      transcript: 'auto transcript',
      translation: 'auto translation'
    }
  });

  await openNewWordPanel(page);

  const targetInput = page.locator('#ll-new-word-text-target');
  const translationInput = page.locator('#ll-new-word-text-translation');
  const recordButton = page.locator('#ll-new-word-record-btn');

  await expect(targetInput).toBeVisible({ timeout: 30000 });
  await targetInput.fill('entered word');
  await translationInput.fill('entered translation');

  await recordButton.click();
  await page.evaluate(() => {
    if (typeof window.__llResolveRecorderMic === 'function') {
      window.__llResolveRecorderMic();
    }
  });
  await expect(recordButton).toHaveClass(/recording/);

  await recordButton.click();

  const redoSelectorHandle = await page.waitForFunction(() => {
    const isVisible = (node) => {
      return !!node
        && node instanceof HTMLElement
        && node.offsetParent !== null
        && window.getComputedStyle(node).visibility !== 'hidden';
    };

    const reviewRedo = document.querySelector('#ll-review-redo');
    if (isVisible(reviewRedo)) {
      return '#ll-review-redo';
    }

    const inlineRedo = document.querySelector('#ll-new-word-redo-btn');
    if (isVisible(inlineRedo)) {
      return '#ll-new-word-redo-btn';
    }

    return false;
  });
  const redoSelector = await redoSelectorHandle.jsonValue();
  await page.locator(redoSelector).click();

  await expect(targetInput).toHaveValue('entered word');
  await expect(translationInput).toHaveValue('entered translation');
  await expect(recordButton).toBeVisible();
});

test('new-word recorder shows a visible error when no microphone is available', async ({ page }) => {
  await page.addInitScript(() => {
    const mediaDevices = {
      getUserMedia() {
        const error = new Error('Requested device not found');
        error.name = 'NotFoundError';
        return Promise.reject(error);
      },
      enumerateDevices: async () => []
    };

    try {
      Object.defineProperty(navigator, 'mediaDevices', {
        value: mediaDevices,
        configurable: true
      });
    } catch (_) {
      navigator.mediaDevices = mediaDevices;
    }
  });
  await mountNewWordRecorderFixture(page);

  await openNewWordPanel(page);

  const recordButton = page.locator('#ll-new-word-record-btn');
  const status = page.locator('#ll-new-word-status');

  await expect(recordButton).toBeVisible({ timeout: 30000 });
  await recordButton.click();

  await expect(status).toBeVisible({ timeout: 30000 });
  await expect(status).toContainText(/No microphone found|No input devices detected|Could not access microphone/i);
  await expect(recordButton).not.toHaveClass(/recording/);
  await expect(recordButton).not.toHaveClass(/starting/);
});

test('new-word recorder closes from the header button and backdrop on non-fullscreen layouts', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await mountNewWordRecorderFixture(page);

  await openNewWordPanel(page);

  const overlay = page.locator('#ll-new-word-overlay');
  const panel = page.locator('#ll-new-word-panel');
  const backdrop = page.locator('.ll-new-word-overlay-backdrop');
  const closeButton = page.locator('#ll-new-word-back');
  const newWordToggle = page.locator('#ll-new-word-toggle');

  await expect(overlay).toBeVisible({ timeout: 30000 });
  await expect(panel).toBeVisible();
  await expect(closeButton).toBeVisible();
  await expect(page.getByRole('button', { name: /back to existing words/i })).toHaveCount(0);

  await backdrop.click({ position: { x: 20, y: 20 } });
  await expect(overlay).toBeHidden();

  if (
    (await newWordToggle.count()) > 0
    && await newWordToggle.isVisible()
    && await newWordToggle.isEnabled()
  ) {
    await newWordToggle.click();
  }

  await expect(overlay).toBeVisible();
  await closeButton.click();
  await expect(overlay).toBeHidden();
});
