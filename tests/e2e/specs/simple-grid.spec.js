const { test, expect } = require('@playwright/test');
const path = require('path');

const item = (id, attrs = '') =>
  `<div class="word-item" data-ll-word-status="publish" data-word-id="${id}" ${attrs}>
     <span class="ll-word-text">Word ${id}</span><script>window.injected = 1;</script>
   </div>`;
const grid = (html) => `<div data-ll-word-grid data-ll-lesson-id="91">${html}</div>`;

async function setup(page, handler) {
  await page.route('https://lesson.test/**', (route) => {
    if (route.request().method() === 'POST') return handler(route);
    return route.fulfill({ contentType: 'text/html', body: `
      <div class="ll-vocab-lesson-grid-shell" data-nonce="abc+123" data-lesson-id="91"></div>
    ` });
  });
  await page.goto('https://lesson.test/lesson/');
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/simple-grid.js') });
  await page.evaluate(() => {
    window.llToolsVocabLessonData = { ajaxUrl: '/wp-admin/admin-ajax.php', grid: { enabled: true } };
    window.pages = [];
    window.fractions = [];
    window.loadGrid = () => window.llSimpleLoadGrid((error, rows, next) => {
      window.pages.push({ error, ids: rows.map(row => row.getAttribute('data-word-id')), more: !!next });
      window.loadMore = next;
    }, value => window.fractions.push(value));
  });
}

test('guest grid waits for preparation, skips hidden rows and follows the cursor only on demand', async ({ page }) => {
  const requests = [];
  const responses = [
    { paged: true, preparing: true, scanned: 1, total: 4, retry_after_ms: 40, html: '' },
    { paged: true, has_more: true, loaded: 3, total: 4, next_cursor: 'next+/=',
      html: grid(item(1) + item(2, 'data-ll-word-presentation-hidden="1"') + item(3, 'hidden')) },
    { paged: true, has_more: false, loaded: 4, total: 4, html: grid(item(4)) }
  ];
  await setup(page, route => {
    const req = route.request();
    requests.push({ url: req.url(), ...Object.fromEntries(new URLSearchParams(req.postData())) });
    return route.fulfill({ json: { success: true, data: responses.shift() } });
  });
  await page.evaluate(() => { window.loadGrid(); window.loadGrid(); });
  await expect.poll(() => page.evaluate(() => window.pages)).toEqual([{ error: false, ids: ['1'], more: true }]);
  expect(requests).toHaveLength(2);
  await page.evaluate(() => { window.loadMore(); window.loadMore(); });
  await expect.poll(() => page.evaluate(() => window.pages[1])).toEqual({ error: false, ids: ['4'], more: false });
  expect(requests.map(req => req.cursor)).toEqual(['', '', 'next+/=']);
  expect(requests[2]).toMatchObject({ action: 'll_tools_get_vocab_lesson_grid', lesson_id: '91',
    url: 'https://lesson.test/wp-admin/admin-ajax.php?ll_simple=1', nonce: 'abc+123' });
  expect(await page.evaluate(() => window.fractions)).toEqual([0.0875, 0.8375, 1]);
  expect(await page.locator('.word-item').count()).toBe(0);
  expect(await page.evaluate(() => !!window.injected)).toBe(false);
});

test('guest grid refuses privileged sessions, prompt cards, cross-origin URLs and repeated rate-limited reads', async ({ page }) => {
  let count = 0;
  await setup(page, route => {
    count++;
    return route.fulfill({ status: 429, headers: { 'Retry-After': '60' }, json: { success: false } });
  });
  await page.evaluate(() => {
    document.body.classList.add('logged-in');
    window.loadGrid();
    document.body.classList.remove('logged-in');
    document.querySelector('.ll-vocab-lesson-grid-shell').classList.add('ll-vocab-lesson-grid-shell--prompt-cards');
    window.loadGrid();
    document.querySelector('.ll-vocab-lesson-grid-shell').classList.remove('ll-vocab-lesson-grid-shell--prompt-cards');
    window.llToolsVocabLessonData.ajaxUrl = 'https://other.invalid/admin-ajax.php';
    window.loadGrid();
    window.llToolsVocabLessonData.ajaxUrl = '/wp-admin/admin-ajax.php';
    window.loadGrid();
  });
  await expect.poll(() => page.evaluate(() => window.pages.length)).toBe(4);
  await page.evaluate(() => window.loadGrid());
  expect(await page.evaluate(() => window.pages.map(p => p.error))).toEqual([true, true, true, true, true]);
  expect(count).toBe(1);
});

test('expired cursor restarts once and skips the previously delivered page', async ({ page }) => {
  const cursors = [];
  await setup(page, route => {
    const cursor = new URLSearchParams(route.request().postData()).get('cursor');
    cursors.push(cursor);
    if (cursor === 'expired') {
      return route.fulfill({ status: 400, json: { success: false, data: { code: 'invalid_cursor' } } });
    }
    const data = cursor ? { paged: true, has_more: false, html: grid(item(2)) } :
      { paged: true, has_more: true, loaded: 1, total: 2, next_cursor: cursors.length === 1 ? 'expired' : 'fresh', html: grid(item(1)) };
    return route.fulfill({ json: { success: true, data } });
  });
  await page.evaluate(() => window.loadGrid());
  await expect.poll(() => page.evaluate(() => window.pages.length)).toBe(1);
  await page.evaluate(() => window.loadMore());
  await expect.poll(() => page.evaluate(() => window.pages.map(p => p.ids))).toEqual([['1'], ['2']]);
  expect(cursors).toEqual(['', 'expired', '', 'fresh']);
});

test('stalled preparation stops without delivering partial results', async ({ page }) => {
  let count = 0;
  await setup(page, route => {
    count++;
    return route.fulfill({ json: { success: true, data: {
      paged: true, preparing: true, scanned: 1, total: 5, retry_after_ms: 1000, html: ''
    } } });
  });
  await page.evaluate(() => {
    window.llToolsVocabLessonData.grid.noProgressTimeoutMs = 150;
    window.loadGrid();
  });
  await expect.poll(() => page.evaluate(() => window.pages)).toEqual([{ error: true, ids: [], more: false }]);
  expect(count).toBe(1);
});
