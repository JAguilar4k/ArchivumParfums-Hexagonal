<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class DestroyAccount extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['contrasena_actual' => ['required', 'string']];
    }

    /**
     * Read only the body: a password in the address would end up in the logs of the server.
     *
     * @return array<array-key, mixed>
     */
    public function validationData(): array
    {
        return $this->json()->all();
    }
}
