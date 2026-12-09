<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Publishing scheduler.
 *
 * Schedule::call() runs the command inside the same PHP process. Shared hosting
 * usually disables proc_open(), which Laravel needs for Schedule::command(),
 * so using command events there makes schedule:run fail on every minute.
 */
Schedule::call(fn () => Artisan::call('posts:publish-due'))
    ->name('posts:publish-due')
    ->everyMinute()
    ->withoutOverlapping();

/*
 * Analytics scheduler: the metrics always come from the platform APIs, so they
 * are refreshed periodically instead of being computed locally.
 */
Schedule::call(fn () => Artisan::call('posts:sync-metrics'))
    ->name('posts:sync-metrics')
    ->everyThirtyMinutes()
    ->withoutOverlapping();
