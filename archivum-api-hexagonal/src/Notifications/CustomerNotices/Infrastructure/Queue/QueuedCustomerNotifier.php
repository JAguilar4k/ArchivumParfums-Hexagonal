<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Queue;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Src\Notifications\CustomerNotices\Infrastructure\Jobs\SendCustomerNoticeJob;
use Src\Notifications\CustomerNotices\Infrastructure\Jobs\SendMailNoticeJob;
use Src\Notifications\CustomerNotices\Infrastructure\Jobs\StoreAppNoticeJob;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Throwable;

/** Queue one job for each active channel, so a channel that fails does not stop the others. */
final readonly class QueuedCustomerNotifier implements CustomerNotifier
{
    /**
     * The job of each channel of ARCHIVUM_NOTIFICATION_CHANNELS.
     *
     * @var array<string, class-string<SendCustomerNoticeJob|SendMailNoticeJob|StoreAppNoticeJob>>
     */
    public const array JOBS = [
        'mail' => SendMailNoticeJob::class,
        'app' => StoreAppNoticeJob::class,
        'whatsapp' => SendCustomerNoticeJob::class,
    ];

    /** @param  list<key-of<self::JOBS>>  $channels */
    public function __construct(private array $channels) {}

    public function schedule(CustomerNotice $notice, string $businessId, string $customerId, string $reference, array $details = []): void
    {
        foreach ($this->channels as $channel) {
            if ($channel === 'whatsapp' && ! in_array($notice, [CustomerNotice::OrderPlaced, CustomerNotice::AppointmentBooked], true)) {
                continue;
            }

            DB::afterCommit(function () use ($channel, $notice, $businessId, $customerId, $reference, $details): void {
                try {
                    self::JOBS[$channel]::dispatch($notice, $businessId, $customerId, $reference, $details)->beforeCommit();
                } catch (Throwable) {
                    Log::warning('Customer notice dispatch failed.', [
                        'notice_type' => $notice->value,
                        'customer_id' => $customerId,
                        'channel' => $channel,
                    ]);
                }
            });
        }
    }
}
