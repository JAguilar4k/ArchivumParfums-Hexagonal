<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Infrastructure\Http\Requests;

use Illuminate\Validation\Rules\In;

final class StoreRoleRequest extends SaveRoleRequest
{
    /** @return array<string, list<string|In>> */
    public function rules(): array
    {
        return $this->fields(['required']);
    }
}
