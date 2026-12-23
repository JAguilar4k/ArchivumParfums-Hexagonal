<?php

declare(strict_types=1);

use Src\Sales\Invoicing\Domain\Contracts\InvoiceIssuer;
use Src\Sales\Invoicing\Infrastructure\NullInvoiceIssuer;

it('issues no receipts by default', function () {
    expect(config('archivum.invoicing.driver'))->toBe('null')
        ->and(app(InvoiceIssuer::class))->toBeInstanceOf(NullInvoiceIssuer::class);
});

it('names a driver that does not exist instead of ignoring it', function () {
    config(['archivum.invoicing.driver' => 'hacienda-4.3']);

    app(InvoiceIssuer::class);
})->throws(InvalidArgumentException::class, 'hacienda-4.3');
