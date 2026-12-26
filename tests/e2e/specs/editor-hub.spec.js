const { test, expect } = require('@playwright/test');
const path = require('node:path');

const origin = 'https://editor-hub.test';
const script = path.resolve(__dirname, '../../../js/editor-hub.js');
const categories = ['first', 'second'].map(slug => ({ slug, name: slug, count: 2 }));
const initialItems = [11, 12].map(id => ({ word_id: id, word_text: `Word ${id}` }));

async function mountEditorHub(page, options = {}) {
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: `
    <main data-ll-editor-hub>
      <select data-ll-category-select></select><div data-ll-card></div>
      <button data-ll-skip>Skip</button><button data-ll-reload>Reload</button><button data-ll-save>Save</button>
      <span data-ll-status></span><span data-ll-current-num></span><span data-ll-total-num></span>
    </main>` }));
  await page.goto(origin + '/');
  await page.addScriptTag({ path: require.resolve('jquery') });
  await page.evaluate(({ origin, categories, initialItems, options }) => {
    window.ll_editor_hub_data = { ajax_url: origin + '/ajax', nonce: 'nonce', wordset_id: 2,
      selected_category: 'first', categories, items: initialItems, ...options };
  }, { origin, categories, initialItems, options });
  await page.addScriptTag({ path: script });
}

test('failed category switches keep the visible Editor Hub word as the save target', async ({ page }) => {
  const writes = [];
  let failSecond = true;
  let secondReads = 0;
  await page.route(origin + '/ajax', async route => {
    const fields = new URLSearchParams(route.request().postData());
    if (fields.get('action') === 'll_tools_word_grid_update_word') {
      writes.push({ id: fields.get('word_id'), text: fields.get('word_text') });
      return route.fulfill({ json: { success: true, data: { word_id: Number(fields.get('word_id')) } } });
    }
    if (fields.get('category') === 'second') {
      secondReads++;
      if (failSecond) return route.fulfill({ status: 503, body: 'Unavailable' });
      return route.fulfill({ json: { success: true, data: { items: [{ word_id: 21, word_text: 'Word 21' }], selected_category: 'second' } } });
    }
    return route.fulfill({ json: { success: true, data: { items: initialItems, selected_category: 'first' } } });
  });
  await mountEditorHub(page);

  await page.getByRole('button', { name: 'Skip' }).click();
  const word = page.locator('[data-word-field="word_text"]');
  await expect(word).toHaveValue('Word 12');
  await word.fill('Edited Word 12');
  const category = page.locator('[data-ll-category-select]');
  await category.selectOption('second');
  await expect(page.locator('[data-ll-status]')).toHaveText('Unable to load missing items.');
  await expect(category).toHaveValue('first');
  await expect(word).toHaveValue('Edited Word 12');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect.poll(() => writes).toEqual([{ id: '12', text: 'Edited Word 12' }]);
  failSecond = false;
  await category.selectOption('second');
  await expect(word).toHaveValue('Word 21');
  await category.selectOption('first');
  await expect(word).toHaveValue('Word 11');
  await expect(category).toHaveValue('first');
  await category.selectOption('second');
  await expect(word).toHaveValue('Word 21');
  await expect(category).toHaveValue('second');
  expect(secondReads).toBe(2);
});

test('editing a note keeps a saved grammar choice that is no longer offered for new words', async ({ page }) => {
  const saved = [];
  await page.route(origin + '/ajax', route => {
    const fields = new URLSearchParams(route.request().postData());
    if (fields.get('action') === 'll_tools_word_grid_update_word') {
      saved.push({ gender: fields.get('grammatical_gender'), note: fields.get('word_note') });
      return route.fulfill({ json: { success: true, data: { word_id: 11 } } });
    }
    return route.fulfill({ json: { success: true, data: { items: [], selected_category: 'first' } } });
  });
  await mountEditorHub(page, {
    items: [{ ...initialItems[0], part_of_speech: { slug: 'noun' }, grammatical_gender: { value: 'common', label: 'Common gender' } }],
    ui_options: { flags: { gender: true }, gender: [{ value: 'feminine', label: 'Feminine' }],
      part_of_speech: [{ value: 'noun', label: 'Noun' }, { value: 'verb', label: 'Verb' }] }
  });
  const gender = page.locator('[data-word-field="grammatical_gender"]');
  await expect(gender).toHaveValue('common');
  await expect(gender.locator('option:checked')).toHaveText('Common gender');
  await page.locator('[data-word-field="part_of_speech"]').selectOption('verb');
  await page.locator('[data-word-field="part_of_speech"]').selectOption('noun');
  await expect(gender).toHaveValue('common');
  await page.locator('[data-word-field="word_note"]').fill('Corrected spelling');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect.poll(() => saved).toEqual([{ gender: 'common', note: 'Corrected spelling' }]);
});

test('Editor Hub text, grammar and recording labels focus their own controls', async ({ page }) => {
  const recordingItems = [51, 52].map(id => ({ id, label: `Recording ${id}` }));
  await mountEditorHub(page, {
    items: [{ ...initialItems[0], recordings: recordingItems, answer_options_text_only: true,
      part_of_speech: { slug: 'noun' } }],
    ui_options: { flags: { gender: true, plurality: true, verb_tense: true, verb_mood: true },
      part_of_speech: [{ value: 'noun', label: 'Noun' }, { value: 'verb', label: 'Verb' }] },
    i18n: { word: 'Kelime', recording_ipa: 'Söyleyiş' }
  });
  const card = page.locator('[data-ll-card]');
  await expect(card.getByRole('textbox', { name: 'Kelime', exact: true })).toHaveValue('Word 11');
  const labels = await card.locator('.ll-editor-hub-field label').evaluateAll(elements => elements.map(label => (
    Boolean(label.control) && label.control === label.parentElement.querySelector('input, textarea, select')
  )));
  expect(labels.length).toBe(16);
  expect(labels.every(Boolean)).toBe(true);
  const lastRecording = card.locator('[data-recording-id="52"]');
  await lastRecording.getByText('Söyleyiş', { exact: true }).click();
  await expect(lastRecording.getByRole('textbox', { name: 'Söyleyiş' })).toBeFocused();
});

test('loading a category leaves previously cached word data alone and keeps catalog counts current', async ({ page }) => {
  const largeCategory = Array.from({ length: 1400 }, (_, i) => ({ word_id: 5000 + i, word_text: `Word ${i}` }));
  let secondReads = 0;
  await page.route(origin + '/ajax', route => {
    const fields = new URLSearchParams(route.request().postData());
    if (fields.get('action') === 'll_tools_word_grid_update_word') {
      return route.fulfill({ json: { success: true, data: { word_id: 21 } } });
    }
    secondReads++;
    return route.fulfill({ json: { success: true, data: { selected_category: 'second',
      items: secondReads === 1 ? [{ word_id: 21, word_text: 'Second word' }] : [] } } });
  });
  await mountEditorHub(page, { items: largeCategory, categories: [
    { slug: 'first', name: 'First', count: largeCategory.length }, { slug: 'second', name: 'Second', count: 1 }
  ] });
  await page.evaluate(() => {
    const stringify = JSON.stringify;
    window.inactiveRowsSerialized = 0;
    JSON.stringify = function (value, ...args) {
      const rows = Array.isArray(value) ? value : value?.items;
      if (rows?.[0]?.word_id === 5000) window.inactiveRowsSerialized += rows.length;
      return stringify(value, ...args);
    };
  });
  const category = page.locator('[data-ll-category-select]');
  await category.selectOption('second');
  await expect(page.locator('[data-word-field="word_text"]')).toHaveValue('Second word');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(category.locator('[value="second"]')).toHaveText('Second (0)');
  expect(await page.evaluate(() => window.inactiveRowsSerialized)).toBe(0);
  await category.selectOption('first');
  await expect(page.locator('[data-word-field="word_text"]')).toHaveValue('Word 0');
  await expect(category.locator('[value="second"]')).toHaveText('Second (0)');
  expect(secondReads).toBe(2);
});

test('the Editor Hub keeps its draft on a stalled save or a response for another word', async ({ page }) => {
  let writes = 0;
  let release;
  const held = new Promise(resolve => { release = resolve; });
  await page.route(origin + '/ajax', async route => {
    const fields = new URLSearchParams(route.request().postData());
    if (fields.get('action') !== 'll_tools_word_grid_update_word') {
      return route.fulfill({ json: { success: true, data: { items: [initialItems[1]], selected_category: 'first' } } });
    }
    writes++;
    if (writes === 1) {
      await held;
      return route.abort().catch(() => {});
    }
    return route.fulfill({ json: { success: true, data: { word_id: writes === 2 ? 12 : 11 } } });
  });
  await mountEditorHub(page);
  await page.clock.install();
  const word = page.getByRole('textbox', { name: 'Word', exact: true });
  const save = page.getByRole('button', { name: 'Save' });
  await word.fill('Retain this edit');
  try {
    await save.click();
    await expect.poll(() => writes).toBe(1);
    await page.clock.fastForward(61000);
    await expect(save).toBeEnabled({ timeout: 2000 });
  } finally {
    release();
  }
  await expect(word).toHaveValue('Retain this edit');
  await save.click();
  await expect(page.locator('[data-ll-status]')).toHaveText('Unable to save changes.');
  await expect(word).toHaveValue('Retain this edit');
  await save.click();
  await expect(word).toHaveValue('Word 12');
});
