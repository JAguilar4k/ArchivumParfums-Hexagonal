<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeededAuditTrail;
use Database\Seeders\Concerns\SeededBusinessContext;
use Illuminate\Database\Seeder;
use Src\Businesses\Profile\Domain\Contracts\BusinessRepository;
use Src\Catalog\Perfumes\Application\DTOs\AddPerfumeVariantCommand;
use Src\Catalog\Perfumes\Application\DTOs\CreatePerfumeCommand;
use Src\Catalog\Perfumes\Application\UseCases\AddPerfumeVariant;
use Src\Catalog\Perfumes\Application\UseCases\CreatePerfume;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Repositories\EloquentPerfumeRepository;
use Src\Catalog\Perfumes\Infrastructure\Pricing\BusinessSettingsBottleMargin;
use Src\Catalog\Perfumes\Infrastructure\Pricing\PostgresSupplierCosts;
use Src\Shared\Domain\Contracts\FileStorage;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Infrastructure\Persistence\DatabaseTransactionRunner;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Throwable;

final class CatalogDemoSeeder extends Seeder
{
    /**
     * Fictitious perfumes of each demo business: brand, name, concentration, gender, family, notes by layer, tags by kind
     * and the presentations as milliliters and manual price in colones. There is no supplier cost yet, so every price is manual.
     *
     * @var array<string, list<array{
     *     string, string, string, string, string,
     *     array{top: list<string>, heart: list<string>, base: list<string>},
     *     array{time_of_day: list<string>, climate: list<string>, occasion: list<string>},
     *     list<array{int, int}>,
     * }>>
     */
    private const array CATALOG = [
        BusinessesSeeder::DEMO_ARCHIVUMPARFUMS_ID => [
            [
                'Maison Noctis', 'Oud Nocturno', 'EDP', 'unisex', 'Amaderada',
                ['top' => ['Cardamomo', 'Bergamota'], 'heart' => ['Rosa', 'Incienso'], 'base' => ['Oud', 'Ámbar']],
                ['time_of_day' => ['night'], 'climate' => ['cold'], 'occasion' => ['Cena']],
                [[50, 34000], [100, 45000]],
            ],
            [
                'Casa Aurora', 'Alba de Azahar', 'EDT', 'femenino', 'Floral',
                ['top' => ['Neroli', 'Mandarina'], 'heart' => ['Azahar'], 'base' => ['Almizcle']],
                ['time_of_day' => ['day'], 'climate' => ['warm'], 'occasion' => ['Boda']],
                [[50, 26000], [100, 36000]],
            ],
            [
                'Atelier Brisa', 'Sal Marina', 'EDT', 'unisex', 'Acuática',
                ['top' => ['Limón'], 'heart' => ['Sal'], 'base' => ['Madera flotada']],
                ['time_of_day' => ['day', 'afternoon'], 'climate' => ['warm'], 'occasion' => ['Playa']],
                [[100, 32000]],
            ],
            [
                'Maison Noctis', 'Tabaco Dulce', 'EDP', 'masculino', 'Oriental',
                ['top' => ['Pimienta Rosa'], 'heart' => ['Tabaco'], 'base' => ['Vainilla', 'Haba Tonka']],
                ['time_of_day' => ['night'], 'climate' => ['temperate'], 'occasion' => ['Cita']],
                [[50, 38000]],
            ],
        ],
        BusinessesSeeder::DEMO_ESENCIAS_DEL_NORTE_ID => [
            [
                'Bosque Niebla', 'Cedro y Bruma', 'EDP', 'masculino', 'Amaderada',
                ['top' => ['Pino'], 'heart' => ['Cedro'], 'base' => ['Vetiver', 'Musgo']],
                ['time_of_day' => ['day', 'afternoon'], 'climate' => ['cold'], 'occasion' => ['Oficina']],
                [[50, 28000], [100, 39000]],
            ],
            [
                'Casa Volcán', 'Café y Vainilla', 'EDP', 'unisex', 'Gourmand',
                ['top' => ['Café'], 'heart' => ['Caramelo'], 'base' => ['Vainilla']],
                ['time_of_day' => ['afternoon'], 'climate' => ['temperate'], 'occasion' => ['Tarde de lluvia']],
                [[50, 36000]],
            ],
            [
                'Flora Quesada', 'Jardín de Orquídeas', 'EDT', 'femenino', 'Floral',
                ['top' => ['Pera'], 'heart' => ['Orquídea', 'Jazmín'], 'base' => ['Sándalo']],
                ['time_of_day' => ['day'], 'climate' => ['temperate'], 'occasion' => ['Paseo']],
                [[100, 35000]],
            ],
        ],
    ];

    /**
     * Product photo of each fictitious perfume, in database/seeders/data/photos. They are renders made with AI of
     * brands that do not exist, so the demo never shows the product of a real brand under an invented name.
     *
     * @var array<string, string>
     */
    private const array PHOTOS = [
        'Oud Nocturno' => 'oud-nocturno.jpg',
        'Alba de Azahar' => 'alba-de-azahar.jpg',
        'Sal Marina' => 'sal-marina.jpg',
        'Tabaco Dulce' => 'tabaco-dulce.jpg',
        'Cedro y Bruma' => 'cedro-y-bruma.jpg',
        'Café y Vainilla' => 'cafe-y-vainilla.jpg',
        'Jardín de Orquídeas' => 'jardin-de-orquideas.jpg',
    ];

    /**
     * Brand, name and concentration of every fictitious perfume, so archivum:quitar-perfumes-de-prueba can find them.
     *
     * @return list<array{string, string, string}>
     */
    public static function fictitiousPerfumes(): array
    {
        $perfumes = [];

        foreach (self::CATALOG as $catalog) {
            foreach ($catalog as [$brand, $name, $concentration]) {
                $perfumes[] = [$brand, $name, $concentration];
            }
        }

        return $perfumes;
    }

    /**
     * Seed the sample perfumes of each demo business, in the transaction of that business and without repeating the ones
     * already there. Production never gets them: its catalog is the real one of the pilot store.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn(__('catalog.demo_perfumes_skipped'));

            return;
        }

        $storage = app(FileStorage::class);

        foreach (self::CATALOG as $businessId => $perfumes) {
            new BusinessTransaction()->run($businessId, function () use ($businessId, $perfumes, $storage): void {
                $context = new SeededBusinessContext(new BusinessId($businessId));
                $repository = new EloquentPerfumeRepository($context);
                $transaction = new DatabaseTransactionRunner;
                $createPerfume = new CreatePerfume($repository, $context, $transaction);
                $addVariant = new AddPerfumeVariant(
                    $repository,
                    new PostgresSupplierCosts($context),
                    new BusinessSettingsBottleMargin($context, app(BusinessRepository::class)),
                    $transaction, new SeededAuditTrail,
                );

                foreach ($perfumes as [$brand, $name, $concentration, $gender, $family, $notes, $tags, $variants]) {
                    $existing = PerfumeModel::query()->where('brand', $brand)->where('name', $name)->where('concentration', $concentration)->first();

                    if ($existing !== null) {
                        if ($existing->image_path === null) {
                            $this->attachPhoto($storage, $existing->id, $name);
                        }

                        continue;
                    }

                    $perfume = $createPerfume->execute(new CreatePerfumeCommand(
                        $brand, $name, $concentration, $gender, $family, null, $notes, $tags, true,
                    ));

                    foreach ($variants as [$ml, $manualPrice]) {
                        $addVariant->execute(new AddPerfumeVariantCommand($perfume->id->value, $ml, $manualPrice));
                    }

                    $this->attachPhoto($storage, $perfume->id->value, $name);
                }
            });
        }
    }

    /** Keep the photo of a fictitious perfume in the file storage, R2 when it is configured, and point the perfume to it. */
    private function attachPhoto(FileStorage $storage, string $perfumeId, string $name): void
    {
        $file = self::PHOTOS[$name] ?? null;

        if ($file === null) {
            return;
        }

        $path = $storage->store('perfumes', 'jpg', database_path('seeders/data/photos/'.$file));

        try {
            PerfumeModel::query()->whereKey($perfumeId)->update(['image_path' => $path]);
        } catch (Throwable $exception) {
            $storage->discard($path);

            throw $exception;
        }
    }
}
