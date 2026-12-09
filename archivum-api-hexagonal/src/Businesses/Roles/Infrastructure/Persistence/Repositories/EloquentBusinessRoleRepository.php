<?php

declare(strict_types=1);

namespace Src\Businesses\Roles\Infrastructure\Persistence\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Businesses\Roles\Domain\Contracts\BusinessRoleRepository;
use Src\Businesses\Roles\Domain\Entities\BusinessRole;
use Src\Businesses\Roles\Domain\Exceptions\BusinessRoleConflictException;
use Src\Businesses\Roles\Infrastructure\Persistence\Models\BusinessRoleModel;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\UserId;

final readonly class EloquentBusinessRoleRepository implements BusinessRoleRepository
{
    public function nextId(): string
    {
        return (string) Str::uuid7();
    }

    public function all(BusinessId $businessId): array
    {
        return array_values($this->forBusiness($businessId)->orderBy('name')->get()->map($this->toRole(...))->all());
    }

    public function find(BusinessId $businessId, string $id): ?BusinessRole
    {
        $row = $this->forBusiness($businessId)->whereKey($id)->first();

        return $row === null ? null : $this->toRole($row);
    }

    public function findByName(BusinessId $businessId, string $name): ?BusinessRole
    {
        $row = $this->forBusiness($businessId)->where('name', $name)->first();

        return $row === null ? null : $this->toRole($row);
    }

    public function save(BusinessRole $role): void
    {
        try {
            DB::transaction(fn () => BusinessRoleModel::query()->updateOrCreate(
                ['id' => $role->id, 'business_id' => $role->businessId->value],
                ['name' => $role->name, 'abilities' => '{'.implode(',', $role->abilities).'}'],
            ));
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRoleConflictException('roles.name_taken');
        }
    }

    public function assignedAccounts(BusinessRole $role): array
    {
        $users = DB::table('members')->where('business_id', $role->businessId->value)
            ->where('business_role_id', $role->id)->orderBy('user_id')->pluck('user_id')
            ->map(fn (string $id): UserId => new UserId($id))->all();

        return array_values($users);
    }

    public function delete(BusinessRole $role): void
    {
        try {
            DB::transaction(fn () => $this->forBusiness($role->businessId)->whereKey($role->id)->delete());
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23503') {
                throw $exception;
            }

            throw new BusinessRoleConflictException('roles.assigned');
        }
    }

    /** @return Builder<BusinessRoleModel> */
    private function forBusiness(BusinessId $businessId): Builder
    {
        return BusinessRoleModel::query()->where('business_id', $businessId->value);
    }

    private function toRole(BusinessRoleModel $row): BusinessRole
    {
        // The CHECK restricts the array to keys that PostgreSQL renders without quoting.
        return BusinessRole::reconstitute($row->id, new BusinessId($row->business_id), $row->name, explode(',', trim($row->abilities, '{}')));
    }
}
