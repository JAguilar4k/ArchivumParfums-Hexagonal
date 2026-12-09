<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read string $resource */
final class PermissionResource extends JsonResource
{
    /** Wrap the key of a permission that the owner can assign. */
    public function __construct(private readonly string $ability)
    {
        parent::__construct($ability);
    }

    /** @return array{clave: string, descripcion: string} */
    public function toArray(Request $request): array
    {
        return [
            'clave' => $this->ability,
            'descripcion' => __("roles.abilities.{$this->ability}"),
        ];
    }
}
