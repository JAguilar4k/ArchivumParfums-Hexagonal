<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Persistence;

use Closure;
use Illuminate\Support\Facades\DB;
use Src\Payments\Payments\Application\Contracts\PaymentAttemptLock;
use Src\Payments\Payments\Domain\Exceptions\GatewayUnavailableException;
use Src\Payments\Payments\Domain\ValueObjects\PaymentId;

final readonly class PostgresPaymentAttemptLock implements PaymentAttemptLock
{
    public function run(PaymentId $paymentId, Closure $operation): mixed
    {
        $db = DB::connection();
        $key = ['payment-attempt:'.$paymentId->value];

        // A session lock spans the remote query and the local update. Never wait for it while holding row locks.
        if ($db->scalar('select pg_try_advisory_lock(hashtextextended(?, 0))', $key, false) !== true) {
            throw new GatewayUnavailableException('payments.unavailable');
        }

        try {
            return $operation();
        } finally {
            $db->scalar('select pg_advisory_unlock(hashtextextended(?, 0))', $key, false);
        }
    }
}
