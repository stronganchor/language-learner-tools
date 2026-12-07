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
  agreementChoice: `${site}/media/${item.wordId}-missing-agreement.mp3`,
  alternateAgreementChoice: `${site}/media/${item.wordId}-alternate-agreement.mp3`,
}));

const german = {
  title: 'Genus hören', back: 'Zurück zu den Spielen', start: 'Spielen',
  chooseSentence: 'Welche Aufnahme passt zu diesem Bild?', choosePicture: 'Welches Bild passt zu dieser Aufnahme?',
  chooseText: 'Welcher Satz ergänzt die Aufnahme?', progress: 'Runde {current} von {total}',
  isolation: 'Wort anhören', listen: 'Anhören', replay: 'Den ganzen Satz anhören', next: 'Weiter', choose: 'Auswählen',
  correct: 'Das passt!', model: 'So klingt es richtig.', audioError: 'Die Aufnahme konnte nicht abgespielt werden.',
  complete: 'Du hast die Übung abgeschlossen!', playAgain: 'Noch einmal spielen', unavailable: 'Das Spiel ist nicht verfügbar.',
  transcript: 'Sätze anzeigen',
};

async function mount(page) {
  const url = `${site}/bingol-merkez/games/?gender-game=1`;
  await page.route(url, route => route.fulfill({
    contentType: 'text/html',
    body: '<!doctype html><html lang="de"><meta name="viewport" content="width=device-width,initial-scale=1"><main id="ll-gender-game"></main></html>',
  }));
  await page.route(`${site}/media/**`, route => route.request().url().endsWith('.svg')
    ? route.fulfill({contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="180"><rect width="200" height="180" fill="teal"/></svg>'})
    : route.fulfill({status: 204}));
  await page.addInitScript(({items, labels}) => {
    window.llGenderGameConfig = {
      items, backUrl: '/bingol-merkez/games/', locale: 'de', i18n: labels,
    };
    window.genderGamePlays = [];
    const media = HTMLMediaElement.prototype;
    media.play = function () {
      const source = this.src;
      window.genderGamePlays.push(source);
      if (window.genderGameFailNextAudio) {
        window.genderGameFailNextAudio = false;
        return Promise.reject(new DOMException('Test audio failure', 'NotSupportedError'));
      }
      const finish = () => {
        if (this.src === source) this.dispatchEvent(new Event('ended'));
      };
      if (window.genderGameHoldNextAudio) {
        window.genderGameHoldNextAudio = false;
        window.genderGameFinishAudio = finish;
      } else {
        setTimeout(finish, 5);
      }
      return Promise.resolve();
    };
    media.pause = function () {};
    media.load = function () {};
  }, {items: fixture, labels: german});
  await page.goto(url);
  await page.addStyleTag({path: path.join(root, 'css/wordset-gender-game.css')});
  await page.addScriptTag({path: path.join(root, 'js/wordset-gender-game.js')});
  return page.locator('#ll-gender-game');
}

const plays = page => page.evaluate(() => window.genderGamePlays);
const optionPanels = game => game.locator('[data-ll-gender-option]');
const selectOption = (game, index) => optionPanels(game).nth(index).locator('[data-ll-gender-select]');
const openingListen = game => game.locator('[data-ll-gender-isolation]');

function visibleText(game) {
  return game.evaluate(root => {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    const text = [];
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
      const content = node.textContent.trim();
      if (!content) continue;
      let element = node.parentElement;
      let hidden = false;
      while (element && element !== root) {
        const style = getComputedStyle(element);
        if (element.hidden || style.display === 'none' || style.visibility === 'hidden' || Number(style.opacity) === 0
            || style.clip !== 'auto' || style.clipPath !== 'none'
            || (parseFloat(style.width) <= 1 && parseFloat(style.height) <= 1)) {
          hidden = true;
          break;
        }
        element = element.parentElement;
      }
      if (!hidden) text.push(content);
    }
    return text;
  });
}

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

test('all three gender rounds work by sound and pictures with an unfamiliar site language', async ({page}) => {
  const game = await mount(page);
  const round = game.locator('[data-ll-gender-round]');
  const feedback = game.locator('[data-ll-gender-feedback]');
  const next = game.locator('[data-ll-gender-next]');
  const fullSentences = new Set(fixture.map(item => item.sentence));

  await expect(round).toHaveAttribute('data-ll-gender-round', 'sentence');
  const listen = openingListen(game);
  const promptPhoto = listen.locator('img');
  await expect(listen).toHaveAccessibleName(german.listen);
  await expect(promptPhoto).toBeVisible();
  await expect(game.locator('img')).toHaveCount(1);
  await expect(game.locator('[data-ll-gender-start]')).toHaveCount(0);
  await expect.poll(() => visibleText(game)).toEqual([german.listen]);
  await expect(feedback).toBeHidden();
  await expect(optionPanels(game).first()).toBeHidden();
  expect(await plays(page)).toEqual([]);
  const imageSource = await promptPhoto.getAttribute('src');
  const sentenceTarget = fixture.find(item => item.image === imageSource);
  expect(sentenceTarget).toBeDefined();
  await page.evaluate(() => { window.genderGameHoldNextAudio = true; });
  expect(await hear(page, listen)).toBe(sentenceTarget.isolation);
  await expect(optionPanels(game).first()).toBeHidden();
  await page.evaluate(() => window.genderGameFinishAudio());
  await expect(optionPanels(game).first()).toBeVisible();
  await expect.poll(() => visibleText(game)).toEqual([]);
  await expect(selectOption(game, 0)).toBeDisabled();
  await expect(selectOption(game, 1)).toBeDisabled();
  await hear(page, optionPanels(game).first().locator('[data-ll-gender-preview]'));
  await expect(selectOption(game, 0)).toBeEnabled();
  await expect(selectOption(game, 1)).toBeDisabled();
  const sentences = await heardOptions(page, game, 'nounClip');
  expect(sentences.map(item => item.frame)).toEqual([sentenceTarget.frame, sentenceTarget.frame]);
  expect((await plays(page)).some(source => fullSentences.has(source))).toBe(false);
  const wrong = sentences.findIndex(item => item.gender !== sentenceTarget.gender);
  const correct = sentences.findIndex(item => item.gender === sentenceTarget.gender);
  await hear(page, optionPanels(game).nth(wrong).locator('[data-ll-gender-preview]'));
  await selectOption(game, wrong).click();
  await expect(feedback).toHaveAttribute('data-result', 'model');
  await expect(round).toHaveAttribute('data-ll-gender-round', 'sentence');
  await expect(next).not.toBeVisible();
  await expect.poll(() => visibleText(game)).toEqual([]);
  await expect.poll(async () => (await plays(page)).includes(sentenceTarget.sentence)).toBe(true);
  await hear(page, optionPanels(game).nth(correct).locator('[data-ll-gender-preview]'));
  await selectOption(game, correct).click();
  await expect(feedback).toHaveAttribute('data-result', 'correct');
  const pictureStart = (await plays(page)).length;
  await next.click();

  await expect(round).toHaveAttribute('data-ll-gender-round', 'picture');
  await expect.poll(() => visibleText(game)).toEqual([]);
  const nounClip = await hear(page, game.locator('[data-ll-gender-clue]'));
  const pictureTarget = fixture.find(item => item.nounClip === nounClip);
  expect(pictureTarget).toBeDefined();
  const pictures = await heardOptions(page, game, 'isolation');
  await expect(optionPanels(game).locator('img')).toHaveCount(2);
  expect((await plays(page)).slice(pictureStart).some(source => fullSentences.has(source))).toBe(false);
  await selectOption(game, pictures.findIndex(item => item.gender === pictureTarget.gender)).click();
  await expect(feedback).toHaveAttribute('data-result', 'correct');
  await expect.poll(async () => (await plays(page)).slice(pictureStart)).toContain(pictureTarget.sentence);
  const textStart = (await plays(page)).length;
  await next.click();

  await expect(round).toHaveAttribute('data-ll-gender-round', 'text');
  await expect.poll(() => visibleText(game)).toEqual([]);
  const agreementClip = await hear(page, game.locator('[data-ll-gender-clue]'));
  const textTarget = fixture.find(item => item.agreementClip === agreementClip);
  expect(textTarget).toBeDefined();
  expect(await hear(page, game.locator('[data-ll-gender-isolation]'))).toBe(textTarget.isolation);
  const agreementOptions = [];
  for (const panel of await optionPanels(game).all()) {
    agreementOptions.push(await hear(page, panel.locator('[data-ll-gender-preview]')));
  }
  expect(new Set(agreementOptions)).toEqual(new Set([textTarget.agreementChoice, textTarget.alternateAgreementChoice]));
  const options = game.locator('[data-ll-gender-select]');
  await expect(options).toHaveCount(2);
  const transcript = game.locator('[data-ll-gender-transcript]');
  await expect(transcript).toHaveAttribute('aria-expanded', 'false');
  await transcript.click();
  await expect(transcript).toHaveAttribute('aria-expanded', 'true');
  await expect.poll(async () => new Set(await visibleText(game))).toEqual(new Set([textTarget.sentenceText, textTarget.alternateText]));
  await transcript.click();
  await expect(transcript).toHaveAttribute('aria-expanded', 'false');
  await expect.poll(() => visibleText(game)).toEqual([]);
  expect((await plays(page)).slice(textStart).some(source => fullSentences.has(source))).toBe(false);
  await selectOption(game, agreementOptions.indexOf(textTarget.agreementChoice)).click();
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
  await expect.poll(() => visibleText(game)).toEqual([]);
  const replayOpening = await hear(page, game.locator('[data-ll-gender-start]'));
  const replayTarget = fixture.find(item => item.isolation === replayOpening);
  expect(replayTarget).toBeDefined();
  await expect(round).toHaveAttribute('data-ll-gender-round', 'sentence');
  await expect(optionPanels(game).first()).toBeVisible();
  await expect(openingListen(game).locator('img')).toHaveAttribute('src', replayTarget.image);
});

test('a mobile learner can preview and choose with the keyboard without overflowing the game', async ({page}) => {
  await page.setViewportSize({width: 320, height: 660});
  await page.emulateMedia({reducedMotion: 'reduce'});
  const game = await mount(page);
  const listen = openingListen(game);
  const promptBox = await listen.boundingBox();
  expect(promptBox.width).toBeGreaterThanOrEqual(44);
  expect(promptBox.height).toBeGreaterThanOrEqual(44);
  await listen.focus();
  await page.keyboard.press('Enter');
  await expect(game.locator('[data-ll-gender-round]')).toHaveAttribute('data-ll-gender-round', 'sentence');
  await expect(optionPanels(game).first()).toBeVisible();
  await expect.poll(() => visibleText(game)).toEqual([]);
  const options = await optionPanels(game).all();
  expect(options).toHaveLength(2);
  for (const option of options) {
    await expect(option).toBeVisible();
    const box = await option.boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(321);
  }
  const control = options[0].locator('[data-ll-gender-preview]');
  await expect(control).toHaveAccessibleName(`${german.listen} 1`);
  const choice = selectOption(game, 0);
  await expect(choice).toHaveAccessibleName(`${german.choose} 1`);
  for (const action of [control, choice]) {
    const box = await action.boundingBox();
    expect(box.width).toBeGreaterThanOrEqual(44);
    expect(box.height).toBeGreaterThanOrEqual(44);
  }
  const count = (await plays(page)).length;
  await control.focus();
  await page.keyboard.press('Space');
  await expect.poll(async () => (await plays(page)).length).toBeGreaterThan(count);
  expect((await plays(page)).at(-1)).toMatch(/-noun-bleep\.mp3$/);
  await choice.focus();
  await page.keyboard.press('Enter');
  await expect(game.locator('[data-ll-gender-feedback]')).toBeVisible();
  await expect.poll(() => visibleText(game)).toEqual([]);
});

test('an audio failure offers a visible replay icon with localized accessibility feedback', async ({page}) => {
  const game = await mount(page);
  await expect(game.locator('[data-ll-gender-round]')).toHaveAttribute('data-ll-gender-round', 'sentence');
  await openingListen(game).click();
  await expect(optionPanels(game).first()).toBeVisible();
  await page.evaluate(() => { window.genderGameFailNextAudio = true; });
  const expectedUrl = await hear(page, optionPanels(game).first().locator('[data-ll-gender-preview]'));
  const retry = game.locator('[data-ll-gender-audio-retry]');
  await expect(retry).toBeVisible();
  await expect(retry.locator('svg')).toBeVisible();
  await expect(retry).toHaveAccessibleName(german.audioError);
  await expect(game.getByRole('status').filter({hasText: german.audioError})).toHaveCount(1);
  await expect.poll(() => visibleText(game)).toEqual([]);
  expect(await hear(page, retry)).toBe(expectedUrl);
  await expect(retry).toBeHidden();
});

test('a failed opening recording can be retried before the answers appear', async ({page}) => {
  const game = await mount(page);
  const listen = openingListen(game);
  await expect(listen).toBeVisible();
  await page.evaluate(() => { window.genderGameFailNextAudio = true; });
  const openingUrl = await hear(page, listen);
  const retry = game.locator('[data-ll-gender-audio-retry]');
  await expect(retry).toBeVisible();
  await expect(optionPanels(game).first()).toBeHidden();
  expect(await hear(page, retry)).toBe(openingUrl);
  await expect(optionPanels(game).first()).toBeVisible();
  await expect(retry).toBeHidden();
});
