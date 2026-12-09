<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Domain\Entities;

use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\AssignableAbility;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class BusinessRole
{
    public const string DEFAULT_NAME = 'Colaborador';

    public const int MAX_NAME_LENGTH = 100;

    /** @param list<string> $abilities */
    private function __construct(
        public string $id,
        public BusinessId $businessId,
        public string $name,
        public array $abilities,
    ) {}

    /** @param list<string> $abilities */
    public static function create(string $id, BusinessId $businessId, string $name, array $abilities): self
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new InvalidValueException('roles.invalid_name');
        }

        $assignable = AssignableAbility::names();

        if ($abilities === [] || array_any($abilities, fn (mixed $ability): bool => ! in_array($ability, $assignable, true))) {
            throw new InvalidValueException('roles.invalid_ability');
        }

        $abilities = array_values(array_intersect($assignable, $abilities));

        return new self($id, $businessId, $name, $abilities);
    }

    /** @param list<string> $abilities */
    public static function reconstitute(string $id, BusinessId $businessId, string $name, array $abilities): self
    {
        return self::create($id, $businessId, $name, $abilities);
    }

    /** @param list<string>|null $abilities */
    public function edit(?string $name, ?array $abilities): self
    {
        return self::create($this->id, $this->businessId, $name ?? $this->name, $abilities ?? $this->abilities);
    }
}
