# 01 – Architecture & Requirements

## 1. Scope

Portak Logistics is a logistics and customs-clearance platform, launching in **Sudan** and designed to be **multi-country-ready**. The backend is a Laravel **modular monolith** exposing a versioned JSON API (`/api/v1`) consumed by **separate role-based Flutter applications** (one app/portal per actor type). No microservices.

## 2. Confirmed addendum decisions

### D1 – China Partner (CONFIRMED)
- A China Partner has an **independent account and portal** inside the platform.
- It receives **sourcing requests**, reviews specifications, and **submits prices/quotations to Portak**.

### D2 – Wallet deductions (CONFIRMED)
- **Every wallet deduction requires its own explicit customer approval.**
- Approving fees/charges does **not** authorize a wallet deduction.
- Every deduction has **its own approval record and audit trail.**

### D3 – Transport companies (CONFIRMED)
- **Independent company accounts and portals.**
- Each company manages **its own trucks and drivers**.
- **[C] Portak has no trucks or drivers of its own, now or at launch.** All transport goes through contracted transport companies or independent drivers. No Portak fleet is built; the door stays open for later (R6).
- Support: assigning trucks/drivers to trips, delivery confirmation, proof of delivery, settlements.
- **Assignment rule (stated by the project owner, D3 addendum):** transport companies receive **sequential, targeted offers** – there is **no public bidding**. **Company acceptance** means the company accepted responsibility for the task and proceeds to driver assignment; it is final and does **not** mean any driver has accepted. After company acceptance a **driver-assignment deadline** starts: it is the company's deadline to assign a registered driver. If no driver is assigned before it expires, the task **returns to the office/reassignment workflow**. **The deadline is Admin-configurable through system settings; its default of 30 minutes is a proposed value [P] – not confirmed by the client.** A **driver response deadline** is a different thing and is OPEN (O42). Details: §10, [doc 07](07-foundation-alignment-and-open-items.md) R2, O30–O33, O39–O45.

### D4 – Dynamic forms (CONFIRMED)
- Required for **all services and request types**, not Export only.
- Each service has **independently configurable** fields and form definitions.
- Field types, options, validation, visibility, conditional logic, file requirements, **form versioning**.
- **Historical submissions retain the exact form version** used at submission time.

### D5 – Standing constraints (CONFIRMED)
- Laravel stays the backend; separate role-based Flutter apps are preserved.
- Multi-country-ready, starting with Sudan.
- **Admin configurability never bypasses financial integrity, authorization, security or audit.**

### D6 – Import entry paths (CONFIRMED)
There are exactly three Import entry paths, with distinct intake and workflows that converge into one shared shipment lifecycle where appropriate (details and the confirmed/proposed split in [doc 06](06-import-lifecycle.md)):
1. **New Importer – Not Purchased Yet:** the customer submits product specifications; Portak assigns the sourcing request to a China Partner; the China Partner provides the product price including delivery to the customer; Portak adds the applicable local costs and prepares the final customer quotation; the customer accepts or rejects it.
2. **Already Shipped – Not Arrived Yet:** the customer has already purchased and shipped the goods and uploads the Bill of Lading (B/L); Portak handles the remaining required procedures (shipment follow-up, customs clearance, applicable fees, inland transport) according to the requested service.
3. **Already Purchased – Select Required Services:** the customer selects only the services needed (e.g. sea freight, customs clearance, inland transportation, shipment insurance); the system builds the request and quotation from the selected services.

**Only the New Importer path involves the China Partner.** The other two paths neither require nor use it.

## 3. Actors and portals

| Actor | Organisation-scoped? | Portal / app | Summary |
|---|---|---|---|
| Customer | No (individual user; business customers OPEN) | **Customer mobile app** | Chooses an import entry path, uploads the B/L (Already Shipped), selects services (Already Purchased), accepts or rejects quotations, approves fees, approves wallet deductions, tracks shipments |
| Portak staff (admin, operations, finance, support, warehouse) | Platform level | **Staff/admin web dashboard** | Runs the platform; cross-organisation access is permission-gated and audited |
| Customs office / company (licence-holding broker + 2–3 staff) | **Yes – `customs_office` organisation** (R7) | **Customs/Broker mobile app** | Clearance work, costs, documents. The customer can choose an available office/company, or Portak (which may clear under its own licence – source and status not final, O37) |
| **China Partner** | **Yes – `china_partner` organisation** | **China Partner web portal** | Sees only New Importer sourcing requests assigned to it; submits quotations |
| **Transport company** (owner, dispatcher, accountant) | **Yes – `transport_company` organisation** | **Transport company web portal** | Manages fleet and drivers, takes trips, settlements |
| **Storage Partner** | **Yes – `storage_partner` organisation [P]** (web portal confirmed as part of the platform structure; the data model and roles are not designed, see O34) | **Storage Partner web portal** | Provides storage as a partner service; scope, assignment, pricing and relation to the warehouse concept OPEN (O34) |
| **Driver** | **Yes – belongs to one transport company; an independent driver is a one-person transport company (R8)** | **Drivers mobile app** | Executes assigned trips, confirms delivery, captures proof of delivery |

The legacy server already had customer, customs_agent, driver, warehouse_manager, employee and admin roles in a single flat `role` model with no organisations. The new model adds an **organisation (tenant) layer**.

## 4. Architectural principles

1. **Modular monolith** – modules under `app/Modules/<Module>`; they interact through services/contracts, not through each other's models.
2. **Thin controllers**; logic in injected services; validation in Form Requests (`ApiFormRequest`, deny-by-default `authorize()`); output through API Resources and `ApiResponse`.
3. **Schema only via migrations**; module-owned migrations auto-load.
4. **Versioned API** – `/api/v1`, breaking changes go to `/api/v2`.
5. **Security by default** – no fake auth, no fake payment success, restrictive CORS, no secrets in the repo.
6. **Everything user-facing is translatable** (`lang/{en,ar}`), Arabic/RTL first-class.
7. **Server is authoritative** – clients never decide authorization, form validity, amounts or approvals.

## 5. Tenancy and company-level data isolation (PROPOSED)

- Introduce **`organizations`** (types: `china_partner`, `transport_company`, `customs_office`; **reserved, not active:** `customer_company`, O4). Flag `is_platform_operated` (default false) marks an organisation run by Portak itself; Portak has **no own fleet** (R6), so it is first used for Portak as a customs provider (O37). A user belongs to the platform or to organisations via `organization_memberships` (with a role per membership).
- Every row owned by a company carries **`organization_id`** (trucks, drivers' company link, trips, settlements, quotations, etc.).
- **Three enforcement layers** (all required, none optional):
  1. **Query scope** – an `OrganizationScoped` model trait applies a global scope from the authenticated *acting organisation*; no un-scoped queries inside portal controllers.
  2. **Policies** – every model policy checks organisation membership *and* permission; there is no "admin of everything" shortcut inside a company portal.
  3. **Tests** – a mandatory cross-tenant test per endpoint: company B can never read/update/list company A's data (expects 404, not 403, to avoid leaking existence).
- **Defense in depth (approved R5, built in Step 03):** PostgreSQL Row-Level Security as a second barrier behind the application scope. Context reaches the database only through transaction-local `set_config('app.*', …, true)` from the live `ActingContext`; the runtime connects as a non-owner `NOBYPASSRLS` role. See `docs/08-postgres-roles-and-rls.md`.
- Platform staff may access organisations' data only with explicit permissions; every cross-organisation read of sensitive data is audited.
- File storage is namespaced per organisation; signed, expiring URLs; no public buckets.
- A China Partner sees **only** New Importer sourcing requests assigned to its organisation (no access to Already Shipped / Already Purchased requests, B/L documents or shipments) and, by default, **not the customer's identity** (Portak is the intermediary) – OPEN, see doc 07.

## 6. Multi-country readiness (PROPOSED)

- `countries` (ISO 3166-1), `currencies` (ISO 4217, exponent), `locales`; **Sudan / SDG / ar + en** seeded first.
- Country-scoped configuration instead of code branches: service availability, fee/tax rules, document requirements, forms, ports/border points, working calendar, payment methods.
- `country_code` on organisations, services, form definitions, warehouses, ports and customs offices; amounts are always stored with a **currency**, never assumed SDG.
- Time stored in UTC; display timezone per country/user.
- Adding a country = data + configuration + (rarely) a country adapter for customs/payment integrations behind interfaces.

## 7. Wallet and money rules (PROPOSED, implements D2)

1. Money is stored as **integer minor units + currency code** (no floats). 
2. Balances are **derived from an append-only ledger**; the cached balance is verified against it.
3. A deduction is possible only through **`wallet_deduction_requests` → `wallet_deduction_approvals` → ledger debit**, in that order.
4. The approval is bound to the exact **amount, currency, wallet, purpose and target** (via a canonical hash). If anything changes, the approval is void.
5. **One approval ↔ at most one ledger debit** (unique constraint). Approvals expire and are single-use.
6. Approving a fee quote / invoice (`charge approval`) is a **different record** and never creates a deduction. Accepting a **customer quotation** is a third, separate commercial decision and also moves no money.
7. Staff, admins and partner/transport users **cannot approve on behalf of a customer** and cannot create approvals. No admin override path exists.
8. The approval step requires strong customer re-authentication (OTP/PIN/biometric – method OPEN) and records device, IP, locale and time.
9. Reversals/refunds are new ledger entries linked to the original, with their own authorisation and audit; nothing is ever updated or deleted.
10. The legacy `POST /wallet/pay-shipment` (immediate debit of cost + fees) is **not carried over**.

## 8. Dynamic form engine (PROPOSED, implements D4)

- Every service and request type has a **form definition**; a definition has **immutable published versions**; submissions point at the exact version. The three import entry paths are request types with their own intake forms, and each selectable service (e.g. sea freight, customs clearance, inland transportation, shipment insurance) has its own independently configurable form.
- Fields have types (text, number, date, select, multi-select, boolean, file, country, port, …), options, validation rules, visibility, conditional logic, and file requirements.
- Conditions and validation are stored as **declarative JSON** (a small, whitelisted expression grammar). **No code or script is ever stored or evaluated.**
- The server validates every submission against the stored version; clients render from the same definition.
- Guard rails (admin configurability never bypasses integrity): form answers are **inputs, never authority** – fees, prices, taxes, approvals and wallet movements are never taken from answers; publishing a form is permissioned and audited; forms for services with financial impact can require a second approver (maker-checker – OPEN); personally sensitive fields can be flagged for restricted visibility and masking.

## 9. China Partner flow (PROPOSED, implements D1 – New Importer path only)

The China Partner participates only in **Path 1 – New Importer**:
customer submits product specifications → Portak reviews and **assigns the sourcing request to a China Partner organisation** → partner reviews specifications (may ask clarifications through Portak) → partner **submits the product price including delivery to the customer** (versioned, with validity) → Portak adds the applicable local costs and issues its **own customer quotation** (partner prices are not shown to customers unless Portak decides – OPEN) → customer accepts or rejects → acceptance converges into the shared shipment lifecycle ([doc 06](06-import-lifecycle.md)).

Paths 2 and 3 never create sourcing assignments; this is enforced in the data model, not only in code. Open points: meaning of "including delivery to the customer" (O20), one vs several partners per request (O27), post-acceptance procurement and payments (O25).
## 10. Transport company flow (assignment rule CONFIRMED; the data design below is PROPOSED; implements D3)

**[C as stated by the project owner]** Offers are sequential and targeted, never public. Company acceptance = the company takes responsibility and proceeds to driver assignment (final; **not** driver acceptance). The Admin-configurable driver-assignment deadline then applies to the company; on expiry the task returns to the office/reassignment workflow. **Proposed default: 30 minutes [P], not client-confirmed.**

**[P] Flow.** When inland transportation is in a shipment's scope (any entry path), the shipment lifecycle creates a **transport job** → Portak operations send it as an **offer to one transport company at a time** (`transport_job_offers`) → if the company declines or the offer lapses, operations (or a configured order) offer it to the next company → on **company acceptance (final)** the job moves to `awaiting_driver_assignment` and the **driver-assignment deadline** starts → the company **assigns one of its own registered drivers (and, if required, a vehicle – whether both must be assigned together is OPEN, O46)** to a **trip** before the deadline → the trip is `pending_driver_response` and the **assigned driver can accept, reject, or submit a counter-price offer** → on expiry of the assignment deadline with no driver assigned, the job moves to `reassignment_required` and appears in the office queue (operations decide: re-offer to another company or handle manually; the company's acceptance is recorded as lapsed, not deleted) → once the driver has accepted, the driver executes: pickup, in transit, **delivery confirmation** with **proof of delivery** (photos, signature, recipient, optional OTP, geolocation) → delivery accepted → **settlement** for the company (lines per trip, deductions/penalties documented, approved by Portak finance, payout recorded in the ledger). Shipment bidding is explicitly **out of scope**. A driver always belongs to a transport company; an **independent driver is a one-person `transport_company` organisation** that can self-assign (R8) – there is no separate `independent_driver` organisation type.

**OPEN (not decided, not invented here):** who approves a driver's counter-price (O39); what happens when a counter-price is rejected (O40); what happens after a driver rejects, including whether the company may assign another driver immediately or Office Staff must intervene (O41); the driver response deadline (O42); the effect of a counter-price on the quoted price, charges and settlement (O43); whether `transport_assigned` requires driver acceptance (O44); the response step for self-assigned independent drivers (O45); whether a vehicle must be assigned at the same time as the driver (O46).

## 11. Cross-cutting requirements

- **Audit:** append-only `audit_logs` for security- and money-relevant actions (who, acting organisation, action, subject, before/after summary, request id, IP). Wallet, approvals, form publishing, role changes and settlements are always audited.
- **Idempotency** keys on money and approval endpoints.
- **Rate limiting** stricter on OTP/approval endpoints.
- **Authentication (approved, R9):** external users log in with phone + OTP; internal Portak staff log in with phone + OTP plus a second-factor hook (the second-factor method is OPEN, O17). **One token/session system for every app:** Laravel Sanctum personal access tokens carrying an app audience; no separate password or session scheme. **Platform structure (confirmed by the project owner):** three mobile apps – Portak Customer, Portak Drivers, Customs/Broker – and **web-only** access for transport companies, China Partners, Storage Partners and internal Portak staff (staff/admin web dashboard). **Whether these are four separate web portals or sections of one shared web platform is NOT decided (O48);** the audience keys and any separate deployments are proposals, not business decisions. No other mobile apps exist. **Audience ≠ role ≠ membership:** the audience says *which app/portal the token is for*; the role says *what the user may do*; the organisation membership says *which company the user acts for*. All three are checked independently (doc 03 rule 10).
- **Notifications** (push/SMS/e-mail) are event-driven, translatable, and never carry secrets.
- **Observability:** request id on every response and log line (already in foundation).
- **Soft deletes** only where history is not legally or financially relevant; financial records and form versions are never deleted.
