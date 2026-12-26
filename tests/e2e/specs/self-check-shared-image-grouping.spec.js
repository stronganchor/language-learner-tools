const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const correctCueUrl = 'https://audio.test/right-answer.mp3';

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const utilSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/util.js'),
  'utf8'
);
const stateSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/state.js'),
  'utf8'
);
const domSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/dom.js'),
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
const selectionSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/selection.js'),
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

test('self-check compares whole accented letters and Turkish I capitalization', async ({ page }) => {
  await page.goto('about:blank');
  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: selfCheckSharedSource });
  const highlights = await page.evaluate(() => {
    const compare = window.LLToolsSelfCheckShared.spellingDifferences;
    const changed = units => units.filter(unit => unit.changed).map(unit => unit.character);
    const accented = compare('ka\u0302t', 'kat');
    return {
      heard: changed(accented.heard),
      expected: changed(accented.expected),
      dotless: changed(compare('SITIL', 'sıtıl').heard),
      dotted: changed(compare('Mİ', 'mi').heard)
    };
  });
  expect(highlights).toEqual({ heard: ['â'], expected: ['a'], dotless: [], dotted: [] });
});

function buildHarnessMarkup() {
  return `
    <!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
    <body class="ll-tools-flashcard-open">
    <div id="ll-tools-flashcard-quiz-popup">
      <div id="ll-tools-flashcard-header">
        <div id="ll-tools-learning-progress"></div>
        <div id="ll-tools-category-stack" class="ll-tools-category-stack">
          <span id="ll-tools-category-display"></span>
          <button id="ll-tools-repeat-flashcard" type="button">Repeat</button>
        </div>
        <button id="ll-tools-close-flashcard" type="button">Close</button>
      </div>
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
    speechFeedback: options.speechFeedback || null,
    deferSpeechFeedback: !!options.deferSpeechFeedback,
    correctCueUrl,
    selection: options.selection || 'stub',
    optionType: options.optionType || 'image',
    promptType: options.promptType || 'audio',
    wordOverrides: options.wordOverrides || {},
    useRealUtil: !!options.useRealUtil,
    referenceOverrides: options.referenceOverrides || {}
  };

  await page.goto('about:blank');
  await page.route('https://images.test/**', route => route.fulfill({
    contentType: 'image/svg+xml',
    body: '<svg xmlns="http://www.w3.org/2000/svg" width="250" height="250"><rect width="100%" height="100%" fill="gold"/></svg>'
  }));
  await page.setContent(buildHarnessMarkup());
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/flashcard/base.css') });
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/flashcard/mode-learning.css') });
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/self-check-shared.css') });
  await page.addScriptTag({ content: jquerySource });
  if (bootstrap.useRealUtil) await page.addScriptTag({ content: utilSource });
  await page.addScriptTag({ content: stateSource });
  await page.addScriptTag({ content: domSource });

  await page.evaluate((setup) => {
    window.__playedAudioUrls = [];
    const capture = window.__capture = {
      requests: 0, stoppedTracks: 0, recordersStarted: 0, activeRecorders: 0,
      activeMeters: 0, meterReads: 0, scoreCalls: []
    };
    window.__mockSpeechLevel = 128;
    window.LLToolsSelfCheckSpeech = {
      async score(blob, word, categoryName) {
        capture.scoreCalls.push({ size: blob.size, id: Number(word.id), categoryName });
        if (setup.deferSpeechFeedback) {
          await new Promise(resolve => { window.__finishSelfCheckScore = resolve; });
        }
        return setup.speechFeedback;
      }
    };
    Object.defineProperty(navigator, 'mediaDevices', {
      configurable: true,
      value: setup.recording === 'unsupported' ? undefined : {
        async getUserMedia() {
          capture.requests += 1;
          if (setup.recording === 'denied') { throw new DOMException('Denied', 'NotAllowedError'); }
          if (setup.recording === 'retryable' && capture.requests === 1) {
            throw new DOMException('Device busy', 'NotReadableError');
          }
          if (setup.recording === 'pending') {
            await new Promise(resolve => { window.__grantSelfCheckMicrophone = resolve; });
          }
          const track = Object.assign(new EventTarget(), {
            readyState: 'live', muted: false, enabled: true,
            stop() {
              if (this.readyState === 'ended') return;
              this.readyState = 'ended';
              capture.stoppedTracks += 1;
            }
          });
          window.__mockMicrophoneTrack = track;
          return { getAudioTracks: () => [track], getTracks: () => [track] };
        }
      }
    });
    if (setup.recording !== 'unsupported') {
      window.AudioContext = class {
        state = 'running';
        createMediaStreamSource() {
          let connected = false;
          this.source = {
            connect() {
              if (!connected) capture.activeMeters += 1;
              connected = true;
            },
            disconnect() {
              if (connected) capture.activeMeters -= 1;
              connected = false;
            }
          };
          return this.source;
        }
        createAnalyser() {
          return { getByteTimeDomainData: values => {
            capture.meterReads += 1;
            values.fill(window.__mockSpeechLevel);
          } };
        }
        async close() {
          this.source?.disconnect();
          this.state = 'closed';
        }
      };
      window.MediaRecorder = class {
        state = 'inactive';
        mimeType = 'audio/webm';
        start() {
          this.state = 'recording';
          capture.recordersStarted += 1;
          capture.activeRecorders += 1;
        }
        stop() {
          if (this.state === 'inactive') return;
          this.state = 'inactive';
          capture.activeRecorders -= 1;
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
          prompt_type: setup.promptType,
          option_type: setup.optionType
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
    for (const word of allWords) {
      Object.assign(word, setup.wordOverrides[word.id]);
      const override = setup.referenceOverrides[word.id];
      if (override === null) continue;
      word.self_check_reference = override || {
        url: word.audio_files[0].url,
        text: word.title
      };
    }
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
    window.__selfCheckNoContent = false;

    window.LLFlashcards = window.LLFlashcards || {};
    window.LLFlashcards.Util = window.LLFlashcards.Util || {};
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
          prompt_type: setup.promptType,
          option_type: setup.optionType
        };
      },
      getCategoryDisplayMode() {
        return setup.optionType;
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
        getCorrectAudioURL() { return setup.correctCueUrl; },
        setTargetAudioHasPlayed() {}
      },
      startQuizRound() {
        window.__startQuizRoundCalls = (window.__startQuizRoundCalls || 0) + 1;
      },
      showLoadingError() {
        window.__selfCheckNoContent = true;
      },
      tryContinueLogicalSession() {
        window.__selfCheckContinuationCalls += 1;
        return !!window.__selfCheckContinueAccepted;
      }
    };
  }, bootstrap);

  await page.addScriptTag({ content: optionConflictsSource });
  await page.addScriptTag({ content: selfCheckSharedSource });
  if (bootstrap.selection === 'quiz') {
    await page.addScriptTag({ content: selectionSource });
  }
  await page.addScriptTag({ content: selfCheckModeSource });

  await page.evaluate(() => {
    window.LLFlashcards.Modes.SelfCheck.initialize();
    window.LLFlashcards.Modes.SelfCheck.runRound(window.__selfCheckCtx);
  });
}

async function expectQuizHeader(page, current, total) {
  const header = page.locator('#ll-tools-flashcard-header');
  const progress = header.getByRole('progressbar');
  await expect(progress).toBeVisible();
  await expect(progress).toHaveAttribute('aria-valuenow', String(current));
  await expect(progress).toHaveAttribute('aria-valuemax', String(total));
  await expect(header.locator('#ll-tools-category-display')).toBeVisible();
  await expect(header.locator('#ll-tools-category-display')).toHaveText('Family');
  await expect(header.locator('#ll-tools-repeat-flashcard')).toBeHidden();
  await expect(page.locator('.ll-study-check-header')).toHaveCount(0);
}

test('self-check groups words that share one image into a single review card', async ({ page }) => {
  await mountSelfCheckHarness(page);

  await expect(page.locator('.ll-study-check-face--front .ll-study-check-answer-count')).toHaveText('2 answers');
  await expectQuizHeader(page, 0, 2);

  await page.locator('[data-ll-check-choice="reveal"]').click();
  await expect(page.locator('.ll-study-check-flip-card')).toHaveClass(/is-flipped/);
  const comparison = page.locator('[data-ll-self-check-comparison]');
  await expect(comparison.locator('[data-ll-self-check-expected]')).toHaveText(['father', 'mother']);
  await expect(comparison.locator('[data-recording-type="isolation"]')).toHaveCount(2);
  await expect(page.locator('[data-recording-type="introduction"]')).toHaveCount(0);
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

test('self-check skips unreviewed isolation recordings and plays the matching reviewed reference', async ({ page }) => {
  const reviewUrl = 'https://audio.test/mother-reviewed-isolation.mp3';
  await mountSelfCheckHarness(page, {
    selection: 'quiz',
    referenceOverrides: {
      201: { url: reviewUrl, text: 'reviewed mother' },
      202: null,
      203: { url: 'https://audio.test/sister-isolation.mp3', text: ' ' }
    }
  });

  await expectQuizHeader(page, 0, 1);
  await expect(page.locator('.ll-study-check-answer-count')).toHaveCount(0);
  await page.locator('[data-ll-check-choice="reveal"]').click();
  const comparison = page.locator('[data-ll-self-check-comparison]');
  await expect(comparison.locator('[data-ll-self-check-expected]')).toHaveText('reviewed mother');
  const nativeAudio = comparison.locator('[data-recording-type="isolation"]');
  await expect(nativeAudio).toHaveCount(1);
  await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual([reviewUrl]);
  await nativeAudio.click();
  await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual([reviewUrl, reviewUrl]);
  await comparison.locator('..').getByRole('button', { name: 'I got it right' }).click();
  const attempted = await page.evaluate(() => Object.keys(window.LLFlashcards.State.quizResults.wordAttempts));
  expect(attempted).toEqual(['201']);
});

test('self-check leaves older cached words without review metadata out of the quiz', async ({ page }) => {
  await mountSelfCheckHarness(page, {
    selection: 'quiz',
    initialWordIds: [201, 202],
    referenceOverrides: { 201: null, 202: null }
  });
  await expect.poll(() => page.evaluate(() => window.__selfCheckNoContent)).toBe(true);
  await expect(page.locator('.ll-study-check-round')).toHaveCount(0);
  expect(await page.evaluate(() => window.__playedAudioUrls)).toEqual([]);
});

test('self-check continues bounded chunks without resetting scores or replaying a shared-image word', async ({ page }) => {
  await mountSelfCheckHarness(page, {
    initialWordIds: [201],
    initialTargetId: 201,
    logicalSessionTotal: 2,
    widgetActive: true
  });

  await expectQuizHeader(page, 0, 2);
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

  await expectQuizHeader(page, 1, 2);
  await expect(page.locator('.ll-study-check-face--back .ll-study-check-image img')).toHaveAttribute('alt', 'father');
  await page.locator('[data-ll-check-choice="reveal"]').click();
  await expect(page.locator('[data-ll-self-check-expected]')).toHaveText('father');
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


test('self-check shows an image translation during spoken recall and after revealing the answer', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 720 });
  await page.clock.install();
  await mountSelfCheckHarness(page, {
    initialWordIds: [201],
    optionType: 'image_text_translation',
    wordOverrides: { 201: { translation: 'Söktü' } },
    useRealUtil: true,
    recording: 'available',
    speechFeedback: { grade: 'right', similarity: 100, heard: 'mother' }
  });

  const front = page.locator('.ll-study-check-face--front');
  const back = page.locator('.ll-study-check-face--back');
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toBeVisible();
  const frontImage = front.locator('.ll-study-check-image img');
  const frontCaption = front.locator('.ll-study-check-image-caption');
  await expect(frontImage).toBeVisible();
  await expect(frontCaption).toBeVisible();
  await expect(frontCaption).toHaveText('Söktü');
  await expect(frontCaption).toHaveCSS('scrollbar-width', 'none');
  const imageBox = await frontImage.boundingBox();
  const captionBox = await frontCaption.boundingBox();
  expect(captionBox.y).toBeGreaterThanOrEqual(imageBox.y + imageBox.height - 1);
  expect(captionBox.x).toBeGreaterThanOrEqual(0);
  expect(captionBox.x + captionBox.width).toBeLessThanOrEqual(320);
  await expect(front.getByText('mother', { exact: true })).toHaveCount(0);
  await expect(page.locator('[data-ll-self-check-expected]')).toHaveCount(0);

  await finishSpokenAttempt(page, true);
  await expect(back).toHaveAttribute('aria-hidden', 'false');
  await expect(back.locator('.ll-study-check-image img')).toBeVisible();
  await expect(back.locator('.ll-study-check-image-caption')).toHaveText('Söktü');
  await expect(page.locator('[data-ll-self-check-expected]')).toHaveText('mother');
});

test('self-check shows each unique translation for a shared image when the quiz prompt uses both', async ({ page }) => {
  await mountSelfCheckHarness(page, {
    promptType: 'image_text_translation',
    useRealUtil: true,
    wordOverrides: {
      201: { translation: 'Anne' },
      202: { translation: 'Baba' },
      203: { image: 'https://images.test/family-photo.jpg?lltools-img=500', translation: 'Anne' }
    }
  });

  const front = page.locator('.ll-study-check-face--front');
  const frontCaption = front.locator('.ll-study-check-image-caption');
  await expect(front.locator('.ll-study-check-answer-count')).toHaveText('3 answers');
  await expect(frontCaption).toBeVisible();
  await expect(frontCaption).toContainText('Anne');
  await expect(frontCaption).toContainText('Baba');
  expect((await frontCaption.textContent()).match(/Anne/g)).toHaveLength(1);
  await expect(front.getByText(/mother|father|sister/)).toHaveCount(0);

  await page.locator('[data-ll-check-choice="reveal"]').click();
  const back = page.locator('.ll-study-check-face--back');
  await expect(back.locator('.ll-study-check-image-caption')).toHaveText(await frontCaption.textContent());
  await expect(page.locator('[data-ll-self-check-expected]')).toHaveText(['father', 'mother', 'sister']);
});

for (const options of [
  {
    title: 'self-check leaves translations off image-only prompts',
    optionType: 'image',
    wordOverrides: { 201: { translation: 'Anne' } }
  },
  {
    title: 'self-check leaves a translated image prompt uncaptioned when no translation is available',
    optionType: 'image_text_translation',
    wordOverrides: {}
  }
]) {
  test(options.title, async ({ page }) => {
    await mountSelfCheckHarness(page, { ...options, initialWordIds: [201], useRealUtil: true });
    const front = page.locator('.ll-study-check-face--front');
    await expect(front.locator('.ll-study-check-image img')).toBeVisible();
    await expect(front.locator('.ll-study-check-image-caption')).toHaveCount(0);
    await expect(front.getByText('mother', { exact: true })).toHaveCount(0);

    await page.locator('[data-ll-check-choice="reveal"]').click();
    await expect(page.locator('.ll-study-check-face--back .ll-study-check-image-caption')).toHaveCount(0);
    await expect(page.locator('[data-ll-self-check-expected]')).toHaveText('mother');
  });
}

async function finishSpokenAttempt(page, shouldRevealEarly) {
  const meter = page.locator('[data-ll-self-check-mic="recording"]');
  const countdown = page.locator('.ll-study-check-countdown');
  const remainingDots = countdown.locator('.ll-study-check-countdown-dot:not([hidden]):not(.is-spent)');
  await expect(meter).toBeVisible();
  await expect(countdown).toBeVisible();
  await expect(remainingDots).toHaveCount(7);
  const bars = meter.locator('.ll-study-check-recording-bar');
  await expect(bars).toHaveCount(7);
  await expect(page.locator('[data-ll-check-choice="record"], [data-ll-check-choice="stop"]')).toHaveCount(0);
  await expect(page.getByRole('button', { name: "I don't know it" })).toBeVisible();
  expect(await page.evaluate(() => window.__capture.requests)).toBe(1);

  await page.evaluate(() => { window.__mockSpeechLevel = 160; });
  await page.clock.runFor(280);
  await expect(meter).toBeVisible();
  expect(await bars.first().evaluate(bar => Number(bar.style.getPropertyValue('--ll-self-check-mic-level'))))
    .toBeGreaterThan(0.18);
  await page.evaluate(() => { window.__mockSpeechLevel = 128; });
  await page.clock.runFor(1200);
  const card = page.locator('.ll-study-check-flip-card');
  if (!shouldRevealEarly) {
    await expect(remainingDots).toHaveCount(6);
    await page.clock.runFor(3650);
    await expect(card).not.toHaveClass(/is-flipped/);
    await expect(remainingDots).toHaveCount(2);
    expect(await page.evaluate(() => window.__playedAudioUrls)).toEqual([]);
    await page.clock.runFor(2200);
  }
  await expect(card).toHaveClass(/is-flipped/);
  await expect(meter).toBeHidden();
  await expect(countdown).toBeHidden();
}

for (const speechFeedback of [
  null,
  { grade: 'right', similarity: 100, heard: 'mother' },
  { grade: 'close', similarity: 82, heard: 'mothxer' },
  { grade: 'wrong', similarity: 30, heard: 'moter' }
]) {
  const description = speechFeedback?.grade || 'no model';
  test('self-check saves the learner’s rating with ' + description, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 720 });
    await page.clock.install();
    await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'available', speechFeedback });
    const positive = speechFeedback?.grade === 'right' || speechFeedback?.grade === 'close';
    await finishSpokenAttempt(page, positive);

    const reviewAudio = positive ? [correctCueUrl, 'https://audio.test/mother-isolation.mp3'] : ['https://audio.test/mother-isolation.mp3'];
    await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual(reviewAudio);
    const comparison = page.locator('[data-ll-self-check-comparison]');
    const attempt = comparison.locator('[data-recording-type="attempt"]');
    const native = comparison.locator('[data-recording-type="isolation"]');
    await expect(attempt).toBeVisible();
    await expect(native).toBeVisible();
    await expect(comparison.locator('[data-recording-type="introduction"]')).toHaveCount(0);

    const expected = comparison.locator('[data-ll-self-check-expected]');
    const heard = comparison.locator('[data-ll-self-check-heard]');
    await expect(expected).toHaveText('mother');
    const attemptBounds = await attempt.boundingBox();
    const nativeBounds = await native.boundingBox();
    expect(attemptBounds.x + attemptBounds.width).toBeLessThanOrEqual(nativeBounds.x);
    expect((await expected.boundingBox()).y).toBeGreaterThanOrEqual(nativeBounds.y + nativeBounds.height);

    const actions = page.locator('.ll-study-check-actions > button');
    await expect(actions).toHaveText(['I got it wrong', 'I got close', 'I got it right']);
    const widths = await actions.evaluateAll(buttons => buttons.map(button => {
      const { top, left, right } = button.getBoundingClientRect();
      return { top, left, right };
    }));
    expect(Math.max(...widths.map(box => box.top)) - Math.min(...widths.map(box => box.top))).toBeLessThanOrEqual(1);
    expect(widths[0].left).toBeGreaterThanOrEqual(0);
    expect(widths[2].right).toBeLessThanOrEqual(320);

    const rating = speechFeedback?.grade === 'right' ? 'close' : 'right';
    const score = page.locator('[data-ll-self-check-score]');
    if (speechFeedback) {
      await expect(heard).toHaveText(speechFeedback.heard);
      expect((await heard.boundingBox()).y).toBeGreaterThanOrEqual(attemptBounds.y + attemptBounds.height);
      await expect(score).toBeVisible();
      await expect(score).toHaveAttribute('role', 'meter');
      await expect(score).toHaveAttribute('aria-valuenow', String(speechFeedback.similarity));
      await expect(score).toHaveAttribute('data-score-tone', speechFeedback.grade);
      await expect(score).toContainText(speechFeedback.similarity + '%');
      expect((await score.boundingBox()).y).toBeLessThan((await actions.first().boundingBox()).y);
      const [red, green, blue] = await score.locator('.ll-study-check-score-fill').evaluate(fill =>
        getComputedStyle(fill).backgroundColor.match(/\d+/g).map(Number)
      );
      if (speechFeedback.grade === 'right') {
        expect(green).toBeGreaterThan(Math.max(red, blue));
      } else if (speechFeedback.grade === 'close') {
        expect(Math.min(red, green)).toBeGreaterThan(blue + 60);
      } else {
        expect(red).toBeGreaterThan(Math.max(green, blue));
      }
      await expect(heard.locator('mark')).toHaveText(speechFeedback.grade === 'close' ? ['x'] : []);
      await expect(expected.locator('mark')).toHaveText(speechFeedback.grade === 'wrong' ? ['h'] : []);
    } else {
      await expect(score).toBeHidden();
    }
    await attempt.click();
    await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual([
      ...reviewAudio, expect.stringMatching(/^blob:/)
    ]);
    await native.click();
    await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual([
      ...reviewAudio, expect.stringMatching(/^blob:/), 'https://audio.test/mother-isolation.mp3'
    ]);
    expect(await page.evaluate(() => window.LLFlashcards.State.quizResults.wordAttempts)).toEqual({});
    await page.locator('[data-ll-check-choice="' + rating + '"]').click();
    const outcome = await page.evaluate(() => ({
      ...window.__capture,
      attempt: window.LLFlashcards.State.quizResults.wordAttempts['201']
    }));
    expect(outcome).toMatchObject({
      requests: 1,
      stoppedTracks: 1,
      activeRecorders: 0,
      activeMeters: 0,
      scoreCalls: [{ id: 201, categoryName: 'Family', size: 6 }],
      attempt: { seen: 1, clean: 1, hadWrong: rating === 'close' }
    });
  });
}

test('Self Check shows sheen while waiting for a multi-word transcript and similarity score', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 720 });
  await page.clock.install();
  await mountSelfCheckHarness(page, {
    initialWordIds: [201], recording: 'available', deferSpeechFeedback: true,
    referenceOverrides: { 201: { url: 'https://audio.test/mother-isolation.mp3', text: 'mother hên' } },
    speechFeedback: { grade: 'close', similarity: 92, heard: 'mother hen', expected: 'mother' }
  });
  await finishSpokenAttempt(page, false);

  const heard = page.locator('[data-ll-self-check-heard]');
  const expected = page.locator('[data-ll-self-check-expected]');
  const score = page.locator('[data-ll-self-check-score]');
  await expect(heard).toHaveAttribute('aria-busy', 'true');
  await expect(heard).toHaveCSS('animation-name', 'll-results-skeleton-shimmer');
  await expect(heard).toBeVisible();
  await expect(score).toBeVisible();
  await expect(score).toHaveAttribute('aria-hidden', 'true');
  await expect(score.locator('.ll-study-check-score-track')).toHaveCSS('animation-name', 'll-results-skeleton-shimmer');
  await expect(page.locator('[data-ll-check-choice="right"]')).toBeEnabled();
  await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual(['https://audio.test/mother-isolation.mp3']);

  await page.emulateMedia({ reducedMotion: 'reduce' });
  await expect(heard).toHaveCSS('animation-name', 'none');
  await expect(heard).toBeVisible();
  await page.evaluate(() => window.__finishSelfCheckScore());
  await expect(heard).not.toHaveAttribute('aria-busy', 'true');
  await expect(heard).toHaveText('mother hen');
  await expect(expected).toHaveText('mother hên');
  await expect(heard.locator('mark')).toHaveText(['e']);
  await expect(expected.locator('mark')).toHaveText(['ê']);
  await expect(score).not.toHaveAttribute('aria-hidden', 'true');
  await expect(score).toHaveText('92%');
  await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual([
    'https://audio.test/mother-isolation.mp3', correctCueUrl
  ]);
});

test('Self Check leaves manual audio alone when a positive score arrives late', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, {
    initialWordIds: [201], recording: 'available', deferSpeechFeedback: true,
    speechFeedback: { grade: 'right', similarity: 100, heard: 'mother' }
  });
  await finishSpokenAttempt(page, false);
  await page.locator('[data-recording-type="attempt"]').click();
  await page.evaluate(() => window.__finishSelfCheckScore());
  await expect(page.locator('[data-ll-self-check-score]')).toHaveText('100%');
  expect(await page.evaluate(() => window.__playedAudioUrls)).toEqual([
    'https://audio.test/mother-isolation.mp3', expect.stringMatching(/^blob:/)
  ]);
});

test('Self Check clears the sheen when transcription times out and ignores a late answer', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, {
    initialWordIds: [201], recording: 'available', deferSpeechFeedback: true,
    speechFeedback: { grade: 'right', similarity: 100, heard: 'mother' }
  });
  await finishSpokenAttempt(page, false);
  const heard = page.locator('[data-ll-self-check-heard]');
  const score = page.locator('[data-ll-self-check-score]');
  await expect(score).toBeVisible();
  await page.clock.runFor(1250);
  await expect(score).toBeHidden();
  await expect(heard).not.toHaveAttribute('aria-busy', 'true');
  await page.evaluate(() => window.__finishSelfCheckScore());
  await expect(score).toBeHidden();
  await expect(heard).toBeEmpty();
  await expect(page.locator('[data-ll-check-choice="right"]')).toBeEnabled();
});

test('self-check discards microphone capture and counts down before skipping', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'available' });
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toBeVisible();
  await page.locator('[data-ll-check-choice="idk"]').click();
  const countdown = page.locator('.ll-study-check-countdown');
  const remainingDots = countdown.locator('.ll-study-check-countdown-dot:not([hidden]):not(.is-spent)');
  await expect(countdown).toBeVisible();
  await expect(remainingDots).toHaveCount(3);
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    stoppedTracks: 0, activeRecorders: 0, activeMeters: 0, scoreCalls: []
  });
  await page.clock.runFor(1400);
  await expect(remainingDots).toHaveCount(2);
  expect(await page.evaluate(() => window.LLFlashcards.State.quizResults.wordAttempts)).toEqual({});
  await page.clock.runFor(1750);
  await expect(countdown).toBeHidden();
  await expect.poll(() => page.evaluate(() => window.LLFlashcards.State.quizResults.wordAttempts['201']))
    .toMatchObject({ seen: 1, clean: 0, hadWrong: true });
  const result = await page.evaluate(() => ({
    ...window.__capture, playback: window.__playedAudioUrls
  }));
  expect(result).toMatchObject({
    stoppedTracks: 1,
    activeRecorders: 0,
    activeMeters: 0,
    scoreCalls: [],
    playback: ['https://audio.test/mother-isolation.mp3']
  });
});

test('Self Check keeps one microphone across prompts without recording during playback or rating', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, {
    initialWordIds: [201, 203], recording: 'available', widgetActive: true,
    speechFeedback: { grade: 'right', similarity: 100, heard: 'mother' }
  });
  await finishSpokenAttempt(page, true);
  const meter = page.locator('[data-ll-self-check-mic="recording"]');
  const idle = await page.evaluate(() => ({
    ...window.__capture,
    track: window.__mockMicrophoneTrack.readyState,
    enabled: window.__mockMicrophoneTrack.enabled
  }));
  expect(idle).toMatchObject({
    requests: 1, stoppedTracks: 0, activeRecorders: 0, activeMeters: 0,
    recordersStarted: 1, scoreCalls: [{ id: 201 }], track: 'live', enabled: true
  });
  await page.clock.runFor(850);
  expect(await page.evaluate(() => window.__capture.meterReads)).toBe(idle.meterReads);

  await page.locator('[data-ll-check-choice="right"]').click();
  await page.evaluate(() => {
    window.__selfCheckTargetId = 203;
    window.LLFlashcards.Modes.SelfCheck.runRound(window.__selfCheckCtx);
  });
  await expect(meter).toBeVisible();
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 1, activeRecorders: 1, activeMeters: 1, recordersStarted: 2, stoppedTracks: 0
  });
  await page.evaluate(() => window.LLFlashcards.Modes.SelfCheck.stopActiveRound());
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 1, activeRecorders: 0, activeMeters: 0, stoppedTracks: 1,
    scoreCalls: [{ id: 201 }]
  });
});

test('Self Check shares pending permission when the learner skips to the next prompt', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, { initialWordIds: [201, 203], recording: 'pending', widgetActive: true });
  await expect(page.locator('[data-ll-self-check-mic="opening"]')).toBeVisible();
  await page.locator('[data-ll-check-choice="idk"]').click();
  await page.clock.runFor(3100);
  await expect.poll(() => page.evaluate(() => window.__startQuizRoundCalls)).toBe(1);
  await page.evaluate(() => {
    window.__selfCheckTargetId = 203;
    window.LLFlashcards.Modes.SelfCheck.runRound(window.__selfCheckCtx);
  });
  await expect(page.locator('[data-ll-self-check-mic="opening"]')).toBeVisible();
  expect(await page.evaluate(() => window.__capture)).toMatchObject({ requests: 1, recordersStarted: 0 });
  await page.evaluate(() => window.__grantSelfCheckMicrophone());
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toBeVisible();
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 1, recordersStarted: 1, activeRecorders: 1, stoppedTracks: 0, scoreCalls: []
  });
});

test('Self Check releases the microphone in the background and reconnects on return', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'available' });
  const meter = page.locator('[data-ll-self-check-mic="recording"]');
  await expect(meter).toBeVisible();
  const visibility = hidden => page.evaluate((value) => {
    Object.defineProperty(document, 'hidden', { configurable: true, value });
    document.dispatchEvent(new Event('visibilitychange'));
  }, hidden);
  await visibility(true);
  await expect(meter).toBeHidden();
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 1, stoppedTracks: 1, activeRecorders: 0, activeMeters: 0, scoreCalls: []
  });
  await visibility(false);
  await expect(meter).toBeVisible();
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 2, stoppedTracks: 1, activeRecorders: 1, activeMeters: 1, scoreCalls: []
  });
});

test('Self Check retries the current prompt if a device stays muted', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'available' });
  const meter = page.locator('[data-ll-self-check-mic="recording"]');
  await expect(meter).toBeVisible();
  const setMuted = muted => page.evaluate(value => {
    window.__mockMicrophoneTrack.muted = value;
    window.__mockMicrophoneTrack.dispatchEvent(new Event(value ? 'mute' : 'unmute'));
  }, muted);
  await setMuted(true);
  await page.clock.runFor(300);
  await setMuted(false);
  await page.clock.runFor(750);
  expect(await page.evaluate(() => window.__capture.requests)).toBe(1);
  await setMuted(true);
  await page.clock.runFor(1300);
  await expect(meter).toBeVisible();
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 2, stoppedTracks: 1, activeRecorders: 1, activeMeters: 1,
    recordersStarted: 2, scoreCalls: []
  });
});

test('Self Check replaces an ended microphone before recording the next prompt', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, {
    initialWordIds: [201, 203], recording: 'available', widgetActive: true,
    speechFeedback: { grade: 'right', similarity: 100, heard: 'mother' }
  });
  await finishSpokenAttempt(page, true);
  await page.locator('[data-ll-check-choice="right"]').click();
  await page.evaluate(() => {
    window.__mockMicrophoneTrack.readyState = 'ended';
    window.__mockMicrophoneTrack.dispatchEvent(new Event('ended'));
    window.__selfCheckTargetId = 203;
    window.LLFlashcards.Modes.SelfCheck.runRound(window.__selfCheckCtx);
  });
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toBeVisible();
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 2, activeRecorders: 1, activeMeters: 1, recordersStarted: 2
  });
});

test('Self Check releases a microphone granted after the quiz closes', async ({ page }) => {
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'pending' });
  await expect(page.locator('.ll-study-check-speech-status')).toHaveText('Opening microphone…');
  await page.evaluate(() => {
    window.LLFlashcards.Modes.SelfCheck.stopActiveRound();
    window.__grantSelfCheckMicrophone();
  });
  await expect.poll(() => page.evaluate(() => window.__capture.stoppedTracks)).toBe(1);
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toHaveCount(0);
  expect(await page.evaluate(() => window.__capture.scoreCalls)).toEqual([]);
  expect(await page.evaluate(() => window.__capture.recordersStarted)).toBe(0);
});

test('Self Check does not stop listening after a brief tap before a spoken answer', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, {
    initialWordIds: [201], recording: 'available',
    speechFeedback: { grade: 'right', similarity: 100, heard: 'mother' }
  });
  const meter = page.locator('[data-ll-self-check-mic="recording"]');
  await expect(meter).toBeVisible();
  await page.evaluate(() => { window.__mockSpeechLevel = 155; });
  await page.clock.runFor(85);
  await page.evaluate(() => { window.__mockSpeechLevel = 128; });
  await page.clock.runFor(1500);
  await expect(meter).toBeVisible();
  expect(await page.evaluate(() => window.__capture.scoreCalls)).toEqual([]);

  await page.evaluate(() => { window.__mockSpeechLevel = 134; });
  await page.clock.runFor(300);
  await page.evaluate(() => { window.__mockSpeechLevel = 128; });
  await page.clock.runFor(1300);
  await expect(page.locator('[data-ll-self-check-score]')).toHaveText('100%');
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 1, stoppedTracks: 0, activeRecorders: 0, activeMeters: 0, scoreCalls: [{ id: 201 }]
  });
});

test('Self Check retries a temporarily busy microphone once', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'retryable' });
  await expect(page.locator('[data-ll-self-check-mic="opening"]')).toBeVisible();
  await page.clock.runFor(350);
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toBeVisible();
  expect(await page.evaluate(() => window.__capture.requests)).toBe(2);
});

test('Self Check offers manual reveal if opening the microphone stalls', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'pending' });
  await page.clock.runFor(12300);
  await expect(page.locator('[data-ll-check-choice="reveal"]')).toBeVisible();
  await page.evaluate(() => window.__grantSelfCheckMicrophone());
  await expect.poll(() => page.evaluate(() => window.__capture.stoppedTracks)).toBe(1);
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toHaveCount(0);
  await expect(page.locator('.ll-study-check-countdown')).toBeHidden();
});

test('self-check supports self-rating after microphone access is denied', async ({ page }) => {
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'denied' });
  await expect(page.locator('.ll-study-check-speech-status')).toHaveText('Microphone unavailable');
  await expect(page.locator('.ll-study-check-countdown')).toBeHidden();
  await page.locator('[data-ll-check-choice="reveal"]').click();
  await page.locator('[data-ll-check-choice="right"]').click();
  expect(await page.evaluate(() => window.LLFlashcards.State.quizResults.wordAttempts['201']))
    .toMatchObject({ seen: 1, clean: 1, hadWrong: false });
});

test('self-check plays the answer and offers self-rating when the microphone hears only silence', async ({ page }) => {
  await page.clock.install();
  await mountSelfCheckHarness(page, { initialWordIds: [201], recording: 'available' });
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toBeVisible();
  const countdown = page.locator('.ll-study-check-countdown');
  await page.clock.runFor(4500);
  await expect(countdown).toBeVisible();
  await expect(page.locator('.ll-study-check-flip-card')).not.toHaveClass(/is-flipped/);
  await page.clock.runFor(2800);
  await expect(countdown).toBeHidden();
  await expect(page.locator('[data-ll-self-check-mic="recording"]')).toHaveCount(0);
  await expect(page.locator('.ll-study-check-flip-card')).toHaveClass(/is-flipped/);
  await expect(page.locator('.ll-study-check-speech-status')).toBeEmpty();
  await expect(page.locator('[data-ll-self-check-heard]')).toHaveText('—');
  await expect(page.locator('[data-ll-self-check-score]')).toHaveText('0%');
  await expect(page.locator('[data-ll-self-check-score]')).toHaveAttribute('aria-valuenow', '0');
  await expect(page.locator('[data-recording-type="attempt"]')).toBeVisible();
  await expect(page.locator('[data-recording-type="isolation"]')).toBeVisible();
  await expect(page.locator('.ll-study-check-actions > button')).toHaveCount(3);
  await expect.poll(() => page.evaluate(() => window.__playedAudioUrls)).toEqual(['https://audio.test/mother-isolation.mp3']);
  expect(await page.evaluate(() => window.__capture)).toMatchObject({
    requests: 1, stoppedTracks: 0, activeRecorders: 0, activeMeters: 0, scoreCalls: []
  });
});
