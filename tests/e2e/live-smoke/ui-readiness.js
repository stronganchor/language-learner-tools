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

module.exports = { createSameOriginImageTracker, waitForQuizReady };
