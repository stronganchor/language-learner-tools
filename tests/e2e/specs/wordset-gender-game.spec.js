const {test, expect} = require('@playwright/test');
const path = require('node:path');

const site = 'https://gender-game.example.test';
const root = path.resolve(__dirname, '../../..');
const fixture = [
  {wordId: 11, gender: 'masculine', frame: 'intro', sentenceText: 'Ow yo kwıtık.', alternateText: 'Êya yo kwıtıka.'},
  {wordId: 12, gender: 'feminine', frame: 'intro', sentenceText: 'A feminine introduction.', alternateText: 'A masculine introduction.'},
  {wordId: 13, gender: 'masculine', frame: 'question', sentenceText: 'A masculine question?', alternateText: 'A feminine question?'},
  {wordId: 14, gender: 'feminine', frame: 'question', sentenceText: 'A different feminine question?', alternateText: 'A different masculine question?'},
].map(item => ({
  ...item,
  image: `${site}/media/${item.wordId}.svg`,
  isolation: `${site}/media/${item.wordId}-isolation.mp3`,
  sentence: `${site}/media/${item.wordId}-sentence.mp3`,
  nounClip: `${site}/media/${item.wordId}-noun-bleep.mp3`,
  agreementClip: `${site}/media/${item.wordId}-agreement-bleep.mp3`,
}));

async function mount(page) {
  const url = `${site}/bingol-merkez/games/?gender-game=1`;
  await page.route(url, route => route.fulfill({
    contentType: 'text/html',
    body: '<!doctype html><html lang="en"><meta name="viewport" content="width=device-width,initial-scale=1"><main id="ll-gender-game"></main></html>',
  }));
  await page.route(`${site}/media/**`, route => route.request().url().endsWith('.svg')
    ? route.fulfill({contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="180"><rect width="200" height="180" fill="teal"/></svg>'})
    : route.fulfill({status: 204}));
  await page.addInitScript(items => {
    window.llGenderGameConfig = {
      items, backUrl: '/bingol-merkez/games/', locale: 'en',
      i18n: {
        title: 'Listen for gender', back: 'Back to games', start: 'Start',
        chooseSentence: 'Which sentence fits?', choosePicture: 'Which picture fits?', chooseText: 'Which words fit?',
        progress: 'Round {current} of {total}', isolation: 'Hear the word', listen: 'Listen',
        replay: 'Hear the full sentence', next: 'Next', choose: 'Choose',
        correct: 'That fits!', model: 'Listen again', audioError: 'Could not play the recording.',
        complete: 'Finished', playAgain: 'Play again', unavailable: 'Activity unavailable.',
      },
    };
    window.genderGamePlays = [];
    const media = HTMLMediaElement.prototype;
    media.play = function () {
      const source = this.src;
      window.genderGamePlays.push(source);
      setTimeout(() => {
        if (this.src === source) this.dispatchEvent(new Event('ended'));
      }, 5);
      return Promise.resolve();
    };
    media.pause = function () {};
    media.load = function () {};
  }, fixture);
  await page.goto(url);
  await page.addStyleTag({path: path.join(root, 'css/wordset-gender-game.css')});
  await page.addScriptTag({path: path.join(root, 'js/wordset-gender-game.js')});
  return page.locator('#ll-gender-game');
}

const plays = page => page.evaluate(() => window.genderGamePlays);
const optionPanels = game => game.locator('[data-ll-gender-option]');
const selectOption = (game, index) => optionPanels(game).nth(index).locator('[data-ll-gender-select]');

async function hear(page, control) {
  const count = (await plays(page)).length;
  await control.click();
  await expect.poll(async () => (await plays(page)).length).toBeGreaterThan(count);
  return (await plays(page)).at(-1);
}

async function heardOptions(page, game, field) {
  await expect(optionPanels(game)).toHaveCount(2);
  const heard = [];
  for (const panel of await optionPanels(game).all()) {
    const source = await hear(page, panel.locator('[data-ll-gender-preview]'));
    heard.push(fixture.find(item => item[field] === source));
  }
  expect(heard.every(Boolean)).toBe(true);
  expect(new Set(heard.map(item => item.gender))).toEqual(new Set(['masculine', 'feminine']));
  return heard;
}

test('all three gender rounds reveal the full sentence only after a choice', async ({page}) => {
  const game = await mount(page);
  const round = game.locator('[data-ll-gender-round]');
  const feedback = game.locator('[data-ll-gender-feedback]');
  const next = game.locator('[data-ll-gender-next]');
  const fullSentences = new Set(fixture.map(item => item.sentence));
  await game.locator('[data-ll-gender-start]').click();

  await expect(round).toHaveAttribute('data-ll-gender-round', 'sentence');
  await expect(feedback).toBeHidden();
  const isolation = await hear(page, game.locator('[data-ll-gender-isolation]'));
  const sentenceTarget = fixture.find(item => item.isolation === isolation);
  expect(sentenceTarget).toBeDefined();
  const sentences = await heardOptions(page, game, 'nounClip');
  expect(sentences.map(item => item.frame)).toEqual([sentenceTarget.frame, sentenceTarget.frame]);
  for (const item of sentences) await expect(round).not.toContainText(item.sentenceText);
  expect((await plays(page)).some(source => fullSentences.has(source))).toBe(false);
  await selectOption(game, sentences.findIndex(item => item.gender !== sentenceTarget.gender)).click();
  await expect(feedback).toHaveAttribute('data-result', 'model');
  await expect(round).toHaveAttribute('data-ll-gender-round', 'sentence');
  await expect(next).not.toBeVisible();
  await expect.poll(async () => (await plays(page)).includes(sentenceTarget.sentence)).toBe(true);
  await selectOption(game, sentences.findIndex(item => item.gender === sentenceTarget.gender)).click();
  await expect(feedback).toHaveAttribute('data-result', 'correct');
  const pictureStart = (await plays(page)).length;
  await next.click();

  await expect(round).toHaveAttribute('data-ll-gender-round', 'picture');
  const nounClip = await hear(page, game.locator('[data-ll-gender-clue]'));
  const pictureTarget = fixture.find(item => item.nounClip === nounClip);
  expect(pictureTarget).toBeDefined();
  const pictures = await heardOptions(page, game, 'isolation');
  await expect(optionPanels(game).locator('img')).toHaveCount(2);
  for (const item of pictures) await expect(round).not.toContainText(item.sentenceText);
  expect((await plays(page)).slice(pictureStart).some(source => fullSentences.has(source))).toBe(false);
  await selectOption(game, pictures.findIndex(item => item.gender === pictureTarget.gender)).click();
  await expect(feedback).toHaveAttribute('data-result', 'correct');
  await expect.poll(async () => (await plays(page)).slice(pictureStart)).toContain(pictureTarget.sentence);
  const textStart = (await plays(page)).length;
  await next.click();

  await expect(round).toHaveAttribute('data-ll-gender-round', 'text');
  const agreementClip = await hear(page, game.locator('[data-ll-gender-clue]'));
  const textTarget = fixture.find(item => item.agreementClip === agreementClip);
  expect(textTarget).toBeDefined();
  expect(await hear(page, game.locator('[data-ll-gender-isolation]'))).toBe(textTarget.isolation);
  await expect(optionPanels(game).locator('[data-ll-gender-preview]')).toHaveCount(0);
  const options = game.locator('[data-ll-gender-select]');
  await expect(options).toHaveCount(2);
  const displayedText = (await options.allTextContents()).map(text => text.trim());
  expect(new Set(displayedText)).toEqual(new Set([textTarget.sentenceText, textTarget.alternateText]));
  expect((await plays(page)).slice(textStart).some(source => fullSentences.has(source))).toBe(false);
  await options.filter({hasText: textTarget.sentenceText}).click();
  await expect(feedback).toHaveAttribute('data-result', 'correct');
  await expect.poll(async () => (await plays(page)).slice(textStart)).toContain(textTarget.sentence);
  await next.click();

  await expect(round).toHaveAttribute('data-ll-gender-round', 'sentence');
  const lastIsolation = await hear(page, game.locator('[data-ll-gender-isolation]'));
  const lastTarget = fixture.find(item => item.isolation === lastIsolation);
  expect(lastTarget).toBeDefined();
  expect(new Set([sentenceTarget, pictureTarget, textTarget, lastTarget])).toEqual(new Set(fixture));
  const lastOptions = await heardOptions(page, game, 'nounClip');
  await selectOption(game, lastOptions.findIndex(item => item.gender === lastTarget.gender)).click();
  await expect(feedback).toHaveAttribute('data-result', 'correct');
  await next.click();
  await expect(game.locator('[data-ll-gender-results]')).toBeVisible();
  await game.locator('[data-ll-gender-start]').click();
  await expect(round).toHaveAttribute('data-ll-gender-round', 'sentence');
});

test('a mobile learner can preview and choose with the keyboard without overflowing the game', async ({page}) => {
  await page.setViewportSize({width: 320, height: 660});
  await page.emulateMedia({reducedMotion: 'reduce'});
  const game = await mount(page);
  const start = game.locator('[data-ll-gender-start]');
  await start.focus();
  await page.keyboard.press('Enter');
  await expect(game.locator('[data-ll-gender-round]')).toHaveAttribute('data-ll-gender-round', 'sentence');
  const options = await optionPanels(game).all();
  expect(options).toHaveLength(2);
  for (const option of options) {
    await expect(option).toBeVisible();
    const box = await option.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(321);
  }
  const control = options[0].locator('[data-ll-gender-preview]');
  const count = (await plays(page)).length;
  await control.focus();
  await page.keyboard.press('Space');
  await expect.poll(async () => (await plays(page)).length).toBeGreaterThan(count);
  expect((await plays(page)).at(-1)).toMatch(/-noun-bleep\.mp3$/);
});
