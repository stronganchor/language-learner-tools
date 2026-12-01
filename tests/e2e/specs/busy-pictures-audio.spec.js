const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const controllerPath = path.join(root, 'js/busy-pictures-audio.js');
const playerUrl = 'https://busy-pictures-audio.test/';

async function mount(page, {permissionGranted = false, modelSaved = true, muted = false, sceneUI = false} = {}) {
  await page.route(playerUrl, route => route.fulfill({
    contentType: 'text/html',
    body: '<!doctype html><html lang="en"><button data-ll-busy-pictures-open>Open pictures</button></html>',
  }));
  await page.goto(playerUrl);
  await page.clock.install();
  await page.evaluate(({permissionGranted, modelSaved, muted}) => {
    window.played = [];
    window.effectsPlayed = [];
    window.pausedClips = [];
    window.targetsFound = [];
    window.micStates = [];
    window.captureRequests = 0;
    window.closedTracks = 0;
    window.micListening = false;
    window.clipDelays = new Set();
    window.Math.random = () => 0;
    window.Audio = class extends EventTarget {
      constructor(src = '') {
        super();
        this.src = src;
        this.paused = true;
        this.addEventListener('ended', () => { this.paused = true; });
      }
      play() {
        this.paused = false;
        if (this.src === 'effect-correct') {
          window.effectAudio = this;
          window.effectsPlayed.push(this.src);
        } else if (this.src && !this.src.startsWith('data:')) {
          window.playerAudio = this;
          window.played.push(this.src);
        }
        if (!window.clipDelays.has(this.src)) {
          queueMicrotask(() => this.dispatchEvent(new Event('ended')));
        }
        return Promise.resolve();
      }
      pause() {
        if (!this.paused) window.pausedClips.push(this.src);
        this.paused = true;
      }
      removeAttribute() {}
      load() {}
    };

    const permission = new EventTarget();
    permission.state = permissionGranted ? 'granted' : 'prompt';
    window.grantMic = () => {
      permission.state = 'granted';
      permission.dispatchEvent(new Event('change'));
    };
    Object.defineProperty(navigator, 'permissions', {value: {query: async () => permission}});
    localStorage.setItem('ll-tools:busy-pictures-mic:test', muted ? 'off' : 'on');
    window.LLToolsBusyPicturesMic = {
      isSupported: () => true,
      async start({onUtterance, signal}) {
        window.captureRequests++;
        let stopped = false;
        const stop = () => {
          if (stopped) return;
          stopped = true;
          window.micListening = false;
          window.closedTracks++;
        };
        signal.addEventListener('abort', stop);
        window.say = () => window.micListening && onUtterance({pcm: new Float32Array([0.1]), sampleRate: 48000});
        return {setListening(value) { window.micListening = value; }, stop};
      },
    };
    window.LLToolsBusyPicturesSpeech = {
      availability: async () => ({state: modelSaved ? 'ready' : 'download'}),
      prepare: async (_onProgress, {download}) => {
        window.downloadRequested = download;
      },
      match: async (utterance, targets, {signal, preferredId}) => {
        window.inspected = {ids: targets.map(target => target.id), sampleRate: utterance.sampleRate, preferredId};
        if (window.blockRecognition) {
          return new Promise(resolve => signal.addEventListener('abort', () => resolve(), {once: true}));
        }
        return window.speechMatch;
      },
    };
    window.chair = {id: 1, title: 'Chair', audioUrl: 'isolation-chair', introductionUrl: 'intro-chair',
      questionUrl: 'question-chair', recording_ipa: 'chair'};
    window.desk = {id: 2, title: 'Desk', audioUrl: 'isolation-desk', introductionUrl: 'intro-desk',
      questionUrl: 'question-desk', recording_ipa: 'desk'};
    window.sceneTargets = [window.chair];
  }, {permissionGranted, modelSaved, muted});
  await page.addScriptTag({path: controllerPath});
  if (sceneUI) return;
  await page.evaluate(() => {
    window.player = window.LLToolsBusyPicturesAudio.create({
      text: {matched: 'You found %s!', audioFailed: 'Playback failed'},
      yesUrl: 'yes',
      noUrl: 'no',
      correctSoundUrl: 'effect-correct',
      micKey: 'test',
      getTargets: () => window.sceneTargets,
      onTarget: (id, state) => window.targetsFound.push([id, state]),
      onStatus: () => {},
      onMicState: state => window.micStates.push(state.state),
    });
    window.player.open();
    window.player.sceneChanged();
  });
}

test('taps alternate clips until an idle question waits for an unprompted answer', async ({page}) => {
  await mount(page);
  for (const [index, clip] of ['isolation-chair', 'intro-chair', 'isolation-chair'].entries()) {
    await page.evaluate(() => window.player.selectTarget(window.chair));
    await expect.poll(() => page.evaluate(number => window.played[number], index)).toBe(clip);
  }
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([
    'isolation-chair', 'intro-chair', 'isolation-chair', 'question-chair'
  ]);
  await page.evaluate(() => window.player.activity());
  await page.clock.runFor(12000);
  expect(await page.evaluate(() => window.played.length)).toBe(4);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[1, 'tap'], [1, 'tap'], [1, 'tap']]);
  await page.evaluate(() => window.player.selectTarget(window.chair));
  await expect.poll(() => page.evaluate(() => window.played.slice(-2))).toEqual(['yes', 'intro-chair']);
  expect(await page.evaluate(() => window.targetsFound.at(-1))).toEqual([1, 'match']);
});

test('an early correct tap celebrates once while the question finishes before verbal feedback', async ({page}) => {
  await mount(page);
  await page.evaluate(() => {
    window.sceneTargets.push(window.desk);
    window.clipDelays.add('question-chair');
    window.clipDelays.add('yes');
    window.clipDelays.add('effect-correct');
  });
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);
  await page.evaluate(() => {
    window.player.activity();
    window.player.selectTarget(window.desk);
  });
  expect(await page.evaluate(() => window.targetsFound)).toEqual([]);
  expect(await page.evaluate(() => window.effectsPlayed)).toEqual([]);
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair']);
  await page.evaluate(() => {
    window.player.activity();
    window.player.selectTarget(window.chair);
    window.player.activity();
    window.player.selectTarget(window.chair);
    window.player.activity();
    window.player.selectTarget(window.desk);
  });
  await expect.poll(() => page.evaluate(() => window.effectsPlayed)).toEqual(['effect-correct']);
  expect(await page.evaluate(() => window.effectAudio !== window.playerAudio)).toBe(true);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[1, 'match']]);
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair']);
  expect(await page.evaluate(() => window.pausedClips)).not.toContain('question-chair');
  expect(await page.evaluate(() => window.player.canNavigate())).toBe(false);

  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'yes']);
  await page.evaluate(() => {
    window.player.activity();
    window.player.selectTarget(window.desk);
  });
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair', 'yes']);
  expect(await page.evaluate(() => window.pausedClips)).not.toContain('yes');
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'yes', 'intro-chair']);
  expect(await page.evaluate(() => window.player.canNavigate())).toBe(false);
  await page.evaluate(() => window.effectAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => ({
    played: window.played, effects: window.effectsPlayed, canNavigate: window.player.canNavigate(),
  }))).toEqual({
    played: ['question-chair', 'yes', 'intro-chair'], effects: ['effect-correct'], canNavigate: true,
  });
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[1, 'match']]);
});

test('rapid exploration taps leave the current recording and the next tap variant intact', async ({page}) => {
  await mount(page);
  await page.evaluate(() => {
    window.sceneTargets.push(window.desk);
    window.clipDelays.add('isolation-chair');
    window.player.activity();
    window.player.selectTarget(window.chair);
  });
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['isolation-chair']);
  await page.evaluate(() => {
    for (const target of [window.chair, window.desk, window.chair]) {
      window.player.activity();
      window.player.selectTarget(target);
    }
  });
  expect(await page.evaluate(() => window.played)).toEqual(['isolation-chair']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[1, 'tap']]);
  expect(await page.evaluate(() => window.pausedClips)).not.toContain('isolation-chair');
  expect(await page.evaluate(() => window.player.canNavigate())).toBe(false);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.player.canNavigate())).toBe(true);
  await page.evaluate(() => window.player.selectTarget(window.chair));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['isolation-chair', 'intro-chair']);
});

test('wrong taps during the initial question or its replay do not start another response', async ({page}) => {
  await mount(page);
  await page.evaluate(() => {
    window.sceneTargets.push(window.desk);
    window.clipDelays.add('question-chair');
    window.clipDelays.add('intro-desk');
    window.tapDesk = () => {
      window.player.activity();
      window.player.selectTarget(window.desk);
    };
  });
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);
  await page.evaluate(() => window.tapDesk());
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair']);

  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.player.canNavigate())).toBe(true);
  await page.evaluate(() => window.tapDesk());
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'no', 'intro-desk']);
  await page.evaluate(() => window.tapDesk());
  expect(await page.evaluate(() => window.pausedClips)).not.toContain('intro-desk');
  expect(await page.evaluate(() => window.player.canNavigate())).toBe(false);

  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'no', 'intro-desk', 'question-chair']);
  await page.evaluate(() => window.tapDesk());
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair', 'no', 'intro-desk', 'question-chair']);
  expect(await page.evaluate(() => window.pausedClips)).not.toContain('question-chair');
  expect(await page.evaluate(() => window.targetsFound)).toEqual([]);
  expect(await page.evaluate(() => window.effectsPlayed)).toEqual([]);
  expect(await page.evaluate(() => window.player.canNavigate())).toBe(false);
  await page.evaluate(() => window.player.selectTarget(window.chair));
  await expect.poll(() => page.evaluate(() => window.effectsPlayed)).toEqual(['effect-correct']);
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair', 'no', 'intro-desk', 'question-chair']);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([
    'question-chair', 'no', 'intro-desk', 'question-chair', 'yes', 'intro-chair',
  ]);
});

test('the exit stays in the current scene during a question and works after narration', async ({page}) => {
  await page.emulateMedia({reducedMotion: 'reduce'});
  await mount(page, {sceneUI: true});
  await page.evaluate(() => {
    HTMLElement.prototype.requestFullscreen = undefined;
    const imageUrl = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="400"/>');
    window.llToolsBusyPictures = {
      scenes: [
        {id: 'room', title: 'Room', imageUrl, width: 600, height: 400, learnedCount: 1,
          targets: [{...window.chair, label: 'Chair', box: [15, 30, 25, 30]}],
          exit: {box: [65, 30, 20, 40], label: 'Next room', nextId: 'study'}},
        {id: 'study', title: 'Study', imageUrl, width: 600, height: 400,
          targets: [{...window.desk, label: 'Desk', box: [15, 30, 25, 30]}]},
      ],
      text: {title: 'Busy Pictures', listen: 'Explore the picture', loading: 'Loading', close: 'Close', next: 'Next scene',
        enableMic: 'Enable microphone', audioFailed: 'Playback failed'},
    };
    window.clipDelays.add('question-chair');
  });
  await page.addStyleTag({path: path.join(root, 'css/busy-pictures.css')});
  await page.addScriptTag({path: path.join(root, 'js/busy-pictures.js')});
  await page.getByRole('button', {name: 'Open pictures'}).click();
  const exit = page.getByRole('button', {name: 'Next room'});
  await expect(exit).toBeVisible();
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);
  await exit.click();
  await expect(exit).toBeVisible();
  expect(await page.evaluate(() => window.pausedClips)).not.toContain('question-chair');
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await exit.click();
  await expect(page.getByRole('button', {name: 'Desk'})).toBeVisible();
});

test('each wrong tap names the selected object and repeats the same question', async ({page}) => {
  await mount(page);
  await page.evaluate(() => {
    window.sceneTargets.push(window.desk);
    window.clipDelays.add('intro-desk');
  });
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([]);
  await page.evaluate(() => window.player.selectTarget(window.desk));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'no', 'intro-desk']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([]);
  await page.evaluate(() => {
    window.clipDelays.delete('intro-desk');
    window.playerAudio.dispatchEvent(new Event('ended'));
  });
  await page.clock.runFor(6000);
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair', 'no', 'intro-desk', 'question-chair']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([]);
  await page.evaluate(() => window.player.selectTarget(window.desk));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([
    'question-chair', 'no', 'intro-desk', 'question-chair', 'no', 'intro-desk', 'question-chair'
  ]);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([]);
  await page.evaluate(() => window.player.selectTarget(window.chair));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([
    'question-chair', 'no', 'intro-desk', 'question-chair', 'no', 'intro-desk', 'question-chair', 'yes', 'intro-chair'
  ]);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[1, 'match']]);
});

test('changing scenes interrupts the previous question and waits for the new scene', async ({page}) => {
  await mount(page);
  await page.evaluate(() => { window.clipDelays.add('question-chair'); });
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);
  await page.evaluate(() => {
    window.player.cancel();
    window.sceneTargets = [window.desk];
  });
  await page.clock.runFor(7500);
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair']);
  await page.evaluate(() => window.player.sceneChanged());
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'question-desk']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([]);
});


test('hands-free speech matches objects only after consent and ignores the game audio', async ({page}) => {
  await mount(page);
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('off');
  expect(await page.evaluate(() => window.captureRequests)).toBe(0);
  await page.evaluate(() => {
    window.grantMic();
    window.sceneTargets.push(window.desk);
    window.clipDelays.add('intro-desk');
    window.speechMatch = {id: 2, grade: 'close'};
  });
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  await page.evaluate(() => window.say());
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['yes', 'intro-desk']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[2, 'match']]);
  expect(await page.evaluate(() => window.inspected)).toEqual({ids: [1, 2], sampleRate: 48000});
  expect(await page.evaluate(() => window.micListening)).toBe(false);
  expect(await page.evaluate(() => window.say())).toBe(false);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await page.clock.runFor(300);
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
});

test('speech answers pending questions and muting persists across game launches', async ({page}) => {
  await mount(page, {permissionGranted: true});
  await page.evaluate(() => window.sceneTargets.push(window.desk));
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  await page.clock.runFor(5600);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  await page.evaluate(() => {
    window.speechMatch = {id: 2, grade: 'right'};
    window.say();
  });
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'no', 'intro-desk', 'question-chair']);
  expect(await page.evaluate(() => window.inspected.preferredId)).toBe(1);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([]);
  await page.clock.runFor(300);
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  await page.evaluate(() => {
    window.speechMatch = {id: 1, grade: 'right'};
    window.say();
  });
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([
    'question-chair', 'no', 'intro-desk', 'question-chair', 'yes', 'intro-chair'
  ]);
  await page.evaluate(() => window.player.toggleMic());
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('off');
  expect(await page.evaluate(() => window.closedTracks)).toBe(1);
  expect(await page.evaluate(() => localStorage.getItem('ll-tools:busy-pictures-mic:test'))).toBe('off');
  await page.evaluate(() => {
    window.player.close();
    window.player.open();
    window.player.sceneChanged();
  });
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('off');
  expect(await page.evaluate(() => window.captureRequests)).toBe(1);
});

test('a new model requires a direct toggle, and hiding the page releases capture', async ({page}) => {
  await mount(page, {permissionGranted: true, modelSaved: false});
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('download');
  expect(await page.evaluate(() => window.captureRequests)).toBe(0);
  await page.evaluate(() => window.player.toggleMic());
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  expect(await page.evaluate(() => window.downloadRequested)).toBe(true);
  await page.evaluate(() => {
    Object.defineProperty(document, 'hidden', {value: true, configurable: true});
    window.player.cancel();
  });
  expect(await page.evaluate(() => window.closedTracks)).toBe(1);
  expect(await page.evaluate(() => window.micListening)).toBe(false);
});

test('a manual tap cancels an in-flight recognition without replaying it', async ({page}) => {
  await mount(page, {permissionGranted: true});
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  await page.evaluate(() => {
    window.blockRecognition = true;
    window.say();
  });
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(false);
  await page.evaluate(() => window.player.selectTarget(window.chair));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['isolation-chair']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[1, 'tap']]);
});
