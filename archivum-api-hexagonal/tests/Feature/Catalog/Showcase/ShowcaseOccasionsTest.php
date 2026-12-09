<?php

declare(strict_types=1);

use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeTag;
use Src\Catalog\Perfumes\Domain\ValueObjects\TimeOfDay;
use Tests\Support\Businesses\TwoBusinesses;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

it('lists distinct occasions in Spanish order only from the visible perfumes of the requested store', function () {
    TwoBusinesses::create();
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $second = TwoBusinesses::idOf(TwoBusinesses::SECOND);
    StoredPerfumes::create($first, name: 'Primero', variants: [[50, 50000, 50000]], tags: [
        PerfumeTag::occasion('Zarzuela'), PerfumeTag::occasion('Ágape'), PerfumeTag::occasion('Noche de gala'),
        PerfumeTag::timeOfDay(TimeOfDay::Day), PerfumeTag::occasion('Cena'), PerfumeTag::occasion('Aire Libre'),
    ]);
    StoredPerfumes::create($first, name: 'Segundo', variants: [[50, 50000, 50000]], tags: [
        PerfumeTag::occasion('ágape'), PerfumeTag::occasion('Ñoquis'), PerfumeTag::occasion('Cenas'), PerfumeTag::occasion('Al Aire Libre'),
    ]);
    $hidden = [PerfumeTag::occasion('Oculta')];
    StoredPerfumes::create($first, name: 'Inactivo', active: false, variants: [[50, 50000, 50000]], tags: $hidden);
    StoredPerfumes::create($first, name: 'Sin precio', variants: [[50, null, null]], tags: $hidden);
    StoredPerfumes::create($first, name: 'Presentación inactiva', variants: [[50, 50000, 50000]], tags: $hidden, inactiveSizes: [50]);
    StoredPerfumes::create($second, variants: [[50, 50000, 50000]], tags: [PerfumeTag::occasion('Boda')]);

    getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/ocasiones')->assertOk()
        ->assertExactJson(['data' => ['Ágape', 'Aire Libre', 'Cena', 'Noche de gala', 'Ñoquis', 'Zarzuela']]);
    getJson('/api/v1/tiendas/'.TwoBusinesses::SECOND.'/ocasiones')->assertOk()
        ->assertExactJson(['data' => ['Boda']]);

    getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/perfumes?ocasion=Cena')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.nombre', 'Primero')
        ->assertJsonPath('data.1.nombre', 'Segundo');
});

it('answers a problem response for an unknown store', function () {
    getJson('/api/v1/tiendas/perfumeria-inexistente/ocasiones')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/no-encontrado');
});
