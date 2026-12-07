<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Expired tokens stop working at once; this only deletes their rows a day later (#103).
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// PaymentsServiceProvider schedules reconciliation (#96). Orders and packs already expire through delayed jobs.
// #160 will schedule a sweep here every minute to requeue any expirations that were missed.
