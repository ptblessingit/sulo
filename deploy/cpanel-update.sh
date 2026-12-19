#!/usr/bin/env bash
# Pembaruan SULO di server cPanel (akun "sulo"). Jalankan sebagai user sulo, BUKAN root:
#   bash ~/sulo/deploy/cpanel-update.sh
# Tidak memakai sudo/systemctl (tidak tersedia di akun cPanel).
set -euo pipefail
cd "$(dirname "$0")/.."

PHP="${PHP_BIN:-/opt/cpanel/ea-php84/root/usr/bin/php}"
COMPOSER="${COMPOSER_BIN:-/opt/cpanel/composer/bin/composer}"
[ -x "$PHP" ] || PHP="$(command -v php)"
[ -x "$COMPOSER" ] || COMPOSER="$(command -v composer)"

echo "PHP: $($PHP -r 'echo PHP_VERSION;')"
"$PHP" artisan down --retry=30 || true
trap '"$PHP" artisan up || true' EXIT

git pull --ff-only
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction
"$PHP" artisan migrate --force
"$PHP" artisan optimize:clear
"$PHP" artisan filament:optimize-clear
"$PHP" artisan filament:assets
"$PHP" artisan storage:link 2>/dev/null || true
"$PHP" artisan filament:optimize
"$PHP" artisan optimize

# Izin berkas: hanya pemilik akun yang boleh menulis.
find storage bootstrap/cache -type d -exec chmod 755 {} \;
find storage bootstrap/cache -type f -exec chmod 644 {} \;
chmod 600 .env

echo "Selesai: $(git log --oneline -1)"
