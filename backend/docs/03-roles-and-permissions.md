# 03 – Roles & Permissions Matrix

Status: PROPOSED. Authorization = **role permissions ∩ scope** (platform / organisation / own-record). A permission never widens scope.

## 1. Roles

| Role key | Scope | Portal | Notes |
|---|---|---|---|
| `customer` | own records | Customer mobile app | Individual account |
| `super_admin` | platform | Staff dashboard (web) | Break-glass; few accounts; second factor (method OPEN, O17); every action audited |
| `admin` | platform | Staff dashboard (web) | Platform configuration (services, forms, roles within limits) |
| `operations` | platform | Staff dashboard (web) | **Office Staff (R3):** day-to-day shipments, assignments, transport offers and the reassignment queue |
| `finance` | platform | Staff dashboard (web) | Charges, settlements, wallet reconciliation; **cannot approve customer deductions** |
| `support` | platform | Staff dashboard (web) | Read-limited; tickets |
| `warehouse_manager` | warehouse | Staff dashboard (web) | Warehouse flows |
| `customs_broker` | organisation (`customs_office`) | Customs/Broker mobile app | Licence holder; clearance work and licence-bound actions (R7) |
| `customs_staff` **[P]** | organisation (`customs_office`) | Customs/Broker mobile app | Assistants / follow-up staff working under the office's licence; cannot perform licence-bound actions (exact list OPEN) |
| `china_partner_admin` | organisation | China Partner portal (web) | Manages partner users, quotations |
| `china_partner_staff` | organisation | China Partner portal (web) | Reviews requests, drafts quotations |
| `transport_owner` | organisation | Transport portal (web) | Full company control |
| `transport_dispatcher` | organisation | Transport portal (web) | Fleet, drivers, trip assignment |
| `transport_accountant` | organisation | Transport portal (web) | Settlements (read/submit) |
| *(storage partner roles)* | organisation (`storage_partner`) | Storage Partner portal (web) | **Not defined – OPEN (O34).** No roles are invented here |
| `driver` | own trips within organisation | Drivers mobile app | Executes trips, confirms delivery |

## 2. Permission matrix

Legend: **C**reate, **R**ead, **U**pdate, **D**elete/deactivate, **A**pprove/decide, **P**ublish, `own` = own records, `org` = own organisation, `asg` = assigned to it, `—` = no access, `v` = view only.

| Resource | customer | admin | operations | finance | support | customs_broker | china_partner (admin/staff) | transport (owner/dispatcher) | driver |
|---|---|---|---|---|---|---|---|---|---|
| Users / memberships | own R/U | CRUD | R | R | R | own | org (admin: CRUD) | org (owner: CRUD) | own R |
| Roles / permissions | — | R/U (non-system roles, guard rails) | R | — | — | — | — | — | — |
| Services catalogue | R | CRUD | R | R | R | — | — | — | — |
| **Form definitions** | — | C/R/U | R | R | R | — | — | — | — |
| **Form versions** | — | C/R, **P** (maker-checker OPEN) | R | R | — | — | — | — | — |
| **Form submissions** | own C/R | R | R | R (financial subset) | R (masked) | R (asg) | R (asg, masked) | R (asg job data only) | — |
| Sourcing requests (**New Importer path only**) | own R (created through the shipment request) | R | CRU, assign | R | R | — | R (asg, masked) | — | — |
| **Sourcing quotations** (New Importer only) | — | R | R/A | R | — | — | **org C/R/U (draft→submit)** | — | — |
| **Customer quotations (all paths)** | own R / **accept or reject** | R | CRU, issue | R | R | — | — | — | — |
| **Shipment requests (3 entry paths)** | own C/R/U (draft), submit, cancel | R | CRU | R | R | — | — | — | — |
| **Service selection / requested services** | own C/U (before quotation is issued) | R | CRU | R | R | — | — | — | — |
| **Bill of Lading** | own C/R (upload; correct until verified) | R | CRU, **verify / reject** | R | R | R (asg) | — | — | — |
| Shipments (created on quotation acceptance) | own R | R | CRU | R | R | R/U (asg) | — | R (asg jobs) | R (asg trip) |
| **Tracking events** | own R | R | CRU (manual events) | R | R | R (asg) | — | — | — |
| Charges (fees) | own R | R | CRU | CRU | R | propose | — | — | — |
| **Charge approvals** | own **A** | — | — | — | — | — | — | — | — |
| Wallet accounts / ledger | own R | R | — | R | R (masked) | — | — | — | — |
| **Deduction requests** | own R | R | create (system/ops event) | create (system) | R | — | — | — | — |
| **Deduction approvals** | own **A only** | R | R | R | R | — | — | — | — |
| Deposits / refunds | own deposit | — | — | A (refund, separate authorisation) | — | — | — | — | — |
| **Vehicles** | — | R | R | — | — | — | — | **org CRUD** | own trip R |
| **Transport drivers** | — | R | R | — | — | — | — | **org CRUD** | own R |
| Transport jobs | — | R | CRU, offer, **re-offer / reassign** | R | R | — | — | org R (only jobs offered to it) / company accept · decline | — |
| **Transport job offers** [P] | — | R | create (sequential), withdraw | R | R | — | — | own R / **company accept** (final) · decline | — |
| **Driver responses** [P] | — | R | R | R | R | — | — | org R | **own: accept / reject / counter-price offer.** Who approves a counter-price and what follows a rejection: **OPEN** (O39–O41) |
| **Trips (assign truck+driver)** | R (tracking) | R | R | R | R | — | — | **org CRU, assign** | asg R/U status |
| **Delivery confirmation / PoD** | R | R | R | R | R | — | — | org R | **asg C** |
| **Settlements** | — | R | R | **A** (platform side) | — | — | — | org R/C (accountant), submit | — |
| Documents | own C/R | R | CRU | R | R (masked) | CRU (asg) | R (asg) | R (asg) | C (PoD) |
| Audit logs | — | R | — | R (financial) | — | — | — | — | — |
| Platform settings | — | CRU | — | — | — | — | — | — | — |

## 3. Hard rules (cannot be changed by admin configuration)

1. **Wallet:** only the account-owning customer can create a deduction approval. No role (including `super_admin`) can approve, edit, or delete a deduction approval or a ledger entry. Fee approval ≠ deduction approval.
2. **Finance separation:** the user who creates a settlement or refund cannot approve the same item (maker ≠ checker).
3. **Tenant isolation:** organisation roles are valid only inside their organisation; there is no cross-organisation role.
4. **Role editing limits:** system roles are read-only; an admin cannot grant a permission they do not hold themselves; permissions marked `protected` (wallet/ledger/audit/role administration) cannot be assigned to organisation roles at all.
5. **Form configuration:** forms cannot alter authorisation, amounts, approvals or ledger behaviour; publishing needs `form.version.publish`; all changes are audited.
6. **Privileged access:** `super_admin` and `finance` actions on money are audited with reason; a second factor for platform roles is proposed (method and enforcement OPEN, O17); phone + OTP login with a second-factor hook is approved (R9).
7. **Least data:** China Partner and transport roles receive masked projections (no customer wallet, no unrelated customer data, no other partner's prices).
8. **Path isolation:** China Partner roles apply only to sourcing assignments of the New Importer path; they never see Already Shipped / Already Purchased requests, B/L documents or shipments. Transport roles see only the delivery data of their assigned jobs, never B/L or quotation data.
9. **Three separate customer actions:** quotation acceptance, charge approval and wallet deduction approval are distinct permissions and records; holding one never implies another (doc 06 §8).
10. **Audience, role and membership are separate checks [P]:** (a) the token's app audience must match the route group; (b) the user must hold a role valid for that audience; (c) for organisation portals the user must hold a live membership in the acting organisation. Passing one never implies another; a user may hold several roles and receive a separate token per app audience.
11. **Second-factor assurance is a token property, never a permission [P]:** every token carries **exactly two abilities, issued only by `TokenIssuer`**: one exact audience ability (`audience:<key>`) and exactly one assurance ability, `second_factor:verified`, `second_factor:bypassed` (development only) or `second_factor:not_required`. **Sanctum's wildcard `*` is never issued, and a token holding `*`, a missing/duplicate audience or assurance ability, or any extra ability is invalid** for every audience and assurance check. Both checks are exact comparisons against the token's stored ability list (our own middleware; Sanctum's built-in `abilities`/`ability` middleware and `tokenCan()` are not used for them because they treat `*` as matching everything). Any endpoint declared as requiring a verified second factor (middleware `second_factor.verified`) accepts **only** `second_factor:verified`; `bypassed` and `not_required` tokens are rejected with `403 second_factor_required` **regardless of the user's role or permissions, including `super_admin`**. The assurance ability can only restrict access: no policy, role or permission check ever grants anything because of it, and a bypassed token never gains extra rights. Which endpoints require it (finance, wallet administration, role administration, deduction reversal, form publishing, …) is decided per module; the production enforcement policy stays OPEN (O17).

**Step 03 addition (D3-06, D3-08):** two NON-protected permissions, `org.member.read` and `org.member.manage`, are held only by each organisation type's owner role (`transport_owner`, `china_partner_admin`, `customs_broker`). They let an owner manage the EXISTING members of their own organisation (suspend, reactivate, revoke, change role within the organisation scope), never themselves, and never remove the last active owner. Granting still obeys the permission ceiling (rule 4).

**Step 04 addition (D4-03):** the protected permission `audit.read` (held by `super_admin` and `admin`) allows reading the audit trail through `GET /admin/audit-logs`. Organisation roles can never hold it.

## 4. Permission key naming (PROPOSED)

`<module>.<resource>.<action>` – e.g. `forms.version.publish`, `wallet.deduction.approve` (customer-only, non-assignable), `transport.trip.assign`, `sourcing.quotation.submit`, `finance.settlement.approve`, `shipments.request.submit`, `quotes.quote.accept`, `quotes.quote.issue`, `shipments.bl.upload`, `shipments.bl.verify`, `shipments.tracking.record`. Policies check permission **and** organisation/ownership; tests assert denial for each role/resource pair in the matrix.

## 5. Audience → valid roles, and the Step 02B permission set (approved D-08, D-09)

A role contributes permissions to a token **only if it is valid for the token's audience**; permissions are the union of the user's live roles (in the acting organisation, or platform/customer scope) valid for that audience. Source of truth: `config/portak_authorization.php` (audience keys are API-level proposals, O48).

| Audience | Valid roles |
|---|---|
| `customer_app` | `customer` |
| `staff_dashboard` | `super_admin`, `admin`, `operations`, `finance`, `support`, `warehouse_manager` |
| `broker_app` | `customs_broker`, `customs_staff` [P] |
| `driver_app` | `driver` |
| `transport_portal` | `transport_owner`, `transport_dispatcher`, `transport_accountant` |
| `china_partner_portal` | `china_partner_admin`, `china_partner_staff` |
| `storage_partner_portal` | none (O34) |

Step 02B permissions (only for resources that exist in 02B; business modules register their own): `organizations.organization.{read,create,update,suspend}`, `organizations.membership.{read,grant,revoke}`, `organizations.platform_membership.{grant,revoke}` (protected), `users.user.{read,create,suspend}`, `roles.role.read`, `roles.permission.read`.

| Permission | super_admin | admin | operations | finance | support |
|---|---|---|---|---|---|
| organizations.organization.read | ✔ | ✔ | ✔ | ✔ | ✔ |
| organizations.organization.create/update/suspend | ✔ | ✔ | | | |
| organizations.membership.read | ✔ | ✔ | ✔ | | |
| organizations.membership.grant/revoke | ✔ | ✔ | | | |
| organizations.platform_membership.grant/revoke | ✔ | | | | |
| users.user.read | ✔ | ✔ | ✔ | ✔ | ✔ |
| users.user.create/suspend | ✔ | ✔ | | | |
| roles.role.read, roles.permission.read | ✔ | ✔ | | | |

Guard rails (approved D-13): a grantor cannot grant a role holding a permission they do not hold; platform-role grants need `organizations.platform_membership.grant` (super_admin only); the last active `super_admin` cannot be revoked or suspended; no self-grant/self-revoke. There is **no** `Gate::before` or role bypass.

**Step 05 addition (D5-11):** protected permissions `services.service.read`, `services.service.manage`, `forms.definition.read`, `forms.definition.manage`, `forms.version.publish`, `forms.submission.read`. `super_admin` and `admin` hold all of them; `operations` holds the three `read` permissions; mutations additionally require a verified second factor. Customers need no permission: they act only on their own submissions (RLS + ownership checks).

**Step 06 addition (D6-18):** protected permissions `shipments.request.read`, `shipments.request.review`, `quotes.quote.manage`, `quotes.quote.issue`, `quotes.fee_rule.read`, `quotes.fee_rule.manage`, `shipments.shipment.read`, `shipments.shipment.advance`, `shipments.shipment.cancel`. `super_admin` and `admin` hold all of them; `operations` holds request read/review, quote manage and issue, fee-rule read, shipment read and advance; `finance` holds request read, fee-rule read and shipment read; `support` none. Cancelling a shipment and managing fee rules are admin-only. Mutations additionally require a verified second factor. Customers need no permission: they act only on their own requests, quotes and shipments (RLS + ownership checks).

## Step 07 permission additions
Protected (staff): `transport.admin.read|offer|settings`, `clearance.admin.read|assign|licence`. Organisation-scoped: `transport.fleet.read|manage`, `transport.job.read|respond`, `transport.trip.assign`, `driver.trip.read|respond|execute`, `clearance.case.read|review|clear`. Role map and notes: [doc 12 §7](12-transport-and-clearance.md).

## Step 08 permission additions
Protected staff: `wallet.account.read`, `wallet.deposit.create|approve`, `finance.charge.read`, `finance.refund.create|approve`, `finance.settlement.manage|approve`, `finance.report.read` (role map and the maker-checker rules in [doc 13](13-wallet-payments-finance.md) §8). Organisation (non-protected): `settlements.read` for `transport_owner` and `transport_accountant`. **No permission exists to approve a customer's wallet deduction or to change a ledger entry**: the customer alone approves, with a fresh OTP.

> **Step 09 additions (doc 14):** staff `sourcing.admin.read/manage`, `bl.admin.read/review`, `shipments.tracking.record` (operations, admin); China Partner `sourcing.job.read/respond` (both partner roles).
