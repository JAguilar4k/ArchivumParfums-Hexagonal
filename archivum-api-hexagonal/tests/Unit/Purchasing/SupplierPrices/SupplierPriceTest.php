<?php

declare(strict_types=1);

use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\SupplierPrices\Domain\Entities\SupplierPrice;
use Src\Purchasing\SupplierPrices\Domain\ValueObjects\SupplierPriceId;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;

it('keeps the supplier price for one presentation in whole colones', function () {
    $id = new SupplierPriceId('0192f0c4-0000-7000-9000-000000000001');
    $businessId = new BusinessId('0192f0c4-0000-7000-9000-000000000002');
    $supplierId = new SupplierId('0192f0c4-0000-7000-9000-000000000003');
    $variantId = new PerfumeVariantId('0192f0c4-0000-7000-9000-000000000004');
    $price = SupplierPrice::create($id, $businessId, $supplierId, $variantId, new Colones(9800), 'AR-100');

    expect($price->supplierId)->toBe($supplierId)
        ->and($price->perfumeVariantId)->toBe($variantId)
        ->and($price->cost->amount)->toBe(9800)
        ->and($price->supplierSku)->toBe('AR-100')
        ->and(SupplierPrice::reconstitute($id, $businessId, $supplierId, $variantId, new Colones(9800), 'AR-100'))->toEqual($price)
        ->and(SupplierPrice::create($id, $businessId, $supplierId, $variantId, new Colones(0))->cost->amount)->toBe(0)
        ->and(fn () => SupplierPrice::create($id, $businessId, $supplierId, $variantId, new Colones(-1)))
        ->toThrow(InvalidValueException::class, 'money.colones_negative');
});
