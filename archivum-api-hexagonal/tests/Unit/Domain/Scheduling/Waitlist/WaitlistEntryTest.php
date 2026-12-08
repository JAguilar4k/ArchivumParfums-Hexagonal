<?php

declare(strict_types=1);

use Src\Scheduling\Shared\Domain\ValueObjects\TimeOfDay;
use Src\Scheduling\Waitlist\Domain\Entities\WaitlistEntry;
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

/**
 * @return array{id: WaitlistEntryId, businessId: BusinessId, serviceId: ServiceId, customerId: CustomerId, date: string, createdAt: DateTimeImmutable}
 */
function waitlistEntryArgs(): array
{
    return [
        'id' => new WaitlistEntryId('019a1f2e-7c3b-7d4e-9a10-2b3c4d5e6f70'),
        'businessId' => new BusinessId('019a1f2e-7c3b-7d4e-9a11-2b3c4d5e6f71'),
        'serviceId' => new ServiceId('019a1f2e-7c3b-7d4e-9a12-2b3c4d5e6f72'),
        'customerId' => new CustomerId('019a1f2e-7c3b-7d4e-9a13-2b3c4d5e6f73'),
        'date' => '2026-12-08',
        'createdAt' => new DateTimeImmutable('2026-12-07T08:00:00-06:00'),
    ];
}

function waitlistAppointmentId(): AppointmentId
{
    return new AppointmentId('019a1f2e-7c3b-7d4e-9a14-2b3c4d5e6f74');
}

function storedWaitlistEntry(WaitlistEntryStatus $status): WaitlistEntry
{
    $hasOffer = in_array($status, [WaitlistEntryStatus::Offered, WaitlistEntryStatus::Accepted, WaitlistEntryStatus::Expired], true);

    return WaitlistEntry::reconstitute(
        ...waitlistEntryArgs(),
        timeWindow: TimeWindow::Afternoon,
        memberId: null,
        status: $status,
        offeredAppointmentId: $hasOffer ? waitlistAppointmentId() : null,
        offerExpiresAt: $hasOffer ? new DateTimeImmutable('2026-12-08T11:00:00-06:00') : null,
    );
}

test('R19: registers a waiting entry for a local date with optional preferences', function (): void {
    $args = waitlistEntryArgs();
    $entry = WaitlistEntry::create(...$args);

    expect($entry->id)->toBe($args['id'])
        ->and($entry->businessId)->toBe($args['businessId'])
        ->and($entry->serviceId)->toBe($args['serviceId'])
        ->and($entry->customerId)->toBe($args['customerId'])
        ->and($entry->date)->toBe('2026-12-08')
        ->and($entry->createdAt)->toBe($args['createdAt'])
        ->and($entry->timeWindow)->toBeNull()
        ->and($entry->memberId)->toBeNull()
        ->and($entry->status())->toBe(WaitlistEntryStatus::Waiting)
        ->and($entry->offeredAppointmentId())->toBeNull()
        ->and($entry->offerExpiresAt())->toBeNull();
});

test('rejects an invalid local date', function (string $date): void {
    $args = [...waitlistEntryArgs(), 'date' => $date];

    expect(fn () => WaitlistEntry::create(...$args))
        ->toThrow(InvalidValueException::class, 'scheduling.waitlist.invalid_date');
})->with(['2026-02-29', '2026-12-8', '2026-12-08T00:00:00Z']);

test('R20: offers the held appointment until the earlier of the configured hold time and the cutoff', function (string $startsAt, int $holdHours, string $deadline): void {
    $entry = WaitlistEntry::create(...waitlistEntryArgs());
    $appointmentId = waitlistAppointmentId();

    $offered = $entry->offer($appointmentId, new DateTimeImmutable($startsAt), new DateTimeImmutable('2026-12-08T09:00:00-06:00'), $holdHours);

    expect($offered)->toBeTrue()
        ->and($entry->status())->toBe(WaitlistEntryStatus::Offered)
        ->and($entry->offeredAppointmentId())->toBe($appointmentId)
        ->and($entry->offerExpiresAt()?->format(DATE_ATOM))->toBe($deadline);
})->with([
    'two hours with a start inside the ordinary booking notice' => ['2026-12-08T16:00:00-06:00', 2, '2026-12-08T11:00:00-06:00'],
    'a different store setting' => ['2026-12-08T16:00:00-06:00', 3, '2026-12-08T12:00:00-06:00'],
    'truncated to one hour before the start' => ['2026-12-08T10:30:00-06:00', 2, '2026-12-08T09:30:00-06:00'],
]);

test('R21: leaves an entry waiting when the offer would have no time left', function (string $startsAt, int $holdHours): void {
    $entry = WaitlistEntry::create(...waitlistEntryArgs());

    $offered = $entry->offer(waitlistAppointmentId(), new DateTimeImmutable($startsAt), new DateTimeImmutable('2026-12-08T09:00:00-06:00'), $holdHours);

    expect($offered)->toBeFalse()
        ->and($entry->status())->toBe(WaitlistEntryStatus::Waiting)
        ->and($entry->offeredAppointmentId())->toBeNull()
        ->and($entry->offerExpiresAt())->toBeNull();
})->with([
    'at the cutoff' => ['2026-12-08T10:00:00-06:00', 2],
    'past the cutoff' => ['2026-12-08T09:59:59-06:00', 2],
    'hold disabled' => ['2026-12-08T16:00:00-06:00', 0],
]);

test('rejects a negative hold time', function (): void {
    $entry = WaitlistEntry::create(...waitlistEntryArgs());

    expect(fn () => $entry->offer(waitlistAppointmentId(), new DateTimeImmutable('2026-12-08T16:00:00-06:00'), new DateTimeImmutable('2026-12-08T09:00:00-06:00'), -1))
        ->toThrow(InvalidValueException::class, 'scheduling.waitlist.invalid_hold_hours');
});

test('R21: accepts a reconstituted offer before its deadline and retains its details', function (): void {
    $entry = storedWaitlistEntry(WaitlistEntryStatus::Offered);

    $entry->accept(new DateTimeImmutable('2026-12-08T10:59:59-06:00'));

    expect($entry->status())->toBe(WaitlistEntryStatus::Accepted)
        ->and($entry->timeWindow)->toBe(TimeWindow::Afternoon)
        ->and($entry->offeredAppointmentId())->toEqual(waitlistAppointmentId())
        ->and($entry->offerExpiresAt()?->format(DATE_ATOM))->toBe('2026-12-08T11:00:00-06:00');
});

test('refuses acceptance at and after the deadline while the entry is still offered', function (string $at): void {
    $entry = storedWaitlistEntry(WaitlistEntryStatus::Offered);

    expect(fn () => $entry->accept(new DateTimeImmutable($at)))
        ->toThrow(WaitlistOfferException::class, 'scheduling.waitlist.offer_expired')
        ->and($entry->status())->toBe(WaitlistEntryStatus::Offered);
})->with(['2026-12-08T17:00:00Z', '2026-12-08T17:00:01Z']);

test('expires an offer at the deadline and preserves the offered appointment and deadline', function (): void {
    $entry = storedWaitlistEntry(WaitlistEntryStatus::Offered);

    $entry->expire(new DateTimeImmutable('2026-12-08T17:00:00Z'));

    expect($entry->status())->toBe(WaitlistEntryStatus::Expired)
        ->and($entry->offeredAppointmentId())->toEqual(waitlistAppointmentId())
        ->and($entry->offerExpiresAt()?->format(DATE_ATOM))->toBe('2026-12-08T11:00:00-06:00');
});

test('refuses to expire an offer before the deadline', function (): void {
    $entry = storedWaitlistEntry(WaitlistEntryStatus::Offered);

    expect(fn () => $entry->expire(new DateTimeImmutable('2026-12-08T16:59:59Z')))
        ->toThrow(WaitlistOfferException::class, 'scheduling.waitlist.offer_still_open')
        ->and($entry->status())->toBe(WaitlistEntryStatus::Offered);
});

test('lets a waiting customer leave the queue', function (): void {
    $entry = WaitlistEntry::create(...waitlistEntryArgs());

    $entry->cancel();

    expect($entry->status())->toBe(WaitlistEntryStatus::Cancelled)
        ->and($entry->offeredAppointmentId())->toBeNull()
        ->and($entry->offerExpiresAt())->toBeNull();
});

test('refuses a transition outside section six without changing the status', function (WaitlistEntryStatus $status, string $action): void {
    $entry = storedWaitlistEntry($status);
    $now = new DateTimeImmutable('2026-12-08T10:00:00-06:00');
    $startsAt = new DateTimeImmutable('2026-12-08T14:00:00-06:00');

    $transition = match ($action) {
        'offer' => fn () => $entry->offer(waitlistAppointmentId(), $startsAt, $now, 2),
        'accept' => fn () => $entry->accept($now),
        'expire' => fn () => $entry->expire($now),
        'cancel' => fn () => $entry->cancel(),
        default => throw new LogicException("Unknown waitlist action: {$action}"),
    };

    expect($transition)->toThrow(InvalidWaitlistEntryTransitionException::class, 'scheduling.waitlist.invalid_transition')
        ->and($entry->status())->toBe($status);
})->with([
    [WaitlistEntryStatus::Waiting, 'accept'],
    [WaitlistEntryStatus::Waiting, 'expire'],
    [WaitlistEntryStatus::Offered, 'offer'],
    [WaitlistEntryStatus::Offered, 'cancel'],
    [WaitlistEntryStatus::Accepted, 'offer'],
    [WaitlistEntryStatus::Accepted, 'accept'],
    [WaitlistEntryStatus::Accepted, 'expire'],
    [WaitlistEntryStatus::Accepted, 'cancel'],
    [WaitlistEntryStatus::Expired, 'offer'],
    [WaitlistEntryStatus::Expired, 'accept'],
    [WaitlistEntryStatus::Expired, 'expire'],
    [WaitlistEntryStatus::Expired, 'cancel'],
    [WaitlistEntryStatus::Cancelled, 'offer'],
    [WaitlistEntryStatus::Cancelled, 'accept'],
    [WaitlistEntryStatus::Cancelled, 'expire'],
    [WaitlistEntryStatus::Cancelled, 'cancel'],
]);

test('rejects stored offer details that conflict with the entry status', function (WaitlistEntryStatus $status, bool $hasAppointment, bool $hasDeadline): void {
    expect(fn () => WaitlistEntry::reconstitute(
        ...waitlistEntryArgs(),
        timeWindow: null,
        memberId: null,
        status: $status,
        offeredAppointmentId: $hasAppointment ? waitlistAppointmentId() : null,
        offerExpiresAt: $hasDeadline ? new DateTimeImmutable('2026-12-08T11:00:00-06:00') : null,
    ))->toThrow(InvalidValueException::class, 'scheduling.waitlist.invalid_offer');
})->with([
    [WaitlistEntryStatus::Waiting, true, false],
    [WaitlistEntryStatus::Cancelled, false, true],
    [WaitlistEntryStatus::Offered, false, true],
    [WaitlistEntryStatus::Accepted, true, false],
]);

test('selects only waiting entries whose dates are today or later in the business timezone', function (): void {
    $entry = WaitlistEntry::create(...waitlistEntryArgs());
    $offered = storedWaitlistEntry(WaitlistEntryStatus::Offered);
    $timezone = new DateTimeZone('America/Costa_Rica');

    expect($entry->isWaitingOn(new DateTimeImmutable('2026-12-09T05:59:59Z'), $timezone))->toBeTrue()
        ->and($entry->isWaitingOn(new DateTimeImmutable('2026-12-09T06:00:00Z'), $timezone))->toBeFalse()
        ->and($entry->status())->toBe(WaitlistEntryStatus::Waiting)
        ->and($offered->isWaitingOn(new DateTimeImmutable('2026-12-08T16:00:00Z'), $timezone))->toBeFalse();
});

test('matches the service, the local date, the preferred person and the time window', function (): void {
    $member = new MemberId('019a1f2e-7c3b-7d4e-9a15-2b3c4d5e6f75');
    $otherMember = new MemberId('019a1f2e-7c3b-7d4e-9a16-2b3c4d5e6f76');
    $otherService = new ServiceId('019a1f2e-7c3b-7d4e-9a17-2b3c4d5e6f77');
    $entry = WaitlistEntry::create(...waitlistEntryArgs(), timeWindow: TimeWindow::Night, memberId: $member);
    $timezone = new DateTimeZone('America/Costa_Rica');
    $closingTime = TimeOfDay::fromString('20:00');
    $startsAt = new DateTimeImmutable('2026-12-09T00:30:00Z');

    expect($entry->isCompatibleWith(new ServiceId($entry->serviceId->value), new MemberId($member->value), $startsAt, $timezone, $closingTime))->toBeTrue()
        ->and($entry->isCompatibleWith($otherService, $member, $startsAt, $timezone, $closingTime))->toBeFalse()
        ->and($entry->isCompatibleWith($entry->serviceId, $otherMember, $startsAt, $timezone, $closingTime))->toBeFalse()
        ->and($entry->isCompatibleWith($entry->serviceId, $member, $startsAt->modify('+1 day'), $timezone, $closingTime))->toBeFalse()
        ->and($entry->isCompatibleWith($entry->serviceId, $member, $startsAt->modify('-3 hours'), $timezone, $closingTime))->toBeFalse();
});

test('accepts any freed start and person on its date when preferences are absent', function (): void {
    $entry = WaitlistEntry::create(...waitlistEntryArgs());
    $member = new MemberId('019a1f2e-7c3b-7d4e-9a15-2b3c4d5e6f75');

    expect($entry->isCompatibleWith(
        $entry->serviceId,
        $member,
        new DateTimeImmutable('2026-12-08T07:30:00-06:00'),
        new DateTimeZone('America/Costa_Rica'),
        TimeOfDay::fromString('20:00'),
    ))->toBeTrue();
});
