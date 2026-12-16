<?php

declare(strict_types=1);

namespace App\Modules\Wallet\Services;

use App\Modules\Auth\Enums\Audience;
use App\Modules\Auth\Enums\OtpResult;
use App\Modules\Auth\Services\OtpService;
use App\Modules\Auth\Support\LoginIdentifier;
use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The customer's two-step wallet deduction (docs/13, D8-04..D8-11). A request fixes the exact payload (amount, currency,
 * what it pays for) under a hash; ONLY the customer can approve it, with a fresh OTP, within the TTL, once. The approval,
 * the ledger debit, the payment record and the charge turning `paid` commit in ONE transaction. Nothing here can be
 * done by staff, and the database refuses a debit without a matching customer approval.
 */
final class DeductionService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly OtpService $otp,
        private readonly NotificationDispatcher $notifications,
        private readonly AuditRecorder $audit,
    ) {
    }

    /** The canonical payload the customer approves. Never client-supplied. */
    public static function hashPayload(string $requestId, int $accountId, int $customerId, int $amount, string $currency, string $subjectType, string $subjectId, string $purpose): string
    {
        return hash('sha256', json_encode([
            'request_id' => $requestId, 'account_id' => $accountId, 'customer_id' => $customerId, 'amount_minor' => $amount, 'currency' => $currency,
            'subject_type' => $subjectType, 'subject_id' => $subjectId, 'purpose' => $purpose,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** Creates (or returns the live) deduction request that pays an APPROVED charge of the shipment's customer. */
    public function requestForCharge(int $customerId, string $chargeId): array
    {
        $out = DB::transaction(function () use ($customerId, $chargeId): array {
            $charge = $this->lockCharge($customerId, $chargeId);
            if ($charge->status === 'paid') {
                throw new ApiDomainException('charge_already_paid', 409, __('api.finance.charge_already_paid'));
            }
            if ($charge->status !== 'approved') {
                throw new ApiDomainException('charge_not_approved', 409, __('api.finance.charge_not_approved'));
            }
            $existing = DB::table('wallet_deduction_requests')->where('subject_type', 'charge')->where('subject_id', $chargeId)->where('status', 'pending')->lockForUpdate()->first();
            if ($existing !== null) {
                if (Carbon::parse((string) $existing->expires_at)->isFuture()) {
                    return ['id' => (string) $existing->id, 'expired' => false];
                }
                DB::table('wallet_deduction_requests')->where('id', $existing->id)->update(['status' => 'expired', 'decided_at' => now(), 'updated_at' => now()]);
            }
            $account = $this->wallets->accountFor($customerId, (string) $charge->currency_code);
            $id = (string) Str::uuid();
            $hash = self::hashPayload($id, (int) $account->id, $customerId, (int) $charge->amount_minor, (string) $charge->currency_code, 'charge', $chargeId, 'charge_payment');
            DB::table('wallet_deduction_requests')->insert([
                'id' => $id, 'wallet_account_id' => $account->id, 'customer_id' => $customerId, 'amount_minor' => $charge->amount_minor, 'currency_code' => $charge->currency_code,
                'purpose' => 'charge_payment', 'subject_type' => 'charge', 'subject_id' => $chargeId, 'payload_hash' => $hash, 'status' => 'pending', 'requested_by' => $customerId,
                'expires_at' => now()->addMinutes((int) config('portak_wallet.deduction_ttl_minutes')), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('wallet.deduction.requested', ['actor_user_id' => $customerId, 'charge_id' => $chargeId, 'account_id' => (int) $account->id, 'total_minor' => (int) $charge->amount_minor, 'currency_code' => (string) $charge->currency_code]);

            return ['id' => $id, 'expired' => false];
        });

        return $this->show($customerId, $out['id']);
    }

    /** Sends a fresh OTP to the AUTHENTICATED customer's own phone/email (never client-supplied). */
    public function requestOtp(int $customerId, string $requestId, ?string $ip): array
    {
        $request = $this->mine($customerId, $requestId);
        $this->assertLive($request);
        $user = DB::table('users')->where('id', $customerId)->first();
        $identifier = $user->phone !== null ? LoginIdentifier::phone((string) $user->phone) : ($user->email !== null ? LoginIdentifier::email((string) $user->email) : null);
        if ($identifier === null) {
            throw new ApiDomainException('reauth_unavailable', 422, __('api.wallet.reauth_unavailable'));
        }
        $this->otp->request($identifier, Audience::CustomerApp, $ip, 'deduction');

        return ['channel' => $identifier->isEmail() ? 'email' : 'phone', 'sent_to' => $identifier->masked(), 'expires_at' => Carbon::parse((string) $request->expires_at)->toIso8601String()];
    }

    /**
     * Approve = re-authenticate + debit, atomically and at most once. Replaying the same Idempotency-Key for the same
     * request returns the original result; any other replay is refused.
     */
    public function approve(int $customerId, string $requestId, string $code, string $payloadHash, string $idempotencyKey, ?string $ip, ?string $userAgent): array
    {
        $ledgerKey = 'ded:'.$customerId.':'.$idempotencyKey;
        $failure = null;
        $result = DB::transaction(function () use ($customerId, $requestId, $code, $payloadHash, $ledgerKey, $ip, $userAgent, &$failure): ?array {
            $request = $this->mine($customerId, $requestId, true);

            $prior = DB::table('wallet_ledger_entries')->where('idempotency_key', $ledgerKey)->first();
            if ($prior !== null) {
                $approval = DB::table('wallet_deduction_approvals')->where('id', $prior->deduction_approval_id)->first();
                if ($approval === null || (string) $approval->deduction_request_id !== $requestId) {
                    throw new ApiDomainException('approval_already_used', 409, __('api.wallet.approval_already_used'));
                }

                return $this->outcome($customerId, $requestId, true);
            }
            if (in_array($request->status, ['executed', 'rejected'], true)) {
                throw new ApiDomainException('approval_already_used', 409, __('api.wallet.approval_already_used'));
            }
            if (in_array($request->status, ['expired', 'cancelled'], true)) {
                throw new ApiDomainException('approval_expired', 409, __('api.wallet.approval_expired'));
            }
            if (Carbon::parse((string) $request->expires_at)->lte(now())) {
                DB::table('wallet_deduction_requests')->where('id', $requestId)->update(['status' => 'expired', 'decided_at' => now(), 'updated_at' => now()]);
                $failure = ['approval_expired', 409];

                return null;
            }
            if (! hash_equals((string) $request->payload_hash, $payloadHash)) {
                throw new ApiDomainException('payload_changed', 409, __('api.wallet.payload_changed'));
            }
            $charge = $this->lockCharge($customerId, (string) $request->subject_id);
            if ($charge->status !== 'approved' || (int) $charge->amount_minor !== (int) $request->amount_minor || $charge->currency_code !== $request->currency_code) {
                throw new ApiDomainException('payload_changed', 409, __('api.wallet.payload_changed'));
            }
            $account = DB::table('wallet_accounts')->where('id', $request->wallet_account_id)->first();
            if ($account->status !== 'active') {
                throw new ApiDomainException('wallet_frozen', 423, __('api.wallet.wallet_frozen'));
            }
            // Balance check BEFORE the OTP is spent, so a short wallet never burns the customer's code.
            if ($this->wallets->lockedBalance((int) $account->id) < (int) $request->amount_minor) {
                throw new ApiDomainException('insufficient_funds', 402, __('api.wallet.insufficient_funds'));
            }

            $user = DB::table('users')->where('id', $customerId)->first();
            $identifier = $user->phone !== null ? LoginIdentifier::phone((string) $user->phone) : LoginIdentifier::email((string) $user->email);
            if ($this->otp->consume($identifier, $code, Audience::CustomerApp, 'deduction') !== OtpResult::Ok) {
                $failure = ['reauth_failed', 422]; // commit the failed-attempt counter, then refuse

                return null;
            }

            $approvalId = (int) DB::table('wallet_deduction_approvals')->insertGetId([
                'deduction_request_id' => $requestId, 'customer_id' => $customerId, 'decision' => 'approved', 'amount_minor' => $request->amount_minor,
                'currency_code' => $request->currency_code, 'payload_hash' => $request->payload_hash, 'auth_method' => 'otp', 'ip' => $ip,
                'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 200), 'decided_at' => now(),
            ]);
            $entryId = $this->wallets->appendEntry($account, 'debit', (int) $request->amount_minor, 'deduction', $ledgerKey, 'charge', (string) $request->subject_id, $approvalId, $customerId);
            DB::table('wallet_deduction_requests')->where('id', $requestId)->update(['status' => 'executed', 'decided_at' => now(), 'executed_at' => now(), 'updated_at' => now()]);
            DB::table('payments')->insert([
                'id' => (string) Str::uuid(), 'charge_id' => $charge->id, 'deduction_request_id' => $requestId, 'ledger_entry_id' => $entryId,
                'amount_minor' => $request->amount_minor, 'currency_code' => $request->currency_code, 'created_at' => now(),
            ]);
            DB::table('charges')->where('id', $charge->id)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            $this->audit->record('wallet.deduction.approved', [
                'actor_user_id' => $customerId, 'charge_id' => (string) $charge->id, 'account_id' => (int) $account->id, 'total_minor' => (int) $request->amount_minor,
                'currency_code' => (string) $request->currency_code, 'auth_method' => 'otp',
            ]);
            $shipment = DB::table('shipments')->where('id', $charge->shipment_id)->first();
            $this->notifications->notify($customerId, 'payment_completed', [
                'amount' => (string) $request->amount_minor, 'currency' => (string) $request->currency_code, 'tracking_number' => (string) $shipment->tracking_number,
            ], $shipment->organization_id === null ? null : (int) $shipment->organization_id);

            return $this->outcome($customerId, $requestId, false);
        });
        if ($failure !== null) {
            throw new ApiDomainException($failure[0], $failure[1], __('api.wallet.'.$failure[0]));
        }

        return $result;
    }

    public function reject(int $customerId, string $requestId): array
    {
        $expired = false;
        DB::transaction(function () use ($customerId, $requestId, &$expired): void {
            $request = $this->mine($customerId, $requestId, true);
            if ($request->status !== 'pending') {
                throw new ApiDomainException($request->status === 'expired' || $request->status === 'cancelled' ? 'approval_expired' : 'approval_already_used', 409, __('api.wallet.'.($request->status === 'expired' || $request->status === 'cancelled' ? 'approval_expired' : 'approval_already_used')));
            }
            if (Carbon::parse((string) $request->expires_at)->lte(now())) {
                DB::table('wallet_deduction_requests')->where('id', $requestId)->update(['status' => 'expired', 'decided_at' => now(), 'updated_at' => now()]);
                $expired = true;

                return;
            }
            DB::table('wallet_deduction_approvals')->insert([
                'deduction_request_id' => $requestId, 'customer_id' => $customerId, 'decision' => 'rejected', 'amount_minor' => $request->amount_minor,
                'currency_code' => $request->currency_code, 'payload_hash' => $request->payload_hash, 'auth_method' => 'session', 'decided_at' => now(),
            ]);
            DB::table('wallet_deduction_requests')->where('id', $requestId)->update(['status' => 'rejected', 'decided_at' => now(), 'updated_at' => now()]);
            $this->audit->record('wallet.deduction.rejected', ['actor_user_id' => $customerId, 'charge_id' => (string) $request->subject_id]);
        });
        if ($expired) {
            throw new ApiDomainException('approval_expired', 409, __('api.wallet.approval_expired'));
        }

        return $this->show($customerId, $requestId);
    }

    /** Marks every pending request past its expiry. Idempotent; returns how many. */
    public function expireDue(): int
    {
        return DB::table('wallet_deduction_requests')->where('status', 'pending')->where('expires_at', '<=', now())->update(['status' => 'expired', 'decided_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, mixed> */
    public function listFor(int $customerId, ?string $status): array
    {
        $q = DB::table('wallet_deduction_requests')->where('customer_id', $customerId)->orderByDesc('created_at')->orderByDesc('id')->limit(100);
        if ($status !== null) {
            $q->where('status', $status);
        }

        return ['requests' => $q->get()->map(fn ($r): array => $this->present($r))->all()];
    }

    /** @return array<string, mixed> */
    public function show(int $customerId, string $requestId): array
    {
        return $this->present($this->mine($customerId, $requestId));
    }

    /** @return array<string, mixed> */
    private function outcome(int $customerId, string $requestId, bool $replayed): array
    {
        $request = $this->mine($customerId, $requestId);
        $charge = DB::table('charges')->where('id', $request->subject_id)->first();

        return [
            'request' => $this->present($request),
            'charge' => ['id' => $charge->id, 'status' => $charge->status, 'amount_minor' => (int) $charge->amount_minor, 'currency' => $charge->currency_code, 'paid_at' => $charge->paid_at === null ? null : Carbon::parse((string) $charge->paid_at)->toIso8601String()],
            'balance_minor' => (int) DB::table('wallet_balances')->where('wallet_account_id', $request->wallet_account_id)->value('balance_minor'),
            'replayed' => $replayed,
        ];
    }

    /** @return array<string, mixed> */
    private function present(object $r): array
    {
        $status = $r->status === 'pending' && Carbon::parse((string) $r->expires_at)->lte(now()) ? 'expired' : $r->status;

        return [
            'id' => (string) $r->id, 'status' => $status, 'purpose' => $r->purpose, 'subject_type' => $r->subject_type, 'subject_id' => (string) $r->subject_id,
            'amount_minor' => (int) $r->amount_minor, 'currency' => $r->currency_code, 'payload_hash' => $r->payload_hash,
            'expires_at' => Carbon::parse((string) $r->expires_at)->toIso8601String(), 'created_at' => Carbon::parse((string) $r->created_at)->toIso8601String(),
        ];
    }

    private function assertLive(object $request): void
    {
        if ($request->status !== 'pending' || Carbon::parse((string) $request->expires_at)->lte(now())) {
            throw new ApiDomainException('approval_expired', 409, __('api.wallet.approval_expired'));
        }
    }

    private function mine(int $customerId, string $requestId, bool $lock = false): object
    {
        $q = Str::isUuid($requestId) ? DB::table('wallet_deduction_requests')->where('id', $requestId)->where('customer_id', $customerId) : null;
        $row = $q === null ? null : ($lock ? $q->lockForUpdate()->first() : $q->first());
        if ($row === null) {
            throw new ApiDomainException('deduction_request_not_found', 404, __('api.wallet.deduction_request_not_found'));
        }

        return $row;
    }

    /** Locks a charge that belongs to a shipment of THIS customer; anything else is "not found". */
    private function lockCharge(int $customerId, string $chargeId): object
    {
        $owned = Str::isUuid($chargeId) && DB::table('charges as c')->join('shipments as s', 's.id', '=', 'c.shipment_id')->where('c.id', $chargeId)->where('s.customer_id', $customerId)->exists();
        $row = $owned ? DB::table('charges')->where('id', $chargeId)->lockForUpdate()->first() : null; // lock the charge ONLY (shipment-then-charge order elsewhere)
        if ($row === null) {
            throw new ApiDomainException('charge_not_found', 404, __('api.finance.charge_not_found'));
        }

        return $row;
    }
}
