<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Scheduling\Waitlist\Application\Contracts\CustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Infrastructure\Persistence\Queries\PostgresCustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Infrastructure\Persistence\Repositories\EloquentWaitlistEntryRepository;

final class WaitlistServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        WaitlistEntryRepository::class => EloquentWaitlistEntryRepository::class,
        CustomerWaitlistEntries::class => PostgresCustomerWaitlistEntries::class,
    ];
}
