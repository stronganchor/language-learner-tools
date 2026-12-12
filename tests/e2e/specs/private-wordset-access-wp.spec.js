const { test, expect } = require('@playwright/test');
const path = require('path');
const { runWpCliJson } = require('../helpers/wp-cli');
const { fillWordPressLogin } = require('../helpers/admin');

test.describe.configure({ timeout: 360000 });

const fixtureScript = path.resolve(
  __dirname,
  '..',
  'fixtures',
  'seed-private-wordset-access.php'
);

function runFixture(command, ...args) {
  return runWpCliJson(['eval-file', fixtureScript, command, ...args], { timeoutMs: 240000 });
}

async function loginAs(page, user) {
  await page.context().clearCookies();
  await page.goto('/wp-login.php?reauth=1', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('#loginform')).toBeVisible({ timeout: 30000 });
  await fillWordPressLogin(page, user.login, user.password);
  const loginResponsePromise = page.waitForResponse(
    (response) => response.request().method() === 'POST'
      && /\/wp-login\.php(?:$|[?\/])/.test(response.url()),
    { timeout: 60000 }
  );
  await page.locator('#wp-submit').click({ noWaitAfter: true });
  const loginResponse = await loginResponsePromise;
  expect(loginResponse.status()).toBeGreaterThanOrEqual(300);
  expect(loginResponse.status()).toBeLessThan(400);
}

function isPrivateLazyCardsResponse(response, wordsetId) {
  if (!response.url().includes('/wp-admin/admin-ajax.php')) {
    return false;
  }
  const postData = response.request().postData() || '';
  return postData.includes('action=ll_tools_wordset_page_lazy_cards')
    && postData.includes(`wordset_id=${wordsetId}`);
}

test('private wordset route and lazy cards admit only the assigned manager', async ({ page }, testInfo) => {
  let fixture;
  let cleanupRequired = false;

  try {
    try {
      cleanupRequired = true;
      fixture = runFixture('seed');
    } catch (error) {
      if (error && error.isWpCliUnavailable) {
        cleanupRequired = false;
        test.skip(true, `Unable to seed the WordPress private-wordset fixture: ${error.message}`);
        return;
      }
      throw error;
    }

    expect(fixture.categoryCount).toBeGreaterThan(18);
    // The seed process has exited, including its shutdown hooks. Read the
    // prepared generation without rebuilding it before exercising browser UI.
    const preparedCounts = runFixture(
      'inspect-hub-counts', String(fixture.manager.id), String(fixture.wordsetId), fixture.fixtureVersion
    );
    expect(preparedCounts.managerId).toBe(fixture.manager.id);
    expect(preparedCounts.wordsetId).toBe(fixture.wordsetId);
    expect(preparedCounts.generation).toBe(fixture.hubCounts.generation);
    expect(preparedCounts.complete).toBe(true);
    expect(preparedCounts.lessonCount).toBe(fixture.categoryCount);
    expect(preparedCounts.ready).toBe(true);
    await loginAs(page, fixture.manager);

    for (const [legacyPath, canonicalPath] of [
      [fixture.legacyPagePath, fixture.pagePath],
      [fixture.legacyLessonPath, fixture.lessonPath]
    ]) {
      const bookmarked = new URL(legacyPath, page.url());
      bookmarked.searchParams.set('lang', 'de');
      const response = await page.request.get(bookmarked.href, { maxRedirects: 0 });
      expect(response.status()).toBe(301);
      const target = new URL(response.headers().location, page.url());
      expect(target.origin).toBe(bookmarked.origin);
      expect(target.pathname).toBe(new URL(canonicalPath, page.url()).pathname);
      expect(target.searchParams.get('lang')).toBe('de');
    }

    const managerHubResponse = await page.goto(fixture.hubPagePath, { waitUntil: 'domcontentloaded' });
    expect(managerHubResponse && managerHubResponse.status()).toBe(200);
    const managerHubCard = page.locator(
      `.ll-wordset-buttons-shortcode__item[data-ll-wordset-id="${fixture.wordsetId}"]`
    );
    const managerHubLink = page.locator(
      `.ll-wordset-buttons-shortcode__button[data-ll-wordset-id="${fixture.wordsetId}"]`
    );
    await expect(managerHubLink).toBeVisible({ timeout: 120000 });
    try {
      await expect(managerHubLink).toHaveAttribute('data-ll-wordset-card-state', 'ready', { timeout: 120000 });
    } catch (failure) {
      const evidence = { beforeNavigation: preparedCounts };
      try {
        evidence.afterTimeout = runFixture(
          'inspect-hub-counts', String(fixture.manager.id), String(fixture.wordsetId), fixture.fixtureVersion
        );
      } catch (inspectionError) {
        evidence.inspectionError = inspectionError.message;
      }
      await testInfo.attach('private-wordset-hub-counts', {
        body: JSON.stringify(evidence, null, 2),
        contentType: 'application/json'
      });
      throw failure;
    }
    await expect(managerHubCard).toContainText(fixture.wordsetName);
    await expect(managerHubCard).toContainText(`${fixture.categoryCount} lessons`);
    await expect(managerHubLink).toHaveClass(/ll-wordset-buttons-shortcode__button--private/);
    await expect(managerHubCard.locator('.ll-wordset-buttons-shortcode__privacy-badge')).toBeVisible();
    const managerHubHref = await managerHubLink.getAttribute('href');
    expect(new URL(managerHubHref, page.url()).pathname).toBe(new URL(fixture.pagePath, page.url()).pathname);

    const lazyResponsePromise = page.waitForResponse(
      (response) => isPrivateLazyCardsResponse(response, fixture.wordsetId),
      { timeout: 90000 }
    );
    const [managerResponse] = await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 90000 }),
      managerHubLink.click()
    ]);
    expect(managerResponse && managerResponse.status()).toBe(200);
    await expect(page.locator('.ll-wordset-page:not(.ll-wordset-page--missing)')).toBeVisible({ timeout: 60000 });
    await expect(page.getByRole('heading', { name: fixture.wordsetName, exact: true })).toBeVisible();
    await expect(page.locator('.ll-wordset-card[data-cat-id]').first()).toBeVisible({ timeout: 60000 });
    await expect(page.locator('.ll-wordset-card__title').filter({ hasText: fixture.firstCategoryName })).toBeVisible();

    const sentinel = page.locator('[data-ll-wordset-load-more-sentinel]');
    await expect(sentinel).toHaveCount(1);
    await sentinel.scrollIntoViewIfNeeded();
    const lazyResponse = await lazyResponsePromise;
    const lazyResponseText = await lazyResponse.text();
    let lazyFailureDiagnostics = null;
    if (lazyResponse.status() !== 200) {
      const requestParams = new URLSearchParams(lazyResponse.request().postData() || '');
      lazyFailureDiagnostics = runFixture('inspect-lazy', requestParams.get('token') || '');
    }
    expect(
      lazyResponse.status(),
      `Assigned-manager lazy-card request failed: ${lazyResponseText.slice(0, 1000)}; `
        + `diagnostics=${JSON.stringify(lazyFailureDiagnostics)}`
    ).toBe(200);
    const lazyPayload = JSON.parse(lazyResponseText);
    expect(lazyPayload.success).toBe(true);
    expect(String(lazyPayload.data?.html || '')).toContain(fixture.lastCategoryName);

    await expect(page.locator('.ll-wordset-card[data-cat-id]')).toHaveCount(
      fixture.categoryCount,
      { timeout: 90000 }
    );
    await expect(page.locator('.ll-wordset-card__title').filter({ hasText: fixture.lastCategoryName })).toBeVisible();
    await expect(page.locator('.ll-wordset-page--missing')).toHaveCount(0);

    await loginAs(page, fixture.outsider);
    for (const legacyPath of [fixture.legacyPagePath, fixture.legacyLessonPath]) {
      const response = await page.request.get(legacyPath, { maxRedirects: 0 });
      expect(response.status()).toBe(404);
      expect(response.headers().location).toBeUndefined();
    }
    const outsiderHubResponse = await page.goto(fixture.hubPagePath, { waitUntil: 'domcontentloaded' });
    expect(outsiderHubResponse && outsiderHubResponse.status()).toBe(200);
    const outsiderHubTarget = page.locator(
      `.ll-wordset-buttons-shortcode__button[data-ll-wordset-id="${fixture.wordsetId}"]`
    );
    await expect(outsiderHubTarget).toHaveCount(0);
    await page.waitForTimeout(1000);
    await expect(outsiderHubTarget).toHaveCount(0);
    await expect(page.getByText(fixture.wordsetName, { exact: true })).toHaveCount(0);

    let outsiderLazyRequests = 0;
    const outsiderRequestListener = (request) => {
      const postData = request.postData() || '';
      if (request.url().includes('/wp-admin/admin-ajax.php')
        && postData.includes('action=ll_tools_wordset_page_lazy_cards')) {
        outsiderLazyRequests += 1;
      }
    };
    page.on('request', outsiderRequestListener);
    const outsiderResponse = await page.goto(fixture.pagePath, { waitUntil: 'domcontentloaded' });
    expect(outsiderResponse && outsiderResponse.status()).toBe(404);
    await expect(page.locator('.ll-wordset-page--missing')).toBeVisible({ timeout: 60000 });
    await expect(page.locator('.ll-wordset-empty')).toHaveText('Word set not found.');
    await expect(page.locator('.ll-wordset-card[data-cat-id]')).toHaveCount(0);
    await page.waitForTimeout(1000);
    expect(outsiderLazyRequests).toBe(0);
    page.off('request', outsiderRequestListener);

    await page.context().clearCookies();
    for (const legacyPath of [fixture.legacyPagePath, fixture.legacyLessonPath]) {
      const response = await page.request.get(legacyPath, { maxRedirects: 0 });
      expect(response.status()).toBe(404);
      expect(response.headers().location).toBeUndefined();
    }
    const anonymousHubResponse = await page.goto(fixture.hubPagePath, { waitUntil: 'domcontentloaded' });
    expect(anonymousHubResponse && anonymousHubResponse.status()).toBe(200);
    const anonymousHubTarget = page.locator(
      `.ll-wordset-buttons-shortcode__button[data-ll-wordset-id="${fixture.wordsetId}"]`
    );
    await expect(anonymousHubTarget).toHaveCount(0);
    await page.waitForTimeout(1000);
    await expect(anonymousHubTarget).toHaveCount(0);
    await expect(page.getByText(fixture.wordsetName, { exact: true })).toHaveCount(0);

    let anonymousLazyRequests = 0;
    const anonymousRequestListener = (request) => {
      const postData = request.postData() || '';
      if (request.url().includes('/wp-admin/admin-ajax.php')
        && postData.includes('action=ll_tools_wordset_page_lazy_cards')) {
        anonymousLazyRequests += 1;
      }
    };
    page.on('request', anonymousRequestListener);
    const anonymousResponse = await page.goto(fixture.pagePath, { waitUntil: 'domcontentloaded' });
    expect(anonymousResponse && anonymousResponse.status()).toBe(404);
    await expect(page.locator('.ll-wordset-page--missing')).toBeVisible({ timeout: 60000 });
    await expect(page.locator('.ll-wordset-empty')).toHaveText('Word set not found.');
    await expect(page.locator('.ll-wordset-card[data-cat-id]')).toHaveCount(0);
    await page.waitForTimeout(1000);
    expect(anonymousLazyRequests).toBe(0);
    page.off('request', anonymousRequestListener);
  } finally {
    if (cleanupRequired) {
      runFixture('cleanup');
    }
  }
});
