<?php

declare(strict_types=1);

namespace Src\Catalog\Perfumes\Infrastructure\Persistence\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Catalog\Perfumes\Application\Contracts\PerfumeSearch;
use Src\Catalog\Perfumes\Application\DTOs\PerfumePage;
use Src\Catalog\Perfumes\Domain\Contracts\PerfumeRepository;
use Src\Catalog\Perfumes\Domain\Entities\Perfume;
use Src\Catalog\Perfumes\Domain\Entities\PerfumeVariant;
use Src\Catalog\Perfumes\Domain\Exceptions\DuplicateVariantSizeException;
use Src\Catalog\Perfumes\Domain\Exceptions\PerfumeNotFoundException;
use Src\Catalog\Perfumes\Domain\ValueObjects\Brand;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeDetails;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeId;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeName;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeNote;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeTag;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Catalog\Perfumes\Domain\ValueObjects\SizeMl;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeNoteModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeTagModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeVariantModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;
use Src\Shared\Infrastructure\Cache\CatalogVersion;

final readonly class EloquentPerfumeRepository implements PerfumeRepository, PerfumeSearch
{
    /** Take the business that every query of the repository filters by. */
    public function __construct(private BusinessContext $context) {}

    /** Generate a time-ordered UUID for a new perfume. */
    public function nextId(): PerfumeId
    {
        return new PerfumeId((string) Str::uuid7());
    }

    /** Generate a time-ordered UUID for a new presentation. */
    public function nextVariantId(): PerfumeVariantId
    {
        return new PerfumeVariantId((string) Str::uuid7());
    }

    /**
     * Write the perfume, its notes, its tags and its presentations in one transaction, all of them in the business of the context.
     * A perfume that belongs to another business is refused before anything is written: this check is the first barrier, and
     * the row-level policy of PostgreSQL the second, so neither depends on the other.
     *
     * @throws PerfumeNotFoundException
     */
    public function save(Perfume $perfume): void
    {
        $business = $this->context->current();

        if (! $perfume->businessId->equals($business)) {
            throw PerfumeNotFoundException::create();
        }

        try {
            DB::transaction(function () use ($perfume, $business): void {
                PerfumeModel::query()->updateOrCreate(
                    ['id' => $perfume->id->value, 'business_id' => $business->value],
                    [
                        'brand' => $perfume->brand->value,
                        'name' => $perfume->name->value,
                        'concentration' => $perfume->details->concentration,
                        'gender' => $perfume->details->gender,
                        'family' => $perfume->details->family,
                        'description' => $perfume->details->description,
                        'is_active' => $perfume->isActive,
                    ],
                );

                $this->writeNotes($perfume, $business);
                $this->writeTags($perfume, $business);
                $this->writeVariants($perfume, $business);
                CatalogVersion::changed($business->value);
            });
        } catch (UniqueConstraintViolationException) {
            throw DuplicateVariantSizeException::create();
        }
    }

    public function lockWordings(): void
    {
        self::lockWordingsOf($this->context->current()->value);
    }

    /** Serialize wording changes while allowing concurrent foreign key checks against the business. */
    public static function lockWordingsOf(string $businessId): void
    {
        DB::table('businesses')->where('id', $businessId)->lock('for no key update')->first(['id']);
    }

    public function wordingsInUse(?PerfumeId $except = null): array
    {
        $business = $this->context->current()->value;
        $notes = PerfumeNoteModel::query()
            ->where('business_id', $business)
            ->when($except !== null, fn (Builder $query) => $query->where('perfume_id', '<>', $except?->value))
            ->select('note')
            ->selectRaw('count(DISTINCT perfume_id) as uses')
            ->groupBy('note')
            ->pluck('uses', 'note');
        $occasions = PerfumeTagModel::query()
            ->where('business_id', $business)
            ->when($except !== null, fn (Builder $query) => $query->where('perfume_id', '<>', $except?->value))
            ->where('kind', 'occasion')
            ->select('value')
            ->selectRaw('count(DISTINCT perfume_id) as uses')
            ->groupBy('value')
            ->pluck('uses', 'value');

        return ['notes' => $this->counts($notes->all()), 'occasions' => $this->counts($occasions->all())];
    }

    /**
     * @param  array<array-key, mixed>  $uses
     * @return array<array-key, int>
     */
    private function counts(array $uses): array
    {
        $counts = [];

        foreach ($uses as $spelling => $count) {
            $counts[(string) $spelling] = is_numeric($count) ? (int) $count : 0;
        }

        return $counts;
    }

    /** Find a perfume of the current business, with its notes, tags and presentations loaded up front. */
    public function find(PerfumeId $id): ?Perfume
    {
        $model = $this->ofCurrentBusiness()->find($id->value);

        return $model === null ? null : $this->toDomain($model);
    }

    /** Lock the perfume before reading the state that a change will rewrite. */
    public function findForUpdate(PerfumeId $id): ?Perfume
    {
        $model = $this->ofCurrentBusiness()->lockForUpdate()->find($id->value);

        return $model === null ? null : $this->toDomain($model);
    }

    public function findByBrandAndName(Brand $brand, PerfumeName $name, bool $lock = false): ?Perfume
    {
        $query = $this->ofCurrentBusiness()
            ->where('brand', $brand->value)
            ->where('name', $name->value)
            ->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $model = $query->first();

        return $model === null ? null : $this->toDomain($model);
    }

    /** Look for the text in the brand and the name, order by brand and name and page the result, all in PostgreSQL. */
    public function search(?string $text, int $page, int $perPage, bool $withoutPhoto = false): PerfumePage
    {
        $query = $this->ofCurrentBusiness();

        if ($withoutPhoto) {
            $query->whereNull('image_path');
        }

        if ($text !== null && $text !== '') {
            // The backslash escapes the wildcards of LIKE, so the text is searched as it was typed.
            $pattern = '%'.addcslashes($text, '\\%_').'%';
            $query->where(fn (Builder $match): Builder => $match->whereRaw('brand ILIKE ?', [$pattern])->orWhereRaw('name ILIKE ?', [$pattern]));
        }

        $total = $query->count();
        $models = $query->orderByRaw('lower(brand), lower(name), id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return new PerfumePage(
            array_values($models->map(fn (PerfumeModel $model): Perfume => $this->toDomain($model))->all()),
            $total,
            $page,
            $perPage,
        );
    }

    /** @return Builder<PerfumeModel> */
    private function ofCurrentBusiness(): Builder
    {
        $businessId = $this->context->current()->value;

        return PerfumeModel::query()
            ->with([
                'notes' => fn ($query) => $query->where('business_id', $businessId),
                'tags' => fn ($query) => $query->where('business_id', $businessId),
                'variants' => fn ($query) => $query->where('business_id', $businessId),
            ])
            ->where('business_id', $businessId);
    }

    /** Insert the notes the perfume gained and delete the ones it lost. */
    private function writeNotes(Perfume $perfume, BusinessId $business): void
    {
        $stored = PerfumeNoteModel::query()
            ->where('business_id', $business->value)
            ->where('perfume_id', $perfume->id->value)
            ->get()
            ->keyBy(fn (PerfumeNoteModel $row): string => $row->layer.'|'.$row->note);

        $wanted = [];

        foreach ($perfume->notes as $note) {
            $key = $note->layer->value.'|'.$note->note;
            $wanted[$key] = true;

            if (! $stored->has($key)) {
                PerfumeNoteModel::query()->create([
                    'business_id' => $business->value,
                    'perfume_id' => $perfume->id->value,
                    'layer' => $note->layer->value,
                    'note' => $note->note,
                ]);
            }
        }

        $stored->reject(fn (PerfumeNoteModel $row, string $key): bool => isset($wanted[$key]))
            ->each(fn (PerfumeNoteModel $row): ?bool => $row->delete());
    }

    /** Insert the tags the perfume gained and delete the ones it lost. */
    private function writeTags(Perfume $perfume, BusinessId $business): void
    {
        $stored = PerfumeTagModel::query()
            ->where('business_id', $business->value)
            ->where('perfume_id', $perfume->id->value)
            ->get()
            ->keyBy(fn (PerfumeTagModel $row): string => $row->kind.'|'.$row->value);

        $wanted = [];

        foreach ($perfume->tags as $tag) {
            $key = $tag->kind->value.'|'.$tag->value;
            $wanted[$key] = true;

            if (! $stored->has($key)) {
                PerfumeTagModel::query()->create([
                    'business_id' => $business->value,
                    'perfume_id' => $perfume->id->value,
                    'kind' => $tag->kind->value,
                    'value' => $tag->value,
                ]);
            }
        }

        $stored->reject(fn (PerfumeTagModel $row, string $key): bool => isset($wanted[$key]))
            ->each(fn (PerfumeTagModel $row): ?bool => $row->delete());
    }

    /** Update each presentation by its id, never deleting or recreating it, because bottles and order lines reference it. */
    private function writeVariants(Perfume $perfume, BusinessId $business): void
    {
        foreach ($perfume->variants as $variant) {
            PerfumeVariantModel::query()->updateOrCreate(
                [
                    'id' => $variant->id->value,
                    'business_id' => $business->value,
                    'perfume_id' => $perfume->id->value,
                ],
                [
                    'size_ml' => $variant->size->value,
                    'sale_price' => $variant->salePrice?->amount,
                    'sale_price_override' => $variant->manualPrice?->amount,
                    'is_active' => $variant->isActive,
                ],
            );
        }
    }

    /** Rebuild the aggregate from its stored state. */
    private function toDomain(PerfumeModel $model): Perfume
    {
        return Perfume::reconstitute(
            new PerfumeId($model->id),
            new BusinessId($model->business_id),
            new Brand($model->brand),
            new PerfumeName($model->name),
            new PerfumeDetails($model->concentration, $model->gender, $model->family, $model->description),
            array_values($model->notes->map(fn (PerfumeNoteModel $row): PerfumeNote => PerfumeNote::fromStored($row->layer, $row->note))->all()),
            array_values($model->tags->map(fn (PerfumeTagModel $row): PerfumeTag => PerfumeTag::fromStored($row->kind, $row->value))->all()),
            $model->is_active,
            array_values($model->variants->map(fn (PerfumeVariantModel $row): PerfumeVariant => PerfumeVariant::reconstitute(
                new PerfumeVariantId($row->id),
                new SizeMl($row->size_ml),
                $row->sale_price === null ? null : new Colones($row->sale_price),
                $row->sale_price_override === null ? null : new Colones($row->sale_price_override),
                $row->is_active,
            ))->all()),
        );
    }
}
