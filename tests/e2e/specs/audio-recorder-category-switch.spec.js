const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { microphoneOption } = require('../helpers/audio-recorder-fixture');

const recorderJsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/audio-recorder.js'),
  'utf8'
);
const recorderCssSource = fs.readFileSync(
  path.resolve(__dirname, '../../../css/recording-interface.css'),
  'utf8'
);
const wordsetPagesCssSource = fs.readFileSync(
  path.resolve(__dirname, '../../../css/wordset-pages.css'),
  'utf8'
);
const onePixelPngDataUrl = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+tmP8AAAAASUVORK5CYII=';

function buildRecorderMarkup(view = 'category', fullScreen = false) {
  const isOverview = view === 'overview';
  const categoryOverviewMarkup = isOverview ? `
      <section class="ll-recorder-category-overview" data-ll-recorder-category-overview aria-busy="true">
        <div data-ll-recorder-category-grid>
          <a class="ll-wordset-card ll-wordset-card--lazy-placeholder ll-wordset-recorder-queue-category-card ll-wordset-recorder-queue-category-card--loading ll-recorder-category-card" data-recorder-queue-category="trees" data-recorder-queue-category-name="Tree varieties" data-ll-recorder-queue-summary-placeholder="true" href="/record/?ll_record_wordset=11&ll_record_category=trees" aria-label="Tree varieties" aria-busy="true"><span class="ll-wordset-card__top ll-wordset-recorder-queue-category-card__top"><span class="ll-wordset-card__title ll-wordset-recorder-queue-category__name">Tree varieties</span><span class="ll-wordset-settings-card__pill ll-wordset-recorder-queue-category-card__count-skeleton" aria-hidden="true"></span></span><span class="ll-wordset-card__lesson-link ll-wordset-recorder-queue-category-card__preview-link" aria-hidden="true"><span class="ll-wordset-card__preview ll-wordset-recorder-queue-category__preview has-images"><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span></span></span></a>
          <a class="ll-wordset-card ll-wordset-card--lazy-placeholder ll-wordset-recorder-queue-category-card ll-wordset-recorder-queue-category-card--loading ll-recorder-category-card" data-recorder-queue-category="baby-animals" data-recorder-queue-category-name="Baby animals" data-ll-recorder-queue-summary-placeholder="true" href="/record/?ll_record_wordset=11&ll_record_category=baby-animals" aria-label="Baby animals" aria-busy="true"><span class="ll-wordset-card__top ll-wordset-recorder-queue-category-card__top"><span class="ll-wordset-card__title ll-wordset-recorder-queue-category__name">Baby animals</span><span class="ll-wordset-settings-card__pill ll-wordset-recorder-queue-category-card__count-skeleton" aria-hidden="true"></span></span><span class="ll-wordset-card__lesson-link ll-wordset-recorder-queue-category-card__preview-link" aria-hidden="true"><span class="ll-wordset-card__preview ll-wordset-recorder-queue-category__preview has-images"><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span></span></span></a>
          <a class="ll-wordset-card ll-wordset-card--lazy-placeholder ll-wordset-recorder-queue-category-card ll-wordset-recorder-queue-category-card--loading ll-recorder-category-card" data-recorder-queue-category="colors" data-recorder-queue-category-name="Colors" data-ll-recorder-queue-summary-placeholder="true" href="/record/?ll_record_wordset=11&ll_record_category=colors" aria-label="Colors" aria-busy="true"><span class="ll-wordset-card__top ll-wordset-recorder-queue-category-card__top"><span class="ll-wordset-card__title ll-wordset-recorder-queue-category__name">Colors</span><span class="ll-wordset-settings-card__pill ll-wordset-recorder-queue-category-card__count-skeleton" aria-hidden="true"></span></span><span class="ll-wordset-card__lesson-link ll-wordset-recorder-queue-category-card__preview-link" aria-hidden="true"><span class="ll-wordset-card__preview ll-wordset-recorder-queue-category__preview has-images"><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span></span></span></a>
          <a class="ll-wordset-card ll-wordset-card--lazy-placeholder ll-wordset-recorder-queue-category-card ll-wordset-recorder-queue-category-card--loading ll-recorder-category-card" data-recorder-queue-category="foods" data-recorder-queue-category-name="Foods" data-ll-recorder-queue-summary-placeholder="true" href="/record/?ll_record_wordset=11&ll_record_category=foods" aria-label="Foods" aria-busy="true"><span class="ll-wordset-card__top ll-wordset-recorder-queue-category-card__top"><span class="ll-wordset-card__title ll-wordset-recorder-queue-category__name">Foods</span><span class="ll-wordset-settings-card__pill ll-wordset-recorder-queue-category-card__count-skeleton" aria-hidden="true"></span></span><span class="ll-wordset-card__lesson-link ll-wordset-recorder-queue-category-card__preview-link" aria-hidden="true"><span class="ll-wordset-card__preview ll-wordset-recorder-queue-category__preview has-images"><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span></span></span></a>
          <a class="ll-wordset-card ll-wordset-card--lazy-placeholder ll-wordset-recorder-queue-category-card ll-wordset-recorder-queue-category-card--loading ll-recorder-category-card" data-recorder-queue-category="places" data-recorder-queue-category-name="Places" data-ll-recorder-queue-summary-placeholder="true" href="/record/?ll_record_wordset=11&ll_record_category=places" aria-label="Places" aria-busy="true"><span class="ll-wordset-card__top ll-wordset-recorder-queue-category-card__top"><span class="ll-wordset-card__title ll-wordset-recorder-queue-category__name">Places</span><span class="ll-wordset-settings-card__pill ll-wordset-recorder-queue-category-card__count-skeleton" aria-hidden="true"></span></span><span class="ll-wordset-card__lesson-link ll-wordset-recorder-queue-category-card__preview-link" aria-hidden="true"><span class="ll-wordset-card__preview ll-wordset-recorder-queue-category__preview has-images"><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span><span class="ll-wordset-preview-item ll-wordset-preview-item--lazy-skeleton"></span></span></span></a>
        </div>
        <span data-ll-recorder-category-more aria-hidden="true">&hellip;</span>
        <p data-ll-recorder-category-empty hidden>No words currently need recordings.</p>
        <span data-ll-recorder-category-status></span>
        <button type="button" data-ll-recorder-category-retry hidden>Retry</button>
      </section>
  ` : '';

  const focusedHeaderMarkup = !isOverview ? `
        <a class="ll-recorder-category-back" href="https://ll-recorder-fixture.test/record/?ll_record_wordset=11" data-ll-recorder-category-back aria-label="Back to categories">
          <span class="ll-recorder-category-back__icon" aria-hidden="true">
            <svg viewBox="0 0 16 16" focusable="false" aria-hidden="true">
              <path d="M9.8 3.2L5 8l4.8 4.8" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
          </span>
          <span class="ll-recorder-category-back__label">Back to categories</span>
        </a>
        <div class="ll-recording-progress">
          <span class="ll-current-num">1</span>
          <span aria-hidden="true">/</span>
          <span class="ll-total-num">1</span>
        </div>
        <input type="hidden" id="ll-category-select" value="baby-animals" />
  ` : '';

  const focusedRecorderMarkup = !isOverview ? `
      <div class="ll-recording-main" style="display:flex;">
        <div class="ll-recording-image-container">
          <div class="flashcard-container flashcard-size-small">
            <img id="ll-current-image" class="quiz-image" alt="" />
          </div>
          <p id="ll-image-title" class="ll-image-title" dir="auto"></p>
          <p id="ll-image-translation" class="ll-image-translation" dir="auto" hidden></p>
          <p id="ll-image-category" class="ll-image-category"></p>
        </div>

        <div class="ll-recording-controls-column">
          <div class="ll-recording-type-selector">
            <label for="ll-recording-type">Recording Type</label>
            <select id="ll-recording-type"></select>
          </div>
          <div id="ll-recording-prompt" class="ll-recording-prompt" hidden></div>
          <div class="ll-recording-buttons">
            <button type="button" id="ll-record-btn" class="ll-btn ll-btn-record" title="Record"></button>
            <button type="button" id="ll-skip-btn" class="ll-btn ll-btn-skip" title="Skip">
              <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><path d="M6 18l8.5-6L6 6v12zM16 6v12h2V6h-2z"/></svg>
            </button>
            <button type="button" id="ll-hide-btn" class="ll-btn ll-btn-hide" aria-label="Hide this word">
              <svg viewBox="0 0 64 64" width="20" height="20" fill="none" stroke="currentColor" stroke-width="3.5"><path d="M6 32C14 26 22 22 32 22s18 4 26 10c-8 6-16 10-26 10S14 38 6 32Zm10 16 32-32"/><circle cx="32" cy="32" r="7"/></svg>
            </button>
          </div>
          <div id="ll-recording-indicator" class="ll-recording-indicator" style="display:none;">
            <span id="ll-recording-meter"></span>
            <span id="ll-recording-timer">0:00</span>
          </div>
          ${microphoneOption}
          <div id="ll-playback-controls" class="ll-playback-controls" style="display:none;">
            <audio id="ll-playback-audio" controls></audio>
            <div class="ll-playback-actions">
              <button type="button" id="ll-redo-btn" class="ll-btn ll-btn-secondary" title="Record again"></button>
              <button type="button" id="ll-submit-btn" class="ll-btn ll-btn-primary" title="Save and continue"></button>
            </div>
          </div>
          <div id="ll-upload-status" class="ll-upload-status"></div>
        </div>
      </div>

      <div class="ll-recording-complete" style="display:none;">
        <h2>Done</h2>
        <p><span class="ll-completed-count"></span> recordings completed</p>
      </div>

      <div id="ll-upload-feedback" hidden>
        <span id="ll-upload-feedback-label"></span>
        <span id="ll-upload-feedback-value" hidden></span>
        <span id="ll-upload-progress-fill"></span>
      </div>
  ` : '';

  return `
    ${fullScreen ? '<header style="height: 180px"><button id="outside-recorder">Site header</button></header><dialog class="ll-recorder-workspace" open aria-label="Record Audio">' : ''}
    <div class="ll-recording-interface">
      <div class="ll-recording-header">
        ${focusedHeaderMarkup}
        ${fullScreen ? '<details class="ll-recorder-workspace-menu"><summary class="ll-recorder-workspace-menu__toggle" aria-label="Tools">…</summary><div class="ll-recorder-workspace-menu__content">' : ''}
        <select id="ll-wordset-select">
          <option value="11" selected>Test wordset</option>
        </select>
        ${fullScreen ? '</div></details>' : ''}
      </div>

      ${categoryOverviewMarkup}
      ${focusedRecorderMarkup}
    </div>
    ${fullScreen ? '</dialog><footer style="height: 800px">Site footer</footer>' : ''}
  `;
}

function buildQueueItem(categorySlug, categoryName, title, overrides = {}) {
  return Object.assign({
    id: 0,
    title,
    image_url: '',
    category_name: categoryName,
    category_slug: categorySlug,
    word_id: 101,
    word_title: title,
    word_translation: '',
    use_word_display: true,
    missing_types: ['isolation'],
    existing_types: [],
    prompt_types: ['isolation'],
    my_existing_types: [],
    is_text_only: true
  }, overrides);
}

async function mountRecorder(page, options = {}) {
  const view = options.categoryOverview ? 'overview' : 'category';
  const initialUrl = options.initialUrl
    || (view === 'overview'
      ? 'https://ll-recorder-fixture.test/record/?ll_record_wordset=11&ll_record_word=999'
      : 'https://ll-recorder-fixture.test/record/?ll_record_wordset=11&ll_record_category=baby-animals');
  await page.context().route('https://ll-recorder-fixture.test/**', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto(initialUrl);
  await page.setContent(buildRecorderMarkup(view, !!options.fullScreen));
  if (options.spaceCategoryOverviewPlaceholders) {
    await page.evaluate(() => {
      const grid = document.querySelector('[data-ll-recorder-category-grid]');
      if (!grid) return;
      grid.style.position = 'relative';
      grid.style.height = '9000px';
      Array.from(grid.querySelectorAll('[data-ll-recorder-queue-summary-placeholder="true"]')).forEach((placeholder, index) => {
        placeholder.style.position = 'absolute';
        placeholder.style.insetInline = '0';
        placeholder.style.top = `${index * 1800}px`;
        placeholder.style.height = '120px';
      });
    });
  }

  await page.evaluate(({ categoryPages, categoryResponseDelays, categoryBodyDelays, categoryNativeFailures, categoryFailures, categoryOverviewResponse, categoryOverviewResponses, categoryOverviewDelay, categoryOverviewBodyDelay }) => {
    window.__requestedCategories = [];
    window.__requestedCategoryPages = [];
    window.__requestedQueueCursors = [];
    window.__categoryPages = categoryPages || {};
    window.__categoryResponseDelays = categoryResponseDelays || {};
    window.__categoryBodyDelays = categoryBodyDelays || {};
    window.__categoryNativeFailures = categoryNativeFailures || {};
    window.__categoryFailures = categoryFailures || {};
    window.__categoryOverviewResponse = categoryOverviewResponse || null;
    window.__categoryOverviewResponses = Array.isArray(categoryOverviewResponses) ? categoryOverviewResponses : null;
    window.__categoryOverviewDelay = Math.max(0, Number(categoryOverviewDelay) || 0);
    window.__categoryOverviewBodyDelay = Math.max(0, Number(categoryOverviewBodyDelay) || 0);
    window.__categoryOverviewRequests = [];
    window.__categoryOverviewTypeScopes = [];
    window.sessionStorage.setItem('ll-recorder-fixture-queue-requests', '0');
    window.sessionStorage.setItem('ll-recorder-fixture-overview-requests', '0');

    const makeJsonResponse = (payload, bodyDelay = 0) => ({
      ok: true,
      status: 200,
      statusText: 'OK',
      headers: {
        get(name) {
          return String(name || '').toLowerCase() === 'content-type' ? 'application/json' : null;
        }
      },
      async json() {
        if (bodyDelay > 0) {
          await new Promise(resolve => setTimeout(resolve, bodyDelay));
        }
        return payload;
      }
    });

    window.fetch = (url, options = {}) => {
      const body = options.body;
      const action = body && typeof body.get === 'function' ? String(body.get('action') || '') : '';
      if (action === 'll_tools_recorder_queue_summaries') {
        window.sessionStorage.setItem(
          'll-recorder-fixture-overview-requests',
          String((parseInt(window.sessionStorage.getItem('ll-recorder-fixture-overview-requests'), 10) || 0) + 1)
        );
        window.__categoryOverviewRequests.push(body.getAll('category_slugs[]').map(String));
        const requestIndex = window.__categoryOverviewRequests.length - 1;
        window.__categoryOverviewTypeScopes.push({
          include: String(body.get('include_recording_types') || ''),
          exclude: String(body.get('exclude_recording_types') || '')
        });
        const configuredResponse = window.__categoryOverviewResponses
          ? window.__categoryOverviewResponses[Math.min(requestIndex, window.__categoryOverviewResponses.length - 1)]
          : window.__categoryOverviewResponse;
        const response = makeJsonResponse({
          success: true,
          data: configuredResponse || {
            cards: [],
            resolvedSlugs: [],
            pendingSlugs: []
          }
        }, window.__categoryOverviewBodyDelay);
        return window.__categoryOverviewDelay > 0
          ? new Promise(resolve => setTimeout(() => resolve(response), window.__categoryOverviewDelay))
          : Promise.resolve(response);
      }
      if (action === 'll_get_images_for_recording') {
        window.sessionStorage.setItem(
          'll-recorder-fixture-queue-requests',
          String((parseInt(window.sessionStorage.getItem('ll-recorder-fixture-queue-requests'), 10) || 0) + 1)
        );
        const category = String(body.get('category') || '');
        const page = String(body.get('category_page') || '1');
        window.__requestedCategories.push(category);
        window.__requestedCategoryPages.push(`${category}:${page}`);
        window.__requestedQueueCursors.push(String(body.get('queue_cursor') || ''));
        const configuredPageConfig = window.__categoryPages?.[category]?.[page];
        const configuredPage = Array.isArray(configuredPageConfig)
          ? configuredPageConfig.shift()
          : configuredPageConfig;
        const configuredDelayConfig = window.__categoryResponseDelays?.[category]?.[page];
        const configuredDelay = Array.isArray(configuredDelayConfig)
          ? configuredDelayConfig.shift()
          : configuredDelayConfig;
        const configuredFailure = window.__categoryFailures?.[category]?.[page];
        const nativeFailureConfig = window.__categoryNativeFailures?.[category]?.[page];
        const nativeFailure = Array.isArray(nativeFailureConfig) ? nativeFailureConfig.shift() : nativeFailureConfig;
        if (nativeFailure && !nativeFailure.body) { return Promise.reject(new TypeError(String(nativeFailure))); }
        if (configuredFailure) {
          return Promise.resolve(makeJsonResponse({
            success: false,
            data: String(configuredFailure)
          }));
        }
        if (configuredPage) {
          const bodyDelayConfig = window.__categoryBodyDelays?.[category]?.[page];
          const bodyDelay = Array.isArray(bodyDelayConfig) ? bodyDelayConfig.shift() : bodyDelayConfig;
          const response = makeJsonResponse({
            success: true,
            data: configuredPage
          }, Number(bodyDelay) || 0);
          if (nativeFailure && nativeFailure.body) {
            response.json = async () => { throw new SyntaxError(nativeFailure.message); };
          }
          return configuredDelay > 0
            ? new Promise(resolve => setTimeout(() => resolve(response), configuredDelay))
            : Promise.resolve(response);
        }
        if (category === 'ağaç-çeşitleri') {
          return Promise.resolve(makeJsonResponse({
            success: true,
            data: {
              images: [],
              recording_types: [],
              pagination: {
                category,
                page: 1,
                per_page: 1,
                has_more: false
              }
            }
          }));
        }
        return Promise.resolve(makeJsonResponse({
          success: true,
          data: {
            images: [{
              id: 0,
              title: 'calf',
              image_url: '',
              category_name: 'Baby animals',
              category_slug: 'baby-animals',
              word_id: 102,
              word_title: 'calf',
              word_translation: '',
              use_word_display: true,
              missing_types: ['isolation'],
              existing_types: [],
              prompt_types: ['isolation'],
              my_existing_types: [],
              is_text_only: true
            }],
            recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
            pagination: {
              category,
              page: Number(page) || 1,
              per_page: 1,
              has_more: false
            }
          }
        }));
      }
      return Promise.resolve(makeJsonResponse({ success: true, data: {} }));
    };

    try {
      Object.defineProperty(navigator, 'mediaDevices', {
        value: {
          async getUserMedia() {
            return { getTracks: () => [{ stop() {} }] };
          },
          async enumerateDevices() {
            return [{ kind: 'audioinput', deviceId: 'fake-mic', label: 'Fake Mic' }];
          }
        },
        configurable: true
      });
    } catch (_) {
      navigator.mediaDevices = {
        async getUserMedia() {
          return { getTracks: () => [{ stop() {} }] };
        },
        async enumerateDevices() {
          return [{ kind: 'audioinput', deviceId: 'fake-mic', label: 'Fake Mic' }];
        }
      };
    }
  }, {
    categoryPages: options.categoryPages || null,
    categoryResponseDelays: options.categoryResponseDelays || null,
    categoryBodyDelays: options.categoryBodyDelays || null,
    categoryNativeFailures: options.categoryNativeFailures || null,
    categoryFailures: options.categoryFailures || null,
    categoryOverviewResponse: options.categoryOverviewResponse || null,
    categoryOverviewResponses: options.categoryOverviewResponses || null,
    categoryOverviewDelay: Number(options.categoryOverviewDelay) || 0,
    categoryOverviewBodyDelay: Number(options.categoryOverviewBodyDelay) || 0
  });

  const initialImages = Array.isArray(options.initialImages)
    ? options.initialImages
    : (view === 'overview'
      ? []
      : [options.initialImage || buildQueueItem('baby-animals', 'Baby animals', 'calf')]);
  await page.evaluate(({ initialImages, hideRecorderText, categoryQueue, categoryOverview, catalogComplete, categoryOverviewBatchSize, categoryOverviewMaxAutoRetries, categoryOverviewShowAllCategories, categoryOverviewGeneration, includeTypes, excludeTypes, requestTimeoutMs, view, fullScreen }) => {
    const recordingTypes = [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }];
    if (fullScreen) {
      recordingTypes.push(
        { slug: 'introduction', name: 'Introduction', label: 'Introduction', icon: '' },
        { slug: 'question', name: 'Question', label: 'Question', icon: '' }
      );
    }
    window.ll_recorder_data = {
      ajax_url: '/wp-admin/admin-ajax.php',
      nonce: 'test-nonce',
      images: initialImages,
      available_categories: {
        'trees': 'Tree varieties',
        'baby-animals': 'Baby animals',
        'colors': 'Colors',
        'foods': 'Foods',
        'places': 'Places'
      },
      view,
      language: '',
      target_text_language: 'zza',
      translation_text_language: 'tr',
      wordset: '',
      wordset_ids: [11],
      sort_locale: 'tr_TR',
      hide_name: !!hideRecorderText,
      hide_recorder_text: !!hideRecorderText,
      recording_types: recordingTypes,
      recording_type_order: recordingTypes.map(type => type.slug),
      recording_type_icons: { default: '' },
      allow_new_words: false,
      assembly_enabled: false,
      deepl_enabled: false,
      user_display_name: 'Recorder Tester',
      require_all_types: true,
      initial_category: view === 'overview' ? '' : 'baby-animals',
      include_types: includeTypes,
      exclude_types: excludeTypes,
      auto_process_recordings: false,
      request_timeout_ms: requestTimeoutMs,
      category_queue: categoryQueue || (view === 'overview' ? {
        category: '',
        page: 1,
        per_page: 1,
        has_more: false
      } : {
          category: 'baby-animals',
          page: 1,
          per_page: 1,
          has_more: false
        }),
      category_overview: categoryOverview ? {
        enabled: true,
         action: 'll_tools_recorder_queue_summaries',
         batch_size: categoryOverviewBatchSize,
         max_auto_retries: categoryOverviewMaxAutoRetries,
         show_all_categories: categoryOverviewShowAllCategories,
         catalog_complete: catalogComplete,
         generation: categoryOverviewGeneration
      } : { enabled: false },
      stop_delay_ms: 0,
      current_user_id: 10,
      hidden_words: [],
      hidden_count: 0,
      i18n: {
        category: 'Category:',
        uncategorized: 'Uncategorized',
        switching_category: 'Switching category...',
        loading_more_category: 'Loading more words in this category...',
        no_images_in_category: 'No images need audio in this category.',
        category_switched: 'Category switched. Ready to record.',
        category_overview_loading: 'Loading recording queues...',
        category_overview_loaded: 'Recording queues loaded.',
        category_overview_error: 'Some recording queues could not be loaded.',
        invalid_response: 'Server returned invalid response format',
        switch_failed_message: 'Kategori değiştirilemedi. Lütfen yeniden deneyin.',
        category_read_failed: 'Kelimeler yüklenemedi. Lütfen yeniden deneyin.'
      }
    };
  }, {
    initialImages,
    hideRecorderText: !!options.hideRecorderText,
    categoryQueue: options.categoryQueue || null,
    categoryOverview: !!options.categoryOverview,
    catalogComplete: options.catalogComplete !== false,
    categoryOverviewBatchSize: Number.isFinite(options.categoryOverviewBatchSize) ? options.categoryOverviewBatchSize : 6,
    categoryOverviewMaxAutoRetries: Number.isFinite(options.categoryOverviewMaxAutoRetries) ? options.categoryOverviewMaxAutoRetries : 2,
    categoryOverviewShowAllCategories: options.categoryOverviewShowAllCategories !== false,
    categoryOverviewGeneration: String(options.categoryOverviewGeneration || ''),
    includeTypes: String(options.includeTypes || ''),
    excludeTypes: String(options.excludeTypes || ''),
    requestTimeoutMs: Number.isFinite(options.requestTimeoutMs) ? options.requestTimeoutMs : undefined,
    fullScreen: !!options.fullScreen,
    view
  });

  await page.addScriptTag({ content: recorderJsSource });
  if (options.dispatchDomReady !== false) {
    await page.evaluate(() => {
      document.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true }));
    });
  }
}

test('recorder overview names every category while counts and previews hydrate', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewDelay: 3000,
    includeTypes: 'isolation,question',
    excludeTypes: 'sentence',
    categoryOverviewResponse: {
      generation: 'overview-generation-1',
      cards: [
        {
          slug: 'baby-animals',
          name: 'Baby animals',
          count: 12,
          optionLabel: 'Baby animals (12)',
          html: '<a class="ll-wordset-card ll-recorder-category-card" href="https://ll-recorder-fixture.test/record/?ll_record_wordset=11&amp;ll_record_category=baby-animals" aria-label="Baby animals" data-recorder-queue-category="baby-animals" data-recorder-queue-count="12"><span class="ll-wordset-card__title">Baby animals</span><span class="ll-wordset-settings-card__pill">12 words</span></a>'
        },
        {
          slug: 'colors',
          name: 'Colors',
          count: 2,
          optionLabel: 'Colors (2)',
          html: '<a class="ll-wordset-card ll-recorder-category-card" href="https://ll-recorder-fixture.test/record/?ll_record_wordset=11&amp;ll_record_category=colors" aria-label="Colors" data-recorder-queue-category="colors" data-recorder-queue-count="2"><span class="ll-wordset-card__title">Colors</span><span class="ll-wordset-settings-card__pill">2 words</span></a>'
        }
      ],
      resolvedSlugs: ['trees', 'baby-animals', 'colors', 'foods', 'places'],
      pendingSlugs: []
    }
  });

  await expect(page.locator('.ll-recording-progress')).toHaveCount(0);
  await expect(page.locator('select#ll-category-select')).toHaveCount(0);
  await expect(page.locator('.ll-recording-main')).toHaveCount(0);
  const shownPlaceholders = page.locator('[data-ll-recorder-queue-summary-placeholder="true"]:not([hidden])');
  await expect(shownPlaceholders).toHaveCount(5);
  await expect(shownPlaceholders).toHaveText([
    'Tree varieties',
    'Baby animals',
    'Colors',
    'Foods',
    'Places'
  ]);
  await expect(page.locator('[data-ll-recorder-category-more]')).toBeHidden();
  await expect(page.locator('[data-ll-recorder-category-grid]')).toContainText('Baby animals');
  await expect(page.locator('[data-recorder-queue-category="baby-animals"]'))
    .toHaveAttribute('aria-label', 'Baby animals');
  await expect(page.locator('[data-recorder-queue-category="baby-animals"]'))
    .toHaveAttribute('href', /ll_record_category=baby-animals/);
  const focusedCategory = page.locator('[data-recorder-queue-category="baby-animals"]');
  await focusedCategory.focus();
  await expect(focusedCategory).toBeFocused();

  const loadedCards = page.locator('.ll-recorder-category-card:not([data-ll-recorder-queue-summary-placeholder="true"])');
  await expect(loadedCards).toHaveCount(2, { timeout: 8000 });
  await expect(page.locator('[data-recorder-queue-category="baby-animals"]')).toBeFocused();
  await expect(page.locator('[data-recorder-queue-category="baby-animals"] .ll-wordset-settings-card__pill')).toHaveText('12 words');
  await expect(page.locator('[data-recorder-queue-category="baby-animals"]')).toHaveAttribute('data-recorder-queue-count', '12');
  await expect(page.locator('[data-recorder-queue-category="baby-animals"]')).toHaveJSProperty('tagName', 'A');
  await expect(page.locator('[data-recorder-queue-category="baby-animals"]')).toHaveAttribute('href', /ll_record_category=baby-animals/);
  await expect(page.locator('[data-ll-recorder-category-grid]')).not.toContainText('+');
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewTypeScopes[0])).toEqual({
    include: 'isolation,question',
    exclude: 'sentence'
  });
  const colorsLink = page.locator('.ll-recorder-category-card[data-recorder-queue-category="colors"]');
  const newTabPromise = page.context().waitForEvent('page');
  await colorsLink.click({ button: 'middle' });
  const newTab = await newTabPromise;
  await expect(newTab).toHaveURL(/ll_record_category=colors/);
  await newTab.close();
  await colorsLink.click();

  await expect(page).toHaveURL(url => (
    url.searchParams.get('ll_record_wordset') === '11'
    && url.searchParams.get('ll_record_category') === 'colors'
    && !url.searchParams.has('ll_record_word')
  ));
  await expect.poll(async () => page.evaluate(() => (
    parseInt(window.sessionStorage.getItem('ll-recorder-fixture-queue-requests'), 10) || 0
  ))).toBe(0);
});

test('recorder overview initializes when its script loads after DOMContentLoaded', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    dispatchDomReady: false,
    categoryOverviewResponse: {
      generation: 'late-script-generation',
      cards: [],
      resolvedSlugs: ['trees', 'baby-animals', 'colors', 'foods', 'places'],
      pendingSlugs: []
    }
  });

  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-recorder-category-overview]')).not.toHaveClass(/is-loading/);
  await expect(page.locator('[data-ll-recorder-category-empty]')).toBeVisible();
});

test('recorder overview opens a known category before its preview summary finishes', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewDelay: 5000
  });
  await page.addStyleTag({ content: wordsetPagesCssSource });
  await page.addStyleTag({ content: recorderCssSource });

  const categoryCard = page.locator('[data-recorder-queue-category="trees"]');
  await expect(categoryCard).toBeVisible();
  await expect(categoryCard).toHaveText('Tree varieties');
  await expect(categoryCard).toHaveCSS('pointer-events', 'auto');
  await categoryCard.click();

  await expect(page).toHaveURL(url => (
    url.searchParams.get('ll_record_wordset') === '11'
    && url.searchParams.get('ll_record_category') === 'trees'
    && !url.searchParams.has('ll_record_word')
  ));
});

test('incomplete category discovery keeps the overview non-authoritative and retryable', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    catalogComplete: false
  });

  await expect(page.locator('[data-ll-recorder-category-empty]')).toBeHidden();
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeVisible();
  await expect(page.locator('[data-ll-recorder-category-overview]')).toHaveClass(/has-error/);
  await expect(page.locator('[data-ll-recorder-queue-summary-placeholder="true"]:not([hidden])')).toHaveCount(5);
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(0);
});

test('a late incomplete catalog response pauses overview loading without resolving shells or looping', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewResponse: {
      catalogComplete: false,
      cards: [],
      resolvedSlugs: [],
      pendingSlugs: ['trees', 'baby-animals', 'colors', 'foods', 'places']
    }
  });

  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-recorder-category-overview]')).toHaveClass(/has-error/);
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeVisible();
  await expect(page.locator('[data-ll-recorder-category-empty]')).toBeHidden();
  await expect(page.locator('[data-ll-recorder-queue-summary-placeholder="true"]')).toHaveCount(5);
  await page.waitForTimeout(500);
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(1);
  await Promise.all([
    page.waitForEvent('framenavigated'),
    page.locator('[data-ll-recorder-category-retry]').click()
  ]);
  await expect(page.locator('[data-ll-recorder-category-overview]')).toHaveCount(0);
  await expect.poll(async () => page.evaluate(() => (
    parseInt(window.sessionStorage.getItem('ll-recorder-fixture-overview-requests'), 10) || 0
  ))).toBe(1);
});

test('a stalled overview request times out and restores an explicit retry state', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewBodyDelay: 1000,
    requestTimeoutMs: 50
  });

  const overview = page.locator('[data-ll-recorder-category-overview]');
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(1);
  await expect(overview).toHaveClass(/has-error/);
  await expect(overview).toHaveAttribute('aria-busy', 'false');
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeVisible();
  await expect(page.locator('[data-ll-recorder-queue-summary-loading="true"]')).toHaveCount(0);
  await page.waitForTimeout(150);
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(1);
});

test('theme display rules cannot reveal the inactive overview retry button', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewResponse: {
      generation: 'theme-visibility-generation',
      cards: [],
      resolvedSlugs: ['trees', 'baby-animals', 'colors', 'foods', 'places'],
      pendingSlugs: []
    }
  });
  await page.addStyleTag({ content: '.ll-recording-interface button { display: inline-flex !important; }' });
  await page.addStyleTag({ content: recorderCssSource });
  await expect(page.locator('[data-ll-recorder-queue-summary-placeholder="true"]')).toHaveCount(0);
  await expect(page.locator('[data-ll-recorder-category-overview]')).toHaveAttribute('aria-busy', 'false');
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeHidden();
});

test('overview scheduling gives untouched visible categories a turn before retrying pending ones', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewBatchSize: 2,
    categoryOverviewResponses: [
      {
        generation: 'fair-generation',
        cards: [],
        resolvedSlugs: [],
        pendingSlugs: ['trees', 'baby-animals']
      },
      {
        generation: 'fair-generation',
        cards: [],
        resolvedSlugs: ['colors', 'foods'],
        pendingSlugs: []
      },
      {
        generation: 'fair-generation',
        cards: [],
        resolvedSlugs: ['places'],
        pendingSlugs: []
      },
      {
        generation: 'fair-generation',
        cards: [],
        resolvedSlugs: ['trees', 'baby-animals'],
        pendingSlugs: []
      }
    ]
  });

  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBeGreaterThanOrEqual(2);
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.slice(0, 2))).toEqual([
    ['trees', 'baby-animals'],
    ['colors', 'foods']
  ]);
});

test('jumping to a later overview shell hydrates it while earlier shells remain offscreen', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewBatchSize: 1,
    spaceCategoryOverviewPlaceholders: true,
    categoryOverviewResponses: [
      {
        generation: 'viewport-generation',
        cards: [],
        resolvedSlugs: ['trees'],
        pendingSlugs: []
      },
      {
        generation: 'viewport-generation',
        cards: [],
        resolvedSlugs: ['places'],
        pendingSlugs: []
      }
    ]
  });

  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests)).toEqual([['trees']]);
  await page.locator('[data-recorder-queue-category="places"]').scrollIntoViewIfNeeded();
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(2);
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests[1])).toEqual(['places']);
  await expect(page.locator('[data-recorder-queue-category="baby-animals"][data-ll-recorder-queue-summary-placeholder="true"]')).toHaveCount(1);
});

test('an exhausted visible shell stays retryable while later offscreen shells can continue', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewBatchSize: 1,
    categoryOverviewMaxAutoRetries: 1,
    spaceCategoryOverviewPlaceholders: true,
    categoryOverviewResponses: [
      {
        generation: 'partial-exhaustion-generation',
        cards: [],
        resolvedSlugs: [],
        pendingSlugs: ['trees']
      },
      {
        generation: 'partial-exhaustion-generation',
        cards: [],
        resolvedSlugs: [],
        pendingSlugs: ['trees']
      },
      {
        generation: 'partial-exhaustion-generation',
        cards: [],
        resolvedSlugs: ['baby-animals'],
        pendingSlugs: []
      }
    ]
  });

  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(2);
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeVisible();
  await page.locator('[data-recorder-queue-category="baby-animals"]').scrollIntoViewIfNeeded();
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(3);
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests[2])).toEqual(['baby-animals']);
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeVisible();
  await expect(page.locator('[data-recorder-queue-category="trees"][data-ll-recorder-queue-summary-placeholder="true"]')).toHaveCount(1);
});

test('hidden overview shells wait until visible while exhausted shells keep Retry available', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewBatchSize: 3,
    categoryOverviewMaxAutoRetries: 1,
    categoryOverviewShowAllCategories: false,
    categoryOverviewResponses: [
      {
        generation: 'hidden-shell-generation',
        cards: [],
        resolvedSlugs: [],
        pendingSlugs: ['trees', 'baby-animals', 'colors']
      },
      {
        generation: 'hidden-shell-generation',
        cards: [],
        resolvedSlugs: [],
        pendingSlugs: ['trees', 'baby-animals', 'colors']
      },
      {
        generation: 'hidden-shell-generation',
        cards: [],
        resolvedSlugs: ['foods'],
        pendingSlugs: []
      }
    ]
  });

  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(2);
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.slice(0, 2))).toEqual([
    ['trees', 'baby-animals', 'colors'],
    ['trees', 'baby-animals', 'colors']
  ]);
  await expect(page.locator('[data-recorder-queue-category="foods"]')).toBeHidden();
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeVisible();
  await page.locator('[data-recorder-queue-category="foods"]').evaluate(element => {
    element.hidden = false;
  });
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(3);
  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests[2])).toEqual(['foods']);
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeVisible();
});

test('an invalid or incomplete overview classification preserves every shell and exposes retry', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewResponse: {
      generation: 'incomplete-response-generation',
      cards: [{
        slug: 'trees',
        name: 'Tree varieties',
        html: '<a class="unexpected-card" href="/record/?ll_record_category=trees" data-recorder-queue-category="trees">Tree varieties</a>'
      }],
      resolvedSlugs: ['baby-animals', 'colors', 'foods', 'places'],
      pendingSlugs: []
    }
  });

  await expect.poll(async () => page.evaluate(() => window.__categoryOverviewRequests.length)).toBe(1);
  await expect(page.locator('[data-ll-recorder-category-overview]')).toHaveClass(/has-error/);
  await expect(page.locator('[data-ll-recorder-category-retry]')).toBeVisible();
  await expect(page.locator('[data-ll-recorder-queue-summary-placeholder="true"]')).toHaveCount(5);
  await expect(page.locator('.ll-recorder-category-card:not([data-ll-recorder-queue-summary-placeholder="true"])')).toHaveCount(0);
});

test('retry reloads the overview after its generation becomes stale', async ({ page }) => {
  await mountRecorder(page, {
    categoryOverview: true,
    categoryOverviewGeneration: 'old-generation',
    categoryOverviewResponse: {
      generation: 'new-generation',
      cards: [],
      resolvedSlugs: ['trees', 'baby-animals', 'colors', 'foods', 'places'],
      pendingSlugs: []
    }
  });

  const retry = page.locator('[data-ll-recorder-category-retry]');
  await expect(retry).toBeVisible();
  await Promise.all([
    page.waitForEvent('framenavigated'),
    retry.click()
  ]);
  await expect(page.locator('[data-ll-recorder-category-overview]')).toHaveCount(0);
  await expect.poll(async () => page.evaluate(() => (
    parseInt(window.sessionStorage.getItem('ll-recorder-fixture-overview-requests'), 10) || 0
  ))).toBe(1);
});

test('initial empty queue follows its continuation before showing completion', async ({ page }) => {
  const continuedItem = buildQueueItem('baby-animals', 'Baby animals', 'foal', {
    word_id: 151
  });

  await mountRecorder(page, {
    initialImages: [],
    categoryQueue: {
      category: 'baby-animals',
      page: 1,
      per_page: 1,
      next_page: 1,
      cursor_token: 'initial.cursor',
      is_continuation: true,
      has_more: true
    },
    categoryPages: {
      'baby-animals': {
        '1': {
          images: [continuedItem],
          recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
          pagination: {
            category: 'baby-animals',
            page: 1,
            per_page: 1,
            has_more: false
          }
        }
      }
    }
  });

  await expect(page.locator('#ll-image-title')).toHaveText('foal');
  await expect(page.locator('.ll-recording-complete')).toBeHidden();
  await expect.poll(async () => page.evaluate(() => window.__requestedCategoryPages.join('|'))).toBe('baby-animals:1');
  await expect.poll(async () => page.evaluate(() => window.__requestedQueueCursors.join('|'))).toBe('initial.cursor');
});

test('focused category page keeps only hidden active-category state and a clean back link', async ({ page }) => {
  await mountRecorder(page);
  await page.addStyleTag({ content: recorderCssSource });

  await expect(page.locator('select#ll-category-select')).toHaveCount(0);
  await expect(page.locator('input[type="hidden"]#ll-category-select')).toHaveValue('baby-animals');
  await expect(page.locator('.ll-category-selector')).toHaveCount(0);
  await expect(page.locator('.ll-category-selector-mobile')).toHaveCount(0);
  await expect(page.locator('[data-ll-recorder-category-back]')).toHaveAttribute(
    'href',
    'https://ll-recorder-fixture.test/record/?ll_record_wordset=11'
  );
  const backLink = page.locator('[data-ll-recorder-category-back]');
  await expect(backLink).toHaveText('Back to categories');
  // Flex items are blockified by the browser, so the declared inline-flex
  // computes to flex inside the recorder header.
  await expect(backLink).toHaveCSS('display', 'flex');
  await expect(backLink).toHaveCSS('border-radius', '999px');
  await expect(backLink).toHaveCSS('background-color', 'rgb(255, 255, 255)');
  await expect(backLink).toHaveCSS('color', 'rgb(29, 77, 153)');

  const backIcon = backLink.locator('.ll-recorder-category-back__icon');
  await expect(backIcon).toHaveCSS('width', '24px');
  await expect(backIcon).toHaveCSS('height', '24px');
  await expect(backIcon).toHaveCSS('border-radius', '50%');
  await expect(backIcon).toHaveCSS('background-color', 'rgb(216, 232, 255)');
  await expect(backIcon.locator('svg')).toBeVisible();
});

test('focused category bootstrap does not request a category switch', async ({ page }) => {
  await mountRecorder(page);

  await expect(page.locator('#ll-image-title')).toHaveText('calf');
  await expect.poll(async () => page.evaluate(() => window.__requestedCategories)).toEqual([]);
  await expect(page.locator('#ll-wordset-select')).toBeEnabled();
  await expect(page.locator('#ll-recording-type')).toBeEnabled();
  await expect(page.locator('#ll-record-btn')).toBeEnabled();
  await expect(page.locator('#ll-skip-btn')).toBeEnabled();
  await expect(page.locator('#ll-hide-btn')).toBeEnabled();
});

test('full-screen recorder fits the picture, both languages and controls without scrolling', async ({ page, browserName }, testInfo) => {
  const imageUrl = 'https://ll-recorder-fixture.test/horse.webp';
  await page.route(imageUrl, route => route.fulfill({ path: path.resolve(__dirname, '../../../media/adult-avatars/horse.webp') }));
  await page.setViewportSize({ width: 1366, height: 768 });
  await mountRecorder(page, {
    fullScreen: true,
    initialImage: buildQueueItem('baby-animals', 'Baby animals', 'Foal', {
      id: 44,
      image_url: imageUrl,
      is_text_only: false,
      missing_types: ['isolation', 'introduction', 'question'],
      prompt_types: ['isolation', 'introduction', 'question'],
      word_text_target: 'Cehş',
      word_text_translation: 'Bahçenin kenarında otlayan bir at yavrusu'
    })
  });
  await page.addStyleTag({ content: recorderCssSource });
  const workspace = page.locator('dialog.ll-recorder-workspace');
  await expect(page.locator('dialog.ll-recorder-workspace:modal')).toHaveCount(1);
  await page.locator('#outside-recorder').evaluate(button => button.focus());
  expect(await workspace.evaluate(dialog => dialog.contains(document.activeElement))).toBe(true);
  await expect(page.locator('#ll-image-title')).toHaveText('Cehş');
  await expect(page.locator('#ll-image-title')).toHaveAttribute('lang', 'zza');
  await expect(page.locator('#ll-image-translation')).toHaveText('Bahçenin kenarında otlayan bir at yavrusu');
  await expect(page.locator('#ll-image-translation')).toHaveAttribute('lang', 'tr');
  await expect(workspace.locator('.ll-recording-type-choices button')).toHaveCount(3);
  await expect.poll(() => page.locator('#ll-current-image').evaluate(image => image.complete && image.naturalWidth > 0)).toBe(true);
  const laptopPicture = await page.locator('#ll-current-image').boundingBox();
  expect(laptopPicture.width).toBeGreaterThanOrEqual(320);
  expect(laptopPicture.height).toBeGreaterThanOrEqual(320);

  const viewportSizes = [
    { width: 1366, height: 768, label: 'laptop' },
    { width: 390, height: 844, label: 'phone' },
    { width: 360, height: 640, label: 'small-phone' },
    { width: 740, height: 360, label: 'landscape' }
  ];
  for (const { width, height, label } of viewportSizes) {
    await page.setViewportSize({ width, height });
    for (const selector of ['#ll-current-image', '#ll-image-title', '#ll-image-translation', '.ll-recording-type-choices',
      '#ll-record-btn', '#ll-skip-btn', '#ll-hide-btn', '.ll-keep-mic', '[data-ll-recorder-category-back]']) {
      await expect(workspace.locator(selector), `${label}: ${selector}`).toBeInViewport({ ratio: 0.99 });
    }
    expect(await workspace.evaluate(dialog => dialog.scrollHeight - dialog.clientHeight), label).toBeLessThanOrEqual(1);
    expect(await workspace.evaluate(dialog => dialog.scrollWidth - dialog.clientWidth), label).toBeLessThanOrEqual(1);
    if (browserName === 'chromium' && (label === 'laptop' || label === 'phone')) {
      await page.screenshot({ path: testInfo.outputPath(`recorder-${label}.png`) });
    }
  }
  await expect(workspace.locator('#ll-wordset-select')).toBeHidden();
  await workspace.getByLabel('Tools').click();
  await expect(workspace.locator('#ll-wordset-select')).toBeInViewport({ ratio: 1 });
  await workspace.getByLabel('Tools').click();
  if (browserName === 'chromium') {
    // Exercise the live controls with a browser-generated audio stream and no physical microphone.
    await page.evaluate(() => {
      navigator.mediaDevices.getUserMedia = async () => {
        const audio = new AudioContext();
        const destination = audio.createMediaStreamDestination();
        await audio.resume();
        return destination.stream;
      };
    });
    await workspace.locator('#ll-record-btn').click();
    await expect(workspace.locator('#ll-recording-indicator')).toBeInViewport({ ratio: 0.99 });
    await workspace.locator('#ll-record-btn').click();
    for (const selector of ['#ll-playback-audio', '#ll-redo-btn', '#ll-submit-btn']) {
      await expect(workspace.locator(selector)).toBeInViewport({ ratio: 0.99 });
    }
    await expect(workspace.locator('#ll-record-btn')).toBeHidden();
    await workspace.locator('#ll-redo-btn').click();
    await expect(workspace.locator('#ll-record-btn')).toBeInViewport({ ratio: 0.99 });
  }
  await workspace.getByRole('link', { name: 'Back to categories' }).click();
  await expect(page).toHaveURL('https://ll-recorder-fixture.test/record/?ll_record_wordset=11');
});

test('focused category follows another empty continuation page without a selector', async ({ page }) => {
  const category = 'baby-animals';
  const continuedItem = buildQueueItem(category, 'Baby animals', 'foal', {
    word_id: 181
  });

  await mountRecorder(page, {
    initialImages: [],
    categoryQueue: {
      category,
      page: 1,
      per_page: 1,
      next_page: 1,
      cursor_token: 'first.cursor',
      is_continuation: true,
      has_more: true
    },
    categoryPages: {
      [category]: {
        '1': [
          {
            images: [],
            recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
            pagination: {
              category,
              page: 1,
              per_page: 1,
              next_page: 1,
              cursor_token: 'switch.cursor',
              is_continuation: true,
              has_more: true
            }
          },
          {
            images: [continuedItem],
            recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
            pagination: {
              category,
              page: 1,
              per_page: 1,
              has_more: false
            }
          }
        ]
      }
    }
  });

  await expect(page.locator('#ll-category-select')).toHaveValue(category);
  await expect(page.locator('#ll-image-title')).toHaveText('foal');
  await expect(page.locator('.ll-recording-complete')).toBeHidden();
  await expect.poll(async () => page.evaluate(() => window.__requestedCategoryPages.join('|')))
    .toBe(`${category}:1|${category}:1`);
  await expect.poll(async () => page.evaluate(() => window.__requestedQueueCursors.join('|')))
    .toBe('first.cursor|switch.cursor');
});

test('focused category loads the next queue page before marking the category complete', async ({ page }) => {
  const firstItem = buildQueueItem('baby-animals', 'Baby animals', 'calf', {
    id: 44,
    image_url: onePixelPngDataUrl,
    is_text_only: false,
    word_id: 201,
    word_text_target: 'Golık',
    word_text_translation: 'Buzağı'
  });
  const secondItem = buildQueueItem('baby-animals', 'Baby animals', 'foal', {
    word_id: 202,
    word_text_target: 'tay',
    word_text_translation: ''
  });

  await mountRecorder(page, {
    initialImage: firstItem,
    categoryQueue: {
      category: 'baby-animals',
      page: 1,
      per_page: 1,
      next_page: 2,
      has_more: true,
      count: 2,
      count_is_lower_bound: true
    },
    categoryPages: {
      'baby-animals': {
        '2': {
          images: [secondItem],
          recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
          pagination: {
            category: 'baby-animals',
            page: 2,
            per_page: 1,
            has_more: false,
            count: 2,
            count_is_lower_bound: false
          }
        }
      }
    }
  });

  await expect(page.locator('#ll-image-title')).toHaveText('Golık');
  await expect(page.locator('#ll-image-translation')).toHaveText('Buzağı');
  await expect(page.locator('#ll-image-translation')).toBeVisible();

  await page.locator('#ll-skip-btn').click();

  await expect(page.locator('#ll-image-title')).toHaveText('tay');
  await expect(page.locator('#ll-image-translation')).toBeHidden();
  await expect(page.locator('#ll-image-translation')).toHaveText('');
  await expect(page.locator('.ll-recording-complete')).toBeHidden();
  await expect.poll(async () => page.evaluate(() => window.__requestedCategoryPages.join('|'))).toBe('baby-animals:2');
});

test('next-category label renders category markup as literal text', async ({ page }) => {
  await mountRecorder(page);
  const maliciousName = '<img src=x onerror="window.__categoryMarkupRan=true">';
  await page.evaluate((name) => {
    window.__categoryMarkupRan = false;
    window.ll_recorder_data.available_categories = {
      'baby-animals': 'Baby animals',
      'next-category': name
    };
  }, maliciousName);

  await page.locator('#ll-skip-btn').click();

  const nextButton = page.locator('.ll-next-category-btn');
  await expect(nextButton).toBeVisible();
  await expect(nextButton.locator('span')).toHaveText(maliciousName);
  await expect(nextButton.locator('img')).toHaveCount(0);
  await expect(nextButton.locator('svg')).toHaveCount(1);
  expect(await page.evaluate(() => window.__categoryMarkupRan)).toBeFalsy();
});

test('sparse queue continuation reuses the same page with its opaque cursor', async ({ page }) => {
  const firstItem = buildQueueItem('baby-animals', 'Baby animals', 'calf', {
    word_id: 301
  });
  const secondItem = buildQueueItem('baby-animals', 'Baby animals', 'foal', {
    word_id: 302
  });

  await mountRecorder(page, {
    initialImage: firstItem,
    categoryQueue: {
      category: 'baby-animals',
      page: 1,
      per_page: 2,
      next_page: 1,
      cursor_token: 'opaque.payload',
      is_continuation: true,
      has_more: true
    },
    categoryPages: {
      'baby-animals': {
        '1': {
          images: [secondItem],
          recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
          pagination: {
            category: 'baby-animals',
            page: 1,
            per_page: 2,
            next_page: 0,
            cursor_token: '',
            has_more: false,
            count: 2,
            count_is_lower_bound: false
          }
        }
      }
    }
  });

  await page.locator('#ll-skip-btn').click();

  await expect(page.locator('#ll-image-title')).toHaveText('foal');
  await expect.poll(async () => page.evaluate(() => window.__requestedCategoryPages.join('|'))).toBe('baby-animals:1');
  await expect.poll(async () => page.evaluate(() => window.__requestedQueueCursors.join('|'))).toBe('opaque.payload');
});

test('empty rebased continuation replaces the stale queue and keeps scanning', async ({ page }) => {
  const staleItem = buildQueueItem('baby-animals', 'Baby animals', 'stale calf', {
    word_id: 351
  });
  const recoveredItem = buildQueueItem('baby-animals', 'Baby animals', 'recovered foal', {
    word_id: 352
  });

  await mountRecorder(page, {
    initialImage: staleItem,
    categoryQueue: {
      category: 'baby-animals',
      page: 1,
      per_page: 1,
      next_page: 1,
      cursor_token: 'expired.cursor',
      is_continuation: true,
      has_more: true
    },
    categoryPages: {
      'baby-animals': {
        '1': [
          {
            images: [],
            recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
            pagination: {
              category: 'baby-animals',
              page: 1,
              per_page: 1,
              next_page: 1,
              cursor_token: 'rebased.cursor',
              is_continuation: true,
              reset_queue: true,
              cursor_rebased: true,
              has_more: true
            }
          },
          {
            images: [recoveredItem],
            recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
            pagination: {
              category: 'baby-animals',
              page: 1,
              per_page: 1,
              has_more: false
            }
          }
        ]
      }
    }
  });

  await page.locator('#ll-skip-btn').click();

  await expect(page.locator('#ll-image-title')).toHaveText('recovered foal');
  await expect(page.locator('.ll-total-num')).toHaveText('1');
  await expect(page.locator('.ll-recording-complete')).toBeHidden();
  await expect.poll(async () => page.evaluate(() => window.__requestedCategoryPages.join('|')))
    .toBe('baby-animals:1|baby-animals:1');
  await expect.poll(async () => page.evaluate(() => window.__requestedQueueCursors.join('|')))
    .toBe('expired.cursor|rebased.cursor');
});

test('a stalled hide response restores the prompt and prevents starting a take it could discard', async ({ page }) => {
  await mountRecorder(page, { requestTimeoutMs: 150 });
  await page.evaluate(() => {
    const fetch = window.fetch;
    window.fetch = (url, options) => options.body?.get('action') === 'll_hide_recording_word'
      ? Promise.resolve({ ok: true, json: () => new Promise(() => {}) })
      : fetch(url, options);
  });
  const controls = await page.evaluate(() => {
    document.querySelector('#ll-hide-btn').click();
    return ['ll-record-btn', 'll-skip-btn', 'll-hide-btn'].map(id => document.getElementById(id).disabled);
  });
  expect(controls).toEqual([true, true, true]);
  await expect(page.locator('#ll-upload-status')).toHaveText('Hide failed: Request failed');
  await expect(page.locator('#ll-image-title')).toHaveText('calf');
  for (const id of ['ll-record-btn', 'll-skip-btn', 'll-hide-btn']) await expect(page.locator('#' + id)).toBeEnabled();
});

test('hiding the last buffered item loads its continuation before completion', async ({ page }) => {
  const hiddenItem = buildQueueItem('baby-animals', 'Baby animals', 'calf', {
    word_id: 401
  });
  const continuedItem = buildQueueItem('baby-animals', 'Baby animals', 'foal', {
    word_id: 402
  });

  await mountRecorder(page, {
    initialImage: hiddenItem,
    categoryQueue: {
      category: 'baby-animals',
      page: 1,
      per_page: 1,
      next_page: 1,
      cursor_token: 'hide.cursor',
      is_continuation: true,
      has_more: true
    },
    categoryPages: {
      'baby-animals': {
        '1': {
          images: [continuedItem],
          recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
          pagination: {
            category: 'baby-animals',
            page: 1,
            per_page: 1,
            has_more: false
          }
        }
      }
    }
  });

  await page.locator('#ll-hide-btn').click();

  await expect(page.locator('#ll-image-title')).toHaveText('foal');
  await expect(page.locator('.ll-recording-complete')).toBeHidden();
  await expect.poll(async () => page.evaluate(() => window.__requestedQueueCursors.join('|'))).toBe('hide.cursor');
});

test('focused queue JSON-body deadline retains the buffered prompt and cursor for an explicit retry', async ({ page }) => {
  await mountRecorder(page, {
    requestTimeoutMs: 100,
    categoryQueue: {
      category: 'baby-animals', page: 1, per_page: 1, next_page: 1,
      cursor_token: 'kept.cursor', is_continuation: true, has_more: true
    },
    categoryBodyDelays: { 'baby-animals': { '1': [600, 0] } },
    categoryPages: { 'baby-animals': { '1': {
      images: [buildQueueItem('baby-animals', 'Baby animals', 'foal', { word_id: 402 })],
      recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
      pagination: { category: 'baby-animals', page: 1, per_page: 1, has_more: false }
    } } }
  });
  await page.locator('#ll-skip-btn').click();
  await expect(page.locator('#ll-upload-status')).toHaveText('Kelimeler yüklenemedi. Lütfen yeniden deneyin.');
  await expect(page.locator('#ll-image-title')).toHaveText('calf');
  await expect(page.locator('#ll-skip-btn')).toBeEnabled();
  await expect(page.locator('.ll-recording-complete')).toBeHidden();
  await page.waitForTimeout(650);
  await expect(page.locator('#ll-image-title')).toHaveText('calf');
  expect(await page.evaluate(() => window.__requestedQueueCursors)).toEqual(['kept.cursor']);
  await page.locator('#ll-skip-btn').click();
  await expect(page.locator('#ll-image-title')).toHaveText('foal');
  expect(await page.evaluate(() => window.__requestedQueueCursors)).toEqual(['kept.cursor', 'kept.cursor']);
});

test('native focused-read errors use localized feedback and retain the current prompt before explicit retry', async ({ page }) => {
  await mountRecorder(page, {
    categoryQueue: {
      category: 'baby-animals', page: 1, per_page: 1, next_page: 1,
      cursor_token: 'retry.cursor', is_continuation: true, has_more: true
    },
    categoryNativeFailures: { 'baby-animals': { '1': ['Failed to fetch', { body: true, message: 'Unexpected token < in JSON' }, ''] } },
    categoryPages: { 'baby-animals': { '1': {
      images: [buildQueueItem('baby-animals', 'Baby animals', 'foal', { word_id: 403 })],
      recording_types: [{ slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' }],
      pagination: { category: 'baby-animals', page: 1, per_page: 1, has_more: false }
    } } }
  });
  for (let attempt = 0; attempt < 2; attempt++) {
    await page.locator('#ll-skip-btn').click();
    await expect(page.locator('#ll-upload-status')).toHaveText('Kelimeler yüklenemedi. Lütfen yeniden deneyin.');
    await expect(page.locator('#ll-category-select')).toHaveValue('baby-animals');
    await expect(page.locator('#ll-image-title')).toHaveText('calf');
    await expect(page.locator('#ll-record-btn')).toBeEnabled();
    await expect(page.locator('#ll-wordset-select')).toBeEnabled();
  }
  await page.locator('#ll-skip-btn').click();
  await expect(page.locator('#ll-image-title')).toHaveText('foal');
  expect(await page.evaluate(() => window.__requestedQueueCursors)).toEqual(['retry.cursor', 'retry.cursor', 'retry.cursor']);
});

test('text prompts use the available lines without cloning the card for each word', async ({ page }) => {
  const text = 'one two three four five six';
  await mountRecorder(page, { initialImages: [
    buildQueueItem('baby-animals', 'Baby animals', 'calf'),
    buildQueueItem('baby-animals', 'Baby animals', text, { word_id: 402 })
  ] });
  await page.addStyleTag({ content: `
    .flashcard-container { width: 240px; height: 150px; display: flex; align-items: center; overflow: hidden; }
    .ll-text-display { width: 100%; padding: 20px; font: bold 18px Arial; box-sizing: border-box; }
  ` });
  await page.evaluate(() => {
    window.measuringCopies = 0;
    new MutationObserver(records => {
      for (const record of records) window.measuringCopies += record.addedNodes.length;
    }).observe(document.querySelector('.flashcard-container'), { childList: true });
  });
  await page.locator('#ll-skip-btn').click();
  const prompt = page.locator('.ll-text-display');
  await expect(prompt).toHaveText(text);
  await expect(page.locator('.ll-recording-image-container')).not.toHaveClass(/is-loading/);
  expect(await page.evaluate(() => window.measuringCopies)).toBe(0);
  const measured = () => prompt.evaluate(node => ({
    size: parseFloat(getComputedStyle(node).fontSize),
    fits: node.scrollHeight <= node.parentNode.clientHeight && node.scrollWidth <= node.parentNode.clientWidth
  }));
  const wide = await measured();
  expect(wide.fits).toBe(true);
  expect(wide.size).toBeGreaterThan(24);
  await page.locator('.flashcard-container').evaluate(node => { node.style.width = '160px'; });
  await expect.poll(async () => (await measured()).size).toBeLessThan(wide.size);
  expect((await measured()).fits).toBe(true);
});

test('recorder text setting hides image-backed word text but keeps text-only prompts usable', async ({ page }) => {
  await mountRecorder(page, {
    hideRecorderText: true,
    initialImage: buildQueueItem('baby-animals', 'Baby animals', 'calf', {
      id: 44,
      image_url: onePixelPngDataUrl,
      word_text_target: 'Golık',
      word_text_translation: 'Buzağı',
      is_text_only: false
    })
  });

  await expect(page.locator('#ll-image-title')).toBeHidden();
  await expect(page.locator('#ll-image-title')).toHaveText('');
  await expect(page.locator('#ll-image-translation')).toBeHidden();
  await expect(page.locator('#ll-image-translation')).toHaveText('');
  await expect(page.locator('#ll-current-image')).toHaveAttribute('alt', '');

  await mountRecorder(page, {
    hideRecorderText: true,
    initialImage: buildQueueItem('text-only', 'Text only', 'fallback word', {
      word_text_target: 'Doman',
      word_text_translation: 'Çocuk'
    })
  });

  await expect(page.locator('.ll-text-display')).toBeVisible();
  await expect(page.locator('.ll-text-display')).toHaveText('Doman');
  await expect(page.locator('#ll-image-translation')).toBeVisible();
  await expect(page.locator('#ll-image-translation')).toHaveText('Çocuk');
});
