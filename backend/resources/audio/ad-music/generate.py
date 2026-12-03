"""Procedural background tracks for the Ad Studio music library (original, CC0).

Pure-Python additive synthesis: chord pads, a bass line, an arpeggio and simple
drums, rendered to 16-bit mono WAV at 22.05 kHz; ffmpeg converts to MP3 afterwards.
"""
import math
import random
import struct
import sys
import wave

RATE = 22050
SECONDS = 30

NOTE = {n: i for i, n in enumerate(['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'])}


def freq(name, octave):
    return 440.0 * 2 ** ((NOTE[name] + 12 * (octave + 1) - 69) / 12)


def chord(root, quality, octave=4):
    steps = {'maj': [0, 4, 7], 'min': [0, 3, 7], 'maj7': [0, 4, 7, 11], 'min7': [0, 3, 7, 10], 'sus2': [0, 2, 7]}[quality]
    base = NOTE[root] + 12 * (octave + 1)
    return [440.0 * 2 ** ((base + s - 69) / 12) for s in steps]


def osc(kind, phase):
    if kind == 'sine':
        return math.sin(phase)
    if kind == 'tri':
        x = (phase / (2 * math.pi)) % 1.0
        return 4 * abs(x - 0.5) - 1
    if kind == 'saw':
        x = (phase / (2 * math.pi)) % 1.0
        return 2 * x - 1
    if kind == 'square':
        return 1.0 if math.sin(phase) >= 0 else -1.0
    return 0.0


def render(spec, path):
    random.seed(spec['seed'])
    total = RATE * SECONDS
    buf = [0.0] * total
    bpm = spec['bpm']
    beat = 60.0 / bpm
    bar = beat * 4
    prog = spec['progression']

    # Pads: one chord per bar, slow attack / release, two detuned voices.
    for b in range(int(SECONDS / bar) + 1):
        root, quality = prog[b % len(prog)]
        notes = chord(root, quality, spec.get('pad_octave', 4))
        start = int(b * bar * RATE)
        length = int(bar * RATE)
        for n in notes:
            for detune in (1.0, 1.003):
                f = n * detune
                for i in range(length):
                    t = start + i
                    if t >= total:
                        break
                    env = min(1.0, i / (0.25 * RATE)) * min(1.0, (length - i) / (0.3 * RATE))
                    buf[t] += spec['pad'] * env * osc(spec['pad_wave'], 2 * math.pi * f * i / RATE)

    # Bass: root note on beats (pattern), short pluck.
    for b in range(int(SECONDS / bar) + 1):
        root, _ = prog[b % len(prog)]
        f = freq(root, 2)
        for step in spec['bass_steps']:
            start = int((b * bar + step * beat / 2) * RATE)
            length = int(beat * 0.45 * RATE)
            for i in range(length):
                t = start + i
                if t >= total:
                    break
                env = math.exp(-i / (0.18 * RATE))
                buf[t] += spec['bass'] * env * osc('tri', 2 * math.pi * f * i / RATE)

    # Arpeggio: chord tones in eighths / sixteenths.
    if spec['arp'] > 0:
        div = spec['arp_div']
        for b in range(int(SECONDS / bar) + 1):
            root, quality = prog[b % len(prog)]
            notes = chord(root, quality, spec.get('arp_octave', 5))
            for k in range(4 * div):
                f = notes[(k * spec['arp_step']) % len(notes)]
                start = int((b * bar + k * beat / div) * RATE)
                length = int(beat / div * 0.9 * RATE)
                for i in range(length):
                    t = start + i
                    if t >= total:
                        break
                    env = math.exp(-i / (spec['arp_decay'] * RATE))
                    buf[t] += spec['arp'] * env * osc(spec['arp_wave'], 2 * math.pi * f * i / RATE)

    # Drums.
    beats = int(SECONDS / beat) + 1
    for k in range(beats):
        base = k * beat
        if spec['kick'] > 0 and (k % spec['kick_every'] == 0):
            start = int(base * RATE)
            for i in range(int(0.35 * RATE)):
                t = start + i
                if t >= total:
                    break
                f = 50 + 90 * math.exp(-i / (0.03 * RATE))
                buf[t] += spec['kick'] * math.exp(-i / (0.12 * RATE)) * math.sin(2 * math.pi * f * i / RATE)
        if spec['snare'] > 0 and k % 4 == 2:
            start = int(base * RATE)
            for i in range(int(0.2 * RATE)):
                t = start + i
                if t >= total:
                    break
                buf[t] += spec['snare'] * math.exp(-i / (0.05 * RATE)) * (random.random() * 2 - 1)
        if spec['hat'] > 0:
            for half in (0, 0.5):
                start = int((base + half * beat) * RATE)
                for i in range(int(0.05 * RATE)):
                    t = start + i
                    if t >= total:
                        break
                    buf[t] += spec['hat'] * (0.6 if half else 1.0) * math.exp(-i / (0.012 * RATE)) * (random.random() * 2 - 1)

    # Fade in / out so a loop or an end cut never clicks; normalise.
    fade = int(1.0 * RATE)
    for i in range(fade):
        buf[i] *= i / fade
        buf[total - 1 - i] *= i / fade
    peak = max(abs(x) for x in buf) or 1.0
    gain = 0.89 / peak
    with wave.open(path, 'wb') as out:
        out.setnchannels(1)
        out.setsampwidth(2)
        out.setframerate(RATE)
        out.writeframes(b''.join(struct.pack('<h', int(max(-1.0, min(1.0, x * gain)) * 32767)) for x in buf))


TRACKS = {
    'city-lights': dict(seed=1, bpm=112, progression=[('C', 'maj'), ('G', 'maj'), ('A', 'min'), ('F', 'maj')], pad=0.10, pad_wave='saw', bass=0.5, bass_steps=[0, 3, 4, 7], arp=0.16, arp_div=2, arp_step=1, arp_wave='square', arp_decay=0.08, kick=0.9, kick_every=1, snare=0.25, hat=0.08),
    'sunday-drive': dict(seed=2, bpm=100, progression=[('D', 'maj'), ('A', 'maj'), ('B', 'min'), ('G', 'maj')], pad=0.09, pad_wave='tri', bass=0.5, bass_steps=[0, 2, 4, 6], arp=0.18, arp_div=2, arp_step=2, arp_wave='tri', arp_decay=0.12, kick=0.8, kick_every=2, snare=0.22, hat=0.07),
    'neon-run': dict(seed=3, bpm=120, progression=[('A', 'min'), ('F', 'maj'), ('C', 'maj'), ('G', 'maj')], pad=0.09, pad_wave='saw', bass=0.55, bass_steps=[0, 1, 2, 3, 4, 5, 6, 7], arp=0.14, arp_div=4, arp_step=1, arp_wave='saw', arp_decay=0.05, kick=0.95, kick_every=1, snare=0.28, hat=0.09),
    'soft-morning': dict(seed=4, bpm=76, progression=[('F', 'maj7'), ('A', 'min7'), ('D', 'min7'), ('C', 'maj7')], pad=0.12, pad_wave='sine', bass=0.35, bass_steps=[0, 4], arp=0.12, arp_div=2, arp_step=1, arp_wave='sine', arp_decay=0.3, kick=0.0, kick_every=4, snare=0.0, hat=0.03),
    'lazy-waves': dict(seed=5, bpm=84, progression=[('E', 'min7'), ('C', 'maj7'), ('G', 'maj7'), ('D', 'sus2')], pad=0.12, pad_wave='tri', bass=0.38, bass_steps=[0, 3, 4], arp=0.1, arp_div=1, arp_step=1, arp_wave='sine', arp_decay=0.5, kick=0.45, kick_every=2, snare=0.0, hat=0.04),
    'velvet-hour': dict(seed=6, bpm=90, progression=[('D', 'min7'), ('G', 'min7'), ('C', 'maj7'), ('F', 'maj7')], pad=0.13, pad_wave='sine', bass=0.4, bass_steps=[0, 3, 5], arp=0.11, arp_div=2, arp_step=3, arp_wave='tri', arp_decay=0.25, kick=0.5, kick_every=2, snare=0.12, hat=0.05),
    'fast-lane': dict(seed=7, bpm=128, progression=[('E', 'min'), ('C', 'maj'), ('D', 'maj'), ('B', 'min')], pad=0.08, pad_wave='saw', bass=0.6, bass_steps=[0, 1, 2, 3, 4, 5, 6, 7], arp=0.15, arp_div=4, arp_step=2, arp_wave='square', arp_decay=0.04, kick=1.0, kick_every=1, snare=0.3, hat=0.1),
    'horizon': dict(seed=8, bpm=70, progression=[('A', 'min'), ('F', 'maj'), ('C', 'maj'), ('E', 'min')], pad=0.16, pad_wave='saw', pad_octave=3, bass=0.45, bass_steps=[0], arp=0.1, arp_div=1, arp_step=1, arp_wave='sine', arp_decay=0.8, arp_octave=5, kick=0.7, kick_every=4, snare=0.0, hat=0.0),
}

if __name__ == '__main__':
    out = sys.argv[1]
    for key, spec in TRACKS.items():
        render(spec, f'{out}/{key}.wav')
        print(key)
