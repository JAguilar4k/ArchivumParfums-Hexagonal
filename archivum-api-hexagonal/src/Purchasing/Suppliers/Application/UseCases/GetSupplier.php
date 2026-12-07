<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\UseCases;

use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;
use Src\Purchasing\Suppliers\Domain\Exceptions\SupplierNotFoundException;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;

final readonly class GetSupplier
{
    public function __construct(private SupplierRepository $suppliers) {}

    public function execute(string $supplierId): Supplier
    {
        return $this->suppliers->findById(new SupplierId($supplierId))
            ?? throw SupplierNotFoundException::create();
    }
}
