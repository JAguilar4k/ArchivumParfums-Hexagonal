<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Domain\Entities;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\InvalidPurchaseOrderTransitionException;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;

final class PurchaseOrder
{
    public private(set) Colones $totalCost;

    /** @var array<string, PurchaseOrderLine> */
    public private(set) array $lines = [];

    /** @param list<PurchaseOrderLine> $lines */
    private function __construct(
        public readonly PurchaseOrderId $id,
        public readonly BusinessId $businessId,
        public readonly SupplierId $supplierId,
        array $lines,
        public private(set) PurchaseOrderStatus $status,
        public private(set) Colones $paid,
        public private(set) ?DateTimeImmutable $sentAt,
        public private(set) ?DateTimeImmutable $expectedAt,
        public private(set) ?DateTimeImmutable $receivedAt,
        public private(set) ?string $invoiceReference,
        public private(set) ?string $notes,
    ) {
        $this->useLines($lines);
    }

    /** @param list<PurchaseOrderLine> $lines */
    private function useLines(array $lines): void
    {
        $this->lines = [];

        if ($lines === []) {
            throw new InvalidValueException('purchasing.purchase_order.lines_required');
        }

        $total = new Colones(0);

        foreach ($lines as $line) {
            if (isset($this->lines[$line->id->value])) {
                throw new InvalidValueException('purchasing.purchase_order.duplicate_line');
            }

            if ($this->status === PurchaseOrderStatus::Draft && $line->receivedQuantity !== 0) {
                throw new InvalidValueException('purchasing.purchase_order.invalid_received_quantity');
            }

            $this->lines[$line->id->value] = $line;
            $total = new Colones($total->amount + $line->totalCost()->amount);
        }

        $this->totalCost = $total;
    }

    /** @param list<PurchaseOrderLine> $lines */
    public static function create(PurchaseOrderId $id, BusinessId $businessId, SupplierId $supplierId, array $lines, ?string $notes = null): self
    {
        return new self($id, $businessId, $supplierId, $lines, PurchaseOrderStatus::Draft, new Colones(0), null, null, null, null, $notes);
    }

    /** @param list<PurchaseOrderLine> $lines */
    public static function reconstitute(
        PurchaseOrderId $id,
        BusinessId $businessId,
        SupplierId $supplierId,
        array $lines,
        PurchaseOrderStatus $status,
        Colones $paid,
        ?DateTimeImmutable $sentAt,
        ?DateTimeImmutable $expectedAt,
        ?DateTimeImmutable $receivedAt,
        ?string $invoiceReference,
        ?string $notes,
    ): self {
        return new self($id, $businessId, $supplierId, $lines, $status, $paid, $sentAt, $expectedAt, $receivedAt, $invoiceReference, $notes);
    }

    /** @param list<PurchaseOrderLine> $lines */
    public function revise(array $lines, ?string $notes): void
    {
        if ($this->status !== PurchaseOrderStatus::Draft) {
            throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
        }

        $this->useLines($lines);
        $this->notes = $notes;
    }

    public function send(DateTimeImmutable $sentAt, int $leadTimeDays, DateTimeZone $businessTimezone): void
    {
        if ($this->status !== PurchaseOrderStatus::Draft) {
            throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
        }

        if ($leadTimeDays < 0) {
            throw new InvalidValueException('purchasing.supplier.invalid_lead_time');
        }

        $localSentAt = $sentAt->setTimezone($businessTimezone);
        $this->expectedAt = $localSentAt->add(new DateInterval("P{$leadTimeDays}D"));
        $this->sentAt = $localSentAt;
        $this->status = PurchaseOrderStatus::Sent;
    }

    public function recordPayment(Colones $amount, ?string $invoiceReference): void
    {
        if ($this->status !== PurchaseOrderStatus::Sent) {
            throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
        }

        $this->paid = $amount;
        $this->invoiceReference = $invoiceReference;
        $this->status = PurchaseOrderStatus::Paid;
    }

    /** @param array<string, int> $receivedQuantities Quantities by line ID. */
    public function receive(DateTimeImmutable $receivedAt, array $receivedQuantities): void
    {
        if ($this->status !== PurchaseOrderStatus::Paid) {
            throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
        }

        $lines = $this->lines;

        foreach ($receivedQuantities as $id => $quantity) {
            $line = $lines[$id] ?? throw new InvalidValueException('purchasing.purchase_order.unknown_line');
            $lines[$id] = $line->withReceivedQuantity($quantity);
        }

        $this->lines = $lines;
        $this->receivedAt = $receivedAt;
        $this->status = PurchaseOrderStatus::Received;
    }

    public function cancel(): void
    {
        if (! in_array($this->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent], true)) {
            throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
        }

        $this->status = PurchaseOrderStatus::Cancelled;
    }
}
