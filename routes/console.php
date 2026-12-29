<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Track every subscription's billing dates: issue the invoices whose period has come, then mark late ones Overdue.
// Needs the scheduler running: `php artisan schedule:work` locally, or a cron entry calling `schedule:run` each minute.
Schedule::command('billing:generate-invoices')->dailyAt('00:10')->withoutOverlapping()->onOneServer();

// The bell keeps one month of notifications: older ones are deleted every night, read or not.
Schedule::command('notifications:prune')->dailyAt('00:30')->withoutOverlapping()->onOneServer();
