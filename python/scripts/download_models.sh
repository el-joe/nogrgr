#!/usr/bin/env bash
# Downloads the worker's models into python/models (git-ignored):
#   - Piper voices en_US-lessac-medium + ar_JO-kareem-medium (~63 MB each)
#   - CLIP ViT-B-32 laion2b_s34b_b79k weights (~605 MB)
# Disk after download: venv ~1.3 GB (torch CPU) + models ~0.75 GB.
set -euo pipefail
cd "$(dirname "$0")/.."
VENV=".venv/bin/python"
[ -f worker.env ] && set -a && . ./worker.env && set +a
MODELS="${NOGRGR_WORKER_MODELS_DIR:-$PWD/models}"
VOICE_EN="${NOGRGR_WORKER_VOICE_EN:-en_US-lessac-medium}"
VOICE_AR="${NOGRGR_WORKER_VOICE_AR:-ar_JO-kareem-medium}"
mkdir -p "$MODELS/piper" "$MODELS/hf"
"$VENV" -m piper.download_voices --download-dir "$MODELS/piper" "$VOICE_EN" "$VOICE_AR"
HF_HOME="$MODELS/hf" "$VENV" - <<PY
import open_clip
open_clip.create_model_and_transforms("${NOGRGR_WORKER_CLIP_MODEL:-ViT-B-32}", pretrained="${NOGRGR_WORKER_CLIP_PRETRAINED:-laion2b_s34b_b79k}", cache_dir="$MODELS/hf/hub")
print("CLIP ready")
PY
du -sh "$MODELS"
