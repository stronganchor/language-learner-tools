const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const cardsScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/cards.js'),
  'utf8'
);
const selectionScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/flashcard-widget/selection.js'),
  'utf8'
);
// Use the same stylesheet order as the popup on the wordset page.
const flashcardCss = ['base', 'mode-practice', 'mode-learning', 'mode-listening', 'mode-gender']
  .map((name) => fs.readFileSync(path.resolve(__dirname, `../../../css/flashcard/${name}.css`), 'utf8'))
  .join('\n');

async function mountPopup(page, viewport) {
  await page.setViewportSize(viewport);
  await page.goto('about:blank');
  await page.setContent(`
    <!doctype html>
    <html lang="tr">
      <head><meta name="viewport" content="width=device-width,initial-scale=1"></head>
      <body class="ll-tools-flashcard-open ll-qpg-popup-active ll-tools-quiz-guard-active">
        <div id="ll-tools-flashcard-container">
          <div id="ll-tools-flashcard-popup">
            <div id="ll-tools-flashcard-quiz-popup" role="dialog" aria-modal="true">
              <button id="ll-tools-close-flashcard" type="button">×</button>
              <div id="ll-tools-flashcard-header">
                <div id="ll-tools-learning-progress"></div>
                <div id="ll-tools-category-stack" class="ll-tools-category-stack">
                  <span id="ll-tools-category-display" class="ll-tools-category-display">Hayvanlar</span>
                </div>
              </div>
              <div id="ll-tools-flashcard-content">
                <div id="ll-tools-prompt" class="ll-tools-prompt" style="display:none;"></div>
                <div id="ll-tools-flashcard"></div>
              </div>
            </div>
          </div>
        </div>
      </body>
    </html>
  `);

  await page.addScriptTag({ content: jquerySource });
  await page.addStyleTag({
    content: `${flashcardCss}\n.screen-reader-text{position:absolute !important;width:1px !important;height:1px !important;padding:0 !important;margin:-1px !important;overflow:hidden !important;clip:rect(0,0,0,0) !important;white-space:nowrap !important;border:0 !important;}`
  });

  await page.evaluate(() => {
    const masculineSvg = '<svg viewBox="70 10 50 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><circle cx="95" cy="20" r="8" fill="currentColor"/><rect x="88" y="30" width="14" height="40" rx="5" fill="currentColor"/><rect x="79" y="34" width="32" height="10" rx="4" fill="currentColor" opacity="0"/><rect x="80" y="70" width="10" height="26" rx="4" fill="currentColor"/><rect x="100" y="70" width="10" height="26" rx="4" fill="currentColor"/></svg>';
    const feminineSvg = '<svg viewBox="12 16 48 88" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><circle cx="36" cy="27" r="10" fill="currentColor"/><path d="M36 38C42 38 47 42 49 48L54 66C55 70 50 72 49 68L45 54H42L48 82H39V99C39 102 34 102 34 99V82H28V99C28 102 23 102 23 99V82H14L20 54H17L13 68C12 72 7 70 8 66L13 48C15 42 20 38 26 38Z" fill="currentColor"/></svg>';
    const targetWord = {
      id: 101,
      title: 'koyun',
      label: 'koyun',
      image: 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="250" height="250"><rect width="250" height="250" fill="tan"/></svg>'),
      grammatical_gender: 'eril',
      part_of_speech: ['noun'],
      all_categories: ['Cat A']
    };

    window.__llGenderTargetWord = targetWord;
    window.llToolsStudyPrefs = {};
    window.llToolsFlashcardsMessages = { genderDontKnow: 'Bilmiyorum' };
    window.__genderAnswers = [];
    window.llToolsFlashcardsData = {
      imageSize: 'small',
      genderEnabled: true,
      genderOptions: ['Eril', 'Dişil'],
      genderVisualConfig: {
        options: [
          {
            value: 'eril',
            normalized: 'eril',
            label: 'Eril',
            role: 'masculine',
            color: '#1D4D99',
            style: '--ll-gender-accent:#1D4D99;--ll-gender-bg:rgba(29,77,153,0.14);--ll-gender-border:rgba(29,77,153,0.38);',
            symbol: { type: 'svg', value: masculineSvg }
          },
          {
            value: 'dişil',
            normalized: 'dişil',
            label: 'Dişil',
            role: 'feminine',
            color: '#EC4899',
            style: '--ll-gender-accent:#EC4899;--ll-gender-bg:rgba(236,72,153,0.14);--ll-gender-border:rgba(236,72,153,0.38);',
            symbol: { type: 'svg', value: feminineSvg }
          }
        ]
      },
      categories: [
        {
          name: 'Cat A',
          prompt_type: 'audio',
          option_type: 'image',
          gender_supported: true
        }
      ]
    };

    window.LLFlashcards = {
      Util: {
        randomlySort: (arr) => (Array.isArray(arr) ? arr.slice() : [])
      },
      State: {
        DEFAULT_DISPLAY_MODE: 'image',
        categoryNames: ['Cat A'],
        wordsByCategory: { 'Cat A': [targetWord] },
        currentCategoryName: 'Cat A',
        currentCategory: [targetWord],
        usedWordIDs: [],
        completedCategories: {},
        starPlayCounts: {},
        wrongIndexes: [],
        isLearningMode: false,
        isListeningMode: false,
        isGenderMode: true,
        isSelfCheckMode: false
      },
      Dom: {},
      Main: {
        onGenderAnswer(word, card, answer) {
          window.__genderAnswers.push([answer.selectedLabel, answer.isCorrect, answer.isDontKnow]);
        }
      },
      Modes: {
        Gender: {
          isAnswerTapGuardActive: function () {
            return false;
          }
        }
      }
    };

    window.FlashcardAudio = {
      getTargetAudioHasPlayed: function () {
        return true;
      },
      pauseAllAudio: function () {},
      createAudio: function (url) {
        return {
          src: String(url || ''),
          addEventListener: function () {},
          removeEventListener: function () {}
        };
      },
      playAudio: function () {
        return Promise.resolve();
      }
    };
  });

  await page.addScriptTag({ content: cardsScriptSource });
  await page.addScriptTag({ content: selectionScriptSource });

}

async function openGenderRound(page) {
  await page.evaluate(async () => {
    await Promise.resolve(window.LLFlashcards.Selection.fillQuizOptions(window.__llGenderTargetWord));
  });

  await page.waitForFunction(() => {
    const cards = Array.from(document.querySelectorAll('#ll-tools-flashcard .ll-gender-option'));
    if (cards.length !== 3) {
      return false;
    }
    return cards.every((card) => {
      const style = window.getComputedStyle(card);
      return style.display !== 'none' && style.visibility === 'visible';
    });
  });

  await expect(page.locator('.ll-prompt-image-wrap img')).toBeVisible();
}

async function showPracticeImageChoices(page) {
  return page.evaluate(() => {
    const { Cards, State } = window.LLFlashcards;
    const word = window.__llGenderTargetWord;
    State.isGenderMode = false;
    const words = [word, { ...word, id: 102 }, { ...word, id: 103 }];
    words.forEach((choice) => Cards.appendWordToContainer(choice, 'image', 'audio', true).show());
    Cards.prepareImageChoices(words, 'image');
    return document.getElementById('ll-tools-flashcard').classList.contains('ll-phone-image-choices');
  });
}

async function switchToGender(page) {
  // The popup reuses the answer grid; its children are replaced between rounds.
  await page.evaluate(() => {
    window.jQuery('#ll-tools-flashcard').empty();
    window.LLFlashcards.State.isGenderMode = true;
  });
  await openGenderRound(page);
}

async function assertAnswerLayout(page) {
  // Gender fits again after the prompt and card layout have settled.
  await page.evaluate(() => new Promise((resolve) => {
    requestAnimationFrame(() => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  }));
  const cards = await page.evaluate(() => {
    return Array.from(document.querySelectorAll('#ll-tools-flashcard .ll-gender-option')).map((card) => {
      const style = window.getComputedStyle(card);
      const rect = card.getBoundingClientRect();
      const textEl = card.querySelector('.quiz-text');
      const innerEl = card.querySelector('.ll-gender-option-inner');
      const symbolEl = card.querySelector('.ll-gender-symbol');
      const symbolSvgEl = card.querySelector('.ll-gender-symbol--svg svg');
      const symbolContentEl = symbolSvgEl ? symbolSvgEl.querySelector('[data-ll-gender-normalize-root="1"]') : null;
      const labelEl = card.querySelector('.ll-gender-option-label');
      const textStyle = textEl ? window.getComputedStyle(textEl) : null;
      const innerRect = innerEl ? innerEl.getBoundingClientRect() : null;
      const symbolRect = symbolEl ? symbolEl.getBoundingClientRect() : null;
      const symbolSvgRect = symbolSvgEl ? symbolSvgEl.getBoundingClientRect() : null;
      const symbolContentRect = symbolContentEl ? symbolContentEl.getBoundingClientRect() : null;
      const labelRect = labelEl ? labelEl.getBoundingClientRect() : null;
      const range = document.createRange();
      range.selectNodeContents(labelEl);
      const glyphs = range.getBoundingClientRect();
      const prompt = document.querySelector('.ll-prompt-image-wrap').getBoundingClientRect();
      return {
        label: labelEl.textContent,
        rect: rect.toJSON(),
        glyphs: glyphs.toJSON(),
        promptBottom: prompt.bottom,
        viewportWidth: innerWidth,
        viewportHeight: innerHeight,
        role: card.getAttribute('data-ll-gender-role') || '',
        display: style.display,
        visibility: style.visibility,
        width: rect.width,
        height: rect.height,
        fontSize: textStyle ? parseFloat(textStyle.fontSize || '0') : 0,
        remainingX: textEl && innerRect ? (textEl.clientWidth - innerRect.width) : 0,
        symbolWidth: symbolRect ? symbolRect.width : 0,
        symbolHeight: symbolRect ? symbolRect.height : 0,
        symbolCenterY: symbolRect ? (symbolRect.top + (symbolRect.height / 2)) : 0,
        labelCenterY: labelRect ? (labelRect.top + (labelRect.height / 2)) : 0,
        symbolSvgLeft: symbolSvgRect ? symbolSvgRect.left : 0,
        symbolSvgRight: symbolSvgRect ? symbolSvgRect.right : 0,
        symbolContentLeft: symbolContentRect ? symbolContentRect.left : 0,
        symbolContentRight: symbolContentRect ? symbolContentRect.right : 0,
        symbolContentCenterY: symbolContentRect ? (symbolContentRect.top + (symbolContentRect.height / 2)) : 0,
        gapToLabel: symbolContentRect && labelRect ? (labelRect.left - symbolContentRect.right) : 0
      };
    });
  });

  expect(cards).toHaveLength(3);
  expect(cards.map((card) => card.label)).toEqual(['Eril', 'Dişil', 'Bilmiyorum']);
  cards.forEach((card) => {
    expect(card.display).not.toBe('none');
    expect(card.visibility).toBe('visible');
    expect(card.width, card.label).toBeGreaterThanOrEqual(44);
    expect(card.height, card.label).toBeGreaterThanOrEqual(44);
    expect(card.rect.left).toBeGreaterThanOrEqual(0);
    expect(card.rect.right).toBeLessThanOrEqual(card.viewportWidth + 1);
    expect(card.rect.top).toBeGreaterThanOrEqual(card.promptBottom - 1);
    expect(card.rect.bottom).toBeLessThanOrEqual(card.viewportHeight + 1);
    expect(card.glyphs.left, card.label).toBeGreaterThanOrEqual(card.rect.left + 1);
    expect(card.glyphs.right, card.label).toBeLessThanOrEqual(card.rect.right - 1);
    expect(card.glyphs.top, card.label).toBeGreaterThanOrEqual(card.rect.top + 1);
    expect(card.glyphs.bottom, card.label).toBeLessThanOrEqual(card.rect.bottom - 1);
    expect(card.fontSize).toBeGreaterThan(18);
  });

  for (const [index, { rect }] of cards.entries()) {
    for (const { rect: other } of cards.slice(index + 1)) {
      expect(rect.right <= other.left + 1 || other.right <= rect.left + 1 ||
        rect.bottom <= other.top + 1 || other.bottom <= rect.top + 1).toBe(true);
    }
  }
  const genderCards = cards.filter((card) => card.role === 'masculine' || card.role === 'feminine');
  expect(genderCards).toHaveLength(2);
  expect(Math.abs(cards[0].fontSize - cards[1].fontSize)).toBeLessThan(0.5);
  expect(Math.abs(cards[0].fontSize - cards[2].fontSize)).toBeLessThan(0.5);
  expect(cards[2].remainingX).toBeGreaterThan(10);
  expect(Math.abs(genderCards[0].symbolWidth - genderCards[1].symbolWidth)).toBeLessThan(0.75);
  expect(Math.abs(genderCards[0].symbolHeight - genderCards[1].symbolHeight)).toBeLessThan(0.75);
  genderCards.forEach((card) => {
    expect(card.symbolContentLeft).toBeGreaterThanOrEqual(card.symbolSvgLeft - 0.75);
    expect(card.symbolContentRight).toBeLessThanOrEqual(card.symbolSvgRight + 0.75);
    expect(card.gapToLabel).toBeGreaterThan(0);
    expect(card.gapToLabel).toBeLessThan(card.fontSize * 0.8);
    expect(Math.abs(card.symbolContentCenterY - card.labelCenterY)).toBeLessThan(1.5);
    expect(Math.abs(card.symbolCenterY - card.labelCenterY)).toBeLessThan(2);
  });
}

async function answerAllThree(page) {
  for (const role of ['masculine', 'feminine', 'unknown']) {
    const card = page.locator(`[data-ll-gender-role="${role}"].ll-gender-option`);
    if (await page.evaluate(() => navigator.maxTouchPoints > 0)) {
      await card.tap();
    } else {
      await card.click();
    }
  }
  expect(await page.evaluate(() => window.__genderAnswers)).toEqual([
    ['Eril', true, false], ['Dişil', false, false], ['Bilmiyorum', false, true]
  ]);
}

test.describe('phone popup', () => {
  test.use({ hasTouch: true });

  test('a fresh Gender popup keeps all answer labels fitted after phone rotation', async ({ page }) => {
    await page.clock.install();
    await mountPopup(page, { width: 390, height: 744 });
    await openGenderRound(page);
    await assertAnswerLayout(page);
    const rotated = page.evaluate(() => new Promise((resolve) => {
      window.addEventListener('resize', () => resolve(true), { once: true });
    }));
    await page.setViewportSize({ width: 744, height: 390 });
    await rotated;
    // Let the shared debounced text-card fitter run after Gender's animation frames.
    await page.clock.runFor(250);
    await assertAnswerLayout(page);
    await answerAllThree(page);
  });

  test('portrait picture Practice can switch to Gender with readable tappable answers', async ({ page }) => {
    await mountPopup(page, { width: 390, height: 744 });
    expect(await showPracticeImageChoices(page)).toBe(true);
    await switchToGender(page);
    await assertAnswerLayout(page);
    await answerAllThree(page);
  });
});

test('desktop picture Practice can switch to Gender with readable tappable answers', async ({ page, isMobile }) => {
  test.skip(isMobile, 'Desktop popup geometry');
  await mountPopup(page, { width: 1280, height: 800 });
  expect(await showPracticeImageChoices(page)).toBe(false);
  await switchToGender(page);
  await assertAnswerLayout(page);
  await answerAllThree(page);
});
