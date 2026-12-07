<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\DTOs;

final readonly class UpdateSupplierCommand
{
    /** @param array{name?: string, contact_name?: ?string, phone?: ?string, email?: ?string, lead_time_days?: int, notes?: ?string, is_active?: bool} $changes */
    public function __construct(public string $supplierId, public array $changes) {}
}
