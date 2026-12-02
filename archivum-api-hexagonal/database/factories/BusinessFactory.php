<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;

/**
 * @extends Factory<BusinessModel>
 */
final class BusinessFactory extends Factory
{
    protected $model = BusinessModel::class;

    /**
     * Default state of a fictitious business with the default settings.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Perfumería '.fake()->unique()->lastName();

        return [
            'name' => $name,
            // Faker lists accented and plain spellings of some last names (Macías and Macias), which reach the same
            // slug, so a unique number keeps businesses_slug_unique from failing when one test creates both.
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1000, 9999),
            'timezone' => 'America/Costa_Rica',
            'location_text' => null,
            // As an object, as the repository stores it, so the business stores {} instead of a JSON array.
            'settings' => (object) [],
        ];
    }
}
