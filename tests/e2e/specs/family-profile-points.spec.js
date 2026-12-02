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

function header() {
  return `<nav>${starting.map(badge).join('')}
    <details class="ll-family-points" data-family-points data-viewer="${viewer}" data-endpoint="/points" data-nonce="family-nonce">
      <summary>Family points <span data-family-points-total>11</span></summary>
      <div data-family-points-panel>
        <ol data-family-points-list>${starting.map(listRow).join('')}</ol>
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
  expect(pointRequests[0]).toMatchObject({action: 'll_tools_family_points', nonce: 'family-nonce'});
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
