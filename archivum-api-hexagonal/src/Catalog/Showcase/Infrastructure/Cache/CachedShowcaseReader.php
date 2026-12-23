<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Infrastructure\Cache;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Src\Catalog\Showcase\Application\Contracts\ShowcaseReader;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseDecant;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseDetail;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseFilters;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseItem;
use Src\Catalog\Showcase\Application\DTOs\ShowcasePage;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseVariant;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Infrastructure\Cache\CatalogVersion;
use Throwable;

/**
 * The showcase of a store from the cache, or from the reader it wraps when the cache does not have it or fails. Only
 * arrays go in, because the cache of the application unserializes no classes.
 */
final readonly class CachedShowcaseReader implements ShowcaseReader
{
    /** The longest a visitor could see an old answer if a change did not reach CatalogVersion. */
    public const int SECONDS = 600;

    public function __construct(private ShowcaseReader $reader, private BusinessContext $context) {}

    public function page(ShowcaseFilters $filters): ShowcasePage
    {
        return $this->remember('page', $this->normalized($filters), fn (): ShowcasePage => $this->reader->page($filters), fn (array $page): ShowcasePage => new ShowcasePage(...[
            ...$page,
            'items' => array_map(fn (array $item): ShowcaseItem => new ShowcaseItem(...[...$item, 'variants' => $this->variants($item['variants'])]), $page['items']),
        ]));
    }

    public function find(string $perfumeId): ?ShowcaseDetail
    {
        return $this->remember('perfume', [strtolower($perfumeId)], fn (): ?ShowcaseDetail => $this->reader->find($perfumeId), fn (array $detail): ShowcaseDetail => new ShowcaseDetail(...[
            ...$detail,
            'variants' => $this->variants($detail['variants']),
            'decants' => array_map(fn (array $decant): ShowcaseDecant => new ShowcaseDecant(...$decant), $detail['decants']),
        ]));
    }

    public function notes(): array
    {
        return $this->remember('notes', [], fn (): array => $this->reader->notes(), $this->names(...));
    }

    public function occasions(): array
    {
        return $this->remember('occasions', [], fn (): array => $this->reader->occasions(), $this->names(...));
    }

    /**
     * Answer from the cache, or read it and leave it there. The version is read before the catalog, so an answer never
     * goes under a version newer than its data. Something not found is not kept: any address could ask for it.
     *
     * @template TAnswer of object|array|null
     *
     * @param  array<array-key, scalar|null>  $parameters
     * @param  Closure(): TAnswer  $read
     * @param  Closure(array<array-key, mixed>): TAnswer  $restore
     * @return TAnswer
     */
    private function remember(string $route, array $parameters, Closure $read, Closure $restore): object|array|null
    {
        $business = $this->context->current()->value;
        $key = $this->attempt(fn (): string => implode(':', [
            'showcase', $business, CatalogVersion::of($business), $route, hash('xxh128', json_encode($parameters, JSON_THROW_ON_ERROR)),
        ]));

        if ($key === null) {
            return $read();
        }

        $stored = $this->attempt(function () use ($key, $restore): mixed {
            $answer = Cache::get($key);

            return is_array($answer) ? $restore($answer) : null;
        });

        if ($stored !== null) {
            return $stored;
        }

        $answer = $read();

        if ($answer !== null) {
            $this->attempt(fn (): bool => Cache::put($key, json_decode(json_encode($answer, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR), self::SECONDS));
        }

        return $answer;
    }

    /**
     * Use the cache without depending on it. The database store shares the transaction of the request, and PostgreSQL
     * aborts a whole transaction when one statement fails, so each use has its own savepoint.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult|null
     */
    private function attempt(Closure $operation): mixed
    {
        try {
            return DB::transaction(fn (): mixed => $operation());
        } catch (Throwable $exception) {
            Log::warning('The showcase cache failed.', ['exception' => $exception::class]);

            return null;
        }
    }

    /**
     * The filters as part of a key. The searches ignore the case of the plain letters, so it does not make another key.
     *
     * @return array<string, scalar|null>
     */
    private function normalized(ShowcaseFilters $filters): array
    {
        return array_map(fn (mixed $value): mixed => is_string($value) ? strtolower($value) : $value, get_object_vars($filters));
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     * @return list<ShowcaseVariant>
     */
    private function variants(array $variants): array
    {
        return array_map(fn (array $variant): ShowcaseVariant => new ShowcaseVariant(...$variant), $variants);
    }

    /**
     * @param  array<array-key, mixed>  $names
     * @return list<string>
     */
    private function names(array $names): array
    {
        return array_values(array_filter($names, is_string(...)));
    }
}
