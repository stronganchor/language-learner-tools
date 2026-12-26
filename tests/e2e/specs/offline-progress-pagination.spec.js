const { test, expect } = require('@playwright/test');
const path = require('node:path');

const origin = 'https://offline-progress-pages.test';
const trackerScript = path.resolve(__dirname, '../../../js/flashcard-widget/progress-tracker.js');
const queueKey = 'lltools_offline_progress_v2::wordset:77';
const syncAction = 'll_tools_offline_app_sync';
const readAction = 'll_tools_offline_app_word_progress_v1';
const pageSize = 1000;
const ids = Array.from({ length: 8019 }, (_, index) => index + 1);

function progressRows(scope) {
  const date = '2026-01-03 04:05:06';
  return Object.fromEntries(scope.map(id => [String(id), {
    total_coverage: 23, coverage_learning: 9, coverage_practice: 8, coverage_listening: 3,
    coverage_gender: 3, coverage_self_check: 0, correct_clean: 7, correct_after_retry: 1,
    current_correct_streak: 3, mastery_unlocked: true, incorrect: 1, lapse_count: 0, stage: 5,
    last_mode: 'gender', last_seen_at: date, updated_at: date, progress_status: 'mastered', difficulty_score: 3,
    practice_required_recording_types: ['isolation', 'question', 'introduction'],
    practice_correct_recording_types: ['isolation', 'question'],
    gender_progress: { level: 2, level1_correct: 7, level1_wrong: 1, level2_correct: 4, level2_wrong: 1,
      level3_correct: 0, level3_wrong: 0, dont_know_count: 1, seen_total: 14,
      category_name: 'Everyday vocabulary', last_seen_at: date, updated_at: date }
  }]));
}

async function openTracker(page) {
  await page.goto(origin);
  await page.addScriptTag({ path: require.resolve('jquery') });
  await page.evaluate(({ syncAction, readAction }) => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = { runtimeMode: 'offline', wordsetIds: [77], offlineSync: {
      enabled: true, ajaxUrl: '/sync', syncAction, wordProgressAction: readAction
    } };
  }, { syncAction, readAction });
  await page.addScriptTag({ path: trackerScript });
  await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    if (!tracker.getOfflineSyncSession().auth_token) {
      tracker.setOfflineSyncSession({ auth_token: 'synthetic-auth', user: { id: 9 } });
    }
  });
}

function track(page, id) {
  return page.evaluate(wordId => window.LLFlashcards.ProgressTracker.trackWordExposure({ wordId, flushDelay: 120000 }), id);
}

function beginSync(page) {
  return page.evaluate(wordIds => {
    window.currentSync = window.LLFlashcards.ProgressTracker.syncFromServer({ wordIds });
  }, ids);
}

function finishSync(page) {
  return page.evaluate(async () => {
    const { failed, local_storage_failed, error } = await window.currentSync;
    return { failed, local_storage_failed, error };
  });
}

async function installServer(page, beforeReply = () => {}, coverage = () => 23) {
  const requests = [];
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: '<main>Offline</main>' }));
  await page.route(origin + '/sync', async route => {
    const fields = new URLSearchParams(route.request().postData());
    const action = fields.get('action');
    const requested = JSON.parse(fields.get('word_ids') || '[]');
    const scope = requested.slice(0, pageSize);
    const eventIds = JSON.parse(fields.get('events') || '[]').map(event => event.event_uuid);
    const info = { action, keys: [...fields.keys()].sort(), requested: requested.length,
      version: fields.get('word_progress_version'), first: scope[0], count: scope.length, eventIds };
    requests.push(info);
    const failure = await beforeReply(info);
    if (failure) return route.fulfill({ status: 503, json: { success: false, data: { code: 'temporarily_unavailable' } } });
    const rows = progressRows(scope);
    for (const [id, row] of Object.entries(rows)) {
      const count = coverage(Number(id));
      if (count === null) delete rows[id];
      else row.total_coverage = count;
    }
    const data = { word_progress_version: 1, scope_word_ids: scope, progress_words: rows };
    if (action === syncAction) Object.assign(data, { word_progress_page_size: pageSize, stats: { failed: 0 },
      auth: { user: { id: 9 } }, state: { wordset_id: 77 }, server_time: '2026-01-03T04:05:06Z' });
    return route.fulfill({ json: { success: true, data } });
  });
  return requests;
}

async function persistedQueue(page) {
  return page.evaluate(key => JSON.parse(localStorage.getItem(key) || '{}').queue?.map(event => event.event_uuid) || [], queueKey);
}

test('offline sync posts the launcher selection and preserves newer edits through acknowledgement', async ({ page }) => {
  await installServer(page);
  await openTracker(page);
  const result = await page.evaluate(async () => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const flash = window.llToolsFlashcardsData;
    tracker.saveStudyState({ category_ids: [1], starred_word_ids: [11] });
    // The offline launcher writes its own small selection record and updates
    // the runtime, leaving the much larger progress journal alone.
    flash.userStudyState.category_ids = [2, 3];
    const request = jQuery.Deferred();
    let sent, published;
    jQuery.post = (_url, payload) => { sent = JSON.parse(payload.state); return request; };
    jQuery(document).on('lltools:remote-sync-snapshot', (_event, data) => { published = data.state; });
    const first = tracker.syncFromServer({ wordIds: [1, 2] });
    flash.userStudyState.category_ids = [];
    window.llToolsStudyPrefs = { starredWordIds: [12], fastTransitions: false };
    request.resolve({ success: true, data: { state: { ...sent, fast_transitions: true } } });
    await first;
    return { sent, published, runtime: flash.userStudyState, saved: tracker.getStoredStudyState() };
  });
  expect(result.sent).toMatchObject({ category_ids: [2, 3], starred_word_ids: [11] });
  for (const state of [result.published, result.runtime, result.saved]) {
    expect(state).toMatchObject({ category_ids: [], starred_word_ids: [12], fast_transitions: true });
  }
});

test('incremental offline activity updates matching cards without repeatedly walking an exported pack', async ({ page }) => {
  const requests = await installServer(page);
  await openTracker(page);
  const result = await page.evaluate(async () => {
    const tracker = window.LLFlashcards.ProgressTracker;
    let reads = 0;
    const cards = Array.from({ length: 5000 }, (_, index) => ({
      get id() { reads++; return index + 1; }
    }));
    const linked = { is_prompt_card: true, prompt_card_id: 400, progress_word_id: 7 };
    const pack = window.llToolsFlashcardsData.offlineCategoryData = { cards, prompts: [linked] };
    tracker.trackWordExposure({ word: linked, flushDelay: 120000 });
    reads = 0;
    tracker.trackWordExposure({ word: linked, flushDelay: 120000 });
    const coverage = [cards[6].progress_total_coverage, linked.progress_total_coverage, linked.prompt_card_progress.exposure_total];
    await tracker.flush();
    const incrementalReads = reads;
    pack.prompts = [{ is_prompt_card: true, prompt_card_id: 401, progress_word_id: 9000 }];
    tracker.trackWordExposure({ word: pack.prompts[0], flushDelay: 120000 });
    return { incrementalReads, coverage, updated: pack.prompts[0].progress_total_coverage,
      last: tracker.collectOfflineWordIds().at(-1) };
  });
  expect(result.coverage).toEqual([2, 2, 2]);
  expect(result.incrementalReads).toBeLessThan(20);
  expect(result.updated).toBe(1);
  expect(result.last).toBe(9000);
  expect(requests.map(({ first, count }) => [first, count])).toEqual([[7, 1]]);
});

for (const size of [2, 1001]) {
  test(`a replacement session gets one complete ${size}-word readback after the old one settles`, async ({ page }) => {
    await installServer(page);
    await openTracker(page);
    await page.evaluate(wordIds => {
      const tracker = window.LLFlashcards.ProgressTracker;
      const post = jQuery.post;
      window.calls = [];
      jQuery.post = (url, data) => {
        const scope = JSON.parse(data.word_ids);
        window.calls.push([data.auth_token, scope[0]]);
        if (data.auth_token === 'synthetic-auth' && scope[0] === (wordIds.length > 1000 ? 1001 : 1)) {
          const held = jQuery.Deferred();
          window.releaseOld = () => held.reject({ status: 429, getResponseHeader: () => '300' });
          return held;
        }
        return post(url, data);
      };
      window.startSync = () => tracker.syncFromServer({ wordIds });
      window.oldSync = window.startSync();
    }, ids.slice(0, size));
    await page.waitForFunction(() => !!window.releaseOld);
    const oldCalls = await page.evaluate(() => {
      const tracker = window.LLFlashcards.ProgressTracker;
      tracker.clearOfflineSyncSession();
      tracker.setOfflineSyncSession({ auth_token: 'superseded', user: { id: 10 } });
      window.superseded = window.startSync();
      tracker.clearOfflineSyncSession();
      tracker.setOfflineSyncSession({ auth_token: 'replacement', user: { id: 11 } });
      window.fresh = [window.startSync(), window.startSync()];
      return window.calls;
    });
    const offsets = size > 1000 ? [1, 1001] : [1];
    expect(oldCalls).toEqual(offsets.map(offset => ['synthetic-auth', offset]));
    const result = await page.evaluate(async () => {
      window.releaseOld();
      const [old, superseded, ...fresh] = await Promise.all([window.oldSync, window.superseded, ...window.fresh]);
      return {
        stale: [old.stale_context, superseded.stale_context],
        lengths: fresh.map(sync => sync.data?.scope_word_ids?.length),
        state: window.LLFlashcards.ProgressTracker.getSyncState()
      };
    });
    expect(result.stale).toEqual([true, true]);
    expect(result.lengths).toEqual([size, size]);
    expect(result.state).toMatchObject({ pending: 0, backing_off: false, reading_word_progress: false });
    await page.waitForTimeout(150); // Also cover the 50 ms activity follow-up timer.
    expect(await page.evaluate(() => window.calls)).toEqual([...oldCalls, ...offsets.map(offset => ['replacement', offset])]);
  });
}

for (const outcome of ['rate limit', 'timeout', 'partial success']) {
  test(`a late ${outcome} preserves unacknowledged activity without changing the replacement offline session`, async ({ page }) => {
    await installServer(page);
    await openTracker(page);
    const result = await page.evaluate(async ({ outcome, key }) => {
      const tracker = window.LLFlashcards.ProgressTracker;
      const pending = jQuery.Deferred();
      window.llToolsFlashcardsData.progressSyncTimeoutMs = 250;
      jQuery.post = () => pending;
      const first = tracker.trackWordExposure({ wordId: 1 });
      const second = tracker.trackWordExposure({ wordId: 2 });
      const original = tracker.syncFromServer({ wordIds: [1, 2] });
      tracker.clearOfflineSyncSession();
      tracker.setOfflineSyncSession({ auth_token: 'renewed-token', user: { id: 9 } });
      const newer = tracker.trackWordExposure({ wordId: 3 });
      if (outcome === 'rate limit') {
        pending.reject({ status: 429, getResponseHeader: () => '300' });
      } else if (outcome === 'partial success') {
        pending.resolve({ success: true, data: {
          stats: { failed: 1, failed_event_uuids: [second] }, state: { starred_word_ids: [99] }
        } });
      }
      const response = await original;
      const state = tracker.getSyncState();
      const stored = JSON.parse(localStorage.getItem(key));
      const replay = [];
      jQuery.post = (_url, data) => {
        replay.push({ token: data.auth_token, events: JSON.parse(data.events).map(event => event.event_uuid) });
        return jQuery.Deferred().resolve({ success: true, data: { stats: { failed: 0 } } });
      };
      await tracker.flush();
      return { first, second, newer, response, state, replay, persisted: stored.queue.map(event => event.event_uuid),
        error: stored.last_sync_error, retry: stored.sync_retry_not_before_ms, stars: stored.study_state.starred_word_ids };
    }, { outcome, key: queueKey });
    const expected = outcome === 'partial success' ? [result.second, result.newer] : [result.first, result.second, result.newer];
    expect(result.response).toMatchObject({ stale_context: true });
    expect(result.state).toMatchObject({ connected: true, backing_off: false, last_sync_error: '' });
    expect(result.persisted).toEqual(expected);
    expect(result.error).toBe('');
    expect(result.retry).toBe(0);
    expect(result.stars).toBeUndefined();
    expect(result.replay).toEqual([{ token: 'renewed-token', events: expected }]);
    expect(await persistedQueue(page)).toEqual([]);
  });
}

function observeWriteAcknowledgements(page) {
  const acknowledged = new Set();
  page.on('response', response => {
    if (!response.ok() || response.url() !== origin + '/sync') return;
    const fields = new URLSearchParams(response.request().postData());
    if (fields.get('action') !== syncAction) return;
    for (const event of JSON.parse(fields.get('events') || '[]')) acknowledged.add(event.event_uuid);
  });
  return acknowledged;
}

async function hydratedCount(page, count = 23) {
  return page.evaluate(({ wordIds, count }) => {
    const words = wordIds.map(id => ({ id }));
    window.LLFlashcards.ProgressTracker.hydrateWords(words);
    return words.filter(word => word.progress_total_coverage === count).length;
  }, { wordIds: ids, count });
}

test('dense offline progress exceeds the legacy storage limit and survives an interrupted read after reload', async ({ page }, testInfo) => {
  const acknowledged = observeWriteAcknowledgements(page);
  let release;
  const resume = new Promise(resolve => { release = resolve; });
  let interrupted = false;
  const requests = await installServer(page, async info => {
    if (!interrupted && info.action === readAction && info.first === 3001) {
      interrupted = true;
      await resume;
      return true;
    }
  });
  await page.goto(origin);
  const characters = JSON.stringify(progressRows(ids)).length;
  const fitsLegacyStore = await page.evaluate(length => {
    try { localStorage.setItem('quota-probe', 'x'.repeat(length)); return true; }
    catch (error) { if (error.name === 'QuotaExceededError') return false; throw error; }
    finally { localStorage.removeItem('quota-probe'); }
  }, characters);
  await testInfo.attach('dense-snapshot-size', { contentType: 'application/json',
    body: JSON.stringify({ words: ids.length, serializedCharacters: characters, fitsLegacyStore }) });
  expect(fitsLegacyStore).toBe(false);
  await openTracker(page);
  const initial = await track(page, 8110);
  await beginSync(page);
  await expect.poll(() => requests[0]?.version, { timeout: 3000 }).toBe('1');
  await expect.poll(() => interrupted).toBe(true);
  const newer = await track(page, 8111);
  expect(await persistedQueue(page)).toContain(newer);
  release();
  await finishSync(page);
  await openTracker(page);
  await beginSync(page);
  await finishSync(page);
  await expect.poll(() => hydratedCount(page)).toBe(ids.length);
  // Navigation can abort a send. Wait for the UUID's successful retry and durable removal.
  await expect.poll(() => [...acknowledged]).toEqual([initial, newer]);
  await expect.poll(() => persistedQueue(page)).toEqual([]);
  const reads = requests.filter(request => request.action === readAction);
  expect(reads.map(request => request.first)).toEqual([1001, 2001, 3001, 3001, 4001, 5001, 6001, 7001, 8001]);
  expect(reads.every(request => request.count <= pageSize
    && JSON.stringify(request.keys) === JSON.stringify(['action', 'auth_token', 'word_ids']))).toBe(true);
  const writes = requests.filter(request => request.action === syncAction);
  expect(writes[0].requested).toBeLessThanOrEqual(5000);
  expect(writes.flatMap(request => request.eventIds).filter(id => id === initial)).toHaveLength(1);
  expect(writes.slice(1).every(request => request.eventIds.length > 0)).toBe(true);
});

test('an interrupted replacement preserves the prior complete snapshot offline and resumes only the missing pages', async ({ page }) => {
  let replacement = false;
  let failPage = true;
  const requests = await installServer(page, info => {
    if (replacement && failPage && info.action === readAction && info.first === 2001) {
      failPage = false;
      return true;
    }
  }, () => replacement ? 24 : 23);
  await openTracker(page);
  await beginSync(page);
  await finishSync(page);
  expect(await hydratedCount(page)).toBe(ids.length);
  const firstRunCount = requests.length;
  replacement = true;
  await beginSync(page);
  await finishSync(page);
  expect(requests.slice(firstRunCount).map(request => request.first)).toEqual([1, 1001, 2001]);
  await openTracker(page);
  await expect.poll(() => hydratedCount(page, 23)).toBe(ids.length);
  expect(await hydratedCount(page, 24)).toBe(0);
  const beforeRetry = requests.length;
  await beginSync(page);
  await finishSync(page);
  expect(await hydratedCount(page, 24)).toBe(ids.length);
  const retry = requests.slice(beforeRetry);
  expect(retry.every(request => request.action === readAction)).toBe(true);
  expect(retry.map(request => request.first)).toEqual([2001, 3001, 4001, 5001, 6001, 7001, 8001]);
});

test('a localStorage quota failure retains the last durable event and recovers new local edits without consuming the dense snapshot', async ({ page }) => {
  await installServer(page);
  await openTracker(page);
  await beginSync(page);
  await finishSync(page);
  const first = await track(page, 8300);
  expect(await persistedQueue(page)).toContain(first);
  await page.evaluate(() => {
    // Fill a separate key on this test origin to the browser's actual quota.
    let low = 0, high = 8 * 1024 * 1024;
    while (low < high) {
      const length = Math.ceil((low + high) / 2);
      try { localStorage.setItem('space-filler', 'x'.repeat(length)); low = length; }
      catch (error) { if (error.name !== 'QuotaExceededError') throw error; high = length - 1; }
    }
    localStorage.setItem('space-filler', 'x'.repeat(low));
  });
  const second = await track(page, 8301);
  const duringQuota = await page.evaluate(() => window.LLFlashcards.ProgressTracker.getSyncState());
  expect(duringQuota).toMatchObject({ local_storage_failed: true, pending: 2 });
  expect(await persistedQueue(page)).toEqual([first]);
  await page.evaluate(() => localStorage.removeItem('space-filler'));
  const third = await track(page, 8302);
  expect(await persistedQueue(page)).toEqual([first, second, third]);
  await openTracker(page);
  await expect.poll(() => hydratedCount(page)).toBe(ids.length);
  expect(await persistedQueue(page)).toEqual([first, second, third]);
});

test('an IndexedDB quota error keeps the acknowledged page cursor and the learner activity journal', async ({ page }) => {
  const acknowledged = observeWriteAcknowledgements(page);
  const requests = await installServer(page);
  await openTracker(page);
  await page.evaluate(() => {
    const put = IDBObjectStore.prototype.put;
    IDBObjectStore.prototype.put = function (value, key) {
      if (value?.['2001']?.total_coverage) {
        IDBObjectStore.prototype.put = put;
        this.transaction.abort();
        throw new DOMException('Injected quota failure', 'QuotaExceededError');
      }
      return put.call(this, value, key);
    };
  });
  const first = await track(page, 9000);
  await beginSync(page);
  expect(await finishSync(page)).toMatchObject({ failed: true, local_storage_failed: true });
  expect(requests.map(request => request.first)).toEqual([1, 1001, 2001]);
  const newer = await track(page, 9001);
  expect(await persistedQueue(page)).toContain(newer);
  await openTracker(page);
  await beginSync(page);
  await finishSync(page);
  expect(await hydratedCount(page)).toBe(ids.length);
  expect(requests.filter(request => request.action === readAction).map(request => request.first)).toEqual([
    1001, 2001, 2001, 3001, 4001, 5001, 6001, 7001, 8001
  ]);
  expect(requests.flatMap(request => request.eventIds).filter(id => id === first)).toHaveLength(1);
  await expect.poll(() => [...acknowledged]).toEqual([first, newer]);
  await expect.poll(() => persistedQueue(page)).toEqual([]);
});

test('a local exposure during the last pages stays visible in the snapshot sent to the dashboard', async ({ page }) => {
  let release;
  const gate = new Promise(resolve => { release = resolve; });
  let refreshing = false, held = false;
  await installServer(page, async info => {
    if (refreshing && info.action === readAction && info.first === 7001) {
      held = true;
      await gate;
    }
  }, id => id === 7101 ? null : 23);
  await openTracker(page);
  await beginSync(page);
  await finishSync(page);
  await page.evaluate(() => {
    jQuery(document).on('lltools:remote-sync-snapshot', (_event, snapshot) => {
      if (snapshot.scope_word_ids?.length === 8019) {
        window.dashboardCoverage = [7100, 7101].map(id => snapshot.progress_words?.[id]?.total_coverage);
      }
    });
  });
  refreshing = true;
  await beginSync(page);
  await expect.poll(() => held).toBe(true);
  await page.clock.setFixedTime(new Date('2026-01-03T04:05:06Z'));
  await track(page, 7100);
  await track(page, 7101);
  release();
  await finishSync(page);
  const row = await page.evaluate(() => {
    const words = [{ id: 7100 }, { id: 7101 }];
    window.LLFlashcards.ProgressTracker.hydrateWords(words);
    return { cards: words.map(word => word.progress_total_coverage), dashboard: window.dashboardCoverage };
  });
  expect(row).toEqual({ cards: [24, 1], dashboard: [24, 1] });
});

test('a delayed page in one tab cannot replace a later completed readback from another tab', async ({ page, context }) => {
  let release;
  const gate = new Promise(resolve => { release = resolve; });
  let held = false;
  const original = await installServer(page, async info => {
    if (info.action === readAction && info.first === 2001) {
      held = true;
      await gate;
    }
  });
  await openTracker(page);
  await beginSync(page);
  await expect.poll(() => held).toBe(true);
  const second = await context.newPage();
  const resumed = await installServer(second, () => {}, () => 24);
  try {
    await openTracker(second);
    await beginSync(second);
    await finishSync(second);
    expect(resumed.every(request => request.action === readAction)).toBe(true);
    expect(resumed[0].first).toBe(2001);
    expect(await hydratedCount(second, 24)).toBe(ids.length - 2000);
  } finally {
    release();
    await second.close();
  }
  await finishSync(page);
  expect(original.map(request => request.first)).toEqual([1, 1001, 2001]);
  await openTracker(page);
  await expect.poll(() => hydratedCount(page, 24)).toBe(ids.length - 2000);
});

test('an acknowledged offline exposure cannot hide years of server history recorded in the same timestamp second', async ({ page }) => {
  const requests = await installServer(page, () => {}, id => id === 7100 ? 24 : 23);
  await openTracker(page);
  // WordPress stores timestamps to the second, including a server acknowledgement of this exposure.
  await page.clock.setFixedTime(new Date('2026-01-03T04:05:06Z'));
  const event = await track(page, 7100);
  await beginSync(page);
  await finishSync(page);
  expect(requests[0].eventIds).toEqual([event]);
  const coverage = await page.evaluate(() => {
    const word = { id: 7100 };
    window.LLFlashcards.ProgressTracker.hydrateWords([word]);
    return word.progress_total_coverage;
  });
  expect(coverage).toBe(24);
});

test('a newer incremental sync wins timestamp ties only against the snapshot it followed', async ({ page }) => {
  let coverage = 23;
  const requests = await installServer(page, () => {}, id => id === 7100 ? coverage : 23);
  await openTracker(page);
  await page.clock.setFixedTime(new Date('2026-01-03T04:05:06Z'));
  await beginSync(page);
  await finishSync(page);
  expect(await hydratedCount(page)).toBe(ids.length);

  coverage = 24;
  const event = await track(page, 7100);
  await page.evaluate(wordIds => window.LLFlashcards.ProgressTracker.flush({ wordIds }), ids);
  expect(requests.at(-1)).toMatchObject({ action: syncAction, requested: 1, first: 7100, eventIds: [event] });
  expect(await persistedQueue(page)).toEqual([]);
  expect(await hydratedCount(page, 24)).toBe(1);
  await openTracker(page);
  await expect.poll(() => hydratedCount(page)).toBe(ids.length - 1);
  expect(await hydratedCount(page, 24)).toBe(1);

  coverage = 25;
  await beginSync(page);
  await finishSync(page);
  expect(await hydratedCount(page, 25)).toBe(1);
  await openTracker(page);
  await expect.poll(() => hydratedCount(page, 25)).toBe(1);
});

test('a first-device exposure during the initial readback adds to previously unseen server history', async ({ page }) => {
  let release;
  const gate = new Promise(resolve => { release = resolve; });
  let held = false;
  await installServer(page, async info => {
    if (info.action === readAction && info.first === 7001) {
      held = true;
      await gate;
    }
  });
  await openTracker(page);
  await beginSync(page);
  await expect.poll(() => held).toBe(true);
  await track(page, 7100);
  release();
  await finishSync(page);
  const result = await page.evaluate(() => {
    const word = { id: 7100 };
    window.LLFlashcards.ProgressTracker.hydrateWords([word]);
    return { coverage: word.progress_total_coverage, practice: word.practice_exposure_count };
  });
  expect(result).toEqual({ coverage: 24, practice: 9 });
});
