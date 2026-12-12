const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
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

test('rapid practice-mode unstars queue study saves and preserve the latest state', async ({ page }) => {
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
        STATES: {},
        categoryNames: ['Cat A'],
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
    window.__llPostResolvers = [];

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
  });

  await page.addScriptTag({ content: mainSource });

  const firstPass = await page.evaluate(() => {
    const manager = window.LLFlashcards.StarManager;
    manager.applyStarChange({ id: 101, title: 'One', label: 'One' }, false);
    manager.applyStarChange({ id: 102, title: 'Two', label: 'Two' }, false);

    return {
      postCount: window.__llPostCalls.length,
      prefs: window.llToolsStudyPrefs.starredWordIds.slice(),
      state: window.llToolsFlashcardsData.userStudyState.starred_word_ids.slice()
    };
  });

  expect(firstPass.postCount).toBe(1);
  expect(firstPass.prefs).toEqual([]);
  expect(firstPass.state).toEqual([]);

  await page.evaluate(() => {
    window.__llPostResolvers[0].resolve({
      success: true,
      data: {
        state: {
          wordset_id: 77,
          category_ids: [12],
          starred_word_ids: [102],
          star_mode: 'normal',
          fast_transitions: false
        }
      }
    });
  });

  await page.waitForFunction(() => window.__llPostCalls.length === 2);

  const secondPass = await page.evaluate(() => ({
    secondPayload: window.__llPostCalls[1].data.starred_word_ids.slice(),
    prefsAfterFirstResponse: window.llToolsStudyPrefs.starredWordIds.slice(),
    stateAfterFirstResponse: window.llToolsFlashcardsData.userStudyState.starred_word_ids.slice()
  }));

  expect(secondPass.secondPayload).toEqual([]);
  expect(secondPass.prefsAfterFirstResponse).toEqual([]);
  expect(secondPass.stateAfterFirstResponse).toEqual([]);

  await page.evaluate(() => {
    window.__llPostResolvers[1].resolve({
      success: true,
      data: {
        state: {
          wordset_id: 77,
          category_ids: [12],
          starred_word_ids: [],
          star_mode: 'normal',
          fast_transitions: false
        }
      }
    });
  });

  await page.waitForFunction(() => {
    const state = window.llToolsFlashcardsData && window.llToolsFlashcardsData.userStudyState;
    return !!state && Array.isArray(state.starred_word_ids) && state.starred_word_ids.length === 0;
  });

  const finalState = await page.evaluate(() => ({
    postCount: window.__llPostCalls.length,
    prefs: window.llToolsStudyPrefs.starredWordIds.slice(),
    state: window.llToolsFlashcardsData.userStudyState.starred_word_ids.slice()
  }));

  expect(finalState.postCount).toBe(2);
  expect(finalState.prefs).toEqual([]);
  expect(finalState.state).toEqual([]);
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
