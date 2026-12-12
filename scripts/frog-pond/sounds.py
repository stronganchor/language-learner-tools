"""Rebuild the original mono pond effects with Python, numpy, scipy and ffmpeg."""

import subprocess
from pathlib import Path

import numpy as np
from scipy.signal import butter, sosfilt


RATE = 44100
OUTPUT = Path(__file__).resolve().parents[2] / "media" / "frog-pond"


def timeline(seconds):
    return np.arange(round(seconds * RATE)) / RATE


def mix(track, start, sound):
    dest = track[round(start * RATE):]
    dest[:len(sound)] += sound[:len(dest)]


def envelope(t, attack, decay):
    return (1 - np.exp(-t / attack)) * np.exp(-t / decay)


def phase(hz):
    return 2 * np.pi * np.cumsum(hz) / RATE


def noise(rng, t, low, high):
    band = butter(2, [low, high], btype="bandpass", fs=RATE, output="sos")
    air = sosfilt(band, rng.standard_normal(len(t)))
    return air / np.std(air)


def bubble(hz, length, bend=0.64):
    # The pitch rises as a bubble detaches. Larger bubbles ring for longer.
    t = timeline(length)
    p = phase(hz * (1 + bend * (1 - np.exp(-2.8 * t / length))))
    return envelope(t, 0.0018, length / 4) * (np.sin(p) + 0.18 * np.sin(p * 2))


def chirrup(length, pitch):
    t = timeline(length)
    x = t / length
    # Pulsed throat sound, opening into a rounded, upward spring.
    p = phase(pitch * (0.9 + 1.24 * x - 0.44 * np.sin(2 * np.pi * x)))
    trill = 0.69 + 0.31 * np.cos(phase(27 + 21 * x))
    voice = np.sin(p) + 0.47 * np.sin(2 * p) + 0.25 * np.sin(3 * p) + 0.11 * np.sin(5 * p)
    return voice * trill * np.sin(np.pi * x) ** 1.35


def bell(hz, decay):
    # Soft wooden attack and inharmonic, faster-decaying glass overtones.
    t = timeline(5 * decay)
    p = 2 * np.pi * hz * t
    return (envelope(t, 0.004, decay) * np.sin(p)
            + envelope(t, 0.001, decay * 0.55) * 0.31 * np.sin(p * 2.01)
            + envelope(t, 0.0007, decay * 0.19) * 0.38 * np.sin(p * 3.94))


def water(track, rng, length, count):
    t = timeline(length)
    spray = noise(rng, t, 1250, 7400)
    body = noise(rng, t, 310, 1350)
    mix(track, 0, envelope(t, 0.009, length * 0.18) * (0.23 * body + 0.07 * spray))
    for _ in range(count):
        start = length * rng.beta(1.55, 4.4)
        hz = rng.uniform(400, 2900) * (0.65 + start / length)
        mix(track, start, rng.uniform(0.08, 0.25) * bubble(hz, 33 / hz))


def hop():
    track = np.zeros_like(timeline(0.32))
    t = timeline(0.23)
    air = noise(np.random.default_rng(1), t, 1000, 4600)
    mix(track, 0, 0.6 * bubble(245, 0.09))
    mix(track, 0.012, 0.055 * air * np.sin(np.pi * t / 0.23) ** 2)
    mix(track, 0.017, 0.58 * chirrup(0.23, 355))
    return track


def land():
    track = np.zeros_like(timeline(0.5))
    water(track, np.random.default_rng(2), 0.2, 24)
    mix(track, 0, 1.1 * bubble(185, 0.17, 1.1))
    mix(track, 0.047, 0.62 * bubble(401, 0.11))
    mix(track, 0.088, 0.42 * bell(784, 0.071))
    mix(track, 0.162, 0.52 * bell(1046.5, 0.09))
    return track


def splash():
    track = np.zeros_like(timeline(0.6))
    rng = np.random.default_rng(3)
    water(track, rng, 0.53, 185)
    # Uneven patter as spray falls back around the frog.
    for delay, level in [(0.013, 0.27), (0.082, 0.21), (0.162, 0.14), (0.26, 0.08)]:
        t = timeline(0.29)
        mix(track, delay, level * envelope(t, 0.011, 0.063) * noise(rng, t, 860, 6700))
    mix(track, 0.008, 1.18 * bubble(126, 0.24, 1.16))
    mix(track, 0.11, 0.76 * bubble(395, 0.17))
    mix(track, 0.216, 0.63 * bubble(272, 0.21))
    mix(track, 0.35, 0.51 * bubble(483, 0.14))
    mix(track, 0.434, 0.29 * bubble(721, 0.12))
    return track


def win():
    track = np.zeros_like(timeline(1.6))
    # Swing the short pickup notes into a C6 chord and a call from the frog.
    for start, hz in [(0, 392), (0.155, 523.25), (0.237, 659.25),
                      (0.39, 784), (0.621, 880), (0.702, 784), (0.858, 1046.5)]:
        mix(track, start, 0.54 * bell(hz, 0.18 if start > 0.8 else 0.096))
        mix(track, start, 0.23 * bell(hz / 2, 0.116))
    for i, hz in enumerate([261.63, 392, 659.25, 880]):
        mix(track, 0.852 + 0.017 * i, 0.23 * bell(hz, 0.16))
    mix(track, 1.043, 0.29 * chirrup(0.148, 375))
    mix(track, 1.205, 0.36 * chirrup(0.239, 428))
    return track


def render(effect):
    dry = effect()
    track = dry.copy()
    for delay, level in [(0.027, 0.102), (0.049, 0.063), (0.081, 0.043)]:
        mix(track, delay, level * dry)
    track[-1500:] *= np.linspace(1, 0, 1500) ** 2
    # Gentle transient limiting, then normalize to -18 dB RMS with peak headroom.
    track = np.tanh(track * 0.93)
    track *= min(0.126 / np.sqrt(np.mean(track ** 2)), 0.68 / np.max(np.abs(track)))
    subprocess.run([
        "ffmpeg", "-loglevel", "error", "-y", "-f", "f32le", "-ar", str(RATE),
        "-ac", "1", "-i", "pipe:0", "-c:a", "libmp3lame", "-b:a", "80k",
        "-map_metadata", "-1", str(OUTPUT / (effect.__name__ + ".mp3"))
    ], input=track.astype("<f4").tobytes(), check=True)


if __name__ == "__main__":
    OUTPUT.mkdir(parents=True, exist_ok=True)
    for sound in (hop, land, splash, win):
        render(sound)
