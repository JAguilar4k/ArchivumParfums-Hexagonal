<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Reporting\Revenue\Application\DTOs\RevenueReport;

/**
 * @property-read RevenueReport $resource
 */
final class RevenueResource extends JsonResource
{
    public function __construct(private readonly RevenueReport $report)
    {
        parent::__construct($report);
    }

    /**
     * Expose the totals of the period in whole colones and the same amounts for each gateway.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'desde' => $this->report->from,
            'hasta' => $this->report->to,
            'cobrado' => $this->report->collected(),
            'reembolsado' => $this->report->refunded(),
            'neto' => $this->report->net(),
            'pasarelas' => GatewayRevenueResource::collection($this->report->gateways),
        ];
    }
}
