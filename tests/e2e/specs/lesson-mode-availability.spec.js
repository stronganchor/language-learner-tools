const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const jquery = fs.readFileSync(require.resolve('jquery'), 'utf8');
const source = (name) => fs.readFileSync(path.resolve(__dirname, '../../../js/flashcard-widget', name), 'utf8');

async function mount(page, options = {}) {
  await page.goto('about:blank');
  await page.setContent(`<div id="ll-tools-flashcard-quiz-popup"><div id="quiz-results"><h2 id="quiz-results-title"></h2><p><span id="correct-count"></span></p><span id="total-questions"></span></div><div id="quiz-mode-buttons"></div><div id="ll-study-results-actions"><button id="ll-study-results-same-chunk">Repeat</button><button id="ll-study-results-different-chunk">Next activity</button><button id="ll-study-results-next-chunk">Next</button><span id="ll-study-results-suggestion"></span></div></div>`);
  await page.addScriptTag({ content: jquery });
  await page.evaluate((opts) => {
    const noop = () => {};
    window.llToolsFlashcardsData = {
      categories: [{ name: 'Lesson', prompt_type: 'text_title', option_type: 'text_translation', listening_supported: !!opts.audio }],
      launchContext: 'vocab_lesson',
      availableModes: opts.modes || null
    };
    window.llToolsFlashcardsMessages = { quizResults: 'Results', practiceModeText: 'Practice', selfCheckModeText: 'Self check' };
    window.wordsByCategory = { Lesson: [{ id: 1, title: 'Prompt', translation: 'Answer' }] };
    window.LLFlashcards = {
      State: { categoryNames: ['Lesson'], initialCategoryNames: ['Lesson'], wordsByCategory: window.wordsByCategory,
        quizResults: { correctOnFirstTry: 1, incorrect: [], wordAttempts: {} }, modeSessionCompleteTracked: true,
        wordCorrectCounts: {}, usedWordIDs: [1], DEFAULT_DISPLAY_MODE: 'text_translation',
        isLearningMode: false, isListeningMode: false, isGenderMode: false, isSelfCheckMode: false,
        STATES: {}, transitionTo: noop, clearActiveTimeouts: noop },
      Util: { getCategoryConfig: () => window.llToolsFlashcardsData.categories[0] },
      Dom: { hideLoading: noop, hideHeader: noop, hideFlashcard: noop },
      Effects: { startConfetti: noop }, Modes: {}, Cards: {}
    };
  }, options);
  await page.addScriptTag({ content: source('selection.js') });
}

test('Listen is unavailable for a silent text lesson and becomes available only with published audio metadata', async ({ page }) => {
  await mount(page);
  expect(await page.evaluate(() => window.LLFlashcards.Selection.isListeningSupportedForCategories(['Lesson']))).toBe(false);
  await page.evaluate(() => { window.llToolsFlashcardsData.categories[0].listening_supported = true; });
  expect(await page.evaluate(() => window.LLFlashcards.Selection.isListeningSupportedForCategories(['Lesson']))).toBe(true);
});

test('Practice-only lesson hides the next activity action and rejects other runtime modes', async ({ page }) => {
  await mount(page, { modes: ['practice'], audio: true });
  const modes = await page.evaluate(() => {
    const api = window.LLFlashcards.Selection;
    return ['learning', 'practice', 'listening', 'self-check', 'gender'].map((mode) => api.isModeAllowed(mode));
  });
  expect(modes).toEqual([false, true, false, false, false]);
  await page.addScriptTag({ content: source('results.js') });
  await page.evaluate(() => window.LLFlashcards.Results.showResults());
  await expect(page.locator('#ll-study-results-same-chunk')).toBeVisible();
  await expect(page.locator('#ll-study-results-different-chunk')).toBeHidden();
});

test('guest account prompt appears only after the final learning set and links back to the course', async ({ page }) => {
  await mount(page);
  await page.addScriptTag({ content: source('results.js') });
  await page.evaluate(() => {
    window.jQuery('#quiz-results-title').after('<p id="quiz-results-message"></p>');
    window.llWordsetPageData = { guestLessonAccount: {
      url: 'https://course.test/course/?ll_tools_auth=register#ll-tools-auth-window',
      label: 'Create an account to track your next lessons'
    } };
    const cards = window.LLFlashcards;
    cards.State.isLearningMode = true;
    cards.State.MIN_CORRECT_COUNT = 3;
    cards.State.wordCorrectCounts = { 1: 3 };
    cards.Modes.Learning = { getSetProgress: () => ({ current: 1, total: 2, hasNext: true }) };
    cards.Results.showResults();
  });
  const link = page.getByRole('link', { name: 'Create an account to track your next lessons' });
  await expect(link).toHaveCount(0);
  await page.evaluate(() => {
    window.LLFlashcards.Modes.Learning.getSetProgress = () => ({ current: 2, total: 2, hasNext: false });
    window.LLFlashcards.Results.showResults();
  });
  await expect(link).toBeVisible();
  await expect(link).toHaveAttribute('href', /ll_tools_auth=register#ll-tools-auth-window$/);
  await page.evaluate(() => {
    window.llWordsetPageData.guestLessonAccount = [];
    window.LLFlashcards.Results.showResults();
  });
  await expect(link).toHaveCount(0);
});

test('Practice results offer sign-in alongside registration and keep a single action when registration is off', async ({ page }) => {
  await mount(page);
  await page.addScriptTag({ content: source('results.js') });
  await page.evaluate(() => {
    window.jQuery('#quiz-results-title').after('<p id="quiz-results-message"></p>');
    window.llToolsFlashcardsData.guestLessonAccount = {
      loginUrl: 'https://course.test/course/?ll_tools_auth=login#ll-tools-auth-window',
      loginLabel: 'Sign in',
      url: 'https://course.test/course/?ll_tools_auth=register#ll-tools-auth-window',
      label: 'Create account'
    };
    window.LLFlashcards.Results.showResults();
    window.LLFlashcards.Results.showResults();
  });
  const links = page.locator('#quiz-results .ll-results-guest-account');
  await expect(links).toHaveText(['Sign in', 'Create account']);
  await expect(links.first()).toHaveAttribute('href', /course\/\?ll_tools_auth=login#ll-tools-auth-window$/);
  await expect(links.last()).toHaveAttribute('href', /course\/\?ll_tools_auth=register#ll-tools-auth-window$/);
  await page.evaluate(() => {
    const data = window.llToolsFlashcardsData;
    data.guestLessonAccount = { url: data.guestLessonAccount.loginUrl, label: 'Sign in' };
    window.LLFlashcards.Results.showResults();
  });
  await expect(links).toHaveText(['Sign in']);
});

test('finishing Practice offers Listen for the original lesson and keeps Repeat separate', async ({ page }) => {
  await mount(page, { audio: true, modes: ['practice', 'listening', 'self-check'] });
  await page.evaluate(() => {
    const state = window.LLFlashcards.State;
    state.categoryNames = []; // Practice prunes completed categories before showing results.
    state.quizResults.correctOnFirstTry = 17;
    window.llToolsFlashcardsData.categoryDisplayOverride = 'Quiz 54.1';
    window.llToolsFlashcardsData.modeUi = { listening: { resultsButtonText: 'Dinle' } };
    window.__modes = [];
    window.LLFlashcards.Main = { switchMode: mode => window.__modes.push(mode) };
  });
  await page.addScriptTag({ content: source('results.js') });
  await page.evaluate(() => window.LLFlashcards.Results.showResults());
  const followup = page.locator('#ll-study-results-different-chunk');
  await expect(followup).toHaveAccessibleName('Dinle');
  await followup.click();
  await page.locator('#ll-study-results-same-chunk').click();
  expect(await page.evaluate(() => window.__modes)).toEqual(['listening', 'practice']);
});

test('Self check needs an eligible prompt in the completed lesson, not a distractor or another lesson', async ({ page }) => {
  await mount(page, { modes: ['practice', 'self-check'] });
  await page.addScriptTag({ content: source('../self-check-shared.js') });
  await page.addScriptTag({ content: source('results.js') });
  await page.evaluate(() => {
    const reference = { url: 'https://example.org/a.mp3', text: 'Hello' };
    window.wordsByCategory.Other = [{ id: 4, self_check_reference: reference }];
    window.wordsByCategory.Lesson.push({ id: 2, is_specific_wrong_answer_only: true, self_check_reference: reference });
    window.LLFlashcards.State.categoryNames = [];
    window.LLFlashcards.Results.showResults();
  });
  await expect(page.locator('#ll-study-results-different-chunk')).toBeHidden();
  await expect(page.locator('#ll-study-results-same-chunk')).toBeVisible();
});

test('silent lesson completion advances to an enabled activity instead of Listen', async ({ page }) => {
  await mount(page, { modes: ['practice', 'self-check'] });
  await page.addScriptTag({ content: source('../self-check-shared.js') });
  await page.addScriptTag({ content: source('results.js') });
  await page.evaluate(() => {
    window.wordsByCategory.Lesson[0].self_check_reference = { url: 'https://example.org/a.mp3', text: 'Hello' };
    window.LLFlashcards.Results.showResults();
  });
  await expect(page.locator('#ll-study-results-different-chunk')).toHaveAccessibleName('Self check');
  const next = await page.locator('#ll-study-results-different-chunk').innerHTML();
  expect(next).not.toContain('🎧');
  await page.evaluate(() => {
    window.__next = '';
    window.LLFlashcards.Main = { switchMode: (mode) => { window.__next = mode; } };
  });
  await page.locator('#ll-study-results-different-chunk').click();
  expect(await page.evaluate(() => window.__next)).toBe('self-check');
});

async function mountQuizResults(page) {
  await mount(page, { modes: ['practice', 'learning', 'self-check'] });
  await page.addScriptTag({ content: source('../self-check-shared.js') });
  await page.addScriptTag({ content: source('results.js') });
  await page.evaluate(() => {
    window.llToolsFlashcardsData.launchContext = 'quiz_page';
    window.LLFlashcards.State.categoryNames = [];
    window.jQuery('#quiz-mode-buttons').append(
      '<button id="restart-practice-mode">Practice</button><button id="restart-self-check-mode">Self Check</button>'
    );
    const reference = {url: 'https://example.org/a.mp3', text: 'Hello'};
    window.wordsByCategory.Other = [{id: 2, self_check_reference: reference}];
    window.wordsByCategory.Lesson.push({id: 3, is_specific_wrong_answer_only: true, self_check_reference: reference});
  });
}

for (const mode of ['practice', 'learning', 'empty practice']) {
  test(`quiz ${mode} results offer Self Check only for a reviewed lesson target`, async ({ page }) => {
    await mountQuizResults(page);
    await page.evaluate(mode => {
      const {State, Results} = window.LLFlashcards;
      State.isLearningMode = mode === 'learning';
      if (mode === 'empty practice') State.quizResults.correctOnFirstTry = 0;
      Results.showResults();
    }, mode);
    const button = page.locator('#restart-self-check-mode');
    await expect(page.locator('#restart-practice-mode')).toBeVisible();
    await expect(button).toBeHidden({timeout: 1500});
    await page.evaluate(() => {
      window.wordsByCategory.Lesson[0].self_check_reference = {url: 'https://example.org/a.mp3', text: 'Hello'};
      window.LLFlashcards.Results.showResults();
    });
    await expect(button).toBeVisible();
  });
}

test('quiz results preserve deferred, paged and sampled Self Check candidates without loading more rows', async ({ page }) => {
  await mountQuizResults(page);
  const result = await page.evaluate(() => {
    const {State, Results} = window.LLFlashcards;
    let requests = 0;
    const loader = window.FlashcardLoader = {loadResourcesForCategory() { requests++; }};
    function available() {
      Results.showResults();
      return window.jQuery('#restart-self-check-mode').is(':visible');
    }
    State.initialCategoryNames.push('Later');
    const deferred = available();
    State.initialCategoryNames.pop();
    loader.hasPartialListeningPage = () => true;
    const paged = available();
    loader.hasPartialListeningPage = () => false;
    loader.getQuestionLimit = () => 5;
    const sampled = available();
    window.llToolsFlashcardsData.categories[0].self_check_supported = false;
    const disabled = available();
    return {deferred, paged, sampled, disabled, requests};
  });
  expect(result).toEqual({deferred: true, paged: true, sampled: true, disabled: false, requests: 0});
});
