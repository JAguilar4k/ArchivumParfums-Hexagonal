<?php

declare(strict_types=1);

use Database\Seeders\BottlesDemoSeeder;
use Database\Seeders\BusinessesSeeder;
use Database\Seeders\CatalogDemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Sales\Orders\Infrastructure\Persistence\Models\OrderLineModel;
use Src\Sales\Orders\Infrastructure\Persistence\Models\OrderModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

pest()->use(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

beforeEach(function () {
    config(['archivum.demo_password' => 'clave-de-demostracion']);
});

/**
 * Name and active flag of every perfume of a business, with how many presentations and bottles it keeps.
 *
 * @return array<string, array{bool, int, int}>
 */
function demoCatalogOf(string $businessId): array
{
    app(BusinessTransaction::class)->scope($businessId);

    return DB::table('perfumes')->orderBy('name')->get(['id', 'name', 'is_active'])->mapWithKeys(fn (object $perfume): array => [
        $perfume->name => [
            (bool) $perfume->is_active,
            DB::table('perfume_variants')->where('perfume_id', $perfume->id)->where('is_active', true)->count(),
            DB::table('decant_bottles')->join('perfume_variants', 'perfume_variants.id', '=', 'decant_bottles.perfume_variant_id')
                ->where('perfume_variants.perfume_id', $perfume->id)->count(),
        ],
    ])->all();
}

it('lists the fictitious perfumes without writing, then deletes them in every store and keeps the real catalog', function () {
    seed();
    StoredPerfumes::create(BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID, 'Lattafa', 'Khamrah', 'EDP', variants: [[100, 30000, 30000]]);
    $first = BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID;
    $second = BusinessesSeeder::DEMO_ESENCIAS_DEL_NORTE_ID;
    $before = [demoCatalogOf($first), demoCatalogOf($second)];

    expect(array_keys($before[0]))->toBe(['Alba de Azahar', 'Khamrah', 'Oud Nocturno', 'Sal Marina', 'Tabaco Dulce'])
        ->and(array_keys($before[1]))->toBe(['Café y Vainilla', 'Cedro y Bruma', 'Jardín de Orquídeas']);

    expect(Artisan::call('archivum:quitar-perfumes-de-prueba', ['--dry-run' => true]))->toBe(0);
    $output = Artisan::output();
    expect(str_contains($output, 'Khamrah'))->toBeFalse();
    expect($output)->toContain(
        'Revisa los cambios previstos. Esta ejecución no guarda cambios.',
        "Tienda {$first} · Maison Noctis Oud Nocturno EDP → se borra",
        "Tienda {$second} · Flora Quesada Jardín de Orquídeas EDT → se borra",
        'Perfumes de prueba: 7 por borrar y 0 por desactivar.',
    );
    expect([demoCatalogOf($first), demoCatalogOf($second)])->toBe($before);

    expect(Artisan::call('archivum:quitar-perfumes-de-prueba'))->toBe(0);
    expect(Artisan::output())->toContain('Perfumes de prueba: 7 borrados y 0 desactivados.');
    expect(demoCatalogOf($first))->toBe(['Khamrah' => [true, 1, 0]])
        ->and(demoCatalogOf($second))->toBe([]);

    app(BusinessTransaction::class)->scope($first);
    expect(DB::table('perfume_notes')->whereIn('note', ['Neroli', 'Sal', 'Tabaco'])->count())->toBe(0)
        ->and(DB::table('perfume_tags')->whereIn('value', ['Boda', 'Playa', 'Cita'])->count())->toBe(0);

    expect(Artisan::call('archivum:quitar-perfumes-de-prueba'))->toBe(0);
    expect(Artisan::output())->toContain('No hay perfumes de prueba en ninguna tienda.');
});

it('deactivates a fictitious perfume that an order uses, so the order keeps its history and the showcase hides it', function () {
    seed();
    $businessId = BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID;
    $this->scopeQueriesTo($businessId);
    $variantId = (string) DB::table('perfume_variants')->join('perfumes', 'perfumes.id', '=', 'perfume_variants.perfume_id')
        ->where('perfumes.name', 'Oud Nocturno')->orderBy('perfume_variants.size_ml')->value('perfume_variants.id');
    $order = OrderModel::factory()->create(['business_id' => $businessId, 'customer_id' => (string) DB::table('customers')->value('id')]);
    OrderLineModel::query()->create(['id' => (string) Str::uuid7(), 'business_id' => $businessId, 'order_id' => $order->id,
        'kind' => 'bottle', 'perfume_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 34000, 'status' => 'pending']);

    expect(Artisan::call('archivum:quitar-perfumes-de-prueba'))->toBe(0);
    expect(Artisan::output())->toContain(
        "Tienda {$businessId} · Maison Noctis Oud Nocturno EDP → se desactiva",
        'Perfumes de prueba: 6 borrados y 1 desactivados.',
    );
    expect(demoCatalogOf($businessId))->toBe(['Oud Nocturno' => [false, 0, 2]]);

    $this->scopeQueriesTo($businessId);
    expect(DB::table('order_lines')->where('perfume_variant_id', $variantId)->count())->toBe(1);
    getJson('/api/v1/tiendas/archivumparfums/perfumes')->assertOk()->assertJsonCount(0, 'data');

    expect(Artisan::call('archivum:quitar-perfumes-de-prueba'))->toBe(0);
    expect(Artisan::output())->toContain('No hay perfumes de prueba en ninguna tienda.');
});

it('never seeds the fictitious perfumes or bottles in production', function () {
    seed(BusinessesSeeder::class);
    app()['env'] = 'production';

    try {
        new CatalogDemoSeeder()->run();
        new BottlesDemoSeeder()->run();
    } finally {
        app()['env'] = 'testing';
    }

    expect(demoCatalogOf(BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID))->toBe([])
        ->and(demoCatalogOf(BusinessesSeeder::DEMO_ESENCIAS_DEL_NORTE_ID))->toBe([]);
});
