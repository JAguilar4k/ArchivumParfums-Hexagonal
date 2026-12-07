<?php

declare(strict_types=1);

namespace Src\Recommendations\Recommender\Infrastructure\Catalog;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Src\Catalog\Showcase\Infrastructure\Persistence\Models\ShowcasePerfumeModel;
use Src\Recommendations\Recommender\Application\Contracts\RecommendableCatalog;
use Src\Recommendations\Recommender\Domain\ValueObjects\CatalogPerfume;
use Src\Recommendations\Recommender\Domain\ValueObjects\CatalogVariant;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use stdClass;

/**
 * Reads the catalog of the recommender from the read models of the showcase (#48), so both apply the one rule of what a
 * visitor may see: active perfumes with at least one active presentation that has a sale price, and only those
 * presentations. Its fields are the ones the showcase already publishes, plus the notes; never costs or settings.
 */
final readonly class ShowcaseRecommendableCatalog implements RecommendableCatalog
{
    /** Take the store of the address, which the query filters by; the row-level policy is the second barrier. */
    public function __construct(private BusinessContext $context, private BusinessTransaction $transaction) {}

    /**
     * The AI may take up to its limit to answer, so the request does not run inside a transaction (business:route,context):
     * the catalog is read in a short transaction of its own, pinned to the store for the row-level policies.
     *
     * A showcase may hold thousands of perfumes with tens of thousands of notes, so the rows are read as plain records
     * instead of models: hydrating every perfume with its relations took most of a second on each request with the
     * pilot catalog (self-audit of December 2026). The rule of what a visitor may see is still the one of the showcase
     * models: scopeVisible for the perfumes and the relation of the sellable presentations for the prices.
     */
    public function perfumes(): array
    {
        $businessId = $this->context->current()->value;

        return $this->transaction->run($businessId, function () use ($businessId): array {
            $visible = fn (): Builder => ShowcasePerfumeModel::query()->visible()->where('business_id', $businessId);

            $variants = $this->rowsOf(fn (ShowcasePerfumeModel $perfume): HasMany => $perfume->sellableVariants(), $visible(), $businessId, ['perfume_id', 'size_ml', 'sale_price']);
            $tags = $this->rowsOf(fn (ShowcasePerfumeModel $perfume): HasMany => $perfume->tags(), $visible(), $businessId, ['perfume_id', 'kind', 'value']);
            $notes = $this->rowsOf(fn (ShowcasePerfumeModel $perfume): HasMany => $perfume->notes(), $visible(), $businessId, ['perfume_id', 'note']);

            return array_values($visible()
                ->orderByRaw('lower(brand), lower(name), id')
                ->toBase()
                ->get(['id', 'brand', 'name', 'concentration', 'family', 'image_path'])
                ->map(fn (stdClass $perfume): CatalogPerfume => $this->toPerfume(
                    $perfume,
                    $variants->get($perfume->id, new Collection),
                    $tags->get($perfume->id, new Collection),
                    $notes->get($perfume->id, new Collection),
                ))
                ->all());
        });
    }

    /**
     * The rows of one relation of the showcase perfume for every visible perfume of the store, by perfume, keeping the
     * conditions and the order of the relation.
     *
     * @param  Closure(ShowcasePerfumeModel): HasMany<covariant Model, ShowcasePerfumeModel>  $relation
     * @param  Builder<ShowcasePerfumeModel>  $visible
     * @param  list<string>  $columns
     * @return Collection<array-key, Collection<int, stdClass>>
     */
    private function rowsOf(Closure $relation, Builder $visible, string $businessId, array $columns): Collection
    {
        /** @var HasMany<covariant Model, ShowcasePerfumeModel> $query */
        $query = Relation::noConstraints(fn (): HasMany => $relation(new ShowcasePerfumeModel));

        return $query->getQuery()
            ->where('business_id', $businessId)
            ->whereIn('perfume_id', $visible->select('id'))
            ->toBase()
            ->get($columns)
            ->groupBy('perfume_id');
    }

    /**
     * @param  Collection<int, stdClass>  $variants
     * @param  Collection<int, stdClass>  $tags
     * @param  Collection<int, stdClass>  $notes
     */
    private function toPerfume(stdClass $model, Collection $variants, Collection $tags, Collection $notes): CatalogPerfume
    {
        $tagsByKind = ['time_of_day' => [], 'climate' => [], 'occasion' => []];
        foreach ($tags->sortBy('value') as $tag) {
            match ($tag->kind) {
                'time_of_day' => $tagsByKind['time_of_day'][] = (string) $tag->value,
                'climate' => $tagsByKind['climate'][] = (string) $tag->value,
                default => $tagsByKind['occasion'][] = (string) $tag->value,
            };
        }

        // A note may be in more than one layer of the pyramid; the recommender only needs its name once.
        $names = [];
        foreach ($notes->sortBy('note') as $note) {
            $names[mb_strtolower((string) $note->note)] ??= (string) $note->note;
        }

        return new CatalogPerfume(
            (string) $model->id,
            (string) $model->brand,
            (string) $model->name,
            $model->concentration === null ? null : (string) $model->concentration,
            $model->family === null ? null : (string) $model->family,
            array_values($names),
            $tagsByKind,
            array_values($variants->map(
                fn (stdClass $variant): CatalogVariant => new CatalogVariant((int) $variant->size_ml, (int) $variant->sale_price),
            )->all()),
            $model->image_path === null ? null : (string) $model->image_path,
        );
    }
}
