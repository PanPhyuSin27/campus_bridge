<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('mentor-posts:pause-expired')->everyMinute()->withoutOverlapping();

// Completes confirmed mentoring bookings once scheduled_at + duration has
// elapsed. Runs every five minutes with a bounded batch; the command is
// idempotent and safe to re-run or overlap.
Schedule::command('mentoring-bookings:complete-elapsed')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('marketplace:prune-expired-embeddings')->daily();

// Automatically deactivate expired academic years daily.
Schedule::command('academic-years:deactivate-expired')
    ->dailyAt('00:05')
    ->withoutOverlapping();
