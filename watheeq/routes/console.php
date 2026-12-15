<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('jofotara:process-outbox')->everyMinute()->withoutOverlapping();

// FR-A1 / FR-A2: recurring journals and amortisation/accrual reversal run every
// day so a reopened period is picked up on the next pass instead of never.
Schedule::command('recurring:run')->dailyAt('01:10')->withoutOverlapping();
Schedule::command('schedules:post')->dailyAt('01:20')->withoutOverlapping();

// FR-D1 / FR-D2: the collection worklist is derived from the ledger, so it is
// refreshed before the dunning pass reads it.
Schedule::command('collections:refresh')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('dunning:run')->dailyAt('06:15')->withoutOverlapping();

// FR-E3 / FR-E5: evidence the platform checks can read the next morning.
Schedule::command('security:audit-integrity')->dailyAt('05:30')->withoutOverlapping();
Schedule::command('system:performance')->weeklyOn(1, '05:40')->withoutOverlapping();
