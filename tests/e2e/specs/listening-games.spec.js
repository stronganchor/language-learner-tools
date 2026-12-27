const { test, expect } = require('@playwright/test');
const path = require('node:path');
const root = path.resolve(__dirname, '../../..');
test.use({ viewport: { width: 390, height: 844 }, hasTouch: true, reducedMotion: 'reduce' });

async function mount(page, slug = 'market') {
  await page.setContent(`
    <article data-ll-listening-card="${slug}">
      <select><option value="11">Lesson</option></select>
      <div class="ll-listening-level"><button data-level="2" aria-pressed="true">2</button></div>
      <button data-ll-listening-play>Play</button>
    </article>`);
  await page.addStyleTag({ path: path.join(root, 'css/listening-games.css') });
  await page.addScriptTag({ path: path.join(root, 'js/listening-' + slug + '.js') });
  await page.evaluate(slug => {
    const ids = Array.from({ length: 10 }, (_, i) => i + 1);
    const words = [...ids, 99].map(id => ({
      id, title: 'Word ' + id, translation: 'Item ' + id,
      category_id: id === 7 ? 22 : 11, wordset_ids: id === 8 ? [78] : [77],
      image: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="' + (80 + id) + '" height="80"/>',
      audio_files: [
        { speaker_user_id: 9, recording_type: 'isolation', url: 'other.wav' },
        { speaker_user_id: 9, recording_type: 'question', url: 'other-question.wav' },
        { speaker_user_id: id === 9 ? 9 : 5, recording_type: 'isolation', url: id + '.wav',
          recording_text: id === 10 ? 'Different word' : 'Word ' + id },
        { speaker_user_id: 5, recording_type: 'question', url: 'q' + id + '.wav' }
      ]
    }));
    window.llWordsetPageData = { wordsetId: '77', ajaxUrl: '/ajax', publicGamesNonce: 'public' };
    window.LLListeningConfig = {
      wordset: '77', speaker: '5', audioOnly: '1', decks: { 11: { ids, colors: {} } },
      text: new Proxy({}, { get: (_, key) => key }),
      three: 'data:text/javascript,throw new Error()' // Exercise Flight's Canvas fallback.
    };
    window.starts = [];
    const engine = window.LLListeningGames[slug];
    window.LLListeningGames[slug] = g => {
      window.starts.push(g.cards);
      return engine(g);
    };

    // Resolve the lesson explicitly, including after cancellation. Audio uses a
    // real Web Audio source with a silent buffer in place of a speaker's recording.
    window.requests = [];
    window.fetch = (url, options) => {
      if (url !== '/ajax') return Promise.resolve(new Response(url));
      return new Promise(resolve => window.requests.push({
        body: Object.fromEntries(options.body), signal: options.signal,
        reply(category = 11) {
          const game = { launchable: true, category_ids: [category], words };
          resolve(Response.json({ success: true, data: { game } }));
        }
      }));
    };
    window.played = [];
    const play = AudioBufferSourceNode.prototype.start;
    const clips = new WeakMap();
    AudioContext.prototype.decodeAudioData = async function (data) {
      const buffer = this.createBuffer(1, 24000, 24000);
      clips.set(buffer, new TextDecoder().decode(data));
      return buffer;
    };
    AudioBufferSourceNode.prototype.start = function (...args) {
      window.played.push(clips.get(this.buffer));
      return play.apply(this, args);
    };
  }, slug);
  await page.addScriptTag({ path: path.join(root, 'js/listening-games.js') });
  const play = page.getByRole('button', { name: 'Play' });
  await play.tap();
  await expect(page.getByRole('status', { name: 'loading' })).toBeVisible();
  return play;
}

for (const slug of ['market', 'flight']) {
  test(slug + ' starts on one tap with approved lesson words and recordings, then restores focus', async ({ page }) => {
    const play = await mount(page, slug);
    expect(await page.evaluate(() => window.requests.map(r => r.body))).toEqual([{
      action: 'll_wordset_games_launch', wordset_id: '77', ll_game_category: '11', game_slug: 'bubble-pop', nonce: 'public'
    }]);
    await page.evaluate(() => window.requests[0].reply());
    await expect(page.locator(slug === 'market' ? '.mkt-card' : '.fl-gate')).toHaveCount(slug === 'market' ? 6 : 3);
    await expect.poll(() => page.evaluate(() => window.played)).toEqual([expect.stringMatching(/^[1-6]\.wav$/)]);
    const cards = await page.evaluate(() => window.starts[0]);
    expect(cards.map(c => c.id).sort()).toEqual([1, 2, 3, 4, 5, 6]);
    for (const card of cards) {
      expect(card).toMatchObject({ audio: card.id + '.wav', question: 'q' + card.id + '.wav', z: '' });
    }
    await page.getByRole('button', { name: 'close' }).tap();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(play).toBeFocused();
  });
}

test('a mismatched lesson never reaches the engine and retry makes a fresh request', async ({ page }) => {
  await mount(page);
  await page.evaluate(() => window.requests[0].reply(22));
  await expect(page.getByRole('alert')).toBeVisible();
  expect(await page.evaluate(() => window.starts)).toEqual([]);
  await page.getByRole('button', { name: 'retry' }).tap();
  await page.evaluate(() => window.requests[1].reply());
  await expect(page.locator('.mkt-card')).toHaveCount(6);
  await expect.poll(() => page.evaluate(() => window.played.length)).toBe(1);
});

test('closing while loading aborts the request and a late reply cannot start a second round', async ({ page }) => {
  const play = await mount(page);
  await page.keyboard.press('Escape');
  await expect(play).toBeFocused();
  expect(await page.evaluate(() => window.requests[0].signal.aborted)).toBe(true);
  await play.tap();
  await page.evaluate(() => window.requests.forEach(request => request.reply()));
  await expect(page.locator('.mkt-card')).toHaveCount(6);
  await expect.poll(() => page.evaluate(() => window.played.length)).toBe(1);
  expect(await page.evaluate(() => window.starts.length)).toBe(1);
});
