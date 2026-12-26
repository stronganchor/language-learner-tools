const { test, expect } = require('@playwright/test');
const { readFileSync } = require('node:fs');
const path = require('node:path');

const pluginDir = path.resolve(__dirname, '../../..');
const playerScript = readFileSync(path.join(pluginDir, 'js/assignment-player.js'), 'utf8');
const playerCss = readFileSync(path.join(pluginDir, 'css/assignment-player.css'), 'utf8');

test('the mobile player reviews missed answers after finishing and clears them for a retake', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const origin = 'https://assignment-review.example.test';
  const text = value => ({ text: value, image: '', audio: '' });
  const items = Array.from({ length: 5 }, (_, index) => ({
    key: `question-${index + 1}`,
    prompt: text(`Hebrew prompt ${index + 1}`),
    options: [
      { key: 'first', presentation: text('First choice') },
      { key: 'second', presentation: text('Second choice') },
    ],
  }));
  const review = {
    question_number: 2,
    prompt: items[1].prompt,
    selected_answer: items[1].options[0].presentation,
    correct_answer: items[1].options[1].presentation,
  };
  await page.addInitScript(config => { window.llToolsAssignmentPlayer = config; }, {
    apiRoot: '/api/',
    assignmentUuid: 'assignment-1',
    nonce: 'fixture-nonce',
    messages: {
      loading: 'Loading assignment…', saving: 'Saving…', failed: 'Request failed', retry: 'Retry',
      question: 'Question', of: 'of', submit: 'Save answer', finish: 'Finish assignment',
      retake: 'Try another attempt', choose: 'Choose an answer first.', score: 'Attempt score',
      grade: 'Selected grade', review: 'Review missed questions', yourAnswer: 'Your answer',
      correctAnswer: 'Correct answer',
    },
  });
  let finalized = false;
  let retaking = false;
  await page.route(origin + '/', route => route.fulfill({
    contentType: 'text/html',
    body: `<meta name="viewport" content="width=device-width, initial-scale=1">
      <link rel="stylesheet" href="/assignment-player.css">
      <main id="ll-assignment-player" class="ll-assignment-player">
        <h1 class="ll-assignment-player__title"></h1>
        <p class="ll-assignment-player__status" role="status"></p>
        <div class="ll-assignment-player__content"></div>
      </main><script src="/assignment-player.js"></script>`,
  }));
  await page.route(origin + '/assignment-player.js', route => route.fulfill({ contentType: 'text/javascript', body: playerScript }));
  await page.route(origin + '/assignment-player.css', route => route.fulfill({ contentType: 'text/css', body: playerCss }));
  await page.route(origin + '/api/assignments/assignment-1/player-state', route => route.fulfill({ json: {
    assignment: { title: 'Biblical Hebrew assignment' },
    manifest: { items },
    attempt: {
      status: finalized && !retaking ? 'finalized' : 'started',
      attempt_uuid: retaking ? 'attempt-2' : 'attempt-1',
      expires_at: '2099-01-01 00:00:00',
      score_given: 4,
      score_maximum: 5,
    },
    answers: retaking ? [] : items.map(item => ({ item_key: item.key, option_key: 'first' })),
    can_start: !retaking,
    grade: finalized ? { points_given: '80.0000', points_maximum: '100.0000' } : null,
    ...(finalized && !retaking ? { answer_review: [review] } : {}),
  } }));
  await page.route(origin + '/api/attempts/attempt-1/finalize', route => {
    finalized = true;
    return route.fulfill({ json: {} });
  });
  await page.route(origin + '/api/assignments/assignment-1/attempts', route => {
    retaking = true;
    return route.fulfill({ json: {} });
  });

  await page.goto(origin + '/');
  const heading = page.getByRole('heading', { name: 'Review missed questions' });
  await expect(heading).toBeHidden();
  await page.getByRole('button', { name: 'Finish assignment' }).click();
  await expect(page.locator('.ll-assignment-player__result')).toContainText('Selected grade: 80 / 100');
  await expect(heading).toBeVisible();
  const missed = page.locator('.ll-assignment-player__review-item');
  await expect(missed).toHaveCount(1);
  await expect(missed.getByRole('heading', { name: 'Question 2' })).toBeVisible();
  await expect(missed).toContainText('Hebrew prompt 2');
  const selected = missed.locator('.ll-assignment-player__review-answer').filter({ hasText: 'Your answer' });
  const correct = missed.locator('.ll-assignment-player__review-answer').filter({ hasText: 'Correct answer' });
  await expect(selected).toContainText('First choice');
  await expect(correct).toContainText('Second choice');
  const selectedBox = await selected.boundingBox();
  const correctBox = await correct.boundingBox();
  expect(correctBox.y).toBeGreaterThanOrEqual(selectedBox.y + selectedBox.height);

  await page.reload();
  await expect(heading).toBeVisible();
  await page.getByRole('button', { name: 'Try another attempt' }).click();
  await expect(page.getByText('Question 1 of 5', { exact: true })).toBeVisible();
  await expect(heading).toHaveCount(0);
});
