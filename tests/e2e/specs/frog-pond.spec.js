const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const site = 'https://game.test/';
// Keep software WebGL runs bounded even when screencast encoding is expensive.
test.use({viewport: {width: 800, height: 520}, video: 'off'});
// Multiple recordings and pictures can share a label. Only words from the
// same group are compatible, so a random choice from the whole pool is wrong.
const groups = [['apple', 'pear', 'lemon'], ['cat', 'dog', 'owl']];
const words = Array.from({length: 24}, (_, i) => ({
  id: i + 1,
  label: groups[i % 2][Math.floor(i / 2) % 3],
  audio: site + 'words/' + (i + 1) + '.mp3',
  image: site + 'words/' + (i + 1) + '.svg',
}));

async function mount(page) {
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route(site + '**', route => {
    const file = new URL(route.request().url()).pathname.slice(1);
    if (!file) {
      return route.fulfill({
        contentType: 'text/html',
        body: '<!doctype html><html lang="en"><meta name="viewport" content="width=device-width,initial-scale=1"><body></body></html>',
      });
    }
    if (/^words\/\d+\.svg$/.test(file)) {
      const id = Number(file.match(/\d+/)[0]);
      return route.fulfill({
        contentType: 'image/svg+xml',
        body: '<svg xmlns="http://www.w3.org/2000/svg" width="220" height="180"><circle cx="110" cy="90" r="72" fill="hsl(' + (id * 37) + ',70%,50%)"/></svg>',
      });
    }
    if (/^words\/\d+\.mp3$/.test(file)) {
      return route.fulfill({path: path.join(root, 'media/daily-transcription-audio-prime.mp3')});
    }
    if (file === 'js/frog-pond-scene.js' || /^media\/frog-pond\/(pond\.bin|[\w-]+\.mp3)$/.test(file)) {
      return route.fulfill({path: path.join(root, file)});
    }
    return route.fulfill({status: 404});
  });
  await page.goto(site);
  await page.addStyleTag({path: path.join(root, 'css/frog-pond.css')});
  await page.addScriptTag({path: path.join(root, 'js/frog-pond.js')});
  await page.evaluate(({site, words}) => {
    const state = window.frogTest = {heard: [], closed: 0, phases: []};
    HTMLMediaElement.prototype.play = function () {
      if (this.src.startsWith(site + 'words/')) state.heard.push(this.src);
      const source = this.src;
      setTimeout(() => {
        if (source === this.src) this.dispatchEvent(new Event('ended'));
      }, 40);
      return Promise.resolve();
    };
    state.close = window.LLFrogPond.open({
      words, roundSize: 6, assets: site,
      text: {
        title: 'Frog Pond', close: 'Close', play: 'Play', replayAudio: 'Listen again', playAgain: 'Play again',
        win: 'You crossed the pond!', sound: 'Sound effects', loading: 'Loading…', retry: 'Try again',
        error: 'Game unavailable', progress: 'Crossing progress', choice: 'Lily pad', mode: 'Change prompt type',
        audioPrompt: 'Listen and choose a picture', imagePrompt: 'Look and choose a word', wordPrompt: 'Read and choose a picture',
      },
      canPair: (a, b) => a.id !== b.id && a.id % 2 === b.id % 2,
      onClose: () => { state.closed++; },
    });
    // A software GPU can finish an animation while Playwright captures a
    // video frame. Record the transitions in the page itself.
    const dialog = document.querySelector('dialog.ll-frog');
    new MutationObserver(() => state.phases.push(dialog.dataset.state))
      .observe(dialog, {attributes: true, attributeFilter: ['data-state']});
  }, {site, words});
  const game = page.locator('dialog.ll-frog');
  await expect(game).toBeVisible();
  await expect(game).toHaveAttribute('data-state', 'ready');
  await expect(game.locator('canvas').first()).toBeVisible();
  return {game, choices: game.locator('button.ll-frog__choice'), errors};
}

const heard = page => page.evaluate(() => window.frogTest.heard);

async function imageChoices(choices) {
  await expect(choices).toHaveCount(3);
  const images = choices.locator('img[src]');
  await expect(images).toHaveCount(3);
  const sources = await images.evaluateAll(nodes => nodes.map(node => node.src));
  expect(new Set(sources).size).toBe(3);
  return sources.map(src => words.find(word => word.image === src));
}

test('the round pond shows every remaining row and carries it into the next choice', async ({page}) => {
  await page.emulateMedia({reducedMotion:'reduce'});
  const {game, choices} = await mount(page);
  const results = await page.evaluate(async () => {
    const {frame} = await import('/js/frog-pond-scene.js');
    const layouts = [];
    for (const [width,height] of [[1366,768],[844,390],[800,800],[768,1024],[390,844],[320,568]]) {
      const state = {count:6,lane:1,miss:0,wrong:-1,shore:0};
      const snapshot = (step,jump=0) => frame(width,height,{...state,step,jump},.6);
      for(let step=0;step<6;step++){
        const {rows,shore,w} = snapshot(step);
        const landing=snapshot(step,1);
        const next=snapshot(step+1);
        const advances = landing.rows.length === next.rows.length+1 && next.rows.every((row,i) =>
          row.every((pad,j) => {
            const previous = landing.rows[i+1][j];
            return Math.hypot(previous.left-pad.left,previous.top-pad.top)<1e-6;
          }));
        layouts.push({
          step, rows:rows.length,
          inWater: rows.every(row=>row.length===3 && row.every(({left,top}) =>
            left>0 && left<1 && top>0 && top<1 &&
            Math.hypot((left-.5)*w/shore.rx,(top-shore.cy)*10/shore.ry)<1)),
          separated: rows.every((row,i)=>!i || row[1].top<rows[i-1][1].top-.02),
          advances,
          shoreMoved: next.shore.cy-next.shore.ry/10>shore.cy-shore.ry/10
        });
      }
    }
    return layouts;
  });
  for (const result of results) {
    expect(result).toMatchObject({rows:6-result.step,inWater:true,separated:true,advances:true,shoreMoved:true});
  }
  await expect(choices).toHaveCount(3);
  await game.locator('[data-frog-close]').click();
});

test('listen, replay, retry a miss and cross the pond in six correct jumps', async ({page}) => {
  const {game, choices, errors} = await mount(page);
  let previous = 0;
  for (let step = 1; step <= 6; step++) {
    await expect.poll(async () => (await heard(page)).length).toBeGreaterThan(previous);
    const clip = (await heard(page)).at(-1);
    const target = words.find(word => word.audio === clip);
    const row = await imageChoices(choices);
    expect(row.every(word => word.id % 2 === target.id % 2)).toBe(true);
    expect(row.filter(word => word.id === target.id)).toHaveLength(1);
    if (step === 1) {
      const before = await heard(page);
      const effects = game.locator('[data-frog-sound]');
      await expect(effects).toHaveAttribute('aria-pressed', 'true');
      await effects.click();
      await expect(effects).toHaveAttribute('aria-pressed', 'false');
      await game.locator('[data-frog-audio]').click();
      await expect.poll(() => heard(page)).toEqual([...before, clip]);
      await effects.click();
      await expect(effects).toHaveAttribute('aria-pressed', 'true');
      const miss = choices.nth(row.findIndex(word => word.id !== target.id));
      await miss.click();
      expect(await page.evaluate(() => window.frogTest.phases)).toContain('wrong');
      await expect(game).toHaveAttribute('data-state', 'ready');
      await expect(miss).toBeDisabled();
      expect(await imageChoices(choices)).toEqual(row);
    }
    previous = (await heard(page)).length;
    await choices.nth(row.indexOf(target)).click();
    expect(await page.evaluate(() => window.frogTest.phases.filter(v => v === 'jumping').length)).toBe(step);
    await expect(game).toHaveAttribute('data-state', step === 6 ? 'won' : 'ready');
  }
  await game.locator('[data-frog-again]').click();
  await expect(game).toHaveAttribute('data-state', 'ready');
  await expect(choices.locator('img[src]')).toHaveCount(3);
  await expect(game.locator('button.ll-frog__choice:enabled')).toHaveCount(3);
  await game.locator('[data-frog-close]').click();
  await expect(game).toBeHidden();
  expect(await page.evaluate(() => window.frogTest.closed)).toBe(1);
  expect(errors).toEqual([]);
});

test('no WebGL still permits a retry and clean keyboard exit', async ({page}) => {
  await page.addInitScript(() => { HTMLCanvasElement.prototype.getContext = () => null; });
  const {game, choices, errors} = await mount(page);
  await expect(game).toHaveClass(/no-webgl/);
  const row = await imageChoices(choices);
  const audio = (await heard(page)).at(-1);
  const miss = row.findIndex(w => w.audio !== audio);
  await page.keyboard.press(String(miss + 1));
  await expect(choices.nth(miss)).toBeDisabled();
  await expect(game).toHaveAttribute('data-state', 'ready');
  await game.locator('[data-frog-audio]').focus();
  for (let i=1; i<=2; i++) {
    const items = await imageChoices(choices);
    const clip = (await heard(page)).at(-1);
    await page.keyboard.press(String(items.findIndex(w => w.audio === clip) + 1));
    await expect(game.locator('[role="progressbar"]')).toHaveAttribute('aria-valuenow', String(i));
    await expect(game).toHaveAttribute('data-state', 'ready');
  }
  await page.keyboard.press('Escape');
  await expect(game).toBeHidden();
  expect(errors).toEqual([]);
});

test('phone users can switch prompts and choose among three distinct compatible labels', async ({page}) => {
  await page.setViewportSize({width: 360, height: 740});
  await page.emulateMedia({reducedMotion: 'reduce'});
  const {game, choices, errors} = await mount(page);
  const mode = game.locator('[data-frog-mode]');
  const prompt = game.locator('.ll-frog__prompt');
  await mode.click();
  await expect(prompt.locator('img')).toBeVisible();
  const source = await prompt.locator('img').getAttribute('src');
  const target = words.find(word => word.image === source);
  await expect(choices).toHaveCount(3);
  const labels = (await choices.allTextContents()).map(label => label.trim().toLowerCase());
  expect([...labels].sort()).toEqual([...groups[(target.id - 1) % 2]].sort());
  expect(await choices.first().evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThan(14);
  for (const button of await choices.all()) await expect(button).toBeInViewport({ratio: 0.98});
  await choices.nth(labels.indexOf(target.label)).click();
  await expect(game).toHaveAttribute('data-state', 'ready');
  await mode.click();
  const row = await imageChoices(choices);
  const label = (await prompt.innerText()).trim().toLowerCase();
  expect(row.filter(word => word.label === label)).toHaveLength(1);
  await mode.click();
  await expect(game.locator('[data-frog-audio]')).toBeVisible();
  await page.evaluate(() => window.frogTest.close());
  await expect(game).toBeHidden();
  expect(await page.evaluate(() => window.frogTest.closed)).toBe(1);
  expect(errors).toEqual([]);
});
