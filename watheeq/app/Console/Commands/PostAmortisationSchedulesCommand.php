<?php

namespace App\Console\Commands;

use App\Services\Accounting\AmortisationService;
use Illuminate\Console\Command;

class PostAmortisationSchedulesCommand extends Command
{
    protected $signature = 'schedules:post {--date= : Target date YYYY-MM-DD}';
    protected $description = 'Post due amortisation schedule rows and auto-reverse due accruals';

    public function handle(AmortisationService $service): int
    {
        $date = $this->option('date') ?: now()->toDateString();
        $posted = $service->postDueRows($date);
        $reversed = $service->reverseDueAccruals($date);
        $this->info("Schedules for {$date}: amortisation_posted={$posted}, accruals_reversed={$reversed}");
        return self::SUCCESS;
    }
}
