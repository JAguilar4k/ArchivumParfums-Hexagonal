<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Http\Controllers;

use Closure;
use Dedoc\Scramble\Attributes\Header;
use Dedoc\Scramble\Attributes\PathParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Src\Purchasing\PurchaseOrders\Application\UseCases\CancelPurchaseOrder;
use Src\Purchasing\PurchaseOrders\Application\UseCases\DraftPurchaseOrder;
use Src\Purchasing\PurchaseOrders\Application\UseCases\GetPurchaseOrder;
use Src\Purchasing\PurchaseOrders\Application\UseCases\ListPurchaseOrders;
use Src\Purchasing\PurchaseOrders\Application\UseCases\ReceivePurchaseOrder;
use Src\Purchasing\PurchaseOrders\Application\UseCases\RecordPurchaseOrderPayment;
use Src\Purchasing\PurchaseOrders\Application\UseCases\SendPurchaseOrder;
use Src\Purchasing\PurchaseOrders\Application\UseCases\UpdatePurchaseOrderDraft;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderInputException;
use Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests\IndexPurchaseOrders;
use Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests\PatchPurchaseOrder;
use Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests\PayPurchaseOrder;
use Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests\ReceivePurchaseOrderLines;
use Src\Purchasing\PurchaseOrders\Infrastructure\Http\Requests\StorePurchaseOrder;
use Src\Purchasing\PurchaseOrders\Infrastructure\Http\Resources\PurchaseOrderResource;

final readonly class PurchaseOrderController
{
    public function index(IndexPurchaseOrders $request, ListPurchaseOrders $list): AnonymousResourceCollection
    {
        $page = $list->execute($request->toFilters(), $request->integer('pagina', 1), $request->integer('por_pagina', 15));

        return PurchaseOrderResource::collection(new LengthAwarePaginator(
            $page->items,
            $page->total,
            $page->perPage,
            $page->page,
            ['path' => $request->url(), 'query' => $request->query(), 'pageName' => 'pagina'],
        ));
    }

    #[Header('Location', 'URL de la orden de compra.', type: 'string', format: 'uri', required: true, status: 201)]
    public function store(StorePurchaseOrder $request, DraftPurchaseOrder $draft, GetPurchaseOrder $get): JsonResponse
    {
        $id = $this->validating(fn (): string => $draft->execute($request->toCommand())->id->value);

        return (new PurchaseOrderResource($get->execute($id)))
            ->response($request)
            ->setStatusCode(JsonResponse::HTTP_CREATED)
            ->header('Location', route('purchasing.purchase-orders.show', ['orden' => $id]));
    }

    #[PathParameter('orden', format: 'uuid')]
    public function show(string $orden, GetPurchaseOrder $get): PurchaseOrderResource
    {
        return new PurchaseOrderResource($get->execute($orden));
    }

    #[PathParameter('orden', format: 'uuid')]
    public function update(PatchPurchaseOrder $request, string $orden, UpdatePurchaseOrderDraft $update, GetPurchaseOrder $get): PurchaseOrderResource
    {
        $this->validating(fn () => $update->execute($request->toCommand($orden)));

        return new PurchaseOrderResource($get->execute($orden));
    }

    #[PathParameter('orden', format: 'uuid')]
    public function send(string $orden, SendPurchaseOrder $send, GetPurchaseOrder $get): PurchaseOrderResource
    {
        $send->execute($orden, now()->toIso8601String());

        return new PurchaseOrderResource($get->execute($orden));
    }

    #[PathParameter('orden', format: 'uuid')]
    public function pay(PayPurchaseOrder $request, string $orden, RecordPurchaseOrderPayment $pay, GetPurchaseOrder $get): PurchaseOrderResource
    {
        $pay->execute($orden, $request->integer('monto'), $request->reference());

        return new PurchaseOrderResource($get->execute($orden));
    }

    #[PathParameter('orden', format: 'uuid')]
    public function receive(ReceivePurchaseOrderLines $request, string $orden, ReceivePurchaseOrder $receive, GetPurchaseOrder $get): PurchaseOrderResource
    {
        $this->validating(fn () => $receive->execute($orden, $request->quantities(), now()->toIso8601String()));

        return new PurchaseOrderResource($get->execute($orden));
    }

    #[PathParameter('orden', format: 'uuid')]
    public function cancel(string $orden, CancelPurchaseOrder $cancel, GetPurchaseOrder $get): PurchaseOrderResource
    {
        $cancel->execute($orden);

        return new PurchaseOrderResource($get->execute($orden));
    }

    /**
     * Answer 422 with the field of each problem the use case found.
     *
     * @template T
     *
     * @param  Closure(): T  $run
     * @return T
     */
    private function validating(Closure $run): mixed
    {
        try {
            return $run();
        } catch (PurchaseOrderInputException $exception) {
            throw ValidationException::withMessages(array_map(
                fn (int|string $key): string => (string) __((string) $key),
                $exception->parameters(),
            ));
        }
    }
}
