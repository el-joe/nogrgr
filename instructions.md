# Nogrgr — production VPS setup runbook (Ubuntu 24.04 LTS)

**Purpose.** Hand this file to Claude Code running on a **fresh Ubuntu 24.04 LTS VPS** (root or a
sudo user). It turns the box into a production host for Nogrgr: Laravel 13 app (`backend/`) with
Nginx + PHP-FPM 8.3, MySQL 8 (one central DB + one DB per store), Redis (queues, cache, sessions),
Horizon, Reverb, the scheduler, the Python AI worker (`python/`) and an optional self-hosted
FreeLLMAPI gateway. The Flutter app (`app/`) is out of scope. **ComfyUI is not part of production**
(client decision: images, audio and video come from OpenAI, keys entered in Admin › Integrations › AI),
so no GPU and no image model is installed.

Sources this runbook follows: `CLAUDE.md`, `docs/plan/deploy.md`, `docs/plan/decisions.md`
(#69 integrations in DB, #129 d group-writable `central` disk, #171 AVIF via GD, #187 AI providers,
#190 Redis cache/sessions, #191 Nginx compression, #205, #212/#213 own gateway keys, #215 Python worker),
`backend/composer.json`, `backend/package.json`, `backend/.env.example`, `backend/config/{tenancy,queue,horizon,reverb,database,filesystems}.php`.

---

## 0. Before you start

### 0.1 Inputs the human must provide (ask for all of them first; do not guess)

- [ ] `<DOMAIN>` — the platform apex domain (central site, `/admin`, stores on `<slug>.<DOMAIN>`).
- [ ] DNS provider of `<DOMAIN>` + an API token able to edit TXT records of that zone (wildcard TLS via DNS-01).
      Cloudflare is assumed below (token with *Zone › DNS › Edit* on that zone only); other providers: see 7.2.
- [ ] Server public IPv4 `<SERVER_IP>` (and IPv6 if any). DNS records to create **before Phase 7**:
      `A <DOMAIN> → <SERVER_IP>`, `A *.<DOMAIN> → <SERVER_IP>` (wildcard; covers `www`, `ws` and every store).
- [ ] `<LE_EMAIL>` — e-mail for Let's Encrypt expiry notices. Confirm the human accepts the Let's Encrypt
      Subscriber Agreement (you must not accept it on their behalf without that yes).
- [ ] GitHub: someone with admin rights on `el-joe/nogrgr` to add a **read-only deploy key** (Phase 2).
- [ ] First platform admin: `<ADMIN_NAME>`, `<ADMIN_EMAIL>`. The **password is typed by the human** into
      `php artisan admin:create` (Phase 12); you never choose, see or store it.
- [ ] Server size (0.2) and whether to run FreeLLMAPI on this box (Phase 11; optional).
- [ ] Off-site backup target (S3-compatible bucket, another server via rsync, …) — optional but strongly advised.
- [ ] Later, in the admin UI (not this runbook, decision #69): mail (SMTP), Stripe/PayPal, OpenAI key,
      Reverb app keys (generated in 8.1), Neozena, Cloudflare, store edge IPv4 (`<SERVER_IP>`).

Generated on the server (never typed by the human, never printed): MySQL app password, Redis password,
`APP_KEY`, Reverb app id/key/secret, FreeLLMAPI `ENCRYPTION_KEY`. The Python worker shared secret is
generated in the admin UI and pasted into `python/worker.env` by the human (Phase 12).
All are kept in `/root/nogrgr-secrets.env` (mode 600).

### 0.2 Recommended server size (no GPU needed)

| | Minimum | Recommended |
|---|---|---|
| vCPU | 4 | 8 |
| RAM | 8 GB | 16 GB |
| Disk | 80 GB NVMe | 160 GB+ NVMe |
| Swap | 4 GB | 4 GB |

RAM budget (recommended box): MySQL buffer pool 4–6 GB, PHP-FPM ~40 children × ~60 MB, Horizon up to
14 workers (10 short + 4 long, `config/horizon.php` production), Redis ≤ 1 GB, Python worker ≤ 2 GB
(CLIP on CPU, systemd `MemoryMax=2G`), FreeLLMAPI ~200 MB. Disk: code + vendor + node_modules ~2 GB,
Python venv (CPU torch) ~1.2 GB + CLIP weights ~0.58 GB, then uploads (`backend/storage`), one MySQL DB per
store, binlogs and 14 days of local backups.

### 0.3 Rules for the Claude running this file

1. Run the phases **in order**. After every phase run its **Verify** block and compare with the expected
   output. On any mismatch or error: **stop, show the output, ask the human**. Do not improvise fixes
   that delete data, drop databases, reset git, or disable security controls.
2. Ask before anything destructive or irreversible (dropping/overwriting a DB, `rm -rf` outside the paths
   this file creates, re-issuing certificates, rewriting an existing config the human edited).
3. **Never print secrets** (no `cat` of `.env`, `/root/nogrgr-secrets.env`, `worker.env`, tokens). Use the
   `grep -c` / "is set" style checks given here. When the human needs a secret for the admin UI, tell them
   the file and key name and let them read it themselves (`sudo grep REVERB_APP_KEY /root/nogrgr-secrets.env`).
4. Everything is **idempotent**: each step checks before creating. A failed run can be re-run from the
   failed phase.
5. Replace placeholders `<DOMAIN>`, `<SERVER_IP>`, `<LE_EMAIL>`, `<ADMIN_NAME>`, `<ADMIN_EMAIL>` everywhere.
   Store them once in `/root/nogrgr-inputs.env` (0.4) and `source` it in every shell.
6. Integration keys (Stripe, PayPal, mail, OpenAI, FreeLLMAPI key, Neozena, Cloudflare, Reverb client
   config, Google/Apple login) go into **Admin › Integrations** (database, encrypted) — **never into `.env`**
   (decision #69; `tests/Unit/Architecture/EnvUsageTest.php` enforces it).
7. Never run the demo / QA tooling in production (list in 8.6).
8. Commands run as **root** unless shown with `sudo -u nogrgr …`. The app code is owned by the `nogrgr`
   user; PHP-FPM, Horizon, Reverb, the scheduler and the Python worker run as `www-data`; both share the
   `www-data` group with umask `002` (group-writable `storage/`, decision #129 d).

### 0.4 Record the inputs

```bash
[ -f /root/nogrgr-inputs.env ] && echo 'inputs file exists — review it, do not overwrite' || {
install -m 600 /dev/null /root/nogrgr-inputs.env
cat > /root/nogrgr-inputs.env <<'EOF'
DOMAIN=<DOMAIN>
SERVER_IP=<SERVER_IP>
LE_EMAIL=<LE_EMAIL>
ADMIN_NAME="<ADMIN_NAME>"
ADMIN_EMAIL=<ADMIN_EMAIL>
APP_DIR=/var/www/nogrgr
EOF
}
set -a; . /root/nogrgr-inputs.env; set +a
```

**Verify**

```bash
lsb_release -ds                     # Ubuntu 24.04.x LTS
grep -c '<' /root/nogrgr-inputs.env # 0  (no placeholder left)
id -u                               # 0 (root) — or prefix the runbook commands with sudo
```

---

## Phase 1 — Base OS

```bash
set -a; . /root/nogrgr-inputs.env; set +a
export DEBIAN_FRONTEND=noninteractive
apt-get update && apt-get -y upgrade
apt-get install -y software-properties-common ca-certificates curl gnupg git unzip zip acl \
  htop ncdu jq sqlite3 dnsutils logrotate cron rsync ufw fail2ban unattended-upgrades \
  ffmpeg python3 python3-venv python3-pip build-essential

# Time: the app runs in UTC (config/app.php); the Neozena "Sync time" is server time.
timedatectl set-timezone UTC

# Swap 4 GB (skip if one exists)
if ! swapon --show | grep -q .; then
  fallocate -l 4G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi
printf 'vm.swappiness=10\nvm.overcommit_memory=1\n' > /etc/sysctl.d/99-nogrgr.conf   # overcommit: Redis recommendation
sysctl --system >/dev/null

# Security updates only, no automatic reboot (the human schedules reboots)
dpkg-reconfigure -f noninteractive unattended-upgrades
cat > /etc/apt/apt.conf.d/52nogrgr-unattended <<'EOF'
Unattended-Upgrade::Automatic-Reboot "false";
Unattended-Upgrade::Remove-Unused-Dependencies "true";
EOF

# Firewall: SSH, HTTP, HTTPS only. Reverb (8080), Python worker (8017), FreeLLMAPI (3001),
# MySQL, Redis stay on 127.0.0.1 and are never opened.
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable

# fail2ban: sshd jail
cat > /etc/fail2ban/jail.d/nogrgr.local <<'EOF'
[sshd]
enabled = true
maxretry = 5
bantime = 1h
findtime = 10m
EOF
systemctl enable --now fail2ban && systemctl restart fail2ban
```

SSH hardening (`PasswordAuthentication no`, `PermitRootLogin prohibit-password`) is advised, but **ask the
human first** and only after they confirm key-based login works — a mistake locks them out.

**Verify**

```bash
timedatectl show -p Timezone --value          # UTC
swapon --show | grep -c swapfile              # 1
ufw status | grep -E '22|80|443'              # OpenSSH, 80/tcp, 443/tcp ALLOW (v4 + v6)
fail2ban-client status sshd | head -3         # Status for the jail: sshd
ffmpeg -version | head -1                     # ffmpeg version 6.x (AI Ad Studio MP4 assembly, VideoAdRenderer)
python3 --version                             # Python 3.12.x
```

---

## Phase 2 — Deploy user, deploy key, code checkout

The repo `git@github.com:el-joe/nogrgr.git` is cloned with a **read-only deploy key** that belongs to this
server only — never the human's personal SSH key.

```bash
set -a; . /root/nogrgr-inputs.env; set +a
id nogrgr >/dev/null 2>&1 || adduser --disabled-password --gecos "Nogrgr deploy" nogrgr
usermod -aG www-data nogrgr
# Group-writable files by default for the deploy user (decision #129 d)
grep -q 'umask 002' /home/nogrgr/.profile || echo 'umask 002' >> /home/nogrgr/.profile

sudo -u nogrgr -H bash -c '
  mkdir -p ~/.ssh && chmod 700 ~/.ssh
  [ -f ~/.ssh/nogrgr_deploy ] || ssh-keygen -t ed25519 -N "" -C "nogrgr-deploy@$(hostname)" -f ~/.ssh/nogrgr_deploy
  cat > ~/.ssh/config <<EOF
Host github-nogrgr
  HostName github.com
  User git
  IdentityFile ~/.ssh/nogrgr_deploy
  IdentitiesOnly yes
EOF
  chmod 600 ~/.ssh/config
  ssh-keyscan -t ed25519 github.com >> ~/.ssh/known_hosts 2>/dev/null; sort -u -o ~/.ssh/known_hosts ~/.ssh/known_hosts
'
cat /home/nogrgr/.ssh/nogrgr_deploy.pub     # PUBLIC key — safe to show
```

**Human action:** GitHub › `el-joe/nogrgr` › Settings › Deploy keys › *Add deploy key* — title
`<hostname> production`, paste the public key, **leave "Allow write access" unticked**. Wait for "done".

```bash
set -a; . /root/nogrgr-inputs.env; set +a
mkdir -p /var/www && chown root:root /var/www
if [ ! -d "$APP_DIR/.git" ]; then
  install -d -o nogrgr -g www-data -m 2775 "$APP_DIR"
  sudo -u nogrgr -H git clone git@github-nogrgr:el-joe/nogrgr.git "$APP_DIR"
fi
sudo -u nogrgr -H git -C "$APP_DIR" checkout main
sudo -u nogrgr -H git -C "$APP_DIR" pull --ff-only
# setgid on every directory so new files inherit the www-data group
chown -R nogrgr:www-data "$APP_DIR"
find "$APP_DIR" -type d -not -path '*/.git/*' -exec chmod g+s {} +
```

**Verify**

```bash
sudo -u nogrgr -H ssh -T git@github-nogrgr 2>&1 | grep -c "successfully authenticated"   # 1
sudo -u nogrgr -H git -C /var/www/nogrgr log -1 --oneline                              # latest main commit
ls /var/www/nogrgr                                                                     # backend  python  docs  app ...
stat -c '%U:%G %A' /var/www/nogrgr/backend                                            # nogrgr:www-data drwxrwsr-x
```

---

## Phase 3 — PHP 8.3, extensions, Composer

`composer.json` requires PHP `^8.3`; Ubuntu 24.04 ships 8.3. Extensions derived from the packages and code:
`pdo_mysql` (MySQL), `redis` (phpredis — `REDIS_CLIENT=phpredis`), `intl`, `mbstring`, `bcmath`,
`gd` **with AVIF** (decision #171: every image is encoded with `imageavif`; Imagick is not used),
`exif` (EXIF orientation), `zip`, `curl`, `xml`/`dom`, `fileinfo`, `tokenizer`, `ctype`, `sodium`,
`pcntl` + `posix` (Horizon, Reverb), `sockets` (Reverb/ReactPHP), `opcache`, `igbinary` (optional, faster).

```bash
# https://www.php.net/manual/en/install.unix.debian.php  (distro packages)
apt-get install -y php8.3-fpm php8.3-cli php8.3-common php8.3-mysql php8.3-redis php8.3-intl \
  php8.3-mbstring php8.3-bcmath php8.3-gd php8.3-zip php8.3-curl php8.3-xml php8.3-opcache \
  php8.3-readline php8.3-igbinary

# FPM + CLI overrides
cat > /etc/php/8.3/fpm/conf.d/99-nogrgr.ini <<'EOF'
memory_limit = 256M
upload_max_filesize = 64M        ; product video default max 50 MB (Admin › Settings › Commerce)
post_max_size = 64M
max_execution_time = 120
expose_php = Off
realpath_cache_size = 4096K
realpath_cache_ttl = 600
; OPcache (deploy.md "Cache, sessions and storefront speed")
opcache.enable = 1
opcache.memory_consumption = 256
opcache.interned_strings_buffer = 32
opcache.max_accelerated_files = 40000
opcache.validate_timestamps = 0   ; => reload php8.3-fpm on every deploy
opcache.save_comments = 1
EOF
cat > /etc/php/8.3/cli/conf.d/99-nogrgr.ini <<'EOF'
memory_limit = 1024M             ; long queue jobs use --memory=1024 / Horizon 256 MB per worker
upload_max_filesize = 64M
post_max_size = 64M
EOF

# FPM pool tuning (www-data). Sized for 16 GB; for 8 GB use max_children 20 / start 4 / min 2 / max_spare 6.
P=/etc/php/8.3/fpm/pool.d/www.conf
sed -i -E 's/^;?pm = .*/pm = dynamic/; s/^;?pm.max_children = .*/pm.max_children = 40/;
  s/^;?pm.start_servers = .*/pm.start_servers = 8/; s/^;?pm.min_spare_servers = .*/pm.min_spare_servers = 4/;
  s/^;?pm.max_spare_servers = .*/pm.max_spare_servers = 12/; s/^;?pm.max_requests = .*/pm.max_requests = 1000/' "$P"
# Group-writable files written by FPM (decision #129 d)
mkdir -p /etc/systemd/system/php8.3-fpm.service.d
printf '[Service]\nUMask=0002\n' > /etc/systemd/system/php8.3-fpm.service.d/umask.conf
systemctl daemon-reload && systemctl restart php8.3-fpm && systemctl enable php8.3-fpm

# Composer — official installer with signature check: https://getcomposer.org/download/
if ! command -v composer >/dev/null; then
  cd /tmp
  EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
  php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
  ACTUAL="$(php -r "echo hash_file('sha384', 'composer-setup.php');")"
  [ "$EXPECTED" = "$ACTUAL" ] || { echo 'Composer installer checksum mismatch — STOP'; rm composer-setup.php; exit 1; }
  php composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer && rm composer-setup.php
fi
```

**Verify**

```bash
php -v | head -1                                                           # PHP 8.3.x (cli)
php -m | grep -ciE '^(pdo_mysql|redis|intl|mbstring|bcmath|gd|exif|zip|curl|dom|pcntl|posix|sockets|sodium|fileinfo)$'   # 15
php -r 'echo (gd_info()["AVIF Support"] ?? false) ? "AVIF yes\n" : "AVIF NO\n";'   # AVIF yes
php-fpm8.3 -i 2>/dev/null | grep -E '^opcache.validate_timestamps'          # => Off
systemctl is-active php8.3-fpm                                              # active
composer --version                                                          # Composer version 2.x
```

If `AVIF NO`: stop and tell the human. Fix options: the `ppa:ondrej/php` build of `php8.3-gd`
(bundles libavif) — a dependency change to record in `docs/plan/decisions.md`. Without AVIF, uploads fall
back to storing originals and storefront images break the #171 contract.

---

## Phase 4 — Node.js 22 LTS

Vite 8 (`backend/package.json`) needs Node ≥ 20.19; FreeLLMAPI's `.nvmrc` pins **22**. One Node 22 serves both.

```bash
# https://github.com/nodesource/distributions#installation-instructions-deb
if ! node -v 2>/dev/null | grep -q '^v22'; then
  curl -fsSL https://deb.nodesource.com/setup_22.x -o /tmp/nodesource_setup.sh
  bash /tmp/nodesource_setup.sh && apt-get install -y nodejs
fi
```

**Verify**

```bash
node -v    # v22.x
npm -v     # 10.x or later
```

---

## Phase 5 — MySQL 8

Central DB `nogrgr`; each store gets `nogrgr_tenant_<id>` (`config/tenancy.php` prefix), created at
runtime by the app (stancl `MySQLDatabaseManager`), so the app user needs `ALL` (incl. CREATE / DROP
DATABASE) on the pattern `nogrgr\_tenant\_%`. Charset `utf8mb4` / `utf8mb4_unicode_ci` (`config/database.php`).

```bash
# https://dev.mysql.com/doc/refman/8.0/en/linux-installation-debian.html (Ubuntu ships 8.0)
apt-get install -y mysql-server
cat > /etc/mysql/mysql.conf.d/99-nogrgr.cnf <<'EOF'
[mysqld]
bind-address              = 127.0.0.1
mysqlx-bind-address       = 127.0.0.1
character-set-server      = utf8mb4
collation-server          = utf8mb4_unicode_ci
innodb_buffer_pool_size   = 4G        ; ~30-40% of RAM (8 GB box: 2G)
innodb_log_file_size      = 512M
max_connections           = 300       ; FPM children + Horizon workers + tenant connections
table_open_cache          = 8000      ; many store databases
table_definition_cache    = 8000
binlog_expire_logs_seconds = 604800   ; keep 7 days of binlogs
EOF
systemctl restart mysql && systemctl enable mysql

# Secrets file (created once; values never printed)
[ -f /root/nogrgr-secrets.env ] || install -m 600 /dev/null /root/nogrgr-secrets.env
gen() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | cut -c1-"${1:-40}"; }
grep -q '^DB_PASSWORD=' /root/nogrgr-secrets.env || echo "DB_PASSWORD=$(gen 40)" >> /root/nogrgr-secrets.env
set -a; . /root/nogrgr-secrets.env; set +a

# root uses auth_socket on Ubuntu: `mysql` as root needs no password
mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`nogrgr\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'nogrgr'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER 'nogrgr'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`nogrgr\`.* TO 'nogrgr'@'localhost';
GRANT ALL PRIVILEGES ON \`nogrgr\_tenant\_%\`.* TO 'nogrgr'@'localhost';
FLUSH PRIVILEGES;
SQL
```

Do **not** run `mysql_secure_installation` interactively; the defaults on Ubuntu 24.04 already have no
anonymous users / remote root. Check with the Verify block.

**Verify**

```bash
systemctl is-active mysql                                                     # active
ss -ltnp | grep -E ':3306|:33060' | grep -vc 127.0.0.1                        # 0 (localhost only)
mysql -N -e "SELECT @@character_set_server, @@collation_server"               # utf8mb4  utf8mb4_unicode_ci
mysql -N -e "SELECT COUNT(*) FROM mysql.user WHERE user=''"                   # 0
mysql -N -e "SHOW GRANTS FOR 'nogrgr'@'localhost'" | grep -c 'nogrgr\\\\_tenant\\\\_%'   # 1
# tenant-create privilege works (creates and drops a throw-away DB matching the pattern):
( set -a; . /root/nogrgr-secrets.env; set +a
  MYSQL_PWD="$DB_PASSWORD" mysql -u nogrgr -e 'CREATE DATABASE nogrgr_tenant_0probe; DROP DATABASE nogrgr_tenant_0probe;' && echo TENANT-PRIV-OK )
```

---

## Phase 6 — Redis

Redis holds queues (DB 0), cache (DB 1), tenant cache (DB 2) and sessions (DB 3) — keep them distinct
(deploy.md, `config/database.php`). Password-protected, localhost only, AOF on so queued jobs survive a
restart, `noeviction` so queue/session keys are never evicted silently.

```bash
# https://redis.io/docs/latest/operate/oss_and_stack/install/install-stack/apt/ (distro package is fine)
apt-get install -y redis-server
set -a; . /root/nogrgr-secrets.env; set +a
grep -q '^REDIS_PASSWORD=' /root/nogrgr-secrets.env || echo "REDIS_PASSWORD=$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | cut -c1-48)" >> /root/nogrgr-secrets.env
set -a; . /root/nogrgr-secrets.env; set +a
install -o redis -g redis -m 640 /dev/null /etc/redis/nogrgr.conf
cat > /etc/redis/nogrgr.conf <<EOF
bind 127.0.0.1 -::1
protected-mode yes
port 6379
requirepass ${REDIS_PASSWORD}
maxmemory 1gb
maxmemory-policy noeviction
appendonly yes
appendfsync everysec
EOF
grep -q '^include /etc/redis/nogrgr.conf' /etc/redis/redis.conf || echo 'include /etc/redis/nogrgr.conf' >> /etc/redis/redis.conf
systemctl restart redis-server && systemctl enable redis-server
```

**Verify**

```bash
systemctl is-active redis-server                                             # active
ss -ltnp | grep ':6379' | grep -vcE '127.0.0.1|\[::1\]'                       # 0
redis-cli ping 2>&1 | grep -c NOAUTH                                         # 1 (password required)
( set -a; . /root/nogrgr-secrets.env; set +a; REDISCLI_AUTH="$REDIS_PASSWORD" redis-cli ping )   # PONG
( set -a; . /root/nogrgr-secrets.env; set +a; REDISCLI_AUTH="$REDIS_PASSWORD" redis-cli config get maxmemory-policy | tail -1 )   # noeviction
```

---

## Phase 7 — Nginx and TLS

Hosts served (one app, `backend/public`):
- `<DOMAIN>`, `www.<DOMAIN>` — central site, `/admin`, `/affiliate`, Horizon at `/admin/horizon`
  (non-primary central hosts are redirected by the app).
- `*.<DOMAIN>` — every store sub-domain (`TENANT_BASE_DOMAIN`). `ws.<DOMAIN>` (a reserved sub-domain,
  `config/tenancy.php`) proxies to Reverb.
- Customer custom domains (`domains.type = custom`) — per-domain HTTP-01 certificates (7.4).
- Any other host — the app's host error pages (decision #204) on the default server.

### 7.1 Nginx + shared snippets

```bash
# https://nginx.org/en/linux_packages.html — Ubuntu package (1.24) is fine
apt-get install -y nginx
# Optional brotli (decision #191): only if the package exists in this release
apt-cache show libnginx-mod-http-brotli-filter >/dev/null 2>&1 && \
  apt-get install -y libnginx-mod-http-brotli-filter libnginx-mod-http-brotli-static || echo "brotli module not available — gzip only"
rm -f /etc/nginx/sites-enabled/default
install -d -m 755 /var/www/letsencrypt /etc/nginx/nogrgr-custom-domains
```

`/etc/nginx/snippets/nogrgr-app.conf` (Laravel server rules: https://laravel.com/docs/deployment#nginx, plus deploy.md #191):

```nginx
root /var/www/nogrgr/backend/public;
index index.php;
charset utf-8;
client_max_body_size 64m;
server_tokens off;
add_header X-Content-Type-Options "nosniff";

gzip on;
gzip_comp_level 6;
gzip_min_length 1024;
gzip_vary on;
gzip_proxied any;
gzip_types text/plain text/css text/xml application/xml application/javascript application/json
           application/ld+json image/svg+xml font/ttf application/vnd.ms-fontobject;
# brotli — uncomment only if the module was installed in 7.1
# brotli on; brotli_comp_level 5;
# brotli_types text/plain text/css text/xml application/xml application/javascript application/json application/ld+json image/svg+xml font/ttf application/vnd.ms-fontobject;

# Vite output has content hashes → cache 1 year
location /build/ {
    expires 1y;
    add_header Cache-Control "public, max-age=31536000, immutable";
    access_log off;
    try_files $uri =404;
}
# Uploaded images (central /storage, store /tenancy/assets served by PHP)
location ~* ^/(storage|tenancy/assets)/.+\.(avif|webp|jpe?g|png|svg|woff2)$ {
    expires 30d;
    add_header Cache-Control "public, max-age=2592000";
    try_files $uri /index.php?$query_string;
}

location / {
    try_files $uri $uri/ /index.php?$query_string;
}

error_page 404 /index.php;

location ~ ^/index\.php(/|$) {
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    include fastcgi_params;
    fastcgi_hide_header X-Powered-By;
    fastcgi_read_timeout 120;
    fastcgi_buffer_size 32k;
    fastcgi_buffers 16 16k;
}

location ~ /\.(?!well-known).* {
    deny all;
}
```

`/etc/nginx/snippets/nogrgr-ssl.conf`:

```nginx
ssl_protocols TLSv1.2 TLSv1.3;
ssl_prefer_server_ciphers off;
ssl_session_cache shared:NogrgrSSL:20m;
ssl_session_timeout 1d;
ssl_session_tickets off;
```

`/etc/nginx/sites-available/nogrgr-http.conf` (port 80 — ACME + redirect; enable it now):

```nginx
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;

    location ^~ /.well-known/acme-challenge/ {
        root /var/www/letsencrypt;
        default_type "text/plain";
    }
    location / {
        return 301 https://$host$request_uri;
    }
}
```

```bash
ln -sf /etc/nginx/sites-available/nogrgr-http.conf /etc/nginx/sites-enabled/nogrgr-http.conf
nginx -t && systemctl reload nginx
```

### 7.2 Wildcard certificate (DNS-01)

```bash
# https://certbot.eff.org/instructions?ws=nginx&os=snap
# https://certbot-dns-cloudflare.readthedocs.io/
apt-get remove -y certbot 2>/dev/null || true
snap install core; snap refresh core
snap install --classic certbot && ln -sf /snap/bin/certbot /usr/bin/certbot
snap set certbot trust-plugin-with-root=ok
snap install certbot-dns-cloudflare
install -d -m 700 /root/.secrets
install -m 600 /dev/null /root/.secrets/cloudflare.ini
```

**Human action:** write the Cloudflare token into the file themselves (you do not see it):
`sudo nano /root/.secrets/cloudflare.ini` → one line `dns_cloudflare_api_token = <CF_API_TOKEN>`.
Other DNS providers: use the matching plugin (`certbot-dns-route53`, `-digitalocean`, `-google`, `-linode`,
`-ovh`, … — list at https://eff-certbot.readthedocs.io/en/stable/using.html#dns-plugins) and its credentials file.

```bash
set -a; . /root/nogrgr-inputs.env; set +a
# Ask the human to confirm the Let's Encrypt Subscriber Agreement before the first run.
[ -d /etc/letsencrypt/live/nogrgr-wildcard ] || certbot certonly --non-interactive --agree-tos -m "$LE_EMAIL" \
  --dns-cloudflare --dns-cloudflare-credentials /root/.secrets/cloudflare.ini --dns-cloudflare-propagation-seconds 30 \
  --cert-name nogrgr-wildcard -d "$DOMAIN" -d "*.$DOMAIN"

install -d /etc/letsencrypt/renewal-hooks/deploy
printf '#!/bin/sh\nnginx -t && systemctl reload nginx\n' > /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
chmod +x /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
```

### 7.3 HTTPS server blocks

`/etc/nginx/sites-available/nogrgr.conf` (replace `<DOMAIN>`):

```nginx
# Central site + every store sub-domain
server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name <DOMAIN> www.<DOMAIN> *.<DOMAIN>;
    ssl_certificate     /etc/letsencrypt/live/nogrgr-wildcard/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/nogrgr-wildcard/privkey.pem;
    include snippets/nogrgr-ssl.conf;
    include snippets/nogrgr-app.conf;
}

# Reverb websocket server (https://laravel.com/docs/reverb#web-server) — exact name beats the wildcard
server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name ws.<DOMAIN>;
    ssl_certificate     /etc/letsencrypt/live/nogrgr-wildcard/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/nogrgr-wildcard/privkey.pem;
    include snippets/nogrgr-ssl.conf;

    location / {
        proxy_http_version 1.1;
        proxy_set_header Host $http_host;
        proxy_set_header Scheme $scheme;
        proxy_set_header SERVER_PORT $server_port;
        proxy_set_header REMOTE_ADDR $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_read_timeout 120s;
        proxy_pass http://127.0.0.1:8080;
    }
}

# Unknown hosts (custom domain before its certificate, mistyped hosts): the app's host error pages (#204)
server {
    listen 443 ssl http2 default_server;
    listen [::]:443 ssl http2 default_server;
    server_name _;
    ssl_certificate     /etc/letsencrypt/live/nogrgr-wildcard/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/nogrgr-wildcard/privkey.pem;
    include snippets/nogrgr-ssl.conf;
    include snippets/nogrgr-app.conf;
}

# Customer custom domains, one file per domain (7.4)
include /etc/nginx/nogrgr-custom-domains/*.conf;
```

```bash
ln -sf /etc/nginx/sites-available/nogrgr.conf /etc/nginx/sites-enabled/nogrgr.conf
nginx -t && systemctl reload nginx
```

### 7.4 Custom domains (HTTP-01, per domain)

A vendor's custom domain points at the server (apex `A` → store edge IPv4 set in Admin › Settings ›
Platform › Domains, `www` CNAME → `<slug>.<DOMAIN>`, TXT `_nogrgr-verify`; `config/tenancy.php`
`custom_domain_records`). The app has no ACME client, so this cron script issues a certificate for every
`custom` domain that already resolves to this server and writes its Nginx block.

`/usr/local/sbin/nogrgr-custom-domain-certs`:

```bash
#!/usr/bin/env bash
# Issue Let's Encrypt certs (HTTP-01 webroot) for custom store domains that resolve here.
set -euo pipefail
. /root/nogrgr-inputs.env
OUT=/etc/nginx/nogrgr-custom-domains
changed=0
for d in $(mysql -N -B -e "SELECT domain FROM nogrgr.domains WHERE type='custom'"); do
  d="$(echo "$d" | tr 'A-Z' 'a-z')"
  [[ "$d" =~ ^[a-z0-9.-]+$ ]] || continue
  [ -f "$OUT/$d.conf" ] && continue
  dig +short A "$d" | grep -qx "$SERVER_IP" || continue          # not pointed here yet
  certbot certonly --non-interactive --webroot -w /var/www/letsencrypt --cert-name "$d" -d "$d" || continue
  cat > "$OUT/$d.conf" <<EOF
server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name $d;
    ssl_certificate     /etc/letsencrypt/live/$d/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/$d/privkey.pem;
    include snippets/nogrgr-ssl.conf;
    include snippets/nogrgr-app.conf;
}
EOF
  changed=1
done
[ "$changed" = 1 ] && nginx -t && systemctl reload nginx || true
```

```bash
chmod 750 /usr/local/sbin/nogrgr-custom-domain-certs
echo '*/15 * * * * root /usr/local/sbin/nogrgr-custom-domain-certs >> /var/log/nogrgr-custom-domains.log 2>&1' > /etc/cron.d/nogrgr-custom-domains
```

(The script needs the `domains` table — it does nothing until Phase 8 has migrated. A removed custom domain
keeps its file; delete `/etc/nginx/nogrgr-custom-domains/<domain>.conf` and `certbot delete --cert-name <domain>`
by hand, after asking.)

**Verify**

```bash
nginx -t                                                                     # syntax is ok / test is successful
certbot certificates 2>/dev/null | grep -A2 nogrgr-wildcard | grep Domains   # <DOMAIN> *.<DOMAIN>
systemctl list-timers | grep -c certbot || snap list certbot                 # renewal timer present (snap.certbot.renew)
certbot renew --dry-run 2>&1 | tail -2                                       # Congratulations, all simulated renewals succeeded
curl -sI http://$DOMAIN | head -1                                            # HTTP/1.1 301 Moved Permanently
echo | openssl s_client -connect "$DOMAIN:443" -servername "x$RANDOM.$DOMAIN" 2>/dev/null | openssl x509 -noout -subject   # CN = <DOMAIN> (wildcard SAN)
```

(HTTPS returns 502/500 until Phase 8 is done — expected here.)

---

## Phase 8 — Application

### 8.1 `.env` (infrastructure only — decision #69)

```bash
set -a; . /root/nogrgr-inputs.env; . /root/nogrgr-secrets.env; set +a
gen() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | cut -c1-"${1:-40}"; }
# Reverb app credentials (entered by the human in Admin › Integrations › Reverb / Pusher, Phase 12)
grep -q '^REVERB_APP_ID=' /root/nogrgr-secrets.env     || echo "REVERB_APP_ID=$(shuf -i 100000-999999 -n1)" >> /root/nogrgr-secrets.env
grep -q '^REVERB_APP_KEY=' /root/nogrgr-secrets.env    || echo "REVERB_APP_KEY=$(gen 24 | tr 'A-Z' 'a-z')" >> /root/nogrgr-secrets.env
grep -q '^REVERB_APP_SECRET=' /root/nogrgr-secrets.env || echo "REVERB_APP_SECRET=$(gen 40 | tr 'A-Z' 'a-z')" >> /root/nogrgr-secrets.env

ENVF=/var/www/nogrgr/backend/.env
if [ ! -f "$ENVF" ]; then
  install -o nogrgr -g www-data -m 640 /dev/null "$ENVF"
  cat > "$ENVF" <<EOF
APP_NAME=Nogrgr
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://${DOMAIN}

CENTRAL_DOMAINS=${DOMAIN},www.${DOMAIN}
TENANT_BASE_DOMAIN=${DOMAIN}

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=info

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nogrgr
DB_USERNAME=nogrgr
DB_PASSWORD=${DB_PASSWORD}

# New store databases are created on the provisioning queue (redis-long / supervisor-long)
TENANCY_PROVISIONING_QUEUED=true

SESSION_DRIVER=redis
SESSION_CONNECTION=session
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true

FILESYSTEM_DISK=local
QUEUE_CONNECTION=redis
REDIS_QUEUE_RETRY_AFTER=90
REDIS_LONG_QUEUE_RETRY_AFTER=1900

CACHE_STORE=redis

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=${REDIS_PASSWORD}
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1
REDIS_TENANT_DB=2
REDIS_SESSION_DB=3

# Non-delivering sinks; real mail / broadcasting come from Admin › Integrations (DB)
MAIL_MAILER=log
BROADCAST_CONNECTION=null

# Reverb server process bind only (behind Nginx ws.<DOMAIN>)
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
EOF
fi
```

Nothing else goes into `.env`: no Stripe, mail, OpenAI, FreeLLMAPI, Neozena, Reverb app keys.

### 8.2 Dependencies, build, key, storage

```bash
cd /var/www/nogrgr/backend
sudo -u nogrgr -H bash -lc 'umask 002; cd /var/www/nogrgr/backend &&
  composer install --no-dev --optimize-autoloader --no-interaction &&
  npm ci && npm run build'
grep -q '^APP_KEY=base64:' .env || sudo -u nogrgr -H bash -lc 'cd /var/www/nogrgr/backend && php artisan key:generate --force'

# Writable dirs: group www-data, setgid, group-writable (decision #129 d — `central` disk 0775/0664)
chown -R nogrgr:www-data storage bootstrap/cache
find storage bootstrap/cache -type d -exec chmod 2775 {} +
find storage bootstrap/cache -type f -exec chmod 664 {} +
sudo -u nogrgr -H bash -lc 'umask 002; cd /var/www/nogrgr/backend && php artisan storage:link'
```

`APP_KEY` also encrypts every integration secret stored in the DB — it is included in the backups (Phase 13)
and must never be regenerated on a live system.

### 8.3 Database: migrate + production-safe seed

```bash
A='sudo -u nogrgr -H bash -lc'
$A 'umask 002; cd /var/www/nogrgr/backend && php artisan migrate --force'
# Central reference data only: permissions, countries, cities, currencies, languages,
# default branch, starter CMS pages / FAQs / blog + theme catalogue (all idempotent).
$A 'umask 002; cd /var/www/nogrgr/backend && php artisan db:seed --force'
$A 'umask 002; cd /var/www/nogrgr/backend && php artisan tenants:migrate --force'   # no stores yet → no-op
```

### 8.4 Sync and one-time commands (deploy.md; all idempotent, no-ops on an empty platform)

```bash
A='sudo -u nogrgr -H bash -lc'
for c in "permissions:sync" "localization:sync-static-texts" "finance:backfill-ledger" \
         "orders:backfill-sold-counts" "catalog:initial-sync --all" "payments:check-store-gateways"; do
  $A "umask 002; cd /var/www/nogrgr/backend && php artisan $c" || { echo "FAILED: $c"; break; }
done
$A 'umask 002; cd /var/www/nogrgr/backend && php artisan optimize'
systemctl reload php8.3-fpm
```

### 8.5 Never run in production

Demo / QA / dev-only tooling — do **not** run any of these on this server:
`php artisan storefront:qa-stores` (refuses on production anyway), `storefront:demo-store`,
`storefront:refresh-banner-art`, `storefront:perf`, `db:seed --class=…DemoStoreSeeder`,
`…QaStoreSeeder`, `…EloraHomeDemoSeeder`, `…SouqifyHomeDemoSeeder`, `migrate:fresh`, `tenants:migrate-fresh`,
`db:wipe`, and never set `APP_DEBUG=true` or `APP_SERVER_TIMING=true`. Data migration from the old
system (`docs/plan/data-migration.md`) is a separate, human-led task.

**Verify**

```bash
cd /var/www/nogrgr/backend
sudo -u nogrgr php artisan about --only=environment | grep -E 'Environment|Debug'   # production / OFF
sudo -u nogrgr php artisan migrate:status | grep -c Pending                          # 0
mysql -N -e "SELECT COUNT(*) FROM nogrgr.countries"                                 # > 0
ls -l public/storage | grep -c 'storage/app/public'                                 # 1
test -f public/build/manifest.json && echo BUILD-OK                                  # BUILD-OK
sudo -u www-data touch storage/logs/.probe && rm storage/logs/.probe && echo WWW-WRITE-OK
curl -s -o /dev/null -w '%{http_code}\n' https://$DOMAIN/                            # 200
curl -s -o /dev/null -w '%{http_code}\n' https://$DOMAIN/admin/login                 # 200
```

---

## Phase 9 — Supervisor (Horizon, Reverb) and the scheduler

Horizon runs both queue connections (`config/horizon.php`): `supervisor-1` (`redis`: default,
notifications, mail · timeout 60 · up to 10 processes) and `supervisor-long` (`redis-long`: provisioning,
long · timeout 1800 · up to 4 processes). `stopwaitsecs=1810` lets a running 1800 s job finish on
`horizon:terminate`. Supervisor is used for these PHP daemons because Laravel's docs and deploy.md
specify it and `horizon:terminate` / `reverb:restart` rely on an auto-restarting supervisor.

```bash
# https://laravel.com/docs/horizon#installing-supervisor  https://laravel.com/docs/reverb#production
apt-get install -y supervisor
grep -q '^minfds=' /etc/supervisor/supervisord.conf || \
  sed -i 's/^\[supervisord\]$/[supervisord]\nminfds=10000/' /etc/supervisor/supervisord.conf
grep -c '^minfds=10000' /etc/supervisor/supervisord.conf    # expect 1 (Reverb open connections)
```

`/etc/supervisor/conf.d/nogrgr.conf`:

```ini
[program:nogrgr-horizon]
process_name=%(program_name)s
command=php /var/www/nogrgr/backend/artisan horizon
directory=/var/www/nogrgr/backend
user=www-data
umask=002
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=/var/www/nogrgr/backend/storage/logs/horizon.log
stopwaitsecs=1810
stopasgroup=true
killasgroup=true

[program:nogrgr-reverb]
process_name=%(program_name)s
command=php /var/www/nogrgr/backend/artisan reverb:start --host=127.0.0.1 --port=8080
directory=/var/www/nogrgr/backend
user=www-data
umask=002
autostart=true
autorestart=true
redirect_stderr=true
stdout_logfile=/var/www/nogrgr/backend/storage/logs/reverb.log
stopwaitsecs=10
```

Without Horizon (fallback only, deploy.md): replace `nogrgr-horizon` with two programs running
`php artisan queue:work redis --queue=default,notifications,mail --memory=512 --timeout=60 --tries=3` and
`php artisan queue:work redis-long --queue=provisioning,long --memory=1024 --timeout=1800 --tries=3`
(the second with `stopwaitsecs=1810`).

Scheduler — `/etc/cron.d/nogrgr-scheduler` (runs: billing expiry hourly, unpaid-order expiry every 5 min,
exchange rates, badge auto-fill, renewal reminders, weekly AI translation deltas, and the optional
Neozena daily sync when enabled in Admin › Integrations › Neozena):

```bash
echo '* * * * * www-data cd /var/www/nogrgr/backend && php artisan schedule:run >> /dev/null 2>&1' > /etc/cron.d/nogrgr-scheduler
chmod 644 /etc/cron.d/nogrgr-scheduler
supervisorctl reread && supervisorctl update
```

**Verify**

```bash
supervisorctl status                                          # nogrgr-horizon RUNNING, nogrgr-reverb RUNNING
cd /var/www/nogrgr/backend && sudo -u www-data php artisan horizon:status   # Horizon is running.
sudo -u www-data php artisan horizon:supervisors | grep -cE 'supervisor-1|supervisor-long'   # 2
ss -ltnp | grep ':8080' | grep -c 127.0.0.1                    # 1 (Reverb on localhost only)
sudo -u www-data php artisan schedule:list | head             # lists billing:expire-subscriptions, commerce:expire-unpaid-orders, ...
```

Reverb serves connections only after the Reverb app keys are saved in the admin UI (Phase 12).

---

## Phase 10 — Python AI worker (`python/`, decision #215)

FastAPI + uvicorn on **127.0.0.1:8017**, called only by Laravel with the header `X-Worker-Secret`.
Current scope (client change): **price scraper** (`POST /v1/price-search`) and **CLIP image embeddings**
(`POST /v1/embeddings/image`, search-by-image), plus `GET /livez` (no auth) and `GET /health` (secret).
CPU only (`torch …+cpu` wheels). Infrastructure settings in `python/worker.env` (from
`worker.env.example`); business settings stay in the Laravel DB. Managed by **systemd** using the unit
shipped in `python/deploy/nogrgr-ai-worker.service` (Python service, no PHP restart semantics needed;
systemd gives hardening — `ProtectSystem=strict`, `MemoryMax=2G` — and journald logs).

State as of commit `81543056` (deploy.md "Python AI worker"): no ComfyUI, no Piper, no LLM; image,
voice-over and video run on OpenAI from Laravel. Disk ≈ 1.8 GB (venv ≈ 1.2 GB torch CPU + CLIP ≈ 0.58 GB),
RAM ≈ 1 GB with CLIP loaded. `worker.env` holds only host/port, model folder, CLIP/scraper tunables and
`NOGRGR_WORKER_SECRET` — **never an AI provider key** (OpenAI / FreeLLMAPI keys live only in the admin UI).
deploy.md says `chmod 600 worker.env`; here it is `640 nogrgr:www-data` because `scripts/run.sh` sources
it as the service user `www-data` (a 600 file owned by another user makes the unit fail at start).

```bash
cd /var/www/nogrgr/python
sudo -u nogrgr -H bash -lc 'umask 002; cd /var/www/nogrgr/python &&
  { [ -d .venv ] || python3 -m venv .venv; } &&
  .venv/bin/pip install --upgrade pip wheel &&
  .venv/bin/pip install -r requirements.txt'

# worker.env: infrastructure only. Mode 640 nogrgr:www-data (the service user www-data must read it;
# scripts/run.sh sources it). NOGRGR_WORKER_SECRET stays empty until Phase 12 step 4.
[ -f worker.env ] || install -o nogrgr -g www-data -m 640 worker.env.example worker.env
grep -q '^NOGRGR_WORKER_HOST=127.0.0.1' worker.env && echo BIND-LOCAL

# Model: CLIP ViT-B-32 laion2b_s34b_b79k (~0.6 GB) into python/models — the worker runs offline (HF_HUB_OFFLINE=1)
sudo -u nogrgr -H bash -lc 'umask 002; cd /var/www/nogrgr/python && ./scripts/download_models.sh'
chown -R nogrgr:www-data models && find models -type d -exec chmod 2775 {} + && find models -type f -exec chmod 664 {} +

install -m 644 deploy/nogrgr-ai-worker.service /etc/systemd/system/nogrgr-ai-worker.service
systemctl daemon-reload && systemctl enable --now nogrgr-ai-worker
```

**Verify**

```bash
systemctl is-active nogrgr-ai-worker                                # active
ss -ltnp | grep ':8017' | grep -c 127.0.0.1                          # 1
sleep 20; curl -s http://127.0.0.1:8017/livez                        # {"ok":true}
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8017/health        # 401 without the secret (and while worker.env has none)
# after Phase 12 step 4 (secret set):
( S=$(grep '^NOGRGR_WORKER_SECRET=' /var/www/nogrgr/python/worker.env | cut -d= -f2-)
  curl -s -H "X-Worker-Secret: $S" http://127.0.0.1:8017/health | jq -c . )   # JSON health, CLIP loaded
journalctl -u nogrgr-ai-worker -n 20 --no-pager | grep -ci error            # 0
```

---

## Phase 11 — FreeLLMAPI (optional, self-hosted OpenAI-compatible gateway)

FreeLLMAPI (https://github.com/tashfeenahmed/freellmapi) routes chat requests to free LLM provider keys
behind one OpenAI-compatible `/v1` API (model `auto`). Nogrgr uses it only for **chat/text** actions
(translations, captions, ad scripts — decision #187). Requires Node 20+ (`.nvmrc` = 22); data is SQLite
(`server/data/freeapi.db`), provider keys encrypted with `ENCRYPTION_KEY`. Run under **systemd**
(same supervisor as the other non-PHP daemons; no extra global pm2 daemon to maintain).

```bash
# Source: https://github.com/tashfeenahmed/freellmapi (README) and docs/en/install/01-install.md
id freellmapi >/dev/null 2>&1 || adduser --system --group --home /opt/freellmapi --shell /usr/sbin/nologin freellmapi
[ -d /opt/freellmapi/app/.git ] || sudo -u freellmapi -H git clone https://github.com/tashfeenahmed/freellmapi.git /opt/freellmapi/app
cd /opt/freellmapi/app
sudo -u freellmapi -H bash -c 'cd /opt/freellmapi/app && npm install && npm run build'
if [ ! -f .env ]; then
  install -o freellmapi -g freellmapi -m 600 /dev/null .env
  printf 'ENCRYPTION_KEY=%s\nPORT=3001\nHOST=127.0.0.1\nNODE_ENV=production\n' \
    "$(node -e 'console.log(require("crypto").randomBytes(32).toString("hex"))')" > .env
fi
```

`/etc/systemd/system/freellmapi.service`:

```ini
[Unit]
Description=FreeLLMAPI (OpenAI-compatible gateway, localhost only)
After=network-online.target

[Service]
Type=simple
User=freellmapi
Group=freellmapi
WorkingDirectory=/opt/freellmapi/app
EnvironmentFile=/opt/freellmapi/app/.env
ExecStart=/usr/bin/node server/dist/index.js
Restart=on-failure
RestartSec=5
NoNewPrivileges=true
ProtectSystem=full
PrivateTmp=true

[Install]
WantedBy=multi-user.target
```

```bash
systemctl daemon-reload && systemctl enable --now freellmapi
```

**Human action (dashboard, never exposed publicly):** from their own machine
`ssh -L 3001:127.0.0.1:3001 <user>@<SERVER_IP>` → open http://localhost:3001 → create the first account
(if it asks for a one-time setup code: `journalctl -u freellmapi | grep -i setup` — let the human read it),
add free provider keys on the **Keys** page, copy the unified key (`freellmapi-…`).
Then in **Admin › Integrations › AI › FreeLLMAPI**: base URL `http://127.0.0.1:3001/v1`, API key = the
unified key, model `auto` → *Check connection*; pick FreeLLMAPI per action where wanted.

**Verify**

```bash
systemctl is-active freellmapi                                      # active
ss -ltnp | grep ':3001' | grep -vc 127.0.0.1                         # 0 (localhost only)
# after the human created the unified key (they run it, or export it without echoing):
# curl -s -H "Authorization: Bearer $FREELLMAPI_KEY" http://127.0.0.1:3001/v1/models | jq '.data | length'   # > 0
```

If `HOST` is ignored by the installed version (port bound to `0.0.0.0`), the firewall still blocks 3001;
report it to the human.

---

## Phase 12 — First admin and admin-UI configuration

```bash
cd /var/www/nogrgr/backend
# Interactive: the HUMAN types the password (12+ chars, letters, numbers, symbols). Never pass it yourself.
sudo -u nogrgr -H php artisan admin:create
```

Then the human signs in at `https://<DOMAIN>/admin/login` and configures (all stored encrypted in the DB):

1. **Integrations › Reverb / Pusher** — enabled, driver Reverb, App ID / Key / Secret = `REVERB_APP_ID` /
   `REVERB_APP_KEY` / `REVERB_APP_SECRET` from `/root/nogrgr-secrets.env` (human reads them:
   `sudo grep ^REVERB_ /root/nogrgr-secrets.env`), host `ws.<DOMAIN>`, port `443`, scheme `https`.
   Then: `supervisorctl restart nogrgr-reverb && sudo -u nogrgr php /var/www/nogrgr/backend/artisan horizon:terminate`.
2. **Integrations › Mail** — SMTP / provider, from address.
3. **Integrations › Payment gateways** — platform Stripe / PayPal (subscriptions, invoices). Stores connect
   their **own** keys in the vendor panel (decisions #212 / #213); Stripe/PayPal webhooks are created
   automatically. Central webhooks: `php artisan route:list --path=webhooks` shows the URLs.
4. **Integrations › AI** — OpenAI key (images, voice, video, web search, embeddings), FreeLLMAPI (Phase 11),
   **Python AI worker**: base URL `http://127.0.0.1:8017` → *Generate new secret* → the human pastes it
   into `NOGRGR_WORKER_SECRET=` of `/var/www/nogrgr/python/worker.env` (`sudo -u nogrgr nano …`; you do not
   see it) → `systemctl restart nogrgr-ai-worker` → *Check connection*. The worker does the price scraper
   and search-by-image (CLIP): select "Python scraper" for Price data (search source) and / or
   "Local embeddings (CLIP)" for Search by image. Until the secret in `worker.env` matches, Check connection
   reports the mismatch and the worker actions show as paused. Rotating = same steps.
5. **Integrations › Neozena** (optional base URL / token / daily sync time, UTC server time),
   **Cloudflare**, Google / Apple login, tracking.
6. **Settings › Platform › Domains** — store edge IPv4 = `<SERVER_IP>`.
7. Optional first catalog import (workers must be running):
   `sudo -u nogrgr php artisan catalog:import-neozena --dry-run` then `--force` (asks no confirmation with `--force`;
   ask the human first). After products exist and the worker is configured: `php artisan ai:index-product-images`.

**Verify**

```bash
mysql -N -e "SELECT COUNT(*) FROM nogrgr.admins"          # >= 1   (table name per Identity module)
curl -s -o /dev/null -w '%{http_code}\n' https://$DOMAIN/admin/horizon   # 302/403 when signed out (gated by horizon.view)
```

---

## Phase 13 — Backups and log rotation

`/usr/local/sbin/nogrgr-backup` (runs as root; MySQL via socket auth):

```bash
#!/usr/bin/env bash
# Nightly: central + every store DB, uploads, the env files (APP_KEY decrypts DB-stored secrets).
set -euo pipefail
ROOT=/var/backups/nogrgr
DEST="$ROOT/$(date -u +%F_%H%M)"
install -d -m 700 "$ROOT" "$DEST"
for db in $(mysql -N -B -e "SHOW DATABASES" | grep -E '^nogrgr(_tenant_[0-9]+)?$'); do
  mysqldump --single-transaction --quick --routines --triggers --events --hex-blob "$db" | gzip -6 > "$DEST/$db.sql.gz"
done
tar -C /var/www/nogrgr/backend -czf "$DEST/storage.tar.gz" \
  --exclude='storage/framework' --exclude='storage/logs' storage     # central + storage/tenant<id>/ uploads
install -m 600 /var/www/nogrgr/backend/.env "$DEST/backend.env"
[ -f /var/www/nogrgr/python/worker.env ] && install -m 600 /var/www/nogrgr/python/worker.env "$DEST/worker.env"
if [ -f /opt/freellmapi/app/server/data/freeapi.db ]; then
  sqlite3 /opt/freellmapi/app/server/data/freeapi.db ".backup '$DEST/freeapi.db'"
  install -m 600 /opt/freellmapi/app/.env "$DEST/freellmapi.env"
fi
chmod -R go-rwx "$DEST"
find "$ROOT" -mindepth 1 -maxdepth 1 -type d -mtime +14 -exec rm -rf {} +
# Off-site copy: add the human's target here (rclone / rsync), e.g. rclone copy "$DEST" remote:nogrgr/$(basename "$DEST")
```

```bash
chmod 750 /usr/local/sbin/nogrgr-backup
echo '30 2 * * * root /usr/local/sbin/nogrgr-backup >> /var/log/nogrgr-backup.log 2>&1' > /etc/cron.d/nogrgr-backup
```

`/etc/logrotate.d/nogrgr` (Laravel's own logs rotate daily via `LOG_STACK=daily`, 14 days):

```
/var/www/nogrgr/backend/storage/logs/horizon.log
/var/www/nogrgr/backend/storage/logs/reverb.log
/var/log/nogrgr-*.log {
    weekly
    rotate 8
    compress
    delaycompress
    missingok
    notifempty
    copytruncate
    su root root
}
```

Restore (human-led, ask first): `gunzip -c nogrgr.sql.gz | mysql nogrgr` per DB (create
`nogrgr_tenant_<id>` first), untar `storage.tar.gz` into `backend/`, restore `.env` with the **same APP_KEY**.

**Verify**

```bash
/usr/local/sbin/nogrgr-backup && ls -1 /var/backups/nogrgr/*/ | head    # nogrgr.sql.gz storage.tar.gz backend.env ...
gunzip -t /var/backups/nogrgr/*/nogrgr.sql.gz && echo DUMP-OK          # DUMP-OK
logrotate -d /etc/logrotate.d/nogrgr 2>&1 | grep -ci error             # 0
```

---

## Phase 14 — Re-deploy script

`/usr/local/sbin/nogrgr-deploy` (run as root; follows deploy.md order; idempotent — re-run on failure):

```bash
#!/usr/bin/env bash
set -euo pipefail
APP=/var/www/nogrgr; B=$APP/backend
as() { sudo -u nogrgr -H bash -lc "umask 002; cd $B && $*"; }
REQ_BEFORE=$(sha1sum "$APP/python/requirements.txt" | cut -d' ' -f1)

sudo -u nogrgr -H git -C "$APP" pull --ff-only origin main
as php artisan down --retry=60 || true
as composer install --no-dev --optimize-autoloader --no-interaction
as php artisan optimize:clear
as "npm ci && npm run build"

as php artisan migrate --force
as php artisan tenants:migrate --force
as php artisan permissions:sync
as php artisan localization:sync-static-texts
as php artisan finance:backfill-ledger
as php artisan orders:backfill-sold-counts
# one-time commands named in deploy.md for a given release go here (e.g. catalog:initial-sync --all,
# payments:check-store-gateways) — read the release notes / deploy.md diff first

as php artisan optimize
systemctl reload php8.3-fpm                    # opcache.validate_timestamps=0
as php artisan horizon:terminate               # Supervisor restarts it; running long jobs finish (stopwaitsecs 1810)
as php artisan reverb:restart
as php artisan up

if [ "$REQ_BEFORE" != "$(sha1sum "$APP/python/requirements.txt" | cut -d' ' -f1)" ]; then
  sudo -u nogrgr -H bash -lc "umask 002; cd $APP/python && .venv/bin/pip install -r requirements.txt"
fi
cmp -s "$APP/python/deploy/nogrgr-ai-worker.service" /etc/systemd/system/nogrgr-ai-worker.service || {
  install -m 644 "$APP/python/deploy/nogrgr-ai-worker.service" /etc/systemd/system/; systemctl daemon-reload; }
systemctl restart nogrgr-ai-worker
echo "DEPLOY OK $(sudo -u nogrgr git -C "$APP" log -1 --oneline)"
```

```bash
chmod 750 /usr/local/sbin/nogrgr-deploy
```

**Re-deploy procedure:** read `docs/plan/deploy.md` and new `docs/plan/decisions.md` entries of the release
for one-time steps or new `.env` infrastructure keys → take a backup (`/usr/local/sbin/nogrgr-backup`) →
`/usr/local/sbin/nogrgr-deploy` → run the smoke test (15). FreeLLMAPI updates are separate:
`cd /opt/freellmapi/app && sudo -u freellmapi git pull --ff-only && sudo -u freellmapi npm install && sudo -u freellmapi npm run build && systemctl restart freellmapi`.

---

## Phase 15 — Smoke test checklist

Run all; every line must match.

```bash
set -a; . /root/nogrgr-inputs.env; set +a; cd /var/www/nogrgr/backend
curl -s -o /dev/null -w 'central %{http_code} %{http_version}\n' https://$DOMAIN/            # central 200 2
curl -s -o /dev/null -w 'admin %{http_code}\n' https://$DOMAIN/admin/login                     # admin 200
curl -sI https://$DOMAIN/build/manifest.json | grep -i cache-control                           # public, max-age=31536000, immutable
curl -s -H 'Accept-Encoding: gzip' -o /dev/null -w '%{size_download}\n' -D - https://$DOMAIN/ | grep -i content-encoding   # gzip (or br)
curl -s -o /dev/null -w 'unknown-store %{http_code}\n' https://nosuchstore$RANDOM.$DOMAIN/     # host error page (#204), not 502
# A store sub-domain: after a store exists (register one from the central site or ask the human for a slug)
# curl -s -o /dev/null -w '%{http_code}\n' https://<slug>.$DOMAIN/                               # 200
sudo -u www-data php artisan horizon:status                                                    # Horizon is running.
# Queue round trip (short queue) — job writes a log line
sudo -u nogrgr php artisan tinker --execute="dispatch(function () { logger('queue-roundtrip-ok'); });"
sleep 5; grep -c queue-roundtrip-ok storage/logs/laravel-$(date -u +%F).log                    # >= 1
# Scheduler: cron fires every minute
sudo -u www-data php artisan schedule:list | grep -c 'commerce:expire-unpaid-orders'           # 1
grep -c 'schedule:run' /etc/cron.d/nogrgr-scheduler                                            # 1
# Reverb websocket handshake through Nginx (after Phase 12 step 1)
K=$(grep '^REVERB_APP_KEY=' /root/nogrgr-secrets.env | cut -d= -f2)
curl -s -o /dev/null -w 'reverb %{http_code}\n' --http1.1 -H 'Connection: Upgrade' -H 'Upgrade: websocket' \
  -H 'Sec-WebSocket-Version: 13' -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' "https://ws.$DOMAIN/app/$K?protocol=7"   # reverb 101
# Python worker
curl -s http://127.0.0.1:8017/livez                                                            # {"ok":true}
# FreeLLMAPI (if installed; key exported by the human without echo)
# curl -s -H "Authorization: Bearer $FREELLMAPI_KEY" http://127.0.0.1:3001/v1/models | jq '.data|length'   # > 0
# TLS
echo | openssl s_client -connect $DOMAIN:443 -servername $DOMAIN 2>/dev/null | openssl x509 -noout -enddate   # notAfter ~90 days ahead
# Nothing private is exposed
for p in 3306 6379 8080 8017 3001; do timeout 3 bash -c "</dev/tcp/$SERVER_IP/$p" 2>/dev/null && echo "OPEN $p (BAD)"; done; echo ports-checked
```

In the browser (human): central site, `/admin/login` sign-in, Admin › Integrations › AI › Python AI worker
*Check connection* = OK, Horizon dashboard at `/admin/horizon`, register a test store → it leaves
"Preparing your store …" within a minute (provisioning queue) → its sub-domain loads; a vendor
notification bell updates live (Reverb).

---

## Troubleshooting

| Symptom | Check / fix |
|---|---|
| 502 Bad Gateway | `systemctl status php8.3-fpm`; `tail -50 /var/log/nginx/error.log`; socket `/run/php/php8.3-fpm.sock` exists |
| 500 after deploy | `tail -100 storage/logs/laravel-$(date -u +%F).log`; `php artisan optimize:clear && php artisan optimize`; `systemctl reload php8.3-fpm` |
| Code change not visible | OPcache `validate_timestamps=0` → `systemctl reload php8.3-fpm` |
| "Permission denied" in storage | `chown -R nogrgr:www-data storage bootstrap/cache && find storage -type d -exec chmod 2775 {} + && find storage -type f -exec chmod 664 {} +`; Supervisor programs have `umask=002`, FPM has `UMask=0002` |
| Store stuck on "Preparing your store …" | `horizon:status`; `supervisorctl status`; `php artisan horizon:supervisors` shows `supervisor-long`; MySQL grant on `nogrgr\_tenant\_%` (Phase 5 verify) |
| Jobs run twice | `REDIS_LONG_QUEUE_RETRY_AFTER` must stay > 1800, `REDIS_QUEUE_RETRY_AFTER` > 60 (deploy.md) |
| Everyone signed out after `cache:clear` | sessions must be on `SESSION_CONNECTION=session` (Redis DB 3), not the cache DB |
| Redis "OOM command not allowed" | raise `maxmemory` in `/etc/redis/nogrgr.conf` (policy stays `noeviction`), restart redis, `horizon:terminate` |
| Websocket fails | `supervisorctl tail nogrgr-reverb`; Admin › Integrations › Reverb host `ws.<DOMAIN>`, port 443, https; restart Reverb after saving keys |
| Images not AVIF / upload errors | Phase 3 AVIF check; `upload_max_filesize`/`post_max_size` 64M and Nginx `client_max_body_size 64m` |
| Python worker unhealthy | `journalctl -u nogrgr-ai-worker -n 100`; models present in `python/models/hf` (worker runs with `HF_HUB_OFFLINE=1`); `worker.env` readable by www-data (640 nogrgr:www-data); secret equals Admin › AI › Python AI worker |
| Custom domain has no HTTPS | `dig +short A <domain>` = `<SERVER_IP>`; `tail /var/log/nogrgr-custom-domains.log`; Let's Encrypt rate limits |
| Wildcard renewal fails | `certbot renew --dry-run`; Cloudflare token still valid (`/root/.secrets/cloudflare.ini`) |
| Scheduler idle | `grep CRON /var/log/syslog | tail`; `php artisan schedule:list`; Neozena daily sync needs the switch in Admin › Integrations › Neozena |
| Ad Studio makes slideshows, not MP4 | `which ffmpeg` (must be on PATH for `www-data`) |
