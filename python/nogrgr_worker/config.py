"""Worker settings (decision #215).

The worker's own infrastructure settings come from its environment file
(`python/worker.env`, loaded by systemd `EnvironmentFile=` or the start script). Business
settings stay in the Laravel database (decision #69): Laravel sends what a request needs
(country, trusted retailers, language, sizes) with each call. The shared secret is set in
both places: here and in Admin > Integrations > AI > Python AI worker.
"""

from __future__ import annotations

from functools import lru_cache
from pathlib import Path

from pydantic_settings import BaseSettings, SettingsConfigDict

ROOT = Path(__file__).resolve().parent.parent


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="NOGRGR_WORKER_", env_file=str(ROOT / "worker.env"), extra="ignore")

    host: str = "127.0.0.1"
    port: int = 8017
    secret: str = ""

    models_dir: Path = ROOT / "models"

    # Piper voices: <models_dir>/piper/<voice>.onnx (+ .onnx.json). One per language.
    voice_en: str = "en_US-lessac-medium"
    voice_ar: str = "ar_JO-kareem-medium"

    # CLIP image embeddings (open_clip, CPU). Weights cached under <models_dir>/hf.
    clip_model: str = "ViT-B-32"
    clip_pretrained: str = "laion2b_s34b_b79k"
    clip_threads: int = 4
    clip_preload: bool = True

    # Local ComfyUI (Z-Image Turbo).
    comfyui_url: str = "http://127.0.0.1:8188"
    comfyui_unet: str = "z_image_turbo_nvfp4.safetensors"
    comfyui_clip: str = "qwen_3_4b_fp8_mixed.safetensors"
    comfyui_clip_type: str = "lumina2"
    comfyui_vae: str = "ae.safetensors"
    comfyui_steps: int = 8
    comfyui_timeout: int = 240

    # Price scraper.
    scraper_user_agent: str = "NogrgrPriceBot/1.0 (+product price comparison; respects robots.txt)"
    scraper_page_timeout: float = 8.0
    scraper_max_pages: int = 12
    scraper_concurrency: int = 4
    scraper_max_bytes: int = 2_500_000

    @property
    def piper_dir(self) -> Path:
        return self.models_dir / "piper"

    @property
    def hf_dir(self) -> Path:
        return self.models_dir / "hf"


@lru_cache
def settings() -> Settings:
    return Settings()
