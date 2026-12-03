const {test, expect} = require('@playwright/test');
const path = require('node:path');

const root = path.resolve(__dirname, '../../..');
const controllerPath = path.join(root, 'js/busy-pictures-audio.js');
const playerUrl = 'https://busy-pictures-audio.test/';

async function mount(page, {permissionGranted = false, modelSaved = true, muted = false, sceneUI = false, signedIn = false} = {}) {
  await page.route(playerUrl, route => route.fulfill({
    contentType: 'text/html',
    body: '<!doctype html><html lang="en"><meta name="viewport" content="width=device-width,initial-scale=1"><button data-ll-busy-pictures-open>Open pictures</button></html>',
  }));
  await page.goto(playerUrl);
  await page.clock.install();
  await page.evaluate(({permissionGranted, modelSaved, muted, signedIn}) => {
    window.played = [];
    window.effectsPlayed = [];
    window.audioMix = [];
    window.pausedClips = [];
    window.targetsFound = [];
    window.micStates = [];
    window.captureRequests = 0;
    window.closedTracks = 0;
    window.micListening = false;
    window.clipDelays = new Set();
    window.clipRejections = new Set();
    window.progressEvents = [];
    window.progressConfig = {wordsetId: 55, categoryIds: [11, 12, 13], signedIn};
    const track = (type, event) => {
      window.progressEvents.push({type, ...event});
      return 'progress-' + window.progressEvents.length;
    };
    window.LLFlashcards = {ProgressTracker: {
      setContext() {},
      trackWordExposure: event => track('exposure', event),
      trackWordOutcome: event => track('outcome', event),
      flush: async () => {},
    }};
    window.Math.random = () => 0;
    window.Audio = class extends EventTarget {
      constructor(src = '') {
        super();
        this.src = src;
        this.volume = 1;
        this.muted = false;
        this.paused = true;
        this.ended = false;
        this.currentTime = 0;
        this.duration = 4;
        this.addEventListener('ended', () => {
          this.paused = true;
          this.ended = true;
          this.currentTime = this.duration;
        });
        this.addEventListener('error', () => { this.paused = true; });
      }
      play() {
        this.paused = false;
        this.ended = false;
        if (this.src && !this.src.startsWith('data:')) {
          window.audioMix.push([this.src, this.volume, this.muted]);
        }
        if (this.src === 'effect-correct') {
          window.effectAudio = this;
          window.effectsPlayed.push(this.src);
        } else if (this.src && !this.src.startsWith('data:')) {
          window.playerAudio = this;
          window.played.push(this.src);
        }
        if (window.clipRejections.has(this.src)) {
          this.paused = true;
          return Promise.reject(new Error('Playback failed'));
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
      questionUrl: 'question-chair', recording_ipa: 'chair', categoryId: 11, categoryName: 'Furniture',
      isNew: true, practiceRecordingTypes: ['isolation', 'introduction', 'question']};
    window.desk = {id: 2, title: 'Desk', audioUrl: 'isolation-desk', introductionUrl: 'intro-desk',
      questionUrl: 'question-desk', recording_ipa: 'desk', categoryId: 12, categoryName: 'Office',
      isNew: false, practiceRecordingTypes: ['isolation', 'introduction', 'question']};
    window.lamp = {id: 3, title: 'Lamp', audioUrl: 'isolation-lamp', introductionUrl: 'intro-lamp',
      questionUrl: 'question-lamp', recording_ipa: 'lamp', categoryId: 13, categoryName: 'Lights',
      isNew: false, practiceRecordingTypes: ['isolation', 'introduction', 'question']};
    window.sceneTargets = [window.chair];
  }, {permissionGranted, modelSaved, muted, signedIn});
  await page.addScriptTag({path: controllerPath});
  if (sceneUI) return;
  await page.evaluate(() => {
    window.player = window.LLToolsBusyPicturesAudio.create({
      text: {matched: 'You found %s!', audioFailed: 'Playback failed'},
      yesUrl: 'yes',
      noUrl: 'no',
      correctSoundUrl: 'effect-correct',
      transitionSoundUrl: 'effect-transition',
      micKey: 'test',
      progress: window.progressConfig,
      getTargets: () => window.sceneTargets,
      onTarget: (id, state) => window.targetsFound.push([id, state]),
      onStatus: () => {},
      onMicState: state => window.micStates.push(state.state),
    });
    window.player.open();
    window.player.sceneChanged();
  });
}

const progressEvents = page => page.evaluate(() => window.progressEvents);

function voicePracticeEvents(wordId, recordingType) {
  const payload = {game_slug: 'busy-pictures', recording_type: recordingType,
    available_recording_types: ['isolation', 'introduction', 'question']};
  const details = {mode: 'practice', wordId, wordsetId: 55, payload};
  return [
    {...details, type: 'exposure'},
    {...details, type: 'outcome', isCorrect: true, hadWrongBefore: false},
  ];
}

async function speakMatch(page, id, grade, aliasId) {
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  const count = await page.evaluate(() => window.targetsFound.length);
  await page.evaluate(({id, grade, aliasId}) => {
    window.speechMatch = {id, grade, aliasId};
    window.say();
  }, {id, grade, aliasId});
  await expect.poll(() => page.evaluate(() => window.targetsFound.length)).toBe(count + 1);
  await page.clock.runFor(300);
}

test('the exit cue waits for narration and keeps the microphone quiet across the scene change', async ({page}) => {
  await mount(page, {permissionGranted: true});
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  await page.evaluate(() => {
    window.clipDelays.add('isolation-chair');
    window.clipDelays.add('effect-transition');
    window.player.selectTarget(window.chair);
  });
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['isolation-chair']);
  await page.evaluate(() => window.player.playTransition());
  expect(await page.evaluate(() => window.played)).toEqual(['isolation-chair']);

  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.player.canNavigate())).toBe(true);
  await page.evaluate(() => {
    window.player.playTransition();
    window.player.cancel();
    window.player.sceneChanged();
  });
  await expect.poll(() => page.evaluate(() => [window.playerAudio.src, window.playerAudio.paused, window.micListening]))
    .toEqual(['effect-transition', false, false]);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
});

test('the exit cue yields immediately to a vocabulary recording and stops if the game closes', async ({page}) => {
  await mount(page);
  const audiblePauses = () => page.evaluate(() => window.pausedClips.filter(clip => !clip.startsWith('data:')));
  await page.evaluate(() => {
    window.clipDelays.add('effect-transition');
    window.player.playTransition();
    window.player.selectTarget(window.desk);
  });
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['effect-transition', 'isolation-desk']);
  expect(await audiblePauses()).toEqual(['effect-transition']);
  await expect.poll(() => page.evaluate(() => window.player.canNavigate())).toBe(true);

  await page.evaluate(() => {
    window.player.playTransition();
    window.player.close();
  });
  expect(await audiblePauses()).toEqual(['effect-transition', 'effect-transition']);
});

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
  expect(await progressEvents(page)).toEqual([]);
});

test('an early correct tap celebrates once while the question finishes before verbal feedback', async ({page}) => {
  await mount(page, {signedIn: true});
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
  expect(await progressEvents(page)).toEqual([]);
  await page.evaluate(() => {
    window.playerAudio.currentTime = 1;
    window.player.activity();
    window.player.selectTarget(window.chair);
    window.player.activity();
    window.player.selectTarget(window.chair);
    window.player.activity();
    window.player.selectTarget(window.desk);
  });
  await expect.poll(() => page.evaluate(() => window.effectsPlayed)).toEqual(['effect-correct']);
  expect(await page.evaluate(() => window.effectAudio !== window.playerAudio)).toBe(true);
  expect(await page.evaluate(() => window.audioMix)).toEqual([
    ['question-chair', 1, false], ['effect-correct', 1, false],
  ]);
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
  expect(await page.evaluate(() => window.audioMix.slice(-2))).toEqual([
    ['yes', 1, false], ['intro-chair', 1, false],
  ]);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[1, 'match']]);
  expect(await progressEvents(page)).toMatchObject([
    {type: 'exposure', mode: 'practice', wordId: 1, categoryId: 11, categoryName: 'Furniture',
      wordsetId: 55, payload: {game_slug: 'busy-pictures'}},
    {type: 'outcome', mode: 'practice', wordId: 1, wordsetId: 55, isCorrect: true, hadWrongBefore: false,
      payload: {game_slug: 'busy-pictures', recording_type: 'question',
        available_recording_types: ['isolation', 'introduction', 'question'], answered_before_audio_end: true,
        audio_progress_ratio: .25}},
  ]);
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

test('successful exploration playback credits a new word once for the page', async ({page}) => {
  await mount(page, {signedIn: true});
  await page.evaluate(() => {
    window.sceneTargets.push(window.desk);
    window.clipRejections.add('isolation-chair');
    window.player.selectTarget(window.chair);
  });
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['isolation-chair']);
  await expect.poll(() => page.evaluate(() => window.player.canNavigate())).toBe(true);
  expect(await progressEvents(page)).toEqual([]);
  await page.evaluate(() => {
    window.clipRejections.delete('isolation-chair');
    window.player.selectTarget(window.chair);
  });
  await expect.poll(() => progressEvents(page)).toMatchObject([
    {type: 'exposure', mode: 'listening', wordId: 1, categoryId: 11, categoryName: 'Furniture',
      wordsetId: 55, payload: {game_slug: 'busy-pictures'}},
  ]);

  await page.evaluate(() => window.player.selectTarget(window.desk));
  await expect.poll(() => page.evaluate(() => window.played.at(-1))).toBe('isolation-desk');
  await expect.poll(() => page.evaluate(() => window.player.canNavigate())).toBe(true);
  await page.evaluate(() => {
    window.player.close();
    window.player.open();
    window.player.sceneChanged();
    window.player.selectTarget(window.chair);
  });
  await expect.poll(() => page.evaluate(() => window.played.at(-1))).toBe('isolation-chair');
  await expect.poll(() => page.evaluate(() => window.player.canNavigate())).toBe(true);
  expect(await progressEvents(page)).toHaveLength(1);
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

async function openSceneUI(page) {
  await page.addStyleTag({path: path.join(root, 'css/busy-pictures.css')});
  await page.addScriptTag({path: path.join(root, 'js/busy-pictures.js')});
  await page.getByRole('button', {name: 'Open pictures'}).click();
}

const crowSound = playerUrl + 'rooster.mp3';
const crowPhrase = playerUrl + 'crow-phrase.mp3';

async function openRoosterScene(page, {reduced = false, microphone = false, phone = false} = {}) {
  await page.setViewportSize(phone ? {width: 680, height: 320} : {width: 900, height: 600});
  await page.emulateMedia({reducedMotion: reduced ? 'reduce' : 'no-preference'});
  await mount(page, {sceneUI: true, signedIn: true, permissionGranted: microphone});
  await page.evaluate(({soundUrl, actionUrl, phone}) => {
    HTMLElement.prototype.requestFullscreen = undefined;
    // A hoof sits in the gap between the bird's tail and neck. Stripes make any displacement visible.
    const bird = [[264,156],[306,168],[318,124],[330,118],[345,120],[360,136],[335,148],
      [336,188],[315,200],[311,220],[303,220],[301,200],[283,192],[264,174]];
    const crest = [[328,119],[330,106],[335,113],[340,107],[344,120]];
    const art = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="400">'
      + '<defs><pattern id="grass" patternUnits="userSpaceOnUse" width="6" height="6"><rect width="6" height="6" fill="#71a458"/><path d="M0 2h6" stroke="#40602e"/></pattern>'
      + '<pattern id="feathers" patternUnits="userSpaceOnUse" width="8" height="8"><rect width="8" height="8" fill="#c84f20"/><path d="M0 4h8" stroke="#ffb044" stroke-width="3"/></pattern></defs>'
      + '<rect width="600" height="400" fill="url(#grass)"/><path d="M282 120h10v23l5 3v8h-20v-6l5-5z" fill="#544d46"/>'
      + '<path d="M277 150h20m-15-8h10" stroke="#e9ddcb" stroke-width="2"/>'
      + '<polygon points="' + bird.join(' ') + '" fill="url(#feathers)"/><polygon points="' + crest.join(' ') + '" fill="#be2121"/></svg>';
    const scene = {imageUrl: 'data:image/svg+xml,' + encodeURIComponent(art), width: 600, height: 400};
    const outline = points => points.map(([x, y]) => [x / scene.width, y / scene.height]);
    // A tight authored mask follows the crest into the neck instead of tracing the whole bird.
    const neckOutline = phone ? outline([...crest, [339,135], [332,158], [323,161], [322,140], [325,125]]) : undefined;
    const hen = {id: 2499, label: 'Hen', title: 'Hen', box: [20,35,12,22], audioUrl: 'hen', introductionUrl: 'intro-hen', questionUrl: 'question-hen'};
    const rooster = {id: 2664, label: 'Rooster', title: 'Rooster', regions: [
      {instance: 1, outline: outline(bird)}, {instance: 1, outline: outline(crest)},
    ], audioUrl: 'rooster-noun', introductionUrl: 'intro-rooster', categoryId: 11, isNew: true};
    window.llToolsBusyPictures = {
      scenes: [
        {...scene, id: 'farmyard', title: 'Farmyard', learnedCount: 1, targets: [hen, rooster],
          tapEffect: {type: 'rooster-crow', wordId: 2664, soundUrl, actionUrl, neckOutline},
          exit: {box: [74,30,15,35], label: 'Visit garden', nextId: 'garden'}},
        {...scene, id: 'garden', title: 'Garden', targets: [hen],
          exit: {box: [74,30,15,35], label: 'Visit farmyard', nextId: 'farmyard'}},
      ],
      progress: window.progressConfig, yesUrl: 'yes', noUrl: 'no', correctSoundUrl: 'effect-correct',
      text: {title: 'Busy Pictures', close: 'Close', next: 'Next', listen: 'Explore', matched: 'You found %s!'},
    };
  }, {soundUrl: crowSound, actionUrl: crowPhrase, phone});
  await page.addScriptTag({path: path.join(root, 'js/busy-pictures-effects.js')});
  await openSceneUI(page);
  return page.getByRole('button', {name: 'Rooster', exact: true}).first();
}

test('the first rooster tap animates and plays the crow, noun and action once without interrupting the recording', async ({page}) => {
  const rooster = await openRoosterScene(page);
  await page.evaluate(url => window.clipDelays.add(url), crowSound);
  await rooster.click();
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([crowSound]);
  await expect(page.locator('.ll-busy-rooster')).toBeVisible();
  await expect(page.locator('.ll-busy-glow--tap')).toHaveCount(0);
  await rooster.click();
  await page.getByRole('button', {name: 'Hen', exact: true}).click();
  expect(await page.evaluate(() => window.pausedClips)).not.toContain(crowSound);
  expect(await page.evaluate(() => window.played)).toEqual([crowSound]);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([crowSound, 'rooster-noun', crowPhrase]);
  await rooster.click();
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([crowSound, 'rooster-noun', crowPhrase, 'intro-rooster']);
  expect(await progressEvents(page)).toMatchObject([{type: 'exposure', mode: 'listening', wordId: 2664}]);
});

test('the crow moves the head while the nearby donkey hoof, ground and rooster feet stay still', async ({page}) => {
  const rooster = await openRoosterScene(page);
  await expect(rooster).toBeVisible();
  const bounds = await page.locator('.ll-busy-image').boundingBox();
  const sample = ([x, y, width, height]) => page.screenshot({scale: 'css', clip: {
    x: Math.round(bounds.x + bounds.width * x / 600), y: Math.round(bounds.y + bounds.height * y / 400),
    width: Math.round(bounds.width * width / 600), height: Math.round(bounds.height * height / 400),
  }});
  const samples = {head: [325,126,10,13], hoof: [280,141,15,13], ground: [285,196,10,10], feet: [299,205,17,12]};
  const before = {};
  for (const [name, box] of Object.entries(samples)) before[name] = await sample(box);
  await rooster.click();
  await expect(page.locator('.ll-busy-rooster')).toBeVisible();
  // Advance past the tap outline, to the middle of the crow. Pin CSS effects there as well.
  await page.clock.runFor(1250);
  await page.locator('.ll-busy-rooster').evaluate(effect => {
    for (const animation of effect.getAnimations({subtree: true})) {
      animation.pause();
      animation.currentTime = 1250;
    }
  });
  for (const [name, box] of Object.entries(samples)) {
    const changed = !before[name].equals(await sample(box));
    expect.soft(changed, name).toBe(name === 'head');
  }
});

test('an authored neck lifts the visible red crest on a phone-sized picture', async ({page}) => {
  const rooster = await openRoosterScene(page, {phone: true});
  await expect(rooster).toBeVisible();
  const image = await page.locator('.ll-busy-image').boundingBox();
  const scale = image.height / 400;
  const crestBand = {
    x: Math.round(image.x + 326 * image.width / 600), y: Math.round(image.y + 80 * scale),
    width: Math.round(20 * image.width / 600), height: Math.round(48 * scale),
  };
  const crestTop = async () => {
    const png = await page.screenshot({scale: 'css', clip: crestBand});
    return page.evaluate(async data => {
      const image = new Image();
      image.src = 'data:image/png;base64,' + data;
      await image.decode();
      const canvas = document.createElement('canvas');
      canvas.width = image.width;
      canvas.height = image.height;
      const ctx = canvas.getContext('2d');
      ctx.drawImage(image, 0, 0);
      const {data: rgba} = ctx.getImageData(0, 0, canvas.width, canvas.height);
      for (let y = 0; y < canvas.height; y++) {
        let redPixels = 0;
        for (let x = 0; x < canvas.width; x++) {
          const i = (y * canvas.width + x) * 4;
          if (rgba[i] > 135 && rgba[i + 1] < 65 && rgba[i + 2] < 65) redPixels++;
        }
        if (redPixels >= 2) return y;
      }
      return -1;
    }, png.toString('base64'));
  };
  const before = await crestTop();
  await rooster.click();
  await expect(page.locator('.ll-busy-rooster-neck')).toBeVisible();
  await page.clock.runFor(925);
  const peak = await crestTop();
  expect(before).toBeGreaterThan(0);
  expect(peak).toBeGreaterThanOrEqual(0);
  // The visible rooster spans source rows 106–220. Allow raster rounding around the peak.
  expect(before - peak).toBeGreaterThanOrEqual(Math.floor((220 - 106) * scale * .10));
});

test('a failed crow recording leaves the rooster noun and action playable', async ({page}) => {
  const rooster = await openRoosterScene(page);
  await page.evaluate(url => window.clipRejections.add(url), crowSound);
  await rooster.click();
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([crowSound, 'rooster-noun', crowPhrase]);
  await expect(page.locator('.ll-busy-rooster')).toHaveCount(0);
  expect(await progressEvents(page)).toMatchObject([{type: 'exposure', wordId: 2664}]);
});

test('an ignored tap during a question and a correct voice identification leave the rooster animation available', async ({page}) => {
  const rooster = await openRoosterScene(page, {microphone: true});
  await page.evaluate(() => window.clipDelays.add('question-hen'));
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-hen']);
  await rooster.click();
  await expect(page.locator('.ll-busy-rooster')).toHaveCount(0);
  await page.getByRole('button', {name: 'Hen', exact: true}).click();
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-hen', 'yes', 'intro-hen']);
  await page.clock.runFor(350);
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  await page.evaluate(() => {window.speechMatch = {id: 2664, grade: 'right'}; window.say();});
  await expect.poll(() => page.evaluate(() => window.played.slice(-2))).toEqual(['yes', 'intro-rooster']);
  await expect(page.locator('.ll-busy-rooster')).toHaveCount(0);
  await rooster.click();
  await expect.poll(() => page.evaluate(() => window.played.slice(-3))).toEqual([crowSound, 'rooster-noun', crowPhrase]);
});

test('the rooster can crow on a new visit with reduced motion and closing cancels its unfinished sequence', async ({page}) => {
  const rooster = await openRoosterScene(page, {reduced: true});
  await page.evaluate(url => window.clipDelays.add(url), crowSound);
  await rooster.focus();
  await page.keyboard.press('Enter');
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([crowSound]);
  expect(await page.locator('.ll-busy-rooster').evaluateAll(nodes =>
    nodes.flatMap(node => node.getAnimations({subtree: true})).filter(animation => animation.playState === 'running').length)).toBe(0);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([crowSound, 'rooster-noun', crowPhrase]);
  await page.getByRole('button', {name: 'Visit garden'}).click();
  await expect(page.locator('.ll-busy-rooster')).toHaveCount(0);
  await page.getByRole('button', {name: 'Visit farmyard'}).click();
  await rooster.click();
  await expect.poll(() => page.evaluate(() => window.played)).toEqual([crowSound, 'rooster-noun', crowPhrase, crowSound]);
  await page.getByRole('button', {name: 'Close', exact: true}).click();
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await page.clock.runFor(18000);
  expect(await page.evaluate(() => window.played)).toEqual([crowSound, 'rooster-noun', crowPhrase, crowSound]);
  expect(await page.evaluate(() => window.pausedClips)).toContain(crowSound);
  await expect(page.locator('.ll-busy-rooster')).toHaveCount(0);
});

test('the first fish tap makes bubbles during the noun and the next tap uses the standard highlight', async ({page}) => {
  await page.setViewportSize({width: 960, height: 432});
  await page.emulateMedia({reducedMotion: 'no-preference'});
  await mount(page, {sceneUI: true});
  await page.evaluate(() => {
    HTMLElement.prototype.requestFullscreen = undefined;
    const art = '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="500"><rect width="900" height="500" fill="#118bb4"/></svg>';
    window.llToolsBusyPictures = {
      scenes: [{
        id: 'river', title: 'River', width: 900, height: 500,
        imageUrl: 'data:image/svg+xml,' + encodeURIComponent(art),
        targets: [{id: 2009, title: 'Fish', label: 'Fish', box: [35, 58, 12, 7],
          audioUrl: 'fish-noun', introductionUrl: 'fish-intro'}],
        tapEffect: {type: 'fish-bubbles', wordId: 2009},
      }],
      text: {title: 'Busy Pictures', close: 'Close', next: 'Next', listen: 'Explore', matched: 'You found %s!'},
    };
    window.clipDelays.add('fish-noun');
  });
  await page.addScriptTag({path: path.join(root, 'js/busy-pictures-effects.js')});
  await openSceneUI(page);
  const fish = page.getByRole('button', {name: 'Fish', exact: true});
  await fish.click();
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['fish-noun']);
  const bubbles = page.locator('.ll-busy-fish-bubbles');
  await expect(bubbles.locator('g')).toHaveCount(4);
  await expect(bubbles).toHaveCSS('pointer-events', 'none');
  await expect(page.locator('.ll-busy-glow--tap')).toHaveCount(0);
  await fish.click();
  expect(await page.evaluate(() => window.played)).toEqual(['fish-noun']);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect(bubbles).toHaveCount(0);
  await fish.click();
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['fish-noun', 'fish-intro']);
  await expect(bubbles).toHaveCount(0);
  await expect(page.locator('.ll-busy-glow--tap')).toHaveCount(1);
});

async function openRabbitScene(page, {reduced = false, loadEffects = true} = {}) {
  await page.setViewportSize({width: 720, height: 360});
  await page.emulateMedia({reducedMotion: reduced ? 'reduce' : 'no-preference'});
  await mount(page, {sceneUI: true});
  await page.evaluate(() => {
    HTMLElement.prototype.requestFullscreen = undefined;
    const ears = [
      [[291, 164], [254, 128], [252, 122], [258, 120], [300, 159]],
      [[305, 164], [307, 104], [314, 104], [318, 112], [316, 164]],
    ];
    const art = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="360">'
      + '<rect width="600" height="360" fill="#476940"/><ellipse cx="298" cy="184" rx="44" ry="36" fill="#ceb48d"/>'
      + '<polygon points="' + ears[0].join(' ') + '" fill="#cd286f"/><polygon points="' + ears[1].join(' ') + '" fill="#276cde"/></svg>';
    window.llToolsBusyPictures = {
      scenes: [{id: 'woodland', title: 'Woodland', width: 600, height: 360, imageUrl: 'data:image/svg+xml,' + encodeURIComponent(art),
        targets: [{id: 3040, label: 'Rabbit', title: 'Rabbit', box: [42, 28, 16, 34], audioUrl: 'rabbit-noun', introductionUrl: 'rabbit-intro'}],
        tapEffect: {type: 'rabbit-ears', wordId: 3040, earOutlines: ears.map(ear => ear.map(([x, y]) => [x / 600, y / 360]))}}],
      text: {title: 'Busy Pictures', close: 'Close', listen: 'Explore'},
    };
    window.clipDelays.add('rabbit-noun');
  });
  if (loadEffects) await page.addScriptTag({path: path.join(root, 'js/busy-pictures-effects.js')});
  await openSceneUI(page);
  return page.getByRole('button', {name: 'Rabbit', exact: true});
}

test('the first Woodland rabbit tap extends its slanted ear left and its upright ear up while the noun plays', async ({page}) => {
  const rabbit = await openRabbitScene(page);
  await expect(rabbit).toBeVisible();
  await page.clock.pauseAt(new Date(await page.evaluate(() => Date.now() + 1000)));
  await rabbit.click({force: true});
  const ears = page.locator('.ll-busy-rabbit canvas');
  await expect(ears).toBeVisible();
  await expect(page.locator('.ll-busy-glow--tap')).toHaveCount(0);
  expect(await page.evaluate(() => window.played)).toEqual(['rabbit-noun']);

  const earTips = () => ears.evaluate(canvas => {
    const pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
    const originX = parseFloat(canvas.style.left) * 600 / 100;
    const originY = parseFloat(canvas.style.top) * 360 / 100;
    let left = Infinity, right = Infinity;
    for (let i = 0; i < pixels.length; i += 4) {
      if (pixels[i + 3] < 180) continue;
      const pixel = i / 4;
      if (pixels[i] > 150 && pixels[i + 1] < 75) left = Math.min(left, originX + pixel % canvas.width);
      if (pixels[i + 2] > 160 && pixels[i] < 80) right = Math.min(right, originY + Math.floor(pixel / canvas.width));
    }
    return [left, right];
  });
  await page.clock.runFor(325);
  const [leftFirst, rightFirst] = await earTips();
  await page.clock.runFor(225);
  const [leftLater, rightLater] = await earTips();
  expect(leftFirst).toBeLessThan(252 - 5); // The slanted tip rests at source column 252.
  expect(rightLater).toBeLessThan(104 - 8); // The upright tip rests at row 104.
  expect(leftLater - leftFirst).toBeGreaterThan(3);
  expect(rightFirst - rightLater).toBeGreaterThan(5);

  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await page.clock.runFor(1500);
  await expect(ears).toHaveCount(0);
  await rabbit.click({force: true});
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['rabbit-noun', 'rabbit-intro']);
  await expect(ears).toHaveCount(0);
  await expect(page.locator('.ll-busy-glow--tap')).toHaveCount(1);
  await page.getByRole('button', {name: 'Close', exact: true}).click({force: true});
  await page.getByRole('button', {name: 'Open pictures'}).click({force: true});
  await rabbit.click({force: true});
  await expect(ears).toBeVisible();
});

for (const fallback of ['reduced motion', 'unavailable animation']) {
  test(`the first rabbit tap keeps its noun and normal highlight with ${fallback}`, async ({page}) => {
    const rabbit = await openRabbitScene(page, {reduced: fallback === 'reduced motion', loadEffects: fallback !== 'unavailable animation'});
    await rabbit.click();
    await expect.poll(() => page.evaluate(() => window.played)).toEqual(['rabbit-noun']);
    await expect(page.locator('.ll-busy-rabbit')).toHaveCount(0);
    await expect(page.locator('.ll-busy-glow--tap')).toHaveCount(1);
  });
}

async function openShelfScene(page, {holdQuestion = false} = {}) {
  await mount(page, {sceneUI: true, signedIn: true});
  await page.evaluate(holdQuestion => {
    HTMLElement.prototype.requestFullscreen = undefined;
    const imageUrl = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="400"/>');
    const target = (id, label, regions) => ({
      id, label, title: label, regions, categoryId: 11,
      audioUrl: 'isolation-' + label, introductionUrl: 'intro-' + label, questionUrl: 'question-' + label,
    });
    const targets = [
      target(1, 'Shelf', [{
        outline: [[.19, .18], [.68, .18], [.68, .44], [.55, .44], [.55, .74], [.19, .74]],
        holes: [[[.27, .32], [.50, .32], [.50, .61], [.27, .61]]],
      }]),
      target(2, 'Book', [{box: [33, 40, 10, 12]}]), // Inside the shelf opening.
      target(3, 'Vase', [{box: [58, 53, 8, 11]}]), // In the notch outside its silhouette.
      target(4, 'Cup', [{box: [16, 67, 13, 7]}, {box: [76, 70, 7, 9]}]),
    ];
    // Only the first cup sits on the shelf, with its handle sticking out.
    targets[0].acceptedAnswerRegions = [[4, 0, 0]];
    window.llToolsBusyPictures = {
      scenes: [{id: 'library', title: 'Library', imageUrl, width: 600, height: 400, targets}],
      progress: window.progressConfig, yesUrl: 'yes', noUrl: 'no', correctSoundUrl: 'effect-correct',
      text: {title: 'Busy Pictures', close: 'Close', listen: 'Explore', matched: 'You found %s!'},
    };
    if (holdQuestion) window.clipDelays.add('question-Shelf');
  }, holdQuestion);
  await openSceneUI(page);
  await expect(page.getByRole('button', {name: 'Shelf', exact: true})).toBeVisible();
}

async function waitForShelfQuestion(page) {
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played.at(-1))).toBe('question-Shelf');
}

async function outsideShelf(page, distance) {
  const box = await page.getByRole('button', {name: 'Shelf', exact: true}).boundingBox();
  return [box.x - distance, box.y + box.height / 2];
}

test('exploration uses the exact outline while a question accepts a nearby click', async ({page}) => {
  await openShelfScene(page);
  const near = await outsideShelf(page, 7);
  await page.mouse.click(...near);
  expect(await page.evaluate(() => window.played)).toEqual([]);
  await page.getByRole('button', {name: 'Book', exact: true}).click();
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['isolation-Book']);

  await waitForShelfQuestion(page);
  await page.mouse.click(...await outsideShelf(page, 30));
  expect(await progressEvents(page)).toEqual([]);
  await page.mouse.click(...near);
  await expect(page.getByRole('button', {name: 'Shelf', exact: true})).toHaveAttribute('data-feedback', 'match');
  expect(await progressEvents(page)).toMatchObject([
    {type: 'exposure', wordId: 1}, {type: 'outcome', wordId: 1, isCorrect: true, hadWrongBefore: false},
  ]);
});

test('a pointer answer on a book inside the shelf opening celebrates the shelf before narration ends', async ({page}) => {
  await openShelfScene(page, {holdQuestion: true});
  await waitForShelfQuestion(page);
  const book = page.getByRole('button', {name: 'Book', exact: true});
  await book.click();
  await expect(page.getByRole('button', {name: 'Shelf', exact: true})).toHaveAttribute('data-feedback', 'match');
  await expect(book).not.toHaveAttribute('data-feedback', 'match');
  expect(await page.evaluate(() => window.played)).toEqual(['question-Shelf']);
  expect(await page.evaluate(() => window.effectsPlayed)).toEqual(['effect-correct']);
  expect(await progressEvents(page)).toMatchObject([
    {type: 'exposure', wordId: 1},
    {type: 'outcome', wordId: 1, isCorrect: true, hadWrongBefore: false, payload: {answered_before_audio_end: true}},
  ]);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-Shelf', 'yes', 'intro-Shelf']);
});

test('an unrelated pointer target and a named keyboard answer keep their own identities', async ({page}) => {
  await openShelfScene(page);
  await waitForShelfQuestion(page);
  await page.getByRole('button', {name: 'Vase', exact: true}).click();
  await expect.poll(() => page.evaluate(() => window.played.slice(-3))).toEqual(['no', 'intro-Vase', 'question-Shelf']);
  await page.getByRole('button', {name: 'Book', exact: true}).press('Enter');
  await expect.poll(() => page.evaluate(() => window.played.slice(-3))).toEqual(['no', 'intro-Book', 'question-Shelf']);
  await page.getByRole('button', {name: 'Shelf', exact: true}).press('Space');
  await expect.poll(() => page.evaluate(() => window.played.slice(-2))).toEqual(['yes', 'intro-Shelf']);
  expect(await progressEvents(page)).toMatchObject([
    {type: 'exposure', wordId: 1}, {type: 'outcome', wordId: 1, isCorrect: false},
    {type: 'outcome', wordId: 1, isCorrect: false}, {type: 'outcome', wordId: 1, isCorrect: true, hadWrongBefore: true},
  ]);
});

test('only the cup sitting on the shelf counts, including its protruding edge', async ({page}) => {
  await openShelfScene(page);
  await waitForShelfQuestion(page);
  const cups = page.getByRole('button', {name: 'Cup', exact: true});
  await cups.nth(1).click();
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-Shelf', 'no', 'intro-Cup', 'question-Shelf']);
  const {height} = await cups.first().boundingBox();
  await cups.first().click({position: {x: 2, y: height / 2}});
  await expect.poll(() => page.evaluate(() => window.played.slice(-2))).toEqual(['yes', 'intro-Shelf']);
  await expect(page.getByRole('button', {name: 'Shelf', exact: true})).toHaveAttribute('data-feedback', 'match');
});

test.describe('touch answers', () => {
  test.use({hasTouch: true, viewport: {width: 390, height: 844}});

  test('a nearby tap counts in a portrait scene while a distant tap leaves the question open', async ({page}) => {
    await openShelfScene(page);
    await waitForShelfQuestion(page);
    await page.touchscreen.tap(...await outsideShelf(page, 36));
    expect(await progressEvents(page)).toEqual([]);
    await page.touchscreen.tap(...await outsideShelf(page, 17));
    await expect(page.getByRole('button', {name: 'Shelf', exact: true})).toHaveAttribute('data-feedback', 'match');
    expect(await progressEvents(page)).toMatchObject([
      {type: 'exposure', wordId: 1}, {type: 'outcome', wordId: 1, isCorrect: true, hadWrongBefore: false},
    ]);
  });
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
  await openSceneUI(page);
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

test('resizing dismisses a newly cropped question and keeps visible words in voice play', async ({page}) => {
  await page.setViewportSize({width: 900, height: 600});
  await mount(page, {sceneUI: true, signedIn: true, permissionGranted: true});
  await page.evaluate(() => {
    HTMLElement.prototype.requestFullscreen = undefined;
    const imageUrl = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="400"/>');
    window.llToolsBusyPictures = {
      scenes: [{
        id: 'room', title: 'Room', imageUrl, width: 600, height: 400,
        targets: [
          {...window.chair, label: 'Chair', box: [8, 3, 18, 12]},
          {...window.desk, label: 'Desk', box: [45, 43, 20, 19]},
        ],
      }],
      progress: window.progressConfig, yesUrl: 'yes', noUrl: 'no', correctSoundUrl: 'effect-correct',
      text: {title: 'Busy Pictures', close: 'Close', listen: 'Explore', matched: 'You found %s!'},
    };
    window.clipDelays.add('question-chair');
    window.clipDelays.add('question-desk');
  });
  await openSceneUI(page);
  await expect(page.getByRole('button', {name: 'Chair', exact: true})).toBeVisible();
  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);

  await page.setViewportSize({width: 2000, height: 600});
  await expect(page.getByRole('button', {name: 'Chair', exact: true})).toHaveCount(0);
  await expect.poll(() => page.evaluate(() => window.pausedClips)).toContain('question-chair');
  await page.clock.runFor(300);
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  await page.evaluate(() => window.say());
  await expect.poll(() => page.evaluate(() => window.inspected?.ids)).toEqual([2]);
  expect(await page.evaluate(() => window.inspected.preferredId)).toBeUndefined();

  await page.clock.runFor(5300);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair', 'question-desk']);
  await page.setViewportSize({width: 1600, height: 600});
  const desk = page.getByRole('button', {name: 'Desk', exact: true});
  await desk.click();
  await expect(desk).toHaveAttribute('data-feedback', 'match');
  expect(await page.evaluate(() => window.pausedClips)).not.toContain('question-desk');
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await expect.poll(() => page.evaluate(() => window.played.slice(-2))).toEqual(['yes', 'intro-desk']);
  expect(await progressEvents(page)).toMatchObject([
    {type: 'exposure', wordId: 2},
    {type: 'outcome', wordId: 2, isCorrect: true},
  ]);
});

test('each wrong tap names the selected object and repeats the same question', async ({page}) => {
  await mount(page, {signedIn: true});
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
  expect(await progressEvents(page)).toMatchObject([
    {type: 'exposure', mode: 'practice', wordId: 1, wordsetId: 55},
    {type: 'outcome', mode: 'practice', wordId: 1, isCorrect: false, hadWrongBefore: false},
    {type: 'outcome', mode: 'practice', wordId: 1, isCorrect: false, hadWrongBefore: false},
    {type: 'outcome', mode: 'practice', wordId: 1, isCorrect: true, hadWrongBefore: true},
  ]);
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
  expect(await page.evaluate(() => window.audioMix)).toEqual([
    ['effect-correct', 1, false], ['yes', 1, false], ['intro-desk', 1, false],
  ]);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[2, 'match']]);
  expect(await page.evaluate(() => window.inspected)).toEqual({ids: [1, 2], sampleRate: 48000});
  expect(await page.evaluate(() => window.micListening)).toBe(false);
  expect(await page.evaluate(() => window.say())).toBe(false);
  await page.evaluate(() => window.playerAudio.dispatchEvent(new Event('ended')));
  await page.clock.runFor(300);
  await expect.poll(() => page.evaluate(() => window.micListening)).toBe(true);
  expect(await progressEvents(page)).toEqual([]);
});

test('recognizing a broader word names it while highlighting the pictured object', async ({page}) => {
  await mount(page, {permissionGranted: true});
  await page.evaluate(() => {
    window.tree = {id: 5, title: 'Tree', audioUrl: 'isolation-tree', introductionUrl: 'intro-tree'};
    window.willow = {id: 4, title: 'Willow', audioUrl: 'isolation-willow', introductionUrl: 'intro-willow',
      voiceAliases: [window.tree]};
    window.sceneTargets = [window.willow];
  });
  await speakMatch(page, 4, 'right', 5);
  expect(await page.evaluate(() => window.played)).toEqual(['yes', 'intro-tree']);
  await page.evaluate(() => { delete window.tree.introductionUrl; });
  await speakMatch(page, 4, 'right', 5);
  expect(await page.evaluate(() => window.played.slice(-2))).toEqual(['yes', 'isolation-tree']);
  await speakMatch(page, 4, 'right');
  expect(await page.evaluate(() => window.played.slice(-2))).toEqual(['yes', 'intro-willow']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[4, 'match'], [4, 'match'], [4, 'match']]);
  await page.evaluate(() => window.player.selectTarget(window.willow));
  await expect.poll(() => page.evaluate(() => window.played.at(-1))).toBe('isolation-willow');
});

test('a broader spoken answer uses its own recording and still counts for the pictured question', async ({page}) => {
  await mount(page, {permissionGranted: true, signedIn: true});
  await page.evaluate(() => {
    window.chair.voiceAliases = [{id: 5, title: 'Seat', audioUrl: 'isolation-seat', introductionUrl: 'intro-seat'}];
  });
  await page.clock.runFor(5600);
  await expect.poll(() => page.evaluate(() => window.played)).toEqual(['question-chair']);
  await speakMatch(page, 1, 'right', 5);
  expect(await page.evaluate(() => window.played)).toEqual(['question-chair', 'yes', 'intro-seat']);
  expect(await page.evaluate(() => window.targetsFound)).toEqual([[1, 'match']]);
  expect(await progressEvents(page)).toMatchObject(voicePracticeEvents(1, 'question'));
});

test('unprompted speech earns Self Check before hearing a word and one Practice credit after', async ({page}) => {
  await mount(page, {permissionGranted: true, signedIn: true});
  await page.evaluate(() => window.sceneTargets.push(window.desk, window.lamp));

  await speakMatch(page, 1, 'right');
  expect(await progressEvents(page)).toMatchObject([
    {type: 'exposure', mode: 'self-check', wordId: 1, categoryId: 11, wordsetId: 55,
      payload: {game_slug: 'busy-pictures'}},
    {type: 'outcome', mode: 'self-check', wordId: 1, isCorrect: true, hadWrongBefore: false,
      payload: {game_slug: 'busy-pictures', self_check_bucket: 'right'}},
  ]);
  await speakMatch(page, 1, 'right');
  const chairPractice = (await progressEvents(page)).slice(2);
  expect(chairPractice).toMatchObject(voicePracticeEvents(1, 'introduction'));
  expect(chairPractice[1].payload.answered_before_audio_end).not.toBe(true);
  expect(chairPractice[1].payload).not.toHaveProperty('audio_progress_ratio');
  await speakMatch(page, 1, 'right');
  expect(await progressEvents(page)).toHaveLength(4);
  await page.evaluate(() => {
    window.player.cancel();
    window.player.sceneChanged();
  });
  await speakMatch(page, 1, 'right');
  expect(await progressEvents(page)).toHaveLength(4);

  await page.evaluate(() => window.player.selectTarget(window.desk));
  await expect.poll(() => page.evaluate(() => window.played.at(-1))).toBe('isolation-desk');
  await page.clock.runFor(300);
  await speakMatch(page, 2, 'close');
  expect((await progressEvents(page)).slice(4)).toMatchObject(voicePracticeEvents(2, 'isolation'));

  await speakMatch(page, 3, 'close');
  expect((await progressEvents(page)).slice(6)).toMatchObject([
    {type: 'exposure', mode: 'self-check', wordId: 3, categoryId: 13, wordsetId: 55},
    {type: 'outcome', mode: 'self-check', wordId: 3, isCorrect: true, hadWrongBefore: true,
      payload: {game_slug: 'busy-pictures', self_check_bucket: 'close'}},
  ]);
  await page.evaluate(() => {
    window.player.close();
    window.player.open();
    window.player.sceneChanged();
  });
  await speakMatch(page, 1, 'right');
  expect((await progressEvents(page)).slice(8)).toMatchObject([
    {type: 'exposure', mode: 'self-check', wordId: 1},
    {type: 'outcome', mode: 'self-check', wordId: 1, payload: {self_check_bucket: 'right'}},
  ]);
  await speakMatch(page, 1, 'right');
  expect((await progressEvents(page)).slice(10)).toMatchObject(voicePracticeEvents(1, 'introduction'));
});

test('speech answers pending questions and muting persists across game launches', async ({page}) => {
  await mount(page, {permissionGranted: true, signedIn: true});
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
  expect(await progressEvents(page)).toMatchObject([
    {type: 'exposure', mode: 'practice', wordId: 1, wordsetId: 55},
    {type: 'outcome', mode: 'practice', wordId: 1, isCorrect: false},
    {type: 'outcome', mode: 'practice', wordId: 1, isCorrect: true, hadWrongBefore: true},
  ]);
  await page.evaluate(() => {
    window.player.cancel();
    window.player.sceneChanged();
  });
  await speakMatch(page, 2, 'right');
  await expect.poll(() => page.evaluate(() => window.played.slice(-2))).toEqual(['yes', 'intro-desk']);
  expect((await progressEvents(page)).slice(3)).toMatchObject(voicePracticeEvents(2, 'introduction'));
  await speakMatch(page, 1, 'right');
  expect((await progressEvents(page)).slice(5)).toMatchObject(voicePracticeEvents(1, 'introduction'));
  await speakMatch(page, 1, 'right');
  expect(await progressEvents(page)).toHaveLength(7);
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

test('reopening waits for the current model offer before allowing microphone capture', async ({page}) => {
  await mount(page, {muted: true});
  await expect.poll(() => page.evaluate(() => window.micStates.at(-1))).toBe('off');
  const result = await page.evaluate(() => {
    window.player.close();
    window.LLToolsBusyPicturesSpeech.availability = () => new Promise(resolve => { window.resolveOffer = resolve; });
    window.player.open();
    window.player.sceneChanged();
    const state = window.micStates.at(-1);
    window.player.toggleMic();
    window.resolveOffer({state: 'unavailable'});
    return [state, window.captureRequests];
  });
  expect(result).toEqual(['unavailable', 0]);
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
