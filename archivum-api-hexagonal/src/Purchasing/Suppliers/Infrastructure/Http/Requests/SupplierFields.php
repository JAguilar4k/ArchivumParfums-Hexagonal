<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Http\Requests;

use Src\Purchasing\Suppliers\Domain\Entities\Supplier;

final class SupplierFields
{
    /** @return array<string, list<string>> */
    public static function rules(bool $partial): array
    {
        return [
            'nombre' => $partial ? ['sometimes', 'required', 'string', 'max:150'] : ['required', 'string', 'max:150'],
            'contacto' => ['sometimes', 'nullable', 'string', 'max:150'],
            'telefono' => ['sometimes', 'nullable', 'string', 'max:32'],
            'correo' => ['sometimes', 'nullable', 'string', 'email', 'max:254'],
            'dias_de_entrega' => ['sometimes', 'required', 'integer', 'min:0', 'max:'.Supplier::MAX_LEAD_TIME_DAYS],
            'notas' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
