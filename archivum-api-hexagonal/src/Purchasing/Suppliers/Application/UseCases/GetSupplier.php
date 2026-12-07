<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\UseCases;

use Src\Purchasing\Suppliers\Application\Contracts\SupplierBalances;
use Src\Purchasing\Suppliers\Application\DTOs\SupplierBalance;
use Src\Purchasing\Suppliers\Application\DTOs\SupplierWithBalance;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\Exceptions\SupplierNotFoundException;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;

final readonly class GetSupplier
{
    public function __construct(private SupplierRepository $suppliers, private SupplierBalances $balances) {}

    public function execute(string $supplierId): SupplierWithBalance
    {
        $supplier = $this->suppliers->findById(new SupplierId($supplierId))
            ?? throw SupplierNotFoundException::create();

        return new SupplierWithBalance($supplier, $this->balances->of([$supplierId])[$supplierId] ?? new SupplierBalance);
    }
}
