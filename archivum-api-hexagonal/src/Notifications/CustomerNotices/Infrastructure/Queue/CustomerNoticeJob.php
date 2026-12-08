<?php

declare(strict_types=1);

namespace Src\Notifications\CustomerNotices\Infrastructure\Queue;

use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Src\Shared\Domain\Contracts\AppointmentReminderDelivery;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;
use Throwable;

abstract class CustomerNoticeJob extends IdempotentJob
{
    protected const string RETRY_CONFIG = 'archivum.notifications.retry';

    protected const string CHANNEL = '';

    /** @param array<string, string> $details */
    public function __construct(
        public readonly CustomerNotice $notice,
        public readonly string $businessId,
        public readonly string $customerId,
        public readonly string $reference,
        public readonly array $details,
    ) {}

    public function uniqueId(): string
    {
        return $this->notice->value.':'.$this->businessId.':'.$this->reference;
    }

    /** @return list<Closure|ScopeJobToBusiness> */
    public function middleware(): array
    {
        return [
            function (self $job, Closure $next): mixed {
                try {
                    return $next($job);
                } catch (Throwable) {
                    // Provider errors and database exceptions can include the recipient or the notice text.
                    throw new RuntimeException('Customer notice delivery failed.');
                }
            },
            new ScopeJobToBusiness($this->businessId),
            function (self $job, Closure $next): mixed {
                if (in_array($this->notice, [CustomerNotice::AppointmentReminderFirst, CustomerNotice::AppointmentReminderSecond], true)
                    && ! app(AppointmentReminderDelivery::class)->isCurrent(
                        $this->details['reminder_id'],
                        $this->reference,
                        new DateTimeImmutable($this->details['expected_start']),
                        now()->toDateTimeImmutable(),
                    )) {
                    return null;
                }

                return $next($job);
            },
        ];
    }

    public function failed(): void
    {
        Log::error('Customer notice exhausted its attempts.', [
            'notice_type' => $this->notice->value,
            'customer_id' => $this->customerId,
            'channel' => static::CHANNEL,
        ]);
    }
}
