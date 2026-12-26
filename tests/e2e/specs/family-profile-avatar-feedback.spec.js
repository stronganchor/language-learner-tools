const {test, expect} = require('@playwright/test');
const path = require('node:path');

test('an adult can choose a photo and restore the silhouette across both profile menus', async ({page}) => {
  const origin = 'https://family.test';
  const avatarId = '42';
  const url = origin + '/mountain.webp';
  const defaultChoice = {value: 'default', label: 'Default silhouette', url: '', symbol: ''};
  const photoChoice = {value: 'mountain', label: 'Mountain', url, symbol: ''};
  const silhouette = '<svg class="ll-family-avatar-silhouette" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/></svg>';
  const initial = '<span class="ll-account-menu__initial" data-family-initial>A</span>';
  const menu = (label) => `
    <nav aria-label="${label}" class="ll-account-menu ll-account-menu--family">
      <details open class="ll-account-menu__details">
        <summary class="ll-account-menu__trigger">
          <span class="ll-family-avatar" data-family-avatar="${avatarId}">
            <span class="ll-family-photo-frame">${silhouette}<span data-family-avatar-symbol></span></span>
            ${initial}
          </span>
        </summary>
        <div class="ll-family" data-family-menu data-nonce="nonce" data-endpoint="/ajax" data-avatar-saved="Picture saved.">
          <details class="ll-family__action ll-family-avatar-picker ll-family-avatar-picker--with-initial" open>
            <summary>Change picture</summary>
            <form data-family-form="avatar" data-family-avatar-user="${avatarId}">
              <fieldset class="ll-family-avatar-picker__choices">${[defaultChoice, photoChoice].map(choice => `
                <label class="ll-family-avatar-choice">
                  <input type="radio" name="avatar" value="${choice.value}" aria-label="${choice.label}" ${choice.value === 'default' ? 'checked' : ''}>
                  <span class="ll-family-avatar-choice__picture">
                    <span class="ll-family-photo-frame">${silhouette}<span data-family-choice-symbol></span></span>
                    <span class="ll-account-menu__initial">A</span>
                  </span>
                </label>`).join('')}</fieldset>
              <button type="submit" data-family-avatar-retry hidden>Retry</button>
            </form>
          </details>
          <p data-family-status role="status"></p>
        </div>
      </details>
    </nav>`;
  await page.setViewportSize({width: 360, height: 780});
  await page.route(origin + '/', route => route.fulfill({
    contentType: 'text/html', body: menu('Header profile') + menu('Wordset profile')
  }));
  await page.route(url, route => route.fulfill({
    contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="navy"/></svg>'
  }));
  const saves = [];
  await page.route(origin + '/ajax', route => {
    const fields = new URLSearchParams(route.request().postData());
    const choice = fields.get('avatar') === 'default' ? defaultChoice : photoChoice;
    saves.push(Object.fromEntries(fields));
    return route.fulfill({json: {success: true, data: {
      avatar: {url: choice.url, symbol: ''},
      choices: [defaultChoice, photoChoice].map(option => ({...option, selected: option.value === choice.value, available: true})),
    }}});
  });
  await page.goto(origin);
  for (const stylesheet of ['frontend-utility-menu.css', 'family-profiles.css']) {
    await page.addStyleTag({path: path.resolve(__dirname, '../../../css', stylesheet)});
  }
  await page.addScriptTag({path: path.resolve(__dirname, '../../../js/family-profiles.js')});

  const header = page.getByRole('navigation', {name: 'Header profile'});
  const wordset = page.getByRole('navigation', {name: 'Wordset profile'});
  const badges = page.locator('[data-family-avatar="42"]');
  await expect(badges.locator('.ll-family-avatar-silhouette')).toHaveCount(2);
  await expect(badges.locator('[data-family-initial]')).toHaveText(['A', 'A']);
  await expect(header.getByRole('radio', {name: 'Default silhouette'})).toBeChecked();

  await header.getByRole('radio', {name: 'Mountain'}).click();
  await expect(header.getByRole('status')).toHaveText('Picture saved.');
  await expect(wordset.getByRole('radio', {name: 'Mountain'})).toBeChecked();
  await expect(badges.locator('img')).toHaveCount(2);
  for (const image of await badges.locator('img').all()) {
    await expect(image).toBeVisible();
    await expect(image).toHaveAttribute('src', url);
  }
  await expect(badges.locator('[data-family-initial]')).toHaveText(['A', 'A']);

  await wordset.getByRole('radio', {name: 'Default silhouette'}).click();
  await expect(wordset.getByRole('status')).toHaveText('Picture saved.');
  await expect(header.getByRole('radio', {name: 'Default silhouette'})).toBeChecked();
  await expect(badges.locator('img')).toHaveCount(0);
  for (const icon of await badges.locator('.ll-family-avatar-silhouette').all()) {
    await expect(icon).toBeVisible();
  }
  await expect(badges.locator('[data-family-initial]')).toHaveText(['A', 'A']);
  expect(saves).toEqual(['mountain', 'default'].map(avatar => ({
    avatar, action: 'll_tools_family_change_avatar', _ajax_nonce: 'nonce',
  })));
});

for (const reducedMotion of ['no-preference', 'reduce']) {
  test(`the child hears confirmation only after the chosen animal is saved (${reducedMotion})`, async ({page}) => {
    const origin = 'https://family.test';
    const animals = ['Panda', 'Fox', 'Lion'];
    const choices = selected => animals.map(label => ({
      value: label, label, symbol: label, selected: label === selected, available: true
    }));
    await page.emulateMedia({reducedMotion});
    await page.addInitScript(() => {
      window.feedback = [];
      window.LLToolsChildFeedback = {
        play: cue => window.feedback.push(cue),
        motionAllowed: () => window.matchMedia('(prefers-reduced-motion: no-preference)').matches
      };
      const animate = Element.prototype.animate;
      Element.prototype.animate = function (...args) {
        window.feedback.push(this.dataset.picture);
        return animate.apply(this, args);
      };
    });
    await page.route(origin + '/', route => route.fulfill({contentType: 'text/html', body: `
      <section data-family-menu data-nonce="nonce" data-endpoint="/ajax" data-avatar-saved="Picture saved.">
        <details open>
          <summary>Change picture</summary>
          <form data-family-form="avatar" data-family-avatar-user="42">
            <fieldset>${animals.map(label => `<label><input type="radio" name="avatar" value="${label}" aria-label="${label}"
              ${label === 'Panda' ? 'checked' : ''}><span data-picture="${label}"><span data-family-choice-symbol>${label}</span></span></label>`).join('')}</fieldset>
            <button type="submit" data-family-avatar-retry hidden>Retry</button>
          </form>
        </details>
        <p data-family-status role="status"></p>
      </section>`}));
    await page.route(origin + '/ajax', route => {
      const name = new URLSearchParams(route.request().postData()).get('avatar');
      return route.fulfill(name === 'Fox'
        ? {status: 409, json: {success: false, data: {message: 'Already taken', choices: choices('Panda')}}}
        : {json: {success: true, data: {choices: choices('Lion')}}});
    });
    await page.goto(origin);
    await page.addScriptTag({path: path.resolve(__dirname, '../../../js/family-profiles.js')});
    await page.getByRole('radio', {name: 'Fox'}).click();
    await expect(page.getByRole('status')).toHaveText('Already taken');
    await expect(page.getByRole('radio', {name: 'Panda'})).toBeChecked();
    expect(await page.evaluate(() => window.feedback)).toEqual([]);
    await page.getByRole('radio', {name: 'Lion'}).click();
    await expect(page.getByRole('status')).toHaveText('Picture saved.');
    await expect(page.getByRole('radio', {name: 'Lion'})).toBeChecked();
    expect(await page.evaluate(() => window.feedback)).toEqual(reducedMotion === 'reduce' ? ['avatar'] : ['avatar', 'Lion']);
  });
}
