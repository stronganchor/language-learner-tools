const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const read = name => fs.readFileSync(path.resolve(__dirname, '../../..', name), 'utf8');
const origin = 'https://browser.test';
const guard = read('js/public-viewport-guard.js');
const view = read('js/simple-view.js');
const grid = read('js/simple-grid.js');
const style = read('css/simple-view.css');
const course = '<main class="ll-wordset-page--main"></main>';
const home = '<div class="ll-wordset-buttons-shortcode"><a class="ll-wordset-buttons-shortcode__button" href="/course/"><span class="ll-wordset-buttons-shortcode__label">Course</span></a></div>';
const dictionary = '<section data-ll-dictionary-root class="ll-dictionary"><input name="ll_dictionary_q"></section>';
const labels = { home: origin + '/', site: 'Study', standard: 'Standard', all: 'All', search: 'Search',
    practiceOnly: 'Practice only', listen: 'Listen', back: 'Back', play: 'Play', next:'Next', prev:'Previous' };

test.use({ viewport: { width: 320, height: 460 }, hasTouch: true, isMobile: true });
async function serve(page, { broken = true, learner = false, enabled = true, html = course } = {}) {
  if (broken) await page.addInitScript(() => { window.AbortController = undefined; });
  await page.route(origin + '/**', async route => {
    const url = new URL(route.request().url());
    const isHome = url.pathname === '/';
    const simple = url.searchParams.get('ll_simple') === '1';
    const rendered = isHome ? home + dictionary : html;
    const config = { wordsetId: 2, wordsetName: 'Course', categories: [{id: 1, name: 'Animals', url:'/animals/'}] };
    await route.fulfill({contentType:'text/html; charset=utf-8', body: `<!doctype html><html><head><meta charset="utf-8">
      <script>window.llSimplePolicy=${JSON.stringify({enabled, learner})};${guard}</script>
      </head><body class="${isHome ? 'home ' : ''}${learner ? 'logged-in' : ''}">
      <div id="page">${rendered}</div>
      ${(isHome || simple) ? `<style>${style}</style><script>window.llSimpleView=${JSON.stringify(labels)};
         window.llWordsetPageData=${JSON.stringify(config)};${grid};${view}</script>` : ''}</body></html>`});
  });
}

test('uses capability checks beyond iOS, preserves locale and honors learner policy', async ({page}) => {
  await serve(page, {learner:true});
  await page.goto(origin+'/course/?ll_locale=tr_TR', { waitUntil:'commit' });
  await expect(page.locator('.lls-name')).toHaveText('Animals');
  await expect(page).toHaveURL(origin+'/course/?ll_locale=tr_TR&ll_simple=1');
  await expect(page.locator('.lls-hint')).toHaveText('Practice only');
  await page.locator('.lls-standard').tap();
  await expect(page).toHaveURL(origin+'/course/?ll_locale=tr_TR&ll_simple=0');
  await page.goto(origin+'/course/');
  await expect(page).toHaveURL(origin+'/course/');
});
test('home keeps dictionary and filtered search, even in private browsing', async ({page}) => {
  await page.addInitScript(() => Object.defineProperty(window,'sessionStorage',{get(){throw Error('unavailable');}}));
  await serve(page);
  await page.goto(origin+'/');
  await expect(page.locator('.lls-app [data-ll-dictionary-root]')).toBeVisible();
  await page.goto(origin+'/?ll_dictionary_letter&ll_dictionary_q=at');
  await expect(page.locator('body')).toHaveClass(/ll-simple-mode/);
  await expect(page.locator('#page input')).toBeVisible();
  await page.goto(origin+'/?ll_dictionary_q=at&ll_dictionary_scope%5B%5D=tr');
  await expect(page.locator('body')).toHaveClass(/ll-simple-mode/);
  await expect(page.locator('#page input')).toBeVisible();
  await page.goto(origin+'/course/',{waitUntil:'commit'});
  await expect(page.locator('.lls-name')).toHaveText('Animals');
  await expect(page).toHaveURL(origin+'/course/?ll_simple=1#ll-simple');
});
test('does not disturb unrelated pages, graded work or denied profiles', async ({page}) => {
  await serve(page,{html:'<main class="ll-assignment-player"><section class="ll-word-grid"></section></main>'});
  await page.goto(origin+'/assignment/');
  await expect(page).toHaveURL(origin+'/assignment/');
  await page.unrouteAll();
  await serve(page,{html:'<main>Site news</main>'});
  await page.goto(origin+'/news/');
  await expect(page).toHaveURL(origin+'/news/');
  await page.unrouteAll();
  await serve(page,{enabled:false});
  await page.goto(origin+'/course/?ll_simple=1');
  await expect(page.locator('.lls-app')).toHaveCount(0);
});
test('normal browser and blocked inline probes stay on the modern site', async ({page}) => {
  await serve(page,{broken:false});
  await page.goto(origin+'/course/');
  await page.waitForTimeout(170);
  await expect(page).toHaveURL(origin+'/course/');
  await page.addInitScript(() => { window.Image=class {set src(value){setTimeout(()=>this.onerror(),0);}}; });
  await page.reload();
  await page.waitForTimeout(170);
  await expect(page).toHaveURL(origin+'/course/');
});
test('an otherwise modern browser without WebP decoding gets basic reading', async ({page}) => {
  await page.addInitScript(() => { window.Image=class { set src(value){setTimeout(()=>value.includes('webp')?this.onerror():this.onload(),0);} }; });
  await serve(page,{broken:false,html:'<main class="ll-content-lesson-page">Story</main>'});
  await page.goto(origin+'/story/');
  await expect(page).toHaveURL(origin+'/story/?ll_simple=1');
  await expect(page.locator('.lls-exit')).toHaveText('Standard');
  await expect(page.locator('main')).toBeVisible();
});
test('game, quiz and reading fallbacks keep the relevant course in reach', async ({page}) => {
  await serve(page,{html:'<main class="ll-wordset-page--games"><a data-ll-wordset-games-back href="/course/">Course</a></main>'});
  await page.goto(origin+'/course/games/?ll_game_category=4',{waitUntil:'commit'});
  await expect(page.locator('.lls-row')).toHaveAttribute('href',origin+'/animals/?ll_simple=1');
  await page.unrouteAll();
  await serve(page,{html:'<div class="ll-quiz-pages-grid"><a class="ll-quiz-page-card ll-quiz-page-trigger" href="/quiz/">Quiz</a></div><select class="ll-quiz-pages-select"><option value=""></option><option value="/alternate/">Title</option></select>'});
  await page.goto(origin+'/quizzes/',{waitUntil:'commit'});
  await expect(page.locator('.ll-quiz-page-card')).toHaveAttribute('href',origin+'/quiz/?ll_simple=1');
  await expect(page.locator('option').first()).toHaveAttribute('value','');
  await expect(page.locator('option').last()).toHaveAttribute('value',origin+'/alternate/?ll_simple=1');
});
test('authorized prompt cards present the right sample without wrong choices', async ({page}) => {
  await serve(page,{html:`<main class="ll-vocab-lesson-page"><section data-ll-lesson-study-content>
    <div class="ll-word-grid"><article class="ll-vocab-prompt-card" data-prompt-card-id="17">
    <span class="ll-vocab-prompt-card__prompt-text-main">Question</span>
    <div class="ll-vocab-prompt-card-answer is-wrong"><span class="ll-vocab-prompt-card-answer__text-main">Wrong</span></div>
    <div class="ll-vocab-prompt-card-answer is-correct"><span class="ll-vocab-prompt-card-answer__text-main">Answer</span></div>
    </article></div></section></main>`});
  await page.goto(origin+'/prompt/?ll_simple=1');
  await expect(page.locator('.lls-face strong')).toHaveText('Question');
  await expect(page.locator('.lls-face small')).toHaveText('Answer');
  await expect(page.locator('.lls-app')).not.toContainText('Wrong');
});
