#!/usr/bin/env bash
# Portak backup (Step 10, D10-08). Logical, consistent snapshot of the database + the private file store.
#
#   PGHOST=... PGPORT=5432 PGUSER=portak_owner PGPASSWORD=... PGDATABASE=portak \
#   BACKUP_DIR=/var/backups/portak FILES_DIR=/var/www/portak/backend/storage/app/portak-files \
#   ops/backup.sh
#
# Produces in $BACKUP_DIR/<UTC timestamp>/ : db.dump (pg_dump custom format), files.tgz, manifest.json, SHA256SUMS.
# Exit code 0 only when every artefact was written AND re-read successfully (pg_restore --list, sha256 check).
# Roles are NOT dumped: they are re-created by database/provisioning/postgres-roles.sql on restore (passwords stay in your secret store).
set -euo pipefail

: "${PGDATABASE:?PGDATABASE is required}"
: "${BACKUP_DIR:?BACKUP_DIR is required}"
FILES_DIR="${FILES_DIR:-}"
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"

stamp="$(date -u +%Y%m%dT%H%M%SZ)"
dest="$BACKUP_DIR/$stamp"
mkdir -p "$dest"
umask 077

echo "[backup] $stamp database=$PGDATABASE -> $dest"
started=$(date +%s)

# --no-owner/--no-acl: ownership and grants are re-applied by postgres-roles.sql, so a dump restores onto any server.
pg_dump --format=custom --compress=6 --no-owner --no-acl --file="$dest/db.dump" "$PGDATABASE"
pg_restore --list "$dest/db.dump" > /dev/null   # the archive must be readable

if [[ -n "$FILES_DIR" && -d "$FILES_DIR" ]]; then
  tar -czf "$dest/files.tgz" -C "$FILES_DIR" .
else
  echo "[backup] WARNING: FILES_DIR not set or missing: uploaded files are NOT in this backup" >&2
fi

# Facts a restore can be checked against (verify-restore.sh recomputes them on the restored copy).
psql -X -At -v ON_ERROR_STOP=1 -d "$PGDATABASE" -c "
  select json_build_object(
    'created_utc', to_char(now() at time zone 'utc', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"'),
    'database', current_database(),
    'server_version', current_setting('server_version'),
    'migrations', (select count(*) from migrations),
    'last_migration', (select migration from migrations order by id desc limit 1),
    'users', (select count(*) from users),
    'ledger_entries', (select count(*) from wallet_ledger_entries),
    'ledger_net_minor', (select coalesce(sum(case when direction='credit' then amount_minor else -amount_minor end),0) from wallet_ledger_entries),
    'files_rows', (select count(*) from stored_files)
  )" > "$dest/manifest.json"

(cd "$dest" && sha256sum db.dump manifest.json $( [[ -f files.tgz ]] && echo files.tgz ) > SHA256SUMS && sha256sum -c SHA256SUMS > /dev/null)

# Retention: whole timestamp folders older than N days (never touches anything else in BACKUP_DIR).
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -regextype posix-extended -regex '.*/[0-9]{8}T[0-9]{6}Z' -mtime +"$RETENTION_DAYS" -exec rm -rf {} +

echo "[backup] OK in $(( $(date +%s) - started ))s: $(du -sh "$dest" | cut -f1) in $dest"
