<?php

declare(strict_types=1);

namespace Src\Reporting\Revenue\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ShowRevenue extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            /** Primer día del período en la hora de la tienda, como `2026-12-01`. */
            'desde' => ['required', 'date_format:Y-m-d'],
            /** Último día del período, incluido. */
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ];
    }
}
