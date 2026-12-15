<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class YearEndCloseService
{
    public static function closeYear(int $tenantId, int $fiscalYearId, float $revenueTotal, float $expenseTotal): float
    {
        $fy = DB::table('fiscal_years')
            ->where('id', $fiscalYearId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $fy) {
            throw new AccountingException('Fiscal year not found.');
        }

        if ($fy->status === 'closed') {
            throw new AccountingException('Fiscal year is already closed.');
        }

        $netProfit = Money::round($revenueTotal - $expenseTotal);

        DB::transaction(function () use ($tenantId, $fiscalYearId, $fy): void {
            $retainedId = \Illuminate\Support\Facades\Schema::hasTable('accounts')
                ? DB::table('accounts')
                    ->where('tenant_id', $tenantId)
                    ->where('code', '302')
                    ->value('id')
                : null;

            $closingEntryId = null;
            if ($retainedId) {
                $rows = DB::table('journal_entry_lines as l')
                    ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                    ->join('accounts as a', 'a.id', '=', 'l.account_id')
                    ->where('e.tenant_id', $tenantId)
                    ->whereIn('e.status', ['posted', 'reversed'])
                    ->whereIn('a.type', ['revenue', 'expense'])
                    ->when(isset($fy->start_date, $fy->end_date), fn ($q) => $q->whereBetween('e.date', [$fy->start_date, $fy->end_date]))
                    ->groupBy('l.account_id')
                    ->selectRaw('l.account_id, COALESCE(SUM(l.debit - l.credit), 0) as net')
                    ->get();

                $lines = [];
                $netFils = 0;
                foreach ($rows as $row) {
                    $fils = Money::toFils((float) $row->net);
                    if ($fils === 0) {
                        continue;
                    }
                    $netFils += $fils;
                    if ($fils > 0) {
                        // Net debit (expense) -> credit to zero
                        $lines[] = ['account_id' => (int) $row->account_id, 'debit' => 0.0, 'credit' => Money::fromFils($fils)];
                    } else {
                        // Net credit (revenue) -> debit to zero
                        $lines[] = ['account_id' => (int) $row->account_id, 'debit' => Money::fromFils(abs($fils)), 'credit' => 0.0];
                    }
                }

                if ($netFils !== 0 && ! empty($lines)) {
                    if ($netFils < 0) {
                        // Net profit -> credit retained earnings
                        $lines[] = ['account_id' => (int) $retainedId, 'debit' => 0.0, 'credit' => Money::fromFils(abs($netFils))];
                    } else {
                        // Net loss -> debit retained earnings
                        $lines[] = ['account_id' => (int) $retainedId, 'debit' => Money::fromFils($netFils), 'credit' => 0.0];
                    }

                    $closingEntryId = app(JournalService::class)->post(
                        $tenantId,
                        $fy->end_date ?? now()->toDateString(),
                        "Year-end close for fiscal year #{$fiscalYearId}",
                        $lines,
                        [
                            'source_type' => 'year_end_close',
                            'source_id' => $fiscalYearId,
                            'posting_key' => "year_close:{$tenantId}:{$fiscalYearId}",
                            'skip_period_check' => true,
                        ]
                    );
                }
            }

            $update = ['status' => 'closed'];
            if ($closingEntryId !== null && Schema::hasColumn('fiscal_years', 'closing_entry_id')) {
                $update['closing_entry_id'] = $closingEntryId;
            }

            DB::table('fiscal_years')
                ->where('id', $fiscalYearId)
                ->where('tenant_id', $tenantId)
                ->update($update);

            if (Schema::hasTable('fiscal_periods')) {
                DB::table('fiscal_periods')
                    ->where('fiscal_year_id', $fiscalYearId)
                    ->where('tenant_id', $tenantId)
                    ->update(['status' => 'closed', 'updated_at' => now()]);
            }
        });

        return $netProfit;
    }
}
