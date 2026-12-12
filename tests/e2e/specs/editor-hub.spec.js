const { test, expect } = require('@playwright/test');
const path = require('node:path');

const origin = 'https://editor-hub.test';
const script = path.resolve(__dirname, '../../../js/editor-hub.js');
const categories = ['first', 'second'].map(slug => ({ slug, name: slug, count: 2 }));
const initialItems = [11, 12].map(id => ({ word_id: id, word_text: `Word ${id}` }));

test('failed category switches keep the visible Editor Hub word as the save target', async ({ page }) => {
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: `
    <main data-ll-editor-hub>
      <select data-ll-category-select></select><div data-ll-card></div>
      <button data-ll-skip>Skip</button><button data-ll-reload>Reload</button><button data-ll-save>Save</button>
      <span data-ll-status></span><span data-ll-current-num></span><span data-ll-total-num></span>
    </main>` }));
  const writes = [];
  let failSecond = true;
  let secondReads = 0;
  await page.route(origin + '/ajax', async route => {
    const fields = new URLSearchParams(route.request().postData());
    if (fields.get('action') === 'll_tools_word_grid_update_word') {
      writes.push({ id: fields.get('word_id'), text: fields.get('word_text') });
      return route.fulfill({ json: { success: true, data: {} } });
    }
    if (fields.get('category') === 'second') {
      secondReads++;
      if (failSecond) return route.fulfill({ status: 503, body: 'Unavailable' });
      return route.fulfill({ json: { success: true, data: { items: [{ word_id: 21, word_text: 'Word 21' }], selected_category: 'second' } } });
    }
    return route.fulfill({ json: { success: true, data: { items: initialItems, selected_category: 'first' } } });
  });
  await page.goto(origin + '/');
  await page.addScriptTag({ path: require.resolve('jquery') });
  await page.evaluate(({ origin, categories, initialItems }) => {
    window.ll_editor_hub_data = { ajax_url: origin + '/ajax', nonce: 'nonce', wordset_id: 2,
      selected_category: 'first', categories, items: initialItems };
  }, { origin, categories, initialItems });
  await page.addScriptTag({ path: script });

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
