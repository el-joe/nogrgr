"""Text to speech with Piper (self-hosted, CPU, ONNX) — Ad Studio voice-over.

One voice per language (ar, en) from <models_dir>/piper. Output is WAV from Piper,
converted to MP3 with ffmpeg when it is installed (the format the Laravel
VideoAdRenderer already muxes); WAV otherwise.
"""

from __future__ import annotations

import io
import shutil
import subprocess
import threading
import wave
from pathlib import Path

from .config import settings

_lock = threading.Lock()
_voices: dict[str, object] = {}


def voice_name(language: str) -> str:
    cfg = settings()
    return cfg.voice_ar if language.lower().startswith("ar") else cfg.voice_en


def voice_path(name: str) -> Path:
    return settings().piper_dir / f"{name}.onnx"


def available_voices() -> dict[str, str]:
    """language => voice name, only voices whose model + config files exist."""
    found = {}
    for language in ("ar", "en"):
        name = voice_name(language)
        path = voice_path(name)
        if path.is_file() and Path(f"{path}.json").is_file():
            found[language] = name
    return found


def ffmpeg_available() -> bool:
    return shutil.which("ffmpeg") is not None


def _load(name: str):
    from piper import PiperVoice  # imported lazily: keeps /health fast

    with _lock:
        if name not in _voices:
            _voices[name] = PiperVoice.load(voice_path(name), download_dir=settings().piper_dir)
        return _voices[name]


def synthesize(text: str, language: str, speed: float = 1.0, fmt: str = "mp3") -> tuple[bytes, str, str]:
    """Returns (audio bytes, format, voice name)."""
    from piper import SynthesisConfig

    name = voice_name(language)
    if language[:2] not in available_voices():
        raise FileNotFoundError(f"Piper voice {name} is not installed")

    voice = _load(name)
    buffer = io.BytesIO()
    # Piper length_scale: > 1 slower, < 1 faster.
    config = SynthesisConfig(length_scale=max(0.5, min(2.0, 1.0 / max(speed, 0.1))))
    with wave.open(buffer, "wb") as wav:
        voice.synthesize_wav(text, wav, syn_config=config)
    audio = buffer.getvalue()

    if fmt == "mp3" and ffmpeg_available():
        result = subprocess.run(
            ["ffmpeg", "-hide_banner", "-loglevel", "error", "-f", "wav", "-i", "pipe:0", "-codec:a", "libmp3lame", "-q:a", "3", "-f", "mp3", "pipe:1"],
            input=audio,
            capture_output=True,
            timeout=120,
            check=False,
        )
        if result.returncode == 0 and result.stdout:
            return result.stdout, "mp3", name

    return audio, "wav", name
