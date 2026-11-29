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
  const badge = signedIn
    ? '<span class="ll-account-menu__initial" aria-hidden="true">i</span>'
    : '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20v-1a7 7 0 0 1 14 0v1"/></svg>';
  return `
    <nav class="ll-account-menu${expand ? ' ll-account-menu--auto' : ''}${signedIn ? '' : ' ll-wordset-utility-bar--guest'}" aria-label="User menu">
      <details class="ll-account-menu__details">
        <summary class="ll-account-menu__trigger" aria-label="User menu">${badge}</summary>
        <div class="ll-account-menu__panel">${actions}</div>
      </details>
    </nav>`;
}

async function mountCompactSiteHeader(page, { direction = 'ltr', signedIn = false, expand = true, width = 320 } = {}) {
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
                  <summary class="ll-lang-switcher__summary" aria-label="Language: English">
                    <span class="ll-lang-switcher__summary-icon" aria-hidden="true">🌐</span>
                    <span class="ll-lang-switcher__summary-current">English</span>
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
    const closedBadgeColor = await trigger.evaluate(el => getComputedStyle(el).color);
    if (signedIn) {
      const initial = trigger.locator('.ll-account-menu__initial');
      expect(await initial.innerText()).toBe('İ');
    } else {
      await expect(trigger.locator('svg')).toBeVisible();
      await expect(trigger.locator('svg')).toHaveAttribute('fill', 'none');
      await expect(trigger.locator('.ll-account-menu__initial')).toHaveCount(0);
    }

    await trigger.press('Space');
    await expect(details).toHaveAttribute('open');
    if (signedIn) {
      await expect(trigger).toHaveCSS('color', closedBadgeColor);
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
    await mountCompactSiteHeader(page, { direction, signedIn: direction === 'rtl' });

    const language = page.getByLabel('Language: English');
    await expect(language).toBeVisible();
    await expect(page.getByText('English', { exact: true })).toBeHidden();
    const brandBox = await page.getByRole('link', { name: 'Zazaca Öğren' }).boundingBox();
    const accountBox = await page.locator('.ll-account-menu').boundingBox();
    expect(accountBox.y).toBeLessThan(brandBox.y + brandBox.height);

    await language.click();
    const list = page.locator('.ll-lang-switcher__list');
    await expect(list).toBeVisible();
    const bounds = await list.boundingBox();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(320);

    const account = page.locator('.ll-account-menu__trigger');
    await account.click();
    await expect(list).toBeHidden();
    const panel = page.locator('.ll-account-menu__panel');
    await expect(panel).toBeVisible();
    const panelBounds = await panel.boundingBox();
    expect(panelBounds.x).toBeGreaterThanOrEqual(0);
    expect(panelBounds.x + panelBounds.width).toBeLessThanOrEqual(320);
  });
}
