# 11 – Shipment requests, quotations and the shared shipment lifecycle (Step 06)

Status: **Implemented in Step 06** (decisions D6-01…D6-21 are the implementer's choices on the owner's instruction of 2026-12-12: safest option consistent with the RLS / tenancy architecture; they stand until the owner changes them). Tags: **[C]** confirmed by the owner, **[P]** proposed by the implementer, **OPEN** not decided (doc 07).

## 1. Scope and boundary

Step 06 = roadmap Phase 3 items 1–4: shipment requests with the intake-strategy contract, the quotation engine, `ShipmentConvergenceService` + `ShipmentLifecycleService`, and **Path 3 (Already Purchased)** end to end.

Not in Step 06 (stop line, owner's standing rule): wallet, charge approvals, deduction approvals, payments (Phase 4); China Partner / Path 1 (Phase 5); Path 2 B/L, verification and tracking events; customs offices and provider selection; the transport module. Charges are created `proposed` and **nothing moves money**.

## 2. Data model (migrations `2026_12_13_000001…000003`)

| Table | Purpose / key constraints |
|---|---|
| `shipment_requests` | uuid; `reference` (`SR-` + 8 Crockford chars, unique); `customer_id`, `organization_id` (nullable); `country_code`; `entry_path`; `status`; `staff_message`; `closing_reason`. Trigger: owner, path, country, reference immutable; closed statuses terminal. |
| `shipment_request_services` | selected fulfilment services, unique `(request_id, service_id)`. |
| `shipment_request_forms` | links a request to the submission that answers the root form (`role=root`, the request-type service) or one selected service. Unique `(request_id, service_id)` and unique `submission_id`. |
| `fee_rules` | staff-managed fixed fees: `service_id`, `country_code`, `currency_code`, `amount_minor` (bigint), `label` (en/ar), `status active|inactive`, optional `valid_from/valid_to`. Platform configuration: no tenant column. |
| `customer_quotes` | uuid; `reference` (`QT-…`); `request_id`; owner columns copied from the request; `version`; `status`; `currency_code`; `total_minor`; `issued_at/by`; `valid_until`. Unique `(request_id, version)`; **partial unique index: at most one open (draft or issued) quote per request**. |
| `customer_quote_lines` | `position`, optional `service_id`, `fee_rule_id`, `source fee_rule|manual`, `description` (en/ar), `amount_minor`. |
| `customer_quote_decisions` | one row per quote (unique `quote_id`), `accepted|rejected`, `decided_by`, `reason`. Append-only. |
| `shipments` | uuid; `tracking_number` (`PK-` + 8 Crockford chars); **unique `quote_id` and unique `request_id`**; owner columns; `status`; `currency_code`; `total_minor`. |
| `shipment_services` | scope of the shipment; `pending|active|done|cancelled`. |
| `shipment_status_history` | append-only; `from_status` null for the first row; `changed_by` null = system. |
| `charges` | one `proposed` copy of each accepted quote line (unique `quote_line_id`); amount/currency immutable. No wallet columns. |

**Money [P, D6-06]:** every amount is an integer in the currency's minor unit (`bigint`, ≤ 10^12) next to an ISO code. No float touches a price. The currency of a request is set by configuration per country (`SD → SDG`, 2 minor digits, seeded in Step 04); customers never choose it.

### Database guarantees (PostgreSQL; the service layer enforces the same rules on SQLite)
- Quote status machine by trigger: `draft → issued|withdrawn`, `issued → accepted|rejected|expired|superseded|withdrawn`; terminal otherwise. After leaving `draft`, total, currency, issue time and validity cannot change; request, owner, version, reference never change; only a draft can be deleted.
- Lines can only change while the parent quote is a draft.
- Decisions and status history are append-only; charges keep amount, currency, shipment and quote line.
- Shipment: request, quote, owner, tracking number, total and currency immutable; `closed` / `cancelled` terminal.
- RLS (`FORCE`): `shipment_requests`, `customer_quotes`, `shipments` use `organizationOrUserOwned(…, 'organization_id', 'customer_id')` (+ live platform staff); every child table follows its parent through an `EXISTS` sub-select that is itself filtered by the parent's policy. `RlsCoverageTest` stays green.

## 3. Flows

### 3.1 Request (customer)
`POST /customer/shipment-requests {entry_path}` → `draft`. Only `already_purchased` is open [D6-02]; `new_importer` and `already_shipped` return **409 `entry_path_not_available`** even if configuration lists them (a path opens only when its strategy is implemented in code). `PUT …/{id}/services` replaces the selected services (offered on the path as `selectable` / `default_included`, active, with a published form; `default_included` services are added automatically). The customer fills each form through the Step 05 submission API and attaches it with `PUT …/{id}/forms {submission_id, service?}` (`service` omitted = the request's root form, `import_already_purchased`). `POST …/{id}/submit` needs at least one service and a **submitted, current-version** form for the root and for every selected service (`409 request_incomplete` / `409 form_version_outdated`); the response lists what is still `missing`.

Statuses used: `draft → in_review → quoted → accepted | rejected | expired`, `in_review ⇄ awaiting_customer`, `cancelled` (customer, from draft / in_review / awaiting_customer / quoted), `rejected` also by staff. The statuses `submitted` exists in the schema but is not a resting state: submission moves directly to `in_review` [D6-03].

**Edit-after-submit (settles O55 for requests) [D6-04]:** a form is editable only while its request is `draft` or `awaiting_customer`. A submitted form is never changed in place: the customer attaches a *replacement* submission; the old link is dropped and the old submission stays as history. In any other status the attached forms refuse edits (`409 submission_locked`, `409 request_not_editable`). The Step 05 `revise` service method still has no route.

### 3.2 Quotation
- On submit the system builds **draft v1** from every `QuoteLineSource` (today: `FeeRuleLineSource`, one line per selected service that has an active fixed rule on today's date). Services without a rule get no line; staff add manual lines.
- **Drafts are internal [D6-09].** Customer endpoints never return a draft (API-level rule; the customer's own session builds the draft at submission, so RLS cannot hide it without a second code path).
- Staff (`quotes.quote.manage`): `PUT /admin/quotes/{id}/lines` replaces all lines of a draft (manual lines; a `service` that is not in the request is refused: **scope guard**, `422 quote_out_of_scope`); `POST …/rebuild` rebuilds from the current fee rules; `POST /admin/shipment-requests/{id}/quotes` starts a new version (an *issued* quote is `superseded` and its lines are copied; an existing draft is returned).
- **Issue** (`quotes.quote.issue`, verified second factor): needs ≥ 1 line, total > 0 and **every selected service covered** (`409 quote_incomplete`); freezes lines/total/currency; sets `valid_until` (default 7 days [P, O26]); request → `quoted`; notification `quote_issued`; critical audit. **Auto-issue** (`PORTAK_QUOTE_AUTO_ISSUE`) is **off** by default [P, O24]; when on, a complete draft is issued at submission and an incomplete one waits for staff.
- **Withdraw** returns an issued quote to review (`withdrawn`, request → `in_review`).
- **Accept** (customer) is a decision about the **price only** and moves no money: locks request then quote, requires `issued` and unexpired, inserts the decision, sets quote and request `accepted`, and **converges to one shipment in the same transaction** (§3.3). Expiry is checked on accept (`409 quote_expired`; the quote and request become `expired`) and by `php artisan portak:quotes:expire`, scheduled every 15 minutes (`withoutOverlapping`). **Reject** is final: request → `rejected`; the customer starts a new request to renegotiate [P, O60]. Re-accepting or re-rejecting a decided quote is `409 quote_not_issued`.
- Concurrency: row locks in a fixed order (request, then quote) and the unique constraints make a double-click or a retry storm produce exactly one shipment (`ShipmentConcurrencyTest`, real processes).

### 3.3 Convergence and lifecycle
`ShipmentConvergenceService::createFromAcceptedQuote` runs inside the acceptance transaction and is idempotent: shipment, `shipment_services` scope, one `proposed` charge per quote line, first history row (`null → accepted`, system), audit `shipments.shipment.created`. It refuses to run outside a transaction.

`ShipmentLifecycleService` is the **only** writer of `shipments.status` [C docs/06]. The applicable chain is computed from the services in scope:

`accepted → procurement (new_importer only) → international_transit → arrived → in_clearance ⇄ customs_hold → customs_released → in_warehouse → transport_assigned → inland_in_transit → delivered → closed`

Stage owners are configuration (`config/portak_shipments.php`): `sea_freight` / `shipment_follow_up` own `international_transit` + `arrived`; `customs_clearance` owns `in_clearance`, `customs_hold`, `customs_released` (and, with `inland_transport`, `in_warehouse`); `inland_transport` owns `transport_assigned`, `inland_in_transit`, `delivered`; `shipment_insurance` is an **overlay** (active from the start, done at `closed`, owns no stage); `accepted` and `closed` always apply. Staff move a shipment only to the **next applicable** stage (plus `in_clearance ⇄ customs_hold`, hold needs a reason); anything else is `409 stage_not_applicable`. Each service's `pending/active/done` is recomputed from the current stage. Every change appends history, writes a critical audit event and notifies the customer (`shipment_status_changed`).

**Gated stages [D6-16]:** `transport_assigned`, `inland_in_transit`, `delivered`, `closed` need modules that do not exist yet (Transport, Finance/Payments). Advancing into them is refused with **`409 stage_requires_module`** instead of faking the fact (`gated_stages` in config; clearing an entry when its module ships is the intended unlock). **Cancel** (`shipments.shipment.cancel`, reason required) is allowed before `delivered`; the shipment and its services become `cancelled`. Consequences for charges/refunds are Phase 4 (O58).

## 4. API (all under `/api/v1`)

Customer (`customer_app`, `rls.session`, `acting.organization`):

| Method & path | Purpose |
|---|---|
| `GET/POST /customer/shipment-requests` | list own / create `{entry_path}` |
| `GET /customer/shipment-requests/{id}` | show (services, forms, `missing`, quote summary, shipment summary) |
| `PUT …/{id}/services` · `PUT …/{id}/forms` | select services · attach / replace a form submission |
| `POST …/{id}/submit` · `POST …/{id}/cancel` | submit / resubmit · cancel `{reason?}` |
| `GET …/{id}/quotes` · `GET /customer/quotes/{id}` | issued-or-later quotes (never drafts) |
| `POST /customer/quotes/{id}/accept` · `…/reject {reason?}` | decide the price |
| `GET /customer/shipments[/{id}]` | shipments with services, charges, history, `next_stages` |

Staff (`staff_dashboard`; mutations also `second_factor.verified`):

| Method & path | Permission |
|---|---|
| `GET /admin/shipment-requests[/{id}]` | `shipments.request.read` |
| `POST …/{id}/request-info {message}`, `POST …/{id}/reject {reason}` | `shipments.request.review` |
| `GET /admin/quotes/{id}` | `shipments.request.read` |
| `POST /admin/shipment-requests/{id}/quotes`, `PUT /admin/quotes/{id}/lines`, `POST …/rebuild` | `quotes.quote.manage` |
| `POST /admin/quotes/{id}/issue`, `POST …/withdraw` | `quotes.quote.issue` |
| `GET /admin/fee-rules` | `quotes.fee_rule.read` |
| `POST /admin/fee-rules`, `PATCH …/{id}`, `POST …/{id}/status` | `quotes.fee_rule.manage` |
| `GET /admin/shipments[/{id}]` | `shipments.shipment.read` |
| `POST /admin/shipments/{id}/advance {to, reason?}` | `shipments.shipment.advance` |
| `POST /admin/shipments/{id}/cancel {reason}` | `shipments.shipment.cancel` |

Error codes (`api.shipments.*`, en + ar): `request_not_found`, `entry_path_not_available`, `request_not_editable`, `service_not_selectable`, `form_wrong_service`, `request_incomplete`, `request_not_cancellable`, `request_not_reviewable`, `submission_locked`, `quote_not_found`, `quote_not_issued`, `quote_expired`, `quote_not_editable`, `quote_incomplete`, `quote_out_of_scope`, `currency_unavailable`, `fee_rule_not_found`, `fee_rule_overlap`, `shipment_not_found`, `stage_not_applicable`, `stage_requires_module`, `shipment_closed`.

## 5. Permissions [D6-18]

New protected permissions: `shipments.request.read|review`, `quotes.quote.manage|issue`, `quotes.fee_rule.read|manage`, `shipments.shipment.read|advance|cancel`. `super_admin` and `admin`: all. `operations`: request read/review, quote manage + issue, fee-rule read, shipment read + advance. `finance`: request read, fee-rule read, shipment read. `support`: none. Cancel a shipment and manage fee rules: admin only. Run `php artisan portak:sync-roles` after deployment so the permission rows exist.

## 6. Security notes
- Answers in forms stay inputs: prices come only from fee rules and staff-entered lines; the customer cannot influence a price, a currency, a total or a status.
- Every mutation re-checks ownership (`Ownership::allows`) next to RLS; foreign ids are `404`.
- Customers cannot read internal pricing detail (`source`, `fee_rule_id` are staff-only fields) or drafts.
- Audit allow-list extended with `request_id`, `quote_id`, `shipment_id`, `fee_rule_id`, `total_minor`, `amount_minor`, `currency_code`; events: `shipments.request.*`, `quotes.quote.*`, `quotes.fee_rule.*`, `shipments.shipment.*` (all critical).

## 7. Mapping to `docs/api_readiness_report.md`

| Flutter interface | Backend |
|---|---|
| `ShipmentRepository` drafts / `saveDraft` / `deleteDraft` | request in `draft` + Step 05 draft submissions (`DELETE /customer/submissions/{id}` for a detached or request-attached draft while editable) |
| `ShipmentRepository.submit` → reference | `POST …/{id}/submit` returns `reference` (`SR-…`) |
| `TrackingRepository.shipments` / `shipment` | `GET /customer/shipments[/{id}]` |
| `TrackingRepository.decideQuote` | `POST /customer/quotes/{id}/accept|reject` |
| `TrackingRepository.markPaid` | **not in this step** (Phase 4; a quote must be accepted and unpaid first) |
| statuses in the Flutter SAMPLE lists | the real status vocabulary above; the client maps labels (O61) |

## 8. Debts carried forward
Percentage and other fee kinds (O21); quote approval/maker-checker (O56); amendments after acceptance and cancellation consequences (O58); the modules that unlock the gated stages (O59); renegotiation after a customer rejection (O60); a status-label catalogue for clients (O61); cleanup of orphaned draft submissions (O62); multi-currency per customer (O63); Path 2 / Path 1 and customs provider selection (roadmap Phase 3 items 5–6, Phase 5).
