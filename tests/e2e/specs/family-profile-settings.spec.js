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

test('an expanded child picture picker scrolls with the document', async ({ page }) => {
  const origin = 'https://family.test';
  const choices = Array.from({length: 36}, (_, index) => ({
    value: `animal-${index + 1}`,
    label: `Animal ${index + 1}`,
    symbol: index === 35 ? '🦉' : '🦊',
    selected: index === 0,
    available: true,
  }));
  await page.route(origin + '/', route => route.fulfill({contentType: 'text/html', body: `
    <style>body { margin: 0; } header { display: flex; justify-content: end; padding: 12px 16px; }</style>
    <header>
      <nav class="ll-account-menu ll-account-menu--family">
        <details class="ll-account-menu__details">
          <summary class="ll-account-menu__trigger" aria-label="User menu">D</summary>
          <div class="ll-account-menu__panel">
            <div class="ll-family" data-family-menu data-endpoint="/ajax" data-nonce="nonce"
              data-avatar-loading="Loading" data-avatar-saved="Picture saved">
              <div class="ll-family__child-row" data-family-child-row>
                <button class="ll-family__child" data-family-child="7">
                  <span class="ll-family-avatar" data-family-avatar="7"><span data-family-avatar-symbol>🦊</span></span>
                  <span class="ll-family__child-name">Ada</span>
                </button>
                <details class="ll-family__action ll-family__child-settings" data-family-child-settings="7">
                  <summary aria-label="Ada settings">⚙</summary>
                  <div class="ll-family__child-settings-panel">
                    <form data-family-form="child-settings">
                      <label>Display name<input name="display_name" value="Ada"></label>
                      <label>Birth year<input name="birth_year" type="number" value="2014"></label>
                    </form>
                    <details class="ll-family__action ll-family-avatar-picker" data-family-child-avatar-picker>
                      <summary>Change picture</summary>
                      <form data-family-form="avatar" data-family-avatar-user="7">
                        <fieldset class="ll-family-avatar-picker__choices"></fieldset>
                        <template data-family-avatar-choice-template>
                          <label class="ll-family-avatar-choice"><input type="radio" name="avatar">
                            <span class="ll-family-avatar-choice__picture"><span data-family-choice-symbol></span></span>
                          </label>
                        </template>
                        <p data-family-child-avatar-status role="status"></p>
                        <button type="button" data-family-child-avatar-load hidden>Try again</button>
                        <button type="submit" data-family-avatar-retry hidden>Try again</button>
                      </form>
                    </details>
                    <p data-family-child-status role="status"></p>
                  </div>
                </details>
              </div>
            </div>
          </div>
        </details>
      </nav>
    </header>
    <main>Course</main>`}));
  await page.route(origin + '/ajax', route => {
    const fields = Object.fromEntries(new URLSearchParams(route.request().postData()));
    expect(fields.child_id).toBe('7');
    if (fields.action === 'll_tools_family_get_child_avatar_settings') {
      return route.fulfill({json: {success: true, data: {choices}}});
    }
    expect(fields).toMatchObject({action: 'll_tools_family_set_child_avatar', avatar: 'animal-36'});
    return route.fulfill({json: {success: true, data: {
      avatar: {symbol: '🦉'}, choices: choices.map(choice => ({...choice, selected: choice.value === fields.avatar})),
    }}});
  });

  const viewport = {width: 320, height: 520};
  await page.setViewportSize(viewport);
  await page.goto(origin);
  for (const stylesheet of ['frontend-utility-menu.css', 'family-profiles.css']) {
    await page.addStyleTag({path: path.resolve(__dirname, '../../../css', stylesheet)});
  }
  for (const script of ['frontend-utility-menu.js', 'family-profiles.js']) {
    await page.addScriptTag({path: path.resolve(__dirname, '../../../js', script)});
  }
  const trigger = page.locator('.ll-account-menu__trigger');
  await trigger.click();
  await page.getByLabel('Ada settings', {exact: true}).click();
  const avatarToggle = page.getByText('Change picture', {exact: true});
  await avatarToggle.click();
  const lastPicture = page.getByRole('radio', {name: 'Animal 36', exact: true});
  await expect(lastPicture).toBeEnabled();
  await expect(lastPicture).not.toBeInViewport();

  const panel = page.locator('.ll-account-menu__panel');
  const box = await panel.boundingBox();
  expect(box.x).toBeGreaterThanOrEqual(0);
  expect(box.x + box.width).toBeLessThanOrEqual(viewport.width);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(viewport.width);

  await avatarToggle.hover();
  await page.mouse.wheel(0, viewport.height);
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
  expect(await panel.evaluate(element => element.scrollTop)).toBe(0);
  await expect(lastPicture).toBeInViewport({ratio: 0.9});
  await lastPicture.click();
  await expect(lastPicture).toBeChecked();
  await expect(page.locator('[data-family-child-status]')).toHaveText('Picture saved');
  await expect(page.locator('[data-family-avatar-symbol]')).toHaveText('🦉');

  await lastPicture.press('Escape');
  await expect(panel).toBeHidden();
  await expect(trigger).toBeFocused();
});
