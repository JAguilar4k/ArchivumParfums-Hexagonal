<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Persistence\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Src\Purchasing\Suppliers\Domain\Contracts\SupplierRepository;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;
use Src\Purchasing\Suppliers\Domain\Exceptions\DuplicateSupplierNameException;
use Src\Purchasing\Suppliers\Domain\Exceptions\SupplierNotFoundException;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Purchasing\Suppliers\Infrastructure\Persistence\Models\SupplierModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class EloquentSupplierRepository implements SupplierRepository
{
    public function __construct(private BusinessContext $context) {}

    public function nextId(): SupplierId
    {
        return new SupplierId((string) Str::uuid7());
    }

    public function save(Supplier $supplier): void
    {
        $businessId = $this->context->current();

        if (! $supplier->businessId->equals($businessId)) {
            throw SupplierNotFoundException::create();
        }

        try {
            $this->ofCurrentBusiness()->updateOrCreate(
                ['id' => $supplier->id->value, 'business_id' => $businessId->value],
                [
                    'name' => $supplier->name,
                    'contact_name' => $supplier->contactName,
                    'phone' => $supplier->phone,
                    'email' => $supplier->email,
                    'lead_time_days' => $supplier->leadTimeDays,
                    'notes' => $supplier->notes,
                    'is_active' => $supplier->isActive,
                ],
            );
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains((string) ($exception->errorInfo[2] ?? ''), '"suppliers_business_id_name_unique"')) {
                throw $exception;
            }

            throw new DuplicateSupplierNameException('purchasing.supplier.duplicate_name');
        }
    }

    public function findById(SupplierId $id): ?Supplier
    {
        $model = $this->ofCurrentBusiness()->find($id->value);

        return $model === null ? null : $this->toDomain($model);
    }

    public function findForUpdate(SupplierId $id): ?Supplier
    {
        $model = $this->ofCurrentBusiness()->lockForUpdate()->find($id->value);

        return $model === null ? null : $this->toDomain($model);
    }

    public function page(int $page, int $perPage): array
    {
        $rows = $this->ofCurrentBusiness()->orderBy('name')->paginate($perPage, ['*'], 'pagina', $page);

        return [
            'items' => array_values($rows->getCollection()->map($this->toDomain(...))->all()),
            'total' => $rows->total(),
        ];
    }

    /** @return Builder<SupplierModel> */
    private function ofCurrentBusiness(): Builder
    {
        return SupplierModel::query()->where('business_id', $this->context->current()->value);
    }

    private function toDomain(SupplierModel $model): Supplier
    {
        return Supplier::reconstitute(
            new SupplierId($model->id),
            new BusinessId($model->business_id),
            $model->name,
            $model->contact_name,
            $model->phone,
            $model->email,
            $model->lead_time_days,
            $model->notes,
            $model->is_active,
        );
    }
}
