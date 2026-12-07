<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class IndexCatalogImports extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'pagina' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
