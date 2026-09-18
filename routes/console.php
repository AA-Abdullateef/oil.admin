<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('assets:sync-prices')->everyFiveMinutes();

// Earnings are no longer run on a schedule. They are triggered manually
// from the admin panel (Admin\EarningScheduleController::runDue(), route
// admin.earning-schedules.run-due), the same way asset price sync has
// both a scheduled command above and a manual admin trigger. The service
// itself is idempotent per day via EarningSchedule.next_run_at plus the
// unique index on earnings(stake_id, schedule_id, earned_on), so an
// admin clicking the button twice in one day creates nothing extra.
