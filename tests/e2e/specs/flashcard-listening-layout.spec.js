const { test, expect } = require('@playwright/test');
const path = require('path');
const root = path.resolve(__dirname, '../../..');

async function launchListen(frame, {ratio = 1, caption = '', preReader = false} = {}) {
  await frame.setContent(`
    <div id="ll-tools-flashcard-container"><div id="ll-tools-flashcard-popup" class="${preReader ? 'll-flashcard-pre-reader' : ''}">
      <div id="ll-tools-flashcard-quiz-popup">
        <div id="ll-tools-flashcard-header">
          <div id="ll-tools-learning-progress"></div>
          <div id="ll-tools-category-stack" class="ll-tools-category-stack">
            ${preReader ? '' : '<span id="ll-tools-category-display"></span>'}
          </div>
          <button id="ll-tools-close-flashcard">Close</button>
        </div>
        <div id="ll-tools-flashcard-content"><div id="ll-tools-flashcard"></div></div>
      </div>
    </div></div>
  `);
  for (const stylesheet of ['base', 'mode-listening']) {
    await frame.addStyleTag({ path: path.join(root, 'css/flashcard', stylesheet + '.css') });
  }
  await frame.addScriptTag({ path: require.resolve('jquery') });
  await frame.evaluate(({ ratio, caption, preReader }) => {
    const category = 'People and their families';
    const image = '<svg xmlns="http://www.w3.org/2000/svg" width="' + Math.round(200 * ratio) + '" height="200"><rect width="100%" height="100%" fill="gold"/></svg>';
    const prompt = caption && !preReader ? 'image' : 'audio';
    window.llToolsFlashcardsData = {
      wordset: 'test', wordsetIds: [7], runtimeMode: 'offline', preReader,
      categories: [{id: 12, name: category, slug: 'family', listening_supported: true, prompt_type: prompt, option_type: caption ? 'text_translation' : 'image'}],
      offlineCategoryData: { [category]: [{
        id: 11, title: 'Word', label: caption || 'Family', translation: caption || 'Family',
        wordset_ids: [7], image: preReader ? '' : 'data:image/svg+xml,' + encodeURIComponent(image), audio: 'https://audio.test/test.mp3'
      }] }
    };
    window.llToolsFlashcardsMessages = {
      listeningToggleAria: 'Pause or resume',
      listeningBackAria: 'Previous',
      listeningForwardAria: 'Next',
      listeningRapidAria: 'Rapid',
      listeningLoopAria: 'Loop',
      starWord: 'Star word'
    };
    window.llToolsStudyPrefs = {starMode: 'normal', starredWordIds: []};
    window.jQuery.fx.off = true;
  }, { ratio, caption, preReader });
  for (const module of ['audio', 'loader', 'options', 'util', 'state', 'dom', 'effects', 'cards',
    'selection', 'results', 'audio-visualizer', 'modes/listening', 'main']) {
    await frame.addScriptTag({ path: path.join(root, 'js/flashcard-widget', module + '.js') });
  }
  await frame.evaluate(() => {
    window.initFlashcardWidget(['People and their families'], 'listening');
  });
  await expect(frame.locator(preReader ? '.ll-listening-picture-symbol' : '.listening-stack .quiz-image')).toBeVisible();
}

async function measurePlayer(frame) {
  return frame.evaluate(() => {
    const rect = selector => document.querySelector(selector).getBoundingClientRect();
    const header = rect('#ll-tools-flashcard-header'), picture = rect('.listening-placeholder');
    const wave = rect('#ll-tools-listening-visualizer'), controls = rect('#ll-tools-listening-controls');
    return {
      pictureSize: [picture.width, picture.height],
      scrollOverflows: ['#ll-tools-flashcard-content', '#ll-tools-flashcard'].map(selector => {
        const el = document.querySelector(selector);
        return el.scrollHeight - el.clientHeight;
      }),
      fits: picture.width > 0 && picture.height > 0 && header.bottom <= picture.top + 1
        && picture.bottom <= wave.top + 1 && wave.bottom <= controls.top + 1
        && controls.left >= 0 && controls.right <= innerWidth + 1 && controls.bottom <= innerHeight + 1
    };
  });
}

test.beforeEach(async ({ page }) => {
  await page.route('https://listen.test/**', route => route.fulfill({contentType: 'text/html', body: '<!doctype html>'}));
  await page.goto('https://listen.test/');
  await page.route('https://audio.test/**', route => route.fulfill({
    path: path.join(root, 'media/right-answer.mp3'), contentType: 'audio/mpeg',
    headers: { 'Access-Control-Allow-Origin': '*' }
  }));
});

test('Listen reserves room for the waveform and playback controls through phone rotation', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 });
  await launchListen(page.mainFrame());
  const pause = page.locator('#ll-listen-toggle');
  await pause.click();
  await expect(pause).toHaveAttribute('data-state', 'paused');
  for (const [width, height] of [[1280, 720], [1051, 846], [390, 844], [844, 390], [320, 568]]) {
    await page.setViewportSize({ width, height });
    await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
    const [w, h] = (await measurePlayer(page)).pictureSize;
    expect(Math.abs(w - h)).toBeLessThan(2);
    expect(w).toBeGreaterThan(width === 844 ? 100 : 250);
  }
});

test('pre-reader Listen shows spoken quantities and a visual countdown', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 720 });
  await launchListen(page.mainFrame(), { caption: '8', preReader: true });
  await expect(page.locator('.ll-listening-picture-symbol--count span')).toHaveCount(8);
  await expect(page.locator('.ll-listening-countdown-dot').first()).toBeVisible({ timeout: 12000 });
  await expect(page.locator('.listening-countdown .digit, .listening-placeholder .quiz-text, .ll-quiz-star-btn')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Next' })).toBeVisible();
  await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
});

test('the animated countdown fits without creating a Listen scrollbar', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 744 });
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await launchListen(page.mainFrame());
  // Wordset and standalone quiz pages both use this popup shell.
  await page.evaluate(() => document.body.classList.add('ll-qpg-popup-active'));
  const digit = page.locator('#ll-tools-listening-visualizer .ll-tools-listening-countdown .digit');
  await expect(digit).toBeVisible({ timeout: 12000 });
  await page.locator('#ll-listen-toggle').click();
  await expect(page.locator('#ll-listen-toggle')).toHaveAttribute('data-state', 'paused');
  await digit.evaluate(el => {
    const animation = el.getAnimations()[0];
    animation.pause();
    animation.currentTime = 240; // the peak of the 600ms digit pop
  });

  for (const [width, height] of [[390, 744], [844, 390]]) {
    await page.setViewportSize({ width, height });
    await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
    expect((await measurePlayer(page)).scrollOverflows).toEqual([0, 0]);
    const digitFits = await digit.evaluate(el => {
      const wave = el.closest('#ll-tools-listening-visualizer').getBoundingClientRect();
      const animated = el.getBoundingClientRect();
      return animated.top >= wave.top - 1 && animated.bottom <= wave.bottom + 1;
    });
    expect(digitFits).toBe(true);
  }

  await page.setViewportSize({ width: 390, height: 190 });
  const stack = page.locator('#ll-tools-flashcard');
  await expect.poll(async () => (await measurePlayer(page)).scrollOverflows[1]).toBeGreaterThan(0);
  const stackBounds = await stack.boundingBox();
  await page.mouse.move(stackBounds.x + stackBounds.width / 2, stackBounds.y + stackBounds.height / 2);
  await page.mouse.wheel(0, 40);
  await expect.poll(() => stack.evaluate(el => el.scrollTop)).toBeGreaterThan(0);
  await expect(page.locator('#ll-listen-forward')).toBeInViewport();
});

test('wide Listen pictures retain their proportions inside an embedded quiz', async ({ page }) => {
  await page.setContent('<iframe style="width:960px;height:650px"></iframe>');
  const frame = await page.locator('iframe').elementHandle().then(el => el.contentFrame());
  await launchListen(frame, { ratio: 2.5 });
  await expect.poll(async () => {
    const { fits, pictureSize: [w, h] } = await measurePlayer(frame);
    return fits && w >= 500 ? w / h : 0;
  }).toBeCloseTo(2.5, 1);
});

test('a tall Listen picture leaves room when its answer wraps in the waveform row', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 600 });
  const caption = 'The people who came to visit my family yesterday afternoon';
  await launchListen(page.mainFrame(), { ratio: 0.55, caption });
  await expect(page.locator('.listening-visualizer-text')).toHaveText(caption, {timeout: 12000});
  await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
  const [w, h] = (await measurePlayer(page)).pictureSize;
  expect(w / h).toBeCloseTo(0.55, 1);
  expect((await measurePlayer(page)).scrollOverflows).toEqual([0, 0]);
  expect(await page.locator('.listening-visualizer-text').evaluate(e => e.offsetHeight)).toBeGreaterThan(64);
});


test('Listen playback icons share the same outline and the star matches their button size', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await launchListen(page.mainFrame());
  const controls = page.locator('#ll-tools-listening-controls');
  const icons = controls.locator('.ll-listen-btn .ll-listen-icon');
  await expect(icons).toHaveCount(5);
  for (const icon of await icons.all()) {
    await expect(icon).toHaveAttribute('viewBox', '0 0 24 24');
    await expect(icon).toHaveAttribute('aria-hidden', 'true');
    await expect(icon).toHaveCSS('stroke-width', '2px');
    await expect(icon).toHaveCSS('stroke-linejoin', 'round');
    await expect(icon).toHaveCSS('fill', 'none');
    await expect(icon).toHaveCSS('width', '26px');
  }
  const toggle = controls.getByRole('button', { name: 'Pause or resume' });
  const playingPath = await toggle.locator('path').getAttribute('d');
  await toggle.click();
  await expect(toggle).toHaveAttribute('data-state', 'paused');
  await expect(toggle.locator('path')).not.toHaveAttribute('d', playingPath);

  const loop = controls.getByRole('button', { name: 'Loop' });
  await expect(loop).toHaveAttribute('aria-pressed', 'false');
  await loop.click();
  await expect(loop).toHaveAttribute('aria-pressed', 'true');
  await expect(loop.locator('svg')).toHaveCSS('stroke', 'rgb(29, 77, 153)');

  const star = controls.getByRole('button', { name: 'Star word' });
  await expect(star).toHaveCSS('width', '42px');
  await expect(star).toHaveCSS('height', '42px');
  await expect(star).toHaveCSS('border-radius', '8px');
  await star.click();
  await expect(star).toHaveAttribute('aria-pressed', 'true');
  await expect(star).toHaveText('★');
});
