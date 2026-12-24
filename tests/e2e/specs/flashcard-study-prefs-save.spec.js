const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const starSaveSource = fs.readFileSync(path.resolve(__dirname, '../../../js/star-save.js'), 'utf8');
const utilSource = fs.readFileSync(path.resolve(__dirname, '../../../js/flashcard-widget/util.js'), 'utf8');
const mainSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/main.js'),
  'utf8'
);

test('offline preferences preserve edits and prior metadata across a temporary storage failure', async ({ page }) => {
  const url = 'https://ll-offline-prefs.test/';
  await page.route(url, route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><body></body>' }));
  await page.goto(url);
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(() => {
    const key = 'lltools_offline_study_prefs_v1::wordset:77';
    const saved = { starred_word_ids: [3, 6], fast_transitions: true, last_synced_at: '2026-01-01', sync_pending: false };
    localStorage.setItem(key, JSON.stringify(saved));
    const read = Storage.prototype.getItem;
    window.readPrefsBytes = () => read.call(localStorage, key);
    window.denyPrefsRead = true;
    Storage.prototype.getItem = function (name) {
      if (name === key && window.denyPrefsRead) throw Error('Storage unavailable');
      return read.call(this, name);
    };
    window.llToolsFlashcardsData = { runtimeMode: 'offline', wordsetIds: [77], userStudyState: { wordset_id: 77 } };
    window.LLFlashcards = { State: { STATES: {}, categoryNames: [] }, Util: {}, Modes: {}, Dom: {} };
    window.FlashcardLoader = { loadAudio() {} };
    window.FlashcardAudio = { initializeAudio() {}, getCorrectAudioURL() {}, getWrongAudioURL() {} };
  });
  await page.addScriptTag({ content: mainSource });
  const original = await page.evaluate(() => window.readPrefsBytes());
  const blocked = await page.evaluate(async () => {
    const sync = window.LLFlashcards.OfflineStudyPrefsSync;
    window.LLFlashcards.StarManager.applyStarChange({ id: 4 }, true);
    window.LLFlashcards.StarManager.applyStarChange({ id: 3 }, false);
    const remoteApplied = sync.mergeRemoteState({ starred_word_ids: [8], fast_transitions: false });
    return { bytes: window.readPrefsBytes(), status: sync.getStatus(), remoteApplied, flush: await sync.flush(false) };
  });
  expect(blocked.bytes).toBe(original);
  expect(blocked.status).toMatchObject({ local_storage_failed: true, sync_pending: true });
  expect(blocked.remoteApplied).toBe(false);
  expect(blocked.flush).toMatchObject({ deferred: true, local_storage_failed: true });
  const restored = await page.evaluate(() => {
    window.denyPrefsRead = false;
    const status = window.LLFlashcards.OfflineStudyPrefsSync.getStatus();
    return { status, record: JSON.parse(window.readPrefsBytes()) };
  });
  expect(restored.status).toMatchObject({ local_storage_failed: false, sync_pending: true });
  expect(restored.record).toMatchObject({ starred_word_ids: [6, 4], fast_transitions: true, last_synced_at: '2026-01-01' });
  await page.reload();
  expect(await page.evaluate(() => JSON.parse(localStorage.getItem('lltools_offline_study_prefs_v1::wordset:77')))).toEqual(restored.record);
});

async function mountPracticeStarFixture(page, allowStars = true) {
  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-quiz-popup">
      <div id="ll-tools-flashcard-content"></div>
      <div id="ll-tools-category-stack">
        <button id="ll-tools-repeat-flashcard" type="button"></button>
      </div>
      <div id="ll-tools-prompt"></div>
      <div id="ll-tools-flashcard"></div>
      <div id="ll-tools-listening-controls"></div>
      <div id="ll-tools-settings-control">
        <button id="ll-tools-settings-button" type="button"></button>
        <div id="ll-tools-settings-panel"><button data-speed="fast">Fast</button></div>
      </div>
    </div>
  `);

  await page.addScriptTag({ content: jquerySource });

  await page.evaluate((allowStars) => {
    const noop = function () {};

    window.llToolsFlashcardsData = {
      ajaxurl: '/fake-admin-ajax.php',
      userStudyNonce: 'test-nonce',
      isUserLoggedIn: true,
      allowStars,
      preReader: false,
      categoriesPreselected: false,
      userStudyState: {
        wordset_id: 77,
        category_ids: [12],
        starred_word_ids: [101, 102],
        star_mode: 'normal',
        fast_transitions: false
      },
      starredWordIds: [101, 102],
      starred_word_ids: [101, 102],
      starMode: 'normal',
      star_mode: 'normal',
      fastTransitions: false,
      fast_transitions: false
    };

    window.llToolsStudyPrefs = {
      starredWordIds: [101, 102],
      starred_word_ids: [101, 102],
      starMode: 'normal',
      star_mode: 'normal',
      fastTransitions: false,
      fast_transitions: false
    };

    window.LLFlashcards = {
      State: {
        STATES: { CLOSING: 'closing', IDLE: 'idle' },
        categoryNames: ['Cat A'],
        is: () => false,
        transitionTo: noop,
        wordsByCategory: {
          'Cat A': [
            { id: 101, title: 'One', label: 'One' },
            { id: 102, title: 'Two', label: 'Two' },
            { id: 103, title: 'Three', label: 'Three' }
          ]
        },
        currentCategoryName: 'Cat A',
        currentPromptType: 'audio',
        currentOptionType: 'image',
        categoryRepetitionQueues: {},
        practiceForcedReplays: {},
        usedWordIDs: [],
        categoryRoundCount: { 'Cat A': 0 },
        completedCategories: {},
        wrongIndexes: [],
        isLearningMode: false,
        isListeningMode: false,
        isGenderMode: false,
        isSelfCheckMode: false,
        clearActiveTimeouts: noop,
        reset: noop
      },
      Dom: {
        updateSimpleProgress: noop,
        restoreHeaderUI: noop,
        clearRepeatButtonBinding: noop
      },
      Effects: {},
      Selection: {
        getCategoryPromptType: function () {
          return 'audio';
        }
      },
      Cards: {},
      Results: {
        hideResults: noop,
        showResults: noop
      },
      StateMachine: {},
      Modes: {}
    };

    window.FlashcardAudio = {
      initializeAudio: noop,
      getCorrectAudioURL: function () { return ''; },
      getWrongAudioURL: function () { return ''; },
      pauseAllAudio: noop
    };

    window.FlashcardLoader = {
      loadAudio: noop
    };

    window.__llPostCalls = [];
    window.__llPostResolvers = [];
    window.__starRequests = [];
    window.__savedStarIds = [101, 102, 404]; // 404 was added in another tab after this page loaded.
    window.fetch = (url, options) => new Promise(resolve => {
      const added = JSON.parse(options.body.get('add_ids')), removed = JSON.parse(options.body.get('remove_ids'));
      const reply = (status, data) => resolve({ status, ok: status === 200, json: () => ({ success: status === 200, data }) });
      window.__starRequests.push({
        added, removed, keepalive: options.keepalive,
        accept() {
          const saved = new Set(window.__savedStarIds);
          for (const wordId of added) saved.add(wordId);
          for (const wordId of removed) saved.delete(wordId);
          window.__savedStarIds = Array.from(saved);
          reply(200, { starred_word_ids: window.__savedStarIds });
        },
        fail() { reply(403, {}); },
        rejectLock() {
          reply(503, { code: 'user_data_mutation_lock_unavailable', retryable: true, retry_after: 1 });
        }
      });
    });

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      window.__llPostCalls.push({
        url: String(url || ''),
        data: Object.assign({}, data)
      });
      window.__llPostResolvers.push({
        resolve: function (response) {
          deferred.resolve(response);
        },
        reject: function (error) {
          deferred.reject(error);
        }
      });
      return deferred.promise();
    };
  }, allowStars);

  await page.addScriptTag({ content: starSaveSource });
  await page.addScriptTag({ content: utilSource });
  await page.evaluate(() => { window.LLFlashcards.Util.randomInt = min => Number(min) || 0; });
  await page.addScriptTag({ content: mainSource });
}

async function displayStar(page, wordId, listening = false) {
  await page.evaluate(({ id, listening }) => {
    const { StarManager, State } = window.LLFlashcards;
    State.isListeningMode = listening;
    StarManager.updateForWord(State.wordsByCategory['Cat A'].find(word => word.id === id), { variant: listening ? 'listening' : 'content' });
  }, { id: wordId, listening });
  return page.locator('.ll-quiz-star-btn');
}

test('the 5–9 quiz policy suppresses stars and ignores their cached preferences', async ({ page }) => {
  await mountPracticeStarFixture(page, false);
  await expect(await displayStar(page, 101)).toHaveCount(0);
  await expect(await displayStar(page, 102, true)).toHaveCount(0);
  const state = await page.evaluate(() => ({
    preReader: window.LLFlashcards.Util.isPreReader(),
    requestCount: window.__starRequests.length,
    savedStars: window.__savedStarIds
  }));
  expect(state).toEqual({ preReader: false, requestCount: 0, savedStars: [101, 102, 404] });
});

test('rapid practice unstars send only the tapped words and preserve stars from another tab', async ({ page }) => {
  await mountPracticeStarFixture(page);
  await (await displayStar(page, 101)).click();
  await (await displayStar(page, 102)).click();
  expect(await page.evaluate(() => window.__starRequests.map(r => r.removed))).toEqual([[101], [102]]);
  // A later response for the first word must not restore the second.
  await page.evaluate(() => { window.__starRequests[1].accept(); window.__starRequests[0].accept(); });
  await expect.poll(() => page.evaluate(() => window.llToolsStudyPrefs.starredWordIds)).toEqual([]);
  expect(await page.evaluate(() => window.__savedStarIds)).toEqual([404]);
  expect(await page.evaluate(() => window.__llPostCalls.length)).toBe(0);
});

test('Self Check unstarring saves the displayed word and survives changing rounds', async ({ page }) => {
  await mountPracticeStarFixture(page);
  const showRound = (id) => page.evaluate(wordId => {
    const { StarManager, State } = window.LLFlashcards;
    State.isSelfCheckMode = true;
    StarManager.setLoadingState(true);
    window.jQuery('#ll-tools-flashcard').html('<span class="ll-study-check-star-slot" hidden></span>');
    StarManager.updateForWord(State.wordsByCategory['Cat A'].find(word => word.id === wordId));
  }, id);

  await showRound(101);
  const star = page.locator('.ll-study-check-star-slot .ll-quiz-star-btn');
  await expect(star).toBeEnabled();
  await expect(star).toHaveAttribute('aria-pressed', 'true');
  await star.click();
  await expect(star).toHaveAttribute('aria-pressed', 'false');
  expect(await page.evaluate(() => window.__starRequests.map(r => [r.added, r.removed]))).toEqual([[[], [101]]]);

  await showRound(102);
  await page.evaluate(() => window.__starRequests[0].accept());
  await expect(star).toHaveAttribute('data-word-id', '102');
  await expect(star).toHaveAttribute('aria-pressed', 'true');
  expect(await page.evaluate(() => window.__savedStarIds)).toEqual([102, 404]);

  await showRound(101);
  await expect(star).toHaveAttribute('aria-pressed', 'false');
  await star.click();
  await expect(star).toHaveAttribute('aria-pressed', 'true');
  expect(await page.evaluate(() => window.__starRequests.map(r => [r.added, r.removed]))).toEqual([[[], [101]], [[101], []]]);
  await page.evaluate(() => window.__starRequests[1].accept());
  await expect.poll(() => page.evaluate(() => window.__savedStarIds)).toEqual([102, 404, 101]);
});

test('a Practice star retries a refused lock and persists after closing the quiz', async ({ page }) => {
  await mountPracticeStarFixture(page);
  const star = await displayStar(page, 103);
  await star.click();
  await expect(star).toHaveAttribute('aria-pressed', 'true');
  await page.evaluate(() => {
    window.__starRequests[0].rejectLock();
    window.LLFlashcards.Main.closeFlashcard();
  });
  await expect(page.locator('#ll-tools-flashcard-quiz-popup')).toBeHidden();
  await expect.poll(() => page.evaluate(() => window.__starRequests.length), { timeout: 3000 }).toBe(2);
  expect(await page.evaluate(() => window.__starRequests.map(r => [r.added, r.keepalive]))).toEqual([[[103], true], [[103], true]]);
  await page.evaluate(() => window.__starRequests[1].accept());
  expect(await page.evaluate(() => window.__savedStarIds)).toEqual([101, 102, 404, 103]);
});

test('a second tap on the same star wins during a lock retry', async ({ page }) => {
  await mountPracticeStarFixture(page);
  const star = await displayStar(page, 103);
  await star.click();
  await page.evaluate(() => window.__starRequests[0].rejectLock());
  await star.click();
  await expect(star).toHaveAttribute('aria-pressed', 'false');
  expect(await page.evaluate(() => window.__starRequests.length)).toBe(1);
  await expect.poll(() => page.evaluate(() => window.__starRequests.length), { timeout: 3000 }).toBe(2);
  await page.evaluate(() => window.__starRequests[1].accept());
  await expect.poll(() => page.evaluate(() => window.__starRequests.length)).toBe(3);
  await page.evaluate(() => window.__starRequests[2].accept());
  expect(await page.evaluate(() => window.__savedStarIds)).toEqual([101, 102, 404]);
  await expect(star).toHaveAttribute('aria-pressed', 'false');
});

test('a rejected Listen star can be retried after progressing to a different word', async ({ page }) => {
  await mountPracticeStarFixture(page);
  const star = await displayStar(page, 103, true);
  await star.click();
  await page.evaluate(() => window.__starRequests[0].fail());
  await expect(star).toHaveAttribute('aria-pressed', 'false');
  const retry = page.getByRole('button', { name: 'Retry' });
  await expect(retry).toBeVisible();
  await displayStar(page, 101, true);
  await retry.click();
  await expect(star).toHaveAttribute('data-word-id', '101');
  expect(await page.evaluate(() => window.__starRequests[1].added)).toEqual([103]);
  await page.evaluate(() => window.__starRequests[1].accept());
  await expect(retry).toHaveCount(0);
  expect(await page.evaluate(() => window.__savedStarIds)).toEqual([101, 102, 404, 103]);
  await displayStar(page, 103, true);
  await expect(star).toHaveAttribute('aria-pressed', 'true');
});

test('a slow quiz speed save cannot overwrite a star tapped while the settings response was in flight', async ({ page }) => {
  await mountPracticeStarFixture(page);
  await page.evaluate(() => {
    const { Main, State } = window.LLFlashcards;
    State.getState = () => 'showing_question';
    State.is = state => state === State.STATES.SHOWING_QUESTION;
    Main.restartQuiz();
  });
  await page.locator('#ll-tools-settings-button').click();
  await page.locator('[data-speed="fast"]').click();
  await expect.poll(() => page.evaluate(() => window.__llPostCalls.length)).toBe(1);
  expect(await page.evaluate(() => window.__llPostCalls[0].data)).not.toHaveProperty('starred_word_ids');
  const star = await displayStar(page, 103);
  await star.click();
  await page.evaluate(() => {
    window.__starRequests[0].accept();
    window.__llPostResolvers[0].resolve({ success: true, data: {
      state: { ...window.__llPostCalls[0].data, starred_word_ids: [101, 102] }
    } });
  });
  await displayStar(page, 103);
  await expect(star).toHaveAttribute('aria-pressed', 'true');
  expect(await page.evaluate(() => window.llToolsFlashcardsData.userStudyState.starred_word_ids)).toEqual([101, 102, 103]);
});

test('changing star mode in the flashcard runtime stays session-local and does not queue a study save', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-content"></div>
    <div id="ll-tools-category-stack">
      <button id="ll-tools-repeat-flashcard" type="button"></button>
    </div>
    <div id="ll-tools-prompt"></div>
    <div id="ll-tools-flashcard"></div>
  `);

  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    const noop = function () {};

    window.llToolsFlashcardsData = {
      ajaxurl: '/fake-admin-ajax.php',
      userStudyNonce: 'test-nonce',
      isUserLoggedIn: true,
      categoriesPreselected: false,
      userStudyState: {
        wordset_id: 77,
        category_ids: [12],
        starred_word_ids: [101],
        star_mode: 'normal',
        fast_transitions: false
      },
      starredWordIds: [101],
      starred_word_ids: [101],
      starMode: 'normal',
      star_mode: 'normal',
      fastTransitions: false,
      fast_transitions: false
    };

    window.llToolsStudyPrefs = {
      starredWordIds: [101],
      starred_word_ids: [101],
      starMode: 'normal',
      star_mode: 'normal',
      fastTransitions: false,
      fast_transitions: false
    };

    window.LLFlashcards = {
      State: {
        STATES: {},
        categoryNames: ['Cat A'],
        initialCategoryNames: ['Cat A'],
        wordsByCategory: {
          'Cat A': [
            { id: 101, title: 'One', label: 'One' },
            { id: 102, title: 'Two', label: 'Two' }
          ]
        },
        currentCategoryName: 'Cat A',
        currentPromptType: 'audio',
        currentOptionType: 'image',
        categoryRepetitionQueues: {},
        practiceForcedReplays: {},
        usedWordIDs: [],
        categoryRoundCount: { 'Cat A': 0 },
        completedCategories: {},
        wrongIndexes: [],
        isLearningMode: false,
        isListeningMode: false,
        isGenderMode: false,
        isSelfCheckMode: false,
        clearActiveTimeouts: noop,
        reset: noop
      },
      Util: {
        randomInt: function (min) {
          return Number(min) || 0;
        }
      },
      Dom: {
        updateSimpleProgress: noop,
        restoreHeaderUI: noop,
        clearRepeatButtonBinding: noop
      },
      Effects: {},
      Selection: {
        getCategoryPromptType: function () {
          return 'audio';
        }
      },
      Cards: {},
      Results: {
        hideResults: noop,
        showResults: noop
      },
      StateMachine: {},
      Modes: {}
    };

    window.FlashcardAudio = {
      initializeAudio: noop,
      getCorrectAudioURL: function () { return ''; },
      getWrongAudioURL: function () { return ''; },
      pauseAllAudio: noop
    };

    window.FlashcardLoader = {
      loadAudio: noop
    };

    window.__llPostCalls = [];

    const $ = window.jQuery;
    $.post = function () {
      window.__llPostCalls.push(Array.from(arguments));
      const deferred = $.Deferred();
      return deferred.promise();
    };
  });

  await page.addScriptTag({ content: mainSource });

  const result = await page.evaluate(() => {
    window.LLFlashcards.StudySettings.applyStarMode('only');

    return {
      postCount: window.__llPostCalls.length,
      effectiveMode: window.LLFlashcards.StudySettings.getStarMode(),
      overrideMode: window.LLFlashcards.State.starModeOverride,
      persistedMode: window.llToolsStudyPrefs.starMode,
      persistedFlashMode: window.llToolsFlashcardsData.starMode
    };
  });

  expect(result.postCount).toBe(0);
  expect(result.effectiveMode).toBe('only');
  expect(result.overrideMode).toBe('only');
  expect(result.persistedMode).toBe('normal');
  expect(result.persistedFlashMode).toBe('normal');
});
