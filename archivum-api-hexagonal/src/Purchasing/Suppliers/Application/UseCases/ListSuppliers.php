<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\UseCases;

use Src\Purchasing\Suppliers\Application\Contracts\SupplierBalances;
use Src\Purchasing\Suppliers\Application\DTOs\SupplierBalance;
use Src\Purchasing\Suppliers\Application\DTOs\SupplierPage;
use Src\Purchasing\Suppliers\Application\DTOs\SupplierWithBalance;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;

final readonly class ListSuppliers
{
    public function __construct(private SupplierRepository $suppliers, private SupplierBalances $balances) {}

    public function execute(int $page, int $perPage): SupplierPage
    {
        $result = $this->suppliers->page($page, $perPage);

        $balances = $this->balances->of(array_map(fn (Supplier $supplier): string => $supplier->id->value, $result['items']));
        $items = array_map(
            fn (Supplier $supplier): SupplierWithBalance => new SupplierWithBalance($supplier, $balances[$supplier->id->value] ?? new SupplierBalance),
            $result['items'],
        );

        return new SupplierPage($items, $result['total'], $page, $perPage);
    }
}
