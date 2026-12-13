"""Rebuild Hungry Monsters' laughs and success chime.

python scripts/hungry-monsters-voices.py SOURCE_DIR --output media/hungry-monsters

Place the HQ MP3 previews below in SOURCE_DIR named by ID, e.g. 331333.mp3.
All are CC0 1.0 (https://creativecommons.org/publicdomain/zero/1.0/).
Use Python, NumPy, SciPy, SoundFile and FFmpeg with libmp3lame.
For the two bites see scripts/hungry-monsters-munch.py.

    331333.mp3  "Santa Claus Merry Christmas Ho-Ho-Ho.mp3" by metaepitome
    https://freesound.org/people/metaepitome/sounds/331333/
    https://cdn.freesound.org/previews/331/331333_1053041-hq.mp3
    110641.mp3  "santa - ho ho ho #1.wav" by canucklovingbrit
    https://freesound.org/people/canucklovingbrit/sounds/110641/
    https://cdn.freesound.org/previews/110/110641_1903175-hq.mp3
    110642.mp3  "santa - ho ho ho #2.wav" by canucklovingbrit
    https://freesound.org/people/canucklovingbrit/sounds/110642/
    https://cdn.freesound.org/previews/110/110642_1903175-hq.mp3
    238638.mp3, 219778.mp3 and 238639.mp3 by mvVoiceActing
    https://freesound.org/people/mvVoiceActing/sounds/238638/
    https://freesound.org/people/mvVoiceActing/sounds/219778/
    https://freesound.org/people/mvVoiceActing/sounds/238639/
    https://cdn.freesound.org/previews/238/238638_3298571-hq.mp3
    https://cdn.freesound.org/previews/219/219778_3298571-hq.mp3
    https://cdn.freesound.org/previews/238/238639_3298571-hq.mp3
    622008.mp3 by rydra_wong
    https://freesound.org/people/rydra_wong/sounds/622008/
    https://cdn.freesound.org/previews/622/622008_13685159-hq.mp3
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

# Four separate performances. Preserve each voice at its original pitch
# and speed. The final field adds seconds of space at selected breath gaps.
HA_CUTS = [
    (238638, .880, 1.686, [(1.371, .036)]),
    (219778, .900, 1.641, [(1.183, .042), (1.433, .075)]),
    (238639, 16.323, 17.030, []),
    (622008, 1.316, 2.011, [(1.588, .038), (1.799, .101)]),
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


def ha_ha_ha(path, start, end, pauses):
    first, last = round(start * RATE), round(end * RATE)
    data, rate = sf.read(path, start=first, stop=last, always_2d=True)
    if rate != RATE or len(data) != last - first:
        raise ValueError(f"Expected the full 44.1 kHz HQ preview of {path}")
    clip = signal.sosfilt(signal.butter(3, 185, fs=RATE, btype="high", output="sos"), data.mean(axis=1))
    if path.stem == "219778":
        # Soften the first accent and bring out the quiet third syllable.
        clip *= np.interp(np.arange(len(clip)) / RATE + start,
                          [.900, 1.147, 1.190, 1.401, 1.438, 1.640],
                          [.58, .58, .72, .72, 1.37, 1.37])
    clip[:720] *= np.linspace(0, 1, 720)
    clip[-2320:] *= np.linspace(1, 0, 2320)
    for time, extra in reversed(pauses):
        cut = round((time - start) * RATE)
        clip[cut-190:cut] *= np.linspace(1, 0, 190)
        clip[cut:cut+190] *= np.linspace(0, 1, 190)
        clip = np.concatenate((clip[:cut], np.zeros(round(extra * RATE)), clip[cut:]))
    return np.pad(clip, (0, round(.064 * RATE)))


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
    parser.add_argument("source", type=Path, help="Directory of local Freesound HQ previews named by ID")
    parser.add_argument("--output", type=Path, default=Path.cwd())
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory(dir=args.output) as tmp:
        work = Path(tmp)
        for stem, builder, cuts, levels in [
            ("ho-ho-ho", ho_ho_ho, HO_CUTS, (-17.4, 1.41, -17.6)),
            ("ha-ha-ha", ha_ha_ha, HA_CUTS, (-19.4, 1, -19)),
        ]:
            for number, (source, *settings) in enumerate(cuts, 1):
                samples = builder(args.source / f"{source}.mp3", *settings)
                suffix = "" if number == 1 else f"-{number}"
                encode(samples, args.output / f"{stem}{suffix}.mp3", work, *levels)
        encode(correct(), args.output / "correct.mp3", work, -21, .87, -21)


if __name__ == "__main__":
    main()
