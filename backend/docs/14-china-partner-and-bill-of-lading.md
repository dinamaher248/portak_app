# 14 — Path 1 (China Partner sourcing) and Path 2 (Bill of Lading, tracking)

Status: implemented in **Step 09** (2026-12-16..18). Labels: **[C]** confirmed (doc 06), **[P]** proposed by the implementer on the owner's instruction to settle open decisions with the safest option consistent with RLS/tenancy, **OPEN** carried to doc 07 (O77–O84). Nothing marked [P] is a business ruling.

## 1. Scope

| In | Out (stays closed) |
|---|---|
| `new_importer` intake, sourcing assignment, clarifications, partner quotations, adoption, customer quote with the sourcing line, convergence (first stage `procurement`) | Storage Partner portal, payment gateways (O73), PIN re-auth (O72), driver counter-price (O64) |
| `already_shipped` intake, versioned Bill of Lading, operations review, manual international tracking, `arrived` transition | Carrier-API tracking feeds (O80), partner progress updates after acceptance (O78) |
| `china_partner_portal` audience opened (D7-01 gate lifted) | Customer-visible partner data (O3 stays "no") |

## 2. Path 1 flow

1. Customer creates a `new_importer` request, submits the `import-new-importer` form (product name, description, quantity, delivery city, specification files) and **submits** with no service selection (services are derived, D9-09). Status `in_review`, an empty draft quote exists.
2. Staff (`sourcing.admin.manage`) **assign** the request to one active China Partner (`assign`). The system snapshots the four specification fields and the specification files (`sourcing_requests.spec`, `sourcing_spec_files`). [C: partner never sees the customer, O2]
3. The partner (`china_partner_portal`) sees the job, **accepts** it (`advance`) or **declines** (reason); asks/answers questions through Portak (clarification thread); submits **versioned quotations** (price including delivery, [C]). A new version supersedes the previous; each is sealed at creation.
4. Staff **adopt** one quotation and type the **customer amount** in the request currency (Portak's decision, margin included; no automatic FX, O77). The adoption lives in a staff-only table; the partner can only see that its quotation was chosen (a flag), never the amount.
5. Staff `rebuild` the draft (adds the `sourcing` line), `append` local-cost lines, **issue**. Issue is refused with `sourcing_quote_missing` / `sourcing_quote_expired` / `sourcing_line_missing` otherwise. [C: Portak adds local costs]
6. Customer accepts → convergence creates the shipment with the derived services in scope; first stage `procurement`, advanced by staff (partner progress after acceptance is O78). Reject/cancel/expiry close the request; `portak:sourcing:sync` (hourly) closes the partner's assignment.

Visibility matrix (enforced by RLS, tested under the runtime role): customer — no policy on any sourcing table; partner — only its own assignment rows and what hangs off them; other partners — nothing; staff — everything; transport companies — nothing.

### Assignment states
`offered → accepted → quoted`; `declined` (partner), `withdrawn` (staff), `closed` (system). One **active** (offered/accepted/quoted) assignment per request (partial unique index, O27 default). `declined`/`withdrawn`/`closed` are final.

## 3. Path 2 flow

1. Customer creates `already_shipped`, selects services (sea freight is not offered), submits the `import-already-shipped` form with the B/L file and number.
2. On **submit** the system creates `bills_of_lading` version N+1 from that form submission (idempotent per submission). A previous uploaded/under-review version becomes `superseded`; a rejected one stays as history. Resubmitting a rejected B/L without changing the form is `409 bl_unchanged`.
3. Operations: `start-review` (optional), then **verify** (carrier required; they may correct vessel/voyage/ports/ETD/ETA/consignee and enter containers) or **reject** (reason). Rejection returns the request to `awaiting_customer` with the reason as the staff message, withdraws the draft quote and notifies the customer.
4. A quote can be issued only when the **current** (highest) version is `verified` (`bl_not_verified`).
5. After acceptance the shipment's first stage is `international_transit` (D9-18). Staff record tracking events; an `arrived` event moves `international_transit → arrived` through the lifecycle service.

A verified, rejected or superseded B/L row is frozen by a trigger, as are its containers; number, file, owner, version and submission never change. `(carrier, bl_number)` is unique among live versions (`uploaded`/`under_review`/`verified`); an unknown carrier is stored as `''`.

## 4. API (all under `/api/v1`)

| Audience | Method & path | Permission |
|---|---|---|
| staff | `GET admin/china-partners`, `GET admin/sourcing`, `GET admin/shipment-requests/{id}/sourcing` | `sourcing.admin.read` |
| staff (2FA) | `POST admin/shipment-requests/{id}/sourcing/{assign,withdraw,refresh-spec,clarifications,adopt,unadopt}` | `sourcing.admin.manage` |
| staff | `POST admin/quotes/{id}/lines` (append local costs) | `quotes.quote.manage` |
| partner | `GET china/jobs`, `GET china/jobs/{id}` | `sourcing.job.read` |
| partner | `POST china/jobs/{id}/{advance,decline,clarifications,quotations}` | `sourcing.job.respond` |
| customer | `GET customer/shipment-requests/{id}/bill-of-lading`, `GET customer/shipments/{id}/tracking` | own |
| staff | `GET admin/bills-of-lading[/{id}]` | `bl.admin.read` |
| staff (2FA) | `POST admin/bills-of-lading/{id}/{start-review,verify,reject}` | `bl.admin.review` |
| staff | `GET admin/shipments/{id}/tracking` | `shipments.shipment.read` |
| staff (2FA) | `POST admin/shipments/{id}/tracking-events` | `shipments.tracking.record` |
| customs office | `GET broker/cases/{id}/tracking` | `clearance.case.read` |

Contract mapping (`docs/api_readiness_report.md`): `PartnerJobsRepository` (China) = `china/jobs`, `advance` (= accept) and `decline`, extended with clarifications and quotations; the job's stages remain SAMPLE until the owner confirms them (O78). `TrackingRepository` = the tracking endpoints; the status vocabulary is the event types in `config/portak_sourcing.php`.

## 5. Data (migrations dated 2026-12-16)

`sourcing_requests`, `sourcing_spec_files`, `sourcing_assignments`, `sourcing_clarifications` (append-only), `sourcing_quotations` + `sourcing_quotation_items` (sealed, items append-only), `sourcing_adoptions` (staff-only), `bills_of_lading`, `bl_containers`, `shipment_tracking_events` (append-only); `customer_quote_lines.source` gains `sourcing`; `stored_files` read policy extended (D9-05/D9-16). Database guards: sourcing only for `new_importer`; assignment only to `china_partner` organisations; quotation total = sum of items and positive at sealing; adoption needs a sealed quotation, one live adoption per request; B/L only for `already_shipped`; tracking types and sources checked. The runtime role cannot UPDATE/DELETE append-only tables nor DELETE the others (`postgres-roles.sql`).

## 6. Decisions

| # | Decision | Status |
|---|---|---|
| D9-01 | `new_importer` and `already_shipped` are implemented and added to `enabled_paths`; each can still be closed by configuration. | [P] |
| D9-02 | `china_partner_portal` joins `issuable_audiences`; routes live under `/china/*` (not `/partner/*` of doc 04) so the later Storage portal gets its own prefix; Storage stays closed. | [P] |
| D9-03 | Sourcing is created and assigned by **staff**, not automatically at submit (deviates from doc 04): submit runs under customer RLS and customers must have no policy on sourcing; staff first check completeness (doc 06). | [P] |
| D9-04 | The partner sees a snapshot of four fields (`product_name`, `product_description`, `quantity`, `delivery_city`) and the specification files, under its own reference `SO-…`; never the customer, organisation, request id or request reference. A corrected specification is a new revision (`refresh-spec`), refused while a quotation is adopted. | [C]+[P] |
| D9-05 | A partner reads specification files only while it holds an active assignment; the assigned customs office reads the B/L file of its shipment; nobody else gains access. | [P] |
| D9-06 | One active assignment per request; decline and withdrawal free the slot; the hourly sync closes assignments of ended requests. | [P] (O27) |
| D9-07 | Partner quotations: currencies CNY/USD, validity ≤ 60 days, ≥ 1 `goods` item, kinds goods/delivery/other, ≤ 20 items; versions are sealed and a new version supersedes; adoption blocks revisions until released. | [P] |
| D9-08 | The customer price is typed by staff when adopting (request currency), stored staff-only; the partner price is never copied and the customer quote line only says "Goods including delivery to Sudan". | [P] (O77) |
| D9-09 | For `new_importer` no service selection is required; convergence puts every active fulfilment service the catalogue marks `derived` for the path (sea freight, customs clearance, inland transport; insurance and follow-up when live) in scope. | [P] (O83) |
| D9-10 | `IntakeStrategy::assertQuotable` gates issue per path (adopted+valid+present sourcing line; verified current B/L); auto-issue tolerates these refusals. | [P] |
| D9-11 | `POST quotes/{id}/lines` appends manual lines; `PUT` still replaces everything (and drops the sourcing line, which then blocks issue). | [P] |
| D9-12 | Questions Portak↔partner are an append-only thread bound to the assignment; questions to the customer keep using `request-info`. | [C]+[P] |
| D9-13 | The B/L is created from the root form submission at submit; history is kept; the current version is the highest. | [C] |
| D9-14 | Reject → request `awaiting_customer` with the reason, draft quote withdrawn, customer notified; verify needs a carrier. | [P] |
| D9-15 | Duplicate (carrier, number) among live versions → `409 bl_duplicate`, without detail. | [P] (O23, O79) |
| D9-16 | See D9-05; China Partner and transport companies never read B/L or tracking. | [C] |
| D9-17 | Tracking is manual (`source = manual`); events: departed, in_transit, transshipment, delay, eta_changed (needs new date), arrived, other; not in the future; only for non-terminal shipments whose chain has `international_transit`. | [P] (O80) |
| D9-18 | For `already_shipped` the chain always contains `international_transit` and `arrived`. | [C] |
| D9-19 | Only `arrived` moves a stage, via `advanceBySystem`; other events never do. Current ETA = latest `eta_changed` else the B/L ETA. | [C]+[P] |
| D9-20 | Events hang off the shipment (so none exist before acceptance, unlike the doc 02 sketch); B/L hangs off the request (no `shipment_id` column: found through `shipments.request_id`). | [P] |
| D9-21 | New permissions: staff `sourcing.admin.read/manage`, `bl.admin.read/review`, `shipments.tracking.record` (operations + admin); partner `sourcing.job.read/respond` (both China roles). | [P] |
| D9-22 | Notifications (in-app): `bl_verified`, `bl_rejected`, `shipment_departed`, `shipment_eta_changed`, `shipment_arrived` (customer); `sourcing_assigned`, `sourcing_clarification_asked` (partner users). | [C]+[P] |
| D9-23 | Staff get no inbox notification for partner replies or new B/Ls; they poll the lists (O81). | [P] |
| D9-24 | Audit events: `sourcing.*`, `bl.*`, `tracking.recorded`; context key `assignment_id` added to the allow-list. | [P] |

## 7. Verification (executed by the implementer)
See the Step 09 README of the patch bundle: PostgreSQL 16 suite twice (and once with the database timezone `Africa/Cairo`), SQLite suite, `migrate:fresh` / `rollback --step=100` / `migrate`, `route:cache`, `postgres-roles.sql` on a scratch database, patches applied with `git am --3way` on a clean worktree.
