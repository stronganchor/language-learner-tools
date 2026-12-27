const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const wordsetScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/wordset-pages.js'),
  'utf8'
);
const progressTrackerSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/progress-tracker.js'),
  'utf8'
);

function buildWordsetMarkup() {
  return `
    <div class="ll-wordset-page" data-ll-wordset-page data-ll-wordset-view="main" data-ll-wordset-id="77">
      <div class="ll-wordset-grid">
        <button type="button" data-ll-wordset-start-mode data-mode="practice">Practice</button>
        <button type="button" data-ll-wordset-start-mode data-mode="listening">Listen</button>
        <button type="button" data-ll-wordset-start-mode data-mode="gender">Gender</button>
        <article class="ll-wordset-card" data-cat-id="11">
          <button type="button" data-ll-wordset-category-mode data-mode="practice" data-cat-id="11">Cat A Practice</button>
          <button type="button" data-ll-wordset-category-mode data-mode="learning" data-cat-id="11">Cat A Learn</button>
        </article>
        <label><input type="checkbox" data-ll-wordset-select value="11" />Cat A</label>
        <label><input type="checkbox" data-ll-wordset-select value="22" />Cat B</label>
        <label><input type="checkbox" data-ll-wordset-select value="33" />Cat C</label>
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
        <button type="button" data-ll-wordset-select-all hidden>Select all</button>
        <label class="ll-wordset-selection-bar__priority-toggle ll-wordset-selection-bar__priority-toggle--new" hidden>
          <input type="checkbox" data-ll-wordset-selection-new-only />
          <span class="ll-wordset-selection-bar__priority-icon" aria-hidden="true"></span>
          <span class="ll-wordset-selection-bar__priority-text">New words only</span>
        </label>
        <label class="ll-wordset-selection-bar__priority-toggle" hidden>
          <input type="checkbox" data-ll-wordset-selection-priority-only />
          <span data-ll-wordset-selection-priority-icon></span>
          <span data-ll-wordset-selection-priority-label>Priority words only</span>
        </label>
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
        <button type="button" data-ll-wordset-selection-mode data-mode="gender">Selection Gender</button>
        <button type="button" data-ll-wordset-selection-mode data-mode="self-check">Selection Self Check</button>
        <button type="button" data-ll-wordset-selection-clear>Clear</button>
      </div>
    </div>

    <p id="ll-study-results-suggestion" style="display:none;"></p>
    <div id="ll-study-results-actions" style="display:none;">
      <button id="ll-study-results-same-chunk" type="button" style="display:none;">Repeat</button>
      <button id="ll-study-results-different-chunk" type="button" style="display:none;">New words</button>
      <button id="ll-study-results-next-chunk" type="button" style="display:none;">Recommended</button>
    </div>
    <div id="ll-gender-results-actions" style="display:none;"></div>
    <button id="restart-quiz" type="button" style="display:none;">Restart</button>
    <div id="quiz-mode-buttons" style="display:none;"></div>
    <div id="quiz-results" style="display:none;">Completed chunk results</div>

    <div id="ll-tools-flashcard-popup" style="display:none;">
      <div id="ll-tools-flashcard-quiz-popup" style="display:none;">
        <button id="ll-tools-close-flashcard" type="button" aria-label="Close">Close</button>
        <div id="ll-tools-loading-animation" class="ll-tools-loading-animation" style="display:none;" aria-hidden="true"></div>
        <div id="ll-tools-loading-status" role="status" aria-live="polite" hidden>Loading quiz...</div>
        <div id="ll-tools-flashcard-content"></div>
      </div>
    </div>
  `;
}

function buildCategoryWords() {
  return {
    11: [
      { id: 1101, title: 'A1', translation: 'A1', label: 'A1', audio: '', image: '', audio_files: [] },
      { id: 1102, title: 'A2', translation: 'A2', label: 'A2', audio: '', image: '', audio_files: [] }
    ],
    22: [
      { id: 2201, title: 'B1', translation: 'B1', label: 'B1', audio: '', image: '', audio_files: [] },
      { id: 2202, title: 'B2', translation: 'B2', label: 'B2', audio: '', image: '', audio_files: [] }
    ],
    33: [
      { id: 3301, title: 'C1', translation: 'C1', label: 'C1', audio: '', image: '', audio_files: [] },
      { id: 3302, title: 'C2', translation: 'C2', label: 'C2', audio: '', image: '', audio_files: [] }
    ]
  };
}

function buildCategoryWordRows(categoryId, count, prefix = 'W') {
  const cid = Number(categoryId) || 0;
  const total = Math.max(0, Number(count) || 0);
  const base = cid * 100;
  const rows = [];

  for (let idx = 0; idx < total; idx += 1) {
    const seq = idx + 1;
    const id = base + seq;
    const label = `${prefix}${seq}`;
    rows.push({
      id,
      title: label,
      translation: label,
      label,
      audio: '',
      image: '',
      audio_files: []
    });
  }

  return rows;
}

function buildAnalyticsWordsWithHardCount(hardCount) {
  const count = Math.max(0, Number(hardCount) || 0);
  const rows = [];
  const wordIds = [1101, 1102, 2201, 2202, 3301, 3302];

  wordIds.forEach((id, index) => {
    const categoryId = Number(String(id).slice(0, 2));
    rows.push({
      id,
      title: `W${id}`,
      translation: `W${id}`,
      category_id: categoryId,
      category_ids: [categoryId],
      status: 'studied',
      difficulty_score: index < count ? 4 : 0,
      total_coverage: 3,
      incorrect: 0,
      lapse_count: 0,
      last_seen_at: '',
      is_starred: false
    });
  });

  return rows;
}

function buildBoundedChunkFixture() {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 10, 'A').map((row) => Object.assign({}, row, {
      category_id: 11,
      category_ids: [11],
      status: 'studied'
    })),
    22: buildCategoryWordRows(22, 10, 'B').map((row) => Object.assign({}, row, {
      category_id: 22,
      category_ids: [22],
      status: 'studied'
    })),
    33: buildCategoryWordRows(33, 10, 'C').map((row) => Object.assign({}, row, {
      category_id: 33,
      category_ids: [33],
      status: 'studied'
    }))
  };
  const firstChunkWordIds = wordsByCategory[11].map((row) => row.id)
    .concat(wordsByCategory[22].slice(0, 5).map((row) => row.id));
  const secondChunkWordIds = wordsByCategory[22].slice(5).map((row) => row.id)
    .concat(wordsByCategory[33].map((row) => row.id));
  const allPlannedWordIds = firstChunkWordIds.concat(secondChunkWordIds);

  return {
    wordsByCategory,
    firstChunkWordIds,
    secondChunkWordIds,
    allPlannedWordIds,
    selectionLaunchPlan: {
      category_ids: [11, 22],
      word_ids: firstChunkWordIds,
      chunks: [
        { category_ids: [11, 22], word_ids: firstChunkWordIds },
        { category_ids: [22, 33], word_ids: secondChunkWordIds }
      ],
      criteria: 'studied',
      mode: 'practice',
      matched_count: allPlannedWordIds.length,
      planned_count: allPlannedWordIds.length,
      chunk_count: 2,
      truncated: false
    },
    configPatch: {
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: allPlannedWordIds.length,
        new: 0,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  };
}

function buildLastNewWordFixture() {
  const { wordsByCategory, configPatch } = buildBoundedChunkFixture();
  wordsByCategory[11][0].status = 'new';
  configPatch.summaryCounts = { studied: 29, new: 1 };
  configPatch.categories = buildPageConfig({ isLoggedIn: true }).categories.map((category) => ({
    ...category, count: 10, gender_supported: true
  }));
  configPatch.gender = { enabled: true, options: ['masculine', 'feminine'], min_count: 2 };
  configPatch.goals.enabled_modes.push('gender');
  return { isLoggedIn: true, wordsByCategory, configPatch };
}

function buildBoundedLearningPlan(chunks, compatibilityKey = 'ratio:1_1|audio->image') {
  const normalizedChunks = (Array.isArray(chunks) ? chunks : []).map((chunk) => {
    const targetWordIds = Array.isArray(chunk && chunk.target_word_ids)
      ? chunk.target_word_ids.slice()
      : [];
    const sessionWordIds = Array.isArray(chunk && chunk.word_ids)
      ? chunk.word_ids.slice()
      : targetWordIds.slice();
    return {
      category_ids: Array.isArray(chunk && chunk.category_ids) ? chunk.category_ids.slice() : [],
      word_ids: sessionWordIds,
      target_word_ids: targetWordIds,
      compatibility_key: compatibilityKey
    };
  });
  const firstChunk = normalizedChunks[0] || {
    category_ids: [],
    word_ids: [],
    target_word_ids: [],
    compatibility_key: compatibilityKey
  };
  const allSessionWordIds = normalizedChunks.flatMap((chunk) => chunk.word_ids);
  const allTargetWordIds = normalizedChunks.flatMap((chunk) => chunk.target_word_ids);

  return {
    category_ids: firstChunk.category_ids.slice(),
    word_ids: firstChunk.word_ids.slice(),
    target_word_ids: firstChunk.target_word_ids.slice(),
    compatibility_key: firstChunk.compatibility_key,
    chunks: normalizedChunks,
    criteria: '',
    mode: 'learning',
    matched_count: new Set(allTargetWordIds).size,
    planned_count: new Set(allSessionWordIds).size,
    expanded_count: Math.max(0, new Set(allSessionWordIds).size - new Set(allTargetWordIds).size),
    chunk_count: normalizedChunks.length,
    truncated: false
  };
}

function buildDeferredCategorySelectionFixture() {
  const categoryIds = [11, 22, 33, 44, 55, 66, 77, 88, 99, 110, 121, 132];
  const categories = categoryIds.map((categoryId, index) => ({
    id: categoryId,
    slug: `cat-${String.fromCharCode(97 + index)}`,
    name: `Cat ${String.fromCharCode(65 + index)}`,
    translation: `Cat ${String.fromCharCode(65 + index)}`,
    count: index < 6 ? 29 : 28,
    url: '#',
    mode: 'image',
    prompt_type: 'audio',
    option_type: 'image',
    learning_supported: true,
    gender_supported: false,
    aspect_bucket: 'ratio:1_1',
    hidden: false,
    preview: []
  }));
  const wordsByCategory = {};
  const ownerByWordId = {};
  categories.forEach((category, index) => {
    wordsByCategory[category.id] = buildCategoryWordRows(category.id, category.count, `L${index + 1}-`)
      .map((row) => Object.assign({}, row, {
        category_id: category.id,
        category_ids: [category.id],
        status: 'studied'
      }));
    wordsByCategory[category.id].forEach((row) => {
      ownerByWordId[row.id] = category.id;
    });
  });

  const categoryGroups = [
    [11, 44, 77],
    [22, 55, 88],
    [33, 66, 99],
    [110, 121, 132]
  ];
  const chunksByGroup = categoryGroups.map((group) => {
    const interleavedWordIds = [];
    const maximumCategorySize = Math.max(...group.map((categoryId) => wordsByCategory[categoryId].length));
    for (let wordIndex = 0; wordIndex < maximumCategorySize; wordIndex += 1) {
      group.forEach((categoryId) => {
        const row = wordsByCategory[categoryId][wordIndex];
        if (row) {
          interleavedWordIds.push(row.id);
        }
      });
    }
    const groupChunks = [];
    for (let offset = 0; offset < interleavedWordIds.length; offset += 15) {
      const wordIds = interleavedWordIds.slice(offset, offset + 15);
      groupChunks.push({
        category_ids: Array.from(new Set(wordIds.map((wordId) => ownerByWordId[wordId]))),
        word_ids: wordIds
      });
    }
    return groupChunks;
  });
  const chunks = [];
  const maximumGroupChunks = Math.max(...chunksByGroup.map((groupChunks) => groupChunks.length));
  for (let chunkIndex = 0; chunkIndex < maximumGroupChunks; chunkIndex += 1) {
    chunksByGroup.forEach((groupChunks) => {
      if (groupChunks[chunkIndex]) {
        chunks.push(groupChunks[chunkIndex]);
      }
    });
  }
  const allPlannedWordIds = chunks.flatMap((chunk) => chunk.word_ids);

  return {
    categoryIds,
    categories,
    wordsByCategory,
    ownerByWordId,
    allPlannedWordIds,
    selectionLaunchPlan: {
      category_ids: chunks[0].category_ids,
      word_ids: chunks[0].word_ids,
      chunks,
      criteria: 'studied',
      mode: 'practice',
      matched_count: allPlannedWordIds.length,
      planned_count: allPlannedWordIds.length,
      chunk_count: chunks.length,
      truncated: false
    }
  };
}

function buildPageConfig({ isLoggedIn }) {
  return {
    view: 'main',
    ajaxUrl: '/fake-admin-ajax.php',
    nonce: isLoggedIn ? 'nonce-1' : '',
    isLoggedIn: !!isLoggedIn,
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
        count: 30,
        url: '#',
        mode: 'image',
        prompt_type: 'audio',
        option_type: 'image',
        learning_supported: true,
        gender_supported: false,
        aspect_bucket: 'ratio:1_1',
        hidden: false,
        preview: []
      },
      {
        id: 22,
        slug: 'cat-b',
        name: 'Cat B',
        translation: 'Cat B',
        count: 30,
        url: '#',
        mode: 'image',
        prompt_type: 'audio',
        option_type: 'image',
        learning_supported: true,
        gender_supported: false,
        aspect_bucket: 'ratio:1_1',
        hidden: false,
        preview: []
      },
      {
        id: 33,
        slug: 'cat-c',
        name: 'Cat C',
        translation: 'Cat C',
        count: 30,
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
    visibleCategoryIds: [11, 22, 33],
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
      mode: 'listening',
      category_ids: [11, 22, 33],
      session_word_ids: [1101, 2201],
      type: 'review_chunk',
      reason_code: 'review_chunk_balanced',
      details: { chunk_size: 2 }
    },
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
      new: 0
    },
    hardWordDifficultyThreshold: 4,
    i18n: {
      selectionLabel: 'Select categories to study together',
      selectionWordsOnly: '%d words',
      selectionNewOnly: 'New words only',
      selectionStudiedOnly: 'In progress only',
      selectionLearnedOnly: 'Learned only',
      selectAll: 'Select all',
      deselectAll: 'Deselect all',
      noCategoriesSelected: 'Select at least one category.',
      noWordsInSelection: 'No quiz words are available for this selection.',
      noNewWordsInSelection: 'No new words are available for this selection.',
      noStudiedWordsInSelection: 'No in progress words are available for this selection.',
      noLearnedWordsInSelection: 'No learned words are available for this selection.',
      selectionLaunchError: 'Something went wrong. Please try again.',
      priorityFocusNew: 'New words',
      priorityFocusStudied: 'In progress words',
      priorityFocusLearned: 'Learned words',
      priorityFocusStarred: 'Starred words',
      priorityFocusHard: 'Hard words',
      continueLabel: 'Continue',
      repeatLabel: 'Repeat',
      categoriesLabel: 'Categories'
    }
  };
}

async function mountWordsetPage(page, options = {}) {
  const isLoggedIn = !!options.isLoggedIn;
  const wordsByCategory = (options.wordsByCategory && typeof options.wordsByCategory === 'object')
    ? options.wordsByCategory
    : buildCategoryWords();
  let config = buildPageConfig({ isLoggedIn });
  if (options.configPatch && typeof options.configPatch === 'object') {
    config = Object.assign({}, config, options.configPatch);
  }
  // These launch fixtures model audio-bearing production category metadata.
  config.categories = (config.categories || []).map((category) => Object.assign({ listening_supported: true }, category));
  const wordsByCategoryName = {};
  (Array.isArray(config.categories) ? config.categories : []).forEach((cat) => {
    const cid = Number(cat && cat.id) || 0;
    const name = String((cat && cat.name) || '');
    if (!cid || !name) {
      return;
    }
    wordsByCategoryName[name] = Array.isArray(wordsByCategory[cid]) ? wordsByCategory[cid] : [];
  });

  let releasePageScript;
  if (options.gameHash) {
    // A real path and query exercise the fragment cleanup via replaceState.
    const footer = options.lateQuizAssets ? `
      <script src="/wordset-pages.js"></script>
      <template data-ll-quiz-assets></template>
      <script>
        window.llToolsLoadFlashcardAssets = async template => {
          template.remove();
          await new Promise(requestAnimationFrame);
          window.initFlashcardWidget = window.__llDeferredWidget;
        };
      </script>` : '';
    await page.route('https://wordset.test/**', (route) => route.fulfill({
      contentType: 'text/html', body: buildWordsetMarkup() + footer
    }));
    if (footer) {
      // Hold the real parser-blocking script while we install the fixture's AJAX
      // handlers. The browser parses the quiz template only after the script runs.
      const ready = new Promise(resolve => { releasePageScript = resolve; });
      await page.route('https://wordset.test/wordset-pages.js', async route => {
        await ready;
        await route.fulfill({ contentType: 'text/javascript', body: wordsetScriptSource });
      });
    }
    await page.goto('https://wordset.test/wordsets/test-wordset/?source=game' + options.gameHash,
      { waitUntil: footer ? 'commit' : 'load' });
    if (footer) await page.locator('[data-ll-wordset-page]').waitFor({ state: 'attached' });
  } else {
    await page.goto('about:blank');
    await page.setContent(buildWordsetMarkup());
  }
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate((bootstrap) => {
    window.llWordsetPageData = bootstrap.config;
    window.__llLaunches = [];
    window.__llAlerts = [];
    window.__llLaunchTrace = [];
    window.__llVisualizerWarmups = 0;
    window.__llPublicCategoryRequests = {
      active: 0,
      maxActive: 0,
      categories: [],
      actions: [],
      requests: []
    };
    window.__llPublicCategoryDelayMs = Math.max(0, Number(bootstrap.publicCategoryDelayMs) || 0);
    window.__llSelectionPlanRequests = [];
    window.__llStudyWrites = [];
    window.__llRecommendationRequests = [];
    window.__llAbortedRequests = [];
    window.__llFailPublicCategoryOnce = '';
    window.__llFailPublicCategoryRemaining = {};
    window.__llHangPublicCategoryOnce = '';
    window.__llPartialPublicCategory = null;
    window.__llInitAttempts = [];
    window.__llInitFailureOnce = '';
    window.__llBoundedSessionAppends = [];
    window.__llBoundedSessionAppendFailureOnce = '';
    let publicCategoryWarmingRemaining = Math.max(
      0,
      Number(bootstrap.publicCategoryWarmingResponses) || 0
    );
    let selectionPlanHangRemaining = bootstrap.selectionPlanHangOnce ? 1 : 0;
    window.alert = function (message) {
      window.__llAlerts.push(String(message || ''));
    };
    window.jQuery('#ll-tools-close-flashcard').on('click.llTestClose', function (event) {
      event.preventDefault();
      window.jQuery('#ll-tools-flashcard-quiz-popup')
        .hide()
        .removeAttr('aria-busy');
      window.jQuery('#ll-tools-flashcard-popup').hide();
      window.jQuery(document).trigger('lltools:flashcard-closed');
    });

    window.LLFlashcards = window.LLFlashcards || {};
    window.LLFlashcards.AudioVisualizer = window.LLFlashcards.AudioVisualizer || {};
    window.LLFlashcards.AudioVisualizer.warmup = function () {
      window.__llVisualizerWarmups = Number(window.__llVisualizerWarmups || 0) + 1;
      window.__llLaunchTrace.push('warmup');
      return Promise.resolve(true);
    };
    window.LLFlashcards.Main = window.LLFlashcards.Main || {};
    window.LLFlashcards.Main.appendBoundedSelectionChunk = function (catNames) {
      const flash = window.llToolsFlashcardsData || {};
      window.__llBoundedSessionAppends.push({
        catNames: Array.isArray(catNames) ? catNames.slice() : [],
        sessionWordIds: Array.isArray(flash.sessionWordIds) ? flash.sessionWordIds.slice() : [],
        logicalSessionWordIds: Array.isArray(flash.logicalSessionWordIds)
          ? flash.logicalSessionWordIds.slice()
          : [],
        boundedCandidateCategoryIds: Object.keys(flash.boundedCandidateRowsByCategoryId || {})
          .map((value) => Number(value) || 0)
          .filter((value) => value > 0),
        sessionWordIdsByCategoryId: JSON.parse(JSON.stringify(flash.sessionWordIdsByCategoryId || {}))
      });

      const appendFailure = String(window.__llBoundedSessionAppendFailureOnce || '');
      if (appendFailure) {
        window.__llBoundedSessionAppendFailureOnce = '';
        if (appendFailure === 'throw') {
          throw new Error('test bounded append throw');
        }
        return Promise.reject(new Error('test bounded append rejection'));
      }

      return Promise.resolve({ success: true });
    };

    window.initFlashcardWidget = function (catNames, mode) {
      const flash = window.llToolsFlashcardsData || {};
      const plan = (flash.lastLaunchPlan && typeof flash.lastLaunchPlan === 'object')
        ? flash.lastLaunchPlan
        : ((flash.last_launch_plan && typeof flash.last_launch_plan === 'object') ? flash.last_launch_plan : {});
      const userStudyState = (flash.userStudyState && typeof flash.userStudyState === 'object')
        ? flash.userStudyState
        : {};
      const initAttempt = {
        mode: String(mode || ''),
        catNames: Array.isArray(catNames) ? catNames.slice() : [],
        sessionWordIds: Array.isArray(flash.sessionWordIds) ? flash.sessionWordIds.slice() : [],
        source: String(plan.source || ''),
        sessionStarModeOverride: String(flash.sessionStarModeOverride || flash.session_star_mode_override || '')
      };
      window.__llInitAttempts.push(initAttempt);
      const initFailure = String(window.__llInitFailureOnce || '');
      if (initFailure) {
        window.__llInitFailureOnce = '';
        if (initFailure === 'throw') {
          throw new Error('test init throw');
        }
        return Promise.reject(new Error('test init rejection'));
      }

      window.__llLaunches.push({
        mode: String(mode || ''),
        catNames: Array.isArray(catNames) ? catNames.slice() : [],
        sessionWordIds: Array.isArray(flash.sessionWordIds) ? flash.sessionWordIds.slice() : [],
        targetWordIds: Array.isArray(plan.details && plan.details.target_word_ids)
          ? plan.details.target_word_ids.slice()
          : [],
        logicalSessionWordIds: Array.isArray(flash.logicalSessionWordIds)
          ? flash.logicalSessionWordIds.slice()
          : [],
        boundedSessionContinuationType: typeof flash.boundedSessionContinuation,
        categoryIds: Array.isArray(plan.category_ids)
          ? plan.category_ids.slice()
          : (Array.isArray(userStudyState.category_ids) ? userStudyState.category_ids.slice() : []),
        hideCategoryDisplay: !!(
          plan.hide_category_display ||
          flash.hideCategoryDisplay ||
          flash.hide_category_display
        ),
        categoryDisplayOverride: String(
          flash.categoryDisplayOverride ||
          flash.category_display_override ||
          ''
        ),
        boundedSelectionPlan: !!(flash.boundedSelectionPlan || flash.bounded_selection_plan),
        boundedCandidateCategoryIds: Object.keys(flash.boundedCandidateRowsByCategoryId || {})
          .map((value) => Number(value) || 0)
          .filter((value) => value > 0),
        sessionWordIdsByCategoryId: JSON.parse(JSON.stringify(flash.sessionWordIdsByCategoryId || {})),
        sessionStarModeOverride: String(flash.sessionStarModeOverride || flash.session_star_mode_override || ''),
        source: String(plan.source || '')
      });
      window.__llLaunchTrace.push('init');
      return Promise.resolve();
    };

    const $ = window.jQuery;
    $.post = function (_url, request) {
      const deferred = $.Deferred();
      const action = request && request.action ? String(request.action) : '';
      if (action === 'll_user_study_save' || action === 'll_user_study_save_goals') {
        window.__llStudyWrites.push(action);
      }

      if (action === 'll_get_words_by_category' || action === 'll_get_flashcard_payload_page') {
        const categoryName = String((request && request.category) || '');
        const candidateIds = String((request && request.candidate_word_ids) || '')
          .split(',')
          .map((value) => Number(value) || 0)
          .filter((value, index, values) => value > 0 && values.indexOf(value) === index);
        window.__llPublicCategoryRequests.active += 1;
        window.__llPublicCategoryRequests.maxActive = Math.max(
          window.__llPublicCategoryRequests.maxActive,
          window.__llPublicCategoryRequests.active
        );
        window.__llPublicCategoryRequests.categories.push(categoryName);
        window.__llPublicCategoryRequests.actions.push(action);
        window.__llPublicCategoryRequests.requests.push({
          categoryName,
          candidateIds,
          includeOptionPool: String((request && request.include_option_pool) || ''),
          optionPoolLimit: String((request && request.option_pool_limit) || '')
        });
        let categoryRequestSettled = false;
        let categoryRequestTimer = null;
        const categoryPromise = deferred.promise();
        const settleCategoryRequest = () => {
          if (categoryRequestSettled) {
            return false;
          }
          categoryRequestSettled = true;
          window.__llPublicCategoryRequests.active = Math.max(
            0,
            window.__llPublicCategoryRequests.active - 1
          );
          return true;
        };
        const resolveCategoryRequest = () => {
          if (!settleCategoryRequest()) {
            return;
          }
          const remainingFailures = Math.max(
            0,
            Number((window.__llFailPublicCategoryRemaining || {})[categoryName]) || 0
          );
          if (remainingFailures > 0) {
            window.__llFailPublicCategoryRemaining[categoryName] = remainingFailures - 1;
            deferred.reject({
              status: 503,
              responseJSON: {
                success: false,
                data: { code: 'source_incomplete' }
              },
              getResponseHeader: () => ''
            });
            return;
          }
          if (String(window.__llFailPublicCategoryOnce || '') === categoryName) {
            window.__llFailPublicCategoryOnce = '';
            deferred.reject({
              status: 503,
              responseJSON: {
                success: false,
                data: { code: 'source_incomplete' }
              },
              getResponseHeader: () => ''
            });
            return;
          }
          if (
            publicCategoryWarmingRemaining > 0
            && (
              !String(bootstrap.publicCategoryWarmingAction || '')
              || String(bootstrap.publicCategoryWarmingAction || '') === action
            )
          ) {
            publicCategoryWarmingRemaining -= 1;
            deferred.reject({
              status: 429,
              responseJSON: {
                success: false,
                data: {
                  code: 'cache_warming',
                  retry_after: 0,
                  reason: String(bootstrap.publicCategoryWarmingReason || '')
                }
              },
              getResponseHeader: () => ''
            });
            return;
          }
          const categoryRows = Array.isArray(bootstrap.wordsByCategoryName[categoryName])
            ? bootstrap.wordsByCategoryName[categoryName]
            : [];
          let responseRows = categoryRows;
          const partialSpec = window.__llPartialPublicCategory;
          if (
            partialSpec
            && typeof partialSpec === 'object'
            && String(partialSpec.categoryName || '') === categoryName
          ) {
            const omitId = Number(partialSpec.omitId) || 0;
            if (--partialSpec.remaining === 0) {
              window.__llPartialPublicCategory = null;
            }
            responseRows = categoryRows.filter((row) => (Number(row && row.id) || 0) !== omitId);
          }
          deferred.resolve({
            success: true,
            data: action === 'll_get_flashcard_payload_page'
              ? {
                  schema: 1,
                  rows: responseRows,
                  next_cursor: '',
                  complete: true
                }
              : responseRows
          });
        };
        categoryPromise.abort = (reason) => {
          if (categoryRequestSettled) {
            return;
          }
          if (categoryRequestTimer) {
            window.clearTimeout(categoryRequestTimer);
            categoryRequestTimer = null;
          }
          if (!settleCategoryRequest()) {
            return;
          }
          window.__llAbortedRequests.push({ action, categoryName });
          const textStatus = String(reason || 'abort');
          deferred.reject({
            status: 0,
            llToolsTestAborted: true,
            getResponseHeader: () => ''
          }, textStatus, textStatus);
        };
        const publicCategoryDelayMs = Math.max(0, Number(window.__llPublicCategoryDelayMs) || 0);
        if (String(window.__llHangPublicCategoryOnce || '') === categoryName) {
          window.__llHangPublicCategoryOnce = '';
        } else if (publicCategoryDelayMs > 0) {
          categoryRequestTimer = window.setTimeout(resolveCategoryRequest, publicCategoryDelayMs);
        } else {
          resolveCategoryRequest();
        }
        return categoryPromise;
      }

      if (action === 'll_user_study_selection_launch_plan') {
        window.__llSelectionPlanRequests.push({
          categoryIds: Array.isArray(request.category_ids) ? request.category_ids.slice() : [],
          criteria: String(request.criteria || ''),
          mode: String(request.mode || ''),
          ...(request.pending_outcome_word_ids && { pendingOutcomeWordIds: JSON.parse(request.pending_outcome_word_ids) })
        });
        let planRequestSettled = false;
        let planRequestTimer = null;
        const planPromise = deferred.promise();
        planPromise.abort = (reason) => {
          if (planRequestSettled) {
            return;
          }
          planRequestSettled = true;
          if (planRequestTimer) {
            window.clearTimeout(planRequestTimer);
            planRequestTimer = null;
          }
          window.__llAbortedRequests.push({ action, categoryName: '' });
          const textStatus = String(reason || 'abort');
          deferred.reject({
            status: 0,
            llToolsTestAborted: true,
            getResponseHeader: () => ''
          }, textStatus, textStatus);
        };
        const resolvePlanRequest = () => {
          if (planRequestSettled) {
            return;
          }
          planRequestSettled = true;
          if (bootstrap.selectionPlanFailureStatus > 0) {
            deferred.reject({
              status: bootstrap.selectionPlanFailureStatus,
              responseJSON: {
                success: false,
                data: {
                  code: bootstrap.selectionPlanFailureStatus === 429 ? 'rate_limited' : 'selection_failed',
                  message: 'Something went wrong. Please try again.'
                }
              },
              getResponseHeader: () => ''
            });
            return;
          }

          let plan = (bootstrap.selectionLaunchPlan && typeof bootstrap.selectionLaunchPlan === 'object')
            ? bootstrap.selectionLaunchPlan
            : null;
          if (!plan) {
            const requestedCategoryIds = Array.isArray(request.category_ids)
              ? request.category_ids.map((id) => Number(id) || 0).filter(Boolean)
              : [];
            const criteria = String(request.criteria || '');
            const starredLookup = {};
            const state = (bootstrap.config.state && typeof bootstrap.config.state === 'object')
              ? bootstrap.config.state
              : {};
            (Array.isArray(state.starred_word_ids) ? state.starred_word_ids : []).forEach((id) => {
              starredLookup[Number(id) || 0] = true;
            });
            const selectedRows = [];
            const seenWordIds = {};
            const candidateLookup = {};
            String(request.candidate_word_ids || '').split(',').forEach((value) => {
              const wordId = Number(value) || 0;
              if (wordId > 0) {
                candidateLookup[wordId] = true;
              }
            });
            const hasCandidateScope = Object.keys(candidateLookup).length > 0;
            requestedCategoryIds.forEach((categoryId) => {
              const category = (Array.isArray(bootstrap.config.categories) ? bootstrap.config.categories : [])
                .find((item) => Number(item && item.id) === categoryId);
              const categoryName = String((category && category.name) || '');
              const rows = Array.isArray(bootstrap.wordsByCategoryName[categoryName])
                ? bootstrap.wordsByCategoryName[categoryName]
                : [];
              rows.forEach((row) => {
                const wordId = Number(row && row.id) || 0;
                const status = String((row && row.status) || 'new');
                const difficulty = Number((row && row.difficulty_score) || 0);
                const matches = !criteria
                  || (criteria === 'new' && status === 'new')
                  || (criteria === 'studied' && status === 'studied')
                  || (criteria === 'learned' && (status === 'mastered' || status === 'learned'))
                  || (criteria === 'starred' && !!starredLookup[wordId])
                  || (criteria === 'hard' && status !== 'new' && difficulty >= Number(bootstrap.config.hardWordDifficultyThreshold || 4));
                if (
                  !wordId
                  || !matches
                  || (hasCandidateScope && !candidateLookup[wordId])
                  || seenWordIds[wordId]
                ) {
                  return;
                }
                seenWordIds[wordId] = true;
                selectedRows.push({ wordId, categoryId });
              });
            });
            const requestedMode = String(request.mode || 'practice');
            const maximumWords = requestedMode === 'gender' ? 10 : 15;
            const chunkCount = selectedRows.length ? Math.ceil(selectedRows.length / maximumWords) : 0;
            const baseChunkSize = chunkCount ? Math.floor(selectedRows.length / chunkCount) : 0;
            const largerChunkCount = chunkCount ? selectedRows.length % chunkCount : 0;
            const chunks = [];
            let selectedOffset = 0;
            for (let chunkIndex = 0; chunkIndex < chunkCount; chunkIndex += 1) {
              const chunkSize = baseChunkSize + (chunkIndex < largerChunkCount ? 1 : 0);
              const chunkEntries = selectedRows.slice(selectedOffset, selectedOffset + chunkSize);
              selectedOffset += chunkSize;
              const chunkWordIds = chunkEntries.map((entry) => entry.wordId);
              const chunkCategoryIds = Array.from(new Set(chunkEntries.map((entry) => entry.categoryId)));
              chunks.push(Object.assign({
                category_ids: chunkCategoryIds,
                word_ids: chunkWordIds
              }, requestedMode === 'gender' ? {
                details: { gender_level: 1, gender_auto_continue: false }
              } : {}, requestedMode === 'learning' ? {
                target_word_ids: chunkWordIds.slice(),
                compatibility_key: 'ratio:1_1|audio->image'
              } : {}));
            }
            const firstChunk = chunks[0] || { category_ids: [], word_ids: [] };
            plan = {
              category_ids: firstChunk.category_ids.slice(),
              word_ids: firstChunk.word_ids.slice(),
              ...(requestedMode === 'learning' ? {
                target_word_ids: (firstChunk.target_word_ids || []).slice(),
                compatibility_key: String(firstChunk.compatibility_key || ''),
                expanded_count: 0
              } : {}),
              chunks,
              criteria,
              mode: requestedMode,
              matched_count: selectedRows.length,
              planned_count: selectedRows.length,
              chunk_count: chunks.length,
              truncated: false
            };
          }
          deferred.resolve({
            success: true,
            data: { plan }
          });
        };
        if (selectionPlanHangRemaining > 0) {
          selectionPlanHangRemaining -= 1;
        } else if (bootstrap.selectionPlanDelayMs > 0) {
          planRequestTimer = window.setTimeout(resolvePlanRequest, bootstrap.selectionPlanDelayMs);
        } else {
          resolvePlanRequest();
        }
        return planPromise;
      }

      if (action === 'll_user_study_recommendation') {
        const forceRefresh = Number((request && request.refresh) || 0) === 1;
        const requestRecord = {
          forceRefresh,
          preferredMode: String((request && request.preferred_mode) || ''),
          aborted: false,
          settled: false
        };
        window.__llRecommendationRequests.push(requestRecord);
        let recommendationTimer = null;
        const recommendationPromise = deferred.promise();
        const resolveRecommendation = () => {
          if (requestRecord.settled) {
            return;
          }
          requestRecord.settled = true;
          deferred.resolve({
            success: true,
            data: {
              next_activity: bootstrap.config.nextActivity,
              recommendation_queue: bootstrap.config.recommendationQueue || []
            }
          });
        };
        recommendationPromise.abort = () => {
          if (requestRecord.settled) {
            return;
          }
          requestRecord.settled = true;
          requestRecord.aborted = true;
          if (recommendationTimer) {
            window.clearTimeout(recommendationTimer);
            recommendationTimer = null;
          }
          window.__llAbortedRequests.push({ action, categoryName: '' });
          deferred.reject({
            status: 0,
            llToolsTestAborted: true,
            getResponseHeader: () => ''
          }, 'abort', 'abort');
        };
        const recommendationDelayMs = forceRefresh
          ? Math.max(0, Number(bootstrap.recommendationDelayMs) || 0)
          : 0;
        if (recommendationDelayMs > 0) {
          recommendationTimer = window.setTimeout(resolveRecommendation, recommendationDelayMs);
        } else {
          resolveRecommendation();
        }
        return recommendationPromise;
      }

      deferred.resolve({ success: true, data: {} });
      return deferred.promise();
    };
  }, {
    config,
    wordsByCategory,
    wordsByCategoryName,
    publicCategoryDelayMs: Math.max(0, Number(options.publicCategoryDelayMs) || 0),
    publicCategoryWarmingResponses: Math.max(0, Number(options.publicCategoryWarmingResponses) || 0),
    publicCategoryWarmingReason: String(options.publicCategoryWarmingReason || ''),
    publicCategoryWarmingAction: String(options.publicCategoryWarmingAction || ''),
    selectionLaunchPlan: options.selectionLaunchPlan || null,
    selectionPlanFailureStatus: Math.max(0, Number(options.selectionPlanFailureStatus) || 0),
    selectionPlanDelayMs: Math.max(0, Number(options.selectionPlanDelayMs) || 0),
    selectionPlanHangOnce: !!options.selectionPlanHangOnce,
    recommendationDelayMs: Math.max(0, Number(options.recommendationDelayMs) || 0)
  });

  if (releasePageScript) {
    await page.evaluate(() => {
      window.__llDeferredWidget = window.initFlashcardWidget;
      delete window.initFlashcardWidget;
    });
    releasePageScript();
    await page.waitForLoadState('domcontentloaded');
  } else {
    await page.addScriptTag({ content: wordsetScriptSource });
  }
}

async function selectAllCategories(page) {
  await page.locator('[data-ll-wordset-select]').first().check();
  await page.locator('[data-ll-wordset-selection-bar]').getByRole('button', { name: 'Select all', exact: true }).click();
}

async function startInProgressPracticeSelection(page) {
  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();
}

async function invokeBoundedSessionContinuation(page, callCount = 1) {
  return page.evaluate(async (requestedCallCount) => {
    const flash = window.llToolsFlashcardsData || {};
    const continuation = flash.boundedSessionContinuation;
    if (typeof continuation !== 'function') {
      return {
        callable: false,
        samePromise: false,
        outcomes: []
      };
    }

    const count = Math.max(1, Number(requestedCallCount) || 1);
    const promises = [];
    for (let index = 0; index < count; index += 1) {
      try {
        promises.push(continuation());
      } catch (error) {
        promises.push(Promise.reject(error));
      }
    }
    const samePromise = promises.length < 2 || promises.every((promise) => promise === promises[0]);
    const outcomes = await Promise.all(promises.map((promise) => Promise.resolve(promise).then(
      (value) => ({ status: 'fulfilled', value }),
      (error) => ({ status: 'rejected', message: String((error && error.message) || error || '') })
    )));

    return {
      callable: true,
      samePromise,
      outcomes
    };
  }, callCount);
}

test('logged-out select-all shows real word count and allows listening launch', async ({ page }) => {
  await mountWordsetPage(page, { isLoggedIn: false });

  await selectAllCategories(page);
  await expect(page.locator('[data-ll-wordset-selection-new-only]')).toBeHidden();

  await expect.poll(async () => {
    return page.locator('[data-ll-wordset-selection-text]').innerText();
  }).toContain('90');

  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]')).toBeEnabled();

  await page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => {
      return Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0;
    });
  }).toBe(1);

  const launch = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches : [];
    return launches.length ? launches[launches.length - 1] : null;
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('listening');
  expect(launch.sessionWordIds).toEqual([]);
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);
});

test('guest top Practice hands all visible mixed lessons to the widget without fetching every category first', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const config = buildPageConfig({ isLoggedIn: false });
  const categories = config.categories.map(category => ({ ...category, count: 8 }));
  Object.assign(categories[1], { mode: 'text', option_type: 'text', aspect_bucket: 'text' });
  categories[2].aspect_bucket = 'ratio:16_9';
  categories.push(
    { ...categories[0], id: 44, slug: 'cat-d', name: 'Cat D' },
    { ...categories[0], id: 55, slug: 'ignored', name: 'Ignored', hidden: true },
    { ...categories[0], id: 66, slug: 'private', name: 'Private', is_public: false }
  );
  await mountWordsetPage(page, {
    isLoggedIn: false,
    wordsByCategory: Object.fromEntries(categories.map(({ id, count }) => [id, buildCategoryWordRows(id, count)])),
    configPatch: {
      categories,
      visibleCategoryIds: [11, 22, 33, 44],
      hiddenCategoryIds: [55],
      goals: { ...config.goals, ignored_category_ids: [55] },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await page.locator('[data-ll-wordset-start-mode][data-mode="practice"]').click();
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const { launch, requests, alerts } = await page.evaluate(() => ({
    launch: window.__llLaunches[0],
    requests: window.__llPublicCategoryRequests.categories,
    alerts: window.__llAlerts
  }));
  expect(requests).toEqual([]);
  expect(alerts).toEqual([]);
  expect(launch.mode).toBe('practice');
  expect(launch.catNames.sort()).toEqual(['Cat A', 'Cat B', 'Cat C', 'Cat D']);
  expect(launch.categoryIds.sort((a, b) => a - b)).toEqual([11, 22, 33, 44]);
  expect(launch.sessionWordIds).toEqual([]);
  expect(launch.boundedSelectionPlan).toBe(false);
});

test('guest lesson Practice gives just the chosen category to the widget once', async ({ page }) => {
  const config = buildPageConfig({ isLoggedIn: false });
  config.categories[0].count = 8;
  await mountWordsetPage(page, {
    isLoggedIn: false,
    wordsByCategory: { 11: buildCategoryWordRows(11, 8) },
    configPatch: { categories: config.categories }
  });
  await page.locator('[data-ll-wordset-category-mode][data-mode="practice"][data-cat-id="11"]').click();
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  expect(await page.evaluate(() => ({
    ids: window.__llLaunches[0].categoryIds,
    incremental: window.llToolsFlashcardsData.incrementalPractice,
    requests: window.__llPublicCategoryRequests.categories
  }))).toEqual({ ids: [11], incremental: true, requests: [] });
});

test('logged-out public practice hydration serializes category cache misses', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: false,
    publicCategoryDelayMs: 100
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const requestStats = await page.evaluate(() => window.__llPublicCategoryRequests);
  expect(requestStats.categories).toEqual(['Cat A', 'Cat B', 'Cat C']);
  expect(requestStats.maxActive).toBe(1);
  expect(requestStats.active).toBe(0);
});

test('ordinary selection hydration applies its deadline and retries one timeout', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: false,
    configPatch: { selectionLaunchRequestTimeoutMs: 250 }
  });
  await page.evaluate(() => {
    window.__llHangPublicCategoryOnce = 'Cat A';
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  const state = await page.evaluate(() => ({
    categories: window.__llPublicCategoryRequests.categories.slice(),
    maxActive: window.__llPublicCategoryRequests.maxActive,
    abortedRequests: window.__llAbortedRequests.slice(),
    alerts: window.__llAlerts.slice()
  }));
  expect(state.categories).toEqual(['Cat A', 'Cat A', 'Cat B', 'Cat C']);
  expect(state.maxActive).toBe(1);
  expect(state.abortedRequests).toContainEqual({
    action: 'll_get_flashcard_payload_page',
    categoryName: 'Cat A'
  });
  expect(state.alerts).toEqual([]);
});

test('ordinary selection hydration exposes an error after transient retries are exhausted', async ({ page }) => {
  await mountWordsetPage(page, { isLoggedIn: false });
  await page.evaluate(() => {
    window.__llFailPublicCategoryRemaining = { 'Cat A': 3 };
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llAlerts.length), { timeout: 10000 }).toBe(1);

  const state = await page.evaluate(() => ({
    categories: window.__llPublicCategoryRequests.categories.slice(),
    maxActive: window.__llPublicCategoryRequests.maxActive,
    active: window.__llPublicCategoryRequests.active,
    launches: window.__llLaunches.slice(),
    alerts: window.__llAlerts.slice(),
    quizBusy: window.jQuery('#ll-tools-flashcard-quiz-popup').attr('aria-busy') || ''
  }));
  expect(state.categories).toEqual(['Cat A', 'Cat A', 'Cat A']);
  expect(state.maxActive).toBe(1);
  expect(state.active).toBe(0);
  expect(state.launches).toEqual([]);
  expect(state.alerts).toEqual(['Something went wrong. Please try again.']);
  expect(state.quizBusy).not.toBe('true');

  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const retried = await page.evaluate(() => ({
    categories: window.__llPublicCategoryRequests.categories.slice(),
    alerts: window.__llAlerts.slice()
  }));
  expect(retried.categories).toEqual(['Cat A', 'Cat A', 'Cat A', 'Cat A', 'Cat B', 'Cat C']);
  expect(retried.alerts).toEqual(['Something went wrong. Please try again.']);
});

test('bounded selection planning applies its deadline and closes the loader on timeout', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    selectionPlanHangOnce: true,
    configPatch: Object.assign({}, fixture.configPatch, {
      selectionLaunchRequestTimeoutMs: 250
    })
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llAlerts.length)).toBe(1);

  const state = await page.evaluate(() => ({
    planRequests: window.__llSelectionPlanRequests.slice(),
    abortedRequests: window.__llAbortedRequests.slice(),
    launches: window.__llLaunches.slice(),
    alerts: window.__llAlerts.slice(),
    quizBusy: window.jQuery('#ll-tools-flashcard-quiz-popup').attr('aria-busy') || ''
  }));
  expect(state.planRequests).toHaveLength(1);
  expect(state.abortedRequests).toContainEqual({
    action: 'll_user_study_selection_launch_plan',
    categoryName: ''
  });
  expect(state.launches).toEqual([]);
  expect(state.alerts).toEqual(['Something went wrong. Please try again.']);
  expect(state.quizBusy).not.toBe('true');
});

test('logged-out public practice keeps loading while a category cache warms', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: false,
    publicCategoryDelayMs: 50,
    publicCategoryWarmingResponses: 1
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect(page.locator('#ll-tools-flashcard-quiz-popup')).toHaveAttribute('aria-busy', 'true');
  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const requestStats = await page.evaluate(() => window.__llPublicCategoryRequests);
  expect(requestStats.categories).toEqual(['Cat A', 'Cat A', 'Cat B', 'Cat C']);
  expect(requestStats.maxActive).toBe(1);
});

test('logged-out public practice keeps warming beyond five materializer batches', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: false,
    publicCategoryWarmingResponses: 6
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect(page.locator('#ll-tools-flashcard-quiz-popup')).toHaveAttribute('aria-busy', 'true');
  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }, { timeout: 15000 }).toBe(1);

  const requestStats = await page.evaluate(() => window.__llPublicCategoryRequests);
  expect(requestStats.categories.slice(0, 7)).toEqual(Array(7).fill('Cat A'));
  expect(requestStats.maxActive).toBe(1);
  expect(requestStats.active).toBe(0);
});

test('a listening replacement cancels public warming without a late practice launch', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: false,
    publicCategoryWarmingResponses: 20
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect(page.locator('#ll-tools-flashcard-quiz-popup')).toHaveAttribute('aria-busy', 'true');
  await expect.poll(async () => {
    return page.evaluate(() => window.__llPublicCategoryRequests.categories.length);
  }).toBe(1);

  await page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]').click({ force: true });
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const requestCountAtReplacement = await page.evaluate(() => {
    return window.__llPublicCategoryRequests.categories.length;
  });

  await page.waitForTimeout(1250);

  const state = await page.evaluate(() => ({
    requests: window.__llPublicCategoryRequests.categories.slice(),
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source
    })),
    alerts: window.__llAlerts.slice()
  }));
  expect(requestCountAtReplacement).toBe(1);
  expect(state.requests).toEqual(['Cat A']);
  expect(state.launches).toEqual([{
    mode: 'listening',
    source: 'wordset_selection_start'
  }]);
  expect(state.alerts).toEqual([]);
});

test('a bounded replacement cancels public warming without a stale launch', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch,
    publicCategoryDelayMs: 10000
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llPublicCategoryRequests.active)).toBe(1);

  await page.evaluate(() => { window.__llPublicCategoryDelayMs = 0; });
  await page.locator('[data-ll-wordset-selection-priority-only]').check({ force: true });
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click({ force: true });
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  await page.waitForTimeout(1250);

  const state = await page.evaluate(() => ({
    actions: window.__llPublicCategoryRequests.actions.slice(),
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source,
      boundedSelectionPlan: launch.boundedSelectionPlan
    })),
    abortedRequests: window.__llAbortedRequests.slice(),
    alerts: window.__llAlerts.slice()
  }));
  expect(state.actions.filter((action) => action === 'll_get_words_by_category')).toHaveLength(3);
  expect(state.launches).toEqual([{
    mode: 'practice',
    source: 'wordset_selection_bounded_start',
    boundedSelectionPlan: true
  }]);
  expect(state.abortedRequests).toEqual([{
    action: 'll_get_words_by_category',
    categoryName: 'Cat A'
  }]);
  expect(state.alerts).toEqual([]);
});

test('closing logged-out practice aborts an active hydration without a late launch', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: false,
    publicCategoryDelayMs: 1000
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect(page.locator('#ll-tools-flashcard-quiz-popup')).toHaveAttribute('aria-busy', 'true');
  await expect.poll(async () => {
    return page.evaluate(() => window.__llPublicCategoryRequests.active);
  }).toBe(1);

  await page.locator('#ll-tools-close-flashcard').click();
  const requestCountAtClose = await page.evaluate(() => {
    return window.__llPublicCategoryRequests.categories.length;
  });

  await page.waitForTimeout(1250);

  const state = await page.evaluate(() => ({
    requestCount: window.__llPublicCategoryRequests.categories.length,
    activeRequests: window.__llPublicCategoryRequests.active,
    abortedRequests: window.__llAbortedRequests.slice(),
    launches: window.__llLaunches.length,
    popupVisible: window.jQuery('#ll-tools-flashcard-popup').is(':visible'),
    quizPopupVisible: window.jQuery('#ll-tools-flashcard-quiz-popup').is(':visible')
  }));
  expect(requestCountAtClose).toBe(1);
  expect(state.requestCount).toBe(requestCountAtClose);
  expect(state.activeRequests).toBe(0);
  expect(state.abortedRequests).toEqual([{
    action: 'll_get_flashcard_payload_page',
    categoryName: 'Cat A'
  }]);
  expect(state.launches).toBe(0);
  expect(state.popupVisible).toBeFalsy();
  expect(state.quizPopupVisible).toBeFalsy();
});

test('closing a direct-category quiz aborts its active hydration without a late launch', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: false,
    publicCategoryDelayMs: 10000
  });

  await page.locator('[data-ll-wordset-category-mode][data-mode="learning"][data-cat-id="11"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llPublicCategoryRequests.active)).toBe(1);

  await page.locator('#ll-tools-close-flashcard').click();
  await page.waitForTimeout(100);

  const state = await page.evaluate(() => ({
    requests: window.__llPublicCategoryRequests.categories.slice(),
    activeRequests: window.__llPublicCategoryRequests.active,
    abortedRequests: window.__llAbortedRequests.slice(),
    launches: window.__llLaunches.slice(),
    alerts: window.__llAlerts.slice(),
    popupVisible: window.jQuery('#ll-tools-flashcard-popup').is(':visible')
  }));
  expect(state.requests).toEqual(['Cat A']);
  expect(state.activeRequests).toBe(0);
  expect(state.abortedRequests).toEqual([{
    action: 'll_get_flashcard_payload_page',
    categoryName: 'Cat A'
  }]);
  expect(state.launches).toEqual([]);
  expect(state.alerts).toEqual([]);
  expect(state.popupVisible).toBeFalsy();
});

test('closing a standard-results hydration aborts it without a late follow-up launch', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: {
      11: buildCategoryWordRows(11, 8, 'A'),
      22: buildCategoryWordRows(22, 8, 'B'),
      33: buildCategoryWordRows(33, 8, 'C')
    },
    recommendationDelayMs: 1
  });

  await page.locator('[data-ll-wordset-select][value="11"]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  await page.evaluate(() => {
    window.__llPublicCategoryDelayMs = 10000;
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'practice' }]);
  });
  const differentButton = page.locator('#ll-study-results-different-chunk');
  await expect(differentButton).toBeVisible();
  await expect(differentButton).toBeEnabled();
  await differentButton.click();
  await expect.poll(async () => page.evaluate(() => window.__llPublicCategoryRequests.active)).toBe(1);

  await page.locator('#ll-tools-close-flashcard').click();
  await page.waitForTimeout(100);

  const state = await page.evaluate(() => ({
    requests: window.__llPublicCategoryRequests.categories.slice(),
    activeRequests: window.__llPublicCategoryRequests.active,
    abortedRequests: window.__llAbortedRequests.slice(),
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source,
      categoryIds: launch.categoryIds.slice()
    })),
    alerts: window.__llAlerts.slice(),
    popupVisible: window.jQuery('#ll-tools-flashcard-popup').is(':visible')
  }));
  expect(state.requests).toEqual(['Cat A', 'Cat B']);
  expect(state.activeRequests).toBe(0);
  expect(state.abortedRequests).toEqual([{
    action: 'll_get_flashcard_payload_page',
    categoryName: 'Cat B'
  }]);
  expect(state.launches).toEqual([{
    mode: 'practice',
    source: 'wordset_selection_bounded_start',
    categoryIds: [11]
  }]);
  expect(state.alerts).toEqual([]);
  expect(state.popupVisible).toBeFalsy();
});

test('closing a held top recommendation aborts it without fallback or a stale launch', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: true,
    configPatch: {
      nextActivity: null,
      recommendationQueue: []
    },
    recommendationDelayMs: 10000
  });

  await page.locator('[data-ll-wordset-start-mode][data-mode="practice"]').click();
  await expect.poll(async () => page.evaluate(() => {
    return window.__llRecommendationRequests.filter((request) => request.forceRefresh).length;
  })).toBe(1);

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-closed');
  });
  await page.waitForTimeout(100);

  const state = await page.evaluate(() => ({
    forcedRequests: window.__llRecommendationRequests.filter((request) => request.forceRefresh),
    abortedRequests: window.__llAbortedRequests.slice(),
    publicRequestCount: window.__llPublicCategoryRequests.categories.length,
    launches: window.__llLaunches.slice(),
    alerts: window.__llAlerts.slice(),
    popupVisible: window.jQuery('#ll-tools-flashcard-popup').is(':visible')
  }));
  expect(state.forcedRequests).toEqual([{
    forceRefresh: true,
    preferredMode: 'practice',
    aborted: true,
    settled: true
  }]);
  expect(state.abortedRequests).toEqual([{
    action: 'll_user_study_recommendation',
    categoryName: ''
  }]);
  expect(state.publicRequestCount).toBe(0);
  expect(state.launches).toEqual([]);
  expect(state.alerts).toEqual([]);
  expect(state.popupVisible).toBeFalsy();
});

test('a listening replacement aborts a held top recommendation and survives without stale fallback', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: true,
    configPatch: {
      nextActivity: null,
      recommendationQueue: []
    },
    recommendationDelayMs: 10000
  });

  await page.locator('[data-ll-wordset-start-mode][data-mode="practice"]').click();
  await expect.poll(async () => page.evaluate(() => {
    return window.__llRecommendationRequests.filter((request) => request.forceRefresh).length;
  })).toBe(1);
  await page.locator('[data-ll-wordset-start-mode][data-mode="listening"]').click({ force: true });
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  await page.waitForTimeout(100);

  const state = await page.evaluate(() => ({
    forcedRequests: window.__llRecommendationRequests.filter((request) => request.forceRefresh),
    abortedRequests: window.__llAbortedRequests.slice(),
    publicRequestCount: window.__llPublicCategoryRequests.categories.length,
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source
    })),
    alerts: window.__llAlerts.slice()
  }));
  expect(state.forcedRequests).toEqual([{
    forceRefresh: true,
    preferredMode: 'practice',
    aborted: true,
    settled: true
  }]);
  expect(state.abortedRequests).toEqual([{
    action: 'll_user_study_recommendation',
    categoryName: ''
  }]);
  expect(state.publicRequestCount).toBe(0);
  expect(state.launches).toEqual([{
    mode: 'listening',
    source: 'wordset_top_start_listening_full'
  }]);
  expect(state.alerts).toEqual([]);
});

test('a listening replacement aborts an in-flight next-card hydration without a stale launch', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: true,
    configPatch: {
      nextActivity: {
        mode: 'practice',
        category_ids: [22],
        session_word_ids: [],
        type: 'review_chunk',
        reason_code: 'test_next_card_hydration',
        details: {}
      },
      recommendationQueue: []
    },
    publicCategoryDelayMs: 10000
  });

  await page.locator('[data-ll-wordset-next]').click();
  await expect.poll(async () => page.evaluate(() => ({
    categories: window.__llPublicCategoryRequests.categories.slice(),
    active: window.__llPublicCategoryRequests.active
  }))).toEqual({ categories: ['Cat B'], active: 1 });

  await page.locator('[data-ll-wordset-start-mode][data-mode="listening"]').click({ force: true });
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  await page.waitForTimeout(100);

  const state = await page.evaluate(() => ({
    categories: window.__llPublicCategoryRequests.categories.slice(),
    activeRequests: window.__llPublicCategoryRequests.active,
    abortedRequests: window.__llAbortedRequests.slice(),
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source
    })),
    alerts: window.__llAlerts.slice()
  }));
  expect(state.categories).toEqual(['Cat B']);
  expect(state.activeRequests).toBe(0);
  expect(state.abortedRequests).toEqual([{
    action: 'll_get_flashcard_payload_page',
    categoryName: 'Cat B'
  }]);
  expect(state.launches).toEqual([{
    mode: 'listening',
    source: 'wordset_top_start_listening_full'
  }]);
  expect(state.alerts).toEqual([]);
});

test('closing during a signed-in bounded plan aborts without stale UI', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch,
    selectionPlanDelayMs: 1000
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llSelectionPlanRequests.length)).toBe(1);
  await page.locator('#ll-tools-close-flashcard').click();

  await page.waitForTimeout(1250);

  const state = await page.evaluate(() => ({
    abortedRequests: window.__llAbortedRequests.slice(),
    launches: window.__llLaunches.slice(),
    alerts: window.__llAlerts.slice(),
    publicRequestCount: window.__llPublicCategoryRequests.actions.length,
    popupVisible: window.jQuery('#ll-tools-flashcard-popup').is(':visible')
  }));
  expect(state.abortedRequests).toEqual([{
    action: 'll_user_study_selection_launch_plan',
    categoryName: ''
  }]);
  expect(state.launches).toEqual([]);
  expect(state.alerts).toEqual([]);
  expect(state.publicRequestCount).toBe(0);
  expect(state.popupVisible).toBeFalsy();
});

test('closing during signed-in bounded hydration aborts without a late launch', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch,
    publicCategoryDelayMs: 1000
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => ({
    plans: window.__llSelectionPlanRequests.length,
    activeHydrations: window.__llPublicCategoryRequests.active
  }))).toEqual({ plans: 1, activeHydrations: 1 });
  await page.locator('#ll-tools-close-flashcard').click();

  await page.waitForTimeout(1250);

  const state = await page.evaluate(() => ({
    abortedRequests: window.__llAbortedRequests.slice(),
    activeHydrations: window.__llPublicCategoryRequests.active,
    launches: window.__llLaunches.slice(),
    alerts: window.__llAlerts.slice(),
    popupVisible: window.jQuery('#ll-tools-flashcard-popup').is(':visible')
  }));
  expect(state.abortedRequests).toEqual([{
    action: 'll_get_words_by_category',
    categoryName: 'Cat A'
  }]);
  expect(state.activeHydrations).toBe(0);
  expect(state.launches).toEqual([]);
  expect(state.alerts).toEqual([]);
  expect(state.popupVisible).toBeFalsy();
});

test('logged-in listening launches ignore recommendation chunk IDs for top and selection starts', async ({ page }) => {
  await mountWordsetPage(page, { isLoggedIn: true });

  await page.locator('[data-ll-wordset-start-mode][data-mode="listening"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => {
      return Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0;
    });
  }).toBe(1);

  const topLaunch = await page.evaluate(() => {
    return (window.__llLaunches && window.__llLaunches[0]) || null;
  });

  expect(topLaunch).not.toBeNull();
  expect(topLaunch.mode).toBe('listening');
  expect(topLaunch.sessionWordIds).toEqual([]);
  expect(topLaunch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);

  await selectAllCategories(page);
  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]')).toBeEnabled();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => {
      return Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0;
    });
  }).toBe(2);

  const selectionLaunch = await page.evaluate(() => {
    return (window.__llLaunches && window.__llLaunches[1]) || null;
  });

  expect(selectionLaunch).not.toBeNull();
  expect(selectionLaunch.mode).toBe('listening');
  expect(selectionLaunch.sessionWordIds).toEqual([]);
  expect(selectionLaunch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);
});

test('listening top launch warms visualizer before async init path', async ({ page }) => {
  await mountWordsetPage(page, { isLoggedIn: true });

  await page.locator('[data-ll-wordset-start-mode][data-mode="listening"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const trace = await page.evaluate(() => ({
    warmups: Number(window.__llVisualizerWarmups || 0),
    order: Array.isArray(window.__llLaunchTrace) ? window.__llLaunchTrace.slice() : []
  }));

  expect(trace.warmups).toBeGreaterThan(0);
  expect(trace.order.length).toBeGreaterThan(1);
  expect(trace.order[0]).toBe('warmup');
  expect(trace.order).toContain('init');
});

test('selection listening launch skips dashboard bulk word fetch and opens immediately', async ({ page }) => {
  await mountWordsetPage(page, { isLoggedIn: true });

  await page.evaluate(() => {
    const $ = window.jQuery;
    const originalPost = $.post.bind($);

    window.__llFetchWordsCalls = 0;
    window.__llFetchWordsPending = 0;
    window.__llFetchWordsResolvers = [];

    $.post = function (url, request) {
      const action = request && request.action ? String(request.action) : '';
      if (action === 'll_get_flashcard_payload_page') {
        window.__llFetchWordsCalls += 1;
        window.__llFetchWordsPending += 1;
        const deferred = $.Deferred();
        window.__llFetchWordsResolvers.push(() => {
          window.__llFetchWordsPending = Math.max(0, (window.__llFetchWordsPending || 0) - 1);
          deferred.resolve({
            success: true,
            data: {
              schema: 1,
              rows: [],
              next_cursor: '',
              complete: true
            }
          });
        });
        return deferred.promise();
      }
      return originalPost(url, request);
    };

    window.__llReleaseFetchWords = function () {
      const resolvers = Array.isArray(window.__llFetchWordsResolvers)
        ? window.__llFetchWordsResolvers.splice(0)
        : [];
      resolvers.forEach((resolve) => {
        try { resolve(); } catch (_) {}
      });
    };
  });

  await selectAllCategories(page);
  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]')).toBeEnabled();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const state = await page.evaluate(() => ({
    fetchCalls: Number(window.__llFetchWordsCalls || 0),
    fetchPending: Number(window.__llFetchWordsPending || 0)
  }));

  expect(state.fetchCalls).toBe(0);
  expect(state.fetchPending).toBe(0);

  const launch = await page.evaluate(() => {
    return (window.__llLaunches && window.__llLaunches[0]) || null;
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('listening');
  expect(launch.sessionWordIds).toEqual([]);
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);

  await page.evaluate(() => {
    if (typeof window.__llReleaseFetchWords === 'function') {
      window.__llReleaseFetchWords();
    }
  });
});

test('practice selection opens loading popup before selected categories finish loading', async ({ page }) => {
  const responseWords = buildCategoryWords();
  await mountWordsetPage(page, { isLoggedIn: true, wordsByCategory: responseWords });

  await page.evaluate((wordsByCategory) => {
    const $ = window.jQuery;
    const originalPost = $.post.bind($);

    window.__llFetchWordsCalls = 0;
    window.__llFetchWordsPending = 0;
    window.__llFetchWordsResolvers = [];
    window.__llReleaseAllFetchWords = false;

    $.post = function (url, request) {
      const action = request && request.action ? String(request.action) : '';
      if (action === 'll_get_flashcard_payload_page' || action === 'll_get_words_by_category') {
        window.__llFetchWordsCalls += 1;
        window.__llFetchWordsPending += 1;
        const deferred = $.Deferred();
        const categoryId = Number(request && request.category_id) || 0;
        const resolveRequest = () => {
          window.__llFetchWordsPending = Math.max(0, (window.__llFetchWordsPending || 0) - 1);
          deferred.resolve({
            success: true,
            data: action === 'll_get_flashcard_payload_page'
              ? {
                  schema: 1,
                  rows: Array.isArray(wordsByCategory[categoryId])
                    ? wordsByCategory[categoryId]
                    : [],
                  next_cursor: '',
                  complete: true
                }
              : (Array.isArray(wordsByCategory[categoryId]) ? wordsByCategory[categoryId] : [])
          });
        };
        if (window.__llReleaseAllFetchWords) {
          window.setTimeout(resolveRequest, 0);
        } else {
          window.__llFetchWordsResolvers.push(resolveRequest);
        }
        return deferred.promise();
      }
      return originalPost(url, request);
    };

    window.__llReleaseFetchWords = function () {
      window.__llReleaseAllFetchWords = true;
      const resolvers = Array.isArray(window.__llFetchWordsResolvers)
        ? window.__llFetchWordsResolvers.splice(0)
        : [];
      resolvers.forEach((resolve) => {
        try { resolve(); } catch (_) {}
      });
    };
  }, responseWords);

  await selectAllCategories(page);
  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]')).toBeEnabled();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Number(window.__llFetchWordsPending || 0));
  }).toBe(1);

  const loadingState = await page.evaluate(() => {
    const popup = document.getElementById('ll-tools-flashcard-popup');
    const quizPopup = document.getElementById('ll-tools-flashcard-quiz-popup');
    const loader = document.getElementById('ll-tools-loading-animation');

    return {
      popupDisplay: popup ? window.getComputedStyle(popup).display : '',
      quizDisplay: quizPopup ? window.getComputedStyle(quizPopup).display : '',
      loaderDisplay: loader ? window.getComputedStyle(loader).display : '',
      quizLoading: quizPopup ? quizPopup.classList.contains('ll-round-loading-active') : false,
      quizBusy: quizPopup ? quizPopup.getAttribute('aria-busy') : '',
      bodyOpen: document.body.classList.contains('ll-tools-flashcard-open'),
      launchCount: Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0,
      fetchCalls: Number(window.__llFetchWordsCalls || 0)
    };
  });

  expect(loadingState.fetchCalls).toBe(1);
  expect(loadingState.launchCount).toBe(0);
  expect(loadingState.popupDisplay).not.toBe('none');
  expect(loadingState.quizDisplay).not.toBe('none');
  expect(loadingState.loaderDisplay).not.toBe('none');
  expect(loadingState.quizLoading).toBe(true);
  expect(loadingState.quizBusy).toBe('true');
  expect(loadingState.bodyOpen).toBe(true);

  await page.evaluate(() => {
    if (typeof window.__llReleaseFetchWords === 'function') {
      window.__llReleaseFetchWords();
    }
  });

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const launch = await page.evaluate(() => {
    return (window.__llLaunches && window.__llLaunches[0]) || null;
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('practice');
  expect(launch.source).toBe('wordset_selection_bounded_start');
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);
});

test('logged-in practice top launch falls back to visible categories when recommendation categories are stale', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: true,
    configPatch: {
      nextActivity: {
        mode: 'practice',
        category_ids: [9999],
        session_word_ids: [999901],
        type: 'review_chunk',
        reason_code: 'review_chunk_balanced',
        details: { chunk_size: 1 }
      },
      recommendationQueue: []
    }
  });

  await page.locator('[data-ll-wordset-start-mode][data-mode="practice"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => {
      return Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0;
    });
  }).toBe(1);

  const launch = await page.evaluate(() => {
    return (window.__llLaunches && window.__llLaunches[0]) || null;
  });
  const alerts = await page.evaluate(() => {
    return Array.isArray(window.__llAlerts) ? window.__llAlerts.slice() : [];
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('practice');
  expect(launch.source).toBe('wordset_top_start_fallback');
  expect(launch.sessionWordIds).toHaveLength(6);
  expect(launch.categoryIds).toEqual([11, 22, 33]);
  expect(launch.logicalSessionWordIds).toHaveLength(6);
  expect(launch.boundedSessionContinuationType).toBe('undefined');
  expect(alerts).toEqual([]);
});

test('hard-word practice recommendations randomize the starting category order for session launches', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 5, 'A'),
    22: buildCategoryWordRows(22, 5, 'B'),
    33: buildCategoryWordRows(33, 5, 'C')
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    configPatch: {
      nextActivity: {
        mode: 'practice',
        category_ids: [11, 22, 33],
        session_word_ids: [1101, 1102, 1103, 2201, 2202, 3301],
        type: 'priority_focus',
        reason_code: 'priority_focus',
        details: {
          chunk_size: 6,
          priority_focus: 'hard'
        }
      },
      recommendationQueue: []
    }
  });

  await page.evaluate(() => {
    // Keep the shuffle deterministic even if unrelated UI work also consumes randomness.
    Math.random = function () {
      return 0;
    };
  });

  await page.locator('[data-ll-wordset-start-mode][data-mode="practice"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => {
      return Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0;
    });
  }).toBe(1);

  const launch = await page.evaluate(() => {
    return (window.__llLaunches && window.__llLaunches[0]) || null;
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('practice');
  expect(launch.source).toBe('wordset_top_start_queue');
  expect(launch.sessionWordIds).toEqual([1101, 1102, 1103, 2201, 2202, 3301]);
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);
  expect(launch.categoryIds).not.toEqual([11, 22, 33]);
  expect(launch.catNames).toEqual(launch.categoryIds.map((categoryId) => ({
    11: 'Cat A',
    22: 'Cat B',
    33: 'Cat C'
  }[categoryId])));
});

test('gender top launch does not downgrade to practice when queued recommendations target non-gender categories', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 5, 'A'),
    22: buildCategoryWordRows(22, 5, 'B'),
    33: buildCategoryWordRows(33, 5, 'C')
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    selectionLaunchPlan: {
      category_ids: [33],
      word_ids: wordsByCategory[33].map((row) => row.id),
      chunks: [
        {
          category_ids: [33],
          word_ids: wordsByCategory[33].map((row) => row.id),
          details: { gender_level: 1, gender_auto_continue: false }
        }
      ],
      criteria: '',
      mode: 'gender',
      matched_count: wordsByCategory[33].length,
      planned_count: wordsByCategory[33].length,
      chunk_count: 1,
      truncated: false
    },
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 30,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 30,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 33,
          slug: 'cat-c',
          name: 'Cat C',
          translation: 'Cat C',
          count: 30,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: true,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        }
      ],
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'gender', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: ''
      },
      gender: {
        enabled: true,
        options: ['masculine', 'feminine'],
        min_count: 2
      },
      nextActivity: {
        mode: 'practice',
        category_ids: [11, 22],
        session_word_ids: [1101, 1102, 1103, 2201, 2202],
        type: 'review_chunk',
        reason_code: 'review_chunk_balanced',
        details: { chunk_size: 5 }
      },
      recommendationQueue: [
        {
          mode: 'practice',
          category_ids: [11, 22],
          session_word_ids: [1101, 1102, 1103, 2201, 2202],
          type: 'review_chunk',
          reason_code: 'review_chunk_balanced',
          queue_id: 'queue-practice-only',
          details: { chunk_size: 5 }
        }
      ]
    }
  });

  const genderButton = page.locator('[data-ll-wordset-start-mode][data-mode="gender"]');
  await expect(genderButton).toBeEnabled();
  await genderButton.click();
  await page.waitForTimeout(300);

  const launchState = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches.slice() : [];
    const alerts = Array.isArray(window.__llAlerts) ? window.__llAlerts.slice() : [];
    return {
      launches,
      alerts
    };
  });

  expect(launchState.launches.every((entry) => String(entry && entry.mode || '') !== 'practice')).toBeTruthy();
  if (launchState.launches.length > 0) {
    const launch = launchState.launches[launchState.launches.length - 1];
    expect(String(launch.mode || '')).toBe('gender');
    expect(Array.isArray(launch.categoryIds) ? launch.categoryIds : []).toContain(33);
  }
});

test('next learning recommendation with five starred words is expanded to a minimum-size compatible session', async ({ page }) => {
  const wordsByCategory = {
    11: [
      { id: 1101, title: 'A1', translation: 'A1', label: 'A1', audio: '', image: '', audio_files: [] },
      { id: 1102, title: 'A2', translation: 'A2', label: 'A2', audio: '', image: '', audio_files: [] },
      { id: 1103, title: 'A3', translation: 'A3', label: 'A3', audio: '', image: '', audio_files: [] },
      { id: 1104, title: 'A4', translation: 'A4', label: 'A4', audio: '', image: '', audio_files: [] },
      { id: 1105, title: 'A5', translation: 'A5', label: 'A5', audio: '', image: '', audio_files: [] }
    ],
    22: [
      { id: 2201, title: 'B1', translation: 'B1', label: 'B1', audio: '', image: '', audio_files: [] },
      { id: 2202, title: 'B2', translation: 'B2', label: 'B2', audio: '', image: '', audio_files: [] },
      { id: 2203, title: 'B3', translation: 'B3', label: 'B3', audio: '', image: '', audio_files: [] },
      { id: 2204, title: 'B4', translation: 'B4', label: 'B4', audio: '', image: '', audio_files: [] },
      { id: 2205, title: 'B5', translation: 'B5', label: 'B5', audio: '', image: '', audio_files: [] }
    ],
    33: [
      { id: 3301, title: 'C1', translation: 'C1', label: 'C1', audio: '', image: '', audio_files: [] },
      { id: 3302, title: 'C2', translation: 'C2', label: 'C2', audio: '', image: '', audio_files: [] },
      { id: 3303, title: 'C3', translation: 'C3', label: 'C3', audio: '', image: '', audio_files: [] },
      { id: 3304, title: 'C4', translation: 'C4', label: 'C4', audio: '', image: '', audio_files: [] },
      { id: 3305, title: 'C5', translation: 'C5', label: 'C5', audio: '', image: '', audio_files: [] }
    ]
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 30,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 30,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 33,
          slug: 'cat-c',
          name: 'Cat C',
          translation: 'Cat C',
          count: 30,
          url: '#',
          mode: 'text',
          prompt_type: 'audio',
          option_type: 'text_translation',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        }
      ],
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: [1101, 1102, 1103, 2201, 2202],
        star_mode: 'normal',
        fast_transitions: false
      },
      nextActivity: {
        mode: 'learning',
        category_ids: [11, 22, 33],
        session_word_ids: [1101, 1102, 1103, 2201, 2202],
        type: 'review_chunk',
        reason_code: 'review_chunk_balanced',
        details: { chunk_size: 5, priority_focus: 'starred' }
      }
    }
  });

  await page.locator('[data-ll-wordset-next]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const launch = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches : [];
    return launches.length ? launches[launches.length - 1] : null;
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('learning');
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22]);
  expect(launch.sessionWordIds.length).toBeGreaterThanOrEqual(8);
  expect(launch.sessionWordIds.every((id) => (id >= 1101 && id <= 1105) || (id >= 2201 && id <= 2205))).toBeTruthy();

  const categoryDisplayOverride = await page.evaluate(() => {
    const flash = window.llToolsFlashcardsData || {};
    return String(flash.categoryDisplayOverride || flash.category_display_override || '');
  });
  expect(categoryDisplayOverride).toBe('Starred words');
});

test('selection keeps starred-only hidden when fewer than eight starred words are available', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: true,
    configPatch: {
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: [1101, 1102, 1103, 2201, 2202, 2203, 3301],
        star_mode: 'normal',
        fast_transitions: false
      }
    }
  });

  await selectAllCategories(page);

  await expect(page.locator('.ll-wordset-selection-bar__starred-toggle')).toBeHidden();
});

function buildGameLearningFixture() {
  const fixture = buildLastNewWordFixture();
  fixture.configPatch.analytics = {
    scope: { category_ids: [11, 22, 33] },
    words: Object.values(fixture.wordsByCategory).flat()
  };
  fixture.selectionLaunchPlan = {
    ...buildBoundedLearningPlan([{ category_ids: [11], target_word_ids: [1101] }]),
    minimum_words: 1,
    criteria: 'new'
  };
  return fixture;
}

test('game handoff #ll-learn-new starts bounded Learning with only the last new word for a signed-in learner', async ({ page }) => {
  const fixture = buildGameLearningFixture();
  fixture.configPatch.goals.ignored_category_ids = [33];
  fixture.configPatch.hiddenCategoryIds = [33];
  fixture.configPatch.visibleCategoryIds = [11, 22];
  fixture.configPatch.categories[2].hidden = true;
  await mountWordsetPage(page, { ...fixture, gameHash: '#ll-learn-new' });
  await expect(page).toHaveURL('https://wordset.test/wordsets/test-wordset/?source=game');
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llSelectionPlanRequests)).toEqual([
    { categoryIds: [11, 22], criteria: 'new', mode: 'learning' }
  ]);
  expect(await page.evaluate(() => window.__llLaunches[0])).toMatchObject({
    mode: 'learning',
    source: 'wordset_game_learning',
    categoryIds: [11],
    sessionWordIds: [1101],
    targetWordIds: [1101],
    boundedSelectionPlan: true
  });
  expect(await page.evaluate(() => window.__llStudyWrites)).toEqual([]);
  expect(await page.evaluate(() => window.llWordsetPageData.goals.priority_focus)).toBe('studied');
});

test('game handoff #ll-learn-new skips the played category and unsupported lessons for a guest', async ({ page }) => {
  const { categories } = buildPageConfig({ isLoggedIn: false });
  categories[1].learning_supported = false;
  const { wordsByCategory } = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    gameHash: '#ll-learn-new=11',
    isLoggedIn: false,
    configPatch: { categories },
    wordsByCategory
  });
  await expect(page).toHaveURL('https://wordset.test/wordsets/test-wordset/?source=game');
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llSelectionPlanRequests)).toEqual([]);
  // Both initial category discovery and flashcard hydration stay in the chosen lesson.
  expect(await page.evaluate(() => [...new Set(window.__llPublicCategoryRequests.categories)])).toEqual(['Cat C']);
  const launch = await page.evaluate(() => window.__llLaunches[0]);
  expect(launch).toMatchObject({ mode: 'learning', categoryIds: [33], catNames: ['Cat C'] });
  expect(launch.sessionWordIds.slice().sort()).toEqual(wordsByCategory[33].map(row => row.id));
  expect(await page.evaluate(() => window.__llStudyWrites)).toEqual([]);
});

test('game handoff #ll-learn-new waits for the guest quiz template printed after the page script', async ({ page }) => {
  const { wordsByCategory } = buildBoundedChunkFixture();
  await mountWordsetPage(page, { gameHash: '#ll-learn-new=11', lateQuizAssets: true, wordsByCategory });
  await expect(page).toHaveURL('https://wordset.test/wordsets/test-wordset/?source=game');
  await expect.poll(() => page.evaluate(() => window.__llAlerts.length || window.__llLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llAlerts)).toEqual([]);
  expect(await page.evaluate(() => window.__llLaunches)).toMatchObject([{ mode: 'learning', categoryIds: [22] }]);
  await expect(page.locator('template[data-ll-quiz-assets]')).toHaveCount(0);
});

test('game handoff event keeps the current study selection and filter and ignores a different wordset', async ({ page }) => {
  await mountWordsetPage(page, buildGameLearningFixture());
  const selected = page.locator('[data-ll-wordset-select][value="11"]');
  const priority = page.locator('[data-ll-wordset-selection-priority-only]');
  await selected.check();
  await priority.check();
  const learn = (wordsetId) => page.evaluate((id) => {
    window.dispatchEvent(new CustomEvent('lltools:game-learn', {
      detail: { wordsetId: id, categoryIds: [11] }
    }));
  }, wordsetId);
  await learn(88);
  expect(await page.evaluate(() => window.__llSelectionPlanRequests)).toEqual([]);
  await learn(77);
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llSelectionPlanRequests)).toEqual([
    { categoryIds: [11, 22, 33], criteria: 'new', mode: 'learning' }
  ]);
  expect(await page.evaluate(() => window.__llLaunches[0].targetWordIds)).toEqual([1101]);
  await expect(selected).toBeChecked();
  await expect(page.locator('[data-ll-wordset-select]:checked')).toHaveCount(1);
  await expect(priority).toBeChecked();
  await expect(page.locator('[data-ll-wordset-selection-new-only]')).not.toBeChecked();
  expect(await page.evaluate(() => window.__llStudyWrites)).toEqual([]);
});

test('new words only uses lesson metrics when the home page omits individual word rows', async ({ page }) => {
  const fixture = buildLastNewWordFixture();
  fixture.configPatch.analytics = { scope: { category_ids: [11, 22, 33] }, words_omitted: true };
  fixture.configPatch.categories.forEach(cat => { cat.new_words = cat.id === 11 ? 1 : 0; });
  fixture.configPatch.goals.priority_focus = 'starred';
  await mountWordsetPage(page, fixture);
  const newOnly = page.locator('[data-ll-wordset-selection-new-only]');
  await page.locator('[data-ll-wordset-select][value="22"]').check();
  await expect(newOnly).toBeHidden();
  await page.locator('[data-ll-wordset-select][value="11"]').check();
  await newOnly.check();
  await expect(page.locator('[data-ll-wordset-selection-text]')).toHaveText(/^1\b/);
  await newOnly.uncheck();
  await expect(page.locator('[data-ll-wordset-selection-text]')).toHaveText('20 words');
});

test('new words only appears for one new word and resets when its lesson is removed', async ({ page }) => {
  const fixture = buildLastNewWordFixture();
  fixture.configPatch.analytics = {
    scope: { category_ids: [11, 22, 33] },
    words: Object.values(fixture.wordsByCategory).flat()
  };
  await mountWordsetPage(page, fixture);

  const newOnly = page.locator('[data-ll-wordset-selection-new-only]');
  const count = page.locator('[data-ll-wordset-selection-text]');
  const first = page.locator('[data-ll-wordset-select][value="11"]');
  await page.locator('[data-ll-wordset-select][value="22"]').check();
  await expect(newOnly).toBeHidden();
  await first.check();
  await newOnly.check();
  await expect(count).toHaveText(/^1\b/);
  await first.uncheck();
  await expect(newOnly).toBeHidden();
  await expect(newOnly).not.toBeChecked();
  await expect(count).toHaveText('10 words');
});

test('new words only replaces other filters and launches just the new words across selected lessons', async ({ page }) => {
  const { wordsByCategory, configPatch } = buildLastNewWordFixture();
  const newWords = [...wordsByCategory[11].slice(0, 4), ...wordsByCategory[22].slice(0, 4)];
  newWords.forEach((row) => { row.status = 'new'; });
  configPatch.summaryCounts = { studied: 22, new: 8, starred: 10, hard: 5 };
  await mountWordsetPage(page, { isLoggedIn: true, wordsByCategory, configPatch });
  await selectAllCategories(page);

  const newOnly = page.getByRole('checkbox', { name: 'New words only' });
  const count = page.locator('[data-ll-wordset-selection-text]');
  for (const filter of ['priority', 'starred', 'hard']) {
    const other = page.locator(`[data-ll-wordset-selection-${filter}-only]`);
    await other.check();
    await expect(newOnly).not.toBeChecked();
    await newOnly.check();
    await expect(other).not.toBeChecked();
    await expect(count).toHaveText('8 words');
  }
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  expect(await page.evaluate(() => window.__llSelectionPlanRequests)).toEqual([
    { categoryIds: [11, 22, 33], criteria: 'new', mode: 'practice' }
  ]);
  expect(await page.evaluate(() => window.__llLaunches[0].sessionWordIds)).toEqual(newWords.map((row) => row.id));
});

test('new words only appears once when new words are already the study focus', async ({ page }) => {
  const fixture = buildLastNewWordFixture();
  fixture.configPatch.goals.priority_focus = 'new';
  await mountWordsetPage(page, fixture);
  await selectAllCategories(page);
  const newOnly = page.getByRole('checkbox', { name: 'New words only' });
  await expect(newOnly).toHaveCount(1);
  await newOnly.check();
  await expect(page.locator('[data-ll-wordset-selection-text]')).toHaveText(/^1\b/);
});

for (const mode of ['learning', 'practice', 'listening', 'gender', 'self-check']) {
  test(`new words only launches a single remaining word in ${mode}`, async ({ page }) => {
    const fixture = buildLastNewWordFixture();
    if (mode === 'learning') {
      fixture.recommendationDelayMs = 1;
      fixture.selectionLaunchPlan = {
        ...buildBoundedLearningPlan([{ category_ids: [11], target_word_ids: [1101] }]),
        minimum_words: 1,
        criteria: 'new'
      };
    }
    await mountWordsetPage(page, fixture);
    await selectAllCategories(page);
    await page.getByRole('checkbox', { name: 'New words only' }).check();
    const launchButton = page.locator(`[data-ll-wordset-selection-mode][data-mode="${mode}"]`);
    await expect(launchButton).toBeEnabled();
    await launchButton.click();
    await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
    expect(await page.evaluate(() => window.__llSelectionPlanRequests)).toEqual([
      { categoryIds: [11, 22, 33], criteria: 'new', mode }
    ]);
    expect(await page.evaluate(() => window.__llLaunches[0])).toMatchObject({
      mode,
      sessionWordIds: [1101],
      ...(mode === 'learning' ? { targetWordIds: [1101] } : {})
    });
    if (mode === 'learning') {
      await page.evaluate(() => {
        window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'learning' }]);
      });
      await page.locator('#ll-study-results-same-chunk').click();
      await expect.poll(() => page.evaluate(() => window.__llLaunches[1]?.sessionWordIds)).toEqual([1101]);
    }
  });
}

test('new words only rejects a Learn plan padded with familiar words', async ({ page }) => {
  const fixture = buildLastNewWordFixture();
  fixture.selectionLaunchPlan = {
    ...buildBoundedLearningPlan([{ category_ids: [11], target_word_ids: [1101], word_ids: [1101, 1102] }]),
    minimum_words: 1,
    criteria: 'new'
  };
  await mountWordsetPage(page, fixture);
  await selectAllCategories(page);
  await page.getByRole('checkbox', { name: 'New words only' }).check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="learning"]').click();
  await expect.poll(() => page.evaluate(() => window.__llAlerts)).toEqual(['Something went wrong. Please try again.']);
  expect(await page.evaluate(() => window.__llPublicCategoryRequests.requests)).toEqual([]);
  expect(await page.evaluate(() => window.__llLaunches)).toEqual([]);
});

test('priority-only practice selection filters to the current study focus', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 8, 'A').map((row, index) => Object.assign({}, row, {
      category_id: 11,
      category_ids: [11],
      status: index < 5 ? 'studied' : 'new',
      difficulty_score: index < 5 ? 2 : 0
    })),
    22: buildCategoryWordRows(22, 8, 'B').map((row, index) => Object.assign({}, row, {
      category_id: 22,
      category_ids: [22],
      status: index < 4 ? 'studied' : 'new',
      difficulty_score: index < 4 ? 1 : 0
    })),
    33: buildCategoryWordRows(33, 8, 'C').map((row) => Object.assign({}, row, {
      category_id: 33,
      category_ids: [33],
      status: 'new',
      difficulty_score: 0
    }))
  };
  const expectedStudiedWordIds = Object.values(wordsByCategory)
    .flat()
    .filter((row) => row.status === 'studied')
    .map((row) => Number(row && row.id) || 0)
    .filter(Boolean)
    .sort((a, b) => a - b);

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 8,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 8,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 33,
          slug: 'cat-c',
          name: 'Cat C',
          translation: 'Cat C',
          count: 8,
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
      visibleCategoryIds: [11, 22, 33],
      hiddenCategoryIds: [],
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: expectedStudiedWordIds.length,
        new: 24 - expectedStudiedWordIds.length,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  const selectionPracticeButton = page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]');
  await selectAllCategories(page);
  await expect(page.locator('[data-ll-wordset-selection-priority-only]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-selection-priority-label]')).toHaveText('In progress only');
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await expect(selectionPracticeButton).toBeEnabled();
  await selectionPracticeButton.click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const launch = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches : [];
    return launches.length ? launches[launches.length - 1] : null;
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('practice');
  expect(launch.source).toBe('wordset_selection_bounded_start');
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22]);
  expect(launch.sessionWordIds.slice().sort((a, b) => a - b)).toEqual(expectedStudiedWordIds);
  const requestStats = await page.evaluate(() => ({
    plans: Array.isArray(window.__llSelectionPlanRequests) ? window.__llSelectionPlanRequests.slice() : [],
    publicRequests: window.__llPublicCategoryRequests
  }));
  expect(requestStats.plans).toEqual([{
    categoryIds: [11, 22, 33],
    criteria: 'studied',
    mode: 'practice'
  }]);
  expect(requestStats.publicRequests.categories).toEqual(['Cat A', 'Cat B']);
  expect(requestStats.publicRequests.actions).toEqual([
    'll_get_words_by_category',
    'll_get_words_by_category'
  ]);
  expect(requestStats.publicRequests.maxActive).toBe(1);
});

test('bounded selection continuation coalesces one serial next-batch request', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await startInProgressPracticeSelection(page);

  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const initialLaunch = await page.evaluate(() => window.__llLaunches[0]);
  expect(initialLaunch.source).toBe('wordset_selection_bounded_start');
  expect(initialLaunch.categoryDisplayOverride).toBe('In progress words');
  expect(initialLaunch.categoryIds).toEqual([11, 22, 33]);
  expect(initialLaunch.sessionWordIds).toEqual(fixture.firstChunkWordIds);
  expect(initialLaunch.logicalSessionWordIds).toEqual(fixture.allPlannedWordIds);
  expect(initialLaunch.boundedCandidateCategoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22]);

  const continuation = await invokeBoundedSessionContinuation(page, 2);
  expect(continuation.callable).toBeTruthy();
  expect(continuation.samePromise).toBeTruthy();
  expect(continuation.outcomes).toEqual([
    { status: 'fulfilled', value: { success: true, index: 1, chunk_count: 2 } },
    { status: 'fulfilled', value: { success: true, index: 1, chunk_count: 2 } }
  ]);

  const result = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    planRequests: window.__llSelectionPlanRequests.slice(),
    publicRequests: {
      maxActive: window.__llPublicCategoryRequests.maxActive,
      categories: window.__llPublicCategoryRequests.categories.slice(),
      requests: window.__llPublicCategoryRequests.requests.map((request) => ({
        categoryName: request.categoryName,
        candidateIds: request.candidateIds.slice(),
        includeOptionPool: request.includeOptionPool,
        optionPoolLimit: request.optionPoolLimit
      }))
    }
  }));
  expect(result.launches).toHaveLength(1);
  expect(result.appends).toHaveLength(1);
  expect(result.appends[0].catNames.slice().sort()).toEqual(['Cat B', 'Cat C']);
  expect(result.appends[0].sessionWordIds).toEqual(fixture.secondChunkWordIds);
  expect(result.appends[0].logicalSessionWordIds).toEqual(fixture.allPlannedWordIds);
  expect(result.appends[0].boundedCandidateCategoryIds.slice().sort((a, b) => a - b)).toEqual([22, 33]);
  expect(result.appends[0].sessionWordIdsByCategoryId['22'])
    .toEqual(fixture.wordsByCategory[22].slice(5).map((row) => row.id));
  expect(result.appends[0].sessionWordIdsByCategoryId['33'])
    .toEqual(fixture.wordsByCategory[33].map((row) => row.id));
  expect(result.planRequests).toHaveLength(1);
  expect(result.publicRequests.maxActive).toBe(1);
  expect(result.publicRequests.categories).toEqual(['Cat A', 'Cat B', 'Cat B', 'Cat C']);
  expect(result.publicRequests.requests).toHaveLength(4);
  result.publicRequests.requests.forEach((request, index) => {
    const expectedChunkIds = index < 2 ? fixture.firstChunkWordIds : fixture.secondChunkWordIds;
    expect(request.candidateIds.slice().sort((a, b) => a - b))
      .toEqual(expectedChunkIds.slice().sort((a, b) => a - b));
    expect(request.candidateIds.length).toBeLessThanOrEqual(15);
    expect(request.includeOptionPool).toBe('1');
    expect(request.optionPoolLimit).toBe('12');
  });
  await expect(page.locator('#quiz-results')).toBeHidden();
  await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();
});

test('bounded selection continuation retries one transient category read without advancing twice', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  await page.evaluate(() => {
    window.__llFailPublicCategoryOnce = 'Cat C';
  });

  const continuation = await invokeBoundedSessionContinuation(page);
  expect(continuation.outcomes).toEqual([{
    status: 'fulfilled',
    value: { success: true, index: 1, chunk_count: 2 }
  }]);

  const result = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    maxActive: window.__llPublicCategoryRequests.maxActive,
    categories: window.__llPublicCategoryRequests.categories.slice(),
    requests: window.__llPublicCategoryRequests.requests.map((request) => ({
      categoryName: request.categoryName,
      candidateIds: request.candidateIds.slice()
    })),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(result.categories).toEqual(['Cat A', 'Cat B', 'Cat B', 'Cat C', 'Cat C']);
  expect(result.maxActive).toBe(1);
  expect(result.launches).toHaveLength(1);
  expect(result.appends).toHaveLength(1);
  expect(result.appends[0].sessionWordIds).toEqual(fixture.secondChunkWordIds);
  expect(result.requests.slice(-2)).toEqual([
    { categoryName: 'Cat C', candidateIds: fixture.secondChunkWordIds },
    { categoryName: 'Cat C', candidateIds: fixture.secondChunkWordIds }
  ]);
  expect(result.continuationType).toBe('undefined');
});

test('bounded selection continuation applies its request deadline and retries one timeout', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: Object.assign({}, fixture.configPatch, {
      selectionLaunchRequestTimeoutMs: 250
    })
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  await page.evaluate(() => {
    window.__llHangPublicCategoryOnce = 'Cat C';
  });

  const continuation = await invokeBoundedSessionContinuation(page);
  expect(continuation.outcomes).toEqual([{
    status: 'fulfilled',
    value: { success: true, index: 1, chunk_count: 2 }
  }]);

  const result = await page.evaluate(() => ({
    launches: window.__llLaunches.length,
    appends: window.__llBoundedSessionAppends.slice(),
    categories: window.__llPublicCategoryRequests.categories.slice(),
    maxActive: window.__llPublicCategoryRequests.maxActive,
    abortedRequests: window.__llAbortedRequests.slice()
  }));
  expect(result.categories).toEqual(['Cat A', 'Cat B', 'Cat B', 'Cat C', 'Cat C']);
  expect(result.maxActive).toBe(1);
  expect(result.abortedRequests).toContainEqual({
    action: 'll_get_words_by_category',
    categoryName: 'Cat C'
  });
  expect(result.launches).toBe(1);
  expect(result.appends).toHaveLength(1);
  expect(result.appends[0].sessionWordIds).toEqual(fixture.secondChunkWordIds);
});

test('bounded candidate hydration keeps retrying while its materialized option pool warms', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch,
    publicCategoryWarmingResponses: 3,
    publicCategoryWarmingReason: 'option_pool_materializing'
  });

  await startInProgressPracticeSelection(page);

  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const requests = await page.evaluate(() => ({
    categories: window.__llPublicCategoryRequests.categories.slice(),
    actions: window.__llPublicCategoryRequests.actions.slice()
  }));
  expect(requests.categories.slice(0, 4)).toEqual(['Cat A', 'Cat A', 'Cat A', 'Cat A']);
  expect(requests.actions.every((action) => action === 'll_get_words_by_category')).toBeTruthy();
});

test('bounded Listen sessions expose serial continuation and append the next chunk', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  fixture.selectionLaunchPlan = Object.assign({}, fixture.selectionLaunchPlan, {
    mode: 'listening'
  });
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]').click();

  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const initial = await page.evaluate(() => ({
    launch: window.__llLaunches[0],
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(initial.launch.mode).toBe('listening');
  expect(initial.launch.source).toBe('wordset_selection_bounded_start');
  expect(initial.launch.sessionWordIds).toEqual(fixture.firstChunkWordIds);
  expect(initial.launch.logicalSessionWordIds).toEqual(fixture.allPlannedWordIds);
  expect(initial.continuationType).toBe('function');

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'listening' }]);
  });
  await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();

  const continuation = await invokeBoundedSessionContinuation(page);
  expect(continuation.callable).toBeTruthy();
  expect(continuation.outcomes).toEqual([{
    status: 'fulfilled',
    value: { success: true, index: 1, chunk_count: 2 }
  }]);

  const appended = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(appended.launches).toHaveLength(1);
  expect(appended.appends).toHaveLength(1);
  expect(appended.appends[0].sessionWordIds).toEqual(fixture.secondChunkWordIds);
  expect(appended.appends[0].logicalSessionWordIds).toEqual(fixture.allPlannedWordIds);
  expect(appended.continuationType).toBe('undefined');
});

test('starred Self Check relaunch supplies completed words while the progress request is still in flight', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: { ...fixture.selectionLaunchPlan, mode: 'self-check', criteria: 'starred' },
    configPatch: {
      ...fixture.configPatch,
      state: { wordset_id: 77, category_ids: [], starred_word_ids: fixture.allPlannedWordIds, star_mode: 'normal' },
      summaryCounts: { ...fixture.configPatch.summaryCounts, starred: fixture.allPlannedWordIds.length }
    }
  });
  await page.evaluate(() => {
    const post = window.jQuery.post;
    window.jQuery.post = function (url, data) {
      if (data.action === 'll_user_study_progress_batch') {
        window.__llHeldProgressBatch = window.jQuery.Deferred();
        return window.__llHeldProgressBatch.promise();
      }
      return post.apply(this, arguments);
    };
  });
  await page.addScriptTag({ content: progressTrackerSource });

  const launchStarredSelfCheck = async () => {
    await selectAllCategories(page);
    await page.locator('[data-ll-wordset-selection-starred-only]').check();
    await page.locator('[data-ll-wordset-selection-mode][data-mode="self-check"]').click();
  };
  await launchStarredSelfCheck();
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  const [checked, practiced, anotherWordset] = fixture.firstChunkWordIds;
  await page.evaluate(({ checked, practiced, anotherWordset }) => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setAuthContext({ isUserLoggedIn: true, ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'test-nonce' });
    tracker.setContext({ mode: 'self-check', wordsetId: 77, categoryIds: [11] });
    tracker.trackWordOutcome({ wordId: checked, isCorrect: true });
    tracker.trackWordOutcome({ wordId: practiced, mode: 'practice', isCorrect: true });
    tracker.trackWordOutcome({ wordId: anotherWordset, wordsetId: 55, isCorrect: true });
    tracker.flush();
    window.jQuery(document).trigger('lltools:flashcard-closed');
  }, { checked, practiced, anotherWordset });

  await launchStarredSelfCheck();
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(2);
  const requests = await page.evaluate(() => window.__llSelectionPlanRequests);
  expect(requests[0]).toMatchObject({ criteria: 'starred', mode: 'self-check' });
  expect(requests[0]).not.toHaveProperty('pendingOutcomeWordIds');
  expect(requests[1]).toMatchObject({ criteria: 'starred', mode: 'self-check', pendingOutcomeWordIds: [checked] });
  expect(await page.evaluate(() => window.__llHeldProgressBatch.state())).toBe('pending');
});

test('bounded Self Check sessions append continuously and show results only after the logical scope is exhausted', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  fixture.selectionLaunchPlan = Object.assign({}, fixture.selectionLaunchPlan, {
    mode: 'self-check'
  });
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="self-check"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const initial = await page.evaluate(() => ({
    launch: window.__llLaunches[0],
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(initial.launch.mode).toBe('self-check');
  expect(initial.launch.source).toBe('wordset_selection_bounded_start');
  expect(initial.launch.sessionWordIds).toEqual(fixture.firstChunkWordIds);
  expect(initial.launch.logicalSessionWordIds).toEqual(fixture.allPlannedWordIds);
  expect(initial.continuationType).toBe('function');

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'self-check' }]);
  });
  await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();

  const continuation = await invokeBoundedSessionContinuation(page);
  expect(continuation.callable).toBeTruthy();
  expect(continuation.outcomes).toEqual([{
    status: 'fulfilled',
    value: { success: true, index: 1, chunk_count: 2 }
  }]);

  const appended = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation,
    alerts: window.__llAlerts.slice()
  }));
  expect(appended.launches).toHaveLength(1);
  expect(appended.appends).toHaveLength(1);
  expect(appended.appends[0].sessionWordIds).toEqual(fixture.secondChunkWordIds);
  expect(appended.appends[0].logicalSessionWordIds).toEqual(fixture.allPlannedWordIds);
  expect(appended.continuationType).toBe('undefined');
  expect(appended.alerts).toEqual([]);
});

test('bounded Gender accepts a one-word homogeneous tail after a launchable logical selection', async ({ page }) => {
  const words = buildCategoryWordRows(11, 6, 'G').map((row) => Object.assign({}, row, {
    category_id: 11,
    category_ids: [11],
    status: 'studied'
  }));
  const firstChunkWordIds = words.slice(0, 5).map((row) => row.id);
  const tailWordIds = words.slice(5).map((row) => row.id);
  const allWordIds = firstChunkWordIds.concat(tailWordIds);
  const selectionLaunchPlan = {
    category_ids: [11],
    word_ids: firstChunkWordIds,
    chunks: [
      {
        category_ids: [11],
        word_ids: firstChunkWordIds,
        details: { gender_level: 2, gender_auto_continue: true }
      },
      {
        category_ids: [11],
        word_ids: tailWordIds,
        details: { gender_level: 3, gender_auto_continue: true }
      }
    ],
    criteria: '',
    mode: 'gender',
    matched_count: allWordIds.length,
    planned_count: allWordIds.length,
    chunk_count: 2,
    truncated: false
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: { 11: words },
    selectionLaunchPlan,
    configPatch: {
      categories: [{
        id: 11,
        slug: 'cat-a',
        name: 'Cat A',
        translation: 'Cat A',
        count: words.length,
        url: '#',
        mode: 'image',
        prompt_type: 'audio',
        option_type: 'image',
        learning_supported: true,
        gender_supported: true,
        aspect_bucket: 'ratio:1_1',
        hidden: false,
        preview: []
      }],
      visibleCategoryIds: [11],
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'gender', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: ''
      },
      gender: {
        enabled: true,
        options: ['masculine', 'feminine'],
        min_count: 2
      },
      nextActivity: {
        mode: 'gender',
        category_ids: [11],
        session_word_ids: allWordIds,
        type: 'review_chunk',
        reason_code: 'gender_review',
        details: {}
      },
      recommendationQueue: []
    }
  });

  await page.locator('[data-ll-wordset-start-mode][data-mode="gender"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  const initial = await page.evaluate(() => ({
    launch: window.__llLaunches[0],
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(initial.launch.mode).toBe('gender');
  expect(initial.launch.source).toBe('wordset_progress_bounded_start');
  expect(initial.launch.sessionWordIds).toEqual(firstChunkWordIds);
  expect(initial.launch.logicalSessionWordIds).toEqual(allWordIds);
  expect(initial.continuationType).toBe('function');

  const continuation = await invokeBoundedSessionContinuation(page);
  expect(continuation.outcomes).toEqual([{
    status: 'fulfilled',
    value: { success: true, index: 1, chunk_count: 2 }
  }]);

  const appended = await page.evaluate(() => ({
    appends: window.__llBoundedSessionAppends.slice(),
    alerts: window.__llAlerts.slice(),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(appended.appends).toHaveLength(1);
  expect(appended.appends[0].sessionWordIds).toEqual(tailWordIds);
  expect(appended.appends[0].logicalSessionWordIds).toEqual(allWordIds);
  expect(appended.alerts).toEqual([]);
  expect(appended.continuationType).toBe('undefined');
});

test('mode switching aborts an in-flight bounded Self Check continuation', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  fixture.selectionLaunchPlan = Object.assign({}, fixture.selectionLaunchPlan, {
    mode: 'self-check'
  });
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="self-check"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  await page.evaluate(() => {
    const oldContinuation = (window.llToolsFlashcardsData || {}).boundedSessionContinuation;
    window.__llPublicCategoryDelayMs = 500;
    window.__llModeSwitchContinuationOutcome = oldContinuation().then(
      () => ({ status: 'fulfilled', message: '' }),
      (error) => ({
        status: 'rejected',
        message: String((error && error.message) || error || '')
      })
    );
  });
  await expect.poll(async () => page.evaluate(() => window.__llPublicCategoryRequests.active)).toBe(1);

  const switched = await page.evaluate(async () => {
    window.jQuery(document).trigger('lltools:flashcard-mode-switching', [{ mode: 'practice' }]);
    const outcome = await window.__llModeSwitchContinuationOutcome;
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'practice' }]);
    return {
      outcome,
      continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation,
      appends: window.__llBoundedSessionAppends.slice(),
      requestCategories: window.__llPublicCategoryRequests.categories.slice(),
      activeRequests: window.__llPublicCategoryRequests.active,
      abortedRequests: window.__llAbortedRequests.slice()
    };
  });

  expect(switched.outcome).toEqual({
    status: 'rejected',
    message: 'The bounded quiz continuation was canceled.'
  });
  expect(switched.continuationType).toBe('undefined');
  expect(switched.appends).toEqual([]);
  expect(switched.requestCategories.filter((name) => name === 'Cat B')).toHaveLength(2);
  expect(switched.activeRequests).toBe(0);
  expect(switched.abortedRequests).toContainEqual({
    action: 'll_get_words_by_category',
    categoryName: 'Cat B'
  });
  await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();
});

test('deferred-category select all hands one 342-word runtime session to bounded hydration', async ({ page }) => {
  const fixture = buildDeferredCategorySelectionFixture();
  const chunks = fixture.selectionLaunchPlan.chunks;
  const expectedWordIds = Object.values(fixture.wordsByCategory)
    .flatMap((rows) => rows.map((row) => row.id));
  const plannedWordIds = chunks.flatMap((chunk) => chunk.word_ids);
  const plannedCategoryIds = Array.from(new Set(chunks.flatMap((chunk) => chunk.category_ids)));
  const categoryNameById = Object.fromEntries(
    fixture.categories.map((category) => [category.id, category.name])
  );

  expect(plannedWordIds).toHaveLength(342);
  expect(new Set(plannedWordIds).size).toBe(342);
  expect(plannedWordIds.slice().sort((a, b) => a - b))
    .toEqual(expectedWordIds.slice().sort((a, b) => a - b));
  chunks.forEach((chunk) => {
    expect(chunk.word_ids.length).toBeGreaterThanOrEqual(5);
    expect(chunk.word_ids.length).toBeLessThanOrEqual(15);
    expect(chunk.category_ids.length).toBeLessThanOrEqual(8);
    expect(Array.from(new Set(chunk.word_ids.map((wordId) => fixture.ownerByWordId[wordId]))))
      .toEqual(chunk.category_ids);
  });

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: {
      categories: fixture.categories,
      visibleCategoryIds: fixture.categoryIds,
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: 342,
        new: 0,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  const renderedCategoryIds = await page.locator('[data-ll-wordset-select]').evaluateAll((checks) => (
    checks.map((check) => Number(check.value) || 0)
  ));
  expect(renderedCategoryIds).toEqual([11, 22, 33]);
  expect(fixture.categoryIds).toHaveLength(12);
  expect(chunks[0].category_ids).toEqual([11, 44, 77]);
  expect(chunks[0].category_ids.filter((categoryId) => !renderedCategoryIds.includes(categoryId)))
    .toEqual([44, 77]);

  await selectAllCategories(page);
  await expect(page.locator('[data-ll-wordset-selection-text]')).toHaveText('342 words');
  await expect(page.locator('[data-ll-wordset-selection-priority-label]')).toHaveText('In progress only');
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const firstResult = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    planRequests: window.__llSelectionPlanRequests.slice(),
    publicRequests: {
      maxActive: window.__llPublicCategoryRequests.maxActive,
      categories: window.__llPublicCategoryRequests.categories.slice(),
      actions: window.__llPublicCategoryRequests.actions.slice(),
      requests: window.__llPublicCategoryRequests.requests.map((request) => ({
        categoryName: request.categoryName,
        candidateIds: request.candidateIds.slice(),
        includeOptionPool: request.includeOptionPool,
        optionPoolLimit: request.optionPoolLimit
      }))
    }
  }));
  const firstLaunch = firstResult.launches[0];
  const expectedFirstCategoryNames = chunks[0].category_ids.map((categoryId) => categoryNameById[categoryId]);
  expect(firstResult.planRequests).toEqual([{
    categoryIds: fixture.categoryIds,
    criteria: 'studied',
    mode: 'practice'
  }]);
  expect(firstLaunch.source).toBe('wordset_selection_bounded_start');
  expect(firstLaunch.categoryDisplayOverride).toBe('In progress words');
  expect(firstLaunch.categoryIds).toEqual(plannedCategoryIds);
  expect(firstLaunch.boundedCandidateCategoryIds.slice().sort((a, b) => a - b))
    .toEqual(chunks[0].category_ids.slice().sort((a, b) => a - b));
  chunks[0].category_ids.forEach((categoryId) => {
    expect(firstLaunch.sessionWordIdsByCategoryId[String(categoryId)])
      .toEqual(chunks[0].word_ids.filter((wordId) => fixture.ownerByWordId[wordId] === categoryId));
  });
  expect(firstResult.publicRequests.maxActive).toBe(1);
  expect(firstResult.publicRequests.categories.slice().sort())
    .toEqual(expectedFirstCategoryNames.slice().sort());
  expect(new Set(firstResult.publicRequests.categories).size).toBe(firstResult.publicRequests.categories.length);
  expect(firstResult.publicRequests.actions).toEqual(
    Array(chunks[0].category_ids.length).fill('ll_get_words_by_category')
  );
  expect(firstResult.publicRequests.requests).toHaveLength(chunks[0].category_ids.length);
  firstResult.publicRequests.requests.forEach((request) => {
    expect(request.candidateIds).toEqual(chunks[0].word_ids);
    expect(request.candidateIds.length).toBeLessThanOrEqual(15);
    expect(request.includeOptionPool).toBe('1');
    expect(request.optionPoolLimit).toBe('12');
  });

  // The stubbed widget cannot answer through a hydration boundary. Its init
  // snapshot is the runtime handoff: the loader-scoped session stays on the
  // first chunk, while a separate logical session and continuation hook keep
  // planner boundaries inside one uninterrupted quiz.
  expect(firstLaunch.sessionWordIds).toEqual(chunks[0].word_ids);
  expect.soft({
    count: firstLaunch.logicalSessionWordIds.length,
    uniqueCount: new Set(firstLaunch.logicalSessionWordIds).size,
    matchesPlan: JSON.stringify(firstLaunch.logicalSessionWordIds) === JSON.stringify(plannedWordIds)
  }).toEqual({
    count: 342,
    uniqueCount: 342,
    matchesPlan: true
  });
  expect.soft(firstLaunch.boundedSessionContinuationType).toBe('function');
  expect(firstResult.launches).toHaveLength(1);
  expect(firstResult.planRequests).toHaveLength(1);

  const continueButton = page.locator('#ll-study-results-next-chunk');
  await expect(page.locator('#quiz-results')).toBeHidden();
  await expect(continueButton).toBeHidden();
});

test('bounded continuation advances only after append acceptance and keeps a failed batch retryable', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  await page.evaluate(() => {
    window.__llBoundedSessionAppendFailureOnce = 'throw';
  });
  const failedContinuation = await invokeBoundedSessionContinuation(page);
  expect(failedContinuation).toEqual({
    callable: true,
    samePromise: true,
    outcomes: [{
      status: 'rejected',
      message: 'The bounded quiz continuation failed to load.'
    }]
  });

  const failedState = await page.evaluate(() => ({
    appends: window.__llBoundedSessionAppends.slice(),
    launches: window.__llLaunches.slice(),
    initAttempts: window.__llInitAttempts.slice(),
    publicCategories: window.__llPublicCategoryRequests.categories.slice(),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation,
    flashSessionWordIds: Array.isArray((window.llToolsFlashcardsData || {}).sessionWordIds)
      ? window.llToolsFlashcardsData.sessionWordIds.slice()
      : [],
    flashBoundedCandidateCategoryIds: Object.keys(
      (window.llToolsFlashcardsData || {}).boundedCandidateRowsByCategoryId || {}
    ).map((value) => Number(value) || 0).sort((a, b) => a - b),
    flashSessionWordIdsByCategoryId: Object.assign(
      {},
      (window.llToolsFlashcardsData || {}).sessionWordIdsByCategoryId || {}
    )
  }));
  expect(failedState.appends).toHaveLength(1);
  expect(failedState.appends[0].catNames.slice().sort()).toEqual(['Cat B', 'Cat C']);
  expect(failedState.appends[0].sessionWordIds).toEqual(fixture.secondChunkWordIds);
  expect(failedState.launches).toHaveLength(1);
  expect(failedState.initAttempts).toHaveLength(1);
  expect(failedState.publicCategories).toEqual(['Cat A', 'Cat B', 'Cat B', 'Cat C']);
  expect(failedState.continuationType).toBe('function');
  expect(failedState.flashSessionWordIds).toEqual(failedState.launches[0].sessionWordIds);
  expect(failedState.flashBoundedCandidateCategoryIds)
    .toEqual(failedState.launches[0].boundedCandidateCategoryIds.slice().sort((a, b) => a - b));
  expect(failedState.flashSessionWordIdsByCategoryId)
    .toEqual(failedState.launches[0].sessionWordIdsByCategoryId);

  const acceptedContinuation = await invokeBoundedSessionContinuation(page);
  expect(acceptedContinuation).toEqual({
    callable: true,
    samePromise: true,
    outcomes: [{
      status: 'fulfilled',
      value: { success: true, index: 1, chunk_count: 2 }
    }]
  });

  const result = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    initAttempts: window.__llInitAttempts.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    publicCategories: window.__llPublicCategoryRequests.categories.slice(),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(result.launches).toHaveLength(1);
  expect(result.initAttempts).toHaveLength(1);
  expect(result.appends).toHaveLength(2);
  expect(result.appends[1].catNames.slice().sort()).toEqual(result.appends[0].catNames.slice().sort());
  expect(result.appends[1].sessionWordIds).toEqual(result.appends[0].sessionWordIds);
  expect(result.appends[1].logicalSessionWordIds).toEqual(result.appends[0].logicalSessionWordIds);
  expect(result.appends[1].boundedCandidateCategoryIds.slice().sort((a, b) => a - b))
    .toEqual(result.appends[0].boundedCandidateCategoryIds.slice().sort((a, b) => a - b));
  expect(result.appends[1].sessionWordIdsByCategoryId).toEqual(result.appends[0].sessionWordIdsByCategoryId);
  expect(result.publicCategories).toEqual(['Cat A', 'Cat B', 'Cat B', 'Cat C', 'Cat B', 'Cat C']);
  expect(result.continuationType).toBe('undefined');
  await expect(page.locator('#quiz-results')).toBeHidden();
  await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();
});

test('a newer selection cancels a same-turn bounded continuation before network or append work', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  const continuationOutcome = await page.evaluate(async () => {
    const continuation = (window.llToolsFlashcardsData || {}).boundedSessionContinuation;
    const pending = continuation();
    const priorityToggle = window.document.querySelector('[data-ll-wordset-selection-priority-only]');
    priorityToggle.checked = false;
    window.jQuery(priorityToggle).trigger('change');
    window.document.querySelector('[data-ll-wordset-selection-mode][data-mode="listening"]').click();
    return Promise.resolve(pending).then(
      (value) => ({ status: 'fulfilled', value }),
      (error) => ({ status: 'rejected', message: String((error && error.message) || error || '') })
    );
  });
  expect(continuationOutcome).toEqual({
    status: 'rejected',
    message: 'The bounded quiz continuation was canceled.'
  });
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(2);

  const state = await page.evaluate(() => ({
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source
    })),
    appends: window.__llBoundedSessionAppends.slice(),
    publicCategories: window.__llPublicCategoryRequests.categories.slice(),
    abortedRequests: window.__llAbortedRequests.slice(),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(state.launches).toEqual([
    { mode: 'practice', source: 'wordset_selection_bounded_start' },
    { mode: 'listening', source: 'wordset_selection_start' }
  ]);
  expect(state.appends).toEqual([]);
  expect(state.publicCategories).toEqual(['Cat A', 'Cat B']);
  expect(state.abortedRequests).toEqual([]);
  expect(state.continuationType).toBe('undefined');
});

test('an old bounded continuation invoked after a newer selection cannot replace that launch', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  const oldContinuationOutcome = await page.evaluate(async () => {
    const oldContinuation = (window.llToolsFlashcardsData || {}).boundedSessionContinuation;
    const priorityToggle = window.document.querySelector('[data-ll-wordset-selection-priority-only]');
    priorityToggle.checked = false;
    window.jQuery(priorityToggle).trigger('change');
    window.document.querySelector('[data-ll-wordset-selection-mode][data-mode="listening"]').click();
    return Promise.resolve(oldContinuation()).then(
      (value) => ({ status: 'fulfilled', value }),
      (error) => ({ status: 'rejected', message: String((error && error.message) || error || '') })
    );
  });
  expect(oldContinuationOutcome).toEqual({
    status: 'rejected',
    message: 'The bounded quiz session is no longer active.'
  });
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(2);

  const state = await page.evaluate(() => ({
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source
    })),
    appends: window.__llBoundedSessionAppends.slice(),
    publicCategories: window.__llPublicCategoryRequests.categories.slice(),
    abortedRequests: window.__llAbortedRequests.slice(),
    finalPlan: Object.assign({}, (window.llToolsFlashcardsData || {}).lastLaunchPlan || {})
  }));
  expect(state.launches).toEqual([
    { mode: 'practice', source: 'wordset_selection_bounded_start' },
    { mode: 'listening', source: 'wordset_selection_start' }
  ]);
  expect(state.appends).toEqual([]);
  expect(state.publicCategories).toEqual(['Cat A', 'Cat B']);
  expect(state.abortedRequests).toEqual([]);
  expect(state.finalPlan.mode).toBe('listening');
  expect(state.finalPlan.source).toBe('wordset_selection_start');
});

test('closing a logical session rejects a queued bounded append before hydration', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch,
    publicCategoryDelayMs: 25
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  const closedOutcome = await page.evaluate(async () => {
    const continuation = (window.llToolsFlashcardsData || {}).boundedSessionContinuation;
    const pending = continuation();
    window.jQuery(document).trigger('lltools:flashcard-closed');
    return Promise.resolve(pending).then(
      (value) => ({ status: 'fulfilled', value }),
      (error) => ({ status: 'rejected', message: String((error && error.message) || error || '') })
    );
  });
  expect(closedOutcome).toEqual({
    status: 'rejected',
    message: 'The bounded quiz continuation was canceled.'
  });

  const result = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation,
    publicCategories: window.__llPublicCategoryRequests.categories.slice()
  }));
  expect(result.launches).toHaveLength(1);
  expect(result.appends).toHaveLength(0);
  expect(result.continuationType).toBe('undefined');
  // Closing synchronously must prevent the queued continuation from starting network work.
  expect(result.publicCategories).toEqual(['Cat A', 'Cat B']);
});

test('a stale initial hydration cannot clear the replacement logical session', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch,
    publicCategoryDelayMs: 40
  });

  await startInProgressPracticeSelection(page);
  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-closed');
  });
  await startInProgressPracticeSelection(page);

  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const result = await page.evaluate(() => ({
    launch: window.__llLaunches[0],
    appends: window.__llBoundedSessionAppends.slice(),
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation,
    planRequests: window.__llSelectionPlanRequests.slice()
  }));
  expect(result.launch.source).toBe('wordset_selection_bounded_start');
  expect(result.launch.sessionWordIds).toEqual(fixture.firstChunkWordIds);
  expect(result.appends).toHaveLength(0);
  expect(result.continuationType).toBe('function');
  expect(result.planRequests).toHaveLength(2);
});

test('final repeat restarts the first bounded batch with the full logical scope', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const continuation = await invokeBoundedSessionContinuation(page);
  expect(continuation.outcomes).toEqual([{
    status: 'fulfilled',
    value: { success: true, index: 1, chunk_count: 2 }
  }]);
  await expect(page.locator('#quiz-results')).toBeHidden();
  await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'practice' }]);
    const repeatButton = window.document.querySelector('#ll-study-results-same-chunk');
    if (repeatButton) {
      repeatButton.click();
    }
  });
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(2);
  const result = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    planRequests: window.__llSelectionPlanRequests.slice()
  }));
  const repeatedLaunch = result.launches[1];
  expect(repeatedLaunch.source).toBe('wordset_logical_session_repeat');
  expect(repeatedLaunch.categoryIds).toEqual([11, 22, 33]);
  expect(repeatedLaunch.sessionWordIds).toEqual(fixture.firstChunkWordIds);
  expect(repeatedLaunch.logicalSessionWordIds).toEqual(fixture.allPlannedWordIds);
  expect(repeatedLaunch.boundedCandidateCategoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22]);
  expect(repeatedLaunch.boundedSessionContinuationType).toBe('function');
  expect(result.appends).toHaveLength(1);
  expect(result.planRequests).toHaveLength(1);
  await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();
});

test('partial bounded hydration refetches the exact continuation batch automatically', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });
  await startInProgressPracticeSelection(page);
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  await page.evaluate((omitId) => {
    window.__llPartialPublicCategory = { categoryName: 'Cat C', omitId, remaining: 1 };
  }, fixture.wordsByCategory[33][0].id);

  const continuation = await invokeBoundedSessionContinuation(page);
  expect(continuation.samePromise).toBe(true);
  expect(continuation.outcomes).toEqual([{
    status: 'fulfilled',
    value: { success: true, index: 1, chunk_count: 2 }
  }]);
  const state = await page.evaluate(() => ({
    appends: window.__llBoundedSessionAppends.map((append) => append.sessionWordIds),
    requests: window.__llPublicCategoryRequests.requests.slice(2)
  }));
  expect(state.appends).toEqual([fixture.secondChunkWordIds]);
  expect(state.requests.map((request) => request.categoryName)).toEqual(['Cat B', 'Cat C', 'Cat B', 'Cat C']);
  for (const request of state.requests) {
    expect(request.candidateIds).toEqual(fixture.secondChunkWordIds);
  }
});

test('persistently partial bounded hydration fails closed and preserves the same batch for manual retry', async ({ page }) => {
  const fixture = buildBoundedChunkFixture();
  const omittedWordId = fixture.wordsByCategory[33][0].id;
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: fixture.wordsByCategory,
    selectionLaunchPlan: fixture.selectionLaunchPlan,
    configPatch: fixture.configPatch
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  await page.evaluate(({ omitId }) => {
    window.__llPartialPublicCategory = {
      categoryName: 'Cat C',
      omitId,
      remaining: 2
    };
  }, { omitId: omittedWordId });
  const failedContinuation = await invokeBoundedSessionContinuation(page);
  expect(failedContinuation).toEqual({
    callable: true,
    samePromise: true,
    outcomes: [{
      status: 'rejected',
      message: 'The bounded quiz continuation failed to load.'
    }]
  });

  const failedState = await page.evaluate(() => ({
    alerts: window.__llAlerts.slice(),
    launches: window.__llLaunches.slice(),
    initAttempts: window.__llInitAttempts.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    categories: window.__llPublicCategoryRequests.categories.slice(),
    requests: window.__llPublicCategoryRequests.requests.map((request) => ({
      categoryName: request.categoryName,
      candidateIds: request.candidateIds.slice()
    })),
    maxActive: window.__llPublicCategoryRequests.maxActive,
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(failedState.alerts).toEqual([]);
  expect(failedState.launches).toHaveLength(1);
  expect(failedState.initAttempts).toHaveLength(1);
  expect(failedState.appends).toHaveLength(0);
  expect(failedState.categories).toEqual(['Cat A', 'Cat B', 'Cat B', 'Cat C', 'Cat B', 'Cat C']);
  expect(failedState.requests.slice(2).every((request) => (
    JSON.stringify(request.candidateIds) === JSON.stringify(fixture.secondChunkWordIds)
  ))).toBeTruthy();
  expect(failedState.maxActive).toBe(1);
  expect(failedState.continuationType).toBe('function');

  const acceptedContinuation = await invokeBoundedSessionContinuation(page);
  expect(acceptedContinuation.outcomes).toEqual([{
    status: 'fulfilled',
    value: { success: true, index: 1, chunk_count: 2 }
  }]);
  const result = await page.evaluate(() => ({
    launches: window.__llLaunches.slice(),
    appends: window.__llBoundedSessionAppends.slice(),
    categories: window.__llPublicCategoryRequests.categories.slice(),
    requests: window.__llPublicCategoryRequests.requests.map((request) => ({
      categoryName: request.categoryName,
      candidateIds: request.candidateIds.slice()
    })),
    maxActive: window.__llPublicCategoryRequests.maxActive,
    continuationType: typeof (window.llToolsFlashcardsData || {}).boundedSessionContinuation
  }));
  expect(result.launches).toHaveLength(1);
  expect(result.appends).toHaveLength(1);
  expect(result.appends[0].catNames.slice().sort()).toEqual(['Cat B', 'Cat C']);
  expect(result.appends[0].sessionWordIds).toEqual(fixture.secondChunkWordIds);
  expect(result.categories).toEqual(['Cat A', 'Cat B', 'Cat B', 'Cat C', 'Cat B', 'Cat C', 'Cat B', 'Cat C']);
  expect(result.requests.slice(-2).every((request) => (
    request.candidateIds.length === 15
      && JSON.stringify(request.candidateIds) === JSON.stringify(fixture.secondChunkWordIds)
  ))).toBeTruthy();
  expect(result.maxActive).toBe(1);
  expect(result.continuationType).toBe('undefined');
  await expect(page.locator('#quiz-results')).toBeHidden();
  await expect(page.locator('#ll-study-results-next-chunk')).toBeHidden();
});

test('bounded hydration rejects a declared category that owns no planned word', async ({ page }) => {
  const plannedRows = buildCategoryWordRows(11, 8, 'A').map((row) => Object.assign({}, row, {
    category_id: 11,
    category_ids: [11],
    status: 'studied'
  }));
  const plannedWordIds = plannedRows.map((row) => row.id);
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: {
      11: plannedRows,
      22: [],
      33: []
    },
    selectionLaunchPlan: {
      category_ids: [11, 22],
      word_ids: plannedWordIds,
      chunks: [{ category_ids: [11, 22], word_ids: plannedWordIds }],
      criteria: 'studied',
      mode: 'practice',
      matched_count: plannedWordIds.length,
      planned_count: plannedWordIds.length,
      chunk_count: 1,
      truncated: false
    },
    configPatch: {
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: plannedWordIds.length,
        new: 0,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llAlerts.length)).toBe(1);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(0);
  const result = await page.evaluate(() => ({
    alerts: window.__llAlerts.slice(),
    categories: window.__llPublicCategoryRequests.categories.slice()
  }));
  expect(result.alerts).toEqual(['Something went wrong. Please try again.']);
  expect(result.categories).toEqual(['Cat A', 'Cat B']);
});

test('bounded hydration recognizes prompt-card answer and progress word identities', async ({ page }) => {
  const plannedAnswerWordIds = [1101, 1102, 1103, 1104, 1105, 1106, 1107, 1108];
  const promptCardRows = plannedAnswerWordIds.map((answerWordId, index) => ({
    id: 9101 + index,
    answer_word_id: answerWordId,
    progress_word_id: answerWordId,
    is_prompt_card: true,
    title: `Prompt ${index + 1}`,
    translation: `Answer ${index + 1}`,
    label: `Answer ${index + 1}`,
    audio: '',
    image: '',
    audio_files: [],
    status: 'studied'
  }));
  const selectionLaunchPlan = {
    category_ids: [11],
    word_ids: plannedAnswerWordIds,
    chunks: [{ category_ids: [11], word_ids: plannedAnswerWordIds }],
    criteria: 'studied',
    mode: 'practice',
    matched_count: plannedAnswerWordIds.length,
    planned_count: plannedAnswerWordIds.length,
    chunk_count: 1,
    truncated: false
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: {
      11: promptCardRows,
      22: [],
      33: []
    },
    selectionLaunchPlan,
    configPatch: {
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: plannedAnswerWordIds.length,
        new: 0,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await startInProgressPracticeSelection(page);
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  const result = await page.evaluate(() => ({
    alerts: window.__llAlerts.slice(),
    launches: window.__llLaunches.slice(),
    publicCategories: window.__llPublicCategoryRequests.categories.slice(),
    firstCategoryData: Array.isArray(window.llToolsFlashcardsData.firstCategoryData)
      ? window.llToolsFlashcardsData.firstCategoryData.map((row) => ({
          id: Number(row && row.id) || 0,
          answerWordId: Number(row && row.answer_word_id) || 0,
          progressWordId: Number(row && row.progress_word_id) || 0
        }))
      : []
  }));

  expect(result.alerts).toEqual([]);
  expect(result.publicCategories).toEqual(['Cat A']);
  expect(result.launches[0].sessionWordIds).toEqual(plannedAnswerWordIds);
  expect(result.launches[0].boundedSelectionPlan).toBeTruthy();
  expect(result.launches[0].sessionWordIdsByCategoryId['11']).toEqual(plannedAnswerWordIds);
  expect(result.firstCategoryData).toHaveLength(plannedAnswerWordIds.length);
  expect(result.firstCategoryData.every((row) => row.id !== row.answerWordId)).toBeTruthy();
  expect(result.firstCategoryData.map((row) => row.answerWordId).sort((a, b) => a - b))
    .toEqual(plannedAnswerWordIds);
  expect(result.firstCategoryData.map((row) => row.progressWordId).sort((a, b) => a - b))
    .toEqual(plannedAnswerWordIds);
});

test('bounded starred prompt-card launch relies on the exact plan without wrapper-id star filtering', async ({ page }) => {
  const plannedAnswerWordIds = [1101, 1102, 1103, 1104, 1105, 1106, 1107, 1108];
  const promptCardRows = plannedAnswerWordIds.map((answerWordId, index) => ({
    id: 9101 + index,
    answer_word_id: answerWordId,
    progress_word_id: answerWordId,
    is_prompt_card: true,
    title: `Prompt ${index + 1}`,
    translation: `Answer ${index + 1}`,
    label: `Answer ${index + 1}`,
    audio: '',
    image: '',
    audio_files: [],
    status: 'studied'
  }));
  const selectionLaunchPlan = {
    category_ids: [11],
    word_ids: plannedAnswerWordIds,
    chunks: [{ category_ids: [11], word_ids: plannedAnswerWordIds }],
    criteria: 'starred',
    mode: 'practice',
    matched_count: plannedAnswerWordIds.length,
    planned_count: plannedAnswerWordIds.length,
    chunk_count: 1,
    truncated: false
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: {
      11: promptCardRows,
      22: [],
      33: []
    },
    selectionLaunchPlan,
    configPatch: {
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: plannedAnswerWordIds,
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
      summaryCounts: {
        mastered: 0,
        studied: plannedAnswerWordIds.length,
        new: 0,
        starred: plannedAnswerWordIds.length,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-starred-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  const result = await page.evaluate(() => ({
    planRequests: window.__llSelectionPlanRequests.slice(),
    launches: window.__llLaunches.slice(),
    alerts: window.__llAlerts.slice()
  }));
  expect(result.alerts).toEqual([]);
  expect(result.planRequests).toHaveLength(1);
  expect(result.planRequests[0].criteria).toBe('starred');
  expect(result.launches[0].sessionWordIds).toEqual(plannedAnswerWordIds);
  expect(result.launches[0].sessionStarModeOverride).toBe('normal');
  expect(result.launches[0].sessionWordIdsByCategoryId['11']).toEqual(plannedAnswerWordIds);
});

test('bounded selection plans reject malformed metadata aliases categories and hard bounds', async ({ page }) => {
  const baseFixture = buildBoundedChunkFixture();
  const copyPlan = () => JSON.parse(JSON.stringify(baseFixture.selectionLaunchPlan));
  const overBoundWordIds = Array.from({ length: 31 }, (_, index) => 9001 + index);
  const scenarios = [
    {
      name: 'missing chunks contract',
      plan: (() => {
        const plan = copyPlan();
        delete plan.chunks;
        return plan;
      })()
    },
    {
      name: 'planned count mismatch',
      plan: Object.assign(copyPlan(), { planned_count: baseFixture.allPlannedWordIds.length - 1 })
    },
    {
      name: 'chunk count mismatch',
      plan: Object.assign(copyPlan(), { chunk_count: 1 })
    },
    {
      name: 'truncated plan',
      plan: Object.assign(copyPlan(), { truncated: true })
    },
    {
      name: 'plan mode does not match the requested quiz',
      plan: Object.assign(copyPlan(), { mode: 'self-check' })
    },
    {
      name: 'top aliases differ from first chunk',
      plan: Object.assign(copyPlan(), { category_ids: [22, 11] })
    },
    {
      name: 'invalid category is not filtered out',
      plan: (() => {
        const plan = copyPlan();
        plan.chunks[1].category_ids = [22, 33, 999];
        return plan;
      })()
    },
    {
      name: 'word bound exceeded',
      plan: {
        category_ids: [11],
        word_ids: overBoundWordIds,
        chunks: [{ category_ids: [11], word_ids: overBoundWordIds }],
        criteria: 'studied',
        mode: 'practice',
        matched_count: overBoundWordIds.length,
        planned_count: overBoundWordIds.length,
        chunk_count: 1,
        truncated: false
      }
    },
    {
      name: 'category bound exceeded',
      plan: {
        category_ids: [11, 22, 33, 44, 55, 66, 77, 88, 99],
        word_ids: baseFixture.firstChunkWordIds,
        chunks: [{
          category_ids: [11, 22, 33, 44, 55, 66, 77, 88, 99],
          word_ids: baseFixture.firstChunkWordIds
        }],
        criteria: 'studied',
        mode: 'practice',
        matched_count: baseFixture.firstChunkWordIds.length,
        planned_count: baseFixture.firstChunkWordIds.length,
        chunk_count: 1,
        truncated: false
      }
    }
  ];

  for (const scenario of scenarios) {
    await test.step(scenario.name, async () => {
      await mountWordsetPage(page, {
        isLoggedIn: true,
        wordsByCategory: baseFixture.wordsByCategory,
        selectionLaunchPlan: scenario.plan,
        configPatch: baseFixture.configPatch
      });
      await startInProgressPracticeSelection(page);
      await expect.poll(async () => page.evaluate(() => window.__llAlerts.length)).toBe(1);
      const result = await page.evaluate(() => ({
        alerts: window.__llAlerts.slice(),
        launches: window.__llLaunches.slice(),
        publicCategories: window.__llPublicCategoryRequests.categories.slice(),
        initAttempts: window.__llInitAttempts.slice()
      }));
      expect(result.alerts).toEqual(['Something went wrong. Please try again.']);
      expect(result.launches).toEqual([]);
      expect(result.publicCategories).toEqual([]);
      expect(result.initAttempts).toEqual([]);
    });
  }
});

test('empty bounded selection plan keeps the criteria-specific no-matches message', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 8, 'A').map((row) => Object.assign({}, row, { status: 'studied' })),
    22: buildCategoryWordRows(22, 8, 'B').map((row) => Object.assign({}, row, { status: 'studied' })),
    33: buildCategoryWordRows(33, 8, 'C').map((row) => Object.assign({}, row, { status: 'new' }))
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    selectionLaunchPlan: {
      category_ids: [],
      word_ids: [],
      chunks: [],
      criteria: 'studied',
      mode: 'practice',
      matched_count: 0,
      planned_count: 0,
      chunk_count: 0,
      truncated: false
    },
    configPatch: {
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: 16,
        new: 8,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => page.evaluate(() => window.__llAlerts.length)).toBe(1);
  const result = await page.evaluate(() => ({
    alerts: window.__llAlerts.slice(),
    launches: window.__llLaunches.slice(),
    planRequests: window.__llSelectionPlanRequests.slice(),
    publicCategories: window.__llPublicCategoryRequests.categories.slice(),
    popupDisplay: window.getComputedStyle(document.getElementById('ll-tools-flashcard-popup')).display,
    quizBusy: document.getElementById('ll-tools-flashcard-quiz-popup').getAttribute('aria-busy')
  }));

  expect(result.alerts).toEqual(['No in progress words are available for this selection.']);
  expect(result.launches).toEqual([]);
  expect(result.planRequests).toHaveLength(1);
  expect(result.publicCategories).toEqual([]);
  expect(result.popupDisplay).toBe('none');
  expect(result.quizBusy).toBeNull();
});

test('bounded plan below the quiz minimum keeps the no-matches path', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 8, 'A').map((row) => Object.assign({}, row, { status: 'studied' })),
    22: buildCategoryWordRows(22, 8, 'B').map((row) => Object.assign({}, row, { status: 'studied' })),
    33: buildCategoryWordRows(33, 8, 'C').map((row) => Object.assign({}, row, { status: 'new' }))
  };
  const belowMinimumWordIds = wordsByCategory[11].slice(0, 3).map((row) => row.id);

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    selectionLaunchPlan: {
      category_ids: [11],
      word_ids: belowMinimumWordIds,
      chunks: [
        { category_ids: [11], word_ids: belowMinimumWordIds }
      ],
      criteria: 'studied',
      mode: 'practice',
      matched_count: belowMinimumWordIds.length,
      planned_count: belowMinimumWordIds.length,
      chunk_count: 1,
      truncated: false
    },
    configPatch: {
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: 16,
        new: 8,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => page.evaluate(() => window.__llAlerts.length)).toBe(1);
  const result = await page.evaluate(() => ({
    alerts: window.__llAlerts.slice(),
    launches: window.__llLaunches.slice(),
    publicCategories: window.__llPublicCategoryRequests.categories.slice()
  }));

  expect(result.alerts).toEqual(['No in progress words are available for this selection.']);
  expect(result.launches).toEqual([]);
  expect(result.publicCategories).toEqual([]);
});

test('malformed explicit bounded chunks still fail closed', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 8, 'A').map((row) => Object.assign({}, row, { status: 'studied' })),
    22: buildCategoryWordRows(22, 8, 'B').map((row) => Object.assign({}, row, { status: 'studied' })),
    33: buildCategoryWordRows(33, 8, 'C').map((row) => Object.assign({}, row, { status: 'new' }))
  };
  const firstChunkWordIds = wordsByCategory[11].slice(0, 5).map((row) => row.id);
  const secondChunkWordIds = [firstChunkWordIds[0]].concat(
    wordsByCategory[22].slice(0, 4).map((row) => row.id)
  );

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    selectionLaunchPlan: {
      category_ids: [11],
      word_ids: firstChunkWordIds,
      chunks: [
        { category_ids: [11], word_ids: firstChunkWordIds },
        { category_ids: [11, 22], word_ids: secondChunkWordIds }
      ],
      criteria: 'studied',
      mode: 'practice',
      matched_count: 9,
      planned_count: 9,
      chunk_count: 2,
      truncated: false
    },
    configPatch: {
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: 16,
        new: 8,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => page.evaluate(() => window.__llAlerts.length)).toBe(1);
  const result = await page.evaluate(() => ({
    alerts: window.__llAlerts.slice(),
    launches: window.__llLaunches.slice(),
    publicCategories: window.__llPublicCategoryRequests.categories.slice()
  }));

  expect(result.alerts).toEqual(['Something went wrong. Please try again.']);
  expect(result.launches).toEqual([]);
  expect(result.publicCategories).toEqual([]);
});

test('priority-only practice stops cleanly when the bounded launch plan is rate-limited', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 8, 'A').map((row) => Object.assign({}, row, {
      category_id: 11,
      category_ids: [11],
      status: 'studied',
      difficulty_score: 1
    })),
    22: buildCategoryWordRows(22, 8, 'B').map((row) => Object.assign({}, row, {
      category_id: 22,
      category_ids: [22],
      status: 'studied',
      difficulty_score: 1
    })),
    33: buildCategoryWordRows(33, 8, 'C').map((row) => Object.assign({}, row, {
      category_id: 33,
      category_ids: [33],
      status: 'new',
      difficulty_score: 0
    }))
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    selectionPlanFailureStatus: 429,
    configPatch: {
      goals: {
        enabled_modes: ['learning', 'practice', 'listening', 'self-check'],
        ignored_category_ids: [],
        preferred_wordset_ids: [77],
        placement_known_category_ids: [],
        daily_new_word_target: 0,
        priority_focus: 'studied'
      },
      summaryCounts: {
        mastered: 0,
        studied: 16,
        new: 8,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await selectAllCategories(page);
  await page.locator('[data-ll-wordset-selection-priority-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llAlerts) ? window.__llAlerts.length : 0);
  }).toBe(1);

  const result = await page.evaluate(() => {
    const popup = document.getElementById('ll-tools-flashcard-popup');
    const quizPopup = document.getElementById('ll-tools-flashcard-quiz-popup');
    const loader = document.getElementById('ll-tools-loading-animation');
    return {
      alerts: Array.isArray(window.__llAlerts) ? window.__llAlerts.slice() : [],
      launches: Array.isArray(window.__llLaunches) ? window.__llLaunches.slice() : [],
      planRequests: Array.isArray(window.__llSelectionPlanRequests) ? window.__llSelectionPlanRequests.slice() : [],
      publicRequests: window.__llPublicCategoryRequests,
      popupDisplay: popup ? window.getComputedStyle(popup).display : '',
      quizDisplay: quizPopup ? window.getComputedStyle(quizPopup).display : '',
      loaderDisplay: loader ? window.getComputedStyle(loader).display : '',
      quizBusy: quizPopup ? quizPopup.getAttribute('aria-busy') : ''
    };
  });

  expect(result.alerts).toEqual([
    'Something went wrong. Please try again.'
  ]);
  expect(result.launches).toEqual([]);
  expect(result.planRequests).toHaveLength(1);
  expect(result.publicRequests.categories).toEqual([]);
  expect(result.popupDisplay).toBe('none');
  expect(result.quizDisplay).toBe('none');
  expect(result.loaderDisplay).toBe('none');
  expect(result.quizBusy).toBeNull();
});

test('starred-only practice selection launches one bounded filtered activity', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 13, 'A'),
    22: buildCategoryWordRows(22, 12, 'B'),
    33: buildCategoryWordRows(33, 12, 'C')
  };
  const starredWordIds = Object.values(wordsByCategory)
    .flat()
    .map((row) => Number(row && row.id) || 0)
    .filter(Boolean);

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 13,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 12,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 33,
          slug: 'cat-c',
          name: 'Cat C',
          translation: 'Cat C',
          count: 12,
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
      visibleCategoryIds: [11, 22, 33],
      hiddenCategoryIds: [],
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: starredWordIds,
        star_mode: 'normal',
        fast_transitions: false
      },
      summaryCounts: {
        mastered: 0,
        studied: 0,
        new: 0,
        starred: starredWordIds.length,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  const selectionPracticeButton = page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]');
  await selectAllCategories(page);
  await expect(page.locator('.ll-wordset-selection-bar__starred-toggle')).toBeVisible();
  await page.locator('[data-ll-wordset-selection-starred-only]').check();
  await expect(selectionPracticeButton).toBeEnabled();
  await selectionPracticeButton.click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const launch = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches : [];
    return launches.length ? launches[launches.length - 1] : null;
  });
  const alerts = await page.evaluate(() => Array.isArray(window.__llAlerts) ? window.__llAlerts.slice() : []);

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('practice');
  expect(launch.source).toBe('wordset_selection_bounded_start');
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);
  expect(launch.sessionWordIds.length).toBeLessThanOrEqual(15);
  expect(new Set(launch.sessionWordIds).size).toBe(launch.sessionWordIds.length);
  expect(launch.logicalSessionWordIds.slice().sort((a, b) => a - b)).toEqual(
    starredWordIds.slice().sort((a, b) => a - b)
  );
  expect(launch.boundedSessionContinuationType).toBe('function');
  expect(alerts).toEqual([]);
});

test('practice selection launches the full selected category scope', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 7, 'ImgA'),
    22: buildCategoryWordRows(22, 6, 'ImgB'),
    33: buildCategoryWordRows(33, 8, 'TxtC')
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 7,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 6,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 33,
          slug: 'cat-c',
          name: 'Cat C',
          translation: 'Cat C',
          count: 8,
          url: '#',
          mode: 'text',
          prompt_type: 'audio',
          option_type: 'text_translation',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'no-image',
          hidden: false,
          preview: []
        }
      ],
      summaryCounts: {
        mastered: 0,
        studied: 0,
        new: 0,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  const selectionPracticeButton = page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]');
  await selectAllCategories(page);
  await expect(selectionPracticeButton).toBeEnabled();
  await selectionPracticeButton.click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const launch = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches : [];
    return launches.length ? launches[launches.length - 1] : null;
  });
  const alerts = await page.evaluate(() => Array.isArray(window.__llAlerts) ? window.__llAlerts.slice() : []);

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('practice');
  expect(launch.source).toBe('wordset_selection_bounded_start');
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);
  expect(launch.sessionWordIds).toHaveLength(11);
  expect(launch.logicalSessionWordIds.slice().sort((a, b) => a - b)).toEqual(
    Object.values(wordsByCategory).flat().map((row) => row.id).sort((a, b) => a - b)
  );
  expect(launch.boundedSessionContinuationType).toBe('function');
  expect(alerts).toEqual([]);
});

test('starred-only practice selection caps a multi-category activity at fifteen words', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 7, 'ImgA'),
    22: buildCategoryWordRows(22, 6, 'ImgB'),
    33: buildCategoryWordRows(33, 4, 'TxtC')
  };
  const starredWordIds = Object.values(wordsByCategory)
    .flat()
    .map((row) => Number(row && row.id) || 0)
    .filter(Boolean);

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 7,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 6,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 33,
          slug: 'cat-c',
          name: 'Cat C',
          translation: 'Cat C',
          count: 4,
          url: '#',
          mode: 'text',
          prompt_type: 'audio',
          option_type: 'text_translation',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'no-image',
          hidden: false,
          preview: []
        }
      ],
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: starredWordIds,
        star_mode: 'normal',
        fast_transitions: false
      },
      summaryCounts: {
        mastered: 0,
        studied: 0,
        new: 0,
        starred: starredWordIds.length,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  const selectionPracticeButton = page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]');
  await selectAllCategories(page);
  await expect(page.locator('.ll-wordset-selection-bar__starred-toggle')).toBeVisible();
  await page.locator('[data-ll-wordset-selection-starred-only]').check();
  await expect(selectionPracticeButton).toBeEnabled();
  await selectionPracticeButton.click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const launch = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches : [];
    return launches.length ? launches[launches.length - 1] : null;
  });
  const alerts = await page.evaluate(() => Array.isArray(window.__llAlerts) ? window.__llAlerts.slice() : []);

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('practice');
  expect(launch.source).toBe('wordset_selection_bounded_start');
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22, 33]);
  expect(launch.sessionWordIds.length).toBeLessThanOrEqual(15);
  expect(launch.logicalSessionWordIds.slice().sort((a, b) => a - b)).toEqual(
    starredWordIds.slice().sort((a, b) => a - b)
  );
  expect(launch.boundedSessionContinuationType).toBe('function');
  expect(alerts).toEqual([]);
});

test('practice selection keeps category titles visible for small multi-category runs', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 4, 'MixA'),
    22: buildCategoryWordRows(22, 4, 'MixB')
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 4,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 4,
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
      summaryCounts: {
        mastered: 0,
        studied: 0,
        new: 0,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await page.locator('[data-ll-wordset-select][value="11"]').check();
  await page.locator('[data-ll-wordset-select][value="22"]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const launch = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches : [];
    return launches.length ? launches[launches.length - 1] : null;
  });
  const flashState = await page.evaluate(() => {
    const flash = window.llToolsFlashcardsData || {};
    return {
      hideCategoryDisplay: !!(flash.hideCategoryDisplay || flash.hide_category_display),
      categoryDisplayOverride: String(flash.categoryDisplayOverride || flash.category_display_override || '')
    };
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('practice');
  expect(launch.categoryIds.slice().sort((a, b) => a - b)).toEqual([11, 22]);
  expect(launch.sessionWordIds).toEqual(
    wordsByCategory[11].concat(wordsByCategory[22]).map((row) => row.id)
  );
  expect(launch.hideCategoryDisplay).toBeFalsy();
  expect(flashState.hideCategoryDisplay).toBeFalsy();
  expect(flashState.categoryDisplayOverride).toBe('');
});

test('selection shows hard-only only when at least five hard words are in selected categories', async ({ page }) => {
  const hardToggle = page.locator('.ll-wordset-selection-bar__hard-toggle');

  await mountWordsetPage(page, {
    isLoggedIn: true,
    configPatch: {
      analytics: {
        scope: {},
        summary: {},
        daily_activity: { days: [], max_events: 0, window_days: 14 },
        categories: [],
        words: buildAnalyticsWordsWithHardCount(4)
      }
    }
  });

  await selectAllCategories(page);
  await expect(hardToggle).toBeHidden();

  await mountWordsetPage(page, {
    isLoggedIn: true,
    configPatch: {
      analytics: {
        scope: {},
        summary: {},
        daily_activity: { days: [], max_events: 0, window_days: 14 },
        categories: [],
        words: buildAnalyticsWordsWithHardCount(5)
      }
    }
  });

  await selectAllCategories(page);
  await expect(hardToggle).toBeVisible();
});

test('selection launch clears checked categories as soon as the flashcard popup opens', async ({ page }) => {
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: {
      11: buildCategoryWordRows(11, 3, 'OpenA'),
      22: buildCategoryWordRows(22, 3, 'OpenB'),
      33: buildCategoryWordRows(33, 1, 'OpenC')
    },
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 3,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 3,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 33,
          slug: 'cat-c',
          name: 'Cat C',
          translation: 'Cat C',
          count: 1,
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
      ]
    }
  });

  const selectionBar = page.locator('[data-ll-wordset-selection-bar]');
  const catA = page.locator('[data-ll-wordset-select][value="11"]');
  const catB = page.locator('[data-ll-wordset-select][value="22"]');

  await catA.check();
  await catB.check();
  await expect(selectionBar).toBeVisible();

  await page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-opened', [{
      mode: 'practice',
      categories: ['Cat A', 'Cat B']
    }]);
  });

  await expect(selectionBar).toBeHidden();
  await expect(catA).not.toBeChecked();
  await expect(catB).not.toBeChecked();
});

test('learning starred selection mixes only compatible categories and fills to eight words', async ({ page }) => {
  const wordsByCategory = {
    11: [
      { id: 1101, title: 'A1', translation: 'A1', label: 'A1', audio: '', image: '', audio_files: [] },
      { id: 1102, title: 'A2', translation: 'A2', label: 'A2', audio: '', image: '', audio_files: [] },
      { id: 1103, title: 'A3', translation: 'A3', label: 'A3', audio: '', image: '', audio_files: [] },
      { id: 1104, title: 'A4', translation: 'A4', label: 'A4', audio: '', image: '', audio_files: [] },
      { id: 1105, title: 'A5', translation: 'A5', label: 'A5', audio: '', image: '', audio_files: [] },
      { id: 1106, title: 'A6', translation: 'A6', label: 'A6', audio: '', image: '', audio_files: [] },
      { id: 1107, title: 'A7', translation: 'A7', label: 'A7', audio: '', image: '', audio_files: [] },
      { id: 1108, title: 'A8', translation: 'A8', label: 'A8', audio: '', image: '', audio_files: [] },
      { id: 1109, title: 'A9', translation: 'A9', label: 'A9', audio: '', image: '', audio_files: [] },
      { id: 1110, title: 'A10', translation: 'A10', label: 'A10', audio: '', image: '', audio_files: [] }
    ],
    22: [
      { id: 2201, title: 'B1', translation: 'B1', label: 'B1', audio: '', image: '', audio_files: [] },
      { id: 2202, title: 'B2', translation: 'B2', label: 'B2', audio: '', image: '', audio_files: [] },
      { id: 2203, title: 'B3', translation: 'B3', label: 'B3', audio: '', image: '', audio_files: [] },
      { id: 2204, title: 'B4', translation: 'B4', label: 'B4', audio: '', image: '', audio_files: [] },
      { id: 2205, title: 'B5', translation: 'B5', label: 'B5', audio: '', image: '', audio_files: [] },
      { id: 2206, title: 'B6', translation: 'B6', label: 'B6', audio: '', image: '', audio_files: [] },
      { id: 2207, title: 'B7', translation: 'B7', label: 'B7', audio: '', image: '', audio_files: [] },
      { id: 2208, title: 'B8', translation: 'B8', label: 'B8', audio: '', image: '', audio_files: [] },
      { id: 2209, title: 'B9', translation: 'B9', label: 'B9', audio: '', image: '', audio_files: [] },
      { id: 2210, title: 'B10', translation: 'B10', label: 'B10', audio: '', image: '', audio_files: [] }
    ],
    33: [
      { id: 3301, title: 'C1', translation: 'C1', label: 'C1', audio: '', image: '', audio_files: [] },
      { id: 3302, title: 'C2', translation: 'C2', label: 'C2', audio: '', image: '', audio_files: [] }
    ]
  };

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    selectionLaunchPlan: {
      category_ids: [11],
      word_ids: [1101, 1102, 1103, 1104, 1105, 1106, 1107, 1108],
      target_word_ids: [1101, 1102, 1103, 1104, 1105, 1106],
      compatibility_key: 'ratio:1_1|audio->image',
      chunks: [
        {
          category_ids: [11],
          word_ids: [1101, 1102, 1103, 1104, 1105, 1106, 1107, 1108],
          target_word_ids: [1101, 1102, 1103, 1104, 1105, 1106],
          compatibility_key: 'ratio:1_1|audio->image'
        },
        {
          category_ids: [22],
          word_ids: [2201, 2202, 2203, 2204, 2205, 2206, 2207, 2208],
          target_word_ids: [2201, 2202, 2203, 2204],
          compatibility_key: 'ratio:16_9|audio->image'
        }
      ],
      criteria: 'starred',
      mode: 'learning',
      matched_count: 10,
      planned_count: 16,
      expanded_count: 6,
      chunk_count: 2,
      truncated: false
    },
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 30,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 30,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:16_9',
          hidden: false,
          preview: []
        },
        {
          id: 33,
          slug: 'cat-c',
          name: 'Cat C',
          translation: 'Cat C',
          count: 10,
          url: '#',
          mode: 'text',
          prompt_type: 'audio',
          option_type: 'text_translation',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        }
      ],
      state: {
        wordset_id: 77,
        category_ids: [],
        starred_word_ids: [1101, 1102, 1103, 1104, 1105, 1106, 2201, 2202, 2203, 2204],
        star_mode: 'normal',
        fast_transitions: false
      },
      analytics: {
        scope: {},
        summary: {},
        daily_activity: { days: [], max_events: 0, window_days: 14 },
        categories: [],
        words: [
          { id: 1101, title: 'A1', translation: 'A1', category_id: 11, category_ids: [11], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 1102, title: 'A2', translation: 'A2', category_id: 11, category_ids: [11], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 1103, title: 'A3', translation: 'A3', category_id: 11, category_ids: [11], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 1104, title: 'A4', translation: 'A4', category_id: 11, category_ids: [11], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 1105, title: 'A5', translation: 'A5', category_id: 11, category_ids: [11], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 1106, title: 'A6', translation: 'A6', category_id: 11, category_ids: [11], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 2201, title: 'B1', translation: 'B1', category_id: 22, category_ids: [22], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 2202, title: 'B2', translation: 'B2', category_id: 22, category_ids: [22], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 2203, title: 'B3', translation: 'B3', category_id: 22, category_ids: [22], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true },
          { id: 2204, title: 'B4', translation: 'B4', category_id: 22, category_ids: [22], status: 'studied', difficulty_score: 0, total_coverage: 1, incorrect: 0, lapse_count: 0, last_seen_at: '', is_starred: true }
        ]
      }
    }
  });

  await selectAllCategories(page);
  await expect(page.locator('.ll-wordset-selection-bar__starred-toggle')).toBeVisible();
  await page.locator('[data-ll-wordset-selection-starred-only]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="learning"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const launch = await page.evaluate(() => {
    const launches = Array.isArray(window.__llLaunches) ? window.__llLaunches : [];
    return launches.length ? launches[launches.length - 1] : null;
  });

  expect(launch).not.toBeNull();
  expect(launch.mode).toBe('learning');
  expect(launch.categoryIds).toEqual([11]);
  expect(launch.sessionWordIds.length).toBeGreaterThanOrEqual(8);
  expect(launch.sessionWordIds.every((id) => id >= 1101 && id <= 1110)).toBeTruthy();
  expect(launch.sessionWordIds.some((id) => id > 1106)).toBeTruthy();

  const categoryDisplayOverride = await page.evaluate(() => {
    const flash = window.llToolsFlashcardsData || {};
    return String(flash.categoryDisplayOverride || flash.category_display_override || '');
  });
  expect(categoryDisplayOverride).toBe('Starred words');
});

test('signed-in multi-select Learn preserves every server-planned target across bounded chunks', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 7, 'LearnA'),
    22: buildCategoryWordRows(22, 10, 'LearnB')
  };
  const categoryAWordIds = wordsByCategory[11].map((word) => word.id);
  const categoryBWordIds = wordsByCategory[22].map((word) => word.id);
  const allTargetWordIds = categoryAWordIds.concat(categoryBWordIds);
  const firstTargetWordIds = categoryAWordIds.concat(categoryBWordIds.slice(0, 2));
  const secondTargetWordIds = categoryBWordIds.slice(2);
  const selectionLaunchPlan = buildBoundedLearningPlan([
    { category_ids: [11, 22], target_word_ids: firstTargetWordIds },
    { category_ids: [22], target_word_ids: secondTargetWordIds }
  ]);

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    selectionLaunchPlan,
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 7,
          url: '#',
          mode: 'image',
          prompt_type: 'audio',
          option_type: 'image',
          learning_supported: true,
          gender_supported: false,
          aspect_bucket: 'ratio:1_1',
          hidden: false,
          preview: []
        },
        {
          id: 22,
          slug: 'cat-b',
          name: 'Cat B',
          translation: 'Cat B',
          count: 10,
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
      summaryCounts: {
        mastered: 0,
        studied: 0,
        new: 0,
        starred: 0,
        hard: 0
      },
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await page.locator('[data-ll-wordset-select][value="11"]').check();
  await page.locator('[data-ll-wordset-select][value="22"]').check();
  await page.locator('[data-ll-wordset-selection-mode][data-mode="learning"]').click();

  await expect.poll(async () => {
    return page.evaluate(() => Array.isArray(window.__llLaunches) ? window.__llLaunches.length : 0);
  }).toBe(1);

  const initial = await page.evaluate(() => ({
    launch: window.__llLaunches[0],
    planRequests: window.__llSelectionPlanRequests.slice()
  }));
  expect(initial.planRequests).toEqual([{
    categoryIds: [11, 22],
    criteria: '',
    mode: 'learning'
  }]);
  expect(initial.launch).toMatchObject({
    mode: 'learning',
    source: 'wordset_selection_bounded_start',
    categoryIds: [11, 22],
    sessionWordIds: firstTargetWordIds,
    targetWordIds: firstTargetWordIds,
    boundedSelectionPlan: true
  });

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'learning' }]);
  });
  const continueButton = page.locator('#ll-study-results-next-chunk');
  await expect(continueButton).toBeVisible();
  await expect(continueButton).toContainText('2/2');
  await continueButton.click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(2);

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'learning' }]);
  });
  await expect(continueButton).toBeHidden();

  const state = await page.evaluate(() => ({
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source,
      categoryIds: launch.categoryIds.slice(),
      sessionWordIds: launch.sessionWordIds.slice(),
      targetWordIds: launch.targetWordIds.slice(),
      boundedSelectionPlan: launch.boundedSelectionPlan
    })),
    alerts: window.__llAlerts.slice()
  }));
  expect(state.launches).toEqual([
    {
      mode: 'learning',
      source: 'wordset_selection_bounded_start',
      categoryIds: [11, 22],
      sessionWordIds: firstTargetWordIds,
      targetWordIds: firstTargetWordIds,
      boundedSelectionPlan: true
    },
    {
      mode: 'learning',
      source: 'wordset_chunk_continue',
      categoryIds: [22],
      sessionWordIds: secondTargetWordIds,
      targetWordIds: secondTargetWordIds,
      boundedSelectionPlan: true
    }
  ]);
  const launchedTargetWordIds = state.launches.flatMap((launch) => launch.targetWordIds);
  expect(launchedTargetWordIds).toEqual(allTargetWordIds);
  expect(new Set(launchedTargetWordIds).size).toBe(allTargetWordIds.length);
  expect(state.alerts).toEqual([]);
});

test('a completed five-word category can open Learn again and repeat the same words', async ({ page }) => {
  const words = buildCategoryWordRows(11, 5).map((word) => ({
    ...word,
    status: 'mastered'
  }));
  const [catA, catB] = buildPageConfig({ isLoggedIn: true }).categories;
  const categories = [{ ...catA, count: words.length }, { ...catB, count: 2 }];
  const wordIds = words.map((word) => word.id);
  const selectionLaunchPlan = {
    ...buildBoundedLearningPlan([{ category_ids: [11], target_word_ids: wordIds }]),
    minimum_words: 5
  };
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: { 11: words },
    selectionLaunchPlan,
    recommendationDelayMs: 1,
    configPatch: { categories, visibleCategoryIds: [11, 22], nextActivity: null }
  });

  const catASelection = page.locator('[data-ll-wordset-select][value="11"]');
  const catBSelection = page.locator('[data-ll-wordset-select][value="22"]');
  const selectionLearn = page.locator('[data-ll-wordset-selection-mode][data-mode="learning"]');
  await catASelection.check();
  await expect(selectionLearn).toBeEnabled();
  await catBSelection.check();
  await expect(selectionLearn).toBeDisabled();
  await catBSelection.uncheck();
  await expect(selectionLearn).toBeEnabled();
  await catASelection.uncheck();

  await page.locator('[data-ll-wordset-category-mode][data-mode="learning"][data-cat-id="11"]').click();
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(1);
  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'learning' }]);
  });
  await page.locator('#ll-study-results-same-chunk').click();
  await expect.poll(() => page.evaluate(() => window.__llLaunches.length)).toBe(2);

  const state = await page.evaluate(() => ({
    plans: window.__llSelectionPlanRequests,
    requests: window.__llPublicCategoryRequests.requests,
    launches: window.__llLaunches,
    alerts: window.__llAlerts
  }));
  expect(state.plans).toEqual([{ categoryIds: [11], criteria: '', mode: 'learning' }]);
  expect(state.requests).toEqual([expect.objectContaining({ categoryName: 'Cat A', candidateIds: wordIds })]);
  expect(state.launches).toEqual([
    expect.objectContaining({
      source: 'wordset_category_start',
      mode: 'learning',
      categoryIds: [11],
      sessionWordIds: wordIds,
      targetWordIds: wordIds,
      boundedSelectionPlan: true
    }),
    expect.objectContaining({
      source: 'wordset_results_repeat',
      mode: 'learning',
      categoryIds: [11],
      sessionWordIds: wordIds,
      targetWordIds: wordIds
    })
  ]);
  expect(state.alerts).toEqual([]);
});

test('a short Learn category plan with a filler fails before requesting any words', async ({ page }) => {
  const words = buildCategoryWordRows(11, 5);
  const wordIds = words.map((word) => word.id);
  const selectionLaunchPlan = {
    ...buildBoundedLearningPlan([{
      category_ids: [11],
      word_ids: wordIds,
      target_word_ids: wordIds.slice(0, 4)
    }]),
    minimum_words: 5
  };
  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory: { 11: words },
    selectionLaunchPlan
  });

  await page.locator('[data-ll-wordset-category-mode][data-mode="learning"][data-cat-id="11"]').click();
  await expect.poll(() => page.evaluate(() => window.__llAlerts)).toEqual(['Something went wrong. Please try again.']);
  await expect(page.locator('#ll-tools-flashcard-popup')).toBeHidden();
  expect(await page.evaluate(() => window.__llPublicCategoryRequests.requests)).toEqual([]);
  expect(await page.evaluate(() => window.__llLaunches)).toEqual([]);
});

test('large single-category Learn card follows every bounded server chunk exactly once', async ({ page }) => {
  const wordsByCategory = {
    11: buildCategoryWordRows(11, 36, 'LargeLearn')
  };
  const allTargetWordIds = wordsByCategory[11].map((word) => word.id);
  const targetChunks = [
    allTargetWordIds.slice(0, 12),
    allTargetWordIds.slice(12, 24),
    allTargetWordIds.slice(24)
  ];
  const selectionLaunchPlan = buildBoundedLearningPlan(targetChunks.map((targetWordIds) => ({
    category_ids: [11],
    target_word_ids: targetWordIds
  })));

  await mountWordsetPage(page, {
    isLoggedIn: true,
    wordsByCategory,
    selectionLaunchPlan,
    configPatch: {
      categories: [
        {
          id: 11,
          slug: 'cat-a',
          name: 'Cat A',
          translation: 'Cat A',
          count: 36,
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
      nextActivity: null,
      recommendationQueue: []
    }
  });

  await page.locator('[data-ll-wordset-category-mode][data-mode="learning"][data-cat-id="11"]').click();
  await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(1);

  const continueButton = page.locator('#ll-study-results-next-chunk');
  for (let expectedLaunchCount = 2; expectedLaunchCount <= targetChunks.length; expectedLaunchCount += 1) {
    await page.evaluate(() => {
      window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'learning' }]);
    });
    await expect(continueButton).toBeVisible();
    await expect(continueButton).toContainText(`${expectedLaunchCount}/${targetChunks.length}`);
    await continueButton.click();
    await expect.poll(async () => page.evaluate(() => window.__llLaunches.length)).toBe(expectedLaunchCount);
  }

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:flashcard-results-shown', [{ mode: 'learning' }]);
  });
  await expect(continueButton).toBeHidden();

  const state = await page.evaluate(() => ({
    planRequests: window.__llSelectionPlanRequests.slice(),
    launches: window.__llLaunches.map((launch) => ({
      mode: launch.mode,
      source: launch.source,
      categoryIds: launch.categoryIds.slice(),
      sessionWordIds: launch.sessionWordIds.slice(),
      targetWordIds: launch.targetWordIds.slice(),
      boundedSelectionPlan: launch.boundedSelectionPlan,
      continuationType: launch.boundedSessionContinuationType
    })),
    candidateRequests: window.__llPublicCategoryRequests.requests.map((request) => ({
      categoryName: request.categoryName,
      candidateIds: request.candidateIds.slice()
    })),
    alerts: window.__llAlerts.slice()
  }));

  expect(state.planRequests).toEqual([{
    categoryIds: [11],
    criteria: '',
    mode: 'learning'
  }]);
  expect(state.launches).toHaveLength(targetChunks.length);
  state.launches.forEach((launch, index) => {
    expect(launch.mode).toBe('learning');
    expect(launch.source).toBe(index === 0 ? 'wordset_category_start' : 'wordset_chunk_continue');
    expect(launch.categoryIds).toEqual([11]);
    expect(launch.sessionWordIds).toEqual(targetChunks[index]);
    expect(launch.targetWordIds).toEqual(targetChunks[index]);
    expect(launch.boundedSelectionPlan).toBeTruthy();
    expect(launch.continuationType).toBe('undefined');
  });
  expect(state.launches.flatMap((launch) => launch.targetWordIds)).toEqual(allTargetWordIds);
  expect(state.candidateRequests).toEqual(targetChunks.map((candidateIds) => ({
    categoryName: 'Cat A',
    candidateIds
  })));
  expect(state.alerts).toEqual([]);
});


test('a silent selected category hides Listen while keeping Practice available', async ({ page }) => {
  await mountWordsetPage(page, { isLoggedIn: false, configPatch: { categories: [{
    id: 11, name: 'Cat A', slug: 'cat-a', count: 30,
    prompt_type: 'text_title', option_type: 'text_translation', learning_supported: true,
    self_check_supported: true, listening_supported: false, is_public: true
  }] } });
  await page.locator('[data-ll-wordset-select][value="11"]').check();
  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="listening"]')).toBeHidden();
  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]')).toBeVisible();
  await expect(page.locator('[data-ll-wordset-selection-mode][data-mode="practice"]')).toBeEnabled();
});
