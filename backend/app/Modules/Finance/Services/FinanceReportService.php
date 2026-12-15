<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/** Read-only finance summary for staff (docs/13 §9). Everything is derived from the append-only records. */
final class FinanceReportService
{
    /** @return array<string, mixed> */
    public function summary(string $currency): array
    {
        $charges = DB::table('charges')->where('currency_code', $currency)->selectRaw('status, count(*) as n, coalesce(sum(amount_minor),0) as total, coalesce(sum(refunded_minor),0) as refunded')->groupBy('status')->get()
            ->mapWithKeys(fn ($r): array => [$r->status => ['count' => (int) $r->n, 'total_minor' => (int) $r->total, 'refunded_minor' => (int) $r->refunded]])->all();
        $ledger = fn (string $kind): int => (int) DB::table('wallet_ledger_entries')->where('currency_code', $currency)->where('kind', $kind)->sum('amount_minor');
        $balances = (int) DB::table('wallet_balances as b')->join('wallet_accounts as a', 'a.id', '=', 'b.wallet_account_id')->where('a.currency_code', $currency)->sum('b.balance_minor');
        $settlements = DB::table('settlements')->where('currency_code', $currency)->selectRaw('status, count(*) as n, coalesce(sum(total_minor),0) as total')->groupBy('status')->get()
            ->mapWithKeys(fn ($r): array => [$r->status => ['count' => (int) $r->n, 'total_minor' => (int) $r->total]])->all();
        $deposits = DB::table('wallet_deposits')->where('currency_code', $currency)->where('status', 'pending')->selectRaw('count(*) as n, coalesce(sum(amount_minor),0) as total')->first();

        $deposited = $ledger('deposit');
        $deducted = $ledger('deduction');
        $refunded = $ledger('refund');

        return [
            'currency' => $currency,
            'wallets' => ['balances_minor' => $balances, 'deposited_minor' => $deposited, 'deducted_minor' => $deducted, 'refunded_minor' => $refunded, 'reconciled' => $balances === $deposited + $refunded - $deducted],
            'pending_deposits' => ['count' => (int) $deposits->n, 'total_minor' => (int) $deposits->total],
            'charges' => $charges,
            'settlements' => $settlements,
        ];
    }
}
