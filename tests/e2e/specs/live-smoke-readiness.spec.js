const { test, expect } = require('@playwright/test');
const { createSameOriginImageTracker, waitForQuizReady, fillWordsetSearchAndWait } = require('../live-smoke/ui-readiness');

const origin = 'https://smoke-readiness.test';
const pixel = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6sJkAAAAASUVORK5CYII=', 'base64');

function deferred() {
  let resolve;
  const promise = new Promise(done => { resolve = done; });
  return { promise, resolve };
}

async function nextPaints(page) {
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
}

test('live smoke lets existing images finish before search removes their DOM nodes', async ({ page }) => {
  const releaseImage = deferred();
  const imageStarted = deferred();
  const failures = [];
  page.on('requestfailed', request => failures.push(request.failure().errorText));
  await page.route(origin + '/**', async route => {
    if (route.request().resourceType() === 'image') {
      imageStarted.resolve();
      await releaseImage.promise;
      await route.fulfill({ contentType: 'image/png', body: pixel });
      return;
    }
    await route.fulfill({ contentType: 'text/html', body: `
      <input id="search"><div id="cards"><img src="/slow.png"></div>
      <script>document.querySelector('#search').addEventListener('input', () => document.querySelector('#cards').replaceChildren());</script>
    ` });
  });
  const tracker = createSameOriginImageTracker(page, origin);
  try {
    await page.goto(origin + '/', { waitUntil: 'domcontentloaded' });
    await imageStarted.promise;
    let searchChanged = false;
    const search = (async () => {
      await tracker.waitForIdle({ timeout: 3000 });
      await page.locator('#search').fill('no match');
      searchChanged = true;
    })();
    await nextPaints(page);
    expect(searchChanged).toBe(false);
    await expect(page.locator('#cards img')).toHaveCount(1);
    releaseImage.resolve();
    await search;
    await expect(page.locator('#cards img')).toHaveCount(0);
    expect(failures).toEqual([]);
  } finally {
    releaseImage.resolve();
    tracker.dispose();
  }
});

test('live smoke restarts its stable image-idle window when another image starts', async ({ page }) => {
  const releaseLateImage = deferred();
  const lateImageStarted = deferred();
  await page.route(origin + '/**', async route => {
    lateImageStarted.resolve();
    await releaseLateImage.promise;
    await route.fulfill({ contentType: 'image/png', body: pixel });
  });
  await page.setContent('<div id="images"></div>');
  const tracker = createSameOriginImageTracker(page, origin);
  try {
    let idleResolved = false;
    const idle = tracker.waitForIdle({ timeout: 3000 }).then(() => { idleResolved = true; });
    await page.evaluate(url => {
      setTimeout(() => {
        const image = new Image();
        image.src = url;
        document.querySelector('#images').append(image);
      }, 20);
    }, origin + '/late.png');
    await lateImageStarted.promise;
    await nextPaints(page);
    expect(idleResolved).toBe(false);
    releaseLateImage.resolve();
    await idle;
    await expect(page.locator('#images img')).toHaveJSProperty('complete', true);
  } finally {
    releaseLateImage.resolve();
    tracker.dispose();
  }
});

test('live smoke image waiting preserves failures for the strict network audit', async ({ page }) => {
  const failures = [];
  page.on('requestfailed', request => failures.push({ url: request.url(), error: request.failure().errorText }));
  await page.route(origin + '/broken.png', route => route.abort('failed'));
  const tracker = createSameOriginImageTracker(page, origin);
  try {
    await page.setContent(`<img src="${origin}/broken.png">`);
    await tracker.waitForIdle({ timeout: 3000 });
    expect(failures).toEqual([{ url: origin + '/broken.png', error: 'net::ERR_FAILED' }]);
  } finally {
    tracker.dispose();
  }
});

test('live smoke waits for the ready header before closing a popup without legacy controls', async ({ page }) => {
  await page.setContent(`
    <div id="popup" class="loading">
      <div id="ll-tools-flashcard-header" style="display:none">Ready quiz</div>
      <button id="close">Close</button>
    </div>
    <script>document.querySelector('#close').addEventListener('click', () => document.querySelector('#popup').hidden = true);</script>
  `);
  const closeWhenReady = (async () => {
    await waitForQuizReady(page, { timeout: 3000 });
    await page.locator('#close').click();
  })();
  await nextPaints(page);
  await expect(page.locator('#popup')).toBeVisible();
  await expect(page.locator('#ll-tools-mode-switcher-wrap, #ll-tools-mode-switcher, #ll-tools-mode-menu')).toHaveCount(0);
  await page.locator('#ll-tools-flashcard-header').evaluate(header => { header.style.display = ''; });
  await closeWhenReady;
  await expect(page.locator('#popup')).toBeHidden();
});

test('live smoke readiness deadlines preserve a pending loader and in-flight request', async ({ page }) => {
  const releaseImage = deferred();
  const imageStarted = deferred();
  let imageRequests = 0;
  const failures = [];
  page.on('requestfailed', request => failures.push(request.url()));
  await page.route(origin + '/pending.png', async route => {
    imageRequests += 1;
    imageStarted.resolve();
    await releaseImage.promise;
    await route.fulfill({ contentType: 'image/png', body: pixel });
  });
  const tracker = createSameOriginImageTracker(page, origin);
  try {
    await page.setContent(`
      <div id="popup" class="loading"><span role="status">Preparing quiz</span><div id="ll-tools-flashcard-header" style="display:none">Pending</div></div>
      <img src="${origin}/pending.png">
    `, { waitUntil: 'domcontentloaded' });
    await imageStarted.promise;
    await expect(waitForQuizReady(page, { timeout: 200 })).rejects.toThrow('Quiz preparation did not finish');
    await expect(tracker.waitForIdle({ timeout: 200 })).rejects.toThrow('Same-origin images did not settle');
    await expect(page.locator('#popup')).toBeVisible();
    await expect(page.locator('#popup')).toHaveClass('loading');
    await expect(page.locator('#ll-tools-flashcard-header')).toBeHidden();
    expect(imageRequests).toBe(1);
    expect(failures).toEqual([]);
    releaseImage.resolve();
    await tracker.waitForIdle({ timeout: 3000 });
  } finally {
    releaseImage.resolve();
    tracker.dispose();
  }
});

test('live smoke search deadline keeps the pending query instead of superseding it', async ({ page }) => {
  await page.setContent(`
    <div data-ll-wordset-page>
      <input id="ll-wordset-page-search-input" oninput="this.parentNode.classList.add('is-category-search-loading')">
      <div data-ll-wordset-page-search-error hidden>Retry</div>
    </div>
  `);
  await expect(fillWordsetSearchAndWait(page, 'Animals', { timeout: 200 }))
    .rejects.toThrow('Wordset search did not finish');
  await expect(page.locator('#ll-wordset-page-search-input')).toHaveValue('Animals');
  await expect(page.locator('[data-ll-wordset-page]')).toHaveClass('is-category-search-loading');
});

test('live smoke search readiness rejects an explicit Retry state', async ({ page }) => {
  await page.setContent(`
    <div data-ll-wordset-page>
      <input id="ll-wordset-page-search-input">
      <div data-ll-wordset-page-search-error>Retry</div>
    </div>
  `);
  await expect(fillWordsetSearchAndWait(page, 'Animals', { timeout: 200 }))
    .rejects.toThrow('Wordset search exposed Retry');
});
