<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Purchasing\PurchaseOrders\Application\DTOs\UpdatePurchaseOrderDraftCommand;

final class PatchPurchaseOrder extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'lineas_de_pedido' => ['sometimes', 'array', 'list', 'min:1', 'max:100'],
            'lineas_de_pedido.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'notas' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function toCommand(string $id): UpdatePurchaseOrderDraftCommand
    {
        $changes = [];

        if ($this->has('lineas_de_pedido')) {
            /** @var list<string> $lines */
            $lines = $this->validated('lineas_de_pedido');
            $changes['orderLineIds'] = array_map(strtolower(...), $lines);
        }

        if ($this->has('notas')) {
            $changes['notes'] = $this->filled('notas') ? $this->string('notas')->toString() : null;
        }

        return new UpdatePurchaseOrderDraftCommand($id, $changes);
    }
}
