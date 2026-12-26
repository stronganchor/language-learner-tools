const { test, expect } = require('@playwright/test');
const path = require('path');

const assets = path.resolve(__dirname, '../../..');

test.use({ hasTouch: true });

function queuePanel(tab, active = false) {
  return `
    <div class="ll-recordings-list ${active ? 'is-active' : ''}" data-tab="${tab}" data-page="1" data-cursor="" data-loaded="false">
      <div class="ll-queue-status is-loading" role="status" aria-live="polite">
        <span class="ll-queue-status-text"></span>
        <button class="ll-queue-retry" type="button" hidden>Retry</button>
      </div>
      <div class="ll-queue-items"></div>
      <div class="ll-queue-pagination" hidden>
        <button class="button ll-queue-page-previous" type="button">
          <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path d="M20 12H4m7-7-7 7 7 7" stroke-width="2.25"/>
          </svg> Previous
        </button>
        <span class="ll-queue-page-label"></span>
        <button class="button ll-queue-page-next" type="button">
          Next <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path d="M4 12h16m-7-7 7 7-7 7" stroke-width="2.25"/>
          </svg>
        </button>
      </div>
    </div>`;
}

async function mountProcessor(page, {
  workTab = 'queue',
  queueSize = 2,
  withDuplicate = false,
  pendingTotal = null,
  interruptFirstCount = false,
  interruptFirstDefer = false,
  blockFirstPlay = false,
  interruptFirstSave = true,
  holdFirstSave = false,
  holdInitialEffects = false,
  holdNextRecording = false,
  reviewTrim = null,
  sampleRate = 1000,
  withSplitWord = false,
  i18n = {},
} = {}) {
  await page.setViewportSize({ width: 360, height: 780 });
  await page.route('https://audio-processor.test/**', route => route.fulfill({ body: '<!doctype html>' }));
  await page.goto('https://audio-processor.test/bingol-merkez/settings/?ll_wordset_tool=audio-processor');
  await page.setContent(`
    <main style="min-height: 160vh"><button>Word Set Tools</button></main>
    <dialog id="ll-audio-processor-dialog" class="ll-audio-processor-wrap ll-audio-processor-frontend"
        ${pendingTotal === null ? '' : `data-pending-total="${pendingTotal}"`}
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
              <button id="ll-save-all" type="button" class="ll-btn-save-all">
                <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                  <path d="m4 12 5 5L20 6" stroke-width="3"/>
                </svg> Approve
              </button>
            </div>
          </div>
        </div>
      </div>
    </dialog>
  `);

  await page.addStyleTag({ path: path.join(assets, 'css/language-learner-tools.css') });
  await page.addStyleTag({ path: path.join(assets, 'css/audio-processor.css') });
  await page.evaluate(({ workTab, queueSize, withDuplicate, interruptFirstCount, interruptFirstDefer, blockFirstPlay, interruptFirstSave, holdFirstSave, holdInitialEffects, holdNextRecording, reviewTrim, sampleRate, withSplitWord, i18n }) => {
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
      async decodeAudioData(bytes) {
        if (holdNextRecording && new Uint8Array(bytes)[0] === 102) {
          await new Promise(resolve => { window.releaseNextDecode = resolve; });
        }
        return new AudioBufferFixture(10000, sampleRate, true);
      }
      createBuffer(channels, length, sampleRate) { return new AudioBufferFixture(length, sampleRate); }
    };
    window.AudioContext = AudioContextFixture;
    window.webkitAudioContext = AudioContextFixture;
    window.OfflineAudioContext = class {
      constructor() { this.destination = {}; }
      createBufferSource() {
        this.source = { connect() {}, start() {} };
        return this.source;
      }
      createBiquadFilter() { return { frequency: {}, connect() {} }; }
      async startRendering() {
        if (holdInitialEffects && !window.releaseInitialEffects) {
          await new Promise(resolve => { window.releaseInitialEffects = resolve; });
        }
        return this.source.buffer;
      }
    };
    window.llAudioProcessor = {
      ajaxUrl: '/wp-admin/admin-ajax.php',
      nonce: 'frontend-test-nonce',
      frontendWordsetId: 78,
      recordings: [],
      recordingTypes: [
        { slug: 'isolation', name: 'Isolation' },
        { slug: 'question', name: 'Question', icon: '❓' },
        { slug: 'video-study', name: 'Secondary Speaker Video Study', icon: '🎙️' },
      ],
      recordingTypeIcons: {},
      i18n,
    };
    window.processorCalls = { counts: [], queue: [], audio: [], save: [], defer: [], play: [], edit: [] };
    HTMLMediaElement.prototype.play = function () {
      const reviewFile = this.closest('.ll-review-file');
      window.processorCalls.play.push({
        id: Number(reviewFile?.dataset.postId),
        clip: this.classList.contains('ll-frontend-clip-audio'),
      });
      if (blockFirstPlay && window.processorCalls.play.length === 1) {
        return Promise.reject(new DOMException('Autoplay blocked', 'NotAllowedError'));
      }
      return Promise.resolve().then(() => this.dispatchEvent(new Event('play')));
    };

    const saved = new Set();
    const recordings = [
      { id: 101, title: 'First recording', wordText: 'First recording', translationText: 'Birinci', parentWordId: 501, reviewTrim },
      { id: 102, title: 'Second recording', wordText: 'Second recording', translationText: 'İkinci', parentWordId: 502 },
      { id: 103, title: 'Third recording', wordText: 'Third recording', translationText: 'Üçüncü', parentWordId: 503 },
    ].slice(0, queueSize).map((recording, index) => ({
      ...recording,
      audioUrl: '/fake-audio-' + recording.id + '.wav',
      imageUrl: holdNextRecording && recording.id === 102 ? '/next-thumb.svg' : '',
      recordingType: 'isolation',
      saveBase: 'abc'[index].repeat(64),
      categories: ['Test'],
      wordsets: [],
    }));
    const byTab = { [workTab]: workTab === 'reprocess' ? recordings.slice(0, 1) : recordings };
    if (withDuplicate) {
      byTab.duplicates = [{
        ...recordings[0], id: 104, audioUrl: '/fake-audio-104.wav', saveBase: 'e'.repeat(64), duplicateReason: 'published',
      }];
    }
    const queueFor = tab => (byTab[tab] || []).filter(recording => tab === 'reprocess' || !saved.has(recording.id));
    // A keyset cursor still represents the old position when its recording moves.
    const positions = new Map(Object.values(byTab).flat().map(({ id }) => [id, id]));
    const position = recording => positions.get(recording.id);
    const fetchBlob = window.fetch.bind(window);
    window.fetch = async (url, options) => {
      if (typeof url === 'string' && url.startsWith('blob:')) return fetchBlob(url, options);
      if (typeof url === 'string' && url.startsWith('/fake-audio-')) {
        const id = Number(url.match(/(\d+)\.wav$/)[1]);
        window.processorCalls.audio.push(id);
        return new Response(Uint8Array.of(id));
      }
      const params = options.body instanceof FormData ? options.body : new URLSearchParams(options.body);
      const wordset = params.get('wordset_id');
      if (params.get('action') === 'll_audio_processor_update_word_text') {
        const wordText = params.get('word_text');
        const translationText = params.get('translation_text');
        window.processorCalls.edit.push({ wordText, translationText, wordset, wordId: params.get('word_id') });
        return Response.json({ success: true, data: { word_id: Number(params.get('word_id')), wordText, translationText, storeInTitle: true } });
      }
      if (params.get('action') === 'll_audio_processor_load_queue_counts') {
        window.processorCalls.counts.push(wordset);
        if (interruptFirstCount && window.processorCalls.counts.length === 1) {
          await new Promise(resolve => { window.failFirstCount = resolve; });
          return new Response('Unavailable', { status: 503 });
        }
        return Response.json({ success: true, data: {
          queue: queueFor('queue').length,
          duplicates: queueFor('duplicates').length,
          reprocess: queueFor('reprocess').length,
        } });
      }
      if (params.get('action') === 'll_audio_processor_defer_recording') {
        const id = Number(params.get('post_id'));
        window.processorCalls.defer.push({ method: options.method, ...Object.fromEntries(params) });
        if (interruptFirstDefer && window.processorCalls.defer.length === 1) {
          return new Response('Unavailable', { status: 503 });
        }
        positions.set(id, Math.max(...positions.values()) + 1);
        return Response.json({ success: true, data: { id } });
      }
      if (params.get('action') === 'll_delete_audio_recording') {
        saved.add(Number(params.get('post_id')));
        return Response.json({ success: true });
      }
      if (params.get('action') === 'll_save_processed_audio') {
        const id = Number(params.get('post_id'));
        const token = params.get('save_request_id');
        const audio = params.get('audio');
        window.processorCalls.save.push({
          id, token, wordset, trimStart: Number(params.get('trim_start')), trimEnd: Number(params.get('trim_end')),
          saveBase: params.get('save_base'),
          recordingType: params.get('recording_type'),
          audioSize: audio instanceof Blob ? audio.size : 0,
          audioBytes: audio instanceof Blob
            ? Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', await audio.arrayBuffer())))
            : [],
        });
        const isFirstSave = !saved.has(id);
        if (holdFirstSave && id === 101 && isFirstSave) {
          await new Promise(resolve => { window.releaseFirstSave = resolve; });
        }
        saved.add(id);
        if (interruptFirstSave && isFirstSave) {
          return new Response('<html>Connection interrupted</html>', { status: 503 });
        }
        return Response.json({ success: true, data: {
          audio_post_id: id, save_request_id: token, save_base: 'd'.repeat(64), file_path: '/uploads/processed.wav',
        } });
      }

      const tab = params.get('tab');
      const page = Number(params.get('page'));
      const cursor = params.get('cursor') || '';
      window.processorCalls.queue.push({ tab, page, cursor, wordset });
      if (holdNextRecording && tab === workTab && page === 2) {
        await new Promise(resolve => { window.releaseNextPage = resolve; });
      }
      const queue = queueFor(tab);
      queue.sort((a, b) => position(a) - position(b));
      const remaining = cursor ? queue.filter(recording => position(recording) > Number(cursor)) : queue;
      const current = remaining[0];
      return Response.json({ success: true, data: {
        tab, page, perPage: 1, hasMore: remaining.length > 1,
        nextCursor: current ? String(position(current)) : '',
        knownCount: queue.length,
        recordings: current ? [current] : [],
        html: current ? '<div class="ll-recording-item" data-id="' + current.id + '">' +
          '<h3>' + current.title + '</h3><audio controls></audio>' +
          (withSplitWord ? '<a href="/split" data-split-word-url="/split" data-return-base-url="/bingol-merkez/settings/?ll_wordset_tool=audio-processor&amp;ll_ap_wordset=78" class="button button-secondary button-small ll-split-word-link">Split word</a>' : '') +
          '</div>' : '',
      } });
    };
  }, { workTab, queueSize, withDuplicate, interruptFirstCount, interruptFirstDefer, blockFirstPlay, interruptFirstSave, holdFirstSave, holdInitialEffects, holdNextRecording, reviewTrim, sampleRate, withSplitWord, i18n });
  await page.addScriptTag({ path: path.join(assets, 'js/audio-loudness.js') });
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

async function reviewButtonCenters(page) {
  return page.evaluate(() => {
    const center = selector => {
      const button = document.querySelector(selector);
      const rect = button.getBoundingClientRect();
      const x = Math.round(rect.left + rect.width / 2);
      const y = Math.round(rect.top + rect.height / 2);
      return { x, y, onButton: button.contains(document.elementFromPoint(x, y)) };
    };
    return { play: center('.ll-frontend-play-clip'), approve: center('#ll-save-all') };
  });
}

test('phone review shows the full recording type and tapping the checkmark approves it', async ({ page }) => {
  await mountProcessor(page, { withSplitWord: true, interruptFirstSave: false });
  const review = await expectFirstTrimEditor(page);
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('button', { name: 'Next', exact: true }).locator('svg').tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await dialog.getByRole('button', { name: 'Previous', exact: true }).locator('svg').tap();
  await expect(review).toHaveAttribute('data-post-id', '101');
  const type = review.getByRole('combobox', { name: 'Recording Type' });
  await expect(review.getByRole('link', { name: 'Split word' })).toBeVisible();
  const approve = dialog.getByRole('button', { name: 'Approve', exact: true });
  await expect(approve).toBeEnabled();
  const [red, green, blue] = await approve.evaluate(button =>
    getComputedStyle(button).backgroundColor.match(/\d+/g).map(Number));
  expect(green).toBeGreaterThan(Math.max(red, blue));
  for (const name of ['Previous', 'Next', 'Approve']) {
    await expect(dialog.getByRole('button', { name, exact: true }).locator('svg[aria-hidden="true"]')).toBeVisible();
  }

  await type.selectOption('video-study');
  for (const width of [360, 320]) {
    await page.setViewportSize({ width, height: 700 });
    const spareWidth = await type.evaluate(select => {
      const style = getComputedStyle(select);
      const context = document.createElement('canvas').getContext('2d');
      context.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
      return select.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)
        - context.measureText(select.selectedOptions[0].text).width;
    });
    expect(spareWidth).toBeGreaterThanOrEqual(16); // Leave room for the native dropdown arrow.
    const body = dialog.locator('.ll-audio-processor-frontend__body');
    expect(await body.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
  }
  await type.selectOption('question');
  await expect(type.locator('option:checked')).toHaveText('❓ Question');
  await approve.locator('svg').tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect.poll(() => page.evaluate(() => window.processorCalls.save[0]?.recordingType)).toBe('question');
});

test('Previous restores the approved trim and type, and reapproval uses the latest save receipt once', async ({ page }) => {
  await mountProcessor(page, { interruptFirstSave: false });
  const review = await expectFirstTrimEditor(page);
  const approve = page.getByRole('button', { name: 'Approve', exact: true });
  const previous = page.getByRole('button', { name: 'Previous', exact: true });
  const next = page.getByRole('button', { name: 'Next', exact: true });
  const progress = page.locator('.ll-frontend-queue-progress');
  const type = review.getByRole('combobox', { name: 'Recording Type' });
  const start = review.getByRole('slider', { name: 'Trim start' });
  const initial = Number(await start.getAttribute('aria-valuenow'));
  await start.press('Shift+ArrowRight');
  const edited = await start.getAttribute('aria-valuenow');
  expect(Number(edited)).toBeGreaterThan(initial);
  await type.selectOption('question');
  await approve.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect(progress.getByText('1/2', { exact: true })).toBeVisible();

  // The server no longer lists 101 once it confirms the upload.
  await previous.tap();
  await expect(review).toHaveAttribute('data-post-id', '101');
  await expect(type).toHaveValue('question');
  await expect(start).toHaveAttribute('aria-valuenow', edited);
  await next.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect(type).toHaveValue('isolation');
  await previous.tap();
  await expect(review).toHaveAttribute('data-post-id', '101');
  await start.press('ArrowRight');
  const revised = Number(await start.getAttribute('aria-valuenow'));
  expect(revised).toBeGreaterThan(Number(edited));
  await approve.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect.poll(() => page.evaluate(() => window.processorCalls.save.length)).toBe(2);
  await expect(progress.locator('#ll-frontend-upload-status')).toBeEmpty();
  await expect(progress.getByText('1/2', { exact: true })).toBeVisible();
  const saves = await page.evaluate(() => window.processorCalls.save);
  expect(saves[0]).toMatchObject({ id: 101, saveBase: 'a'.repeat(64), trimStart: Number(edited) });
  expect(saves[1]).toMatchObject({ id: 101, saveBase: 'd'.repeat(64), trimStart: revised, recordingType: 'question' });
  expect(saves[1].token).not.toBe(saves[0].token);
});

test('Previous and Next keep the original order across two confirmed approvals', async ({ page }) => {
  await mountProcessor(page, { queueSize: 3, interruptFirstSave: false });
  const review = await expectFirstTrimEditor(page);
  const step = async (action, id) => {
    await page.getByRole('button', { name: action, exact: true }).tap();
    await expect(review).toHaveAttribute('data-post-id', String(id));
  };
  const progress = page.locator('.ll-frontend-queue-progress');
  await step('Approve', 102);
  await expect(progress.getByText('1/3', { exact: true })).toBeVisible();
  await step('Approve', 103);
  await expect(progress.getByText('2/3', { exact: true })).toBeVisible();
  await step('Previous', 102);
  await step('Previous', 101);
  await step('Next', 102);
  await step('Next', 103);
  await expect(progress.getByText('2/3', { exact: true })).toBeVisible();
  expect(await page.evaluate(() => window.processorCalls.save.map(call => call.id))).toEqual([101, 102]);
});

test('Previous reopens a pending approval and enables Approve only after confirmation', async ({ page }) => {
  await mountProcessor(page, { holdFirstSave: true, interruptFirstSave: false });
  const review = await expectFirstTrimEditor(page);
  const approve = page.getByRole('button', { name: 'Approve', exact: true });
  const progress = page.locator('.ll-frontend-queue-progress');
  await approve.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect.poll(() => page.evaluate(() => typeof window.releaseFirstSave)).toBe('function');
  await page.getByRole('button', { name: 'Previous', exact: true }).tap();
  await expect(review).toHaveAttribute('data-post-id', '101');
  await expect(review.getByRole('button', { name: 'Play audio' })).toBeEnabled();
  await expect(approve).toBeDisabled();
  await expect(review.locator('.ll-delete-review-btn')).toBeDisabled();
  await expect(review.locator('.ll-remove-review-btn')).toHaveCount(0);
  await expect(progress.getByText('0/2', { exact: true })).toBeVisible();
  await page.evaluate(() => window.releaseFirstSave());
  await expect(progress.getByText('1/2', { exact: true })).toBeVisible();
  await expect(approve).toBeEnabled();
  await expect(review.locator('.ll-delete-review-btn')).toBeEnabled();
  await expect(review).toHaveAttribute('data-post-id', '101');
  expect(await page.evaluate(() => window.processorCalls.save.map(call => call.id))).toEqual([101]);
});

test('Previous can reopen the last approval from an empty queue', async ({ page }) => {
  await mountProcessor(page, { interruptFirstSave: false });
  const review = await expectFirstTrimEditor(page);
  const approve = page.locator('#ll-save-all');
  await approve.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await approve.tap();
  await expect(page.locator('.ll-frontend-queue-count')).toHaveText('2/2');
  await expect(page.locator('.ll-recordings-list.is-active .ll-queue-status.is-empty')).toBeVisible();
  const previous = page.getByRole('button', { name: 'Previous', exact: true });
  await previous.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await previous.tap();
  await expect(review).toHaveAttribute('data-post-id', '101');
  await expect(page.locator('.ll-frontend-queue-count')).toHaveText('2/2');
  expect(await page.evaluate(() => window.processorCalls.save.map(call => call.id))).toEqual([101, 102]);
});

test('Skip moves the penultimate recording behind the prefetched last one without approving it', async ({ page }) => {
  await mountProcessor(page, { queueSize: 3 });
  const review = await expectFirstTrimEditor(page);
  const dialog = page.getByRole('dialog');
  const next = dialog.getByRole('button', { name: 'Next', exact: true });
  const previous = dialog.getByRole('button', { name: 'Previous', exact: true });
  await next.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  // The old last page says hasMore=false. Reusing it would strand the skipped recording.
  await expect.poll(() => page.evaluate(() => window.processorCalls.audio)).toContain(103);
  await review.getByRole('button', { name: 'Skip', exact: true }).tap();
  await expect(review).toHaveAttribute('data-post-id', '103');
  await expect(next).toBeEnabled();
  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.defer).toHaveLength(1);
  expect(calls.defer[0]).toMatchObject({
    method: 'POST', nonce: 'frontend-test-nonce', wordset_id: '78',
    post_id: '102', tab: 'queue', save_base: 'b'.repeat(64),
  });
  expect(calls.queue.filter(call => call.page === 2 && call.cursor === '101')).toHaveLength(2);
  await next.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect(next).toBeDisabled();
  await previous.tap();
  await expect(review).toHaveAttribute('data-post-id', '103');
  await previous.tap();
  await expect(review).toHaveAttribute('data-post-id', '101');
  await next.tap();
  await expect(review).toHaveAttribute('data-post-id', '103');
  await expect(dialog.locator('.ll-frontend-queue-progress progress')).toHaveAttribute('value', '0');
  await expect(dialog.locator('.ll-frontend-queue-progress progress')).toHaveAttribute('max', '3');
  expect(await page.evaluate(() => window.processorCalls.save)).toEqual([]);
});

test('a failed Skip keeps the same duplicate available to retry', async ({ page }) => {
  await mountProcessor(page, {
    workTab: 'duplicates', interruptFirstDefer: true, i18n: { frontendSkipFailed: 'Could not skip this take.' },
  });
  const review = await expectFirstTrimEditor(page);
  const skip = review.getByRole('button', { name: 'Skip', exact: true });
  await skip.tap();
  const error = page.locator('.ll-frontend-skip-error');
  await expect(error).toBeVisible();
  await expect(error).toHaveText('Could not skip this take.');
  await expect(review).toHaveAttribute('data-post-id', '101');
  await expect(skip).toBeEnabled();
  await skip.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect(error).toBeHidden();
  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.defer).toHaveLength(2);
  expect(calls.defer[0]).toMatchObject({ post_id: '101', tab: 'duplicates', wordset_id: '78' });
  expect(calls.defer[1]).toEqual(calls.defer[0]);
  expect(calls.save).toEqual([]);
});

test('tapping X and pressing Escape follow the close link supplied by the wordset page', async ({ page }) => {
  await mountProcessor(page);
  await expectFirstTrimEditor(page);
  await page.locator('[data-ll-audio-processor-close]').tap();
  await expect(page).toHaveURL('https://audio-processor.test/bingol-merkez/');

  await mountProcessor(page);
  await expectFirstTrimEditor(page);
  await page.locator('[data-ll-audio-processor-close]').evaluate(link => { link.href = './'; });
  await page.keyboard.press('Escape');
  await expect(page).toHaveURL('https://audio-processor.test/bingol-merkez/settings/');
});

test('Split word keeps the original wordset launch along with the current recording', async ({ page }) => {
  await mountProcessor(page, { withSplitWord: true });
  const review = await expectFirstTrimEditor(page);
  const home = 'https://audio-processor.test/bingol-merkez/?ll_text_view=reader';
  await page.evaluate(back => {
    const url = new URL(location.href);
    url.searchParams.set('ll_ap_from', 'wordset');
    url.searchParams.set('ll_wordset_back', back);
    history.replaceState(null, '', url);
  }, home);
  await review.getByRole('link', { name: 'Split word' }).tap();
  await expect(page).toHaveURL(/\/split\?ll_return_to=/);
  const back = new URL(new URL(page.url()).searchParams.get('ll_return_to'));
  expect(back.searchParams.get('ll_ap_from')).toBe('wordset');
  expect(back.searchParams.get('ll_wordset_back')).toBe(home);
  expect(back.searchParams.get('ll_ap_focus_recording')).toBe('101');
});

test('progress stays visible while the total is unknown and recovers after a transient failure', async ({ page }) => {
  await mountProcessor(page, { interruptFirstCount: true });
  await expectFirstTrimEditor(page);
  const progress = page.locator('.ll-frontend-queue-progress');
  await expect(progress.getByText('0/…', { exact: true })).toBeVisible();
  await page.evaluate(() => window.failFirstCount());
  await expect(progress.getByText('0/2', { exact: true })).toBeVisible();
  expect(await page.evaluate(() => window.processorCalls.counts)).toEqual(['78', '78']);
});

test('an empty queue shows zero processed out of zero without requesting another count', async ({ page }) => {
  await mountProcessor(page, { workTab: 'empty', pendingTotal: 0 });
  await expect(page.locator('.ll-frontend-queue-progress').getByText('0/0', { exact: true })).toBeVisible();
  expect(await page.evaluate(() => window.processorCalls.counts)).toEqual([]);
});

test('approval keeps the editor in place while the next page and its audio load', async ({ page }) => {
  await mountProcessor(page, { holdNextRecording: true, interruptFirstSave: false, withSplitWord: true });
  let releaseImage;
  const imageReady = new Promise(resolve => { releaseImage = resolve; });
  await page.route('**/next-thumb.svg', async route => {
    await imageReady;
    await route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"/>' });
  });
  await page.setViewportSize({ width: 360, height: 670 });
  const review = await expectFirstTrimEditor(page);
  const loading = page.locator('#ll-review-interface.is-loading');
  const play = page.locator('.ll-frontend-play-clip');
  const approve = page.locator('#ll-save-all');
  await expect.poll(() => page.evaluate(() => typeof window.releaseNextPage)).toBe('function');
  await expect(approve).toBeEnabled();
  const positions = async () => Object.values(await reviewButtonCenters(page)).map(({ x, y }) => [x, y]);
  const before = await positions();
  await approve.tap();

  const expectLoading = async () => {
    await expect(loading.locator('.ll-frontend-loading-image')).toBeVisible();
    await expect(loading.locator('.ll-frontend-loading-title')).toBeVisible();
    await expect(loading.locator('.ll-waveform-container')).toBeVisible();
    await expect(page.locator('.ll-review-file[data-post-id="101"]')).toBeHidden();
    await expect(page.locator('.ll-recordings-list.is-active .ll-queue-status')).toBeHidden();
    await expect(page.locator('#ll-processor-status')).toBeHidden();
    await expect(loading.locator('.ll-delete-review-btn')).toBeDisabled();
    await expect(loading.locator('.ll-file-trim')).toBeDisabled();
    await expect(page.locator('.ll-recordings-list.is-active .ll-queue-page-next')).toBeDisabled();
    for (const button of [play, approve]) {
      await expect(button).toBeVisible();
      await expect(button).toBeDisabled();
      const rgb = await button.evaluate(el => getComputedStyle(el).backgroundColor.match(/\d+/g).slice(0, 3).map(Number));
      expect(Math.max(...rgb) - Math.min(...rgb)).toBeLessThan(25);
    }
    expect(await positions()).toEqual(before);
  };

  await expectLoading();
  await page.touchscreen.tap(...before[1]);
  await expect(page.locator('.ll-frontend-queue-progress').getByText('1/2', { exact: true })).toBeVisible();
  await page.evaluate(() => window.releaseNextPage());
  await expect.poll(() => page.evaluate(() => typeof window.releaseNextDecode)).toBe('function');
  await expectLoading();
  await page.evaluate(() => window.releaseNextDecode());
  await expect(loading).toHaveCount(0);
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect(review.getByRole('slider', { name: 'Trim start' })).toBeVisible();
  await expect(play).toBeEnabled();
  await expect(approve).toBeEnabled();
  expect(await positions()).toEqual(before);
  const image = review.locator('img.ll-review-thumbnail');
  await expect(image).toHaveClass(/ll-frontend-placeholder/);
  const imageSlot = await image.boundingBox();
  releaseImage();
  await expect(image).not.toHaveClass(/ll-frontend-placeholder/);
  expect(await image.evaluate(el => el.complete && el.naturalWidth > 0)).toBe(true);
  expect(await image.boundingBox()).toEqual(imageSlot);
  expect(await positions()).toEqual(before);
  expect(await page.evaluate(() => window.processorCalls.save.map(save => save.id))).toEqual([101]);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, clip: true }, { id: 102, clip: true }]);
});

test('the original Approve tap still approves the next recording when the previous upload finishes', async ({ page }) => {
  await mountProcessor(page, { pendingTotal: 137, withSplitWord: true, holdFirstSave: true, interruptFirstSave: false });
  await page.setViewportSize({ width: 360, height: 670 });
  const review = await expectFirstTrimEditor(page);
  const progress = page.locator('.ll-frontend-queue-progress');
  await expect(progress.getByText('0/137', { exact: true })).toBeVisible();
  expect(await page.evaluate(() => window.processorCalls.counts)).toEqual([]);
  const approve = page.getByRole('button', { name: 'Approve', exact: true });
  await approve.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect(approve).toBeEnabled();
  await expect.poll(() => page.evaluate(() => typeof window.releaseFirstSave)).toBe('function');
  const saving = progress.locator('#ll-frontend-upload-status');
  await expect(saving).toHaveText('Saving...');
  await expect(progress.getByText('0/137', { exact: true })).toBeVisible();
  const pending = await reviewButtonCenters(page);
  expect(pending.play.onButton).toBe(true);
  expect(pending.approve.onButton).toBe(true);

  await page.evaluate(() => window.releaseFirstSave());
  await expect(progress.locator('progress')).toHaveAttribute('value', '1');
  await expect(progress.getByText('1/137', { exact: true })).toBeVisible();
  await expect(saving).toBeEmpty();
  expect(await reviewButtonCenters(page)).toEqual(pending);
  // The upper part of Approve used to become Play. A locator tap would follow the moving button.
  await page.touchscreen.tap(pending.approve.x, pending.approve.y - 12);
  await expect.poll(() => page.evaluate(() => window.processorCalls.save.map(call => call.id))).toEqual([101, 102]);
  expect((await getPlaybackAttempts(page)).map(call => call.id)).toEqual([101, 102]);
});

test('touch trimming plays the selected clip and the next recording opens during upload', async ({ page, browserName }) => {
  await mountProcessor(page, { holdFirstSave: true });
  const review = await expectFirstTrimEditor(page);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, clip: true }]);
  await expect.poll(() => page.evaluate(() => window.processorCalls.audio)).toContain(102);

  const dialog = page.getByRole('dialog');
  const progress = dialog.locator('.ll-frontend-queue-progress progress');
  await expect(progress).toHaveAttribute('max', '2');
  await expect(progress).toHaveAttribute('value', '0');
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
    expect(await getPlaybackAttempts(page)).toHaveLength(1);
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  } else {
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x + 22, y, { steps: 3 });
    expect(await getPlaybackAttempts(page)).toHaveLength(1);
    await page.mouse.up();
  }
  await expect.poll(async () => Number(await start.getAttribute('aria-valuenow'))).toBeGreaterThan(originalPosition);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([
    { id: 101, clip: true },
    { id: 101, clip: true },
  ]);
  const draggedPosition = Number(await start.getAttribute('aria-valuenow'));
  await start.press('ArrowRight');
  await expect.poll(async () => Number(await start.getAttribute('aria-valuenow'))).toBeGreaterThan(draggedPosition);

  const end = review.getByRole('slider', { name: 'Trim end' });
  const originalEnd = Number(await end.getAttribute('aria-valuenow'));
  await end.press('ArrowLeft');
  await expect.poll(async () => Number(await end.getAttribute('aria-valuenow'))).toBeLessThan(originalEnd);

  const save = page.locator('#ll-save-all');
  await save.click();
  await expect(review).toHaveCount(1);
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect(review.getByRole('slider', { name: 'Trim start' })).toBeVisible();
  await expect.poll(() => getPlaybackAttempts(page)).toContainEqual({ id: 102, clip: true });
  await expect(progress).toHaveAttribute('value', '0');
  const secondStart = review.getByRole('slider', { name: 'Trim start' });
  const secondPosition = Number(await secondStart.getAttribute('aria-valuenow'));
  await secondStart.press('ArrowRight');
  await expect.poll(async () => Number(await secondStart.getAttribute('aria-valuenow'))).toBeGreaterThan(secondPosition);

  await expect.poll(() => page.evaluate(() => typeof window.releaseFirstSave)).toBe('function');
  const targets = await reviewButtonCenters(page);
  await page.evaluate(() => window.releaseFirstSave());
  const retry = dialog.locator('#ll-frontend-retry-upload');
  await expect(retry).toBeVisible();
  expect(await reviewButtonCenters(page)).toEqual(targets);
  await retry.click();
  await expect.poll(() => page.evaluate(() => window.processorCalls.save.length)).toBe(2);
  await expect(progress).toHaveAttribute('value', '1');
  expect(await reviewButtonCenters(page)).toEqual(targets);
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect.poll(async () => Number(await secondStart.getAttribute('aria-valuenow'))).toBeGreaterThan(secondPosition);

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

test('draft trim opens on the full waveform and remains editable through preview, toggle and save', async ({ page }) => {
  await mountProcessor(page, {
    sampleRate: 8000,
    reviewTrim: { startMs: 200, endMs: 650, durationMs: 1251 },
    interruptFirstSave: false,
  });
  const review = await expectFirstTrimEditor(page);
  const start = review.getByRole('slider', { name: 'Trim start' });
  const end = review.getByRole('slider', { name: 'Trim end' });
  const trim = review.getByRole('checkbox', { name: 'Trim' });
  const previewSize = () => review.locator('.ll-frontend-clip-audio').evaluate(async audio =>
    (await (await fetch(audio.src)).blob()).size
  );
  await expect(start).toHaveAttribute('aria-valuenow', '1600');
  await expect(end).toHaveAttribute('aria-valuenow', '5200');
  await expect(end).toHaveAttribute('aria-valuemax', '10000');
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, clip: true }]);
  await expect.poll(previewSize).toBe(44 + 3600 * 2);

  await trim.uncheck();
  await expect.poll(previewSize).toBe(44 + 10000 * 2);
  await trim.check();
  await expect.poll(previewSize).toBe(44 + 3600 * 2);
  await start.press('ArrowRight');
  await expect.poll(previewSize).toBe(44 + 3520 * 2);
  await page.locator('#ll-save-all').click();
  await expect.poll(() => page.evaluate(() => window.processorCalls.save[0])).toMatchObject({
    id: 101, trimStart: 1680, trimEnd: 5200, audioSize: 44 + 3520 * 2,
  });
});

test('a stale draft duration falls back to silence detection', async ({ page }) => {
  await mountProcessor(page, { reviewTrim: { startMs: 2500, endMs: 4500, durationMs: 8000 } });
  const review = await expectFirstTrimEditor(page);
  const start = await review.locator('.ll-trim-boundary.ll-start').getAttribute('aria-valuenow');
  const end = await review.locator('.ll-trim-boundary.ll-end').getAttribute('aria-valuenow');
  expect(Number(start)).toBeGreaterThan(0);
  expect(Number(start)).toBeLessThan(2000);
  expect(Number(end)).toBeGreaterThan(8000);
  expect(Number(end)).toBeLessThan(10000);
});

test('initial autoplay waits for the selected clip processing to finish', async ({ page }) => {
  await mountProcessor(page, { holdInitialEffects: true });
  const review = await expectFirstTrimEditor(page);
  await expect.poll(() => page.evaluate(() => typeof window.releaseInitialEffects)).toBe('function');
  expect(await getPlaybackAttempts(page)).toEqual([]);
  await expect(review.getByRole('button', { name: 'Play audio' })).toBeDisabled();
  const targets = await reviewButtonCenters(page);
  await page.evaluate(() => window.releaseInitialEffects());
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, clip: true }]);
  expect(await reviewButtonCenters(page)).toEqual(targets);
});

test('the selected clip can be played manually if the browser blocks autoplay', async ({ page }) => {
  await mountProcessor(page, { blockFirstPlay: true, i18n: { playAudio: 'Sesi oynat' } });
  const review = await expectFirstTrimEditor(page);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, clip: true }]);
  await expect(review.locator('audio')).toHaveCount(1);
  const play = review.getByRole('button', { name: 'Sesi oynat', exact: true });
  await expect(play).toHaveText('Sesi oynat', { useInnerText: true });
  const icon = play.locator('svg:visible');
  await expect(icon).toHaveCount(1);
  const { width, height } = await page.locator('#ll-save-all svg').boundingBox();
  expect({ width, height }).toEqual({ width: 24, height: 24 });
  expect(await icon.boundingBox()).toMatchObject({ width, height });
  expect((await play.boundingBox()).height).toBeGreaterThanOrEqual(44);
  await play.click();
  await expect(play).toHaveAttribute('aria-pressed', 'true');
  await expect(play.locator('.ll-frontend-review-playing-icon')).toBeVisible();
  expect(await icon.boundingBox()).toMatchObject({ width, height });
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([
    { id: 101, clip: true },
    { id: 101, clip: true },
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

test('the last confirmed Queue approval announces Duplicates for one second and opens the next take', async ({ page }) => {
  await page.clock.install();
  await mountProcessor(page, { withDuplicate: true, pendingTotal: 3, holdFirstSave: true, interruptFirstSave: false });
  const review = await expectFirstTrimEditor(page);
  const tab = page.getByRole('tab', { selected: true });
  const background = element => getComputedStyle(element).backgroundColor;
  const queueTab = await tab.evaluate(background);
  const queueCard = await review.evaluate(background);
  const count = page.locator('.ll-frontend-queue-count');
  const notice = page.locator('.ll-queue-status.is-moving-to-duplicates');
  const approve = page.locator('#ll-save-all');
  await approve.tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await expect.poll(() => page.evaluate(() => typeof window.releaseFirstSave)).toBe('function');
  await expect(approve).toBeEnabled();
  await page.clock.pauseAt(new Date(Date.now() + 1000));
  await approve.tap();
  await page.clock.runFor(1100);
  await expect(count).toHaveText('0/3');
  await expect(tab).toHaveText('Queue');
  await expect(notice).toBeHidden();

  await page.evaluate(() => window.releaseFirstSave());
  await expect(count).toHaveText('2/3');
  await expect(notice).toBeVisible();
  await expect(notice.locator('.ll-queue-status-text')).toHaveText('Moving on to duplicates…');
  await page.clock.runFor(999);
  await expect(notice).toBeVisible();
  await expect(tab).toHaveText('Queue');
  await page.clock.runFor(1);
  await expect(tab).toHaveText('Duplicates');
  await page.clock.resume();
  await expect(notice).toBeHidden();
  await expect(review).toHaveAttribute('data-post-id', '104');
  await expect(approve).toBeEnabled();
  expect(await tab.evaluate(background)).not.toBe(queueTab);
  expect(await review.evaluate(background)).not.toBe(queueCard);
  await expect(count).toHaveText('2/3');
  await approve.tap();
  await expect(count).toHaveText('3/3');
  await expect(tab).toHaveText('Duplicates');
});

test('choosing another tab during the notice cancels the automatic switch', async ({ page }) => {
  await page.clock.install();
  await mountProcessor(page, { queueSize: 1, withDuplicate: true, interruptFirstSave: false });
  await expectFirstTrimEditor(page);
  await page.locator('#ll-save-all').tap();
  await expect(page.locator('.ll-queue-status.is-moving-to-duplicates')).toBeVisible();
  await page.getByRole('tab', { name: 'Reprocess' }).tap();
  await page.clock.runFor(1200);
  await expect(page.getByRole('tab', { selected: true })).toHaveText('Reprocess');
  await expect(page.locator('.ll-queue-status.is-moving-to-duplicates')).toHaveCount(0);
});

test('using Next to leave a recording pending keeps the reviewer in Queue after the last page', async ({ page }) => {
  await page.clock.install();
  await mountProcessor(page, { withDuplicate: true, interruptFirstSave: false });
  const review = await expectFirstTrimEditor(page);
  await page.getByRole('button', { name: 'Next', exact: true }).tap();
  await expect(review).toHaveAttribute('data-post-id', '102');
  await page.locator('#ll-save-all').tap();
  await expect(page.locator('.ll-frontend-queue-count')).toHaveText('1/3');
  await expect(review).toHaveAttribute('data-post-id', '101');
  await page.clock.runFor(1200);
  await expect(page.getByRole('tab', { selected: true })).toHaveText('Queue');
  await expect(page.locator('.ll-queue-status.is-moving-to-duplicates')).toHaveCount(0);
});

test('an unconfirmed last approval waits for Retry before announcing duplicates', async ({ page }) => {
  await mountProcessor(page, { queueSize: 1, withDuplicate: true, i18n: { movingToDuplicates: 'Şimdi kopyalara geçiyoruz…' } });
  await expectFirstTrimEditor(page);
  await page.locator('#ll-save-all').tap();
  const retry = page.locator('#ll-frontend-retry-upload');
  await expect(retry).toBeVisible();
  expect(await page.evaluate(() => window.processorCalls.queue.some(call => call.tab === 'duplicates'))).toBe(false);
  await retry.tap();
  await expect(page.locator('.is-moving-to-duplicates .ll-queue-status-text')).toHaveText('Şimdi kopyalara geçiyoruz…');
  await expect(page.locator('.ll-review-file')).toHaveAttribute('data-post-id', '104');
});

test('deleting the last take lets the reviewer retry a failed duplicate lookup', async ({ page }) => {
  await mountProcessor(page, { queueSize: 1, withDuplicate: true });
  const review = await expectFirstTrimEditor(page);
  await page.evaluate(() => {
    const fetch = window.fetch;
    window.fetch = async (url, options) => {
      if (new URLSearchParams(options?.body).get('tab') === 'duplicates') {
        window.fetch = fetch;
        return new Response('Unavailable', { status: 503 });
      }
      return fetch(url, options);
    };
  });
  page.once('dialog', dialog => dialog.accept());
  await review.locator('.ll-delete-review-btn').tap();
  await expect(page.locator('.ll-frontend-queue-count')).toHaveText('1/2');
  await page.locator('.ll-recordings-list.is-active .ll-queue-retry').tap();
  await expect(page.locator('.ll-queue-status.is-moving-to-duplicates')).toBeVisible();
  await expect(review).toHaveAttribute('data-post-id', '104');
});

test('the default entry finds duplicates when the new-recording queue is empty', async ({ page }) => {
  await mountProcessor(page, { workTab: 'duplicates' });
  await expect(page.locator('.ll-audio-processor-tab.is-active')).toHaveAttribute('data-tab', 'duplicates');
  await expectFirstTrimEditor(page);
  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.queue.slice(0, 2).map(call => call.tab)).toEqual(['queue', 'duplicates']);
  expect(calls.save).toEqual([]);
});

test('saving the last Reprocess recording returns to Queue without replaying it', async ({ page }) => {
  await mountProcessor(page, { workTab: 'reprocess', interruptFirstSave: false });
  const dialog = page.getByRole('dialog', { name: 'Audio Processor' });
  await dialog.getByRole('tab', { name: 'Reprocess' }).click();
  const review = await expectFirstTrimEditor(page);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([{ id: 101, clip: true }]);

  await dialog.getByRole('button', { name: 'Approve' }).click();
  await expect(dialog.locator('.ll-audio-processor-tab.is-active')).toHaveAttribute('data-tab', 'queue');
  await expect(review).toHaveCount(0);
  await expect(dialog.locator('#ll-frontend-upload-status')).toBeEmpty();
  await expect(dialog.locator('.ll-frontend-upload-feedback')).toBeHidden();
  const calls = await page.evaluate(() => window.processorCalls);
  expect(calls.save.map(call => call.id)).toEqual([101]);
  expect(calls.queue.filter(call => call.tab === 'reprocess')).toHaveLength(1);
  expect(calls.play).toEqual([{ id: 101, clip: true }]);

  await dialog.getByRole('tab', { name: 'Reprocess' }).click();
  await expectFirstTrimEditor(page);
  await expect.poll(() => getPlaybackAttempts(page)).toEqual([
    { id: 101, clip: true },
    { id: 101, clip: true },
  ]);
  expect(await page.evaluate(() => window.processorCalls.queue.filter(call => call.tab === 'reprocess').length)).toBe(2);
});

test('processing controls are visible and either word heading line opens inline editing', async ({ page }) => {
  await mountProcessor(page);
  const review = await expectFirstTrimEditor(page);
  await expect(review.getByRole('checkbox', { name: 'Trim' })).toBeVisible();
  await expect(review.getByRole('checkbox', { name: 'Noise Reduction' })).toBeVisible();
  await expect(review.getByRole('checkbox', { name: 'Loudness' })).toBeVisible();
  await expect(review.locator('.ll-recording-type-select')).toBeVisible();
  await expect(review.locator('.ll-frontend-review-settings')).toHaveCount(0);

  const word = review.getByRole('textbox', { name: 'Word', exact: true });
  const translation = review.getByRole('textbox', { name: 'Translation', exact: true });
  await review.locator('.ll-recording-title-text').click();
  await expect(word).toBeFocused();
  await word.fill('Updated word');
  await translation.fill('Yeni çeviri');
  await review.getByRole('button', { name: 'Save changes' }).click();
  await expect(review.locator('.ll-recording-title-text')).toHaveText('Updated word');
  await expect(review.locator('.ll-recording-translation-text')).toHaveText('Yeni çeviri');
  expect(await page.evaluate(() => window.processorCalls.edit)).toEqual([
    { wordText: 'Updated word', translationText: 'Yeni çeviri', wordset: '78', wordId: '501' },
  ]);

  await review.locator('.ll-recording-translation-text').click();
  await expect(translation).toBeFocused();
  await translation.fill('Unsaved edit');
  await review.getByRole('button', { name: 'Cancel', exact: true }).click();
  await expect(review.locator('.ll-recording-translation-text')).toHaveText('Yeni çeviri');
  await expect(review.getByRole('button', { name: /Edit word/ })).toBeFocused();
});
