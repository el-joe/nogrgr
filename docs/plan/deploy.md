# Deploy steps

Run from `backend/` on every release, in this order. Every step is idempotent, so a
failed deploy can simply be re-run.

```bash
php artisan down                                 # optional: maintenance mode
composer install --no-dev --optimize-autoloader
npm ci && npm run build

php artisan migrate --force                      # central database
php artisan tenants:migrate --force              # every store database

php artisan permissions:sync                     # PermissionCatalog → central + every store (QA-P5-019)
php artisan localization:sync-static-texts       # new storefront base keys → every store (decision #57)
php artisan finance:backfill-ledger              # ledger postings missing or drifted from ORDER_FORMULAS §3
php artisan orders:backfill-sold-counts          # sold_count of existing orders, idempotent (decision #190)
php artisan catalog:initial-sync --all            # ONE-TIME (release of decision #205): existing stores get the catalog published before they opened
php artisan storefront:reindex                   # ONE-TIME (release of decision #224) and after a manual SQL change: queues the product index of every store in small chunks

php artisan optimize                             # config, routes, views, events cache
php artisan queue:restart                        # Horizon: php artisan horizon:terminate
php artisan reverb:restart
php artisan up
```

**First deploy of a fresh server only** (after the steps above): create the first platform
admin. It syncs the central permissions + `super-admin` role, asks the name, email and a
hidden, confirmed password (12+ characters with letters, numbers and symbols), refuses an
email that is already an admin and never prints the password:

```bash
php artisan admin:create                         # interactive
# CI / provisioning scripts: password from the environment (kept out of history and `ps`)
ADMIN_PASSWORD='…' php artisan admin:create --no-interaction --name="Platform owner" --email=owner@example.com
```

Then sign in at `/admin/login`; further admins are added from Admin › Admins.

## Cache, sessions and storefront speed (decision #190)

Production keeps cache **and** sessions in Redis (client-approved; no Octane). Required `.env`
lines (infrastructure only, decision #69):

```dotenv
CACHE_STORE=redis              # required: store caches are tagged per tenant (stancl), the
                               # database driver has no tags
SESSION_DRIVER=redis
SESSION_CONNECTION=session     # Redis database REDIS_SESSION_DB (default 3): cache:clear never signs anyone out
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=…
REDIS_PORT=6379
# REDIS_DB=0 (queues) · REDIS_CACHE_DB=1 · REDIS_TENANT_DB=2 · REDIS_SESSION_DB=3 — keep them distinct
APP_DEBUG=false                # also keeps the dev Server-Timing header off (APP_SERVER_TIMING)
```

- `php artisan optimize` on every release (config / routes / views / events cache) and PHP-FPM with
  OPcache on (`opcache.enable=1`, `opcache.validate_timestamps=0`, `opcache.memory_consumption=256`);
  without them the ~25 ms framework boot measured locally is paid on every request.
- Switching sessions from `database` to `redis` signs every visitor out once; do it in a quiet hour.
- What is cached and how it is dropped: host → store lookup (tenant / domain saves), product index
  per store + country + locale (head + slices, ≤ 5 min, catalog / badge / label / promotion events),
  resolved theme per store + country (theme setting, custom theme publish, admin theme changes),
  store settings map (every settings write). After a manual SQL change run `php artisan cache:clear`.
- The storefront product index is a table in every store database (decision #224), not a cache:
  `cache:clear` does not touch it. It is updated per product on the `index` queue (Horizon
  `supervisor-index`) when products, prices, stock, sales, badges, labels or reviews change; flash
  sale starts / ends are swept every minute by `storefront:reindex-flash` (scheduler). A store
  without rows yet (before `storefront:reindex` ran) shows empty listings, never an error.
  Release of #224 only, to drop the old rebuild jobs still queued on Redis before Horizon restarts:
  `php artisan horizon:terminate`, then `php artisan horizon:clear redis-long --queue=long --force`
  (the old `RebuildProductIndex` jobs were on queue `long` of connection `redis-long`; this also drops
  any other job waiting there, so pick a quiet moment), then start Horizon and run `storefront:reindex`.
- 4 GB server (storefront pages < 500 ms): a page peaks at ~80 MB, so cap PHP-FPM at
  `pm = static`, `pm.max_children = 20` (≈ 1.6 GB); MySQL `innodb_buffer_pool_size = 1G`; Redis
  `maxmemory 512mb` with `maxmemory-policy volatile-lru` (every cache key has a TTL; queues keep
  theirs); Horizon's two supervisors at `maxProcesses = 1` (an index build peaks at ~150 MB). The
  image-search service (≈ 1–2 GB) does not fit next to them: run it on another host.
- Recommended Nginx lines (not relied on, the client did not approve server changes): `gzip on;
  gzip_types text/css application/javascript application/json image/svg+xml;` and
  `location /build/ { expires 1y; add_header Cache-Control "public, immutable"; }`.
- Measuring on a staging box: `APP_SERVER_TIMING=true` (with APP_ENV≠production) adds a
  `Server-Timing` header; `php artisan storefront:perf --stores=… --port=… [--cold]` prints server
  ms + queries per page. Never enable it in production (it is ignored there anyway).

## Compression and asset caching — recommended Nginx lines (decision #191)

Not applied and not relied on (the client did not approve server changes); PageSpeed numbers in
decision #191 are reported with and without them. Built assets under `/build/` have content
hashes in their names, so they can be cached for a year:

```nginx
# inside the server { } of the central site and of the store hosts
gzip on;
gzip_comp_level 6;
gzip_min_length 1024;
gzip_vary on;
gzip_proxied any;
gzip_types text/plain text/css text/xml application/xml application/javascript application/json
           application/ld+json image/svg+xml font/ttf application/vnd.ms-fontobject;
# brotli (needs the ngx_brotli module) — better than gzip for CSS / JS / HTML
# brotli on; brotli_comp_level 5; brotli_types <same list as gzip_types>;

location /build/ {
    expires 1y;
    add_header Cache-Control "public, max-age=31536000, immutable";
    access_log off;
    try_files $uri =404;
}
location ~* ^/(storage|tenancy/assets)/.+\.(avif|webp|jpe?g|png|svg|woff2)$ {
    expires 30d;
    add_header Cache-Control "public, max-age=2592000";
    try_files $uri /index.php?$query_string;
}
```

Also recommended: HTTP/2 (`listen 443 ssl http2;`) — the storefront loads one stylesheet plus a
handful of small JS chunks per page, which HTTP/2 multiplexes. Effect measured locally through a
gzip + immutable-cache proxy: see the "with compression" column in decision #191.

## Queue workers

Two Redis queue connections, each with its own `retry_after` above the longest job it runs
(otherwise Redis hands a still-running job to a second worker and it runs twice):

| Connection | Queues (priority order) | Jobs | Job timeout | `retry_after` |
|---|---|---|---|---|
| `redis` | `default`, `notifications` (database + Reverb + mail notifications), `mail` (verify / reset / invitation mails) | everything short | 60 s | `REDIS_QUEUE_RETRY_AFTER` = 90 |
| `redis-long` | `provisioning` (new store databases — without it a new store stays on "Preparing your store …"), `long` | every job above a minute (`App\Shared\Support\LongQueue` / `RunsOnLongQueue`): AI video ad (900 s), AI translation runs and chunks, social posts, price finder, image index, store "translate missing", catalog import pages, price lists, video posters, cache tools and the fixed-shipping recompute (1800 s) | up to 1800 s | `REDIS_LONG_QUEUE_RETRY_AFTER` = 1900 |

Keep `REDIS_LONG_QUEUE_RETRY_AFTER` above 1800 and `REDIS_QUEUE_RETRY_AFTER` above 60.
Horizon (`config/horizon.php`) runs them with two supervisors, so a long job never blocks
the short queues: `supervisor-1` (`redis`: default, notifications, mail · timeout 60 ·
production up to 10 processes) and `supervisor-long` (`redis-long`: provisioning, long ·
timeout 1800 · memory 192 MB · production 1 process) and `supervisor-index` (`redis`: index ·
timeout 60 · memory 128 MB · 1 process; storefront product index chunks, decision #224).

**Timeouts and memory are only enforced when:** the PHP CLI that runs Horizon has `pcntl`
(`php -m | grep pcntl`; without it a job's `$timeout` is ignored and a stuck job runs for ever),
and the CLI `memory_limit` is finite (Ubuntu's CLI php.ini ships `-1`; set e.g. `memory_limit = 256M`
in `/etc/php/8.3/cli/conf.d/99-horizon.ini`). Horizon's `memory` only restarts a worker *between*
jobs, so the CLI limit is what stops one runaway job.

```bash
php artisan horizon                              # production (Supervisor keeps it running)
# without Horizon: two Supervisor programs, one per connection
php artisan queue:work redis      --queue=default,notifications,mail --memory=512  --timeout=60   --tries=3
php artisan queue:work redis      --queue=index                      --memory=128  --timeout=60   --tries=3
php artisan queue:work redis-long --queue=provisioning,long          --memory=1024 --timeout=1800 --tries=3
```

Supervisor program for Horizon: `stopwaitsecs=1810` (above the 1800 s job timeout, so a
deploy's `horizon:terminate` lets a running video ad / translation run finish instead of
killing it). Same for the `redis-long` worker program without Horizon.

`tests/Unit/Architecture/HorizonQueuesTest.php` fails when code uses a queue no supervisor
runs, when a job above 60 s is not on the long connection, or when a `retry_after` is not
above its supervisor's timeout.

## Python AI worker (decision #215)

Optional service on the same server. It does exactly two things: **price data web search**
(search + fetch + parse the trusted retailers' pages → candidate offers for the price finder)
and **CLIP image embeddings** (storefront / panel search by photo). No LLM, no image, voice
or video generation (those run on OpenAI from Laravel). Laravel reaches it only on localhost.

```bash
sudo apt install python3-venv                   # (ffmpeg stays a Laravel requirement for the Ad Studio)
cd /var/www/nogrgr/python
python3 -m venv .venv
.venv/bin/pip install -r requirements.txt      # torch / torchvision from the CPU wheel index
cp worker.env.example worker.env && chmod 640 worker.env && chown <deploy-user>:www-data worker.env   # the worker runs as www-data and must read it
./scripts/download_models.sh                    # CLIP ViT-B-32 (laion2b_s34b_b79k)
# Admin › Integrations › AI › Python AI worker › "Generate new secret" → paste the shown
# NOGRGR_WORKER_SECRET=… line into worker.env
sudo cp deploy/nogrgr-ai-worker.service /etc/systemd/system/
sudo chown -R www-data:www-data models && sudo systemctl daemon-reload && sudo systemctl enable --now nogrgr-ai-worker
curl -s http://127.0.0.1:8017/livez             # {"ok":true}
```

- **Endpoints:** `GET /livez` (no auth), `GET /health`, `POST /v1/price-search`, `POST /v1/embeddings/image` — all but `/livez` need `X-Worker-Secret`.
- **Disk:** venv ≈ 1.2 GB (torch CPU), CLIP weights ≈ 0.58 GB. RAM ≈ 1 GB with CLIP loaded; the unit caps it at 2 GB.
- **Keys:** `worker.env` holds infrastructure only (host / port, model folder, CLIP / scraper tunables) and the worker secret. **Never put an AI provider key (OpenAI, FreeLLMAPI, any other) in `worker.env`, the systemd unit or any file** — keys live only in Admin › Integrations › AI (#69); if a worker step ever needs one, Laravel sends it per request and the worker keeps it in memory only and masks it in logs.
- **Secret rotation:** "Generate new secret" in the admin card saves a new secret (encrypted) and shows it once; copy it to `worker.env` and `sudo systemctl restart nogrgr-ai-worker`. Until then "Check connection" reports the mismatch and the worker actions show as paused.
- **Admin:** then "Check connection" (lists scraper / CLIP) and choose "Python scraper" (Price data — search source) and / or "Local embeddings (CLIP)" (Search by image).
- **Security:** bind to 127.0.0.1 only (never 0.0.0.0, no Nginx location); the systemd unit runs as `www-data` with `ProtectSystem=strict`. The scraper sends `NogrgrPriceBot/1.0`, honours robots.txt and fetches at most 12 pages per run, 4 at a time, one per host.
- **Supervisor is not needed** (systemd restarts it). The price search is called from the `redis-long` Horizon supervisor; nothing else to schedule.
- **Update:** `git pull`, `.venv/bin/pip install -r requirements.txt`, `sudo systemctl restart nogrgr-ai-worker`. Changing the CLIP model re-indexes product images (new index key).
- **Local dev:** `setsid nohup python/scripts/run.sh > python/run/worker.log 2>&1 &`.

## Why each sync step exists

- **`permissions:sync`**: provisioning only seeds the permissions that existed when a store
  was created, so new permissions such as `catalog.categories.*` or `finance.subscription.*`
  never reached older stores and their owners got 403 (QA-P5-019). The command creates every
  catalog permission centrally and in each store, gives `super-admin` / `affiliate`
  (central) and `owner` (store) exactly the catalog permissions of their guard, leaves custom
  roles alone and clears the spatie permission cache. Options: `--tenant=<id>` (repeatable),
  `--skip-central`.
- **`localization:sync-static-texts`**: queues the storefront static-text sync per store.
- **`finance:backfill-ledger`**: posts paid orders / settlements / invoices that predate the
  ledger and corrects orders whose ledger postings drifted from the settlement figures (for
  example a refund above the vendor share posted by an earlier release, QA-P5-011).
  `--dry-run` reports without writing.

- **`catalog:initial-sync --all`** (one-time, release of decision #205; safe to re-run):
  every active store receives, as active selections, the offered central products published
  before the store was created, and its New products cut-off is set to its creation date —
  New products then lists only what was offered after the store opened. Rejected products
  stay rejected; a store that already has a cut-off keeps it. `--dry-run` shows the counts,
  `catalog:initial-sync <id|slug>` runs one store. New stores are synced automatically by
  the provisioning queue (`SyncInitialStoreCatalog`), so the step is not needed again.

## Neozena catalog import from the CLI (`catalog:import-neozena`)

Same import as Admin › Catalog › Import (`CatalogImportService`, decisions #61 / #112):
products go only into the **central** catalog; stores select them later (#65). Neozena's
catalog API is public: it works out of the box with the default base URL
`https://neozena.com/api/catalog` — no token, no "Enabled" switch, no saved settings needed.
Admin › Integrations › Neozena only overrides the base URL, adds an optional bearer token
and the daily sync. Every page is a queued `ImportCatalogPage` job (one Bus batch per run),
so **a queue worker must be running**.

```bash
php artisan migrate                                          # once after updating (catalog_import_run_pages)
php artisan queue:restart                                    # workers pick up the new code
php artisan queue:work redis-long --queue=provisioning,long --memory=1024 --timeout=1800 --tries=3   # import pages run here; keep running (Supervisor / Horizon in production)

php artisan catalog:import-neozena --dry-run                 # totals, pages, mapping, sample items; writes nothing
php artisan catalog:import-neozena --force                   # queue every page, then watch: progress bar + final counts
php artisan catalog:import-neozena --force --no-wait         # queue and exit (follow it in Admin › Catalog › Import)
php artisan catalog:import-neozena --pages=5 --from-page=11 --force   # page window
php artisan catalog:import-neozena --update-existing --force # refresh prices / stock / images / variants of imported products
php artisan catalog:import-neozena --no-auto-create --force  # skip products of unmapped categories / unknown attributes
php artisan catalog:import-neozena --resume=42               # queue the unfinished pages of run #42 again
```

- Without `--force` it asks for confirmation (non-interactive → not started, exit 1).
- While watching it polls the run row every 2 s; still "queued" after 30 s → hint that no
  worker seems to run. Ctrl+C only stops watching (the run goes on in the queue). Prints
  the run id, pages, created / updated / skipped / failed counts and the first 20 failures.
  Exit code 0 only when the run completed without failures; 1 otherwise; 2 for invalid
  options. With `--no-wait` it exits 0 once queued.
- Missing data is created by default (like the old importer): an unmapped source category
  becomes an active central category (en/ar names, slug, parent chain, image) and is mapped
  (an admin mapping always wins); missing attributes / options (with colour swatches) are
  created; every product comes with all its variants (SKU, USD price, stock, weight,
  thumbnail), updated in place on re-runs (keyed by the Neozena variant id). New products
  are published (visible to stores as "New products"); an update keeps the product's status.
  Stock goes to the default branch; with no branch, "Main warehouse" is created.
- Without `--update-existing` products imported before are skipped; unchanged products
  (same payload checksum) are always skipped, so re-runs never duplicate. Products skipped
  only for an unmapped category are imported by the next run.
- `--resume=<id>` continues a paused, cancelled, failed or interrupted (no progress for
  15 min, e.g. the worker died) run: the pages not finished yet are queued again (a paused
  run whose batch is still queued just runs on). Completed runs are not resumed: start a
  new run instead (`--force`). Failed page jobs can be cleared with `php artisan queue:flush`.
- **Daily sync (optional, off by default):** Admin › Integrations › Neozena › "Daily product
  sync" + "Sync time" registers `catalog:import-neozena --update-existing --force --no-wait`
  daily at that server time (`onOneServer`, `withoutOverlapping`). It needs the usual
  `* * * * * php artisan schedule:run` cron and a queue worker; check with
  `php artisan schedule:list`.

## One-time: stores must take payments with their OWN gateway keys (decisions #212 / #213)

Since #213 the storefront checkout (themes and the mobile Store API) offers only gateways
connected with the store's own merchant keys; the platform's gateway account no longer takes
new store orders. **Before deploying, every launched store must connect its own gateway**
(Vendor › Settings › Payment gateways: keys → Save → Check connection), otherwise its checkout
closes ("This store can't take payments right now"); the store stays browsable. Orders already
paid with the platform account keep their settlement, refunds and central webhooks.

```bash
php artisan tenants:migrate --force                 # adds the webhook columns of store_payment_gateways
php artisan payments:check-store-gateways           # table: store · checkout open / CLOSED · own gateways
php artisan localization:sync-static-texts          # "This store can't take payments right now" texts
php artisan queue:restart
```

`payments:check-store-gateways` also sets the central flag behind **Admin › Vendors › Own gateway**
(column + filter "No own gateway · checkout closed") and sends each launched store without own
keys its one-time "Your checkout is closed" alert. A passing connection check creates the
store's Stripe / PayPal webhook automatically with the store's keys (no webhook secret to
paste); on a host the gateway cannot reach, orders still complete through the server-side
confirmation when the shopper returns.

## Local QA stores

Development machines only (the command refuses to run on production). One command rebuilds
the three browser-QA stores through the real provisioning path (store database, migrations,
permissions, ar + en, static texts, owner, plan) and tops them up with demo data. It is
additive and idempotent — an existing store is only completed, nothing is dropped:

```bash
cd backend
export APP_URL=http://vendor.localhost:8000 CENTRAL_DOMAINS=localhost,127.0.0.1 TENANT_BASE_DOMAIN=localhost
php artisan storefront:qa-stores                  # vendor (Ecommet), elora (elora-1), souqify (souqify-1)
php artisan storefront:qa-stores --store=vendor   # only one of them

# serve (same env), from backend/public, plus two workers (short and long connection)
PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
php artisan queue:work redis --queue=default,notifications,mail --timeout=60
php artisan queue:work redis-long --queue=provisioning,long --timeout=1800
```

| What | Where |
|---|---|
| Stores | http://vendor.localhost:8000 · http://elora.localhost:8000 · http://souqify.localhost:8000 (shopping countries SA default, EG, AE; ar + en) |
| Vendor panel | `/login` on each store — `qa-be-order@example.test` (owner role) |
| Shopper | `/account/login` on each store — `qa-be-shopper@example.test` (one saved address in SA) |
| Admin | http://localhost:8000/admin/login — `qa-be-admin@example.test` (super-admin) |
| Password | the model factories' default password (`Identity\Database\Factories`) |

Data per store: the 16 central `demo-*` products as selection rows (DemoStoreSeeder), three
own products (`qa-own-*`), central + store banners, Stripe on the store's own keys (the
platform's TEST keys copied as own keys, test mode only — decision #213)
(cash on delivery is never a storefront option, decision #33). Central shipping test data,
added only where missing: fixed shipping SA 0.002 and EG 0.0035 USD per gram, the existing
"QA Gulf" rule (SA + EG: 0–12 kg 5 USD, heavier free) and "QA AE up to 5 kg" (one band, so a
heavier cart from AE is the "no band covers the weight" case of decision #139).
Code: `Storefront\Console\QaStoresCommand`, `Storefront\Database\Seeders\QaStoreSeeder`.
