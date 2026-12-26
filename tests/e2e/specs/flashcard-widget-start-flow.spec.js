const { test, expect } = require('@playwright/test');
const { randomUUID } = require('node:crypto');
const path = require('node:path');
const { runWpCliJson } = require('../helpers/wp-cli');

const fixtureScript = path.resolve(__dirname, '../fixtures/seed-flashcard-widget-start.php');
test.describe.configure({ timeout: 240000 });

test('standalone flashcard widget start flow reaches quiz popup', async ({ page }) => {
  const runId = randomUUID();
  let cleanup = true;
  try {
    let fixture;
    try {
      fixture = runWpCliJson(['eval-file', fixtureScript, 'seed', runId]);
    } catch (error) {
      if (error && error.isWpCliUnavailable) {
        cleanup = false;
        test.skip(true, 'Local WP-CLI is unavailable.');
        return;
      }
      throw error;
    }
    expect(fixture.wordIds).toHaveLength(5);
    await page.goto(fixture.pagePath, { waitUntil: 'domcontentloaded' });
    const startButton = page.locator('#ll-tools-start-flashcard');
    await expect(startButton).toBeVisible({ timeout: 60000 });
    await startButton.click();

    await page.waitForFunction(() => {
      const isVisible = (id) => {
        const el = document.getElementById(id);
        if (!el) return false;
        const style = window.getComputedStyle(el);
        return style.display !== 'none' && style.visibility !== 'hidden' && el.getClientRects().length > 0;
      };
      return isVisible('ll-tools-category-selection-popup') || isVisible('ll-tools-flashcard-quiz-popup');
    }, null, { timeout: 30000 });

    const categoryPopup = page.locator('#ll-tools-category-selection-popup');
    const quizPopup = page.locator('#ll-tools-flashcard-quiz-popup');
    if (await categoryPopup.isVisible()) {
      await expect(page.locator('#ll-tools-category-checkboxes input[type="checkbox"]')).toHaveCount(1);
      await page.locator('#ll-tools-check-all').click();
      await page.locator('#ll-tools-start-selected-quiz').click();
    }
    await expect(quizPopup).toBeVisible({ timeout: 60000 });
    await expect(page.locator('#ll-tools-flashcard-header')).toBeVisible({ timeout: 60000 });
    await expect(page.locator('#ll-tools-mode-switcher-wrap, #ll-tools-mode-switcher, #ll-tools-mode-menu')).toHaveCount(0);

    await page.locator('#ll-tools-close-flashcard').click({ force: true });
    await expect(quizPopup).toBeHidden({ timeout: 30000 });
  } finally {
    if (cleanup) {
      expect(runWpCliJson(['eval-file', fixtureScript, 'cleanup', runId])).toEqual({ ok: true });
    }
  }
});
