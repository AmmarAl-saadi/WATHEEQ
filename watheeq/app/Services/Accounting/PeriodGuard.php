<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/**
 * Blocks postings into closed fiscal periods (ACC-02).
 *
 * A date that no fiscal year covers is handled by the `require_fiscal_year` preference:
 *   '1' (set for new installs by the setup wizard) -> refuse, with an actionable message;
 *   anything else (existing tenants, default)      -> treated as open, so nobody is locked out mid-migration.
 * A fiscal year that covers the date and is not 'open' ALWAYS refuses.
 */
class PeriodGuard
{
    public static function assertOpen(string $date, int $tenantId): void
    {
        $fy = DB::table('fiscal_years')
            ->where('tenant_id', $tenantId)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->orderByDesc('id')
            ->first();

        if (!$fy) {
            if ((string) InventoryService::pref('require_fiscal_year', '0', $tenantId) === '1') {
                throw new PeriodClosedException(t('لا توجد سنة مالية تغطي التاريخ :date. أنشئ السنة المالية من: التعريفات ← السنوات المالية، ثم أعد المحاولة.', ['date' => $date]));
            }

            return;
        }
        if ($fy->status !== 'open') {
            throw new PeriodClosedException(t('الفترة المالية (:title) مقفلة، ولا يمكن الترحيل بتاريخ :date.', ['title' => $fy->title, 'date' => $date]));
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('fiscal_periods')) {
            $fp = DB::table('fiscal_periods')
                ->where('tenant_id', $tenantId)
                ->whereDate('start_date', '<=', $date)
                ->whereDate('end_date', '>=', $date)
                ->orderByDesc('id')
                ->first();
            if ($fp && $fp->status !== 'open') {
                throw new PeriodClosedException(t('الفترة المحاسبية (:name) مقفلة، ولا يمكن الترحيل بتاريخ :date.', ['name' => $fp->name, 'date' => $date]));
            }
        }
    }
}
