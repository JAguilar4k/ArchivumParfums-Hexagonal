<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Spreadsheets;

use Generator;
use SimpleXMLElement;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogSheetReader;
use Src\Purchasing\CatalogImports\Domain\Exceptions\CatalogImportInputException;
use XMLReader;
use ZipArchive;

final class XlsxCatalogSheet
{
    private const int MAX_XML_BYTES = 20 * 1024 * 1024;

    /** @return array<int, array<int, string>> */
    public function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw CatalogImportInputException::invalidSheet();
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $remaining = self::MAX_XML_BYTES;
            $workbookType = null;
            foreach ($this->elements($this->part($zip, '[Content_Types].xml', $remaining), 'Types', 'Override', 1) as $type) {
                if ($type->getAttribute('PartName') === '/xl/workbook.xml') {
                    $workbookType = $type->getAttribute('ContentType');
                }
            }
            if ($workbookType !== 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml') {
                throw CatalogImportInputException::invalidSheet();
            }

            $sheetId = null;
            foreach ($this->elements($this->part($zip, 'xl/workbook.xml', $remaining), 'workbook', 'sheet', 2) as $sheet) {
                $sheetId ??= $sheet->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships')
                    ?? $sheet->getAttributeNs('id', 'http://purl.oclc.org/ooxml/officeDocument/relationships')
                    ?? '';
            }

            $sheetPath = $stringsPath = null;
            $relations = $this->part($zip, 'xl/_rels/workbook.xml.rels', $remaining);
            foreach ($this->elements($relations, 'Relationships', 'Relationship', 1) as $relation) {
                $type = $relation->getAttribute('Type') ?? '';
                if ($relation->getAttribute('Id') === $sheetId && str_ends_with($type, '/worksheet')) {
                    $sheetPath = $this->target($relation);
                }
                if (str_ends_with($type, '/sharedStrings')) {
                    $stringsPath = $this->target($relation);
                }
            }
            if ($sheetPath === null) {
                throw CatalogImportInputException::invalidSheet();
            }

            $strings = [];
            if ($stringsPath !== null) {
                foreach ($this->elements($this->part($zip, $stringsPath, $remaining), 'sst', 'si', 1) as $item) {
                    if (count($strings) >= 100000) {
                        throw CatalogImportInputException::invalidSheet('sheet_too_large');
                    }
                    $strings[] = $this->text($this->element($item), $item->namespaceURI);
                }
            }

            return $this->rows($this->part($zip, $sheetPath, $remaining), $strings);
        } finally {
            $zip->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function target(XMLReader $relation): string
    {
        $target = $relation->getAttribute('Target') ?? '';
        if ($relation->getAttribute('TargetMode') === 'External'
            || preg_match('~\A(?:/xl/)?((?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_.-]+\.xml)\z~', $target, $parts) !== 1) {
            throw CatalogImportInputException::invalidSheet();
        }

        return 'xl/'.$parts[1];
    }

    private function part(ZipArchive $zip, string $name, int &$remaining): string
    {
        $stat = $zip->statName($name);
        if ($stat === false || $stat['size'] === 0) {
            throw CatalogImportInputException::invalidSheet();
        }
        if ($stat['size'] > $remaining) {
            throw CatalogImportInputException::invalidSheet('sheet_too_large');
        }

        $xml = $zip->getFromName($name, $remaining + 1);
        if ($xml === false || strlen($xml) !== $stat['size']) {
            throw CatalogImportInputException::invalidSheet();
        }
        $remaining -= strlen($xml);

        return $xml;
    }

    /** @return Generator<int, XMLReader> */
    private function elements(string $xml, string $root, string $name, int $depth): Generator
    {
        $reader = new XMLReader;
        libxml_clear_errors();
        if (! $reader->XML($xml, null, LIBXML_NONET)) {
            throw CatalogImportInputException::invalidSheet();
        }

        try {
            $namespace = null;
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw CatalogImportInputException::invalidSheet();
                }
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                if ($reader->depth === 0) {
                    if ($reader->localName !== $root) {
                        throw CatalogImportInputException::invalidSheet();
                    }
                    $namespace = $reader->namespaceURI;
                }
                if ($reader->depth === $depth && $reader->localName === $name && $reader->namespaceURI === $namespace) {
                    yield $reader;
                }
            }
            if ($namespace === null || libxml_get_last_error() !== false) {
                throw CatalogImportInputException::invalidSheet();
            }
        } finally {
            $reader->close();
        }
    }

    private function element(XMLReader $reader): SimpleXMLElement
    {
        $element = simplexml_load_string($reader->readOuterXml(), options: LIBXML_NONET);
        if ($element === false) {
            throw CatalogImportInputException::invalidSheet();
        }

        return $element;
    }

    private function text(SimpleXMLElement $item, string $namespace): string
    {
        $parts = $item->children($namespace);
        $text = (string) $parts->t;
        foreach ($parts->r as $run) {
            $text .= (string) $run->children($namespace)->t;
        }

        return $text;
    }

    /**
     * @param  list<string>  $strings
     * @return array<int, array<int, string>>
     */
    private function rows(string $xml, array $strings): array
    {
        $rows = [];
        $number = 0;
        $cellCount = 0;
        foreach ($this->elements($xml, 'worksheet', 'row', 2) as $row) {
            $next = $row->getAttribute('r') ?? (string) ($number + 1);
            if (! ctype_digit($next) || (int) $next <= $number || (int) $next > 1048576) {
                throw CatalogImportInputException::invalidSheet();
            }
            if (count($rows) > CatalogSheetReader::MAX_ROWS) {
                throw CatalogImportInputException::invalidSheet('sheet_too_large');
            }

            $number = (int) $next;
            $column = -1;
            $rows[$number] = [];
            foreach ($this->element($row)->children($row->namespaceURI)->c as $cell) {
                if (++$cellCount > 100000) {
                    throw CatalogImportInputException::invalidSheet('sheet_too_large');
                }

                // The attributes have no namespace, unlike the elements that children() reads.
                $attributes = $cell->attributes();
                $column = $this->columnIndex((string) $attributes?->r, $column + 1);
                $value = $cell->children($row->namespaceURI);
                $raw = (string) $value->v;
                $rows[$number][$column] = match ((string) $attributes?->t) {
                    's' => ctype_digit($raw) && isset($strings[(int) $raw])
                        ? $strings[(int) $raw] : throw CatalogImportInputException::invalidSheet(),
                    'inlineStr' => $this->text($value->is, $row->namespaceURI),
                    'e', 'b' => '',
                    default => $raw,
                };
            }
        }

        return $rows;
    }

    private function columnIndex(string $reference, int $next): int
    {
        if ($reference === '') {
            return $next;
        }
        if (preg_match('/\A([A-Z]{1,3})[1-9][0-9]*\z/', $reference, $parts) !== 1) {
            throw CatalogImportInputException::invalidSheet();
        }

        $index = 0;
        foreach (str_split($parts[1]) as $letter) {
            $index = $index * 26 + ord($letter) - ord('A') + 1;
        }
        if ($index > 16384) {
            throw CatalogImportInputException::invalidSheet();
        }

        return $index - 1;
    }
}
