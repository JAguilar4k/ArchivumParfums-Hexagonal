<?php

declare(strict_types=1);

namespace Src\Sales\Invoicing\Infrastructure;

use Psr\Log\LoggerInterface;
use Src\Sales\Invoicing\Domain\Contracts\InvoiceIssuer;
use Src\Sales\Invoicing\Domain\ValueObjects\InvoiceRequest;
use Throwable;

/** Issues nothing while Hacienda has not published its new version. */
final readonly class NullInvoiceIssuer implements InvoiceIssuer
{
    public function __construct(private LoggerInterface $log) {}

    /** Leave one line in the log. Not even a log that cannot be written stops the delivery. */
    public function issue(InvoiceRequest $request): void
    {
        try {
            $this->log->info('Electronic invoicing is off: no receipt was issued.', [
                'order_id' => $request->orderId,
                'business_id' => $request->businessId,
            ]);
        } catch (Throwable) {
            // Nothing was going to be issued.
        }
    }
}
