#!/usr/bin/env bash
# Installs the Laravel skeleton INTO backend/ without overwriting any file that
# already exists here (our .env.example, bootstrap/app.php, routes, config,
# app/ code, tests... always win), then installs dependencies via Composer.
# Safe to re-run: if backend/artisan exists it only runs `composer install`.
set -euo pipefail

BACKEND_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LARAVEL_CONSTRAINT="${LARAVEL_CONSTRAINT:-^12.0}"

die() { echo "ERROR: $*" >&2; exit 1; }

command -v php >/dev/null 2>&1 || die "PHP not found in PATH (need PHP >= 8.2)."
command -v composer >/dev/null 2>&1 || die "Composer not found in PATH."
php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || die "PHP >= 8.2 required (found $(php -r 'echo PHP_VERSION;'))."

# Capture once: piping `php -m` into `grep -q` breaks under `set -o pipefail` (SIGPIPE).
LOADED_EXTENSIONS="$(php -m)"
missing=()
for ext in mbstring openssl pdo_pgsql pgsql fileinfo curl tokenizer xml ctype json pdo_sqlite; do
  grep -qix "$ext" <<<"$LOADED_EXTENSIONS" || missing+=("$ext")
done
if [ "${#missing[@]}" -gt 0 ]; then
  die "Missing PHP extensions: ${missing[*]} (enable them in php.ini; pdo_sqlite is used by the test suite)."
fi

cd "$BACKEND_DIR"

if [ ! -f artisan ]; then
  TMP_DIR="$(mktemp -d)"
  trap 'rm -rf "$TMP_DIR"' EXIT
  echo ">> Downloading Laravel skeleton (laravel/laravel:$LARAVEL_CONSTRAINT)"
  composer create-project "laravel/laravel:$LARAVEL_CONSTRAINT" "$TMP_DIR/skeleton" \
    --no-install --no-scripts --no-interaction --prefer-dist

  echo ">> Copying skeleton files (existing files are never overwritten)"
  (
    cd "$TMP_DIR/skeleton"
    find . -type f -print0 | while IFS= read -r -d '' f; do
      if [ ! -e "$BACKEND_DIR/$f" ]; then
        mkdir -p "$BACKEND_DIR/$(dirname "$f")"
        cp "$f" "$BACKEND_DIR/$f"
      fi
    done
  )
else
  echo ">> backend/artisan already exists - skipping skeleton download"
fi

[ -f .env ] || cp .env.example .env

echo ">> Installing PHP dependencies"
composer install --no-interaction --prefer-dist

if ! grep -Eq '^APP_KEY=.+' .env; then
  php artisan key:generate --ansi
fi

cat <<MSG

Done. Next steps (from backend/):
  1. Create the PostgreSQL database/user (see README) and set DB_* in .env
  2. php artisan migrate
  3. php artisan test
  4. php artisan serve   ->  http://127.0.0.1:8000/api/v1/health
MSG
