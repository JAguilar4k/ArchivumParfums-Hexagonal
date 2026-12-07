<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\UseCases;

use Src\Purchasing\Suppliers\Application\DTOs\RegisterSupplierCommand;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class RegisterSupplier
{
    public function __construct(
        private SupplierRepository $suppliers,
        private BusinessContext $context,
        private TransactionRunner $transaction,
    ) {}

    public function execute(RegisterSupplierCommand $command): Supplier
    {
        return $this->transaction->run(function () use ($command): Supplier {
            $supplier = Supplier::create(
                $this->suppliers->nextId(),
                $this->context->current(),
                $command->name,
                $command->contactName,
                $command->phone,
                $command->email,
                $command->leadTimeDays ?? Supplier::DEFAULT_LEAD_TIME_DAYS,
                $command->notes,
            );

            $this->suppliers->save($supplier);

            return $supplier;
        });
    }
}
