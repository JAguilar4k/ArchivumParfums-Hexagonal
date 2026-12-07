<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;

/** @mixin CatalogImport */
class CatalogImportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'proveedor' => ['id' => $this->supplierId, 'nombre' => $this->supplierName],
            /** @var 'previewed'|'confirmed' */
            'estado' => $this->status,
            /** @format date-time */
            'creada_en' => $this->createdAt->format(DATE_ATOM),
        ];
    }
}
