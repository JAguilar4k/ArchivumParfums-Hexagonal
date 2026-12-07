<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReceivePurchaseOrderLines extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'lineas' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lineas.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'lineas.*.cantidad' => ['required', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    /** @return array<string, int> */
    public function quantities(): array
    {
        /** @var list<array{id: string, cantidad: int|string}> $lines */
        $lines = $this->validated('lineas');
        $quantities = [];

        foreach ($lines as $line) {
            $quantities[strtolower($line['id'])] = (int) $line['cantidad'];
        }

        return $quantities;
    }
}
