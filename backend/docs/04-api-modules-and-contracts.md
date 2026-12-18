# 04 – API Module Structure & Contracts

Status: PROPOSED. Base path `/api/v1`. All responses use the foundation envelope (`success`, `message`, `data`, `meta?` / `code`, `errors?`). Validation → Form Requests; output → API Resources; logic → module services.

## 1. Module map

Existing placeholders (from Step 01): Auth, Users, Roles, Services, Shipments, Quotes, Payments, Finance, Documents, Drivers, Brokers, Storage, Notifications, **System** (implemented: health).
Added by the addendum (empty placeholders only): **Organizations, ChinaPartners, Transport, Forms, Wallet, Audit**.

| Module | Responsibility | Depends on |
|---|---|---|
| System | Health, version | – |
| Auth | Phone + OTP login, Sanctum tokens (one system for all apps), acting-organisation selection, second-factor hook (method OPEN) | Users |
| Users | Identity & profile | – |
| Organizations | Organisations, memberships, tenancy context | Users |
| Roles | Roles, permissions, policies registry | Organizations |
| Audit | Append-only audit trail | – |
| Services | Service catalogue (request types and fulfilment services), country availability, path availability | Forms |
| **Forms** | Definitions, versions, fields, options, conditions, submissions, validation engine | Storage |
| Shipments | Shipment requests for the 3 entry paths (intake strategies), service selection, shipments, lifecycle, Bill of Lading, tracking events | Forms, Services, Quotes (via contract) |
| Quotes | Customer quotations for **all** paths: lines from fee rules/manual lines/`QuoteLineSource` providers, issue, accept/reject | Shipments, Services, Finance (fee rules). Does **not** depend on ChinaPartners |
| **ChinaPartners** | **New Importer path only:** partner profiles, sourcing requests/assignments/clarifications/quotations; registers as a `QuoteLineSource` for Path 1 | Organizations, Forms, Shipments |
| Brokers | Customs offices/companies, licences, staff, provider selection, clearance tasks (R7) | Shipments, Organizations |
| **Transport** | Companies, vehicles, drivers, jobs, trips, PoD, settlements (operational side) | Organizations, Shipments |
| **Wallet** | Accounts, ledger, deduction requests & approvals | Audit |
| Payments | Deposits, gateways, payment instructions | Wallet |
| Finance | Charges, invoices, charge approvals, settlements (financial side), reports | Wallet, Transport |
| Documents / Storage | Files, signed URLs, document types | – |
| Notifications | Event-driven notifications | – |
| Drivers | Folded into **Transport** (kept as a placeholder name until the roadmap confirms) | – |

Inter-module rule: call another module's **service contract (interface)**, never its models/controllers.

## 2. Route groups per portal

Routes are grouped by audience; the audience determines middleware (`auth`, acting organisation, permission) and the allowed resource projections.

| Prefix | App / web audience key **[P – API-level proposal, not a confirmed deployment structure, O48]** | Client | Tenancy |
|---|---|---|---|
| `/api/v1/auth/*`, `/api/v1/health*` | public/any | – | – |
| `/api/v1/customer/*` | `customer_app` | Portak Customer mobile app | own records |
| `/api/v1/driver/*` | `driver_app` | Portak Drivers mobile app | own trips |
| `/api/v1/broker/*` | `broker_app` | Customs/Broker mobile app | acting organisation = `customs_office`; assigned work |
| `/api/v1/transport/*` | `transport_portal` | Transport company web portal | acting organisation = `transport_company` |
| `/api/v1/partner/*` | `china_partner_portal` | China Partner web portal (New Importer sourcing only) | acting organisation = `china_partner` |
| `/api/v1/storage/*` | `storage_partner_portal` | Storage Partner web portal – **route set not designed (O34)** | acting organisation = `storage_partner` [P] |
| `/api/v1/admin/*` | `staff_dashboard` | Internal Portak staff/admin web dashboard | platform, permissioned |

Exactly three mobile apps are confirmed; the web side is described as web-only access for transport companies, China Partners, Storage Partners and staff, and **whether those are separate portals or sections of one shared web platform is OPEN (O48)**. No other app audience is defined. The audience is stored as the exact token ability `audience:<key>`. **Audience is not a role and not an organisation membership** (doc 03 rule 10).

The acting organisation is chosen at login/switch and stored **server-side on the token record** (`personal_access_tokens.acting_organization_id`; not an ability, never a request parameter or header). It is only a selection: every request re-checks live that the user is active, the organisation is `active`, and an `active` membership with a role valid for the token's audience exists. Resource IDs from other organisations return `404`.

## 2b. Contracts – Authentication flow [P, method-independent]

Phone OTP is the first factor for everyone. A second factor is added only when the policy requires it (staff; production enforcement **OPEN, O17**). The flow is identical for every second-factor method: the method is hidden behind `SecondFactorVerifier`, and the client only echoes whatever challenge it is given.

```
POST /auth/otp/request            { phone | email, audience }                # exactly one identifier
  → 200 generic (no user enumeration; same body whether or not the identifier is known)

POST /auth/otp/verify             { phone | email, code, audience, device_name }     # audience must equal the one the OTP was requested for
  → 200 { status: "authenticated", token, token_type, abilities, user }                    # no second factor required
  → 200 { status: "second_factor_required",
          auth_challenge: { id, expires_at, method, payload? } }                           # NO token yet
  → 403 audience_not_available_yet | second_factor_not_configured | account_suspended
  → 422 otp_invalid | otp_expired      429 too_many_attempts     # a wrong audience returns the same otp_invalid as a wrong code

POST /auth/second-factor/verify   { auth_challenge_id, proof }
  → 200 { status: "authenticated", token, token_type, abilities, user }
  → 422 second_factor_invalid          429 too_many_attempts
  → 410 auth_challenge_expired (or already used)

POST /auth/second-factor/resend   { auth_challenge_id }          # only for methods that deliver a challenge; throttled
  → 200 { auth_challenge: { id, expires_at, method, payload? } }
```

Rules:
- **A token is issued only by one `TokenIssuer`, and only after every required factor has succeeded.** Phone OTP alone never yields a token when a second factor is required; `auth_challenge` is not a token and is rejected by every other endpoint.
- `auth_challenge.id` is an unguessable random identifier and is not a credential: it is bound to the user, audience and device name, expires quickly, is single use and attempt-limited (a failed limit invalidates it, forcing a new phone OTP).
- `method` is an opaque string supplied by the verifier (the method itself is OPEN, O17); `payload` is whatever that method needs the client to display or echo (it may be empty). The API does not interpret `proof`.
- **Email + OTP (alternative login identifier, [P] decided by the project owner 2026-12-09):** phone stays the default; `email` may be sent instead of `phone` (never both: `422`). Same code rules (6 digits, 5 min, 5 attempts, generic response, audience binding, single use). Emails are trimmed and lower-cased; `users.email` is unique case-insensitively and is set only by staff (`POST /admin/users`, `portak:bootstrap-super-admin --email`), never by the account owner, so an email cannot be claimed by someone else. A challenge row stores `identifier_type` (`phone`|`email`) and exactly one of `phone`/`email` (CHECK); the code hash binds the type and value, so a phone code can never verify an email login or vice versa. Rate limits, the resend cooldown and the one-active-challenge index are per identifier (+ audience). A successful email login sets `email_verified_at`, never `phone_verified_at`. Delivery goes through the separate `EmailOtpSender` contract (null driver only: no mail provider chosen). Staff still need the second factor after an email OTP. Fixed test code: `PORTAK_OTP_TEST_EMAILS`, same local/testing-only guard as phones.
- **OTP is bound to its audience:** `otp_challenges` stores the audience from `/otp/request`; `/otp/verify` requires an exact match on phone + audience. An OTP requested for one audience can never be verified for another; a mismatch yields the same `422 otp_invalid` as a wrong code, issues nothing and does not consume or reveal the original challenge. `device_name` is supplied at verify time and bound to the resulting `auth_challenge`.
- **Exact token abilities:** `TokenIssuer` issues exactly two abilities: `audience:<key>` and one of `second_factor:verified` (all required factors passed), `second_factor:bypassed` (development-only, doc 03 rule 11) or `second_factor:not_required`. It **never issues Sanctum's wildcard `*`**. Audience and assurance middleware compare the token's stored abilities exactly and reject wildcard, missing, duplicate or extra abilities (`403 token_invalid_abilities`).
- **Verifier state is server-side only:** anything a second-factor method needs between challenge and verification is persisted in the encrypted `auth_challenges.verifier_state`, loaded by challenge id at verification, and never read from the request. `payload` is display data for the client only and carries no trust; `second-factor/verify` accepts only `auth_challenge_id` and `proof`.
- `GET /auth/me` reports `second_factor: verified|bypassed|not_required`.
- Sensitive endpoints declare `second_factor.verified`; see doc 03 rule 11. A `bypassed` token must never satisfy it.
- **Atomicity [P]:** OTP verification+consumption and second-factor verification+completion are each one database transaction using a row lock (`FOR UPDATE`) plus a conditional state transition; concurrent requests with the same challenge can never both succeed or issue two tokens. Challenge states only move forward (`pending → completed|expired|failed`); resend, expiry, replacement and failed attempts never restore an invalidated challenge. If encrypted verifier state cannot be decrypted or is invalid, the challenge fails closed and no token is issued; client-supplied state is never used.
- Nothing in any response, log or audit record contains an OTP code, a second-factor proof or their hashes.

## 3. Contracts – Dynamic forms

```
GET   /customer/services                          list services available in the user's country
GET   /customer/services/{service}/form           published form version to render
POST  /customer/services/{service}/submissions    submit answers
GET   /customer/submissions/{id}                  own submission incl. the exact version used

GET   /admin/form-definitions                     list
POST  /admin/form-definitions                     create definition (+ draft v1)
GET   /admin/form-definitions/{id}/versions       list versions
POST  /admin/form-definitions/{id}/versions       new draft (clone of latest)
PUT   /admin/form-versions/{id}                   edit DRAFT only (fields/options/conditions)
POST  /admin/form-versions/{id}/publish           publish (immutable afterwards; audited)
POST  /admin/form-versions/{id}/archive
POST  /admin/form-versions/{id}/preview-validate  dry-run validation of sample answers
```

Form payload (read):
```json
{ "success": true, "data": {
  "definition": "import-clearance", "version": 4, "checksum": "sha256:…",
  "sections": [{ "key": "goods", "title": "Goods", "fields": [
    { "key": "hs_code", "type": "text", "label": "HS code", "required": true,
      "validation": { "pattern": "^[0-9]{6,10}$" },
      "visibility": null, "options": [] },
    { "key": "origin", "type": "select", "options": [{ "value": "CN", "label": "China" }] } ]}],
  "conditions": [{ "target": "field:license_no", "effect": "require",
      "expression": { "op": "eq", "left": { "field": "category" }, "right": "restricted" } }],
  "file_requirements": [{ "field": "invoice", "document_type": "commercial_invoice", "min": 1, "max": 3, "mime": ["application/pdf","image/jpeg"], "max_size_kb": 5120 }]
}}
```
Submission request: `{ "form_version": 4, "answers": { "hs_code": "850440", … }, "files": { "invoice": ["<file_id>"] } }`.
Rules: the server validates against **that exact version** (`422` with per-field `errors` keyed by field key), re-evaluates conditions server-side, rejects unknown keys, and stores `form_version_id` + checksum. A submission to an archived version is refused only for *new* submissions; existing ones stay valid forever.
Condition grammar: JSON AST with whitelisted operators (`eq, neq, in, gt, lt, and, or, not, filled`). No scripting.

## 3b. Contracts – Import entry paths, service selection, Bill of Lading and quotations

```
GET  /customer/import-paths                       the three paths with their request-type forms and available services

POST /customer/shipment-requests                  create DRAFT
     { "entry_path": "new_importer" | "already_shipped" | "already_purchased",
       "form_version": 3, "answers": {…}, "files": {…},
       "services": [ { "service": "sea_freight", "form_version": 2, "answers": {…} }, … ] }
PUT  /customer/shipment-requests/{id}             edit while draft / awaiting_customer
POST /customer/shipment-requests/{id}/submit
POST /customer/shipment-requests/{id}/cancel
GET  /customer/shipment-requests/{id}             status, selected services, quotation(s), B/L status

# Path 2 - Bill of Lading
POST /customer/shipment-requests/{id}/bill-of-lading   multipart: file + structured fields (bl_number, carrier, vessel, ports, ETA, containers)
PUT  /customer/bills-of-lading/{id}                    correct data / replace file (new version) while uploaded or rejected
GET  /customer/shipments/{id}/tracking                 tracking timeline
POST /admin/bills-of-lading/{id}/verify | /reject      { "reason" } on reject
POST /admin/shipments/{id}/tracking-events             manual event (departed, ETA change, arrived …)
GET  /broker/shipments/{id}/bill-of-lading             assigned broker only

# Quotations (all paths)
POST /admin/shipment-requests/{id}/quotes         build draft; Path 1 may reference "based_on_sourcing_quotation_id"
PUT  /admin/quotes/{id}                           edit draft
POST /admin/quotes/{id}/issue
GET  /customer/quotes/{id}
POST /customer/quotes/{id}/accept                 creates the shipment (convergence); NO wallet effect
POST /customer/quotes/{id}/reject                 { "reason" }
```

Path rules enforced by the server (stable error `code`s):
- `new_importer`: `services` must be omitted (scope derives from the quotation). *Step 09 (doc 14, D9-03): the sourcing record is created and assigned by staff, not at submit; partner routes are `/api/v1/china/*`.*
- `already_shipped`: submit is refused with `422 bill_of_lading_required` until a non-rejected B/L exists; requested services are optional/mandatory per O22.
- `already_purchased`: `422 no_services_selected` if the list is empty; every selected service must be available on this path and country, and each is validated against its own form version. The quotation contains only the selected services.
- Any path other than `new_importer` receives `409 sourcing_not_applicable` from sourcing endpoints.
- Acceptance is idempotent (`Idempotency-Key`); a second call returns the same shipment.

## 4. Contracts – China Partner (New Importer path only)

```
# customer – no separate sourcing endpoint: the request is created through
# POST /customer/shipment-requests with entry_path=new_importer (see 3b)
GET  /customer/sourcing-requests/{id}             read-only status of the sourcing step (partner price never shown unless Portak decides, O3)

# admin
POST /admin/sourcing-requests/{id}/assignments    { "partner_organization_id": "…" }   409 sourcing_not_applicable unless entry_path=new_importer
GET  /admin/sourcing-requests/{id}/quotations     partner quotation(s); one active assignment by default (O27)
# Portak's customer quotation is built through POST /admin/shipment-requests/{id}/quotes (see 3b)

# partner (acting org = china_partner)
GET  /partner/sourcing-assignments                only own assignments (masked customer)
GET  /partner/sourcing-assignments/{id}           specifications = masked form submission
POST /partner/sourcing-assignments/{id}/clarifications
POST /partner/sourcing-assignments/{id}/quotations   create draft
PUT  /partner/sourcing-quotations/{id}               edit draft
POST /partner/sourcing-quotations/{id}/submit        becomes immutable; revise = new version
POST /partner/sourcing-assignments/{id}/decline
```

## 5. Contracts – Transport company & fleet

```
# transport portal (acting org = transport_company)
CRUD /transport/vehicles
CRUD /transport/drivers                           (links a user to this company)
GET  /transport/jobs                              offered/assigned to this company
POST /transport/jobs/{id}/accept | /decline       [P] acts on this company's pending offer; accept = COMPANY acceptance of responsibility (final, no withdraw), not a driver acceptance; decline needs a reason
POST /transport/trips                             [P] { "job_id", "driver_id", "vehicle_id", "planned_start" }  → trip `pending_driver_response`. `vehicle_id` + `driver_id` together is a PROPOSAL; whether the vehicle must be assigned at the same time as the driver is OPEN (O46)
GET  /transport/trips/{id}/responses              [P] driver responses for this company's trip
PUT  /transport/trips/{id}/assignment             reassign truck/driver (audited, only before start)
GET  /transport/trips/{id}
GET  /transport/settlements | POST /transport/settlements/{id}/submit | /dispute

# driver app
GET  /driver/trips                                own assigned trips (each shows `status` and `response_status`)
POST /driver/trips/{id}/accept                    [P] driver accepts the task
POST /driver/trips/{id}/reject                    [P] { "reason"? } driver rejects the task
POST /driver/trips/{id}/counter-offer             [P] { "amount_minor", "currency_code", "note"? } driver submits a counter-price
POST /driver/trips/{id}/start                     [P] requires `driver_accepted` (self-assigned case OPEN, O45)
POST /driver/trips/{id}/stops/{stop}/arrive
POST /driver/trips/{id}/deliveries                delivery confirmation (+ geo, recipient, optional OTP)
POST /driver/deliveries/{id}/proof                multipart PoD files (signature/photo)

# admin
POST /admin/transport/jobs/{id}/offer             [P] { "organization_id": "…", "expires_at"?: "…" } – one pending offer per job; 409 if one is pending/accepted
POST /admin/transport/jobs/{id}/offers/{offer}/withdraw   [P] only while pending
POST /admin/transport/jobs/{id}/reassign          [P] only from `reassignment_required`; creates the next offer (or marks manual handling)
GET  /admin/transport/reassignment-queue          [P] jobs whose driver-assignment deadline expired
GET|PUT /admin/transport/settings/deadlines       [P] Admin only, audited: driver_assignment_minutes (proposed default 30, not client-confirmed); applies to new company acceptances only
POST /admin/transport/deliveries/{id}/accept | /reject
POST /admin/settlements/{id}/approve | /reject    finance maker-checker
```
Responses for a job expose `status`, `driver_assignment_deadline_at` (ISO-8601 UTC) and `seconds_remaining` so the Flutter app need not compute it. Errors: `409 offer_not_pending`, `409 offer_already_accepted`, `409 driver_assignment_deadline_expired`, `409 trip_not_awaiting_response`, `403` for a company that has no offer on the job. There is no public job board endpoint.
Validation: `driver_id` (and `vehicle_id` when supplied) must belong to the acting organisation and be available; `POST /transport/trips` is refused after `driver_assignment_deadline_at` and for any company other than the accepted one; a driver cannot be on two overlapping trips. A transport job exists only when inland transportation is in the shipment's scope (any entry path). Driver responses are accepted only from the trip's assigned driver; `counter-offer` validates a positive integer `amount_minor` and a currency code.
**No endpoints are defined (OPEN) for:** approving or rejecting a counter-price (O39/O40), re-assignment after a driver rejection (O41), or a driver response deadline (O42).

## 6. Contracts – Wallet, charges and deduction approvals

```
# customer
GET  /customer/wallet                              balances (derived)
GET  /customer/wallet/ledger
GET  /customer/charges?shipment_id=…
POST /customer/charges/{id}/approve                approves the FEE only → 200, NO deduction
GET  /customer/wallet/deduction-requests?status=pending
GET  /customer/wallet/deduction-requests/{id}      exact amount, currency, purpose, expires_at, payload_hash
POST /customer/wallet/deduction-requests/{id}/approve   { "auth": { "method": "otp", "code": "…" }, "payload_hash": "…" }  Idempotency-Key required
POST /customer/wallet/deduction-requests/{id}/reject
```
Responses and errors specific to money: `409 approval_expired | approval_already_used | payload_changed`, `402 insufficient_funds`, `422 reauth_failed`. Approving executes the debit **only** inside the same atomic transaction that consumes the approval; there is no separate "execute" endpoint callable by staff.
There is **no** admin/staff endpoint to approve, edit, delete or back-date approvals or ledger entries. Refunds: `POST /admin/finance/refund-requests` (maker) + `…/{id}/approve` (checker, different user) → creates a reversing ledger entry. Quotation acceptance (3b) is a separate endpoint and never touches the wallet.

## 7. Conventions to adopt in the foundation

- `Idempotency-Key` header on all money/approval POSTs.
- Pagination: `meta: { page, per_page, total }`; filtering via explicit query params.
- Error `code` values are stable and documented; messages are translated.
- `Accept-Language: ar|en` already supported.
- OpenAPI spec generated per module (tooling choice OPEN) and reviewed with the Flutter team before each phase.

## 2c. Contracts – Acting organisation and staff administration (Step 02B)

Middleware order: `auth:sanctum` → `token.audience[:key]` → `account.active` → `acting.organization` → `second_factor.verified` (where declared) → `permission:<key>`.

| Method & path | Notes |
|---|---|
| `GET /auth/context` | `{audience, acting_organization, available_organizations[], permissions[]}` for the current context |
| `PUT /auth/acting-organization` `{organization_id}` | switches this token only; 404 if not a live audience-valid member; 422 `acting_organization_not_applicable` for audiences without organisations; exactly-one eligible organisation is auto-selected at login |
| `DELETE /auth/acting-organization` | clears the selection |
| `GET/POST /admin/organizations`, `GET/PATCH /admin/organizations/{id}`, `POST …/{id}/activate\|suspend\|close` | staff_dashboard, permission-gated, mutations need `second_factor.verified` |
| `GET/POST /admin/organizations/{id}/memberships`, `POST /admin/memberships`, `POST /admin/memberships/{id}/suspend\|reactivate`, `DELETE /admin/memberships/{id}` | grant/revoke; 409 `membership_exists`, `last_super_admin`, `already_revoked`; 403 `permission_not_grantable` |
| `GET/POST /admin/users`, `GET /admin/users/{id}`, `POST /admin/users/{id}/suspend\|reactivate` | staff-created account shells (no self-registration, O47) |
| `GET /admin/roles`, `GET /admin/permissions` | read-only |
| `GET /org/members` (`org.member.read`); `POST /org/members/{id}/suspend\|reactivate`, `DELETE /org/members/{id}`, `PUT /org/members/{id}/role` `{role_key}` (`org.member.manage`) | Step 03: organisation-side management of EXISTING members, scoped to the acting organisation (foreign id → 404); no invitations (O47/O38). Chain: `auth:sanctum`, `token.audience`, `account.active`, `rls.session`, `acting.organization`, `permission` |

Step 03 error codes: `membership_not_found` (404), `last_organization_owner` (409), `membership_not_active` (409), `organization_context_required` (403).

New error codes: `acting_organization_required`, `acting_organization_invalid`, `acting_organization_not_applicable`, `permission_denied`, `permission_not_grantable`, `membership_exists`, `last_super_admin`, `invalid_status_transition`, `already_revoked`, `account_suspended`. Console: `portak:bootstrap-super-admin {phone}`, `portak:sync-roles`.


## Step 04 endpoints
| Endpoint | Notes |
|---|---|
| `GET /admin/audit-logs` (`audit.read`) | read-only, keyset paging (`before_id`), filters event/event_prefix/actor/subject/organization/from/to |
| `POST /files`, `GET /files/{id}`, `DELETE /files/{id}`, `GET /files/{id}/download-url` | authenticated; purposes are registered in `config/portak_files.php` |
| `GET /files/{id}/download` | signed URL only, 120 seconds, no bearer token (D4-04) |
| `GET /notifications`, `GET /notifications/unread-count`, `POST /notifications/{id}/read`, `POST /notifications/read-all` | the caller's own inbox |
| `GET /reference/countries`, `GET /reference/currencies` | public, cacheable |

Error codes: `file_not_found` (404), `file_purpose_unknown` (422), `file_purpose_not_allowed` (403), `file_upload_failed` (422), `file_too_large` (422), `file_type_not_allowed` (422), `file_infected` (422), `file_forbidden` (403), `notification_not_found` (404).

## Step 05 endpoints
Full list, error codes and the mapping to the Flutter readiness report: [doc 10](10-services-and-forms.md). Customer: `GET /customer/services`, `GET /customer/import-paths`, `GET /customer/services/{key}/form`, `POST /customer/services/{key}/submissions`, `GET /customer/submissions[/{id}]`, `PUT|DELETE /customer/submissions/{id}`, `POST /customer/submissions/{id}/submit`. Staff: `/admin/services…`, `/admin/forms…`, `/admin/form-versions/{id}[/publish|archive|preview]`, `GET /admin/form-submissions/{id}`.


## Step 06 endpoints
Shipment requests, quotations, fee rules and shipments: full list, error codes and the mapping to the Flutter readiness report in [doc 11](11-shipments-and-quotes.md). Customer: `/customer/shipment-requests` (create, services, forms, submit, cancel, quotes), `/customer/quotes/{id}` (+ `accept`, `reject`), `/customer/shipments`. Staff: `/admin/shipment-requests`, `/admin/quotes`, `/admin/fee-rules`, `/admin/shipments` (+ `advance`, `cancel`).

## Step 07 endpoints
Full list, states, error codes and the Flutter mapping: [doc 12](12-transport-and-clearance.md). Staff: `/admin/transport/jobs[/{id}]` (+ `offer`, `withdraw-offer`), `/admin/transport/settings`, `/admin/clearance-cases[/{id}]` (+ `assign`), `/admin/customs/licences` (+ `status`). Transport portal: `/transport/vehicles`, `/transport/drivers`, `/transport/jobs[/{id}]` (+ `accept`, `decline`, `assign`), `/transport/trips`. Driver app: `/driver/trips[/{id}]` (+ `accept`, `reject`, `start`, `deliver`). Broker: `/broker/cases[/{id}]` (+ `documents/{id}/review`, `duties`, `hold`, `resume`, `clear`). Customer: `GET /customer/shipments/{id}/clearance`, `POST …/clearance/documents`.

## Step 08 endpoints
Full list, states, error codes (`402 insufficient_funds`, `409 approval_expired|approval_already_used|payload_changed`, `422 reauth_failed`, `409 charges_outstanding`) and the Flutter mapping: [doc 13](13-wallet-payments-finance.md). Customer: `/customer/wallet`, `/customer/wallet/ledger`, `/customer/charges` (+ `approve`, `pay`), `/customer/wallet/deduction-requests` (+ `otp`, `approve` with `Idempotency-Key`, `reject`). Staff: `/admin/wallets`, `/admin/finance/{charges,deposits,refund-requests,settlements,summary}`. Transport portal: `/transport/settlements`.
