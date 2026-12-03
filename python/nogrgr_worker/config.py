"""Worker settings (decision #215).

INFRASTRUCTURE ONLY, from `python/worker.env` (systemd `EnvironmentFile=` or the start
script): bind host / port, model folder, CLIP model, scraper limits and the shared worker
secret (generated in Admin > Integrations > AI > Python AI worker and copied here).

No AI provider key (OpenAI, FreeLLMAPI or any other) is ever configured here or read
from the environment: provider keys live only in the Laravel database (decision #69).
If an endpoint ever needs a provider, Laravel's PythonWorkerClient sends the credentials
with that request; the worker keeps them in memory for the request only and never logs
them (see main.MaskSecrets).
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

    # CLIP image embeddings (open_clip, CPU). Weights cached under <models_dir>/hf.
    clip_model: str = "ViT-B-32"
    clip_pretrained: str = "laion2b_s34b_b79k"
    clip_threads: int = 4
    clip_preload: bool = True

    # Price scraper.
    scraper_user_agent: str = "NogrgrPriceBot/1.0 (+product price comparison; respects robots.txt)"
    scraper_page_timeout: float = 8.0
    scraper_max_pages: int = 12
    scraper_concurrency: int = 4
    scraper_max_bytes: int = 2_500_000

    @property
    def hf_dir(self) -> Path:
        return self.models_dir / "hf"


@lru_cache
def settings() -> Settings:
    return Settings()
