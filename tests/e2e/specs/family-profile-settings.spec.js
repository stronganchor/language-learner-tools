const { test, expect } = require('@playwright/test');
const path = require('node:path');

test('parents can add a child by birth year and edit the child from either profile menu', async ({ page }) => {
  const origin = 'https://family.test';
  const year = new Date().getFullYear();
  const menu = `<section class="ll-family" data-family-menu data-endpoint="/ajax" data-nonce="nonce" data-added="Added"
    data-avatar-saved="Picture saved" data-settings-saved="Saved" data-avatar-loading="Loading">
    <div data-family-children hidden></div>
    <template data-family-child-template>
      <div class="ll-family__child-row" data-family-child-row>
        <button class="ll-family__child" data-family-child><span class="ll-family-avatar"><span data-family-avatar-symbol></span><span data-family-initial></span></span><span class="ll-family__child-name"></span></button>
        <details class="ll-family__action ll-family__child-settings" data-family-child-settings>
          <summary data-family-child-settings-label="Settings">Settings</summary>
          <form data-family-form="child-settings">
            <label>Display name<input name="display_name" required></label>
            <label>Birth year<input type="number" name="birth_year" min="1900" max="${year}"></label>
          </form>
          <details data-family-child-avatar-picker>
            <summary>Change picture</summary>
            <form data-family-form="avatar" data-family-avatar-user="0">
              <fieldset></fieldset>
              <template data-family-avatar-choice-template><label><input type="radio" name="avatar"><span data-family-choice-symbol></span></label></template>
              <p data-family-child-avatar-status role="status"></p>
              <button type="button" data-family-child-avatar-load hidden>Try again</button>
              <button type="submit" data-family-avatar-retry hidden>Try again</button>
            </form>
          </details>
          <p data-family-child-status role="status"></p>
        </details>
      </div>
    </template>
    <details open><summary>Add child</summary><form data-family-form="create">
      <label>Name<input name="display_name"></label>
      <label>Birth year<input name="birth_year"></label><button type="submit">Add</button>
    </form></details>
    <p data-family-status role="status"></p>
  </section>`;
  await page.route(origin + '/', route => route.fulfill({contentType: 'text/html', body: menu + menu}));
  const requests = [];
  const choices = [
    {value: 'fox', label: 'Fox', symbol: '🦊', selected: true, available: true},
    {value: 'owl', label: 'Owl', symbol: '🦉', selected: false, available: true},
    {value: 'hare', label: 'Hare', symbol: '🐇', selected: false, available: false},
  ];
  let firstBirthEdit = true;
  await page.route(origin + '/ajax', route => {
    const fields = Object.fromEntries(new URLSearchParams(route.request().postData()));
    requests.push(fields);
    let data;
    switch (fields.action) {
    case 'll_tools_family_create_child':
      data = {child: {id: 7, name: 'Ada', initial: 'A', birthYear: Number(fields.birth_year), avatarSymbol: '🦊'}};
      break;
    case 'll_tools_family_set_child_display_name':
      data = {childId: 7, name: fields.display_name, initial: 'D'};
      break;
    case 'll_tools_family_set_child_birth_year':
      if (firstBirthEdit) {
        firstBirthEdit = false;
        return route.fulfill({status: 503, json: {success: false, data: {message: 'Try again'}}});
      }
      data = {childId: 7, birthYear: fields.birth_year === '' ? null : Number(fields.birth_year)};
      break;
    case 'll_tools_family_get_child_avatar_settings':
      data = {choices};
      break;
    case 'll_tools_family_set_child_avatar':
      data = {avatar: {symbol: '🦉'}, choices: choices.map(choice => ({...choice, selected: choice.value === 'owl'}))};
      break;
    default:
      throw new Error('Unexpected profile action ' + fields.action);
    }
    return route.fulfill({json: {success: true, data}});
  });
  await page.setViewportSize({width: 320, height: 780});
  await page.goto(origin);
  await page.addStyleTag({path: path.resolve(__dirname, '../../../css/family-profiles.css')});
  await page.addScriptTag({path: path.resolve(__dirname, '../../../js/family-profiles.js')});
  const menus = page.locator('[data-family-menu]');
  const create = menus.first().locator('[data-family-form="create"]');
  await create.getByLabel('Name', {exact: true}).fill('Ada');
  await create.getByLabel('Birth year').fill(String(year - 4));
  await create.getByRole('button', {name: 'Add'}).click();
  await expect(menus.first().locator('[data-family-status]')).toHaveText('Added');
  expect(requests[0]).toMatchObject({action: 'll_tools_family_create_child', display_name: 'Ada', birth_year: String(year - 4)});
  const first = menus.first().locator('[data-family-child-settings="7"]');
  const second = menus.last().locator('[data-family-child-settings="7"]');
  const gear = second.locator('summary').first();
  const [gearBox, buttonBox] = await Promise.all([
    gear.boundingBox(), menus.last().getByRole('button', {name: 'Ada'}).boundingBox(),
  ]);
  expect(gearBox.width).toBeGreaterThanOrEqual(44);
  expect(buttonBox.x + buttonBox.width).toBeLessThanOrEqual(gearBox.x);
  await gear.click();
  const birthYear = second.getByLabel('Birth year');
  await expect(birthYear).toHaveValue(String(year - 4));
  const status = second.locator('[data-family-child-status]');
  await birthYear.fill(String(year - 7));
  await birthYear.press('Tab');
  await expect(status).toHaveText('Try again');
  await expect(birthYear).toHaveValue(String(year - 4));
  await birthYear.fill(String(year - 7));
  await birthYear.press('Tab');
  await expect(status).toHaveText('Saved');
  expect(requests[2]).toMatchObject({action: 'll_tools_family_set_child_birth_year', child_id: '7',
    birth_year: String(year - 7), _ajax_nonce: 'nonce'});
  await expect(first.locator('input[name="birth_year"]')).toHaveValue(String(year - 7));
  await birthYear.fill('');
  await birthYear.press('Tab');
  await expect(first.locator('input[name="birth_year"]')).toHaveValue('');

  const name = second.getByLabel('Display name');
  await name.fill('Defne');
  await name.press('Tab');
  await expect(menus.first().getByRole('button', {name: 'Defne'})).toBeVisible();
  await expect(first.locator('input[name="display_name"]')).toHaveValue('Defne');
  await expect(second.locator('summary').first()).toHaveAttribute('aria-label', 'Defne · Settings');

  await second.getByText('Change picture').click();
  await expect(second.getByRole('radio', {name: 'Hare'})).toBeDisabled();
  await second.getByRole('radio', {name: 'Owl'}).click();
  await expect(status).toHaveText('Picture saved');
  expect(requests.at(-1)).toMatchObject({action: 'll_tools_family_set_child_avatar', child_id: '7', avatar: 'owl'});
  await expect(menus.first().locator('[data-family-avatar-symbol]')).toHaveText('🦉');
  await expect(menus.last().locator('[data-family-initial]')).toHaveText('D');
});
