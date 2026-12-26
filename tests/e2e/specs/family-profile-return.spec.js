const { test, expect } = require('@playwright/test');
const path = require('node:path');

test('a parent session that ended while the child menu was open offers sign-in in both menus', async ({ page }) => {
  const origin = 'https://family.test';
  const menu = `<section data-family-menu data-nonce="nonce" data-endpoint="/ajax">
    <button data-family-return hidden>Back to parent profile</button>
    <details data-family-return-with-pin open><summary>Back to parent profile</summary>
      <form data-family-form="return"><input type="password" name="pin"><button>Switch profile</button></form>
    </details>
    <a data-family-parent-signin href="/giris/" hidden>Back to parent profile</a>
    <p data-family-status role="status"></p></section>`;
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: menu + menu }));
  await page.route(origin + '/ajax', route => route.fulfill({
    status: 403, json: { success: false, data: { code: 'switch_unavailable', message: 'Sign in again.' } }
  }));
  await page.route(origin + '/giris/', route => route.fulfill({ contentType: 'text/html', body: '<h1>Sign in</h1>' }));
  await page.goto(origin);
  await page.addScriptTag({ path: path.resolve(__dirname, '../../../js/family-profiles.js') });
  const menus = page.locator('[data-family-menu]');
  const used = menus.last();
  await menus.first().locator('input').fill('1111');
  await used.locator('input').fill('2222');
  await used.getByRole('button', { name: 'Switch profile' }).click();
  await expect(used.getByRole('link')).toBeFocused();
  for (const menu of await menus.all()) {
    await expect(menu.getByRole('link')).toBeVisible();
    await expect(menu.locator('[data-family-return-with-pin]')).toBeHidden();
    await expect(menu.locator('[data-family-return]')).toBeHidden();
    await expect(menu.locator('input')).toHaveValue('');
  }
  await used.getByRole('link').click();
  await expect(page.getByRole('heading')).toHaveText('Sign in');
});

for (const [reason, response] of [
  ['expired nonce', { status: 403, json: { success: false, data: { code: 'invalid_session' } } }],
  ['signed-out child', { status: 400, body: '0' }]
]) {
  test(`a stale child page refreshes after ${reason} without replaying the PIN`, async ({ page }) => {
    const origin = 'https://family.test';
    let loads = 0;
    const requests = [];
    await page.route(origin + '/', route => {
      loads++;
      return route.fulfill({ contentType: 'text/html', body: `<section data-family-menu data-nonce="n${loads}" data-endpoint="/ajax">
        <details data-family-return-with-pin open><summary>Back to parent profile</summary>
          <form data-family-form="return"><input type="password" name="pin"><button>Switch profile</button></form>
        </details><p data-family-status></p></section><script src="/switch.js"></script>` });
    });
    await page.route(origin + '/switch.js', route => route.fulfill({
      contentType: 'application/javascript', path: path.resolve(__dirname, '../../../js/family-profiles.js')
    }));
    await page.route(origin + '/ajax', route => {
      requests.push(Object.fromEntries(new URLSearchParams(route.request().postData())));
      return route.fulfill(response);
    });
    await page.goto(origin);
    await page.locator('input').fill('1234');
    await page.getByRole('button', { name: 'Switch profile' }).click();
    await expect(page.locator('[data-family-menu]')).toHaveAttribute('data-nonce', 'n2');
    await expect(page.locator('input')).toHaveValue('');
    expect(requests).toHaveLength(1);
    expect(requests[0]).toMatchObject({ _ajax_nonce: 'n1', pin: '1234' });
  });
}
