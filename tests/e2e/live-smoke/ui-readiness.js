const { expect } = require('@playwright/test');

function createSameOriginImageTracker(page, siteOrigin) {
  const origin = new URL(siteOrigin).origin;
  const pending = new Set();
  let lastActivityAt = Date.now();

  const onRequest = (request) => {
    if (request.method() !== 'GET' || request.resourceType() !== 'image') {
      return;
    }
    try {
      if (new URL(request.url()).origin !== origin) {
        return;
      }
    } catch (_) {
      return;
    }
    pending.add(request);
    lastActivityAt = Date.now();
  };
  const onSettled = (request) => {
    if (pending.delete(request)) {
      lastActivityAt = Date.now();
    }
  };

  page.on('request', onRequest);
  page.on('requestfinished', onSettled);
  page.on('requestfailed', onSettled);

  return {
    async waitForIdle({ timeout = 15000 } = {}) {
      const startedAt = Date.now();
      await expect.poll(
        () => pending.size === 0 && Date.now() - Math.max(startedAt, lastActivityAt) >= 100,
        {
          timeout,
          intervals: [25, 50, 100],
          message: 'Same-origin images did not settle before changing the smoke-test UI; inspect retained image requests.'
        }
      ).toBe(true);
    },
    dispose() {
      page.off('request', onRequest);
      page.off('requestfinished', onSettled);
      page.off('requestfailed', onSettled);
      pending.clear();
    }
  };
}

async function waitForQuizReady(page, { timeout = 30000 } = {}) {
  await expect(
    page.locator('#ll-tools-flashcard-header'),
    'Quiz preparation did not finish before closing the popup; inspect payload responses and the loading state.'
  ).toBeVisible({ timeout });
}

async function fillWordsetSearchAndWait(page, query, { timeout = 10000 } = {}) {
  await page.locator('#ll-wordset-page-search-input').fill(query);
  // Input marks loading synchronously, before the debounced render. Existing
  // cards are provisional until both rendering and durable search settle.
  await expect(
    page.locator('[data-ll-wordset-page]'),
    'Wordset search did not finish before the next smoke-test transition.'
  ).not.toHaveClass(/\bis-category-search-(?:loading|filtering)\b/, { timeout });
  await expect(
    page.locator('[data-ll-wordset-page-search-error]'),
    'Wordset search exposed Retry instead of completing the configured query.'
  ).toBeHidden({ timeout });
}

module.exports = { createSameOriginImageTracker, waitForQuizReady, fillWordsetSearchAndWait };
