<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Catalog\Reviews\Application\Contracts\CustomerReviews;
use Src\Catalog\Reviews\Application\Contracts\Visits;
use Src\Catalog\Reviews\Domain\Contracts\ReviewRepository;
use Src\Catalog\Reviews\Infrastructure\Persistence\Queries\EloquentCustomerReviews;
use Src\Catalog\Reviews\Infrastructure\Persistence\Queries\PostgresVisits;
use Src\Catalog\Reviews\Infrastructure\Persistence\Repositories\EloquentReviewRepository;

final class ReviewsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        ReviewRepository::class => EloquentReviewRepository::class,
        Visits::class => PostgresVisits::class,
        CustomerReviews::class => EloquentCustomerReviews::class,
    ];
}
