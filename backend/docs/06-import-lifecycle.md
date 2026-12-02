# 06 – Import Entry Paths & the Shared Shipment Lifecycle

> **Important – OPEN item.** The repository and the addendum text provided so far do **not** define the "three Import entry paths". The labels below (A/B/C) are **working assumptions** inferred from the confirmed decisions (China Partner sourcing, transport companies). They must be confirmed or replaced by the product owner. The **convergence design does not depend on the exact definition**: a path only decides how a shipment *comes into existence*; after the convergence point every shipment behaves identically.

## 1. Working assumptions (to be confirmed)

| Path | Working label | Meaning (assumed) |
|---|---|---|
| A | Clearance-only import | Customer already has goods / a supplier and asks Portak for customs clearance (and optionally delivery) |
| B | Sourced import via China Partner | Customer requests sourcing; China Partner quotes; Portak quotes customer; accepted order becomes a shipment |
| C | **Undefined** | Candidate: Portak-managed end-to-end import (freight forwarding + clearance + delivery) – **needs confirmation** |

## 2. Design

Every path produces a **`shipment_request`** carrying:
- `entry_path` (enum, extensible),
- the **form submission** (exact form version used) describing the request,
- the customer, country, and the services requested.

After path-specific pre-steps and approvals, the request **converges** by creating a `shipments` row at the **`accepted` state** (the convergence point). From there the lifecycle is identical.

```mermaid
flowchart TD
    subgraph "Path-specific front part"
      A1[A: Customer submits import/clearance form] --> A2[Portak review + Portak quote]
      B1[B: Customer submits sourcing form] --> B2[Assign China Partner] --> B3[Partner quotation] --> B4[Portak customer quote]
      C1[C: path TBD - e.g. Portak-managed end-to-end form] --> C2[Portak review + quote]
    end
    A2 --> Q{Customer accepts quote / confirms charges}
    B4 --> Q
    C2 --> Q
    Q -->|charge approval only - no money movement| CP[[CONVERGENCE: shipment created at 'accepted']]
    CP --> S1[awaiting_payment_authorization?]
    S1 -->|separate deduction approval per deduction| S2[in_clearance]
    S2 --> S3[customs_hold / customs_released]
    S3 --> S4[in_warehouse]
    S4 --> S5[transport_assigned: job to transport company → trip with truck + driver]
    S5 --> S6[in_transit]
    S6 --> S7[delivered: delivery confirmation + proof of delivery]
    S7 --> S8[closed: settlement of transport company, finance close]
```

## 3. Shared lifecycle (PROPOSED states)

Legacy states: `pending, in_clearance, customs_hold, customs_released, in_warehouse, assigned_driver, in_transit, delivered, cancelled`. Proposed shared set (extends, keeps legacy meanings):

`accepted → in_clearance ⇄ customs_hold → customs_released → in_warehouse → transport_assigned → in_transit → delivered → closed`, plus `cancelled` (allowed only from defined states with reason).
Path-specific pre-states live on the **request** (e.g. `sourcing_*`, `awaiting_quote`), not on the shipment.

Transition rules:
- Transitions are executed by a single `ShipmentLifecycleService`; clients never set status directly; each transition has required role/permission, preconditions and writes `shipment_status_history` + audit.
- `transport_assigned` requires a trip with a vehicle and driver from the **same** transport company.
- `delivered` requires a **delivery confirmation** and **proof of delivery**; Portak acceptance precedes `closed`.
- `closed` requires charges settled and the transport settlement line created.

## 4. Where money enters (D2 applied)

1. Customer **approves charges/fees** (`charge_approvals`) – informational/contractual, **no deduction**.
2. For **each** wallet deduction needed (e.g. clearance fees, freight, customs duty top-up), the system creates a **separate `wallet_deduction_request`** and the customer gives a **separate approval**; each produces its own ledger debit and audit trail.
3. Approving the quote or the fees never pays anything by itself; the lifecycle may block at a "payment authorisation" gate until the required deductions are approved (blocking rules OPEN per service).

## 5. What differs per path vs. what is shared

| Aspect | Path-specific | Shared after convergence |
|---|---|---|
| Intake form | Yes (dynamic form per service/path) | Stored identically as a form submission + version |
| Pricing | A/C: Portak quote · B: partner quotation → Portak quote | `charges` rows |
| Parties | B adds China Partner organisation | Customer, broker, warehouse, transport company |
| Status before `accepted` | Request-level states | – |
| Status from `accepted` | – | One state machine |
| Documents | Different required sets via form file requirements | One documents model, one storage |
| Tracking | – | One tracking API and notifications |
| Wallet | – | Same charge approval + individual deduction approval rules |

## 6. Consequences for implementation

- One `shipments` table with `entry_path`; no per-path shipment tables.
- Path-specific logic lives in modules **before** the convergence point (Forms/Quotes/ChinaPartners) and talks to Shipments through one service contract: `ShipmentIntake::createFromRequest(ShipmentRequest)`.
- Adding a fourth path later = new intake module + new enum value, zero changes to the lifecycle.
