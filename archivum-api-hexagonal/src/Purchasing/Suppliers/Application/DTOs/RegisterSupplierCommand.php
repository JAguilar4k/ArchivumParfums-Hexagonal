<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\DTOs;

final readonly class RegisterSupplierCommand
{
    public function __construct(
        public string $name,
        public ?string $contactName,
        public ?string $phone,
        public ?string $email,
        public ?int $leadTimeDays,
        public ?string $notes,
    ) {}
}
