<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Src\Scheduling\Appointments\Domain\Events\AppointmentCancelled;
use Src\Scheduling\Waitlist\Application\Contracts\CustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Application\Contracts\WaitlistOfferDeadlines;
use Src\Scheduling\Waitlist\Domain\Contracts\WaitlistEntryRepository;
use Src\Scheduling\Waitlist\Infrastructure\Persistence\Queries\PostgresCustomerWaitlistEntries;
use Src\Scheduling\Waitlist\Infrastructure\Persistence\Repositories\EloquentWaitlistEntryRepository;
use Src\Scheduling\Waitlist\Infrastructure\Queue\QueuedWaitlistOfferDeadlines;
use Src\Scheduling\Waitlist\Infrastructure\Queue\QueueFreedSlotOffer;

final class WaitlistServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        WaitlistEntryRepository::class => EloquentWaitlistEntryRepository::class,
        WaitlistOfferDeadlines::class => QueuedWaitlistOfferDeadlines::class,
        CustomerWaitlistEntries::class => PostgresCustomerWaitlistEntries::class,
    ];

    public function boot(): void
    {
        Event::listen(AppointmentCancelled::class, QueueFreedSlotOffer::class);
    }
}
