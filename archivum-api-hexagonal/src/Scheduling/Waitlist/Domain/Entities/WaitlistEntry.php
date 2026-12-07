<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Domain\Entities;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Src\Scheduling\Shared\Domain\ValueObjects\TimeOfDay;
use Src\Scheduling\Waitlist\Domain\Exceptions\InvalidWaitlistEntryTransitionException;
use Src\Scheduling\Waitlist\Domain\Exceptions\WaitlistOfferException;
use Src\Scheduling\Waitlist\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\CustomerId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\ServiceId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\TimeWindow;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Scheduling\Waitlist\Domain\ValueObjects\WaitlistEntryStatus;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\MemberId;

final class WaitlistEntry
{
    private function __construct(
        public readonly WaitlistEntryId $id,
        public readonly BusinessId $businessId,
        public readonly ServiceId $serviceId,
        public readonly CustomerId $customerId,
        public readonly string $date,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?TimeWindow $timeWindow,
        public readonly ?MemberId $memberId,
        private WaitlistEntryStatus $status,
        private ?AppointmentId $offeredAppointmentId,
        private ?DateTimeImmutable $offerExpiresAt,
    ) {
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts) !== 1
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidValueException('scheduling.waitlist.invalid_date');
        }

        $validOffer = match ($status) {
            WaitlistEntryStatus::Waiting, WaitlistEntryStatus::Cancelled => $offeredAppointmentId === null && $offerExpiresAt === null,
            WaitlistEntryStatus::Offered, WaitlistEntryStatus::Accepted => $offeredAppointmentId !== null && $offerExpiresAt !== null,
            WaitlistEntryStatus::Expired => true,
        };

        if (! $validOffer) {
            throw new InvalidValueException('scheduling.waitlist.invalid_offer');
        }
    }

    public static function create(
        WaitlistEntryId $id,
        BusinessId $businessId,
        ServiceId $serviceId,
        CustomerId $customerId,
        string $date,
        DateTimeImmutable $createdAt,
        ?TimeWindow $timeWindow = null,
        ?MemberId $memberId = null,
    ): self {
        return new self($id, $businessId, $serviceId, $customerId, $date, $createdAt, $timeWindow, $memberId, WaitlistEntryStatus::Waiting, null, null);
    }

    public static function reconstitute(
        WaitlistEntryId $id,
        BusinessId $businessId,
        ServiceId $serviceId,
        CustomerId $customerId,
        string $date,
        DateTimeImmutable $createdAt,
        ?TimeWindow $timeWindow,
        ?MemberId $memberId,
        WaitlistEntryStatus $status,
        ?AppointmentId $offeredAppointmentId,
        ?DateTimeImmutable $offerExpiresAt,
    ): self {
        return new self($id, $businessId, $serviceId, $customerId, $date, $createdAt, $timeWindow, $memberId, $status, $offeredAppointmentId, $offerExpiresAt);
    }

    public function status(): WaitlistEntryStatus
    {
        return $this->status;
    }

    public function offeredAppointmentId(): ?AppointmentId
    {
        return $this->offeredAppointmentId;
    }

    public function offerExpiresAt(): ?DateTimeImmutable
    {
        return $this->offerExpiresAt;
    }

    /** Whether the entry still takes part in candidate selection on the business's current date. */
    public function isWaitingOn(DateTimeImmutable $now, DateTimeZone $businessTimezone): bool
    {
        return $this->status === WaitlistEntryStatus::Waiting
            && $this->date >= $now->setTimezone($businessTimezone)->format('Y-m-d');
    }

    /** Match a freed slot of this business against the entry's service and local preferences. */
    public function isCompatibleWith(
        ServiceId $serviceId,
        MemberId $memberId,
        DateTimeImmutable $startsAt,
        DateTimeZone $businessTimezone,
        ?TimeOfDay $closingTime,
    ): bool {
        $localStart = $startsAt->setTimezone($businessTimezone);

        return $this->serviceId->equals($serviceId)
            && $this->date === $localStart->format('Y-m-d')
            && ($this->memberId === null || $this->memberId->equals($memberId))
            && ($this->timeWindow !== TimeWindow::Night || $closingTime !== null)
            && ($this->timeWindow === null || $this->timeWindow->contains(TimeOfDay::fromString($localStart->format('H:i')), $closingTime));
    }

    /** Attach the identity of the held appointment when its offer can still have a positive duration. */
    public function offer(AppointmentId $appointmentId, DateTimeImmutable $startsAt, DateTimeImmutable $now, int $holdHours): bool
    {
        $this->assertTransitionTo(WaitlistEntryStatus::Offered);

        if ($holdHours < 0) {
            throw new InvalidValueException('scheduling.waitlist.invalid_hold_hours');
        }

        $deadline = min($now->add(new DateInterval("PT{$holdHours}H")), $startsAt->sub(new DateInterval('PT1H')));
        if ($deadline <= $now) {
            return false;
        }

        $this->offeredAppointmentId = $appointmentId;
        $this->offerExpiresAt = $deadline;
        $this->status = WaitlistEntryStatus::Offered;

        return true;
    }

    public function accept(DateTimeImmutable $now): void
    {
        $this->assertTransitionTo(WaitlistEntryStatus::Accepted);

        if ($now >= $this->offerExpiresAt) {
            throw new WaitlistOfferException('scheduling.waitlist.offer_expired');
        }

        $this->status = WaitlistEntryStatus::Accepted;
    }

    public function expire(DateTimeImmutable $now): void
    {
        $this->assertTransitionTo(WaitlistEntryStatus::Expired);

        if ($now < $this->offerExpiresAt) {
            throw new WaitlistOfferException('scheduling.waitlist.offer_still_open');
        }

        $this->status = WaitlistEntryStatus::Expired;
    }

    public function cancel(): void
    {
        $this->assertTransitionTo(WaitlistEntryStatus::Cancelled);

        $this->status = WaitlistEntryStatus::Cancelled;
    }

    private function assertTransitionTo(WaitlistEntryStatus $target): void
    {
        if (! $this->status->canTransitionTo($target)) {
            throw InvalidWaitlistEntryTransitionException::from($this->status, $target);
        }
    }
}
