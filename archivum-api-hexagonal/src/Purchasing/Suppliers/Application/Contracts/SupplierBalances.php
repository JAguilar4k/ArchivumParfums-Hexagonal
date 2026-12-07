<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\Contracts;

use Src\Purchasing\Suppliers\Application\DTOs\SupplierBalance;

interface SupplierBalances
{
    /**
     * What the store expects from its suppliers, paid them and owes them (R43). A supplier without orders is not there.
     *
     * @param  list<string>  $supplierIds
     * @return array<string, SupplierBalance>
     */
    public function of(array $supplierIds): array;
}
