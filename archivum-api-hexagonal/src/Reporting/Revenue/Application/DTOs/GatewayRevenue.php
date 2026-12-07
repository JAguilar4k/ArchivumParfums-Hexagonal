<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Application\DTOs;

final readonly class GatewayRevenue
{
    /** What a store collected and refunded through one gateway in a period, in colones. */
    public function __construct(
        public string $gateway,
        public int $collected,
        public int $refunded,
    ) {}

    /** What was left after the refunds. A period can end below zero when it refunds payments of an earlier one. */
    public function net(): int
    {
        return $this->collected - $this->refunded;
    }
}
