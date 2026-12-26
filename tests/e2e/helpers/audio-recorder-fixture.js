const fs = require('fs');
const path = require('path');

const recorderJsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/audio-recorder.js'),
  'utf8'
);

const microphoneOption = `
  <label class="ll-keep-mic">
    <input type="checkbox" autocomplete="off" class="ll-keep-mic-input">
    <span class="ll-keep-mic-label" aria-live="polite">Keep mic on between takes</span>
  </label>
`;

function buildNewWordRecorderMarkup(options = {}) {
  const mainRecorderMarkup = options.mainRecorder ? `
      <div class="ll-recording-main" style="display:flex;">
        <div class="ll-recording-image-container">
          <div class="flashcard-container">
            <img id="ll-current-image" alt="" />
          </div>
          <h2 id="ll-image-title"></h2>
        </div>
        <span class="ll-current-num">1</span>
        <span class="ll-total-num">1</span>
        <div id="ll-recording-prompt"></div>
        <button type="button" id="ll-record-btn">Record</button>
        <button type="button" id="ll-hide-btn">Hide</button>
        <button type="button" id="ll-skip-btn">Skip</button>
        <div id="ll-recording-indicator" style="display:none;">
          <span id="ll-recording-meter" class="ll-recording-meter">
            <span class="ll-recording-meter-bar"></span>
            <span class="ll-recording-meter-bar"></span>
          </span>
          <span id="ll-recording-timer">0:00</span>
        </div>
        ${microphoneOption}
        <div id="ll-playback-controls" style="display:none;">
          <audio id="ll-playback-audio" controls></audio>
          <button type="button" id="ll-redo-btn">Redo</button>
          <button type="button" id="ll-submit-btn">Save</button>
        </div>
        <div id="ll-upload-status"></div>
        <div id="ll-upload-feedback" hidden>
          <span id="ll-upload-feedback-label"></span>
          <span id="ll-upload-feedback-value"></span>
          <div id="ll-upload-progress-bar"><span id="ll-upload-progress-fill"></span></div>
        </div>
      </div>
      <div class="ll-recording-complete" style="display:none;"><span class="ll-completed-count"></span></div>
  ` : '';

  return `
    <style>
      .ll-new-word-overlay:not([hidden]) {
        position: fixed;
        inset: 0;
        display: block;
      }

      .ll-hidden-words-overlay:not([hidden]),
      .ll-recording-review-overlay:not([hidden]) {
        position: fixed;
        inset: 0;
        display: block;
      }

      .ll-new-word-overlay-backdrop {
        position: absolute;
        inset: 0;
      }

      .ll-new-word-panel {
        position: relative;
        z-index: 1;
        width: min(720px, calc(100vw - 80px));
        min-height: 320px;
        margin: 72px auto 0;
        background: #fff;
      }

      .ll-recording-meter {
        display: inline-flex;
        width: 72px;
        height: 18px;
      }

      .ll-recording-meter-bar {
        display: block;
        width: 12px;
        height: 100%;
      }
    </style>

    <button type="button" id="ll-recorder-outside-before">Before recorder</button>
    <div class="ll-recording-interface">
      <div class="ll-recording-header">
        <button type="button" id="ll-new-word-toggle" aria-haspopup="dialog" aria-expanded="false" aria-controls="ll-new-word-panel">New Word</button>
        <button type="button" id="ll-hidden-words-toggle" aria-haspopup="dialog" aria-expanded="false" aria-controls="ll-hidden-words-panel">Hidden</button>
      </div>

      ${mainRecorderMarkup}

      <div class="ll-hidden-words-overlay" id="ll-hidden-words-overlay" hidden>
        <div class="ll-hidden-words-overlay-backdrop" id="ll-hidden-words-backdrop"></div>
        <div class="ll-hidden-words-panel" id="ll-hidden-words-panel" role="dialog" aria-modal="true" aria-labelledby="ll-hidden-words-title" tabindex="-1" hidden>
          <h3 id="ll-hidden-words-title">Hidden words</h3>
          <button type="button" id="ll-hidden-words-close" aria-label="Close hidden words">Close</button>
          <ul id="ll-hidden-words-list"></ul>
          <p id="ll-hidden-words-empty">No hidden words yet.</p>
        </div>
      </div>

      <div class="ll-new-word-overlay" id="ll-new-word-overlay" hidden>
        <div class="ll-new-word-overlay-backdrop"></div>
        <div class="ll-new-word-panel" id="ll-new-word-panel" role="dialog" aria-modal="true" aria-labelledby="ll-new-word-title" tabindex="-1" style="display:none;">
          <div class="ll-new-word-card">
            <div class="ll-new-word-shell">
              <div class="ll-new-word-header">
                <h3 id="ll-new-word-title">Record a New Word</h3>
                <div class="ll-new-word-header-actions">
                  <div id="ll-new-word-auto-status" class="ll-new-word-auto-status" style="display:none;" role="status" aria-live="polite">
                    <span class="ll-new-word-auto-icon" aria-hidden="true">A</span>
                    <span class="ll-new-word-auto-spinner" aria-hidden="true" style="display:none;"></span>
                    <button type="button" id="ll-new-word-auto-cancel" class="ll-btn ll-new-word-auto-cancel">x</button>
                  </div>
                  <button type="button" id="ll-new-word-back" class="ll-btn ll-new-word-close">&times;</button>
                </div>
              </div>

              <div id="ll-new-word-status" class="ll-new-word-status" hidden></div>

              <div class="ll-new-word-layout">
                <div class="ll-new-word-form">
                  <div class="ll-new-word-form-grid">
                    <div id="ll-new-word-category-row" class="ll-new-word-row ll-new-word-row--category">
                      <label for="ll-new-word-category">Category</label>
                      <select id="ll-new-word-category">
                        <option value="uncategorized" selected>Uncategorized</option>
                      </select>
                    </div>

                    <div class="ll-new-word-row ll-new-word-row--toggle ll-new-word-checkbox">
                      <label>
                        <input type="checkbox" id="ll-new-word-create-category" />
                        Create a new category
                      </label>
                    </div>

                    <div class="ll-new-word-create-fields" style="display:none;">
                      <div class="ll-new-word-row">
                        <label for="ll-new-word-category-name">New Category Name</label>
                        <input type="text" id="ll-new-word-category-name" />
                      </div>
                      <div class="ll-new-word-row">
                        <label>Desired Recording Types</label>
                        <div class="ll-new-word-types">
                          <label class="ll-recording-type-option">
                            <input type="checkbox" value="isolation" data-type-name="Isolation" checked />
                            <span class="ll-recording-type-option-label">Isolation</span>
                          </label>
                          <label class="ll-recording-type-option">
                            <input type="checkbox" value="introduction" data-type-name="Introduction" />
                            <span class="ll-recording-type-option-label">Introduction</span>
                          </label>
                        </div>
                      </div>
                    </div>

                    <div class="ll-new-word-row ll-new-word-row--target">
                      <label for="ll-new-word-text-target">Target</label>
                      <input type="text" id="ll-new-word-text-target" />
                    </div>

                    <div class="ll-new-word-row ll-new-word-row--translation">
                      <label for="ll-new-word-text-translation">Translation</label>
                      <input type="text" id="ll-new-word-text-translation" />
                    </div>
                  </div>
                </div>

                <div class="ll-new-word-sidebar">
                  <div class="ll-new-word-recording">
                    <div class="ll-new-word-recording-controls">
                      <button type="button" id="ll-new-word-record-btn" class="ll-btn ll-btn-record"></button>
                      <div id="ll-new-word-recording-indicator" class="ll-recording-indicator" style="display:none;">
                        <span class="ll-recording-dot"></span>
                        <span id="ll-new-word-recording-meter" class="ll-recording-meter" aria-hidden="true">
                          <span class="ll-recording-meter-bar"></span>
                          <span class="ll-recording-meter-bar"></span>
                          <span class="ll-recording-meter-bar"></span>
                          <span class="ll-recording-meter-bar"></span>
                        </span>
                        <span id="ll-new-word-recording-timer">0:00</span>
                      </div>
                    </div>

                    ${microphoneOption}
                    <div id="ll-new-word-recording-type" class="ll-new-word-recording-type" style="display:none;">
                      <span class="ll-new-word-recording-type-dot" aria-hidden="true"></span>
                      <span id="ll-new-word-recording-type-label"></span>
                    </div>

                    <div id="ll-new-word-playback-controls" class="ll-new-word-playback-controls" style="display:none;">
                      <audio id="ll-new-word-playback-audio" controls></audio>
                      <div class="ll-new-word-playback-actions">
                        <button type="button" id="ll-new-word-redo-btn" class="ll-btn ll-btn-secondary">Redo</button>
                        <button type="button" id="ll-new-word-start" class="ll-btn ll-btn-primary">Save</button>
                      </div>
                    </div>
                  </div>

                  <div id="ll-new-word-review-slot" class="ll-new-word-review-slot"></div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <select id="ll-recording-type" hidden aria-hidden="true" tabindex="-1"></select>

      <div class="ll-recording-review-overlay" id="ll-recording-review-overlay" hidden>
        <div class="ll-recording-review-overlay-backdrop"></div>
        <div class="ll-recording-review-shell" role="dialog" aria-modal="true" aria-labelledby="ll-recording-review-title" tabindex="-1">
          <div id="ll-recording-review-slot">
            <div id="ll-recording-review" style="display:none;">
              <h2 id="ll-recording-review-title">Review Processed Audio</h2>
              <div id="ll-review-files-container"></div>
              <button type="button" id="ll-review-redo">Redo</button>
              <button type="button" id="ll-review-submit">Save</button>
              ${microphoneOption}
            </div>
          </div>
        </div>
      </div>
    </div>
    <button type="button" id="ll-recorder-outside-after">After recorder</button>
  `;
}

async function mountNewWordRecorderFixture(page, options = {}) {
  await page.route('https://ll-recorder-fixture.test/**', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('https://ll-recorder-fixture.test/');
  await page.setContent(buildNewWordRecorderMarkup(options));

  await page.evaluate((mountOptions) => {
    document.querySelectorAll('.ll-keep-mic-input').forEach(input => {
      input.defaultChecked = mountOptions.keepMicOn === true;
      if (typeof mountOptions.restoredMicChecked === 'boolean') {
        input.checked = mountOptions.restoredMicChecked;
      }
    });
    window.__llStartupTestState = {
      prepareRequests: 0,
      transcribeRequests: 0,
      updateTextRequests: 0,
      textRevision: 1,
      targetText: '',
      translationText: '',
      uploadRecordingTypes: []
    };

    const makeJsonResponse = (payload) => ({
      ok: true,
      status: 200,
      statusText: 'OK',
      headers: {
        get(name) {
          return String(name || '').toLowerCase() === 'content-type' ? 'application/json' : null;
        }
      },
      async json() {
        return payload;
      },
      async text() {
        return JSON.stringify(payload);
      }
    });

    window.fetch = (url, fetchOptions = {}) => {
      const body = fetchOptions.body;
      const action = body && typeof body.get === 'function' ? String(body.get('action') || '') : '';

      if (action === 'll_get_recording_types_for_category') {
        return Promise.resolve(makeJsonResponse({
          success: true,
          data: {
            recording_types: [
              { slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' },
              { slug: 'introduction', name: 'Introduction', label: 'Introduction', icon: '' }
            ]
          }
        }));
      }

      if (action === 'll_prepare_new_word_recording') {
        window.__llStartupTestState.prepareRequests += 1;
        const targetText = String(body.get('word_text_target') || '').trim();
        const translationText = String(body.get('word_text_translation') || '').trim();
        const categoryName = String(body.get('new_category_name') || 'Uncategorized').trim() || 'Uncategorized';
        const selectedTypes = body.getAll('new_category_types[]');
        const recordingTypes = selectedTypes.length ? selectedTypes : ['isolation'];
        window.__llStartupTestState.targetText = targetText || 'Placeholder';
        window.__llStartupTestState.translationText = translationText;

        return Promise.resolve(makeJsonResponse({
          success: true,
          data: {
            word: {
              id: 0,
              title: targetText || 'Placeholder',
              image_url: '',
              category_name: categoryName,
              category_slug: 'debug-category',
              word_id: 501,
              word_title: targetText || 'Placeholder',
              word_text_target: targetText || 'Placeholder',
              word_translation: translationText,
              text_revision: 'revision-' + window.__llStartupTestState.textRevision,
              use_word_display: true,
              missing_types: recordingTypes,
              existing_types: [],
              prompt_types: recordingTypes,
              my_existing_types: [],
              is_text_only: true
            },
            recording_types: recordingTypes.map((slug) => ({
              slug,
              name: slug === 'introduction' ? 'Introduction' : 'Isolation',
              label: slug === 'introduction' ? 'Introduction' : 'Isolation',
              icon: ''
            })),
            category: {
              slug: 'debug-category',
              name: categoryName,
              term_id: 91
            }
          }
        }));
      }

      if (action === 'll_update_new_word_text') {
        window.__llStartupTestState.updateTextRequests += 1;
        window.__llStartupTestState.textRevision += 1;
        window.__llStartupTestState.targetText = String(body.get('word_text_target') || '') || window.__llStartupTestState.targetText;
        window.__llStartupTestState.translationText = String(body.get('word_text_translation') || '');
        return Promise.resolve(makeJsonResponse({
          success: true,
          data: {
            word_id: 501,
            post_title: window.__llStartupTestState.targetText,
            word_text_target: window.__llStartupTestState.targetText,
            word_translation: window.__llStartupTestState.translationText,
            store_in_title: true,
            text_revision: 'revision-' + window.__llStartupTestState.textRevision
          }
        }));
      }

      if (action === 'll_transcribe_recording') {
        window.__llStartupTestState.transcribeRequests += 1;
        return new Promise((resolve) => {
          setTimeout(() => {
            resolve(makeJsonResponse({
              success: true,
              data: mountOptions.transcribeData || {
                transcript: 'auto transcript',
                translation: 'auto translation'
              }
            }));
          }, mountOptions.transcribeDelayMs || 0);
        });
      }

      return Promise.resolve(makeJsonResponse({ success: true, data: {} }));
    };

    class FakeXMLHttpRequest {
      constructor() {
        this.status = 0;
        this.statusText = '';
        this.responseText = '';
        this.responseType = '';
        this.listeners = {};
        this.uploadListeners = {};
        this.upload = {
          addEventListener: (name, listener) => {
            this.uploadListeners[name] = listener;
          }
        };
      }

      open() {}

      addEventListener(name, listener) {
        this.listeners[name] = listener;
      }

      getResponseHeader(name) {
        return String(name || '').toLowerCase() === 'content-type' ? 'application/json' : null;
      }

      send(body) {
        const action = body && typeof body.get === 'function' ? String(body.get('action') || '') : '';
        if (action !== 'll_upload_recording') {
          this.status = 400;
          this.statusText = 'Bad Request';
          this.responseText = JSON.stringify({ success: false, data: 'Unexpected XHR action' });
        } else {
          const recordingType = String(body.get('recording_type') || '');
          window.__llStartupTestState.uploadRecordingTypes.push(recordingType);
          this.status = 200;
          this.statusText = 'OK';
          this.responseText = JSON.stringify({
            success: true,
            data: {
              audio_post_id: 801,
              word_id: Number(body.get('word_id')) || 501,
              recording_type: recordingType,
              remaining_types: Array.isArray(mountOptions.remainingTypesAfterUpload)
                ? mountOptions.remainingTypesAfterUpload
                : []
            }
          });
        }

        window.setTimeout(() => {
          if (typeof this.uploadListeners.progress === 'function') {
            this.uploadListeners.progress({
              loaded: 1,
              total: 1,
              lengthComputable: true
            });
          }
          if (typeof this.listeners.load === 'function') {
            this.listeners.load();
          }
        }, 0);
      }
    }

    Object.defineProperty(window, 'XMLHttpRequest', {
      value: FakeXMLHttpRequest,
      configurable: true
    });

    window.ll_recorder_data = {
      ajax_url: '/wp-admin/admin-ajax.php',
      nonce: 'test-nonce',
      images: mountOptions.mainRecorder ? [{
        id: 701,
        title: 'Recorder dialog fixture',
        word_id: 701,
        word_title: 'Recorder dialog fixture',
        word_translation: 'Fixture translation',
        category_name: 'Fixture category',
        category_slug: 'fixture-category',
        is_text_only: true,
        use_word_display: true,
        missing_types: ['isolation'],
        existing_types: [],
        prompt_types: ['isolation'],
        my_existing_types: []
      }] : [],
      available_categories: { uncategorized: 'Uncategorized' },
      view: mountOptions.mainRecorder ? 'category' : 'overview',
      language: '',
      wordset: '',
      wordset_ids: [],
      sort_locale: 'en_US',
      hide_name: false,
      hide_recorder_text: false,
      recording_types: [
        { slug: 'isolation', name: 'Isolation', label: 'Isolation', icon: '' },
        { slug: 'introduction', name: 'Introduction', label: 'Introduction', icon: '' }
      ],
      recording_type_order: Array.isArray(mountOptions.recordingTypeOrder)
        ? mountOptions.recordingTypeOrder
        : ['isolation', 'introduction'],
      recording_type_icons: { default: '' },
      allow_new_words: true,
      assembly_enabled: true,
      deepl_enabled: false,
      user_display_name: 'Recorder Tester',
      require_all_types: true,
      initial_category: '',
      include_types: '',
      exclude_types: '',
      auto_process_recordings: mountOptions.autoProcessRecordings === true,
      category_queue: {
        category: '',
        page: 1,
        per_page: 1,
        has_more: false
      },
      category_overview: { enabled: false },
      stop_delay_ms: mountOptions.stopDelayMs || 0,
      transcribe_poll_attempts: 2,
      transcribe_poll_interval_ms: 10,
      current_user_id: 10,
      hidden_words: [],
      hidden_count: 0,
      i18n: {
        keep_mic_on: 'Keep mic on between takes',
        mic_ready: 'Mic on between takes',
        mic_interrupted: 'Microphone disconnected. Try recording again.',
        category: 'Category:',
        uncategorized: 'Uncategorized',
        transcribing: 'Transcribing...',
        uploading: 'Uploading...',
        saved_next_type: 'Saved. Next type selected.',
        new_word_prepare_failed: 'Failed to prepare new word',
        new_word_update_text_failed: 'Failed to update word text'
      }
    };
  }, options);

  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/audio-loudness.js') });
  await page.addScriptTag({ content: recorderJsSource });
  await page.evaluate(() => {
    document.dispatchEvent(new Event('DOMContentLoaded', { bubbles: true }));
  });
}

module.exports = {
  microphoneOption,
  mountNewWordRecorderFixture
};
