<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Application\DTOs;

use SensitiveParameter;

final readonly class CorrectCustomerDataCommand
{
    /** @param array<string, string|null> $phones Phone keyed by business ID. */
    public function __construct(
        public ?string $name,
        public ?string $email,
        #[SensitiveParameter] public ?string $currentPassword,
        public array $phones,
    ) {}
}
