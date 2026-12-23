<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Src\Catalog\Perfumes\Application\Contracts\PerfumeVariantPrices;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Catalog\Showcase\Infrastructure\Cache\CachedShowcaseReader;
use Src\Decants\Bottles\Infrastructure\Persistence\Models\DecantBottleModel;
use Src\Decants\Bottles\Infrastructure\Persistence\Repositories\PostgresMlReservation;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;
use Src\Shared\Infrastructure\Cache\CatalogVersion;
use Src\Shared\Infrastructure\Console\PruneCacheCommand;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\TwoBusinesses;
use Tests\Support\Catalog\FixedBusinessContext;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\artisan;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

pest()->use(RefreshDatabaseAsOwner::class);

/** What a visitor reads of the showcase of a store. */
function readShowcase(string $path = '/perfumes', string $slug = TwoBusinesses::FIRST): mixed
{
    return getJson("/api/v1/tiendas/{$slug}{$path}")->assertOk()->json();
}

/**
 * The tables of the showcase the operation queries.
 *
 * @return list<string>
 */
function catalogQueries(Closure $operation): array
{
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (preg_match('/\b(perfumes|perfume_variants|perfume_notes|perfume_tags|decant_bottles)\b/', $query->sql) === 1) {
            $queries[] = $query->sql;
        }
    });
    $operation();

    return $queries;
}

/**
 * A perfume of the first store with an open bottle, and a presentation without a manual price.
 *
 * @return array{perfume: Perfume, bottle: string, business: string}
 */
function cachedScenario(): array
{
    Storage::fake('public');
    TwoBusinesses::create();
    $business = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $perfume = StoredPerfumes::create($business, variants: [[50, 20000, null], [100, 30000, 30000]]);
    $bottle = app(BusinessTransaction::class)->run($business, fn (): string => DecantBottleModel::factory()
        ->forPresentation($business, $perfume->variants[1]->id->value, 100)->create(['remaining_ml' => 10])->id);

    return ['perfume' => $perfume, 'bottle' => $bottle, 'business' => $business];
}

/** Move milliliters of the bottle through the port every operation uses. */
function moveMl(string $business, Closure $operation): void
{
    app(BusinessTransaction::class)->run($business, fn (): mixed => $operation(new PostgresMlReservation(new FixedBusinessContext(new BusinessId($business)))));
}

/** @return list<int> The decant sizes the detail offers. */
function decantSizes(string $perfume): array
{
    return array_column((array) data_get(readShowcase("/perfumes/{$perfume}"), 'data.decants'), 'ml');
}

it('answers the same without reading the catalog again', function (string $store) {
    config(['cache.default' => $store]);
    $id = cachedScenario()['perfume']->id->value;

    foreach (['/perfumes?orden=precio_asc&nota=Oud', "/perfumes/{$id}", '/notas', '/ocasiones'] as $path) {
        $first = null;
        expect(catalogQueries(function () use (&$first, $path): void {
            $first = readShowcase($path);
        }))->not->toBe([]);

        $second = null;
        expect(catalogQueries(function () use (&$second, $path): void {
            $second = readShowcase($path);
        }))->toBe([])
            ->and($second)->toBe($first);
    }
})->with(['array', 'database']);

it('keeps an answer per filter and page, whatever the case of the text', function () {
    cachedScenario();
    readShowcase('/perfumes?texto=oud');

    expect(catalogQueries(fn () => readShowcase('/perfumes?texto=OUD&pagina=1')))->toBe([])
        ->and(catalogQueries(fn () => readShowcase('/perfumes?texto=oud&pagina=2')))->not->toBe([])
        ->and(catalogQueries(fn () => readShowcase('/perfumes?texto=ou')))->not->toBe([])
        ->and(catalogQueries(fn () => readShowcase('/perfumes?texto=oud&precio_maximo=1')))->not->toBe([]);
});

it('shows a change of the catalog in the next answer', function (Closure $change, string $path, Closure $visible) {
    $scenario = cachedScenario();
    $path = str_replace('{perfume}', $scenario['perfume']->id->value, $path);
    $response = fn (): mixed => getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.$path)->json();
    expect($visible($response()))->toBeFalse();

    TwoBusinesses::actAsOwnerOf(TwoBusinesses::FIRST);
    $change($scenario);

    expect($visible($response()))->toBeTrue();
})->with([
    'a new perfume' => [
        function (array $scenario): void {
            $id = postJson('/api/v1/panel/perfumes', ['marca' => 'Dior', 'nombre' => 'Sauvage'])->assertCreated()->json('data.id');
            assert(is_string($id));
            postJson("/api/v1/panel/perfumes/{$id}/presentaciones", ['ml' => 100, 'precio_manual' => 90000])->assertCreated();
        },
        '/perfumes', fn (mixed $page): bool => in_array('Sauvage', array_column((array) data_get($page, 'data'), 'nombre'), true),
    ],
    'an edited perfume' => [
        fn (array $scenario) => patchJson("/api/v1/panel/perfumes/{$scenario['perfume']->id->value}", ['nombre' => 'Otro nombre'])->assertOk(),
        '/perfumes/{perfume}', fn (mixed $detail): bool => data_get($detail, 'data.nombre') === 'Otro nombre',
    ],
    'a perfume that is no longer sold' => [
        fn (array $scenario) => patchJson("/api/v1/panel/perfumes/{$scenario['perfume']->id->value}", ['activo' => false])->assertOk(),
        '/perfumes', fn (mixed $page): bool => data_get($page, 'data') === [],
    ],
    'a new price' => [
        fn (array $scenario) => patchJson("/api/v1/panel/perfumes/{$scenario['perfume']->id->value}/presentaciones/{$scenario['perfume']->variants[1]->id->value}", ['precio_manual' => 45000])->assertOk(),
        '/perfumes/{perfume}', fn (mixed $detail): bool => in_array(45000, array_column((array) data_get($detail, 'data.presentaciones'), 'precio_venta'), true),
    ],
    'a presentation that is no longer sold' => [
        fn (array $scenario) => patchJson("/api/v1/panel/perfumes/{$scenario['perfume']->id->value}/presentaciones/{$scenario['perfume']->variants[1]->id->value}", ['activa' => false])->assertOk(),
        '/perfumes/{perfume}', fn (mixed $detail): bool => array_column((array) data_get($detail, 'data.presentaciones'), 'ml') === [50],
    ],
    'the prices recalculated after a new margin or cost' => [
        fn (array $scenario) => app(BusinessTransaction::class)->run($scenario['business'], fn (): int => app(PerfumeVariantPrices::class)
            ->recalculateWithoutManualPrice(new BusinessId($scenario['business']), fn (): Colones => new Colones(21000))),
        '/perfumes/{perfume}', fn (mixed $detail): bool => in_array(21000, array_column((array) data_get($detail, 'data.presentaciones'), 'precio_venta'), true),
    ],
    'the decant sizes of the store' => [
        fn (array $scenario) => patchJson('/api/v1/panel/tienda', ['ajustes' => ['tamanos_decant_ml' => [7]]])->assertOk(),
        '/perfumes/{perfume}', fn (mixed $detail): bool => array_column((array) data_get($detail, 'data.decants'), 'ml') === [7],
    ],
    'a new bottle' => [
        fn (array $scenario) => postJson('/api/v1/panel/botellas', ['presentacion_id' => $scenario['perfume']->variants[0]->id->value, 'abierta_en' => '2026-11-02'])->assertCreated(),
        '/perfumes/{perfume}', fn (mixed $detail): bool => count(array_unique(array_column((array) data_get($detail, 'data.decants'), 'botella_id'))) === 2,
    ],
    'an adjusted bottle' => [
        fn (array $scenario) => postJson("/api/v1/panel/botellas/{$scenario['bottle']}/ajustes", ['ml' => -10, 'motivo' => 'Se derramó'])->assertCreated(),
        '/perfumes/{perfume}', fn (mixed $detail): bool => data_get($detail, 'data.decants') === [],
    ],
]);

it('takes the decants away with the last milliliters and gives them back', function () {
    ['perfume' => $perfume, 'bottle' => $bottle, 'business' => $business] = cachedScenario();
    $id = $perfume->id->value;
    $offered = decantSizes($id);

    moveMl($business, fn (PostgresMlReservation $stock) => $stock->reserve($bottle, 10));
    expect($offered)->not->toBe([])
        ->and(decantSizes($id))->toBe([]);

    moveMl($business, fn (PostgresMlReservation $stock) => $stock->release($bottle, 10));
    expect(decantSizes($id))->toBe($offered);

    moveMl($business, fn (PostgresMlReservation $stock) => $stock->reserve($bottle, 10));
    decantSizes($id);
    $version = CatalogVersion::of($business);
    moveMl($business, fn (PostgresMlReservation $stock) => $stock->consume($bottle, 10));
    expect(CatalogVersion::of($business))->not->toBe($version);
});

it('changes the version only once the write commits', function () {
    ['bottle' => $bottle, 'business' => $business] = cachedScenario();
    $version = CatalogVersion::of($business);

    moveMl($business, function (PostgresMlReservation $stock) use ($bottle, $business, $version): void {
        $stock->reserve($bottle, 5);
        expect(CatalogVersion::of($business))->toBe($version);
    });
    $committed = CatalogVersion::of($business);

    try {
        moveMl($business, function (PostgresMlReservation $stock) use ($bottle): never {
            $stock->reserve($bottle, 5);

            throw new RuntimeException('The operation fails.');
        });
    } catch (RuntimeException) {
        // The reservation rolled back, so the showcase did not change.
    }

    expect($committed)->not->toBe($version)
        ->and(CatalogVersion::of($business))->toBe($committed);
});

it('never reads nor invalidates the cache of another store', function () {
    ['perfume' => $perfume] = cachedScenario();
    $second = TwoBusinesses::idOf(TwoBusinesses::SECOND);
    StoredPerfumes::create($second, 'Byredo', 'Gypsy Water', variants: [[100, 150000, 150000]]);

    expect(array_column((array) data_get(readShowcase(), 'data'), 'nombre'))->toBe(['Oud Wood'])
        ->and(array_column((array) data_get(readShowcase(slug: TwoBusinesses::SECOND), 'data'), 'nombre'))->toBe(['Gypsy Water']);
    readShowcase("/perfumes/{$perfume->id->value}");
    getJson('/api/v1/tiendas/'.TwoBusinesses::SECOND."/perfumes/{$perfume->id->value}")->assertNotFound();

    TwoBusinesses::actAsOwnerOf(TwoBusinesses::FIRST);
    patchJson("/api/v1/panel/perfumes/{$perfume->id->value}", ['nombre' => 'Otro nombre'])->assertOk();

    expect(catalogQueries(fn () => readShowcase(slug: TwoBusinesses::SECOND)))->toBe([])
        ->and(catalogQueries(fn () => readShowcase()))->not->toBe([]);
});

it('reads the database when the cache fails, and the catalog can still change', function () {
    $id = cachedScenario()['perfume']->id->value;
    // The database store shares the transaction of the request, so its failure is the one that could break it.
    config(['cache.default' => 'database', 'cache.stores.database.table' => 'a_table_that_does_not_exist']);
    Cache::purge('database');

    expect(data_get(readShowcase("/perfumes/{$id}"), 'data.nombre'))->toBe('Oud Wood');

    app(BusinessTransaction::class)->run(TwoBusinesses::idOf(TwoBusinesses::FIRST), fn () => CatalogVersion::changed(TwoBusinesses::idOf(TwoBusinesses::FIRST)));
    expect(data_get(readShowcase(), 'data.0.nombre'))->toBe('Oud Wood');
});

it('reads the catalog again when the stored answer has another shape', function () {
    ['perfume' => $perfume, 'business' => $business] = cachedScenario();
    $answer = readShowcase("/perfumes/{$perfume->id->value}");
    $key = implode(':', ['showcase', $business, CatalogVersion::of($business), 'perfume', hash('xxh128', (string) json_encode([$perfume->id->value]))]);
    expect(Cache::get($key))->toBeArray();
    Cache::put($key, ['id' => $perfume->id->value, 'field_of_an_old_release' => 1], 60);

    expect(readShowcase("/perfumes/{$perfume->id->value}"))->toBe($answer);
});

it('does not keep the perfumes it does not find', function () {
    cachedScenario();
    $url = '/api/v1/tiendas/'.TwoBusinesses::FIRST.'/perfumes/0199a000-0000-7000-8000-000000000001';
    getJson($url)->assertNotFound();

    expect(catalogQueries(fn () => getJson($url)->assertNotFound()))->not->toBe([]);
});

it('deletes the expired answers and nothing else', function () {
    config(['cache.default' => 'database']);
    ['business' => $business] = cachedScenario();
    app(BusinessTransaction::class)->run($business, fn () => CatalogVersion::changed($business));
    $version = CatalogVersion::of($business);
    readShowcase();
    travel(CachedShowcaseReader::SECONDS + 1)->seconds();
    readShowcase('/notas');
    $keys = fn (): int => DB::table('cache')->where('key', 'like', "%showcase:{$business}:%")->count();
    expect($keys())->toBe(2);

    artisan(PruneCacheCommand::class);

    expect($keys())->toBe(1)
        ->and(CatalogVersion::of($business))->toBe($version);
});
