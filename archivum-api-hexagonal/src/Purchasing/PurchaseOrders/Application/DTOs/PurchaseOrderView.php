<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\DTOs;

use DateTimeImmutable;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;

/**
 * A purchase order with the names that the panel shows.
 *
 * @phpstan-type Line array{id: string, variantId: string, perfume: string, ml: int, quantity: int, unitCost: int, received: int, orderLines: list<string>}
 */
final readonly class PurchaseOrderView
{
    /** @param list<Line> $lines */
    public function __construct(
        public string $id,
        public PurchaseOrderStatus $status,
        public string $supplierId,
        public string $supplierName,
        public int $totalCost,
        public int $paid,
        public ?DateTimeImmutable $sentAt,
        public ?DateTimeImmutable $expectedAt,
        public ?DateTimeImmutable $receivedAt,
        public ?string $invoiceReference,
        public ?string $notes,
        public DateTimeImmutable $createdAt,
        public array $lines,
    ) {}
}
