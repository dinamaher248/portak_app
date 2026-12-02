# 05 – Implementation Roadmap & Phase Breakdown

Status: PROPOSED. Each step is delivered on its own branch/commit set, reviewed, and approved before the next starts. Sudan is the first country; multi-country support is built into the data model from Phase 2.

## Phase 1 – Backend foundation
| Step | Content | Status |
|---|---|---|
| 01 | Laravel skeleton, PostgreSQL, `/api/v1`, health, conventions, tests, README | Committed; **awaiting local verification** |
| 01a | Architecture addendum documentation (this set) + minimal foundation alignment | This commit |
| 02 | Authentication (OTP/password), tokens, acting-organisation context, rate limits | After approval |
| 03 | Users, Organizations, memberships, Roles/Permissions, policies, tenancy scope + cross-tenant test harness | |
| 04 | Audit (append-only), Storage (private, signed URLs), Notifications skeleton, Countries/Currencies seed (Sudan/SDG) | |

## Phase 2 – Dynamic Form Engine & service catalogue
1. Services catalogue + country availability.
2. Form definitions/versions/fields/options/conditions/file requirements (admin API), publish immutability + DB triggers.
3. Validation/condition engine (shared grammar, server-authoritative), submissions + revisions, golden tests for version retention.
4. Seed forms for the initial services (**all** services, not only Export); Flutter form renderer contract.

## Phase 3 – Import shipment core
1. Shipment requests (entry path), shipments, status history, documents.
2. Shared lifecycle state machine (doc 06) with guarded transitions.
3. Customs broker/agent assignment and clearance tasks; warehouse hand-off.
4. Tracking API for customers.

## Phase 4 – Wallet & financial integrity
1. Currencies, wallet accounts, append-only ledger, balance cache + reconciliation job.
2. Charges + **charge approvals** (fees).
3. **Deduction requests + individual approvals** + atomic execution, expiry, idempotency, re-auth method.
4. Deposits/payments integration (gateway adapters behind interfaces), refunds with maker-checker, finance reports.
5. Security review of money flows before any production use.

## Phase 5 – China Partner (sourcing)
1. Partner organisations/profiles/users, partner portal API.
2. Sourcing requests (form-driven), assignment, clarifications, versioned quotations, Portak customer quotes.
3. Convergence into the shipment lifecycle (doc 06).

## Phase 6 – Transport companies & fleet
1. Transport company onboarding/verification, vehicles, drivers.
2. Transport jobs, offer/accept, trips (assign truck + driver), driver app API.
3. Delivery confirmation + proof of delivery (files, geo, OTP), acceptance.
4. Settlements (company side + finance approval, ledger payout).

## Phase 7 – Hardening & rollout
Performance, backups, observability, penetration test, data migration from the legacy Node database (scripted, reversible, dry-run first), Flutter app integration, staged production rollout in Sudan.

## Phase 8 – Next countries
Country configuration packs (services, forms, fees, documents), local payment/customs adapters.

## Dependency summary
Auth → Organizations/Roles → Audit/Storage → Forms → Shipments → Wallet/Charges → ChinaPartners / Transport (parallelisable after Shipments + Wallet) → Hardening.

## Out of scope (unchanged)
Shipment bidding system; separate warehouse application; microservices; rewriting the legacy Node server (it stays a reference until cut-over in Phase 7).
