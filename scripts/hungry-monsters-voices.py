"""Build the two Hungry Monsters cues from local Freesound HQ previews.

python scripts/hungry-monsters-voices.py 110641.mp3 511171.mp3 --output media/hungry-monsters

Both creators released their recordings under CC0 1.0
https://creativecommons.org/publicdomain/zero/1.0/

  "santa - ho ho ho #1.wav" by canucklovingbrit
  https://freesound.org/people/canucklovingbrit/sounds/110641/
  https://cdn.freesound.org/previews/110/110641_1903175-hq.mp3

  "Laugh - female" by giordrix
  https://freesound.org/people/giordrix/sounds/511171/
  https://cdn.freesound.org/previews/511/511171_9099977-hq.mp3

No downloads. Use the 48 kHz HQ MP3s for the edit points below. Tested with
Python 3.13, NumPy 1.26.4, SciPy 1.15.2, SoundFile 0.13.1 (libsndfile 1.2.2)
and FFmpeg 7.0.1 with libmp3lame on PATH. Other builds can change MP3 bytes.
"""
import argparse
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

import numpy as np
from scipy import signal
import soundfile as sf

SOURCE_RATE = 48000
RATE = 44100


def read_mono(path, seconds):
    data, rate = sf.read(path, frames=round(seconds * SOURCE_RATE), always_2d=True)
    if rate != SOURCE_RATE or len(data) < round(seconds * SOURCE_RATE):
        raise ValueError(f"Expected the full 48 kHz HQ preview for {path}")
    return data.mean(axis=1)


def adjust(samples, filters, work):
    source, target = work / "cut.wav", work / "adjusted.wav"
    sf.write(source, samples / np.max(np.abs(samples)), SOURCE_RATE)
    subprocess.run([
        "ffmpeg", "-loglevel", "error", "-y", "-i", source,
        "-af", filters, "-c:a", "pcm_f32le", target,
    ], check=True)
    return sf.read(target)[0]


def ho_ho_ho(path, work):
    # Keep the last three calls, shorten the first pause and deepen the voice.
    source = read_mono(path, 2.218)
    calls = []
    for start, end in [(0.812, 1.130), (1.201, 2.218)]:
        call = source[round(start * SOURCE_RATE):round(end * SOURCE_RATE)].copy()
        attack, release = round(0.012 * SOURCE_RATE), round(0.024 * SOURCE_RATE)
        call[:attack] *= np.linspace(0, 1, attack)
        call[-release:] *= np.linspace(1, 0, release)
        calls.append(call)
    return adjust(np.concatenate(calls), (
        "asetrate=41472,aresample=44100,atempo=1.162,highpass=f=80,"
        "bass=g=3:f=170,treble=g=3:f=2700"
    ), work)


def ha_ha_ha(path, work):
    # Extend the breaths between syllables and taper their volume independently.
    source = read_mono(path, 12.417)
    calls = []
    for start, end, gains in [
        (11.807, 12.008, [0, .94, .91, .94, 1, .84]),
        (11.980, 12.184, [.12, 1.07, 1.08, 1, .94, .85]),
        (12.151, 12.417, [0, .75, 1.17, 1.2, 1.16, 1.07, .91, .86, .69, 0]),
    ]:
        call = source[round(start * SOURCE_RATE):round(end * SOURCE_RATE)]
        calls.append(call * np.interp(np.linspace(0, 1, len(call)), np.linspace(0, 1, len(gains)), gains))
    padded = np.pad(np.concatenate(calls), (round(.014 * SOURCE_RATE), round(.1 * SOURCE_RATE)))
    voice = adjust(padded, (
        "asetrate=51648,aresample=44100,atempo=0.584,highpass=f=82,"
        "bass=g=1:f=390,treble=g=-3.4:f=3200"
    ), work)

    # Add short, repeatable room reflections and a soft final decay.
    t = np.arange(0, .21, 1 / RATE)
    noise = np.random.default_rng(811105).standard_normal(len(t))
    room = signal.sosfilt(signal.butter(2, 4400, fs=RATE, output="sos"), noise) * np.exp(-t / .057)
    room[t < .014] = 0
    room *= .148 / np.linalg.norm(room)
    room[0] = 1
    voice = signal.fftconvolve(voice, room)[:round(1.126 * RATE)]
    fade = round(.075 * RATE)
    voice[-fade:] *= np.cos(np.linspace(0, np.pi / 2, fade)) ** 2
    return voice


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
    parser = argparse.ArgumentParser(description="Rebuild the two Hungry Monsters MP3s.")
    parser.add_argument("ho", type=Path, help="Local HQ preview of Freesound 110641")
    parser.add_argument("ha", type=Path, help="Local HQ preview of Freesound 511171")
    parser.add_argument("--output", type=Path, default=Path.cwd())
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory(dir=args.output) as tmp:
        work = Path(tmp)
        ho, ha = ho_ho_ho(args.ho, work), ha_ha_ha(args.ha, work)
        encode(ho, args.output / "ho-ho-ho.mp3", work, -17.4, 1.14, -17.4)
        encode(ha, args.output / "ha-ha-ha.mp3", work, -17.6, 1.25, -17.5)


if __name__ == "__main__":
    main()
