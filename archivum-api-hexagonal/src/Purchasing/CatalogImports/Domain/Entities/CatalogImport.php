<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Domain\Entities;

use DateTimeImmutable;

/**
 * @phpstan-type Mapping array{brand: string, name: string, ml: string, cost: string}
 * @phpstan-type Row array{number: int, brand: ?string, name: ?string, ml: ?int, cost: ?int, perfume_exists: ?bool, variant_exists: ?bool, cost_exists: ?bool}
 * @phpstan-type RowErrors array<int, array<string, string>>
 * @phpstan-type Counts array{perfumes_created: int, perfumes_updated: int, variants_created: int, variants_updated: int, costs_created: int, costs_updated: int}
 */
final readonly class CatalogImport
{
    /**
     * @param  Mapping  $mapping
     * @param  list<Row>  $rows
     * @param  RowErrors  $errors
     * @param  Counts|null  $stats
     */
    public function __construct(
        public string $id,
        public string $supplierId,
        public string $supplierName,
        public string $status,
        public DateTimeImmutable $createdAt,
        public array $mapping,
        public array $rows,
        public array $errors,
        public ?array $stats,
    ) {}
}
