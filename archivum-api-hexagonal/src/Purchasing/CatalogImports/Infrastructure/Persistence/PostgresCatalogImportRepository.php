<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportRepository;
use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;
use Src\Shared\Domain\Contracts\BusinessContext;
use stdClass;

/**
 * @phpstan-import-type Mapping from CatalogImport
 * @phpstan-import-type Row from CatalogImport
 * @phpstan-import-type RowErrors from CatalogImport
 * @phpstan-import-type Counts from CatalogImport
 */
final readonly class PostgresCatalogImportRepository implements CatalogImportRepository
{
    public function __construct(private BusinessContext $business) {}

    public function savePreview(string $supplier, string $file, string $author, array $mapping, array $rows, array $errors): CatalogImport
    {
        $id = (string) Str::uuid7();
        $now = now();
        DB::table('catalog_imports')->insert([
            'id' => $id,
            'business_id' => $this->business->current()->value,
            'supplier_id' => $supplier,
            'file_path' => $file,
            'status' => 'previewed',
            'column_mapping' => json_encode($mapping, JSON_THROW_ON_ERROR),
            'preview_rows' => json_encode($rows, JSON_THROW_ON_ERROR),
            'stats' => '[]',
            'errors' => json_encode((object) $errors, JSON_THROW_ON_ERROR),
            'created_by' => $author,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->find($id) ?? throw new \LogicException('The saved import could not be read.');
    }

    public function find(string $id): ?CatalogImport
    {
        $row = $this->withSupplier()->where('catalog_imports.id', $id)->addSelect([
            'catalog_imports.column_mapping', 'catalog_imports.preview_rows', 'catalog_imports.errors', 'catalog_imports.stats',
        ])->first();

        return $row === null ? null : $this->toDomain($row);
    }

    public function page(int $page, int $perPage): array
    {
        $query = $this->withSupplier();
        $total = $query->count();
        $items = $query->orderByDesc('catalog_imports.created_at')->orderByDesc('catalog_imports.id')
            ->forPage($page, $perPage)->get();

        return ['items' => array_values($items->map($this->toDomain(...))->all()), 'total' => $total];
    }

    public function markConfirmed(string $id): bool
    {
        return $this->imports()->where('id', $id)->where('status', 'previewed')
            ->update(['status' => 'confirmed', 'updated_at' => now()]) === 1;
    }

    public function saveStats(string $id, array $stats): void
    {
        $this->imports()->where('id', $id)->update(['stats' => json_encode($stats, JSON_THROW_ON_ERROR)]);
    }

    private function imports(): Builder
    {
        return DB::table('catalog_imports')->where('catalog_imports.business_id', $this->business->current()->value);
    }

    private function withSupplier(): Builder
    {
        return $this->imports()->join('suppliers', function ($join): void {
            $join->on('suppliers.id', '=', 'catalog_imports.supplier_id')
                ->on('suppliers.business_id', '=', 'catalog_imports.business_id');
        })->select('catalog_imports.id', 'catalog_imports.supplier_id', 'suppliers.name as supplier_name', 'catalog_imports.status', 'catalog_imports.created_at');
    }

    private function toDomain(stdClass $row): CatalogImport
    {
        /** @var Mapping $mapping */
        $mapping = isset($row->column_mapping)
            ? json_decode($row->column_mapping, true, flags: JSON_THROW_ON_ERROR)
            : ['brand' => '', 'name' => '', 'ml' => '', 'cost' => ''];
        /** @var list<Row> $rows */
        $rows = isset($row->preview_rows) ? json_decode($row->preview_rows, true, flags: JSON_THROW_ON_ERROR) : [];
        /** @var RowErrors $errors */
        $errors = isset($row->errors) ? json_decode($row->errors, true, flags: JSON_THROW_ON_ERROR) : [];
        /** @var Counts|array{} $stats */
        $stats = isset($row->stats) ? json_decode($row->stats, true, flags: JSON_THROW_ON_ERROR) : [];

        return new CatalogImport(
            $row->id,
            $row->supplier_id,
            $row->supplier_name,
            $row->status,
            new DateTimeImmutable($row->created_at),
            $mapping,
            $rows,
            $errors,
            $stats === [] ? null : $stats,
        );
    }
}
