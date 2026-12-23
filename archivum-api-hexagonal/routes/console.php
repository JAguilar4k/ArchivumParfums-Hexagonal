<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Src\Payments\Payments\Infrastructure\Console\RefreshExchangeRateConsoleCommand;
use Src\Shared\Infrastructure\Console\PruneCacheCommand;
use Src\Shared\Infrastructure\Console\SweepExpirationsCommand;
use Src\Shared\Infrastructure\Console\SyncCalendarsCommand;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Expired tokens stop working at once; this only deletes their rows a day later (#103).
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command(SweepExpirationsCommand::class)->everyMinute()->withoutOverlapping()->onOneServer();

Schedule::command(SyncCalendarsCommand::class)->everyFifteenMinutes()->withoutOverlapping(15)->onOneServer();

Schedule::command(PruneCacheCommand::class)->hourly()->withoutOverlapping(5)->onOneServer();

Schedule::command(RefreshExchangeRateConsoleCommand::class)->hourly()->withoutOverlapping(5)->onOneServer();
