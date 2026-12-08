<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class IndexNotices extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'pagina' => ['sometimes', 'integer', 'min:1'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'no_leidos' => ['sometimes', 'integer', 'min:0', 'max:1'],
        ];
    }
}
