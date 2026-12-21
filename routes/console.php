<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('account-deletion:work')->everyMinute()->withoutOverlapping();
Schedule::command('orphan-file-cleanup:work')->everyMinute()->withoutOverlapping();
Schedule::command('orphan-file-cleanup:reconcile')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
