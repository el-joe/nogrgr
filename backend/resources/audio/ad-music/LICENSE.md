# Ad Studio music library — licence

The eight background tracks in this folder (`*.mp3`) are **original works made for
Nogrgr**: they were synthesised from scratch by `generate.py` (pure-Python additive
synthesis of chord pads, bass, arpeggios and simple drums — no samples, loops, presets or
third-party recordings were used) and encoded with ffmpeg
(`lowpass=f=7000,aecho=0.8:0.6:60:0.25`, mono, 22.05 kHz, 64 kbit/s MP3).

They are dedicated to the public domain under **CC0 1.0 Universal**
(https://creativecommons.org/publicdomain/zero/1.0/): anyone, including every store on the
platform, may use, modify and publish them in ads on any network, commercially, without
attribution and without royalties.

| File | Title | Mood | Style | Length |
|---|---|---|---|---|
| city-lights.mp3 | City Lights | Upbeat | Upbeat pop, 112 BPM | 0:30 |
| sunday-drive.mp3 | Sunday Drive | Upbeat | Upbeat indie, 100 BPM | 0:30 |
| neon-run.mp3 | Neon Run | Upbeat | Synth pop, 120 BPM | 0:30 |
| fast-lane.mp3 | Fast Lane | Energetic | Driving electro, 128 BPM | 0:30 |
| soft-morning.mp3 | Soft Morning | Chill | Ambient keys, 76 BPM | 0:30 |
| lazy-waves.mp3 | Lazy Waves | Chill | Lo-fi chill, 84 BPM | 0:30 |
| velvet-hour.mp3 | Velvet Hour | Luxury | Smooth lounge, 90 BPM | 0:30 |
| horizon.mp3 | Horizon | Cinematic | Cinematic pad, 70 BPM | 0:30 |

Regenerate: `python3 generate.py <out-dir>` then the ffmpeg line above per WAV. Tracks
loop seamlessly (1 s fade in / out) for 60-second ads.
