<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Domain\Contracts;

use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;

/**
 * @phpstan-import-type Mapping from CatalogImport
 * @phpstan-import-type Row from CatalogImport
 * @phpstan-import-type RowErrors from CatalogImport
 * @phpstan-import-type Counts from CatalogImport
 */
interface CatalogImportRepository
{
    /**
     * @param  Mapping  $mapping
     * @param  list<Row>  $rows
     * @param  RowErrors  $errors
     */
    public function savePreview(string $supplier, string $file, string $author, array $mapping, array $rows, array $errors): CatalogImport;

    public function find(string $id): ?CatalogImport;

    /** @return array{items: list<CatalogImport>, total: int} */
    public function page(int $page, int $perPage): array;

    public function markConfirmed(string $id): bool;

    /** @param Counts $stats */
    public function saveStats(string $id, array $stats): void;
}
