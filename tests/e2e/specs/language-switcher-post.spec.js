const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const languageSwitcherSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/language-switcher.js'),
  'utf8'
);
const languageSwitcherCss = fs.readFileSync(
  path.resolve(__dirname, '../../../css/language-switcher.css'),
  'utf8'
);
const accountMenuSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/frontend-utility-menu.js'),
  'utf8'
);
const accountMenuCss = fs.readFileSync(
  path.resolve(__dirname, '../../../css/frontend-utility-menu.css'),
  'utf8'
);

function accountMenuMarkup({ signedIn, expand }) {
  const actions = signedIn
    ? '<div class="ll-wordset-utility-bar__identity"><span class="ll-wordset-utility-bar__identity-name">Test Learner</span><a class="ll-wordset-utility-bar__identity-logout" href="#logout" aria-label="Log out">↪</a></div>'
    : '<div class="ll-wordset-utility-bar__links"><a class="ll-wordset-utility-bar__link" href="#login">Log in</a><a class="ll-wordset-utility-bar__link" href="#signup">Sign up</a></div>';
  const outline = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="3.5"/><path d="M5 20v-1a7 7 0 0 1 14 0v1"/></svg>';
  const badge = signedIn ? '<span class="ll-account-menu__initial" aria-hidden="true">i</span>' : '';
  const label = signedIn ? 'User menu · Signed in · Test Learner' : 'User menu · Guest';
  return `
    <nav class="ll-account-menu${expand ? ' ll-account-menu--auto' : ''}${signedIn ? '' : ' ll-wordset-utility-bar--guest'}" aria-label="User menu">
      <details class="ll-account-menu__details">
        <summary class="ll-account-menu__trigger" aria-label="${label}">${outline}${badge}</summary>
        <div class="ll-account-menu__panel">${actions}</div>
      </details>
    </nav>`;
}

async function expectCompactProfile(trigger, { signedIn, direction = 'ltr' }) {
  const outline = trigger.locator(':scope > svg');
  const initial = trigger.locator('.ll-account-menu__initial');
  await expect(outline).toBeVisible();
  await expect(outline).toHaveAttribute('fill', 'none');
  await expect(outline).toHaveAttribute('aria-hidden', 'true');
  if (!signedIn) {
    await expect(trigger).toHaveAccessibleName('User menu · Guest');
    await expect(initial).toHaveCount(0);
    return;
  }

  await expect(trigger).toHaveAccessibleName('User menu · Signed in · Test Learner');
  await expect(initial).toBeVisible();
  await expect(initial).toHaveAttribute('aria-hidden', 'true');
  expect(await initial.innerText()).toBe('İ');
  const badgeColors = await initial.evaluate(el => {
    const style = getComputedStyle(el);
    return {
      fill: style.backgroundColor,
      text: style.color,
      control: getComputedStyle(el.parentElement).backgroundColor
    };
  });
  expect(badgeColors.fill).not.toBe('rgba(0, 0, 0, 0)');
  expect(badgeColors.fill).not.toBe(badgeColors.control);
  expect(badgeColors.text).not.toBe(badgeColors.fill);
  const controlBox = await trigger.boundingBox();
  const outlineBox = await outline.boundingBox();
  const badgeBox = await initial.boundingBox();
  const centerX = box => box.x + box.width / 2;
  const centerY = box => box.y + box.height / 2;
  expect(Math.abs(centerX(outlineBox) - centerX(controlBox))).toBeLessThanOrEqual(0.5);
  expect(Math.abs(centerY(outlineBox) - centerY(controlBox))).toBeLessThanOrEqual(0.5);
  expect(badgeBox.width).toBeLessThan(outlineBox.width);
  expect(badgeBox.x).toBeGreaterThanOrEqual(controlBox.x - 2);
  expect(badgeBox.x + badgeBox.width).toBeLessThanOrEqual(controlBox.x + controlBox.width + 2);
  expect(badgeBox.y).toBeGreaterThanOrEqual(controlBox.y - 2);
  expect(badgeBox.y + badgeBox.height).toBeLessThanOrEqual(controlBox.y + controlBox.height + 2);
  expect(centerY(badgeBox)).toBeGreaterThan(centerY(outlineBox));
  expect((centerX(badgeBox) - centerX(outlineBox)) * (direction === 'rtl' ? -1 : 1)).toBeGreaterThan(0);
}

async function mountCompactSiteHeader(page, {
  direction = 'ltr', signedIn = false, expand = true, width = 320,
  currentLanguage = 'English', currentFlag = 'us'
} = {}) {
  const flagData = currentFlag
    ? fs.readFileSync(path.resolve(__dirname, '../../../media/language-flags', currentFlag + '.png')).toString('base64')
    : '';
  await page.setViewportSize({ width, height: 720 });
  await page.setContent(`
    <!doctype html>
    <html lang="tr" dir="${direction}">
      <body style="margin:0">
        <header class="ll-tools-header-language-switcher ll-tools-compact-site-header">
          <div class="ll-tools-compact-site-header__inner">
            <a class="ll-tools-compact-site-header__brand" href="/">
              <span class="ll-tools-compact-site-header__logo"></span>
              <h1 class="ll-tools-compact-site-header__title">Zazaca Öğren</h1>
            </a>
            <div class="ll-tools-compact-site-header__controls">
              <nav class="ll-lang-switcher ll-lang-switcher--dropdown ll-lang-switcher--header" data-ll-language-switcher>
                <details class="ll-lang-switcher__details">
                  <summary class="ll-lang-switcher__summary" aria-label="Language: ${currentLanguage}">
                    <span class="ll-lang-switcher__summary-icon" aria-hidden="true">🌐</span>
                    <span class="ll-lang-switcher__summary-current">
                      ${flagData ? `<span class="ll-flag" aria-hidden="true"><img class="ll-lang-switcher__flag-image" src="data:image/png;base64,${flagData}" width="24" height="16" alt=""></span>` : ''}
                      <span class="ll-label" dir="auto">${currentLanguage}</span>
                    </span>
                  </summary>
                  <ul class="ll-lang-switcher__list">
                    <li><button type="button" class="ll-lang-link">Português (Brasil)</button></li>
                  </ul>
                </details>
              </nav>
              ${accountMenuMarkup({ signedIn, expand })}
            </div>
          </div>
        </header>
        <main><a href="#lessons">Lessons</a></main>
      </body>
    </html>
  `);
  await page.addStyleTag({ content: languageSwitcherCss });
  await page.addStyleTag({ content: accountMenuCss });
  await page.addScriptTag({ content: languageSwitcherSource });
  await page.addScriptTag({ content: accountMenuSource });
}

test('the default account shortcode stays compact with room for an inline layout', async ({ page }) => {
  await mountCompactSiteHeader(page, { width: 1100, expand: false, signedIn: true });
  const menu = page.locator('.ll-account-menu');
  const trigger = menu.locator('.ll-account-menu__trigger');
  const logout = menu.getByRole('link', { name: 'Log out' });
  await expect(trigger).toBeVisible();
  await expect(logout).toBeHidden();
  await trigger.press('Enter');
  await expect(logout).toBeVisible();
  await expect(menu.getByText('Test Learner')).toBeVisible();
  await logout.press('Escape');
  await expect(logout).toBeHidden();
  await expect(trigger).toBeFocused();
});

for (const signedIn of [false, true]) {
  test(`auto account actions switch between compact and inline for a ${signedIn ? 'signed-in learner' : 'guest'}`, async ({ page }) => {
    await mountCompactSiteHeader(page, { width: 1100, signedIn });
    const menu = page.locator('.ll-account-menu');
    const details = menu.locator('details');
    const trigger = menu.locator('.ll-account-menu__trigger');
    const actions = signedIn ? ['Log out'] : ['Log in', 'Sign up'];
    const actionLinks = actions.map(name => menu.getByRole('link', { name }));
    const language = page.getByLabel('Language: English');

    await expect(menu).toHaveClass(/is-inline/);
    await expect(trigger).toBeHidden();
    for (const link of actionLinks) {
      await expect(link).toBeVisible();
      await link.focus();
      await expect(link).toBeFocused();
    }
    if (signedIn) {
      await expect(menu.getByText('Test Learner')).toBeVisible();
    }
    await language.click();
    await expect(page.locator('.ll-lang-switcher__list')).toBeVisible();
    await expect(details).toHaveAttribute('open');
    await expect(actionLinks[0]).toBeVisible();
    await language.click();

    await page.setViewportSize({ width: 320, height: 720 });
    await expect(menu).not.toHaveClass(/is-inline/);
    await expect(trigger).toBeVisible();
    await expect(details).not.toHaveAttribute('open');
    for (const link of actionLinks) {
      await expect(link).toBeHidden();
    }
    await expectCompactProfile(trigger, { signedIn });
    const initial = trigger.locator('.ll-account-menu__initial');
    const closedBadgeColor = signedIn ? await initial.evaluate(el => getComputedStyle(el).color) : '';

    await trigger.press('Space');
    await expect(details).toHaveAttribute('open');
    if (signedIn) {
      await expect(initial).toHaveCSS('color', closedBadgeColor);
    }
    for (const link of actionLinks) {
      await expect(link).toBeVisible();
    }
    await actionLinks[0].press('Escape');
    await expect(details).not.toHaveAttribute('open');
    await expect(trigger).toBeFocused();
    await page.setViewportSize({ width: 1100, height: 720 });
    await expect(menu).toHaveClass(/is-inline/);
    await expect(actionLinks[0]).toBeVisible();
    await expect(actionLinks[0]).toBeFocused();

    await page.setViewportSize({ width: 320, height: 720 });
    await expect(menu).not.toHaveClass(/is-inline/);
    await expect(details).toHaveAttribute('open');
    await expect(actionLinks[0]).toBeFocused();
  });
}

test('language switcher exposes POST locale actions and focuses the first secondary action', async ({ page }) => {
  await page.setContent(`
    <!doctype html>
    <html>
      <body>
        <nav class="ll-lang-switcher ll-lang-switcher--has-secondary" data-ll-language-switcher>
          <ul class="ll-lang-switcher__list">
            <li class="ll-lang-switcher__more-item">
              <button type="button" data-ll-language-switcher-more aria-expanded="false">More</button>
            </li>
            <li class="ll-lang-switcher__secondary-locale">
              <form method="post" class="ll-lang-switcher__locale-form">
                <input type="hidden" name="ll_locale" value="tr_TR">
                <input type="hidden" name="ll_locale_nonce" value="signed-nonce">
                <button type="submit" class="ll-lang-link">Türkçe</button>
              </form>
            </li>
          </ul>
        </nav>
      </body>
    </html>
  `);
  await page.addScriptTag({ content: languageSwitcherSource });

  await page.locator('[data-ll-language-switcher-more]').click();

  const localeButton = page.locator('.ll-lang-switcher__secondary-locale .ll-lang-link');
  await expect(localeButton).toBeFocused();
  await expect(page.locator('a[href*="ll_locale"]')).toHaveCount(0);

  await page.evaluate(() => {
    document.querySelector('.ll-lang-switcher__locale-form').addEventListener('submit', (event) => {
      event.preventDefault();
      const form = event.currentTarget;
      window.__llLocaleSubmit = {
        method: form.method.toLowerCase(),
        locale: new FormData(form).get('ll_locale'),
        nonce: new FormData(form).get('ll_locale_nonce')
      };
    });
  });

  await localeButton.click();
  await expect.poll(() => page.evaluate(() => window.__llLocaleSubmit || null)).toEqual({
    method: 'post',
    locale: 'tr_TR',
    nonce: 'signed-nonce'
  });
});

for (const direction of ['ltr', 'rtl']) {
  test(`compact site header fits phone width and opens the language list within the viewport (${direction})`, async ({ page }) => {
    const currentLanguage = direction === 'rtl' ? 'Türkçe' : 'English';
    const currentFlag = direction === 'rtl' ? 'tr' : 'us';
    await mountCompactSiteHeader(page, { direction, currentLanguage, currentFlag, signedIn: direction === 'rtl' });

    const language = page.getByLabel(`Language: ${currentLanguage}`);
    const flag = language.locator('.ll-flag');
    const image = flag.locator('.ll-lang-switcher__flag-image');
    const label = language.locator('.ll-label');
    await expect(language).toBeVisible();
    await expect(language).toHaveAccessibleName(`Language: ${currentLanguage}`);
    await expect(flag).toBeVisible();
    await expect(flag).toHaveAttribute('aria-hidden', 'true');
    await expect(image).toBeVisible();
    await expect(image).toHaveAttribute('alt', '');
    await expect.poll(() => image.evaluate(el => el.naturalWidth)).toBeGreaterThan(0);
    await expect(label).toBeHidden();
    await expect(language.locator('.ll-lang-switcher__summary-icon')).toBeHidden();
    const brandBox = await page.getByRole('link', { name: 'Zazaca Öğren' }).boundingBox();
    const accountBox = await page.locator('.ll-account-menu').boundingBox();
    expect(accountBox.y).toBeLessThan(brandBox.y + brandBox.height);

    await language.click();
    const list = page.locator('.ll-lang-switcher__list');
    await expect(list).toBeVisible();
    await expect(list.getByRole('button', { name: 'Português (Brasil)' })).toBeVisible();
    const bounds = await list.boundingBox();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(320);

    const account = page.locator('.ll-account-menu__trigger');
    await expectCompactProfile(account, { direction, signedIn: direction === 'rtl' });
    await account.click();
    await expect(list).toBeHidden();
    const panel = page.locator('.ll-account-menu__panel');
    await expect(panel).toBeVisible();
    const panelBounds = await panel.boundingBox();
    expect(panelBounds.x).toBeGreaterThanOrEqual(0);
    expect(panelBounds.x + panelBounds.width).toBeLessThanOrEqual(320);

    await page.setViewportSize({ width: 1100, height: 720 });
    await expect(label).toBeVisible();
    await expect(label).toHaveText(currentLanguage);
    await expect(language.locator('.ll-lang-switcher__summary-icon')).toBeVisible();
    await expect(language).toHaveAccessibleName(`Language: ${currentLanguage}`);
  });
}

test('compact site header keeps the globe when the current language has no flag', async ({ page }) => {
  await mountCompactSiteHeader(page, { currentLanguage: 'Esperanto', currentFlag: '' });
  const language = page.getByLabel('Language: Esperanto');
  await expect(language).toHaveAccessibleName('Language: Esperanto');
  await expect(language.locator('.ll-flag')).toHaveCount(0);
  await expect(language.locator('.ll-lang-switcher__summary-icon')).toBeVisible();
  await expect(language.locator('.ll-label')).toBeHidden();
  await language.press('Space');
  await expect(page.getByRole('button', { name: 'Português (Brasil)' })).toBeVisible();
});
