<?php

declare(strict_types=1);

namespace Src\Businesses\Members\Infrastructure\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Src\Accounts\Users\Domain\ValueObjects\UserName;
use Src\Businesses\Members\Application\DTOs\UpdateMemberCommand;
use Src\Shared\Domain\Contracts\BusinessContext;

final class UpdateMemberRequest extends FormRequest
{
    /**
     * Validation rules for a partial change of a person of the staff. The email is not editable here.
     *
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['sometimes', 'required', 'string', 'max:'.UserName::MAX_LENGTH],
            /** @var MemberRoleName|string Elige `dueno`, `colaborador` o el UUID de un rol de tu tienda. */
            'rol' => ['sometimes', 'required', 'string', MemberRoleName::validateSelection(...)],
            'atiende_citas' => ['sometimes', 'required', 'boolean'],
            'activo' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /** Map the validated payload to the use case input; the business comes from the session, never from the payload. */
    public function toCommand(BusinessContext $businessContext, string $memberId): UpdateMemberCommand
    {
        $selection = $this->has('rol') ? $this->string('rol')->toString() : null;
        $role = $selection === null ? null : MemberRoleName::tryFrom($selection);

        return new UpdateMemberCommand(
            $businessContext->current()->value,
            $memberId,
            $this->has('nombre') ? $this->string('nombre')->toString() : null,
            $selection === null ? null : ($role ?? MemberRoleName::Staff)->toDomain(),
            $this->has('atiende_citas') ? $this->boolean('atiende_citas') : null,
            $this->has('activo') ? $this->boolean('activo') : null,
            $role === null ? $selection : null,
        );
    }
}
