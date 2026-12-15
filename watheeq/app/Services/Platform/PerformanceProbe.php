<?php

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;

/**
 * FR-E5 — the performance evidence the P4 exit criterion asks for.
 *
 * Four read paths that a demo and an integration both hit, timed with their
 * query count and recorded. A probe over budget is recorded as a failure, so the
 * report cannot quietly look green.
 */
class PerformanceProbe
{
    public const BUDGET_MS = 250.0;

    /**
     * @return array<int,array{probe:string,ms:float,query_count:int,within_budget:bool,error:?string}>
     */
    public function run(int $tenantId, ?string $date = null): array
    {
        $date = $date ?: now()->toDateString();
        $results = [];

        foreach ($this->probes($tenantId, $date) as $name => $probe) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $start = microtime(true);
            $error = null;

            try {
                $probe();
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }

            $ms = round((microtime(true) - $start) * 1000, 3);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            $within = $error === null && $ms <= self::BUDGET_MS;

            DB::table('performance_samples')->insert([
                'tenant_id' => $tenantId,
                'probe' => $name,
                'ms' => $ms,
                'query_count' => $queries,
                'within_budget' => $within,
                'recorded_at' => now(),
            ]);

            $results[] = [
                'probe' => $name,
                'ms' => $ms,
                'query_count' => $queries,
                'within_budget' => $within,
                'error' => $error,
            ];
        }

        return $results;
    }

    /** @return array<string,callable> */
    private function probes(int $tenantId, string $date): array
    {
        return [
            'chart_of_accounts' => fn () => DB::table('accounts')->where('tenant_id', $tenantId)->count(),
            'trial_balance' => fn () => DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->where('e.tenant_id', $tenantId)
                ->selectRaw('SUM(l.debit) as debit, SUM(l.credit) as credit')
                ->first(),
            'aging' => fn () => DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('type', 'sale')
                ->whereIn('status', ['unpaid', 'partial'])
                ->whereDate('due_date', '<', $date)
                ->sum('grand_total'),
            'recent_invoices' => fn () => DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
        ];
    }

    public function latest(int $tenantId, int $limit = 20): array
    {
        return DB::table('performance_samples')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->all();
    }
}
