const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { gameLoadingIndicator, levelGameDialog } = require('../helpers/level-game-handoff');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const optionConflictsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/option-conflicts.js'),
  'utf8'
);
const wordsetGamesSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-games.js'),
  'utf8'
);
const wordsetGamesStyles = fs.readFileSync(
  path.resolve(__dirname, '../../../css/wordset-games.css'),
  'utf8'
);
const gamesPageSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-games-page.js'),
  'utf8'
);
const wordsetPagesSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-pages.js'),
  'utf8'
);
const zipaSourceDirectory = path.resolve(__dirname, '../../../js/zipa');
const zipaGamesSource = fs.readFileSync(path.join(zipaSourceDirectory, 'zipa-games.js'), 'utf8');
const zipaTestOrigin = 'https://zipa-games.example.test';
const zipaTestGames = {
  'speaking-practice': {
    title: 'Speaking Practice', description: 'Say the word aloud. Compare what you said to the target text.'
  },
  'speaking-stack': {
    title: 'Word Stack', description: 'Say the picture before the stack reaches the top.'
  }
};
const zipaTestSlugs = Object.keys(zipaTestGames);

function buildGameCardMarkup(slug, title, description, pending = '') {
  const pendingAttributes = pending === 'zipa'
    ? ' data-ll-wordset-zipa-catalog-card data-ll-wordset-zipa-pending aria-busy="true"'
    : pending === 'native' ? ' data-ll-wordset-game-pending aria-busy="true"' : '';
  const hidden = pending === 'native' && ['unscramble', 'line-up'].includes(slug) ? ' hidden' : '';
  return `
    <article class="ll-wordset-game-card" data-ll-wordset-game-card data-game-slug="${slug}"${pendingAttributes}${hidden}>
      <div class="ll-wordset-game-card__preview"></div>
      <div class="ll-wordset-game-card__body">
        <h2 class="ll-wordset-game-card__title">${title}</h2>
        <p class="ll-wordset-game-card__description">${description}</p>
        <p class="ll-wordset-game-card__status" data-ll-wordset-game-status></p>
      </div>
      <div class="ll-wordset-game-card__actions">
        <span class="ll-wordset-game-card__count" data-ll-wordset-game-count>—</span>
        <button type="button" class="ll-wordset-game-card__launch" data-ll-wordset-game-launch disabled>Play</button>
      </div>
    </article>
  `;
}

function buildGamesMarkup(zipaPending = false, provisionalCatalog = null) {
  const speakingPlayIcon = `<span class="ll-audio-play-icon" aria-hidden="true">
    <svg viewBox="7 6 11 12" focusable="false" aria-hidden="true"><path d="M9 7v10l9-5Z" fill="currentColor"/></svg>
  </span>`;
  return `
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="games" data-ll-wordset-id="77">
      <header class="ll-wordset-subpage-head">
        <a class="ll-wordset-back ll-vocab-lesson-back" data-ll-wordset-games-back href="/wordsets/test-wordset/">
          <span class="ll-wordset-back__label" data-ll-wordset-games-back-label>Test Wordset</span>
        </a>
        <h1 class="ll-wordset-title" id="test-games-title" data-ll-wordset-games-page-title>Games</h1>
      </header>
      <section class="ll-wordset-games-page" data-ll-wordset-games-root>
        <section class="ll-wordset-games-length" data-ll-wordset-game-length-picker aria-label="Words per game">
          <p class="ll-wordset-games-length__label">Words per game</p>
          <div class="ll-wordset-games-length__options" role="group" aria-label="Words per game">
            <button type="button" class="ll-wordset-games-length__option" data-ll-wordset-game-length-option data-word-count="20" aria-pressed="false">
              <span class="screen-reader-text">20 words per game</span>
              <span aria-hidden="true">20</span>
            </button>
            <button type="button" class="ll-wordset-games-length__option" data-ll-wordset-game-length-option data-word-count="50" aria-pressed="true">
              <span class="screen-reader-text">50 words per game</span>
              <span aria-hidden="true">50</span>
            </button>
            <button type="button" class="ll-wordset-games-length__option" data-ll-wordset-game-length-option data-word-count="100" aria-pressed="false">
              <span class="screen-reader-text">100 words per game</span>
              <span aria-hidden="true">100</span>
            </button>
            <button type="button" class="ll-wordset-games-length__option" data-ll-wordset-game-length-option data-word-count="all" aria-pressed="false">
              <span class="screen-reader-text">All available words</span>
              <span aria-hidden="true">All</span>
            </button>
          </div>
        </section>

        <div class="ll-wordset-games-catalog" data-ll-wordset-games-catalog>
          ${provisionalCatalog
            ? Object.entries(provisionalCatalog).map(([slug, game]) => buildGameCardMarkup(slug, game.title, game.description || '', 'native')).join('')
            : buildGameCardMarkup('space-shooter', 'Space Shooter', 'Hear the word. Blast the matching picture.')
              + buildGameCardMarkup('bubble-pop', 'Bubble Pop', 'Hear the word. Pop the matching bubble.')}
          ${zipaPending ? zipaTestSlugs.map((slug) => {
            const { title, description } = zipaTestGames[slug];
            return buildGameCardMarkup(slug, title, description, 'zipa');
          }).join('') : ''}
        </div>

        <div class="ll-wordset-games-notice" data-ll-wordset-games-speaking-notice hidden>
          <p class="ll-wordset-games-notice__text" data-ll-wordset-games-speaking-notice-text></p>
          <a class="ll-wordset-games-notice__link" data-ll-wordset-games-speaking-notice-link href="#" hidden></a>
        </div>

        <div class="ll-wordset-game-run-modal" data-ll-wordset-game-run-modal hidden>
          <div class="ll-wordset-game-run-modal__backdrop" data-ll-wordset-game-run-dismiss aria-hidden="true"></div>
          <section class="ll-wordset-game-run-modal__dialog" data-ll-wordset-game-run-dialog role="dialog" aria-modal="true" aria-label="Wordset game">
            <section class="ll-wordset-game-stage" data-ll-wordset-game-stage data-ll-wordset-active-game="" hidden>
              <div class="ll-wordset-game-stage__hud">
                <div class="ll-wordset-game-stage__stats">
                  <span class="ll-wordset-game-stage__stat">
                    <span class="ll-wordset-game-stage__stat-icon" aria-hidden="true">◎</span>
                    <span data-ll-wordset-game-coins>0</span>
                  </span>
                  <span class="ll-wordset-game-stage__stat">
                    <span class="ll-wordset-game-stage__stat-icon" aria-hidden="true">✦</span>
                    <span data-ll-wordset-game-lives>3</span>
                  </span>
                </div>
                <div class="ll-wordset-game-stage__hud-actions">
                  <button type="button" class="ll-wordset-game-stage__nav ll-wordset-game-stage__nav--replay ll-prompt-audio-button" data-ll-wordset-game-replay-audio>
                    <span class="ll-repeat-audio-ui">
                      <span class="ll-repeat-icon-wrap" aria-hidden="true">
                        <span class="ll-audio-play-icon" aria-hidden="true">
                          <svg xmlns="http://www.w3.org/2000/svg" viewBox="7 6 11 12" focusable="false" aria-hidden="true">
                            <path d="M9.2 6.5c-.8-.5-1.8.1-1.8 1v9c0 .9 1 1.5 1.8 1l8.3-4.5c.8-.4.8-1.6 0-2L9.2 6.5z" fill="currentColor"></path>
                          </svg>
                        </span>
                      </span>
                      <span class="ll-audio-mini-visualizer" aria-hidden="true">
                        <span class="bar" data-bar="1"></span>
                        <span class="bar" data-bar="2"></span>
                        <span class="bar" data-bar="3"></span>
                        <span class="bar" data-bar="4"></span>
                        <span class="bar" data-bar="5"></span>
                        <span class="bar" data-bar="6"></span>
                      </span>
                    </span>
                  </button>
                  <button type="button" class="ll-wordset-game-stage__nav ll-wordset-game-stage__nav--pause" data-ll-wordset-game-pause-toggle aria-label="Pause run">
                    <span data-ll-wordset-game-pause-icon>||</span>
                  </button>
                </div>
              </div>
              <div class="ll-wordset-game-stage__canvas-wrap">
                <canvas class="ll-wordset-game-stage__canvas" data-ll-wordset-game-canvas width="720" height="960"></canvas>
                <div class="ll-wordset-speaking-stack-blast-targets" data-ll-wordset-speaking-stack-blast-targets hidden></div>
                <section class="ll-wordset-lineup-stage" data-ll-wordset-lineup-stage hidden aria-live="polite">
                  <div class="ll-wordset-lineup-stage__topline">
                    <span class="ll-wordset-lineup-stage__progress" data-ll-wordset-lineup-progress>Sequence 0 of 0</span>
                    <span class="ll-wordset-lineup-stage__category" data-ll-wordset-lineup-category></span>
                  </div>
                  <p class="ll-wordset-lineup-stage__instruction" data-ll-wordset-lineup-instruction>Put the cards in the correct order.</p>
                  <div class="ll-wordset-lineup-stage__prompt" data-ll-wordset-lineup-prompt hidden>
                    <figure class="ll-wordset-lineup-stage__prompt-image-frame" data-ll-wordset-lineup-prompt-image-wrap hidden>
                      <img class="ll-wordset-lineup-stage__prompt-image" data-ll-wordset-lineup-prompt-image alt="" />
                    </figure>
                    <div class="ll-wordset-lineup-stage__prompt-text-wrap" data-ll-wordset-lineup-prompt-text-wrap hidden>
                      <span class="screen-reader-text" data-ll-wordset-lineup-prompt-label>Clue</span>
                      <p class="ll-wordset-lineup-stage__prompt-text" data-ll-wordset-lineup-prompt-text dir="auto"></p>
                    </div>
                  </div>
                  <p class="ll-wordset-lineup-stage__status" data-ll-wordset-lineup-status hidden></p>
                  <ol class="ll-wordset-lineup-stage__cards" data-ll-wordset-lineup-cards></ol>
                  <div class="ll-wordset-lineup-stage__actions">
                    <button type="button" class="ll-wordset-lineup-stage__action ll-wordset-lineup-stage__action--ghost" data-ll-wordset-lineup-shuffle>Shuffle</button>
                    <button type="button" class="ll-wordset-lineup-stage__action ll-wordset-lineup-stage__action--ghost ll-wordset-lineup-stage__action--skip" data-ll-wordset-unscramble-skip hidden>Skip</button>
                    <button type="button" class="ll-wordset-lineup-stage__action ll-wordset-lineup-stage__action--primary" data-ll-wordset-lineup-check>Check</button>
                    <button type="button" class="ll-wordset-lineup-stage__action ll-wordset-lineup-stage__action--primary" data-ll-wordset-lineup-next hidden>Next</button>
                  </div>
                </section>
              </div>
              <section class="ll-wordset-speaking-stack-stage" data-ll-wordset-speaking-stack-stage hidden>
                <div class="ll-wordset-speaking-stack-stage__topline">
                  <div class="ll-wordset-speaking-recorder ll-wordset-speaking-stack-stage__recorder" data-ll-wordset-speaking-stack-recorder data-speaking-stack-recorder-state="idle">
                    <span class="ll-wordset-speaking-recorder__dot ll-wordset-speaking-stack-stage__record-dot" aria-hidden="true"></span>
                    <span class="ll-wordset-speaking-recorder__meter ll-wordset-speaking-stack-stage__meter" data-ll-wordset-speaking-stack-meter aria-hidden="true">
                      ${Array.from({ length: 6 }, () => '<span class="ll-wordset-speaking-recorder__bar ll-wordset-speaking-stack-stage__meter-bar"></span>').join('')}
                    </span>
                    <span class="screen-reader-text ll-wordset-speaking-stack-stage__status" data-ll-wordset-speaking-stack-status role="status">Mic ready</span>
                  </div>
                  <span class="ll-wordset-speaking-stack-stage__progress" data-ll-wordset-speaking-stack-progress>0 left</span>
                  <div class="ll-wordset-speaking-stack-stage__blast-slot">
                    <button type="button" class="ll-wordset-speaking-stack-blast" data-ll-wordset-speaking-stack-blast aria-pressed="false" hidden>
                      <span data-ll-wordset-speaking-stack-blast-count aria-hidden="true"></span>
                    </button>
                  </div>
                </div>
                <div class="ll-wordset-speaking-stack-stage__feedback">
                  <span class="ll-wordset-speaking-stack-stage__recorder-message" data-ll-wordset-speaking-stack-recorder-message dir="auto" hidden></span>
                  <div class="ll-wordset-speaking-stack-stage__heard-row" data-ll-wordset-speaking-stack-heard-row aria-live="polite" aria-atomic="true" hidden>
                    <span class="ll-wordset-speaking-stack-stage__heard-label">Heard</span>
                    <span class="ll-wordset-speaking-stack-stage__heard" data-ll-wordset-speaking-stack-heard dir="auto"></span>
                    <span class="ll-wordset-speaking-stack-stage__correction" data-ll-wordset-speaking-stack-correction hidden>
                      <span class="ll-wordset-speaking-stack-stage__heard-label">Expected</span>
                      <span class="ll-wordset-speaking-stack-stage__correct-spelling" data-ll-wordset-speaking-stack-correct-spelling dir="auto"></span>
                    </span>
                  </div>
                </div>
              </section>
              <section class="ll-wordset-speaking-stage" data-ll-wordset-speaking-stage hidden>
                <progress class="ll-wordset-speaking-stage__round" data-ll-wordset-speaking-round value="0" max="1" aria-label="Progress"></progress>
                <div class="ll-wordset-speaking-stage__prompt-shell">
                  <div class="ll-wordset-speaking-stage__prompt-card" data-ll-wordset-speaking-prompt-card>
                    <figure class="ll-wordset-speaking-stage__image-frame" data-ll-wordset-speaking-image-wrap hidden>
                      <img class="ll-wordset-speaking-stage__image" data-ll-wordset-speaking-image alt="" />
                    </figure>
                    <div class="ll-wordset-speaking-stage__text-prompt" data-ll-wordset-speaking-text-wrap hidden>
                      <p class="ll-wordset-speaking-stage__text" data-ll-wordset-speaking-text></p>
                    </div>
                  </div>
                </div>
                <div class="ll-wordset-speaking-stage__feedback">
                <span class="screen-reader-text ll-wordset-speaking-stack-stage__status" data-ll-wordset-speaking-status role="status">Get ready...</span>
                <div class="ll-wordset-speaking-stage__actions" data-ll-wordset-speaking-actions>
                  <button
                    type="button"
                    class="ll-wordset-speaking-recorder ll-wordset-speaking-stage__action--record"
                    data-ll-wordset-speaking-record
                    data-speaking-state="idle"
                    aria-label="Start recording">
                    <span class="ll-wordset-speaking-recorder__dot" aria-hidden="true"></span>
                    <svg class="ll-wordset-speaking-stage__icon-action-svg ll-wordset-speaking-stage__recorder-retry" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10a8 8 0 1 1 2 8M4 5v5h5" fill="none"/></svg>
                    <span class="ll-wordset-speaking-recorder__meter" data-ll-wordset-speaking-meter aria-hidden="true">
                      ${Array.from({ length: 6 }, () => '<span class="ll-wordset-speaking-recorder__bar ll-wordset-speaking-stage__meter-bar"></span>').join('')}
                    </span>
                  </button>
                  <span class="ll-wordset-speaking-stage__recorder-message" data-ll-wordset-speaking-recorder-message dir="auto" hidden></span>
                </div>
                <section class="ll-wordset-speaking-stage__result" data-ll-wordset-speaking-result hidden>
                  <div class="ll-wordset-speaking-stage__comparison">
                    <div class="ll-wordset-speaking-stage__comparison-card">
                      <div class="ll-wordset-speaking-stage__comparison-head">
                        <p class="ll-wordset-speaking-stage__comparison-label">You said</p>
                        <button
                          type="button"
                          class="ll-wordset-speaking-stage__audio-button ll-prompt-audio-button"
                          data-ll-wordset-speaking-play-attempt
                          aria-label="Play your recording"
                          hidden>${speakingPlayIcon}</button>
                      </div>
                      <p class="ll-wordset-speaking-stage__comparison-value" data-ll-wordset-speaking-transcript></p>
                    </div>
                    <div class="ll-wordset-speaking-stage__comparison-card" data-ll-wordset-speaking-target-row hidden>
                      <div class="ll-wordset-speaking-stage__comparison-head">
                        <p class="ll-wordset-speaking-stage__comparison-label">Correct audio</p>
                        <button
                          type="button"
                          class="ll-wordset-speaking-stage__audio-button ll-prompt-audio-button"
                          data-ll-wordset-speaking-play-correct
                          aria-label="Play correct audio"
                          hidden>${speakingPlayIcon}</button>
                      </div>
                      <p class="ll-wordset-speaking-stage__comparison-value" data-ll-wordset-speaking-target></p>
                    </div>
                  </div>
                  <div class="ll-wordset-speaking-stage__scoreline">
                    <span class="ll-wordset-speaking-stage__bucket" data-ll-wordset-speaking-bucket></span>
                    <span class="ll-wordset-speaking-stage__score" data-ll-wordset-speaking-score></span>
                  </div>
                  <div class="ll-wordset-speaking-stage__bar-track" aria-hidden="true">
                    <span class="ll-wordset-speaking-stage__bar-fill" data-ll-wordset-speaking-bar></span>
                  </div>
                  <audio data-ll-wordset-speaking-attempt-audio preload="none"></audio>
                  <audio data-ll-wordset-speaking-correct-audio preload="none"></audio>
                  <div class="ll-wordset-speaking-stage__result-actions" data-ll-wordset-speaking-result-actions>
                    <button type="button" class="ll-wordset-speaking-stage__icon-action ll-wordset-speaking-stage__icon-action--ghost" data-ll-wordset-speaking-retry aria-label="Try again"><svg class="ll-wordset-speaking-stage__icon-action-svg" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10a8 8 0 1 1 2 8M4 5v5h5" fill="none"/></svg></button>
                    <button type="button" class="ll-wordset-speaking-stage__icon-action" data-ll-wordset-speaking-next aria-label="Next"></button>
                  </div>
                </section>
                </div>
              </section>
              <div class="ll-wordset-game-stage__controls" data-ll-wordset-game-controls>
                <button type="button" class="ll-wordset-game-stage__control" data-ll-wordset-game-control="left" aria-label="Move left">
                  <span class="ll-wordset-game-stage__control-icon" aria-hidden="true">
                    <svg class="ll-wordset-game-stage__control-arrow" viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                      <path d="M14.5 5.5L8 12l6.5 6.5"></path>
                      <path d="M8.5 12H19.5"></path>
                    </svg>
                  </span>
                </button>
                <button type="button" class="ll-wordset-game-stage__control ll-wordset-game-stage__control--fire" data-ll-wordset-game-control="fire" aria-label="Fire or press space bar">
                  <span class="ll-wordset-game-stage__control-fire-stack" aria-hidden="true">
                    <svg class="ll-wordset-game-stage__control-burst" viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                      <path d="M12 2.75L13.98 8.02L19.25 6.04L16.98 11.31L22.25 13.29L16.98 15.27L19.25 20.54L13.98 18.56L12 23.25L10.02 18.56L4.75 20.54L7.02 15.27L1.75 13.29L7.02 11.31L4.75 6.04L10.02 8.02L12 2.75Z"></path>
                    </svg>
                    <span class="ll-wordset-game-stage__control-keycap ll-wordset-game-stage__control-keycap--space" data-ll-wordset-game-fire-keycap>
                      <span class="ll-wordset-game-stage__control-keycap-bar"></span>
                    </span>
                  </span>
                </button>
                <button type="button" class="ll-wordset-game-stage__control" data-ll-wordset-game-control="right" aria-label="Move right">
                  <span class="ll-wordset-game-stage__control-icon" aria-hidden="true">
                    <svg class="ll-wordset-game-stage__control-arrow" viewBox="0 0 24 24" focusable="false" aria-hidden="true">
                      <path d="M9.5 5.5L16 12l-6.5 6.5"></path>
                      <path d="M15.5 12H4.5"></path>
                    </svg>
                  </span>
                </button>
              </div>
              <div class="ll-wordset-game-stage__overlay" data-ll-wordset-game-overlay hidden>
                <div class="ll-game-popup">
                  <div class="ll-wordset-game-stage__loading" data-ll-wordset-game-loading hidden role="status" aria-live="polite">
                    ${gameLoadingIndicator}
                    <span data-ll-wordset-game-loading-text>Preparing game...</span>
                  </div>
                  <div class="ll-wordset-game-stage__overlay-card" data-ll-wordset-game-overlay-card>
                    <span class="ll-wordset-game-card__icon ll-wordset-game-stage__badge" data-ll-wordset-game-overlay-icon aria-hidden="true" hidden></span>
                    <h2 class="ll-wordset-game-stage__overlay-title" data-ll-wordset-game-overlay-title></h2>
                    <p class="ll-wordset-game-stage__overlay-summary" data-ll-wordset-game-overlay-summary></p>
                    <div class="ll-wordset-game-stage__overlay-actions">
                      <button type="button" class="ll-wordset-game-stage__overlay-button" data-ll-wordset-game-replay>Replay</button>
                      <button type="button" class="ll-wordset-game-stage__overlay-button ll-wordset-game-stage__overlay-button--ghost" data-ll-wordset-game-return>Back</button>
                    </div>
                  </div>
                </div>
              </div>
            </section>
          </section>
        </div>
      </section>
    </div>
  `;
}

function gameCard(page, slug) {
  return page.locator(`[data-ll-wordset-game-card][data-game-slug="${slug}"]`).first();
}

function gameLaunchButton(page, slug) {
  return gameCard(page, slug).locator('[data-ll-wordset-game-launch]');
}

function gameStatus(page, slug) {
  return gameCard(page, slug).locator('[data-ll-wordset-game-status]');
}

async function holdGameLaunchRequest(page) {
  await page.evaluate(() => {
    const $ = window.jQuery;
    const post = $.post;
    $.post = function (url, data) {
      const request = post.call(this, url, data);
      if (data?.action !== 'll_wordset_games_launch') {
        return request;
      }
      const held = $.Deferred();
      window.__releaseHeldGameLaunch = () => {
        request.done(held.resolve).fail(held.reject);
      };
      return held.promise();
    };
  });
  return async () => {
    await page.evaluate(async () => {
      window.__releaseHeldGameLaunch();
      await new Promise(requestAnimationFrame);
    });
  };
}

async function waitForActivePrompt(page, slug) {
  await page.waitForFunction((expectedSlug) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.slug === expectedSlug && run.targetWordId && run.activeCardCount > 0 && !run.awaitingPrompt);
  }, slug);
}

async function expectGameExit(page, exit) {
  const dialogMessages = [];
  const dismissDialog = async (dialog) => {
    dialogMessages.push(dialog.message());
    await dialog.dismiss();
  };
  page.on('dialog', dismissDialog);
  try {
    await exit();
    expect(dialogMessages).toEqual([]);
    await expect(page.locator('[data-ll-wordset-game-stage]')).toBeHidden();
    await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeHidden();
    await expect(page.locator('[data-ll-wordset-games-catalog]')).toBeVisible();
    await expect.poll(() => page.evaluate(() => window.history.state?.llWordsetGameGuard ?? null)).toBeNull();
    expect(dialogMessages).toEqual([]);
  } finally {
    page.off('dialog', dismissDialog);
  }
}

async function closeRunPopup(page) {
  await expectGameExit(page, () => page.keyboard.press('Escape'));
}

async function openCatalogHistoryEntry(page, path = '/wordsets/test-wordset/games/') {
  // WebKit cannot restore an initial about:blank document from a pushed game history entry.
  const url = 'https://catalog-games.example.test' + path;
  await page.route(url.split('#')[0],route=>route.fulfill({contentType:'text/html',body:'<body></body>'}),{times:1});
  await page.goto(url);
}

async function failSpeakingHostedAction(page, actionName, options = {}) {
  await page.evaluate(({ failedAction, status, statusText, message }) => {
    const originalFetch = window.fetch;

    window.fetch = function (url, requestOptions = {}) {
      const method = String(requestOptions.method || 'GET').toUpperCase();
      const entries = [];
      if (requestOptions.body && typeof requestOptions.body.forEach === 'function') {
        requestOptions.body.forEach((value, key) => {
          entries.push([
            key,
            value instanceof Blob ? `blob:${value.size}:${value.type}` : String(value)
          ]);
        });
      }

      const action = entries.find(([key]) => key === 'action');
      if (method === 'POST' && action && action[1] === failedAction) {
        window.__speakingFetchLog.push({
          url: String(url || ''),
          method,
          entries,
          forcedFailure: failedAction
        });
        return Promise.resolve({
          ok: false,
          status,
          statusText,
          json: () => Promise.resolve({
            success: false,
            data: {
              message
            }
          })
        });
      }

      return originalFetch(url, requestOptions);
    };
  }, {
    failedAction: actionName,
    status: options.status || 503,
    statusText: options.statusText || 'Service Unavailable',
    message: options.message || 'Provider quota exceeded: raw upstream error'
  });
}

function buildSvgImage(width, height, color) {
  return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}">
      <rect width="${width}" height="${height}" rx="18" fill="${color}"/>
    </svg>`
  )}`;
}

function buildSpaceShooterWords() {
  return [
    {
      id: 101,
      title: 'Sun',
      label: 'Sun',
      prompt_label: 'Sun',
      translation: 'Sun',
      image: buildSvgImage(240, 140, '#f59e0b'),
      audio: '',
      audio_files: [{ url: 'https://example.test/audio/101-question.mp3', recording_type: 'question' }],
      practice_recording_types: ['question'],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [102],
      category_id: 11,
      category_ids: [11],
      category_name: 'Set A',
      category_names: ['Set A'],
      similar_word_id: ''
    },
    {
      id: 102,
      title: 'Moon',
      label: 'Moon',
      prompt_label: 'Moon',
      translation: 'Moon',
      image: buildSvgImage(140, 240, '#38bdf8'),
      audio: '',
      audio_files: [{ url: 'https://example.test/audio/102-isolation.mp3', recording_type: 'isolation' }],
      practice_recording_types: ['isolation'],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [101],
      category_id: 11,
      category_ids: [11],
      category_name: 'Set A',
      category_names: ['Set A'],
      similar_word_id: ''
    },
    {
      id: 103,
      title: 'River',
      label: 'River',
      prompt_label: 'River',
      translation: 'River',
      image: buildSvgImage(220, 140, '#10b981'),
      audio: '',
      audio_files: [{ url: 'https://example.test/audio/103-introduction.mp3', recording_type: 'introduction' }],
      practice_recording_types: ['introduction'],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [],
      category_id: 11,
      category_ids: [11],
      category_name: 'Set A',
      category_names: ['Set A'],
      similar_word_id: ''
    },
    {
      id: 104,
      title: 'Lake',
      label: 'Lake',
      prompt_label: 'Lake',
      translation: 'Lake',
      image: buildSvgImage(220, 140, '#10b981'),
      audio: '',
      audio_files: [
        { url: 'https://example.test/audio/104-question.mp3', recording_type: 'question' },
        { url: 'https://example.test/audio/104-isolation.mp3', recording_type: 'isolation' }
      ],
      practice_recording_types: ['question', 'isolation'],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [],
      category_id: 11,
      category_ids: [11],
      category_name: 'Set A',
      category_names: ['Set A'],
      similar_word_id: ''
    },
    {
      id: 105,
      title: 'Sword',
      label: 'Sword',
      prompt_label: 'Sword',
      translation: 'Sword',
      image: buildSvgImage(150, 240, '#ef4444'),
      audio: '',
      audio_files: [
        { url: 'https://example.test/audio/105-isolation.mp3', recording_type: 'isolation' },
        { url: 'https://example.test/audio/105-introduction.mp3', recording_type: 'introduction' }
      ],
      practice_recording_types: ['isolation', 'introduction'],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [],
      category_id: 22,
      category_ids: [22],
      category_name: 'Set B',
      category_names: ['Set B'],
      similar_word_id: 106
    },
    {
      id: 106,
      title: 'Shield',
      label: 'Shield',
      prompt_label: 'Shield',
      translation: 'Shield',
      image: buildSvgImage(240, 150, '#8b5cf6'),
      audio: '',
      audio_files: [
        { url: 'https://example.test/audio/106-question.mp3', recording_type: 'question' },
        { url: 'https://example.test/audio/106-introduction.mp3', recording_type: 'introduction' }
      ],
      practice_recording_types: ['question', 'introduction'],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [],
      category_id: 22,
      category_ids: [22],
      category_name: 'Set B',
      category_names: ['Set B'],
      similar_word_id: 105
    },
    {
      id: 107,
      title: 'Tree',
      label: 'Tree',
      prompt_label: 'Tree',
      translation: 'Tree',
      image: buildSvgImage(180, 180, '#0ea5e9'),
      audio: '',
      audio_files: [
        { url: 'https://example.test/audio/107-question.mp3', recording_type: 'question' },
        { url: 'https://example.test/audio/107-isolation.mp3', recording_type: 'isolation' },
        { url: 'https://example.test/audio/107-introduction.mp3', recording_type: 'introduction' }
      ],
      practice_recording_types: ['question', 'isolation', 'introduction'],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [],
      category_id: 22,
      category_ids: [22],
      category_name: 'Set B',
      category_names: ['Set B'],
      similar_word_id: ''
    }
  ];
}

function buildLargeSpaceShooterWords(count) {
  const baseWords = buildSpaceShooterWords();
  if (count <= baseWords.length) {
    return baseWords.slice(0, count);
  }

  const words = baseWords.slice();
  const palette = ['#ef4444', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899'];
  for (let index = baseWords.length; index < count; index += 1) {
    const wordId = 200 + index;
    const color = palette[index % palette.length];
    const categoryId = (index % 2 === 0) ? 11 : 22;
    const variant = index % 3;
    const recordingType = variant === 0 ? 'question' : (variant === 1 ? 'isolation' : 'introduction');
    words.push({
      id: wordId,
      title: `Word ${index + 1}`,
      label: `Word ${index + 1}`,
      prompt_label: `Word ${index + 1}`,
      translation: `Word ${index + 1}`,
      image: buildSvgImage(180 + ((index % 4) * 10), 180, color),
      audio: '',
      audio_files: [{ url: `https://example.test/audio/${wordId}-${recordingType}.mp3`, recording_type: recordingType }],
      practice_recording_types: [recordingType],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [],
      category_id: categoryId,
      category_ids: [categoryId],
      category_name: categoryId === 11 ? 'Set A' : 'Set B',
      category_names: [categoryId === 11 ? 'Set A' : 'Set B'],
      similar_word_id: ''
    });
  }

  return words;
}

function buildSpeakingStackWords(count = 6) {
  return buildLargeSpaceShooterWords(Math.max(5, count)).map((word) => ({
    ...word,
    speaking_target_text: String(word.title || word.label || ''),
    speaking_best_correct_audio_url: `https://example.test/audio/speaking-${word.id}.mp3`
  }));
}

function buildLineupSequences() {
  const words = buildLargeSpaceShooterWords(4).map((word, index) => ({
    ...word,
    id: 301 + index,
    title: ['Seed', 'Sprout', 'Stem', 'Flower'][index],
    label: ['Seed', 'Sprout', 'Stem', 'Flower'][index],
    prompt_label: ['Seed', 'Sprout', 'Stem', 'Flower'][index]
  }));

  return [{
    category_id: 88,
    category_name: 'Plant Cycle',
    category_slug: 'plant-cycle',
    direction: 'ltr',
    word_count: words.length,
    words
  }];
}

function buildUnscrambleWords(count = 5, answers = ['merhaba', 'kalem', 'gunes', 'deniz', 'kitap']) {
  return answers.slice(0, Math.max(1, count)).map((answer, index) => {
    const units = answer.split('').map((letter, unitIndex) => ({
      id: ((index + 1) * 100) + unitIndex,
      text: letter,
      movable: letter !== ' '
    }));

    return {
      id: 401 + index,
      title: answer,
      label: answer,
      prompt_label: answer,
      translation: `Clue ${index + 1}`,
      image: '',
      audio: `https://example.test/audio/unscramble-${index + 1}.mp3`,
      audio_files: [{ url: `https://example.test/audio/unscramble-${index + 1}.mp3`, recording_type: 'isolation' }],
      practice_recording_types: ['isolation'],
      preferred_speaker_user_id: 0,
      option_blocked_ids: [],
      category_id: 33,
      category_ids: [33],
      category_name: 'Unscramble Set',
      category_names: ['Unscramble Set'],
      similar_word_id: '',
      speaking_best_correct_audio_url: `https://example.test/audio/unscramble-correct-${index + 1}.mp3`,
      unscramble_answer_text: answer,
      unscramble_prompt_type: 'text',
      unscramble_prompt_text: `Clue ${index + 1}`,
      unscramble_prompt_image: '',
      unscramble_direction: 'ltr',
      unscramble_unit_count: units.length,
      unscramble_movable_unit_count: units.filter((unit) => unit.movable).length,
      unscramble_units: units
    };
  });
}

function buildWideBubblePopWords(count = 6) {
  const palette = ['#f59e0b', '#38bdf8', '#10b981', '#ef4444', '#8b5cf6', '#0ea5e9'];
  return buildLargeSpaceShooterWords(Math.max(5, count)).map((word, index) => ({
    ...word,
    image: buildSvgImage(280, 60, palette[index % palette.length])
  }));
}

function buildGamesConfig(isLoggedIn, overrides = null) {
  const config = {
    ajaxUrl: '/fake-admin-ajax.php',
    nonce: isLoggedIn ? 'nonce-77' : '',
    publicGamesNonce: isLoggedIn ? '' : 'public-games-77',
    isLoggedIn: !!isLoggedIn,
    progressStorageScope: isLoggedIn ? 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa' : '',
    sortLocale: 'en_US',
    view: 'games',
    wordsetId: 77,
    wordsetSlug: 'test-wordset',
    wordsetName: 'Test Wordset',
    links: {
      base: '/wordsets/test-wordset/',
      progress: '/wordsets/test-wordset/progress/',
      games: '/wordsets/test-wordset/games/',
      hidden: '/wordsets/test-wordset/hidden-categories/',
      settings: '/wordsets/test-wordset/settings/'
    },
    progressReset: {
      enabled: false,
      actionUrl: '',
      nonce: '',
      wordsetId: 77
    },
    progressIncludeHidden: false,
    categories: [
      {
        id: 11,
        slug: 'set-a',
        name: 'Set A',
        translation: 'Set A',
        count: 12,
        url: '#',
        mode: 'image',
        prompt_type: 'audio',
        option_type: 'image',
        learning_supported: true,
        gender_supported: false,
        aspect_bucket: 'ratio:1_1',
        hidden: false,
        preview: [],
        has_images: true
      },
      {
        id: 22,
        slug: 'set-b',
        name: 'Set B',
        translation: 'Set B',
        count: 12,
        url: '#',
        mode: 'image',
        prompt_type: 'audio',
        option_type: 'image',
        learning_supported: true,
        gender_supported: false,
        aspect_bucket: 'ratio:1_1',
        hidden: false,
        preview: [],
        has_images: true
      }
    ],
    visibleCategoryIds: [11, 22],
    hiddenCategoryIds: [],
    state: {
      wordset_id: 77,
      category_ids: [11, 22],
      starred_word_ids: [],
      star_mode: 'normal',
      fast_transitions: false
    },
    goals: {
      enabled_modes: ['practice'],
      ignored_category_ids: [],
      preferred_wordset_ids: [77],
      placement_known_category_ids: [],
      daily_new_word_target: 0,
      priority_focus: ''
    },
    nextActivity: null,
    recommendationQueue: [],
    analytics: {
      scope: {},
      summary: {},
      daily_activity: { days: [], max_events: 0, window_days: 14 },
      categories: [],
      words: []
    },
    modeUi: {},
    gender: {
      enabled: false,
      options: [],
      min_count: 2
    },
    games: {
      bootstrapAction: 'll_wordset_games_bootstrap',
      launchAction: 'll_wordset_games_launch',
      transcribeAttemptAction: 'll_wordset_games_transcribe_speaking_attempt',
      scoreAttemptAction: 'll_wordset_games_score_speaking_attempt',
      matchAttemptAction: 'll_wordset_games_match_speaking_attempt',
      catalogRequestTimeoutMs: 30000,
      launchRequestTimeoutMs: 30000,
      roundOptions: [20, 50, 100, 'all'],
      defaultRoundOption: 50,
      minimumWordCount: 5,
      catalog: {
        'space-shooter': {
          slug: 'space-shooter',
          title: 'Space Shooter',
          description: 'Hear the word. Blast the matching picture.'
        },
        'bubble-pop': {
          slug: 'bubble-pop',
          title: 'Bubble Pop',
          description: 'Hear the word. Pop the matching bubble.'
        }
      },
      spaceShooter: {
        slug: 'space-shooter',
        lives: 3,
        cardCount: 4,
        maxLoadedWords: 6,
        fireIntervalMs: 165,
        correctCoinReward: 1,
        wrongHitLifePenalty: 1,
        timeoutCoinPenalty: 1,
        timeoutLifePenalty: 1,
        audioSafeLineRatio: 0.6,
        cardEntryRevealMs: 560,
        promptAutoReplayGapMs: 420,
        promptAudioVolume: 1,
        correctHitVolume: 0.28,
        wrongHitVolume: 0.2,
        correctHitAudioSources: ['https://example.test/media/space-shooter-correct-hit.mp3'],
        wrongHitAudioSources: ['https://example.test/media/space-shooter-wrong-hit.mp3']
      },
      bubblePop: {
        slug: 'bubble-pop',
        lives: 3,
        cardCount: 4,
        maxLoadedWords: 6,
        correctCoinReward: 1,
        wrongHitLifePenalty: 1,
        timeoutCoinPenalty: 1,
        timeoutLifePenalty: 1,
        audioSafeLineRatio: 0.58,
        cardEntryRevealMs: 520,
        promptAutoReplayGapMs: 420,
        promptAudioVolume: 1,
        correctHitVolume: 0.28,
        wrongHitVolume: 0.2,
        correctHitAudioSources: ['https://example.test/media/bubble-pop.mp3'],
        wrongHitAudioSources: ['https://example.test/media/wrong-answer.mp3']
      },
      speakingPractice: {
        slug: 'speaking-practice',
        provider: 'hosted_api',
        targetField: 'title',
        maxLoadedWords: 5,
        autoStartDelayMs: 60000,
        maxRecordingMs: 1600,
        silenceWindowMs: 420,
        minSpeechMs: 120
      }
    },
    summaryCounts: {
      mastered: 0,
      studied: 6,
      new: 0,
      starred: 0,
      hard: 0
    },
    summaryCountsDeferred: false,
    learningMinChunkSize: 8,
    hardWordDifficultyThreshold: 4,
    i18n: {
      nextNone: 'Loading next recommendation...',
      nextLoading: 'Loading next recommendation...',
      nextReady: 'Recommended: %1$s in %2$s (%3$d words).',
      nextReadyNoCount: 'Recommended: %1$s in %2$s.',
      categoriesLabel: 'Categories',
      starredWordsLabel: 'Starred words',
      repeatLabel: 'Repeat',
      continueLabel: 'Continue',
      resultsDifferentChunk: 'Categories',
      resultsDifferentChunkCount: 'Categories (%2$d)',
      resultsRecommendedActivity: 'Recommended',
      resultsRecommendedLoading: 'Loading recommendation...',
      resultsRecommendedActivityCount: 'Recommended (%2$d)',
      selectionLabel: 'Select categories to study together',
      selectionCount: '%d selected',
      selectionCountWords: '%1$d selected · %2$d words',
      selectionWordsOnly: '%d words',
      selectionStarredOnly: 'Starred only',
      selectionHardOnly: 'Hard words only',
      selectAll: 'Select all',
      deselectAll: 'Deselect all',
      priorityFocusNew: 'New words',
      priorityFocusStudied: 'In progress words',
      priorityFocusLearned: 'Learned words',
      priorityFocusStarred: 'Starred words',
      priorityFocusHard: 'Hard words',
      clearSelection: 'Clear',
      saveError: 'Unable to save right now.',
      noCategoriesSelected: 'Select at least one category.',
      noWordsInSelection: 'No quiz words are available for this selection.',
      noStarredWordsInSelection: 'No starred words are available for this selection.',
      noHardWordsInSelection: 'No hard words are available for this selection.',
      noStarredHardWordsInSelection: 'No starred hard words are available for this selection.',
      hiddenEmpty: 'No hidden categories in this word set.',
      hiddenCountLabel: 'Hidden categories: %d',
      queueEmpty: 'No upcoming activities yet.',
      queueRemove: 'Remove activity',
      queueWordCount: '%d words',
      analyticsLabel: 'Progress',
      analyticsLoading: 'Loading progress...',
      analyticsUnavailable: 'Progress is unavailable right now.',
      analyticsScopeSelected: 'Selected categories (%d)',
      analyticsScopeAll: 'All categories (%d)',
      analyticsMastered: 'Learned',
      analyticsStudied: 'In progress',
      analyticsNew: 'New',
      analyticsStarred: 'Starred',
      analyticsHard: 'Hard',
      analyticsDaily: 'Last 14 days',
      analyticsDailyEmpty: 'No activity yet.',
      analyticsTabCategories: 'Categories',
      analyticsTabWords: 'Words',
      analyticsNoRows: 'No data yet.',
      analyticsWordFilterAll: 'All',
      analyticsWordFilterHard: 'Hardest',
      analyticsWordFilterNew: 'New',
      analyticsUnseen: 'New',
      analyticsWordStatusMastered: 'Learned',
      analyticsWordStatusStudied: 'In progress',
      analyticsWordStatusNew: 'New',
      analyticsStarWord: 'Star word',
      analyticsUnstarWord: 'Unstar word',
      analyticsFilterAny: 'Any',
      analyticsFilterStar: 'Starred',
      analyticsFilterStatus: 'Status',
      analyticsFilterLast: 'Last',
      analyticsFilterDifficulty: 'Difficulty Score',
      analyticsFilterSeen: 'Seen',
      analyticsFilterWrong: 'Wrong',
      analyticsFilterStarredOnly: 'Starred only',
      analyticsFilterUnstarredOnly: 'Unstarred only',
      analyticsFilterDifficultyHard: 'Hard words',
      analyticsClearFilters: 'Clear filters',
      analyticsFilterLast24h: 'Last 24h',
      analyticsFilterLast7d: 'Last 7d',
      analyticsFilterLast30d: 'Last 30d',
      analyticsFilterLastOlder: 'Older',
      analyticsFilterLastNever: 'Never',
      analyticsSortAsc: 'Sort ascending',
      analyticsSortDesc: 'Sort descending',
      analyticsSelectAllShown: 'Select all',
      analyticsDeselectAllShown: 'Deselect all',
      analyticsSelectAllWithContext: 'Select all: %1$s',
      analyticsDeselectAllWithContext: 'Deselect all: %1$s',
      analyticsSelectAllContextFiltered: 'Filtered words',
      analyticsSelectionCount: '%d selected words',
      analyticsLast: 'Last',
      analyticsNever: 'Never',
      analyticsDayEvents: '%1$d events, %2$d words',
      modePractice: 'Practice',
      modeLearning: 'Learn',
      modeListening: 'Listen',
      modeGender: 'Gender',
      modeSelfCheck: 'Self Check',
      progressResetCategoryConfirm: '',
      progressResetCategoryAria: '',
      gamesLoading: 'Checking game availability...',
      gamesPreparingRun: 'Preparing game...',
      gamesLoginRequired: 'Sign in to play with your in-progress words.',
      gamesLoadError: 'Unable to load games right now.',
      gamesRetry: 'Try again',
      gamesReadyCount: '%d words ready',
      gamesReadySequences: '%d sequences ready',
      gamesNeedWords: 'Need %d more words to unlock this game.',
      gamesNeedLearnedWords: 'Need %d more learned words to unlock this game.',
      gamesNeedCompatibleWords: 'This word set does not have a playable mix of picture cards yet.',
      gamesLineupNeedItems: 'Each Line-Up sequence needs at least %d cards.',
      gamesPlay: 'Play',
      gamesLocked: 'Locked',
      gamesEligibleWords: 'Eligible words',
      gamesSpeakingHiddenConnection: 'Speaking games are hidden because the speaking service for this word set is not responding on this device.',
      gamesSpeakingHiddenGeneric: 'Speaking games are hidden because this word set speaking setup is not available right now.',
      gamesSpeakingOpenSettings: 'Open speaking settings',
      gamesBack: 'Games',
      gamesReplayAudio: 'Replay prompt',
      gamesPauseRun: 'Pause run',
      gamesResumeRun: 'Resume',
      gamesPaused: 'Paused',
      gamesInactivePauseSummary: 'Paused after %d rounds without input.',
      gamesCoins: 'Coins',
      gamesLives: 'Lives',
      gamesControlLeft: 'Move left',
      gamesControlRight: 'Move right',
      gamesControlFire: 'Fire',
      gamesLengthLabel: 'Words per game',
      gamesLengthAll: 'All',
      gamesLengthAllAria: 'All available words',
      gamesGameOver: 'Run Complete',
      gamesSummary: 'Coins: %1$d · Prompts: %2$d',
      gamesWinTitle: 'You win',
      gamesWinSummary: 'Completed: %1$d of %2$d · Coins: %3$d',
      gamesLearnNewWords: 'Learn new words',
      gamesFirstTry: 'Correct on the first try',
      gamesToPractice: 'To practice',
      gamesReplayRun: 'Replay',
      gamesNewGame: 'New game',
      gamesBackToCatalog: 'Back to games',
      gamesBoardLabelDefault: 'Wordset game board',
      gamesBoardLabelSpaceShooter: 'Space Shooter game board',
      gamesBoardLabelBubblePop: 'Bubble Pop game board',
      gamesBoardLabelLineup: 'Line-Up sequence board',
      gamesBoardLabelUnscramble: 'Unscramble game board',
      gamesBoardLabelSpeakingPractice: 'Speaking practice panel',
      gamesBoardLabelSpeakingStack: 'Word Stack game board',
      gamesLineupInstruction: 'Put the cards in the correct order.',
      gamesLineupProgress: 'Sequence %1$d of %2$d',
      gamesLineupMoveEarlier: 'Move earlier',
      gamesLineupMoveLater: 'Move later',
      gamesLineupShuffle: 'Shuffle',
      gamesLineupCheck: 'Check',
      gamesLineupNext: 'Next',
      gamesLineupFinish: 'Finish',
      gamesLineupCorrect: 'Correct order.',
      gamesLineupTryAgain: 'Not quite yet. %1$d of %2$d are in the right place.',
      gamesLineupDoneTitle: 'Line-Up complete',
      gamesLineupSummary: 'Perfect: %1$d of %2$d \\u00b7 Retries: %3$d',
      gamesUnscrambleInstruction: 'Put the tiles back in the right order.',
      gamesUnscrambleProgress: 'Word %1$d of %2$d',
      gamesUnscramblePromptLabel: 'Clue',
      gamesUnscrambleStatus: '%1$d of %2$d letters are in the right place.',
      gamesUnscrambleCorrect: 'Solved.',
      gamesUnscrambleSkip: 'Skip',
      gamesUnscrambleStaticTile: 'Fixed tile',
      gamesUnscrambleDoneTitle: 'Unscramble complete',
      gamesUnscrambleSummary: 'Solved: %1$d of %2$d \\u00b7 Moves: %3$d',
      gamesSpeakingCheckingApi: 'Checking speaking game connection...',
      gamesSpeakingApiUnavailable: 'Speaking practice is unavailable on this device right now.',
      gamesSpeakingRound: 'Word %1$d of %2$d',
      gamesSpeakingPromptImage: 'Say the word for this picture.',
      gamesSpeakingPromptText: 'Say the word for this prompt.',
      gamesSpeakingReady: 'Get ready...',
      gamesSpeakingListening: 'Listening...',
      gamesSpeakingProcessing: 'Transcribing...',
      gamesSpeakingMatching: 'Matching your audio...',
      gamesSpeakingStartButton: 'Start',
      gamesSpeakingResultRight: 'Correct',
      gamesSpeakingResultClose: 'Close',
      gamesSpeakingResultWrong: 'Try again',
      gamesSpeakingTranscriptLabel: 'You said',
      gamesSpeakingTargetLabel: 'Target',
      gamesSpeakingTitleLabel: 'Word',
      gamesSpeakingIpaLabel: 'IPA',
      gamesSpeakingScoreLabel: 'Similarity',
      gamesSpeakingRetry: 'Retry',
      gamesSpeakingNext: 'Next',
      gamesSpeakingMicError: 'Microphone access failed.',
      gamesSpeakingSttError: 'Transcription failed. Try again.',
      gamesSpeakingTooQuiet: 'That was too quiet. Try again.',
      gamesSpeakingNotSupported: 'This browser cannot record audio for speaking practice.',
      gamesSpeakingDoneTitle: 'Speaking round complete',
      gamesSpeakingDoneSummary: 'Right: %1$d \\u00b7 Close: %2$d \\u00b7 Wrong: %3$d',
      gamesSpeakingStackProgress: '%1$d left',
      gamesSpeakingStackReady: 'Mic ready',
      gamesSpeakingStackListening: 'Listening for the next word...',
      gamesSpeakingStackProcessing: 'Checking your word...',
      gamesSpeakingStackMatching: 'Matching your audio...',
      gamesSpeakingStackTooQuiet: 'No clear word detected.',
      gamesSpeakingStackNoMatch: 'No match yet.',
      gamesSpeakingStackMicError: 'Microphone access failed.',
      gamesSpeakingStackHeardLabel: 'Heard',
      gamesSpeakingStackBlastCharges: 'Blast (%1$d)',
      gamesSpeakingStackBlastAim: 'Choose a box',
      gamesSpeakingStackBlastTarget: 'Blast box %1$d',
      gamesSpeakingStackBlastUsed: 'Box cleared',
      gamesSpeakingStackWinTitle: 'You cleared the stack',
      gamesSpeakingStackLoseStackedTitle: 'The stack reached the top',
      gamesSpeakingStackLoseSilenceTitle: 'Time ran out',
      gamesSpeakingStackSummary: 'Cleared: %1$d of %2$d'
    }
  };

  if (!overrides || typeof overrides !== 'object') {
    return config;
  }

  const nextConfig = Object.assign({}, config, overrides);
  if (overrides.games && typeof overrides.games === 'object') {
    nextConfig.games = Object.assign({}, config.games, overrides.games);
    if (overrides.games.catalog && typeof overrides.games.catalog === 'object') {
      nextConfig.games.catalog = Object.assign({}, config.games.catalog, overrides.games.catalog);
    }
  }
  if (overrides.i18n && typeof overrides.i18n === 'object') {
    nextConfig.i18n = Object.assign({}, config.i18n, overrides.i18n);
  }

  return nextConfig;
}

async function mountGamesPage(page, {
  isLoggedIn,
  words = buildSpaceShooterWords(),
  lineupSequences = buildLineupSequences(),
  unscrambleWords = buildUnscrambleWords(),
  audioLoadDelayMs = 60,
  promptAudioDurationSeconds = 4.2,
  promptAutoReplayGapMs = null,
  spaceShooterOverrides = null,
  bubblePopOverrides = null,
  configOverrides = null,
  speakingProbeFallbackHangs = false,
  bootstrapRequestHangs = false,
  launchRequestHangs = false,
  beforeLevelGameRuntime,
  directPictureGame = false,
  documentLanguage,
  wordsetBack,
  offlineShell = false
} = {}) {
  await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1">' + buildGamesMarkup(), { waitUntil: 'domcontentloaded' });
  if (documentLanguage) await page.evaluate(lang => { document.documentElement.lang = lang; }, documentLanguage);
  if (wordsetBack) {
    await page.locator('[data-ll-wordset-games-back]').evaluate((link, back) => {
      link.href = back.href;
      link.setAttribute('aria-label', back.label);
      link.querySelector('[data-ll-wordset-games-back-label]').textContent = back.title;
    }, wordsetBack);
  }
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(
    ({ config, gameWords, lineupSequences, unscrambleWords, audioLoadDelay, promptAudioDuration, replayGapMs, shooterOverrides, bubbleOverrides, probeFallbackHangs, bootstrapHangs, launchHangs }) => {
      window.llWordsetPageData = config;
      if (
        window.llWordsetPageData
        && window.llWordsetPageData.games
        && window.llWordsetPageData.games.spaceShooter
        && replayGapMs !== null
        && Number.isFinite(Number(replayGapMs))
      ) {
        window.llWordsetPageData.games.spaceShooter.promptAutoReplayGapMs = Number(replayGapMs);
      }
      if (
        window.llWordsetPageData
        && window.llWordsetPageData.games
        && window.llWordsetPageData.games.spaceShooter
        && shooterOverrides
        && typeof shooterOverrides === 'object'
      ) {
        Object.assign(window.llWordsetPageData.games.spaceShooter, shooterOverrides);
      }
      if (
        window.llWordsetPageData
        && window.llWordsetPageData.games
        && window.llWordsetPageData.games.bubblePop
        && bubbleOverrides
        && typeof bubbleOverrides === 'object'
      ) {
        Object.assign(window.llWordsetPageData.games.bubblePop, bubbleOverrides);
      }
      window.__gameBootstrapWords = gameWords;
      window.__lineupSequences = lineupSequences;
      window.__unscrambleWords = unscrambleWords;
      window.__queuedProgressEvents = [];
      window.__flushCount = 0;
      window.__progressContextSetCalls = 0;
      window.__progressAuthContextCalls = [];
      window.__scrollCalls = [];
      window.__dialogScrollCalls = [];
      window.__gameAjaxCalls = [];
      window.__audioLoadDelay = Number(audioLoadDelay || 0);
      window.__promptAudioDurationSeconds = Number(promptAudioDuration || 4.2);
      window.__audioEventLog = [];
      window.__speakingProbeFallbackHangs = !!probeFallbackHangs;
      window.__speakingProbeGetHadSignal = false;
      window.__gameBootstrapRequestHangs = !!bootstrapHangs;
      window.__gameLaunchRequestHangs = !!launchHangs;

      window.scrollTo = function (leftOrOptions, top) {
        if (typeof leftOrOptions === 'object' && leftOrOptions !== null) {
          window.__scrollCalls.push({
            top: Number(leftOrOptions.top || 0),
            left: Number(leftOrOptions.left || 0),
            behavior: String(leftOrOptions.behavior || '')
          });
          return;
        }

        window.__scrollCalls.push({
          left: Number(leftOrOptions || 0),
          top: Number(top || 0),
          behavior: ''
        });
      };

      const originalElementScrollTo = Element.prototype.scrollTo;
      Element.prototype.scrollTo = function (leftOrOptions, top) {
        if (this && this.matches && this.matches('[data-ll-wordset-game-run-dialog]')) {
          if (typeof leftOrOptions === 'object' && leftOrOptions !== null) {
            window.__dialogScrollCalls.push({
              top: Number(leftOrOptions.top || 0),
              left: Number(leftOrOptions.left || 0),
              behavior: String(leftOrOptions.behavior || '')
            });
          } else {
            window.__dialogScrollCalls.push({
              left: Number(leftOrOptions || 0),
              top: Number(top || 0),
              behavior: ''
            });
          }
        }

        if (typeof originalElementScrollTo === 'function') {
          return originalElementScrollTo.apply(this, arguments);
        }

        if (typeof leftOrOptions === 'object' && leftOrOptions !== null) {
          this.scrollLeft = Number(leftOrOptions.left || 0);
          this.scrollTop = Number(leftOrOptions.top || 0);
          return undefined;
        }

        this.scrollLeft = Number(leftOrOptions || 0);
        this.scrollTop = Number(top || 0);
        return undefined;
      };

      window.FlashcardAudio = {
        selectBestAudio(word, preferredTypes) {
          const files = Array.isArray(word && word.audio_files) ? word.audio_files : [];
          const preferred = Array.isArray(preferredTypes) && preferredTypes.length ? preferredTypes : ['question', 'isolation', 'introduction'];
          for (const rawType of preferred) {
            const type = String(rawType || '').trim().toLowerCase();
            const match = files.find((file) => file && String(file.recording_type || '').trim().toLowerCase() === type && file.url);
            if (match) {
              return match.url;
            }
          }
          return String(word && word.audio || '');
        }
      };

      window.Audio = class FakeAudio extends EventTarget {
        constructor() {
          super();
          this._src = '';
          this.currentTime = 0;
          this.preload = 'auto';
          this.readyState = 0;
          this.duration = Number.NaN;
          this.paused = true;
          this._loadTimer = 0;
          this._playTimer = 0;
        }

        get src() {
          return this._src;
        }

        set src(value) {
          this._clearPlayTimer();
          this._src = String(value || '');
          this.readyState = 0;
          this._queueReady();
        }

        removeAttribute(key) {
          if (key === 'src') this.src = '';
        }

        load() {
          this._queueReady();
        }

        play() {
          this._queueReady();
          return new Promise((resolve) => {
            window.setTimeout(() => {
              if (!this._src) {
                resolve();
                return;
              }
              this.paused = false;
              this._logEvent('play');
              this.dispatchEvent(new Event('play'));
              this.dispatchEvent(new Event('playing'));
              this._queueEnded();
              resolve();
            }, 0);
          });
        }

        pause() {
          this._clearPlayTimer();
          this.paused = true;
          this.dispatchEvent(new Event('pause'));
        }

        _clearPlayTimer() {
          if (this._playTimer) {
            window.clearTimeout(this._playTimer);
            this._playTimer = 0;
          }
        }

        _describeSource() {
          const src = String(this._src || '');
          if (src.startsWith('data:audio/wav')) return '';
          if (src.includes('bubble-pop.mp3')) {
            return 'bubble-pop-feedback';
          }
          if (src.includes('space-shooter-correct-hit')) {
            return 'correct-feedback';
          }
          if (src.includes('wrong-answer.mp3')) {
            return 'wrong-answer';
          }
          if (src.includes('space-shooter-wrong-hit')) {
            return 'wrong-feedback';
          }
          return src ? `prompt:${src.split('/').pop()}` : '';
        }

        _logEvent(eventType) {
          const label = this._describeSource();
          if (!label) {
            return;
          }
          window.__audioEventLog.push(eventType === 'ended' ? `${label}-ended` : label);
        }

        _queueReady() {
          if (!this._src) {
            return;
          }
          if (this._loadTimer) {
            window.clearTimeout(this._loadTimer);
          }
          const expectedSrc = this._src;
          this._loadTimer = window.setTimeout(async () => {
            if (window.__audioReadyBarrier) await window.__audioReadyBarrier;
            if (this._src !== expectedSrc) {
              return;
            }
            this.readyState = 4;
            this.duration = (expectedSrc.includes('space-shooter-') || expectedSrc.includes('bubble-pop.mp3') || expectedSrc.includes('wrong-answer.mp3'))
              ? 0.12
              : Number(window.__promptAudioDurationSeconds || 4.2);
            this.dispatchEvent(new Event('loadeddata'));
            this.dispatchEvent(new Event('canplay'));
            this.dispatchEvent(new Event('canplaythrough'));
          }, Math.max(0, Number(window.__audioLoadDelay || 0)));
        }

        _queueEnded() {
          this._clearPlayTimer();
          const expectedSrc = this._src;
          const completionDelayMs = Number(window.__audioCompletionDelayByFile?.[expectedSrc.split('/').pop()]) || 0;
          const durationMs = Math.max(20, Math.round((Number(this.duration) || 0.12) * 1000));
          this._playTimer = window.setTimeout(() => {
            if (this._src !== expectedSrc) {
              return;
            }
            this.paused = true;
            this._logEvent('ended');
            this.dispatchEvent(new Event('ended'));
          }, durationMs + completionDelayMs);
        }
      };

      window.__speakingFetchLog = [];
      window.__mediaRecorderLog = [];
      window.URL.createObjectURL = function (blob) {
        const size = blob && typeof blob.size === 'number' ? blob.size : 0;
        const type = blob && blob.type ? String(blob.type) : 'application/octet-stream';
        const url = `blob:fake-speaking-${window.__mediaRecorderLog.length}-${size}-${type}`;
        window.__mediaRecorderLog.push(`create-object-url:${url}`);
        return url;
      };
      window.URL.revokeObjectURL = function (url) {
        window.__mediaRecorderLog.push(`revoke-object-url:${String(url || '')}`);
      };

      Object.defineProperty(window.navigator, 'mediaDevices', {
        configurable: true,
        value: {
          getUserMedia(constraints) {
            (window.__speakingMicRequests ||= []).push(constraints);
            window.__mediaRecorderLog.push(`get-user-media:${constraints && constraints.audio ? 'audio' : 'none'}`);
            return Promise.resolve({
              getTracks() {
                return [{
                  stop() {
                    window.__mediaRecorderLog.push('track-stop');
                  }
                }];
              }
            });
          }
        }
      });

      window.MediaRecorder = class FakeMediaRecorder extends EventTarget {
        constructor(_stream, options = {}) {
          super();
          this.mimeType = String(options.mimeType || 'audio/webm');
          this.state = 'inactive';
        }

        static isTypeSupported(type) {
          return String(type || '').startsWith('audio/');
        }

        start() {
          this.state = 'recording';
          window.__mediaRecorderLog.push('recorder-start');
        }

        stop() {
          if (this.state === 'inactive') {
            return;
          }
          this.state = 'inactive';
          window.__mediaRecorderLog.push('recorder-stop');
          const event = new Event('dataavailable');
          Object.defineProperty(event, 'data', {
            configurable: true,
            value: new Blob(['fake learner speech'], { type: this.mimeType || 'audio/webm' })
          });
          this.dispatchEvent(event);
          this.dispatchEvent(new Event('stop'));
        }
      };

      window.AudioContext = class FakeAudioContext {
        constructor() {
          this.state = 'running';
          this._meterReads = 0;
        }

        createAnalyser() {
          const owner = this;
          return {
            fftSize: 2048,
            getByteTimeDomainData(buffer) {
              owner._meterReads += 1;
              const level = owner._meterReads <= 3 ? 26 : 0;
              for (let index = 0; index < buffer.length; index += 1) {
                buffer[index] = 128 + level;
              }
            }
          };
        }

        createMediaStreamSource() {
          return {
            connect() {},
            disconnect() {}
          };
        }

        resume() {
          this.state = 'running';
          return Promise.resolve();
        }

        close() {
          this.state = 'closed';
          return Promise.resolve();
        }
      };
      window.webkitAudioContext = window.AudioContext;

      window.fetch = function (url, options = {}) {
        const method = String(options.method || 'GET').toUpperCase();
        const requestUrl = String(url || '');
        const entries = [];
        if (options.body && typeof options.body.forEach === 'function') {
          options.body.forEach((value, key) => {
            entries.push([
              key,
              value instanceof Blob ? `blob:${value.size}:${value.type}` : String(value)
            ]);
          });
        }
        window.__speakingFetchLog.push({
          url: requestUrl,
          method,
          entries
        });

        if (window.__speakingProbeFallbackHangs && /\/health\/?$/i.test(requestUrl) && method === 'HEAD') {
          return Promise.resolve({
            ok: false,
            statusText: 'Method Not Allowed',
            json: () => Promise.resolve({ ok: false })
          });
        }

        if (window.__speakingProbeFallbackHangs && /\/health\/?$/i.test(requestUrl) && method === 'GET') {
          const signal = options && options.signal;
          window.__speakingProbeGetHadSignal = !!signal;
          return new Promise((_resolve, reject) => {
            const rejectAbort = () => reject(new DOMException('Aborted', 'AbortError'));
            if (signal && signal.aborted) {
              rejectAbort();
              return;
            }
            if (signal && typeof signal.addEventListener === 'function') {
              signal.addEventListener('abort', rejectAbort, { once: true });
            }
          });
        }

        if (method === 'HEAD' || method === 'GET') {
          return Promise.resolve({
            ok: true,
            statusText: 'OK',
            json: () => Promise.resolve({ ok: true })
          });
        }

        const action = entries.find(([key]) => key === 'action');
        const actionName = action ? action[1] : '';
        const entryValue = (name) => {
          const match = entries.find(([key]) => key === name);
          return match ? String(match[1] || '') : '';
        };
        const wordId = Number.parseInt(entryValue('word_id'), 10) || 0;
        const targetWord = (Array.isArray(window.__gameBootstrapWords) ? window.__gameBootstrapWords : [])
          .find((word) => Number.parseInt(word && word.id, 10) === wordId);
        const targetTitle = String(
          entryValue('word_title')
          || targetWord && (targetWord.speaking_target_text || targetWord.title || targetWord.label)
          || 'Sun'
        );
        const targetAudio = String(
          targetWord && targetWord.speaking_best_correct_audio_url
          || `https://example.test/audio/speaking-${wordId || 101}.mp3`
        );
        if (actionName === 'll_wordset_games_transcribe_speaking_attempt') {
          return Promise.resolve({
            ok: true,
            statusText: 'OK',
            json: () => Promise.resolve({
              success: true,
              data: {
                transcript: targetTitle
              }
            })
          });
        }
        if (actionName === 'll_wordset_games_score_speaking_attempt') {
          return Promise.resolve({
            ok: true,
            statusText: 'OK',
            json: () => Promise.resolve({
              success: true,
              data: {
                matched: true,
                word_id: wordId || 101,
                target_field: 'title',
                target_label: 'Target',
                target_text: targetTitle,
                normalized_target_text: targetTitle,
                normalized_transcript_text: targetTitle,
                score: 96,
                raw_score: 96,
                bucket: 'right',
                display_texts: {
                  title: targetTitle,
                  ipa: 'sun ipa',
                  target_text: targetTitle,
                  target_field: 'title',
                  target_label: 'Target'
                },
                best_correct_audio_url: targetAudio
              }
            })
          });
        }

        return Promise.resolve({
          ok: true,
          statusText: 'OK',
          json: () => Promise.resolve({
            success: true,
            data: {
              predicted_ipa: 'Sun'
            }
          })
        });
      };

      window.LLFlashcards = {
        ProgressTracker: {
          setAuthContext(auth) {
            window.__progressAuthContextCalls.push(auth);
            return auth;
          },
          setContext(ctx) {
            window.__progressContextSetCalls += 1;
            window.__progressContext = ctx;
            return ctx;
          },
          trackWordExposure(entry) {
            window.__queuedProgressEvents.push({ type: 'word_exposure', entry });
            return `exp-${window.__queuedProgressEvents.length}`;
          },
          trackWordOutcome(entry) {
            window.__queuedProgressEvents.push({ type: 'word_outcome', entry });
            return `out-${window.__queuedProgressEvents.length}`;
          },
          flush() {
            window.__flushCount += 1;
            if (window.jQuery) {
              window.jQuery(document).trigger('lltools:progress-updated', [{ ok: true }]);
            }
            return Promise.resolve({ queued: 0 });
          }
        }
      };

      const $ = window.jQuery;
      $.post = function (_url, data) {
        window.__gameAjaxCalls.push({
          action: String(data && data.action || ''),
          game_slug: String(data && data.game_slug || '')
        });
        const deferred = $.Deferred();
        if (['ll_wordset_games_bootstrap', 'll_wordset_games_launch'].includes(data?.action)
            && !window.llWordsetPageData.isLoggedIn && data.nonce !== 'public-games-77') {
          return deferred.reject().promise();
        }
        if (
          (window.__gameBootstrapRequestHangs && data && data.action === 'll_wordset_games_bootstrap')
          || (window.__gameLaunchRequestHangs && data && data.action === 'll_wordset_games_launch')
        ) {
          return deferred.promise();
        }
        const normalizePositiveInt = (value) => {
          const parsed = Number.parseInt(value, 10);
          return parsed > 0 ? parsed : 0;
        };
        const getWordCategoryKey = (word) => {
          const categoryIds = Array.isArray(word && word.category_ids) ? word.category_ids : [];
          const primaryCategoryId = normalizePositiveInt(word && word.category_id) || normalizePositiveInt(categoryIds[0]);
          return primaryCategoryId > 0 ? String(primaryCategoryId) : 'default';
        };
        const limitLaunchWords = (words, wordCap) => {
          const list = Array.isArray(words) ? words.slice() : [];
          const cap = Math.max(1, normalizePositiveInt(wordCap) || list.length || 1);
          if (list.length <= cap) {
            return list;
          }

          const groups = {};
          const groupOrder = [];
          list.forEach((word) => {
            const key = getWordCategoryKey(word);
            if (!groups[key]) {
              groups[key] = [];
              groupOrder.push(key);
            }
            groups[key].push(word);
          });

          const selected = [];
          const selectedIds = {};
          while (selected.length < cap) {
            let added = false;
            groupOrder.forEach((key) => {
              if (selected.length >= cap || !groups[key] || !groups[key].length) {
                return;
              }

              const word = groups[key].shift();
              const wordId = normalizePositiveInt(word && word.id);
              if (wordId && selectedIds[wordId]) {
                return;
              }

              selected.push(word);
              if (wordId) {
                selectedIds[wordId] = true;
              }
              added = true;
            });

            if (!added) {
              break;
            }
          }

          if (selected.length >= cap) {
            return selected.slice(0, cap);
          }

          list.forEach((word) => {
            if (selected.length >= cap) {
              return;
            }

            const wordId = normalizePositiveInt(word && word.id);
            if (wordId && selectedIds[wordId]) {
              return;
            }

            selected.push(word);
            if (wordId) {
              selectedIds[wordId] = true;
            }
          });

          return selected.slice(0, cap);
        };
        const buildResponseEntry = (slug, title, description, maxLoadedWords, words) => {
          const launchWords = limitLaunchWords(words, maxLoadedWords);
          return {
            slug,
            title,
            description,
            minimum_word_count: 5,
            available_word_count: words.length,
            launch_word_cap: maxLoadedWords,
            launch_word_count: launchWords.length,
            launchable: true,
            category_ids: [11, 22],
            words: launchWords
          };
        };
        const buildLaunchEntry = (slug, title, description, words, extra = {}) => Object.assign({
          slug,
          title,
          description,
          minimum_word_count: 5,
          available_word_count: words.length,
          launch_word_cap: words.length,
          launch_word_count: words.length,
          launchable: true,
          category_ids: [11, 22],
          words: words
        }, extra);
        const buildUnscrambleEntry = () => {
          const catalogEntry = getCatalogEntry('unscramble') || {};
          const gameSettings = getGameSettings('unscramble');
          const words = Array.isArray(window.__unscrambleWords) ? window.__unscrambleWords.slice() : [];
          const minimumWordCount = Math.max(1, Number(gameSettings.minimumWordCount || 5));
          return buildLaunchEntry(
            'unscramble',
            catalogEntry.title || 'Unscramble',
            catalogEntry.description || 'See the clue. Put the letters back in order.',
            words,
            {
              minimum_word_count: minimumWordCount,
              available_word_count: words.length,
              launch_word_cap: Number(gameSettings.maxLoadedWords || words.length || minimumWordCount),
              launch_word_count: words.length,
              launchable: words.length >= minimumWordCount,
              minimum_tile_count: Number(gameSettings.minTileCount || 3),
              maximum_tile_count: Number(gameSettings.maxTileCount || 18),
              maximum_unit_count: Number(gameSettings.maxUnitCount || 14),
              category_ids: [33]
            }
          );
        };
        const buildLineupEntry = () => {
          const catalogEntry = getCatalogEntry('line-up') || {};
          const gameSettings = getGameSettings('line-up');
          const sequences = Array.isArray(window.__lineupSequences) ? window.__lineupSequences.slice() : [];
          return {
            slug: 'line-up',
            title: catalogEntry.title || 'Line Up',
            description: catalogEntry.description || 'Put the cards in the correct order.',
            minimum_word_count: 1,
            minimum_sequence_count: 1,
            minimum_sequence_length: Number(gameSettings.minimumSequenceLength || 3),
            available_word_count: sequences.length,
            available_sequence_count: sequences.length,
            enabled_category_count: sequences.length ? 1 : 0,
            launch_word_cap: sequences.length,
            launch_word_count: sequences.length,
            launch_sequence_cap: sequences.length,
            launchable: sequences.length > 0,
            reason_code: sequences.length > 0 ? '' : 'lineup_not_configured',
            category_ids: [88],
            sequences
          };
        };
        const getGamesConfig = () => ((window.llWordsetPageData || {}).games || {});
        const getCatalogEntry = (slug) => {
          const catalog = getGamesConfig().catalog || {};
          return (catalog && typeof catalog === 'object') ? (catalog[slug] || null) : null;
        };
        const getGameSettings = (slug) => {
          const gamesConfig = getGamesConfig();
          if (slug === 'space-shooter') {
            return gamesConfig.spaceShooter || {};
          }
          if (slug === 'bubble-pop') {
            return gamesConfig.bubblePop || {};
          }
          if (slug === 'speaking-practice') {
            return gamesConfig.speakingPractice || {};
          }
          if (slug === 'speaking-stack') {
            return gamesConfig.speakingStack || {};
          }
          if (slug === 'unscramble') {
            return gamesConfig.unscramble || {};
          }
          if (slug === 'line-up') {
            return gamesConfig.lineUp || {};
          }
          return {};
        };

        if (data && data.action === 'll_wordset_games_bootstrap') {
          const responseGames = {};
          const shooterCatalog = getCatalogEntry('space-shooter');
          const bubbleCatalog = getCatalogEntry('bubble-pop');
          const speakingPracticeCatalog = getCatalogEntry('speaking-practice');
          const speakingStackCatalog = getCatalogEntry('speaking-stack');
          const unscrambleCatalog = getCatalogEntry('unscramble');
          const lineupCatalog = getCatalogEntry('line-up');
          const shooterSettings = getGameSettings('space-shooter');
          const bubbleSettings = getGameSettings('bubble-pop');
          const speakingPracticeSettings = getGameSettings('speaking-practice');
          const speakingStackSettings = getGameSettings('speaking-stack');

          if (shooterCatalog) {
            responseGames['space-shooter'] = buildResponseEntry(
              'space-shooter',
              shooterCatalog.title || 'Space Shooter',
              shooterCatalog.description || 'Hear the word. Blast the matching picture.',
              Number(shooterSettings.maxLoadedWords || 6),
              window.__gameBootstrapWords
            );
          }
          if (bubbleCatalog) {
            responseGames['bubble-pop'] = buildResponseEntry(
              'bubble-pop',
              bubbleCatalog.title || 'Bubble Pop',
              bubbleCatalog.description || 'Hear the word. Pop the matching bubble.',
              Number(bubbleSettings.maxLoadedWords || 6),
              window.__gameBootstrapWords
            );
          }
          if (speakingPracticeCatalog) {
            responseGames['speaking-practice'] = Object.assign(
              buildResponseEntry(
                'speaking-practice',
                speakingPracticeCatalog.title || 'Speaking Practice',
                speakingPracticeCatalog.description || 'Say each word and check the match.',
                Number(speakingPracticeSettings.maxLoadedWords || window.__gameBootstrapWords.length || 5),
                window.__gameBootstrapWords
              ),
              {
                provider: String(speakingPracticeSettings.provider || 'hosted_api'),
                target_field: String(speakingPracticeSettings.targetField || 'title'),
                local_endpoint: String(speakingPracticeSettings.localEndpoint || '')
              }
            );
          }
          if (speakingStackCatalog) {
            responseGames['speaking-stack'] = buildResponseEntry(
              'speaking-stack',
              speakingStackCatalog.title || 'Word Stack',
              speakingStackCatalog.description || 'Say the word before the stack gets too high.',
              Number(speakingStackSettings.maxLoadedWords || window.__gameBootstrapWords.length || 6),
              window.__gameBootstrapWords
            );
          }
          if (unscrambleCatalog) {
            responseGames.unscramble = buildUnscrambleEntry();
          }
          if (lineupCatalog) {
            responseGames['line-up'] = buildLineupEntry();
          }

          deferred.resolve({
            success: true,
            data: {
              wordset_id: 77,
              games: responseGames
            }
          });
        } else if (data && data.action === 'll_tools_wordset_levels' && data.operation === 'level_game') {
          (window.__levelGameRequests ||= []).push({ ...data });
          const scopedWords = window.__gameBootstrapWords.slice(0, 5).map(word => ({ ...word, category_ids: [11], category_id: 11 }));
          deferred.resolve({ success: true, data: { game: buildLaunchEntry(data.launch_mode, 'Level game', '', scopedWords,
            { category_ids: [11], rotation_turn: 'signed-game-turn', ...(data.launch_mode.startsWith('speaking-')
              ? {provider:'hosted_api',target_field:'word_title'} : {}) }) } });
        } else if (data && data.action === 'll_wordset_games_launch') {
          const slug = String(data.game_slug || '');
          if (slug === 'space-shooter') {
            deferred.resolve({
              success: true,
              data: {
                wordset_id: 77,
                game: buildLaunchEntry(
                  'space-shooter',
                  'Space Shooter',
                  'Hear the word. Blast the matching picture.',
                  window.__gameBootstrapWords
                )
              }
            });
          } else if (slug === 'frog-pond') {
            deferred.resolve({
              success: true,
              data: { wordset_id: 77, game: buildLaunchEntry(slug, 'Frog Pond', '', window.__gameBootstrapWords) }
            });
          } else if (slug === 'hungry-monsters') {
            deferred.resolve({
              success: true,
              data: { wordset_id: 77, game: buildLaunchEntry(slug, 'Hungry Monsters', '', window.__gameBootstrapWords, { minimum_word_count: 2 }) }
            });
          } else if (slug === 'bubble-pop') {
            deferred.resolve({
              success: true,
              data: {
                wordset_id: 77,
                game: buildLaunchEntry(
                  'bubble-pop',
                  'Bubble Pop',
                  'Hear the word. Pop the matching bubble.',
                  window.__gameBootstrapWords
                )
              }
            });
          } else if (slug === 'speaking-practice') {
            const catalogEntry = getCatalogEntry('speaking-practice') || {};
            const gameSettings = getGameSettings('speaking-practice');
            deferred.resolve({
              success: true,
              data: {
                wordset_id: 77,
                game: buildLaunchEntry(
                  'speaking-practice',
                  catalogEntry.title || 'Speaking Practice',
                  catalogEntry.description || 'Say each word and check the match.',
                  window.__gameBootstrapWords,
                  {
                    provider: String(gameSettings.provider || 'hosted_api'),
                    target_field: String(gameSettings.targetField || 'title')
                  }
                )
              }
            });
          } else if (slug === 'speaking-stack') {
            const catalogEntry = getCatalogEntry('speaking-stack') || {};
            const gameSettings = getGameSettings('speaking-stack');
            deferred.resolve({
              success: true,
              data: {
                wordset_id: 77,
                game: buildLaunchEntry(
                  'speaking-stack',
                  catalogEntry.title || 'Word Stack',
                  catalogEntry.description || 'Say the word before the stack gets too high.',
                  window.__gameBootstrapWords,
                  {
                    provider: String(gameSettings.provider || 'audio_matcher'),
                    target_field: String(gameSettings.targetField || 'title')
                  }
                )
              }
            });
          } else if (slug === 'unscramble') {
            deferred.resolve({
              success: true,
              data: {
                wordset_id: 77,
                game: buildUnscrambleEntry()
              }
            });
          } else if (slug === 'line-up') {
            deferred.resolve({
              success: true,
              data: {
                wordset_id: 77,
                game: buildLineupEntry()
              }
            });
          } else {
            deferred.reject(new Error('Unexpected launch slug'));
          }
        } else {
          deferred.reject(new Error('Unexpected ajax call'));
        }
        return deferred.promise();
      };
    },
    {
      config: buildGamesConfig(isLoggedIn, configOverrides),
      gameWords: words,
      lineupSequences,
      unscrambleWords,
      audioLoadDelay: audioLoadDelayMs,
      promptAudioDuration: promptAudioDurationSeconds,
      replayGapMs: promptAutoReplayGapMs,
      shooterOverrides: spaceShooterOverrides,
      bubbleOverrides: bubblePopOverrides,
      probeFallbackHangs: speakingProbeFallbackHangs,
      bootstrapHangs: bootstrapRequestHangs,
      launchHangs: launchRequestHangs
    }
  );
  if (directPictureGame) {
    await page.evaluate(withText => {
      const page = document.querySelector('[data-ll-wordset-page]');
      page.dataset.llWordsetView = 'main';
      window.llWordsetPageData.view = 'main';
      window.llWordsetPageData.youngChildHome = !withText;
      window.llWordsetPageData.games.directPictureGame = true;
      window.llWordsetPageData.games.preReader = !withText;
      if (!withText) window.llWordsetPageData.games.catalog = [];
      page.querySelector('[data-ll-wordset-games-root]').dataset.llYoungGameRun = withText ? 'text' : '';
      page.querySelector('.ll-wordset-subpage-head').remove();
      page.querySelector('[data-ll-wordset-games-catalog]').remove();
      page.querySelector('[data-ll-wordset-game-length-picker]').remove();
      page.insertAdjacentHTML('afterbegin', '<button type="button" data-ll-young-bubble-pop aria-label="Bubble Pop"><svg aria-hidden="true"></svg></button>');
      page.querySelector('[data-ll-young-bubble-pop]').insertAdjacentHTML('afterend', '<button type="button" data-ll-young-frog-pond aria-label="Frog Pond"><svg aria-hidden="true"></svg></button>');
      if (window.llWordsetPageData.games.hungryMonsters) {
        page.querySelector('[data-ll-young-frog-pond]').insertAdjacentHTML('afterend', '<button type="button" data-ll-young-hungry-monsters aria-label="Hungry Monsters"><svg aria-hidden="true"></svg></button>');
      }
      const close = page.querySelector('[data-ll-wordset-game-return]');
      close.setAttribute('aria-label', 'Close');
      if (withText) {
        close.textContent = 'Close';
        page.querySelector('[data-ll-young-frog-pond]').insertAdjacentHTML('afterend', '<a href="games/" class="ll-wordset-link-chip--games">All games</a>');
      } else {
        page.querySelector('[data-ll-wordset-game-replay]').innerHTML = '<svg class="ll-wordset-young-game__resume" aria-hidden="true"></svg><svg class="ll-wordset-young-game__replay" aria-hidden="true"></svg>';
        close.innerHTML = '<svg aria-hidden="true"></svg>';
      }
    }, directPictureGame === 'text');
  }
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/wordset-pages.css') });
  await page.addStyleTag({ content: wordsetGamesStyles });
  if (beforeLevelGameRuntime) {
    const php = fs.readFileSync(path.resolve(__dirname, '../../../includes/pages/wordset-pages.php'), 'utf8');
    const render = php.slice(php.indexOf('echo ll_tools_render_level_game_loading_dialog('));
    const prelude = render.match(/wp_print_inline_script_tag\(<<<'JS'\r?\n([\s\S]*?)\r?\nJS\b/)[1];
    await page.evaluate(({ html, prelude }) => {
      const catalog = document.querySelector('[data-ll-wordset-games-root]');
      catalog.insertAdjacentHTML('beforebegin', html);
      const script = document.createElement('script');
      Object.assign(script.dataset, {
        llLevelGameSlugs:'bubble-pop,space-shooter,unscramble,line-up', wordsetId:'77', ajaxUrl:'/level-scope', timeout:'30000'
      });
      script.textContent = prelude;
      catalog.before(script);
    }, { html:levelGameDialog('/wordsets/test-wordset/'), prelude });
    await beforeLevelGameRuntime();
  }
  await page.addScriptTag({ content: optionConflictsSource });
  if (configOverrides?.games?.inGameLearning) {
    await page.addScriptTag({path: path.resolve(__dirname, '../../../js/game-learning.js')});
  }
  await page.addScriptTag({path: path.resolve(__dirname, '../../../js/space-shooter-flight.js')});
  await page.addScriptTag({ content: wordsetGamesSource });
  if (!offlineShell) await page.addScriptTag({ content: directPictureGame ? wordsetPagesSource : gamesPageSource });
}

async function holdZipaResponse(page, matchesUrl) {
  let receiveRoute;
  const receivedRoute = new Promise((resolve) => { receiveRoute = resolve; });
  await page.route(matchesUrl, receiveRoute, { times: 1 });
  return async (response) => (await receivedRoute).fulfill(response);
}

for (const [responseState, width] of [
  ['success', 1440], ['configured Line Up', 1440], ['failure', 1440],
  ['locked', 320], ['locked', 390], ['locked', 1280]
]) {
  test(`native Games cards settle after a delayed catalog ${responseState} at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    const origin = 'https://wordset-catalog.test';
    const config = buildGamesConfig(true);
    const catalog = config.games.catalog;
    catalog.unscramble = {title: 'Unscramble'};
    catalog['line-up'] = {title: 'Line-Up'};
    const doc = origin + '/wordset/games/';
    const endpoint = origin + config.ajaxUrl;
    await page.route(doc, route => route.fulfill({
      contentType: 'text/html', body: '<meta name="viewport" content="width=device-width,initial-scale=1">' + buildGamesMarkup(false, catalog)
    }));
    let receiveRequest;
    const request = new Promise(resolve => { receiveRequest = resolve; });
    await page.route(endpoint, receiveRequest);
    await page.goto(doc);
    const pending = page.locator('[data-ll-wordset-game-pending]');
    await expect(pending).toHaveCount(4);
    await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/wordset-pages.css') });
    await page.addStyleTag({ content: wordsetGamesStyles });
    await page.addScriptTag({ content: jquerySource });
    await page.addScriptTag({ content: wordsetGamesSource });
    await page.evaluate(cfg => {
      window.LLWordsetGames.init(document.querySelector('[data-ll-wordset-page]'), cfg);
    }, config);
    const held = await request;
    expect(held.request().postData()).toContain('ll_wordset_games_bootstrap');
    const preview = gameCard(page, 'space-shooter').locator('.ll-wordset-game-card__preview');
    const loadingPreviewWidth = (await preview.boundingBox()).width;
    for (const [slug, game] of Object.entries(catalog)) {
      const card = gameCard(page, slug);
      if (['line-up', 'unscramble'].includes(slug)) {
        await expect(card).toBeHidden();
      } else {
        await expect(card.getByRole('heading', { name: game.title, exact: true })).toBeVisible();
      }
      await expect(card).toHaveAttribute('aria-busy', 'true');
      await expect(gameLaunchButton(page, slug)).toBeDisabled();
    }

    if (responseState === 'locked') {
      const card = gameCard(page, 'space-shooter');
      const layout = () => card.evaluate(el => [el, ...el.querySelectorAll('h2, .ll-wordset-game-card__description, button')]
        .map(node => node.getBoundingClientRect().toJSON()));
      const before = await layout();
      await held.fulfill({json: {success: true, data: {games: {
        'space-shooter': {slug: 'space-shooter', available_word_count: 2, minimum_word_count: 5, launchable: false, payload_deferred: true},
        'bubble-pop': {slug: 'bubble-pop', available_word_count: 7, minimum_word_count: 5, launchable: true, payload_deferred: true}
      }}}});
      await expect(gameStatus(page, 'space-shooter')).toHaveText('Need 3 more words to unlock this game.');
      await expect(gameLaunchButton(page, 'space-shooter')).toBeDisabled();
      await expect(gameLaunchButton(page, 'bubble-pop')).toBeEnabled();
      const count = card.locator('[data-ll-wordset-game-count]');
      await expect(count).toBeVisible();
      await expect(count).toHaveText('2');
      expect(await layout()).toEqual(before);
      expect(await card.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
    } else if (responseState !== 'failure') {
      const ready = {available_word_count: 7, minimum_word_count: 5, launchable: true, payload_deferred: true};
      const optional = responseState === 'configured Line Up' ? {'line-up': {
        ...ready, slug: 'line-up', available_sequence_count: 1, minimum_sequence_count: 1, launch_sequence_count: 1,
      }} : {};
      await held.fulfill({json: {success: true, data: {games: {
        'space-shooter': {...ready, slug: 'space-shooter'}, 'bubble-pop': {...ready, slug: 'bubble-pop'},
        unscramble: {...ready, slug: 'unscramble', launchable: false, available_word_count: 2},
        ...optional,
      }}}});
      await expect(gameLaunchButton(page, 'space-shooter')).toBeEnabled();
      await expect(gameLaunchButton(page, 'bubble-pop')).toBeEnabled();
      await expect(gameCard(page, 'unscramble')).toBeVisible();
      await expect(gameLaunchButton(page, 'unscramble')).toBeDisabled();
    } else {
      await held.fulfill({status: 503, json: {success: false}});
      for (const slug of ['space-shooter', 'bubble-pop']) {
        await expect(gameStatus(page, slug)).toHaveText(config.i18n.gamesLoadError);
        await expect(gameLaunchButton(page, slug)).toBeDisabled();
      }
      await expect(gameCard(page, 'unscramble')).toBeHidden();
    }
    await expect(pending).toHaveCount(0);
    await expect(page.locator('[data-ll-wordset-game-card][aria-busy="true"]')).toHaveCount(0);
    expect((await preview.boundingBox()).width).toBeCloseTo(loadingPreviewWidth, 1);
    if (responseState === 'configured Line Up') {
      await expect(gameCard(page, 'line-up')).toBeVisible();
      await expect(gameLaunchButton(page, 'line-up')).toBeEnabled();
    } else {
      await expect(gameCard(page, 'line-up')).toBeHidden();
    }
  });
}

async function mountPendingZipaCatalog(page, isLoggedIn, levelEntry = null) {
  const url = `${zipaTestOrigin}/games/`;
  await page.addInitScript(()=>{
    // The Windows WebKit build has no media capture devices. This fixture exercises model setup.
    window.MediaRecorder ||= class {};
    window.OfflineAudioContext ||= class {};
    if (!navigator.mediaDevices) Object.defineProperty(navigator,'mediaDevices',{value:{getUserMedia:async()=>{
      throw new DOMException('No microphone attached','NotFoundError');
    }}});
  });
  await page.route(url, (route) => route.fulfill({
    contentType: 'text/html',
    body: `<meta charset="utf-8"><style>
      .screen-reader-text { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
      ${fs.readFileSync(path.resolve(__dirname, '../../../css/wordset-pages.css'), 'utf8')}
      ${wordsetGamesStyles}
    </style>${buildGamesMarkup(true)}`
  }));
  for (const asset of ['zipa-phonemic-matcher.mjs', 'zipa-orthographic-display.mjs', 'runtime/zipa-model-assets.mjs']) {
    await page.route(`${zipaTestOrigin}/zipa/${asset}?*`, (route) => route.fulfill({
      contentType: 'text/javascript', path: path.join(zipaSourceDirectory, asset)
    }));
  }
  await page.goto(levelEntry ? url + '#ll_level_game=' + levelEntry.slug + '&level=3&nonce=nonce&token=scope' : url);
  await expect(gameCard(page, 'speaking-practice').getByRole('heading')).toHaveText('Speaking Practice');
  await expect(gameCard(page, 'speaking-stack').getByRole('heading')).toHaveText('Word Stack');
  for (const slug of zipaTestSlugs) {
    await expect(gameCard(page, slug)).toBeVisible();
    await expect(gameLaunchButton(page, slug)).toBeDisabled();
  }

  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: wordsetGamesSource });
  await page.evaluate(({ config, words, levelEntry }) => {
    window.llWordsetPageData = config;
    window.llToolsZipaGames = {
      assetBase: '/zipa/', version: 'fixture', wordsetId: 77, ajaxUrl: '/zipa-catalog',
      text: {
        loadingCards: 'Loading the game cards…',
        missingCards: 'The game cards could not load.',
        downloadLabel: 'Download the %s speech model',
        downloadSize: '%s MB',
        retry: 'Try again'
      }
    };
    window.__initialZipaCards = [...document.querySelectorAll('[data-ll-wordset-zipa-catalog-card]')];
    const nativeCatalog = window.jQuery.Deferred();
    window.__zipaLevelRequests = [];
    window.jQuery.post = (_url, data) => {
      if (data?.operation === 'level_game') {
        window.__zipaLevelRequests.push({...data});
        return window.jQuery.Deferred().resolve({success:true,data:{game:levelEntry}});
      }
      return nativeCatalog.promise();
    };
    window.__releaseZipaFixtureNativeCatalog = () => nativeCatalog.resolve({
      success: true,
      data: { games: Object.fromEntries(Object.keys(config.games.catalog).map((slug) => [slug, {
        slug, words, available_word_count: words.length, launchable: true, minimum_word_count: 5
      }])) }
    });
  }, { config: buildGamesConfig(isLoggedIn), words: buildSpaceShooterWords(), levelEntry });
  await page.addScriptTag({ content: zipaGamesSource });
  await page.evaluate(() => {
    window.LLWordsetGames.init(document.querySelector('[data-ll-wordset-page]'), window.llWordsetPageData);
  });
}

function zipaFixtureCatalog(slugs = zipaTestSlugs, browserModelManifestUrl = '') {
  const words = buildSpeakingStackWords().map((word) => ({
    ...word, recording_ipa: 'sɛs', ipaVariants: []
  }));
  return { json: {
    success: true,
    data: {
      games: Object.fromEntries(slugs.map((slug) => [slug, {
        ...zipaTestGames[slug],
        slug,
        provider: 'embedded_model',
        minimum_word_count: 5,
        launch_word_cap: words.length,
        launchable: true,
        words
      }])),
      matcher: {},
      browserModelManifestUrl
    }
  } };
}

async function resolveCorrectRounds(page, slug, totalRounds) {
  for (let roundIndex = 0; roundIndex < totalRounds; roundIndex += 1) {
    const beforeState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
    expect(beforeState).toBeTruthy();

    await page.evaluate(() => {
      window.LLWordsetGames.__debug.resolvePrompt('correct');
    });

    if (roundIndex === totalRounds - 1) {
      break;
    }

    await page.waitForFunction(({ expectedSlug, previousPromptId }) => {
      const run = window.LLWordsetGames.__debug.getRunState();
      return !!(run
        && run.slug === expectedSlug
        && run.promptId !== previousPromptId
        && run.targetWordId
        && !run.awaitingPrompt);
    }, {
      expectedSlug: slug,
      previousPromptId: beforeState.promptId
    });
  }
}

async function moveLineupWordToIndex(page, wordId, targetIndex) {
  for (;;) {
    const currentIndex = await page.evaluate((targetWordId) => {
      const run = window.LLWordsetGames.__debug.getRunState();
      const order = run && Array.isArray(run.lineupOrderWordIds) ? run.lineupOrderWordIds : [];
      return order.indexOf(targetWordId);
    }, wordId);

    expect(currentIndex).toBeGreaterThanOrEqual(0);
    if (currentIndex <= targetIndex) {
      return;
    }

    await page
      .locator(`[data-ll-wordset-lineup-card][data-word-id="${wordId}"] [data-ll-wordset-lineup-move="earlier"]`)
      .click();

    await expect.poll(async () => {
      return page.evaluate((targetWordId) => {
        const run = window.LLWordsetGames.__debug.getRunState();
        const order = run && Array.isArray(run.lineupOrderWordIds) ? run.lineupOrderWordIds : [];
        return order.indexOf(targetWordId);
      }, wordId);
    }).toBe(currentIndex - 1);
  }
}

async function arrangeLineupOrder(page, targetWordIds) {
  for (let index = 0; index < targetWordIds.length; index += 1) {
    await moveLineupWordToIndex(page, targetWordIds[index], index);
  }
}

async function getUnscrambleUnitState(page) {
  return page.evaluate(() => {
    const ctx = window.LLWordsetGames && window.LLWordsetGames.__ctx;
    const run = ctx && ctx.run;
    const toIds = (items) => (Array.isArray(items) ? items : []).map((item) => Number.parseInt(item && item.id, 10) || 0);
    const toTexts = (items) => (Array.isArray(items) ? items : []).map((item) => String(item && item.text || ''));

    return {
      orderUnitIds: toIds(run && run.currentOrder),
      targetUnitIds: toIds(run && run.currentWord && run.currentWord.unscramble_units),
      orderUnitTexts: toTexts(run && run.currentOrder),
      targetUnitTexts: toTexts(run && run.currentWord && run.currentWord.unscramble_units),
      moveCount: Number.parseInt(run && run.currentMoveCount, 10) || 0,
      sequenceLocked: !!(run && run.sequenceLocked),
      currentWordId: Number.parseInt(run && run.currentWord && run.currentWord.id, 10) || 0
    };
  });
}

async function recordUnscrambleTileAnimations(page) {
  await page.evaluate(() => {
    const animate = Element.prototype.animate;
    window.__unscrambleTileAnimations = [];
    Element.prototype.animate = function (keyframes, options) {
      const animation = animate.call(this, keyframes, options);
      if (this.matches('[data-ll-wordset-lineup-card][data-unit-id]')) {
        const frames = animation.effect.getKeyframes();
        const firstTransform = new DOMMatrixReadOnly(frames[0].transform);
        const lastTransform = new DOMMatrixReadOnly(frames[frames.length - 1].transform);
        window.__unscrambleTileAnimations.push({
          id: Number(this.dataset.unitId),
          dx: lastTransform.m41 - firstTransform.m41,
          dy: lastTransform.m42 - firstTransform.m42,
          duration: animation.effect.getTiming().duration
        });
      }
      return animation;
    };
  });
}

async function moveUnscrambleUnitToIndex(page, unitId, targetIndex) {
  for (;;) {
    const state = await getUnscrambleUnitState(page);
    if (state.sequenceLocked) {
      return;
    }
    const currentIndex = state.orderUnitIds.indexOf(unitId);

    expect(currentIndex).toBeGreaterThanOrEqual(0);
    if (currentIndex <= targetIndex) {
      return;
    }

    const tile = page.locator(
      `[data-ll-wordset-unscramble-tile][data-unit-id="${unitId}"]`
    );
    await expect(tile).toBeVisible();
    await tile.focus();
    await tile.press('ArrowLeft');

    await expect.poll(async () => {
      const nextState = await getUnscrambleUnitState(page);
      return nextState.sequenceLocked || nextState.orderUnitIds.indexOf(unitId) < currentIndex;
    }).toBe(true);
  }
}

async function arrangeUnscrambleOrder(page, targetUnitIds) {
  for (let index = 0; index < targetUnitIds.length; index += 1) {
    await moveUnscrambleUnitToIndex(page, targetUnitIds[index], index);
  }
}

test('picture game inherits blocked images for the recording being played', async ({ page }) => {
  // A manual isolation-only block refers to a word outside this launch pool.
  // A different card owns a second attachment with identical picture content.
  const sharedDigest = 'sha256:' + 'ab'.repeat(32);
  const words = buildSpaceShooterWords().slice(0, 5).map((word, index) => {
    const types = index === 0 ? ['isolation', 'question'] : ['isolation'];
    return {
      ...word,
      image: buildSvgImage(201 + index, 160, '#405580'),
      option_image_keys: ['attachment:' + (900 + index)],
      option_blocked_ids: [],
      similar_word_id: '',
      audio_files: types.map(type => ({
        url: 'https://example.test/audio/' + word.id + '-' + type + '.mp3',
        recording_type: type
      })),
      practice_recording_types: types
    };
  });
  words[0].option_blocked_ids_by_recording_type = { isolation: [999] };
  words[0].option_blocked_image_keys = { isolation: ['attachment:999', sharedDigest] };
  words[1].option_image_keys.push(sharedDigest);

  await mountGamesPage(page, { isLoggedIn: true, words, spaceShooterOverrides: { cardCount: 5 } });
  await gameLaunchButton(page, 'space-shooter').click();
  await waitForActivePrompt(page, 'space-shooter');
  const round = await page.evaluate(() => {
    const run = window.LLWordsetGames.__ctx.run;
    return {
      playable: run.playableTargets.map(word => word.id),
      target: run.prompt.target.id,
      recordingType: run.prompt.recordingType,
      choices: run.cards.map(card => card.word.id).sort()
    };
  });
  expect(round).toEqual({
    playable: [101],
    target: 101,
    recordingType: 'question',
    choices: [101, 102, 103, 104, 105]
  });
});

test('picture game checks the selected prompt audio before deciding if its option pool is playable', async ({ page }) => {
  const digest = 'sha256:' + 'dc'.repeat(32);
  const words = buildSpaceShooterWords().slice(0, 5).map((word, index) => {
    const types = index === 0 ? ['isolation', 'introduction'] : ['isolation'];
    return {
      ...word,
      image: buildSvgImage(211 + index, 160, '#405580'),
      option_image_keys: index === 1 ? [digest] : [],
      option_blocked_ids: [],
      similar_word_id: '',
      audio_files: types.map(type => ({
        url: 'https://example.test/audio/' + word.id + '-' + type + '.mp3',
        recording_type: type,
        option_blocked_ids: type === 'isolation' && index > 0 ? [101] : [],
        option_blocked_image_keys: type === 'isolation' && index === 0 ? [digest] : []
      })),
      practice_recording_types: types
    };
  });

  await mountGamesPage(page, { isLoggedIn: true, words, spaceShooterOverrides: { cardCount: 5 } });
  await gameLaunchButton(page, 'space-shooter').click();
  await waitForActivePrompt(page, 'space-shooter');
  const round = await page.evaluate(() => {
    const run = window.LLWordsetGames.__ctx.run;
    return {
      playable: run.playableTargets.map(word => word.id),
      prompt: run.prompt.audioUrl,
      choices: run.cards.map(card => card.word.id).sort()
    };
  });
  expect(round).toEqual({
    playable: [101],
    prompt: 'https://example.test/audio/101-introduction.mp3',
    choices: [101, 102, 103, 104, 105]
  });
});

for (const showWords of [false, true]) {
  test(`Frog Pond opens from a guest link, preserves practice conflicts and returns to Games (words ${showWords})`, async ({page}) => {
    const lesson = showWords ? '&ll_game_category=78' : '';
    await openCatalogHistoryEntry(page, '/games/?keep=1' + lesson + '&ll_game=frog-pond');
    const cfg = buildGamesConfig(false);
    if (showWords) cfg.games.lessonCategoryId = 78;
    cfg.games.catalog = {'frog-pond': {title: 'Frog Pond'}};
    cfg.games.frogPond = {assets: '/plugin/', text: {title: 'Frog Pond', gameOver: 'Game over'}, showWords};
    const words = buildSpaceShooterWords();
    words[0].title = 'Target title';
    words[0].game_priority = 5; // A guest must ignore any personal weighting.
    words[3].image = 'lake.jpg';
    words[0].audio_files.forEach(file => { file.option_blocked_ids = [words[2].id]; });
    words.push({...words[0], id: 987, audio_files: words[3].audio_files.slice(0, 1)}, {...words[2], id: 988, image: 'new.jpg'});
    await page.setContent(buildGamesMarkup(false, cfg.games.catalog));
    for (const content of [jquerySource, optionConflictsSource, wordsetGamesSource]) await page.addScriptTag({content});
    await page.evaluate(({cfg, words}) => {
      const game = {slug: 'frog-pond', launchable: true, available_word_count: words.length, minimum_word_count: 5, launch_word_cap: 60};
      window.lessonRequests = [];
      window.jQuery.post = (_, body) => {
        window.lessonRequests.push(body.ll_game_category ?? null);
        const response = window.jQuery.Deferred();
        if (body.action === cfg.games.bootstrapAction) {
          response.resolve({success: true, data: {games: {'frog-pond': {...game, payload_deferred: true}}}});
        } else if (body.game_slug === 'frog-pond' && body.nonce === cfg.publicGamesNonce) {
          window.releaseFrog = () => response.resolve({success: true, data: {game: {...game, words}}});
        }
        return response.promise();
      };
      window.LLFrogPond = {open(options) {
        const {words, canPair} = options;
        window.pond = {
          mistakeLimit: options.mistakeLimit, gameOver: options.text.gameOver,
          label: words[0].label, count: words.length, priority: words[0].game_priority,
          blocked: canPair(words[0], words[2]), similar: canPair(words[4], words[5])
        };
        return () => { window.pond = null; options.onClose(); };
      }};
      window.LLWordsetGames.init(document.querySelector('[data-ll-wordset-page]'), cfg);
    }, {cfg, words});
    const loading = page.locator('[data-ll-wordset-game-preparing]');
    await expect(loading).toBeVisible();
    await page.evaluate(() => window.releaseFrog());
    await expect(loading).toHaveCount(0);
    expect(await page.evaluate(() => window.pond)).toEqual({
      mistakeLimit: 1, gameOver: 'Game over',
      label: showWords ? 'Target title' : '', count: words.length - 2, priority: 0, blocked: false, similar: false
    });
    await page.goBack();
    await expect.poll(() => page.evaluate(() => window.pond)).toBeNull();
    await expect(page).toHaveURL('https://catalog-games.example.test/games/?keep=1' + lesson);
    expect(await page.evaluate(() => window.lessonRequests.slice(0, 2))).toEqual(showWords ? [78, 78] : [null, null]);
    await expect(gameLaunchButton(page, 'frog-pond')).toBeEnabled();
    const next = 'https://catalog-games.example.test/games/?keep=1' + (showWords ? '' : '&ll_game_category=79');
    await page.route(next, route => route.fulfill({ contentType: 'text/html', body: '<body></body>' }));
    await page.locator('[data-ll-wordset-games-root]').evaluate((node, scoped) => {
      node.insertAdjacentHTML('afterbegin', '<select data-ll-game-lesson><option value="">Automatic</option><option value="78">Colors</option><option value="79">Family</option></select>');
      node.querySelector('select').value = scoped ? '78' : '';
    }, showWords);
    await page.locator('[data-ll-game-lesson]').selectOption(showWords ? '' : '79');
    await expect(page).toHaveURL(next);
  });
}

test('Word Rush stays hidden until a new course confirms a playable starter', async ({page}) => {
  const slug = 'word-rush';
  for (const [available, shortcut] of [[false, false], [true, false], [false, true], [true, true]]) {
    await openCatalogHistoryEntry(page, shortcut ? '/games/?ll_game=word-rush' : '/games/');
    const cfg = buildGamesConfig(false);
    cfg.games.catalog = {'space-shooter': {title: 'Space Shooter'}, [slug]: {title: 'Word Rush'}};
    cfg.games.wordRush = {requireStarter: true, nonce: 'rush-77', text: {title: 'Word Rush'}};
    await page.setContent(buildGamesMarkup(false, cfg.games.catalog));
    await page.addStyleTag({content: wordsetGamesStyles});
    for (const content of [jquerySource, optionConflictsSource, wordsetGamesSource]) await page.addScriptTag({content});
    await page.evaluate(({cfg, slug, available}) => {
      window.actions = [];
      window.launches = [];
      window.jQuery.post = (_, {action}) => {
        window.actions.push(action);
        const request = window.jQuery.Deferred();
        // Rush loads its own paged deck. The availability entry contains no inline words or counts.
        const games = available ? {[slug]: {slug, launchable: true, payload_deferred: true, words: []}} : {};
        window.finishCatalog = () => request.resolve({success: true, data: {games}});
        return request.promise();
      };
      window.LLWordRush = {open({guest, wordsetId, nonce, onClose}) {
        window.launches.push({guest, wordsetId, nonce});
        return onClose;
      }};
      window.LLWordsetGames.init(document.querySelector('[data-ll-wordset-page]'), cfg);
    }, {cfg, slug, available});
    const card = gameCard(page, slug);
    const play = gameLaunchButton(page, slug);
    await expect(card).toBeHidden();
    await expect(play).toBeDisabled();
    expect(await page.evaluate(() => window.launches)).toEqual([]);
    await page.evaluate(() => { window.finishCatalog(); });
    await expect(gameCard(page, 'space-shooter')).not.toHaveAttribute('aria-busy', 'true');
    if (available) {
      await expect(card).toBeVisible();
      await expect(play).toBeEnabled();
      if (!shortcut) await play.click();
    } else {
      await expect(card).toBeHidden();
      await expect(play).toBeDisabled();
    }
    expect(await page.evaluate(() => window.launches)).toEqual(available ? [{guest: true, wordsetId: 77, nonce: 'rush-77'}] : []);
    expect(await page.evaluate(() => window.actions)).toEqual([cfg.games.bootstrapAction]);
  }
});

for (const [shortcut, isLoggedIn] of [['&ll_game', false], ['#ll_game', true], ['&ll_demo', true]]) {
  test(`Word Rush opens for ${isLoggedIn ? 'learners' : 'guests'} from ${shortcut} and the public Games card`, async ({page}) => {
    // A public shortcut takes precedence over a stale private demo on the same link.
    const staleDemo = shortcut === '#ll_game' ? '&ll_demo=do-what-i-say' : '';
    await openCatalogHistoryEntry(page, '/games/?keep=1' + staleDemo + shortcut + '=word-rush');
    const cfg = buildGamesConfig(isLoggedIn);
    cfg.games.catalog = {'word-rush': {title: 'Word Rush'}};
    cfg.games.wordRush = {text: {title: 'Word Rush'}, nonce: 'rush-77'};
    await page.setContent(buildGamesMarkup(false, cfg.games.catalog));
    for (const content of [jquerySource, optionConflictsSource, wordsetGamesSource]) await page.addScriptTag({content});
    await page.evaluate(cfg => {
      // The game owns its paged deck. Other games' counts must not block its audio gesture.
      window.actions = [];
      window.jQuery.post = (_, {action}) => {
        window.actions.push(action);
        const request = window.jQuery.Deferred();
        window.finishCatalog = () => request.resolve({success: true, data: {games: {}}});
        return request.promise();
      };
      window.launches = [];
      window.LLWordRush = {open({onClose, text, wordsetId, ajaxUrl, guest, nonce}) {
        window.launches.push({title: text.title, wordsetId, ajaxUrl, guest, nonce});
        window.exitRush = () => { window.exitRush = null; onClose(); };
        return window.exitRush;
      }};
      window.LLWordsetGames.init(document.querySelector('[data-ll-wordset-page]'), cfg);
    }, cfg);
    const expected = {title: 'Word Rush', wordsetId: 77, ajaxUrl: cfg.ajaxUrl, guest: !isLoggedIn, nonce: 'rush-77'};
    expect(await page.evaluate(() => window.launches)).toEqual([expected]);
    await expect(page).toHaveURL(/games\/\?keep=1$/);
    await page.evaluate(() => window.exitRush());
    const play = gameLaunchButton(page, 'word-rush');
    await expect(play).toBeFocused();
    await expect(play).toHaveAttribute('aria-haspopup', 'dialog');
    await expect(gameCard(page, 'word-rush')).not.toHaveAttribute('aria-busy', 'true');
    await page.waitForFunction(() => !history.state?.llWordsetGameGuard);
    // A rapid second click should be ignored. The first must open before its gesture ends.
    expect(await play.evaluate(button => {
      button.click();
      button.click();
      return window.launches;
    })).toEqual([expected, expected]);
    await page.evaluate(() => window.finishCatalog());
    await page.goBack();
    await page.waitForFunction(() => window.exitRush === null);
    await expect(play).toBeEnabled();
    await expect(page).toHaveURL(/games\/\?keep=1$/);
    expect(await page.evaluate(() => window.actions)).toEqual([cfg.games.bootstrapAction]);
    expect(await page.evaluate(() => window.launches)).toEqual([expected, expected]);
  });
}

test('Dragon Hatchery uses guest launch, blocks conflicting question audio and restores the catalog', async ({page}) => {
  await openCatalogHistoryEntry(page, '/games/?keep=1&ll_game=dragon-hatchery');
  const cfg = buildGamesConfig(false);
  const slug = 'dragon-hatchery';
  cfg.games.catalog = {[slug]: {title: 'Dragon Hatchery'}};
  cfg.games.dragonHatchery = {assets: {base: '/plugin/'}, text: {title: 'Dragon Hatchery'}};
  cfg.games.frogPond = {showWords: false};
  const words = buildSpaceShooterWords();
  words[0].audio_files[0].option_blocked_ids = [words[2].id];
  words[0].audio_files.push({recording_type: 'introduction', url: 'intro.mp3'}, {recording_type: 'isolation', url: 'word.mp3'});
  await page.setContent(buildGamesMarkup(false, cfg.games.catalog));
  for (const content of [jquerySource, optionConflictsSource, wordsetGamesSource]) await page.addScriptTag({content});
  await page.evaluate(({cfg, words, slug}) => {
    const game = {slug, launchable: true, available_word_count: words.length, minimum_word_count: 5, launch_word_cap: 60};
    window.jQuery.post = (_, body) => {
      const response = window.jQuery.Deferred();
      if (body.action === cfg.games.bootstrapAction) {
        response.resolve({success: true, data: {games: {[slug]: {...game, payload_deferred: true}}}});
      } else if (body.game_slug === slug && body.nonce === cfg.publicGamesNonce) {
        response.resolve({success: true, data: {game: {...game, words}}});
      }
      return response.promise();
    };
    window.LLDragonHatchery = {open({words, canPair, onClose, text, roundSize}) {
      const {audio, intro, question, label} = words[0];
      window.hatch = {audio, intro, question, label, title: text.title, roundSize,
        blocked: canPair(words[2], words[0]), allowed: canPair(words[1], words[2])};
      window.exitHatchery = onClose;
      return () => { window.hatch = null; onClose(); };
    }};
    window.LLWordsetGames.init(document.querySelector('[data-ll-wordset-page]'), cfg);
  }, {cfg, words, slug});
  await expect.poll(() => page.evaluate(() => window.hatch)).toEqual({
    audio: 'word.mp3', intro: 'intro.mp3', question: 'https://example.test/audio/101-question.mp3',
    label: '', title: 'Dragon Hatchery', roundSize: 4, blocked: false, allowed: true
  });
  await page.evaluate(() => window.exitHatchery());
  await expect(gameLaunchButton(page, slug)).toBeFocused();
  await expect(page).toHaveURL(/games\/\?keep=1$/);
  await gameLaunchButton(page, slug).click();
  await page.goBack();
  await expect.poll(() => page.evaluate(() => window.hatch)).toBeNull();
});

for (const [shortcut, isLoggedIn] of [['hungry-monsters', false], ['dragon-hatchery', false], ['dragon-hatchery', true]]) {
  test(`Bingöl ${isLoggedIn ? 'learners' : 'guests'} can open ${shortcut} by link and the other game from the public catalog`, async ({page}) => {
    await openCatalogHistoryEntry(page, '/games/?keep=1&ll_game=' + shortcut);
    const cfg = buildGamesConfig(isLoggedIn);
    cfg.games.hungryMonsters = {assets: {munch: 'crunch.mp3'}, text: {title: 'Hungry Monsters', win: 'Two happy monsters!'}};
    cfg.games.dragonHatchery = {assets: {base: '/plugin/'}, text: {title: 'Dragon Hatchery'}};
    cfg.games.catalog = {
      'hungry-monsters': {title: cfg.games.hungryMonsters.text.title},
      'dragon-hatchery': {title: cfg.games.dragonHatchery.text.title}
    };
    const dragons = buildSpaceShooterWords().slice(0, 4).map(({id, title}, i) => ({
      id, title, image: id + '.jpg', audio: id + '.mp3', intro: id + '-intro.mp3', question: id + '-question.mp3',
      game_priority: isLoggedIn && i === 0 ? 3 : 0,
      category_id: 11, category_name: 'Set A', practice_recording_types: ['isolation', 'question'],
      audio_files: [
        {recording_type: 'isolation', url: id + '.mp3'},
        {recording_type: 'question', url: id + '-question.mp3', option_blocked_ids: i === 0 ? [103] : []}
      ]
    }));
    // Monsters shows one picture at a time. The two cards need not be valid distractors for one another.
    const monsters = dragons.slice(0, 2).map((word, i) => ({
      ...word, gender: i ? 'feminine' : 'masculine', question: i ? '' : word.question,
      audio_files: word.audio_files.slice(0, 1), option_blocked_ids: [dragons[1 - i].id]
    }));
    const decks = {'hungry-monsters': monsters, 'dragon-hatchery': dragons};
    await page.setContent(buildGamesMarkup(false, cfg.games.catalog));
    for (const content of [jquerySource, optionConflictsSource]) await page.addScriptTag({content});
    await page.addScriptTag({path: path.resolve(__dirname, '../../../js/flashcard-widget/progress-tracker.js')});
    await page.addScriptTag({content: wordsetGamesSource});
    await page.evaluate(({cfg, decks}) => {
      window.practice = [];
      const games = Object.fromEntries(Object.entries(decks).map(([slug, words]) => [slug, {
        slug, launchable: true, payload_deferred: true, available_word_count: words.length,
        minimum_word_count: 2, launch_word_cap: 36, words: []
      }]));
      window.jQuery.post = (_, {action, game_slug: slug, nonce, events}) => {
        const response = window.jQuery.Deferred();
        if (nonce !== (cfg.nonce || cfg.publicGamesNonce)) return response.reject().promise();
        if (action === cfg.games.bootstrapAction) {
          response.resolve({success: true, data: {games}});
        } else if (action === 'll_user_study_progress_batch') {
          window.practice.push(...JSON.parse(events));
          response.resolve({success: true, data: {}});
        } else if (action === cfg.games.launchAction && games[slug]) {
          response.resolve({success: true, data: {game: {...games[slug], payload_deferred: false, words: decks[slug]}}});
        } else response.reject();
        return response.promise();
      };
      const capture = slug => options => {
        window.openedGame = {slug, ...options};
        return () => { window.openedGame = null; options.onClose(); };
      };
      window.LLHungryMonsters = {open: capture('hungry-monsters')};
      window.LLDragonHatchery = {open: capture('dragon-hatchery')};
      window.LLWordsetGames.init(document.querySelector('[data-ll-wordset-page]'), cfg);
    }, {cfg, decks});
    for (const slug of [shortcut, ...Object.keys(decks).filter(key => key !== shortcut)]) {
      if (slug !== shortcut) await gameLaunchButton(page, slug).click();
      await expect.poll(() => page.evaluate(() => window.openedGame?.slug)).toBe(slug);
      const result = await page.evaluate(() => {
        const {words, canPair, assets, slug, text} = window.openedGame;
        const cards = words.slice().sort((a, b) => a.id - b.id);
        return {
          title: text.title,
          clips: cards.map(({audio, intro, question}) => ({audio, intro, question})),
          ...(slug === 'hungry-monsters' ? {munch: assets.munch, genders: cards.map(w => w.gender)} : {
            conflict: canPair(cards[2], cards[0]), allowed: canPair(cards[1], cards[2])
          })
        };
      });
      expect(result.title).toBe(cfg.games.catalog[slug].title);
      expect(result.clips).toEqual(decks[slug].map(({audio, intro, question}) => ({audio, intro, question})));
      if (slug === 'hungry-monsters') expect(result).toMatchObject({munch: 'crunch.mp3', genders: ['masculine', 'feminine']});
      else expect(result).toMatchObject({conflict: false, allowed: true});
      const recordingType = slug === 'hungry-monsters' ? 'isolation' : 'question';
      const {events, priorities, queued} = await page.evaluate(recordingType => {
        const {words, onAnswer, onClose} = window.openedGame;
        const word = words.find(w => w.id === 101);
        const start = window.practice.length;
        onAnswer({word, recordingType, selectedWord: words.find(w => w.id === 102), correct: false, firstAttempt: true});
        const afterMiss = word.game_priority;
        onAnswer({word, recordingType, selectedWord: word, correct: true, firstAttempt: false});
        onClose();
        onAnswer({word, recordingType, correct: true, firstAttempt: true});
        const {queued} = window.LLFlashcards.ProgressTracker.getSyncState();
        return {events: window.practice.slice(start), priorities: [afterMiss, word.game_priority], queued};
      }, recordingType);
      expect(queued).toBe(0);
      if (isLoggedIn) {
        expect(priorities).toEqual([3, 0]);
        expect(events.map(e => e.event_type)).toEqual(['word_exposure', 'word_outcome', 'word_outcome']);
        for (const event of events) {
          expect(event).toMatchObject({
            mode: 'practice', wordset_id: 77, word_id: 101, category_id: 11, category_name: 'Set A',
            payload: {game_slug: slug, recording_type: recordingType, available_recording_types: ['isolation', 'question']}
          });
        }
        expect(events[1]).toMatchObject({is_correct: false, had_wrong_before: false, payload: {wrong_hit: true}});
        expect(events[2]).toMatchObject({is_correct: true, had_wrong_before: true});
      } else expect(events).toEqual([]);
      await expect(gameLaunchButton(page, slug)).toBeFocused();
      await expect(page).toHaveURL(/games\/\?keep=1$/);
    }
  });
}

test('a guest can open a starter picture game without becoming a signed-in learner', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, { isLoggedIn: false });
  await expect(gameLaunchButton(page, 'space-shooter')).toBeEnabled();
  await expect(gameLaunchButton(page, 'bubble-pop')).toBeEnabled();
  await gameLaunchButton(page, 'space-shooter').click();
  await waitForActivePrompt(page, 'space-shooter');
  expect(await page.evaluate(() => window.__gameAjaxCalls.some(call =>
    call.action === 'll_wordset_games_launch' && call.game_slug === 'space-shooter'))).toBe(true);
  expect(await page.evaluate(() => window.__progressAuthContextCalls.at(-1))).toMatchObject({
    isUserLoggedIn: false, nonce: ''
  });
  await closeRunPopup(page);
});

for (const isLoggedIn of [false, true]) {
  test(`browser speaking merges with the ${isLoggedIn ? 'learner' : 'guest'} games page`, async ({ page }) => {
    await openCatalogHistoryEntry(page);
    await mountGamesPage(page, {
      isLoggedIn,
      configOverrides: {
        games: {
          browserSpeakingOnly: true,
          catalog: { 'speaking-practice': { title: 'Native Speaking Practice' } }
        }
      }
    });

    const practiceCard = page.locator('[data-game-slug="speaking-practice"]');
    await expect(practiceCard).toBeHidden();
    await page.evaluate(({ guest, words }) => {
      const games = window.LLWordsetGames;
      const $ = window.jQuery;
      const root = games.__ctx.rootEl;
      if (guest) {
        const button = root.querySelector('[data-game-slug="speaking-practice"] [data-ll-wordset-game-launch]');
        const login = document.createElement('a');
        login.className = 'll-wordset-game-card__launch ll-wordset-game-card__launch--login';
        login.href = '/sign-in/';
        button.replaceWith(login);
      }

      const post = $.post;
      $.post = (url, data) => {
        const request = post(url, data);
        if (data.action !== 'll_wordset_games_bootstrap') {
          return request;
        }
        window.__mixedBootstrapBrowserOnly = data.browser_speaking_only;
        const held = $.Deferred();
        request.done((response) => {
          window.__releaseMixedCatalog = () => held.resolve(response);
        }).fail((error) => held.reject(error));
        return held.promise();
      };

      const ctx = games.init(root, window.llWordsetPageData);
      window.__mixedBrowserCalls = [];
      window.__mixedBrowserReady = false;
      const bridge = {
        isSpeakingReady: () => window.__mixedBrowserReady,
        transcribeSpeakingAttempt() {
          window.__mixedBrowserCalls.push('transcribe');
          return 'browser-only transcript';
        },
        scoreSpeakingAttempt(run, transcript) {
          window.__mixedBrowserCalls.push('score');
          return {
            word_id: run.prompt.target.id,
            score: 100,
            bucket: 'right',
            display_transcript_text: transcript
          };
        },
        scoreSpeakingMatchAttempt(_run, transcript, activeWordIds) {
          window.__mixedBrowserCalls.push('match');
          return {
            matched: true,
            word_id: activeWordIds[0],
            score: 100,
            bucket: 'right',
            display_transcript_text: transcript
          };
        }
      };
      const entries = Object.fromEntries(['speaking-practice', 'speaking-stack'].map((slug) => [slug, {
        title: slug === 'speaking-stack' ? 'Browser Word Stack' : 'Browser Speaking Practice',
        description: 'A fixed browser deck.',
        provider: 'embedded_model',
        launchable: true,
        minimum_word_count: 5,
        launch_word_cap: words.length,
        round_word_cap: 60,
        words
      }]));
      if (!guest) {
        window.navigator.mediaDevices.getSupportedConstraints = () => ({voiceIsolation: true});
      }
      window.__mixedCatalogRegistered = games.useBrowserSpeakingCatalog(ctx, entries, bridge, {closeMic: !guest});
      window.__mixedOriginalPlay = root.querySelector('[data-game-slug="speaking-practice"] [data-ll-wordset-game-launch]');
    }, { guest: !isLoggedIn, words: buildSpeakingStackWords(100).map((word, i) => ({
      ...word, progress_status: isLoggedIn ? (i < 40 ? 'studied' : 'mastered') : 'new'
    })) });

    expect(await page.evaluate(() => window.__mixedCatalogRegistered)).toBe(true);
    await expect(practiceCard.getByRole('heading')).toHaveText('Browser Speaking Practice');
    await expect(gameStatus(page, 'speaking-practice')).toHaveText('100 words ready');
    await expect(gameStatus(page, 'speaking-stack')).toHaveText('100 words ready');
    await expect(practiceCard.locator('.ll-wordset-game-card__launch--login')).toHaveCount(0);
    await expect.poll(() => page.evaluate(() => typeof window.__releaseMixedCatalog)).toBe('function');
    expect(await page.evaluate(() => window.__mixedBootstrapBrowserOnly)).toBe('1');
    await page.evaluate(() => window.__releaseMixedCatalog());
    await expect(gameLaunchButton(page, 'space-shooter')).toBeEnabled();
    if (isLoggedIn) {
      await expect(practiceCard.getByRole('heading')).toHaveText('Browser Speaking Practice');
      await expect(gameStatus(page, 'speaking-practice')).toHaveText('100 words ready');
      expect(await gameLaunchButton(page, 'speaking-practice').evaluate((button) => (
        button === window.__mixedOriginalPlay
      ))).toBe(true);
    }

    await gameLaunchButton(page, 'speaking-practice').click();
    await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeHidden();
    await page.evaluate(() => { window.__mixedBrowserReady = true; });
    await gameLaunchButton(page, 'speaking-practice').click();
    await expect(page.locator('[data-ll-wordset-speaking-round]')).toHaveJSProperty('max', 60);
    if (isLoggedIn) {
      expect(await page.evaluate(() => [...new Set(window.LLWordsetGames.__ctx.run.words.map(word => word.progress_status))])).toEqual(['mastered']);
    }
    await expect(page.locator('[data-ll-wordset-speaking-round]')).toHaveJSProperty('value', 0);
    await page.locator('[data-ll-wordset-speaking-record]').click();
    await expect(page.locator('[data-ll-wordset-speaking-transcript]')).toHaveText('browser-only transcript');
    expect(await page.evaluate(() => window.__speakingMicRequests.at(-1))).toEqual({audio: true});
    expect(await page.evaluate(() => window.__mixedBrowserCalls)).toEqual(['transcribe', 'score']);
    expect(await page.evaluate(() => window.__speakingFetchLog)).toEqual([]);
    expect(await page.evaluate(() => window.__gameAjaxCalls.filter((call) => (
      call.action === 'll_wordset_games_launch'
    )))).toEqual([]);
    expect(await page.evaluate(() => window.__progressAuthContextCalls.at(-1))).toMatchObject({
      isUserLoggedIn: isLoggedIn,
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: isLoggedIn ? 'nonce-77' : ''
    });

    await closeRunPopup(page);
    await gameLaunchButton(page, 'speaking-stack').click();
    await expect(page.locator('[data-ll-wordset-speaking-stack-heard]')).toHaveText('browser-only transcript');
    expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.totalWordCount)).toBe(60);
    expect(await page.evaluate(() => window.__speakingMicRequests.at(-1))).toEqual(isLoggedIn ? {
      audio: {
        echoCancellation: {ideal: true},
        noiseSuppression: {ideal: true},
        autoGainControl: {ideal: false},
        voiceIsolation: {ideal: true}
      }
    } : {audio: true});
    expect(await page.evaluate(() => window.__mixedBrowserCalls.slice(0, 4))).toEqual([
      'transcribe', 'score', 'transcribe', 'match'
    ]);
    expect(await page.evaluate(() => window.__speakingFetchLog)).toEqual([]);

    if (isLoggedIn) {
      await closeRunPopup(page);
      await gameLaunchButton(page, 'space-shooter').click();
      await expect(page.locator('[data-ll-wordset-game-stage]')).toHaveAttribute(
        'data-ll-wordset-active-game', 'space-shooter'
      );
      expect(await page.evaluate(() => window.__gameAjaxCalls.at(-1))).toEqual({
        action: 'll_wordset_games_launch',
        game_slug: 'space-shooter'
      });
      await page.waitForFunction(() => window.LLWordsetGames.__debug.getRunState()?.targetWordId > 0);
      await page.evaluate(() => window.LLWordsetGames.__debug.resolvePrompt('correct'));
      expect(await page.evaluate(() => window.__queuedProgressEvents.some((event) => (
        event.type === 'word_outcome' && event.entry.payload.game_slug === 'space-shooter'
      )))).toBe(true);
    }
  });
}

test('ZIPA speaking cards stay in their original slots while the catalog and model details load', async ({ page }) => {
  test.setTimeout(30000);
  await page.setViewportSize({ width: 390, height: 844 });
  const deckUrl = `${zipaTestOrigin}/zipa-catalog?*`;
  const manifestUrl = `${zipaTestOrigin}/model-manifest.json`;
  const releaseDeck = await holdZipaResponse(page, deckUrl);
  const releaseManifest = await holdZipaResponse(page, manifestUrl);
  const modelRequests = [];
  page.on('request', (request) => {
    if (/worker\.mjs|\.onnx|\/tokens\.txt|\.wasm/.test(request.url())) modelRequests.push(request.url());
  });
  await mountPendingZipaCatalog(page, true);
  const zipaCards = page.locator('[data-ll-wordset-zipa-catalog-card]');
  const cardBounds = () => zipaCards.evaluateAll(cards => cards.map(card => card.getBoundingClientRect().toJSON()));

  async function expectLoadingCards() {
    for (const slug of zipaTestSlugs) {
      await expect(gameCard(page, slug)).toBeVisible();
      await expect(gameCard(page, slug)).toHaveAttribute('aria-busy', 'true');
      await expect(gameLaunchButton(page, slug)).toBeDisabled();
    }
    await expect(page.locator('[data-ll-zipa-device-download]')).toHaveCount(0);
  }

  await expectLoadingCards();
  const pendingBounds = await cardBounds();
  await page.evaluate(() => {
    const probe = new Promise(resolve => { window.__finishZipaFixtureCacheCheck = () => resolve(false); });
    Object.defineProperty(window,'caches',{configurable:true,value:{has:()=>probe,match:async()=>undefined}});
  });

  await releaseDeck(zipaFixtureCatalog(zipaTestSlugs, manifestUrl));
  await expectLoadingCards();
  await releaseManifest({ json: {
    model: { url: `${zipaTestOrigin}/model.onnx`, size: 42000000, sha256: 'a'.repeat(64) },
    tokens: { url: `${zipaTestOrigin}/tokens.txt`, size: 800, sha256: 'b'.repeat(64) },
    downloadBytes: 56000000
  } });
  await expect(page.locator('[data-ll-zipa-device-status]')).toHaveAttribute('data-state', 'checking-model');
  await expectLoadingCards();
  expect(await cardBounds()).toEqual(pendingBounds);
  await page.evaluate(() => { window.__releaseZipaFixtureNativeCatalog(); });
  await expect(gameLaunchButton(page, 'space-shooter')).toBeEnabled();
  await expectLoadingCards();
  const loadedNativeBounds = await cardBounds();
  await page.evaluate(() => { window.__finishZipaFixtureCacheCheck(); });
  for (const slug of zipaTestSlugs) {
    const card = gameCard(page, slug);
    await expect(card.getByRole('button', { name: 'Download the 56 MB speech model' })).toBeEnabled();
    await expect(card).not.toHaveAttribute('aria-busy', 'true');
    await expect(gameStatus(page, slug)).toHaveText('6 words ready');
  }
  expect(await cardBounds()).toEqual(loadedNativeBounds);
  expect(await page.locator('[data-ll-wordset-game-card]').evaluateAll((cards) => cards.map(card => card.dataset.gameSlug)))
    .toEqual(['space-shooter', 'bubble-pop', ...zipaTestSlugs]);
  expect(await zipaCards.evaluateAll((cards) => (
    cards.every((card, index) => card === window.__initialZipaCards[index])
  ))).toBe(true);
  expect(modelRequests).toEqual([]);
});

for (const savedModel of [true, false]) {
  const phase = savedModel ? 'preparing a saved model' : 'downloading a new model';
  test('the ZIPA game button keeps its loading sheen while ' + phase, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.addInitScript(() => {
      window.Worker = class extends EventTarget {
        postMessage(message) {
          if (message.type !== 'init') return;
          window.__zipaModelUsesSavedFiles = message.savedOnly;
          window.__emitZipaWorkerMessage = data => this.dispatchEvent(new MessageEvent('message', { data }));
        }
        terminate() {}
      };
    });
    const releaseDeck = await holdZipaResponse(page, zipaTestOrigin + '/zipa-catalog?*');
    await mountPendingZipaCatalog(page, true);
    const card = gameCard(page, 'speaking-stack');
    const play = gameLaunchButton(page, 'speaking-stack');
    const download = card.getByRole('button', { name: /Download the .* speech model/ });
    const state = page.locator('[data-ll-zipa-device-status]');
    await page.evaluate(async () => {
      const { getModelManifest } = await import('/zipa/runtime/zipa-model-assets.mjs?v=fixture');
      const cached = new Map(Object.values(getModelManifest()).map(asset => [
        asset.sha256,
        { ok: true, headers: new Headers({
          'X-LL-ZIPA-SHA256': asset.sha256,
          'Content-Length': String(asset.size)
        }) }
      ]));
      const probe = new Promise(resolve => { window.__finishZipaCacheProbe = resolve; });
      Object.defineProperty(window, 'caches', {
        configurable: true,
        value: {
          has: () => probe,
          match: async () => undefined,
          open: async () => ({ match: async url => cached.get(url.split('/').at(-1)) })
        }
      });
      window.__originalWordStackPlay = document.querySelector('[data-game-slug="speaking-stack"] [data-ll-wordset-game-launch]');
    });
    const animationName = button => button.evaluate(node => getComputedStyle(node, '::after').animationName);
    const expectSheen = async button => {
      await expect(card).toHaveAttribute('aria-busy', 'true');
      await expect(button).toBeVisible();
      await expect(button).toBeDisabled();
      expect(await animationName(button)).toBe('ll-wordset-count-shimmer');
      await expect(card.locator('progress')).toHaveCount(0);
    };

    await expect(state).toHaveAttribute('data-state', 'loading-cards');
    await expectSheen(play);
    await releaseDeck(zipaFixtureCatalog(['speaking-stack']));
    await expect(state).toHaveAttribute('data-state', 'checking-model');
    await expectSheen(play);
    let pendingBounds = await play.boundingBox();

    await page.evaluate(saved => window.__finishZipaCacheProbe(saved), savedModel);
    if (!savedModel) {
      await expect(download).toBeEnabled();
      expect(await animationName(download)).toBe('none');
      await download.scrollIntoViewIfNeeded();
      await download.evaluate(button => { window.__originalWordStackDownload = button; });
      pendingBounds = await download.boundingBox();
      await download.click();
    }
    const pendingButton = savedModel ? play : download;
    await expect(state).toHaveAttribute('data-state', savedModel ? 'preparing-model' : 'loading-model');
    await expect.poll(() => page.evaluate(() => window.__zipaModelUsesSavedFiles)).toBe(savedModel);
    await expectSheen(pendingButton);
    expect(await pendingButton.boundingBox()).toEqual(pendingBounds);
    if (savedModel) {
      expect(await play.evaluate(button => button === window.__originalWordStackPlay)).toBe(true);
    } else {
      await page.evaluate(() => window.__emitZipaWorkerMessage({ type: 'progress', phase: 'model', loaded: 2000000, total: 80000000 }));
      await expectSheen(download);
      expect(await download.evaluate(button => button === window.__originalWordStackDownload)).toBe(true);
      expect(await download.boundingBox()).toEqual(pendingBounds);
    }
    await page.evaluate(() => window.__emitZipaWorkerMessage({ type: 'ready' }));
    await expect(state).toHaveAttribute('data-state', 'ready');
    await expect(play).toBeVisible();
    await expect(play).toBeEnabled();
    await expect(card).not.toHaveAttribute('aria-busy');
    expect(await play.evaluate(button => button === window.__originalWordStackPlay)).toBe(true);
    expect(await animationName(play)).toBe('none');
  });
}

for (const slug of zipaTestSlugs.filter(game => game !== 'speaking-practice')) {
  test('the scoped '+slug+' uses its level ZIPA deck and waits for model consent', async ({page}) => {
    const globalCatalog=[];
    page.on('request',req=>{if(req.url().includes('action=ll_wordset_zipa_catalog')) globalCatalog.push(req.url());});
    await page.addInitScript(()=>{
      window.__startedModels=0;
      // Stand in for the model worker; downloading speech weights is outside this browser test.
      window.Worker=class extends EventTarget {
        postMessage(message) {
          if(message.type==='init') {
            window.__startedModels++;
            queueMicrotask(()=>this.dispatchEvent(new MessageEvent('message',{data:{type:'ready'}})));
          }
        }
        terminate() {}
      };
    });
    const fixture = zipaFixtureCatalog([slug]).json.data;
    const words = fixture.games[slug].words.slice(0,5).map(w=>({...w,category_id:11}));
    const entry = {...fixture.games[slug],words,category_ids:[11],available_word_count:words.length,
      rotation_turn:'zipa-turn',zipa:{matcher:fixture.matcher,stackCapture:{}}};
    await mountPendingZipaCatalog(page,true,entry);
    const modal=page.locator('[data-ll-wordset-game-run-modal]');
    const consent=modal.getByRole('button',{name:/Download the .* speech model/});
    await expect(consent).toBeVisible();
    expect(await page.evaluate(()=>[window.__startedModels,window.LLWordsetGames.__ctx.run])).toEqual([0,null]);
    await consent.click();
    await expect.poll(()=>page.evaluate(()=>window.LLWordsetGames.__ctx.run?.slug)).toBe(slug);
    const actual = await page.evaluate(()=>{
      const ctx=window.LLWordsetGames.__ctx;
      return {entries:Object.keys(ctx.browserSpeakingEntries),deck:ctx.run.words.map(w=>w.id).sort((a,b)=>a-b),
        categories:ctx.visibleCategoryIds,posts:window.__zipaLevelRequests,workers:window.__startedModels};
    });
    expect(actual).toMatchObject({entries:[slug],deck:words.map(word=>word.id).sort((a,b)=>a-b),categories:[11],
      posts:[{operation:'level_game',launch_mode:slug,level:3,wordset_id:77}],workers:1});
    expect(globalCatalog).toEqual([]);
  });
}

test('signed-in ZIPA relaunch waits for pending study and refreshes the deck without reloading the speech model', async ({page}) => {
  await page.addInitScript(() => {
    window.__modelStarts = 0;
    window.Worker = class extends EventTarget {
      postMessage(message) {
        if (message.type === 'init') {
          window.__modelStarts++;
          queueMicrotask(() => this.dispatchEvent(new MessageEvent('message', {data:{type:'ready'}})));
        }
      }
      terminate() {}
    };
  });
  const slug = 'speaking-practice';
  const initial = zipaFixtureCatalog();
  const startingIds = initial.json.data.games[slug].words.map(word => word.id);
  const next = zipaFixtureCatalog([slug]);
  next.json.data.games[slug].words = next.json.data.games[slug].words.map(word => ({...word, id:word.id+1000}));
  const responses = [initial, next, zipaFixtureCatalog([])];
  let reads = 0;
  await page.route(zipaTestOrigin + '/zipa-catalog?*', route => route.fulfill(responses[reads++]));
  await mountPendingZipaCatalog(page, true);
  await page.evaluate(() => window.__releaseZipaFixtureNativeCatalog());
  await page.addScriptTag({path:path.resolve(__dirname, '../../../js/flashcard-widget/progress-tracker.js')});
  await page.evaluate(() => {
    const $ = window.jQuery;
    const post = $.post;
    window.__postedStudy = [];
    $.post = function(url, data) {
      if (data.action !== 'll_user_study_progress_batch') return post.apply(this, arguments);
      const batch = $.Deferred();
      window.__postedStudy.push(JSON.parse(data.events));
      window.__ackStudy = () => batch.resolve({success:true,data:{}});
      return batch;
    };
    const tracker = window.LLFlashcards.ProgressTracker;
    const flush = tracker.flush;
    window.__joinedStudy = 0;
    tracker.flush = function(options) {
      if (options?.waitForInFlight) window.__joinedStudy++;
      return flush(options);
    };
  });
  await gameCard(page, slug).getByRole('button', {name:/Download the .* speech model/}).click();
  await gameLaunchButton(page, slug).click();
  const deck = () => page.evaluate(() => window.LLWordsetGames.__ctx.run?.words.map(word=>word.id).sort((a,b)=>a-b));
  await expect.poll(deck).toEqual(startingIds.slice().sort((a,b)=>a-b));
  expect(reads).toBe(1);
  await closeRunPopup(page);
  await expect.poll(() => page.evaluate(() => window.__postedStudy.flat().some(event=>event.event_type==='word_exposure'))).toBe(true);
  await gameLaunchButton(page, slug).click();
  await expect.poll(() => page.evaluate(() => window.__joinedStudy)).toBe(1);
  expect(reads).toBe(1);
  await page.evaluate(() => window.__ackStudy());
  await expect.poll(deck).toEqual(startingIds.map(id=>id+1000).sort((a,b)=>a-b));
  await expect(gameCard(page, 'speaking-stack')).toBeHidden();
  expect(await page.evaluate(() => window.__modelStarts)).toBe(1);
  await closeRunPopup(page);
  await gameLaunchButton(page, slug).click();
  await expect.poll(() => page.evaluate(() => window.__joinedStudy)).toBe(2);
  // A stalled progress write must still allow a fresh, server-authorized deck decision.
  await expect(gameCard(page, slug)).toBeHidden();
  await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeHidden();
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.catalogEntries['speaking-practice'])).toBeFalsy();
  expect(reads).toBe(3);
  await page.evaluate(() => window.__ackStudy());
});

test('ZIPA deck errors leave an in-card retry and a partial deck settles only its available card', async ({ page }) => {
  test.setTimeout(30000);
  const deckUrl = `${zipaTestOrigin}/zipa-catalog?*`;
  const releaseFailure = await holdZipaResponse(page, deckUrl);
  await mountPendingZipaCatalog(page, false);
  await releaseFailure({ status: 503, json: { success: false } });

  const stack = gameCard(page, 'speaking-stack');
  await expect(stack).toBeVisible();
  await expect(stack).not.toHaveAttribute('aria-busy', 'true');
  await expect(gameLaunchButton(page, 'speaking-stack')).toBeHidden();
  await expect(gameStatus(page, 'speaking-stack')).toHaveText('The game cards could not load.');
  const retry = page.locator('[data-ll-wordset-zipa-catalog-card] [data-ll-wordset-zipa-retry]').first();
  await expect(retry).toHaveText('Try again');
  const releaseRetry = await holdZipaResponse(page, deckUrl);
  await retry.click();
  await expect(stack).toHaveAttribute('aria-busy', 'true');
  await releaseRetry(zipaFixtureCatalog(['speaking-stack']));

  await expect(gameCard(page, 'speaking-practice')).toBeHidden();
  await expect(stack.locator('[data-ll-zipa-device-download]')).toBeEnabled();
  await expect(stack).not.toHaveAttribute('aria-busy', 'true');
  expect(await stack.evaluate((card) => card === window.__initialZipaCards[1])).toBe(true);
  await expect(gameLaunchButton(page, 'space-shooter')).toBeDisabled();
});

test('ZIPA Word Stack keeps overlapping attempts quiet and fences them through reference playback', async ({ page }) => {
  await page.clock.install();
  await mountGamesPage(page, {
    isLoggedIn: false,
    promptAudioDurationSeconds: 0.45,
    configOverrides: {games: {browserSpeakingOnly: true}}
  });
  await page.evaluate((words) => {
    const games = window.LLWordsetGames;
    const ctx = games.__ctx;
    window.__rollingAttempts = [];
    window.__wordStackSpeech = false;
    window.AudioContext.prototype.createAnalyser = () => ({
      fftSize: 2048,
      getByteTimeDomainData(buffer) {
        buffer.fill(window.__wordStackSpeech ? 156 : 128);
      }
    });
    games.useBrowserSpeakingCatalog(ctx, {
      'speaking-stack': {
        title: 'Word Stack', provider: 'embedded_model', launchable: true,
        minimum_word_count: 5, launch_word_cap: words.length, words
      }
    }, {
      isSpeakingReady: () => true,
      transcribeSpeakingAttempt: () => '',
      scoreSpeakingAttempt: () => null,
      scoreSpeakingMatchAttempt(run, text, activeIds) {
        const matches = text.split(',').map(Number).filter(id => activeIds.includes(id)).map(id => ({
          word_id: id, matched: true, score: 100, bucket: 'right'
        }));
        return { matches, display_transcript_text: text };
      },
      async startSpeakingWindowCapture(_stream, _context, callbacks) {
        if (window.__rollingUnavailable) return null;
        const item = {callbacks, marks: 0, stopped: false};
        window.__rollingAttempts.push(item);
        return {
          markSpeech: () => { item.marks += 1; },
          stop: () => { item.stopped = true; },
          finish: () => item.finalText || ''
        };
      }
    });
  }, buildSpeakingStackWords());

  await gameLaunchButton(page, 'speaking-stack').click();
  await page.clock.runFor(1200);
  const [first, second, other] = await page.evaluate(() => {
    const run = window.LLWordsetGames.__ctx.run;
    return run.cards.filter(card => card.y + card.height / 2 > 0).map(card => card.word.id);
  });
  expect(first).toBeTruthy();
  expect(second).toBeTruthy();
  expect(other).toBeTruthy();

  await page.evaluate((ids) => {
    window.__wordStackSpeech = true;
    window.__audioCompletionDelayByFile = Object.fromEntries(ids.map(id => [`speaking-${id}.mp3`, 1200]));
  }, [first, second]);
  await page.clock.runFor(350);
  const emit = (attempt, text, past = false) => page.evaluate(
    ({attempt, text, past}) => window.__rollingAttempts[attempt].callbacks.onTranscript(text, {
      capturedAt: performance.now() - (past ? 500 : 0)
    }), {attempt, text, past}
  );
  expect(await page.evaluate(() => window.__rollingAttempts[0].marks)).toBeGreaterThan(0);
  await emit(0, 'unrecognized');
  await emit(0, String(first));
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.clearedCount)).toBe(0);

  await page.evaluate(() => { window.__wordStackSpeech = false; });
  await page.clock.runFor(130);
  await emit(0, String(first), true);
  await page.clock.runFor(205);
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.clearedCount)).toBe(0);
  await emit(0, [first, second].join(','));
  await page.clock.runFor(170);
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.clearedCount)).toBe(0);
  await page.clock.runFor(250);
  expect(await page.evaluate(() => ({
    clears: window.LLWordsetGames.__ctx.run.clearedCount,
    stopped: window.__rollingAttempts[0].stopped,
    feedback: window.LLWordsetGames.__ctx.feedbackPlaying
  }))).toEqual({clears: 2, stopped: true, feedback: true});
  await emit(0, String(other));
  await page.clock.runFor(800);
  expect(await page.evaluate(() => window.__rollingAttempts.length)).toBe(1);
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.clearedCount)).toBe(2);
  await page.clock.runFor(3200);
  expect(await page.evaluate(() => window.__rollingAttempts.length)).toBe(2);

  await page.evaluate(id => {
    window.__rollingAttempts[1].finalText = String(id);
    window.__wordStackSpeech = true;
  }, other);
  await page.clock.runFor(280);
  await page.evaluate(() => { window.__wordStackSpeech = false; });
  await page.clock.runFor(1500);
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.clearedCount)).toBe(3);
  await page.clock.runFor(800);
  expect(await page.evaluate(() => window.__rollingAttempts.length)).toBe(3);

  await page.evaluate(() => {
    window.__rollingUnavailable = true;
    window.LLWordsetGames.__debug.togglePause();
  });
  expect(await page.evaluate(() => window.__rollingAttempts[2].stopped)).toBe(true);
  await emit(2, String(other));
  await page.evaluate(() => window.LLWordsetGames.__debug.togglePause());
  await page.clock.runFor(180);
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.clearedCount)).toBe(3);
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.speaking.mediaRecorder?.state)).toBe('recording');
  await closeRunPopup(page);
});

test('games page initializes progress tracker with pseudonymous scoped auth context', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true });
  await page.waitForFunction(() => window.__progressAuthContextCalls.length === 1);

  const result = await page.evaluate(() => ({
    localizedScope: window.llWordsetPageData.progressStorageScope,
    authCalls: window.__progressAuthContextCalls.slice(),
    flashData: window.llToolsFlashcardsData,
    studyData: window.llToolsStudyData
  }));

  expect(result.localizedScope).toMatch(/^[a-f0-9]{32}$/);
  expect(result.authCalls).toEqual([{
    ajaxUrl: '/fake-admin-ajax.php',
    nonce: 'nonce-77',
    isUserLoggedIn: true,
    progressStorageScope: result.localizedScope
  }]);
  expect(result.flashData).toMatchObject({
    runtimeMode: 'wp',
    ajaxurl: '/fake-admin-ajax.php',
    userStudyNonce: 'nonce-77',
    isUserLoggedIn: true,
    progressStorageScope: result.localizedScope,
    wordsetIds: [77]
  });
  expect(result.studyData).toMatchObject({
    ajaxUrl: '/fake-admin-ajax.php',
    nonce: 'nonce-77',
    isLoggedIn: true
  });
});

test('catalog request deadline releases cards when the AJAX bootstrap never settles', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    bootstrapRequestHangs: true,
    configOverrides: {
      games: {
        catalogRequestTimeoutMs: 250
      }
    }
  });

  const shooterCard = page.locator('[data-ll-wordset-game-card][data-game-slug="space-shooter"]');
  await expect(gameStatus(page, 'space-shooter')).toHaveText('Unable to load games right now.', { timeout: 2000 });
  await expect(gameLaunchButton(page, 'space-shooter')).toBeDisabled();
  await expect(shooterCard).not.toHaveClass(/is-loading/);
  await expect.poll(async () => page.evaluate(() => window.__gameAjaxCalls)).toEqual([
    {
      action: 'll_wordset_games_bootstrap',
      game_slug: ''
    }
  ]);
});

test('games page shows a manager-only notice when speaking games stay hidden', async ({ page }) => {
  const settingsUrl = '/wordsets/test-wordset/settings/?ll_wordset_tool=transcription';
  await mountGamesPage(page, {
    isLoggedIn: true,
    configOverrides: {
      games: {
        canManageSettings: true,
        speakingSettingsUrl: settingsUrl,
        speakingHiddenNotice: {
          show: true,
          message: 'Speaking games are hidden because speaking practice is turned off for this word set.',
          settings_url: settingsUrl,
          settings_label: 'Open speaking settings'
        }
      }
    }
  });

  await expect(page.locator('[data-ll-wordset-games-speaking-notice]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-games-speaking-notice-text]')).toHaveText(
    'Speaking games are hidden because speaking practice is turned off for this word set.'
  );
  await expect(page.locator('[data-ll-wordset-games-speaking-notice-link]')).toHaveAttribute('href', settingsUrl);
});

test('speaking GET fallback shares the timeout signal and cannot hold the catalog open', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    speakingProbeFallbackHangs: true,
    configOverrides: {
      games: {
        catalog: {
          'speaking-practice': {
            slug: 'speaking-practice',
            title: 'Speaking Practice',
            description: 'Say each word and check the match.'
          }
        },
        speakingPractice: {
          slug: 'speaking-practice',
          provider: 'local_browser',
          localEndpoint: 'http://127.0.0.1:8765/transcribe',
          apiCheckTimeoutMs: 500
        }
      }
    }
  });

  await expect(gameLaunchButton(page, 'space-shooter')).toBeEnabled({ timeout: 3000 });
  await expect(page.locator('[data-ll-wordset-game-card][data-game-slug="speaking-practice"]')).toBeHidden();

  const probe = await page.evaluate(() => ({
    getHadSignal: window.__speakingProbeGetHadSignal,
    methods: window.__speakingFetchLog
      .filter((entry) => /\/health\/?$/i.test(String(entry && entry.url || '')))
      .map((entry) => String(entry.method || ''))
  }));
  expect(probe.getHadSignal).toBe(true);
  expect(probe.methods).toEqual(['HEAD', 'GET']);
});

test('speaking practice fits the phone and retries the same word before advancing progress', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await page.setViewportSize({ width: 320, height: 568 });
  const imagesBase = 'https://example.test/speaking-practice-images/';
  const words = buildSpeakingStackWords(5).map((word) => ({ ...word, image: `${imagesBase}${word.id}.png` }));
  const imageData = await page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 180;
    const context = canvas.getContext('2d');
    context.fillStyle = '#0ea5e9';
    context.fillRect(0, 0, canvas.width, canvas.height);
    return canvas.toDataURL('image/png').split(',')[1];
  });
  const imageResponse = {
    contentType: 'image/png',
    body: Buffer.from(imageData, 'base64')
  };
  let imagePending = '';
  let imageToFail = '';
  let pendingImageRoute = null;
  await page.route(`${imagesBase}*`, (route) => {
    const url = route.request().url();
    if (url === imagePending) {
      pendingImageRoute = route;
      return;
    }
    return url === imageToFail ? route.abort() : route.fulfill(imageResponse);
  });
  await mountGamesPage(page, {
    isLoggedIn: true,
    words,
    configOverrides: {
      games: {
        catalog: {
          'speaking-practice': {
            slug: 'speaking-practice',
            title: 'Speaking Practice',
            description: 'Say each word and check the match.'
          }
        },
        speakingPractice: {
          slug: 'speaking-practice',
          provider: 'hosted_api',
          targetField: 'title',
          maxLoadedWords: 5,
          autoStartDelayMs: 60000,
          maxRecordingMs: 1600,
          silenceWindowMs: 420,
          minSpeechMs: 120
        }
      }
    }
  });

  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await expect(gameStatus(page, 'speaking-practice')).toHaveText('5 words ready');

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('speaking-practice');
  });

  const promptState = await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    if (!run || run.slug !== 'speaking-practice' || !run.targetWordId) {
      return null;
    }
    const target = (window.__gameBootstrapWords || []).find((word) => Number(word.id) === Number(run.targetWordId));
    return target ? {
      wordId: Number(target.id),
      title: String(target.title || target.label || '')
    } : null;
  });
  const target = await promptState.jsonValue();

  const stage = page.locator('[data-ll-wordset-speaking-stage]');
  const round = page.locator('[data-ll-wordset-speaking-round]');
  const record = page.locator('[data-ll-wordset-speaking-record]');
  const imageFrame = page.locator('[data-ll-wordset-speaking-image-wrap]');
  const promptImage = page.locator('[data-ll-wordset-speaking-image]');
  const promptText = page.locator('[data-ll-wordset-speaking-text-wrap]');
  const results = page.locator('[data-ll-wordset-speaking-result]');
  const retry = page.locator('[data-ll-wordset-speaking-retry]');
  const next = page.locator('[data-ll-wordset-speaking-next]');
  const expectFit = async (...selectors) => {
    const layout = await page.evaluate((visibleSelectors) => {
      const dialog = document.querySelector('[data-ll-wordset-game-run-dialog]');
      return {
        dialogScroll: dialog.scrollTop,
        promptHeight: document.querySelector('[data-ll-wordset-speaking-prompt-card]').getBoundingClientRect().height,
        insideViewport: visibleSelectors.every((selector) => {
          const {left, right, top, bottom, height} = document.querySelector(selector).getBoundingClientRect();
          return height > 0 && left >= -1 && right <= window.innerWidth + 1 && top >= -1 && bottom <= window.innerHeight + 1;
        })
      };
    }, selectors);
    expect(layout.insideViewport).toBe(true);
    expect(layout.dialogScroll).toBe(0);
    expect(layout.promptHeight).toBeGreaterThan(90);
  };

  await expect(stage).toBeVisible();
  await expect(round).toHaveJSProperty('max', 5);
  await expect(round).toHaveJSProperty('value', 0);
  await expect(round).toHaveText('');
  await expect(record).toHaveAttribute('data-speaking-state', 'idle');
  const initialImageUrl = words.find((word) => word.id === target.wordId).image;
  await expect(promptImage).toBeVisible();
  await expect(promptImage).toHaveJSProperty('currentSrc', initialImageUrl);
  await expect(promptImage).toHaveJSProperty('naturalWidth', 180);
  await expectFit('[data-ll-wordset-speaking-round]', '[data-ll-wordset-speaking-prompt-card]', '[data-ll-wordset-speaking-record]');

  await record.click();

  await expect.poll(async () => page.evaluate(() => window.__mediaRecorderLog.includes('recorder-start'))).toBe(true);
  await expect(results).toBeVisible({ timeout: 4000 });
  await expect(page.locator('[data-ll-wordset-speaking-bucket]')).toHaveText('Correct');
  await expect(page.locator('[data-ll-wordset-speaking-score]')).toHaveText('Similarity 96%');
  await expect(page.locator('[data-ll-wordset-speaking-transcript]')).toHaveText(target.title);
  await expect(page.locator('[data-ll-wordset-speaking-target]')).toHaveText(target.title);
  await expect(results).not.toContainText('sun ipa');
  await expect(page.locator('[data-ll-wordset-speaking-ipa-row]')).toBeHidden();
  await expect(retry).toBeVisible();
  await expect(retry).toHaveAccessibleName('Try again');
  await expect(retry.locator('svg')).toHaveCount(1);
  await expect(next).toBeVisible();
  await expectFit('[data-ll-wordset-speaking-prompt-card]', '[data-ll-wordset-speaking-result]', '[data-ll-wordset-speaking-retry]',
    '[data-ll-wordset-speaking-next]', '[data-ll-wordset-speaking-play-correct]', '[data-ll-wordset-speaking-play-attempt]');

  const speakingRequestLog = await page.evaluate(() => window.__speakingFetchLog);
  const postRequests = speakingRequestLog.filter((entry) => entry.method === 'POST');
  expect(postRequests.map((entry) => entry.entries.find(([key]) => key === 'action')?.[1])).toEqual([
    'll_wordset_games_transcribe_speaking_attempt',
    'll_wordset_games_score_speaking_attempt'
  ]);

  const transcribeRequest = postRequests[0];
  expect(transcribeRequest.entries).toEqual(expect.arrayContaining([
    ['wordset_id', '77'],
    ['target_field', 'title'],
    ['word_id', String(target.wordId)],
    ['word_title', target.title]
  ]));
  expect(transcribeRequest.entries.some(([key, value]) => key === 'audio' && value.startsWith('blob:'))).toBe(true);

  const scoreRequest = postRequests[1];
  expect(scoreRequest.entries).toEqual(expect.arrayContaining([
    ['wordset_id', '77'],
    ['target_field', 'title'],
    ['word_id', String(target.wordId)],
    ['transcript', target.title]
  ]));

  const progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  expect(progressEvents.some((event) => (
    event.type === 'word_outcome'
    && event.entry
    && event.entry.payload
    && event.entry.payload.event_source === 'speaking_practice'
    && event.entry.payload.speaking_game_bucket === 'right'
    && event.entry.payload.stt_provider === 'hosted_api'
    && Number(event.entry.word && event.entry.word.id) === target.wordId
  ))).toBe(true);

  const mediaLog = await page.evaluate(() => window.__mediaRecorderLog);
  expect(mediaLog).toEqual(expect.arrayContaining([
    'get-user-media:audio',
    'recorder-start',
    'recorder-stop'
  ]));
  expect(mediaLog.some((entry) => entry.startsWith('create-object-url:blob:fake-speaking'))).toBe(true);

  // Supply another utterance to the fixture's reused audio context.
  await page.evaluate(() => { window.LLWordsetGames.__ctx.speaking.audioContext._meterReads = 0; });
  await retry.click();
  await expect(results).toBeHidden();
  await expect(round).toHaveJSProperty('value', 0);
  await expect(imageFrame).not.toHaveClass(/is-loading/);
  await expect(promptImage).toHaveJSProperty('currentSrc', initialImageUrl);
  expect(await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().targetWordId)).toBe(target.wordId);
  await expect.poll(() => page.evaluate(() => window.__mediaRecorderLog.filter(entry => entry === 'recorder-start').length)).toBe(2);
  await expect(results).toBeVisible({ timeout: 4000 });

  const nextImageUrl = await page.evaluate(() => window.LLWordsetGames.__ctx.run.promptDeck[0].image);
  imagePending = nextImageUrl;
  await next.click();
  await expect(round).toHaveJSProperty('value', 1);
  await expect(imageFrame).toBeVisible();
  await expect(imageFrame).toHaveClass(/is-loading/);
  await expect(imageFrame).toHaveAttribute('aria-busy', 'true');
  await expect(promptImage).toBeHidden();
  await expect(promptText).toBeHidden();
  await expect(record).toBeDisabled();
  expect(await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().targetWordId)).not.toBe(target.wordId);
  const frameSize = await imageFrame.evaluate((frame) => [frame.offsetWidth, frame.offsetHeight]);
  expect(frameSize[0]).toBeGreaterThan(90);
  expect(frameSize[1]).toBeGreaterThan(90);

  await expect.poll(() => pendingImageRoute !== null).toBe(true);
  imagePending = '';
  await pendingImageRoute.fulfill(imageResponse);
  await expect(promptImage).toBeVisible();
  await expect(promptImage).toHaveJSProperty('currentSrc', nextImageUrl);
  await expect(promptImage).toHaveJSProperty('naturalWidth', 180);
  await expect(imageFrame).not.toHaveClass(/is-loading/);
  await expect(imageFrame).not.toHaveAttribute('aria-busy', 'true');
  await expect(record).toBeEnabled();
  expect(await imageFrame.evaluate((frame) => [frame.offsetWidth, frame.offsetHeight])).toEqual(frameSize);

  await page.evaluate(() => { window.LLWordsetGames.__ctx.speaking.audioContext._meterReads = 0; });
  await record.click();
  await expect(results).toBeVisible({ timeout: 4000 });
  const failedWord = await page.evaluate(() => window.LLWordsetGames.__ctx.run.promptDeck[0]);
  imageToFail = failedWord.image;
  await next.click();
  await expect(round).toHaveJSProperty('value', 2);
  await expect(imageFrame).toBeHidden();
  await expect(imageFrame).not.toHaveAttribute('aria-busy', 'true');
  await expect(promptImage).toBeHidden();
  await expect(promptText).toBeVisible();
  await expect(promptText).toHaveText(failedWord.translation);
  await expect(record).toBeEnabled();

  await closeRunPopup(page);
});

test('child speaking feedback keeps the score and correct audio without showing raw IPA', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: {
      games: {
        allowIpa: false,
        catalog: {
          'speaking-practice': { slug: 'speaking-practice', title: 'Speaking Practice' }
        },
        speakingPractice: {
          slug: 'speaking-practice',
          provider: 'hosted_api',
          targetField: 'title',
          autoStartDelayMs: 60000,
          maxRecordingMs: 1600,
          silenceWindowMs: 420,
          minSpeechMs: 120
        }
      }
    }
  });

  await page.evaluate(() => {
    const fetch = window.fetch;
    window.fetch = (url, options = {}) => {
      const action = options.body instanceof FormData ? options.body.get('action') : '';
      const transcript = 'sɛs';
      if (action === 'll_wordset_games_transcribe_speaking_attempt') {
        return Promise.resolve({ ok: true, json: async () => ({ success: true, data: { transcript } }) });
      }
      if (action === 'll_wordset_games_score_speaking_attempt') {
        return Promise.resolve({ ok: true, json: async () => ({
          success: true,
          data: {
            comparison_mode: 'recording_ipa',
            target_field: 'reference_stt',
            target_text: 'sɛʃ',
            normalized_transcript_text: transcript,
            bucket: 'close',
            score: 85,
            best_correct_audio_url: 'https://example.test/audio/reference-speaking.mp3'
          }
        }) });
      }
      return fetch(url, options);
    };
  });

  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-practice'));
  const record = page.locator('[data-ll-wordset-speaking-record]');
  await expect(record).toHaveAttribute('data-speaking-state', 'idle');
  const title = await page.evaluate(() => window.LLWordsetGames.__ctx.run.prompt.target.title);
  await record.click();
  await expect(page.locator('[data-ll-wordset-speaking-score]')).toHaveText('Similarity 85%');
  await expect(page.locator('[data-ll-wordset-speaking-transcript]')).toBeEmpty();
  await expect(page.locator('[data-ll-wordset-speaking-target]')).toHaveText(title);
  await expect(page.locator('[data-ll-wordset-speaking-play-correct]')).toBeVisible();
});

test('speaking practice releases microphone permission granted after its popup closes', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: { games: {
      catalog: { 'speaking-practice': { slug: 'speaking-practice', title: 'Speaking Practice' } },
      speakingPractice: { slug: 'speaking-practice', provider: 'hosted_api', targetField: 'title', maxLoadedWords: 5, autoStartDelayMs: 60000 }
    } }
  });
  await page.evaluate(() => {
    navigator.mediaDevices.getUserMedia = () => new Promise(resolve => {
      window.__grantDelayedMicrophone = () => resolve({
        getTracks: () => [{ stop: () => window.__mediaRecorderLog.push('late-track-stop') }]
      });
    });
  });
  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-practice'));
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'idle');
  await page.locator('[data-ll-wordset-speaking-record]').click();
  await expect.poll(() => page.evaluate(() => typeof window.__grantDelayedMicrophone)).toBe('function');
  await closeRunPopup(page);
  await page.evaluate(async () => {
    window.__grantDelayedMicrophone();
    await Promise.resolve();
    await Promise.resolve();
  });
  await expect.poll(() => page.evaluate(() => window.__mediaRecorderLog)).toContain('late-track-stop');
  expect(await page.evaluate(() => window.__mediaRecorderLog)).not.toContain('recorder-start');
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.speaking.mediaStream)).toBeNull();
});

test('speaking practice ignores recorder events from an attempt closed before stop completes', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: { games: {
      catalog: { 'speaking-practice': { slug: 'speaking-practice', title: 'Speaking Practice' } },
      speakingPractice: { slug: 'speaking-practice', provider: 'hosted_api', targetField: 'title', maxLoadedWords: 5, autoStartDelayMs: 60000, maxRecordingMs: 1500 }
    } }
  });
  await page.evaluate(() => {
    const Recorder = window.MediaRecorder;
    let count = 0;
    window.MediaRecorder = class extends Recorder {
      constructor(...args) { super(...args); this.first = ++count === 1; }
      stop() {
        if (!this.first) return super.stop();
        this.state = 'inactive';
        window.__finishOldRecording = () => {
          const event = new Event('dataavailable');
          Object.defineProperty(event, 'data', { value: new Blob(['obsolete recording']) });
          this.dispatchEvent(event);
          this.dispatchEvent(new Event('stop'));
        };
      }
    };
  });
  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-practice'));
  await page.locator('[data-ll-wordset-speaking-record]').click();
  await expect.poll(() => page.evaluate(() => typeof window.__finishOldRecording)).toBe('function');
  await closeRunPopup(page);
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-practice'));
  await page.locator('[data-ll-wordset-speaking-record]').click();
  await expect.poll(() => page.evaluate(() => window.LLWordsetGames.__ctx.speaking.mediaRecorder?.state)).toBe('recording');
  const afterLateStop = await page.evaluate(async () => {
    const state = window.LLWordsetGames.__ctx.speaking;
    const currentRecorder = state.mediaRecorder;
    window.__finishOldRecording();
    await Promise.resolve();
    await Promise.resolve();
    return {
      preservedRecorder: state.mediaRecorder === currentRecorder,
      chunks: state.audioChunks.length,
      practiceAttempt: state.practiceAttempt,
      attemptAudioUrl: state.attemptAudioUrl,
      requests: window.__speakingFetchLog.filter(entry => entry.method === 'POST').length
    };
  });
  expect(afterLateStop).toEqual({
    preservedRecorder: true, chunks: 0, practiceAttempt: null, attemptAudioUrl: '', requests: 0
  });
  await closeRunPopup(page);
});

test('speaking practice keeps one pending microphone request when manual start precedes auto start', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: { games: {
      catalog: { 'speaking-practice': { slug: 'speaking-practice', title: 'Speaking Practice' } },
      speakingPractice: { slug: 'speaking-practice', provider: 'hosted_api', targetField: 'title', maxLoadedWords: 5, autoStartDelayMs: 1000 }
    } }
  });
  await page.clock.install();
  await page.clock.pauseAt(new Date(Date.now() + 1000));
  await page.evaluate(() => {
    window.__microphoneRequests = 0;
    navigator.mediaDevices.getUserMedia = () => {
      window.__microphoneRequests += 1;
      return new Promise(() => {});
    };
  });
  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-practice'));
  await page.locator('[data-ll-wordset-speaking-record]').click();
  await page.clock.runFor(1100);
  expect(await page.evaluate(() => window.__microphoneRequests)).toBe(1);
  await closeRunPopup(page);
});

test('speaking practice revokes every retired attempt URL when retry and close happen within the cleanup delay', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: { games: {
      catalog: { 'speaking-practice': { slug: 'speaking-practice', title: 'Speaking Practice' } },
      speakingPractice: { slug: 'speaking-practice', provider: 'hosted_api', targetField: 'title', maxLoadedWords: 5, autoStartDelayMs: 60000, minSpeechMs: 100, silenceWindowMs: 400 }
    } }
  });
  await page.clock.install();
  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-practice'));
  await page.clock.pauseAt(new Date(Date.now() + 1000));
  await page.locator('[data-ll-wordset-speaking-record]').click();
  await page.clock.runFor(700);
  await expect(page.locator('[data-ll-wordset-speaking-result]')).toBeVisible();
  await page.evaluate(() => { window.LLWordsetGames.__ctx.speaking.audioContext._meterReads = 0; });
  await page.locator('[data-ll-wordset-speaking-retry]').click();
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'listening');
  await page.clock.runFor(700);
  await expect(page.locator('[data-ll-wordset-speaking-result]')).toBeVisible();
  await closeRunPopup(page);
  await page.clock.runFor(801);
  const urls = await page.evaluate(() => {
    const log = window.__mediaRecorderLog;
    return {
      created: log.filter(entry => entry.startsWith('create-object-url:')).map(entry => entry.slice('create-object-url:'.length)),
      revoked: log.filter(entry => entry.startsWith('revoke-object-url:')).map(entry => entry.slice('revoke-object-url:'.length))
    };
  });
  expect(urls.created).toHaveLength(2);
  expect(urls.revoked.sort()).toEqual(urls.created.sort());
});

test('speaking practice recovers to retry state when microphone permission is denied', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: {
      games: {
        catalog: {
          'speaking-practice': {
            slug: 'speaking-practice',
            title: 'Speaking Practice',
            description: 'Say each word and check the match.'
          }
        },
        speakingPractice: {
          slug: 'speaking-practice',
          provider: 'hosted_api',
          targetField: 'title',
          maxLoadedWords: 5,
          autoStartDelayMs: 60000,
          maxRecordingMs: 1600
        }
      }
    }
  });

  await page.evaluate(() => {
    const deniedMediaDevices = {
      getUserMedia() {
        window.__mediaRecorderLog.push('get-user-media-denied');
        const error = new Error('Permission denied by test browser');
        error.name = 'NotAllowedError';
        return Promise.reject(error);
      }
    };
    Object.defineProperty(window.navigator, 'mediaDevices', {
      configurable: true,
      value: deniedMediaDevices
    });
  });

  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('speaking-practice');
  });

  await expect(page.locator('[data-ll-wordset-speaking-stage]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'idle');

  await page.locator('[data-ll-wordset-speaking-record]').click();

  await expect.poll(async () => page.evaluate(() => window.__mediaRecorderLog.includes('get-user-media-denied'))).toBe(true);
  await expect(page.locator('[data-ll-wordset-speaking-status]')).toHaveText('Microphone access failed.');
  await expect(page.locator('[data-ll-wordset-speaking-recorder-message]')).toHaveText('Microphone access failed.');
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'retry');
  await expect(page.locator('[data-ll-wordset-speaking-result]')).toBeHidden();
  await expect.poll(async () => page.evaluate(() => window.__speakingFetchLog.filter((entry) => entry.method === 'POST').length)).toBe(0);
  await expect(page.locator('[data-ll-wordset-speaking-status]')).not.toContainText('Permission denied by test browser');

  await closeRunPopup(page);
});

test('speaking practice handles hosted transcribe failure without leaking provider text', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: {
      games: {
        catalog: {
          'speaking-practice': {
            slug: 'speaking-practice',
            title: 'Speaking Practice',
            description: 'Say each word and check the match.'
          }
        },
        speakingPractice: {
          slug: 'speaking-practice',
          provider: 'hosted_api',
          targetField: 'title',
          maxLoadedWords: 5,
          autoStartDelayMs: 60000,
          maxRecordingMs: 1600,
          silenceWindowMs: 420,
          minSpeechMs: 120
        }
      }
    }
  });

  await failSpeakingHostedAction(page, 'll_wordset_games_transcribe_speaking_attempt', {
    message: 'Provider quota exceeded: raw upstream transcription error'
  });

  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('speaking-practice');
  });

  await expect(page.locator('[data-ll-wordset-speaking-stage]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'idle');

  await page.locator('[data-ll-wordset-speaking-record]').click();

  await expect.poll(async () => page.evaluate(() => window.__mediaRecorderLog.includes('recorder-stop'))).toBe(true);
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'retry', { timeout: 6000 });
  await expect(page.locator('[data-ll-wordset-speaking-status]')).toHaveText('Transcription failed. Try again.');
  await expect(page.locator('[data-ll-wordset-speaking-status]')).not.toContainText('Provider quota exceeded');
  await expect(page.locator('[data-ll-wordset-speaking-result]')).toBeHidden();

  const postActions = await page.evaluate(() => window.__speakingFetchLog
    .filter((entry) => entry.method === 'POST')
    .map((entry) => entry.entries.find(([key]) => key === 'action')?.[1]));
  expect(postActions).toEqual([
    'll_wordset_games_transcribe_speaking_attempt'
  ]);

  const progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  expect(progressEvents.some((event) => (
    event.type === 'word_outcome'
    && event.entry
    && event.entry.payload
    && event.entry.payload.event_source === 'speaking_practice'
  ))).toBe(false);

  await closeRunPopup(page);
});

async function mountSpeakingTransportFixture(page, timeoutMs = 250, provider = 'hosted_api') {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: { games: {
      speakingRequestTimeoutMs: timeoutMs,
      catalog: { 'speaking-practice': { slug: 'speaking-practice', title: 'Speaking Practice' } },
      speakingPractice: {
        slug: 'speaking-practice', provider, targetField: 'title',
        maxLoadedWords: 5, autoStartDelayMs: 60000, maxRecordingMs: 1500,
        silenceWindowMs: 420, minSpeechMs: 120
      }
    } }
  });
  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-practice'));
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'idle');
}

async function stallSpeakingAction(page, action, phase) {
  await page.evaluate(({ action, phase }) => {
    const originalFetch = window.fetch;
    let stalled = false;
    window.__speakingStall = { hadSignal: false, aborted: false };
    window.fetch = (url, options = {}) => {
      if (stalled || options.body?.get('action') !== action) return originalFetch(url, options);
      stalled = true;
      const state = window.__speakingStall;
      state.hadSignal = !!options.signal;
      options.signal?.addEventListener('abort', () => { state.aborted = true; }, { once: true });
      const response = originalFetch(url, options);
      if (phase === 'headers') {
        return new Promise(resolve => { state.release = () => resolve(response); });
      }
      return response.then(value => ({
        ...value,
        json: () => new Promise(resolve => { state.release = () => value.json().then(resolve); })
      }));
    };
  }, { action, phase });
}

async function stallSpeakingReferenceBody(page, targetUrl = '') {
  await page.evaluate((target) => {
    const originalFetch = window.fetch;
    const samples = Float32Array.from({ length: 8000 }, (_, index) => (
      Math.sin(index * 2 * Math.PI * 255 / 16000) * 0.4
    ));
    window.AudioContext.prototype.decodeAudioData = () => Promise.resolve({
      sampleRate: 16000, numberOfChannels: 1, length: samples.length,
      getChannelData: () => samples
    });
    const state = window.__speakingReferenceStall = { requested: [], aborted: false, release: null };
    window.fetch = (url, options = {}) => {
      if (!/\/audio\/speaking-\d+\.mp3$/.test(String(url))) return originalFetch(url, options);
      state.requested.push(String(url));
      const bytes = new ArrayBuffer(8);
      if (state.release || (target && url !== target)) {
        return Promise.resolve({ ok: true, arrayBuffer: () => Promise.resolve(bytes) });
      }
      state.url = String(url);
      options.signal?.addEventListener('abort', () => { state.aborted = true; }, { once: true });
      return Promise.resolve({
        ok: true,
        arrayBuffer: () => new Promise(resolve => { state.release = () => resolve(bytes); })
      });
    };
  }, targetUrl);
}

test('Speaking matcher retries a stalled reference body and fetches that reference again', async ({ page }) => {
  await mountSpeakingTransportFixture(page, 500, 'audio_matcher');
  const targetUrl = await page.evaluate(() => window.LLWordsetGames.__ctx.run.prompt.target.speaking_best_correct_audio_url);
  await stallSpeakingReferenceBody(page, targetUrl);
  const record = page.locator('[data-ll-wordset-speaking-record]');
  await record.click();
  await expect.poll(() => page.evaluate(() => typeof window.__speakingReferenceStall.release)).toBe('function');
  await expect(record).toHaveAttribute('data-speaking-state', 'retry', { timeout: 6000 });
  await expect(page.locator('[data-ll-wordset-speaking-status]')).toHaveText('Transcription failed. Try again.');
  expect(await page.evaluate(() => window.__speakingReferenceStall.aborted)).toBe(true);
  await page.evaluate(() => { window.LLWordsetGames.__ctx.speaking.audioContext._meterReads = 0; });
  await record.click();
  await expect(page.locator('[data-ll-wordset-speaking-result]')).toBeVisible({ timeout: 6000 });
  await page.evaluate(async () => {
    window.__speakingReferenceStall.release();
    await new Promise(resolve => setTimeout(resolve, 0));
  });
  expect(await page.evaluate(() => {
    const { url, requested } = window.__speakingReferenceStall;
    return requested.filter(entry => entry === url).length;
  })).toBe(2);
  expect(await page.evaluate(() => window.__queuedProgressEvents.filter(e => e.type === 'word_outcome').length)).toBe(1);
  await closeRunPopup(page);
});

test('Speaking Stack pause aborts the old reference body and fences its success after resume', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: { games: {
      catalog: { 'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' } },
      speakingStack: {
        slug: 'speaking-stack', provider: 'audio_matcher', targetField: 'title', initialSpawnCount: 1,
        initialSpawnDelayMs: 20000, maxLoadedWords: 5, maxRecordingMs: 1500, silenceWindowMs: 420, minSpeechMs: 120
      }
    } }
  });
  await stallSpeakingReferenceBody(page);
  await expect(gameLaunchButton(page, 'speaking-stack')).toBeEnabled();
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-stack'));
  await expect.poll(() => page.evaluate(() => typeof window.__speakingReferenceStall.release)).toBe('function');
  const state = await page.evaluate(async () => {
    const game = window.LLWordsetGames;
    game.__debug.togglePause();
    const paused = game.__debug.getRunState().paused;
    game.__debug.togglePause();
    window.__speakingReferenceStall.release();
    await new Promise(resolve => setTimeout(resolve, 0));
    return {
      paused, aborted: window.__speakingReferenceStall.aborted,
      clearedCount: game.__ctx.run.clearedCount,
      oldOutcomes: window.__queuedProgressEvents.filter(e => e.type === 'word_outcome').length
    };
  });
  expect(state).toEqual({ paused: true, aborted: true, clearedCount: 0, oldOutcomes: 0 });
  await expect.poll(() => page.evaluate(() => window.LLWordsetGames.__ctx.run.clearedCount), { timeout: 6000 }).toBe(1);
  await closeRunPopup(page);
});

for (const action of ['ll_wordset_games_transcribe_speaking_attempt', 'll_wordset_games_score_speaking_attempt']) {
  for (const phase of ['headers', 'body']) {
    test(`speaking ${action.includes('transcribe') ? 'transcription' : 'scoring'} retries after stalled ${phase} without accepting late success`, async ({ page }) => {
      await mountSpeakingTransportFixture(page);
      await stallSpeakingAction(page, action, phase);
      await page.locator('[data-ll-wordset-speaking-record]').click();
      await expect.poll(() => page.evaluate(() => typeof window.__speakingStall.release)).toBe('function');
      await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'retry', { timeout: 6000 });
      await expect(page.locator('[data-ll-wordset-speaking-record]')).toBeEnabled();
      await expect(page.locator('[data-ll-wordset-speaking-status]')).toHaveText('Transcription failed. Try again.');
      expect(await page.evaluate(() => window.__speakingStall.aborted)).toBe(true);
      expect(await page.evaluate(() => window.__queuedProgressEvents.filter(e => e.type === 'word_outcome').length)).toBe(0);

      // There is no automatic replay. A newly recorded, explicit retry succeeds.
      const requestCount = await page.evaluate(() => window.__speakingFetchLog.filter(x => x.method === 'POST').length);
      expect(requestCount).toBe(action.includes('transcribe') ? 1 : 2);
      // This fixture's meter emits speech only for its first three reads.
      // Provide a second synthetic utterance for the new recording.
      await page.evaluate(() => { window.LLWordsetGames.__ctx.speaking.audioContext._meterReads = 0; });
      await page.locator('[data-ll-wordset-speaking-record]').click();
      await expect(page.locator('[data-ll-wordset-speaking-result]')).toBeVisible({ timeout: 6000 });
      await expect(page.locator('[data-ll-wordset-speaking-bucket]')).toHaveText('Correct');
      await page.evaluate(async () => {
        window.__speakingStall.release();
        await new Promise(resolve => setTimeout(resolve, 0));
      });
      expect(await page.evaluate(() => window.__queuedProgressEvents.filter(e => e.type === 'word_outcome').length)).toBe(1);
      expect(await page.evaluate(() => window.__speakingFetchLog.filter(x => x.method === 'POST').length)).toBe(requestCount + 2);
      expect(await page.evaluate(() => window.LLWordsetGames.__ctx.speaking.transportRequests.length)).toBe(0);
      await closeRunPopup(page);
    });
  }
}

test('closing Speaking aborts a pending body and fences it from a reopened run', async ({ page }) => {
  await mountSpeakingTransportFixture(page, 120000);
  await stallSpeakingAction(page, 'll_wordset_games_transcribe_speaking_attempt', 'body');
  await page.locator('[data-ll-wordset-speaking-record]').click();
  await expect.poll(() => page.evaluate(() => typeof window.__speakingStall.release)).toBe('function');
  await closeRunPopup(page);
  expect(await page.evaluate(() => window.__speakingStall.aborted)).toBe(true);
  await page.evaluate(() => window.LLWordsetGames.__debug.launch('speaking-practice'));
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'idle');
  await page.evaluate(async () => {
    window.__speakingStall.release();
    await new Promise(resolve => setTimeout(resolve, 0));
  });
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'idle');
  expect(await page.evaluate(() => window.__queuedProgressEvents.filter(e => e.type === 'word_outcome').length)).toBe(0);
  await page.locator('[data-ll-wordset-speaking-record]').click();
  await expect(page.locator('[data-ll-wordset-speaking-result]')).toBeVisible({ timeout: 6000 });
  await closeRunPopup(page);
});

test('speaking practice handles hosted score failure without leaking provider text', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    configOverrides: {
      games: {
        catalog: {
          'speaking-practice': {
            slug: 'speaking-practice',
            title: 'Speaking Practice',
            description: 'Say each word and check the match.'
          }
        },
        speakingPractice: {
          slug: 'speaking-practice',
          provider: 'hosted_api',
          targetField: 'title',
          maxLoadedWords: 5,
          autoStartDelayMs: 60000,
          maxRecordingMs: 1600,
          silenceWindowMs: 420,
          minSpeechMs: 120
        }
      }
    }
  });

  await failSpeakingHostedAction(page, 'll_wordset_games_score_speaking_attempt', {
    message: 'Provider scoring backend returned raw timeout detail'
  });

  await expect(gameLaunchButton(page, 'speaking-practice')).toBeEnabled();
  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('speaking-practice');
  });

  await expect(page.locator('[data-ll-wordset-speaking-stage]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'idle');

  await page.locator('[data-ll-wordset-speaking-record]').click();

  await expect.poll(async () => page.evaluate(() => window.__mediaRecorderLog.includes('recorder-stop'))).toBe(true);
  await expect(page.locator('[data-ll-wordset-speaking-record]')).toHaveAttribute('data-speaking-state', 'retry', { timeout: 6000 });
  await expect(page.locator('[data-ll-wordset-speaking-status]')).toHaveText('Transcription failed. Try again.');
  await expect(page.locator('[data-ll-wordset-speaking-status]')).not.toContainText('Provider scoring backend');
  await expect(page.locator('[data-ll-wordset-speaking-result]')).toBeHidden();

  const postActions = await page.evaluate(() => window.__speakingFetchLog
    .filter((entry) => entry.method === 'POST')
    .map((entry) => entry.entries.find(([key]) => key === 'action')?.[1]));
  expect(postActions).toEqual([
    'll_wordset_games_transcribe_speaking_attempt',
    'll_wordset_games_score_speaking_attempt'
  ]);

  const progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  expect(progressEvents.some((event) => (
    event.type === 'word_outcome'
    && event.entry
    && event.entry.payload
    && event.entry.payload.event_source === 'speaking_practice'
  ))).toBe(false);

  await closeRunPopup(page);
});

test('word stack fills empty columns before stacking and keeps images from overlapping across columns', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await page.setViewportSize({ width: 390, height: 844 });
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(6),
    configOverrides: {
      games: {
        catalog: {
          'speaking-stack': {
            slug: 'speaking-stack',
            title: 'Word Stack',
            description: 'Say the word before the stack gets too high.'
          }
        },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'audio_matcher',
          targetField: 'title',
          cardCount: 3,
          initialSpawnCount: 4,
          maxLoadedWords: 6,
          fallSpeed: 2600,
          preFirstAttemptFallSpeed: 2600,
          spawnGapMs: 20000,
          initialSpawnDelayMs: 20000
        }
      }
    }
  });

  await expect(gameLaunchButton(page, 'speaking-stack')).toBeEnabled();

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('speaking-stack');
  });

  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    if (!run || run.slug !== 'speaking-stack') {
      return false;
    }

    const activeCards = (run.cardSnapshot || []).filter((card) => !card.exploding && !card.removedFromStack);
    return activeCards.length === 4
      && activeCards.every((card) => Math.abs(Number(card.y || 0) - Number(card.stackTargetY || 0)) <= 2);
  });

  const stackState = await page.evaluate(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return {
      slug: run ? run.slug : '',
      activeCards: (run && Array.isArray(run.cardSnapshot))
        ? run.cardSnapshot.filter((card) => !card.exploding && !card.removedFromStack)
        : []
    };
  });

  expect(stackState.slug).toBe('speaking-stack');
  expect(stackState.activeCards).toHaveLength(4);

  const slotGroups = new Map();
  stackState.activeCards.forEach((card) => {
    expect(card.stackSlotIndex).toBeGreaterThanOrEqual(0);
    if (!slotGroups.has(card.stackSlotIndex)) {
      slotGroups.set(card.stackSlotIndex, []);
    }
    slotGroups.get(card.stackSlotIndex).push(card);
  });

  expect(slotGroups.size).toBe(3);
  expect([...slotGroups.values()].map((cards) => cards.length).sort((left, right) => left - right)).toEqual([1, 1, 2]);

  for (let index = 0; index < stackState.activeCards.length; index += 1) {
    const left = stackState.activeCards[index];
    for (let compareIndex = index + 1; compareIndex < stackState.activeCards.length; compareIndex += 1) {
      const right = stackState.activeCards[compareIndex];
      if (left.stackSlotIndex === right.stackSlotIndex) {
        const verticalGap = Math.abs(left.stackTargetY - right.stackTargetY) - ((left.height + right.height) / 2);
        expect(verticalGap).toBeGreaterThanOrEqual(8);
        expect(Math.abs(left.stackTargetX - right.stackTargetX)).toBeLessThanOrEqual(1);
        continue;
      }

      const horizontalGap = Math.abs(left.stackTargetX - right.stackTargetX) - ((left.width + right.width) / 2);
      expect(horizontalGap).toBeGreaterThanOrEqual(2);
    }
  }

  await closeRunPopup(page);
});

test('word stack uses the phone height and keeps recorder feedback below a stable board', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await page.setViewportSize({ width: 320, height: 568 });
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(6),
    configOverrides: {
      games: {
        catalog: {
          'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' }
        },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'audio_matcher',
          targetField: 'title',
          maxLoadedWords: 6,
          maxRecordingMs: 10000,
          initialSpawnDelayMs: 20000,
          spawnGapMs: 20000
        }
      }
    }
  });
  await gameLaunchButton(page, 'speaking-stack').click();
  await expect(page.locator('[data-ll-wordset-speaking-stack-stage]')).toBeVisible();

  const getLayout = () => page.evaluate(() => {
    const canvas = document.querySelector('[data-ll-wordset-game-canvas]');
    const board = canvas.parentElement;
    const rect = (selector) => document.querySelector(selector).getBoundingClientRect().toJSON();
    const boardBox = board.getBoundingClientRect().toJSON();
    const topHit = document.elementFromPoint(boardBox.left + boardBox.width / 2, boardBox.top + 4);
    return {
      board: boardBox,
      canvas: canvas.getBoundingClientRect().toJSON(),
      dock: rect('[data-ll-wordset-speaking-stack-stage]'),
      recorder: rect('[data-ll-wordset-speaking-stack-recorder]'),
      pause: rect('[data-ll-wordset-game-pause-toggle]'),
      topIsPlayable: topHit === canvas,
      layerSharesBoard: board.contains(document.querySelector('[data-ll-wordset-speaking-stack-blast-targets]')),
      status: rect('[data-ll-wordset-speaking-stack-status]')
    };
  });

  for (const viewport of [{ width: 320, height: 568 }, { width: 390, height: 844 }]) {
    await page.setViewportSize(viewport);
    await expect.poll(async () => (await getLayout()).board.height).toBeGreaterThan(viewport.height - 120);
    await expect.poll(async () => {
      const { board, canvas } = await getLayout();
      return Math.abs(board.height - canvas.height);
    }).toBeLessThanOrEqual(1);
    const before = await getLayout();
    expect(before.topIsPlayable).toBe(true);
    expect(before.layerSharesBoard).toBe(true);
    expect(before.dock.top).toBeGreaterThanOrEqual(before.board.bottom);
    expect(before.pause.top).toBeGreaterThanOrEqual(before.board.bottom);
    expect(before.pause.width).toBeGreaterThanOrEqual(44);
    expect(before.pause.height).toBeGreaterThanOrEqual(44);
    expect(before.status.height).toBeLessThanOrEqual(1);
    expect(before.dock.bottom).toBeLessThanOrEqual(viewport.height);
    await expect(page.locator('[data-ll-wordset-game-replay-audio]')).toBeHidden();

    await page.evaluate(() => {
      const transcriptRow = document.querySelector('[data-ll-wordset-speaking-stack-heard-row]');
      const transcript = document.querySelector('[data-ll-wordset-speaking-stack-heard]');
      const notice = document.querySelector('[data-ll-wordset-speaking-stack-recorder-message]');
      document.querySelector('[data-ll-wordset-speaking-stack-recorder]').dataset.speakingStackRecorderState = 'processing';
      transcript.textContent = 'Kındır Vıl Çwel '.repeat(12);
      transcriptRow.hidden = false;
      notice.hidden = true;
      document.querySelector('[data-ll-wordset-speaking-stack-blast]').hidden = false;
    });
    const withTranscript = await getLayout();
    expect(withTranscript.board).toEqual(before.board);
    expect(withTranscript.dock).toEqual(before.dock);
    expect(withTranscript.recorder).toEqual(before.recorder);
    expect(withTranscript.pause).toEqual(before.pause);
    await expect(page.locator('[data-ll-wordset-speaking-stack-heard-row]')).toBeVisible();

    await page.locator('[data-ll-wordset-speaking-stack-recorder-message]').evaluate((notice) => {
      notice.textContent = 'Check microphone permissions before restarting the microphone. '.repeat(6);
      notice.hidden = false;
    });
    await expect(page.locator('[data-ll-wordset-speaking-stack-heard-row]')).toBeHidden();
    const withError = await getLayout();
    expect(withError.board).toEqual(before.board);
    expect(withError.dock).toEqual(before.dock);
  }
  await closeRunPopup(page);
});

test('word stack fits readable, closely spaced pictures to laptop and phone shapes with the same capacity and fall time', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.clock.install();
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(18).map((word, index) => ({
      ...word, image: buildSvgImage(180, 180, `hsl(${index * 20}, 65%, 45%)`)
    })),
    configOverrides: {
      games: {
        catalog: { 'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' } },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'audio_matcher',
          targetField: 'title',
          maxLoadedWords: 18,
          maxRecordingMs: 60000,
          finalSilenceMs: 60000
        }
      }
    }
  });
  await mockWordStackAttempts(page);
  await gameLaunchButton(page, 'speaking-stack').click();
  await expect(page.locator('[data-ll-wordset-speaking-stack-stage]')).toBeVisible();

  const readBoard = () => page.evaluate(() => {
    const ctx = window.LLWordsetGames.__ctx;
    const run = ctx.run;
    const { width, height, spawnedWordCount, ended } = run;
    const canvas = ctx.canvas.getBoundingClientRect();
    return {
      width, height, spawnedWordCount, ended,
      cards: run.cards.map((card) => ({
        id: card.word.id,
        column: card.stackSlotIndex,
        centerX: card.stackTargetX * canvas.width / width,
        displayedWidth: card.width * canvas.width / width,
        displayedHeight: card.height * canvas.height / height,
        targetTop: card.stackTargetY - card.height / 2,
        landed: card.y >= card.stackTargetY - 0.5,
        secondsToBottom: (height - 34 - 14) / (card.speed / card.stackFallSpeedFactor)
      }))
    };
  });

  const portrait = await readBoard();
  expect(portrait.cards).toHaveLength(3);
  expect(portrait.cards.every((card) => !card.landed)).toBe(true);
  await page.setViewportSize({ width: 844, height: 390 });
  await expect.poll(async () => (await readBoard()).height).toBeLessThan(portrait.height);
  const landscape = await readBoard();
  expect(landscape.cards.every((card) => !card.landed)).toBe(true);
  expect(landscape.cards[0].secondsToBottom).toBeCloseTo(portrait.cards[0].secondsToBottom, 3);

  // Run the scheduled spawns while skipping duplicate falling frames between them.
  for (let tick = 0; tick < 16 && (await readBoard()).spawnedWordCount < 12; tick += 1) {
    await page.clock.fastForward(6000);
  }
  // Hold the next scheduled word while the browser physically rotates and lays out each board.
  await page.clock.pauseAt(new Date(await page.evaluate(() => Date.now()) + 250));
  const ids = (await readBoard()).cards.map(card => card.id).sort((a, b) => a - b);
  expect(new Set(ids).size).toBe(12);
  for (const { viewport, columns, minPicture } of [
    { viewport: { width: 1366, height: 940 }, columns: 4, minPicture: 160 },
    { viewport: { width: 390, height: 844 }, columns: 3, minPicture: 75 },
    { viewport: { width: 844, height: 390 }, columns: 6, minPicture: 66 },
    { viewport: { width: 1366, height: 768 }, columns: 6, minPicture: 150 }
  ]) {
    const oldHeight = (await readBoard()).height;
    await page.setViewportSize(viewport);
    await expect.poll(async () => {
      await page.clock.runFor(50);
      return (await readBoard()).height;
    }).not.toBe(oldHeight);
    const { cards, ended, spawnedWordCount } = await readBoard();
    expect(spawnedWordCount).toBe(12);
    expect(ended).toBe(false);
    expect(cards.map(card => card.id).sort((a, b) => a - b)).toEqual(ids);
    expect(cards.every((card) => card.targetTop > 14)).toBe(true);
    const byColumn = new Map();
    for (const card of cards) {
      if (!byColumn.has(card.column)) byColumn.set(card.column, []);
      byColumn.get(card.column).push(card);
      expect(Math.min(card.displayedHeight, card.displayedWidth)).toBeGreaterThanOrEqual(minPicture);
      expect(card.secondsToBottom).toBeCloseTo(portrait.cards[0].secondsToBottom, 3);
    }
    expect(byColumn.size).toBe(columns);
    expect([...byColumn.values()].every(group => group.length === 12 / columns)).toBe(true);
    const neighbors = [...byColumn.values()].map(group => group[0]).sort((a, b) => a.centerX - b.centerX);
    neighbors.slice(1).forEach((card, i) => {
      const edgeGap = card.centerX - neighbors[i].centerX - (card.displayedWidth + neighbors[i].displayedWidth) / 2;
      expect(edgeGap).toBeGreaterThanOrEqual(1);
      expect(edgeGap).toBeLessThan(card.displayedWidth * 0.65);
    });
  }
  await page.clock.fastForward(6000);
  const overflow = await readBoard();
  expect(overflow.spawnedWordCount).toBe(13);
  expect(overflow.ended).toBe(false);
  // Even if the next spawn timer fires before the falling card gets another full frame,
  // no fourteenth picture can occupy the same danger slot.
  await page.clock.fastForward(6000);
  expect(await readBoard()).toMatchObject({ spawnedWordCount: 13, ended: false });
  await page.clock.runFor(3500);
  const result = await readBoard();
  expect(result.spawnedWordCount).toBe(13);
  expect(result.ended).toBe(true);
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('The stack reached the top');
});

test('word stack starts with a much slower fall speed before the first transcription attempt', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(6),
    configOverrides: {
      games: {
        catalog: {
          'speaking-stack': {
            slug: 'speaking-stack',
            title: 'Word Stack',
            description: 'Say the word before the stack gets too high.'
          }
        },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'audio_matcher',
          targetField: 'title',
          cardCount: 3,
          initialSpawnCount: 3,
          maxLoadedWords: 6,
          fallSpeed: 240,
          preFirstAttemptFallSpeed: 52,
          spawnGapMs: 20000,
          initialSpawnDelayMs: 20000
        }
      }
    }
  });

  await expect(gameLaunchButton(page, 'speaking-stack')).toBeEnabled();

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('speaking-stack');
  });

  const stackState = await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    if (!run || run.slug !== 'speaking-stack') {
      return null;
    }

    const activeCards = (run.cardSnapshot || []).filter((card) => !card.exploding && !card.removedFromStack);
    return activeCards.length === 3 ? { cards: activeCards, height: window.LLWordsetGames.__ctx.run.height } : null;
  });

  const { cards: activeCards, height } = await stackState.jsonValue();
  expect(activeCards).toHaveLength(3);
  const normalizedSpeeds = activeCards.map((card) => card.speed * 600 / (height - 34 - 14));
  expect(normalizedSpeeds.every((speed) => speed >= 45 && speed <= 60)).toBe(true);

  await closeRunPopup(page);
});

async function mockWordStackAttempts(page, transcribeDelayMs = 0) {
  await page.evaluate((delayMs) => {
    window.__wordStackSpeech = false;
    window.AudioContext.prototype.createAnalyser = () => ({
      fftSize: 2048,
      getByteTimeDomainData(buffer) {
        buffer.fill(window.__wordStackSpeech ? 155 : 128);
      }
    });
    const fetch = window.fetch;
    window.fetch = (url, options = {}) => {
      const data = options.body;
      const action = data instanceof FormData ? data.get('action') : '';
      if (delayMs && action === 'll_wordset_games_transcribe_speaking_attempt') {
        return new Promise((resolve) => window.setTimeout(resolve, delayMs)).then(() => fetch(url, options));
      }
      if (action !== 'll_wordset_games_match_speaking_attempt') {
        return fetch(url, options);
      }
      const ids = data.getAll('word_ids[]').map(Number);
      const score = window.__wordStackBucket === 'right' ? 100 : 85;
      const response = window.__wordStackMatchResponder
        ? window.__wordStackMatchResponder(ids)
        : { matched: true, word_id: ids[0], bucket: window.__wordStackBucket, score };
      return Promise.resolve({
        ok: true,
        json: () => Promise.resolve({
          success: true,
          data: response
        })
      });
    };
  }, transcribeDelayMs);
}

async function speakMockWordStackAttempt(page, bucket, { speechMs = 300, responseMs = 850 } = {}) {
  await page.evaluate((nextBucket) => {
    window.__wordStackBucket = nextBucket;
    window.__wordStackSpeech = true;
  }, bucket);
  await page.clock.runFor(speechMs);
  await page.evaluate(() => { window.__wordStackSpeech = false; });
  await page.clock.runFor(responseMs);
}

async function recordWordStackCelebrations(page) {
  await page.evaluate(() => {
    window.__wordStackCelebrations = 0;
    new MutationObserver((records) => {
      for (const { addedNodes } of records) {
        for (const node of addedNodes) {
          if (node.matches?.('[data-ll-wordset-game-confetti]')) window.__wordStackCelebrations += 1;
        }
      }
    }).observe(document.body, { childList: true, subtree: true });
  });
}

test('word stack keeps the screen awake only during a visible active round', async ({ page }) => {
  await page.clock.install();
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    audioLoadDelayMs: 0,
    promptAudioDurationSeconds: 0.1,
    configOverrides: {
      games: {
        catalog: { 'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' } },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'hosted_api',
          targetField: 'title',
          initialSpawnCount: 5,
          maxLoadedWords: 5,
          silenceWindowMs: 400,
          finalSilenceMs: 60000
        }
      }
    }
  });
  await mockWordStackAttempts(page);
  await page.evaluate(() => {
    let visible = true;
    let deferRequest = false;
    let resolveRequest;
    const requests = [];
    const locks = [];
    const acquire = () => {
      const lock = new EventTarget();
      lock.released = false;
      lock.release = async () => {
        lock.released = true;
        lock.dispatchEvent(new Event('release'));
      };
      locks.push(lock);
      return lock;
    };
    Object.defineProperties(document, {
      visibilityState: { configurable: true, get: () => visible ? 'visible' : 'hidden' },
      hidden: { configurable: true, get: () => !visible }
    });
    Object.defineProperty(navigator, 'wakeLock', {
      configurable: true,
      value: {
        async request(type) {
          requests.push(type);
          if (!deferRequest) return acquire();
          deferRequest = false;
          return new Promise((resolve) => { resolveRequest = () => resolve(acquire()); });
        }
      }
    });
    window.__stackWakeTest = {
      state: () => ({
        requests,
        held: locks.filter((lock) => !lock.released).length,
        released: locks.filter((lock) => lock.released).length
      }),
      setVisible(next) {
        visible = next;
        document.dispatchEvent(new Event('visibilitychange'));
      },
      defer() { deferRequest = true; },
      resolve() { resolveRequest(); }
    };
    window.__wordStackMatchResponder = (ids) => ({
      matched: true,
      matches: ids.map((word_id) => ({ matched: true, word_id, bucket: 'right', score: 100 }))
    });
  });

  const checkLocks = (count, held, released) => expect.poll(() => page.evaluate(() => window.__stackWakeTest.state()))
    .toEqual({ requests: Array(count).fill('screen'), held, released });
  const setVisible = (visible) => page.evaluate((next) => window.__stackWakeTest.setVisible(next), visible);
  const replay = page.locator('[data-ll-wordset-game-replay]');

  await gameLaunchButton(page, 'speaking-stack').click();
  await checkLocks(1, 1, 0);
  await page.locator('[data-ll-wordset-game-pause-toggle]').click();
  await checkLocks(1, 0, 1);
  await setVisible(false);
  await setVisible(true);
  await checkLocks(1, 0, 1);
  await replay.click();
  await checkLocks(2, 1, 1);

  await setVisible(false);
  await checkLocks(2, 0, 2);
  await setVisible(true);
  await checkLocks(3, 1, 2);

  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true })));
  await checkLocks(3, 0, 3);
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
  await checkLocks(4, 1, 3);

  await page.clock.runFor(2300);
  await speakMockWordStackAttempt(page, 'right');
  await page.clock.runFor(1500);
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('You cleared the stack');
  await checkLocks(4, 0, 4);

  await page.evaluate(() => window.__stackWakeTest.defer());
  await replay.click();
  await checkLocks(5, 0, 4);
  await closeRunPopup(page);
  await page.evaluate(() => window.__stackWakeTest.resolve());
  await checkLocks(5, 0, 5);

  await page.evaluate(() => Object.defineProperty(navigator, 'wakeLock', { value: undefined }));
  await gameLaunchButton(page, 'speaking-stack').click();
  await expect(page.locator('[data-ll-wordset-speaking-stack-stage]')).toBeVisible();
  await checkLocks(5, 0, 5);
});

test('word stack picks up the pace for quick spoken rights without counting provider latency', async ({ page }) => {
  const fallSpeed = 200;
  const spawnGapMs = 5000;
  const transcribeDelayMs = 1700;
  await page.clock.install();
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(20),
    audioLoadDelayMs: 0,
    promptAudioDurationSeconds: 0.1,
    configOverrides: {
      games: {
        catalog: {
          'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' }
        },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'hosted_api',
          targetField: 'title',
          cardCount: 4,
          initialSpawnCount: 6,
          maxLoadedWords: 20,
          spawnGapMs,
          initialSpawnDelayMs: 6000,
          fallSpeed,
          preFirstAttemptFallSpeed: 100,
          maxRecordingMs: 60000,
          silenceWindowMs: 400,
          finalSilenceMs: 60000
        }
      }
    }
  });
  await mockWordStackAttempts(page, transcribeDelayMs);
  await gameLaunchButton(page, 'speaking-stack').click();
  await expect(page.locator('[data-ll-wordset-speaking-stack-stage]')).toBeVisible();

  const readPace = () => page.evaluate(() => {
    const run = window.LLWordsetGames.__ctx.run;
    const active = run.cards.filter((card) => !card.exploding && !card.removedFromStack);
    return {
      clears: run.clearedCount,
      spokenRights: run.spokenCorrectCount,
      speed: active.length ? Math.round((active[0].speed / active[0].stackFallSpeedFactor) * 600 / (run.height - 34 - 14)) : null,
      visible: active.some((card) => card.y + card.height / 2 > 0),
      spawned: run.spawnedWordCount,
      spawnGap: run.nextSpawnAt - run.lastSpawnedAt,
      transcription: run.lastTranscribeDurationMs,
      pipelineMs: run.lastRecordingDurationMs + run.lastTranscribeDurationMs + run.lastCorrectAudioDurationMs
    };
  });
  const waitUntilVisible = async () => {
    for (let tick = 0; tick < 25 && !(await readPace()).visible; tick += 1) {
      await page.clock.runFor(250);
    }
    expect((await readPace()).visible).toBe(true);
  };
  const speak = async (bucket = 'right') => {
    await waitUntilVisible();
    await speakMockWordStackAttempt(page, bucket, { responseMs: 850 + transcribeDelayMs });
    await waitUntilVisible();
  };

  expect((await readPace()).speed).toBe(100);
  await page.clock.runFor(2800);
  await speak();
  expect(await readPace()).toMatchObject({ spokenRights: 1, speed: fallSpeed });
  expect((await readPace()).transcription).toBeGreaterThanOrEqual(transcribeDelayMs);

  for (let quickRight = 1; quickRight <= 7; quickRight += 1) {
    await speak();
    const pace = await readPace();
    expect(pace.spokenRights).toBe(quickRight + 1);
    expect(pace.speed).toBe(Math.round(fallSpeed * (1 + Math.min(2, Math.floor(quickRight / 3)) / 10)));
  }

  const beforeSpawn = await readPace();
  // Let the next box spawn naturally to inspect the faster scheduling window.
  for (let tick = 0; tick < 6 && (await readPace()).spawned === beforeSpawn.spawned; tick += 1) {
    await page.clock.runFor(1000);
  }
  const afterSpawn = await readPace();
  expect(afterSpawn.spawned).toBeGreaterThan(beforeSpawn.spawned);
  expect(afterSpawn.spawnGap).toBeLessThan(spawnGapMs);
  expect(afterSpawn.spawnGap).toBeGreaterThanOrEqual(afterSpawn.pipelineMs);

  await page.clock.runFor(2400);
  await speak();
  expect(await readPace()).toMatchObject({ spokenRights: 9, speed: 220 });
  await speak('close');
  expect(await readPace()).toMatchObject({ clears: 10, spokenRights: 9, speed: fallSpeed });
  await closeRunPopup(page);
});

test('word stack clears distinct matches in one utterance and plays the final references before ending', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await page.clock.install();
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(5),
    audioLoadDelayMs: 0,
    promptAudioDurationSeconds: 0.8,
    configOverrides: {
      games: {
        catalog: {
          'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' }
        },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'hosted_api',
          targetField: 'title',
          initialSpawnCount: 5,
          maxLoadedWords: 5,
          fallSpeed: 100,
          preFirstAttemptFallSpeed: 100,
          maxRecordingMs: 60000,
          silenceWindowMs: 400,
          finalSilenceMs: 60000
        }
      }
    }
  });
  await mockWordStackAttempts(page);
  await recordWordStackCelebrations(page);
  await page.evaluate(() => {
    const match = (word_id) => ({ word_id, bucket: 'right', score: 100 });
    window.__wordStackMatchResponder = (ids) => {
      const [first, second] = ids.map(match);
      const matches = ids.length === 5
        ? [first, first, match(999999), second]
        : ids.length === 3 ? [first, { ...second, bucket: 'wrong' }] : [first, second];
      return {
        ...first,
        matched: true,
        score: 85,
        display_target_text: 'Mase',
        display_transcript_text: 'Mase çele Dik',
        matches
      };
    };
  });
  await gameLaunchButton(page, 'speaking-stack').click();
  await expect(page.locator('[data-ll-wordset-speaking-stack-stage]')).toBeVisible();

  const state = () => page.evaluate(() => {
    const { run, speaking } = window.LLWordsetGames.__ctx;
    return {
      activeIds: run.cards.filter((card) => !card.exploding && !card.removedFromStack).map((card) => Number(card.word.id)),
      visible: run.visibleTargetSince !== null,
      ended: run.ended,
      transcribing: !!speaking.transcribing,
      quickRights: run.quickRightCount,
      spokenRights: run.spokenCorrectCount,
      outcomes: window.__queuedProgressEvents.filter((event) =>
        event.type === 'word_outcome' && event.entry.payload.event_source === 'speaking_stack'
      ).map((event) => Number(event.entry.word.id)),
      clips: window.__audioEventLog.filter((event) => event.startsWith('prompt:speaking-') && event.endsWith('.mp3')),
      finishedClips: window.__audioEventLog.filter((event) => event.startsWith('prompt:speaking-') && event.endsWith('.mp3-ended'))
    };
  });
  for (let tick = 0; tick < 20 && !(await state()).visible; tick += 1) {
    await page.clock.runFor(250);
  }
  const initial = await state();
  expect(initial.visible).toBe(true);
  expect(initial.activeIds).toHaveLength(5);
  await page.evaluate(() => { window.LLWordsetGames.__ctx.run.spokenCorrectCount = 9; });

  const [first, second, third, fourth, fifth] = initial.activeIds;
  const clip = (id) => `prompt:speaking-${id}.mp3`;
  await speakMockWordStackAttempt(page, 'right');
  expect(await state()).toMatchObject({
    activeIds: [third, fourth, fifth],
    outcomes: [first, second],
    spokenRights: 11,
    transcribing: true,
    clips: [clip(first)]
  });
  const heard = page.locator('[data-ll-wordset-speaking-stack-heard]');
  await expect(heard).toHaveText('Mase çele Dik');
  await expect(heard.locator('.ll-wordset-speaking-stage__diff-fragment')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-speaking-stack-blast-count]')).toHaveText('1');

  await page.clock.runFor(2000);
  expect(await state()).toMatchObject({ quickRights: 1, transcribing: false, clips: [clip(first), clip(second)] });

  await speakMockWordStackAttempt(page, 'right');
  expect(await state()).toMatchObject({ activeIds: [fourth, fifth], outcomes: [first, second, third] });
  await page.clock.runFor(1200);

  await speakMockWordStackAttempt(page, 'right');
  expect(await state()).toMatchObject({
    activeIds: [],
    outcomes: initial.activeIds,
    clips: [clip(first), clip(second), clip(third), clip(fourth)],
    finishedClips: [first, second, third].map((id) => `${clip(id)}-ended`),
    transcribing: true,
    ended: false
  });
  for (let tick = 0; tick < 12 && !(await state()).clips.includes(clip(fifth)); tick += 1) {
    await page.clock.runFor(80);
  }
  expect(await state()).toMatchObject({
    ended: false,
    clips: initial.activeIds.map(clip),
    finishedClips: [first, second, third, fourth].map((id) => `${clip(id)}-ended`)
  });
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeHidden();
  expect(await page.evaluate(() => window.__wordStackCelebrations)).toBe(0);
  await page.clock.runFor(1000);
  expect(await state()).toMatchObject({
    ended: true,
    clips: initial.activeIds.map(clip),
    finishedClips: initial.activeIds.map((id) => `${clip(id)}-ended`)
  });
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('You cleared the stack');
  const confetti = page.locator('[data-ll-wordset-game-confetti]');
  await expect(confetti).toHaveCount(1);
  await expect(confetti).toHaveAttribute('aria-hidden', 'true');
  await page.clock.runFor(2500);
  await expect(confetti).toHaveCount(0);
  expect(await page.evaluate(() => window.__wordStackCelebrations)).toBe(1);
});

test('word stack shows the expected spelling beside heard Close matches on a phone', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 640 });
  await page.clock.install();
  const words = buildSpeakingStackWords(5);
  const [cir, pel, xabatkar, sir, mase] = words.map((word, index) => {
    word.title = ['Çır', 'Pel', 'Xabatkar', 'Sir', 'Mase'][index];
    return word.id;
  });
  await mountGamesPage(page, {
    isLoggedIn: true,
    words,
    audioLoadDelayMs: 0,
    promptAudioDurationSeconds: 0.8,
    configOverrides: {
      games: {
        catalog: { 'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' } },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'hosted_api',
          targetField: 'title',
          initialSpawnCount: 5,
          maxLoadedWords: 5,
          maxRecordingMs: 60000,
          silenceWindowMs: 400,
          finalSilenceMs: 60000
        }
      }
    }
  });
  await mockWordStackAttempts(page);
  const response = (payload) => page.evaluate((value) => {
    window.__wordStackMatchResponder = () => value;
  }, payload);
  const match = (word_id, display_transcript_text, bucket = 'close') => ({
    word_id, display_transcript_text, bucket, matched: true, score: bucket === 'right' ? 100 : 96.67
  });
  const heard = page.locator('[data-ll-wordset-speaking-stack-heard]');
  const correction = page.locator('[data-ll-wordset-speaking-stack-correction]');
  const spelling = correction.locator('[data-ll-wordset-speaking-stack-correct-spelling]');

  await gameLaunchButton(page, 'speaking-stack').click();
  const stage = page.locator('[data-ll-wordset-speaking-stack-stage]');
  await expect(stage).toBeVisible();
  await page.clock.runFor(2300);
  await expect(correction).toBeHidden();
  await response(match(cir, 'Çer'));
  await speakMockWordStackAttempt(page, 'close');
  await expect(heard).toHaveText('Çer');
  await expect(heard.locator('.ll-wordset-speaking-stage__diff-fragment--heard')).toHaveText('e');
  await expect(correction.getByText('Expected', { exact: true })).toBeVisible();
  await expect(spelling).toHaveText('Çır');
  await expect(spelling.locator('.ll-wordset-speaking-stage__diff-fragment--target')).toHaveText('ı');
  const [heardBounds, correctionBounds, stageBounds] = await Promise.all([
    heard.boundingBox(), correction.boundingBox(), stage.boundingBox()
  ]);
  expect(heardBounds.x + heardBounds.width).toBeLessThan(correctionBounds.x);
  expect(correctionBounds.x + correctionBounds.width).toBeLessThanOrEqual(stageBounds.x + stageBounds.width);

  await page.clock.runFor(1100);
  await response({
    ...match(pel, 'Pıl'),
    display_transcript_text: 'Sir Pıl Xâbâtqar',
    matches: [
      match(sir, 'Sir', 'right'),
      match(pel, 'Pıl'),
      match(cir, 'Çar'),
      match(xabatkar, 'Xâbâtqar')
    ]
  });
  await speakMockWordStackAttempt(page, 'close');
  await expect(heard).toHaveText('Sir Pıl Xâbâtqar');
  await expect(spelling.locator('bdi')).toHaveText(['Pel', 'Xabatkar']);

  await page.clock.runFor(2800);
  await response(match(mase, 'mase'));
  await speakMockWordStackAttempt(page, 'close');
  await expect(heard).toHaveText('mase');
  await expect(correction).toBeHidden();
});

test('word stack restores match audio after pausing and resuming', async ({ page }) => {
  await page.clock.install();
  const words = buildSpeakingStackWords(5);
  const failedWord = words[0];
  await mountGamesPage(page, {
    isLoggedIn: true,
    words,
    audioLoadDelayMs: 0,
    promptAudioDurationSeconds: 1.6,
    configOverrides: {
      games: {
        catalog: { 'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' } },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'hosted_api',
          targetField: 'title',
          initialSpawnCount: 5,
          maxLoadedWords: 5,
          fallSpeed: 100,
          preFirstAttemptFallSpeed: 100,
          maxRecordingMs: 60000,
          silenceWindowMs: 400,
          finalSilenceMs: 60000
        }
      }
    }
  });
  await mockWordStackAttempts(page);
  await page.evaluate(({ id, source }) => {
    const queueReady = window.Audio.prototype._queueReady;
    let holdPreload = true;
    window.Audio.prototype._queueReady = function () {
      if (!holdPreload || this.src !== source) {
        queueReady.call(this);
      }
    };
    window.__failSpeakingPreload = () => {
      holdPreload = false;
      const resource = window.LLWordsetGames.__ctx.audioPreloadCache[source];
      const wasLoading = resource.status === 'loading';
      resource.audio.dispatchEvent(new Event('error'));
      return { wasLoading, status: resource.status };
    };
    window.__wordStackMatchResponder = () => ({ matched: true, word_id: id, bucket: 'right', score: 100 });
  }, { id: failedWord.id, source: failedWord.speaking_best_correct_audio_url });

  const pause = page.locator('[data-ll-wordset-game-pause-toggle]');
  const resume = page.locator('[data-ll-wordset-game-replay]');
  const clip = (id) => `prompt:speaking-${id}.mp3`;
  const state = () => page.evaluate(() => {
    const { run, speaking } = window.LLWordsetGames.__ctx;
    return {
      activeIds: run.cards.filter((card) => !card.exploding && !card.removedFromStack).map((card) => Number(card.word.id)),
      cleared: run.clearedCount,
      listening: speaking.mediaRecorder?.state === 'recording',
      clips: window.__audioEventLog.filter((event) => event.startsWith('prompt:speaking-') && event.endsWith('.mp3')),
      finishedClips: window.__audioEventLog.filter((event) => event.startsWith('prompt:speaking-') && event.endsWith('.mp3-ended'))
    };
  });

  await gameLaunchButton(page, 'speaking-stack').click();
  await expect(page.locator('[data-ll-wordset-speaking-stack-stage]')).toBeVisible();
  await pause.click();
  expect(await page.evaluate(() => window.__failSpeakingPreload())).toEqual({ wasLoading: true, status: 'error' });
  await resume.click();
  await page.clock.runFor(2300);
  await speakMockWordStackAttempt(page, 'right');
  await page.clock.runFor(1800);
  expect(await state()).toMatchObject({
    cleared: 1,
    listening: true,
    finishedClips: [`${clip(failedWord.id)}-ended`]
  });

  const [first, second] = (await state()).activeIds;
  await page.evaluate(() => {
    window.__wordStackMatchResponder = (ids) => ({
      matched: true,
      matches: ids.slice(0, 2).map((word_id) => ({ matched: true, word_id, bucket: 'right', score: 100 }))
    });
  });
  await speakMockWordStackAttempt(page, 'right');
  expect(await state()).toMatchObject({ cleared: 3, clips: [clip(failedWord.id), clip(first)] });
  await pause.click();
  await page.clock.runFor(3800);
  expect(await state()).toMatchObject({ listening: false, finishedClips: [`${clip(failedWord.id)}-ended`] });

  await resume.click();
  await page.clock.runFor(400);
  expect(await state()).toMatchObject({ listening: false });
  await page.clock.runFor(3400);
  expect(await state()).toMatchObject({
    cleared: 3,
    listening: true,
    finishedClips: [failedWord.id, first, second].map((id) => `${clip(id)}-ended`)
  });
});

for (const exitDuringPlayback of [false, true]) {
  test(exitDuringPlayback
    ? 'word stack exit during the final reference cancels the pending win'
    : 'word stack waits for the last single reference to end and respects reduced motion', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: exitDuringPlayback ? 'no-preference' : 'reduce' });
    await page.clock.install();
    await mountGamesPage(page, {
      isLoggedIn: true,
      words: buildSpeakingStackWords(5),
      audioLoadDelayMs: 0,
      promptAudioDurationSeconds: 2,
      configOverrides: {
        games: {
          catalog: { 'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' } },
          speakingStack: {
            slug: 'speaking-stack',
            provider: 'hosted_api',
            targetField: 'title',
            initialSpawnCount: 5,
            maxLoadedWords: 5,
            fallSpeed: 100,
            preFirstAttemptFallSpeed: 100,
            maxRecordingMs: 60000,
            silenceWindowMs: 400,
            finalSilenceMs: 60000
          }
        }
      }
    });
    await mockWordStackAttempts(page);
    await recordWordStackCelebrations(page);
    await page.evaluate(() => {
      window.__wordStackMatchResponder = (ids) => ({
        matched: true,
        matches: (ids.length > 1 ? ids.slice(0, -1) : ids).map((word_id) => ({
          word_id, matched: true, bucket: 'right', score: 100
        }))
      });
    });
    const overlay = page.locator('[data-ll-wordset-game-overlay]');
    const audioEvents = () => page.evaluate(() => window.__audioEventLog);
    await gameLaunchButton(page, 'speaking-stack').click();
    await expect(page.locator('[data-ll-wordset-speaking-stack-stage]')).toBeVisible();
    await page.clock.runFor(2500);
    await speakMockWordStackAttempt(page, 'right');
    await page.clock.runFor(8500);

    const activeIds = await page.evaluate(() => window.LLWordsetGames.__ctx.run.cards
      .filter((card) => !card.exploding && !card.removedFromStack).map((card) => Number(card.word.id)));
    expect(activeIds).toHaveLength(1);
    const lastFile = `speaking-${activeIds[0]}.mp3`;
    const lastClip = `prompt:${lastFile}`;
    await page.evaluate((filename) => { window.__audioCompletionDelayByFile = { [filename]: 2000 }; }, lastFile);
    await speakMockWordStackAttempt(page, 'right');
    await page.clock.runFor(650);
    expect(await audioEvents()).toContain(lastClip);
    expect(await audioEvents()).not.toContain(`${lastClip}-ended`);
    await expect(overlay).toBeHidden();
    expect(await page.evaluate(() => window.__wordStackCelebrations)).toBe(0);

    if (exitDuringPlayback) {
      await closeRunPopup(page);
      await page.clock.runFor(4500);
      expect(await audioEvents()).not.toContain(`${lastClip}-ended`);
      await expect(overlay).toBeHidden();
      expect(await page.evaluate(() => window.__wordStackCelebrations)).toBe(0);
      return;
    }

    // The clip's metadata says two seconds, but playback takes longer in this fixture.
    await page.clock.runFor(2000);
    expect(await audioEvents()).not.toContain(`${lastClip}-ended`);
    await expect(overlay).toBeHidden();
    await page.clock.runFor(2000);
    expect(await audioEvents()).toContain(`${lastClip}-ended`);
    await expect(overlay).toBeVisible();
    await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('You cleared the stack');
    expect(await page.evaluate(() => window.__wordStackCelebrations)).toBe(0);
  });
}

test('word stack immediately refills with two cards after the first full clear and three thereafter', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 844 });
  await page.clock.install();
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpeakingStackWords(13),
    audioLoadDelayMs: 0,
    promptAudioDurationSeconds: 1.2,
    configOverrides: {
      games: {
        catalog: {
          'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' }
        },
        speakingStack: {
          slug: 'speaking-stack',
          provider: 'hosted_api',
          targetField: 'title',
          initialSpawnCount: 3,
          maxLoadedWords: 13,
          spawnGapMs: 14000,
          initialSpawnDelayMs: 14000,
          fallSpeed: 300,
          preFirstAttemptFallSpeed: 300,
          maxRecordingMs: 60000,
          silenceWindowMs: 400
        }
      }
    }
  });
  await mockWordStackAttempts(page);
  const stackState = () => page.evaluate(() => {
    const { run, speaking, feedbackPlaying } = window.LLWordsetGames.__ctx;
    const active = run.cards.filter((card) => !card.exploding && !card.removedFromStack);
    return {
      width: run.width,
      activeIds: active.map((card) => card.word.id),
      visibleIds: active.filter((card) => card.y >= card.height / 2).map((card) => card.word.id),
      overlapping: active.some((card, index) => active.slice(index + 1).some((other) =>
        Math.abs(card.x - other.x) < (card.width + other.width) / 2
        && Math.abs(card.y - other.y) < (card.height + other.height) / 2)),
      queuedIds: run.wordQueue.map((word) => word.id),
      cleared: run.clearedCount,
      spawned: run.spawnedWordCount,
      nextSpawnAt: run.nextSpawnAt,
      timingRemaining: Math.max(run.nextSpawnAt, run.spawnHoldUntil) - performance.now(),
      feedbackPlaying,
      recording: !!speaking.mediaRecorder,
      transcribing: !!speaking.transcribing
    };
  });
  await gameLaunchButton(page, 'speaking-stack').click();
  await page.clock.runFor(1800);
  const initial = await stackState();
  expect(initial.width).toBeLessThan(316);
  expect(initial.visibleIds).toHaveLength(3);
  const [, second, incoming] = initial.visibleIds;
  const firstWave = initial.queuedIds.slice(0, 2);
  const scheduledCard = initial.queuedIds[2];

  // Three Close matches clear the opening cards without earning an automatic blast on the last refill.
  await speakMockWordStackAttempt(page, 'close');
  expect(await stackState()).toMatchObject({
    activeIds: [second, incoming], visibleIds: [second, incoming], cleared: 1,
    nextSpawnAt: initial.nextSpawnAt, spawned: 3, queuedIds: initial.queuedIds
  });
  await page.clock.runFor(1800);
  await page.evaluate((id) => {
    const card = window.LLWordsetGames.__ctx.run.cards.find((candidate) => candidate.word.id === id);
    card.y = card.entryStartY = -2000;
  }, incoming);
  expect((await stackState()).visibleIds).toEqual([second]);
  await speakMockWordStackAttempt(page, 'close');
  expect(await stackState()).toMatchObject({
    activeIds: [incoming], visibleIds: [incoming], cleared: 2,
    nextSpawnAt: initial.nextSpawnAt, spawned: 3, queuedIds: initial.queuedIds
  });
  await page.clock.runFor(1800);

  await page.evaluate(() => { window.LLWordsetGames.__ctx.run.spawnHoldUntil = performance.now() + 8000; });
  expect((await stackState()).timingRemaining).toBeGreaterThan(7000);
  await speakMockWordStackAttempt(page, 'close');
  const afterSingle = await stackState();
  expect(afterSingle).toMatchObject({
    activeIds: firstWave, visibleIds: firstWave, overlapping: false, cleared: 3,
    spawned: 5, queuedIds: initial.queuedIds.slice(2), feedbackPlaying: true, recording: false
  });
  expect(afterSingle.nextSpawnAt).toBeGreaterThan(initial.nextSpawnAt);
  await page.clock.runFor(3000);
  expect((await stackState()).spawned).toBe(5);
  await page.clock.runFor(Math.ceil((await stackState()).timingRemaining) + 1200);
  expect(await stackState()).toMatchObject({
    activeIds: [...firstWave, scheduledCard], visibleIds: [...firstWave, scheduledCard], spawned: 6
  });

  await page.evaluate(() => {
    window.__wordStackMatchResponder = (ids) => ({
      matched: true,
      matches: ids.map((word_id) => ({ word_id, bucket: 'right', score: 100 }))
    });
  });
  let queuedOffset = 3;
  for (const [cleared, waveSize] of [[6, 3], [9, 3], [12, 1]]) {
    const wave = initial.queuedIds.slice(queuedOffset, queuedOffset + waveSize);
    queuedOffset += waveSize;
    await speakMockWordStackAttempt(page, 'right');
    expect(await stackState()).toMatchObject({
      activeIds: wave, visibleIds: wave, overlapping: false, cleared, spawned: cleared + waveSize,
      queuedIds: initial.queuedIds.slice(queuedOffset), feedbackPlaying: true, recording: false, transcribing: true
    });
    await page.clock.runFor(4500);
  }

  await speakMockWordStackAttempt(page, 'right');
  expect(await stackState()).toMatchObject({ activeIds: [], visibleIds: [], cleared: 13, spawned: 13, queuedIds: [] });
  await page.clock.runFor(2000);
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('You cleared the stack');
  await closeRunPopup(page);
});

async function expectBlastTargetsAligned(targets) {
  const errors = await targets.evaluateAll(buttons => {
    const ctx = window.LLWordsetGames.__ctx;
    const run = ctx.run;
    const canvas = ctx.canvas.getBoundingClientRect();
    const scaleX = canvas.width / run.width;
    const scaleY = canvas.height / run.height;
    return buttons.map(button => {
      const id = Number(button.dataset.llWordsetSpeakingStackBlastTarget);
      const card = run.cards.find(candidate => candidate.word.id === id);
      const bounds = button.getBoundingClientRect();
      return Math.max(
        Math.abs(bounds.x - (canvas.x + (card.x - card.width / 2) * scaleX)),
        Math.abs(bounds.y - (canvas.y + (card.y - card.height / 2) * scaleY)),
        Math.abs(bounds.width - card.width * scaleX),
        Math.abs(bounds.height - card.height * scaleY)
      );
    });
  });
  expect(errors.length).toBeGreaterThan(0);
  expect(Math.max(...errors)).toBeLessThan(2);
}

test.describe('word stack blast', () => {
  test.use({ hasTouch: true });

  test('keeps each Blast target on its picture while resizing a running stack', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.clock.install();
    await mountGamesPage(page, {
      isLoggedIn: true,
      words: buildSpeakingStackWords(9),
      configOverrides: { games: {
        catalog: { 'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' } },
        speakingStack: {
          slug: 'speaking-stack', provider: 'hosted_api', targetField: 'title',
          initialSpawnCount: 3, initialSpawnDelayMs: 20000, spawnGapMs: 20000,
          preFirstAttemptFallSpeed: 900, fallSpeed: 900, silenceWindowMs: 400, finalSilenceMs: 60000
        }
      } }
    });
    await mockWordStackAttempts(page);
    await gameLaunchButton(page, 'speaking-stack').click();
    await expect(page.locator('[data-ll-wordset-speaking-stack-stage]')).toBeVisible();
    // Start with nine correct answers, then earn the charge through the normal recording path.
    await page.evaluate(() => { window.LLWordsetGames.__ctx.run.spokenCorrectCount = 9; });
    await page.clock.runFor(1000);
    await speakMockWordStackAttempt(page, 'right');
    const blast = page.locator('[data-ll-wordset-speaking-stack-blast]');
    await blast.click();
    const targets = page.locator('[data-ll-wordset-speaking-stack-blast-target]');
    await expect(targets.first()).toBeVisible();
    const focusedWord = await targets.first().getAttribute('data-ll-wordset-speaking-stack-blast-target');
    await targets.first().focus();
    // Resize while aiming. Every overlay must move and resize with the actual canvas picture.
    for (const viewport of [{ width: 1366, height: 768 }, { width: 390, height: 844 }]) {
      await page.setViewportSize(viewport);
      await expect.poll(() => page.evaluate(() => window.LLWordsetGames.__ctx.run.width > 1000)).toBe(viewport.width > 1000);
      await expect(page.locator(`[data-ll-wordset-speaking-stack-blast-target="${focusedWord}"]`)).toBeFocused();
      await expectBlastTargetsAligned(targets);
    }
    await page.keyboard.press('Enter');
    await expect(targets).toHaveCount(0);
    const survivingIds = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().cardSnapshot
      .filter(card => !card.exploding && !card.removedFromStack).map(card => card.wordId));
    expect(survivingIds).not.toContain(Number(focusedWord));
  });

  test('banks a blast per ten spoken rights and clears the chosen box with touch or keyboard', async ({ page, browserName }) => {
    test.slow(browserName === 'webkit', 'WebKit renders the simulated frames for 21 speaking rounds.');
    await openCatalogHistoryEntry(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.clock.install();
    await mountGamesPage(page, {
      isLoggedIn: true,
      words: buildSpeakingStackWords(24),
      audioLoadDelayMs: 0,
      promptAudioDurationSeconds: 0.1,
      configOverrides: {
        games: {
          catalog: {
            'speaking-stack': {
              slug: 'speaking-stack',
              title: 'Word Stack',
              description: 'Say the word before the stack gets too high.'
            }
          },
          speakingStack: {
            slug: 'speaking-stack',
            provider: 'hosted_api',
            targetField: 'title',
            maxLoadedWords: 24,
            initialSpawnCount: 3,
            spawnGapMs: 4000,
            initialSpawnDelayMs: 4000,
            fallSpeed: 1600,
            preFirstAttemptFallSpeed: 1600,
            maxRecordingMs: 60000,
            silenceWindowMs: 400,
            finalSilenceMs: 60000
          }
        }
      }
    });

    await mockWordStackAttempts(page);

    const stage = page.locator('[data-ll-wordset-speaking-stack-stage]');
    const blast = page.locator('[data-ll-wordset-speaking-stack-blast]');
    const charges = page.locator('[data-ll-wordset-speaking-stack-blast-count]');
    const targets = page.locator('[data-ll-wordset-speaking-stack-blast-target]');
    const activeIds = () => page.evaluate(() => window.LLWordsetGames.__debug.getRunState().cardSnapshot
      .filter((card) => !card.exploding && !card.removedFromStack)
      .map((card) => card.wordId));
    const spokenOutcomes = () => page.evaluate(() => window.__queuedProgressEvents.filter((event) =>
      event.type === 'word_outcome' && event.entry.payload.event_source === 'speaking_stack'));
    const waitForTwoCards = async () => {
      for (let attempt = 0; attempt < 6 && (await activeIds()).length < 2; attempt += 1) {
        await page.clock.runFor(1000);
      }
      expect((await activeIds()).length).toBeGreaterThanOrEqual(2);
    };
    const speak = async (bucket, expectedOutcomes, thinkingMs = 0) => {
      await waitForTwoCards();
      if (thinkingMs) {
        await page.clock.runFor(thinkingMs);
      }
      await speakMockWordStackAttempt(page, bucket);
      const outcomes = await spokenOutcomes();
      expect(outcomes).toHaveLength(expectedOutcomes);
      expect(outcomes.at(-1).entry.payload.speaking_game_bucket).toBe(bucket);
    };

    await gameLaunchButton(page, 'speaking-stack').click();
    await expect(stage).toBeVisible();
    await expect(blast).toBeHidden();
    await page.clock.runFor(200);
    await speak('close', 1);
    for (let right = 1; right <= 9; right += 1) {
      await speak('right', right + 1);
    }
    await expect(blast).toBeHidden();

    await speak('right', 11);
    await expect(charges).toHaveText('1');
    await expect(blast).toHaveAttribute('aria-pressed', 'false');
    await blast.click();
    await expect(blast).toHaveAttribute('aria-pressed', 'true');
    await expect(targets.first()).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(stage).toBeVisible();
    await expect(blast).toBeFocused();
    await expect(blast).toHaveAttribute('aria-pressed', 'false');
    await expect(charges).toHaveText('1');
    await expect(targets).toHaveCount(0);

    await blast.click();
    await page.locator('[data-ll-wordset-game-pause-toggle]').click();
    await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('Paused');
    await expect(targets).toHaveCount(0);
    await page.locator('[data-ll-wordset-game-replay]').click();
    await expect(blast).toHaveAttribute('aria-pressed', 'false');
    await expect(charges).toHaveText('1');

    for (let right = 11; right <= 20; right += 1) {
      await speak('right', right + 1, right >= 19 ? 2000 : 0);
    }
    await expect(charges).toHaveText('2');
    await waitForTwoCards();
    await page.clock.runFor(700);
    const outcomesBeforeBlasts = await spokenOutcomes();
    const quickRights = () => page.evaluate(() => window.LLWordsetGames.__ctx.run.quickRightCount);
    const paceBeforeBlasts = await quickRights();
    expect(paceBeforeBlasts).toBeLessThan(3);

    for (const useKeyboard of [false, true]) {
      if (useKeyboard) {
        await blast.focus();
        await page.keyboard.press('Space');
      } else {
        await blast.tap();
      }
      await expect(blast).toHaveAttribute('aria-pressed', 'true');
      const target = targets.first();
      await expect(target).toBeVisible();
      const id = Number(await target.getAttribute('data-ll-wordset-speaking-stack-blast-target'));
      expect(await activeIds()).toContain(id);
      await expectBlastTargetsAligned(targets);
      if (useKeyboard) {
        await page.evaluate((wordId) => {
          window.__audioCompletionDelayByFile = { [`speaking-${wordId}.mp3`]: 1500 };
        }, id);
        await target.focus();
        await page.clock.runFor(200);
        await expect(target).toBeFocused();
        await page.keyboard.press('Enter');
      } else {
        await target.tap();
      }
      expect(await activeIds()).not.toContain(id);
      await expect(targets).toHaveCount(0);
      await page.clock.runFor(400);
      expect(await page.evaluate((wordId) => window.__audioEventLog.filter((event) =>
        event === `prompt:speaking-${wordId}.mp3`).length, id)).toBe(1);
      expect(await spokenOutcomes()).toEqual(outcomesBeforeBlasts);
      expect(await quickRights()).toBeLessThanOrEqual(paceBeforeBlasts);
      if (!useKeyboard) {
        await expect(charges).toHaveText('1');
      } else {
        const clipEnded = () => page.evaluate((wordId) =>
          window.__audioEventLog.includes(`prompt:speaking-${wordId}.mp3-ended`), id);
        expect(await clipEnded()).toBe(false);
        await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeHidden();
        await page.clock.runFor(1500);
        expect(await clipEnded()).toBe(true);
      }
    }

    await expect(blast).toBeHidden();
    await page.clock.runFor(750);
    await expect(page.locator('[data-ll-wordset-speaking-stack-progress]')).toHaveText('1 left');
    await speakMockWordStackAttempt(page, 'right');
    await page.clock.runFor(750);
    await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('You cleared the stack');
    await expect(page.locator('[data-ll-wordset-speaking-stack-progress]')).toHaveText('0 left');
    await closeRunPopup(page);
    await expect(targets).toHaveCount(0);
  });

  test('spends banked blasts on the final cards including queued words and finishes after their recordings', async ({ page }) => {
    await openCatalogHistoryEntry(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.clock.install();
    await mountGamesPage(page, {
      isLoggedIn: true,
      words: buildSpeakingStackWords(6),
      audioLoadDelayMs: 0,
      promptAudioDurationSeconds: 0.1,
      configOverrides: { games: {
        catalog: { 'speaking-stack': { slug: 'speaking-stack', title: 'Word Stack' } },
        speakingStack: {
          slug: 'speaking-stack', provider: 'hosted_api', targetField: 'title',
          initialSpawnCount: 2, maxLoadedWords: 6, spawnGapMs: 60000, initialSpawnDelayMs: 60000,
          fallSpeed: 1600, preFirstAttemptFallSpeed: 1600,
          maxRecordingMs: 60000, silenceWindowMs: 400, finalSilenceMs: 60000
        }
      } }
    });
    await mockWordStackAttempts(page);
    await gameLaunchButton(page, 'speaking-stack').click();
    const overlay = page.locator('[data-ll-wordset-game-overlay]');
    const remaining = page.locator('[data-ll-wordset-speaking-stack-progress]');
    await expect(remaining).toHaveText('6 left');
    const expected = await page.evaluate(() => {
      const run = window.LLWordsetGames.__ctx.run;
      // The fixture starts near the end of a longer round, one right answer from the fourth blast.
      run.blastCharges = 3;
      run.spokenCorrectCount = 39;
      run.clearedCount = 39;
      run.totalWordCount += 39;
      window.__wordStackMatchResponder = ids => ({ matches: ids.map(word_id => ({
        matched: true, word_id, bucket: 'right', score: 100
      })) });
      const spokenIds = run.cards.map(card => Number(card.word.id));
      const blastedIds = run.wordQueue.map(word => Number(word.id));
      window.__audioCompletionDelayByFile = Object.fromEntries(blastedIds.map(id => [`speaking-${id}.mp3`, 1500]));
      return { spokenIds, blastedIds };
    });
    expect(expected.spokenIds).toHaveLength(2);
    expect(expected.blastedIds).toHaveLength(4);
    await page.clock.runFor(700);
    await expect(remaining).toHaveText('6 left');
    const attempts = await page.evaluate(() => window.__mediaRecorderLog.filter(entry => entry === 'recorder-start').length);
    expect(attempts).toBeGreaterThan(0);
    await speakMockWordStackAttempt(page, 'right');
    const firstBlast = `prompt:speaking-${expected.blastedIds[0]}.mp3`;
    const audioEvents = () => page.evaluate(() => window.__audioEventLog);
    await page.clock.runFor(750);
    const eventsBeforePause = await page.evaluate(() => {
      const events = [...window.__audioEventLog];
      // Pause in the same browser task that samples playback to avoid actionability waits.
      document.querySelector('[data-ll-wordset-game-pause-toggle]').click();
      return events;
    });
    expect(eventsBeforePause).toContain(firstBlast);
    expect(eventsBeforePause).not.toContain(firstBlast + '-ended');
    await expect(overlay).toHaveAttribute('data-ll-wordset-game-overlay-mode', 'paused');
    await page.clock.runFor(2000);
    expect(await audioEvents()).not.toContain(firstBlast + '-ended');
    await page.locator('[data-ll-wordset-game-replay]').click();
    await page.clock.runFor(8000);
    await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('You cleared the stack');
    await expect(remaining).toHaveText('0 left');
    const events = await audioEvents();
    for (const id of [...expected.spokenIds, ...expected.blastedIds]) {
      expect(events.filter(event => event === `prompt:speaking-${id}.mp3-ended`)).toHaveLength(1);
    }
    const progress = await page.evaluate(() => ({
      wordOutcomes: window.__queuedProgressEvents.filter(event => event.type === 'word_outcome'),
      recorderStarts: window.__mediaRecorderLog.filter(entry => entry === 'recorder-start').length,
      charges: window.LLWordsetGames.__ctx.run.blastCharges
    }));
    expect(progress.wordOutcomes).toHaveLength(2);
    expect(progress.charges).toBe(0);
    expect(progress.recorderStarts).toBe(attempts);
  });
});

test('line up and unscramble launch dedicated sequence stages', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, {
    isLoggedIn: true,
    configOverrides: {
      games: {
        catalog: {
          'line-up': {
            slug: 'line-up',
            title: 'Line Up',
            description: 'Put the cards in the correct order.'
          },
          unscramble: {
            slug: 'unscramble',
            title: 'Unscramble',
            description: 'See the clue. Put the letters back in order.'
          }
        },
        lineUp: {
          slug: 'line-up',
          minimumSequenceLength: 3,
          maxLoadedSequences: 3
        },
        unscramble: {
          slug: 'unscramble',
          minTileCount: 3,
          maxTileCount: 18,
          maxUnitCount: 14,
          maxLoadedWords: 5
        }
      }
    }
  });

  await expect(gameLaunchButton(page, 'line-up')).toBeEnabled();
  await expect(gameStatus(page, 'line-up')).toHaveText('1 sequences ready');

  // The first move is available as soon as launch resolves, without an extra timer or tap.
  const launch = async slug => {
    expect(await gameLaunchButton(page, slug).evaluate(async button => {
      button.click();
      await window.LLWordsetGames.__ctx.pendingLaunch.promise;
      return document.querySelector('[data-ll-wordset-game-overlay]').hidden;
    })).toBe(true);
  };
  await launch('line-up');

  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run
      && run.slug === 'line-up'
      && run.currentSequenceCategoryId === 88
      && run.lineupSequenceWordIds.length === 4
      && run.lineupOrderWordIds.length === 4);
  });

  await expect(page.locator('[data-ll-wordset-lineup-stage]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-lineup-stage]')).toHaveAttribute('data-lineup-mode', 'line-up');
  await expect(page.locator('[data-ll-wordset-lineup-progress]')).toHaveText('Sequence 1 of 1');
  await expect(page.locator('[data-ll-wordset-lineup-category]')).toHaveText('Plant Cycle');
  await expect(page.locator('[data-ll-wordset-lineup-card]')).toHaveCount(4);
  expect((await page.locator('.ll-wordset-lineup-stage__card-text').allInnerTexts()).sort())
    .toEqual(['Flower','Seed','Sprout','Stem']);
  await expect(page.locator('[data-ll-wordset-game-canvas]')).toBeHidden();

  const lineUpState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(lineUpState.lineupSequenceWordIds).toEqual([301, 302, 303, 304]);
  expect([...lineUpState.lineupOrderWordIds].sort((left, right) => left - right)).toEqual([301, 302, 303, 304]);
  expect(lineUpState.lineupSequenceLocked).toBe(false);

  await closeRunPopup(page);

  await expect(gameLaunchButton(page, 'unscramble')).toBeEnabled();
  await expect(gameStatus(page, 'unscramble')).toHaveText('5 words ready');

  await launch('unscramble');

  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run
      && run.slug === 'unscramble'
      && run.lineupOrderWordIds.length >= 3
      && !run.lineupSequenceLocked);
  });

  await expect(page.locator('[data-ll-wordset-lineup-stage]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-lineup-stage]')).toHaveAttribute('data-lineup-mode', 'unscramble');
  await expect(page.locator('[data-ll-wordset-lineup-progress]')).toHaveText('Word 1 of 5');
  await expect(page.locator('[data-ll-wordset-lineup-prompt]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-lineup-prompt-text]')).toHaveText(/Clue [1-5]/);
  const unscrambleState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(unscrambleState.lineupOrderWordIds.length).toBeGreaterThanOrEqual(3);
  await expect(page.locator('[data-ll-wordset-unscramble-tile]')).toHaveCount(unscrambleState.lineupOrderWordIds.length);
  await expect(page.locator('[data-ll-wordset-unscramble-skip]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-lineup-check]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-game-canvas]')).toBeHidden();

  await closeRunPopup(page);
});

test('line up supports retry, card reordering, progress events, and completion', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    configOverrides: {
      games: {
        catalog: {
          'line-up': {
            slug: 'line-up',
            title: 'Line Up',
            description: 'Put the cards in the correct order.'
          }
        },
        lineUp: {
          slug: 'line-up',
          minimumSequenceLength: 3,
          maxLoadedSequences: 3
        }
      }
    }
  });

  await expect(gameLaunchButton(page, 'line-up')).toBeEnabled();

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('line-up');
  });

  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run
      && run.slug === 'line-up'
      && run.lineupSequenceWordIds.length === 4
      && run.lineupOrderWordIds.length === 4);
  });

  const initialState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(initialState.lineupSequenceWordIds).toEqual([301, 302, 303, 304]);
  expect(initialState.lineupOrderWordIds).not.toEqual(initialState.lineupSequenceWordIds);

  await page.locator('[data-ll-wordset-lineup-check]').click();
  await expect(page.locator('[data-ll-wordset-lineup-status]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-lineup-status]')).toHaveText(/Not quite yet\. \d of 4 are in the right place\./);
  await expect(page.locator('[data-ll-wordset-lineup-next]')).toBeHidden();

  await arrangeLineupOrder(page, initialState.lineupSequenceWordIds);
  await expect.poll(async () => {
    return page.evaluate(() => window.LLWordsetGames.__debug.getRunState().lineupOrderWordIds);
  }).toEqual(initialState.lineupSequenceWordIds);

  await page.locator('[data-ll-wordset-lineup-check]').click();
  await expect(page.locator('[data-ll-wordset-lineup-status]')).toHaveText('Correct order.');
  await expect(page.locator('[data-ll-wordset-lineup-next]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-lineup-next]')).toHaveText('Finish');

  const solvedState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(solvedState.lineupSequenceLocked).toBe(true);
  expect(solvedState.promptsResolved).toBe(1);

  const progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  const lineupEvents = progressEvents.filter((event) => event.entry && event.entry.payload && event.entry.payload.event_source === 'lineup');
  expect(lineupEvents.filter((event) => event.type === 'word_exposure')).toHaveLength(4);
  const outcomeEvents = lineupEvents.filter((event) => event.type === 'word_outcome');
  expect(outcomeEvents).toHaveLength(4);
  expect(outcomeEvents.every((event) => event.entry.isCorrect === true)).toBe(true);
  expect(outcomeEvents.every((event) => event.entry.payload.sequence_attempts === 2)).toBe(true);
  expect(outcomeEvents.some((event) => event.entry.payload.needed_retry === 1)).toBe(true);

  await page.locator('[data-ll-wordset-lineup-next]').click();
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('Line-Up complete');
  await expect(page.locator('[data-ll-wordset-game-overlay-summary]')).toContainText('Retries: 1');
  await expect.poll(async () => page.evaluate(() => window.__flushCount)).toBeGreaterThan(0);

  await page.locator('[data-ll-wordset-game-return]').click();
  await expect(page.locator('[data-ll-wordset-games-catalog]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-stage]')).toBeHidden();
});

test('unscramble supports keyboard tile reordering, progress events, and completion', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await mountGamesPage(page, {
    isLoggedIn: true,
    unscrambleWords: buildUnscrambleWords(1),
    promptAudioDurationSeconds: 0.05,
    configOverrides: {
      games: {
        catalog: {
          unscramble: {
            slug: 'unscramble',
            title: 'Unscramble',
            description: 'See the clue. Put the letters back in order.'
          }
        },
        unscramble: {
          slug: 'unscramble',
          minimumWordCount: 1,
          minTileCount: 3,
          maxTileCount: 18,
          maxUnitCount: 14,
          maxLoadedWords: 1
        }
      }
    }
  });

  await expect(gameLaunchButton(page, 'unscramble')).toBeEnabled();
  await expect(gameStatus(page, 'unscramble')).toHaveText('1 words ready');
  await recordUnscrambleTileAnimations(page);

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('unscramble');
  });

  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run
      && run.slug === 'unscramble'
      && run.lineupOrderWordIds.length >= 3
      && !run.lineupSequenceLocked);
  });

  const initialState = await getUnscrambleUnitState(page);
  expect(initialState.currentWordId).toBe(401);
  expect(initialState.targetUnitIds).toHaveLength(7);
  expect(initialState.orderUnitTexts).not.toEqual(initialState.targetUnitTexts);

  await expect(page.locator('[data-ll-wordset-lineup-status]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-lineup-status]')).toHaveText(/\d of 7 letters are in the right place\./);

  const [firstId, secondId, ...remainingIds] = initialState.orderUnitIds;
  const firstTile = page.locator(`[data-ll-wordset-unscramble-tile][data-unit-id="${firstId}"]`);
  await firstTile.press('ArrowRight');
  await expect.poll(async () => (await getUnscrambleUnitState(page)).orderUnitIds)
    .toEqual([secondId, firstId, ...remainingIds]);
  await expect(firstTile).toBeFocused();
  const animatedIds = await page.evaluate(() => window.__unscrambleTileAnimations.map(({ id }) => id));
  expect(new Set(animatedIds)).toEqual(new Set([firstId, secondId]));

  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.evaluate(() => { window.__unscrambleTileAnimations.length = 0; });
  await arrangeUnscrambleOrder(page, initialState.targetUnitIds);
  await expect.poll(async () => {
    const state = await getUnscrambleUnitState(page);
    return state.orderUnitTexts;
  }).toEqual(initialState.targetUnitTexts);

  await expect(page.locator('[data-ll-wordset-lineup-status]')).toHaveText('Solved.');
  await expect(page.locator('[data-ll-wordset-unscramble-skip]')).toBeHidden();
  expect(await page.evaluate(() => window.__unscrambleTileAnimations)).toEqual([]);

  const solvedState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(solvedState.lineupSequenceLocked).toBe(true);
  expect(solvedState.promptsResolved).toBe(1);

  const progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  const unscrambleEvents = progressEvents.filter((event) => event.entry && event.entry.payload && event.entry.payload.event_source === 'unscramble');
  expect(unscrambleEvents.filter((event) => event.type === 'word_exposure')).toHaveLength(1);
  const outcomeEvents = unscrambleEvents.filter((event) => event.type === 'word_outcome');
  expect(outcomeEvents).toHaveLength(1);
  expect(outcomeEvents[0].entry.isCorrect).toBe(true);
  expect(outcomeEvents[0].entry.payload.tile_count).toBe(7);
  expect(outcomeEvents[0].entry.payload.moves).toBeGreaterThan(0);
  expect(outcomeEvents[0].entry.payload.needed_retry).toBe(1);

  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('Unscramble complete');
  await expect(page.locator('[data-ll-wordset-game-overlay-summary]')).toContainText('Solved: 1 of 1');
  await expect(page.locator('[data-ll-wordset-game-overlay-summary]')).toContainText('Moves:');
  await expect.poll(async () => page.evaluate(() => window.__flushCount)).toBeGreaterThan(0);

  await page.locator('[data-ll-wordset-game-return]').click();
  await expect(page.locator('[data-ll-wordset-games-catalog]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-stage]')).toBeHidden();
});

async function finishOneUnscrambleMove(page, swaps) {
  const moveId = await page.evaluate(swaps => {
    const { run, $lineupCards } = window.LLWordsetGames.__ctx;
    const order = run.currentWord.unscramble_units.slice();
    // Let the real keyboard move and its scorer evaluate this arrangement.
    const penultimate = order.length - 2;
    for (const [a,b] of [...swaps,[penultimate,penultimate+1]]) [order[a],order[b]] = [order[b],order[a]];
    run.currentOrder = order;
    const board = $lineupCards.get(0);
    const nodes = new Map([...board.children].map(tile => [Number(tile.dataset.unitId), tile]));
    board.append(...order.map((unit, index) => {
      const tile = nodes.get(unit.id);
      tile.dataset.lineupIndex = String(index + 1);
      return tile;
    }));
    return order[penultimate].id;
  }, swaps);
  await page.locator(`[data-ll-wordset-unscramble-tile][data-unit-id="${moveId}"]`).press('ArrowRight');
}

for (const sample of [
  { language:'Zazaki', locale:'tr', ui:'en', answer:'MIcÊ Lwecın', display:'mıcê lwecın', equivalent:[1,9] },
  { language:'Zazaki (Bedirxan)', locale:'tr', ui:'tr', answer:'MIcÊ Lwecın', display:'micê lwecin', equivalent:[1,9], bedirxan:true },
  { language:'Turkish', locale:'tr', ui:'en', answer:'Ilık İzmir', display:'ılık izmir', equivalent:[0,2], distinct:[0,5] },
  { language:'English', locale:'en', ui:'tr', answer:'INDiGO', display:'indigo', equivalent:[0,3] },
  { language:'Greek', locale:'el', ui:'en', answer:'ΝΟΣΟΣ', display:'νοσος', equivalent:[1,3], distinct:[2,4] }
]) {
  test(`Unscramble displays and scores lowercase ${sample.language} tiles with the interface in ${sample.ui}`, async ({ page }) => {
    const [word] = buildUnscrambleWords(1,[sample.answer]);
    if (sample.bedirxan) {
      await page.evaluate(() => {
        window.llZzaConfig = {stored: 'bedirxan', account: true, targetSets: [77]};
      });
      await page.addScriptTag({path: path.resolve(__dirname, '../../../js/zazaki-alphabet.js')});
    }
    await mountGamesPage(page, {
      isLoggedIn:true, documentLanguage:sample.ui, unscrambleWords:[word],
      configOverrides:{games:{
        catalog:{unscramble:{slug:'unscramble',title:'Unscramble'}},
        unscramble:{slug:'unscramble',minimumWordCount:1,maxLoadedWords:1,casingLocale:sample.locale}
      }}
    });
    await gameLaunchButton(page,'unscramble').click();
    const tiles = page.locator('[data-ll-wordset-unscramble-tile]');
    const letters = word.unscramble_units.filter(unit=>unit.movable);
    await expect(tiles).toHaveCount(letters.length);
    const labels = await tiles.evaluateAll(nodes=>Object.fromEntries(nodes.map(node=>[
      node.dataset.unitId,[node.innerText.trim(),node.getAttribute('aria-label')]
    ])));
    for (const [index,unit] of word.unscramble_units.entries()) {
      if (unit.movable) expect(labels[unit.id]).toEqual([sample.display[index],sample.display[index]]);
    }
    await expect(page.locator('[data-ll-wordset-lineup-prompt-text]')).toHaveText('Clue 1');
    if (sample.distinct) {
      await finishOneUnscrambleMove(page,[sample.distinct]);
      expect((await getUnscrambleUnitState(page)).sequenceLocked).toBe(false);
    }
    await finishOneUnscrambleMove(page,[sample.equivalent]);
    await expect(page.locator('[data-ll-wordset-lineup-status]')).toHaveText('Solved.');
    expect((await tiles.allInnerTexts()).map(text=>text.trim()).join('')).toBe(sample.display.replaceAll(' ',''));
    const solved = await getUnscrambleUnitState(page);
    expect(solved.orderUnitIds[sample.equivalent[0]]).toBe(solved.targetUnitIds[sample.equivalent[1]]);
    expect(await page.evaluate(()=>window.__unscrambleWords[0])).toEqual(word);
    const outcomes = await page.evaluate(()=>window.__queuedProgressEvents.filter(event=>event.type==='word_outcome'));
    expect(outcomes).toHaveLength(1);
    expect(outcomes[0].entry).toMatchObject({word:{id:word.id,title:sample.answer,audio:word.audio},isCorrect:true});
  });
}

test.describe('mobile Unscramble', () => {
  test.use({ viewport: { width: 360, height: 700 }, hasTouch: true });

  test('keeps every answer tile available beside an image clue in short landscape', async ({ page }) => {
    const [word] = buildUnscrambleWords(1, ['Rocêne Veciyê']);
    await mountGamesPage(page, {
      isLoggedIn: true,
      unscrambleWords: [{
        ...word,
        unscramble_prompt_type: 'image',
        unscramble_prompt_image: buildSvgImage(180, 180, '#0ea5e9')
      }],
      configOverrides: {
        games: {
          catalog: { unscramble: { slug: 'unscramble', title: 'Unscramble' } },
          unscramble: { slug: 'unscramble', minimumWordCount: 1, maxLoadedWords: 1 }
        }
      }
    });
    await gameLaunchButton(page, 'unscramble').tap();
    const board = page.locator('[data-ll-wordset-lineup-cards]');
    const prompt = page.locator('[data-ll-wordset-lineup-prompt-image]');
    await expect(prompt).toBeVisible();
    await expect(board.locator('[data-ll-wordset-lineup-card]')).toHaveCount(word.unscramble_unit_count);
    const initial = await getUnscrambleUnitState(page);

    for (const viewport of [{ width: 640, height: 320 }, { width: 812, height: 375 }]) {
      await page.setViewportSize(viewport);
      const promptBounds = await prompt.boundingBox();
      const boardBounds = await board.boundingBox();
      expect(promptBounds.x + promptBounds.width).toBeLessThanOrEqual(boardBounds.x);
      expect(boardBounds.y + boardBounds.height).toBeLessThanOrEqual(viewport.height);
      const tilesFit = await board.evaluate((element) => {
        const { top, right, bottom, left } = element.getBoundingClientRect();
        return Array.from(element.children).every((tile) => {
          const bounds = tile.getBoundingClientRect();
          return bounds.width >= 44 && bounds.height >= 44
            && bounds.left >= left && bounds.right <= right && bounds.top >= top && bounds.bottom <= bottom;
        });
      });
      expect(tilesFit).toBe(true);
      expect(await getUnscrambleUnitState(page)).toEqual(initial);
    }
  });

  async function dragTilesByTouch(page, source, moves, { endType = 'touchEnd', beforeDrop } = {}) {
    const touch = await page.context().newCDPSession(page);
    try {
      await touch.send('Input.dispatchTouchEvent', {
        type: 'touchStart',
        touchPoints: [{ x: source.x + source.width / 2, y: source.y + source.height / 2 }]
      });
      for (const box of moves) {
        await touch.send('Input.dispatchTouchEvent', {
          type: 'touchMove',
          touchPoints: [{ x: box.x + box.width / 2, y: box.y + box.height / 2 }]
        });
      }
      if (beforeDrop) {
        await beforeDrop();
      }
      await touch.send('Input.dispatchTouchEvent', { type: endType, touchPoints: [] });
    } finally {
      await touch.detach();
    }
  }

  test('keeps image-clue tiles within the board and reorders them by touch', async ({ page, browserName }) => {
    test.skip(browserName !== 'chromium', 'Native touch drags use the Chromium DevTools protocol.');
    const [, word] = buildUnscrambleWords(2);
    await mountGamesPage(page, {
      isLoggedIn: true,
      unscrambleWords: [{
        ...word,
        unscramble_prompt_type: 'image',
        unscramble_prompt_text: '',
        unscramble_prompt_image: 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"%3E%3C/svg%3E'
      }],
      configOverrides: {
        games: {
          catalog: { unscramble: { slug: 'unscramble', title: 'Unscramble' } },
          unscramble: { slug: 'unscramble', minimumWordCount: 1, maxLoadedWords: 1 }
        }
      }
    });

    await gameLaunchButton(page, 'unscramble').tap();
    const stage = page.locator('[data-ll-wordset-lineup-stage]');
    await expect(stage).toHaveAttribute('data-lineup-prompt-type', 'image');
    const tiles = stage.locator('[data-ll-wordset-unscramble-tile]');
    await expect(tiles).toHaveCount(5);
    const allTilesFit = await tiles.evaluateAll((elements) => {
      const board = elements[0].parentElement.getBoundingClientRect();
      const bounds = elements.map((element) => element.getBoundingClientRect());
      return bounds.every((tile, index) => tile.left >= board.left
        && tile.right <= board.right
        && tile.top >= board.top
        && tile.bottom <= board.bottom
        && (index === 0 || tile.left >= bounds[index - 1].right));
    });
    expect(allTilesFit).toBe(true);

    const { orderUnitIds: initialOrder } = await getUnscrambleUnitState(page);
    const first = await tiles.first().boundingBox();
    const last = await tiles.last().boundingBox();
    await dragTilesByTouch(page, first, [last]);
    await expect.poll(async () => (await getUnscrambleUnitState(page)).orderUnitIds)
      .toEqual([...initialOrder.slice(1), initialOrder[0]]);
  });

  test('wraps readable phrase tiles and animates only letters moved by a cross-row drag', async ({ page, browserName }) => {
    test.skip(browserName !== 'chromium', 'Native touch drags use the Chromium DevTools protocol.');
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    const answer = 'Ğele vay dun';
    const units = Array.from(answer, (text, index) => ({ id: 100 + index, text, movable: text !== ' ' }));
    const [word] = buildUnscrambleWords(1);
    await mountGamesPage(page, {
      isLoggedIn: true,
      unscrambleWords: [{
        ...word,
        title: answer,
        unscramble_answer_text: answer,
        unscramble_unit_count: units.length,
        unscramble_movable_unit_count: units.filter((unit) => unit.movable).length,
        unscramble_units: units
      }],
      configOverrides: {
        games: {
          catalog: { unscramble: { slug: 'unscramble', title: 'Unscramble' } },
          unscramble: { slug: 'unscramble', minimumWordCount: 1, maxLoadedWords: 1 }
        }
      }
    });

    await page.addStyleTag({ content: 'html { font-size: 14.5px; }' });
    await recordUnscrambleTileAnimations(page);
    await gameLaunchButton(page, 'unscramble').tap();
    const stage = page.locator('[data-ll-wordset-lineup-stage]');
    const tiles = stage.locator('[data-ll-wordset-unscramble-tile]');
    await expect(tiles).toHaveCount(10);
    const layout = await stage.locator('[data-ll-wordset-lineup-card]').evaluateAll((cards) => {
      const board = cards[0].parentElement.getBoundingClientRect();
      const bounds = cards.map((card) => card.getBoundingClientRect());
      return {
        rowCount: new Set(bounds.map((tile) => tile.top)).size,
        minTileWidth: Math.min(...bounds.map((tile) => tile.width)),
        minFontSize: Math.min(...cards.map((card) => parseFloat(getComputedStyle(card.querySelector('p')).fontSize))),
        allTilesFit: bounds.every((tile) => tile.left >= board.left && tile.right <= board.right
          && tile.top >= board.top && tile.bottom <= board.bottom)
      };
    });
    expect(layout.rowCount).toBeGreaterThan(1);
    expect(layout.minTileWidth).toBeGreaterThanOrEqual(44);
    expect(layout.minFontSize).toBeGreaterThanOrEqual(18);
    expect(layout.allTilesFit).toBe(true);

    const initialState = await getUnscrambleUnitState(page);
    const initialOrder = initialState.orderUnitIds;
    const sourceIndex = 1;
    const targetIndex = 8;
    const source = await tiles.nth(sourceIndex).boundingBox();
    const target = await tiles.nth(targetIndex).boundingBox();
    expect(target.y).toBeGreaterThan(source.y);

    const board = await stage.locator('[data-ll-wordset-lineup-cards]').boundingBox();
    const outside = { ...target, y: board.y - target.height / 2 - 24 };
    for (const [description, moves, endType] of [
      ['back to the original slot', [target, source], 'touchEnd'],
      ['outside the board', [target, outside], 'touchEnd'],
      ['interrupted by the browser', [target], 'touchCancel']
    ]) {
      await dragTilesByTouch(page, source, moves, { endType });
      expect(await getUnscrambleUnitState(page), description).toEqual(initialState);
    }
    expect(await page.evaluate(() => window.__unscrambleTileAnimations)).toEqual([]);

    await dragTilesByTouch(page, source, [{ ...target, x: target.x + 7 }]);

    const movedLetters = initialOrder.filter((id) => units[id - 100].movable);
    const [movedLetter] = movedLetters.splice(sourceIndex, 1);
    movedLetters.splice(targetIndex, 0, movedLetter);
    const expectedOrder = units.map((unit) => unit.movable ? movedLetters.shift() : unit.id);
    await expect.poll(async () => (await getUnscrambleUnitState(page)).orderUnitIds).toEqual(expectedOrder);
    expect((await getUnscrambleUnitState(page)).moveCount).toBe(initialState.moveCount + 1);

    const movedIds = expectedOrder.filter((id, index) => id !== initialOrder[index]);
    const animations = await page.evaluate(() => window.__unscrambleTileAnimations);
    expect(new Set(animations.map((animation) => animation.id))).toEqual(new Set(movedIds));
    expect(animations).toHaveLength(movedIds.length);
    expect(animations.every(({ dx, dy, duration }) => Math.hypot(dx, dy) > 0 && duration > 0)).toBe(true);
    expect(animations.some(({ id, dy }) => id !== movedLetter && dy !== 0)).toBe(true);

    await stage.locator('[data-ll-wordset-lineup-cards]').evaluate((cards) =>
      Promise.allSettled(cards.getAnimations({ subtree: true }).map((animation) => animation.finished)));
    const beforeConcurrentInput = await getUnscrambleUnitState(page);
    const [firstId, draggedId, targetId, ...remainingIds] = beforeConcurrentInput.orderUnitIds;
    const expectedAfterDrag = [firstId, targetId, draggedId, ...remainingIds];
    await dragTilesByTouch(page, await tiles.nth(1).boundingBox(), [await tiles.nth(2).boundingBox()], {
      beforeDrop: async () => {
        await expect(stage).toHaveAttribute('data-unscramble-dragging', '1');
        expect(await getUnscrambleUnitState(page)).toEqual(beforeConcurrentInput);
        await tiles.first().press('ArrowRight');
        expect(await getUnscrambleUnitState(page)).toEqual(beforeConcurrentInput);
      }
    });
    const afterDrag = await getUnscrambleUnitState(page);
    expect(afterDrag.orderUnitIds).toEqual(expectedAfterDrag);
    expect(afterDrag.moveCount).toBe(beforeConcurrentInput.moveCount + 1);

    await page.keyboard.press('Escape');
    await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeHidden();
  });
});

test('games catalog fits game previews and Play buttons across screen sizes', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1080 });
  const assets = {
    'space-shooter': 'game-preview-space-shooter-opening.webp',
    'bubble-pop': 'game-preview-bubble-pop-opening.webp',
    'line-up': 'game-preview-line-up-opening.webp',
    unscramble: 'game-preview-unscramble-opening.webp',
    'speaking-stack': 'game-preview-speaking-stack-drop-opening.webp'
  };
  const games = Object.keys(assets);
  const previewImages = Object.fromEntries(Object.entries(assets).map(([slug, file]) => [
    slug, 'https://example.test/game-previews/' + file
  ]));
  await page.route('https://example.test/game-previews/*.webp', route => route.fulfill({
    path: path.resolve(__dirname, '../../../media', new URL(route.request().url()).pathname.split('/').at(-1)),
    contentType: 'image/webp'
  }));
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildSpaceShooterWords().map(word => ({
      ...word,
      speaking_target_text: word.title,
      speaking_best_correct_audio_url: word.audio_files[0].url
    })),
    configOverrides: { games: { previewImages, catalog: {
      'speaking-stack': zipaTestGames['speaking-stack'],
      'line-up': { title: 'Line Up' },
      unscramble: { title: 'Unscramble' }
    } } }
  });
  // These two cards start in the server shell. PHP verifies their generated markup.
  await page.evaluate(sources => {
    for (const [slug, url] of Object.entries(sources)) {
      const slot = document.querySelector('[data-game-slug="' + slug + '"] .ll-wordset-game-card__preview');
      if (slot?.childElementCount === 0) {
        const image = new Image(640, 400);
        image.src = url;
        image.alt = '';
        slot.append(image);
      }
    }
  }, { 'space-shooter': previewImages['space-shooter'], 'bubble-pop': previewImages['bubble-pop'] });

  const catalog = page.locator('[data-ll-wordset-games-catalog]');
  const fill = await gameLaunchButton(page, 'space-shooter').evaluate(button => getComputedStyle(button).backgroundColor);
  expect(fill).not.toBe('rgba(0, 0, 0, 0)');
  await expect(gameCard(page, 'speaking-practice')).toHaveCount(0);
  for (const game of games) {
    const card = gameCard(page, game);
    const preview = card.locator('.ll-wordset-game-card__preview img');
    const play = gameLaunchButton(page, game);
    await expect(play).toBeEnabled();
    const cardWidth = (await card.boundingBox()).width;
    await preview.scrollIntoViewIfNeeded();
    await expect(preview).toHaveAttribute('src', previewImages[game]);
    await expect.poll(() => preview.evaluate(image => image.naturalWidth)).toBeGreaterThanOrEqual(640);
    const imageBox = await preview.boundingBox();
    expect(imageBox.width / cardWidth).toBeGreaterThan(0.89);
    expect(imageBox.width / imageBox.height).toBeCloseTo(1.6, 2);
    await expect(play).toHaveCSS('background-color', fill);
  }

  for (const [width, columns] of [[1920, 4], [1440, 4], [900, 3], [720, 2], [640, 1], [360, 1]]) {
    await page.setViewportSize({ width, height: 740 });
    const cards = catalog.locator('.ll-wordset-game-card:visible');
    await expect(cards).toHaveCount(games.length);
    const sizes = await cards.evaluateAll(elements => elements.map(card => {
      const { left, right, top, bottom } = card.getBoundingClientRect();
      const play = card.querySelector('.ll-wordset-game-card__launch').getBoundingClientRect();
      return { left, right, top, bottom, play: { left: play.left, right: play.right, height: play.height } };
    }));
    const firstRow = sizes.filter(card => Math.abs(card.top - sizes[0].top) < 1);
    expect(firstRow, `first-row cards at ${width}px`).toHaveLength(columns);
    expect(sizes[columns].top).toBeGreaterThanOrEqual(sizes[0].bottom);
    for (const card of sizes) {
      expect(card.play.left).toBeGreaterThanOrEqual(card.left);
      expect(card.play.right).toBeLessThanOrEqual(card.right);
      expect(card.play.height).toBeGreaterThanOrEqual(44);
    }
  }
  expect((await gameCard(page, 'space-shooter').locator('img').boundingBox()).width).toBeGreaterThan(250);

  await gameLaunchButton(page, 'space-shooter').focus();
  await page.keyboard.press('Tab');
  const keyboardAction = gameLaunchButton(page, 'bubble-pop');
  await expect(keyboardAction).toBeFocused();
  await expect(keyboardAction).toHaveCSS('outline-style', 'solid');
  expect(await keyboardAction.evaluate(button => parseFloat(getComputedStyle(button).outlineWidth))).toBeGreaterThanOrEqual(2);
});

for (const [slug, title] of [['line-up', 'Line Up'], ['unscramble', 'Unscramble']]) {
  test(`${title} preview starts when visible and honors reduced motion`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 440 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    const base = 'https://example.test/game-previews/';
    const still = base + 'game-preview-' + slug + '-opening.webp';
    const animation = base + 'game-preview-' + slug + '-loop.webp';
    let releaseClip;
    const delayClip = new Promise(resolve => { releaseClip = resolve; });
    let clipRequests = 0;
    await page.route(base + '*.webp', async route => {
      const url = route.request().url();
      if (url === animation) {
        clipRequests += 1;
        await delayClip;
      }
      return route.fulfill({ contentType: 'image/webp', path: path.resolve(__dirname, '../../../media', url.slice(base.length)) });
    });
    await mountGamesPage(page, { isLoggedIn: true, configOverrides: { games: {
      previewImages: { [slug]: still },
      previewAnimations: { [slug]: animation },
      catalog: { [slug]: { title } }
    } } });
    const card = gameCard(page, slug);
    await expect(card).toBeVisible();
    const source = card.locator('picture source');
    const preview = card.locator('picture img');
    await expect(source).not.toHaveAttribute('srcset');
    await preview.scrollIntoViewIfNeeded();
    await expect(source).toHaveAttribute('srcset', animation);
    await expect.poll(() => preview.evaluate(image => image.currentSrc)).toBe(still);
    expect(clipRequests).toBe(0);
    await preview.evaluate(image => image.decode());
    const staticPaint = await preview.screenshot();
    try {
      await page.emulateMedia({ reducedMotion: 'no-preference' });
      await expect.poll(() => clipRequests).toBe(1);
      expect((await preview.screenshot()).equals(staticPaint)).toBe(true);
    } finally {
      releaseClip();
    }
    await expect.poll(() => preview.evaluate(image => image.currentSrc)).toBe(animation);
    expect(clipRequests).toBe(1);
  });
}

test('each preview holds its result and fades back to the exact opening frame before looping', () => {
  function readChunks(bytes) {
    // Skip the RIFF container header and walk the padded WebP chunks.
    const chunks = [];
    for (let offset = 12; offset + 8 <= bytes.length;) {
      const size = bytes.readUInt32LE(offset + 4);
      chunks.push({
        name: bytes.toString('ascii', offset, offset + 4),
        data: bytes.subarray(offset + 8, offset + 8 + size)
      });
      offset += 8 + size + (size % 2);
    }
    return chunks;
  }
  const previewStems = ['space-shooter', 'bubble-pop', 'line-up', 'unscramble', 'busy-pictures-cow', 'speaking-stack-drop'];
  for (const stem of previewStems) {
    const asset = kind => fs.readFileSync(path.resolve(__dirname, '../../../media', 'game-preview-' + stem + '-' + kind + '.webp'));
    const chunks = readChunks(asset('loop'));
    const animationHeader = chunks.find(chunk => chunk.name === 'ANIM').data;
    const frames = chunks.filter(chunk => chunk.name === 'ANMF').map(chunk => chunk.data);
    const durations = frames.map(frame => frame.readUIntLE(12, 3));
    expect(animationHeader.readUInt16LE(4), stem).toBe(0);
    const result = durations.lastIndexOf(1000);
    expect(result, stem).toBeGreaterThan(0);
    const fadeDurations = durations.slice(result + 1);
    expect(fadeDurations.length, stem).toBeGreaterThan(1);
    const fadeDuration = fadeDurations.reduce((total, duration) => total + duration, 0);
    expect(fadeDuration, stem).toBeGreaterThanOrEqual(200);
    expect(fadeDuration, stem).toBeLessThanOrEqual(450);

    const posterImage = asset('opening').subarray(12);
    for (const frame of [frames[0], frames.at(-1)]) {
      expect(frame.readUIntLE(0, 3), stem).toBe(0);
      expect(frame.readUIntLE(3, 3), stem).toBe(0);
      expect([frame.readUIntLE(6, 3) + 1, frame.readUIntLE(9, 3) + 1], stem).toEqual([640, 400]);
      // Both ends of the loop reuse the poster image bitstream.
      expect(posterImage.equals(frame.subarray(16)), stem).toBe(true);
    }
    const resultImage = frames[result].subarray(16);
    expect(resultImage.equals(posterImage), stem).toBe(false);
    expect(frames.slice(result + 1, -1).some(frame => {
      const image = frame.subarray(16);
      return !image.equals(resultImage) && !image.equals(posterImage);
    }), stem).toBe(true);
  }
});

test('a phone swipe over Play scrolls the catalog and keeps its shared launch color', async ({ browser, browserName }) => {
  test.skip(browserName !== 'chromium', 'Native touchscreen drag uses the Chromium input protocol.');
  const context = await browser.newContext({ viewport: { width: 360, height: 450 }, isMobile: true, hasTouch: true });
  try {
    const page = await context.newPage();
    await mountGamesPage(page, {
      isLoggedIn: true,
      configOverrides: { games: { catalog: {
        unscramble: { slug: 'unscramble', title: 'Unscramble' },
        'speaking-practice': { slug: 'speaking-practice', title: 'Speaking Practice' }
      } } }
    });
    const play = gameLaunchButton(page, 'bubble-pop');
    await expect(play).toBeEnabled();
    const card = gameCard(page, 'bubble-pop');
    await expect(card.locator('[data-ll-wordset-game-count]')).toBeHidden();
    const status = card.locator('[data-ll-wordset-game-status]');
    await expect(status).toBeVisible();
    const statusBox = await status.boundingBox();
    const actionBox = await play.boundingBox();
    expect(statusBox.x + statusBox.width).toBeLessThanOrEqual(actionBox.x);
    expect(statusBox.y).toBeLessThan(actionBox.y + actionBox.height);
    expect(actionBox.y).toBeLessThan(statusBox.y + statusBox.height);
    await play.evaluate(button => button.scrollIntoView({ block: 'center' }));
    const box = await play.boundingBox();
    expect(box.height).toBeGreaterThanOrEqual(44);
    const start = { x: box.x + box.width / 2, y: box.y + box.height / 2 };
    const readFill = () => play.evaluate(button => getComputedStyle(button).backgroundColor);
    const fill = await readFill();
    const initialScroll = await page.evaluate(() => window.scrollY);
    const touch = await context.newCDPSession(page);
    await touch.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [start] });
    expect(await readFill()).toBe(fill);
    for (const dy of [12, 44, 88, 120]) {
      await touch.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: start.x, y: start.y - dy }] });
    }
    await touch.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(initialScroll);
    await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeHidden();
    expect(await readFill()).toBe(fill);
  } finally {
    await context.close();
  }
});

test('play opens a fullscreen game popup without page chrome', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, { isLoggedIn: true });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('bubble-pop');
  });
  await waitForActivePrompt(page, 'bubble-pop');

  await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeVisible();

  const modalState = await page.evaluate(() => {
    const dialog = document.querySelector('[data-ll-wordset-game-run-dialog]');
    const stage = document.querySelector('[data-ll-wordset-game-stage]');
    const rect = dialog ? dialog.getBoundingClientRect() : null;
    return {
      backCount: dialog ? dialog.querySelectorAll('[data-ll-wordset-games-back]').length : 0,
      titleCount: dialog ? dialog.querySelectorAll('[data-ll-wordset-games-page-title]').length : 0,
      width: rect ? Math.round(rect.width) : 0,
      height: rect ? Math.round(rect.height) : 0,
      stageWidth: stage ? Math.round(stage.getBoundingClientRect().width) : 0,
      viewportWidth: window.innerWidth || 0,
      viewportHeight: window.innerHeight || 0,
      htmlLocked: document.documentElement.classList.contains('ll-wordset-game-run-modal-open'),
      bodyLocked: document.body.classList.contains('ll-wordset-game-run-modal-open')
    };
  });

  expect(modalState.backCount).toBe(0);
  expect(modalState.titleCount).toBe(0);
  expect(modalState.htmlLocked).toBe(true);
  expect(modalState.bodyLocked).toBe(true);
  expect(modalState.width).toBeGreaterThanOrEqual(modalState.viewportWidth - 4);
  expect(modalState.height).toBeGreaterThanOrEqual(modalState.viewportHeight - 4);
  expect(modalState.stageWidth).toBeLessThanOrEqual(modalState.width);

  await closeRunPopup(page);
});

test('game keyboard focus stays in the run or pause overlay and returns to Play on exit', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true });
  const launch = gameLaunchButton(page, 'space-shooter');
  const dialog = page.locator('[data-ll-wordset-game-run-dialog]');
  const playAudio = page.locator('[data-ll-wordset-game-replay-audio]');
  const pause = page.locator('[data-ll-wordset-game-pause-toggle]');
  const resume = page.locator('[data-ll-wordset-game-replay]');
  const quit = page.locator('[data-ll-wordset-game-return]');
  const right = page.locator('[data-ll-wordset-game-control="right"]');
  const fire = page.locator('[data-ll-wordset-game-control="fire"]');
  const header = page.locator('.ll-wordset-subpage-head');
  await header.evaluate((element) => element.setAttribute('inert', ''));
  await expect(launch).toBeEnabled();
  await launch.press('Enter');
  await waitForActivePrompt(page, 'space-shooter');
  const run = await page.evaluateHandle(() => window.LLWordsetGames.__ctx.run);
  await page.keyboard.press('Enter');
  expect(await page.evaluate((initial) => window.LLWordsetGames.__ctx.run === initial, run)).toBe(true);
  await launch.evaluate((button) => button.focus());
  await expect(dialog).toBeFocused();

  await page.keyboard.press('Shift+Tab');
  await expect(right).toBeFocused();
  await page.keyboard.down('Space');
  await expect(right).toHaveClass(/is-active/);
  await expect(fire).not.toHaveClass(/is-active/);
  await page.keyboard.up('Space');
  await expect(right).not.toHaveClass(/is-active/);
  await page.keyboard.press('Tab');
  await expect(playAudio).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(pause).toBeFocused();
  await page.keyboard.press('Space');
  await expect(resume).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(quit).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(resume).toBeFocused();
  await page.keyboard.press('Space');
  await expect(dialog).toBeFocused();
  await page.keyboard.down('Space');
  await expect(fire).toHaveClass(/is-active/);
  await page.keyboard.up('Space');
  await expect(fire).not.toHaveClass(/is-active/);

  page.once('dialog', (confirmation) => confirmation.accept());
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(launch).toBeFocused();
  await expect(header).toHaveAttribute('inert', '');
});

test('space shooter keeps touch controls visible on short mobile viewports', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 520 });
  await mountGamesPage(page, { isLoggedIn: true });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('space-shooter');
  });
  await waitForActivePrompt(page, 'space-shooter');

  const controlsRect = await page.evaluate(() => {
    const controls = document.querySelector('[data-ll-wordset-game-controls]');
    const stage = document.querySelector('[data-ll-wordset-game-stage]');
    if (!controls || !stage) {
      return null;
    }

    const controlsRect = controls.getBoundingClientRect();
    const stageRect = stage.getBoundingClientRect();
    return {
      controlsTop: Math.round(controlsRect.top),
      controlsBottom: Math.round(controlsRect.bottom),
      controlsHeight: Math.round(controlsRect.height),
      stageBottom: Math.round(stageRect.bottom),
      viewportHeight: window.innerHeight || 0,
      hidden: controls.hasAttribute('hidden')
    };
  });

  expect(controlsRect).toBeTruthy();
  expect(controlsRect.hidden).toBe(false);
  expect(controlsRect.controlsHeight).toBeGreaterThan(40);
  expect(controlsRect.controlsBottom).toBeLessThanOrEqual(controlsRect.viewportHeight);
  expect(controlsRect.controlsBottom).toBeLessThanOrEqual(controlsRect.stageBottom + 1);

  await closeRunPopup(page);
});

test('Frog Pond retains a goal word when its picture is shared with another candidate', async ({page}) => {
  const words = buildLargeSpaceShooterWords(10).map((word, i) => ({
    ...word, image: buildSvgImage(200 + i, 160, '#257259'),
  }));
  words.at(-1).image = words[0].image;
  words.at(-1).game_priority = 3;
  await mountGamesPage(page, {
    isLoggedIn: true, directPictureGame: true, words,
    configOverrides: {games:{frogPond:{assets:'/', text:{title:'Frog Pond'}}}},
  });
  await page.evaluate(() => {
    window.LLFrogPond = {open({words}) {
      window.pondCards = words.map(({id, game_priority}) => [id, game_priority]);
      return () => {};
    }};
  });
  await page.getByRole('button', {name:'Frog Pond'}).click();
  await expect.poll(() => page.evaluate(() => window.pondCards?.length)).toBe(words.length - 1);
  const cards = await page.evaluate(() => window.pondCards);
  expect(cards[0]).toEqual([words.at(-1).id, 3]);
  expect(cards.map(([id]) => id)).not.toContain(words[0].id);
});

for (const slug of ['space-shooter', 'bubble-pop', 'speaking-practice', 'speaking-stack']) {
  test(slug + ' starts with eligible goal words before applying its usual fallback preference', async ({page}) => {
    const speaking = slug.startsWith('speaking-');
    const words = buildSpeakingStackWords(30).map((word, i) => ({
      ...word, option_blocked_ids: [], similar_word_id: '',
      image: buildSvgImage(200 + i, 160, '#257259'),
      progress_status: (i < 25) === speaking ? 'mastered' : 'studied',
      game_priority: i >= 25 ? i - 24 : 0,
    }));
    await mountGamesPage(page, {
      isLoggedIn: true, words,
      configOverrides: {games: {catalog: {[slug]: {slug, title: slug}}}},
    });
    await page.locator('[data-ll-wordset-game-length-option][data-word-count="20"]').click();
    await gameLaunchButton(page, slug).click();
    if (!speaking) await waitForActivePrompt(page, slug);
    await page.waitForFunction(slug => {
      const run = window.LLWordsetGames.__ctx.run;
      return run?.slug === slug && (run.prompt || slug === 'speaking-stack');
    }, slug);
    const {targets, first} = await page.evaluate(() => {
      const run = window.LLWordsetGames.__ctx.run;
      return {
        targets: (run.slug.startsWith('speaking-') ? run.words : run.playableTargets).map(w => w.id),
        first: run.slug === 'speaking-stack' ? run.words[0].id : run.prompt.target.id,
      };
    });
    expect(new Set(targets).size).toBe(20);
    expect(targets).toEqual(expect.arrayContaining(words.slice(-5).map(w => w.id)));
    expect(first).toBe(words.at(-1).id);
  });
}

test('Line Up prioritizes whole goal sequences without reordering their words', async ({page}) => {
  const [first] = buildLineupSequences();
  const next = {...first, category_id:89, game_priority:4, words:first.words.slice().reverse()};
  await mountGamesPage(page, {
    isLoggedIn:true, lineupSequences:[first, next],
    configOverrides:{games:{catalog:{'line-up':{slug:'line-up', title:'Line Up'}}}},
  });
  await gameLaunchButton(page, 'line-up').click();
  await expect.poll(() => page.evaluate(() => window.LLWordsetGames.__ctx.run?.sequences.map(sequence =>
    sequence.words.map(w => w.id)))).toEqual([[304,303,302,301], [301,302,303,304]]);
});

test('Unscramble caps its launch pool after checking goal priority and tile eligibility', async ({page}) => {
  const unscrambleWords = buildUnscrambleWords().map((word, i) => ({...word, game_priority: i}));
  unscrambleWords[4].unscramble_units = [];
  await mountGamesPage(page, {
    isLoggedIn:true, unscrambleWords,
    configOverrides: {games: {
      catalog: {unscramble: {slug:'unscramble', title:'Unscramble'}},
      unscramble: {minimumWordCount:1, maxLoadedWords:2},
    }},
  });
  await gameLaunchButton(page, 'unscramble').click();
  await expect.poll(() => page.evaluate(() => window.LLWordsetGames.__ctx.run?.words.map(w => w.id))).toEqual([404, 403]);
});

test('a selected 20-word picture game keeps all five in-progress targets and fills with learned words', async ({ page }) => {
  const words = buildLargeSpaceShooterWords(60).map((word, i) => ({
    ...word, progress_status: i >= 55 ? 'studied' : 'mastered',
    image: buildSvgImage(180 + i, 180, '#437398')
  }));
  await mountGamesPage(page, { isLoggedIn: true, words });
  await page.locator('[data-ll-wordset-game-length-option][data-word-count="20"]').click();
  await gameLaunchButton(page, 'space-shooter').click();
  await waitForActivePrompt(page, 'space-shooter');
  const targets = await page.evaluate(() => window.LLWordsetGames.__ctx.run.playableTargets.map(w => w.id));
  expect(new Set(targets).size).toBe(20);
  expect(targets).toEqual(expect.arrayContaining(words.slice(-5).map(w => w.id)));
});

test('game length selector defaults to 50 and a selected run ends in a win overlay', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildLargeSpaceShooterWords(60),
    audioLoadDelayMs: 15,
    promptAudioDurationSeconds: 0.2,
    spaceShooterOverrides: {
      introRampStartFactor: 1
    }
  });

  await expect(page.locator('[data-ll-wordset-game-length-option][data-word-count="50"]')).toHaveAttribute('aria-pressed', 'true');
  await page.locator('[data-ll-wordset-game-length-option][data-word-count="20"]').click();
  await expect(page.locator('[data-ll-wordset-game-length-option][data-word-count="20"]')).toHaveAttribute('aria-pressed', 'true');

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('space-shooter');
  });
  await waitForActivePrompt(page, 'space-shooter');

  const initialRunState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(initialRunState.totalRounds).toBe(20);
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.finishesPool)).toBe(false);

  await resolveCorrectRounds(page, 'space-shooter', 20);

  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('You win');
  await expect(page.locator('[data-ll-picture-results] span')).toHaveText(['✓20', '↻0']);
  await expect(page.locator('[data-ll-game-learn]')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-game-replay]')).toHaveText('New game');
  await expect(page.locator('[data-ll-wordset-game-return]')).toHaveText('Back to games');
  await expect(page.locator('[data-ll-wordset-game-replay]')).toBeFocused();
  await page.keyboard.press('Enter');
  await waitForActivePrompt(page, 'space-shooter');
  await expect(page.locator('[data-ll-wordset-game-run-dialog]')).toBeFocused();
  await closeRunPopup(page);
  await expect(gameLaunchButton(page, 'space-shooter')).toBeFocused();
});

for (const staleBack of [false, true]) {
  test('a completed catalog game returns to its named wordset' + (staleBack ? ' after a stale Games return hint' : ''), async ({page}) => {
    const home = 'https://learner.example.test/bingol-merkez/';
    const catalog = home + 'games/';
    const gamesUrl = staleBack ? catalog + '?ll_wordset_back=' + encodeURIComponent(catalog) : catalog;
    await page.route(home, route => route.fulfill({contentType:'text/html; charset=utf-8',
      body:'<meta charset="utf-8"><h1>Bing&ouml;l Merkez</h1><a href="' + gamesUrl + '">Games</a>'}));
    await page.route(gamesUrl, route => route.fulfill({contentType:'text/html', body:'<h1>Games</h1>'}));
    await page.goto(home);
    await page.getByRole('link', {name:'Games'}).click();
    await expect(page).toHaveURL(gamesUrl);
    await mountGamesPage(page, {
      isLoggedIn:true, audioLoadDelayMs:15, promptAudioDurationSeconds:0.15,
      configOverrides:{wordsetSlug:'bingol-merkez', wordsetName:'Bingöl Merkez', links:{settings:home + 'settings/'}},
      wordsetBack:{href:home, title:'Bingöl Merkez', label:'Back to Bingöl Merkez'}
    });
    const launch = async () => {
      await gameLaunchButton(page, 'space-shooter').click();
      await waitForActivePrompt(page, 'space-shooter');
    };
    if (!staleBack) {
      await launch();
      await page.locator('[data-ll-wordset-game-pause-toggle]').click();
      await expectGameExit(page, () => page.getByRole('button', {name:'Back to games'}).click());
      await expect(page).toHaveURL(gamesUrl);
      await launch();
      await expectGameExit(page, () => page.evaluate(() => history.back()));
      await expect(page).toHaveURL(gamesUrl);
    }
    await launch();
    if (staleBack) {
      await page.evaluate(() => {
        window.LLWordsetGames.__ctx.run.lives = 1;
        window.LLWordsetGames.__debug.resolvePrompt('wrong');
      });
    } else {
      const rounds = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().totalRounds);
      await resolveCorrectRounds(page, 'space-shooter', rounds);
    }
    const overlay = page.locator('[data-ll-wordset-game-overlay]');
    await expect(overlay).toHaveAttribute('data-ll-wordset-game-overlay-mode', 'game-over');
    await overlay.getByRole('button', {name:'Back to Bingöl Merkez'}).click({timeout:4000});
    await expect(page).toHaveURL(home);
    await expect(page.getByRole('heading', {name:'Bingöl Merkez'})).toBeVisible();
  });
}

test('a completed game without a same-site wordset destination offers the Games catalog', async ({page}) => {
  await openCatalogHistoryEntry(page);
  const catalog = page.url();
  await mountGamesPage(page, {isLoggedIn:true,
    wordsetBack:{href:'https://unrelated.example.test/', title:'Test Wordset', label:'Back to Test Wordset'}});
  await gameLaunchButton(page, 'space-shooter').click();
  await waitForActivePrompt(page, 'space-shooter');
  await page.evaluate(() => {
    window.LLWordsetGames.__ctx.run.lives = 1;
    window.LLWordsetGames.__debug.resolvePrompt('wrong');
  });
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toHaveAttribute('data-ll-wordset-game-overlay-mode', 'game-over');
  await expectGameExit(page, () => page.getByRole('button', {name:'Back to games'}).click());
  await expect(page).toHaveURL(catalog);
});

test('the named return after an offline game switches to the study view in the same document', async ({page}) => {
  const url = 'https://offline.example.test/pack/index.html';
  await page.route(url, route => route.fulfill({contentType:'text/html', body:'<body></body>'}));
  await page.goto(url);
  await mountGamesPage(page, {isLoggedIn:true, offlineShell:true, words:buildLargeSpaceShooterWords(15).slice(7),
    wordsetBack:{href:'#ll-offline-study-view', title:'Bingöl Merkez', label:'Back to Bingöl Merkez'}});
  await page.evaluate(() => {
    const games = document.querySelector('[data-ll-wordset-page]');
    games.id = 'll-offline-games-view';
    games.dataset.llOfflineView = 'games';
    games.insertAdjacentHTML('beforebegin', '<section id="ll-offline-study-view" data-ll-offline-view="study">'
      + '<button data-ll-offline-view-toggle data-target-view="games">Games</button></section>');
    const cfg = window.llWordsetPageData;
    const words = window.__gameBootstrapWords.map(word => ({...word, category_id:11, category_ids:[11],
      practice_recording_types:['isolation'], audio_files:[{url:'./audio/' + word.id + '.mp3', recording_type:'isolation'}]}));
    window.llToolsOfflineData = {
      flashcards:{wordset:'bingol-merkez', wordsetIds:[77], categories:[{id:11, name:'Animals'}]},
      games:{...cfg.games, i18n:cfg.i18n, starterCategoryId:11, catalog:{'space-shooter':{
        slug:'space-shooter', words, launchable:true, minimum_word_count:5, category_ids:[11]
      }}}
    };
  });
  await page.addScriptTag({path:path.resolve(__dirname, '../../../offline-app/offline-app.js')});
  const study = page.locator('#ll-offline-study-view');
  const games = page.locator('#ll-offline-games-view');
  await study.getByRole('button', {name:'Games'}).click();
  await expect(games).toBeVisible({timeout:4000});
  await expect(gameLaunchButton(page, 'space-shooter')).toBeEnabled({timeout:4000});
  await gameLaunchButton(page, 'space-shooter').click();
  await waitForActivePrompt(page, 'space-shooter');
  await page.evaluate(() => {
    window.LLWordsetGames.__ctx.run.lives = 1;
    window.LLWordsetGames.__debug.resolvePrompt('wrong');
  });
  await games.getByRole('button', {name:'Back to Bingöl Merkez'}).click({timeout:4000});
  await expect(study).toBeVisible();
  await expect(games).toBeHidden();
  await expect(page).toHaveURL(url);
  await study.getByRole('button', {name:'Games'}).click();
  await expect(gameLaunchButton(page, 'space-shooter')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeHidden();
});

test('game popup blocks pinch-style zoom and closes directly on Backspace or browser Back', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, { isLoggedIn: true });
  const catalogUrl = page.url();

  const launch = async () => {
    await page.evaluate(() => window.LLWordsetGames.__debug.launch('space-shooter'));
    await waitForActivePrompt(page, 'space-shooter');
    await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeVisible();
  };
  await launch();

  const guardState = await page.evaluate(() => {
    const dispatchTouch = (type, points) => {
      const event = new Event(type, { bubbles: true, cancelable: true });
      Object.defineProperty(event, 'touches', {
        configurable: true,
        value: points.map(([clientX, clientY]) => ({ clientX, clientY }))
      });
      document.dispatchEvent(event);
      return event.defaultPrevented;
    };

    const wheelEvent = new WheelEvent('wheel', {
      bubbles: true,
      cancelable: true,
      ctrlKey: true,
      deltaY: 120
    });
    document.dispatchEvent(wheelEvent);

    return {
      pinchStartBlocked: dispatchTouch('touchstart', [[0, 0], [100, 0]]),
      pinchGrowBlocked: dispatchTouch('touchmove', [[0, 0], [120, 0]]),
      ctrlWheelBlocked: wheelEvent.defaultPrevented,
      htmlGuard: document.documentElement.classList.contains('ll-tools-wordset-game-guard-active'),
      bodyGuard: document.body.classList.contains('ll-tools-wordset-game-guard-active')
    };
  });

  expect(guardState.pinchStartBlocked).toBe(true);
  expect(guardState.pinchGrowBlocked).toBe(true);
  expect(guardState.ctrlWheelBlocked).toBe(true);
  expect(guardState.htmlGuard).toBe(true);
  expect(guardState.bodyGuard).toBe(true);

  const expectKeyboardExit = async (exit) => {
    await expectGameExit(page, exit);
    await expect(page).toHaveURL(catalogUrl);
    await expect(page.locator('body')).not.toHaveClass(/ll-wordset-game-run-modal-open/);
    await expect(page.locator('body')).not.toHaveClass(/ll-tools-wordset-game-guard-active/);
  };
  await expectKeyboardExit(() => page.keyboard.press('Backspace'));
  await launch();
  await expectKeyboardExit(() => page.goBack());
});

test('backdrop and dialog background return directly to the games catalog', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, { isLoggedIn: true });

  for (const selector of ['[data-ll-wordset-game-run-dismiss]', '[data-ll-wordset-game-run-dialog]']) {
    await page.evaluate(() => window.LLWordsetGames.__debug.launch('bubble-pop'));
    await waitForActivePrompt(page, 'bubble-pop');
    await expectGameExit(page, () => page.locator(selector).dispatchEvent('click'));
  }
});

test('space shooter auto-replays the prompt once after a short pause', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    audioLoadDelayMs: 20,
    promptAudioDurationSeconds: 0.35,
    promptAutoReplayGapMs: 120,
    spaceShooterOverrides: {
      introRampStartFactor: 1
    }
  });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch();
  });

  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.promptId && run.promptAudioDurationMs > 0 && run.promptAutoReplayDelayMs > 0);
  });

  const replayTiming = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(replayTiming.promptAutoReplaySafeLineGated).toBe(true);
  expect(replayTiming.promptSafeLineCrossDelayMs).toBeGreaterThan(replayTiming.promptAutoReplayBaseDelayMs);
  expect(replayTiming.promptAutoReplayDelayMs).toBeGreaterThan(replayTiming.promptSafeLineCrossDelayMs);

  await page.waitForTimeout(replayTiming.promptAutoReplayBaseDelayMs + 500);
  const earlyPromptPlayCount = await page.evaluate(() =>
    window.__audioEventLog.filter((entry) => entry.startsWith('prompt:') && !entry.endsWith('-ended')).length
  );
  expect(earlyPromptPlayCount).toBe(1);

  await page.waitForFunction(() => {
    const events = Array.isArray(window.__audioEventLog) ? window.__audioEventLog : [];
    return events.filter((entry) => entry.startsWith('prompt:') && !entry.endsWith('-ended')).length >= 2;
  }, null, { timeout: Math.max(7000, replayTiming.promptAutoReplayDelayMs + 2000) });

  const promptEvents = await page.evaluate(() =>
    window.__audioEventLog.filter((entry) => entry.startsWith('prompt:'))
  );
  const firstPromptPlay = promptEvents.findIndex((entry) => !entry.endsWith('-ended'));
  const firstPromptEnd = promptEvents.findIndex((entry, index) => index > firstPromptPlay && entry.endsWith('-ended'));
  const secondPromptPlay = promptEvents.findIndex((entry, index) => index > firstPromptEnd && !entry.endsWith('-ended'));
  expect(firstPromptPlay).toBeGreaterThanOrEqual(0);
  expect(firstPromptEnd).toBeGreaterThan(firstPromptPlay);
  expect(secondPromptPlay).toBeGreaterThan(firstPromptEnd);

  await page.waitForTimeout(700);
  const replayedPromptCount = await page.evaluate(() =>
    window.__audioEventLog.filter((entry) => entry.startsWith('prompt:') && !entry.endsWith('-ended')).length
  );
  expect(replayedPromptCount).toBe(2);
});

test('wrong answers replay the prompt quickly and never cost more than one life for that prompt', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    audioLoadDelayMs: 15,
    promptAudioDurationSeconds: 0.35,
    spaceShooterOverrides: {
      introRampStartFactor: 1
    }
  });

  for (const slug of ['space-shooter', 'bubble-pop']) {
    await page.evaluate((requestedSlug) => {
      window.LLWordsetGames.__debug.launch(requestedSlug);
    }, slug);
    await waitForActivePrompt(page, slug);

    await page.evaluate(() => {
      window.__audioEventLog = [];
      window.LLWordsetGames.__debug.resolvePrompt('wrong');
    });

    const wrongCue = slug === 'bubble-pop' ? 'wrong-answer' : 'wrong-feedback';
    await page.waitForFunction((cue) => {
      const events = Array.isArray(window.__audioEventLog) ? window.__audioEventLog : [];
      return events.includes(cue)
        && events.includes(cue + '-ended')
        && events.some((entry) => entry.startsWith('prompt:') && !entry.endsWith('-ended'));
    }, wrongCue, { timeout: 5000 });

    const audioEventsAfterWrong = await page.evaluate(() => window.__audioEventLog.slice());
    const wrongFeedbackIndex = audioEventsAfterWrong.indexOf(wrongCue);
    const wrongFeedbackEndedIndex = audioEventsAfterWrong.indexOf(wrongCue + '-ended');
    const replayedPromptIndex = audioEventsAfterWrong.findIndex((entry, index) =>
      index > wrongFeedbackIndex
      && entry.startsWith('prompt:')
      && !entry.endsWith('-ended')
    );

    expect(wrongFeedbackIndex).toBeGreaterThanOrEqual(0);
    expect(wrongFeedbackEndedIndex).toBeGreaterThan(wrongFeedbackIndex);
    expect(replayedPromptIndex).toBeGreaterThan(wrongFeedbackIndex);
    // Bubble Pop lets its standard cue finish. Space Shooter overlaps the hit sound.
    if (slug === 'bubble-pop') {
      expect(replayedPromptIndex).toBeGreaterThan(wrongFeedbackEndedIndex);
    } else {
      expect(replayedPromptIndex).toBeLessThan(wrongFeedbackEndedIndex);
    }

    const afterWrongState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
    expect(afterWrongState).toBeTruthy();
    expect(afterWrongState.lives).toBe(2);

    await page.waitForTimeout(260);
    await page.evaluate(() => {
      window.LLWordsetGames.__debug.resolvePrompt('timeout');
    });

    await page.waitForFunction(({ expectedSlug, previousPromptId }) => {
      const run = window.LLWordsetGames.__debug.getRunState();
      return !!(run
        && run.slug === expectedSlug
        && run.promptId !== previousPromptId
        && run.targetWordId
        && !run.awaitingPrompt);
    }, {
      expectedSlug: slug,
      previousPromptId: afterWrongState.promptId
    });

    const afterTimeoutState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
    expect(afterTimeoutState.lives).toBe(2);

    if (slug === 'bubble-pop') {
      // By the next prompt, all bubbles from the timed-out round have cleared.
      expect(afterTimeoutState.cardSnapshot.length).toBeGreaterThan(0);
      expect(afterTimeoutState.cardSnapshot.every(card => card.promptId === afterTimeoutState.promptId)).toBe(true);
    }

    await closeRunPopup(page);
    await expect(page.locator('[data-ll-wordset-games-catalog]')).toBeVisible();
  }
});

test('stalled feedback playback cannot block the next prompt or repeat an answer', async ({ page }) => {
  await page.clock.install();
  await mountGamesPage(page, { isLoggedIn: true, bubblePopOverrides: { assetPreloadTimeoutMs: 1500 } });
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');
  await page.evaluate(() => {
    const play = Audio.prototype.play;
    Audio.prototype.play = function () {
      if (!this.src.includes('bubble-pop.mp3')) return play.call(this);
      this.paused = false;
      return new Promise((_, reject) => { window.rejectFeedback = () => reject(new Error('late error')); });
    };
    window.LLWordsetGames.__debug.resolvePrompt('correct');
  });
  await page.waitForFunction(() => !!window.rejectFeedback);
  await page.clock.runFor(1800);
  await page.evaluate(() => window.rejectFeedback());
  const status = await page.evaluate(() => {
    const { run, feedbackAudio, feedbackPlaying } = window.LLWordsetGames.__ctx;
    return {
      prompt: run.prompt.promptId, resolved: run.promptsResolved, paused: run.paused, feedbackPlaying,
      stopped: feedbackAudio.paused, outcomes: window.__queuedProgressEvents.filter(e => e.type === 'word_outcome').length
    };
  });
  expect(status).toEqual({ prompt: 2, resolved: 1, paused: false, feedbackPlaying: false, stopped: true, outcomes: 1 });
});

test('correct feedback audio stays scoped to the active game after switching games', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    audioLoadDelayMs: 15,
    promptAudioDurationSeconds: 0.35,
    spaceShooterOverrides: {
      introRampStartFactor: 1
    }
  });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('space-shooter');
  });
  await waitForActivePrompt(page, 'space-shooter');

  await page.evaluate(() => {
    window.__audioEventLog = [];
    window.LLWordsetGames.__debug.resolvePrompt('correct');
  });
  await page.waitForFunction(() => {
    const events = Array.isArray(window.__audioEventLog) ? window.__audioEventLog : [];
    return events.includes('correct-feedback') && events.includes('correct-feedback-ended');
  });

  let audioEvents = await page.evaluate(() => window.__audioEventLog.slice());
  expect(audioEvents).toContain('correct-feedback');
  expect(audioEvents).not.toContain('bubble-pop-feedback');

  await closeRunPopup(page);

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('bubble-pop');
  });
  await waitForActivePrompt(page, 'bubble-pop');

  await page.evaluate(() => {
    window.__audioEventLog = [];
    window.LLWordsetGames.__debug.resolvePrompt('correct');
  });
  await page.waitForFunction(() => {
    const events = Array.isArray(window.__audioEventLog) ? window.__audioEventLog : [];
    return events.includes('bubble-pop-feedback') && events.includes('bubble-pop-feedback-ended');
  });

  audioEvents = await page.evaluate(() => window.__audioEventLog.slice());
  expect(audioEvents).toContain('bubble-pop-feedback');
  expect(audioEvents).not.toContain('correct-feedback');

  await closeRunPopup(page);

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('space-shooter');
  });
  await waitForActivePrompt(page, 'space-shooter');

  await page.evaluate(() => {
    window.__audioEventLog = [];
    window.LLWordsetGames.__debug.resolvePrompt('correct');
  });
  await page.waitForFunction(() => {
    const events = Array.isArray(window.__audioEventLog) ? window.__audioEventLog : [];
    return events.includes('correct-feedback') && events.includes('correct-feedback-ended');
  });

  audioEvents = await page.evaluate(() => window.__audioEventLog.slice());
  expect(audioEvents).toContain('correct-feedback');
  expect(audioEvents).not.toContain('bubble-pop-feedback');
});

test('Bubble Pop drifts offscreen at a steady speed and keeps the same answer time across screens', async ({ browser }) => {
  test.setTimeout(60000);
  const windows = [];
  for (const { viewport, minimumDiameter } of [
    { viewport: { width: 390, height: 844 }, minimumDiameter: 112 },
    { viewport: { width: 844, height: 390 }, minimumDiameter: 112 },
    { viewport: { width: 1920, height: 1080 }, minimumDiameter: 160 },
  ]) {
    const page = await browser.newPage({ viewport });
    try {
      await page.clock.install();
      await mountGamesPage(page, { isLoggedIn: true, promptAudioDurationSeconds: 1.2 });
      await expect(gameLaunchButton(page, 'bubble-pop')).toBeEnabled();
      await page.evaluate(() => {
        let seed = 42;
        Math.random = () => {
          seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
          return seed / 4294967296;
        };
        window.LLWordsetGames.__debug.launch('bubble-pop');
      });
      await waitForActivePrompt(page, 'bubble-pop');
      const started = await page.evaluate(() => {
        const games = window.LLWordsetGames;
        const run = games.__debug.getRunState();
        const board = document.querySelector('[data-ll-wordset-game-canvas]').getBoundingClientRect();
        const pictures = run.cardSnapshot.filter((card) => card.promptId === run.promptId);
        return {
          promptId: run.promptId,
          board: { x: board.x, y: board.y, width: board.width, height: board.height },
          simulation: { width: games.__ctx.run.width, height: games.__ctx.run.height },
          diameters: pictures.map((card) => Math.min(card.width, card.height)),
          at: performance.now()
        };
      });
      const { board, simulation, diameters } = started;
      const description = JSON.stringify({ viewport, board, simulation, diameters });
      expect(board.width, description).toBeGreaterThanOrEqual(viewport.width * 0.88);
      expect(board.height, description).toBeGreaterThanOrEqual(viewport.height * 0.78);
      expect(board.x + board.width, description).toBeLessThanOrEqual(viewport.width + 1);
      expect(board.y + board.height, description).toBeLessThanOrEqual(viewport.height + 1);
      expect(board.width, description).toBeCloseTo(simulation.width, 0);
      expect(board.height, description).toBeCloseTo(simulation.height, 0);
      expect(diameters, description).toHaveLength(4);
      expect(new Set(diameters).size, description).toBe(1);
      expect(diameters[0], description).toBeGreaterThanOrEqual(minimumDiameter);

      // Avoid rasterizing hundreds of full desktop frames during the virtual-clock check.
      await page.locator('[data-ll-wordset-game-canvas]').evaluate((canvas) => {
        canvas.width = 1;
        canvas.height = 1;
      });
      const now = await page.evaluate(() => Date.now());
      await page.clock.pauseAt(new Date(now + 150));
      const readRound = () => page.evaluate(promptId => {
        const run = window.LLWordsetGames.__ctx.run;
        const pictures = run.cards.filter(card => card.promptId === promptId).map(card => {
          const radius = Math.min(card.width, card.height) / 2;
          return {
            wordId: card.word.id,
            x: card.bubbleBaseX,
            y: card.bubbleBaseY,
            left: card.x + radius,
            right: run.width - card.x + radius,
            top: card.y + radius
          };
        });
        return {
          remainingMs: run.prompt.bubbleTimeRemainingMs,
          promptId: run.prompt.promptId,
          promptsResolved: run.promptsResolved,
          pictures,
          at: performance.now()
        };
      }, started.promptId);
      const edgeDistance = card => Math.min(card.left, card.right, card.top);
      const visible = card => edgeDistance(card) > 0;
      const motionSampleMs = 160;
      const measureMotion = async () => {
        const samples = [await readRound()];
        for (let i = 0; i < 4; i += 1) {
          await page.clock.runFor(motionSampleMs / 4);
          samples.push(await readRound());
        }
        const first = samples[0];
        const last = samples[samples.length - 1];
        const rates = new Map(first.pictures.map(card => {
          const positions = samples.map(sample => sample.pictures.find(picture => picture.wordId === card.wordId));
          const distance = positions.slice(1).reduce((total, position, index) => {
            const previous = positions[index];
            return total + Math.hypot(position.x - previous.x, position.y - previous.y);
          }, 0);
          return [card.wordId, distance / (first.remainingMs - last.remainingMs)];
        }));
        return { last, rates };
      };

      await page.clock.runFor(850);
      const early = await measureMotion();
      await page.clock.runFor(1400);
      const middle = await measureMotion();
      for (const sample of [early.last, middle.last]) {
        expect(sample.pictures, description).toHaveLength(4);
        expect(sample.pictures.every(visible), description).toBe(true);
      }

      await page.clock.runFor(Math.max(0, Math.floor(middle.last.remainingMs - 175 - motionSampleMs)));
      const late = await measureMotion();
      const atEdge = late.last;
      expect(atEdge.promptId, description).toBe(started.promptId);
      expect(atEdge.promptsResolved, description).toBe(0);
      expect(atEdge.pictures, description).toHaveLength(4);
      expect(atEdge.pictures.every(visible), description).toBe(true);

      for (const card of atEdge.pictures) {
        const speed = early.rates.get(card.wordId);
        expect(speed, description).toBeGreaterThan(0);
        for (const segment of [middle, late]) {
          const change = Math.abs(segment.rates.get(card.wordId) - speed);
          expect(change, description).toBeLessThanOrEqual(speed * 0.08 + 0.003);
        }

        // At the measured speed, the remaining travel should clear an edge by
        // the deadline. A quick exit applied on timeout cannot satisfy this.
        expect(edgeDistance(card), description).toBeLessThanOrEqual(speed * (atEdge.remainingMs + 16) + 4);
      }

      await page.clock.runFor(Math.ceil(atEdge.remainingMs) + 17);
      const timedOut = await readRound();
      expect(timedOut.promptsResolved, description).toBe(1);
      expect(timedOut.pictures.some(visible), description).toBe(false);
      windows.push({ viewport, elapsedMs: timedOut.at - started.at });

      await page.clock.runFor(500);
      const next = await readRound();
      expect(next.promptId, description).toBeGreaterThan(started.promptId);
      expect(next.pictures, description).toHaveLength(0);
    } finally {
      await page.close();
    }
  }

  const elapsed = windows.map(({ elapsedMs }) => elapsedMs);
  expect(Math.max(...elapsed) - Math.min(...elapsed), JSON.stringify(windows)).toBeLessThanOrEqual(350);
  for (const elapsedMs of elapsed) {
    expect(elapsedMs).toBeGreaterThan(5100);
    expect(elapsedMs).toBeLessThan(7000);
  }
});

test('Bubble Pop pairs the target with its category and two pictures from a related category', async ({ page }) => {
  const categories = [11, 11, 11, 22, 22, 22, 33, 33, 44];
  const duplicateImage = buildSvgImage(225, 180, '#0284c7');
  const words = buildLargeSpaceShooterWords(categories.length).map((word, index) => ({
    ...word,
    image: index === 3 || index === 4 ? duplicateImage : buildSvgImage(180 + index, 180, '#0284c7'),
    option_blocked_ids: [],
    similar_word_id: '',
    category_id: categories[index],
    category_ids: categories[index] === 44 ? [44, 11] : [categories[index]],
    category_name: 'Set ' + categories[index],
    category_names: ['Set ' + categories[index]],
    part_of_speech: [index < 6 ? 'noun' : 'verb']
  }));
  await mountGamesPage(page, {
    isLoggedIn: true,
    words,
    promptAudioDurationSeconds: 0.2,
    bubblePopOverrides: { maxLoadedWords: words.length }
  });
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');

  const pairedTargetIds = words.slice(0, -1).map(word => word.id);
  const pool = await page.evaluate(() => {
    const run = window.LLWordsetGames.__ctx.run;
    return { targets: run.playableTargets.map(word => word.id), choices: run.words.map(word => word.id) };
  });
  expect(new Set(pool.targets)).toEqual(new Set(pairedTargetIds));
  expect(pool.choices).toContain(words.at(-1).id);

  const targets = [];
  for (let index = 0; index < pairedTargetIds.length; index += 1) {
    const round = await page.evaluate(() => {
      const state = window.LLWordsetGames.__debug.getRunState();
      return {
        id: state.promptId,
        pictures: state.cardSnapshot.filter(card => card.promptId === state.promptId)
      };
    });
    expect(round.pictures).toHaveLength(4);
    const matching = round.pictures.filter(card => card.isTarget);
    expect(matching).toHaveLength(1);
    const [target] = matching;
    targets.push(target.wordId);
    const choices = round.pictures.map(card => card.wordId);
    expect(new Set(choices).size).toBe(4);
    expect(choices.includes(words[3].id) && choices.includes(words[4].id)).toBe(false);
    const otherCategories = round.pictures.filter(card => card.categoryId !== target.categoryId)
      .map(card => card.categoryId);
    expect(otherCategories).toHaveLength(2);
    expect(new Set(otherCategories).size).toBe(1);
    if (target.categoryId !== 33) {
      expect(round.pictures.map(card => card.categoryId).sort((a, b) => a - b)).toEqual([11, 11, 22, 22]);
    }

    if (index < pairedTargetIds.length - 1) {
      await page.evaluate(() => window.LLWordsetGames.__debug.resolvePrompt('correct'));
      await page.waitForFunction(previous => {
        const state = window.LLWordsetGames.__debug.getRunState();
        return state && state.promptId > previous && state.activeCardCount === 4 && !state.awaitingPrompt;
      }, round.id);
    }
  }
  expect(new Set(targets)).toEqual(new Set(pairedTargetIds));
});

test('Bubble Pop shows fresh prompts after short runs, relaunching, and reloading', async ({ page }) => {
  const url = 'https://catalog-games.example.test/wordsets/test-wordset/games/';
  await page.route(url, route => route.fulfill({ contentType: 'text/html', body: '<body></body>' }));
  await page.goto(url);
  const words = buildLargeSpaceShooterWords(24).map((word, index) => ({
    ...word,
    image: buildSvgImage(180 + index, 180, '#0284c7'),
    option_blocked_ids: [],
    similar_word_id: '',
    part_of_speech: ['noun']
  }));
  const config = {
    isLoggedIn: true,
    words,
    promptAudioDurationSeconds: 0.2,
    bubblePopOverrides: { maxLoadedWords: words.length }
  };
  const seen = new Set();

  async function mountForLearner(progressStorageScope) {
    await mountGamesPage(page, { ...config, configOverrides: { progressStorageScope } });
    await page.evaluate(() => {
      window.__bubbleLaunchHistory = [];
      const post = window.jQuery.post;
      window.jQuery.post = function (url, data) {
        if (data?.action === 'll_wordset_games_launch' && data.game_slug === 'bubble-pop') {
          window.__bubbleLaunchHistory.push(String(data.bubble_recent_word_ids || ''));
        }
        return post.call(this, url, data);
      };
    });
  }

  async function launchWithHistory(recent) {
    // Fix the shuffling so a fresh page would otherwise ask the same words.
    await page.evaluate(() => { Math.random = () => 0.45; });
    await gameLaunchButton(page, 'bubble-pop').click();
    await waitForActivePrompt(page, 'bubble-pop');
    const requested = await page.evaluate(() => window.__bubbleLaunchHistory.at(-1));
    expect(requested).toBe(recent.join(','));
  }

  async function playShortRun(count) {
    await launchWithHistory([...seen].reverse());
    for (let index = 0; index < count; index += 1) {
      const round = await page.evaluate(() => {
        const state = window.LLWordsetGames.__debug.getRunState();
        return {
          id: state.promptId,
          wordId: state.targetWordId,
          categoryIds: state.cardSnapshot.filter(card => card.promptId === state.promptId)
            .map(card => card.categoryId).sort((a, b) => a - b)
        };
      });
      expect(round.categoryIds).toEqual([11, 11, 22, 22]);
      expect(seen.has(round.wordId)).toBe(false);
      seen.add(round.wordId);

      // The last question was shown but left unanswered when the player exits.
      if (index < count - 1) {
        await page.evaluate(() => window.LLWordsetGames.__debug.resolvePrompt('correct'));
        await page.waitForFunction(previous => {
          const state = window.LLWordsetGames.__debug.getRunState();
          return state && state.promptId > previous && state.activeCardCount === 4 && !state.awaitingPrompt;
        }, round.id);
      }
    }
    // Loading a future round must not count as showing its prompt.
    await page.waitForFunction(() => !!window.LLWordsetGames.__ctx.run.nextPreparedPrompt);
    await closeRunPopup(page);
  }

  await mountForLearner('test-learner-a');
  await playShortRun(6);
  await playShortRun(5);
  await page.reload();
  await mountForLearner('test-learner-a');
  await playShortRun(5);
  expect(seen.size).toBe(16);

  // Sharing a browser does not share learned prompt history between accounts.
  await page.reload();
  await mountForLearner('test-learner-b');
  await launchWithHistory([]);
  expect(await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().targetWordId))
    .toBe([...seen][0]);
});

for (const hasMoreWords of [true, false]) {
  test(`Bubble Pop ${hasMoreWords ? 'refreshes' : 'reuses'} a cached word pool after an unanswered round`, async ({ page }) => {
    await openCatalogHistoryEntry(page);
    const words = buildLargeSpaceShooterWords(12).map((word, index) => ({
      ...word,
      image: buildSvgImage(180 + index, 180, '#0284c7'),
      category_id: index % 2 ? 11 : 22,
      category_ids: [index % 2 ? 11 : 22],
      option_blocked_ids: [],
      similar_word_id: ''
    }));
    const cap = 6;
    await mountGamesPage(page, {
      isLoggedIn: true,
      words,
      promptAudioDurationSeconds: 0.2,
      bubblePopOverrides: { maxLoadedWords: cap }
    });
    await page.evaluate(({ cap, hasMoreWords }) => {
      window.__bubblePoolRequests = [];
      const post = window.jQuery.post;
      window.jQuery.post = function (url, data) {
        const request = post.call(this, url, data);
        if (data?.action !== 'll_wordset_games_launch' || data.game_slug !== 'bubble-pop') return request;
        const offset = window.__bubblePoolRequests.length * cap;
        window.__bubblePoolRequests.push(String(data.bubble_recent_word_ids || ''));
        return request.then(response => {
          const game = response.data.game;
          game.available_word_count = hasMoreWords ? game.words.length : cap;
          game.words = game.words.slice(offset, offset + cap);
          game.launch_word_count = game.launch_word_cap = cap;
          return response;
        });
      };
    }, { cap, hasMoreWords });

    const play = gameLaunchButton(page, 'bubble-pop');
    await play.click();
    await waitForActivePrompt(page, 'bubble-pop');
    const first = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().targetWordId);
    await closeRunPopup(page);
    expect(await page.evaluate(() => window.__queuedProgressEvents)).toEqual([]);

    await play.click();
    await waitForActivePrompt(page, 'bubble-pop');
    const target = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().targetWordId);
    const loaded = hasMoreWords ? words.slice(cap) : words.slice(0, cap);
    expect(loaded.map(word => word.id)).toContain(target);
    expect(target).not.toBe(first);
    expect(await page.evaluate(() => window.__bubblePoolRequests)).toEqual(
      hasMoreWords ? ['', String(first)] : ['']
    );
  });
}

for (const [slug, title] of [['bubble-pop', 'Bubble Pop'], ['space-shooter', 'Space Shooter']]) {
  test(title + ' ends at the last fresh target across batches and opens learning', async ({ page }) => {
    await completePictureCycle(page, slug);
  });
}

async function completePictureCycle(page, slug) {
  const home = 'https://catalog-games.example.test/course/';
  await page.route(home + '**', route => route.fulfill({ contentType: 'text/html', body: '<body></body>' }));
  await page.goto(home + 'games/');
  const words = buildLargeSpaceShooterWords(12).map((word, i) => ({
    ...word, category_id: 11, category_ids: [11], option_blocked_ids: [], similar_word_id: '',
    image: buildSvgImage(180 + i, 180, '#0284c7')
  }));
  await mountGamesPage(page, { isLoggedIn: true, words, audioLoadDelayMs: 0, promptAudioDurationSeconds: 0.2 });
  await page.evaluate(({home, slug}) => {
    const ctx = window.LLWordsetGames.__ctx;
    ctx.learnUrl = home;
    ctx.progressStorageScope = 'finite';
    const game = slug === 'bubble-pop' ? 'bubble' : 'shooter';
    localStorage.setItem('ll-wordset-' + game + '-recent:77:finite',
      JSON.stringify({ shown: [], unavailable: [] }));
    window.cycleRequests = [];
    const post = window.jQuery.post;
    window.jQuery.post = function (url, data) {
      const result = post.call(this, url, data);
      if (data.action !== 'll_wordset_games_launch') return result;
      window.cycleRequests.push([data.game_slug, data.bubble_cycle_word_ids]);
      return result.then(response => {
        const entry = response.data.game;
        const seen = new Set(data.bubble_cycle_word_ids.split(',').map(Number));
        const fresh = entry.words.filter(w => !seen.has(w.id));
        entry.words = [...fresh, ...entry.words.filter(w => seen.has(w.id))].slice(0, 7);
        entry.bubble_cycle_remaining = fresh.length;
        entry.bubble_cycle_candidate_ids = entry.words.filter(w => !seen.has(w.id)).map(w => w.id);
        entry.available_word_count = 12;
        entry.launch_word_count = entry.words.length;
        entry.launch_word_cap = 7;
        return response;
      });
    };
  }, {home, slug});
  await gameLaunchButton(page, slug).click();
  await waitForActivePrompt(page, slug);
  if (slug === 'space-shooter') {
    expect(await page.evaluate(() => window.LLWordsetGames.__debug.resolvePrompt('wrong'))).toBe(true);
  }
  await resolveCorrectRounds(page, slug, 12);
  const results = page.locator('[data-ll-picture-results]');
  await expect(results).toBeVisible({ timeout: 7000 });
  const retries = slug === 'space-shooter' ? 1 : 0;
  await expect(results.getByRole('img', {name: 'Correct on the first try ' + (12 - retries)})).toBeVisible();
  await expect(results.getByRole('img', {name: 'To practice ' + retries})).toBeVisible();
  const batches = await page.evaluate(() => window.cycleRequests);
  expect(batches.map(batch => batch[0])).toEqual([slug, slug]);
  expect(batches[1][1].split(',')).toHaveLength(7);
  const history = await page.evaluate(() => ['bubble', 'shooter'].map(game =>
    JSON.parse(localStorage.getItem('ll-wordset-' + game + '-recent:77:finite'))?.shown.length || 0));
  expect(history).toEqual(slug === 'bubble-pop' ? [12, 0] : [0, 12]);
  await page.getByRole('button', { name: 'Learn new words' }).click();
  await expect(page).toHaveURL(home + '#ll-learn-new');
}

test('Bubble Pop loads another batch during play and visits the full pool before repeating prompts', async ({ page }) => {
  test.setTimeout(60000);
  const url = 'https://catalog-games.example.test/wordsets/test-wordset/bubble-cycle/';
  await page.route(url, route => route.fulfill({ contentType: 'text/html', body: '<body></body>' }));
  await page.goto(url);

  const total = 136;
  const batchSize = 24;
  const words = buildLargeSpaceShooterWords(total).map((word, index) => {
    const categoryId = index % 2 ? 11 : 22;
    return {
      ...word,
      image: buildSvgImage(180 + index, 180, '#0284c7'),
      game_priority: (index + 1) % batchSize === 0 ? 3 : 0,
      category_id: categoryId,
      category_ids: [categoryId],
      option_blocked_ids: [],
      similar_word_id: ''
    };
  });
  const expected = new Set(words.map(word => word.id));
  const shown = new Set();

  async function mountCycle() {
    await mountGamesPage(page, {
      isLoggedIn: true,
      words,
      audioLoadDelayMs: 0,
      promptAudioDurationSeconds: 0.2,
      bubblePopOverrides: { maxLoadedWords: batchSize, correctHitAudioSources: [] },
      configOverrides: { progressStorageScope: 'test-full-bubble-cycle' }
    });
    await page.evaluate(batchSize => {
      Math.random = () => 0.31;
      window.__bubbleCycleRequests = [];
      const post = window.jQuery.post;
      window.jQuery.post = function (url, data) {
        const request = post.call(this, url, data);
        if (data?.action !== 'll_wordset_games_launch' || data.game_slug !== 'bubble-pop') return request;
        const cycle = String(data.bubble_cycle_word_ids ?? data.bubble_recent_word_ids ?? '')
          .split(',').map(Number).filter(Boolean);
        window.__bubbleCycleRequests.push(cycle);
        return request.then(response => {
          const game = response.data.game;
          const allWords = game.words;
          const seen = new Set(cycle);
          const fresh = allWords.filter(word => !seen.has(word.id));
          const older = allWords.filter(word => seen.has(word.id));
          game.words = [...fresh, ...older].slice(0, batchSize);
          game.bubble_cycle_remaining = fresh.length;
          game.bubble_cycle_candidate_ids = game.words.filter(word => !seen.has(word.id)).map(word => word.id);
          game.available_word_count = allWords.length;
          game.launch_word_count = game.words.length;
          game.launch_word_cap = batchSize;
          return response;
        });
      };
    }, batchSize);
  }

  async function playPrompts(count) {
    await gameLaunchButton(page, 'bubble-pop').click();
    await waitForActivePrompt(page, 'bubble-pop');
    const rounds = await page.evaluate(async count => {
      const games = window.LLWordsetGames;
      const targets = [];
      for (let index = 0; index < count; index += 1) {
        const before = games.__debug.getRunState();
        targets.push(before.targetWordId);
        if (index === count - 1) break;
        games.__debug.resolvePrompt('correct');
        const limit = performance.now() + 3500;
        while (true) {
          const current = games.__debug.getRunState();
          if (current?.promptId > before.promptId && current.activeCardCount > 0 && !current.awaitingPrompt) break;
          if (performance.now() > limit) throw new Error('Bubble Pop did not advance to the next prompt');
          await new Promise(requestAnimationFrame);
        }
      }
      return targets;
    }, count);
    // Keep the current batch, the outgoing four choices and feedback clips.
    const cached = await page.evaluate(() => {
      const ctx = window.LLWordsetGames.__ctx;
      return { images: Object.keys(ctx.imageCache).length, audio: Object.keys(ctx.audioPreloadCache).length };
    });
    expect(cached.images).toBeLessThanOrEqual(batchSize + 4);
    expect(cached.audio).toBeLessThanOrEqual(batchSize + 4);
    await closeRunPopup(page);
    return rounds;
  }

  async function expectFreshRun(count) {
    for (const target of await playPrompts(count)) {
      expect(expected.has(target)).toBe(true);
      expect(shown.has(target), 'a prompt repeated before visiting all ' + total + ' words').toBe(false);
      shown.add(target);
    }
  }

  await mountCycle();
  // The first run answers more words than the launch can hold. The short runs
  // then cross the old 120-word history limit and leave a single new target.
  await expectFreshRun(30);
  // A fresh goal near the back of each batch should be the first prompt.
  expect([...shown][0]).toBe(words[batchSize - 1].id);
  expect([...shown][batchSize]).toBe(words[2 * batchSize - 1].id);
  expect(await page.evaluate(() => window.__bubbleCycleRequests.length)).toBeGreaterThan(1);

  while (shown.size < 120) await expectFreshRun(15);
  await page.reload();
  await mountCycle();

  await expectFreshRun(15);
  expect(new Set(await page.evaluate(() => window.__bubbleCycleRequests[0])))
    .toEqual(new Set([...shown].slice(0, 120)));
  await expectFreshRun(total - shown.size);
  expect(shown).toEqual(expected);

  const nextCycle = await playPrompts(3);
  expect(nextCycle.every(id => shown.has(id))).toBe(true);
  expect(new Set(nextCycle).size).toBe(nextCycle.length);
  const requests = await page.evaluate(() => window.__bubbleCycleRequests);
  expect(requests.some(ids => ids.length === total && ids.every(id => expected.has(id)))).toBe(true);
});

for (const configuredCount of [3, 6]) {
  for (const slug of ['bubble-pop', 'space-shooter']) {
    test(`${slug} uses the intended picture count with a ${configuredCount}-choice wordset layout`, async ({ page }) => {
      const words = buildLargeSpaceShooterWords(8).map((word, index) => {
        const categoryId = index < 4 ? 11 : 22;
        return {
          ...word,
          image: buildSvgImage(180 + index, 180, '#0284c7'),
          option_blocked_ids: [],
          similar_word_id: '',
          category_id: categoryId,
          category_ids: [categoryId]
        };
      });
      const overrides = { cardCount: configuredCount, maxLoadedWords: words.length };
      await mountGamesPage(page, {
        isLoggedIn: true,
        words,
        promptAudioDurationSeconds: 0.2,
        bubblePopOverrides: overrides,
        spaceShooterOverrides: overrides
      });
      await gameLaunchButton(page, slug).click();
      await waitForActivePrompt(page, slug);

      const categoryIds = await page.evaluate(() => {
        const state = window.LLWordsetGames.__debug.getRunState();
        return state.cardSnapshot.filter(card => card.promptId === state.promptId)
          .map(card => card.categoryId).sort((a, b) => a - b);
      });
      if (slug === 'bubble-pop') {
        expect(categoryIds).toEqual([11, 11, 22, 22]);
      } else {
        expect(categoryIds).toHaveLength(configuredCount);
      }
    });
  }
}

test('Bubble Pop still launches for a starter word pool with only one category', async ({ page }) => {
  const words = buildLargeSpaceShooterWords(6).map((word, index) => ({
    ...word,
    image: buildSvgImage(180 + index, 180, '#0284c7'),
    option_blocked_ids: [],
    similar_word_id: '',
    category_id: 11,
    category_ids: [11]
  }));
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, { isLoggedIn: false, words, promptAudioDurationSeconds: 0.2 });
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');

  const round = await page.evaluate(() => {
    const state = window.LLWordsetGames.__debug.getRunState();
    return state.cardSnapshot.filter(card => card.promptId === state.promptId);
  });
  expect(round.map(card => card.categoryId)).toEqual([11, 11, 11, 11]);
  expect(new Set(round.map(card => card.wordId)).size).toBe(4);

  // A single starter lesson must remain playable after every prompt has appeared.
  for (let promptId = 1; promptId < words.length; promptId += 1) {
    await page.evaluate(() => window.LLWordsetGames.__debug.resolvePrompt('correct'));
    await page.waitForFunction(previous => {
      const state = window.LLWordsetGames.__debug.getRunState();
      return state && state.promptId > previous && state.activeCardCount === 4 && !state.awaitingPrompt;
    }, promptId);
  }
  await closeRunPopup(page);
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');
  expect(words.map(word => word.id)).toContain(
    await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().targetWordId)
  );
});

test('rotating Bubble Pop preserves the current round and keeps all four pictures hittable', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.clock.install();
  await mountGamesPage(page, { isLoggedIn: true, promptAudioDurationSeconds: 1.2 });
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');
  await page.clock.runFor(1800);

  const round = () => page.evaluate(() => {
    const games = window.LLWordsetGames;
    const run = games.__debug.getRunState();
    const board = document.querySelector('[data-ll-wordset-game-canvas]').getBoundingClientRect();
    return {
      width: board.width,
      height: board.height,
      x: board.x,
      y: board.y,
      promptId: run.promptId,
      remainingMs: games.__ctx.run.prompt.bubbleTimeRemainingMs,
      at: performance.now(),
      pictures: run.cardSnapshot.filter((card) => card.promptId === run.promptId && !card.exploding)
    };
  });
  const rotateTo = async (viewport) => {
    await page.setViewportSize(viewport);
    await page.clock.runFor(150);
    await page.waitForFunction(() => {
      const { width, height } = window.LLWordsetGames.__ctx.run;
      const board = document.querySelector('[data-ll-wordset-game-canvas]');
      return width === board.clientWidth && height === board.clientHeight;
    });
    return round();
  };
  const portrait = await round();
  const landscape = await rotateTo({ width: 844, height: 390 });

  expect(landscape.width).toBeGreaterThan(portrait.width);
  expect(landscape.height).toBeLessThan(portrait.height);
  expect(landscape.promptId).toBe(portrait.promptId);
  expect(landscape.pictures.map((card) => card.wordId)).toEqual(portrait.pictures.map((card) => card.wordId));
  expect(landscape.pictures).toHaveLength(4);
  expect(landscape.remainingMs).toBeLessThan(portrait.remainingMs);
  expect(portrait.remainingMs - landscape.remainingMs).toBeLessThanOrEqual(landscape.at - portrait.at + 50);

  const visibleTapPoint = (card, board) => ({
    x: Math.min(board.width - 8, Math.max(8, card.x)),
    y: Math.min(board.height - 8, Math.max(8, card.y))
  });
  const checkPicturePlacement = (board) => {
    const { pictures } = board;
    const radii = pictures.map(({ width, height }) => Math.max(28, Math.min(width, height) / 2));
    for (const [index, card] of pictures.entries()) {
      const radius = radii[index];
      const tap = visibleTapPoint(card, board);
      expect(Math.hypot(card.x - tap.x, card.y - tap.y)).toBeLessThan(radius - 4);
      for (let otherIndex = index + 1; otherIndex < pictures.length; otherIndex += 1) {
        const other = pictures[otherIndex];
        expect(Math.hypot(card.x - other.x, card.y - other.y)).toBeGreaterThanOrEqual(radius + radii[otherIndex] - 2);
      }
    }
  };
  checkPicturePlacement(landscape);
  const rotatedBack = await rotateTo({ width: 390, height: 844 });
  expect(rotatedBack.promptId).toBe(portrait.promptId);
  checkPicturePlacement(rotatedBack);

  const target = rotatedBack.pictures.find((card) => card.isTarget);
  const tap = visibleTapPoint(target, rotatedBack);
  await page.mouse.click(rotatedBack.x + tap.x, rotatedBack.y + tap.y);
  await expect.poll(() => page.evaluate(() => window.LLWordsetGames.__debug.getRunState().coins)).toBe(1);
});

test('child home previews stack on phones, share a desktop row, and honor reduced motion', async ({ browser, page }) => {
  const origin = 'https://child-game-previews.test';
  const shortcuts = [
    ['Busy Pictures', 'busy-pictures-cow', 'data-ll-busy-pictures-open'],
    ['Bubble Pop', 'bubble-pop', 'data-ll-young-bubble-pop'],
    ['Frog Pond', 'frog-pond', 'data-ll-young-frog-pond']
  ];
  const filename = (stem, variant) => 'game-preview-' + stem + (stem === 'frog-pond' ? '' : '-' + variant) + '.webp';
  const url = (stem, variant) => origin + '/media/' + filename(stem, variant);
  const cards = shortcuts.map(([label, stem, opener]) => `
    <div class="ll-wordset-young-game">
      <button class="ll-wordset-young-game__button" type="button" aria-label="${label}" ${opener}>
        <span class="ll-wordset-young-game__image" aria-hidden="true">
          <picture>
            ${stem === 'frog-pond' ? '' : `<source type="image/webp" media="(prefers-reduced-motion: no-preference)" srcset="${url(stem, 'loop')}">`}
            <img src="${url(stem, 'opening')}" width="640" height="400" loading="lazy" alt="">
          </picture>
        </span>
      </button>
    </div>`).join('');
  const mountPreview = async target => {
    await target.route(origin + '/', route => route.fulfill({
      contentType: 'text/html',
      body: `<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">
        <main style="width:min(calc(100% - 32px),1060px);margin-inline:auto">
          <div class="ll-wordset-young-games" data-ll-young-child-games>
            <div class="ll-wordset-young-games__cards">${cards}</div>
          </div>
        </main>`
    }));
    await target.route(origin + '/media/*.webp', route => route.fulfill({
      contentType: 'image/webp',
      path: path.resolve(__dirname, '../../../media', new URL(route.request().url()).pathname.split('/').at(-1))
    }));
    await target.goto(origin);
    await target.addStyleTag({ content: wordsetGamesStyles });
  };
  const cardBoxes = target => Promise.all(shortcuts.map(([label]) => target.getByRole('button', { name: label }).boundingBox()));
  const expectSingleColumn = async target => {
    const [first, ...rest] = await cardBoxes(target);
    expect(first.width).toBeGreaterThan(315);
    let previous = first;
    for (const box of rest) {
      expect(box.width).toBeCloseTo(first.width, 1);
      expect(box.x).toBeCloseTo(first.x, 1);
      expect(box.y).toBeGreaterThan(previous.y + previous.height);
      previous = box;
    }
  };

  const phone = await browser.newContext({
    viewport: { width: 390, height: 780 }, hasTouch: true, isMobile: true, reducedMotion: 'reduce'
  });
  try {
    const mobile = await phone.newPage();
    await mountPreview(mobile);
    await expectSingleColumn(mobile);
    for (const [label, stem] of shortcuts) {
      const preview = mobile.getByRole('button', { name: label }).locator('img');
      await preview.scrollIntoViewIfNeeded();
      await expect.poll(() => preview.evaluate(img => img.currentSrc)).toBe(url(stem, 'opening'));
    }
    await mobile.emulateMedia({ reducedMotion: 'no-preference' });
    for (const [label, stem] of shortcuts) {
      const preview = mobile.getByRole('button', { name: label }).locator('img');
      await preview.scrollIntoViewIfNeeded();
      await expect.poll(() => preview.evaluate(img => img.currentSrc)).toBe(url(stem, 'loop'));
    }
    await mobile.setViewportSize({ width: 844, height: 390 });
    await expectSingleColumn(mobile);
  } finally {
    await phone.close();
  }

  await page.setViewportSize({ width: 1200, height: 850 });
  await mountPreview(page);
  const [first, second, third] = await cardBoxes(page);
  expect(first.width).toBeGreaterThan(315);
  for (const box of [second, third]) {
    expect(box.width).toBeCloseTo(first.width, 1);
    expect(box.y).toBeCloseTo(first.y, 1);
  }
  expect(second.x).toBeGreaterThan(first.x + first.width);
  expect(third.x).toBeGreaterThan(second.x + second.width);
  // A course without Busy Pictures still fills the row with its remaining shortcuts.
  await page.locator('.ll-wordset-young-game').first().evaluate(node => node.remove());
  const pair = await page.locator('.ll-wordset-young-game__button').evaluateAll(nodes => nodes.map(node => node.getBoundingClientRect().width));
  expect(pair[0]).toBeGreaterThan(440);
  expect(pair[1]).toBeCloseTo(pair[0], 1);
});

for (const [profile, showWords] of [['young', false], ['middle', true], ['middle', false]]) {
  test(`${profile} child opens Frog Pond directly and returns to its shortcut (words ${showWords})`, async ({ page }) => {
    const preReader = profile === 'young';
    const mistakeLimit = profile === 'young' ? 0 : 2;
    await page.setViewportSize({ width: 390, height: 780 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await openCatalogHistoryEntry(page, '/wordsets/test-wordset/');
    const home = page.url();
    const nativeFetch = await page.evaluateHandle(() => window.fetch);
    for (const asset of ['js/frog-pond-scene.js', 'media/frog-pond/pond.bin']) {
      await page.route('**/' + asset + '?*', route => route.fulfill({ path: path.resolve(__dirname, '../../..', asset) }));
    }
    if (preReader) {
      await page.route('**/media/frog-pond/pond.bin?*', route => route.fulfill({ status: 503 }), { times: 1 });
    }
    await mountGamesPage(page, {
      isLoggedIn: true,
      directPictureGame: preReader ? true : 'text',
      configOverrides: { games: {
        catalog: { 'frog-pond': { slug: 'frog-pond', title: 'Frog Pond' } },
        frogPond: { assets: '/', showWords, mistakeLimit, text: {
          title: 'Frog Pond', close: 'Close', choice: 'Lily pad', error: 'Game unavailable', retry: 'Try again'
        } }
      } }
    });
    // Fetch the local scene instead of using the speaking-game mock.
    await page.evaluate(fetch => { window.fetch = fetch; }, nativeFetch);
    await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/frog-pond.css') });
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/frog-pond.js') });
    await page.evaluate(() => {
      const open = window.LLFrogPond.open;
      window.LLFrogPond.open = options => {
        window.__frogSettings = { preReader: options.preReader, mistakeLimit: options.mistakeLimit };
        return open(options);
      };
    });
    const launch = page.getByRole('button', { name: 'Frog Pond' });
    await launch.click();
    const pond = page.getByRole('dialog', { name: 'Frog Pond' });
    if (preReader) {
      const retry = pond.getByRole('button', { name: 'Try again' });
      await expect(pond.getByRole('status')).toHaveText('Game unavailable');
      await expect(retry).toHaveText('');
      await expect(retry.locator('svg')).toBeVisible();
      await retry.click();
    }
    await expect(pond).toHaveAttribute('data-state', 'ready');
    expect(await page.evaluate(() => window.__frogSettings)).toEqual({preReader, mistakeLimit});
    await expect(pond.locator('.ll-frog__choice img')).toHaveCount(3);
    await expect.poll(() => page.evaluate(() => window.__audioEventLog.some(label => label.startsWith('prompt:')))).toBe(true);
    const {target, lane, type} = await pond.locator('.ll-frog__choice img').evaluateAll(images => {
      const clip = window.__audioEventLog.find(label => label.startsWith('prompt:')).slice(7);
      const target = window.__gameBootstrapWords.find(word => word.audio_files.some(file => file.url.endsWith(clip)));
      const type = target.audio_files.find(file => file.url.endsWith(clip)).recording_type;
      return {target, lane: images.findIndex(img => img.src === target.image), type};
    });
    expect(lane).toBeGreaterThanOrEqual(0);
    await pond.locator('[data-frog-audio]').click();
    const mode = pond.locator('[data-frog-mode]');
    if (showWords) {
      await mode.click();
      const labels = pond.locator('.ll-frog__choice .ll-frog__tile > span');
      await expect(labels).toHaveCount(3);
      await expect(labels).toHaveText([/\S/, /\S/, /\S/]);
    } else {
      await expect(mode).toBeHidden();
    }
    expect(await page.evaluate(() => window.__queuedProgressEvents)).toEqual([]);
    const pad = pond.locator('.ll-frog__choice').nth(lane);
    await expect(pad).toBeEnabled();
    await page.keyboard.press(String((lane + 1) % 3 + 1));
    await expect(pad).toBeEnabled();
    await page.keyboard.press(String(lane + 1));
    const events = await page.evaluate(() => window.__queuedProgressEvents);
    expect(events.map(event => event.type)).toEqual(['word_exposure', 'word_outcome', 'word_outcome']);
    expect(events[1].entry).toMatchObject({isCorrect: false, word: {id: target.id}});
    expect(events[2].entry).toMatchObject({
      mode: 'practice', wordsetId: 77, word: {id: target.id}, categoryId: target.category_id,
      isCorrect: true, hadWrongBefore: true,
      payload: {game_slug: 'frog-pond', recording_type: showWords ? '' : type}
    });
    await pond.getByRole('button', { name: 'Close' }).click();
    await expect(pond).toHaveCount(0);
    await expect(launch).toBeFocused();
    await expect(page).toHaveURL(home);
    expect(await page.evaluate(() => window.__gameAjaxCalls.filter(call => call.action.startsWith('ll_wordset_games_'))))
      .toEqual([{ action: 'll_wordset_games_launch', game_slug: 'frog-pond' }]);
  });
}

for (const profile of ['young', 'middle']) {
  test(`Bingöl ${profile} child opens Hungry Monsters directly and only choices count as practice`, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 780 });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await openCatalogHistoryEntry(page, '/wordsets/test-wordset/');
    const home = page.url();
    const words = buildSpaceShooterWords().slice(0, 2).map((word, i) => ({
      ...word, gender: i ? 'feminine' : 'masculine', audio: word.id + '.mp3', intro: word.id + '-intro.mp3',
      audio_files: [{ url: word.id + '.mp3', recording_type: 'isolation' }], practice_recording_types: ['isolation']
    }));
    await mountGamesPage(page, {
      isLoggedIn: true, directPictureGame: profile === 'young' ? true : 'text', words, promptAudioDurationSeconds: .06,
      configOverrides: { games: { hungryMonsters: {
        assets: { base: '/', version: 'test', masculine: 'oh.mp3', feminine: 'ah.mp3', munch: 'munch.mp3', correct: 'correct.mp3' },
        text: { title: 'Hungry Monsters', close: 'Close', replayAudio: 'Replay', masculine: 'Blue', feminine: 'Pink', progress: 'Progress' }
      } } }
    });
    // Exercise the actual game in its still renderer. Its Audio uses event handler properties.
    await page.route('**/js/hungry-monsters-scene.js?*', route => route.abort());
    await page.route('**/media/hungry-monsters/*.webp?*', route => route.fulfill({
      path: path.resolve(__dirname, '../../../media/hungry-monsters', path.basename(new URL(route.request().url()).pathname))
    }));
    await page.evaluate(() => {
      window.Audio = class extends window.Audio {
        constructor() {
          super();
          this.addEventListener('playing', () => this.onplaying?.());
          this.addEventListener('ended', () => this.onended?.());
        }
      };
    });
    await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/hungry-monsters.css') });
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/hungry-monsters.js') });
    const launch = page.getByRole('button', { name: 'Hungry Monsters' });
    await launch.click();
    const game = page.getByRole('dialog', { name: 'Hungry Monsters' });
    await expect(game).toHaveAttribute('data-state', 'ready');
    const replay = game.getByRole('button', { name: 'Replay' });
    const id = Number(await replay.getAttribute('data-word-id'));
    const target = words.find(w => w.id === id);
    await replay.click();
    await expect(game).toHaveAttribute('data-state', 'ready');
    const prompt = ['prompt:' + target.audio, 'prompt:oh.mp3', 'prompt:ah.mp3'];
    expect(await page.evaluate(() => window.__audioEventLog.filter(label => !label.endsWith('-ended')).slice(-6)))
      .toEqual([...prompt, ...prompt]);
    expect(await page.evaluate(() => window.__queuedProgressEvents)).toEqual([]);
    await game.locator('[data-monster="' + target.gender + '"]').click();
    const events = await page.evaluate(() => window.__queuedProgressEvents);
    expect(events.map(e => e.type)).toEqual(['word_exposure', 'word_outcome']);
    expect(events[1].entry).toMatchObject({
      mode: 'practice', wordsetId: 77, word: { id: target.id }, isCorrect: true,
      payload: { game_slug: 'hungry-monsters', recording_type: 'isolation' }
    });
    await game.getByRole('button', { name: 'Close' }).click();
    await expect(game).toHaveCount(0);
    await expect(launch).toBeFocused();
    await expect(page).toHaveURL(home);
    expect(await page.evaluate(() => window.__gameAjaxCalls.filter(call => call.action.startsWith('ll_wordset_games_'))))
      .toEqual([{ action: 'll_wordset_games_launch', game_slug: 'hungry-monsters' }]);
  });
}

test('young child opens and closes Bubble Pop on the wordset without fetching a catalog', async ({ page }) => {
  await openCatalogHistoryEntry(page, '/wordsets/test-wordset/');
  await mountGamesPage(page, { isLoggedIn: true, directPictureGame: true });
  await page.evaluate(() => document.body.classList.add('ll-tools-young-profile'));
  const launcher = page.getByRole('button', { name: 'Bubble Pop' });
  const modal = page.getByRole('dialog', { name: 'Wordset game' });
  const gameRequests = () => page.evaluate(() => window.__gameAjaxCalls.map(({ action }) => action).filter(action => action.startsWith('ll_wordset_games_')));
  await expect(launcher).toBeVisible();
  expect(await gameRequests()).toEqual([]);

  await launcher.click();
  await expect(modal).toBeVisible();
  await waitForActivePrompt(page, 'bubble-pop');
  expect(await gameRequests()).toEqual(['ll_wordset_games_launch']);

  const guardEntry = () => page.evaluate(() => window.history.state?.llWordsetGameGuard);
  const firstEntry = await guardEntry();
  expect(firstEntry).toBeGreaterThan(0);
  await page.evaluate(() => window.history.back());
  await expect.poll(guardEntry).toBeGreaterThan(firstEntry);
  await expect(modal).toBeVisible();

  await page.locator('[data-ll-wordset-game-pause-toggle]').click();
  const resume = modal.getByRole('button', { name: 'Resume', exact: true });
  await expect(resume).toBeVisible();
  await expect(resume).toHaveText('');
  await expect(resume.locator('svg.ll-wordset-young-game__resume')).toBeVisible();
  await resume.click();
  await expect(resume).toBeHidden();

  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.slug)).toBe('bubble-pop');
  await page.locator('[data-ll-wordset-game-pause-toggle]').click();
  await modal.getByRole('button', { name: 'Close', exact: true }).click();
  await expect(modal).toBeHidden();
  await expect.poll(guardEntry).toBeUndefined();
  await expect(launcher).toBeFocused();
  await expect(launcher).toBeVisible();
});

test('middle child opens Bubble Pop with text then follows the full catalog link', async ({ page }) => {
  const home = 'https://wordset-games.test/course/';
  await page.route(home, route => route.fulfill({ body: '<html></html>', contentType: 'text/html' }));
  await page.route(home + 'games/', route => route.fulfill({ body: '<h1>Games</h1>', contentType: 'text/html' }));
  await page.goto(home);
  await mountGamesPage(page, { isLoggedIn: true, directPictureGame: 'text' });

  await page.getByRole('button', { name: 'Bubble Pop' }).click();
  const modal = page.getByRole('dialog', { name: 'Wordset game' });
  await expect(modal.locator('[data-ll-wordset-game-coins]')).toBeVisible();
  await waitForActivePrompt(page, 'bubble-pop');
  await modal.getByRole('button', { name: 'Pause run' }).click();
  const overlay = modal.locator('[data-ll-wordset-game-overlay]');
  await expect(overlay.getByRole('heading', { name: 'Paused' })).toBeVisible();
  await expect(overlay.getByRole('button', { name: 'Resume' })).toHaveText('Resume');
  await overlay.getByRole('button', { name: 'Close' }).click();
  await expect(modal).toBeHidden();

  const gameRequests = await page.evaluate(() => window.__gameAjaxCalls.map(({ action }) => action).filter(action => action.startsWith('ll_wordset_games_')));
  expect(gameRequests).toEqual(['ll_wordset_games_launch']);
  await page.getByRole('link', { name: 'All games' }).click();
  await expect(page).toHaveURL(home + 'games/');
  await expect(page.getByRole('heading', { name: 'Games' })).toBeVisible();
});

for (const profile of ['ages 5–9', 'ages 5–9 with reduced motion', 'adult']) {
  test(`Bubble Pop win feedback for ${profile}`, async ({ page }) => {
    const isChild = profile !== 'adult';
    const reducedMotion = profile.endsWith('reduced motion');
    await page.emulateMedia({ reducedMotion: reducedMotion ? 'reduce' : 'no-preference' });
    await mountGamesPage(page, { isLoggedIn: true, directPictureGame: isChild ? 'text' : false });
    await page.evaluate(isChild => {
      if (isChild) {
        window.LLToolsChildFeedback = { play(cue) { window.__audioEventLog.push(cue); } };
      }
    }, isChild);
    const launcher = isChild ? page.getByRole('button', { name: 'Bubble Pop' }) : gameLaunchButton(page, 'bubble-pop');
    await launcher.click();
    await waitForActivePrompt(page, 'bubble-pop');
    await page.evaluate(() => {
      window.LLWordsetGames.__ctx.run.totalRounds = 1;
      window.__audioEventLog = [];
    });
    await resolveCorrectRounds(page, 'bubble-pop', 1);
    const overlay = page.locator('[data-ll-wordset-game-overlay]');
    await expect(overlay).toHaveAttribute('data-ll-wordset-game-overlay-mode', 'game-over');
    const cues = await page.evaluate(() => window.__audioEventLog
      .filter(name => name === 'victory' || name === 'bubble-pop-feedback-ended'));
    expect(cues).toEqual(isChild ? ['bubble-pop-feedback-ended', 'victory'] : ['bubble-pop-feedback-ended']);
    await expect(overlay.locator('[data-ll-wordset-game-confetti]')).toHaveCount(isChild && !reducedMotion ? 1 : 0);
  });
}

test.describe('Interleaved picture learning', () => {
  test.use({hasTouch: true, viewport: {width: 390, height: 824}});

  for (const slug of ['bubble-pop', 'space-shooter']) {
    test(`${slug} holds a solo introduction, retries a missed check and keeps the full ordinary quota`, async ({page}) => {
      const words = buildLargeSpaceShooterWords(25).map((word, index) => ({
        ...word, id: 1000 + index, image: buildSvgImage(180 + index, 180, '#0284c7'),
        option_blocked_ids: [], similar_word_id: '', practice_recording_types: ['isolation', 'introduction'],
        audio_files: ['isolation', 'introduction'].map(type => ({
          recording_type: type, speaker_user_id: 12, url: `https://example.test/audio/${1000 + index}-${type}.mp3`
        }))
      }));
      const candidate = words.pop();
      const settings = {maxLoadedWords: words.length, correctHitAudioSources: [], wrongHitAudioSources: []};
      await openCatalogHistoryEntry(page);
      await mountGamesPage(page, {
        isLoggedIn: true, words, promptAudioDurationSeconds: 0.12, audioLoadDelayMs: 0,
        spaceShooterOverrides: settings, bubblePopOverrides: settings,
        configOverrides: {games: {inGameLearning: true, defaultRoundOption: 20}}
      });
      await page.evaluate(({slug, candidate}) => {
        const fetch = window.fetch;
        window.__learningCalls = [];
        window.__audioCompletionDelayByFile = {[`${candidate.id}-introduction.mp3`]: 1050};
        // Exercise both extremes, including the retry, without changing the deal.
        const create = window.LLGameLearning.create;
        window.LLGameLearning.create = options => {
          const coach = create(options);
          const settle = coach.settle;
          const draws = [0, .99, 0, .99];
          coach.settle = (...args) => {
            const random = Math.random;
            Math.random = () => draws.shift() ?? .5;
            try { return settle(...args); } finally { Math.random = random; }
          };
          return coach;
        };
        window.fetch = (url, options) => {
          const body = Object.fromEntries(new URLSearchParams(options?.body));
          if (body.action !== 'll_game_learning_candidates') return fetch(url, options);
          window.__learningCalls.push({...body, method: options.method});
          return Promise.resolve(new Response(JSON.stringify({
            success: true, data: {wordset_id: 77, game_slug: slug, words: [candidate]}
          })));
        };
      }, {slug, candidate});
      await gameLaunchButton(page, slug).click();
      await waitForActivePrompt(page, slug);
      const progress = () => page.evaluate(id =>
        window.__queuedProgressEvents.filter(e => e.entry.word.id === id), candidate.id);
      const next = id => page.waitForFunction(previous => {
        const r = window.LLWordsetGames.__ctx.run;
        return r?.prompt?.promptId > previous && !r.prompt.waitingForAudio && !r.prompt.resolved;
      }, id, {timeout: 8000});
      async function ordinary(n) {
        for (let i = 0; i < n; i++) {
          const before = await page.evaluate(() => {
            const r = window.LLWordsetGames.__ctx.run;
            if (r.prompt.learningTurn) throw new Error('Practice replaced a regular prompt');
            const id = r.prompt.promptId;
            if (!window.LLWordsetGames.__debug.resolvePrompt('correct')) throw new Error('No active card');
            return id;
          });
          await next(before);
        }
      }
      const snapshot = () => page.evaluate(() => {
        const {canvas, run} = window.LLWordsetGames.__ctx;
        const {prompt} = run;
        const cards = run.cards.filter(c => c.promptId === prompt.promptId && !c.exploding);
        const card = cards.find(c => c.isTarget);
        const box = canvas.getBoundingClientRect();
        return {
          id: prompt.promptId, kind: prompt.learningTurn?.kind, stars: prompt.practiceStars,
          fromBelow: cards.every(c => c.entryStartY - c.height / 2 >= run.height),
          choices: cards.length, word: card.word.id, ordinary: run.promptsResolved, total: run.totalRounds,
          width: card.width, ratio: card.width / run.width, center: card.x / run.width,
          lives: run.lives, coins: run.coins,
          tapX: box.x + card.x * box.width / run.width, tapY: box.y + card.y * box.height / run.height
        };
      });

      await ordinary(4);
      expect(await page.evaluate(() => window.__learningCalls)).toEqual([]);
      await ordinary(1);
      expect(await page.evaluate(() => window.__learningCalls)).toHaveLength(1);
      await ordinary(5);
      const solo = await snapshot();
      if (slug === 'bubble-pop') expect(solo.fromBelow).toBe(true);
      expect(solo).toMatchObject({kind: 'intro', choices: 1, word: candidate.id, ordinary: 10, total: 20});
      expect(solo.center).toBeCloseTo(0.5);
      expect(solo.ratio).toBeGreaterThan(0.79);
      expect(solo.ratio).toBeLessThan(0.91);
      expect(await page.evaluate(() => window.__learningCalls)).toEqual([expect.objectContaining({
        action: 'll_game_learning_candidates', method: 'POST', nonce: 'nonce-77', wordset_id: '77', game_slug: slug
      })]);
      await page.locator('[data-ll-wordset-game-pause-toggle]').tap();
      await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.paused);
      await page.setViewportSize({width: 360, height: 776});
      await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.width < 360);
      await page.locator('[data-ll-wordset-game-overlay] [data-ll-wordset-game-replay]').tap();
      const resumed = await snapshot();
      expect(resumed).toMatchObject({id: solo.id, choices: 1, ordinary: 10});
      expect(resumed.center).toBeCloseTo(0.5);
      if (slug === 'bubble-pop') {
        // A tap during a clip must count once without cutting the pair short.
        await page.waitForFunction(() => !window.LLWordsetGames.__ctx.run.cards[0].entryRevealMs);
        const risen = await snapshot();
        await page.touchscreen.tap(risen.tapX, risen.tapY);
        expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.prompt)).toMatchObject({
          introTapped: true, introHeard: false, resolved: false
        });
      }
      await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.prompt.introHeard);
      const audio = await page.evaluate(() => window.__audioEventLog);
      for (const type of ['introduction', 'isolation']) {
        expect(audio).toContain(`prompt:${candidate.id}-${type}.mp3-ended`);
      }
      expect(await progress()).toEqual([]);
      if (slug === 'space-shooter') await page.touchscreen.tap(resumed.tapX, resumed.tapY);
      await next(resumed.id);
      expect(await progress()).toEqual([]);

      let previousWidth = resumed.width;
      for (const [index, count] of [2, 3, 4, 4].entries()) {
        await ordinary(index % 2 ? 3 : 1);
        const check = await snapshot();
        if (slug === 'bubble-pop') expect(check.fromBelow).toBe(true);
        expect(check).toMatchObject({
          kind: 'check', choices: count, stars: count - 2, word: candidate.id, ordinary: [11, 14, 15, 18][index], total: 20
        });
        if (index < 3) expect(check.width).toBeLessThan(previousWidth);
        previousWidth = check.width;
        if (index === 2) {
          expect(await page.evaluate(() => window.LLWordsetGames.__debug.resolvePrompt('wrong'))).toBe(true);
          await page.waitForFunction(() => {
            const {prompt} = window.LLWordsetGames.__ctx.run;
            return prompt.hadWrongBefore && performance.now() >= prompt.wrongHitRecoveryUntil;
          });
        }
        if (index === 0) {
          await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.cards.every(c => !c.entryRevealMs));
          if (slug === 'bubble-pop') {
            const target = await snapshot();
            await page.evaluate(() => {
              window.checkDistractor = window.LLWordsetGames.__ctx.run.cards.find(card => !card.isTarget);
            });
            await page.touchscreen.tap(target.tapX, target.tapY);
          } else {
            await page.evaluate(() => {
              const r = window.LLWordsetGames.__ctx.run;
              r.shipX = r.cards.find(c => c.isTarget).x;
            });
            await page.keyboard.down('Space');
            await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.bullets.length > 0);
            await page.keyboard.up('Space');
          }
        } else {
          expect(await page.evaluate(() => window.LLWordsetGames.__debug.resolvePrompt('correct'))).toBe(true);
        }
        await next(check.id);
        if (slug === 'bubble-pop' && index === 0) {
          expect(await page.evaluate(() => {
            const card = window.checkDistractor, run = window.LLWordsetGames.__ctx.run;
            return card.resolvedFalling && (card.y + card.height / 2 < 0 || card.y - card.height / 2 > run.height ||
              card.x + card.width / 2 < 0 || card.x - card.width / 2 > run.width);
          })).toBe(true);
        }
        if (index === 2) expect(await snapshot()).toMatchObject({lives: check.lives, coins: check.coins});
        if (index < 3) expect(await progress()).toEqual([]);
      }
      const learned = await progress();
      expect(learned.map(e => e.type)).toEqual(['word_exposure', 'word_outcome', 'word_outcome', 'word_outcome']);
      expect(learned.slice(1).map(e => e.entry.payload.option_count)).toEqual([2, 3, 4]);
      expect(await snapshot()).toMatchObject({ordinary: 18, choices: 4, total: 20});
      await resolveCorrectRounds(page, slug, 2);
      await expect(page.locator('[data-ll-wordset-game-overlay-mode="game-over"]')).toBeVisible();
      expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.promptsResolved)).toBe(20);
    });
  }
});

test('Bubble Pop awards one life at 60 correct answers and every 20 correct answers after that', async ({ page }) => {
  test.setTimeout(45000);
  const words = buildLargeSpaceShooterWords(110).map((word, index) => ({
    ...word,
    image: buildSvgImage(180 + index, 180, '#0284c7'),
    option_blocked_ids: [],
    similar_word_id: ''
  }));
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, {
    isLoggedIn: true,
    words,
    audioLoadDelayMs: 0,
    promptAudioDurationSeconds: 0.1,
    bubblePopOverrides: { maxLoadedWords: words.length, correctCoinReward: 2, correctHitAudioSources: [] }
  });
  await page.getByRole('button', { name: 'All available words' }).click();
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');

  const run = await page.evaluate(async () => {
    const debug = window.LLWordsetGames.__debug;
    const readLives = () => ({
      run: debug.getRunState().lives,
      hud: Number(document.querySelector('[data-ll-wordset-game-lives]').textContent)
    });
    async function nextPrompt(previousId) {
      const deadline = performance.now() + 4000;
      while (performance.now() < deadline) {
        const prompt = debug.getRunState();
        if (prompt?.promptId > previousId && prompt.activeCardCount > 0 && !prompt.awaitingPrompt) return;
        await new Promise(requestAnimationFrame);
      }
      throw new Error('Bubble Pop did not advance to the next prompt');
    }

    const initial = readLives();
    const rewards = [];
    let afterMiss;
    let afterTimeout;
    for (let nextCorrect = 1; nextCorrect <= 101; nextCorrect += 1) {
      if (nextCorrect === 60) {
        if (!debug.resolvePrompt('wrong')) throw new Error('No wrong bubble was available');
        afterMiss = readLives();
      }
      if (nextCorrect === 80) {
        const previous = debug.getRunState().promptId;
        debug.resolvePrompt('timeout');
        afterTimeout = readLives();
        await nextPrompt(previous);
      }
      const previous = debug.getRunState().promptId;
      if (!debug.resolvePrompt('correct')) throw new Error('No correct bubble was available');
      rewards.push(readLives());
      await nextPrompt(previous);
    }
    return { initial, rewards, afterMiss, afterTimeout };
  });

  expect(run.initial).toEqual({ run: 3, hud: 3 });
  expect(run.afterMiss).toEqual({ run: 2, hud: 2 });
  expect(run.afterTimeout).toEqual({ run: 3, hud: 3 });
  const expectedLives = [...Array(79).fill(3), ...Array(20).fill(4), 5, 5];
  expect(run.rewards).toEqual(expectedLives.map(lives => ({ run: lives, hud: lives })));

  await closeRunPopup(page);
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');
  await expect(page.locator('[data-ll-wordset-game-lives]')).toHaveText('3');
});

for (const reducedMotion of ['no-preference', 'reduce']) {
  test(`Bubble Pop celebrates a bonus life with ${reducedMotion} motion settings`, async ({ page }) => {
    const bonusCue = 'bubble-reward-fixture.mp3';
    await page.setViewportSize({ width: 390, height: 780 });
    await page.emulateMedia({ reducedMotion });
    await openCatalogHistoryEntry(page);
    await mountGamesPage(page, {
      isLoggedIn: true,
      audioLoadDelayMs: 0,
      promptAudioDurationSeconds: 0.1,
      bubblePopOverrides: { bonusLifeAudioSources: [`https://example.test/media/${bonusCue}`] }
    });
    await gameLaunchButton(page, 'bubble-pop').click();
    await waitForActivePrompt(page, 'bubble-pop');
    await page.evaluate(() => { window.LLWordsetGames.__ctx.run.correctAnswers = 58; });

    const heart = page.locator('[data-ll-wordset-bonus-life]');
    const lives = page.locator('[data-ll-wordset-game-lives]');
    const heardBonus = () => page.evaluate(filename => window.__audioEventLog.filter(entry => entry === `prompt:${filename}`).length, bonusCue);
    async function hit() {
      return await page.evaluate(() => {
        const game = window.LLWordsetGames;
        const run = game.__ctx.run;
        const target = run.cards.find(card => card.promptId === run.prompt.promptId && card.isTarget);
        const canvas = game.__ctx.canvas.getBoundingClientRect();
        const origin = {
          x: canvas.left + target.x * canvas.width / run.width,
          y: canvas.top + target.y * canvas.height / run.height
        };
        return { origin, promptId: run.prompt.promptId, hit: game.__debug.resolvePrompt('correct') };
      });
    }
    async function nextPrompt(promptId) {
      await page.waitForFunction(previousId => {
        const run = window.LLWordsetGames.__debug.getRunState();
        return run?.promptId > previousId && run.activeCardCount > 0 && !run.awaitingPrompt;
      }, promptId);
    }

    const before = await hit();
    expect(before.hit).toBe(true);
    await nextPrompt(before.promptId);
    await expect(lives).toHaveText('3');
    await expect(heart).toHaveCount(0);
    expect(await heardBonus()).toBe(0);

    const bonus = await hit();
    expect(bonus.hit).toBe(true);
    await expect(lives).toHaveText('4');
    await expect(heart).toBeVisible();
    const positions = await heart.evaluate(node => {
      const flight = node.getAnimations()[0];
      const center = () => {
        const rect = node.getBoundingClientRect();
        return { x: (rect.left + rect.right) / 2, y: (rect.top + rect.bottom) / 2 };
      };
      flight.pause();
      flight.currentTime = 0;
      const start = center();
      flight.currentTime = flight.effect.getComputedTiming().endTime - 1;
      const end = center();
      flight.finish();
      const counter = document.querySelector('[data-ll-wordset-game-lives]')
        .closest('.ll-wordset-game-stage__stat').querySelector('.ll-wordset-game-stage__stat-icon').getBoundingClientRect();
      return { start, end, destination: { x: (counter.left + counter.right) / 2, y: (counter.top + counter.bottom) / 2 } };
    });
    expect(Math.hypot(positions.end.x - positions.destination.x, positions.end.y - positions.destination.y)).toBeLessThan(3);
    if (reducedMotion === 'no-preference') {
      expect(Math.hypot(positions.start.x - bonus.origin.x, positions.start.y - bonus.origin.y)).toBeLessThan(3);
      expect(positions.end.y).toBeLessThan(positions.start.y);
    } else {
      expect(Math.hypot(positions.start.x - positions.end.x, positions.start.y - positions.end.y)).toBeLessThan(1);
    }
    await expect(heart).toHaveCount(0);
    await expect.poll(heardBonus).toBe(1);
    const heard = await page.evaluate(() => window.__audioEventLog);
    const bonusIndex = heard.indexOf(`prompt:${bonusCue}`);
    const popIndex = heard.lastIndexOf('bubble-pop-feedback', bonusIndex);
    expect(popIndex).toBeGreaterThanOrEqual(0);
    expect(heard.slice(popIndex + 1, bonusIndex)).toContain('bubble-pop-feedback-ended');
    await nextPrompt(bonus.promptId);

    const following = await hit();
    expect(following.hit).toBe(true);
    await nextPrompt(following.promptId);
    await expect(lives).toHaveText('4');
    await expect(heart).toHaveCount(0);
    expect(await heardBonus()).toBe(1);

    await page.evaluate(() => { window.LLWordsetGames.__ctx.run.correctAnswers = 79; });
    expect((await hit()).hit).toBe(true);
    await expect(heart).toBeVisible();
    await heart.evaluate(node => node.getAnimations()[0].pause());
    await closeRunPopup(page);
    await expect(heart).toHaveCount(0);
  });
}

test('Bubble Pop sends a wrong bubble up and off the board with the standard wrong-answer cue', async ({ page }) => {
  await page.clock.install();
  await mountGamesPage(page, { isLoggedIn: true, promptAudioDurationSeconds: 0.2 });
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');
  const now = await page.evaluate(() => Date.now());
  await page.clock.pauseAt(new Date(now + 150));

  const hit = await page.evaluate(() => {
    const api = window.LLWordsetGames;
    const run = api.__ctx.run;
    const card = run.cards.find(entry => entry.promptId === run.prompt.promptId && !entry.isTarget);
    const initialY = card.y;
    const effectCount = run.explosions.length;
    window.__audioEventLog = [];
    const resolved = api.__debug.resolvePrompt('wrong');
    return {
      resolved,
      y: initialY,
      wordId: card.word.id,
      promptId: card.promptId,
      exploding: !!card.exploding,
      newEffects: run.explosions.length - effectCount,
      lives: run.lives
    };
  });
  expect(hit).toMatchObject({ resolved: true, exploding: false, newEffects: 0, lives: 2 });

  const wrongCard = () => page.evaluate(({ wordId, promptId }) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return run.cardSnapshot.find(card => card.wordId === wordId && card.promptId === promptId) ?? null;
  }, hit);
  await page.clock.runFor(100);
  const movingCard = await wrongCard();
  expect(movingCard).not.toBeNull();
  expect(movingCard.y).toBeLessThan(hit.y - 20);
  await page.clock.runFor(450);
  expect(await wrongCard()).toBeNull();
  const heard = await page.evaluate(() => window.__audioEventLog.slice());
  expect(heard).toContain('wrong-answer');
  expect(heard).not.toContain('wrong-feedback');
  expect(heard).not.toContain('bubble-pop-feedback');
});

for (const motion of ['no-preference', 'reduce']) {
  test(`Bubble Pop releases all three intact pictures past the edge even with silent feedback (${motion})`, async ({page}) => {
    await page.emulateMedia({reducedMotion: motion});
    await page.setViewportSize({width: 390, height: 844});
    await mountGamesPage(page, {isLoggedIn: true, promptAudioDurationSeconds: 0.2,
      bubblePopOverrides: {correctHitAudioSources: []}});
    await gameLaunchButton(page, 'bubble-pop').click();
    await waitForActivePrompt(page, 'bubble-pop');
    await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.cards.every(c => !c.entryRevealMs));
    const first = await page.evaluate(() => {
      const {run} = window.LLWordsetGames.__ctx;
      window.departing = run.cards.filter(c => !c.isTarget);
      const fromBelow = run.cards.every(c => c.entryStartY - c.height / 2 >= run.height && c.y < run.height);
      window.LLWordsetGames.__debug.resolvePrompt('correct');
      const fx = run.explosions.find(item => item.style === 'bubble-splash');
      return {id: run.prompt.promptId, fromBelow, spray: fx.spray.length,
        exiting: window.departing.filter(card => !card.exploding && card.resolvedFalling).length};
    });
    expect(first.fromBelow).toBe(motion === 'no-preference');
    expect(first.exiting).toBe(3);
    if (motion === 'reduce') expect(first.spray).toBe(0);
    else expect(first.spray).toBeGreaterThan(20);
    await page.waitForFunction(id => window.LLWordsetGames.__ctx.run.prompt.promptId > id, first.id);
    // Retain the old objects to inspect their final physical positions after the swap.
    const edges = await page.evaluate(() => {
      const {width, height} = window.LLWordsetGames.__ctx.run;
      return window.departing.map(c => Math.min(c.x + c.width / 2, width - c.x + c.width / 2,
        c.y + c.height / 2, height - c.y + c.height / 2));
    });
    expect(Math.max(...edges)).toBeLessThan(0);
  });
}

test('Bubble Pop clears timed-out picture bubbles when the next round starts', async ({ page }) => {
  await page.clock.install();
  await mountGamesPage(page, { isLoggedIn: true, promptAudioDurationSeconds: 0.2 });
  await gameLaunchButton(page, 'bubble-pop').click();
  await waitForActivePrompt(page, 'bubble-pop');
  const now = await page.evaluate(() => Date.now());
  await page.clock.pauseAt(new Date(now + 150));

  const firstRound = await page.evaluate(() => {
    const games = window.LLWordsetGames;
    games.__ctx.run.prompt.bubbleTimeRemainingMs = 0;
    return games.__debug.getRunState();
  });
  expect(firstRound.cardSnapshot).toHaveLength(4);

  await page.clock.runFor(500);
  const nextRound = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(nextRound.promptId).toBeGreaterThan(firstRound.promptId);
  expect(nextRound.inactiveRounds).toBe(1);
  expect(nextRound.cardSnapshot.map(card => card.promptId)).toEqual(Array(4).fill(nextRound.promptId));
  expect(nextRound.cardSnapshot.filter(card => card.isTarget)).toHaveLength(1);
});

test('Bubble Pop for ages 0–4 keeps gentle misses and waits for an explicit replay after all pictures', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true, directPictureGame: true, promptAudioDurationSeconds: 0.2 });
  await page.getByRole('button', { name: 'Bubble Pop' }).click();
  await waitForActivePrompt(page, 'bubble-pop');

  const deck = await page.evaluate(() => window.LLWordsetGames.__ctx.run.playableTargets.map(word => word.id));
  expect(deck.length).toBeGreaterThanOrEqual(4);
  const waitForNextPrompt = previousPromptId => expect.poll(() => page.evaluate(previous => {
    const run = window.LLWordsetGames.__ctx.run;
    return !!run?.prompt && run.prompt.promptId > previous && !run.prompt.resolved && !run.paused;
  }, previousPromptId)).toBe(true);
  const firstPass = [];
  for (let round = 0; round < deck.length; round += 1) {
    const prompt = await page.evaluate((miss) => {
      const api = window.LLWordsetGames;
      const run = api.__ctx.run;
      const { promptId, targetWordId } = api.__debug.getRunState();
      if (miss) {
        api.__debug.resolvePrompt('wrong');
        api.__debug.resolvePrompt('timeout');
      } else {
        api.__debug.resolvePrompt('correct');
      }
      return { promptId, targetWordId, lives: run.lives, ended: run.ended };
    }, round < 4);
    expect(prompt.lives).toBeGreaterThan(0);
    expect(prompt.ended).toBe(false);
    firstPass.push(prompt.targetWordId);
    if (round + 1 < deck.length) await waitForNextPrompt(prompt.promptId);
  }
  expect(new Set(firstPass)).toEqual(new Set(deck));

  const readTotals = () => page.evaluate(() => ({
    coins: window.LLWordsetGames.__ctx.run.coins,
    recordedAnswers: window.__queuedProgressEvents.length
  }));
  const playedTotals = await readTotals();
  expect(playedTotals.coins).toBeGreaterThan(0);
  expect(playedTotals.recordedAnswers).toBeGreaterThan(0);
  const modal = page.locator('[data-ll-wordset-game-overlay]');
  await expect(modal).toHaveAttribute('data-ll-wordset-game-overlay-mode', 'game-over');
  await expect(modal.locator('[data-ll-picture-results] span').last()).toHaveText('↻4');
  await expect(modal.getByRole('button', { name: 'Learn new words' })).toHaveText('');
  await expect(modal.locator('[data-ll-game-learn] svg')).toBeVisible();
  await modal.locator('[data-ll-wordset-game-replay]').click();
  await waitForActivePrompt(page, 'bubble-pop');
  const afterReplay = await readTotals();
  for (let round = 0; round < 4; round += 1) {
    const promptId = await page.evaluate(() => {
      const debug = window.LLWordsetGames.__debug;
      const { promptId } = debug.getRunState();
      debug.resolvePrompt('timeout');
      return promptId;
    });
    await waitForNextPrompt(promptId);
  }
  expect(await readTotals()).toEqual(afterReplay);
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeHidden();
});

test('bubble pop floats options upward and resolves clicks through the canvas', async ({ page }) => {
  await page.clock.install();
  await mountGamesPage(page, { isLoggedIn: true });

  await expect(gameLaunchButton(page, 'bubble-pop')).toBeEnabled();
  // Advance only by measured frame windows, without counting browser round trips.
  await page.clock.pauseAt(new Date(await page.evaluate(() => Date.now()) + 2000));
  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('bubble-pop');
  });

  await expect.poll(async () => {
    await page.clock.runFor(50);
    return page.evaluate(() => {
      const run = window.LLWordsetGames.__debug.getRunState();
      return !!(run && run.slug === 'bubble-pop' && run.targetWordId && run.activeCardCount === 4 && !run.awaitingPrompt);
    });
  }, { intervals: [10, 25, 50] }).toBe(true);

  await expect(page.locator('[data-ll-wordset-game-stage]')).toHaveAttribute('data-ll-wordset-active-game', 'bubble-pop');
  await expect(page.locator('[data-ll-wordset-game-controls]')).toBeHidden();

  const initialState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  const entryHasOverlap = initialState.cardSnapshot
    .filter((card) => card.promptId === initialState.promptId)
    .some((left, leftIndex, cards) =>
      cards.slice(leftIndex + 1).some((right) => {
        const leftRadius = Math.max(28, Math.min(left.width, left.height) * 0.5);
        const rightRadius = Math.max(28, Math.min(right.width, right.height) * 0.5);
        return Math.hypot(left.x - right.x, left.y - right.y) < ((leftRadius + rightRadius) + 8);
      })
    );
  expect(entryHasOverlap).toBe(false);

  await page.clock.runFor(260);
  const movedState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  const initialTarget = initialState.cardSnapshot.find((card) => card.isTarget && card.promptId === initialState.promptId);
  const movedTarget = movedState.cardSnapshot.find((card) => card.isTarget && card.promptId === movedState.promptId);
  expect(initialTarget).toBeTruthy();
  expect(movedTarget).toBeTruthy();
  expect(movedTarget.y).toBeLessThan(initialTarget.y - 6);

  await page.clock.runFor(240);
  const handoffState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  await page.clock.runFor(90);
  const settledState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  const handoffTarget = handoffState.cardSnapshot.find((card) => card.isTarget && card.promptId === handoffState.promptId);
  const settledTarget = settledState.cardSnapshot.find((card) => card.isTarget && card.promptId === settledState.promptId);
  expect(handoffTarget).toBeTruthy();
  expect(settledTarget).toBeTruthy();
  expect(Math.abs(settledTarget.x - handoffTarget.x)).toBeLessThan(12);

  await page.clock.runFor(180);
  const stableMotionState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  const maxCardDisplacement = settledState.cardSnapshot
    .filter((card) => card.promptId === settledState.promptId && !card.exploding)
    .reduce((maxDistance, previousCard) => {
      const nextCard = stableMotionState.cardSnapshot.find((candidate) =>
        candidate.wordId === previousCard.wordId
        && candidate.promptId === stableMotionState.promptId
        && !candidate.exploding
      );
      if (!nextCard) {
        return maxDistance;
      }
      return Math.max(
        maxDistance,
        Math.hypot(nextCard.x - previousCard.x, nextCard.y - previousCard.y)
      );
    }, 0);
  expect(maxCardDisplacement).toBeLessThan(20);

  const blastCandidate = movedState.cardSnapshot
    .filter((card) => !card.isTarget && card.promptId === movedState.promptId)
    .map((card) => ({
      wordId: card.wordId,
      distance: Math.hypot(card.x - movedTarget.x, card.y - movedTarget.y)
    }))
    .sort((left, right) => left.distance - right.distance)[0];
  expect(blastCandidate).toBeTruthy();

  const clickPoint = await page.evaluate(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    const canvas = document.querySelector('[data-ll-wordset-game-canvas]');
    const target = run && Array.isArray(run.cardSnapshot)
      ? run.cardSnapshot.find((card) => card.isTarget && card.promptId === run.promptId && !card.exploding)
      : null;
    if (!run || !canvas || !target) {
      return null;
    }
    const rect = canvas.getBoundingClientRect();
    return {
      x: rect.left + ((target.x / Math.max(1, canvas.clientWidth || run.width)) * rect.width),
      y: rect.top + ((target.y / Math.max(1, canvas.clientHeight || run.height)) * rect.height)
    };
  });
  expect(clickPoint).toBeTruthy();
  const preCorrectState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(preCorrectState).toBeTruthy();
  await page.mouse.click(clickPoint.x, clickPoint.y);

  await page.clock.runFor(90);
  const blastState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  const poppedTarget = blastState.cardSnapshot.find((card) => card.isTarget && card.promptId === movedState.promptId);
  const pushedNeighbor = blastState.cardSnapshot.find((card) => card.wordId === blastCandidate.wordId);
  const originalNeighbor = movedState.cardSnapshot.find((card) => card.wordId === blastCandidate.wordId);
  expect(poppedTarget).toBeTruthy();
  expect(pushedNeighbor).toBeTruthy();
  expect(originalNeighbor).toBeTruthy();
  expect(
    Math.hypot(
      pushedNeighbor.x - originalNeighbor.x,
      pushedNeighbor.y - originalNeighbor.y
    )
  ).toBeGreaterThan(4);
  const burstOrigin = preCorrectState.cardSnapshot.find((card) =>
    card.isTarget && card.promptId === preCorrectState.promptId && !card.exploding
  );
  expect(burstOrigin).toBeTruthy();
  const priorPromptEscapes = blastState.cardSnapshot
    .filter((card) => card.promptId === preCorrectState.promptId && card.resolvedFalling && !card.exploding)
    .map((card) => {
      const previousCard = preCorrectState.cardSnapshot.find((entry) =>
        entry.wordId === card.wordId && entry.promptId === preCorrectState.promptId
      );
      if (!previousCard) {
        return null;
      }
      return {
        radialGain: Math.hypot(card.x - burstOrigin.x, card.y - burstOrigin.y) - Math.hypot(previousCard.x - burstOrigin.x, previousCard.y - burstOrigin.y),
        travelDistance: Math.hypot(card.x - previousCard.x, card.y - previousCard.y)
      };
    })
    .filter(Boolean);
  expect(priorPromptEscapes.length).toBeGreaterThan(0);
  const maxEscapeTravel = priorPromptEscapes.reduce((maxDistance, entry) => Math.max(maxDistance, entry.travelDistance), 0);
  const minRadialGain = priorPromptEscapes.reduce((minDistance, entry) => Math.min(minDistance, entry.radialGain), Infinity);
  expect(maxEscapeTravel).toBeGreaterThan(34);
  expect(minRadialGain).toBeGreaterThan(8);
  const forcedSideExit = await page.evaluate(() => {
    const ctx = window.LLWordsetGames.__ctx;
    const run = ctx && ctx.run;
    if (!run) {
      return null;
    }
    const releasedCard = run.cards.find((card) => card && card.resolvedFalling && !card.exploding);
    if (!releasedCard) {
      return null;
    }
    const stageWidth = Math.max(1, Number(run.width) || 0);
    const cardWidth = Math.max(1, Number(releasedCard.width) || 0);
    releasedCard.bubbleBaseX = stageWidth - (cardWidth / 2) - 2;
    releasedCard.bubbleBaseY = Number(releasedCard.y) || Number(releasedCard.bubbleBaseY) || 0;
    releasedCard.x = releasedCard.bubbleBaseX;
    releasedCard.releaseDriftX = Math.max(980, Number(releasedCard.releaseDriftX) || 0);
    releasedCard.releaseDriftY = -40;
    releasedCard.bubbleImpulseVelocityX = 0;
    releasedCard.bubbleImpulseVelocityY = 0;
    return {
      wordId: Number(releasedCard.word && releasedCard.word.id) || 0,
      promptId: Number(releasedCard.promptId) || 0,
      stageWidth
    };
  });
  expect(forcedSideExit).toBeTruthy();
  await page.clock.resume();
  await expect.poll(async () => page.evaluate((releaseKey) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    const card = run && run.cardSnapshot.find((candidate) =>
      candidate.wordId === releaseKey.wordId && candidate.promptId === releaseKey.promptId
    );
    return !card || card.x > releaseKey.stageWidth;
  }, forcedSideExit), { timeout: 2000 }).toBe(true);
  await expect.poll(async () => page.evaluate((releaseKey) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !run || !run.cardSnapshot.some((card) =>
      card.wordId === releaseKey.wordId && card.promptId === releaseKey.promptId
    );
  }, forcedSideExit), { timeout: 2000 }).toBe(true);

  await page.waitForFunction(() => {
    const queued = Array.isArray(window.__queuedProgressEvents) ? window.__queuedProgressEvents : [];
    return queued.length >= 2;
  });
  await page.waitForFunction(() => {
    const events = Array.isArray(window.__audioEventLog) ? window.__audioEventLog : [];
    return events.includes('bubble-pop-feedback');
  });

  const progressEvents = await page.evaluate(() => window.__queuedProgressEvents.slice());
  expect(progressEvents[0].entry.payload.game_slug).toBe('bubble-pop');
  expect(progressEvents[1].entry.payload.game_slug).toBe('bubble-pop');
  expect(progressEvents[1].entry.isCorrect).toBe(true);
  await expect(page.locator('[data-ll-wordset-game-coins]')).toHaveText('1');
});

test('bubble pop uses a white matte behind wide images inside the bubble', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildWideBubblePopWords(6)
  });

  await expect(gameLaunchButton(page, 'bubble-pop')).toBeEnabled();
  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('bubble-pop');
  });

  await waitForActivePrompt(page, 'bubble-pop');

  const sampledPixel = await page.waitForFunction(() => {
    const { canvas, canvasContext, run, imageCache } = window.LLWordsetGames.__ctx;
    const card = run?.cards.find((entry) => !entry.exploding && !entry.entryRevealMs
      && imageCache[entry.word.image]?.status === 'loaded');
    if (!card || !canvasContext) return null;

    const radius = Math.min(card.width, card.height) / 2;
    const sampleX = Math.round(card.x * run.dpr);
    const sampleY = Math.round((card.y - radius * 0.6) * run.dpr);
    if (sampleX < 0 || sampleX >= canvas.width || sampleY < 0 || sampleY >= canvas.height) return null;

    try {
      const pixel = Array.from(canvasContext.getImageData(sampleX, sampleY, 1, 1).data);
      return pixel[3] ? { pixel } : null;
    } catch (error) {
      if (error.name !== 'InvalidStateError') throw error;
      return null; // WebKit may not have committed the canvas frame yet.
    }
  });

  const matteSample = await sampledPixel.jsonValue();
  expect(matteSample).toBeTruthy();
  expect(matteSample.pixel[0]).toBeGreaterThanOrEqual(248);
  expect(matteSample.pixel[1]).toBeGreaterThanOrEqual(248);
  expect(matteSample.pixel[2]).toBeGreaterThanOrEqual(248);
  expect(matteSample.pixel[3]).toBeGreaterThanOrEqual(245);
});

test.describe('Bubble Pop tablet taps', () => {
  test.use({ viewport: { width: 800, height: 1280 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });

  for (const [input, blocked] of [
    ['normal', []],
    ['touchstart only', ['pointerdown', 'mousedown', 'click']],
    ['click only', ['pointerdown', 'touchstart', 'mousedown']]
  ]) {
    test(`one tap on a moving picture earns one coin (${input})`, async ({ page }) => {
      await mountGamesPage(page, { isLoggedIn: true, directPictureGame: true });
      await page.locator('[data-ll-young-bubble-pop]').tap();
      await waitForActivePrompt(page, 'bubble-pop');
      const canvas = page.locator('[data-ll-wordset-game-canvas]');
      await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.cards.some(c => c.isTarget && !c.entryRevealMs));
      const point = await canvas.evaluate((board, types) => {
        // Keep native hit testing while simulating an interrupted event sequence.
        for (const type of types) {
          window.addEventListener(type, event => event.stopPropagation(), { capture: true, once: true });
        }
        const run = window.LLWordsetGames.__ctx.run;
        const card = run.cards.find(c => c.isTarget && c.promptId === run.prompt.promptId);
        const rect = board.getBoundingClientRect();
        return { x: rect.left + card.x * rect.width / run.width, y: rect.top + card.y * rect.height / run.height };
      }, blocked);
      await page.touchscreen.tap(point.x, point.y);
      expect(await page.evaluate(() => window.LLWordsetGames.__debug.getRunState().coins)).toBe(1);
      await expect(canvas).toHaveCSS('touch-action', 'none');
      await expect(canvas).toHaveCSS('-webkit-tap-highlight-color', 'rgba(0, 0, 0, 0)');
    });
  }
});

test('Bubble Pop uses the new touch when a thumb is already resting on the tablet', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true, directPictureGame: true, promptAudioDurationSeconds: 0.2 });
  await page.locator('[data-ll-young-bubble-pop]').click();
  await waitForActivePrompt(page, 'bubble-pop');
  await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.cards.every(c => !c.entryRevealMs));
  const coins = await page.evaluate(() => {
    const { canvas, run } = window.LLWordsetGames.__ctx;
    const card = run.cards.find(c => c.isTarget);
    const rect = canvas.getBoundingClientRect();
    const thumb = { identifier: 1, clientX: 0, clientY: 0 };
    const tap = {
      identifier: 2,
      clientX: rect.left + card.x * rect.width / run.width,
      clientY: rect.top + card.y * rect.height / run.height
    };
    canvas.dispatchEvent(Object.assign(new Event('touchstart', { bubbles: true, cancelable: true }), {
      touches: [thumb, tap], changedTouches: [tap]
    }));
    return run.coins;
  });
  expect(coins).toBe(1);
});

test('bubble pop treats one touch press as one pop even when a synthetic mouse event follows', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    audioLoadDelayMs: 15,
    promptAudioDurationSeconds: 0.35
  });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('bubble-pop');
  });
  await waitForActivePrompt(page, 'bubble-pop');

  await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.cards.every(c => !c.entryRevealMs));
  const dispatched = await page.evaluate(() => {
    window.__audioEventLog = [];

    const ctx = window.LLWordsetGames.__ctx;
    const run = ctx && ctx.run;
    const canvas = document.querySelector('[data-ll-wordset-game-canvas]');
    const target = run && Array.isArray(run.cards)
      ? run.cards.find((card) =>
        card
        && card.isTarget
        && !card.exploding
        && !card.resolvedFalling
        && Number(card.promptId) === Number(run.prompt && run.prompt.promptId)
      )
      : null;

    if (!run || !canvas || !target || typeof PointerEvent !== 'function') {
      return false;
    }

    run.decorativeBubbleIdCounter = Number(run.decorativeBubbleIdCounter || 0) + 1;
    run.decorativeBubbles.push({
      id: run.decorativeBubbleIdCounter,
      x: Number(target.x),
      y: Number(target.y),
      baseX: Number(target.x),
      baseY: Number(target.y),
      radius: Math.max(18, Math.min(Number(target.width) || 0, Number(target.height) || 0) * 0.24),
      alpha: 0.18,
      speed: 0,
      wanderVelocityX: 0,
      driftXAmplitudePrimary: 0,
      driftXAmplitudeSecondary: 0,
      driftYAmplitudePrimary: 0,
      driftYAmplitudeSecondary: 0,
      driftHzXPrimary: 0.01,
      driftHzXSecondary: 0.01,
      driftHzYPrimary: 0.01,
      driftHzYSecondary: 0.01,
      driftPhaseXPrimary: 0,
      driftPhaseXSecondary: 0,
      driftPhaseYPrimary: 0,
      driftPhaseYSecondary: 0,
      bubbleImpulseVelocityX: 0,
      bubbleImpulseVelocityY: 0,
      exploding: false,
      removeAt: 0,
      explosionDuration: 180
    });

    const rect = canvas.getBoundingClientRect();
    const clientX = rect.left + ((target.x / Math.max(1, canvas.clientWidth || run.width)) * rect.width);
    const clientY = rect.top + ((target.y / Math.max(1, canvas.clientHeight || run.height)) * rect.height);

    canvas.dispatchEvent(new PointerEvent('pointerdown', {
      bubbles: true,
      cancelable: true,
      pointerId: 1,
      pointerType: 'touch',
      clientX,
      clientY
    }));
    const touch = { identifier: 1, target: canvas, clientX, clientY };
    canvas.dispatchEvent(Object.assign(new Event('touchstart', { bubbles: true, cancelable: true }), {
      touches: [touch], changedTouches: [touch]
    }));
    canvas.dispatchEvent(new MouseEvent('mousedown', {
      bubbles: true,
      cancelable: true,
      clientX,
      clientY,
      view: window
    }));
    canvas.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, clientX, clientY }));

    return true;
  });
  expect(dispatched).toBe(true);

  await page.waitForFunction(() => {
    const events = Array.isArray(window.__audioEventLog) ? window.__audioEventLog : [];
    return events.filter((entry) => entry === 'bubble-pop-feedback').length >= 1;
  });
  await page.waitForTimeout(180);

  const bubbleFeedbackCount = await page.evaluate(() => (
    Array.isArray(window.__audioEventLog)
      ? window.__audioEventLog.filter((entry) => entry === 'bubble-pop-feedback').length
      : 0
  ));
  expect(bubbleFeedbackCount).toBe(1);
});

test('Bubble Pop uses the shared launch color for Resume on the pause overlay', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    configOverrides: { games: { icons: {
      'space-shooter': '<svg viewBox="0 0 24 24"><path d="M12 2l6 18H6z"/></svg>',
      'bubble-pop': '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"/></svg>'
    } } }
  });
  const launchFill = await gameLaunchButton(page, 'bubble-pop').evaluate(button => getComputedStyle(button).backgroundColor);

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('bubble-pop');
  });

  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.slug === 'bubble-pop' && run.targetWordId && !run.awaitingPrompt);
  });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.togglePause();
  });

  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-replay]')).toHaveText('Resume');
  const resume = page.locator('[data-ll-wordset-game-replay]');
  await expect(resume).toBeFocused();
  await page.keyboard.press('Tab');
  await expect(page.locator('[data-ll-wordset-game-return]')).toBeFocused();

  const overlay = page.locator('[data-ll-wordset-game-overlay]');
  await expect(overlay).toHaveAttribute('data-ll-wordset-game-overlay-mode', 'paused');
  await expect(overlay.locator('[data-ll-wordset-game-overlay-icon] svg circle')).toBeVisible();
  const back = overlay.getByRole('button', { name: 'Back to games' });
  await expect(resume).toHaveCSS('background-image', 'none');
  await expect(resume).toHaveCSS('background-color', launchFill);
  await expect(back).toBeVisible();
  await expect(back).not.toHaveCSS('background-color', launchFill);
});

test('Back to games exits a paused game without prompting', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, { isLoggedIn: true });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('bubble-pop');
  });
  await waitForActivePrompt(page, 'bubble-pop');

  await page.locator('[data-ll-wordset-game-pause-toggle]').click();
  const returnButton = page.locator('[data-ll-wordset-game-return]');
  await expect(returnButton).toHaveText('Back to games');
  await expectGameExit(page, () => returnButton.click());

  await expect(page.locator('[data-ll-wordset-games-catalog]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-games-back-label]')).toHaveText('Test Wordset');
  await expect(page.locator('[data-ll-wordset-games-page-title]')).toHaveText('Games');

  const contextState = await page.evaluate(() => window.LLWordsetGames.__debug.getContext());
  expect(contextState).toBeTruthy();
  expect(contextState.gameRunning).toBe(false);
  expect(contextState.stageHidden).toBe(true);
});

test('bubble pop decorative bubbles pop without affecting score or progress', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('bubble-pop');
  });

  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.slug === 'bubble-pop' && run.decorativeBubbleCount > 0 && run.targetWordId && !run.awaitingPrompt);
  });

  const beforeState = await page.evaluate(() => ({
    progressCount: Array.isArray(window.__queuedProgressEvents) ? window.__queuedProgressEvents.length : 0,
    coins: String(document.querySelector('[data-ll-wordset-game-coins]')?.textContent || ''),
    lives: String(document.querySelector('[data-ll-wordset-game-lives]')?.textContent || '')
  }));

  const poppedBubbleId = await page.evaluate(() => {
    const { run, canvas } = window.LLWordsetGames.__ctx;
    const bubble = run.decorativeBubbles.find((entry) => !entry.exploding
      && entry.y >= entry.radius && entry.y <= run.height - entry.radius
      && run.cards.every((card) => Math.hypot(entry.x - card.x, entry.y - card.y)
        > entry.radius + Math.min(card.width, card.height) / 2 + 18));
    if (!bubble) return 0;

    // Hit the visible center in the same frame in which we choose the moving bubble.
    const rect = canvas.getBoundingClientRect();
    canvas.dispatchEvent(new PointerEvent('pointerdown', {
      bubbles: true,
      cancelable: true,
      pointerId: 1,
      pointerType: 'mouse',
      clientX: rect.left + (bubble.x / run.width) * rect.width,
      clientY: rect.top + (bubble.y / run.height) * rect.height
    }));
    return bubble.id;
  });
  expect(poppedBubbleId).toBeGreaterThan(0);

  await page.waitForFunction((bubbleId) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    if (!run) {
      return false;
    }
    const bubbles = Array.isArray(run.decorativeBubbleSnapshot) ? run.decorativeBubbleSnapshot : [];
    return bubbles.some((bubble) => bubble.id === bubbleId && bubble.exploding) || !bubbles.some((bubble) => bubble.id === bubbleId);
  }, poppedBubbleId);
  await page.waitForFunction(() => {
    const events = Array.isArray(window.__audioEventLog) ? window.__audioEventLog : [];
    return events.includes('bubble-pop-feedback');
  });

  const afterState = await page.evaluate(() => ({
    progressCount: Array.isArray(window.__queuedProgressEvents) ? window.__queuedProgressEvents.length : 0,
    coins: String(document.querySelector('[data-ll-wordset-game-coins]')?.textContent || ''),
    lives: String(document.querySelector('[data-ll-wordset-game-lives]')?.textContent || '')
  }));

  expect(afterState.progressCount).toBe(beforeState.progressCount);
  expect(afterState.coins).toBe(beforeState.coins);
  expect(afterState.lives).toBe(beforeState.lives);
});

test('both games auto-pause after three inactive rounds and resume into the next prompt', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true });

  for (const slug of ['space-shooter', 'bubble-pop']) {
    await expect(gameLaunchButton(page, slug)).toBeEnabled();
    await page.evaluate((requestedSlug) => {
      window.LLWordsetGames.__debug.launch(requestedSlug);
    }, slug);
    await waitForActivePrompt(page, slug);

    let priorPromptId = await page.evaluate(() => {
      const run = window.LLWordsetGames.__debug.getRunState();
      return run ? run.promptId : 0;
    });

    for (let inactiveRound = 1; inactiveRound <= 2; inactiveRound += 1) {
      await page.evaluate(() => {
        window.LLWordsetGames.__debug.resolvePrompt('timeout');
      });
      await page.waitForFunction(({ expectedSlug, previousPromptId, expectedInactiveRound }) => {
        const run = window.LLWordsetGames.__debug.getRunState();
        return !!(run
          && run.slug === expectedSlug
          && !run.paused
          && run.inactiveRounds === expectedInactiveRound
          && run.promptId !== previousPromptId
          && run.targetWordId
          && !run.awaitingPrompt);
      }, {
        expectedSlug: slug,
        previousPromptId: priorPromptId,
        expectedInactiveRound: inactiveRound
      });

      priorPromptId = await page.evaluate(() => {
        const run = window.LLWordsetGames.__debug.getRunState();
        return run ? run.promptId : 0;
      });
    }

    await page.evaluate(() => {
      window.LLWordsetGames.__debug.resolvePrompt('timeout');
    });
    await page.waitForFunction((expectedSlug) => {
      const run = window.LLWordsetGames.__debug.getRunState();
      return !!(run
        && run.slug === expectedSlug
        && run.paused
        && run.inactiveRounds === 3
        && run.pauseReason === 'inactivity');
    }, slug);

    await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeVisible();
    await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('Paused');
    await expect(page.locator('[data-ll-wordset-game-overlay-summary]')).toHaveText('Paused after 3 rounds without input.');

    const pausedPromptId = await page.evaluate(() => {
      const run = window.LLWordsetGames.__debug.getRunState();
      return run ? run.promptId : 0;
    });

    await page.click('[data-ll-wordset-game-replay]');
    await page.waitForFunction(({ expectedSlug, previousPromptId }) => {
      const run = window.LLWordsetGames.__debug.getRunState();
      return !!(run
        && run.slug === expectedSlug
        && !run.paused
        && run.inactiveRounds === 0
        && run.promptId !== previousPromptId
        && run.targetWordId
        && !run.awaitingPrompt);
    }, {
      expectedSlug: slug,
      previousPromptId: pausedPromptId
    });

    await closeRunPopup(page);
    await expect(page.locator('[data-ll-wordset-games-catalog]')).toBeVisible();
  }
});

test('space shooter launches with safe option mixes and records progress flows', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true });

  await expect(gameLaunchButton(page, 'space-shooter')).toBeEnabled();
  await expect(gameStatus(page, 'space-shooter')).toHaveText('7 words ready');
  await expect(gameLaunchButton(page, 'bubble-pop')).toBeEnabled();
  await expect(gameStatus(page, 'bubble-pop')).toHaveText('7 words ready');
  const catalogContext = await page.evaluate(() => window.LLWordsetGames.__debug.getContext());
  expect(catalogContext.availableWordCount).toBe(7);
  expect(catalogContext.launchWordCap).toBe(6);
  expect(catalogContext.launchWordCount).toBe(6);

  const catalogDimensions = await page.evaluate(() => {
    const root = document.querySelector('[data-ll-wordset-games-root]');
    const card = document.querySelector('[data-game-slug="space-shooter"]');
    return {
      rootWidth: root ? Math.round(root.getBoundingClientRect().width) : 0,
      cardWidth: card ? Math.round(card.getBoundingClientRect().width) : 0
    };
  });
  expect(catalogDimensions.cardWidth).toBeGreaterThan(0);
  expect(catalogDimensions.rootWidth).toBeGreaterThanOrEqual(catalogDimensions.cardWidth);

  await page.evaluate(() => {
    // Keep the first prompt pending until we have inspected the real loading state.
    window.__audioReadyBarrier = new Promise(resolve => { window.releasePromptAudio = resolve; });
    window.LLWordsetGames.__debug.launch();
  });

  await expect(page.locator('[data-ll-wordset-game-stage]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-loading]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-overlay-card]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-game-fire-keycap]')).toBeVisible();
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.awaitingPrompt && !run.targetWordId);
  });
  const stageDimensions = await page.evaluate(() => {
    const root = document.querySelector('[data-ll-wordset-games-root]');
    const dialog = document.querySelector('[data-ll-wordset-game-run-dialog]');
    const stage = document.querySelector('[data-ll-wordset-game-stage]');
    return {
      rootWidth: root ? Math.round(root.getBoundingClientRect().width) : 0,
      dialogWidth: dialog ? Math.round(dialog.getBoundingClientRect().width) : 0,
      stageWidth: stage ? Math.round(stage.getBoundingClientRect().width) : 0
    };
  });
  expect(stageDimensions.stageWidth).toBeGreaterThan(0);
  expect(stageDimensions.dialogWidth).toBeGreaterThanOrEqual(stageDimensions.stageWidth);
  await page.evaluate(() => window.releasePromptAudio());
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.targetWordId && run.activeCardCount === 4 && !run.awaitingPrompt);
  });
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-games-back-label]')).toHaveText('Test Wordset');
  await expect(page.locator('[data-ll-wordset-games-page-title]')).toHaveText('Games');

  const initialRun = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(initialRun.activeCardCount).toBe(4);
  expect(['question', 'isolation', 'introduction']).toContain(initialRun.promptRecordingType);
  expect(initialRun.promptAudioDurationMs).toBeGreaterThanOrEqual(4000);
  expect(initialRun.cardSpeed).toBeLessThan(86);
  expect(initialRun.promptDistractorMode).toBe('mixed');
  expect(new Set(initialRun.cardWordIds).size).toBeLessThanOrEqual(6);
  expect(
    initialRun.cardSnapshot
      .filter((card) => card.promptId === initialRun.promptId)
      .some((card) => (card.y - (card.height / 2)) < 0)
  ).toBe(true);

  await page.waitForTimeout(160);
  const midEntryRun = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  const initialCardYByWordId = Object.fromEntries(
    initialRun.cardSnapshot
      .filter((card) => card.promptId === initialRun.promptId)
      .map((card) => [card.wordId, card.y])
  );
  expect(
    midEntryRun.cardSnapshot
      .filter((card) => card.promptId === midEntryRun.promptId)
      .some((card) => card.y > ((initialCardYByWordId[card.wordId] || 0) + 8))
  ).toBe(true);

  await page.waitForTimeout(460);
  const revealedRun = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  const revealedCards = revealedRun.cardSnapshot.filter((card) => card.promptId === revealedRun.promptId);
  const revealedCardYByWordId = Object.fromEntries(revealedCards.map((card) => [card.wordId, card.y]));
  expect(
    revealedCards.every((card) => (card.y - (card.height / 2)) >= 0)
  ).toBe(true);
  expect(
    midEntryRun.cardSnapshot
      .filter((card) => card.promptId === midEntryRun.promptId)
      .some((card) => card.y < ((revealedCardYByWordId[card.wordId] || card.y) - 6))
  ).toBe(true);
  expect(Math.max(...revealedCards.map((card) => card.y)) - Math.min(...revealedCards.map((card) => card.y))).toBeGreaterThanOrEqual(18);
  expect(new Set(revealedCards.map((card) => card.speed)).size).toBeGreaterThan(1);

  const disallowedPairs = [
    [101, 102],
    [103, 104],
    [105, 106]
  ];
  disallowedPairs.forEach(([left, right]) => {
    expect(initialRun.cardWordIds).not.toEqual(expect.arrayContaining([left, right]));
  });
  const wrongResolved = await page.evaluate(() => window.LLWordsetGames.__debug.resolvePrompt('wrong'));
  expect(wrongResolved).toBe(true);
  await page.waitForFunction((targetWordId) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    if (!run || run.targetWordId !== targetWordId) {
      return false;
    }
    return run.activeCardCount === 3
      && Array.isArray(run.cardSnapshot)
      && run.cardSnapshot.filter((card) => card.promptId === run.promptId && !card.exploding).length === 3;
  }, initialRun.targetWordId);

  let progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  expect(progressEvents).toHaveLength(2);
  expect(progressEvents[0].type).toBe('word_exposure');
  expect(progressEvents[1].type).toBe('word_outcome');
  expect(progressEvents[1].entry.isCorrect).toBe(false);
  expect(progressEvents[1].entry.hadWrongBefore).toBe(false);
  expect(progressEvents[1].entry.payload.recording_type).toBe(initialRun.promptRecordingType);
  await expect(page.locator('[data-ll-wordset-game-lives]')).toHaveText('2');

  await page.evaluate(() => {
    window.__audioEventLog = [];
    window.LLWordsetGames.__debug.resolvePrompt('correct');
  });
  await page.waitForFunction((priorPromptId, priorTargetWordId) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run
      && run.promptsResolved === 1
      && run.promptId !== priorPromptId
      && run.targetWordId !== priorTargetWordId
      && run.activeCardCount === 4
      && Array.isArray(run.cardSnapshot)
      && run.cardSnapshot.length > 4
      && run.cardSnapshot.some((card) => card.promptId === priorPromptId && card.resolvedFalling && !card.exploding));
  }, initialRun.promptId, initialRun.targetWordId);

  let resolvedState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(resolvedState.cardSnapshot.some((card) => card.promptId === initialRun.promptId && card.resolvedFalling && !card.exploding)).toBe(true);
  expect(resolvedState.cardSpeed).toBeGreaterThan(initialRun.cardSpeed);
  expect(resolvedState.promptDistractorMode).toBe('same-category');
  expect(resolvedState.sameCategoryDistractorCount).toBeGreaterThanOrEqual(1);

  const audioEventsAfterCorrect = await page.evaluate(() => window.__audioEventLog.slice());
  const correctFeedbackIndex = audioEventsAfterCorrect.indexOf('correct-feedback');
  const correctFeedbackEndedIndex = audioEventsAfterCorrect.indexOf('correct-feedback-ended');
  const nextPromptAudioIndex = audioEventsAfterCorrect.findIndex((entry) => entry.startsWith('prompt:'));
  expect(correctFeedbackIndex).toBeGreaterThanOrEqual(0);
  expect(correctFeedbackEndedIndex).toBeGreaterThan(correctFeedbackIndex);
  expect(nextPromptAudioIndex).toBeGreaterThan(correctFeedbackEndedIndex);

  progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  expect(progressEvents).toHaveLength(3);
  expect(progressEvents[2].entry.isCorrect).toBe(true);
  expect(progressEvents[2].entry.hadWrongBefore).toBe(true);
  expect(progressEvents[2].entry.payload.recording_type).toBe(initialRun.promptRecordingType);
  await expect(page.locator('[data-ll-wordset-game-coins]')).toHaveText('1');

  await page.keyboard.down('Space');
  await expect(page.locator('[data-ll-wordset-game-control="fire"]')).toHaveClass(/is-active/);
  await page.keyboard.up('Space');
  await expect(page.locator('[data-ll-wordset-game-control="fire"]')).not.toHaveClass(/is-active/);

  const pauseSnapshot = await page.evaluate(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    const activeTarget = run && Array.isArray(run.cardSnapshot)
      ? run.cardSnapshot.find((card) => card.isTarget && card.promptId === run.promptId && !card.exploding)
      : null;
    return {
      promptId: run ? run.promptId : 0,
      targetWordId: run ? run.targetWordId : 0,
      targetY: activeTarget ? activeTarget.y : 0
    };
  });

  await page.click('[data-ll-wordset-game-pause-toggle]');
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('Paused');
  await expect(page.locator('[data-ll-wordset-game-replay]')).toHaveText('Resume');
  await expect(page.locator('[data-ll-wordset-game-pause-toggle]')).toHaveClass(/is-paused/);
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.paused);
  });
  const pausedBaseline = await page.evaluate(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    const activeTarget = run && Array.isArray(run.cardSnapshot)
      ? run.cardSnapshot.find((card) => card.isTarget && card.promptId === run.promptId && !card.exploding)
      : null;
    return {
      paused: !!(run && run.paused),
      promptId: run ? run.promptId : 0,
      targetWordId: run ? run.targetWordId : 0,
      targetY: activeTarget ? activeTarget.y : 0
    };
  });
  await page.waitForTimeout(220);
  const pausedRun = await page.evaluate(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    const activeTarget = run && Array.isArray(run.cardSnapshot)
      ? run.cardSnapshot.find((card) => card.isTarget && card.promptId === run.promptId && !card.exploding)
      : null;
    return {
      paused: !!(run && run.paused),
      promptId: run ? run.promptId : 0,
      targetWordId: run ? run.targetWordId : 0,
      targetY: activeTarget ? activeTarget.y : 0
    };
  });
  expect(pausedBaseline.paused).toBe(true);
  expect(pausedBaseline.promptId).toBe(pauseSnapshot.promptId);
  expect(pausedBaseline.targetWordId).toBe(pauseSnapshot.targetWordId);
  expect(pausedRun.paused).toBe(true);
  expect(pausedRun.promptId).toBe(pausedBaseline.promptId);
  expect(pausedRun.targetWordId).toBe(pausedBaseline.targetWordId);
  expect(Math.abs(pausedRun.targetY - pausedBaseline.targetY)).toBeLessThanOrEqual(1);

  await page.click('[data-ll-wordset-game-replay]');
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeHidden();
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && !run.paused);
  });

  const resumedRun = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(resumedRun.promptId).toBe(pauseSnapshot.promptId);
  expect(resumedRun.targetWordId).toBe(pauseSnapshot.targetWordId);

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.resolvePrompt('timeout');
  });
  await page.waitForTimeout(300);

  progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  expect(progressEvents).toHaveLength(5);
  expect(progressEvents[3].type).toBe('word_exposure');
  expect(progressEvents[4].entry.isCorrect).toBe(false);
  expect(progressEvents[4].entry.payload.timeout).toBe(true);
  expect(['question', 'isolation', 'introduction']).toContain(progressEvents[4].entry.payload.recording_type);
  await expect(page.locator('[data-ll-wordset-game-coins]')).toHaveText('0');
  await expect(page.locator('[data-ll-wordset-game-lives]')).toHaveText('2');

  await page.waitForFunction((priorPromptId) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.promptId !== priorPromptId && run.targetWordId && !run.awaitingPrompt);
  }, resumedRun.promptId);
  const postWrongTimeout = await page.evaluate(() => {
    const ctx = window.LLWordsetGames.__ctx;
    if (ctx && ctx.run && ctx.run.prompt) {
      const priorPromptId = ctx.run.prompt.promptId;
      ctx.run.lives = 1;
      ctx.run.prompt.hadWrongBefore = true;
      window.LLWordsetGames.__debug.resolvePrompt('timeout');
      return {
        priorPromptId,
        lives: ctx.run.lives
      };
    }
    return null;
  });
  expect(postWrongTimeout).not.toBeNull();

  progressEvents = await page.evaluate(() => window.__queuedProgressEvents);
  expect(progressEvents).toHaveLength(5);
  expect(progressEvents.filter((entry) => entry.type === 'word_exposure')).toHaveLength(2);
  expect(progressEvents.filter((entry) => entry.type === 'word_outcome')).toHaveLength(3);
  await expect(page.locator('[data-ll-wordset-game-lives]')).toHaveText('1');

  await page.waitForFunction(({ priorPromptId, lives }) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run
      && run.promptId !== priorPromptId
      && run.targetWordId
      && !run.awaitingPrompt
      && run.lives === lives);
  }, postWrongTimeout);
  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeHidden();

  await page.evaluate(() => {
    const ctx = window.LLWordsetGames.__ctx;
    if (ctx && ctx.run) {
      ctx.run.lives = 1;
    }
    window.LLWordsetGames.__debug.resolvePrompt('wrong');
  });

  await expect(page.locator('[data-ll-wordset-game-overlay]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('Run Complete');

  const flushCountAfterGameOver = await page.evaluate(() => window.__flushCount);
  expect(flushCountAfterGameOver).toBeGreaterThanOrEqual(1);

  await page.click('[data-ll-wordset-game-replay]');
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.targetWordId && run.lives === 3);
  });
  let replayState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(replayState.coins).toBe(0);
  expect(replayState.lives).toBe(3);

  await closeRunPopup(page);
  await expect(page.locator('[data-ll-wordset-games-catalog]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-games-back-label]')).toHaveText('Test Wordset');
  await expect(page.locator('[data-ll-wordset-games-page-title]')).toHaveText('Games');

  const scrollCallCount = await page.evaluate(() => (
    (Array.isArray(window.__scrollCalls) ? window.__scrollCalls.length : 0)
    + (Array.isArray(window.__dialogScrollCalls) ? window.__dialogScrollCalls.length : 0)
  ));
  expect(scrollCallCount).toBe(0);

  const finalFlushCount = await page.evaluate(() => window.__flushCount);
  expect(finalFlushCount).toBeGreaterThan(flushCountAfterGameOver);

  const progressContext = await page.evaluate(() => window.__progressContext);
  expect(progressContext.wordsetId || progressContext.wordset_id).toBe(77);
});

test('closing Bubble Pop during a preload cannot mark an unheard word unavailable', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, { isLoggedIn: true, configOverrides: { progressStorageScope: 'abandoned' } });
  await page.evaluate(() => {
    window.__audioReadyBarrier = new Promise(resolve => { window.releasePromptAudio = resolve; });
    const post = window.jQuery.post;
    window.jQuery.post = function (url, data) {
      return post.call(this, url, data).then(response => {
        if (data.game_slug === 'bubble-pop') response.data.game.bubble_cycle_remaining = response.data.game.words.length;
        return response;
      });
    };
  });
  const launch = gameLaunchButton(page, 'bubble-pop');
  await launch.click();
  await page.waitForFunction(() => {
    const ctx = window.LLWordsetGames.__ctx;
    if (!ctx.run?.bubbleCycle) return false;
    const key = Object.keys(ctx.audioPreloadCache).find(url => url.includes('/audio/10'));
    if (!key) return false;
    window.abandoned = ctx.audioPreloadCache[key];
    window.beforeClose = JSON.stringify(ctx.bubbleCycleHistory);
    return true;
  });
  await closeRunPopup(page);
  const state = await page.evaluate(async () => {
    const ctx = window.LLWordsetGames.__ctx;
    window.abandoned.audio.dispatchEvent(new Event('error'));
    window.releasePromptAudio();
    await window.abandoned.promise;
    await new Promise(requestAnimationFrame);
    return {
      historyChanged: window.beforeClose !== JSON.stringify(ctx.bubbleCycleHistory),
      retiredSource: window.abandoned.audio.src,
      pending: Object.values(ctx.audioPreloadCache).filter(resource => resource.status !== 'loaded').length
    };
  });
  expect(state).toEqual({historyChanged: false, retiredSource: '', pending: 0});
  await launch.click();
  await waitForActivePrompt(page, 'bubble-pop');
});

test('Space Shooter retries the same media after a temporary preload outage', async ({ page }) => {
  const words = buildSpaceShooterWords().map(word => ({...word, audio_files: word.audio_files.slice(0, 1)}));
  await mountGamesPage(page, { isLoggedIn: true, words });
  await page.evaluate(() => {
    Math.random = () => 0.1;
    const load = Audio.prototype.load;
    window.restoreAudio = () => { Audio.prototype.load = load; };
    Audio.prototype.load = function () {
      if (this.src.includes('/audio/10')) this.dispatchEvent(new Event('error'));
      else load.call(this);
    };
  });
  await gameLaunchButton(page, 'space-shooter').click();
  const overlay = page.locator('[data-ll-wordset-game-overlay]');
  await page.waitForFunction(() => window.LLWordsetGames.__ctx.run?.ended || window.LLWordsetGames.__ctx.overlayMode === 'launch-error');
  await expect(overlay).toHaveAttribute('data-ll-wordset-game-overlay-mode', 'launch-error', { timeout: 1000 });
  await page.evaluate(() => window.restoreAudio());
  await overlay.locator('[data-ll-wordset-game-replay]').click();
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__ctx.run;
    return run && (run.ended || run.prompt);
  });
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.ended)).toBe(false);
  await waitForActivePrompt(page, 'space-shooter');
  expect(await page.evaluate(() => window.__queuedProgressEvents)).toEqual([]);
});

test('Bubble Pop holds a blocked prompt until the learner enables audio', async ({page}) => {
  await mountGamesPage(page, {isLoggedIn: true});
  await page.evaluate(() => {
    const play = Audio.prototype.play;
    Audio.prototype.play = function () {
      if (this.src.startsWith('data:audio/wav')) {
        window.primedPlayer = this;
        return Promise.resolve();
      }
      if (this.src.includes('/audio/10') && !window.blockedPlayer) {
        window.blockedPlayer = this;
        return Promise.reject(new DOMException('Gesture needed', 'NotAllowedError'));
      }
      return play.call(this);
    };
  });
  await gameLaunchButton(page, 'bubble-pop').click();
  await page.waitForFunction(() => window.blockedPlayer);
  const resume = page.locator('[data-ll-wordset-game-replay]');
  await expect(resume).toHaveAccessibleName('Replay prompt', {timeout: 1500});
  await expect(resume.locator('svg')).toBeVisible();
  await expect(resume).toBeFocused();
  const paused = await page.evaluate(async () => {
    const run = window.LLWordsetGames.__ctx.run;
    const remaining = run.prompt.bubbleTimeRemainingMs;
    await new Promise(requestAnimationFrame);
    await new Promise(requestAnimationFrame);
    return {
      primed: window.primedPlayer === window.blockedPlayer, paused: run.paused, frame: run.rafId,
      unchanged: remaining === run.prompt.bubbleTimeRemainingMs, id: run.prompt.promptId, src: run.prompt.audioUrl
    };
  });
  expect(paused).toMatchObject({primed: true, paused: true, frame: 0, unchanged: true});
  await resume.click();
  await page.waitForFunction(() => window.__audioEventLog.length);
  expect(await page.evaluate(() => window.__audioEventLog[0])).toBe('prompt:' + paused.src.split('/').pop());
  expect(await page.evaluate(() => window.LLWordsetGames.__debug.getRunState())).toMatchObject({
    paused: false, promptsResolved: 0, promptId: paused.id
  });
  expect(await page.evaluate(() => window.__queuedProgressEvents)).toEqual([]);
  await page.locator('[data-ll-wordset-game-pause-toggle]').click();
  await expect(resume).toHaveText('Resume');
  await expect(resume.locator('svg')).toHaveCount(0);
});

for (const slug of ['bubble-pop', 'space-shooter']) {
  test(`${slug} waits for the actual player and retries the same prompt when playback stalls`, async ({ page }) => {
    await page.clock.install();
    const settings = { assetPreloadTimeoutMs: 1500 };
    await mountGamesPage(page, { isLoggedIn: true, spaceShooterOverrides: settings, bubblePopOverrides: settings });
    await page.evaluate(() => {
      const play = Audio.prototype.play;
      Audio.prototype.play = function () {
        if (this.src.includes('/audio/10') && !window.failFirstPlay) {
          return new Promise((_, reject) => { window.failFirstPlay = () => reject(new Error('late failure')); });
        }
        return play.call(this);
      };
    });
    await gameLaunchButton(page, slug).click();
    await page.waitForFunction(() => !!window.failFirstPlay);
    const state = () => page.evaluate(() => {
      const ctx = window.LLWordsetGames.__ctx;
      const { prompt, cards, lives, promptsResolved, paused } = ctx.run;
      return {
        promptId: prompt.promptId, y: cards.find(card => card.isTarget)?.y,
        remaining: prompt.bubbleTimeRemainingMs, lives, promptsResolved, paused,
        seen: ctx.bubbleCycleHistory?.shown?.includes(prompt.target.id) || false,
        events: window.__queuedProgressEvents.length
      };
    });
    const initial = await state();
    await page.clock.runFor(500);
    expect(await state()).toEqual(initial);
    await page.clock.runFor(1300);
    expect(await state()).toEqual({ ...initial, paused: true, seen: false, events: 0 });
    const retry = page.locator('[data-ll-wordset-game-replay]');
    await expect(retry).toHaveAccessibleName('Replay prompt');
    await retry.click();
    await page.waitForFunction(() => window.__audioEventLog.some(event => event.startsWith('prompt:')));
    await page.evaluate(() => window.failFirstPlay());
    await page.clock.runFor(300);
    const playing = await state();
    expect(playing).toMatchObject({
      promptId: initial.promptId, promptsResolved: 0, lives: initial.lives, paused: false,
      seen: slug === 'bubble-pop', events: 0
    });
    expect(playing.y).not.toBe(initial.y);
  });
}

test('Space Shooter waits for a visible tab without overriding a manual pause', async ({page}) => {
  await mountGamesPage(page, {isLoggedIn: true});
  await page.evaluate(() => {
    let visible = true;
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => visible ? 'visible' : 'hidden' });
    window.setVisible = value => {
      visible = value;
      document.dispatchEvent(new Event('visibilitychange'));
    };
    window.__audioReadyBarrier = new Promise(resolve => { window.releasePromptAudio = resolve; });
  });
  await gameLaunchButton(page, 'space-shooter').click();
  await page.waitForFunction(() => window.LLWordsetGames.__ctx.run?.awaitingPrompt);
  await page.evaluate(() => {
    window.setVisible(false);
    window.releasePromptAudio();
  });
  await page.waitForFunction(() => !window.LLWordsetGames.__ctx.run.awaitingPrompt);
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.prompt)).toBeNull();
  expect(await page.evaluate(() => window.__audioEventLog)).toEqual([]);
  await page.evaluate(() => window.setVisible(true));
  await waitForActivePrompt(page, 'space-shooter');
  await page.waitForFunction(() => window.__audioEventLog.length);
  await page.locator('[data-ll-wordset-game-pause-toggle]').click();
  await page.evaluate(() => {
    window.setVisible(false);
    window.setVisible(true);
  });
  await expect(page.locator('[data-ll-wordset-game-replay]')).toBeVisible();
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.paused)).toBe(true);
});

test('deferred launch deadline offers a retry inside the game popup', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    launchRequestHangs: true,
    configOverrides: {
      games: {
        launchRequestTimeoutMs: 250,
        catalog: {
          'space-shooter': {
            slug: 'space-shooter',
            title: 'Space Shooter',
            description: 'Hear the word. Blast the matching picture.',
            minimum_word_count: 5,
            available_word_count: 7,
            launch_word_cap: 6,
            launch_word_count: 6,
            launchable: true,
            reason_code: '',
            category_ids: [11, 22],
            payload_deferred: true,
            words: []
          }
        }
      }
    }
  });

  await gameLaunchButton(page, 'space-shooter').click();
  await expect.poll(async () => page.evaluate(() => window.__gameAjaxCalls.length)).toBe(1);

  const overlay = page.locator('[data-ll-wordset-game-overlay]');
  await expect(overlay).toHaveAttribute('data-ll-wordset-game-overlay-mode', 'launch-error');
  await expect(overlay.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('Unable to load games right now.');
  await expect(overlay.getByRole('button', { name: 'Back to games' })).toBeVisible();
  expect(await page.evaluate(() => window.LLWordsetGames.__debug.getRunState())).toBeNull();

  await page.evaluate(() => {
    window.__gameLaunchRequestHangs = false;
  });
  await overlay.getByRole('button', { name: 'Try again' }).click();
  await waitForActivePrompt(page, 'space-shooter');
  await expect.poll(async () => page.evaluate(() => window.__gameAjaxCalls.length)).toBe(2);
});

test('a level game retries its signed scope, plays only its level words and returns to that wordset', async ({ page }) => {
  const origin = 'https://scoped-games.example.test';
  await page.route(origin + '/**', route => route.fulfill({ contentType: 'text/html', body: '<html><body></body></html>' }));
  await page.goto(origin + '/wordsets/test-wordset/games/#ll_level_game=space-shooter&level=3&nonce=signed-nonce&token=visible-terms');
  let first;
  await page.route(origin+'/level-scope', route=>{first=route;}, {times:1});
  const words = buildLargeSpaceShooterWords(16).slice(7).map(word => ({ ...word, practice_recording_types: ['isolation'],
    audio_files: [{ url: 'https://example.test/audio/' + word.id + '.mp3', recording_type: 'isolation' }] }));
  const earlyDialog = page.getByRole('dialog', {name:'Preparing game...'});
  await mountGamesPage(page, {
    isLoggedIn: true, words, audioLoadDelayMs:15, promptAudioDurationSeconds:0.15,
    wordsetBack:{href:'/wordsets/test-wordset/', title:'Test Wordset', label:'Back to Test Wordset'},
    beforeLevelGameRuntime:async () => {
      await expect(earlyDialog).toBeVisible();
      await expect(earlyDialog.locator('.ll-game-loading-indicator')).toBeVisible();
      await expect(earlyDialog.getByRole('status')).toHaveText('Preparing game...');
      await expect(earlyDialog.getByRole('status')).toHaveCSS('clip-path', 'inset(50%)');
      await expect(earlyDialog.getByRole('link', {name:'Cancel'})).toHaveAttribute('href','/wordsets/test-wordset/');
      expect(await earlyDialog.evaluate(el=>el.contains(document.elementFromPoint(innerWidth/2,innerHeight/2)))).toBe(true);
      expect(await page.evaluate(()=>window.LLWordsetGames)).toBeUndefined();
      await expect.poll(()=>!!first).toBe(true);
    }
  });
  const modal = page.locator('[data-ll-wordset-game-run-modal]');
  const overlay = modal.locator('[data-ll-wordset-game-overlay]');
  await expect(modal).toBeVisible();
  await expect(modal.locator('[data-ll-wordset-game-stage]')).toHaveAttribute('data-ll-wordset-active-game', 'space-shooter');
  await expect(modal.locator('[data-ll-wordset-game-loading]')).toBeVisible();
  const indicator = modal.locator('[data-ll-wordset-game-loading] .ll-game-loading-indicator');
  const message = modal.locator('[data-ll-wordset-game-loading-text]');
  await expect(indicator).toBeVisible();
  await expect(message).toHaveText('Preparing game...');
  await expect(message).toHaveCSS('clip-path', 'inset(50%)');
  await page.emulateMedia({ reducedMotion: 'reduce' });
  expect(await indicator.evaluate(node => getComputedStyle(node, '::before').animationName)).toBe('none');
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  expect(await indicator.evaluate(node => getComputedStyle(node, '::before').animationName)).not.toBe('none');
  await expect(overlay).toHaveAttribute('aria-busy', 'true');
  await expect(earlyDialog).toBeHidden();
  await expect(overlay.locator('[data-ll-wordset-game-return]')).toBeFocused();
  const expectedScope = {launch_mode:'space-shooter', level:'3', token:'visible-terms', nonce:'signed-nonce', wordset_id:'77'};
  expect(first.request().method()).toBe('POST');
  expect(Object.fromEntries(new URLSearchParams(first.request().postData()))).toMatchObject({
    ...expectedScope, action:'ll_tools_wordset_levels', operation:'level_game'
  });
  expect(await page.evaluate(()=>window.__gameAjaxCalls)).toEqual([]);
  await first.fulfill({status:503,json:{success:false}});
  await expect(overlay).toHaveAttribute('data-ll-wordset-game-overlay-mode','launch-error');
  await expect(overlay.getByRole('button', {name:'Try again'})).toBeFocused();
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run)).toBeNull();
  await overlay.getByRole('button', { name: 'Try again' }).click();
  await expect.poll(() => page.evaluate(() => window.LLWordsetGames.__ctx.run?.slug)).toEqual('space-shooter');
  await waitForActivePrompt(page, 'space-shooter');
  const result = await page.evaluate(() => {
    const ctx = window.LLWordsetGames.__ctx;
    return {
      requests: window.__levelGameRequests, allCalls: window.__gameAjaxCalls, categories: ctx.visibleCategoryIds,
      words: ctx.run.words.map(w => w.id), expected: window.__gameBootstrapWords.slice(0,5).map(w => w.id)
    };
  });
  expect(result.words).toEqual(result.expected);
  expect(result.categories).toEqual([11]);
  expect(result.requests).toHaveLength(1);
  expect(result.allCalls.every(call => call.action === 'll_tools_wordset_levels')).toBe(true);
  expect(result.requests[0]).toMatchObject({ ...expectedScope, level:3, wordset_id:77 });
  expect(await page.evaluate(()=>window.__queuedProgressEvents.some(e=>e.entry.payload.level_rotation_turn))).toBe(false);
  await resolveCorrectRounds(page, 'space-shooter', 5);
  const outcomes=await page.evaluate(()=>window.__queuedProgressEvents.filter(e=>e.type==='word_outcome' && e.entry.isCorrect));
  expect(outcomes).toHaveLength(5);
  expect(outcomes.every(e=>e.entry.payload.level_rotation_turn==='signed-game-turn')).toBe(true);
  await expect(page.locator('[data-ll-wordset-game-overlay-title]')).toHaveText('You win');
  await expect(overlay.getByRole('button', {name:'Back to Test Wordset'})).toBeVisible();
  await overlay.getByRole('button', { name:'New game' }).click();
  await waitForActivePrompt(page, 'space-shooter');
  expect(await page.evaluate(() => window.LLWordsetGames.__ctx.run.words.map(w => w.id))).toEqual(result.words);
  expect(await page.evaluate(() => window.__gameAjaxCalls.length)).toBe(1);
  await page.keyboard.press('Escape');
  await expect(page).toHaveURL(origin + '/wordsets/test-wordset/');
});

for (const slug of zipaTestSlugs.filter(game => game !== 'speaking-practice')) {
  test('the native '+slug+' handoff starts only its signed level deck',async({page})=>{
    const origin='https://level-speaking.test';
    await page.route(origin+'/**',route=>route.fulfill({contentType:'text/html',body:'<main></main>'}));
    await page.goto(origin+'/games/#ll_level_game='+slug+'&level=3&nonce=signed&token=visible');
    const words=buildSpeakingStackWords(10);
    await mountGamesPage(page,{isLoggedIn:true,words});
    await expect.poll(()=>page.evaluate(()=>window.LLWordsetGames.__ctx.run?.slug)).toBe(slug);
    const actual=await page.evaluate(()=>{
      const ctx=window.LLWordsetGames.__ctx;
      return {ids:ctx.run.words.map(w=>w.id).sort((a,b)=>a-b),provider:ctx.run.provider,
        requests:window.__levelGameRequests,actions:window.__gameAjaxCalls.map(call=>call.action)};
    });
    expect(actual).toMatchObject({ids:words.slice(0,5).map(w=>w.id).sort((a,b)=>a-b),provider:'hosted_api',
      requests:[{operation:'level_game',launch_mode:slug,level:3}],actions:['ll_tools_wordset_levels']});
  });
}

test('the Bubble Pop home shortcut starts its signed wordset game before catalog counts arrive', async ({page}) => {
  const origin = 'https://young-games.test';
  await page.route(origin + '/games/', route => route.fulfill({contentType: 'text/html', body: '<main></main>'}));
  await page.goto(origin + '/games/#ll_game=bubble-pop');
  await mountGamesPage(page, {isLoggedIn: true, bootstrapRequestHangs: true});
  await expect.poll(() => page.evaluate(() => window.LLWordsetGames.__ctx.run?.slug)).toBe('bubble-pop');
  expect(await page.evaluate(() => window.__gameAjaxCalls.filter(call => call.action === 'll_wordset_games_launch')))
    .toEqual([{action: 'll_wordset_games_launch', game_slug: 'bubble-pop'}]);
  await expect(page).toHaveURL(origin + '/games/');
});

test('the young child home registers Busy Pictures voice matching without the standalone games engine', async ({page}) => {
  const origin = 'https://young-games.test';
  await page.route(origin + '/', route => route.fulfill({contentType: 'text/html', body: '<main></main>'}));
  await page.goto(origin);
  await page.evaluate(() => {
    window.llToolsZipaGames = {assetBase: '/zipa/', text: {}, busyPicturesOnly: true};
  });
  await page.addScriptTag({content: zipaGamesSource});
  expect(await page.evaluate(() => typeof window.LLToolsBusyPicturesSpeech?.match)).toBe('function');
  expect(await page.evaluate(() => window.LLToolsBusyPicturesSpeech.availability())).toEqual({state: 'unavailable'});
});

test('an old Speaking Practice handoff opens the wordset so the learner can use Self Check', async ({page}) => {
  const origin = 'https://level-speaking.test';
  await page.route(origin + '/games/', route => route.fulfill({contentType: 'text/html', body: '<main></main>'}));
  await page.route(origin + '/wordsets/test-wordset/', route => route.fulfill({contentType: 'text/html', body: '<h1>Test Wordset</h1>'}));
  await page.goto(origin + '/games/#ll_level_game=speaking-practice&level=3&nonce=signed&token=visible');
  await mountGamesPage(page, {
    isLoggedIn: true,
    wordsetBack: {href: '/wordsets/test-wordset/', title: 'Test Wordset', label: 'Back to Test Wordset'}
  });
  await expect(page).toHaveURL(origin + '/wordsets/test-wordset/');
  await expect(page.getByRole('heading', {name: 'Test Wordset', exact: true})).toBeVisible();
});

test('rapid launch clicks share one launch continuation and start one run', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true });

  const launchButton = gameLaunchButton(page, 'space-shooter');
  await expect(launchButton).toBeEnabled();
  await page.evaluate(() => {
    window.__gameAjaxCalls = [];
    window.__progressContextSetCalls = 0;
  });

  await launchButton.evaluate((button) => {
    button.click();
    button.click();
  });

  await expect.poll(async () => page.evaluate(() => window.__gameAjaxCalls.slice())).toEqual([
    {
      action: 'll_wordset_games_launch',
      game_slug: 'space-shooter'
    }
  ]);
  await expect.poll(async () => page.evaluate(() => (
    window.LLWordsetGames.__debug.getRunState()
  ))).not.toBeNull();
  expect(await page.evaluate(() => window.__progressContextSetCalls)).toBe(1);
});

test('Play opens the selected game while its deferred payload is still loading', async ({ page }) => {
  await mountGamesPage(page, {
    isLoggedIn: true,
    configOverrides: {
      games: {
        catalog: {
          'space-shooter': {
            slug: 'space-shooter',
            title: 'Space Shooter',
            description: 'Hear the word. Blast the matching picture.',
            minimum_word_count: 5,
            available_word_count: 7,
            launch_word_cap: 6,
            launch_word_count: 6,
            launchable: true,
            reason_code: '',
            category_ids: [11, 22],
            payload_deferred: true,
            words: []
          }
        }
      }
    }
  });

  await expect(gameLaunchButton(page, 'space-shooter')).toBeEnabled();
  await expect(gameStatus(page, 'space-shooter')).toHaveText('7 words ready');
  await expect.poll(async () => page.evaluate(() => window.__gameAjaxCalls.slice())).toEqual([]);

  const releaseLaunch = await holdGameLaunchRequest(page);
  await gameLaunchButton(page, 'space-shooter').click();
  const modal = page.locator('[data-ll-wordset-game-run-modal]');
  await expect(modal).toBeVisible({ timeout: 2000 });
  await expect(modal.locator('[data-ll-wordset-game-stage]')).toHaveAttribute('data-ll-wordset-active-game', 'space-shooter');
  await expect(modal.locator('[data-ll-wordset-game-loading]')).toBeVisible();
  await expect(modal.locator('[data-ll-wordset-game-overlay]')).toHaveAttribute('aria-busy', 'true');
  await expect(modal.getByRole('button', { name: 'Back to games' })).toBeVisible();
  await expect(modal.locator('[data-ll-wordset-game-replay]')).toBeHidden({ timeout: 2000 });
  expect(await page.evaluate(() => window.LLWordsetGames.__debug.getRunState())).toBeNull();

  await releaseLaunch();
  await waitForActivePrompt(page, 'space-shooter');
  await expect(modal.locator('[data-ll-wordset-game-loading]')).toBeHidden();

  const runState = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(runState.totalRounds).toBeGreaterThanOrEqual(5);
  expect(runState.cardWordIds.length).toBeGreaterThan(0);
  await expect.poll(async () => page.evaluate(() => window.__gameAjaxCalls)).toEqual([
    {
      action: 'll_wordset_games_launch',
      game_slug: 'space-shooter'
    }
  ]);
});

test('exiting a game during loading prevents its late payload from reopening it', async ({ page }) => {
  await openCatalogHistoryEntry(page);
  await mountGamesPage(page, { isLoggedIn: true });

  const releaseLaunch = await holdGameLaunchRequest(page);
  await gameLaunchButton(page, 'bubble-pop').click();
  await expect(page.locator('[data-ll-wordset-game-loading]')).toBeVisible({ timeout: 2000 });

  await closeRunPopup(page);
  await releaseLaunch();
  await expect(page.locator('[data-ll-wordset-game-run-modal]')).toBeHidden();
  expect(await page.evaluate(() => window.LLWordsetGames.__debug.getRunState())).toBeNull();

  await gameLaunchButton(page, 'space-shooter').click();
  await releaseLaunch();
  await waitForActivePrompt(page, 'space-shooter');
});

test('space shooter only deducts one life when buffered shots hit wrong cards in one prompt', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch();
  });
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.targetWordId && run.activeCardCount === 4 && !run.awaitingPrompt);
  });

  const preparedCollision = await page.evaluate(() => {
    const ctx = window.LLWordsetGames.__ctx;
    if (!ctx || !ctx.run || !ctx.run.prompt) {
      return null;
    }

    const run = ctx.run;
    const activeCards = run.cards.filter((card) =>
      card
      && card.promptId === run.prompt.promptId
      && !card.exploding
      && !card.resolvedFalling
    );
    const wrongCards = activeCards.filter((card) => !card.isTarget);
    const targetCard = activeCards.find((card) => card.isTarget);
    if (wrongCards.length < 2 || !targetCard) {
      return null;
    }

    const firstWrong = wrongCards[0];
    const secondWrong = wrongCards[1];

    firstWrong.entryRevealMs = 0;
    secondWrong.entryRevealMs = 0;
    targetCard.entryRevealMs = 0;

    firstWrong.x = run.width * 0.28;
    secondWrong.x = run.width * 0.72;
    targetCard.x = run.width * 0.5;

    firstWrong.y = run.height * 0.42;
    secondWrong.y = run.height * 0.42;
    targetCard.y = run.height * 0.24;

    firstWrong.speed = 0;
    secondWrong.speed = 0;
    targetCard.speed = 0;

    run.controls.fire = true;
    run.lastFireAt = Number.NEGATIVE_INFINITY;
    run.bullets = [
      { x: firstWrong.x, y: firstWrong.y, radius: 3, speed: 0 },
      { x: secondWrong.x, y: secondWrong.y, radius: 3, speed: 0 }
    ];

    return {
      lives: run.lives,
      promptId: run.prompt.promptId,
      targetWordId: run.prompt.target ? run.prompt.target.id : 0
    };
  });

  expect(preparedCollision).not.toBeNull();

  await page.waitForFunction(({ promptId, targetWordId, lives }) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run
      && run.promptId === promptId
      && run.targetWordId === targetWordId
      && run.lives === (lives - 1)
      && run.activeCardCount === 3);
  }, preparedCollision);

  const postCollisionState = await page.evaluate(() => {
    const ctx = window.LLWordsetGames.__ctx;
    return {
      run: window.LLWordsetGames.__debug.getRunState(),
      progressEvents: window.__queuedProgressEvents.slice(),
      bulletCount: ctx && ctx.run ? ctx.run.bullets.length : -1,
      fireHeld: !!(ctx && ctx.run && ctx.run.controls && ctx.run.controls.fire)
    };
  });

  expect(postCollisionState.run.lives).toBe(preparedCollision.lives - 1);
  expect(postCollisionState.run.promptId).toBe(preparedCollision.promptId);
  expect(postCollisionState.run.targetWordId).toBe(preparedCollision.targetWordId);
  expect(postCollisionState.run.activeCardCount).toBe(3);
  expect(postCollisionState.progressEvents).toHaveLength(2);
  expect(postCollisionState.progressEvents[0].type).toBe('word_exposure');
  expect(postCollisionState.progressEvents[1].type).toBe('word_outcome');
  expect(postCollisionState.progressEvents[1].entry.isCorrect).toBe(false);
  expect(postCollisionState.bulletCount).toBe(0);
  expect(postCollisionState.fireHeld).toBe(false);
});

test('space shooter uses larger rendered picture cards when the run is configured for three cards', async ({ page }) => {
  const readActiveCardMetrics = async () => page.evaluate(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    if (!run) {
      return null;
    }

    const activeCards = Array.isArray(run.cardSnapshot)
      ? run.cardSnapshot.filter((card) => card.promptId === run.promptId && !card.exploding)
      : [];
    const widths = activeCards.map((card) => Number(card.width) || 0);
    const heights = activeCards.map((card) => Number(card.height) || 0);

    return {
      activeCardCount: run.activeCardCount,
      maxWidth: widths.length ? Math.max(...widths) : 0,
      maxHeight: heights.length ? Math.max(...heights) : 0,
      metricCardHeight: Number(run.metricCardHeight) || 0
    };
  });

  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildLargeSpaceShooterWords(8)
  });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('space-shooter');
  });
  await waitForActivePrompt(page, 'space-shooter');

  const defaultMetrics = await readActiveCardMetrics();
  expect(defaultMetrics).not.toBeNull();
  expect(defaultMetrics.activeCardCount).toBe(4);

  await mountGamesPage(page, {
    isLoggedIn: true,
    words: buildLargeSpaceShooterWords(8),
    spaceShooterOverrides: {
      cardCount: 3
    }
  });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch('space-shooter');
  });
  await waitForActivePrompt(page, 'space-shooter');

  const largeMetrics = await readActiveCardMetrics();
  expect(largeMetrics).not.toBeNull();
  expect(largeMetrics.activeCardCount).toBe(3);
  expect(largeMetrics.maxWidth).toBeGreaterThan(defaultMetrics.maxWidth + 20);
  expect(largeMetrics.metricCardHeight).toBeGreaterThan(defaultMetrics.metricCardHeight + 20);
});

test('Space Shooter projects every photo outward and respects reduced motion', async ({page}) => {
  await page.setViewportSize({width: 390, height: 844});
  await page.emulateMedia({reducedMotion: 'no-preference'});
  await mountGamesPage(page, {isLoggedIn: true});
  await page.evaluate(() => {
    const render = window.LLToolsSpaceFlight.render;
    // Observe the real canvas positions without changing the listening clock.
    window.flightSamples = [];
    window.LLToolsSpaceFlight.render = (ctx, run, now, load, draw) => {
      const photos = [];
      const ok = render(ctx, run, now, load, (pen, img, left, top, w, h) => {
        const m = pen.getTransform();
        photos.push({x: m.e / run.dpr, y: m.f / run.dpr, width: w});
        return draw(pen, img, left, top, w, h);
      });
      if (ok && photos.length === 4) window.flightSamples.push(photos);
      return ok;
    };
  });
  await gameLaunchButton(page, 'space-shooter').click();
  await page.waitForFunction(() => window.LLWordsetGames.__ctx.run?.prompt?.flight?.age > 1.1);
  const [far, near] = await page.evaluate(() => [flightSamples[0], flightSamples.at(-1)]);
  expect(near[3].x - near[0].x).toBeGreaterThan(5 * (far[3].x - far[0].x));
  near.forEach((card, i) => {
    expect(card.width).toBeGreaterThan(far[i].width * 5);
    expect(card.y).toBeLessThan(far[i].y);
  });
  await page.emulateMedia({reducedMotion: 'reduce'});
  await page.evaluate(() => { window.flightSamples = []; });
  await page.waitForFunction(() => window.flightSamples.length > 15);
  const [still, later] = await page.evaluate(() => [flightSamples[4], flightSamples.at(-1)]);
  expect(still).toEqual(later);
});

test('Space Shooter still fires when a browser cannot allocate the projected scene', async ({page}) => {
  await mountGamesPage(page, {isLoggedIn: true});
  await page.evaluate(() => { window.LLToolsSpaceFlight.render = () => false; });
  await gameLaunchButton(page, 'space-shooter').click();
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__ctx.run;
    return run?.prompt && !run.prompt.waitingForAudio && !run.prompt.flight && run.shipSprite;
  });
  await page.evaluate(() => {
    const r = window.LLWordsetGames.__ctx.run;
    r.shipX = r.cards.find(c => c.isTarget).x;
  });
  await page.keyboard.down('Space');
  await page.waitForFunction(() => window.LLWordsetGames.__ctx.run.coins === 1);
  await page.keyboard.up('Space');
});

test('Space Shooter renders both engines and the cockpit on its firing axis', async ({page}) => {
  await mountGamesPage(page,{isLoggedIn:true});
  await gameLaunchButton(page,'space-shooter').click();
  await waitForActivePrompt(page,'space-shooter');
  await expect.poll(()=>page.evaluate(()=>{
    const {run,canvas,canvasContext} = window.LLWordsetGames.__ctx;
    const scale = canvas.width / run.width;
    const width = run.metrics.shipWidth;
    const x = run.shipX, y = run.metrics.shipY;
    function hasColor(left,top,right,bottom,match) {
      const pixels = canvasContext.getImageData(Math.floor((x+left*width)*scale),Math.floor((y+top*width)*scale),
        Math.ceil((right-left)*width*scale),Math.ceil((bottom-top)*width*scale)).data;
      for (let i=0;i<pixels.length;i+=4) {
        if (match(pixels[i],pixels[i+1],pixels[i+2])) return true;
      }
      return false;
    }
    const blueGlass=(r,g,b)=>b>145 && g>100 && b-r>38;
    const blueExhaust=(r,g,b)=>g>125 && b>155 && b-r>26;
    const gold=(r,g,b)=>r>155 && g>100 && r-b>65 && g-b>35;
    return {
      cockpit:hasColor(-.045,-.24,.045,-.10,blueGlass),
      leftExhaust:hasColor(-.20,.27,-.11,.36,blueExhaust),
      rightExhaust:hasColor(.11,.27,.20,.36,blueExhaust),
      leftWing:hasColor(-.42,.02,-.30,.14,gold),
      rightWing:hasColor(.30,.02,.42,.14,gold)
    };
  })).toEqual({cockpit:true,leftExhaust:true,rightExhaust:true,leftWing:true,rightWing:true});
});

test('Space Shooter centers a compact laptop playfield and restores the full phone width during the same round', async ({page}) => {
  await page.setViewportSize({width:1366, height:768});
  await mountGamesPage(page, {isLoggedIn:true, words:buildLargeSpaceShooterWords(8)});
  await gameLaunchButton(page, 'space-shooter').click();
  await waitForActivePrompt(page, 'space-shooter');
  const promptId = await page.evaluate(() => {
    const games = window.LLWordsetGames;
    games.__debug.togglePause();
    return games.__ctx.run.prompt.promptId;
  });

  const readBoard = () => page.evaluate(() => {
    const {canvas, run} = window.LLWordsetGames.__ctx;
    const board = canvas.getBoundingClientRect();
    return {
      width:board.width, logicalWidth:run.width, center:board.left + board.width / 2,
      viewport:window.innerWidth, prompt:run.prompt.promptId, ship:run.metrics.shipWidth,
      pictures:run.cards.filter(card => card.promptId === run.prompt.promptId).map(card => card.width)
    };
  });
  for (const viewport of [{width:1366,height:768}, {width:390,height:844}, {width:1920,height:720}]) {
    await page.setViewportSize(viewport);
    const desktop = viewport.width >= 1000;
    await expect(async () => {
      const board = await readBoard();
      expect(board.prompt).toBe(promptId);
      expect(board.logicalWidth).toBeCloseTo(board.width, 0);
      expect(Math.abs(board.center - board.viewport / 2)).toBeLessThan(2);
      if (desktop) {
        const available = Math.min(viewport.width / 2, viewport.height);
        expect(board.width).toBeGreaterThan(available * 0.9);
        expect(board.width).toBeLessThanOrEqual(available + 1);
        expect(board.ship).toBeGreaterThan(57);
        expect(board.ship).toBeLessThan(75);
        expect(board.pictures).toHaveLength(4);
        expect(Math.max(...board.pictures)).toBeGreaterThan(65);
        expect(Math.max(...board.pictures)).toBeLessThan(110);
      } else {
        expect(board.width / board.viewport).toBeGreaterThan(0.9);
        expect(board.ship).toBeCloseTo(54, 0);
      }
    }).toPass({timeout:3000});
  }
});

test('space shooter keeps aiming time and movement consistent across board sizes', async ({ browser }) => {
  const layouts = [
    { width: 390, height: 844, touch: true },
    { width: 320, height: 568, touch: true },
    { width: 844, height: 390, touch: true },
    { width: 1366, height: 900, touch: false }
  ];
  const timings = [];
  for (const { width, height, touch } of layouts) {
    const page = await browser.newPage({ viewport: { width, height }, hasTouch: touch });
    try {
      await mountGamesPage(page, { isLoggedIn: true, promptAudioDurationSeconds: 1.2 });
      await gameLaunchButton(page, 'space-shooter').click();
      await waitForActivePrompt(page, 'space-shooter');

      timings.push(await page.evaluate(() => {
        const { run, canvas } = window.LLWordsetGames.__ctx;
        const target = run.cards.find((card) => card.isTarget);
        const { shipWidth, shipHeight, shipY, shipSpeed, bulletSpeed } = run.metrics;
        const firingY = shipY - shipHeight * 0.8;
        const canvasRect = canvas.getBoundingClientRect();
        const wrapRect = canvas.parentElement.getBoundingClientRect();
        return {
          boardWidth: run.width,
          boardHeight: run.height,
          visibleHeight: Math.min(canvasRect.height, wrapRect.bottom - canvasRect.top),
          visibleWidth: Math.min(canvasRect.width, wrapRect.right - canvasRect.left),
          shipBottom: shipY + shipHeight * 0.72,
          cardWidth: target.width,
          laneWidth: run.metrics.laneWidth,
          aimSeconds: (firingY - target.entryVisibleY + target.height / 2) / target.speed,
          leftToRightSeconds: (run.width - shipWidth) / shipSpeed,
          shotSeconds: firingY / bulletSpeed
        };
      }));

      await page.evaluate(() => {
        const run = window.LLWordsetGames.__ctx.run;
        run.shipX = run.cards.find((card) => card.isTarget).x;
      });
      const fire = page.locator('[data-ll-wordset-game-control="fire"]');
      if (touch) {
        await fire.dispatchEvent('pointerdown', { pointerType: 'touch', button: 0, buttons: 1, isPrimary: true });
      } else {
        await page.keyboard.down('Space');
      }
      await page.waitForFunction(() => window.LLWordsetGames.__debug.getRunState().coins === 1);
      if (touch) {
        await fire.dispatchEvent('pointerup', { pointerType: 'touch', button: 0, isPrimary: true });
      } else {
        await page.keyboard.up('Space');
      }
    } finally {
      await page.close();
    }
  }

  for (const timing of timings) {
    expect(timing.shipBottom).toBeLessThan(timing.visibleHeight);
    expect(timing.boardWidth - timing.visibleWidth).toBeLessThan(1);
    expect(timing.cardWidth).toBeLessThan(timing.laneWidth);
    expect(timing.aimSeconds).toBeGreaterThan(12);
    expect(timing.aimSeconds).toBeLessThan(15.5);
    expect(timing.leftToRightSeconds).toBeCloseTo(timings[0].leftToRightSeconds, 2);
    expect(timing.shotSeconds).toBeCloseTo(timings[0].shotSeconds, 2);
  }
  const aimingTimes = timings.map((timing) => timing.aimSeconds);
  expect(Math.max(...aimingTimes) - Math.min(...aimingTimes)).toBeLessThan(1.1);
});

test('space shooter keeps the current target and shot lined up if the phone rotates', async ({ browser }) => {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, hasTouch: true });
  try {
    await mountGamesPage(page, { isLoggedIn: true, promptAudioDurationSeconds: 1.2 });
    await page.evaluate(() => window.LLWordsetGames.__debug.launch('space-shooter'));
    await waitForActivePrompt(page, 'space-shooter');

    const before = await page.evaluate(() => {
      const games = window.LLWordsetGames;
      games.__debug.togglePause();
      const run = games.__ctx.run;
      const target = run.cards.find((card) => card.isTarget);
      target.entryRevealMs = 0;
      target.y = run.metrics.shotOriginY * 0.4 + target.height / 2;
      run.shipX = target.x;
      run.bullets.push({ x: target.x, y: run.metrics.shotOriginY * 0.8, radius: 3, speed: run.metrics.bulletSpeed });
      return { id: run.prompt.promptId, width: run.width, secondsLeft: run.metrics.shotOriginY * 0.6 / target.speed };
    });

    await page.setViewportSize({ width: 844, height: 390 });
    await page.waitForFunction((width) => window.LLWordsetGames.__ctx.run.width !== width, before.width);
    const after = await page.evaluate(() => {
      const run = window.LLWordsetGames.__ctx.run;
      const target = run.cards.find((card) => card.isTarget);
      const shot = run.bullets[0];
      return {
        id: run.prompt.promptId,
        cardProgress: (target.y - target.height / 2) / run.metrics.shotOriginY,
        secondsLeft: (run.metrics.shotOriginY - target.y + target.height / 2) / target.speed,
        aligned: Math.abs(target.x - shot.x) < 1 && Math.abs(target.x - run.shipX) < 1,
        shotProgress: shot.y / run.metrics.shotOriginY
      };
    });
    expect(after.id).toBe(before.id);
    expect(after.cardProgress).toBeCloseTo(0.4, 4);
    expect(after.secondsLeft).toBeCloseTo(before.secondsLeft, 4);
    expect(after.shotProgress).toBeCloseTo(0.8, 4);
    expect(after.aligned).toBe(true);

    await page.evaluate(() => window.LLWordsetGames.__debug.togglePause());
    await page.waitForFunction(() => window.LLWordsetGames.__debug.getRunState().coins === 1);
  } finally {
    await page.close();
  }
});

test('space shooter recovers when the active target card disappears unexpectedly', async ({ page }) => {
  await mountGamesPage(page, { isLoggedIn: true });

  await page.evaluate(() => {
    window.LLWordsetGames.__debug.launch();
  });
  await page.waitForFunction(() => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run && run.targetWordId && run.activeCardCount === 4 && !run.awaitingPrompt);
  });

  const disruptedPrompt = await page.evaluate(() => {
    const ctx = window.LLWordsetGames.__ctx;
    if (!ctx || !ctx.run || !ctx.run.prompt) {
      return null;
    }

    const promptId = ctx.run.prompt.promptId;
    ctx.run.cards = ctx.run.cards.filter((card) => !(card && card.isTarget && card.promptId === promptId));

    return {
      promptId,
      lives: ctx.run.lives
    };
  });

  expect(disruptedPrompt).not.toBeNull();
  await page.waitForFunction(({ promptId, lives }) => {
    const run = window.LLWordsetGames.__debug.getRunState();
    return !!(run
      && run.promptId !== promptId
      && run.lives === lives
      && run.targetWordId
      && !run.awaitingPrompt);
  }, disruptedPrompt);

  const recoveredRun = await page.evaluate(() => window.LLWordsetGames.__debug.getRunState());
  expect(recoveredRun.promptId).not.toBe(disruptedPrompt.promptId);
  expect(recoveredRun.lives).toBe(disruptedPrompt.lives);
});

test('Games catalog placeholders visibly shimmer unless the learner requests reduced motion', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.setContent(`<section class="ll-wordset-games-page">
    <div class="ll-wordset-games-catalog">
      ${buildGameCardMarkup('space-shooter', 'Space Shooter', 'Shoot the picture.', 'native')}
      ${buildGameCardMarkup('speaking-stack', 'Word Stack', 'Name the picture.', 'zipa')}
    </div>
  </section>`);
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/wordset-pages.css') });
  await page.addStyleTag({ content: wordsetGamesStyles });
  const placeholders = page.locator('[data-ll-wordset-game-status], [data-ll-wordset-game-count]:visible, [data-ll-wordset-game-launch]');
  await expect(placeholders).toHaveCount(4);

  async function paintedPhase(delay) {
    // Freeze two phases rather than guessing when a continuously running sheen was painted.
    const freeze = await page.addStyleTag({ content: `*, *::after {
      animation-play-state: paused !important; animation-delay: -${delay}ms !important;
    }` });
    try {
      const frames = [];
      for (const placeholder of await placeholders.all()) frames.push(await placeholder.screenshot());
      return frames;
    } finally {
      await freeze.evaluate(style => style.remove());
    }
  }

  for (const reducedMotion of ['no-preference', 'reduce']) {
    await page.emulateMedia({ reducedMotion });
    const start = await paintedPhase(0);
    const middle = await paintedPhase(575);
    for (let i = 0; i < start.length; i++) {
      expect(start[i].equals(middle[i]), `placeholder ${i}, ${reducedMotion}`).toBe(reducedMotion === 'reduce');
    }
  }

  await page.setViewportSize({ width: 1440, height: 900 });
  const wordStack = gameCard(page, 'speaking-stack');
  const title = await wordStack.getByRole('heading', { name: 'Word Stack' }).boundingBox();
  const preview = await wordStack.locator('.ll-wordset-game-card__preview').boundingBox();
  expect(title.width).toBeCloseTo(preview.width, 1);
});
