const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const progressSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/content-lesson-progress.js'),
  'utf8'
);
const progressCss = fs.readFileSync(
  path.resolve(__dirname, '../../../css/content-lesson-pages.css'),
  'utf8'
);

async function mountProgressControl(page, options = {}) {
  await page.goto('https://example.test/');
  await page.setContent(`
    <style>${progressCss}</style>
    <div class="ll-content-lesson-progress">
      <button
        type="button"
        data-ll-content-lesson-progress
        data-lesson-id="42"
        data-completed="0"
        aria-pressed="false">
        <span class="ll-content-lesson-progress-button__icon">○</span>
        <span data-ll-content-lesson-progress-label>Mark complete</span>
      </button>
      <span class="ll-content-lesson-progress-status" data-ll-content-lesson-progress-status data-state="idle"></span>
    </div>
  `);
  await page.evaluate((requestTimeoutMs) => {
    window.llToolsContentLessonProgress = {
      ajaxUrl: 'https://example.test/wp-admin/admin-ajax.php',
      nonce: 'progress-nonce',
      action: 'll_tools_content_lesson_completion',
      requestTimeoutMs,
      i18n: {
        complete: 'Completed',
        incomplete: 'Mark complete',
        saving: 'Saving...',
        saved: 'Progress saved.',
        error: 'Lesson progress could not be saved.',
        timeout: 'Saving took too long. Please retry.',
        retry: 'Retry'
      }
    };
  }, Number(options.requestTimeoutMs || 1000));
  await page.addScriptTag({ content: progressSource });
}

test('content lesson completion autosaves and updates accessible state once', async ({ page }) => {
  const requests = [];
  await page.route('https://example.test/**', async (route) => {
    if (!route.request().url().includes('/wp-admin/admin-ajax.php')) {
      await route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html>' });
      return;
    }
    requests.push(new URLSearchParams(route.request().postData() || ''));
    await new Promise((resolve) => setTimeout(resolve, 75));
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data: { completed: true } })
    });
  });

  await mountProgressControl(page);
  // Re-evaluating the bundle must not bind a second click handler.
  await page.addScriptTag({ content: progressSource });

  const button = page.locator('[data-ll-content-lesson-progress]');
  const status = page.locator('[data-ll-content-lesson-progress-status]');
  await button.click();
  await expect(status).toHaveAttribute('data-state', 'saving');
  await expect(button).toBeDisabled();
  await expect(status).toHaveText('Progress saved.');
  await expect(status).toHaveAttribute('data-state', 'saved');
  await expect(button).toHaveAttribute('aria-pressed', 'true');
  await expect(button).toHaveAttribute('data-completed', '1');
  await expect(button).toHaveClass(/is-completed/);
  await expect(button.locator('[data-ll-content-lesson-progress-label]')).toHaveText('Completed');
  await expect(button).toBeEnabled();

  expect(requests).toHaveLength(1);
  expect(requests[0].get('action')).toBe('ll_tools_content_lesson_completion');
  expect(requests[0].get('nonce')).toBe('progress-nonce');
  expect(requests[0].get('lesson_id')).toBe('42');
  expect(requests[0].get('completed')).toBe('1');
});

test('content lesson completion keeps its prior state when saving fails', async ({ page }) => {
  await page.route('https://example.test/**', async (route) => {
    if (!route.request().url().includes('/wp-admin/admin-ajax.php')) {
      await route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html>' });
      return;
    }
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, data: { message: 'Completion is blocked.' } })
    });
  });

  await mountProgressControl(page);
  const button = page.locator('[data-ll-content-lesson-progress]');
  const status = page.locator('[data-ll-content-lesson-progress-status]');
  await button.click();

  await expect(status).toHaveAttribute('data-state', 'error');
  await expect(status).toHaveText('Completion is blocked.');
  await expect(button).toHaveAttribute('aria-pressed', 'false');
  await expect(button).toHaveAttribute('data-completed', '0');
  await expect(button.locator('[data-ll-content-lesson-progress-label]')).toHaveText('Retry');
  await expect(button).toBeEnabled();
});

test('content lesson completion localizes transport and malformed response failures', async ({ page }) => {
  let attempt = 0;
  await page.route('https://example.test/**', async (route) => {
    if (!route.request().url().includes('/wp-admin/admin-ajax.php')) {
      await route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html>' });
      return;
    }
    attempt += 1;
    if (attempt === 1) {
      await route.abort('failed');
      return;
    }
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: '<html>not json</html>'
    });
  });

  await mountProgressControl(page);
  const button = page.locator('[data-ll-content-lesson-progress]');
  const status = page.locator('[data-ll-content-lesson-progress-status]');

  await button.click();
  await expect(status).toHaveText('Lesson progress could not be saved.');
  await expect(status).not.toContainText('Failed to fetch');
  await expect(button.locator('[data-ll-content-lesson-progress-label]')).toHaveText('Retry');

  await button.click();
  await expect(status).toHaveText('Lesson progress could not be saved.');
  await expect(status).not.toContainText('JSON');
  await expect(button).toHaveAttribute('data-completed', '0');
});

test('content lesson completion times out, restores retry, and fences the stale attempt', async ({ page }) => {
  let attempt = 0;
  await page.route('https://example.test/**', async (route) => {
    if (!route.request().url().includes('/wp-admin/admin-ajax.php')) {
      await route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html>' });
      return;
    }
    attempt += 1;
    if (attempt === 1) {
      await new Promise((resolve) => setTimeout(resolve, 150));
    }
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data: { completed: true } })
    });
  });

  await mountProgressControl(page, { requestTimeoutMs: 40 });
  const button = page.locator('[data-ll-content-lesson-progress]');
  const status = page.locator('[data-ll-content-lesson-progress-status]');
  const label = button.locator('[data-ll-content-lesson-progress-label]');

  await button.click();
  await expect(status).toHaveAttribute('data-state', 'timeout');
  await expect(status).toHaveText('Saving took too long. Please retry.');
  await expect(status).toHaveCSS('color', 'rgb(159, 36, 29)');
  await expect(label).toHaveText('Retry');
  await expect(button).toBeEnabled();
  await expect(button).toHaveAttribute('data-completed', '0');

  await button.click();
  await expect(status).toHaveAttribute('data-state', 'saved');
  await expect(label).toHaveText('Completed');
  await expect(button).toHaveAttribute('data-completed', '1');
  expect(attempt).toBe(2);
});

test('a stalled response body releases the completion control and cannot overwrite a retry', async ({ page }) => {
  await page.route('https://example.test/**', (route) => route.fulfill({ body: '<!doctype html>' }));
  await mountProgressControl(page, { requestTimeoutMs: 75 });
  await page.evaluate(() => {
    // Older WebViews can fetch without supporting cancellation.
    window.AbortController = undefined;
    let first = true;
    window.fetch = async function () {
      if (first) {
        first = false;
        return { ok: true, json: () => new Promise((resolve) => { window.finishOldSave = resolve; }) };
      }
      return { ok: true, json: async () => ({ success: true, data: { completed: true } }) };
    };
  });

  const button = page.locator('[data-ll-content-lesson-progress]');
  const status = page.locator('[data-ll-content-lesson-progress-status]');
  await button.click();
  await expect(status).toHaveAttribute('data-state', 'timeout', { timeout: 2000 });
  await button.click();
  await expect(status).toHaveAttribute('data-state', 'saved');
  await page.evaluate(() => window.finishOldSave({ success: true, data: { completed: false } }));
  await expect(button).toHaveAttribute('data-completed', '1');
});

test('content lesson completion requires an explicit boolean receipt', async ({ page }) => {
  await page.route('https://example.test/**', (route) => route.fulfill({
    contentType: route.request().method() === 'POST' ? 'application/json' : 'text/html',
    body: route.request().method() === 'POST'
      ? JSON.stringify({ success: true, data: {} })
      : '<!doctype html>'
  }));
  await mountProgressControl(page);

  const button = page.locator('[data-ll-content-lesson-progress]');
  const status = page.locator('[data-ll-content-lesson-progress-status]');
  await button.click();
  await expect(status).toHaveAttribute('data-state', 'error', { timeout: 2000 });
  await expect(button).toHaveAttribute('data-completed', '0');
  await expect(button.locator('[data-ll-content-lesson-progress-label]')).toHaveText('Retry');
});
