<?php

declare(strict_types=1);

namespace Src\Reporting\BestSellers\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Src\Reporting\BestSellers\Application\UseCases\GetBestSellers;

final class IndexBestSellers extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            /** Primer día del período en la hora de la tienda, como `2026-12-01`. */
            'desde' => ['required', 'date_format:Y-m-d'],
            /** Último día del período, incluido. */
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            /** Qué ventas ordenan la lista: `botellas` (por defecto) o `decants`. */
            'orden' => ['sometimes', 'string', Rule::in(['botellas', 'decants'])],
            /** Cuántos perfumes responde: 10 por defecto y hasta 50. */
            'limite' => ['sometimes', 'integer', 'min:1', 'max:'.GetBestSellers::MAX_LIMIT],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['limite' => 'límite'];
    }
}
