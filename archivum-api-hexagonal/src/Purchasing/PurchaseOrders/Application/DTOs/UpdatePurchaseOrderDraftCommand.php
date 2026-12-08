<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\DTOs;

final readonly class UpdatePurchaseOrderDraftCommand
{
    /** @param array{orderLineIds?: list<string>, notes?: string|null} $changes Only the fields to change. */
    public function __construct(public string $id, public array $changes) {}
}
