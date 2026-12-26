class ZipaWindowInput extends AudioWorkletProcessor {
    constructor() {
        super();
        this.samples = new Float32Array(Math.ceil(sampleRate * 0.04));
        this.length = 0;
    }

    process(inputs) {
        const channel = inputs[0]?.[0];
        if (!channel) return true;

        let offset = 0;
        while (offset < channel.length) {
            const length = Math.min(channel.length - offset, this.samples.length - this.length);
            this.samples.set(channel.subarray(offset, offset + length), this.length);
            this.length += length;
            offset += length;
            if (this.length === this.samples.length) {
                this.port.postMessage(this.samples, [this.samples.buffer]);
                this.samples = new Float32Array(Math.ceil(sampleRate * 0.04));
                this.length = 0;
            }
        }
        // The connected output remains silent. Only the microphone PCM is sent to the game.
        return true;
    }
}

registerProcessor('ll-tools-zipa-window-input', ZipaWindowInput);
