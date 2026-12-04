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
9. Audience-prefixed route files per portal (`customer`, `admin`, `partner`, `transport`, `driver`, `broker`) – module `Routes/` can already host them; the loader may need a convention update at Step 02.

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
| R2 | Transport assignment model | **Confirmed by the product owner:** sequential targeted offers, no public bidding; company acceptance is final; configurable driver-assignment deadline (default 30 minutes); on expiry the task returns to the office/reassignment workflow. Documented in doc 01 §10, 02, 04 §5. The offer/expiry data design is [P] |
| R1 | Definition of the three Import entry paths (formerly O1) | **Confirmed by the product owner:** New Importer – Not Purchased Yet; Already Shipped – Not Arrived Yet; Already Purchased – Select Required Services. Documented in [doc 06](06-import-lifecycle.md). Only New Importer uses the China Partner |

## 4. OPEN decisions

| # | Topic | Options / note |
|---|---|---|
| O2 | Customer visibility for China Partners | Default proposal: masked (Portak is the intermediary) |
| O3 | Are partner prices ever shown to customers? | Default proposal: no |
| O4 | Business customers (company accounts) | Separate organisation type vs. individual-only at launch |
| O5 | Customs brokers: individuals vs. offices (organisation type?) | Affects tenancy for the Customs app |
| O6 | Portak's own fleet/drivers | Model as an internal `transport_company` organisation? Migration of legacy drivers |
| O7 | Re-authentication method for deduction approval | OTP (SMS) / PIN / biometric-bound device / combination |
| O8 | Approval expiry window and who may create requests | e.g. minutes–hours; system events only (proposal) |
| O9 | Refund/reversal authorisation | Maker-checker on finance side (proposal); does the customer re-approve? |
| O10 | Form publishing governance | Maker-checker for forms of services with financial impact |
| O11 | PostgreSQL Row-Level Security as extra tenant barrier | Recommended; needs decision before Step 03 |
| O12 | Money storage standard | Minor-unit integers (proposal) |
| O13 | Settlement rules | Rate cards, penalties, payout cycle, currency, disputes |
| O14 | Proof-of-delivery standard | Mandatory elements (photo, signature, OTP, geo) per country/service |
| O15 | Payment gateways / mobile-money providers in Sudan | Needed for deposits (Phase 4) |
| O16 | Gate: must payment authorisation precede clearance? | Per service configuration |
| O17 | MFA for platform roles | Method and enforcement |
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
| O28 | Launch order of the paths and service-availability gating | Which path launches first in Sudan; whether services are hidden until their fulfilment module exists (proposed) |
| O29 | Independent drivers vs company-owned drivers | Confirmed only that each company manages its own drivers. Options: (a) drivers only inside a company (current model, one company at a time); (b) also freelance drivers as one-person companies; (c) a driver working for several companies. **Not decided – the model assumes (a)** |
| O30 | Offer ordering and timeouts | Who chooses the next company (operations manually vs ranked list/rules); whether a pending offer has its own response timeout; max re-offers before escalation |
| O31 | Reassignment after driver-deadline expiry | Who works the office queue; whether the failing company is penalised or excluded for that job; can the same company be re-offered; manual handling when no company remains |
| O32 | Deadline configuration scope and clock | Global vs per country/company/service; business-hours pause or wall clock; allowed range; effect on a deadline already running when config changes (proposal: new awards only) |
| O33 | Company decline/lapse effects | Is a decline reason mandatory; do declines/lapses feed settlement or scoring; notifications to customer on delay |
| O34 | Storage: independent partners vs Portak warehouse | Audit baseline says storage is a partner-provided service, not an inventory application, but the legacy model has `warehouse_id` on shipments and `in_warehouse` stage. Needs: is there a storage partner organisation type (own portal?), who assigns, pricing/billing, whether goods in storage need status/PoD, relation to the `warehouse_manager` role. **Not modelled yet** |
| O35 | "Office Staff" role | Audit requires it; docs use `operations`/`support`. Decide whether `operations` is the Office Staff role, which also owns the reassignment queue |

## 5. Next step

After you confirm the open items that block it (O4–O7, O11, O35 first, plus O20–O22 for the import paths; O29–O34 do not block Step 02 but block Phase 6/storage design), the recommended next step is **Phase 1 Step 02 – Authentication and acting-organisation context**, followed by Step 03 (Organizations/Roles/tenancy). Step 02 is **not started**.
