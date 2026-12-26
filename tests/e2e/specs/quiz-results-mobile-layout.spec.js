const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const flashcardCssSource = fs.readFileSync(
  path.resolve(__dirname, '../../../css/flashcard/base.css'),
  'utf8'
);

test('child quiz results celebrate once after quiz audio stops and honor reduced motion', async ({ page }) => {
  await page.emulateMedia({reducedMotion: 'reduce'});
  await page.setContent('<div id="quiz-results"><h2 id="quiz-results-title"></h2></div>');
  await page.addScriptTag({path: require.resolve('jquery')});
  await page.addScriptTag({path: path.resolve(__dirname, '../../../js/flashcard-widget/state.js')});
  await page.addStyleTag({path: path.resolve(__dirname, '../../../css/flashcard/mode-learning.css')});
  await page.evaluate(() => {
    window.sounds = [];
    window.confettiBursts = 0;
    window.LLFlashcards.Dom = {hideLoading() {}};
    window.LLFlashcards.Effects = {startConfetti() { window.confettiBursts++; }};
    window.LLFlashcards.Util = {};
    window.LLFlashcards.State.widgetActive = true;
    window.LLFlashcards.State.forceTransitionTo(window.LLFlashcards.State.STATES.SHOWING_RESULTS);
    window.LLToolsChildFeedback = {
      ageRange: '5-9',
      motionAllowed: () => !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
      play: sound => window.sounds.push(sound)
    };
    window.FlashcardAudio = {pauseAllAudio: () => Promise.resolve(), startNewSession: () => Promise.resolve()};
  });
  await page.addScriptTag({path: path.resolve(__dirname, '../../../js/flashcard-widget/results.js')});
  await page.evaluate(() => {
    const {Results, State} = window.LLFlashcards;
    State.isLearningMode = true;
    State.wordCorrectCounts = {7: State.MIN_CORRECT_COUNT};
    window.FlashcardAudio.pauseAllAudio = () => new Promise(resolve => { window.stopAudio = resolve; });
    Results.showResults();
  });
  await expect(page.locator('.ll-learning-checkmark--child')).toBeVisible();
  await expect(page.locator('.ll-learning-checkmark')).toHaveCSS('animation-name', 'none');
  expect(await page.evaluate(() => window.sounds)).toEqual([]);
  await page.evaluate(() => window.stopAudio());
  await expect.poll(() => page.evaluate(() => window.sounds)).toEqual(['quizComplete']);
  await page.evaluate(() => {
    const {Results, State} = window.LLFlashcards;
    window.FlashcardAudio.pauseAllAudio = () => Promise.resolve();
    Results.showResults();
    State.modeSessionCompleteTracked = false;
    State.isLearningMode = false;
    State.quizResults = {correctOnFirstTry: 0, incorrect: [7], wordAttempts: {}};
    Results.showResults();
  });
  await expect.poll(() => page.evaluate(() => window.sounds)).toEqual(['quizComplete', 'quizComplete']);
  expect(await page.evaluate(() => window.confettiBursts)).toBe(0);
});

test('quiz glyphs retain their mode colors and stay decorative on lesson, wordset, level and result buttons', async ({ page }) => {
  const palette = {
    learning: ['#000000', '#8a5600', '#e7b952'],
    practice: ['#1d4d99'],
    listening: ['#8a5600', '#e7b952'],
    gender: ['#1e40af', '#9d174d'],
    'self-check': ['#15803d', '#c64545']
  };
  const icons = Object.keys(palette);
  const svg = mode => fs.readFileSync(path.resolve(__dirname, '../../../media/' + mode + '-symbol.svg'), 'utf8');
  const buttons = (className, iconClass) => icons.map(mode =>
    `<button class="${className}" data-mode="${mode}"><span class="${iconClass}" aria-hidden="true">${svg(mode)}</span>${mode}</button>`
  ).join('');
  await page.setContent(`
    <section class="ll-wordset-page">${buttons('ll-wordset-card__quiz-btn', 'll-wordset-card__quiz-icon')}</section>
    <section class="ll-wordset-page" data-ll-wordset-levels>${buttons('ll-level-button ll-level-activity', 'll-level-mode-icon')}</section>
    <section class="ll-vocab-lesson-page">${buttons('ll-vocab-lesson-mode-button', 'll-vocab-lesson-mode-icon')}</section>
    <section id="quiz-results" style="display:block">${buttons('quiz-mode-button', 'button-icon')}</section>`);
  for (const file of ['wordset-pages.css', 'wordset-levels.css', 'vocab-lesson-pages.css', 'flashcard/base.css']) {
    await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/' + file) });
  }
  // Exercise themes that apply presentation to every SVG and drawing primitive.
  await page.addStyleTag({ content: 'svg, svg * { fill: magenta !important; stroke: blue !important; }' });
  const checks = await page.locator('button').evaluateAll(buttons => buttons.map(button => {
    const svg = button.querySelector('svg');
    const paints = new Set();
    for (const shape of svg.querySelectorAll('path, circle')) {
      const style = getComputedStyle(shape);
      for (const color of [style.fill, style.stroke]) {
        if (color !== 'none') paints.add(color);
      }
    }
    return { mode: button.dataset.mode, paints: [...paints].sort(),
      decorative: svg.getAttribute('aria-hidden') === 'true' && svg.getAttribute('focusable') === 'false' };
  }));
  const rgb = hex => 'rgb(' + hex.slice(1).match(/../g).map(pair => parseInt(pair, 16)).join(', ') + ')';
  expect(checks).toHaveLength(4 * icons.length);
  for (const { mode, paints, decorative } of checks) {
    expect(paints, mode).toEqual(palette[mode].map(rgb).sort());
    expect(decorative).toBe(true);
  }
  for (const mode of icons) {
    await expect(page.getByRole('button', { name: mode, exact: true })).toHaveCount(4);
  }
  // A user-selected contrast theme supplies the control's foreground for every painted shape.
  for (const colorScheme of ['light', 'dark']) {
    await page.emulateMedia({ forcedColors: 'active', colorScheme });
    const legible = await page.locator('button').evaluateAll(buttons => buttons.every(button => {
      const foreground = getComputedStyle(button).color;
      return [...button.querySelectorAll('svg path, svg circle')].every(shape => {
        const { fill, stroke } = getComputedStyle(shape);
        return (fill === foreground && stroke === 'none') || (stroke === foreground && fill === 'none');
      });
    }));
    expect(legible).toBe(true);
  }
});

test('mobile quiz results stay near the top of the popup', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('about:blank');
  await page.setContent(`
    <body class="ll-tools-flashcard-open">
      <div id="ll-tools-flashcard-container">
        <div id="ll-tools-flashcard-popup" style="display:block;">
          <div id="ll-tools-flashcard-quiz-popup">
            <button id="ll-tools-close-flashcard" type="button" aria-label="Close">&times;</button>
            <div id="ll-tools-flashcard-header" style="display:none;"></div>
            <div id="ll-tools-flashcard-content">
              <div id="ll-tools-prompt" style="display:none;"></div>
              <div id="ll-tools-flashcard" style="display:none;"></div>
            </div>
            <div id="quiz-results" style="display:block;">
              <h2 id="quiz-results-title">Ev Esyasi: Mutfak 1</h2>
              <p><strong>Correct:</strong> <span id="correct-count">0</span> / <span id="total-questions">4</span></p>
              <div id="quiz-mode-buttons" style="display:flex; margin-top:20px;">
                <button id="restart-practice-mode" class="quiz-button quiz-mode-button" type="button">
                  <span class="button-icon" aria-hidden="true" data-emoji="↻"></span>
                  <span>Tekrarla</span>
                </button>
                <button id="restart-learning-mode" class="quiz-button quiz-mode-button" type="button">
                  <span class="button-icon" aria-hidden="true" data-emoji="🎓"></span>
                  <span>Ogren</span>
                </button>
                <button id="restart-self-check-mode" class="quiz-button quiz-mode-button" type="button">
                  <span class="button-icon" aria-hidden="true" data-emoji="✔✖"></span>
                  <span>Kontrol</span>
                </button>
                <button id="restart-gender-mode" class="quiz-button quiz-mode-button" type="button">
                  <span class="button-icon" aria-hidden="true" data-emoji="⚥"></span>
                  <span>Cinsiyet</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </body>
  `);
  await page.addStyleTag({ content: flashcardCssSource });

  const metrics = await page.evaluate(() => {
    const results = document.querySelector('#quiz-results');
    const popup = document.querySelector('#ll-tools-flashcard-quiz-popup');
    const close = document.querySelector('#ll-tools-close-flashcard');
    const buttons = Array.from(document.querySelectorAll('#quiz-mode-buttons .quiz-mode-button'));
    if (!results || !popup || !close || !buttons.length) {
      return null;
    }

    const resultsRect = results.getBoundingClientRect();
    const popupRect = popup.getBoundingClientRect();
    const closeRect = close.getBoundingClientRect();
    const lastButtonRect = buttons[buttons.length - 1].getBoundingClientRect();

    return {
      closeTop: Math.round(closeRect.top - popupRect.top),
      closeRightGap: Math.round(popupRect.right - closeRect.right),
      closeBottom: Math.round(closeRect.bottom - popupRect.top),
      topOffset: Math.round(resultsRect.top - popupRect.top),
      lastButtonBottom: Math.round(lastButtonRect.bottom - popupRect.top),
      viewportHeight: window.innerHeight
    };
  });

  expect(metrics).not.toBeNull();
  expect(metrics.closeTop).toBeGreaterThanOrEqual(8);
  expect(metrics.closeTop).toBeLessThan(40);
  expect(metrics.closeRightGap).toBeGreaterThanOrEqual(8);
  expect(metrics.closeRightGap).toBeLessThan(40);
  expect(metrics.closeBottom).toBeLessThan(metrics.topOffset);
  expect(metrics.topOffset).toBeGreaterThanOrEqual(40);
  expect(metrics.topOffset).toBeLessThan(180);
  expect(metrics.lastButtonBottom).toBeLessThanOrEqual(metrics.viewportHeight - 24);
});

test('mobile continuation error resists hostile theme styles and hides in-round controls', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('about:blank');
  await page.setContent(`
    <body class="ll-tools-flashcard-open">
      <div id="ll-tools-flashcard-container">
        <div id="ll-tools-flashcard-popup" style="display:block;">
          <div id="ll-tools-flashcard-quiz-popup" class="ll-tools-error-state">
            <button id="ll-tools-close-flashcard" type="button" aria-label="Close">&times;</button>
            <div id="ll-tools-flashcard-header">
              <div id="ll-tools-learning-progress" style="display:block;"></div>
            </div>
            <div id="ll-tools-flashcard-content"></div>
            <div id="quiz-results" class="ll-tools-error-state" style="display:block;">
              <h2 id="quiz-results-title">Bir şeyler ters gitti</h2>
              <p id="quiz-results-message"><strong>Hata ayrıntıları:</strong> Lütfen tekrar deneyin.</p>
              <button id="restart-quiz" class="quiz-button" type="button">Yeniden Dene</button>
            </div>
          </div>
        </div>
      </div>
    </body>
  `);
  await page.addStyleTag({ content: flashcardCssSource });
  await page.addStyleTag({ content: `
    #ll-tools-flashcard-quiz-popup button {
      min-height: 20px !important;
      padding: 2px 44px !important;
      border: 8px solid #ff5d22 !important;
      border-radius: 0 !important;
      background: #ff763b !important;
      color: #ffffff !important;
      font: 700 24px/1 cursive !important;
      text-transform: uppercase !important;
      box-shadow: 0 0 0 20px #ff763b !important;
    }
    #ll-tools-flashcard-quiz-popup #quiz-results {
      padding: 0 !important;
      border: 8px solid #ff763b !important;
      border-radius: 0 !important;
      background: #111111 !important;
      color: #ffffff !important;
    }
  ` });

  await expect(page.locator('#ll-tools-learning-progress')).toBeHidden();
  await expect(page.locator('#ll-tools-mode-switcher-wrap, #ll-tools-mode-switcher, #ll-tools-mode-menu')).toHaveCount(0);

  const metrics = await page.evaluate(() => {
    const results = document.querySelector('#quiz-results');
    const retry = document.querySelector('#restart-quiz');
    const resultStyle = window.getComputedStyle(results);
    const retryStyle = window.getComputedStyle(retry);
    const resultRect = results.getBoundingClientRect();
    const retryRect = retry.getBoundingClientRect();
    return {
      resultBackground: resultStyle.backgroundColor,
      resultBorderRadius: resultStyle.borderRadius,
      retryBackground: retryStyle.backgroundColor,
      retryColor: retryStyle.color,
      retryBorderRadius: retryStyle.borderRadius,
      retryTextTransform: retryStyle.textTransform,
      retryHeight: retryRect.height,
      left: resultRect.left,
      right: resultRect.right,
      viewportWidth: window.innerWidth,
      overflowWidth: document.documentElement.scrollWidth
    };
  });

  expect(metrics.resultBackground).toBe('rgb(255, 255, 255)');
  expect(metrics.resultBorderRadius).toBe('18px');
  expect(metrics.retryBackground).toBe('rgb(255, 255, 255)');
  expect(metrics.retryColor).toBe('rgb(31, 41, 55)');
  expect(metrics.retryBorderRadius).toBe('12px');
  expect(metrics.retryTextTransform).toBe('none');
  expect(metrics.retryHeight).toBeGreaterThanOrEqual(44);
  expect(metrics.left).toBeGreaterThanOrEqual(12);
  expect(metrics.right).toBeLessThanOrEqual(metrics.viewportWidth - 12);
  expect(metrics.overflowWidth).toBeLessThanOrEqual(metrics.viewportWidth);

  await page.locator('#restart-quiz').hover();
  await expect(page.locator('#restart-quiz')).toHaveCSS('background-color', 'rgb(248, 250, 252)');
  await page.locator('#restart-quiz').focus();
  await expect(page.locator('#restart-quiz')).toHaveCSS('outline-width', '3px');
});
