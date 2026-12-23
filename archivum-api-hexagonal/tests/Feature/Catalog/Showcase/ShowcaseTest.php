<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Src\Catalog\Perfumes\Domain\ValueObjects\Climate;
use Src\Catalog\Perfumes\Domain\ValueObjects\NoteLayer;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeNote;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeTag;
use Src\Catalog\Perfumes\Domain\ValueObjects\TimeOfDay;
use Src\Decants\Bottles\Infrastructure\Persistence\Models\DecantBottleModel;
use Src\Shared\Infrastructure\Cache\CatalogVersion;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\TwoBusinesses;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

/**
 * The names of the perfumes the showcase of a store answers for a query string.
 *
 * @return list<string>
 */
function showcaseNames(string $slug, string $query = ''): array
{
    return array_column(getJson("/api/v1/tiendas/{$slug}/perfumes{$query}")->assertOk()->json('data'), 'nombre');
}

beforeEach(function () {
    Storage::fake('public');
    TwoBusinesses::create();
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $second = TwoBusinesses::idOf(TwoBusinesses::SECOND);

    // Visible: active, with an active presentation that has a sale price.
    StoredPerfumes::create($first, 'Tom Ford', 'Oud Wood', 'EDP', variants: [[50, 185000, 185000], [100, 295000, 295000]], photoPath: 'perfumes/oud.png');
    StoredPerfumes::create(
        $first, 'Casa Aurora', 'Alba de Azahar', 'EDT', variants: [[50, 98000, 98000]], family: 'Floral',
        notes: [new PerfumeNote(NoteLayer::Top, 'Neroli'), new PerfumeNote(NoteLayer::Heart, 'Azahar')],
        tags: [PerfumeTag::timeOfDay(TimeOfDay::Day), PerfumeTag::climate(Climate::Warm), PerfumeTag::occasion('Boda')],
    );
    StoredPerfumes::create(
        $first, 'Atelier Brisa', 'Sal Marina', 'EDT', variants: [[100, 120000, 120000]], family: 'Acuática',
        notes: [new PerfumeNote(NoteLayer::Top, 'Limón')],
        tags: [PerfumeTag::timeOfDay(TimeOfDay::Day), PerfumeTag::timeOfDay(TimeOfDay::Afternoon), PerfumeTag::climate(Climate::Warm), PerfumeTag::occasion('Playa')],
    );
    // Visible, but only with the presentation that can be sold.
    StoredPerfumes::create($first, 'Zeta', 'Mixto', 'EDP', variants: [[30, 60000, 60000], [60, null, null], [90, 70000, 70000]], inactiveSizes: [90]);
    // Hidden: inactive, without presentations, without a sale price, and with every presentation inactive.
    StoredPerfumes::create($first, 'Oculto', 'Inactivo', active: false, variants: [[50, 50000, 50000]]);
    StoredPerfumes::create($first, 'Oculto', 'Sin presentaciones');
    StoredPerfumes::create($first, 'Oculto', 'Sin precio', variants: [[50, null, null]]);
    StoredPerfumes::create($first, 'Oculto', 'Presentaciones inactivas', variants: [[50, 50000, 50000]], inactiveSizes: [50]);
    StoredPerfumes::create($second, 'Byredo', 'Gypsy Water', 'EDP', variants: [[100, 150000, 150000]]);
    // Visitors do not sign in.
    Auth::forgetGuards();
});

it('lists, without authentication, only the active perfumes that have a presentation that can be sold, ordered by brand and name', function () {
    expect(showcaseNames(TwoBusinesses::FIRST))->toBe(['Sal Marina', 'Alba de Azahar', 'Oud Wood', 'Mixto']);
});

it('lists one spelling of a note and finds perfumes with either spelling', function () {
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    StoredPerfumes::create($first, name: 'Nerolí de prueba', variants: [[50, 50000, 50000]],
        notes: [new PerfumeNote(NoteLayer::Base, 'Nerolí')]);

    getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/notas')->assertOk()
        ->assertExactJson(['data' => ['Azahar', 'Cardamomo', 'Limón', 'Neroli', 'Oud']]);
    expect(showcaseNames(TwoBusinesses::FIRST, '?nota=Neroli'))->toBe(['Alba de Azahar', 'Nerolí de prueba']);
});

it('shows each perfume with its public fields and only the presentations that can be sold', function () {
    $data = getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/perfumes')->assertOk()->json('data');
    $byName = array_column($data, null, 'nombre');
    $oud = $byName['Oud Wood'];
    $mixed = $byName['Mixto'];
    $idOf = fn (string $perfumeId, int $ml): string => (string) app(BusinessTransaction::class)->run(
        TwoBusinesses::idOf(TwoBusinesses::FIRST),
        fn (): mixed => DB::table('perfume_variants')->where('perfume_id', $perfumeId)->where('size_ml', $ml)->value('id'),
    );

    expect(array_keys($oud))->toBe(['id', 'marca', 'nombre', 'concentracion', 'familia', 'foto_url', 'etiquetas', 'presentaciones'])
        ->and($oud['foto_url'])->toBe(Storage::disk('public')->url('perfumes/oud.png'))
        ->and($oud['etiquetas'])->toBe(['momento' => ['noche'], 'clima' => ['frio'], 'ocasion' => ['Cena']])
        ->and($oud['presentaciones'])->toBe([
            ['id' => $idOf($oud['id'], 50), 'ml' => 50, 'precio_venta' => 185000],
            ['id' => $idOf($oud['id'], 100), 'ml' => 100, 'precio_venta' => 295000],
        ])
        ->and($mixed['presentaciones'])->toBe([['id' => $idOf($mixed['id'], 30), 'ml' => 30, 'precio_venta' => 60000]])
        ->and($mixed['foto_url'])->toBeNull();
});

it('filters by text in the brand or the name ignoring case', function (string $text, array $expected) {
    expect(showcaseNames(TwoBusinesses::FIRST, '?texto='.urlencode($text)))->toBe($expected);
})->with([
    'brand' => ['TOM FORD', ['Oud Wood']],
    'name' => ['azahar', ['Alba de Azahar']],
    'nothing' => ['inexistente', []],
]);

it('filters by family, by note, by moment, by climate and by occasion', function (string $query, array $expected) {
    expect(showcaseNames(TwoBusinesses::FIRST, $query))->toBe($expected);
})->with([
    'family' => ['?familia=floral', ['Alba de Azahar']],
    'note' => ['?nota=nero', ['Alba de Azahar']],
    'note of the base' => ['?nota=oud', ['Oud Wood', 'Mixto']],
    'moment' => ['?momento=tarde', ['Sal Marina']],
    'moment of the night' => ['?momento=noche', ['Oud Wood', 'Mixto']],
    'climate' => ['?clima=calido', ['Sal Marina', 'Alba de Azahar']],
    'occasion' => ['?ocasion=playa', ['Sal Marina']],
]);

it('filters by the maximum price of some presentation that can be sold', function () {
    expect(showcaseNames(TwoBusinesses::FIRST, '?precio_maximo=100000'))->toBe(['Alba de Azahar', 'Mixto'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?precio_maximo=185000'))->toBe(['Sal Marina', 'Alba de Azahar', 'Oud Wood', 'Mixto'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?precio_maximo=59999'))->toBe([]);
});

it('does not count the price of a presentation that cannot be sold', function () {
    // The perfume Mixto has a presentation of 90 ml for 70 000, but it is inactive.
    expect(showcaseNames(TwoBusinesses::FIRST, '?precio_maximo=65000&texto=mixto'))->toBe(['Mixto'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?precio_maximo=59000&texto=mixto'))->toBe([]);
});

it('filters inclusively by the cheapest sellable presentation when either or both bounds are sent', function () {
    expect(showcaseNames(TwoBusinesses::FIRST, '?precio_minimo=120000'))->toBe(['Sal Marina', 'Oud Wood'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?precio_minimo=98000&precio_maximo=98000'))->toBe(['Alba de Azahar'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?precio_minimo=200000&precio_maximo=300000'))->toBe([])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?precio_minimo=65000&texto=mixto'))->toBe([])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?precio_minimo=0&precio_maximo=9999999999'))->toHaveCount(4);
});

it('orders by the cheapest sellable presentation with the usual ordering for ties', function () {
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    StoredPerfumes::create($first, 'Zeta', 'Empate', variants: [[50, 120000, 120000], [100, 55000, 55000]], inactiveSizes: [100]);

    expect(showcaseNames(TwoBusinesses::FIRST, '?orden=precio_asc'))->toBe(['Mixto', 'Alba de Azahar', 'Sal Marina', 'Empate', 'Oud Wood'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?orden=precio_desc'))->toBe(['Oud Wood', 'Sal Marina', 'Empate', 'Alba de Azahar', 'Mixto']);
});

it('returns the price ceiling of the store regardless of filters and pagination', function () {
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $second = TwoBusinesses::idOf(TwoBusinesses::SECOND);
    StoredPerfumes::create($first, name: 'Oculto caro', active: false, variants: [[50, 500000, 500000]]);
    StoredPerfumes::create($second, name: 'De otra tienda', variants: [[50, 600000, 600000]]);
    $url = '/api/v1/tiendas/'.TwoBusinesses::FIRST.'/perfumes';

    getJson($url.'?precio_minimo=60000&precio_maximo=100000&orden=precio_asc&por_pagina=1')
        ->assertOk()
        ->assertJsonPath('data.0.nombre', 'Mixto')
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.precio_tope', 185000);
    getJson($url.'?texto=inexistente')->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.precio_tope', 185000);
});

it('keeps, with con_decants, only the perfumes with an open bottle whose free ml fit the smallest decant size', function () {
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $bottle = fn (string $variantId, int $remaining, int $reserved = 0): DecantBottleModel => DecantBottleModel::factory()
        ->forPresentation($first, $variantId, 75)->withRemainingMl($remaining)->create(['reserved_ml' => $reserved]);
    $open = StoredPerfumes::create($first, 'Decants', 'Abierta', variants: [[75, 85000, 85000]]);
    $almostEmpty = StoredPerfumes::create($first, 'Decants', 'Casi vacía', variants: [[75, 85000, 85000]]);
    $unsellable = StoredPerfumes::create($first, 'Decants', 'Sin precio', variants: [[50, 60000, 60000], [75, null, null]]);
    $empty = StoredPerfumes::create($first, 'Decants', 'Vacía', variants: [[75, 85000, 85000]]);
    $bottle($open->variants[0]->id->value, 7, 2);
    $bottle($almostEmpty->variants[0]->id->value, 3, 2);
    $bottle($unsellable->variants[1]->id->value, 75);
    $bottle($empty->variants[0]->id->value, 0);
    DecantBottleModel::factory()->create();

    expect(showcaseNames(TwoBusinesses::FIRST, '?con_decants=1'))->toBe(['Abierta'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?con_decants=true'))->toBe(['Abierta'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?con_decants=0'))->toHaveCount(8)
        ->and(showcaseNames(TwoBusinesses::FIRST, '?con_decants=1&texto=oud'))->toBe([])
        ->and(showcaseNames(TwoBusinesses::SECOND, '?con_decants=1'))->toBe([]);
});

it('uses the decant sizes of the store to decide whether a bottle still offers decants', function () {
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $perfume = StoredPerfumes::create($first, 'Decants', 'Abierta', variants: [[75, 85000, 85000]]);
    DecantBottleModel::factory()->forPresentation($first, $perfume->variants[0]->id->value, 75)->withRemainingMl(7)->create(['reserved_ml' => 2]);

    DB::table('businesses')->where('id', $first)->update(['settings' => json_encode(['decant_sizes_ml' => [10]], JSON_THROW_ON_ERROR)]);
    expect(showcaseNames(TwoBusinesses::FIRST, '?con_decants=1'))->toBe([]);

    DB::table('businesses')->where('id', $first)->update(['settings' => json_encode(['decant_sizes_ml' => [10, 5]], JSON_THROW_ON_ERROR)]);
    // The repository of the store does it; this test writes the settings by hand.
    CatalogVersion::changed($first);
    expect(showcaseNames(TwoBusinesses::FIRST, '?con_decants=1'))->toBe(['Abierta']);
});

it('combines the filters', function () {
    expect(showcaseNames(TwoBusinesses::FIRST, '?momento=dia&clima=calido'))->toBe(['Sal Marina', 'Alba de Azahar'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?momento=dia&clima=calido&precio_maximo=100000'))->toBe(['Alba de Azahar'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?momento=dia&clima=frio'))->toBe([]);
});

it('pages the showcase', function () {
    $second = getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/perfumes?por_pagina=3&pagina=2')
        ->assertOk()
        ->assertJsonStructure(['data', 'links', 'meta']);

    expect(array_column($second->json('data'), 'nombre'))->toBe(['Mixto'])
        ->and($second->json('meta.total'))->toBe(4)
        ->and($second->json('meta.per_page'))->toBe(3)
        ->and($second->json('meta.last_page'))->toBe(2);
});

it('links the pages of the showcase with pagina and keeps the filters when following next and prev', function () {
    $first = getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/perfumes?precio_maximo=200000&por_pagina=2&pagina=1')->assertOk();
    $next = (string) $first->json('links.next');

    expect($next)->toContain('pagina=2', 'por_pagina=2', 'precio_maximo=200000')
        ->and($next)->not->toContain('page=')
        ->and(array_column($first->json('data'), 'nombre'))->toBe(['Sal Marina', 'Alba de Azahar']);

    $second = getJson($next)->assertOk();

    expect($second->json('meta.current_page'))->toBe(2)
        ->and(array_column($second->json('data'), 'nombre'))->toBe(['Oud Wood', 'Mixto']);

    $prev = (string) $second->json('links.prev');

    expect($prev)->toContain('pagina=1', 'precio_maximo=200000')
        ->and($prev)->not->toContain('page=');

    $back = getJson($prev)->assertOk();

    expect($back->json('meta.current_page'))->toBe(1)
        ->and(array_column($back->json('data'), 'nombre'))->toBe(['Sal Marina', 'Alba de Azahar']);
});

it('answers 422 to a filter that cannot match anything', function (string $query, string $field) {
    getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/perfumes'.$query)
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/datos-invalidos')
        ->assertJsonStructure(['errores' => [$field]]);
})->with([
    'moment outside the list' => ['?momento=madrugada', 'momento'],
    'climate outside the list' => ['?clima=hirviendo', 'clima'],
    'negative price' => ['?precio_maximo=-1', 'precio_maximo'],
    'price that is not a number' => ['?precio_maximo=barato', 'precio_maximo'],
    'negative minimum price' => ['?precio_minimo=-1', 'precio_minimo'],
    'fractional minimum price' => ['?precio_minimo=1.5', 'precio_minimo'],
    'inverted price range' => ['?precio_minimo=1&precio_maximo=0', 'precio_minimo'],
    'unsupported order' => ['?orden=marca', 'orden'],
    'decants that is not yes or no' => ['?con_decants=quizas', 'con_decants'],
    'page zero' => ['?pagina=0', 'pagina'],
    'size over the maximum' => ['?por_pagina=101', 'por_pagina'],
]);

it('answers 404 in the format of RFC 9457 to a store that does not exist', function () {
    getJson('/api/v1/tiendas/perfumeria-inexistente/perfumes')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/no-encontrado');
});

it('never includes the perfumes of another store, whatever the filters', function () {
    expect(showcaseNames(TwoBusinesses::SECOND))->toBe(['Gypsy Water'])
        ->and(showcaseNames(TwoBusinesses::SECOND, '?texto=oud'))->toBe([])
        ->and(showcaseNames(TwoBusinesses::SECOND, '?precio_maximo=1000000'))->toBe(['Gypsy Water'])
        ->and(showcaseNames(TwoBusinesses::FIRST, '?texto=gypsy'))->toBe([]);
});
