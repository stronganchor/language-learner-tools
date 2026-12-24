(function () {
    'use strict';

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
