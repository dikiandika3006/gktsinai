#!/bin/sh
# Dijalankan oleh Cron Job hPanel tiap 5 menit:
#   sh /home/u735879679/domains/gktsinai.cattleyaapp.com/public_html/post-deploy.sh
#
# Menarik branch "deploy" terbaru, lalu jika ada deploy baru (DEPLOYED_COMMIT berubah):
# migrate database + bersihkan cache. Selain itu langsung keluar.
# (storage:link tidak dipakai: fungsi exec() dimatikan hosting & public/storage tidak dibutuhkan.)
# Paksa jalan ulang (mis. setelah mengubah .env): hapus storage/app/.last_deployed
set -eu

APP="$(cd "$(dirname "$0")" && pwd)"
LOG="$APP/storage/logs/deploy.log"
LOCK="$APP/storage/app/.deploy.lock"

# PHP 8.3: pakai PHP_BIN jika diset, lalu versi 8.3 Hostinger, terakhir "php" bawaan.
if [ -z "${PHP_BIN:-}" ]; then
    if [ -x /opt/alt/php83/usr/bin/php ]; then PHP_BIN=/opt/alt/php83/usr/bin/php; else PHP_BIN=php; fi
fi

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*" >> "$LOG"; }

# Tarik versi terbaru branch "deploy" (hasil build GitHub Actions). Tidak bergantung webhook hPanel.
# .env, storage/ & file lain yang tidak dilacak git tidak disentuh.
cd "$APP"
# FETCH_HEAD (bukan origin/deploy): refspec remote dari hPanel bisa hanya berisi satu branch.
if git fetch -q origin deploy 2>/dev/null && [ "$(git rev-parse HEAD)" != "$(git rev-parse FETCH_HEAD)" ]; then
    git reset -q --hard FETCH_HEAD
fi

CURRENT="$(cat "$APP/DEPLOYED_COMMIT" 2>/dev/null || echo none)"
LAST="$(cat "$APP/storage/app/.last_deployed" 2>/dev/null || echo '')"
[ "$CURRENT" = "$LAST" ] && exit 0

# Cegah dua cron berjalan bersamaan.
mkdir "$LOCK" 2>/dev/null || exit 0
trap 'rmdir "$LOCK"' EXIT

if [ ! -f "$APP/.env" ]; then
    log "GAGAL: .env belum ada."
    exit 1
fi

cd "$APP"
log "Deploy $CURRENT dimulai ($($PHP_BIN -r 'echo PHP_VERSION;'))"
{
    $PHP_BIN artisan migrate --no-ansi --force --no-interaction
    $PHP_BIN artisan optimize:clear --no-ansi
    # Bangun ulang cache (config, route, view, event, komponen & ikon Filament) agar halaman cepat.
    $PHP_BIN artisan optimize --no-ansi
    $PHP_BIN artisan filament:optimize --no-ansi
} >> "$LOG" 2>&1 || { log "GAGAL: lihat pesan di atas."; exit 1; }

echo "$CURRENT" > storage/app/.last_deployed
log "Deploy $CURRENT selesai."
