# 13 · Wallet, payments, refunds, settlements and duties charges (Step 08)

Status: **implemented in Step 08** (roadmap Phase 4, items 1–4; item 5, the security review, is still due before production). Marks: [C] confirmed by the owner, [P] proposed by the implementer, OPEN (doc 07, D8-xx and O71+).
Out of scope, by instruction: China Partner (Phase 5), B/L Path 2, payment gateways and cards (O73), a PIN re-authentication method (O72).

## 1. Principles
1. **Money is integer minor units plus a 3-letter currency code.** Only `SDG` is configured today (`config/portak_wallet.php`); more come with country packs (O71). [P]
2. **The append-only ledger is the record of truth.** `wallet_balances` is a cache moved by a database trigger and constrained `>= 0`: an overdraft is impossible even for buggy code. `portak:wallet:reconcile` (daily) proves cache = ledger. [C: append-only, atomic]
3. **A deduction needs the customer's own approval of the exact payload.** [C] Nobody else — no role, no permission, no route — can approve a deduction, create an approval, or edit/delete a ledger entry. The database enforces it (triggers + RLS + revoked privileges), not only the code.
4. **Maker-checker** for every staff-side money change: deposits, refunds, settlements. The approver is a different user (CHECK constraints). [C]
5. The fee approval (accepting a price) and the deduction approval (spending the wallet) are **two separate approvals**. [C]

## 2. Wallet
- One `wallet_accounts` row per (customer user, currency), created on first use; owner and currency are immutable. A frozen account cannot be debited.
- Ledger kinds: `deposit` (credit), `refund` (credit), `deduction` (debit, needs an approved `wallet_deduction_approvals` row). No adjustment kind, no staff reversal: a mistake is corrected by a refund request. Every entry has a unique `idempotency_key` (`dep:{id}`, `ref:{id}`, `ded:{user}:{Idempotency-Key}`).
- RLS: the owner sees their account, balance and ledger; staff with platform access read. The customer context may INSERT only `deduction` entries on its own account; platform may INSERT only `deposit`/`refund` credits. The runtime DB role has no UPDATE/DELETE on the ledger, approvals, payments, charge approvals (`postgres-roles.sql`).

## 3. Charges (D8-13…D8-19)
`proposed → approved → paid`; `void` from proposed/approved; `paid` and `void` are final.
- Sources: `quote_line` (copied at quote acceptance, Step 06) and `customs_duties` (§4).
- **Approve** (`POST /customer/charges/{id}/approve`): the shipment customer accepts the FEE; writes `charge_approvals` (IP, user agent); **moves no money**; idempotent.
- **Pay** (`POST /customer/charges/{id}/pay`): needs an approved, unpaid charge; creates the deduction request (§5) or returns the live one.
- `paid` is set only together with a `payments` row proving an executed, approved deduction of exactly the charge amount (trigger).
- Only the shipment's `customer_id` can approve/pay; other members of the customer's organisation can read the charges (`payable_by_me` tells the app). [P]
- RLS on `charges`: platform or the shipment customer write; the assigned customs office may only INSERT its `customs_duties` charge as `proposed` and flip it to `void`. This closes the D7-21 gap (module-party orgs could write charges).
- **Closing a shipment** (`delivered → closed`) needs every charge `paid` or `void`, else `409 charges_outstanding`. `gated_stages` is now empty. **Cancelling** voids unpaid charges and cancels their live deduction requests; paid ones stay and need a refund request (O75). [P]

## 4. Duties become a claim (settles O21/O66 as a proposal)
`ClearanceService::assessDuties` still records the append-only assessment, and now also calls `ChargeService::syncDutiesCharge`: one `customs_duties` charge (`{"en":"Customs duties","ar":"الرسوم الجمركية"}`, service `customs_clearance`) in the assessed currency, `proposed`. A re-assessment voids the previous unpaid duties charge and creates a new one; zero total creates none; if the previous one is already **paid** the re-assessment is refused (`409 duties_already_paid`). The customer then approves and pays it like any charge. Who compensates the office is OPEN (O76). [P]

## 5. Deduction requests and approval (D8-04…D8-11)
Flutter `WalletRepository.deduct` is two steps: request, then explicit approval.
1. `POST /customer/charges/{id}/pay` → request `{id, status, amount_minor, currency, payload_hash, expires_at}`. `payload_hash = sha256(canonical JSON {request_id, account_id, customer_id, amount_minor, currency, subject_type, subject_id, purpose})`, computed by the server. TTL **10 minutes** [P, O72]; one pending request per charge (partial unique index).
2. `POST /customer/wallet/deduction-requests/{id}/otp` (throttled 5/min) sends a fresh OTP to the **authenticated user's own** phone (or email), purpose `deduction`; it is never client-supplied. `OtpService` gained an optional `purpose` (default `login`; existing behaviour unchanged).
3. `POST /customer/wallet/deduction-requests/{id}/approve` with header `Idempotency-Key` (8–60 chars, required) and body `{auth:{method:"otp",code}, payload_hash}` (throttled 10/min). In ONE transaction: row locks, replay check, status/expiry, hash match, charge still approved, balance check **before** the OTP is spent, OTP consume, approval row, ledger debit, request `executed`, `payments` row, charge `paid`, audit, notification.
4. `POST …/{id}/reject` records a `rejected` decision (no re-auth needed).

| Situation | Response |
|---|---|
| success / replay of the same key on the same request | `200` (`replayed: true` on replay), same body |
| same request, another key, or already rejected/executed | `409 approval_already_used` |
| TTL passed or cancelled (lazy check + `portak:wallet:expire` every 5 min) | `409 approval_expired` |
| hash differs from the request, or charge changed | `409 payload_changed` |
| balance too small (code not burnt) | `402 insufficient_funds` |
| wrong/expired/locked OTP (attempt counted) | `422 reauth_failed` |
| missing/invalid `Idempotency-Key` | `422 idempotency_key_required` |
| someone else's request / charge | `404` |

## 6. Deposits and refunds (maker-checker)
- **Deposit** (`POST /admin/finance/deposits`, `wallet.deposit.create`): staff record a bank transfer / cash / other with an optional external reference (unique per method while not rejected → `409 deposit_reference_exists`). A different user approves (`…/approve`, `wallet.deposit.approve`; same user → `403 maker_checker_violation`): ledger credit + status in one transaction + `wallet_credited` notification. Reject needs a reason. Gateways/cards: hidden until O73.
- **Refund** (`POST /admin/finance/refund-requests`, `finance.refund.create`): only for a `paid` charge; amount ≤ paid − refunded − pending requests (`422 refund_exceeds_paid`); approved by another user → `refund` credit to the payer's wallet and `charges.refunded_minor` grows. The original debit is never edited.

## 7. Transport settlements (D8-24…D8-27)
`draft → submitted → approved → paid`. `POST /admin/finance/settlements` (`finance.settlement.manage`) for a `transport_company`; lines (`trip_id` unique forever, trip `delivered` and of the same company, amount > 0) only while draft; `submit` needs ≥ 1 line; `approve`/`reject`/`pay` need `finance.settlement.approve` and a user who is **neither creator nor submitter**; reject returns it to `draft` with a reason; `pay` records `payment_reference` and who paid (the payout itself is external; no ledger for organisations). Amounts are typed by finance because trip payout pricing is OPEN (O74). A company with `settlements.read` sees only its own non-draft settlements (`GET /transport/settlements[/{id}]`); `settlement_paid` notifies its owner/accountant users.

## 8. Permissions (D8-20)
Protected staff: `wallet.account.read`, `wallet.deposit.create|approve`, `finance.charge.read`, `finance.refund.create|approve`, `finance.settlement.manage|approve`, `finance.report.read`. `finance` holds all; `operations` gets `finance.charge.read`; `admin`/`super_admin` via `$all`. Organisation permission `settlements.read` → `transport_owner`, `transport_accountant` (and `admin` through the grant ceiling). **No permission approves a deduction or edits a ledger entry.** Staff mutations need `second_factor.verified`.

## 9. Endpoints
Customer: `GET /customer/wallet`, `GET /customer/wallet/ledger?currency=&limit=&before_id=`, `GET /customer/charges?shipment_id=`, `POST /customer/charges/{id}/approve|pay`, `GET /customer/wallet/deduction-requests[?status=]`, `GET …/{id}`, `POST …/{id}/otp|approve|reject`.
Staff: `GET /admin/wallets[?user_id=]`, `GET /admin/wallets/{account}/ledger`, `GET /admin/finance/charges`, `GET|POST /admin/finance/deposits` (+ `{id}/approve|reject`), `GET|POST /admin/finance/refund-requests` (+ `{id}/approve|reject`), `GET|POST /admin/finance/settlements`, `GET …/{id}`, `POST …/{id}/lines`, `DELETE …/{id}/lines/{line}`, `POST …/{id}/submit|approve|reject|pay`, `GET /admin/finance/summary?currency=` (totals and `reconciled`).
Transport portal: `GET /transport/settlements[/{id}]`.
Commands: `portak:wallet:expire` (5 min), `portak:wallet:reconcile` (daily 03:00; exit 1 on any mismatch).
Notifications: `wallet_credited`, `payment_completed`, `settlement_paid` (en/ar). Audit: `finance.*`, `wallet.deduction.*` (critical, append-only).

## 10. Flutter mapping (`docs/api_readiness_report.md`)
| Flutter | Server |
|---|---|
| `WalletRepository.balance` | `GET /customer/wallet` (`accounts[].balance_minor`, `currency`) |
| `WalletRepository.transactions` | `GET /customer/wallet/ledger` |
| `WalletRepository.deduct` (request) → `DeductionApproval.approvedByCustomer` | `POST /customer/charges/{id}/pay` → show the amount and `expires_at` → `POST …/otp` → `POST …/approve` with the OTP and `payload_hash`; the server refuses anything not approved by the customer |
| `TrackingRepository.markPaid` | pay flow above; requires an accepted quote (a charge exists only after acceptance) and an approved fee |
| Payment methods other than the wallet | still hidden (O73) |
| Currency code | `SDG` per country config; not customer-selectable (O71) |
