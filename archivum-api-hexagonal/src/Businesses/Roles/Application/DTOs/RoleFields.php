<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Application\DTOs;

final readonly class RoleFields
{
    /** @param list<string>|null $abilities */
    public function __construct(public ?string $name, public ?array $abilities) {}
}
