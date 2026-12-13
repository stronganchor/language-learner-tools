"""Rebuild Hungry Monsters' laughs and success chime.

python scripts/hungry-monsters-voices.py SOURCE_DIR --output media/hungry-monsters

Use Python, NumPy, SciPy, SoundFile and FFmpeg with libmp3lame.
For the two bites see scripts/hungry-monsters-munch.py.

For spoken ha, use --ha-only to skip the other sounds. Install onnxruntime
(tested with 1.32.0 CPU) and place tokenizer.json, onnx/model_quantized.onnx
and voices/af_heart.bin together in SOURCE_DIR using their basenames.
Kokoro 82M v1.0 ONNX, revision 1939ad2a8e416c0acfeecc08a694d14ef25f2231
https://huggingface.co/onnx-community/Kokoro-82M-v1.0-ONNX (Apache 2.0).
Synthesis runs offline. Only the finished MP3s ship with the game.

For ho, place the CC0 1.0 HQ previews below in SOURCE_DIR named by ID.
https://creativecommons.org/publicdomain/zero/1.0/

    331333.mp3  "Santa Claus Merry Christmas Ho-Ho-Ho.mp3" by metaepitome
    https://freesound.org/people/metaepitome/sounds/331333/
    https://cdn.freesound.org/previews/331/331333_1053041-hq.mp3
    110641.mp3  "santa - ho ho ho #1.wav" by canucklovingbrit
    https://freesound.org/people/canucklovingbrit/sounds/110641/
    https://cdn.freesound.org/previews/110/110641_1903175-hq.mp3
    110642.mp3  "santa - ho ho ho #2.wav" by canucklovingbrit
    https://freesound.org/people/canucklovingbrit/sounds/110642/
    https://cdn.freesound.org/previews/110/110642_1903175-hq.mp3
"""
import argparse
import json
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

import numpy as np
from scipy import signal
import soundfile as sf

RATE = 44100

# Three different calls per take. The two excerpts from 331333 use
# successive, non-overlapping lines. Each cut gives start, end and speed.
HO_CUTS = [
    (331333, [(2.099, 2.480, 1.043), (2.591, 2.920, 1.041), (2.990, 3.291, 1.070)]),
    (110641, [(.836, 1.098, .840), (1.224, 1.424, .840), (1.496, 2.168, .882)]),
    (331333, [(3.304, 3.681, .965), (3.697, 4.059, .993), (4.069, 4.684, 1.046)]),
    (110642, [(.564, .799, .885), (.855, 1.055, .886), (1.083, 1.839, .962)]),
]

# Each row is a complete performance. Place independent spoken /hɑ/
# syllables on a new rhythm, varying which syllable receives the accent.
# (start in seconds, syllable index, playback rate, cut time, gain)
HA_PHRASES = [
    [(.012, 0, 1.125, .258, .93), (.266, 1, 1.18, .253, .89), (.545, 3, 1.025, .329, .90)],
    [(.012, 2, 1.205, .276, 1), (.241, 0, 1.11, .254, .86), (.581, 1, 1.02, .335, .84)],
    [(.012, 1, 1.02, .307, .90), (.351, 3, 1.235, .278, 1), (.613, 0, 1.155, .317, .87)],
    [(.012, 1, 1.175, .245, 1), (.238, 2, 1.055, .248, .77), (.466, 4, 1.23, .288, .94)],
]
HA_RATE = 24000


def ho_ho_ho(path, cuts):
    data, rate = sf.read(path, always_2d=True)
    source = data.mean(axis=1)
    if len(source) < round(cuts[-1][1] * rate):
        raise ValueError(f"Expected the full HQ preview of {path}")
    parts = []
    for start, end, speed in cuts:
        call = source[round(start * rate):round(end * rate)].copy()
        attack, release = round(.012 * rate), round(.028 * rate)
        call[:attack] *= np.linspace(0, 1, attack)
        call[-release:] *= np.linspace(1, 0, release)
        call = signal.resample(call, round(len(call) * RATE / (rate * speed)))
        parts.append(call / np.std(call))
    audio = subprocess.run([
        "ffmpeg", "-v", "error", "-f", "f64le", "-ar", str(RATE), "-ac", "1",
        "-i", "-", "-af", "highpass=f=76,treble=g=3:f=2250,bass=g=4:f=195,equalizer=f=465:t=q:w=1.3:g=3",
        "-f", "f64le", "-",
    ], input=np.concatenate(parts).astype("<f8").tobytes(), capture_output=True, check=True)
    clip = np.frombuffer(audio.stdout, dtype="<f8").copy()
    if path.stem == "331333" and cuts[0][0] > 3:
        # The /h/ fades out towards the end of this recording. Blend in
        # the same speaker's initial breath, leaving the vowels untouched.
        breath = source[round(rate * 2.137):round(rate * 2.237)]
        highpass = signal.butter(2, 470, fs=RATE, btype="highpass", output="sos")
        for onset, length, gain in [(.028, .107, .035), (.438, .100, .055), (.846, .119, .09)]:
            start, size = round(onset * RATE), round(length * RATE)
            noise = signal.sosfilt(highpass, signal.resample(breath, size))
            noise *= np.std(clip) * gain / np.std(noise)
            clip[start:start+size] += noise * np.sqrt(np.hanning(size))
    return clip


def spoken_ha(source):
    """Render the open vowel explicitly. Spelling laughter as text can give a giggle."""
    import onnxruntime as ort

    vocab = json.loads((source / "tokenizer.json").read_text("utf-8"))["model"]["vocab"]
    style = np.fromfile(source / "af_heart.bin", dtype=np.float32).reshape(-1, 1, 256)
    options = ort.SessionOptions()
    options.intra_op_num_threads = 3
    session = ort.InferenceSession(str(source / "model_quantized.onnx"), sess_options=options,
                                   providers=["CPUExecutionProvider"])
    syllables = []
    for punctuation, speed in [("!", 1.02), (".", 1.10), (",", 1.0), ("?", 1.0), (",", 1.24)]:
        ids = [vocab[c] for c in "hˈɑ" + punctuation]
        audio = session.run(None, {
            "input_ids": [[0, *ids, 0]],
            "style": style[len(ids)],
            "speed": np.array([speed], dtype=np.float32),
        })[0].flatten()
        # Retain the quiet aspiration before the voiced part of /ha/.
        first = np.flatnonzero(np.abs(audio) > np.max(np.abs(audio)) * .012)[0]
        syllables.append(audio[max(0, first - 1100):])
    return syllables


def ha_ha_ha(syllables, phrase):
    parts = []
    cursor = 0
    for start, index, speed, end, gain in phrase:
        # Release the open vowel before the model trails off into a glide.
        call = syllables[index][round(.031 * HA_RATE):round(end * HA_RATE)]
        call = signal.resample(call, round(len(call) / speed))
        call[:144] *= np.linspace(0, 1, 144)
        call[-1100:] *= np.linspace(1, 0, 1100) ** 1.35
        offset = round(start * HA_RATE)
        parts.extend([np.zeros(offset - cursor), call * (gain / np.max(np.abs(call)))])
        cursor = offset + len(call)
    parts.append(np.zeros(round(.04 * HA_RATE)))
    highpass = signal.butter(2, 95, fs=HA_RATE, btype="highpass", output="sos")
    clip = signal.sosfilt(highpass, np.concatenate(parts))
    return signal.resample_poly(clip, RATE, HA_RATE)


def correct():
    """A rising three-note glass bell with a short, soft release."""
    sound = np.zeros(round(.45 * RATE))
    for onset, frequency, level in ((.006, 523.25, .84), (.087, 659.25, .72), (.168, 1046.5, .89)):
        note = sound[round(onset * RATE):]
        t = np.arange(len(note)) / RATE
        strike = (1 - np.exp(-t / .003)) * level
        for ratio, gain, decay in ((1, 1, .11), (2.003, .24, .072), (3.01, .134, .069), (4.15, .09, .024)):
            note += strike * gain * np.sin(2 * np.pi * frequency * ratio * t) * np.exp(-t / decay)
    sound[-1600:] *= np.linspace(1, 0, 1600)
    return sound


def encode(samples, output, work, level_in, drive, level_out):
    samples *= 10 ** (level_in / 20) / np.std(samples)
    samples = np.tanh(samples * drive)
    samples *= min(.85 / np.max(np.abs(samples)), 10 ** (level_out / 20) / np.std(samples))
    wav = work / "master.wav"
    sf.write(wav, samples, RATE)
    subprocess.run([
        "ffmpeg", "-loglevel", "error", "-y", "-i", wav,
        "-b:a", "128k", "-codec:a", "libmp3lame", output,
    ], check=True)


def main():
    parser = argparse.ArgumentParser(description="Rebuild the Hungry Monsters MP3s.")
    parser.add_argument("source", type=Path, help="Directory of Kokoro files and Freesound previews")
    parser.add_argument("--ha-only", action="store_true", help="Rebuild just the four spoken ha cues")
    parser.add_argument("--output", type=Path, default=Path.cwd())
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory(dir=args.output) as tmp:
        work = Path(tmp)
        if not args.ha_only:
            for index, (source, cuts) in enumerate(HO_CUTS, 1):
                samples = ho_ho_ho(args.source / f"{source}.mp3", cuts)
                suffix = "" if index == 1 else f"-{index}"
                encode(samples, args.output / f"ho-ho-ho{suffix}.mp3", work, -17.4, 1.41, -17.6)
            encode(correct(), args.output / "correct.mp3", work, -21, .87, -21)
        syllables = spoken_ha(args.source)
        for index, phrase in enumerate(HA_PHRASES, 1):
            samples = ha_ha_ha(syllables, phrase)
            suffix = "" if index == 1 else f"-{index}"
            encode(samples, args.output / f"ha-ha-ha{suffix}.mp3", work, -19.4, 1, -19)


if __name__ == "__main__":
    main()
