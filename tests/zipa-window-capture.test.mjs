import assert from 'node:assert/strict';
import {setImmediate} from 'node:timers/promises';
import test from 'node:test';
import {createSpeakingWindows} from '../js/zipa/runtime/zipa-window-capture.mjs';

const rate = 8000;
const block = (ms, sample) => new Float32Array(rate * ms / 1000).fill(sample);
const speak = (capture, blocks, first = 1) => {
    capture.markSpeech();
    for (let i = 0; i < blocks; i++) {
        capture.append(block(100, first + i));
        capture.markSpeech();
    }
};

test('ZIPA windows wait for speech, keep pre-roll, and overlap during speech', async () => {
    const snapshots = [];
    const heard = [];
    const capture = createSpeakingWindows(rate, async ({pcm}) => {
        snapshots.push(pcm);
        return 'ipa-' + snapshots.length;
    }, {
        onTranscript: (text, {capturedAt}) => heard.push([text, capturedAt]),
        onError: assert.fail,
    });
    capture.append(block(800, -1));
    await setImmediate();
    assert.equal(snapshots.length, 0);

    speak(capture, 9);
    await setImmediate();
    speak(capture, 6, 10);
    await setImmediate();

    assert.equal(snapshots.length, 2);
    assert.equal(snapshots[0].length, 9120);
    assert.equal(snapshots[0][0], -1);
    assert.equal(snapshots[0].at(-1), 9);
    assert.equal(snapshots[1][0], -1);
    assert.equal(snapshots[1].at(-1), 15);
    assert.deepEqual(heard.map(([text]) => text), ['ipa-1', 'ipa-2']);
    assert(heard.every(([, capturedAt]) => Number.isFinite(capturedAt)));
    capture.stop();
});

test('slow inference skips stale hops and snapshots only the newest bounded audio', async () => {
    const snapshots = [];
    let release;
    const capture = createSpeakingWindows(rate, async ({pcm}) => {
        snapshots.push(pcm);
        if (snapshots.length === 1) {
            await new Promise(resolve => { release = resolve; });
        }
        return 'ipa';
    }, {onTranscript: () => {}, onError: assert.fail});

    speak(capture, 9);
    speak(capture, 70, 10);
    assert.equal(snapshots.length, 1);
    release();
    await setImmediate();

    assert.equal(snapshots.length, 2);
    assert.equal(snapshots[1].length, 27200);
    assert.equal(snapshots[1][0], 46);
    assert.equal(snapshots[1].at(-1), 79);
    capture.stop();
});

test('finish decodes short speech with pre-roll and a bounded quiet tail', async () => {
    const snapshots = [];
    const capture = createSpeakingWindows(rate, async ({pcm}) => {
        snapshots.push(pcm);
        return 'final';
    }, {onTranscript: assert.fail, onError: assert.fail});
    capture.append(block(400, -1));
    speak(capture, 3);
    capture.append(block(1000, 0));

    assert.equal(await capture.finish(), 'final');
    assert.equal(snapshots.length, 1);
    assert.equal(snapshots[0].length, 6240);
    assert.equal(snapshots[0][0], -1);
    assert.equal(snapshots[0][4319], 3);
    assert.equal(snapshots[0][4320], 0);
});

test('finish and stop fence late interim callbacks', async () => {
    for (const cancel of [false, true]) {
        let release;
        const capture = createSpeakingWindows(rate, () => new Promise(resolve => { release = resolve; }), {
            onTranscript: assert.fail,
            onError: assert.fail,
        });
        speak(capture, 9);
        if (cancel) capture.stop();
        const finished = capture.finish();
        release('ipa');
        assert.equal(await finished, cancel ? '' : 'ipa');
    }
});

test('a blank model window is retried without reporting a capture error', async () => {
    const heard = [];
    let count = 0;
    const capture = createSpeakingWindows(rate, async () => {
        if (count++ === 0) throw Object.assign(new Error('blank'), {code: 'empty_transcript'});
        return 'ipa';
    }, {onTranscript: text => heard.push(text), onError: assert.fail});
    speak(capture, 9);
    await setImmediate();
    speak(capture, 6);
    await setImmediate();
    assert.deepEqual(heard, ['ipa']);
    capture.stop();
});
