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
8. Audience-prefixed route files per portal (`customer`, `admin`, `partner`, `transport`, `driver`, `broker`) – module `Routes/` can already host them; the loader may need a convention update at Step 02.

Not changed on purpose: the `/api/v1` prefix, response envelope, exception rendering, locale handling, CORS policy, health endpoints, tests.

## 2. Legacy findings to address before cut-over (not touched)

- Hardcoded JWT fallback secrets in `server/src/utils/jwt.js`.
- `debug_otp` returned by `/send-otp` outside production.
- Immediate wallet debit in `POST /wallet/pay-shipment` (conflicts with D2 – not to be ported).
- `zipFile.zip` (≈25 MB) committed to the repository.
- Flat role model and single-table `drivers` without organisation ownership.

## 3. OPEN decisions

| # | Topic | Options / note |
|---|---|---|
| O1 | **Definition of the three Import entry paths** | Not defined in the provided material (doc 06 uses assumptions) – **needs product owner input** |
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

## 4. Next step

After you confirm the open items that block it (O1, O4–O7, O11 first), the recommended next step is **Phase 1 Step 02 – Authentication and acting-organisation context**, followed by Step 03 (Organizations/Roles/tenancy). Step 02 is **not started**.
