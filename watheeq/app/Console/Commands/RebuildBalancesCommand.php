<?php

namespace App\Console\Commands;

use App\Services\Accounting\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * G1: Rebuild accounts.balance from posted journal_entry_lines so stored balances match the ledger.
 */
class RebuildBalancesCommand extends Command
{
    protected $signature = 'accounting:rebuild-balances {--tenant= : Optional tenant ID}';
    protected $description = 'Rebuild accounts.balance from posted journal entries';

    public function handle(): int
    {
        $tenantId = $this->option('tenant') ? (int) $this->option('tenant') : null;

        DB::transaction(function () use ($tenantId): void {
            $accQuery = DB::table('accounts');
            if ($tenantId !== null) {
                $accQuery->where('tenant_id', $tenantId);
            }
            $accQuery->update(['balance' => 0]);

            $nets = DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->whereIn('e.status', ['posted', 'reversed'])
                ->when($tenantId !== null, fn ($q) => $q->where('e.tenant_id', $tenantId))
                ->groupBy('l.account_id', 'a.type')
                ->selectRaw("l.account_id, CASE WHEN a.type IN ('asset', 'expense') THEN COALESCE(SUM(l.debit - l.credit), 0) ELSE COALESCE(SUM(l.credit - l.debit), 0) END as net")
                ->get();

            foreach ($nets as $row) {
                DB::table('accounts')
                    ->where('id', $row->account_id)
                    ->update(['balance' => Money::round((float) $row->net)]);
            }
        });

        $this->info('Account balances rebuilt from posted journal entries.');
        return self::SUCCESS;
    }
}
