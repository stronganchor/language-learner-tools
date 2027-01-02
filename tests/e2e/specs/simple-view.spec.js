const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const source = file => fs.readFileSync(path.resolve(__dirname, '../../..', file), 'utf8');
const guard = source('js/public-viewport-guard.js');
const reader = source('js/simple-view.js');
const css = source('css/simple-view.css');
const site = 'https://course.test';
const oldPhone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 10_3_3 like Mac OS X) AppleWebKit/603.3.8 Version/10.0 Mobile/14G60 Safari/602.1';
const labels = {
  site: 'Zazaca Öğren', home: '/', back: 'Back', standard: 'Standard', next: 'Next', prev: 'Previous',
  nextPage: 'Next page', all: 'All lessons', level: 'Level %d', search: 'Search', play: 'Play recording',
  listen: 'Listen', practice: 'Practice', correct: 'Correct', retry: 'Try again', unavailable: 'Unavailable',
  again: 'Play again', score: 'Score', skip: 'Skip'
};
const home = `<a href="/course/" class="ll-wordset-buttons-shortcode__button">
  <span class="ll-wordset-buttons-shortcode__label">Bingöl Merkez <span class="ll-zza-subtitle">Merkezê Çolig</span></span>
  <span class="ll-wordset-buttons-shortcode__count">224 ders</span></a>`;
const catalog = {
  wordsetId: 7970, wordsetName: 'Bingöl Merkez', hiddenCategoryIds: [3, '4'],
  curriculumLevels: { levels: [{ level: 1, categoryIds: [1, 3, 4] }, { level: 2, categoryIds: [2, 1] }] },
  categories: ['Şehir', 'Aile', 'Hidden', 'Private', 'Sayılar'].map((name, i) =>
    ({ name, id: i + 1, url: '/course/lesson-' + (i + 1) + '/', count: 11 }))
};
const audio = (id, type = 'isolation', attrs = '') =>
  `<button class="ll-word-grid-recording-btn" data-audio-url="/${id}.wav" data-recording-type="${type}" ${attrs}></button>`;
const word = (id, target, meaning, media, attrs = '') => `
  <div class="word-item" data-ll-word-status="publish" data-word-id="${id}" ${attrs}>
    <span class="ll-word-text">${target}</span><span class="ll-word-translation">${meaning}</span>${media}
  </div>`;
const lesson = `<main class="ll-vocab-lesson-page"><h1 class="ll-vocab-lesson-title">Şehir</h1>
  <a class="ll-vocab-lesson-back" href="/course/">Bingöl Merkez</a>
  <section data-ll-lesson-study-content><div class="ll-word-grid">
    ${word(1, 'Bacar', 'Şehir', audio('secondary', 'isolation', 'data-ll-recording-visibility-note="secondary"') +
      audio('q', 'question', 'aria-label="Question"') + audio('bacar'))}
    ${word(2, 'Şêyir', 'şehir.', audio('seyir'))}
    ${word(3, 'Bun', 'Ev', '<img class="word-image" data-lazy-src="/home.webp">' + audio('bun'))}
    ${word(4, 'Kiye', 'House', '<img class="word-image" data-lazy-src="/home.webp">' + audio('kiye'))}
    ${word(5, 'Bina', 'Apartman', audio('bina'))}
    ${word(6, "Durağê 'ârabu", 'Otobüs durağı', audio('intro', 'introduction', 'aria-label="Introduction"'))}
    ${word(7, 'Hidden', 'Hidden', audio('hidden'), 'data-ll-word-presentation-hidden="1"')}
    ${word(8, 'Hidden', 'Hidden', audio('hidden'), 'aria-hidden="true"')}
    ${word(9, 'Hidden', 'Hidden', audio('hidden'), 'hidden')}
    <div class="word-item" data-word-id="10" data-ll-word-status="draft"><span class="ll-word-text">Draft</span></div>
  </div></section></main>`;

test.use({ userAgent: oldPhone, viewport: { width: 320, height: 568 }, isMobile: true, hasTouch: true });

test.beforeEach(async ({ page }) => {
  await page.route(site + '/**', route => {
    const { pathname, searchParams } = new URL(route.request().url());
    const simple = searchParams.get('ll_simple') === '1';
    const body = pathname === '/' ? home : pathname === '/course/' ?
      '<main class="ll-wordset-page--main"></main>' : lesson;
    const cls = pathname === '/' ? 'home' : pathname === '/staff/' ? 'logged-in' : '';
    return route.fulfill({ contentType: 'text/html; charset=utf-8', body: `
      <!doctype html><html><head><meta charset="utf-8"><script>${guard}</script></head>
      <body class="${cls}"><div id="page">${body}</div>
      ${simple || pathname === '/' ? `<style>${css}</style><script>
        window.llSimpleView = ${JSON.stringify(labels)};
        window.llWordsetPageData = ${JSON.stringify(catalog)};
        window.plays = [];
        let tapped = false;
        document.addEventListener('click', e => { tapped = e.isTrusted; }, true);
        document.addEventListener('click', () => { tapped = false; });
        window.Audio = function () {
          this.pause = () => {};
          this.play = () => { window.plays.push([this.src, tapped]); };
        };
        ${reader}
      </script>` : ''}</body></html>` });
  });
});

test('old iOS guest gets a simple Home Screen path and a persistent tab opt-out', async ({ page }) => {
  await page.goto(site + '/', { waitUntil: 'commit' });
  await expect(page).toHaveURL(site + '/');
  await expect(page.locator('#page')).toBeHidden();
  await expect(page.locator('.lls-name small')).toHaveText('Merkezê Çolig');
  await expect(page.locator('.lls-count')).toHaveText('224 ders');
  await expect(page.locator('.lls-row')).toHaveAttribute('href', site + '/course/?ll_simple=1');
  await page.locator('.lls-standard').tap();
  await expect(page).toHaveURL(site + '/#ll-standard');
  await expect(page.locator('#page')).toBeVisible();
  await page.goto(site + '/course/');
  await expect(page).toHaveURL(site + '/course/');
  await expect(page.locator('.lls-app')).toHaveCount(0);
});

test('preserves signed-in pages and direct links into the full lesson', async ({ page }) => {
  for (const route of ['/staff/', '/staff/?ll_simple=1', '/lesson/#word-2', '/lesson/?ll_tools_auth=login']) {
    await page.goto(site + route);
    await expect(page).toHaveURL(site + route);
    await expect(page.locator('.lls-app')).toHaveCount(0);
  }
});

test.describe('modern Safari', () => {
  test.use({ userAgent: oldPhone.replace('10_3_3', '17_4') });
  test('normal entry stays on the standard site', async ({ page }) => {
    await page.goto(site + '/');
    await expect(page.locator('#page')).toBeVisible();
    await expect(page).toHaveURL(site + '/');
  });
});

test('catalog uses the full localized list, honors levels and hidden lessons, searches across levels', async ({ page }) => {
  await page.goto(site + '/course/', { waitUntil: 'commit' });
  const names = page.locator('.lls-row .lls-name');
  await expect(names).toHaveText(['Şehir']);
  await page.locator('.lls-levels').selectOption('2');
  await expect(names).toHaveText(['Aile']);
  await page.reload();
  await expect(names).toHaveText(['Aile']);
  await page.locator('.lls-search').fill('sayı');
  await expect(names).toHaveText(['Sayılar']);
  await page.locator('.lls-levels').selectOption('');
  await expect(names).toHaveText(['Şehir', 'Aile', 'Sayılar']);
  await expect(page.locator('.lls-row').first()).toHaveAttribute('href', site + '/course/lesson-1/?ll_simple=1');
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
});

test('listening uses the tapped primary clip, preserves supplementary audio and omits hidden words', async ({ page }) => {
  await page.goto(site + '/lesson/', { waitUntil: 'commit' });
  await expect(page.locator('.lls-position')).toHaveText('1 / 6');
  await expect(page.locator('.lls-extra')).toHaveText(['Question']);
  expect(await page.evaluate(() => window.plays)).toEqual([]);
  await page.locator('.lls-face').tap();
  await page.locator('.lls-extra').tap();
  await page.locator('.lls-prev').tap();
  await expect(page.locator('.lls-position')).toHaveText('6 / 6');
  await page.locator('.lls-extra').tap();
  expect(await page.evaluate(() => window.plays)).toEqual([['/bacar.wav', true], ['/q.wav', true], ['/intro.wav', true]]);
});

test('each practice turn has unique meanings and images and skips non-isolated prompts', async ({ page }) => {
  await page.goto(site + '/lesson/?ll_simple=1');
  await page.getByRole('button', { name: 'Practice' }).tap();
  const expected = { bacar: 'Şehir', seyir: 'şehir.', bun: 'Ev', kiye: 'House', bina: 'Apartman' };
  const heard = [];
  for (let i = 1; i <= 5; i++) {
    await expect(page.locator('.lls-feedback')).toHaveText(i + ' / 5');
    const [src, tapped] = await page.evaluate(() => window.plays.at(-1));
    const key = src.slice(1, -4);
    expect(tapped).toBe(true);
    heard.push(key);
    const choices = await page.locator('.lls-choice').allTextContents();
    expect(choices).toHaveLength(3);
    expect(choices.filter(s => /^(Şehir|şehir\.)$/.test(s))).toHaveLength(1);
    expect(choices.filter(s => s === 'Ev' || s === 'House')).toHaveLength(1);
    await page.getByRole('button', { name: expected[key], exact: true }).tap();
    await expect(page.locator('.lls-choice.lls-correct')).toHaveCount(1);
    await page.locator('.lls-prompt .lls-next').tap();
  }
  expect(heard.sort()).toEqual(Object.keys(expected).sort());
  await expect(page.locator('.lls-summary strong')).toHaveText('5 / 5');
});
