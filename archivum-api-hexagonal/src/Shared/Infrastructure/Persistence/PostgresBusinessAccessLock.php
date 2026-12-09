<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Src\Shared\Domain\Contracts\BusinessAccessLock;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class PostgresBusinessAccessLock implements BusinessAccessLock
{
    public function lock(BusinessId $businessId, bool $shared = false): void
    {
        $function = $shared ? 'pg_advisory_xact_lock_shared' : 'pg_advisory_xact_lock';
        DB::selectOne("select {$function}(hashtextextended(?, 0))", ['staff-access:'.$businessId->value]);
    }
}
