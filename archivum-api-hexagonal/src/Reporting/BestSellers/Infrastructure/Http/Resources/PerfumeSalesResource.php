<?php

declare(strict_types=1);

namespace Src\Reporting\BestSellers\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Reporting\BestSellers\Application\DTOs\PerfumeSales;

/**
 * @property-read PerfumeSales $resource
 */
final class PerfumeSalesResource extends JsonResource
{
    public function __construct(private readonly PerfumeSales $sales)
    {
        parent::__construct($sales);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'perfume' => ['id' => $this->sales->perfumeId, 'marca' => $this->sales->brand, 'nombre' => $this->sales->name],
            'botellas' => $this->sales->bottles,
            'decants' => $this->sales->decants,
            'ml_decants' => $this->sales->decantMl,
        ];
    }
}
