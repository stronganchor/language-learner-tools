const { test, expect } = require('@playwright/test');
const { setTimeout: delay } = require('node:timers/promises');
const {
  createSameOriginImageTracker,
  exerciseWordsetSearch,
  fillWordsetSearchAndWait,
  navigateViaMostLessonsWordsetButton,
  waitForQuizReady
} = require('../live-smoke/ui-readiness');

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

test('live smoke waits for the original wordset navigation and destination readiness', async ({ page }) => {
  const destination = origin + '/larger/';
  const documentStarted = deferred();
  const releaseDocument = deferred();
  const scriptStarted = deferred();
  const releaseScript = deferred();
  const documentRequests = [];
  const failures = [];
  page.on('request', request => {
    if (request.isNavigationRequest() && request.url() !== origin + '/') {
      documentRequests.push(request.url());
    }
  });
  page.on('requestfailed', request => failures.push(request.url()));
  await page.route(origin + '/', route => route.fulfill({
    contentType: 'text/html',
    body: `
      <a hidden class="ll-wordset-buttons-shortcode__button" href="/hidden/">Hidden</a>
      <a class="ll-wordset-buttons-shortcode__button" href="/smaller/">
        A smaller wordset <span class="ll-wordset-buttons-shortcode__count">0</span>
      </a>
      <a class="ll-wordset-buttons-shortcode__button" href="/larger/" data-ll-wordset-card-state="hydrating">
        Larger <span class="ll-wordset-buttons-shortcode__count"></span>
      </a>
    `
  }));
  await page.route(destination, async route => {
    documentStarted.resolve();
    await releaseDocument.promise;
    await route.fulfill({
      contentType: 'text/html',
      body: '<script defer src="/ready.js"></script><h1>Larger wordset</h1>'
    });
  });
  await page.route(origin + '/ready.js', async route => {
    scriptStarted.resolve();
    await releaseScript.promise;
    await route.fulfill({
      contentType: 'application/javascript',
      body: 'document.body.dataset.ready = "true";'
    });
  });

  await page.goto(origin + '/');
  let navigationSettled = false;
  const navigation = navigateViaMostLessonsWordsetButton(page, {
    navigationTimeoutMs: 16000,
    settleMs: 1
  }).then(result => {
    navigationSettled = true;
    return { result };
  }, error => {
    navigationSettled = true;
    return { error };
  });
  try {
    await nextPaints(page);
    expect(documentRequests).toEqual([]);
    await page.getByRole('link', { name: 'Larger' }).evaluate((link) => {
      link.querySelector('span').textContent = '12';
      link.dataset.llWordsetCardState = 'ready';
    });
    await expect.poll(() => documentRequests).toEqual([destination]);
    await documentStarted.promise;
    // Hold the clicked request past the former eight-second replacement GET.
    await delay(8500);
    expect(navigationSettled).toBe(false);
    expect(documentRequests).toEqual([destination]);
    expect(failures).toEqual([]);
    releaseDocument.resolve();
    await scriptStarted.promise;
    await expect(page.getByRole('heading', { name: 'Larger wordset' })).toBeAttached();
    expect(navigationSettled).toBe(false);
    releaseScript.resolve();
    const { result, error } = await navigation;
    if (error) {
      throw error;
    }
    expect(result).toMatchObject({ selectedLessonCount: 12, selectedHref: destination, finalUrl: destination });
    await expect(page.locator('body')).toHaveAttribute('data-ready', 'true');
    expect(documentRequests).toEqual([destination]);
    expect(failures).toEqual([]);
  } finally {
    releaseDocument.resolve();
    releaseScript.resolve();
  }
});

test('live smoke navigation times out when the clicked wordset link does not navigate', async ({ page }) => {
  const destination = origin + '/wordset/';
  await page.route(origin + '/', route => route.fulfill({
    contentType: 'text/html',
    body: `
      <a class="ll-wordset-buttons-shortcode__button" href="/wordset/"
        onclick="event.preventDefault(); this.dataset.clicked = 'true'">
        Wordset <span class="ll-wordset-buttons-shortcode__count">1</span>
      </a>
    `
  }));
  let destinationRequests = 0;
  await page.route(destination, route => {
    destinationRequests += 1;
    return route.fulfill({ contentType: 'text/html', body: '<h1>Unexpected direct navigation</h1>' });
  });
  await page.goto(origin + '/');

  await expect(navigateViaMostLessonsWordsetButton(page, { navigationTimeoutMs: 1000, settleMs: 1 }))
    .rejects.toThrow(/timeout|did not navigate/i);
  await expect(page.getByRole('link')).toHaveAttribute('data-clicked', 'true');
  await expect(page).toHaveURL(origin + '/');
  expect(destinationRequests).toBe(0);
});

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

test('live smoke keeps the quiz open through first-card reveal and pending images', async ({ page }) => {
  const releaseImage = deferred();
  const imageStarted = deferred();
  const failures = [];
  page.on('requestfailed', request => failures.push(request.url()));
  await page.route(origin + '/answer.png', async route => {
    imageStarted.resolve();
    await releaseImage.promise;
    await route.fulfill({ contentType: 'image/png', body: pixel });
  });
  await page.setContent(`
    <div id="popup">
      <div id="ll-tools-flashcard-header">Ready header</div>
      <div id="ll-tools-flashcard"></div>
      <button id="close">Close</button>
    </div>
    <script>document.querySelector('#close').addEventListener('click', () => document.querySelector('#popup').remove());</script>
  `);
  const popup = page.locator('#popup');
  const tracker = createSameOriginImageTracker(page, origin);
  try {
    await expect(waitForQuizReady(popup, tracker, { timeout: 200 })).rejects.toThrow('Quiz preparation did not finish');
    await popup.locator('#ll-tools-flashcard').evaluate(grid => {
      grid.parentNode.classList.add('ll-round-media-pending');
      grid.innerHTML = '<div class="flashcard-container">Answer</div>';
    });
    await expect(waitForQuizReady(popup, tracker, { timeout: 200 })).rejects.toThrow('Quiz preparation did not finish');
    await popup.evaluate((root, src) => {
      const img = new Image();
      img.src = src;
      root.querySelector('.flashcard-container').append(img);
      root.classList.remove('ll-round-media-pending');
    }, origin + '/answer.png');
    await imageStarted.promise;
    const closeWhenReady = (async () => {
      await waitForQuizReady(popup, tracker, { timeout: 3000 });
      await popup.locator('#close').click();
    })();
    await delay(300);
    await expect(popup).toBeVisible();
    releaseImage.resolve();
    await closeWhenReady;
    await expect(popup).toBeHidden();
    expect(failures).toEqual([]);
  } finally {
    releaseImage.resolve();
    tracker.dispose();
  }
});

test('live smoke accepts a self-check round and preserves failed quiz images for the network audit', async ({ page }) => {
  const tracker = createSameOriginImageTracker(page, origin);
  const failures = [];
  page.on('requestfailed', request => failures.push({ url: request.url(), error: request.failure().errorText }));
  await page.route(origin + '/broken-quiz.png', route => route.abort('failed'));
  try {
    await page.setContent(`
      <div id="popup">
        <div id="ll-tools-flashcard-header">Ready header</div>
        <div id="ll-tools-flashcard"><div class="ll-study-check-round">Prompt<img src="${origin}/broken-quiz.png"></div></div>
      </div>
    `, { waitUntil: 'domcontentloaded' });
    await waitForQuizReady(page.locator('#popup'), tracker, { timeout: 3000 });
    expect(failures).toEqual([{ url: origin + '/broken-quiz.png', error: 'net::ERR_FAILED' }]);
  } finally {
    tracker.dispose();
  }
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
    await expect(waitForQuizReady(page.locator('#popup'), tracker, { timeout: 200 })).rejects.toThrow('Quiz preparation did not finish');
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

test('live smoke searches curriculum lessons and restores the original levels', async ({ page }) => {
  const restoreSelector = '[data-ll-wordset-page][data-ll-level-view="home"] [data-ll-level-card]';
  const releasePreview = deferred();
  const previewStarted = deferred();
  await page.route(origin + '/', route => route.fulfill({
    contentType: 'text/html',
    body: `
      <main data-ll-wordset-page data-ll-level-view="home">
        <input id="ll-wordset-page-search-input" type="search">
        <section id="levels" hidden>
          <article data-ll-level-card="1">Level 1</article>
          <article data-ll-level-card="2">Level 2</article>
        </section>
        <article class="ll-wordset-card" hidden>Animals lesson</article>
        <p data-ll-wordset-page-search-empty hidden>No lessons found</p>
        <button data-ll-wordset-page-search-error hidden>Retry</button>
      </main>
      <script>
        window.queries = [];
        const root = document.querySelector('[data-ll-wordset-page]');
        const levels = document.querySelector('#levels');
        const lesson = document.querySelector('.ll-wordset-card');
        const empty = document.querySelector('[data-ll-wordset-page-search-empty]');
        document.querySelector('input').addEventListener('input', ({ target }) => {
          const query = target.value;
          const matches = query === 'Animals';
          window.queries.push(query);
          root.classList.add('is-category-search-loading');
          setTimeout(() => {
            root.dataset.llLevelView = query === '' ? 'home' : 'search';
            levels.hidden = query !== '';
            lesson.hidden = !matches;
            empty.hidden = query === '' || matches;
            if (matches) {
              const image = new Image();
              image.src = '/lesson-preview.png';
              lesson.append(image);
            } else {
              lesson.querySelector('img')?.remove();
            }
            root.classList.remove('is-category-search-loading');
          }, 25);
        });
      </script>
    `
  }));
  await page.route(origin + '/lesson-preview.png', async route => {
    previewStarted.resolve();
    await releasePreview.promise;
    await route.fulfill({ contentType: 'image/png', body: pixel });
  });

  const tracker = createSameOriginImageTracker(page, origin);
  const levels = page.locator(restoreSelector);
  const lesson = page.locator('.ll-wordset-card');
  let matchCallbacks = 0;
  try {
    await page.goto(origin + '/');
    await expect(levels.first()).toBeHidden();
    await expect(lesson).toBeHidden();

    const search = exerciseWordsetSearch(page, { headings: [] }, {
      wordsetSearchProbe: 'Animals',
      wordsetSearchRestoreSelector: restoreSelector
    }, tracker, {
      async onMatch() {
        matchCallbacks += 1;
        await expect(lesson).toBeVisible();
        await expect(lesson.locator('img')).toHaveJSProperty('complete', true);
        await expect(levels.first()).toBeHidden();
        expect(await page.evaluate(() => window.queries)).toEqual(['Animals']);
      }
    });
    const hydrateLevelsAndWaitForPreview = async () => {
      await nextPaints(page);
      expect(await page.evaluate(() => window.queries)).toEqual([]);
      await page.locator('#levels').evaluate(section => { section.hidden = false; });
      await previewStarted.promise;
    };
    await Promise.race([hydrateLevelsAndWaitForPreview(), search]);
    await nextPaints(page);
    expect(matchCallbacks).toBe(0);
    releasePreview.resolve();

    expect(await search).toEqual({
      probe: 'Animals',
      initialVisibleCardCount: 0,
      filteredVisibleCardCount: 1,
      noMatchVisibleCardCount: 0,
      searchOutcome: 'empty',
      restoredVisibleCardCount: 0,
      restoreSelector,
      initialVisibleRestoreCount: 2,
      restoredVisibleRestoreCount: 2
    });
    expect(matchCallbacks).toBe(1);
    expect(await page.evaluate(() => window.queries)).toEqual(['Animals', '__codex_live_smoke_no_match__', '']);
    await expect(page.locator('[data-ll-wordset-page]')).toHaveAttribute('data-ll-level-view', 'home');
    await expect(levels.first()).toBeVisible();
    await expect(levels.last()).toBeVisible();
    await expect(lesson).toBeHidden();
    await expect(page.locator('[data-ll-wordset-page-search-empty]')).toBeHidden();
  } finally {
    releasePreview.resolve();
    tracker.dispose();
  }
});
