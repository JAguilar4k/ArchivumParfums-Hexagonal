<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Application\UseCases;

use Src\Purchasing\CatalogImports\Application\DTOs\CatalogImportPage;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportRepository;

final readonly class ListCatalogImports
{
    public function __construct(private CatalogImportRepository $imports) {}

    public function execute(int $page, int $perPage): CatalogImportPage
    {
        $result = $this->imports->page($page, $perPage);

        return new CatalogImportPage($result['items'], $result['total'], $page, $perPage);
    }
}
