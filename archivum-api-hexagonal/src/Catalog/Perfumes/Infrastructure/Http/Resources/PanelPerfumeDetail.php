<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Catalog\Perfumes\Domain\Entities\PerfumeVariant;

/**
 * @property-read Perfume $resource
 */
final class PanelPerfumeDetail extends JsonResource
{
    /**
     * Wrap a perfume with the costs of its suppliers, by presentation and from the cheapest.
     *
     * @param  array<string, non-empty-list<array{supplierId: string, supplierName: string, cost: int}>>  $costs
     */
    public function __construct(private readonly Perfume $perfume, private readonly array $costs)
    {
        parent::__construct($perfume);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...(new PanelPerfume($this->perfume))->toArray($request),
            'presentaciones' => array_map($this->presentation(...), $this->perfume->variants),
        ];
    }

    /**
     * A presentation with its cheapest cost, which is the base of its sale price (R2), and the costs of every supplier.
     *
     * @return array{id: string, ml: int, precio_venta: int|null, precio_manual: int|null, activa: bool, costo_base: int|null, proveedor_mas_barato: array{id: string, nombre: string}|null, costos: list<array{proveedor: array{id: string, nombre: string}, costo: int}>}
     */
    private function presentation(PerfumeVariant $variant): array
    {
        $costs = array_map(fn (array $cost): array => [
            'proveedor' => ['id' => $cost['supplierId'], 'nombre' => $cost['supplierName']],
            'costo' => $cost['cost'],
        ], $this->costs[$variant->id->value] ?? []);

        return [
            ...PanelPerfumeVariant::fields($variant),
            'costo_base' => $costs[0]['costo'] ?? null,
            'proveedor_mas_barato' => $costs[0]['proveedor'] ?? null,
            'costos' => $costs,
        ];
    }
}
