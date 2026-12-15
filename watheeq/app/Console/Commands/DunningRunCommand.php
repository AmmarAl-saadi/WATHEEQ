<?php

namespace App\Console\Commands;

use App\Services\Collections\DunningService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** FR-D2 — issue the highest applicable dunning level, once per customer per month. */
class DunningRunCommand extends Command
{
    protected $signature = 'dunning:run {--date= : Business date (YYYY-MM-DD)} {--tenant= : Limit to one tenant id}';
    protected $description = 'Issue dunning letters for overdue customers (FR-D2)';

    public function handle(DunningService $dunning): int
    {
        $date = (string) ($this->option('date') ?: now()->toDateString());

        $tenants = $this->option('tenant')
            ? [(int) $this->option('tenant')]
            : DB::table('tenants')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $totalIssued = 0;
        $totalSkipped = 0;

        foreach ($tenants as $tenantId) {
            $dunning->seedDefaultLevels($tenantId);
            $result = $dunning->run($tenantId, $date);
            $totalIssued += $result['issued'];
            $totalSkipped += $result['skipped'];
            $this->line("Tenant {$tenantId}: {$result['issued']} issued, {$result['skipped']} below the first level.");
        }

        $this->info("Dunning run for {$date}: {$totalIssued} issued, {$totalSkipped} skipped.");

        return self::SUCCESS;
    }
}
