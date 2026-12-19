# 15. Flutter API handoff

Status: **generated from the code on 2026-12-20** (branch `feature/step-10-hardening`, on top of Step 09). Everything in the endpoint reference comes from the router, the controller source and real responses recorded while the test suite ran; nothing was copied from `docs/04` or from the Flutter report. Where the code and an older document disagree, **the code wins** and the difference is listed in section 9.

Legend: **[C]** confirmed by Dina in an earlier step · **[P]** proposed default, not a business ruling · **OPEN** undecided. Flutter code and the Node `server/` were not touched.

Regenerate the endpoint tables and the Postman collection at any time (read-only; needs a booted app, no data):

```
php tools/api-handoff.php > endpoints.md
php tools/api-handoff.php --postman > docs/postman/portak-api-v1.postman_collection.json
```

## 1. Base URL, headers, conventions

| Item | Value |
|---|---|
| Base URL (local) | `http://127.0.0.1:8000/api/v1` (iOS simulator, desktop, web) · `http://10.0.2.2:8000/api/v1` (Android emulator) |
| Base URL (production) | OPEN (not decided; no deployment exists yet) |
| Format | JSON in, JSON out. Always send `Accept: application/json`. File upload is `multipart/form-data` (section 8). |
| Versioning | Path prefix `/api/v1`. |

| Header | Direction | Rule |
|---|---|---|
| `Authorization: Bearer <token>` | request | Required on every route except those in the "Public" table. The token is bound to **one audience** (section 3); using it on another audience's route gives `403`. |
| `Accept-Language: ar` or `en` | request | Picks the language of `message`, notification texts and bilingual fields' default. Anything else falls back to `en`. The server echoes `Content-Language`. Bilingual data (service names, form labels) always carries both `{en, ar}`. |
| `Idempotency-Key` | request | **Required only** on `POST /customer/wallet/deduction-requests/{id}/approve`. 8–60 characters of `A-Za-z0-9._:-`. Generate one UUID per user intent and **reuse it on retry**; a replay returns the first result with `replayed: true`. Missing/bad key: `422 idempotency_key_required`. |
| `X-Request-Id` | request (optional) / response | If you send 8–64 characters of `A-Za-z0-9-_` the server keeps it, otherwise it generates a UUID. Always echoed in the response; quote it when reporting a bug. |
| `X-RateLimit-Limit` / `X-RateLimit-Remaining`, `Retry-After` | response | Standard throttle headers. Default limit is 60 requests/minute per user (per IP when signed out). |

Dates are ISO-8601 UTC strings (`2026-12-18T21:32:49+00:00`); show them in Africa/Khartoum or the device zone. **Money is an integer in minor units plus a 3-letter currency** (`amount_minor`, `currency`); the only live currency is `SDG` [P]. IDs are integers for users/organisations/memberships and UUID strings for domain records (requests, quotes, shipments, charges, files...). Never parse an ID.

## 2. Response envelope and errors

Success:

```json
{ "success": true, "message": "Request completed successfully.", "data": { }, "meta": { } }
```

`data` is an object or a list; `meta` appears only on cursor-paged lists (`meta.limit`, `meta.next_before_id`; pass `before_id` to get the next page). `message` is localised and for display only: **branch on HTTP status and `code`, never on `message`.**

Error (all statuses):

```json
{ "success": false, "message": "Localised text", "code": "machine_code", "errors": { "field": ["..."] } }
```

`errors` is present only on `422` validation failures.

| Status | Meaning in this API | What the app should do |
|---|---|---|
| 401 | Missing, expired or revoked token (`code` e.g. `unauthenticated`) | Clear the session, go to sign-in. |
| 402 | `insufficient_funds`: wallet balance too low to approve a deduction | Show top-up guidance; do not retry. |
| 403 | Wrong audience, missing permission, or second factor not verified (staff) | Hide/disable the feature; do not retry. |
| 404 | Not found **or not visible to you** (the API never reveals other tenants' records) | Treat as missing. |
| 409 | State conflict: action not allowed in the current status, duplicate, stale version | Reload the record and re-evaluate. |
| 410 | `auth_challenge_expired` | Restart sign-in. |
| 422 | Validation failed (`errors`) or a rule such as `idempotency_key_required` | Show field errors. |
| 423 | `wallet_frozen` | Show the frozen state. |
| 429 | Throttled (`Retry-After`) | Back off; show a wait message. |
| 503 | `/health/ready` only, when the database is unreachable | Not used by apps. |

The full list of `code` values, grouped by status, is in section 10.

## 3. Authentication and session

There is no registration: an account exists only if staff created it (or the demo seeder in section 11 did). One person can hold several roles, but **each token is issued for one audience**:

| `audience` | App | Roles that may sign in |
|---|---|---|
| `customer_app` | Portak (customer) | `customer` |
| `driver_app` | Portak Drivers | `driver` |
| `broker_app` | Portak Broker | `customs_broker`, `customs_staff` |
| `transport_portal` | Transport company portal | `transport_owner`, `transport_dispatcher`, `transport_accountant` |
| `china_partner_portal` | China Partner portal | `china_partner_admin`, `china_partner_staff` |
| `staff_dashboard` | Admin dashboard | `super_admin`, `admin`, `finance`, `operations`, `support`, `warehouse_manager` |
| `storage_partner_portal` | **not issuable** (Storage Partner portal is not built) | — |

Sign-in is two calls:

1. `POST /auth/otp/request` with `{ "phone": "+249912345678", "audience": "customer_app" }` (or `email` instead of `phone`; exactly one). Always answers `200` with `data: null`, whether or not the account exists (no account enumeration).
2. `POST /auth/otp/verify` with `{ phone|email, code: "123456", audience, device_name }`. Success returns `data.status = "authenticated"`, `token`, `token_type: "Bearer"`, `expires_at`, `abilities` and `user`. A wrong/unknown code is a generic failure.

Code rules: 6 digits, valid 300 s, 5 attempts per code, 60 s between resends. Request throttles per minute: 10 per IP and 3 per phone; verify: 30 per IP and 10 per phone.

**Staff only (second factor).** For `staff_dashboard` the first step returns `data.status = "second_factor_required"` with an `auth_challenge` (`id`, `expires_at`, `method`) and **no token**. Then `POST /auth/second-factor/verify` `{ auth_challenge_id, proof }` returns the token (`POST /auth/second-factor/resend` to resend, 30 s cooldown, 3 resends, 300 s challenge). Staff routes marked "second factor verified" reject a token that skipped this step with `403`. Locally the step can be disabled (section 11).

Token lifetime is 43 200 minutes (30 days) [P]; **there is no refresh endpoint**: on `401`, sign in again (OPEN: refresh/secure storage, report section 3 item 7). `POST /auth/logout` revokes the current token; `GET/DELETE /auth/devices` lists/revokes the person's tokens ("devices").

`GET /auth/context` is the call to make right after sign-in: it returns `audience`, `acting_organization`, `available_organizations` (with roles) and the flat `permissions` list. Use `permissions` to show/hide features; the server still enforces them. A user with memberships in several organisations selects one with `PUT /auth/acting-organization { organization_id }` (`DELETE` clears it); organisation-scoped routes (transport, broker, China) act inside the acting organisation.

## 4. Pagination and filters

Lists accept `limit` (1–100, default 20–50 depending on the list) and, where noted, `status`. Cursor lists (wallet ledger, audit logs) use `before_id` and return `meta.next_before_id`. Notifications use `per_page`.

## 5. Status vocabularies (from the database constraints)

| Object | Statuses |
|---|---|
| Shipment request | `draft, submitted, in_review, awaiting_customer, quoted, accepted, rejected, expired, cancelled` |
| Quote | `draft, issued, accepted, rejected, expired, superseded, withdrawn` (customers only ever see issued onward) |
| Shipment | `accepted, procurement, international_transit, arrived, in_clearance, customs_hold, customs_released, in_warehouse, transport_assigned, inland_in_transit, delivered, closed, cancelled` |
| Form submission | `draft, submitted` |
| Charge | `proposed, approved, paid, void` |
| Wallet deduction request | `pending, rejected, expired, cancelled, executed` |
| Trip (driver) | `pending_driver_response, driver_accepted, driver_rejected, in_transit, delivered, cancelled` |
| Transport job | `pending_offer, offered, awaiting_driver_assignment, awaiting_driver_response, driver_confirmed, in_transit, delivered, reassignment_required, cancelled` |
| Clearance case | `awaiting_assignment, awaiting_documents, in_review, awaiting_customer, docs_accepted, duties_assessed, cleared, cancelled` (hold/resume is an overlay) |
| Bill of lading | `uploaded, under_review, verified, rejected, superseded` |
| China sourcing job (partner view) | `offered, accepted, quoted, declined, withdrawn, closed` |
| Settlement | `draft, submitted, approved, paid` |
| Refund request | `pending, approved, rejected` |

Import paths (`entry_path`): `already_purchased`, `new_importer`, `already_shipped`. Clearance document kinds: `commercial_invoice, packing_list, bill_of_lading, certificate_of_origin, import_licence, other`. Notification types include `bl_verified, bl_rejected, shipment_departed, shipment_eta_changed, shipment_arrived, sourcing_assigned, sourcing_clarification_asked` plus quote, charge, wallet, transport and clearance ones; render by `type`, the text is already localised. Every type is `in_app` only: **no push notifications exist yet** (poll `GET /notifications/unread-count`).

## 6. Main flows by app

**Customer (`customer_app`)**

1. `GET /customer/import-paths` then `GET /customer/services?path=…` → pick services; `GET /customer/services/{service}/form` returns the dynamic form (`sections[].fields[]` with `key, type, label{en,ar}, required, validation, options, file_requirement`, plus `conditions[]` that show/hide fields; the server re-validates everything).
2. `POST /customer/shipment-requests {entry_path}` → draft. Fill forms with `POST /customer/services/{service}/submissions` (draft) / `PUT /customer/submissions/{id}`, attach them with `PUT /customer/shipment-requests/{id}/forms`, choose services with `PUT …/services` (Path 1 does not take a service list), then `POST …/submit`.
3. Staff review and issue a quote: `GET …/quotes`, `GET /customer/quotes/{id}`, then `accept` (creates the shipment) or `reject`. The quote shows lines with their `source` and a validity date.
4. Follow the shipment: `GET /customer/shipments`, `…/{id}`, `…/{id}/tracking` (B/L number, ETA, events), `…/{id}/clearance` and upload documents (`POST …/clearance/documents {kind, file_id}` after `POST /files`). Path 3 customers read the B/L review result at `GET …/shipment-requests/{id}/bill-of-lading`.
5. Charges: `GET /customer/charges`, `POST …/charges/{id}/approve` (proposed → approved).
6. **Paying from the wallet needs an OTP approval** (nothing moves without it): `POST …/charges/{id}/pay` (`201`) does **not** debit; it creates (or reuses the still-valid) pending **deduction request**. Then read it with `GET …/wallet/deduction-requests/{id}` (this carries `payload_hash`) → `POST …/{id}/otp` (`202`, sends the code; 5 per minute) → `POST …/{id}/approve` with header `Idempotency-Key` and body `{ "auth": {"method":"otp","code":"123456"}, "payload_hash":"<from the read>" }`. The hash binds the approval to the exact amount/currency/subject shown to the user; if anything changed the call fails with `409`. Response: `request`, `charge`, `balance_minor`, `replayed`. A request expires after its `expires_at` (10 minutes [C]); reject with `POST …/{id}/reject`.

**Driver (`driver_app`)**: `GET /driver/trips` → `accept`/`reject` → `start` → `deliver {recipient_name, note?, proof_file_id?}`. A driver sees only trips assigned to them.

**Transport portal (`transport_portal`)**: `GET /transport/jobs` and respond (accept / assign driver); see the table below for the exact paths.

**Broker (`broker_app`)**: `GET /broker/cases` → review documents (`accept|reject` with reason) → `duties {currency, lines[]}` → `clear`; `hold {reason}` / `resume` at any time. `GET /broker/cases/{id}/tracking` gives the office read of the B/L and events.

**China partner (`china_partner_portal`)**: `GET /china/jobs` (spec snapshot; **never** the customer's identity) → `advance` (accept) or `decline {reason}` → `clarifications {message}` → `quotations {currency, valid_until, items[]…}`. Quotations are sealed and versioned; the partner never sees what the customer is charged.

**Admin (`staff_dashboard`)**: users, organisations, memberships, roles, services and form versions (draft → publish), request review and quotes, B/L review, sourcing assignment/adoption, finance (deposits, refunds, charges, settlements; maker-checker: the approver must differ from the creator), audit logs. Every route lists its permission in the table.

## 7. Idempotency, retries and concurrency

Only the wallet approval needs an `Idempotency-Key`. Other state-changing calls are protected server-side by state checks: repeating `submit`, `accept`, `start` after success returns `409` with a code, not a duplicate effect. Retry GETs freely; retry POSTs only if you got no response, and treat a `409` as "reload".

## 8. Files

`POST /files` (multipart: `purpose` string, `file`) returns `data.id` (UUID). The `purpose` decides who may read it, the allowed types and the size limit; an unsupported purpose/type/size gives `422` (`file_purpose_not_allowed`, `file_too_large`, `file_upload_failed`). Attach by sending the `id` (`file_id`, `proof_file_id`, or inside a submission's `files`). Reading: `GET /files/{id}` (metadata), `GET /files/{id}/download-url` (a short-lived signed `url` plus `expires_in`), or the signed `GET /files/{id}/download` link itself (no bearer needed, so do not log it). Files are visible only to the owner and to the parties the record is linked to.

## 9. Differences from `docs/api_readiness_report.md` (the Flutter-side report)

| Report says | The backend actually does |
|---|---|
| Code resend every 30 s | **60 s** for sign-in codes (30 s only for the staff second factor). |
| Currency OPEN | `SDG` [P]; amounts are `amount_minor` integers; `GET /reference/currencies` lists what is enabled. |
| `DeductionApproval.approvedByCustomer` | The server needs an **OTP**, the **`payload_hash`** of the request and an **`Idempotency-Key`**; `402` if funds are short. |
| `TrackingRepository.decideQuote`, `markPaid` | `POST /customer/quotes/{id}/accept|reject`; payment is `charges/{id}/approve`, then `…/pay` which opens a deduction request that the customer approves with OTP (section 6). |
| `TripRepository.advance` (one call) | Separate `accept`, `reject`, `start`, `deliver`. |
| `ClearanceRepository.assessDuties`, `markCleared` | `POST …/duties`, `POST …/clear`; plus `hold` / `resume`. |
| `PartnerJobsRepository.advance`, `decline` | `POST /china/jobs/{id}/advance|decline`, plus clarifications and sealed quotations. **Storage Partner jobs: not built.** |
| Transport: office counter-price, driver counter-price | Office offer/assign exist under `/admin/transport/…`; **driver counter-price is not built (O64)**. |
| Support messages, account documents, profile editing | **No endpoints** (support/profile/document download are not built). |
| Session token refresh OPEN | **No refresh**; 30-day token, sign in again on `401`. |
| Real status lists OPEN | Fixed lists in section 5. |
| File upload undecided | `POST /files` with `purpose` (section 8). |
| Wallet top-up from the app | **Not built**: deposits are recorded by staff (`/admin/finance/deposits`); cards/gateways are not built (O73). |
| `MockAuthRepository` demo code `123456` with `PORTAK_DEMO=true` | `PORTAK_DEMO` is a **Flutter** `--dart-define`; the backend has no such switch. Use `PORTAK_OTP_TEST_*` (section 11). |

## 10. Error codes (generated)

Collected from `ApiDomainException` / `AuthzException` call sites and from the codes observed in the test suite.

**401** — `unauthenticated`

**402** — `insufficient_funds`

**403** — `account_suspended`, `acting_organization_invalid`, `audience_mismatch`, `audience_not_available_yet`, `audience_not_eligible`, `file_forbidden`, `file_purpose_not_allowed`, `forbidden`, `maker_checker_violation`, `organization_context_required`, `permission_denied`, `permission_not_grantable`, `second_factor_not_configured`, `second_factor_required`, `self_membership_change`, `token_invalid_abilities`

**404** — `bl_not_found`, `case_not_found`, `charge_not_found`, `deduction_request_not_found`, `deposit_not_found`, `document_not_found`, `driver_not_found`, `fee_rule_not_found`, `file_not_found`, `form_not_available`, `form_not_found`, `job_not_found`, `licence_not_found`, `line_not_found`, `membership_not_found`, `not_found`, `notification_not_found`, `quotation_not_found`, `quote_not_found`, `refund_not_found`, `request_not_found`, `role_not_found`, `service_not_found`, `settlement_not_found`, `shipment_not_found`, `sourcing_not_found`, `submission_not_found`, `trip_not_found`, `user_not_found`, `vehicle_not_found`, `wallet_not_found`

**409** — `already_revoked`, `approval_already_used`, `approval_expired`, `assignment_deadline_passed`, `assignment_exists`, `bl_duplicate`, `bl_not_reviewable`, `bl_not_verified`, `bl_unchanged`, `case_not_accepting_documents`, `case_not_assignable`, `case_not_in_review`, `case_not_open`, `charge_already_paid`, `charge_not_approved`, `charge_not_paid`, `charge_not_proposed`, `charges_outstanding`, `clearance_not_assigned`, `company_already_tried`, `currency_unavailable`, `deposit_reference_exists`, `document_not_pending`, `documents_not_accepted`, `driver_exists`, `duties_already_paid`, `duties_not_assessed`, `entry_path_not_available`, `fee_rule_overlap`, `file_in_use`, `form_definition_exists`, `form_draft_exists`, `form_version_immutable`, `form_version_outdated`, `invalid_status_transition`, `job_not_accepted`, `job_not_actionable`, `job_not_assignable`, `job_not_offerable`, `last_organization_owner`, `last_super_admin`, `licence_exists`, `licence_expired`, `membership_exists`, `membership_not_active`, `no_active_assignment`, `no_adoption`, `no_pending_offer`, `offer_not_pending`, `organization_unavailable`, `payload_changed`, `quotation_adopted`, `quotation_outdated`, `quote_expired`, `quote_incomplete`, `quote_not_editable`, `quote_not_issued`, `request_already_decided`, `request_incomplete`, `request_not_cancellable`, `request_not_editable`, `request_not_reviewable`, `service_active`, `service_exists`, `service_not_ready`, `settlement_state_invalid`, `shipment_closed`, `shipment_not_ready_for_transport`, `sourcing_line_missing`, `sourcing_not_applicable`, `sourcing_quote_expired`, `sourcing_quote_missing`, `stage_managed_by_module`, `stage_not_applicable`, `stage_requires_module`, `submission_locked`, `submission_not_editable`, `tracking_not_applicable`, `trip_already_settled`, `trip_not_awaiting_response`, `trip_not_deliverable`, `trip_not_startable`, `user_exists`, `vehicle_exists`

**410** — `auth_challenge_expired`

**422** — `acting_organization_not_applicable`, `amount_invalid`, `bl_invalid`, `company_not_eligible`, `currency_unavailable`, `document_file_invalid`, `driver_licence_expired`, `driver_not_a_member`, `driver_or_vehicle_not_available`, `file_infected`, `file_purpose_unknown`, `file_too_large`, `file_type_not_allowed`, `file_upload_failed`, `form_wrong_service`, `idempotency_key_required`, `method_unavailable`, `not_a_customs_office`, `not_a_transport_company`, `office_not_eligible`, `otp_expired`, `otp_invalid`, `partner_not_eligible`, `proof_file_invalid`, `quotation_invalid`, `quote_out_of_scope`, `reauth_failed`, `reauth_unavailable`, `refund_exceeds_paid`, `role_organization_mismatch`, `second_factor_invalid`, `service_not_selectable`, `settlement_empty`, `tracking_eta_required`, `tracking_time_invalid`, `trip_not_settleable`, `validation_failed`

**423** — `wallet_frozen`

**429** — `resend_limit_reached`, `resend_too_soon`, `too_many_attempts`, `too_many_requests`

**503** — `service_unavailable`


## 11. Running the backend locally for Flutter

`PORTAK_DEMO=false` is a **Flutter** `--dart-define`; the backend has no demo switch. Against this backend run Flutter without `PORTAK_DEMO` (or with `false`) and give the repositories a `Dio` whose `baseUrl` is the one in section 1.

Windows PowerShell, from `backend/` (PostgreSQL 16 running; `.env` created from `.env.example` with your `DB_*` values and `APP_ENV=local`):

```powershell
composer install
php artisan key:generate
php artisan migrate
php artisan portak:sync-roles

# Option A: one real Super Admin only
php artisan portak:bootstrap-super-admin +249911111111 --name="Dina Admin"

# Option B (LOCAL ONLY): demo accounts for every app + live catalogue + fee rules + funded wallet
php artisan portak:local:seed-demo

php artisan serve --host=0.0.0.0 --port=8000
```

Add to `.env` (these are honoured **only** when `APP_ENV` is `local` or `testing`; the code is ignored in any other environment):

```
PORTAK_OTP_TEST_PHONES=+249999000001,+249999000002,+249999000003,+249999000004,+249999000011,+249999000012,+249999000021,+249999000022,+249999000031,+249999000041
PORTAK_OTP_TEST_CODE=123456
PORTAK_STAFF_SECOND_FACTOR=disabled
```

Then `php artisan config:clear`. Any phone in `PORTAK_OTP_TEST_PHONES` signs in with code `123456`; `PORTAK_STAFF_SECOND_FACTOR=disabled` skips the staff second factor locally (the token then carries ability `second_factor:bypassed`). A phone that is not listed gets no usable code (the sender is `null`), so add your own number to the list if you create a real account in Option A.

Demo accounts created by `portak:local:seed-demo` (idempotent; refuses to run outside `local`/`testing`):

| Phone | Role | Sign in with `audience` |
|---|---|---|
| +249999000001 | Super Admin | `staff_dashboard` |
| +249999000002 | Admin | `staff_dashboard` |
| +249999000003 | Finance | `staff_dashboard` |
| +249999000004 | Operations | `staff_dashboard` |
| +249999000011 | Customer (wallet funded with 50 000.00 SDG) | `customer_app` |
| +249999000012 | Customer Two | `customer_app` |
| +249999000021 | Transport company owner (Demo Transport Co) | `transport_portal` |
| +249999000022 | Driver (Demo Transport Co) | `driver_app` |
| +249999000031 | Customs broker (Demo Customs Office) | `broker_app` |
| +249999000041 | China partner admin (Demo China Partner Co) | `china_partner_portal` |

The seeder also activates the import services with published forms and creates one demo fee rule per fulfilment service so a customer can reach a quote. Staff still do the review/quote/adopt steps through the admin routes, exactly as in production. The local database role may be the owner; Row-Level Security is enforced only for the restricted runtime role (`database/provisioning/postgres-roles.sql`), so test with that role before trusting a permission result.

Smoke test (verified against a local server during Step 10):

```
POST /api/v1/auth/otp/request   {"phone":"+249999000011","audience":"customer_app"}      -> 200
POST /api/v1/auth/otp/verify    {"phone":"+249999000011","code":"123456","audience":"customer_app","device_name":"flutter-dev"} -> token
GET  /api/v1/customer/wallet    Authorization: Bearer <token>   -> accounts[0].balance_minor = 5000000
```

## 12. Endpoint reference (generated)

`Body / query rules` are the validation rules in the controller or request class; `OK` is the success status. Rows with `—` take no body. Under every table, the **Response `data` shapes** are the real shapes recorded from the test suite (types, not values; `[…]` is a list, `null` means the field was null in the sample).


### Public (no token)

| Method | Path | Permission | Body / query rules (from code) | OK | Notes |
|---|---|---|---|---|---|
| POST | `/api/v1/auth/otp/request` | — | `phone` required_without:email\|nullable\|string\|regex:/^\+[1-9]\d{7,14}$/\|prohibits:email<br>`email` required_without:phone\|nullable\|string\|max:254\|email:rfc\|prohibits:phone<br>`audience` required\|in:customer_app,driver_app,broker_app,transport_portal,china_partner_portal,storage_partner_portal,staff_dashboard | 200 | throttle api auth-otp-request |
| POST | `/api/v1/auth/otp/verify` | — | `phone` required_without:email\|nullable\|string\|regex:/^\+[1-9]\d{7,14}$/\|prohibits:email<br>`email` required_without:phone\|nullable\|string\|max:254\|email:rfc\|prohibits:phone<br>`code` required\|string\|digits:6<br>`audience` required\|in:customer_app,driver_app,broker_app,transport_portal,china_partner_portal,storage_partner_portal,staff_dashboard<br>`device_name` required\|string\|min:1\|max:100 | 200 | throttle api auth-otp-verify |
| POST | `/api/v1/auth/second-factor/resend` | — | `auth_challenge_id` required\|string\|size:43 | 200 | throttle api auth-second-factor |
| POST | `/api/v1/auth/second-factor/verify` | — | `auth_challenge_id` required\|string\|size:43<br>`proof` required\|string\|min:1\|max:512 | 200 | throttle api auth-second-factor |
| GET | `/api/v1/files/{file}/download` | — | — | 200 | throttle api 60,1 |
| GET | `/api/v1/health` | — | — | 200 | throttle api |
| GET | `/api/v1/health/ready` | — | — | 200 | throttle api |
| GET | `/api/v1/reference/countries` | — | — | 200 | throttle api |
| GET | `/api/v1/reference/currencies` | — | — | 200 | throttle api |

<details><summary>Response <code>data</code> shapes</summary>

```
POST /api/v1/auth/otp/request
  data: null
POST /api/v1/auth/otp/verify
  data: {status: string, auth_challenge: {id: string, expires_at: string, method: string, payload: {hint: string}}, token: string, token_type: string, expires_at: string, abilities: [string], user: {id: int, name: string, phone: string, locale: string}}
POST /api/v1/auth/second-factor/resend
  data: {auth_challenge: {id: string, expires_at: string, method: string, payload: {hint: string}}}
POST /api/v1/auth/second-factor/verify
  data: {status: string, token: string, token_type: string, expires_at: string, abilities: [string], user: {id: int, name: string, phone: string, locale: null}}
GET /api/v1/health
  data: {status: string, service: string, version: string, timestamp: string}
GET /api/v1/health/ready
  data: {status: string, service: string, version: string, timestamp: string, checks: {database: {status: string}, database_role: {status: string}}}
GET /api/v1/reference/countries
  data: [{code: string, name_en: string, name_ar: string, calling_code: string}]
GET /api/v1/reference/currencies
  data: [{code: string, name_en: string, name_ar: string, minor_unit_digits: int}]
```

</details>


### Any signed-in audience (session, files, notifications, org)

| Method | Path | Permission | Body / query rules (from code) | OK | Notes |
|---|---|---|---|---|---|
| DELETE | `/api/v1/auth/acting-organization` | — | — | 200 | throttle api |
| PUT | `/api/v1/auth/acting-organization` | — | `organization_id` required\|integer\|min:1 | 200 | throttle api |
| GET | `/api/v1/auth/context` | — | — | 200 | throttle api |
| GET | `/api/v1/auth/devices` | — | — | 200 | throttle api |
| DELETE | `/api/v1/auth/devices/{device}` | — | — | 200 | throttle api |
| POST | `/api/v1/auth/logout` | — | — | 200 | throttle api |
| GET | `/api/v1/auth/me` | — | — | 200 | throttle api |
| POST | `/api/v1/files` | — | `purpose` required\|string\|max:60<br>`file` required\|file | 201 | throttle api 30,1 |
| DELETE | `/api/v1/files/{file}` | — | — | 200 | throttle api |
| GET | `/api/v1/files/{file}` | — | — | 200 | throttle api |
| GET | `/api/v1/files/{file}/download-url` | — | — | 200 | throttle api |
| GET | `/api/v1/notifications` | — | `unread` sometimes\|boolean<br>`per_page` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| POST | `/api/v1/notifications/read-all` | — | — | 200 | throttle api |
| GET | `/api/v1/notifications/unread-count` | — | — | 200 | throttle api |
| POST | `/api/v1/notifications/{notification}/read` | — | — | 200 | throttle api |
| GET | `/api/v1/org/members` | `org.member.read` | — | 200 | throttle api |
| DELETE | `/api/v1/org/members/{membership}` | `org.member.manage` | — | 200 | throttle api |
| POST | `/api/v1/org/members/{membership}/reactivate` | `org.member.manage` | — | 200 | throttle api |
| PUT | `/api/v1/org/members/{membership}/role` | `org.member.manage` | `role_key` required\|string\|max:64 | 200 | throttle api |
| POST | `/api/v1/org/members/{membership}/suspend` | `org.member.manage` | — | 200 | throttle api |

<details><summary>Response <code>data</code> shapes</summary>

```
DELETE /api/v1/auth/acting-organization
  data: {audience: string, acting_organization: null, available_organizations: [{id: int, name: string, type: string, roles: [string]}], roles: [], permissions: []}
PUT /api/v1/auth/acting-organization
  data: {audience: string, acting_organization: {id: int, name: string, type: string}, available_organizations: [{id: int, name: string, type: string, roles: [string]}], roles: [string], permissions: [string]}
GET /api/v1/auth/context
  data: {audience: string, acting_organization: {id: int, name: string, type: string}, available_organizations: [{id: int, name: string, type: string, roles: [string]}], roles: [string], permissions: [string]}
GET /api/v1/auth/devices
  data: [{id: int, name: string, audience: string, second_factor: string, last_used_at: string, created_at: string, expires_at: string, current: bool}]
DELETE /api/v1/auth/devices/{device}
  data: null
POST /api/v1/auth/logout
  data: null
GET /api/v1/auth/me
  data: {user: {id: int, name: string, phone: string, locale: null}, audience: string, second_factor: string, acting_organization_id: null}
POST /api/v1/files
  data: {id: string, purpose: string, original_name: string, mime: string, size: int, sha256: string, organization_id: int, created_at: string}
DELETE /api/v1/files/{file}
  data: null
GET /api/v1/files/{file}
  data: {id: string, purpose: string, original_name: string, mime: string, size: int, sha256: string, organization_id: int, created_at: string}
GET /api/v1/files/{file}/download-url
  data: {url: string, expires_in: int}
GET /api/v1/notifications
  data: [{id: string, type: string, params: {name: string, ref: string, tracking_number: string, job_id: string, reference: string, quote_id: string}, title: string, body: string, organization_id: int, read_at: null, created_at: string}]  meta: {page: int, per_page: int, total: int}
POST /api/v1/notifications/read-all
  data: {updated: int}
GET /api/v1/notifications/unread-count
  data: {unread: int}
POST /api/v1/notifications/{notification}/read
  data: {id: string, type: string, params: {name: string, ref: string}, title: string, body: string, organization_id: null, read_at: string, created_at: string}
GET /api/v1/org/members
  data: [{id: int, user_id: int, name: string, phone: string, role: string, status: string, created_at: string}]  meta: {page: int, per_page: int, total: int}
DELETE /api/v1/org/members/{membership}
  data: {id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: null, revoked_at: string, created_at: string}
POST /api/v1/org/members/{membership}/reactivate
  data: {id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: null, revoked_at: null, created_at: string}
PUT /api/v1/org/members/{membership}/role
  data: {id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: int, revoked_at: null, created_at: string}
POST /api/v1/org/members/{membership}/suspend
  data: {id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: null, revoked_at: null, created_at: string}
```

</details>


### Customer app (`customer_app`)

| Method | Path | Permission | Body / query rules (from code) | OK | Notes |
|---|---|---|---|---|---|
| GET | `/api/v1/customer/charges` | — | `shipment_id` sometimes\|uuid | 200 | throttle api |
| POST | `/api/v1/customer/charges/{id}/approve` | — | — | 200 | throttle api |
| POST | `/api/v1/customer/charges/{id}/pay` | — | — | 201 | throttle api |
| GET | `/api/v1/customer/import-paths` | — | `country` sometimes\|string\|size:2 | 200 | throttle api |
| GET | `/api/v1/customer/quotes/{id}` | — | — | 200 | throttle api |
| POST | `/api/v1/customer/quotes/{id}/accept` | — | — | 200 | throttle api |
| POST | `/api/v1/customer/quotes/{id}/reject` | — | `reason` sometimes\|nullable\|string\|max:500 | 200 | throttle api |
| GET | `/api/v1/customer/services` | — | `country` sometimes\|string\|size:2<br>`path` sometimes\|string\|in:new_importer,already_shipped,already_purchased | 200 | throttle api |
| GET | `/api/v1/customer/services/{service}/form` | — | `country` sometimes\|string\|size:2 | 200 | throttle api |
| POST | `/api/v1/customer/services/{service}/submissions` | — | `form_version` required\|integer\|min:1<br>`answers` sometimes\|object (field key => value)<br>`files` sometimes\|array<br>`draft` sometimes\|boolean | 201 | throttle api |
| GET | `/api/v1/customer/shipment-requests` | — | `status` sometimes\|string\|max:20<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| POST | `/api/v1/customer/shipment-requests` | — | `entry_path` required\|string\|in:new_importer,already_shipped,already_purchased | 201 | throttle api |
| GET | `/api/v1/customer/shipment-requests/{id}` | — | — | 200 | throttle api |
| GET | `/api/v1/customer/shipment-requests/{id}/bill-of-lading` | — | — | 200 | throttle api |
| POST | `/api/v1/customer/shipment-requests/{id}/cancel` | — | `reason` sometimes\|nullable\|string\|max:200 | 200 | throttle api |
| PUT | `/api/v1/customer/shipment-requests/{id}/forms` | — | `submission_id` required\|uuid<br>`service` sometimes\|nullable\|string\|regex:/^[a-z][a-z0-9_]{1,59}$/ | 200 | throttle api |
| GET | `/api/v1/customer/shipment-requests/{id}/quotes` | — | — | 200 | throttle api |
| PUT | `/api/v1/customer/shipment-requests/{id}/services` | — | `services` required\|array\|max:20<br>`services.*` string\|regex:/^[a-z][a-z0-9_]{1,59}$/ | 200 | throttle api |
| POST | `/api/v1/customer/shipment-requests/{id}/submit` | — | — | 200 | throttle api |
| GET | `/api/v1/customer/shipments` | — | `status` sometimes\|string\|max:24<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/customer/shipments/{id}` | — | — | 200 | throttle api |
| GET | `/api/v1/customer/shipments/{id}/clearance` | — | — | 200 | throttle api |
| POST | `/api/v1/customer/shipments/{id}/clearance/documents` | — | `kind` required\|string\|in:commercial_invoice,packing_list,bill_of_lading,certificate_of_origin,import_licence,other<br>`file_id` required\|uuid | 201 | throttle api |
| GET | `/api/v1/customer/shipments/{id}/tracking` | — | — | 200 | throttle api |
| GET | `/api/v1/customer/submissions` | — | `status` sometimes\|in:draft,submitted<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| DELETE | `/api/v1/customer/submissions/{submission}` | — | — | 200 | throttle api |
| GET | `/api/v1/customer/submissions/{submission}` | — | — | 200 | throttle api |
| PUT | `/api/v1/customer/submissions/{submission}` | — | `form_version` sometimes\|integer\|min:1<br>`answers` sometimes\|object<br>`files` sometimes\|array<br>`draft` sometimes\|boolean | 200 | throttle api |
| POST | `/api/v1/customer/submissions/{submission}/submit` | — | — | 200 | throttle api |
| GET | `/api/v1/customer/wallet` | — | — | 200 | throttle api |
| GET | `/api/v1/customer/wallet/deduction-requests` | — | `status` sometimes\|string\|in:pending,rejected,expired,cancelled,executed | 200 | throttle api |
| GET | `/api/v1/customer/wallet/deduction-requests/{id}` | — | — | 200 | throttle api |
| POST | `/api/v1/customer/wallet/deduction-requests/{id}/approve` | — | `auth` required\|array<br>`auth.method` required\|in:otp<br>`auth.code` required\|string\|max:12<br>`payload_hash` required\|string\|size:64 | 200 | `Idempotency-Key` required; throttle api 10,1 |
| POST | `/api/v1/customer/wallet/deduction-requests/{id}/otp` | — | — | 202 | throttle api 5,1 |
| POST | `/api/v1/customer/wallet/deduction-requests/{id}/reject` | — | — | 200 | throttle api |
| GET | `/api/v1/customer/wallet/ledger` | — | `currency` sometimes\|string\|size:3<br>`limit` sometimes\|integer\|min:1\|max:100<br>`before_id` sometimes\|integer\|min:1 | 200 | throttle api |

<details><summary>Response <code>data</code> shapes</summary>

```
GET /api/v1/customer/charges
  data: {charges: [{id: string, shipment_id: string, service: string, source: string, description: {en: string, ar: string}, amount_minor: int, currency: string, status: string, refunded_minor: int, approved_at: string, paid_at: string, tracking_number: string, payable_by_me: bool}]}
POST /api/v1/customer/charges/{id}/approve
  data: {id: string, shipment_id: string, service: string, source: string, description: {en: string, ar: string}, amount_minor: int, currency: string, status: string, refunded_minor: int, approved_at: string, paid_at: null}
POST /api/v1/customer/charges/{id}/pay
  data: {id: string, status: string, purpose: string, subject_type: string, subject_id: string, amount_minor: int, currency: string, payload_hash: string, expires_at: string, created_at: string}
GET /api/v1/customer/import-paths
  data: [{path: string, request_type: {key: string, kind: string, country: string, name: {en: string, ar: string}, description: null, form_version: int}, services: [{key: string, kind: string, country: string, name: {…}, description: null, form_version: int, mode: string}]}]
GET /api/v1/customer/quotes/{id}
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {en: string, ar: string}, amount_minor: int}], issued_at: string, valid_until: string, decision: null}
POST /api/v1/customer/quotes/{id}/accept
  data: {quote: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {…}, amount_minor: int}], issued_at: string, valid_until: string, decision: {decision: string, reason: null, at: string}}, shipment: {id: string, tracking_number: string, status: string}}
POST /api/v1/customer/quotes/{id}/reject
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {en: string, ar: string}, amount_minor: int}], issued_at: string, valid_until: string, decision: {decision: string, reason: string, at: string}}
GET /api/v1/customer/services
  data: [{key: string, kind: string, country: string, name: {en: string, ar: string}, description: null, form_version: int, mode: string}]
GET /api/v1/customer/services/{service}/form
  data: {service: {key: string, name: {en: string, ar: string}}, form: {definition: string, version: int, status: string, checksum: string, sections: [{key: string, title: {…}, fields: [array]}], conditions: [{target: string, effect: string, expression: {…}}]}}
POST /api/v1/customer/services/{service}/submissions
  data: {id: string, service: string, status: string, form: {definition: string, version: int, checksum: string}, locale: string, answers: {name: string, kind: string, detail: string, tax_id: string, note: string, product_name: string, product_description: string, quantity: int, delivery_city: string, goods_description: string, bl_number: string, port_of_loading: string, port_of_discharge: string, expected_arrival: string}, files: [], revision: int, subject: null, submitted_at: string, created_at: string}
GET /api/v1/customer/shipment-requests
  data: []
POST /api/v1/customer/shipment-requests
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [], forms: [], missing: [string], staff_message: null, closing_reason: null, quote: null, shipment: null, submitted_at: null, created_at: string}
GET /api/v1/customer/shipment-requests/{id}
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [{role: string, service: string, submission_id: string, status: string}], missing: [], staff_message: string, closing_reason: null, quote: {id: string, status: string, total_minor: int, currency: string}, shipment: null, submitted_at: string, created_at: string}
GET /api/v1/customer/shipment-requests/{id}/bill-of-lading
  data: [{id: string, request_id: string, version: int, status: string, file_id: string, bl_number: string, carrier: null, vessel: null, voyage: null, port_of_loading: string, port_of_discharge: string, etd: null, eta: string, consignee: null, goods_description: string, rejection_reason: string, containers: [], reviewed_at: string, created_at: string}]
POST /api/v1/customer/shipment-requests/{id}/cancel
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [{role: string, service: string, submission_id: string, status: string}], missing: [], staff_message: null, closing_reason: string, quote: {id: string, status: string, total_minor: int, currency: string}, shipment: null, submitted_at: string, created_at: string}
PUT /api/v1/customer/shipment-requests/{id}/forms
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [{role: string, service: string, submission_id: string, status: string}], missing: [string], staff_message: string, closing_reason: null, quote: {id: string, status: string, total_minor: int, currency: string}, shipment: null, submitted_at: string, created_at: string}
GET /api/v1/customer/shipment-requests/{id}/quotes
  data: [{id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {…}, amount_minor: int}], issued_at: string, valid_until: string, decision: null}]
PUT /api/v1/customer/shipment-requests/{id}/services
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [], missing: [string], staff_message: null, closing_reason: null, quote: null, shipment: null, submitted_at: null, created_at: string}
POST /api/v1/customer/shipment-requests/{id}/submit
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [{role: string, service: string, submission_id: string, status: string}], missing: [], staff_message: null, closing_reason: null, quote: {id: string, status: string, total_minor: int, currency: string}, shipment: null, submitted_at: string, created_at: string}
GET /api/v1/customer/shipments
  data: [{id: string, tracking_number: string, request_id: string, quote_id: string, status: string, entry_path: string, country: string, currency: string, total_minor: int, closing_reason: null, services: [{service: string, status: string}], charges: [{id: string, shipment_id: string, service: string, source: string, description: {…}, amount_minor: int, currency: string, status: string, refunded_minor: int, approved_at: null, paid_at: null}], history: [{from: null, to: string, reason: null, at: string}], next_stages: [string], created_at: string}]
GET /api/v1/customer/shipments/{id}
  data: {id: string, tracking_number: string, request_id: string, quote_id: string, status: string, entry_path: string, country: string, currency: string, total_minor: int, closing_reason: null, services: [{service: string, status: string}], charges: [{id: string, shipment_id: string, service: string, source: string, description: {en: string, ar: string}, amount_minor: int, currency: string, status: string, refunded_minor: int, approved_at: null, paid_at: null}], history: [{from: string, to: string, reason: string, at: string}], next_stages: [string], created_at: string}
GET /api/v1/customer/shipments/{id}/clearance
  data: {id: string, status: string, hold_reason: null, cleared_at: null, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: null, required_kinds: [string], documents: [], duties: null}
POST /api/v1/customer/shipments/{id}/clearance/documents
  data: {id: string, status: string, hold_reason: null, cleared_at: null, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: int, required_kinds: [string], documents: [{id: int, kind: string, file_id: string, status: string, reject_reason: null, reviewed_at: null}], duties: null}
GET /api/v1/customer/shipments/{id}/tracking
  data: {shipment_id: string, eta: string, bill_of_lading: {bl_number: string, carrier: string, vessel: string, voyage: string}, events: [{id: int, type: string, location: string, occurred_at: string, eta: string, note: null, source: string}]}
GET /api/v1/customer/submissions
  data: [{id: string, service: string, status: string, form: {definition: string, version: int, checksum: string}, locale: string, answers: {name: string, kind: string, note: string}, files: [], revision: int, subject: null, submitted_at: string, created_at: string}]
DELETE /api/v1/customer/submissions/{submission}
  data: {id: string}
PUT /api/v1/customer/submissions/{submission}
  data: {id: string, service: string, status: string, form: {definition: string, version: int, checksum: string}, locale: string, answers: {name: string, kind: string, note: string}, files: [], revision: int, subject: null, submitted_at: null, created_at: string}
POST /api/v1/customer/submissions/{submission}/submit
  data: {id: string, service: string, status: string, form: {definition: string, version: int, checksum: string}, locale: string, answers: {name: string, kind: string, note: string}, files: [], revision: int, subject: {type: string, id: string}, submitted_at: string, created_at: string}
GET /api/v1/customer/wallet
  data: {accounts: [{currency: string, balance_minor: int, status: string}]}
GET /api/v1/customer/wallet/deduction-requests/{id}
  data: {id: string, status: string, purpose: string, subject_type: string, subject_id: string, amount_minor: int, currency: string, payload_hash: string, expires_at: string, created_at: string}
POST /api/v1/customer/wallet/deduction-requests/{id}/approve
  data: {request: {id: string, status: string, purpose: string, subject_type: string, subject_id: string, amount_minor: int, currency: string, payload_hash: string, expires_at: string, created_at: string}, charge: {id: string, status: string, amount_minor: int, currency: string, paid_at: string}, balance_minor: int, replayed: bool}
POST /api/v1/customer/wallet/deduction-requests/{id}/otp
  data: {channel: string, sent_to: string, expires_at: string}
POST /api/v1/customer/wallet/deduction-requests/{id}/reject
  data: {id: string, status: string, purpose: string, subject_type: string, subject_id: string, amount_minor: int, currency: string, payload_hash: string, expires_at: string, created_at: string}
GET /api/v1/customer/wallet/ledger
  data: {currency: string, balance_minor: int, entries: [{id: int, direction: string, kind: string, amount_minor: int, currency: string, reference_type: string, reference_id: string, created_at: string}], next_before_id: null}
```

</details>


### Driver app (`driver_app`)

| Method | Path | Permission | Body / query rules (from code) | OK | Notes |
|---|---|---|---|---|---|
| GET | `/api/v1/driver/trips` | `driver.trip.read` | `status` sometimes\|string\|max:24 | 200 | throttle api |
| GET | `/api/v1/driver/trips/{id}` | `driver.trip.read` | — | 200 | throttle api |
| POST | `/api/v1/driver/trips/{id}/accept` | `driver.trip.respond` | — | 200 | throttle api |
| POST | `/api/v1/driver/trips/{id}/deliver` | `driver.trip.execute` | `recipient_name` required\|string\|min:2\|max:120<br>`note` sometimes\|nullable\|string\|max:500<br>`proof_file_id` sometimes\|nullable\|uuid | 200 | throttle api |
| POST | `/api/v1/driver/trips/{id}/reject` | `driver.trip.respond` | `reason` sometimes\|nullable\|string\|max:300 | 200 | throttle api |
| POST | `/api/v1/driver/trips/{id}/start` | `driver.trip.execute` | — | 200 | throttle api |

<details><summary>Response <code>data</code> shapes</summary>

```
GET /api/v1/driver/trips
  data: [{id: string, status: string, job_id: string, job_status: string, shipment: {id: string, tracking_number: string, status: string}, origin: null, destination: null, driver: {id: int, user_id: int}, vehicle: {id: int, plate_number: string, type: string}, started_at: null, delivered_at: null, delivery: null, responses: []}]
POST /api/v1/driver/trips/{id}/accept
  data: {id: string, status: string, job_id: string, job_status: string, shipment: {id: string, tracking_number: string, status: string}, origin: null, destination: null, driver: {id: int, user_id: int}, vehicle: {id: int, plate_number: string, type: string}, started_at: null, delivered_at: null, delivery: null, responses: [{response: string, reason: null, at: string}]}
POST /api/v1/driver/trips/{id}/deliver
  data: {id: string, status: string, job_id: string, job_status: string, shipment: {id: string, tracking_number: string, status: string}, origin: null, destination: null, driver: {id: int, user_id: int}, vehicle: {id: int, plate_number: string, type: string}, started_at: string, delivered_at: string, delivery: {recipient_name: string, note: string, proof_file_id: string, confirmed_at: string}, responses: [{response: string, reason: null, at: string}]}
POST /api/v1/driver/trips/{id}/reject
  data: {id: string, status: string, job_id: string, job_status: string, shipment: {id: string, tracking_number: string, status: string}, origin: null, destination: null, driver: {id: int, user_id: int}, vehicle: {id: int, plate_number: string, type: string}, started_at: null, delivered_at: null, delivery: null, responses: [{response: string, reason: string, at: string}]}
POST /api/v1/driver/trips/{id}/start
  data: {id: string, status: string, job_id: string, job_status: string, shipment: {id: string, tracking_number: string, status: string}, origin: null, destination: null, driver: {id: int, user_id: int}, vehicle: {id: int, plate_number: string, type: string}, started_at: string, delivered_at: null, delivery: null, responses: [{response: string, reason: null, at: string}]}
```

</details>


### Transport company portal (`transport_portal`)

| Method | Path | Permission | Body / query rules (from code) | OK | Notes |
|---|---|---|---|---|---|
| GET | `/api/v1/transport/drivers` | `transport.fleet.read` | — | 200 | throttle api |
| POST | `/api/v1/transport/drivers` | `transport.fleet.manage` | `user_id` required\|integer\|min:1<br>`licence_no` sometimes\|nullable\|string\|max:40<br>`licence_expiry` sometimes\|nullable\|date | 201 | throttle api |
| PUT | `/api/v1/transport/drivers/{id}` | `transport.fleet.manage` | `licence_no` sometimes\|nullable\|string\|max:40<br>`licence_expiry` sometimes\|nullable\|date<br>`status` sometimes\|in:active,inactive | 200 | throttle api |
| GET | `/api/v1/transport/jobs` | `transport.job.read` | `status` sometimes\|string\|max:28 | 200 | throttle api |
| GET | `/api/v1/transport/jobs/{id}` | `transport.job.read` | — | 200 | throttle api |
| POST | `/api/v1/transport/jobs/{id}/accept` | `transport.job.respond` | — | 200 | throttle api |
| POST | `/api/v1/transport/jobs/{id}/assign` | `transport.trip.assign` | `driver_id` required\|integer\|min:1<br>`vehicle_id` required\|integer\|min:1 | 201 | throttle api |
| POST | `/api/v1/transport/jobs/{id}/decline` | `transport.job.respond` | `reason` sometimes\|nullable\|string\|max:300 | 200 | throttle api |
| GET | `/api/v1/transport/settlements` | `settlements.read` | — | 200 | throttle api |
| GET | `/api/v1/transport/settlements/{id}` | `settlements.read` | — | 200 | throttle api |
| GET | `/api/v1/transport/trips` | `transport.job.read` | `status` sometimes\|string\|max:24 | 200 | throttle api |
| GET | `/api/v1/transport/vehicles` | `transport.fleet.read` | — | 200 | throttle api |
| POST | `/api/v1/transport/vehicles` | `transport.fleet.manage` | `plate_number` required\|string\|max:20<br>`type` required\|string\|max:30<br>`capacity_kg` sometimes\|nullable\|integer\|min:1\|max:1000000 | 201 | throttle api |
| PUT | `/api/v1/transport/vehicles/{id}` | `transport.fleet.manage` | `type` sometimes\|string\|max:30<br>`capacity_kg` sometimes\|nullable\|integer\|min:1\|max:1000000<br>`status` sometimes\|in:active,inactive | 200 | throttle api |

<details><summary>Response <code>data</code> shapes</summary>

```
GET /api/v1/transport/drivers
  data: [{id: int, user_id: int, name: string, licence_no: string, licence_expiry: string, status: string}]
POST /api/v1/transport/drivers
  data: {id: int, user_id: int, name: string, licence_no: string, licence_expiry: string, status: string}
GET /api/v1/transport/jobs
  data: []
GET /api/v1/transport/jobs/{id}
  data: {id: string, shipment_id: string, tracking_number: string, country: string, shipment_status: string, origin: null, destination: null, status: string, driver_assignment_deadline_at: null, reassignment_count: int, offer: {id: int, status: string, driver_assignment_deadline_at: null}, trips: []}
POST /api/v1/transport/jobs/{id}/accept
  data: {id: string, shipment_id: string, tracking_number: string, country: string, shipment_status: string, origin: null, destination: null, status: string, driver_assignment_deadline_at: string, reassignment_count: int, offer: {id: int, status: string, driver_assignment_deadline_at: string}, trips: []}
POST /api/v1/transport/jobs/{id}/assign
  data: {id: string, status: string, job_id: string, job_status: string, shipment: {id: string, tracking_number: string, status: string}, origin: null, destination: null, driver: {id: int, user_id: int}, vehicle: {id: int, plate_number: string, type: string}, started_at: null, delivered_at: null, delivery: null, responses: []}
POST /api/v1/transport/jobs/{id}/decline
  data: {id: string, shipment_id: string, tracking_number: string, country: string, shipment_status: string, origin: null, destination: null, status: string, driver_assignment_deadline_at: null, reassignment_count: int, offer: {id: int, status: string, driver_assignment_deadline_at: null}, trips: []}
GET /api/v1/transport/settlements
  data: {settlements: [{id: string, organization_id: int, currency: string, period_start: string, period_end: string, status: string, total_minor: int, payment_reference: string, rejected_reason: null, submitted_at: string, approved_at: string, paid_at: string, created_by: int, submitted_by: int, approved_by: int}]}
GET /api/v1/transport/settlements/{id}
  data: {id: string, organization_id: int, currency: string, period_start: string, period_end: string, status: string, total_minor: int, payment_reference: null, rejected_reason: null, submitted_at: string, approved_at: null, paid_at: null, created_by: int, submitted_by: int, approved_by: null, lines: [{id: int, trip_id: string, amount_minor: int, note: string}]}
POST /api/v1/transport/vehicles
  data: {id: int, plate_number: string, type: string, capacity_kg: int, status: string}
```

</details>


### Customs broker app (`broker_app`)

| Method | Path | Permission | Body / query rules (from code) | OK | Notes |
|---|---|---|---|---|---|
| GET | `/api/v1/broker/cases` | `clearance.case.read` | `status` sometimes\|string\|max:20<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/broker/cases/{id}` | `clearance.case.read` | — | 200 | throttle api |
| POST | `/api/v1/broker/cases/{id}/clear` | `clearance.case.clear` | — | 200 | throttle api |
| POST | `/api/v1/broker/cases/{id}/documents/{documentId}/review` | `clearance.case.review` | `decision` required\|in:accept,reject<br>`reason` required_if:decision,reject\|nullable\|string\|max:300 | 200 | throttle api |
| POST | `/api/v1/broker/cases/{id}/duties` | `clearance.case.clear` | `currency` required\|string\|size:3<br>`lines` required\|array\|min:1\|max:.$max<br>`lines.*.label` required\|string\|max:120<br>`lines.*.amount_minor` required\|integer\|min:0\|max:1000000000000 | 200 | throttle api |
| POST | `/api/v1/broker/cases/{id}/hold` | `clearance.case.clear` | `reason` required\|string\|min:3\|max:200 | 200 | throttle api |
| POST | `/api/v1/broker/cases/{id}/resume` | `clearance.case.clear` | — | 200 | throttle api |
| GET | `/api/v1/broker/cases/{id}/tracking` | `clearance.case.read` | — | 200 | throttle api |

<details><summary>Response <code>data</code> shapes</summary>

```
GET /api/v1/broker/cases/{id}
  data: {id: string, status: string, hold_reason: null, cleared_at: null, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: int, required_kinds: [string], documents: [{id: int, kind: string, file_id: string, status: string, reject_reason: null, reviewed_at: null}], duties: null, customer_id: int}
POST /api/v1/broker/cases/{id}/clear
  data: {id: string, status: string, hold_reason: null, cleared_at: string, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: int, required_kinds: [string], documents: [{id: int, kind: string, file_id: string, status: string, reject_reason: null, reviewed_at: string}], duties: {currency: string, total_minor: int, breakdown: [{label: string, amount_minor: int}], assessed_at: string}, customer_id: int}
POST /api/v1/broker/cases/{id}/documents/{documentId}/review
  data: {id: string, status: string, hold_reason: null, cleared_at: null, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: int, required_kinds: [string], documents: [{id: int, kind: string, file_id: string, status: string, reject_reason: null, reviewed_at: string}], duties: null, customer_id: int}
POST /api/v1/broker/cases/{id}/duties
  data: {id: string, status: string, hold_reason: null, cleared_at: null, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: int, required_kinds: [string], documents: [{id: int, kind: string, file_id: string, status: string, reject_reason: null, reviewed_at: string}], duties: {currency: string, total_minor: int, breakdown: [{label: string, amount_minor: int}], assessed_at: string}, customer_id: int}
POST /api/v1/broker/cases/{id}/hold
  data: {id: string, status: string, hold_reason: string, cleared_at: null, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: int, required_kinds: [string], documents: [{id: int, kind: string, file_id: string, status: string, reject_reason: null, reviewed_at: string}], duties: {currency: string, total_minor: int, breakdown: [{label: string, amount_minor: int}], assessed_at: string}, customer_id: int}
POST /api/v1/broker/cases/{id}/resume
  data: {id: string, status: string, hold_reason: null, cleared_at: null, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: int, required_kinds: [string], documents: [{id: int, kind: string, file_id: string, status: string, reject_reason: null, reviewed_at: string}], duties: {currency: string, total_minor: int, breakdown: [{label: string, amount_minor: int}], assessed_at: string}, customer_id: int}
GET /api/v1/broker/cases/{id}/tracking
  data: {shipment_id: string, eta: string, bill_of_lading: {bl_number: string, carrier: string, vessel: string, voyage: string}, events: [{id: int, type: string, location: string, occurred_at: string, eta: null, note: null, source: string}]}
```

</details>


### China Partner portal (`china_partner_portal`)

| Method | Path | Permission | Body / query rules (from code) | OK | Notes |
|---|---|---|---|---|---|
| GET | `/api/v1/china/jobs` | `sourcing.job.read` | `status` sometimes\|in:offered,accepted,quoted,declined,withdrawn,closed<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/china/jobs/{id}` | `sourcing.job.read` | — | 200 | throttle api |
| POST | `/api/v1/china/jobs/{id}/advance` | `sourcing.job.respond` | — | 200 | throttle api |
| POST | `/api/v1/china/jobs/{id}/clarifications` | `sourcing.job.respond` | `message` required\|string\|min:2\|max:1000 | 201 | throttle api |
| POST | `/api/v1/china/jobs/{id}/decline` | `sourcing.job.respond` | `reason` required\|string\|min:3\|max:300 | 200 | throttle api |
| POST | `/api/v1/china/jobs/{id}/quotations` | `sourcing.job.respond` | `currency` required\|string\|size:3<br>`valid_until` required\|date_format:Y-m-d<br>`lead_time_days` sometimes\|nullable\|integer\|min:1\|max:.$q[max_lead_time_days]<br>`notes` sometimes\|nullable\|string\|max:1000<br>`items` required\|array\|min:1\|max:.$q[max_items]<br>`items.*.kind` required\|in:goods,delivery,other<br>`items.*.description` required\|string\|min:2\|max:200<br>`items.*.amount_minor` required\|integer\|min:0\|max:1000000000000 | 201 | throttle api |

<details><summary>Response <code>data</code> shapes</summary>

```
GET /api/v1/china/jobs
  data: [{id: string, reference: string, status: string, reason: null, spec: {product_name: string, product_description: string, quantity: int, delivery_city: string}, spec_revision: int, files: [{file_id: string, name: string, mime: string, size: int}], clarifications: [], quotations: [], created_at: string, responded_at: null}]
GET /api/v1/china/jobs/{id}
  data: {id: string, reference: string, status: string, reason: null, spec: {product_name: string, product_description: string, quantity: int, delivery_city: string}, spec_revision: int, files: [{file_id: string, name: string, mime: string, size: int}], clarifications: [{id: int, direction: string, message: string, at: string}], quotations: [{id: string, assignment_id: string, version: int, status: string, spec_revision: int, currency: string, total_minor: int, lead_time_days: int, valid_until: string, notes: null, items: [{…}], submitted_at: string}], created_at: string, responded_at: string}
POST /api/v1/china/jobs/{id}/advance
  data: {id: string, reference: string, status: string, reason: null, spec: {product_name: string, product_description: string, quantity: int, delivery_city: string}, spec_revision: int, files: [{file_id: string, name: string, mime: string, size: int}], clarifications: [], quotations: [], created_at: string, responded_at: string}
POST /api/v1/china/jobs/{id}/clarifications
  data: {id: string, reference: string, status: string, reason: null, spec: {product_name: string, product_description: string, quantity: int, delivery_city: string}, spec_revision: int, files: [{file_id: string, name: string, mime: string, size: int}], clarifications: [{id: int, direction: string, message: string, at: string}], quotations: [{id: string, assignment_id: string, version: int, status: string, spec_revision: int, currency: string, total_minor: int, lead_time_days: int, valid_until: string, notes: null, items: [{…}], submitted_at: string}], created_at: string, responded_at: string}
POST /api/v1/china/jobs/{id}/quotations
  data: {id: string, reference: string, status: string, reason: null, spec: {product_name: string, product_description: string, quantity: int, delivery_city: string}, spec_revision: int, files: [{file_id: string, name: string, mime: string, size: int}], clarifications: [{id: int, direction: string, message: string, at: string}], quotations: [{id: string, assignment_id: string, version: int, status: string, spec_revision: int, currency: string, total_minor: int, lead_time_days: int, valid_until: string, notes: null, items: [{…}], submitted_at: string}], created_at: string, responded_at: string}
```

</details>


### Admin dashboard (`staff_dashboard`)

| Method | Path | Permission | Body / query rules (from code) | OK | Notes |
|---|---|---|---|---|---|
| GET | `/api/v1/admin/audit-logs` | `audit.read` | `event` sometimes\|string\|max:100<br>`event_prefix` sometimes\|string\|max:100<br>`actor_user_id` sometimes\|integer\|min:1<br>`subject_user_id` sometimes\|integer\|min:1<br>`organization_id` sometimes\|integer\|min:1<br>`from` sometimes\|date<br>`to` sometimes\|date<br>`before_id` sometimes\|integer\|min:1<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/bills-of-lading` | `bl.admin.read` | `status` sometimes\|in:uploaded,under_review,verified,rejected,superseded<br>`request_id` sometimes\|uuid<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/bills-of-lading/{id}` | `bl.admin.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/bills-of-lading/{id}/reject` | `bl.admin.review` | `reason` required\|string\|min:3\|max:300 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/bills-of-lading/{id}/start-review` | `bl.admin.review` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/bills-of-lading/{id}/verify` | `bl.admin.review` | `carrier` required\|string\|min:2\|max:100<br>`vessel` sometimes\|nullable\|string\|max:100<br>`voyage` sometimes\|nullable\|string\|max:60<br>`port_of_loading` sometimes\|nullable\|string\|max:100<br>`port_of_discharge` sometimes\|nullable\|string\|max:100<br>`etd` sometimes\|nullable\|date_format:Y-m-d<br>`eta` sometimes\|nullable\|date_format:Y-m-d<br>`consignee` sometimes\|nullable\|string\|max:150<br>`containers` sometimes\|array\|max:.$max<br>`containers.*.number` required\|string\|regex:/^[A-Za-z]{4}[0-9]{7}$/<br>`containers.*.type` sometimes\|nullable\|string\|max:20<br>`containers.*.seal` sometimes\|nullable\|string\|max:30 | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/china-partners` | `sourcing.admin.read` | — | 200 | throttle api |
| GET | `/api/v1/admin/clearance-cases` | `clearance.admin.read` | `status` sometimes\|string\|max:20<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/clearance-cases/{id}` | `clearance.admin.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/clearance-cases/{id}/assign` | `clearance.admin.assign` | `organization_id` required\|integer\|min:1 | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/customs/licences` | `clearance.admin.read` | `organization_id` sometimes\|integer\|min:1 | 200 | throttle api |
| POST | `/api/v1/admin/customs/licences` | `clearance.admin.licence` | `organization_id` required\|integer\|min:1<br>`holder_user_id` required\|integer\|exists:users,id<br>`licence_no` required\|string\|max:60<br>`issuing_authority` required\|string\|max:120<br>`country_code` required\|string\|size:2\|exists:countries,code<br>`valid_from` required\|date<br>`valid_to` required\|date\|after_or_equal:valid_from<br>`source` sometimes\|in:own,rented,internal | 201 | second factor verified; throttle api |
| PUT | `/api/v1/admin/customs/licences/{id}/status` | `clearance.admin.licence` | `status` required\|in:active,suspended,expired | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/fee-rules` | `quotes.fee_rule.read` | `service` sometimes\|string\|max:60<br>`country` sometimes\|string\|size:2<br>`status` sometimes\|in:active,inactive | 200 | throttle api |
| POST | `/api/v1/admin/fee-rules` | `quotes.fee_rule.manage` | `service` required\|string\|regex:/^[a-z][a-z0-9_]{1,59}$/<br>`country` required\|string\|size:2<br>`currency` required\|string\|size:3<br>`amount_minor` required\|integer\|min:1\|max:.FeeRuleService::MAX_MINOR<br>`label` required\|array<br>`label.en` required\|string\|max:200<br>`label.ar` sometimes\|string\|max:200<br>`valid_from` sometimes\|nullable\|date_format:Y-m-d<br>`valid_to` sometimes\|nullable\|date_format:Y-m-d\|after_or_equal:valid_from | 201 | second factor verified; throttle api |
| PATCH | `/api/v1/admin/fee-rules/{rule}` | `quotes.fee_rule.manage` | `amount_minor` sometimes\|integer\|min:1\|max:.FeeRuleService::MAX_MINOR<br>`label` sometimes\|array<br>`label.en` required_with:label\|string\|max:200<br>`label.ar` sometimes\|string\|max:200<br>`valid_from` sometimes\|nullable\|date_format:Y-m-d<br>`valid_to` sometimes\|nullable\|date_format:Y-m-d | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/fee-rules/{rule}/status` | `quotes.fee_rule.manage` | `status` required\|in:active,inactive | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/finance/charges` | `finance.charge.read` | `status` sometimes\|in:proposed,approved,paid,void<br>`shipment_id` sometimes\|uuid<br>`source` sometimes\|in:quote_line,customs_duties<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/finance/deposits` | `wallet.account.read` | `status` sometimes\|in:pending,approved,rejected<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| POST | `/api/v1/admin/finance/deposits` | `wallet.deposit.create` | `customer_id` required\|integer\|min:1<br>`currency` required\|string\|size:3<br>`amount_minor` required\|integer\|min:1<br>`method` required\|string\|max:14<br>`external_reference` sometimes\|nullable\|string\|max:80<br>`note` sometimes\|nullable\|string\|max:300 | 201 | second factor verified; throttle api |
| POST | `/api/v1/admin/finance/deposits/{id}/approve` | `wallet.deposit.approve` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/finance/deposits/{id}/reject` | `wallet.deposit.approve` | `reason` required\|string\|max:300 | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/finance/refund-requests` | `finance.charge.read` | `status` sometimes\|in:pending,approved,rejected<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| POST | `/api/v1/admin/finance/refund-requests` | `finance.refund.create` | `charge_id` required\|uuid<br>`amount_minor` required\|integer\|min:1<br>`reason` required\|string\|max:300 | 201 | second factor verified; throttle api |
| POST | `/api/v1/admin/finance/refund-requests/{id}/approve` | `finance.refund.approve` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/finance/refund-requests/{id}/reject` | `finance.refund.approve` | `reason` required\|string\|max:300 | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/finance/settlements` | `finance.report.read` | `status` sometimes\|in:draft,submitted,approved,paid<br>`organization_id` sometimes\|integer\|min:1<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| POST | `/api/v1/admin/finance/settlements` | `finance.settlement.manage` | `organization_id` required\|integer\|min:1<br>`currency` required\|string\|size:3<br>`period_start` required\|date_format:Y-m-d<br>`period_end` required\|date_format:Y-m-d\|after_or_equal:period_start | 201 | second factor verified; throttle api |
| GET | `/api/v1/admin/finance/settlements/{id}` | `finance.report.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/finance/settlements/{id}/approve` | `finance.settlement.approve` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/finance/settlements/{id}/lines` | `finance.settlement.manage` | `trip_id` required\|uuid<br>`amount_minor` required\|integer\|min:1<br>`note` sometimes\|nullable\|string\|max:200 | 201 | second factor verified; throttle api |
| DELETE | `/api/v1/admin/finance/settlements/{id}/lines/{lineId}` | `finance.settlement.manage` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/finance/settlements/{id}/pay` | `finance.settlement.approve` | `payment_reference` required\|string\|max:80 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/finance/settlements/{id}/reject` | `finance.settlement.approve` | `reason` required\|string\|max:300 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/finance/settlements/{id}/submit` | `finance.settlement.manage` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/finance/summary` | `finance.report.read` | `currency` sometimes\|string\|size:3 | 200 | throttle api |
| GET | `/api/v1/admin/form-submissions/{submission}` | `forms.submission.read` | — | 200 | throttle api |
| DELETE | `/api/v1/admin/form-versions/{version}` | `forms.definition.manage` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/form-versions/{version}` | `forms.definition.read` | — | 200 | throttle api |
| PUT | `/api/v1/admin/form-versions/{version}` | `forms.definition.manage` | `content` required\|array | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/form-versions/{version}/archive` | `forms.version.publish` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/form-versions/{version}/preview` | `forms.definition.read` | `answers` sometimes\|array<br>`files` sometimes\|array<br>`strict` sometimes\|boolean<br>`files.*` array<br>`files.*.*.mime` required\|string\|max:100<br>`files.*.*.size` required\|integer\|min:0 | 200 | throttle api |
| POST | `/api/v1/admin/form-versions/{version}/publish` | `forms.version.publish` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/forms` | `forms.definition.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/forms` | `forms.definition.manage` | `key` required\|string\|regex:/^[a-z][a-z0-9_-]{1,59}$/<br>`name` required\|array:en,ar<br>`name.en` required\|string\|max:150<br>`name.ar` required\|string\|max:150<br>`content` sometimes\|nullable\|array | 201 | second factor verified; throttle api |
| POST | `/api/v1/admin/forms/{definition}/drafts` | `forms.definition.manage` | — | 201 | second factor verified; throttle api |
| POST | `/api/v1/admin/memberships` | — | `user_id` required\|integer\|exists:users,id<br>`role_key` required\|string\|max:50 | 200 | second factor verified; throttle api |
| DELETE | `/api/v1/admin/memberships/{membership}` | — | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/memberships/{membership}/reactivate` | — | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/memberships/{membership}/suspend` | — | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/organizations` | `organizations.organization.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/organizations` | `organizations.organization.create` | `type` prohibited<br>`name` sometimes\|string\|max:150<br>`legal_name` sometimes\|nullable\|string\|max:200<br>`country_code` sometimes\|nullable\|string\|size:2\|alpha<br>`is_platform_operated` prohibited | 201 | second factor verified; throttle api |
| GET | `/api/v1/admin/organizations/{organization}` | `organizations.organization.read` | — | 200 | throttle api |
| PATCH | `/api/v1/admin/organizations/{organization}` | `organizations.organization.update` | `type` prohibited<br>`name` sometimes\|string\|max:150<br>`legal_name` sometimes\|nullable\|string\|max:200<br>`country_code` sometimes\|nullable\|string\|size:2\|alpha<br>`is_platform_operated` prohibited | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/organizations/{organization}/activate` | `organizations.organization.update` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/organizations/{organization}/close` | `organizations.organization.suspend` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/organizations/{organization}/memberships` | `organizations.membership.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/organizations/{organization}/memberships` | `organizations.membership.grant` | `user_id` required\|integer\|exists:users,id<br>`role_key` required\|string\|max:50 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/organizations/{organization}/suspend` | `organizations.organization.suspend` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/permissions` | `roles.permission.read` | — | 200 | throttle api |
| GET | `/api/v1/admin/quotes/{id}` | `shipments.request.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/quotes/{id}/issue` | `quotes.quote.issue` | `validity_days` sometimes\|integer\|min:1\|max:60 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/quotes/{id}/lines` | `quotes.quote.manage` | `lines` required\|array\|min:1\|max:.config(portak_shipments.quote.max_lines)<br>`lines.*.service` sometimes\|nullable\|string\|regex:/^[a-z][a-z0-9_]{1,59}$/<br>`lines.*.description` required\|array<br>`lines.*.description.en` required\|string\|max:200<br>`lines.*.description.ar` sometimes\|string\|max:200<br>`lines.*.amount_minor` required\|integer\|min:0\|max:.FeeRuleService::MAX_MINOR | 200 | second factor verified; throttle api |
| PUT | `/api/v1/admin/quotes/{id}/lines` | `quotes.quote.manage` | `lines` required\|array\|max:.config(portak_shipments.quote.max_lines)<br>`lines.*.service` sometimes\|nullable\|string\|regex:/^[a-z][a-z0-9_]{1,59}$/<br>`lines.*.description` required\|array<br>`lines.*.description.en` required\|string\|max:200<br>`lines.*.description.ar` sometimes\|string\|max:200<br>`lines.*.amount_minor` required\|integer\|min:0\|max:.FeeRuleService::MAX_MINOR | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/quotes/{id}/rebuild` | `quotes.quote.manage` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/quotes/{id}/withdraw` | `quotes.quote.issue` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/roles` | `roles.role.read` | — | 200 | throttle api |
| GET | `/api/v1/admin/services` | `services.service.read` | `country` sometimes\|string\|size:2<br>`status` sometimes\|in:draft,active,retired<br>`kind` sometimes\|in:request_type,fulfilment_service | 200 | throttle api |
| POST | `/api/v1/admin/services` | `services.service.manage` | `key` required\|string\|regex:/^[a-z][a-z0-9_]{1,59}$/<br>`kind` required\|in:request_type,fulfilment_service<br>`country` required\|string\|size:2<br>`name` required\|array:en,ar<br>`name.en` required\|string\|max:150<br>`name.ar` required\|string\|max:150<br>`description` sometimes\|nullable\|array:en,ar<br>`description.en` sometimes\|string\|max:1000<br>`description.ar` sometimes\|string\|max:1000<br>`sort` sometimes\|integer\|min:0\|max:65535 | 201 | second factor verified; throttle api |
| PATCH | `/api/v1/admin/services/{service}` | `services.service.manage` | `name` sometimes\|array:en,ar<br>`name.en` required_with:name\|string\|max:150<br>`name.ar` required_with:name\|string\|max:150<br>`description` sometimes\|nullable\|array:en,ar<br>`description.en` sometimes\|string\|max:1000<br>`description.ar` sometimes\|string\|max:1000<br>`sort` sometimes\|integer\|min:0\|max:65535 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/services/{service}/activate` | `services.service.manage` | — | 200 | second factor verified; throttle api |
| PUT | `/api/v1/admin/services/{service}/form` | `services.service.manage` | `form_definition_id` required\|integer\|min:1 | 200 | second factor verified; throttle api |
| PUT | `/api/v1/admin/services/{service}/paths/{path}` | `services.service.manage` | `mode` required\|in:selectable,default_included,derived,not_available | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/services/{service}/retire` | `services.service.manage` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/shipment-requests` | `shipments.request.read` | `status` sometimes\|string\|max:20<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/shipment-requests/{id}` | `shipments.request.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/shipment-requests/{id}/reject` | `shipments.request.review` | `reason` required\|string\|max:200 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/shipment-requests/{id}/request-info` | `shipments.request.review` | `message` required\|string\|max:500 | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/shipment-requests/{id}/sourcing` | `sourcing.admin.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/shipment-requests/{id}/sourcing/adopt` | `sourcing.admin.manage` | `quotation_id` required\|uuid<br>`customer_amount_minor` required\|integer\|min:1\|max:.FeeRuleService::MAX_MINOR | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/shipment-requests/{id}/sourcing/assign` | `sourcing.admin.manage` | `partner_organization_id` required\|integer\|min:1 | 201 | second factor verified; throttle api |
| POST | `/api/v1/admin/shipment-requests/{id}/sourcing/clarifications` | `sourcing.admin.manage` | `message` required\|string\|min:2\|max:1000 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/shipment-requests/{id}/sourcing/refresh-spec` | `sourcing.admin.manage` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/shipment-requests/{id}/sourcing/unadopt` | `sourcing.admin.manage` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/shipment-requests/{id}/sourcing/withdraw` | `sourcing.admin.manage` | `reason` required\|string\|min:3\|max:300 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/shipment-requests/{requestId}/quotes` | `quotes.quote.manage` | — | 201 | second factor verified; throttle api |
| GET | `/api/v1/admin/shipments` | `shipments.shipment.read` | `status` sometimes\|string\|max:24<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/shipments/{id}` | `shipments.shipment.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/shipments/{id}/advance` | `shipments.shipment.advance` | `to` required\|string\|in:.implode(,, array_merge(ShipmentLifecycleService::ORDER, [customs_hold]))<br>`reason` sometimes\|nullable\|string\|max:200 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/shipments/{id}/cancel` | `shipments.shipment.cancel` | `reason` required\|string\|max:200 | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/shipments/{id}/tracking` | `shipments.shipment.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/shipments/{id}/tracking-events` | `shipments.tracking.record` | `type` required\|in:.implode(,, (array) config(portak_sourcing.tracking.types))<br>`occurred_at` required\|date<br>`location` sometimes\|nullable\|string\|max:150<br>`eta` sometimes\|nullable\|date_format:Y-m-d<br>`note` sometimes\|nullable\|string\|max:300 | 201 | second factor verified; throttle api |
| GET | `/api/v1/admin/sourcing` | `sourcing.admin.read` | `status` sometimes\|in:offered,accepted,quoted<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/transport/jobs` | `transport.admin.read` | `status` sometimes\|string\|max:28<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/transport/jobs/{id}` | `transport.admin.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/transport/jobs/{id}/offer` | `transport.admin.offer` | `organization_id` required\|integer\|min:1 | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/transport/jobs/{id}/withdraw-offer` | `transport.admin.offer` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/transport/settings` | `transport.admin.read` | — | 200 | throttle api |
| PUT | `/api/v1/admin/transport/settings` | `transport.admin.settings` | `driver_assignment_minutes` required\|integer\|min:1\|max:10080 | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/users` | `users.user.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/users` | `users.user.create` | `phone` required\|string\|regex:/^\+[1-9]\d{7,14}$/<br>`email` sometimes\|nullable\|string\|max:254\|email:rfc<br>`name` required\|string\|max:150<br>`locale` sometimes\|nullable\|In | 201 | second factor verified; throttle api |
| GET | `/api/v1/admin/users/{user}` | `users.user.read` | — | 200 | throttle api |
| POST | `/api/v1/admin/users/{user}/reactivate` | `users.user.suspend` | — | 200 | second factor verified; throttle api |
| POST | `/api/v1/admin/users/{user}/suspend` | `users.user.suspend` | — | 200 | second factor verified; throttle api |
| GET | `/api/v1/admin/wallets` | `wallet.account.read` | `user_id` sometimes\|integer\|min:1<br>`limit` sometimes\|integer\|min:1\|max:100 | 200 | throttle api |
| GET | `/api/v1/admin/wallets/{accountId}/ledger` | `wallet.account.read` | `limit` sometimes\|integer\|min:1\|max:100<br>`before_id` sometimes\|integer\|min:1 | 200 | throttle api |

<details><summary>Response <code>data</code> shapes</summary>

```
GET /api/v1/admin/audit-logs
  data: [{id: int, occurred_at: string, event: string, actor_user_id: int, subject_user_id: null, organization_id: int, audience: null, request_id: null, outcome: null, context: null}]  meta: {limit: int, next_before_id: int}
POST /api/v1/admin/bills-of-lading/{id}/reject
  data: {id: string, request_id: string, version: int, status: string, file_id: string, bl_number: string, carrier: null, vessel: null, voyage: null, port_of_loading: string, port_of_discharge: string, etd: null, eta: string, consignee: null, goods_description: string, rejection_reason: string, containers: [], reviewed_at: string, created_at: string}
POST /api/v1/admin/bills-of-lading/{id}/start-review
  data: {id: string, request_id: string, version: int, status: string, file_id: string, bl_number: string, carrier: null, vessel: null, voyage: null, port_of_loading: string, port_of_discharge: string, etd: null, eta: string, consignee: null, goods_description: string, rejection_reason: null, containers: [], reviewed_at: null, created_at: string}
POST /api/v1/admin/bills-of-lading/{id}/verify
  data: {id: string, request_id: string, version: int, status: string, file_id: string, bl_number: string, carrier: string, vessel: string, voyage: string, port_of_loading: string, port_of_discharge: string, etd: null, eta: string, consignee: null, goods_description: string, rejection_reason: null, containers: [{number: string, type: string, seal: null}], reviewed_at: string, created_at: string}
GET /api/v1/admin/china-partners
  data: [{id: int, name: string}]
POST /api/v1/admin/clearance-cases/{id}/assign
  data: {id: string, status: string, hold_reason: null, cleared_at: null, shipment: {id: string, tracking_number: string, country: string, status: string}, office_id: int, required_kinds: [string], documents: [], duties: null, customer_id: int}
GET /api/v1/admin/fee-rules
  data: [{id: int, service: string, country: string, currency: string, kind: string, amount_minor: int, label: {en: string, ar: string}, status: string, valid_from: string, valid_to: string}]
POST /api/v1/admin/fee-rules
  data: {id: int, service: string, country: string, currency: string, kind: string, amount_minor: int, label: {en: string, ar: string}, status: string, valid_from: string, valid_to: string}
PATCH /api/v1/admin/fee-rules/{rule}
  data: {id: int, service: string, country: string, currency: string, kind: string, amount_minor: int, label: {en: string, ar: string}, status: string, valid_from: string, valid_to: null}
POST /api/v1/admin/fee-rules/{rule}/status
  data: {id: int, service: string, country: string, currency: string, kind: string, amount_minor: int, label: {en: string, ar: string}, status: string, valid_from: string, valid_to: string}
POST /api/v1/admin/finance/deposits
  data: {id: string, wallet_account_id: int, customer_id: int, amount_minor: int, currency: string, method: string, external_reference: string, note: null, status: string, created_by: int, decided_by: null, reject_reason: null, created_at: string}
POST /api/v1/admin/finance/deposits/{id}/approve
  data: {id: string, wallet_account_id: int, customer_id: int, amount_minor: int, currency: string, method: string, external_reference: string, note: null, status: string, created_by: int, decided_by: int, reject_reason: null, created_at: string}
POST /api/v1/admin/finance/deposits/{id}/reject
  data: {id: string, wallet_account_id: int, customer_id: int, amount_minor: int, currency: string, method: string, external_reference: null, note: null, status: string, created_by: int, decided_by: int, reject_reason: string, created_at: string}
POST /api/v1/admin/finance/refund-requests
  data: {id: string, charge_id: string, amount_minor: int, currency: string, reason: string, status: string, created_by: int, decided_by: null, reject_reason: null, created_at: string}
POST /api/v1/admin/finance/refund-requests/{id}/approve
  data: {id: string, charge_id: string, amount_minor: int, currency: string, reason: string, status: string, created_by: int, decided_by: int, reject_reason: null, created_at: string}
POST /api/v1/admin/finance/settlements
  data: {id: string, organization_id: int, currency: string, period_start: string, period_end: string, status: string, total_minor: int, payment_reference: null, rejected_reason: null, submitted_at: null, approved_at: null, paid_at: null, created_by: int, submitted_by: null, approved_by: null, lines: []}
POST /api/v1/admin/finance/settlements/{id}/approve
  data: {id: string, organization_id: int, currency: string, period_start: string, period_end: string, status: string, total_minor: int, payment_reference: null, rejected_reason: null, submitted_at: string, approved_at: string, paid_at: null, created_by: int, submitted_by: int, approved_by: int, lines: [{id: int, trip_id: string, amount_minor: int, note: string}]}
POST /api/v1/admin/finance/settlements/{id}/lines
  data: {id: string, organization_id: int, currency: string, period_start: string, period_end: string, status: string, total_minor: int, payment_reference: null, rejected_reason: null, submitted_at: null, approved_at: null, paid_at: null, created_by: int, submitted_by: null, approved_by: null, lines: [{id: int, trip_id: string, amount_minor: int, note: string}]}
POST /api/v1/admin/finance/settlements/{id}/pay
  data: {id: string, organization_id: int, currency: string, period_start: string, period_end: string, status: string, total_minor: int, payment_reference: string, rejected_reason: null, submitted_at: string, approved_at: string, paid_at: string, created_by: int, submitted_by: int, approved_by: int, lines: [{id: int, trip_id: string, amount_minor: int, note: string}]}
POST /api/v1/admin/finance/settlements/{id}/reject
  data: {id: string, organization_id: int, currency: string, period_start: string, period_end: string, status: string, total_minor: int, payment_reference: null, rejected_reason: string, submitted_at: null, approved_at: null, paid_at: null, created_by: int, submitted_by: null, approved_by: null, lines: [{id: int, trip_id: string, amount_minor: int, note: string}]}
POST /api/v1/admin/finance/settlements/{id}/submit
  data: {id: string, organization_id: int, currency: string, period_start: string, period_end: string, status: string, total_minor: int, payment_reference: null, rejected_reason: null, submitted_at: string, approved_at: null, paid_at: null, created_by: int, submitted_by: int, approved_by: null, lines: [{id: int, trip_id: string, amount_minor: int, note: string}]}
GET /api/v1/admin/finance/summary
  data: {currency: string, wallets: {balances_minor: int, deposited_minor: int, deducted_minor: int, refunded_minor: int, reconciled: bool}, pending_deposits: {count: int, total_minor: int}, charges: {paid: {count: int, total_minor: int, refunded_minor: int}, void: {count: int, total_minor: int, refunded_minor: int}}, settlements: []}
GET /api/v1/admin/form-submissions/{submission}
  data: {id: string, service: string, status: string, form: {definition: string, version: int, checksum: string}, locale: string, answers: {name: string, kind: string, tax_id: string, note: string}, files: [], revision: int, subject: null, submitted_at: string, created_at: string}
GET /api/v1/admin/form-versions/{version}
  data: {id: int, definition_id: int, version: int, status: string, checksum: null, published_at: null, content: {sections: [{key: string, title: {…}, fields: [array]}], conditions: [{target: string, effect: string, expression: {…}}]}}
PUT /api/v1/admin/form-versions/{version}
  data: {version_id: int}
POST /api/v1/admin/form-versions/{version}/archive
  data: {version_id: int, status: string}
POST /api/v1/admin/form-versions/{version}/preview
  data: {answers: {name: string, kind: string, detail: string, note: string, qty: int}}
POST /api/v1/admin/form-versions/{version}/publish
  data: {version_id: int, version_no: int, checksum: string}
GET /api/v1/admin/forms
  data: [{id: int, key: string, name: {en: string, ar: string}, status: string, versions: [{id: int, definition_id: int, version: int, status: string, checksum: null, published_at: null}]}]
POST /api/v1/admin/forms
  data: {definition_id: int, version_id: int}
POST /api/v1/admin/forms/{definition}/drafts
  data: {version_id: int}
POST /api/v1/admin/memberships
  data: {id: int, user_id: int, organization_id: null, role: string, scope: string, status: string, granted_by: int, revoked_at: null, created_at: string}
DELETE /api/v1/admin/memberships/{membership}
  data: {id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: int, revoked_at: string, created_at: string}
POST /api/v1/admin/memberships/{membership}/reactivate
  data: {id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: int, revoked_at: null, created_at: string}
POST /api/v1/admin/memberships/{membership}/suspend
  data: {id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: int, revoked_at: null, created_at: string}
GET /api/v1/admin/organizations
  data: [{id: int, type: string, name: string, legal_name: null, country_code: string, status: string, is_platform_operated: bool, created_at: string}]  meta: {page: int, per_page: int, total: int}
POST /api/v1/admin/organizations
  data: {id: int, type: string, name: string, legal_name: null, country_code: string, status: string, is_platform_operated: bool, created_at: string}
GET /api/v1/admin/organizations/{organization}
  data: {id: int, type: string, name: string, legal_name: null, country_code: null, status: string, is_platform_operated: bool, created_at: string}
PATCH /api/v1/admin/organizations/{organization}
  data: {id: int, type: string, name: string, legal_name: null, country_code: string, status: string, is_platform_operated: bool, created_at: string}
POST /api/v1/admin/organizations/{organization}/activate
  data: {id: int, type: string, name: string, legal_name: null, country_code: string, status: string, is_platform_operated: bool, created_at: string}
POST /api/v1/admin/organizations/{organization}/close
  data: {id: int, type: string, name: string, legal_name: null, country_code: string, status: string, is_platform_operated: bool, created_at: string}
GET /api/v1/admin/organizations/{organization}/memberships
  data: [{id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: int, revoked_at: null, created_at: string}]  meta: {page: int, per_page: int, total: int}
POST /api/v1/admin/organizations/{organization}/memberships
  data: {id: int, user_id: int, organization_id: int, role: string, scope: string, status: string, granted_by: int, revoked_at: null, created_at: string}
POST /api/v1/admin/organizations/{organization}/suspend
  data: {id: int, type: string, name: string, legal_name: null, country_code: string, status: string, is_platform_operated: bool, created_at: string}
GET /api/v1/admin/permissions
  data: [{key: string, is_protected: bool}]
GET /api/v1/admin/quotes/{id}
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {en: string, ar: string}, amount_minor: int, source: string, fee_rule_id: int}], issued_at: string, valid_until: string, decision: {decision: string, reason: null, at: string}}
POST /api/v1/admin/quotes/{id}/issue
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {en: string, ar: string}, amount_minor: int, source: string, fee_rule_id: int}], issued_at: string, valid_until: string, decision: null}
POST /api/v1/admin/quotes/{id}/lines
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: null, description: {en: string, ar: string}, amount_minor: int, source: string, fee_rule_id: null}], issued_at: null, valid_until: null, decision: null}
PUT /api/v1/admin/quotes/{id}/lines
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {en: string, ar: string}, amount_minor: int, source: string, fee_rule_id: null}], issued_at: null, valid_until: null, decision: null}
POST /api/v1/admin/quotes/{id}/rebuild
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: null, description: {en: string, ar: string}, amount_minor: int, source: string, fee_rule_id: null}], issued_at: null, valid_until: null, decision: null}
POST /api/v1/admin/quotes/{id}/withdraw
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {en: string, ar: string}, amount_minor: int, source: string, fee_rule_id: int}], issued_at: string, valid_until: string, decision: null}
GET /api/v1/admin/roles
  data: [{key: string, scope: string, organization_type: null, permissions: [string]}]
GET /api/v1/admin/services
  data: [{id: int, key: string, kind: string, country: string, status: string, sort: int, name: {en: string, ar: string}, description: null, form_definition: string, entry_paths: []}]
POST /api/v1/admin/services
  data: {id: int}
PATCH /api/v1/admin/services/{service}
  data: {id: int}
POST /api/v1/admin/services/{service}/activate
  data: {id: int, status: string}
PUT /api/v1/admin/services/{service}/form
  data: {id: int, form_definition_id: int}
PUT /api/v1/admin/services/{service}/paths/{path}
  data: {id: int, entry_path: string, mode: string}
POST /api/v1/admin/services/{service}/retire
  data: {id: int, status: string}
GET /api/v1/admin/shipment-requests
  data: [{id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [{role: string, service: string, submission_id: string, status: string}], missing: [], staff_message: null, closing_reason: null, quote: {id: string, status: string, total_minor: int, currency: string}, shipment: {id: string, tracking_number: string, status: string}, submitted_at: string, created_at: string}]
GET /api/v1/admin/shipment-requests/{id}
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [{role: string, service: string, submission_id: string, status: string}], missing: [], staff_message: null, closing_reason: null, quote: null, shipment: null, submitted_at: string, created_at: string, quotes: [{id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{…}], issued_at: null, valid_until: null, decision: null}]}
POST /api/v1/admin/shipment-requests/{id}/reject
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [{role: string, service: string, submission_id: string, status: string}], missing: [], staff_message: null, closing_reason: string, quote: {id: string, status: string, total_minor: int, currency: string}, shipment: null, submitted_at: string, created_at: string}
POST /api/v1/admin/shipment-requests/{id}/request-info
  data: {id: string, reference: string, status: string, entry_path: string, country: string, services: [string], forms: [{role: string, service: string, submission_id: string, status: string}], missing: [], staff_message: string, closing_reason: null, quote: null, shipment: null, submitted_at: string, created_at: string}
POST /api/v1/admin/shipment-requests/{id}/sourcing/adopt
  data: {request_id: string, sourcing: {id: string, reference: string, spec: {product_name: string, product_description: string, quantity: int, delivery_city: string}, spec_revision: int, files: [{file_id: string, name: string, mime: string, size: int}], assignments: [{id: string, partner_organization_id: int, partner: string, status: string, reason: null, created_at: string, responded_at: string}], clarifications: [{id: int, direction: string, message: string, at: string}], quotations: [{id: string, assignment_id: string, version: int, status: string, spec_revision: int, currency: string, total_minor: int, lead_time_days: int, valid_until: string, notes: null, items: [array], submitted_at: string}], adoption: {quotation_id: string, currency: string, customer_amount_minor: int, at: string}}}
POST /api/v1/admin/shipment-requests/{id}/sourcing/assign
  data: {request_id: string, sourcing: {id: string, reference: string, spec: {product_name: string, product_description: string, quantity: int, delivery_city: string}, spec_revision: int, files: [{file_id: string, name: string, mime: string, size: int}], assignments: [{id: string, partner_organization_id: int, partner: string, status: string, reason: null, created_at: string, responded_at: null}], clarifications: [], quotations: [], adoption: null}}
POST /api/v1/admin/shipment-requests/{id}/sourcing/clarifications
  data: {request_id: string, sourcing: {id: string, reference: string, spec: {product_name: string, product_description: string, quantity: int, delivery_city: string}, spec_revision: int, files: [{file_id: string, name: string, mime: string, size: int}], assignments: [{id: string, partner_organization_id: int, partner: string, status: string, reason: null, created_at: string, responded_at: string}], clarifications: [{id: int, direction: string, message: string, at: string}], quotations: [{id: string, assignment_id: string, version: int, status: string, spec_revision: int, currency: string, total_minor: int, lead_time_days: int, valid_until: string, notes: null, items: [array], submitted_at: string}], adoption: null}}
POST /api/v1/admin/shipment-requests/{requestId}/quotes
  data: {id: string, reference: string, request_id: string, request_reference: string, version: int, status: string, currency: string, total_minor: int, lines: [{position: int, service: string, description: {en: string, ar: string}, amount_minor: int, source: string, fee_rule_id: int}], issued_at: null, valid_until: null, decision: null}
GET /api/v1/admin/shipments
  data: [{id: string, tracking_number: string, request_id: string, quote_id: string, status: string, entry_path: string, country: string, currency: string, total_minor: int, closing_reason: null, services: [{service: string, status: string}], charges: [{id: string, shipment_id: string, service: string, source: string, description: {…}, amount_minor: int, currency: string, status: string, refunded_minor: int, approved_at: null, paid_at: null}], history: [{from: string, to: string, reason: null, at: string}], next_stages: [string], created_at: string}]
POST /api/v1/admin/shipments/{id}/advance
  data: {id: string, tracking_number: string, request_id: string, quote_id: string, status: string, entry_path: string, country: string, currency: string, total_minor: int, closing_reason: null, services: [{service: string, status: string}], charges: [{id: string, shipment_id: string, service: string, source: string, description: {en: string, ar: string}, amount_minor: int, currency: string, status: string, refunded_minor: int, approved_at: string, paid_at: string}], history: [{from: string, to: string, reason: null, at: string}], next_stages: [string], created_at: string}
POST /api/v1/admin/shipments/{id}/cancel
  data: {id: string, tracking_number: string, request_id: string, quote_id: string, status: string, entry_path: string, country: string, currency: string, total_minor: int, closing_reason: string, services: [{service: string, status: string}], charges: [{id: string, shipment_id: string, service: string, source: string, description: {en: string, ar: string}, amount_minor: int, currency: string, status: string, refunded_minor: int, approved_at: string, paid_at: null}], history: [{from: string, to: string, reason: string, at: string}], next_stages: [], created_at: string}
POST /api/v1/admin/shipments/{id}/tracking-events
  data: {event: {id: int, type: string, location: string, occurred_at: string, eta: string, note: null, source: string}, stage_moved: bool}
POST /api/v1/admin/transport/jobs/{id}/offer
  data: {id: string, shipment_id: string, tracking_number: string, country: string, shipment_status: string, origin: null, destination: null, status: string, driver_assignment_deadline_at: null, reassignment_count: int, offers: [{id: int, sequence_no: int, organization_id: int, organization_name: string, status: string, decline_reason: null, driver_assignment_deadline_at: null, offered_at: string, responded_at: null}], trips: []}
POST /api/v1/admin/transport/jobs/{id}/withdraw-offer
  data: {id: string, shipment_id: string, tracking_number: string, country: string, shipment_status: string, origin: null, destination: null, status: string, driver_assignment_deadline_at: null, reassignment_count: int, offers: [{id: int, sequence_no: int, organization_id: int, organization_name: string, status: string, decline_reason: null, driver_assignment_deadline_at: null, offered_at: string, responded_at: string}], trips: []}
GET /api/v1/admin/transport/settings
  data: {driver_assignment_minutes: int}
PUT /api/v1/admin/transport/settings
  data: {driver_assignment_minutes: int}
GET /api/v1/admin/users
  data: [{id: int, name: string, phone: string, locale: null, email: string, status: string, phone_verified: bool, email_verified: bool}]  meta: {page: int, per_page: int, total: int}
POST /api/v1/admin/users
  data: {id: int, name: string, phone: string, locale: string, email: string, status: string, phone_verified: bool, email_verified: bool}
POST /api/v1/admin/users/{user}/reactivate
  data: {id: int, name: string, phone: string, locale: null, email: string, status: string, phone_verified: bool, email_verified: bool}
POST /api/v1/admin/users/{user}/suspend
  data: {id: int, name: string, phone: string, locale: null, email: string, status: string, phone_verified: bool, email_verified: bool}
GET /api/v1/admin/wallets
  data: {accounts: [{id: int, owner_user_id: int, owner_name: string, currency: string, status: string, balance_minor: int}]}
GET /api/v1/admin/wallets/{accountId}/ledger
  data: {currency: string, balance_minor: int, entries: [{id: int, direction: string, kind: string, amount_minor: int, currency: string, reference_type: string, reference_id: string, created_at: string}], next_before_id: null}
```

</details>


### Not exercised by the test suite (response shape not recorded)

These routes exist and are listed above, but no test calls them, so their response shape is described by the controller only: `DELETE /api/v1/admin/finance/settlements/{id}/lines/{lineId}`, `DELETE /api/v1/admin/form-versions/{version}`, `GET /api/v1/admin/bills-of-lading`, `GET /api/v1/admin/bills-of-lading/{id}`, `GET /api/v1/admin/clearance-cases`, `GET /api/v1/admin/clearance-cases/{id}`, `GET /api/v1/admin/customs/licences`, `GET /api/v1/admin/finance/charges`, `GET /api/v1/admin/finance/deposits`, `GET /api/v1/admin/finance/refund-requests`, `GET /api/v1/admin/finance/settlements`, `GET /api/v1/admin/finance/settlements/{id}`, `GET /api/v1/admin/shipment-requests/{id}/sourcing`, `GET /api/v1/admin/shipments/{id}`, `GET /api/v1/admin/shipments/{id}/tracking`, `GET /api/v1/admin/sourcing`, `GET /api/v1/admin/transport/jobs`, `GET /api/v1/admin/transport/jobs/{id}`, `GET /api/v1/admin/users/{user}`, `GET /api/v1/broker/cases`, `GET /api/v1/customer/submissions/{submission}`, `GET /api/v1/customer/wallet/deduction-requests`, `GET /api/v1/driver/trips/{id}`, `GET /api/v1/files/{file}/download`, `GET /api/v1/transport/trips`, `GET /api/v1/transport/vehicles`, `POST /api/v1/admin/customs/licences`, `POST /api/v1/admin/finance/refund-requests/{id}/reject`, `POST /api/v1/admin/shipment-requests/{id}/sourcing/refresh-spec`, `POST /api/v1/admin/shipment-requests/{id}/sourcing/unadopt`, `POST /api/v1/admin/shipment-requests/{id}/sourcing/withdraw`, `POST /api/v1/china/jobs/{id}/decline`, `PUT /api/v1/admin/customs/licences/{id}/status`, `PUT /api/v1/transport/drivers/{id}`, `PUT /api/v1/transport/vehicles/{id}`.


## 13. Not built / not covered

Storage Partner portal (O34), card and gateway payments (O73), PIN re-authentication (O72), driver counter-price (O64), carrier-API tracking (O80), push notifications, support messages, profile editing, wallet top-up by the customer, token refresh. Flutter must not call anything for these.
