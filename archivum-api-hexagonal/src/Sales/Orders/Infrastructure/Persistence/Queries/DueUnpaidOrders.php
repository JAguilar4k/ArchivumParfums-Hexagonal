<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class DueUnpaidOrders
{
    /** @return list<object{id: string, business_id: string}> */
    public function dueAt(DateTimeImmutable $now, int $limit): array
    {
        /** @var list<object{id: string, business_id: string}> $rows */
        $rows = DB::connection('pgsql_maintenance')->table('orders')
            ->where('status', 'pending_payment')
            ->where('expires_at', '<=', $now->format('Y-m-d H:i:s.uP'))
            ->orderBy('expires_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'business_id'])->all();

        return $rows;
    }
}
