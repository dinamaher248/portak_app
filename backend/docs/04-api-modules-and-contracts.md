# 04 – API Module Structure & Contracts

Status: PROPOSED. Base path `/api/v1`. All responses use the foundation envelope (`success`, `message`, `data`, `meta?` / `code`, `errors?`). Validation → Form Requests; output → API Resources; logic → module services.

## 1. Module map

Existing placeholders (from Step 01): Auth, Users, Roles, Services, Shipments, Quotes, Payments, Finance, Documents, Drivers, Brokers, Storage, Notifications, **System** (implemented: health).
Added by the addendum (empty placeholders only): **Organizations, ChinaPartners, Transport, Forms, Wallet, Audit**.

| Module | Responsibility | Depends on |
|---|---|---|
| System | Health, version | – |
| Auth | Login/OTP/tokens, acting-organisation selection, MFA | Users |
| Users | Identity & profile | – |
| Organizations | Organisations, memberships, tenancy context | Users |
| Roles | Roles, permissions, policies registry | Organizations |
| Audit | Append-only audit trail | – |
| Services | Service catalogue, country availability | Forms |
| **Forms** | Definitions, versions, fields, options, conditions, submissions, validation engine | Storage |
| Shipments | Shipment requests, shipments, lifecycle, history | Forms, Services |
| Quotes | Customer quotes | Shipments, ChinaPartners |
| **ChinaPartners** | Partner profiles, sourcing requests/assignments/quotations | Organizations, Forms |
| Brokers | Customs brokers/agents, clearance tasks | Shipments |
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

| Prefix | Audience | Tenancy |
|---|---|---|
| `/api/v1/auth/*`, `/api/v1/health*` | public/any | – |
| `/api/v1/customer/*` | customer app | own records |
| `/api/v1/admin/*` | Portak staff | platform, permissioned |
| `/api/v1/partner/*` | China Partner portal | acting organisation = `china_partner` |
| `/api/v1/transport/*` | Transport company portal | acting organisation = `transport_company` |
| `/api/v1/driver/*` | Driver app | own trips |
| `/api/v1/broker/*` | Customs app | assigned work |

The acting organisation is chosen at login/switch and carried in the token, **never** from a request parameter. Resource IDs from other organisations return `404`.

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

## 4. Contracts – China Partner

```
# customer
POST /customer/sourcing-requests                  (wraps a form submission)
GET  /customer/sourcing-requests/{id}             status + Portak's customer quote (never partner price unless allowed)
POST /customer/customer-quotes/{id}/accept        accepts Portak's quote (no money movement)

# admin
POST /admin/sourcing-requests/{id}/assignments    { "partner_organization_id": "…" }
GET  /admin/sourcing-requests/{id}/quotations     compare partner quotations
POST /admin/customer-quotes                       build customer quote from a partner quotation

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
POST /transport/jobs/{id}/accept | /decline
POST /transport/trips                             { "job_id", "vehicle_id", "driver_id", "planned_start" }
PUT  /transport/trips/{id}/assignment             reassign truck/driver (audited, only before start)
GET  /transport/trips/{id}
GET  /transport/settlements | POST /transport/settlements/{id}/submit | /dispute

# driver app
GET  /driver/trips                                own assigned trips
POST /driver/trips/{id}/start
POST /driver/trips/{id}/stops/{stop}/arrive
POST /driver/trips/{id}/deliveries                delivery confirmation (+ geo, recipient, optional OTP)
POST /driver/deliveries/{id}/proof                multipart PoD files (signature/photo)

# admin
POST /admin/transport/jobs/{id}/offer             { "organization_id": "…" }
POST /admin/transport/deliveries/{id}/accept | /reject
POST /admin/settlements/{id}/approve | /reject    finance maker-checker
```
Validation: `vehicle_id` and `driver_id` must belong to the acting organisation and be available; a driver cannot be on two overlapping trips.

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
There is **no** admin/staff endpoint to approve, edit, delete or back-date approvals or ledger entries. Refunds: `POST /admin/finance/refund-requests` (maker) + `…/{id}/approve` (checker, different user) → creates a reversing ledger entry.

## 7. Conventions to adopt in the foundation

- `Idempotency-Key` header on all money/approval POSTs.
- Pagination: `meta: { page, per_page, total }`; filtering via explicit query params.
- Error `code` values are stable and documented; messages are translated.
- `Accept-Language: ar|en` already supported.
- OpenAPI spec generated per module (tooling choice OPEN) and reviewed with the Flutter team before each phase.
