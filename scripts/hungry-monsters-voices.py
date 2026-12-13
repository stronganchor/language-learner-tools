"""Build four versions of each Hungry Monsters laugh and the success chime.

For the bite sound, see scripts/hungry-monsters-munch.py.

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


# Each row describes a whole laugh. Each syllable has a start and end
# pitch offset (semitones), a pause adjustment (ms) and a relative gain (dB).
# The three shapes stress the middle, first and last vowel respectively.
HO_TAKES = [
    [(-1.35, -.4, 0, -.7), (1.68, 1.05, -32, 1.15), (.18, -.8, 78, -.8)],
    [(1.65, .86, 0, 1.4), (.11, -1.48, 47, -.4), (-.95, -.12, -45, -.65)],
    [(-.8, -1.1, 0, -.35), (-.46, .63, -32, -.9), (.68, 2.25, -43, 1.1)],
]
HA_TAKES = [
    [(-1.35, -.5, 0, -.65), (2.3, 1.85, -28, 1.25), (-.12, -1.2, 42, -.5)],
    [(.44, .6, 0, 1.45), (.43, -.88, -29, .05), (-.86, -1.25, -44, -.9)],
    [(-1.7, -1.22, 0, -.2), (-.88, .16, 22, -.55), (1.15, 2.72, -53, 1.0)],
]


def inflect(voice, breaks, contour, short_tail=False):
    """Vary the three syllables independently, joining them at breath gaps."""
    calls = np.split(voice, [round(t * RATE) for t in breaks])
    if short_tail:
        # Shorten the final sustained "ho" without raising its pitch.
        audio = subprocess.run([
            "ffmpeg", "-loglevel", "error", "-f", "f64le", "-ar", str(RATE),
            "-ac", "1", "-i", "-", "-af", "atempo=1.23", "-f", "f64le", "-",
        ], input=calls[-1].astype("<f8").tobytes(), capture_output=True, check=True)
        calls[-1] = np.frombuffer(audio.stdout, dtype="<f8")

    parts = []
    fade = round(.011 * RATE)
    for samples, (start, end, pause, gain) in zip(calls, contour):
        pitch = np.linspace(start, end, len(samples))
        # Integrate the reciprocal playback rate to smoothly bend the pitch.
        clock = np.cumsum(2 ** (-pitch / 12))
        call = np.interp(np.arange(round(clock[-1])), clock, samples) * 10 ** (gain / 20)
        gap = round(pause * RATE / 1000)
        if gap < 0:
            call = call[-gap:]
        elif gap > 0:
            parts.append(np.zeros(gap))
        call[:fade] *= np.linspace(0, 1, fade)
        call[-fade:] *= np.linspace(1, 0, fade)
        parts.append(call)
    return np.concatenate(parts)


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
        for stem, voice, breaks, takes, levels in [
            ("ho-ho-ho", ho, (.330, .612), HO_TAKES, (-17.4, 1.14, -17.4)),
            ("ha-ha-ha", ha, (.370, .673), HA_TAKES, (-19.4, 1, -19)),
        ]:
            encode(voice.copy(), args.output / f"{stem}.mp3", work, *levels)
            for number, contour in enumerate(takes, start=2):
                take = inflect(voice, breaks, contour, short_tail=stem == "ho-ho-ho" and number == 3)
                encode(take, args.output / f"{stem}-{number}.mp3", work, *levels)
        encode(correct(), args.output / "correct.mp3", work, -21, .87, -21)


if __name__ == "__main__":
    main()
