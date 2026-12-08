<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Jobs;

use DateTimeImmutable;
use Src\Scheduling\Appointments\Application\UseCases\SendAppointmentReminder;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentReminderType;
use Src\Shared\Infrastructure\Queue\IdempotentJob;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;

final class SendAppointmentReminderJob extends IdempotentJob
{
    public function __construct(
        public readonly string $reminderId,
        public readonly string $appointmentId,
        public readonly string $businessId,
        public readonly AppointmentReminderType $type,
        public readonly string $expectedStart,
    ) {}

    public function uniqueId(): string
    {
        return $this->reminderId;
    }

    /** @return list<ScopeJobToBusiness> */
    public function middleware(): array
    {
        return [new ScopeJobToBusiness($this->businessId)];
    }

    public function handle(SendAppointmentReminder $send): void
    {
        $send->execute($this->reminderId, $this->appointmentId, $this->type, new DateTimeImmutable($this->expectedStart), now()->toDateTimeImmutable());
    }
}
