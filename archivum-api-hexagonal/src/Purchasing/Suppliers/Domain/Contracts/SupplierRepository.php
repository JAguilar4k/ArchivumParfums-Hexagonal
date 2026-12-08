<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Domain\Contracts;

use Src\Purchasing\Suppliers\Domain\Entities\Supplier;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;

interface SupplierRepository
{
    public function nextId(): SupplierId;

    public function save(Supplier $supplier): void;

    public function findById(SupplierId $id): ?Supplier;

    public function findForUpdate(SupplierId $id): ?Supplier;

    /** @return array{items: list<Supplier>, total: int} */
    public function page(int $page, int $perPage): array;
}
