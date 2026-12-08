<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class DueWaitlistOffers
{
    /** @return list<object{id: string, business_id: string}> */
    public function dueAt(DateTimeImmutable $now, int $limit): array
    {
        /** @var list<object{id: string, business_id: string}> $rows */
        $rows = DB::connection('pgsql_maintenance')->table('appointments')
            ->where('status', 'held')
            ->where('hold_expires_at', '<=', $now->format('Y-m-d H:i:s.uP'))
            ->orderBy('hold_expires_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'business_id'])->all();

        return $rows;
    }
}
