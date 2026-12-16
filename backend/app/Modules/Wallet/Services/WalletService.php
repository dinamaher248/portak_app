<?php

declare(strict_types=1);

namespace App\Modules\Wallet\Services;

use App\Support\Api\ApiDomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Wallet accounts and the read side of the ledger (Step 08, docs/13). Money is integer minor units + a currency code.
 * Writes to the ledger never happen here: deposits/refunds go through the finance services, deductions through
 * DeductionService (each behind its own approval).
 */
final class WalletService
{
    /** @return list<string> */
    public function currencies(): array
    {
        return array_values((array) config('portak_wallet.currencies'));
    }

    public function assertCurrency(string $currency): void
    {
        if (! in_array($currency, $this->currencies(), true)) {
            throw new ApiDomainException('currency_unavailable', 422, __('api.wallet.currency_unavailable'));
        }
    }

    /** The account of (user, currency); created on first use. Runs in the caller's transaction. */
    public function accountFor(int $userId, string $currency): object
    {
        $this->assertCurrency($currency);
        $row = DB::table('wallet_accounts')->where('owner_user_id', $userId)->where('currency_code', $currency)->first();
        if ($row === null) {
            $id = DB::table('wallet_accounts')->insertGetId(['owner_user_id' => $userId, 'currency_code' => $currency, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            // SQLite has no trigger: the balance row is created here; on PostgreSQL the trigger already did.
            if (! DB::table('wallet_balances')->where('wallet_account_id', $id)->exists()) {
                DB::table('wallet_balances')->insert(['wallet_account_id' => $id, 'balance_minor' => 0, 'updated_at' => now()]);
            }
            $row = DB::table('wallet_accounts')->where('id', $id)->first();
        }

        return $row;
    }

    /**
     * Appends a ledger entry and moves the balance cache (PostgreSQL does the latter in a trigger; elsewhere here).
     * Callers hold the balance row lock. Returns the entry id.
     */
    public function appendEntry(object $account, string $direction, int $amount, string $kind, string $idempotencyKey, ?string $refType, ?string $refId, ?int $approvalId, ?int $createdBy): int
    {
        $id = (int) DB::table('wallet_ledger_entries')->insertGetId([
            'wallet_account_id' => $account->id, 'direction' => $direction, 'amount_minor' => $amount, 'currency_code' => $account->currency_code, 'kind' => $kind,
            'reference_type' => $refType, 'reference_id' => $refId, 'deduction_approval_id' => $approvalId, 'idempotency_key' => $idempotencyKey,
            'created_by' => $createdBy, 'created_at' => now(),
        ]);
        if (DB::getDriverName() !== 'pgsql') {
            $delta = $direction === 'credit' ? $amount : -$amount;
            DB::table('wallet_balances')->where('wallet_account_id', $account->id)->update(['balance_minor' => DB::raw('balance_minor + ('.$delta.')'), 'last_entry_id' => $id, 'updated_at' => now()]);
        }

        return $id;
    }

    /** Locks and returns the current balance of an account. */
    public function lockedBalance(int $accountId): int
    {
        return (int) DB::table('wallet_balances')->where('wallet_account_id', $accountId)->lockForUpdate()->value('balance_minor');
    }

    /** @return array<string, mixed> */
    public function summary(int $userId): array
    {
        $accounts = [];
        foreach ($this->currencies() as $currency) {
            $acc = DB::table('wallet_accounts')->where('owner_user_id', $userId)->where('currency_code', $currency)->first();
            $balance = $acc === null ? 0 : (int) DB::table('wallet_balances')->where('wallet_account_id', $acc->id)->value('balance_minor');
            $accounts[] = ['currency' => $currency, 'balance_minor' => $balance, 'status' => $acc->status ?? 'active'];
        }

        return ['accounts' => $accounts];
    }

    /** @return array<string, mixed> */
    public function ledger(int $userId, string $currency, int $limit, ?int $beforeId): array
    {
        $acc = DB::table('wallet_accounts')->where('owner_user_id', $userId)->where('currency_code', $currency)->first();

        return $acc === null ? ['currency' => $currency, 'entries' => [], 'next_before_id' => null] : $this->ledgerOf((int) $acc->id, $limit, $beforeId);
    }

    /** @return array<string, mixed> */
    public function ledgerOf(int $accountId, int $limit, ?int $beforeId): array
    {
        $limit = max(1, min(100, $limit));
        $acc = DB::table('wallet_accounts')->where('id', $accountId)->first();
        if ($acc === null) {
            throw new ApiDomainException('wallet_not_found', 404, __('api.wallet.wallet_not_found'));
        }
        $q = DB::table('wallet_ledger_entries')->where('wallet_account_id', $accountId)->orderByDesc('id')->limit($limit + 1);
        if ($beforeId !== null) {
            $q->where('id', '<', $beforeId);
        }
        $rows = $q->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return [
            'currency' => $acc->currency_code,
            'balance_minor' => (int) DB::table('wallet_balances')->where('wallet_account_id', $accountId)->value('balance_minor'),
            'entries' => $rows->map(fn ($e): array => [
                'id' => (int) $e->id, 'direction' => $e->direction, 'kind' => $e->kind, 'amount_minor' => (int) $e->amount_minor, 'currency' => $e->currency_code,
                'reference_type' => $e->reference_type, 'reference_id' => $e->reference_id, 'created_at' => Carbon::parse((string) $e->created_at)->toIso8601String(),
            ])->values()->all(),
            'next_before_id' => $more ? (int) $rows->last()->id : null,
        ];
    }

    /** @return array<string, mixed> staff view */
    public function adminAccounts(?int $userId, int $limit): array
    {
        $q = DB::table('wallet_accounts as a')->join('wallet_balances as b', 'b.wallet_account_id', '=', 'a.id')->join('users as u', 'u.id', '=', 'a.owner_user_id')->orderBy('a.id')->limit(max(1, min(100, $limit)));
        if ($userId !== null) {
            $q->where('a.owner_user_id', $userId);
        }

        return ['accounts' => $q->get(['a.id', 'a.owner_user_id', 'a.currency_code', 'a.status', 'b.balance_minor', 'u.name as owner_name'])->map(fn ($r): array => [
            'id' => (int) $r->id, 'owner_user_id' => (int) $r->owner_user_id, 'owner_name' => $r->owner_name, 'currency' => $r->currency_code, 'status' => $r->status, 'balance_minor' => (int) $r->balance_minor,
        ])->all()];
    }
}
