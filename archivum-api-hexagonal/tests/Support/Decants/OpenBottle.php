<?php

declare(strict_types=1);

namespace Tests\Support\Decants;

use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeVariantModel;
use Src\Decants\Bottles\Infrastructure\Persistence\Models\DecantBottleModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

/** Perfumes of a store with a bottle of decants, as booking a trial asks for (R12). */
final class OpenBottle
{
    /** A new perfume of the store with an open bottle of 100 ml. */
    public static function ofNewPerfume(string $businessId): string
    {
        $perfumeId = (string) PerfumeModel::factory()->create(['business_id' => $businessId])->getKey();
        self::of($businessId, $perfumeId);

        return $perfumeId;
    }

    /** @param  array<string, mixed>  $state */
    public static function of(string $businessId, string $perfumeId, array $state = []): void
    {
        $variantId = new BusinessTransaction()->run($businessId, fn (): string => (string) PerfumeVariantModel::query()->create([
            'business_id' => $businessId, 'perfume_id' => $perfumeId, 'size_ml' => 100,
            'sale_price' => 10000, 'sale_price_override' => 10000, 'is_active' => true,
        ])->getKey());

        DecantBottleModel::factory()->forPresentation($businessId, $variantId, 100)->create($state);
    }
}
