"""Build the Hungry Monsters voice cues and synthesize the two game effects.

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
    # Use the first, lighter laugh. Space the three natural syllables out
    # with breaths so the player can hear the individual "ha" sounds.
    source = read_mono(path, 1.724)
    calls = []
    for start, end, gain in [(1.216, 1.433, .97), (1.417, 1.562, .98), (1.555, 1.724, .97)]:
        call = source[round(start * SOURCE_RATE):round(end * SOURCE_RATE)].copy()
        attack, release = round(.016 * SOURCE_RATE), round(.029 * SOURCE_RATE)
        call[:attack] *= np.linspace(0, 1, attack)
        call[-release:] *= np.linspace(1, 0, release)
        calls.extend([call * gain / np.std(call), np.zeros(round(.069 * SOURCE_RATE))])
    voice = adjust(np.concatenate(calls), (
        "asetrate=50592,aresample=44100,atempo=0.662,highpass=f=235,"
        "treble=g=2.8:f=3500"
    ), work)

    # Add short, repeatable room reflections and a soft final decay.
    t = np.arange(0, .22, 1 / RATE)
    noise = np.random.default_rng(811105).standard_normal(len(t))
    room = signal.sosfilt(signal.butter(2, 6700, fs=RATE, output="sos"), noise) * np.exp(-t / .045)
    room[t < .012] = 0
    room *= .176 / np.linalg.norm(room)
    room[0] = 1
    return signal.fftconvolve(voice, room)[:-round(.08 * RATE)]


def munch():
    """Two bites made from impact tones, snapping fibres and filtered noise."""
    sound = np.zeros(round(.55 * RATE))
    rng = np.random.default_rng(1234567)
    for onset, amount, pitch in ((.017, 1, 1), (.257, .82, 1.18)):
        offset = round(onset * RATE)
        bite = sound[offset:offset + round(.279 * RATE)]
        t = np.arange(len(bite)) / RATE
        # A quick pitch fall gives each bite weight, even on phone speakers.
        phase = 2 * np.pi * pitch * (128 * t + 4.6 * (1 - np.exp(-t / .023)))
        body = np.sin(phase) + .58 * np.sin(2 * phase) + .25 * np.sin(3 * phase)
        bite += amount * .28 * body * np.exp(-t / .048) * (1 - np.exp(-t / .002))
        # Cluster the sharpest snaps near the start of the bite, then taper.
        for _ in range(142):
            start = round((.003 + rng.exponential(.062)) * RATE)
            if start >= len(bite):
                continue
            snap = bite[start:start + round(.029 * RATE)]
            u = t[:len(snap)]
            freq = rng.uniform(740, 7180)
            decay = rng.uniform(.001, .0054)
            wave = np.sin(2 * np.pi * u * freq)
            gain = rng.uniform(.08, .55) * np.exp(-start / (RATE * .144))
            gain *= .65 + .4 * np.sin(113 * start / RATE / pitch)
            snap += amount * gain * wave * np.exp(-u / decay)

        noise = rng.standard_normal(len(t))
        for low, high, attack, length, gain in (
            (500, 1550, .018, .061, .147),
            (2300, 8200, .013, .044, .06),
            (280, 940, .055, .079, .52),
        ):
            band = signal.butter(2, [low, high], 'bandpass', fs=RATE, output='sos')
            crunch = amount * gain * signal.sosfilt(band, noise) * (t / attack) * np.exp(-t / length)
            bite += crunch * (.52 + .45 * np.sin(142 * t / pitch + 1.2))
        curve = 2 * np.pi * pitch * (248 * t - .84 * np.sin(68 * t))
        bite += amount * (.089 * np.sin(curve) + .031 * np.sin(2 * curve + .2)) * np.exp(-((t - .106) / .046)**2)
        bite[-1000:] *= np.linspace(1, 0, 1000)
    return sound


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
    parser.add_argument("ho", type=Path, help="Local HQ preview of Freesound 110641")
    parser.add_argument("ha", type=Path, help="Local HQ preview of Freesound 511171")
    parser.add_argument("--output", type=Path, default=Path.cwd())
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    with TemporaryDirectory(dir=args.output) as tmp:
        work = Path(tmp)
        ho, ha = ho_ho_ho(args.ho, work), ha_ha_ha(args.ha, work)
        encode(ho, args.output / "ho-ho-ho.mp3", work, -17.4, 1.14, -17.4)
        encode(ha, args.output / "ha-ha-ha.mp3", work, -19.4, 1, -19)
        encode(munch(), args.output / "munch.mp3", work, -13, 1.4, -19.2)
        encode(correct(), args.output / "correct.mp3", work, -21, .87, -21)


if __name__ == "__main__":
    main()
