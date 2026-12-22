# 05 – Implementation Roadmap & Phase Breakdown

Status: PROPOSED. Each step is delivered on its own branch/commit set, reviewed, and approved before the next starts. Sudan is the first country; multi-country support is built into the data model from Phase 2.

Scope anchor (CONFIRMED): three Import entry paths – **New Importer** (needs the China Partner), **Already Shipped** (Bill of Lading), **Already Purchased** (select services) – converging into one shipment lifecycle ([doc 06](06-import-lifecycle.md)). The roadmap is ordered by **technical dependency**; launch priority between paths is a business decision (O28).

## Phase 1 – Backend foundation
| Step | Content | Status |
|---|---|---|
| 01 | Laravel skeleton, PostgreSQL, `/api/v1`, health, conventions, tests, README | Committed; **awaiting local verification** |
| 01a | Architecture addendum documentation + minimal foundation alignment | Committed (2nd commit) |
| 01b | Import-path correction: three confirmed paths, B/L, service selection, consistency pass | This commit (3rd commit) |
| 02 | Authentication (phone + OTP, Sanctum tokens, staff second-factor hook – method OPEN), acting-organisation context, rate limits; split 02A / 02B | **Not started** – after approval |
| 02B | Organizations, memberships, roles/permissions, acting-organisation context, authorization framework, tenant-isolation harness, staff administration (**approved D-01: moved here from Step 03**) | **Closed** (PostgreSQL: 220 tests / 1766 assertions twice on the same DB; migration round trip; `route:cache`). Includes email + OTP as an alternative login identifier |
| 03 | PostgreSQL RLS (R5): DB roles (`portak_owner` / `portak_app`), per-request transaction + `set_config(…, true)` context bridge, `TenantRls` policy toolkit + coverage guard, RLS on `organization_memberships`, organisation-side management of existing members + last-owner guard. **Invitations deferred (O47, O38)** | **Closed** by the project owner on 2026-12-10 (PostgreSQL 283 tests, run twice; migration round trip and `route:cache` OK; merged to `main`; see docs 07/08) |
| 04 | Audit (append-only), Storage (private, signed URLs), Notifications skeleton, Countries/Currencies seed (Sudan/SDG) | **Closed** by the project owner on 2026-12-12 (PostgreSQL 16: 310 tests run twice, 0 failed, 0 skipped; migration round trip and `route:cache` OK; patches 0030–0036; decisions D4-01…D4-10; see docs 07/09) |
| 05 | Phase 2: service catalogue (`services`, entry-path rules), dynamic form engine (versions immutable after publish, declarative conditions, server-authoritative validation), submissions with revisions and file links, staff + customer APIs, PROPOSED Sudan catalogue seeded as inactive drafts | **Closed** by the project owner on 2026-12-12 (PostgreSQL 16: 406 tests run twice, 0 failed, 0 skipped; migration round trip, `postgres-roles.sql` and `route:cache` OK; patches 0038–0041, merged as 2bb5629; decisions D5-01…D5-16, doc 10) |
| 06 | Phase 3 items 1–4: `shipment_requests` + intake contract, quotation engine (`fee_rules`, quotes, issue/accept/reject, `QuoteLineSource`), `ShipmentConvergenceService` + `ShipmentLifecycleService`, Path 3 (Already Purchased) end to end; Path 1/2 return `entry_path_not_available`; lifecycle stages needing Transport/Finance are gated | **Closed** by the project owner on 2026-12-13 (PostgreSQL 16: 434 tests run twice, 0 failed, 0 skipped; `migrate`, `portak:sync-roles`, `postgres-roles.sql` OK; patches 0043–0046, merged as 93eb281; decisions D6-01…D6-21, doc 11) |
| 07 | Phase 3 items 5–6: inland transport (jobs, sequential targeted offers, company acceptance + driver-assignment deadline with expiry scheduler, fleet, trips, driver accept/reject, start, proof of delivery) and customs clearance (licences, case assignment, documents review, duties assessment without charges, hold/resume/clear); module-owned lifecycle stages; counter-price NOT built | **Closed** by the project owner on 2026-12-14 (PostgreSQL 16: 444 tests run twice, 0 failed, 0 skipped; patches 0048–0051, merged as 0ade468; decisions D7-01…D7-21, doc 12) |
| 08 | Phase 4: wallet ledger, charges + approvals, OTP-approved deductions, manual deposits, refunds, transport settlements, duties as charges (doc 13) | **Closed** 2026-12-16 (PostgreSQL 16: 459 tests twice) |
| 09 | Phase 5 + Phase 3 item 5: Path 1 (China Partner sourcing, partner portal, adoption) and Path 2 (Bill of Lading, manual tracking, arrival transition) (doc 14) | **Closed** 2026-12-18 (PostgreSQL 16: 470 tests twice) |
| 10 | Phase 7 (backend part): security review, observability, backup/restore, indexes and load, legacy data dry run, Flutter API handoff (docs 15, 16) | **Closed** 2026-12-22 (PostgreSQL 16: 495 tests twice) |

## Phase 2 – Dynamic Form Engine & service catalogue
1. `services` with `kind` (request types and fulfilment services), country availability and `service_entry_paths`.
2. Form definitions/versions/fields/options/conditions/file requirements (admin API), publish immutability + DB triggers.
3. Validation/condition engine (shared grammar, server-authoritative), submissions + revisions, golden tests for version retention.
4. Seed request-type forms for the **three import paths** and a form per fulfilment service (sea freight, customs clearance, inland transport, shipment insurance, shipment follow-up); Flutter form renderer contract.

## Phase 3 – Shipment requests, quotations and shared lifecycle (path-independent core)
No China Partner and no wallet are required for this phase.
1. `shipment_requests`, intake-strategy contract, request statuses.
2. Quotation engine: `fee_rules`, `customer_quotes` + lines, issue, accept/reject, `QuoteLineSource` contract.
3. `ShipmentConvergenceService` and `ShipmentLifecycleService` (service-driven stages, scope guard).
4. **Path 3 – Already Purchased:** service selection, per-service forms, quotation from selected services.
5. **Path 2 – Already Shipped:** B/L upload, verification, `shipment_tracking_events`, arrival transition.
6. Customs offices (organisation, licences, staff), customer provider selection (O36) and clearance tasks; warehouse hand-off; customer tracking API.

## Phase 4 – Wallet & financial integrity
**Status: closed 2026-12-16 (Step 08).** Items 1–4 implemented in **Step 08** (doc 13): ledger + reconciliation, charges + approvals, OTP-approved deductions, manual deposits, maker-checker refunds, transport settlements, duties as charges. Item 4's gateway adapters are deferred (O73); item 5 (security review) is still due before production.

1. Currencies, wallet accounts, append-only ledger, balance cache + reconciliation job.
2. Charges + **charge approvals** (fees).
3. **Deduction requests + individual approvals** + atomic execution, expiry, idempotency, re-auth method.
4. Deposits/payments (gateway adapters behind interfaces), refunds with maker-checker, finance reports.
5. Security review of money flows before any production use.

## Phase 5 – China Partner & Path 1 (New Importer)
**Status: closed 2026-12-18 (Step 09, doc 14).** Path 2 (B/L, tracking, arrival transition — Phase 3 item 5) was delivered in the same step. Payment gateways, partner progress after acceptance (O78) and carrier APIs (O80) remain open.

China Partner functionality is scheduled **here, together with the only path that uses it**.
Depends on: Phase 1 Step 03 (organisations/roles), Phase 2 (forms), Phase 3 (quotation engine, convergence). Path 1 **go-live** additionally needs Phase 4 for any payment step.
1. Partner organisations/profiles/users and the partner portal API.
2. Path 1 intake (product specifications), sourcing requests, assignment, clarifications.
3. Partner quotations (price including delivery to the customer), versioned and immutable once submitted.
4. Portak customer quotation = partner quotation line + local cost lines (reuses the Phase 3 engine).
5. Convergence into the shared lifecycle with the `procurement` stage (scope per O25).

## Phase 6 – Transport companies & fleet (inland transportation service)
Depends on Phase 3 (shipments with scope) and Phase 1 Step 03; can run **in parallel with Phase 5**.
1. Transport company onboarding/verification, vehicles, drivers.
2. Transport jobs (only when inland transport is in scope), **sequential targeted offers** (no public bidding), **company acceptance** (final), Admin-configurable **driver-assignment deadline (proposed default 30 min, not client-confirmed)** with an idempotent expiry scheduler that returns the job to the office reassignment queue, trips (assign truck + driver), **driver responses (accept / reject / counter-price)**, driver app API. Blocked on O30–O33 and O39–O45 (doc 07).
3. Delivery confirmation + proof of delivery (files, geo, OTP), acceptance.
4. Settlements (company side + finance approval, ledger payout).

## Phase 7 – Hardening & rollout
Performance, backups, observability, penetration test, data migration from the legacy Node database (scripted, reversible, dry-run first), Flutter app integration, staged production rollout in Sudan.

**Step 10 (closed 2026-12-22, backend only; doc 16):** security review of money/authorization/RLS, observability and health checks, backup/restore runbook with a real restore test, indexes and load test, legacy data migration as a dry run only. **Still ahead:** a real OTP delivery channel (O38), the decision to load legacy data (O86), point-in-time recovery (O88), Flutter integration, the external penetration test, staged rollout.

## Phase 8 – Next countries
Country configuration packs (services, forms, fees, documents), local payment/customs adapters.

## Dependency summary
```
Auth → Organizations/Roles → Audit/Storage → Forms + Services
     → Shipments (requests, quotes, convergence, lifecycle) ──► Path 3, Path 2
     → Wallet/Charges ───────────────────────────────────────► payments for all paths
     → ChinaPartners ► Path 1 (needs Forms, Shipments/Quotes; payments need Wallet)
     → Transport (needs Shipments) ──────────────────────────► inland transportation service
     → Hardening → Rollout
```

## Service availability gating (PROPOSED)
A catalogue service is switched `active` only when its fulfilment capability exists, so customers are never offered something Portak cannot yet deliver:

| Service | Becomes available after |
|---|---|
| Customs clearance, shipment follow-up | Phase 3 |
| Sea freight, shipment insurance | Phase 3 as manual-fulfilment services (operations tasks and documents); automation OPEN (O24) |
| Inland transportation | Phase 6 |
| Sourcing (Path 1) | Phase 5 |

## Out of scope (unchanged)
Shipment bidding system; separate warehouse application; microservices; rewriting the legacy Node server (it stays a reference until cut-over in Phase 7).
