<?php

declare(strict_types=1);

namespace Src\Sales\Invoicing\Domain\Contracts;

use Src\Sales\Invoicing\Domain\ValueObjects\InvoiceRequest;

/** Issues the electronic receipt of an order; config('archivum.invoicing.driver') chooses who does it (ADR 0015). */
interface InvoiceIssuer
{
    /** Issue the receipt of a delivered order. */
    public function issue(InvoiceRequest $request): void;
}
