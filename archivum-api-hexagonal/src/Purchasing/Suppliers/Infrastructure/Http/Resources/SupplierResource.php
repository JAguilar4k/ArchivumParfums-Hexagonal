<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;

/** @property-read Supplier $resource */
final class SupplierResource extends JsonResource
{
    public function __construct(private readonly Supplier $supplier)
    {
        parent::__construct($supplier);
    }

    /** @return array{id: string, nombre: string, contacto: ?string, telefono: ?string, correo: ?string, dias_de_entrega: int, notas: ?string, activo: bool} */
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
        ];
    }
}
