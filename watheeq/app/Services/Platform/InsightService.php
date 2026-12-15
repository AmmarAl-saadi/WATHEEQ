<?php

namespace App\Services\Platform;

use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;

/**
 * FR-F2 — dashboard depth.
 *
 * Deterministic, explainable insights computed from the ledger. No external
 * model is called, so the numbers can always be reproduced and audited, and the
 * same figures appear in both languages.
 */
class InsightService
{
    /**
     * @return array<int,array{key:string,severity:string,title:string,message:string,value:float}>
     */
    public function insights(int $tenantId, ?string $date = null): array
    {
        $date = $date ?: now()->toDateString();

        $arTotal = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)->where('type', 'sale')
            ->whereNull('reversed_at')
            ->whereIn('status', ['unpaid', 'partial'])->sum('grand_total');

        $overdue = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)->where('type', 'sale')
            ->whereNull('reversed_at')
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereNotNull('due_date')->whereDate('due_date', '<', $date)
            ->sum('grand_total');

        $ratio = $arTotal > 0 ? $overdue / $arTotal : 0.0;

        $insights = [[
            'key' => 'overdue_ar',
            'severity' => $ratio >= 0.25 ? 'high' : ($ratio > 0 ? 'medium' : 'low'),
            'title' => t('نسبة الذمم المتأخرة'),
            'message' => t('المتأخر :overdue من إجمالي الذمم :total (:ratio%).', [
                'overdue' => Money::format($overdue),
                'total' => Money::format($arTotal),
                'ratio' => number_format($ratio * 100, 1),
            ]),
            'value' => round($ratio * 100, 2),
        ]];

        $largest = DB::table('invoices as i')
            ->leftJoin('contacts as c', 'c.id', '=', 'i.contact_id')
            ->where('i.tenant_id', $tenantId)->where('i.type', 'sale')
            ->whereNull('i.reversed_at')
            ->whereIn('i.status', ['unpaid', 'partial'])
            ->whereNotNull('i.due_date')->whereDate('i.due_date', '<', $date)
            ->groupBy('i.contact_id', 'c.name')
            ->selectRaw('i.contact_id, c.name, SUM(i.grand_total) as overdue')
            ->orderByDesc('overdue')->first();

        $insights[] = [
            'key' => 'largest_exposure',
            'severity' => $largest ? 'medium' : 'low',
            'title' => t('أكبر تعرّض للتحصيل'),
            'message' => $largest
                ? t('العميل :name عليه :amount متأخر.', ['name' => (string) $largest->name, 'amount' => Money::format($largest->overdue)])
                : t('لا توجد ذمم متأخرة حالياً.'),
            'value' => $largest ? (float) $largest->overdue : 0.0,
        ];

        $promised = (int) DB::table('collection_cases')
            ->where('tenant_id', $tenantId)->where('status', 'promised')->count();

        $dueSoon = (int) DB::table('collection_cases')
            ->where('tenant_id', $tenantId)->where('status', 'promised')
            ->whereDate('promise_date', '<=', now()->addDays(7)->toDateString())->count();

        $insights[] = [
            'key' => 'promises',
            'severity' => $dueSoon > 0 ? 'medium' : 'low',
            'title' => t('وعود السداد'),
            'message' => t(':promised وعداً قائماً، منها :soon يستحق خلال سبعة أيام.', [
                'promised' => $promised, 'soon' => $dueSoon,
            ]),
            'value' => (float) $promised,
        ];

        $broken = (int) DB::table('collection_cases')
            ->where('tenant_id', $tenantId)->where('status', 'broken')->count();

        $insights[] = [
            'key' => 'broken_promises',
            'severity' => $broken > 0 ? 'high' : 'low',
            'title' => t('وعود منقضية'),
            'message' => $broken > 0
                ? t(':count وعداً انقضى دون سداد ويحتاج متابعة.', ['count' => $broken])
                : t('لا توجد وعود منقضية.'),
            'value' => (float) $broken,
        ];

        $months = DB::table('invoices')
            ->where('tenant_id', $tenantId)->where('type', 'sale')
            ->whereNull('reversed_at')
            ->where('date', '>=', now()->subMonths(3)->startOfMonth()->toDateString())
            ->groupBy(DB::raw('substr(date, 1, 7)'))
            ->orderBy(DB::raw('substr(date, 1, 7)'))
            ->selectRaw('substr(date, 1, 7) as month_key, SUM(grand_total) as total')
            ->get();

        $last = $months->last();
        $previous = $months->count() > 1 ? $months[$months->count() - 2] : null;
        $direction = ($last && $previous && (float) $last->total >= (float) $previous->total) ? 'up' : 'down';

        $insights[] = [
            'key' => 'sales_trend',
            'severity' => $direction === 'down' ? 'medium' : 'low',
            'title' => t('اتجاه المبيعات'),
            'message' => $last
                ? t('مبيعات الشهر :month بلغت :amount، والاتجاه :direction.', [
                    'month' => (string) $last->month_key,
                    'amount' => Money::format($last->total),
                    'direction' => $direction === 'up' ? t('صاعد') : t('هابط'),
                ])
                : t('لا توجد مبيعات مسجلة في آخر ثلاثة أشهر.'),
            'value' => $last ? (float) $last->total : 0.0,
        ];

        return $insights;
    }

    public function monthSeries(int $tenantId, int $months = 6): array
    {
        return DB::table('invoices')
            ->where('tenant_id', $tenantId)->where('type', 'sale')
            ->whereNull('reversed_at')
            ->where('date', '>=', now()->subMonths($months)->startOfMonth()->toDateString())
            ->groupBy(DB::raw('substr(date, 1, 7)'))
            ->orderBy(DB::raw('substr(date, 1, 7)'))
            ->selectRaw('substr(date, 1, 7) as month_key, SUM(grand_total) as total')
            ->get()
            ->all();
    }
}
