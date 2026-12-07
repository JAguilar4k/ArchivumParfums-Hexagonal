<?php

declare(strict_types=1);

namespace Src\Decants\Packs\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final readonly class DueDecantPacks
{
    /** @return list<object{id: string, business_id: string, status: string}> */
    public function dueAt(DateTimeImmutable $now, int $limit): array
    {
        /** @var list<object{id: string, business_id: string, status: string}> $rows */
        $rows = DB::connection('pgsql_maintenance')->table('decant_packs')
            ->whereIn('status', ['pending_payment', 'active'])
            ->where('expires_at', '<=', $now->format('Y-m-d H:i:s.uP'))
            ->orderBy('expires_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'business_id', 'status'])->all();

        return $rows;
    }
}
