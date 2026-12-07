<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Domain\Contracts;

interface CatalogSheetReader
{
    public const int MAX_FILE_KB = 5120;

    public const int MAX_ROWS = 2000;

    /** @return array{extension: string, rows: array<int, array<int, string>>} */
    public function read(string $path): array;
}
