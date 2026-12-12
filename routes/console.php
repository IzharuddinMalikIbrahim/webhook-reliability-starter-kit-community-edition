<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('webhooks:process-due')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('webhooks:recover-stale')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('webhooks:score-endpoints')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('webhooks:evaluate-alerts')
    ->everyFiveMinutes()
    ->withoutOverlapping();
