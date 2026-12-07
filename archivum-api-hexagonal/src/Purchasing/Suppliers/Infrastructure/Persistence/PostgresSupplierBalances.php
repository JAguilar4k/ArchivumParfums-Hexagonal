<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Src\Purchasing\Suppliers\Application\Contracts\SupplierBalances;
use Src\Purchasing\Suppliers\Application\DTOs\SupplierBalance;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class PostgresSupplierBalances implements SupplierBalances
{
    public function __construct(private BusinessContext $business) {}

    public function of(array $supplierIds): array
    {
        $balances = [];
        $rows = DB::table('v_supplier_purchase_balances')
            ->where('business_id', $this->business->current()->value)
            ->whereIn('supplier_id', $supplierIds)
            ->get();

        foreach ($rows as $row) {
            $balances[(string) $row->supplier_id] = new SupplierBalance((int) $row->incoming_orders, (int) $row->paid, (int) $row->payable);
        }

        return $balances;
    }
}
