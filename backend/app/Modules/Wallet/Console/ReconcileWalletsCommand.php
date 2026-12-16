<?php

declare(strict_types=1);

namespace App\Modules\Wallet\Console;

use App\Support\Console\UsesSystemConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Checks the balance cache against the append-only ledger (the record of truth). Read-only; exits 1 on any mismatch. */
final class ReconcileWalletsCommand extends Command
{
    use UsesSystemConnection;

    protected $signature = 'portak:wallet:reconcile';

    protected $description = 'Verify every wallet balance equals the sum of its ledger entries. Read-only.';

    public function handle(): int
    {
        $this->useSystemConnection();
        $bad = DB::table('wallet_balances as b')
            ->leftJoin('wallet_ledger_entries as l', 'l.wallet_account_id', '=', 'b.wallet_account_id')
            ->groupBy('b.wallet_account_id', 'b.balance_minor')
            ->selectRaw("b.wallet_account_id as id, b.balance_minor as cached, coalesce(sum(case when l.direction = 'credit' then l.amount_minor else -l.amount_minor end), 0) as ledger")
            ->get()->filter(fn ($r): bool => (int) $r->cached !== (int) $r->ledger);
        foreach ($bad as $r) {
            $this->error("Account {$r->id}: cached {$r->cached} != ledger {$r->ledger}");
        }
        $this->info($bad->isEmpty() ? 'All wallets reconcile.' : $bad->count().' wallet(s) do not reconcile.');

        return $bad->isEmpty() ? self::SUCCESS : self::FAILURE;
    }
}
