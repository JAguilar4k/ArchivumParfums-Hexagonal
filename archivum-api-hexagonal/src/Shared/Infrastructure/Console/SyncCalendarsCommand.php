<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Console;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Src\Scheduling\Calendar\Infrastructure\Jobs\SyncBusyTimesJob;
use Src\Scheduling\Calendar\Infrastructure\Persistence\Queries\ConnectedCalendars;

/** Queues the reading of the busy times of every connected calendar (#183). */
#[Signature('archivum:sync-calendars')]
final class SyncCalendarsCommand extends Command
{
    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('maintenance.sync_calendars'));
    }

    public function handle(ConnectedCalendars $calendars): int
    {
        if (blank(config('database.connections.pgsql_maintenance.password'))) {
            Log::info('Calendar sync skipped: no maintenance password is configured.');

            return self::SUCCESS;
        }

        // A lost job can have left its unique dispatch lock behind. Bypass it here, as the expiration sweep does.
        foreach ($calendars->all() as $calendar) {
            Bus::dispatch(new SyncBusyTimesJob($calendar->member_id, $calendar->business_id));
        }

        return self::SUCCESS;
    }
}
