const { test, expect } = require('@playwright/test');
const path = require('path');

const asset = file => path.resolve(__dirname, '../../..', file);
const url = 'https://reader.test/';
const dictionary = `<section data-ll-dictionary-root class="ll-dictionary">
  <form action="/" method="get" data-ll-dictionary-form>
    <input type="hidden" name="ll_locale" value="tr_TR">
    <input type="hidden" name="ll_dictionary_letter" value="a">
    <input type="search" name="ll_dictionary_q" class="ll-dictionary__input">
    <input type="checkbox" name="ll_dictionary_scope[]" value="tr" checked>
    <button type="submit">Search</button>
  </form>
  <div data-ll-dictionary-results>
    <div data-ll-dictionary-text-block class="is-collapsed">
      <button data-ll-dictionary-toggle data-collapse-label="Less" data-expand-label="More">More</button>
    </div>
    <a href="/?ll_dictionary_entry=90" data-ll-dictionary-detail-link>Entry</a>
  </div>
</section>`;

test.use({ viewport: { width: 320, height: 480 }, hasTouch: true, isMobile: true });
async function open(page, html) {
  await page.route(url + '**', route => route.fulfill({ contentType: 'text/html; charset=utf-8',
    body: `<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
      <body class="logged-in">${html}</body>` }));
  await page.goto(url);
  await page.addStyleTag({ path: asset('css/simple-reading.css') });
  await page.addScriptTag({ path: asset('js/simple-reading.js') });
}
async function enable(page) {
  await page.evaluate(() => {
    window.llSimpleActive = true;
    window.llSimpleView = { play: 'Listen', unavailable: 'Unavailable', retry: 'Retry' };
    document.body.classList.add('ll-simple-mode');
    document.dispatchEvent(new Event('llsimplemode'));
    document.dispatchEvent(new Event('llsimplemode'));
  });
}

test('dictionary uses native GET only in simple mode, preserving scope and locale', async ({ page }) => {
  await open(page, dictionary);
  await page.evaluate(() => {
    window.enhanced = 0;
    document.querySelector('form').addEventListener('submit', event => {
      window.enhanced++;
      event.preventDefault();
    });
  });
  await page.getByRole('button', { name: 'Search' }).tap();
  expect(await page.evaluate(() => window.enhanced)).toBe(1);
  await enable(page);
  await page.getByRole('button', { name: 'More' }).tap();
  await expect(page.getByRole('button', { name: 'Less' })).toHaveAttribute('aria-expanded', 'true');
  await page.getByRole('searchbox').fill('Şehir');
  await page.getByRole('button', { name: 'Search' }).tap();
  await expect(page).toHaveURL(/ll_dictionary_q=/);
  const query = new URL(page.url()).searchParams;
  expect(query.get('ll_dictionary_q')).toBe('Şehir');
  expect(query.get('ll_dictionary_letter')).toBe('');
  expect(query.get('ll_locale')).toBe('tr_TR');
  expect(query.getAll('ll_dictionary_scope[]')).toEqual(['tr']);
});

test('reader keeps language and section links, seeks after metadata and plays in the original tap', async ({ page }) => {
  await open(page, `<main data-ll-content-lesson class="ll-content-lesson-page">
    <section data-ll-text-document class="ll-text-document">
      <nav class="ll-text-document__translations"><a href="/?ll_translation=tr">Türkçe</a></nav>
      <a class="ll-book-text__section-link" href="/?ll_book_section=2">Next</a>
    </section>
    <section data-ll-content-lesson-player>
      <audio controls data-ll-content-lesson-media></audio>
      <button data-ll-content-lesson-cue data-start-ms="2350">Listen</button>
    </section>
    <button data-ll-content-lesson-progress>Complete</button>
  </main>`);
  await page.evaluate(() => {
    const audio = document.querySelector('audio');
    Object.defineProperty(audio, 'currentTime', { value: 0, writable: true });
    audio.play = () => { window.played = navigator.userActivation.isActive; };
    window.URLSearchParams = undefined;
  });
  await enable(page);
  await expect(page.getByText('Türkçe')).toHaveAttribute('href', '/?ll_translation=tr');
  await expect(page.getByText('Next')).toHaveAttribute('href', '/?ll_book_section=2');
  await expect(page.getByText('Complete')).toBeDisabled();
  await page.getByText('Listen').tap();
  expect(await page.evaluate(() => window.played)).toBe(true);
  expect(await page.evaluate(() => {
    const audio = document.querySelector('audio');
    audio.dispatchEvent(new Event('loadedmetadata'));
    return audio.currentTime;
  })).toBe(2.35);
});

test('standalone word buttons and visible primary clips work once per tap, excluding hidden and secondary clips', async ({ page }) => {
  await open(page, `<span class="ll-word-audio">
    <button class="ll-word-audio__button" aria-controls="clip">Listen</button>
    <audio id="clip" class="ll-word-audio__audio" hidden></audio></span>
    <div data-ll-word-grid>
      <div class="word-item" data-ll-word-status="publish"><div class="ll-word-recordings">
        <button class="ll-word-grid-recording-btn" data-audio-url="/primary.wav">Primary</button>
        <button class="ll-word-grid-recording-btn ll-word-grid-recording-btn--secondary" data-audio-url="/other.wav">Other</button>
      </div></div>
      <div class="word-item" data-ll-word-status="publish" data-ll-word-presentation-hidden="1">
        <div class="ll-word-recordings"><button class="ll-word-grid-recording-btn" data-audio-url="/hidden.wav">Hidden</button></div>
      </div>
    </div>`);
  await page.evaluate(() => {
    window.plays = [];
    HTMLMediaElement.prototype.play = function () { window.plays.push(this.id || this.src); };
  });
  await enable(page);
  await page.getByText('Listen').tap();
  await page.getByText('Primary').tap();
  await expect(page.getByText('Listen')).toHaveAttribute('aria-pressed', 'false');
  await expect(page.getByText('Primary')).toHaveAttribute('aria-pressed', 'true');
  await page.getByText('Other').tap();
  await page.getByText('Hidden').tap();
  expect(await page.evaluate(() => window.plays)).toEqual(['clip', url + 'primary.wav']);
});
