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

        if (!$fy) {
            throw new AccountingException('Fiscal year not found.');
        }

        if ($fy->status === 'closed') {
            throw new AccountingException('Fiscal year is already closed.');
        }

        $netProfit = Money::round($revenueTotal - $expenseTotal);

        DB::transaction(function () use ($tenantId, $fiscalYearId) {
            DB::table('fiscal_years')
                ->where('id', $fiscalYearId)
                ->where('tenant_id', $tenantId)
                ->update(['status' => 'closed']);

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
