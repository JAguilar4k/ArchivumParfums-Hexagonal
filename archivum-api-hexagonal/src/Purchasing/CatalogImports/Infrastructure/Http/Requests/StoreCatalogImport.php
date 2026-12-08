<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Src\Purchasing\CatalogImports\Application\DTOs\PreviewCatalogImportCommand;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogSheetReader;

final class StoreCatalogImport extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'proveedor_id' => ['required', 'uuid:7'],
            'archivo' => ['required', 'file', 'max:'.CatalogSheetReader::MAX_FILE_KB],
            'columnas' => ['required', 'array:marca,nombre,ml,costo'],
            'columnas.marca' => ['required', 'string', 'max:255'],
            'columnas.nombre' => ['required', 'string', 'max:255'],
            'columnas.ml' => ['required', 'string', 'max:255'],
            'columnas.costo' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'archivo.max' => __('purchasing.catalog_import.file_too_large'),
            'archivo.uploaded' => __('purchasing.catalog_import.file_too_large'),
        ];
    }

    public function toCommand(): PreviewCatalogImportCommand
    {
        $file = $this->file('archivo');
        assert($file instanceof UploadedFile);

        return new PreviewCatalogImportCommand(
            $this->string('proveedor_id')->toString(),
            $file->getPathname(),
            (string) $this->user()?->getAuthIdentifier(),
            [
                'brand' => $this->string('columnas.marca')->toString(),
                'name' => $this->string('columnas.nombre')->toString(),
                'ml' => $this->string('columnas.ml')->toString(),
                'cost' => $this->string('columnas.costo')->toString(),
            ],
        );
    }
}
