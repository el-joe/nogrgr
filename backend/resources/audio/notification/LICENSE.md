# Notification chime — licence

`chime.ogg` / `chime.mp3` (the panels' live-notification sound) are an **original work
made for Nogrgr**: synthesised from scratch by `generate.py` (pure-Python additive
synthesis of two soft bell strikes, G5 then C6, each with a few inharmonic partials and
exponential decays; 0.9 s) — no samples, presets or third-party recordings were used —
and encoded with ffmpeg.

Dedicated to the public domain under **CC0 1.0 Universal**
(https://creativecommons.org/publicdomain/zero/1.0/).

Regenerate:

```sh
python3 generate.py chime.wav
ffmpeg -i chime.wav -ac 1 -ar 44100 -c:a libvorbis -q:a 3 chime.ogg
ffmpeg -i chime.wav -ac 1 -ar 44100 -c:a libmp3lame -b:a 64k chime.mp3
```
