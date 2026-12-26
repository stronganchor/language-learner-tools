const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const modalCssSource = fs.readFileSync(
  path.resolve(__dirname, '../../../css/vocab-lesson-word-options-modal.css'),
  'utf8'
);
const adminCssSource = fs.readFileSync(
  path.resolve(__dirname, '../../../css/word-option-rules-admin.css'),
  'utf8'
);
const adminJsSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/word-option-rules-admin.js'),
  'utf8'
);

test('pair search keeps the current results when an older response arrives after a new query or clear', async ({ page }) => {
  await page.setContent(`<form class="ll-tools-word-options-form">
    <input name="wordset_id" value="1"><input name="category_id" value="2">
    <div data-ll-pair-candidate-field><input type="search" data-ll-pair-candidate-search data-target="pair">
      <select id="pair"><option value="">Select a word</option><option value="1">Initial</option></select></div>
  </form>`);
  await page.evaluate(() => {
    window.llWordOptionRulesI18n = { ajaxUrl: '/ajax', candidateNonce: 'nonce' };
    window.searchResolvers = {};
    window.fetch = async (_url, options) => ({ ok: true, json: () => new Promise(resolve => {
      const term = options.body.get('search');
      window.searchResolvers[term] = () => resolve({ success: true, data: { candidates: [{ id: 2, label: term }] } });
    }) });
  });
  await page.addScriptTag({ content: adminJsSource });
  const input = page.getByRole('searchbox');
  const options = page.locator('#pair option');
  async function search(term) {
    await input.fill(term);
    await expect.poll(() => page.evaluate(term => typeof window.searchResolvers[term], term)).toBe('function');
  }
  await search('older');
  await search('newer');
  await page.evaluate(() => window.searchResolvers.newer());
  await expect(options.last()).toHaveText('newer');
  await page.evaluate(() => window.searchResolvers.older());
  expect(await options.last().textContent()).toBe('newer');
  await search('last');
  await input.fill('');
  await expect(options.last()).toHaveText('Initial');
  await page.evaluate(() => window.searchResolvers.last());
  expect(await options.last().textContent()).toBe('Initial');
});

function buildGroupHeaderCells(labels) {
  return labels.map((label, index) => (
    `<th scope="col" data-group-id="g${index}"><span class="ll-tools-word-options-group-header" data-group-header="g${index}">${label}</span></th>`
  )).join('');
}

function buildGroupEditorRows(labels) {
  return labels.map((label, index) => (
    `<div class="ll-tools-word-options-group-row" data-group-id="g${index}">
      <input type="text" class="ll-tools-word-options-group-input" name="group_names[g${index}]" value="${label}" data-group-name-input>
      <button type="button" class="button button-secondary ll-tools-button" data-group-remove>Remove</button>
    </div>`
  )).join('');
}

function buildGroupRowCells(labels, checkedIndex, wordId) {
  return labels.map((label, index) => (
    `<td class="ll-tools-word-options-group-cell" data-group-id="g${index}" data-group-label="${label}">
      <label class="ll-tools-word-options-group-check">
        <span class="ll-tools-word-options-group-cell-label" data-group-cell-label>${label}</span>
        <input type="checkbox" name="group_members[g${index}][]" value="${wordId}"${index === checkedIndex ? ' checked' : ''} aria-label="Assign to group ${index + 1}">
      </label>
    </td>`
  )).join('');
}

function buildWordRows(labels, rowCount) {
  return Array.from({ length: rowCount }, (_, index) => {
    const wordId = 11 + index;
    const label = index % 2 === 0 ? `Boarding pass ${index + 1}` : `Passport control ${index + 1}`;

    return `
      <tr data-word-id="${wordId}">
        <td class="ll-tools-word-options-media"><span class="ll-tools-word-options-thumb-placeholder">No image</span></td>
        <td class="ll-tools-word-options-media"><span class="ll-tools-word-options-audio-missing">No audio</span></td>
        <td class="ll-tools-word-options-word">
          <span class="ll-tools-word-options-word-title">${label}</span>
          <span class="ll-tools-word-options-word-id">#${wordId}</span>
        </td>
        ${buildGroupRowCells(labels, index % labels.length, wordId)}
      </tr>
    `;
  }).join('');
}

function buildIframeDoc({ rowCount = 2, includeNotices = false, groupLabels = null } = {}) {
  const labels = Array.isArray(groupLabels) && groupLabels.length
    ? groupLabels
    : [
      '01 Core travel words',
      '02 Airport help',
      '03 Tickets',
      '04 Hotel',
      '05 Transit',
      '06 Problems',
      '07 Questions'
    ];

  const notices = includeNotices
    ? `
      <div class="notice notice-error ll-external-plugin-notice">
        <p>Your Astra Pro license isn't active</p>
      </div>
      <div class="notice notice-success ll-tools-word-options-notice">
        <p>Word option rules saved.</p>
      </div>
    `
    : '';

  return `<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
      html, body, #wpwrap, #wpcontent, #wpbody, #wpbody-content {
        margin: 0;
        min-height: 100%;
        padding: 0;
      }

      *, *::before, *::after {
        box-sizing: border-box;
      }

      ${adminCssSource}
    </style>
  </head>
  <body class="ll-tools-word-options-iframe">
    <div id="wpwrap">
      <div id="wpcontent">
        <div id="wpbody">
          <div id="wpbody-content">
            ${notices}
            <div class="wrap ll-tools-word-options ll-tools-word-options--iframe">
              <div class="ll-tools-word-options-hero">
                <div class="ll-tools-word-options-hero__eyebrow">Lesson word options</div>
                <h1>Travel Words</h1>
                <p class="description">Fine-tune which lesson words stay together as distractors and which pairs must stay apart.</p>
                <div class="ll-tools-word-options-context">
                  <span class="ll-tools-word-options-context-chip">Beginner Set</span>
                  <span class="ll-tools-word-options-context-chip">Travel</span>
                </div>
              </div>

              <form class="ll-tools-word-options-form">
                <h2>Groups of words that go together</h2>
                <p class="description">Use the same label for words that should be used together for wrong answers.</p>

                <div class="ll-tools-word-options-group-editor">
                  <h3>Group names</h3>
                  <div class="ll-tools-word-options-group-list" data-ll-group-list data-next-index="${labels.length}">
                    ${buildGroupEditorRows(labels)}
                  </div>
                  <button type="button" class="button button-secondary ll-tools-button ll-tools-word-options-add-group" data-group-add>Add group</button>
                </div>

                <div class="ll-tools-word-options-table-wrap ll-tools-word-options-table-wrap--groups">
                  <table class="widefat striped ll-tools-word-options-table" data-ll-group-table>
                    <thead>
                      <tr>
                        <th scope="col">Image</th>
                        <th scope="col">Audio</th>
                        <th scope="col">Word</th>
                        ${buildGroupHeaderCells(labels)}
                      </tr>
                    </thead>
                    <tbody>${buildWordRows(labels, rowCount)}</tbody>
                  </table>
                </div>

                <div class="ll-tools-word-options-actions">
                  <span class="ll-tools-word-options-save-status" data-ll-word-options-save-status data-state="idle" role="status" aria-live="polite" hidden>
                    <span class="ll-tools-word-options-save-status-icon" aria-hidden="true"></span>
                    <span class="ll-tools-word-options-save-status-message" data-ll-word-options-save-status-message hidden></span>
                  </span>
                </div>

                <h2>Blocked Pairs</h2>
                <p class="description">Blocked pairs will never appear as wrong answers for each other.</p>

                <div class="ll-tools-word-options-pair-add">
                  <div class="ll-tools-word-options-field">
                    <label for="ll-word-option-pair-a">Word A</label>
                    <select id="ll-word-option-pair-a" name="pair_a">
                      <option value="">Select a word</option>
                      <option value="11">Boarding pass</option>
                    </select>
                  </div>
                  <div class="ll-tools-word-options-field">
                    <label for="ll-word-option-pair-b">Word B</label>
                    <select id="ll-word-option-pair-b" name="pair_b">
                      <option value="">Select a word</option>
                      <option value="12">Passport control</option>
                    </select>
                  </div>
                  <button type="submit" class="button button-secondary ll-tools-button">Add pair</button>
                </div>

                <div class="ll-tools-word-options-table-wrap ll-tools-word-options-table-wrap--pairs">
                  <table class="widefat striped ll-tools-word-options-table ll-tools-word-options-pair-table">
                    <thead>
                      <tr>
                        <th scope="col">Remove</th>
                        <th scope="col">Pair</th>
                        <th scope="col">Reason</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr>
                        <td><span class="ll-tools-word-options-locked">Locked</span></td>
                        <td>Boarding pass / Passport control</td>
                        <td>
                          <div class="ll-tools-word-options-reasons">
                            <span class="ll-tools-word-options-reason">Same title</span>
                            <span class="ll-tools-word-options-reason">Same translation</span>
                          </div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  <script>
    window.ajaxurl = '/fake-admin-ajax.php';
    window.llWordOptionRulesI18n = {
      ajaxUrl: '/fake-admin-ajax.php',
      autosaveSaving: 'Saving word options...',
      autosaveSaved: 'Word options saved.',
      autosaveError: 'Unable to save word options.',
      autosaveRetry: 'Retry'
    };
  </script>
  <script>
    ${adminJsSource}
  </script>
</body>
</html>`;
}

test('word options popup keeps portrait mobile controls inside the viewport', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.setContent(`
    <!doctype html>
    <html lang="en">
      <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <style>
          html, body {
            height: 100%;
            margin: 0;
            padding: 0;
          }

          *, *::before, *::after {
            box-sizing: border-box;
          }

          ${modalCssSource}
        </style>
      </head>
      <body>
        <div class="ll-vocab-lesson-word-options-modal">
          <button type="button" class="ll-vocab-lesson-word-options-modal__backdrop" aria-label="Close"></button>
          <div class="ll-vocab-lesson-word-options-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ll-vocab-lesson-word-options-title">
            <div class="ll-vocab-lesson-word-options-modal__header">
              <div class="ll-vocab-lesson-word-options-modal__title-wrap">
                <h2 class="ll-vocab-lesson-word-options-modal__title" id="ll-vocab-lesson-word-options-title">Word options</h2>
                <div class="ll-vocab-lesson-word-options-modal__meta">
                  <span class="ll-vocab-lesson-word-options-modal__meta-chip">Travel</span>
                  <span class="ll-vocab-lesson-word-options-modal__meta-chip">Beginner Set</span>
                </div>
              </div>
              <button type="button" class="ll-vocab-lesson-word-options-modal__close" aria-label="Close">x</button>
            </div>
            <div class="ll-vocab-lesson-word-options-modal__frame-shell">
              <iframe id="ll-mobile-word-options-frame" class="ll-vocab-lesson-word-options-modal__frame" title="Lesson word option rules"></iframe>
            </div>
          </div>
        </div>
      </body>
    </html>
  `);

  const iframe = page.locator('#ll-mobile-word-options-frame');
  await iframe.evaluate((node, srcdoc) => {
    node.setAttribute('srcdoc', srcdoc);
  }, buildIframeDoc({ rowCount: 2 }));

  await page.waitForFunction(() => {
    const frame = document.querySelector('#ll-mobile-word-options-frame');
    return !!(frame && frame.contentDocument && frame.contentDocument.querySelector('.ll-tools-word-options-form'));
  });

  const iframeHandle = await iframe.elementHandle();
  const frame = await iframeHandle.contentFrame();

  await expect(frame.locator('.ll-tools-word-options-form')).toBeVisible();

  const dialogMetrics = await page.locator('.ll-vocab-lesson-word-options-modal__dialog').evaluate((node) => {
    const rect = node.getBoundingClientRect();
    return {
      left: rect.left,
      right: rect.right,
      top: rect.top,
      bottom: rect.bottom,
      viewportWidth: window.innerWidth,
      viewportHeight: window.innerHeight
    };
  });

  expect(dialogMetrics.left).toBeGreaterThanOrEqual(0);
  expect(dialogMetrics.top).toBeGreaterThanOrEqual(0);
  expect(dialogMetrics.right).toBeLessThanOrEqual(dialogMetrics.viewportWidth + 1);
  expect(dialogMetrics.bottom).toBeLessThanOrEqual(dialogMetrics.viewportHeight + 1);

  const frameMetrics = await frame.evaluate(() => {
    const root = document.documentElement;
    const body = document.body;
    const wrap = document.querySelector('.wrap.ll-tools-word-options--iframe');
    const groupsWrap = document.querySelector('.ll-tools-word-options-table-wrap--groups');
    const groupRow = document.querySelector('.ll-tools-word-options-group-row');
    const pairAdd = document.querySelector('.ll-tools-word-options-pair-add');
    const firstGroupCell = document.querySelector('.ll-tools-word-options-group-cell');
    const firstGroupCellLabel = firstGroupCell ? firstGroupCell.querySelector('[data-group-cell-label]') : null;
    const measuredElements = [
      '.ll-tools-word-options-group-input',
      '.ll-tools-word-options-add-group',
      '#ll-word-option-pair-a',
      '#ll-word-option-pair-b',
      '.ll-tools-word-options-pair-add .ll-tools-button',
      '.ll-tools-word-options-actions .ll-tools-button'
    ];
    const maxOffscreenRight = measuredElements.reduce((maxRight, selector) => {
      const node = document.querySelector(selector);
      if (!node) {
        return maxRight;
      }
      const rect = node.getBoundingClientRect();
      return Math.max(maxRight, rect.right - root.clientWidth);
    }, 0);

    return {
      rootClientWidth: root.clientWidth,
      rootScrollWidth: root.scrollWidth,
      bodyClientWidth: body.clientWidth,
      bodyScrollWidth: body.scrollWidth,
      wrapClientWidth: wrap ? wrap.clientWidth : 0,
      wrapScrollWidth: wrap ? wrap.scrollWidth : 0,
      groupsWrapClientWidth: groupsWrap ? groupsWrap.clientWidth : 0,
      groupsWrapScrollWidth: groupsWrap ? groupsWrap.scrollWidth : 0,
      groupRowDirection: groupRow ? window.getComputedStyle(groupRow).flexDirection : '',
      pairAddDirection: pairAdd ? window.getComputedStyle(pairAdd).flexDirection : '',
      firstGroupCellLabelDisplay: firstGroupCellLabel ? window.getComputedStyle(firstGroupCellLabel).display : '',
      firstGroupCellLabelText: firstGroupCellLabel ? firstGroupCellLabel.textContent.trim() : '',
      maxOffscreenRight
    };
  });

  expect(frameMetrics.rootScrollWidth).toBeLessThanOrEqual(frameMetrics.rootClientWidth + 1);
  expect(frameMetrics.bodyScrollWidth).toBeLessThanOrEqual(frameMetrics.bodyClientWidth + 1);
  expect(frameMetrics.wrapScrollWidth).toBeLessThanOrEqual(frameMetrics.wrapClientWidth + 1);
  expect(frameMetrics.groupsWrapScrollWidth).toBeLessThanOrEqual(frameMetrics.groupsWrapClientWidth + 1);
  expect(frameMetrics.groupRowDirection).toBe('column');
  expect(frameMetrics.pairAddDirection).toBe('column');
  expect(frameMetrics.firstGroupCellLabelDisplay).not.toBe('none');
  expect(frameMetrics.firstGroupCellLabelText).toBe('01 Core travel words');
  expect(frameMetrics.maxOffscreenRight).toBeLessThanOrEqual(1);
});

test('word options iframe hides external dashboard notices', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.setContent(`
    <!doctype html>
    <html lang="en">
      <body style="margin:0">
        <iframe id="ll-word-options-notice-frame" style="width:1280px;height:900px;border:0"></iframe>
      </body>
    </html>
  `);

  const iframe = page.locator('#ll-word-options-notice-frame');
  await iframe.evaluate((node, srcdoc) => {
    node.setAttribute('srcdoc', srcdoc);
  }, buildIframeDoc({ rowCount: 2, includeNotices: true }));

  await page.waitForFunction(() => {
    const frame = document.querySelector('#ll-word-options-notice-frame');
    return !!(frame && frame.contentDocument && frame.contentDocument.querySelector('.ll-external-plugin-notice'));
  });

  const iframeHandle = await iframe.elementHandle();
  const frame = await iframeHandle.contentFrame();

  await expect(frame.locator('.ll-external-plugin-notice')).toBeHidden();
  await expect(frame.locator('.ll-tools-word-options-notice')).toBeVisible();
});

test('word options popup retains a failed autosave scope until explicit retry', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.setContent(`
    <!doctype html>
    <html lang="en">
      <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <style>
          html, body {
            height: 100%;
            margin: 0;
            padding: 0;
          }

          *, *::before, *::after {
            box-sizing: border-box;
          }

          ${modalCssSource}
        </style>
      </head>
      <body>
        <div class="ll-vocab-lesson-word-options-modal">
          <button type="button" class="ll-vocab-lesson-word-options-modal__backdrop" aria-label="Close"></button>
          <div class="ll-vocab-lesson-word-options-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ll-vocab-lesson-word-options-title">
            <div class="ll-vocab-lesson-word-options-modal__header">
              <div class="ll-vocab-lesson-word-options-modal__title-wrap">
                <h2 class="ll-vocab-lesson-word-options-modal__title" id="ll-vocab-lesson-word-options-title">Word options</h2>
                <div class="ll-vocab-lesson-word-options-modal__meta">
                  <span class="ll-vocab-lesson-word-options-modal__meta-chip">Travel</span>
                  <span class="ll-vocab-lesson-word-options-modal__meta-chip">Beginner Set</span>
                </div>
              </div>
              <button type="button" class="ll-vocab-lesson-word-options-modal__close" aria-label="Close">x</button>
            </div>
            <div class="ll-vocab-lesson-word-options-modal__frame-shell">
              <iframe id="ll-autosave-word-options-frame" class="ll-vocab-lesson-word-options-modal__frame" title="Lesson word option rules"></iframe>
            </div>
          </div>
        </div>
      </body>
    </html>
  `);

  const iframe = page.locator('#ll-autosave-word-options-frame');
  await iframe.evaluate((node, srcdoc) => {
    node.setAttribute('srcdoc', srcdoc);
  }, buildIframeDoc({ rowCount: 2 }));

  await page.waitForFunction(() => {
    const frame = document.querySelector('#ll-autosave-word-options-frame');
    return !!(frame && frame.contentDocument && frame.contentDocument.querySelector('.ll-tools-word-options-form'));
  });

  const iframeHandle = await iframe.elementHandle();
  const frame = await iframeHandle.contentFrame();

  await frame.evaluate(() => {
    window.__llAutosaveCalls = [];
    window.__llResolveFirstAutosave = null;
    window.fetch = function (url, options) {
      const entries = options && options.body && typeof options.body.entries === 'function'
        ? Array.from(options.body.entries()).reduce((acc, [key, value]) => {
            if (!acc[key]) {
              acc[key] = [];
            }
            acc[key].push(String(value));
            return acc;
          }, {})
        : {};

      window.__llAutosaveCalls.push({
        url: String(url || ''),
        entries
      });

      const shouldFail = window.__llAutosaveCalls.length === 1;
      const response = {
          ok: !shouldFail,
          json: function () {
            return Promise.resolve({
              success: !shouldFail,
              data: {
                message: shouldFail ? 'Unable to save word options.' : 'Word options saved.'
              }
            });
          }
        };
      if (!shouldFail) {
        return Promise.resolve(response);
      }
      return new Promise((resolve) => {
        window.__llResolveFirstAutosave = () => resolve(response);
      });
    };
  });

  await expect(frame.locator('.ll-tools-word-options-actions .ll-tools-button')).toHaveCount(0);

  await frame.locator('tr[data-word-id="11"] td[data-group-id="g1"] input[type="checkbox"]').check();

  await expect.poll(async () => (
    frame.evaluate(() => window.__llAutosaveCalls.length)
  )).toBe(1);

  const autosavePayload = await frame.evaluate(() => window.__llAutosaveCalls[0] || null);

  expect(autosavePayload).not.toBeNull();
  expect(autosavePayload.url).toContain('/fake-admin-ajax.php');
  expect(autosavePayload.entries.action).toContain('ll_tools_save_word_option_rules_async');
  expect(autosavePayload.entries.ll_mutation_scope).toContain('groups');
  expect(autosavePayload.entries['group_members[g1][]']).toContain('11');

  await frame.evaluate(() => {
    const input = document.createElement('input');
    input.type = 'checkbox';
    input.name = 'pair_recording_types[11:12][]';
    input.value = 'question';
    input.setAttribute('data-test-pair-autosave', '1');
    document.querySelector('.ll-tools-word-options-form').appendChild(input);
  });
  await frame.locator('[data-test-pair-autosave]').check();
  expect(await frame.evaluate(() => !window.dispatchEvent(new Event('beforeunload', { cancelable: true })))).toBe(true);
  await frame.evaluate(() => window.__llResolveFirstAutosave());
  await expect.poll(async () => (
    frame.evaluate(() => window.__llAutosaveCalls.length)
  )).toBe(2);
  const pairPayload = await frame.evaluate(() => window.__llAutosaveCalls[1] || null);
  expect(pairPayload.entries.ll_mutation_scope).toContain('pairs');
  await expect(frame.locator('[data-ll-word-options-save-status]')).toHaveAttribute('data-state', 'error');
  await expect(frame.locator('.ll-tools-word-options-save-retry')).toHaveText('Retry');
  expect(await frame.evaluate(() => !window.dispatchEvent(new Event('beforeunload', { cancelable: true })))).toBe(true);

  await frame.locator('.ll-tools-word-options-save-retry').click();
  await expect.poll(async () => (
    frame.evaluate(() => window.__llAutosaveCalls.length)
  )).toBe(3);
  await expect(frame.locator('[data-ll-word-options-save-status]')).toHaveAttribute('data-state', 'saved');
  const retryPayload = await frame.evaluate(() => window.__llAutosaveCalls[2] || null);
  expect(retryPayload.entries.ll_mutation_scope).toContain('groups');
  expect(retryPayload.entries['group_members[g1][]']).toContain('11');
  expect(await frame.evaluate(() => !window.dispatchEvent(new Event('beforeunload', { cancelable: true })))).toBe(false);
});

test('word options popup condenses overflowing group tables into labeled checkbox rows', async ({ page }) => {
  const manyGroupLabels = [
    'kutu',
    'sandalye',
    'canta',
    'yesil/mavi',
    'sari',
    'kirmizi',
    'metal esya',
    'ahsap esya',
    'deri esya',
    'renkli nesne',
    'ev esyasi',
    'okul esyasi',
    'ofis esyasi',
    'dis mekan',
    'ic mekan',
    'agir nesne',
    'hafif nesne',
    'gunluk kullanim'
  ];

  await page.setViewportSize({ width: 1280, height: 900 });
  await page.setContent(`
    <!doctype html>
    <html lang="en">
      <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <style>
          html, body {
            height: 100%;
            margin: 0;
            padding: 0;
          }

          *, *::before, *::after {
            box-sizing: border-box;
          }

          ${modalCssSource}
        </style>
      </head>
      <body>
        <div class="ll-vocab-lesson-word-options-modal">
          <button type="button" class="ll-vocab-lesson-word-options-modal__backdrop" aria-label="Close"></button>
          <div class="ll-vocab-lesson-word-options-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ll-vocab-lesson-word-options-title">
            <div class="ll-vocab-lesson-word-options-modal__header">
              <div class="ll-vocab-lesson-word-options-modal__title-wrap">
                <h2 class="ll-vocab-lesson-word-options-modal__title" id="ll-vocab-lesson-word-options-title">Word options</h2>
                <div class="ll-vocab-lesson-word-options-modal__meta">
                  <span class="ll-vocab-lesson-word-options-modal__meta-chip">Travel</span>
                  <span class="ll-vocab-lesson-word-options-modal__meta-chip">Beginner Set</span>
                </div>
              </div>
              <button type="button" class="ll-vocab-lesson-word-options-modal__close" aria-label="Close">x</button>
            </div>
            <div class="ll-vocab-lesson-word-options-modal__frame-shell">
              <iframe id="ll-condensed-word-options-frame" class="ll-vocab-lesson-word-options-modal__frame" title="Lesson word option rules"></iframe>
            </div>
          </div>
        </div>
      </body>
    </html>
  `);

  const iframe = page.locator('#ll-condensed-word-options-frame');
  await iframe.evaluate((node, srcdoc) => {
    node.setAttribute('srcdoc', srcdoc);
  }, buildIframeDoc({ rowCount: 4, groupLabels: manyGroupLabels }));

  await page.waitForFunction(() => {
    const frame = document.querySelector('#ll-condensed-word-options-frame');
    return !!(frame && frame.contentDocument && frame.contentDocument.querySelector('.ll-tools-word-options-form'));
  });

  const iframeHandle = await iframe.elementHandle();
  const frame = await iframeHandle.contentFrame();

  await expect.poll(async () => (
    frame.locator('.ll-tools-word-options-table-wrap--groups').evaluate((node) => node.classList.contains('is-condensed'))
  )).toBe(true);

  const condensedMetrics = await frame.evaluate(() => {
    const groupsWrap = document.querySelector('.ll-tools-word-options-table-wrap--groups');
    const firstRow = document.querySelector('tr[data-word-id="11"]');
    const wordCell = firstRow ? firstRow.querySelector('.ll-tools-word-options-word') : null;
    const firstGroupCell = firstRow ? firstRow.querySelector('.ll-tools-word-options-group-cell') : null;
    const groupLabel = firstGroupCell ? firstGroupCell.querySelector('[data-group-cell-label]') : null;
    const stickyHeader = document.querySelector('.ll-tools-word-options-table--cloned-head');
    const groupsWrapRect = groupsWrap ? groupsWrap.getBoundingClientRect() : null;
    const wordRect = wordCell ? wordCell.getBoundingClientRect() : null;
    const groupRect = firstGroupCell ? firstGroupCell.getBoundingClientRect() : null;

    return {
      layout: groupsWrap ? groupsWrap.getAttribute('data-layout') : '',
      groupsWrapClientWidth: groupsWrap ? groupsWrap.clientWidth : 0,
      groupsWrapScrollWidth: groupsWrap ? groupsWrap.scrollWidth : 0,
      rowDisplay: firstRow ? window.getComputedStyle(firstRow).display : '',
      rowColumns: firstRow ? window.getComputedStyle(firstRow).gridTemplateColumns : '',
      groupLabelDisplay: groupLabel ? window.getComputedStyle(groupLabel).display : '',
      groupLabelText: groupLabel ? groupLabel.textContent.trim() : '',
      hasStickyHeader: !!stickyHeader,
      wordLeft: wordRect ? wordRect.left : 0,
      groupLeft: groupRect ? groupRect.left : 0,
      groupRight: groupRect ? groupRect.right : 0,
      wrapRight: groupsWrapRect ? groupsWrapRect.right : 0
    };
  });

  expect(condensedMetrics.layout).toBe('condensed');
  expect(condensedMetrics.groupsWrapScrollWidth).toBeLessThanOrEqual(condensedMetrics.groupsWrapClientWidth + 1);
  expect(condensedMetrics.rowDisplay).toBe('grid');
  expect(condensedMetrics.rowColumns.split(' ').length).toBeGreaterThanOrEqual(2);
  expect(condensedMetrics.groupLabelDisplay).not.toBe('none');
  expect(condensedMetrics.groupLabelText).toBe('kutu');
  expect(condensedMetrics.hasStickyHeader).toBe(false);
  expect(condensedMetrics.groupLeft).toBeGreaterThan(condensedMetrics.wordLeft);
  expect(condensedMetrics.groupRight).toBeLessThanOrEqual(condensedMetrics.wrapRight + 1);
});

test('word options popup keeps table headers sticky in wide layouts', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.setContent(`
    <!doctype html>
    <html lang="en">
      <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <style>
          html, body {
            height: 100%;
            margin: 0;
            padding: 0;
          }

          *, *::before, *::after {
            box-sizing: border-box;
          }

          ${modalCssSource}
        </style>
      </head>
      <body>
        <div class="ll-vocab-lesson-word-options-modal">
          <button type="button" class="ll-vocab-lesson-word-options-modal__backdrop" aria-label="Close"></button>
          <div class="ll-vocab-lesson-word-options-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ll-vocab-lesson-word-options-title">
            <div class="ll-vocab-lesson-word-options-modal__header">
              <div class="ll-vocab-lesson-word-options-modal__title-wrap">
                <h2 class="ll-vocab-lesson-word-options-modal__title" id="ll-vocab-lesson-word-options-title">Word options</h2>
                <div class="ll-vocab-lesson-word-options-modal__meta">
                  <span class="ll-vocab-lesson-word-options-modal__meta-chip">Travel</span>
                  <span class="ll-vocab-lesson-word-options-modal__meta-chip">Beginner Set</span>
                </div>
              </div>
              <button type="button" class="ll-vocab-lesson-word-options-modal__close" aria-label="Close">x</button>
            </div>
            <div class="ll-vocab-lesson-word-options-modal__frame-shell">
              <iframe id="ll-desktop-word-options-frame" class="ll-vocab-lesson-word-options-modal__frame" title="Lesson word option rules"></iframe>
            </div>
          </div>
        </div>
      </body>
    </html>
  `);

  const iframe = page.locator('#ll-desktop-word-options-frame');
  await iframe.evaluate((node, srcdoc) => {
    node.setAttribute('srcdoc', srcdoc);
  }, buildIframeDoc({
    rowCount: 24,
    groupLabels: ['Core']
  }));

  await page.waitForFunction(() => {
    const frame = document.querySelector('#ll-desktop-word-options-frame');
    return !!(frame && frame.contentDocument && frame.contentDocument.querySelector('.ll-tools-word-options-form'));
  });

  const iframeHandle = await iframe.elementHandle();
  const frame = await iframeHandle.contentFrame();
  await frame.waitForTimeout(500);

  const stickyMetrics = await frame.evaluate(async () => {
    const groupsWrap = document.querySelector('.ll-tools-word-options-table-wrap--groups');
    const stickyHeader = document.querySelector('.ll-tools-word-options-table-wrap--groups .ll-tools-word-options-table--cloned-head thead th[data-group-id="g0"]');

    if (!groupsWrap || !stickyHeader) {
      return null;
    }

    const wrapTop = groupsWrap.getBoundingClientRect().top;
    const initialTop = stickyHeader.getBoundingClientRect().top;
    const hasClonedHeader = groupsWrap.getAttribute('data-has-cloned-header');
    const layout = groupsWrap.getAttribute('data-layout') || '';
    const initialScrollTop = groupsWrap.scrollTop;

    groupsWrap.scrollTop = 320;
    await new Promise((resolve) => window.requestAnimationFrame(() => resolve()));

    const stickyTop = stickyHeader.getBoundingClientRect().top;
    const stickyBottom = stickyHeader.getBoundingClientRect().bottom;
    const viewportHeight = window.innerHeight;

    return {
      hasClonedHeader,
      layout,
      initialTop,
      wrapTop,
      initialScrollTop,
      wrapScrollTop: groupsWrap.scrollTop,
      stickyTop,
      stickyBottom,
      viewportHeight
    };
  });

  expect(stickyMetrics).not.toBeNull();
  expect(stickyMetrics.hasClonedHeader).toBe('1');
  expect(stickyMetrics.layout).toBe('');
  expect(stickyMetrics.initialTop).toBeGreaterThan(150);
  expect(stickyMetrics.initialScrollTop).toBe(0);
  expect(stickyMetrics.wrapScrollTop).toBeGreaterThanOrEqual(300);
  expect(Math.abs(stickyMetrics.stickyTop - stickyMetrics.wrapTop)).toBeLessThanOrEqual(2);
  expect(stickyMetrics.stickyBottom).toBeLessThanOrEqual(stickyMetrics.viewportHeight);
});
