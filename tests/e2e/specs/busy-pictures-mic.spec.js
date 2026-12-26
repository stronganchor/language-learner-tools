const {test, expect} = require('@playwright/test');
const path = require('node:path');

const site = 'https://busy-mic.test/';
const script = new URL('js/busy-pictures-mic.js', site).href;

test.beforeEach(async ({page}) => {
  await page.route(site, route => route.fulfill({contentType: 'text/html', body: '<!doctype html><title>Capture test</title>'}));
  await page.route(script, route => route.fulfill({contentType: 'application/javascript', path: path.resolve(__dirname, '../../../js/busy-pictures-mic.js')}));
  await page.goto(site);
  await page.evaluate(() => {
    window.events = [];
    window.track = {enabled: true, stop: () => events.push('stop')};
    const stream = {getTracks: () => [track], getAudioTracks: () => [track]};
    Object.defineProperty(navigator, 'mediaDevices', {value: {
      getUserMedia() {
        events.push('requested');
        return new Promise(resolve => { window.grant = () => resolve(stream); });
      },
    }});
    window.AudioContext = class {
      sampleRate = 16000;
      state = 'running';
      audioWorklet = {addModule: async url => { window.worklet = url; }};
      resume() { events.push('resumed'); return Promise.resolve(); }
      close() { events.push('closed'); this.state = 'closed'; return Promise.resolve(); }
      createMediaStreamSource() { return {connect() {}, disconnect() {}}; }
    };
    window.AudioWorkletNode = class {
      port = {close() {}};
      constructor(_context, name) { window.processor = name; window.micPort = this.port; }
      connect() {}
      disconnect() {}
    };
    window.clips = [];
    window.starts = 0;
    window.levels = [];
    window.abort = new AbortController();
    window.startCapture = () => window.LLToolsBusyPicturesMic.start({
      signal: abort.signal, onSpeechStart: () => starts++, onLevel: level => levels.push(level), onUtterance: clip => clips.push(clip),
    });
    window.feed = (level, count) => {
      for (let i = 0; i < count; i++) micPort.onmessage?.({data: new Float32Array(640).fill(level)});
    };
  });
  await page.addScriptTag({url: script});
});

test('segments a word with pre-roll, stops at silence or three seconds, and discards audio on mute', async ({page}) => {
  const report = await page.evaluate(async () => {
    const starting = startCapture();
    const callsAtGesture = [...events];
    grant();
    const mic = await starting;
    const disabledAtStart = !track.enabled;
    feed(.2, 20);
    mic.setListening(true);
    feed(0, 12);
    feed(.2, 4);
    feed(0, 11);
    const beforeSilenceEnds = clips.length;
    feed(0, 1);
    feed(.2, 8);
    mic.setListening(false);
    const disabledOnMute = !track.enabled;
    feed(.2, 20);
    mic.setListening(true);
    feed(0, 20);
    const afterUnmute = clips.length;
    feed(.2, 100);
    mic.stop();
    mic.stop();
    return {callsAtGesture, disabledAtStart, disabledOnMute, beforeSilenceEnds, afterUnmute, events, processor, worklet, starts,
      peak: Math.max(...levels), lastLevel: levels.at(-1), sizes: clips.map(x => x.pcm.length),
      rates: clips.map(x => x.sampleRate), firstVoiced: clips[0]?.pcm.findIndex(x => x !== 0)};
  });
  expect(report.callsAtGesture).toEqual(['resumed', 'requested']);
  expect(report.disabledAtStart && report.disabledOnMute).toBe(true);
  expect(report.processor).toBe('ll-tools-zipa-window-input');
  expect(report.worklet).toBe(site + 'js/zipa/runtime/zipa-window-input.js');
  expect(report.beforeSilenceEnds).toBe(0);
  expect(report.afterUnmute).toBe(1);
  expect(report.starts).toBe(4);
  expect(report.sizes).toEqual([640 * (5 + 4 + 12), 48000]);
  expect(report.rates).toEqual([16000, 16000]);
  expect(report.firstVoiced).toBe(3200);
  expect(report.peak).toBeGreaterThan(.9);
  expect(report.lastLevel).toBe(0);
  expect(report.events.filter(x => x === 'stop')).toHaveLength(1);
});

test('aborting a pending prompt rejects immediately and releases a later microphone grant', async ({page}) => {
  const result = await page.evaluate(async () => {
    const capture = startCapture().catch(error => error.name);
    abort.abort();
    const outcome = await capture;
    grant();
    await Promise.resolve();
    return {outcome, events};
  });
  expect(result.outcome).toBe('AbortError');
  expect(result.events).toEqual(['resumed', 'requested', 'closed', 'stop']);
});
