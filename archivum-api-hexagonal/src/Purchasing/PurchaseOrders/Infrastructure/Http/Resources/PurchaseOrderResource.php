<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderView;

/** @mixin PurchaseOrderView */
final class PurchaseOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $lines = [];
        foreach ($this->lines as $line) {
            $lines[] = [
                'id' => $line['id'],
                'presentacion_id' => $line['variantId'],
                'perfume' => $line['perfume'],
                'ml' => $line['ml'],
                'cantidad' => $line['quantity'],
                'costo_unitario' => $line['unitCost'],
                'cantidad_recibida' => $line['received'],
                'lineas_de_pedido' => $line['orderLines'],
            ];
        }

        return [
            'id' => $this->id,
            /** @var 'borrador'|'enviada'|'pagada'|'recibida'|'cancelada' */
            'estado' => $this->status->spanish(),
            'proveedor' => ['id' => $this->supplierId, 'nombre' => $this->supplierName],
            /** @var list<array{id: string, presentacion_id: string, perfume: string, ml: int, cantidad: int, costo_unitario: int, cantidad_recibida: int, lineas_de_pedido: list<string>}> */
            'lineas' => $lines,
            'costo_total' => $this->totalCost,
            'pagado' => $this->paid,
            /** @var string|null */
            'referencia' => $this->invoiceReference,
            /** @var string|null */
            'notas' => $this->notes,
            /** @format date-time */
            'creada_en' => $this->createdAt->format(DATE_ATOM),
            /** @var string|null */
            'enviada_en' => $this->sentAt?->format(DATE_ATOM),
            /** @var string|null */
            'esperada_en' => $this->expectedAt?->format(DATE_ATOM),
            /** @var string|null */
            'recibida_en' => $this->receivedAt?->format(DATE_ATOM),
        ];
    }
}
