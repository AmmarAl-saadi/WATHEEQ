<?php

namespace App\Console\Commands;

use App\Services\Collections\CollectionsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** FR-D1 — recompute collection cases and break promises whose date has passed. */
class CollectionsRefreshCommand extends Command
{
    protected $signature = 'collections:refresh {--date= : Business date (YYYY-MM-DD)} {--tenant= : Limit to one tenant id}';
    protected $description = 'Refresh overdue collection cases and expire broken promises (FR-D1)';

    public function handle(CollectionsService $collections): int
    {
        $date = (string) ($this->option('date') ?: now()->toDateString());

        $tenants = $this->option('tenant')
            ? [(int) $this->option('tenant')]
            : DB::table('tenants')->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach ($tenants as $tenantId) {
            $cases = $collections->refresh($tenantId, $date);
            $broken = $collections->breakExpiredPromises($tenantId, $date);
            $this->line("Tenant {$tenantId}: {$cases} overdue cases, {$broken} promises broken.");
        }

        $this->info("Collection refresh complete for {$date}.");

        return self::SUCCESS;
    }
}
