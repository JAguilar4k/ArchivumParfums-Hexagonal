<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Application\DTOs;

use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;

/** @phpstan-import-type Mapping from CatalogImport */
final readonly class PreviewCatalogImportCommand
{
    /** @param Mapping $mapping */
    public function __construct(
        public string $supplierId,
        public string $sourcePath,
        public string $authorId,
        public array $mapping,
    ) {}
}
