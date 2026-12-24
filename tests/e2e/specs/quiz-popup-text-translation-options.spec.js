const { test, expect } = require('@playwright/test');
const path = require('path');
const { runWpCliJson } = require('../helpers/wp-cli');

test.describe.configure({ timeout: 240000 });

function seedFixture() {
  const scriptPath = path.resolve(__dirname, '..', 'fixtures', 'seed-quiz-popup-text-translation-options.php');
  return runWpCliJson(['eval-file', scriptPath], { timeoutMs: 120000 });
}

test('wordset hub can cancel a cold quiz and retry failed assets on the same page', async ({ page }) => {
  let fixture;
  try {
    fixture = seedFixture();
  } catch (error) {
    test.skip(!!error?.isWpCliUnavailable, 'WordPress CLI is required for the native hub fixture.');
    throw error;
  }
  const errors = [];
  page.on('dialog', async (dialog) => {
    errors.push(dialog.message());
    await dialog.dismiss();
  });
  await page.route('**/wp-content/uploads/ll-tools-e2e/**', (route) =>
    route.fulfill({ contentType: 'audio/wav', body: silentWavBuffer() }));
  let releaseDashboard;
  const dashboardReady = new Promise((resolve) => { releaseDashboard = resolve; });
  await page.route('**/js/wordset-pages.js*', async (route) => {
    await dashboardReady;
    await route.continue();
  });
  await page.goto(fixture.wordsetPageUrl, { waitUntil: 'commit' });
  const trigger = page.locator('[data-ll-wordset-category-mode][data-mode="practice"]').first();
  await expect(trigger).toBeVisible();
  const coldAssets = await page.evaluate(() => performance.getEntriesByType('resource')
    .filter((entry) => /\/(?:js\/flashcard-widget\/|css\/flashcard\/|media\/(?:right|wrong)-answer\.mp3)/.test(entry.name))
    .map((entry) => entry.name));
  expect(coldAssets).toEqual([]);
  const assets = page.locator('template[data-ll-quiz-assets]');
  const popup = page.locator('#ll-tools-flashcard-quiz-popup');
  const script = '**/flashcard-widget/main.js*';
  let release;
  const hold = new Promise((resolve) => { release = resolve; });
  await page.route(script, async (route) => {
    await hold;
    await route.abort();
  });
  try {
    await trigger.press('Enter');
    await expect(page.locator('.ll-wordset-early-quiz-status')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(trigger).not.toHaveAttribute('aria-busy', 'true');
    await trigger.press('Space');
    releaseDashboard();
    await expect(assets).toHaveCount(1);
    await expect(popup.getByRole('status')).toBeVisible();
    await expect(popup.getByRole('button', { name: 'Close' })).toBeFocused();
    await page.keyboard.press('Shift+Tab');
    await expect(popup.getByRole('button', { name: 'Close' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(popup).toBeHidden();
    await expect(trigger).toBeFocused();

    // Listening does not wait for a category data request before committing.
    const listening = page.locator('[data-ll-wordset-category-mode][data-mode="listening"]').first();
    await page.clock.install();
    await listening.press('Enter');
    await expect(popup.getByRole('status')).toBeVisible();
    await page.clock.fastForward(31000);
    await expect(popup).toBeHidden();
    const reload = page.getByRole('button', { name: 'Reload' });
    await expect(reload).toBeFocused();
    // The first transport is still stalled. Reload must abandon the original
    // document before that request completes or any stale launch can run.
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), reload.click()]);
    await expect(assets).toHaveCount(1);
    await expect(popup).toBeHidden();
  } finally {
    releaseDashboard();
    release();
  }
  await trigger.press('Enter');
  await expect.poll(() => errors.length).toBe(1);
  await expect(popup).toBeHidden();
  await expect(trigger).toBeFocused();
  await page.unroute(script);
  await trigger.press('Enter');
  await expect(popup.locator('.flashcard-container.text-based .quiz-text').first()).toBeVisible({ timeout: 60000 });
  await expect(assets).toHaveCount(0);
  expect(await page.evaluate(() => window.llToolsFlashcardsData.quiz_mode)).toBe('practice');
  expect(errors).toHaveLength(1);
});

function writeAscii(buffer, offset, value) {
  buffer.write(value, offset, value.length, 'ascii');
}

function silentWavBuffer() {
  const sampleRate = 8000;
  const channels = 1;
  const bitsPerSample = 16;
  const sampleCount = 960;
  const dataSize = sampleCount * channels * (bitsPerSample / 8);
  const buffer = Buffer.alloc(44 + dataSize);
  const byteRate = sampleRate * channels * (bitsPerSample / 8);
  const blockAlign = channels * (bitsPerSample / 8);

  writeAscii(buffer, 0, 'RIFF');
  buffer.writeUInt32LE(36 + dataSize, 4);
  writeAscii(buffer, 8, 'WAVE');
  writeAscii(buffer, 12, 'fmt ');
  buffer.writeUInt32LE(16, 16);
  buffer.writeUInt16LE(1, 20);
  buffer.writeUInt16LE(channels, 22);
  buffer.writeUInt32LE(sampleRate, 24);
  buffer.writeUInt32LE(byteRate, 28);
  buffer.writeUInt16LE(blockAlign, 32);
  buffer.writeUInt16LE(bitsPerSample, 34);
  writeAscii(buffer, 36, 'data');
  buffer.writeUInt32LE(dataSize, 40);

  return buffer;
}

test('quiz popup keeps text translation answer options from a paged launch card', async ({ page }) => {
  let fixture;
  try {
    fixture = seedFixture();
  } catch (error) {
    if (error && error.isWpCliUnavailable) {
      test.skip(true, `Unable to seed WordPress quiz popup translation fixture through WP-CLI: ${error.message}`);
      return;
    }
    throw error;
  }

  const fixtureAudio = silentWavBuffer();
  await page.route('**/wp-content/uploads/ll-tools-e2e/**', async (route) => {
    await route.fulfill({
      status: 200,
      contentType: 'audio/wav',
      body: fixtureAudio
    });
  });

  const startupAssets = [];
  page.on('request', (request) => {
    if (/\/(?:js\/flashcard-widget\/|css\/flashcard\/|media\/(?:right|wrong)-answer\.mp3)/.test(request.url())) {
      startupAssets.push(request.url());
    }
  });
  await page.goto(fixture.pagePath, { waitUntil: 'domcontentloaded' });

  const trigger = page.locator('.ll-quiz-page-trigger').filter({
    hasText: fixture.categoryName
  }).first();
  await expect(trigger).toBeVisible({ timeout: 60000 });
  // A cold quiz catalog can replace its loading notice with a same-page
  // navigation. The launch card is parsed before footer scripts on that
  // response, so wait for the single-owner flashcard bootstrap to execute.
  await page.waitForFunction(
    () => Boolean(window.llToolsFlashcardsData),
    null,
    { timeout: 60000 }
  );
  expect(startupAssets).toEqual([]);
  await expect(page.locator('template[data-ll-quiz-assets]')).toHaveCount(1);

  const triggerData = await trigger.evaluate((el) => ({
    mode: el.getAttribute('data-mode') || '',
    displayMode: el.getAttribute('data-display-mode') || '',
    promptType: el.getAttribute('data-prompt-type') || '',
    optionType: el.getAttribute('data-option-type') || '',
    wordsetId: el.getAttribute('data-wordset-id') || ''
  }));
  expect(triggerData).toMatchObject({
    mode: 'practice',
    displayMode: 'text_translation',
    promptType: 'audio',
    optionType: 'text_translation',
    wordsetId: String(fixture.wordsetId)
  });

  await page.evaluate((categoryName) => {
    const data = window.llToolsFlashcardsData;
    if (!data) {
      throw new Error('Flashcard launch data is unavailable');
    }
    const categories = Array.isArray(data.categories) ? data.categories : [];
    const target = String(categoryName || '').trim().toLowerCase();
    data.categories = categories.filter((entry) => {
      const name = String(entry && entry.name || '').trim().toLowerCase();
      const slug = String(entry && entry.slug || '').trim().toLowerCase();
      return name !== target && slug !== target;
    });
  }, fixture.categoryName);

  const blockedAsset = '**/flashcard-widget/main.js*';
  await page.route(blockedAsset, (route) => route.abort());
  await trigger.press('Space');
  const recovery = page.locator('.ll-quiz-grid-load-status');
  const retry = recovery.locator('.ll-quiz-pages-catalog-retry');
  await expect(retry).toBeVisible();
  await expect(recovery.getByRole('link')).toHaveAttribute('href', await trigger.getAttribute('href'));
  await page.unroute(blockedAsset);
  const wordsResponsePromise = page.waitForResponse((response) => {
    if (!response.url().includes('/wp-admin/admin-ajax.php')) {
      return false;
    }
    const postData = response.request().postData() || '';
    return response.status() === 200
      && postData.includes('action=ll_get_flashcard_payload_page')
      && postData.includes(`wordset=${fixture.wordsetId}`)
      && postData.includes('prompt_type=audio')
      && postData.includes('option_type=text_translation');
  }, { timeout: 90000 });

  await retry.click();

  const popup = page.locator('#ll-tools-flashcard-quiz-popup');
  await expect(popup).toBeVisible({ timeout: 60000 });
  await expect(page.locator('body')).toHaveClass(/ll-qpg-popup-active/);

  const wordsResponse = await wordsResponsePromise;
  expect(wordsResponse.ok()).toBe(true);
  const wordsPayload = await wordsResponse.json();
  expect(wordsPayload.success).toBe(true);
  const wordsRows = Array.isArray(wordsPayload.data?.rows) ? wordsPayload.data.rows : [];
  expect(wordsRows.length).toBeGreaterThanOrEqual(fixture.words.length);

  const launchCategory = await page.evaluate((categoryName) => {
    const target = String(categoryName || '').trim().toLowerCase();
    const categories = Array.isArray(window.llToolsFlashcardsData?.categories)
      ? window.llToolsFlashcardsData.categories
      : [];
    return categories.find((entry) => {
      const name = String(entry && entry.name || '').trim().toLowerCase();
      const slug = String(entry && entry.slug || '').trim().toLowerCase();
      return name === target || slug === target;
    }) || null;
  }, fixture.categoryName);
  expect(launchCategory).toMatchObject({
    mode: 'text_translation',
    prompt_type: 'audio',
    option_type: 'text_translation'
  });

  const rowsByTitle = new Map(wordsRows.map((word) => [String(word.title || '').trim(), word]));
  for (const word of fixture.words) {
    const row = rowsByTitle.get(String(word.title || '').trim());
    expect(row, `AJAX row for ${word.title}`).toBeTruthy();
    expect(String(row.translation || '').trim()).toBe(word.translation);
    expect(String(row.label || '').trim()).toBe(word.translation);
    expect(String(row.label || '').trim()).not.toBe(word.title);
  }

  const answerLabels = popup.locator('#ll-tools-flashcard .flashcard-container.text-based .quiz-text');
  await expect(answerLabels.first()).toBeVisible({ timeout: 90000 });
  await expect.poll(async () => answerLabels.count(), { timeout: 90000 }).toBeGreaterThanOrEqual(2);

  const renderedLabels = await answerLabels.evaluateAll((nodes) => nodes.map((node) => String(node.textContent || '').trim()).filter(Boolean));
  const translationSet = new Set(fixture.words.map((word) => word.translation));
  const titleSet = new Set(fixture.words.map((word) => word.title));

  expect(renderedLabels.length).toBeGreaterThanOrEqual(2);
  for (const label of renderedLabels) {
    expect(translationSet.has(label), `Expected rendered answer "${label}" to be a translation`).toBe(true);
    expect(titleSet.has(label), `Expected rendered answer "${label}" not to be the Zazaki title`).toBe(false);
  }

  await expect(popup.locator('#ll-tools-flashcard .flashcard-container.ll-answer-option-image-card')).toHaveCount(0);

  await page.locator('#ll-tools-close-flashcard').click({ force: true });
  await expect(popup).toBeHidden({ timeout: 30000 });
  await expect(page.locator('body')).not.toHaveClass(/ll-qpg-popup-active/);
});
