<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Reporting\Revenue\Application\DTOs\GatewayRevenue;

/**
 * @property-read GatewayRevenue $resource
 */
final class GatewayRevenueResource extends JsonResource
{
    public function __construct(private readonly GatewayRevenue $revenue)
    {
        parent::__construct($revenue);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'pasarela' => $this->revenue->gateway,
            'cobrado' => $this->revenue->collected,
            'reembolsado' => $this->revenue->refunded,
            'neto' => $this->revenue->net(),
        ];
    }
}
