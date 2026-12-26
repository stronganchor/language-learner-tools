const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const listeningScriptPath = path.resolve(__dirname, '../../../js/flashcard-widget/modes/listening.js');
const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');

async function mountStreamedLevel(page, inlineStarter = false, reportPlayback = true, rapid = false) {
  await page.goto('about:blank');
  await page.route('https://audio.test/**', route => route.fulfill({
    path: path.resolve(__dirname, '../../../media/right-answer.mp3'),
    contentType: 'audio/mpeg', headers: { 'Access-Control-Allow-Origin': '*' }
  }));
  await page.setContent(`
    <div id="ll-tools-flashcard-popup"><div id="ll-tools-flashcard-quiz-popup">
      <div id="ll-tools-flashcard-header"><button id="ll-tools-close-flashcard">Close</button></div>
      <div id="ll-tools-flashcard-content"><div id="ll-tools-flashcard"></div></div>
      <div id="quiz-results" style="display:none">
        <h2 id="quiz-results-title">Results</h2><div id="quiz-results-message"></div>
        <button id="restart-quiz">Restart</button>
      </div>
    </div></div>
  `);
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(({inlineStarter, rapid}) => {
    window.llToolsFlashcardsData = {
      wordset: 'test', wordsetIds: [7], wordsetFallback: false, ajaxurl: '/ajax',
      listeningRapidMode: rapid,
      categories: [{ id: 1, name: 'Lesson', slug: 'lesson', prompt_type: 'audio', option_type: 'text_translation', listening_supported: true }],
      lastLaunchPlan: { mode: 'listening', details: { curriculum_listening_stream: true } }
    };
    window.llToolsFlashcardsMessages = {};
    window.heardClips = [];
    window.listeningStudy = [];
    window.listenActivities = [];
    window.payloadRequests = [];
    window.abortedCursors = [];
    window.jQuery.fx.off = true;
    const word = (id, audio) => ({
      id, title: 'Word ' + id, label: 'Word ' + id, translation: 'Word ' + id,
      wordset_ids: [7], audio: audio ? 'https://audio.test/' + id + '.mp3' : ''
    });
    // Only the prompt that tracks its answer word belongs in level Listen.
    const prompt = (id, progressId) => ({
      ...word(id, true), is_prompt_card: true, prompt_card_id: id, answer_word_id: 31,
      progress_word_id: progressId, prompt_audio: 'https://audio.test/prompt.mp3'
    });
    const starter = { rows: [word(6, false), prompt(81, 0), prompt(91, 31)], next_cursor: 'page-two' };
    if (inlineStarter) window.llToolsFlashcardsData.levelListeningStarterPage = { category_id: 1, ...starter };
    window.jQuery.ajax = options => {
      const { cursor = '', page_size } = options.data;
      window.payloadRequests.push({ cursor, size: Number(page_size) });
      const request = window.jQuery.Deferred();
      const complete = data => {
        options.success({ success: true, data });
        request.resolve();
      };
      if (!cursor) {
        queueMicrotask(() => complete(starter));
      } else {
        window.failListeningPage = invalid => {
          if (invalid) return complete({rows: [], next_cursor: cursor});
          options.error({status: 400}, 'error', 'failed');
          request.reject();
        };
        window.releaseListeningPage = () => complete({
          rows: [word(31, true), word(32, true)], next_cursor: ''
        });
      }
      return request.promise({ abort() {
        window.abortedCursors.push(cursor);
        options.error({ status: 0 }, 'abort');
        request.reject();
      } });
    };
  }, {inlineStarter, rapid});
  const widgetDir = path.dirname(path.dirname(listeningScriptPath));
  for (const module of ['audio', 'loader', 'options', 'util', 'state', 'dom', 'effects', 'cards',
    'selection', 'results', 'modes/listening', 'main']) {
    await page.addScriptTag({ path: path.join(widgetDir, module + '.js') });
  }
  await page.evaluate(reportPlayback => {
    // Hold playback open until the user presses Next, independent of media codecs and clocks.
    window.LLFlashcards.ProgressTracker = {
      trackCategoryStudy(entry) { window.listeningStudy.push(entry); },
      trackListeningActivity(entry) { window.listenActivities.push(entry); return 'saved'; }
    };
    let audio;
    window.FlashcardAudio.setTargetWordAudio = (_word, options) => {
      audio = document.createElement('audio');
      audio.dataset.clip = options.audioUrl;
    };
    window.FlashcardAudio.getCurrentTargetAudio = () => audio;
    window.FlashcardAudio.playAudio = clip => {
      window.FlashcardAudio.setTargetAudioHasPlayed(true);
      window.heardClips.push(clip.dataset.clip);
      if (reportPlayback) {
        clip.dispatchEvent(new Event('playing'));
        clip.dispatchEvent(new Event('playing'));
      } else {
        return Promise.reject(new Error('Autoplay was blocked'));
      }
    };
    window.initFlashcardWidget(['Lesson'], 'listening');
  }, reportPlayback);
}

for (const rapid of [false, true]) {
  test('adult '+(rapid ? 'rapid' : 'normal')+' Listen earns one point across streamed pages', async ({page}) => {
    await mountStreamedLevel(page, true, true, rapid);
    const clipsPerWord = rapid ? 1 : 3;
    const credit = {categoryName: 'Lesson', wordsetId: 7};
    for (let n = 1; n <= 2 * clipsPerWord; n++) {
      await expect.poll(() => page.evaluate(() => window.heardClips.length)).toBe(n);
      expect(await page.evaluate(() => window.listenActivities)).toEqual(n <= clipsPerWord ? [] : [credit]);
      await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
      if (n === clipsPerWord) {
        expect(await page.evaluate(() => window.listenActivities)).toEqual([credit]);
        await page.waitForFunction(() => !!window.releaseListeningPage);
        await page.evaluate(() => window.releaseListeningPage());
      }
    }
    await expect(page.locator('#quiz-results')).toBeVisible();
    expect(await page.evaluate(() => window.listenActivities)).toEqual([credit]);
  });
}

for (const inlineStarter of [false, true]) {
  test('level Listen with '+(inlineStarter ? 'inline' : 'fetched')+' recordings plays before the next page arrives and Next waits for the remaining words', async ({ page }) => {
    await mountStreamedLevel(page, inlineStarter);
    await expect.poll(() => page.evaluate(() => window.heardClips)).toEqual(['https://audio.test/prompt.mp3']);
    await expect.poll(() => page.evaluate(() => window.listeningStudy)).toEqual([
      {mode:'listening',wordId:31,categoryName:'Lesson',wordsetId:7,units:1}
    ]);
    const expectedRequests = inlineStarter ? [] : [{ cursor: '', size: 12 }];
    expectedRequests.push({ cursor: 'page-two', size: 200 });
    await expect.poll(() => page.evaluate(() => window.payloadRequests)).toEqual(expectedRequests);
    await page.locator('#ll-listen-forward').click();
    await expect(page.locator('#quiz-results')).toBeHidden();
    await page.evaluate(() => window.releaseListeningPage());
    await expect.poll(() => page.evaluate(() => window.heardClips)).toEqual([
      'https://audio.test/prompt.mp3', 'https://audio.test/32.mp3'
    ]);
    await expect.poll(() => page.evaluate(() => window.listeningStudy.map(entry => entry.wordId))).toEqual([31,32]);
    await page.locator('#ll-listen-forward').click();
    await expect(page.locator('#quiz-results')).toBeVisible();
    expect(await page.evaluate(() => window.payloadRequests)).toEqual(expectedRequests);
  });
}

for (const scenario of ['request failure', 'broken response', 'automatic advance']) {
  test(`Listen offers a single manual retry without replaying the starter (${scenario})`, async ({ page }) => {
    const automatic = scenario === 'automatic advance';
    const invalid = scenario === 'broken response';
    await mountStreamedLevel(page, true, true, automatic);
    await page.waitForFunction(() => window.heardClips.length === 1 && !!window.failListeningPage);
    await page.evaluate(invalid => window.failListeningPage(invalid), invalid);
    await expect(page.locator('#quiz-results')).toBeHidden();
    if (automatic) {
      await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
    } else {
      await page.locator('#ll-listen-forward').click();
    }
    const retry = page.getByRole('button', {name: 'Retry'});
    await expect(retry).toBeVisible({timeout: 2500});
    expect(await page.evaluate(() => window.payloadRequests.map(request => request.cursor))).toEqual(['page-two']);
    await retry.click();
    const cursors = invalid ? ['page-two', '', 'page-two'] : ['page-two', 'page-two'];
    await expect.poll(() => page.evaluate(() => window.payloadRequests.map(request => request.cursor))).toEqual(cursors);
    await page.evaluate(() => window.releaseListeningPage());
    await expect.poll(() => page.evaluate(() => window.heardClips)).toEqual([
      automatic ? 'https://audio.test/91.mp3' : 'https://audio.test/prompt.mp3', 'https://audio.test/32.mp3'
    ]);
    expect(await page.evaluate(() => window.listeningStudy.map(entry => entry.wordId))).toEqual([31, 32]);
    expect(await page.evaluate(() => window.listenActivities.length)).toBe(automatic ? 1 : 0);
  });
}

test('Listen does not count a playback request that never produces audio', async ({ page }) => {
  await mountStreamedLevel(page, false, false);
  await expect.poll(() => page.evaluate(() => window.heardClips.length)).toBe(1);
  const audioHandle = await page.evaluateHandle(() => window.FlashcardAudio.getCurrentTargetAudio());
  await page.locator('#ll-tools-close-flashcard').click();
  await audioHandle.evaluate(audio => audio.dispatchEvent(new Event('playing')));
  expect(await page.evaluate(() => window.listeningStudy)).toEqual([]);
});

test('Listen counts manual playback of the same target after autoplay was blocked', async ({ page }) => {
  await mountStreamedLevel(page, false, false);
  await expect.poll(() => page.evaluate(() => window.heardClips.length)).toBe(1);
  expect(await page.evaluate(() => window.listeningStudy)).toEqual([]);
  await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('playing')));
  expect(await page.evaluate(() => window.listeningStudy.map(entry => entry.wordId))).toEqual([31]);
});

test('closing a streamed level before its remaining page arrives keeps the player closed', async ({ page }) => {
  await mountStreamedLevel(page);
  await expect.poll(() => page.evaluate(() => window.heardClips.length)).toBe(1);
  await page.waitForFunction(() => !!window.releaseListeningPage);
  await page.locator('#ll-tools-close-flashcard').click();
  await expect(page.locator('#ll-tools-flashcard-popup')).toBeHidden();
  expect(await page.evaluate(() => window.abortedCursors)).toEqual(['page-two']);
  // Deliver an already-dispatched response after close, even if transport abort was requested.
  await page.evaluate(() => window.releaseListeningPage());
  expect(await page.evaluate(() => ({
    active: window.LLFlashcards.State.widgetActive, clips: window.heardClips,
    installed: (window.wordsByCategory.Lesson || []).some(row => row.id === 32)
  }))).toEqual({ active: false, clips: ['https://audio.test/prompt.mp3'], installed: false });
});

async function mountListeningQueue(page) {
  await page.goto('about:blank');
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(() => {
    window.llToolsFlashcardsData = {
      runtimeMode: 'offline', wordset: 'test',
      categories: [{id: 1, name: 'Lesson', prompt_type: 'audio', option_type: 'image'}],
      offlineCategoryData: { Lesson: [] }
    };
    window.getCategoryDisplayMode = () => 'image';
    window.categoryRoundCount = {};
    window.wordsByCategory = {Lesson: []};
    window.transitions = [];
    window.LLFlashcards = {
      State: {
        STATES: {SHOWING_QUESTION: 'question', SHOWING_RESULTS: 'results', QUIZ_READY: 'ready'},
        categoryNames: ['Lesson'], wordsByCategory: window.wordsByCategory,
        widgetActive: true, isFirstRound: true, abortAllOperations: false,
        addTimeout() {},
        transitionTo(state) { window.transitions.push(state); },
        forceTransitionTo(state) { window.transitions.push(state); }
      },
      Dom: {}, Util: {}, Results: {}, Cards: {}, Modes: {}
    };
  });
  await page.addScriptTag({path: path.resolve(path.dirname(listeningScriptPath), '../loader.js')});
  await page.addScriptTag({path: listeningScriptPath});
}

test('Listen recognizes a completed empty lesson and stops scheduling it', async ({ page }) => {
  await mountListeningQueue(page);
  const result = await page.evaluate(async () => {
    const loader = window.FlashcardLoader;
    const listening = window.LLFlashcards.Modes.Listening;
    await loader.loadResourcesForCategory('Lesson', null, {skipCategoryPreload: true});
    let requests = 0;
    const original = loader.loadResourcesForCategory;
    loader.loadResourcesForCategory = (...args) => { requests++; return original(...args); };
    listening.initialize();
    listening.queueCategoryPrefetch(loader);
    return {loaded: loader.isCategoryLoaded('Lesson'), requests};
  });
  expect(result).toEqual({loaded: true, requests: 0});
});

for (const stage of ['category', 'media']) {
  test(`an abandoned Listen ${stage} wait cannot advance the replacement session`, async ({ page }) => {
    await mountListeningQueue(page);
    const result = await page.evaluate(async stage => {
      const loader = window.FlashcardLoader;
      const {State, Modes: {Listening}} = window.LLFlashcards;
      if (stage === 'media') State.wordsByCategory.Lesson = [{id: 1, audio: 'one'}];
      let release;
      const method = stage === 'category' ? 'loadResourcesForCategory' : 'loadResourcesForWord';
      loader[method] = () => new Promise(resolve => { release = resolve; });
      Listening.initialize();
      Listening.runRound({FlashcardLoader: loader});
      Listening.cancelPendingCategoryLoads();
      State.isListeningMode = false;
      State.categoryNames = [];
      State.wordsLinear = [{id: 77}];
      window.transitions = [];
      release({success: true});
      await new Promise(resolve => setTimeout(resolve, 0));
      return {transitions: window.transitions, words: State.wordsLinear.map(word => word.id)};
    }, stage);
    expect(result).toEqual({transitions: [], words: [77]});
  });
}

test('weighted Listen keeps both starred plays even when two copies would land at the end', async ({ page }) => {
  await mountListeningQueue(page);
  const ids = await page.evaluate(() => {
    const {State, Modes: {Listening}} = window.LLFlashcards;
    window.llToolsStudyPrefs = {starredWordIds: [1], starMode: 'weighted'};
    State.wordsByCategory.Lesson = [{id: 1}, {id: 2}];
    Math.random = () => 0.99;
    Listening.initialize();
    return Array.from({length: 3}, () => Listening.selectTargetWord()?.id);
  });
  expect(ids).toEqual([1, 2, 1]);
});

test('building a weighted Listen queue reads word IDs a linear number of times', async ({ page }) => {
  await mountListeningQueue(page);
  const result = await page.evaluate(() => {
    const {State, Modes: {Listening}} = window.LLFlashcards;
    let reads = 0;
    const size = 1000;
    window.llToolsStudyPrefs = {starredWordIds: Array.from({length: size}, (_, i) => i + 1), starMode: 'weighted'};
    State.wordsByCategory.Lesson = Array.from({length: size}, (_, i) => ({
      get id() { reads++; return i + 1; }
    }));
    Listening.initialize();
    const ids = State.wordsLinear.map(word => word.id);
    return {reads, size: ids.length, unique: new Set(ids).size, adjacent: ids.some((id, i) => id === ids[i + 1])};
  });
  expect(result).toMatchObject({size: 2000, unique: 1000, adjacent: false});
  expect(result.reads).toBeLessThan(20000);
});

test('listening initialize defers bulk category loads until after startup', async ({ page }) => {
  await page.goto('about:blank');

  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    window.__llCategoryLoadCalls = [];
    window.FlashcardLoader = {
      loadedCategories: [],
      loadResourcesForCategory: function (categoryName, callback) {
        window.__llCategoryLoadCalls.push(String(categoryName || ''));
        if (typeof callback === 'function') {
          callback();
        }
        return Promise.resolve({ success: true, category: String(categoryName || '') });
      }
    };

    window.llToolsFlashcardsData = {};
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };
    window.LLFlashcards = {
      State: {
        STATES: {},
        categoryNames: ['CatA', 'CatB', 'CatC', 'CatD'],
        wordsByCategory: {},
        wordsLinear: [],
        listeningHistory: [],
        listeningLoop: false,
        starModeOverride: null
      },
      Dom: {},
      Cards: {},
      Results: {},
      Util: {},
      Modes: {}
    };
  });

  await page.addScriptTag({ content: listeningSource });

  const result = await page.evaluate(() => {
    const Listening = window.LLFlashcards && window.LLFlashcards.Modes
      ? window.LLFlashcards.Modes.Listening
      : null;
    if (!Listening || typeof Listening.initialize !== 'function') {
      return { error: 'missing listening module' };
    }

    const initOk = Listening.initialize();
    return {
      initOk: !!initOk,
      categoryLoadCalls: Array.isArray(window.__llCategoryLoadCalls) ? window.__llCategoryLoadCalls.slice() : []
    };
  });

  expect(result.error).toBeUndefined();
  expect(result.initOk).toBe(true);
  expect(result.categoryLoadCalls).toEqual([]);
});

test('bounded listening append preserves heard words and exposes the full logical total', async ({ page }) => {
  await page.goto('about:blank');
  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    const heard = [
      { id: 101, title: 'heard-1', label: 'heard-1', __categoryName: 'CatA' },
      { id: 102, title: 'heard-2', label: 'heard-2', __categoryName: 'CatA' }
    ];
    const next = [
      { id: 201, title: 'next-1', label: 'next-1', __categoryName: 'CatB' },
      { id: 202, title: 'next-2', label: 'next-2', __categoryName: 'CatB' }
    ];
    window.FlashcardLoader = { loadedCategories: ['CatA', 'CatB'] };
    window.llToolsFlashcardsData = {
      logicalSessionTotal: 120,
      sessionWordIds: [201, 202],
      categories: [{ name: 'CatA' }, { name: 'CatB' }]
    };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };
    window.LLFlashcards = {
      State: {
        STATES: {},
        widgetActive: true,
        isListeningMode: true,
        categoryNames: ['CatA'],
        wordsByCategory: { CatA: heard, CatB: next },
        wordsLinear: heard.slice(),
        listeningHistory: heard.slice(),
        listenIndex: 2,
        listeningLoop: false,
        listeningRapidMode: true,
        starModeOverride: null
      },
      Dom: {},
      Cards: {},
      Results: {},
      Util: {},
      Modes: {}
    };
  });

  await page.addScriptTag({ content: listeningSource });

  const result = await page.evaluate(() => {
    const Listening = window.LLFlashcards.Modes.Listening;
    const accepted = Listening.appendBoundedSelectionChunk(['CatB']);
    return {
      accepted,
      wordIds: window.LLFlashcards.State.wordsLinear.map((word) => word.id),
      listenIndex: window.LLFlashcards.State.listenIndex,
      categories: window.LLFlashcards.State.categoryNames.slice(),
      progress: Listening.getProgressDisplayState()
    };
  });

  expect(result.accepted).toBe(true);
  expect(result.wordIds).toEqual([101, 102, 201, 202]);
  expect(result.listenIndex).toBe(2);
  expect(result.categories).toEqual(['CatA', 'CatB']);
  expect(result.progress).toMatchObject({ current: 2, total: 120 });
});

test('normal-speed level Listen plays the planned order across lessons and a one-word final batch', async ({ page }) => {
  await page.goto('about:blank');
  await page.evaluate(() => {
    window.llToolsFlashcardsData = {
      lastLaunchPlan: { mode: 'listening', details: { curriculum_exact: true } },
      logicalSessionWordIds: [22, 13, 24, 15], sessionWordIds: [22, 13, 24], logicalSessionTotal: 4
    };
    window.LLFlashcards = {
      State: {
        STATES: {}, isListeningMode: true, categoryNames: ['First', 'Second'], wordsLinear: [], listeningHistory: [],
        wordsByCategory: {
          First: [{ id: 13 }],
          // The first planned word is presented by a prompt card with its own post ID.
          Second: [{ id: 24 }, { id: 9002, is_prompt_card: true, progress_word_id: 22 }]
        }
      },
      Dom: {}, Cards: {}, Results: {}, Util: {}, Modes: {}
    };
  });
  await page.addScriptTag({ path: listeningScriptPath });
  const played = await page.evaluate(() => {
    const { State, Modes } = window.LLFlashcards;
    const player = Modes.Listening;
    const next = () => {
      const word = player.selectTargetWord();
      return word && (word.progress_word_id || word.id);
    };
    player.initialize();
    const ids = [next(), next(), next()];
    State.wordsByCategory.First.push({ id: 15 });
    window.llToolsFlashcardsData.sessionWordIds = [15];
    const appended = player.appendBoundedSelectionChunk(['First']);
    ids.push(next());
    return { ids, appended, afterEnd: next(), rapid: !!State.listeningRapidMode, progress: player.getProgressDisplayState() };
  });
  expect(played).toMatchObject({ ids: [22, 13, 24, 15], appended: true, afterEnd: null, rapid: false,
    progress: { current: 4, total: 4 } });
});

test('listening requests the next bounded chunk before showing final results', async ({ page }) => {
  await page.goto('about:blank');
  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    const heard = [{ id: 301, title: 'heard', label: 'heard', __categoryName: 'CatA' }];
    window.__llListeningContinuationCalls = 0;
    window.__llListeningResultsCalls = 0;
    window.FlashcardLoader = {
      loadedCategories: ['CatA'],
      loadResourcesForWord() { return Promise.resolve({ ready: true }); },
      isCategoryLoaded() { return true; },
      isCategoryLoading() { return false; }
    };
    window.FlashcardAudio = { pauseAllAudio() {} };
    window.llToolsFlashcardsData = { categories: [{ name: 'CatA' }] };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };
    window.LLFlashcards = {
      State: {
        STATES: { SHOWING_RESULTS: 'showing_results' },
        widgetActive: true,
        isListeningMode: true,
        isFirstRound: false,
        listeningPaused: false,
        listeningLoop: true,
        listeningRapidMode: true,
        categoryNames: ['CatA'],
        currentCategoryName: 'CatA',
        currentCategory: heard,
        wordsByCategory: { CatA: heard },
        wordsLinear: heard.slice(),
        listeningHistory: heard.slice(),
        listenIndex: 1,
        addTimeout() {},
        transitionTo() { return true; },
        forceTransitionTo() { return true; },
        onStateChange() { return function () {}; }
      },
      Dom: { showLoading() {} },
      Cards: {},
      Results: {
        showResults() { window.__llListeningResultsCalls += 1; }
      },
      Util: {},
      Modes: {}
    };
  });

  await page.addScriptTag({ content: listeningSource });
  const result = await page.evaluate(() => {
    const Listening = window.LLFlashcards.Modes.Listening;
    Listening.runRound({
      FlashcardLoader: window.FlashcardLoader,
      FlashcardAudio: window.FlashcardAudio,
      Results: window.LLFlashcards.Results,
      tryContinueLogicalSession() {
        window.__llListeningContinuationCalls += 1;
        return true;
      }
    });
    return {
      continuationCalls: window.__llListeningContinuationCalls,
      resultsCalls: window.__llListeningResultsCalls,
      listenIndex: window.LLFlashcards.State.listenIndex
    };
  });

  expect(result).toEqual({
    continuationCalls: 1,
    resultsCalls: 0,
    listenIndex: 1
  });
});

test('listening category prefetch advances in bounded windows and invalidates old-session requests', async ({ page }) => {
  await page.goto('about:blank');
  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    window.__llCategoryLoadCalls = [];
    window.__llCategoryLoadOptions = [];
    window.__llPendingCategoryLoads = {};
    window.FlashcardLoader = {
      loadedCategories: [],
      loadResourcesForCategory(categoryName, callback, options) {
        const name = String(categoryName || '');
        window.__llCategoryLoadCalls.push(name);
        window.__llCategoryLoadOptions.push(options || {});
        return new Promise((resolve) => {
          window.__llPendingCategoryLoads[name] = { callback, resolve };
        });
      }
    };
    window.llToolsFlashcardsData = {
      preloadTuning: { listeningCategoryLoadWindow: 3 }
    };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };
    window.LLFlashcards = {
      State: {
        STATES: {},
        categoryNames: Array.from({ length: 30 }, (_, index) => 'Category ' + (index + 1)),
        wordsByCategory: {},
        wordsLinear: [],
        listeningHistory: [],
        listeningLoop: false,
        abortAllOperations: false,
        starModeOverride: null
      },
      Dom: {},
      Cards: {},
      Results: {},
      Util: {},
      Modes: {}
    };
  });
  await page.addScriptTag({ content: listeningSource });

  const result = await page.evaluate(async () => {
    const Listening = window.LLFlashcards.Modes.Listening;
    Listening.initialize();
    Listening.queueCategoryPrefetch(window.FlashcardLoader);
    const firstWindow = window.__llCategoryLoadCalls.slice();
    const firstChecksBeforeCancel = window.__llCategoryLoadOptions.map((options) => options.isRequestCurrent());

    Object.entries(window.__llPendingCategoryLoads).forEach(([name, pending], index) => {
      window.LLFlashcards.State.wordsByCategory[name] = [{ id: 100 + index, title: name }];
      pending.callback();
      pending.resolve({ success: true, category: name });
    });
    await Promise.resolve();
    await new Promise((resolve) => setTimeout(resolve, 0));

    Listening.queueCategoryPrefetch(window.FlashcardLoader);
    const secondWindow = window.__llCategoryLoadCalls.slice(firstWindow.length);
    const secondOptions = window.__llCategoryLoadOptions.slice(firstWindow.length);
    const secondChecksBeforeCancel = secondOptions.map((options) => options.isRequestCurrent());
    Listening.cancelPendingCategoryLoads();
    const secondChecksAfterCancel = secondOptions.map((options) => options.isRequestCurrent());

    return {
      firstWindow,
      secondWindow,
      firstChecksBeforeCancel,
      secondChecksBeforeCancel,
      secondChecksAfterCancel
    };
  });

  expect(result.firstWindow).toHaveLength(3);
  expect(result.secondWindow).toHaveLength(3);
  expect(new Set(result.firstWindow.concat(result.secondWindow)).size).toBe(6);
  expect(result.firstChecksBeforeCancel).toEqual([true, true, true]);
  expect(result.secondChecksBeforeCancel).toEqual([true, true, true]);
  expect(result.secondChecksAfterCancel).toEqual([false, false, false]);
});

test('listening progress uses estimated total while multi-category loads are still pending', async ({ page }) => {
  await page.goto('about:blank');

  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    window.FlashcardLoader = {
      loadedCategories: []
    };
    window.llToolsFlashcardsData = {
      wordset: 'set-a',
      wordsetFallback: false,
      lastLaunchPlan: {
        estimated_results_total: 90
      },
      categories: [
        { id: 1, name: 'CatA', count: 30 },
        { id: 2, name: 'CatB', count: 30 },
        { id: 3, name: 'CatC', count: 30 }
      ]
    };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };
    window.LLFlashcards = {
      State: {
        STATES: {},
        categoryNames: ['CatA', 'CatB', 'CatC'],
        wordsByCategory: {
          CatA: [{ id: 101, title: 'a1', label: 'a1' }],
          CatB: [],
          CatC: []
        },
        wordsLinear: Array.from({ length: 12 }, (_, idx) => ({ id: 1000 + idx, title: 'w' + idx, label: 'w' + idx })),
        listeningHistory: Array.from({ length: 4 }, (_, idx) => ({ id: 2000 + idx })),
        listeningLoop: false,
        starModeOverride: null,
        listenIndex: 4
      },
      Dom: {},
      Cards: {},
      Results: {},
      Util: {},
      Modes: {}
    };
  });

  await page.addScriptTag({ content: listeningSource });

  const result = await page.evaluate(() => {
    const Listening = window.LLFlashcards && window.LLFlashcards.Modes
      ? window.LLFlashcards.Modes.Listening
      : null;
    if (!Listening || typeof Listening.getProgressDisplayState !== 'function') {
      return { error: 'missing listening progress helper' };
    }

    const pendingProgress = Listening.getProgressDisplayState();

    window.LLFlashcards.State.wordsByCategory.CatB = [{ id: 102, title: 'b1', label: 'b1' }];
    window.LLFlashcards.State.wordsByCategory.CatC = [{ id: 103, title: 'c1', label: 'c1' }];
    window.LLFlashcards.State.wordsLinear = Array.from({ length: 36 }, (_, idx) => ({ id: 3000 + idx }));

    const loadedProgress = Listening.getProgressDisplayState();

    return { pendingProgress, loadedProgress };
  });

  expect(result.error).toBeUndefined();
  expect(result.pendingProgress).toMatchObject({
    current: 4,
    total: 90
  });
  expect(result.loadedProgress).toMatchObject({
    current: 4,
    total: 36
  });
});

test('listening sequence de-duplicates shared words unless weighted mode allows a second starred play', async ({ page }) => {
  await page.goto('about:blank');

  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    window.llToolsFlashcardsData = {};
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };
    window.LLFlashcards = {
      State: {
        STATES: {},
        categoryNames: [],
        wordsByCategory: {},
        wordsLinear: [],
        listeningHistory: [],
        listeningLoop: false,
        starModeOverride: null
      },
      Dom: {},
      Cards: {},
      Results: {},
      Util: {},
      Modes: {}
    };
  });

  await page.addScriptTag({ content: listeningSource });

  const result = await page.evaluate(() => {
    const State = window.LLFlashcards.State;
    const Listening = window.LLFlashcards.Modes.Listening;

    if (!Listening || typeof Listening.initialize !== 'function') {
      return { error: 'missing listening module' };
    }

    State.wordsByCategory = {
      CatA: [
        { id: 101, title: 'alpha', label: 'alpha', audio: 'alpha.mp3', __categoryName: 'CatA' },
        { id: 202, title: 'beta', label: 'beta', audio: 'beta.mp3', __categoryName: 'CatA' }
      ],
      CatB: [
        { id: 101, title: 'alpha', label: 'alpha', audio: 'alpha.mp3', __categoryName: 'CatB' }
      ]
    };
    State.categoryNames = ['CatA', 'CatB'];
    State.starModeOverride = null;

    window.llToolsStudyPrefs = {
      starredWordIds: [101],
      starMode: 'normal',
      star_mode: 'normal'
    };
    Listening.initialize();
    const loopAfterInitialize = !!State.listeningLoop;
    const normalIds = (Array.isArray(State.wordsLinear) ? State.wordsLinear : [])
      .map((w) => Number(w && w.id) || 0)
      .filter((id) => id > 0);

    window.llToolsStudyPrefs = {
      starredWordIds: [101],
      starMode: 'weighted',
      star_mode: 'weighted'
    };
    Listening.initialize();
    const weightedIds = (Array.isArray(State.wordsLinear) ? State.wordsLinear : [])
      .map((w) => Number(w && w.id) || 0)
      .filter((id) => id > 0);

    State.listeningHistory = [];
    State.listenIndex = weightedIds.length;
    const endTarget = Listening.selectTargetWord();

    return { loopAfterInitialize, normalIds, weightedIds, endTarget: endTarget || null };
  });

  expect(result.error).toBeUndefined();
  expect(result.loopAfterInitialize).toBe(false);

  const normalCount101 = result.normalIds.filter((id) => id === 101).length;
  const normalCount202 = result.normalIds.filter((id) => id === 202).length;
  expect(normalCount101).toBe(1);
  expect(normalCount202).toBe(1);
  expect(result.normalIds.length).toBe(2);

  const weightedCount101 = result.weightedIds.filter((id) => id === 101).length;
  const weightedCount202 = result.weightedIds.filter((id) => id === 202).length;
  expect(weightedCount101).toBe(2);
  expect(weightedCount202).toBe(1);
  expect(result.weightedIds.length).toBe(3);
  expect(result.endTarget).toBeNull();
});

test('listening sequence keeps category words grouped in contiguous blocks', async ({ page }) => {
  await page.goto('about:blank');

  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    window.llToolsFlashcardsData = {};
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };
    window.LLFlashcards = {
      State: {
        STATES: {},
        categoryNames: [],
        wordsByCategory: {},
        wordsLinear: [],
        listeningHistory: [],
        listeningLoop: false,
        starModeOverride: null
      },
      Dom: {},
      Cards: {},
      Results: {},
      Util: {},
      Modes: {}
    };
  });

  await page.addScriptTag({ content: listeningSource });

  const result = await page.evaluate(() => {
    const State = window.LLFlashcards.State;
    const Listening = window.LLFlashcards.Modes.Listening;

    if (!Listening || typeof Listening.initialize !== 'function') {
      return { error: 'missing listening module' };
    }

    State.wordsByCategory = {
      CatA: [
        { id: 101, title: 'a1', label: 'a1', audio: 'a1.mp3' },
        { id: 102, title: 'a2', label: 'a2', audio: 'a2.mp3' },
        { id: 103, title: 'a3', label: 'a3', audio: 'a3.mp3' }
      ],
      CatB: [
        { id: 201, title: 'b1', label: 'b1', audio: 'b1.mp3' },
        { id: 202, title: 'b2', label: 'b2', audio: 'b2.mp3' }
      ],
      CatC: [
        { id: 301, title: 'c1', label: 'c1', audio: 'c1.mp3' }
      ]
    };
    State.categoryNames = ['CatA', 'CatB', 'CatC'];
    State.starModeOverride = null;

    window.llToolsStudyPrefs = {
      starredWordIds: [],
      starMode: 'normal',
      star_mode: 'normal'
    };

    Listening.initialize();
    const linear = Array.isArray(State.wordsLinear) ? State.wordsLinear : [];
    const pairs = linear.map((word) => ({
      id: Number(word && word.id) || 0,
      cat: String((word && word.__categoryName) || '')
    })).filter((row) => row.id > 0 && row.cat !== '');

    const collapsedCats = [];
    pairs.forEach((row) => {
      if (!collapsedCats.length || collapsedCats[collapsedCats.length - 1] !== row.cat) {
        collapsedCats.push(row.cat);
      }
    });

    const positionsByCat = {};
    pairs.forEach((row, idx) => {
      if (!positionsByCat[row.cat]) {
        positionsByCat[row.cat] = [];
      }
      positionsByCat[row.cat].push(idx);
    });

    return {
      pairs,
      collapsedCats,
      positionsByCat
    };
  });

  expect(result.error).toBeUndefined();
  expect(result.pairs.length).toBe(6);

  const collapsed = Array.isArray(result.collapsedCats) ? result.collapsedCats : [];
  const uniqueCollapsed = Array.from(new Set(collapsed));
  expect(collapsed.length).toBe(uniqueCollapsed.length);
  expect(uniqueCollapsed.sort()).toEqual(['CatA', 'CatB', 'CatC'].sort());

  const positionsByCat = result.positionsByCat || {};
  Object.keys(positionsByCat).forEach((cat) => {
    const positions = Array.isArray(positionsByCat[cat]) ? positionsByCat[cat] : [];
    if (!positions.length) {
      return;
    }
    const min = Math.min(...positions);
    const max = Math.max(...positions);
    expect((max - min + 1)).toBe(positions.length);
  });
});

test('rapid listening follows provided lesson order without weighted repeats', async ({ page }) => {
  await page.goto('about:blank');

  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    window.llToolsFlashcardsData = {
      listeningRapidMode: true,
      orderedWordIds: [103, 102, 101, 201]
    };
    window.llToolsStudyPrefs = { starredWordIds: [102], starMode: 'weighted', star_mode: 'weighted' };
    window.LLFlashcards = {
      State: {
        STATES: {},
        categoryNames: [],
        wordsByCategory: {},
        wordsLinear: [],
        listeningHistory: [],
        listeningLoop: false,
        starModeOverride: null
      },
      Dom: {},
      Cards: {},
      Results: {},
      Util: {},
      Modes: {}
    };
  });

  await page.addScriptTag({ content: listeningSource });

  const result = await page.evaluate(() => {
    const State = window.LLFlashcards.State;
    const Listening = window.LLFlashcards.Modes.Listening;

    State.wordsByCategory = {
      CatB: [
        { id: 201, title: 'b1', label: 'b1', audio: 'b1.mp3' }
      ],
      CatA: [
        { id: 101, title: 'a1', label: 'a1', audio: 'a1.mp3' },
        { id: 102, title: 'a2', label: 'a2', audio: 'a2.mp3' },
        { id: 103, title: 'a3', label: 'a3', audio: 'a3.mp3' }
      ]
    };
    State.categoryNames = ['CatB', 'CatA'];
    Listening.initialize();
    State.lastWordShownId = 103;
    State.listenIndex = 0;
    const selected = Listening.selectTargetWord();

    return {
      rapidMode: !!State.listeningRapidMode,
      ids: State.wordsLinear.map((word) => Number(word && word.id) || 0),
      selectedId: selected ? Number(selected.id) || 0 : 0
    };
  });

  expect(result.rapidMode).toBe(true);
  expect(result.ids).toEqual([103, 102, 101, 201]);
  expect(result.selectedId).toBe(103);
});

test('rapid listening plays one isolation clip and advances without countdown', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent('<div id="ll-tools-flashcard-content"><div id="ll-tools-flashcard"></div></div>');
  await page.addScriptTag({ content: jquerySource });

  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    const nativeSetTimeout = window.setTimeout.bind(window);
    window.setTimeout = (fn, delay, ...args) => nativeSetTimeout(fn, delay > 20 ? 2 : delay, ...args);
    window.__playedListeningUrls = [];
    window.__rapidAdvanceCount = 0;

    const first = {
      id: 1,
      title: 'one',
      label: 'one',
      image: 'https://example.com/one.jpg',
      isolation_audio: 'https://example.com/one-isolation.mp3',
      question_audio: 'https://example.com/one-question.mp3',
      introduction_audio: 'https://example.com/one-intro.mp3',
      __categoryName: 'Numbers'
    };
    const second = {
      id: 2,
      title: 'two',
      label: 'two',
      image: 'https://example.com/two.jpg',
      isolation_audio: 'https://example.com/two-isolation.mp3',
      __categoryName: 'Numbers'
    };

    window.llToolsFlashcardsData = {
      listeningRapidMode: true,
      rapidListeningGapMs: 250,
      categories: [{
        name: 'Numbers',
        prompt_type: 'audio',
        option_type: 'image'
      }]
    };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };

    window.LLFlashcards = {
      State: {
        STATES: {
          QUIZ_READY: 'quiz_ready',
          SHOWING_QUESTION: 'showing_question',
          SHOWING_RESULTS: 'showing_results'
        },
        isListeningMode: true,
        isFirstRound: false,
        listeningPaused: false,
        listeningLoop: false,
        listeningRapidMode: true,
        categoryNames: ['Numbers'],
        currentCategoryName: 'Numbers',
        currentCategory: [first, second],
        wordsByCategory: { Numbers: [first, second] },
        wordsLinear: [first, second],
        listeningHistory: [],
        listenIndex: 0,
        addTimeout() {},
        transitionTo() { return true; },
        forceTransitionTo() { return true; },
        onStateChange() { return function () {}; }
      },
      Dom: {
        showLoading() {},
        hideLoading() { return Promise.resolve(); },
        updateCategoryNameDisplay() {},
        disableRepeatButton() {},
        enableRepeatButton() {},
        bindRepeatButtonAudio() {},
        setRepeatButton() {},
        updateSimpleProgress() {}
      },
      Cards: {
        applyAnswerOptionTextStyle() {}
      },
      Results: {
        showResults() {
          window.__listeningResultsShown = true;
        }
      },
      Util: {
        isPromptCard() { return false; },
        promptTypeHasImage(type) { return String(type || '') === 'image'; },
        promptTypeHasAudio(type) { return String(type || '') === 'audio'; },
        getEffectiveOptionLabel(word) { return String((word && (word.label || word.title)) || ''); }
      },
      Selection: {
        getCategoryConfig() { return window.llToolsFlashcardsData.categories[0]; }
      },
      AudioVisualizer: {
        prepareForListening() {},
        followAudio() {},
        stop() {}
      },
      StarManager: {
        updateForWord() {}
      },
      Modes: {}
    };

    let currentAudio = null;
    window.FlashcardLoader = {
      loadedCategories: ['Numbers'],
      isCategoryLoaded() { return true; },
      isCategoryLoading() { return false; },
      loadResourcesForWord() {
        return Promise.resolve({ ready: true, audioReady: true, imageReady: true });
      },
      loadResourcesForCategory(categoryName, callback) {
        if (typeof callback === 'function') callback();
        return Promise.resolve({ ready: true, categoryName });
      }
    };
    window.FlashcardAudio = {
      selectBestAudio(word, preferredTypes) {
        const preferred = Array.isArray(preferredTypes) ? preferredTypes : [];
        if (preferred.indexOf('isolation') !== -1 && word && word.isolation_audio) {
          return word.isolation_audio;
        }
        if (preferred.indexOf('question') !== -1 && word && word.question_audio) {
          return word.question_audio;
        }
        if (preferred.indexOf('introduction') !== -1 && word && word.introduction_audio) {
          return word.introduction_audio;
        }
        return '';
      },
      setTargetWordAudio(word, options) {
        const listeners = {};
        currentAudio = {
          src: String((options && options.audioUrl) || ''),
          paused: true,
          ended: false,
          currentTime: 0,
          readyState: 4,
          addEventListener(type, callback) { listeners[type] = callback; },
          removeEventListener(type) { delete listeners[type]; },
          __listeners: listeners
        };
        return Promise.resolve(currentAudio);
      },
      getCurrentTargetAudio() { return currentAudio; },
      playAudio(audio) {
        window.__playedListeningUrls.push(audio.src);
        audio.paused = false;
        setTimeout(() => {
          audio.paused = true;
          audio.ended = true;
          if (audio.__listeners && typeof audio.__listeners.ended === 'function') {
            audio.__listeners.ended();
          }
        }, 1);
        return Promise.resolve();
      },
      pauseAllAudio() {}
    };
  });

  await page.addScriptTag({ content: listeningSource });

  await page.evaluate(() => {
    window.LLFlashcards.Modes.Listening.runRound({
      FlashcardLoader: window.FlashcardLoader,
      FlashcardAudio: window.FlashcardAudio,
      Dom: window.LLFlashcards.Dom,
      Results: window.LLFlashcards.Results,
      flashcardContainer: window.jQuery('#ll-tools-flashcard'),
      setGuardedTimeout: window.setTimeout.bind(window),
      runQuizRound() {
        window.__rapidAdvanceCount += 1;
      }
    });
  });

  await page.waitForFunction(() => window.__rapidAdvanceCount >= 1);

  const result = await page.evaluate(() => ({
    played: window.__playedListeningUrls.slice(),
    advanceCount: window.__rapidAdvanceCount,
    hasCountdown: !!document.querySelector('.ll-tools-listening-countdown'),
    hasOverlay: !!document.querySelector('.listening-overlay'),
    hasImage: !!document.querySelector('#ll-tools-flashcard .quiz-image')
  }));

  expect(result.played).toEqual(['https://example.com/one-isolation.mp3']);
  expect(result.advanceCount).toBe(1);
  expect(result.hasCountdown).toBe(false);
  expect(result.hasOverlay).toBe(false);
  expect(result.hasImage).toBe(true);
});

test('prompt-card listening plays question, countdown, then one answer audio', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent('<div id="ll-tools-flashcard-content"><div id="ll-tools-flashcard"></div></div>');
  await page.addScriptTag({ content: jquerySource });

  const listeningSource = fs.readFileSync(listeningScriptPath, 'utf8');

  await page.evaluate(() => {
    const nativeSetTimeout = window.setTimeout.bind(window);
    window.setTimeout = (fn, delay, ...args) => nativeSetTimeout(fn, delay > 20 ? 2 : delay, ...args);
    window.__playedListeningUrls = [];
    window.__listeningTransitions = [];

    const target = {
      id: 7001,
      title: 'Horse',
      label: 'Horse',
      image: 'https://example.com/horse.jpg',
      audio: 'https://example.com/horse-answer.mp3',
      prompt_audio: 'https://example.com/is-this-horse-or-donkey.mp3',
      is_prompt_card: true,
      prompt_card_id: 9001,
      __categoryName: 'Prompt Cards'
    };

    window.llToolsFlashcardsData = {
      categories: [{
        name: 'Prompt Cards',
        prompt_type: 'image_audio',
        option_type: 'audio',
        learning_supported: false,
        self_check_supported: false
      }]
    };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', star_mode: 'normal' };

    window.LLFlashcards = {
      State: {
        STATES: {
          QUIZ_READY: 'quiz_ready',
          SHOWING_QUESTION: 'showing_question',
          SHOWING_RESULTS: 'showing_results'
        },
        isListeningMode: true,
        isFirstRound: false,
        listeningPaused: false,
        listeningLoop: false,
        categoryNames: ['Prompt Cards'],
        currentCategoryName: 'Prompt Cards',
        currentCategory: [target],
        wordsByCategory: { 'Prompt Cards': [target] },
        wordsLinear: [target],
        listeningHistory: [],
        listenIndex: 0,
        addTimeout() {},
        transitionTo(state, reason) {
          window.__listeningTransitions.push({ state, reason });
          return true;
        },
        forceTransitionTo(state, reason) {
          window.__listeningTransitions.push({ state, reason, forced: true });
          return true;
        },
        onStateChange() { return function () {}; }
      },
      Dom: {
        showLoading() {},
        hideLoading() { return Promise.resolve(); },
        updateCategoryNameDisplay() {},
        disableRepeatButton() {},
        enableRepeatButton() {},
        bindRepeatButtonAudio() {},
        setRepeatButton() {}
      },
      Cards: {
        applyAnswerOptionTextStyle() {}
      },
      Results: {
        showResults() {
          window.__listeningResultsShown = true;
        }
      },
      Util: {
        isPromptCard(word) { return !!(word && (word.is_prompt_card || word.prompt_card_id)); },
        getAnswerAudioUrl(word) { return String((word && word.audio) || '').trim(); },
        promptTypeHasImage(type) { return String(type || '') === 'image_audio' || String(type || '') === 'image'; },
        promptTypeHasAudio(type) { return String(type || '') === 'image_audio' || String(type || '') === 'audio'; },
        getEffectiveOptionLabel(word) { return String((word && (word.label || word.title)) || ''); }
      },
      Selection: {
        getCategoryConfig() { return window.llToolsFlashcardsData.categories[0]; }
      },
      AudioVisualizer: {
        prepareForListening() {},
        followAudio() {},
        stop() {}
      },
      StarManager: {
        updateForWord() {}
      },
      Modes: {}
    };

    let currentAudio = null;
    window.FlashcardLoader = {
      loadedCategories: ['Prompt Cards'],
      isCategoryLoaded() { return true; },
      isCategoryLoading() { return false; },
      loadResourcesForWord() {
        return Promise.resolve({ ready: true, audioReady: true, imageReady: true });
      },
      loadResourcesForCategory(categoryName, callback) {
        if (typeof callback === 'function') callback();
        return Promise.resolve({ ready: true, categoryName });
      }
    };
    window.FlashcardAudio = {
      selectBestAudio(word) { return String((word && word.audio) || '').trim(); },
      setTargetWordAudio(word, options) {
        const listeners = {};
        currentAudio = {
          src: String((options && options.audioUrl) || ''),
          paused: true,
          ended: false,
          currentTime: 0,
          readyState: 4,
          addEventListener(type, callback) { listeners[type] = callback; },
          removeEventListener(type) { delete listeners[type]; },
          __listeners: listeners
        };
        return Promise.resolve(currentAudio);
      },
      getCurrentTargetAudio() { return currentAudio; },
      playAudio(audio) {
        window.__playedListeningUrls.push(audio.src);
        audio.paused = false;
        audio.currentTime = 1;
        setTimeout(() => {
          audio.paused = true;
          audio.ended = true;
          if (audio.__listeners && typeof audio.__listeners.ended === 'function') {
            audio.__listeners.ended();
          }
        }, 1);
        return Promise.resolve();
      },
      pauseAllAudio() {}
    };
  });

  await page.addScriptTag({ content: listeningSource });

  await page.evaluate(() => {
    window.LLFlashcards.Modes.Listening.runRound({
      FlashcardLoader: window.FlashcardLoader,
      FlashcardAudio: window.FlashcardAudio,
      Dom: window.LLFlashcards.Dom,
      Results: window.LLFlashcards.Results,
      flashcardContainer: window.jQuery('#ll-tools-flashcard'),
      setGuardedTimeout: window.setTimeout.bind(window),
      runQuizRound() {}
    });
  });

  await page.waitForFunction(() => window.__playedListeningUrls && window.__playedListeningUrls.length >= 2);

  const result = await page.evaluate(() => ({
    played: window.__playedListeningUrls.slice(),
    hasImage: !!document.querySelector('#ll-tools-flashcard .quiz-image'),
    transitions: window.__listeningTransitions.slice()
  }));

  expect(result.played).toEqual([
    'https://example.com/is-this-horse-or-donkey.mp3',
    'https://example.com/horse-answer.mp3'
  ]);
  expect(result.hasImage).toBe(true);
  expect(result.transitions.some((row) => row.state === 'showing_question')).toBe(true);
});
