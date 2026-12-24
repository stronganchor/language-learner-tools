const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const origin = 'https://hidden-categories.test';
const hiddenPath = '/wordsets/starter/hidden-categories/';
const lessonPath = '/wordsets/starter/lessons/fruit/';
const asset = (name) => fs.readFileSync(path.resolve(__dirname, '../../../', name), 'utf8');
const scripts = {
  '/jquery.js': fs.readFileSync(require.resolve('jquery'), 'utf8'),
  '/retry.js': asset('js/study-mutation-retry.js'),
  '/wordset-pages.js': asset('js/wordset-pages.js'),
  '/vocab-lesson-page.js': asset('js/vocab-lesson-page.js')
};
const stylesheet = asset('css/wordset-pages.css');

const categories = [
  { id: 11, name: 'Fruit', preview: ['Apple', 'Pear'], url: `${lessonPath}?ll_from_hidden_categories=1` },
  { id: 12, name: 'Animals', preview: ['Cat', 'Dog'], url: '/wordsets/starter/lessons/animals/?ll_from_hidden_categories=1' }
];

function renderHiddenList(hiddenIds, hiddenPaging = null) {
  const cards = categories.filter(({ id }) => hiddenIds.has(id)).map(({ id, name, preview, url }) => `
    <article class="ll-wordset-card ll-wordset-card--hidden-management" data-ll-hidden-row data-cat-id="${id}" data-cat-name="${name}" data-hidden="1">
      <div class="ll-wordset-card__top">
        <a class="ll-wordset-card__heading" href="${url}"><h2 class="ll-wordset-card__title">${name}</h2></a>
      </div>
      <a class="ll-wordset-card__lesson-link" href="${url}" aria-label="${name}">
        <div class="ll-wordset-card__preview has-text">${preview.map((word) => `
          <span class="ll-wordset-preview-item ll-wordset-preview-item--text"><span class="ll-wordset-preview-text">${word}</span></span>`).join('')}
        </div>
      </a>
      <div class="ll-wordset-hidden-controls">
        <div class="ll-wordset-hidden-controls__details">
          <span class="ll-wordset-hidden-controls__status" data-ll-wordset-hidden-status role="status">Hidden</span>
          <span class="ll-wordset-hidden-controls__count">5 words</span>
        </div>
        <button class="ll-wordset-hidden-item__btn" type="button" data-ll-wordset-hidden-toggle aria-label="Unhide ${name}">
          <span data-ll-wordset-hidden-toggle-icon="hidden" aria-hidden="true"><svg viewBox="0 0 16 16"><circle cx="8" cy="8" r="6"/></svg></span>
          <span data-ll-wordset-hidden-toggle-icon="visible" aria-hidden="true" hidden><svg viewBox="0 0 16 16"><path d="M3 3l10 10" stroke="currentColor"/></svg></span>
          <span data-ll-wordset-hidden-toggle-label>Unhide</span>
        </button>
      </div>
    </article>`).join('');
  const config = {
    view: 'hidden-categories', isLoggedIn: true, ajaxUrl: '/wp-admin/admin-ajax.php', hiddenPaging,
    nonce: 'study-nonce', wordsetId: 77,
    goals: { ignored_category_ids: Array.from(hiddenIds) },
    categories: categories.map(({ id, name, url }) => ({ id, name, url, hidden: hiddenIds.has(id) })),
    i18n: {
      loadMoreCards: 'Load more', loadingMoreCards: 'Loading', saveRetry: 'Retry', loadMoreCardsError: 'Unable to load.',
      hideCategoryAria: 'Hide %s', unhideCategoryAria: 'Unhide %s',
      hiddenCategoryHide: 'Hide', hiddenCategoryUnhide: 'Unhide',
      hiddenCategoryHidden: 'Hidden', hiddenCategoryVisible: 'Visible',
      saveSaving: 'Saving…', saveError: 'Unable to save right now.'
    }
  };
  return `<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
  <style>${stylesheet}</style>
  <main class="ll-wordset-page" data-ll-wordset-page>
    <header class="ll-wordset-subpage-head"><h1 class="ll-wordset-title">Hidden Categories</h1></header>
    <section data-ll-wordset-hidden-list>
      <div class="ll-wordset-grid ll-wordset-hidden-list">${cards}</div>
      <div data-ll-hidden-pager ${hiddenPaging ? '' : 'hidden'}>
        <span role="status" data-ll-hidden-load-status></span>
        <button data-ll-hidden-load-more>Load more</button>
      </div>
    </section>
  </main>
  <script src="/jquery.js"></script>
  <script src="/retry.js"></script>
  <script>window.llWordsetPageData = ${JSON.stringify(config)};</script>
  <script src="/wordset-pages.js"></script>`;
}

function renderLesson(hidden) {
  const messages = {
    hide: 'Hide lesson', unhide: 'Unhide lesson', hidden: 'Lesson hidden.', visible: 'Lesson unhidden.',
    saving: 'Saving…', error: 'Unable to save right now.'
  };
  const config = {
    ajaxUrl: '/wp-admin/admin-ajax.php',
    categoryHidden: { wordsetId: 77, categoryId: 11, nonce: 'study-nonce', i18n: messages }
  };
  return `<!doctype html><meta charset="utf-8">
  <main class="ll-vocab-lesson-page" data-ll-vocab-lesson>
    <a class="ll-vocab-lesson-back" href="${hiddenPath}">Hidden Categories</a>
    <h1>Fruit</h1>
    <div class="ll-vocab-lesson-hidden-control" data-ll-vocab-lesson-hidden-control>
      <button type="button" data-ll-vocab-lesson-hidden-toggle data-hidden="${hidden ? 1 : 0}">
        <span data-ll-vocab-lesson-hidden-label>${hidden ? messages.unhide : messages.hide}</span>
      </button>
      <span data-ll-vocab-lesson-hidden-status role="status">${hidden ? messages.hidden : messages.visible}</span>
    </div>
    <p>Apple</p>
  </main>
  <script src="/jquery.js"></script>
  <script src="/retry.js"></script>
  <script>window.llToolsVocabLessonData = ${JSON.stringify(config)};</script>
  <script src="/vocab-lesson-page.js"></script>`;
}

test('hidden cards remain reversible in place and link to a lesson that can update the same state', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const hiddenIds = new Set([11, 12]);
  const mutations = [];
  let failNext = false;
  await page.route(`${origin}/**`, async (route) => {
    const request = route.request();
    const { pathname } = new URL(request.url());
    if (Object.hasOwn(scripts, pathname)) {
      await route.fulfill({ contentType: 'application/javascript', body: scripts[pathname] });
      return;
    }
    if (pathname === '/wp-admin/admin-ajax.php') {
      expect(request.method()).toBe('POST');
      const mutation = Object.fromEntries(new URLSearchParams(request.postData() || ''));
      mutations.push(mutation);
      if (failNext) {
        failNext = false;
        await route.fulfill({ status: 403, json: { success: false } });
        return;
      }
      const id = Number(mutation.category_id);
      const hidden = mutation.hidden === '1';
      if (hidden) {
        hiddenIds.add(id);
      } else {
        hiddenIds.delete(id);
      }
      await route.fulfill({ json: { success: true, data: { hidden, ignored_category_ids: Array.from(hiddenIds) } } });
      return;
    }
    if (pathname === hiddenPath || pathname === lessonPath) {
      await route.fulfill({
        contentType: 'text/html',
        body: pathname === hiddenPath ? renderHiddenList(hiddenIds) : renderLesson(hiddenIds.has(11))
      });
      return;
    }
    await route.abort();
  });

  await page.goto(`${origin}${hiddenPath}`);
  const list = page.locator('.ll-wordset-hidden-list');
  const fruit = list.locator('[data-cat-id="11"][data-ll-hidden-row]');
  const animals = list.locator('[data-cat-id="12"][data-ll-hidden-row]');
  const listToggle = fruit.locator('[data-ll-wordset-hidden-toggle]');
  const listStatus = fruit.locator('[data-ll-wordset-hidden-status]');
  const fruitLink = fruit.locator('.ll-wordset-card__heading');
  const unhideIcon = listToggle.locator('[data-ll-wordset-hidden-toggle-icon="hidden"]');
  const hideIcon = listToggle.locator('[data-ll-wordset-hidden-toggle-icon="visible"]');
  await expect(fruit).toHaveAttribute('data-hidden', '1');
  await expect(unhideIcon).toBeVisible();
  await expect(hideIcon).toBeHidden();

  failNext = true;
  await listToggle.click();
  await expect(listStatus).toHaveText('Unable to save right now.');
  await expect(fruit).toHaveAttribute('data-hidden', '1');
  await expect(listToggle).toBeEnabled();

  await listToggle.click();
  await expect(fruit).toHaveAttribute('data-hidden', '0');
  await expect(listToggle).toHaveAccessibleName('Hide Fruit');
  await expect(listStatus).toHaveText('Visible');
  await expect(unhideIcon).toBeHidden();
  await expect(hideIcon).toBeVisible();
  await expect(list.locator('[data-ll-hidden-row]').first()).toHaveAttribute('data-cat-id', '11');
  await expect(fruitLink).toBeVisible();
  await expect(animals).toHaveAttribute('data-hidden', '1');
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
  await page.screenshot({ path: testInfo.outputPath('mobile-hidden-categories.png') });

  await listToggle.click();
  await expect(fruit).toHaveAttribute('data-hidden', '1');
  await expect(listStatus).toHaveText('Hidden');
  expect(mutations.map(({ hidden }) => hidden)).toEqual(['0', '0', '1']);

  await fruitLink.click();
  await expect(page).toHaveURL(`${origin}${lessonPath}?ll_from_hidden_categories=1`);
  await expect(page.getByText('Apple', { exact: true })).toBeVisible();
  const lessonToggle = page.locator('[data-ll-vocab-lesson-hidden-toggle]');
  const lessonStatus = page.locator('[data-ll-vocab-lesson-hidden-status]');
  await expect(lessonToggle).toHaveAccessibleName('Unhide lesson');
  await lessonToggle.click();
  await expect(lessonToggle).toHaveAccessibleName('Hide lesson');
  await expect(lessonStatus).toHaveText('Lesson unhidden.');
  await lessonToggle.click();
  await expect(lessonToggle).toHaveAccessibleName('Unhide lesson');
  await lessonToggle.click();
  await expect(lessonToggle).toHaveAccessibleName('Hide lesson');

  await page.getByRole('link', { name: 'Hidden Categories' }).click();
  await expect(page).toHaveURL(`${origin}${hiddenPath}`);
  await expect(fruit).toHaveCount(0);
  await expect(animals).toBeVisible();
  expect(mutations).toEqual(['0', '0', '1', '0', '1', '0'].map((hidden) => ({
    action: 'll_user_study_set_category_hidden', category_id: '11', hidden,
    nonce: 'study-nonce', wordset_id: '77'
  })));
});

test('failed pages retry the same IDs and append in place after visibility changes', async ({ page }) => {
  const requests = [];
  const markup = renderHiddenList(new Set([12])).match(/<article[\s\S]*?<\/article>/)[0];
  await page.route(`${origin}/**`, async route => {
    const request = route.request();
    const { pathname } = new URL(request.url());
    if (Object.hasOwn(scripts, pathname)) {
      await route.fulfill({ contentType: 'application/javascript', body: scripts[pathname] });
    } else if (pathname === hiddenPath) {
      await route.fulfill({ contentType: 'text/html', body: renderHiddenList(new Set([11]), {
        remaining: [13, 12], batchSize: 2, previewLimit: 2
      }) });
    } else if (pathname === '/wp-admin/admin-ajax.php') {
      const post = new URLSearchParams(request.postData());
      if (post.get('action') === 'll_user_study_set_category_hidden') {
        const hidden = post.get('hidden') === '1';
        await route.fulfill({ json: { success: true, data: { hidden, ignored_category_ids: hidden ? [11, 12] : [12] } } });
        return;
      }
      expect(post.get('action')).toBe('ll_tools_wordset_page_hidden_cards');
      requests.push(post.getAll('category_ids[]'));
      if (requests.length === 1) {
        await route.fulfill({ status: 503, json: { success: false } });
      } else {
        // The cap dropped and the next category is no longer accessible.
        const html = requests.length === 2 ? '' : markup;
        await route.fulfill({ json: { success: true, data: { html, consumed: 1 } } });
      }
    } else {
      await route.abort();
    }
  });
  await page.goto(`${origin}${hiddenPath}`);
  const first = page.locator('[data-ll-hidden-row]').first();
  await first.getByRole('button', { name: 'Unhide Fruit' }).click();
  await expect(first).toHaveAttribute('data-hidden', '0');
  await page.getByRole('button', { name: 'Load more' }).click();
  await expect(page.locator('[data-ll-hidden-load-status]')).toHaveText('Unable to load.');
  await page.getByRole('button', { name: 'Retry' }).click();
  await page.getByRole('button', { name: 'Load more' }).click();
  await expect(page.locator('[data-ll-hidden-pager]')).toBeHidden();
  expect(requests).toEqual([['13', '12'], ['13', '12'], ['12']]);
  await expect(first).toHaveAttribute('data-hidden', '0');
  await expect(page.locator('[data-ll-hidden-row] h2')).toHaveText(['Fruit', 'Animals']);
  await page.getByRole('button', { name: 'Unhide Animals' }).click();
  await expect(page.getByRole('button', { name: 'Hide Animals', exact: true })).toBeVisible();
  await first.getByRole('button', { name: 'Hide Fruit', exact: true }).click();
  await expect(first).toHaveAttribute('data-hidden', '1');
});

test('lesson visibility retries only bounded pre-write lock refusals', async ({ page }) => {
  const mutations = [];
  const lockRefusal = (retryAfter) => ({
    status: 503,
    json: { success: false, data: {
      code: 'user_data_mutation_lock_unavailable', retryable: true, retry_after: retryAfter, message: 'Please try again.'
    } }
  });
  const replies = [
    lockRefusal(2),
    { json: { success: true, data: { hidden: false } } },
    lockRefusal(1), lockRefusal(1), lockRefusal(1), lockRefusal(1),
    { status: 503, json: { success: false, data: {
      code: 'source_incomplete', retryable: true, retry_after: 1, message: 'Unable to verify the change.'
    } } },
    lockRefusal(6)
  ];
  await page.route(`${origin}/**`, async route => {
    const request = route.request();
    const { pathname } = new URL(request.url());
    if (Object.hasOwn(scripts, pathname)) {
      await route.fulfill({ contentType: 'application/javascript', body: scripts[pathname] });
    } else if (pathname === lessonPath) {
      await route.fulfill({ contentType: 'text/html', body: renderLesson(true) });
    } else if (pathname === '/wp-admin/admin-ajax.php') {
      const reply = replies[mutations.length];
      mutations.push(Object.fromEntries(new URLSearchParams(request.postData() || '')));
      await route.fulfill(reply || { status: 500 });
    } else {
      await route.abort();
    }
  });

  await page.goto(`${origin}${lessonPath}`);
  await page.evaluate(() => new Promise(resolve => jQuery(() => {
    window.completedVisibilityRequests = 0;
    jQuery(document).on('ajaxComplete', () => { window.completedVisibilityRequests += 1; });
    resolve();
  })));
  const now = new Date('2026-12-04T12:00:00Z');
  await page.clock.install({ time: now });
  await page.clock.pauseAt(new Date(now.getTime() + 5000));
  const waitForRequests = (count) => expect.poll(() => page.evaluate(() => window.completedVisibilityRequests)).toBe(count);
  const toggle = page.locator('[data-ll-vocab-lesson-hidden-toggle]');
  const status = page.locator('[data-ll-vocab-lesson-hidden-status]');

  await toggle.click();
  await waitForRequests(1);
  await expect(toggle).toHaveAttribute('aria-disabled', 'true');
  await expect(toggle).toHaveAccessibleName('Unhide lesson');
  await expect(status).toHaveText('Saving…');
  await page.clock.runFor(1999);
  expect(mutations).toHaveLength(1);
  await page.clock.runFor(1);
  await waitForRequests(2);
  await expect(toggle).toHaveAccessibleName('Hide lesson');
  await expect(status).toHaveText('Lesson unhidden.');
  expect(mutations[1]).toEqual(mutations[0]);

  await toggle.click();
  await waitForRequests(3);
  for (let count = 4; count <= 6; count += 1) {
    await page.clock.runFor(1000);
    await waitForRequests(count);
  }
  await expect(toggle).toBeEnabled();
  await expect(toggle).toHaveAttribute('data-hidden', '0');
  await expect(status).toHaveText('Please try again.');
  await page.clock.runFor(1000);
  expect(mutations).toHaveLength(6);

  await toggle.click();
  await waitForRequests(7);
  await expect(status).toHaveText('Unable to verify the change.');
  await page.clock.runFor(1000);
  expect(mutations).toHaveLength(7);

  await toggle.click();
  await waitForRequests(8);
  await expect(status).toHaveText('Please try again.');
  await page.clock.runFor(6000);
  expect(mutations).toHaveLength(8);
  await expect(toggle).toHaveAttribute('data-hidden', '0');
});
