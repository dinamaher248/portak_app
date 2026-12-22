# Portak Logistics – Architecture Documentation (Backend)

Status: **Proposed – Phase 1, Step 01 addendum** (documentation only; no business module is implemented).
Branch: `feature/laravel-backend-foundation`.

| # | Document | Contents |
|---|---|---|
| 01 | [Architecture & requirements](01-architecture-and-requirements.md) | Principles, confirmed addendum decisions, actors/portals, tenancy, multi-country, cross-cutting rules |
| 02 | [Database & ERD](02-database-and-erd.md) | Proposed entities, relationships (Mermaid ERD), integrity constraints, legacy mapping |
| 03 | [Roles & permissions](03-roles-and-permissions.md) | Roles, scoping, permission matrix, financial/admin guard rails |
| 04 | [API modules & contracts](04-api-modules-and-contracts.md) | Module map, route groups per portal, request/response contracts for the new areas |
| 05 | [Implementation roadmap](05-implementation-roadmap.md) | Phase breakdown and dependencies |
| 06 | [Import lifecycle](06-import-lifecycle.md) | The three confirmed Import entry paths (New Importer, Already Shipped, Already Purchased), B/L, service selection, and how they converge into one shipment lifecycle |
| 07 | [Foundation alignment & open items](07-foundation-alignment-and-open-items.md) | Foundation changes needed now, and decisions still OPEN |
| 08 | [PostgreSQL roles & RLS](08-postgres-roles-and-rls.md) | Runtime/owner roles, provisioning, request-scoped RLS context, tenant policy toolkit, org-side member management |
| 09 | [Audit, files, notifications, reference data](09-audit-files-notifications.md) | Append-only audit trail, private files with signed URLs, in-app notifications, countries/currencies |
| 10 | [Service catalogue and dynamic forms](10-services-and-forms.md) | Services, versioned immutable forms, condition/validation engine, submissions, seeded Sudan catalogue |
| 11 | [Shipments and quotations](11-shipments-and-quotes.md) | Shipment requests, quotation engine, convergence, shared lifecycle, fee rules (Path 3 end to end) |
| 12 | [Transport and clearance](12-transport-and-clearance.md) | Transport jobs/offers/trips/drivers, customs licences and clearance cases, module-owned lifecycle stages, Flutter mapping |
| 13 | [Wallet, payments and finance](13-wallet-payments-finance.md) | Wallet ledger, charges, OTP-approved deductions, deposits, refunds, transport settlements, duties as charges, Flutter mapping |
| 14 | [China Partner and Bill of Lading](14-china-partner-and-bill-of-lading.md) | Path 1 sourcing (assignment, partner quotations, adoption), Path 2 B/L review, manual tracking, arrival transition, decisions D9-01..D9-24 |
| 15 | [Flutter API handoff](15-flutter-api-handoff.md) | Headers, envelope, every endpoint by app, local run guide and demo accounts (generated from the code) |
| 16 | [Step 10 hardening](16-step-10-hardening.md) | Security review, observability, backup/restore, indexes and load, legacy dry run, decisions D10-xx, open items O85+ |

## Conventions used in these documents

- **CONFIRMED** – stated by the product owner (Portak Addendum and the confirmed Import entry paths).
- **PROPOSED** – the architect's recommendation, derived from the confirmed decisions; needs review.
- **OPEN** – not decided; listed again in document 07.
- Table and route names are proposals. Nothing here is migrated or routed yet.
- The legacy Node.js server (`server/`) remains a reference only; its schema and routes informed the mapping in document 02.
