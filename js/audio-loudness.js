(function () {
    'use strict';

    // Keep trim points identical across recording, processing and lesson editing.
    function detectSilenceBoundaries(audioBuffer) {
        const samples = audioBuffer.getChannelData(0);
        const rate = audioBuffer.sampleRate;
        const size = Math.max(1, Math.floor(0.01 * rate));
        const last = samples.length - size;
        const full = { start: 0, end: samples.length };
        if (last <= 0) return full;

        function sumWindow(offset) {
            let total = 0;
            for (let i = offset; i < offset + size; i++) total += Math.abs(samples[i]);
            return total;
        }

        // Slide a 10 ms window from either edge. Re-sum once per window
        // to bound drift and in original sample order near the strict gate.
        function scan(offset, stop, step) {
            const threshold = 0.02;
            const tolerance = 8 * Number.EPSILON * size;
            let total = 0;
            let untilRefresh = 0;
            for (; offset !== stop; offset += step) {
                if (untilRefresh === 0 || !Number.isFinite(total)) {
                    total = sumWindow(offset);
                    untilRefresh = size;
                } else {
                    const leaving = step > 0 ? offset - 1 : offset + size;
                    const entering = step > 0 ? offset + size - 1 : offset;
                    total += Math.abs(samples[entering]) - Math.abs(samples[leaving]);
                    if (Math.abs(total / size - threshold) <= tolerance) total = sumWindow(offset);
                }
                if (total / size > threshold) return offset;
                untilRefresh--;
            }
            return -1;
        }

        // If only the final window is above threshold, retain the full clip
        // as in the original forward scan, which excludes that window.
        const first = scan(0, last, 1);
        if (first < 0) return full;
        const final = scan(last, first - 1, -1);
        return {
            start: Math.max(0, first - Math.floor(0.1 * rate)),
            end: Math.min(samples.length, final + size + Math.floor(0.3 * rate))
        };
    }

    function trim(context, audioBuffer, start, end) {
        if (end <= start || (start === 0 && end === audioBuffer.length)) return audioBuffer;
        const { numberOfChannels, sampleRate } = audioBuffer;
        const trimmed = context.createBuffer(numberOfChannels, end - start, sampleRate);
        for (let channel = 0; channel < numberOfChannels; channel++) {
            trimmed.getChannelData(channel).set(audioBuffer.getChannelData(channel).subarray(start, end));
        }
        return trimmed;
    }

    // Map every pixel to its own sample range, including the final partial
    // range. Short clips can have fewer samples than display pixels.
    function drawWaveform(ctx, samples, width, height, scale = 1) {
        if (!samples.length) return;
        const columns = Math.ceil(width);
        const center = height / 2;
        for (let x = 0; x < columns; x++) {
            const start = Math.floor(x * samples.length / columns);
            const end = Math.max(start + 1, Math.floor((x + 1) * samples.length / columns));
            let min = samples[start];
            let max = min;
            for (let i = start + 1; i < end; i++) {
                if (samples[i] < min) min = samples[i];
                if (samples[i] > max) max = samples[i];
            }
            ctx.fillRect(x, center - max * center * scale, 1, Math.max(1, (max - min) * center * scale));
        }
    }

    function audioBufferToWav(audioBuffer) {
        const numChannels = audioBuffer.numberOfChannels;
        const sampleRate = audioBuffer.sampleRate;
        const format = 1;
        const bitDepth = 16;
        const bytesPerSample = bitDepth / 8;
        const blockAlign = numChannels * bytesPerSample;

        const channels = Array.from({ length: numChannels }, (_, channel) => audioBuffer.getChannelData(channel));
        const dataLength = audioBuffer.length * blockAlign;
        const buffer = new ArrayBuffer(44 + dataLength);
        const view = new DataView(buffer);

        const writeString = (offset, string) => {
            for (let i = 0; i < string.length; i++) {
                view.setUint8(offset + i, string.charCodeAt(i));
            }
        };

        writeString(0, 'RIFF');
        view.setUint32(4, 36 + dataLength, true);
        writeString(8, 'WAVE');
        writeString(12, 'fmt ');
        view.setUint32(16, 16, true);
        view.setUint16(20, format, true);
        view.setUint16(22, numChannels, true);
        view.setUint32(24, sampleRate, true);
        view.setUint32(28, sampleRate * blockAlign, true);
        view.setUint16(32, blockAlign, true);
        view.setUint16(34, bitDepth, true);
        writeString(36, 'data');
        view.setUint32(40, dataLength, true);

        let offset = 44;
        for (let i = 0; i < audioBuffer.length; i++) {
            for (const channel of channels) {
                const sample = Math.max(-1, Math.min(1, channel[i]));
                view.setInt16(offset, sample < 0 ? sample * 0x8000 : sample * 0x7FFF, true);
                offset += bytesPerSample;
            }
        }

        return new Blob([buffer], { type: 'audio/wav' });
    }

    window.LLRecordingAudio = { detectSilenceBoundaries, trim, drawWaveform, toWav: audioBufferToWav };

    // Use the same gated loudness estimate in the recorder, processor and lesson editor.
    window.llToolsNormalizeLoudness = function (context, audioBuffer) {
        const { length, sampleRate, numberOfChannels } = audioBuffer;
        if (!length) return audioBuffer;

        const channels = Array.from({ length: numberOfChannels }, (_, i) => audioBuffer.getChannelData(i));
        const blockSize = Math.min(length, Math.max(1, Math.floor(0.4 * sampleRate)));
        const hopSize = Math.max(1, Math.floor(0.1 * sampleRate));
        const blockLoudnesses = [];

        // A short word still has one measurable block, even at exactly 400 ms.
        for (let start = 0; start + blockSize <= length; start += hopSize) {
            let energy = 0;
            for (const samples of channels) {
                let sumSquares = 0;
                for (let i = start; i < start + blockSize; i++) {
                    sumSquares += samples[i] * samples[i];
                }
                // A quiet or disconnected microphone channel must not set the gain.
                energy = Math.max(energy, sumSquares);
            }
            const loudness = -0.691 + 10 * Math.log10(energy / blockSize);
            if (loudness > -70) blockLoudnesses.push(loudness);
        }

        // Do not boost silence or background noise below the absolute gate.
        if (!blockLoudnesses.length) return audioBuffer;
        const average = values => values.reduce((a, b) => a + b, 0) / values.length;
        const threshold = average(blockLoudnesses) - 10;
        const measured = average(blockLoudnesses.filter(value => value >= threshold));
        const targetLufs = -18;
        let gain = Math.pow(10, (targetLufs - measured) / 20);

        // Limit the common gain before scaling, including peaks in the final partial block.
        let peak = 0;
        for (const samples of channels) {
            for (let i = 0; i < length; i++) peak = Math.max(peak, Math.abs(samples[i]));
        }
        if (peak > 0) gain = Math.min(gain, 1 / peak);

        const normalized = context.createBuffer(numberOfChannels, length, sampleRate);
        channels.forEach((samples, channel) => {
            const output = normalized.getChannelData(channel);
            for (let i = 0; i < length; i++) output[i] = samples[i] * gain;
        });
        return normalized;
    };
})();
