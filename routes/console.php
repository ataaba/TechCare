<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('saas:run')->dailyAt('04:00')->withoutOverlapping();
Schedule::command('saas:verify')->hourly()->withoutOverlapping();
Schedule::command('contracts:run')->dailyAt('05:00')->withoutOverlapping();
Schedule::command('sla:alert')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('media:rescan')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
