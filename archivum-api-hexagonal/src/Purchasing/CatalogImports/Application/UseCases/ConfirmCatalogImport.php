<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Application\UseCases;

use Src\Businesses\Profile\Domain\Contracts\BusinessRepository;
use Src\Catalog\Perfumes\Application\Contracts\BottleMargin;
use Src\Catalog\Perfumes\Domain\Contracts\PerfumeRepository;
use Src\Catalog\Perfumes\Domain\Contracts\VariantCost;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Catalog\Perfumes\Domain\ValueObjects\Brand;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeDetails;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeName;
use Src\Catalog\Perfumes\Domain\ValueObjects\SizeMl;
use Src\Purchasing\CatalogImports\Domain\Contracts\CatalogImportRepository;
use Src\Purchasing\CatalogImports\Domain\Entities\CatalogImport;
use Src\Purchasing\CatalogImports\Domain\Exceptions\CatalogImportConflictException;
use Src\Purchasing\SupplierPrices\Domain\Contracts\SupplierPriceRepository;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\Colones;

/** @phpstan-import-type Counts from CatalogImport */
final readonly class ConfirmCatalogImport
{
    public function __construct(
        private GetCatalogImport $getImport,
        private CatalogImportRepository $imports,
        private PerfumeRepository $perfumes,
        private SupplierPriceRepository $costs,
        private BusinessRepository $businesses,
        private BusinessContext $context,
        private VariantCost $baseCost,
        private BottleMargin $margin,
        private TransactionRunner $transaction,
    ) {}

    /** @return Counts */
    public function execute(string $id): array
    {
        return $this->transaction->run(function () use ($id): array {
            $import = $this->getImport->execute($id);
            if (! $this->imports->markConfirmed($id)) {
                throw new CatalogImportConflictException('purchasing.catalog_import.already_confirmed');
            }

            $business = $this->context->current();
            // Serialize confirmations for the store, including when two sheets introduce the same perfume.
            $this->businesses->findForUpdate($business);
            $margin = $this->margin->current();
            $supplier = new SupplierId($import->supplierId);
            $stats = [
                'perfumes_created' => 0, 'perfumes_updated' => 0,
                'variants_created' => 0, 'variants_updated' => 0,
                'costs_created' => 0, 'costs_updated' => 0,
            ];
            $groups = [];
            foreach ($import->rows as $row) {
                if (! isset($import->errors[$row['number']])
                    && $row['brand'] !== null && $row['name'] !== null && $row['ml'] !== null && $row['cost'] !== null) {
                    $groups[$row['brand']."\0".$row['name']][] = $row;
                }
            }

            // Take aggregate locks in the same order regardless of the row order in the file.
            ksort($groups, SORT_STRING);
            foreach ($groups as $rows) {
                $brand = new Brand($rows[0]['brand']);
                $name = new PerfumeName($rows[0]['name']);
                $perfume = $this->perfumes->findByBrandAndName($brand, $name, lock: true);

                if ($perfume === null) {
                    $perfume = Perfume::create($this->perfumes->nextId(), $business, $brand, $name, PerfumeDetails::empty());
                    $perfume->deactivate();
                    $stats['perfumes_created']++;
                } else {
                    $stats['perfumes_updated']++;
                }

                $prices = [];
                foreach ($rows as $row) {
                    $size = new SizeMl($row['ml']);
                    $cost = new Colones($row['cost']);
                    $variant = $perfume->variantOfSize($size);
                    if ($variant === null) {
                        $variantId = $this->perfumes->nextVariantId();
                        $perfume->addVariant($variantId, $size, null, null);
                        $stats['variants_created']++;
                    } else {
                        $variantId = $variant->id;
                        $stats['variants_updated']++;
                    }

                    $prices[] = [$variantId, $cost];
                }

                $this->perfumes->save($perfume);
                foreach ($prices as [$variantId, $cost]) {
                    if ($this->costs->has($supplier, $variantId)) {
                        $stats['costs_updated']++;
                    } else {
                        $stats['costs_created']++;
                    }
                    $this->costs->put($supplier, $variantId, $cost);
                }

                // The costs are in, so the cheapest one of each presentation gives its sale price (R2).
                foreach ($prices as [$variantId]) {
                    $base = $this->baseCost->costOf($variantId);
                    if ($base !== null && $base->amount > Colones::MAX - $margin->amount && $perfume->variant($variantId)->manualPrice === null) {
                        throw new CatalogImportConflictException('purchasing.catalog_import.price_out_of_range');
                    }
                    $perfume->priceVariant($variantId, $base, $margin);
                }
                $this->perfumes->save($perfume);
            }

            $this->imports->saveStats($id, $stats);

            return $stats;
        });
    }
}
