const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const lessonCss = fs.readFileSync(path.resolve(__dirname, '../../../css/vocab-lesson-pages.css'), 'utf8');
const gridCss = fs.readFileSync(path.resolve(__dirname, '../../../css/language-learner-tools.css'), 'utf8');

// Astra's desktop content wrapper is flex. A lesson with width:auto can shrink
// to its guest toolbar; staff controls then change the number of grid columns.
function lessonMarkup(staff, flexTheme) {
  return `<style>
    body { margin: 0; }
    .theme-container { display: ${flexTheme ? 'flex' : 'block'}; max-width: 1240px; padding: 0 20px; margin: auto; box-sizing: border-box; }
    .fixture-toolbar { width: ${staff ? '1100' : '700'}px; max-width: 100%; height: 36px; }
  </style>
  <div class="theme-container">
    <main class="ll-vocab-lesson-page" data-ll-vocab-lesson>
      <header class="ll-vocab-lesson-hero">
        <h1 class="ll-vocab-lesson-title">Diğer</h1>
        <div class="fixture-toolbar">${staff ? 'Lesson management controls' : 'Lesson controls'}</div>
      </header>
      <div class="ll-vocab-lesson-content">
        <div class="ll-vocab-lesson-grid-shell is-loading" data-ll-vocab-lesson-grid-shell>
          <div class="word-grid ll-word-grid" data-ll-word-grid>
            ${Array.from({ length: 6 }, () => '<article class="word-item ll-vocab-lesson-skeleton-card"><div class="ll-vocab-lesson-skeleton-media"></div></article>').join('')}
          </div>
        </div>
      </div>
    </main>
  </div>`;
}

for (const flexTheme of [true, false]) {
  for (const viewport of [{ width: 1478, columns: 3 }, { width: 820, columns: 2 }, { width: 390, columns: 1 }, { width: 320, columns: 1 }]) {
    test(`lesson fills ${flexTheme ? 'flex' : 'block'} theme at ${viewport.width}px for guests and staff before and after hydration`, async ({ page }) => {
      await page.setViewportSize({ width: viewport.width, height: 900 });
      await page.goto('about:blank');
      const widths = [];
      for (const staff of [false, true]) {
        await page.setContent(lessonMarkup(staff, flexTheme));
        await page.addStyleTag({ content: gridCss });
        await page.addStyleTag({ content: lessonCss });

        for (const hydrated of [false, true]) {
          if (hydrated) {
            await page.locator('[data-ll-vocab-lesson-grid-shell]').evaluate((shell) => {
              shell.classList.remove('is-loading');
              shell.querySelector('[data-ll-word-grid]').innerHTML = Array.from({ length: 6 }, () => '<article class="word-item"><div class="word-text">Dım</div><div class="word-translation">Sap</div></article>').join('');
            });
          }
          const metrics = await page.locator('[data-ll-word-grid]').evaluate((grid) => {
            const container = grid.closest('.theme-container');
            const main = grid.closest('main');
            const style = getComputedStyle(container);
            const rows = [...grid.children].map(card => card.getBoundingClientRect());
            return {
              available: container.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight),
              mainWidth: main.getBoundingClientRect().width,
              gridWidth: grid.getBoundingClientRect().width,
              firstCardWidth: rows[0].width,
              firstRowCount: rows.filter(row => Math.abs(row.top - rows[0].top) < 1).length,
              overflow: document.documentElement.scrollWidth > innerWidth
            };
          });
          expect(metrics.mainWidth).toBeCloseTo(metrics.available, 0);
          expect(metrics.firstRowCount).toBe(viewport.columns);
          expect(metrics.firstCardWidth).toBeLessThanOrEqual(metrics.gridWidth);
          expect(metrics.overflow).toBe(false);
          widths.push(metrics.gridWidth);
        }
      }
      for (const width of widths) expect(width).toBeCloseTo(widths[0], 0);
    });
  }
}

async function mountLessonGrid(page) {
  await page.setViewportSize({ width: 390, height: 800 });
  await page.setContent(lessonMarkup(false, true));
  await page.addStyleTag({ content: gridCss });
  await page.addStyleTag({ content: lessonCss });
  await page.addScriptTag({ path: require.resolve('jquery') });
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/word-grid.js') });
}

async function hydrateLessonGrid(page) {
  await page.locator('[data-ll-word-grid]').evaluate(grid => {
    grid.classList.add('ll-word-grid--text');
    grid.closest('[data-ll-vocab-lesson-grid-shell]').classList.remove('is-loading');
    const recording = `<div class="ll-word-recording-row">
      <button class="ll-study-recording-btn ll-word-grid-recording-btn"></button>
      <span class="ll-word-recording-text"><span class="ll-word-recording-text-main">Good morning!</span></span>
    </div>`;
    grid.innerHTML = Array.from({ length: 40 }, (_, i) => `<article class="word-item">
      <div class="ll-word-title-row"><h3 class="word-title">
        <span class="ll-word-text" data-ll-word-text>${i % 2 ? 'Good morning everyone!' : 'Hi'}</span>
        <span class="ll-word-translation" data-ll-word-translation>${i % 2 ? 'Herkese günaydın!' : 'Selam'}</span>
      </h3></div>
      <div class="ll-word-recordings">${recording}${recording}</div>
    </article>`).join('');
    window.jQuery(document).trigger('lltools:word-grid-rendered', [{ scope: window.jQuery(grid) }]);
    grid.getBoundingClientRect();
  });
}

test('lesson hydration sizes visible titles and recordings without a layout per row', async ({ page }) => {
  await mountLessonGrid(page);
  // Exercise the eager path independently of the browser's offscreen heuristics.
  await page.addStyleTag({ content: '.word-item { content-visibility: visible !important; }' });
  const client = await page.context().newCDPSession(page);
  await client.send('Performance.enable');
  const layouts = async () => (await client.send('Performance.getMetrics')).metrics.find(m => m.name === 'LayoutCount').value;
  const start = await layouts();
  await hydrateLessonGrid(page);
  const count = await layouts() - start;
  expect(count).toBeLessThan(8);
  await expect(page.locator('.ll-word-title--stack')).toHaveCount(20);
  await expect(page.locator('.ll-word-recording-row[style*="width"]')).toHaveCount(80);
  await page.setViewportSize({ width: 640, height: 800 });
  await expect(page.locator('.ll-word-title--stack')).toHaveCount(0);
});

test('lesson cards skipped by the browser get sized as they approach the viewport', async ({ page }) => {
  await mountLessonGrid(page);
  await hydrateLessonGrid(page);
  const cards = page.locator('.word-item');
  await expect(cards.nth(1)).toHaveClass(/ll-word-title--stack/);
  const last = cards.last();
  const recordings = last.locator('.ll-word-recording-row[style*="width"]');
  await expect(recordings).toHaveCount(0);
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await expect(last).toHaveClass(/ll-word-title--stack/);
  await expect(recordings).toHaveCount(2);
  await page.setViewportSize({ width: 640, height: 800 });
  await expect(last).not.toHaveClass(/ll-word-title--stack/);
  await page.evaluate(() => window.scrollTo(0, 0));
  await expect(cards.nth(1)).not.toHaveClass(/ll-word-title--stack/);
});
