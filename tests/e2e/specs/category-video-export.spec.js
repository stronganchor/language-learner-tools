const { test, expect } = require('@playwright/test');
const path = require('node:path');
const fs = require('node:fs/promises');

const rendererPath = path.resolve(__dirname, '../../../js/category-video-renderer.js');

// These tests use the real canvas, AudioContext, MediaRecorder and media decoder.
// Fixture pictures and PCM audio are generated locally; WordPress is not needed.
async function mountRenderer(page) {
  await page.setContent('<button id="activate">Start video tools</button><canvas id="video"></canvas>');
  await page.click('#activate');
  await page.addScriptTag({ path: rendererPath });
  await page.evaluate(async () => {
    const urls = [];
    function blobUrl(blob) {
      const url = URL.createObjectURL(blob);
      urls.push(url);
      return url;
    }
    function audioUrl(frequency) {
      const rate = 24000;
      const samples = Math.round(rate * 0.35);
      const bytes = new ArrayBuffer(44 + samples * 2);
      const view = new DataView(bytes);
      function text(offset, value) {
        for (let i = 0; i < value.length; i += 1) view.setUint8(offset + i, value.charCodeAt(i));
      }
      text(0, 'RIFF');
      view.setUint32(4, 36 + samples * 2, true);
      text(8, 'WAVE');
      text(12, 'fmt ');
      view.setUint32(16, 16, true);
      view.setUint16(20, 1, true);
      view.setUint16(22, 1, true);
      view.setUint32(24, rate, true);
      view.setUint32(28, rate * 2, true);
      view.setUint16(32, 2, true);
      view.setUint16(34, 16, true);
      text(36, 'data');
      view.setUint32(40, samples * 2, true);
      for (let i = 0; i < samples; i += 1) {
        const fade = Math.min(1, i / 240, (samples - i) / 240);
        view.setInt16(44 + i * 2, Math.sin(i * frequency * Math.PI * 2 / rate) * 12000 * fade, true);
      }
      return blobUrl(new Blob([bytes], { type: 'audio/wav' }));
    }
    async function imageUrl(color) {
      const picture = document.createElement('canvas');
      picture.width = 300;
      picture.height = 240;
      const ctx = picture.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, 300, 240);
      ctx.fillStyle = color;
      ctx.beginPath();
      ctx.arc(150, 120, 80, 0, Math.PI * 2);
      ctx.fill();
      return blobUrl(await new Promise(resolve => picture.toBlob(resolve, 'image/png')));
    }
    window.videoFixture = {
      urls,
      progress: [],
      items: [
        { id: 101, text: 'Sêv — ı ş ê', translation: 'apple', image_url: await imageUrl('#d93737'), audio_url: audioUrl(440) },
        { id: 102, text: 'Muz', translation: 'banana', image_url: await imageUrl('#f0c737'), audio_url: audioUrl(660) }
      ],
      options: { layout: 'portrait', repeats: 1, gap: 0.5, recall: 0, showText: true, title: 'Fruit' }
    };
    window.videoRenderer = window.LLToolsCategoryVideoRenderer.create({
      canvas: document.querySelector('#video'),
      onProgress: update => window.videoFixture.progress.push(update)
    });
    window.inspectVideoExport = async (result) => {
      const element = document.createElement('video');
      element.muted = true;
      element.playsInline = true;
      const url = blobUrl(result.blob);
      const metadata = new Promise((resolve, reject) => {
        element.onloadedmetadata = resolve;
        element.onerror = () => reject(new Error('The exported video cannot be decoded.'));
      });
      element.src = url;
      document.body.appendChild(element);
      await metadata;
      const stream = element.captureStream();
      await element.play();
      const deadline = performance.now() + 3000;
      while (stream.getTracks().length < 2 && performance.now() < deadline) {
        await new Promise(resolve => setTimeout(resolve, 20));
      }
      const decoder = new AudioContext();
      const decodedAudio = await decoder.decodeAudioData(await result.blob.arrayBuffer());
      const samples = decodedAudio.getChannelData(0);
      let peak = 0;
      let squares = 0;
      for (const value of samples) {
        peak = Math.max(peak, Math.abs(value));
        squares += value * value;
      }
      await decoder.close();
      const properties = {
        width: element.videoWidth,
        height: element.videoHeight,
        tracks: stream.getTracks().map(track => track.kind).sort(),
        mimeType: result.mimeType,
        extension: result.extension,
        duration: result.duration,
        bytes: result.blob.size,
        audioPeak: peak,
        audioRms: Math.sqrt(squares / samples.length),
        base64: await new Promise(resolve => {
          const reader = new FileReader();
          reader.onload = () => resolve(reader.result.slice(reader.result.indexOf(';base64,') + 8));
          reader.readAsDataURL(result.blob);
        })
      };
      element.pause();
      stream.getTracks().forEach(track => track.stop());
      element.removeAttribute('src');
      element.load();
      element.remove();
      return properties;
    };
  });
}

test.afterEach(async ({ page }) => {
  await page.evaluate(() => {
    if (window.videoRenderer) window.videoRenderer.dispose();
    if (window.videoFixture) window.videoFixture.urls.forEach(url => URL.revokeObjectURL(url));
  });
});

test('category video exports a playable portrait with real picture and audio tracks', async ({ page }, testInfo) => {
  await mountRenderer(page);
  const video = await page.evaluate(async () => {
    await window.videoRenderer.prepare(window.videoFixture.items, window.videoFixture.options);
    window.videoRenderer.draw(0);
    return window.inspectVideoExport(await window.videoRenderer.play({ record: true }));
  });
  expect(video.width).toBe(1080);
  expect(video.height).toBe(1920);
  expect(video.tracks).toEqual(['audio', 'video']);
  expect(video.audioPeak).toBeGreaterThan(0.1);
  expect(video.audioRms).toBeGreaterThan(0.01);
  expect(video.bytes).toBeGreaterThan(5000);
  expect(video.duration).toBeGreaterThanOrEqual(1.7);
  expect(video.duration).toBeLessThan(10);
  expect(video.mimeType).toMatch(/^video\/(webm|mp4)/);
  expect(video.extension).toMatch(/^(webm|mp4)$/);
  const outputPath = testInfo.outputPath(`category-video-fixture.${video.extension}`);
  await fs.writeFile(outputPath, Buffer.from(video.base64, 'base64'));
  await testInfo.attach('category-video-fixture', { path: outputPath, contentType: video.mimeType });
});

test('category video cancels recording and can create a fresh recording afterward', async ({ page }) => {
  await mountRenderer(page);
  await page.evaluate(async () => {
    await window.videoRenderer.prepare(window.videoFixture.items, {
      ...window.videoFixture.options, repeats: 3, gap: 1, recall: 2
    });
    window.cancelledVideo = window.videoRenderer.play({ record: true }).then(
      result => ({ completed: true, hasBlob: Boolean(result && result.blob) }),
      error => ({ completed: false, name: error.name, message: error.message })
    );
  });
  await expect.poll(() => page.evaluate(() => window.videoFixture.progress.length)).toBeGreaterThan(0);
  const cancellation = await page.evaluate(async () => {
    window.videoRenderer.cancel();
    return window.cancelledVideo;
  });
  expect(cancellation.completed).toBe(false);
  const video = await page.evaluate(async () => {
    await window.videoRenderer.prepare(window.videoFixture.items.slice(0, 1), {
      ...window.videoFixture.options, layout: 'square'
    });
    return window.inspectVideoExport(await window.videoRenderer.play({ record: true }));
  });
  expect(video.width).toBe(video.height);
  expect(video.tracks).toEqual(['audio', 'video']);
  expect(video.bytes).toBeGreaterThan(2000);
});

test('category video refuses an unreadable image or audio and recovers with valid media', async ({ page }) => {
  await mountRenderer(page);
  const results = await page.evaluate(async () => {
    const outcomes = [];
    for (const field of ['image_url', 'audio_url']) {
      const badUrl = URL.createObjectURL(new Blob(['invalid media bytes'], {
        type: field === 'image_url' ? 'image/png' : 'audio/wav'
      }));
      window.videoFixture.urls.push(badUrl);
      try {
        await window.videoRenderer.prepare([{ ...window.videoFixture.items[0], [field]: badUrl }], window.videoFixture.options);
        outcomes.push({ field, rejected: false });
      } catch (error) {
        outcomes.push({ field, rejected: true, message: error.message });
      }
    }
    await window.videoRenderer.prepare(window.videoFixture.items.slice(0, 1), {
      ...window.videoFixture.options, layout: 'landscape'
    });
    window.videoRenderer.draw(0);
    return { outcomes, width: document.querySelector('#video').width, height: document.querySelector('#video').height };
  });
  expect(results.outcomes).toHaveLength(2);
  for (const outcome of results.outcomes) {
    expect(outcome.rejected, outcome.field).toBe(true);
    expect(outcome.message).toBeTruthy();
  }
  expect(results.width).toBe(1920);
  expect(results.height).toBe(1080);
});

test('category video hides the answer during recall time and honors pictures-only playback', async ({ page }) => {
  await mountRenderer(page);
  const frames = await page.evaluate(async () => {
    const canvas = document.querySelector('#video');
    const context = canvas.getContext('2d');
    const fillRect = context.fillRect.bind(context);
    const fillText = context.fillText.bind(context);
    let text = [];
    let phase = 'recall';
    const observed = [];
    // Observe actual drawing calls without replacing any rendering or media APIs.
    context.fillRect = (...args) => {
      if (args[0] === 0 && args[1] === 0 && args[2] === canvas.width && args[3] === canvas.height) text = [];
      return fillRect(...args);
    };
    context.fillText = (...args) => { text.push(args[0]); return fillText(...args); };
    const updates = window.videoFixture.progress;
    updates.push = (update) => {
      if (update.phase === 'playing') observed.push({ phase, elapsed: update.elapsed, visible: text.includes(window.videoFixture.items[0].text) });
      return Array.prototype.push.call(updates, update);
    };
    await window.videoRenderer.prepare(window.videoFixture.items.slice(0, 1), {
      ...window.videoFixture.options, recall: 0.5
    });
    await window.videoRenderer.play();
    phase = 'pictures';
    await window.videoRenderer.prepare(window.videoFixture.items.slice(0, 1), {
      ...window.videoFixture.options, showText: false
    });
    await window.videoRenderer.play();
    return observed;
  });
  const beforeAnswer = frames.filter(frame => frame.phase === 'recall' && frame.elapsed < 0.5);
  const afterAnswer = frames.filter(frame => frame.phase === 'recall' && frame.elapsed >= 0.5);
  const picturesOnly = frames.filter(frame => frame.phase === 'pictures');
  expect(beforeAnswer.length).toBeGreaterThan(0);
  expect(afterAnswer.length).toBeGreaterThan(0);
  expect(picturesOnly.length).toBeGreaterThan(0);
  expect(beforeAnswer.every(frame => !frame.visible)).toBe(true);
  expect(afterAnswer.every(frame => frame.visible)).toBe(true);
  expect(picturesOnly.every(frame => !frame.visible)).toBe(true);
});

test('category video retains fitted images and reuses text measurements during redraws', async ({ page }, testInfo) => {
  await mountRenderer(page);
  const layouts = await page.evaluate(async () => {
    const output = document.querySelector('#video');
    const context = output.getContext('2d');
    const picture = document.createElement('canvas');
    picture.width = picture.height = 1600;
    const pictureContext = picture.getContext('2d');
    pictureContext.fillStyle = '#d93737';
    pictureContext.fillRect(0, 0, picture.width, picture.height);
    const url = URL.createObjectURL(await new Promise(resolve => picture.toBlob(resolve, 'image/png')));
    window.videoFixture.urls.push(url);
    const base = window.videoFixture.items[0];
    const items = Array.from({ length: 30 }, (_, index) => ({
      ...base, id: index + 1, text: base.text + ' ' + (index + 1), image_url: url
    }));
    let measurements = 0;
    let lastImage;
    const measure = context.measureText.bind(context);
    context.measureText = (...args) => { measurements++; return measure(...args); };
    const draw = context.drawImage.bind(context);
    context.drawImage = (image, x, y, width, height) => {
      lastImage = { width: image.width, height: image.height, x, y, drawnWidth: width, drawnHeight: height };
      return draw(image, x, y, width, height);
    };

    const results = {};
    for (const layout of ['portrait', 'landscape', 'square']) {
      const prepared = await window.videoRenderer.prepare(items, { ...window.videoFixture.options, layout });
      const footprint = [];
      for (let index = 0; index < items.length; index++) {
        window.videoRenderer.draw(index);
        footprint.push(lastImage);
      }
      const beforeRedraws = measurements;
      for (let frame = 0; frame < 30; frame++) window.videoRenderer.draw(0);
      const center = context.getImageData(lastImage.x + lastImage.drawnWidth / 2,
        lastImage.y + lastImage.drawnHeight / 2, 1, 1);
      results[layout] = {
        prepared,
        footprint,
        imagePixels: footprint.reduce((sum, image) => sum + image.width * image.height, 0),
        repeatedMeasurements: measurements - beforeRedraws,
        centerColor: Array.from(center.data)
      };
    }
    return results;
  });

  await testInfo.attach('category-video-image-pixels-and-measurements', {
    body: Buffer.from(JSON.stringify(layouts)), contentType: 'application/json'
  });

  const expected = {
    portrait: { width: 1080, height: 1920, edge: 872, x: 104, y: 359.5 },
    landscape: { width: 1920, height: 1080, edge: 680, x: 262, y: 202 },
    square: { width: 1080, height: 1080, edge: 546, x: 267, y: 174 }
  };
  for (const [layout, geometry] of Object.entries(expected)) {
    const actual = layouts[layout];
    expect(actual.prepared).toMatchObject({ width: geometry.width, height: geometry.height, itemCount: 30 });
    expect(actual.imagePixels).toBe(30 * geometry.edge ** 2);
    expect(actual.repeatedMeasurements).toBe(0);
    expect(actual.centerColor).toEqual([217, 55, 55, 255]);
    for (const image of actual.footprint) {
      expect(image.width).toBe(geometry.edge);
      expect(image.height).toBe(geometry.edge);
      expect(image.x).toBeCloseTo(geometry.x, 6);
      expect(image.y).toBeCloseTo(geometry.y, 6);
      expect(image.drawnWidth).toBeCloseTo(geometry.edge, 6);
      expect(image.drawnHeight).toBeCloseTo(geometry.edge, 6);
    }
  }
});

test('category video rejects known long or oversized PCM audio before admitting a native decoder', async ({ page }) => {
  await mountRenderer(page);
  const results = await page.evaluate(async () => {
    const originalDecode = AudioContext.prototype.decodeAudioData;
    let calls = 0;
    AudioContext.prototype.decodeAudioData = function (...args) { calls++; return originalDecode.apply(this, args); };
    const rate = 8000;
    const samples = 31 * rate;
    const bytes = new ArrayBuffer(44 + samples * 2);
    const view = new DataView(bytes);
    const text = (offset, value) => Array.from(value).forEach((letter, index) => view.setUint8(offset + index, letter.charCodeAt(0)));
    text(0, 'RIFF'); view.setUint32(4, bytes.byteLength - 8, true); text(8, 'WAVE'); text(12, 'fmt ');
    view.setUint32(16, 16, true); view.setUint16(20, 1, true); view.setUint16(22, 1, true);
    view.setUint32(24, rate, true); view.setUint32(28, rate * 2, true); view.setUint16(32, 2, true); view.setUint16(34, 16, true);
    text(36, 'data'); view.setUint32(40, samples * 2, true);
    const knownPcm = URL.createObjectURL(new Blob([bytes], { type: 'audio/wav' }));
    window.videoFixture.urls.push(knownPcm);
    const outcomes = [];
    try {
      await window.videoRenderer.prepare([{ ...window.videoFixture.items[0], audio_url: knownPcm }], window.videoFixture.options);
    } catch (error) { outcomes.push(error.code); }
    // 9.6 MB of encoded PCM would expand past the 96 MiB retained-PCM budget
    // at Chromium's output rate. The decoder spy must remain untouched.
    const multiBytes = new ArrayBuffer(44 + 30 * rate * 20 * 2);
    new Uint8Array(multiBytes).set(new Uint8Array(bytes, 0, 44));
    const multiView = new DataView(multiBytes);
    multiView.setUint32(4, multiBytes.byteLength - 8, true); multiView.setUint16(22, 20, true);
    multiView.setUint32(28, rate * 40, true); multiView.setUint16(32, 40, true); multiView.setUint32(40, multiBytes.byteLength - 44, true);
    const largePcm = URL.createObjectURL(new Blob([multiBytes], { type: 'audio/wav' }));
    window.videoFixture.urls.push(largePcm);
    try {
      await window.videoRenderer.prepare([{ ...window.videoFixture.items[0], audio_url: largePcm }], window.videoFixture.options);
    } catch (error) { outcomes.push(error.code); }
    const originalAudio = window.Audio;
    window.Audio = class {
      constructor() { this.duration = 900; }
      set src(value) { if (value) queueMicrotask(() => this.onloadedmetadata?.()); }
      removeAttribute() {}
      load() {}
    };
    const compressed = URL.createObjectURL(new Blob(['metadata-only synthetic compressed recording'], { type: 'audio/mpeg' }));
    window.videoFixture.urls.push(compressed);
    try {
      await window.videoRenderer.prepare([{ ...window.videoFixture.items[0], audio_url: compressed }], window.videoFixture.options);
    } catch (error) { outcomes.push(error.code); }
    finally { window.Audio = originalAudio; AudioContext.prototype.decodeAudioData = originalDecode; }
    return { calls, outcomes };
  });
  expect(results.outcomes).toEqual(['audio_too_long', 'memory_limit', 'audio_too_long']);
  expect(results.calls).toBe(0);
});

test('category video serializes native decodes across canceled preparation and renderer replacement', async ({ page }) => {
  await mountRenderer(page);
  await page.evaluate(() => {
    const originalDecode = AudioContext.prototype.decodeAudioData;
    const originalArrayBuffer = Blob.prototype.arrayBuffer;
    window.decodeProbe = { active: 0, maximum: 0, calls: 0, buffers: 0, releases: [] };
    Blob.prototype.arrayBuffer = function () { window.decodeProbe.buffers++; return originalArrayBuffer.call(this); };
    AudioContext.prototype.decodeAudioData = function (...args) {
      const probe = window.decodeProbe;
      probe.calls++; probe.active++; probe.maximum = Math.max(probe.maximum, probe.active);
      return new Promise((resolve, reject) => {
        probe.releases.push(() => originalDecode.apply(this, args).then(
          audio => { probe.active--; resolve(audio); }, error => { probe.active--; reject(error); }
        ));
      });
    };
    window.firstPreparation = window.videoRenderer.prepare(window.videoFixture.items.slice(0, 1), window.videoFixture.options).then(
      () => 'completed', error => error.code
    );
  });
  await expect.poll(() => page.evaluate(() => window.decodeProbe.calls)).toBe(1);
  await page.evaluate(() => {
    window.videoRenderer.cancel();
    const canvas = document.createElement('canvas'); document.body.append(canvas);
    window.replacementRenderer = window.LLToolsCategoryVideoRenderer.create({ canvas });
    window.replacementPreparation = window.replacementRenderer.prepare(window.videoFixture.items.slice(0, 1), window.videoFixture.options);
  });
  await expect.poll(() => page.evaluate(() => window.decodeProbe.buffers)).toBeGreaterThanOrEqual(2);
  expect(await page.evaluate(() => window.decodeProbe.calls)).toBe(1);
  await page.evaluate(() => window.decodeProbe.releases.shift()());
  await expect.poll(() => page.evaluate(() => window.decodeProbe.calls)).toBe(2);
  await page.evaluate(() => window.decodeProbe.releases.shift()());
  expect(await page.evaluate(() => window.firstPreparation)).toBe('canceled');
  expect((await page.evaluate(() => window.replacementPreparation)).itemCount).toBe(1);
  expect(await page.evaluate(() => window.decodeProbe.maximum)).toBe(1);
});

test('category video accepts a short browser recording without a declared duration', async ({ page }) => {
  await mountRenderer(page);
  const prepared = await page.evaluate(async () => {
    const context = new AudioContext();
    await context.resume();
    const output = context.createMediaStreamDestination();
    const oscillator = context.createOscillator();
    oscillator.connect(output);
    const recorder = new MediaRecorder(output.stream, { mimeType: 'audio/webm;codecs=opus' });
    const blob = await new Promise(resolve => {
      recorder.addEventListener('dataavailable', event => resolve(event.data), { once: true });
      recorder.start();
      oscillator.start();
      setTimeout(() => {
        oscillator.stop();
        recorder.stop();
      }, 350);
    });
    output.stream.getTracks().forEach(track => track.stop());
    await context.close();
    const fixture = window.videoFixture;
    const audioUrl = URL.createObjectURL(blob);
    fixture.urls.push(audioUrl);
    return await window.videoRenderer.prepare([{ ...fixture.items[0], audio_url: audioUrl }], fixture.options);
  });
  expect(prepared.itemCount).toBe(1);
  expect(prepared.duration).toBeLessThan(3);
});
