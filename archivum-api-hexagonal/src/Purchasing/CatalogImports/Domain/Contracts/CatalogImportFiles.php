<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Domain\Contracts;

interface CatalogImportFiles
{
    public function store(string $source, string $extension): string;

    public function discard(string $path): void;
}
