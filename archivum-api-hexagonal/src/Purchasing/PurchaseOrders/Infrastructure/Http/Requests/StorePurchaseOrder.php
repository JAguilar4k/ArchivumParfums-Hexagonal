<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Purchasing\PurchaseOrders\Application\DTOs\DraftPurchaseOrderCommand;

final class StorePurchaseOrder extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'proveedor_id' => ['required', 'uuid:7'],
            'lineas_de_pedido' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lineas_de_pedido.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'notas' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function toCommand(): DraftPurchaseOrderCommand
    {
        /** @var list<string> $lines */
        $lines = $this->validated('lineas_de_pedido');

        return new DraftPurchaseOrderCommand(
            $this->string('proveedor_id')->toString(),
            array_map(strtolower(...), $lines),
            $this->filled('notas') ? $this->string('notas')->toString() : null,
        );
    }
}
