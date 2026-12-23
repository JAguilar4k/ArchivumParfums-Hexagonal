<?php

declare(strict_types=1);

namespace Src\Sales\Invoicing\Domain\ValueObjects;

use DateTimeImmutable;

final readonly class InvoiceRequest
{
    /**
     * Describe a delivered order with what the system already knows, in whole colones. It has no field of Hacienda and
     * no datum of the customer: #191 adds the ones the new version asks for.
     *
     * @param  list<InvoiceLine>  $lines
     */
    public function __construct(
        public string $orderId,
        public string $businessId,
        public array $lines,
        public int $total,
        public DateTimeImmutable $deliveredAt,
    ) {}
}
