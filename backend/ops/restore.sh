#!/usr/bin/env bash
# Portak restore (Step 10, D10-08). Restores a backup folder into a NEW, EMPTY database and re-applies roles/grants/RLS ownership.
#
#   PGHOST=... PGPORT=5432 PGUSER=postgres PGPASSWORD=... \
#   OWNER_PASSWORD=... APP_PASSWORD=... \
#   ops/restore.sh /var/backups/portak/20261220T030000Z portak_restored [/path/to/restore/files]
#
# The connecting user must be a superuser (or CREATEDB + able to run postgres-roles.sql). It REFUSES to restore into a
# database that already contains tables: restoring over live data is a human decision, never an accident of this script.
set -euo pipefail

src="${1:?usage: restore.sh <backup-folder> <target-database> [files-target-dir]}"
target="${2:?usage: restore.sh <backup-folder> <target-database> [files-target-dir]}"
files_target="${3:-}"
: "${OWNER_PASSWORD:?OWNER_PASSWORD is required (portak_owner)}"
: "${APP_PASSWORD:?APP_PASSWORD is required (portak_app)}"
here="$(cd "$(dirname "$0")" && pwd)"

(cd "$src" && sha256sum -c SHA256SUMS > /dev/null) || { echo "[restore] checksum mismatch: the backup is damaged" >&2; exit 2; }

exists=$(psql -X -At -d postgres -c "select 1 from pg_database where datname = '$target'")
if [[ -z "$exists" ]]; then
  psql -X -v ON_ERROR_STOP=1 -d postgres -c "create database \"$target\" template template0 encoding 'UTF8'" > /dev/null
else
  tables=$(psql -X -At -d "$target" -c "select count(*) from pg_tables where schemaname = 'public'")
  [[ "$tables" == "0" ]] || { echo "[restore] database '$target' is not empty ($tables tables): refusing" >&2; exit 3; }
fi

started=$(date +%s)
pg_restore --exit-on-error --no-owner --no-acl --jobs=4 --dbname="$target" "$src/db.dump"

# Roles, ownership, grants, REVOKEs for append-only tables: the same idempotent script used at first provisioning.
psql -X -v ON_ERROR_STOP=1 -d "$target" -v owner_password="$OWNER_PASSWORD" -v app_password="$APP_PASSWORD" \
  -f "$here/../database/provisioning/postgres-roles.sql" > /dev/null
psql -X -v ON_ERROR_STOP=1 -d "$target" -c "analyze" > /dev/null

if [[ -n "$files_target" && -f "$src/files.tgz" ]]; then
  mkdir -p "$files_target" && tar -xzf "$src/files.tgz" -C "$files_target"
fi
echo "[restore] OK in $(( $(date +%s) - started ))s: $src -> database '$target'"
