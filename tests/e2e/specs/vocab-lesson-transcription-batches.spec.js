const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const wordGridScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/word-grid.js'),
  'utf8'
);

async function mountTranscriptionControls(page, localBrowser = false) {
  await page.goto('about:blank');
  await page.setContent(`
    <div class="word-grid" data-ll-word-grid data-ll-wordset-id="1" data-ll-category-id="2">
      <div data-ll-transcribe-wrapper>
        <button type="button" data-ll-transcribe-recordings data-lesson-id="9">Transcribe</button>
        <button type="button" data-ll-transcribe-replace data-lesson-id="9">Replace</button>
        <button type="button" data-ll-transcribe-clear data-lesson-id="9">Clear</button>
        <button type="button" data-ll-transcribe-cancel>Cancel</button>
        <span data-ll-transcribe-status></span>
      </div>
    </div>
  `);
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate((useLocalBrowser) => {
    window.llToolsWordGridData = {
      ajaxUrl: '/wp-admin/admin-ajax.php',
      editNonce: 'transcription-test-nonce',
      canEdit: true,
      isLoggedIn: true,
      transcribeProvider: useLocalBrowser ? 'local_browser' : 'hosted_api',
      transcribeUsesLocalBrowser: useLocalBrowser,
      transcribeLocalEndpoint: useLocalBrowser ? 'http://transcription.test/transcribe' : '',
      state: {
        wordset_id: 1,
        category_ids: [2]
      },
      transcribeI18n: {
        done: 'Transcription complete.',
        cleared: 'Transcription cleared.',
        none: 'Nothing to process.',
        error: 'Request failed.'
      }
    };
    window.llTranscriptionPostCalls = [];
    jQuery.post = function (_url, data) {
      const payload = JSON.parse(JSON.stringify(data || {}));
      window.llTranscriptionPostCalls.push(payload);
      const deferred = jQuery.Deferred();
      const afterId = parseInt(payload.after_id, 10) || 0;

      if (payload.action === 'll_tools_get_lesson_transcribe_queue') {
        const responses = {
          0: { queue: [{ recording_id: 1 }, { recording_id: 2 }], next_after_id: 2, has_more: true },
          2: { queue: [], next_after_id: 4, has_more: true },
          4: { queue: [{ recording_id: 5 }], next_after_id: 5, has_more: false }
        };
        deferred.resolve({ success: true, data: responses[afterId] });
      } else if (payload.action === 'll_tools_transcribe_recording_by_id') {
        deferred.resolve({ success: true, data: {} });
      } else if (payload.action === 'll_tools_clear_lesson_transcriptions') {
        const responses = {
          0: { cleared: [1, 2], next_after_id: 2, has_more: true },
          2: { cleared: [], next_after_id: 4, has_more: true },
          4: { cleared: [5], next_after_id: 5, has_more: false }
        };
        deferred.resolve({ success: true, data: responses[afterId] });
      } else {
        deferred.resolve({ success: true, data: {} });
      }
      return deferred.promise();
    };
  }, localBrowser);
  await page.addScriptTag({ content: wordGridScriptSource });
}

test('lesson transcription follows recording cursor pages including empty pages', async ({ page }) => {
  await mountTranscriptionControls(page);

  await page.locator('[data-ll-transcribe-recordings]').click();
  await expect(page.locator('[data-ll-transcribe-status]')).toHaveText('Transcription complete.');

  const calls = await page.evaluate(() => window.llTranscriptionPostCalls);
  const queueCalls = calls.filter((call) => call.action === 'll_tools_get_lesson_transcribe_queue');
  const transcriptionCalls = calls.filter((call) => call.action === 'll_tools_transcribe_recording_by_id');
  expect(queueCalls.map((call) => parseInt(call.after_id, 10) || 0)).toEqual([0, 2, 4]);
  expect(transcriptionCalls.map((call) => parseInt(call.recording_id, 10))).toEqual([1, 2, 5]);
});

test('lesson transcription clearing follows all recording cursor pages', async ({ page }) => {
  await mountTranscriptionControls(page);

  await page.locator('[data-ll-transcribe-clear]').click();
  await expect(page.locator('[data-ll-transcribe-status]')).toHaveText('Transcription cleared.');

  const clearCalls = await page.evaluate(() => window.llTranscriptionPostCalls.filter(
    (call) => call.action === 'll_tools_clear_lesson_transcriptions'
  ));
  expect(clearCalls.map((call) => parseInt(call.after_id, 10) || 0)).toEqual([0, 2, 4]);
});

for (const outcome of ['rejected', 'resolved']) {
test(`cancelling local lesson transcription ignores an old ${outcome} service request after restarting`, async ({ page }) => {
  await mountTranscriptionControls(page, true);
  await page.evaluate(() => {
    window.__localTranscriptionRequests = [];
    jQuery.post = (_url, data) => {
      window.llTranscriptionPostCalls.push(data);
      const deferred = jQuery.Deferred();
      const promise = deferred.promise();
      promise.abort = () => deferred.reject({}, 'abort');
      setTimeout(() => deferred.resolve({ success: true, data: {
        queue: [{ recording_id: 1, audio_url: 'http://audio.test/1.wav' }],
        next_after_id: 1, has_more: false
      } }), 0);
      return promise;
    };
    window.fetch = (url, options) => {
      if (url.startsWith('http://audio.test/')) return Promise.resolve(new Response(new Blob(['audio'])));
      return new Promise((resolve, reject) => {
        window.__localTranscriptionRequests.push({ resolve, reject, signal: options.signal });
      });
    };
  });
  await page.locator('[data-ll-transcribe-recordings]').click();
  await expect.poll(() => page.evaluate(() => window.__localTranscriptionRequests.length)).toBe(1);
  await page.locator('[data-ll-transcribe-cancel]').click();
  await expect(page.locator('[data-ll-transcribe-status]')).toHaveText('Transcription cancelled.');
  await page.locator('[data-ll-transcribe-recordings]').click();
  await expect.poll(() => page.evaluate(() => window.__localTranscriptionRequests.length)).toBe(2);
  await page.evaluate(async (lateOutcome) => {
    const request = window.__localTranscriptionRequests[0];
    if (lateOutcome === 'rejected') request.reject(new DOMException('Cancelled', 'AbortError'));
    else request.resolve(Response.json({ text: 'obsolete transcript' }));
    await new Promise(resolve => setTimeout(resolve, 0));
  }, outcome);
  await expect(page.locator('[data-ll-transcribe-recordings]')).toBeDisabled();
  await expect(page.locator('[data-ll-transcribe-status]')).toContainText('Transcribing 1');
  expect(await page.evaluate(() => window.__localTranscriptionRequests[1].signal.aborted)).toBe(false);
  expect(await page.evaluate(() => window.llTranscriptionPostCalls.filter(call => call.action === 'll_tools_transcribe_recording_by_id'))).toEqual([]);
  await page.locator('[data-ll-transcribe-cancel]').click();
  expect(await page.evaluate(() => window.__localTranscriptionRequests[1].signal.aborted)).toBe(true);
});
}

test('local lesson transcription saves each current result and continues the queue', async ({ page }) => {
  await mountTranscriptionControls(page, true);
  await page.evaluate(() => {
    jQuery.post = (_url, data) => {
      window.llTranscriptionPostCalls.push(data);
      const deferred = jQuery.Deferred();
      setTimeout(() => deferred.resolve({ success: true, data: data.action === 'll_tools_get_lesson_transcribe_queue' ? {
        queue: [1, 2].map(recording_id => ({ recording_id, audio_url: `http://audio.test/${recording_id}.wav` })),
        next_after_id: 2, has_more: false
      } : {} }), 0);
      return deferred.promise();
    };
    window.fetch = (url, options) => Promise.resolve(url.startsWith('http://audio.test/')
      ? new Response(new Blob(['audio']))
      : Response.json({ text: `transcript ${options.body.get('recording_id')}` }));
  });
  await page.locator('[data-ll-transcribe-recordings]').click();
  await expect(page.locator('[data-ll-transcribe-status]')).toHaveText('Transcription complete.');
  await expect(page.locator('[data-ll-transcribe-recordings]')).toBeEnabled();
  const saved = await page.evaluate(() => window.llTranscriptionPostCalls
    .filter(call => call.action === 'll_tools_transcribe_recording_by_id')
    .map(call => [call.recording_id, call.local_transcript]));
  expect(saved).toEqual([[1, 'transcript 1'], [2, 'transcript 2']]);
});
