<?php

declare(strict_types=1);

namespace Src\Accounts\Users\Application\DTOs;

use SensitiveParameter;

final readonly class CorrectCustomerDataCommand
{
    /** @param array<string, array{phone: string|null, acceptsWhatsApp: bool|null}> $phones Keyed by business ID; a null consent keeps the one given for the same number. */
    public function __construct(
        public ?string $name,
        public ?string $email,
        #[SensitiveParameter] public ?string $currentPassword,
        public array $phones,
    ) {}
}
