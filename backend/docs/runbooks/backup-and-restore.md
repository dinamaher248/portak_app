# Runbook: backup and restore

Step 10, D10-08. Scripts: `ops/backup.sh`, `ops/restore.sh`, `ops/verify-restore.sh` (bash, PostgreSQL 16 client tools). Everything below marked **[P]** is a proposal for you to confirm (RPO/RTO, schedule, retention, off-site target); nothing here is a business ruling.

## What is protected

| Asset | Where | How it is backed up |
|---|---|---|
| PostgreSQL data (all tenants, ledger, audit) | the `portak` database | `pg_dump` custom format, one consistent snapshot (`db.dump`) |
| Uploaded files (delivery proofs, clearance documents, specifications, B/L) | `storage/app/portak-files` (disk `portak_files`) | `files.tgz` |
| Roles, grants, RLS ownership | cluster level | **not dumped**: `database/provisioning/postgres-roles.sql` re-creates them (passwords live in your secret store) |
| Secrets (`.env`, `APP_KEY`) | server / secret manager | **never in this backup**. No stored column is encrypted with `APP_KEY`, but signed download links and pending sign-in codes depend on it, and a changed key silently invalidates them: keep it in a separate secret store |

The database and the file store are taken one after the other, not atomically. Files are immutable once written and rows only point to them, so a file newer than the database snapshot is harmless; a row whose file is missing is the failure to check (see "After a restore").

## Targets [P]

| Item | Proposed | Meaning |
|---|---|---|
| RPO (data you can lose) | 24 h with the daily dump below; **≤ 5 min** only if WAL archiving is added (OPEN, section "Point-in-time recovery") | A daily dump loses up to a day of ledger movements. For a wallet this is large, so decide before the first real deposit. |
| RTO (time to be back) | 1 h for a database the size of the pilot | Measured on the sandbox (below); recompute with real size. |
| Retention | 14 daily folders locally, plus 8 weekly and 12 monthly copies off-site | `BACKUP_RETENTION_DAYS` only prunes the local folder. |
| Off-site copy | a different provider/region than the database | OPEN: not chosen. A backup in the same failure domain is not a backup. |
| Encryption | encrypt the folder before it leaves the server (for example `age` or `gpg`), keep the key apart from the backups | The dump contains phone numbers and money records. Files are mode `0600`. |

## Take a backup

```bash
export PGHOST=db.internal PGPORT=5432 PGUSER=portak_owner PGPASSWORD='…' PGDATABASE=portak
export BACKUP_DIR=/var/backups/portak FILES_DIR=/var/www/portak/backend/storage/app/portak-files
ops/backup.sh
```

It writes `BACKUP_DIR/<UTC stamp>/{db.dump,files.tgz,manifest.json,SHA256SUMS}`, re-reads the archive (`pg_restore --list`), verifies the checksums and prunes old local folders. A non-zero exit means **no usable backup was made**: alert on it. Cron example [P]: `15 2 * * * /var/www/portak/backend/ops/backup.sh >> /var/log/portak-backup.log 2>&1` (02:15, before the 03:00 wallet reconciliation).

Windows (a developer machine, not the server): the same `pg_dump -Fc --no-owner --no-acl -f db.dump portak` and `pg_restore --no-owner --no-acl -d target db.dump` commands work in PowerShell; use Git Bash or WSL to run the `.sh` scripts unchanged.

## Restore (disaster or drill)

```bash
export PGHOST=… PGUSER=postgres PGPASSWORD='…'          # a superuser, only for restore
export OWNER_PASSWORD='…' APP_PASSWORD='…'              # the real portak_owner / portak_app passwords
ops/restore.sh /var/backups/portak/20261220T021500Z portak_restored /var/www/portak/backend/storage/app/portak-files
ops/verify-restore.sh portak portak_restored            # when the source still exists (drill). In a real disaster use the manifest, below.
```

Safety properties (all exercised, see the report): it verifies `SHA256SUMS` first and refuses a damaged backup (exit 2); it creates a **new** database and refuses a database that already has tables (exit 3), so it can never overwrite live data; it re-runs `postgres-roles.sql`, which restores ownership, grants, the append-only REVOKEs and the RLS-safe runtime role.

Cut-over: stop the web/queue/scheduler, point `DB_DATABASE` at the restored database (or rename it), `php artisan migrate --force` (applies any migration newer than the backup), `php artisan portak:preflight`, start the services, then `php artisan portak:health:check`.

## After a restore: what to check

`ops/verify-restore.sh` compares a live database with its restore: exact row counts of every table, RLS enabled and forced with the same policy count on every table, trigger count (the append-only guards), no unvalidated constraints, identical `migrations`, every wallet balance equal to its ledger sum, and that `portak_app` is subject to RLS and sees nothing without a tenant context.

When the source database is gone (the real disaster), compare against `manifest.json` instead and run: `php artisan portak:wallet:reconcile` (must print "All wallets reconcile."), `php artisan portak:health:check`, and this file check, which lists database rows whose file bytes are missing:

```bash
psql -At -d portak_restored -c "select id, path from stored_files where deleted_at is null" | while IFS='|' read id path; do [ -f "$FILES_DIR/$path" ] || echo "MISSING $id $path"; done
```

Anything printed is a document the customer must re-upload; list it in the incident note.

## Point-in-time recovery (OPEN, recommended before real money)

A daily dump cannot restore "10 minutes before the mistake". The standard answer is continuous WAL archiving plus periodic base backups (`archive_mode=on`, `archive_command` to the off-site store, `pg_basebackup`, or a managed PostgreSQL that offers point-in-time restore). It needs server-level access that this repository cannot configure, so it is listed as O88 for you to decide with whoever hosts the database.

## Drill (monthly [P])

1. Run `ops/backup.sh`. 2. Restore to a scratch database with `ops/restore.sh`. 3. Run `ops/verify-restore.sh`. 4. Point a staging app at it, sign in with a test account, read the wallet. 5. Record the elapsed time and the result in the operations log. A backup that was never restored is a hope, not a backup.

See also: [16 Step 10 hardening](../16-step-10-hardening.md) (health checks, preflight, open items O88 and O94).
