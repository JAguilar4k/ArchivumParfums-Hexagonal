<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Src\Catalog\Perfumes\Domain\ValueObjects\Climate;
use Src\Catalog\Perfumes\Domain\ValueObjects\NoteLayer;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeNote;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeTag;
use Tests\Support\Businesses\TwoBusinesses;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToBusiness;

pest()->use(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

it('reports variants without writing, then unifies each store independently and is safe to repeat', function () {
    TwoBusinesses::create();
    $first = TwoBusinesses::idOf(TwoBusinesses::FIRST);
    $second = TwoBusinesses::idOf(TwoBusinesses::SECOND);

    $firstPerfume = StoredPerfumes::create($first, notes: [
        new PerfumeNote(NoteLayer::Top, 'Neroli'), new PerfumeNote(NoteLayer::Top, 'Nerolí'), new PerfumeNote(NoteLayer::Base, 'Nerolí'),
    ], tags: [PerfumeTag::occasion('Cena'), PerfumeTag::occasion('Cenas'), PerfumeTag::climate(Climate::Cold)]);
    StoredPerfumes::create($first, notes: [new PerfumeNote(NoteLayer::Top, 'Neroli')], tags: [PerfumeTag::occasion('Cena')]);

    $secondPerfume = StoredPerfumes::create($second, notes: [new PerfumeNote(NoteLayer::Top, 'Neroli')], tags: [PerfumeTag::occasion('Cena')]);
    for ($i = 0; $i < 2; $i++) {
        StoredPerfumes::create($second, notes: [new PerfumeNote(NoteLayer::Top, 'Nerolí')], tags: [PerfumeTag::occasion('Cenas')]);
    }

    $snapshot = function (string $businessId): array {
        $this->scopeQueriesTo($businessId);

        return [DB::table('perfume_notes')->orderBy('id')->get()->all(), DB::table('perfume_tags')->orderBy('id')->get()->all()];
    };
    $before = [$snapshot($first), $snapshot($second)];

    expect(Artisan::call('archivum:unificar-textos', ['--dry-run' => true]))->toBe(0);
    expect(Artisan::output())->toContain(
        'Revisa los cambios previstos. Esta ejecución no guarda cambios.',
        "Tienda {$first} · nota · Neroli / Nerolí → Neroli",
        "Tienda {$first} · ocasión · Cena / Cenas → Cena",
        "Tienda {$second} · nota · Neroli / Nerolí → Nerolí",
        "Tienda {$second} · ocasión · Cena / Cenas → Cenas",
    );
    expect([$snapshot($first), $snapshot($second)])->toEqual($before);

    expect(Artisan::call('archivum:unificar-textos'))->toBe(0);

    $this->scopeQueriesTo($first);
    expect(DB::table('perfume_notes')->pluck('note')->all())->toBe(['Neroli', 'Neroli', 'Neroli']);
    expect(DB::table('perfume_notes')->where('perfume_id', $firstPerfume->id->value)->orderBy('layer')->pluck('layer')->all())
        ->toBe(['base', 'top']);
    expect(DB::table('perfume_tags')->where('kind', 'occasion')->pluck('value')->all())->toBe(['Cena', 'Cena']);
    expect(DB::table('perfume_tags')->where('kind', 'climate')->pluck('value')->all())->toBe(['cold']);

    $this->scopeQueriesTo($second);
    expect(DB::table('perfume_notes')->pluck('note')->all())->toBe(['Nerolí', 'Nerolí', 'Nerolí']);
    expect(DB::table('perfume_tags')->where('perfume_id', $secondPerfume->id->value)->value('value'))->toBe('Cenas');

    $after = [$snapshot($first), $snapshot($second)];
    expect(Artisan::call('archivum:unificar-textos'))->toBe(0);
    expect(Artisan::output())->toContain('No hay variantes de notas u ocasiones para unificar.');
    expect([$snapshot($first), $snapshot($second)])->toEqual($after);
});
