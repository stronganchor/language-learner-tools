"""Rebuild Hungry Monsters' laughs and success chime.

python scripts/hungry-monsters-voices.py SOURCE_DIR --output media/hungry-monsters

Use Python, NumPy, SciPy, SoundFile and FFmpeg with libmp3lame.
For the two bites see scripts/hungry-monsters-munch.py.

Use --ha-only to rebuild just the four pink monster cues.
Place the following Bingöl Merkez course recordings in SOURCE_DIR named by
recording ID, e.g. 5292.wav. Keep the originals outside the plugin. Each
provides only the aspirated onset of a carefully spoken ha.

    5292.wav  Ekmek_question_5292_1764911277.mp3
    5304.wav  Tavuk_question_5304_1764911264.mp3
    6291.wav  Cay_question_6291_1765395537.mp3
    6307.wav  Su_question_6307_1765395516.mp3

Place the following Freesound CC0 HQ previews in SOURCE_DIR named by ID.
https://creativecommons.org/publicdomain/zero/1.0/

    Ha performances by mvVoiceActing
    https://freesound.org/people/mvVoiceActing/sounds/238638/
    https://freesound.org/people/mvVoiceActing/sounds/219778/
    https://freesound.org/people/mvVoiceActing/sounds/238639/
    https://freesound.org/people/mvVoiceActing/sounds/223851/
    https://cdn.freesound.org/previews/{id//1000}/{id}_3298571-hq.mp3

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

# Beginning of /h/ and onset of voicing in each course recording (seconds).
HA_ONSETS = {
    5292: (.637, .724),
    5304: (.626, .710),
    6291: (.587, .684),
    6307: (.570, .673),
}

# One continuous laugh per cue, preserving the performer's breath and timing.
# (preview ID, start, end, speed, [(vowel time, onset ID, relative level), ...])
HA_PHRASES = [
    (238638, .888, 1.678, .916, [(.956, 6291, 1), (1.206, 5292, 1), (1.441, 5304, .97)]),
    (219778, .910, 1.649, .922, [(.979, 5304, .75), (1.201, 5292, 1), (1.463, 6307, 1.88)]),
    (238639, 16.343, 17.022, .877, [(16.399, 5292, .94), (16.592, 6291, 1), (16.822, 5304, 1.08)]),
    (223851, 1.259, 1.980, 1.044, [(1.321, 5304, .90), (1.551, 6291, 1.22), (1.771, 5292, 1.11)]),
]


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


def excerpt(path, start, end, cutoff):
    data, rate = sf.read(path, always_2d=True)
    samples = signal.resample_poly(data.mean(axis=1), RATE, rate)
    if len(samples) < round(end * RATE):
        raise ValueError(f"Expected the full recording of {path}")
    clip = samples[round(start * RATE):round(end * RATE)]
    return signal.sosfilt(signal.butter(3, cutoff, fs=RATE, btype="high", output="sos"), clip)


def fade(clip, attack, release):
    times = np.arange(len(clip)) / RATE
    duration = len(clip) / RATE
    return clip * np.interp(times, [0, attack, duration - release, duration], [0, 1, 1, 0])


def ha_breaths(source):
    breaths = {}
    for recording, (start, vowel) in HA_ONSETS.items():
        # Crossfade just into the vowel. Measure the breath before the vowel
        # and limit the louder voiced transition so it doesn't sound doubled.
        air = excerpt(source / f"{recording}.wav", start, vowel + .024, 260)
        level = np.std(air[round(.018 * RATE):round((vowel - start - .003) * RATE)])
        air = fade(np.tanh(air / (5 * level)) * 5, .023, .033)
        speed = 1.12
        breaths[recording] = (signal.resample(air, round(len(air) / speed)), (vowel - start) / speed)
    return breaths


def ha_ha_ha(source, breaths, preview, start, end, speed, accents):
    laugh = excerpt(source / f"{preview}.mp3", start, end, 140)
    # Balance the syllables without cutting the phrase into separate clips.
    times = [vowel + offset for vowel, _, _ in accents for offset in (-.036, .117)]
    levels = [gain for _, _, gain in accents]
    laugh *= np.interp(np.arange(len(laugh)) / RATE + start, times, np.repeat(levels, 2))
    laugh = fade(signal.resample(laugh, round(len(laugh) / speed)), .045, .061)
    lead = .068
    clip = np.pad(laugh / np.std(laugh), (round(lead * RATE), round(.054 * RATE)))
    for vowel, recording, _ in accents:
        breath, duration = breaths[recording]
        offset = round((lead + (vowel - start) / speed + .010 - duration) * RATE)
        clip[offset:offset+len(breath)] += breath * .60
    return clip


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
    parser.add_argument("source", type=Path, help="Directory of course recordings and Freesound previews")
    parser.add_argument("--ha-only", action="store_true", help="Rebuild just the four ha cues")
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
        breaths = ha_breaths(args.source)
        for index, phrase in enumerate(HA_PHRASES, 1):
            samples = ha_ha_ha(args.source, breaths, *phrase)
            suffix = "" if index == 1 else f"-{index}"
            encode(samples, args.output / f"ha-ha-ha{suffix}.mp3", work, -19.4, 1, -19)


if __name__ == "__main__":
    main()
