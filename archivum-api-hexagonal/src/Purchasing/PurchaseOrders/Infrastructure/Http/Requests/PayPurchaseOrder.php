<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Shared\Domain\ValueObjects\Colones;

final class PayPurchaseOrder extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'monto' => ['required', 'integer', 'min:1', 'max:'.Colones::MAX],
            'referencia' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function reference(): ?string
    {
        return $this->filled('referencia') ? $this->string('referencia')->toString() : null;
    }
}
