#!/usr/bin/env bash
# Downloads the worker's only model into python/models (git-ignored):
#   CLIP ViT-B-32 laion2b_s34b_b79k weights (~580 MB).
# Disk after download: venv ~1.2 GB (torch CPU) + models ~0.58 GB.
set -euo pipefail
cd "$(dirname "$0")/.."
VENV=".venv/bin/python"
[ -f worker.env ] && set -a && . ./worker.env && set +a
MODELS="${NOGRGR_WORKER_MODELS_DIR:-$PWD/models}"
mkdir -p "$MODELS/hf"
HF_HOME="$MODELS/hf" "$VENV" - <<PY
import open_clip
open_clip.create_model_and_transforms("${NOGRGR_WORKER_CLIP_MODEL:-ViT-B-32}", pretrained="${NOGRGR_WORKER_CLIP_PRETRAINED:-laion2b_s34b_b79k}", cache_dir="$MODELS/hf/hub")
print("CLIP ready")
PY
du -sh "$MODELS"
