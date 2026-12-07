<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\UseCases;

use Src\Purchasing\Suppliers\Application\DTOs\SupplierPage;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;

final readonly class ListSuppliers
{
    public function __construct(private SupplierRepository $suppliers) {}

    public function execute(int $page, int $perPage): SupplierPage
    {
        $result = $this->suppliers->page($page, $perPage);

        return new SupplierPage($result['items'], $result['total'], $page, $perPage);
    }
}
