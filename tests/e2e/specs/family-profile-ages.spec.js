const { test, expect } = require('@playwright/test');
const path = require('node:path');

test('parents can set ages on creation and change them in either profile menu', async ({ page }) => {
  const origin = 'https://family.test';
  const options = '<option value="0-4">0–4</option><option value="5-9">5–9</option><option value="10+" selected>10+</option>';
  const menu = `<section data-family-menu data-endpoint="/ajax" data-nonce="nonce" data-added="Added" data-age-saved="Saved">
    <div data-family-children hidden></div>
    <template data-family-child-template><button data-family-child><span class="ll-family-avatar"><span data-family-avatar-symbol></span></span><span class="ll-family__child-name"></span></button></template>
    <details data-family-age-settings hidden><summary>Age settings</summary><div data-family-age-list></div>
      <template><label><span data-family-age-name></span><select data-family-age-child="0">${options}</select></label></template>
    </details>
    <details open><summary>Add child</summary><form data-family-form="create"><input name="display_name">
      <select name="age_range">${options}</select><button type="submit">Add</button></form></details>
    <p data-family-status role="status"></p></section>`;
  await page.route(origin + '/', route => route.fulfill({contentType: 'text/html', body: menu + menu}));
  const requests = [];
  await page.route(origin + '/ajax', route => {
    const fields = new URLSearchParams(route.request().postData());
    requests.push(Object.fromEntries(fields));
    if (fields.get('action') === 'll_tools_family_create_child') {
      return route.fulfill({json: {success: true, data: {child: {id: 7, name: 'Child', ageRange: fields.get('age_range')}}}});
    }
    if (requests.length === 2) return route.fulfill({status: 503, json: {success: false, data: {message: 'Try again'}}});
    return route.fulfill({json: {success: true, data: {childId: 7, ageRange: fields.get('age_range')}}});
  });
  await page.goto(origin);
  await page.addScriptTag({path: path.resolve(__dirname, '../../../js/family-profiles.js')});
  const menus = page.locator('[data-family-menu]');
  const create = menus.first().locator('[data-family-form="create"]');
  await create.locator('input').fill('Child');
  await create.locator('select').selectOption('0-4');
  await create.getByRole('button', {name: 'Add'}).click();
  await expect(menus.first().getByRole('status')).toHaveText('Added');
  expect(requests[0]).toMatchObject({action: 'll_tools_family_create_child', display_name: 'Child', age_range: '0-4'});
  const firstAge = menus.first().locator('[data-family-age-list] select');
  const secondAge = menus.last().locator('[data-family-age-list] select');
  await expect(firstAge).toHaveValue('0-4');
  await expect(secondAge).toHaveValue('0-4');
  await menus.last().getByText('Age settings').click();
  await secondAge.selectOption('5-9');
  await expect(menus.last().getByRole('status')).toHaveText('Try again');
  await expect(secondAge).toHaveValue('0-4');
  await secondAge.selectOption('5-9');
  await expect(menus.last().getByRole('status')).toHaveText('Saved');
  expect(requests[2]).toMatchObject({action: 'll_tools_family_set_child_age_range', child_id: '7', age_range: '5-9', _ajax_nonce: 'nonce'});
  await expect(firstAge).toHaveValue('5-9');
  await expect(secondAge).toHaveValue('5-9');
  await secondAge.selectOption('10+');
  await expect(firstAge).toHaveValue('10+');
  await expect(secondAge).toHaveValue('10+');
});
