"""Rebuild Hungry Monsters' vowel cues and success chime.

python scripts/hungry-monsters-voices.py SOURCE_DIR --output media/hungry-monsters

Install NumPy, SciPy, SoundFile, praat-parselmouth (tested with 0.4.7) and
FFmpeg with libmp3lame. For the apple crunch see hungry-monsters-munch.py.
Save the three CC0 previews in SOURCE_DIR named by ID, e.g. 790337.mp3.
https://creativecommons.org/publicdomain/zero/1.0/

    https://freesound.org/people/GreasyPlastic/sounds/790337/
    https://cdn.freesound.org/previews/790/790337_16393410-hq.mp3
    https://freesound.org/people/DrFortyseven/sounds/436108/
    https://cdn.freesound.org/previews/436/436108_729251-hq.mp3
    https://freesound.org/people/filmbetrachterin/sounds/414227/
    https://cdn.freesound.org/previews/414/414227_6838634-hq.mp3
"""
import argparse
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

import numpy as np
import parselmouth
from parselmouth.praat import call
from scipy import signal
import soundfile as sf

RATE = 44100

# Four separate interjections. Times are in seconds in the original previews.
OH = [
    (790337, 12.810, 13.451, .866),
    (436108, 0, .817, 1.035),
    (790337, 13.909, 14.516, .84),
    (790337, 11.482, 12.411, 1.055),
]

# A single continuous, open "ah" with four readings. Use the unmodified
# pitch for the first and last. The middle two fall and rise respectively.
# Each curve samples the original time span at equally spaced points.
# (start, end, speed, pitch Hz, local duration multiplier, relative level)
AH = [
    (.895, 1.850, 1, (), (), [0, 1, 1, 1, 1, .92, .9, 0]),
    (.901, 1.499, 1, [366, 430, 403, 382, 332, 304, 250, 224, 210, 222],
     [1, 1.32, 1.38, 1.45, 1.38], [0, 1, 1, 1, .86, .9, .91, .95, .68, .34, 0]),
    (.901, 1.360, 1, [287, 316, 360, 367, 337, 344, 359, 381, 420, 467, 463, 446],
     [1, 1.26, 1.46, 1.38, 1.2], [0, 1, 1, .79, .76, .95, 1.33, 1.55, .99, .4, 0]),
    (.910, 1.760, 1.125, (), (), [0, .85, .91, .9, 1, 1, .9, 0]),
]


def excerpt(path, start, end, cutoff):
    data, rate = sf.read(path, always_2d=True)
    if len(data) < round(end * rate):
        raise ValueError(f"Expected the full preview of {path}")
    clip = data[round(start * rate):round(end * rate)].mean(axis=1)
    clip = signal.resample_poly(clip, RATE, rate)
    return signal.sosfilt(signal.butter(2, cutoff, fs=RATE, btype="high", output="sos"), clip)


def inflect(clip, pitches, durations):
    """Use pitch-synchronous overlap-add so the vowel retains its formants."""
    sound = parselmouth.Sound(clip, RATE)
    edit = call(sound, "To Manipulation", .006, 130, 590)
    pitch = call(edit, "Extract pitch tier")
    call(pitch, "Remove points between", 0, sound.duration)
    for tier, values in [(pitch, pitches), (call(edit, "Extract duration tier"), durations)]:
        for time, value in zip(np.linspace(0, sound.duration, len(values)), values):
            call(tier, "Add point", time, value)
        call([tier, edit], "Replace pitch tier" if tier is pitch else "Replace duration tier")
    return call(edit, "Get resynthesis (overlap-add)").values[0]


def finish(clip, speed):
    if speed != 1:
        clip = signal.resample(clip, round(len(clip) / speed))
    return np.pad(clip, (round(.025 * RATE), round(.05 * RATE)))


def oh(source, recording, start, end, speed):
    clip = excerpt(source / f"{recording}.mp3", start, end, 63)
    clip *= np.interp(np.arange(len(clip)) / RATE, [0, .018, end - start - .082, end - start], [0, 1, 1, 0])
    return finish(clip, speed)


def ah(source, start, end, speed, pitches, durations, levels):
    clip = excerpt(source / "414227.mp3", start, end, 138)
    if pitches:
        clip = inflect(clip, pitches, durations)
    clip *= np.interp(np.linspace(0, 1, len(clip)), np.linspace(0, 1, len(levels)), levels)
    return finish(clip, speed)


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
    parser.add_argument("source", type=Path, help="Directory of Freesound previews")
    parser.add_argument("--output", type=Path, default=Path.cwd())
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory(dir=args.output) as tmp:
        work = Path(tmp)
        for stem, render, takes, level in [("oh", oh, OH, -18.5), ("ah", ah, AH, -19)]:
            for index, settings in enumerate(takes, 1):
                samples = render(args.source, *settings)
                suffix = "" if index == 1 else f"-{index}"
                encode(samples, args.output / f"{stem}{suffix}.mp3", work, level, 1, level)
        encode(correct(), args.output / "correct.mp3", work, -21, .87, -21)


if __name__ == "__main__":
    main()
