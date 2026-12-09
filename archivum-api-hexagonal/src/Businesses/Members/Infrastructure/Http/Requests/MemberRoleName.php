<?php

declare(strict_types=1);

namespace Src\Businesses\Members\Infrastructure\Http\Requests;

use Closure;
use Illuminate\Support\Str;
use Src\Businesses\Members\Domain\ValueObjects\MemberRole;

/** Names of the roles of the staff in the API, as GET /api/v1/cuenta names them. */
enum MemberRoleName: string
{
    case Owner = 'dueno';
    case Staff = 'colaborador';

    public static function validateSelection(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::tryFrom($value) === null && ! Str::isUuid($value)) {
            $fail('roles.invalid_selection')->translate();
        }
    }

    /** The role of the domain with this name. */
    public function toDomain(): MemberRole
    {
        return match ($this) {
            self::Owner => MemberRole::Owner,
            self::Staff => MemberRole::Staff,
        };
    }

    /** The name of a role of the domain. */
    public static function fromDomain(MemberRole $role): self
    {
        return match ($role) {
            MemberRole::Owner => self::Owner,
            MemberRole::Staff => self::Staff,
        };
    }
}
