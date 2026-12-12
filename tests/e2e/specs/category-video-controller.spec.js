const { test, expect } = require('@playwright/test');
const path = require('node:path');

const controller = path.resolve(__dirname, '../../../js/category-video-export.js');

async function mountController(page, { pages = 1 } = {}) {
  await page.route('https://video-fixture.test/**', async route => {
    if (route.request().url().endsWith('.svg')) return route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"/>' });
    if (route.request().url().endsWith('/admin-ajax.php')) {
      const fields = new URLSearchParams(route.request().postData());
      const mode = await page.evaluate(() => window.requestFailure);
      if (mode === 'network') return route.abort('failed');
      if (mode === 'html') return route.fulfill({ contentType: 'text/html', body: '<h1>Upstream error</h1>' });
      if (mode === 'server') return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ success: false, data: { message: 'Sunucu yeniden denemeni istiyor.' } }) });
      let data;
      if (fields.get('action') === 'll_tools_category_video_sources') {
        data = fields.get('category_id') ? { speakers: [] }
          : fields.get('wordset_id') ? { categories: [{ id: 2, name: 'Fruit' }] }
            : { wordsets: [{ id: 1, name: 'Vocabulary' }] };
      } else {
        const start = Number(fields.get('cursor'));
        data = {
          items: Array.from({ length: 25 }, (_, index) => ({ id: start + index + 1, text: `Word ${start + index + 1}`, image_url: 'https://video-fixture.test/image.svg', audio_url: 'https://video-fixture.test/audio.wav' })),
          skipped: [], has_more: start + 25 < pages * 25, next_cursor: start + 25
        };
        if (mode === 'stalled-cursor') {
          data.next_cursor = start;
          data.skipped = [{ id: 999, text: 'Uncommitted skipped item' }];
        }
      }
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data }) });
    }
    return route.fulfill({ contentType: 'text/html', body: `<!doctype html><div id="ll-category-video">
      <label>Word set<select id="ll-video-wordset"></select></label><label>Category<select id="ll-video-category"></select></label><label>Speaker<select id="ll-video-speaker"></select></label>
      <button id="ll-video-load">Load</button><button id="ll-video-retry-sources">Retry sources</button>
      <fieldset id="ll-video-word-section" hidden>
        <button id="ll-video-select-all">All</button><button id="ll-video-select-none">None</button><span id="ll-video-count"></span>
        <ol id="ll-video-words"></ol><details id="ll-video-skipped"><summary></summary><ul></ul></details><p id="ll-video-page-status"></p><button id="ll-video-more">More</button>
      </fieldset>
      <fieldset id="ll-video-settings"><label>Title<input id="ll-video-title"></label><label>Shape<select id="ll-video-layout"><option value="portrait">Portrait</option></select></label><label>Repeats<select id="ll-video-repeats"><option value="1">Once</option></select></label><label>Pause<input id="ll-video-gap" value="1"></label><label>Thinking time<input id="ll-video-recall" value="0"></label><label><input id="ll-video-show-text" type="checkbox" checked>Written word</label></fieldset>
      <canvas id="ll-video-canvas"></canvas><button id="ll-video-prepare">Prepare</button><button id="ll-video-play">Play</button><button id="ll-video-record">Create</button><button id="ll-video-stop">Stop</button>
      <progress id="ll-video-progress"></progress><p id="ll-video-status"></p><div id="ll-video-result" hidden><p id="ll-video-result-note" hidden>Earlier selection and settings</p><video></video><a id="ll-video-download"></a><div id="ll-video-result-settings"></div></div>
    </div>` });
  });
  await page.goto('https://video-fixture.test/');
  await page.evaluate(() => {
    const revoked = [];
    const revoke = URL.revokeObjectURL.bind(URL);
    URL.revokeObjectURL = url => { revoked.push(url); revoke(url); };
    window.revokedVideos = revoked;
    window.llCategoryVideo = { ajaxUrl: '/admin-ajax.php', nonce: 'fixture', strings: {
      errors: { recording_failed: 'Video oluşturulamadı.' }, requestError: 'Kategori yüklenemedi. Yeniden dene.', canceled: 'Durduruldu.',
      chooseWordset: 'Choose word set', chooseCategory: 'Choose category', allSpeakers: 'Any speaker', loading: 'Loading', chooseWords: 'Choose words',
      selection: '%1$d / %2$d', limit: 'Limit', complete: 'Complete', more: 'More', skipped: '%d skipped', skipReasons: { unavailable: 'Unavailable' },
      changed: 'Changed', moveUp: 'Up', moveDown: 'Down', preparing: '%1$d / %2$d', ready: '%1$d words %2$s', playing: '%1$s / %2$s', recording: '%1$s / %2$s', download: 'Download %s', finished: 'Finished'
    } };
    window.LLToolsCategoryVideoRenderer = { create: () => ({
      prepare: async items => {
        if (window.holdPrepare) await new Promise(resolve => { window.finishPrepare = resolve; });
        return { itemCount: items.length, duration: 1 };
      }, dispose() {}, cancel() {},
      play: async () => {
        if (window.nextRender === 'fail') throw Object.assign(new Error('native encoder detail'), { code: 'recording_failed' });
        if (window.nextRender === 'cancel') throw Object.assign(new Error(), { code: 'canceled' });
        return { blob: new Blob([window.nextRender || 'first output']), extension: 'webm' };
      }
    }) };
  });
  await page.addScriptTag({ path: controller });
  await expect(page.locator('#ll-video-wordset option')).toHaveCount(2);
  await page.selectOption('#ll-video-wordset', '1');
  await expect(page.locator('#ll-video-category option')).toHaveCount(2);
  await page.selectOption('#ll-video-category', '2');
  await expect(page.locator('#ll-video-load')).toBeEnabled();
}

test('category video localizes native network and parser errors but preserves structured server feedback', async ({ page }) => {
  await mountController(page);
  for (const failure of ['network', 'html', 'server']) {
    await page.evaluate(value => { window.requestFailure = value; }, failure);
    await page.click('#ll-video-load');
    await expect(page.locator('#ll-video-status')).toHaveText(failure === 'server' ? 'Sunucu yeniden denemeni istiyor.' : 'Kategori yüklenemedi. Yeniden dene.');
    await expect(page.locator('#ll-video-load')).toBeEnabled();
  }
});

test('category video retains completed bytes and original settings through failed and canceled replacements', async ({ page }) => {
  await mountController(page);
  await page.click('#ll-video-load');
  await expect(page.locator('#ll-video-words li')).toHaveCount(25);
  await page.click('#ll-video-prepare');
  await page.click('#ll-video-record');
  await expect(page.locator('#ll-video-result')).toBeVisible();
  const original = await page.locator('#ll-video-download').getAttribute('href');
  await page.fill('#ll-video-title', 'Another draft');
  await expect(page.locator('#ll-video-result-note')).toBeVisible();
  await expect(page.locator('#ll-video-result-settings')).not.toContainText('Another draft');
  await page.click('#ll-video-prepare');
  for (const outcome of ['fail', 'cancel']) {
    await page.evaluate(value => { window.nextRender = value; }, outcome);
    await page.click('#ll-video-record');
    await expect(page.locator('#ll-video-status')).toHaveText(outcome === 'fail' ? 'Video oluşturulamadı.' : 'Durduruldu.');
    await expect(page.locator('#ll-video-download')).toHaveAttribute('href', original);
    expect(await page.evaluate(url => fetch(url).then(response => response.text()), original)).toBe('first output');
    expect(await page.evaluate(() => window.revokedVideos)).toEqual([]);
  }
  await page.evaluate(() => { window.nextRender = 'replacement'; });
  await page.click('#ll-video-record');
  await expect(page.locator('#ll-video-result-note')).toBeHidden();
  await expect(page.locator('#ll-video-result-settings')).toContainText('Another draft');
  expect(await page.evaluate(() => window.revokedVideos)).toEqual([original]);
  const current = await page.locator('#ll-video-download').getAttribute('href');
  expect(await page.evaluate(url => fetch(url).then(response => response.text()), current)).toBe('replacement');
});

test('category video appends candidate rows once and reorders existing controls without losing selection or focus', async ({ page }) => {
  await mountController(page, { pages: 40 });
  await page.evaluate(() => {
    window.createdWordRows = 0;
    new MutationObserver(records => {
      for (const record of records) for (const node of record.addedNodes) if (node.matches?.('.ll-video-word')) window.createdWordRows++;
    }).observe(document.querySelector('#ll-video-words'), { childList: true });
  });
  await page.click('#ll-video-load');
  await expect(page.locator('#ll-video-words li')).toHaveCount(25);
  await page.evaluate(() => { window.firstWordRow = document.querySelector('#ll-video-words li'); });
  for (let batch = 1; batch < 40; batch++) {
    await page.click('#ll-video-more');
    await expect(page.locator('#ll-video-words li')).toHaveCount((batch + 1) * 25);
  }
  expect(await page.evaluate(() => window.createdWordRows)).toBe(1000);
  expect(await page.evaluate(() => window.firstWordRow === document.querySelector('#ll-video-words li'))).toBe(true);
  await page.evaluate(() => {
    window.wordDisabledWrites = 0;
    window.selectionWrites = 0;
    const words = document.querySelector('#ll-video-words');
    const checked = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'checked');
    Object.defineProperty(HTMLInputElement.prototype, 'checked', {
      ...checked,
      set(value) {
        if (words.contains(this)) window.selectionWrites++;
        checked.set.call(this, value);
      }
    });
    for (const prototype of [HTMLInputElement.prototype, HTMLButtonElement.prototype]) {
      const disabled = Object.getOwnPropertyDescriptor(prototype, 'disabled');
      Object.defineProperty(prototype, 'disabled', {
        ...disabled,
        set(value) {
          if (words.contains(this)) window.wordDisabledWrites++;
          disabled.set.call(this, value);
        }
      });
    }
  });
  await page.locator('#ll-video-words li').first().locator('button').nth(1).click();
  await expect(page.locator('#ll-video-words li').nth(1).locator('strong')).toHaveText('Word 1');
  await expect(page.locator('#ll-video-words li').nth(1).locator('button').nth(1)).toBeFocused();
  await page.click('#ll-video-select-none');
  await expect(page.locator('#ll-video-words input:checked')).toHaveCount(0);
  await page.click('#ll-video-select-all');
  await expect(page.locator('#ll-video-words input:checked')).toHaveCount(30);
  await page.click('#ll-video-select-all');
  expect(await page.evaluate(() => window.selectionWrites)).toBe(60);
  await expect(page.locator('#ll-video-words li').nth(30).locator('input')).not.toBeChecked();
  await page.evaluate(() => { window.holdPrepare = true; });
  await page.click('#ll-video-prepare');
  const first = page.locator('#ll-video-words li').first();
  await expect(first.locator('input')).toBeDisabled();
  await expect(first.locator('button').first()).toBeDisabled();
  await expect(page.locator('#ll-video-select-none')).toBeDisabled();
  await page.evaluate(() => window.finishPrepare());
  await expect(first.locator('input')).toBeEnabled();
  await expect(first.locator('button').first()).toBeEnabled();
  await expect(page.locator('#ll-video-words input:checked')).toHaveCount(30);
  expect(await page.evaluate(() => window.wordDisabledWrites)).toBe(0);
});

test('category video retains the last accepted page when a continuation cursor stalls', async ({ page }) => {
  await mountController(page, { pages: 3 });
  await page.click('#ll-video-load');
  const rows = page.locator('#ll-video-words li');
  await expect(rows).toHaveCount(25);
  await rows.first().locator('input').uncheck();

  await page.evaluate(() => { window.requestFailure = 'stalled-cursor'; });
  await page.click('#ll-video-more');
  await expect(page.locator('#ll-video-status')).toHaveText('Kategori yüklenemedi. Yeniden dene.');
  await expect(page.locator('#ll-video-count')).toHaveText('24 / 25');
  await expect(page.locator('#ll-video-skipped')).toBeHidden();

  await page.evaluate(() => { window.requestFailure = ''; });
  await page.click('#ll-video-more');
  await expect(rows).toHaveCount(50);
  await expect(rows.nth(25).locator('strong')).toHaveText('Word 26');
  await expect(rows.first().locator('input')).not.toBeChecked();
  await expect(page.locator('#ll-video-count')).toHaveText('30 / 50');
  await expect(page.locator('#ll-video-skipped')).toBeHidden();
});

test('a failed page read preserves the prepared video, its selection and its order', async ({ page }) => {
  await mountController(page, {pages: 3});
  await page.click('#ll-video-load');
  const rows = page.locator('#ll-video-words li');
  await expect(rows).toHaveCount(25);
  await rows.first().locator('input').uncheck();
  await rows.nth(1).getByRole('button').first().click();
  const order = await rows.locator('strong').allTextContents();
  await page.click('#ll-video-prepare');
  await expect(page.locator('#ll-video-record')).toBeEnabled();

  await page.evaluate(() => { window.requestFailure = 'network'; });
  for (const action of ['more', 'load']) {
    await page.click('#ll-video-' + action);
    await expect(page.locator('#ll-video-status')).toHaveText('Kategori yüklenemedi. Yeniden dene.');
    await expect(page.locator('#ll-video-count')).toHaveText('24 / 25');
    expect(await rows.locator('strong').allTextContents()).toEqual(order);
    await expect(page.locator('#ll-video-record')).toBeEnabled({timeout: 2000});
  }

  await page.evaluate(() => { window.requestFailure = ''; });
  await page.click('#ll-video-more');
  await expect(rows).toHaveCount(50);
  await expect(page.locator('#ll-video-record')).toBeDisabled();
  await page.click('#ll-video-prepare');
  await page.click('#ll-video-more');
  await expect(rows).toHaveCount(75);
  await expect(page.locator('#ll-video-record')).toBeEnabled();
});
