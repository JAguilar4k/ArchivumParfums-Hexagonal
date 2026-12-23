<?php

declare(strict_types=1);

namespace Src\Sales\Invoicing\Infrastructure;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Src\Sales\Invoicing\Domain\Contracts\InvoiceIssuer;

final class InvoicingServiceProvider extends ServiceProvider
{
    /** Bind the adapter the configuration names; the one of Hacienda joins here with #191. */
    public function register(): void
    {
        $this->app->bind(InvoiceIssuer::class, fn (Application $app): InvoiceIssuer => match ($driver = config('archivum.invoicing.driver')) {
            'null' => $app->make(NullInvoiceIssuer::class),
            default => throw new InvalidArgumentException('Unknown ARCHIVUM_INVOICING_DRIVER: '.json_encode($driver)),
        });
    }
}
