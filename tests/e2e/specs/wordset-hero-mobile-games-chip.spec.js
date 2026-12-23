const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const wordsetScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-pages.js'),
  'utf8'
);
const gamesNavigationSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-games-navigation.js'),
  'utf8'
);
const wordsetCssSource = fs.readFileSync(
  path.resolve(__dirname, '../../../css/wordset-pages.css'),
  'utf8'
);

function buildAnalytics({
  totalWords = 640,
  masteredWords = 128,
  studiedWords = 384,
  newWords = 256,
  hardWords = 48,
  starredWords = 32,
  categoryId = 11,
  label = 'Cat A'
} = {}) {
  return {
    scope: {
      wordset_id: 77,
      category_ids: [categoryId],
      category_count: 1,
      mode: 'all'
    },
    summary: {
      total_words: totalWords,
      mastered_words: masteredWords,
      studied_words: studiedWords,
      new_words: newWords,
      hard_words: hardWords,
      starred_words: starredWords
    },
    daily_activity: {
      days: [],
      max_events: 0,
      window_days: 14
    },
    categories: [
      {
        id: categoryId,
        label,
        word_count: totalWords,
        mastered_words: masteredWords,
        studied_words: studiedWords,
        new_words: newWords,
        exposure_total: 0,
        exposure_by_mode: {
          learning: 0,
          practice: 0,
          listening: 0,
          gender: 0,
          'self-check': 0
        },
        last_mode: 'practice',
        last_seen_at: ''
      }
    ],
    words: [],
    generated_at: '2026-03-26T00:00:00Z'
  };
}

function buildMarkup({
  summaryCounts = {
    mastered: 0,
    studied: 0,
    new: 20,
    starred: 0,
    hard: 0
  },
  summaryCountsDeferred = true,
  compactMenu = false,
  legacyMenu = false,
  direction = 'ltr',
  gamesHref = '#games',
  gamesPreviewCatalog = '<article><h2>Space Shooter</h2></article>'
} = {}) {
  const titleTag = compactMenu ? 'h1' : 'div';
  const statLabels = { mastered: 'Learned', studied: 'In progress', new: 'New', starred: 'Starred', hard: 'Hard' };
  const bannerImage = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="150" height="100"/>');
  const progressChip = `
          <a
            class="ll-wordset-progress-mini${summaryCountsDeferred ? ' is-loading' : ''}"
            data-ll-wordset-progress-mini-root
            href="#"
            aria-label="Open progress"
            ${summaryCountsDeferred ? 'aria-busy="true"' : ''}
          >
            ${Object.keys(summaryCounts).map(status => `<span class="ll-wordset-progress-pill ll-wordset-progress-pill--${status}" title="${statLabels[status]}">
              <span class="ll-wordset-progress-pill__icon" aria-hidden="true"></span>
              <span class="ll-wordset-progress-pill__value" data-ll-progress-mini-${status}>${summaryCounts[status]}</span>
            </span>`).join('')}
          </a>`;
  return `
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>${wordsetCssSource}</style>
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="main" data-ll-wordset-id="77" dir="${direction}">
      <header class="ll-wordset-hero${compactMenu ? ' ll-wordset-hero--with-menu' : ''}">
        ${compactMenu ? `<div class="ll-wordset-menu-row">
          <a class="ll-wordset-link-chip ll-wordset-link-chip--games ll-wordset-menu__games" href="${gamesHref}" aria-label="Open games">
            <span class="ll-wordset-link-chip__icon" aria-hidden="true">
              <svg class="ll-wordset-games-link-icon" viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><rect x="3" y="6" width="14" height="8" rx="3" /></svg>
            </span>
          </a>
          <details class="ll-wordset-menu"><summary aria-label="Test Wordset · Menu">` : ''}
        <${titleTag} class="ll-wordset-hero__title-wrap${compactMenu ? ' ll-wordset-title' : ''}">
          ${compactMenu ? `<img class="ll-wordset-hero__image" src="${bannerImage}" alt="" height="52" draggable="false">` : `
          <div class="ll-wordset-hero__icon" aria-hidden="true">
            <span class="ll-wordset-hero__dot"></span>
            <span class="ll-wordset-hero__dot"></span>
            <span class="ll-wordset-hero__dot"></span>
            <span class="ll-wordset-hero__dot"></span>
          </div>`}
          ${compactMenu ? '<span class="ll-wordset-menu__title">Test Wordset</span><span class="ll-wordset-menu__toggle" aria-hidden="true"><svg viewBox="0 0 20 20" width="20" height="20" fill="none"><path d="M3 5h14M3 10h14M3 15h14" stroke="currentColor"/></svg></span>' : '<h1 class="ll-wordset-title">Test Wordset</h1>'}
        </${titleTag}>
        ${compactMenu ? '</summary><div class="ll-wordset-menu__content"><div class="ll-wordset-menu__body">' : ''}
        <div class="ll-wordset-hero__tools">
          <div class="ll-wordset-hero__action-links">
            <a
              class="ll-wordset-link-chip ll-wordset-link-chip--hidden"
              data-ll-wordset-hidden-link
              href="#hidden"
              aria-label="Hidden categories: 0"
              hidden
            >
              <span class="ll-wordset-link-chip__icon" aria-hidden="true"></span>
              <span class="ll-wordset-link-chip__count" data-ll-wordset-hidden-count>0</span>
            </a>
            ${compactMenu ? '' : `<a
              class="ll-wordset-link-chip ll-wordset-link-chip--games"
              href="#games"
              aria-label="Open games"
            >
              <span class="ll-wordset-link-chip__icon" aria-hidden="true"></span>
              <span class="ll-wordset-link-chip__label">Games</span>
            </a>`}
            <a
              class="ll-wordset-link-chip ll-wordset-link-chip--classes"
              href="#classes"
              aria-label="Open classes"
            >
              <span class="ll-wordset-link-chip__icon" aria-hidden="true"></span>
              <span class="ll-wordset-link-chip__label">Classes</span>
            </a>
            <a class="ll-wordset-settings-link ll-tools-settings-button" href="#settings" aria-label="Word set tools">
              <span class="mode-icon" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <path d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                  <path d="M19.4 12.98c.04-.32.06-.65.06-.98 0-.33-.02-.66-.06-.98l1.73-1.35a.5.5 0 0 0 .12-.64l-1.64-2.84a.5.5 0 0 0-.6-.22l-2.04.82a7.1 7.1 0 0 0-1.7-.98l-.26-2.17A.5.5 0 0 0 14.5 3h-5a.5.5 0 0 0-.5.43l-.26 2.17c-.6.24-1.17.55-1.7.93l-2.04-.82a.5.5 0 0 0-.6.22L2.76 8.58a.5.5 0 0 0 .12.64L4.6 10.57c-.04.32-.06.65-.06.98 0 .33.02.66.06.98l-1.73 1.35a.5.5 0 0 0-.12.64l1.64 2.84a.5.5 0 0 0 .6.22l2.04-.82c.53.38 1.1.69 1.7.93l.26 2.17a.5.5 0 0 0 .5.43h5a.5.5 0 0 0 .5-.43l.26-2.17c.6-.24 1.17-.55 1.7-.93l2.04.82a.5.5 0 0 0 .6-.22l1.64-2.84a.5.5 0 0 0-.12-.64l-1.73-1.35Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
              </span>
            </a>
            ${compactMenu && !legacyMenu ? '<a class="ll-wordset-link-chip" href="#recorder">Recorder</a>' : ''}
          </div>
          ${compactMenu ? '' : progressChip}
        </div>
        ${compactMenu ? `
          ${legacyMenu ? '<nav class="ll-wordset-utility-bar ll-wordset-utility-bar--shared" aria-label="User menu"><a class="ll-wordset-utility-bar__link" href="#recorder">Recorder</a></nav>' : ''}
          <section class="ll-wordset-profile ll-wordset-profile--under-title"><p>Wordset description</p></section>
        </div></div></details></div>${progressChip}` : ''}
      </header>

      ${compactMenu ? `<template data-ll-wordset-games-transition-template>
        <div data-ll-wordset-games-transition>
          <header><a data-ll-wordset-games-home href="/wordset/">Test Wordset</a><h1 tabindex="-1" data-ll-wordset-games-page-title>Games</h1></header>
          <div class="ll-wordset-games-catalog" data-ll-wordset-games-catalog>${gamesPreviewCatalog}</div>
        </div>
      </template>` : ''}
      ${compactMenu ? '<input type="search" aria-label="Search words" data-ll-wordset-page-search>' : ''}
      <div class="ll-wordset-grid">
        <article class="ll-wordset-card" data-cat-id="11">
          <label>
            <input type="checkbox" data-ll-wordset-select value="11" />
            Cat A
          </label>
          <div class="ll-wordset-card__progress" aria-hidden="true">
            <span class="ll-wordset-card__progress-track is-loading">
              <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--mastered" style="width: 0%;"></span>
              <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--studied" style="width: 0%;"></span>
              <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--new" style="width: 100%;"></span>
            </span>
          </div>
        </article>
      </div>

      <div data-ll-wordset-next-shell>
        <button type="button" data-ll-wordset-next>
          <span data-ll-wordset-next-icon></span>
          <span data-ll-wordset-next-preview></span>
          <span data-ll-wordset-next-text></span>
        </button>
        <span>
          <span data-ll-wordset-next-count hidden></span>
          <button type="button" data-ll-wordset-next-remove hidden>Remove</button>
        </span>
      </div>

      <div data-ll-wordset-selection-bar hidden>
        <span data-ll-wordset-selection-text>Select categories to study together</span>
        <label class="ll-wordset-selection-bar__starred-toggle">
          <input type="checkbox" data-ll-wordset-selection-starred-only />
          <span data-ll-wordset-selection-starred-icon>☆</span>
          <span data-ll-wordset-selection-starred-label>Starred only</span>
        </label>
        <label class="ll-wordset-selection-bar__hard-toggle" hidden>
          <input type="checkbox" data-ll-wordset-selection-hard-only />
          <span data-ll-wordset-selection-hard-icon></span>
          <span data-ll-wordset-selection-hard-label>Hard words only</span>
        </label>
        <button type="button" data-ll-wordset-selection-mode data-mode="practice">Selection Practice</button>
        <button type="button" data-ll-wordset-selection-clear>Clear</button>
      </div>
    </div>

    <div id="ll-study-results-actions" style="display:none;">
      <button id="ll-study-results-same-chunk" type="button" style="display:none;">Repeat</button>
      <button id="ll-study-results-different-chunk" type="button" style="display:none;">New words</button>
      <button id="ll-study-results-next-chunk" type="button" style="display:none;">Recommended</button>
    </div>
    <div id="ll-gender-results-actions" style="display:none;"></div>
    <button id="restart-quiz" type="button" style="display:none;">Restart</button>
    <div id="quiz-mode-buttons" style="display:none;"></div>
    <div id="ll-tools-flashcard-popup" style="display:none;"></div>
    <div id="ll-tools-flashcard-quiz-popup" style="display:none;"></div>
  `;
}

function buildConfig(overrides = {}) {
  const config = {
    view: 'main',
    ajaxUrl: '/fake-admin-ajax.php',
    nonce: 'nonce-1',
    isLoggedIn: true,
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
    progressIncludeHidden: false,
    categories: [
      {
        id: 11,
        slug: 'cat-a',
        name: 'Cat A',
        translation: 'Cat A',
        count: 640,
        url: '#',
        mode: 'image',
        prompt_type: 'audio',
        option_type: 'image',
        learning_supported: true,
        gender_supported: false,
        aspect_bucket: 'ratio:1_1',
        hidden: false,
        preview: []
      }
    ],
    visibleCategoryIds: [11],
    hiddenCategoryIds: [],
    state: {
      wordset_id: 77,
      category_ids: [],
      starred_word_ids: [],
      star_mode: 'normal',
      fast_transitions: false
    },
    goals: {
      enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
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
    summaryCounts: {
      mastered: 0,
      studied: 0,
      new: 20,
      starred: 0,
      hard: 0
    },
    summaryCountsDeferred: true,
    hardWordDifficultyThreshold: 4,
    i18n: {
      selectionLabel: 'Select categories to study together',
      selectionWordsOnly: '%d words',
      selectAll: 'Select all',
      deselectAll: 'Deselect all',
      noCategoriesSelected: 'Select at least one category.',
      noWordsInSelection: 'No quiz words are available for this selection.',
      continueLabel: 'Continue',
      repeatLabel: 'Repeat',
      categoriesLabel: 'Categories'
    }
  };

  if (overrides && typeof overrides === 'object') {
    Object.assign(config, overrides);
  }

  config.summaryCounts = Object.assign({
    mastered: 0,
    studied: 0,
    new: 20,
    starred: 0,
    hard: 0
  }, (overrides && overrides.summaryCounts) || {});

  config.i18n = Object.assign({}, config.i18n, (overrides && overrides.i18n) || {});

  return config;
}

async function mountWordsetHeroHarness(page, options = {}) {
  const config = buildConfig(options.config || {});
  const markup = buildMarkup({
    summaryCounts: config.summaryCounts,
    summaryCountsDeferred: config.summaryCountsDeferred,
    compactMenu: options.compactMenu,
    legacyMenu: options.legacyMenu,
    direction: options.direction
  });

  await page.goto('about:blank');
  await page.setViewportSize({ width: options.width || 390, height: 844 });
  await page.setContent(markup);
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate((bootstrapConfig) => {
    window.llWordsetPageData = bootstrapConfig;
    window.__llAnalyticsRequests = [];

    const $ = window.jQuery;
    $.post = function (_url, request) {
      const deferred = $.Deferred();
      const action = request && request.action ? String(request.action) : '';

      if (action === 'll_user_study_analytics') {
        window.__llAnalyticsRequests.push({
          action,
          request: Object.assign({}, request),
          deferred
        });
        return deferred.promise();
      }

      if (action === 'll_user_study_recommendation') {
        deferred.resolve({
          success: true,
          data: {
            next_activity: null,
            recommendation_queue: []
          }
        });
        return deferred.promise();
      }

      deferred.resolve({ success: true, data: {} });
      return deferred.promise();
    };

    window.__resolveAnalyticsRequest = function (index, analytics) {
      const entry = Array.isArray(window.__llAnalyticsRequests)
        ? window.__llAnalyticsRequests[index]
        : null;
      if (!entry || !entry.deferred) {
        return false;
      }
      entry.deferred.resolve({
        success: true,
        data: {
          analytics
        }
      });
      return true;
    };
  }, config);

  await page.addScriptTag({ content: wordsetScriptSource });
}

for (const [width, cancel] of [[390, false], [1024, false], [390, true]]) {
  const title = cancel ? 'Back restores the wordset while the Games request is still pending'
    : `Games replaces the wordset while native navigation is pending at ${width}px`;
  test(title, async ({ page, context, isMobile }) => {
    const origin = 'https://wordset-navigation.test';
    const startUrl = origin + '/wordset/';
    const gamesUrl = origin + '/wordset/games/?ll_wordset_back=' + encodeURIComponent(startUrl);
    const markup = buildMarkup({ compactMenu: true, gamesHref: gamesUrl });
    const config = buildConfig({ links: {}, isLoggedIn: false, summaryCountsDeferred: false });
    const script = `window.llWordsetPageData = ${JSON.stringify(config)};\n${wordsetScriptSource}`;
    let releaseGames;
    const checkNewTab = width === 1024 && !isMobile;
    let holdMainNavigation = !checkNewTab;
    const heldResponse = new Promise(resolve => { releaseGames = resolve; });
    await page.route(origin + '/jquery.js', route => route.fulfill({ contentType: 'text/javascript', body: jquerySource }));
    await page.route(origin + '/games-navigation.js', route => route.fulfill({ contentType: 'text/javascript', body: gamesNavigationSource }));
    await page.route(origin + '/wordset.js', route => route.fulfill({ contentType: 'text/javascript', body: script }));
    await page.route(startUrl, route => route.fulfill({
      contentType: 'text/html',
      body: '<script src="/games-navigation.js"></script>' + markup + '<script src="/jquery.js"></script><script src="/wordset.js"></script>'
    }));
    await context.route(gamesUrl, async route => {
      if (holdMainNavigation) await heldResponse;
      await route.fulfill({ contentType: 'text/html', body: '<h1>Games</h1><p data-catalog-ready>Space Shooter</p>' });
    });
    // Report from the source page's next frame. Browser evaluation commands can
    // wait behind the pending navigation even while the source still paints.
    await page.addInitScript(() => {
      window.addEventListener('click', event => {
        const link = event.target.closest('.ll-wordset-link-chip--games');
        if (!link) return;
        requestAnimationFrame(() => {
          const shell = document.querySelector('[data-ll-wordset-games-transition]');
          const visible = element => !!element && element.getClientRects().length > 0 && getComputedStyle(element).visibility !== 'hidden';
          const back = shell?.querySelector('[data-ll-wordset-games-home]');
          const bounds = back?.getBoundingClientRect();
          const feedback = {
            busyLink: link.getAttribute('aria-busy'),
            headingVisible: visible(shell?.querySelector('h1')),
            catalogVisible: visible(shell?.querySelector('article')),
            searchVisible: visible(document.querySelector('[data-ll-wordset-page-search]')),
            lessonVisible: visible(document.querySelector('[data-cat-id]')),
            backLabel: back?.textContent.trim(),
            backPoint: bounds ? { x: bounds.x + bounds.width / 2, y: bounds.y + bounds.height / 2 } : null,
            headingFocused: document.activeElement === shell?.querySelector('h1')
          };
          console.debug('Games navigation ' + JSON.stringify(feedback));
        });
      });
    });
    await page.setViewportSize({ width, height: 844 });
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.goto(startUrl);
    const initialHistoryLength = await page.evaluate(() => history.length);
    const link = page.getByRole('link', { name: 'Open games' });
    await expect(link).toHaveAttribute('href', gamesUrl);
    if (checkNewTab) {
      const [newTab] = await Promise.all([
        context.waitForEvent('page'),
        link.click({ modifiers: ['ControlOrMeta'] })
      ]);
      await expect(newTab.locator('[data-catalog-ready]')).toBeVisible();
      expect(newTab.url()).toBe(gamesUrl);
      await newTab.close();
      await expect(link).toBeVisible();
      await expect(page.locator('[data-ll-wordset-games-transition]')).toHaveCount(0);
      holdMainNavigation = true;
    }
    const feedbackPrefix = 'Games navigation ';
    const navigation = Promise.all([
      page.waitForRequest(gamesUrl, { timeout: 5000 }),
      page.waitForEvent('console', { predicate: message => message.text().startsWith(feedbackPrefix), timeout: 5000 })
    ]);
    try {
      if (width === 390) {
        await link.click({ noWaitAfter: true });
      } else {
        await link.focus();
        await page.keyboard.press('Enter');
      }
      const [, feedback] = await navigation;
      const { backPoint, ...indicator } = JSON.parse(feedback.text().slice(feedbackPrefix.length));
      expect(indicator).toEqual({
        busyLink: null, headingVisible: true, catalogVisible: true,
        searchVisible: false, lessonVisible: false, backLabel: 'Test Wordset', headingFocused: true
      });
      expect(page.url()).toBe(startUrl);
      if (cancel) {
        // Use screen coordinates while the browser is still waiting to commit the document.
        // Locator actions wait for navigation; an actual tap can reach the original page.
        const backRequest = page.waitForRequest(startUrl, { timeout: 5000 });
        if (isMobile) await page.touchscreen.tap(backPoint.x, backPoint.y);
        else await page.mouse.click(backPoint.x, backPoint.y);
        await backRequest;
      }
    } finally {
      releaseGames();
    }
    if (cancel) {
      await expect(page).toHaveURL(startUrl);
      expect(await page.evaluate(() => history.length)).toBe(initialHistoryLength);
    } else {
      await expect(page.locator('[data-catalog-ready]')).toBeVisible();
      expect(page.url()).toBe(gamesUrl);
      await page.goBack();
    }
    await expect(link).toBeVisible();
    await expect(link).not.toHaveAttribute('aria-busy', 'true');
    await expect(page.getByRole('searchbox', { name: 'Search words' })).toBeVisible();
    await expect(page.locator('[data-ll-wordset-games-transition]')).toHaveCount(0);
  });
}

test('the loaded Games catalogue keeps the game that was in view while loading', async ({ page }) => {
  const startUrl = 'https://wordset-navigation.test/wordset/';
  const gamesUrl = new URL('games/', startUrl).href;
  const catalog = [
    ['busy-pictures', 'Busy Pictures'],
    ['bubble-pop', 'Bubble Pop'],
    ['space-shooter', 'Space Shooter'],
    ['word-stack', 'Word Stack'],
    ['line-up', 'Line Up']
  ];
  const gameCards = entries => entries.map(([slug, title]) => `
    <article data-ll-wordset-game-card data-game-slug="${slug}">
      <h2>${title}</h2>
    </article>`).join('');
  const catalogStyle = `<style>
    .ll-wordset-games-catalog { display: block }
    [data-ll-wordset-game-card] { min-height: 300px }
  </style>`;
  const script = '<script src="/games-navigation.js"></script>';
  const markup = buildMarkup({
    compactMenu: true, gamesHref: gamesUrl, gamesPreviewCatalog: gameCards(catalog)
  });
  const readyMarkup = `
    <!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
    ${script}<style>${wordsetCssSource}</style>${catalogStyle}
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="games" data-ll-wordset-id="77">
      <header><h1>Games</h1></header>
      <div class="ll-wordset-games-catalog" data-ll-wordset-games-catalog>
        ${gameCards([['listen-for-gender', 'Listen for gender'], ...catalog])}
      </div>
    </div>
    <script>window.LLToolsGamesNavigation.restoreScroll(document.querySelector('[data-ll-wordset-page]'));</script>`;
  let releaseGames;
  const heldResponse = new Promise(resolve => { releaseGames = resolve; });
  await page.route('**/games-navigation.js', route => route.fulfill({
    contentType: 'application/javascript', body: gamesNavigationSource
  }));
  await page.route(startUrl, route => route.fulfill({
    contentType: 'text/html', body: script + markup + catalogStyle
  }));
  await page.route(gamesUrl, async route => {
    await heldResponse;
    await route.fulfill({ contentType: 'text/html', body: readyMarkup });
  });
  await page.addInitScript(() => {
    window.addEventListener('click', event => {
      if (!event.target.closest('.ll-wordset-link-chip--games')) return;
      requestAnimationFrame(() => {
        const card = document.querySelector('[data-ll-wordset-games-transition] [data-game-slug="space-shooter"]');
        if (!card) return;
        window.scrollTo({ top: window.scrollY + card.getBoundingClientRect().top + 24, behavior: 'instant' });
        console.debug('Preview position ' + JSON.stringify({ top: card.getBoundingClientRect().top, y: window.scrollY }));
      });
    });
  });

  await page.setViewportSize({ width: 390, height: 720 });
  await page.goto(startUrl);
  const feedback = page.waitForEvent('console', { predicate: message => message.text().startsWith('Preview position ') });
  let preview;
  try {
    await page.getByRole('link', { name: 'Open games' }).click({ noWaitAfter: true });
    preview = JSON.parse((await feedback).text().slice('Preview position '.length));
    expect(preview.y).toBeGreaterThan(500);
    expect(preview.top).toBeCloseTo(-24, 0);
  } finally {
    releaseGames();
  }

  await expect(page).toHaveURL(gamesUrl);
  const card = page.locator('[data-game-slug="space-shooter"]');
  await expect.poll(() => card.evaluate(element => element.getBoundingClientRect().top)).toBeCloseTo(preview.top, 0);
  expect(await page.evaluate(() => window.scrollY)).toBeGreaterThan(preview.y + 200);

  // Opening Games directly afterward should not replay the previous click's scroll.
  await page.goto(startUrl);
  await page.goto(gamesUrl);
  await expect(card).toHaveText('Space Shooter');
  expect(await page.evaluate(() => window.scrollY)).toBe(0);
});

async function measureHeroTools(page) {
  return page.evaluate(() => {
    const readRect = (selector) => {
      const el = document.querySelector(selector);
      if (!el) {
        return null;
      }
      const rect = el.getBoundingClientRect();
      return {
        top: rect.top,
        left: rect.left,
        right: rect.right,
        bottom: rect.bottom,
        width: rect.width,
        height: rect.height
      };
    };

    const readAnchorHref = (selector) => {
      const el = document.querySelector(selector);
      if (!el) {
        return null;
      }
      const rect = el.getBoundingClientRect();
      const target = document.elementFromPoint(rect.left + (rect.width / 2), rect.top + (rect.height / 2));
      const anchor = target ? target.closest('a') : null;
      return anchor ? anchor.getAttribute('href') : null;
    };

    return {
      toolsDisplay: window.getComputedStyle(document.querySelector('.ll-wordset-hero__tools')).display,
      actionLinks: readRect('.ll-wordset-hero__action-links'),
      games: readRect('.ll-wordset-link-chip--games'),
      classes: readRect('.ll-wordset-link-chip--classes'),
      settings: readRect('.ll-wordset-settings-link'),
      progress: readRect('[data-ll-wordset-progress-mini-root]'),
      gamesHref: readAnchorHref('.ll-wordset-link-chip--games'),
      classesHref: readAnchorHref('.ll-wordset-link-chip--classes'),
      settingsHref: readAnchorHref('.ll-wordset-settings-link')
    };
  });
}

function expectMobileActionTargets(metrics) {
  expect(metrics.actionLinks).not.toBeNull();
  expect(metrics.games).not.toBeNull();
  expect(metrics.classes).not.toBeNull();
  expect(metrics.settings).not.toBeNull();
  expect(metrics.games.height).toBeGreaterThanOrEqual(44);
  expect(metrics.classes.height).toBeGreaterThanOrEqual(44);
  expect(metrics.settings.width).toBeGreaterThanOrEqual(44);
  expect(metrics.settings.height).toBeGreaterThanOrEqual(44);
  expect(metrics.games.width).toBeLessThan(metrics.actionLinks.width * 0.75);
  expect(Math.abs(metrics.classes.top - metrics.games.top)).toBeLessThanOrEqual(2);
  expect(Math.abs(metrics.settings.top - metrics.games.top)).toBeLessThanOrEqual(2);
  expect(metrics.classes.left).toBeGreaterThan(metrics.games.left);
  expect(metrics.settings.left).toBeGreaterThan(metrics.classes.left);
  expect(metrics.gamesHref).toBe('#games');
  expect(metrics.classesHref).toBe('#classes');
  expect(metrics.settingsHref).toBe('#settings');
}

test('Process audio lines up with the wordset title and first activity on wide and narrow screens', async ({ page }) => {
  await page.setContent(`
    <style>${wordsetCssSource}</style>
    <div class="ll-wordset-page" data-ll-wordset-view="main">
      <header class="ll-wordset-hero"><h1 class="ll-wordset-title">Test Wordset</h1></header>
      <div class="ll-wordset-audio-processor-link">
        <a class="ll-wordset-link-chip ll-wordset-link-chip--audio-processor" href="#process">
          Process audio <span class="ll-wordset-link-chip__count">45</span>
        </a>
      </div>
      <section class="ll-wordset-top-actions">
        <div class="ll-wordset-mode-buttons"><button class="ll-study-btn">Learn</button></div>
      </section>
    </div>
  `);

  for (const width of [1440, 1920, 390]) {
    await page.setViewportSize({ width, height: 840 });
    const title = await page.getByRole('heading').boundingBox();
    const link = await page.getByRole('link', { name: 'Process audio 45' }).boundingBox();
    const learn = await page.getByRole('button', { name: 'Learn' }).boundingBox();
    expect(link.x).toBeCloseTo(title.x, 0);
    expect(link.x).toBeCloseTo(learn.x, 0);
    expect(link.x + link.width).toBeLessThanOrEqual(width);
  }
});

test('mobile hero keeps the games chip anchored while progress metrics hydrate', async ({ page }) => {
  await mountWordsetHeroHarness(page);

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  const initial = await measureHeroTools(page);

  expect(initial.toolsDisplay).toBe('flex');
  expect(initial.progress).not.toBeNull();
  expect(initial.progress.top - Math.max(initial.games.bottom, initial.classes.bottom, initial.settings.bottom)).toBeGreaterThan(8);
  expectMobileActionTargets(initial);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics());

  await expect(page.locator('[data-ll-wordset-progress-mini-root]')).not.toHaveClass(/is-loading/);

  await page.waitForTimeout(180);
  const duringAnimation = await measureHeroTools(page);

  expect(duringAnimation.progress.top - Math.max(duringAnimation.games.bottom, duringAnimation.classes.bottom, duringAnimation.settings.bottom)).toBeGreaterThan(8);
  expect(Math.abs(duringAnimation.games.top - initial.games.top)).toBeLessThanOrEqual(1);
  expect(Math.abs(duringAnimation.games.left - initial.games.left)).toBeLessThanOrEqual(1);
  expect(Math.abs(duringAnimation.classes.top - initial.classes.top)).toBeLessThanOrEqual(1);
  expect(Math.abs(duringAnimation.classes.left - initial.classes.left)).toBeLessThanOrEqual(1);
  expect(Math.abs(duringAnimation.settings.top - initial.settings.top)).toBeLessThanOrEqual(1);
  expect(Math.abs(duringAnimation.settings.left - initial.settings.left)).toBeLessThanOrEqual(1);
  expectMobileActionTargets(duringAnimation);

  await page.waitForTimeout(1400);
  const settled = await measureHeroTools(page);

  expect(settled.progress.top - Math.max(settled.games.bottom, settled.classes.bottom, settled.settings.bottom)).toBeGreaterThan(8);
  expect(Math.abs(settled.games.top - initial.games.top)).toBeLessThanOrEqual(1);
  expect(Math.abs(settled.games.left - initial.games.left)).toBeLessThanOrEqual(1);
  expect(Math.abs(settled.classes.top - initial.classes.top)).toBeLessThanOrEqual(1);
  expect(Math.abs(settled.classes.left - initial.classes.left)).toBeLessThanOrEqual(1);
  expect(Math.abs(settled.settings.top - initial.settings.top)).toBeLessThanOrEqual(1);
  expect(Math.abs(settled.settings.left - initial.settings.left)).toBeLessThanOrEqual(1);
  expectMobileActionTargets(settled);
});

test('a wide wordset photo fits its border beside a short mobile title', async ({ page }) => {
  await mountWordsetHeroHarness(page, { compactMenu: true, width: 390 });
  const image = page.locator('.ll-wordset-hero__image');
  await image.evaluate(async el => {
    const heading = el.closest('.ll-wordset-hero__title-wrap');
    heading.querySelector('.ll-wordset-menu__title').textContent = 'Hani';
    // Reproduce a short heading independently of the browser's font metrics.
    heading.style.width = '224px';
    el.src = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="300" height="169"/>');
    await el.decode();
  });

  const photo = await image.boundingBox();
  const title = await page.locator('.ll-wordset-hero__title-wrap').boundingBox();
  expect(photo.width).toBeLessThanOrEqual(title.width * 0.35 + 1);
  expect(photo.width).toBeGreaterThan(70);
  expect(Math.abs((photo.width - 2) / (photo.height - 2) - 300 / 169)).toBeLessThan(0.04);
  expect(title.height).toBeGreaterThanOrEqual(52);
  expect(Math.abs(photo.y + photo.height / 2 - title.y - title.height / 2)).toBeLessThanOrEqual(1);
});

for (const [width, direction] of [[320, 'ltr'], [320, 'rtl'], [1240, 'ltr']]) {
  test(`compact wordset header exposes its actions by keyboard at ${width}px (${direction})`, async ({ page, browserName }) => {
    await mountWordsetHeroHarness(page, { compactMenu: true, width, direction });
    const menu = page.locator('details.ll-wordset-menu');
    const summary = menu.locator(':scope > summary');
    const games = page.getByRole('link', { name: 'Open games' });
    const progress = page.getByRole('link', { name: 'Open progress' });
    const recorder = menu.getByRole('link', { name: 'Recorder' });
    const profile = menu.getByText('Wordset description');

    await expect(summary).toBeVisible();
    await expect(summary).toHaveAccessibleName('Test Wordset · Menu');
    await expect(summary.locator('.ll-wordset-menu__toggle')).toHaveText('');
    await expect(summary.locator('.ll-wordset-menu__toggle svg')).toBeVisible();
    await expect(menu).not.toHaveAttribute('open');
    await expect(menu.locator('a[href="#games"]')).toHaveCount(0);
    await expect(games).toBeVisible();
    await expect(games).toHaveText('');
    await expect(games.locator('svg')).toBeVisible();
    await expect(progress).toBeVisible();
    await expect(menu.locator('[data-ll-wordset-progress-mini-root]')).toHaveCount(0);
    await expect(recorder).toBeHidden();
    await expect(progress.locator('.ll-wordset-progress-pill--mastered')).toHaveAttribute('title', 'Learned');
    await expect(progress.locator('.ll-wordset-progress-pill--studied')).toHaveAttribute('title', 'In progress');
    await expect(progress.locator('.ll-wordset-progress-pill--new')).toHaveAttribute('title', 'New');
    await expect(progress.locator('.ll-wordset-progress-pill--starred')).toHaveAttribute('title', 'Starred');
    await expect(progress.locator('.ll-wordset-progress-pill--hard')).toHaveAttribute('title', 'Hard');
    const image = summary.locator('img');
    await expect.poll(() => image.evaluate(el => el.naturalWidth / el.naturalHeight)).toBe(1.5);
    const imageSize = await image.boundingBox();
    const summaryBox = await summary.boundingBox();
    const progressBox = await progress.boundingBox();
    const gamesBox = await games.boundingBox();
    const toggleBox = await summary.locator('.ll-wordset-menu__toggle').boundingBox();
    const titleBox = await summary.locator('.ll-wordset-menu__title').boundingBox();
    expect(gamesBox.width).toBeGreaterThanOrEqual(44);
    expect(gamesBox.height).toBeGreaterThanOrEqual(44);
    expect(Math.abs(gamesBox.y + gamesBox.height / 2 - toggleBox.y - toggleBox.height / 2)).toBeLessThanOrEqual(1);
    const gap = direction === 'rtl'
      ? gamesBox.x - toggleBox.x - toggleBox.width
      : toggleBox.x - gamesBox.x - gamesBox.width;
    expect(gap).toBeGreaterThanOrEqual(0);
    expect(gap).toBeLessThanOrEqual(16);
    const titleGap = direction === 'rtl'
      ? titleBox.x - gamesBox.x - gamesBox.width
      : gamesBox.x - titleBox.x - titleBox.width;
    expect(titleGap).toBeGreaterThanOrEqual(0);
    expect(Math.abs((imageSize.width - 2) / (imageSize.height - 2) - 1.5)).toBeLessThan(0.04);
    if (width > 900) {
      expect(progressBox.x).toBeGreaterThanOrEqual(summaryBox.x + summaryBox.width);
      expect(progressBox.y).toBeLessThan(summaryBox.y + summaryBox.height);
    } else {
      expect(progressBox.y).toBeGreaterThanOrEqual(summaryBox.y + summaryBox.height);
    }

    await games.focus();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/#games$/);
    await expect(menu).not.toHaveAttribute('open');
    if (browserName !== 'webkit') {
      await games.focus();
      await page.keyboard.press('Tab');
      await expect(summary).toBeFocused();
    }

    await summary.focus();
    await page.keyboard.press('Space');
    await expect(menu).toHaveAttribute('open');
    await expect(games).toBeVisible();
    await expect(progress).toBeVisible();
    await expect(recorder).toBeVisible();
    await expect(profile).toBeVisible();
    const userSelect = el => {
      const style = window.getComputedStyle(el);
      return style.userSelect || style.webkitUserSelect;
    };
    expect(await profile.evaluate(userSelect)).not.toBe('none');
    expect(await summary.evaluate(userSelect)).toBe('none');
    if (direction === 'ltr') {
      await expect(menu.locator('.ll-wordset-menu__content')).not.toHaveClass(/is-animating/);
      const text = await profile.evaluate(el => {
        const range = document.createRange();
        range.selectNodeContents(el);
        const { left, right, top, height } = range.getBoundingClientRect();
        return { left, right, y: top + height / 2 };
      });
      await page.mouse.move(text.left + 1, text.y);
      await page.mouse.down();
      await page.mouse.move(text.right - 1, text.y, { steps: 6 });
      await page.mouse.up();
      expect(await page.evaluate(() => window.getSelection().toString())).toBe('Wordset description');
      await page.evaluate(() => window.getSelection().removeAllRanges());
      await summary.focus();
    }
    // WebKit's default tab preference can skip links.
    if (browserName === 'webkit') await menu.getByRole('link', { name: 'Open classes' }).focus();
    else await page.keyboard.press('Tab');
    await expect(menu.getByRole('link', { name: 'Open classes' })).toBeFocused();
    expect(await menu.evaluate(el => {
      const { left, right } = el.getBoundingClientRect();
      return left >= 0 && right <= window.innerWidth && el.scrollWidth <= el.clientWidth;
    })).toBe(true);

    await summary.focus();
    await page.keyboard.press('Enter');
    await expect(menu).not.toHaveAttribute('open');
    if (browserName === 'webkit') {
      await progress.focus();
    } else {
      await page.keyboard.press('Tab');
    }
    await expect(progress).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('searchbox', { name: 'Search words' })).toBeFocused();
  });
}

for (const reducedMotion of ['no-preference', 'reduce']) {
  test(`wordset menu opens and closes with ${reducedMotion} motion`, async ({ page }) => {
    await page.emulateMedia({ reducedMotion });
    const animate = reducedMotion === 'no-preference';
    await mountWordsetHeroHarness(page, { compactMenu: true, legacyMenu: animate });
    const menu = page.locator('.ll-wordset-menu');
    const summary = menu.locator('summary');
    const content = menu.locator('.ll-wordset-menu__content');
    const toggle = () => menu.evaluate(el => {
      el.querySelector('summary').click();
      const panel = el.querySelector('.ll-wordset-menu__content');
      return { animating: panel.classList.contains('is-animating'), inert: panel.inert, open: el.open };
    });

    expect(await toggle()).toEqual({ animating: animate, inert: false, open: true });
    await expect(content).not.toHaveClass(/is-animating/);
    await expect(content).toBeVisible();

    await menu.getByRole('link', { name: 'Recorder' }).focus();
    expect(await toggle()).toEqual({ animating: animate, inert: animate, open: animate });
    await expect(menu).not.toHaveAttribute('open');
    if (animate) await expect(summary).toBeFocused();
    await expect(content).toBeHidden();

    if (animate) {
      const reversed = await menu.evaluate(el => {
        const heading = el.querySelector('summary');
        const panel = el.querySelector('.ll-wordset-menu__content');
        heading.click();
        panel.getAnimations()[0].currentTime = 110;
        const before = panel.getBoundingClientRect().height;
        heading.click();
        const after = panel.getBoundingClientRect().height;
        return { before, after, inert: panel.inert };
      });
      expect(reversed.before).toBeGreaterThan(0);
      expect(Math.abs(reversed.after - reversed.before)).toBeLessThan(1);
      expect(reversed.inert).toBe(true);
      await expect(menu).not.toHaveAttribute('open');
    }
  });
}

test('updated progress briefly floats when its header is offscreen', async ({ page }) => {
  await mountWordsetHeroHarness(page, { compactMenu: true });
  const menu = page.locator('details.ll-wordset-menu');
  const progress = page.locator('[data-ll-wordset-progress-mini-root]');
  const sticky = page.locator('.ll-wordset-progress-mini-sticky-host');
  const resolveAnalytics = async (index, analytics) => {
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(index + 1);
    await page.evaluate(({ index, analytics }) => window.__resolveAnalyticsRequest(index, analytics), { index, analytics });
  };

  await resolveAnalytics(0, buildAnalytics());
  await expect(progress).not.toHaveClass(/is-loading/);
  await expect(progress).toBeInViewport();
  await page.evaluate(() => {
    document.body.style.minHeight = '200vh';
    window.scrollTo(0, 600);
  });
  await expect(progress).not.toBeInViewport();
  await page.evaluate(() => {
    const documentEvents = window.jQuery(document);
    documentEvents.trigger('lltools:flashcard-opened', [{ mode: 'practice' }]);
    documentEvents.trigger('lltools:progress-updated');
    documentEvents.trigger('lltools:flashcard-closed');
  });
  await resolveAnalytics(1, buildAnalytics({ masteredWords: 129 }));

  await expect(sticky.locator('[data-ll-wordset-progress-mini-root]')).toBeVisible();
  await expect(sticky).toHaveAttribute('aria-hidden', 'true');
  await expect(menu).not.toHaveAttribute('open');
  await expect(page.locator('.ll-wordset-hero > [data-ll-wordset-progress-mini-root]')).toHaveCount(1);
  await expect(progress.locator('[data-ll-progress-mini-mastered]')).toHaveText('129');
  await page.evaluate(() => window.scrollTo(0, 0));
  await expect(progress).toBeInViewport();
});
