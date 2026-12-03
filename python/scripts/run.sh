#!/usr/bin/env bash
# Starts the worker in the foreground (systemd ExecStart or a dev shell).
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f worker.env ] && set -a && . ./worker.env && set +a
export HF_HOME="${NOGRGR_WORKER_MODELS_DIR:-$PWD/models}/hf" HF_HUB_OFFLINE=1
exec .venv/bin/uvicorn nogrgr_worker.main:app --host "${NOGRGR_WORKER_HOST:-127.0.0.1}" --port "${NOGRGR_WORKER_PORT:-8017}" --workers 1 --no-access-log
