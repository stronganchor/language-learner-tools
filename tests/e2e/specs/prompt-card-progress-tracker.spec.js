const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const progressTrackerSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/progress-tracker.js'),
  'utf8'
);
const progressScopeA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const progressScopeB = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const storageTestUrl = 'https://ll-progress-journal.test/';

async function openStorageBackedPage(page) {
  await page.route(`${storageTestUrl}**`, route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><body></body></html>'
  }));
  await page.goto(storageTestUrl);
}

for (const failure of ['unreadable', 'malformed']) {
  test(`offline progress preserves queued events and identity when storage is ${failure}`, async ({ page }) => {
    await openStorageBackedPage(page);
    const key = 'lltools_offline_progress_v2::wordset:77';
    const setup = () => { window.llToolsFlashcardsData = { runtimeMode: 'offline', wordsetIds: [77] }; };
    await page.evaluate(setup);
    await page.addScriptTag({ content: progressTrackerSource });
    const original = await page.evaluate(storageKey => {
      window.LLFlashcards.ProgressTracker.trackWordOutcome({ wordId: 1, categoryId: 5, isCorrect: true });
      return localStorage.getItem(storageKey);
    }, key);

    await page.reload();
    await page.evaluate(setup);
    await page.evaluate(({ storageKey, failureKind }) => {
      const read = Storage.prototype.getItem;
      window.blockProgressRead = true;
      Storage.prototype.getItem = function (name) {
        if (name === storageKey && window.blockProgressRead) {
          if (failureKind === 'malformed') return '{"queue":';
          throw new DOMException('Storage unavailable', 'SecurityError');
        }
        return read.call(this, name);
      };
      window.readOriginalProgress = () => read.call(localStorage, storageKey);
    }, { storageKey: key, failureKind: failure });
    await page.addScriptTag({ content: progressTrackerSource });
    const blocked = await page.evaluate(async () => {
      const tracker = window.LLFlashcards.ProgressTracker;
      tracker.trackWordOutcome({ wordId: 1, categoryId: 5, isCorrect: true });
      const id = tracker.trackWordOutcome({ wordId: 2, categoryId: 5, isCorrect: true });
      return { id, storage: window.readOriginalProgress(), state: tracker.getSyncState(), result: await tracker.flush() };
    });
    expect(blocked.storage).toBe(original);
    expect(blocked.state.local_storage_failed).toBe(true);
    expect(blocked.result).toMatchObject({ queued: 2, deferred: true, local_storage_failed: true });

    const recovered = await page.evaluate(async storageKey => {
      window.blockProgressRead = false;
      const tracker = window.LLFlashcards.ProgressTracker;
      await tracker.flush();
      return { persisted: JSON.parse(localStorage.getItem(storageKey)), state: tracker.getSyncState() };
    }, key);
    const prior = JSON.parse(original);
    expect(recovered.state.local_storage_failed).toBe(false);
    expect(recovered.persisted.queue.map(event => event.word_id)).toEqual([1, 1, 2]);
    expect(recovered.persisted.queue[0].event_uuid).toBe(prior.queue[0].event_uuid);
    expect(recovered.persisted.queue[2].event_uuid).toBe(blocked.id);
    expect(recovered.persisted.queue.every(event =>
      event.device_id === prior.device_id && event.profile_id === prior.profile_id
    )).toBe(true);
    expect(recovered.persisted.words['1'].correct_clean).toBe(2);
    expect(recovered.persisted.words['2'].correct_clean).toBe(1);
  });
}

test('offline sync restores the saved account and latest study preferences after failed reads', async ({ page }) => {
  await openStorageBackedPage(page);
  const setup = () => {
    window.sentOfflineRequests = [];
    window.jQuery = {
      post(_url, data) {
        window.sentOfflineRequests.push(data);
        return {
          done(callback) {
            callback({ success: true, data: { state: JSON.parse(data.state) } });
            return this;
          },
          fail() { return this; }
        };
      }
    };
    window.llToolsFlashcardsData = {
      runtimeMode: 'offline', wordsetIds: [77], userStudyState: { wordset_id: 77 },
      offlineSync: { enabled: true, ajaxUrl: '/sync', syncAction: 'fixture_sync' }
    };
  };
  await page.evaluate(setup);
  await page.addScriptTag({ content: progressTrackerSource });
  await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setOfflineSyncSession({ auth_token: 'saved-token', user: { id: 7 } });
    tracker.saveStudyState({ starred_word_ids: [1], fast_transitions: false });
  });
  await page.reload();
  await page.evaluate(setup);
  await page.evaluate(() => {
    const read = Storage.prototype.getItem;
    window.allowOfflineReads = false;
    Storage.prototype.getItem = function (key) {
      if (!window.allowOfflineReads && key.startsWith('lltools_offline_')) throw Error('Read failed');
      return read.call(this, key);
    };
    window.snapshotBytes = () => ['progress_v2', 'sync_session_v1'].map(name =>
      read.call(localStorage, 'lltools_offline_' + name + '::wordset:77'));
  });
  const original = await page.evaluate(() => window.snapshotBytes());
  await page.addScriptTag({ content: progressTrackerSource });
  const blocked = await page.evaluate(async () => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.saveStudyState({ starred_word_ids: [2], fast_transitions: false });
    tracker.saveStudyState({ starred_word_ids: [2, 3], fast_transitions: true });
    return { bytes: window.snapshotBytes(), state: tracker.getSyncState(), sync: await tracker.syncFromServer() };
  });
  expect(blocked.bytes).toEqual(original);
  expect(blocked.state).toMatchObject({ connected: false, local_storage_failed: true, pending: 0 });
  expect(blocked.sync).toMatchObject({ deferred: true, local_storage_failed: true, queued: 0 });
  const recovered = await page.evaluate(async () => {
    window.allowOfflineReads = true;
    const tracker = window.LLFlashcards.ProgressTracker;
    await tracker.syncFromServer();
    return { connection: tracker.getSyncState(), prefs: tracker.getStoredStudyState(), bytes: window.snapshotBytes(), sent: window.sentOfflineRequests };
  });
  expect(recovered.connection).toMatchObject({ connected: true, local_storage_failed: false, auth: { token: 'saved-token' } });
  expect(recovered.prefs).toMatchObject({ starred_word_ids: [2, 3], fast_transitions: true });
  expect(recovered.bytes[1]).toBe(original[1]);
  expect(recovered.sent).toHaveLength(1);
  expect(recovered.sent[0].auth_token).toBe('saved-token');
  expect(JSON.parse(recovered.sent[0].state)).toMatchObject(recovered.prefs);
  await page.reload();
  await page.evaluate(setup);
  await page.addScriptTag({ content: progressTrackerSource });
  expect(await page.evaluate(() => window.LLFlashcards.ProgressTracker.getStoredStudyState())).toEqual(recovered.prefs);
});

test('guest activity sends only a nonce after an actual round and retries a stale cached nonce once', async ({ page }) => {
  await openStorageBackedPage(page);
  const pings = [];
  await page.route('**/wp-admin/admin-ajax.php', async route => {
    const request = route.request();
    const body = Object.fromEntries(new URLSearchParams(request.postData()));
    pings.push({ method: request.method(), body });
    if (body.nonce === 'cached-nonce') {
      await route.fulfill({ status: 403, json: { success: false, data: { nonce: 'fresh-nonce' } } });
    } else {
      await route.fulfill({ json: { success: true } });
    }
  });
  await page.evaluate(() => {
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      isUserLoggedIn: false,
      guestActivityNonce: 'cached-nonce'
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setContext({ mode: 'practice', wordsetId: 77 });
    tracker.trackModeSessionComplete({ mode: 'practice' });
    tracker.trackWordExposure({ wordId: 0 });
    window.llToolsFlashcardsData.isUserLoggedIn = true;
    tracker.trackWordExposure({ wordId: 14 });
    window.llToolsFlashcardsData.isUserLoggedIn = false;
  });
  expect(pings).toEqual([]);

  await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.trackWordExposure({ wordId: 15 });
    tracker.trackWordOutcome({ wordId: 15, isCorrect: true });
  });
  await expect.poll(() => pings).toEqual([
    { method: 'POST', body: { action: 'll_tools_record_guest_activity', nonce: 'cached-nonce' } },
    { method: 'POST', body: { action: 'll_tools_record_guest_activity', nonce: 'fresh-nonce' } }
  ]);
  await expect.poll(() => page.evaluate(() => sessionStorage.getItem('lltools_guest_activity_day:/wp-admin/admin-ajax.php')))
    .toMatch(/^\d{4}-\d{2}-\d{2}$/);

  await page.evaluate(() => window.LLFlashcards.ProgressTracker.trackWordExposure({ wordId: 16 }));
  expect(pings).toHaveLength(2);
});

test('guest reporting can retry when the stale nonce response body exceeds the deadline', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.clock.install({ time: new Date('2026-12-04T23:59:55Z') });
  await page.evaluate(() => {
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp', ajaxurl: '/wp-admin/admin-ajax.php', isUserLoggedIn: false, guestActivityNonce: 'cached'
    };
    window.activityNonces = [];
    window.fetch = async (_url, options) => {
      window.activityNonces.push(options.body.get('nonce'));
      if (window.activityNonces.length === 1) {
        window.activitySignal = options.signal;
        return { status: 403, json: () => new Promise(resolve => { window.releaseActivityBody = resolve; }) };
      }
      return { ok: true, status: 200, json: async () => ({ success: true }) };
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });
  const track = () => page.evaluate(() => window.LLFlashcards.ProgressTracker.trackWordExposure({ wordId: 15 }));
  await track();
  await expect.poll(() => page.evaluate(() => typeof window.releaseActivityBody)).toBe('function');
  await page.clock.fastForward(15000);
  await page.evaluate(() => window.releaseActivityBody({ data: { nonce: 'late' } }));
  expect(await page.evaluate(() => window.activitySignal.aborted)).toBe(true);
  await track();
  await expect.poll(() => page.evaluate(() => window.activityNonces)).toEqual(['cached', 'cached']);
  await expect.poll(() => page.evaluate(() => sessionStorage.getItem('lltools_guest_activity_day:/wp-admin/admin-ajax.php')))
    .toBe('2026-12-05');
});

test('guest reporting backs off on disabled and rate-limited replies without marking a day as recorded', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.clock.install({ time: new Date('2026-12-04T12:00:00Z') });
  let count = 0;
  await page.route('**/wp-admin/admin-ajax.php', async route => {
    count += 1;
    if (count === 1) {
      await route.fulfill({ status: 403, json: { success: false, data: { code: 'guest_activity_disabled' } } });
    } else if (count === 2) {
      await route.fulfill({ status: 429, headers: { 'Retry-After': '60' }, json: { success: false } });
    } else {
      await route.fulfill({ json: { success: true } });
    }
  });
  const setUp = async () => {
    await page.evaluate(() => {
      window.llToolsFlashcardsData = {
        runtimeMode: 'wp', ajaxurl: '/wp-admin/admin-ajax.php', isUserLoggedIn: false, guestActivityNonce: 'valid'
      };
    });
    await page.addScriptTag({ content: progressTrackerSource });
  };
  const track = () => page.evaluate(() => window.LLFlashcards.ProgressTracker.trackWordExposure({ wordId: 15 }));
  const retryAt = () => page.evaluate(() => Number(sessionStorage.getItem('lltools_guest_activity_retry:/wp-admin/admin-ajax.php')));
  const recordedDay = () => page.evaluate(() => sessionStorage.getItem('lltools_guest_activity_day:/wp-admin/admin-ajax.php'));

  await setUp();
  await track();
  await expect.poll(retryAt).toBeGreaterThan(Date.parse('2026-12-04T12:04:59Z'));
  expect(await recordedDay()).toBeNull();
  await page.clock.fastForward(1000);
  await track();
  expect(count).toBe(1);
  await page.clock.fastForward(300000);
  await track();
  await expect.poll(retryAt).toBeGreaterThan(Date.parse('2026-12-04T12:05:59Z'));
  expect(await recordedDay()).toBeNull();

  await page.reload();
  await setUp();
  await track();
  expect(count).toBe(2);
  await page.clock.fastForward(61000);
  await track();
  await expect.poll(recordedDay).toBe('2026-12-04');
  expect(count).toBe(3);
});

test('continuous answers flush within a bounded window without waiting for inactivity', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent('<!doctype html><html><body></body></html>');
  const startedAt = new Date('2026-08-24T00:00:00Z');
  await page.clock.install({ time: startedAt });
  await page.clock.pauseAt(startedAt);
  await page.evaluate(() => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'bounded-sync-nonce',
      isUserLoggedIn: true,
      progressStorageScope: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__boundedProgressBatches = [];
    window.jQuery = {
      post(_url, payload) {
        const batch = JSON.parse(payload.events);
        const entry = {
          requestedAt: Date.now(),
          batch,
          resolve: null
        };
        window.__boundedProgressBatches.push(entry);
        const request = {
          done(callback) {
            entry.resolve = () => callback({
              success: true,
              data: {
                stats: {
                  received: batch.length,
                  processed: batch.length,
                  duplicates: 0,
                  invalid: 0,
                  failed: 0,
                  failed_event_uuids: []
                }
              }
            });
            return request;
          },
          fail() {
            return request;
          }
        };
        return request;
      }
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const queueOutcome = async (wordId) => page.evaluate((id) => {
    window.LLFlashcards.ProgressTracker.trackWordOutcome({
      mode: 'practice',
      wordId: id,
      categoryId: 12,
      wordsetId: 77,
      isCorrect: true,
      flushDelay: 900
    });
  }, wordId);

  await queueOutcome(101);
  for (let wordId = 102; wordId <= 108; wordId += 1) {
    await page.clock.runFor(700);
    await queueOutcome(wordId);
  }
  await page.clock.runFor(99);

  const beforeDeadline = await page.evaluate(() => ({
    now: Date.now(),
    requestedAt: window.__boundedProgressBatches.map(entry => entry.requestedAt)
  }));
  expect(beforeDeadline).toEqual({
    now: new Date('2026-08-24T00:00:04.999Z').getTime(),
    requestedAt: []
  });
  await page.clock.runFor(1);

  const firstResult = await page.evaluate(() => ({
    requestCount: window.__boundedProgressBatches.length,
    requestedAt: window.__boundedProgressBatches[0]?.requestedAt || 0,
    wordIds: (window.__boundedProgressBatches[0]?.batch || []).map(event => event.word_id)
  }));
  expect(firstResult).toEqual({
    requestCount: 1,
    requestedAt: new Date('2026-08-24T00:00:05.000Z').getTime(),
    wordIds: [101, 102, 103, 104, 105, 106, 107, 108]
  });
  await page.evaluate(() => window.__boundedProgressBatches[0].resolve());

  await queueOutcome(201);
  await page.clock.runFor(899);
  const beforeQuietPeriod = await page.evaluate(() => ({
    now: Date.now(),
    requestedAt: window.__boundedProgressBatches.map(entry => entry.requestedAt)
  }));
  expect(beforeQuietPeriod).toEqual({
    now: new Date('2026-08-24T00:00:05.899Z').getTime(),
    requestedAt: [new Date('2026-08-24T00:00:05.000Z').getTime()]
  });
  await page.clock.runFor(1);

  const secondResult = await page.evaluate(() => ({
    requestCount: window.__boundedProgressBatches.length,
    requestedAt: window.__boundedProgressBatches[1]?.requestedAt || 0,
    wordIds: (window.__boundedProgressBatches[1]?.batch || []).map(event => event.word_id)
  }));
  expect(secondResult).toEqual({
    requestCount: 2,
    requestedAt: new Date('2026-08-24T00:00:05.900Z').getTime(),
    wordIds: [201]
  });
});

test('progress tracker queues prompt-card-only events without a word progress id', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent('<!doctype html><html><body></body></html>');
  await page.evaluate(() => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '',
      userStudyNonce: '',
      isUserLoggedIn: false
    };
    window.llToolsStudyData = {};
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.clearQueue();
    tracker.setContext({
      mode: 'practice',
      wordsetId: 77,
      categoryIds: [12]
    });

    const promptWord = {
      id: 912,
      prompt_card_id: 912,
      is_prompt_card: true,
      progress_word_id: 0,
      __categoryName: 'Prompt Cards'
    };

    const exposureId = tracker.trackWordExposure({
      mode: 'practice',
      word: promptWord,
      wordId: 0,
      categoryId: 12,
      wordsetId: 77,
      promptCardId: 912
    });
    const outcomeId = tracker.trackWordOutcome({
      mode: 'practice',
      word: promptWord,
      wordId: 0,
      categoryId: 12,
      wordsetId: 77,
      promptCardId: 912,
      isCorrect: true,
      hadWrongBefore: false
    });

    return {
      exposureId,
      outcomeId,
      queueSize: tracker.getQueueSize()
    };
  });

  expect(result.exposureId).toBeTruthy();
  expect(result.outcomeId).toBeTruthy();
  expect(result.queueSize).toBe(2);
});

test('attributed category study is in the journal without updating offline word progress', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(() => {
    window.llToolsFlashcardsData = {runtimeMode:'offline',wordsetIds:[77]};
  });
  await page.addScriptTag({content:progressTrackerSource});
  const result = await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.trackWordExposure({mode:'practice',wordId:21,categoryId:73,wordsetId:77});
    const key = 'lltools_offline_progress_v2::wordset:77';
    const before = JSON.parse(localStorage.getItem(key)).words;
    tracker.trackCategoryStudy({mode:'listening',wordId:21,categoryId:73,wordsetId:77,units:1});
    tracker.trackCategoryStudy({mode:'learning',wordId:31,categoryId:73,wordsetId:77,units:1});
    const store = JSON.parse(localStorage.getItem(key));
    return {
      before,
      words:store.words,
      events:store.queue.filter(event => event.event_type === 'category_study')
        .map(event => [event.mode,event.word_id,event.category_id,event.wordset_id,event.payload.units])
    };
  });
  expect(Object.keys(result.before)).toEqual(['21']);
  expect(result.words).toEqual(result.before);
  expect(result.events).toEqual([['listening',21,73,77,1],['learning',31,73,77,1]]);
});

test('listening activity carries the matching course category ID only for unambiguous new events', async ({ page }) => {
  const key = `lltools_wp_progress_journal_v1::user:${progressScopeA}::wordset:77`;
  await openStorageBackedPage(page);
  await page.evaluate(({ key, scope }) => {
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp', isUserLoggedIn: true, progressStorageScope: scope,
      wordsetIds: [77], categories: [
        { id: 73, name: 'Animals' }, { id: 74, name: 'People' }, { id: 75, name: 'People' }
      ]
    };
    const pending = {
      event_type: 'listening_activity', mode: 'listening', wordset_id: 77, category_name: 'Animals'
    };
    sessionStorage.setItem(key, JSON.stringify({ version: 1, events: [
      { ...pending, event_uuid: 'legacy', category_id: 0 }
    ] }));
  }, { key, scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });
  const events = await page.evaluate(key => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setContext({ mode: 'listening', wordsetId: 77 });
    const round = { categoryName: 'Animals', wordsetId: 77 };
    tracker.trackCategoryStudy({ ...round, mode: 'listening', wordId: 21, units: 1 });
    tracker.trackListeningActivity(round);
    tracker.trackListeningActivity({ categoryName: 'Other', wordsetId: 77 });
    tracker.trackListeningActivity({ categoryName: 'People', wordsetId: 77 });
    window.llToolsFlashcardsData.wordsetIds = [78];
    tracker.trackListeningActivity(round);
    return JSON.parse(sessionStorage.getItem(key)).events;
  }, key);
  expect(events).toMatchObject([
    { event_uuid: 'legacy', category_id: 0 },
    { event_type: 'category_study', category_id: 73 },
    { event_type: 'listening_activity', category_id: 73, category_name: 'Animals', wordset_id: 77 },
    { event_type: 'listening_activity', category_id: 0, category_name: 'Other', wordset_id: 77 },
    { event_type: 'listening_activity', category_id: 0, category_name: 'People', wordset_id: 77 },
    { event_type: 'listening_activity', category_id: 0, category_name: 'Animals', wordset_id: 77 }
  ]);
});

test('offline Learned words stay learned and Hard after a miss and a same-round correction', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(() => {
    const learned = {
      total_coverage: 5, correct_clean: 3, current_correct_streak: 3, stage: 5, updated_at: '2026-12-01T00:00:00Z'
    };
    localStorage.setItem('lltools_offline_progress_v2::wordset:77', JSON.stringify({ words: { 21: learned, 22: learned } }));
  });
  async function startTracker() {
    await page.evaluate(() => {
      window.llToolsFlashcardsData = { runtimeMode: 'offline', wordsetIds: [77] };
    });
    await page.addScriptTag({ content: progressTrackerSource });
  }
  const word = (id = 21) => page.evaluate((wordId) => {
    const [result] = window.LLFlashcards.ProgressTracker.hydrateWords([{ id: wordId }]);
    return [result.progress_status, result.difficulty_score];
  }, id);
  const record = (isCorrect, hadWrongBefore = false) => page.evaluate((outcome) => {
    window.LLFlashcards.ProgressTracker.trackWordOutcome({
      wordId: 21, categoryId: 73, wordsetId: 77, mode: 'practice', ...outcome
    });
  }, { isCorrect, hadWrongBefore });

  await startTracker();
  expect(await word()).toEqual(['mastered', 0]);
  await page.evaluate(() => window.LLFlashcards.ProgressTracker.mergeRemoteProgressRows({
    22: {
      total_coverage: 5, correct_clean: 3, current_correct_streak: 0, incorrect: 1, lapse_count: 1,
      stage: 4, mastery_unlocked: false, updated_at: '2026-12-05T15:00:00Z'
    }
  }));
  expect(await word(22)).toEqual(['mastered', 4]);
  await record(false);
  expect(await word()).toEqual(['mastered', 4]);
  await record(true, true);
  expect(await word()).toEqual(['mastered', 4]);

  await page.reload();
  await startTracker();
  expect(await word()).toEqual(['mastered', 4]);
  await record(true);
  expect(await word()).toEqual(['mastered', 0]);
});

test('progress tracker selectively retries UUID failures and fails closed for older responses', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(() => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'progress-test-nonce',
      isUserLoggedIn: true,
      progressStorageScope: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__progressPosts = [];
    window.__progressResponses = [];
    window.__resolveProgressPost = (response) => {
      const respond = window.__progressResponses.shift();
      if (!respond) {
        throw new Error('No pending progress request.');
      }
      respond(response);
    };
    window.jQuery = {
      post(_url, payload) {
        const callbacks = {
          done: null,
          fail: null,
          always: null
        };
        const request = {
          done(callback) {
            callbacks.done = callback;
            return request;
          },
          fail(callback) {
            callbacks.fail = callback;
            return request;
          },
          always(callback) {
            callbacks.always = callback;
            return request;
          }
        };
        window.__progressPosts.push(JSON.parse(payload.events));
        window.__progressResponses.push((response) => {
          if (callbacks.done) {
            callbacks.done(response);
          }
          if (callbacks.always) {
            callbacks.always();
          }
        });
        return request;
      }
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(async () => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.clearQueue();

    const processedId = tracker.trackCategoryStudy({ categoryId: 11, units: 1 });
    const duplicateId = tracker.trackCategoryStudy({ categoryId: 12, units: 1 });
    const failedId = tracker.trackCategoryStudy({ categoryId: 13, units: 1 });
    const journalBeforeFirstFlush = window.sessionStorage.getItem(
      'lltools_wp_progress_journal_v1::user:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa::wordset:77'
    );
    const firstFlush = tracker.flush();

    // This event is queued after the first batch has already been removed.
    const newerId = tracker.trackCategoryStudy({ categoryId: 14, units: 1 });
    window.__resolveProgressPost({
      success: true,
      data: {
        stats: {
          received: 3,
          processed: 1,
          duplicates: 1,
          invalid: 0,
          failed: 1,
          failed_event_uuids: [failedId]
        }
      }
    });
    const firstResult = await firstFlush;
    const partialJournal = JSON.parse(window.sessionStorage.getItem(
      'lltools_wp_progress_journal_v1::user:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa::wordset:77'
    ));

    const secondFlush = tracker.flush();
    const secondBatch = window.__progressPosts[1].map((event) => event.event_uuid);
    window.__resolveProgressPost({
      success: true,
      data: {
        stats: {
          received: 2,
          processed: 2,
          duplicates: 0,
          invalid: 0,
          failed: 0,
          failed_event_uuids: []
        }
      }
    });
    await secondFlush;

    const fallbackProcessedId = tracker.trackCategoryStudy({ categoryId: 21, units: 1 });
    const fallbackFailedId = tracker.trackCategoryStudy({ categoryId: 22, units: 1 });
    const fallbackFirstFlush = tracker.flush();
    const fallbackNewerId = tracker.trackCategoryStudy({ categoryId: 23, units: 1 });
    window.__resolveProgressPost({
      success: true,
      data: {
        stats: {
          received: 2,
          processed: 1,
          duplicates: 0,
          invalid: 0,
          failed: 1
        }
      }
    });
    const fallbackFirstResult = await fallbackFirstFlush;

    const fallbackRetryFlush = tracker.flush();
    const fallbackRetryBatch = window.__progressPosts[3].map((event) => event.event_uuid);
    window.__resolveProgressPost({
      success: true,
      data: { stats: { received: 3, processed: 1, failed: 2, failed_event_uuids: [fallbackFailedId] } }
    });
    const incompleteList = await fallbackRetryFlush;
    const finalFlush = tracker.flush();
    window.__resolveProgressPost({
      success: true,
      data: {
        stats: {
          received: 3,
          processed: 1,
          duplicates: 2,
          invalid: 0,
          failed: 0,
          failed_event_uuids: []
        }
      }
    });
    await finalFlush;

    const finalJournal = window.sessionStorage.getItem(
      'lltools_wp_progress_journal_v1::user:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa::wordset:77'
    );

    return {
      processedId,
      duplicateId,
      failedId,
      newerId,
      journalBeforeFirstFlush,
      firstResult,
      partialJournalIds: partialJournal.events.map(event => event.event_uuid),
      secondBatch,
      fallbackProcessedId,
      fallbackFailedId,
      fallbackNewerId,
      fallbackFirstResult,
      fallbackRetryBatch,
      incompleteList,
      finalJournal,
      finalQueueSize: tracker.getQueueSize()
    };
  });

  expect(result.firstResult.partial_failure).toBe(true);
  expect(result.firstResult.failed_event_uuids).toEqual([result.failedId]);
  expect(result.journalBeforeFirstFlush).not.toContain('progress-test-nonce');
  expect(result.journalBeforeFirstFlush).not.toContain('/wp-admin/admin-ajax.php');
  expect(result.partialJournalIds).toEqual([result.failedId, result.newerId]);
  expect(result.secondBatch).toEqual([result.failedId, result.newerId]);
  expect(result.secondBatch).not.toContain(result.processedId);
  expect(result.secondBatch).not.toContain(result.duplicateId);
  expect(result.fallbackFirstResult.partial_failure).toBe(true);
  expect(result.fallbackFirstResult.failed_event_uuids).toEqual([
    result.fallbackProcessedId,
    result.fallbackFailedId
  ]);
  expect(result.fallbackRetryBatch).toEqual([
    result.fallbackProcessedId,
    result.fallbackFailedId,
    result.fallbackNewerId
  ]);
  expect(result.incompleteList.failed_event_uuids).toEqual(result.fallbackRetryBatch);
  expect(result.finalJournal).toBeNull();
  expect(result.finalQueueSize).toBe(0);
});

test('progress tracker times out a stalled sync and retries the same event cleanly', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(() => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'progress-test-nonce',
      isUserLoggedIn: true,
      progressStorageScope: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
      progressSyncTimeoutMs: 50,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__progressTimeoutMock = {
      aborts: 0,
      batches: [],
      requests: []
    };
    window.jQuery = {
      post(_url, payload) {
        const callbacks = {
          done: null,
          fail: null
        };
        const request = {
          done(callback) {
            callbacks.done = callback;
            return request;
          },
          fail(callback) {
            callbacks.fail = callback;
            return request;
          },
          abort() {
            window.__progressTimeoutMock.aborts += 1;
            if (callbacks.fail) {
              callbacks.fail({}, 'timeout', 'timeout');
            }
          },
          resolve(response) {
            if (callbacks.done) {
              callbacks.done(response);
            }
          }
        };
        window.__progressTimeoutMock.batches.push(JSON.parse(payload.events));
        window.__progressTimeoutMock.requests.push(request);
        return request;
      }
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(async () => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.clearQueue();
    const eventId = tracker.trackCategoryStudy({ categoryId: 31, units: 1 });
    const timedOutPromise = tracker.flush();
    const newerId = tracker.trackCategoryStudy({ categoryId: 32, units: 1 });
    const journalDuringRequest = JSON.parse(window.sessionStorage.getItem(
      'lltools_wp_progress_journal_v1::user:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa::wordset:77'
    ));
    const timedOut = await timedOutPromise;
    const journalAfterTimeout = JSON.parse(window.sessionStorage.getItem(
      'lltools_wp_progress_journal_v1::user:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa::wordset:77'
    ));

    const retryPromise = tracker.flush();
    const retryBatch = window.__progressTimeoutMock.batches[1].map(event => event.event_uuid);
    window.__progressTimeoutMock.requests[1].resolve({
      success: true,
      data: {
        stats: {
          received: 2,
          processed: 2,
          duplicates: 0,
          invalid: 0,
          failed: 0,
          failed_event_uuids: []
        }
      }
    });
    const retried = await retryPromise;

    return {
      eventId,
      newerId,
      journalDuringRequestIds: journalDuringRequest.events.map(event => event.event_uuid),
      journalAfterTimeoutIds: journalAfterTimeout.events.map(event => event.event_uuid),
      timedOut,
      retryBatch,
      retried,
      aborts: window.__progressTimeoutMock.aborts,
      finalJournal: window.sessionStorage.getItem(
        'lltools_wp_progress_journal_v1::user:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa::wordset:77'
      ),
      finalQueueSize: tracker.getQueueSize()
    };
  });

  expect(result.timedOut).toMatchObject({
    failed: true,
    timed_out: true,
    error: 'request_timeout'
  });
  expect(result.journalDuringRequestIds).toEqual([result.eventId, result.newerId]);
  expect(result.journalAfterTimeoutIds).toEqual([result.eventId, result.newerId]);
  expect(result.retryBatch).toEqual([result.eventId, result.newerId]);
  expect(result.retried.partial_failure).toBe(false);
  expect(result.aborts).toBe(1);
  expect(result.finalJournal).toBeNull();
  expect(result.finalQueueSize).toBe(0);
});

test('mode completion queued during an active request survives its failure and flushes on the preserved timer', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(() => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'progress-test-nonce',
      isUserLoggedIn: true,
      progressStorageScope: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__progressOverlapMock = { batches: [], requests: [] };
    window.jQuery = {
      post(_url, payload) {
        const callbacks = { done: null, fail: null };
        const request = {
          done(callback) {
            callbacks.done = callback;
            return request;
          },
          fail(callback) {
            callbacks.fail = callback;
            return request;
          },
          resolve(response) {
            if (callbacks.done) callbacks.done(response);
          },
          reject(error) {
            if (callbacks.fail) callbacks.fail({}, 'error', error || 'request_failed');
          }
        };
        window.__progressOverlapMock.batches.push(JSON.parse(payload.events));
        window.__progressOverlapMock.requests.push(request);
        return request;
      }
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(async () => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const waitFor = (predicate, timeoutMs = 1500) => new Promise((resolve, reject) => {
      const startedAt = Date.now();
      const check = () => {
        if (predicate()) {
          resolve();
          return;
        }
        if (Date.now() - startedAt >= timeoutMs) {
          reject(new Error('Timed out waiting for progress retry.'));
          return;
        }
        window.setTimeout(check, 10);
      };
      check();
    });

    const originalId = tracker.trackCategoryStudy({ categoryId: 35, units: 1 });
    const originalFlush = tracker.flush();
    const completionId = tracker.trackModeSessionComplete({
      mode: 'practice',
      categoryIds: [35],
      flushDelay: 60
    });
    const immediateResult = await tracker.flush();

    // Let the completion event's own timer fire while the first request is
    // still active. It should record one follow-up request, not poll the server.
    await new Promise(resolve => window.setTimeout(resolve, 350));
    const requestsBeforeFailure = window.__progressOverlapMock.batches.length;
    window.__progressOverlapMock.requests[0].reject('first_request_failed');
    const originalResult = await originalFlush;
    await waitFor(() => window.__progressOverlapMock.batches.length === 2);

    const retryIds = window.__progressOverlapMock.batches[1].map(event => event.event_uuid);
    window.__progressOverlapMock.requests[1].resolve({
      success: true,
      data: {
        stats: {
          received: 2,
          processed: 2,
          duplicates: 0,
          invalid: 0,
          failed: 0,
          failed_event_uuids: []
        }
      }
    });
    await waitFor(() => tracker.getQueueSize() === 0);

    return {
      originalId,
      completionId,
      immediateResult,
      requestsBeforeFailure,
      originalResult,
      retryIds,
      finalQueueSize: tracker.getQueueSize()
    };
  });

  expect(result.immediateResult).toEqual({ queued: 1, in_flight: true });
  expect(result.requestsBeforeFailure).toBe(1);
  expect(result.originalResult).toMatchObject({ failed: true, error: 'first_request_failed' });
  expect(result.retryIds).toEqual([result.originalId, result.completionId]);
  expect(result.finalQueueSize).toBe(0);
});

test('partial success preserves the flush timer for failed UUIDs and newer activity', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(({ scope }) => {
    window.sessionStorage.clear();
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'progress-partial-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scope,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__progressPartialMock = { batches: [], requests: [] };
    window.jQuery = {
      post(_url, payload) {
        const callbacks = { done: null, fail: null };
        const request = {
          done(callback) {
            callbacks.done = callback;
            return request;
          },
          fail(callback) {
            callbacks.fail = callback;
            return request;
          },
          resolve(response) {
            if (callbacks.done) callbacks.done(response);
          }
        };
        window.__progressPartialMock.batches.push(JSON.parse(payload.events));
        window.__progressPartialMock.requests.push(request);
        return request;
      }
    };
  }, { scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(async () => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const waitFor = (predicate, timeoutMs = 1500) => new Promise((resolve, reject) => {
      const startedAt = Date.now();
      const check = () => {
        if (predicate()) {
          resolve();
          return;
        }
        if (Date.now() - startedAt >= timeoutMs) {
          reject(new Error('Timed out waiting for the partial progress retry.'));
          return;
        }
        window.setTimeout(check, 10);
      };
      check();
    });

    tracker.clearQueue();
    const failedId = tracker.trackCategoryStudy({ categoryId: 71, units: 1 });
    const firstFlush = tracker.flush();
    const newerId = tracker.trackCategoryStudy({ categoryId: 72, units: 1, flushDelay: 120 });

    window.__progressPartialMock.requests[0].resolve({
      success: true,
      data: {
        stats: {
          received: 1,
          processed: 0,
          duplicates: 0,
          invalid: 0,
          failed: 1,
          failed_event_uuids: [failedId]
        }
      }
    });
    const firstResult = await firstFlush;
    await waitFor(() => window.__progressPartialMock.batches.length === 2);

    const retryIds = window.__progressPartialMock.batches[1].map(event => event.event_uuid);
    window.__progressPartialMock.requests[1].resolve({
      success: true,
      data: {
        stats: {
          received: 2,
          processed: 2,
          duplicates: 0,
          invalid: 0,
          failed: 0,
          failed_event_uuids: []
        }
      }
    });
    await waitFor(() => tracker.getQueueSize() === 0);

    return {
      failedId,
      newerId,
      firstResult,
      retryIds,
      finalQueueSize: tracker.getQueueSize()
    };
  });

  expect(result.firstResult).toMatchObject({
    partial_failure: true,
    failed_event_uuids: [result.failedId]
  });
  expect(result.retryIds).toEqual([result.failedId, result.newerId]);
  expect(result.finalQueueSize).toBe(0);
});

test('non-retryable conflict keeps a human error and generic persisted failure state', async ({ page }) => {
  const progressStoreKey = 'lltools_offline_progress_v2::wordset:77';

  await openStorageBackedPage(page);
  await page.evaluate(() => {
    window.localStorage.clear();
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'offline',
      wordsetIds: [77],
      offlineSync: {
        enabled: true,
        ajaxUrl: '/wp-admin/admin-ajax.php',
        syncAction: 'll_tools_offline_app_sync'
      }
    };
    window.llToolsStudyData = {};
    window.jQuery = {
      post() {
        const request = {
          done() {
            return request;
          },
          fail(callback) {
            window.setTimeout(() => callback({
              status: 409,
              responseJSON: {
                success: false,
                data: {
                  code: 'll_tools_e2e_offline_sync_conflict',
                  message: 'Offline sync conflict from the E2E fixture. Retry is available.'
                }
              },
              getResponseHeader() {
                return null;
              }
            }, 'error', 'Conflict'), 0);
            return request;
          }
        };
        return request;
      }
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(async (key) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setOfflineSyncSession({ auth_token: 'offline-conflict-token', user: { id: 23 } });
    const eventId = tracker.trackCategoryStudy({ categoryId: 73, units: 1 });
    const failed = await tracker.flush();
    return {
      eventId,
      failed,
      state: tracker.getSyncState(),
      snapshot: JSON.parse(window.localStorage.getItem(key))
    };
  }, progressStoreKey);

  expect(result.failed).toMatchObject({
    failed: true,
    error: 'Conflict',
    retryable: false,
    retry_after_ms: 0
  });
  expect(result.state).toMatchObject({
    queued: 1,
    backing_off: false,
    last_sync_error: 'request_failed'
  });
  expect(result.snapshot.last_sync_error).toBe('request_failed');
  expect(result.snapshot.queue.map(event => event.event_uuid)).toEqual([result.eventId]);
});

test('typed progress Retry-After cooldown journals new activity and resumes one exact batch automatically', async ({ page }) => {
  const journalKey = `lltools_wp_progress_journal_v1::user:${progressScopeA}::wordset:77`;

  await openStorageBackedPage(page);
  await page.evaluate(({ scope }) => {
    window.sessionStorage.clear();
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'progress-retry-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scope,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__progressCooldownMock = { batches: [], requestTimes: [], requests: [] };
    window.jQuery = {
      post(_url, payload) {
        const callbacks = { done: null, fail: null };
        const request = {
          done(callback) {
            callbacks.done = callback;
            return request;
          },
          fail(callback) {
            callbacks.fail = callback;
            return request;
          },
          resolve(response) {
            if (callbacks.done) callbacks.done(response);
          },
          rejectRetry() {
            if (!callbacks.fail) return;
            callbacks.fail({
              status: 503,
              responseJSON: {
                success: false,
                data: {
                  code: 'progress_transactional_engine_unavailable',
                  retryable: true,
                  retry_after: 0.08
                }
              },
              getResponseHeader(name) {
                return String(name).toLowerCase() === 'retry-after' ? '0.18' : null;
              }
            }, 'error', 'Service Unavailable');
          }
        };
        window.__progressCooldownMock.batches.push(JSON.parse(payload.events));
        window.__progressCooldownMock.requestTimes.push(Date.now());
        window.__progressCooldownMock.requests.push(request);
        if (window.__progressCooldownMock.batches.length === 2) {
          window.clearInterval(window.__progressRetryActivityInterval);
          window.__progressRetryActivityInterval = null;
          window.__progressCooldownMock.generatedIdsAtRetry = Array.isArray(window.__progressRetryGeneratedIds)
            ? window.__progressRetryGeneratedIds.slice()
            : [];
        }
        return request;
      }
    };
  }, { scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(async (key) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const waitFor = (predicate, timeoutMs = 2000) => new Promise((resolve, reject) => {
      const startedAt = Date.now();
      const check = () => {
        if (predicate()) {
          resolve();
          return;
        }
        if (Date.now() - startedAt >= timeoutMs) {
          reject(new Error('Timed out waiting for the progress cooldown to resume.'));
          return;
        }
        window.setTimeout(check, 10);
      };
      check();
    });

    tracker.clearQueue();
    const firstId = tracker.trackCategoryStudy({ categoryId: 81, units: 1 });
    const firstFlush = tracker.flush();
    window.__progressCooldownMock.requests[0].rejectRetry();
    const firstResult = await firstFlush;
    const cooldownState = tracker.getSyncState();
    const deferredFlush = await tracker.flush();

    window.__progressRetryGeneratedIds = [firstId];
    let nextCategoryId = 82;
    window.__progressRetryActivityInterval = window.setInterval(() => {
      const eventId = tracker.trackCategoryStudy({ categoryId: nextCategoryId, units: 1 });
      nextCategoryId += 1;
      if (eventId) window.__progressRetryGeneratedIds.push(eventId);
    }, 40);
    await new Promise(resolve => window.setTimeout(resolve, 60));
    const postsDuringCooldown = window.__progressCooldownMock.batches.length;
    const journalDuringCooldown = JSON.parse(window.sessionStorage.getItem(key));

    await waitFor(() => window.__progressCooldownMock.batches.length === 2);
    const retryBatchIds = window.__progressCooldownMock.batches[1].map(event => event.event_uuid);
    const generatedIdsAtRetry = window.__progressCooldownMock.generatedIdsAtRetry.slice();
    const journalDuringRetry = JSON.parse(window.sessionStorage.getItem(key));
    const retryDelayMs = window.__progressCooldownMock.requestTimes[1]
      - window.__progressCooldownMock.requestTimes[0];

    window.__progressCooldownMock.requests[1].resolve({
      success: true,
      data: {
        stats: {
          received: generatedIdsAtRetry.length,
          processed: generatedIdsAtRetry.length,
          duplicates: 0,
          invalid: 0,
          failed: 0,
          failed_event_uuids: []
        }
      }
    });
    await waitFor(() => tracker.getQueueSize() === 0 && window.sessionStorage.getItem(key) === null);

    return {
      firstId,
      firstResult,
      cooldownState,
      postsDuringCooldown,
      deferredFlush,
      generatedIdsAtRetry,
      journalDuringCooldownIds: journalDuringCooldown.events.map(event => event.event_uuid),
      retryBatchIds,
      journalDuringRetryIds: journalDuringRetry.events.map(event => event.event_uuid),
      retryDelayMs,
      finalState: tracker.getSyncState(),
      finalJournal: window.sessionStorage.getItem(key),
      finalQueueSize: tracker.getQueueSize()
    };
  }, journalKey);

  const expectedIds = result.generatedIdsAtRetry;
  expect(result.firstResult).toMatchObject({
    failed: true,
    error: 'progress_transactional_engine_unavailable',
    retryable: true
  });
  expect(result.firstResult.retry_after_ms).toBeGreaterThanOrEqual(150);
  expect(result.cooldownState).toMatchObject({
    backing_off: true,
    retry_error: 'progress_transactional_engine_unavailable'
  });
  expect(result.postsDuringCooldown).toBe(1);
  expect(result.deferredFlush).toMatchObject({
    queued: 1,
    deferred: true,
    retryable: true,
    error: 'progress_transactional_engine_unavailable'
  });
  expect(result.journalDuringCooldownIds).toEqual(
    expectedIds.slice(0, result.journalDuringCooldownIds.length)
  );
  expect(result.retryBatchIds).toEqual(expectedIds);
  expect(result.journalDuringRetryIds).toEqual(expectedIds);
  expect(result.retryDelayMs).toBeGreaterThanOrEqual(150);
  expect(result.finalState.backing_off).toBe(false);
  expect(result.finalState.retry_after_ms).toBe(0);
  expect(result.finalJournal).toBeNull();
  expect(result.finalQueueSize).toBe(0);
});

test('switching wordsets or users preserves each pending progress batch and its retry deadline', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(scope => {
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp', userStudyNonce: 'test-nonce', isUserLoggedIn: true,
      ajaxurl: '/admin-ajax', progressStorageScope: scope, wordsetIds: [77]
    };
    sessionStorage.setItem('lltools_wp_progress_journal_v1::user:' + scope + '::wordset:77', JSON.stringify({
      version: 1,
      events: [{event_uuid: 'retry-event', event_type: 'category_study', wordset_id: 77, category_id: 91}],
      sync_retry_not_before_ms: Date.now() + 60000,
      sync_retry_failure_code: 'rate_limited'
    }));
  }, progressScopeA);
  await page.addScriptTag({ content: progressTrackerSource });
  const states = await page.evaluate(({a, b}) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setContext({wordsetId: 78});
    const otherWordset = tracker.getSyncState();
    tracker.setContext({wordsetId: 77});
    const originalWordset = tracker.getSyncState();
    tracker.setAuthContext({progressStorageScope: b});
    const otherUser = tracker.getSyncState();
    tracker.setAuthContext({progressStorageScope: a});
    return {otherWordset, originalWordset, otherUser, originalUser: tracker.getSyncState()};
  }, {a: progressScopeA, b: progressScopeB});
  for (const state of [states.otherWordset, states.otherUser]) {
    expect(state).toMatchObject({queued: 0, backing_off: false});
  }
  for (const state of [states.originalWordset, states.originalUser]) {
    expect(state).toMatchObject({queued: 1, backing_off: true, retry_error: 'rate_limited'});
  }
});

test('authenticated Retry-After cooldown survives reload before restoring the exact journal batch', async ({ page }) => {
  const journalKey = `lltools_wp_progress_journal_v1::user:${progressScopeA}::wordset:77`;

  await openStorageBackedPage(page);
  await page.evaluate(({ scope }) => {
    window.sessionStorage.clear();
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'progress-reload-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scope,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__progressReloadRequests = [];
    window.jQuery = {
      post() {
        const callbacks = { done: null, fail: null };
        const request = {
          done(callback) {
            callbacks.done = callback;
            return request;
          },
          fail(callback) {
            callbacks.fail = callback;
            return request;
          },
          rejectRetry() {
            if (!callbacks.fail) return;
            callbacks.fail({
              status: 503,
              responseJSON: {
                success: false,
                data: {
                  code: 'progress_schema_unavailable',
                  retryable: true,
                  retry_after: 1.2
                }
              },
              getResponseHeader(name) {
                return String(name).toLowerCase() === 'retry-after' ? '1.2' : null;
              }
            }, 'error', 'Service Unavailable');
          }
        };
        window.__progressReloadRequests.push(request);
        return request;
      }
    };
  }, { scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });

  const seeded = await page.evaluate(async (key) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.clearQueue();
    const eventId = tracker.trackCategoryStudy({ categoryId: 91, units: 1 });
    const flushPromise = tracker.flush();
    window.__progressReloadRequests[0].rejectRetry();
    const failed = await flushPromise;
    return {
      eventId,
      failed,
      snapshot: JSON.parse(window.sessionStorage.getItem(key))
    };
  }, journalKey);

  expect(seeded.failed).toMatchObject({
    failed: true,
    error: 'progress_schema_unavailable',
    retryable: true
  });
  expect(seeded.failed.retry_after_ms).toBeGreaterThanOrEqual(1100);
  expect(seeded.snapshot.events.map(event => event.event_uuid)).toEqual([seeded.eventId]);
  expect(seeded.snapshot.sync_retry_not_before_ms).toBeGreaterThan(Date.now());
  expect(seeded.snapshot.sync_retry_failure_code).toBe('progress_schema_unavailable');

  await page.reload();
  await page.evaluate(({ scope }) => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'progress-reload-fresh-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scope,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__progressReloadMock = { batches: [], requestTimes: [], scriptStartedAt: Date.now() };
    window.jQuery = {
      post(_url, payload) {
        const batch = JSON.parse(payload.events);
        window.__progressReloadMock.batches.push(batch);
        window.__progressReloadMock.requestTimes.push(Date.now());
        const request = {
          done(callback) {
            window.setTimeout(() => callback({
              success: true,
              data: {
                stats: {
                  received: batch.length,
                  processed: batch.length,
                  duplicates: 0,
                  invalid: 0,
                  failed: 0,
                  failed_event_uuids: []
                }
              }
            }), 0);
            return request;
          },
          fail() {
            return request;
          }
        };
        return request;
      }
    };
  }, { scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });

  await page.waitForTimeout(150);
  expect(await page.evaluate(() => window.__progressReloadMock.batches.length)).toBe(0);
  await page.waitForFunction((key) => (
    window.__progressReloadMock.batches.length === 1
    && window.sessionStorage.getItem(key) === null
  ), journalKey, { timeout: 3000 });

  const restored = await page.evaluate(() => ({
    sentIds: window.__progressReloadMock.batches[0].map(event => event.event_uuid),
    requestDelayMs: window.__progressReloadMock.requestTimes[0] - window.__progressReloadMock.scriptStartedAt,
    state: window.LLFlashcards.ProgressTracker.getSyncState()
  }));
  expect(restored.sentIds).toEqual([seeded.eventId]);
  expect(restored.requestDelayMs).toBeGreaterThanOrEqual(500);
  expect(restored.state.backing_off).toBe(false);
  expect(restored.state.queued).toBe(0);
});

test('offline Retry-After cooldown survives reload in the scoped local progress store', async ({ page }) => {
  const progressStoreKey = 'lltools_offline_progress_v2::wordset:77';
  const offlineConfig = {
    runtimeMode: 'offline',
    wordsetIds: [77],
    offlineSync: {
      enabled: true,
      ajaxUrl: '/wp-admin/admin-ajax.php',
      syncAction: 'll_tools_offline_app_sync'
    }
  };

  await openStorageBackedPage(page);
  await page.evaluate((config) => {
    window.localStorage.clear();
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = config;
    window.llToolsStudyData = {};
    window.__offlineReloadRequests = [];
    window.jQuery = {
      post() {
        const callbacks = { done: null, fail: null };
        const request = {
          done(callback) {
            callbacks.done = callback;
            return request;
          },
          fail(callback) {
            callbacks.fail = callback;
            return request;
          },
          rejectRetry() {
            if (!callbacks.fail) return;
            callbacks.fail({
              status: 503,
              responseJSON: {
                success: false,
                data: {
                  code: 'progress_transactional_engine_unavailable',
                  retryable: true,
                  retry_after: 1.1
                }
              },
              getResponseHeader(name) {
                return String(name).toLowerCase() === 'retry-after' ? '1.1' : null;
              }
            }, 'error', 'Service Unavailable');
          }
        };
        window.__offlineReloadRequests.push(request);
        return request;
      }
    };
  }, offlineConfig);
  await page.addScriptTag({ content: progressTrackerSource });

  const seeded = await page.evaluate(async (key) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setOfflineSyncSession({ auth_token: 'offline-reload-token', user: { id: 17 } });
    const eventId = tracker.trackCategoryStudy({ categoryId: 101, units: 1 });
    const flushPromise = tracker.flush();
    window.__offlineReloadRequests[0].rejectRetry();
    const failed = await flushPromise;
    return {
      eventId,
      failed,
      snapshot: JSON.parse(window.localStorage.getItem(key))
    };
  }, progressStoreKey);

  expect(seeded.failed).toMatchObject({
    failed: true,
    error: 'progress_transactional_engine_unavailable',
    retryable: true
  });
  expect(seeded.snapshot.queue.map(event => event.event_uuid)).toEqual([seeded.eventId]);
  expect(seeded.snapshot.sync_retry_not_before_ms).toBeGreaterThan(Date.now());
  expect(seeded.snapshot.sync_retry_failure_code).toBe('progress_transactional_engine_unavailable');

  await page.reload();
  await page.evaluate((config) => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = config;
    window.llToolsStudyData = {};
    window.__offlineReloadMock = { batches: [], requestTimes: [], scriptStartedAt: Date.now() };
    window.jQuery = {
      post(_url, payload) {
        const batch = JSON.parse(payload.events);
        window.__offlineReloadMock.batches.push(batch);
        window.__offlineReloadMock.requestTimes.push(Date.now());
        const request = {
          done(callback) {
            window.setTimeout(() => callback({
              success: true,
              data: {
                state: {},
                progress_words: {},
                stats: {
                  received: batch.length,
                  processed: batch.length,
                  duplicates: 0,
                  invalid: 0,
                  failed: 0,
                  failed_event_uuids: []
                }
              }
            }), 0);
            return request;
          },
          fail() {
            return request;
          }
        };
        return request;
      }
    };
  }, offlineConfig);
  await page.addScriptTag({ content: progressTrackerSource });

  await page.waitForTimeout(150);
  expect(await page.evaluate(() => window.__offlineReloadMock.batches.length)).toBe(0);
  await page.waitForFunction((key) => {
    const snapshot = JSON.parse(window.localStorage.getItem(key));
    return window.__offlineReloadMock.batches.length === 1
      && snapshot
      && Array.isArray(snapshot.queue)
      && snapshot.queue.length === 0;
  }, progressStoreKey, { timeout: 3000 });

  const restored = await page.evaluate((key) => ({
    sentIds: window.__offlineReloadMock.batches[0].map(event => event.event_uuid),
    requestDelayMs: window.__offlineReloadMock.requestTimes[0] - window.__offlineReloadMock.scriptStartedAt,
    state: window.LLFlashcards.ProgressTracker.getSyncState(),
    snapshot: JSON.parse(window.localStorage.getItem(key))
  }), progressStoreKey);
  expect(restored.sentIds).toEqual([seeded.eventId]);
  expect(restored.requestDelayMs).toBeGreaterThanOrEqual(400);
  expect(restored.state.backing_off).toBe(false);
  expect(restored.state.queued).toBe(0);
  expect(restored.snapshot.sync_retry_not_before_ms).toBe(0);
  expect(restored.snapshot.sync_retry_failure_code).toBe('');
});

test('authenticated progress journal automatically flushes exact restored UUIDs and clears them after acknowledgement', async ({ page }) => {
  const journalKey = `lltools_wp_progress_journal_v1::user:${progressScopeA}::wordset:77`;
  const nonce = 'journal-secret-nonce';

  await openStorageBackedPage(page);
  await page.evaluate(({ scope }) => {
    window.sessionStorage.clear();
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'journal-secret-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scope,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
  }, { scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });

  const seeded = await page.evaluate((key) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const firstId = tracker.trackCategoryStudy({ categoryId: 41, units: 1 });
    const secondId = tracker.trackListeningActivity({ categoryName: 'Animals', wordsetId: 77 });
    return {
      firstId,
      secondId,
      raw: window.sessionStorage.getItem(key)
    };
  }, journalKey);

  expect(seeded.raw).not.toContain(nonce);
  expect(seeded.raw).not.toContain('/wp-admin/admin-ajax.php');
  expect(JSON.parse(seeded.raw).events.map(event => event.event_uuid)).toEqual([
    seeded.firstId,
    seeded.secondId
  ]);
  expect(JSON.parse(seeded.raw).events[1]).toMatchObject({
    event_type: 'listening_activity', mode: 'listening', wordset_id: 77, category_name: 'Animals'
  });
  await page.evaluate((key) => {
    const snapshot = JSON.parse(window.sessionStorage.getItem(key));
    snapshot.events.splice(1, 0, snapshot.events[0]);
    window.sessionStorage.setItem(key, JSON.stringify(snapshot));
  }, journalKey);

  await page.reload();
  await page.evaluate(({ scope }) => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'fresh-request-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scope,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    window.__restoredProgressBatches = [];
    window.jQuery = {
      post(_url, payload) {
        const batch = JSON.parse(payload.events);
        window.__restoredProgressBatches.push(batch);
        const request = {
          done(callback) {
            window.setTimeout(() => callback({
              success: true,
              data: {
                stats: {
                  received: batch.length,
                  processed: batch.length,
                  duplicates: 0,
                  invalid: 0,
                  failed: 0,
                  failed_event_uuids: []
                }
              }
            }), 0);
            return request;
          },
          fail() {
            return request;
          }
        };
        return request;
      }
    };
  }, { scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });

  await page.waitForFunction((key) => (
    Array.isArray(window.__restoredProgressBatches)
    && window.__restoredProgressBatches.length === 1
    && window.sessionStorage.getItem(key) === null
  ), journalKey);

  const restored = await page.evaluate((key) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    return {
      sentIds: window.__restoredProgressBatches[0].map(event => event.event_uuid),
      journalAfterAck: window.sessionStorage.getItem(key),
      finalQueueSize: tracker.getQueueSize()
    };
  }, journalKey);

  expect(restored.sentIds).toEqual([seeded.firstId, seeded.secondId]);
  expect(restored.journalAfterAck).toBeNull();
  expect(restored.finalQueueSize).toBe(0);
});

test('offline snapshots update linked prompt cards in one pass and retain newer local mastery', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(() => {
    window.llToolsFlashcardsData = { runtimeMode: 'offline', wordsetIds: [77], offlineCategoryData: {} };
  });
  await page.addScriptTag({ content: progressTrackerSource });
  const result = await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const flash = window.llToolsFlashcardsData;
    const rows = {};
    let idReads = 0;
    const words = Array.from({ length: 100 }, (_, index) => {
      const id = index + 1;
      rows[id] = { stage: 5, correct_clean: 3, mastery_unlocked: true, updated_at: '2024-01-01 12:00:00' };
      return { get id() { idReads++; return id; } };
    });
    const linked = { id: 201, is_prompt_card: true, prompt_card_id: 201, progress_word_id: 1 };
    const unlinked = { id: 202, is_prompt_card: true, prompt_card_id: 202, progress_word_id: 0 };
    flash.offlineCategoryData.Words = words;
    flash.offlineCategoryData.Prompts = [linked, unlinked];
    flash.firstCategoryData = words;
    window.wordsByCategory = flash.offlineCategoryData;
    const changed = tracker.mergeRemoteProgressRows(rows);
    const readsForSnapshot = idReads;
    const initiallyLinked = linked.progress_stage;
    const wordIds = tracker.collectOfflineWordIds();
    tracker.trackWordOutcome({ word: linked, isCorrect: false, categoryId: 51 });
    tracker.mergeRemoteProgressRows({ 1: rows[1] });
    const store = JSON.parse(localStorage.getItem('lltools_offline_progress_v2::wordset:77'));
    return {
      changed, readsForSnapshot, initiallyLinked, wordIds,
      updatedWord: store.words['1'], linkedStage: linked.progress_stage,
      promptErrors: linked.prompt_card_progress.incorrect, unlinkedStage: unlinked.progress_stage
    };
  });
  expect(result.changed).toBe(100);
  expect(result.readsForSnapshot).toBeLessThanOrEqual(200);
  expect(result.wordIds).toEqual(Array.from({ length: 100 }, (_, index) => index + 1));
  expect(result.initiallyLinked).toBe(5);
  expect(result.linkedStage).toBe(4);
  expect(result.promptErrors).toBe(1);
  expect(result.unlinkedStage).toBeUndefined();
  expect(result.updatedWord).toMatchObject({ stage: 4, mastery_unlocked: true, incorrect: 1 });
});

test('authenticated progress journals isolate user scope and wordset across same-tab auth transitions', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(({ scope }) => {
    window.sessionStorage.clear();
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'scope-a-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scope,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
  }, { scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(({ scopeA, scopeB }) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const scopeAEventId = tracker.trackCategoryStudy({ categoryId: 51, units: 1 });

    tracker.setAuthContext({
      nonce: '',
      isUserLoggedIn: false,
      progressStorageScope: ''
    });
    const afterLogout = tracker.getQueueSize();

    tracker.setAuthContext({
      nonce: 'scope-b-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scopeB
    });
    const afterScopeBLogin = tracker.getQueueSize();
    const scopeBEventId = tracker.trackCategoryStudy({ categoryId: 52, units: 1 });

    tracker.setContext({ wordsetId: 78 });
    const afterWordsetChange = tracker.getQueueSize();
    const wordset78EventId = tracker.trackCategoryStudy({ categoryId: 53, units: 1 });

    tracker.setContext({ wordsetId: 77 });
    const restoredScopeBIds = tracker.getQueueSize();

    tracker.setAuthContext({
      nonce: '',
      isUserLoggedIn: false,
      progressStorageScope: ''
    });
    tracker.setAuthContext({
      nonce: 'scope-a-fresh-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scopeA
    });

    const keyA77 = `lltools_wp_progress_journal_v1::user:${scopeA}::wordset:77`;
    const keyB77 = `lltools_wp_progress_journal_v1::user:${scopeB}::wordset:77`;
    const keyB78 = `lltools_wp_progress_journal_v1::user:${scopeB}::wordset:78`;
    return {
      scopeAEventId,
      scopeBEventId,
      wordset78EventId,
      afterLogout,
      afterScopeBLogin,
      afterWordsetChange,
      restoredScopeBIds,
      restoredScopeAQueueSize: tracker.getQueueSize(),
      journalA77Ids: JSON.parse(window.sessionStorage.getItem(keyA77)).events.map(event => event.event_uuid),
      journalB77Ids: JSON.parse(window.sessionStorage.getItem(keyB77)).events.map(event => event.event_uuid),
      journalB78Ids: JSON.parse(window.sessionStorage.getItem(keyB78)).events.map(event => event.event_uuid)
    };
  }, { scopeA: progressScopeA, scopeB: progressScopeB });

  expect(result.afterLogout).toBe(0);
  expect(result.afterScopeBLogin).toBe(0);
  expect(result.afterWordsetChange).toBe(0);
  expect(result.restoredScopeBIds).toBe(1);
  expect(result.restoredScopeAQueueSize).toBe(1);
  expect(result.journalA77Ids).toEqual([result.scopeAEventId]);
  expect(result.journalB77Ids).toEqual([result.scopeBEventId]);
  expect(result.journalB78Ids).toEqual([result.wordset78EventId]);
});

test('progress storage failures degrade safely and missing sync credentials retain authenticated events in memory', async ({ page }) => {
  await openStorageBackedPage(page);
  await page.evaluate(({ scope }) => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp',
      ajaxurl: '/wp-admin/admin-ajax.php',
      userStudyNonce: 'storage-failure-nonce',
      isUserLoggedIn: true,
      progressStorageScope: scope,
      wordsetIds: [77]
    };
    window.llToolsStudyData = {};
    const throwStorageError = () => {
      throw new Error('Storage disabled');
    };
    window.Storage.prototype.getItem = throwStorageError;
    window.Storage.prototype.setItem = throwStorageError;
    window.Storage.prototype.removeItem = throwStorageError;
    window.__storageFailurePosts = 0;
    window.jQuery = {
      post() {
        window.__storageFailurePosts += 1;
        const request = {
          done() {
            return request;
          },
          fail(callback) {
            window.setTimeout(() => callback({}, 'error', 'transport_failed'), 0);
            return request;
          }
        };
        return request;
      }
    };
  }, { scope: progressScopeA });
  await page.addScriptTag({ content: progressTrackerSource });

  const result = await page.evaluate(async () => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const eventId = tracker.trackCategoryStudy({ categoryId: 61, units: 1 });
    const failed = await tracker.flush();
    const afterFailure = tracker.getQueueSize();
    window.llToolsFlashcardsData.userStudyNonce = '';
    const deferred = await tracker.flush();
    return {
      eventId,
      failed,
      afterFailure,
      deferred,
      finalQueueSize: tracker.getQueueSize(),
      posts: window.__storageFailurePosts
    };
  });

  expect(result.eventId).toBeTruthy();
  expect(result.failed).toMatchObject({ failed: true, error: 'transport_failed' });
  expect(result.afterFailure).toBe(1);
  expect(result.deferred).toEqual({ queued: 1, deferred: true });
  expect(result.finalQueueSize).toBe(1);
  expect(result.posts).toBe(1);
});

test('offline queue reports its bound, retained truncation, and storage write recovery', async ({ page }) => {
  const key = 'lltools_offline_progress_v2::wordset:89';
  const setup = async () => {
    await page.evaluate(() => {
      window.LLFlashcards = {};
      window.llToolsFlashcardsData = {
        runtimeMode: 'offline',
        wordsetIds: [89],
        offlineSync: { enabled: true, ajaxUrl: '/offline-sync', syncAction: 'll_offline_progress_sync' }
      };
      window.__offlineRequests = [];
      window.jQuery = {
        post(_url, payload) {
          return {
            done(callback) {
              window.__offlineRequests.push({ events: JSON.parse(payload.events), callback });
              return this;
            },
            fail() { return this; },
            abort() {}
          };
        }
      };
    });
    await page.addScriptTag({ content: progressTrackerSource });
  };

  await openStorageBackedPage(page);
  await page.evaluate((storageKey) => {
    const queue = Array.from({ length: 2499 }, (_, index) => ({
      event_uuid: 'pending-fixture-' + index,
      event_type: 'category_study',
      category_id: 8,
      wordset_id: 89
    }));
    window.localStorage.setItem(storageKey, JSON.stringify({ queue }));
  }, key);
  await setup();

  const cap = await page.evaluate((storageKey) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.trackCategoryStudy({ categoryId: 8 });
    const full = tracker.getSyncState();
    const latestId = tracker.trackCategoryStudy({ categoryId: 8 });
    const stored = JSON.parse(window.localStorage.getItem(storageKey));
    return {
      full,
      truncated: tracker.getSyncState(),
      oldestStored: stored.queue[0].event_uuid,
      newestStored: stored.queue.at(-1).event_uuid,
      latestId
    };
  }, key);
  expect(cap.full).toMatchObject({ pending: 2500, queue_at_capacity: true, queue_was_truncated: false });
  expect(cap.truncated).toMatchObject({ pending: 2500, queue_at_capacity: true, queue_was_truncated: true });
  expect(cap.oldestStored).toBe('pending-fixture-1');
  expect(cap.newestStored).toBe(cap.latestId);

  await page.reload();
  await setup();
  const recovered = await page.evaluate(async (storageKey) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const restored = tracker.getSyncState();
    tracker.setOfflineSyncSession({ auth_token: 'fixture-token' });
    const pendingSync = tracker.syncFromServer();
    const whileSyncing = tracker.getSyncState();
    const request = window.__offlineRequests[0];
    request.callback({ success: true, data: {} });
    await pendingSync;
    tracker.clearOfflineSyncSession();
    const belowLimit = tracker.getSyncState();

    const originalSetItem = Storage.prototype.setItem;
    Storage.prototype.setItem = function (itemKey, value) {
      if (itemKey === storageKey) throw new DOMException('Quota exceeded', 'QuotaExceededError');
      return originalSetItem.call(this, itemKey, value);
    };
    tracker.trackCategoryStudy({ categoryId: 8 });
    const writeFailed = tracker.getSyncState();
    Storage.prototype.setItem = originalSetItem;
    tracker.trackCategoryStudy({ categoryId: 8 });

    return { restored, whileSyncing, belowLimit, writeFailed, writeRecovered: tracker.getSyncState() };
  }, key);
  expect(recovered.restored).toMatchObject({ queue_at_capacity: true, queue_was_truncated: true });
  expect(recovered.whileSyncing).toMatchObject({ queue_at_capacity: true, queued: 2300, pending: 2500 });
  expect(recovered.belowLimit).toMatchObject({ queue_at_capacity: false, queue_was_truncated: true });
  expect(recovered.writeFailed.local_storage_failed).toBe(true);
  expect(recovered.writeRecovered).toMatchObject({ local_storage_failed: false, queue_was_truncated: true });
});

test('offline local progress storage includes the active batch and newer queue for reload recovery', async ({ page }) => {
  const offlineProgressKey = 'lltools_offline_progress_v2::wordset:88';
  const offlineToken = 'offline-auth-secret';

  await openStorageBackedPage(page);
  await page.evaluate(() => {
    window.localStorage.clear();
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'offline',
      wordsetIds: [88],
      offlineSync: {
        enabled: true,
        ajaxUrl: '/offline-sync',
        syncAction: 'll_offline_progress_sync'
      }
    };
    window.llToolsStudyData = {};
    window.jQuery = {
      post(_url, payload) {
        window.__offlineFirstBatch = JSON.parse(payload.events);
        return {
          done() { return this; },
          fail() { return this; },
          abort() {}
        };
      }
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const seeded = await page.evaluate(({ key, token }) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setOfflineSyncSession({ auth_token: token });
    const inFlightId = tracker.trackCategoryStudy({ categoryId: 71, units: 1 });
    tracker.flush();
    const newerId = tracker.trackCategoryStudy({ categoryId: 72, units: 1 });
    const raw = window.localStorage.getItem(key);
    return {
      inFlightId,
      newerId,
      raw,
      storedIds: JSON.parse(raw).queue.map(event => event.event_uuid)
    };
  }, { key: offlineProgressKey, token: offlineToken });

  expect(seeded.storedIds).toEqual([seeded.inFlightId, seeded.newerId]);
  expect(seeded.raw).not.toContain(offlineToken);

  await page.reload();
  await page.evaluate(() => {
    window.LLFlashcards = {};
    window.llToolsFlashcardsData = {
      runtimeMode: 'offline',
      wordsetIds: [88],
      offlineSync: {
        enabled: true,
        ajaxUrl: '/offline-sync',
        syncAction: 'll_offline_progress_sync'
      }
    };
    window.llToolsStudyData = {};
    window.__offlineRestoredBatches = [];
    window.jQuery = {
      post(_url, payload) {
        const batch = JSON.parse(payload.events);
        window.__offlineRestoredBatches.push(batch);
        const request = {
          done(callback) {
            window.setTimeout(() => callback({
              success: true,
              data: {
                stats: {
                  received: batch.length,
                  processed: batch.length,
                  duplicates: 0,
                  invalid: 0,
                  failed: 0,
                  failed_event_uuids: []
                }
              }
            }), 0);
            return request;
          },
          fail() {
            return request;
          }
        };
        return request;
      }
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const restored = await page.evaluate(async (key) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const restoredQueueSize = tracker.getQueueSize();
    await tracker.flush();
    return {
      restoredQueueSize,
      sentIds: window.__offlineRestoredBatches[0].map(event => event.event_uuid),
      storedIdsAfterAck: JSON.parse(window.localStorage.getItem(key)).queue.map(event => event.event_uuid),
      finalQueueSize: tracker.getQueueSize()
    };
  }, offlineProgressKey);

  expect(restored.restoredQueueSize).toBe(2);
  expect(restored.sentIds).toEqual([seeded.inFlightId, seeded.newerId]);
  expect(restored.storedIdsAfterAck).toEqual([]);
  expect(restored.finalQueueSize).toBe(0);
});
