<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Businesses\Roles\Application\DTOs\RoleFields;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;

class SaveRoleRequest extends FormRequest
{
    /** @return array<string, list<string|In>> */
    public function rules(): array
    {
        return $this->fields(['sometimes', 'required']);
    }

    /**
     * @param  list<string>  $presence
     * @return array<string, list<string|In>>
     */
    protected function fields(array $presence): array
    {
        return [
            'nombre' => [...$presence, 'string', 'max:'.BusinessRole::MAX_NAME_LENGTH],
            'permisos' => [...$presence, 'array', 'list', 'min:1'],
            'permisos.*' => ['required', 'string', 'distinct', Rule::in(Ability::assignable())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['permisos.*.in' => __('roles.invalid_ability')];
    }

    public function toFields(): RoleFields
    {
        /** @var array{nombre?: string, permisos?: list<string>} $data */
        $data = $this->validated();

        return new RoleFields($data['nombre'] ?? null, $data['permisos'] ?? null);
    }
}
