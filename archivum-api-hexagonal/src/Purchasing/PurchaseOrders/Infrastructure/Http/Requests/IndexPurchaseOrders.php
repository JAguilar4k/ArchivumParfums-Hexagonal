<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderFilters;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;

final class IndexPurchaseOrders extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'pagina' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'proveedor_id' => ['sometimes', 'uuid'],
            'estado' => ['sometimes', 'string', Rule::in(array_map(fn (PurchaseOrderStatus $status): string => $status->spanish(), PurchaseOrderStatus::cases()))],
            'por_llegar' => ['sometimes', 'boolean'],
        ];
    }

    public function toFilters(): PurchaseOrderFilters
    {
        $status = array_find(PurchaseOrderStatus::cases(), fn (PurchaseOrderStatus $status): bool => $status->spanish() === $this->query('estado'));

        return new PurchaseOrderFilters(
            $this->filled('proveedor_id') ? $this->string('proveedor_id')->toString() : null,
            $status?->value,
            $this->boolean('por_llegar'),
        );
    }
}
