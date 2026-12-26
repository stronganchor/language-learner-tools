const { test, expect } = require('@playwright/test');
const path = require('node:path');

const source = path.resolve(__dirname, '../../../js/zipa');
const origin = 'https://self-check.test';

async function mountScoringFixture(page, { savedModel = true, holdStartup = false } = {}) {
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html>' }));
  for (const file of ['zipa-phonemic-matcher.mjs', 'zipa-orthographic-display.mjs']) {
    await page.route(origin + '/zipa/' + file + '?*', route => route.fulfill({
      contentType: 'text/javascript', path: path.join(source, file)
    }));
  }
  await page.route(origin + '/zipa/runtime/zipa-model-assets.mjs?*', route => route.fulfill({
    contentType: 'text/javascript', body: 'export const hasSavedModel = async () => ' + savedModel + ';'
  }));
  await page.route(origin + '/zipa/runtime/zipa-audio.mjs?*', route => route.fulfill({
    contentType: 'text/javascript',
    body: 'export const decodeRecording = async () => ({pcm: new Float32Array(160), sampleRate: 16000});'
  }));
  await page.route(origin + '/reference?*', async route => {
    const query = new URL(route.request().url()).searchParams;
    expect(query.get('action')).toBe('ll_wordset_zipa_self_check_reference');
    expect(query.get('wordset_id')).toBe('77');
    const cards = {
      42: { id: 42, title: 'Mula', recording_ipa: 'mula', ipaVariants: ['mila'] },
      43: { id: 43, title: 'Mula Sıla', recording_ipa: 'mula sɨla', ipaVariants: [] }
    };
    const card = cards[query.get('word_id')];
    expect(card).toBeTruthy();
    await route.fulfill({ json: { success: true, data: { matcher: {}, card } } });
  });
  await page.goto(origin);
  await page.evaluate(({ holdStartup }) => {
    // The worker and decoder are mocked so these engines need no microphone or audio device.
    if (!navigator.mediaDevices?.getUserMedia) {
      Object.defineProperty(navigator, 'mediaDevices', { value: { getUserMedia: async () => null } });
    }
    window.MediaRecorder ||= class {};
    window.OfflineAudioContext ||= class {};
    window.llToolsZipaSelfCheck = {
      selfCheck: true, version: 'fixture', assetBase: '/zipa/', wordsetId: 77, ajaxUrl: '/reference', text: {}
    };
    window.__selfCheckInferenceCount = 0;
    window.Worker = class extends EventTarget {
      postMessage(message) {
        const dispatch = data => this.dispatchEvent(new MessageEvent('message', { data }));
        if (message.type === 'init') {
          window.__savedModelOnly = message.savedOnly;
          const finishStartup = () => dispatch({ type: 'ready' });
          if (holdStartup) window.__finishSelfCheckStartup = finishStartup;
          else queueMicrotask(finishStartup);
          return;
        }
        if (message.type === 'transcribe') {
          window.__selfCheckInferenceCount++;
          const reply = window.__selfCheckWorkerReply
            || { type: 'result', predicted_ipa: window.__selfCheckFixtureIpa || 'mila' };
          queueMicrotask(() => dispatch({ ...reply, id: message.id }));
        }
      }
      terminate() {}
    };
  }, { holdStartup });
  await page.addScriptTag({ path: path.join(source, 'zipa-games.js') });
}

test('spoken Self Check uses the saved model and scores the current word with its accepted forms', async ({ page }) => {
  await mountScoringFixture(page);
  await page.evaluate(() => window.LLToolsSelfCheckSpeech.warmup());
  await expect.poll(() => page.evaluate(() => window.__savedModelOnly)).toBe(true);
  const result = await page.evaluate(() => window.LLToolsSelfCheckSpeech.score(new Blob(['voice']), { id: 42 }));
  expect(result).toEqual({ grade: 'right', similarity: 100, heard: 'Mula', expected: 'Mula' });
  const phrase = await page.evaluate(() => {
    window.__selfCheckFixtureIpa = 'mulasɨla';
    return window.LLToolsSelfCheckSpeech.score(new Blob(['voice']), { id: 43 });
  });
  expect(phrase).toEqual({ grade: 'right', similarity: 100, heard: 'Mula Sıla', expected: 'Mula Sıla' });
});

test('spoken Self Check waits for saved-model startup and skips inference for a cancelled score', async ({ page }) => {
  await mountScoringFixture(page, { holdStartup: true });
  await page.evaluate(() => {
    const speech = window.LLToolsSelfCheckSpeech;
    void speech.warmup();
    const voice = new Blob(['voice']);
    window.__selfCheckPendingScore = speech.score(voice, { id: 42 });
    window.__selfCheckAbort = new AbortController();
    window.__selfCheckCancelledScore = speech.score(voice, { id: 42 }, null, { signal: window.__selfCheckAbort.signal });
  });
  await expect.poll(() => page.evaluate(() => typeof window.__finishSelfCheckStartup)).toBe('function');
  expect(await page.evaluate(() => window.__selfCheckInferenceCount)).toBe(0);
  const results = await page.evaluate(() => {
    window.__selfCheckAbort.abort();
    window.__finishSelfCheckStartup();
    return Promise.all([window.__selfCheckPendingScore, window.__selfCheckCancelledScore]);
  });
  expect(results).toEqual([{ grade: 'right', similarity: 100, heard: 'Mula', expected: 'Mula' }, null]);
  expect(await page.evaluate(() => window.__selfCheckInferenceCount)).toBe(1);
});

test('spoken Self Check scores empty transcripts at zero and keeps model errors unscored', async ({ page }) => {
  await mountScoringFixture(page);
  const results = await page.evaluate(async () => {
    const replies = [
      { type: 'error', code: 'empty_transcript' },
      { type: 'result', predicted_ipa: '  ' },
      { type: 'error', code: 'invalid_audio' }
    ];
    const scores = [];
    for (const reply of replies) {
      window.__selfCheckWorkerReply = reply;
      scores.push(await window.LLToolsSelfCheckSpeech.score(new Blob(['voice']), { id: 42 }));
    }
    return scores;
  });
  const emptyScore = { grade: 'wrong', similarity: 0, heard: '', expected: 'Mula' };
  expect(results).toEqual([emptyScore, emptyScore, null]);
});

test('spoken Self Check stays unscored without a saved model', async ({ page }) => {
  await mountScoringFixture(page, { savedModel: false });
  const result = await page.evaluate(() => window.LLToolsSelfCheckSpeech.score(new Blob(['voice']), { id: 42 }));
  expect(result).toBeNull();
  expect(await page.evaluate(() => window.__savedModelOnly)).toBeUndefined();
  expect(await page.evaluate(() => window.__selfCheckInferenceCount)).toBe(0);
});

test('Self Check spelling feedback preserves phrase spaces and only highlights letters', async ({ page }) => {
  await page.addScriptTag({ path: require.resolve('jquery') });
  await page.addScriptTag({ path: path.join(source, '../self-check-shared.js') });
  const compared = await page.evaluate(() => {
    const compare = window.LLToolsSelfCheckShared.spellingDifferences;
    const values = [
      ['MulaSıla', 'Mula Sıla'],
      ['MulaZıla', 'Mula\u00a0 Sıla'],
      ['Mula Sıla', 'MulaSıla'],
      ['Mu la Sıla', 'Mula Sıla']
    ];
    const summary = units => ({
      text: units.map(unit => unit.character).join(''),
      differences: units.filter(unit => unit.changed).map(unit => unit.character).join('')
    });
    return values.map(([heard, expected]) => {
      const result = compare(heard, expected);
      return [summary(result.heard), summary(result.expected)];
    });
  });
  expect(compared).toEqual([
    [{ text: 'Mula Sıla', differences: '' }, { text: 'Mula Sıla', differences: '' }],
    [{ text: 'Mula Zıla', differences: 'Z' }, { text: 'Mula Sıla', differences: 'S' }],
    [{ text: 'Mula Sıla', differences: '' }, { text: 'MulaSıla', differences: '' }],
    [{ text: 'Mu la Sıla', differences: '' }, { text: 'Mula Sıla', differences: '' }]
  ]);
});
