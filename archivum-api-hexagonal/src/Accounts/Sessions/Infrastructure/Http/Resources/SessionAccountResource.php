<?php

declare(strict_types=1);

namespace Src\Accounts\Sessions\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Src\Accounts\Sessions\Application\DTOs\CurrentAccount;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;

/** @property-read CurrentAccount $resource */
final class SessionAccountResource extends CurrentAccountResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'rol_nombre' => match ($this->account->role) {
                AccountRole::Owner => __('roles.owner'),
                AccountRole::Staff => $this->account->membership?->roleName,
                AccountRole::Customer => __('roles.customer'),
                AccountRole::PlatformAdmin => __('roles.platform_admin'),
            },
            'permisos' => $this->account->abilities,
        ];
    }
}
