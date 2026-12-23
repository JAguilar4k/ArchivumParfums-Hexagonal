<?php

declare(strict_types=1);

namespace Src\Sales\Invoicing\Domain\ValueObjects;

final readonly class InvoiceLine
{
    /** Describe one line as it was sold: what it is, how many and at what price, in whole colones. */
    public function __construct(
        public string $description,
        public int $quantity,
        public int $unitPrice,
        public int $total,
    ) {}
}
