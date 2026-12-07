<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Application\UseCases;

use Src\Purchasing\Suppliers\Application\DTOs\UpdateSupplierCommand;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;
use Src\Purchasing\Suppliers\Domain\Exceptions\SupplierNotFoundException;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class UpdateSupplier
{
    public function __construct(private SupplierRepository $suppliers, private TransactionRunner $transaction) {}

    public function execute(UpdateSupplierCommand $command): Supplier
    {
        return $this->transaction->run(function () use ($command): Supplier {
            $supplier = $this->suppliers->findForUpdate(new SupplierId($command->supplierId))
                ?? throw SupplierNotFoundException::create();

            $changes = $command->changes;
            $supplier->updateDetails(
                $changes['name'] ?? $supplier->name,
                array_key_exists('contact_name', $changes) ? $changes['contact_name'] : $supplier->contactName,
                array_key_exists('phone', $changes) ? $changes['phone'] : $supplier->phone,
                array_key_exists('email', $changes) ? $changes['email'] : $supplier->email,
                $changes['lead_time_days'] ?? $supplier->leadTimeDays,
                array_key_exists('notes', $changes) ? $changes['notes'] : $supplier->notes,
            );

            if (isset($changes['is_active'])) {
                $changes['is_active'] ? $supplier->activate() : $supplier->deactivate();
            }

            $this->suppliers->save($supplier);

            return $supplier;
        });
    }
}
