const {test, expect} = require('@playwright/test');
const path = require('node:path');

const controllerPath = path.resolve(__dirname, '../../../js/busy-pictures-audio.js');
const playerUrl = 'https://busy-pictures-audio.test/';

async function mount(page, {permissionGranted = false, modelSaved = true, muted = false} = {}) {
  await page.route(playerUrl, route => route.fulfill({contentType: 'text/html', body: '<!doctype html><html lang="en"></html>'}));
  await page.goto(playerUrl);
  await page.clock.install();
  await page.evaluate(({permissionGranted, modelSaved, muted}) => {
    window.played = [];
    window.targetsFound = [];
    window.micStates = [];
    window.captureRequests = 0;
    window.closedTracks = 0;
    window.micListening = false;
    window.clipDelays = new Set();
    window.Math.random = () => 0;
    window.Audio = class extends EventTarget {
      constructor() {
        super();
        window.playerAudio = this;
      }
      play() {
        if (!this.src.startsWith('data:')) window.played.push(this.src);
        if (!window.clipDelays.has(this.src)) {
          queueMicrotask(() => this.dispatchEvent(new Event('ended')));
        }
        return Promise.resolve();
      }
      pause() {}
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
  await page.evaluate(() => {
    window.player = window.LLToolsBusyPicturesAudio.create({
      text: {matched: 'You found %s!', audioFailed: 'Playback failed'},
      yesUrl: 'yes',
      noUrl: 'no',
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
