# 16 - Step 10: Hardening (security, observability, backup, performance, legacy migration)

Scope approved 2026-12-18: backend only. No Flutter or Node `server/` code was changed. Status legend: **[C]** confirmed by the owner, **[P]** proposed by the implementer (needs a decision), **OPEN** unanswered. Everything below marked [P] is a recommendation, not a requirement.

Deliverables of this step: doc 15 (Flutter API handoff, generated from the code), this report, `ops/` scripts, `docs/runbooks/backup-and-restore.md`, migration `2026_12_20_000001/000002`, the `portak:*` commands listed in section 7.

## 1. Security review (money, authorization, RLS)

Method: read of the money code (wallet, deposits, refunds, settlements, charges), a route-by-route check of auth + audience + permission middleware, an RLS inventory test, and a cross-tenant sweep that calls every route as a stranger.

### Findings, ranked

| # | Severity | Finding | Status |
|---|---|---|---|
| F1 | High | OTP guess amplification: the 5-attempt limit is per code, and a fresh code can be requested every 60 s, so an attacker gets ~7 guesses/min/phone (about 0.7 % per day to guess a 6-digit code). | **Fixed [P]**: failed attempts are summed over all challenges of identifier+audience+purpose in a window (default 15 failures / 60 min -> locked). D10-02, O85. |
| F3 | Medium | CORS did not allow the `Idempotency-Key` header: the wallet approval would fail from Flutter web and the portals. | **Fixed**; `Retry-After` and rate-limit headers are now exposed. |
| F4 | Medium | Four routes returned HTTP 500 for a non-numeric id (int-typed parameters). | **Fixed** (`whereNumber`), guarded by `RouteParameterConstraintsTest`. |
| F5 | Medium (business) | Settlement line amounts are typed by the maker and not capped against an agreed price (no price on trips/offers exists). Maker-checker is the only control. | OPEN, O90. |
| F6 | Low | `markPaid` on a settlement is not separated from creator/approver. | OPEN, O89. |
| F2 | Info | 30 of 79 tables have no RLS (reference data, identity, framework). The identity tables cannot be keyed on a tenant before sign-in. | Accepted; an allow-list in `RlsInventoryTest` fails the build if a new table with a tenant column appears without a policy. |
| F7 | Info | After repeated failures the API answers 429 for an existing phone and 422 for an unknown one (existence leak). | OPEN, O93. |
| F8 | Info | Refund approval credits the wallet even when the account is frozen. | OPEN, O91 (business question). |

Confirmed sound: append-only ledger (triggers), `balance >= 0` CHECK, `FOR UPDATE` locking, unique idempotency keys, payload-hash-bound OTP approval of wallet payments, DB-enforced maker-checker on deposits/refunds/settlements, every non-public route behind auth + audience, every staff write behind the second factor, membership grants capped by the grantor's own permissions.

**Production blocker (already O38):** the OTP sender is still `null`. No real SMS/WhatsApp channel is chosen, so nobody can sign in in production. `portak:preflight --as-production` fails while this is the case.

## 2. Observability and health

- `GET health/live`, `health/ready` (database, migrations, runtime role, **scheduler**); readiness never returns 503 for the scheduler (warn only).
- Scheduler heartbeat table `scheduled_task_runs`; `ScheduleMonitor` reports ok / starting / never_run / stale / failing against per-task max-age (config `portak_observability.php`). A failing task logs `Log::critical(... alert=scheduled_task_failed)` - the hook for a log-based alert.
- `php artisan portak:health:check [--json]` (exit 1 on a problem) for cron/uptime probes; `php artisan portak:preflight [--as-production]` before a deploy (debug off, key set, test OTP settings absent, OTP sender real, staff second factor required, CORS explicit, runtime DB role restricted, JIT off, pending migrations).
- Access log (route template only, never ids or query strings), `X-Request-Id` in every log line, JSON log channel for shippers. Disabled in tests.

## 3. Backup and restore

`ops/backup.sh`, `ops/restore.sh`, `ops/verify-restore.sh`, runbook `docs/runbooks/backup-and-restore.md`.

Executed here on PostgreSQL 16 (demo data): backup -> restore into a new database (files tarball included) -> `verify-restore.sh`: 80 tables with identical row counts, identical RLS flags and policies, 58 triggers, constraints validated, identical migrations, wallet balance = ledger sum, `portak_app` still subject to RLS on the restored database. The application then ran as `portak_app` on the restored copy (ready ok, sign-in, balance 5,000,000, `portak:wallet:reconcile` clean). A restore into a non-empty database is refused (exit 3); a tampered dump is refused by its checksum (exit 2) before any database is created.

Proposals [P] (D10-06): RPO 24 h with daily dumps, RTO 4 h, retention 14 daily + 8 weekly + 12 monthly, quarterly restore drill. **OPEN O88:** point-in-time recovery (WAL archiving) - needed if an RPO below 24 h is required for the wallet. **OPEN O94:** off-site storage location and retention in line with Sudanese data rules.

## 4. Indexes and load

Dataset: `ops/perf-dataset.sql` (dev/sandbox only): 5,010 users, 60k requests, 40k quotes, 30k shipments, 90k charges, 250k ledger rows, 300k notifications, 400k audit rows. Measured through HTTP (`php -S`) as `portak_app` under real RLS, median of 5.

Root causes found with `auto_explain`, not guessed:

1. **JIT** - RLS sub-selects inflate the planner's cost above `jit_above_cost`, adding ~0.5 s of compilation per query (charges count 592 -> 41 ms with `jit=off`). Fix: `ALTER ROLE portak_app SET jit = off` in `postgres-roles.sql`; preflight warns if on. (D10-07)
2. **Missing ordered index** on `charges` (staff list 405 -> 22 ms) and missing organisation-side indexes for the RLS OR-policies. Migration `2026_12_20_000002` (D10-08).
3. **N+1** in the shipment lists: ~8 queries per row (424 statements for 50 rows). `ShipmentLifecycleService::showMany` builds the same documents with 4 queries; a test asserts payload equality with `show()` and a constant query count.

| Endpoint (staff unless noted) | Before | After |
|---|---|---|
| `GET admin/finance/charges` | 1184 ms | 146 ms |
| `GET admin/shipments` | 455 ms | 161 ms |
| `GET admin/finance/summary` | 1207 ms | 368 ms |
| `GET admin/shipment-requests` | 296 ms | 355 ms (no change, see O92) |
| `GET admin/clearance-cases` | 179 ms | 248 ms (no change, see O92) |
| customer lists (shipments, charges, wallet, ledger, notifications) | 82-127 ms | unchanged (about 80 ms is the PHP boot floor) |

(Timings vary +-30 % between runs on this shared sandbox; read them as orders of magnitude.)

Concurrent run: 8 clients, 400 requests across 5 customer endpoints, **all 200, p95 < 340 ms, no deadlocks**, no errors in the PG or application log. Not tested: more than 8 concurrent clients, writes under load, production hardware.

**OPEN O92:** the same per-row presenter pattern remains in the shipment-request, clearance-case and transport-job lists (up to 100 rows per page, ~0.3 s at this volume). Same fix as `showMany`; not done here to avoid touching ~10 services in a hardening step.

## 5. Legacy Node data migration - dry run only

`php artisan portak:legacy:dry-run [--json=file] [--strict]` reads the legacy database (env `LEGACY_DB_*`, use a read-only role) inside a read-only transaction and reports blockers and warnings. **There is no apply mode.** It refuses to run if the legacy connection equals the application database.

Checks: phone normalisation to E.164 (local `09xxxxxxxx`, `249...`, `00249...`), duplicates inside the legacy data and against the new users, e-mail duplicates, unknown roles, wallet balance vs the sum of completed transactions, negative balances, currencies, shipment status vocabulary, orphans, tracking-number collisions, documents without a file location. Run against a database built from the real `server/src/db/schema.sql` it works and wrote nothing.

Proposed mapping [P] (D10-05): customer -> customer, driver -> driver, customs_agent -> customs_broker; admin / warehouse_manager / employee are **never** granted automatically; inactive users are imported blocked; wallets become one maker-checker opening-balance deposit each (history stays an archive); shipments are reference/archive only because the legacy model has no quote lines (O87); credentials are never read (OTP-only platform).

**OPEN O86:** whether and when to load legacy data at all (and who decides the true wallet balance when it differs from the transactions). **OPEN O87:** whether legacy shipments are archive-only.

## 6. Practical recommendations for O77 and O78 [P]

**O77 - FX between partner price (CNY/USD) and customer price (SDG).**
- The customer only ever sees and pays SDG. Keep staff typing the customer amount (D9-08) but make the arithmetic explicit and auditable: store on the quote line the partner amount, currency, the **rate used, its source and timestamp**, and the margin as a separate visible fee line.
- Lock the rate when the quote is **issued**, valid for the quote's validity period; the FX risk during that window is the company's. A shorter quote validity is the cheapest hedge.
- Start with a staff-maintained daily rate table (maker-checker, like fees), not a live feed; revisit when volume justifies it.
- Needed decision: who bears a rate move after acceptance, and the rounding rule.

**O78 - partner role after acceptance.**
- Treat the partner as fulfilment-only once the customer accepts: it may post milestone updates and upload documents for its own assigned shipments; it cannot change price or lines, and sees no money beyond its own remuneration line.
- Keep `procurement` stage advanced by staff until the milestone list is agreed; let the partner only propose milestones.
- Supplier payment and partner remuneration (O25) are a finance process: model them as a settlement to the partner reusing the existing maker-checker settlement flow, not as a customer charge.

## 7. Decisions and open items

| # | Decision [P] |
|---|---|
| D10-01 | Flutter handoff doc 15 and the Postman collection are generated from the router and controllers (`tools/api-handoff.php`); regenerate when routes change. |
| D10-02 | OTP lockout across challenges: 15 failures / 60 min (`PORTAK_OTP_LOCKOUT_FAILURES`). |
| D10-03 | CORS allows `Idempotency-Key`, exposes `Retry-After` and rate-limit headers. |
| D10-04 | Scheduler heartbeats, health/preflight commands, route-template access log. |
| D10-05 | Legacy mapping proposals above; dry run only. |
| D10-06 | RPO 24 h / RTO 4 h / retention 14d+8w+12m; quarterly drill. |
| D10-07 | JIT off for the runtime role. |
| D10-08 | Step 10 indexes; batched shipment list presenter. |
| D10-09 | `portak:local:seed-demo` for local/testing only. |

| # | Open item |
|---|---|
| O85 | OTP lockout thresholds; identity tables outside RLS (cannot be tenant-keyed before sign-in). |
| O86 | Decision to load legacy data; wallet balance authority. |
| O87 | Legacy shipments archive-only? |
| O88 | Point-in-time recovery (WAL archiving). |
| O89 | Separation of duties for settlement `markPaid`. |
| O90 | Cap of settlement line amounts against an agreed trip price. |
| O91 | Refund approval to a frozen wallet. |
| O92 | Batch the remaining per-row list presenters; finance summary aggregate (~370 ms at 250k ledger rows). |
| O93 | 429-vs-422 account existence leak. |
| O94 | Off-site backup location and retention. |

## 8. Verification

See the delivery README for the exact commands and counts; at the time of writing: SQLite suite and PostgreSQL 16 suite pass (PostgreSQL twice, once with the database time zone `Africa/Cairo`); `migrate:fresh`, `rollback --step=100`, `migrate`, `route:cache` and `postgres-roles.sql` on a scratch database pass.

## 9. Not done / limits

- No real OTP delivery (O38) and no push notifications.
- Storage Partner portal, payment gateways (O73), PIN re-auth (O72), driver counter-price (O64) and carrier-API tracking (O80) remain unbuilt.
- Load figures come from a single sandbox, not production hardware.
