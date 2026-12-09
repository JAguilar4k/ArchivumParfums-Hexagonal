<?php

declare(strict_types=1);

use Src\Catalog\Perfumes\Domain\ValueObjects\NoteLayer;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeNote;
use Tests\Support\Businesses\TwoBusinesses;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

it('lists stored notes from all layers once whatever their accents, in Spanish alphabetical order, for the requested store', function () {
    TwoBusinesses::create();
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $second = TwoBusinesses::idOf(TwoBusinesses::SECOND);

    StoredPerfumes::create($first, name: 'Primero', variants: [[50, 50000, 50000]], notes: [
        new PerfumeNote(NoteLayer::Top, 'Ámbar'),
        new PerfumeNote(NoteLayer::Heart, 'almizcle'),
        new PerfumeNote(NoteLayer::Base, 'Vetiver'),
        new PerfumeNote(NoteLayer::Base, 'ámbar'),
    ]);
    StoredPerfumes::create($first, name: 'Segundo', variants: [[50, 50000, 50000]], notes: [
        new PerfumeNote(NoteLayer::Top, 'almizcle'),
        new PerfumeNote(NoteLayer::Heart, 'Ñame'),
        new PerfumeNote(NoteLayer::Heart, 'Ambar'),
        new PerfumeNote(NoteLayer::Base, 'Nuez'),
    ]);
    StoredPerfumes::create($second, variants: [[50, 50000, 50000]], notes: [new PerfumeNote(NoteLayer::Base, 'Sándalo')]);

    getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/notas')->assertOk()
        ->assertExactJson(['data' => ['almizcle', 'Ambar', 'Nuez', 'Ñame', 'Vetiver']]);
    getJson('/api/v1/tiendas/'.TwoBusinesses::SECOND.'/notas')->assertOk()
        ->assertExactJson(['data' => ['Sándalo']]);
});

it('returns an empty list when no visible perfume has notes', function () {
    TwoBusinesses::create();
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $notes = [new PerfumeNote(NoteLayer::Top, 'Limón')];

    StoredPerfumes::create($first, name: 'Sin notas', variants: [[50, 50000, 50000]], notes: []);
    StoredPerfumes::create($first, name: 'Inactivo', active: false, variants: [[50, 50000, 50000]], notes: $notes);
    StoredPerfumes::create($first, name: 'Sin presentaciones', notes: $notes);
    StoredPerfumes::create($first, name: 'Sin precio', variants: [[50, null, null]], notes: $notes);
    StoredPerfumes::create($first, name: 'Presentación inactiva', variants: [[50, 50000, 50000]], notes: $notes, inactiveSizes: [50]);

    getJson('/api/v1/tiendas/'.TwoBusinesses::FIRST.'/notas')->assertOk()->assertExactJson(['data' => []]);
});

it('answers a problem response for a store that does not exist', function () {
    getJson('/api/v1/tiendas/perfumeria-inexistente/notas')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/no-encontrado');
});
