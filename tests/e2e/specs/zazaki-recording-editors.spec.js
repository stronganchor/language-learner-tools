const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const script = name => fs.readFileSync(path.resolve(__dirname, '../../../js/' + name + '.js'), 'utf8');
const jquery = fs.readFileSync(require.resolve('jquery'), 'utf8');

// Load the same display and reverse conversion code as a signed-in editor.
async function setup(page, html) {
  await page.route('**/*', route => route.fulfill({ contentType: 'text/html; charset=utf-8', body: html }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.addScriptTag({ content: jquery });
  await page.evaluate(() => {
    window.writes = [];
    window.llZzaConfig = { stored: 'bedirxan', account: true, admin: true, targetSets: [7970],
      i18n: { label: 'Zazaki alphabet', busy: 'Busy' } };
    window.canSwitch = () => document.dispatchEvent(new Event('lltools:zza-before-switch', { cancelable: true }));
  });
  await page.addScriptTag({ content: script('zazaki-alphabet') });
}

test('word grid preserves untouched recordings, translations and pending IPA in the canonical save', async ({ page }) => {
  await setup(page, `<div data-ll-word-grid data-ll-wordset-id="7"><div class="word-item" data-word-id="20">
    <input data-ll-word-input="word" value="İç" />
    ${[1, 2, 3].map(id => `<div class="ll-word-edit-recording" data-recording-id="${id}" data-recording-type="isolation">
      <input data-ll-recording-input="text" value="${id === 1 ? 'ğele xiyar' : 'ele'}" />
      <input data-ll-recording-input="translation" value="İç" />
      <input data-ll-recording-input="ipa" value="ʁɛlɪ" />
      <button data-ll-recording-review-toggle data-review-field="recording_ipa" aria-pressed="${id === 2}"></button>
    </div>`).join('')}
    <button data-ll-word-edit-save>Save</button>
  </div></div>`);
  await page.evaluate(() => {
    window.llToolsWordGridData = { ajaxUrl: '/fake', canEdit: true, editNonce: 'nonce', isLoggedIn: true };
    window.jQuery.ajax = options => {
      const form = Object.fromEntries(options.data.entries());
      window.writes.push({ title: form.word_text, rows: JSON.parse(form.recordings) });
      return window.jQuery.Deferred().promise();
    };
  });
  await page.addScriptTag({ content: script('word-grid') });
  const inputs = page.locator('[data-ll-recording-input="text"]');
  await expect(inputs.first()).toHaveValue('xele xîyar');
  expect(await page.evaluate(() => window.canSwitch())).toBe(true);
  await inputs.nth(1).fill('xele');
  await inputs.nth(2).fill('xele');
  expect(await page.evaluate(() => window.canSwitch())).toBe(false);
  await page.locator('[data-ll-word-edit-save]').click();
  const result = await page.evaluate(() => window.writes[0]);
  expect(result.title).toBe('İç');
  expect(result.rows.map(row => row.text)).toEqual(['ğele xiyar', 'xele', 'ğele']);
  expect(result.rows[1]).toMatchObject({ translation: 'İç', ipa: 'ʁɛlɪ', review_fields: { recording_ipa: true } });
});

test('editor hub sends canonical text while leaving the Turkish prompt and IPA alone', async ({ page }) => {
  await setup(page, `<main data-ll-editor-hub><div data-ll-card></div><button data-ll-save>Save</button></main>`);
  await page.evaluate(() => {
    window.ll_editor_hub_data = { ajax_url: '/fake', nonce: 'nonce', wordset_id: 7, items: [
      { word_id: 20, word_text: 'İç', recordings: [{ id: 1, text: 'ğele xiyar', translation: 'İç', ipa: 'ʁɛlɪ' }] }
    ] };
    window.jQuery.ajax = ({ data }) => { window.writes.push(data); return window.jQuery.Deferred().promise(); };
  });
  await page.addScriptTag({ content: script('editor-hub') });
  const input = page.locator('[data-recording-field="text"]');
  await expect(input).toHaveValue('xele xîyar');
  await input.fill('xele xîyarî');
  await page.locator('[data-ll-save]').click();
  const data = await page.evaluate(() => window.writes[0]);
  expect(data.word_text).toBe('İç');
  expect(JSON.parse(data.recordings)[0]).toMatchObject({ text: 'ğele xiyari', translation: 'İç', ipa: 'ʁɛlɪ' });
});

test('daily approval displays the chosen alphabet and preserves a skipped draft', async ({ page }) => {
  await setup(page, '<main></main>');
  await page.addScriptTag({ content: script('daily-transcription-review') });
  await page.evaluate(() => {
    window.jQuery.ajax = ({ data }) => {
      window.writes.push(data);
      const item = { id: 3, revision: 'r', text: 'ğele xiyar', audio_url: 'data:audio/wav;base64,' };
      return window.jQuery.Deferred().resolve({ success: true, data: { item, target: 2, done: 0 } }).promise();
    };
    window.LLToolsDailyTranscriptionReview.create({
      container: document.querySelector('main'), ajaxUrl: '/fake', nonce: 'nonce', wordsetId: 7,
      primeAudio: 'data:audio/wav;base64,', icon: () => document.createElement('span'),
      labels: { goalProgress: '%1$d / %2$d', orthographyApprove: 'Approve', orthographySkip: 'Skip' },
      onClose: () => {}, onLateSave: () => {}
    }).open({ target: 2, done: 0 }, '2026-12-18');
  });
  const input = page.locator('.ll-daily-transcription-text');
  await expect(input).toHaveValue('xele xîyar');
  await input.fill('xele xîyarî');
  await page.getByText('Skip', { exact: true }).click();
  await expect(input).toHaveValue('xele xîyarî');
  expect(await page.evaluate(() => window.canSwitch())).toBe(false);
  await page.locator('.ll-daily-transcription-approve').click();
  expect(await page.evaluate(() => window.writes.at(-1))).toMatchObject({ operation: 'approve', text: 'ğele xiyari' });
});

test('wordset review retains new typing while canonical autosaves are in flight', async ({ page }) => {
  await setup(page, `<section data-ll-transcription-review>
    <form data-review-search></form><p data-review-status></p><div data-review-rows></div>
    <button data-review-previous></button><button data-review-next></button>
  </section>`);
  await page.evaluate(() => {
    window.llWordsetTranscriptionReview = { ajaxUrl: '/fake', nonce: 'nonce', wordsetId: 7, saveDelayMs: 20 };
    const row = { recording_id: 1, word_text: 'İç', recording_text: 'ğele xiyar', recording_ipa: 'ʁɛlɪ',
      review_note: 'Keep this', needs_review: true, review_fields: { recording_ipa: true },
      revisions: { recording_text: 'r1', recording_ipa: 'i1', review_note: 'n1', review_fields: 'f1' } };
    const ok = data => ({ ok: true, json: async () => ({ success: true, data: structuredClone(data) }) });
    window.fetch = async (_, opts) => {
      const body = Object.fromEntries(opts.body.entries());
      if (!body.field) return ok({ recordings: [row], next_cursor: 0 });
      window.writes.push(body);
      return new Promise(resolve => {
        window.finishSave = () => {
          row.recording_text = body.value;
          row.revisions.recording_text = 'r2';
          resolve(ok({ recording: row }));
        };
      });
    };
  });
  await page.addScriptTag({ content: script('wordset-transcription-review') });
  const input = page.locator('[data-review-field="recording_text"]');
  await expect(input).toHaveValue('xele xîyar');
  await input.fill('ele xîyarî');
  await expect.poll(() => page.evaluate(() => window.writes.length)).toBe(1);
  await input.fill('xele xîyar');
  await page.evaluate(() => window.finishSave());
  await expect.poll(() => page.evaluate(() => window.writes.map(w => w.value))).toEqual(['ele xiyari', 'ğele xiyar']);
  expect(await page.evaluate(() => window.writes[1].expected)).toBe('r2');
  await page.evaluate(() => window.finishSave());
  await expect(input).toHaveValue('xele xîyar');
  await expect(page.locator('[data-review-field="review_note"]')).toHaveValue('Keep this');
});

test('standalone wordset modal binds a single newly rendered card and saves both Zazaki fields', async ({ page }) => {
  await setup(page, '<div data-ll-word-grid data-ll-word-edit-modal-grid data-ll-wordset-id="7970"></div>');
  await page.evaluate(() => {
    window.llToolsWordGridData = { ajaxUrl: '/fake', canEdit: true, editNonce: 'nonce', isLoggedIn: true };
    window.jQuery.ajax = options => {
      window.writes.push(Object.fromEntries(options.data.entries()));
      return window.jQuery.Deferred().promise();
    };
  });
  await page.addScriptTag({ content: script('word-grid') });
  await page.evaluate(() => {
    const $item = window.jQuery(`<div class="word-item" data-word-id="20">
      <input data-ll-word-input="word" value="ğele xiyar" />
      <input data-ll-word-input="translation" value="İç" />
      <div class="ll-word-edit-recording" data-recording-id="1">
        <input data-ll-recording-input="text" value="ğele xiyar" />
      </div><button data-ll-word-edit-save>Save</button>
    </div>`).appendTo('[data-ll-word-grid]');
    window.jQuery(document).trigger('lltools:word-grid-rendered', [{ scope: $item }]);
  });
  const input = page.locator('[data-ll-word-input="word"]');
  await expect(input).toHaveValue('xele xîyar');
  await expect(page.locator('[data-ll-recording-input="text"]')).toHaveValue('xele xîyar');
  await expect(page.locator('[data-ll-word-input="translation"]')).toHaveValue('İç');
  await input.fill('xele xîyarî');
  expect(await page.evaluate(() => window.canSwitch())).toBe(false);
  await page.locator('[data-ll-word-edit-save]').click();
  const form = await page.evaluate(() => window.writes[0]);
  expect(form).toMatchObject({ word_text: 'ğele xiyari', word_translation: 'İç' });
  expect(JSON.parse(form.recordings)[0].text).toBe('ğele xiyar');
});

test('inline lesson titles keep canonical values through cancellation, save and translation edits', async ({ page }) => {
  await setup(page, `<div data-ll-word-grid data-ll-wordset-id="7970"><div class="word-item" data-word-id="20">
    ${['word', 'translation'].map(field => `<div data-ll-inline-word-editor="${field}">
      <button data-ll-inline-word-trigger="${field}">Edit</button>
      <div data-ll-inline-word-form hidden>
        <input data-ll-inline-word-input="${field}" value="${field === 'word' ? 'ğele xiyar' : 'İç'}" />
      </div></div>`).join('')}
    <input data-ll-word-input="word" value="ğele xiyar" />
    <span data-ll-word-text data-ll-zza>ğele xiyar</span>
  </div></div>`);
  await page.evaluate(() => {
    window.llToolsWordGridData = { ajaxUrl: '/fake', canEdit: true, editNonce: 'nonce', isLoggedIn: true };
    window.jQuery.ajax = ({ data }) => {
      window.writes.push(data);
      return window.jQuery.Deferred().resolve({ success: true, data }).promise();
    };
  });
  await page.addScriptTag({ content: script('word-grid') });
  const trigger = page.locator('[data-ll-inline-word-trigger="word"]');
  const input = page.locator('[data-ll-inline-word-input="word"]');
  await trigger.click();
  await expect(input).toHaveValue('xele xîyar');
  await input.fill('changed');
  expect(await page.evaluate(() => window.canSwitch())).toBe(false);
  await input.press('Escape');
  await expect(input).toHaveValue('xele xîyar');
  expect(await page.evaluate(() => window.canSwitch())).toBe(true);
  await trigger.click();
  await input.fill('xele xîyarî');
  await input.press('Enter');
  await expect(page.locator('[data-ll-word-input="word"]')).toHaveValue('xele xîyarî');
  await expect(page.locator('[data-ll-word-text]')).toHaveText('xele xîyarî');
  await page.locator('[data-ll-inline-word-trigger="translation"]').click();
  const translation = page.locator('[data-ll-inline-word-input="translation"]');
  await translation.fill('İçmek');
  await translation.press('Enter');
  const writes = await page.evaluate(() => window.writes);
  expect(writes).toHaveLength(2);
  expect(writes[0]).toMatchObject({ word_text: 'ğele xiyari', word_translation: 'İç' });
  expect(writes[1]).toMatchObject({ word_text: 'ğele xiyari', word_translation: 'İçmek' });
  expect(await page.evaluate(() => window.canSwitch())).toBe(true);
});

test('editor hub converts only the configured target title and individual recordings', async ({ page }) => {
  await setup(page, '<main data-ll-editor-hub><div data-ll-card></div><button data-ll-save>Save</button></main>');
  await page.evaluate(() => {
    window.ll_editor_hub_data = { ajax_url: '/fake', nonce: 'nonce', wordset_id: 7970, items: [
      { word_id: 20, word_text: 'ğele xiyar', word_translation: 'İç' }
    ] };
    window.jQuery.ajax = ({ data }) => { window.writes.push(data); return window.jQuery.Deferred().promise(); };
  });
  await page.addScriptTag({ content: script('editor-hub') });
  const input = page.locator('[data-word-field="word_text"]');
  await expect(input).toHaveValue('xele xîyar');
  await expect(page.locator('.ll-editor-hub-item-title')).toHaveText('xele xîyar');
  await input.fill('xele xîyarî');
  await page.locator('[data-ll-save]').click();
  expect(await page.evaluate(() => window.writes[0])).toMatchObject({ word_text: 'ğele xiyari', word_translation: 'İç' });
});

test('mixed wordsets leave unpaired and repeated Turkish titles alone while converting genuine new targets', async ({ page }) => {
  const cases = [
    { title: 'İyi', translation: '', edit: 'İyilik', saved: 'İyilik' },
    { title: 'İyi', translation: 'İyi', edit: 'İyilik', saved: 'İyilik' },
    { title: '', translation: 'İyi', edit: 'xîyar', saved: 'xiyar' }
  ];
  await setup(page, `<div data-ll-word-grid data-ll-wordset-id="7970">
    ${cases.map(({ title, translation }, i) => `<div class="word-item" data-word-id="${100 + i}">
      <input data-ll-word-input="word" value="${title}" />
      <input data-ll-word-input="translation" value="${translation}" />
      <div class="ll-word-edit-recording" data-recording-id="${200 + i}">
        <input data-ll-recording-input="text" value="ğele xiyar" />
      </div>
      <button data-ll-word-edit-save>Save</button>
    </div>`).join('')}</div>`);
  await page.evaluate(() => {
    window.llToolsWordGridData = { ajaxUrl: '/fake', canEdit: true, editNonce: 'nonce', isLoggedIn: true };
    window.jQuery.ajax = options => {
      window.writes.push(Object.fromEntries(options.data.entries()));
      return window.jQuery.Deferred().promise();
    };
  });
  await page.addScriptTag({ content: script('word-grid') });
  for (const [i, row] of cases.entries()) {
    const card = page.locator('.word-item').nth(i);
    await expect(card.locator('[data-ll-recording-input="text"]')).toHaveValue('xele xîyar');
    const input = card.locator('[data-ll-word-input="word"]');
    await expect(input).toHaveValue(row.title);
    await input.fill(row.edit);
    await card.locator('[data-ll-word-edit-save]').click();
    const form = await page.evaluate(index => window.writes[index], i);
    expect(form).toMatchObject({ word_text: row.saved, word_translation: row.translation });
    expect(JSON.parse(form.recordings)[0].text).toBe('ğele xiyar');
  }
});

test('standalone lesson title uses the canonical value through repeated edits and translation removal', async ({ page }) => {
  await setup(page, `<div data-ll-word-grid data-ll-wordset-id="7970"><div class="word-item" data-word-id="20">
    ${['word', 'translation'].map(field => `<div data-ll-inline-word-editor="${field}">
      <button data-ll-inline-word-trigger="${field}">Edit</button>
      <div data-ll-inline-word-form hidden>
        <input data-ll-inline-word-input="${field}" value="${field === 'word' ? 'ğele xiyar' : 'İç'}" />
      </div></div>`).join('')}
    <span data-ll-word-text data-ll-zza>ğele xiyar</span>
  </div></div>`);
  await page.evaluate(() => {
    window.llToolsWordGridData = { ajaxUrl: '/fake', canEdit: true, editNonce: 'nonce', isLoggedIn: true };
    window.jQuery.ajax = ({ data }) => {
      window.writes.push(data);
      return window.jQuery.Deferred().resolve({ success: true, data }).promise();
    };
  });
  await page.addScriptTag({ content: script('word-grid') });
  const title = page.locator('[data-ll-word-text]');
  const edit = async (field, expected, next) => {
    await page.locator('[data-ll-inline-word-trigger="' + field + '"]').click();
    const input = page.locator('[data-ll-inline-word-input="' + field + '"]');
    await expect(input).toHaveValue(expected);
    await input.fill(next);
    await input.press('Enter');
  };
  await edit('word', 'xele xîyar', 'xele xîyari');
  await expect(title).toHaveText('xele xîyari');
  await edit('word', 'xele xîyari', 'xele xîyarii');
  await expect(title).toHaveText('xele xîyarii');
  await edit('translation', 'İç', '');
  await expect(title).toHaveText('ğele xiyarıı');
  await edit('word', 'ğele xiyarıı', 'İyilik');
  await expect(title).toHaveText('İyilik');
  expect(await page.evaluate(() => window.writes.map(data => data.word_text))).toEqual([
    'ğele xiyarı', 'ğele xiyarıı', 'ğele xiyarıı', 'İyilik'
  ]);
});

test('wordset list rechecks the saved title pair when a popup changes its translation', async ({ page }) => {
  await setup(page, `<main data-ll-wordset-page><div data-ll-wordset-editor data-ll-wordset-id="7970">
    <div data-ll-wordset-editor-row data-word-id="20">
      <strong class="ll-wordset-editor-word-title">İyi</strong>
      <div data-ll-wordset-editor-field="word_text"><dd data-ll-wordset-editor-field-value="word_text">İyi</dd></div>
    </div>
  </div></main>`);
  await page.evaluate(() => { window.llWordsetPageData = { view: 'settings', wordsetId: 7970 }; });
  await page.addScriptTag({ content: script('wordset-pages') });
  const update = (title, translation) => page.evaluate(([word_text, word_translation]) => {
    window.jQuery(document).trigger('lltools:word-grid-word-updated', [{ wordId: 20, data: { word_text, word_translation } }]);
  }, [title, translation]);
  const titles = page.locator('.ll-wordset-editor-word-title, [data-ll-wordset-editor-field-value="word_text"]');
  await update('ğele xiyar', 'İyi');
  await expect(titles).toHaveText(['xele xîyar', 'xele xîyar']);
  await expect(page.locator('.ll-wordset-editor-word-translation')).toHaveText('İyi');
  await update('İyi', '');
  await expect(titles).toHaveText(['İyi', 'İyi']);
});
