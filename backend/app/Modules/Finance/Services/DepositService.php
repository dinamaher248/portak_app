<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Wallet\Services\WalletService;
use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Wallet top-ups recorded by finance staff (bank transfer, cash, other) with maker-checker (D8-21): the approver must
 * differ from the recorder. Approval writes the ledger credit and the deposit status in one transaction. Gateways and
 * cards are OPEN (O73). Staff can never debit a wallet or edit an entry.
 */
final class DepositService
{
    public function __construct(private readonly WalletService $wallets, private readonly NotificationDispatcher $notifications, private readonly AuditRecorder $audit)
    {
    }

    /** @return array<string, mixed> */
    public function create(int $actorId, int $customerId, string $currency, int $amount, string $method, ?string $reference, ?string $note): array
    {
        if (! in_array($method, (array) config('portak_wallet.deposit_methods'), true)) {
            throw new ApiDomainException('method_unavailable', 422, __('api.finance.method_unavailable'));
        }
        if ($amount < 1 || $amount > (int) config('portak_wallet.max_amount_minor')) {
            throw new ApiDomainException('amount_invalid', 422, __('api.finance.amount_invalid'));
        }
        try {
            return DB::transaction(function () use ($actorId, $customerId, $currency, $amount, $method, $reference, $note): array {
                if (! DB::table('users')->where('id', $customerId)->exists()) {
                    throw new ApiDomainException('user_not_found', 404, __('api.finance.user_not_found'));
                }
                if ($reference !== null && DB::table('wallet_deposits')->where('method', $method)->where('external_reference', $reference)->where('status', '!=', 'rejected')->exists()) {
                    throw new ApiDomainException('deposit_reference_exists', 409, __('api.finance.deposit_reference_exists'));
                }
                $account = $this->wallets->accountFor($customerId, $currency);
                $id = (string) Str::uuid();
                DB::table('wallet_deposits')->insert([
                    'id' => $id, 'wallet_account_id' => $account->id, 'amount_minor' => $amount, 'currency_code' => $currency, 'method' => $method,
                    'external_reference' => $reference, 'note' => $note === null ? null : mb_substr($note, 0, 300), 'status' => 'pending', 'created_by' => $actorId,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->audit->record('finance.deposit.created', ['actor_user_id' => $actorId, 'deposit_id' => $id, 'account_id' => (int) $account->id, 'total_minor' => $amount, 'currency_code' => $currency, 'method' => $method]);

                return $this->show($id);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiDomainException('deposit_reference_exists', 409, __('api.finance.deposit_reference_exists'));
        }
    }

    /** @return array<string, mixed> */
    public function approve(int $actorId, string $id): array
    {
        return DB::transaction(function () use ($actorId, $id): array {
            $d = $this->lock($id);
            $this->assertPending($d);
            if ((int) $d->created_by === $actorId) {
                throw new ApiDomainException('maker_checker_violation', 403, __('api.finance.maker_checker_violation'));
            }
            $account = DB::table('wallet_accounts')->where('id', $d->wallet_account_id)->first();
            $this->wallets->lockedBalance((int) $account->id);
            $entryId = $this->wallets->appendEntry($account, 'credit', (int) $d->amount_minor, 'deposit', 'dep:'.$id, 'deposit', $id, null, $actorId);
            DB::table('wallet_deposits')->where('id', $id)->update(['status' => 'approved', 'decided_by' => $actorId, 'decided_at' => now(), 'ledger_entry_id' => $entryId, 'updated_at' => now()]);
            $this->audit->record('finance.deposit.approved', ['actor_user_id' => $actorId, 'deposit_id' => $id, 'account_id' => (int) $account->id, 'total_minor' => (int) $d->amount_minor, 'currency_code' => (string) $d->currency_code]);
            $this->notifications->notify((int) $account->owner_user_id, 'wallet_credited', ['amount' => (string) $d->amount_minor, 'currency' => (string) $d->currency_code]);

            return $this->show($id);
        });
    }

    /** @return array<string, mixed> */
    public function reject(int $actorId, string $id, string $reason): array
    {
        return DB::transaction(function () use ($actorId, $id, $reason): array {
            $d = $this->lock($id);
            $this->assertPending($d);
            if ((int) $d->created_by === $actorId) {
                throw new ApiDomainException('maker_checker_violation', 403, __('api.finance.maker_checker_violation'));
            }
            DB::table('wallet_deposits')->where('id', $id)->update(['status' => 'rejected', 'decided_by' => $actorId, 'decided_at' => now(), 'reject_reason' => mb_substr($reason, 0, 300), 'updated_at' => now()]);
            $this->audit->record('finance.deposit.rejected', ['actor_user_id' => $actorId, 'deposit_id' => $id]);

            return $this->show($id);
        });
    }

    /** @return array<string, mixed> */
    public function list(?string $status, int $limit): array
    {
        $q = DB::table('wallet_deposits')->orderByDesc('created_at')->orderByDesc('id')->limit(max(1, min(100, $limit)));
        if ($status !== null) {
            $q->where('status', $status);
        }

        return ['deposits' => $q->get()->map(fn ($d): array => $this->present($d))->all()];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $d = Str::isUuid($id) ? DB::table('wallet_deposits')->where('id', $id)->first() : null;
        if ($d === null) {
            throw new ApiDomainException('deposit_not_found', 404, __('api.finance.deposit_not_found'));
        }

        return $this->present($d);
    }

    /** @return array<string, mixed> */
    private function present(object $d): array
    {
        $acc = DB::table('wallet_accounts')->where('id', $d->wallet_account_id)->first();

        return [
            'id' => (string) $d->id, 'wallet_account_id' => (int) $d->wallet_account_id, 'customer_id' => (int) $acc->owner_user_id, 'amount_minor' => (int) $d->amount_minor, 'currency' => $d->currency_code,
            'method' => $d->method, 'external_reference' => $d->external_reference, 'note' => $d->note, 'status' => $d->status, 'created_by' => (int) $d->created_by,
            'decided_by' => $d->decided_by === null ? null : (int) $d->decided_by, 'reject_reason' => $d->reject_reason,
            'created_at' => Carbon::parse((string) $d->created_at)->toIso8601String(),
        ];
    }

    private function lock(string $id): object
    {
        $d = Str::isUuid($id) ? DB::table('wallet_deposits')->where('id', $id)->lockForUpdate()->first() : null;
        if ($d === null) {
            throw new ApiDomainException('deposit_not_found', 404, __('api.finance.deposit_not_found'));
        }

        return $d;
    }

    private function assertPending(object $d): void
    {
        if ($d->status !== 'pending') {
            throw new ApiDomainException('request_already_decided', 409, __('api.finance.request_already_decided'));
        }
    }
}
