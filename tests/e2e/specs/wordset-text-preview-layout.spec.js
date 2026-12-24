const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const wordsetScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-pages.js'),
  'utf8'
);
const wordsetCss = fs.readFileSync(
  path.resolve(__dirname, '../../../css/wordset-pages.css'),
  'utf8'
);

function buildMarkup() {
  return `
    <style>${wordsetCss}</style>
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="main" data-ll-wordset-id="77">
      <section class="ll-wordset-top-actions">
        <div class="ll-wordset-mode-buttons" role="group">
          <button type="button" data-ll-wordset-start-mode data-mode="practice">Practice</button>
          <button type="button" data-ll-wordset-start-mode data-mode="learning">Learn</button>
          <button type="button" data-ll-wordset-start-mode data-mode="listening">Listen</button>
        </div>
        <div class="ll-wordset-next-wrap">
          <div class="ll-wordset-next-shell" data-ll-wordset-next-shell>
            <button type="button" class="ll-wordset-next-card" data-ll-wordset-next aria-live="polite">
              <span class="ll-wordset-next-card__main">
                <span class="ll-wordset-next-card__icon" data-ll-wordset-next-icon></span>
                <span class="ll-wordset-next-card__preview" data-ll-wordset-next-preview></span>
                <span class="ll-wordset-next-card__text" data-ll-wordset-next-text></span>
              </span>
            </button>
            <span class="ll-wordset-next-card__meta">
              <span class="ll-wordset-next-card__count" data-ll-wordset-next-count hidden></span>
              <button type="button" class="ll-wordset-next-remove" data-ll-wordset-next-remove hidden>Remove</button>
            </span>
          </div>
        </div>
      </section>

      <div class="ll-wordset-grid" role="list">
        <article class="ll-wordset-card" role="listitem" data-cat-id="11" data-word-count="9">
          <div class="ll-wordset-card__top">
            <label class="ll-wordset-card__select">
              <input type="checkbox" value="11" data-ll-wordset-select />
              <span class="ll-wordset-card__select-box" aria-hidden="true"></span>
            </label>
            <a class="ll-wordset-card__heading" href="#" aria-label="Geniş Aile 2 - Kuzenler">
              <h2 class="ll-wordset-card__title">Geniş Aile 2 - Kuzenler</h2>
            </a>
            <span class="ll-wordset-card__hide-spacer" aria-hidden="true"></span>
          </div>
          <a class="ll-wordset-card__lesson-link" href="#" aria-label="Geniş Aile 2 - Kuzenler">
            <div class="ll-wordset-card__preview has-text">
              <span class="ll-wordset-preview-item ll-wordset-preview-item--text">
                <span class="ll-wordset-preview-text" dir="auto">Hala oğlu</span>
              </span>
              <span class="ll-wordset-preview-item ll-wordset-preview-item--text">
                <span class="ll-wordset-preview-text" dir="auto">Hala kızı</span>
              </span>
            </div>
          </a>
          <div class="ll-wordset-card__progress" aria-hidden="true">
            <span class="ll-wordset-card__progress-track">
              <span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--new" style="width:100%;"></span>
            </span>
          </div>
        </article>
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
        <button type="button" data-ll-wordset-selection-mode data-mode="learning">Selection Learn</button>
        <button type="button" data-ll-wordset-selection-mode data-mode="listening">Selection Listen</button>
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

function buildConfig() {
  return {
    view: 'main',
    ajaxUrl: '/fake-admin-ajax.php',
    nonce: '',
    isLoggedIn: false,
    wordsetId: 77,
    wordsetSlug: 'preview-wordset',
    wordsetName: 'Preview Wordset',
    links: {
      base: '/wordsets/preview-wordset/',
      progress: '/wordsets/preview-wordset/progress/',
      hidden: '/wordsets/preview-wordset/hidden-categories/',
      settings: '/wordsets/preview-wordset/settings/'
    },
    progressIncludeHidden: false,
    categories: [
      {
        id: 11,
        slug: 'aile',
        name: 'Geniş Aile 2 - Kuzenler',
        translation: 'Geniş Aile 2 - Kuzenler',
        count: 9,
        url: '#',
        mode: 'text_title',
        prompt_type: 'text_title',
        option_type: 'text_title',
        learning_supported: true,
        gender_supported: false,
        aspect_bucket: 'no-image',
        hidden: false,
        preview: [
          {
            type: 'text',
            label: 'Hala oğlu ve hala kızı'
          }
        ],
        has_images: false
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
    nextActivity: {
      mode: 'practice',
      category_ids: [11],
      session_word_ids: [1101, 1102, 1103],
      type: 'review_chunk',
      reason_code: 'review_chunk_balanced',
      details: { chunk_size: 3 }
    },
    recommendationQueue: [],
    analytics: {
      scope: {},
      summary: {},
      daily_activity: { days: [], max_events: 0, window_days: 14 },
      categories: [],
      words: []
    },
    summaryCounts: {
      mastered: 0,
      studied: 0,
      new: 9
    },
    hardWordDifficultyThreshold: 4,
    modeUi: {},
    gender: {
      enabled: false,
      options: [],
      min_count: 2
    },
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
}

async function mountWordsetPreviewHarness(page) {
  const config = buildConfig();

  await page.goto('about:blank');
  await page.setContent(buildMarkup());
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate((bootstrapConfig) => {
    window.llWordsetPageData = bootstrapConfig;
    window.initFlashcardWidget = function () {
      return Promise.resolve();
    };
    window.LLFlashcards = window.LLFlashcards || {};
    window.LLFlashcards.AudioVisualizer = window.LLFlashcards.AudioVisualizer || {};
    window.LLFlashcards.AudioVisualizer.warmup = function () {
      return Promise.resolve(true);
    };

    const $ = window.jQuery;
    $.post = function (_url, request) {
      const deferred = $.Deferred();
      const action = request && request.action ? String(request.action) : '';

      if (action === 'll_user_study_recommendation') {
        deferred.resolve({
          success: true,
          data: {
            next_activity: bootstrapConfig.nextActivity,
            recommendation_queue: []
          }
        });
        return deferred.promise();
      }

      if (action === 'll_get_words_by_category' || action === 'll_get_flashcard_payload_page') {
        deferred.resolve({
          success: true,
          data: action === 'll_get_flashcard_payload_page'
            ? {
                schema: 1,
                rows: [],
                next_cursor: '',
                complete: true
              }
            : []
        });
        return deferred.promise();
      }

      deferred.resolve({ success: true, data: {} });
      return deferred.promise();
    };
  }, config);

  await page.addScriptTag({ content: wordsetScriptSource });
}

test('text-based recommendation preview is single and rectangular while category cards keep their standard grid', async ({ page }) => {
  await mountWordsetPreviewHarness(page);

  await expect.poll(async () => {
    return page.locator('[data-ll-wordset-next-preview] .ll-wordset-next-thumb').count();
  }).toBe(1);

  const metrics = await page.evaluate(() => {
    function collectNext(selector, textSelector) {
      const slot = document.querySelector(selector);
      const text = slot ? slot.querySelector(textSelector) : null;
      if (!slot || !text) {
        return null;
      }
      const slotStyle = window.getComputedStyle(slot);
      const textStyle = window.getComputedStyle(text);
      const lineHeight = parseFloat(textStyle.lineHeight || '0') || 0;
      const paddingY = (parseFloat(textStyle.paddingTop || '0') || 0) + (parseFloat(textStyle.paddingBottom || '0') || 0);
      return {
        slotWidth: Math.round(slot.getBoundingClientRect().width),
        slotHeight: Math.round(slot.getBoundingClientRect().height),
        fontSize: parseFloat(textStyle.fontSize || '0') || 0,
        lineHeight,
        whiteSpace: textStyle.whiteSpace,
        wordBreak: textStyle.wordBreak,
        overflowWrap: textStyle.overflowWrap,
        scrollWidth: Math.ceil(text.scrollWidth || 0),
        clientWidth: Math.ceil(text.clientWidth || 0),
        scrollHeight: Math.ceil(text.scrollHeight || 0),
        maxContentHeight: Math.ceil((lineHeight * 2) + 1),
        actualContentHeight: Math.max(0, Math.ceil((text.scrollHeight || 0) - paddingY)),
        backgroundColor: slotStyle.backgroundColor
      };
    }

    const categoryPreview = document.querySelector('.ll-wordset-card__preview');
    const categoryItems = categoryPreview ? categoryPreview.querySelectorAll('.ll-wordset-preview-item--text') : [];
    const categoryText = categoryPreview ? categoryPreview.querySelector('.ll-wordset-preview-text') : null;
    const categoryTextStyle = categoryText ? window.getComputedStyle(categoryText) : null;
    const title = document.querySelector('.ll-wordset-card__title');
    const titleStyle = title ? window.getComputedStyle(title) : null;

    return {
      nextPreviewClassName: document.querySelector('[data-ll-wordset-next-preview]')?.className || '',
      next: collectNext('.ll-wordset-next-thumb--text', '.ll-wordset-next-thumb__text'),
      category: categoryPreview ? {
        itemCount: categoryItems.length,
        gridTemplateColumns: window.getComputedStyle(categoryPreview).gridTemplateColumns || ''
      } : null,
      categoryText: categoryText && categoryTextStyle ? {
        clientHeight: categoryText.clientHeight || 0,
        lineHeight: parseFloat(categoryTextStyle.lineHeight || '0') || 0
      } : null,
      title: title && titleStyle ? {
        clientHeight: title.clientHeight || 0,
        lineHeight: parseFloat(titleStyle.lineHeight || '0') || 0
      } : null
    };
  });

  expect(metrics.nextPreviewClassName).toContain('ll-wordset-next-card__preview--text-only');
  expect(metrics.next).not.toBeNull();
  expect(metrics.category).not.toBeNull();
  expect(metrics.categoryText).not.toBeNull();
  expect(metrics.title).not.toBeNull();

  expect(metrics.next.slotWidth).toBeGreaterThan(metrics.next.slotHeight);
  expect(metrics.category.itemCount).toBe(2);
  expect(metrics.category.gridTemplateColumns.trim().split(/\s+/).length).toBeGreaterThanOrEqual(2);

  expect(metrics.next.whiteSpace).toBe('normal');
  expect(metrics.next.wordBreak).toBe('normal');
  expect(metrics.next.overflowWrap).toBe('normal');

  expect(metrics.next.fontSize).toBeLessThan(16);
  expect(metrics.next.fontSize).toBeGreaterThan(9);

  expect(metrics.next.scrollWidth).toBeLessThanOrEqual(metrics.next.clientWidth + 1);
  expect(metrics.next.actualContentHeight).toBeLessThanOrEqual(metrics.next.maxContentHeight);
  expect(metrics.categoryText.clientHeight - metrics.categoryText.lineHeight).toBeGreaterThan(0.75);
  expect(metrics.title.clientHeight - metrics.title.lineHeight).toBeGreaterThan(0.75);
});

test('text-based category loading preview keeps rectangular option slots', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent(`
    <style>${wordsetCss}</style>
    <div class="ll-wordset-page">
      <div class="ll-wordset-grid">
        <article class="ll-wordset-card ll-wordset-card--lazy-placeholder" role="listitem" aria-hidden="true">
          <div class="ll-wordset-card__top">
            <span class="ll-wordset-card__select-box" aria-hidden="true"></span>
            <span class="ll-wordset-card__title-skeleton ll-wordset-card__skeleton-line" aria-hidden="true"></span>
            <span class="ll-wordset-card__hide-spacer ll-wordset-card__skeleton-block ll-wordset-card__skeleton-block--icon" aria-hidden="true"></span>
          </div>
          <div class="ll-wordset-card__preview ll-wordset-card__preview--lazy-placeholder has-text" aria-hidden="true">
            <span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span>
            <span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span>
            <span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span>
            <span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span>
          </div>
        </article>
      </div>
    </div>
  `);

  const metrics = await page.evaluate(() => {
    const preview = document.querySelector('.ll-wordset-card__preview.has-text');
    const items = Array.from(preview ? preview.querySelectorAll('.ll-wordset-preview-item--lazy-skeleton') : []);
    const firstRect = items[0] ? items[0].getBoundingClientRect() : null;
    const previewRect = preview ? preview.getBoundingClientRect() : null;
    const firstStyle = items[0] ? window.getComputedStyle(items[0]) : null;

    return {
      itemCount: items.length,
      gridTemplateColumns: preview ? window.getComputedStyle(preview).gridTemplateColumns || '' : '',
      firstWidth: firstRect ? Math.round(firstRect.width) : 0,
      firstHeight: firstRect ? Math.round(firstRect.height) : 0,
      previewHeight: previewRect ? Math.round(previewRect.height) : 0,
      firstMinHeight: firstStyle ? firstStyle.minHeight : ''
    };
  });

  expect(metrics.itemCount).toBe(4);
  expect(metrics.gridTemplateColumns.trim().split(/\s+/).length).toBe(2);
  expect(metrics.firstMinHeight).toBe('42px');
  expect(metrics.firstWidth).toBeGreaterThan(metrics.firstHeight * 2);
  expect(metrics.previewHeight).toBeLessThan(metrics.firstWidth * 1.2);

  const loaded = await page.locator('.ll-wordset-card__preview.has-text').evaluate((preview) => {
    const card = preview.closest('article');
    const root = card.closest('.ll-wordset-page');
    root.setAttribute('data-ll-young-lessons', '');
    const childLoading = preview.getBoundingClientRect().height;
    root.removeAttribute('data-ll-young-lessons');
    card.classList.remove('ll-wordset-card--lazy-placeholder');
    preview.classList.remove('ll-wordset-card__preview--lazy-placeholder');
    preview.innerHTML = ['One', 'Two', 'Three', 'Four'].map(word =>
      `<span class="ll-wordset-preview-item ll-wordset-preview-item--text"><span class="ll-wordset-preview-text">${word}</span></span>`
    ).join('');
    const full = preview.getBoundingClientRect().height;
    [...preview.children].slice(2).forEach(slot => {
      slot.className = 'll-wordset-preview-item ll-wordset-preview-item--empty';
      slot.replaceChildren();
    });
    const sparse = preview.getBoundingClientRect().height;
    root.setAttribute('data-ll-young-lessons', '');
    preview.querySelectorAll('.ll-wordset-preview-item--text').forEach(slot => {
      slot.className = 'll-wordset-preview-item ll-wordset-preview-item--audio';
    });
    return { full, sparse, childLoading, childLoaded: preview.getBoundingClientRect().height };
  });
  expect(loaded.full).toBe(metrics.previewHeight);
  expect(loaded.sparse).toBe(metrics.previewHeight);
  expect(loaded.childLoaded).toBe(loaded.childLoading);
});

test('main category grid keeps three columns across compact laptop widths', async ({ page }) => {
  await page.goto('about:blank');
  await page.setContent(`
    <style>
      html, body { margin: 0; }
      ${wordsetCss}
    </style>
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="main">
      <div class="ll-wordset-grid" role="list" data-ll-wordset-main-grid>
        <article class="ll-wordset-card" role="listitem">One</article>
        <article class="ll-wordset-card" role="listitem">Two</article>
        <article class="ll-wordset-card" role="listitem">Three</article>
        <article class="ll-wordset-card" role="listitem">Four</article>
      </div>
    </div>
  `);

  async function collectGridMetrics(width) {
    await page.setViewportSize({ width, height: 720 });
    return page.locator('[data-ll-wordset-main-grid]').evaluate((grid) => {
      const cards = Array.from(grid.children).map((card) => card.getBoundingClientRect());
      const columns = (window.getComputedStyle(grid).gridTemplateColumns || '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

      return {
        columnCount: columns.length,
        cardWidth: cards[0] ? cards[0].width : 0,
        firstRowTops: cards.slice(0, 3).map((card) => Math.round(card.top)),
        fourthTop: cards[3] ? Math.round(cards[3].top) : 0
      };
    });
  }

  for (const width of [1000, 1126]) {
    const metrics = await collectGridMetrics(width);
    expect(metrics.columnCount).toBe(3);
    expect(new Set(metrics.firstRowTops).size).toBe(1);
    expect(metrics.fourthTop).toBeGreaterThan(metrics.firstRowTops[0]);
    expect(metrics.cardWidth).toBeGreaterThanOrEqual(280);
    expect(metrics.cardWidth).toBeLessThanOrEqual(330);
  }

  const belowCompactLaptopRange = await collectGridMetrics(999);
  expect(belowCompactLaptopRange.columnCount).toBe(2);
});
