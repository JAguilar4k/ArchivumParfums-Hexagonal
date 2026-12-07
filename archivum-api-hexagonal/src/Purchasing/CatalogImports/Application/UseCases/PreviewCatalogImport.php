<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Application\UseCases;

use Src\Catalog\Perfumes\Application\Contracts\BottleMargin;
use Src\Catalog\Perfumes\Domain\Contracts\PerfumeRepository;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Catalog\Perfumes\Domain\ValueObjects\Brand;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeName;
use Src\Catalog\Perfumes\Domain\ValueObjects\SizeMl;
use Src\Purchasing\CatalogImports\Application\DTOs\PreviewCatalogImportCommand;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportFiles;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportRepository;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogSheetReader;
use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;
use Src\Purchasing\CatalogImports\Domain\Exceptions\CatalogImportInputException;
use Src\Purchasing\SupplierPrices\Domain\Contracts\SupplierPriceRepository;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\ValueObjects\Colones;
use Throwable;

/** @phpstan-import-type Mapping from CatalogImport */
final readonly class PreviewCatalogImport
{
    public function __construct(
        private SupplierRepository $suppliers,
        private CatalogSheetReader $reader,
        private CatalogImportFiles $files,
        private PerfumeRepository $perfumes,
        private SupplierPriceRepository $costs,
        private BottleMargin $margin,
        private CatalogImportRepository $imports,
    ) {}

    public function execute(PreviewCatalogImportCommand $command): CatalogImport
    {
        $supplier = new SupplierId($command->supplierId);
        if ($this->suppliers->findById($supplier) === null) {
            throw CatalogImportInputException::fields(['proveedor_id' => 'purchasing.supplier.not_found']);
        }

        ['extension' => $extension, 'rows' => $sheet] = $this->reader->read($command->sourcePath);
        $headerNumber = array_key_first($sheet);
        if ($headerNumber === null) {
            throw CatalogImportInputException::invalidSheet();
        }

        $columns = $this->columnIndexes($command->mapping, $sheet[$headerNumber]);
        unset($sheet[$headerNumber]);
        $maxCost = Colones::MAX - $this->margin->current()->amount;
        $rows = [];
        $errors = [];
        $seen = [];
        /** @var array<string, Perfume|null> $matches */
        $matches = [];

        foreach ($sheet as $number => $cells) {
            $brand = trim($cells[$columns['brand']] ?? '');
            $name = trim($cells[$columns['name']] ?? '');
            $ml = trim($cells[$columns['ml']] ?? '');
            $cost = trim($cells[$columns['cost']] ?? '');

            $brand = $brand !== '' && mb_strlen($brand) <= Brand::MAX_LENGTH ? $brand : null;
            $name = $name !== '' && mb_strlen($name) <= PerfumeName::MAX_LENGTH ? $name : null;
            $ml = ctype_digit($ml) && (int) $ml >= 1 && (int) $ml <= SizeMl::MAX ? (int) $ml : null;
            $cost = ctype_digit($cost) && (int) $cost <= $maxCost ? (int) $cost : null;

            $rowErrors = [];
            if ($brand === null) {
                $rowErrors['marca'] = 'invalid_brand';
            }
            if ($name === null) {
                $rowErrors['nombre'] = 'invalid_name';
            }
            if ($ml === null) {
                $rowErrors['ml'] = 'invalid_size';
            }
            if ($cost === null) {
                $rowErrors['costo'] = 'invalid_cost';
            }

            $perfumeExists = $variantExists = $costExists = null;
            if ($brand !== null && $name !== null && $ml !== null && $cost !== null) {
                $key = $brand."\0".$name;
                if (isset($seen[$key][$ml])) {
                    $rowErrors['ml'] = 'duplicate_variant';
                } else {
                    $seen[$key][$ml] = true;
                    if (! array_key_exists($key, $matches)) {
                        $matches[$key] = $this->perfumes->findByBrandAndName(new Brand($brand), new PerfumeName($name));
                    }

                    $perfume = $matches[$key];
                    $variant = $perfume?->variantOfSize(new SizeMl($ml));
                    $perfumeExists = $perfume !== null;
                    $variantExists = $variant !== null;
                    $costExists = $variant !== null && $this->costs->has($supplier, $variant->id);
                }
            }

            if ($rowErrors !== []) {
                $errors[$number] = $rowErrors;
            }

            $rows[] = [
                'number' => $number,
                'brand' => $brand,
                'name' => $name,
                'ml' => $ml,
                'cost' => $cost,
                'perfume_exists' => $perfumeExists,
                'variant_exists' => $variantExists,
                'cost_exists' => $costExists,
            ];
        }

        $file = $this->files->store($command->sourcePath, $extension);
        try {
            return $this->imports->savePreview($supplier->value, $file, $command->authorId, $command->mapping, $rows, $errors);
        } catch (Throwable $exception) {
            $this->files->discard($file);

            throw $exception;
        }
    }

    /**
     * @param  Mapping  $mapping
     * @param  array<int, string>  $header
     * @return array{brand: int, name: int, ml: int, cost: int}
     */
    private function columnIndexes(array $mapping, array $header): array
    {
        $header = array_map(trim(...), $header);
        $names = ['brand' => 'marca', 'name' => 'nombre', 'ml' => 'ml', 'cost' => 'costo'];
        $errors = [];
        $indexes = [];

        foreach ($names as $field => $name) {
            $matches = array_keys($header, $mapping[$field], true);
            if (count($matches) !== 1) {
                $errors["columnas.{$name}"] = 'purchasing.catalog_import.unknown_column';

                continue;
            }

            if (in_array($matches[0], $indexes, true)) {
                $errors["columnas.{$name}"] = 'purchasing.catalog_import.reused_column';

                continue;
            }
            $indexes[$field] = $matches[0];
        }

        if ($errors !== []) {
            throw CatalogImportInputException::fields($errors);
        }

        /** @var array{brand: int, name: int, ml: int, cost: int} $indexes */
        return $indexes;
    }
}
