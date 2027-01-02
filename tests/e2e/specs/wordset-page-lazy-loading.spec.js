const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const wordsetScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-pages.js'),
  'utf8'
);

const allCategories = [
  {
    id: 11,
    slug: 'fruit',
    name: 'Fruit',
    translation: 'Fruit',
    count: 3,
    url: '#',
    mode: 'image',
    prompt_type: 'audio',
    option_type: 'image',
    learning_supported: true,
    gender_supported: false,
    aspect_bucket: 'ratio:1_1',
    hidden: false,
    preview_deferred: true,
    preview_limit: 2,
    preview_requires_images: true,
    search_text: 'apple elma banana muz pear armut',
    preview: []
  },
  {
    id: 22,
    slug: 'animals',
    name: 'Animals',
    count: 3,
    url: '#',
    listening_supported: false,
    aspect_bucket: 'ratio:1_1',
    preview_deferred: true,
    preview_requires_images: true,
    search_text: 'cat kedi dog kopek bird kus',
    preview: []
  },
  {
    id: 33,
    slug: 'travel',
    name: 'Travel',
    translation: 'Travel',
    count: 3,
    url: '#',
    mode: 'image',
    prompt_type: 'audio',
    option_type: 'image',
    learning_supported: true,
    listening_supported: true,
    gender_supported: false,
    aspect_bucket: 'ratio:1_1',
    hidden: false,
    preview_deferred: true,
    preview_limit: 2,
    preview_requires_images: true,
    search_text: 'plane ucak train tren hotel otel',
    preview: []
  }
];

const hydratedLazyCategories = allCategories.map((category) => {
  if (category.id !== 33) {
    return category;
  }

  return Object.assign({}, category, {
    has_images: true,
    preview_deferred: false,
    preview_aspect_ratio: '1 / 1',
    preview: [
      {
        type: 'image',
        url: 'https://example.test/travel-preview.jpg',
        alt: 'Travel preview',
        ratio: '1 / 1',
        width: 320,
        height: 320
      },
      {
        type: 'image',
        url: 'https://example.test/travel-preview-2.jpg',
        alt: 'Travel preview 2',
        ratio: '1 / 1',
        width: 320,
        height: 320
      }
    ]
  });
});

const lazyContentLesson = {
  type: 'content',
  id: 901,
  title: 'Kucuk Kirmizi Tavuk',
  excerpt: 'A searchable story lesson.',
  media_label: 'Audio lesson',
  category_count: 2
};

const inactiveCategory = {
  id: 44,
  slug: 'numbers',
  name: 'Sayılar, matematik',
  translation: 'Sayılar, matematik',
  count: 2,
  url: '#',
  wordset_id: 77,
  mode: 'text',
  prompt_type: 'audio',
  option_type: 'text',
  learning_supported: false,
  gender_supported: false,
  aspect_bucket: '',
  hidden: false,
  is_public: '0',
  has_images: false,
  can_manage_inactive: true,
  can_hide: true,
  can_delete: true,
  can_preview: true,
  delete_reason: '',
  inactive_action_nonce: 'inactive-action-nonce',
  inactive_action_url: '/wordsets/lazy-wordset/',
  inactive_preview_url: '/wordsets/lazy-wordset/?ll_wordset_inactive_category_action=preview&ll_wordset_inactive_category_wordset_id=77&ll_wordset_inactive_category_id=44&ll_wordset_inactive_category_nonce=inactive-action-nonce',
  public_note: 'Needs word records.',
  search_text: 'sayılar matematik bin yo nim',
  preview: [
    { label: 'Bin yo' },
    { label: 'Nim' }
  ]
};

const uncategorizedVirtualCategory = {
  id: 2147483001,
  slug: 'uncategorized',
  name: 'Uncategorized',
  translation: 'Uncategorized',
  count: 1,
  url: '/wordsets/lazy-wordset/settings/?ll_wordset_tool=editor&ll_editor_category_state=uncategorized',
  wordset_id: 77,
  mode: 'text',
  prompt_type: 'text_title',
  option_type: 'text_title',
  learning_supported: false,
  self_check_supported: false,
  gender_supported: false,
  aspect_bucket: 'no-image',
  hidden: false,
  is_public: '0',
  has_images: false,
  can_manage_inactive: false,
  can_hide: false,
  can_delete: false,
  can_preview: false,
  inactive_action_nonce: '',
  inactive_action_url: '',
  inactive_link_allowed: true,
  is_virtual_category: true,
  virtual_category_type: 'uncategorized',
  public_note_label: 'Manager view',
  public_note: 'Words without a category in this word set.',
  search_text: 'uncategorized orphan word',
  preview: [
    { type: 'text', label: 'Orphan Word' }
  ]
};

function buildCardMarkup(category, options = {}) {
  const cat = category || {};
  const extraStyle = String(options.extraStyle || '').trim();
  const styleAttr = extraStyle ? ` style="${extraStyle}"` : '';
  const trackClass = options.trackLoading
    ? 'll-wordset-card__progress-track is-loading'
    : 'll-wordset-card__progress-track';

  return `
    <article class="ll-wordset-card" role="listitem" data-cat-id="${cat.id}" data-word-count="${cat.count}"${styleAttr}>
      <div class="ll-wordset-card__top">
        <label class="ll-wordset-card__select">
          <input type="checkbox" value="${cat.id}" data-ll-wordset-select />
          <span class="ll-wordset-card__select-box" aria-hidden="true"></span>
        </label>
        <a class="ll-wordset-card__heading" href="#" aria-label="${cat.name}">
          <h2 class="ll-wordset-card__title">${cat.name}</h2>
        </a>
        <span class="ll-wordset-card__hide-spacer" aria-hidden="true"></span>
      </div>
      <div class="ll-wordset-card__progress" aria-hidden="true">
        <span class="${trackClass}">
          <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--mastered" style="width: 0%;"></span>
          <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--studied" style="width: 0%;"></span>
          <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--new" style="width: 100%;"></span>
        </span>
      </div>
    </article>
  `;
}

function buildContentLessonCardMarkup(card) {
  const lesson = card || {};

  return `
    <article class="ll-wordset-card ll-wordset-card--content" role="listitem" data-ll-wordset-card-type="content" data-lesson-id="${lesson.id}">
      <div class="ll-wordset-card__top">
        <span class="ll-wordset-card__content-top-spacer" aria-hidden="true"></span>
        <a class="ll-wordset-card__heading" href="#" aria-label="${lesson.title}">
          <h2 class="ll-wordset-card__title">${lesson.title}</h2>
        </a>
        <span class="ll-wordset-card__content-badge">Main lesson</span>
      </div>
      <a class="ll-wordset-card__lesson-link" href="#" aria-label="${lesson.title}">
        <div class="ll-wordset-card__preview ll-wordset-card__preview--content has-text">
          <div class="ll-wordset-card__content-stage">
            <span class="ll-wordset-card__content-icon-wrap" aria-hidden="true"></span>
            <div class="ll-wordset-card__content-copy">
              <div class="ll-wordset-card__content-pills">
                <span class="ll-wordset-card__content-pill ll-wordset-card__content-pill--media">${lesson.media_label}</span>
                <span class="ll-wordset-card__content-pill ll-wordset-card__content-pill--count">${lesson.category_count} vocab lessons</span>
              </div>
              <p class="ll-wordset-card__content-excerpt">${lesson.excerpt}</p>
            </div>
          </div>
        </div>
      </a>
      <div class="ll-wordset-card__quiz-actions">
        <span class="ll-wordset-card__content-open">Open lesson</span>
      </div>
    </article>
  `;
}

function buildAddCategoryCardMarkup() {
  return `
    <article class="ll-wordset-card ll-wordset-card--add-category" role="listitem" data-ll-wordset-card-type="add-category">
      <a class="ll-wordset-add-category-card" href="/wordsets/lazy-wordset/settings/" aria-label="Add category">
        <span class="ll-wordset-add-category-card__title">Add Category</span>
      </a>
    </article>
  `;
}

function buildInactiveCardMarkup(category) {
  const cat = category || {};

  return `
    <article class="ll-wordset-card ll-wordset-card--inactive" role="listitem" data-cat-id="${cat.id}" data-word-count="${cat.count}" data-ll-wordset-public="0">
      <div class="ll-wordset-card__top">
        <span class="ll-wordset-card__select ll-wordset-card__select--inactive" aria-hidden="true">
          <span class="ll-wordset-card__select-box"></span>
        </span>
        <div class="ll-wordset-card__heading" aria-label="${cat.name}">
          <h2 class="ll-wordset-card__title">${cat.name}</h2>
        </div>
        <span class="ll-wordset-card__hide-spacer" aria-hidden="true"></span>
      </div>
      <div class="ll-wordset-card__lesson-link ll-wordset-card__lesson-link--inactive" aria-label="${cat.name}">
        <div class="ll-wordset-card__preview has-text">
          <span class="ll-wordset-card__text-preview-item">Bin yo</span>
          <span class="ll-wordset-card__text-preview-item">Nim</span>
        </div>
      </div>
      <div class="ll-wordset-card__public-note" role="note">
        <span class="ll-wordset-card__public-note-label">Not public</span>
        <span class="ll-wordset-card__public-note-text">${cat.public_note}</span>
      </div>
    </article>
  `;
}

function buildMarkup(options = {}) {
  // Keep the first card in the configured catalog. Hiding an unknown card
  // collapses its spacer and triggers viewport loading before search starts.
  const firstCategory = options.categories?.[0] || allCategories[0];
  const initialCardsMarkup = options.initialCardsMarkup || buildCardMarkup(firstCategory, { extraStyle: 'margin-top: 1600px;' });

  return `
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="main" data-ll-wordset-id="77">
      <div class="ll-wordset-grid-tools">
        <div class="ll-wordset-progress-search ll-wordset-progress-search--wordset-page">
          <label class="screen-reader-text" for="ll-wordset-page-search-input">Search words or translations</label>
          <input
            id="ll-wordset-page-search-input"
            class="ll-wordset-progress-search__input"
            type="search"
            data-ll-wordset-page-search
            autocomplete="off"
          />
          <span class="ll-wordset-progress-search__loading" data-ll-wordset-page-search-loading hidden aria-hidden="true"></span>
        </div>
      </div>

      <div class="ll-wordset-grid" role="list" data-ll-wordset-main-grid>
        ${initialCardsMarkup}
      </div>

      <div class="ll-wordset-grid-lazy" data-ll-wordset-lazy-root>
        <span class="ll-wordset-grid-lazy__status screen-reader-text" data-ll-wordset-load-more-status aria-live="polite"></span>
        <div class="ll-wordset-grid-lazy__placeholders" data-ll-wordset-load-more-placeholders aria-hidden="true"></div>
        <span class="ll-wordset-grid-lazy__sentinel" data-ll-wordset-load-more-sentinel aria-hidden="true"></span>
      </div>

      <div class="ll-wordset-empty ll-wordset-empty--search" data-ll-wordset-page-search-empty hidden>
        No categories match this search.
      </div>

      <div data-ll-wordset-selection-bar hidden>
        <span data-ll-wordset-selection-text>Select categories to study together</span>
        <button type="button" class="ll-wordset-select-all" data-ll-wordset-select-all hidden>Select all</button>
        <label class="ll-wordset-selection-bar__starred-toggle" hidden>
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
        <button type="button" data-ll-wordset-selection-mode data-mode="self-check">Selection Self Check</button>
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

function buildLazyShells(categories) {
  return (Array.isArray(categories) ? categories : []).slice(1).map((category) => ({
    type: 'category',
    id: category.id
  }));
}

function buildConfig(options = {}) {
  const categories = Array.isArray(options.categories) ? options.categories : allCategories;
  const lazyCards = Object.assign({
    enabled: true,
    nonce: 'lazy-nonce',
    token: 'lazy-token',
    wordsetId: 77,
    previewLimit: 2,
    batchSize: 1,
    requestIdBatchSize: 96,
    initialCount: 1,
    loaded: 1,
    total: categories.length,
    remaining: Math.max(0, categories.length - 1),
    shellBaseOffset: 1,
    shells: buildLazyShells(categories),
    contentShells: []
  }, options.lazyCards || {});
  const i18n = Object.assign({
    selectionLabel: 'Select categories to study together',
    selectionWordsOnly: '%d words',
    selectAll: 'Select all',
    deselectAll: 'Deselect all',
    loadingMoreCards: 'Loading more cards...',
    loadMoreCardsError: 'Could not load more cards right now.',
    hideCategoryAria: 'Hide %s',
    deleteCategoryAria: 'Delete %s',
    categoryManagementAria: 'Category management for %s',
    inactiveDeleteConfirm: 'Delete this category? This cannot be undone.',
    continueDeletionLabel: 'Continue Deletion',
    retryDeletionLabel: 'Retry Deletion',
    notPublicLabel: 'Not public',
    modeLearning: 'Learn',
    modePractice: 'Practice',
    modeListening: 'Listen',
    modeGender: 'Gender',
    modeSelfCheck: 'Self check',
    mainLessonLabel: 'Main lesson',
    openLessonLabel: 'Open lesson',
    modeCategoryAria: '%1$s: %2$s'
  }, options.i18n || {});

  return {
    view: 'main',
    ajaxUrl: Object.prototype.hasOwnProperty.call(options, 'ajaxUrl')
      ? String(options.ajaxUrl || '')
      : '/fake-admin-ajax.php',
    nonce: String(options.nonce || ''),
    isLoggedIn: !!options.isLoggedIn,
    wordsetId: 77,
    wordsetSlug: 'lazy-wordset',
    wordsetName: 'Lazy Wordset',
    links: {
      base: '/wordsets/lazy-wordset/',
      progress: '/wordsets/lazy-wordset/progress/',
      hidden: '/wordsets/lazy-wordset/hidden-categories/',
      settings: '/wordsets/lazy-wordset/settings/'
    },
    initialMainCategorySort: String(options.initialMainCategorySort || ''),
    sortLocale: options.sortLocale || '',
    mainCategorySortCookieName: 'll_wordset_main_sort_test_77',
    progressIncludeHidden: false,
    lessonActivityIcons: options.lessonActivityIcons || {},
    categories,
    visibleCategoryIds: categories.map((category) => category.id),
    hiddenCategoryIds: [],
    state: {
      wordset_id: 77,
      category_ids: [],
      starred_word_ids: [],
      star_mode: 'normal',
      fast_transitions: false
    },
    goals: {
      enabled_modes: ['practice', 'learning', 'listening'],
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
      new: categories.reduce((total, category) => total + (Number.parseInt(category.count, 10) || 0), 0),
      starred: 0,
      hard: 0
    },
    summaryCountsDeferred: options.summaryCountsDeferred === true,
    lazyCards,
    i18n
  };
}

async function mountWordsetPage(page, options = {}) {
  const config = buildConfig(options);
  const remainingCards = Array.isArray(options.remainingCards) ? options.remainingCards : hydratedLazyCategories;
  const analyticsResponse = options.analyticsResponse || {
    scope: {},
    summary: {},
    daily_activity: { days: [], max_events: 0, window_days: 14 },
    categories: [],
    words: []
  };
  const lazyProgressTrackLoading = !!options.lazyProgressTrackLoading;
  const lazyAjaxDelay = Math.max(0, Number.parseInt(options.lazyAjaxDelay, 10) || 40);
  const inactiveActionResponses = Array.isArray(options.inactiveActionResponses) ? options.inactiveActionResponses : [];

  await page.goto('about:blank');
  await page.setViewportSize({ width: 1280, height: 720 });
  await page.setContent(buildMarkup(options));
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(({ config, remainingCards, analyticsResponse, lazyProgressTrackLoading, lazyAjaxDelay, inactiveActionResponses }) => {
    window.llWordsetPageData = config;
    window.alert = function () {};
    window.__llConfirmCalls = 0;
    window.confirm = function () {
      window.__llConfirmCalls++;
      return true;
    };
    try {
      window.localStorage.removeItem('llToolsWordsetMainSort:77');
    } catch (_) {}
    window.__llLazyAjaxCalls = [];
    window.__llInactiveActionAjaxCalls = [];
    window.__llInactivePreviewSubmits = [];
    document.addEventListener('submit', (event) => {
      if (event.target && event.target.matches('[data-ll-wordset-inactive-preview-form]')) {
        event.preventDefault();
        const formData = new FormData(event.target);
        window.__llInactivePreviewSubmits.push({
          action: formData.get('ll_wordset_inactive_category_action'),
          categoryId: Number.parseInt(formData.get('ll_wordset_inactive_category_id'), 10) || 0
        });
      }
    }, true);

    const $ = window.jQuery;
    const normalizeAjaxData = function (raw) {
      if (typeof raw === 'string') {
        const params = {};
        new URLSearchParams(raw).forEach((value, key) => {
          params[key] = value;
        });
        return params;
      }
      return (raw && typeof raw === 'object') ? raw : {};
    };

    $.post = function (_url, request) {
      const deferred = $.Deferred();
      const action = request && request.action ? String(request.action) : '';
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

      deferred.resolve({
        success: true,
        data: {
          analytics: analyticsResponse,
          next_activity: null,
          recommendation_queue: []
        }
      });
      return deferred.promise();
    };

    $.ajax = function (options) {
      const deferred = $.Deferred();
      const data = normalizeAjaxData((options && options.data) || {});
      if (data.action === 'll_tools_wordset_inactive_category_action') {
        window.__llInactiveActionAjaxCalls.push(data);
        const configuredResponse = inactiveActionResponses.length ? inactiveActionResponses.shift() : null;
        window.setTimeout(() => {
          deferred.resolve({
            success: true,
            data: configuredResponse || {
              result: data.ll_wordset_inactive_category_action === 'delete' ? 'deleted' : 'hidden',
              wordset_id: Number.parseInt(data.ll_wordset_inactive_category_wordset_id, 10) || 0,
              category_id: Number.parseInt(data.ll_wordset_inactive_category_id, 10) || 0
            }
          });
        }, 40);
        return deferred.promise();
      }

      window.__llLazyAjaxCalls.push(data);
      const requestedCategoryIds = String(data.category_ids || '')
        .split(',')
        .map((value) => Number.parseInt(value, 10) || 0)
        .filter(Boolean);
      const requestedContentIds = String(data.content_ids || '')
        .split(',')
        .map((value) => Number.parseInt(value, 10) || 0)
        .filter(Boolean);
      const requestedLookup = new Set(requestedCategoryIds);
      const requestedContentLookup = new Set(requestedContentIds);
      const offset = Number.parseInt(data.offset, 10) || 0;
      const count = Math.max(1, Number.parseInt(data.count, 10) || 1);
      const startIndex = Math.max(0, offset);
      const nextCards = requestedCategoryIds.length || requestedContentIds.length
        ? remainingCards.filter((card) => {
          if (card && card.type === 'content') {
            return requestedContentLookup.has(card.id);
          }
          return requestedLookup.has(card.id);
        })
        : remainingCards.slice(startIndex, startIndex + count);
      const html = nextCards.map((card) => {
        if (card && card.type === 'content') {
          return [
            '<article class="ll-wordset-card ll-wordset-card--content" role="listitem" data-ll-wordset-card-type="content" data-lesson-id="' + card.id + '">',
            '  <div class="ll-wordset-card__top">',
            '    <span class="ll-wordset-card__content-top-spacer" aria-hidden="true"></span>',
            '    <a class="ll-wordset-card__heading" href="#" aria-label="' + card.title + '">',
            '      <h2 class="ll-wordset-card__title">' + card.title + '</h2>',
            '    </a>',
            '    <span class="ll-wordset-card__content-badge">Main lesson</span>',
            '  </div>',
            '  <a class="ll-wordset-card__lesson-link" href="#" aria-label="' + card.title + '">',
            '    <div class="ll-wordset-card__preview ll-wordset-card__preview--content has-text">',
            '      <div class="ll-wordset-card__content-stage">',
            '        <span class="ll-wordset-card__content-icon-wrap" aria-hidden="true"></span>',
            '        <div class="ll-wordset-card__content-copy">',
            '          <div class="ll-wordset-card__content-pills">',
            '            <span class="ll-wordset-card__content-pill ll-wordset-card__content-pill--media">' + card.media_label + '</span>',
            '            <span class="ll-wordset-card__content-pill ll-wordset-card__content-pill--count">' + card.category_count + ' vocab lessons</span>',
            '          </div>',
            '          <p class="ll-wordset-card__content-excerpt">' + card.excerpt + '</p>',
            '        </div>',
            '      </div>',
            '    </div>',
            '  </a>',
            '  <div class="ll-wordset-card__quiz-actions">',
            '    <span class="ll-wordset-card__content-open">Open lesson</span>',
            '  </div>',
            '</article>'
          ].join('');
        }

        const trackClass = lazyProgressTrackLoading
          ? 'll-wordset-card__progress-track is-loading'
          : 'll-wordset-card__progress-track';
        const previewItems = Array.isArray(card.preview) ? card.preview : [];
        const hasImages = !!card.has_images || previewItems.some((item) => item && item.type === 'image' && item.url);
        const previewHtml = previewItems.length
          ? previewItems.map((item) => {
            if (item && item.type === 'image' && item.url) {
              return '<span class=\"ll-wordset-preview-item ll-wordset-preview-item--image\">'
                + '<img src=\"' + item.url + '\" alt=\"' + (item.alt || '') + '\" loading=\"lazy\" decoding=\"async\" fetchpriority=\"low\" />'
                + '</span>';
            }
            return '<span class=\"ll-wordset-preview-item ll-wordset-preview-item--text\">'
              + '<span class=\"ll-wordset-preview-text\" dir=\"auto\">' + ((item && item.label) || '') + '</span>'
              + '</span>';
          }).join('')
          : '<span class=\"ll-wordset-preview-item ll-wordset-preview-item--empty\" aria-hidden=\"true\"></span>'
            + '<span class=\"ll-wordset-preview-item ll-wordset-preview-item--empty\" aria-hidden=\"true\"></span>';
        return [
          '<article class=\"ll-wordset-card\" role=\"listitem\" data-cat-id=\"' + card.id + '\" data-word-count=\"' + card.count + '\">',
          '  <div class=\"ll-wordset-card__top\">',
          '    <label class=\"ll-wordset-card__select\">',
          '      <input type=\"checkbox\" value=\"' + card.id + '\" data-ll-wordset-select />',
          '      <span class=\"ll-wordset-card__select-box\" aria-hidden=\"true\"></span>',
          '    </label>',
          '    <a class=\"ll-wordset-card__heading\" href=\"#\" aria-label=\"' + card.name + '\">',
          '      <h2 class=\"ll-wordset-card__title\">' + card.name + '</h2>',
          '    </a>',
          '    <span class=\"ll-wordset-card__hide-spacer\" aria-hidden=\"true\"></span>',
          '  </div>',
          '  <a class=\"ll-wordset-card__lesson-link\" href=\"#\" aria-label=\"' + card.name + '\">',
          '    <div class=\"ll-wordset-card__preview ' + (hasImages ? 'has-images' : 'has-text') + '\">',
          previewHtml,
          '    </div>',
          '  </a>',
          '  <div class=\"ll-wordset-card__progress\" aria-hidden=\"true\">',
          '    <span class=\"' + trackClass + '\">',
          '      <span class=\"ll-wordset-card__progress-segment ll-wordset-card__progress-segment--mastered\" style=\"width: 0%;\"></span>',
          '      <span class=\"ll-wordset-card__progress-segment ll-wordset-card__progress-segment--studied\" style=\"width: 0%;\"></span>',
          '      <span class=\"ll-wordset-card__progress-segment ll-wordset-card__progress-segment--new\" style=\"width: 100%;\"></span>',
          '    </span>',
          '  </div>',
          card.self_check_supported === false ? '<div class="ll-wordset-card__quiz-actions" data-ll-self-check-supported="0"></div>' : '',
          '</article>'
        ].join('');
      }).join('');

      window.setTimeout(() => {
        deferred.resolve({
          success: true,
          data: {
            html,
            categoryIds: nextCards.filter((card) => !card || card.type !== 'content').map((card) => card.id),
            contentIds: nextCards.filter((card) => card && card.type === 'content').map((card) => card.id),
            loaded: (requestedCategoryIds.length || requestedContentIds.length) ? offset : Math.min(remainingCards.length, startIndex + nextCards.length),
            nextOffset: (requestedCategoryIds.length || requestedContentIds.length) ? offset : Math.min(remainingCards.length, startIndex + nextCards.length),
            hasMore: (requestedCategoryIds.length || requestedContentIds.length) ? true : (startIndex + nextCards.length) < remainingCards.length
          }
        });
      }, lazyAjaxDelay);

      return deferred.promise();
    };
  }, {
    config,
    remainingCards,
    analyticsResponse,
    lazyProgressTrackLoading,
    lazyAjaxDelay,
    inactiveActionResponses
  });

  await page.addScriptTag({ content: wordsetScriptSource });
}

test('lazy cards auto-load on scroll without rendering a load button', async ({ page }) => {
  await mountWordsetPage(page, { sortLocale: 'es_ES' });

  await expect(page.locator('[data-ll-wordset-load-more]')).toHaveCount(0);
  await expect(page.locator('.ll-wordset-card[data-cat-id]')).toHaveCount(1);
  await expect(page.locator('.ll-wordset-card--lazy-placeholder')).toHaveCount(1);
  const lazyPlaceholder = page.locator('.ll-wordset-card--lazy-placeholder').first();
  await expect(lazyPlaceholder).toHaveAttribute('data-ll-wordset-lazy-shell-id', '22');
  await expect(lazyPlaceholder.locator('.ll-wordset-card__title')).toHaveText('Animals');
  await expect(page.locator('.ll-wordset-card--lazy-placeholder[data-cat-id]')).toHaveCount(0);
  await expect(page.locator('.ll-wordset-card--lazy-placeholder .ll-wordset-preview-item--lazy-skeleton')).toHaveCount(2);
  await expect.poll(() => lazyPlaceholder.locator('.ll-wordset-card__quiz-btn--loading-preview').evaluateAll(
    (buttons) => buttons.map((button) => button.dataset.mode)
  )).toEqual(['learning', 'practice', 'self-check']);
  await expect(page.locator('[data-ll-wordset-main-grid] > .ll-wordset-card--lazy-placeholder')).toHaveCount(1);
  await expect(page.locator('[data-ll-wordset-load-more-placeholders] > .ll-wordset-card--lazy-placeholder')).toHaveCount(0);
  const initialMainGridOrder = await page.locator('[data-ll-wordset-main-grid] > .ll-wordset-card').evaluateAll((cards) => cards.map((card) => (
    card.getAttribute('data-cat-id') || `shell:${card.getAttribute('data-ll-wordset-lazy-shell-id') || ''}`
  )));
  expect(initialMainGridOrder).toEqual(['11', 'shell:22']);

  await page.mouse.wheel(0, 2000);

  await expect.poll(async () => {
    return page.evaluate(() => document.querySelectorAll('.ll-wordset-card[data-cat-id]').length);
  }).toBe(3);

  await expect(page.locator('.ll-wordset-card--lazy-placeholder')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-lazy-root]')).toBeHidden();
  expect(await page.evaluate(() => window.__llLazyAjaxCalls[0].page_locale)).toBe('es_ES');
});

test('lesson placeholders and search cards display localized names while both titles remain searchable', async ({ page }) => {
  const quiz = {
    ...allCategories[1],
    name: 'Quiz 54.1',
    translation: 'Prueba 54.1',
    url: '/biblical-hebrew/quiz-54-1/',
    preview_deferred: false,
    preview: [{ label: 'Bed' }]
  };
  await mountWordsetPage(page, {
    categories: [allCategories[0], quiz],
    i18n: { selectCategoryAria: 'Seleccionar %s', modePractice: 'Practicar' }
  });

  const placeholder = page.locator('[data-ll-wordset-lazy-shell-id="22"]');
  await expect(placeholder.locator('.ll-wordset-card__title')).toHaveText(quiz.translation);
  const search = page.locator('[data-ll-wordset-page-search]');
  const card = page.locator('.ll-wordset-card[data-cat-id="22"]');
  for (const title of [quiz.translation, quiz.name]) {
    await search.fill(title);
    await expect(card).toBeVisible();
    await expect(card.locator('.ll-wordset-card__title')).toHaveText(quiz.translation);
    await expect(card.locator('.ll-wordset-card__heading')).toHaveAttribute('href', quiz.url);
    await expect(card.locator('.ll-wordset-card__lesson-link')).toHaveAccessibleName(quiz.translation);
    await expect(card.locator('.ll-wordset-card__select')).toHaveAttribute('aria-label', 'Seleccionar Prueba 54.1');
    await expect(card.locator('[data-mode="practice"]')).toHaveAccessibleName('Practicar: Prueba 54.1');
    await search.fill('unrelated');
    await expect(card).toBeHidden();
  }
});

test('client-rendered deferred category cards show useful shells before previews hydrate', async ({ page }) => {
  await mountWordsetPage(page, {
    initialMainCategorySort: 'alpha-asc',
    lazyAjaxDelay: 300
  });

  const animalsCard = page.locator('.ll-wordset-card[data-cat-id="22"]').first();
  await expect(animalsCard.locator('.ll-wordset-card__title')).toHaveText('Animals');
  await expect(animalsCard.locator('.ll-wordset-preview-item--lazy-skeleton')).toHaveCount(2);
  await expect(animalsCard.locator('.ll-wordset-preview-item--empty')).toHaveCount(0);
  await expect.poll(() => animalsCard.locator('.ll-wordset-card__quiz-btn').evaluateAll(
    (buttons) => buttons.map((button) => button.dataset.mode)
  )).toEqual(['learning', 'practice']);
  await expect(animalsCard).not.toHaveAttribute('data-ll-wordset-inline-placeholder', 'true');
});

test('client-rendered category references retain safe URLs and reject executable schemes', async ({ page }) => {
  const safeCategories = allCategories.map((category) => (
    category.id === 22
      ? Object.assign({}, category, {
        card_reference_url: '/most-common-words/',
        card_reference_label: '1000+ word reference'
      })
      : category
  ));

  await mountWordsetPage(page, {
    categories: safeCategories,
    remainingCards: safeCategories,
    initialMainCategorySort: 'alpha-asc',
    i18n: { referenceLabel: 'Reference' }
  });

  const safeCard = page.locator('.ll-wordset-card[data-cat-id="22"]').first();
  await expect(safeCard.locator('.ll-wordset-card__reference-link')).toHaveAttribute(
    'href',
    '/most-common-words/'
  );

  const unsafeCategories = allCategories.map((category) => (
    category.id === 22
      ? Object.assign({}, category, {
        card_reference_url: 'javascript:alert(1)',
        card_reference_label: 'Unsafe reference'
      })
      : category
  ));

  await mountWordsetPage(page, {
    categories: unsafeCategories,
    remainingCards: unsafeCategories,
    initialMainCategorySort: 'alpha-asc',
    i18n: { referenceLabel: 'Reference' }
  });

  const unsafeCard = page.locator('.ll-wordset-card[data-cat-id="22"]').first();
  await expect(unsafeCard.locator('.ll-wordset-card__reference-link')).toHaveCount(0);
});

test('lesson games sit beside quiz controls only on their assigned category', async ({ page }) => {
  const selected = allCategories.map(category => category.id === 22 ? {
    ...category,
    lesson_activities: [
      { id: 'map-labels', icon: 'map', label: 'Poner los nombres', url: '/?ll_lesson_activity=map-labels&ll_activity_lesson=41' },
      { id: 'family-tree', placement: 'level-card', label: 'Solo al final', url: '/games/?ll_game=family-tree' },
      { id: 'family-tree', icon: 'tree', label: 'Bad URL', url: 'javascript:alert(1)' },
      { id: 'family-tree', icon: 'tree', label: 'Wrong site', url: 'https://unrelated.test/' }
    ]
  } : category);
  await mountWordsetPage(page, {
    categories: selected,
    remainingCards: selected,
    lessonActivityIcons: { map: '<svg viewBox="0 0 24 24" aria-hidden="true"></svg>' },
    initialMainCategorySort: 'alpha-asc',
    i18n: { playLessonActivity: 'Jugar a %s' }
  });
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/wordset-pages.css') });
  const actions = page.locator('.ll-wordset-card[data-cat-id="22"] .ll-wordset-card__quiz-actions').first();
  const game = actions.getByRole('link', { name: 'Jugar a Poner los nombres' });
  await expect(game).toHaveAttribute('href', '/?ll_lesson_activity=map-labels&ll_activity_lesson=41');
  await expect(game.locator('svg')).toHaveCount(1);
  await expect(actions.locator('a')).toHaveCount(1);
  await expect(actions.locator('button[data-mode="practice"]')).toBeVisible();
  await expect(page.locator('.ll-wordset-card:not([data-cat-id="22"]) [data-ll-lesson-activity]')).toHaveCount(0);
  await page.setViewportSize({ width: 360, height: 720 });
  await expect(game).toBeVisible();
  const box = await game.boundingBox();
  expect(box.height).toBeGreaterThanOrEqual(44);
  expect(box.x).toBeGreaterThanOrEqual(0);
  expect(box.x + box.width).toBeLessThanOrEqual(360);
});

test('lesson game banners support keyboard navigation and guard against a second tap while opening', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 720 });
  await page.goto('about:blank');
  await page.setContent(`<div class="ll-lesson-activities">
    <a class="ll-lesson-activity ll-lesson-activity--banner" data-ll-lesson-activity="family-tree" href="#play">
      <span class="ll-lesson-activity__icon" aria-hidden="true"></span>
      <span class="ll-lesson-activity__label">Discover the family tree</span>
      <span class="ll-lesson-activity__play" aria-hidden="true"></span>
    </a>
  </div>`);
  await page.addStyleTag({ path: path.resolve(__dirname, '../../../css/content-lesson-pages.css') });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/lesson-activity-links.js') });
  const link = page.getByRole('link', { name: 'Discover the family tree' });
  const box = await link.boundingBox();
  expect(box.x + box.width).toBeLessThanOrEqual(320);
  await page.keyboard.press('Tab');
  await expect(link).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/#play$/);
  await expect(link).toHaveAttribute('aria-busy', 'true');
  const accepted = await link.evaluate(el => el.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true })));
  expect(accepted).toBe(false);
  await page.keyboard.press('Escape');
  await expect(link).not.toHaveAttribute('aria-busy');
  await page.emulateMedia({ media: 'print' });
  await expect(link).toBeHidden();
});

test('lazy-loaded cards resolve stale deferred progress loading state', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: true,
    nonce: 'study-nonce',
    summaryCountsDeferred: true,
    lazyProgressTrackLoading: true,
    initialCardsMarkup: buildCardMarkup(allCategories[0], {
      extraStyle: 'margin-top: 1600px;',
      trackLoading: true
    }),
    analyticsResponse: {
      scope: {},
      summary: {
        total_words: 9,
        mastered_words: 3,
        studied_words: 6,
        new_words: 3,
        hard_words: 0,
        starred_words: 0
      },
      daily_activity: { days: [], max_events: 0, window_days: 14 },
      categories: [
        {
          id: 11,
          label: 'Fruit',
          word_count: 3,
          mastered_words: 1,
          studied_words: 2,
          new_words: 1,
          last_seen_at: ''
        },
        {
          id: 22,
          label: 'Animals',
          word_count: 3,
          mastered_words: 2,
          studied_words: 3,
          new_words: 0,
          last_seen_at: ''
        },
        {
          id: 33,
          label: 'Travel',
          word_count: 3,
          mastered_words: 0,
          studied_words: 1,
          new_words: 2,
          last_seen_at: ''
        }
      ],
      words: []
    }
  });

  await expect(page.locator('.ll-wordset-card[data-cat-id="11"] .ll-wordset-card__progress-track')).not.toHaveClass(/is-loading/);

  await page.mouse.wheel(0, 2000);

  await expect.poll(async () => {
    return page.evaluate(() => document.querySelectorAll('.ll-wordset-card[data-cat-id]').length);
  }).toBe(3);

  const animalsTrack = page.locator('.ll-wordset-card[data-cat-id="22"] .ll-wordset-card__progress-track');
  await expect(animalsTrack).not.toHaveClass(/is-loading/);

  const animalsWidths = await page.evaluate(() => {
    const track = document.querySelector('.ll-wordset-card[data-cat-id="22"] .ll-wordset-card__progress-track');
    const readWidth = (selector) => {
      const segment = track ? track.querySelector(selector) : null;
      return segment ? String(segment.style.width || '') : '';
    };

    return {
      mastered: readWidth('.ll-wordset-card__progress-segment--mastered'),
      studied: readWidth('.ll-wordset-card__progress-segment--studied'),
      fresh: readWidth('.ll-wordset-card__progress-segment--new')
    };
  });

  expect(animalsWidths).toEqual({
    mastered: '66.67%',
    studied: '33.33%',
    fresh: '0%'
  });
});

test('mixed content lesson cards keep order and category-only selection behavior', async ({ page }) => {
  const contentLesson = Object.assign({}, lazyContentLesson, {
    id: 777,
    title: 'Story Bridge',
    excerpt: 'Placed after Fruit and before Animals.',
    media_label: 'Audio lesson',
    category_count: 1
  });
  const orderedMarkup = [
    buildCardMarkup(allCategories[0]),
    buildContentLessonCardMarkup(contentLesson),
    buildCardMarkup(allCategories[1])
  ].join('');

  await mountWordsetPage(page, {
    categories: [allCategories[0], allCategories[1]],
    remainingCards: [],
    initialCardsMarkup: orderedMarkup,
    lazyCards: {
      enabled: false,
      loaded: 3,
      total: 3,
      remaining: 0
    }
  });

  await expect(page.locator('.ll-wordset-grid > .ll-wordset-card .ll-wordset-card__title'))
    .toHaveText(['Fruit', 'Story Bridge', 'Animals']);
  await expect(page.locator('.ll-wordset-card[data-ll-wordset-card-type="content"] [data-ll-wordset-select]'))
    .toHaveCount(0);

  const bar = page.locator('[data-ll-wordset-selection-bar]');
  const boxes = page.locator('[data-ll-wordset-select]');
  await expect(page.getByRole('button', { name: 'Select all', exact: true })).toHaveCount(0);
  await boxes.first().check();
  await bar.getByRole('button', { name: 'Select all', exact: true }).click();
  await expect(page.locator('[data-ll-wordset-select]:checked')).toHaveCount(2);
  await expect(page.locator('[data-ll-wordset-selection-text]')).toHaveText('6 words');
  await bar.getByRole('button', { name: 'Deselect all', exact: true }).click();
  await expect(page.locator('[data-ll-wordset-select]:checked')).toHaveCount(0);
  await expect(bar).toBeHidden();

  await boxes.first().check();
  await bar.getByRole('button', { name: 'Select all', exact: true }).click();

  await page.fill('[data-ll-wordset-page-search]', 'bridge');

  await expect(page.locator('.ll-wordset-card[data-ll-wordset-card-type="content"]')).toBeVisible();
  await expect(page.locator('.ll-wordset-card[data-cat-id]:not([hidden])')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-select]:checked')).toHaveCount(0);
  await expect(page.locator('[data-ll-wordset-selection-bar]')).toBeHidden();
});

test('wordset search removes manager add category card from result grid flow', async ({ page }) => {
  const initialCardsMarkup = [
    buildAddCategoryCardMarkup(),
    buildCardMarkup(allCategories[0]),
    buildCardMarkup(allCategories[1])
  ].join('');

  await mountWordsetPage(page, {
    categories: [allCategories[0], allCategories[1]],
    remainingCards: [],
    initialCardsMarkup,
    lazyCards: {
      enabled: false,
      loaded: 2,
      total: 2,
      remaining: 0
    }
  });

  await expect.poll(async () => page.locator('[data-ll-wordset-main-grid] > .ll-wordset-card').evaluateAll((cards) => cards.map((card) => (
    card.getAttribute('data-ll-wordset-card-type') || card.getAttribute('data-cat-id')
  )))).toEqual(['add-category', '11', '22']);

  await page.fill('[data-ll-wordset-page-search]', 'cat');

  await expect(page.locator('[data-ll-wordset-main-grid] > [data-ll-wordset-card-type="add-category"]'))
    .toHaveCount(0);
  await expect.poll(async () => page.locator('[data-ll-wordset-main-grid] > .ll-wordset-card').evaluateAll((cards) => cards
    .filter((card) => !card.hidden)
    .map((card) => card.getAttribute('data-ll-wordset-card-type') || card.getAttribute('data-cat-id'))))
    .toEqual(['22']);

  await page.fill('[data-ll-wordset-page-search]', '');

  await expect.poll(async () => page.locator('[data-ll-wordset-main-grid] > .ll-wordset-card').evaluateAll((cards) => cards.map((card) => (
    card.getAttribute('data-ll-wordset-card-type') || card.getAttribute('data-cat-id')
  )))).toEqual(['add-category', '11', '22']);
});

test('wordset search hydrates matching unloaded categories with real previews', async ({ page }) => {
  await mountWordsetPage(page, {
    sortLocale: 'es_ES',
    lazyAjaxDelay: 300
  });

  await page.fill('[data-ll-wordset-page-search]', 'hotel');

  await expect.poll(async () => {
    return page.evaluate(() => Array.from(document.querySelectorAll('.ll-wordset-card[data-cat-id]'))
      .filter((card) => !card.hidden)
      .map((card) => Number(card.getAttribute('data-cat-id'))));
  }).toEqual([33]);

  const temporarySearchCard = page.locator('.ll-wordset-card[data-cat-id="33"][data-ll-wordset-search-rendered="true"]');
  await expect(temporarySearchCard.locator('.ll-wordset-card__title')).toHaveText('Travel');
  await expect(temporarySearchCard.locator('.ll-wordset-preview-item--lazy-skeleton')).toHaveCount(2);
  await expect(temporarySearchCard.locator('.ll-wordset-preview-item--empty')).toHaveCount(0);
  await expect.poll(() => temporarySearchCard.locator('.ll-wordset-card__quiz-btn').evaluateAll(
    (buttons) => buttons.map((button) => button.dataset.mode)
  )).toEqual(['learning', 'practice', 'listening']);

  await expect.poll(async () => {
    return page.evaluate(() => window.__llLazyAjaxCalls.map((call) => String(call.category_ids || '')));
  }).toContain('33');
  expect(await page.evaluate(() => window.__llLazyAjaxCalls.find(call => call.category_ids === '33').page_locale)).toBe('es_ES');

  await expect(page.locator('.ll-wordset-card[data-cat-id="33"] .ll-wordset-preview-item--image img').first())
    .toHaveAttribute('src', 'https://example.test/travel-preview.jpg');
  await expect(page.locator('[data-ll-wordset-page-search-empty]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-load-more]')).toHaveCount(0);

  await page.fill('[data-ll-wordset-page-search]', '');

  await expect.poll(async () => {
    return page.evaluate(() => Array.from(document.querySelectorAll('.ll-wordset-card[data-cat-id]'))
      .filter((card) => !card.hidden)
      .map((card) => Number(card.getAttribute('data-cat-id'))));
  }).toEqual([11, 33]);
});

test('a loaded card without a reviewed recording also removes Self Check from the selection', async ({ page }) => {
  await mountWordsetPage(page, {
    remainingCards: hydratedLazyCategories.map(card => ({ ...card, self_check_supported: false }))
  });
  await page.fill('[data-ll-wordset-page-search]', 'hotel');
  const card = page.locator('.ll-wordset-card[data-cat-id="33"]');
  await expect(card.locator('[data-ll-self-check-supported="0"]')).toHaveCount(1);
  await card.locator('[data-ll-wordset-select]').check();
  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="self-check"]')).toBeHidden();
});

test('wordset search hydrates unloaded category matches in bounded chunks', async ({ page }) => {
  const chunkCategories = [
    Object.assign({}, allCategories[0], {
      id: 101,
      name: 'Visible Anchor',
      search_text: 'visible anchor'
    }),
    Object.assign({}, allCategories[1], {
      id: 102,
      name: 'Chunk Alpha',
      search_text: 'shared chunk alpha'
    }),
    Object.assign({}, allCategories[1], {
      id: 103,
      name: 'Chunk Bravo',
      search_text: 'shared chunk bravo'
    }),
    Object.assign({}, allCategories[1], {
      id: 104,
      name: 'Chunk Charlie',
      search_text: 'shared chunk charlie'
    }),
    Object.assign({}, allCategories[1], {
      id: 105,
      name: 'Chunk Delta',
      search_text: 'shared chunk delta'
    })
  ];

  await mountWordsetPage(page, {
    categories: chunkCategories,
    remainingCards: chunkCategories,
    lazyCards: {
      requestIdBatchSize: 2,
      total: chunkCategories.length,
      remaining: chunkCategories.length - 1,
      shells: buildLazyShells(chunkCategories)
    },
    lazyAjaxDelay: 50
  });

  await expect(page.locator('.ll-wordset-card[data-cat-id="101"]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-lazy-shell-id="102"]')).toHaveCount(1);
  expect(await page.evaluate(() => window.__llLazyAjaxCalls)).toEqual([]);
  await page.fill('[data-ll-wordset-page-search]', 'shared chunk');

  await expect.poll(async () => {
    return page.evaluate(() => window.__llLazyAjaxCalls
      .map((call) => String(call.category_ids || ''))
      .filter(Boolean));
  }).toHaveLength(2);

  const categoryCalls = await page.evaluate(() => window.__llLazyAjaxCalls
    .map((call) => String(call.category_ids || ''))
    .filter(Boolean));

  expect(categoryCalls.every((call) => call.split(',').filter(Boolean).length <= 2)).toBe(true);
  expect(categoryCalls.flatMap(call => call.split(',')).sort()).toEqual(['102', '103', '104', '105']);
  for (const category of chunkCategories.slice(1)) {
    const hydrated = page.locator(`.ll-wordset-card[data-cat-id="${category.id}"]:not([data-ll-wordset-search-rendered="true"])`);
    await expect(hydrated.locator('.ll-wordset-card__title')).toHaveText(category.name);
  }
});

test('wordset search hydrates matching unloaded content lessons', async ({ page }) => {
  await mountWordsetPage(page, {
    lazyAjaxDelay: 300,
    remainingCards: [lazyContentLesson],
    lazyCards: {
      total: 2,
      remaining: 1,
      shells: [],
      contentShells: [lazyContentLesson]
    }
  });

  await page.fill('[data-ll-wordset-page-search]', 'kirmizi');

  await expect(page.locator('[data-ll-wordset-page-search-empty]')).toBeHidden();
  await expect.poll(async () => {
    return page.evaluate(() => window.__llLazyAjaxCalls.map((call) => String(call.content_ids || '')));
  }).toContain(String(lazyContentLesson.id));

  const contentCard = page.locator('.ll-wordset-card[data-ll-wordset-card-type="content"][data-lesson-id="901"]');
  await expect(contentCard.locator('.ll-wordset-card__title')).toHaveText('Kucuk Kirmizi Tavuk');
  await expect(contentCard).not.toHaveJSProperty('hidden', true);
  await expect(page.locator('[data-ll-wordset-page-search-empty]')).toBeHidden();
});

test('client-rendered inactive categories include hide and trash controls', async ({ page }) => {
  await mountWordsetPage(page, {
    categories: [allCategories[0], inactiveCategory],
    remainingCards: [],
    isLoggedIn: true,
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 2,
      remaining: 0
    }
  });

  await page.fill('[data-ll-wordset-page-search]', 'matematik');

  const inactiveCard = page.locator('.ll-wordset-card--inactive[data-cat-id="44"]');
  await expect(inactiveCard).toBeVisible();
  await expect(inactiveCard.locator('.ll-wordset-card__inactive-actions')).toHaveCount(1);
  await expect(inactiveCard.locator('.ll-wordset-card__inactive-action--hide')).toHaveCount(1);
  await expect(inactiveCard.locator('.ll-wordset-card__inactive-action--delete')).toBeEnabled();
  await expect(inactiveCard.locator('.ll-wordset-card__hide-spacer')).toHaveCount(0);
  await expect(inactiveCard.locator('[data-ll-wordset-inactive-preview-trigger]')).toHaveCount(2);
  await expect(inactiveCard.locator('.ll-wordset-card__heading--inactive-link')).toHaveAttribute('href', /ll_wordset_inactive_category_action=preview/);
  await expect(inactiveCard.locator('.ll-wordset-card__lesson-link--inactive-link')).toHaveAttribute('href', /ll_wordset_inactive_category_action=preview/);
  await expect(inactiveCard.locator('[data-ll-wordset-inactive-preview-form]')).toHaveCount(1);
  await expect(inactiveCard.locator('.ll-wordset-card__staff-action--preview')).toHaveCount(0);
});

test('client-rendered uncategorized virtual category links to the manager editor without delete controls', async ({ page }) => {
  await mountWordsetPage(page, {
    categories: [allCategories[0], uncategorizedVirtualCategory],
    remainingCards: [],
    isLoggedIn: true,
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 2,
      remaining: 0
    }
  });

  await page.fill('[data-ll-wordset-page-search]', 'orphan');

  const uncategorizedCard = page.locator('.ll-wordset-card--virtual[data-ll-wordset-virtual-category="uncategorized"]');
  await expect(uncategorizedCard).toBeVisible();
  await expect(uncategorizedCard).toHaveClass(/ll-wordset-card--inactive/);
  await expect(uncategorizedCard.locator('.ll-wordset-card__public-note-label')).toHaveText('Manager view');
  await expect(uncategorizedCard.locator('.ll-wordset-card__public-note-text')).toHaveText('Words without a category in this word set.');
  await expect(uncategorizedCard.locator('.ll-wordset-preview-text')).toHaveText('Orphan Word');
  await expect(uncategorizedCard.locator('.ll-wordset-card__inactive-actions')).toHaveCount(0);
  await expect(uncategorizedCard.locator('[data-ll-wordset-select]')).toHaveCount(0);
  await expect(uncategorizedCard.locator('[data-ll-wordset-category-mode]')).toHaveCount(0);
  await expect(uncategorizedCard.locator('.ll-wordset-card__heading--inactive-link')).toHaveAttribute('href', /ll_editor_category_state=uncategorized/);
  await expect(uncategorizedCard.locator('.ll-wordset-card__lesson-link--inactive-link')).toHaveAttribute('href', /ll_editor_category_state=uncategorized/);
});

test('inactive category card body submits preview form without a visible preview button', async ({ page }) => {
  await mountWordsetPage(page, {
    categories: [allCategories[0], inactiveCategory],
    remainingCards: [],
    isLoggedIn: true,
    ajaxUrl: '',
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 2,
      remaining: 0
    }
  });

  await page.fill('[data-ll-wordset-page-search]', 'matematik');
  const inactiveCard = page.locator('.ll-wordset-card--inactive[data-cat-id="44"]');
  await inactiveCard.locator('.ll-wordset-card__lesson-link--inactive-preview').click();

  await expect.poll(async () => {
    return page.evaluate(() => window.__llInactivePreviewSubmits);
  }).toEqual([{ action: 'preview', categoryId: 44 }]);
  await expect(page.locator('.ll-wordset-card__staff-action--preview')).toHaveCount(0);
});

test('inactive preview triggers cannot start a second polling chain during retry delay', async ({ page }) => {
  await mountWordsetPage(page, {
    categories: [allCategories[0], inactiveCategory],
    remainingCards: [],
    isLoggedIn: true,
    inactiveActionResponses: [{
      result: 'preparing',
      category_id: 44,
      retry_after: 1,
      message: 'Preparing preview...'
    }],
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 2,
      remaining: 0
    }
  });

  await page.fill('[data-ll-wordset-page-search]', 'matematik');
  const card = page.locator('.ll-wordset-card--inactive[data-cat-id="44"]');
  const trigger = card.locator('.ll-wordset-card__lesson-link--inactive-preview');
  await trigger.click();
  await expect(card).toHaveAttribute('aria-busy', 'true');
  await expect(trigger).toHaveAttribute('aria-disabled', 'true');

  await trigger.evaluate((element) => {
    element.dispatchEvent(new MouseEvent('click', {
      bubbles: true,
      cancelable: true,
      button: 0
    }));
    element.dispatchEvent(new KeyboardEvent('keydown', {
      bubbles: true,
      cancelable: true,
      key: 'Enter'
    }));
  });
  await page.waitForTimeout(100);

  expect(await page.evaluate(() => window.__llInactiveActionAjaxCalls.length)).toBe(1);
});

test('inactive category preview links keep native new-tab gestures', async ({ page }) => {
  await mountWordsetPage(page, {
    categories: [allCategories[0], inactiveCategory],
    remainingCards: [],
    isLoggedIn: true,
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 2,
      remaining: 0
    }
  });

  await page.fill('[data-ll-wordset-page-search]', 'matematik');
  const previewLink = page.locator('.ll-wordset-card--inactive[data-cat-id="44"] .ll-wordset-card__lesson-link--inactive-preview');
  await expect(previewLink).toHaveAttribute('href', /ll_wordset_inactive_category_action=preview/);

  const ctrlClick = await previewLink.evaluate((link) => {
    const event = new MouseEvent('click', {
      bubbles: true,
      cancelable: true,
      button: 0,
      ctrlKey: true
    });
    const dispatchResult = link.dispatchEvent(event);
    return {
      defaultPrevented: event.defaultPrevented,
      dispatchResult
    };
  });
  expect(ctrlClick).toEqual({ defaultPrevented: false, dispatchResult: true });

  const middleClick = await previewLink.evaluate((link) => {
    const event = new MouseEvent('click', {
      bubbles: true,
      cancelable: true,
      button: 1,
      buttons: 4
    });
    const dispatchResult = link.dispatchEvent(event);
    return {
      defaultPrevented: event.defaultPrevented,
      dispatchResult
    };
  });
  expect(middleClick).toEqual({ defaultPrevented: false, dispatchResult: true });

  await expect.poll(async () => {
    return page.evaluate(() => window.__llInactivePreviewSubmits);
  }).toEqual([]);
});

test('legacy inactive cards missing action controls are repaired on init', async ({ page }) => {
  await mountWordsetPage(page, {
    categories: [inactiveCategory],
    remainingCards: [],
    isLoggedIn: true,
    initialCardsMarkup: buildInactiveCardMarkup(inactiveCategory),
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 1,
      remaining: 0
    }
  });

  const inactiveCard = page.locator('.ll-wordset-card--inactive[data-cat-id="44"]');
  await expect(inactiveCard.locator('.ll-wordset-card__inactive-actions')).toHaveCount(1);
  await expect(inactiveCard.locator('.ll-wordset-card__inactive-action--hide')).toHaveCount(1);
  await expect(inactiveCard.locator('.ll-wordset-card__inactive-action--delete')).toBeEnabled();
  await expect(inactiveCard.locator('.ll-wordset-card__hide-spacer')).toHaveCount(0);
});

test('inactive category hide submits by ajax and removes only that card', async ({ page }) => {
  await mountWordsetPage(page, {
    categories: [inactiveCategory],
    remainingCards: [],
    isLoggedIn: true,
    initialCardsMarkup: buildInactiveCardMarkup(inactiveCategory),
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 1,
      remaining: 0
    }
  });

  const initialUrl = page.url();
  await page.locator('.ll-wordset-card--inactive[data-cat-id="44"] .ll-wordset-card__inactive-action--hide').click();

  await expect.poll(async () => {
    return page.evaluate(() => window.__llInactiveActionAjaxCalls.map((call) => call.ll_wordset_inactive_category_action));
  }).toEqual(['hide']);
  await expect(page.locator('.ll-wordset-card[data-cat-id="44"]')).toHaveCount(0);
  expect(page.url()).toBe(initialUrl);
});

test('inactive category delete submits by ajax and removes only that card', async ({ page }) => {
  const deletableCategory = Object.assign({}, inactiveCategory, {
    id: 45,
    name: 'Empty Draft Category',
    translation: 'Empty Draft Category',
    can_delete: true,
    delete_reason: '',
    public_note: 'No words yet.',
    search_text: 'empty draft category'
  });

  await mountWordsetPage(page, {
    categories: [deletableCategory],
    remainingCards: [],
    isLoggedIn: true,
    initialCardsMarkup: buildInactiveCardMarkup(deletableCategory),
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 1,
      remaining: 0
    }
  });

  const initialUrl = page.url();
  await page.locator('.ll-wordset-card--inactive[data-cat-id="45"] .ll-wordset-card__inactive-action--delete').click();

  await expect.poll(async () => {
    return page.evaluate(() => window.__llInactiveActionAjaxCalls.map((call) => call.ll_wordset_inactive_category_action));
  }).toEqual(['delete']);
  await expect(page.locator('.ll-wordset-card[data-cat-id="45"]')).toHaveCount(0);
  expect(page.url()).toBe(initialUrl);
});

test('inactive category durable delete keeps progress card until a later batch completes', async ({ page }) => {
  const deletableCategory = Object.assign({}, inactiveCategory, {
    id: 46,
    name: 'Durable Draft Category',
    translation: 'Durable Draft Category',
    can_delete: true,
    delete_reason: '',
    public_note: 'Needs cleanup.',
    search_text: 'durable draft category'
  });
  await mountWordsetPage(page, {
    categories: [deletableCategory],
    remainingCards: [],
    isLoggedIn: true,
    initialCardsMarkup: buildInactiveCardMarkup(deletableCategory),
    inactiveActionResponses: [
      {
        result: 'deleting',
        wordset_id: 77,
        category_id: 46,
        deletion_status: 'running',
        deletion_progress: { processed: 1, total: 3, percent: 33 },
        deletion_message: 'Deletion in progress: 1 of 3 linked items processed.',
        message: 'Deletion in progress: 1 of 3 linked items processed.'
      },
      {
        result: 'deleted',
        wordset_id: 77,
        category_id: 46,
        deletion_status: 'complete'
      }
    ],
    lazyCards: {
      enabled: false,
      loaded: 1,
      total: 1,
      remaining: 0
    }
  });

  const card = page.locator('.ll-wordset-card--inactive[data-cat-id="46"]');
  await card.locator('.ll-wordset-card__inactive-action--delete').click();
  await expect(card).toBeVisible();
  await expect(card).toHaveAttribute('data-ll-wordset-deletion-status', 'running');
  await expect(card.locator('.ll-wordset-card__public-note')).toHaveAttribute('role', 'status');
  await expect(card.locator('.ll-wordset-card__public-note')).toHaveAttribute('aria-live', 'polite');
  await expect(card.locator('.ll-wordset-card__public-note-text')).toHaveText('Deletion in progress: 1 of 3 linked items processed.');
  await expect(card.locator('.ll-wordset-card__inactive-action--hide')).toBeDisabled();
  await expect(card.locator('.ll-wordset-card__inactive-action--delete')).toHaveAttribute('aria-label', 'Continue Deletion: Durable Draft Category');
  await expect(card.locator('.ll-wordset-card__inactive-action-form[data-ll-wordset-card-confirm]')).toHaveCount(0);
  await expect(card.locator('[data-ll-wordset-inactive-preview-trigger]')).toHaveCount(0);
  expect(await page.evaluate(() => window.__llConfirmCalls)).toBe(1);

  await card.locator('.ll-wordset-card__inactive-action--delete').click();
  await expect.poll(async () => page.evaluate(() => window.__llInactiveActionAjaxCalls.length)).toBe(2);
  await expect(page.locator('.ll-wordset-card[data-cat-id="46"]')).toHaveCount(0);
  expect(await page.evaluate(() => window.__llConfirmCalls)).toBe(1);
});
