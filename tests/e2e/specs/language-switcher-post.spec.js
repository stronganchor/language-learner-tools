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
    await page.setViewportSize({ width: 320, height: 720 });
    await page.setContent(`
      <!doctype html>
      <html dir="${direction}">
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
                <nav class="ll-account-menu" aria-label="Account">
                  <details>
                    <summary aria-label="Account">◉</summary>
                  </details>
                </nav>
              </div>
            </div>
          </header>
        </body>
      </html>
    `);
    await page.addStyleTag({ content: languageSwitcherCss });
    await page.addScriptTag({ content: languageSwitcherSource });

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
  });
}
