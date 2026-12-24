const { test, expect } = require('@playwright/test');
const path = require('path');

test('import categories follow the latest wordset and block submission until retry succeeds', async ({ page }) => {
  await page.setContent(`<form>
    <select id="ll-bulk-word-import-wordset"><option>1</option><option>2</option><option>3</option></select>
    <select id="ll-bulk-word-import-category" data-wordset="1" data-ready="1"><option value="0">Uncategorized</option><option value="9" selected>First</option></select>
    <span id="ll-bulk-word-import-category-status"></span><button type="button" id="ll-bulk-word-import-category-retry" hidden>Retry</button>
    <button type="submit">Import</button>
  </form>`);
  await page.addScriptTag({ path: require.resolve('jquery') });
  await page.evaluate(() => {
    window.requests = [];
    window.llBulkWordImportData = { ajaxUrl: '/fixture', action: 'll_tools_prompt_audio_import_categories', nonce: 'fixture', loading: 'Loading', error: 'Failed' };
    window.jQuery.ajax = (options) => {
      const deferred = window.jQuery.Deferred();
      window.requests.push({ options, deferred });
      return deferred.promise({ abort() {} });
    };
  });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/bulk-word-import-admin.js') });
  const scope = page.locator('#ll-bulk-word-import-wordset');
  const categories = page.locator('#ll-bulk-word-import-category');
  await expect(categories).toHaveValue('9');
  await scope.selectOption('2');
  await scope.selectOption('3');
  await expect.poll(() => page.evaluate(() => requests.length)).toBe(2);
  expect(await page.evaluate(() => requests.map(({ options }) => [options.data.wordset_id, options.data.action, options.timeout]))).toEqual([
    ['2', 'll_tools_prompt_audio_import_categories', 12000], ['3', 'll_tools_prompt_audio_import_categories', 12000]
  ]);
  await page.evaluate(() => {
    requests[0].deferred.resolve({ success: true, data: { wordset_id: 2, categories: [{ id: 40, label: 'Stale' }] } });
    requests[1].deferred.reject(null, 'timeout');
  });
  await expect(categories).toBeDisabled();
  await expect(page.getByRole('button', { name: 'Import' })).toBeDisabled();
  await expect(categories.locator('option')).toHaveCount(1);
  await expect(page.locator('#ll-bulk-word-import-category-status')).toHaveText('Failed');
  await page.getByRole('button', { name: 'Retry' }).click();
  await page.evaluate(() => requests[2].deferred.resolve({ success: true, data: { wordset_id: 3, categories: [{ id: 14, label: 'Third' }] } }));
  await expect(categories.locator('option')).toHaveText(['Uncategorized', 'Third']);
  await expect(page.getByRole('button', { name: 'Import' })).toBeEnabled();
});
