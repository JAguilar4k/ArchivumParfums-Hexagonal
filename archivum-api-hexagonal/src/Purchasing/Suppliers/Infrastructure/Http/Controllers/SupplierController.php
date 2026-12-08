<?php

declare(strict_types=1);

namespace Src\Purchasing\Suppliers\Infrastructure\Http\Controllers;

use Dedoc\Scramble\Attributes\Header;
use Dedoc\Scramble\Attributes\PathParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Src\Purchasing\Suppliers\Application\UseCases\GetSupplier;
use Src\Purchasing\Suppliers\Application\UseCases\ListSuppliers;
use Src\Purchasing\Suppliers\Application\UseCases\RegisterSupplier;
use Src\Purchasing\Suppliers\Application\UseCases\UpdateSupplier;
use Src\Purchasing\Suppliers\Domain\Exceptions\DuplicateSupplierNameException;
use Src\Purchasing\Suppliers\Infrastructure\Http\Requests\IndexSuppliers;
use Src\Purchasing\Suppliers\Infrastructure\Http\Requests\PatchSupplier;
use Src\Purchasing\Suppliers\Infrastructure\Http\Requests\StoreSupplier;
use Src\Purchasing\Suppliers\Infrastructure\Http\Resources\SupplierResource;

final readonly class SupplierController
{
    public function index(IndexSuppliers $request, ListSuppliers $listSuppliers): AnonymousResourceCollection
    {
        $page = $listSuppliers->execute($request->integer('pagina', 1), $request->integer('por_pagina', 15));

        return SupplierResource::collection(new LengthAwarePaginator(
            $page->items,
            $page->total,
            $page->perPage,
            $page->page,
            ['path' => $request->url(), 'query' => $request->query(), 'pageName' => 'pagina'],
        ));
    }

    #[PathParameter('proveedor', format: 'uuid')]
    public function show(string $proveedor, GetSupplier $getSupplier): SupplierResource
    {
        return new SupplierResource($getSupplier->execute($proveedor));
    }

    #[Header('Location', 'URL del proveedor registrado.', type: 'string', format: 'uri', required: true, status: 201)]
    public function store(StoreSupplier $request, RegisterSupplier $registerSupplier, GetSupplier $getSupplier): JsonResponse
    {
        try {
            $supplier = $registerSupplier->execute($request->toCommand());
        } catch (DuplicateSupplierNameException $exception) {
            throw ValidationException::withMessages(['nombre' => __($exception->translationKey())]);
        }

        return (new SupplierResource($getSupplier->execute($supplier->id->value)))
            ->response($request)
            ->setStatusCode(JsonResponse::HTTP_CREATED)
            ->header('Location', route('purchasing.suppliers.show', ['proveedor' => $supplier->id->value]));
    }

    #[PathParameter('proveedor', format: 'uuid')]
    public function update(PatchSupplier $request, string $proveedor, UpdateSupplier $updateSupplier, GetSupplier $getSupplier): SupplierResource
    {
        try {
            $updateSupplier->execute($request->toCommand($proveedor));
        } catch (DuplicateSupplierNameException $exception) {
            throw ValidationException::withMessages(['nombre' => __($exception->translationKey())]);
        }

        return new SupplierResource($getSupplier->execute($proveedor));
    }
}
