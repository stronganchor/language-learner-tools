const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const utilSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/util.js'),
  'utf8'
);
const cardsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/cards.js'),
  'utf8'
);
const selectionSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/selection.js'),
  'utf8'
);
const optionConflictsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/option-conflicts.js'),
  'utf8'
);
const optionsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/options.js'),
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
const practiceSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/modes/practice.js'),
  'utf8'
);
const resultsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/results.js'),
  'utf8'
);
const learningSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/modes/learning.js'),
  'utf8'
);
const domSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/dom.js'),
  'utf8'
);

async function mountSelectionHarness(page, options = {}) {
  const maxCards = Number.isFinite(Number(options.maxCards))
    ? Math.max(1, Number(options.maxCards))
    : null;

  const data = {
    categories: Array.isArray(options.categories) ? options.categories : [],
    wordsByCategory: options.wordsByCategory || {},
    optionWordsByCategory: options.optionWordsByCategory || options.wordsByCategory || {},
    targetCategoryName: String(options.targetCategoryName || ''),
    desiredCount: Number(options.desiredCount || 4),
    maxCards,
    state: Object.assign({
      DEFAULT_DISPLAY_MODE: 'image',
      ROUNDS_PER_CATEGORY: 2,
      isFirstRound: false,
      isLearningMode: false,
      isListeningMode: false,
      isGenderMode: false,
      isSelfCheckMode: false,
      currentCategoryName: String(options.targetCategoryName || ''),
      currentCategory: [],
      categoryNames: [],
      initialCategoryNames: [],
      categoryRepetitionQueues: {},
      categoryRoundCount: {},
      completedCategories: {},
      quizResults: { correctOnFirstTry: 0, incorrect: [], wordAttempts: {} },
      wrongIndexes: [],
      currentCategoryRoundCount: 0,
      usedWordIDs: [],
      lastWordShownId: null
    }, options.state || {})
  };

  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-header"><span id="ll-tools-category-display"></span></div>
    <div id="ll-tools-flashcard-content">
      <div id="ll-tools-prompt"></div>
      <div id="ll-tools-flashcard"></div>
    </div>
  `);
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate((bootstrap) => {
    window.llToolsFlashcardsData = {
      categories: bootstrap.categories
    };
    window.wordsByCategory = bootstrap.wordsByCategory;
    window.optionWordsByCategory = bootstrap.optionWordsByCategory;

    const State = Object.assign({}, bootstrap.state);
    State.currentCategory = bootstrap.wordsByCategory[bootstrap.targetCategoryName] || [];
    State.wordsByCategory = bootstrap.wordsByCategory || {};
    State.categoryNames = Array.isArray(State.categoryNames) && State.categoryNames.length
      ? State.categoryNames.slice()
      : Object.keys(bootstrap.wordsByCategory || {});

    window.LLFlashcards = {
      State,
      Util: {
        randomlySort: function (items) {
          return Array.isArray(items) ? items.slice() : [];
        }
      },
      Cards: {
        appendWordToContainer: function (word) {
          const $card = window.jQuery('<div>', {
            class: 'flashcard-container',
            'data-word-id': String((word && word.id) || ''),
            'data-word-image': String((word && word.image) || ''),
            'data-word-label': String((word && (word.__resolvedOptionLabel || word.label || word.title)) || '')
          });
          window.jQuery('#ll-tools-flashcard').append($card);
          return $card;
        },
        addClickEventToCard: function () {}
      },
      Dom: {
        updateCategoryNameDisplay: function () {}
      },
      LearningMode: {
        getChoiceCount: function () {
          return Number(bootstrap.desiredCount || 4);
        }
      }
    };

    window.FlashcardLoader = {
      loadResourcesForWord: function () {}
    };

    window.FlashcardOptions = {
      categoryOptionsCount: {
        [bootstrap.targetCategoryName]: Number(bootstrap.desiredCount || 4)
      },
      canAddMoreCards: function () {
        if (Number.isFinite(bootstrap.maxCards)) {
          const count = document.querySelectorAll('#ll-tools-flashcard .flashcard-container').length;
          return count < Number(bootstrap.maxCards);
        }
        return true;
      }
    };
  }, data);

  if (options.realDom) {
    await page.addScriptTag({ content: domSource });
  }
  if (options.realOptionLabels) {
    await page.addScriptTag({ content: options.utilSource || utilSource });
    await page.evaluate(() => {
      // Stabilize ordering without replacing either label resolver or renderer.
      window.LLFlashcards.Util.randomlySort = (items) => Array.isArray(items) ? items.slice() : [];
      Math.random = () => 0.999;
      window.llToolsFlashcardsData.imageSize = 'small';
    });
    await page.addScriptTag({ content: cardsSource });
  }
  if (options.realOptionConflicts) {
    await page.addScriptTag({ content: optionConflictsSource });
  }
  await page.addScriptTag({ content: selectionSource });
}

async function mountPracticeModeHarness(page, options = {}) {
  const state = Object.assign({
    currentCategoryName: '',
    categoryNames: [],
    initialCategoryNames: [],
    wordsByCategory: {},
    categoryRepetitionQueues: {},
    practiceForcedReplays: {},
    completedCategories: {},
    lastWordShownId: null,
    isFirstRound: false,
    widgetActive: true
  }, options.state || {});

  await page.goto('about:blank');
  await page.evaluate((bootstrap) => {
    window.__practiceStartQuizRoundCalls = 0;
    window.__practiceShowResultsCalls = 0;
    window.__practiceLastTransition = null;
    window.llToolsFlashcardsData = Object.assign({
      isUserLoggedIn: !!bootstrap.isUserLoggedIn
    }, bootstrap.flashcardsData || {});

    window.LLFlashcards = {
      State: Object.assign({
        STATES: {
          SHOWING_RESULTS: 'showing_results'
        },
        transitionTo: function (state, reason) {
          window.__practiceLastTransition = { state, reason };
          return true;
        }
    }, bootstrap.state),
      Selection: {
        hasPracticeBridgeWordAvailable: function () {
          return !!bootstrap.hasPracticeBridgeWordAvailable;
        }
      },
      Results: {
        showResults: function () {
          window.__practiceShowResultsCalls += 1;
        }
      },
      Util: {
        randomInt: function (min) {
          return Number(min) || 0;
        }
      },
      Modes: {}
    };
    window.FlashcardOptions = bootstrap.flashcardOptions || {};
    window.FlashcardLoader = bootstrap.flashcardLoader || null;
  }, {
    state,
    hasPracticeBridgeWordAvailable: !!options.hasPracticeBridgeWordAvailable,
    flashcardOptions: options.flashcardOptions || {},
    flashcardsData: options.flashcardsData || {},
    flashcardLoader: options.flashcardLoader || null,
    isUserLoggedIn: !!options.isUserLoggedIn
  });

  await page.addScriptTag({ content: practiceSource });
}

async function mountPracticeExposureHarness(page, options = {}) {
  const categoryName = String(options.categoryName || 'Actions');

  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-content">
      <div id="ll-tools-prompt"></div>
      <div id="ll-tools-flashcard"></div>
      <button id="ll-tools-repeat-flashcard" type="button"></button>
    </div>
  `);
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate((bootstrap) => {
    const noop = function () {};

    window.__LLFlashcardsMainLoaded = false;
    window.llToolsFlashcardsData = {
      isUserLoggedIn: true,
      categories: [
        {
          id: 1,
          name: bootstrap.categoryName,
          prompt_type: 'audio',
          option_type: 'image'
        }
      ]
    };
    window.llToolsStudyPrefs = {
      starredWordIds: [],
      starred_word_ids: [],
      starMode: 'normal',
      star_mode: 'normal'
    };

    window.LLFlashcards = {
      State: {
        STATES: {
          PROCESSING_ANSWER: 'processing_answer',
          QUIZ_READY: 'quiz_ready'
        },
        canProcessAnswer: function () {
          return true;
        },
        getState: function () {
          return 'quiz_ready';
        },
        transitionTo: function () {
          return true;
        },
        forceTransitionTo: function () {
          return true;
        },
        clearActiveTimeouts: noop,
        currentCategoryName: bootstrap.categoryName,
        currentPromptType: 'audio',
        currentOptionType: 'image',
        categoryRoundCount: {
          [bootstrap.categoryName]: 0
        },
        categoryRepetitionQueues: {},
        practiceForcedReplays: {},
        usedWordIDs: [],
        completedCategories: {},
        wrongIndexes: [],
        userClickedCorrectAnswer: false,
        hadWrongAnswerThisTurn: false,
        quizResults: { correctOnFirstTry: 0, incorrect: [], wordAttempts: {} },
        isLearningMode: false,
        isListeningMode: false,
        isGenderMode: false,
        isSelfCheckMode: false,
        widgetActive: true,
        wordsByCategory: {
          [bootstrap.categoryName]: []
        },
        categoryNames: [bootstrap.categoryName]
      },
      Util: {
        randomInt: function (min) {
          return Number(min) || 0;
        }
      },
      Dom: {
        updateSimpleProgress: noop,
        restoreHeaderUI: noop,
        clearRepeatButtonBinding: noop,
        updateCategoryNameDisplay: noop
      },
      Effects: {
        startConfetti: noop
      },
      Selection: {
        getCategoryConfig: function () {
          return { option_type: 'image', prompt_type: 'audio' };
        },
        getCurrentDisplayMode: function () {
          return 'image';
        }
      },
      Cards: {},
      Results: {
        hideResults: noop,
        showResults: noop
      },
      StateMachine: {},
      Modes: {},
      ProgressTracker: {
        trackWordExposure: noop,
        trackWordOutcome: noop
      }
    };

    window.FlashcardAudio = {
      initializeAudio: noop,
      playFeedback: noop,
      pauseAllAudio: noop,
      getCorrectAudioURL: function () { return ''; },
      getWrongAudioURL: function () { return ''; }
    };
    window.FlashcardLoader = {
      loadAudio: noop
    };
    window.FlashcardOptions = {
      initializeOptionsCount: noop
    };
  }, {
    categoryName
  });

  await page.addScriptTag({ content: practiceSource });
  await page.addScriptTag({ content: mainSource });
}

test('practice mode rotates logged-in prompts by exposure count', async ({ page }) => {
  await mountPracticeModeHarness(page, { isUserLoggedIn: true });

  const outcome = await page.evaluate(() => {
    const target = {
      id: 901,
      title: 'Walking',
      practice_exposure_count: 1,
      practice_correct_recording_types: ['question'],
      practice_recording_types: ['question', 'isolation', 'introduction'],
      audio_files: [
        { recording_type: 'question', url: 'https://audio.test/question.mp3' },
        { recording_type: 'isolation', url: 'https://audio.test/isolation.mp3' },
        { recording_type: 'introduction', url: 'https://audio.test/introduction.mp3' }
      ]
    };

    window.LLFlashcards.Modes.Practice.configureTargetAudio(target);

    return {
      type: target.__practiceRecordingType,
      audio: target.__runtimePromptAudio
    };
  });

  expect(outcome).toEqual({
    type: 'isolation',
    audio: 'https://audio.test/isolation.mp3'
  });
});

test('practice mode uses prompt-card question audio instead of stale answer audio', async ({ page }) => {
  await mountPracticeModeHarness(page, {
    state: {
      currentPromptType: 'image_audio'
    }
  });

  const outcome = await page.evaluate(() => {
    Object.assign(window.LLFlashcards.Util, {
      isPromptCard: function (word) {
        return !!(word && (word.is_prompt_card || word.prompt_card_id));
      },
      promptTypeHasAudio: function (promptType) {
        return promptType === 'audio' || promptType === 'image_audio';
      },
      getPromptAudioUrl: function (word) {
        if (!word) return '';
        if (word.__runtimePromptAudio) return String(word.__runtimePromptAudio);
        if (word.prompt_audio) return String(word.prompt_audio);
        return word.is_prompt_card ? '' : String(word.audio || '');
      }
    });

    const target = {
      id: 911,
      title: 'Horse or donkey',
      is_prompt_card: true,
      audio: 'https://audio.test/horse-answer.mp3',
      prompt_audio: 'https://audio.test/is-this-horse-or-donkey.mp3',
      __runtimePromptAudio: 'https://audio.test/stale-answer.mp3'
    };

    window.LLFlashcards.Modes.Practice.configureTargetAudio(target);

    return {
      runtimePromptAudio: target.__runtimePromptAudio,
      answerAudio: target.audio,
      promptRecordingType: target.__promptRecordingType || ''
    };
  });

  expect(outcome).toEqual({
    runtimePromptAudio: 'https://audio.test/is-this-horse-or-donkey.mp3',
    answerAudio: 'https://audio.test/horse-answer.mp3',
    promptRecordingType: ''
  });
});

test('practice mode advances the next prompt on the same page after tracking an exposure', async ({ page }) => {
  await mountPracticeExposureHarness(page);

  const outcome = await page.evaluate(() => {
    const target = {
      id: 902,
      title: 'Walking',
      audio: 'https://audio.test/question.mp3',
      practice_exposure_count: 0,
      practice_correct_recording_types: [],
      practice_recording_types: ['question', 'isolation', 'introduction'],
      audio_files: [
        { recording_type: 'question', url: 'https://audio.test/question.mp3' },
        { recording_type: 'isolation', url: 'https://audio.test/isolation.mp3' },
        { recording_type: 'introduction', url: 'https://audio.test/introduction.mp3' }
      ]
    };

    window.LLFlashcards.State.wordsByCategory.Actions = [target];
    window.LLFlashcards.Modes.Practice.configureTargetAudio(target);
    const firstType = target.__practiceRecordingType;

    const $wrong = window.jQuery('<div class="flashcard-container"></div>').appendTo('#ll-tools-flashcard');
    window.LLFlashcards.Main.onWrongAnswer(target, 1, $wrong);

    delete target.__practiceRecordingType;
    delete target.__practiceRecordingText;
    window.LLFlashcards.Modes.Practice.configureTargetAudio(target);

    return {
      firstType,
      nextType: target.__practiceRecordingType,
      exposureCount: Number(target.practice_exposure_count) || 0
    };
  });

  expect(outcome).toEqual({
    firstType: 'question',
    nextType: 'isolation',
    exposureCount: 1
  });
});

test('a single new Learn target can use another answer from its lesson without introducing it', async ({ page }) => {
  const target = { id: 101, title: 'Lamb', image: 'https://img.test/lamb.jpg', __categoryName: 'Animals' };
  const distractor = { id: 102, title: 'Calf', image: 'https://img.test/calf.jpg' };
  await mountSelectionHarness(page, {
    categories: [{ name: 'Animals', prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: 'Animals',
    wordsByCategory: { Animals: [target] },
    optionWordsByCategory: { Animals: [target, distractor] },
    state: { isLearningMode: true, wordsToIntroduce: [101], introducedWordIDs: [101] }
  });

  const result = await page.evaluate(async (word) => {
    window.llToolsFlashcardsData.lastLaunchPlan = { details: { priority_focus: 'new' } };
    await window.LLFlashcards.Selection.fillQuizOptions(word);
    return {
      answers: Array.from(document.querySelectorAll('.flashcard-container'), el => Number(el.dataset.wordId)),
      targets: window.LLFlashcards.State.wordsToIntroduce
    };
  }, target);
  expect(result).toEqual({ answers: [101, 102], targets: [101] });
});

test('practice options stay within the target category pool', async ({ page }) => {
  const targetCategory = 'Baby animals';
  const otherCategory = 'People';
  const targetWord = { id: 101, title: 'Lamb', label: 'Lamb', image: 'https://img.test/lamb.jpg', audio: 'https://audio.test/lamb.mp3' };
  const sameCategoryDistractor = { id: 102, title: 'Calf', label: 'Calf', image: 'https://img.test/calf.jpg', audio: 'https://audio.test/calf.mp3' };
  const crossCategoryDistractor = { id: 201, title: 'Man', label: 'Man', image: 'https://img.test/man.jpg', audio: 'https://audio.test/man.mp3' };

  await mountSelectionHarness(page, {
    categories: [
      { name: targetCategory, prompt_type: 'audio', option_type: 'image' },
      { name: otherCategory, prompt_type: 'audio', option_type: 'image' }
    ],
    targetCategoryName: targetCategory,
    desiredCount: 5,
    wordsByCategory: {
      [targetCategory]: [targetWord],
      [otherCategory]: [crossCategoryDistractor]
    },
    optionWordsByCategory: {
      [targetCategory]: [targetWord, sameCategoryDistractor],
      [otherCategory]: [crossCategoryDistractor]
    },
    state: {
      categoryNames: [targetCategory, otherCategory]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Baby animals' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([101, 102]);
});

test('option preloads skip unused answer audio without changing audio option modes', async ({ page }) => {
  const observed = {};

  for (const optionType of ['image', 'text_title', 'audio', 'text_audio']) {
    const category = `Preload ${optionType}`;
    const targetWord = {
      id: 1101,
      title: 'Horse',
      label: 'Horse',
      image: 'https://img.test/horse.jpg',
      audio: 'https://audio.test/horse.mp3'
    };
    const distractorWord = {
      id: 1102,
      title: 'Donkey',
      label: 'Donkey',
      image: 'https://img.test/donkey.jpg',
      audio: 'https://audio.test/donkey.mp3'
    };

    await mountSelectionHarness(page, {
      categories: [{ name: category, prompt_type: 'audio', option_type: optionType }],
      targetCategoryName: category,
      desiredCount: 2,
      wordsByCategory: {
        [category]: [targetWord, distractorWord]
      },
      optionWordsByCategory: {
        [category]: [targetWord, distractorWord]
      }
    });

    observed[optionType] = await page.evaluate(async ({ categoryName, target }) => {
      window.__llOptionPreloadCalls = [];
      window.FlashcardLoader.loadResourcesForWord = (word, mode, category, config, options) => {
        window.__llOptionPreloadCalls.push({
          wordId: Number(word && word.id) || 0,
          audioSource: String((options && options.audioSource) || ''),
          skipAudioPreload: !!(options && options.skipAudioPreload),
          skipImagePreload: !!(options && options.skipImagePreload)
        });
        return Promise.resolve({ ready: true, audioReady: true, imageReady: true });
      };

      await window.LLFlashcards.Selection.fillQuizOptions(
        Object.assign({ __categoryName: categoryName }, target)
      );
      return window.__llOptionPreloadCalls.slice();
    }, { categoryName: category, target: targetWord });
  }

  expect(observed.image).toEqual([
    { wordId: 1101, audioSource: 'answer', skipAudioPreload: true, skipImagePreload: false },
    { wordId: 1102, audioSource: 'answer', skipAudioPreload: true, skipImagePreload: false }
  ]);
  expect(observed.text_title).toEqual([
    { wordId: 1101, audioSource: 'answer', skipAudioPreload: true, skipImagePreload: true },
    { wordId: 1102, audioSource: 'answer', skipAudioPreload: true, skipImagePreload: true }
  ]);
  expect(observed.audio).toEqual([
    { wordId: 1101, audioSource: 'answer', skipAudioPreload: false, skipImagePreload: true },
    { wordId: 1102, audioSource: 'answer', skipAudioPreload: false, skipImagePreload: true }
  ]);
  expect(observed.text_audio).toEqual(observed.audio);
});

test('practice options exclude wrong answers with the same translation', async ({ page }) => {
  const targetCategory = 'Actions';
  const targetWord = {
    id: 211,
    title: 'to walk',
    translation: 'caminar',
    image: 'https://img.test/walk.jpg'
  };
  const duplicateTranslationWord = {
    id: 212,
    title: 'to stroll',
    translation: 'caminar',
    image: 'https://img.test/stroll.jpg'
  };
  const distinctTranslationWord = {
    id: 213,
    title: 'to run',
    translation: 'correr',
    image: 'https://img.test/run.jpg'
  };

  await mountSelectionHarness(page, {
    categories: [
      { name: targetCategory, prompt_type: 'audio', option_type: 'image' }
    ],
    targetCategoryName: targetCategory,
    desiredCount: 4,
    wordsByCategory: {
      [targetCategory]: [targetWord]
    },
    optionWordsByCategory: {
      [targetCategory]: [targetWord, duplicateTranslationWord, distinctTranslationWord]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Actions' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([211, 213]);
});

test('practice options exclude duplicate wrong answers with the same active recording-type transcript', async ({ page }) => {
  const targetCategory = 'Actions';
  const targetWord = {
    id: 221,
    title: 'The dog is jumping',
    label: 'The dog is jumping',
    recording_texts_by_type: {
      isolation: 'jumping'
    }
  };
  const firstDuplicateWrongAnswer = {
    id: 222,
    title: 'The cat is walking',
    label: 'The cat is walking',
    recording_texts_by_type: {
      isolation: 'walking'
    }
  };
  const secondDuplicateWrongAnswer = {
    id: 223,
    title: 'The fox is walking',
    label: 'The fox is walking',
    recording_texts_by_type: {
      isolation: 'walking'
    }
  };
  const distinctWrongAnswer = {
    id: 224,
    title: 'The bird is running',
    label: 'The bird is running',
    recording_texts_by_type: {
      isolation: 'running'
    }
  };

  await mountSelectionHarness(page, {
    categories: [
      { name: targetCategory, prompt_type: 'audio', option_type: 'text_title' }
    ],
    targetCategoryName: targetCategory,
    desiredCount: 4,
    wordsByCategory: {
      [targetCategory]: [targetWord]
    },
    optionWordsByCategory: {
      [targetCategory]: [targetWord, firstDuplicateWrongAnswer, secondDuplicateWrongAnswer, distinctWrongAnswer]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Actions', __promptRecordingType: 'isolation' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([221, 222, 224]);
});

test('practice options exclude wrong answers with the same active recording-type transcript', async ({ page }) => {
  const targetCategory = 'Actions';
  const targetWord = {
    id: 301,
    title: 'The dog is walking',
    label: 'The dog is walking',
    recording_texts_by_type: {
      isolation: 'walking',
      introduction: 'the dog is walking'
    }
  };
  const duplicateIsolationWord = {
    id: 302,
    title: 'The cat is walking',
    label: 'The cat is walking',
    recording_texts_by_type: {
      isolation: 'walking',
      introduction: 'the cat is walking'
    }
  };
  const distinctIsolationWord = {
    id: 303,
    title: 'The bird is running',
    label: 'The bird is running',
    recording_texts_by_type: {
      isolation: 'running',
      introduction: 'the bird is running'
    }
  };

  await mountSelectionHarness(page, {
    categories: [
      { name: targetCategory, prompt_type: 'audio', option_type: 'text_title' }
    ],
    targetCategoryName: targetCategory,
    desiredCount: 4,
    wordsByCategory: {
      [targetCategory]: [targetWord]
    },
    optionWordsByCategory: {
      [targetCategory]: [targetWord, duplicateIsolationWord, distinctIsolationWord]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Actions', __practiceRecordingType: 'isolation' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([301, 303]);
});

test('audio-to-text options prefer word translations and de-dupe on the rendered label', async ({ page }) => {
  const category = 'Recording translation labels';
  const targetWord = {
    id: 901,
    title: 'Caminar',
    label: 'Walk',
    translation: 'Walk',
    recording_translations_by_type: {
      isolation: 'Walk now'
    }
  };
  const duplicateRenderedLabel = {
    id: 902,
    title: 'Marchar',
    label: 'Walk',
    translation: 'Walk',
    recording_translations_by_type: {
      isolation: 'March now'
    }
  };
  const distinctRenderedLabel = {
    id: 903,
    title: 'Correr',
    label: 'Run',
    translation: 'Run',
    recording_translations_by_type: {
      isolation: 'Walk now'
    }
  };
  const fallbackLabel = {
    id: 904,
    title: 'Saltar',
    label: 'Jump',
    translation: 'Jump'
  };

  await mountSelectionHarness(page, {
    realOptionLabels: true,
    categories: [{ name: category, prompt_type: 'audio', option_type: 'text_translation' }],
    targetCategoryName: category,
    desiredCount: 4,
    wordsByCategory: {
      [category]: [targetWord]
    },
    optionWordsByCategory: {
      [category]: [targetWord, duplicateRenderedLabel, distinctRenderedLabel, fallbackLabel]
    }
  });

  const picked = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Recording translation labels', __promptRecordingType: 'isolation' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container')).map((el) => ({
      id: Number(el.getAttribute('data-word-id')) || 0,
      label: String(el.querySelector('.quiz-text')?.textContent || '')
    }));
  }, targetWord);

  expect(picked).toEqual([
    { id: 901, label: 'Walk' },
    { id: 903, label: 'Run' },
    { id: 904, label: 'Jump' }
  ]);
});

for (const optionType of ['text_translation', 'image_text_translation', 'text_audio']) {
  for (const recordingType of ['introduction', 'question']) {
    test(`practice ${optionType} keeps concise number and place labels in ${recordingType} rounds`, async ({ page }) => {
      const category = 'Concise practice answers';
      const words = [
        { id: 8971, title: 'Hirıs', translation: '30', introduction: '30', question: 'Otuz nerede?' },
        { id: 9200, title: 'Howtsê', translation: '700', introduction: 'Yedi yüz sayısı nerede?', question: 'Yedi yüz sayısı nerede?' },
        { id: 70804, title: 'Anqara', translation: 'Ankara', introduction: 'Biz bu memlekete Ankara deriz.', question: 'Ankara nerede?' },
        { id: 70808, title: 'Avrûpa', translation: 'Avrupa', introduction: 'Avrupa uzak diyarlardadır.', question: 'Avrupa nerede?' }
      ].map((word) => Object.assign({}, word, {
        label: word.translation,
        image: `data:image/svg+xml,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"><text y="20">${word.id}</text></svg>`)}`,
        audio: `fixture-${word.id}.mp3`,
        recording_translations_by_type: {
          isolation: word.translation,
          introduction: word.introduction,
          question: word.question
        }
      }));
      await mountSelectionHarness(page, {
        realOptionLabels: true,
        categories: [{ name: category, prompt_type: 'audio', option_type: optionType }],
        targetCategoryName: category,
        desiredCount: 4,
        wordsByCategory: { [category]: words },
        optionWordsByCategory: { [category]: words }
      });

      for (const targetWord of words) {
        const rendered = await page.evaluate(({ word, categoryName, type }) => {
          window.jQuery('#ll-tools-flashcard').empty();
          const target = Object.assign({}, word, { __categoryName: categoryName, __promptRecordingType: type });
          window.LLFlashcards.Selection.fillQuizOptions(target);
          return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container')).map((el) => ({
            id: Number(el.getAttribute('data-word-id')),
            label: el.querySelector('.quiz-text')?.textContent || ''
          }));
        }, { word: targetWord, categoryName: category, type: recordingType });
        const expected = [targetWord, ...words.filter((word) => word.id !== targetWord.id)]
          .map((word) => ({ id: word.id, label: word.translation }));
        expect(rendered).toEqual(expected);
      }
    });
  }
}

test('title-only practice options keep target labels despite Turkish recording captions', async ({ page }) => {
  const category = 'Target-language answers';
  const words = [
    { id: 8971, title: 'Hirıs', label: 'Hirıs', translation: '30', recording_translations_by_type: { introduction: 'Otuz sayısı.' } },
    { id: 9200, title: 'Howtsê', label: 'Howtsê', translation: '700', recording_translations_by_type: { introduction: 'Yedi yüz sayısı nerede?' } }
  ];
  await mountSelectionHarness(page, {
    realOptionLabels: true,
    categories: [{ name: category, prompt_type: 'audio', option_type: 'text_title' }],
    targetCategoryName: category,
    desiredCount: 2,
    wordsByCategory: { [category]: words },
    optionWordsByCategory: { [category]: words }
  });
  await page.evaluate(({ word, categoryName }) => {
    window.LLFlashcards.Selection.fillQuizOptions(Object.assign({}, word, {
      __categoryName: categoryName, __promptRecordingType: 'introduction'
    }));
  }, { word: words[0], categoryName: category });
  await expect(page.locator('#ll-tools-flashcard .quiz-text')).toHaveText(['Hirıs', 'Howtsê']);
});

test('alphabet preference projects only known targets, and detects collisions without changing source words', async ({ page }) => {
  await page.addScriptTag({ content: optionConflictsSource });
  await page.addScriptTag({ content: utilSource });
  await page.evaluate(() => {
    window.llZzaConfig = {stored: 'bedirxan', account: true, targetSets: [7970]};
  });
  await page.addScriptTag({path: path.resolve(__dirname, '../../../js/zazaki-alphabet.js')});
  const values = await page.evaluate(() => {
    const word = {id: 1, title: 'Hirıs', label: 'Hirıs', translation: 'Otuz', wordset_ids: [7970]};
    const util = window.LLFlashcards.Util;
    const label = row => util.getEffectiveOptionLabel(row, 'text_title', 'audio');
    const prompt = {id: 2, title: 'İç', label: 'İç', translation: 'Drink', wordset_ids: [8606]};
    return [
      label(word), label(prompt), label({...word, translation: ''}),
      label({...word, translation: '', recording_texts_by_type: {isolation: 'hirıs'}}),
      util.getEffectiveOptionLabel({...word, translation: 'İki'}, 'text_translation', 'audio'),
      window.LLToolsOptionConflicts.wordsConflictForOptions(word, {...prompt, title: 'Hîris'}),
      window.LLToolsOptionConflicts.wordsConflictForOptions(word, {...word, id: 3, translation: ''}),
      window.LLToolsOptionConflicts.wordsConflictForOptions(word, prompt),
      word.title, word.label
    ];
  });
  expect(values).toEqual(['Hîris', 'İç', 'Hirıs', 'Hîris', 'İki', true, true, false, 'Hirıs', 'Hirıs']);
});

test('missing word translation retains the recording then legacy-label fallback', async ({ page }) => {
  await page.goto('about:blank');
  await page.addScriptTag({ content: utilSource });
  const labels = await page.evaluate(() => {
    const resolve = window.LLFlashcards.Util.getEffectiveOptionLabel;
    return ['text_translation', 'image_text_translation', 'text_audio'].map((optionType) => ({
      recording: resolve({ translation: '  ', label: 'Legacy', recording_translations_by_type: { introduction: 'Recording fallback' } }, optionType, 'audio', { promptRecordingType: 'introduction' }),
      legacy: resolve({ translation: '', label: 'Legacy', title: 'Target' }, optionType, 'audio', { promptRecordingType: 'introduction' }),
      title: resolve({ translation: '', label: '', title: 'Target' }, optionType, 'audio', { promptRecordingType: 'introduction' })
    }));
  });
  expect(labels).toEqual(Array(3).fill({ recording: 'Recording fallback', legacy: 'Legacy', title: 'Target' }));
});

test('selection fallback keeps concise word translations without the shared utility', async ({ page }) => {
  const category = 'Fallback number answers';
  const words = [
    { id: 8971, title: 'Hirıs', label: 'Old thirty label', translation: '30', recording_translations_by_type: { question: 'Otuz nerede?' } },
    { id: 9200, title: 'Howtsê', label: 'Old seven hundred label', translation: '700', recording_translations_by_type: { question: 'Yedi yüz sayısı nerede?' } }
  ];
  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'text_translation' }],
    targetCategoryName: category,
    desiredCount: 2,
    wordsByCategory: { [category]: words },
    optionWordsByCategory: { [category]: words }
  });
  const labels = await page.evaluate(({ word, categoryName }) => {
    window.LLFlashcards.Selection.fillQuizOptions(Object.assign({}, word, {
      __categoryName: categoryName, __promptRecordingType: 'question'
    }));
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => el.getAttribute('data-word-label'));
  }, { word: words[0], categoryName: category });
  expect(labels).toEqual(['30', '700']);
});

test('practice options still allow words whose other recording types differ', async ({ page }) => {
  const targetCategory = 'Actions';
  const targetWord = {
    id: 401,
    title: 'The dog is walking',
    label: 'The dog is walking',
    recording_texts_by_type: {
      isolation: 'walking',
      introduction: 'the dog is walking'
    }
  };
  const sameIsolationDifferentIntro = {
    id: 402,
    title: 'The cat is walking',
    label: 'The cat is walking',
    recording_texts_by_type: {
      isolation: 'walking',
      introduction: 'the cat is walking'
    }
  };

  await mountSelectionHarness(page, {
    categories: [
      { name: targetCategory, prompt_type: 'audio', option_type: 'text_title' }
    ],
    targetCategoryName: targetCategory,
    desiredCount: 3,
    wordsByCategory: {
      [targetCategory]: [targetWord]
    },
    optionWordsByCategory: {
      [targetCategory]: [targetWord, sameIsolationDifferentIntro]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Actions', __practiceRecordingType: 'introduction' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([401, 402]);
});

test('option count never drops below two after wrong answers', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent('<div id="ll-tools-flashcard"></div><div id="ll-tools-flashcard-content"></div>');
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(() => {
    window.llToolsFlashcardsData = {
      imageSize: 'small',
      maxOptionsOverride: 9
    };
    window.categoryNames = ['Audio text'];
    window.wordsByCategory = {
      'Audio text': [{ id: 1 }, { id: 2 }]
    };
    window.optionWordsByCategory = {
      'Audio text': [{ id: 1 }, { id: 2 }]
    };
  });
  await page.addScriptTag({ content: optionsSource });

  const nextCount = await page.evaluate(() => {
    window.FlashcardOptions.initializeOptionsCount(2);
    const wrongIndexes = [0];
    return window.FlashcardOptions.calculateNumberOfOptions(wrongIndexes, false, 'Audio text', {
      id: 1,
      progress_status: 'new',
      progress_total_coverage: 0
    });
  });

  expect(nextCount).toBe(2);
});

test('practice option count grows from overall word progress instead of session streaks', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent('<div id="ll-tools-flashcard"></div><div id="ll-tools-flashcard-content"></div>');
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(() => {
    const animals = [{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }, { id: 5 }, { id: 6 }];
    const objects = [{ id: 101 }, { id: 102 }, { id: 103 }, { id: 104 }, { id: 105 }, { id: 106 }];
    window.llToolsFlashcardsData = {
      imageSize: 'small',
      maxOptionsOverride: 9
    };
    window.categoryNames = ['Animals', 'Objects'];
    window.wordsByCategory = {
      Animals: animals,
      Objects: objects
    };
    window.optionWordsByCategory = {
      Animals: animals,
      Objects: objects
    };
  });
  await page.addScriptTag({ content: optionsSource });

  const counts = await page.evaluate(() => {
    window.FlashcardOptions.initializeOptionsCount(2);
    return {
      newWord: window.FlashcardOptions.calculateNumberOfOptions([], true, 'Animals', {
        id: 1,
        progress_status: 'new',
        progress_total_coverage: 0
      }),
      earlyStudiedWord: window.FlashcardOptions.calculateNumberOfOptions([], false, 'Animals', {
        id: 2,
        progress_status: 'studied',
        progress_total_coverage: 1
      }),
      moreStudiedWord: window.FlashcardOptions.calculateNumberOfOptions([], false, 'Animals', {
        id: 3,
        progress_status: 'studied',
        progress_total_coverage: 3
      }),
      masteredWord: window.FlashcardOptions.calculateNumberOfOptions([], false, 'Objects', {
        id: 101,
        progress_status: 'mastered',
        progress_total_coverage: 2
      })
    };
  });

  expect(counts).toEqual({
    newWord: 2,
    earlyStudiedWord: 3,
    moreStudiedWord: 5,
    masteredWord: 6
  });
});

test('practice option count can keep growing during the current session from local exposure progress', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent('<div id="ll-tools-flashcard"></div><div id="ll-tools-flashcard-content"></div>');
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(() => {
    const animals = [{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }, { id: 5 }, { id: 6 }];
    window.llToolsFlashcardsData = {
      imageSize: 'small',
      maxOptionsOverride: 9
    };
    window.categoryNames = ['Animals'];
    window.wordsByCategory = {
      Animals: animals
    };
    window.optionWordsByCategory = {
      Animals: animals
    };
  });
  await page.addScriptTag({ content: optionsSource });

  const counts = await page.evaluate(() => {
    window.FlashcardOptions.initializeOptionsCount(2);
    return {
      initial: window.FlashcardOptions.calculateNumberOfOptions([], true, 'Animals', {
        id: 1,
        progress_status: 'new',
        progress_total_coverage: 0,
        practice_exposure_count: 0
      }),
      afterOneExposure: window.FlashcardOptions.calculateNumberOfOptions([], false, 'Animals', {
        id: 1,
        progress_status: 'new',
        progress_total_coverage: 0,
        practice_exposure_count: 1
      }),
      afterTwoExposures: window.FlashcardOptions.calculateNumberOfOptions([], false, 'Animals', {
        id: 1,
        progress_status: 'new',
        progress_total_coverage: 0,
        practice_exposure_count: 2
      })
    };
  });

  expect(counts).toEqual({
    initial: 2,
    afterOneExposure: 3,
    afterTwoExposures: 4
  });
});

test('practice forced replays downgrade the next option count instead of upgrading it', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent('<div id="ll-tools-flashcard"></div><div id="ll-tools-flashcard-content"></div>');
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(() => {
    const animals = [{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }, { id: 5 }, { id: 6 }];
    window.llToolsFlashcardsData = {
      imageSize: 'small',
      maxOptionsOverride: 9
    };
    window.categoryNames = ['Animals'];
    window.wordsByCategory = {
      Animals: animals
    };
    window.optionWordsByCategory = {
      Animals: animals
    };
  });
  await page.addScriptTag({ content: optionsSource });

  const counts = await page.evaluate(() => {
    window.FlashcardOptions.initializeOptionsCount(2);
    return {
      regularReplayCandidate: window.FlashcardOptions.calculateNumberOfOptions([], false, 'Animals', {
        id: 1,
        progress_status: 'new',
        progress_total_coverage: 0,
        practice_exposure_count: 1
      }),
      forcedReplayCandidate: window.FlashcardOptions.calculateNumberOfOptions([], false, 'Animals', {
        id: 1,
        progress_status: 'new',
        progress_total_coverage: 0,
        practice_exposure_count: 1,
        __practiceForcedReplay: true
      }),
      minimumForcedReplay: window.FlashcardOptions.calculateNumberOfOptions([], false, 'Animals', {
        id: 2,
        progress_status: 'new',
        progress_total_coverage: 0,
        practice_exposure_count: 0,
        __practiceForcedReplay: true
      })
    };
  });

  expect(counts).toEqual({
    regularReplayCandidate: 3,
    forcedReplayCandidate: 2,
    minimumForcedReplay: 2
  });
});

test('practice mode calculates option count from the selected target word', async ({ page }) => {
  await mountPracticeModeHarness(page, {
    state: {
      currentCategoryName: 'Animals',
      wrongIndexes: [1],
      isFirstRound: false
    }
  });

  const outcome = await page.evaluate(() => {
    const picked = {
      id: 101,
      __categoryName: 'Objects',
      progress_status: 'mastered',
      progress_total_coverage: 4
    };

    window.__practiceOptionCountArgs = null;
    window.FlashcardOptions.calculateNumberOfOptions = function (wrongIndexes, isFirstRound, categoryName, targetWord) {
      window.__practiceOptionCountArgs = {
        wrongIndexes: Array.isArray(wrongIndexes) ? wrongIndexes.slice() : [],
        isFirstRound: !!isFirstRound,
        categoryName: String(categoryName || ''),
        targetWordId: Number(targetWord && targetWord.id) || 0
      };
      return 6;
    };
    window.LLFlashcards.Selection.selectTargetWordAndCategory = function () {
      return picked;
    };

    const selected = window.LLFlashcards.Modes.Practice.selectTargetWord();
    return {
      selectedWordId: Number(selected && selected.id) || 0,
      args: window.__practiceOptionCountArgs
    };
  });

  expect(outcome).toEqual({
    selectedWordId: 101,
    args: {
      wrongIndexes: [1],
      isFirstRound: false,
      categoryName: 'Objects',
      targetWordId: 101
    }
  });
});

test('practice selector marks forced replays so the next round can downgrade options', async ({ page }) => {
  const category = 'Replay category';
  const replayWord = {
    id: 2051,
    title: 'Replay word',
    label: 'Replay word',
    image: 'https://img.test/replay-option-word.jpg',
    audio: 'https://audio.test/replay-option-word.mp3'
  };
  const otherWord = {
    id: 2052,
    title: 'Other word',
    label: 'Other word',
    image: 'https://img.test/other-option-word.jpg',
    audio: 'https://audio.test/other-option-word.mp3'
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    wordsByCategory: {
      [category]: [replayWord, otherWord]
    },
    optionWordsByCategory: {
      [category]: [replayWord, otherWord]
    },
    state: {
      categoryNames: [category],
      currentCategoryName: category,
      currentCategoryRoundCount: 1,
      categoryRoundCount: {
        [category]: 1
      },
      categoryRepetitionQueues: {
        [category]: [{ wordData: replayWord, reappearRound: 0, forceReplay: true }]
      },
      lastWordShownId: otherWord.id
    }
  });

  const targetMeta = await page.evaluate(() => {
    const target = window.LLFlashcards.Selection.selectTargetWordAndCategory();
    return target ? {
      id: Number(target.id) || 0,
      categoryName: String(target.__categoryName || ''),
      isForcedReplay: !!target.__practiceForcedReplay
    } : null;
  });

  expect(targetMeta).toEqual({
    id: 2051,
    categoryName: category,
    isForcedReplay: true
  });
});

test('several wrong guesses in one Practice round schedule one clean replay', async ({ page }) => {
  const category = 'Replay marker category';
  await mountPracticeModeHarness(page, {
    state: {
      currentCategoryName: category,
      categoryRoundCount: {
        [category]: 2
      },
      categoryRepetitionQueues: {},
      practiceForcedReplays: {}
    }
  });

  const queueState = await page.evaluate(() => {
    const targetWord = {
      id: 2071,
      title: 'Replay marker word'
    };
    const { Practice } = window.LLFlashcards.Modes;
    let draws = 0;
    window.LLFlashcards.Util.randomInt = min => { draws++; return min; };
    Practice.onWrongAnswer({ targetWord });
    Practice.onWrongAnswer({ targetWord });
    window.LLFlashcards.State.wrongIndexes = [1, 2];
    Practice.onCorrectAnswer({ targetWord });
    const queue = window.LLFlashcards.State.categoryRepetitionQueues['Replay marker category'] || [];
    const queued = queue[0] || {};
    return {
      draws,
      forcedReplayCount: Number(window.LLFlashcards.State.practiceForcedReplays['2071']) || 0,
      queueLength: queue.length,
      forceReplay: !!queued.forceReplay,
      needsCleanReplay: !!queued.needsCleanReplay
    };
  });

  expect(queueState).toEqual({
    draws: 1,
    forcedReplayCount: 1,
    queueLength: 1,
    forceReplay: true,
    needsCleanReplay: true
  });
});

async function selectPracticeAcrossLessons(page, {draw, wordsPerLesson, missedRounds, selection}) {
  const categories = wordsPerLesson.map((_, index) => ({
    id: index + 1,
    name: 'Lesson ' + (index + 1),
    prompt_type: 'text_title',
    option_type: 'text_title'
  }));
  const names = categories.filter(category => !selection || selection.categoryIds.includes(category.id)).map(category => category.name);
  const words = Object.fromEntries(categories.map(category => [
    category.name,
    Array.from({length: wordsPerLesson[category.id - 1]}, (_, index) => ({
      id: category.id * 100 + index, title: category.name + ' target ' + index
    }))
  ]));
  const optionWords = Object.fromEntries(categories.map(category => [
    category.name,
    [...words[category.name], {id: category.id * 100 + 99, title: 'Distractor ' + category.id}]
  ]));
  await mountSelectionHarness(page, {
    categories,
    wordsByCategory: words,
    optionWordsByCategory: optionWords,
    targetCategoryName: names[0],
    state: {isFirstRound: true, firstCategoryName: names[0], categoryNames: names, initialCategoryNames: names}
  });
  await page.addScriptTag({content: practiceSource});

  const targets = await page.evaluate(({draw, limit, missedRounds, selection}) => {
    Math.random = () => draw;
    const {Modes, Selection, State} = window.LLFlashcards;
    if (selection) {
      window.llToolsFlashcardsData.logicalSessionWordIds = selection.wordIds;
      window.llToolsStudyPrefs = {starMode: 'only', starredWordIds: selection.starredWordIds};
    }
    Modes.Practice.initialize();
    const selected = [];
    for (let i = 0; i < limit; i++) {
      const target = Selection.selectTargetWordAndCategory();
      if (!target) break;
      const missed = missedRounds.includes(i);
      State.wrongIndexes = missed ? [0] : [];
      if (missed) Modes.Practice.onWrongAnswer({targetWord: target});
      Modes.Practice.onCorrectAnswer({targetWord: target, hadWrongThisTurn: missed});
      const attempts = State.quizResults.wordAttempts[target.id] || {seen: 0, clean: 0, hadWrong: false};
      State.quizResults.wordAttempts[target.id] = {
        seen: attempts.seen + 1,
        clean: attempts.clean + Number(!missed),
        hadWrong: attempts.hadWrong || missed,
        needsCleanReplay: missed
      };
      selected.push({id: target.id, category: target.__categoryName, replay: !!target.__practiceForcedReplay});
      State.isFirstRound = false;
      if (selection && selected[selected.length - 1].replay) break;
    }
    return selected;
  }, {draw, limit: wordsPerLesson.reduce((total, count) => total + count, 0) + missedRounds.length + 3, missedRounds, selection});

  for (const target of targets) {
    expect(words[target.category]?.some(word => word.id === target.id)).toBe(true);
  }
  return targets;
}

for (const [draw, expectedGap] of [[0, 2], [0.999, 4]]) {
  test(`cross-category Practice spaces each of two missed targets by ${expectedGap} intervening rounds`, async ({ page }) => {
    const targets = await selectPracticeAcrossLessons(page, {draw, wordsPerLesson: Array(8).fill(1), missedRounds: [0, 1]});
    const firstMiss = targets[0].id;
    const secondMiss = targets[1].id;
    expect(secondMiss).not.toBe(firstMiss);
    expect(targets.findIndex(target => target.id === firstMiss && target.replay) - 1).toBe(expectedGap);
    expect(targets.findIndex(target => target.id === secondMiss && target.replay) - 2).toBe(expectedGap);
    expect(targets.filter(target => target.replay).map(target => target.id)).toEqual([firstMiss, secondMiss]);
    expect(targets.filter(target => !target.replay).map(target => target.id).sort((a, b) => a - b))
      .toEqual([100, 200, 300, 400, 500, 600, 700, 800]);
  });
}

test('cross-category Practice uses fresh targets from the next lesson rather than repeating an old filler', async ({ page }) => {
  const targets = await selectPracticeAcrossLessons(page, {draw: 0, wordsPerLesson: [2, 5], missedRounds: [1]});
  expect(targets.slice(0, 5).map(target => [target.id, target.replay]))
    .toEqual([[100, false], [101, false], [200, false], [201, false], [101, true]]);
  expect(targets.filter(target => !target.replay).map(target => target.id)).toEqual([100, 101, 200, 201, 202, 203, 204]);
});

test('cross-category Practice spaces starred replays with selected and starred words only', async ({ page }) => {
  const targets = await selectPracticeAcrossLessons(page, {
    draw: 0,
    wordsPerLesson: [2, 3, 1],
    missedRounds: [1],
    selection: {
      categoryIds: [1, 2],
      // 200 is unstarred, 201 is out of the plan, and 300 belongs to a cached lesson outside the selection.
      wordIds: [100, 101, 200, 202, 300],
      starredWordIds: [100, 101, 201, 202, 300]
    }
  });
  expect(targets.map(target => [target.id, target.replay]))
    .toEqual([[100, false], [101, false], [202, false], [100, false], [101, true]]);
});

test('cross-category Practice keeps a missed replay queued and finishes with the only legal bridge', async ({ page }) => {
  const targets = await selectPracticeAcrossLessons(page, {draw: 0.999, wordsPerLesson: [1, 1], missedRounds: [0, 2]});
  expect(targets.map(target => [target.id, target.replay]))
    .toEqual([[100, false], [200, false], [100, true], [200, false], [100, true]]);
});

test('practice selector bridges to an already covered word before replaying the wrong word', async ({ page }) => {
  const replayCategory = 'Replay category';
  const bridgeCategory = 'Bridge category';
  const replayWord = {
    id: 2101,
    title: 'Replay word',
    label: 'Replay word',
    image: 'https://img.test/replay-word.jpg',
    audio: 'https://audio.test/replay-word.mp3'
  };
  const bridgeWord = {
    id: 2102,
    title: 'Bridge word',
    label: 'Bridge word',
    image: 'https://img.test/bridge-word.jpg',
    audio: 'https://audio.test/bridge-word.mp3'
  };

  await mountSelectionHarness(page, {
    categories: [
      { name: replayCategory, prompt_type: 'audio', option_type: 'image' },
      { name: bridgeCategory, prompt_type: 'audio', option_type: 'image' }
    ],
    targetCategoryName: replayCategory,
    wordsByCategory: {
      [replayCategory]: [replayWord],
      [bridgeCategory]: [bridgeWord]
    },
    optionWordsByCategory: {
      [replayCategory]: [replayWord],
      [bridgeCategory]: [bridgeWord]
    },
    state: {
      categoryNames: [replayCategory],
      initialCategoryNames: [replayCategory, bridgeCategory],
      currentCategoryName: replayCategory,
      currentCategoryRoundCount: 3,
      categoryRoundCount: {
        [replayCategory]: 3,
        [bridgeCategory]: 1
      },
      categoryRepetitionQueues: {
        [replayCategory]: [{ wordData: replayWord, reappearRound: 0, forceReplay: true }]
      },
      quizResults: {
        correctOnFirstTry: 1,
        incorrect: [2101],
        wordAttempts: {
          2101: { seen: 1, clean: 0, hadWrong: true },
          2102: { seen: 1, clean: 1, hadWrong: false }
        }
      },
      usedWordIDs: [2101, 2102],
      lastWordShownId: 2101
    }
  });

  const targetMeta = await page.evaluate(() => {
    const target = window.LLFlashcards.Selection.selectTargetWordAndCategory();
    return target ? {
      id: Number(target.id) || 0,
      categoryName: String(target.__categoryName || '')
    } : null;
  });

  expect(targetMeta).toEqual({
    id: 2102,
    categoryName: bridgeCategory
  });
});

test('practice selector refuses immediate repeat when no legal bridge word exists', async ({ page }) => {
  const category = 'Replay category';
  const replayWord = {
    id: 2151,
    title: 'Replay word',
    label: 'Replay word',
    image: 'https://img.test/replay-only-word.jpg',
    audio: 'https://audio.test/replay-only-word.mp3'
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    wordsByCategory: {
      [category]: [replayWord]
    },
    optionWordsByCategory: {
      [category]: [replayWord]
    },
    state: {
      categoryNames: [category],
      initialCategoryNames: [category],
      currentCategoryName: category,
      currentCategoryRoundCount: 3,
      categoryRoundCount: {
        [category]: 3
      },
      categoryRepetitionQueues: {
        [category]: [{ wordData: replayWord, reappearRound: 0, forceReplay: true }]
      },
      quizResults: {
        correctOnFirstTry: 0,
        incorrect: [2151],
        wordAttempts: {
          2151: { seen: 1, clean: 0, hadWrong: true }
        }
      },
      usedWordIDs: [2151],
      lastWordShownId: 2151
    }
  });

  const targetId = await page.evaluate(() => {
    const target = window.LLFlashcards.Selection.selectTargetWordAndCategory();
    return target ? Number(target.id) : 0;
  });

  expect(targetId).toBe(0);
});

test('practice selector ends cleanly when no replay is pending instead of adding a bridge word', async ({ page }) => {
  const finishedCategory = 'Finished category';
  const seenOtherCategory = 'Seen category';
  const finishedWord = {
    id: 2171,
    title: 'Finished word',
    label: 'Finished word',
    image: 'https://img.test/finished-word.jpg',
    audio: 'https://audio.test/finished-word.mp3'
  };
  const seenWord = {
    id: 2172,
    title: 'Seen word',
    label: 'Seen word',
    image: 'https://img.test/seen-word.jpg',
    audio: 'https://audio.test/seen-word.mp3'
  };

  await mountSelectionHarness(page, {
    categories: [
      { name: finishedCategory, prompt_type: 'audio', option_type: 'image' },
      { name: seenOtherCategory, prompt_type: 'audio', option_type: 'image' }
    ],
    targetCategoryName: finishedCategory,
    wordsByCategory: {
      [finishedCategory]: [finishedWord],
      [seenOtherCategory]: [seenWord]
    },
    optionWordsByCategory: {
      [finishedCategory]: [finishedWord],
      [seenOtherCategory]: [seenWord]
    },
    state: {
      categoryNames: [finishedCategory],
      initialCategoryNames: [finishedCategory, seenOtherCategory],
      currentCategoryName: finishedCategory,
      currentCategoryRoundCount: 3,
      categoryRoundCount: {
        [finishedCategory]: 3,
        [seenOtherCategory]: 1
      },
      categoryRepetitionQueues: {},
      practiceForcedReplays: {},
      quizResults: {
        correctOnFirstTry: 2,
        incorrect: [],
        wordAttempts: {
          2171: { seen: 1, clean: 1, hadWrong: false },
          2172: { seen: 1, clean: 1, hadWrong: false }
        }
      },
      usedWordIDs: [2171, 2172],
      lastWordShownId: 2171
    }
  });

  const targetId = await page.evaluate(() => {
    const target = window.LLFlashcards.Selection.selectTargetWordAndCategory();
    return target ? Number(target.id) : 0;
  });

  expect(targetId).toBe(0);
});

test('practice selector keeps unloaded categories pending instead of completing them', async ({ page }) => {
  const loadedCategory = 'Loaded category';
  const pendingCategory = 'Pending category';
  const loadedWord = {
    id: 2181,
    title: 'Loaded word',
    label: 'Loaded word',
    image: 'https://img.test/loaded-word.jpg',
    audio: 'https://audio.test/loaded-word.mp3'
  };

  await mountSelectionHarness(page, {
    categories: [
      { name: loadedCategory, prompt_type: 'audio', option_type: 'image' },
      { name: pendingCategory, prompt_type: 'audio', option_type: 'image' }
    ],
    targetCategoryName: loadedCategory,
    wordsByCategory: {
      [loadedCategory]: [loadedWord],
      [pendingCategory]: []
    },
    optionWordsByCategory: {
      [loadedCategory]: [loadedWord],
      [pendingCategory]: []
    },
    state: {
      categoryNames: [loadedCategory, pendingCategory],
      initialCategoryNames: [loadedCategory, pendingCategory],
      currentCategoryName: loadedCategory,
      currentCategory: [loadedWord],
      categoryRoundCount: {
        [loadedCategory]: 1,
        [pendingCategory]: 0
      },
      currentCategoryRoundCount: 1,
      usedWordIDs: [2181],
      completedCategories: {}
    }
  });

  const selectionState = await page.evaluate(() => {
    window.__practiceQueueLoads = [];
    window.FlashcardLoader = {
      isCategoryLoaded(name) {
        return String(name || '') === 'Loaded category';
      }
    };
    window.LLFlashcards.Modes = window.LLFlashcards.Modes || {};
    window.LLFlashcards.Modes.Practice = {
      queueCategoryLoad(name) {
        window.__practiceQueueLoads.push(String(name || ''));
      }
    };

    const target = window.LLFlashcards.Selection.selectTargetWordAndCategory();
    const completed = window.LLFlashcards.State.completedCategories || {};
    return {
      targetId: target ? Number(target.id) : 0,
      pendingCompleted: !!completed['Pending category'],
      queueLoads: Array.isArray(window.__practiceQueueLoads) ? window.__practiceQueueLoads.slice() : []
    };
  });

  expect(selectionState.targetId).toBe(0);
  expect(selectionState.pendingCompleted).toBeFalsy();
  expect(selectionState.queueLoads).toEqual([pendingCategory]);
});

test('practice selector still avoids immediate repeat when another prompt word exists', async ({ page }) => {
  const category = 'Alternate category';
  const replayWord = {
    id: 2201,
    title: 'Replay word',
    label: 'Replay word',
    image: 'https://img.test/replay-word.jpg',
    audio: 'https://audio.test/replay-word.mp3'
  };
  const alternateWord = {
    id: 2202,
    title: 'Alternate word',
    label: 'Alternate word',
    image: 'https://img.test/alternate-word.jpg',
    audio: 'https://audio.test/alternate-word.mp3'
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    wordsByCategory: {
      [category]: [replayWord, alternateWord]
    },
    optionWordsByCategory: {
      [category]: [replayWord, alternateWord]
    },
    state: {
      categoryNames: [category],
      currentCategoryName: category,
      currentCategoryRoundCount: 3,
      categoryRoundCount: {
        [category]: 3
      },
      categoryRepetitionQueues: {
        [category]: [{ wordData: replayWord, reappearRound: 0, forceReplay: true }]
      },
      usedWordIDs: [2201],
      lastWordShownId: 2201
    }
  });

  const targetId = await page.evaluate(() => {
    const target = window.LLFlashcards.Selection.selectTargetWordAndCategory();
    return target ? Number(target.id) : 0;
  });

  expect(targetId).toBe(2202);
});

test('practice mode ends cleanly instead of restarting forever when only the last shown replay remains', async ({ page }) => {
  const category = 'Replay category';
  const replayWord = {
    id: 2251,
    title: 'Replay word',
    label: 'Replay word',
    image: 'https://img.test/replay-practice-word.jpg',
    audio: 'https://audio.test/replay-practice-word.mp3'
  };

  await mountPracticeModeHarness(page, {
    state: {
      currentCategoryName: category,
      categoryNames: [category],
      wordsByCategory: {
        [category]: [replayWord]
      },
      categoryRepetitionQueues: {
        [category]: [{ wordData: replayWord, reappearRound: 0, forceReplay: true }]
      },
      practiceForcedReplays: {
        2251: 1
      },
      lastWordShownId: 2251
    },
    hasPracticeBridgeWordAvailable: false
  });

  const outcome = await page.evaluate(() => {
    window.LLFlashcards.Modes.Practice.handleNoTarget({
      startQuizRound: function () {
        window.__practiceStartQuizRoundCalls += 1;
      }
    });

    return {
      startCalls: window.__practiceStartQuizRoundCalls,
      showResultsCalls: window.__practiceShowResultsCalls,
      transition: window.__practiceLastTransition
    };
  });

  expect(outcome.startCalls).toBe(0);
  expect(outcome.showResultsCalls).toBe(1);
  expect(outcome.transition).toEqual({
    state: 'showing_results',
    reason: 'Practice replay deadlock avoided'
  });
});

test('practice mode waits for pending category loads before showing results', async ({ page }) => {
  await mountPracticeModeHarness(page, {
    state: {
      currentCategoryName: 'Loaded category',
      categoryNames: ['Loaded category', 'Pending category'],
      initialCategoryNames: ['Loaded category', 'Pending category'],
      wordsByCategory: {
        'Loaded category': [],
        'Pending category': []
      },
      categoryRoundCount: {
        'Loaded category': 1,
        'Pending category': 0
      },
      currentCategoryRoundCount: 2,
      completedCategories: {}
    }
  });

  await page.evaluate(() => {
    window.FlashcardLoader = {
      loadedCategories: ['Loaded category'],
      loadResourcesForCategory(name, callback) {
        if (String(name || '') !== 'Pending category') {
          return;
        }
        setTimeout(() => {
          window.LLFlashcards.State.wordsByCategory['Pending category'] = [{
            id: 3001,
            title: 'Pending word',
            label: 'Pending word'
          }];
          if (typeof callback === 'function') {
            callback();
          }
        }, 40);
      },
      isCategoryLoaded(name) {
        const categoryName = String(name || '');
        const rows = window.LLFlashcards.State.wordsByCategory[categoryName] || [];
        return this.loadedCategories.includes(categoryName) || (Array.isArray(rows) && rows.length > 0);
      },
      isCategoryLoading() {
        return false;
      }
    };
  });

  const outcome = await page.evaluate(async () => {
    window.LLFlashcards.Modes.Practice.handleNoTarget({
      startQuizRound: function () {
        window.__practiceStartQuizRoundCalls += 1;
      }
    });

    await new Promise((resolve) => setTimeout(resolve, 180));

    return {
      startCalls: window.__practiceStartQuizRoundCalls,
      showResultsCalls: window.__practiceShowResultsCalls
    };
  });

  expect(outcome.startCalls).toBe(1);
  expect(outcome.showResultsCalls).toBe(0);
});

test('practice mode continues a bounded logical session before emitting final results', async ({ page }) => {
  const firstCategory = 'First chunk';
  const nextCategory = 'Next chunk';
  const quizResults = {
    correctOnFirstTry: 1,
    incorrect: [3052],
    wordAttempts: {
      3051: { seen: 1, clean: 1, hadWrong: false },
      3052: { seen: 1, clean: 0, hadWrong: true }
    }
  };

  await mountPracticeModeHarness(page, {
    state: {
      currentCategoryName: firstCategory,
      categoryNames: [firstCategory],
      initialCategoryNames: [firstCategory],
      wordsByCategory: {
        [firstCategory]: [{ id: 3051, title: 'First word', label: 'First word' }]
      },
      categoryRepetitionQueues: {},
      practiceForcedReplays: {},
      completedCategories: {
        [firstCategory]: true
      },
      quizResults,
      usedWordIDs: [3051, 3052],
      lastWordShownId: 3052,
      isFirstRound: false
    }
  });

  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(() => {
    document.body.innerHTML = `
      <div id="ll-tools-prompt"></div>
      <div id="ll-tools-flashcard"></div>
      <div id="quiz-results">
        <div id="quiz-results-title"></div>
        <div id="quiz-results-message"></div>
        <div id="quiz-results-categories"></div>
        <div><span id="correct-count"></span>/<span id="total-questions"></span></div>
      </div>
      <button id="restart-quiz" type="button"></button>
      <div id="quiz-mode-buttons"></div>
    `;

    window.__practiceCapturedResults = window.LLFlashcards.Results;
    window.llToolsFlashcardsData.lastLaunchPlan = {details:{level_rotation_turn:'signed-level-practice-turn'}};
    window.__practiceContractEvents = [];
    window.__practiceModeSessionCompleteCalls = 0;
    window.__practiceModeSessionCompletePayloads = [];
    window.__practiceProgressFlushCalls = 0;
    window.__practiceResultsShownCalls = 0;
    window.LLFlashcards.Dom = {
      hideLoading: function () {}
    };
    window.LLFlashcards.Effects = {
      startConfetti: function () {}
    };
    window.LLFlashcards.ProgressTracker = {
      categoryNameToId: function (name) {
        return name === 'First chunk' ? 81 : (name === 'Next chunk' ? 82 : 0);
      },
      trackModeSessionComplete: function (payload) {
        window.__practiceModeSessionCompleteCalls += 1;
        window.__practiceModeSessionCompletePayloads.push(payload);
        window.__practiceContractEvents.push('mode_session_complete');
        return 'mode-session-event-uuid';
      },
      flush: function () {
        window.__practiceProgressFlushCalls += 1;
        window.__practiceContractEvents.push('progress_flush');
        return Promise.reject(new Error('simulated nonblocking transport failure'));
      }
    };
    window.jQuery(document).on('lltools:flashcard-results-shown', function () {
      window.__practiceResultsShownCalls += 1;
      window.__practiceContractEvents.push('results_shown');
    });
  });
  await page.addScriptTag({ content: resultsSource });
  await page.evaluate(() => {
    Object.assign(window.__practiceCapturedResults, window.LLFlashcards.Results);
    window.LLFlashcards.Results = window.__practiceCapturedResults;
  });

  const outcome = await page.evaluate(({ firstCategory, nextCategory }) => {
    const Practice = window.LLFlashcards.Modes.Practice;
    const State = window.LLFlashcards.State;
    const initialQuizResults = State.quizResults;
    const initialUsedWordIDs = State.usedWordIDs;
    let hasNextChunk = true;

    const context = {
      tryContinueLogicalSession: function () {
        if (!hasNextChunk) {
          window.__practiceContractEvents.push('continuation_exhausted');
          return false;
        }

        window.__practiceContractEvents.push('continuation_appended');
        hasNextChunk = false;
        State.wordsByCategory[nextCategory] = [{
          id: 3053,
          title: 'Next word',
          label: 'Next word'
        }];
        State.categoryNames.push(nextCategory);
        State.initialCategoryNames.push(nextCategory);
        State.completedCategories[nextCategory] = false;
        State.currentCategoryName = nextCategory;
        State.currentCategory = State.wordsByCategory[nextCategory];
        return true;
      },
      updatePracticeModeProgress: function () {
        window.__practiceContractEvents.push('progress_updated');
      }
    };

    const intermediateHandled = Practice.handleNoTarget(context);
    const intermediate = {
      handled: intermediateHandled,
      quizResultsSameReference: State.quizResults === initialQuizResults,
      usedWordIDsSameReference: State.usedWordIDs === initialUsedWordIDs,
      quizResults: JSON.parse(JSON.stringify(State.quizResults)),
      usedWordIDs: State.usedWordIDs.slice(),
      appendedWordIDs: State.wordsByCategory[nextCategory].map(word => Number(word.id) || 0),
      resultsShownCalls: window.__practiceResultsShownCalls,
      modeSessionCompleteCalls: window.__practiceModeSessionCompleteCalls,
      modeSessionCompleteTracked: !!State.modeSessionCompleteTracked,
      events: window.__practiceContractEvents.slice()
    };

    State.completedCategories[firstCategory] = true;
    State.completedCategories[nextCategory] = true;
    const finalHandled = Practice.handleNoTarget(context);

    return {
      intermediate,
      final: {
        handled: finalHandled,
        quizResultsSameReference: State.quizResults === initialQuizResults,
        usedWordIDsSameReference: State.usedWordIDs === initialUsedWordIDs,
        quizResults: JSON.parse(JSON.stringify(State.quizResults)),
        usedWordIDs: State.usedWordIDs.slice(),
        resultsShownCalls: window.__practiceResultsShownCalls,
        modeSessionCompleteCalls: window.__practiceModeSessionCompleteCalls,
        modeSessionCompletePayloads: window.__practiceModeSessionCompletePayloads.slice(),
        progressFlushCalls: window.__practiceProgressFlushCalls,
        modeSessionCompleteTracked: !!State.modeSessionCompleteTracked,
        events: window.__practiceContractEvents.slice(),
        transition: window.__practiceLastTransition
      }
    };
  }, { firstCategory, nextCategory });

  expect(outcome.intermediate).toEqual({
    handled: true,
    quizResultsSameReference: true,
    usedWordIDsSameReference: true,
    quizResults,
    usedWordIDs: [3051, 3052],
    appendedWordIDs: [3053],
    resultsShownCalls: 0,
    modeSessionCompleteCalls: 0,
    modeSessionCompleteTracked: false,
    events: ['continuation_appended']
  });
  expect(outcome.final.handled).toBe(true);
  expect(outcome.final.quizResultsSameReference).toBe(true);
  expect(outcome.final.usedWordIDsSameReference).toBe(true);
  expect(outcome.final.quizResults).toEqual(quizResults);
  expect(outcome.final.usedWordIDs).toEqual([3051, 3052]);
  expect(outcome.final.resultsShownCalls).toBe(1);
  expect(outcome.final.modeSessionCompleteCalls).toBe(1);
  expect(outcome.final.modeSessionCompletePayloads).toEqual([{
    mode: 'practice',
    categoryIds: [81, 82],
    payload: {
      level_rotation_turn: 'signed-level-practice-turn',
      result: {
        schema: 1,
        kind: 'practice_first_try',
        score_given: 1,
        score_maximum: 2,
        score_basis: 'first_try_distinct_words'
      }
    }
  }]);
  expect(outcome.final.modeSessionCompleteTracked).toBe(true);
  expect(outcome.final.progressFlushCalls).toBe(1);
  expect(outcome.final.events).toEqual([
    'continuation_appended',
    'continuation_exhausted',
    'progress_updated',
    'mode_session_complete',
    'progress_flush',
    'results_shown'
  ]);
  expect(outcome.final.transition).toEqual({
    state: 'showing_results',
    reason: 'Quiz complete'
  });
});

test('the player marks short daily outcomes separately for new and familiar questions', async ({page}) => {
  await mountPracticeExposureHarness(page);
  await page.addScriptTag({content:learningSource});
  const outcomes = await page.evaluate(() => {
    const {State, Main, ProgressTracker, Modes:{Learning}} = window.LLFlashcards;
    Object.assign(window.llToolsFlashcardsData, {
      sessionWordIds:[1,2,3,4], dailyLearnTargetWordIds:[1],
      lastLaunchPlan:{mode:'learning',details:{daily_goal_reason:'learn'}}
    });
    State.wordsByCategory.Actions = [1,2,3,4].map(id => ({id}));
    State.is = () => false;
    const events = [];
    ProgressTracker.trackWordOutcome = e => events.push([e.wordId, e.isCorrect, e.hadWrongBefore, e.payload.event_source]);
    Learning.initialize();
    State.introducedWordIDs = Learning.selectTargetWord().map(word => word.id);
    const card = () => window.jQuery('<div class="flashcard-container"></div>').appendTo('#ll-tools-flashcard');
    const target = Learning.selectTargetWord();
    Main.onWrongAnswer(target,1,card());
    Main.onCorrectAnswer(target,card());
    State.userClickedCorrectAnswer = State.hadWrongAnswerThisTurn = false;
    Main.onCorrectAnswer(Learning.selectTargetWord(),card());
    return events;
  });
  expect(outcomes).toEqual([
    [1,false,false,'daily_learn_round'], [1,true,true,'daily_learn_round'], [2,true,false,'daily_learn_review']
  ]);
});

test('Daily Learn appends a final new word with review prompts and reports only the six new words', async ({ page }) => {
  const firstCategory = 'First picture lesson';
  const lastCategory = 'Final text lesson';
  await mountPracticeExposureHarness(page, { categoryName: firstCategory });
  await page.addScriptTag({ content: learningSource });

  const result = await page.evaluate(async ({ firstCategory, lastCategory }) => {
    const { State, Main, Dom, Modes, Results } = window.LLFlashcards;
    const learning = Modes.Learning;
    const data = window.llToolsFlashcardsData;
    const firstIds = [4101, 4102, 4103, 4104, 4105];
    const finalId = 4201;
    const finalBatch = [finalId,4202,4203,4204];
    Object.assign(data, {
      lastLaunchPlan: {mode:'learning', details:{daily_goal_reason:'learn', target_word_ids:firstIds}},
      logicalSessionWordIds: firstIds.concat(finalId),
      logicalSessionTotal: 6,
      sessionWordIds: firstIds,
      dailyLearnTargetWordIds: firstIds,
    });
    State.wordsByCategory[firstCategory] = firstIds.map(id => ({id, title:'Word ' + id}));
    State.initialCategoryNames = [firstCategory];
    State.isFirstRound = false;
    learning.initialize();
    State.introducedWordIDs = firstIds.slice();
    State.wordCorrectCounts = Object.fromEntries(firstIds.map(id => [id, State.MIN_CORRECT_COUNT]));
    State.quizResults.correctOnFirstTry = 5;

    const shown = [];
    const bars = [];
    Results.showResults = () => shown.push(learning.getDailyLearnResults());
    Dom.updateLearningProgress = (introduced, total, _counts, _intros, completedBefore) => {
      bars.push({introduced, total, completedBefore, correct: _counts[finalId] || 0});
    };
    let keepEarlierOptions;
    window.FlashcardLoader.consumeBoundedPreloadedCategoryData = async (_names, keepOptions) => {
      keepEarlierOptions = keepOptions;
      State.wordsByCategory[lastCategory] = finalBatch.map(id => ({id, title:'Word ' + id}));
      return {success:true};
    };

    let continuation;
    const advance = () => {
      if (continuation) return false;
      data.sessionWordIds = finalBatch;
      data.dailyLearnTargetWordIds = [finalId];
      data.logicalSessionCompletedBefore = 5;
      continuation = Main.appendBoundedSelectionChunk([lastCategory]);
      return true;
    };
    const firstExhausted = learning.selectTargetWord();
    learning.handleNoTarget({tryContinueLogicalSession:advance});
    const intermediateResults = shown.slice();
    if (!continuation) throw new Error('Learning did not request the final batch');
    const appended = await continuation;
    learning.beforeOptionsFill();
    const lastIntro = learning.selectTargetWord().map(word => word.id);
    State.introducedWordIDs = lastIntro;
    const beforeQuestions = learning.getDailyLearnResults();
    const prompts = [];
    let lastExhausted;
    while (prompts.length < 20 && (lastExhausted = learning.selectTargetWord())) {
      prompts.push(lastExhausted.id);
      learning.onCorrectAnswer({targetWord:lastExhausted});
    }
    learning.beforeOptionsFill();
    learning.handleNoTarget({tryContinueLogicalSession:advance});
    return {
      firstExhausted, intermediateResults, appended, bars, keepEarlierOptions, lastIntro, lastExhausted,
      beforeQuestions, prompts, shown, cumulativeCorrect:State.quizResults.correctOnFirstTry,
      compatibleCategories:State.categoryNames,
    };
  }, { firstCategory, lastCategory });

  const {prompts, ...summary} = result;
  expect(prompts.filter(id => id === 4201)).toHaveLength(3);
  expect(prompts.some(id => [4202,4203,4204].includes(id))).toBe(true);
  expect(prompts.every(id => [4201,4202,4203,4204].includes(id))).toBe(true);
  expect(summary).toEqual({
    firstExhausted:null, intermediateResults:[],
    appended:{success:true,categories:[lastCategory],sessionWordIds:[4201,4202,4203,4204]},
    bars:[
      {introduced:0,total:6,completedBefore:5,correct:0},
      ...[1,2,3,3].map(correct => ({introduced:1,total:6,completedBefore:5,correct}))
    ], keepEarlierOptions:false,
    beforeQuestions:{total:6,correct:5},
    lastIntro:[4201], lastExhausted:null, shown:[{total:6,correct:6}], cumulativeCorrect:5,
    compatibleCategories:[lastCategory],
  });
});

test('flashcard main appends a same-category bounded chunk without resetting cumulative practice state', async ({ page }) => {
  const categoryName = 'Actions';
  await mountPracticeExposureHarness(page, { categoryName });

  const outcome = await page.evaluate(async ({ categoryName }) => {
    const State = window.LLFlashcards.State;
    const quizResults = {
      correctOnFirstTry: 1,
      incorrect: [4102],
      wordAttempts: {
        4101: { seen: 1, clean: 1, hadWrong: false },
        4102: { seen: 1, clean: 0, hadWrong: true }
      }
    };
    const usedWordIDs = [4101, 4102];
    const replayQueue = [{
      wordData: { id: 4102, title: 'Old replay' },
      reappearRound: 4,
      forceReplay: true,
      needsCleanReplay: true
    }];

    State.quizResults = quizResults;
    State.usedWordIDs = usedWordIDs;
    State.initialCategoryNames = [categoryName];
    State.categoryNames = [categoryName];
    State.completedCategories = { [categoryName]: true };
    State.categoryRoundCount = { [categoryName]: 3 };
    State.categoryRepetitionQueues = { [categoryName]: replayQueue };
    State.wordsByCategory = {
      [categoryName]: [{ id: 4101, title: 'Old one' }, { id: 4102, title: 'Old two' }]
    };
    State.currentCategoryName = categoryName;
    State.currentCategory = State.wordsByCategory[categoryName];
    State.isFirstRound = false;

    window.llToolsFlashcardsData.logicalSessionWordIds = [4101, 4102, 4103, 4104];
    window.llToolsFlashcardsData.logicalSessionTotal = 4;
    window.llToolsFlashcardsData.sessionWordIds = [4103, 4104];
    window.FlashcardLoader.consumeBoundedPreloadedCategoryData = async function (names) {
      State.wordsByCategory[categoryName] = [
        { id: 4103, title: 'New three' },
        { id: 4104, title: 'New four' }
      ];
      return {
        success: true,
        categories: names.slice(),
        sessionWordIds: [4103, 4104]
      };
    };

    const result = await window.LLFlashcards.Main.appendBoundedSelectionChunk([categoryName]);
    return {
      result,
      quizResultsSameReference: State.quizResults === quizResults,
      usedWordIDsSameReference: State.usedWordIDs === usedWordIDs,
      replayQueueSameReference: State.categoryRepetitionQueues[categoryName] === replayQueue,
      quizResults: JSON.parse(JSON.stringify(State.quizResults)),
      usedWordIDs: State.usedWordIDs.slice(),
      replayWordIDs: State.categoryRepetitionQueues[categoryName].map((item) => Number(item.wordData.id) || 0),
      activeWordIDs: State.currentCategory.map((word) => Number(word.id) || 0),
      categoryNames: State.categoryNames.slice(),
      initialCategoryNames: State.initialCategoryNames.slice(),
      completed: State.completedCategories[categoryName],
      roundCount: State.categoryRoundCount[categoryName],
      totalWordCount: State.totalWordCount
    };
  }, { categoryName });

  expect(outcome.result).toEqual({
    success: true,
    categories: [categoryName],
    sessionWordIds: [4103, 4104]
  });
  expect(outcome.quizResultsSameReference).toBeTruthy();
  expect(outcome.usedWordIDsSameReference).toBeTruthy();
  expect(outcome.replayQueueSameReference).toBeTruthy();
  expect(outcome.quizResults).toEqual({
    correctOnFirstTry: 1,
    incorrect: [4102],
    wordAttempts: {
      4101: { seen: 1, clean: 1, hadWrong: false },
      4102: { seen: 1, clean: 0, hadWrong: true }
    }
  });
  expect(outcome.usedWordIDs).toEqual([4101, 4102]);
  expect(outcome.replayWordIDs).toEqual([4102]);
  expect(outcome.activeWordIDs).toEqual([4103, 4104]);
  expect(outcome.categoryNames).toEqual([categoryName]);
  expect(outcome.initialCategoryNames).toEqual([categoryName]);
  expect(outcome.completed).toBe(false);
  expect(outcome.roundCount).toBe(0);
  expect(outcome.totalWordCount).toBe(4);
});

test('bounded Practice can replay a singleton target after moving to another lesson', async ({ page }) => {
  await checkSingletonReplayAcrossBatches(page, false);
});

test('a missed target keeps its own answer options across a second batch from the same lesson', async ({ page }) => {
  await checkSingletonReplayAcrossBatches(page, true);
});

async function checkSingletonReplayAcrossBatches(page, sameLesson) {
  const previous = { id: 21, name: 'Previous lesson', prompt_type: 'text_title', option_type: 'text_title' };
  const next = sameLesson ? previous : { ...previous, id: 22, name: 'Next lesson' };
  await mountSelectionHarness(page, {
    categories: sameLesson ? [previous] : [previous, next],
    targetCategoryName: previous.name,
    desiredCount: 2,
    state: { widgetActive: true, categoryNames: [previous.name], initialCategoryNames: [previous.name] }
  });
  await page.evaluate(() => {
    window.FlashcardAudio = {
      initializeAudio() {},
      getCorrectAudioURL() { return ''; },
      getWrongAudioURL() { return ''; }
    };
  });
  await page.addScriptTag({ content: loaderSource });
  await page.addScriptTag({ content: mainSource });
  await page.addScriptTag({ content: practiceSource });

  const outcome = await page.evaluate(async ({ previous, next }) => {
    const { Main, Selection, State, Modes: { Practice } } = window.LLFlashcards;
    const data = window.llToolsFlashcardsData;
    window.wordsByCategory = State.wordsByCategory;
    window.categoryRoundCount = State.categoryRoundCount;
    Object.assign(data, {
      wordset: 'curriculum-practice',
      wordsetIds: [101],
      wordsetFallback: false,
      quiz_mode: 'practice',
      boundedSelectionPlan: true,
      logicalSessionWordIds: [4101, 4201],
      logicalSessionTotal: 2,
      lastLaunchPlan: { details: { curriculum_exact: true } }
    });
    const row = id => ({ id, title: 'Word ' + id, label: 'Word ' + id, wordset_ids: [101] });
    function stageChunk(category, targetId, optionId) {
      data.sessionWordIds = [targetId];
      data.sessionWordIdsByCategoryId = { [category.id]: [targetId] };
      data.boundedCandidateRowsByCategoryId = {
        [category.id]: [
          { ...row(targetId), specific_wrong_answer_ids: [optionId] },
          { ...row(optionId), is_specific_wrong_answer_only: true, specific_wrong_answer_owner_ids: [targetId] }
        ]
      };
    }

    stageChunk(previous, 4101, 4102);
    await window.FlashcardLoader.consumeBoundedPreloadedCategoryData([previous.name]);
    const originalTarget = State.wordsByCategory[previous.name][0];
    Practice.onWrongAnswer({ targetWord: originalTarget });
    State.categoryRoundCount[previous.name] = 1;
    State.usedWordIDs = [4101];
    State.lastWordShownId = 4101;
    const waitingForBatch = Selection.selectTargetWordAndCategory({ hasLogicalSessionContinuation: true }) === null;

    stageChunk(next, 4201, 4202);
    const appended = await Main.appendBoundedSelectionChunk([next.name]);
    const bridge = Selection.selectTargetWordAndCategory();
    Practice.onCorrectAnswer({ targetWord: bridge });
    const replay = Selection.selectTargetWordAndCategory();

    let roundError = null;
    try {
      await Selection.fillQuizOptions(replay);
    } catch (error) {
      roundError = { code: error.code, message: error.message, details: error.details };
    }
    return {
      appended,
      waitingForBatch,
      bridgeId: bridge?.id,
      replay: { id: replay?.id, forced: replay?.__practiceForcedReplay },
      roundError,
      choiceIds: [...document.querySelectorAll('#ll-tools-flashcard .flashcard-container')]
        .map(card => Number(card.dataset.wordId)).sort((a, b) => a - b),
      targets: State.wordsByCategory[previous.name].map(word => word.id),
      nextOptions: window.optionWordsByCategory[next.name].map(word => word.id).sort(),
      drained: Selection.selectTargetWordAndCategory() === null
    };
  }, { previous, next });

  expect(outcome.appended).toMatchObject({ success: true, sessionWordIds: [4201] });
  expect(outcome.waitingForBatch).toBe(true);
  expect(outcome.bridgeId).toBe(4201);
  expect(outcome.replay).toEqual({ id: 4101, forced: true });
  expect(outcome.roundError).toBeNull();
  expect(outcome.choiceIds).toEqual([4101, 4102]);
  expect(outcome.targets).toEqual(sameLesson ? [4201] : [4101]);
  expect(outcome.nextOptions).toEqual([4201, 4202]);
  expect(outcome.drained).toBe(true);
}

test('practice options never include duplicate images', async ({ page }) => {
  const category = 'Baby animals';
  const targetWord = { id: 301, title: 'Bear cub', label: 'Bear cub', image: 'https://img.test/bear.jpg', audio: 'https://audio.test/bear.mp3' };
  const chickA = { id: 302, title: 'Chick one', label: 'Chick one', image: 'https://img.test/chick.jpg', audio: 'https://audio.test/chick-a.mp3' };
  const chickB = { id: 303, title: 'Chick two', label: 'Chick two', image: 'https://img.test/chick.jpg', audio: 'https://audio.test/chick-b.mp3' };
  const lamb = { id: 304, title: 'Lamb', label: 'Lamb', image: 'https://img.test/lamb.jpg', audio: 'https://audio.test/lamb.mp3' };

  await mountSelectionHarness(page, {
    categories: [
      { name: category, prompt_type: 'audio', option_type: 'image' }
    ],
    targetCategoryName: category,
    desiredCount: 5,
    wordsByCategory: {
      [category]: [targetWord]
    },
    optionWordsByCategory: {
      [category]: [targetWord, chickA, chickB, lamb]
    },
    state: {
      categoryNames: [category]
    }
  });

  const picked = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Baby animals' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container')).map((el) => ({
      id: Number(el.getAttribute('data-word-id')) || 0,
      image: String(el.getAttribute('data-word-image') || '')
    }));
  }, targetWord);

  const chickCount = picked.filter((row) => row.image === 'https://img.test/chick.jpg').length;
  expect(chickCount).toBe(1);
  expect(picked.some((row) => row.id === 302)).toBe(true);
  expect(picked.some((row) => row.id === 303)).toBe(false);
});

test('picture blocks exclude identical uploads from explicit and fallback answers only in the blocked recordings', async ({ page }) => {
  const category = 'Picture blocks';
  const sharedFingerprint = 'sha256:' + 'a'.repeat(64);
  const target = {
    id: 251, title: 'Spoon', image: 'https://img.test/spoon.webp',
    option_blocked_image_keys: { isolation: ['attachment:2', sharedFingerprint] },
    specific_wrong_answer_ids: [252]
  };
  const identicalUpload = {
    id: 252, title: 'Water alias', image: 'https://img.test/copy.webp',
    option_image_keys: ['attachment:8', sharedFingerprint]
  };
  const distinct = {
    id: 253, title: 'Coat', image: 'https://img.test/coat.webp',
    option_image_keys: ['attachment:9'],
    option_blocked_ids: [251]
  };
  await mountSelectionHarness(page, {
    realOptionConflicts: true,
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    wordsByCategory: { [category]: [target, identicalUpload, distinct] }
  });
  const picked = await page.evaluate(({ category, target }) => {
    const render = (recordingType) => {
      document.querySelector('#ll-tools-flashcard').replaceChildren();
      window.LLFlashcards.Selection.fillQuizOptions({
        ...target, __categoryName: category, __promptRecordingType: recordingType
      });
      return Array.from(document.querySelectorAll('.flashcard-container'), el => Number(el.dataset.wordId));
    };
    return { isolation: render('isolation'), introduction: render('introduction') };
  }, { category, target });
  expect(picked.isolation).toEqual([251, 253]);
  expect(picked.introduction).toEqual([251, 252]);
});

test('only the active ambiguous recording blocks the opposite answer and copies of its picture', async ({ page }) => {
  const category = 'Family';
  const digest = 'sha256:' + '1'.repeat(64);
  const grandmother = {
    id: 240, title: 'Pirık', image: 'https://img.test/grandmother.webp',
    specific_wrong_answer_ids: [241, 242],
    audio_files: [
      {
        recording_type: 'isolation', speaker_user_id: 1, url: 'https://audio.test/pirik.mp3',
        recording_text: 'Pirık', option_blocked_ids: [241], option_blocked_image_keys: [digest]
      },
      {
        recording_type: 'isolation', speaker_user_id: 2, url: 'https://audio.test/pirika.mp3',
        recording_text: 'Pirıka'
      },
      {
        recording_type: 'introduction', speaker_user_id: 1, url: 'https://audio.test/grandmother-phrase.mp3',
        recording_text: 'Êya pirıkê mına.'
      }
    ]
  };
  const grandfather = {
    id: 241, title: 'Piro', image: 'https://img.test/grandfather.webp',
    specific_wrong_answer_ids: [240],
    audio_files: [{ recording_type: 'isolation', url: 'https://audio.test/piro.mp3', recording_text: 'Piro' }]
  };
  const imageCopy = {
    id: 242, title: 'An elder', image: 'https://img.test/elder.webp', option_image_keys: [digest]
  };
  const reserve = { id: 243, title: 'Child', image: 'https://img.test/child.webp', option_blocked_ids: [240] };
  await mountSelectionHarness(page, {
    realOptionConflicts: true,
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    wordsByCategory: { [category]: [grandmother, grandfather, imageCopy, reserve] }
  });
  await page.addScriptTag({ content: practiceSource });
  const rounds = await page.evaluate(({ category, grandmother, grandfather }) => {
    window.llToolsFlashcardsData.isUserLoggedIn = true;
    const render = (word, speaker, exposures) => {
      document.querySelector('#ll-tools-flashcard').replaceChildren();
      const target = {
        ...word, __categoryName: category, preferred_speaker_user_id: speaker, practice_exposure_count: exposures
      };
      window.LLFlashcards.Modes.Practice.configureTargetAudio(target);
      window.LLFlashcards.Selection.fillQuizOptions(target);
      return {
        audio: target.__runtimePromptAudio,
        ids: Array.from(document.querySelectorAll('.flashcard-container'), el => Number(el.dataset.wordId))
      };
    };
    return {
      bare: render(grandmother, 1, 0),
      sameType: render(grandmother, 2, 0),
      phrase: render(grandmother, 1, 1),
      reverse: render(grandfather, 1, 0)
    };
  }, { category, grandmother, grandfather });
  expect(rounds.bare).toEqual({ audio: 'https://audio.test/pirik.mp3', ids: [240, 243] });
  expect(rounds.sameType).toEqual({ audio: 'https://audio.test/pirika.mp3', ids: [240, 241, 242] });
  expect(rounds.phrase).toEqual({ audio: 'https://audio.test/grandmother-phrase.mp3', ids: [240, 241, 242] });
  expect(rounds.reverse).toEqual({ audio: 'https://audio.test/piro.mp3', ids: [241, 240] });
});

test('specific wrong-answer list overrides normal distractors', async ({ page }) => {
  const category = 'Override category';
  const targetWord = {
    id: 401,
    title: 'Owner',
    label: 'Owner',
    image: 'https://img.test/owner.jpg',
    audio: 'https://audio.test/owner.mp3',
    specific_wrong_answer_ids: [402, 403]
  };
  const specifiedA = { id: 402, title: 'Specified A', label: 'Specified A', image: 'https://img.test/spec-a.jpg', audio: 'https://audio.test/spec-a.mp3' };
  const specifiedB = { id: 403, title: 'Specified B', label: 'Specified B', image: 'https://img.test/spec-b.jpg', audio: 'https://audio.test/spec-b.mp3' };
  const normalDistractor = { id: 404, title: 'Normal distractor', label: 'Normal distractor', image: 'https://img.test/normal.jpg', audio: 'https://audio.test/normal.mp3' };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    desiredCount: 6,
    wordsByCategory: {
      [category]: [targetWord, specifiedA, specifiedB, normalDistractor]
    },
    optionWordsByCategory: {
      [category]: [targetWord, normalDistractor, specifiedA, specifiedB]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Override category' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([401, 402, 403]);
  expect(pickedIds.includes(404)).toBe(false);
});

test('prompt-card specific answer options are rendered in randomized order', async ({ page }) => {
  const category = 'Prompt card override category';
  const targetWord = {
    id: 411,
    title: 'Horse',
    label: 'Horse',
    is_prompt_card: true,
    prompt_card_id: 411,
    image: 'https://img.test/horse.jpg',
    audio: 'https://audio.test/horse-answer.mp3',
    prompt_audio: 'https://audio.test/is-this-horse-or-donkey.mp3',
    specific_wrong_answer_ids: [412]
  };
  const specifiedWrong = {
    id: 412,
    title: 'Donkey',
    label: 'Donkey',
    image: 'https://img.test/donkey.jpg',
    audio: 'https://audio.test/donkey-answer.mp3'
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'image_audio', option_type: 'audio' }],
    targetCategoryName: category,
    desiredCount: 2,
    wordsByCategory: {
      [category]: [targetWord, specifiedWrong]
    },
    optionWordsByCategory: {
      [category]: [targetWord, specifiedWrong]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    Object.assign(window.LLFlashcards.Util, {
      isPromptCard: function (candidate) {
        return !!(candidate && (candidate.is_prompt_card || candidate.prompt_card_id));
      },
      randomlySort: function (items) {
        return Array.isArray(items) ? items.slice().reverse() : [];
      }
    });
    const target = Object.assign({ __categoryName: 'Prompt card override category' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([412, 411]);
});

test('specific wrong-answer list respects card-cap and shows as many as fit', async ({ page }) => {
  const category = 'Cap category';
  const targetWord = {
    id: 451,
    title: 'Owner',
    label: 'Owner',
    image: 'https://img.test/owner-2.jpg',
    audio: 'https://audio.test/owner-2.mp3',
    specific_wrong_answer_ids: [452, 453, 454]
  };
  const specifiedA = { id: 452, title: 'Specified A', label: 'Specified A', image: 'https://img.test/spec2-a.jpg', audio: 'https://audio.test/spec2-a.mp3' };
  const specifiedB = { id: 453, title: 'Specified B', label: 'Specified B', image: 'https://img.test/spec2-b.jpg', audio: 'https://audio.test/spec2-b.mp3' };
  const specifiedC = { id: 454, title: 'Specified C', label: 'Specified C', image: 'https://img.test/spec2-c.jpg', audio: 'https://audio.test/spec2-c.mp3' };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    desiredCount: 8,
    maxCards: 3,
    wordsByCategory: {
      [category]: [targetWord, specifiedA, specifiedB, specifiedC]
    },
    optionWordsByCategory: {
      [category]: [targetWord, specifiedA, specifiedB, specifiedC]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Cap category' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([451, 452, 453]);
  expect(pickedIds.includes(454)).toBe(false);
});

test('authored distractors respect the active child profile cap with room for more cards', async ({ page }) => {
  const category = 'Authored answers';
  const words = Array.from({length: 9}, (_, index) => ({
    id: 1 + index, title: `Word ${index}`, image: `https://img.test/word-${index}.jpg`
  }));
  const target = {...words[0], specific_wrong_answer_ids: words.slice(1).map(word => word.id)};
  await mountSelectionHarness(page, {
    categories: [{name: category, prompt_type: 'audio', option_type: 'image'}],
    targetCategoryName: category,
    desiredCount: 2,
    wordsByCategory: {[category]: [target, ...words.slice(1)]}
  });

  const counts = await page.evaluate(({target, category}) => {
    const grid = document.querySelector('#ll-tools-flashcard');
    return [4, 6, 3, null].map(limit => {
      grid.replaceChildren();
      window.llToolsFlashcardsData.profileOptionLimit = limit === null ? null : String(limit);
      window.LLFlashcards.Selection.fillQuizOptions({...target, __categoryName: category});
      return grid.querySelectorAll('.flashcard-container').length;
    });
  }, {target, category});

  expect(counts).toEqual([4, 6, 3, 9]);
});

test('reserved wrong-answer words are not used as distractors for other targets', async ({ page }) => {
  const category = 'Owner scope category';
  const targetWord = { id: 501, title: 'Target', label: 'Target', image: 'https://img.test/tgt.jpg', audio: 'https://audio.test/tgt.mp3' };
  const allowedDistractor = { id: 502, title: 'Allowed distractor', label: 'Allowed distractor', image: 'https://img.test/allowed.jpg', audio: 'https://audio.test/allowed.mp3' };
  const reservedForOther = {
    id: 503,
    title: 'Reserved for other',
    label: 'Reserved for other',
    image: 'https://img.test/reserved.jpg',
    audio: 'https://audio.test/reserved.mp3',
    specific_wrong_answer_owner_ids: [999]
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    desiredCount: 4,
    wordsByCategory: {
      [category]: [targetWord, allowedDistractor, reservedForOther]
    },
    optionWordsByCategory: {
      [category]: [targetWord, reservedForOther, allowedDistractor]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Owner scope category' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([501, 502]);
  expect(pickedIds.includes(503)).toBe(false);
});

test('prompt-card support rows are skipped as sign-language practice targets', async ({ page }) => {
  const category = 'ASL prompt support category';
  const promptImageSupport = {
    id: 551,
    title: 'Tree sign',
    label: 'Tree sign',
    image: 'https://img.test/tree-sign.webp',
    is_prompt_card_support_only: true,
    is_prompt_card_prompt_image_support: true,
    prompt_card_support_roles: ['prompt'],
    prompt_card_support_owner_ids: [901]
  };
  const answerSupport = {
    id: 552,
    title: 'Tree',
    label: 'Tree',
    image: 'https://img.test/tree-answer.jpg',
    is_prompt_card_support_only: true,
    is_prompt_card_answer_option_support: true,
    prompt_card_support_roles: ['correct'],
    prompt_card_support_owner_ids: [901]
  };
  const promptCard = {
    id: 901,
    title: 'Tree',
    label: 'Tree',
    image: 'https://img.test/tree-sign.webp',
    answer_image: 'https://img.test/tree-answer.jpg',
    is_prompt_card: true,
    prompt_card_id: 901,
    answer_word_id: 552
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'image', option_type: 'image', sign_language_mode: true }],
    targetCategoryName: category,
    wordsByCategory: {
      [category]: [promptImageSupport, answerSupport, promptCard]
    },
    optionWordsByCategory: {
      [category]: [promptImageSupport, answerSupport, promptCard]
    },
    state: {
      categoryNames: [category]
    }
  });

  const selected = await page.evaluate(() => {
    const target = window.LLFlashcards.Selection.selectTargetWordAndCategory();
    return {
      id: Number(target && target.id) || 0,
      image: String((target && target.image) || ''),
      answerImage: String((target && target.answer_image) || '')
    };
  });

  expect(selected).toEqual({
    id: 901,
    image: 'https://img.test/tree-sign.webp',
    answerImage: 'https://img.test/tree-answer.jpg'
  });
});

test('sign-language prompt image support rows are not used as answer options', async ({ page }) => {
  const category = 'ASL prompt image option guard';
  const targetWord = {
    id: 911,
    title: 'Tree',
    label: 'Tree',
    image: 'https://img.test/tree-sign.webp',
    answer_image: 'https://img.test/tree-answer.jpg',
    is_prompt_card: true,
    prompt_card_id: 911,
    answer_word_id: 912
  };
  const promptImageSupport = {
    id: 912,
    title: 'Tree sign support',
    label: 'Tree sign support',
    image: 'https://img.test/tree-sign.webp',
    is_prompt_card_support_only: true,
    is_prompt_card_prompt_image_support: true,
    prompt_card_support_roles: ['prompt'],
    prompt_card_support_owner_ids: [911]
  };
  const answerOption = {
    id: 913,
    title: 'House',
    label: 'House',
    image: 'https://img.test/house-answer.jpg',
    is_prompt_card_support_only: true,
    is_prompt_card_answer_option_support: true,
    prompt_card_support_roles: ['correct'],
    prompt_card_support_owner_ids: [914]
  };
  const normalDistractor = {
    id: 915,
    title: 'Car',
    label: 'Car',
    image: 'https://img.test/car-answer.jpg'
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'image', option_type: 'image', sign_language_mode: true }],
    targetCategoryName: category,
    desiredCount: 4,
    wordsByCategory: {
      [category]: [targetWord]
    },
    optionWordsByCategory: {
      [category]: [targetWord, promptImageSupport, answerOption, normalDistractor]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'ASL prompt image option guard' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toContain(911);
  expect(pickedIds).toContain(913);
  expect(pickedIds).toContain(915);
  expect(pickedIds).not.toContain(912);
});

test('sign-language practice keeps an unpaired sleep sign above a full set of text choices', async ({ page }) => {
  const category = 'ASL - Actions 2';
  const sleep = { id: 101, title: 'sleep', image: 'sleep-sign.webp', image_is_animated_webp: true };
  const jump = {
    id: 102, title: 'jump', image: 'jump-sign.webp', image_is_animated_webp: true,
    is_prompt_card: true, answer_image: 'jump.webp', answer_image_is_animated_webp: false
  };
  await mountSelectionHarness(page, {
    realOptionLabels: true,
    categories: [{ name: category, prompt_type: 'image', option_type: 'image_text_translation', sign_language_mode: true }],
    targetCategoryName: category,
    wordsByCategory: { [category]: [sleep, jump] }
  });

  await page.evaluate(word => {
    window.LLFlashcards.Main = { onCorrectAnswer: target => { window.correctId = target.id; } };
    return window.LLFlashcards.Selection.fillQuizOptions(word);
  }, sleep);
  await expect(page.locator('#ll-tools-prompt img')).toHaveAttribute('src', sleep.image);
  await expect(page.locator('#ll-tools-flashcard img')).toHaveCount(0);
  await expect(page.locator('#ll-tools-flashcard .quiz-text')).toHaveText(['sleep', 'jump']);
  await page.locator('.flashcard-container[data-word-id="101"]').dispatchEvent('click');
  expect(await page.evaluate(() => window.correctId)).toBe(sleep.id);
});

test('sign-language learning uses labels when a sign is also its own answer or the only other introduced image', async ({ page }) => {
  const category = 'ASL text review';
  const words = [
    { id: 201, title: 'sleep', image: 'sleep-sign.webp', answer_image: 'sleep-sign.webp' },
    { id: 202, title: 'nap', image: 'nap-sign.webp', answer_image: '' },
    { id: 203, title: 'read', image: 'read-sign.webp', answer_image: 'book.webp' }
  ].map(word => ({ ...word, is_prompt_card: true }));
  await mountSelectionHarness(page, {
    realOptionLabels: true,
    categories: [{
      name: category, prompt_type: 'image', option_type: 'text_title',
      learning_option_type: 'image', sign_language_mode: true
    }],
    targetCategoryName: category,
    wordsByCategory: { [category]: words },
    state: { isLearningMode: true, introducedWordIDs: words.map(word => word.id) }
  });

  for (const target of words) {
    await page.evaluate(word => {
      window.jQuery('#ll-tools-flashcard').empty();
      return window.LLFlashcards.Selection.fillQuizOptions(word);
    }, target);
    await expect(page.locator('#ll-tools-prompt img')).toHaveAttribute('src', target.image);
    await expect(page.locator('#ll-tools-flashcard img')).toHaveCount(0);
    await expect(page.locator('#ll-tools-flashcard .quiz-text')).toHaveCount(3);
    await expect(page.locator(`[data-word-id="${target.id}"] .quiz-text`)).toHaveText(target.title);
  }
});

test('a second copy of the correct picture cannot make a sign-language picture round playable', async ({ page }) => {
  const category = 'ASL pictures';
  const target = {
    id: 401, title: 'tree', prompt_label: 'tree', is_prompt_card: true, answer_word_id: 402,
    image: 'tree-sign.webp', answer_image: 'tree.webp', answer_image_attachment_id: 33
  };
  const support = { id: 402, title: 'tree', image: 'tree.webp', image_attachment_id: 33, is_prompt_card_support_only: true };
  const signs = ['sleep', 'nap', 'jump', 'read'].map((title, i) => ({
    id: 410 + i, title, image: title + '-sign.webp', image_is_animated_webp: true
  }));
  await mountSelectionHarness(page, {
    realOptionLabels: true,
    categories: [{ name: category, prompt_type: 'image_text_title', option_type: 'image', sign_language_mode: true }],
    targetCategoryName: category,
    desiredCount: 6,
    wordsByCategory: { [category]: [target, ...signs] },
    optionWordsByCategory: { [category]: [target, support, ...signs] }
  });
  await page.evaluate(word => window.LLFlashcards.Selection.fillQuizOptions(word), target);
  await expect(page.locator('#ll-tools-prompt img')).toHaveAttribute('src', target.image);
  await expect(page.locator('#ll-tools-prompt')).not.toContainText('tree');
  await expect(page.locator('#ll-tools-flashcard img')).toHaveCount(0);
  await expect(page.locator('#ll-tools-flashcard .quiz-text')).toHaveText(['tree', 'sleep', 'nap', 'jump']);
});

test('sign-language picture choices reject sign media even in authored and minimum-choice fallbacks', async ({ page }) => {
  const category = 'ASL picture choices';
  const jump = {
    id: 301, title: 'jump', is_prompt_card: true, image: 'jump-sign.webp', image_attachment_id: 10,
    image_is_animated_webp: true, answer_image: 'jump.webp', answer_image_is_animated_webp: false,
    specific_wrong_answer_ids: [302, 303, 304, 305]
  };
  const signOnly = [
    { id: 302, title: 'sleep', image: 'sleep.webp', image_is_animated_webp: true },
    { id: 303, title: 'nap', image: 'nap.webp', answer_image: 'nap-copy.webp', answer_image_is_animated_webp: true },
    { id: 304, title: 'same attachment', image: 'other-size.webp', image_attachment_id: 10 },
    { id: 305, title: 'sign support', image: 'sign.webp', is_prompt_card_prompt_image_support: true }
  ];
  const read = { id: 306, title: 'read', is_prompt_card: true, image: 'read-sign.webp', answer_image: 'book.webp' };
  await mountSelectionHarness(page, {
    realOptionLabels: true,
    categories: [{ name: category, prompt_type: 'image', option_type: 'image', sign_language_mode: true }],
    targetCategoryName: category,
    wordsByCategory: { [category]: [jump, ...signOnly, read] }
  });
  await page.evaluate(word => window.LLFlashcards.Selection.fillQuizOptions(word), jump);
  await expect(page.locator('#ll-tools-prompt img')).toHaveAttribute('src', jump.image);
  expect(await page.locator('#ll-tools-flashcard img').evaluateAll(images => images.map(img => img.getAttribute('src')).sort()))
    .toEqual(['book.webp', 'jump.webp']);

  const errorCode = await page.evaluate(({ target, support, category }) => {
    window.jQuery('#ll-tools-flashcard').empty();
    window.optionWordsByCategory[category] = [target, support];
    try {
      window.LLFlashcards.Selection.fillQuizOptions({ ...target, specific_wrong_answer_ids: [] });
      return '';
    } catch (error) {
      return error.code;
    }
  }, { target: jump, support: signOnly[3], category });
  expect(errorCode).toBe('LL_MINIMUM_OPTIONS_VIOLATION');
  await expect(page.locator('[data-word-id="305"]')).toHaveCount(0);
});

test('text-to-text mode pulls wrong answers from other text options', async ({ page }) => {
  const category = 'Text only category';
  const targetWord = { id: 601, title: 'Casa', label: 'House' };
  const distractorA = { id: 602, title: 'Perro', label: 'Dog' };
  const distractorB = { id: 603, title: 'Gato', label: 'Cat' };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'text_translation', option_type: 'text_translation' }],
    targetCategoryName: category,
    desiredCount: 3,
    wordsByCategory: {
      [category]: [targetWord, distractorA, distractorB]
    },
    optionWordsByCategory: {
      [category]: [targetWord, distractorA, distractorB]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Text only category' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([601, 602, 603]);
});

test('text-to-text mode respects specific wrong-answer overrides', async ({ page }) => {
  const category = 'Text override category';
  const targetWord = {
    id: 651,
    title: 'Owner',
    label: 'Owner',
    specific_wrong_answer_ids: [652, 653]
  };
  const specifiedA = { id: 652, title: 'Specified A', label: 'Specified A' };
  const specifiedB = { id: 653, title: 'Specified B', label: 'Specified B' };
  const normalDistractor = { id: 654, title: 'Normal distractor', label: 'Normal distractor' };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'text_translation', option_type: 'text_translation' }],
    targetCategoryName: category,
    desiredCount: 6,
    wordsByCategory: {
      [category]: [targetWord, specifiedA, specifiedB, normalDistractor]
    },
    optionWordsByCategory: {
      [category]: [targetWord, normalDistractor, specifiedA, specifiedB]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Text override category' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([651, 652, 653]);
  expect(pickedIds.includes(654)).toBe(false);
});

test('text-to-text mode uses specific wrong-answer texts without backing word posts', async ({ page }) => {
  const category = 'Text meta override category';
  const targetWord = {
    id: 661,
    title: 'Correct',
    label: 'Correct',
    specific_wrong_answer_texts: ['Wrong One', 'Wrong Two']
  };
  const normalDistractor = { id: 662, title: 'Normal distractor', label: 'Normal distractor' };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'text_translation', option_type: 'text_translation' }],
    targetCategoryName: category,
    desiredCount: 6,
    wordsByCategory: {
      [category]: [targetWord, normalDistractor]
    },
    optionWordsByCategory: {
      [category]: [targetWord, normalDistractor]
    }
  });

  const picked = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Text meta override category' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => String(el.getAttribute('data-word-id') || ''));
  }, targetWord);

  expect(picked).toContain('661');
  expect(picked).toContain('661-wrong-text-1');
  expect(picked).toContain('661-wrong-text-2');
  expect(picked).not.toContain('662');
});

test('falls back to category distractors when specific wrong-answer IDs are broken', async ({ page }) => {
  const category = 'Broken overrides';
  const targetWord = {
    id: 701,
    title: 'Owner',
    label: 'Owner',
    specific_wrong_answer_ids: [999]
  };
  const availableDistractor = {
    id: 702,
    title: 'Available',
    label: 'Available'
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'text_translation' }],
    targetCategoryName: category,
    desiredCount: 4,
    wordsByCategory: {
      [category]: [targetWord, availableDistractor]
    },
    optionWordsByCategory: {
      [category]: [targetWord, availableDistractor]
    }
  });

  const pickedIds = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Broken overrides' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target);
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')) || 0)
      .filter((id) => id > 0);
  }, targetWord);

  expect(pickedIds).toEqual([701, 702]);
});

test('learning hides the category clue for mixed rendered options and restores it for introductions and same-category choices', async ({ page }) => {
  const animals = [
    { id: 9101, title: 'Dog', image: 'dog.jpg', __categoryName: 'Animals' },
    { id: 9102, title: 'Cat', image: 'cat.jpg', __categoryName: 'Animals' }
  ];
  const foods = [
    { id: 9103, title: 'Apple', image: 'apple.jpg', __categoryName: 'Foods' }
  ];
  await mountSelectionHarness(page, {
    realDom: true,
    categories: [
      { name: 'Animals', prompt_type: 'audio', option_type: 'image' },
      { name: 'Foods', prompt_type: 'audio', option_type: 'image' }
    ],
    targetCategoryName: 'Animals',
    desiredCount: 3,
    wordsByCategory: { Animals: animals, Foods: foods },
    state: { isLearningMode: true, introducedWordIDs: [9101, 9102, 9103] }
  });

  const pickedIds = await page.evaluate(async () => {
    // Progress-page launches can supply a generic session label. It must not
    // make the concrete prompt category visible for mixed answer choices.
    window.llToolsFlashcardsData.categoryDisplayOverride = 'Hard words';
    const api = window.LLFlashcards;
    api.Dom.updateCategoryNameDisplay('Animals');
    await api.Selection.fillQuizOptions(api.State.wordsByCategory.Animals[0]);
    api.Dom.restoreHeaderUI();
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((el) => Number(el.getAttribute('data-word-id')));
  });
  expect(pickedIds).toEqual([9101, 9102, 9103]);
  await expect(page.locator('#ll-tools-category-display')).toBeHidden();
  await expect(page.locator('#ll-tools-category-display')).toHaveText('');

  await page.evaluate(() => window.LLFlashcards.Dom.updateCategoryNameDisplay('Foods'));
  await expect(page.locator('#ll-tools-category-display')).toBeVisible();
  await expect(page.locator('#ll-tools-category-display')).toHaveText('Foods');

  await page.evaluate(async () => {
    const api = window.LLFlashcards;
    api.State.introducedWordIDs = [9101, 9102];
    window.jQuery('#ll-tools-flashcard').empty();
    await api.Selection.fillQuizOptions(api.State.wordsByCategory.Animals[0]);
  });
  await expect(page.locator('#ll-tools-flashcard .flashcard-container')).toHaveCount(2);
  await expect(page.locator('#ll-tools-category-display')).toBeVisible();
  await expect(page.locator('#ll-tools-category-display')).toHaveText('Animals');
});

test('daily Learn renders distinct answers from the active review words and excludes unrelated cached options', async ({ page }) => {
  const rows = ['Dog','Cat','Cow','Horse'].map((title,index) => ({id:index + 1,title,image:title + '.jpg'}));
  await mountSelectionHarness(page, {
    categories: [{ name:'Animals', prompt_type:'audio', option_type:'image' }],
    targetCategoryName:'Animals',
    wordsByCategory:{Animals:rows},
    optionWordsByCategory:{Animals:[{id:99,title:'Fish',image:'Fish.jpg'}, ...rows]}
  });
  await page.addScriptTag({content:learningSource});
  const rounds = await page.evaluate(async () => {
    const {State, Selection, Modes:{Learning}} = window.LLFlashcards;
    Object.assign(window.llToolsFlashcardsData, {
      lastLaunchPlan:{mode:'learning',details:{daily_goal_reason:'learn',target_word_ids:[1]}},
      dailyLearnTargetWordIds:[1], sessionWordIds:[1,2,3,4]
    });
    Learning.initialize();
    State.introducedWordIDs = Learning.selectTargetWord().map(word => word.id);
    const rendered = [];
    for (let i = 0; i < 12; ++i) {
      const word = Learning.selectTargetWord();
      if (!word) break;
      window.jQuery('#ll-tools-flashcard').empty();
      Learning.beforeOptionsFill();
      await Selection.fillQuizOptions(word);
      const ids = Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'),
        card => Number(card.dataset.wordId));
      rendered.push({target:word.id,ids});
      Learning.onCorrectAnswer({targetWord:word});
    }
    return rendered;
  });
  expect(rounds.filter(round => round.target === 1)).toHaveLength(3);
  expect(rounds.filter(round => round.target === 1).map(round => round.ids.length)).toEqual([2,3,4]);
  expect(rounds.some(round => round.target !== 1)).toBe(true);
  for (const {target,ids} of rounds) {
    expect(ids).toContain(target);
    expect(new Set(ids).size).toBeGreaterThanOrEqual(2);
    expect(ids.every(id => [1,2,3,4].includes(id))).toBe(true);
  }
});

test('learning mode matches introduced IDs even when word payload IDs are strings', async ({ page }) => {
  const category = 'Learning string IDs';
  const targetWord = {
    id: '801',
    title: 'Target',
    label: 'Target'
  };
  const introducedDistractor = {
    id: '802',
    title: 'Distractor',
    label: 'Distractor'
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'text_translation' }],
    targetCategoryName: category,
    desiredCount: 4,
    wordsByCategory: {
      [category]: [targetWord, introducedDistractor]
    },
    optionWordsByCategory: {
      [category]: [targetWord, introducedDistractor]
    },
    state: {
      isLearningMode: true,
      categoryNames: [category],
      introducedWordIDs: [801, 802],
      wordsByCategory: {
        [category]: [targetWord, introducedDistractor]
      }
    }
  });

  const result = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Learning string IDs' }, word);
    try {
      window.LLFlashcards.Selection.fillQuizOptions(target);
      const ids = Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
        .map((el) => Number(el.getAttribute('data-word-id')) || 0)
        .filter((id) => id > 0);
      return { threw: false, ids };
    } catch (error) {
      return {
        threw: true,
        code: String((error && error.code) || '')
      };
    }
  }, targetWord);

  expect(result.threw).toBe(false);
  expect(result.ids).toEqual([801, 802]);
});

test('learning mode uses sign-language image-image presentation override', async ({ page }) => {
  const category = 'ASL basics';

  await mountSelectionHarness(page, {
    categories: [{
      name: category,
      prompt_type: 'image',
      option_type: 'text_title',
      learning_prompt_type: 'image',
      learning_option_type: 'image',
      learning_supported: true,
      sign_language_mode: true
    }],
    targetCategoryName: category,
    state: {
      isLearningMode: true,
      categoryNames: [category]
    }
  });

  const config = await page.evaluate((categoryName) => {
    return window.LLFlashcards.Selection.getCategoryConfig(categoryName);
  }, category);

  expect(config.prompt_type).toBe('image');
  expect(config.option_type).toBe('image');
  expect(config.mode).toBe('image');
  expect(config.learning_supported).toBe(true);
});

test('learning introduction advances image-only sign cards without creating audio', async ({ page }) => {
  const category = 'ASL signs';

  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-content">
      <div id="ll-tools-flashcard"></div>
      <button id="ll-tools-repeat-flashcard" type="button"></button>
    </div>
  `);
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate((categoryName) => {
    const STATES = {
      QUIZ_READY: 'quiz_ready',
      INTRODUCING_WORDS: 'introducing_words',
      SHOWING_RESULTS: 'showing_results'
    };
    window.__createdAudioUrls = [];
    window.__showLoadingErrorCalls = 0;
    window.__startQuizRoundCalls = 0;
    window.__learningProgressSnapshots = [];
    window.llToolsFlashcardsData = {
      introSilenceMs: 0,
      introWordSilenceMs: 0,
      introNoAudioReadMs: 0
    };
    window.LLFlashcards = {
      State: {
        STATES,
        AUDIO_REPETITIONS: 1,
        currentFlowState: STATES.QUIZ_READY,
        currentCategoryName: categoryName,
        wordsByCategory: {},
        categoryNames: [categoryName],
        isIntroducingWord: true,
        isLearningMode: true,
        abortAllOperations: false,
        introducedWordIDs: [],
        wordIntroductionProgress: {},
        wordCorrectCounts: {},
        wrongAnswerQueue: [],
        learningWordSets: [],
        addTimeout: function () {},
        canIntroduceWords: function () { return true; },
        getState: function () { return this.currentFlowState; },
        isIntroducing: function () { return this.currentFlowState === STATES.INTRODUCING_WORDS; },
        transitionTo: function (nextState) {
          this.currentFlowState = nextState;
          return true;
        },
        forceTransitionTo: function (nextState) {
          this.currentFlowState = nextState;
          return true;
        }
      },
      Selection: {
        getCategoryConfig: function () {
          return {
            prompt_type: 'image',
            option_type: 'image',
            learning_prompt_type: 'image',
            learning_option_type: 'image',
            learning_supported: true,
            sign_language_mode: true
          };
        },
        getCurrentDisplayMode: function () {
          return 'image';
        }
      },
      Util: {
        promptTypeHasImage: function (promptType) {
          return promptType === 'image';
        },
        promptTypeHasAudio: function (promptType) {
          return promptType === 'audio' || promptType === 'image_audio';
        }
      },
      Dom: {
        hideLoading: function () { return Promise.resolve(); },
        disableRepeatButton: function () {},
        enableRepeatButton: function () {},
        restoreHeaderUI: function () {},
        updateLearningProgress: function (total, correct, introProgress) {
          window.__learningProgressSnapshots.push({
            total,
            introProgress: Object.assign({}, introProgress || {})
          });
        }
      },
      Cards: {
        appendWordToContainer: function (word) {
          const $card = window.jQuery('<div>', {
            class: 'flashcard-container',
            'data-word-id': String((word && word.id) || '')
          });
          window.jQuery('#ll-tools-flashcard').append($card);
          return $card;
        }
      },
      Results: {},
      Modes: {}
    };
    window.FlashcardLoader = {
      loadResourcesForWord: function () { return Promise.resolve(); }
    };
    window.FlashcardAudio = {
      selectBestAudio: function () { return ''; },
      createIntroductionAudio: function (url) {
        window.__createdAudioUrls.push(String(url || ''));
        return null;
      }
    };
  }, category);
  await page.addScriptTag({ content: learningSource });

  const result = await page.evaluate(async () => {
    const word = {
      id: 901,
      title: 'Hello',
      label: 'Hello',
      image: 'https://example.test/hello.jpg'
    };
    const Learning = window.LLFlashcards.Modes.Learning;
    let finish;
    const finished = new Promise(resolve => { finish = resolve; });
    const handled = Learning.handlePostSelection([word], {
      setGuardedTimeout: function (fn) { return window.setTimeout(fn, 0); },
      startQuizRound: function () { window.__startQuizRoundCalls += 1; finish(); },
      showLoadingError: function () { window.__showLoadingErrorCalls += 1; finish(); }
    });
    await finished;
    return {
      handled,
      createdAudioUrls: window.__createdAudioUrls.slice(),
      showLoadingErrorCalls: window.__showLoadingErrorCalls,
      startQuizRoundCalls: window.__startQuizRoundCalls,
      introducedWordIDs: window.LLFlashcards.State.introducedWordIDs.slice(),
      progress: Object.assign({}, window.LLFlashcards.State.wordIntroductionProgress)
    };
  });

  expect(result.handled).toBe(true);
  expect(result.createdAudioUrls).toEqual([]);
  expect(result.showLoadingErrorCalls).toBe(0);
  expect(result.startQuizRoundCalls).toBe(1);
  expect(result.introducedWordIDs).toEqual([901]);
  expect(result.progress['901']).toBe(1);
});

async function mountTextIntroduction(page, category) {
  await page.goto('about:blank');
  await page.setContent(`
    <div id="ll-tools-flashcard-content">
      <div id="ll-tools-flashcard"></div>
      <button id="ll-tools-repeat-flashcard" type="button"></button>
    </div>
  `);
  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: utilSource });
  await page.evaluate((categoryName) => {
    const STATES = {
      QUIZ_READY: 'quiz_ready',
      INTRODUCING_WORDS: 'introducing_words',
      SHOWING_RESULTS: 'showing_results'
    };
    window.__createdAudioUrls = [];
    window.__startQuizRoundCalls = 0;
    window.__scheduledDelays = [];
    window.__introStudyEvents = [];
    window.llToolsFlashcardsData = {
      introSilenceMs: 0,
      introWordSilenceMs: 0,
      introNoAudioReadMs: 1234
    };
    window.LLFlashcards = {
      State: {
        STATES,
        AUDIO_REPETITIONS: 2,
        currentFlowState: STATES.QUIZ_READY,
        currentCategoryName: categoryName,
        wordsByCategory: {},
        categoryNames: [categoryName],
        isIntroducingWord: true,
        isLearningMode: true,
        abortAllOperations: false,
        introducedWordIDs: [],
        wordIntroductionProgress: {},
        wordCorrectCounts: {},
        wrongAnswerQueue: [],
        learningWordSets: [],
        addTimeout: function () {},
        canIntroduceWords: function () { return true; },
        getState: function () { return this.currentFlowState; },
        isIntroducing: function () { return this.currentFlowState === STATES.INTRODUCING_WORDS; },
        transitionTo: function (nextState) {
          this.currentFlowState = nextState;
          return true;
        },
        forceTransitionTo: function (nextState) {
          this.currentFlowState = nextState;
          return true;
        }
      },
      Selection: {
        getCategoryConfig: function () {
          return {
            prompt_type: 'text_translation',
            option_type: 'text_title',
            learning_supported: true
          };
        },
        getCurrentDisplayMode: function () {
          return 'text';
        }
      },
      Util: window.LLFlashcards.Util,
      Dom: {
        hideLoading: function () { return Promise.resolve(); },
        disableRepeatButton: function () {},
        enableRepeatButton: function () {},
        restoreHeaderUI: function () {},
        updateLearningProgress: function () {}
      },
      Cards: {
        appendWordToContainer: function () {
          throw new Error('text-to-text intro should render a pair card');
        }
      },
      Results: {},
      Modes: {}
    };
    window.FlashcardLoader = {
      loadResourcesForWord: function () { return Promise.resolve(); }
    };
    window.FlashcardAudio = {
      selectBestAudio: function () { return ''; },
      createIntroductionAudio: function (url) {
        window.__createdAudioUrls.push(String(url || ''));
        return null;
      }
    };
  }, category);
  await page.addScriptTag({ content: learningSource });
}

test('learning introduction shows prompt and answer for text-to-text categories', async ({ page }) => {
  const category = 'Hebrew text pair';
  await mountTextIntroduction(page, category);
  const result = await page.evaluate(async () => {
    window.LLFlashcards.ProgressTracker = {
      trackCategoryStudy(entry) { window.__introStudyEvents.push(entry); },
      trackWordExposure(entry) { window.__introStudyEvents.push(entry); },
      trackWordOutcome(entry) { window.__introStudyEvents.push(entry); }
    };
    const word = {
      id: 902,
      title: 'amar',
      label: 'amar',
      prompt_label: 'he said',
      translation: 'he said'
    };
    const Learning = window.LLFlashcards.Modes.Learning;
    const studyCountsBeforeEachRead = [];
    let startQuiz;
    const started = new Promise(resolve => { startQuiz = resolve; });
    const handled = Learning.handlePostSelection([word], {
      setGuardedTimeout: function (fn, delay) {
        window.__scheduledDelays.push(Number(delay) || 0);
        if (delay === 1234) studyCountsBeforeEachRead.push(window.__introStudyEvents.length);
        return window.setTimeout(fn, 0);
      },
      startQuizRound: function () { window.__startQuizRoundCalls += 1; startQuiz(); },
      showLoadingError: function () {}
    });
    await started;
    const card = document.querySelector('#ll-tools-flashcard .ll-learning-intro-pair-card');
    return {
      handled,
      prompt: card ? String(card.querySelector('.ll-learning-intro-pair-prompt')?.textContent || '') : '',
      answer: card ? String(card.querySelector('.ll-learning-intro-pair-answer')?.textContent || '') : '',
      pairCardCount: document.querySelectorAll('#ll-tools-flashcard .ll-learning-intro-pair-card').length,
      createdAudioUrls: window.__createdAudioUrls.slice(),
      startQuizRoundCalls: window.__startQuizRoundCalls,
      studyEvents: window.__introStudyEvents,
      studyCountsBeforeEachRead,
      scheduledDelays: window.__scheduledDelays.slice(),
      introducedWordIDs: window.LLFlashcards.State.introducedWordIDs.slice(),
      progress: Object.assign({}, window.LLFlashcards.State.wordIntroductionProgress)
    };
  });

  expect(result.handled).toBe(true);
  expect(result.pairCardCount).toBe(1);
  expect(result.prompt).toBe('he said');
  expect(result.answer).toBe('amar');
  expect(result.createdAudioUrls).toEqual([]);
  expect(result.scheduledDelays).toContain(1234);
  expect(result.startQuizRoundCalls).toBe(1);
  expect(result.introducedWordIDs).toEqual([902]);
  expect(result.progress['902']).toBe(2);
  expect(result.studyCountsBeforeEachRead).toEqual([0,0]);
  expect(result.studyEvents).toEqual([{mode:'learning',wordId:902,categoryName:category,units:1}]);
});

for (const entrypoint of ['daily goal', 'short daily goal', 'Progress']) {
  const daily = entrypoint !== 'Progress';
  const short = entrypoint === 'short daily goal';
  test('a Learn introduction from ' + entrypoint + ' saves exactly one study event after reading', async ({page}) => {
    await mountTextIntroduction(page,'Hebrew text pair');
    await page.evaluate(({daily,short}) => {
      const sessionWordIds = [25,26,27,28];
      const targets = short ? [25,26,27] : sessionWordIds;
      Object.assign(window.llToolsFlashcardsData,{runtimeMode:'wp',ajaxurl:'/ajax',isUserLoggedIn:true,
        userStudyNonce:'study',wordsetIds:[77],categories:[{id:12,name:'Hebrew text pair'}],
        sessionWordIds, dailyLearnTargetWordIds:daily ? targets : [],
        lastLaunchPlan:{mode:'learning',source:daily ? 'wordset_level' : 'wordset_progress_selection_start',
          details:daily ? {daily_goal_reason:'learn',target_word_ids:targets} : {}}});
      window.__introBatches = [];
      window.jQuery.post = (_url, data) => {
        const events = JSON.parse(data.events);
        window.__introBatches.push(...events);
        return window.jQuery.Deferred().resolve({success:true,data:{stats:{
          received:events.length,processed:events.length,duplicates:0,invalid:0,failed:0,failed_event_uuids:[]
        }}});
      };
    },{daily,short});
    const trackerSource = fs.readFileSync(path.resolve(__dirname,'../../../js/flashcard-widget/progress-tracker.js'),'utf8');
    await page.addScriptTag({content:trackerSource});
    const result = await page.evaluate(async () => {
      const {State,Modes,ProgressTracker:tracker} = window.LLFlashcards;
      tracker.setContext({mode:'learning',wordsetId:77,categoryIds:[12]});
      const target = {id:902,progress_word_id:25,category_id:12,title:'amar',translation:'he said'};
      const unavailable = {id:903,progress_word_id:26,category_id:12};
      State.wordsByCategory['Hebrew text pair'] = [target, unavailable, {id:904,progress_word_id:27}, {id:28}];
      Modes.Learning.initialize();
      State.isIntroducingWord = true;
      const readCounts = [];
      // Present the first target twice, followed by an entry with nothing available to read.
      await new Promise(resolve => Modes.Learning.handlePostSelection([target,target,unavailable],{
        setGuardedTimeout(fn,delay) {
          if (delay === 1234) readCounts.push(tracker.getQueueSize());
          return window.setTimeout(fn,0);
        },
        startQuizRound:resolve
      }));
      const pending = tracker.getQueueSize();
      await tracker.flush();

      // Exit just before the final read interval ends. A stale callback must not record this target.
      State.isIntroducingWord = true;
      await new Promise(resolve => {
        let reads = 0;
        Modes.Learning.handlePostSelection([{...target,id:904,progress_word_id:27}],{
          setGuardedTimeout(fn,delay) {
            if (delay === 1234 && ++reads === 2) {
              State.abortAllOperations = true;
              fn();
              resolve();
              return 0;
            }
            return window.setTimeout(fn,0);
          }
        });
      });
      await tracker.flush();
      return {readCounts,pending,events:window.__introBatches,correct:State.wordCorrectCounts};
    });
    expect(result.readCounts).toEqual([0,0,1,1,1,1]);
    expect(result.pending).toBe(1);
    expect(result.events).toHaveLength(1);
    expect(result.events[0]).toMatchObject({event_type:daily ? 'word_exposure' : 'category_study',
      mode:'learning',word_id:25,category_id:12,wordset_id:77});
    expect(result.events[0].payload).toEqual(daily
      ? {event_source: short ? 'daily_learn_round' : 'learning_introduction'} : {units:1});
    expect(result.events[0]).not.toHaveProperty('is_correct');
    expect(result.correct).toEqual({});
  });
}

test('throws a hard error when fewer than two options are truly available', async ({ page }) => {
  const category = 'Unrecoverable overrides';
  const targetWord = {
    id: 711,
    title: 'Solo',
    label: 'Solo',
    specific_wrong_answer_ids: [999]
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'text_translation' }],
    targetCategoryName: category,
    desiredCount: 4,
    wordsByCategory: {
      [category]: [targetWord]
    },
    optionWordsByCategory: {
      [category]: [targetWord]
    }
  });

  const result = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Unrecoverable overrides' }, word);
    try {
      window.LLFlashcards.Selection.fillQuizOptions(target);
      return { threw: false, code: '' };
    } catch (error) {
      return {
        threw: true,
        code: String((error && error.code) || ''),
        message: String((error && error.message) || '')
      };
    }
  }, targetWord);

  expect(result.threw).toBe(true);
  expect(result.code).toBe('LL_MINIMUM_OPTIONS_VIOLATION');
});

test('uses expanded option pool for progress-filtered practice sessions', async ({ page }) => {
  const category = 'Progress filtered images';
  const targetWord = {
    id: 84226,
    title: 'Target',
    label: 'Target',
    audio: 'target.mp3',
    image: 'target.jpg',
    wordset_ids: [101]
  };
  const distractorWord = {
    id: 84227,
    title: 'Distractor',
    label: 'Distractor',
    audio: 'distractor.mp3',
    image: 'distractor.jpg',
    wordset_ids: [101]
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    desiredCount: 2,
    wordsByCategory: {
      [category]: [targetWord]
    },
    optionWordsByCategory: {
      [category]: [targetWord, distractorWord]
    }
  });

  const result = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Progress filtered images' }, word);
    try {
      window.LLFlashcards.Selection.fillQuizOptions(target);
      return {
        threw: false,
        optionIds: Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
          .map((card) => Number(card.getAttribute('data-word-id')) || 0)
      };
    } catch (error) {
      return {
        threw: true,
        code: String((error && error.code) || ''),
        optionIds: []
      };
    }
  }, targetWord);

  expect(result.threw).toBe(false);
  expect(result.optionIds.sort((a, b) => a - b)).toEqual([84226, 84227]);
});

test('excludes failed image distractors while refilling from the expanded option pool', async ({ page }) => {
  const category = 'Progress filtered image recovery';
  const targetWord = {
    id: 84226,
    title: 'Target',
    label: 'Target',
    audio: 'target.mp3',
    image: 'target.jpg',
    wordset_ids: [101]
  };
  const failedDistractor = {
    id: 84227,
    title: 'Failed distractor',
    label: 'Failed distractor',
    audio: 'failed.mp3',
    image: 'failed.jpg',
    wordset_ids: [101]
  };
  const healthyReserve = {
    id: 84228,
    title: 'Healthy reserve',
    label: 'Healthy reserve',
    audio: 'reserve.mp3',
    image: 'reserve.jpg',
    wordset_ids: [101]
  };

  await mountSelectionHarness(page, {
    categories: [{ name: category, prompt_type: 'audio', option_type: 'image' }],
    targetCategoryName: category,
    desiredCount: 2,
    wordsByCategory: {
      [category]: [targetWord]
    },
    optionWordsByCategory: {
      [category]: [targetWord, failedDistractor, healthyReserve]
    }
  });

  const result = await page.evaluate((word) => {
    const target = Object.assign({ __categoryName: 'Progress filtered image recovery' }, word);
    window.LLFlashcards.Selection.fillQuizOptions(target, {
      excludedOptionWordIds: [84227]
    });
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .flashcard-container'))
      .map((card) => Number(card.getAttribute('data-word-id')) || 0);
  }, targetWord);

  expect(result).toEqual([84226, 84228]);
});
