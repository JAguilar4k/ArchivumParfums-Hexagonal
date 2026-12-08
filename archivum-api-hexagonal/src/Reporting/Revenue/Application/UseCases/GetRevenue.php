<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Application\UseCases;

use Src\Reporting\Revenue\Application\Contracts\RevenueReader;
use Src\Reporting\Revenue\Application\DTOs\GatewayRevenue;
use Src\Reporting\Revenue\Application\DTOs\RevenueReport;

final readonly class GetRevenue
{
    /** The gateways of the report, in its order. */
    private const array GATEWAYS = ['onvo', 'paypal', 'manual'];

    /** Receive the reader, which only reaches the business of the session. */
    public function __construct(private RevenueReader $reader) {}

    /** Report what the business collected and refunded between two local days, with every gateway, also those at zero. */
    public function execute(string $from, string $to): RevenueReport
    {
        $found = [];
        foreach ($this->reader->between($from, $to) as $gateway) {
            $found[$gateway->gateway] = $gateway;
        }

        return new RevenueReport($from, $to, array_map(
            fn (string $gateway): GatewayRevenue => $found[$gateway] ?? new GatewayRevenue($gateway, 0, 0),
            self::GATEWAYS,
        ));
    }
}
