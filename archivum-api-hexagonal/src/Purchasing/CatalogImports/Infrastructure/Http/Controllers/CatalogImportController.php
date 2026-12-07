<?php

declare(strict_types=1);

namespace Src\Purchasing\CatalogImports\Infrastructure\Http\Controllers;

use Dedoc\Scramble\Attributes\Header;
use Dedoc\Scramble\Attributes\PathParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Src\Purchasing\CatalogImports\Application\UseCases\ConfirmCatalogImport;
use Src\Purchasing\CatalogImports\Application\UseCases\GetCatalogImport;
use Src\Purchasing\CatalogImports\Application\UseCases\ListCatalogImports;
use Src\Purchasing\CatalogImports\Application\UseCases\PreviewCatalogImport;
use Src\Purchasing\CatalogImports\Domain\Exceptions\CatalogImportInputException;
use Src\Purchasing\CatalogImports\Infrastructure\Http\Requests\IndexCatalogImports;
use Src\Purchasing\CatalogImports\Infrastructure\Http\Requests\StoreCatalogImport;
use Src\Purchasing\CatalogImports\Infrastructure\Http\Resources\CatalogImportPreviewResource;
use Src\Purchasing\CatalogImports\Infrastructure\Http\Resources\CatalogImportResource;
use Src\Purchasing\CatalogImports\Infrastructure\Http\Resources\CatalogImportStatsResource;

final readonly class CatalogImportController
{
    public function index(IndexCatalogImports $request, ListCatalogImports $list): AnonymousResourceCollection
    {
        $page = $list->execute($request->integer('pagina', 1), $request->integer('por_pagina', 15));

        return CatalogImportResource::collection(new LengthAwarePaginator(
            $page->items,
            $page->total,
            $page->perPage,
            $page->page,
            ['path' => $request->url(), 'query' => $request->query(), 'pageName' => 'pagina'],
        ));
    }

    #[Header('Location', 'URL de la vista previa de la importación.', type: 'string', format: 'uri', required: true, status: 201)]
    public function store(StoreCatalogImport $request, PreviewCatalogImport $preview): JsonResponse
    {
        try {
            $import = $preview->execute($request->toCommand());
        } catch (CatalogImportInputException $exception) {
            $messages = [];
            foreach ($exception->parameters() as $field => $key) {
                $messages[$field] = __((string) $key);
            }
            throw ValidationException::withMessages($messages);
        }

        return (new CatalogImportPreviewResource($import))
            ->response($request)
            ->setStatusCode(JsonResponse::HTTP_CREATED)
            ->header('Location', route('purchasing.catalog-imports.show', ['importacion' => $import->id]));
    }

    #[PathParameter('importacion', format: 'uuid')]
    public function show(string $importacion, GetCatalogImport $get): CatalogImportPreviewResource
    {
        return new CatalogImportPreviewResource($get->execute($importacion));
    }

    #[PathParameter('importacion', format: 'uuid')]
    public function confirm(string $importacion, ConfirmCatalogImport $confirm): CatalogImportStatsResource
    {
        return new CatalogImportStatsResource($confirm->execute($importacion));
    }
}
