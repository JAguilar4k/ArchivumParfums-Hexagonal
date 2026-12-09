<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;

/** @property-read BusinessRole $resource */
final class RoleResource extends JsonResource
{
    public function __construct(private readonly BusinessRole $role)
    {
        parent::__construct($role);
    }

    /** @return array{id: string, nombre: string, permisos: list<string>} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->role->id,
            'nombre' => $this->role->name,
            'permisos' => $this->role->abilities,
        ];
    }
}
