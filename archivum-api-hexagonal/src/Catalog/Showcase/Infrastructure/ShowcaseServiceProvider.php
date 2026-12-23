<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Infrastructure;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Src\Catalog\Showcase\Application\Contracts\ShowcaseReader;
use Src\Catalog\Showcase\Application\UseCases\GetShowcase;
use Src\Catalog\Showcase\Infrastructure\Cache\CachedShowcaseReader;
use Src\Catalog\Showcase\Infrastructure\Mcp\SearchPerfumesTool;
use Src\Catalog\Showcase\Infrastructure\Persistence\PostgresShowcaseReader;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\FileStorage;
use Src\Shared\Infrastructure\Storage\LaravelFileStorage;

final class ShowcaseServiceProvider extends ServiceProvider
{
    /**
     * Ports of the module bound to their adapters.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        FileStorage::class => LaravelFileStorage::class,
    ];

    /** Put the cache in front of the reader, so no use case knows it is there (#188). */
    public function register(): void
    {
        $this->app->bind(ShowcaseReader::class, fn (Application $app): CachedShowcaseReader => new CachedShowcaseReader(
            $app->make(PostgresShowcaseReader::class),
            $app->make(BusinessContext::class),
        ));

        // The assistant reads in a READ ONLY transaction, where the cache could not store an answer (#186).
        $this->app->when(SearchPerfumesTool::class)->needs(GetShowcase::class)->give(fn (Application $app): GetShowcase => new GetShowcase(
            $app->make(PostgresShowcaseReader::class),
            $app->make(FileStorage::class),
        ));
    }
}
