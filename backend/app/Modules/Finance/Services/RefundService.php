<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Wallet\Services\WalletService;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Refunds of PAID charges back into the payer's wallet, maker-checker (D8-23): creator != approver. The refund is a
 * `refund` credit in the ledger (never an edit of the original debit) and `charges.refunded_minor` grows by it.
 */
final class RefundService
{
    public function __construct(private readonly WalletService $wallets, private readonly NotificationDispatcher $notifications, private readonly AuditRecorder $audit)
    {
    }

    /** @return array<string, mixed> */
    public function create(int $actorId, string $chargeId, int $amount, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $chargeId, $amount, $reason): array {
            $charge = Str::isUuid($chargeId) ? DB::table('charges')->where('id', $chargeId)->lockForUpdate()->first() : null;
            if ($charge === null) {
                throw new ApiDomainException('charge_not_found', 404, __('api.finance.charge_not_found'));
            }
            if ($charge->status !== 'paid') {
                throw new ApiDomainException('charge_not_paid', 409, __('api.finance.charge_not_paid'));
            }
            $pending = (int) DB::table('refund_requests')->where('charge_id', $chargeId)->where('status', 'pending')->sum('amount_minor');
            if ($amount < 1 || $amount > (int) $charge->amount_minor - (int) $charge->refunded_minor - $pending) {
                throw new ApiDomainException('refund_exceeds_paid', 422, __('api.finance.refund_exceeds_paid'));
            }
            $payment = DB::table('payments as p')->join('wallet_ledger_entries as l', 'l.id', '=', 'p.ledger_entry_id')->where('p.charge_id', $chargeId)->first(['l.wallet_account_id']);
            $id = (string) Str::uuid();
            DB::table('refund_requests')->insert([
                'id' => $id, 'charge_id' => $chargeId, 'wallet_account_id' => $payment->wallet_account_id, 'amount_minor' => $amount, 'currency_code' => $charge->currency_code,
                'reason' => mb_substr($reason, 0, 300), 'status' => 'pending', 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('finance.refund.created', ['actor_user_id' => $actorId, 'refund_id' => $id, 'charge_id' => $chargeId, 'total_minor' => $amount, 'currency_code' => (string) $charge->currency_code]);

            return $this->show($id);
        });
    }

    /** @return array<string, mixed> */
    public function approve(int $actorId, string $id): array
    {
        return DB::transaction(function () use ($actorId, $id): array {
            $r = $this->lock($id);
            $this->assertDecidable($r, $actorId);
            $charge = DB::table('charges')->where('id', $r->charge_id)->lockForUpdate()->first();
            if ((int) $r->amount_minor > (int) $charge->amount_minor - (int) $charge->refunded_minor) {
                throw new ApiDomainException('refund_exceeds_paid', 422, __('api.finance.refund_exceeds_paid'));
            }
            $account = DB::table('wallet_accounts')->where('id', $r->wallet_account_id)->first();
            $this->wallets->lockedBalance((int) $account->id);
            $entryId = $this->wallets->appendEntry($account, 'credit', (int) $r->amount_minor, 'refund', 'ref:'.$id, 'charge', (string) $r->charge_id, null, $actorId);
            DB::table('charges')->where('id', $r->charge_id)->update(['refunded_minor' => (int) $charge->refunded_minor + (int) $r->amount_minor, 'updated_at' => now()]);
            DB::table('refund_requests')->where('id', $id)->update(['status' => 'approved', 'decided_by' => $actorId, 'decided_at' => now(), 'ledger_entry_id' => $entryId, 'updated_at' => now()]);
            $this->audit->record('finance.refund.approved', ['actor_user_id' => $actorId, 'refund_id' => $id, 'charge_id' => (string) $r->charge_id, 'total_minor' => (int) $r->amount_minor, 'currency_code' => (string) $r->currency_code]);
            $this->notifications->notify((int) $account->owner_user_id, 'wallet_credited', ['amount' => (string) $r->amount_minor, 'currency' => (string) $r->currency_code]);

            return $this->show($id);
        });
    }

    /** @return array<string, mixed> */
    public function reject(int $actorId, string $id, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $id, $reason): array {
            $r = $this->lock($id);
            $this->assertDecidable($r, $actorId);
            DB::table('refund_requests')->where('id', $id)->update(['status' => 'rejected', 'decided_by' => $actorId, 'decided_at' => now(), 'reject_reason' => mb_substr($reason, 0, 300), 'updated_at' => now()]);
            $this->audit->record('finance.refund.rejected', ['actor_user_id' => $actorId, 'refund_id' => $id]);

            return $this->show($id);
        });
    }

    /** @return array<string, mixed> */
    public function list(?string $status, int $limit): array
    {
        $q = DB::table('refund_requests')->orderByDesc('created_at')->orderByDesc('id')->limit(max(1, min(100, $limit)));
        if ($status !== null) {
            $q->where('status', $status);
        }

        return ['refund_requests' => $q->get()->map(fn ($r): array => $this->present($r))->all()];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $r = Str::isUuid($id) ? DB::table('refund_requests')->where('id', $id)->first() : null;
        if ($r === null) {
            throw new ApiDomainException('refund_not_found', 404, __('api.finance.refund_not_found'));
        }

        return $this->present($r);
    }

    /** @return array<string, mixed> */
    private function present(object $r): array
    {
        return [
            'id' => (string) $r->id, 'charge_id' => (string) $r->charge_id, 'amount_minor' => (int) $r->amount_minor, 'currency' => $r->currency_code, 'reason' => $r->reason,
            'status' => $r->status, 'created_by' => (int) $r->created_by, 'decided_by' => $r->decided_by === null ? null : (int) $r->decided_by, 'reject_reason' => $r->reject_reason,
            'created_at' => Carbon::parse((string) $r->created_at)->toIso8601String(),
        ];
    }

    private function lock(string $id): object
    {
        $r = Str::isUuid($id) ? DB::table('refund_requests')->where('id', $id)->lockForUpdate()->first() : null;
        if ($r === null) {
            throw new ApiDomainException('refund_not_found', 404, __('api.finance.refund_not_found'));
        }

        return $r;
    }

    private function assertDecidable(object $r, int $actorId): void
    {
        if ($r->status !== 'pending') {
            throw new ApiDomainException('request_already_decided', 409, __('api.finance.request_already_decided'));
        }
        if ((int) $r->created_by === $actorId) {
            throw new ApiDomainException('maker_checker_violation', 403, __('api.finance.maker_checker_violation'));
        }
    }
}
