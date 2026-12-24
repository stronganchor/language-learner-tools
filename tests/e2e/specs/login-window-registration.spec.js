const { test, expect } = require('@playwright/test');
const path = require('node:path');
const script = path.resolve(__dirname, '../../../js/login-window.js');
const origin = 'https://registration.test';

async function mount(page, delayed) {
  await page.addInitScript(() => {
    window.llToolsLoginWindow = { ajaxUrl: '/ajax', suggestUsernameNonce: 'fixture' };
    window.suggestions = {};
    window.fetch = async (_url, options) => ({ json: () => new Promise(resolve => {
      const email = new URLSearchParams(options.body).get('email');
      window.suggestions[email] = username => resolve({ success: true, data: { username } });
    }) });
  });
  await page.route(origin + '/script', route => route.fulfill({ path: script, contentType: 'application/javascript' }));
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: `
    <main data-ll-tools-login-window>
      <label>Register<input type="checkbox" data-ll-auth-toggle></label>
      <div data-ll-auth-section="login"><input name="log"></div>
      <div data-ll-auth-section="register" hidden>
        <a data-ll-switch-to-login href="/?ll_tools_auth=login#ll-tools-auth-window">Sign in</a>
        <label>Email<input data-ll-register-email></label><label>Username<input data-ll-register-username></label>
        <input type="hidden" data-ll-register-username-custom value="0">
      </div>
    </main>${delayed ? '' : '<script src="/script"></script>'}` }));
  await page.goto(origin + '/');
  if (delayed) await page.addScriptTag({ path: script });
  await page.getByLabel('Register').check();
}

test('registration controls initialize when the script loads after the page', async ({ page }) => {
  await mount(page, true);
  await expect(page.getByLabel('Email')).toBeVisible();
});

test('returning learners can switch to sign-in without losing a partially filled registration', async ({ page }) => {
  await mount(page, false);
  await page.getByLabel('Email').fill('learner@example.test');
  await page.getByRole('link', { name: 'Sign in' }).click();
  await expect(page.locator('input[name="log"]')).toBeFocused();
  await expect(page.getByLabel('Register')).not.toBeChecked();
  await expect(page.getByLabel('Email')).toBeHidden();
  await page.getByLabel('Register').check();
  await expect(page.getByLabel('Email')).toHaveValue('learner@example.test');
});

test('an old username suggestion cannot replace a new email or a manually chosen username', async ({ page }) => {
  await mount(page, false);
  const email = page.getByLabel('Email');
  const username = page.getByLabel('Username');
  await email.fill('first@example.test');
  await expect.poll(() => page.evaluate(() => !!window.suggestions['first@example.test'])).toBe(true);
  await email.fill('second');
  await page.evaluate(() => window.suggestions['first@example.test']('first42'));
  expect(await username.inputValue()).toBe('second');
  await email.fill('second@example.test');
  await expect.poll(() => page.evaluate(() => !!window.suggestions['second@example.test'])).toBe(true);
  await username.fill('my-choice');
  await page.evaluate(() => window.suggestions['second@example.test']('second42'));
  expect(await username.inputValue()).toBe('my-choice');
});
