const { test, expect } = require('@playwright/test');
const path = require('node:path');

const source = path.resolve(__dirname, '../../../js/zipa');
const origin = 'https://busy-pictures.test';

test('scene speech requires consent for a new model and matches only targets in that picture', async ({ page }) => {
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html>' }));
  for (const file of ['zipa-phonemic-matcher.mjs', 'zipa-orthographic-display.mjs']) {
    await page.route(origin + '/zipa/' + file + '?*', route => route.fulfill({
      contentType: 'text/javascript', path: path.join(source, file)
    }));
  }
  await page.route(origin + '/zipa/runtime/zipa-model-assets.mjs?*', route => route.fulfill({
    contentType: 'text/javascript',
    body: 'export const hasSavedModel = async () => !!globalThis.savedModel; export const getModelManifest = manifest => manifest?.assets || ({model:{sha256:"model",size:2000000}});'
  }));
  await page.route(origin + '/zipa/runtime/zipa-audio.mjs?*', route => route.fulfill({
    contentType: 'text/javascript',
    body: 'export const decodeRecording = async () => ({pcm: new Float32Array(160), sampleRate: 16000});'
  }));
  await page.goto(origin);
  await page.evaluate(() => {
    if (!navigator.mediaDevices?.getUserMedia) {
      Object.defineProperty(navigator, 'mediaDevices', { value: { getUserMedia: async () => null } });
    }
    window.MediaRecorder ||= class {};
    window.OfflineAudioContext ||= class {};
    window.LLWordsetGames = { init() {} };
    window.llToolsZipaGames = { assetBase: '/zipa/', version: 'test', text: {} };
    window.llToolsBusyPictures = { speech: { matcher: {} } };
    window.modelStarts = [];
    window.Worker = class extends EventTarget {
      postMessage(message) {
        function incoming(worker, data) {
          queueMicrotask(() => worker.dispatchEvent(new MessageEvent('message', { data })));
        }
        if (message.type === 'init') {
          window.modelStarts.push(message.savedOnly);
          if (message.savedOnly && !window.savedModel) {
            incoming(this, { type: 'error', code: 'cache_miss' });
            return;
          }
          window.savedModel = true;
          incoming(this, { type: 'progress', loaded: 1, total: 2 });
          incoming(this, { type: 'ready' });
          return;
        }
        window.lastPcm = {length: message.pcm.length, sampleRate: message.sampleRate};
        incoming(this, { type: 'result', id: message.id, predicted_ipa: window.recognized });
      }
      terminate() {}
    };
  });
  await page.addScriptTag({ path: path.join(source, 'zipa-games.js') });
  const result = await page.evaluate(async () => {
    const speech = window.LLToolsBusyPicturesSpeech;
    const first = await speech.availability();
    const beforeConsent = [...window.modelStarts];
    const recording = new Blob(['voice']);
    const firstTarget = { id: 42, title: 'Mula', recording_ipa: 'mula', ipaVariants: ['mila'] };
    const secondTarget = { id: 77, title: 'Kitab', recording_ipa: 'kitab' };
    const unpreparedMatch = await speech.match(recording, [firstTarget]);
    let cachedOnlyRejected = false;
    try { await speech.prepare(); } catch { cachedOnlyRejected = true; }
    await speech.prepare(null, { download: true });
    window.recognized = 'mila';
    const match = await speech.match(recording, [firstTarget, secondTarget]);
    const liveMatch = await speech.match({pcm: new Float32Array(2400), sampleRate: 48000}, [firstTarget, secondTarget]);
    const livePcm = window.lastPcm;
    const offScene = await speech.match(recording, [secondTarget]);
    const differentHeldObject = await speech.match(recording, [firstTarget, secondTarget], { expectedId: 77 });
    window.recognized = 'narmalade';
    const close = await speech.match(recording, [
      { id: 98, title: 'Marmalade', recording_ipa: 'marmalade' }, secondTarget,
    ], { expectedId: 98 });
    const tree = { id: 89, title: 'Dar', recording_ipa: 'dɑɾ' };
    const willow = { id: 90, title: 'Willow', voiceAliases: [tree] };
    const poplar = { id: 91, title: 'Poplar', recording_ipa: 'poplaɾ', voiceAliases: [tree] };
    window.recognized = 'dɑɾ';
    const alias = await speech.match(recording, [willow, secondTarget], { preferredId: 77 });
    const ambiguous = await speech.match(recording, [willow, poplar, secondTarget]);
    const preferred = await speech.match(recording, [willow, poplar, tree], { preferredId: 90 });
    const canonical = await speech.match(recording, [willow, poplar, tree]);
    window.recognized = 'kitab';
    const unrelated = await speech.match(recording, [willow, secondTarget], { preferredId: 90 });
    const controller = new AbortController();
    controller.abort();
    const cancelled = await speech.match(recording, [firstTarget], { signal: controller.signal });
    return { first, beforeConsent, unpreparedMatch, cachedOnlyRejected, starts: window.modelStarts, match, liveMatch, livePcm, offScene, differentHeldObject, close, alias, ambiguous, preferred, canonical, unrelated, cancelled };
  });
  expect(result).toEqual({
    first: { state: 'download', downloadBytes: 2000000 }, beforeConsent: [], unpreparedMatch: null,
    cachedOnlyRejected: true, starts: [true, false], match: { id: 42, grade: 'right' },
    liveMatch: { id: 42, grade: 'right' }, livePcm: {length: 2400, sampleRate: 48000}, offScene: null,
    differentHeldObject: null, close: { id: 98, grade: 'close' },
    alias: { id: 90, grade: 'right', aliasId: 89 }, ambiguous: null,
    preferred: { id: 90, grade: 'right', aliasId: 89 },
    canonical: { id: 89, grade: 'right' }, unrelated: { id: 77, grade: 'right' }, cancelled: null,
  });
  expect(await page.evaluate(() => window.LLToolsBusyPicturesSpeech.availability())).toEqual({ state: 'ready' });
  await page.route(origin + '/replacement.json', route => route.fulfill({
    json: {assets: {model: {sha256: 'replacement', size: 3000000}}},
  }));
  expect(await page.evaluate(() => {
    window.savedModel = false;
    window.llToolsBusyPictures.speech = {modelManifestUrl: '/replacement.json', matcher: {}};
    return window.LLToolsBusyPicturesSpeech.availability();
  })).toEqual({state: 'download', downloadBytes: 3000000});
});
