# 02 – Proposed Database Architecture & ERD

Status: PROPOSED. PostgreSQL. Not yet migrated. Names are proposals.

## 1. Conventions

- Primary keys: UUID (`uuid` v7 preferred for index locality) – matches the legacy schema's UUID usage.
- Money: `amount_minor BIGINT` + `currency_code CHAR(3)` (legacy used `DECIMAL(12,2)` and a single default currency).
- Timestamps `timestamptz` (UTC). Translatable text in `jsonb` (`{"en": "...", "ar": "..."}`).
- Tenant-owned tables carry `organization_id` (FK `organizations`, indexed, first column of composite indexes).
- Status columns are `varchar` + `CHECK` or a PHP enum (not native PG enums, to keep migrations simple).
- Append-only tables (ledger, approvals, audit, published form versions) are protected by DB triggers that reject UPDATE/DELETE.

## 2. Domain overview (ERD)

```mermaid
erDiagram
    countries ||--o{ organizations : "country"
    currencies ||--o{ wallet_accounts : "currency"
    users ||--o{ organization_memberships : has
    organizations ||--o{ organization_memberships : has
    roles ||--o{ organization_memberships : grants
    roles ||--o{ role_permissions : has
    permissions ||--o{ role_permissions : in

    organizations ||--o| china_partner_profiles : "type=china_partner"
    organizations ||--o| transport_company_profiles : "type=transport_company"

    users ||--o{ wallet_accounts : owns
    wallet_accounts ||--o{ wallet_ledger_entries : records
    wallet_accounts ||--o{ wallet_deduction_requests : targets
    wallet_deduction_requests ||--o| wallet_deduction_approvals : "decided by"
    wallet_deduction_approvals ||--o| wallet_ledger_entries : "authorizes at most one"

    services ||--o{ service_form_bindings : uses
    form_definitions ||--o{ service_form_bindings : bound
    form_definitions ||--o{ form_versions : versions
    form_versions ||--o{ form_sections : has
    form_versions ||--o{ form_fields : has
    form_sections ||--o{ form_fields : groups
    form_fields ||--o{ form_field_options : offers
    form_versions ||--o{ form_conditions : rules
    form_fields ||--o{ form_file_requirements : requires
    form_versions ||--o{ form_submissions : "submitted against"
    form_submissions ||--o{ form_submission_values : holds
    form_submissions ||--o{ form_submission_files : attaches

    form_submissions ||--o| sourcing_requests : "request data"
    sourcing_requests ||--o{ sourcing_assignments : "assigned to"
    organizations ||--o{ sourcing_assignments : "china partner"
    sourcing_assignments ||--o{ sourcing_quotations : "priced by"
    sourcing_quotations ||--o{ sourcing_quotation_items : lists

    form_submissions ||--o| shipment_requests : "request data"
    shipment_requests ||--o| shipments : "converges into"
    shipments ||--o{ shipment_status_history : logs
    shipments ||--o{ charges : "fees/costs"
    charges ||--o{ charge_approvals : "customer approves fee"
    charges ||--o{ wallet_deduction_requests : "may be paid by"

    organizations ||--o{ vehicles : owns
    organizations ||--o{ transport_drivers : employs
    users ||--o| transport_drivers : "is"
    shipments ||--o{ transport_jobs : needs
    transport_jobs ||--o{ trips : "executed as"
    organizations ||--o{ trips : operates
    vehicles ||--o{ trips : assigned
    transport_drivers ||--o{ trips : assigned
    trips ||--o{ trip_stops : has
    trips ||--o{ delivery_confirmations : confirms
    delivery_confirmations ||--o{ proof_of_delivery_files : proves
    organizations ||--o{ settlements : "is paid via"
    settlements ||--o{ settlement_lines : itemizes
    trips ||--o{ settlement_lines : "billed in"
```

## 3. Entities by area

### 3.1 Identity, tenancy, authorization
| Table | Key columns | Notes |
|---|---|---|
| `users` | id, name, phone, email, password/otp fields, locale, status | Global identity; no company data on the row |
| `organizations` | id, type, name, legal_name, country_code, status, settings jsonb | `type` ∈ china_partner, transport_company, (later) customs_office |
| `organization_memberships` | user_id, organization_id NULL=platform, role_id, status | A user may hold different roles in different organisations; unique(user, org, role) |
| `roles` | id, key, scope (platform/organization/customer), name i18n | Seeded, system roles protected |
| `permissions` | id, key (e.g. `wallet.deduction.view`), description | Code-defined, seeded |
| `role_permissions` | role_id, permission_id | Admin can edit non-system roles only within guard rails (doc 03) |
| `audit_logs` | id, at, actor_user_id, acting_organization_id, action, subject_type/id, summary jsonb, request_id, ip | Append-only |

### 3.2 China Partner Management
| Table | Key columns | Notes |
|---|---|---|
| `china_partner_profiles` | organization_id PK/FK, contact info, specialties, payout/billing info ref, status | Profile of a `china_partner` organisation |
| `sourcing_requests` | id, customer_id, form_submission_id, status, country_code, created_at | The customer-facing request; its data lives in the form submission |
| `sourcing_assignments` | id, sourcing_request_id, partner_organization_id, assigned_by, status (assigned/clarification/quoted/declined/expired), due_at | Partner visibility derives from this table |
| `sourcing_clarifications` | id, assignment_id, author_user_id, message, files | Q&A between Portak and partner |
| `sourcing_quotations` | id, assignment_id, version, currency_code, total_minor, lead_time_days, valid_until, status (draft/submitted/withdrawn/accepted/rejected), submitted_by | Versioned; submitted quotations are immutable (a revision = new version) |
| `sourcing_quotation_items` | quotation_id, line_no, description, qty, unit_price_minor, spec_ref | |
| `customer_quotes` | id, sourcing_request_id, based_on_quotation_id, price lines, valid_until, status | Portak's own offer to the customer; separate from partner price |

### 3.3 Transport Company & Fleet Management
| Table | Key columns | Notes |
|---|---|---|
| `transport_company_profiles` | organization_id, commercial reg./licence refs, payout details ref, status | Verification state controls whether jobs can be offered |
| `vehicles` | id, organization_id, plate_number, type, capacity, status, documents | **Owned by one company**; unique(org, plate) |
| `transport_drivers` | id, organization_id, user_id, licence_no, licence_expiry, status | Driver belongs to **one company** at a time |
| `transport_jobs` | id, shipment_id, origin, destination, status, offered_to_organization_id, accepted_at | Work unit created from the shipment lifecycle |
| `trips` | id, organization_id, transport_job_id, vehicle_id, driver_id, status, planned/started/ended_at, assigned_by | Constraint: vehicle and driver must belong to `trips.organization_id` (composite FK) |
| `trip_stops` | trip_id, seq, type (pickup/dropoff), location, eta, arrived_at | |
| `delivery_confirmations` | id, trip_id, shipment_id, confirmed_by_driver_id, confirmed_at, recipient_name, otp_verified bool, geo | One per delivered shipment |
| `proof_of_delivery_files` | id, delivery_confirmation_id, kind (photo/signature/document), storage_path, checksum | Immutable once stored |
| `settlements` | id, organization_id, period_start/end, currency_code, gross_minor, adjustments_minor, net_minor, status (draft/submitted/approved/paid/disputed) | Company-level |
| `settlement_lines` | settlement_id, trip_id, amount_minor, kind (trip/penalty/bonus), note | Trip may appear in only one approved settlement |

### 3.4 Dynamic Form Engine
| Table | Key columns | Notes |
|---|---|---|
| `services` | id, key, country_code, name i18n, status | Catalogue of services/request types (all of them, not only Export) |
| `form_definitions` | id, key, name i18n, owner (platform), status | Logical form, e.g. "import-clearance" |
| `service_form_bindings` | service_id, form_definition_id, country_code, active_from | Each service independently binds its own form |
| `form_versions` | id, form_definition_id, version_no, status (draft/published/archived), schema_checksum, published_at, published_by | **Published = immutable** (trigger + app guard) |
| `form_sections` | id, form_version_id, key, title i18n, sort, visibility jsonb | |
| `form_fields` | id, form_version_id, section_id, key, type, label i18n, help i18n, required, sort, validation jsonb, visibility jsonb, default jsonb, sensitivity | `key` unique per version; type from a **whitelist** |
| `form_field_options` | id, field_id, value, label i18n, sort, active | Options may later reference master data (ports, countries) |
| `form_conditions` | id, form_version_id, target_type/id, effect (show/hide/require/optional), expression jsonb | Expression = whitelisted JSON grammar, **no code** |
| `form_file_requirements` | id, field_id, document_type, min/max_files, max_size, mime_whitelist, required_when jsonb | |
| `form_submissions` | id, form_version_id, subject_type/id, submitted_by, organization_id NULL, locale, status, answers jsonb, schema_checksum, submitted_at, revision | `form_version_id` FK is `RESTRICT`; a submission **never** moves to a newer version |
| `form_submission_values` | submission_id, field_key, value jsonb, normalized_text | Optional normalised copy for search/reporting |
| `form_submission_files` | id, submission_id, field_key, file_id, checksum | |
| `form_submission_revisions` | id, submission_id, revision, changed_by, answers jsonb, reason | Edits after submission create revisions; the original is kept |

Version-retention guarantee: a submission stores `form_version_id` **and** `schema_checksum`; published versions cannot be updated or deleted, so the exact form used can always be re-rendered.

### 3.5 Wallet & deduction approvals (D2)
| Table | Key columns | Notes |
|---|---|---|
| `currencies` | code, exponent, name i18n | |
| `wallet_accounts` | id, user_id, currency_code, status | unique(user, currency); no mutable balance of record |
| `wallet_ledger_entries` | id, wallet_account_id, direction (credit/debit), amount_minor (>0), currency_code, kind (deposit/deduction/refund/reversal/adjustment), reference_type/id, **deduction_approval_id NULL**, reverses_entry_id NULL, idempotency_key UNIQUE, created_at | **Append-only**. CHECK: `kind='deduction' ⇒ deduction_approval_id IS NOT NULL`; UNIQUE(`deduction_approval_id`) |
| `wallet_balances` (cache) | wallet_account_id, balance_minor, last_entry_id | Rebuildable from ledger; reconciled by a job |
| `charges` | id, shipment_id/subject, type (customs fee, tax, freight, service fee…), amount_minor, currency_code, status, created_by | The *fees* a customer can approve |
| `charge_approvals` | id, charge_id, customer_id, approved_at, … | **Approving fees only** – no money movement |
| `wallet_deduction_requests` | id, wallet_account_id, customer_id, amount_minor, currency_code, purpose, subject_type/id (charge/invoice/…), payload_hash, status (pending/approved/rejected/expired/cancelled/executed), requested_by, expires_at | Created by the system on behalf of a business event |
| `wallet_deduction_approvals` | id, deduction_request_id UNIQUE, customer_id, decision (approved/rejected), amount_minor, currency_code, payload_hash, auth_method, device_id, ip, user_agent, decided_at | **One record per deduction**, append-only; `payload_hash` must equal the request's |

Execution rule (single DB transaction, row lock on the account): verify approval exists, `decision=approved`, not expired, not used, payload hash and amount match, balance sufficient → insert one debit ledger entry referencing the approval → mark the request `executed` → write audit record. Any failure leaves no money movement.

### 3.6 Shipment core (shared lifecycle)
Evolves the legacy `shipments`/`shipment_status_history`/`documents`/`notifications` tables: `shipment_requests` (entry path + form submission), `shipments` (entry_path, status, parties, ports, warehouse, customs agent, country), `shipment_status_history`, `documents`. Costs move out of the shipment row into `charges` (§3.5). Detailed lifecycle in doc 06.

## 4. Key integrity rules

1. No UPDATE/DELETE on `wallet_ledger_entries`, `wallet_deduction_approvals`, `audit_logs`, published `form_versions` and their children (DB triggers + tests).
2. `trips.vehicle_id` and `trips.driver_id` must share `trips.organization_id` (composite foreign keys).
3. A `wallet_deduction_requests.customer_id` must own the `wallet_account`; the approver must equal that customer.
4. Ledger `currency_code` equals its account's currency.
5. Tenant tables always filtered by `organization_id`; cross-tenant tests mandatory.
6. Settlement lines reference only `delivered`, confirmed trips of the settling organisation.

## 5. Legacy mapping (reference only – no migration in this step)

| Legacy (`server/src/db/schema.sql`) | New |
|---|---|
| `roles`, `users.role_id` | `roles`, `permissions`, `organization_memberships` |
| `drivers` (single table, vehicle columns inline) | `transport_drivers` + `vehicles` under an organisation (Portak-internal fleet becomes an organisation – OPEN) |
| `customs_agents` | Customs/Brokers module (office modelling OPEN) |
| `wallets.balance`, `transactions` | `wallet_accounts` + append-only `wallet_ledger_entries` (+ cache) |
| `shipments.cost/customs_fee/customs_tax/additional_fees` | `charges` rows |
| `POST /wallet/pay-shipment` | Replaced by deduction request + approval flow |
| `audit_logs` | `audit_logs` (append-only, adds acting organisation) |
