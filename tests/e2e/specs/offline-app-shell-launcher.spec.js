const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const offlineAppSource = fs.readFileSync(
  path.resolve(__dirname, '../../../offline-app/offline-app.js'),
  'utf8'
);
const jquerySource = fs.readFileSync(require.resolve('jquery/dist/jquery.min.js'), 'utf8');
const speakingScoreSource = fs.readFileSync(path.resolve(__dirname, '../../../offline-app/speaking-score.js'), 'utf8');

function buildOfflineShellMarkup() {
  return `
    <main class="ll-offline-app">
      <div id="ll-tools-flashcard-container" class="ll-tools-flashcard-container">
        <section id="ll-offline-study-view" class="ll-offline-app-view" data-ll-offline-view="study">
          <section id="ll-offline-launcher" class="ll-offline-launcher" aria-label="Offline quiz launcher">
            <div class="ll-wordset-next-shell" data-ll-offline-next-shell>
              <button type="button" class="ll-wordset-next-card is-disabled" id="ll-offline-next-card" data-ll-offline-next aria-live="polite" aria-disabled="true" disabled>
                <span class="ll-wordset-next-card__main">
                  <span class="ll-wordset-next-card__icon" id="ll-offline-next-icon" data-ll-offline-next-icon aria-hidden="true"></span>
                  <span class="ll-wordset-next-card__preview" id="ll-offline-next-preview" data-ll-offline-next-preview aria-hidden="true"></span>
                  <span class="ll-wordset-next-card__text" id="ll-offline-next-text" data-ll-offline-next-text>Loading next recommendation...</span>
                </span>
              </button>
              <span class="ll-wordset-next-card__meta">
                <span class="ll-wordset-queue-item__count ll-wordset-next-card__count" id="ll-offline-next-count" data-ll-offline-next-count hidden></span>
              </span>
            </div>
            <div class="ll-wordset-grid-tools">
              <input id="ll-offline-category-search" type="search" data-ll-offline-category-search />
              <div class="ll-wordset-main-sort" data-ll-offline-sort-root>
                <button type="button" data-ll-offline-sort-toggle aria-expanded="false" aria-controls="ll-offline-sort-menu">Sort</button>
                <div id="ll-offline-sort-menu" data-ll-offline-sort-menu role="menu" hidden>
                  <button type="button" data-ll-offline-sort-option="default" role="menuitemradio" aria-checked="true">Default</button>
                  <button type="button" data-ll-offline-sort-option="alpha-asc" role="menuitemradio" aria-checked="false">A-Z</button>
                  <button type="button" data-ll-offline-sort-option="alpha-desc" role="menuitemradio" aria-checked="false">Z-A</button>
                  <button type="button" data-ll-offline-sort-option="progress-desc" role="menuitemradio" aria-checked="false">More learned</button>
                </div>
              </div>
              <button id="ll-offline-select-all" type="button">Select All</button>
            </div>
            <div id="ll-offline-category-grid" class="ll-wordset-grid" role="list" aria-live="polite"></div>
            <div id="ll-offline-selection-bar" class="ll-wordset-selection-bar" hidden>
              <span id="ll-offline-selection-text" class="ll-wordset-selection-bar__text">Select categories to study together</span>
              <button id="ll-offline-launch-learning-selected" data-ll-offline-launch-selected data-mode="learning" type="button" disabled>Learn</button>
              <button id="ll-offline-launch-practice-selected" data-ll-offline-launch-selected data-mode="practice" type="button" disabled>Practice</button>
              <button id="ll-offline-launch-listening-selected" data-ll-offline-launch-selected data-mode="listening" type="button" hidden disabled>Listen</button>
              <button id="ll-offline-launch-gender-selected" data-ll-offline-launch-selected data-mode="gender" type="button" hidden disabled>Gender</button>
              <button id="ll-offline-launch-self-check-selected" data-ll-offline-launch-selected data-mode="self-check" type="button" hidden disabled>Self check</button>
              <button id="ll-offline-selection-clear" type="button">Clear</button>
            </div>
            <div id="ll-offline-category-empty" hidden>No categories are available in this offline app.</div>
          </section>

          <section id="ll-offline-sync-panel" hidden>
            <div id="ll-offline-sync-status"></div>
            <div id="ll-offline-sync-meta"></div>
            <div id="ll-offline-queue-warning" hidden></div>
            <div id="ll-offline-sync-feedback" hidden></div>
            <button id="ll-offline-sync-connect" type="button"></button>
            <button id="ll-offline-sync-now" type="button" hidden></button>
            <button id="ll-offline-sync-disconnect" type="button" hidden></button>
            <div id="ll-offline-sync-sheet" hidden>
              <form id="ll-offline-sync-form">
                <h2 id="ll-offline-sync-sheet-title"></h2>
                <label for="ll-offline-sync-identifier">Username or email</label>
                <input id="ll-offline-sync-identifier" type="text" />
                <label for="ll-offline-sync-password">Password</label>
                <input id="ll-offline-sync-password" type="password" />
                <button id="ll-offline-sync-password-toggle" type="button"></button>
                <button id="ll-offline-sync-submit" type="submit"></button>
                <button id="ll-offline-sync-cancel" type="button"></button>
                <div id="ll-offline-sync-sheet-feedback" hidden></div>
              </form>
            </div>
          </section>
          <button id="ll-offline-games-toggle" type="button" data-ll-offline-view-toggle data-target-view="games">Games</button>
        </section>

        <section id="ll-offline-games-view" data-ll-offline-view="games" hidden></section>

        <div id="ll-tools-flashcard-popup" style="display:none;">
          <div id="ll-tools-flashcard-quiz-popup" style="display:none;">
            <button id="ll-tools-close-flashcard" type="button">Close</button>
            <div id="ll-tools-flashcard-header" style="display:none;">
              <div id="ll-tools-category-stack">
                <span id="ll-tools-category-display"></span>
                <button id="ll-tools-repeat-flashcard" class="play-mode" type="button"></button>
              </div>
            </div>
            <div id="ll-tools-flashcard-content">
              <div id="ll-tools-prompt" style="display:none;"></div>
              <div id="ll-tools-flashcard"></div>
              <audio controls class="hidden"></audio>
            </div>
            <div id="quiz-results" style="display:none;"></div>
          </div>
        </div>
      </div>
    </main>
  `;
}

async function mountOfflineLauncher(page, options = {}) {
  const errors = [];
  page.on('pageerror', (error) => {
    errors.push(error.message);
  });
  // The shell uses real local assets and mocked services. Give localStorage a
  // stable origin without inheriting WordPress scripts, timers or HTTP readiness.
  const fixtureUrl = 'http://ll-tools-offline.test/';
  await page.route(fixtureUrl, (route) => route.fulfill({
    contentType: 'text/html',
    body: buildOfflineShellMarkup()
  }));
  await page.goto(fixtureUrl, { waitUntil: 'domcontentloaded' });
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate((mountOptions) => {
    if (mountOptions.legacySyncPanel) document.querySelector('#ll-offline-queue-warning').remove();
    window.__offlineLaunches = [];
    window.__offlineSyncRequests = [];
    window.__offlineSyncCalls = [];
    window.__offlineSttCalls = [];
    window.__offlineSpeakingBridge = null;
    window.initFlashcardWidget = function initFlashcardWidget(catNames, mode) {
      const flashData = window.llToolsFlashcardsData || {};
      window.__offlineLaunches.push({
        catNames: Array.isArray(catNames) ? catNames.slice() : [],
        mode,
        plan: flashData.lastLaunchPlan ? Object.assign({}, flashData.lastLaunchPlan) : null
      });
      return Promise.resolve();
    };

    const syncState = {
      connected: false,
      pending: 0,
      device_id: 'fixture-device',
      profile_id: 'fixture-profile',
      auth: {}
    };

    window.LLFlashcards = {
      ProgressTracker: {
        getSyncState() {
          return JSON.parse(JSON.stringify(syncState));
        },
        setOfflineSyncSession(session) {
          syncState.connected = true;
          syncState.auth = {
            token: session.auth_token || '',
            expires_at: session.expires_at || '',
            user: session.user || null
          };
        },
        clearOfflineSyncSession() {
          syncState.connected = false;
          syncState.pending = 0;
          syncState.auth = {};
        },
        syncFromServer(syncOptions = {}) {
          window.__offlineSyncCalls.push({
            wordIds: Array.isArray(syncOptions.wordIds) ? syncOptions.wordIds.slice() : []
          });
          if (mountOptions.syncFailure === 'unreadable-storage') {
            syncState.local_storage_failed = true;
            return Promise.resolve({ queued: 0, deferred: true, local_storage_failed: true });
          }
          if (mountOptions.syncFailure === 'failed-result') {
            syncState.pending = 2;
            syncState.auth.last_error = 'Server rejected one local progress event.';
            return Promise.resolve({
              failed: true,
              error: 'Server rejected one local progress event.',
              data: {}
            });
          }
          if (mountOptions.syncFailure === 'rejected-promise') {
            syncState.pending = 2;
            syncState.auth.last_error = 'Temporary server sync failure.';
            return Promise.reject(new Error('Temporary server sync failure.'));
          }
          syncState.pending = 0;
          delete syncState.auth.last_error;
          syncState.auth.last_sync_at = '2026-05-29T00:00:00Z';
          return Promise.resolve({
            failed: false,
            data: {
              state: {
                wordset_id: 777,
                category_ids: [11],
                starred_word_ids: [],
                star_mode: 'normal',
                fast_transitions: false
              }
            }
          });
        }
      }
    };

    if (mountOptions.enableGames) {
      window.__offlineAudioSampleCount = 16000;
      window.AudioContext = class FakeOfflineAudioContext {
        decodeAudioData() {
          const sampleCount = Number(window.__offlineAudioSampleCount) || 0;
          const samples = new Float32Array(sampleCount);
          return Promise.resolve({
            duration: sampleCount / 16000,
            length: sampleCount,
            numberOfChannels: 1,
            sampleRate: 16000,
            getChannelData() {
              return samples;
            }
          });
        }

        close() {
          return Promise.resolve();
        }
      };
      window.LLToolsOfflineEmbeddedStt = {
        transcribePcm(payload) {
          window.__offlineSttCalls.push(payload);
          return Promise.resolve({ text: 'fixture transcript' });
        }
      };
      window.LLWordsetGames = {
        init(_root, config) {
          window.__offlineSpeakingBridge = config.offlineBridge;
        }
      };
    }

    window.fetch = async (_url, requestOptions = {}) => {
      const body = requestOptions.body;
      const action = body && typeof body.get === 'function' ? String(body.get('action') || '') : '';
      const payload = {};
      if (body && typeof body.forEach === 'function') {
        body.forEach((value, key) => {
          payload[key] = String(value);
        });
      }
      window.__offlineSyncRequests.push({ action, payload });

      if (action === 'fixture_login' && mountOptions.loginFailure) {
        return {
          ok: false,
          status: mountOptions.loginFailure,
          async text() {
            return JSON.stringify({
              success: false,
              data: {
                message: 'Invalid offline login.'
              }
            });
          }
        };
      }

      const data = action === 'fixture_login'
        ? {
            auth_token: 'fixture-token',
            expires_at: '2099-01-01T00:00:00Z',
            user: {
              id: 42,
              display_name: 'Offline Learner',
              login: 'offline-learner'
            }
          }
        : {};

      return {
        ok: true,
        async text() {
          return JSON.stringify({ success: true, data });
        }
      };
    };

    window.llToolsOfflineData = {
      messages: {
        somethingWentWrong: 'Localized request failure',
        offlineSelectionWords: '%d words',
        offlineModePractice: 'Practice',
        offlineModeLearning: 'Learn',
        offlineSelectCategory: 'Select category: %s',
        offlineModeCategoryLabel: '%1$s: %2$s'
      },
      app: {
        title: 'Offline Starter',
        sync: mountOptions.enableSync
          ? {
              enabled: true,
              ajaxUrl: '/wp-admin/admin-ajax.php',
              loginAction: 'fixture_login',
              logoutAction: 'fixture_logout',
              requestTimeoutMs: mountOptions.requestTimeoutMs || 30000,
              messages: Object.assign({
                connectedAsLabel: 'Connected as %s',
                syncIdleLabel: 'All caught up',
                syncInProgressLabel: 'Syncing...',
                syncTimeoutLabel: 'Localized sync deadline',
                syncSignedOutLabel: 'Disconnected locally'
              }, mountOptions.syncMessages || {})
            }
          : {},
        launcher: {
          categories: [
            {
              id: 11,
              name: 'Animals',
              translation: 'Animals',
              word_count: 5,
              learning_supported: true,
              preview: [{ type: 'text', label: 'cat' }, { type: 'text', label: 'dog' }]
            },
            {
              id: 22,
              name: 'Market',
              translation: 'Market',
              word_count: 5,
              learning_supported: true,
              preview: [{ type: 'text', label: 'bread' }, { type: 'text', label: 'apple' }]
            }
          ]
        }
      },
      games: mountOptions.enableGames ? (mountOptions.games || { catalog: { speaking: {} } }) : {},
      flashcards: {
        wordset: 'offline-set',
        wordsetIds: [777],
        availableModes: ['learning', 'practice'],
        categories: [
          { id: 11, name: 'Animals', word_count: 5, learning_supported: true },
          { id: 22, name: 'Market', word_count: 5, learning_supported: true }
        ],
        userStudyState: {
          wordset_id: 777,
          category_ids: [],
          starred_word_ids: [],
          star_mode: 'normal',
          fast_transitions: false
        },
        offlineCategoryData: {
          Animals: [
            { id: 101, title: 'cat', label: 'cat', translation: 'kedi' },
            { id: 102, title: 'dog', label: 'dog', translation: 'kopek' },
            ...Array.from({ length: 3 }, (_, index) => ({
              id: 103 + index,
              title: `animal ${index + 3}`,
              label: `animal ${index + 3}`,
              translation: `animal translation ${index + 3}`
            }))
          ],
          Market: [
            { id: 201, title: 'bread', label: 'bread', translation: 'ekmek' },
            { id: 202, title: 'apple', label: 'apple', translation: 'elma' },
            ...Array.from({ length: 3 }, (_, index) => ({
              id: 203 + index,
              ...(mountOptions.linkedPrompt && index === 0 ? { progress_word_id: 2203, is_prompt_card: true } : {}),
              title: `market ${index + 3}`,
              label: `market ${index + 3}`,
              translation: `market translation ${index + 3}`
            }))
          ]
        }
      }
    };
    if (mountOptions.availableModes) {
      window.llToolsOfflineData.flashcards.availableModes = mountOptions.availableModes;
    }
    if (mountOptions.extraLesson) {
      const lesson = { id: 33, name: 'Trees', word_count: 1 };
      const pack = window.llToolsOfflineData;
      pack.app.launcher.categories.push(lesson);
      pack.flashcards.categories.push(lesson);
      pack.flashcards.offlineCategoryData.Trees = [{id: 301, title: 'pine'}];
    }
    if (mountOptions.modeUi) {
      window.llToolsOfflineData.flashcards.modeUi = mountOptions.modeUi;
    }
    Object.entries(mountOptions.audioByCategory || {}).forEach(([name, audioFields]) => {
      Object.assign(window.llToolsOfflineData.flashcards.offlineCategoryData[name][0], audioFields);
    });
  }, options);
  await page.addScriptTag({ content: speakingScoreSource });
  await page.addScriptTag({ content: offlineAppSource });
  const cardCount = await page.locator('#ll-offline-category-grid .ll-wordset-card').count();
  if (cardCount === 0 && errors.length) {
    throw new Error(`Offline launcher failed to render: ${errors.join(' | ')}`);
  }
}

test('offline category buttons keep their mode and lesson names with the packaged glyphs', async ({ page }) => {
  const modes = ['learning', 'practice', 'self-check'];
  const modeUi = Object.fromEntries(modes.map(mode => [mode, {
    icon: '?', svg: fs.readFileSync(path.resolve(__dirname, '../../../media/' + mode + '-symbol.svg'), 'utf8')
  }]));
  await mountOfflineLauncher(page, { availableModes: modes, modeUi });
  const buttons = page.locator('#ll-offline-category-grid [data-cat-id="11"][data-ll-offline-category-mode]');
  await expect(buttons).toHaveCount(modes.length);
  for (const mode of modes) {
    const button = buttons.and(page.locator('[data-mode="' + mode + '"]'));
    await expect(button).toHaveAccessibleName(new RegExp('.+: Animals$'));
    await expect(button.locator('svg.ll-quiz-mode-glyph')).toHaveAttribute('aria-hidden', 'true');
    await expect(button.locator('[data-emoji]')).toHaveCount(0);
  }
});

test('offline app launcher filters, sorts, selects, and launches the real shell wiring', async ({ page }) => {
  await mountOfflineLauncher(page);

  await expect(page.locator('#ll-offline-category-grid .ll-wordset-card')).toHaveCount(2);
  await expect(page.locator('.ll-wordset-card__title')).toHaveText(['Animals', 'Market']);

  await page.locator('[data-ll-offline-category-search]').fill('bread');
  await expect(page.locator('#ll-offline-category-grid .ll-wordset-card')).toHaveCount(1);
  await expect(page.locator('.ll-wordset-card__title')).toHaveText(['Market']);

  await page.locator('[data-ll-offline-category-search]').fill('');
  await expect(page.locator('#ll-offline-category-grid .ll-wordset-card')).toHaveCount(2);
  await page.locator('[data-ll-offline-sort-toggle]').click();
  await page.locator('[data-ll-offline-sort-option="alpha-desc"]').click();
  await expect(page.locator('.ll-wordset-card__title')).toHaveText(['Market', 'Animals']);

  await page.locator('#ll-offline-select-all').click();
  await expect(page.locator('#ll-offline-selection-bar')).toBeVisible();
  await expect(page.locator('#ll-offline-selection-text')).toHaveText('10 words');
  await expect(page.locator('#ll-offline-launch-practice-selected')).toBeEnabled();

  await page.locator('#ll-offline-launch-practice-selected').click();
  const launch = await page.evaluate(() => ({
    launches: window.__offlineLaunches,
    lastLaunchPlan: window.llToolsFlashcardsData && window.llToolsFlashcardsData.lastLaunchPlan,
    userStudyState: window.llToolsFlashcardsData && window.llToolsFlashcardsData.userStudyState
  }));

  expect(launch.launches).toHaveLength(1);
  expect(launch.launches[0].catNames).toEqual(['Animals', 'Market']);
  expect(launch.launches[0].mode).toBe('practice');
  expect(launch.lastLaunchPlan.category_ids).toEqual([11, 22]);
  expect(launch.lastLaunchPlan.session_word_ids).toEqual([]);
  expect(launch.userStudyState.wordset_id).toBe(777);
  expect(launch.userStudyState.category_ids).toEqual([11, 22]);
});

test('offline bulk selection toggles just the matches and Clear drops hidden choices too', async ({page}) => {
  await mountOfflineLauncher(page, {extraLesson: true});
  const search = page.locator('#ll-offline-category-search');
  const toggle = page.locator('#ll-offline-select-all');
  const selected = () => page.evaluate(() => window.llToolsFlashcardsData.userStudyState.category_ids);
  await search.fill('a');
  await expect(page.locator('.ll-wordset-card__title')).toHaveText(['Animals', 'Market']);
  await toggle.click();
  await expect(toggle).toHaveAttribute('aria-pressed', 'true');
  await toggle.click();
  expect(await selected()).toEqual([]);
  await search.fill('');
  await toggle.click();
  await search.fill('a');
  await toggle.click();
  expect(await selected()).toEqual([33]);
  await search.fill('no match');
  await page.locator('#ll-offline-selection-clear').click();
  expect(await selected()).toEqual([]);
  await expect(page.locator('#ll-offline-selection-bar')).toBeHidden();
});

test('offline sorting and filtering reuse one metrics pass per snapshot without saving selections', async ({ page }) => {
  await mountOfflineLauncher(page);
  await page.evaluate(() => {
    window.reads = window.selectionWrites = 0;
    const setItem = Storage.prototype.setItem;
    Storage.prototype.setItem = function (key, value) {
      if (key.startsWith('lltools_offline_app_state_')) window.selectionWrites++;
      return setItem.call(this, key, value);
    };
    window.publishProgress = id => {
      const row = {get progress_status() { window.reads++; return 'mastered'; }};
      window.jQuery(document).trigger('lltools:remote-sync-snapshot', [{ progress_words: {[id]: row} }]);
    };
    window.publishProgress(201);
  });
  await page.locator('[data-ll-offline-sort-toggle]').click();
  await page.locator('[data-ll-offline-sort-option="progress-desc"]').click();
  await expect(page.locator('.ll-wordset-card__title')).toHaveText(['Market', 'Animals']);
  await page.locator('#ll-offline-category-search').fill('bread');
  await page.locator('#ll-offline-category-search').fill('');
  await page.evaluate(() => window.publishProgress(101));
  await expect(page.locator('.ll-wordset-card__title')).toHaveText(['Animals', 'Market']);
  expect(await page.evaluate(() => [window.reads, window.selectionWrites])).toEqual([2, 0]);
});

test('offline games use current local progress and retain authored Line Up order after backfill', async ({ page }) => {
  const words = [101, 102, 103, 104, 105, 201, 202, 203].map(id => ({
    id, category_id: id < 200 ? 11 : 22, progress_status: 'mastered'
  }));
  const sequence = { category_id: 11, words: words.slice(0, 5).reverse() };
  await mountOfflineLauncher(page, { enableGames: true, games: {
    starterCategoryId: 11, catalog: {
      'space-shooter': { minimum_word_count: 5, launch_word_cap: 5, words },
      'line-up': { minimum_sequence_length: 3, sequence_word_cap: 3, sequences: [sequence] }
    }
  } });
  await page.locator('#ll-offline-games-toggle').click();
  const entries = () => page.evaluate(() => {
    const catalog = window.__offlineSpeakingBridge.getCatalog();
    const arcade = catalog['space-shooter'];
    return { words: arcade.words.map(word => word.id), ready: arcade.launchable,
      ordered: catalog['line-up'].sequences.map(sequence => sequence.words.map(word => word.id)) };
  });
  expect(await entries()).toEqual({ words: [101, 102, 103, 104, 105], ready: true, ordered: [[105, 104, 103]] });
  await page.evaluate(() => {
    window.LLFlashcards.ProgressTracker.applyLocalProgressToWords = words => words.forEach(word => {
      word.progress_status = [101, 102, 201, 202].includes(word.id) ? 'studied' : [104, 105].includes(word.id) ? 'mastered' : 'new';
    });
  });
  expect(await entries()).toEqual({ words: [101, 102, 104, 105, 201, 202], ready: true, ordered: [[105, 102, 101]] });
  await page.evaluate(() => {
    window.llToolsFlashcardsData.userStudyState.starred_word_ids = [103, 104];
  });
  // The unstudied star stays ineligible. The learned star can displace
  // another learned word without moving any card in the authored answer.
  expect(await entries()).toEqual({ words: [101, 102, 104, 105, 201, 202], ready: true, ordered: [[104, 102, 101]] });
  expect(await page.evaluate(() => window.__offlineSpeakingBridge.getCatalog()['space-shooter'].words
    .map(word => word.game_priority))).toEqual([1, 1, 2, 0, 1, 1]);
  await page.evaluate(() => {
    window.LLFlashcards.ProgressTracker.applyLocalProgressToWords = words => words.forEach(word => {
      word.progress_status = word.id === 205 ? 'studied' : 'new';
    });
  });
  expect(await entries()).toEqual({ words: [], ready: false, ordered: [] });
});

test('offline game completion offers new local words without replacing the saved Study selection', async ({ page }) => {
  await mountOfflineLauncher(page, { enableGames: true, linkedPrompt: true });
  await page.locator('[data-ll-offline-category-select][data-cat-id="11"]').check();
  const storage = () => page.evaluate(() => ({ ...localStorage }));
  const before = await storage();
  await page.locator('#ll-offline-games-toggle').click();
  await page.evaluate(() => {
    window.LLFlashcards.ProgressTracker.applyLocalProgressToWords = rows => rows.forEach(row => {
      row.progress_status = row.id === 2203 || row.id < 200 ? 'new' : row.id === 201 ? 'studied' : 'mastered';
    });
    window.__offlineSpeakingBridge.learnNewWords({ slug: 'bubble-pop', categoryIds: [11, 999] });
  });
  await expect(page.locator('#ll-offline-study-view')).toBeVisible();
  await expect(page.locator('#ll-offline-games-view')).toBeHidden();
  expect(await page.evaluate(() => window.__offlineLaunches)).toEqual([{
    catNames: ['Market'], mode: 'learning', plan: {
      mode: 'learning', category_ids: [22], session_word_ids: [2203], details: { priority_focus: 'new' }
    }
  }]);
  expect(await page.evaluate(() => window.llToolsFlashcardsData.userStudyState.category_ids)).toEqual([11]);
  expect(await storage()).toEqual(before);
  expect(await page.evaluate(() => window.__offlineSyncRequests)).toEqual([]);
});

test('offline game handoff reads only enough local progress for one Learning set', async ({ page }) => {
  await mountOfflineLauncher(page, { enableGames: true });
  await page.locator('#ll-offline-games-toggle').click();
  const result = await page.evaluate(() => {
    const words = window.llToolsFlashcardsData.offlineCategoryData.Market;
    words.push(...Array.from({ length: 1000 }, (_, index) => ({ id: 206 + index })));
    let reads = 0;
    window.LLFlashcards.ProgressTracker.applyLocalProgressToWords = rows => {
      reads += rows.length;
      rows.forEach(row => { row.progress_status = row.id < 251 ? 'mastered' : 'new'; });
    };
    window.__offlineSpeakingBridge.learnNewWords({ slug: 'bubble-pop', categoryIds: [11] });
    return { reads, ids: window.__offlineLaunches[0].plan.session_word_ids };
  });
  expect(result.reads).toBeLessThan(100);
  expect(result.ids).toEqual(Array.from({ length: 12 }, (_, index) => 251 + index));
});

test('offline game handoff respects starred-only learning and stays in Study when no new words remain', async ({ page }) => {
  await mountOfflineLauncher(page, { enableGames: true, extraLesson: true });
  await page.locator('#ll-offline-games-toggle').click();
  await page.evaluate(() => {
    window.llToolsStudyPrefs = { starMode: 'only', starredWordIds: [101, 102, 201, 301] };
    window.LLFlashcards.Selection = { isWordBlockedFromPromptRounds: row => row.id === 201 };
    window.LLFlashcards.ProgressTracker.applyLocalProgressToWords = rows => rows.forEach(row => {
      row.progress_status = row.id === 102 ? 'studied' : 'new';
    });
    window.__offlineSpeakingBridge.learnNewWords({ slug: 'space-shooter', categoryIds: [11] });
  });
  expect(await page.evaluate(() => window.__offlineLaunches[0].plan.session_word_ids)).toEqual([101]);
  await page.locator('#ll-offline-games-toggle').click();
  await page.evaluate(() => {
    window.LLFlashcards.ProgressTracker.applyLocalProgressToWords = rows => rows.forEach(row => {
      row.progress_status = 'mastered';
    });
    window.__offlineSpeakingBridge.learnNewWords({ slug: 'space-shooter', categoryIds: [11] });
  });
  await expect(page.locator('#ll-offline-study-view')).toBeVisible();
  await expect(page.locator('#ll-offline-games-view')).toBeHidden();
  expect(await page.evaluate(() => window.__offlineLaunches)).toHaveLength(1);
});

test('offline game handoff cannot enable learning in a practice-only export', async ({ page }) => {
  await mountOfflineLauncher(page, { enableGames: true, availableModes: ['practice'] });
  await page.locator('#ll-offline-games-toggle').click();
  await page.evaluate(() => window.__offlineSpeakingBridge.learnNewWords({ slug: 'bubble-pop', categoryIds: [11] }));
  await expect(page.locator('#ll-offline-study-view')).toBeVisible();
  expect(await page.evaluate(() => window.__offlineLaunches)).toEqual([]);
});

test('offline launcher can sort, select and start a quiz when storage access is denied', async ({ page }) => {
  await page.addInitScript(() => {
    Object.defineProperty(window, 'localStorage', {
      get() { throw new DOMException('Storage is unavailable', 'SecurityError'); }
    });
  });
  await mountOfflineLauncher(page);
  await page.locator('[data-ll-offline-sort-toggle]').click();
  await page.locator('[data-ll-offline-sort-option="alpha-desc"]').click();
  await expect(page.locator('.ll-wordset-card__title')).toHaveText(['Market', 'Animals']);
  await page.locator('#ll-offline-select-all').click();
  await page.locator('#ll-offline-launch-practice-selected').click();
  expect(await page.evaluate(() => window.__offlineLaunches[0].plan.category_ids)).toEqual([11, 22]);
});

test('offline speaking bridge preserves text and IPA scoring contracts', async ({ page }) => {
  await mountOfflineLauncher(page, { enableGames: true });
  await page.locator('#ll-offline-games-toggle').click();
  await expect.poll(async () => page.evaluate(() => !!window.__offlineSpeakingBridge)).toBe(true);

  const cases = [
    { expected: ' <b>RED</b>\u00a0cat ', actual: 'red\tcat', field: 'title', score: 100, bucket: 'right', normalized: 'red cat' },
    { expected: 'cat', actual: 'bat', field: 'title', score: 73.33, bucket: 'close', normalized: 'cat' },
    { expected: 'red cat', actual: 'red bat', field: 'title', score: 67.86, bucket: 'close', normalized: 'red cat' },
    { expected: '', actual: '', field: 'title', score: 0, bucket: 'wrong', normalized: '' },
    { expected: 'cat', actual: '', field: 'title', score: 0, bucket: 'wrong', normalized: 'cat' },
    { expected: '\u02c8p\u02cca', actual: 'pa', field: 'recording_ipa', score: 100, bucket: 'right', normalized: 'pa' },
    { expected: 'p', actual: 'b', field: 'recording_ipa', score: 90, bucket: 'right', normalized: 'p' },
    { expected: 'p', actual: 't', field: 'recording_ipa', score: 77.5, bucket: 'close', normalized: 'p' },
    { expected: 'p', actual: 'k', field: 'recording_ipa', score: 64, bucket: 'wrong', normalized: 'p' },
    { expected: 'p', actual: 'a', field: 'recording_ipa', score: 0, bucket: 'wrong', normalized: 'p' },
    { expected: 'pʰ', actual: 'p', field: 'recording_ipa', score: 94.24, bucket: 'right', normalized: 'pʰ' },
    { expected: 't͡ʃ', actual: 'tʃ', field: 'recording_ipa', score: 100, bucket: 'right', normalized: 't͡ʃ' },
    { expected: 'p a', actual: 'p', field: 'recording_ipa', score: 50, bucket: 'wrong', normalized: 'p a' },
    { expected: 'P', actual: 'p', field: 'recording_ipa', score: 0, bucket: 'wrong', normalized: 'P' }
  ];
  const results = await page.evaluate(async (fixtures) => Promise.all(fixtures.map((fixture) =>
    window.__offlineSpeakingBridge.scoreSpeakingAttempt({
      targetField: fixture.field,
      prompt: { target: { speaking_target_text: fixture.expected } }
    }, fixture.actual)
  )), cases);

  results.forEach((result, index) => {
    const fixture = cases[index];
    expect(result, `${fixture.field}: ${fixture.expected} / ${fixture.actual}`).toMatchObject({
      score: fixture.score,
      bucket: fixture.bucket,
      target_text: fixture.expected,
      target_field: fixture.field,
      normalized_target_text: fixture.normalized
    });
  });
  expect(results[0].normalized_transcript_text).toBe('red cat');
});

test('offline speaking score keeps target metadata and display fallbacks', async ({ page }) => {
  await mountOfflineLauncher(page, { enableGames: true });
  await page.locator('#ll-offline-games-toggle').click();
  const result = await page.evaluate(() => window.__offlineSpeakingBridge.scoreSpeakingAttempt({
    prompt: {
      target: {
        id: '42',
        speaking_target_field: 'recording_ipa',
        speaking_display_texts: {
          title: 'Word title', ipa: 'pʰ', target_text: 'pʰ', target_label: 'Pronunciation'
        },
        speaking_best_correct_audio_url: './content/audio/example.mp3'
      }
    }
  }, 'pʰ'));
  expect(result).toEqual({
    word_id: 42,
    target_field: 'recording_ipa',
    target_label: 'Pronunciation',
    target_text: 'pʰ',
    normalized_target_text: 'pʰ',
    normalized_transcript_text: 'pʰ',
    score: 100,
    bucket: 'right',
    display_texts: {
      title: 'Word title', ipa: 'pʰ', target_text: 'pʰ',
      target_field: 'recording_ipa', target_label: 'Pronunciation'
    },
    best_correct_audio_url: './content/audio/example.mp3'
  });
});

test('offline speaking bridge caps PCM duration before native transcription', async ({ page }) => {
  await mountOfflineLauncher(page, { enableGames: true });
  await page.locator('#ll-offline-games-toggle').click();
  await expect.poll(async () => page.evaluate(() => !!window.__offlineSpeakingBridge)).toBe(true);

  const normalResult = await page.evaluate(async () => {
    const fakeBlob = {
      size: 32000,
      type: 'audio/wav',
      arrayBuffer: async () => new ArrayBuffer(8)
    };
    return window.__offlineSpeakingBridge.transcribeSpeakingAttempt(fakeBlob, {
      embeddedModel: { webPath: './models/test.bin' }
    });
  });
  expect(normalResult).toEqual({ text: 'fixture transcript' });

  const normalPayload = await page.evaluate(() => window.__offlineSttCalls[0]);
  expect(normalPayload.sampleRate).toBe(16000);
  expect(normalPayload.channels).toBe(1);
  expect(normalPayload.pcm16Base64.length).toBeGreaterThan(0);

  const oversizedError = await page.evaluate(async () => {
    window.__offlineAudioSampleCount = (15 * 16000) + 1;
    const fakeBlob = {
      size: 32000,
      type: 'audio/wav',
      arrayBuffer: async () => new ArrayBuffer(8)
    };
    try {
      await window.__offlineSpeakingBridge.transcribeSpeakingAttempt(fakeBlob, {
        embeddedModel: { webPath: './models/test.bin' }
      });
      return '';
    } catch (error) {
      return String(error && error.message || error || '');
    }
  });
  expect(oversizedError).toBe('offline_stt_audio_too_long');
  await expect.poll(async () => page.evaluate(() => window.__offlineSttCalls.length)).toBe(1);
});

test('offline app sync panel signs in, syncs, and disconnects through the real shell wiring', async ({ page }) => {
  await mountOfflineLauncher(page, { enableSync: true });

  const status = page.locator('#ll-offline-sync-status');
  const meta = page.locator('#ll-offline-sync-meta');
  const feedback = page.locator('#ll-offline-sync-feedback');
  const sheet = page.locator('#ll-offline-sync-sheet');

  await expect(page.locator('#ll-offline-sync-panel')).toBeVisible();
  await expect(status).toHaveText('Local progress only');
  await expect(page.locator('#ll-offline-sync-connect')).toBeVisible();
  await expect(page.locator('#ll-offline-sync-now')).toBeHidden();

  await page.locator('#ll-offline-sync-connect').click();
  await expect(sheet).toBeVisible();
  await expect(page.locator('#ll-offline-sync-sheet-title')).toHaveText('Connect to Sync');

  await page.locator('#ll-offline-sync-identifier').fill('learner@example.com');
  await page.locator('#ll-offline-sync-password').fill('secret-password');
  await page.locator('#ll-offline-sync-password-toggle').click();
  await expect(page.locator('#ll-offline-sync-password')).toHaveAttribute('type', 'text');
  await page.locator('#ll-offline-sync-submit').click();

  await expect(sheet).toBeHidden();
  await expect(page.locator('#ll-offline-sync-password')).toHaveValue('');
  await expect(status).toHaveText('Connected as Offline Learner');
  await expect(meta).toHaveText('All caught up');
  await expect(feedback).toHaveText('All caught up');
  await expect(page.locator('#ll-offline-sync-now')).toBeVisible();
  await expect(page.locator('#ll-offline-sync-disconnect')).toBeVisible();

  await page.locator('#ll-offline-sync-now').click();
  await expect(feedback).toHaveText('All caught up');

  const synced = await page.evaluate(() => ({
    requests: window.__offlineSyncRequests,
    calls: window.__offlineSyncCalls,
    categoryIds: window.llToolsFlashcardsData.userStudyState.category_ids
  }));
  expect(synced.requests.map((request) => request.action)).toContain('fixture_login');
  expect(synced.requests.find((request) => request.action === 'fixture_login').payload).toMatchObject({
    identifier: 'learner@example.com',
    device_id: 'fixture-device',
    profile_id: 'fixture-profile'
  });
  expect(synced.calls.length).toBeGreaterThanOrEqual(2);
  expect(synced.calls[0].wordIds).toEqual([101, 102, 103, 104, 105, 201, 202, 203, 204, 205]);
  expect(synced.categoryIds).toEqual([11]);

  await page.locator('#ll-offline-sync-disconnect').click();
  await expect(status).toHaveText('Local progress only');
  await expect(feedback).toHaveText('Disconnected locally');
  await page.locator('#ll-offline-sync-connect').click();
  await expect(page.locator('#ll-offline-sync-password-toggle')).toHaveAccessibleName('Show password');

  const actions = await page.evaluate(() => window.__offlineSyncRequests.map((request) => request.action));
  expect(actions).toContain('fixture_logout');
});

async function stallOfflineAction(page, action, phase, withoutAbort = false) {
  await page.evaluate(({ action, phase, withoutAbort }) => {
    if (withoutAbort) window.AbortController = undefined;
    const originalFetch = window.fetch;
    let stalled = false;
    window.__offlineStall = { hadSignal: false, aborted: false };
    window.fetch = (url, options = {}) => {
      if (stalled || options.body?.get('action') !== action) return originalFetch(url, options);
      stalled = true;
      const state = window.__offlineStall;
      state.hadSignal = !!options.signal;
      options.signal?.addEventListener('abort', () => { state.aborted = true; }, { once: true });
      const response = originalFetch(url, options);
      if (phase === 'headers') {
        return new Promise(resolve => { state.release = () => resolve(response); });
      }
      return response.then(value => ({
        ...value,
        text: () => new Promise(resolve => { state.release = () => value.text().then(resolve); })
      }));
    };
  }, { action, phase, withoutAbort });
}

async function submitOfflineLogin(page) {
  await page.locator('#ll-offline-sync-connect').click();
  await page.locator('#ll-offline-sync-identifier').fill('learner@example.com');
  await page.locator('#ll-offline-sync-password').fill('secret-password');
  await page.locator('#ll-offline-sync-submit').click();
}

for (const phase of ['headers', 'body']) {
  test(`offline sign-in recovers from stalled ${phase} and ignores its late success`, async ({ page }) => {
    await mountOfflineLauncher(page, { enableSync: true, requestTimeoutMs: 250 });
    await stallOfflineAction(page, 'fixture_login', phase, phase === 'body');
    await submitOfflineLogin(page);
    await expect.poll(() => page.evaluate(() => typeof window.__offlineStall.release)).toBe('function');
    await expect(page.locator('#ll-offline-sync-submit')).toBeEnabled();
    await expect(page.locator('#ll-offline-sync-sheet-feedback')).toHaveText('Localized sync deadline');
    expect(await page.evaluate(() => window.LLFlashcards.ProgressTracker.getSyncState().connected)).toBe(false);
    expect(await page.evaluate(() => window.__offlineSyncRequests.length)).toBe(1);
    if (phase === 'headers') expect(await page.evaluate(() => window.__offlineStall.aborted)).toBe(true);

    // Retry is an explicit action; no failed login is automatically replayed.
    await page.locator('#ll-offline-sync-submit').click();
    await expect(page.locator('#ll-offline-sync-status')).toHaveText('Connected as Offline Learner');
    await page.locator('#ll-offline-sync-disconnect').click();
    await expect(page.locator('#ll-offline-sync-status')).toHaveText('Local progress only');
    await page.evaluate(async () => {
      window.__offlineStall.release();
      await new Promise(resolve => setTimeout(resolve, 0));
    });
    await expect(page.locator('#ll-offline-sync-status')).toHaveText('Local progress only');
    expect(await page.evaluate(() => window.__offlineSyncRequests.filter(x => x.action === 'fixture_login').length)).toBe(2);
  });
}

test('closing offline sign-in cancels its request without affecting a reopened sheet', async ({ page }) => {
  await mountOfflineLauncher(page, { enableSync: true });
  await stallOfflineAction(page, 'fixture_login', 'headers');
  await submitOfflineLogin(page);
  await expect.poll(() => page.evaluate(() => typeof window.__offlineStall.release)).toBe('function');
  await page.locator('#ll-offline-sync-cancel').click();
  expect(await page.evaluate(() => window.__offlineStall.aborted)).toBe(true);
  await page.locator('#ll-offline-sync-connect').click();
  await expect(page.locator('#ll-offline-sync-submit')).toBeEnabled();
  await expect(page.locator('#ll-offline-sync-password')).toHaveValue('');
  await page.locator('#ll-offline-sync-password').fill('secret-password');
  await page.evaluate(() => {
    const originalFetch = window.fetch;
    window.fetch = (url, options) => new Promise(resolve => {
      window.__releaseReopenedLogin = () => resolve(originalFetch(url, options));
    });
  });
  await page.locator('#ll-offline-sync-submit').click();
  await expect(page.locator('#ll-offline-sync-submit')).toBeDisabled();
  await page.evaluate(async () => {
    window.__offlineStall.release();
    await new Promise(resolve => setTimeout(resolve, 0));
  });
  await expect(page.locator('#ll-offline-sync-sheet')).toBeVisible();
  await expect(page.locator('#ll-offline-sync-sheet-feedback')).toBeHidden();
  await expect(page.locator('#ll-offline-sync-submit')).toBeDisabled();
  expect(await page.evaluate(() => window.LLFlashcards.ProgressTracker.getSyncState().connected)).toBe(false);
  await page.evaluate(() => { window.__releaseReopenedLogin(); });
  await expect(page.locator('#ll-offline-sync-status')).toHaveText('Connected as Offline Learner');
});

test('offline sync applies the acknowledged selection only once and keeps a newer local choice', async ({page}) => {
  await mountOfflineLauncher(page, {enableSync: true});
  await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    const snapshot = tracker.syncFromServer;
    tracker.syncFromServer = async options => {
      const result = await snapshot(options);
      window.jQuery(document).trigger('lltools:remote-sync-snapshot', [result.data]);
      document.querySelector('[data-ll-offline-category-select][data-cat-id="22"]').click();
      return result;
    };
  });
  await submitOfflineLogin(page);
  await expect(page.locator('#ll-offline-sync-feedback')).toHaveText('All caught up');
  expect(await page.evaluate(() => window.llToolsFlashcardsData.userStudyState.category_ids)).toEqual([11, 22]);
});

test('a stale offline sync completion leaves the disconnected panel alone', async ({page}) => {
  await mountOfflineLauncher(page, {enableSync: true});
  await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.syncFromServer = () => new Promise(resolve => {
      window.finishDisconnectedSync = () => {
        window.jQuery(document).trigger('lltools:offline-sync-state-changed', [tracker.getSyncState()]);
        resolve({stale_context: true});
      };
    });
  });
  await submitOfflineLogin(page);
  await page.waitForFunction(() => !!window.finishDisconnectedSync);
  await page.locator('#ll-offline-sync-disconnect').click();
  await expect(page.locator('#ll-offline-sync-feedback')).toHaveText('Disconnected locally');
  await page.evaluate(() => window.finishDisconnectedSync());
  expect(await page.locator('#ll-offline-sync-feedback').textContent()).toBe('Disconnected locally');
});

test('offline disconnect clears locally while stalled logout cannot clear a new session', async ({ page }) => {
  await mountOfflineLauncher(page, { enableSync: true, requestTimeoutMs: 250 });
  await submitOfflineLogin(page);
  await expect(page.locator('#ll-offline-sync-status')).toHaveText('Connected as Offline Learner');
  await stallOfflineAction(page, 'fixture_logout', 'body');
  await page.locator('#ll-offline-sync-disconnect').click();
  await expect(page.locator('#ll-offline-sync-status')).toHaveText('Local progress only');
  await expect.poll(() => page.evaluate(() => typeof window.__offlineStall.release)).toBe('function');
  await submitOfflineLogin(page);
  await expect(page.locator('#ll-offline-sync-status')).toHaveText('Connected as Offline Learner');
  await expect.poll(() => page.evaluate(() => window.__offlineStall.aborted)).toBe(true);
  await page.evaluate(async () => {
    window.__offlineStall.release();
    await new Promise(resolve => setTimeout(resolve, 0));
  });
  await expect(page.locator('#ll-offline-sync-status')).toHaveText('Connected as Offline Learner');
});

for (const [status, label] of [[401, 'Giriş bilgileri geçersiz.'], [429, 'Çok fazla giriş denemesi.']]) {
  test(`offline app sync panel localizes login failure ${status} and keeps it recoverable`, async ({ page }) => {
    await mountOfflineLauncher(page, {
      enableSync: true,
      loginFailure: status,
      syncMessages: { syncInvalidLoginLabel: 'Giriş bilgileri geçersiz.', syncLoginRateLimitLabel: 'Çok fazla giriş denemesi.' }
    });

    await page.locator('#ll-offline-sync-connect').click();
    await expect(page.locator('#ll-offline-sync-sheet')).toBeVisible();

    await page.locator('#ll-offline-sync-identifier').fill('learner@example.com');
    await page.locator('#ll-offline-sync-password').fill('wrong-password');
    await page.locator('#ll-offline-sync-submit').click();

    await expect(page.locator('#ll-offline-sync-sheet')).toBeVisible();
    await expect(page.locator('#ll-offline-sync-sheet-feedback')).toHaveText(label);
    await expect(page.locator('#ll-offline-sync-submit')).toBeEnabled();
    await expect(page.locator('#ll-offline-sync-status')).toHaveText('Local progress only');
    await expect(page.locator('#ll-offline-sync-now')).toBeHidden();

    const state = await page.evaluate(() => ({
      requests: window.__offlineSyncRequests,
      calls: window.__offlineSyncCalls,
      syncState: window.LLFlashcards.ProgressTracker.getSyncState()
    }));
    expect(state.requests.map((request) => request.action)).toEqual(['fixture_login']);
    expect(state.calls).toHaveLength(0);
    expect(state.syncState.connected).toBe(false);
  });
}

test('offline app sync panel localizes failed sync without dropping local pending progress', async ({ page }) => {
  const failureMessage = 'Eşitleme başarısız oldu. İlerlemen bu cihazda kayıtlı.';
  await mountOfflineLauncher(page, {
    enableSync: true,
    syncFailure: 'failed-result',
    syncMessages: { syncFailedLabel: failureMessage }
  });

  await page.locator('#ll-offline-sync-connect').click();
  await page.locator('#ll-offline-sync-identifier').fill('learner@example.com');
  await page.locator('#ll-offline-sync-password').fill('secret-password');
  await page.locator('#ll-offline-sync-submit').click();

  await expect(page.locator('#ll-offline-sync-sheet')).toBeHidden();
  await expect(page.locator('#ll-offline-sync-status')).toHaveText('Connected as Offline Learner');
  await expect(page.locator('#ll-offline-sync-meta')).toHaveText('2 pending');
  await expect(page.locator('#ll-offline-sync-feedback')).toHaveText(failureMessage);
  await expect(page.locator('#ll-offline-sync-now')).toBeVisible();
  await expect(page.locator('#ll-offline-sync-disconnect')).toBeVisible();

  await page.locator('#ll-offline-sync-now').click();
  await expect(page.locator('#ll-offline-sync-feedback')).toHaveText(failureMessage);

  const state = await page.evaluate(() => ({
    calls: window.__offlineSyncCalls,
    syncState: window.LLFlashcards.ProgressTracker.getSyncState(),
    categoryIds: window.llToolsFlashcardsData.userStudyState.category_ids
  }));
  expect(state.calls.length).toBeGreaterThanOrEqual(2);
  expect(state.calls[0].wordIds).toEqual([101, 102, 103, 104, 105, 201, 202, 203, 204, 205]);
  expect(state.syncState.connected).toBe(true);
  expect(state.syncState.pending).toBe(2);
  expect(state.syncState.auth.last_error).toBe('Server rejected one local progress event.');
  expect(state.categoryIds).toEqual([]);
});

test('offline sync keeps translated capacity and storage warnings separate from request feedback', async ({ page }) => {
  const queueFullLabel = 'Eşitleme kuyruğu dolu.';
  const queueTruncatedLabel = 'Önceki bazı etkinlikler eşitlenemeyecek.';
  const localStorageFailedLabel = 'Son ilerlemen bu cihaza kaydedilemedi.';
  await mountOfflineLauncher(page, {
    enableSync: true,
    syncMessages: { queueFullLabel, queueTruncatedLabel, localStorageFailedLabel }
  });
  const applySyncState = async (state) => page.evaluate((info) => {
    window.jQuery(document).trigger('lltools:offline-sync-state-changed', [info]);
  }, state);

  const warning = page.locator('#ll-offline-queue-warning');
  await expect(warning).toBeHidden();
  await applySyncState({ pending: 2500, queue_at_capacity: true });
  await expect(warning).toHaveText(queueFullLabel);
  await applySyncState({
    pending: 2500,
    queue_at_capacity: true,
    queue_was_truncated: true,
    local_storage_failed: true,
    auth: { last_error: 'request_timeout' }
  });
  await expect(warning).toHaveText(`${localStorageFailedLabel} ${queueFullLabel} ${queueTruncatedLabel}`);
  await expect(page.locator('#ll-offline-sync-feedback')).toHaveText('Localized sync deadline');
  await applySyncState({ pending: 0, queue_was_truncated: true });
  await expect(warning).toHaveText(queueTruncatedLabel);
  await expect(page.locator('#ll-offline-sync-feedback')).toBeHidden();
});

test('empty-queue sync with unreadable storage settles with localized feedback on older shells', async ({ page }) => {
  const storageError = 'Son ilerlemen bu cihaza kaydedilemedi.';
  await mountOfflineLauncher(page, { enableSync: true, syncFailure: 'unreadable-storage',
    syncMessages: { localStorageFailedLabel: storageError }, legacySyncPanel: true });
  await submitOfflineLogin(page);
  await expect(page.locator('#ll-offline-sync-feedback')).toHaveText(storageError);
  await page.locator('#ll-offline-sync-now').click();
  await expect(page.locator('#ll-offline-sync-feedback')).toHaveText(storageError);
});

test('offline app applies remote sync snapshots to launcher state and next recommendation', async ({ page }) => {
  await mountOfflineLauncher(page, { enableSync: true, linkedPrompt: true });

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:remote-sync-snapshot', [{
      state: {
        wordset_id: 777,
        category_ids: [22],
        starred_word_ids: [201],
        star_mode: 'starred',
        fast_transitions: true
      },
      progress_words: {
        101: {
          progress_status: 'studied',
          last_seen_at: '2026-05-29T08:00:00Z'
        },
        201: {
          progress_status: 'mastered',
          last_seen_at: '2026-06-09T10:00:00Z'
        },
        202: {
          progress_status: 'mastered',
          last_seen_at: '2026-06-09T10:01:00Z'
        },
        2203: {
          progress_status: 'studied',
          last_seen_at: '2026-06-09T10:02:00Z'
        }
      },
      category_progress: {
        11: {
          exposure_total: 2,
          last_seen_at: '2026-05-29T08:00:00Z'
        },
        22: {
          exposure_total: 9,
          last_seen_at: '2026-06-09T10:02:00Z'
        }
      },
      next_activity: {
        mode: 'practice',
        category_ids: [22],
        session_word_ids: [201, 202]
      },
      recommendation_queue: [{
        mode: 'learning',
        category_ids: [11],
        session_word_ids: []
      }]
    }]);
  });

  await expect(page.locator('#ll-offline-selection-bar')).toBeVisible();
  await expect(page.locator('#ll-offline-selection-text')).toHaveText('5 words');
  await expect(page.locator('[data-ll-offline-category-select][data-cat-id="22"]')).toBeChecked();
  await expect(page.locator('[data-ll-offline-category-select][data-cat-id="11"]')).not.toBeChecked();

  await page.locator('[data-ll-offline-sort-toggle]').click();
  await page.locator('[data-ll-offline-sort-option="progress-desc"]').click();
  await expect(page.locator('.ll-wordset-card__title')).toHaveText(['Market', 'Animals']);

  const progressWidths = await page.locator('#ll-offline-category-grid .ll-wordset-card').first().evaluate((card) => ({
    mastered: card.querySelector('.ll-wordset-card__progress-segment--mastered')?.style.width || '',
    studied: card.querySelector('.ll-wordset-card__progress-segment--studied')?.style.width || ''
  }));
  expect(progressWidths).toEqual({
    mastered: '40%',
    studied: '20%'
  });

  await expect(page.locator('#ll-offline-next-text .ll-wordset-next-card__line')).toHaveText(['Practice', 'Market']);
  await expect(page.locator('#ll-offline-next-count')).toHaveText('2');
  await expect(page.locator('#ll-offline-next-card')).toBeDisabled();

  await page.locator('#ll-offline-selection-clear').click();
  await expect(page.locator('#ll-offline-selection-bar')).toBeHidden();
  await expect(page.locator('#ll-offline-next-card')).toBeEnabled();
  await expect(page.locator('#ll-offline-next-card')).toHaveAttribute('aria-label', 'Recommended: Practice in Market (2 words).');

  await page.locator('#ll-offline-next-card').click();
  const launch = await page.evaluate(() => ({
    launches: window.__offlineLaunches,
    lastLaunchPlan: window.llToolsFlashcardsData && window.llToolsFlashcardsData.lastLaunchPlan,
    userStudyState: window.llToolsFlashcardsData && window.llToolsFlashcardsData.userStudyState
  }));

  expect(launch.launches).toHaveLength(1);
  expect(launch.launches[0].catNames).toEqual(['Market']);
  expect(launch.launches[0].mode).toBe('practice');
  expect(launch.lastLaunchPlan.category_ids).toEqual([22]);
  expect(launch.lastLaunchPlan.session_word_ids).toEqual([201, 202]);
  expect(launch.userStudyState.starred_word_ids).toEqual([201]);
  expect(launch.userStudyState.star_mode).toBe('starred');
  expect(launch.userStudyState.fast_transitions).toBe(true);
});


test('silent legacy offline packs hide Listen and keep Practice available', async ({ page }) => {
  await mountOfflineLauncher(page, {
    availableModes: ['practice', 'listening'],
    audioByCategory: { Animals: { audio: '  ', prompt_audio: '\t', audio_files: [{ url: ' ' }] } }
  });
  await expect(page.locator('[data-ll-offline-category-mode][data-mode="listening"]')).toHaveCount(0);
  await expect(page.locator('[data-ll-offline-category-mode][data-mode="practice"]')).toHaveCount(2);
  await page.locator('#ll-offline-select-all').click();
  await expect(page.locator('#ll-offline-launch-listening-selected')).toBeHidden();
  await expect(page.locator('#ll-offline-launch-practice-selected')).toBeEnabled();
});

for (const audioFields of [{ audio: './audio/word.mp3' }, { prompt_audio: './audio/prompt.mp3' }, { audio_files: [{ url: './audio/recording.mp3' }] }]) {
  test(`offline Listen uses bundled ${Object.keys(audioFields)[0]} and permits mixed selections`, async ({ page }) => {
    await mountOfflineLauncher(page, {
      availableModes: ['practice', 'listening'],
      audioByCategory: { Market: audioFields }
    });
    await expect(page.locator('[data-ll-offline-category-mode][data-mode="listening"]')).toHaveCount(1);
    await expect(page.locator('[data-ll-offline-category-mode][data-mode="listening"]')).toHaveAttribute('data-cat-id', '22');
    await page.locator('[data-ll-offline-category-select][data-cat-id="11"]').check();
    await expect(page.locator('#ll-offline-launch-listening-selected')).toBeHidden();
    await page.locator('[data-ll-offline-category-select][data-cat-id="22"]').check();
    await expect(page.locator('#ll-offline-launch-listening-selected')).toBeVisible();
    await expect(page.locator('#ll-offline-launch-listening-selected')).toBeEnabled();
    await page.locator('#ll-offline-launch-listening-selected').click();
    expect(await page.evaluate(() => window.__offlineLaunches[0])).toMatchObject({ mode: 'listening', catNames: ['Animals', 'Market'] });
    expect(await page.evaluate(() => window.llToolsFlashcardsData.categories.map((category) => category.listening_supported))).toEqual([false, true]);
  });
}
