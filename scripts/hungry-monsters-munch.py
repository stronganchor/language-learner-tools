"""Rebuild Hungry Monsters' two voiced bites with soft corn puff crunches.

python scripts/hungry-monsters-munch.py 172134.mp3 172139.mp3 382660.mp3 --output media/hungry-monsters

The three recordings come from Freesound under Creative Commons Zero (CC0).
https://creativecommons.org/publicdomain/zero/1.0/

  "Nom_D_01.wav" by PaulMorek
  https://freesound.org/people/PaulMorek/sounds/172134/
  https://cdn.freesound.org/previews/172/172134_172194-hq.mp3

  "Nom_D_02.wav" by PaulMorek
  https://freesound.org/people/PaulMorek/sounds/172139/
  https://cdn.freesound.org/previews/172/172139_172194-hq.mp3

  "Chomp on Chip.wav" by bbrocer
  https://freesound.org/people/bbrocer/sounds/382660/
  https://cdn.freesound.org/previews/382/382660_4297074-hq.mp3

Use the local 44.1 kHz HQ MP3 previews, NumPy, SciPy, SoundFile and
FFmpeg with libmp3lame on PATH. No network requests are made.
"""
import argparse
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

import numpy as np
from scipy import signal
import soundfile as sf

RATE = 44100


def segment(path, start, end, speed, lowpass):
    first, last = round(start * RATE), round(end * RATE)
    samples, rate = sf.read(path, start=first, stop=last, always_2d=True)
    if rate != RATE or len(samples) != last - first:
        raise ValueError(f"Expected the full 44.1 kHz HQ preview for {path}")
    clip = signal.resample(samples.mean(axis=1), round(len(samples) / speed))
    band = signal.butter(3, (104, lowpass), "bandpass", fs=RATE, output="sos")
    clip = signal.sosfilt(band, clip)
    clip = np.tanh(clip / np.std(clip) * .29)
    clip[:240] *= np.linspace(0, 1, 240)
    clip[-1350:] *= np.linspace(1, 0, 1350)
    return clip / np.std(clip)


def bite(args, speed):
    # Drop each soft puff crunch into the closing /m/ of a different
    # vocalization. At 1.085x the crunches peak at .23 and .59 seconds,
    # at 1.56x they peak at .23 and .48 seconds.
    om = segment(args.om, 0, .400, speed, 6200)
    nom = segment(args.nom, 0, .465, speed * .956, 6200)
    gap = (len(om) - round(.005 * RATE)) / RATE
    tracks = [
        (.015, om, 1.0),
        (.015 + gap, nom, .91),
        (.156, segment(args.puff, 3.996, 4.200, .795, 3600), .53),
        (.151 + gap, segment(args.puff, 5.020, 5.220, .885, 3600), .42),
    ]
    length = max(round(t * RATE) + len(clip) for t, clip, _ in tracks)
    mix = np.zeros(length + round(.027 * RATE))
    for t, clip, level in tracks:
        start = round(t * RATE)
        mix[start:start + len(clip)] += clip * level
    mix *= min(10 ** (-22 / 20) / np.std(mix), .82 / np.max(np.abs(mix)))
    return mix


def main():
    parser = argparse.ArgumentParser(description="Rebuild both monster bites.")
    parser.add_argument("om", type=Path, help="Local HQ preview of Freesound 172134")
    parser.add_argument("nom", type=Path, help="Local HQ preview of Freesound 172139")
    parser.add_argument("puff", type=Path, help="Local HQ preview of Freesound 382660")
    parser.add_argument("--output", type=Path, default=Path.cwd())
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory(dir=args.output) as tmp:
        wav = Path(tmp) / "master.wav"
        for filename, speed in [("munch-ho.mp3", 1.085), ("munch-ha.mp3", 1.56)]:
            sf.write(wav, bite(args, speed), RATE)
            subprocess.run([
                "ffmpeg", "-loglevel", "error", "-y", "-i", wav,
                "-b:a", "128k", "-codec:a", "libmp3lame", args.output / filename,
            ], check=True)


if __name__ == "__main__":
    main()
