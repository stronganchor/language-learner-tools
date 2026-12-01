(() => {
    'use strict';

    const scriptUrl = document.currentScript?.src;
    const workletUrl = scriptUrl ? new URL('zipa/runtime/zipa-window-input.js', scriptUrl).href : '';

    function isSupported() {
        return !!(workletUrl && (window.AudioContext || window.webkitAudioContext)
            && typeof AudioWorkletNode === 'function' && navigator.mediaDevices?.getUserMedia);
    }

    // The shared worklet delivers 40 ms mono frames. Keep the lead-in so the
    // sound that triggers detection does not cut off the start of a word.
    function detectWords(sampleRate, onLevel, onSpeechStart, onUtterance) {
        const leadIn = Math.round(sampleRate * .20);
        const endSilence = Math.round(sampleRate * .45);
        const maxLength = Math.round(sampleRate * 3);
        const minVoiced = Math.round(sampleRate * .08);
        let frames = [];
        let length = 0;
        let voiced = 0;
        let quiet = 0;
        let noiseFloor = .003;

        function reset() {
            frames = [];
            length = voiced = quiet = 0;
        }

        function append(samples) {
            if (!(samples instanceof Float32Array) || !samples.length) return;
            let squares = 0;
            for (const amplitude of samples) squares += amplitude * amplitude;
            const rms = Math.sqrt(squares / samples.length);
            const speaking = rms >= (voiced ? Math.max(.008, noiseFloor * 1.8) : Math.max(.014, noiseFloor * 3));
            onLevel?.(Math.min(1, rms * 5));

            frames.push(samples);
            length += samples.length;
            if (speaking) {
                if (!voiced) onSpeechStart?.();
                voiced += samples.length;
                quiet = 0;
            } else if (voiced) {
                quiet += samples.length;
            } else {
                noiseFloor += .05 * (rms - noiseFloor);
                while (length > leadIn && frames.length > 1) length -= frames.shift().length;
                return;
            }
            if (length < maxLength && quiet < endSilence) return;

            const pcm = voiced >= minVoiced ? new Float32Array(Math.min(length, maxLength)) : null;
            if (pcm) {
                let offset = 0;
                for (const frame of frames) {
                    const chunk = frame.subarray(0, pcm.length - offset);
                    pcm.set(chunk, offset);
                    offset += chunk.length;
                }
            }
            reset();
            if (pcm) onUtterance({pcm, sampleRate});
        }

        return {append, reset};
    }

    async function start({onLevel, onSpeechStart, onUtterance, signal}) {
        const Context = window.AudioContext || window.webkitAudioContext;
        const abortError = () => new DOMException('Microphone capture stopped.', 'AbortError');
        if (signal?.aborted) throw abortError();
        if (!isSupported()) {
            throw new Error('Microphone capture unavailable.');
        }

        const context = new Context();
        if (!context.audioWorklet) {
            context.close().catch(() => {});
            throw new Error('AudioWorklet unavailable.');
        }
        const detector = detectWords(context.sampleRate, onLevel, onSpeechStart, onUtterance);
        let stream;
        let source;
        let input;
        let listening = false;
        let stopped = false;
        let cancelStartup;
        const cancelled = new Promise((_, reject) => { cancelStartup = reject; });

        function stop() {
            if (stopped) return;
            stopped = true;
            signal?.removeEventListener('abort', stop);
            cancelStartup?.(abortError());
            detector.reset();
            if (input) {
                input.port.onmessage = null;
                input.onprocessorerror = null;
                input.port.close();
                input.disconnect();
            }
            source?.disconnect();
            stream?.getTracks().forEach(track => track.stop());
            if (context.state !== 'closed') context.close().catch(() => {});
            onLevel?.(0);
        }

        signal?.addEventListener('abort', stop, {once: true});
        try {
            // Invoke both APIs on the opening gesture before yielding to the
            // permission prompt. A late permission grant still needs releasing.
            const resumed = context.resume();
            const granted = navigator.mediaDevices.getUserMedia({
                audio: {echoCancellation: true, noiseSuppression: true},
            }).then(microphone => {
                if (stopped) microphone.getTracks().forEach(track => track.stop());
                else {
                    stream = microphone;
                    stream.getAudioTracks().forEach(track => { track.enabled = false; });
                }
            });
            const loaded = context.audioWorklet.addModule(workletUrl);
            await Promise.race([Promise.all([resumed, granted, loaded]), cancelled]);
            if (stopped) throw abortError();
            source = context.createMediaStreamSource(stream);
            input = new AudioWorkletNode(context, 'll-tools-zipa-window-input', {
                channelCount: 1, channelCountMode: 'explicit', outputChannelCount: [1],
            });
            input.port.onmessage = event => { if (listening && !stopped) detector.append(event.data); };
            input.onprocessorerror = stop;
            source.connect(input);
            input.connect(context.destination); // The worklet emits silence on its output.
        } catch (error) {
            cancelStartup = null;
            stop();
            throw error;
        }
        cancelStartup = null;

        return {
            setListening(enabled) {
                if (stopped || listening === !!enabled) return;
                listening = !!enabled;
                stream.getAudioTracks().forEach(track => { track.enabled = listening; });
                if (!listening) {
                    detector.reset();
                    onLevel?.(0);
                }
            },
            stop,
        };
    }

    window.LLToolsBusyPicturesMic = {isSupported, start};
})();
