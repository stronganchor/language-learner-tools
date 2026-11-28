const WINDOW_MS = 3400;
const FIRST_HOP_MS = 900;
const HOP_MS = 600;
const PADDING_MS = 240;
const RETAINED_SILENCE_MS = 1000;
const WORKLET_TIMEOUT_MS = 2000;
const worklets = new WeakMap();

/** Retain only recent microphone audio and run at most one window at a time. */
export function createSpeakingWindows(sampleRate, transcribe, {onTranscript, onError}) {
    const frames = milliseconds => Math.round(sampleRate * milliseconds / 1000);
    const windowLength = frames(WINDOW_MS);
    const padding = frames(PADDING_MS);
    const minimumLength = frames(200);
    const ring = new Float32Array(windowLength + frames(RETAINED_SILENCE_MS));
    const controller = new AbortController();
    let written = 0;
    let speechStart = null;
    let lastSpeech = 0;
    let nextEnd = Infinity;
    let decodedEnd = 0;
    let latest = '';
    let pending;
    let finishing;
    let failure;

    function getWindow(end) {
        const start = Math.max(speechStart, end - windowLength, written - ring.length);
        const length = end - start;
        if (length < minimumLength) return null;
        const offset = start % ring.length;
        const pcm = new Float32Array(length);
        const first = Math.min(length, ring.length - offset);
        pcm.set(ring.subarray(offset, offset + first));
        pcm.set(ring.subarray(0, length - first), first);
        return pcm;
    }

    async function recognize(end, interim) {
        const pcm = getWindow(end);
        if (!pcm) return;
        decodedEnd = end;
        const capturedAt = performance.now() - (written - end) * 1000 / sampleRate;
        let transcript;
        try {
            transcript = await transcribe({pcm, sampleRate}, controller.signal);
        } catch (error) {
            if (error?.code !== 'empty_transcript') throw error;
        }
        if (controller.signal.aborted || !transcript) return;
        latest = transcript;
        if (interim && !finishing) await onTranscript(transcript, {capturedAt});
    }

    function pump() {
        if (controller.signal.aborted || finishing || failure || pending || speechStart === null) return;
        const end = Math.min(written, lastSpeech + padding);
        if (end < nextEnd) return;

        nextEnd = end + frames(HOP_MS);
        pending = recognize(end, true).catch(error => {
            if (controller.signal.aborted) return;
            failure = error;
            if (!finishing) onError(error);
        }).finally(() => {
            pending = null;
            pump();
        });
    }

    function append(pcm) {
        if (controller.signal.aborted || finishing || failure || !(pcm instanceof Float32Array) || !pcm.length) return;
        written += pcm.length;
        const recent = pcm.subarray(Math.max(0, pcm.length - ring.length));
        const offset = (written - recent.length) % ring.length;
        const first = Math.min(recent.length, ring.length - offset);
        ring.set(recent.subarray(0, first), offset);
        ring.set(recent.subarray(first), 0);
        pump();
    }

    function markSpeech() {
        if (controller.signal.aborted || finishing || failure) return;
        if (speechStart === null) {
            speechStart = Math.max(0, written - padding);
            nextEnd = written + frames(FIRST_HOP_MS);
        }
        lastSpeech = written;
        pump();
    }

    function finish() {
        finishing ||= Promise.resolve(pending).then(async () => {
            if (controller.signal.aborted || speechStart === null) return '';
            if (failure) throw failure;
            const end = Math.min(written, lastSpeech + padding);
            if (end !== decodedEnd) await recognize(end, false);
            return controller.signal.aborted ? '' : latest;
        });
        return finishing;
    }

    return {append, markSpeech, finish, stop: () => controller.abort()};
}

function loadWorklet(context, url) {
    if (!worklets.has(context)) {
        const loading = context.audioWorklet.addModule(url).catch(error => {
            worklets.delete(context);
            throw error;
        });
        worklets.set(context, loading);
    }
    return worklets.get(context);
}

/** Attach an AudioWorklet microphone tap, or let the game fall back to MediaRecorder. */
export async function startSpeakingWindowCapture(stream, context, workletUrl, transcribe, options) {
    const sampleRate = context?.sampleRate;
    if (typeof globalThis.AudioWorkletNode !== 'function' || !context?.audioWorklet
        || !Number.isInteger(sampleRate) || sampleRate < 8000 || sampleRate > 192000) return null;

    let timeout;
    let source;
    let tap;
    function disconnect() {
        if (tap) {
            tap.port.onmessage = null;
            tap.onprocessorerror = null;
            tap.port.close();
            tap.disconnect();
            tap = null;
        }
        if (source) {
            source.disconnect();
            source = null;
        }
    }

    try {
        const loaded = await Promise.race([
            loadWorklet(context, workletUrl).then(() => true),
            new Promise(resolve => { timeout = setTimeout(() => resolve(false), WORKLET_TIMEOUT_MS); }),
        ]);
        if (!loaded || context.state === 'closed' || stream.active === false) return null;

        source = context.createMediaStreamSource(stream);
        tap = new AudioWorkletNode(context, 'll-tools-zipa-window-input', {
            channelCount: 1, channelCountMode: 'explicit', outputChannelCount: [1],
        });
        const windows = createSpeakingWindows(sampleRate, transcribe, {
            onTranscript: options.onTranscript,
            onError(error) {
                disconnect();
                windows.stop();
                options.onError(error);
            },
        });
        tap.port.onmessage = event => windows.append(event.data);
        tap.onprocessorerror = event => {
            disconnect();
            windows.stop();
            options.onError(event);
        };
        source.connect(tap);
        tap.connect(context.destination);
        return {
            markSpeech: windows.markSpeech,
            finish() {
                disconnect();
                return windows.finish();
            },
            stop() {
                disconnect();
                windows.stop();
            },
        };
    } catch {
        disconnect();
        return null;
    } finally {
        clearTimeout(timeout);
    }
}
