"""Nogrgr Python AI worker (decision #215).

FastAPI on 127.0.0.1 only, shared-secret header auth (X-Worker-Secret). Laravel calls it
through App\\Modules\\Ai\\Services\\Worker\\PythonWorkerClient — the price search from the
queued job on `redis-long`, a single image embedding synchronously with a short timeout.

Capabilities: price data web search (scraper) and CLIP image embeddings. No LLM, no
image / audio / video generation (those run on OpenAI from Laravel). The worker holds no
AI provider key; logs are masked (MaskSecrets).
"""

from __future__ import annotations

import asyncio
import hmac
import logging
import re
import time

from fastapi import Depends, FastAPI, File, Header, HTTPException, UploadFile
from pydantic import BaseModel, Field

from . import __version__, embeddings, scraper
from .config import settings



class MaskSecrets(logging.Filter):
    """Masks secrets in every log line: the worker secret, bearer tokens and anything that
    looks like a provider key (sk-…), in case one is ever passed through a request."""

    PATTERNS = [
        re.compile(r"(?i)(bearer\s+)[A-Za-z0-9._\-]+"),
        re.compile(r"(?i)((?:x-worker-secret|api[_-]?key|authorization|secret|token)[\"']?\s*[:=]\s*[\"']?)[^\s,\"'}]+"),
        re.compile(r"\bsk-[A-Za-z0-9_\-]{8,}"),
    ]

    def filter(self, record: logging.LogRecord) -> bool:
        message = record.getMessage()
        secret = settings().secret
        if secret:
            message = message.replace(secret, "***")
        for pattern in self.PATTERNS:
            message = pattern.sub(lambda m: (m.group(1) if m.groups() else "") + "***", message)
        record.msg, record.args = message, ()
        return True


logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
for handler in logging.getLogger().handlers:
    handler.addFilter(MaskSecrets())
logger = logging.getLogger("nogrgr_worker")

app = FastAPI(title="Nogrgr AI worker", version=__version__, docs_url=None, redoc_url=None, openapi_url=None)
_cpu_lock = asyncio.Semaphore(2)  # CLIP inference


def require_secret(x_worker_secret: str = Header(default="")) -> None:
    secret = settings().secret
    if not secret or not hmac.compare_digest(secret.encode(), x_worker_secret.encode()):
        raise HTTPException(status_code=401, detail="Invalid worker secret")


@app.on_event("startup")
async def preload() -> None:
    for name in ("uvicorn", "uvicorn.error", "uvicorn.access"):
        for handler in logging.getLogger(name).handlers:
            handler.addFilter(MaskSecrets())
    if settings().clip_preload and embeddings.installed():
        try:
            await asyncio.to_thread(embeddings.load)
            logger.info("CLIP %s loaded", embeddings.model_id())
        except Exception:  # noqa: BLE001 - reported on /health
            logger.exception("CLIP model could not be loaded")


@app.get("/livez")
async def livez() -> dict:
    return {"ok": True}


@app.get("/health", dependencies=[Depends(require_secret)])
async def health() -> dict:
    return {
        "ok": True,
        "version": __version__,
        "capabilities": {
            "scraper": {"available": scraper.scraper_available(), "engine": "duckduckgo (ddgs) + httpx + beautifulsoup"},
            "image_embeddings": {
                "available": embeddings.loaded() or (embeddings.installed() and embeddings.weights_cached() and embeddings.last_error() is None),
                "loaded": embeddings.loaded(), "model": embeddings.model_id(), "dims": 512 if "B-32" in settings().clip_model or "B-16" in settings().clip_model else None,
                "error": embeddings.last_error(),
            },
        },
    }


class PriceSearchIn(BaseModel):
    query: str = Field(min_length=2, max_length=300)
    country: str | None = Field(default=None, max_length=2)
    domains: list[str] = Field(default_factory=list, max_length=100)
    gtin: str | None = Field(default=None, max_length=20)
    model: str | None = Field(default=None, max_length=120)
    max_results: int = Field(default=12, ge=1, le=30)


@app.post("/v1/price-search", dependencies=[Depends(require_secret)])
async def price_search(body: PriceSearchIn) -> dict:
    started = time.monotonic()
    try:
        report = await scraper.search(body.query, body.country, body.domains, body.gtin, body.model, body.max_results)
    except RuntimeError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
    result = report.__dict__
    result["seconds"] = round(time.monotonic() - started, 2)
    return result


@app.post("/v1/embeddings/image", dependencies=[Depends(require_secret)])
async def image_embedding(image: UploadFile = File(...)) -> dict:
    binary = await image.read()
    if not binary or len(binary) > 15 * 1024 * 1024:
        raise HTTPException(status_code=422, detail="Image missing or larger than 15 MB")
    try:
        async with _cpu_lock:
            vector = await asyncio.to_thread(embeddings.embed_image, binary)
    except ImportError as exc:
        raise HTTPException(status_code=503, detail="CLIP is not installed") from exc
    except OSError as exc:
        raise HTTPException(status_code=422, detail=f"Unreadable image: {exc}") from exc
    return {"model": embeddings.model_id(), "dims": len(vector), "vector": vector}
