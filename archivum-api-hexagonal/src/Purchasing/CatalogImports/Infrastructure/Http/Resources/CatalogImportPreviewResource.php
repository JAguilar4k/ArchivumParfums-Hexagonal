<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;

/** @mixin CatalogImport */
final class CatalogImportPreviewResource extends CatalogImportResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $rows = [];
        foreach ($this->rows as $row) {
            $rows[] = [
                'fila' => $row['number'],
                'marca' => $row['brand'],
                'nombre' => $row['name'],
                'ml' => $row['ml'],
                'costo' => $row['cost'],
                'perfume' => $this->action($row['perfume_exists']),
                'presentacion' => $this->action($row['variant_exists']),
                'costo_proveedor' => $this->action($row['cost_exists']),
                'errores' => (object) array_map(
                    static fn (string $key): string => __('purchasing.catalog_import.'.$key),
                    $this->errors[$row['number']] ?? [],
                ),
            ];
        }

        return [
            ...parent::toArray($request),
            'columnas' => [
                'marca' => $this->mapping['brand'],
                'nombre' => $this->mapping['name'],
                'ml' => $this->mapping['ml'],
                'costo' => $this->mapping['cost'],
            ],
            /** @var list<array{fila: int, marca: string|null, nombre: string|null, ml: int|null, costo: int|null, perfume: 'crear'|'actualizar'|null, presentacion: 'crear'|'actualizar'|null, costo_proveedor: 'crear'|'actualizar'|null, errores: array<string, string>}> */
            'filas' => $rows,
            'estadisticas' => $this->stats === null ? null : new CatalogImportStatsResource($this->stats),
        ];
    }

    /** @return 'crear'|'actualizar'|null */
    private function action(?bool $exists): ?string
    {
        if ($exists === null) {
            return null;
        }

        return $exists ? 'actualizar' : 'crear';
    }
}
