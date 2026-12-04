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

function parseLessonCount(text) {
  const match = String(text || '').match(/(\d+)/);
  return match ? Number(match[1]) : null;
}

async function navigateViaMostLessonsWordsetButton(page, navigationConfig) {
  const buttonSelector = navigationConfig.buttonSelector || '.ll-wordset-buttons-shortcode__button';
  const countSelector = navigationConfig.countSelector || '.ll-wordset-buttons-shortcode__count';
  const navigationTimeoutMs = navigationConfig.navigationTimeoutMs || 30000;
  const settleMs = navigationConfig.settleMs || 1500;

  const readCandidates = () => page.locator(buttonSelector).evaluateAll((nodes, selectors) => {
    const { countSelectorValue } = selectors;

    const isVisible = (element) => {
      if (!element) {
        return false;
      }
      const style = window.getComputedStyle(element);
      return style.display !== 'none' && style.visibility !== 'hidden' && element.getClientRects().length > 0;
    };

    return nodes.map((node, index) => {
      const countNode = countSelectorValue ? node.querySelector(countSelectorValue) : null;
      return {
        index,
        visible: isVisible(node),
        href: node instanceof HTMLAnchorElement ? node.href : '',
        state: node.getAttribute('data-ll-wordset-card-state'),
        label: String((node.textContent || '').trim()).replace(/\s+/g, ' '),
        countText: String(countNode ? (countNode.textContent || '') : '').trim()
      };
    });
  }, {
    countSelectorValue: countSelector
  });

  // Navigation links can appear before their count pills finish hydrating.
  let visibleCandidates = [];
  await expect.poll(async () => {
    visibleCandidates = (await readCandidates())
      .filter(candidate => candidate.visible && candidate.href)
      .map(candidate => ({ ...candidate, lessonCount: parseLessonCount(candidate.countText) }));
    return visibleCandidates.length > 0 && visibleCandidates.every(candidate =>
      (candidate.state === null || candidate.state === 'ready') && candidate.lessonCount !== null
    );
  }, {
    message: 'Visible wordset buttons did not finish loading their lesson counts.',
    timeout: navigationTimeoutMs
  }).toBe(true);

  visibleCandidates.sort((left, right) => {
    if (left.lessonCount !== right.lessonCount) {
      return right.lessonCount - left.lessonCount;
    }
    return String(left.label || '').localeCompare(String(right.label || ''));
  });

  const selected = visibleCandidates[0];
  const currentUrl = new URL(page.url());
  currentUrl.hash = '';
  const destinationOrigin = new URL(selected.href).origin;
  const target = page.locator(buttonSelector).nth(selected.index);

  // Give the click navigation the full configured deadline. Starting a new
  // navigation here would cancel the original document request before commit.
  await Promise.all([
    page.waitForURL(
      (url) => url.origin === destinationOrigin && url.origin + url.pathname + url.search !== currentUrl.href,
      { timeout: navigationTimeoutMs, waitUntil: 'domcontentloaded' }
    ),
    target.click({ force: true, noWaitAfter: true, timeout: navigationTimeoutMs })
  ]);

  if (settleMs > 0) {
    await page.waitForTimeout(settleMs);
  }

  return {
    type: 'wordsetButtonMostLessons',
    selectedLabel: selected.label,
    selectedLessonCount: selected.lessonCount,
    selectedHref: selected.href,
    finalUrl: page.url()
  };
}

module.exports = {
  createSameOriginImageTracker,
  waitForQuizReady,
  fillWordsetSearchAndWait,
  navigateViaMostLessonsWordsetButton
};
