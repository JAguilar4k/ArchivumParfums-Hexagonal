<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\Contracts;

use Closure;
use Src\Payments\Payments\Domain\ValueObjects\PaymentId;

interface PaymentAttemptLock
{
    /**
     * Keep capture and checkout replacement from running at the same time for one payment.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult
     */
    public function run(PaymentId $paymentId, Closure $operation): mixed;
}
