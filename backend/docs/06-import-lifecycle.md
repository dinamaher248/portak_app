# 06 – Import Entry Paths & the Shared Shipment Lifecycle

**How to read this document**

- **[C] CONFIRMED** – stated by the product owner. The three Import entry paths and their step lists (§1–§4) are confirmed.
- **[P] PROPOSED** – the architect's design to realise the confirmed paths. Not a product requirement until approved.
- **[OPEN]** – undecided; tracked in [doc 07](07-foundation-alignment-and-open-items.md).
- Intake field lists below are **illustrative**. Actual fields are configured per request type and per service through the Dynamic Form Engine (D4) and are not a confirmed field list.

## 1. The three Import entry paths

| | Path 1 | Path 2 | Path 3 |
|---|---|---|---|
| Name [C] | **New Importer – Not Purchased Yet** | **Already Shipped – Not Arrived Yet** | **Already Purchased – Select Required Services** |
| `entry_path` key [P] | `new_importer` | `already_shipped` | `already_purchased` |
| Customer situation [C] | Has not purchased the goods | Has purchased and shipped the goods; they have not arrived | Has purchased the goods |
| Customer provides [C] | Product specifications | Bill of Lading (B/L) | Selection of only the services needed |
| China Partner [C] | **Required** – sourcing and price | **Not involved** | **Not involved** |
| Price comes from | China Partner price (incl. delivery to the customer) [C] + Portak local costs [C] | Portak fees for the requested procedures [P] | Fee rules for the selected services [P] |
| Services in scope | Sourcing + the local services needed to deliver; derived from the final quotation [P] | Remaining procedures "according to the requested service" [C]: e.g. shipment follow-up, customs clearance, inland transport | Exactly the services the customer selected [C] |
| Form(s) [P] | `import.new_importer` | `import.already_shipped` | `import.already_purchased` + one form per selected service |

**Only Path 1 involves the China Partner.** Paths 2 and 3 never create sourcing records, never expose requests to partners, and never depend on partner functionality.

## 2. Path 1 – New Importer (not purchased yet)

| # | Actor | Step | Tag |
|---|---|---|---|
| 1 | Customer | Submits product specifications | [C] |
| 2 | Portak operations | Checks completeness; may ask the customer for clarification | [P] |
| 3 | Portak | Assigns the sourcing request to a China Partner (creates a sourcing assignment) | [C] |
| 4 | China Partner | Reviews specifications; may ask clarifying questions through Portak | [P] |
| 5 | China Partner | Provides the product price **including delivery to the customer** (versioned sourcing quotation with validity) | [C] |
| 6 | Portak | Adds the applicable local costs and prepares the final customer quotation | [C] |
| 7 | Customer | Reviews the quotation and accepts or rejects it | [C] |
| 8 | System | Accept → convergence (§6). Reject → request closed `rejected` with reason | [P] |

Intake (illustrative): product description and specifications per item, quantities, requirements/target, reference images or spec sheets, destination and delivery location, contact.
Visibility: the partner sees the specification and Portak's questions, **not** the customer's identity by default (O2) and never the customer's final price. The customer never sees the partner price unless Portak decides so (O3).

Path-specific records: `sourcing_requests`, `sourcing_assignments`, `sourcing_clarifications`, `sourcing_quotations(+items)`. Their creation is **blocked at database level** for any other entry path (doc 02 §4).

## 3. Path 2 – Already Shipped (not arrived yet)

| # | Actor | Step | Tag |
|---|---|---|---|
| 1 | Customer | Uploads the **Bill of Lading (B/L)** (required) | [C] |
| 2 | Customer | Provides goods description and the requested services; enters/confirms key B/L data | [P] |
| 3 | Portak operations | Reviews and verifies the B/L (verified / rejected with reason; the customer can correct and resubmit) | [P] |
| 4 | Portak | Handles the remaining required procedures according to the requested service: shipment follow-up, customs clearance, applicable fees, inland transport | [C] |
| 5 | Portak / customer | Quotation for the requested services and customer acceptance **before** convergence | [P] / [OPEN O22] |
| 6 | System | Convergence (§6); B/L tracking continues until arrival | [P] |

If O22 is resolved as "no upfront quotation" (fees arise as charges), convergence is triggered by B/L verification instead of quotation acceptance. Everything after convergence is unchanged.

### 3.1 Bill of Lading support [P]

| Capability | Design |
|---|---|
| Upload | Required file (document type `bill_of_lading`) enforced by the path's form file requirements; private storage, checksum, size/type whitelist, malware scan |
| Structured data | `bills_of_lading`: B/L number, carrier/shipping line, vessel and voyage, port of loading/discharge, ETD/ETA, consignee, container numbers (`bl_containers`) |
| Verification | Statuses `uploaded → under_review → verified` or `rejected` (reason); a rejected B/L can be replaced – each replacement is a new version, old versions are kept |
| Integrity | A verified B/L file is immutable; unique `(carrier, bl_number)` among non-rejected records to stop duplicates (rule to be confirmed with operations, O23) |
| Tracking | `shipment_tracking_events` (type, location, occurred_at, source). Source is `manual` (operations) first; carrier/vessel-tracking API integration behind an interface later (O23) |
| Notifications | ETA change, vessel departed/arrived, B/L rejected → customer notification (translatable) |
| Lifecycle link | An `arrived` tracking event drives the shipment from `international_transit` to `arrived` (via the lifecycle service) |
| Access | Customer (own), operations, customs broker (assigned) – **not** China Partner, **not** transport companies |

## 4. Path 3 – Already Purchased (select required services)

| # | Actor | Step | Tag |
|---|---|---|---|
| 1 | Customer | Selects **only** the services needed, e.g. sea freight, customs clearance, inland transportation, shipment insurance | [C] |
| 2 | Customer | Fills the common goods/shipment form and **one form per selected service** | [P] |
| 3 | System | Builds the request and the quotation according to the selected services | [C] |
| 4 | Portak operations | Optional review before the quotation is issued (auto-issue vs review is configurable) | [P] / [OPEN O24] |
| 5 | Customer | Accepts or rejects the quotation | [P] |
| 6 | System | Convergence (§6) | [P] |

Rules [P]:
- The customer is never forced to buy the whole import workflow. The quotation contains lines **only** for selected services; unselected services do not appear in the quote, the shipment scope, the lifecycle or billing.
- The list "sea freight, customs clearance, inland transportation, shipment insurance" is described as examples [C]; the real catalogue is configured per country through `services` (O24). A service is offered only when its fulfilment capability is released (roadmap, doc 05).
- Adding a service after submission creates a quotation revision / amendment; removing one after acceptance is OPEN (O24).
- Dependencies between services (for example whether insurance can be bought without sea freight) are **not assumed**; if the business wants such rules they are configurable data and tracked as O24.

## 5. Intake and workflow comparison

| Aspect | Path 1 `new_importer` | Path 2 `already_shipped` | Path 3 `already_purchased` |
|---|---|---|---|
| Primary customer input | Product specifications | B/L upload + requested services | Selected services + per-service forms |
| Mandatory evidence | Specifications (form-configured) | **B/L file** | Per-service form requirements (e.g. invoice for clearance) |
| First reviewer | Portak operations | Portak operations (B/L verification) | System, optional operations review |
| China Partner | Yes – sourcing assignment and quotation | No | No |
| Quotation inputs | Partner quotation + local cost lines | Fee rules for requested services (O22) | Fee rules for selected services |
| Path-specific records | `sourcing_*` | `bills_of_lading`, `bl_containers` | `shipment_request_services` with per-service submissions |
| Request-level status detail | Sourcing assignment status | B/L status | Per-service status |
| Shipment scope | Derived from accepted quotation | Requested services | Selected services |
| First shipment stage (typical) | `procurement` | `international_transit` | First in-scope stage |

## 6. Convergence [P]

All three paths produce a **`shipment_request`** (customer, `entry_path`, country, root form submission with exact form version). Each path then runs its own pre-acceptance workflow and finishes with the same events: a **customer quotation** is issued and the customer accepts or rejects it.

**Convergence point:** acceptance of the quotation calls one service, `ShipmentConvergenceService::createFromAcceptedQuote(CustomerQuote)`, which in a single idempotent transaction:
1. creates the `shipments` row (`entry_path`, customer, country, links to request and accepted quote),
2. copies the accepted quote's service lines into `shipment_services` (the **scope**),
3. links path artefacts: sourcing order (Path 1), B/L (Path 2, and later for others), per-service submissions (Path 3),
4. creates the initial `charges` from quote lines (no wallet movement),
5. writes the first `shipment_status_history` row and an audit record.

A unique constraint allows at most one shipment per accepted quote.

```mermaid
flowchart TD
  subgraph P1["Path 1 - New Importer, not purchased yet"]
    P1a["Customer submits product specifications"] --> P1b["Portak assigns request to a China Partner"]
    P1b --> P1c["China Partner submits product price incl. delivery to customer"]
    P1c --> P1d["Portak adds local costs and issues final customer quotation"]
  end
  subgraph P2["Path 2 - Already Shipped, not arrived yet"]
    P2a["Customer uploads Bill of Lading"] --> P2b["Portak verifies B/L and requested services"]
    P2b --> P2c["Quotation for requested services - PROPOSED, see O22"]
  end
  subgraph P3["Path 3 - Already Purchased, select services"]
    P3a["Customer selects required services"] --> P3b["System builds request and quotation from selected services"]
  end
  P1d --> Q{"Customer accepts quotation?"}
  P2c --> Q
  P3b --> Q
  Q -- "Reject" --> R["Request closed as rejected"]
  Q -- "Accept - no money movement" --> CP[["CONVERGENCE: shipment created with service scope"]]
  CP --> L["Shared shipment lifecycle - service-driven stages"]
```

## 7. Shared lifecycle with service-driven stages [P]

Legacy statuses (`pending, in_clearance, customs_hold, customs_released, in_warehouse, assigned_driver, in_transit, delivered, cancelled`) are extended so that a shipment can start before arrival and so that "in transit" is unambiguous:

```mermaid
stateDiagram-v2
  [*] --> accepted
  accepted --> procurement : Path 1 only
  accepted --> international_transit
  procurement --> international_transit
  international_transit --> arrived
  arrived --> in_clearance
  in_clearance --> customs_hold
  customs_hold --> in_clearance
  in_clearance --> customs_released
  customs_released --> in_warehouse
  customs_released --> transport_assigned
  in_warehouse --> transport_assigned
  transport_assigned --> inland_in_transit
  inland_in_transit --> delivered
  delivered --> closed
  closed --> [*]
```

`cancelled` is reachable from defined states with a reason and permission.

**Stage applicability** – a stage exists for a shipment only if a service in its scope owns it; other stages are recorded as `not_in_scope` and skipped:

| Stage(s) | Owned by service (keys are [P]) |
|---|---|
| `procurement` | `sourcing` (Path 1) |
| `international_transit`, `arrived` | `sea_freight` or `shipment_follow_up` (B/L tracking) |
| `in_clearance`, `customs_hold`, `customs_released` | `customs_clearance` |
| `in_warehouse` | Only if goods are held in a Portak warehouse (warehouse scope OPEN) |
| `transport_assigned`, `inland_in_transit`, `delivered` | `inland_transport` |
| `closed` | Always |
| *(overlay, no stage)* | `shipment_insurance` – a policy record and documents attached to the shipment |

Examples: a Path 3 shipment with only `customs_clearance` runs `accepted → in_clearance → customs_released → closed`; one with only `inland_transport` runs `accepted → transport_assigned → … → delivered → closed`; a Path 2 shipment starts at `international_transit` and then follows its requested services.

Rules:
- Only `ShipmentLifecycleService` changes status; each transition has permission, preconditions, history and audit. Clients never set status.
- `transport_assigned` requires a trip whose driver (and vehicle, when assigned – O46) belong to the **same** transport company, and that company is the one that gave company acceptance. Whether it additionally requires the **driver's** acceptance is OPEN (O44). A transport job exists only when inland transport is in scope. If no driver is assigned before the driver-assignment deadline (Admin-configurable; **proposed default 30 min, not client-confirmed**), the shipment does **not** reach `transport_assigned`; the job returns to the office/reassignment workflow (shipment status stays `customs_released`/`in_warehouse`). What happens after a driver rejection or counter-price is OPEN (O39–O41).
- `delivered` requires delivery confirmation and proof of delivery. `closed` requires in-scope charges settled and, where applicable, the transport settlement line.
- Legacy mapping: `assigned_driver → transport_assigned`, `in_transit → inland_in_transit`, `pending →` request-level statuses (`draft … quoted`), others unchanged.

Request-level statuses (common) [P]: `draft, submitted, in_review, awaiting_customer, quoted, accepted, rejected, expired, cancelled`. Path detail lives in side records (sourcing assignment status, B/L status, per-service status), not in extra request states.

## 8. Three separate customer decisions (D2 applied) [P]

| Decision | Record | Effect |
|---|---|---|
| Accept a **quotation** | `customer_quote_decisions` | Commercial acceptance; creates the shipment; **no money movement** |
| Approve a **charge/fee** | `charge_approvals` | Confirms an amount owed; **no deduction** |
| Approve a **wallet deduction** [C] | `wallet_deduction_approvals` – one per deduction | The only thing that can authorise a ledger debit |

None of the three implies another. Any payment the paths require (for example paying the product price or clearance fees) is a separate deduction request with its own approval.

## 9. Implementation consequences [P]

- One `shipments` table with `entry_path`; no per-path shipment tables.
- The `Shipments` module exposes an intake contract implemented by three path strategies (`NewImporterIntake`, `AlreadyShippedIntake`, `AlreadyPurchasedIntake`); adding a path = new strategy + enum value, no lifecycle change.
- `Quotes` builds quotations from lines supplied through a `QuoteLineSource` contract (fee rules, manual lines, and – for Path 1 only – the accepted partner quotation). `Quotes` does not depend on `ChinaPartners`.
- Tests: Path 2/3 requests can never create sourcing records; a Path 2 request cannot be submitted without a B/L; a Path 3 quote contains only selected services; each path converges into an identical shipment shape.

## 10. Open points specific to this document

Tracked in doc 07: O20 (meaning of "including delivery to the customer"), O21 (local costs: estimate vs binding), O22 (Path 2 quotation and mandatory services), O23 (B/L verification and tracking source), O24 (Path 3 catalogue, dependencies, amendments, auto-issue), O25 (Path 1 post-acceptance procurement and payments), O26 (quotation validity and renegotiation), O27 (one vs several China Partners per request), O28 (launch order and service availability gating).
