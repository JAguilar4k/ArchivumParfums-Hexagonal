<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Src\Purchasing\Suppliers\Domain\Entities\Supplier;
use Src\Purchasing\Suppliers\Infrastructure\Persistence\Models\SupplierModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final class SupplierDemoSeeder extends Seeder
{
    public function run(BusinessTransaction $transaction): void
    {
        foreach ([BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID, BusinessesSeeder::DEMO_ESENCIAS_DEL_NORTE_ID] as $businessId) {
            $transaction->run($businessId, function () use ($businessId): void {
                SupplierModel::query()->firstOrCreate([
                    'business_id' => $businessId,
                    'name' => 'Distribuidora Aromas de Muestra',
                ], [
                    'contact_name' => 'Andrea Ejemplo',
                    'phone' => '+1 202-555-0146',
                    'email' => 'andrea@proveedores.test',
                    'lead_time_days' => Supplier::DEFAULT_LEAD_TIME_DAYS,
                    'notes' => 'Proveedor ficticio para la demostración.',
                    'is_active' => true,
                ]);
            });
        }
    }
}
