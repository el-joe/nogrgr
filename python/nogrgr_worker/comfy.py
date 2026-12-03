"""Image generation through the local ComfyUI (Z-Image Turbo).

Text to image, or image to image when Laravel sends a reference photo (the product photo
of a social post / ad scene): the photo is uploaded to ComfyUI, scaled to the target size,
VAE-encoded and re-generated with a partial denoise so the product stays recognisable.
Submit -> poll /history -> download /view. Sizes are rounded to multiples of 64.
"""

from __future__ import annotations

import random
import time
import uuid

import httpx

from .config import settings


class ComfyError(RuntimeError):
    pass


def _round64(value: int) -> int:
    return max(256, min(2048, int(round(value / 64.0)) * 64))


def reachable() -> tuple[bool, str | None]:
    try:
        response = httpx.get(f"{settings().comfyui_url}/system_stats", timeout=3.0)
        response.raise_for_status()
        return True, None
    except Exception as exc:  # noqa: BLE001
        return False, f"{type(exc).__name__}: {exc}"[:200]


def model_installed() -> bool:
    try:
        response = httpx.get(f"{settings().comfyui_url}/object_info/UNETLoader", timeout=5.0)
        names = response.json()["UNETLoader"]["input"]["required"]["unet_name"][0]
        return settings().comfyui_unet in names
    except Exception:  # noqa: BLE001
        return False


def _workflow(prompt: str, negative: str, width: int, height: int, seed: int, count: int, reference: str | None, denoise: float) -> dict:
    cfg = settings()
    graph: dict = {
        "1": {"class_type": "UNETLoader", "inputs": {"unet_name": cfg.comfyui_unet, "weight_dtype": "default"}},
        "2": {"class_type": "CLIPLoader", "inputs": {"clip_name": cfg.comfyui_clip, "type": cfg.comfyui_clip_type}},
        "3": {"class_type": "VAELoader", "inputs": {"vae_name": cfg.comfyui_vae}},
        "4": {"class_type": "CLIPTextEncode", "inputs": {"text": prompt, "clip": ["2", 0]}},
        "5": {"class_type": "CLIPTextEncode", "inputs": {"text": negative, "clip": ["2", 0]}},
        "13": {"class_type": "ModelSamplingAuraFlow", "inputs": {"shift": 3, "model": ["1", 0]}},
        "7": {
            "class_type": "KSampler",
            "inputs": {
                "model": ["13", 0], "positive": ["4", 0], "negative": ["5", 0], "latent_image": ["6", 0],
                "seed": seed, "steps": cfg.comfyui_steps, "cfg": 1.0, "sampler_name": "res_multistep",
                "scheduler": "simple", "denoise": 1.0,
            },
        },
        "8": {"class_type": "VAEDecode", "inputs": {"samples": ["7", 0], "vae": ["3", 0]}},
        "9": {"class_type": "SaveImage", "inputs": {"images": ["8", 0], "filename_prefix": "nogrgr_worker"}},
    }

    if reference is None:
        graph["6"] = {"class_type": "EmptySD3LatentImage", "inputs": {"width": width, "height": height, "batch_size": count}}
    else:
        graph["10"] = {"class_type": "LoadImage", "inputs": {"image": reference}}
        graph["11"] = {"class_type": "ImageScale", "inputs": {"image": ["10", 0], "upscale_method": "lanczos", "width": width, "height": height, "crop": "center"}}
        graph["12"] = {"class_type": "VAEEncode", "inputs": {"pixels": ["11", 0], "vae": ["3", 0]}}
        graph["6"] = {"class_type": "RepeatLatentBatch", "inputs": {"samples": ["12", 0], "amount": count}}
        graph["7"]["inputs"]["denoise"] = max(0.2, min(1.0, denoise))

    return graph


def _run(client: httpx.Client, workflow: dict, client_id: str) -> list[bytes]:
    response = client.post("/prompt", json={"prompt": workflow, "client_id": client_id})
    if response.status_code >= 400:
        raise ComfyError(f"ComfyUI refused the workflow ({response.status_code}): {response.text[:300]}")
    prompt_id = response.json()["prompt_id"]

    deadline = time.monotonic() + settings().comfyui_timeout
    outputs = None
    while time.monotonic() < deadline:
        entry = client.get(f"/history/{prompt_id}").json().get(prompt_id)
        if entry:
            if entry.get("status", {}).get("status_str") == "error":
                raise ComfyError("ComfyUI reported an error while generating")
            if entry.get("outputs"):
                outputs = entry["outputs"]
                break
        time.sleep(0.6)

    if outputs is None:
        raise ComfyError("ComfyUI did not finish in time")

    images: list[bytes] = []
    for node in outputs.values():
        for image in node.get("images", []):
            params = {"filename": image["filename"], "subfolder": image.get("subfolder", ""), "type": image.get("type", "output")}
            data = client.get("/view", params=params)
            if data.status_code == 200 and data.content:
                images.append(data.content)
    return images


def generate(prompt: str, width: int, height: int, count: int = 1, negative: str = "", seed: int | None = None, reference: bytes | None = None, denoise: float = 0.7) -> tuple[list[bytes], int]:
    cfg = settings()
    base = cfg.comfyui_url
    width, height = _round64(width), _round64(height)
    count = max(1, min(4, count))
    seed = seed if seed is not None else random.randint(1, 2**31 - 1)
    client_id = uuid.uuid4().hex

    with httpx.Client(base_url=base, timeout=30.0) as client:
        uploaded = None
        if reference is not None:
            name = f"nogrgr_ref_{client_id}.png"
            response = client.post("/upload/image", files={"image": (name, reference, "application/octet-stream")}, data={"overwrite": "true"})
            if response.status_code >= 400:
                raise ComfyError(f"Reference upload failed ({response.status_code})")
            uploaded = response.json().get("name", name)

        # One image per prompt (batch 1): fits an 8 GB card at 1024 px; seeds seed, seed+1, …
        images: list[bytes] = []
        for index in range(count):
            images += _run(client, _workflow(prompt, negative, width, height, seed + index, 1, uploaded, denoise), client_id)

    if not images:
        raise ComfyError("ComfyUI returned no image")

    return images, seed
