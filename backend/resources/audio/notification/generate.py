"""Notification chime for the panels' live bell (original, CC0).

Pure-Python additive synthesis: two soft bell strikes (G5 then C6, a rising fourth),
each built from a few gently inharmonic partials with exponential decays and a short
attack, so it reads as a pleasant "ding-ding" rather than a harsh beep. Rendered to
16-bit mono WAV at 44.1 kHz; ffmpeg converts to OGG / MP3 afterwards (see LICENSE.md).

Usage: python3 generate.py <out.wav>
"""
import math
import struct
import sys
import wave

RATE = 44100
SECONDS = 0.9

# (ratio to the fundamental, relative amplitude, decay time constant in seconds)
PARTIALS = [
    (1.0, 1.0, 0.32),
    (2.0, 0.42, 0.20),
    (2.76, 0.20, 0.12),
    (4.07, 0.08, 0.07),
    (5.40, 0.04, 0.05),
]


def strike(buf, freq, start, gain):
    first = int(start * RATE)
    attack = int(0.004 * RATE)

    for i in range(len(buf) - first):
        t = i / RATE
        env = min(1.0, i / attack) if attack else 1.0
        sample = 0.0

        for ratio, amp, decay in PARTIALS:
            sample += amp * math.exp(-t / decay) * math.sin(2 * math.pi * freq * ratio * t)

        buf[first + i] += gain * env * sample


def main(path):
    total = int(RATE * SECONDS)
    buf = [0.0] * total
    strike(buf, 783.99, 0.0, 0.55)    # G5
    strike(buf, 1046.50, 0.13, 0.6)   # C6

    # Gentle fade over the last 120 ms so the tail never clicks.
    fade = int(0.12 * RATE)
    for i in range(fade):
        buf[total - fade + i] *= 1 - i / fade

    peak = max(abs(s) for s in buf) or 1.0
    scale = 0.7 / peak

    with wave.open(path, 'wb') as out:
        out.setnchannels(1)
        out.setsampwidth(2)
        out.setframerate(RATE)
        out.writeframes(b''.join(struct.pack('<h', int(s * scale * 32767)) for s in buf))


if __name__ == '__main__':
    main(sys.argv[1] if len(sys.argv) > 1 else 'chime.wav')
