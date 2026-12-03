"""Nogrgr Python AI worker (decision #215).

FastAPI on 127.0.0.1 only, shared-secret header auth (X-Worker-Secret). Laravel calls it
through App\\Modules\\Ai\\Services\\Worker\\PythonWorkerClient — slow work from queued
jobs on `redis-long`, a single image embedding synchronously with a short timeout.

Capabilities: price data web search (scraper), Piper text to speech (ar / en), CLIP image
embeddings, image generation through the local ComfyUI. LLM calls stay in Laravel.
"""

from __future__ import annotations

import asyncio
import base64
import hmac
import logging
import time

from fastapi import Depends, FastAPI, File, Header, HTTPException, Response, UploadFile
from pydantic import BaseModel, Field

from . import __version__, comfy, embeddings, scraper, tts
from .config import settings

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s: %(message)s")
logger = logging.getLogger("nogrgr_worker")

app = FastAPI(title="Nogrgr AI worker", version=__version__, docs_url=None, redoc_url=None, openapi_url=None)
_gpu_lock = asyncio.Lock()  # one ComfyUI job at a time from this worker
_cpu_lock = asyncio.Semaphore(2)  # CLIP / Piper inference


def require_secret(x_worker_secret: str = Header(default="")) -> None:
    secret = settings().secret
    if not secret or not hmac.compare_digest(secret.encode(), x_worker_secret.encode()):
        raise HTTPException(status_code=401, detail="Invalid worker secret")


@app.on_event("startup")
async def preload() -> None:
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
    voices = tts.available_voices()
    reachable, comfy_error = await asyncio.to_thread(comfy.reachable)
    model_ok = await asyncio.to_thread(comfy.model_installed) if reachable else False

    return {
        "ok": True,
        "version": __version__,
        "capabilities": {
            "scraper": {"available": scraper.scraper_available(), "engine": "duckduckgo (ddgs) + httpx + beautifulsoup"},
            "tts": {"available": bool(voices), "engine": "piper", "voices": voices, "mp3": tts.ffmpeg_available()},
            "image_embeddings": {
                "available": embeddings.loaded() or (embeddings.installed() and embeddings.weights_cached() and embeddings.last_error() is None),
                "loaded": embeddings.loaded(), "model": embeddings.model_id(), "dims": 512 if "B-32" in settings().clip_model or "B-16" in settings().clip_model else None,
                "error": embeddings.last_error(),
            },
            "image_generation": {
                "available": reachable and model_ok, "engine": "comfyui", "url": settings().comfyui_url,
                "model": settings().comfyui_unet, "reachable": reachable, "model_installed": model_ok, "error": comfy_error,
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


class SpeechIn(BaseModel):
    text: str = Field(min_length=1, max_length=4000)
    language: str = Field(default="en", max_length=10)
    speed: float = Field(default=1.0, ge=0.5, le=2.0)
    format: str = Field(default="mp3", pattern="^(mp3|wav)$")


@app.post("/v1/tts", dependencies=[Depends(require_secret)])
async def speech(body: SpeechIn) -> Response:
    try:
        async with _cpu_lock:
            audio, fmt, voice = await asyncio.to_thread(tts.synthesize, body.text, body.language, body.speed, body.format)
    except FileNotFoundError as exc:
        raise HTTPException(status_code=503, detail=str(exc)) from exc
    return Response(content=audio, media_type="audio/mpeg" if fmt == "mp3" else "audio/wav", headers={"X-Voice": voice, "X-Audio-Format": fmt})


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


class ImageIn(BaseModel):
    prompt: str = Field(min_length=3, max_length=4000)
    negative: str = Field(default="", max_length=2000)
    width: int = Field(default=1024, ge=256, le=2048)
    height: int = Field(default=1024, ge=256, le=2048)
    count: int = Field(default=1, ge=1, le=4)
    seed: int | None = None
    reference_b64: str | None = None
    denoise: float = Field(default=0.7, ge=0.2, le=1.0)


@app.post("/v1/images/generate", dependencies=[Depends(require_secret)])
async def generate_image(body: ImageIn) -> dict:
    reference = base64.b64decode(body.reference_b64) if body.reference_b64 else None
    try:
        async with _gpu_lock:
            images, seed = await asyncio.to_thread(comfy.generate, body.prompt, body.width, body.height, body.count, body.negative, body.seed, reference, body.denoise)
    except comfy.ComfyError as exc:
        raise HTTPException(status_code=502, detail=str(exc)) from exc
    except Exception as exc:  # noqa: BLE001 - ComfyUI down / network
        raise HTTPException(status_code=503, detail=f"ComfyUI unavailable: {type(exc).__name__}") from exc
    return {"model": settings().comfyui_unet, "seed": seed, "images": [base64.b64encode(item).decode() for item in images]}
