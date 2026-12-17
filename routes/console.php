<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

// Daily housekeeping: refresh loan statuses (overdue/completed) and post in-app reminders.
Schedule::command('loans:daily')->dailyAt('06:00')->withoutOverlapping()->onOneServer();

// Encrypted backup of database + private documents; older backups pruned automatically.
Schedule::command('backup:create --type=scheduled')->dailyAt('23:30')->withoutOverlapping()->onOneServer();
