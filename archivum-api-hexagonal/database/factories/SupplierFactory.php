<?php

declare(strict_types=1);

namespace Database\Factories;

use Database\Factories\Concerns\CreatesRowsOfABusiness;
use Illuminate\Database\Eloquent\Factories\Factory;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;
use Src\Purchasing\Suppliers\Infrastructure\Persistence\Models\SupplierModel;

/** @extends Factory<SupplierModel> */
final class SupplierFactory extends Factory
{
    use CreatesRowsOfABusiness;

    protected $model = SupplierModel::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'business_id' => BusinessModel::factory(),
            'name' => fake()->company(),
            'lead_time_days' => Supplier::DEFAULT_LEAD_TIME_DAYS,
            'is_active' => true,
        ];
    }
}
