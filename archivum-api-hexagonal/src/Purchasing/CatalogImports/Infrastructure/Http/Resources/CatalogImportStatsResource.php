<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;

/** @phpstan-import-type Counts from CatalogImport */
final class CatalogImportStatsResource extends JsonResource
{
    /** @var Counts */
    public $resource;

    /** @param Counts $resource */
    public function __construct(array $resource)
    {
        parent::__construct($resource);
    }

    /** @return array<string, array{creados: int, actualizados: int}> */
    public function toArray(Request $request): array
    {
        return [
            /** @var array{creados: int, actualizados: int} */
            'perfumes' => ['creados' => $this->resource['perfumes_created'], 'actualizados' => $this->resource['perfumes_updated']],
            /** @var array{creados: int, actualizados: int} */
            'presentaciones' => ['creados' => $this->resource['variants_created'], 'actualizados' => $this->resource['variants_updated']],
            /** @var array{creados: int, actualizados: int} */
            'costos' => ['creados' => $this->resource['costs_created'], 'actualizados' => $this->resource['costs_updated']],
        ];
    }
}
