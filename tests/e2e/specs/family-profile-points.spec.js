const { test, expect } = require('@playwright/test');
const path = require('node:path');

const scripts = path.resolve(__dirname, '../../../js');
const origin = 'https://family-points.test';
const viewer = 42;

function member(id, name, points, rank) {
  return {id, name, points, rank, leader: rank === 1 && points > 0, initial: name[0], avatarSymbol: '', avatarUrl: '', avatarCrop: []};
}

const starting = [member(7, 'Mina', 12, 1), member(viewer, 'Ada', 11, 2)];

function badge(row) {
  return `<span data-family-points-badge="${row.id}"><span class="ll-family-photo-frame"><span data-family-points-avatar-fallback>${row.initial}</span></span>
    <span data-family-points-crown ${row.leader ? '' : 'hidden'}>♛</span></span>`;
}

function listRow(row) {
  return `<li data-family-points-member="${row.id}" ${row.id === viewer ? 'aria-current="true"' : ''}>
    <span data-family-points-rank>${row.rank}</span>${badge(row)}
    <span data-family-points-name>${row.name}</span><span data-family-points-score>${row.points}</span></li>`;
}

function header({points = 11, animatedProfile = false} = {}) {
  const members = points > 12
    ? [member(viewer, 'Ada', points, 1), member(7, 'Mina', 12, 2)]
    : [starting[0], member(viewer, 'Ada', points, 2)];
  const animationScope = animatedProfile ? ' data-family-points-animate="1"' : '';
  return `<nav>${members.map(badge).join('')}
    <details class="ll-family-points" data-family-points data-viewer="${viewer}" data-endpoint="/points" data-nonce="family-nonce"${animationScope}>
      <summary>Family points <span data-family-points-total data-family-points-value="${points}">${points}</span></summary>
      <div data-family-points-panel>
        <input type="hidden" name="ll_locale" value="tr_TR">
        <input type="hidden" name="ll_locale_nonce" value="page-locale-nonce">
        <ol data-family-points-list>${members.map(listRow).join('')}</ol>
        <template data-family-points-row-template>${listRow(member(0, '', 0, 0))}</template>
        <div data-family-points-status hidden><span role="status">Points are temporarily unavailable.</span>
          <button type="button" data-family-points-retry>Try again</button></div>
      </div></details></nav>`;
}

async function openPage(page) {
  await page.route(origin + '/', route => route.fulfill({contentType: 'text/html', body: header() + header()}));
  await page.goto(origin);
  await page.addScriptTag({path: require.resolve('jquery')});
  await page.addScriptTag({path: path.join(scripts, 'family-points.js')});
}

async function openAnimatedWordset(page, currentPoints, {child = true} = {}) {
  await page.addInitScript(isChild => {
    window.coinSnapshots = [];
    window.childSoundCues = [];
    if (isChild) window.LLToolsChildFeedback = {play: cue => window.childSoundCues.push(cue)};
    const recordTotals = () => {
      const totals = Array.from(document.querySelectorAll('[data-family-points-total]'), label => Number(label.textContent));
      if (totals.length) window.coinSnapshots.push(totals);
    };
    const observer = new MutationObserver(recordTotals);
    observer.observe(document, {childList: true, subtree: true, characterData: true});
  }, child);
  await page.route(origin + '/jquery.js', route => route.fulfill({
    path: require.resolve('jquery'), contentType: 'application/javascript'
  }));
  await page.route(origin + '/family-points.js', route => route.fulfill({
    path: path.join(scripts, 'family-points.js'), contentType: 'application/javascript'
  }));
  const render = main => route => {
    const widget = header({points: currentPoints(), animatedProfile: true});
    const wordset = main ? '<main class="ll-wordset-page--main" data-ll-wordset-page data-ll-wordset-view="main" data-ll-wordset-id="77"></main>'
      : '<main class="ll-wordset-page--games" data-ll-wordset-page data-ll-wordset-view="games"></main>';
    return route.fulfill({contentType: 'text/html', body: widget + widget + wordset +
      '<script src="/jquery.js"></script><script src="/family-points.js"></script>'});
  };
  await page.route(origin + '/', render(true));
  await page.route(origin + '/games/', render(false));
  await page.goto(origin);
}

async function expectCoinCountUp(page, previous, current) {
  await expect(page.locator('[data-family-points-total]')).toHaveText([String(current), String(current)]);
  await expect(page.locator('[data-family-points-counting]')).toHaveCount(0);
  const snapshots = await page.evaluate(() => window.coinSnapshots);
  for (const index of [0, 1]) {
    expect(snapshots.some(totals => totals[index] === previous)).toBe(true);
    expect(snapshots.some(totals => totals[index] > previous && totals[index] < current)).toBe(true);
  }
}

test('a child sees points count up on return from the games page', async ({page}) => {
  let points = 11;
  await page.emulateMedia({reducedMotion: 'no-preference'});
  await openAnimatedWordset(page, () => points);
  await expect(page.locator('[data-family-points-total]')).toHaveText(['11', '11']);
  await expect(page.locator('[data-family-points-counting]')).toHaveCount(0);

  await page.goto(origin + '/games/');
  points = 37;
  await page.route(origin + '/points', route => route.fulfill({
    json: {success: true, data: {rows: [member(viewer, 'Ada', points, 1), member(7, 'Mina', 12, 2)]}}
  }));
  await page.evaluate(() => window.jQuery(document).trigger('lltools:progress-updated'));
  await expect(page.locator('[data-family-points-total]')).toHaveText(['37', '37']);
  await expect(page.locator('[data-family-points-counting]')).toHaveCount(0);
  await page.goto(origin);
  await expectCoinCountUp(page, 11, 37);
  expect(await page.evaluate(() => window.childSoundCues)).toEqual(['coin']);

  await page.reload();
  await expect(page.locator('[data-family-points-total]')).toHaveText(['37', '37']);
  await expect(page.locator('[data-family-points-counting]')).toHaveCount(0);
  expect((await page.evaluate(() => window.coinSnapshots.flat())).every(total => total === 37)).toBe(true);
  expect(await page.evaluate(() => window.childSoundCues)).toEqual([]);

  points = 30;
  await page.reload();
  await expect(page.locator('[data-family-points-total]')).toHaveText(['30', '30']);
  await expect(page.locator('[data-family-points-counting]')).toHaveCount(0);
  expect((await page.evaluate(() => window.coinSnapshots.flat())).every(total => total === 30)).toBe(true);
});

test('an adult family profile sees earned points count up', async ({page}) => {
  let points = 11;
  await page.emulateMedia({reducedMotion: 'no-preference'});
  await openAnimatedWordset(page, () => points, {child: false});
  await page.goto(origin + '/games/');
  points = 37;
  await page.goto(origin);
  await expectCoinCountUp(page, 11, 37);
  expect(await page.evaluate(() => window.childSoundCues)).toEqual([]);
});

for (const [before, after] of [[99, 100], [999, 1000]]) {
  test(`reloading keeps the header steady while points count from ${before} to ${after}`, async ({page}) => {
    await page.setViewportSize({width: 320, height: 700});
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await page.clock.install();
    let points = before;
    const formatter = new Intl.NumberFormat('en-US');
    await page.route(origin + '/family-points.css', route => route.fulfill({
      path: path.resolve(scripts, '../css/family-points.css'), contentType: 'text/css'
    }));
    await page.route(origin + '/', route => route.fulfill({contentType: 'text/html', body: `<!doctype html><html lang="en-US">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <link rel="stylesheet" href="/family-points.css">
      <header style="display:flex;justify-content:flex-end;align-items:center;gap:4px">
        <button data-neighbor-profile>Profile</button>
        <details class="ll-family-points" data-family-points data-family-points-animate="1" data-viewer="${viewer}">
          <summary class="ll-family-points__trigger"><span aria-hidden="true" class="ll-family-points__coin">●</span>
            <span class="ll-family-points__counter" data-family-points-reserve="${formatter.format(points)}">
              <span data-family-points-total data-family-points-value="${points}">${formatter.format(points)}</span>
            </span>
          </summary>
        </details>
      </header><main data-ll-wordset-page data-ll-wordset-view="main"></main>`}));
    const geometry = () => page.evaluate(() => ['[data-neighbor-profile]', '.ll-family-points__trigger'].map(selector => {
      const {x, y, width, height} = document.querySelector(selector).getBoundingClientRect();
      return {x, y, width, height};
    }));
    const runtime = path.join(scripts, 'family-points.js');
    await page.goto(origin);
    await page.addScriptTag({path: runtime});
    await expect(page.locator('[data-family-points-total]')).toHaveText(formatter.format(before));

    points = after;
    await page.reload();
    await page.clock.pauseAt(new Date(await page.evaluate(() => Date.now() + 1000)));
    const beforeScript = await geometry();
    await page.addScriptTag({path: runtime});
    await expect(page.locator('[data-family-points-total]')).toHaveText(formatter.format(before));
    expect(await geometry()).toEqual(beforeScript);

    await page.clock.runFor(800);
    await expect(page.locator('[data-family-points-total]')).toHaveText(formatter.format(after));
    expect(await geometry()).toEqual(beforeScript);
  });
}

test('a child sees saved points count up only after an inline quiz closes', async ({page}) => {
  await page.emulateMedia({reducedMotion: 'no-preference'});
  await page.clock.install();
  await openAnimatedWordset(page, () => 11);
  let requestedPoints = false;
  const updated = [member(viewer, 'Ada', 37, 1), member(7, 'Mina', 12, 2)];
  await page.route(origin + '/points', route => {
    requestedPoints = true;
    return route.fulfill({json: {success: true, data: {rows: updated}}});
  });
  await page.evaluate(() => {
    document.body.classList.add('ll-tools-flashcard-open');
    window.jQuery(document).trigger('lltools:progress-updated');
  });
  await page.clock.fastForward(8100);
  await expect.poll(() => requestedPoints).toBe(true);
  await expect(page.locator('[data-family-points-member="42"] [data-family-points-score]')).toHaveText(['37', '37']);
  await expect(page.locator('[data-family-points-total]')).toHaveText(['11', '11']);
  await expect(page.locator('[data-family-points-counting]')).toHaveCount(0);
  expect(await page.evaluate(() => window.childSoundCues)).toEqual([]);

  await page.evaluate(() => {
    document.body.classList.remove('ll-tools-flashcard-open');
    window.jQuery(document).trigger('lltools:flashcard-closed');
  });
  await expectCoinCountUp(page, 11, 37);
  expect(await page.evaluate(() => window.childSoundCues)).toEqual(['coin']);
});

test('a child sees quiz points promptly when the last round saves after closing', async ({page}) => {
  await page.emulateMedia({reducedMotion: 'reduce'});
  await openAnimatedWordset(page, () => 11);
  let reads = 0;
  let release;
  const beforeSave = new Promise(resolve => { release = resolve; });
  await page.route(origin + '/points', async route => {
    const firstRead = ++reads === 1;
    if (firstRead) await beforeSave;
    const rows = firstRead ? starting : [member(viewer, 'Ada', 13, 1), member(7, 'Mina', 12, 2)];
    return route.fulfill({json: {success: true, data: {rows}}});
  });
  try {
    await page.locator('details[data-family-points] > summary').first().click();
    await expect.poll(() => reads).toBe(1);
    await page.keyboard.press('Escape');
    await page.evaluate(() => {
      const events = window.jQuery(document);
      window.LLFlashcards = {ProgressTracker: {hasPendingWordsetSync: id => id === '77'}};
      events.trigger('lltools:flashcard-opened');
      events.trigger('lltools:flashcard-closed');
      events.trigger('lltools:progress-updated');
    });
    release();
    await expect(page.locator('[data-family-points-total]')).toHaveText(['13', '13'], {timeout: 2200});
    expect(reads).toBe(2);
  } finally { release(); }
});

test('a child who prefers reduced motion gets the current points immediately on return', async ({page}) => {
  let points = 11;
  await page.emulateMedia({reducedMotion: 'reduce'});
  await openAnimatedWordset(page, () => points);
  await page.goto(origin + '/games/');
  points = 37;
  await page.goto(origin);
  await expect(page.locator('[data-family-points-total]')).toHaveText(['37', '37']);
  await expect(page.locator('[data-family-points-counting]')).toHaveCount(0);
  expect((await page.evaluate(() => window.coinSnapshots.flat())).every(total => total === 37)).toBe(true);
});

test('acknowledged game progress refreshes both signed-in totals and moves the crown with the standings', async ({page}) => {
  const pointRequests = [];
  const updated = [member(viewer, 'Ada', 13, 1), member(7, 'Mina', 12, 2)];
  await page.route(origin + '/points', route => {
    pointRequests.push(Object.fromEntries(new URLSearchParams(route.request().postData())));
    return route.fulfill({json: {success: true, data: {rows: updated}}});
  });
  await openPage(page);
  await page.evaluate(() => {
    window.llToolsFlashcardsData = {
      runtimeMode: 'wp', ajaxurl: '/study', userStudyNonce: 'study-nonce', isUserLoggedIn: true,
      progressStorageScope: 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', wordsetIds: [9]
    };
  });
  await page.addScriptTag({path: path.join(scripts, 'flashcard-widget/progress-tracker.js')});
  let acknowledge;
  const responseReady = new Promise(resolve => { acknowledge = resolve; });
  let events = [];
  await page.route(origin + '/study', async route => {
    events = JSON.parse(new URLSearchParams(route.request().postData()).get('events'));
    await responseReady;
    await route.fulfill({json: {success: true, data: {stats: {received: events.length, processed: events.length,
      duplicates: 0, invalid: 0, failed: 0, failed_event_uuids: []}}}});
  });
  await page.evaluate(() => {
    const tracker = window.LLFlashcards.ProgressTracker;
    tracker.setContext({wordsetId: 9, mode: 'practice'});
    for (const wordId of [21, 22]) {
      tracker.trackWordExposure({categoryId: 5, wordId, payload: {game_slug: 'bubble-pop'}});
    }
    void tracker.flush();
  });
  try {
    await expect.poll(() => events.map(event => event.event_type)).toEqual(['word_exposure', 'word_exposure']);
    expect(events[0].payload.game_slug).toBe('bubble-pop');
    await expect(page.locator('[data-family-points-total]')).toHaveText(['11', '11']);
    expect(pointRequests).toHaveLength(0);
  } finally {
    acknowledge();
  }

  await expect(page.locator('[data-family-points-total]')).toHaveText(['13', '13']);
  expect(pointRequests).toHaveLength(1);
  expect(pointRequests[0]).toEqual({
    action: 'll_tools_family_points', nonce: 'family-nonce', ll_locale: 'tr_TR', ll_locale_nonce: 'page-locale-nonce'
  });
  for (const nav of await page.locator('nav').all()) {
    await expect(nav.locator('[data-family-points-list] [data-family-points-name]')).toHaveText(['Ada', 'Mina']);
    await expect(nav.locator('[data-family-points-member="42"]')).toHaveAttribute('aria-current', 'true');
    await expect(nav.locator(':scope > [data-family-points-badge="42"] [data-family-points-crown]')).toBeVisible();
    await expect(nav.locator(':scope > [data-family-points-badge="7"] [data-family-points-crown]')).toBeHidden();
  }
});

test('opening standings preserves the last scores on failure and retry recognizes joint leaders', async ({page}) => {
  let calls = 0;
  const tied = [member(viewer, 'Ada', 12, 1), member(7, 'Mina', 12, 1)];
  await page.route(origin + '/points', route => ++calls === 1
    ? route.fulfill({status: 503, json: {success: false}})
    : route.fulfill({json: {success: true, data: {rows: tied}}}));
  await openPage(page);
  const board = page.locator('[data-family-points]').first();
  await board.locator('summary').click();
  await expect(board.getByRole('status')).toBeVisible();
  await expect(board.locator('[data-family-points-score]')).toHaveText(['12', '11']);
  await board.getByRole('button', {name: 'Try again'}).click();
  await expect(board.getByRole('status')).toBeHidden();
  await expect(page.locator('[data-family-points-total]')).toHaveText(['12', '12']);
  await expect(board.locator('[data-family-points-rank]')).toHaveText(['1', '1']);
  await expect(board.locator('[data-family-points-list] [data-family-points-crown]:visible')).toHaveCount(2);
  expect(calls).toBe(2);
});

test('youngest family menus show readable text inside compact profile and points controls', async ({page}) => {
  await page.setViewportSize({width: 320, height: 700});
  await page.setContent(`<meta name="viewport" content="width=device-width, initial-scale=1">
    <header style="display: flex; justify-content: end">
      <nav class="ll-account-menu ll-account-menu--family ll-account-menu--pictorial">
        <details class="ll-account-menu__details">
          <summary class="ll-account-menu__trigger" aria-label="User menu · Signed in · Mina">
            <span class="ll-family-avatar" aria-hidden="true">M</span><strong class="ll-family-trigger-name" aria-hidden="true">Mina</strong>
          </summary>
          <div class="ll-account-menu__panel">
            <div class="ll-wordset-utility-bar__identity"><span class="ll-wordset-utility-bar__identity-name">Mina</span></div>
            <div class="ll-family" data-family-menu>
              <button type="button" class="ll-family__return" data-family-return><span class="ll-family__control-label">Back to parent profile</span></button>
              <details class="ll-family__action ll-family-avatar-picker">
                <summary><span class="ll-family__control-label">Change picture</span></summary>
              </details>
              <p data-family-status role="status">Picture saved.</p>
            </div>
          </div>
        </details>
        <details class="ll-family-points" data-family-points>
          <summary class="ll-family-points__trigger"><span class="ll-family-points__coin" aria-hidden="true">●</span>
            <span class="ll-family-points__sr">Family points</span><span data-family-points-total>12</span>
          </summary>
          <div class="ll-family-points__panel" data-family-points-panel>
            <div class="ll-family-points__heading"><strong>Family points</strong><span>Last 30 days</span></div>
            <ol class="ll-family-points__list">
              <li class="ll-family-points__row" data-family-points-member="7">
                <span class="ll-family-points__rank" data-family-points-rank>1</span>
                <span class="ll-family-points__score">
                  <span class="ll-family-points__coin" aria-hidden="true">●</span><span data-family-points-score>12</span>
                </span>
                <span class="ll-family-avatar ll-family-points__avatar" aria-hidden="true">M</span>
                <span class="ll-family-points__name" data-family-points-name>Mina</span>
              </li>
            </ol>
          </div>
        </details>
      </nav>
    </header>`);
  for (const file of ['frontend-utility-menu.css', 'family-profiles.css', 'family-points.css']) {
    await page.addStyleTag({path: path.resolve(__dirname, '../../../css', file)});
  }

  const profile = page.locator('.ll-account-menu__details');
  await expect(profile.locator('.ll-family-trigger-name')).toBeHidden();
  await profile.locator('summary').first().click();
  for (const text of ['Mina', 'Back to parent profile', 'Change picture', 'Picture saved.']) {
    const label = profile.locator('.ll-account-menu__panel').getByText(text, {exact: true});
    await expect(label).toBeVisible();
    await expect(label).toHaveCSS('clip-path', 'none');
  }
  await profile.locator('summary').first().click();

  const board = page.locator('[data-family-points]');
  await expect(board.locator('[data-family-points-total]')).toHaveCSS('clip-path', 'inset(50%)');
  await board.locator('summary').click();
  const panel = board.locator('[data-family-points-panel]');
  for (const text of ['Family points', 'Last 30 days', '1', '12', 'Mina']) {
    const label = panel.getByText(text, {exact: true});
    await expect(label).toBeVisible();
    await expect(label).toHaveCSS('clip-path', 'none');
  }
  await expect(panel.locator('.ll-family-points__heading')).toHaveCSS('clip-path', 'none');
  const row = panel.locator('[data-family-points-member]');
  const columns = await row.locator(':scope > span').evaluateAll(nodes => nodes.map(node => node.getBoundingClientRect().left));
  expect(columns).toEqual(columns.slice().sort((a, b) => a - b));
  expect(new Set(columns).size).toBe(4);
});
