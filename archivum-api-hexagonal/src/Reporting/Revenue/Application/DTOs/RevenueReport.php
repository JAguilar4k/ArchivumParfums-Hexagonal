<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Application\DTOs;

final readonly class RevenueReport
{
    /**
     * What a store collected and refunded in a period, in colones, with one row for each gateway.
     *
     * @param  string  $from  First local day, such as 2026-12-01.
     * @param  string  $to  Last local day, included.
     * @param  list<GatewayRevenue>  $gateways
     */
    public function __construct(
        public string $from,
        public string $to,
        public array $gateways,
    ) {}

    public function collected(): int
    {
        return array_sum(array_map(fn (GatewayRevenue $gateway): int => $gateway->collected, $this->gateways));
    }

    public function refunded(): int
    {
        return array_sum(array_map(fn (GatewayRevenue $gateway): int => $gateway->refunded, $this->gateways));
    }

    public function net(): int
    {
        return $this->collected() - $this->refunded();
    }
}
