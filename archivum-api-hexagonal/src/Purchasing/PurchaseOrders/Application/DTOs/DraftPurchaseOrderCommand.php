<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\DTOs;

final readonly class DraftPurchaseOrderCommand
{
    /** @param list<string> $orderLineIds */
    public function __construct(public string $supplierId, public array $orderLineIds, public ?string $notes) {}
}
