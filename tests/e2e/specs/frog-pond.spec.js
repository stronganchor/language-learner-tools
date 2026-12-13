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

async function mount(page, mistakeLimit, wordList = words) {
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
    if (file === 'css/frog-pond.css' || /^media\/frog-pond\/[\w-]+\.webp$/.test(file) ||
        file === 'js/frog-pond-scene.js' || /^media\/frog-pond\/(pond\.bin|[\w-]+\.mp3)$/.test(file)) {
      return route.fulfill({path: path.join(root, file)});
    }
    return route.fulfill({status: 404});
  });
  await page.goto(site);
  await page.addStyleTag({url: site + 'css/frog-pond.css'});
  await page.addScriptTag({path: path.join(root, 'js/frog-pond.js')});
  await page.evaluate(({site, words, mistakeLimit}) => {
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
      ...(mistakeLimit === undefined ? {} : {mistakeLimit}),
      text: {
        title: 'Frog Pond', close: 'Close', play: 'Play', replayAudio: 'Listen again', playAgain: 'Play again',
        win: 'You crossed the pond!', gameOver: 'Into the water!', sound: 'Sound effects', loading: 'Loading…', retry: 'Try again',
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
  }, {site, words: wordList, mistakeLimit});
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

test('the camera follows each leap through a fixed round pond without moving the landing or future rows', async ({page}) => {
  await page.emulateMedia({reducedMotion:'reduce'});
  const {game, choices} = await mount(page);
  await page.evaluate(async () => {
    const {frame} = await import('/js/frog-pond-scene.js');
    for (const [width,height] of [[1366,768],[844,390],[800,800],[768,1024],[390,844],[320,568]]) {
      for (const count of [1,2,3,6]) {
        const state = {count,miss:0,wrong:-1,shore:0};
        const snapshot = (step,standing,lane,jump=0) => frame(width,height,{...state,step,standing,lane,jump},.6);
        const start = snapshot(0,0,0);
        const check = (ok,label) => {
          if (!ok) throw Error(label+' at '+width+'x'+height+' for '+count+' rows');
        };
        for (let step=0;step<count;step++) {
          for (const lane of [-1,0,1]) {
            const standing = step ? -lane : 0;
            const from = snapshot(step,standing,lane);
            const landing = snapshot(step,standing,lane,1);
            const next = snapshot(step+1,lane,0);
            check(from.lanes.every(p=>p.left>.127 && p.left<.873 && p.top>.5 && p.top<.6),'active choices on screen');
            check(from.rows.slice(0,3).every(row=>row.length===3 && row.every(p=>p.top>0 && p.top<1)),'approaching rows');
            check(Math.abs(landing.fx-next.fx)<1e-6 && Math.abs(landing.z-next.z)<1e-6,'continuous landing');
            check(landing.scroll>from.scroll && next.scroll===landing.scroll,'forward camera');
            for (const phase of [0,.16,.435,.71,.93,1]) {
              const f = snapshot(step,standing,lane,phase);
              check(f.shore.radius===start.shore.radius && f.shore.center===start.shore.center,'fixed shoreline');
              check(f.rows.length===count-step && f.rows.every((row,n)=>row.every((p,i)=>{
                const original = start.rows[step+n][i];
                const x=p.x+f.track, y=p.y+f.scroll;
                return Math.abs(original.x-x)<1e-6 && Math.abs(original.y-y)<1e-6 &&
                  Math.hypot(x,y-f.shore.center)+Math.max(p.rx,p.ry)<f.shore.radius;
              })),'fixed rows inside pond');
              if (phase===.435) check(Math.abs(f.travel-.5)<1e-6 && f.z>1.5 && f.pan>0 && f.pan<f.travel,'midflight camera lag');
              if (phase===.71) check(Math.hypot(f.fx-f.lanes[lane+1].x,f.fy-f.lanes[lane+1].y)<1e-6,'foot contact');
            }
          }
        }
      }
    }
  });
  await expect(choices).toHaveCount(3);
  await game.locator('[data-frog-close]').click();
});

test('bobbing art follows its own pad, a safe miss leaves the frog up and a fatal jump submerges both', async ({page}) => {
  const {game,choices} = await mount(page);
  const result = await page.evaluate(async () => {
    const {frame} = await import('/js/frog-pond-scene.js');
    const state = {step:2,standing:-1,count:6,lane:1,jump:0,shore:0,wrong:-1,miss:0};
    const pose = (changes={},t=.6) => frame(390,844,{...state,...changes},t);
    const bobbing = pose().lanes.every((p,i)=>Math.abs(p.bob-pose({},1.6).lanes[i].bob)>.001);
    const miss = pose({miss:.9,wrong:2,missed:new Set([2])});
    const landed = pose({sinking:true,jump:.71});
    const sunk = pose({sinking:true,jump:1.51});
    return {
      bobbing,
      safe:miss.z===pose().z && miss.lanes[2].sink===1 && miss.rows[1][2].sink===0,
      contact:landed.z>0 && landed.lanes[2].sink===0 && Math.abs(landed.fx-landed.lanes[2].x)<1e-6,
      gone:sunk.z< -2 && sunk.lanes[2].sink===1 && sunk.lanes[1].sink===0,
    };
  });
  expect(result).toEqual({bobbing:true,safe:true,contact:true,gone:true});
  if (!await game.evaluate(d=>d.classList.contains('no-webgl'))) {
    const positions = () => choices.locator('.ll-frog__tile').evaluateAll(nodes=>nodes.map(el=>el.getBoundingClientRect().top));
    const first = await positions();
    await expect.poll(async ()=>(await positions()).some((y,i)=>Math.abs(y-first[i])>1)).toBe(true);
  }
  const {miss}=await answers(page,choices);
  await loseCrossing(game,miss);
  await game.locator('[data-frog-close]').click();
});

test('all three lanes share the same leaf and card motion on a miss, a jump or a reveal', async ({page}) => {
  const {game} = await mount(page);
  const result = await page.evaluate(async () => {
    const {frame} = await import('/js/frog-pond-scene.js');
    const state = {step:1,count:6,standing:-1,lane:0,jump:0,shore:0,wrong:-1,miss:0};
    const row = changes => frame(390,844,{...state,...changes},.6).lanes;
    return [0,1,2].map(i => {
      const reveal = (i+1)%3, lane = i-1, missed = new Set([i]);
      const safe = row({wrong:i,miss:.4,missed})[i];
      const leaving = row({lane:reveal-1,jump:.075+.032*i+.85*.4})[i];
      const landed = row({lane,sinking:true,reveal,jump:.71+.86*.4})[i];
      const other = row({lane:(i+2)%3-1,sinking:true,reveal,jump:.52+.89*.4})[i];
      const final = row({lane,sinking:true,reveal,lost:true});
      return {
        moving: safe.sink>0 && safe.sink<1 && safe.card>0 && safe.card<1 && Math.abs(safe.roll)>0,
        matched: [leaving,landed,other].every(p=>['sink','tilt','roll','card','drop'].every(k=>Math.abs(p[k]-safe[k])<1e-6)),
        removed: row({missed})[i].card===1,
        revealed: final.every((p,j)=>p.sink===p.card && p.sink===(j===reveal ? 0 : 1)),
      };
    });
  });
  for (const lane of result) expect(lane).toEqual({moving:true,matched:true,removed:true,revealed:true});
  await game.locator('[data-frog-close]').click();
});

async function answers(page, choices) {
  const row = await imageChoices(choices);
  const clip = (await heard(page)).at(-1);
  const index = row.findIndex(word => word.audio === clip);
  expect(index).toBeGreaterThanOrEqual(0);
  return {hit: choices.nth(index), miss: choices.nth((index + 1) % 3)};
}

async function retryMistake(game, miss) {
  await miss.click();
  await expect(game).toHaveAttribute('data-state', 'ready');
  await expect(miss).toBeDisabled();
  await expect(miss).toHaveClass(/\bmissed\b/);
  await expect(game.locator('.ll-frog__choice.correct')).toHaveCount(0);
  expect(await game.evaluate(() => window.frogTest.phases.slice(-2))).toEqual(['wrong', 'ready']);
}

async function loseCrossing(game, miss) {
  await miss.click();
  await expect(game).toHaveAttribute('data-state', 'lost');
  expect(await game.evaluate(() => window.frogTest.phases.slice(-2))).toEqual(['sinking', 'lost']);
  await expect(game.locator('[role="status"]')).toHaveText('Into the water!');
  await expect(game.locator('[data-frog-again]')).toHaveAccessibleName('Play again');
}

for (const [profile, limit, answer] of [
  ['guests by default', undefined, 'picture'],
  ['older players', 1, 'word'],
]) {
  test(`the first wrong choice ends the crossing for ${profile} and reveals only the correct ${answer}`, async ({page}) => {
    await page.setViewportSize({width: 320, height: 568});
    await page.emulateMedia({reducedMotion: 'reduce'});
    const {game, choices, errors} = await mount(page, limit);
    const {hit, miss} = await answers(page, choices);
    const image = await hit.locator('img').getAttribute('src');
    const label = words.find(word => word.image === image).label;
    if (answer === 'word') {
      await game.locator('[data-frog-mode]').click();
      await expect(game.locator('.ll-frog__prompt img')).toHaveAttribute('src', image);
      await expect(hit).toHaveText(label);
    }
    await loseCrossing(game, miss);
    await expect(game.locator('[role="progressbar"]')).toHaveAttribute('aria-valuenow', '0');
    await expect(choices).toHaveCount(3);
    await expect(game.locator('.ll-frog__choice:visible')).toHaveCount(1);
    await expect(game.locator('.ll-frog__choice.correct')).toHaveCount(1);
    await expect(hit).toHaveClass(/\bcorrect\b/);
    await expect(hit).toBeDisabled();
    await expect(hit).toBeVisible();
    if (answer === 'word') {
      await expect(hit).toHaveText(label);
      await expect(hit.locator('.ll-frog__tile > span')).toBeVisible();
    } else {
      await expect(hit.locator('img')).toHaveAttribute('src', image);
      await expect(hit.locator('img')).toBeVisible();
      const prompt = words.find(word => word.image === image).audio;
      expect(await heard(page)).toEqual([prompt,prompt]);
      await game.locator('[data-frog-audio]').click();
      expect(await heard(page)).toEqual([prompt,prompt,prompt]);
    }
    const tile = hit.locator('.ll-frog__tile');
    await expect(tile).toBeInViewport({ratio: 0.98});
    const card = await tile.boundingBox();
    const notice = await game.locator('.ll-frog__notice').boundingBox();
    expect(card.x + card.width <= notice.x || notice.x + notice.width <= card.x ||
      card.y + card.height <= notice.y || notice.y + notice.height <= card.y).toBe(true);
    await game.locator('[data-frog-again]').click();
    await expect(game).toHaveAttribute('data-state', 'ready');
    await expect(game.locator('.ll-frog__choice:visible:enabled')).toHaveCount(3);
    await expect(game.locator('.ll-frog__choice.correct')).toHaveCount(0);
    await game.locator('[data-frog-close]').click();
    expect(errors).toEqual([]);
  });
}

test('middle players lose on a second miss across rows and recover their allowance on replay', async ({page}) => {
  await page.emulateMedia({reducedMotion: 'reduce'});
  const {game, choices, errors} = await mount(page, 2);
  const progress = game.locator('[role="progressbar"]');
  const first = await answers(page, choices);
  await retryMistake(game, first.miss);
  await expect(progress).toHaveAttribute('aria-valuenow', '0');
  await first.hit.click();
  await expect(progress).toHaveAttribute('aria-valuenow', '1');
  await expect(game).toHaveAttribute('data-state', 'ready');
  await expect(game.locator('.ll-frog__choice.missed')).toHaveCount(0);
  await loseCrossing(game, (await answers(page, choices)).miss);
  await expect(game.locator('.ll-frog__choice:visible')).toHaveCount(0);
  await expect(game.locator('.ll-frog__choice.correct')).toHaveCount(0);
  await expect(progress).toHaveAttribute('aria-valuenow', '1');
  await game.locator('[data-frog-again]').click();
  await expect(game).toHaveAttribute('data-state', 'ready');
  await expect(progress).toHaveAttribute('aria-valuenow', '0');
  await retryMistake(game, (await answers(page, choices)).miss);
  await game.locator('[data-frog-close]').click();
  expect(errors).toEqual([]);
});

test('youngest players can replay, retry both wrong pads and cross in six correct jumps', async ({page}) => {
  const {game, choices, errors} = await mount(page, 0);
  await expect(choices.locator('span.ll-frog__tile img')).toHaveCount(3);
  // Bobbing belongs to the artwork. Each button must keep receiving taps
  // at the same point, including when a slow renderer lowers its frame rate.
  await expect(choices.first()).toBeInViewport();
  const stable = await choices.evaluateAll(async buttons => {
    const frame = () => new Promise(resolve => requestAnimationFrame(resolve));
    await frame();
    const centers = buttons.map(button => {
      const {x, y, width, height} = button.getBoundingClientRect();
      return [x + width / 2, y + height / 2];
    });
    for (let i = 0; i < 6; i++) {
      await frame();
      for (const [index, button] of buttons.entries()) {
        const [cx, cy] = centers[index];
        const {x, y, width, height} = button.getBoundingClientRect();
        if (Math.hypot(cx - x - width / 2, cy - y - height / 2) > 0.1 ||
          !button.contains(document.elementFromPoint(cx, cy))) return false;
      }
    }
    return true;
  });
  expect(stable).toBe(true);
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
      for (const [index, word] of row.entries()) {
        if (word !== target) await retryMistake(game, choices.nth(index));
      }
      await expect(game.locator('.ll-frog__choice.missed:disabled')).toHaveCount(2);
      await expect(game.locator('[role="progressbar"]')).toHaveAttribute('aria-valuenow', '0');
      expect(await imageChoices(choices)).toEqual(row);
    } else if (step === 2) {
      await expect(game.locator('.ll-frog__choice:enabled')).toHaveCount(3);
      await retryMistake(game, choices.nth(row.findIndex(word => word !== target)));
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

test('without WebGL only the correct answer stays up after a loss', async ({page}) => {
  await page.addInitScript(() => { HTMLCanvasElement.prototype.getContext = () => null; });
  const {game, choices, errors} = await mount(page,1);
  const {hit,miss} = await answers(page,choices);
  await loseCrossing(game,miss);
  await expect(game).toHaveClass(/no-webgl/);
  await expect(hit).toBeVisible();
  await expect(hit).toHaveClass(/correct/);
  await expect(game.locator('.ll-frog__choice:visible')).toHaveCount(1);
  await game.locator('[data-frog-close]').click();
  expect(errors).toEqual([]);
});

test('no WebGL still permits a retry and clean keyboard exit', async ({page}) => {
  await page.addInitScript(() => { HTMLCanvasElement.prototype.getContext = () => null; });
  const {game, choices, errors} = await mount(page, 2);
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
  await loseCrossing(game,(await answers(page,choices)).miss);
  await expect(game).toHaveCSS('background-image',/lost\.webp/);
  await page.keyboard.press('Escape');
  await expect(game).toBeHidden();
  expect(errors).toEqual([]);
});

test('Frog Pond asks for eligible goal words first, then uses fresh words before repeats', async ({page}) => {
  await page.emulateMedia({reducedMotion:'reduce'});
  // The odd group has only two distinct labels, so its highest-ranked
  // candidate cannot make a safe row and must be skipped.
  const cards = words.slice(0, 6).filter(w => w.id !== 5).map(w => ({
    ...w, game_priority: ({1: 4, 6: 3, 4: 2})[w.id] || 0,
  }));
  const {game, choices} = await mount(page, 1, cards);
  for (const id of [6, 4, 2]) {
    await expect(game).toHaveAttribute('data-state', 'ready');
    expect((await heard(page)).at(-1)).toBe(words[id - 1].audio);
    await (await answers(page, choices)).hit.click();
  }
  await game.locator('[data-frog-close]').click();
});

test('an ended prompt can replay automatically after a miss without a second seek', async ({page}) => {
  await page.emulateMedia({reducedMotion: 'reduce'});
  const {game, choices, errors} = await mount(page);
  // WebKit may silently pause a finished recording when a scripted seek
  // competes with the implicit rewind performed by play().
  await page.evaluate(() => {
    const proto = HTMLMediaElement.prototype;
    const time = Object.getOwnPropertyDescriptor(proto, 'currentTime');
    window.frogTest.rewinds = [];
    Object.defineProperty(proto, 'ended', {get() { return this.src.includes('/words/'); }});
    Object.defineProperty(proto, 'currentTime', {
      get() { return this.ended ? 1 : time.get.call(this); },
      set(value) {
        if (this.ended) window.frogTest.rewinds.push(this.src);
        time.set.call(this, value);
      },
    });
  });
  const [prompt] = await heard(page);
  await loseCrossing(game, (await answers(page, choices)).miss);
  await game.locator('[data-frog-audio]').click();
  expect(await heard(page)).toEqual([prompt, prompt, prompt]);
  expect(await page.evaluate(() => window.frogTest.rewinds)).toEqual([]);
  await game.locator('[data-frog-close]').click();
  expect(errors).toEqual([]);
});

test('a blocked recording keeps taps and number keys inactive until playback starts', async ({page}) => {
  await page.emulateMedia({reducedMotion: 'reduce'});
  const {game, choices, errors} = await mount(page);
  await page.evaluate(() => {
    const original = HTMLMediaElement.prototype.play;
    HTMLMediaElement.prototype.play = function () {
      if (this.src.includes('/words/')) {
        HTMLMediaElement.prototype.play = original;
        return Promise.reject(new DOMException('Tap to play', 'NotAllowedError'));
      }
      return original.call(this);
    };
  });
  await (await answers(page, choices)).hit.click();
  const speaker = game.locator('[data-frog-audio]');
  await expect(speaker).toHaveClass(/waiting/);
  await expect(game.locator('.ll-frog__choice:disabled')).toHaveCount(3);
  await page.keyboard.press('1');
  await expect(game).toHaveAttribute('data-state', 'ready');
  await speaker.click();
  await expect(game.locator('.ll-frog__choice:enabled')).toHaveCount(3);
  await (await answers(page, choices)).hit.click();
  await expect(game.locator('[role="progressbar"]')).toHaveAttribute('aria-valuenow', '2');
  await game.locator('[data-frog-close]').click();
  expect(errors).toEqual([]);
});

test.describe('touch layouts', () => {
  test.use({hasTouch: true});
  test('the WebKit drawing buffer stays fixed while the pads and camera rotate together', async ({page}) => {
    await page.addInitScript(() => Object.defineProperty(navigator, 'vendor', {value: 'Apple Computer, Inc.'}));
    await page.setViewportSize({width: 390, height: 844});
    await page.emulateMedia({reducedMotion: 'reduce'});
    const {game, choices, errors} = await mount(page);
    const size = () => game.locator('canvas').first().evaluate(el => [el.width, el.height]);
    const initial = await size();
    expect(initial[0]).toBe(initial[1]);
    expect(initial[0]).toBeLessThanOrEqual(1024);
    for (const viewport of [{width: 844, height: 390}, {width: 390, height: 844}]) {
      await page.setViewportSize(viewport);
      await expect.poll(() => choices.evaluateAll(async (nodes, {width, height}) => {
        const {frame} = await import('/js/frog-pond-scene.js');
        const {lanes} = frame(width, height, {step:0,count:6,lane:0,jump:0,shore:0,wrong:-1,miss:0}, .6);
        return nodes.length === 3 && nodes.every((el, i) => {
          const box = el.getBoundingClientRect();
          return Math.abs(box.x + box.width / 2 - lanes[i].left * width) < 1 &&
            Math.abs(box.y + .98 * box.height - lanes[i].top * height) < 1;
        });
      }, viewport)).toBe(true);
      expect(await size()).toEqual(initial);
    }
    await (await answers(page, choices)).hit.tap();
    await expect(game.locator('[role="progressbar"]')).toHaveAttribute('aria-valuenow', '1');
    await game.locator('[data-frog-close]').tap();
    expect(errors).toEqual([]);
  });

  test('longer word choices and prompts fit after rotating a small phone', async ({page}) => {
    await page.setViewportSize({width: 320, height: 568});
    await page.emulateMedia({reducedMotion: 'reduce'});
    const phrases = words.map(word => ({...word, label: 'Do you usually eat breakfast in the morning? ' + (word.id % 6)}));
    const {game, choices, errors} = await mount(page, 1, phrases);
    const mode = game.locator('[data-frog-mode]');
    const tiles = choices.locator('.ll-frog__tile');
    const fits = nodes => nodes.length === 3 && nodes.every(el =>
      el.firstElementChild.offsetHeight <= el.clientHeight && el.firstElementChild.scrollWidth <= el.clientWidth);
    await mode.tap();
    await expect.poll(() => tiles.evaluateAll(fits)).toBe(true);
    await page.setViewportSize({width: 568, height: 320});
    await expect(game).toHaveCSS('height', '320px');
    await expect.poll(() => tiles.evaluateAll(fits)).toBe(true);
    await mode.tap();
    const prompt = game.locator('.ll-frog__prompt');
    await expect.poll(() => prompt.evaluate(el => el.scrollHeight <= el.clientHeight)).toBe(true);
    const box = await prompt.boundingBox();
    const progress = await game.locator('[role="progressbar"]').boundingBox();
    expect(box.y).toBeGreaterThan(progress.y + progress.height);
    expect(box.y + box.height).toBeLessThan((await choices.first().boundingBox()).y);
    await game.locator('[data-frog-close]').tap();
    expect(errors).toEqual([]);
  });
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
