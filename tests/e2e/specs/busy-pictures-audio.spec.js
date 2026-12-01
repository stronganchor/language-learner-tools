const {test, expect} = require('@playwright/test');
const path = require('node:path');

const controllerPath = path.resolve(__dirname, '../../../js/busy-pictures-audio.js');
const playerUrl = 'https://busy-pictures-audio.test/';

async function mount(page) {
  await page.route(playerUrl, route => route.fulfill({contentType: 'text/html', body: '<!doctype html><html lang="en"></html>'}));
  await page.goto(playerUrl);
  await page.clock.install();
  await page.evaluate(() => {
    window.played = [];
    window.targetsFound = [];
    window.micStates = [];
    window.captureRequests = 0;
    window.closedTracks = 0;
    window.delayQuestions = false;
    window.Audio = class extends EventTarget {
      play() {
        if (!this.src.startsWith('data:')) window.played.push(this.src);
        if (!(window.delayQuestions && this.src.startsWith('question-'))) {
          queueMicrotask(() => this.dispatchEvent(new Event('ended')));
        }
        return Promise.resolve();
      }
      pause() {}
      removeAttribute() {}
      load() {}
    };

    const permission = new EventTarget();
    permission.state = 'prompt';
    Object.defineProperty(navigator, 'permissions', {value: {query: async () => permission}});
    Object.defineProperty(navigator, 'mediaDevices', {value: {getUserMedia: async () => {
      window.captureRequests++;
      permission.state = 'granted';
      permission.dispatchEvent(new Event('change'));
      return {getTracks: () => [{stop: () => window.closedTracks++}]};
    }}});
    window.MediaRecorder = class extends EventTarget {
      start() { this.state = 'recording'; }
      stop() {
        this.state = 'inactive';
        queueMicrotask(() => {
          this.dispatchEvent(Object.assign(new Event('dataavailable'), {data: new Blob(['voice'])}));
          this.dispatchEvent(new Event('stop'));
        });
      }
    };
    window.LLToolsBusyPicturesSpeech = {
      availability: async () => ({state: 'ready'}),
      prepare: async () => {},
      match: async (_blob, targets, {expectedId}) => {
        window.inspected = {ids: targets.map(target => target.id), expectedId};
        return window.speechMatch;
      },
    };
    window.chair = {id: 1, title: 'Chair', audioUrl: 'isolation-chair', introductionUrl: 'intro-chair',
      questionUrl: 'question-chair', recording_ipa: 'chair'};
    window.desk = {id: 2, title: 'Desk', audioUrl: 'isolation-desk', introductionUrl: 'intro-desk',
      questionUrl: 'question-desk', recording_ipa: 'desk'};
    window.sceneTargets = [window.chair];
  });
  await page.addScriptTag({path: controllerPath});
  await page.evaluate(() => {
    window.player = window.LLToolsBusyPicturesAudio.create({
      text: {matched: 'You found %s!', enableMic: 'Enable microphone', audioFailed: 'Playback failed'},
      yesUrl: 'yes',
      getTargets: () => window.sceneTargets,
      onTarget: (id, state) => window.targetsFound.push([id, state]),
      onStatus: () => {},
      onMicState: state => window.micStates.push(state.state),
    });
    window.player.open();
    window.player.sceneChanged();
  });
}

test('taps alternate clips, then one idle question replays the answer in order', async ({page}) => {
  await mount(page);
  for (const [index, clip] of ['isolation-chair', 'intro-chair', 'isolation-chair'].entries()) {
    await page.evaluate(() => window.player.selectTarget(window.chair));
    await expect.poll(() => page.evaluate(number => window.played[number], index)).toBe(clip);
  }
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([
    'isolation-chair', 'intro-chair', 'isolation-chair', 'question-chair', 'yes', 'intro-chair'
  ]);
  await page.clock.runFor(12000);
  expect(await page.evaluate(() => window.played.length)).toBe(6);
});

test('changing scenes interrupts the previous question and waits for the new scene', async ({page}) => {
  await mount(page);
  await page.evaluate(() => { window.delayQuestions = true; });
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);
  await page.evaluate(() => {
    window.player.cancel();
    window.sceneTargets = [window.desk];
    window.delayQuestions = false;
  });
  await page.clock.runFor(7500);
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair']);
  await page.evaluate(() => window.player.sceneChanged());
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'question-desk', 'yes', 'intro-desk']);
});

test('holding never requests permission and only an accepted answer for that target gets yes and introduction', async ({page}) => {
  await mount(page);
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('enable');
  expect(await page.evaluate(() => window.player.startHold(window.chair))).toBe(false);
  expect(await page.evaluate(() => window.captureRequests)).toBe(0);

  await page.evaluate(() => window.player.speak());
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('ready');
  expect(await page.evaluate(() => window.captureRequests)).toBe(1);

  expect(await page.evaluate(() => {
    window.speechMatch = {id: 1, grade: 'close'};
    return window.player.startHold(window.chair);
  })).toBe(true);
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('recording');
  await page.evaluate(() => window.player.stopHold());
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['yes', 'intro-chair']);
  expect(await page.evaluate(() => window.targetsFound.at(-1))).toEqual([1, 'match']);
  expect(await page.evaluate(() => window.inspected)).toEqual({ids: [1], expectedId: 1});

  await page.evaluate(() => {
    window.speechMatch = {id: 2, grade: 'right'};
    window.player.startHold(window.chair);
  });
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('recording');
  await page.evaluate(() => window.player.stopHold());
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['yes', 'intro-chair', 'isolation-chair']);
  expect(await page.evaluate(() => window.closedTracks)).toBe(3);
});
