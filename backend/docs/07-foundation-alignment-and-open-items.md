# 07 – Foundation Alignment & Open Items

## 1. Does the Step 01 foundation need changes?

The existing foundation is **compatible**; nothing is rewritten. Changes made in this commit are deliberately minimal and non-business:

| Change | Why | Type |
|---|---|---|
| `config/portak.php`: add `default_country`, `default_currency`, `supported_countries` | Multi-country-ready from day one (Sudan / SDG) | Config only |
| `.env.example`: matching `PORTAK_DEFAULT_COUNTRY`, `PORTAK_DEFAULT_CURRENCY`, `PORTAK_SUPPORTED_COUNTRIES` | Document new variables | Config only |
| New empty module placeholders: `Organizations`, `ChinaPartners`, `Transport`, `Forms`, `Wallet`, `Audit` (`.gitkeep`) | Reserve the module boundaries decided in the addendum | Structure only |
| `app/Modules/README.md`, `backend/README.md`: point to `docs/` and list new modules | Keep docs consistent | Docs |

Foundation-level items **needed soon, not implemented now** (scheduled in the roadmap):

1. **Acting-organisation context** in auth (token claim) and an `OrganizationScoped` trait + base policy – Phase 1 Step 03.
2. **Append-only guard** helper for migrations (trigger creation) – first used by Audit/Wallet/Forms.
3. **`Idempotency-Key` middleware** for money/approval endpoints – Phase 4 (earlier if auth needs it).
4. **Money value object** (minor units + currency) and **Locale-aware translatable casts** (`jsonb` i18n) – Phase 2/4.
5. **Pagination/meta conventions** in `ApiResponse` – with the first list endpoint.
6. **Cross-tenant test base class** – Step 03.
7. Replace the sandbox-only assumption that tests use SQLite: add a CI job running tests on **PostgreSQL** before any trigger/RLS/jsonb feature lands (SQLite cannot validate those).
8. **Entry-path strategy contract** (`ShipmentIntake`) and **`QuoteLineSource` contract** – Phase 3, defined before any path is built.
9. Audience-prefixed route files per portal (`customer`, `driver`, `broker`, `transport`, `partner`, `storage`, `admin` – see doc 04 §2) – module `Routes/` can already host them; the loader may need a convention update at Step 02.

Import-path correction (this commit): **no foundation code change is needed.** The `Shipments`, `Quotes`, `Services`, `ChinaPartners` and `Forms` placeholders already cover the design; no new module folders were added.

Not changed on purpose: the `/api/v1` prefix, response envelope, exception rendering, locale handling, CORS policy, health endpoints, tests.

## 2. Legacy findings to address before cut-over (not touched)

- Hardcoded JWT fallback secrets in `server/src/utils/jwt.js`.
- `debug_otp` returned by `/send-otp` outside production.
- Immediate wallet debit in `POST /wallet/pay-shipment` (conflicts with D2 – not to be ported).
- `zipFile.zip` (≈25 MB) committed to the repository.
- Flat role model and single-table `drivers` without organisation ownership.

## 3. Resolved decisions

| # | Decision | Resolution |
|---|---|---|
| R3 | Office Staff role (formerly O35) | **Approved:** `operations` is the Office Staff role (display name "Office Staff") and owns the transport reassignment queue |
| R4 | Deduction approval re-authentication (formerly O7) | **Approved:** PIN baseline per approval, OTP step-up above a threshold or on a new device; thresholds/expiry stay OPEN (O8) |
| R5 | PostgreSQL RLS (formerly O11) | **Approved:** application-level isolation everywhere plus RLS on high-risk tables (wallet, quotations, settlements, documents); designed in Step 03 |
| R6 | Portak's own fleet (formerly O6) | **Confirmed by the client:** Portak has no trucks or drivers now or at launch; all transport via contracted companies or independent drivers; no Portak fleet is built, door kept open (`is_platform_operated` flag) |
| R7 | Customs providers (formerly O5) | **Confirmed facts:** customs offices exist; one broker holds the licence; an office has 2–3 staff; the customer may choose an available office/company or Portak (own licence, source not final). **Approved model:** `customs_office` organisation with `customs_licences`, roles `customs_broker` + `customs_staff`, Portak as one provider |
| R8 | Independent drivers (formerly O29) | **Confirmed fact:** independent drivers exist. **Approved model:** an independent driver is a one-person `transport_company` organisation that can self-assign; **no separate `independent_driver` organisation type**; same offer, trip and settlement flow |
| R9 | Login and tokens (part of O38) | **Approved:** external users phone + OTP; internal Portak staff phone + OTP with a second-factor hook; **one** token/session system (Sanctum personal access tokens with app audience) for all apps; no password flow. The second-factor **method and production enforcement policy** stay OPEN (O17). **Proposed contract [P]:** audience-bound OTP, pending `auth_challenge` with server-side encrypted verifier state, `POST /auth/second-factor/verify`, exact two-ability tokens (no wildcard), method-independent (doc 04 §2b). Step 02 split into 02A (authentication) and 02B (acting organisation) |
| R2 | Transport assignment model | **Stated by the project owner:** sequential targeted offers, no public bidding; **company acceptance** = the company accepted responsibility and proceeds to driver assignment (final; not driver acceptance); after it the driver-assignment deadline starts (the company's deadline to assign a registered driver); on expiry the task returns to the office/reassignment workflow. **Admin-configurable through system settings; the 30-minute default is a proposed value [P], not client-confirmed.** After assignment the driver can accept, reject or submit a counter-price offer (details OPEN, O39–O45). The offer/expiry/response data design is [P] |
| R1 | Definition of the three Import entry paths (formerly O1) | **Confirmed by the product owner:** New Importer – Not Purchased Yet; Already Shipped – Not Arrived Yet; Already Purchased – Select Required Services. Documented in [doc 06](06-import-lifecycle.md). Only New Importer uses the China Partner |

## 4. OPEN decisions

| # | Topic | Options / note |
|---|---|---|
| O2 | Customer visibility for China Partners | Default proposal: masked (Portak is the intermediary) |
| O3 | Are partner prices ever shown to customers? | Default proposal: no |
| O4 | Business customers (company accounts) | **Client has not answered.** Working assumption [P, not a rule]: individual customers at launch; `customer_company` reserved; nullable organisation in the acting context. Change would be additive (Step 03) |
| O8 | Approval expiry window and who may create requests | e.g. minutes–hours; system events only (proposal) |
| O9 | Refund/reversal authorisation | Maker-checker on finance side (proposal); does the customer re-approve? |
| O10 | Form publishing governance | Maker-checker for forms of services with financial impact |
| O12 | Money storage standard | Minor-unit integers (proposal) |
| O13 | Settlement rules | Rate cards, penalties, payout cycle, currency, disputes |
| O14 | Proof-of-delivery standard | Mandatory elements (photo, signature, OTP, geo) per country/service |
| O15 | Payment gateways / mobile-money providers in Sudan | Needed for deposits (Phase 4) |
| O16 | Gate: must payment authorisation precede clearance? | Per service configuration |
| O17 | Second-factor method and production enforcement for platform roles | Method (authenticator app, SMS/WhatsApp code, hardware key) and whether/when enforcement is mandatory in production. 02A ships only the `SecondFactorVerifier` interface and a development-stage behaviour that is limited to local/testing environments; **the production enforcement policy is OPEN** |
| O18 | OpenAPI tooling and contract review with Flutter team | |
| O19 | Data retention & privacy requirements (Sudan and future countries) | |
| O20 | Meaning of "product price including delivery to the customer" (Path 1) | Delivery point/Incoterm, which segments the partner price covers, whether a breakdown is stored/visible |
| O21 | Local costs in the customer quotation | Estimate vs binding; handling of customs duties assessed later (new charge + approval?); fee-rule scope |
| O22 | Path 2 quotation and mandatory services | Is an upfront quotation required or only charges as they arise? Which services are default (follow-up, clearance) vs optional (inland transport)? |
| O23 | B/L verification and tracking | Verifier and SLA, mandatory B/L fields, supporting documents, duplicate rule, B/L release types, manual vs carrier-API tracking |
| O24 | Path 3 service catalogue and rules | Initial catalogue beyond the four examples, dependencies/exclusions between services, amendments after acceptance, auto-issued vs reviewed quotations, manual-fulfilment workflow (e.g. insurance) |
| O25 | Path 1 after acceptance | Who pays the supplier and when, partner progress updates, who uploads the B/L, partner remuneration/settlement |
| O26 | Quotation lifecycle | Validity, expiry, rejection reasons, renegotiation/counter-offer, re-issue |
| O27 | One vs several China Partners per sourcing request | Default proposal: one active assignment; competing quotes only if the business wants them |
| O36 | Customs provider selection | Pricing per provider vs Portak-set price; when the customer chooses (request vs quotation); what "available" means; handling of a provider that declines or becomes unavailable |
| O37 | Portak as customs provider | Licence source (rented vs internal), when it becomes selectable (licence `active`), who may act under it |
| O38 | OTP delivery channel/provider | SMS vs WhatsApp vs both in Sudan, provider, cost, fallback, delivery reliability (login method itself is resolved, R9) |
| O39 | Approval of a driver counter-price | Who approves (transport company, Office Staff, customer, a combination); whether it is bounded by a rule |
| O40 | Outcome when a counter-price is rejected | Driver re-responds, other driver assigned, task returns to company/Office Staff; number of allowed counters |
| O41 | Outcome after a driver rejects | Whether the company may assign another driver immediately or Office Staff must intervene; whether the driver-assignment deadline restarts or continues |
| O42 | Driver response deadline | Whether a driver must respond within a time limit, its length, and the effect of silence. Separate from the company's driver-assignment deadline |
| O43 | Effect of a counter-price on money | Relationship to the quoted price, customer charge, company settlement and any approvals |
| O44 | Lifecycle effect of driver acceptance | Whether `transport_assigned` is reached at driver assignment or only at driver acceptance |
| O45 | Self-assigned independent drivers | Whether the driver response step is skipped (auto-accept), still required, and whether a counter-price is meaningful |
| O46 | Vehicle assignment timing | Whether a vehicle must be assigned at the same time as the driver, or may be assigned later/optionally; `vehicle_id` + `driver_id` in one request is only a proposal |
| O47 | Account creation for app users | Customer self-registration via OTP vs staff-created accounts; onboarding of drivers, partner and broker users (not part of 02A) |
| O48 | Web surface structure | Four separate web portals (own audience/deployment/domain) vs sections of one shared web platform with role/organisation-based navigation; internal staff dashboard separation (recommended for security, not decided). The audience keys are API-level proposals only. Storage Partner roles and data model remain OPEN (O34) |
| O28 | Launch order of the paths and service-availability gating | Which path launches first in Sudan; whether services are hidden until their fulfilment module exists (proposed) |
| O30 | Offer ordering and timeouts | Who chooses the next company (operations manually vs ranked list/rules); whether a pending offer has its own response timeout; max re-offers before escalation |
| O31 | Reassignment after driver-assignment deadline expiry | Who works the office queue; whether the failing company is penalised or excluded for that job; can the same company be re-offered; manual handling when no company remains |
| O32 | Deadline configuration scope and clock | Admin-configurable (stated); OPEN: global vs per country/company/service; business-hours pause or wall clock; allowed range; **the 30-minute default is proposed, not client-confirmed**; effect on a deadline already running when config changes (proposal: new acceptances only) |
| O33 | Company decline/lapse effects | Is a decline reason mandatory; do declines/lapses feed settlement or scoring; notifications to customer on delay |
| O34 | Storage: independent partners vs Portak warehouse | Audit baseline says storage is a partner-provided service, not an inventory application, but the legacy model has `warehouse_id` on shipments and `in_warehouse` stage. Needs: is there a storage partner organisation type (own portal?), who assigns, pricing/billing, whether goods in storage need status/PoD, relation to the `warehouse_manager` role. **Not modelled yet** |

## 5. Next step

The blocking items are now resolved (R3–R9; O4 keeps its working assumption). The recommended next step is **Phase 1 Step 02A – Authentication** (Sanctum, phone OTP, audience-scoped tokens), then **02B – Acting-organisation context**, followed by Step 03 (Organizations/Roles/tenancy, RLS). Step 02 is **not started** and awaits explicit approval of the implementation plan.

Open items that do **not** block 02A: O4, O17 (second-factor method and production enforcement), O30–O34, O36–O48.

## Step 02B decisions (approved by the project owner, 2026-12-07)
D-01 scope A (02B includes organisations, memberships, roles/permissions, acting-organisation context; roadmap updated) · D-02 acting organisation stored on the token record, live-validated per request · D-03 explicit `customer` membership · D-04 console bootstrap of the first `super_admin` + staff-created users + membership grants, no self-registration · D-05 invitations deferred (O47) · D-06 platform mutations require a verified second factor (fail closed until O17) · D-07 production audiences stay `customer_app` + `staff_dashboard` · D-08 seeded roles (all doc-03 roles except storage) and only the 02B permissions · D-09 several roles per organisation, permissions filtered by audience · D-10 auto-select when exactly one eligible organisation · D-11 clear acting organisation and delete tokens left without an eligible membership · D-12 `users.is_internal` dropped in the last 02B migration · D-13 guard rails (super_admin-only platform grants, last super_admin, no self-grant) · D-14 no `storage_partner` type/countries FK/settings yet · D-15 per-request active-account check · D-16 02A migration fix applied. Still OPEN and not decided: O4, O17, O34, O38, O47, O48.

## Step 03 decisions (approved by the project owner, 2026-12-09)
D3-01 A RLS mechanism + coverage guard + first real table · D3-02 A one transaction per authenticated request with transaction-local `set_config(…, true)` (session-level settings leak across requests on a reused connection) · D3-03 A separate `portak_owner` (owns objects, runs migrations/console, `BYPASSRLS`) and `portak_app` (runtime, `NOBYPASSRLS`, non-owner) + `FORCE ROW LEVEL SECURITY` · D3-04 A `platform_access` comes only from a live platform-scope membership on the `staff_dashboard` audience · D3-05 A the toolkit supports user-owned (`owner_user_id`) rows from now on · D3-06 A organisation-side management of EXISTING members only; invitations stay deferred until O47 and O38 are decided · D3-07 A first real RLS table is `organization_memberships` · D3-08 A the last active holder of an organisation's owner role cannot be suspended or revoked; owner role per type: `transport_company` → `transport_owner`, `china_partner` → `china_partner_admin`, `customs_office` → `customs_broker`. Still OPEN and not decided: O4, O17, O34, O38, O47, O48.

### Step 03 implementation notes (for review)
- Implemented S0–S5 plus docs/08; nothing pushed or merged. Deviation from the plan text: deliberate refusals (4xx) COMMIT the request transaction (they may persist cleanup such as clearing an invalid acting-organization); unexpected errors and 5xx ROLL BACK.
- The owner guard binds actor-driven changes and user suspension; internal no-actor callers (console, reconcilers) are exempt, while the `super_admin` guard stays universal.
- Still OPEN: O4, O17, O34, O38, O47, O48.

### Step 03 closure (2026-12-10)
- Closed by the project owner after local verification on PostgreSQL 16 (`portak_backend`): 283 tests passed twice on the same database (2176 / 2177 assertions, 0 failed, 0 risky); `migrate:fresh` → `rollback` → `migrate` and `route:cache` passed; the provisioning script was re-run after migrating; merged to `main`.
- Defects found by that run and fixed before closure: the last-owner and last-`super_admin` guards counted memberships of suspended users (two owners suspending each other concurrently could leave none; the set is now locked first and active users are counted in a second statement); `admin` now holds `org.member.*` so the grant ceiling allows granting owner roles; several test-harness corrections.
- Carried forward: the interim `AuditRecorder` / `AuthEventRecorder` still write to the log until Step 04; queue workers have no RLS context mechanism yet (needed before any queued job touches a tenant table); invitations still wait for O47 and O38.
- Still OPEN: O4, O17, O34, O38, O47, O48.

## Step 04 decisions (approved by the project owner, 2026-12-11)
D4-01 A one step, stages S0–S6, audit first · D4-02 A audit append-only via privileges + trigger (no hash chain) · D4-03 A audit read for platform staff with `audit.read` only · D4-04 **B** download by a short-lived (2 min) signed URL alone, no bearer token (so images and files open directly in Flutter/Web) · D4-05 A local private disk now, S3-compatible by configuration once O49 is decided · D4-06 A any authenticated context may insert a notification (who may notify whom stays an application rule) · D4-07 A in-app notifications only + external channel contracts until O38 and the queue-context mechanism · D4-08 A reference data (countries, currencies) with Sudan/SDG seeded · D4-09 A attachment link tables wait for the first business module (Step 05) · D4-10 A authority/security events fail the action when they cannot be audited; informational events log and continue.
New open items: O49 object-storage provider/hosting · O50 malware scanning · O51 IP/user-agent in audit and retention (with O19).

### Step 04 implementation notes
- D4-04 consequence: authorisation is checked when the URL is issued; the URL itself is the capability for two minutes. The signed URL carries the issuing user and organisation (covered by the signature) so the download request can open an RLS context without a bearer token. Never log full signed URLs.
- Append-only: the runtime role has no UPDATE/DELETE/TRUNCATE on `audit_logs` and a trigger rejects UPDATE/DELETE for every role. The owner/superuser can still TRUNCATE or DROP (maintenance; retention procedure waits for O19), so this is protection against the application and the runtime role, not against a database administrator.
- Implemented S0–S5 plus doc 09; nothing pushed or merged. Deviations from the plan text: the notifications table is named `user_notifications` (avoids Laravel's own `notifications` table); the append-only trigger covers UPDATE/DELETE only (TRUNCATE is withheld from the runtime role by privilege, and an owner can truncate for maintenance); signed-download requests carry the issuing context under the signature (needed because they have no bearer token).
- New open items: O49 object-storage provider, O50 malware scanning, O51 IP/user-agent in audit and retention (with O19). Carried forward: RLS context for queue workers; invitations (O47/O38). Still OPEN: O4, O17, O34, O38, O47, O48.

### Step 04 closure (2026-12-12)
- Closed by the project owner after local verification on PostgreSQL 16: `php artisan test` passed twice in a row (310 tests; 2479 / 2478 assertions; 0 failed, 0 skipped); `migrate:fresh` → `rollback` → `migrate` and `route:cache` / `route:clear` passed. Delivered as patches 0030–0036.
- Defects found by the first local run and fixed in 0036: the SQLite table rebuild in the email-identifier migration dropped the `WHERE` of the partial unique indexes on `otp_challenges` (SQLite only; PostgreSQL unaffected); `env('PORTAK_OTP_SENDER')` returning PHP `null` for the string `null` made worker processes reject the default sender; several test-harness corrections (cached Sanctum guard, MIME faked from the file name, `Cache-Control` directive order, `jsonb` key order, audit tests now use the real recorder).
- Carried forward: RLS context for queue workers (before any queued job touches a tenant table); invitations (O47, O38); attachment link tables wait for the first business module (D4-09); the SQLite run skips the PostgreSQL-only RLS tests by design, so PostgreSQL remains the verification target.
- Still OPEN: O4, O17, O34, O38, O47, O48, O49 (object-storage provider), O50 (malware scanning), O51 (IP/user-agent in audit and retention, with O19).
- Step 05 is **not started**; it awaits its own plan and explicit approval.

## Step 05 decisions (taken by the implementer on the owner's instruction of 2026-12-12: safest option consistent with RLS/tenancy)
D5-01 Step 05 = roadmap Phase 2 only (catalogue + forms); no shipments, quotes or money. · D5-02 catalogue and form definitions are platform configuration: no tenant column, no RLS, no foreign keys to users/organisations, written only by staff. · D5-03 the PROPOSED Sudan catalogue is seeded as **inactive services with unpublished draft forms**; nothing reaches customers until staff publish and activate (O24, O28). · D5-04 published versions are immutable (PostgreSQL triggers + service guard); at most one published version per definition (partial unique index); publishing archives the previous one. · D5-05 `schema_checksum` = sha256 of the canonical content, set at publish, copied to each submission. · D5-06 declarative condition grammar (`eq neq gt lt in filled and or not`; show/hide/require/optional), may reference only earlier fields, depth ≤ 6, ≤ 40 nodes; answers of hidden fields are discarded. · D5-07 field-type whitelist (`port` excluded until ports master data). · D5-08 per-type validation-rule whitelist; regex with fixed delimiter, length-limited, fail-closed. · D5-09 `sensitivity: restricted` fields are masked for staff readers. · D5-10 answers are inputs, never authority for money, approvals or permissions. · D5-11 forms/services mutations need a verified second factor; publishing/archiving needs its own permission `forms.version.publish`; all are critical audit events. Maker-checker for publishing stays OPEN (O52). · D5-12 drafts are lenient, submit is strict; a submission is bound to the exact version and a stale version is refused (`409 form_version_outdated`). · D5-13 attachments: own file, purpose `form_attachment`, sniffed type/size checked against the field's requirement, one file → one submission field, linked files cannot be deleted. · D5-14 customer catalogue is per country (default `SD`), lists only ACTIVE services whose bound form has a published version. · D5-15 request-type keys `import_new_importer|import_already_shipped|import_already_purchased`; fulfilment keys `sea_freight|customs_clearance|inland_transport|shipment_insurance|shipment_follow_up` (storage not seeded, O34). · D5-16 editing after submission exists as a service method (`revise`, append-only revisions) with **no HTTP route** until the owning module defines when it is allowed (O55).

### Step 05 new OPEN items
| # | Topic | Note |
|---|---|---|
| O52 | Maker-checker for publishing forms of financially relevant services | Today: permission + second factor + audit. Does the client want a second approver? |
| O53 | Final field sets, options and validation rules per form | Seeded fields are proposals derived from the Flutter sample; the client's real forms replace them via new versions. |
| O54 | Ports and other master data | Ports are free text for now; a `port` field type needs the master data. |
| O55 | Edit-after-submit rules and cleanup of unlinked uploads | When may a submitted form change, who approves, how long unlinked uploads live. Decided with Step 06. |

### Step 05 closure (2026-12-12)
- Closed by the project owner after local verification on PostgreSQL 16: `php artisan test` passed twice in a row (406 tests; 3214 / 3213 assertions; 0 failed, 0 skipped); `migrate:fresh` → `rollback` → `migrate`, `postgres-roles.sql` and `route:cache` / `route:clear` passed. Patches 0038–0041, merged to `main` as 2bb5629.
- Decisions D5-01…D5-16 stand as written above; open items O52–O55 are carried forward (O55 is settled together with Step 06 where it concerns shipment requests, see the Step 06 decisions).
- Step 06 follows the owner's instruction of the same day (start without waiting for plan approval).


## Step 06 decisions (taken by the implementer on the owner's instruction of 2026-12-12: safest option consistent with RLS/tenancy; full text in doc 11)
D6-01 Step 06 = roadmap Phase 3 items 1–4 (requests, quotation engine, convergence + lifecycle, Path 3); no wallet, payments, China Partner, B/L or customs-provider selection. · D6-02 only `already_purchased` can be started; `new_importer` / `already_shipped` return `409 entry_path_not_available` (strategies exist as the contract; configuration alone cannot open an unbuilt path). · D6-03 request statuses used: `draft, in_review, awaiting_customer, quoted, accepted, rejected, expired, cancelled` (submit goes straight to `in_review`). · D6-04 forms of a request are editable only while `draft` / `awaiting_customer`; a changed form is a replacement submission, never an in-place edit (settles O55 for requests); `revise` keeps no route. · D6-05 selectable services = offered on the path, active, published form; `default_included` are added automatically; at least one service is required. · D6-06 money = integer minor units + ISO code; currency per country from configuration (`SD → SDG`); customers never choose it. · D6-07 quote versions, one open quote per request (partial unique index), issued quotes immutable (trigger + service), one append-only decision per quote. · D6-08 fee rules are fixed amounts, never overlapping while active, and never change an issued quote; percentages deferred (O21). · D6-09 drafts are invisible to customers at API level. · D6-10 issuing is a staff action (`quotes.quote.issue` + second factor) and needs ≥ 1 line, total > 0 and every selected service covered; validity 7 days; auto-issue off. · D6-11 accepting decides the price only and converges to one shipment in the same transaction; rejecting closes the request; expiry on accept + scheduled command. · D6-12 re-quoting supersedes an issued quote; withdraw returns to review. · D6-13 convergence is idempotent (unique quote / request), charges are `proposed`, no money moves. · D6-14 tracking number `PK-` + 8 Crockford base32 characters. · D6-15 lifecycle chain computed from the services in scope; next applicable stage only; `customs_hold` side state with reason; `shipment_insurance` overlay. · D6-16 `transport_assigned`, `inland_in_transit`, `delivered`, `closed` refuse with `409 stage_requires_module` until their module exists. · D6-17 cancelling a shipment needs `shipments.shipment.cancel` (admin only) and a reason, not after `delivered`. · D6-18 nine new protected permissions (doc 11 §5). · D6-19 notifications `quote_issued`, `shipment_status_changed`, `request_info_needed`; critical audit events for every state change. · D6-20 RLS: requests, quotes, shipments owner-or-organisation + platform staff; children via parent `EXISTS`. · D6-21 staff mutations need a verified second factor.

### Step 06 new OPEN items
| # | Topic | Note |
|---|---|---|
| O56 | Who may issue quotes; maker-checker for high-value quotes | Today: permission + second factor + audit; `operations` may issue. Does finance approve? Threshold? |
| O57 | Quote validity length and expiry reminders | 7 days is a proposal (extends O26); no reminder notification yet. |
| O58 | Amendments after acceptance; cancelling a shipment that has charges | Phase 4 must decide voiding charges, refunds and who approves. |
| O59 | Which module unlocks each gated stage | Transport for `transport_assigned`…`delivered`; Finance/Payments (settlement) for `closed`. |
| O60 | Renegotiation after a customer rejects | Today a rejection closes the request; counter-offers are not modelled. |
| O61 | Customer-facing status labels and the real status catalogue | Flutter lists are SAMPLE; client maps the codes in doc 11 to labels. |
| O62 | Cleanup of orphaned draft submissions and unlinked uploads | Remainder of O55. |
| O63 | Multi-currency per customer or per service | One currency per country today. |

(O24, O26, O21 are partly answered by proposals D6-08, D6-10 but stay OPEN until the client confirms.)

### Step 06 closure (2026-12-13)
- Closed by the project owner after local verification on PostgreSQL 16: `php artisan test` passed twice in a row (434 tests, 4117 assertions; 0 failed, 0 skipped); `php artisan migrate`, `php artisan portak:sync-roles` and `postgres-roles.sql` passed. Patches 0043–0046 (after 0042), merged to `main` as 93eb281.
- Decisions D6-01…D6-21 stand as written above; open items O56–O63 are carried forward. O55 is settled for shipment requests (D6-04); its remainder is O62.
- Step 07 (Transport & Drivers + Customs Clearance) follows the owner's instruction of the same day (start without waiting for plan approval); it lifts the gate of `transport_assigned`, `inland_in_transit`, `delivered` and the clearance stages as designed in D6-16.


## Step 07 decisions (taken by the implementer on the owner's instruction of 2026-12-13: safest option consistent with RLS/tenancy; full text in doc 12)
D7-01 `transport_portal`, `driver_app`, `broker_app` become issuable audiences (China/Storage stay closed). · D7-02 six protected staff permissions and eleven organisation permissions; role map in doc 12 §7; `admin` also holds the organisation permissions (grant ceiling). · D7-03 Step 07 = roadmap Phase 3 items 5–6 only; no money, wallet, payments, China, B/L. · D7-04 customs/transport stages are written only by their module (`advanceBySystem`); staff get `409 stage_managed_by_module`; `gated_stages` reduced to `closed`. · D7-05 transport job created when staff move the shipment to `in_warehouse` with `inland_transport` in scope (event listener, idempotent). · D7-06 offers are sequential and targeted, to active `transport_company` orgs; declined/lapsed companies are not re-offered on the same job. · D7-07 company acceptance is final, no counter price; it starts the deadline. · D7-08 deadline minutes: `transport_settings` singleton (admin), 30 default [P], applied to new acceptances only. · D7-09 driver and vehicle are both required and must belong to the company (composite FKs); expired driver licence refused. · D7-10 assignment is not acceptance; driver accept → `transport_assigned`; reject returns the job to the company with the deadline unchanged. · D7-11 expiry command every minute → offer `lapsed`, job `reassignment_required`. · D7-12 proof of delivery: recipient name required, note/photo optional; file purposes `clearance_document`, `delivery_proof`; linked files cannot be deleted. · D7-13 counter-price flow (Flutter `acceptCounter/modifyPrice/declineCounter`) NOT built (money). · D7-14 clearance case created at convergence when `customs_clearance` is in scope; customer-context insert allowed by policy. · D7-15 eligible office = active org + active in-period licence for the shipment country. · D7-16 manual `in_clearance` requires an assigned office. · D7-17 required document kinds proposed in config; rejection returns the case to the customer; a rejected document is final, a new upload replaces it. · D7-18 duties only when every document is accepted; recorded append-only; **no charge created**. · D7-19 hold/resume/clear are broker actions through the lifecycle service; clear needs `duties_assessed`. · D7-20 six notification types with en/ar bodies; critical audit events everywhere. · D7-21 RLS extensions: `shipments.module_parties`, `stored_files.linked_read`; job/offer writes platform-only.

### Step 07 new OPEN items
| # | Topic | Note |
|---|---|---|
| O64 | Counter-price (driver) and its approval, money effect | = O39–O43; nothing built. |
| O65 | Required clearance document kinds per goods/country | Config proposal only (O35 extends). |
| O66 | Duties → customer charge, currency of duties, who pays the office | Phase 4 (O21). Today recorded only. |
| O67 | Driver reject policy (O41) and independent drivers (O45) | Proposals implemented, not confirmed. |
| O68 | Office queue working rules after a lapse (O31) | Staff re-offer manually; no ranking or auto-offer. |
| O69 | Customer choice of customs office / Portak as provider | = O36/O37, deferred. |
| O70 | Proof-of-delivery retention and driver onboarding (accounts, O47) | Drivers need an existing `driver` membership. |

### Step 07 closure (2026-12-14)
- Closed by the project owner after local verification on PostgreSQL 16: `php artisan test` passed twice in a row (444 tests; 4886 / 4885 assertions; 0 failed, 0 skipped); `migrate`, `portak:sync-roles` and `postgres-roles.sql` passed. Patches 0048–0051 (after 0047), merged to `main` as 0ade468.
- Patch 0051 pinned the PostgreSQL session timezone to UTC (`timezone => 'UTC'` on both pgsql connections): `timestamptz` values written from PHP were shifted by the server's local zone.
- Decisions D7-01…D7-21 stand as written above; open items O64–O70 are carried forward.
- Step 08 (wallet, payments, settlements, duties to claims) follows the owner's instruction of the same day (start without waiting for plan approval); it lifts the gate of `closed` and settles O21/O66 as designed in doc 13.


## Step 08 decisions (taken by the implementer on the owner's instruction of 2026-12-14: safest option consistent with RLS/tenancy; full text in doc 13)
D8-01 one wallet account per (customer, currency); only SDG configured. · D8-02 the append-only ledger is the record of truth; the balance is a trigger-maintained cache with CHECK >= 0. · D8-03 ledger kinds are only deposit/deduction/refund: no adjustment and no staff reversal. · D8-04 a deduction needs the account owner's approval of the exact payload hash, enforced by DB triggers. · D8-05 re-authentication is a fresh OTP (purpose `deduction`) sent to the authenticated user's own phone/email; PIN deferred (O72). · D8-06 request TTL 10 minutes [P]; lazy expiry plus `portak:wallet:expire` every 5 minutes. · D8-07 one pending request per charge; `pay` returns the live one. · D8-08 `Idempotency-Key` is required on approve; same key + same request replays the original result, anything else is `409 approval_already_used`. · D8-09 the balance is checked before the OTP is consumed. · D8-10 customer context may insert only deduction debits; credits are platform-only; approvals are customer-only (staff can never insert one). · D8-11 the runtime DB role loses UPDATE/DELETE on ledger, approvals, payments, charge approvals. · D8-12 OTP endpoint throttled 5/min, approve 10/min. · D8-13 charge status proposed → approved → paid, void from unpaid, paid/void final. · D8-14 approving a fee moves no money. · D8-15 `paid` only with a payments row (trigger). · D8-16 only the shipment `customer_id` approves/pays; organisation members read. · D8-17 charges RLS tightened (closes D7-21 gap): platform or shipment customer write; the assigned office may insert/void only its duties charge. · D8-18 duties assessment creates a `customs_duties` charge; re-assessment voids an unpaid one, refused if paid; zero total creates none. · D8-19 closing needs every charge paid or void (`charges_outstanding`); cancelling voids unpaid charges and cancels live requests; `gated_stages` is empty. · D8-20 permissions per doc 13 §8; no permission approves deductions. · D8-21 deposits are staff-recorded (bank_transfer/cash/other) with maker-checker and unique transfer reference. · D8-22 gateways and cards hidden (O73). · D8-23 refunds: paid charges only, bounded by paid − refunded − pending, maker-checker, credit via the ledger. · D8-24 settlements draft → submitted → approved → paid; approver ≠ creator ≠ submitter; reject returns to draft. · D8-25 lines: one per trip ever, trip delivered and of the settling company, amount > 0, draft only. · D8-26 settlement amounts are entered by finance (O74); `paid` records who and the external reference. · D8-27 a company sees only its own non-draft settlements. · D8-28 notifications `wallet_credited`, `payment_completed`, `settlement_paid`. · D8-29 `portak:wallet:reconcile` daily; summary reports `reconciled`. · D8-30 `OtpService::request/consume` gained an optional `purpose` (default `login`).

### Step 08 new OPEN items
| # | Topic | Note |
|---|---|---|
| O71 | Currency and country packs for wallets | Only SDG; multi-currency customers = O63. |
| O72 | Deduction TTL value and a PIN/biometric re-auth method | 10 min and OTP are proposals. |
| O73 | Payment gateways, cards, mobile-money and their fees/reconciliation | Hidden; manual deposits only. |
| O74 | Trip payout pricing (= O43), settlement cycle and disputes | Finance types amounts today. |
| O75 | Refund when a shipment is cancelled after payment; partial-refund policy | Cancel voids unpaid only; paid needs a refund request. |
| O76 | Who pays/compensates the customs office for duties (= O66) | Duties are only a customer charge today. |

### Step 08 closure (2026-12-16)
- Closed by the project owner after local verification on PostgreSQL 16: `php artisan test` passed twice in a row (459 tests; 6041 / 6040 assertions; 0 failed, 0 skipped); `migrate`, `portak:sync-roles` and `postgres-roles.sql` passed. Patches 0053–0055 (after 0052), merged to `main` and pushed.
- Accepted as proposed: 10-minute deduction TTL, OTP as the re-authentication method, external payment gateways hidden until contracted (O73). Decisions D8-01…D8-30 stand; open items O71–O76 are carried forward.
- Step 09 (the `new_importer` path with the China Partner portal, and the `already_shipped` path with the Bill of Lading) follows the owner's instruction of the same day (start without waiting for plan approval).


## Step 09 decisions (taken by the implementer on the owner's instruction of 2026-12-16: safest option consistent with RLS/tenancy; full text in doc 14)
D9-01 both new paths implemented and individually closable by config. · D9-02 `china_partner_portal` opened, routes under `/china/*`. · D9-03 staff create and assign sourcing (not automatic at submit). · D9-04 partner sees a four-field snapshot plus files under its own reference, never the customer. · D9-05 file read access only via an active assignment / the assigned office. · D9-06 one active assignment per request; hourly sync closes ended ones. · D9-07 partner quotations versioned and sealed (CNY/USD, ≤ 60 days, ≥ 1 goods item). · D9-08 customer price typed by staff on adoption, staff-only table, no FX. · D9-09 Path 1 services are derived at convergence. · D9-10 `assertQuotable` gate per path. · D9-11 `POST quotes/{id}/lines` appends local costs. · D9-12 append-only staff↔partner thread. · D9-13 B/L versions created from the form submission at submit. · D9-14 reject → `awaiting_customer`; verify needs a carrier. · D9-15 duplicate live (carrier, number) → `bl_duplicate`. · D9-16 B/L and tracking never visible to partner or transport. · D9-17 manual tracking events, typed, append-only. · D9-18 `already_shipped` always has `international_transit`/`arrived`. · D9-19 only `arrived` moves a stage. · D9-20 events hang off the shipment, B/L off the request. · D9-21 new permissions. · D9-22 seven in-app notification types. · D9-23 no staff inbox (polling). · D9-24 audit keys.

### Step 09 new OPEN items
| # | Topic | Note |
|---|---|---|
| O77 | Currency and FX between the partner quotation (CNY/USD) and the customer price | Staff type the customer amount; no rate, no margin rule. |
| O78 | Partner role after acceptance: procurement progress stages, supplier payment, remuneration (= O25) | Staff advance `procurement` manually; `PartnerJobs` stages stay SAMPLE. |
| O79 | B/L number squatting and duplicate rules across customers | A bogus upload can block a number until rejected; carrier list/normalisation unknown. |
| O80 | Carrier-API / automatic tracking feed | Only manual events (`source = manual`). |
| O81 | Staff notifications (partner replies, new B/L, new quotation) and SLA for B/L review | Staff poll today. |
| O82 | Whether the partner learns the outcome of its quotation (won/lost) and the delivery city is acceptable to show | Only an "adopted" flag and the city are visible. |
| O83 | Exact list of derived services for Path 1 (insurance, follow-up) | Everything the catalogue marks `derived` and active is put in scope. |
| O84 | Path 2 mandatory/default services and quote rules (= O22) | Customer selects freely among offered services today. |

### Step 09 closure (2026-12-18)
- Closed by the project owner after local verification on PostgreSQL 16: `php artisan test` passed twice in a row (470 tests; 6731 assertions each run in the owner's report; 0 failed, 0 skipped); `migrate`, `portak:sync-roles` and `postgres-roles.sql` passed. Patches 0057–0059 (after 0056), merged to `main` and pushed.
- Decisions D9-01…D9-24 are accepted provisionally until open items O77–O84 are settled by the business; they stand as written above and in doc 14.
- All three import paths are now open. Remaining roadmap work is Phase 7 (hardening and rollout, including the security review of money flows still due from Phase 4); see doc 05.

## Step 10 decisions and open items (hardening; full text in doc 16)
Decisions D10-01..D10-09 are proposals by the implementer (see doc 16, section 7). Open items:

| # | Topic | Note |
|---|---|---|
| O85 | OTP lockout thresholds; identity tables outside RLS | 15 failures / 60 min is a proposal. |
| O86 | Decision to load legacy data; authority for wallet balances | `portak:legacy:dry-run` only; no apply mode. |
| O87 | Legacy shipments archive-only | No quote lines in the legacy model. |
| O88 | Point-in-time recovery (WAL archiving) | Daily dumps only today. |
| O89 | Separation of duties on settlement `markPaid` | Not enforced. |
| O90 | Cap of settlement line amounts against an agreed price | Maker-checker only. |
| O91 | Refund approval to a frozen wallet | Credits today. |
| O92 | Batch the remaining per-row list presenters; finance summary aggregate | Shipment lists already batched. |
| O93 | 429-vs-422 account existence leak after failed attempts | Pre-existing. |
| O94 | Off-site backup location and retention | Runbook values are proposals. |

### Step 10 closure (2026-12-22)
- Closed by the project owner after local verification on PostgreSQL 16: `php artisan test` passed twice in a row (495 tests; 7460 assertions in the owner's report; 0 failed, 0 skipped); `migrate` (including `scheduled_task_runs` and the performance indexes) and `portak:preflight` passed; the branch was merged to `main` and pushed.
- Decisions D10-01…D10-09 are proposals by the implementer that the owner has accepted by closing the step; open items O85–O94 (and the still-open O77–O84) remain with the business.
- Next phase (owner's statement): connecting the Flutter app to the real backend using doc 15 and the generated Postman collection. Changing Flutter code needs the owner's explicit scope approval first.
