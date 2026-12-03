"""Image embeddings with CLIP (open_clip, CPU) — storefront search by image.

The same model embeds catalogue images and the shopper's photo, so cosine similarity
compares like with like. Vectors are L2-normalised (cosine = dot product) and tagged
with the model id; Laravel keeps vectors of different models apart and ranks in PHP.
"""

from __future__ import annotations

import io
import threading

from .config import settings

_lock = threading.Lock()
_state: dict[str, object] = {}
_error: str | None = None


def model_id() -> str:
    cfg = settings()
    return f"clip:{cfg.clip_model}/{cfg.clip_pretrained}"


def installed() -> bool:
    try:
        import open_clip  # noqa: F401
        import torch  # noqa: F401
    except ImportError:
        return False
    return True


def loaded() -> bool:
    return "model" in _state


def last_error() -> str | None:
    return _error


def weights_cached() -> bool:
    hub = settings().hf_dir / "hub"
    return hub.is_dir() and any(hub.glob("models--*"))


def load() -> None:
    global _error
    import os

    cfg = settings()
    os.environ.setdefault("HF_HOME", str(cfg.hf_dir))
    import open_clip
    import torch

    with _lock:
        if loaded():
            return
        try:
            torch.set_num_threads(max(1, cfg.clip_threads))
            model, _, preprocess = open_clip.create_model_and_transforms(cfg.clip_model, pretrained=cfg.clip_pretrained, cache_dir=str(cfg.hf_dir / "hub"))
            model.eval()
            _state.update(model=model, preprocess=preprocess, torch=torch)
            _error = None
        except Exception as exc:  # noqa: BLE001 - reported on /health
            _error = f"{type(exc).__name__}: {exc}"[:300]
            raise


def embed_image(binary: bytes) -> list[float]:
    from PIL import Image

    load()
    torch = _state["torch"]
    image = Image.open(io.BytesIO(binary)).convert("RGB")
    tensor = _state["preprocess"](image).unsqueeze(0)
    with torch.no_grad():
        features = _state["model"].encode_image(tensor)
        features = features / features.norm(dim=-1, keepdim=True)
    return [round(float(value), 6) for value in features[0].tolist()]
