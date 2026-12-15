<?php

namespace App\Console\Commands;

use App\Services\Platform\PerformanceProbe;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** FR-E5 — time the four read paths and record the evidence. */
class SystemPerformanceCommand extends Command
{
    protected $signature = 'system:performance {--tenant= : Limit to one tenant id}';
    protected $description = 'Measure key read paths against the query budget and record samples (FR-E5)';

    public function handle(PerformanceProbe $probe): int
    {
        $tenants = $this->option('tenant')
            ? [(int) $this->option('tenant')]
            : DB::table('tenants')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $failures = 0;

        foreach ($tenants as $tenantId) {
            foreach ($probe->run($tenantId) as $sample) {
                $status = $sample['within_budget'] ? 'OK' : 'OVER BUDGET';
                $this->line(sprintf(
                    '%-8s %-20s %8.3f ms  %2d queries  %s',
                    $tenantId, $sample['probe'], $sample['ms'], $sample['query_count'], $status
                ));
                $failures += $sample['within_budget'] ? 0 : 1;
            }
        }

        if ($failures > 0) {
            $this->error("{$failures} probe(s) exceeded the " . PerformanceProbe::BUDGET_MS . ' ms budget.');

            return self::FAILURE;
        }

        $this->info('All probes within budget.');

        return self::SUCCESS;
    }
}
