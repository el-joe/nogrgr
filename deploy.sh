#!/usr/bin/env bash
#
# Nogrgr deploy script — run after every update:  ./deploy.sh [options]
#
#   --no-pull      skip "git pull" (deploy the working tree as is)
#   --no-build     skip the Vite build
#   --no-migrate   skip database migrations
#   --clear-cache  also flush the application cache (only when cached data changed shape)
#   --branch=NAME  branch to pull (default: current branch)
#   -h | --help    show this help
#
set -Eeuo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP="$ROOT/backend"
WEB_USER="www-data"
PULL=1; BUILD=1; MIGRATE=1; CLEAR_CACHE=0; BRANCH=""

for arg in "$@"; do
  case "$arg" in
    --no-pull) PULL=0 ;;
    --no-build) BUILD=0 ;;
    --no-migrate) MIGRATE=0 ;;
    --clear-cache) CLEAR_CACHE=1 ;;
    --branch=*) BRANCH="${arg#*=}" ;;
    -h|--help) sed -n '2,11p' "$0"; exit 0 ;;
    *) echo "Unknown option: $arg" >&2; exit 1 ;;
  esac
done

step() { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31mDeploy FAILED at line %s. Site left in maintenance mode only if it was down before; run "php artisan up" if needed.\033[0m\n' "$1" >&2; }
trap 'fail $LINENO' ERR

# Run artisan/composer as the same user that owns the app files, so no root-owned cache/log files appear.
as_web() { if [ "$(id -u)" -eq 0 ]; then sudo -u "$WEB_USER" -H "$@"; else "$@"; fi; }
artisan() { as_web php "$APP/artisan" "$@"; }

cd "$ROOT"

if [ "$PULL" -eq 1 ]; then
  step "Pulling latest code"
  BRANCH="${BRANCH:-$(git rev-parse --abbrev-ref HEAD)}"
  if [ -n "$(git status --porcelain)" ]; then
    echo "Working tree has uncommitted changes; commit or stash them (or use --no-pull)." >&2
    exit 1
  fi
  git fetch --prune origin
  git pull --ff-only origin "$BRANCH"
fi

cd "$APP"
[ -f .env ] || { echo "backend/.env is missing." >&2; exit 1; }

step "Enabling maintenance mode"
WAS_DOWN=0; [ -f storage/framework/down ] && WAS_DOWN=1
artisan down --retry=60 --refresh=15 || true

step "Installing PHP dependencies"
as_web composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

if [ "$BUILD" -eq 1 ]; then
  step "Building front-end assets (Vite)"
  if [ -f package-lock.json ]; then npm ci --no-audit --no-fund; else npm install --no-audit --no-fund; fi
  npm run build
fi

step "Linking storage"
artisan storage:link --force >/dev/null 2>&1 || true

if [ "$MIGRATE" -eq 1 ]; then
  step "Running migrations"
  artisan migrate --force
  # Tenant databases (stancl/tenancy), if the command exists in this app
  if artisan list --raw 2>/dev/null | grep -q '^tenants:migrate '; then
    step "Running tenant migrations"
    artisan tenants:migrate --force
  fi
fi

step "Refreshing caches"
# Compiled caches only. The application cache (Redis) is kept: flushing it drops every store's
# product index, and each store then rebuilds its whole catalog on the next visits (decision #223).
artisan config:clear
artisan route:clear
artisan view:clear
artisan event:clear
artisan clear-compiled
if [ "$CLEAR_CACHE" -eq 1 ]; then
  artisan cache:clear
fi
artisan config:cache
artisan route:cache
artisan view:cache
artisan event:cache

step "Fixing permissions"
if [ "$(id -u)" -eq 0 ]; then
  chgrp -R "$WEB_USER" storage bootstrap/cache
  chmod -R ug+rwX storage bootstrap/cache
fi

step "Reloading PHP-FPM and workers"
if [ "$(id -u)" -eq 0 ] || sudo -n true 2>/dev/null; then
  SUDO=""; [ "$(id -u)" -ne 0 ] && SUDO="sudo"
  PHPFPM="$(systemctl list-units --type=service --no-legend 'php*-fpm.service' | awk '{print $1}' | head -1)"
  [ -n "$PHPFPM" ] && $SUDO systemctl reload "$PHPFPM"   # resets OPcache
fi
artisan queue:restart || true
artisan horizon:terminate || true     # supervisor restarts Horizon with the new code
artisan reverb:restart || true        # picks up new code (supervisor program nogrgr-reverb)

if [ "$WAS_DOWN" -eq 0 ]; then
  step "Disabling maintenance mode"
  artisan up
fi

trap - ERR
printf '\n\033[1;32mDeploy finished: %s @ %s\033[0m\n' "$(git -C "$ROOT" rev-parse --short HEAD)" "$(date '+%F %T')"
