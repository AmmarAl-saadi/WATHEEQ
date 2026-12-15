<?php

namespace App\Console\Commands;

use App\Services\Accounting\RecurringJournalService;
use Illuminate\Console\Command;

class RunRecurringJournalsCommand extends Command
{
    protected $signature = 'recurring:run {--date= : Target date YYYY-MM-DD}';
    protected $description = 'Generate due recurring journal entries (idempotent per template and period)';

    public function handle(RecurringJournalService $service): int
    {
        $date = $this->option('date') ?: now()->toDateString();
        $res = $service->runForDate($date);
        $this->info("Recurring run for {$date}: created={$res['created']}, queued={$res['queued']}, skipped={$res['skipped']}");
        return self::SUCCESS;
    }
}
