<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportFiles;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportRepository;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogSheetReader;
use Src\Purchasing\CatalogImports\Infrastructure\Persistence\PostgresCatalogImportRepository;
use Src\Purchasing\CatalogImports\Infrastructure\Spreadsheets\UploadedCatalogSheet;
use Src\Purchasing\CatalogImports\Infrastructure\Storage\PrivateCatalogImportFiles;
use Src\Purchasing\SupplierPrices\Domain\Contracts\SupplierPriceRepository;
use Src\Purchasing\SupplierPrices\Infrastructure\Persistence\PostgresSupplierPriceRepository;

final class CatalogImportsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        CatalogImportRepository::class => PostgresCatalogImportRepository::class,
        CatalogSheetReader::class => UploadedCatalogSheet::class,
        CatalogImportFiles::class => PrivateCatalogImportFiles::class,
        SupplierPriceRepository::class => PostgresSupplierPriceRepository::class,
    ];
}
