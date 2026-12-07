<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Application\UseCases;

use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportRepository;
use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;
use Src\Purchasing\CatalogImports\Domain\Exceptions\CatalogImportNotFoundException;

final readonly class GetCatalogImport
{
    public function __construct(private CatalogImportRepository $imports) {}

    public function execute(string $id): CatalogImport
    {
        return $this->imports->find($id) ?? throw new CatalogImportNotFoundException('purchasing.catalog_import.not_found');
    }
}
