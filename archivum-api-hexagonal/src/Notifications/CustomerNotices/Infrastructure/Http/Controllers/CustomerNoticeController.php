<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Src\Accounts\Users\Infrastructure\Tenancy\CustomerBusinessContext;
use Src\Notifications\CustomerNotices\Application\UseCases\ListMyNotices;
use Src\Notifications\CustomerNotices\Application\UseCases\MarkAllNoticesAsRead;
use Src\Notifications\CustomerNotices\Application\UseCases\MarkNoticeAsRead;
use Src\Notifications\CustomerNotices\Infrastructure\Http\Requests\IndexNotices;
use Src\Notifications\CustomerNotices\Infrastructure\Http\Resources\CustomerNotice;
use Src\Shared\Domain\Contracts\BusinessContext;

final readonly class CustomerNoticeController
{
    /** List the customer's notices from newest to oldest. */
    public function index(IndexNotices $request, CustomerBusinessContext $context): AnonymousResourceCollection
    {
        app()->instance(BusinessContext::class, $context);
        $page = app(ListMyNotices::class)->execute(
            $context,
            (string) $request->user()?->getAuthIdentifier(),
            $request->integer('no_leidos') === 1,
            $request->integer('pagina', 1),
            $request->integer('por_pagina', 15),
        );

        return CustomerNotice::collection(new LengthAwarePaginator($page->items, $page->total, $page->perPage, $page->page,
            ['path' => $request->url(), 'query' => $request->query(), 'pageName' => 'pagina']));
    }

    /** Mark one notice as read, keeping its first read date on repeat requests. */
    public function markAsRead(Request $request, string $aviso, MarkNoticeAsRead $mark): CustomerNotice
    {
        return new CustomerNotice($mark->execute(
            $aviso,
            (string) $request->user()?->getAuthIdentifier(),
            now()->toIso8601String(),
        ));
    }

    /** Mark the customer's unread notices in each of their stores. */
    public function markAllAsRead(Request $request, CustomerBusinessContext $context): Response
    {
        app()->instance(BusinessContext::class, $context);
        app(MarkAllNoticesAsRead::class)->execute($context, (string) $request->user()?->getAuthIdentifier(), now()->toIso8601String());

        return response()->noContent();
    }
}
