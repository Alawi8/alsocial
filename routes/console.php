<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Publishing scheduler: every minute the scheduler looks for posts whose
 * scheduled time has arrived and queues an independent job per account.
 */
Schedule::command('posts:publish-due')->everyMinute()->withoutOverlapping();
