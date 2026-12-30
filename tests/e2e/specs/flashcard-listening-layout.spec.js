const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const root = path.resolve(__dirname, '../../..');
const listeningIcon = fs.readFileSync(path.join(root, 'media/listening-symbol.svg'), 'utf8');

async function launchListen(frame, {ratio = 1, caption = '', preReader = false, childListening = false, manualAudio = false,
  completionEffects = false, wordsetPage = false, modeSwitches = false, preReaderPicture = false, rapid = false, audioFiles,
  promptType, optionType, word = {}} = {}) {
  const child = preReader || childListening;
  const bodyClasses = [
    child && 'll-tools-child-learning',
    preReader && 'll-tools-young-profile',
    wordsetPage && 'll-tools-wordset-page-context ll-tools-wordset-view-main'
  ].filter(Boolean).join(' ');
  await frame.setContent(`
    <!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
    <body class="${bodyClasses}">
    ${wordsetPage ? '<main data-ll-wordset-view="main" class="ll-wordset-page' + (child ? ' ll-wordset-page--child' : '') +
      '"' + (preReader ? ' data-ll-young-lessons' : '') + '></main>' : ''}
    <div id="ll-tools-flashcard-container"><div id="ll-tools-flashcard-popup" class="${preReader ? 'll-flashcard-pre-reader' : ''}">
      <div id="ll-tools-flashcard-quiz-popup">
        <div id="ll-tools-flashcard-header">
          <div id="ll-tools-learning-progress"></div>
          <div id="ll-tools-category-stack" class="ll-tools-category-stack">
            ${preReader ? '' : '<span id="ll-tools-category-display"></span>'}
          </div>
          <button id="ll-tools-close-flashcard">Close</button>
        </div>
        <div id="ll-tools-loading-animation" class="ll-tools-loading-animation" aria-hidden="true"></div>
        <div id="ll-tools-flashcard-content"><div id="ll-tools-flashcard"></div></div>
        <div id="quiz-results" style="display:none"><h2 id="quiz-results-title"></h2>
          ${modeSwitches ? ['learning', 'practice'].map(mode => '<button id="restart-' + mode + '-mode"></button>').join('') : ''}
          <button id="restart-listening-mode" class="quiz-button quiz-mode-button">
            <span class="button-icon" aria-hidden="true">${listeningIcon}</span>Listen
          </button>
        </div>
      </div>
    </div></div>
  `);
  await frame.addStyleTag({ path: path.join(root, 'css/language-learner-tools.css') });
  if (wordsetPage) {
    await frame.addStyleTag({ path: path.join(root, 'css/wordset-pages.css') });
  }
  for (const stylesheet of ['base', 'mode-listening', 'mode-learning']) {
    await frame.addStyleTag({ path: path.join(root, 'css/flashcard', stylesheet + '.css') });
  }
  await frame.addScriptTag({ path: require.resolve('jquery') });
  await frame.evaluate(({ ratio, caption, preReader, childListening, completionEffects, modeSwitches, preReaderPicture, rapid, audioFiles, promptType, optionType, word }) => {
    const category = 'People and their families';
    const image = '<svg xmlns="http://www.w3.org/2000/svg" width="' + Math.round(200 * ratio) + '" height="200"><rect width="100%" height="100%" fill="gold"/></svg>';
    const prompt = promptType || (caption && !preReader ? 'image' : 'audio');
    const option = optionType || (caption ? 'text_translation' : 'image');
    window.llToolsFlashcardsData = {
      wordset: 'test', wordsetIds: [7], runtimeMode: 'offline', preReader, childListening: preReader || childListening,
      listeningRapidMode: rapid,
      categories: [{id: 12, name: category, slug: 'family', listening_supported: true, prompt_type: prompt, option_type: option}],
      offlineCategoryData: { [category]: [{
        id: 11, title: 'Word', label: caption || 'Family', translation: caption || 'Family',
        wordset_ids: [7], image: preReader && !preReaderPicture ? '' : 'data:image/svg+xml,' + encodeURIComponent(image),
        audio: 'https://audio.test/test.mp3', audio_files: audioFiles, ...word
      }] }
    };
    if (modeSwitches) {
      window.llToolsFlashcardsData.offlineCategoryData[category] = ['gold', 'green', 'blue'].map((fill, index) => ({
        id: 11 + index, title: 'Word ' + index, label: 'Family ' + index, translation: 'Family ' + index,
        wordset_ids: [7], image: 'data:image/svg+xml,' + encodeURIComponent(image.replace('gold', fill)),
        audio: 'https://audio.test/test.mp3'
      }));
    }
    window.llToolsFlashcardsMessages = {
      listeningToggleAria: 'Pause or resume',
      listeningBackAria: 'Previous',
      listeningForwardAria: 'Next',
      listeningRapidAria: 'Rapid',
      listeningLoopAria: 'Loop',
      starWord: 'Star word'
    };
    window.llToolsStudyPrefs = {starMode: 'normal', starredWordIds: []};
    window.__listenConfetti = [];
    window.confetti = options => window.__listenConfetti.push(options);
    if (completionEffects) {
      window.completionSounds = [];
      window.LLToolsChildFeedback = {
        ageRange: '5-9',
        motionAllowed: () => !window.matchMedia('(prefers-reduced-motion: reduce)').matches,
        play: sound => window.completionSounds.push(sound)
      };
    }
    window.jQuery.fx.off = true;
  }, { ratio, caption, preReader, childListening, completionEffects, modeSwitches, preReaderPicture, rapid, audioFiles, promptType, optionType, word });
  for (const module of ['audio', 'loader', 'options', 'util', 'state', 'dom', 'effects', 'cards',
    'selection', 'results', 'audio-visualizer', 'modes/listening',
    ...(modeSwitches ? ['modes/learning', 'modes/practice'] : []), 'main']) {
    await frame.addScriptTag({ path: path.join(root, 'js/flashcard-widget', module + '.js') });
  }
  await frame.evaluate(manualAudio => {
    if (manualAudio) {
      // Control media events independently of the browser's installed audio codecs.
      let audio;
      window.__listenClips = [];
      window.listenActivities = [];
      window.LLFlashcards.ProgressTracker = {
        trackListeningActivity(entry) { window.listenActivities.push(entry); return 'saved'; }
      };
      window.FlashcardAudio.setTargetWordAudio = async (word, { audioUrl } = {}) => {
        if (!word) { audio = null; return; }
        audio = document.createElement('audio');
        audio.play = async () => audio.dispatchEvent(new Event('playing'));
        window.__listenClips.push(audioUrl);
      };
      window.FlashcardAudio.getCurrentTargetAudio = () => audio;
      window.FlashcardAudio.playAudio = async (_, options) => {
        if (manualAudio === 'blocked' && window.__listenClips.length === 1 && !options?.immediate) {
          window.LLFlashcards.Dom.requestSoundGate(audio);
          throw new DOMException('User interaction required', 'NotAllowedError');
        }
        audio.dispatchEvent(new Event('playing'));
      };
    }
    window.initFlashcardWidget(['People and their families'], 'listening');
  }, manualAudio);
  if (word.image !== undefined) {
    // Missing and failed picture fixtures wait for the text fallback in the test.
    await expect(frame.locator('.listening-placeholder')).toBeVisible();
  } else {
    await expect(frame.locator(preReader && !modeSwitches && !preReaderPicture ? '.ll-listening-picture-symbol' : '.listening-stack .quiz-image')).toBeVisible();
  }
}

async function measurePlayer(frame) {
  return frame.evaluate(() => {
    const rect = selector => document.querySelector(selector).getBoundingClientRect();
    const header = rect('#ll-tools-flashcard-header'), picture = rect('.listening-placeholder');
    const wave = rect('#ll-tools-listening-visualizer');
    const controls = document.querySelector('#ll-tools-listening-controls')?.getBoundingClientRect();
    const last = controls || wave;
    return {
      pictureSize: [picture.width, picture.height],
      centerOffset: Math.abs(picture.top + picture.height / 2 - innerHeight / 2) / innerHeight,
      scrollOverflows: ['#ll-tools-flashcard-content', '#ll-tools-flashcard'].map(selector => {
        const el = document.querySelector(selector);
        return el.scrollHeight - el.clientHeight;
      }),
      fits: picture.width > 0 && picture.height > 0 && header.bottom <= picture.top + 1
        && picture.bottom <= wave.top + 1 && (!controls || wave.bottom <= controls.top + 1)
        && last.left >= 0 && last.right <= innerWidth + 1 && last.bottom <= innerHeight + 1
    };
  });
}

test.beforeEach(async ({ page }) => {
  await page.route('https://listen.test/**', route => route.fulfill({contentType: 'text/html', body: '<!doctype html>'}));
  await page.goto('https://listen.test/');
  await page.route('https://audio.test/**', route => route.fulfill({
    path: path.join(root, 'media/right-answer.mp3'), contentType: 'audio/mpeg',
    headers: { 'Access-Control-Allow-Origin': '*' }
  }));
});

for (const [profile, flags, pageColor, listenColor] of [
  ['ages 0–4', { preReader: true }, 'rgb(247, 227, 163)', 'rgb(255, 226, 198)'],
  ['ages 5–9', { childListening: true }, 'rgb(215, 237, 255)', 'rgb(215, 237, 255)'],
  ['ages 10+ and adults', {}, 'rgb(248, 245, 238)', 'rgb(248, 245, 238)']
]) {
  test('wordset and quiz use the expected colors for ' + profile, async ({ page }) => {
    const modeSwitches = !flags.childListening;
    await launchListen(page.mainFrame(), { wordsetPage: true, modeSwitches, ...flags });
    const popup = page.locator('#ll-tools-flashcard-quiz-popup');
    await expect(page.locator('body')).toHaveCSS('background-color', pageColor);
    await expect(page.locator('.ll-wordset-page')).toHaveCSS('background-color', pageColor);
    await expect(popup).toHaveCSS('background-color', listenColor);
    if (modeSwitches) {
      const practiceColor = flags.preReader ? 'rgb(216, 232, 255)' : pageColor;
      for (const [mode, color] of [['learning', 'rgb(236, 239, 243)'], ['practice', practiceColor], ['listening', listenColor]]) {
        // Dispatch the bound restart action without waiting for a full quiz to end.
        await page.locator('#restart-' + mode + '-mode').evaluate(button => button.click());
        await expect(popup).toHaveAttribute('data-ll-active-quiz-mode', mode);
        await expect(popup).toHaveCSS('background-color', color);
      }
      await page.locator('#ll-tools-close-flashcard').click();
      await expect(page.locator('#ll-tools-flashcard-popup')).toBeHidden();
      await expect(popup).not.toHaveAttribute('data-ll-active-quiz-mode');
      await expect(page.locator('body')).toHaveCSS('background-color', pageColor);
    }
  });
}

test('Listen results match the headphone colors to the pre-reader button and preserve gold for adults', async ({ page }) => {
  for (const [preReader, ink, pad] of [
    [true, 'rgb(154, 52, 18)', 'rgb(243, 160, 85)'],
    [false, 'rgb(138, 86, 0)', 'rgb(231, 185, 82)']
  ]) {
    await launchListen(page.mainFrame(), { preReader, manualAudio: true });
    if (preReader) {
      for (const index of [1, 2, 3]) {
        await expect.poll(() => page.evaluate(() => window.__listenClips.length)).toBe(index);
        await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
      }
    } else {
      await page.getByRole('button', {name: 'Next'}).click();
    }
    const button = page.locator('#restart-listening-mode');
    await expect(button).toBeVisible();
    await expect(button).toHaveCSS('background-color', preReader ? 'rgb(255, 226, 198)' : 'rgb(255, 255, 255)');
    const paths = button.locator('svg path');
    await expect(paths.nth(0)).toHaveCSS('fill', ink);
    await expect(paths.nth(1)).toHaveCSS('fill', ink);
    await expect(paths.nth(2)).toHaveCSS('fill', pad);

    await page.emulateMedia({ forcedColors: 'active' });
    if (await page.evaluate(() => matchMedia('(forced-colors: active)').matches)) {
      const systemColor = await button.locator('svg').evaluate(svg => getComputedStyle(svg).color);
      await expect(paths.nth(0)).toHaveCSS('fill', systemColor);
      await expect(paths.nth(1)).toHaveCSS('fill', systemColor);
      await expect(paths.nth(2)).toHaveCSS('fill', systemColor);
    }
    await page.emulateMedia({ forcedColors: 'none' });
    await page.reload();
  }
});

test('quiz progress and loading rings match the close button border', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await launchListen(page.mainFrame(), { preReader: true, modeSwitches: true, manualAudio: true });

  const popup = page.locator('#ll-tools-flashcard-quiz-popup');
  const progress = popup.locator('.learning-progress-bar');
  const close = popup.locator('#ll-tools-close-flashcard');
  const loader = page.locator('body > #ll-tools-loading-animation');
  const white = 'rgb(255, 255, 255)';
  await expect(page.locator('.listening-placeholder')).toHaveCSS('background-color', white);
  await expect(page.locator('.listening-overlay')).toHaveCSS('background-color', white);
  await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);

  for (const [mode, accent] of [
    ['listening', 'rgb(154, 52, 18)'],
    ['learning', 'rgb(71, 85, 105)'],
    ['practice', 'rgb(29, 77, 153)']
  ]) {
    if (mode !== 'listening') {
      await page.locator('#restart-' + mode + '-mode').evaluate(button => button.click());
    }
    await expect(popup).toHaveAttribute('data-ll-active-quiz-mode', mode);
    await expect(progress).toHaveCSS('box-sizing', 'border-box');
    await expect(progress).toHaveCSS('background-color', white);
    await expect(progress).toHaveCSS('border-top-width', '1px');
    const closeBorder = await close.evaluate(button => {
      const style = getComputedStyle(button);
      return { shorthand: style.border, width: style.borderTopWidth, style: style.borderTopStyle, color: style.borderTopColor };
    });
    await expect(progress).toHaveCSS('border', closeBorder.shorthand);

    await page.evaluate(() => window.LLFlashcards.Dom.showLoading());
    await expect(loader).toBeVisible();
    await expect(loader).toHaveCSS('background-color', white);
    await expect(loader).toHaveCSS('border', closeBorder.shorthand);
    const innerBorder = await loader.evaluate(el => {
      const style = getComputedStyle(el, '::after');
      return { content: style.content, border: style.border, inset: style.top, radius: style.borderRadius };
    });
    expect(innerBorder).toEqual({ content: '""', border: closeBorder.shorthand, inset: '6px', radius: '50%' });
    expect(await loader.evaluate(el => getComputedStyle(el, '::before').backgroundImage)).toContain(accent);
    await page.evaluate(() => window.LLFlashcards.Dom.hideLoadingImmediately());

    const roundRing = await popup.locator('#ll-tools-flashcard-content').evaluate(el => {
      el.classList.add('ll-round-loading');
      const style = getComputedStyle(el, '::after');
      const ring = {
        accent: style.borderTopColor, track: style.borderRightColor,
        width: style.outlineWidth, style: style.outlineStyle, color: style.outlineColor
      };
      el.classList.remove('ll-round-loading');
      return ring;
    });
    expect(roundRing).toEqual({ accent, track: white, width: closeBorder.width, style: closeBorder.style, color: closeBorder.color });
  }
});

test('a standalone quiz applies its background only to the quiz', async ({ page }) => {
  await launchListen(page.mainFrame(), { childListening: true });
  await expect(page.locator('body')).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
  await expect(page.locator('#ll-tools-flashcard-quiz-popup')).toHaveCSS('background-color', 'rgb(215, 237, 255)');
});

test('Listen reserves room for the waveform and playback controls through phone rotation', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 });
  await launchListen(page.mainFrame());
  const pause = page.locator('#ll-listen-toggle');
  await pause.click();
  await expect(pause).toHaveAttribute('data-state', 'paused');
  for (const [width, height] of [[1280, 720], [1051, 846], [390, 844], [844, 390], [320, 568]]) {
    await page.setViewportSize({ width, height });
    await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
    const [w, h] = (await measurePlayer(page)).pictureSize;
    expect(Math.abs(w - h)).toBeLessThan(2);
    expect(w).toBeGreaterThan(width === 844 ? 100 : 250);
  }
});

for (const playback of ['rapid', 'standard', 'child']) {
  test('Listen keeps one full picture for an audio-to-translation word in ' + playback + ' playback', async ({ page }) => {
    await page.setViewportSize({ width: 384, height: 731 });
    await page.clock.install();
    await launchListen(page.mainFrame(), {
      caption: 'Yoğurt mayası', promptType: 'audio', manualAudio: true,
      rapid: playback === 'rapid', childListening: playback === 'child'
    });
    const frame = page.locator('.listening-placeholder');
    await expect.poll(() => page.evaluate(() => window.__listenClips.length)).toBe(1);
    if (playback !== 'rapid') {
      await expect(frame.locator('.listening-overlay')).toBeVisible();
      await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
      if (playback === 'standard') {
        await expect(page.locator('.ll-tools-listening-countdown')).toBeVisible();
        await page.clock.runFor(3000);
      }
    }
    await expect(frame).toHaveClass(/listening-final/);
    await expect(page.locator('.listening-stack .quiz-text, .listening-text, .listening-visualizer-text')).toHaveCount(0, {timeout: 1000});
    await expect(frame.locator('.quiz-image')).toBeVisible();
    expect(await frame.evaluate(el => {
      const card = el.getBoundingClientRect(), picture = el.querySelector('img').getBoundingClientRect();
      return Math.abs(picture.left - card.left) < 1 && Math.abs(picture.right - card.right) < 1 && el.scrollWidth === el.clientWidth;
    })).toBe(true);
    expect((await measurePlayer(page)).fits).toBe(true);
  });
}

for (const [reason, pictureUrl] of [['missing', ''], ['broken', 'data:image/png,invalid']]) {
  test('Listen shows the translation once when an audio word has a ' + reason + ' picture', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 568 });
    await launchListen(page.mainFrame(), { caption: 'Yoğurt mayası', promptType: 'audio', manualAudio: true, rapid: true, word: { image: pictureUrl } });
    await expect(page.locator('.listening-final .quiz-text')).toHaveText('Yoğurt mayası');
    await expect(page.locator('.listening-stack .quiz-image, .listening-text, .listening-visualizer-text')).toHaveCount(0);
    await expect(page.locator('.listening-final')).toHaveClass(/text-based/);
    expect(await page.locator('.listening-final').evaluate(el => el.scrollWidth - el.clientWidth)).toBe(0);
    expect((await measurePlayer(page)).fits).toBe(true);
  });
}

test('Listen keeps explicit picture prompts and their spoken text answers in separate rows', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 640 });
  await launchListen(page.mainFrame(), { caption: 'Yoğurt mayası', optionType: 'text_audio', manualAudio: true, rapid: true });
  await expect(page.locator('.listening-final .quiz-text')).toHaveCount(0, { timeout: 1000 });
  const label = page.locator('.listening-text');
  await expect(label).toHaveText('Yoğurt mayası');
  await expect(label).toHaveCSS('opacity', '1');
  const picture = await page.locator('.listening-final img').boundingBox();
  const text = await label.boundingBox();
  expect(text.y).toBeGreaterThanOrEqual(picture.y + picture.height);
  expect((await measurePlayer(page)).fits).toBe(true);
});

test('Listen waits for the countdown before showing a prompt card answer under its picture', async ({ page }) => {
  await page.clock.install();
  await launchListen(page.mainFrame(), {
    caption: 'Family', optionType: 'text_audio', manualAudio: true,
    word: { is_prompt_card: true, prompt_card_id: 11, prompt_audio: 'https://audio.test/prompt.mp3' }
  });
  const label = page.locator('.listening-text');
  await expect.poll(() => page.evaluate(() => window.__listenClips)).toEqual(['https://audio.test/prompt.mp3']);
  await expect(label).toHaveCSS('opacity', '0');
  await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
  await expect(page.locator('.ll-tools-listening-countdown')).toBeVisible();
  await expect(label).toHaveCSS('opacity', '0');
  await page.clock.runFor(3100);
  await expect(label).toHaveCSS('opacity', '1');
  await expect(page.locator('.listening-final img')).toBeVisible();
  expect(await page.evaluate(() => window.__listenClips)).toEqual(['https://audio.test/prompt.mp3', 'https://audio.test/test.mp3']);
});

test('pre-reader Listen reveals spoken quantities without a countdown', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 720 });
  await launchListen(page.mainFrame(), { caption: '8', preReader: true });
  await expect(page.locator('.ll-listening-picture-symbol--count span')).toHaveCount(8);
  await expect(page.locator('.listening-overlay--fading')).toHaveCount(1);
  await expect(page.locator('.ll-tools-listening-countdown, .listening-placeholder .quiz-text, .ll-quiz-star-btn')).toHaveCount(0);
  await expect(page.locator('#ll-tools-listening-controls')).toHaveCount(0);
  await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
});

test('pre-reader Listen centers a picture without playback controls across screen sizes', async ({ page }) => {
  await launchListen(page.mainFrame(), { preReader: true, preReaderPicture: true, manualAudio: true });
  const popup = page.locator('#ll-tools-flashcard-quiz-popup');
  await expect(popup.locator('#ll-tools-listening-controls')).toHaveCount(0);
  await expect(popup.locator('#ll-tools-close-flashcard')).toBeVisible();
  for (const [width, height] of [[1280, 720], [390, 844], [844, 390]]) {
    await page.setViewportSize({ width, height });
    await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
    const { centerOffset, scrollOverflows } = await measurePlayer(page);
    if (height >= 720) expect(centerOffset).toBeLessThan(.07);
    expect(scrollOverflows).toEqual([0, 0]);
  }
});

test('ages 5–9 can pause and navigate but cannot enable fast or repeat in Listen', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await launchListen(page.mainFrame(), { childListening: true, modeSwitches: true, manualAudio: true });
  const controls = page.locator('#ll-tools-listening-controls');
  await expect(controls.locator('.ll-listen-btn')).toHaveCount(3);
  await expect(page.locator('#ll-listen-rapid, #ll-listen-loop')).toHaveCount(0);
  const pause = controls.getByRole('button', { name: 'Pause or resume' });
  const back = controls.getByRole('button', { name: 'Previous' });
  const next = controls.getByRole('button', { name: 'Next' });
  await expect(back).toBeDisabled();
  await pause.click();
  await expect(pause).toHaveAttribute('data-state', 'paused');
  await pause.click();
  await expect(pause).toHaveAttribute('data-state', 'playing');
  await next.click();
  await expect(back).toBeEnabled();
  await back.click();
  await expect(back).toBeDisabled();
});

for (const [profile, flags] of [
  ['ages 0–4', { preReader: true }],
  ['ages 5–9', { childListening: '1' }],
  ['ages 10+ and adults', {}]
]) {
  test('Listen spaces successive recordings for ' + profile, async ({ page }) => {
    const child = flags.preReader || flags.childListening;
    const recordings = ['https://audio.test/test.mp3', 'https://audio.test/introduction.mp3'];
    const audioFiles = [
      { url: recordings[0], recording_type: 'isolation' },
      { url: recordings[1], recording_type: 'introduction' }
    ];
    await page.clock.install();
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await launchListen(page.mainFrame(), { manualAudio: true, rapid: !!child, audioFiles, ...flags });

    const overlay = page.locator('.listening-overlay--fading');
    const countdown = page.locator('.ll-tools-listening-countdown');
    const clips = () => page.evaluate(() => window.__listenClips);
    const endClip = () => page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
    await expect.poll(clips).toEqual(recordings.slice(0, 1));
    await expect(overlay).toHaveCount(0);
    await page.clock.pauseAt((await page.evaluate(() => Date.now())) + 100);
    await endClip();

    if (child) {
      await expect(overlay).toHaveCSS('animation-name', 'll-listening-child-reveal');
      await expect(countdown).toHaveCount(0);
      await page.clock.runFor(699);
      expect(await clips()).toEqual(recordings.slice(0, 1));
      await page.clock.runFor(1);
    } else {
      await expect(countdown).toBeVisible();
      await page.clock.runFor(2900);
      await expect(countdown).toHaveCount(0);
    }
    expect(await clips()).toEqual(recordings);

    await endClip();
    await page.clock.runFor(699);
    expect(await clips()).toEqual(recordings);
    await page.clock.runFor(1);
    expect(await clips()).toEqual([...recordings, recordings[0]]);
  });
}

test('pausing or closing child Listen cancels the recording gap timer', async ({ page }) => {
  await page.clock.install();
  await launchListen(page.mainFrame(), { childListening: true, manualAudio: true });

  const pause = page.getByRole('button', { name: 'Pause or resume' });
  const clipCount = () => page.evaluate(() => window.__listenClips.length);
  const endClip = () => page.evaluate(() => {
    const clip = window.FlashcardAudio.getCurrentTargetAudio();
    Object.defineProperty(clip, 'ended', { value: true });
    clip.dispatchEvent(new Event('ended'));
  });
  await expect.poll(clipCount).toBe(1);
  await page.clock.pauseAt((await page.evaluate(() => Date.now())) + 100);
  await endClip();
  await page.clock.runFor(300);
  expect(await clipCount()).toBe(1);

  await pause.evaluate(button => button.click());
  await expect(pause).toHaveAttribute('data-state', 'paused');
  await page.clock.runFor(1000);
  expect(await clipCount()).toBe(1);

  await pause.evaluate(button => button.click());
  await expect(pause).toHaveAttribute('data-state', 'playing');
  await page.clock.runFor(1000);
  expect(await clipCount()).toBe(2);

  await endClip();
  await page.locator('#ll-tools-close-flashcard').evaluate(button => button.click());
  await expect(page.locator('#ll-tools-flashcard-popup')).toBeHidden();
  await page.clock.runFor(1000);
  expect(await clipCount()).toBe(2);
});

test('browser Back leaves pre-reader Listen open while its Close button still works', async ({ page }) => {
  await launchListen(page.mainFrame(), { preReader: true, manualAudio: true });
  const popup = page.locator('#ll-tools-flashcard-quiz-popup');
  const guardEntry = () => page.evaluate(() => window.history.state?.llFlashcardPopupGuard);
  const firstEntry = await guardEntry();
  expect(firstEntry).toBeGreaterThan(0);

  const prompts = [];
  page.on('dialog', async dialog => {
    prompts.push(dialog.message());
    await dialog.accept();
  });
  await page.evaluate(() => window.history.back());
  await expect.poll(guardEntry).toBeGreaterThan(firstEntry);
  await expect(popup).toBeVisible();
  expect(prompts).toEqual([]);

  await popup.locator('#ll-tools-close-flashcard').click();
  await expect(popup).toBeHidden();
  await expect.poll(guardEntry).toBeUndefined();
});

test('pre-reader Listen waits for the sound gate to replay the first recording', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await launchListen(page.mainFrame(), { preReader: true, manualAudio: 'blocked' });
  const enableSound = page.locator('#ll-tools-autoplay-overlay .ll-tools-autoplay-button');
  const overlay = page.locator('.listening-overlay--fading');
  await expect(enableSound).toBeVisible();
  await expect(overlay).toHaveCount(0);
  expect(await page.evaluate(() => window.__listenClips)).toHaveLength(1);
  await enableSound.click({ timeout: 3000 });
  await expect(enableSound).toBeHidden();
  await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
  await expect(overlay).toHaveCount(1);
});

test('Listen awards one activity point after a whole word, including when paused, looped or relaunched', async ({ page }) => {
  await launchListen(page.mainFrame(), {manualAudio: true});
  const clips = () => page.evaluate(() => window.__listenClips.length);
  const points = () => page.evaluate(() => window.listenActivities);
  const finishClip = async number => {
    await expect.poll(clips).toBe(number);
    await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
  };
  const credit = {categoryName: 'People and their families', wordsetId: 7};
  await page.getByRole('button', {name: 'Loop'}).click();
  await finishClip(1);
  await expect.poll(clips).toBe(2);
  const pause = page.getByRole('button', {name: 'Pause or resume'});
  await pause.click();
  expect(await points()).toEqual([]);
  await pause.click();
  await finishClip(2);
  expect(await points()).toEqual([]);
  await finishClip(3);
  expect(await points()).toEqual([credit]);
  for (const index of [4, 5, 6]) await finishClip(index);
  expect(await points()).toEqual([credit]);
  await page.locator('#ll-tools-close-flashcard').click();
  await expect(page.locator('#ll-tools-flashcard-popup')).toBeHidden();
  await page.evaluate(() => {
    window.jQuery('#ll-tools-flashcard-popup, #ll-tools-flashcard-quiz-popup').show();
    return window.initFlashcardWidget(['People and their families'], 'listening');
  });
  for (const index of [7, 8]) await finishClip(index);
  // An immediate reopen still plays the first clip before the countdown.
  // Two clips are insufficient for another whole-word activity credit.
  expect(await points()).toEqual([credit]);
  await finishClip(9);
  await expect.poll(points).toEqual([credit, credit]);
});

test('Listen gives no activity point for an errored clip, a skipped word, or late media after closing', async ({ page }) => {
  await launchListen(page.mainFrame(), {manualAudio: true});
  const clips = () => page.evaluate(() => window.__listenClips.length);
  const emit = type => page.evaluate(type => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event(type)), type);
  await page.getByRole('button', {name: 'Loop'}).click();
  await expect.poll(clips).toBe(1);
  await emit('error');
  await expect.poll(clips).toBe(2);
  await emit('ended');
  await expect.poll(clips).toBe(3);
  await emit('ended');
  await expect.poll(clips).toBe(4);
  expect(await page.evaluate(() => window.listenActivities)).toEqual([]);
  const skipped = await page.evaluateHandle(() => window.FlashcardAudio.getCurrentTargetAudio());
  await page.getByRole('button', {name: 'Next'}).click();
  await expect.poll(clips).toBe(5);
  await skipped.evaluate(el => el.dispatchEvent(new Event('ended')));
  const closed = await page.evaluateHandle(() => window.FlashcardAudio.getCurrentTargetAudio());
  await page.locator('#ll-tools-close-flashcard').click();
  await closed.evaluate(el => el.dispatchEvent(new Event('ended')));
  expect(await page.evaluate(() => window.listenActivities)).toEqual([]);
});

test('child Listen celebrates once the last word finishes, and an early skip is silent', async ({ page }) => {
  await launchListen(page.mainFrame(), {childListening: true, manualAudio: true, completionEffects: true});
  const sounds = () => page.evaluate(() => window.completionSounds);
  const mark = page.locator('#quiz-results .ll-learning-checkmark');
  await page.getByRole('button', {name: 'Next'}).click();
  await expect(mark).toBeVisible();
  await expect(mark).not.toHaveClass(/--celebrate/);
  expect(await sounds()).toEqual([]);

  await page.locator('#ll-tools-close-flashcard').click();
  await expect(page.locator('#ll-tools-flashcard-popup')).toBeHidden();
  await page.evaluate(() => {
    window.__listenClips = [];
    window.jQuery('#ll-tools-flashcard-popup, #ll-tools-flashcard-quiz-popup').show();
    return window.initFlashcardWidget(['People and their families'], 'listening');
  });
  for (const index of [1, 2, 3]) {
    await expect.poll(() => page.evaluate(() => window.__listenClips.length)).toBe(index);
    expect(await sounds()).toEqual([]);
    await page.evaluate(() => window.FlashcardAudio.getCurrentTargetAudio().dispatchEvent(new Event('ended')));
  }
  await expect(mark).toHaveClass(/--celebrate/);
  await expect.poll(sounds).toEqual(['quizComplete']);
  expect(await page.evaluate(() => window.listenActivities)).toHaveLength(1);
});

test('a child Listen tap celebrates once, while playback controls and rapid taps do not repeat it', async ({ page, hasTouch }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await launchListen(page.mainFrame(), { childListening: true });
  await page.locator('#ll-listen-toggle').click();
  await expect(page.locator('#ll-listen-toggle')).toHaveAttribute('data-state', 'paused');
  const confetti = () => page.evaluate(() => window.__listenConfetti);
  expect(await confetti()).toHaveLength(0);

  const picture = page.locator('.listening-placeholder');
  if (hasTouch) {
    await picture.tap();
  } else {
    await picture.click();
  }
  expect(await confetti()).toEqual([expect.objectContaining({ particleCount: 24 })]);
  await picture.evaluate(el => {
    for (let i = 0; i < 8; i += 1) el.click();
  });
  expect(await confetti()).toHaveLength(1);
  await expect(page.locator('#ll-listen-toggle')).toHaveAttribute('data-state', 'paused');
});

test('child Listen skips motion for a picture without audio when reduced motion is enabled', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await launchListen(page.mainFrame(), { caption: 'Family', childListening: true });
  const overlay = page.locator('.listening-overlay--fading');
  await expect(overlay).toHaveCSS('opacity', '0', { timeout: 1500 });
  await expect(overlay).toHaveCSS('animation-name', 'none');
  await page.locator('.listening-placeholder').click();
  expect(await page.evaluate(() => window.__listenConfetti)).toHaveLength(0);
  await expect(page.locator('.listening-visualizer-text')).toHaveText('Family');
});

test('the animated countdown fits without creating a Listen scrollbar', async ({ page, isMobile }) => {
  await page.setViewportSize({ width: 390, height: 744 });
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await launchListen(page.mainFrame());
  // Wordset and standalone quiz pages both use this popup shell.
  await page.evaluate(() => document.body.classList.add('ll-qpg-popup-active'));
  const digit = page.locator('#ll-tools-listening-visualizer .ll-tools-listening-countdown .digit');
  await expect(digit).toBeVisible({ timeout: 12000 });
  await page.locator('#ll-listen-toggle').click();
  await expect(page.locator('#ll-listen-toggle')).toHaveAttribute('data-state', 'paused');
  await digit.evaluate(el => {
    const animation = el.getAnimations()[0];
    animation.pause();
    animation.currentTime = 240; // the peak of the 600ms digit pop
  });

  for (const [width, height] of [[390, 744], [844, 390]]) {
    await page.setViewportSize({ width, height });
    await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
    expect((await measurePlayer(page)).scrollOverflows).toEqual([0, 0]);
    const digitFits = await digit.evaluate(el => {
      const wave = el.closest('#ll-tools-listening-visualizer').getBoundingClientRect();
      const animated = el.getBoundingClientRect();
      return animated.top >= wave.top - 1 && animated.bottom <= wave.bottom + 1;
    });
    expect(digitFits).toBe(true);
  }

  await page.setViewportSize({ width: 390, height: 190 });
  const stack = page.locator('#ll-tools-flashcard');
  await expect.poll(async () => (await measurePlayer(page)).scrollOverflows[1]).toBeGreaterThan(0);
  if (isMobile) {
    await stack.evaluate(el => el.scrollBy(0, 40));
  } else {
    const stackBounds = await stack.boundingBox();
    await page.mouse.move(stackBounds.x + stackBounds.width / 2, stackBounds.y + stackBounds.height / 2);
    await page.mouse.wheel(0, 40);
  }
  await expect.poll(() => stack.evaluate(el => el.scrollTop)).toBeGreaterThan(0);
  await expect(page.locator('#ll-listen-forward')).toBeInViewport();
});

test('wide Listen pictures retain their proportions inside an embedded quiz', async ({ page }) => {
  await page.setContent('<iframe style="width:960px;height:650px"></iframe>');
  const frame = await page.locator('iframe').elementHandle().then(el => el.contentFrame());
  await launchListen(frame, { ratio: 2.5 });
  await expect.poll(async () => {
    const { fits, pictureSize: [w, h] } = await measurePlayer(frame);
    return fits && w >= 500 ? w / h : 0;
  }).toBeCloseTo(2.5, 1);
});

test('a tall Listen picture leaves room when its answer wraps in the waveform row', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 600 });
  const caption = 'The people who came to visit my family yesterday afternoon';
  await launchListen(page.mainFrame(), { ratio: 0.55, caption });
  await expect(page.locator('.listening-visualizer-text')).toHaveText(caption, {timeout: 12000});
  await expect.poll(async () => (await measurePlayer(page)).fits).toBe(true);
  const [w, h] = (await measurePlayer(page)).pictureSize;
  expect(w / h).toBeCloseTo(0.55, 1);
  expect((await measurePlayer(page)).scrollOverflows).toEqual([0, 0]);
  expect(await page.locator('.listening-visualizer-text').evaluate(e => e.offsetHeight)).toBeGreaterThan(64);
});


test('Listen playback icons share the same outline and the star matches their button size', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await launchListen(page.mainFrame());
  const controls = page.locator('#ll-tools-listening-controls');
  const icons = controls.locator('.ll-listen-btn .ll-listen-icon');
  await expect(icons).toHaveCount(5);
  for (const icon of await icons.all()) {
    await expect(icon).toHaveAttribute('viewBox', '0 0 24 24');
    await expect(icon).toHaveAttribute('aria-hidden', 'true');
    await expect(icon).toHaveCSS('stroke-width', '2px');
    await expect(icon).toHaveCSS('stroke-linejoin', 'round');
    await expect(icon).toHaveCSS('fill', 'none');
    await expect(icon).toHaveCSS('width', '26px');
  }
  const toggle = controls.getByRole('button', { name: 'Pause or resume' });
  const playingPath = await toggle.locator('path').getAttribute('d');
  await toggle.click();
  await expect(toggle).toHaveAttribute('data-state', 'paused');
  await expect(toggle.locator('path')).not.toHaveAttribute('d', playingPath);

  const loop = controls.getByRole('button', { name: 'Loop' });
  await expect(loop).toHaveAttribute('aria-pressed', 'false');
  await loop.click();
  await expect(loop).toHaveAttribute('aria-pressed', 'true');
  await expect(loop.locator('svg')).toHaveCSS('stroke', 'rgb(29, 77, 153)');

  const star = controls.getByRole('button', { name: 'Star word' });
  await expect(star).toHaveCSS('width', '42px');
  await expect(star).toHaveCSS('height', '42px');
  await expect(star).toHaveCSS('border-radius', '8px');
  await star.click();
  await expect(star).toHaveAttribute('aria-pressed', 'true');
  await expect(star).toHaveText('★');
});
