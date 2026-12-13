"""Rebuild the Hungry Monsters munch from two local Freesound HQ previews.

python scripts/hungry-monsters-munch.py 275015.mp3 398757.mp3 --output media/hungry-monsters

Both recordings were released under Creative Commons Zero (CC0 1.0).
https://creativecommons.org/publicdomain/zero/1.0/

  "Bite (Apple)" by wadaltmon, 44.1 kHz stereo
  https://freesound.org/people/wadaltmon/sounds/275015/
  https://cdn.freesound.org/previews/275/275015_4675419-hq.mp3

  "apple - bite & chew.wav" by Anthousai, 48 kHz stereo
  https://freesound.org/people/Anthousai/sounds/398757/
  https://cdn.freesound.org/previews/398/398757_5923045-hq.mp3

Use the same NumPy, SciPy, SoundFile and FFmpeg environment as
hungry-monsters-voices.py. No external files are downloaded by this script.
"""
import argparse
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

import numpy as np
from scipy import signal
import soundfile as sf

RATE = 44100


def segment(path, expected_rate, start, end, speed):
    """Trim the bite or chew, then soften sharp transients before mixing."""
    first, last = round(start * expected_rate), round(end * expected_rate)
    samples, rate = sf.read(path, start=first, stop=last, always_2d=True)
    if rate != expected_rate or len(samples) != last - first:
        raise ValueError(f"Expected the full {expected_rate} Hz HQ preview for {path}")
    mono = samples.mean(axis=1)
    clip = signal.resample(mono, round(RATE * len(mono) / rate / speed))
    band = signal.butter(2, (95, 10400), 'bandpass', fs=RATE, output='sos')
    clip = signal.sosfilt(band, clip)
    clip = np.tanh(clip / np.std(clip) * .38)
    clip[:180] *= np.linspace(0, 1, 180)
    clip[-1200:] *= np.linspace(1, 0, 1200)
    return clip / np.std(clip)


def main():
    parser = argparse.ArgumentParser(description="Rebuild the apple munch effect.")
    parser.add_argument("bite", type=Path, help="Local HQ preview of Freesound 275015")
    parser.add_argument("chew", type=Path, help="Local HQ preview of Freesound 398757")
    parser.add_argument("--output", type=Path, default=Path.cwd())
    args = parser.parse_args()

    # The two strongest snaps land at 112 and 290 ms. Keep the second
    # recording softer for a final chew at 573 ms before the reward chime.
    bite = segment(args.bite, 44100, .083, .700, 1.13)
    chew = segment(args.chew, 48000, .849, 1.137, .96)
    first, second = round(.010 * RATE), round(.425 * RATE)
    mix = np.zeros(second + len(chew))
    mix[first:first + len(bite)] += bite
    mix[second:] += .63 * chew
    mix *= 10 ** (-20.9 / 20) / np.std(mix)

    args.output.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory(dir=args.output) as tmp:
        wav = Path(tmp) / "master.wav"
        sf.write(wav, mix, RATE)
        subprocess.run([
            "ffmpeg", "-loglevel", "error", "-y", "-i", wav,
            "-b:a", "128k", "-codec:a", "libmp3lame", args.output / "munch.mp3",
        ], check=True)


if __name__ == "__main__":
    main()
