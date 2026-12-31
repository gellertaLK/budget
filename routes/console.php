<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('budget:sync')->twiceDailyAt(6, 18)->timezone('Europe/Budapest')->withoutOverlapping(60)->appendOutputTo('/proc/1/fd/1');
Schedule::command('budget:remind-consents')->dailyAt('09:00')->timezone('Europe/Budapest')->withoutOverlapping(60)->appendOutputTo('/proc/1/fd/1');
Schedule::command('budget:check-thresholds')->hourly()->withoutOverlapping(30)->appendOutputTo('/proc/1/fd/1');
