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

    users ||--o{ shipment_requests : submits
    form_submissions ||--o| shipment_requests : "intake data"
    shipment_requests ||--o{ shipment_request_services : "services in scope"
    services ||--o{ shipment_request_services : "scope"
    services ||--o{ service_entry_paths : "allowed on path"
    shipment_request_services ||--o| form_submissions : "service form"

    shipment_requests ||--o| sourcing_requests : "ONLY new_importer"
    sourcing_requests ||--o{ sourcing_assignments : "assigned to"
    organizations ||--o{ sourcing_assignments : "china partner"
    sourcing_assignments ||--o{ sourcing_quotations : "priced by"
    sourcing_quotations ||--o{ sourcing_quotation_items : lists

    shipment_requests ||--o{ bills_of_lading : "required for already_shipped"
    bills_of_lading ||--o{ bl_containers : lists
    bills_of_lading ||--o{ shipment_tracking_events : "tracked by"

    shipment_requests ||--o{ customer_quotes : "quoted by"
    customer_quotes ||--o{ customer_quote_lines : itemizes
    sourcing_quotations ||--o{ customer_quote_lines : "source for new_importer only"
    customer_quotes ||--o| customer_quote_decisions : "accepted or rejected"
    customer_quotes ||--o| shipments : "acceptance converges into"
    shipment_requests ||--o| shipments : origin
    shipments ||--o{ shipment_services : "in scope"
    shipments ||--o{ shipment_tracking_events : tracked
    shipments ||--o{ bills_of_lading : holds
    shipments ||--o{ shipment_status_history : logs
    shipments ||--o{ charges : "fees/costs"
    charges ||--o{ charge_approvals : "customer approves fee"
    charges ||--o{ wallet_deduction_requests : "may be paid by"

    organizations ||--o{ vehicles : owns
    organizations ||--o{ transport_drivers : employs
    users ||--o| transport_drivers : "is"
    shipments ||--o{ transport_jobs : needs
    transport_jobs ||--o{ trips : "executed as"
    transport_jobs ||--o{ transport_job_offers : "offered via"
    organizations ||--o{ customs_licences : holds
    organizations ||--o{ shipment_service_providers : "chosen as provider"
    organizations ||--o{ transport_job_offers : receives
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
| `organizations` | id, type, name, legal_name, country_code, status, is_platform_operated bool default false, settings jsonb | `type` ∈ china_partner, transport_company, customs_office; **reserved (unused): customer_company (O4)**. An independent driver is a transport_company with one member (R8). A customs company is a `customs_office` (R7) |
| `customs_licences` **[P]** | id, organization_id, holder_user_id, licence_no, issuing_authority, country_code, valid_from, valid_to, status (`pending`/`active`/`suspended`/`expired`), source (`own`/`rented`/`internal`), document_id | One licence is held by one broker. An office is selectable and can clear shipments only with an `active`, unexpired licence. Portak's own licence may be `pending` (O37) |
| `shipment_service_providers` **[P]** | id, shipment_service_id, organization_id, selected_by, status | Customer's choice of customs provider on the `customs_clearance` service line; pricing per provider OPEN (O36) |
| `organization_memberships` | user_id, organization_id NULL=platform, role_id, status | A user may hold different roles in different organisations; unique(user, org, role) |
| `roles` | id, key, scope (platform/organization/customer), name i18n | Seeded, system roles protected |
| `permissions` | id, key (e.g. `wallet.deduction.view`), description | Code-defined, seeded |
| `role_permissions` | role_id, permission_id | Admin can edit non-system roles only within guard rails (doc 03) |
| `audit_logs` | id, at, actor_user_id, acting_organization_id, action, subject_type/id, summary jsonb, request_id, ip | Append-only |

### 3.2 China Partner Management (New Importer path only)
| Table | Key columns | Notes |
|---|---|---|
| `china_partner_profiles` | organization_id PK/FK, contact info, specialties, payout/billing info ref, status | Profile of a `china_partner` organisation |
| `sourcing_requests` | id, shipment_request_id UNIQUE, entry_path (fixed `new_importer`), status, created_at | Created only for Path 1. Composite FK `(shipment_request_id, entry_path)` → `shipment_requests(id, entry_path)` plus `CHECK (entry_path = 'new_importer')` makes a sourcing record impossible for any other path. Specifications live in the request's form submission |
| `sourcing_assignments` | id, sourcing_request_id, partner_organization_id, assigned_by, status (assigned/clarification/quoted/declined/expired), due_at | Partner visibility derives from this table. PROPOSED: at most one active assignment per sourcing request (partial unique index); reassignment closes the old one (competing partner quotes are OPEN, O27) |
| `sourcing_clarifications` | id, assignment_id, author_user_id, message, files | Q&A between Portak and partner |
| `sourcing_quotations` | id, assignment_id, version, currency_code, total_minor, goods_price_minor NULL, delivery_to_customer_minor NULL, delivery_terms NULL, lead_time_days, valid_until, status (draft/submitted/withdrawn/accepted/rejected), submitted_by | `total_minor` is the product price **including delivery to the customer** (CONFIRMED). The breakdown columns and `delivery_terms` (destination/Incoterm) are PROPOSED pending O20. Versioned; submitted quotations are immutable (a revision = new version) |
| `sourcing_quotation_items` | quotation_id, line_no, description, qty, unit_price_minor, spec_ref | |

### 3.3 Transport Company & Fleet Management
| Table | Key columns | Notes |
|---|---|---|
| `transport_company_profiles` | organization_id, commercial reg./licence refs, payout details ref, status | Verification state controls whether jobs can be offered |
| `vehicles` | id, organization_id, plate_number, type, capacity, status, documents | **Owned by one company**; unique(org, plate) |
| `transport_drivers` | id, organization_id, user_id, licence_no, licence_expiry, status | Driver belongs to **one company** at a time |
| `transport_jobs` | id, shipment_id, origin, destination, status (`pending_offer`/`offered`/`awarded`/`driver_assigned`/`reassignment_required`/`cancelled`) **[P]**, awarded_offer_id NULL, driver_deadline_at NULL, reassignment_count | Work unit created from the shipment lifecycle, **only when inland transportation is in the shipment's scope**. Replaces the single `offered_to_organization_id`/`accepted_at` columns, which cannot hold a sequence of offers |
| `transport_job_offers` **[P]** | id, transport_job_id, organization_id, sequence_no, status (`pending`/`accepted`/`declined`/`expired`/`withdrawn`/`lapsed`), offered_by, offered_at, expires_at NULL, responded_at, decline_reason, driver_deadline_at NULL | **Sequential targeted offers.** Partial UNIQUE: at most one `pending` offer per job; at most one `accepted` per job; `accepted` is final (no transition back). `lapsed` = accepted but no driver before the deadline. Append-only history; no public/bid fields by design |
| `transport_task_deadline_settings` **[P]** | id, scope (global/country/organization NULL), driver_assignment_minutes (default **30**), offer_response_minutes NULL | Configurable deadline. Config changes are audited and apply to **new** awards only; the deadline is copied to `transport_job_offers.driver_deadline_at` at acceptance so later changes never alter running offers |
| `trips` | id, organization_id, transport_job_id, vehicle_id, driver_id, status, planned/started/ended_at, assigned_by | Constraint: vehicle and driver must belong to `trips.organization_id` (composite FK) |
| `trip_stops` | trip_id, seq, type (pickup/dropoff), location, eta, arrived_at | |
| `delivery_confirmations` | id, trip_id, shipment_id, confirmed_by_driver_id, confirmed_at, recipient_name, otp_verified bool, geo | One per delivered shipment |
| `proof_of_delivery_files` | id, delivery_confirmation_id, kind (photo/signature/document), storage_path, checksum | Immutable once stored |
| `settlements` | id, organization_id, period_start/end, currency_code, gross_minor, adjustments_minor, net_minor, status (draft/submitted/approved/paid/disputed) | Company-level |
| `settlement_lines` | settlement_id, trip_id, amount_minor, kind (trip/penalty/bonus), note | Trip may appear in only one approved settlement |

### 3.4 Dynamic Form Engine
| Table | Key columns | Notes |
|---|---|---|
| `services` | id, key, kind (`request_type` \| `fulfilment_service`), country_code, name i18n, status | Catalogue of request types (the three import paths) and fulfilment services (e.g. sea freight, customs clearance, inland transport, shipment insurance, shipment follow-up, sourcing). Keys are PROPOSED; a service becomes `active` only when its fulfilment capability is released |
| `form_definitions` | id, key, name i18n, owner (platform), status | Logical form, e.g. "import-clearance" |
| `service_form_bindings` | service_id, form_definition_id, country_code, active_from | Each service independently binds its own form |
| `service_entry_paths` | service_id, entry_path, mode (`selectable` \| `default_included` \| `derived` \| `not_available`) | Which services a path may offer, e.g. Path 3 `selectable`; Path 1 `derived` from the quotation; Path 2 per requested service (O22). PROPOSED |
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

### 3.6 Shipment requests, service selection and quotations (all three paths) – PROPOSED
| Table | Key columns | Notes |
|---|---|---|
| `shipment_requests` | id, customer_id, **entry_path** (`new_importer` \| `already_shipped` \| `already_purchased`), status, country_code, form_submission_id, submitted_at | One per customer request. `UNIQUE (id, entry_path)` supports the path-guard foreign keys |
| `shipment_request_services` | id, shipment_request_id, service_id, form_submission_id NULL, selected_by (customer \| system \| operations), status | Path 3: the customer's selections, each with its own form submission. Path 2: the requested services. Path 1: derived from the quotation lines |
| `customer_quotes` | id, shipment_request_id, version, currency_code, total_minor, valid_until, status (draft/issued/accepted/rejected/expired/superseded), issued_by | Portak's offer to the customer, **for every path**. Separate from any partner price |
| `customer_quote_lines` | quote_id, line_no, service_id NULL, kind (goods_and_delivery / local_cost / freight / clearance / transport / insurance / other), description, amount_minor, source (`partner_quotation` \| `fee_rule` \| `manual`), source_ref | Path 1 includes the accepted partner quotation as a line (`partner_quotation`); Paths 2/3 never reference one |
| `customer_quote_decisions` | id, quote_id UNIQUE, customer_id, decision (accepted/rejected), reason NULL, decided_at, device, ip | Append-only. **Moves no money** and creates no wallet records |
| `fee_rules` | id, country_code, service_id, code, calculation (fixed / percentage / whitelisted tiered), currency_code, active_from/to | Source of local-cost and service-fee lines. PROPOSED; scope and estimate-vs-binding behaviour OPEN (O21) |

### 3.7 Shipments, Bill of Lading and tracking (shared core) – PROPOSED
Evolves the legacy `shipments`, `shipment_status_history`, `documents` and `notifications` tables.

| Table | Key columns | Notes |
|---|---|---|
| `shipments` | id, tracking_number, customer_id, entry_path, shipment_request_id, accepted_quote_id UNIQUE, country_code, status, warehouse_id, customs_agent_id | One table for all paths. `UNIQUE (accepted_quote_id)` = at most one shipment per accepted quote. Cost columns of the legacy table move to `charges` |
| `shipment_services` | shipment_id, service_id, status (`pending` / `active` / `done` / `not_in_scope`), fulfilment_status | The **scope**. Drives which lifecycle stages apply (doc 06 §7) |
| `shipment_status_history` | id, shipment_id, from_status, to_status, actor, reason, at | Append-only |
| `bills_of_lading` | id, shipment_request_id, shipment_id NULL, version, bl_number, carrier, vessel, voyage, port_of_loading, port_of_discharge, etd, eta, consignee, file_id, checksum, status (uploaded/under_review/verified/rejected), rejection_reason, verified_by, verified_at | **Required for `already_shipped`** (enforced in app + submission guard); also attachable for other paths. Verified files are immutable; replacements are new versions |
| `bl_containers` | bill_of_lading_id, container_no, type, seal_no | |
| `shipment_tracking_events` | id, shipment_id NULL, shipment_request_id NULL, bill_of_lading_id NULL, type (departed/transshipment/eta_changed/arrived/…), location, occurred_at, source (`manual` \| `carrier_api`), recorded_by | Append-only timeline shown to the customer. **Gap fixed [P]:** an `already_shipped` request is tracked **before** any shipment exists, so `shipment_id` is nullable and `shipment_request_id` is set; CHECK that at least one of the two is present |
| `charges`, `charge_approvals` | see 3.5 | Created from accepted quote lines and later events |
| `documents` | id, subject_type/id, document_type, file_id, uploaded_by, status | Generic documents; B/L has its own table because of verification and tracking |

## 4. Key integrity rules

1. No UPDATE/DELETE on `wallet_ledger_entries`, `wallet_deduction_approvals`, `audit_logs`, published `form_versions` and their children (DB triggers + tests).
2. `trips.vehicle_id` and `trips.driver_id` must share `trips.organization_id` (composite foreign keys).
3. A `wallet_deduction_requests.customer_id` must own the `wallet_account`; the approver must equal that customer.
4. Ledger `currency_code` equals its account's currency.
5. Tenant tables always filtered by `organization_id`; cross-tenant tests mandatory.
6. Settlement lines reference only `delivered`, confirmed trips of the settling organisation.
7. **Path guard:** `sourcing_requests` can exist only for `entry_path = 'new_importer'` (composite FK + CHECK). Paths 2 and 3 can never have sourcing records.
8. **B/L guard:** an `already_shipped` request cannot leave `draft` without at least one non-rejected `bills_of_lading` row; `UNIQUE (carrier, bl_number)` among non-rejected rows (rule to confirm with operations, O23).
9. **Scope guard (Paths 2 and 3):** a `customer_quote_lines` row with a `service_id` must reference a service in the request's `shipment_request_services` (Path 3 quotes contain only selected services). **Path 1 is the exception by direction of derivation:** its `shipment_request_services` rows are *derived from* the quotation lines (see the table above), so the guard does not apply there; the Path 1 invariant is rule 7 plus `selected_by = 'system'`.
10. **One shipment per accepted quote** (`shipments.accepted_quote_id` UNIQUE) and quotes are immutable once issued (changes = new version).
11. `customer_quote_decisions` cannot reference or create wallet/ledger rows; money moves only through deduction approvals.
12. **[P] Transport offer guard:** one `pending` and at most one `accepted` offer per `transport_job`; a trip may only be created for the organisation of the job's accepted offer and before `driver_deadline_at`; `trips.organization_id` = accepted offer's `organization_id`. Expiry is processed by a scheduled job that is idempotent and audited; a late driver assignment after expiry is refused (`409`).

## 5. Legacy mapping (reference only – no migration in this step)

| Legacy (`server/src/db/schema.sql`) | New |
|---|---|
| `roles`, `users.role_id` | `roles`, `permissions`, `organization_memberships` |
| `drivers` (single table, vehicle columns inline) | `transport_drivers` + `vehicles` under an organisation (no Portak-internal fleet, R6: legacy drivers move into external companies or one-person independent-driver companies) |
| `customs_agents` | `customs_office` organisations + `customs_licences` + memberships (R7); Brokers module |
| `wallets.balance`, `transactions` | `wallet_accounts` + append-only `wallet_ledger_entries` (+ cache) |
| `shipments.cost/customs_fee/customs_tax/additional_fees` | `charges` rows |
| `POST /wallet/pay-shipment` | Replaced by deduction request + approval flow |
| `audit_logs` | `audit_logs` (append-only, adds acting organisation) |
| `shipments.status` (`pending`, `assigned_driver`, `in_transit`, …) | Request-level statuses before acceptance; `assigned_driver → transport_assigned`, `in_transit → inland_in_transit`; new `procurement`, `international_transit`, `arrived`, `closed` (doc 06 §7) |
| `shipments.source_port`, `destination` | Ports/locations from the request forms and `bills_of_lading` |
