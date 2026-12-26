const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const wordsetScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-pages.js'),
  'utf8'
);
const wordsetCssPath = path.resolve(__dirname, '../../../css/wordset-pages.css');

function buildCardProgressWidths({ masteredWords = 0, studiedWords = 0, newWords = 20, totalWords = 20 } = {}) {
  const total = Math.max(1, Number(totalWords) || 20);
  const mastered = Math.max(0, Number(masteredWords) || 0);
  const studiedTotal = Math.max(mastered, Number(studiedWords) || 0);
  const studied = Math.max(0, studiedTotal - mastered);
  const fresh = Math.max(0, Number(newWords) || 0);
  const toPercent = (value) => `${Math.round(((value * 100) / total) * 100) / 100}%`;

  return {
    mastered: toPercent(mastered),
    studied: toPercent(studied),
    new: toPercent(fresh)
  };
}

function buildAnalytics({
  totalWords = 20,
  masteredWords = 0,
  studiedWords = 0,
  newWords = 20,
  hardWords = 0,
  starredWords = 0,
  olderWords = 0,
  categoryId = 11,
  label = 'Cat A',
  words = [],
  wordIds = [],
  wordsPagination = null,
  wordFilterCounts = null,
  dailyActivity = null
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
      older_words: olderWords,
      starred_words: starredWords
    },
    daily_activity: dailyActivity || {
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
    words,
    word_ids: wordIds,
    word_filter_counts: wordFilterCounts || {},
    words_pagination: wordsPagination || {
      enabled: false,
      total: Array.isArray(words) ? words.length : 0,
      offset: 0,
      limit: 0,
      loaded: Array.isArray(words) ? words.length : 0,
      next_offset: null,
      has_more: false
    },
    generated_at: '2026-03-10T00:00:00Z'
  };
}

function buildProgressWords(startId, count, options = {}) {
  const starredIds = new Set((options.starredIds || []).map((value) => Number(value) || 0));
  return Array.from({ length: count }, (_unused, index) => {
    const id = startId + index;
    return {
      id,
      title: `Progress Word ${id}`,
      translation: `Translation ${id}`,
      label: `Progress Word ${id}`,
      image: '',
      audio_url: '',
      audio_recording_type: '',
      category_id: 11,
      category_label: 'Cat A',
      category_url: '#',
      category_ids: [11],
      category_labels: ['Cat A'],
      category_urls: ['#'],
      part_of_speech_slug: '',
      part_of_speech_label: '',
      part_of_speech_abbreviation: '',
      status: id <= 12 ? 'studied' : 'new',
      difficulty_score: id % 5,
      total_coverage: id <= 12 ? 2 : 0,
      incorrect: id % 3,
      lapse_count: 0,
      last_seen_at: '',
      is_starred: starredIds.has(id),
      prompt_blocked: false,
      normalized_grammatical_gender: '',
      gender_marked: false,
      gender_progress_tracked: false,
      gender_eligible: false,
      gender_level: 0,
      gender_seen_total: 0,
      gender_last_seen_at: '',
      gender_progress: {}
    };
  });
}

function buildWordsetMarkup(options = {}) {
  const cardMarginTop = Number.isFinite(options.cardMarginTop) ? options.cardMarginTop : 1800;
  const summaryCounts = Object.assign({
    mastered: 0,
    studied: 0,
    new: 20,
    starred: 0,
    hard: 0
  }, options.summaryCounts || {});
  const progressWidths = Object.assign({
    mastered: '0%',
    studied: '0%',
    new: '100%'
  }, options.progressWidths || {});
  const summaryCountsDeferred = options.summaryCountsDeferred !== false;
  const trackClass = options.trackLoading === false
    ? 'll-wordset-card__progress-track'
    : 'll-wordset-card__progress-track is-loading';

  return `
    ${options.useProgressStars ? '<meta name="viewport" content="width=device-width, initial-scale=1">' : ''}
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="main" data-ll-wordset-id="77">
      <a
        class="ll-wordset-progress-mini${summaryCountsDeferred ? ' is-loading' : ''}"
        data-ll-wordset-progress-mini-root
        href="#"
        aria-label="Open progress"
        ${summaryCountsDeferred ? 'aria-busy="true"' : ''}
      >
        <span class="ll-wordset-progress-pill ll-wordset-progress-pill--mastered">
          <span class="ll-wordset-progress-pill__icon" aria-hidden="true"></span>
          <span class="ll-wordset-progress-pill__value" data-ll-progress-mini-mastered>${summaryCounts.mastered}</span>
        </span>
        <span class="ll-wordset-progress-pill ll-wordset-progress-pill--studied">
          <span class="ll-wordset-progress-pill__icon" aria-hidden="true"></span>
          <span class="ll-wordset-progress-pill__value" data-ll-progress-mini-studied>${summaryCounts.studied}</span>
        </span>
        <span class="ll-wordset-progress-pill ll-wordset-progress-pill--new">
          <span class="ll-wordset-progress-pill__icon" aria-hidden="true"></span>
          <span class="ll-wordset-progress-pill__value" data-ll-progress-mini-new>${summaryCounts.new}</span>
        </span>
        <span class="ll-wordset-progress-pill ll-wordset-progress-pill--starred">
          <span class="ll-wordset-progress-pill__icon" aria-hidden="true"></span>
          <span class="ll-wordset-progress-pill__value" data-ll-progress-mini-starred>${summaryCounts.starred}</span>
        </span>
        <span class="ll-wordset-progress-pill ll-wordset-progress-pill--hard">
          <span class="ll-wordset-progress-pill__icon" aria-hidden="true"></span>
          <span class="ll-wordset-progress-pill__value" data-ll-progress-mini-hard>${summaryCounts.hard}</span>
        </span>
      </a>

      ${options.useProgressStars ? `<div aria-hidden="true" style="height: ${cardMarginTop}px;"></div>` : ''}
      <div class="ll-wordset-grid">
        <article class="ll-wordset-card" data-cat-id="11" style="margin-top: ${options.useProgressStars ? 0 : cardMarginTop}px;">
          <label>
            <input type="checkbox" data-ll-wordset-select value="11" />
            Cat A
          </label>
          ${options.useProgressStars ? `
            <div class="ll-wordset-card__progress ll-wordset-card__progress-stars is-loading" data-ll-lesson-progress-stars
                role="meter" aria-label="Progress" aria-valuemin="0" aria-valuemax="5" aria-valuenow="0" aria-busy="true">
              ${'<span class="ll-wordset-card__progress-star" aria-hidden="true"></span>'.repeat(5)}
            </div>` : `<div class="ll-wordset-card__progress" aria-hidden="true">
            <span class="${trackClass}">
              <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--mastered" style="width: ${progressWidths.mastered};"></span>
              <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--studied" style="width: ${progressWidths.studied};"></span>
              <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--new" style="width: ${progressWidths.new};"></span>
            </span>
          </div>`}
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
        <button type="button" class="ll-wordset-select-all" data-ll-wordset-select-all hidden>Select all</button>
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

function buildProgressPageMarkup() {
  return `
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="progress" data-ll-wordset-id="77">
      <section class="ll-wordset-progress-view" data-ll-wordset-progress-root>
        <div data-ll-wordset-progress-status></div>
        <button type="button" data-ll-wordset-progress-retry hidden>Retry</button>
        <div data-ll-wordset-progress-scope></div>
        <div class="ll-wordset-progress-summary is-loading" data-ll-wordset-progress-summary aria-busy="true">
          ${['mastered', 'studied', 'new', 'starred', 'hard', 'older'].map((key) => `
            <div class="ll-wordset-progress-kpi ll-wordset-progress-kpi--${key} is-loading">
              <span class="ll-wordset-progress-kpi-icon-wrap"></span>
              <span class="ll-wordset-progress-kpi-value"></span>
              <span class="ll-wordset-progress-kpi-label">${key}</span>
            </div>
          `).join('')}
        </div>
        <div data-ll-wordset-progress-graph></div>

        <div role="tablist" aria-label="Progress">
          <button type="button" id="ll-wordset-progress-tab-categories" data-ll-wordset-progress-tab="categories" role="tab" aria-controls="ll-wordset-progress-panel-categories" aria-selected="true" tabindex="0">Categories</button>
          <button type="button" id="ll-wordset-progress-tab-words" data-ll-wordset-progress-tab="words" role="tab" aria-controls="ll-wordset-progress-panel-words" aria-selected="false" tabindex="-1">Words</button>
        </div>

        <div id="ll-wordset-progress-panel-categories" data-ll-wordset-progress-panel="categories" role="tabpanel" aria-labelledby="ll-wordset-progress-tab-categories">
          <input type="search" data-ll-wordset-progress-category-search />
          <span data-ll-wordset-progress-category-search-loading hidden></span>
          <table class="ll-wordset-progress-table">
            <tbody data-ll-wordset-progress-categories-body></tbody>
          </table>
        </div>

        <div id="ll-wordset-progress-panel-words" data-ll-wordset-progress-panel="words" role="tabpanel" aria-labelledby="ll-wordset-progress-tab-words" hidden>
          <input type="search" data-ll-wordset-progress-search />
          <span data-ll-wordset-progress-search-loading hidden></span>
          <button type="button" data-ll-wordset-progress-clear-filters hidden>Clear</button>
          <select class="ll-wordset-progress-select" data-ll-wordset-progress-select-all aria-label="Select words"><option value="">Select</option></select>
          <div data-ll-wordset-progress-column-filter-options="star"></div>
          <div data-ll-wordset-progress-column-filter-options="status"></div>
          <div data-ll-wordset-progress-column-filter-options="last"></div>
          <div data-ll-wordset-progress-column-filter-options="difficulty"></div>
          <div data-ll-wordset-progress-column-filter-options="seen"></div>
          <div data-ll-wordset-progress-column-filter-options="wrong"></div>
          <div data-ll-wordset-progress-category-filter-options></div>
          <div class="ll-wordset-progress-table-wrap" style="max-height: 40px; overflow: auto;">
            <table class="ll-wordset-progress-table ll-wordset-progress-table--words">
              <tbody data-ll-wordset-progress-words-body></tbody>
            </table>
          </div>
          <div class="ll-wordset-progress-words-more" data-ll-wordset-progress-words-more hidden>
            <span class="ll-wordset-progress-words-more__status" data-ll-wordset-progress-words-loaded></span>
            <button type="button" class="ll-wordset-progress-words-more__button" data-ll-wordset-progress-words-load-more>
              Load more words
            </button>
          </div>
          <div data-ll-wordset-progress-selection-bar hidden>
            <span data-ll-wordset-progress-selection-count></span>
            <span data-ll-wordset-progress-launch-feedback role="status" aria-live="polite" aria-atomic="true" hidden>
              <span data-ll-wordset-progress-launch-message></span>
              <button type="button" data-ll-wordset-progress-launch-retry hidden>Retry</button>
            </span>
            <button type="button" data-ll-wordset-progress-selection-mode data-mode="learning">Learn</button>
            <button type="button" data-ll-wordset-progress-selection-mode data-mode="practice">Practice</button>
            <button type="button" data-ll-wordset-progress-selection-mode data-mode="listening">Listen</button>
            <button type="button" data-ll-wordset-progress-selection-mode data-mode="gender">Gender</button>
            <button type="button" data-ll-wordset-progress-selection-mode data-mode="self-check">Self check</button>
            <button type="button" data-ll-wordset-progress-selection-clear>Clear</button>
          </div>
        </div>
      </section>
    </div>

    <div id="ll-study-results-actions" style="display:none;"></div>
    <div id="ll-gender-results-actions" style="display:none;"></div>
    <button id="restart-quiz" type="button" style="display:none;">Restart</button>
    <div id="quiz-mode-buttons" style="display:none;"></div>
    <div id="ll-tools-flashcard-popup" style="display:none; position:fixed; inset:0; width:100vw; height:100vh;">
      <div
        id="ll-tools-flashcard-quiz-popup"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ll-tools-flashcard-dialog-title"
        aria-hidden="true"
        tabindex="-1"
        style="display:none; position:fixed; inset:0; width:100vw; height:100vh;"
      >
        <h2 id="ll-tools-flashcard-dialog-title">Quiz</h2>
        <button id="ll-tools-close-flashcard" type="button">Close</button>
        <div
          id="ll-tools-loading-animation"
          class="ll-tools-loading-animation"
          aria-hidden="true"
          style="display:none; width:40px; height:40px;"
        ></div>
        <div id="ll-tools-loading-status" role="status" aria-live="polite" hidden>Loading quiz...</div>
      </div>
    </div>
  `;
}

function buildPageConfig(overrides = {}) {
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
        count: 20,
        url: '#',
        mode: 'image',
        prompt_type: 'audio',
        option_type: 'image',
        learning_supported: true,
        listening_supported: true,
        gender_supported: true,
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
      enabled_modes: ['learning', 'practice', 'listening', 'gender', 'self-check'],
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
      enabled: true,
      options: ['masculine', 'feminine'],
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
    progressWordPageSize: 80,
    selectionLaunchRequestTimeoutMs: 30000,
    hardWordDifficultyThreshold: 4,
    i18n: {
      selectionLabel: 'Select categories to study together',
      selectionWordsOnly: '%d words',
      selectAll: 'Select all',
      deselectAll: 'Deselect all',
      noCategoriesSelected: 'Select at least one category.',
      noWordsInSelection: 'No quiz words are available for this selection.',
      selectionLaunchError: 'Something went wrong. Please try again.',
      continueLabel: 'Continue',
      repeatLabel: 'Repeat',
      categoriesLabel: 'Categories',
      analyticsLoading: 'Loading progress...',
      analyticsUnavailable: 'Progress unavailable.',
      analyticsDailyEmpty: 'No activity yet.',
      analyticsNoRows: 'No data yet.',
      analyticsWordsLoaded: 'Showing %1$d of %2$d words',
      analyticsFilteredWordsLoaded: 'Showing %1$d of %2$d matching words',
      analyticsLoadMoreWords: 'Load more words',
      analyticsLoadingWords: 'Loading words...',
      analyticsLoadMoreMatchingWords: 'Load more matching words',
      analyticsLoadingMoreMatchingWords: 'Loading matching words...',
      analyticsSelectAllWithContext: 'Select all: %1$s',
      analyticsDeselectAllWithContext: 'Deselect all: %1$s',
      analyticsSelectAllShown: 'Select all',
      analyticsDeselectAllShown: 'Deselect all',
      analyticsSelectAllContextFiltered: 'Filtered words',
      analyticsSelectionCount: '%d selected words',
      analyticsSelect: 'Select',
      analyticsSelectAll: 'All',
      analyticsSelectFiltered: 'Filtered',
      analyticsOlder: 'Older than 30 days',
      analyticsWordStatusMastered: 'Learned',
      analyticsWordStatusStudied: 'In progress',
      analyticsWordStatusNew: 'New',
      analyticsFilterStarredOnly: 'Starred only',
      analyticsFilterUnstarredOnly: 'Unstarred only',
      analyticsFilterLast24h: 'Last 24 hours',
      analyticsFilterLast7d: 'Last 7 days',
      analyticsFilterLast30d: 'Last 30 days',
      analyticsFilterLastOlder: 'Older',
      analyticsFilterLastNever: 'Never',
      analyticsFilterDifficultyHard: 'Hard',
      analyticsMastered: 'Learned',
      analyticsStudied: 'In progress',
      analyticsNew: 'New',
      analyticsStarred: 'Starred',
      analyticsHard: 'Hard',
      analyticsStarWord: 'Star word',
      analyticsUnstarWord: 'Unstar word'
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

async function mountWordsetPage(page, options = {}) {
  const config = buildPageConfig(options.config || {});
  const markup = buildWordsetMarkup({
    cardMarginTop: options.cardMarginTop,
    trackLoading: options.trackLoading,
    progressWidths: options.progressWidths,
    useProgressStars: config.youngChildHome || config.middleChildProfile,
    summaryCounts: config.summaryCounts,
    summaryCountsDeferred: config.summaryCountsDeferred
  });

  await page.goto('about:blank');
  await page.setViewportSize({ width: 1280, height: 720 });
  await page.setContent(markup);
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate((bootstrapConfig) => {
    window.llWordsetPageData = bootstrapConfig;
    window.__llAnalyticsRequests = [];
    window.__confettiCalls = 0;
    window.confetti = function () {
      window.__confettiCalls += 1;
    };

    window.alert = function () {};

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
  }, config);

  if (options.recordLessonStarEffects) {
    await page.evaluate(() => {
      const effects = { bursts: [], notes: [], scrolls: [] };
      window.__lessonStarEffects = effects;
      window.llToolsChildFeedbackAge = window.llWordsetPageData.middleChildProfile ? '5-9' : '0-4';
      window.confetti = options => effects.bursts.push(options);
      const scrollIntoView = Element.prototype.scrollIntoView;
      Element.prototype.scrollIntoView = function (options) {
        if (this.closest('.ll-wordset-card')) { effects.scrolls.push(options.behavior); }
        return scrollIntoView.call(this, options);
      };

      const audioParameter = () => ({setValueAtTime() {}, exponentialRampToValueAtTime() {}, setTargetAtTime() {}});
      window.AudioContext = class {
        constructor() {
          this.state = 'suspended';
          this.currentTime = 0;
          this.destination = {};
        }
        async resume() { this.state = 'running'; }
        createGain() { return {gain: audioParameter(), connect() {}}; }
        createOscillator() {
          return {frequency: audioParameter(), connect() {}, start() { effects.notes.push('note'); }, stop() {}};
        }
      };
    });
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/child-feedback.js') });
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/wordset-lesson-stars.js') });
  }

  await page.addScriptTag({ content: wordsetScriptSource });
}

async function mountProgressPage(page, options = {}) {
  const config = buildPageConfig(Object.assign({
    view: 'progress',
    progressWordPageSize: 30,
    summaryCountsDeferred: false
  }, options.config || {}));

  await page.goto('about:blank');
  await page.setViewportSize({ width: 1280, height: 720 });
  await page.setContent(buildProgressPageMarkup());
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate((bootstrapConfig) => {
    const localStorageStub = {
      getItem() { return null; },
      setItem() {},
      removeItem() {},
      clear() {}
    };
    Object.defineProperty(window, 'localStorage', {
      value: localStorageStub,
      configurable: true
    });
    window.llWordsetPageData = bootstrapConfig;
    window.__llAnalyticsRequests = [];
    window.__llSelectionPlanRequests = [];
    window.__llFetchWordsRequests = [];
    window.__llFlashcardLaunches = [];
    window.__llFlashcardInitRequests = [];
    window.__llBoundedSessionAppends = [];
    window.__llHoldSelectionPlanRequests = false;
    window.__llHoldFetchWordsRequests = false;
    window.__llHoldFlashcardInitRequests = false;
    window.__confettiCalls = 0;
    window.confetti = function () {
      window.__confettiCalls += 1;
    };
    window.LLFlashcards = {
      Main: {
        appendBoundedSelectionChunk(categoryNames) {
          const flashData = window.llToolsFlashcardsData || {};
          window.__llBoundedSessionAppends.push({
            categoryNames: Array.isArray(categoryNames) ? categoryNames.slice() : [],
            sessionWordIds: Array.isArray(flashData.sessionWordIds)
              ? flashData.sessionWordIds.slice()
              : [],
            logicalSessionWordIds: Array.isArray(flashData.logicalSessionWordIds)
              ? flashData.logicalSessionWordIds.slice()
              : []
          });
          return Promise.resolve({ success: true });
        }
      }
    };
    window.initFlashcardWidget = function (categoryNames, mode) {
      const launch = {
        categoryNames: Array.isArray(categoryNames) ? categoryNames.slice() : [],
        mode,
        sessionWordIds: window.llToolsFlashcardsData && Array.isArray(window.llToolsFlashcardsData.sessionWordIds)
          ? window.llToolsFlashcardsData.sessionWordIds.slice()
          : [],
        logicalSessionWordIds: window.llToolsFlashcardsData && Array.isArray(window.llToolsFlashcardsData.logicalSessionWordIds)
          ? window.llToolsFlashcardsData.logicalSessionWordIds.slice()
          : [],
        lastLaunchPlan: window.llToolsFlashcardsData && window.llToolsFlashcardsData.lastLaunchPlan
          ? Object.assign({}, window.llToolsFlashcardsData.lastLaunchPlan)
          : null
      };
      window.__llFlashcardLaunches.push(launch);
      let resolveRequest;
      let rejectRequest;
      const promise = new Promise((resolve, reject) => {
        resolveRequest = resolve;
        rejectRequest = reject;
      });
      window.__llFlashcardInitRequests.push({
        launch,
        resolve: resolveRequest,
        reject: rejectRequest,
        promise
      });
      if (!window.__llHoldFlashcardInitRequests) {
        resolveRequest();
      }
      return promise;
    };

    window.__llAlerts = [];
    window.alert = function (message) {
      window.__llAlerts.push(String(message || ''));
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

    window.__rejectAnalyticsRequest = function (index, statusText) {
      const entry = Array.isArray(window.__llAnalyticsRequests)
        ? window.__llAnalyticsRequests[index]
        : null;
      if (!entry || !entry.deferred) {
        return false;
      }
      entry.deferred.reject({ status: 503 }, String(statusText || 'error'), 'Unavailable');
      return true;
    };

    window.__resolveFetchWordsRequest = function (index) {
      const entry = Array.isArray(window.__llFetchWordsRequests)
        ? window.__llFetchWordsRequests[index]
        : null;
      if (!entry || !entry.deferred) {
        return false;
      }
      entry.deferred.resolve(entry.response);
      return true;
    };

    window.__rejectFetchWordsRequest = function (index) {
      const entry = Array.isArray(window.__llFetchWordsRequests)
        ? window.__llFetchWordsRequests[index]
        : null;
      if (!entry || !entry.deferred) {
        return false;
      }
      entry.deferred.reject({ status: 503 }, 'error', 'Unavailable');
      return true;
    };

    window.__resolveSelectionPlanRequest = function (index) {
      const entry = Array.isArray(window.__llSelectionPlanRequests)
        ? window.__llSelectionPlanRequests[index]
        : null;
      if (!entry || !entry.deferred) {
        return false;
      }
      entry.deferred.resolve(entry.response);
      return true;
    };

    window.__resolveFlashcardInitRequest = function (index) {
      const entry = Array.isArray(window.__llFlashcardInitRequests)
        ? window.__llFlashcardInitRequests[index]
        : null;
      if (!entry || typeof entry.resolve !== 'function') {
        return false;
      }
      entry.resolve();
      return true;
    };

    window.__rejectFlashcardInitRequest = function (index) {
      const entry = Array.isArray(window.__llFlashcardInitRequests)
        ? window.__llFlashcardInitRequests[index]
        : null;
      if (!entry || typeof entry.reject !== 'function') {
        return false;
      }
      entry.reject(new Error('Initialization failed'));
      return true;
    };

    window.__llReadFlashcardLaunchUi = function () {
      const popup = document.getElementById('ll-tools-flashcard-popup');
      const quizPopup = document.getElementById('ll-tools-flashcard-quiz-popup');
      const loader = document.getElementById('ll-tools-loading-animation');
      const loadingStatus = document.getElementById('ll-tools-loading-status');
      const isVisible = function (element) {
        if (!element || element.hidden) {
          return false;
        }
        const style = window.getComputedStyle(element);
        return style.display !== 'none'
          && style.visibility !== 'hidden'
          && style.opacity !== '0'
          && element.getClientRects().length > 0;
      };
      return {
        bodyOpen: document.body.classList.contains('ll-tools-flashcard-open'),
        popupVisible: isVisible(popup),
        quizPopupVisible: isVisible(quizPopup),
        quizPopupBusy: !!quizPopup && quizPopup.getAttribute('aria-busy') === 'true',
        quizPopupAriaHidden: quizPopup ? quizPopup.getAttribute('aria-hidden') : null,
        loaderVisible: isVisible(loader),
        loadingStatusHidden: !loadingStatus || loadingStatus.hidden
      };
    };

    const $ = window.jQuery;
    const abortableDeferredPromise = function (deferred, entry) {
      const promise = deferred.promise();
      promise.abort = function (statusText) {
        if (deferred.state() !== 'pending') {
          return;
        }
        const normalizedStatus = String(statusText || 'abort');
        entry.aborted = true;
        entry.abortStatus = normalizedStatus;
        deferred.reject({ status: 0 }, normalizedStatus, normalizedStatus);
      };
      return promise;
    };
    window.__llFlashcardPopupHideCalls = 0;
    const originalHide = $.fn.hide;
    $.fn.hide = function () {
      if (this.filter('#ll-tools-flashcard-popup').length) {
        window.__llFlashcardPopupHideCalls += 1;
      }
      return originalHide.apply(this, arguments);
    };
    $.post = function (_url, request) {
      const deferred = $.Deferred();
      const action = request && request.action ? String(request.action) : '';

      if (action === 'll_user_study_analytics') {
        const entry = {
          action,
          request: Object.assign({}, request),
          deferred,
          aborted: false
        };
        window.__llAnalyticsRequests.push(entry);
        return abortableDeferredPromise(deferred, entry);
      }

      if (action === 'll_user_study_selection_launch_plan') {
        const requestedMode = String(request.mode || 'practice');
        const isLearning = requestedMode === 'learning';
        const isGender = requestedMode === 'gender';
        const candidateIds = (Array.isArray(request.candidate_word_ids)
          ? request.candidate_word_ids
          : String(request.candidate_word_ids || '').split(','))
          .map((value) => Number(value) || 0)
          .filter((value, index, values) => value > 0 && values.indexOf(value) === index);
        const chunks = [];
        if (isGender) {
          const levelGroupSize = Math.ceil(candidateIds.length / 3);
          const chunksByLevel = { 1: [], 2: [], 3: [] };
          for (let level = 1; level <= 3; level += 1) {
            const levelWordIds = candidateIds.slice(
              (level - 1) * levelGroupSize,
              Math.min(candidateIds.length, level * levelGroupSize)
            );
            const chunkSize = level === 1 ? 10 : 15;
            for (let offset = 0; offset < levelWordIds.length; offset += chunkSize) {
              chunksByLevel[level].push({
                category_ids: [11],
                word_ids: levelWordIds.slice(offset, offset + chunkSize),
                details: {
                  gender_level: level,
                  gender_auto_continue: level > 1
                }
              });
            }
          }
          let addedChunk = true;
          while (addedChunk) {
            addedChunk = false;
            for (let level = 1; level <= 3; level += 1) {
              if (chunksByLevel[level].length) {
                chunks.push(chunksByLevel[level].shift());
                addedChunk = true;
              }
            }
          }
        } else {
          for (let offset = 0; offset < candidateIds.length; offset += 15) {
            const chunkWordIds = candidateIds.slice(offset, offset + 15);
            chunks.push({
              category_ids: [11],
              word_ids: chunkWordIds,
              ...(isLearning ? {
                target_word_ids: chunkWordIds.slice(),
                compatibility_key: 'ratio:1_1|audio->image'
              } : {})
            });
          }
        }
        const firstChunk = chunks[0] || null;
        const plan = {
          category_ids: firstChunk ? firstChunk.category_ids.slice() : [],
          word_ids: firstChunk ? firstChunk.word_ids.slice() : [],
          ...(isLearning ? {
            target_word_ids: firstChunk ? firstChunk.target_word_ids.slice() : [],
            compatibility_key: firstChunk ? firstChunk.compatibility_key : ''
          } : {}),
          chunks,
          criteria: '',
          mode: requestedMode,
          matched_count: candidateIds.length,
          planned_count: candidateIds.length,
          expanded_count: 0,
          chunk_count: chunks.length,
          truncated: false
        };
        const response = {
          success: true,
          data: {
            plan
          }
        };
        const entry = {
          action,
          request: Object.assign({}, request),
          plan,
          deferred,
          response,
          aborted: false
        };
        window.__llSelectionPlanRequests.push(entry);
        if (!window.__llHoldSelectionPlanRequests) {
          deferred.resolve(response);
        }
        return abortableDeferredPromise(deferred, entry);
      }

      if (action === 'll_get_words_by_category' || action === 'll_get_flashcard_payload_page') {
        const candidateIds = String(request.candidate_word_ids || '')
          .split(',')
          .map((value) => Number(value) || 0)
          .filter((value, index, values) => value > 0 && values.indexOf(value) === index);
        const categoryId = Number(request.category_id) || 11;
        const words = candidateIds.map((id) => ({
          id,
          title: `Launch Word ${id}`,
          translation: `Translation ${id}`,
          label: `Launch Word ${id}`,
          image: '',
          audio_url: '',
          category_id: categoryId,
          category_ids: [categoryId]
        }));
        const response = {
          success: true,
          data: action === 'll_get_flashcard_payload_page'
            ? {
                schema: 1,
                rows: words,
                next_cursor: '',
                complete: true
              }
            : words
        };
        const entry = {
          action,
          request: Object.assign({}, request),
          deferred,
          response,
          aborted: false
        };
        window.__llFetchWordsRequests.push(entry);
        if (!window.__llHoldFetchWordsRequests) {
          deferred.resolve(response);
        }
        return abortableDeferredPromise(deferred, entry);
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
  }, config);

  await page.addScriptTag({ content: wordsetScriptSource });
}

async function prepareExplicitProgressSelection(page, options = {}) {
  const selectedWordIds = Array.isArray(options.selectedWordIds)
    ? options.selectedWordIds.slice()
    : Array.from({ length: 8 }, (_unused, index) => 101 + index);

  await mountProgressPage(page, {
    config: Object.assign({
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: [],
        star_mode: 'normal',
        fast_transitions: false
      }
    }, options.config || {})
  });

  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: selectedWordIds.length,
    studiedWords: selectedWordIds.length,
    newWords: 0,
    words: selectedWordIds.map((id) => buildProgressWords(id, 1)[0]),
    wordsPagination: {
      enabled: false,
      total: selectedWordIds.length,
      unfiltered_total: selectedWordIds.length,
      filtered: false,
      offset: 0,
      limit: selectedWordIds.length,
      loaded: selectedWordIds.length,
      next_offset: null,
      has_more: false
    }
  }));

  await page.getByRole('tab', { name: 'Words' }).click();
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr')).toHaveCount(selectedWordIds.length);

  const selectAll = page.locator('[data-ll-wordset-progress-select-all]');
  await expect(selectAll).toHaveValue('');
  await selectAll.selectOption('all');
  await expect(selectAll).toHaveValue('');
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr.is-selected'))
    .toHaveCount(selectedWordIds.length);
  await expect(page.locator('[data-ll-wordset-progress-selection-count]'))
    .toHaveText(`${selectedWordIds.length} selected words`);
  expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);

  return {
    selectedWordIds
  };
}

async function prepareAllFilteredProgressSelection(page, options = {}) {
  const filterKey = options.filterKey || 'starred';
  const allMatchingIds = Array.isArray(options.allMatchingIds)
    ? options.allMatchingIds.slice()
    : Array.from({ length: 24 }, (_unused, index) => 101 + index);
  const summary = {
    totalWords: Math.max(40, allMatchingIds.length),
    masteredWords: 0,
    studiedWords: allMatchingIds.length,
    newWords: Math.max(0, 40 - allMatchingIds.length),
    hardWords: filterKey === 'hard' ? allMatchingIds.length : 0,
    starredWords: allMatchingIds.length,
    olderWords: filterKey === 'older' || filterKey === 'last' ? allMatchingIds.length : 0
  };

  await mountProgressPage(page, {
    config: Object.assign({
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: allMatchingIds,
        star_mode: 'normal',
        fast_transitions: false
      }
    }, options.config || {})
  });

  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    ...summary,
    words: buildProgressWords(1, 30),
    wordsPagination: {
      enabled: true,
      total: summary.totalWords,
      unfiltered_total: summary.totalWords,
      filtered: false,
      offset: 0,
      limit: 30,
      loaded: 30,
      next_offset: 30,
      has_more: true
    }
  }));

  await page.getByRole('tab', { name: 'Words' }).click();
  if (filterKey === 'last') {
    await page.locator('[data-ll-wordset-progress-column-filter-check="last"][data-ll-wordset-progress-filter-value="older"]').check();
  } else {
    await page.locator(`[data-ll-wordset-progress-kpi-filter="${filterKey}"]`).click();
  }
  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);

  const filteredPayload = buildAnalytics({
    ...summary,
    words: allMatchingIds.slice(0, 30).map((id) => ({
      ...buildProgressWords(id, 1, { starredIds: allMatchingIds })[0],
      ...(filterKey === 'hard' ? { status: 'studied', difficulty_score: 8 } : {}),
      last_seen_at: filterKey === 'older' || filterKey === 'last' ? '2000-01-01 00:00:00' : ''
    })),
    wordIds: options.primeSnapshot ? allMatchingIds : [],
    wordsPagination: {
      enabled: allMatchingIds.length > 30,
      total: allMatchingIds.length,
      unfiltered_total: summary.totalWords,
      filtered: true,
      offset: 0,
      limit: 30,
      loaded: Math.min(30, allMatchingIds.length),
      next_offset: allMatchingIds.length > 30 ? 30 : null,
      has_more: allMatchingIds.length > 30
    }
  });
  if (options.responseTime) {
    await page.clock.setFixedTime(options.responseTime);
  }
  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, filteredPayload);

  const selectAll = page.locator('[data-ll-wordset-progress-select-all]');
  await expect(selectAll).toHaveValue('');
  await selectAll.selectOption('filtered');
  await expect(page.locator('[data-ll-wordset-progress-selection-count]'))
    .toHaveText(`${allMatchingIds.length} selected words`);

  return {
    allMatchingIds
  };
}

function buildAllFilteredWordIdAnalytics(wordIds) {
  const ids = Array.isArray(wordIds) ? wordIds.slice() : [];
  const payload = buildAnalytics({
    totalWords: Math.max(40, ids.length),
    studiedWords: ids.length,
    newWords: Math.max(0, 40 - ids.length),
    starredWords: ids.length,
    words: [],
    wordsPagination: {
      enabled: false,
      total: ids.length,
      unfiltered_total: Math.max(40, ids.length),
      filtered: true,
      offset: 0,
      limit: 0,
      loaded: 0,
      next_offset: null,
      has_more: false
    }
  });
  payload.word_ids = ids;
  return payload;
}

async function getAllFilteredLaunchRequestIndexes(page) {
  return page.evaluate(() => window.__llAnalyticsRequests.reduce((indexes, entry, index) => {
    const request = entry && entry.request ? entry.request : {};
    if (
      String(request.action || '') === 'll_user_study_analytics'
      && String(request.include_words ?? '') === '0'
      && String(request.include_word_ids ?? '') === '1'
    ) {
      indexes.push(index);
    }
    return indexes;
  }, []));
}

async function waitForAllFilteredLaunchRequestCount(page, expectedCount) {
  await expect.poll(async () => (await getAllFilteredLaunchRequestIndexes(page)).length).toBe(expectedCount);
  return getAllFilteredLaunchRequestIndexes(page);
}

function expectFlashcardLaunchUiState(state, expectedOpen) {
  expect(state).toEqual({
    bodyOpen: expectedOpen,
    popupVisible: expectedOpen,
    quizPopupVisible: expectedOpen,
    quizPopupBusy: expectedOpen,
    quizPopupAriaHidden: expectedOpen ? 'false' : 'true',
    loaderVisible: expectedOpen,
    loadingStatusHidden: !expectedOpen
  });
}

async function expectFlashcardLaunchUiOpen(page) {
  await expect.poll(async () => page.evaluate(() => window.__llReadFlashcardLaunchUi())).toEqual({
    bodyOpen: true,
    popupVisible: true,
    quizPopupVisible: true,
    quizPopupBusy: true,
    quizPopupAriaHidden: 'false',
    loaderVisible: true,
    loadingStatusHidden: false
  });
}

async function expectFlashcardLaunchUiClosed(page) {
  await expect.poll(async () => page.evaluate(() => window.__llReadFlashcardLaunchUi())).toEqual({
    bodyOpen: false,
    popupVisible: false,
    quizPopupVisible: false,
    quizPopupBusy: false,
    quizPopupAriaHidden: 'true',
    loaderVisible: false,
    loadingStatusHidden: true
  });
}

test('Last shows the historical context review date while a pending review keeps its older date', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  const [context, direct, pending] = buildProgressWords(1, 3);
  const old = '2020-01-10 10:00:00';
  const reviewed = '2026-10-13 10:00:00';
  const words = [
    { ...context, last_seen_at: old, last_reviewed_at: reviewed, review_in_context: true },
    { ...direct, last_seen_at: reviewed },
    { ...pending, last_seen_at: old, review_in_context: true }
  ];
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload),
    buildAnalytics({ totalWords: 3, studiedWords: 3, newWords: 0, words }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const date = id => page.locator(`[data-word-id="${id}"] .ll-wordset-progress-last-full`);
  await expect(date(2)).toHaveCount(1);
  const directDate = await date(2).textContent();
  expect(directDate.trim()).not.toBe('');
  await expect(date(1)).toHaveText(directDate);
  await expect(date(3)).not.toHaveText(directDate);
});

test('Progress waits for a cold curriculum review projection and shows words due on a short interval', async ({ page }) => {
  await mountProgressPage(page);
  const preparationCursors = () => page.evaluate(() => window.__llAnalyticsRequests.map(
    request => Number(request.request.curriculum_resume_after || 0)
  ));
  await expect.poll(preparationCursors).toEqual([0]);
  await page.evaluate(() => {
    window.__llAnalyticsRequests[0].deferred.reject({
      status: 503, responseJSON: { data: { code: 'll_level_progress_preparing', resume_after: 11 } }
    });
  });
  await expect.poll(preparationCursors).toEqual([0, 11]);
  const words = buildProgressWords(1, 1).map(row => ({
    ...row, last_seen_at: new Date(Date.now() - 3 * 86400000).toISOString().slice(0, 19).replace('T', ' '),
    review_due: true
  }));
  const payload = buildAnalytics({totalWords: 1, studiedWords: 1, olderWords: 1, words});
  await page.evaluate(data => window.__resolveAnalyticsRequest(1, data), payload);
  await page.getByRole('tab', { name: 'Words' }).click();
  await page.getByRole('combobox', { name: 'Select words' }).selectOption('older');
  await expect.poll(preparationCursors).toEqual([0, 11, 0]);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.every(r => Number(r.request.curriculum_review) === 1))).toBe(true);
  await page.evaluate(data => window.__resolveAnalyticsRequest(2, data), payload);
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr[data-word-id="1"]')).toBeVisible();
});

test('idle visible Progress refreshes older counts as words pass 30 days without study', async ({ page }) => {
  const startedAt = new Date('2026-10-13T10:00:00Z');
  await page.clock.install({ time: startedAt });
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  const words = buildProgressWords(1, 6).map((row, index) => ({
    ...row,
    last_seen_at: index === 5 ? '2026-09-13 10:30:00' : '2000-01-01 00:00:00'
  }));
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 6, studiedWords: 6, newWords: 0, olderWords: 5, words
  }));
  const olderCount = page.locator('[data-ll-wordset-progress-kpi-filter="older"] .ll-wordset-progress-kpi-value');
  await expect(olderCount).toHaveText('5');
  await page.clock.pauseAt(new Date(startedAt.getTime() + 1000));
  await page.clock.runFor(59 * 60 * 1000);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.clock.runFor(60 * 1000 + 100);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    totalWords: 6, studiedWords: 6, newWords: 0, olderWords: 6, words
  }));
  await expect(olderCount).toHaveText('6');
  await page.clock.runFor(59 * 60 * 1000);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
});

test('returning to Progress refreshes stale analytics once while fresh and hidden pages stay quiet', async ({ page }) => {
  const startedAt = new Date('2026-10-13T10:00:00Z');
  await page.clock.setFixedTime(startedAt);
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({ olderWords: 5 }));
  await page.clock.setFixedTime(new Date(startedAt.getTime() + 59000));
  await page.evaluate(() => {
    window.dispatchEvent(new Event('focus'));
    document.dispatchEvent(new Event('visibilitychange'));
  });
  await page.waitForTimeout(120);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);

  await page.clock.setFixedTime(new Date(startedAt.getTime() + 61000));
  await page.evaluate(() => {
    Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'hidden' });
    window.dispatchEvent(new Event('focus'));
    document.dispatchEvent(new Event('visibilitychange'));
  });
  await page.waitForTimeout(120);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(() => {
    Object.defineProperty(document, 'visibilityState', { configurable: true, value: 'visible' });
    document.dispatchEvent(new Event('visibilitychange'));
    window.dispatchEvent(new Event('focus'));
    window.dispatchEvent(new Event('pageshow'));
  });
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(() => window.dispatchEvent(new Event('focus')));
  await page.waitForTimeout(120);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({ olderWords: 6 }));
  await expect(page.locator('[data-ll-wordset-progress-kpi-filter="older"] .ll-wordset-progress-kpi-value')).toHaveText('6');
  await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
  await page.waitForTimeout(120);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
});

test('returning to Progress defers stale analytics until the activity closes', async ({ page }) => {
  const startedAt = new Date('2026-10-13T10:00:00Z');
  await page.clock.setFixedTime(startedAt);
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({ olderWords: 5 }));
  await page.clock.setFixedTime(new Date(startedAt.getTime() + 61000));
  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-opened');
    window.dispatchEvent(new Event('focus'));
  });
  await page.waitForTimeout(150);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(() => window.jQuery(document).trigger('lltools:flashcard-closed'));
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({ olderWords: 6 }));
  await expect(page.locator('[data-ll-wordset-progress-kpi-filter="older"] .ll-wordset-progress-kpi-value')).toHaveText('6');
});

for (const filterKey of ['older', 'last']) {
  test(`Progress ${filterKey} selection expires cached IDs after 60 seconds and includes newly old words`, async ({ page }) => {
    const startedAt = new Date('2026-10-13T10:00:00Z');
    await page.clock.setFixedTime(startedAt);
    const { allMatchingIds } = await prepareAllFilteredProgressSelection(page, { primeSnapshot: true, filterKey });
    await page.evaluate(() => { window.__llHoldSelectionPlanRequests = true; });
    await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
    await expect.poll(() => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
    expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);
    await page.locator('#ll-tools-close-flashcard').click();
    await expectFlashcardLaunchUiClosed(page);

    await page.clock.setFixedTime(new Date(startedAt.getTime() + 60000));
    await page.evaluate(() => { window.__llHoldSelectionPlanRequests = false; });
    await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
    const [requestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
    const expectedFilter = filterKey === 'older' ? { summary: 'older' } : { column_filters: { last: ['older'] } };
    expect(await page.evaluate(index => JSON.parse(window.__llAnalyticsRequests[index].request.word_filter), requestIndex))
      .toMatchObject(expectedFilter);
    const refreshedIds = [...allMatchingIds, 999];
    await page.evaluate(({ index, payload }) => window.__resolveAnalyticsRequest(index, payload), {
      index: requestIndex, payload: buildAllFilteredWordIdAnalytics(refreshedIds)
    });
    await expect.poll(() => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
    expect(await page.evaluate(() => window.__llFlashcardLaunches[0].logicalSessionWordIds)).toEqual(refreshedIds);
  });
}

test('a delayed Progress response does not extend the temporal selection ID lifetime', async ({ page }) => {
  const startedAt = new Date('2026-10-13T10:00:00Z');
  await page.clock.setFixedTime(startedAt);
  await prepareAllFilteredProgressSelection(page, {
    primeSnapshot: true, filterKey: 'older', responseTime: new Date(startedAt.getTime() + 61000)
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [requestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  expect(await page.evaluate(index => window.__llAnalyticsRequests[index].deferred.state(), requestIndex)).toBe('pending');
  expect(await page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(0);
  await page.locator('#ll-tools-close-flashcard').click();
});

test('non-temporal Progress selection still reuses cached IDs after 60 seconds', async ({ page }) => {
  const startedAt = new Date('2026-10-13T10:00:00Z');
  await page.clock.setFixedTime(startedAt);
  await prepareAllFilteredProgressSelection(page, { primeSnapshot: true });
  await page.clock.setFixedTime(new Date(startedAt.getTime() + 61000));
  await page.evaluate(() => { window.__llHoldSelectionPlanRequests = true; });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  await expect.poll(() => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);
  await page.locator('#ll-tools-close-flashcard').click();
});

test('Select presets and All select complete scopes while Older supports both study modes on mobile', async ({ page }) => {
  await mountProgressPage(page);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.addStyleTag({ path: wordsetCssPath });
  const initial = buildAnalytics({
    totalWords: 80, olderWords: 42, words: buildProgressWords(1, 30),
    wordsPagination: { enabled: true, total: 80, loaded: 30, limit: 30, offset: 0, next_offset: 30, has_more: true }
  });
  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), initial);
  await page.getByRole('tab', { name: 'Words' }).click();
  const select = page.getByRole('combobox', { name: 'Select words' });
  await expect(select.locator('option')).toHaveText(['Select', 'All', 'Learned', 'In progress', 'New', 'Starred', 'Hard', 'Older than 30 days']);
  await select.selectOption('older');
  await expect(select).toBeEnabled();
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('42 selected words');
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="listening"]')).toBeEnabled();
  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  expect(await page.evaluate(() => JSON.parse(window.__llAnalyticsRequests[1].request.word_filter).summary)).toBe('older');
  const oldRows = buildProgressWords(101, 30).map(row => ({ ...row, last_seen_at: '2000-01-01 00:00:00' }));
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    totalWords: 80, olderWords: 42, studiedWords: 42, words: oldRows,
    wordsPagination: { enabled: true, total: 42, unfiltered_total: 80, filtered: true, loaded: 30, limit: 30, offset: 0, next_offset: 30, has_more: true }
  }));
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('42 selected words');
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr.is-selected')).toHaveCount(30);
  await expect(select.locator('option[value="filtered"]')).toHaveText('Filtered');
  const older = page.locator('[data-ll-wordset-progress-kpi-filter="older"]');
  await expect(older).toHaveAttribute('aria-pressed', 'true');
  await expect(older.locator('.ll-wordset-progress-kpi-value')).toHaveText('42');
  await expect(older).toHaveCSS('background-color', 'rgb(238, 227, 250)');
  for (const [index, mode] of ['listening', 'practice'].entries()) {
    await page.locator(`[data-ll-wordset-progress-selection-mode][data-mode="${mode}"]`).click();
    await waitForAllFilteredLaunchRequestCount(page, index + 1);
    const requestIndex = (await getAllFilteredLaunchRequestIndexes(page))[index];
    expect(await page.evaluate(i => {
      const request = window.__llAnalyticsRequests[i].request;
      return { summary: JSON.parse(request.word_filter).summary, rows: Number(request.include_words), idsOnly: Number(request.selection_ids_only), course: Number(request.curriculum_review) };
    }, requestIndex)).toEqual({ summary: 'older', rows: 0, idsOnly: 1, course: 1 });
    await page.locator('#ll-tools-close-flashcard').click();
    await expectFlashcardLaunchUiClosed(page);
  }
  const beforeAll = await page.evaluate(() => window.__llAnalyticsRequests.length);
  await select.selectOption('all');
  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(beforeAll + 1);
  expect(await page.evaluate(i => window.__llAnalyticsRequests[i].request.word_filter || '', beforeAll)).toBe('');
  await page.evaluate(({ index, payload }) => window.__resolveAnalyticsRequest(index, payload), { index: beforeAll, payload: initial });
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('80 selected words');
  await expect(select.locator('option[value="filtered"]')).toHaveCount(0);
  await expect(older).toHaveAttribute('aria-pressed', 'false');
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  await waitForAllFilteredLaunchRequestCount(page, 3);
  const allIndex = (await getAllFilteredLaunchRequestIndexes(page))[2];
  expect(await page.evaluate(i => JSON.parse(window.__llAnalyticsRequests[i].request.word_filter), allIndex)).toEqual({});
  await page.locator('#ll-tools-close-flashcard').click();
});

for (const [control, mode] of [['dropdown', 'listening'], ['pill', 'practice']]) {
  test(`Older ${control} can launch ${mode} before the filtered table responds`, async ({ page }) => {
    await mountProgressPage(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
    await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
      totalWords: 80, olderWords: 42, words: buildProgressWords(1, 30),
      wordsPagination: { enabled: true, total: 80, loaded: 30, limit: 30, offset: 0, next_offset: 30, has_more: true }
    }));
    const select = page.getByRole('combobox', { name: 'Select words' });
    if (control === 'dropdown') {
      await page.getByRole('tab', { name: 'Words' }).click();
      await select.selectOption('older');
    } else {
      await page.locator('[data-ll-wordset-progress-kpi-filter="older"]').click();
    }
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
    await expect(select).toBeEnabled();
    await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeVisible();
    await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('42 selected words');
    for (const launchMode of ['practice', 'listening']) {
      await expect(page.locator(`[data-ll-wordset-progress-selection-mode][data-mode="${launchMode}"]`)).toBeEnabled();
    }
    expect(await page.evaluate(() => window.__llAnalyticsRequests[1].deferred.state())).toBe('pending');
    const clickState = await page.evaluate(launchMode => {
      document.querySelector(`[data-ll-wordset-progress-selection-mode][data-mode="${launchMode}"]`).click();
      return window.__llReadFlashcardLaunchUi();
    }, mode);
    expectFlashcardLaunchUiState(clickState, true);
    const [requestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
    expect(await page.evaluate(index => {
      const request = window.__llAnalyticsRequests[index].request;
      return {
        filter: JSON.parse(request.word_filter),
        includeWords: Number(request.include_words),
        selectionIdsOnly: Number(request.selection_ids_only)
      };
    }, requestIndex)).toEqual({
      filter: { summary: 'older', search: '', category_ids: [], column_filters: {} },
      includeWords: 0,
      selectionIdsOnly: 1
    });
    const exactIds = [101, 102, 103, 104, 105, 106];
    await page.evaluate(({ index, payload }) => window.__resolveAnalyticsRequest(index, payload), {
      index: requestIndex, payload: buildAllFilteredWordIdAnalytics(exactIds)
    });
    await expect.poll(() => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
    expect(await page.evaluate(() => ({
      mode: window.__llFlashcardLaunches[0].mode,
      ids: window.__llFlashcardLaunches[0].sessionWordIds.slice().sort((a, b) => a - b)
    }))).toEqual({ mode, ids: exactIds });
    await page.locator('#ll-tools-close-flashcard').click();
  });
}

test('an uncounted search launches from exact matching IDs while its table is pending', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 80, olderWords: 42, words: buildProgressWords(1, 30),
    wordsPagination: { enabled: true, total: 80, loaded: 30, limit: 30, offset: 0, next_offset: 30, has_more: true }
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  await page.locator('[data-ll-wordset-progress-search]').fill('unloaded result');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('Loading progress...');
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr.is-selected')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  await expectFlashcardLaunchUiOpen(page);
  const [requestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  expect(await page.evaluate(index => JSON.parse(window.__llAnalyticsRequests[index].request.word_filter), requestIndex)).toEqual({
    summary: '', search: 'unloaded result', category_ids: [], column_filters: {}
  });
  const exactIds = [101, 102, 103, 104, 105, 106];
  await page.evaluate(({ index, payload }) => window.__resolveAnalyticsRequest(index, payload), {
    index: requestIndex, payload: buildAllFilteredWordIdAnalytics(exactIds)
  });
  await expect.poll(() => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llFlashcardLaunches[0].sessionWordIds.slice().sort((a, b) => a - b))).toEqual(exactIds);
  await page.locator('#ll-tools-close-flashcard').click();
});

test('a table refresh failure does not block an Older ID-only launch', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 80, olderWords: 42, words: buildProgressWords(1, 8)
  }));
  await page.locator('[data-ll-wordset-progress-kpi-filter="older"]').click();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(() => window.__rejectAnalyticsRequest(1));
  await expect(page.locator('[data-ll-wordset-progress-status]')).toHaveText('Progress unavailable.');
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('42 selected words');
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [requestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);
  expect(await page.evaluate(index => JSON.parse(window.__llAnalyticsRequests[index].request.word_filter).summary, requestIndex)).toBe('older');
  const exactIds = [101, 102, 103, 104, 105, 106];
  await page.evaluate(({ index, payload }) => window.__resolveAnalyticsRequest(index, payload), {
    index: requestIndex, payload: buildAllFilteredWordIdAnalytics(exactIds)
  });
  await expect.poll(() => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llFlashcardLaunches[0].sessionWordIds.slice().sort((a, b) => a - b))).toEqual(exactIds);
  await page.locator('#ll-tools-close-flashcard').click();
});

test('an empty ID-only result closes an uncounted search launch without stale words', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 80, olderWords: 42, words: buildProgressWords(1, 8)
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  await page.locator('[data-ll-wordset-progress-search]').fill('no exact matches');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('Loading progress...');
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [requestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);
  await page.evaluate(({ index, payload }) => window.__resolveAnalyticsRequest(index, payload), {
    index: requestIndex, payload: buildAllFilteredWordIdAnalytics([])
  });
  await expectFlashcardLaunchUiClosed(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-progress-status]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-status]')).toHaveText('No quiz words are available for this selection.');
  expect(await page.evaluate(() => ({
    launches: window.__llFlashcardLaunches.length,
    plans: window.__llSelectionPlanRequests.length,
    hydratedPages: window.__llFetchWordsRequests.length,
    alerts: window.__llAlerts
  }))).toEqual({ launches: 0, plans: 0, hydratedPages: 0, alerts: [] });
});

test('an authoritative empty search response dismisses its pending launch menu', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 80, words: buildProgressWords(1, 8)
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  await page.locator('[data-ll-wordset-progress-search]').fill('no matching words');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('Loading progress...');
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({ totalWords: 80, words: [] }));
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeHidden();
  await expect(page.getByRole('combobox', { name: 'Select words' })).toBeEnabled();
  expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);
});

test('a failed preset retains its launch scope and an empty filter still allows All', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({ hardWords: 6, words: buildProgressWords(1, 4) }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const select = page.getByRole('combobox', { name: 'Select words' });
  await select.selectOption('hard');
  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(() => window.__rejectAnalyticsRequest(1));
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  await expect(select).toBeEnabled();
  await select.selectOption('starred');
  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(2, payload), buildAnalytics({ words: [] }));
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeHidden();
  await expect(select).toBeEnabled();
  await select.selectOption('all');
  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(4);
});

test('Older preset recovers after its current filter has a background refresh failure', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    words: buildProgressWords(1, 8)
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const select = page.getByRole('combobox', { name: 'Select words' });
  const selectionBar = page.locator('[data-ll-wordset-progress-selection-bar]');
  const olderRows = buildProgressWords(101, 6).map(row => ({ ...row, last_seen_at: '2000-01-01 00:00:00' }));
  await select.selectOption('older');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    olderWords: 6, words: olderRows
  }));
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('6 selected words');
  await page.locator('[data-ll-wordset-progress-selection-clear]').click();
  await expect(selectionBar).toBeHidden();

  await page.evaluate(() => window.jQuery(document).trigger('lltools:progress-updated'));
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
  await page.evaluate(() => window.__rejectAnalyticsRequest(2));
  await expect(page.locator('[data-ll-wordset-progress-status]')).toHaveText('Progress unavailable.');
  await expect(select).toBeEnabled();

  await select.selectOption('older');
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('Loading progress...');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(4);
  expect(await page.evaluate(() => JSON.parse(window.__llAnalyticsRequests[3].request.word_filter).summary)).toBe('older');
  await page.evaluate(payload => window.__resolveAnalyticsRequest(3, payload), buildAnalytics({
    olderWords: 5, words: olderRows.slice(1)
  }));
  await expect(select).toBeEnabled();
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('5 selected words');
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr.is-selected')).toHaveCount(5);
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  await expect(page.locator('[data-ll-wordset-progress-status]')).toBeHidden();
});

test('Retry preserves an Older preset launch menu while refreshing its rows', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    olderWords: 6, words: buildProgressWords(1, 8)
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const select = page.getByRole('combobox', { name: 'Select words' });
  const selectionBar = page.locator('[data-ll-wordset-progress-selection-bar]');
  await select.selectOption('older');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(() => window.__rejectAnalyticsRequest(1));
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="listening"]')).toBeEnabled();
  await expect(select).toBeEnabled();
  const retry = page.locator('[data-ll-wordset-progress-retry]');
  await expect(retry).toBeVisible();
  await retry.click();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
  expect(await page.evaluate(() => JSON.parse(window.__llAnalyticsRequests[2].request.word_filter).summary)).toBe('older');
  await expect(selectionBar).toBeVisible();
  const olderRows = buildProgressWords(101, 6).map(row => ({ ...row, last_seen_at: '2000-01-01 00:00:00' }));
  await page.evaluate(payload => window.__resolveAnalyticsRequest(2, payload), buildAnalytics({
    olderWords: 6, words: olderRows
  }));
  await expect(retry).toBeHidden();
  await expect(select).toBeEnabled();
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('6 selected words');
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr.is-selected')).toHaveCount(6);
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="listening"]')).toBeEnabled();
});

test('mobile autoload events preserve an in-flight Older filter response without a duplicate refresh', async ({ page }) => {
  await mountProgressPage(page);
  await page.setViewportSize({ width: 390, height: 844 });
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 80, words: buildProgressWords(1, 30),
    wordsPagination: { enabled: true, total: 80, loaded: 30, limit: 30, offset: 0, next_offset: 30, has_more: true }
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const select = page.getByRole('combobox', { name: 'Select words' });
  await select.selectOption('older');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await expect(select).toBeEnabled();
  await page.evaluate(() => {
    const wrap = document.querySelector('.ll-wordset-progress-table-wrap');
    wrap.scrollTop = wrap.scrollHeight;
    wrap.dispatchEvent(new Event('scroll'));
    window.dispatchEvent(new Event('resize'));
    window.dispatchEvent(new Event('scroll'));
  });
  // Allow the 80ms autoload debounce to run while the filter response is held.
  await page.waitForTimeout(180);
  const olderRows = buildProgressWords(101, 6).map(row => ({ ...row, last_seen_at: '2000-01-01 00:00:00' }));
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    totalWords: 80, olderWords: 6, words: olderRows
  }));
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('6 selected words');
  await expect(select).toBeEnabled();
  // A queued trailing refresh would start after 80ms and discard this response.
  await page.waitForTimeout(180);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await expect(page.locator('[data-ll-wordset-progress-status]')).toBeHidden();
});

test('turning Older off during its request never applies the stale filtered response', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  const initial = buildAnalytics({ olderWords: 6, words: buildProgressWords(1, 8) });
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), initial);
  const olderPill = page.locator('[data-ll-wordset-progress-kpi-filter="older"]');
  await olderPill.click();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await expect(olderPill).toHaveAttribute('aria-pressed', 'true');
  await olderPill.click();
  await expect(olderPill).toHaveAttribute('aria-pressed', 'false');
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeHidden();
  await page.evaluate(() => {
    window.__staleOlderResponseRendered = false;
    const body = document.querySelector('[data-ll-wordset-progress-words-body]');
    window.__olderResponseObserver = new MutationObserver(() => {
      if (body.querySelector('tr[data-word-id="101"]')) {
        window.__staleOlderResponseRendered = true;
      }
    });
    window.__olderResponseObserver.observe(body, { childList: true, subtree: true });
  });
  const olderRows = buildProgressWords(101, 6).map(row => ({ ...row, last_seen_at: '2000-01-01 00:00:00' }));
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    olderWords: 6, words: olderRows
  }));
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
  expect(await page.evaluate(() => window.__llAnalyticsRequests[2].request.word_filter || '')).toBe('');
  await page.evaluate(payload => window.__resolveAnalyticsRequest(2, payload), initial);
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr[data-word-id]')).toHaveCount(8);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeHidden();
  await expect(page.getByRole('combobox', { name: 'Select words' })).toBeEnabled();
  await expect(olderPill).toHaveAttribute('aria-pressed', 'false');
  expect(await page.evaluate(() => {
    window.__olderResponseObserver.disconnect();
    return window.__staleOlderResponseRendered;
  })).toBe(false);
});

test('Older pill and search filters show the launch menu while clearing selection keeps it dismissed', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    olderWords: 6, words: buildProgressWords(1, 8)
  }));
  const selectionBar = page.locator('[data-ll-wordset-progress-selection-bar]');
  const olderRows = buildProgressWords(101, 6).map(row => ({ ...row, last_seen_at: '2000-01-01 00:00:00' }));
  await page.locator('[data-ll-wordset-progress-kpi-filter="older"]').click();
  await expect(page.getByRole('tab', { name: 'Words' })).toHaveAttribute('aria-selected', 'true');
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('6 selected words');
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    olderWords: 6, words: olderRows
  }));
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('6 selected words');
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  await page.locator('[data-ll-wordset-progress-selection-clear]').click();
  await expect(selectionBar).toBeHidden();
  await page.getByRole('tab', { name: 'Categories' }).click();
  await page.getByRole('tab', { name: 'Words' }).click();
  await expect(selectionBar).toBeHidden();

  await page.locator('[data-ll-wordset-progress-search]').fill('Progress Word 102');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('Loading progress...');
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  expect(await page.evaluate(() => JSON.parse(window.__llAnalyticsRequests[2].request.word_filter).search)).toBe('Progress Word 102');
  await page.evaluate(payload => window.__resolveAnalyticsRequest(2, payload), buildAnalytics({
    olderWords: 6, words: olderRows.slice(1, 2)
  }));
  await expect(selectionBar).toBeVisible();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('1 selected words');
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr.is-selected')).toHaveCount(1);
});

for (const filter of ['new', 'starred', 'hard']) {
  test(`progress ${filter} pill launches practice before initial analytics finishes`, async ({ page }) => {
    await mountProgressPage(page, { config: { summaryCountsDeferred: true } });
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
    const pill = page.locator(`[data-ll-wordset-progress-kpi-filter="${filter}"]`);
    await expect(pill).toBeEnabled();
    await expect(pill.locator('.ll-wordset-progress-kpi-value')).toHaveText('');
    await pill.click();
    await expect(pill).toHaveAttribute('aria-pressed', 'true');
    const practice = page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]');
    await expect(practice).toBeEnabled();
    await practice.click();
    await expectFlashcardLaunchUiOpen(page);
    const [index] = await waitForAllFilteredLaunchRequestCount(page, 1);
    expect(await page.evaluate((i) => JSON.parse(window.__llAnalyticsRequests[i].request.word_filter).summary, index)).toBe(filter);
    const ids = [101, 102, 103, 104, 105];
    await page.evaluate(({ index, payload }) => window.__resolveAnalyticsRequest(index, payload), {
      index, payload: buildAllFilteredWordIdAnalytics(ids)
    });
    await expect.poll(() => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
    expect(await page.evaluate(() => ({
      analytics: window.__llAnalyticsRequests[0].deferred.state(),
      mode: window.__llFlashcardLaunches[0].mode,
      ids: window.__llFlashcardLaunches[0].sessionWordIds.slice().sort((a, b) => a - b)
    }))).toEqual({ analytics: 'pending', mode: 'practice', ids });
    // A late failed chart/table request must not cancel the active activity.
    await page.evaluate(() => window.__rejectAnalyticsRequest(0));
    await expectFlashcardLaunchUiOpen(page);
    expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  });
}

test('progress Select can choose a group before initial counts arrive', async ({ page }) => {
  await mountProgressPage(page, { config: { summaryCountsDeferred: true } });
  await page.getByRole('tab', { name: 'Words' }).click();
  const select = page.locator('[data-ll-wordset-progress-select-all]');
  await expect(select).toBeEnabled();
  await select.selectOption('older');
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();
  await expect(page.locator('[data-ll-wordset-progress-kpi-filter="older"]')).toHaveAttribute('aria-pressed', 'true');
  expect(await page.evaluate(() => window.__llAnalyticsRequests[0].deferred.state())).toBe('pending');
});

test('progress summary counts stay blank while initial analytics loads', async ({ page }) => {
  await mountProgressPage(page, {
    config: {
      summaryCountsDeferred: true
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  const summary = page.locator('[data-ll-wordset-progress-summary]');
  await expect(summary).toHaveClass(/is-loading/);
  await expect(summary).toHaveAttribute('aria-busy', 'true');
  await expect(page.locator('.ll-wordset-progress-kpi')).toHaveCount(6);
  await expect(page.locator('.ll-wordset-progress-kpi.is-loading')).toHaveCount(6);
  await expect(page.locator('.ll-wordset-progress-kpi-value')).toHaveText(['', '', '', '', '', '']);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: 20,
    masteredWords: 3,
    studiedWords: 9,
    newWords: 11,
    hardWords: 2,
    starredWords: 4,
    words: buildProgressWords(1, 20),
    wordsPagination: {
      enabled: false,
      total: 20,
      offset: 0,
      limit: 0,
      loaded: 20,
      next_offset: null,
      has_more: false
    }
  }));

  await expect(summary).not.toHaveClass(/is-loading/);
  await expect(summary).toHaveAttribute('aria-busy', 'false');
  await expect(page.locator('.ll-wordset-progress-kpi.is-loading')).toHaveCount(0);
  await expect(page.locator('.ll-wordset-progress-kpi-value')).toHaveText(['3', '6', '11', '4', '2', '0']);
});

test('acknowledged progress refreshes stay single-flight and coalesce before an activity closes', async ({ page }) => {
  await mountProgressPage(page);

  const readAnalyticsRequestState = () => page.evaluate(() => ({
    total: Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0,
    pending: Array.isArray(window.__llAnalyticsRequests)
      ? window.__llAnalyticsRequests.filter((entry) => entry.deferred && entry.deferred.state() === 'pending').length
      : 0
  }));

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: 20,
    masteredWords: 2,
    studiedWords: 7,
    newWords: 13
  }));
  await expect(page.locator('.ll-wordset-progress-kpi-value')).toHaveText(['2', '5', '13', '0', '0', '0']);

  await page.evaluate(() => {
    document.body.classList.add('ll-tools-flashcard-open');
    window.jQuery(document).trigger('lltools:flashcard-opened', [{ mode: 'practice' }]);
    window.jQuery(document).trigger('lltools:progress-updated', [{
      stats: { received: 1, processed: 1 }
    }]);
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);
  await expect(page.locator('body')).toHaveClass(/ll-tools-flashcard-open/);

  for (let update = 0; update < 3; update += 1) {
    await page.evaluate((received) => {
      window.jQuery(document).trigger('lltools:progress-updated', [{
        stats: { received, processed: received }
      }]);
    }, update + 2);
    await page.waitForTimeout(350);
    expect(await readAnalyticsRequestState()).toEqual({ total: 2, pending: 1 });
  }

  await page.evaluate((payload) => {
    window.__staleAnalyticsRendered = false;
    const summary = document.querySelector('[data-ll-wordset-progress-summary]');
    window.__staleAnalyticsObserver = new MutationObserver(() => {
      const values = Array.from(document.querySelectorAll('.ll-wordset-progress-kpi-value'))
        .map((node) => String(node.textContent || '').trim());
      if (values[0] === '4' || values[1] === '6' || values[2] === '10') {
        window.__staleAnalyticsRendered = true;
      }
    });
    window.__staleAnalyticsObserver.observe(summary, { childList: true, subtree: true, characterData: true });
    window.__resolveAnalyticsRequest(1, payload);
    document.querySelector('[data-ll-wordset-progress-retry]').click();
  }, buildAnalytics({
    totalWords: 20,
    masteredWords: 4,
    studiedWords: 10,
    newWords: 10
  }));

  await expect.poll(readAnalyticsRequestState).toEqual({ total: 3, pending: 1 });
  expect(await page.evaluate(() => window.__staleAnalyticsRendered)).toBe(false);
  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(2, payload);
  }, buildAnalytics({
    totalWords: 20,
    masteredWords: 6,
    studiedWords: 13,
    newWords: 7
  }));

  await expect(page.locator('.ll-wordset-progress-kpi-value')).toHaveText(['6', '7', '7', '0', '0', '0']);
  await page.waitForTimeout(350);
  expect(await page.evaluate(() => {
    if (window.__staleAnalyticsObserver) {
      window.__staleAnalyticsObserver.disconnect();
    }
    return window.__staleAnalyticsRendered;
  })).toBe(false);
  expect(await readAnalyticsRequestState()).toEqual({ total: 3, pending: 0 });
  await expect(page.locator('body')).toHaveClass(/ll-tools-flashcard-open/);
});

test('a queued analytics failure clears the active word-filter loading state', async ({ page }) => {
  await mountProgressPage(page, {
    config: {
      progressAnalyticsRequestTimeoutMs: 1500
    }
  });

  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate((payload) => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 20,
    words: buildProgressWords(1, 20)
  }));

  await page.getByRole('tab', { name: 'Words' }).click();
  await page.locator('[data-ll-wordset-progress-search]').fill('queued filter');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await expect.poll(() => page.locator('[data-ll-wordset-progress-search-loading]').evaluate((node) => node.hidden)).toBe(false);

  await page.evaluate((payload) => {
    document.body.classList.add('ll-tools-flashcard-open');
    window.jQuery(document).trigger('lltools:flashcard-opened', [{ mode: 'practice' }]);
    window.jQuery(document).trigger('lltools:progress-updated', [{
      stats: { received: 1, processed: 1 }
    }]);
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({ totalWords: 1, words: buildProgressWords(1, 1) }));
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
  await expect(page.locator('[data-ll-wordset-progress-status]')).toBeHidden();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests[2].aborted)).toBe(true);

  await expect.poll(() => page.locator('[data-ll-wordset-progress-search-loading]').evaluate((node) => node.hidden)).toBe(true);
  await expect(page.locator('[data-ll-wordset-progress-words-body]')).not.toHaveAttribute('aria-busy', 'true');
  await expect(page.locator('[data-ll-wordset-progress-retry]')).toBeVisible();

  await page.locator('[data-ll-wordset-progress-retry]').click();
  expect(await page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
  await page.evaluate(() => {
    document.body.classList.remove('ll-tools-flashcard-open');
    window.jQuery(document).trigger('lltools:flashcard-closed');
  });
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(4);
  await page.evaluate((payload) => window.__resolveAnalyticsRequest(3, payload), buildAnalytics({
    totalWords: 1,
    words: buildProgressWords(1, 1)
  }));
  await expect(page.locator('[data-ll-wordset-progress-status]')).toBeHidden();
});

test('progress graph and tables preview their loaded shape while initial analytics loads', async ({ page }) => {
  await mountProgressPage(page, {
    config: {
      summaryCountsDeferred: true
    }
  });
  await page.addStyleTag({ path: wordsetCssPath });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  const graph = page.locator('[data-ll-wordset-progress-graph]');
  const graphLoadingBars = page.locator('[data-ll-wordset-progress-graph-loading-bar]');
  const categoryLoadingRows = page.locator('[data-ll-wordset-progress-loading-kind="categories"]');
  await expect(graph).toHaveClass(/is-loading/);
  await expect(graph).toHaveAttribute('aria-busy', 'true');
  await expect(graphLoadingBars).toHaveCount(14);
  await expect(categoryLoadingRows).toHaveCount(5);
  await expect(categoryLoadingRows.first()).toHaveAttribute('aria-hidden', 'true');
  await expect(page.locator('[data-ll-wordset-progress-categories-body]')).toHaveAttribute('aria-busy', 'true');
  await expect(graph).not.toContainText('No activity yet.');
  await expect(page.locator('[data-ll-wordset-progress-categories-body]')).not.toContainText('No data yet.');
  await expect(categoryLoadingRows.locator('a, button, img')).toHaveCount(0);

  const distinctBarHeights = await graphLoadingBars.evaluateAll((bars) => {
    return Array.from(new Set(bars.map((bar) => bar.style.getPropertyValue('--ll-progress-skeleton-height'))));
  });
  expect(distinctBarHeights.length).toBeGreaterThanOrEqual(3);
  expect(await page.locator('.ll-wordset-progress-skeleton').first().evaluate((element) => {
    return window.getComputedStyle(element).animationName;
  })).toContain('ll-wordset-skeleton-shimmer');

  await page.emulateMedia({ reducedMotion: 'reduce' });
  await expect.poll(async () => {
    return page.locator('.ll-wordset-progress-skeleton').first().evaluate((element) => {
      return window.getComputedStyle(element).animationName;
    });
  }).toBe('none');

  await page.setViewportSize({ width: 390, height: 844 });
  await page.getByRole('tab', { name: 'Words' }).click();
  const wordLoadingRows = page.locator('[data-ll-wordset-progress-loading-kind="words"]');
  await expect(wordLoadingRows).toHaveCount(5);
  await expect(wordLoadingRows.first()).toHaveAttribute('aria-hidden', 'true');
  await expect(page.locator('[data-ll-wordset-progress-words-body]')).toHaveAttribute('aria-busy', 'true');
  await expect(wordLoadingRows.locator('.ll-wordset-progress-skeleton--word-thumb')).toHaveCount(5);
  await expect(wordLoadingRows.locator('a, button, img')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-words-body]')).not.toContainText('No data yet.');
  const mobileSkeletonGeometry = await wordLoadingRows.evaluateAll((rows) => {
    const fitsInside = (outer, inner) => {
      const outerRect = outer.getBoundingClientRect();
      const innerRect = inner.getBoundingClientRect();
      return innerRect.left >= outerRect.left - 1
        && innerRect.right <= outerRect.right + 1
        && inner.scrollWidth <= inner.clientWidth + 1;
    };
    return {
      pageFits: document.documentElement.scrollWidth <= window.innerWidth,
      wordCellsFit: rows.every((row) => fitsInside(
        row.cells[1],
        row.cells[1].querySelector('.ll-wordset-progress-skeleton-word')
      )),
      statusCellsFit: rows.every((row) => fitsInside(
        row.cells[4],
        row.cells[4].querySelector('.ll-wordset-progress-skeleton-pill--status')
      ))
    };
  });
  expect(mobileSkeletonGeometry).toEqual({
    pageFits: true,
    wordCellsFit: true,
    statusCellsFit: true
  });

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: 3,
    masteredWords: 1,
    studiedWords: 2,
    newWords: 1,
    words: buildProgressWords(1, 3),
    dailyActivity: {
      days: [
        { date: '2026-03-09', rounds: 2, unique_words: 5 },
        { date: '2026-03-10', rounds: 4, unique_words: 8 }
      ],
      max_rounds: 4,
      window_days: 2
    }
  }));

  await expect(page.locator('[data-ll-wordset-progress-loading-row]')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-graph-loading]')).toHaveCount(0);
  await expect(graph).not.toHaveClass(/is-loading/);
  await expect(graph).not.toHaveAttribute('aria-busy', 'true');
  await expect(page.locator('.ll-wordset-progress-day')).toHaveCount(2);
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr')).toHaveCount(3);
  await expect(page.locator('[data-ll-wordset-progress-categories-body]')).not.toHaveAttribute('aria-busy', 'true');
});

test('progress empty messages appear only after an authoritative empty response', async ({ page }) => {
  await mountProgressPage(page, {
    config: {
      summaryCountsDeferred: true
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  const emptyAnalytics = buildAnalytics({
    totalWords: 0,
    studiedWords: 0,
    newWords: 0,
    words: []
  });
  emptyAnalytics.categories = [];
  emptyAnalytics.daily_activity = {
    days: [],
    max_rounds: 0,
    window_days: 14
  };

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, emptyAnalytics);

  await expect(page.locator('[data-ll-wordset-progress-loading-row]')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-graph-loading]')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-graph]')).toHaveText('No activity yet.');
  await expect(page.locator('[data-ll-wordset-progress-categories-body]')).toHaveText('No data yet.');

  await page.getByRole('tab', { name: 'Words' }).click();
  await expect(page.locator('[data-ll-wordset-progress-words-body]')).toHaveText('No data yet.');
  await expect(page.locator('[data-ll-wordset-progress-words-body]')).not.toHaveAttribute('aria-busy', 'true');
  await page.evaluate(() => {
    [
      document.querySelector('[data-ll-wordset-progress-graph] > *'),
      document.querySelector('[data-ll-wordset-progress-categories-body] > tr'),
      document.querySelector('[data-ll-wordset-progress-words-body] > tr')
    ].forEach((element) => element.setAttribute('data-ll-test-preserve-on-refresh-error', ''));
  });

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:progress-updated');
  });
  await expect.poll(async () => {
    return page.evaluate(() => window.__llAnalyticsRequests.length);
  }).toBe(2);
  await page.evaluate(() => {
    window.__rejectAnalyticsRequest(1);
  });

  await expect(page.locator('[data-ll-wordset-progress-loading-row]')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-graph]')).toHaveText('No activity yet.');
  await expect(page.locator('[data-ll-wordset-progress-categories-body]')).toHaveText('No data yet.');
  await expect(page.locator('[data-ll-wordset-progress-words-body]')).toHaveText('No data yet.');
  await expect(page.locator('[data-ll-test-preserve-on-refresh-error]')).toHaveCount(3);
  await expect(page.locator('[data-ll-wordset-progress-status]')).toHaveText('Progress unavailable.');
});

test('progress tabs expose relationships and support roving keyboard navigation', async ({ page }) => {
  await mountProgressPage(page);

  const categoriesTab = page.getByRole('tab', {name: 'Categories'});
  const wordsTab = page.getByRole('tab', {name: 'Words'});
  const categoriesPanel = page.locator('#ll-wordset-progress-panel-categories');
  const wordsPanel = page.locator('#ll-wordset-progress-panel-words');

  await expect(categoriesPanel).toHaveAttribute('role', 'tabpanel');
  await expect(wordsPanel).toHaveAttribute('role', 'tabpanel');
  await expect(categoriesTab).toHaveAttribute('aria-controls', 'll-wordset-progress-panel-categories');
  await expect(wordsTab).toHaveAttribute('aria-controls', 'll-wordset-progress-panel-words');
  await expect(categoriesPanel).toHaveAttribute('aria-labelledby', 'll-wordset-progress-tab-categories');
  await expect(wordsPanel).toHaveAttribute('aria-labelledby', 'll-wordset-progress-tab-words');
  await expect(categoriesTab).toHaveAttribute('tabindex', '0');
  await expect(wordsTab).toHaveAttribute('tabindex', '-1');

  await categoriesTab.focus();
  await page.keyboard.press('ArrowRight');
  await expect(wordsTab).toBeFocused();
  await expect(wordsTab).toHaveAttribute('aria-selected', 'true');
  await expect(categoriesTab).toHaveAttribute('tabindex', '-1');
  await expect(wordsPanel).toBeVisible();
  await expect(categoriesPanel).toBeHidden();

  await page.keyboard.press('Home');
  await expect(categoriesTab).toBeFocused();
  await expect(categoriesTab).toHaveAttribute('aria-selected', 'true');
  await page.keyboard.press('End');
  await expect(wordsTab).toBeFocused();
  await page.keyboard.press('ArrowLeft');
  await expect(categoriesTab).toBeFocused();
});

test('progress analytics failure settles skeletons without claiming the data is empty', async ({ page }) => {
  await mountProgressPage(page, {
    config: {
      summaryCountsDeferred: true
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.getByRole('tab', { name: 'Words' }).click();
  await expect(page.locator('[data-ll-wordset-progress-loading-row]')).toHaveCount(10);
  await page.evaluate(() => {
    window.__rejectAnalyticsRequest(0);
  });

  await expect(page.locator('[data-ll-wordset-progress-loading-row]')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-graph-loading]')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-progress-graph]')).toBeEmpty();
  await expect(page.locator('[data-ll-wordset-progress-categories-body]')).toBeEmpty();
  await expect(page.locator('[data-ll-wordset-progress-words-body]')).toBeEmpty();
  await expect(page.locator('[data-ll-wordset-progress-root]')).not.toContainText('No activity yet.');
  await expect(page.locator('[data-ll-wordset-progress-root]')).not.toContainText('No data yet.');
  await expect(page.locator('[data-ll-wordset-progress-status]')).toHaveClass(/is-error/);
  await expect(page.locator('[data-ll-wordset-progress-status]')).toHaveText('Progress unavailable.');
  await expect(page.locator('[aria-busy="true"]')).toHaveCount(0);

  const retry = page.getByRole('button', {name: 'Retry'});
  await expect(retry).toBeVisible();
  await retry.click();
  await expect(retry).toBeHidden();
  await expect(page.locator('[data-ll-wordset-progress-status]')).toHaveText('Loading progress...');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({
    totalWords: 20,
    masteredWords: 2,
    studiedWords: 5,
    newWords: 15
  }));
  await expect(page.locator('.ll-wordset-progress-kpi-value')).toHaveText(['2', '3', '15', '0', '0', '0']);
  await expect(retry).toBeHidden();
});

test('progress words load in bounded pages', async ({ page }) => {
  await mountProgressPage(page);

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await expect.poll(async () => {
    return page.evaluate(() => {
      const request = Array.isArray(window.__llAnalyticsRequests) && window.__llAnalyticsRequests[0]
        ? window.__llAnalyticsRequests[0].request
        : {};
      return {
        includeWords: String(request.include_words ?? ''),
        wordLimit: String(request.word_limit ?? ''),
        wordOffset: String(request.word_offset ?? '')
      };
    });
  }).toEqual({ includeWords: '1', wordLimit: '30', wordOffset: '0' });

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: 45,
    studiedWords: 12,
    newWords: 33,
    words: buildProgressWords(1, 30),
    wordsPagination: {
      enabled: true,
      total: 45,
      offset: 0,
      limit: 30,
      loaded: 30,
      next_offset: 30,
      has_more: true
    }
  }));

  await page.getByRole('tab', { name: 'Words' }).click();

  await expect(page.locator('[data-ll-wordset-progress-words-body] tr')).toHaveCount(30);
  await expect(page.locator('[data-ll-wordset-progress-words-loaded]')).toHaveText('Showing 30 of 45 words');
  await expect(page.locator('[data-ll-wordset-progress-words-load-more]')).toBeVisible();

  await page.locator('[data-ll-wordset-progress-words-load-more]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await expect.poll(async () => {
    return page.evaluate(() => {
      const request = Array.isArray(window.__llAnalyticsRequests) && window.__llAnalyticsRequests[1]
        ? window.__llAnalyticsRequests[1].request
        : {};
      return {
        includeWords: String(request.include_words ?? ''),
        wordLimit: String(request.word_limit ?? ''),
        wordOffset: String(request.word_offset ?? '')
      };
    });
  }).toEqual({ includeWords: '1', wordLimit: '30', wordOffset: '30' });

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({
    totalWords: 45,
    studiedWords: 12,
    newWords: 33,
    words: buildProgressWords(31, 15),
    wordsPagination: {
      enabled: true,
      total: 45,
      offset: 30,
      limit: 30,
      loaded: 45,
      next_offset: null,
      has_more: false
    }
  }));

  await expect(page.locator('[data-ll-wordset-progress-words-body] tr')).toHaveCount(45);
  await expect(page.locator('[data-ll-wordset-progress-words-loaded]')).toHaveText('Showing 45 of 45 words');
  await expect(page.locator('[data-ll-wordset-progress-words-load-more]')).toBeHidden();
});

for (const viewport of [
  { name: 'desktop', width: 1280, height: 720 },
  { name: 'mobile', width: 390, height: 844 }
]) {
  test(`${viewport.name} progress autoload preserves existing rows and document scroll across pages`, async ({ page }) => {
    await mountProgressPage(page);
    await page.setViewportSize({ width: viewport.width, height: viewport.height });
    await page.addStyleTag({ path: wordsetCssPath });
    // Production scrolls the document; the basic fixture's 40px scroller would
    // conceal a table collapse and the browser's resulting scroll clamp.
    await page.evaluate(() => {
      document.querySelector('.ll-wordset-progress-table-wrap').removeAttribute('style');
    });
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
    await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
      totalWords: 90,
      words: buildProgressWords(1, 30),
      wordsPagination: { enabled: true, total: 90, offset: 0, limit: 30, loaded: 30, next_offset: 30, has_more: true }
    }));
    await page.getByRole('tab', { name: 'Words' }).click();
    const body = page.locator('[data-ll-wordset-progress-words-body]');
    await expect(body.locator('tr')).toHaveCount(30);
    await expect(body).not.toHaveAttribute('aria-busy', 'true');

    for (let pageIndex = 1; pageIndex <= 2; pageIndex += 1) {
      await page.evaluate(() => {
        window.scrollTo(0, document.documentElement.scrollHeight);
        window.dispatchEvent(new Event('scroll'));
      });
      await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(pageIndex + 1);
      const before = await page.evaluate(() => {
        const bodyElement = document.querySelector('[data-ll-wordset-progress-words-body]');
        window.__pagingOriginalRows = Array.from(bodyElement.children);
        window.__pagingRemovedRows = [];
        window.__pagingObserver = new MutationObserver(records => {
          records.forEach(record => record.removedNodes.forEach(node => {
            if (window.__pagingOriginalRows.includes(node)) {
              window.__pagingRemovedRows.push(node.getAttribute('data-word-id'));
            }
          }));
        });
        window.__pagingObserver.observe(bodyElement, { childList: true });
        // A busy browser can postpone later render chunks. Rows already shown
        // must remain present even while that continuation is waiting.
        window.requestIdleCallback = callback => window.setTimeout(() => callback({ didTimeout: false, timeRemaining: () => 1 }), 60);
        window.cancelIdleCallback = id => window.clearTimeout(id);
        return { scrollY: window.scrollY, height: document.documentElement.scrollHeight };
      });
      expect(before.scrollY).toBeGreaterThan(viewport.height / 2);
      const loaded = (pageIndex + 1) * 30;
      const immediate = await page.evaluate(({ index, payload }) => {
        window.__resolveAnalyticsRequest(index, payload);
        return {
          scrollY: window.scrollY,
          height: document.documentElement.scrollHeight,
          retained: window.__pagingOriginalRows.every(row => row.isConnected)
        };
      }, {
        index: pageIndex,
        payload: buildAnalytics({
          totalWords: 90,
          words: buildProgressWords(pageIndex * 30 + 1, 30),
          wordsPagination: {
            enabled: true, total: 90, offset: pageIndex * 30, limit: 30,
            loaded, next_offset: loaded < 90 ? loaded : null, has_more: loaded < 90
          }
        })
      });
      expect(immediate.retained).toBe(true);
      expect(immediate.height).toBeGreaterThanOrEqual(before.height);
      expect(Math.abs(immediate.scrollY - before.scrollY)).toBeLessThanOrEqual(2);
      await expect(body.locator('tr')).toHaveCount(loaded);
      await expect(body).not.toHaveAttribute('aria-busy', 'true');
      const after = await page.evaluate(() => {
        window.__pagingObserver.disconnect();
        return {
          scrollY: window.scrollY,
          removed: window.__pagingRemovedRows,
          retained: window.__pagingOriginalRows.every(row => row.isConnected)
        };
      });
      expect(after.removed).toEqual([]);
      expect(after.retained).toBe(true);
      expect(Math.abs(after.scrollY - before.scrollY)).toBeLessThanOrEqual(2);
      await expect.poll(() => body.locator('tr').evaluateAll(rows => new Set(rows.map(row => row.getAttribute('data-word-id'))).size)).toBe(loaded);
    }
    await expect(page.locator('[data-ll-wordset-progress-words-loaded]')).toHaveText('Showing 90 of 90 words');
  });
}

test('sorted progress paging inserts new rows in order while preserving the visible word', async ({ page }) => {
  await mountProgressPage(page);
  await page.addStyleTag({ path: wordsetCssPath });
  await page.evaluate(() => {
    document.querySelector('.ll-wordset-progress-table-wrap').removeAttribute('style');
    const sortButton = document.createElement('button');
    sortButton.type = 'button';
    sortButton.setAttribute('data-ll-wordset-progress-sort', 'word');
    sortButton.textContent = 'Sort words';
    document.querySelector('[data-ll-wordset-progress-panel="words"]').prepend(sortButton);
  });
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 60,
    words: buildProgressWords(1, 30).reverse().map(row => ({ ...row, title: `Middle ${String(row.id).padStart(3, '0')}` })),
    wordsPagination: { enabled: true, total: 60, offset: 0, limit: 30, loaded: 30, next_offset: 30, has_more: true }
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const body = page.locator('[data-ll-wordset-progress-words-body]');
  await expect(body.locator('tr')).toHaveCount(30);
  await page.getByRole('button', { name: 'Sort words', exact: true }).click();
  await expect(body.locator('tr').first()).toHaveAttribute('data-word-id', '1');
  await expect(body.locator('tr')).toHaveCount(30);
  await expect(body).not.toHaveAttribute('aria-busy', 'true');
  await page.evaluate(() => {
    window.scrollTo(0, document.documentElement.scrollHeight);
    window.dispatchEvent(new Event('scroll'));
  });
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  const before = await page.evaluate(() => {
    window.__pagingOriginalRows = Array.from(document.querySelector('[data-ll-wordset-progress-words-body]').children);
    window.__pagingAnchor = window.__pagingOriginalRows.find(row => {
      const rect = row.getBoundingClientRect();
      return rect.top >= 0 && rect.bottom <= window.innerHeight;
    });
    return { id: window.__pagingAnchor.getAttribute('data-word-id'), top: window.__pagingAnchor.getBoundingClientRect().top, scrollY: window.scrollY, height: document.documentElement.scrollHeight };
  });
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    totalWords: 60,
    words: buildProgressWords(31, 30).map(row => ({ ...row, title: `Ahead ${String(row.id).padStart(3, '0')}` })),
    wordsPagination: { enabled: true, total: 60, offset: 30, limit: 30, loaded: 60, next_offset: null, has_more: false }
  }));
  await expect(body.locator('tr')).toHaveCount(60);
  await expect(body).not.toHaveAttribute('aria-busy', 'true');
  const after = await page.evaluate(() => ({
    retained: window.__pagingOriginalRows.every(row => row.isConnected),
    anchorId: window.__pagingAnchor.getAttribute('data-word-id'),
    top: window.__pagingAnchor.getBoundingClientRect().top,
    scrollY: window.scrollY,
    height: document.documentElement.scrollHeight,
    ids: Array.from(document.querySelector('[data-ll-wordset-progress-words-body]').children, row => Number(row.getAttribute('data-word-id')))
  }));
  expect(after.retained).toBe(true);
  expect(after.anchorId).toBe(before.id);
  expect(Math.abs(after.top - before.top), JSON.stringify({ before, after: { top: after.top, scrollY: after.scrollY, height: after.height } })).toBeLessThanOrEqual(2);
  expect(after.scrollY).toBeGreaterThan(before.scrollY);
  expect(after.ids).toEqual([...Array.from({ length: 30 }, (_unused, index) => index + 31), ...Array.from({ length: 30 }, (_unused, index) => index + 1)]);
});

test('desktop progress paging keeps existing column widths when new labels are long', async ({ page }) => {
  await mountProgressPage(page);
  await page.addStyleTag({ path: wordsetCssPath });
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 60,
    words: buildProgressWords(1, 30),
    wordsPagination: { enabled: true, total: 60, offset: 0, limit: 30, loaded: 30, next_offset: 30, has_more: true }
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const body = page.locator('[data-ll-wordset-progress-words-body]');
  await expect(body.locator('tr')).toHaveCount(30);
  const before = await body.locator('tr').first().locator('td').evaluateAll(cells => cells.map(cell => cell.getBoundingClientRect().width));
  await page.locator('[data-ll-wordset-progress-words-load-more]').click();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    totalWords: 60,
    words: buildProgressWords(31, 30).map(row => ({
      ...row,
      title: 'A substantially longer vocabulary expression with several descriptive words',
      translation: 'A substantially longer translation containing extra explanatory wording',
      category_label: 'Extraordinarilylongcategorylabel with more category words',
      category_labels: ['Extraordinarilylongcategorylabel with more category words']
    })),
    wordsPagination: { enabled: true, total: 60, offset: 30, limit: 30, loaded: 60, next_offset: null, has_more: false }
  }));
  await expect(body.locator('tr')).toHaveCount(60);
  const after = await body.locator('tr').first().locator('td').evaluateAll(cells => cells.map(cell => cell.getBoundingClientRect().width));
  expect(after).toHaveLength(before.length);
  after.forEach((width, index) => expect(Math.abs(width - before[index]), `Column ${index + 1} changed from ${before[index]} to ${width}`).toBeLessThanOrEqual(1));
});

for (const change of ['sort', 'search']) {
  test(`progress paging response respects a ${change} change before its deferred render`, async ({ page }) => {
    await mountProgressPage(page);
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
    await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
      totalWords: 60,
      words: buildProgressWords(1, 30).reverse().map(row => ({ ...row, title: `Word ${String(row.id).padStart(3, '0')}` })),
      wordsPagination: { enabled: true, total: 60, offset: 0, limit: 30, loaded: 30, next_offset: 30, has_more: true }
    }));
    await page.getByRole('tab', { name: 'Words' }).click();
    const body = page.locator('[data-ll-wordset-progress-words-body]');
    await expect(body.locator('tr')).toHaveCount(30);
    await page.locator('[data-ll-wordset-progress-words-load-more]').click();
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
    await page.evaluate(({ change, payload }) => {
      if (change === 'sort') {
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('data-ll-wordset-progress-sort', 'word');
        document.querySelector('[data-ll-wordset-progress-panel="words"]').appendChild(button);
        button.click();
      } else {
        const search = document.querySelector('[data-ll-wordset-progress-search]');
        search.value = 'Needle';
        search.dispatchEvent(new Event('input', { bubbles: true }));
      }
      // Resolve in the same browser task, before the sort's zero-delay render
      // or search's debounced analytics refresh has had a chance to run.
      window.__resolveAnalyticsRequest(1, payload);
    }, {
      change,
      payload: buildAnalytics({
        totalWords: 60,
        words: buildProgressWords(31, 30).map(row => ({ ...row, title: `Word ${String(row.id).padStart(3, '0')}` })),
        wordsPagination: { enabled: true, total: 60, offset: 30, limit: 30, loaded: 60, next_offset: null, has_more: false }
      })
    });
    if (change === 'sort') {
      await expect(body.locator('tr')).toHaveCount(60);
      await expect.poll(() => body.locator('tr').evaluateAll(rows => rows.map(row => Number(row.getAttribute('data-word-id')))))
        .toEqual(Array.from({ length: 60 }, (_unused, index) => index + 1));
    } else {
      await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
      expect(await page.evaluate(() => JSON.parse(window.__llAnalyticsRequests[2].request.word_filter).search)).toBe('Needle');
      await page.evaluate(payload => window.__resolveAnalyticsRequest(2, payload), buildAnalytics({
        totalWords: 60,
        words: buildProgressWords(101, 1).map(row => ({ ...row, title: 'Needle' })),
        wordsPagination: { enabled: true, filtered: true, total: 1, offset: 0, limit: 30, loaded: 1, next_offset: null, has_more: false }
      }));
      await expect(body.locator('tr')).toHaveCount(1);
      await expect(body.locator('tr').first()).toHaveAttribute('data-word-id', '101');
    }
  });
}

test('progress paging reveals a part-of-speech column first encountered on a later page', async ({ page }) => {
  await mountProgressPage(page);
  await page.addStyleTag({ path: wordsetCssPath });
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 60,
    words: buildProgressWords(1, 30),
    wordsPagination: { enabled: true, total: 60, offset: 0, limit: 30, loaded: 30, next_offset: 30, has_more: true }
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const body = page.locator('[data-ll-wordset-progress-words-body]');
  const root = page.locator('[data-ll-wordset-progress-root]');
  await expect(body.locator('tr')).toHaveCount(30);
  await expect(root).not.toHaveClass(/has-part-of-speech/);
  await page.locator('[data-ll-wordset-progress-words-load-more]').click();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({
    totalWords: 60,
    words: buildProgressWords(31, 30).map(row => ({ ...row, part_of_speech_slug: 'noun', part_of_speech_label: 'Noun', part_of_speech_abbreviation: 'n.' })),
    wordsPagination: { enabled: true, total: 60, offset: 30, limit: 30, loaded: 60, next_offset: null, has_more: false }
  }));
  await expect(body.locator('tr')).toHaveCount(60);
  await expect(root).toHaveClass(/has-part-of-speech/);
  await expect(body.locator('[data-word-id="31"] .ll-wordset-progress-col--part-of-speech')).toBeVisible();
  await expect(body.locator('[data-word-id="31"] .ll-wordset-progress-pos-pill')).toContainText('Noun');
});

test('progress paging failure retains existing rows and retries the same page', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 60,
    words: buildProgressWords(1, 30),
    wordsPagination: { enabled: true, total: 60, offset: 0, limit: 30, loaded: 30, next_offset: 30, has_more: true }
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const body = page.locator('[data-ll-wordset-progress-words-body]');
  await expect(body.locator('tr')).toHaveCount(30);
  await page.evaluate(() => {
    window.__pagingOriginalRows = Array.from(document.querySelector('[data-ll-wordset-progress-words-body]').children);
  });
  await page.locator('[data-ll-wordset-progress-words-load-more]').click();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(() => window.__rejectAnalyticsRequest(1));
  await expect(page.locator('[data-ll-wordset-progress-status]')).toHaveText('Progress unavailable.');
  await expect(body.locator('tr')).toHaveCount(30);
  expect(await page.evaluate(() => window.__pagingOriginalRows.every(row => row.isConnected))).toBe(true);
  await expect(page.locator('[data-ll-wordset-progress-words-loaded]')).toHaveText('Showing 30 of 60 words');
  await page.locator('[data-ll-wordset-progress-words-load-more]').click();
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(3);
  expect(await page.evaluate(() => window.__llAnalyticsRequests.slice(1).map(entry => entry.request.word_offset))).toEqual([30, 30]);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(2, payload), buildAnalytics({
    totalWords: 60,
    words: buildProgressWords(31, 30),
    wordsPagination: { enabled: true, total: 60, offset: 30, limit: 30, loaded: 60, next_offset: null, has_more: false }
  }));
  await expect(body.locator('tr')).toHaveCount(60);
  expect(await page.evaluate(() => window.__pagingOriginalRows.every(row => row.isConnected))).toBe(true);
  await expect(page.locator('[data-ll-wordset-progress-status]')).toBeHidden();
});

for (const issue of ['timeout', 'server error', 'empty response', 'wrong page', 'non-advancing offset', 'skipped rows', 'incomplete last page']) {
  test(`Progress Retry recovers the failed word page without resetting the table (${issue})`, async ({ page }) => {
    await mountProgressPage(page, { config: { progressAnalyticsRequestTimeoutMs: 1250 } });
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
    const pagination = {enabled: true, total: 60, limit: 30};
    await page.evaluate(data => window.__resolveAnalyticsRequest(0, data), buildAnalytics({
      totalWords: 60, words: buildProgressWords(1, 30),
      wordsPagination: {...pagination, offset: 0, loaded: 30, next_offset: 30, has_more: true}
    }));
    await page.getByRole('tab', {name: 'Words'}).click();
    const rows = page.locator('[data-ll-wordset-progress-words-body] tr');
    await expect(rows).toHaveCount(30);
    const first = await rows.first().elementHandle();
    const more = page.locator('[data-ll-wordset-progress-words-load-more]');
    await more.click();
    const retry = page.locator('[data-ll-wordset-progress-retry]');
    const next = buildAnalytics({
      totalWords: 60, words: buildProgressWords(31, 30),
      wordsPagination: {...pagination, offset: 30, loaded: 60, next_offset: null, has_more: false}
    });
    if (issue === 'server error') {
      await page.evaluate(() => window.__rejectAnalyticsRequest(1));
    } else if (issue !== 'timeout') {
      const failed = issue === 'empty response' ? {} : structuredClone(next);
      if (issue === 'wrong page') failed.words_pagination.offset = 0;
      if (issue === 'non-advancing offset' || issue === 'skipped rows') {
        const count = issue === 'skipped rows' ? 5 : 0;
        failed.words.length = count;
        Object.assign(failed.words_pagination, {loaded: 30 + count, next_offset: 30 + 2 * count, has_more: true});
      }
      if (issue === 'incomplete last page') failed.words.pop();
      await page.evaluate(data => window.__resolveAnalyticsRequest(1, data), failed);
    }
    await expect(retry).toBeVisible({timeout: 3000});
    await expect(more).toBeEnabled();
    await expect(rows).toHaveCount(30);
    await retry.click();
    expect(await page.evaluate(() => window.__llAnalyticsRequests.map(entry => entry.request.word_offset))).toEqual([0, 30, 30]);
    await expect(retry).toBeHidden();
    await page.evaluate(data => window.__resolveAnalyticsRequest(2, data), next);
    await expect(rows).toHaveCount(60);
    expect(await first.evaluate(node => node.isConnected)).toBe(true);
  });
}

test('a learned Hard word keeps its Learned badge and difficulty marker in Progress', async ({ page }) => {
  await mountProgressPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  const word = { ...buildProgressWords(1, 1)[0], status: 'mastered', difficulty_score: 4 };
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics({
    totalWords: 1, masteredWords: 1, studiedWords: 1, newWords: 0, hardWords: 1, words: [word]
  }));
  await page.getByRole('tab', { name: 'Words' }).click();
  const row = page.locator('[data-ll-wordset-progress-words-body] tr');
  await expect(row.locator('.ll-wordset-progress-status-pill--mastered')).toBeVisible();
  await expect(row.locator('.ll-wordset-progress-num-cell--difficulty.is-difficult')).toHaveText('4');
});

test('progress starred filter requests matching word pages directly', async ({ page }) => {
  const matchingIds = Array.from({ length: 12 }, (_unused, index) => 101 + index);
  await mountProgressPage(page, {
    config: {
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: matchingIds,
        star_mode: 'normal',
        fast_transitions: false
      }
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: 45,
    starredWords: 12,
    studiedWords: 12,
    newWords: 33,
    words: buildProgressWords(1, 30),
    wordsPagination: {
      enabled: true,
      total: 45,
      unfiltered_total: 45,
      filtered: false,
      offset: 0,
      limit: 30,
      loaded: 30,
      next_offset: 30,
      has_more: true
    }
  }));

  await page.getByRole('tab', { name: 'Words' }).click();
  await page.locator('[data-ll-wordset-progress-kpi-filter="starred"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await expect.poll(async () => {
    return page.evaluate(() => {
      const request = Array.isArray(window.__llAnalyticsRequests) && window.__llAnalyticsRequests[1]
        ? window.__llAnalyticsRequests[1].request
        : {};
      const parsedFilter = request.word_filter ? JSON.parse(request.word_filter) : {};
      return {
        wordLimit: String(request.word_limit ?? ''),
        wordOffset: String(request.word_offset ?? ''),
        summary: String(parsedFilter.summary || '')
      };
    });
  }).toEqual({ wordLimit: '30', wordOffset: '0', summary: 'starred' });

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({
    totalWords: 45,
    starredWords: 12,
    studiedWords: 12,
    newWords: 33,
    words: buildProgressWords(101, 12, { starredIds: matchingIds }),
    wordsPagination: {
      enabled: true,
      total: 12,
      unfiltered_total: 45,
      filtered: true,
      offset: 0,
      limit: 30,
      loaded: 12,
      next_offset: null,
      has_more: false
    }
  }));

  await expect(page.locator('[data-ll-wordset-progress-words-body] tr')).toHaveCount(12);
  await expect(page.locator('[data-ll-wordset-progress-words-loaded]')).toHaveText('Showing 12 of 12 matching words');
  await expect(page.locator('[data-ll-wordset-progress-words-load-more]')).toBeHidden();
});

test('progress filter option counts use full matching totals instead of loaded rows', async ({ page }) => {
  await mountProgressPage(page, {
    config: {
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: [1, 4, 9, 30, 44],
        star_mode: 'normal',
        fast_transitions: false
      }
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: 100,
    masteredWords: 7,
    studiedWords: 35,
    newWords: 65,
    starredWords: 5,
    words: buildProgressWords(1, 30, { starredIds: [1, 4, 9, 30, 44] }),
    wordFilterCounts: {
      status: {
        mastered: 7,
        studied: 28,
        new: 65
      },
      star: {
        starred: 5,
        unstarred: 95
      },
      category: {
        11: 100
      }
    },
    wordsPagination: {
      enabled: true,
      total: 100,
      unfiltered_total: 100,
      filtered: false,
      offset: 0,
      limit: 30,
      loaded: 30,
      next_offset: 30,
      has_more: true
    }
  }));

  await page.getByRole('tab', { name: 'Words' }).click();

  await expect(page.locator('[data-ll-wordset-progress-column-filter-options="status"] .ll-wordset-progress-filter-option__count'))
    .toHaveText([' (7)', ' (28)', ' (65)']);
  await expect(page.locator('[data-ll-wordset-progress-column-filter-options="star"] .ll-wordset-progress-filter-option__count'))
    .toHaveText([' (5)', ' (95)']);
  await expect(page.locator('[data-ll-wordset-progress-category-filter-options] .ll-wordset-progress-filter-option__count'))
    .toHaveText([' (100)']);
});

test('progress Select stays enabled and exposes launch actions while a filter applies', async ({ page }) => {
  const matchingIds = Array.from({ length: 42 }, (_unused, index) => 101 + index);
  await mountProgressPage(page, {
    config: {
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: matchingIds,
        star_mode: 'normal',
        fast_transitions: false
      }
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: 80,
    starredWords: 42,
    studiedWords: 42,
    newWords: 38,
    words: buildProgressWords(1, 30),
    wordsPagination: {
      enabled: true,
      total: 80,
      unfiltered_total: 80,
      filtered: false,
      offset: 0,
      limit: 30,
      loaded: 30,
      next_offset: 30,
      has_more: true
    }
  }));

  await page.getByRole('tab', { name: 'Words' }).click();
  await expect(page.locator('[data-ll-wordset-progress-select-all]')).toHaveValue('');

  await page.locator('[data-ll-wordset-progress-kpi-filter="starred"]').click();

  const selectAll = page.locator('[data-ll-wordset-progress-select-all]');
  await expect(selectAll).toHaveValue('');
  await expect(selectAll).not.toHaveClass(/is-loading/);
  await expect(selectAll).toHaveAttribute('aria-busy', 'false');
  await expect(selectAll).toBeEnabled();
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText('42 selected words');
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({
    totalWords: 80,
    starredWords: 42,
    studiedWords: 42,
    newWords: 38,
    words: matchingIds.slice(0, 30).map((id) => buildProgressWords(id, 1, { starredIds: matchingIds })[0]),
    wordsPagination: {
      enabled: true,
      total: 42,
      unfiltered_total: 80,
      filtered: true,
      offset: 0,
      limit: 30,
      loaded: 30,
      next_offset: 30,
      has_more: true
    }
  }));

  await expect(selectAll).toHaveValue('');
  await expect(selectAll).not.toHaveClass(/is-loading/);
  await expect(selectAll).toHaveAttribute('aria-busy', 'false');
  await expect(selectAll).toBeEnabled();
});

async function assertFilteredProgressPracticeLaunch(page, options) {
  const filterKey = options.filterKey;
  const filterLabel = options.filterLabel;
  const firstPageMatchingIds = options.firstPageMatchingIds;
  const allMatchingIds = options.allMatchingIds;
  const starredIds = options.starredIds || [];
  const summary = Object.assign({
    totalWords: 80,
    masteredWords: 0,
    studiedWords: 42,
    newWords: 38,
    hardWords: 0,
    starredWords: starredIds.length
  }, options.summary || {});
  await mountProgressPage(page, {
    config: {
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: starredIds,
        star_mode: 'normal',
        fast_transitions: false
      }
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: summary.totalWords,
    masteredWords: summary.masteredWords,
    studiedWords: summary.studiedWords,
    newWords: summary.newWords,
    hardWords: summary.hardWords,
    starredWords: summary.starredWords,
    words: buildProgressWords(1, 30),
    wordsPagination: {
      enabled: true,
      total: summary.totalWords,
      unfiltered_total: summary.totalWords,
      filtered: false,
      offset: 0,
      limit: 30,
      loaded: 30,
      next_offset: 30,
      has_more: true
    }
  }));

  await page.getByRole('tab', { name: 'Words' }).click();
  await page.locator(`[data-ll-wordset-progress-kpi-filter="${filterKey}"]`).click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({
    totalWords: summary.totalWords,
    masteredWords: summary.masteredWords,
    studiedWords: summary.studiedWords,
    newWords: summary.newWords,
    hardWords: summary.hardWords,
    starredWords: summary.starredWords,
    words: firstPageMatchingIds.map((id) => buildProgressWords(id, 1, { starredIds })[0]),
    wordIds: allMatchingIds,
    wordsPagination: {
      enabled: true,
      total: allMatchingIds.length,
      unfiltered_total: summary.totalWords,
      filtered: true,
      offset: 0,
      limit: 30,
      loaded: 30,
      next_offset: 30,
      has_more: true
    }
  }));

  await expect(page.locator('[data-ll-wordset-progress-words-body] tr')).toHaveCount(30);
  await expect(page.locator('[data-ll-wordset-progress-select-all]')).toHaveValue('');

  await page.locator('[data-ll-wordset-progress-select-all]').selectOption('filtered');
  await expect(page.locator('[data-ll-wordset-progress-selection-count]')).toHaveText(`${allMatchingIds.length} selected words`);
  await expect(page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]')).toBeEnabled();

  await page.evaluate(() => {
    window.__llHoldSelectionPlanRequests = true;
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  const filteredRequest = await page.evaluate(() => Object.assign({}, window.__llAnalyticsRequests[1].request || {}));
  expect(String(filteredRequest.include_word_ids ?? '')).toBe('1');
  expect(JSON.parse(filteredRequest.word_filter || '{}').summary).toBe(filterKey);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'plan');

  await expect.poll(async () => page.evaluate(() => (
    Array.isArray(window.__llSelectionPlanRequests) ? window.__llSelectionPlanRequests.length : 0
  ))).toBe(1);

  await page.evaluate(() => window.__resolveSelectionPlanRequest(0));

  await expect.poll(async () => page.evaluate(() => (
    Array.isArray(window.__llFetchWordsRequests) ? window.__llFetchWordsRequests.length : 0
  ))).toBe(1);

  await expect.poll(async () => {
    return page.evaluate(() => {
      const request = window.__llFetchWordsRequests[0].request || {};
      const ids = String(request.candidate_word_ids || '')
        .split(',')
        .map((value) => Number(value) || 0)
        .filter(Boolean);
      const launches = Array.isArray(window.__llFlashcardLaunches) ? window.__llFlashcardLaunches : [];
      const planRequest = Array.isArray(window.__llSelectionPlanRequests) && window.__llSelectionPlanRequests[0]
        ? window.__llSelectionPlanRequests[0].request
        : {};
      const plannedCandidateIds = (Array.isArray(planRequest.candidate_word_ids)
        ? planRequest.candidate_word_ids
        : String(planRequest.candidate_word_ids || '').split(','))
        .map((value) => Number(value) || 0)
        .filter(Boolean);
      return {
        candidatePayloadType: typeof planRequest.candidate_word_ids,
        randomize: planRequest.randomize,
        plannedCandidateCount: plannedCandidateIds.length,
        firstPlannedCandidate: plannedCandidateIds[0] || 0,
        lastPlannedCandidate: plannedCandidateIds[plannedCandidateIds.length - 1] || 0,
        candidateCount: ids.length,
        firstCandidate: ids[0] || 0,
        lastCandidate: ids[ids.length - 1] || 0,
        launchCount: launches.length,
        sessionCount: launches[0] ? launches[0].sessionWordIds.length : 0,
        logicalSessionCount: launches[0] ? launches[0].logicalSessionWordIds.length : 0,
        launchSource: launches[0] && launches[0].lastLaunchPlan
          ? String(launches[0].lastLaunchPlan.source || '')
          : '',
        chunked: !!(launches[0] && launches[0].lastLaunchPlan && launches[0].lastLaunchPlan.chunked)
      };
    });
  }).toEqual({
    candidatePayloadType: 'string',
    randomize: 1,
    plannedCandidateCount: allMatchingIds.length,
    firstPlannedCandidate: allMatchingIds[0],
    lastPlannedCandidate: allMatchingIds[allMatchingIds.length - 1],
    candidateCount: 15,
    firstCandidate: allMatchingIds[0],
    lastCandidate: allMatchingIds[14],
    launchCount: 1,
    sessionCount: 15,
    logicalSessionCount: allMatchingIds.length,
    launchSource: 'wordset_progress_bounded_start',
    chunked: true
  });
}

test('progress select all filtered launches practice with every matching word id', async ({ page }) => {
  const allMatchingIds = Array.from({ length: 1205 }, (_unused, index) => 101 + index);
  await assertFilteredProgressPracticeLaunch(page, {
    filterKey: 'starred',
    filterLabel: 'Starred',
    firstPageMatchingIds: allMatchingIds.slice(0, 30),
    allMatchingIds,
    starredIds: allMatchingIds,
    summary: {
      totalWords: 1240,
      studiedWords: 1205,
      newWords: 35,
      starredWords: 1205
    }
  });
});

test('progress select all launches a Zazaca-scale new-word snapshot without a duplicate ID request', async ({ page }) => {
  const allMatchingIds = Array.from({ length: 2714 }, (_unused, index) => 101 + index);
  await assertFilteredProgressPracticeLaunch(page, {
    filterKey: 'new',
    filterLabel: 'New',
    firstPageMatchingIds: allMatchingIds.slice(0, 30),
    allMatchingIds,
    summary: {
      totalWords: 2758,
      studiedWords: 44,
      newWords: 2714,
      starredWords: 0
    }
  });
});

test('explicit progress row hydration is aborted by Close without a stale launch', async ({ page }) => {
  await prepareExplicitProgressSelection(page);
  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = true;
  });

  const practiceButton = page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]');
  await practiceButton.click();
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  await expectFlashcardLaunchUiOpen(page);
  expect(await page.evaluate(() => ({
    aborted: window.__llFetchWordsRequests[0].aborted,
    state: window.__llFetchWordsRequests[0].deferred.state(),
    planCount: window.__llSelectionPlanRequests.length,
    launchCount: window.__llFlashcardLaunches.length
  }))).toEqual({ aborted: false, state: 'pending', planCount: 0, launchCount: 0 });

  await page.locator('#ll-tools-close-flashcard').click();
  await expectFlashcardLaunchUiClosed(page);
  expect(await page.evaluate(() => ({
    aborted: window.__llFetchWordsRequests[0].aborted,
    state: window.__llFetchWordsRequests[0].deferred.state()
  }))).toEqual({ aborted: true, state: 'rejected' });

  await page.evaluate(() => window.__resolveFetchWordsRequest(0));
  await page.waitForTimeout(100);

  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(0);
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
  await expectFlashcardLaunchUiClosed(page);
  await expect(practiceButton).toBeEnabled();
  await expect(page.locator('[data-ll-wordset-progress-launch-feedback]')).toBeHidden();
});

test('replacement explicit progress row launch aborts stale hydration and keeps the newer launch', async ({ page }) => {
  const { selectedWordIds } = await prepareExplicitProgressSelection(page);
  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = true;
  });

  const practiceButton = page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]');
  await practiceButton.click();
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  await expectFlashcardLaunchUiOpen(page);

  await page.evaluate(() => {
    document.querySelector('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  });
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(2);
  expect(await page.evaluate(() => ({
    first: {
      aborted: window.__llFetchWordsRequests[0].aborted,
      state: window.__llFetchWordsRequests[0].deferred.state()
    },
    second: {
      aborted: window.__llFetchWordsRequests[1].aborted,
      state: window.__llFetchWordsRequests[1].deferred.state()
    },
    launchCount: window.__llFlashcardLaunches.length
  }))).toEqual({
    first: { aborted: true, state: 'rejected' },
    second: { aborted: false, state: 'pending' },
    launchCount: 0
  });
  await expectFlashcardLaunchUiOpen(page);

  await page.evaluate(() => window.__resolveFetchWordsRequest(0));
  await page.waitForTimeout(100);
  expect(await page.evaluate(() => ({
    secondState: window.__llFetchWordsRequests[1].deferred.state(),
    launchCount: window.__llFlashcardLaunches.length,
    alerts: window.__llAlerts.slice()
  }))).toEqual({ secondState: 'pending', launchCount: 0, alerts: [] });
  await expectFlashcardLaunchUiOpen(page);

  await page.evaluate(() => window.__resolveFetchWordsRequest(1));
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);

  expect(await page.evaluate(() => {
    const launch = window.__llFlashcardLaunches[0] || {};
    return {
      firstState: window.__llFetchWordsRequests[0].deferred.state(),
      secondAborted: window.__llFetchWordsRequests[1].aborted,
      secondState: window.__llFetchWordsRequests[1].deferred.state(),
      launchMode: String(launch.mode || ''),
      sessionWordIds: Array.isArray(launch.sessionWordIds) ? launch.sessionWordIds.slice().sort((a, b) => a - b) : [],
      alerts: window.__llAlerts.slice()
    };
  })).toEqual({
    firstState: 'rejected',
    secondAborted: false,
    secondState: 'resolved',
    launchMode: 'practice',
    sessionWordIds: selectedWordIds,
    alerts: []
  });
  await expectFlashcardLaunchUiOpen(page);
});

test('progress all-filtered launch is single-flight and disables every mode while word IDs load', async ({ page }) => {
  await prepareAllFilteredProgressSelection(page);

  const clickState = await page.evaluate(() => {
    const button = document.querySelector('[data-ll-wordset-progress-selection-mode][data-mode="practice"]');
    button.click();
    const launchUi = window.__llReadFlashcardLaunchUi();
    button.click();
    return {
      launchUi,
      launchRequestCount: window.__llAnalyticsRequests.filter((entry) => {
        const request = entry && entry.request ? entry.request : {};
        return String(request.action || '') === 'll_user_study_analytics'
          && String(request.include_words ?? '') === '0'
          && String(request.include_word_ids ?? '') === '1';
      }).length,
      flashcardLaunchCount: window.__llFlashcardLaunches.length
    };
  });
  expectFlashcardLaunchUiState(clickState.launchUi, true);
  expect(clickState.launchRequestCount).toBeLessThanOrEqual(1);
  expect(clickState.flashcardLaunchCount).toBe(0);

  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  expect(await page.evaluate((index) => window.__llAnalyticsRequests[index].deferred.state(), launchRequestIndex))
    .toBe('pending');
  await expectFlashcardLaunchUiOpen(page);

  const selectionBar = page.locator('[data-ll-wordset-progress-selection-bar]');
  const modeButtons = page.locator('[data-ll-wordset-progress-selection-mode]');
  const activeButton = page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]');
  const feedback = page.locator('[data-ll-wordset-progress-launch-feedback]');
  await expect(selectionBar).toHaveAttribute('aria-busy', 'true');
  await expect(modeButtons).toHaveCount(5);
  await expect.poll(async () => modeButtons.evaluateAll((buttons) => buttons.every((button) => button.disabled))).toBe(true);
  await expect(activeButton).toHaveAttribute('aria-busy', 'true');
  await expect(activeButton).toHaveClass(/is-loading/);
  await expect(feedback).toBeVisible();
  await expect(feedback).toHaveClass(/is-loading/);
  await expect(page.locator('[data-ll-wordset-progress-launch-message]')).toHaveText('Loading progress...');
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);

  await page.evaluate((index) => window.__rejectAnalyticsRequest(index), launchRequestIndex);
  await expectFlashcardLaunchUiClosed(page);
});

test('progress all-filtered launch displays the fresh exact ID count', async ({ page }) => {
  const staleMatchingIds = Array.from({ length: 24 }, (_unused, index) => 101 + index);
  const freshMatchingIds = staleMatchingIds.concat(999);
  await prepareAllFilteredProgressSelection(page, { allMatchingIds: staleMatchingIds });
  await expect(page.locator('[data-ll-wordset-progress-selection-count]'))
    .toHaveText(`${staleMatchingIds.length} selected words`);

  await page.evaluate(() => {
    window.__llHoldSelectionPlanRequests = true;
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: launchRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(freshMatchingIds)
  });

  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-wordset-progress-selection-count]'))
    .toHaveText(`${freshMatchingIds.length} selected words`);
  expect(await page.evaluate(() => {
    const request = window.__llSelectionPlanRequests[0].request || {};
    return String(request.candidate_word_ids || '').split(',').filter(Boolean).length;
  })).toBe(freshMatchingIds.length);

  await page.locator('#ll-tools-close-flashcard').click();
  await expectFlashcardLaunchUiClosed(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-count]'))
    .toHaveText(`${freshMatchingIds.length} selected words`);

  await page.locator('[data-ll-wordset-progress-selection-clear]').click();
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toBeHidden();
  await page.locator('[data-ll-wordset-progress-select-all]').selectOption('filtered');
  await expect(page.locator('[data-ll-wordset-progress-selection-count]'))
    .toHaveText(`${staleMatchingIds.length} selected words`);
});

test('progress mutation invalidates a cached filtered-ID snapshot before launch', async ({ page }) => {
  await prepareAllFilteredProgressSelection(page, { primeSnapshot: true });
  expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:progress-updated');
    document.querySelector('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  });

  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);
  expect(await page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(0);
  expect(await page.evaluate((index) => ({
    filter: JSON.parse(window.__llAnalyticsRequests[index].request.word_filter || '{}').summary,
    state: window.__llAnalyticsRequests[index].deferred.state()
  }), launchRequestIndex)).toEqual({ filter: 'starred', state: 'pending' });

  await page.locator('#ll-tools-close-flashcard').click();
  await expectFlashcardLaunchUiClosed(page);
  expect(await page.evaluate((index) => window.__llAnalyticsRequests[index].aborted, launchRequestIndex)).toBe(true);
});

test('progress all-filtered launch failure shows inline Retry without a native alert', async ({ page }) => {
  await prepareAllFilteredProgressSelection(page);
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);

  await page.evaluate((index) => window.__rejectAnalyticsRequest(index), launchRequestIndex);

  const selectionBar = page.locator('[data-ll-wordset-progress-selection-bar]');
  const modeButtons = page.locator('[data-ll-wordset-progress-selection-mode]');
  const feedback = page.locator('[data-ll-wordset-progress-launch-feedback]');
  await expect(selectionBar).toHaveAttribute('aria-busy', 'false');
  await expect.poll(async () => modeButtons.evaluateAll((buttons) => buttons.every((button) => !button.disabled))).toBe(true);
  await expect(feedback).toBeVisible();
  await expect(feedback).toHaveClass(/is-error/);
  await expect(page.locator('[data-ll-wordset-progress-launch-message]'))
    .toHaveText('Something went wrong. Please try again.');
  await expect(page.locator('[data-ll-wordset-progress-launch-retry]')).toBeVisible();
  await expectFlashcardLaunchUiClosed(page);
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

test('Progress Listen warms audio in the click and Escape cancels pending assets and word IDs', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page);
  await page.evaluate(() => {
    document.body.insertAdjacentHTML('beforeend', '<template data-ll-quiz-assets></template>');
    window.__launchOrder = [];
    window.AudioContext = class {
      state = 'suspended';
      resume() {
        window.__launchOrder.push('resume');
        this.state = 'running';
        return Promise.resolve();
      }
    };
    window.llToolsLoadFlashcardAssets = () => new Promise(resolve => {
      window.__launchOrder.push('assets');
      window.__finishAssets = resolve;
    });
    document.querySelector('[data-ll-wordset-progress-selection-mode][data-mode="listening"]').click();
    window.__launchOrder.push('click returned');
  });
  expect(await page.evaluate(() => window.__launchOrder)).toEqual(['resume', 'assets', 'click returned']);
  const [index] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);
  await page.keyboard.press('Escape');
  await expectFlashcardLaunchUiClosed(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
  expect(await page.evaluate(({index, payload}) => {
    window.__finishAssets();
    window.__resolveAnalyticsRequest(index, payload);
    return window.__llAnalyticsRequests[index].aborted;
  }, {index, payload: buildAllFilteredWordIdAnalytics(allMatchingIds)})).toBe(true);
  await expectFlashcardLaunchUiClosed(page);
  expect(await page.evaluate(() => window.__llFlashcardLaunches)).toEqual([]);
});

test('closing the prelaunch modal cancels pending word IDs and ignores the late response', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page);
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);

  await page.locator('#ll-tools-close-flashcard').click();
  await expectFlashcardLaunchUiClosed(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
  await expect.poll(async () => page.locator('[data-ll-wordset-progress-selection-mode]').evaluateAll(
    (buttons) => buttons.every((button) => !button.disabled)
  )).toBe(true);
  expect(await page.evaluate((index) => ({
    aborted: window.__llAnalyticsRequests[index].aborted,
    state: window.__llAnalyticsRequests[index].deferred.state()
  }), launchRequestIndex)).toEqual({ aborted: true, state: 'rejected' });

  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: launchRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });
  await page.waitForTimeout(100);

  expect(await page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(0);
  expect(await page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(0);
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(0);
  await expectFlashcardLaunchUiClosed(page);

  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  await waitForAllFilteredLaunchRequestCount(page, 2);
  await expectFlashcardLaunchUiOpen(page);
  await page.locator('#ll-tools-close-flashcard').click();
  await expectFlashcardLaunchUiClosed(page);
});

test('Escape cancels a pending bounded plan and prevents a late quiz launch', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page);
  await page.evaluate(() => {
    window.__llHoldSelectionPlanRequests = true;
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="learning"]').click();
  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: launchRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });
  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  await expectFlashcardLaunchUiOpen(page);

  await page.keyboard.press('Escape');
  await expectFlashcardLaunchUiClosed(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
  await expect.poll(async () => page.locator('[data-ll-wordset-progress-selection-mode]').evaluateAll(
    (buttons) => buttons.every((button) => !button.disabled)
  )).toBe(true);
  expect(await page.evaluate(() => ({
    aborted: window.__llSelectionPlanRequests[0].aborted,
    state: window.__llSelectionPlanRequests[0].deferred.state()
  }))).toEqual({ aborted: true, state: 'rejected' });

  await page.evaluate(() => window.__resolveSelectionPlanRequest(0));
  await page.waitForTimeout(100);
  expect(await page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(0);
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(0);
  await expectFlashcardLaunchUiClosed(page);

  await page.evaluate(() => {
    window.__llHoldSelectionPlanRequests = false;
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="learning"]').click();
  const launchRequestIndexes = await waitForAllFilteredLaunchRequestCount(page, 2);
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: launchRequestIndexes[1],
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });
  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(2);
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llSelectionPlanRequests[1].aborted)).toBe(false);
  await expectFlashcardLaunchUiOpen(page);
});

test('progress launch Retry repeats the same snapshot once and succeeds', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page);
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);

  const firstRequest = await page.evaluate((index) => (
    Object.assign({}, window.__llAnalyticsRequests[index].request || {})
  ), launchRequestIndex);
  await page.evaluate((index) => window.__rejectAnalyticsRequest(index), launchRequestIndex);
  const retry = page.locator('[data-ll-wordset-progress-launch-retry]');
  await expect(retry).toBeVisible();
  await retry.click();

  const launchRequestIndexes = await waitForAllFilteredLaunchRequestCount(page, 2);
  const retryRequestIndex = launchRequestIndexes[1];
  const retryRequest = await page.evaluate((index) => (
    Object.assign({}, window.__llAnalyticsRequests[index].request || {})
  ), retryRequestIndex);
  expect(retryRequest).toEqual(firstRequest);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'true');
  await expect(retry).toBeHidden();

  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: retryRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });

  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  const launch = await page.evaluate(() => window.__llFlashcardLaunches[0]);
  expect(launch.mode).toBe('practice');
  expect(launch.sessionWordIds).toEqual(allMatchingIds.slice(0, 15));
  expect(launch.logicalSessionWordIds).toEqual(allMatchingIds);
  await expect(page.locator('[data-ll-wordset-progress-launch-feedback]')).toBeHidden();
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

test('progress word-ID timeout clears loading and Retry relaunches the same selection', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page, {
    config: { selectionLaunchRequestTimeoutMs: 750 }
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [firstRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);

  const retry = page.locator('[data-ll-wordset-progress-launch-retry]');
  await expect(retry).toBeVisible();
  await expectFlashcardLaunchUiClosed(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
  expect(await page.evaluate((index) => ({
    aborted: window.__llAnalyticsRequests[index].aborted,
    abortStatus: window.__llAnalyticsRequests[index].abortStatus,
    state: window.__llAnalyticsRequests[index].deferred.state()
  }), firstRequestIndex)).toEqual({ aborted: true, abortStatus: 'timeout', state: 'rejected' });

  const firstRequest = await page.evaluate((index) => (
    Object.assign({}, window.__llAnalyticsRequests[index].request || {})
  ), firstRequestIndex);

  await retry.click();
  const requestIndexes = await waitForAllFilteredLaunchRequestCount(page, 2);
  const retryRequest = await page.evaluate((index) => (
    Object.assign({}, window.__llAnalyticsRequests[index].request || {})
  ), requestIndexes[1]);
  expect(retryRequest).toEqual(firstRequest);
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: requestIndexes[1],
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });

  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  await page.waitForTimeout(100);
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  await expect(retry).toBeHidden();
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

test('progress plan timeout clears loading and Retry can complete the bounded launch', async ({ page }) => {
  await prepareAllFilteredProgressSelection(page, {
    primeSnapshot: true,
    config: { selectionLaunchRequestTimeoutMs: 750 }
  });
  await page.evaluate(() => {
    window.__llHoldSelectionPlanRequests = true;
  });

  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="learning"]').click();
  expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);
  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'plan');

  const retry = page.locator('[data-ll-wordset-progress-launch-retry]');
  await expect(retry).toBeVisible();
  await expectFlashcardLaunchUiClosed(page);
  expect(await page.evaluate(() => ({
    aborted: window.__llSelectionPlanRequests[0].aborted,
    abortStatus: window.__llSelectionPlanRequests[0].abortStatus,
    state: window.__llSelectionPlanRequests[0].deferred.state()
  }))).toEqual({ aborted: true, abortStatus: 'timeout', state: 'rejected' });

  await page.evaluate(() => {
    window.__llHoldSelectionPlanRequests = false;
  });
  await retry.click();

  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(2);
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

test('progress hydration timeout clears loading and Retry refetches before launch', async ({ page }) => {
  const allMatchingIds = Array.from({ length: 10 }, (_unused, index) => 101 + index);
  await prepareAllFilteredProgressSelection(page, {
    allMatchingIds,
    primeSnapshot: true,
    config: { selectionLaunchRequestTimeoutMs: 750 }
  });
  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = true;
  });

  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'hydrate');

  const retry = page.locator('[data-ll-wordset-progress-launch-retry]');
  await expect(retry).toBeVisible();
  await expectFlashcardLaunchUiClosed(page);
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(3);
  expect(await page.evaluate(() => window.__llFetchWordsRequests.map((entry) => ({
    aborted: entry.aborted,
    abortStatus: entry.abortStatus,
    state: entry.deferred.state()
  })))).toEqual(Array.from({ length: 3 }, () => (
    { aborted: true, abortStatus: 'timeout', state: 'rejected' }
  )));

  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = false;
  });
  await retry.click();

  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(4);
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

test('large all-filtered Practice allows cold launch stages beyond the base request timeout', async ({ page }) => {
  const baseTimeoutMs = 750;
  const stageDelayMs = baseTimeoutMs + 250;
  const allMatchingIds = Array.from({ length: 2184 }, (_unused, index) => 101 + index);
  await prepareAllFilteredProgressSelection(page, {
    allMatchingIds,
    config: { selectionLaunchRequestTimeoutMs: baseTimeoutMs }
  });
  await page.evaluate(() => {
    window.__llHoldSelectionPlanRequests = true;
    window.__llHoldFetchWordsRequests = true;
  });

  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [wordIdRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'ids');

  // Large filtered launches get an adaptive deadline. Keep each valid cold
  // stage pending past the configured base timeout, but below the 3x cap.
  await page.waitForTimeout(stageDelayMs);
  expect(await page.evaluate((index) => {
    const entry = window.__llAnalyticsRequests[index] || {};
    return {
      state: entry.deferred ? entry.deferred.state() : '',
      aborted: !!entry.aborted
    };
  }, wordIdRequestIndex)).toEqual({ state: 'pending', aborted: false });
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: wordIdRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });

  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'plan');
  await page.waitForTimeout(stageDelayMs);
  expect(await page.evaluate(() => {
    const entry = window.__llSelectionPlanRequests[0] || {};
    const request = entry.request || {};
    const candidateIds = String(request.candidate_word_ids || '')
      .split(',')
      .map((value) => Number(value) || 0)
      .filter(Boolean);
    return {
      state: entry.deferred ? entry.deferred.state() : '',
      aborted: !!entry.aborted,
      candidateCount: candidateIds.length
    };
  })).toEqual({ state: 'pending', aborted: false, candidateCount: allMatchingIds.length });
  await page.evaluate(() => window.__resolveSelectionPlanRequest(0));

  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'hydrate');
  await page.waitForTimeout(stageDelayMs);
  expect(await page.evaluate(() => {
    const hydration = window.__llFetchWordsRequests[0] || {};
    return {
      hydrationRequestCount: window.__llFetchWordsRequests.length,
      hydrationState: hydration.deferred ? hydration.deferred.state() : '',
      hydrationAborted: !!hydration.aborted
    };
  })).toEqual({
    hydrationRequestCount: 1,
    hydrationState: 'pending',
    hydrationAborted: false
  });
  await expect(page.locator('[data-ll-wordset-progress-launch-retry]')).toBeHidden();

  await page.evaluate(() => window.__resolveFetchWordsRequest(0));

  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  expect(await page.evaluate(() => {
    const launch = window.__llFlashcardLaunches[0] || {};
    return {
      mode: String(launch.mode || ''),
      sessionWordCount: Array.isArray(launch.sessionWordIds) ? launch.sessionWordIds.length : 0,
      logicalSessionWordCount: Array.isArray(launch.logicalSessionWordIds)
        ? launch.logicalSessionWordIds.length
        : 0,
      source: launch.lastLaunchPlan ? String(launch.lastLaunchPlan.source || '') : ''
    };
  })).toEqual({
    mode: 'practice',
    sessionWordCount: 15,
    logicalSessionWordCount: allMatchingIds.length,
    source: 'wordset_progress_bounded_start'
  });
  await expect(page.locator('[data-ll-wordset-progress-launch-feedback]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-progress-launch-retry]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', '');
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);

  // Once startup commits, later chunks return to the ordinary bounded
  // deadline instead of inheriting the cold-start extension.
  await page.evaluate(() => {
    const flashData = window.llToolsFlashcardsData || {};
    const continuation = flashData.boundedSessionContinuation || flashData.bounded_session_continuation;
    window.__llColdLaunchContinuationState = 'pending';
    Promise.resolve()
      .then(() => continuation())
      .then(
        () => { window.__llColdLaunchContinuationState = 'resolved'; },
        () => { window.__llColdLaunchContinuationState = 'rejected'; }
      );
  });
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(2);
  await expect.poll(
    async () => page.evaluate(() => window.__llColdLaunchContinuationState),
    { timeout: 6000 }
  ).toBe('rejected');
  expect(await page.evaluate(() => window.__llFetchWordsRequests.slice(1).map((entry) => ({
    aborted: !!entry.aborted,
    abortStatus: String(entry.abortStatus || ''),
    state: entry.deferred ? entry.deferred.state() : ''
  })))).toEqual(Array.from({ length: 3 }, () => ({
    aborted: true,
    abortStatus: 'timeout',
    state: 'rejected'
  })));
  expect(await page.evaluate(() => ({
    launches: window.__llFlashcardLaunches.length,
    appends: window.__llBoundedSessionAppends.length
  }))).toEqual({ launches: 1, appends: 0 });
});

test('bounded progress hydration timeout clears loading and Retry refetches before launch', async ({ page }) => {
  await prepareAllFilteredProgressSelection(page, {
    primeSnapshot: true,
    config: { selectionLaunchRequestTimeoutMs: 750 }
  });
  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = true;
  });

  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="learning"]').click();
  expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);
  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'hydrate');

  const retry = page.locator('[data-ll-wordset-progress-launch-retry]');
  await expect(retry).toBeVisible();
  await expectFlashcardLaunchUiClosed(page);
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(3);
  expect(await page.evaluate(() => window.__llFetchWordsRequests.map((entry) => ({
    aborted: entry.aborted,
    abortStatus: entry.abortStatus,
    state: entry.deferred.state()
  })))).toEqual(Array.from({ length: 3 }, () => (
    { aborted: true, abortStatus: 'timeout', state: 'rejected' }
  )));

  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = false;
  });
  await retry.click();

  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(2);
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(4);
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  await page.waitForTimeout(100);
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  await expect(retry).toBeHidden();
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

test('progress all-filtered Learning hydrates and launches only its bounded first chunk', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page);
  await page.evaluate(() => {
    window.__llHoldSelectionPlanRequests = true;
    window.__llHoldFetchWordsRequests = true;
    window.__llHoldFlashcardInitRequests = true;
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="learning"]').click();
  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'ids');

  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: launchRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });

  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  await expectFlashcardLaunchUiOpen(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'plan');
  expect(await page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(0);
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(0);
  expect(await page.evaluate(() => window.__llFlashcardPopupHideCalls)).toBe(0);

  await page.evaluate(() => window.__resolveSelectionPlanRequest(0));
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  await expectFlashcardLaunchUiOpen(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'hydrate');
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(0);
  expect(await page.evaluate(() => window.__llFlashcardPopupHideCalls)).toBe(0);

  await page.evaluate(() => window.__resolveFetchWordsRequest(0));
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  await expectFlashcardLaunchUiOpen(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'commit');
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'true');
  expect(await page.evaluate(() => window.__llFlashcardPopupHideCalls)).toBe(0);

  const state = await page.evaluate(() => {
    const planEntry = window.__llSelectionPlanRequests[0] || {};
    const planRequest = planEntry.request || {};
    const plan = planEntry.plan || {};
    const hydrationRequest = window.__llFetchWordsRequests[0].request || {};
    const launch = window.__llFlashcardLaunches[0] || {};
    const flashData = window.llToolsFlashcardsData || {};
    const parseIds = (value) => (Array.isArray(value) ? value : String(value || '').split(','))
      .map((item) => Number(item) || 0)
      .filter(Boolean);
    return {
      planMode: String(planRequest.mode || ''),
      planCandidateIds: parseIds(planRequest.candidate_word_ids),
      planExpandedCount: Number(plan.expanded_count) || 0,
      planChunks: Array.isArray(plan.chunks) ? plan.chunks.map((chunk) => ({
        wordIds: parseIds(chunk.word_ids),
        targetWordIds: parseIds(chunk.target_word_ids),
        compatibilityKey: String(chunk.compatibility_key || '')
      })) : [],
      hydrationCandidateIds: parseIds(hydrationRequest.candidate_word_ids),
      launchMode: String(launch.mode || ''),
      launchSessionWordIds: Array.isArray(launch.sessionWordIds) ? launch.sessionWordIds : [],
      launchSource: launch.lastLaunchPlan ? String(launch.lastLaunchPlan.source || '') : '',
      chunked: !!(launch.lastLaunchPlan && launch.lastLaunchPlan.chunked),
      continuationType: typeof (
        flashData.boundedSessionContinuation || flashData.bounded_session_continuation
      )
    };
  });

  expect(state).toEqual({
    planMode: 'learning',
    planCandidateIds: allMatchingIds,
    planExpandedCount: 0,
    planChunks: [
      {
        wordIds: allMatchingIds.slice(0, 15),
        targetWordIds: allMatchingIds.slice(0, 15),
        compatibilityKey: 'ratio:1_1|audio->image'
      },
      {
        wordIds: allMatchingIds.slice(15),
        targetWordIds: allMatchingIds.slice(15),
        compatibilityKey: 'ratio:1_1|audio->image'
      }
    ],
    hydrationCandidateIds: allMatchingIds.slice(0, 15),
    launchMode: 'learning',
    launchSessionWordIds: allMatchingIds.slice(0, 15),
    launchSource: 'wordset_progress_bounded_start',
    chunked: true,
    continuationType: 'undefined'
  });
  await page.evaluate(() => window.__resolveFlashcardInitRequest(0));
  await page.waitForTimeout(100);
  expect(await page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  expect(await page.evaluate(() => window.__llBoundedSessionAppends.length)).toBe(0);
  await expect(page.locator('[data-ll-wordset-progress-launch-feedback]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', '');
  await expectFlashcardLaunchUiOpen(page);
  expect(await page.evaluate(() => window.__llFlashcardPopupHideCalls)).toBe(0);
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);

});

test('progress selections over 1,500 words keep Listen and Self Check continuous with a level-bounded Gender plan', async ({ page }) => {
  const allMatchingIds = Array.from({ length: 1505 }, (_unused, index) => 101 + index);

  for (const mode of ['listening', 'gender', 'self-check']) {
    await prepareAllFilteredProgressSelection(page, {
      allMatchingIds,
      primeSnapshot: true
    });

    await page.locator(`[data-ll-wordset-progress-selection-mode][data-mode="${mode}"]`).click();

    expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);
    await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
    await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
    await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);

    const state = await page.evaluate(() => {
      const parseIds = (value) => (Array.isArray(value) ? value : String(value || '').split(','))
        .map((item) => Number(item) || 0)
        .filter(Boolean);
      const planEntry = window.__llSelectionPlanRequests[0] || {};
      const planRequest = planEntry.request || {};
      const plan = planEntry.plan || {};
      const hydrationRequest = (window.__llFetchWordsRequests[0] || {}).request || {};
      const launch = window.__llFlashcardLaunches[0] || {};
      const flashData = window.llToolsFlashcardsData || {};

      return {
        planMode: String(planRequest.mode || ''),
        plannedCandidateIds: parseIds(planRequest.candidate_word_ids),
        planChunks: Array.isArray(plan.chunks) ? plan.chunks.map((chunk) => ({
          wordIds: parseIds(chunk.word_ids),
          genderLevel: Number(chunk.details && chunk.details.gender_level) || 0,
          genderAutoContinue: !!(chunk.details && chunk.details.gender_auto_continue)
        })) : [],
        hydrationCandidateIds: parseIds(hydrationRequest.candidate_word_ids),
        hydrationRequestCount: window.__llFetchWordsRequests.length,
        launchMode: String(launch.mode || ''),
        launchSessionWordIds: Array.isArray(launch.sessionWordIds) ? launch.sessionWordIds : [],
        launchLogicalSessionWordIds: Array.isArray(launch.logicalSessionWordIds)
          ? launch.logicalSessionWordIds
          : [],
        launchGenderLevel: Number(
          launch.lastLaunchPlan
          && launch.lastLaunchPlan.details
          && launch.lastLaunchPlan.details.gender_level
        ) || 0,
        launchSource: launch.lastLaunchPlan ? String(launch.lastLaunchPlan.source || '') : '',
        chunked: !!(launch.lastLaunchPlan && launch.lastLaunchPlan.chunked),
        continuationType: typeof (
          flashData.boundedSessionContinuation || flashData.bounded_session_continuation
        ),
        appendCount: window.__llBoundedSessionAppends.length
      };
    });

    expect(state.planMode).toBe(mode);
    expect(state.plannedCandidateIds).toEqual(allMatchingIds);
    expect(state.planChunks.length).toBeGreaterThan(1);
    const plannedWordIds = state.planChunks.flatMap((chunk) => chunk.wordIds);
    expect(plannedWordIds).toHaveLength(allMatchingIds.length);
    expect(new Set(plannedWordIds).size).toBe(allMatchingIds.length);
    expect(plannedWordIds.slice().sort((left, right) => left - right))
      .toEqual(allMatchingIds.slice().sort((left, right) => left - right));
    const firstChunkIds = state.planChunks[0].wordIds;
    expect(state.hydrationCandidateIds).toEqual(firstChunkIds);
    expect(state.hydrationRequestCount).toBe(1);
    expect(state.launchMode).toBe(mode);
    expect(state.launchSessionWordIds).toEqual(firstChunkIds);
    expect(state.launchLogicalSessionWordIds).toEqual(plannedWordIds);
    expect(state.launchSource).toBe('wordset_progress_bounded_start');
    expect(state.chunked).toBeTruthy();
    expect(state.continuationType).toBe('function');
    expect(state.appendCount).toBe(0);

    if (mode === 'gender') {
      const levelGroupSize = Math.ceil(allMatchingIds.length / 3);
      const expectedLevelForId = (id) => Math.min(
        3,
        Math.floor((id - allMatchingIds[0]) / levelGroupSize) + 1
      );
      expect(state.planChunks.slice(0, 9).map((chunk) => chunk.genderLevel))
        .toEqual([1, 2, 3, 1, 2, 3, 1, 2, 3]);
      for (const chunk of state.planChunks) {
        expect([1, 2, 3]).toContain(chunk.genderLevel);
        expect(chunk.wordIds.length).toBeGreaterThan(0);
        expect(chunk.wordIds.length).toBeLessThanOrEqual(chunk.genderLevel === 1 ? 10 : 15);
        expect(chunk.genderAutoContinue).toBe(chunk.genderLevel > 1);
        expect(chunk.wordIds.every((id) => expectedLevelForId(id) === chunk.genderLevel)).toBeTruthy();
      }
      expect(state.launchGenderLevel).toBe(1);
    } else {
      const continuationResult = await page.evaluate(async () => {
        const flashData = window.llToolsFlashcardsData || {};
        const continuation = flashData.boundedSessionContinuation || flashData.bounded_session_continuation;
        const outcome = await continuation();
        const secondHydration = window.__llFetchWordsRequests[1] || {};
        const append = window.__llBoundedSessionAppends[0] || {};
        const parseIds = (value) => (Array.isArray(value) ? value : String(value || '').split(','))
          .map((item) => Number(item) || 0)
          .filter(Boolean);
        return {
          outcome,
          hydrationCandidateIds: parseIds((secondHydration.request || {}).candidate_word_ids),
          hydrationRequestCount: window.__llFetchWordsRequests.length,
          appendCount: window.__llBoundedSessionAppends.length,
          appendSessionWordIds: Array.isArray(append.sessionWordIds) ? append.sessionWordIds : [],
          appendLogicalSessionWordIds: Array.isArray(append.logicalSessionWordIds)
            ? append.logicalSessionWordIds
            : []
        };
      });
      const secondChunkIds = state.planChunks[1].wordIds;
      expect(continuationResult.outcome).toEqual({
        success: true,
        index: 1,
        chunk_count: state.planChunks.length
      });
      expect(continuationResult.hydrationCandidateIds).toEqual(secondChunkIds);
      expect(continuationResult.hydrationRequestCount).toBe(2);
      expect(continuationResult.appendCount).toBe(1);
      expect(continuationResult.appendSessionWordIds).toEqual(secondChunkIds);
      expect(continuationResult.appendLogicalSessionWordIds).toEqual(allMatchingIds);
    }
    await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
    await expect(page.locator('[data-ll-wordset-progress-launch-feedback]')).toBeHidden();
    expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
  }
});

test('bounded launch initialization failure closes the shared modal exactly once', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page);
  await page.evaluate(() => {
    window.__llHoldFlashcardInitRequests = true;
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="learning"]').click();
  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: launchRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });

  await expect.poll(async () => page.evaluate(() => window.__llFlashcardInitRequests.length)).toBe(1);
  await expectFlashcardLaunchUiOpen(page);
  await page.evaluate(() => window.__rejectFlashcardInitRequest(0));

  await expectFlashcardLaunchUiClosed(page);
  await expect(page.locator('[data-ll-wordset-progress-launch-feedback]')).toHaveClass(/is-error/);
  expect(await page.evaluate(() => window.__llFlashcardPopupHideCalls)).toBe(1);
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

test('progress all-filtered small Practice keeps the same modal visible through hydration', async ({ page }) => {
  const allMatchingIds = Array.from({ length: 10 }, (_unused, index) => 101 + index);
  await prepareAllFilteredProgressSelection(page, { allMatchingIds });
  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = true;
  });

  const clickState = await page.evaluate(() => {
    document.querySelector('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
    return window.__llReadFlashcardLaunchUi();
  });
  expectFlashcardLaunchUiState(clickState, true);

  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: launchRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });

  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  expect(await page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(0);
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(0);
  await page.evaluate(() => new Promise((resolve) => window.requestAnimationFrame(() => resolve())));
  await expectFlashcardLaunchUiOpen(page);
  expect(await page.evaluate(() => window.__llFlashcardPopupHideCalls)).toBe(0);

  const hydrationCandidateIds = await page.evaluate(() => {
    const request = window.__llFetchWordsRequests[0].request || {};
    return String(request.candidate_word_ids || '')
      .split(',')
      .map((value) => Number(value) || 0)
      .filter(Boolean);
  });
  expect(hydrationCandidateIds).toEqual(allMatchingIds);

  await page.evaluate(() => window.__resolveFetchWordsRequest(0));
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  await expectFlashcardLaunchUiOpen(page);
  expect(await page.evaluate(() => window.__llFlashcardPopupHideCalls)).toBe(0);
  await expect(page.locator('[data-ll-wordset-progress-launch-feedback]')).toBeHidden();
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

for (const filterKey of ['hard', 'starred']) {
  test(`reopening a small ${filterKey} Practice selection shuffles the same eligible IDs`, async ({ page }) => {
    const allMatchingIds = Array.from({ length: 10 }, (_unused, index) => 101 + index);
    await prepareAllFilteredProgressSelection(page, { allMatchingIds, filterKey, primeSnapshot: true });
    const practice = page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]');
    await page.evaluate(() => {
      const $ = window.jQuery;
      // The harness stubs the widget, so simulate its post-launch close event.
      $('#ll-tools-close-flashcard').on('click', function () {
        $('body').removeClass('ll-tools-flashcard-open');
        $('#ll-tools-flashcard-popup, #ll-tools-flashcard-quiz-popup').hide();
        $(document).trigger('lltools:flashcard-closed');
      });
    });

    const launchOrders = [];
    for (const randomValue of [0.99, 0]) {
      await page.evaluate((random) => { Math.random = () => random; }, randomValue);
      await practice.click();
      await expect.poll(() => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(launchOrders.length + 1);
      const launchOrder = await page.evaluate(() => window.__llFlashcardLaunches.at(-1).sessionWordIds);
      expect(launchOrder.slice().sort((a, b) => a - b)).toEqual(allMatchingIds);
      launchOrders.push(launchOrder);
      await page.locator('#ll-tools-close-flashcard').click();
      await expect(page.locator('#ll-tools-flashcard-popup')).toBeHidden();
    }
    expect(launchOrders[0][0]).not.toBe(launchOrders[1][0]);
    expect(await getAllFilteredLaunchRequestIndexes(page)).toEqual([]);
    expect(await page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(0);
  });
}

test('Escape aborts bounded hydration and an immediate retry launches once', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page);
  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = true;
  });

  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="learning"]').click();
  const firstLaunchRequestIndexes = await waitForAllFilteredLaunchRequestCount(page, 1);
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: firstLaunchRequestIndexes[0],
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]'))
    .toHaveAttribute('data-ll-wordset-progress-launch-stage', 'hydrate');

  await page.keyboard.press('Escape');
  await expectFlashcardLaunchUiClosed(page);
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
  await expect.poll(async () => page.locator('[data-ll-wordset-progress-selection-mode]').evaluateAll(
    (buttons) => buttons.every((button) => !button.disabled)
  )).toBe(true);
  expect(await page.evaluate(() => ({
    aborted: window.__llFetchWordsRequests[0].aborted,
    state: window.__llFetchWordsRequests[0].deferred.state()
  }))).toEqual({ aborted: true, state: 'rejected' });
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(0);

  await page.evaluate(() => {
    window.__llHoldFetchWordsRequests = false;
  });
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="learning"]').click();
  const retryLaunchRequestIndexes = await waitForAllFilteredLaunchRequestCount(page, 2);
  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: retryLaunchRequestIndexes[1],
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });
  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(2);
  await expect.poll(async () => page.evaluate(() => window.__llFetchWordsRequests.length)).toBe(2);
  await expect.poll(async () => page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llFetchWordsRequests[1].aborted)).toBe(false);
  await expectFlashcardLaunchUiOpen(page);
});

test('changing filters invalidates an in-flight progress launch', async ({ page }) => {
  const { allMatchingIds } = await prepareAllFilteredProgressSelection(page);
  await page.locator('[data-ll-wordset-progress-selection-mode][data-mode="practice"]').click();
  const [launchRequestIndex] = await waitForAllFilteredLaunchRequestCount(page, 1);
  await expectFlashcardLaunchUiOpen(page);

  await page.locator('[data-ll-wordset-progress-search]').fill('changed scope');
  await expect(page.locator('[data-ll-wordset-progress-selection-bar]')).toHaveAttribute('aria-busy', 'false');
  await expect(page.locator('[data-ll-wordset-progress-launch-feedback]')).toBeHidden();
  await expectFlashcardLaunchUiClosed(page);

  await page.evaluate(({ index, payload }) => {
    window.__resolveAnalyticsRequest(index, payload);
  }, {
    index: launchRequestIndex,
    payload: buildAllFilteredWordIdAnalytics(allMatchingIds)
  });
  await page.waitForTimeout(100);

  expect(await page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(0);
  expect(await page.evaluate(() => window.__llFlashcardLaunches.length)).toBe(0);
  await expectFlashcardLaunchUiClosed(page);
  expect(await page.evaluate(() => window.__llAlerts.slice())).toEqual([]);
});

test('progress unstar updates the visible row without reloading analytics', async ({ page }) => {
  await mountProgressPage(page, {
    config: {
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: [1, 2],
        star_mode: 'normal',
        fast_transitions: false
      }
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({
    totalWords: 2,
    starredWords: 2,
    studiedWords: 0,
    newWords: 2,
    words: buildProgressWords(1, 2, { starredIds: [1, 2] }),
    wordsPagination: {
      enabled: false,
      total: 2,
      unfiltered_total: 2,
      filtered: false,
      offset: 0,
      limit: 0,
      loaded: 2,
      next_offset: null,
      has_more: false
    }
  }));

  await page.getByRole('tab', { name: 'Words' }).click();
  const firstRow = page.locator('[data-ll-wordset-progress-words-body] tr').first();
  const firstStar = firstRow.locator('[data-ll-wordset-progress-word-star]');
  await expect(firstStar).toHaveAttribute('aria-pressed', 'true');

  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/star-save.js') });
  await page.evaluate(() => {
    window.fetch = async (_url, { body }) => {
      window.__starPost = Object.fromEntries(body);
      return Response.json({ success: true, data: { starred_word_ids: [2] } });
    };
  });
  await firstStar.click();

  await expect(firstStar).toHaveAttribute('aria-pressed', 'false');
  expect(await page.evaluate(() => window.__starPost)).toMatchObject({
    action: 'll_user_study_set_star', add_ids: '[]', remove_ids: '[1]'
  });
  await expect(page.locator('[data-ll-wordset-progress-words-body] tr')).toHaveCount(2);
  await expect(firstRow).toContainText('Progress Word 1');
  await expect(page.locator('.ll-wordset-progress-kpi--starred .ll-wordset-progress-kpi-value')).toHaveText('1');
  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);
});

test('young lesson stars update after listening and reach five only at full mastery', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await mountWordsetPage(page, { cardMarginTop: 320, config: { youngChildHome: true } });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/language-learner-tools.css') });
  await page.addStyleTag({ path: wordsetCssPath });
  const meter = page.getByRole('meter', { name: 'Progress' });
  const stars = meter.locator('.ll-wordset-card__progress-star');
  await expect(meter).toHaveAttribute('aria-busy', 'true');
  await expect(stars).toHaveCount(5);
  const outline = await stars.first().evaluate(star => getComputedStyle(star, '::before').maskImage);
  expect(outline).toContain('data:image/svg');
  expect((await stars.first().boundingBox()).width).toBeGreaterThan(20);

  const listening = buildAnalytics();
  listening.categories[0].last_mode = 'listening';
  listening.categories[0].last_seen_at = '2026-03-10 00:00:00';
  const results = [
    listening,
    buildAnalytics({ masteredWords: 19, studiedWords: 20, newWords: 0 }),
    buildAnalytics({ masteredWords: 20, studiedWords: 20, newWords: 0 })
  ];
  for (const [index, expectedStars] of [1, 4, 5].entries()) {
    if (index > 0) {
      await page.evaluate(() => window.jQuery(document).trigger('lltools:progress-updated'));
    }
    await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(index + 1);
    await page.evaluate(({ index, analytics }) => window.__resolveAnalyticsRequest(index, analytics), {
      index, analytics: results[index]
    });
    await expect(meter).not.toHaveAttribute('aria-busy', 'true');
    await expect(meter).toHaveAttribute('aria-valuenow', String(expectedStars));
    await expect(meter).toHaveAttribute('aria-valuetext', `${expectedStars} of 5 stars`);
    await expect(meter.locator('.ll-wordset-card__progress-star.is-earned')).toHaveCount(expectedStars);
  }
  const { mask, background } = await stars.first().evaluate(star => ({
    mask: getComputedStyle(star, '::before').maskImage,
    background: getComputedStyle(star, '::after').backgroundColor
  }));
  expect(mask).toBe(outline);
  expect(background).toBe('rgb(255, 207, 36)');
});

for (const reduced of [false, true]) {
  test(`an offscreen earned lesson star scrolls and chimes ${reduced ? 'without motion' : 'with a star burst'}`, async ({ page }) => {
    await page.emulateMedia({ reducedMotion: reduced ? 'reduce' : 'no-preference' });
    await mountWordsetPage(page, {
      cardMarginTop: 1800,
      config: { youngChildHome: true },
      recordLessonStarEffects: true
    });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/language-learner-tools.css') });
    await page.addStyleTag({ path: wordsetCssPath });

    const meter = page.getByRole('meter', { name: 'Progress' });
    const recordedEffects = () => page.evaluate(() => window.__lessonStarEffects);
    const requestCount = () => page.evaluate(() => window.__llAnalyticsRequests.length);
    const resolve = (index, analytics) => page.evaluate(({ index, analytics }) => {
      window.__resolveAnalyticsRequest(index, analytics);
    }, { index, analytics });
    await expect.poll(requestCount).toBe(1);
    await resolve(0, buildAnalytics({ masteredWords: 4, studiedWords: 8, newWords: 12 }));
    await expect(meter).toHaveAttribute('aria-valuenow', '1');
    await expect(meter).not.toBeInViewport();
    expect(await recordedEffects()).toEqual({ bursts: [], notes: [], scrolls: [] });

    // A real gesture lets the chime play after the quiz's asynchronous save.
    await page.mouse.click(4, 4);
    await page.evaluate(() => {
      window.jQuery(document).trigger('lltools:flashcard-opened', [{ mode: 'practice', categories: ['Cat A'] }]);
      window.jQuery(document).trigger('lltools:progress-updated');
    });
    expect(await requestCount()).toBe(1);
    expect(await recordedEffects()).toEqual({ bursts: [], notes: [], scrolls: [] });

    await page.evaluate(() => window.jQuery(document).trigger('lltools:flashcard-closed'));
    await expect.poll(requestCount).toBe(2);
    const earned = buildAnalytics({ masteredWords: 8, studiedWords: 12, newWords: 8 });
    await resolve(1, earned);
    await expect(meter).toHaveAttribute('aria-valuenow', '2');
    await expect(meter).toBeInViewport();
    if (!reduced) {
      await expect(meter.locator('.ll-wordset-card__progress-star').nth(1)).toHaveClass(/is-star-celebrating/);
    }
    await expect.poll(async () => (await recordedEffects()).notes.length).toBe(3);
    const effects = await recordedEffects();
    expect(effects.scrolls).toHaveLength(1);
    if (reduced) {
      expect(effects.scrolls[0]).not.toBe('smooth');
      expect(effects.bursts).toHaveLength(0);
      await expect(meter.locator('.is-star-celebrating')).toHaveCount(0);
    } else {
      expect(effects.scrolls).toEqual(['smooth']);
      expect(effects.bursts).toEqual([expect.objectContaining({ shapes: ['star'] })]);
    }

    await page.evaluate(() => window.jQuery(document).trigger('lltools:progress-updated'));
    await expect.poll(requestCount).toBe(3);
    await resolve(2, earned);
    expect(await recordedEffects()).toEqual(effects);
  });
}

for (const age of ['0–4', '5–9']) {
test('the fifth lesson star celebrates the whole row with its own chime for ages ' + age, async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await mountWordsetPage(page, {
    cardMarginTop: 320,
    config: age === '0–4' ? { youngChildHome: true } : { middleChildProfile: true, allowStars: false },
    recordLessonStarEffects: true
  });
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/language-learner-tools.css') });
  await page.addStyleTag({ path: wordsetCssPath });
  const meter = page.getByRole('meter', { name: 'Progress' });
  const analyticsCount = () => page.evaluate(() => window.__llAnalyticsRequests.length);
  const resolve = (index, masteredWords) => page.evaluate(({ index, analytics }) => {
    window.__resolveAnalyticsRequest(index, analytics);
  }, { index, analytics: buildAnalytics({ masteredWords, studiedWords: 20, newWords: 0 }) });
  await expect.poll(analyticsCount).toBe(1);
  await resolve(0, 19);
  await expect(meter).toHaveAttribute('aria-valuenow', '4');
  await page.mouse.click(4, 4);
  await page.evaluate(() => window.jQuery(document).trigger('lltools:progress-updated'));
  await expect.poll(analyticsCount).toBe(2);
  await resolve(1, 20);
  await expect(meter).toHaveAttribute('aria-valuenow', '5');
  await expect(meter.locator('.is-star-celebrating')).toHaveCount(5);
  const { notes, bursts } = await page.evaluate(() => window.__lessonStarEffects);
  expect(notes).toHaveLength(4);
  expect(bursts.filter(burst => burst.shapes?.includes('star')))
    .toEqual([expect.objectContaining({ particleCount: 48 })]);
});
}

test('a star earned during Busy Pictures waits for the game to close before celebrating', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await mountWordsetPage(page, {
    cardMarginTop: 40,
    config: { youngChildHome: true },
    recordLessonStarEffects: true
  });
  await page.addStyleTag({ path: wordsetCssPath });
  const meter = page.locator('[data-ll-lesson-progress-stars]');
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(0, payload), buildAnalytics());
  await expect(meter).toHaveAttribute('aria-valuenow', '0');

  await page.mouse.click(4, 4);
  await page.evaluate(() => {
    const dialog = document.createElement('dialog');
    dialog.className = 'll-busy-dialog';
    document.body.append(dialog);
    dialog.showModal();
    window.jQuery(document).trigger('lltools:progress-updated');
  });
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(2);
  await page.evaluate(payload => window.__resolveAnalyticsRequest(1, payload), buildAnalytics({ studiedWords: 1, newWords: 19 }));
  await expect(meter).toHaveAttribute('aria-valuenow', '1');
  expect(await page.evaluate(() => window.__lessonStarEffects)).toEqual({ bursts: [], notes: [], scrolls: [] });
  expect(await page.evaluate(() => {
    const idle = window.LLToolsLessonStars.whenIdle();
    idle?.then(() => { window.__lessonStarEffectFinished = true; });
    return Boolean(idle);
  })).toBe(true);

  await page.evaluate(() => document.querySelector('.ll-busy-dialog').close());
  await expect.poll(() => page.evaluate(() => window.__lessonStarEffects.bursts.length)).toBe(1);
  expect(await page.evaluate(() => window.__lessonStarEffects.notes.length)).toBe(3);
  await expect.poll(() => page.evaluate(() => window.__lessonStarEffectFinished)).toBe(true);
});

test('a large course summary scans the mounted cards once and ignores lazy sort placeholders', async ({ page }) => {
  await mountWordsetPage(page);
  await expect.poll(() => page.evaluate(() => window.__llAnalyticsRequests.length)).toBe(1);

  const metrics = await page.evaluate((payload) => {
    const root = document.querySelector('[data-ll-wordset-page]');
    const card = root.querySelector('.ll-wordset-card');
    const placeholder = card.cloneNode(true);
    placeholder.dataset.llWordsetInlinePlaceholder = 'true';
    card.before(placeholder);
    for (let id = 12; id <= 60; id++) {
      const extra = card.cloneNode(true);
      extra.dataset.catId = String(id);
      card.parentElement.append(extra);
    }
    payload.categories = Array.from({ length: 1200 }, (_, index) => ({ ...payload.categories[0], id: index + 11 }));

    let cardScans = 0;
    const query = root.querySelectorAll;
    root.querySelectorAll = function (selector) {
      if (selector.includes('data-cat-id')) cardScans++;
      return query.call(this, selector);
    };
    window.__resolveAnalyticsRequest(0, payload);
    delete root.querySelectorAll;
    const mastered = '.ll-wordset-card__progress-segment--mastered';
    return {
      cardScans,
      placeholder: placeholder.querySelector(mastered).style.width,
      loaded: [...root.querySelectorAll(mastered)].filter(el => el.style.width === '25%').length
    };
  }, buildAnalytics({ masteredWords: 5, studiedWords: 12, newWords: 8 }));

  expect(metrics.placeholder).toBe('0%');
  expect(metrics.loaded).toBe(50);
  expect(metrics.cardScans).toBeLessThanOrEqual(1);
});

test('offscreen loading progress bars keep the loading mask until real category progress is applied', async ({ page }) => {
  await mountWordsetPage(page);

  await page.evaluate((payload) => {
    window.__nextAnalyticsPayload = payload;
  }, buildAnalytics({ masteredWords: 5, studiedWords: 12, newWords: 8 }));

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);
  await expect.poll(async () => {
    return page.evaluate(() => {
      const request = Array.isArray(window.__llAnalyticsRequests) && window.__llAnalyticsRequests[0]
        ? window.__llAnalyticsRequests[0].request
        : {};
      return {
        summaryOnly: String(request.summary_only ?? ''),
        includeWords: String(request.include_words ?? '')
      };
    });
  }).toEqual({ summaryOnly: '1', includeWords: '0' });

  await expect(page.locator('.ll-wordset-card__progress-track')).toHaveClass(/is-loading/);

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:progress-updated');
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await page.evaluate(() => {
    window.__resolveAnalyticsRequest(1, window.__nextAnalyticsPayload);
  });

  await expect(page.locator('.ll-wordset-card__progress-track')).not.toHaveClass(/is-loading/);

  const widths = await page.evaluate(() => {
    const track = document.querySelector('.ll-wordset-card__progress-track');
    if (!track) {
      return null;
    }

    const readWidth = (selector) => {
      const el = track.querySelector(selector);
      return el ? String(el.style.width || '') : '';
    };

    return {
      mastered: readWidth('.ll-wordset-card__progress-segment--mastered'),
      studied: readWidth('.ll-wordset-card__progress-segment--studied'),
      new: readWidth('.ll-wordset-card__progress-segment--new')
    };
  });

  expect(widths).toEqual({
    mastered: '25%',
    studied: '35%',
    new: '40%'
  });
});

test('stale summary responses stay hidden until the latest loading pass resolves', async ({ page }) => {
  await mountWordsetPage(page);

  await page.evaluate((payload) => {
    window.__nextAnalyticsPayload = payload;
  }, buildAnalytics({ masteredWords: 6, studiedWords: 14, newWords: 6 }));

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:progress-updated');
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({ masteredWords: 5, studiedWords: 12, newWords: 8 }));

  await page.waitForTimeout(120);

  const staleState = await page.evaluate(() => ({
    loading: document.querySelector('[data-ll-wordset-progress-mini-root]')?.classList.contains('is-loading') || false,
    mastered: document.querySelector('[data-ll-progress-mini-mastered]')?.textContent?.trim() || '',
    studied: document.querySelector('[data-ll-progress-mini-studied]')?.textContent?.trim() || '',
    fresh: document.querySelector('[data-ll-progress-mini-new]')?.textContent?.trim() || ''
  }));

  expect(staleState).toEqual({
    loading: true,
    mastered: '0',
    studied: '0',
    fresh: '20'
  });

  await page.evaluate(() => {
    window.__resolveAnalyticsRequest(1, window.__nextAnalyticsPayload);
  });

  await expect(page.locator('[data-ll-wordset-progress-mini-root]')).not.toHaveClass(/is-loading/);

  await expect.poll(async () => {
    return page.evaluate(() => ({
      mastered: document.querySelector('[data-ll-progress-mini-mastered]')?.textContent?.trim() || '',
      studied: document.querySelector('[data-ll-progress-mini-studied]')?.textContent?.trim() || '',
      fresh: document.querySelector('[data-ll-progress-mini-new]')?.textContent?.trim() || ''
    }));
  }).toEqual({
    mastered: '6',
    studied: '8',
    fresh: '6'
  });
});

test('completion burst fires only when new words actually drop to zero', async ({ page }) => {
  await mountWordsetPage(page, {
    trackLoading: false,
    progressWidths: buildCardProgressWidths({
      masteredWords: 10,
      studiedWords: 20,
      newWords: 0
    }),
    config: {
      summaryCounts: {
        mastered: 10,
        studied: 10,
        new: 0,
        starred: 0,
        hard: 0
      },
      summaryCountsDeferred: false
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({ masteredWords: 10, studiedWords: 20, newWords: 0 }));

  await page.waitForTimeout(120);

  await page.evaluate(() => {
    window.__confettiCalls = 0;
    window.jQuery(document).trigger('lltools:progress-updated');
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({ masteredWords: 12, studiedWords: 20, newWords: 0 }));

  await page.waitForTimeout(1400);

  await expect.poll(async () => {
    return page.evaluate(() => window.__confettiCalls || 0);
  }).toBe(0);
});

test('completion burst fires when new words move from above zero to zero', async ({ page }) => {
  await mountWordsetPage(page, {
    trackLoading: false,
    progressWidths: buildCardProgressWidths({
      masteredWords: 4,
      studiedWords: 12,
      newWords: 8
    }),
    config: {
      summaryCounts: {
        mastered: 4,
        studied: 8,
        new: 8,
        starred: 0,
        hard: 0
      },
      summaryCountsDeferred: false
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({ masteredWords: 4, studiedWords: 12, newWords: 8 }));

  await page.waitForTimeout(120);

  await page.evaluate(() => {
    window.__confettiCalls = 0;
    window.jQuery(document).trigger('lltools:progress-updated');
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({ masteredWords: 8, studiedWords: 20, newWords: 0 }));

  await expect.poll(async () => {
    return page.evaluate(() => window.__confettiCalls || 0);
  }, { timeout: 2500 }).toBeGreaterThan(0);
});

test('category progress bars wait for the pill animation to finish before animating', async ({ page }) => {
  await mountWordsetPage(page, {
    cardMarginTop: 320,
    trackLoading: false,
    progressWidths: buildCardProgressWidths({
      masteredWords: 2,
      studiedWords: 8,
      newWords: 12
    }),
    config: {
      summaryCounts: {
        mastered: 2,
        studied: 6,
        new: 12,
        starred: 0,
        hard: 0
      },
      summaryCountsDeferred: false
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(1);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(0, payload);
  }, buildAnalytics({ masteredWords: 2, studiedWords: 8, newWords: 12 }));

  await page.waitForTimeout(120);

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:progress-updated');
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAnalyticsRequests) ? window.__llAnalyticsRequests.length : 0);
  }).toBe(2);

  await page.evaluate((payload) => {
    window.__resolveAnalyticsRequest(1, payload);
  }, buildAnalytics({ masteredWords: 5, studiedWords: 12, newWords: 8 }));

  await expect.poll(async () => {
    return page.evaluate(() => document.querySelector('[data-ll-wordset-progress-mini-root]')?.classList.contains('is-syncing') || false);
  }).toBe(true);

  const overlapState = await page.evaluate(() => ({
    syncing: document.querySelector('[data-ll-wordset-progress-mini-root]')?.classList.contains('is-syncing') || false,
    barUpdating: document.querySelector('.ll-wordset-card__progress-track')?.classList.contains('is-progress-updating') || false
  }));

  expect(overlapState).toEqual({
    syncing: true,
    barUpdating: false
  });

  await expect.poll(async () => {
    return page.evaluate(() => document.querySelector('[data-ll-wordset-progress-mini-root]')?.classList.contains('is-syncing') || false);
  }, { timeout: 2500 }).toBe(false);

  await expect.poll(async () => {
    return page.evaluate(() => document.querySelector('.ll-wordset-card__progress-track')?.classList.contains('is-progress-updating') || false);
  }, { timeout: 1000 }).toBe(true);
});
