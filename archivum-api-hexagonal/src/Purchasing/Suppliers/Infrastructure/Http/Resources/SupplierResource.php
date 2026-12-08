<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Purchasing\Suppliers\Application\DTOs\SupplierWithBalance;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;

/** @property-read SupplierWithBalance $resource */
final class SupplierResource extends JsonResource
{
    private readonly Supplier $supplier;

    public function __construct(SupplierWithBalance $resource)
    {
        parent::__construct($resource);
        $this->supplier = $resource->supplier;
    }

    /** @return array{id: string, nombre: string, contacto: ?string, telefono: ?string, correo: ?string, dias_de_entrega: int, notas: ?string, activo: bool, por_llegar: int, pagado: int, por_pagar: int} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->supplier->id->value,
            'nombre' => $this->supplier->name,
            'contacto' => $this->supplier->contactName,
            'telefono' => $this->supplier->phone,
            'correo' => $this->supplier->email,
            'dias_de_entrega' => $this->supplier->leadTimeDays,
            'notas' => $this->supplier->notes,
            'activo' => $this->supplier->isActive,
            'por_llegar' => $this->resource->balance->incomingOrders,
            'pagado' => $this->resource->balance->paid,
            'por_pagar' => $this->resource->balance->payable,
        ];
    }
}
