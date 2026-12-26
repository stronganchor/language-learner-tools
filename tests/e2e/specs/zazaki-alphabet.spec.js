const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const runtime = fs.readFileSync(path.resolve(__dirname, '../../../js/zazaki-alphabet.js'), 'utf8');

async function mount(page, config = {}) {
  const cfg = Object.assign({
    i18n: { label: 'Zazaki alphabet', busy: 'Busy', error: 'Error' }, stored: 'jacobson',
    account: '', ajax: '/admin-ajax.php', nonce: 'only-me', targetSets: [7970]
  }, config);
  const sent = [];
  await page.route('**/*', route => {
    const req = route.request();
    if (req.url().endsWith('/admin-ajax.php')) {
      const body = Object.fromEntries(new URLSearchParams(req.postData()));
      sent.push(body);
      if (cfg.fail) return route.fulfill({ status: 403, json: { success: false } });
      cfg.stored = body.alphabet;
      return route.fulfill({ json: { success: true, data: { alphabet: body.alphabet } } });
    }
    const header = cfg.admin ? '<div class="wrap"><h1>Transcription Manager</h1></div>' : '<header><span data-ll-zza-slot></span></header>';
    return route.fulfill({ contentType: 'text/html; charset=utf-8', body:
      '<html lang="tr"><head><meta charset="utf-8"><script>window.llZzaConfig=' + JSON.stringify(cfg) + ';' + runtime + '</script></head>' +
      '<body class="tools_page_ll-ipa-keyboard">' + header +
      '<div data-ll-zza><span id="text">Dayki kêynek vana bıdı.</span><i lang="tr">İç</i><i lang="zza-fonipa">i</i></div>' +
      '<input value="İç"><span id="prompt">İç</span></body></html>' });
  });
  await page.goto('/');
  const trigger = page.locator('[data-ll-zza-switch]');
  const choose = async name => {
    await trigger.click();
    await page.getByRole('button', { name: new RegExp(name, 'i') }).click();
  };
  return { sent, trigger, choose };
}

test('guest choice survives reload and projects only marked, eligible text once', async ({ page }) => {
  const { sent, trigger, choose } = await mount(page);
  await expect(trigger).toHaveAccessibleName('Zazaki alphabet · Jacobson');
  await expect(page.locator('#text')).toHaveText('Dayki kêynek vana bıdı.');
  await choose('bedirxan');
  await expect(page.locator('#text')).toHaveText('Daykî kêynek vana bidi.');
  await page.reload();
  await expect(trigger).toHaveAccessibleName('Zazaki alphabet · Bedirxan');
  await page.evaluate(() => {
    for (const i of document.querySelectorAll('i')) i.innerHTML = '<b>' + i.textContent + '</b>';
    const wrap = document.querySelector('[data-ll-zza]');
    wrap.insertAdjacentHTML('beforeend', '<p>Ğele Xiyar ı i</p>');
    LLZazaki.project(wrap);
  });
  await expect(page.locator('p')).toHaveText('Xele Xîyar i î');
  await expect(page.locator('i b')).toHaveText(['İç', 'i']);
  await expect(page.locator('input')).toHaveValue('İç');
  await expect(page.locator('#prompt')).toHaveText('İç');
  await choose('jacobson');
  await expect(page.locator('#text')).toHaveText('Dayki kêynek vana bıdı.');
  expect(sent).toEqual([]);
});

test('account choice waits for pending work and persists only the personal setting', async ({ page }) => {
  const { sent, trigger, choose } = await mount(page, { admin: '1', account: '1' });
  await page.evaluate(() => document.addEventListener('lltools:zza-before-switch', e => e.preventDefault(), { once: true }));
  const alerts = [];
  page.on('dialog', async dialog => { alerts.push(dialog.message()); await dialog.accept(); });
  await choose('bedirxan');
  await expect(trigger).toHaveAccessibleName('Zazaki alphabet · Jacobson');
  expect(sent).toEqual([]);
  expect(alerts).toEqual(['Busy']);
  await choose('bedirxan');
  await expect(page.locator('#text')).toHaveText('Daykî kêynek vana bidi.');
  expect(sent).toEqual([{ action: 'll_zza_alphabet', nonce: 'only-me', alphabet: 'bedirxan' }]);
  expect(await page.evaluate(() => localStorage.getItem('ll_zza_alphabet_v1'))).toBeNull();
});

test('a rejected preference cannot change an active editor', async ({ page }) => {
  const { sent, trigger, choose } = await mount(page, { admin: '1', account: '1', fail: true });
  page.once('dialog', dialog => dialog.accept());
  await Promise.all([page.waitForEvent('dialog'), choose('bedirxan')]);
  await expect(trigger).toHaveAccessibleName('Zazaki alphabet · Jacobson');
  await expect(trigger).not.toHaveAttribute('aria-disabled', 'true');
  expect(sent).toHaveLength(1);
  await expect(page.locator('#text')).toHaveText('Dayki kêynek vana bıdı.');
});

test('alphabet menu supports keyboard, outside dismissal and choosing the current item without saving', async ({ page }) => {
  const { sent, trigger } = await mount(page, { account: '1' });
  const current = page.getByRole('button', { name: /Jacobson/, pressed: true });
  const other = page.getByRole('button', { name: /Bedirxan/, pressed: false });
  const group = page.getByRole('group', { name: 'Zazaki alphabet' });
  await trigger.focus();
  await trigger.press('ArrowDown');
  await expect(current).toBeFocused();
  await current.press('ArrowDown');
  await expect(other).toBeFocused();
  await other.press('Escape');
  await expect(group).toBeHidden();
  await expect(trigger).toBeFocused();
  await trigger.press('Space');
  await current.click();
  await expect(group).toBeHidden();
  await trigger.click();
  await page.locator('#text').click();
  await expect(group).toBeHidden();
  await trigger.press('ArrowUp');
  await expect(other).toBeFocused();
  await other.press('Tab');
  await expect(group).toBeHidden();
  expect(sent).toEqual([]);
});

test('reversing an edit protects existing distinctions and only takes clear aligned evidence', async ({ page }) => {
  await mount(page, { stored: 'bedirxan', account: '1' });
  const cases = [
    ['Îsar I xîyar', '', '', 'İsar I xiyar'],
    ['Bîngol!', 'Bîngol', '', 'Bîngol!'],
    ['Xê.', 'ğa xê', '', 'Xê.'],
    ['xê', 'xa ğê', '', 'ğê'],
    ['xa xê', 'ğê', '', 'xa ğê'],
    ['xele xîyar', 'ğele', '', 'ğele xiyar'],
    ['xele xîyar', '', 'ʁɛlɛ χijaɾ', 'ğele xiyar'],
    ['xele xîyar', '', 'ʁɛlɛ', 'xele xiyar'],
    ['xele', '', 'ɣɛlɛ', 'ğele'],
    ['xele', '', 'ʁɛχlɛ', 'xele'],
    ['xele', '', 'ʁɛlɛ?', 'xele'],
    ['xele.', 'xele', 'ʁɛlɛ', 'xele.'],
    ['Xa xê', 'Ğa xê', 'χa ʁe', 'Ğa xê'],
    ['xi', '', '', 'xı']
  ];
  for (const [edited, original, ipa, expected] of cases) {
    expect(await page.evaluate(args => LLZazaki.toSource(...args), [edited, original, ipa]), edited).toBe(expected);
  }
});

test('the compact language, alphabet and points controls share a touch size and stay in one row', async ({ page }) => {
  await mount(page);
  await page.evaluate(() => {
    const header = document.querySelector('header');
    header.className = 'll-tools-header-language-switcher ll-tools-compact-site-header';
    const slot = header.querySelector('[data-ll-zza-slot]');
    header.innerHTML = '<div class="ll-tools-compact-site-header__inner">' +
      '<a class="ll-tools-compact-site-header__brand"><img class="ll-tools-compact-site-header__logo" alt="">' +
      '<span class="ll-tools-compact-site-header__title">Zazaca Öğren <span class="ll-zza-subtitle" lang="zza" data-ll-zza>Zazaki Bımus</span></span></a>' +
      '<div class="ll-tools-compact-site-header__controls">' +
      '<nav class="ll-lang-switcher"><details class="ll-lang-switcher__details"><summary class="ll-lang-switcher__summary">' +
      '<span class="ll-lang-switcher__summary-current"><span class="ll-flag">🇹🇷</span>' +
      '<span class="ll-lang-switcher__summary-code">TR</span><span class="ll-label">Türkçe</span></span></summary></details></nav>' +
      '<nav class="ll-account-menu ll-account-menu--family"><details><summary class="ll-account-menu__trigger">A</summary></details>' +
      '<details class="ll-family-points"><summary class="ll-family-points__trigger">' +
      '<img alt="" class="ll-family-points__coin"><span data-family-points-total>1.234.567</span>' +
      '</summary></details></nav></div></div>';
    header.querySelector('.ll-lang-switcher').after(slot);
    document.body.style.margin = '0';
  });
  for (const style of ['zazaki-alphabet', 'language-switcher', 'frontend-utility-menu', 'family-profiles', 'family-points']) {
    await page.addStyleTag({ path: path.resolve(__dirname, '../../../css', style + '.css') });
  }
  const triggers = page.locator('.ll-lang-switcher__summary, [data-ll-zza-switch], .ll-family-points__trigger');
  await expect(triggers).toHaveCount(3);
  for (const width of [1280, 430, 390, 360, 320]) {
    await page.setViewportSize({ width, height: 800 });
    const subtitle = await page.locator('.ll-zza-subtitle').boundingBox();
    expect(subtitle.height).toBeGreaterThan(10);
    expect(subtitle.width).toBeGreaterThan(50);
    const values = await triggers.evaluateAll(elements => elements.map(e => {
      const { height, width, top, left, right } = e.getBoundingClientRect();
      const s = getComputedStyle(e);
      return { height, width, top, left, right, style: [s.border, s.borderRadius, s.backgroundColor, s.color, s.font] };
    }));
    for (const [i, item] of values.entries()) {
      expect(item.top >= subtitle.y + subtitle.height || item.left >= subtitle.x + subtitle.width - .5).toBeTruthy();
      expect(item.height).toBeGreaterThanOrEqual(44);
      expect(item.width).toBeGreaterThanOrEqual(44);
      expect(item.height).toBe(values[0].height);
      expect(item.top).toBeCloseTo(values[0].top, 0);
      expect(item.style).toEqual(values[0].style);
      expect(item.left).toBeGreaterThanOrEqual(i ? values[i - 1].right : 0);
      expect(item.right).toBeLessThanOrEqual(width);
    }
  }
  const trigger = page.locator('[data-ll-zza-switch]');
  const panel = page.locator('.ll-zza-menu__panel');
  await trigger.click();
  for (const width of [320, 1280, 390]) {
    await page.setViewportSize({ width, height: 800 });
    await expect.poll(async () => {
      const box = await panel.boundingBox();
      return !!box && box.x >= 8 && box.x + box.width <= width - 8;
    }).toBe(true);
  }
  await page.locator('.ll-lang-switcher__summary').click();
  await expect(panel).toBeHidden();
});
