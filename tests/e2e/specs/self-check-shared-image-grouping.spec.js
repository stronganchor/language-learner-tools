const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const stateSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/state.js'),
  'utf8'
);
const optionConflictsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/option-conflicts.js'),
  'utf8'
);
const selfCheckSharedSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/self-check-shared.js'),
  'utf8'
);
const selfCheckModeSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/modes/self-check.js'),
  'utf8'
);
const mainSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/main.js'),
  'utf8'
);

test('option conflicts compare bounded image hashes while preserving exact-image blocking', async ({ page }) => {
  await page.goto('about:blank');
  await page.addScriptTag({ content: optionConflictsSource });

  const result = await page.evaluate(() => {
    const conflicts = window.LLToolsOptionConflicts;
    const base = {
      option_image_hash_threshold: 5,
      option_similar_image_allowed_ids: []
    };
    const left = Object.assign({}, base, {
      id: 101,
      title: 'left',
      translation: 'left translation',
      image: 'https://images.test/left.jpg?lltools-img=501',
      option_image_source_word_id: 101,
      option_image_hash: '0000000000000000'
    });
    const similar = Object.assign({}, base, {
      id: 202,
      title: 'similar',
      translation: 'similar translation',
      image: 'https://images.test/similar.jpg?lltools-img=502',
      option_image_source_word_id: 202,
      option_image_hash: '000000000000001f'
    });
    const far = Object.assign({}, similar, {
      id: 303,
      title: 'far',
      translation: 'far translation',
      image: 'https://images.test/far.jpg?lltools-img=503',
      option_image_source_word_id: 303,
      option_image_hash: 'ffffffffffffffff'
    });
    const allowedLeft = Object.assign({}, left, {
      option_similar_image_allowed_ids: [202]
    });
    const exactAllowed = Object.assign({}, similar, {
      image: left.image,
      option_similar_image_allowed_ids: [101]
    });

    return {
      distance: conflicts.imageHashHamming(
        left.option_image_hash,
        similar.option_image_hash
      ),
      similarBlocked: conflicts.wordsConflictForOptions(left, similar, {}),
      overrideAllowed: conflicts.wordsConflictForOptions(allowedLeft, similar, {}),
      exactStillBlocked: conflicts.wordsConflictForOptions(allowedLeft, exactAllowed, {}),
      farAllowed: conflicts.wordsConflictForOptions(left, far, {})
    };
  });

  expect(result.distance).toBe(5);
  expect(result.similarBlocked).toBe(true);
  expect(result.overrideAllowed).toBe(false);
  expect(result.exactStillBlocked).toBe(true);
  expect(result.farAllowed).toBe(false);
});

function buildHarnessMarkup() {
  return `
    <div id="ll-tools-flashcard-quiz-popup">
      <div id="ll-tools-flashcard-header"></div>
      <div id="ll-tools-category-stack"></div>
      <div id="ll-tools-category-display"></div>
      <button id="ll-tools-repeat-flashcard" type="button"></button>
      <div id="ll-tools-flashcard-content">
        <div id="ll-tools-prompt"></div>
        <div id="ll-tools-flashcard"></div>
      </div>
    </div>
    <div id="quiz-results"></div>
  `;
}

async function mountSelfCheckHarness(page, options = {}) {
  const bootstrap = {
    initialWordIds: Array.isArray(options.initialWordIds)
      ? options.initialWordIds.map((value) => Number(value) || 0).filter(Boolean)
      : [201, 202, 203],
    initialTargetId: Number(options.initialTargetId || 201),
    logicalSessionTotal: Math.max(0, Number(options.logicalSessionTotal) || 0),
    widgetActive: !!options.widgetActive,
    recording: options.recording || 'unsupported',
    speechFeedback: options.speechFeedback || null
  };

  await page.goto('about:blank');
  await page.setContent(buildHarnessMarkup());
  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: stateSource });

  await page.evaluate((setup) => {
    window.__playedAudioUrls = [];
    window.__capture = { requests: 0, stoppedTracks: 0, scoreCalls: [] };
    window.LLToolsSelfCheckSpeech = {
      async score(blob, word, categoryName) {
        window.__capture.scoreCalls.push({ size: blob.size, id: Number(word.id), categoryName });
        return setup.speechFeedback;
      }
    };
    Object.defineProperty(navigator, 'mediaDevices', {
      configurable: true,
      value: setup.recording === 'unsupported' ? undefined : {
        async getUserMedia() {
          window.__capture.requests += 1;
          if (setup.recording === 'denied') { throw new DOMException('Denied', 'NotAllowedError'); }
          if (setup.recording === 'pending') {
            await new Promise(resolve => { window.__grantSelfCheckMicrophone = resolve; });
          }
          return { getTracks: () => [{ stop: () => { window.__capture.stoppedTracks += 1; } }] };
        }
      }
    });
    if (setup.recording !== 'unsupported') {
      window.MediaRecorder = class {
        state = 'inactive';
        mimeType = 'audio/webm';
        start() { this.state = 'recording'; }
        stop() {
          this.state = 'inactive';
          queueMicrotask(() => {
            this.ondataavailable?.({ data: new Blob(['sample'], { type: this.mimeType }) });
            this.onstop?.();
          });
        }
      };
    }

    window.Audio = function AudioStub(url) {
      this.url = String(url || '');
      this.paused = true;
      this.currentTime = 0;
      this._listeners = {};
    };

    window.Audio.prototype.addEventListener = function addEventListener(type, handler) {
      this._listeners[type] = this._listeners[type] || [];
      this._listeners[type].push(handler);
    };

    window.Audio.prototype.removeEventListener = function removeEventListener(type, handler) {
      const listeners = Array.isArray(this._listeners[type]) ? this._listeners[type] : [];
      this._listeners[type] = listeners.filter((entry) => entry !== handler);
    };

    window.Audio.prototype._emit = function emit(type) {
      const listeners = Array.isArray(this._listeners[type]) ? this._listeners[type].slice() : [];
      listeners.forEach((handler) => {
        try {
          handler();
        } catch (_) {
          // Ignore listener failures inside the test harness.
        }
      });
    };

    window.Audio.prototype.play = function play() {
      this.paused = false;
      window.__playedAudioUrls.push(this.url);
      Promise.resolve().then(() => {
        this._emit('play');
        this.paused = true;
        this._emit('ended');
      });
      return Promise.resolve();
    };

    window.Audio.prototype.pause = function pause() {
      this.paused = true;
      this._emit('pause');
    };

    window.llToolsFlashcardsMessages = {
      selfCheckTitle: 'Self check',
      selfCheckDontKnow: "I don't know it",
      selfCheckThinkKnow: 'I think I know it',
      selfCheckKnow: 'I know it',
      selfCheckGotWrong: 'I got it wrong',
      selfCheckGotClose: 'I got close',
      selfCheckGotRight: 'I got it right',
      selfCheckPlayAudio: 'Play audio',
      selfCheckMultipleAnswers: '%d answers',
      playAudioType: 'Play %s recording',
      recordingIsolation: 'Isolation',
      recordingIntroduction: 'Introduction',
      recordingsLabel: 'Recordings',
      noWordsFound: 'No content available.'
    };

    window.llToolsFlashcardsData = {
      categories: [
        {
          id: 17,
          name: 'Family',
          translation: 'Family',
          prompt_type: 'audio',
          option_type: 'image'
        }
      ],
      wordsetIds: [41],
      userStudyState: {
        wordset_id: 41
      }
    };
    if (setup.logicalSessionTotal > 0) {
      window.llToolsFlashcardsData.logicalSessionTotal = setup.logicalSessionTotal;
    }

    const sharedImage = 'https://images.test/family-photo.jpg?lltools-img=500';
    const allWords = [
      {
        id: 201,
        title: 'mother',
        label: 'mother',
        image: sharedImage,
        audio_files: [
          { recording_type: 'isolation', url: 'https://audio.test/mother-isolation.mp3' },
          { recording_type: 'introduction', url: 'https://audio.test/mother-introduction.mp3' }
        ],
        __categoryName: 'Family'
      },
      {
        id: 202,
        title: 'father',
        label: 'father',
        image: sharedImage,
        audio_files: [
          { recording_type: 'isolation', url: 'https://audio.test/father-isolation.mp3' },
          { recording_type: 'introduction', url: 'https://audio.test/father-introduction.mp3' }
        ],
        __categoryName: 'Family'
      },
      {
        id: 203,
        title: 'sister',
        label: 'sister',
        image: 'https://images.test/sister-photo.jpg?lltools-img=501',
        audio_files: [
          { recording_type: 'isolation', url: 'https://audio.test/sister-isolation.mp3' }
        ],
        __categoryName: 'Family'
      }
    ];
    const initialWordLookup = {};
    setup.initialWordIds.forEach((wordId) => {
      initialWordLookup[Number(wordId)] = true;
    });
    const words = allWords.filter((word) => initialWordLookup[Number(word.id)]);
    window.__selfCheckAllWords = allWords;
    window.__selfCheckTargetId = setup.initialTargetId;
    window.__selfCheckContinueAccepted = false;
    window.__selfCheckContinuationCalls = 0;
    window.__resultsShown = false;

    window.LLFlashcards = window.LLFlashcards || {};
    window.LLFlashcards.Dom = {
      updateCategoryNameDisplay() {},
      updateSimpleProgress(current, total) {
        window.__selfCheckProgress = { current, total };
      },
      hideLoading() {},
      disableRepeatButton() {},
      bindRepeatButtonAudio() {}
    };
    window.LLFlashcards.Results = {
      showResults() {
        window.__resultsShown = true;
      }
    };
    window.LLFlashcards.Selection = {
      selectTargetWordAndCategory() {
        const targetId = Number(window.__selfCheckTargetId) || 0;
        const wordsByCategory = window.LLFlashcards.State.wordsByCategory || {};
        for (const categoryWords of Object.values(wordsByCategory)) {
          const target = Array.isArray(categoryWords)
            ? categoryWords.find((word) => Number(word && word.id) === targetId)
            : null;
          if (target) {
            return target;
          }
        }
        return null;
      },
      getTargetCategoryName(word) {
        return (word && word.__categoryName) || 'Family';
      },
      getCategoryConfig() {
        return {
          prompt_type: 'audio',
          option_type: 'image'
        };
      },
      getCategoryDisplayMode() {
        return 'image';
      },
      isWordBlockedFromPromptRounds() {
        return false;
      }
    };
    window.LLFlashcards.State.wordsByCategory = { Family: words };
    window.LLFlashcards.State.categoryNames = ['Family'];
    window.LLFlashcards.State.initialCategoryNames = ['Family'];
    window.LLFlashcards.State.currentCategoryName = 'Family';
    window.LLFlashcards.State.currentCategory = words;
    window.LLFlashcards.State.categoryRoundCount = {};
    window.LLFlashcards.State.completedCategories = {};
    window.LLFlashcards.State.categoryRepetitionQueues = {};
    window.LLFlashcards.State.practiceForcedReplays = {};
    window.LLFlashcards.State.usedWordIDs = [];
    window.LLFlashcards.State.starPlayCounts = {};
    window.LLFlashcards.State.quizResults = { correctOnFirstTry: 0, incorrect: [], wordAttempts: {} };
    window.LLFlashcards.State.currentCategoryRoundCount = 0;
    window.LLFlashcards.State.isFirstRound = true;
    window.LLFlashcards.State.widgetActive = setup.widgetActive;
    window.LLFlashcards.State.transitionTo = function transitionTo() {};
    window.LLFlashcards.State.forceTransitionTo = function forceTransitionTo() {};

    window.__selfCheckCtx = {
      flashcardContainer: window.jQuery('#ll-tools-flashcard'),
      Dom: window.LLFlashcards.Dom,
      FlashcardAudio: {
        pauseAllAudio() {},
        setTargetAudioHasPlayed() {}
      },
      startQuizRound() {
        window.__startQuizRoundCalls = (window.__startQuizRoundCalls || 0) + 1;
      },
      tryContinueLogicalSession() {
        window.__selfCheckContinuationCalls += 1;
        return !!window.__selfCheckContinueAccepted;
      }
    };
  }, bootstrap);

  await page.addScriptTag({ content: optionConflictsSource });
  await page.addScriptTag({ content: selfCheckSharedSource });
  await page.addScriptTag({ content: selfCheckModeSource });

  await page.evaluate(() => {
    window.LLFlashcards.Modes.SelfCheck.initialize();
    window.LLFlashcards.Modes.SelfCheck.runRound(window.__selfCheckCtx);
  });
}

test('self-check groups words that share one image into a single review card', async ({ page }) => {
  await mountSelfCheckHarness(page);

  await expect(page.locator('.ll-study-check-face--front .ll-study-check-answer-count')).toHaveText('2 answers');
  await expect(page.locator('.ll-study-check-progress')).toHaveText('1 / 2');
  await expect(page.locator('.ll-study-check-face--back .ll-study-check-answer-item')).toHaveCount(2);

  const answerWords = await page.locator('.ll-study-check-face--back .ll-study-check-answer-word').allTextContents();
  expect(answerWords).toEqual(['father', 'mother']);

  await page.locator('[data-ll-check-choice="reveal"]').click();
  await expect(page.locator('.ll-study-check-flip-card')).toHaveClass(/is-flipped/);
  await expect.poll(() => page.evaluate(() => window.__playedAudioUrls.length)).toBe(2);

  const playedAudio = await page.evaluate(() => window.__playedAudioUrls.slice());
  expect(playedAudio).toEqual([
    'https://audio.test/father-isolation.mp3',
    'https://audio.test/mother-isolation.mp3'
  ]);

  await page.locator('.ll-study-check-btn--right').click();

  const summary = await page.evaluate(() => {
    const results = window.LLFlashcards.State.quizResults || {};
    return {
      usedWordIDs: Array.isArray(window.LLFlashcards.State.usedWordIDs)
        ? window.LLFlashcards.State.usedWordIDs.slice().sort((a, b) => a - b)
        : [],
      correctOnFirstTry: results.correctOnFirstTry || 0,
      incorrect: Array.isArray(results.incorrect) ? results.incorrect.slice() : [],
      wordAttempts: results.wordAttempts || {},
      roundAttempts: results.selfCheckRoundAttempts || {}
    };
  });

  expect(summary.usedWordIDs).toEqual([201, 202]);
  expect(summary.correctOnFirstTry).toBe(2);
  expect(summary.incorrect).toEqual([]);
  expect(summary.wordAttempts['201']).toMatchObject({ seen: 1, clean: 1, hadWrong: false });
  expect(summary.wordAttempts['202']).toMatchObject({ seen: 1, clean: 1, hadWrong: false });
  expect(Object.keys(summary.roundAttempts)).toHaveLength(1);
});

test('self-check continues bounded chunks without resetting scores or replaying a shared-image word', async ({ page }) => {
  await mountSelfCheckHarness(page, {
    initialWordIds: [201],
    initialTargetId: 201,
    logicalSessionTotal: 2,
    widgetActive: true
  });

  await expect(page.locator('.ll-study-check-progress')).toHaveText('1 / 2');
  await expect(page.locator('.ll-study-check-face--back .ll-study-check-image img')).toHaveAttribute('alt', 'mother');
  await page.locator('[data-ll-check-choice="reveal"]').click();
  await expect(page.locator('.ll-study-check-btn--right')).toBeEnabled();
  await page.locator('.ll-study-check-btn--right').click();

  const continuationOutcome = await page.evaluate(() => {
    window.__selfCheckTargetId = 0;
    window.__selfCheckContinueAccepted = true;
    window.LLFlashcards.Modes.SelfCheck.runRound(window.__selfCheckCtx);
    return {
      continuationCalls: window.__selfCheckContinuationCalls,
      resultsShown: window.__resultsShown
    };
  });
  expect(continuationOutcome).toEqual({ continuationCalls: 1, resultsShown: false });

  await page.evaluate(() => {
    const State = window.LLFlashcards.State;
    const noop = function noop() {};
    window.LLFlashcards.Effects = window.LLFlashcards.Effects || {};
    window.LLFlashcards.Cards = window.LLFlashcards.Cards || {};
    window.LLFlashcards.StateMachine = window.LLFlashcards.StateMachine || {};
    window.LLFlashcards.Dom.restoreHeaderUI = noop;
    window.LLFlashcards.Dom.clearRepeatButtonBinding = noop;
    window.LLFlashcards.Dom.showLoading = noop;
    window.LLFlashcards.Results.hideResults = noop;
    window.FlashcardAudio = {
      initializeAudio: noop,
      pauseAllAudio: noop,
      getCurrentSessionId() { return 0; },
      getCorrectAudioURL() { return ''; },
      getWrongAudioURL() { return ''; },
      setTargetWordAudio: noop,
      suspendPlayback: noop
    };
    window.FlashcardOptions = { initializeOptionsCount: noop };
    window.FlashcardLoader = {
      loadAudio: noop,
      async consumeBoundedPreloadedCategoryData(names) {
        const priorWord = Object.assign({}, window.__selfCheckAllWords.find((word) => Number(word.id) === 201));
        const nextWord = Object.assign({}, window.__selfCheckAllWords.find((word) => Number(word.id) === 202));
        State.wordsByCategory.Family = [priorWord, nextWord];
        window.wordsByCategory = State.wordsByCategory;
        return {
          success: true,
          categories: names.slice(),
          sessionWordIds: [202]
        };
      }
    };
    window.llToolsFlashcardsData.sessionWordIds = [202];
    window.__LLFlashcardsMainLoaded = false;
    window.__selfCheckMainLoadErrors = [];
    window.addEventListener('error', (event) => {
      window.__selfCheckMainLoadErrors.push(String((event && event.error && event.error.stack) || event.message || 'unknown'));
    });
  });
  await page.addScriptTag({ content: mainSource });

  const mainLoadState = await page.evaluate(() => ({
    mainType: typeof (window.LLFlashcards && window.LLFlashcards.Main),
    errors: window.__selfCheckMainLoadErrors.slice()
  }));
  expect(mainLoadState).toEqual({ mainType: 'object', errors: [] });

  const appendOutcome = await page.evaluate(async () => {
    const State = window.LLFlashcards.State;
    const quizResults = State.quizResults;
    const usedWordIDs = State.usedWordIDs;
    const selfCheck = window.LLFlashcards.Modes.SelfCheck;
    const originalAppend = selfCheck.appendBoundedSelectionChunk;
    window.__selfCheckAppendCalls = 0;
    selfCheck.appendBoundedSelectionChunk = function appendBoundedSelectionChunk(names) {
      window.__selfCheckAppendCalls += 1;
      return originalAppend(names);
    };

    const result = await window.LLFlashcards.Main.appendBoundedSelectionChunk(['Family']);
    return {
      result,
      appendCalls: window.__selfCheckAppendCalls,
      quizResultsSameReference: State.quizResults === quizResults,
      usedWordIDsSameReference: State.usedWordIDs === usedWordIDs,
      totalWordCount: State.totalWordCount,
      activeWordIds: State.currentCategory.map((word) => Number(word.id))
    };
  });

  expect(appendOutcome).toEqual({
    result: {
      success: true,
      categories: ['Family'],
      sessionWordIds: [202]
    },
    appendCalls: 1,
    quizResultsSameReference: true,
    usedWordIDsSameReference: true,
    totalWordCount: 2,
    activeWordIds: [201, 202]
  });

  await page.evaluate(() => {
    window.__selfCheckTargetId = 202;
    window.__selfCheckContinueAccepted = false;
    window.LLFlashcards.Modes.SelfCheck.runRound(window.__selfCheckCtx);
  });

  await expect(page.locator('.ll-study-check-progress')).toHaveText('2 / 2');
  await expect(page.locator('.ll-study-check-face--back .ll-study-check-answer-item')).toHaveCount(0);
  await expect(page.locator('.ll-study-check-face--back .ll-study-check-image img')).toHaveAttribute('alt', 'father');
  await page.locator('[data-ll-check-choice="reveal"]').click();
  await expect(page.locator('.ll-study-check-btn--right')).toBeEnabled();
  await page.locator('.ll-study-check-btn--right').click();

  const finalOutcome = await page.evaluate(() => {
    window.__selfCheckTargetId = 0;
    window.LLFlashcards.Modes.SelfCheck.runRound(window.__selfCheckCtx);
    const results = window.LLFlashcards.State.quizResults || {};
    return {
      continuationCalls: window.__selfCheckContinuationCalls,
      resultsShown: window.__resultsShown,
      correctOnFirstTry: results.correctOnFirstTry,
      incorrect: results.incorrect,
      wordAttempts: results.wordAttempts,
      usedWordIDs: window.LLFlashcards.State.usedWordIDs.slice().sort((a, b) => a - b)
    };
  });

  expect(finalOutcome.continuationCalls).toBe(2);
  expect(finalOutcome.resultsShown).toBe(true);
  expect(finalOutcome.correctOnFirstTry).toBe(2);
  expect(finalOutcome.incorrect).toEqual([]);
  expect(finalOutcome.wordAttempts['201']).toMatchObject({ seen: 1, clean: 1, hadWrong: false });
  expect(finalOutcome.wordAttempts['202']).toMatchObject({ seen: 1, clean: 1, hadWrong: false });
  expect(finalOutcome.usedWordIDs).toEqual([201, 202]);
});


for (const speechFeedback of [null, { grade: 'right', similarity: 100, heard: 'mother' }, { grade: 'wrong', similarity: 30, heard: 'another word' }]) {
  const description = speechFeedback?.grade || 'no model';
  test('self-check saves the learner’s rating with ' + description, async ({ page }) => {
    await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'available', speechFeedback });
    await page.locator('[data-ll-check-choice="record"]').click();
    await page.locator('[data-ll-check-choice="stop"]').click();

    await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual([
      expect.stringMatching(/^blob:/), 'https://audio.test/mother-isolation.mp3'
    ]);
    const rating = speechFeedback?.grade === 'right' ? 'close' : 'right';
    if (speechFeedback) {
      await expect(page.locator('.ll-study-check-speech-status')).toContainText(speechFeedback.similarity + '%');
    } else {
      await expect(page.locator('.ll-study-check-speech-status')).toBeEmpty();
    }
    if (speechFeedback?.grade === 'right') {
      await expect(page.locator('[data-ll-check-choice="right"]')).toHaveClass(/--matched/);
      await expect(page.locator('[data-ll-check-choice="right"]')).toHaveText('Continue');
    }
    await expect(page.locator('[data-ll-check-choice="play"]')).toBeVisible();
    expect(await page.evaluate(() => window.LLFlashcards.State.quizResults.wordAttempts)).toEqual({});
    await page.locator('[data-ll-check-choice="' + rating + '"]').click();
    const outcome = await page.evaluate(() => ({
      ...window.__capture,
      attempt: window.LLFlashcards.State.quizResults.wordAttempts['201']
    }));
    expect(outcome).toMatchObject({
      requests: 1,
      stoppedTracks: 1,
      scoreCalls: [{ id: 201, categoryName: 'Family', size: 6 }],
      attempt: { seen: 1, clean: 1, hadWrong: rating === 'close' }
    });
  });
}

test('self-check discards microphone capture when the learner chooses I don’t know', async ({ page }) => {
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'available' });
  await page.locator('[data-ll-check-choice="record"]').click();
  await expect(page.locator('[data-ll-check-choice="stop"]')).toBeVisible();
  await page.locator('[data-ll-check-choice="idk"]').click();
  await expect.poll(() => page.evaluate(() => window.LLFlashcards.State.quizResults.wordAttempts['201']))
    .toMatchObject({ seen: 1, clean: 0, hadWrong: true });
  const result = await page.evaluate(() => ({
    ...window.__capture, playback: window.__playedAudioUrls
  }));
  expect(result).toMatchObject({
    stoppedTracks: 1,
    scoreCalls: [],
    playback: ['https://audio.test/mother-isolation.mp3']
  });
});

test('self-check releases a microphone granted after a round is closed', async ({ page }) => {
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'pending' });
  await page.locator('[data-ll-check-choice="record"]').click();
  await expect(page.locator('.ll-study-check-speech-status')).toHaveText('Opening microphone…');
  await page.evaluate(() => {
    window.LLFlashcards.Modes.SelfCheck.stopActiveRound();
    window.__grantSelfCheckMicrophone();
  });
  await expect.poll(() => page.evaluate(() => window.__capture.stoppedTracks)).toBe(1);
  await expect(page.locator('[data-ll-check-choice="stop"]')).toHaveCount(0);
  expect(await page.evaluate(() => window.__capture.scoreCalls)).toEqual([]);
});

test('self-check supports self-rating after microphone access is denied', async ({ page }) => {
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'denied' });
  await page.locator('[data-ll-check-choice="record"]').click();
  await expect(page.locator('.ll-study-check-speech-status')).toHaveText('Microphone unavailable');
  await page.locator('[data-ll-check-choice="reveal"]').click();
  await page.locator('[data-ll-check-choice="right"]').click();
  expect(await page.evaluate(() => window.LLFlashcards.State.quizResults.wordAttempts['201']))
    .toMatchObject({ seen: 1, clean: 1, hadWrong: false });
});
