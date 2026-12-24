const { expect } = require('@playwright/test');

const ADMIN_USER = process.env.LL_E2E_ADMIN_USER || '';
const ADMIN_PASS = process.env.LL_E2E_ADMIN_PASS || '';

function hasAdminCredentials() {
  return !!(ADMIN_USER && ADMIN_PASS);
}

function targetMatchesCurrentUrl(page, targetPath) {
  if (!targetPath) {
    return true;
  }

  try {
    const current = new URL(page.url());
    const target = new URL(targetPath, current.origin);
    const currentPath = current.pathname.replace(/\/index\.php$/, '/');
    const targetPathname = target.pathname.replace(/\/index\.php$/, '/');
    if (targetPathname === '/wp-admin/' && /^\/wp-admin(?:\/|$)/.test(currentPath)) {
      return true;
    }
    return currentPath === targetPathname && current.search === target.search;
  } catch (_) {
    return false;
  }
}

async function gotoAdminPath(page, targetPath) {
  const retryableGatewayStatuses = new Set([502, 503, 504]);
  const maxAttempts = 3;
  let response = null;

  for (let attempt = 1; attempt <= maxAttempts; attempt += 1) {
    response = await page.goto(targetPath, { waitUntil: 'commit', timeout: 90000 });

    const status = response && typeof response.status === 'function' ? response.status() : 0;
    if (!retryableGatewayStatuses.has(status)) break;
    if (attempt >= maxAttempts) {
      throw new Error(`Admin navigation failed with retryable HTTP ${status} after ${maxAttempts} attempts.`);
    }
    await page.waitForTimeout(750 * attempt);
  }

  await page.waitForLoadState('domcontentloaded', { timeout: 10000 }).catch(() => {});
  await page.waitForFunction(() => (
    /\/wp-login\.php/.test(window.location.href)
    || !!document.querySelector('#loginform, #wpwrap, #wpadminbar')
  ), null, { timeout: 60000 });
}

async function clickAndWaitForAdminNavigation(page, button, urlPredicate, timeout = 120000) {
  const retryableGatewayStatuses = new Set([502, 503, 504]);
  const responsePromise = page.waitForResponse((response) => {
    const request = response.request();
    if (!request.isNavigationRequest() || request.frame() !== page.mainFrame()) {
      return false;
    }

    try {
      return urlPredicate(new URL(response.url()));
    } catch (_) {
      return false;
    }
  }, { timeout });

  const [response] = await Promise.all([
    responsePromise,
    button.click({ timeout, noWaitAfter: true })
  ]);
  const status = response && typeof response.status === 'function' ? response.status() : 0;
  if (retryableGatewayStatuses.has(status)) {
    // The mutating POST already succeeded and redirected. Recover only the
    // idempotent destination GET; never resubmit the form action.
    await gotoAdminPath(page, response.url());
    return;
  }

  await page.waitForLoadState('domcontentloaded', { timeout: 60000 }).catch(() => {});
}

async function dismissAdminEmailVerification(page) {
  if (!/action=confirm_admin_email/.test(page.url())) {
    return;
  }

  const remindLaterLink = page.getByRole('link', { name: /Remind me later/i }).first();
  if ((await remindLaterLink.count()) > 0) {
    await remindLaterLink.click();
    await page.waitForURL((url) => !/action=confirm_admin_email/.test(url.toString()), {
      timeout: 60000
    }).catch(() => {});
    return;
  }

  const confirmButton = page.getByRole('button', { name: /The email is correct/i }).first();
  if ((await confirmButton.count()) > 0) {
    await confirmButton.click();
    await page.waitForURL((url) => !/action=confirm_admin_email/.test(url.toString()), {
      timeout: 60000
    }).catch(() => {});
  }
}

async function fillWordPressLogin(page, username, password) {
  // Core's delayed wp_attempt_focus can redirect keystrokes between fields.
  // Set both controls in one browser task and let the caller submit normally.
  await page.locator('#loginform').evaluate((form, values) => {
    for (const [field, value] of [['log', values.username], ['pwd', values.password]]) {
      const input = form.elements.namedItem(field);
      input.value = value;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }, { username, password });
}

async function ensureLoggedIntoAdmin(page, targetPath = '/wp-admin/') {
  await gotoAdminPath(page, targetPath);

  const loginForm = page.locator('#loginform');
  if (/\/wp-login\.php/.test(page.url()) || (await loginForm.count()) > 0) {
    await expect(page.locator('#user_login')).toBeVisible({ timeout: 30000 });
    await fillWordPressLogin(page, ADMIN_USER, ADMIN_PASS);
    await page.click('#wp-submit');
    await page.waitForURL((url) => !/wp-login\.php/.test(url.toString()), {
      timeout: 60000
    }).catch(() => {});
  }

  await dismissAdminEmailVerification(page);

  if (!targetMatchesCurrentUrl(page, targetPath)) {
    await gotoAdminPath(page, targetPath);
    await dismissAdminEmailVerification(page);
  }

  await expect(page.locator('body.wp-admin #wpwrap')).toBeVisible({ timeout: 60000 });
}

async function adminRest(page, path, { method = 'GET', body = null, timeoutMs = 30000 } = {}) {
  const performRequest = async () => page.evaluate(async ({ requestPath, requestMethod, requestBody, requestTimeoutMs }) => {
    const nonce = window.wpApiSettings && window.wpApiSettings.nonce;
    if (!nonce) {
      return { error: 'missing-rest-nonce' };
    }

    const controller = new AbortController();
    const timeout = Math.max(1000, Number(requestTimeoutMs) || 30000);
    let timeoutId = 0;

    const requestPromise = (async () => {
      let response;
      let data = null;
      try {
        response = await fetch(requestPath, {
          method: requestMethod,
          headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce
          },
          body: requestBody ? JSON.stringify(requestBody) : undefined,
          signal: controller.signal
        });

        try {
          data = await response.json();
        } catch (_) {
          data = null;
        }
      } catch (error) {
        return { error: error && error.name === 'AbortError' ? 'rest-request-timeout' : 'rest-request-failed' };
      }

      if (!response) {
        return { error: 'rest-request-failed' };
      }

      return {
        ok: response.ok,
        status: response.status,
        data
      };
    })();

    const timeoutPromise = new Promise((resolve) => {
      timeoutId = window.setTimeout(() => {
        try {
          controller.abort();
        } catch (_) {}
        resolve({ error: 'rest-request-timeout' });
      }, timeout);
    });

    const result = await Promise.race([requestPromise, timeoutPromise]);
    if (timeoutId) {
      window.clearTimeout(timeoutId);
    }
    return result;
  }, { requestPath: path, requestMethod: method, requestBody: body, requestTimeoutMs: timeoutMs });

  let result = await performRequest();
  if (result && result.error === 'missing-rest-nonce') {
    await page.context().clearCookies().catch(() => {});
    await ensureLoggedIntoAdmin(page);
    result = await performRequest();
  }

  if (!result || result.error) {
    throw new Error(`REST ${method} ${path} failed: ${result && result.error ? result.error : 'unknown error'}`);
  }
  if (!result.ok) {
    throw new Error(`REST ${method} ${path} failed: HTTP ${result.status} ${JSON.stringify(result.data)}`);
  }

  return result.data;
}

async function createWpPage(page, { title, content, status = 'publish', timeoutMs = 30000 }) {
  await ensureLoggedIntoAdmin(page);

  const data = await adminRest(page, '/wp-json/wp/v2/pages', {
    method: 'POST',
    body: { title, content, status },
    timeoutMs
  });
  if (!data || !data.id || !data.link) {
    throw new Error('Failed to create page: REST response missing id/link');
  }

  return {
    id: data.id,
    link: data.link
  };
}

async function deleteWpPage(page, pageId) {
  if (!pageId || page.isClosed()) {
    return;
  }

  try {
    await ensureLoggedIntoAdmin(page);
    await adminRest(page, `/wp-json/wp/v2/pages/${pageId}?force=true`, {
      method: 'DELETE',
      timeoutMs: 10000
    });
  } catch (_) {
    // Best-effort cleanup should not hide the behavior under test.
  }
}

module.exports = {
  adminRest,
  clickAndWaitForAdminNavigation,
  createWpPage,
  deleteWpPage,
  dismissAdminEmailVerification,
  ensureLoggedIntoAdmin,
  fillWordPressLogin,
  gotoAdminPath,
  hasAdminCredentials
};
