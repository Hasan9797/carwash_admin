<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('orders:complete-expired')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('telegram:send-daily-report')
    ->dailyAt('20:00')
    ->timezone((string) config('app.timezone', 'Asia/Tashkent'));
