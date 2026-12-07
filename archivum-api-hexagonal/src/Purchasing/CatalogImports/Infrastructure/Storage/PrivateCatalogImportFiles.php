<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Storage;

use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportFiles;

final readonly class PrivateCatalogImportFiles implements CatalogImportFiles
{
    public function store(string $source, string $extension): string
    {
        $path = Storage::disk('local')->putFileAs('catalog-imports', new File($source), Str::uuid7().'.'.$extension);

        if (! is_string($path)) {
            throw new RuntimeException('The catalog import file could not be stored.');
        }

        return $path;
    }

    public function discard(string $path): void
    {
        Storage::disk('local')->delete($path);
    }
}
