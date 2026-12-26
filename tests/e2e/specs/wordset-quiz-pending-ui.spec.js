const { test, expect } = require('@playwright/test');
const path = require('node:path');

const asset = name => path.resolve(__dirname, '../../..', name);
const loading = 'Quiz yükleniyor...';

async function openColdQuiz(page) {
  await page.setContent(`
    <main data-ll-wordset-page data-ll-wordset-view="main">
      <button data-ll-wordset-category-mode data-mode="practice" data-cat-id="11">Practice</button>
    </main>
    <div id="ll-tools-flashcard-popup" style="display:none">
      <div id="ll-tools-flashcard-quiz-popup" role="dialog" aria-hidden="true" style="display:none">
        <button id="ll-tools-close-flashcard" type="button" aria-label="Kapat">&times;</button>
        <div id="ll-tools-loading-animation" class="ll-tools-loading-animation" aria-hidden="true"></div>
        <div id="ll-tools-loading-status" class="screen-reader-text" role="status" aria-live="polite" hidden>${loading}</div>
        <div id="ll-tools-flashcard-content">Unprepared quiz</div>
      </div>
    </div>
    <template data-ll-quiz-assets></template>
  `);
  await page.addStyleTag({ path: asset('css/wordset-pages.css') });
  await page.addScriptTag({ path: require.resolve('jquery') });
  await page.evaluate(() => {
    window.llWordsetPageData = {
      wordsetId: 77, visibleCategoryIds: [11],
      categories: [{ id: 11, name: 'Animals', count: 12, prompt_type: 'audio', option_type: 'image' }]
    };
    window.llToolsFlashcardsData = {};
    window.llToolsLoadFlashcardAssets = () => new Promise(() => {});
    window.jQuery.post = () => window.jQuery.Deferred();
  });
  await page.addScriptTag({ path: asset('js/wordset-pages.js') });
  await page.getByRole('button', { name: 'Practice' }).press('Enter');
  const popup = page.getByRole('dialog');
  await expect(popup).toHaveClass(/ll-wordset-quiz-assets-pending/);
  return popup;
}

async function checkRing(ring, reducedMotion) {
  await expect(ring).toBeVisible();
  const visual = await ring.evaluate(element => {
    const rect = element.getBoundingClientRect();
    const segment = getComputedStyle(element, '::before');
    return {
      centered: rect.x + rect.width / 2 === innerWidth / 2 && rect.y + rect.height / 2 === innerHeight / 2,
      diameter: [rect.width, rect.height],
      mask: getComputedStyle(element).maskImage,
      segment: segment.backgroundImage,
      animated: segment.animationName !== 'none' && segment.animationIterationCount === 'infinite'
    };
  });
  expect(visual).toMatchObject({
    centered: true,
    diameter: [74, 74],
    mask: expect.stringContaining('radial-gradient'),
    segment: expect.stringContaining('conic-gradient'),
    animated: !reducedMotion
  });
}

for (const mobile of [true, false]) {
  test(`wordset quiz keeps a single close glyph and loading ring through deferred styles on ${mobile ? 'mobile' : 'desktop'}`, async ({ page }) => {
    await page.setViewportSize(mobile ? { width: 390, height: 844 } : { width: 1280, height: 800 });
    await page.emulateMedia({ reducedMotion: mobile ? 'no-preference' : 'reduce' });
    const popup = await openColdQuiz(page);
    const close = popup.getByRole('button', { name: 'Kapat' });
    const status = popup.getByRole('status');
    const ring = page.locator('body > #ll-tools-loading-animation');

    for (const fullStyles of [false, true]) {
      if (fullStyles) await page.addStyleTag({ path: asset('css/flashcard/base.css') });
      await expect(close).toBeFocused();
      await expect(status).toHaveText(loading);
      await expect(status).toHaveAttribute('aria-live', 'polite');
      await expect(popup.locator('#ll-tools-flashcard-content')).toBeHidden();
      expect(await close.evaluate(button => ({
        textSize: getComputedStyle(button).fontSize,
        glyph: getComputedStyle(button, '::before').content,
        glyphSize: getComputedStyle(button, '::before').fontSize,
        diameter: button.offsetWidth
      }))).toEqual({ textSize: '0px', glyph: '"×"', glyphSize: mobile ? '20px' : '24px', diameter: mobile ? 38 : 48 });
      await expect(popup).toHaveCSS('background-color', 'rgb(248, 245, 238)');
      await expect(status).toHaveCSS('clip-path', 'inset(50%)');
      await checkRing(ring, !mobile);
      expect(await ring.evaluate(node => Number(getComputedStyle(node).zIndex)
        > Number(getComputedStyle(document.querySelector('[role="dialog"]')).zIndex))).toBe(true);
    }
    if (mobile) await close.click();
    else await page.keyboard.press('Escape');
    await expect(popup).toBeHidden();
    await expect(ring).toBeHidden();
    await expect(page.getByRole('button', { name: 'Practice' })).toBeFocused();
  });
}

test('early wordset status shows only the ring and preserves visible timeout recovery', async ({ page }) => {
  await page.setContent(`
    <span class="ll-wordset-early-quiz-status" role="status">${loading}</span>
    <div class="ll-wordset-early-quiz-status" role="alert">Timeout <button class="ll-wordset-quiz-reload-button">Reload</button></div>
  `);
  await page.addStyleTag({ path: asset('css/wordset-pages.css') });
  const status = page.getByRole('status');
  await expect(status).toHaveText(loading);
  await checkRing(status, false);
  await expect(status).toHaveCSS('overflow', 'hidden');
  await expect(status).toHaveCSS('text-indent', '100%');
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await checkRing(status, true);
  await expect(page.getByRole('button', { name: 'Reload' })).toBeVisible();
});
