<?php

declare(strict_types=1);

namespace Src\Businesses\Profile\Infrastructure\Persistence\Repositories;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Businesses\Profile\Domain\Contracts\BusinessRepository;
use Src\Businesses\Profile\Domain\Entities\Business;
use Src\Businesses\Profile\Domain\Exceptions\SlugAlreadyInUseException;
use Src\Businesses\Profile\Domain\ValueObjects\AppointmentPlace;
use Src\Businesses\Profile\Domain\ValueObjects\BusinessName;
use Src\Businesses\Profile\Domain\ValueObjects\BusinessSettings;
use Src\Businesses\Profile\Domain\ValueObjects\BusinessSlug;
use Src\Businesses\Profile\Domain\ValueObjects\BusinessTimezone;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Infrastructure\Cache\CatalogVersion;

final readonly class EloquentBusinessRepository implements BusinessRepository
{
    /** Generate a time-ordered UUID for a new business. */
    public function nextId(): BusinessId
    {
        return new BusinessId((string) Str::uuid7());
    }

    /** Insert or update the business inside a savepoint and translate a repeated slug. */
    public function save(Business $business): void
    {
        try {
            DB::transaction(fn () => BusinessModel::query()->updateOrCreate(
                ['id' => $business->id->value],
                [
                    'name' => $business->name->value,
                    'slug' => $business->slug->value,
                    'timezone' => $business->timezone->value,
                    'location_text' => $business->appointmentPlace?->value,
                    // As an object, so a business without changes stores {} instead of a JSON array.
                    'settings' => (object) $this->storedSettings($business->settings),
                ],
            ));
        } catch (UniqueConstraintViolationException) {
            throw SlugAlreadyInUseException::create();
        }

        // The showcase shows the decant sizes and the rounding of the settings.
        CatalogVersion::changed($business->id->value);
    }

    /** Find a business by its identity. */
    public function find(BusinessId $id): ?Business
    {
        $model = BusinessModel::query()->find($id->value);

        return $model === null ? null : $this->toDomain($model);
    }

    /** Lock the business before reading the state that a partial update will change. */
    public function findForUpdate(BusinessId $id): ?Business
    {
        $model = BusinessModel::query()->lockForUpdate()->find($id->value);

        return $model === null ? null : $this->toDomain($model);
    }

    /** Find a business by the slug of its public addresses. */
    public function findBySlug(BusinessSlug $slug): ?Business
    {
        $model = BusinessModel::query()->where('slug', $slug->value)->first();

        return $model === null ? null : $this->toDomain($model);
    }

    /**
     * Every business, ordered by name and then by slug; businesses has no row policy, so no business needs to be pinned.
     *
     * @return list<Business>
     */
    public function allByName(): array
    {
        return array_values(BusinessModel::query()->orderBy('name')->orderBy('slug')->get()
            ->map(fn (BusinessModel $model): Business => $this->toDomain($model))
            ->all());
    }

    /** Rebuild the aggregate from its stored state. */
    private function toDomain(BusinessModel $model): Business
    {
        return Business::reconstitute(
            new BusinessId($model->id),
            new BusinessName($model->name),
            new BusinessSlug($model->slug),
            new BusinessTimezone($model->timezone),
            ($model->location_text === null || trim($model->location_text) === '') ? null : new AppointmentPlace($model->location_text),
            $this->settingsOf($model->settings),
        );
    }

    /**
     * Rebuild the settings from the stored changes; every setting not stored keeps its default.
     *
     * @param  array<string, mixed>  $stored
     */
    private function settingsOf(array $stored): BusinessSettings
    {
        $known = get_object_vars(BusinessSettings::defaults());
        $changes = array_filter(
            array_combine(array_map(Str::camel(...), array_keys($stored)), $stored),
            fn (string $name): bool => array_key_exists($name, $known),
            ARRAY_FILTER_USE_KEY,
        );

        return new BusinessSettings(...$changes);
    }

    /**
     * Keep, in snake_case, only the settings that differ from the defaults, so a business follows any later change of a default.
     *
     * @return array<string, mixed>
     */
    private function storedSettings(BusinessSettings $settings): array
    {
        $defaults = get_object_vars(BusinessSettings::defaults());
        $changed = array_filter(
            get_object_vars($settings),
            fn (mixed $value, string $name): bool => $value !== $defaults[$name],
            ARRAY_FILTER_USE_BOTH,
        );

        return array_combine(array_map(Str::snake(...), array_keys($changed)), $changed);
    }
}
