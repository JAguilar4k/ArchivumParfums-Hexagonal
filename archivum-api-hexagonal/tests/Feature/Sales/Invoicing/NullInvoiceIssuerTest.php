<?php

declare(strict_types=1);

use Psr\Log\AbstractLogger;
use Src\Sales\Invoicing\Domain\ValueObjects\InvoiceLine;
use Src\Sales\Invoicing\Domain\ValueObjects\InvoiceRequest;
use Src\Sales\Invoicing\Infrastructure\NullInvoiceIssuer;

function deliveredOrderToInvoice(): InvoiceRequest
{
    return new InvoiceRequest('order-1', 'business-1', [new InvoiceLine('Tom Ford Oud Wood 50 ml', 2, 90000, 180000)], 180000, new DateTimeImmutable('2026-12-23T10:00:00-06:00'));
}

it('issues nothing and leaves one line in the log, without the lines nor the amounts', function () {
    $log = new class extends AbstractLogger
    {
        /** @var list<array{mixed, string, array<mixed>}> */
        public array $entries = [];

        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->entries[] = [$level, (string) $message, $context];
        }
    };

    new NullInvoiceIssuer($log)->issue(deliveredOrderToInvoice());

    expect($log->entries)->toBe([
        ['info', 'Electronic invoicing is off: no receipt was issued.', ['order_id' => 'order-1', 'business_id' => 'business-1']],
    ]);
});

it('does not fail even when the log does', function () {
    $log = new class extends AbstractLogger
    {
        public function log($level, string|Stringable $message, array $context = []): never
        {
            throw new RuntimeException('The disk is full.');
        }
    };

    new NullInvoiceIssuer($log)->issue(deliveredOrderToInvoice());
})->throwsNoExceptions();
