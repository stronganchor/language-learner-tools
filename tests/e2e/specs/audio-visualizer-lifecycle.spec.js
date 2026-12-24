const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');

const visualizerSource = fs.readFileSync(path.resolve(__dirname, '../../../js/flashcard-widget/audio-visualizer.js'), 'utf8');

async function mountVisualizer(page) {
  await page.goto('about:blank');
  await page.setContent('<div id="ll-tools-listening-visualizer"></div><div id="mini"><span class="bar"></span></div><div id="replacement"><span class="bar"></span></div>');
  await page.evaluate(() => {
    const frames = new Map();
    const resumes = [];
    let nextFrame = 0;
    window.requestAnimationFrame = callback => { frames.set(++nextFrame, callback); return nextFrame; };
    window.cancelAnimationFrame = id => frames.delete(id);
    window.AudioContext = class {
      constructor(options = {}) { this.state = 'suspended'; this.destination = {}; this.sink = options.sinkId; }
      get sinkId() { return this.sink; }
      createAnalyser() {
        return {
          frequencyBinCount: 128, fftSize: 256,
          connect() {}, disconnect() {},
          getByteFrequencyData(data) { data.fill(150); },
          getByteTimeDomainData(data) { data.fill(180); }
        };
      }
      createMediaElementSource() { return { connect() {}, disconnect() {} }; }
      createMediaStreamSource() { return { connect() {}, disconnect() {} }; }
      resume() {
        return new Promise((resolve, reject) => resumes.push({
          resolve: () => { this.state = 'running'; resolve(); }, reject
        }));
      }
    };
    window.visualizerFixture = {
      frames, resumes,
      audio() {
        const audio = new EventTarget();
        Object.assign(audio, { paused: false, ended: false, currentTime: 0, duration: 3 });
        audio.captureStream = () => {
          const tracks = [{ stop() {} }];
          return { getAudioTracks: () => tracks, getTracks: () => tracks };
        };
        audio.pause = () => { audio.paused = true; audio.dispatchEvent(new Event('pause')); };
        return audio;
      },
      snapshot() {
        return {
          frames: frames.size,
          listeningClass: document.getElementById('ll-tools-listening-visualizer').className,
          miniClass: document.getElementById('mini').className,
          replacementClass: document.getElementById('replacement').className
        };
      }
    };
  });
  await page.addScriptTag({ content: visualizerSource });
}

for (const action of ['stop', 'pause']) {
  test(`listening visualizer ignores an AudioContext resume after ${action}`, async ({ page }) => {
    await mountVisualizer(page);
    const state = await page.evaluate(async (nextAction) => {
      const fixture = window.visualizerFixture;
      const visualizer = window.LLFlashcards.AudioVisualizer;
      const audio = fixture.audio();
      visualizer.followAudio(audio);
      if (nextAction === 'stop') visualizer.stop();
      else audio.pause();
      fixture.resumes[0].resolve();
      await Promise.resolve();
      await Promise.resolve();
      return fixture.snapshot();
    }, action);
    expect(state.frames).toBe(0);
    expect(state.listeningClass).not.toContain('ll-tools-loading-animation--js');
  });
}

test('listening visualizer ignores a rejected old resume after a newer playback starts', async ({ page }) => {
  await mountVisualizer(page);
  const state = await page.evaluate(async () => {
    const fixture = window.visualizerFixture;
    const visualizer = window.LLFlashcards.AudioVisualizer;
    visualizer.followAudio(fixture.audio());
    visualizer.followAudio(fixture.audio());
    fixture.resumes[1].resolve();
    await Promise.resolve();
    fixture.resumes[0].reject(new Error('Obsolete resume'));
    await Promise.resolve();
    await Promise.resolve();
    return fixture.snapshot();
  });
  expect(state.frames).toBe(1);
  expect(state.listeningClass).toContain('ll-tools-loading-animation--js');
  expect(state.listeningClass).not.toContain('ll-tools-loading-animation--fallback');
});

for (const action of ['stop', 'pause', 'replace']) {
  test(`mini visualizer ignores an AudioContext resume after ${action}`, async ({ page }) => {
    await mountVisualizer(page);
    const state = await page.evaluate(async (nextAction) => {
      const fixture = window.visualizerFixture;
      const visualizer = window.LLFlashcards.AudioVisualizer.createMiniVisualizer();
      const audio = fixture.audio();
      visualizer.attach(audio, document.getElementById('mini'));
      if (nextAction === 'stop') visualizer.stop();
      else if (nextAction === 'pause') audio.pause();
      else {
        const replacement = fixture.audio();
        replacement.paused = true;
        visualizer.attach(replacement, document.getElementById('replacement'));
      }
      fixture.resumes[0].resolve();
      await Promise.resolve();
      await Promise.resolve();
      return fixture.snapshot();
    }, action);
    expect(state.frames).toBe(0);
    expect(state.miniClass).not.toContain('ll-audio-mini-visualizer--js');
    expect(state.replacementClass).not.toContain('ll-audio-mini-visualizer--js');
  });
}

test('current resume activates mini bars and stop removes its queued animation', async ({ page }) => {
  await mountVisualizer(page);
  const states = await page.evaluate(async () => {
    const fixture = window.visualizerFixture;
    const visualizer = window.LLFlashcards.AudioVisualizer.createMiniVisualizer();
    visualizer.attach(fixture.audio(), document.getElementById('mini'));
    fixture.resumes[0].resolve();
    await Promise.resolve();
    const started = fixture.snapshot();
    visualizer.stop();
    return { started, stopped: fixture.snapshot() };
  });
  expect(states.started.frames).toBe(1);
  expect(states.started.miniClass).toContain('ll-audio-mini-visualizer--js');
  expect(states.stopped.frames).toBe(0);
  expect(states.stopped.miniClass).not.toContain('ll-audio-mini-visualizer--js');
});
