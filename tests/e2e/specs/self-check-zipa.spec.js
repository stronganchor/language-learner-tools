const { test, expect } = require('@playwright/test');
const path = require('node:path');

const source = path.resolve(__dirname, '../../../js/zipa');
const origin = 'https://self-check.test';

test('spoken Self Check uses the saved model and scores the current word with its accepted forms', async ({ page }) => {
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html>' }));
  for (const file of ['zipa-phonemic-matcher.mjs', 'zipa-orthographic-display.mjs']) {
    await page.route(origin + '/zipa/' + file + '?*', route => route.fulfill({
      contentType: 'text/javascript', path: path.join(source, file)
    }));
  }
  await page.route(origin + '/zipa/runtime/zipa-model-assets.mjs?*', route => route.fulfill({
    contentType: 'text/javascript', body: 'export const hasSavedModel = async () => true;'
  }));
  await page.route(origin + '/zipa/runtime/zipa-audio.mjs?*', route => route.fulfill({
    contentType: 'text/javascript',
    body: 'export const decodeRecording = async () => ({pcm: new Float32Array(160), sampleRate: 16000});'
  }));
  await page.route(origin + '/reference?*', async route => {
    const query = new URL(route.request().url()).searchParams;
    expect(query.get('action')).toBe('ll_wordset_zipa_self_check_reference');
    expect(query.get('wordset_id')).toBe('77');
    expect(query.get('word_id')).toBe('42');
    await route.fulfill({ json: {
      success: true,
      data: { matcher: {}, card: { id: 42, title: 'Mula', recording_ipa: 'mula', ipaVariants: ['mila'] } }
    } });
  });
  await page.goto(origin);
  await page.evaluate(() => {
    // The worker and decoder are mocked so these engines need no microphone or audio device.
    if (!navigator.mediaDevices?.getUserMedia) {
      Object.defineProperty(navigator, 'mediaDevices', { value: { getUserMedia: async () => null } });
    }
    window.MediaRecorder ||= class {};
    window.OfflineAudioContext ||= class {};
    window.llToolsZipaSelfCheck = {
      selfCheck: true, version: 'fixture', assetBase: '/zipa/', wordsetId: 77, ajaxUrl: '/reference', text: {}
    };
    window.Worker = class extends EventTarget {
      postMessage(message) {
        if (message.type === 'init') window.__savedModelOnly = message.savedOnly;
        queueMicrotask(() => this.dispatchEvent(new MessageEvent('message', { data: message.type === 'init'
          ? { type: 'ready' }
          : { type: 'result', id: message.id, predicted_ipa: 'mila' }
        })));
      }
      terminate() {}
    };
  });
  await page.addScriptTag({ path: path.join(source, 'zipa-games.js') });
  await page.evaluate(() => window.LLToolsSelfCheckSpeech.warmup());
  await expect.poll(() => page.evaluate(() => window.__savedModelOnly)).toBe(true);
  const result = await page.evaluate(() => window.LLToolsSelfCheckSpeech.score(new Blob(['voice']), { id: 42 }));
  expect(result).toEqual({ grade: 'right', similarity: 100, heard: 'Mula', expected: 'Mula' });
});
