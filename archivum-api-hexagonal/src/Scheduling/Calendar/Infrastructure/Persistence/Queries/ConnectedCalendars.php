<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Persistence\Queries;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The calendars of every business that Google still lets the application read. */
final readonly class ConnectedCalendars
{
    /** @return Collection<int, object{member_id: string, business_id: string}> */
    public function all(): Collection
    {
        /** @var Collection<int, object{member_id: string, business_id: string}> $rows */
        $rows = DB::connection('pgsql_maintenance')->table('calendar_connections')
            ->whereNull('reconnect_required_at')
            ->orderBy('member_id')
            ->get(['member_id', 'business_id']);

        return $rows;
    }
}
