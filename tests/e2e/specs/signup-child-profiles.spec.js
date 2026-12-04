const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const plugin = path.resolve(__dirname, '../../..');
const origin = 'https://family-signup.test';
const year = 2026;

// Exercise the production row template and its controls without creating real users.
function renderChildren(prefill = []) {
  const script = `
    define('ABSPATH', __DIR__);
    define('LL_TOOLS_FAMILY_MAX_CHILD_PROFILES', 12);
    define('LL_TOOLS_FAMILY_REGISTRATION_MIN_BIRTH_YEAR', 1900);
    function __($value, $domain) { return $value; }
    function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
    function esc_attr($value) { return esc_html($value); }
    function esc_url($value) { return esc_html($value); }
    function esc_html_e($value, $domain) { echo esc_html($value); }
    function esc_attr_e($value, $domain) { echo esc_attr($value); }
    function checked($value) { if ($value) echo 'checked="checked"'; }
    function ll_tools_family_registration_current_year() { return ${year}; }
    function ll_tools_family_avatar_crop_style($picture) { return ''; }
    function ll_tools_family_render_avatar_silhouette() { echo '<span>◎</span>'; }
    function ll_tools_family_avatar_pool() {
        return [
            ['value' => '120', 'label' => 'Fox', 'url' => '/fox.svg', 'symbol' => ''],
            ['value' => '121', 'label' => 'Owl', 'url' => '/owl.svg', 'symbol' => ''],
            ['value' => '122', 'label' => 'Hare', 'url' => '/hare.svg', 'symbol' => ''],
        ];
    }
    require $argv[1] . '/includes/lib/family-registration-ui.php';
    ll_tools_family_render_registration_children(json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR));
  `;
  try {
    return execFileSync(process.env.LL_E2E_PHP_BIN || 'php', ['-n', '-r', script, plugin, JSON.stringify(prefill)], {
      encoding: 'utf8',
    });
  } catch (error) {
    test.skip(error.code === 'ENOENT', 'PHP CLI is required to render the signup child profile controls.');
    throw error;
  }
}

async function openSignup(page, prefill) {
  const children = renderChildren(prefill);
  await page.setViewportSize({ width: 320, height: 720 });
  await page.addInitScript(() => { Math.random = () => 0; });
  await page.route(origin + '/signup', route => route.fulfill({
    contentType: 'text/html; charset=utf-8',
    body: `<!doctype html>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <link rel="stylesheet" href="/login-window.css">
      <script src="/login-window.js" defer></script>
      <div class="ll-tools-login-window-wrap">
        <div class="ll-tools-login-window" data-ll-tools-login-window>
          <div class="ll-tools-login-window__register">
            <form action="/register" method="post">
              <input type="hidden" name="action" value="ll_tools_register_learner">
              ${children}
              <button type="submit">Create account</button>
            </form>
          </div>
        </div>
      </div>`,
  }));
  for (const [url, file, contentType] of [
    ['login-window.css', 'css/login-window.css', 'text/css'],
    ['login-window.js', 'js/login-window.js', 'text/javascript'],
  ]) {
    await page.route(origin + '/' + url, route => route.fulfill({ path: path.join(plugin, file), contentType }));
  }
  await page.route(origin + '/*.svg', route => route.fulfill({
    contentType: 'image/svg+xml',
    body: '<svg xmlns="http://www.w3.org/2000/svg" width="44" height="44"><circle cx="22" cy="22" r="22" fill="navy"/></svg>',
  }));
  await page.route(origin + '/register', route => route.fulfill({ status: 200, body: 'Signup captured' }));
  await page.goto(origin + '/signup');
  return page.locator('[data-ll-register-children]');
}

test('signup can add and remove children without mixing up their pictures or fields', async ({ page }) => {
  const section = await openSignup(page);
  const rows = section.locator('[data-ll-register-child-row]');
  await expect(section).toBeVisible();
  await expect(section).not.toHaveAttribute('open', '');
  const originalFields = await page.locator('form').evaluate(form => Object.fromEntries(new FormData(form)));
  expect(originalFields).toEqual({ action: 'll_tools_register_learner' });
  await section.locator(':scope > summary').click();
  await expect(rows).toHaveCount(0);

  const add = section.getByRole('button', { name: 'Add child profile', exact: true });
  await add.click();
  const first = rows.nth(0);
  await expect(first.getByLabel('First name')).toBeFocused();
  await expect(first.locator('[data-ll-register-child-preview] img')).toHaveAttribute('src', '/fox.svg');
  await first.getByLabel('First name').fill('Sîlan');
  await first.getByLabel('Birth year').fill(String(year - 3));

  await add.click();
  const second = rows.nth(1);
  await expect(second.getByLabel('First name')).toBeFocused();
  await expect(second.locator('[data-ll-register-child-preview] img')).toHaveAttribute('src', '/owl.svg');
  await second.getByLabel('First name').fill('Dara');
  await second.getByLabel('Birth year').fill(String(year - 8));

  const picker = second.locator('[data-ll-register-child-picker]');
  await picker.locator('summary').click();
  await expect(picker.getByRole('radio', { name: 'Fox' })).toBeDisabled();
  await picker.locator('label[title="Hare"]').click();
  await expect(picker.getByRole('radio', { name: 'Hare' })).toBeChecked();
  await expect(second.locator('[data-ll-register-child-preview] img')).toHaveAttribute('src', '/hare.svg');
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);

  await first.getByRole('button', { name: 'Remove child profile' }).click();
  await expect(rows).toHaveCount(1);
  await expect(rows.first().getByLabel('First name')).toHaveValue('Dara');
  await expect(rows.first().getByRole('radio', { name: 'Fox' })).toBeEnabled();
  const submission = page.waitForRequest(origin + '/register');
  await page.getByRole('button', { name: 'Create account' }).click();
  const fields = new URLSearchParams((await submission).postData());
  expect(Object.fromEntries(fields)).toEqual({
    action: 'll_tools_register_learner',
    'll_tools_register_children[1][first_name]': 'Dara',
    'll_tools_register_children[1][birth_year]': String(year - 8),
    'll_tools_register_children[1][avatar]': '122',
  });
});

test('signup restores a prefilled child and reopens validation fields if collapsed', async ({ page }) => {
  const section = await openSignup(page, [{ first_name: 'Rojîn', birth_year: '', avatar: '121' }]);
  await expect(section).toHaveAttribute('open', '');
  await expect(section.getByLabel('First name')).toHaveValue('Rojîn');
  await expect(section.locator('[data-ll-register-child-preview] img')).toHaveAttribute('src', '/owl.svg');
  await section.locator(':scope > summary').click();
  await expect(section).not.toHaveAttribute('open', '');

  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(section).toHaveAttribute('open', '');
  await expect(section.getByLabel('Birth year')).toBeVisible();
  await expect(page).toHaveURL(origin + '/signup');
});
