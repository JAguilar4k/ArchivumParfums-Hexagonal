<?php

declare(strict_types=1);

namespace Src\Catalog\Showcase\Infrastructure\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Src\Catalog\Perfumes\Infrastructure\Http\PerfumeVocabulary;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseFilters;
use Src\Catalog\Showcase\Application\DTOs\ShowcaseItem;
use Src\Catalog\Showcase\Application\UseCases\GetShowcase;
use Src\Catalog\Showcase\Infrastructure\Http\Requests\IndexShowcase;
use Src\Catalog\Showcase\Infrastructure\Http\Resources\ShowcasePerfume;
use Src\Shared\Infrastructure\Mcp\ToolArguments;

/** The perfumes of the showcase with its same filters, so an inactive one never appears. */
#[IsReadOnly]
final class SearchPerfumesTool extends Tool
{
    protected string $name = 'buscar_perfumes';

    public function __construct(
        private readonly ToolArguments $arguments,
        private readonly GetShowcase $showcase,
    ) {}

    public function title(): string
    {
        return __('assistant.perfumes.title');
    }

    public function description(): string
    {
        return __('assistant.perfumes.description');
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'texto' => $schema->string()->description(__('assistant.perfumes.text')),
            'familia' => $schema->string()->description(__('assistant.perfumes.family')),
            'nota' => $schema->string()->description(__('assistant.perfumes.note')),
            'momento' => $schema->string()->enum(array_keys(PerfumeVocabulary::MOMENTS)),
            'clima' => $schema->string()->enum(array_keys(PerfumeVocabulary::CLIMATES)),
            'ocasion' => $schema->string()->description(__('assistant.perfumes.occasion')),
            'precio_minimo' => $schema->integer()->min(0)->description(__('assistant.perfumes.colones')),
            'precio_maximo' => $schema->integer()->min(0)->description(__('assistant.perfumes.colones')),
            'orden' => $schema->string()->enum([ShowcaseFilters::PRICE_ASC, ShowcaseFilters::PRICE_DESC]),
            'con_decants' => $schema->boolean()->description(__('assistant.perfumes.with_decants')),
            'pagina' => $schema->integer()->min(1),
            'por_pagina' => $schema->integer()->min(1)->max(ShowcaseFilters::MAX_PER_PAGE),
        ];
    }

    /** @throws ValidationException when a filter is not valid */
    public function handle(Request $request): ResponseFactory
    {
        $page = $this->showcase->execute($this->arguments->validate(IndexShowcase::class, $request->all())->toFilters());
        $http = new HttpRequest;

        return Response::structured([
            // The sizes of the photo are for a browser.
            'perfumes' => array_map(fn (ShowcaseItem $item): array => Arr::except(new ShowcasePerfume($item)->resolve($http), 'foto_variantes'), $page->items),
            'total' => $page->total,
            'pagina' => $page->page,
            'por_pagina' => $page->perPage,
        ]);
    }
}
