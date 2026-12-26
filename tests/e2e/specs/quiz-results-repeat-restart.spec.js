const { test, expect } = require('@playwright/test');
const fs = require('fs');
const http = require('node:http');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const stateSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/state.js'),
  'utf8'
);
const domSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/dom.js'),
  'utf8'
);
const mainSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/main.js'),
  'utf8'
);
const loaderSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/loader.js'),
  'utf8'
);

function fixtureImage(fill, label) {
  return `data:image/svg+xml,${encodeURIComponent(`
    <svg xmlns="http://www.w3.org/2000/svg" width="320" height="240" viewBox="0 0 320 240">
      <rect width="320" height="240" fill="${fill}"/>
      <text x="160" y="130" text-anchor="middle" font-family="Arial, sans-serif" font-size="48" font-weight="700" fill="#1d4d99">${label}</text>
    </svg>
  `)}`;
}

async function mountRestartHarness(page) {
  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-popup">
      <div id="ll-tools-flashcard-quiz-popup">
        <button id="ll-tools-close-flashcard" type="button"></button>
        <div id="ll-tools-flashcard-header"></div>
        <div id="ll-tools-learning-progress"></div>
        <div id="ll-tools-prompt"></div>
        <div id="ll-tools-flashcard-content"></div>
        <div id="ll-tools-flashcard"></div>
        <div id="quiz-results" style="display:none;">
          <h2 id="quiz-results-title"></h2>
          <p id="quiz-results-message" style="display:none;"></p>
          <p class="ll-quiz-results-score">
            <span id="correct-count">0</span> / <span id="total-questions">0</span>
          </p>
          <div id="quiz-mode-buttons" style="display:none;">
            <button id="restart-practice-mode" type="button"></button>
            <button id="restart-learning-mode" type="button"></button>
            <button id="restart-self-check-mode" type="button"></button>
            <button id="restart-gender-mode" type="button"></button>
            <button id="restart-listening-mode" type="button"></button>
          </div>
          <button id="restart-quiz" class="quiz-button" type="button" style="display:none;"></button>
        </div>
        <button id="ll-tools-repeat-flashcard" type="button"></button>
      </div>
    </div>
  `);

  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: stateSource });

  await page.evaluate(() => {
    window.__LLFlashcardsMainLoaded = false;
    window.llToolsFlashcardsData = {
      debug: false,
      firstCategoryName: 'Kitchen',
      imageSize: 'small',
      categories: [
        { id: 11, name: 'Kitchen', slug: 'kitchen', prompt_type: 'audio', option_type: 'image' }
      ],
      modeUi: {},
      isUserLoggedIn: false
    };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal' };

    window.LLFlashcards = window.LLFlashcards || {};
    window.LLFlashcards.Util = {
      randomlySort(items) {
        return Array.isArray(items) ? items.slice() : [];
      },
      promptTypeHasAudio(promptType) {
        return String(promptType || '').trim().toLowerCase() === 'audio';
      },
      promptTypeHasImage(promptType) {
        return String(promptType || '').trim().toLowerCase() === 'image';
      }
    };
    window.LLFlashcards.Dom = {
      clearRepeatButtonBinding() {},
      restoreHeaderUI() {},
      showLoading() {},
      hideLoading() { return Promise.resolve(); },
      hideLoadingImmediately() { return Promise.resolve(); },
      setRepeatButton() {},
      updateCategoryNameDisplay() {},
      enableRepeatButton() {},
      disableRepeatButton() {},
      bindRepeatButtonAudio() {},
      updateSimpleProgress() {},
      hideAutoplayBlockedOverlay() {}
    };
    window.LLFlashcards.Effects = {
      startConfetti() {}
    };
    window.LLFlashcards.Selection = {
      isLearningSupportedForCategories() { return true; },
      isGenderSupportedForCategories() { return true; },
      getCategoryConfig() {
        return { option_type: 'image', prompt_type: 'audio', learning_supported: true };
      },
      getCurrentDisplayMode() { return 'image'; },
      getTargetCategoryName() { return 'Kitchen'; },
      selectTargetWordAndCategory() { return null; }
    };
    window.LLFlashcards.Cards = {};
    window.LLFlashcards.Results = {
      hideResults() {}
    };
    window.LLFlashcards.StateMachine = {};
    window.LLFlashcards.Modes = {};

    window.FlashcardOptions = {
      initializeOptionsCount() {}
    };
    window.FlashcardLoader = {
      loadAudio() {},
      loadResourcesForCategory() {}
    };
    window.FlashcardAudio = {
      initializeAudio() {},
      getCorrectAudioURL() { return ''; },
      getWrongAudioURL() { return ''; },
      suspendPlayback() {},
      startNewSession() { return Promise.resolve(); },
      pauseAllAudio() {},
      setTargetAudioHasPlayed() {},
      setTargetWordAudio() {},
      getCurrentTargetAudio() { return null; },
      clearAutoplayBlock() {}
    };

    const state = window.LLFlashcards.State;
    state.currentFlowState = state.STATES.SHOWING_RESULTS;
    state.widgetActive = true;
    state.categoryNames = ['Kitchen'];
    state.initialCategoryNames = ['Kitchen'];
    state.wordsByCategory = {
      Kitchen: [
        { id: 501, title: 'Cup', audio: 'https://audio.test/cup.mp3', __categoryName: 'Kitchen' }
      ]
    };
    state.currentCategoryName = 'Kitchen';
    window.wordsByCategory = state.wordsByCategory;
    window.categoryNames = state.categoryNames;
    window.categoryRoundCount = state.categoryRoundCount;
  });

  await page.addScriptTag({ content: mainSource });
}

async function mountRenderedImageReadinessHarness(page, pageUrl = 'about:blank') {
  const goodImage = fixtureImage('#dcfce7', 'OK');
  const brokenImage = 'data:image/png;base64,this-is-not-a-valid-image';

  await page.goto(pageUrl);
  await page.setContent(`
    <div id="ll-tools-flashcard-popup">
      <div id="ll-tools-flashcard-quiz-popup">
        <button id="ll-tools-close-flashcard" type="button"></button>
        <div id="ll-tools-flashcard-header"></div>
        <div id="ll-tools-learning-progress"></div>
        <div id="ll-tools-prompt"></div>
        <div id="ll-tools-flashcard-content">
          <div id="ll-tools-flashcard"></div>
        </div>
        <div id="quiz-results"></div>
        <button id="ll-tools-repeat-flashcard" type="button"></button>
      </div>
    </div>
  `);

  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: stateSource });

  await page.evaluate((bootstrap) => {
    window.__LLFlashcardsMainLoaded = false;
    window.__shownWordIds = [];
    window.__loadImageCalls = [];
    window.__targetSelectionCalls = 0;
    window.__currentTarget = null;
    window.__targets = [
      { id: 501, title: 'Broken first image', image: bootstrap.brokenImage, __categoryName: 'Kitchen' },
      { id: 502, title: 'Loaded next image', image: bootstrap.goodImage, __categoryName: 'Kitchen' }
    ];

    window.llToolsFlashcardsData = {
      debug: false,
      firstCategoryName: 'Kitchen',
      imageSize: 'small',
      categories: [
        { id: 11, name: 'Kitchen', slug: 'kitchen', prompt_type: 'text_title', option_type: 'image' }
      ],
      modeUi: {},
      isUserLoggedIn: false
    };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', fastTransitions: true };

    window.LLFlashcards = window.LLFlashcards || {};
    window.LLFlashcards.Util = {
      randomlySort(items) {
        return Array.isArray(items) ? items.slice() : [];
      },
      promptTypeHasAudio(promptType) {
        const normalized = String(promptType || '').trim().toLowerCase();
        return normalized === 'audio' || normalized === 'audio_text_title' || normalized === 'audio_text_translation' || normalized === 'image_audio';
      },
      promptTypeHasImage(promptType) {
        const normalized = String(promptType || '').trim().toLowerCase();
        return normalized === 'image' || normalized === 'image_audio' || normalized === 'image_text_title' || normalized === 'image_text_translation';
      },
      promptTypeHasText(promptType) {
        return String(promptType || '').trim().toLowerCase() === 'text_title';
      },
      getPromptTextType(promptType) {
        return String(promptType || '').trim().toLowerCase() === 'text_title' ? 'text_title' : '';
      },
      optionTypeHasImage(optionType) {
        const normalized = String(optionType || '').trim().toLowerCase();
        return normalized === 'image' || normalized === 'image_text_translation';
      }
    };
    window.LLFlashcards.Dom = {
      clearRepeatButtonBinding() {},
      restoreHeaderUI() {},
      showLoading() {},
      hideLoading() { return Promise.resolve(); },
      hideLoadingImmediately() { return Promise.resolve(); },
      setRepeatButton() {},
      updateCategoryNameDisplay() {},
      enableRepeatButton() {},
      disableRepeatButton() {},
      bindRepeatButtonAudio() {},
      updateSimpleProgress() {},
      hideAutoplayBlockedOverlay() {}
    };
    window.LLFlashcards.Effects = { startConfetti() {} };
    window.LLFlashcards.Selection = {
      isLearningSupportedForCategories() { return true; },
      isGenderSupportedForCategories() { return false; },
      getCategoryConfig() {
        return { option_type: 'image', prompt_type: 'text_title', learning_supported: true };
      },
      getCurrentDisplayMode() { return 'image'; },
      getTargetCategoryName(word) {
        return (word && word.__categoryName) || 'Kitchen';
      },
      selectTargetWordAndCategory() {
        window.__targetSelectionCalls += 1;
        const next = window.__targets.length ? window.__targets.shift() : null;
        window.__currentTarget = next;
        return next;
      },
      fillQuizOptions(targetWord) {
        const $container = window.jQuery('#ll-tools-flashcard');
        $container.empty();
        [
          { id: targetWord.id, title: targetWord.title, image: targetWord.image },
          { id: 900, title: 'Distractor', image: bootstrap.goodImage }
        ].forEach((word) => {
          window.jQuery('<div class="flashcard-container ll-answer-option-image-card"></div>')
            .attr('data-word-id', String(word.id))
            .append(window.jQuery('<img class="quiz-image" alt="" aria-hidden="true">').attr('src', word.image))
            .appendTo($container);
        });
        return Promise.resolve({ ready: true, failedWordIds: [] });
      }
    };
    window.LLFlashcards.Cards = {};
    window.LLFlashcards.Results = {
      hideResults() {},
      showResults() {}
    };
    window.LLFlashcards.StateMachine = {};
    window.LLFlashcards.Modes = {};

    window.FlashcardOptions = {
      initializeOptionsCount() {},
      calculateNumberOfOptions() { return 2; },
      categoryOptionsCount: { Kitchen: 2 }
    };
    window.FlashcardLoader = {
      loadAudio() {},
      loadResourcesForCategory() {},
      loadResourcesForWord() {
        return Promise.resolve({ ready: true, audioReady: true, imageReady: true });
      },
      loadImage(url, opts) {
        window.__loadImageCalls.push({
          url: String(url || ''),
          forceRetry: !!(opts && opts.forceRetry)
        });
        return Promise.resolve({
          ready: !String(url || '').includes('this-is-not-a-valid-image'),
          url: String(url || '')
        });
      }
    };
    window.FlashcardAudio = {
      initializeAudio() {},
      getCorrectAudioURL() { return ''; },
      getWrongAudioURL() { return ''; },
      playFeedback(isCorrect, audioUrl, callback) {
        if (typeof callback === 'function') callback();
      },
      pauseAllAudio() {},
      setTargetAudioHasPlayed() {},
      setTargetWordAudio() {},
      getCurrentTargetAudio() { return null; }
    };

    const state = window.LLFlashcards.State;
    state.widgetActive = true;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.isFirstRound = false;
    state.categoryNames = ['Kitchen'];
    state.initialCategoryNames = ['Kitchen'];
    state.wordsByCategory = {
      Kitchen: window.__targets.slice()
    };
    state.currentCategoryName = 'Kitchen';
    state.currentCategory = state.wordsByCategory.Kitchen;
    window.wordsByCategory = state.wordsByCategory;
    window.categoryNames = state.categoryNames;
    window.categoryRoundCount = state.categoryRoundCount;
  }, { goodImage, brokenImage });

  await page.addScriptTag({ content: mainSource });

  await page.evaluate(() => {
    window.LLFlashcards.State.onStateChange((nextState) => {
      if (nextState === window.LLFlashcards.State.STATES.SHOWING_QUESTION && window.__currentTarget) {
        window.__shownWordIds.push(Number(window.__currentTarget.id) || 0);
      }
    });
  });
}

async function mountPracticeProgressHarness(page, options = {}) {
  const uniqueTargets = Array.isArray(options.targets) && options.targets.length
    ? options.targets
    : [
        { id: 501, title: 'Cup', __categoryName: 'Kitchen' },
        { id: 502, title: 'Plate', __categoryName: 'Kitchen' }
      ];
  const roundTargets = Array.isArray(options.roundTargets) && options.roundTargets.length
    ? options.roundTargets
    : uniqueTargets.slice();
  const categories = Array.isArray(options.categories) && options.categories.length
    ? options.categories
    : [
        { id: 11, name: 'Kitchen', slug: 'kitchen', prompt_type: 'image', option_type: 'text', word_count: uniqueTargets.length }
      ];
  const sessionWordIds = Array.isArray(options.sessionWordIds)
    ? options.sessionWordIds
    : [];
  const initialCategoryNames = Array.isArray(options.initialCategoryNames) && options.initialCategoryNames.length
    ? options.initialCategoryNames
    : categories.map((category) => String(category && category.name || '').trim()).filter(Boolean);
  const categoryNames = Array.isArray(options.categoryNames) && options.categoryNames.length
    ? options.categoryNames
    : initialCategoryNames.slice();
  const wordsByCategory = options.wordsByCategory && typeof options.wordsByCategory === 'object'
    ? options.wordsByCategory
    : {
        Kitchen: uniqueTargets.slice()
      };
  const currentCategoryName = String(options.currentCategoryName || categoryNames[0] || initialCategoryNames[0] || 'Kitchen');
  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-popup">
      <div id="ll-tools-flashcard-quiz-popup">
        <button id="ll-tools-close-flashcard" type="button"></button>
        <div id="ll-tools-flashcard-header"></div>
        <div id="ll-tools-learning-progress"></div>
        <div id="ll-tools-prompt"></div>
        <div id="ll-tools-flashcard-content"></div>
        <div id="ll-tools-flashcard"></div>
        <div id="quiz-results"></div>
        <button id="ll-tools-repeat-flashcard" type="button"></button>
      </div>
    </div>
  `);

  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: stateSource });

  await page.evaluate((bootstrap) => {
    window.__LLFlashcardsMainLoaded = false;
    window.__progressCalls = [];
    window.__progressDisplayRatios = [];
    window.__restoreHeaderOptions = [];
    window.__showResultsCount = 0;
    window.__currentTarget = null;
    window.__targets = bootstrap.roundTargets.slice();

    window.llToolsFlashcardsData = {
      debug: false,
      firstCategoryName: bootstrap.currentCategoryName,
      imageSize: 'small',
      categories: bootstrap.categories.slice(),
      sessionWordIds: bootstrap.sessionWordIds.slice(),
      session_word_ids: bootstrap.sessionWordIds.slice(),
      modeUi: {},
      isUserLoggedIn: false
    };
    window.llToolsStudyPrefs = { starredWordIds: [], starMode: 'normal', fastTransitions: true };

    window.LLFlashcards = window.LLFlashcards || {};
    window.LLFlashcards.Util = {
      randomlySort(items) {
        return Array.isArray(items) ? items.slice() : [];
      }
    };
    window.LLFlashcards.Dom = {
      clearRepeatButtonBinding() {},
      restoreHeaderUI(options) {
        window.__restoreHeaderOptions.push(Object.assign({}, options || {}));
      },
      showLoading() {},
      hideLoading() { return Promise.resolve(); },
      hideLoadingImmediately() { return Promise.resolve(); },
      setRepeatButton() {},
      updateCategoryNameDisplay() {},
      enableRepeatButton() {},
      disableRepeatButton() {},
      bindRepeatButtonAudio() {},
      hideAutoplayBlockedOverlay() {},
      updateSimpleProgress(currentCount, totalCount, progressOptions) {
        const total = Math.max(0, Number(totalCount) || 0);
        const current = Math.max(0, Number(currentCount) || 0);
        const clampedCurrent = total > 0 ? Math.min(total, current) : 0;
        const rawRatio = total > 0 ? (clampedCurrent / total) : 0;
        const minDisplayRatio = Number(progressOptions && progressOptions.minDisplayRatio);
        const displayRatio = Number.isFinite(minDisplayRatio)
          ? Math.max(rawRatio, Math.max(0, Math.min(1, minDisplayRatio)))
          : rawRatio;
        window.__progressCalls.push({
          current,
          total
        });
        window.__progressDisplayRatios.push(displayRatio);
      }
    };
    window.LLFlashcards.Effects = {
      startConfetti() {}
    };
    window.LLFlashcards.Selection = {
      isLearningSupportedForCategories() { return true; },
      isGenderSupportedForCategories() { return true; },
      getCategoryConfig() {
        return { option_type: 'text', prompt_type: 'image', learning_supported: true };
      },
      getCurrentDisplayMode() { return 'text'; },
      getTargetCategoryName(word) {
        return (word && word.__categoryName) || 'Kitchen';
      },
      selectTargetWordAndCategory() {
        const next = window.__targets.length ? window.__targets.shift() : null;
        window.__currentTarget = next;
        return next;
      },
      fillQuizOptions(targetWord) {
        const $container = window.jQuery('#ll-tools-flashcard');
        $container.empty();
        window.jQuery('<button class="flashcard-container wrong-card" type="button"></button>')
          .attr('data-word-id', `${targetWord.id}-wrong`)
          .appendTo($container);
        window.jQuery('<button class="flashcard-container correct-card" type="button"></button>')
          .attr('data-word-id', targetWord.id)
          .appendTo($container);
        return Promise.resolve({ ready: true });
      }
    };
    window.LLFlashcards.Cards = {};
    window.LLFlashcards.Results = {
      hideResults() {},
      showResults() {
        window.__showResultsCount += 1;
      }
    };
    window.LLFlashcards.StateMachine = {};
    window.LLFlashcards.Modes = {};

    window.FlashcardOptions = {
      initializeOptionsCount() {},
      calculateNumberOfOptions() { return 2; },
      categoryOptionsCount: { Kitchen: 2 }
    };
    window.FlashcardLoader = {
      loadAudio() {},
      loadResourcesForCategory() {},
      loadResourcesForWord() {
        return Promise.resolve({ ready: true, audioReady: true, imageReady: true });
      }
    };
    window.FlashcardAudio = {
      initializeAudio() {},
      getCorrectAudioURL() { return ''; },
      getWrongAudioURL() { return ''; },
      playFeedback(isCorrect, audioUrl, callback) {
        if (typeof callback === 'function') {
          callback();
        }
      },
      pauseAllAudio() {},
      setTargetAudioHasPlayed() {},
      setTargetWordAudio() {},
      getCurrentTargetAudio() { return null; }
    };

    const state = window.LLFlashcards.State;
    state.widgetActive = true;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.isFirstRound = false;
    state.categoryNames = bootstrap.categoryNames.slice();
    state.initialCategoryNames = bootstrap.initialCategoryNames.slice();
    state.wordsByCategory = bootstrap.wordsByCategory;
    state.currentCategoryName = bootstrap.currentCategoryName;
    state.currentCategory = state.wordsByCategory[bootstrap.currentCategoryName] || [];
    window.wordsByCategory = state.wordsByCategory;
    window.categoryNames = state.categoryNames;
    window.categoryRoundCount = state.categoryRoundCount;
  }, {
    roundTargets,
    categories,
    sessionWordIds,
    categoryNames,
    initialCategoryNames,
    wordsByCategory,
    currentCategoryName
  });

  await page.addScriptTag({ content: mainSource });
}

async function mountBoundedCategoryLabelHarness(page, options = {}) {
  const categoryDisplayOverride = String(options.categoryDisplayOverride || '');
  const pageErrors = [];
  page.on('pageerror', (error) => {
    pageErrors.push(String((error && error.message) || error || 'unknown page error'));
  });

  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-popup">
      <div id="ll-tools-flashcard-quiz-popup">
        <div id="ll-tools-flashcard-header">
          <div id="ll-tools-learning-progress"></div>
          <div id="ll-tools-category-stack" class="ll-tools-category-stack">
            <span id="ll-tools-category-display" class="ll-tools-category-display">Travel</span>
            <button id="ll-tools-repeat-flashcard" type="button" aria-label="Play"></button>
          </div>
        </div>
        <div id="ll-tools-flashcard-content"><div id="ll-tools-flashcard"></div></div>
      </div>
    </div>
    <div id="ll-tools-loading-animation" style="display:none;"></div>
    <div id="ll-tools-loading-status" hidden></div>
  `);
  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: stateSource });

  await page.evaluate((bootstrap) => {
    const noop = function () {};
    const travelWords = [
      { id: 1101, title: 'Ticket', __categoryName: 'Travel' },
      { id: 1102, title: 'Passport', __categoryName: 'Travel' }
    ];
    const animalWords = [
      { id: 2201, title: 'Cat', __categoryName: 'Animals' },
      { id: 2202, title: 'Dog', __categoryName: 'Animals' }
    ];

    window.__LLFlashcardsMainLoaded = false;
    window.llToolsFlashcardsData = {
      categories: [
        { id: 11, name: 'Travel', slug: 'travel', word_count: travelWords.length },
        { id: 22, name: 'Animals', slug: 'animals', word_count: animalWords.length }
      ],
      categoryDisplayOverride: bootstrap.categoryDisplayOverride,
      category_display_override: bootstrap.categoryDisplayOverride,
      sessionWordIds: animalWords.map((word) => word.id),
      session_word_ids: animalWords.map((word) => word.id),
      logicalSessionWordIds: travelWords.concat(animalWords).map((word) => word.id),
      logical_session_word_ids: travelWords.concat(animalWords).map((word) => word.id),
      logicalSessionTotal: travelWords.length + animalWords.length,
      logical_session_total: travelWords.length + animalWords.length,
      isUserLoggedIn: true,
      modeUi: {}
    };
    window.llToolsFlashcardsMessages = {};
    window.llToolsStudyPrefs = {
      starredWordIds: animalWords.map((word) => word.id),
      starred_word_ids: animalWords.map((word) => word.id),
      starMode: 'only',
      star_mode: 'only',
      fastTransitions: true
    };

    const state = window.LLFlashcards.State;
    state.widgetActive = true;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.isFirstRound = false;
    state.isLearningMode = false;
    state.isListeningMode = false;
    state.isGenderMode = false;
    state.isSelfCheckMode = false;
    state.wordsByCategory = { Travel: travelWords.slice() };
    state.currentCategoryName = 'Travel';
    state.currentCategory = state.wordsByCategory.Travel;
    state.initialCategoryNames = ['Travel'];
    state.categoryNames = ['Travel'];
    state.completedCategories = { Travel: true };
    state.categoryRoundCount = { Travel: 2 };
    state.categoryRepetitionQueues = { Travel: [] };
    state.currentCategoryRoundCount = 2;
    state.quizResults = { correctOnFirstTry: 0, incorrect: [], wordAttempts: {} };
    state.usedWordIDs = [];

    window.LLFlashcards.Util = {
      randomlySort(items) { return Array.isArray(items) ? items.slice() : []; },
      getCategoryDisplayLabel(name, fallback) { return String(name || fallback || ''); }
    };
    window.LLFlashcards.Effects = { startConfetti: noop };
    window.__boundedLabelRoundTarget = null;
    window.LLFlashcards.Selection = {
      getTargetCategoryName(word) {
        return String((word && word.__categoryName) || state.currentCategoryName || '');
      },
      selectTargetWordAndCategory() {
        return window.__boundedLabelRoundTarget;
      },
      getCategoryConfig() {
        return { option_type: 'text', prompt_type: 'image' };
      },
      getCurrentDisplayMode() { return 'text'; },
      fillQuizOptions(targetWord) {
        const container = window.jQuery('#ll-tools-flashcard').empty();
        window.jQuery('<button type="button" class="flashcard-container wrong-card"></button>')
          .attr('data-word-id', `${targetWord.id}-wrong`)
          .appendTo(container);
        window.jQuery('<button type="button" class="flashcard-container correct-card"></button>')
          .attr('data-word-id', targetWord.id)
          .appendTo(container);
        window.LLFlashcards.Dom.updateCategoryNameDisplay(targetWord.__categoryName);
        return Promise.resolve({ ready: true });
      }
    };
    window.LLFlashcards.Cards = {};
    window.LLFlashcards.Results = { hideResults: noop, showResults: noop };
    window.LLFlashcards.StateMachine = {};
    window.LLFlashcards.Modes = {};

    window.FlashcardLoader = {
      loadedCategories: [],
      loadAudio: noop,
      loadResourcesForWord() {
        return Promise.resolve({ ready: true, audioReady: true, imageReady: true });
      },
      consumeBoundedPreloadedCategoryData(names) {
        state.wordsByCategory.Animals = animalWords.slice();
        return Promise.resolve({
          success: true,
          categories: Array.isArray(names) ? names.slice() : [],
          sessionWordIds: animalWords.map((word) => word.id)
        });
      }
    };
    window.FlashcardAudio = {
      initializeAudio: noop,
      getCorrectAudioURL() { return ''; },
      getWrongAudioURL() { return ''; },
      playFeedback(_isCorrect, _audioUrl, callback) {
        if (typeof callback === 'function') { callback(); }
      },
      pauseAllAudio: noop,
      setTargetAudioHasPlayed: noop,
      setTargetWordAudio: noop,
      getCurrentTargetAudio() { return null; }
    };
    window.FlashcardOptions = { initializeOptionsCount: noop };
    window.wordsByCategory = state.wordsByCategory;
    window.categoryNames = state.categoryNames;
  }, { categoryDisplayOverride });

  await page.addScriptTag({ content: domSource });
  await page.addScriptTag({ content: mainSource });
  if (!await page.evaluate(() => !!(window.LLFlashcards && window.LLFlashcards.Main))) {
    throw new Error(`Flashcard main failed to initialize: ${pageErrors.join(' | ')}`);
  }
}

test('Practice repeat and restart request a new sample attempt', async ({ page }) => {
  await mountRestartHarness(page);
  await page.evaluate(() => {
    window.sampleAttempts = [];
    window.FlashcardLoader.beginQuizAttempt = (mode, options) => window.sampleAttempts.push({ mode, preserve: !!(options && options.preserveSample) });
    window.LLFlashcards.Main.switchMode('practice');
  });
  await expect.poll(() => page.evaluate(() => window.sampleAttempts.length)).toBe(1);
  await page.evaluate(() => window.LLFlashcards.Main.restartQuiz());
  expect(await page.evaluate(() => window.sampleAttempts)).toEqual([{mode:'practice',preserve:false},{mode:'practice',preserve:false}]);
});

test('Listen after a finished Practice session restarts the original lesson in listening mode', async ({ page }) => {
  await mountRestartHarness(page);
  await page.evaluate(() => {
    const { State, Selection, Main } = window.LLFlashcards;
    State.categoryNames = [];
    Selection.isListeningSupportedForCategories = names => names.includes('Kitchen');
    window.__attempts = [];
    window.FlashcardLoader.beginQuizAttempt = mode => window.__attempts.push([mode, State.categoryNames.slice()]);
    Main.switchMode('listening');
  });
  await expect.poll(() => page.evaluate(() => window.__attempts)).toEqual([['listening', ['Kitchen']]]);
});

test('switchMode keeps the popup session active after resetting state', async ({ page }) => {
  await mountRestartHarness(page);

  await page.evaluate(() => {
    window.LLFlashcards.Main.switchMode('practice');
  });

  await page.waitForTimeout(50);

  const state = await page.evaluate(() => {
    return {
      widgetActive: !!window.LLFlashcards.State.widgetActive,
      flowState: window.LLFlashcards.State.getState()
    };
  });

  expect(state.widgetActive).toBe(true);
  expect(['loading', 'quiz_ready']).toContain(state.flowState);
});

for (const outcome of ['resolve', 'reject']) {
  test(`late audio cleanup cannot reset a reopened quiz after a mode switch (${outcome})`, async ({ page }) => {
    await mountRestartHarness(page);
    const result = await page.evaluate(async (outcome) => {
      const { Main, State } = window.LLFlashcards;
      let finishSwitch;
      const pending = new Promise((resolve, reject) => {
        finishSwitch = outcome === 'resolve' ? resolve : () => reject(new Error('superseded audio cleanup'));
      });
      window.FlashcardAudio.startNewSession = () => pending;
      const modes = [];
      window.FlashcardLoader.beginQuizAttempt = mode => modes.push(mode);
      Main.switchMode('learning');
      window.FlashcardAudio.startNewSession = () => Promise.resolve();
      await Main.closeFlashcard();
      window.FlashcardLoader.loadResourcesForCategory = () => Promise.resolve({success: true});
      await Main.initFlashcardWidget(['Kitchen'], 'practice');
      const before = State.getState();
      finishSwitch();
      await pending.catch(() => {});
      return { modes, before, after: State.getState(), learning: State.isLearningMode };
    }, outcome);
    expect(result.before).toBe('loading');
    expect(result).toMatchObject({modes: ['practice'], after: result.before, learning: false});
  });
}

test('closing a pending quiz releases the serial category queue for a new lesson', async ({ page }) => {
  await mountRestartHarness(page);
  await page.addScriptTag({ content: loaderSource });
  await page.evaluate(() => {
    window.llToolsFlashcardsData.preloadTuning = {categoryAjaxSpacingMs: 0};
    window.llToolsFlashcardsData.categories.push({id: 12, name: 'Garden', prompt_type: 'text_title', option_type: 'text_title'});
    window.getCategoryDisplayMode = () => 'text_title';
    window.requests = [];
    window.jQuery.ajax = opts => {
      const deferred = window.jQuery.Deferred();
      const request = { name: opts.data.category, aborted: false };
      window.requests.push(request);
      return deferred.promise({
        abort() {
          request.aborted = true;
          opts.error(this, 'abort', 'abort');
          deferred.reject();
        }
      });
    };
    window.LLFlashcards.Main.initFlashcardWidget(['Kitchen'], 'practice');
  });
  await expect.poll(() => page.evaluate(() => window.requests.length)).toBe(1);
  await page.evaluate(async () => {
    const { Main } = window.LLFlashcards;
    window.queued = window.FlashcardLoader.loadResourcesForCategory('Old background lesson');
    await Main.closeFlashcard();
    Main.initFlashcardWidget(['Garden'], 'practice');
  });
  await expect.poll(() => page.evaluate(() => window.requests), {timeout: 2000}).toEqual([
    {name: 'Kitchen', aborted: true}, {name: 'Garden', aborted: false}
  ]);
  expect(await page.evaluate(() => window.queued)).toMatchObject({cancelled: true});
});

test('restart and immediate reopen both release the abort flag before initializing the next mode', async ({ page }) => {
  await mountRestartHarness(page);
  const result = await page.evaluate(async () => {
    const {Main, State, Modes} = window.LLFlashcards;
    const abortFlags = [];
    Modes.Practice = { initialize: () => abortFlags.push(State.abortAllOperations) };
    window.FlashcardLoader.loadResourcesForCategory = () => Promise.resolve({success: true});
    Main.restartQuiz();
    await Main.closeFlashcard();
    await Main.initFlashcardWidget(['Kitchen'], 'practice');
    return abortFlags;
  });
  expect(result).toEqual([false, false]);
});

test('mode switch cancels a bounded continuation before the replacement mode starts', async ({ page }) => {
  await mountRestartHarness(page);

  await page.evaluate(() => {
    window.__modeSwitchEvents = [];
    window.jQuery(document).on('lltools:flashcard-mode-switching.test', (_event, detail) => {
      window.__modeSwitchEvents.push(String((detail && detail.mode) || ''));
    });
    window.llToolsFlashcardsData.boundedSessionContinuation = () => Promise.resolve({ success: true });
    window.llToolsFlashcardsData.bounded_session_continuation = window.llToolsFlashcardsData.boundedSessionContinuation;
    window.LLFlashcards.Main.switchMode('practice');
  });

  await page.waitForTimeout(50);

  const result = await page.evaluate(() => ({
    hasCamelContinuation: typeof window.llToolsFlashcardsData.boundedSessionContinuation === 'function',
    hasSnakeContinuation: typeof window.llToolsFlashcardsData.bounded_session_continuation === 'function',
    events: window.__modeSwitchEvents.slice()
  }));
  expect(result).toEqual({
    hasCamelContinuation: false,
    hasSnakeContinuation: false,
    events: ['practice']
  });
});

test('mode switch fences late bounded continuation fulfillment and rejection from the replacement mode', async ({ page }) => {
  for (const staleOutcome of ['resolve', 'reject']) {
    await mountRestartHarness(page);

    await page.evaluate(() => {
      window.__staleContinuationSettle = null;
      window.__boundedAppendCalls = 0;
      window.FlashcardLoader.consumeBoundedPreloadedCategoryData = () => {
        window.__boundedAppendCalls += 1;
        return { success: true };
      };
      const staleContinuation = new Promise((resolve, reject) => {
        window.__staleContinuationSettle = { resolve, reject };
      });
      window.llToolsFlashcardsData.boundedSessionContinuation = () => staleContinuation;
      window.LLFlashcards.Main.tryContinueLogicalSession();
      window.LLFlashcards.Main.switchMode('practice');
    });

    await page.waitForTimeout(50);

    const replacementAccepted = await page.evaluate(() => {
      window.__replacementContinuationCalls = 0;
      window.__replacementContinuation = new Promise(() => {});
      window.llToolsFlashcardsData.boundedSessionContinuation = () => {
        window.__replacementContinuationCalls += 1;
        return window.__replacementContinuation;
      };
      return window.LLFlashcards.Main.tryContinueLogicalSession();
    });
    expect(replacementAccepted).toBe(true);
    await page.waitForFunction(() => window.__replacementContinuationCalls === 1);

    await page.evaluate((outcome) => {
      if (outcome === 'reject') {
        window.__staleContinuationSettle.reject(new Error('stale continuation failed'));
        return;
      }
      window.__staleContinuationSettle.resolve({ success: true });
    }, staleOutcome);
    await page.waitForTimeout(20);

    const acceptedAgain = await page.evaluate(() => window.LLFlashcards.Main.tryContinueLogicalSession());
    expect(acceptedAgain).toBe(true);
    await page.waitForTimeout(20);

    const state = await page.evaluate(() => {
      const results = document.getElementById('quiz-results');
      return {
        replacementCalls: window.__replacementContinuationCalls,
        boundedAppendCalls: window.__boundedAppendCalls,
        flowState: window.LLFlashcards.State.getState(),
        widgetActive: !!window.LLFlashcards.State.widgetActive,
        resultsVisible: window.getComputedStyle(results).display !== 'none',
        errorState: results.classList.contains('ll-tools-error-state')
      };
    });
    expect(state).toEqual({
      replacementCalls: 1,
      boundedAppendCalls: 0,
      flowState: 'loading',
      widgetActive: true,
      resultsVisible: false,
      errorState: false
    });
  }
});

test('armed bounded Gender plan bypasses a stale category support shell', async ({ page }) => {
  await mountRestartHarness(page);

  const result = await page.evaluate(async () => {
    window.__genderInitializeCalls = 0;
    window.LLFlashcards.Selection.isGenderSupportedForCategories = () => false;
    window.FlashcardLoader.loadResourcesForCategory = () => Promise.resolve({ success: true });
    window.LLFlashcards.Modes.Gender = {
      initialize() {
        window.__genderInitializeCalls += 1;
        return true;
      },
      selectTargetWord() { return null; },
      handleNoTarget() { return true; }
    };
    window.llToolsFlashcardsData.genderSessionPlan = {
      level: 1,
      word_ids: [501],
      launch_source: 'dashboard',
      reason_code: 'bounded_level_chunk'
    };
    window.llToolsFlashcardsData.genderSessionPlanArmed = true;
    window.llToolsFlashcardsData.gender_session_plan_armed = true;
    window.llToolsFlashcardsData.genderLaunchSource = 'dashboard';

    await window.LLFlashcards.Main.initFlashcardWidget(['Kitchen'], 'gender');
    return {
      isGenderMode: !!window.LLFlashcards.State.isGenderMode,
      isPracticeMode: !window.LLFlashcards.State.isLearningMode
        && !window.LLFlashcards.State.isListeningMode
        && !window.LLFlashcards.State.isGenderMode
        && !window.LLFlashcards.State.isSelfCheckMode,
      initializeCalls: window.__genderInitializeCalls
    };
  });

  expect(result).toEqual({
    isGenderMode: true,
    isPracticeMode: false,
    initializeCalls: 1
  });
});

test('restartQuiz keeps the popup session active after resetting state', async ({ page }) => {
  await mountRestartHarness(page);

  await page.evaluate(() => {
    window.LLFlashcards.Main.restartQuiz();
  });

  await page.waitForTimeout(50);

  const state = await page.evaluate(() => {
    return {
      widgetActive: !!window.LLFlashcards.State.widgetActive,
      flowState: window.LLFlashcards.State.getState()
    };
  });

  expect(state.widgetActive).toBe(true);
  expect(['loading', 'quiz_ready']).toContain(state.flowState);
});

test('bounded continuation error renders a localized retry state and clears it on Retry', async ({ page }) => {
  await mountRestartHarness(page);

  await page.evaluate(() => {
    window.llToolsFlashcardsMessages = {
      loadingError: 'Bir şeyler ters gitti',
      errorDetailsLabel: 'Hata ayrıntıları',
      sessionContinuationError: 'Lütfen tekrar deneyin.',
      noContentAvailable: 'Gösterilecek içerik yok.',
      retry: 'Yeniden Dene'
    };
    window.__continuationCalls = 0;
    // A media or startup Retry leaves this shared button disabled while loading.
    window.jQuery('#restart-quiz').prop('disabled', true).attr('aria-busy', 'true');
    window.__continuationAudio = { pauses: 0, suspended: false };
    window.FlashcardAudio.pauseAllAudio = () => { window.__continuationAudio.pauses += 1; };
    window.FlashcardAudio.suspendPlayback = () => { window.__continuationAudio.suspended = true; };
    window.__pendingRetry = new Promise(() => {});
    window.llToolsFlashcardsData.boundedSessionContinuation = () => {
      window.__continuationCalls += 1;
      return window.__continuationCalls === 1
        ? Promise.reject(new Error('server hot'))
        : window.__pendingRetry;
    };
    window.LLFlashcards.Main.tryContinueLogicalSession();
  });

  await page.waitForFunction(() => (
    window.__continuationCalls === 1
    && window.LLFlashcards.State.getState() === 'showing_results'
  ));

  const popup = page.locator('#ll-tools-flashcard-quiz-popup');
  const results = page.locator('#quiz-results');
  const retry = page.locator('#restart-quiz');
  await expect(results).toBeVisible();
  await expect(popup).toHaveClass(/ll-tools-error-state/);
  await expect(results).toHaveClass(/ll-tools-error-state/);
  await expect(page.locator('#quiz-results-title')).toHaveText('Bir şeyler ters gitti');
  await expect(page.locator('#quiz-results-message')).toHaveText('Hata ayrıntıları: Lütfen tekrar deneyin.');
  await expect(page.locator('#quiz-results-message')).not.toContainText('Gösterilecek içerik yok.');
  await expect(retry).toBeVisible();
  await expect(retry).toHaveText('Yeniden Dene');
  await expect(retry).toBeEnabled();
  await expect(retry).not.toHaveAttribute('aria-busy', 'true');
  await expect(page.locator('.ll-quiz-results-score')).toBeHidden();
  await expect(page.locator('#quiz-mode-buttons')).toBeHidden();
  await expect(page.locator('#ll-tools-learning-progress')).toBeHidden();
  await expect(page.locator('#ll-tools-mode-switcher-wrap, #ll-tools-mode-switcher, #ll-tools-mode-menu')).toHaveCount(0);

  await retry.click();
  await page.waitForFunction(() => (
    window.__continuationCalls === 2
    && window.LLFlashcards.State.getState() === 'loading'
  ));
  const audio = await page.evaluate(() => window.__continuationAudio);
  expect(audio.pauses).toBeGreaterThan(0);
  expect(audio.suspended).toBe(false);
  await expect(results).toBeHidden();
  await expect(popup).not.toHaveClass(/ll-tools-error-state/);
  await expect(results).not.toHaveClass(/ll-tools-error-state/);
});

test('Practice selection sees the next bounded batch until the final handoff commits', async ({ page }) => {
  await mountRestartHarness(page);
  await page.evaluate(() => {
    const { Main, Modes, State } = window.LLFlashcards;
    window.__practiceBatchStates = [];
    Modes.Practice = {
      selectTargetWord(context) {
        window.__practiceBatchStates.push(context?.hasLogicalSessionContinuation);
        return null;
      },
      handleNoTarget({ tryContinueLogicalSession }) {
        tryContinueLogicalSession();
        return true;
      }
    };
    window.llToolsFlashcardsData.boundedSessionContinuation = () => {
      delete window.llToolsFlashcardsData.boundedSessionContinuation;
      return Promise.resolve({ success: true });
    };
    State.forceTransitionTo(State.STATES.QUIZ_READY, 'Start bounded Practice selection');
    Main.runQuizRound();
  });
  await expect.poll(() => page.evaluate(() => window.__practiceBatchStates)).toEqual([true, false]);
});

test('practice progress reaches full on the actual last answer without inserting an extra replay', async ({ page }) => {
  await mountPracticeProgressHarness(page);

  const answerCurrentRound = async () => {
    await page.evaluate(() => {
      window.LLFlashcards.Main.onCorrectAnswer(
        window.__currentTarget,
        window.jQuery('.correct-card')
      );
    });
  };

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  let progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 0, total: 2 });

  await answerCurrentRound();
  await page.waitForFunction(() => window.__progressCalls.length >= 2);
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 1, total: 2 });

  await answerCurrentRound();
  await page.waitForFunction(() => window.__showResultsCount === 1);

  progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 2, total: 2 });

  const finalState = await page.evaluate(() => ({
    remainingTargets: window.__targets.length,
    flowState: window.LLFlashcards.State.getState()
  }));
  expect(finalState.remainingTargets).toBe(0);
  expect(finalState.flowState).toBe('showing_results');
});

test('practice round transitions preserve the visible progress bar', async ({ page }) => {
  await mountPracticeProgressHarness(page);

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  const restoreOptions = await page.evaluate(() => window.__restoreHeaderOptions.slice());
  expect(restoreOptions.at(-1)).toEqual({ preserveProgress: true });
});

test('bounded in-progress continuation keeps the displayed category until its next round', async ({ page }) => {
  await mountBoundedCategoryLabelHarness(page, {
    categoryDisplayOverride: 'In progress words'
  });

  const initialState = await page.evaluate(() => {
    const label = document.getElementById('ll-tools-category-display');
    label.textContent = 'Travel';
    return {
      category: window.LLFlashcards.State.currentCategoryName,
      label: label.textContent
    };
  });
  expect(initialState).toEqual({ category: 'Travel', label: 'Travel' });

  const continuation = await page.evaluate(async () => {
    const result = await window.LLFlashcards.Main.appendBoundedSelectionChunk(['Animals']);
    return {
      result,
      category: window.LLFlashcards.State.currentCategoryName,
      label: document.getElementById('ll-tools-category-display').textContent,
      sessionLabel: String(window.llToolsFlashcardsData.categoryDisplayOverride || '')
    };
  });

  expect(continuation.result).toEqual({
    success: true,
    categories: ['Animals'],
    sessionWordIds: [2201, 2202]
  });
  expect(continuation.category).toBe('Animals');
  expect(continuation.label).toBe('Travel');
  expect(continuation.sessionLabel).toBe('In progress words');
});

test('bounded starred continuation refreshes the actual category instead of retaining the prior round label', async ({ page }) => {
  await mountBoundedCategoryLabelHarness(page);

  await page.locator('#ll-tools-category-display').evaluate((element) => {
    element.textContent = 'Travel';
  });
  const continuation = await page.evaluate(async () => {
    const result = await window.LLFlashcards.Main.appendBoundedSelectionChunk(['Animals']);
    return {
      result,
      category: window.LLFlashcards.State.currentCategoryName,
      label: document.getElementById('ll-tools-category-display').textContent
    };
  });

  expect(continuation.result.success).toBeTruthy();
  expect(continuation.category).toBe('Animals');
  expect(continuation.label).toBe('Travel');

  await page.evaluate(() => {
    const state = window.LLFlashcards.State;
    window.__boundedLabelRoundTarget = state.wordsByCategory.Animals[0];
    state.forceTransitionTo(state.STATES.QUIZ_READY, 'Prepare category-label round guard');
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');
  await expect(page.locator('#ll-tools-category-display')).toHaveText('Animals');
});

for (const viewport of [
  { name: 'portrait', width: 390, height: 844 },
  { name: 'wrapped portrait label', width: 320, height: 700, wraps: true },
  { name: 'landscape', width: 844, height: 390 }
]) {
  test(`a bounded Practice round clears the category label without moving the replay button (${viewport.name})`, async ({ page }) => {
    await page.setViewportSize({ width: viewport.width, height: viewport.height });
    await mountBoundedCategoryLabelHarness(page, { categoryDisplayOverride: 'Hard words' });
    for (const stylesheet of ['base', 'mode-learning']) {
      await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/flashcard', stylesheet + '.css') });
    }
    const suffix = viewport.wraps ? ' – Günlük yaşamda sık karşılaşılan durumlar' : '';
    const previousCategory = 'Sorunlar' + suffix;
    const nextCategory = 'Sorular' + suffix;
    await page.evaluate(async ({ previousCategory, nextCategory }) => {
      document.body.classList.add('ll-tools-flashcard-open');
      const popup = document.getElementById('ll-tools-flashcard-quiz-popup');
      popup.classList.add('ll-practice-layout');
      popup.dataset.llActiveQuizMode = 'practice';
      const api = window.LLFlashcards;
      const fainting = { id: 81747, title: 'She fainted', __categoryName: previousCategory };
      const question = { id: 15535, title: 'A question', __categoryName: nextCategory };
      api.State.wordsByCategory = { [previousCategory]: [fainting] };
      api.State.currentCategoryName = previousCategory;
      api.State.currentCategory = [fainting];
      api.State.initialCategoryNames = [previousCategory];
      api.State.categoryNames = [previousCategory];
      api.State.currentPromptType = 'audio';
      api.Selection.getCategoryConfig = () => ({ option_type: 'text', prompt_type: 'audio' });
      api.Dom.restoreHeaderUI({ preserveProgress: true });
      api.Dom.updateSimpleProgress(1, 4);
      api.Dom.updateCategoryNameDisplay(previousCategory);
      await api.Selection.fillQuizOptions(fainting);

      window.FlashcardLoader.consumeBoundedPreloadedCategoryData = async () => {
        api.State.wordsByCategory[nextCategory] = [question];
        return { success: true };
      };
      window.__boundedLabelRoundTarget = question;
      window.FlashcardLoader.loadResourcesForWord = () => new Promise((resolve) => {
        window.__releaseTargetPreload = () => resolve({ ready: true });
      });
    }, { previousCategory, nextCategory });

    const category = page.locator('#ll-tools-category-display');
    const nextLabel = page.getByText(nextCategory, { exact: true });
    const previousChoice = page.locator('.correct-card[data-word-id="81747"]');
    const nextChoice = page.locator('.correct-card[data-word-id="15535"]');
    const repeatButton = page.locator('#ll-tools-repeat-flashcard');
    await expect(previousChoice).toBeVisible();
    await expect(category).toHaveText(previousCategory);
    await expect(repeatButton).toBeVisible();
    if (viewport.wraps) {
      expect(await category.evaluate(label => label.offsetHeight / parseFloat(getComputedStyle(label).lineHeight))).toBeGreaterThan(1);
    }
    const replayPosition = await repeatButton.boundingBox();
    const expectReplayPosition = async () => {
      const position = await repeatButton.boundingBox();
      expect(position.y).toBeCloseTo(replayPosition.y, 1);
      expect(position.x).toBeCloseTo(replayPosition.x, 1);
    };

    await page.evaluate(name => window.LLFlashcards.Main.appendBoundedSelectionChunk([name]), nextCategory);
    await expect(previousChoice).toBeVisible();
    await expect(nextLabel).toBeHidden();

    await page.evaluate(() => window.LLFlashcards.Main.runQuizRound());
    await page.waitForFunction(() => typeof window.__releaseTargetPreload === 'function');
    await expect(nextChoice).toHaveCount(0);
    await expect(category).toHaveText('');
    await expect(category).toBeHidden();
    await expectReplayPosition();
    await page.evaluate(() => window.LLFlashcards.Dom.restoreHeaderUI({ preserveProgress: true }));
    await expect(category).toHaveText('');
    await expect(category).toBeHidden();
    await expectReplayPosition();

    await page.evaluate(() => window.__releaseTargetPreload());
    await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');
    await expect(nextChoice).toBeVisible();
    await expect(previousChoice).toHaveCount(0);
    await expect(category).toBeVisible();
    await expect(category).toHaveText(nextCategory);
    const nextReplayPosition = await repeatButton.boundingBox();
    await page.evaluate(name => window.LLFlashcards.Dom.updateCategoryNameDisplay(name, { hasMixedCategoryOptions: true }), nextCategory);
    await expect(category).toHaveText('');
    await expect(category).toBeHidden();
    const mixedReplayPosition = await repeatButton.boundingBox();
    expect(mixedReplayPosition.y).toBeCloseTo(nextReplayPosition.y, 1);
    expect(mixedReplayPosition.x).toBeCloseTo(nextReplayPosition.x, 1);
  });
}

for (const hasMixedCategoryOptions of [false, true]) {
  test(`learning conceals the pending target category before ${hasMixedCategoryOptions ? 'mixed' : 'same-category'} choices finish loading`, async ({ page }) => {
    await mountBoundedCategoryLabelHarness(page, { categoryDisplayOverride: 'Hard words' });

    await page.evaluate((mixed) => {
      const api = window.LLFlashcards;
      api.State.isLearningMode = true;
      api.State.categoryNames = ['Travel', 'Animals'];
      window.__boundedLabelRoundTarget = {
        id: 2201, title: 'Cat', __categoryName: 'Animals'
      };
      window.__targetPreloadStarted = false;
      window.FlashcardLoader.loadResourcesForWord = () => {
        window.__targetPreloadStarted = true;
        return new Promise((resolve) => {
          window.__releaseTargetPreload = () => resolve({ ready: true });
        });
      };
      const fillOptions = api.Selection.fillQuizOptions;
      api.Selection.fillQuizOptions = (target) => {
        const result = fillOptions(target);
        // The selection regression exercises actual choice detection. Here the
        // real Main + Dom own visibility throughout a deliberately held preload.
        api.Dom.updateCategoryNameDisplay('Animals', { hasMixedCategoryOptions: mixed });
        return result;
      };
      api.Main.runQuizRound();
    }, hasMixedCategoryOptions);

    await expect.poll(() => page.evaluate(() => window.__targetPreloadStarted)).toBe(true);
    await expect(page.locator('#ll-tools-category-display')).toBeHidden();
    await expect(page.locator('#ll-tools-category-display')).toHaveText('');
    await page.evaluate(() => window.LLFlashcards.Dom.restoreHeaderUI());
    await expect(page.locator('#ll-tools-category-display')).toBeHidden();

    await page.evaluate(() => window.__releaseTargetPreload());
    await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');
    if (hasMixedCategoryOptions) {
      await expect(page.locator('#ll-tools-category-display')).toBeHidden();
    } else {
      await expect(page.locator('#ll-tools-category-display')).toBeVisible();
      await expect(page.locator('#ll-tools-category-display')).toHaveText('Animals');
    }
  });
}

test('learning keeps the introduction category visible before handing off introduction cards', async ({ page }) => {
  await mountBoundedCategoryLabelHarness(page);
  await page.evaluate(() => {
    const api = window.LLFlashcards;
    api.State.isLearningMode = true;
    api.State.categoryNames = ['Travel', 'Animals'];
    api.Modes.Learning = {
      selectTargetWord() {
        return [{ id: 2201, title: 'Cat', __categoryName: 'Animals' }];
      },
      handlePostSelection(target) {
        window.__introductionSelected = Array.isArray(target);
        return true;
      }
    };
    api.Main.runQuizRound();
  });
  expect(await page.evaluate(() => window.__introductionSelected)).toBe(true);
  await expect(page.locator('#ll-tools-category-display')).toBeVisible();
  await expect(page.locator('#ll-tools-category-display')).toHaveText('Animals');
});

test('bounded listening continuation is accepted and delegated to the active listening sequence', async ({ page }) => {
  await mountBoundedCategoryLabelHarness(page, {
    categoryDisplayOverride: 'In progress words'
  });

  const continuation = await page.evaluate(async () => {
    const state = window.LLFlashcards.State;
    state.isListeningMode = true;
    state.isLearningMode = false;
    state.isGenderMode = false;
    state.isSelfCheckMode = false;
    window.__listeningAppendCalls = [];
    window.LLFlashcards.Modes.Listening = {
      appendBoundedSelectionChunk(categoryNames) {
        window.__listeningAppendCalls.push(Array.isArray(categoryNames) ? categoryNames.slice() : []);
        return true;
      }
    };

    const result = await window.LLFlashcards.Main.appendBoundedSelectionChunk(['Animals']);
    return {
      result,
      appendCalls: window.__listeningAppendCalls.slice(),
      currentCategory: state.currentCategoryName,
      totalWordCount: state.totalWordCount
    };
  });

  expect(continuation.result).toEqual({
    success: true,
    categories: ['Animals'],
    sessionWordIds: [2201, 2202]
  });
  expect(continuation.appendCalls).toEqual([['Animals']]);
  expect(continuation.currentCategory).toBe('Animals');
  expect(continuation.totalWordCount).toBe(4);
});

test('header restoration leaves practice progress visible when requested', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-quiz-popup"></div>
    <div id="ll-tools-flashcard-content"></div>
    <div id="ll-tools-flashcard-header"></div>
    <div id="ll-tools-learning-progress"></div>
    <div id="ll-tools-category-stack"></div>
    <div id="ll-tools-category-display"></div>
    <button id="ll-tools-repeat-flashcard" type="button"></button>
  `);
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(() => {
    window.LLFlashcards = {
      State: { isSelfCheckMode: false },
      Util: {}
    };
    window.llToolsFlashcardsData = {};
  });
  await page.addScriptTag({ content: domSource });

  const display = await page.evaluate(() => {
    const progress = document.getElementById('ll-tools-learning-progress');
    window.llToolsFlashcardsMessages = { progressCount: '%1$d / %2$d' };
    window.LLFlashcards.Dom.updateSimpleProgress(1, 3);
    window.LLFlashcards.Dom.restoreHeaderUI({ preserveProgress: true });
    return window.getComputedStyle(progress).display;
  });

  expect(display).not.toBe('none');
  const bar = page.getByRole('progressbar');
  await expect(bar).toHaveAttribute('aria-valuetext', '1 / 3');
  await page.evaluate(() => {
    window.llToolsFlashcardsMessages.progressCount = '%2$d öğeden %1$d tanesi';
    window.LLFlashcards.Dom.updateSimpleProgress(2, 3);
  });
  await expect(bar).toHaveAttribute('aria-valuetext', '3 öğeden 2 tanesi');
});

test('practice progress reopens a completed word while its wrong-answer replay is pending', async ({ page }) => {
  const cup = { id: 501, title: 'Cup', __categoryName: 'Kitchen' };
  const plate = { id: 502, title: 'Plate', __categoryName: 'Kitchen' };

  await mountPracticeProgressHarness(page, {
    targets: [cup, plate],
    roundTargets: [cup, plate, cup, cup]
  });

  const answerCurrentRound = async () => {
    await page.evaluate(() => {
      window.LLFlashcards.Main.onCorrectAnswer(
        window.__currentTarget,
        window.jQuery('.correct-card')
      );
    });
  };

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  await answerCurrentRound();
  await page.waitForFunction(() => window.__currentTarget && window.__currentTarget.id === 502);

  await answerCurrentRound();
  await page.waitForFunction(() => window.__currentTarget && window.__currentTarget.id === 501);

  let progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  let displayRatios = await page.evaluate(() => window.__progressDisplayRatios.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 2, total: 2 });
  expect(displayRatios.at(-1)).toBe(1);

  await page.evaluate(() => {
    window.LLFlashcards.Main.onWrongAnswer(
      window.__currentTarget,
      0,
      window.jQuery('.wrong-card')
    );
  });
  await page.waitForFunction(() => window.__progressCalls.at(-1).current === 1);

  progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  displayRatios = await page.evaluate(() => window.__progressDisplayRatios.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 1, total: 2 });
  expect(displayRatios.at(-1)).toBe(0.5);

  await answerCurrentRound();
  await page.waitForFunction(() => window.__currentTarget && window.__currentTarget.id === 501 && window.__targets.length === 0);

  progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  displayRatios = await page.evaluate(() => window.__progressDisplayRatios.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 1, total: 2 });
  expect(displayRatios.at(-1)).toBe(0.5);

  await answerCurrentRound();
  await page.waitForFunction(() => window.__progressCalls.at(-1).current === 2);

  progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  displayRatios = await page.evaluate(() => window.__progressDisplayRatios.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 2, total: 2 });
  expect(displayRatios.at(-1)).toBe(1);
});

test('practice progress waits for a clean replay round after a wrong guess', async ({ page }) => {
  const cup = { id: 501, title: 'Cup', __categoryName: 'Kitchen' };
  const plate = { id: 502, title: 'Plate', __categoryName: 'Kitchen' };

  await mountPracticeProgressHarness(page, {
    targets: [cup, plate],
    roundTargets: [cup, cup, plate]
  });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  await page.evaluate(() => {
    window.LLFlashcards.Main.onWrongAnswer(
      window.__currentTarget,
      0,
      window.jQuery('.wrong-card')
    );
  });
  await page.waitForTimeout(30);

  let progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 0, total: 2 });

  await page.evaluate(() => {
    window.LLFlashcards.Main.onCorrectAnswer(
      window.__currentTarget,
      window.jQuery('.correct-card')
    );
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 0, total: 2 });

  await page.evaluate(() => {
    window.LLFlashcards.Main.onCorrectAnswer(
      window.__currentTarget,
      window.jQuery('.correct-card')
    );
  });
  await page.waitForFunction(() => window.__progressCalls.length >= 4);

  progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 1, total: 2 });
});

test('practice progress prefers exact session word totals while later categories are still unloaded', async ({ page }) => {
  await mountPracticeProgressHarness(page, {
    targets: [
      { id: 501, title: 'Cup', __categoryName: 'Kitchen' },
      { id: 502, title: 'Plate', __categoryName: 'Kitchen' },
      { id: 601, title: 'Rose', __categoryName: 'Garden' },
      { id: 602, title: 'Leaf', __categoryName: 'Garden' }
    ],
    categories: [
      { id: 11, name: 'Kitchen', slug: 'kitchen', prompt_type: 'image', option_type: 'text', word_count: 20 },
      { id: 12, name: 'Garden', slug: 'garden', prompt_type: 'image', option_type: 'text', word_count: 20 }
    ],
    sessionWordIds: [501, 502, 601, 602],
    categoryNames: ['Kitchen', 'Garden'],
    initialCategoryNames: ['Kitchen', 'Garden'],
    currentCategoryName: 'Kitchen',
    wordsByCategory: {
      Kitchen: [
        { id: 501, title: 'Cup', __categoryName: 'Kitchen' },
        { id: 502, title: 'Plate', __categoryName: 'Kitchen' }
      ]
    }
  });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  let progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 0, total: 4 });

  await page.evaluate(() => {
    window.LLFlashcards.Main.onCorrectAnswer(
      window.__currentTarget,
      window.jQuery('.correct-card')
    );
  });
  await page.waitForFunction(() => window.__progressCalls.length >= 2);

  progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 1, total: 4 });
});

test('practice progress falls back to configured category counts before other categories finish loading', async ({ page }) => {
  await mountPracticeProgressHarness(page, {
    targets: [
      { id: 501, title: 'Cup', __categoryName: 'Kitchen' },
      { id: 502, title: 'Plate', __categoryName: 'Kitchen' },
      { id: 601, title: 'Rose', __categoryName: 'Garden' },
      { id: 602, title: 'Leaf', __categoryName: 'Garden' }
    ],
    categories: [
      { id: 11, name: 'Kitchen', slug: 'kitchen', prompt_type: 'image', option_type: 'text', word_count: 2 },
      { id: 12, name: 'Garden', slug: 'garden', prompt_type: 'image', option_type: 'text', word_count: 2 }
    ],
    categoryNames: ['Kitchen', 'Garden'],
    initialCategoryNames: ['Kitchen', 'Garden'],
    currentCategoryName: 'Kitchen',
    wordsByCategory: {
      Kitchen: [
        { id: 501, title: 'Cup', __categoryName: 'Kitchen' },
        { id: 502, title: 'Plate', __categoryName: 'Kitchen' }
      ]
    }
  });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  const progressCalls = await page.evaluate(() => window.__progressCalls.slice());
  expect(progressCalls.at(-1)).toEqual({ current: 0, total: 4 });
});

for (const preserveWordOrder of [false, true]) {
  test(`practice progress uses all 12 loaded words instead of the five-word launch threshold (${preserveWordOrder ? 'ordered' : 'random'})`, async ({ page }) => {
    const targets = Array.from({ length: 12 }, (_, index) => ({
      id: 501 + index,
      title: `Word ${index + 1}`,
      __categoryName: 'Kitchen'
    }));
    await mountPracticeProgressHarness(page, {
      targets,
      categories: [
        { id: 11, name: 'Kitchen', slug: 'kitchen', prompt_type: 'image', option_type: 'text', word_count: 5 }
      ]
    });
    await page.addScriptTag({ content: loaderSource });
    await page.evaluate(async ({ targets, preserveWordOrder }) => {
      Object.assign(window.llToolsFlashcardsData, {
        runtimeMode: 'offline',
        wordset: 'progress-fixture',
        wordsetFallback: false,
        preserveWordOrder,
        orderedWordIds: preserveWordOrder ? targets.map((word) => word.id) : [],
        offlineCategoryData: { Kitchen: targets }
      });
      await window.FlashcardLoader.loadResourcesForCategory('Kitchen', null, { skipCategoryPreload: true });
      window.llToolsFlashcardsData.runtimeMode = 'wp';
      window.LLFlashcards.Main.runQuizRound();
    }, { targets, preserveWordOrder });
    await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

    expect(await page.evaluate(() => window.__progressCalls.at(-1))).toEqual({ current: 0, total: 12 });
    for (let answered = 1; answered <= targets.length; answered += 1) {
      await page.evaluate(() => {
        window.LLFlashcards.Main.onCorrectAnswer(window.__currentTarget, window.jQuery('.correct-card'));
      });
      await expect.poll(() => page.evaluate(() => window.__progressCalls.at(-1))).toEqual({ current: answered, total: 12 });
      expect(await page.evaluate(() => window.__progressDisplayRatios.at(-1))).toBeCloseTo(answered / 12);
      if (answered < targets.length) {
        await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');
      }
    }
    await page.waitForFunction(() => window.__showResultsCount === 1);
  });
}

test('unready target media retains the round and resumes when the picture loads after Retry', async ({ page }) => {
  await mountRenderedImageReadinessHarness(page);

  await page.evaluate(() => {
    window.jQuery('#quiz-results').html('<h2 id="quiz-results-title"></h2><p id="quiz-results-message"></p><button id="restart-quiz"></button>');
    window.llToolsFlashcardsMessages = { retry: 'Yeniden Dene', sessionContinuationError: 'Lütfen yeniden deneyin.' };
    window.LLFlashcards.State.quizResults.correctOnFirstTry = 3;
    window.LLFlashcards.Main.runQuizRound();
  });

  const retry = page.locator('#restart-quiz');
  await expect(retry).toBeVisible();
  await expect(retry).toHaveText('Yeniden Dene');
  const before = await page.evaluate(() => ({
    selected: window.__targetSelectionCalls,
    shown: window.__shownWordIds.slice(),
    wordIds: window.LLFlashcards.State.wordsByCategory.Kitchen.map(word => word.id),
    correct: window.LLFlashcards.State.quizResults.correctOnFirstTry
  }));
  expect(before).toEqual({ selected: 1, shown: [], wordIds: [501, 502], correct: 3 });

  // A failed explicit retry must also retain the question and session membership.
  await retry.click();
  await expect(retry).toBeVisible();
  expect(await page.evaluate(() => window.__targetSelectionCalls)).toBe(1);
  await page.evaluate(() => {
    window.__originalCards = Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'));
    const image = document.querySelector('#ll-tools-flashcard img');
    image.src = document.querySelectorAll('#ll-tools-flashcard img')[1].src;
  });
  await page.waitForFunction(() => window.__shownWordIds.includes(501));
  await expect(retry).toBeHidden();

  const result = await page.evaluate(() => {
    const images = Array.from(document.querySelectorAll('#ll-tools-flashcard img'));
    return {
      shownWordIds: window.__shownWordIds.slice(),
      loadImageCalls: window.__loadImageCalls.slice(),
      currentTargetId: window.__currentTarget ? Number(window.__currentTarget.id) : 0,
      sameCards: window.__originalCards.every((card, index) => card === document.querySelectorAll('#ll-tools-flashcard .flashcard-container')[index]),
      correct: window.LLFlashcards.State.quizResults.correctOnFirstTry,
      wordIds: window.LLFlashcards.State.wordsByCategory.Kitchen.map(word => word.id),
      imageStates: images.map((img) => ({
        complete: img.complete,
        naturalWidth: img.naturalWidth,
        src: img.getAttribute('src') || ''
      }))
    };
  });

  expect(result.shownWordIds).toEqual([501]);
  expect(result.currentTargetId).toBe(501);
  expect(result.sameCards).toBe(true);
  expect(result.correct).toBe(3);
  expect(result.wordIds).toEqual([501, 502]);
  expect(result.loadImageCalls.some((call) => call.forceRetry && call.url.includes('this-is-not-a-valid-image'))).toBe(true);
  expect(result.imageStates.every((img) => img.complete && img.naturalWidth > 0)).toBe(true);
});

test('pending distractor downloads keep their original option instead of being replaced', async ({ page }) => {
  await mountRenderedImageReadinessHarness(page);
  await page.evaluate(() => {
    window.jQuery('#quiz-results').html('<h2 id="quiz-results-title"></h2><p id="quiz-results-message"></p><button id="restart-quiz" style="display:none"></button>');
    window.__targets.shift(); // The target image is healthy; only its distractor is pending.
    const fillOptions = window.LLFlashcards.Selection.fillQuizOptions;
    window.__fillCalls = 0;
    window.LLFlashcards.Selection.fillQuizOptions = word => {
      window.__fillCalls++;
      const result = fillOptions(word);
      const image = document.querySelector('[data-word-id="900"] img');
      image.removeAttribute('src');
      Object.defineProperty(image, 'complete', { get: () => false, configurable: true });
      Object.defineProperty(image, 'naturalWidth', { get: () => 0, configurable: true });
      window.__pendingImage = image;
      return result;
    };
    window.LLFlashcards.Main.runQuizRound();
  });
  await expect(page.locator('#restart-quiz')).toBeVisible();
  expect(await page.evaluate(() => ({
    selections: window.__targetSelectionCalls,
    fills: window.__fillCalls,
    cards: Array.from(document.querySelectorAll('.flashcard-container')).map(card => card.getAttribute('data-word-id')),
    retained: window.__pendingImage.isConnected
  }))).toEqual({ selections: 1, fills: 1, cards: ['502', '900'], retained: true });
});

for (const missingTarget of [true, false]) {
  test(`waking a phone restores interrupted ${missingTarget ? 'target and distractor' : 'distractor'} pictures in the same round`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await mountRenderedImageReadinessHarness(page);
    await page.evaluate(() => { window.__roundLoader = window.FlashcardLoader; });
    await page.addScriptTag({ content: loaderSource });
    await page.evaluate(() => {
      window.__roundLoader.loadImage = window.FlashcardLoader.loadImage;
      window.FlashcardLoader = window.__roundLoader;
    });

    const held = [];
    let network = 'loading';
    let resumedRequests = 0;
    await page.route('https://quiz-pictures.test/*.svg', async route => {
      if (network === 'loading') {
        held.push(route);
      } else if (network === 'asleep') {
        await route.abort('connectionreset');
      } else {
        resumedRequests++;
        await route.fulfill({
          contentType: 'image/svg+xml',
          body: '<svg xmlns="http://www.w3.org/2000/svg" width="60" height="40"><rect width="60" height="40" fill="green"/></svg>'
        });
      }
    });
    await page.evaluate(({ missingTarget, good }) => {
      window.jQuery('#quiz-results').hide().html('<button id="restart-quiz" style="display:none">Retry</button>');
      const state = window.LLFlashcards.State;
      state.quizResults.correctOnFirstTry = 3;
      const missing = new Set([missingTarget ? 501 : 901, 905]);
      window.LLFlashcards.Selection.fillQuizOptions = target => {
        window.__originalPictures = [target.id, 901, 902, 903, 904, 905].map(id => {
          const card = document.createElement('div');
          card.className = 'flashcard-container ll-answer-option-image-card';
          card.dataset.wordId = id;
          const image = new Image();
          image.src = missing.has(id) ? 'https://quiz-pictures.test/' + id + '.svg' : good;
          card.append(image);
          document.getElementById('ll-tools-flashcard').append(card);
          return image;
        });
        return Promise.resolve({ ready: true });
      };
      window.__setPhoneHidden = hidden => {
        Object.defineProperty(document, 'hidden', { configurable: true, value: hidden });
        Object.defineProperty(document, 'visibilityState', { configurable: true, value: hidden ? 'hidden' : 'visible' });
        document.dispatchEvent(new Event('visibilitychange'));
      };
      window.LLFlashcards.Main.runQuizRound();
    }, { missingTarget, good: fixtureImage('#dcfce7', 'OK') });
    await expect.poll(() => held.length).toBe(2);
    await page.evaluate(() => window.__setPhoneHidden(true));
    network = 'asleep';
    await Promise.all(held.map(route => route.abort('connectionreset')));
    await expect.poll(() => page.evaluate(() => window.__originalPictures.filter(img => img.complete && !img.naturalWidth).length)).toBe(2);
    // Allow the normal retry/backoff to expire while the phone is locked.
    await page.waitForTimeout(1500);
    network = 'awake';
    await page.evaluate(() => window.__setPhoneHidden(false));
    await expect.poll(() => page.evaluate(() => ({
      state: window.LLFlashcards.State.getState(),
      shown: window.__shownWordIds,
      selections: window.__targetSelectionCalls,
      score: window.LLFlashcards.State.quizResults.correctOnFirstTry,
      samePictures: window.__originalPictures.every((img, i) => document.querySelectorAll('#ll-tools-flashcard img')[i] === img && img.naturalWidth > 0),
      resultDialog: window.jQuery('#quiz-results').is(':visible')
    }))).toEqual({ state: 'showing_question', shown: [501], selections: 1, score: 3, samePictures: true, resultDialog: false });
    expect(resumedRequests).toBeGreaterThanOrEqual(2);
    expect(resumedRequests).toBeLessThanOrEqual(4);
  });
}

test('practice rounds remove failed distractor images without dropping a healthy target', async ({ page }) => {
  const goodImage = fixtureImage('#dcfce7', 'OK');
  const brokenImage = 'data:image/png;base64,this-is-not-a-valid-image';
  await mountRenderedImageReadinessHarness(page);

  await page.evaluate((bootstrap) => {
    const target = {
      id: 703,
      title: 'Healthy target',
      image: bootstrap.goodImage,
      __categoryName: 'Kitchen'
    };
    window.__targets = [target];
    window.__currentTarget = null;
    window.__shownWordIds = [];

    window.LLFlashcards.Selection.fillQuizOptions = (targetWord) => {
      const $container = window.jQuery('#ll-tools-flashcard').empty();
      [
        { id: targetWord.id, title: targetWord.title, image: targetWord.image },
        { id: 901, title: 'Broken visible distractor', image: bootstrap.brokenImage },
        { id: 902, title: 'Broken hidden distractor', image: bootstrap.brokenImage, hidden: true },
        { id: 903, title: 'Healthy distractor', image: bootstrap.goodImage }
      ].forEach((word) => {
        const $card = window.jQuery('<div class="flashcard-container ll-answer-option-image-card"></div>')
          .attr('data-word-id', String(word.id))
          .append(window.jQuery('<img class="quiz-image" alt="" aria-hidden="true">').attr('src', word.image));
        if (word.hidden) {
          $card.attr('hidden', 'hidden').css('visibility', 'hidden');
        }
        $card.appendTo($container);
      });
      return Promise.resolve({ ready: true, failedWordIds: [] });
    };

    const state = window.LLFlashcards.State;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.wordsByCategory = { Kitchen: [target] };
    state.currentCategory = state.wordsByCategory.Kitchen;
    state.currentCategoryName = 'Kitchen';
    window.wordsByCategory = state.wordsByCategory;
  }, { goodImage, brokenImage });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  const result = await page.evaluate(() => ({
    shownWordIds: window.__shownWordIds.slice(),
    cardWordIds: Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((card) => Number(card.getAttribute('data-word-id'))),
    remainingWordIds: window.LLFlashcards.State.wordsByCategory.Kitchen.map((word) => Number(word.id)),
    imageStates: Array.from(document.querySelectorAll('#ll-tools-flashcard img')).map((img) => ({
      complete: img.complete,
      naturalWidth: img.naturalWidth
    }))
  }));

  expect(result.shownWordIds).toEqual([703]);
  expect(result.cardWordIds).toEqual([703, 903]);
  expect(result.remainingWordIds).toEqual([703]);
  expect(result.imageStates.every((img) => img.complete && img.naturalWidth > 0)).toBe(true);
});

test('practice rounds refill failed distractors from the hydrated reserve without resetting progress', async ({ page }) => {
  const goodImage = fixtureImage('#dcfce7', 'OK');
  const brokenImage = 'data:image/png;base64,this-is-not-a-valid-image';
  await mountRenderedImageReadinessHarness(page);

  await page.evaluate((bootstrap) => {
    const target = {
      id: 704,
      title: 'Healthy target',
      image: bootstrap.goodImage,
      __categoryName: 'Kitchen'
    };
    const brokenDistractors = [904, 905, 906, 907, 908].map((id) => ({
      id,
      title: `Broken distractor ${id}`,
      image: bootstrap.brokenImage
    }));
    const reserveDistractors = [909, 910].map((id) => ({
      id,
      title: `Healthy reserve ${id}`,
      image: bootstrap.goodImage
    }));
    window.__targets = [target];
    window.__currentTarget = null;
    window.__shownWordIds = [];
    window.__optionFillCalls = [];

    window.LLFlashcards.Selection.fillQuizOptions = (targetWord, options = {}) => {
      const $container = window.jQuery('#ll-tools-flashcard').empty();
      const excludedIds = Array.isArray(options.excludedOptionWordIds)
        ? options.excludedOptionWordIds.map((id) => String(id))
        : [];
      window.__optionFillCalls.push(excludedIds);
      const distractors = excludedIds.length ? reserveDistractors : brokenDistractors;
      [{ id: targetWord.id, title: targetWord.title, image: targetWord.image }, ...distractors].forEach((word) => {
        window.jQuery('<div class="flashcard-container ll-answer-option-image-card"></div>')
          .attr('data-word-id', String(word.id))
          .append(window.jQuery('<img class="quiz-image" alt="" aria-hidden="true">').attr('src', word.image))
          .appendTo($container);
      });
      return Promise.resolve({ ready: true, failedWordIds: [] });
    };

    const state = window.LLFlashcards.State;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.wordsByCategory = { Kitchen: [target] };
    state.currentCategory = state.wordsByCategory.Kitchen;
    state.currentCategoryName = 'Kitchen';
    state.usedWordIDs = Array.from({ length: 100 }, (_, index) => index + 1);
    state.categoryRoundCount = { Kitchen: 100 };
    state.totalWordCount = 1600;
    state.quizResults = {
      correctOnFirstTry: 73,
      incorrect: [42],
      wordAttempts: {
        42: { seen: 2, clean: 1, hadWrong: true, needsCleanReplay: false }
      }
    };
    state.categoryRepetitionQueues = {
      Kitchen: [{ wordData: { id: 42 }, reappearRound: 104, forceReplay: true, needsCleanReplay: true }]
    };
    window.FlashcardOptions.categoryOptionsCount.Kitchen = 6;
    window.wordsByCategory = state.wordsByCategory;
  }, { goodImage, brokenImage });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  const result = await page.evaluate(() => ({
    flowState: window.LLFlashcards.State.getState(),
    shownWordIds: window.__shownWordIds.slice(),
    targetSelectionCalls: window.__targetSelectionCalls,
    optionFillCalls: window.__optionFillCalls.map((ids) => ids.slice()),
    cardWordIds: Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((card) => Number(card.getAttribute('data-word-id'))),
    imageStates: Array.from(document.querySelectorAll('#ll-tools-flashcard img')).map((img) => ({
      complete: img.complete,
      naturalWidth: img.naturalWidth
    })),
    usedWordIDs: window.LLFlashcards.State.usedWordIDs.slice(),
    categoryRoundCount: Object.assign({}, window.LLFlashcards.State.categoryRoundCount),
    totalWordCount: window.LLFlashcards.State.totalWordCount,
    quizResults: JSON.parse(JSON.stringify(window.LLFlashcards.State.quizResults)),
    categoryRepetitionQueues: JSON.parse(JSON.stringify(window.LLFlashcards.State.categoryRepetitionQueues)),
    errorState: document.querySelector('#ll-tools-flashcard-quiz-popup').classList.contains('ll-tools-error-state')
  }));

  expect(result.flowState).toBe('showing_question');
  expect(result.shownWordIds).toEqual([704]);
  expect(result.targetSelectionCalls).toBe(1);
  expect(result.optionFillCalls).toEqual([[], ['904', '905', '906', '907', '908']]);
  expect(result.cardWordIds).toEqual([704, 909, 910]);
  expect(result.imageStates.every((image) => image.complete && image.naturalWidth > 0)).toBe(true);
  expect(result.usedWordIDs).toEqual(Array.from({ length: 100 }, (_, index) => index + 1));
  expect(result.categoryRoundCount).toEqual({ Kitchen: 100 });
  expect(result.totalWordCount).toBe(1600);
  expect(result.quizResults).toEqual({
    correctOnFirstTry: 73,
    incorrect: [42],
    wordAttempts: {
      42: { seen: 2, clean: 1, hadWrong: true, needsCleanReplay: false }
    }
  });
  expect(result.categoryRepetitionQueues).toEqual({
    Kitchen: [{ wordData: { id: 42 }, reappearRound: 104, forceReplay: true, needsCleanReplay: true }]
  });
  expect(result.errorState).toBe(false);
});

test('sleep during a distractor refill restores the original choices before resuming', async ({ page }) => {
  await mountRenderedImageReadinessHarness(page);
  await page.evaluate(good => {
    const broken = 'data:image/png;base64,this-is-not-a-valid-image';
    const state = window.LLFlashcards.State;
    state.quizResults.correctOnFirstTry = 7;
    window.LLFlashcards.Selection.fillQuizOptions = (target, options) => {
      const container = document.querySelector('#ll-tools-flashcard');
      container.innerHTML = `<button class="flashcard-container" data-word-id="${target.id}"><img src="${good}"></button>
        <button class="flashcard-container" data-word-id="${options ? 901 : 900}"><img src="${options ? good : broken}"></button>`;
      if (options) return new Promise(resolve => { window.__finishRefill = resolve; });
      window.__originalCards = [...container.children];
      return Promise.resolve({ ready: true });
    };
    window.LLFlashcards.Main.runQuizRound();
  }, fixtureImage('#dcfce7', 'OK'));
  await page.waitForFunction(() => !!window.__finishRefill);
  await page.evaluate(() => {
    window.dispatchEvent(new Event('pagehide'));
    const [target, distractor] = window.__originalCards;
    distractor.firstElementChild.src = target.firstElementChild.src;
    window.__finishRefill({ ready: true });
  });
  await page.waitForFunction(() => window.__originalCards.every(el => el.isConnected));
  expect(await page.evaluate(() => window.__shownWordIds)).toEqual([]);
  await page.evaluate(() => window.dispatchEvent(new Event('pageshow')));
  await expect.poll(() => page.evaluate(() => window.__shownWordIds)).toEqual([501]);
  expect(await page.locator('#ll-tools-flashcard .flashcard-container').count()).toBe(2);
  expect(await page.evaluate(() => window.__originalCards.every(el => el.isConnected))).toBe(true);
  expect(await page.evaluate(() => [window.__targetSelectionCalls, window.LLFlashcards.State.quizResults.correctOnFirstTry])).toEqual([1, 7]);
});

for (const failureKind of ['throw', 'status', 'reject']) {
  test(`exhausted distractor reserve retains the original options for same-round Retry (${failureKind})`, async ({ page }) => {
    await mountRenderedImageReadinessHarness(page);
    const goodImage = fixtureImage('#dcfce7', 'OK');
    const brokenImage = 'data:image/png;base64,this-is-not-a-valid-image';
    await page.evaluate(({ goodImage, brokenImage, failureKind }) => {
      window.jQuery('#quiz-results').html('<h2 id="quiz-results-title"></h2><p id="quiz-results-message"></p><button id="restart-quiz" style="display:none"></button>');
      window.llToolsFlashcardsMessages = { retry: 'Yeniden Dene', sessionContinuationError: 'Lütfen yeniden deneyin.' };
      window.__targets.shift();
      window.__fillCalls = 0;
      window.__retainedHandlerCalls = 0;
      const state = window.LLFlashcards.State;
      state.quizResults = { correctOnFirstTry: 7, incorrect: [42], wordAttempts: {} };
      state.usedWordIDs = [42];
      state.categoryRoundCount = { Kitchen: 4 };
      state.totalWordCount = 80;
      window.LLFlashcards.Selection.fillQuizOptions = target => {
        window.__fillCalls++;
        const container = window.jQuery('#ll-tools-flashcard').empty();
        const options = window.__fillCalls === 1 ? [
          { id: target.id, image: goodImage },
          { id: 900, image: brokenImage },
          { id: 901, image: brokenImage }
        ] : [{ id: target.id, image: goodImage }];
        options.forEach(word => {
          window.jQuery('<div class="flashcard-container"></div>')
            .attr('data-word-id', word.id)
            .append(window.jQuery('<img alt="">').attr('src', word.image))
            .on('retained-handler', () => { window.__retainedHandlerCalls++; })
            .appendTo(container);
        });
        if (window.__fillCalls === 1) {
          window.__originalCards = container.children().toArray();
          return Promise.resolve({ ready: true });
        }
        container.addClass('ll-options-preparing').attr('data-ll-option-reveal-token', 'failed-refill');
        const error = new Error('Quiz round requires at least two options.');
        error.code = 'LL_MINIMUM_OPTIONS_VIOLATION';
        error.details = { chosenCount: 1, minimumRequired: 2 };
        if (failureKind === 'throw') throw error;
        if (failureKind === 'reject') return Promise.reject(error);
        return Promise.resolve({ errorCode: error.code, details: error.details });
      };
      window.LLFlashcards.Main.runQuizRound();
    }, { goodImage, brokenImage, failureKind });

    const retry = page.locator('#restart-quiz');
    await expect(retry).toBeVisible();
    await expect(retry).toHaveText('Yeniden Dene');
    await expect(page.locator('#quiz-results-message')).toHaveText('Lütfen yeniden deneyin.');
    const snapshot = () => page.evaluate(() => ({
      selections: window.__targetSelectionCalls,
      fills: window.__fillCalls,
      shown: window.__shownWordIds.slice(),
      cards: Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container')).map(card => Number(card.getAttribute('data-word-id'))),
      sameCards: window.__originalCards.every((card, index) => card === document.querySelectorAll('#ll-tools-flashcard .flashcard-container')[index]),
      preparing: window.jQuery('#ll-tools-flashcard').hasClass('ll-options-preparing'),
      revealToken: window.jQuery('#ll-tools-flashcard').attr('data-ll-option-reveal-token') || '',
      correct: window.LLFlashcards.State.quizResults.correctOnFirstTry,
      used: window.LLFlashcards.State.usedWordIDs.slice(),
      rounds: window.LLFlashcards.State.categoryRoundCount.Kitchen,
      total: window.LLFlashcards.State.totalWordCount,
      words: window.LLFlashcards.State.wordsByCategory.Kitchen.map(word => word.id)
    }));
    const before = await snapshot();
    expect(before).toEqual({ selections: 1, fills: 2, shown: [], cards: [502, 900, 901], sameCards: true, preparing: false, revealToken: '', correct: 7, used: [42], rounds: 4, total: 80, words: [501, 502] });
    await page.evaluate(() => window.jQuery(window.__originalCards[1]).triggerHandler('retained-handler'));
    expect(await page.evaluate(() => window.__retainedHandlerCalls)).toBe(1);
    await retry.click();
    await expect(retry).toBeVisible();
    expect(await snapshot()).toEqual(before);
    await page.evaluate(async goodImage => {
      const first = document.querySelector('[data-word-id="900"] img');
      first.src = goodImage;
      await first.decode();
    }, goodImage);
    await expect(retry).toBeVisible();
    expect(await snapshot()).toEqual(before);
    await page.evaluate(goodImage => { document.querySelector('[data-word-id="901"] img').src = goodImage; }, goodImage);
    await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');
    await expect(retry).toBeHidden();
    expect(await snapshot()).toEqual({ ...before, shown: [502] });
  });
}

test('initially insufficient quiz options still fail closed without a media Retry', async ({ page }) => {
  await mountRenderedImageReadinessHarness(page);
  await page.evaluate(() => {
    window.jQuery('#quiz-results').html('<h2 id="quiz-results-title"></h2><p id="quiz-results-message"></p><button id="restart-quiz" style="display:none"></button>');
    window.LLFlashcards.Selection.fillQuizOptions = () => {
      const error = new Error('Quiz round requires at least two options.');
      error.code = 'LL_MINIMUM_OPTIONS_VIOLATION';
      error.details = { chosenCount: 1, minimumRequired: 2 };
      throw error;
    };
    window.LLFlashcards.Main.runQuizRound();
  });
  await expect(page.locator('#quiz-results-message')).toContainText('Round setup: 1 of 2 required options are available.');
  await expect(page.locator('#restart-quiz')).toBeHidden();
});

for (const failureKind of ['status', 'reject']) {
  test(`late distractor refill failure cannot replace a newer question (${failureKind})`, async ({ page }) => {
    await mountRenderedImageReadinessHarness(page);
    await page.evaluate(({ goodImage, brokenImage }) => {
      window.jQuery('#quiz-results').html('<h2 id="quiz-results-title"></h2><p id="quiz-results-message"></p><button id="restart-quiz" style="display:none"></button>');
      window.__targets.shift();
      window.__fillCalls = 0;
      window.LLFlashcards.Selection.fillQuizOptions = (target, options = {}) => {
        window.__fillCalls++;
        const container = window.jQuery('#ll-tools-flashcard').empty();
        [{ id: target.id, image: goodImage }, { id: 900, image: target.id === 502 ? brokenImage : goodImage }].forEach(word => {
          window.jQuery('<div class="flashcard-container"></div>').attr('data-word-id', word.id)
            .append(window.jQuery('<img alt="">').attr('src', word.image)).appendTo(container);
        });
        if (options.excludedOptionWordIds) {
          return new Promise((resolve, reject) => { window.__completeOldRefill = { resolve, reject }; });
        }
        return Promise.resolve({ ready: true });
      };
      window.LLFlashcards.Main.runQuizRound();
    }, { goodImage: fixtureImage('#dcfce7', 'OK'), brokenImage: 'data:image/png;base64,this-is-not-a-valid-image' });
    await expect.poll(() => page.evaluate(() => !!window.__completeOldRefill)).toBe(true);
    await page.evaluate(() => {
      window.__targets = [{ id: 503, title: 'Replacement target', __categoryName: 'Kitchen' }];
      window.LLFlashcards.State.forceTransitionTo(window.LLFlashcards.State.STATES.QUIZ_READY);
      window.LLFlashcards.Main.runQuizRound();
    });
    await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');
    await page.evaluate(failureKind => {
      window.__replacementCards = Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'));
      const error = new Error('Quiz round requires at least two options.');
      error.code = 'LL_MINIMUM_OPTIONS_VIOLATION';
      error.details = { chosenCount: 1, minimumRequired: 2 };
      if (failureKind === 'reject') window.__completeOldRefill.reject(error);
      else window.__completeOldRefill.resolve({ errorCode: error.code, details: error.details });
    }, failureKind);
    await page.waitForTimeout(100);
    expect(await page.evaluate(() => ({
      state: window.LLFlashcards.State.getState(),
      shown: window.__shownWordIds.slice(),
      selections: window.__targetSelectionCalls,
      sameCards: window.__replacementCards.every((card, index) => card === document.querySelectorAll('#ll-tools-flashcard .flashcard-container')[index])
    }))).toEqual({ state: 'showing_question', shown: [503], selections: 2, sameCards: true });
    await expect(page.locator('#restart-quiz')).toBeHidden();
  });
}

test('practice rounds limit failed distractor refills to one bounded attempt and allow Retry', async ({ page }) => {
  const goodImage = fixtureImage('#dcfce7', 'OK');
  const brokenImage = 'data:image/png;base64,this-is-not-a-valid-image';
  await mountRenderedImageReadinessHarness(page);

  await page.evaluate((bootstrap) => {
    window.jQuery('#quiz-results').html('<h2 id="quiz-results-title"></h2><p id="quiz-results-message"></p><button id="restart-quiz" style="display:none"></button>');
    const target = {
      id: 711,
      title: 'Healthy target without a ready reserve',
      image: bootstrap.goodImage,
      __categoryName: 'Kitchen'
    };
    window.__targets = [target];
    window.__currentTarget = null;
    window.__shownWordIds = [];
    window.__optionFillCalls = [];

    window.LLFlashcards.Selection.fillQuizOptions = (targetWord, options = {}) => {
      const excludedIds = Array.isArray(options.excludedOptionWordIds)
        ? options.excludedOptionWordIds.map((id) => String(id))
        : [];
      window.__optionFillCalls.push(excludedIds);
      const failedId = excludedIds.length ? 912 : 911;
      const $container = window.jQuery('#ll-tools-flashcard').empty();
      [
        { id: targetWord.id, title: targetWord.title, image: targetWord.image },
        { id: failedId, title: 'Still broken', image: bootstrap.brokenImage }
      ].forEach((word) => {
        window.jQuery('<div class="flashcard-container ll-answer-option-image-card"></div>')
          .attr('data-word-id', String(word.id))
          .append(window.jQuery('<img class="quiz-image" alt="" aria-hidden="true">').attr('src', word.image))
          .appendTo($container);
      });
      return Promise.resolve({ ready: true, failedWordIds: [] });
    };

    const state = window.LLFlashcards.State;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.wordsByCategory = { Kitchen: [target] };
    state.currentCategory = state.wordsByCategory.Kitchen;
    state.currentCategoryName = 'Kitchen';
    window.wordsByCategory = state.wordsByCategory;
  }, { goodImage, brokenImage });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_results');
  await page.waitForTimeout(100);

  const result = await page.evaluate(() => ({
    flowState: window.LLFlashcards.State.getState(),
    shownWordIds: window.__shownWordIds.slice(),
    optionFillCalls: window.__optionFillCalls.map((ids) => ids.slice()),
    remainingWordIds: window.LLFlashcards.State.wordsByCategory.Kitchen.map((word) => Number(word.id)),
    errorState: document.querySelector('#ll-tools-flashcard-quiz-popup').classList.contains('ll-tools-error-state')
  }));

  expect(result.flowState).toBe('showing_results');
  expect(result.shownWordIds).toEqual([]);
  expect(result.optionFillCalls).toEqual([[], ['911']]);
  expect(result.remainingWordIds).toEqual([711]);
  expect(result.errorState).toBe(true);
  const retry = page.locator('#restart-quiz');
  await expect(retry).toBeVisible();
  await page.evaluate(goodImage => {
    window.__refilledCards = Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'));
    document.getElementById('restart-quiz').addEventListener('click', () => {
      document.querySelector('[data-word-id="912"] img').src = goodImage;
    }, { once: true, capture: true });
  }, goodImage);
  await retry.click();
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');
  expect(await page.evaluate(() => ({
    selections: window.__targetSelectionCalls,
    fills: window.__optionFillCalls,
    shown: window.__shownWordIds,
    sameCards: window.__refilledCards.every((card, index) => card === document.querySelectorAll('#ll-tools-flashcard .flashcard-container')[index])
  }))).toEqual({ selections: 1, fills: [[], ['911']], shown: [711], sameCards: true });
});

test('image retry rechecks mounted prompt audio before remounting it', async ({ page }) => {
  const goodImage = fixtureImage('#dcfce7', 'OK');
  const brokenImage = 'data:image/png;base64,this-is-not-a-valid-image';
  await mountRenderedImageReadinessHarness(page);

  await page.evaluate((bootstrap) => {
    const target = {
      id: 705,
      title: 'Audio target',
      audio: 'https://media.test/audio-target.m4a',
      image: bootstrap.goodImage,
      __categoryName: 'Kitchen'
    };
    const mountedAudio = { readyState: 0, error: null };
    window.__targets = [target];
    window.__currentTarget = null;
    window.__shownWordIds = [];
    window.__targetMountCalls = 0;
    window.__audioWaitCalls = 0;
    window.__targetLoaderRetryCalls = 0;

    window.LLFlashcards.Util.getPromptAudioUrl = (word) => String((word && word.audio) || '');
    window.LLFlashcards.Selection.getCategoryConfig = () => ({
      option_type: 'image',
      prompt_type: 'audio',
      learning_supported: true
    });
    window.LLFlashcards.Selection.fillQuizOptions = (targetWord) => {
      const $container = window.jQuery('#ll-tools-flashcard').empty();
      [
        { id: targetWord.id, title: targetWord.title, image: targetWord.image },
        { id: 905, title: 'Initially broken distractor', image: bootstrap.brokenImage }
      ].forEach((word) => {
        window.jQuery('<div class="flashcard-container ll-answer-option-image-card"></div>')
          .attr('data-word-id', String(word.id))
          .append(window.jQuery('<img class="quiz-image" alt="" aria-hidden="true">').attr('src', word.image))
          .appendTo($container);
      });
      return Promise.resolve({ ready: true, failedWordIds: [] });
    };

    window.FlashcardLoader.loadImage = (url, opts) => {
      window.__loadImageCalls.push({
        url: String(url || ''),
        forceRetry: !!(opts && opts.forceRetry)
      });
      const broken = Array.from(document.querySelectorAll('#ll-tools-flashcard img'))
        .find((img) => String(img.getAttribute('src') || '').includes('this-is-not-a-valid-image'));
      if (!broken) {
        return Promise.resolve({ ready: false, url: String(url || '') });
      }
      return new Promise((resolve) => {
        const finish = () => resolve({ ready: true, url: bootstrap.goodImage });
        broken.addEventListener('load', finish, { once: true });
        broken.setAttribute('src', bootstrap.goodImage);
        if (broken.complete && broken.naturalWidth > 0) finish();
      });
    };
    window.FlashcardLoader.loadAudio = () => {
      window.__targetLoaderRetryCalls += 1;
      return Promise.resolve({ ready: false, attempts: 1 });
    };
    window.FlashcardAudio.setTargetWordAudio = () => {
      window.__targetMountCalls += 1;
      return Promise.resolve(mountedAudio);
    };
    window.FlashcardAudio.getCurrentTargetAudio = () => mountedAudio;
    window.FlashcardAudio.waitForAudioPlayable = (audio) => {
      window.__audioWaitCalls += 1;
      if (window.__audioWaitCalls === 1) return Promise.resolve(false);
      return new Promise((resolve) => {
        setTimeout(() => {
          audio.readyState = 3;
          resolve(true);
        }, 20);
      });
    };

    const state = window.LLFlashcards.State;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.wordsByCategory = { Kitchen: [target] };
    state.currentCategory = state.wordsByCategory.Kitchen;
    state.currentCategoryName = 'Kitchen';
    window.wordsByCategory = state.wordsByCategory;
  }, { goodImage, brokenImage });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  const result = await page.evaluate(() => ({
    shownWordIds: window.__shownWordIds.slice(),
    targetMountCalls: window.__targetMountCalls,
    audioWaitCalls: window.__audioWaitCalls,
    targetLoaderRetryCalls: window.__targetLoaderRetryCalls,
    remainingWordIds: window.LLFlashcards.State.wordsByCategory.Kitchen.map((word) => Number(word.id))
  }));

  expect(result.shownWordIds).toEqual([705]);
  expect(result.targetMountCalls).toBe(1);
  expect(result.audioWaitCalls).toBe(2);
  expect(result.targetLoaderRetryCalls).toBe(0);
  expect(result.remainingWordIds).toEqual([705]);
});

for (const level of [2, 3]) {
  test(`gender level ${level} plays one prompt when the picture's loading transition finishes`, async ({ page }) => {
    const url = 'https://gender.test/quiz';
    await page.route(url, route => route.fulfill({ contentType: 'text/html', body: '<!doctype html>' }));
    await mountRenderedImageReadinessHarness(page, url);
    await page.evaluate(level => {
      const { State, Dom, Selection } = window.LLFlashcards;
      const word = Object.assign(window.__targets[1], {
        audio: 'noun.mp3', part_of_speech: ['noun'], grammatical_gender: 'masculine'
      });
      State.wordsByCategory = { Kitchen: [word] };
      State.currentCategory = State.wordsByCategory.Kitchen;
      Object.assign(window.llToolsFlashcardsData, {
        genderOptions: ['masculine', 'feminine'],
        genderSessionPlan: { level, word_ids: [word.id] }, genderSessionPlanArmed: true
      });
      Selection.getCategoryConfig = () => ({ prompt_type: 'image_audio', option_type: 'image' });
      Dom.hideLoading = () => new Promise(resolve => { window.finishReveal = resolve; });
      window.played = [];
      const targetPlayer = { readyState: 4, paused: true, currentTime: 0 };
      Object.assign(window.FlashcardAudio, {
        selectBestAudio: (word, order) => order[0] === 'introduction' ? 'hint.mp3' : word.audio,
        getCurrentTargetAudio: () => targetPlayer,
        playAudio: () => { window.played.push('noun.mp3'); },
        createIntroductionAudio: url => ({
          playUntilEnd() {
            window.played.push(url);
            return new Promise(resolve => { window.finishClip = resolve; });
          }
        })
      });
    }, level);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/flashcard-widget/modes/gender.js') });
    await page.evaluate(() => {
      window.LLFlashcards.Modes.Gender.initialize();
      window.LLFlashcards.Main.runQuizRound();
    });
    await page.waitForFunction(() => typeof window.finishReveal === 'function');
    await page.evaluate(() => window.finishReveal());
    await expect.poll(() => page.evaluate(() => window.played)).toEqual(['noun.mp3']);
    if (level === 2) {
      await page.evaluate(() => window.finishClip());
      await expect(page.locator('.ll-gender-level2-countdown .digit')).toHaveText('3');
      await expect.poll(() => page.evaluate(() => window.played)).toEqual(['noun.mp3', 'hint.mp3']);
    }
  });
}

test('practice round trusts playable mounted prompt audio when the preload probe reports false', async ({ page }) => {
  await mountRenderedImageReadinessHarness(page);

  await page.evaluate(() => {
    const target = {
      id: 701,
      title: 'Horse',
      audio: 'https://media.test/horse.m4a',
      __categoryName: 'Kitchen'
    };
    const mountedAudio = {
      readyState: 3,
      error: null
    };

    window.__targets = [target];
    window.__currentTarget = null;
    window.__shownWordIds = [];
    window.__targetPreloadCalls = 0;
    window.__targetPreloadOptions = null;
    window.__targetRetryCalls = 0;

    window.LLFlashcards.Util.getPromptAudioUrl = (word) => String((word && word.audio) || '');
    window.LLFlashcards.Selection.getCategoryConfig = () => ({
      option_type: 'text',
      prompt_type: 'audio',
      learning_supported: true
    });
    window.LLFlashcards.Selection.getCurrentDisplayMode = () => 'text';
    window.LLFlashcards.Selection.selectTargetWordAndCategory = () => {
      const next = window.__targets.length ? window.__targets.shift() : null;
      window.__currentTarget = next;
      return next;
    };
    window.LLFlashcards.Selection.fillQuizOptions = (targetWord) => {
      window.jQuery('#ll-tools-flashcard')
        .empty()
        .append(
          window.jQuery('<div class="flashcard-container text-based"></div>')
            .attr('data-word-id', String(targetWord.id))
            .text(targetWord.title)
        );
      return Promise.resolve({ ready: true, failedWordIds: [] });
    };

    window.FlashcardLoader.loadResourcesForWord = (word, mode, categoryName, config, options) => {
      window.__targetPreloadCalls += 1;
      window.__targetPreloadOptions = Object.assign({}, options || {});
      return Promise.resolve({
        ready: false,
        audioReady: false,
        imageReady: true,
        audio: { ready: false, attempts: 1 }
      });
    };
    window.FlashcardLoader.loadAudio = () => {
      window.__targetRetryCalls += 1;
      return Promise.resolve({ ready: false, attempts: 1 });
    };

    window.FlashcardAudio.setTargetWordAudio = () => Promise.resolve(mountedAudio);
    window.FlashcardAudio.getCurrentTargetAudio = () => mountedAudio;
    window.FlashcardAudio.waitForAudioPlayable = (audio) => Promise.resolve(
      !!(audio && audio.readyState >= 2 && !audio.error)
    );

    const state = window.LLFlashcards.State;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.wordsByCategory = { Kitchen: [target] };
    state.currentCategory = state.wordsByCategory.Kitchen;
    state.currentCategoryName = 'Kitchen';
    window.wordsByCategory = state.wordsByCategory;
  });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  const result = await page.evaluate(() => ({
    shownWordIds: window.__shownWordIds.slice(),
    targetPreloadCalls: window.__targetPreloadCalls,
    targetPreloadOptions: window.__targetPreloadOptions,
    targetRetryCalls: window.__targetRetryCalls,
    remainingWordIds: window.LLFlashcards.State.wordsByCategory.Kitchen.map((word) => Number(word.id))
  }));

  expect(result.shownWordIds).toEqual([701]);
  expect(result.targetPreloadCalls).toBe(1);
  expect(result.targetPreloadOptions).toEqual({
    audioSource: 'prompt',
    skipAudioPreload: true
  });
  expect(result.targetRetryCalls).toBe(0);
  expect(result.remainingWordIds).toEqual([701]);
});

test('Practice recovers a cross-origin prompt cached by the vocabulary grid without replacing the question', async ({ page, browserName }) => {
  // Routing through page.route() disables the browser cache. Separate loopback
  // ports let Chromium reuse a real non-CORS response for a CORS media load.
  const audio = fs.readFileSync(path.resolve(__dirname, '../../../media/right-answer.mp3'));
  const resource = '/table.mp3?recording=table%2Bchairs&v=2';
  const site = http.createServer((_, response) => response.writeHead(200, { 'content-type': 'text/html' }).end('<body></body>'));
  const media = http.createServer((request, response) => {
    if (request.url !== resource) return response.writeHead(404).end();
    const range = /^bytes=(\d+)-(\d*)$/.exec(request.headers.range || '');
    const start = range ? Number(range[1]) : 0;
    const end = range && range[2] ? Math.min(Number(range[2]), audio.length - 1) : audio.length - 1;
    response.writeHead(range ? 206 : 200, {
      'content-type': 'audio/mpeg', 'accept-ranges': 'bytes', 'content-length': end - start + 1,
      'cache-control': 'public, max-age=3600', etag: '"table"', 'last-modified': 'Fri, 11 Jul 2025 13:10:00 GMT',
      ...(range ? { 'content-range': `bytes ${start}-${end}/${audio.length}` } : {}),
      // A grid request omits Origin. Its cached response lacks both CORS headers.
      ...(request.headers.origin ? { 'access-control-allow-origin': request.headers.origin, vary: 'Origin' } : {})
    });
    response.end(audio.subarray(start, end + 1));
  });
  const servers = [site, media];
  await Promise.all(servers.map(server => new Promise(resolve => server.listen(0, '127.0.0.1', resolve))));
  try {
    const url = `http://127.0.0.1:${media.address().port}${resource}`;
    await mountRenderedImageReadinessHarness(page, `http://127.0.0.1:${site.address().port}/`);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/flashcard-widget/audio.js') });
    await page.evaluate(async ({ url, image }) => {
      const grid = new Audio(url);
      grid.preload = 'auto';
      grid.load();
      if (!await window.FlashcardAudio.waitForAudioPlayable(grid)) throw new Error('Grid audio did not load');
      grid.removeAttribute('src');
      grid.load();

      const { State, Selection, Util, Main } = window.LLFlashcards;
      window.__targets = [{ id: 712, audio: url, __categoryName: 'Kitchen' }];
      window.__mediaErrors = [];
      window.__resultsVisits = 0;
      State.onStateChange(next => { if (next === State.STATES.SHOWING_RESULTS) window.__resultsVisits++; });
      const container = document.querySelector('#ll-tools-flashcard');
      container.addEventListener('error', ({ target }) => {
        if (target.tagName === 'AUDIO') window.__mediaErrors.push([target.crossOrigin, target.error?.code]);
      }, true);
      Util.getPromptAudioUrl = word => word.audio;
      Selection.getCategoryConfig = () => ({ option_type: 'image', prompt_type: 'audio' });
      Selection.fillQuizOptions = () => {
        window.__choices = [712, 900].map(id => {
          const card = document.createElement('button');
          card.className = 'flashcard-container';
          card.dataset.wordId = id;
          card.appendChild(new Image()).src = image;
          container.appendChild(card);
          return card;
        });
        return Promise.resolve({ ready: true });
      };
      const start = document.createElement('button');
      start.textContent = 'Start quiz';
      start.onclick = Main.runQuizRound;
      document.body.append(start);
    }, { url, image: fixtureImage('#dcfce7', 'Table') });
    await page.getByRole('button', { name: 'Start quiz' }).click();
    await page.waitForFunction(() => window.__resultsVisits || window.FlashcardAudio.getCurrentTargetAudio()?.ended);
    const played = await page.evaluate(() => {
      const mounted = window.FlashcardAudio.getCurrentTargetAudio();
      return {
        errors: window.__mediaErrors, src: mounted.src, ended: mounted.ended, shown: window.__shownWordIds,
        selections: window.__targetSelectionCalls, interruptions: window.__resultsVisits,
        retained: window.__choices.every((el, i) => el === document.querySelectorAll('#ll-tools-flashcard button')[i])
      };
    });
    if (browserName === 'chromium') expect(played.errors[0]).toEqual(['anonymous', 4]);
    expect(played).toMatchObject({ src: url, ended: true, shown: [712], selections: 1, interruptions: 0, retained: true });
  } finally {
    await Promise.all(servers.map(server => new Promise(resolve => {
      server.closeAllConnections();
      server.close(resolve);
    })));
  }
});

test('an interrupted native prompt waits for its replacement to select and decode the source', async ({ page }) => {
  // WebKit's native media process can bypass Playwright's page routes.
  const audio = fs.readFileSync(path.resolve(__dirname, '../../../media/right-answer.mp3'));
  const pending = [];
  let offline = false;
  let restored = false;
  const server = http.createServer((request, response) => {
    if (request.url === '/') return response.writeHead(200, { 'content-type': 'text/html' }).end('<body></body>');
    if (request.url !== '/prompt.mp3') return response.writeHead(404).end();
    if (!restored) {
      if (offline) return response.writeHead(503).end();
      pending.push(response);
      return;
    }
    const range = /^bytes=(\d+)-(\d*)$/.exec(request.headers.range || '');
    const start = range ? Number(range[1]) : 0;
    const end = range && range[2] ? Math.min(Number(range[2]), audio.length - 1) : audio.length - 1;
    response.writeHead(range ? 206 : 200, {
      'content-type': 'audio/mpeg', 'accept-ranges': 'bytes', 'content-length': end - start + 1,
      ...(range ? { 'content-range': `bytes ${start}-${end}/${audio.length}` } : {})
    });
    response.end(audio.subarray(start, end + 1));
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  try {
    const origin = `http://127.0.0.1:${server.address().port}`;
    const url = origin + '/prompt.mp3';
    await mountRenderedImageReadinessHarness(page, origin + '/');
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/flashcard-widget/audio.js') });
    await page.evaluate(url => {
      window.__targets = [{ id: 711, audio: url, __categoryName: 'Kitchen' }];
      window.LLFlashcards.Util.getPromptAudioUrl = word => word.audio;
      window.LLFlashcards.Selection.getCategoryConfig = () => ({ option_type: 'text', prompt_type: 'audio' });
      window.LLFlashcards.Selection.fillQuizOptions = () => {
        window.jQuery('#ll-tools-flashcard').append('<button data-word-id="711">A</button><button data-word-id="900">B</button>');
        window.__choices = [...document.querySelectorAll('#ll-tools-flashcard button')];
        return Promise.resolve({ ready: true });
      };
      const start = document.createElement('button');
      start.textContent = 'Start quiz';
      start.onclick = window.LLFlashcards.Main.runQuizRound;
      document.body.append(start);
    }, url);
    await page.getByRole('button', { name: 'Start quiz' }).click();
    await expect.poll(() => pending.length).toBeGreaterThan(0);
    await page.evaluate(() => {
      window.__firstPrompt = window.FlashcardAudio.getCurrentTargetAudio();
      window.dispatchEvent(new Event('pagehide'));
    });
    offline = true;
    pending.forEach(response => response.writeHead(503).end());
    await page.waitForFunction(() => !!window.__firstPrompt.error);
    restored = true;
    await page.evaluate(() => window.dispatchEvent(new Event('pageshow')));
    await expect.poll(() => page.evaluate(() => window.__shownWordIds)).toEqual([711]);
    expect(await page.evaluate(() => {
      const mounted = window.FlashcardAudio.getCurrentTargetAudio();
      return mounted !== window.__firstPrompt && mounted.readyState >= 2 && !mounted.error
        && window.__choices.every(el => el.isConnected) && window.__targetSelectionCalls === 1;
    })).toBe(true);
  } finally {
    server.closeAllConnections();
    await new Promise(resolve => server.close(resolve));
  }
});

for (const outcome of ['ready while asleep', 'surviving download', 'failure delivered after wake', 'still unavailable', 'closed during sleep']) {
  test(`a suspended prompt loading round handles ${outcome}`, async ({ page }) => {
    await mountRenderedImageReadinessHarness(page);
    await page.evaluate(outcome => {
      const target = { id: 703, audio: 'https://media.test/phone.m4a', __categoryName: 'Kitchen' };
      window.__targets = [target];
      window.__mounts = 0;
      window.__waits = 0;
      window.__mayPlay = false;
      window.jQuery('#quiz-results').hide().html('<button id="restart-quiz" type="button">Retry</button>');
      window.LLFlashcards.Util.getPromptAudioUrl = word => word.audio;
      window.LLFlashcards.Selection.getCategoryConfig = () => ({ option_type: 'text', prompt_type: 'audio' });
      window.LLFlashcards.Selection.fillQuizOptions = () => {
        window.jQuery('#ll-tools-flashcard').html('<button data-word-id="703">A</button><button data-word-id="900">B</button>');
        window.__choices = Array.from(document.querySelectorAll('#ll-tools-flashcard button'));
        return Promise.resolve({ ready: true });
      };
      window.FlashcardAudio.setTargetWordAudio = () => {
        window.__mounts++;
        window.__prompt = { readyState: window.__mayPlay ? 3 : 0, networkState: 2, error: null };
        return Promise.resolve(window.__prompt);
      };
      window.FlashcardAudio.getCurrentTargetAudio = () => window.__prompt;
      window.FlashcardAudio.waitForAudioPlayable = (audio, options) => {
        if (++window.__waits === 1) return new Promise(resolve => { window.__settlePrompt = resolve; });
        if (outcome === 'surviving download' && window.__waits === 2) {
          window.__foregroundWait = options.timeoutMs;
          return new Promise(resolve => {
            window.__finishDownload = () => { audio.readyState = 3; resolve(true); };
          });
        }
        return Promise.resolve(audio.readyState >= 2 && !audio.error);
      };
      window.LLFlashcards.State.quizResults.correctOnFirstTry = 2;
      window.LLFlashcards.Main.runQuizRound();
    }, outcome);
    await page.waitForFunction(() => !!window.__settlePrompt);
    await page.evaluate(outcome => {
      window.__setHidden = hidden => {
        Object.defineProperty(document, 'hidden', { configurable: true, value: hidden });
        document.dispatchEvent(new Event('visibilitychange'));
      };
      if (outcome === 'surviving download') window.dispatchEvent(new Event('pagehide'));
      else window.__setHidden(true);
      if (outcome === 'failure delivered after wake') return;
      if (outcome === 'ready while asleep') window.__prompt.readyState = 3;
      window.__settlePrompt(window.__prompt.readyState >= 2);
    }, outcome);
    expect(await page.evaluate(() => window.__shownWordIds)).toEqual([]);
    await expect(page.locator('#quiz-results')).toBeHidden();
    await page.evaluate(outcome => {
      if (outcome === 'closed during sleep') {
        window.LLFlashcards.State.widgetActive = false;
        window.LLFlashcards.State.forceTransitionTo('idle', 'closed while suspended');
      }
      window.__mayPlay = outcome !== 'still unavailable';
      window.__setHidden(false);
      window.dispatchEvent(new Event('pageshow'));
      if (outcome === 'failure delivered after wake') window.__settlePrompt(false);
    }, outcome);
    const retry = page.locator('#restart-quiz');
    if (outcome === 'surviving download') {
      await page.waitForFunction(() => !!window.__finishDownload);
      expect(await page.evaluate(() => window.__foregroundWait)).toBe(5200);
      await page.evaluate(() => window.__finishDownload());
    }
    if (outcome === 'still unavailable') {
      await expect(retry).toBeVisible();
      expect(await page.evaluate(() => window.__mounts)).toBe(2);
      await page.evaluate(() => { window.__mayPlay = true; });
      await retry.click();
    }
    if (outcome === 'closed during sleep') {
      expect(await page.evaluate(() => window.LLFlashcards.State.getState())).toBe('idle');
      expect(await page.evaluate(() => window.__shownWordIds)).toEqual([]);
      expect(await page.evaluate(() => window.__mounts)).toBe(1);
    } else {
      await expect.poll(() => page.evaluate(() => window.__shownWordIds)).toEqual([703]);
      const expectedMounts = { 'ready while asleep': 1, 'surviving download': 1, 'still unavailable': 3, 'failure delivered after wake': 2 };
      expect(await page.evaluate(() => window.__mounts)).toBe(expectedMounts[outcome]);
      expect(await page.evaluate(() => window.__choices.every((el, index) => el === document.querySelectorAll('#ll-tools-flashcard button')[index]))).toBe(true);
    }
    expect(await page.evaluate(() => [window.__targetSelectionCalls, window.LLFlashcards.State.quizResults.correctOnFirstTry])).toEqual([1, 2]);
  });
}

for (const recovery of ['pending download', 'automatic remount', 'late loadeddata', 'late loadeddata while hidden', 'explicit retry', 'remount throws', 'closed before remount', 'closed retry']) {
  test(`slow prompt audio preserves its round and handles ${recovery}`, async ({ page }) => {
    await mountRenderedImageReadinessHarness(page);
    await page.evaluate((recovery) => {
      const target = { id: 703, title: 'Slow prompt', audio: 'https://media.test/slow.m4a', __categoryName: 'Kitchen' };
      window.__targets = [target];
      window.__targetMountCalls = 0;
      window.__audioWaitCalls = 0;
      window.__mountedAudio = null;
      window.__resultsVisits = 0;
      const state = window.LLFlashcards.State;
      state.quizResults.correctOnFirstTry = 5;
      state.onStateChange(next => { if (next === state.STATES.SHOWING_RESULTS) window.__resultsVisits++; });
      window.jQuery('#quiz-results').html('<h2 id="quiz-results-title"></h2><p id="quiz-results-message"></p><button id="restart-quiz" style="display:none"></button>');
      window.LLFlashcards.Util.getPromptAudioUrl = word => (word && word.audio) || '';
      window.LLFlashcards.Selection.getCategoryConfig = () => ({ option_type: 'text', prompt_type: 'audio' });
      window.LLFlashcards.Selection.fillQuizOptions = word => {
        window.jQuery('#ll-tools-flashcard').append(`<button class="flashcard-container" data-word-id="${word.id}">Slow prompt</button><button class="flashcard-container" data-word-id="900">Other</button>`);
        window.__retainedCards = Array.from(document.querySelectorAll('.flashcard-container'));
        return Promise.resolve({ ready: true });
      };
      window.FlashcardAudio.setTargetWordAudio = () => {
        window.__targetMountCalls++;
        if (recovery === 'remount throws' && window.__targetMountCalls === 2) throw new Error('Audio mount failed');
        window.__mountedAudio?.remove();
        window.__mountedAudio = document.createElement('audio');
        Object.defineProperties(window.__mountedAudio, {
          readyState: { writable: true, value: 0 },
          networkState: { value: 2 } // NETWORK_LOADING, with no terminal error.
        });
        document.querySelector('#ll-tools-flashcard').append(window.__mountedAudio);
        return Promise.resolve(window.__mountedAudio);
      };
      window.FlashcardAudio.getCurrentTargetAudio = () => window.__mountedAudio;
      window.FlashcardAudio.waitForAudioPlayable = audio => {
        window.__audioWaitCalls++;
        if (window.__audioWaitCalls === 1) return Promise.resolve(false);
        if (recovery === 'pending download' || (recovery === 'automatic remount' && window.__targetMountCalls === 2)) {
          audio.readyState = 3;
          return Promise.resolve(true);
        }
        if (recovery === 'closed before remount' && window.__targetMountCalls === 1) {
          return new Promise(resolve => { window.__finishStaleWait = () => resolve(false); });
        }
        if (window.__targetMountCalls <= 2) return Promise.resolve(false);
        return new Promise(resolve => {
          window.__resolveRetryAudio = () => { audio.readyState = 3; resolve(true); };
        });
      };
      window.LLFlashcards.State.wordsByCategory = { Kitchen: [target] };
      window.LLFlashcards.State.currentCategory = [target];
      window.wordsByCategory = window.LLFlashcards.State.wordsByCategory;
      window.LLFlashcards.Main.runQuizRound();
    }, recovery);

    if (recovery === 'closed before remount') {
      await page.waitForFunction(() => typeof window.__finishStaleWait === 'function');
      await page.evaluate(() => {
        window.LLFlashcards.State.widgetActive = false;
        window.LLFlashcards.State.forceTransitionTo('idle', 'closed during readiness wait');
        window.__finishStaleWait();
      });
      expect(await page.evaluate(() => [window.__targetMountCalls, window.__resultsVisits])).toEqual([1, 0]);
    } else if (recovery.startsWith('late loadeddata')) {
      await expect(page.locator('#restart-quiz')).toBeVisible();
      if (recovery === 'late loadeddata while hidden') await page.evaluate(() => window.dispatchEvent(new Event('pagehide')));
      await page.evaluate(() => {
        window.__mountedAudio.readyState = 3;
        window.__mountedAudio.dispatchEvent(new Event('loadeddata'));
        window.__mountedAudio.dispatchEvent(new Event('canplay'));
      });
      if (recovery === 'late loadeddata while hidden') {
        await expect(page.locator('#restart-quiz')).toBeVisible();
        expect(await page.evaluate(() => window.__shownWordIds)).toEqual([]);
        await page.evaluate(() => window.dispatchEvent(new Event('pageshow')));
      }
      await expect(page.locator('#restart-quiz')).toBeHidden();
    } else if (['explicit retry', 'remount throws', 'closed retry'].includes(recovery)) {
      await expect(page.locator('#restart-quiz')).toBeVisible();
      expect(await page.evaluate(() => [window.__targetMountCalls, window.__targetSelectionCalls, window.__resultsVisits])).toEqual([2, 1, 1]);
      await page.locator('#restart-quiz').click();
      await page.waitForFunction(() => typeof window.__resolveRetryAudio === 'function');
      await page.evaluate((closed) => {
        if (closed) {
          window.LLFlashcards.State.widgetActive = false;
          window.LLFlashcards.State.forceTransitionTo('idle', 'closed fixture');
        }
        window.__resolveRetryAudio();
      }, recovery === 'closed retry');
    }

    if (recovery === 'closed retry' || recovery === 'closed before remount') {
      await expect.poll(() => page.evaluate(() => window.LLFlashcards.State.getState())).toBe('idle');
      expect(await page.evaluate(() => window.__shownWordIds)).toEqual([]);
    } else {
      await expect.poll(() => page.evaluate(() => window.__shownWordIds)).toEqual([703]);
      const expectedMounts = { 'pending download': 1, 'automatic remount': 2, 'late loadeddata': 2, 'late loadeddata while hidden': 2, 'explicit retry': 3, 'remount throws': 3 };
      const shouldVisitRetry = recovery === 'explicit retry' || recovery === 'remount throws' || recovery.startsWith('late loadeddata');
      expect(await page.evaluate(() => [window.__targetMountCalls, window.__resultsVisits]))
        .toEqual([expectedMounts[recovery], shouldVisitRetry ? 1 : 0]);
      expect(await page.evaluate(() => window.__retainedCards.every((card, i) => card === document.querySelectorAll('.flashcard-container')[i]))).toBe(true);
      expect(await page.evaluate(() => window.__mountedAudio.isConnected)).toBe(true);
    }
    expect(await page.evaluate(() => [window.__targetSelectionCalls, window.LLFlashcards.State.quizResults.correctOnFirstTry]))
      .toEqual([1, 5]);
  });
}

for (const outcome of ['automatic recovery', 'close during backoff', 'manual retry']) {
  test(`two fast prompt audio errors preserve the Practice round through ${outcome}`, async ({ page }) => {
    await page.clock.install();
    await mountRenderedImageReadinessHarness(page);
    await page.clock.pauseAt(new Date(Date.now() + 1000));
    await page.evaluate(outcome => {
      const { State, Selection, Util, Main } = window.LLFlashcards;
      window.__targets = [{ id: 704, audio: 'https://media.test/road.mp3', __categoryName: 'Kitchen' }];
      window.__mounts = [];
      window.__resultsVisits = 0;
      State.quizResults.correctOnFirstTry = 5;
      window.llToolsFlashcardsMessages = { promptAudioError: 'No se pudo reproducir el audio.' };
      State.onStateChange(next => { if (next === State.STATES.SHOWING_RESULTS) window.__resultsVisits++; });
      window.jQuery('#quiz-results').hide().html('<p id="quiz-results-message"></p><button id="restart-quiz" type="button">Retry</button>');
      Util.getPromptAudioUrl = word => word.audio;
      Selection.getCategoryConfig = () => ({ option_type: 'text', prompt_type: 'audio' });
      Selection.fillQuizOptions = () => {
        window.jQuery('#ll-tools-flashcard').append('<button data-word-id="704">Road</button><button data-word-id="900">Table</button>');
        window.__choices = [...document.querySelectorAll('#ll-tools-flashcard button')];
        return Promise.resolve({ ready: true });
      };
      window.FlashcardAudio.setTargetWordAudio = word => {
        window.__mounts.push(word.id);
        const failed = window.__mounts.length <= 2 || (outcome === 'manual retry' && window.__mounts.length === 3);
        window.__mountedAudio?.remove();
        const audio = document.createElement('audio');
        Object.defineProperties(audio, {
          error: { value: failed ? { code: 2 } : null },
          readyState: { value: failed ? 0 : 3 },
          networkState: { value: failed ? 3 : 1 }
        });
        document.querySelector('#ll-tools-flashcard').append(audio);
        window.__mountedAudio = audio;
        return Promise.resolve(audio);
      };
      window.FlashcardAudio.getCurrentTargetAudio = () => window.__mountedAudio;
      window.FlashcardAudio.waitForAudioPlayable = audio => Promise.resolve(!audio.error && audio.readyState >= 2);
      window.FlashcardAudio.playAudio = () => Promise.resolve();
      Main.runQuizRound();
    }, outcome);

    // The first two requests fail in the same turn. Neither a third request
    // nor a visible error should happen until the recovery delay has elapsed.
    expect(await page.evaluate(() => [window.__mounts, window.__resultsVisits])).toEqual([[704, 704], 0]);
    if (outcome === 'close during backoff') {
      await page.evaluate(() => {
        const { State } = window.LLFlashcards;
        State.widgetActive = false;
        State.forceTransitionTo(State.STATES.IDLE, 'Closed while waiting for prompt recovery');
      });
    }
    await page.clock.runFor(5000);
    if (outcome === 'manual retry') {
      await expect(page.locator('#restart-quiz')).toBeVisible();
      await expect(page.locator('#quiz-results-message')).toHaveText('No se pudo reproducir el audio.');
      expect(await page.evaluate(() => [window.__mounts, window.__shownWordIds])).toEqual([[704, 704, 704], []]);
      await page.locator('#restart-quiz').evaluate(button => button.click());
    }
    const closed = outcome === 'close during backoff';
    const manual = outcome === 'manual retry';
    await expect(page.locator('#restart-quiz')).toBeHidden();
    expect(await page.evaluate(() => ({
      mounts: window.__mounts,
      shown: window.__shownWordIds,
      results: window.__resultsVisits,
      selections: window.__targetSelectionCalls,
      score: window.LLFlashcards.State.quizResults.correctOnFirstTry,
      sameChoices: window.__choices.every((el, i) => el === document.querySelectorAll('#ll-tools-flashcard button')[i])
    }))).toEqual({
      mounts: Array(closed ? 2 : manual ? 4 : 3).fill(704),
      shown: closed ? [] : [704], results: manual ? 1 : 0,
      selections: 1, score: 5, sameChoices: true
    });
  });
}

test('prompt-audio retry remounts a failed foreground element without another preload probe', async ({ page }) => {
  await mountRenderedImageReadinessHarness(page);

  await page.evaluate(() => {
    const target = {
      id: 702,
      title: 'Donkey',
      audio: 'https://media.test/donkey.m4a',
      __categoryName: 'Kitchen'
    };
    const initialAudio = { readyState: 0, error: { code: 2 } };
    const retryAudio = { readyState: 3, error: null };

    window.__targets = [target];
    window.__currentTarget = null;
    window.__shownWordIds = [];
    window.__mountedTargetAudio = null;
    window.__targetMountCalls = 0;
    window.__targetLoaderRetryCalls = 0;

    window.LLFlashcards.Util.getPromptAudioUrl = (word) => String((word && word.audio) || '');
    window.LLFlashcards.Selection.getCategoryConfig = () => ({
      option_type: 'text',
      prompt_type: 'audio',
      learning_supported: true
    });
    window.LLFlashcards.Selection.getCurrentDisplayMode = () => 'text';
    window.LLFlashcards.Selection.selectTargetWordAndCategory = () => {
      const next = window.__targets.length ? window.__targets.shift() : null;
      window.__currentTarget = next;
      return next;
    };
    window.LLFlashcards.Selection.fillQuizOptions = (targetWord) => {
      window.jQuery('#ll-tools-flashcard')
        .empty()
        .append(
          window.jQuery('<div class="flashcard-container text-based"></div>')
            .attr('data-word-id', String(targetWord.id))
            .text(targetWord.title)
        );
      return Promise.resolve({ ready: true, failedWordIds: [] });
    };

    window.FlashcardLoader.loadResourcesForWord = () => Promise.resolve({
      ready: true,
      audioReady: true,
      imageReady: true,
      audio: { ready: true, skipped: true }
    });
    window.FlashcardLoader.loadAudio = () => {
      window.__targetLoaderRetryCalls += 1;
      return Promise.resolve({ ready: false, attempts: 1 });
    };

    window.FlashcardAudio.setTargetWordAudio = () => {
      window.__targetMountCalls += 1;
      window.__mountedTargetAudio = window.__targetMountCalls === 1 ? initialAudio : retryAudio;
      return Promise.resolve(window.__mountedTargetAudio);
    };
    window.FlashcardAudio.getCurrentTargetAudio = () => window.__mountedTargetAudio;
    window.FlashcardAudio.waitForAudioPlayable = (audio) => Promise.resolve(
      !!(audio && audio.readyState >= 2 && !audio.error)
    );

    const state = window.LLFlashcards.State;
    state.currentFlowState = state.STATES.QUIZ_READY;
    state.wordsByCategory = { Kitchen: [target] };
    state.currentCategory = state.wordsByCategory.Kitchen;
    state.currentCategoryName = 'Kitchen';
    window.wordsByCategory = state.wordsByCategory;
  });

  await page.evaluate(() => {
    window.LLFlashcards.Main.runQuizRound();
  });
  await page.waitForFunction(() => window.LLFlashcards.State.getState() === 'showing_question');

  const result = await page.evaluate(() => ({
    shownWordIds: window.__shownWordIds.slice(),
    targetMountCalls: window.__targetMountCalls,
    targetLoaderRetryCalls: window.__targetLoaderRetryCalls,
    remainingWordIds: window.LLFlashcards.State.wordsByCategory.Kitchen.map((word) => Number(word.id))
  }));

  expect(result.shownWordIds).toEqual([702]);
  expect(result.targetMountCalls).toBe(2);
  expect(result.targetLoaderRetryCalls).toBe(0);
  expect(result.remainingWordIds).toEqual([702]);
});


for (const mode of ['learning', 'self-check', 'gender']) {
  test(`unsupported ${mode}-only lesson never falls back to disabled Practice`, async ({ page }) => {
    await mountRestartHarness(page);
    const result = await page.evaluate(async (requestedMode) => {
      window.llToolsFlashcardsData.availableModes = [requestedMode];
      window.LLFlashcards.Selection.isLearningSupportedForCategories = () => false;
      window.LLFlashcards.Selection.isSelfCheckSupportedForCategories = () => false;
      window.LLFlashcards.Selection.isGenderSupportedForCategories = () => false;
      window.__lessonModeAttempts = [];
      window.FlashcardLoader.beginQuizAttempt = (mode) => window.__lessonModeAttempts.push(mode);
      window.LLFlashcards.Main.switchMode(requestedMode);
      const switchState = window.LLFlashcards.State.getState();
      await window.LLFlashcards.Main.initFlashcardWidget(['Kitchen'], requestedMode);
      return { attempts: window.__lessonModeAttempts, switchState };
    }, mode);
    expect(result.attempts).toEqual([]);
    expect(result.switchState).toBe('showing_results');
  });
}

test('unsupported requested lesson mode falls back to another enabled supported mode', async ({ page }) => {
  await mountRestartHarness(page);
  await page.evaluate(() => {
    window.llToolsFlashcardsData.availableModes = ['learning', 'practice'];
    window.LLFlashcards.Selection.isLearningSupportedForCategories = () => false;
    window.__lessonModeAttempts = [];
    window.FlashcardLoader.beginQuizAttempt = (mode) => window.__lessonModeAttempts.push(mode);
    window.LLFlashcards.Main.switchMode('learning');
  });
  await expect.poll(() => page.evaluate(() => window.__lessonModeAttempts)).toEqual(['practice']);
});
