<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Spreadsheets;

use finfo;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogSheetReader;
use Src\Purchasing\CatalogImports\Domain\Exceptions\CatalogImportInputException;

final readonly class UploadedCatalogSheet implements CatalogSheetReader
{
    public function __construct(private XlsxCatalogSheet $xlsx) {}

    public function read(string $path): array
    {
        $size = filesize($path);
        if ($size === false || $size === 0) {
            throw CatalogImportInputException::invalidSheet();
        }
        if ($size > self::MAX_FILE_KB * 1024) {
            throw CatalogImportInputException::invalidSheet('file_too_large');
        }

        return match ((new finfo(FILEINFO_MIME_TYPE))->file($path)) {
            'text/plain', 'text/csv', 'text/x-csv', 'application/csv' => ['extension' => 'csv', 'rows' => $this->csvRows($path)],
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip', 'application/x-zip-compressed' => ['extension' => 'xlsx', 'rows' => $this->xlsx->read($path)],
            default => throw CatalogImportInputException::invalidSheet(),
        };
    }

    /** @return array<int, array<int, string>> */
    private function csvRows(string $path): array
    {
        $text = file_get_contents($path);
        if ($text === false || ! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw CatalogImportInputException::invalidSheet();
        }
        if (substr_count($text, ',') + substr_count($text, ';') > 100000) {
            throw CatalogImportInputException::invalidSheet('sheet_too_large');
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw CatalogImportInputException::invalidSheet();
        }

        try {
            if (str_starts_with($text, "\xEF\xBB\xBF")) {
                fseek($stream, 3);
            }
            // Excel in Spanish separates the cells with semicolons.
            $header = (string) strtok($text, "\n");
            $separator = substr_count($header, ';') > substr_count($header, ',') ? ';' : ',';
            /** @var list<array<int, string>> $rows */
            $rows = [];
            while (($cells = fgetcsv($stream, separator: $separator, escape: '')) !== false) {
                if (count($rows) > self::MAX_ROWS || count($cells) > 256) {
                    throw CatalogImportInputException::invalidSheet('sheet_too_large');
                }
                if ($rows === [] && count($cells) < 2) {
                    throw CatalogImportInputException::invalidSheet();
                }
                $rows[] = array_map(static fn (?string $cell): string => $cell ?? '', $cells);
            }

            // Number the rows from one, as the sheet does.
            return $rows === [] ? [] : array_combine(range(1, count($rows)), $rows);
        } finally {
            fclose($stream);
        }
    }
}
