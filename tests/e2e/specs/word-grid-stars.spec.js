const { test, expect } = require('@playwright/test');
const path = require('path');
const http = require('http');

async function loadGrid(page, url) {
  await page.goto(url);
  await page.addScriptTag({ path: require.resolve('jquery') });
  await page.evaluate(() => {
    window.llToolsWordGridData = {
      isLoggedIn: true, ajaxUrl: '/save', nonce: 'test',
      state: { starred_word_ids: window.savedStars }, editI18n: { error: 'Unable to save changes.' }
    };
  });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/star-save.js') });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/word-grid.js') });
}

let server;
test.afterEach(async () => {
  if (server) {
    server.closeAllConnections();
    await new Promise(resolve => server.close(resolve));
  }
});

test('lesson tabs preserve other stars, bulk actions and confirmed state after reopening', async ({ context, page }) => {
  const stars = new Set([99]);
  const posts = [];
  let rejectNext = false;
  server = http.createServer(async (request, response) => {
    if (request.url !== '/save') {
      response.setHeader('Content-Type', 'text/html');
      response.end('<script>window.savedStars=' + JSON.stringify([...stars]) + '</script>'
        + '<button data-ll-word-grid-star-toggle>Star all</button><div data-ll-word-grid>'
        + [10, 20].map(id => '<button class="ll-word-grid-star" data-word-id="' + id
          + '" aria-pressed="' + stars.has(id) + '">Star</button>').join('') + '</div>');
      return;
    }
    let body = '';
    for await (const chunk of request) body += chunk;
    const params = new URLSearchParams(body);
    const add = JSON.parse(params.get('add_ids')), remove = JSON.parse(params.get('remove_ids'));
    posts.push({ action: params.get('action'), add, remove });
    if (rejectNext) {
      rejectNext = false;
      response.statusCode = 403;
      response.end(JSON.stringify({ success: false }));
      return;
    }
    add.forEach(id => stars.add(id));
    remove.forEach(id => stars.delete(id));
    response.end(JSON.stringify({ success: true, data: { starred_word_ids: [...stars] } }));
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const url = 'http://127.0.0.1:' + server.address().port;
  const other = await context.newPage();
  await Promise.all([loadGrid(page, url), loadGrid(other, url)]);
  const button = (tab, id) => tab.locator('[data-word-id="' + id + '"]');
  await button(page, 10).click();
  await expect(button(page, 10)).toHaveAttribute('aria-pressed', 'true');
  rejectNext = true;
  await button(other, 20).click();
  await expect(other.getByRole('alert')).toHaveText('Unable to save changes.');
  await expect(button(other, 20)).toHaveAttribute('aria-pressed', 'false');
  await button(other, 20).click();
  await expect(button(other, 20)).toHaveAttribute('aria-pressed', 'true');
  expect([...stars]).toEqual([99, 10, 20]);
  await loadGrid(page, url);
  await expect(button(page, 10)).toHaveAttribute('aria-pressed', 'true');
  await expect(button(page, 20)).toHaveAttribute('aria-pressed', 'true');
  const all = page.locator('[data-ll-word-grid-star-toggle]');
  await all.click();
  await expect(all).toHaveAttribute('aria-pressed', 'false');
  expect([...stars]).toEqual([99]);
  expect(posts).toHaveLength(4);
  expect(posts[3]).toEqual({ action: 'll_user_study_set_star', add: [], remove: [10, 20] });
  await all.click();
  await expect(all).toHaveAttribute('aria-pressed', 'true');
  expect(posts[4]).toEqual({ action: 'll_user_study_set_star', add: [10, 20], remove: [] });
  await page.evaluate(() => window.jQuery(document).trigger('lltools:star-changed', [{ wordId: 20, starred: false }]));
  await expect(button(page, 20)).toHaveAttribute('aria-pressed', 'false');
  expect(posts).toHaveLength(5);
});
