<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Application\DTOs;

use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;

final readonly class CatalogImportPage
{
    /** @param list<CatalogImport> $items */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage) {}
}
