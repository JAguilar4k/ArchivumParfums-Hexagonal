<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Domain\Entities;

use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderLineId;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\Colones;

final readonly class PurchaseOrderLine
{
    private function __construct(
        public PurchaseOrderLineId $id,
        public PerfumeVariantId $perfumeVariantId,
        public int $quantity,
        public Colones $unitCost,
        public int $receivedQuantity,
    ) {
        if ($quantity < 1 || $quantity > 2147483647) {
            throw new InvalidValueException('purchasing.purchase_order.invalid_quantity');
        }

        if ($receivedQuantity < 0 || $receivedQuantity > $quantity) {
            throw new InvalidValueException('purchasing.purchase_order.invalid_received_quantity');
        }

        $this->totalCost();
    }

    public static function create(PurchaseOrderLineId $id, PerfumeVariantId $perfumeVariantId, int $quantity, Colones $unitCost): self
    {
        return new self($id, $perfumeVariantId, $quantity, $unitCost, 0);
    }

    public static function reconstitute(
        PurchaseOrderLineId $id,
        PerfumeVariantId $perfumeVariantId,
        int $quantity,
        Colones $unitCost,
        int $receivedQuantity,
    ): self {
        return new self($id, $perfumeVariantId, $quantity, $unitCost, $receivedQuantity);
    }

    public function withReceivedQuantity(int $receivedQuantity): self
    {
        return new self($this->id, $this->perfumeVariantId, $this->quantity, $this->unitCost, $receivedQuantity);
    }

    public function totalCost(): Colones
    {
        return new Colones($this->quantity * $this->unitCost->amount);
    }
}
