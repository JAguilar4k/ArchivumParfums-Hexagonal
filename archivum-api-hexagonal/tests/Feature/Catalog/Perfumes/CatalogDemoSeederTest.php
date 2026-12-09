<?php

declare(strict_types=1);

use Database\Seeders\BusinessesSeeder;
use Database\Seeders\CatalogDemoSeeder;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeNoteModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeTagModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeVariantModel;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\seed;

pest()->use(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

beforeEach(function () {
    seed(BusinessesSeeder::class);
    seed(CatalogDemoSeeder::class);
});

it('seeds sample perfumes with notes, tags and presentations with a manual price in each demo business', function (string $businessId, int $perfumes) {
    $this->scopeQueriesTo($businessId);

    expect(PerfumeModel::query()->count())->toBe($perfumes)
        ->and(PerfumeNoteModel::query()->count())->toBeGreaterThan($perfumes)
        ->and(PerfumeTagModel::query()->count())->toBeGreaterThan($perfumes)
        ->and(PerfumeVariantModel::query()->count())->toBeGreaterThanOrEqual($perfumes)
        ->and(PerfumeVariantModel::query()->whereNull('sale_price_override')->count())->toBe(0)
        ->and(PerfumeModel::query()->where('is_active', false)->count())->toBe(0);
})->with([
    'the pilot business' => [BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID, 4],
    'the second business' => [BusinessesSeeder::DEMO_ESENCIAS_DEL_NORTE_ID, 3],
]);

it('gives each business its own perfumes and none of the other', function () {
    $this->scopeQueriesTo(BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID);
    $pilot = PerfumeModel::query()->pluck('name')->all();

    $this->scopeQueriesTo(BusinessesSeeder::DEMO_ESENCIAS_DEL_NORTE_ID);
    $second = PerfumeModel::query()->pluck('name')->all();

    expect($pilot)->toContain('Oud Nocturno')
        ->and($second)->toContain('Cedro y Bruma')
        ->and(array_intersect($pilot, $second))->toBe([]);
});

it('does not repeat the perfumes when it runs again', function () {
    seed(CatalogDemoSeeder::class);

    $this->scopeQueriesTo(BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID);

    expect(PerfumeModel::query()->count())->toBe(4);
});

it('gives every fictitious perfume its product photo in the public storage', function (string $businessId) {
    $this->scopeQueriesTo($businessId);
    $paths = PerfumeModel::query()->where('is_active', true)->pluck('image_path');

    expect($paths)->not->toBeEmpty()
        ->and($paths->filter(fn (?string $path): bool => $path === null))->toBeEmpty();

    foreach ($paths as $path) {
        Storage::disk('public')->assertExists($path);
    }
})->with([
    'the pilot business' => [BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID],
    'the second business' => [BusinessesSeeder::DEMO_ESENCIAS_DEL_NORTE_ID],
]);

it('stores no photo again when it runs again and completes the one that is missing', function () {
    $this->scopeQueriesTo(BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID);
    $kept = PerfumeModel::query()->where('name', 'Sal Marina')->value('image_path');
    PerfumeModel::query()->where('name', 'Oud Nocturno')->update(['image_path' => null]);
    $before = count(Storage::disk('public')->files('perfumes'));

    seed(CatalogDemoSeeder::class);

    $this->scopeQueriesTo(BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID);

    expect(count(Storage::disk('public')->files('perfumes')))->toBe($before + 1)
        ->and(PerfumeModel::query()->where('name', 'Sal Marina')->value('image_path'))->toBe($kept)
        ->and(PerfumeModel::query()->where('name', 'Oud Nocturno')->value('image_path'))->not->toBeNull();
});
