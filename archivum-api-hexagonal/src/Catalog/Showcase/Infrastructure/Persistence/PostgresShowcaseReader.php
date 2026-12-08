<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Infrastructure\Persistence;

use Collator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Src\Businesses\Profile\Domain\ValueObjects\BusinessSettings;
use Src\Catalog\Showcase\Application\Contracts\ShowcaseReader;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseDecant;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseDetail;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseFilters;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseItem;
use Src\Catalog\Showcase\Application\DTOs\ShowcasePage;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseVariant;
use Src\Catalog\Showcase\Infrastructure\Persistence\Models\ShowcaseNoteModel;
use Src\Catalog\Showcase\Infrastructure\Persistence\Models\ShowcasePerfumeModel;
use Src\Catalog\Showcase\Infrastructure\Persistence\Models\ShowcaseTagModel;
use Src\Catalog\Showcase\Infrastructure\Persistence\Models\ShowcaseVariantModel;
use Src\Decants\Shared\Domain\ValueObjects\DecantPrice;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\WordingKey;

final readonly class PostgresShowcaseReader implements ShowcaseReader
{
    /** Take the business of the address, which every query filters by; the row-level policy is the second barrier. */
    public function __construct(private BusinessContext $context) {}

    public function page(ShowcaseFilters $filters): ShowcasePage
    {
        $businessId = $this->context->current()->value;
        $prices = ShowcaseVariantModel::query()->sellable()
            ->where('business_id', $businessId)
            ->select('perfume_id')
            ->selectRaw('min(sale_price)::bigint as price')
            ->groupBy('perfume_id');
        $query = $this->visiblePerfumes($businessId)
            ->joinSub($prices, 'prices', 'prices.perfume_id', '=', 'perfumes.id')
            ->select('perfumes.*');

        $priceCeiling = (int) (clone $query)->max('prices.price');
        $this->filter($query, $filters, $businessId);

        $total = $query->count();

        match ($filters->order) {
            ShowcaseFilters::PRICE_ASC => $query->orderBy('prices.price'),
            ShowcaseFilters::PRICE_DESC => $query->orderByDesc('prices.price'),
            default => null,
        };

        $models = $query->with([
            'sellableVariants' => fn ($query) => $query->where('business_id', $businessId),
            'tags' => fn ($query) => $query->where('business_id', $businessId),
        ])
            ->orderByRaw('lower(brand), lower(name), id')
            ->offset(($filters->page - 1) * $filters->perPage)
            ->limit($filters->perPage)
            ->get();

        return new ShowcasePage(
            array_values($models->map(fn (ShowcasePerfumeModel $model): ShowcaseItem => $this->toItem($model))->all()),
            $total,
            $filters->page,
            $filters->perPage,
            $priceCeiling,
        );
    }

    public function find(string $perfumeId): ?ShowcaseDetail
    {
        $businessId = $this->context->current()->value;
        $model = $this->visiblePerfumes($businessId)
            ->with([
                'sellableVariants' => fn ($query) => $query->where('business_id', $businessId),
                'tags' => fn ($query) => $query->where('business_id', $businessId),
                'notes' => fn ($query) => $query->where('business_id', $businessId),
            ])
            ->find($perfumeId);

        if ($model === null) {
            return null;
        }

        $top = [];
        $heart = [];
        $base = [];

        foreach ($model->notes->sortBy('note') as $note) {
            /** @var ShowcaseNoteModel $note */
            match ($note->layer) {
                'top' => $top[] = $note->note,
                'heart' => $heart[] = $note->note,
                default => $base[] = $note->note,
            };
        }

        $item = $this->toItem($model);

        return new ShowcaseDetail(
            $item->id,
            $item->brand,
            $item->name,
            $item->concentration,
            $model->gender,
            $item->family,
            $model->description,
            $item->photoPath,
            null,
            ['top' => $top, 'heart' => $heart, 'base' => $base],
            $item->tags,
            $item->variants,
            $this->decantsOf($perfumeId),
        );
    }

    public function notes(): array
    {
        return $this->onePerKey($this->noteUses($this->context->current()->value), WordingKey::ofNote(...));
    }

    public function occasions(): array
    {
        return $this->onePerKey($this->occasionUses($this->context->current()->value), WordingKey::ofOccasion(...));
    }

    /** @return array<array-key, mixed> */
    private function noteUses(string $businessId): array
    {
        return ShowcaseNoteModel::query()
            ->where('business_id', $businessId)
            ->whereIn('perfume_id', $this->visiblePerfumes($businessId)->select('id'))
            ->select('note')
            ->selectRaw('count(DISTINCT perfume_id) as uses')
            ->groupBy('note')
            ->pluck('uses', 'note')
            ->all();

    }

    /**
     * How many visible perfumes use each spelling of an occasion.
     *
     * @return array<array-key, mixed>
     */
    private function occasionUses(string $businessId): array
    {
        return ShowcaseTagModel::query()
            ->where('business_id', $businessId)
            ->whereIn('perfume_id', $this->visiblePerfumes($businessId)->select('id'))
            ->where('kind', 'occasion')
            ->select('value')
            ->selectRaw('count(DISTINCT perfume_id) as uses')
            ->groupBy('value')
            ->pluck('uses', 'value')
            ->all();
    }

    /**
     * List each note or occasion once, however many ways the catalog writes it ("Cena" and "Cenas", "Neroli" and
     * "Nerolí"), with the spelling more perfumes use, in Spanish alphabetical order.
     *
     * @param  array<array-key, mixed>  $uses
     * @param  callable(string): WordingKey  $keyOf
     * @return list<string>
     */
    private function onePerKey(array $uses, callable $keyOf): array
    {
        $counts = array_map(fn (mixed $count): int => is_numeric($count) ? (int) $count : 0, $uses);
        $groups = WordingKey::groups($counts, $keyOf);
        $names = array_values(array_map(WordingKey::preferred(...), $groups));
        (new Collator('es'))->sort($names);

        return $names;
    }

    /**
     * @param  array<array-key, mixed>  $uses
     * @param  callable(string): WordingKey  $keyOf
     * @return list<string>
     */
    private function matchingSpellings(array $uses, string $text, callable $keyOf): array
    {
        $key = $keyOf($text)->value;
        $spellings = array_filter(
            array_map(strval(...), array_keys($uses)),
            fn (string $spelling): bool => $keyOf($spelling)->value === $key,
        );

        return array_values($spellings);
    }

    /** @return Builder<ShowcasePerfumeModel> */
    private function visiblePerfumes(string $businessId): Builder
    {
        return ShowcasePerfumeModel::query()->visible()->where('business_id', $businessId);
    }

    /**
     * Fetch every eligible bottle and the business settings together, never one query per bottle.
     *
     * @return list<ShowcaseDecant>
     */
    private function decantsOf(string $perfumeId): array
    {
        $rows = DB::table('decant_bottles as b')
            ->join('perfume_variants as v', fn ($join) => $join->on('v.id', '=', 'b.perfume_variant_id')->on('v.business_id', '=', 'b.business_id'))
            ->join('businesses as business', 'business.id', '=', 'b.business_id')
            ->where('b.business_id', $this->context->current()->value)
            ->where('v.perfume_id', $perfumeId)->where('v.is_active', true)->whereNotNull('v.sale_price')
            ->where('b.status', 'open')->whereRaw('b.remaining_ml > b.reserved_ml')
            ->orderBy('b.id')->get(['b.id', 'b.remaining_ml', 'b.reserved_ml', 'v.size_ml', 'v.sale_price', 'business.settings']);
        $offers = [];

        foreach ($rows as $row) {
            /** @var array{decant_sizes_ml?: list<int>, decant_rounding_colones?: int} $settings */
            $settings = json_decode((string) $row->settings, true, flags: JSON_THROW_ON_ERROR);
            $sizes = $settings['decant_sizes_ml'] ?? BusinessSettings::DEFAULT_DECANT_SIZES_ML;
            sort($sizes);

            foreach ($sizes as $ml) {
                if ($ml <= (int) $row->remaining_ml - (int) $row->reserved_ml) {
                    $offers[] = new ShowcaseDecant((string) $row->id, (int) $row->size_ml, $ml,
                        DecantPrice::calculate((int) $row->sale_price, (int) $row->size_ml, $ml,
                            $settings['decant_rounding_colones'] ?? BusinessSettings::DEFAULT_DECANT_ROUNDING_COLONES));
                }
            }
        }

        return $offers;
    }

    /**
     * Apply every filter that was sent, all of them together.
     *
     * @param  Builder<ShowcasePerfumeModel>  $query
     */
    private function filter(Builder $query, ShowcaseFilters $filters, string $businessId): void
    {
        if ($filters->text !== null) {
            $pattern = $this->contains($filters->text);
            $query->where(fn (Builder $match): Builder => $match->whereRaw('brand ILIKE ?', [$pattern])->orWhereRaw('name ILIKE ?', [$pattern]));
        }

        if ($filters->family !== null) {
            $query->whereRaw('lower(family) = lower(?)', [$filters->family]);
        }

        if ($filters->note !== null) {
            $pattern = $this->contains($filters->note);
            $spellings = $this->matchingSpellings($this->noteUses($businessId), $filters->note, WordingKey::ofNote(...));
            $query->whereExists(
                fn (QueryBuilder $notes) => $notes->selectRaw('1')
                    ->from('perfume_notes as n')
                    ->whereColumn('n.perfume_id', 'perfumes.id')
                    ->whereColumn('n.business_id', 'perfumes.business_id')
                    ->where(fn (QueryBuilder $match) => $match->whereRaw('n.note ILIKE ?', [$pattern])->orWhereIn('n.note', $spellings)),
            );
        }

        foreach (['time_of_day' => $filters->moment, 'climate' => $filters->climate, 'occasion' => $filters->occasion] as $kind => $value) {
            if ($value !== null) {
                $spellings = $kind === 'occasion'
                    ? $this->matchingSpellings($this->occasionUses($businessId), $value, WordingKey::ofOccasion(...))
                    : [];
                $query->whereExists(
                    fn (QueryBuilder $tags) => $tags->selectRaw('1')
                        ->from('perfume_tags as t')
                        ->whereColumn('t.perfume_id', 'perfumes.id')
                        ->whereColumn('t.business_id', 'perfumes.business_id')
                        ->where('t.kind', $kind)
                        ->when($kind === 'occasion',
                            fn (QueryBuilder $filter) => $filter->whereIn('t.value', $spellings),
                            fn (QueryBuilder $filter) => $filter->whereRaw('lower(t.value) = lower(?)', [$value]),
                        ),
                );
            }
        }

        if ($filters->minPrice !== null) {
            $query->where('prices.price', '>=', $filters->minPrice);
        }

        if ($filters->maxPrice !== null) {
            $query->where('prices.price', '<=', $filters->maxPrice);
        }

        if ($filters->withDecants) {
            $this->withDecants($query);
        }
    }

    /**
     * Keep the perfumes with an open bottle of a sellable presentation whose free ml fit the smallest decant size of the
     * store: the same bottles that decantsOf offers in the detail.
     *
     * @param  Builder<ShowcasePerfumeModel>  $query
     */
    private function withDecants(Builder $query): void
    {
        $query->whereExists(
            fn (QueryBuilder $bottles) => $bottles->selectRaw('1')
                ->from('decant_bottles as b')
                ->join('perfume_variants as v', fn ($join) => $join->on('v.id', '=', 'b.perfume_variant_id')->on('v.business_id', '=', 'b.business_id'))
                ->join('businesses as business', 'business.id', '=', 'b.business_id')
                ->whereColumn('v.perfume_id', 'perfumes.id')
                ->whereColumn('v.business_id', 'perfumes.business_id')
                ->where('v.is_active', true)
                ->whereNotNull('v.sale_price')
                ->where('b.status', 'open')
                ->whereRaw(
                    "b.remaining_ml - b.reserved_ml >= (SELECT min(size::integer) FROM jsonb_array_elements_text(coalesce(nullif(business.settings->'decant_sizes_ml', 'null'::jsonb), ?::jsonb)) AS size)",
                    [json_encode(BusinessSettings::DEFAULT_DECANT_SIZES_ML, JSON_THROW_ON_ERROR)],
                ),
        );
    }

    /** A LIKE pattern that finds the text anywhere, with the wildcards of the text escaped so it is searched as typed. */
    private function contains(string $text): string
    {
        return '%'.addcslashes($text, '\\%_').'%';
    }

    private function toItem(ShowcasePerfumeModel $model): ShowcaseItem
    {
        $timeOfDay = [];
        $climate = [];
        $occasion = [];

        foreach ($model->tags as $tag) {
            /** @var ShowcaseTagModel $tag */
            match ($tag->kind) {
                'time_of_day' => $timeOfDay[] = $tag->value,
                'climate' => $climate[] = $tag->value,
                default => $occasion[] = $tag->value,
            };
        }

        return new ShowcaseItem(
            $model->id,
            $model->brand,
            $model->name,
            $model->concentration,
            $model->family,
            $model->image_path,
            null,
            ['time_of_day' => $timeOfDay, 'climate' => $climate, 'occasion' => $occasion],
            array_values($model->sellableVariants->map(
                fn (ShowcaseVariantModel $variant): ShowcaseVariant => new ShowcaseVariant($variant->id, $variant->size_ml, (int) $variant->sale_price),
            )->all()),
        );
    }
}
