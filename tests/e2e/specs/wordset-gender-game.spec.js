const {test, expect} = require('@playwright/test');
const path = require('node:path');

const site = 'https://gender-game.example.test';
const homeUrl = site + '/bingol-merkez/';
const catalogueUrl = site + '/bingol-merkez/games/';
const gameUrl = catalogueUrl + '?ll_game=listen-for-gender';
const categoryUrl = gameUrl + '&ll_gender_category=42';
const category = 'Ev Eşyası 1';
const root = path.resolve(__dirname, '../../..');
const fixture = [
  {wordId: 11, gender: 'masculine', frame: 'intro', sentenceText: 'Ow yo kwıtık.', alternateText: 'Êya yo kwıtıka.'},
  {wordId: 12, gender: 'feminine', frame: 'intro', sentenceText: 'A feminine introduction.', alternateText: 'A masculine introduction.'},
  {wordId: 13, gender: 'masculine', frame: 'question', sentenceText: 'A masculine question?', alternateText: 'A feminine question?'},
  {wordId: 14, gender: 'feminine', frame: 'question', sentenceText: 'A different feminine question?', alternateText: 'A different masculine question?'},
].map(item => ({
  ...item,
  image: site + '/media/' + item.wordId + '.svg',
  isolation: site + '/media/' + item.wordId + '-isolation.mp3',
  sentence: site + '/media/' + item.wordId + '-sentence.mp3',
  nounClip: site + '/media/' + item.wordId + '-noun-bleep.mp3',
  nounMaskedText: '{blank} ' + (item.gender === 'masculine' ? 'ho' : 'ha') + ' ça da',
  agreementClip: site + '/media/' + item.wordId + '-agreement-bleep.mp3',
  agreementChoice: site + '/media/' + item.wordId + '-missing-agreement.mp3',
  alternateAgreementChoice: site + '/media/' + item.wordId + '-alternate-agreement.mp3',
}));
const feedbackSounds = {
  correct: site + '/media/right-answer.mp3',
  incorrect: site + '/media/wrong-answer.mp3',
};
const german = {
  title: 'Genus hören', back: 'Zurück zu den Spielen', close: 'Aktivität schließen', start: 'Spielen',
  chooseSentence: 'Welche Aufnahme passt zu diesem Bild?', choosePicture: 'Welches Bild passt zu dieser Aufnahme?',
  chooseText: 'Welcher Satz ergänzt die Aufnahme?', progress: 'Runde {current} von {total}',
  chooseAgreement: 'Welche Aufnahme passt zum Wort?', chooseGender: 'Welches Genus hat das Wort?',
  isolation: 'Wort anhören', listen: 'Anhören', replay: 'Den ganzen Satz anhören', choose: 'Auswählen',
  correct: 'Das passt!', incorrect: 'Das passt nicht.', model: 'So klingt es richtig.',
  audioError: 'Die Aufnahme konnte nicht abgespielt werden.', retryAudio: 'Aufnahme erneut abspielen',
  complete: 'Du hast die Übung abgeschlossen!', playAgain: 'Noch einmal spielen', unavailable: 'Das Spiel ist nicht verfügbar.',
  perfect: 'Perfekt!', goodJob: 'Gut gemacht!', keepPracticingTitle: 'Übe weiter!',
  scoreCorrect: 'Richtige Antworten',
  scoreFirstTry: 'Beim ersten Versuch richtig',
  masculine: 'Männlich', feminine: 'Weiblich',
};

async function mount(page, {embedded = false, daily = false, firstError, settings = {}} = {}) {
  const url = daily ? homeUrl : (embedded ? catalogueUrl : gameUrl);
  const view = embedded
    ? '<main><div data-ll-gender-catalogue><div style="height: 52rem"></div>'
      + '<article data-ll-gender-game-card><a data-ll-gender-category="42" href="' + categoryUrl + '">Andere Kategorie</a>'
      + '<a data-ll-gender-launch data-ll-gender-default-launch href="' + gameUrl + '">Spielen</a></article>'
      + '<div style="height: 72rem"></div></div><dialog id="ll-gender-game" data-ll-gender-embedded></dialog></main>'
    : '<main><dialog id="ll-gender-game"' + (daily ? ' data-ll-gender-daily-home' : '') + '></dialog></main>';
  await page.clock.install();
  await page.route(url, route => route.fulfill({
    contentType: 'text/html',
    body: '<!doctype html><html lang="de"><meta name="viewport" content="width=device-width,initial-scale=1">' + view + '</html>',
  }));
  await page.route(site + '/media/**', route => route.request().url().endsWith('.svg')
    ? route.fulfill({contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="180"><rect width="200" height="180" fill="teal"/></svg>'})
    : route.fulfill({status: 204}));
  await page.addInitScript(({items, category, labels, feedback, backUrl, initialError, settings}) => {
    window.llGenderGameConfig = {items, category, backUrl, locale: 'de', i18n: labels, feedback, ...settings};
    const state = window.genderGameTest = {requests: [], current: null, nextError: initialError};
    const media = HTMLMediaElement.prototype;
    // Keep the native decoder out of tests driving their own media events.
    const sources = new WeakMap();
    const positions = new WeakMap();
    Object.defineProperty(media, 'currentTime', {
      get() { return positions.get(this) || 0; },
      set(value) { positions.set(this, value); },
    });
    Object.defineProperty(media, 'src', {
      get() { return sources.get(this) || ''; },
      set(value) { sources.set(this, value); },
    });
    Object.defineProperty(document, 'hidden', {configurable: true, get: () => !!state.hidden});
    state.setHidden = hidden => {
      state.hidden = hidden;
      document.dispatchEvent(new Event('visibilitychange'));
    };
    media.play = function () {
      state.requests.push(this.src);
      if (state.nextError) {
        const name = state.nextError;
        state.nextError = null;
        return Promise.reject(new DOMException('Test audio failure', name));
      }
      this.currentTime = 0;
      state.current = {audio: this, source: this.src};
      return Promise.resolve();
    };
    media.pause = function () {
      if (state.current?.audio === this) state.current = null;
    };
    media.load = function () {};
    state.progressTo = seconds => {
      const {audio} = state.current;
      audio.currentTime = seconds;
      audio.dispatchEvent(new Event('timeupdate'));
    };
    state.finish = () => {
      if (!state.current) return null;
      const {audio, source} = state.current;
      state.current = null;
      audio.dispatchEvent(new Event('ended'));
      return source;
    };
  }, {items: daily ? [] : fixture, category, labels: german, feedback: feedbackSounds, backUrl: catalogueUrl, initialError: firstError, settings});
  await page.goto(url);
  await page.addStyleTag({path: path.join(root, 'css/wordset-gender-game.css')});
  await page.addScriptTag({path: path.join(root, 'js/wordset-gender-game.js')});
  return page.locator('#ll-gender-game');
}

const requests = page => page.evaluate(() => window.genderGameTest.requests);
const sound = page => page.evaluate(() => window.genderGameTest.current?.source || null);
const panels = game => game.locator('[data-ll-gender-option]');
const round = game => game.locator('[data-ll-gender-round]');
const feedback = game => game.locator('[data-ll-gender-feedback]');
const radio = (game, index) => panels(game).nth(index).getByRole('radio');
const preview = (game, index) => panels(game).nth(index).locator('[data-ll-gender-preview]');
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

async function finishSound(page, expected, waitMs = 400) {
  expect(await page.evaluate(() => window.genderGameTest.finish())).toBe(expected);
  await page.clock.runFor(waitMs);
}

async function listenToChoices(page, game, {verifyPause = false} = {}) {
  const heard = [];
  for (let i = 0; i < 2; i++) {
    await expect(preview(game, i)).toHaveAttribute('aria-pressed', 'true');
    await expect(preview(game, 1 - i)).toHaveAttribute('aria-pressed', 'false');
    await expect(radio(game, 0)).toBeDisabled();
    await expect(radio(game, 1)).toBeDisabled();
    const source = await sound(page);
    expect(source).toBeTruthy();
    heard.push(source);
    if (i === 0 && verifyPause) {
      await finishSound(page, source, 0);
      await page.clock.runFor(500);
      expect(await sound(page)).toBeNull();
      await expect(radio(game, 0)).toBeDisabled();
      await expect(radio(game, 1)).toBeDisabled();
      await page.clock.runFor(50);
    } else {
      await finishSound(page, source, i === 0 ? 600 : 400);
    }
  }
  await expect(radio(game, 0)).toBeEnabled();
  await expect(radio(game, 1)).toBeEnabled();
  return heard;
}

async function choose(game, index) {
  await expect(radio(game, index)).toBeEnabled();
  await expect(radio(game, index)).toHaveAttribute('type', 'radio');
  await panels(game).nth(index).locator('label').click();
  await expect(radio(game, index)).toBeChecked();
}

async function finishFeedback(page, game, target, outcome) {
  const state = feedback(game);
  await expect(state).toBeVisible();
  await expect(state).toHaveAttribute('data-result', outcome);
  await expect(panels(game).locator('.ll-gender-game__gender-icon')).toHaveCount(2);
  for (const icon of await panels(game).locator('.ll-gender-game__gender-icon').all()) await expect(icon).toBeVisible();
  const genders = await panels(game).evaluateAll(nodes =>
    Object.fromEntries(nodes.map(node => [node.dataset.gender, getComputedStyle(node).backgroundColor]))
  );
  const [blueRed, , blueBlue] = genders.masculine.match(/\d+/g).map(Number);
  const [pinkRed, , pinkBlue] = genders.feminine.match(/\d+/g).map(Number);
  expect(blueBlue).toBeGreaterThan(blueRed);
  expect(pinkRed).toBeGreaterThan(pinkBlue);
  const correctPanel = game.locator('.ll-gender-game__option.is-correct');
  const check = game.locator('[data-ll-gender-correct-mark]');
  if (outcome === 'correct') {
    await expect(correctPanel).toHaveAttribute('data-gender', target.gender);
    await expect(correctPanel.locator('[data-ll-gender-correct-mark]')).toBeVisible();
    const {width, height, dx, dy} = await correctPanel.evaluate(panel => {
      const box = panel.querySelector('[data-ll-gender-correct-mark]').getBoundingClientRect();
      const card = panel.querySelector('label').getBoundingClientRect();
      return {width: box.width, height: box.height,
        dx: box.x + box.width / 2 - card.x - card.width / 2,
        dy: box.y + box.height / 2 - card.y - card.height / 2};
    });
    expect(Math.min(width, height)).toBeGreaterThanOrEqual(54);
    expect({x: Math.abs(dx), y: Math.abs(dy)}).toEqual({x: expect.closeTo(0, 0), y: expect.closeTo(0, 0)});
    const ink = await correctPanel.evaluate(node => getComputedStyle(node).color);
    await expect(check.locator('path').last()).toHaveCSS('stroke', ink);
    const [red, green, blue] = ink.match(/\d+/g).map(Number);
    if (target.gender === 'masculine') expect(blue).toBeGreaterThan(Math.max(red, green));
    else expect(red).toBeGreaterThan(Math.max(green, blue));
  } else {
    await expect(check).toHaveCount(0);
    const misses = game.locator('.ll-gender-game__option.is-missed .ll-gender-game__choice-result');
    const shownAnswer = game.locator('.ll-gender-game__option.is-correct .ll-gender-game__choice-result');
    await expect(misses.locator('svg')).toBeVisible();
    await expect(shownAnswer.locator('svg')).toBeVisible();
    const [red, green, blue] = await misses.evaluate(node => getComputedStyle(node).color.match(/\d+/g).map(Number));
    expect(red).toBeGreaterThan(Math.max(green, blue));
  }
  const replay = game.locator('[data-ll-gender-replay]');
  await expect(replay).toHaveAttribute('data-gender', target.gender);
  await expect(replay).toHaveCSS('background-color', genders[target.gender]);
  await expect(game.locator('[data-ll-gender-next]')).toHaveCount(0);
  expect(await sound(page)).toBe(feedbackSounds[outcome]);
  if (outcome === 'correct') await expect(game.locator('[data-ll-gender-confetti]')).toHaveCount(1);
  else await expect(game.locator('[data-ll-gender-confetti]')).toHaveCount(0);
  await finishSound(page, feedbackSounds[outcome]);
  expect(await sound(page)).toBe(target.sentence);
  await expect(state).toHaveAttribute('data-result', outcome);
  await finishSound(page, target.sentence, 1600);
}

async function launchFeedbackRecording(page, game) {
  const clue = await sound(page);
  const target = fixture.find(item => item.isolation === clue);
  await finishSound(page, clue);
  const choices = await listenToChoices(page, game);
  await choose(game, choices.indexOf(target.nounClip));
  await finishSound(page, feedbackSounds.correct);
  expect(await sound(page)).toBe(target.sentence);
  return target.sentence;
}

test('a daily agreement round retries a miss and replays the complete question', async ({page}) => {
  const game = await mount(page, {daily: true});
  const target = {
    wordId: 65, gender: 'masculine', frame: 'gender', agreementSampleEligible: true,
    image: site + '/media/tomato.svg', isolation: site + '/media/tomato.mp3',
    question: site + '/media/tomato-question.mp3', sentence: site + '/media/tomato-introduction.mp3',
  };
  const foil = {...target, wordId: 66, gender: 'feminine', isolation: site + '/media/cucumber.mp3'};
  const ho = site + '/media/ho.mp3';
  const ha = site + '/media/ha.mp3';
  const deck = {
    category: 'Sebzeler', targetWordIds: ['65'], items: [target, foil],
    agreementSamples: {masculine: {text: 'ho', url: ho}, feminine: {text: 'ha', url: ha}},
  };
  await expect(game).not.toBeVisible();
  expect(await page.evaluate(() => window.LLGenderGrammar.launch({items: []}))).toBe(false);
  expect(await page.evaluate(deck => {
    window.testScores = [];
    window.testCloses = 0;
    return window.LLGenderGrammar.launch(deck,
      (item, correct, attempt) => window.testScores.push({id: item.wordId, correct, attempt}),
      () => window.testCloses++);
  }, deck)).toBe(true);
  await expect(page).toHaveURL(homeUrl);
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'agreement');
  await expect(openingListen(game).locator('img')).toHaveAttribute('src', target.image);
  await expect(panels(game).first()).toBeHidden();
  await finishSound(page, target.isolation);
  await page.clock.pauseAt((await page.evaluate(() => Date.now())) + 100);
  const choices = await listenToChoices(page, game, {verifyPause: true});
  await page.clock.resume();
  expect(new Set(choices)).toEqual(new Set([ho, ha]));
  for (const text of ['ho', 'ha']) await expect(game.getByText(text, {exact: true})).toBeVisible();
  await choose(game, choices.indexOf(ha));
  await expect(game.locator('progress')).toHaveJSProperty('value', 0);
  await finishSound(page, feedbackSounds.incorrect);
  await finishSound(page, target.question, 900);
  await expect(game.locator('[data-ll-gender-results]')).toHaveCount(0);
  await finishSound(page, target.isolation);
  const retryChoices = await listenToChoices(page, game);
  await choose(game, retryChoices.indexOf(ho));
  await expect(game.locator('progress')).toHaveJSProperty('value', 1);
  await expect(game.locator('[data-ll-gender-correct-mark]')).toBeVisible();
  await finishSound(page, feedbackSounds.correct);
  await finishSound(page, target.question, 900);
  await expect(game.locator('[data-ll-gender-score]')).toHaveText('0 / 1');
  await expect(game.getByText(german.scoreFirstTry, {exact: true})).toBeVisible();
  await expect(game.locator('[data-ll-gender-start]')).toHaveCount(0);
  expect(await page.evaluate(() => window.testScores)).toEqual([
    {id: target.wordId, correct: false, attempt: 1},
    {id: target.wordId, correct: true, attempt: 2},
  ]);
  expect(await requests(page)).not.toContain(target.sentence);
  await page.keyboard.press('Escape');
  await expect(game).not.toBeVisible();
  expect(await page.evaluate(() => window.testCloses)).toBe(1);
  await expect(page).toHaveURL(homeUrl);
});

test('categories without agreement samples support text-only nouns and configured gender options', async ({page}) => {
  const game = await mount(page, {settings: {
    category: 'Tiere', wordLanguage: 'de',
    items: [{wordId: 45, gender: 'n', frame: 'gender', wordText: 'Kaninchen'}],
    genderOptions: [
      {key: 'm', role: 'masculine', label: 'Maskulinum'},
      {key: 'f', role: 'feminine', label: 'Femininum'},
      {key: 'n', role: 'neutral', label: 'Neutrum'},
    ],
  }});
  await expect(game).toBeVisible();
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'gender');
  await expect(game.getByText('Kaninchen', {exact: true})).toHaveAttribute('lang', 'de');
  await expect(game.getByRole('radio')).toHaveCount(3);
  await expect(game.locator('[data-ll-gender-preview]')).toHaveCount(0);
  expect(await sound(page)).toBeNull();
  const neuter = panels(game).filter({hasText: 'Neutrum'});
  await expect(neuter.getByRole('img', {name: 'Neutrum'})).toBeVisible();
  await neuter.locator('label').click();
  await expect(neuter).toHaveAttribute('data-gender', 'neutral');
  await expect(neuter.locator('[data-ll-gender-correct-mark]')).toBeVisible();
  await finishSound(page, feedbackSounds.correct, 900);
  await expect(game.locator('[data-ll-gender-score]')).toHaveText('1 / 1');
});

test('same-gender daily targets cycle through all three formats with an unscored foil', async ({page}) => {
  const game = await mount(page, {daily: true});
  const feminine = fixture[3];
  const sharedTail = site + '/media/shared-cloze-tail.mp3';
  const items = [81, 82, 83].map(wordId => ({
    ...feminine, wordId, image: site + '/media/' + wordId + '.svg',
    isolation: site + '/media/' + wordId + '-isolation.mp3',
    sentence: site + '/media/' + wordId + '-complete-question.mp3',
    agreementPromptIsolation: true, agreementClip: sharedTail,
  }));
  const foil = fixture[2];
  await page.evaluate(({items, foil}) => {
    window.testScores = [];
    window.LLGenderGrammar.launch({items: [...items, foil], targetWordIds: items.map(item => item.wordId)},
      (item, correct, attempt) => window.testScores.push([item.wordId, correct, attempt]));
  }, {items, foil});

  const kinds = ['sentence', 'picture', 'text'];
  for (const kind of kinds) {
    await expect(round(game)).toHaveAttribute('data-ll-gender-round', kind);
    const prompt = await sound(page);
    let model;
    if (kind === 'picture') {
      await finishSound(page, feminine.nounClip);
      const pictures = await panels(game).locator('img').evaluateAll(nodes => nodes.map(node => node.src));
      expect(pictures).toContain(foil.image);
      const target = items.find(item => pictures.includes(item.image));
      model = target.sentence;
      await choose(game, pictures.indexOf(target.image));
    } else {
      model = items.find(item => item.isolation === prompt).sentence;
      await finishSound(page, prompt);
      if (kind === 'text') await finishSound(page, sharedTail);
      const answers = await listenToChoices(page, game);
      const choice = kind === 'sentence' ? feminine.nounClip : feminine.agreementChoice;
      await choose(game, answers.indexOf(choice));
    }
    await finishSound(page, feedbackSounds.correct);
    await finishSound(page, model, 900);
  }
  const scores = await page.evaluate(() => window.testScores);
  expect(scores.map(([id]) => id).sort()).toEqual(items.map(item => item.wordId));
  expect(scores.every(([, correct, attempt]) => correct && attempt === 1)).toBe(true);
  await expect(game.locator('[data-ll-gender-score]')).toHaveText('3 / 3');
});

test('all rounds play their prompts and audio choices in order and advance after either result', async ({page}) => {
  const viewport = {width: 320, height: 660};
  await page.setViewportSize(viewport);
  const game = await mount(page);
  const visited = new Set();
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'sentence');
  const [firstClue] = await requests(page);
  const firstTarget = fixture.find(item => item.isolation === firstClue);
  expect(firstTarget).toBeDefined();
  visited.add(firstTarget);
  await expect(openingListen(game).locator('img')).toHaveAttribute('src', firstTarget.image);
  await expect(game.locator('img')).toHaveCount(1);
  await expect(game.locator('[data-ll-gender-start]')).toHaveCount(0);
  await expect(panels(game).first()).toBeHidden();
  await expect.poll(() => visibleText(game)).toEqual([]);
  await finishSound(page, firstTarget.isolation);
  const firstClips = await listenToChoices(page, game);
  const firstChoices = firstClips.map(clip => fixture.find(item => item.nounClip === clip));
  expect(firstChoices.map(item => item.frame)).toEqual([firstTarget.frame, firstTarget.frame]);
  expect(new Set(firstChoices.map(item => item.gender))).toEqual(new Set(['masculine', 'feminine']));
  for (const [index, item] of firstChoices.entries()) {
    await expect(panels(game).nth(index).locator('[data-ll-gender-blank]')).toBeVisible();
    await expect(panels(game).nth(index).getByText(item.nounMaskedText.replace('{blank} ', ''), {exact: true})).toBeVisible();
  }
  await expect(panels(game).locator('.ll-gender-game__gender-icon:visible')).toHaveCount(0);
  const wrongIndex = firstChoices.findIndex(item => item !== firstTarget);
  await choose(game, wrongIndex);
  await expect(panels(game).nth(wrongIndex)).toHaveClass(/\bis-missed\b/);
  await finishFeedback(page, game, firstTarget, 'incorrect');

  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'picture');
  const pictureClue = await sound(page);
  const pictureTarget = fixture.find(item => item.nounClip === pictureClue);
  expect(pictureTarget).toBeDefined();
  visited.add(pictureTarget);
  await expect(panels(game).first()).toBeHidden();
  await finishSound(page, pictureClue);
  await expect(panels(game).locator('img')).toHaveCount(2);
  await expect.poll(() => visibleText(game)).toEqual([]);
  expect(await sound(page)).toBeNull();
  const images = await panels(game).locator('img').evaluateAll(nodes => nodes.map(node => node.src));
  await choose(game, images.indexOf(pictureTarget.image));
  await expect(panels(game).nth(images.indexOf(pictureTarget.image))).toHaveClass(/\bis-correct\b/);
  await finishFeedback(page, game, pictureTarget, 'correct');

  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'text');
  const textClue = await sound(page);
  const textTarget = fixture.find(item => item.agreementClip === textClue);
  expect(textTarget).toBeDefined();
  visited.add(textTarget);
  await expect(game.locator('img')).toHaveCount(1);
  await expect(game.locator('img')).toHaveAttribute('src', textTarget.image);
  await expect(game.locator('[data-ll-gender-isolation]')).toHaveCount(0);
  await expect(game.locator('[data-ll-gender-clue]')).toBeVisible();
  await expect(panels(game).first()).toBeHidden();
  await finishSound(page, textClue);
  await page.clock.pauseAt((await page.evaluate(() => Date.now())) + 100);
  const textChoices = await listenToChoices(page, game, {verifyPause: true});
  await page.clock.resume();
  expect(new Set(textChoices)).toEqual(new Set([textTarget.agreementChoice, textTarget.alternateAgreementChoice]));
  await expect(game.getByText(textTarget.sentenceText, {exact: true})).toBeVisible();
  await expect(game.getByText(textTarget.alternateText, {exact: true})).toBeVisible();
  await choose(game, textChoices.indexOf(textTarget.agreementChoice));
  await finishFeedback(page, game, textTarget, 'correct');

  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'sentence');
  const lastClue = await sound(page);
  const lastTarget = fixture.find(item => item.isolation === lastClue);
  expect(lastTarget).toBeDefined();
  visited.add(lastTarget);
  expect(visited).toEqual(new Set(fixture));
  await finishSound(page, lastClue);
  const lastChoices = await listenToChoices(page, game);
  await choose(game, lastChoices.indexOf(lastTarget.nounClip));
  await finishFeedback(page, game, lastTarget, 'correct');
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'picture');
  await finishSound(page, firstTarget.nounClip);
  const retryImages = await panels(game).locator('img').evaluateAll(nodes => nodes.map(node => node.src));
  expect(retryImages).toContain(firstTarget.image);
  await choose(game, retryImages.indexOf(firstTarget.image));
  await finishFeedback(page, game, firstTarget, 'correct');
  const results = game.locator('[data-ll-gender-results]');
  await expect(results).toBeVisible();
  await expect(results.getByRole('heading', {name: german.goodJob})).toBeFocused();
  expect(await visibleText(results)).toContain(german.goodJob);
  await expect(results.getByText(category, {exact: true})).toBeVisible();
  await expect(results.getByText(german.scoreFirstTry, {exact: true})).toBeVisible();
  await expect(results.locator('[data-ll-gender-score]')).toHaveText(/^3\s*\/\s*4$/);
  const correctSegment = results.locator('.ll-gender-game__results-correct');
  const missedSegment = results.locator('.ll-gender-game__results-missed');
  const correct = await correctSegment.boundingBox();
  const missed = await missedSegment.boundingBox();
  expect(correct.width / (correct.width + missed.width)).toBeCloseTo(.75, 2);
  const [positiveRed, positiveGreen, positiveBlue] = await correctSegment.evaluate(node =>
    getComputedStyle(node).backgroundColor.match(/\d+/g).map(Number)
  );
  const [negativeRed, negativeGreen] = await missedSegment.evaluate(node =>
    getComputedStyle(node).backgroundColor.match(/\d+/g).map(Number)
  );
  expect(positiveBlue).toBeGreaterThan(Math.max(positiveRed, positiveGreen));
  expect(negativeRed).toBeGreaterThan(negativeGreen);
  const box = await results.boundingBox();
  expect(box.x).toBeGreaterThanOrEqual(0);
  expect(box.x + box.width).toBeLessThanOrEqual(viewport.width);
  expect(await game.evaluate(dialog => dialog.scrollWidth - dialog.clientWidth)).toBeLessThanOrEqual(1);
  await results.getByRole('button', {name: german.playAgain}).click();
  await expect(results).toBeHidden();
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'sentence');
  const replay = (await requests(page)).at(-1);
  expect(fixture.some(item => item.isolation === replay)).toBe(true);
});

test('replay starts a new score and results return to the original Games card', async ({page}) => {
  const game = await mount(page, {embedded: true});
  const launcher = page.locator('[data-ll-gender-launch]');
  await launcher.click();
  await expect(page).toHaveURL(gameUrl);
  const results = game.locator('[data-ll-gender-results]');

  async function firstTry(correct) {
    const kind = await round(game).getAttribute('data-ll-gender-round');
    const clue = await sound(page);
    const prompt = {sentence: 'isolation', picture: 'nounClip', text: 'agreementClip'};
    const target = fixture.find(item => item[prompt[kind]] === clue);
    expect(target).toBeDefined();
    await finishSound(page, clue);
    const choices = kind === 'picture'
      ? await panels(game).locator('img').evaluateAll(nodes => nodes.map(node => node.src))
      : await listenToChoices(page, game);
    const answer = {sentence: 'nounClip', picture: 'image', text: 'agreementChoice'};
    const correctIndex = choices.indexOf(target[answer[kind]]);
    expect(correctIndex).toBeGreaterThanOrEqual(0);

    await choose(game, correct ? correctIndex : 1 - correctIndex);
    const outcome = correct ? 'correct' : 'incorrect';
    await expect(feedback(game)).toHaveAttribute('data-result', outcome);
    await finishSound(page, feedbackSounds[outcome]);
    await finishSound(page, target.sentence, 1600);
  }

  for (const correct of [true, false, true, false, true, true]) await firstTry(correct);
  await expect(results.locator('[data-ll-gender-score]')).toHaveText(/^2\s*\/\s*4$/);
  await expect(results.getByRole('heading', {name: german.keepPracticingTitle})).toBeVisible();
  await results.getByRole('button', {name: german.playAgain}).click();
  await expect(results).toBeHidden();
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'sentence');

  for (const correct of [false, false, false, false, true, true, true, true]) await firstTry(correct);
  await expect(results.locator('[data-ll-gender-score]')).toHaveText(/^0\s*\/\s*4$/);
  await results.getByRole('button', {name: german.playAgain}).click();

  for (const correct of [true, true, true, true]) await firstTry(correct);
  await expect(results.locator('[data-ll-gender-score]')).toHaveText(/^4\s*\/\s*4$/);
  await expect(results.getByRole('heading', {name: german.perfect})).toBeVisible();
  await results.getByRole('link', {name: german.back}).click();
  await expect(page).toHaveURL(catalogueUrl);
  await expect(game).toBeHidden();
  await expect(launcher).toBeFocused();
});

test('the full-screen quiz has accessible radio choices and honors reduced motion', async ({page}) => {
  const viewport = {width: 320, height: 660};
  await page.setViewportSize(viewport);
  await page.emulateMedia({reducedMotion: 'reduce'});
  const game = await mount(page);
  await expect(page.locator('dialog:modal')).toHaveCount(1);
  await expect(game).toHaveAccessibleName(german.title);
  const firstClue = await sound(page);
  const target = fixture.find(item => item.isolation === firstClue);
  await finishSound(page, firstClue);
  const options = await listenToChoices(page, game);
  const gameBox = await game.boundingBox();
  expect(gameBox.x).toBeCloseTo(0, 0);
  expect(gameBox.y).toBeCloseTo(0, 0);
  expect(gameBox.width).toBeCloseTo(viewport.width, 0);
  expect(gameBox.height).toBeCloseTo(viewport.height, 0);
  for (const panel of await panels(game).all()) {
    const panelBox = await panel.boundingBox();
    expect(panelBox.x).toBeGreaterThanOrEqual(0);
    expect(panelBox.x + panelBox.width).toBeLessThanOrEqual(viewport.width + 1);
    for (const action of [panel.locator('[data-ll-gender-preview]'), panel.locator('label')]) {
      const box = await action.boundingBox();
      expect(box.width).toBeGreaterThanOrEqual(44);
      expect(box.height).toBeGreaterThanOrEqual(44);
    }
    const marker = await panel.getByRole('radio').boundingBox();
    const caption = await panel.locator('.ll-gender-game__line').boundingBox();
    expect(marker.width).toBeGreaterThanOrEqual(16);
    expect(marker.x + marker.width).toBeLessThan(caption.x);
    const markerMiddle = marker.y + marker.height / 2;
    expect(markerMiddle).toBeGreaterThanOrEqual(caption.y);
    expect(markerMiddle).toBeLessThanOrEqual(caption.y + caption.height);
  }
  const index = options.indexOf(target.nounClip);
  const choice = radio(game, index);
  await expect(choice).toHaveAccessibleName(german.choose + ' ' + (index + 1));
  await choice.focus();
  await page.keyboard.press('Space');
  await expect(feedback(game)).toHaveAttribute('data-result', 'correct');
  await expect(game.locator('[data-ll-gender-confetti]')).toHaveCount(0);
});

test('the full-screen quiz keeps its choices reachable when rotated to a short landscape viewport', async ({page}) => {
  await page.setViewportSize({width: 680, height: 320});
  const game = await mount(page);
  await expect(page.locator('dialog:modal')).toHaveCount(1);
  const bounds = await game.boundingBox();
  expect(bounds.width).toBeCloseTo(680, 0);
  expect(bounds.height).toBeCloseTo(320, 0);
  const firstClue = await sound(page);
  await finishSound(page, firstClue);
  const options = await listenToChoices(page, game);
  expect(await game.evaluate(dialog => dialog.scrollWidth - dialog.clientWidth)).toBeLessThanOrEqual(1);
  const item = fixture.find(candidate => candidate.isolation === firstClue);
  const index = options.indexOf(item.nounClip);
  await choose(game, index);
  await expect(feedback(game)).toHaveAttribute('data-result', 'correct');
});

test('a direct visit with autoplay blocked offers one prompt tap to unlock the normal sequence', async ({page}) => {
  const game = await mount(page, {firstError: 'NotAllowedError'});
  const [attemptedClip] = await requests(page);
  expect(attemptedClip).toBeTruthy();
  expect(await sound(page)).toBeNull();
  await expect(panels(game).first()).toBeHidden();
  const listen = openingListen(game);
  await expect(listen).toBeVisible();
  await expect.poll(() => visibleText(game)).toContain(german.listen);
  await listen.click();
  expect(await sound(page)).toBe(attemptedClip);
  await finishSound(page, attemptedClip);
  await listenToChoices(page, game);
  await expect.poll(() => visibleText(game)).not.toContain(german.listen);
});

test('a decode failure retries the same clip and does not strand the automatic queue', async ({page}) => {
  const game = await mount(page);
  const firstClue = await sound(page);
  await page.evaluate(() => { window.genderGameTest.nextError = 'NotSupportedError'; });
  await finishSound(page, firstClue);
  const failedClip = (await requests(page)).at(-1);
  expect(failedClip).toMatch(/-noun-bleep\.mp3$/);
  const retry = game.locator('[data-ll-gender-audio-retry]');
  await expect(retry).toBeVisible();
  await expect(retry.locator('svg')).toBeVisible();
  await expect(game.getByRole('status').filter({hasText: german.audioError})).toHaveCount(1);
  await retry.click();
  expect(await sound(page)).toBe(failedClip);
  await listenToChoices(page, game);
  await expect(retry).toBeHidden();
});

test('Games starts audio with the original tap and Back cancels queued playback', async ({page}) => {
  const game = await mount(page, {embedded: true});
  const catalogue = page.locator('[data-ll-gender-catalogue]');
  await expect(game).toBeHidden();
  expect(await requests(page)).toEqual([]);
  await catalogue.getByRole('link', {name: german.start}).click();
  await expect(page).toHaveURL(gameUrl);
  await expect(page.locator('dialog:modal')).toHaveCount(1);
  expect(await sound(page)).toMatch(/-isolation\.mp3$/);
  await finishSound(page, await sound(page));
  const priorRequests = await requests(page);
  await game.getByRole('link', {name: german.close}).click();
  await expect(page).toHaveURL(catalogueUrl);
  await expect(catalogue).toBeVisible();
  await expect(game).toBeHidden();
  await page.clock.runFor(2000);
  expect(await sound(page)).toBeNull();
  expect(await requests(page)).toEqual(priorRequests);
  await page.goForward();
  await expect(game).toBeVisible();
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'sentence');
  expect(await sound(page)).toMatch(/-isolation\.mp3$/);
});

test('selecting a category navigates to its dedicated game route', async ({page}) => {
  await mount(page, {embedded: true});
  await page.route(categoryUrl, route => route.fulfill({
    contentType: 'text/html',
    body: '<h1>Andere Kategorie</h1>',
  }));
  await page.getByRole('link', {name: 'Andere Kategorie'}).click();
  await expect(page).toHaveURL(categoryUrl);
  await expect(page.getByRole('heading', {name: 'Andere Kategorie'})).toBeVisible();
});

test('Escape closes the quiz and restores the Games scroll position and launch focus', async ({page}) => {
  await page.setViewportSize({width: 390, height: 660});
  const game = await mount(page, {embedded: true});
  const launcher = page.locator('[data-ll-gender-launch]');
  await launcher.scrollIntoViewIfNeeded();
  const previousScroll = await page.evaluate(() => window.scrollY);
  expect(previousScroll).toBeGreaterThan(100);
  await launcher.click();
  await expect(page).toHaveURL(gameUrl);
  await expect(page.locator('dialog:modal')).toHaveCount(1);
  expect(await sound(page)).toMatch(/-isolation\.mp3$/);
  await page.mouse.move(195, 210);
  await page.mouse.wheel(0, 440);
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  await page.keyboard.press('Escape');
  await expect(page).toHaveURL(catalogueUrl);
  await expect(game).toBeHidden();
  await expect(launcher).toBeFocused();
  expect(await page.evaluate(() => window.scrollY)).toBe(previousScroll);
  expect(await sound(page)).toBeNull();
});

test('hiding the tab suspends queued audio and the auto-advance timer', async ({page}) => {
  const game = await mount(page);
  const firstClue = await sound(page);
  const target = fixture.find(item => item.isolation === firstClue);
  await page.evaluate(() => window.genderGameTest.setHidden(true));
  expect(await sound(page)).toBeNull();
  await page.clock.runFor(12000);
  expect(await requests(page)).toEqual([firstClue]);
  await page.evaluate(() => window.genderGameTest.setHidden(false));
  expect(await sound(page)).toBe(firstClue);
  await finishSound(page, firstClue);
  const choices = await listenToChoices(page, game);
  await choose(game, choices.indexOf(target.nounClip));
  await finishSound(page, feedbackSounds.correct);
  await finishSound(page, target.sentence, 0);
  await page.evaluate(() => window.genderGameTest.setHidden(true));
  await page.clock.runFor(12000);
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'sentence');
  await page.evaluate(() => window.genderGameTest.setHidden(false));
  await page.clock.runFor(1600);
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'picture');
});

test('the native feedback recording finishes even when healthy playback exceeds the audio timeout', async ({page}) => {
  const game = await mount(page);
  const recording = await launchFeedbackRecording(page, game);

  // A slow start followed by advancing audio can outlast the initial deadline many times.
  for (const position of [0.1, 4.1, 8.1]) {
    await page.clock.runFor(4000);
    expect(await sound(page)).toBe(recording);
    await page.evaluate(seconds => window.genderGameTest.progressTo(seconds), position);
  }
  await expect(feedback(game)).toHaveAttribute('data-result', 'correct');
  await finishSound(page, recording, 1600);
  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'picture');
});

test('the native feedback recording can time out when media events report no progress', async ({page}) => {
  const game = await mount(page);
  await launchFeedbackRecording(page, game);
  await page.evaluate(() => window.genderGameTest.progressTo(0.1));

  // Redundant timeupdate events must not keep a stalled clip alive.
  await page.evaluate(() => {
    const state = window.genderGameTest;
    const {audio, source} = state.current;
    const timer = window.setInterval(() => {
      if (state.current?.source === source) audio.dispatchEvent(new Event('timeupdate'));
      else window.clearInterval(timer);
    }, 500);
  });
  await page.clock.runFor(16000);

  await expect(round(game)).toHaveAttribute('data-ll-gender-round', 'picture');
  expect((await requests(page)).at(-1)).toMatch(/-noun-bleep[.]mp3$/);
});
