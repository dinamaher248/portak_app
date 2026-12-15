# 12 · Inland transport, drivers and customs clearance (Step 07)

Status: **implemented in Step 07** (roadmap Phase 3, items 5–6). Everything here is [C] confirmed by the owner, [P] proposed by the implementer, or OPEN (see doc 07, D7-xx and O64+).
Out of scope in Step 07 (wallet, payments, settlement and duties-to-charges arrived in Step 08, doc 13): wallet, payments, settlement, China Partner, B/L path, **any money movement** (counter-prices, duties charged to customers, company/driver payouts).

## 1. Audiences and who does what
| Actor | Audience | Org type / role | Surface |
|---|---|---|---|
| Staff (Office Staff = `operations`, `finance`, `admin`) | `staff_dashboard` | platform | `/admin/transport/*`, `/admin/clearance-cases`, `/admin/customs/licences` |
| Transport company | `transport_portal` | `transport_company`: `transport_owner`, `transport_dispatcher`, `transport_accountant` | `/transport/*` |
| Driver | `driver_app` | membership `driver` in a company | `/driver/trips*` |
| Customs office | `broker_app` | `customs_office`: `customs_broker`, `customs_staff` | `/broker/cases*` |
| Customer | `customer_app` | — | `/customer/shipments/{id}/clearance[/documents]` |
`issuable_audiences` now = customer_app, staff_dashboard, transport_portal, driver_app, broker_app (D7-01). China and Storage stay closed. Eligibility still needs an active membership.

## 2. Stage ownership (D7-04)
`customs_hold`, `customs_released`, `transport_assigned`, `inland_in_transit`, `delivered` are written **only** by their module through `ShipmentLifecycleService::advanceBySystem()` (same chain rules, no staff permission). Staff trying them get `409 stage_managed_by_module`; from `customs_hold` the manual path is refused too. `closed` was gated until Step 08; it now needs every charge paid or void (`409 charges_outstanding`, doc 13 §3). Manual `in_clearance` needs an assigned office (`409 clearance_not_assigned`). Every stage change dispatches `ShipmentStageChanged`.

## 3. Transport
Job states: `pending_offer → offered → awaiting_driver_assignment → awaiting_driver_response → driver_confirmed → in_transit → delivered`; `reassignment_required` after a lapse. Offer: `pending, company_accepted, declined, lapsed, withdrawn`. Trip: `pending_driver_response, driver_accepted, driver_rejected, in_transit, delivered`.
1. Staff move a shipment with `inland_transport` in scope to `in_warehouse` → job created (listener, idempotent).
2. Staff offer to **one** active `transport_company` at a time (`POST /admin/transport/jobs/{id}/offer`, `withdraw-offer`). A company that declined or lapsed on the job is refused (`company_already_tried`). Targeted, never bidding. [C]
3. Company **accepts (final, no counter price)** or declines (`/transport/jobs/{id}/accept|decline`). Acceptance starts the driver-assignment deadline (minutes from `transport_settings`, default 30 [P], `PUT /admin/transport/settings`, admin only). [C]
4. Company assigns driver + vehicle of **its own fleet** (composite FKs enforce it; expired driver licence refused) → trip `pending_driver_response`. **Assignment is not acceptance.** [C]
5. Driver accepts → `transport_assigned`; rejects → job back to the company, deadline unchanged [P, O41]. Start → `inland_in_transit`. Deliver (recipient name required, note and photo optional) → `delivered`. [C]
6. `portak:transport:expire` (every minute, system connection, idempotent): accepted offer past deadline → `lapsed`, job `reassignment_required` (office queue). [C]
Independent (self-assigned) drivers still answer (O45 proposal). Counter-prices are **not modelled** (O39–O43).

## 4. Customs clearance
Case: `awaiting_assignment → awaiting_documents → in_review ⇄ awaiting_customer → docs_accepted → duties_assessed → cleared`.
1. At acceptance, `customs_clearance` in scope creates the case (customer context).
2. Staff assign an **eligible** office: active org + an active, in-period licence for the shipment country (`/admin/clearance-cases/{id}/assign`; licences `/admin/customs/licences`, admin only).
3. Customer uploads documents (`purpose=clearance_document`, then `POST …/clearance/documents {kind,file_id}`); required kinds `commercial_invoice, packing_list, bill_of_lading` [P, O35]; a new upload supersedes a still-pending one. All required present → `in_review`.
4. Office accepts/rejects each document; **a rejection returns the case to the customer**; all accepted → `docs_accepted`. [C]
5. **Duties only after every document is accepted** [C]; recorded in an append-only assessment, **no charge is created** (O21, Phase 4). Customer is notified.
6. Hold / resume (`in_clearance ⇄ customs_hold`), then clear (needs `duties_assessed`) → `customs_released`.

## 5. Files
New purposes `clearance_document` (customer, 10 MB pdf/png/jpeg) and `delivery_proof` (driver, 5 MB). Linked files cannot be deleted (`file_in_use`). Read access: the assigned office reads case documents; the shipment's customer reads the proof (app check + `stored_files.linked_read` RLS policy).

## 6. RLS (D7-21)
Vehicles, drivers, trips: company only. Jobs/offers: platform, or the organisation holding an offer. Cases and children: platform, assigned office, the customer (user or org). `shipments` gains `module_parties` (the org holding a job offer or assigned case may read/advance its shipment); **DB-level exposure of the price columns of those shipments to those orgs is accepted: no API of these modules returns prices.** Writes of jobs/offers are platform-only.

## 7. Permissions (D7-02)
Staff (protected): `transport.admin.read|offer|settings`, `clearance.admin.read|assign|licence`. Organisation: `transport.fleet.read|manage`, `transport.job.read|respond`, `transport.trip.assign`, `driver.trip.read|respond|execute`, `clearance.case.read|review|clear`. `operations` reads/offers/assigns; `finance` reads; settings and licences are admin-only. The `admin` role also holds the organisation permissions (grant ceiling).

## 8. Flutter mapping
| Flutter | API |
|---|---|
| `TransportRepository.offer` | `POST /admin/transport/jobs/{id}/offer` |
| `companyRespond` | `POST /transport/jobs/{id}/accept|decline` |
| `assignDriver` | `POST /transport/jobs/{id}/assign {driver_id, vehicle_id}` |
| `driverRespond` | `POST /driver/trips/{id}/accept|reject` |
| `setAssignmentDeadline` / `assignmentDeadline` | `PUT|GET /admin/transport/settings` |
| `tasks`, `parties` | `GET /admin/transport/jobs`, `/transport/jobs`, `/transport/drivers|vehicles` |
| `acceptCounter`, `modifyPrice`, `declineCounter` | **not implemented** (O39–O43) |
| `TripRepository.trips / advance / deliver` | `GET /driver/trips`; `…/start`; `…/deliver {recipient_name, note?, proof_file_id?}` |
| `ClearanceRepository.cases / reviewDocument / assessDuties / markCleared` | `GET /broker/cases`; `…/documents/{id}/review {decision, reason}`; `…/duties {currency, lines[]}`; `…/clear` |

## 9. Error codes
`transport.*`, `clearance.*`, `shipments.stage_managed_by_module`, `clearance_not_assigned` — see `lang/en/api.php`.
