const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const utilSource = fs.readFileSync(path.resolve(__dirname, '../../../js/flashcard-widget/util.js'), 'utf8');
const stateSource = fs.readFileSync(path.resolve(__dirname, '../../../js/flashcard-widget/state.js'), 'utf8');
const domSource = fs.readFileSync(path.resolve(__dirname, '../../../js/flashcard-widget/dom.js'), 'utf8');
const learningSource = fs.readFileSync(path.resolve(__dirname, '../../../js/flashcard-widget/modes/learning.js'), 'utf8');

test.use({ timezoneId: 'Pacific/Honolulu' });

async function mountLearning(page, wordsByCategory, categoryNames = Object.keys(wordsByCategory)) {
  await page.goto('about:blank');
  await page.setContent('<div id="ll-tools-learning-progress"></div>');
  await page.addScriptTag({ content: jquerySource });
  await page.addScriptTag({ content: utilSource });
  await page.addScriptTag({ content: stateSource });
  await page.addScriptTag({ content: domSource });
  await page.evaluate(({ words, names }) => {
    window.LLFlashcards.State.categoryNames = names;
    window.LLFlashcards.State.wordsByCategory = words;
    window.LLFlashcards.Selection = {
      isWordBlockedFromPromptRounds(word) { return !!word.blocked; },
      getCategoryConfig() { return { prompt_type: 'text_title', option_type: 'text_translation' }; }
    };
  }, { words: wordsByCategory, names: categoryNames });
  await page.addScriptTag({ content: learningSource });
}

function words(count, lastSeenAt = '') {
  return Array.from({ length: count }, (_, index) => ({
    id: index + 1,
    progress_last_seen_at: lastSeenAt
  }));
}

for (const count of [1, 2, 3]) {
  test(`daily Learn with ${count} new ${count === 1 ? 'word' : 'words'} interleaves review and requires three clean answers each`, async ({ page }) => {
    // A prompt card can carry a different ID from its canonical progress word.
    const rows = words(4);
    rows[0] = { id: 101, progress_word_id: 1 };
    await mountLearning(page, { A: rows, Unselected: [{ id: 99 }] }, ['A']);
    const result = await page.evaluate(count => {
      const { State, Modes } = window.LLFlashcards;
      const learning = Modes.Learning;
      const sessionWordIds = [1, 2, 3, 4];
      const targets = sessionWordIds.slice(0, count);
      window.llToolsFlashcardsData = {
        sessionWordIds, dailyLearnTargetWordIds: targets,
        lastLaunchPlan: { mode: 'learning', details: { daily_goal_reason: 'learn', target_word_ids: targets } }
      };
      learning.initialize();
      const intro = learning.selectTargetWord().map(word => word.id);
      State.introducedWordIDs = intro.slice();
      const afterIntro = learning.getDailyLearnResults();
      const prompts = [];
      let corrected;
      for (let i = 0; i < 32; ++i) {
        const word = learning.selectTargetWord();
        if (!word) break;
        prompts.push(word.id);
        if (word.id === 101 && !corrected) {
          learning.onWrongAnswer({ targetWord: word });
          learning.onCorrectAnswer({ targetWord: word, hadWrongThisTurn: true });
          corrected = { ...State.wordCorrectCounts };
        } else {
          learning.onCorrectAnswer({ targetWord: word });
        }
      }
      return {
        intro, afterIntro, prompts, corrected, total: State.totalWordCount,
        counts: State.wordCorrectCounts, result: learning.getDailyLearnResults()
      };
    }, count);
    const targets = [101, 2, 3].slice(0, count);
    expect(result.intro).toHaveLength(count);
    expect(result.intro).toEqual(expect.arrayContaining(targets));
    expect(result.total).toBe(count);
    expect(result.afterIntro).toEqual({ total: count, correct: 0 });
    expect(result.corrected[101] || 0).toBe(0);
    expect(result.prompts.length).toBeLessThan(32);
    expect(result.prompts.every(id => [101, 2, 3, 4].includes(id))).toBe(true);
    expect(result.prompts.slice(1, -1).some(id => !targets.includes(id))).toBe(true);
    expect(result.counts).toEqual(Object.fromEntries(targets.map(id => [id, 3])));
    expect(result.result).toEqual({ total: count, correct: count });
  });
}

test('daily Learn resumes clean answers by progress word and a missed review adds no new work', async ({ page }) => {
  await mountLearning(page, { A: [{id:101, progress_word_id:1}, {id:2}, {id:3}, {id:4}] });
  const result = await page.evaluate(() => {
    const {State, Modes:{Learning}} = window.LLFlashcards;
    window.llToolsFlashcardsData = {
      sessionWordIds:[1,2,3,4], dailyLearnTargetWordIds:[1],
      lastLaunchPlan:{ mode:'learning', details:{
        daily_goal_reason:'learn', target_word_ids:[1], daily_learn_correct:{1:1}
      }}
    };
    Learning.initialize();
    State.introducedWordIDs = Learning.selectTargetWord().map(word => word.id);
    const initial = {...State.wordCorrectCounts};
    const first = Learning.selectTargetWord();
    Learning.onCorrectAnswer({targetWord:first});
    const peer = Learning.selectTargetWord();
    Learning.onWrongAnswer({targetWord:peer});
    Learning.onCorrectAnswer({targetWord:peer,hadWrongThisTurn:true});
    const pending = State.wrongAnswerQueue.slice();
    const last = Learning.selectTargetWord();
    Learning.onCorrectAnswer({targetWord:last});
    return {
      initial, pending, prompts:[first.id,peer.id,last.id],
      sources:[Learning.dailyOutcomeSource(first.id),Learning.dailyOutcomeSource(peer.id)],
      counts:State.wordCorrectCounts, next:Learning.selectTargetWord()
    };
  });
  expect(result.initial).toEqual({101:1});
  expect(result.prompts).toEqual([101,expect.any(Number),101]);
  expect([2,3,4]).toContain(result.prompts[1]);
  expect(result.sources).toEqual(['daily_learn_round','daily_learn_review']);
  expect(result.pending).toEqual([]);
  expect(result.counts).toEqual({101:3});
  expect(result.next).toBeNull();
});

test('Learn advances during each mastery answer and caps progress per word', async ({ page }) => {
  await mountLearning(page, { A: words(2) });

  const result = await page.evaluate(() => {
    const state = window.LLFlashcards.State;
    const learning = window.LLFlashcards.Modes.Learning;
    window.llToolsFlashcardsMessages = { learningModeShort: 'Öğrenme' };
    state.MIN_CORRECT_COUNT = 4;
    learning.initialize();
    state.introducedWordIDs = state.wordsToIntroduce.slice();
    state.wordIntroductionProgress = { 1: 3, 2: 3 };
    learning.onFirstRoundStart();

    const fill = document.querySelector('.completed-fill');
    const ariaValues = [];
    const width = () => {
      ariaValues.push(document.querySelector('[role="progressbar"]')?.getAttribute('aria-valuenow'));
      return parseFloat(fill.style.width);
    };
    const answer = (id, hadWrongThisTurn = false) => {
      learning.onCorrectAnswer({ targetWord: { id }, hadWrongThisTurn });
      return width();
    };
    const progress = [width(), answer(1), answer(1), answer(1), answer(1), answer(1)];
    learning.onWrongAnswer({ targetWord: { id: 2 } });
    progress.push(width(), answer(2, true), answer(2), answer(2), answer(2), answer(2));

    return {
      progress,
      ariaValues,
      introWidth: document.querySelector('.introduced-fill').style.width,
      sameFill: fill === document.querySelector('.completed-fill')
    };
  });

  expect(result.progress).toEqual([0, 12.5, 25, 37.5, 50, 50, 50, 50, 62.5, 75, 87.5, 100]);
  expect(result.ariaValues).toEqual(result.progress.map(String));
  await expect(page.getByRole('progressbar', {name: 'Öğrenme'})).toHaveAttribute('aria-valuemax', '100');
  expect(result.introWidth).toBe('100%');
  expect(result.sameFill).toBe(true);
});

test('a fresh Learning launch rotates an answered set behind the remaining cached words', async ({ page }) => {
  await mountLearning(page, { A: words(36, '2026-08-01 00:00:00') });
  await page.clock.install({ time: new Date('2026-11-09T12:00:00Z') });

  const result = await page.evaluate(() => {
    const state = window.LLFlashcards.State;
    const learning = window.LLFlashcards.Modes.Learning;
    learning.initialize();
    const first = state.wordsToIntroduce.slice();
    state.introducedWordIDs = first.slice();
    first.forEach(id => {
      for (let answer = 0; answer < state.MIN_CORRECT_COUNT; answer += 1) {
        learning.recordAnswerResult(id, true);
      }
    });
    const completed = first.every(id => state.wordCorrectCounts[id] >= state.MIN_CORRECT_COUNT);
    const lastSeen = state.wordsByCategory.A.filter(word => first.includes(word.id)).map(word => word.progress_last_seen_at);
    state.reset();
    learning.initialize();
    return {
      first,
      second: state.wordsToIntroduce.slice(),
      allSets: state.learningWordSets.map(set => set.slice()),
      completed,
      lastSeen
    };
  });

  expect(result.completed).toBe(true);
  expect(result.first).toEqual(Array.from({ length: 12 }, (_, index) => index + 1));
  expect(result.second).toEqual(Array.from({ length: 12 }, (_, index) => index + 13));
  expect(result.second.filter(id => result.first.includes(id))).toEqual([]);
  expect(result.lastSeen).toEqual(Array(12).fill('2026-11-09 12:00:00'));
  expect(result.allSets.flat().sort((a, b) => a - b)).toEqual(Array.from({ length: 36 }, (_, index) => index + 1));
});

test('fresh sets prefer oldest study timestamps and parse MySQL timestamps as UTC', async ({ page }) => {
  const rows = words(24, '2026-11-09T11:00:00Z');
  rows.slice(12).forEach(word => { word.progress_last_seen_at = '2026-11-09 10:00:00'; });
  await mountLearning(page, { A: rows });

  const first = await page.evaluate(() => {
    window.LLFlashcards.Modes.Learning.initialize();
    return window.LLFlashcards.State.wordsToIntroduce;
  });

  expect(first).toEqual(Array.from({ length: 12 }, (_, index) => index + 13));
});

test('duplicate category copies share their newest recency while missing dates keep stable order', async ({ page }) => {
  const rows = words(18);
  rows[1].progress_last_seen_at = 'invalid date';
  rows[2].progress_last_seen_at = '0000-00-00 00:00:00';
  rows.push({ id: 19, blocked: true });
  await mountLearning(page, {
    A: rows,
    B: [{ id: '1', progress_last_seen_at: '2026-11-09 12:00:00' }]
  });

  const result = await page.evaluate(() => {
    window.LLFlashcards.Modes.Learning.initialize();
    return {
      first: window.LLFlashcards.State.wordsToIntroduce,
      allSets: window.LLFlashcards.State.learningWordSets
    };
  });

  expect(result.first).toEqual([2, 3, 4, 5, 6, 7, 8, 9, 10]);
  expect(result.allSets.flat()).toEqual([2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 1]);
});

test('study updates keep the current set, progress and results Next ordering stable', async ({ page }) => {
  await mountLearning(page, { A: words(24) });

  const result = await page.evaluate(() => {
    const state = window.LLFlashcards.State;
    const learning = window.LLFlashcards.Modes.Learning;
    learning.initialize();
    const first = state.wordsToIntroduce.slice();
    const expectedNext = state.learningWordSets[1].slice();
    state.introducedWordIDs = first.slice();
    first.forEach(id => learning.recordAnswerResult(id, true));
    learning.initialize();
    const current = state.wordsToIntroduce.slice();
    const counts = Object.assign({}, state.wordCorrectCounts);
    const introduced = state.introducedWordIDs.slice();
    const startedNext = learning.startNextSet();
    return { first, current, counts, introduced, expectedNext, startedNext, next: state.wordsToIntroduce.slice() };
  });

  expect(result.current).toEqual(result.first);
  expect(result.introduced).toEqual(result.first);
  expect(Object.values(result.counts)).toEqual(Array(12).fill(1));
  expect(result.startedNext).toBe(true);
  expect(result.next).toEqual(result.expectedNext);
});

test('ordering uses only selected categories and keeps a bounded chunk intact', async ({ page }) => {
  await mountLearning(page, {
    A: words(15),
    Unselected: [{ id: 1, progress_last_seen_at: '2026-11-09 12:00:00' }, { id: 100 }]
  }, ['A']);

  const result = await page.evaluate(() => {
    window.LLFlashcards.Modes.Learning.initialize();
    return {
      sets: window.LLFlashcards.State.learningWordSets,
      total: window.LLFlashcards.State.totalWordCount
    };
  });

  expect(result.sets).toEqual([Array.from({ length: 15 }, (_, index) => index + 1)]);
  expect(result.total).toBe(15);
});
