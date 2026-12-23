<?php

declare(strict_types=1);

use Src\Scheduling\Calendar\Domain\Entities\CalendarConnection;
use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarTokens;
use Src\Shared\Domain\ValueObjects\MemberId;

const CONNECTED_AT = '2026-12-23T10:00:00-06:00';

/** A connection whose access token expires at that time. */
function connectionExpiringAt(string $time): CalendarConnection
{
    return CalendarConnection::create(
        new MemberId('01a2a3ca-2375-7666-8e0d-101a7e25e047'),
        new CalendarTokens('access-1', 'refresh-1', new DateTimeImmutable($time)),
        new DateTimeImmutable(CONNECTED_AT),
    );
}

it('renews the access token one minute before it expires', function (string $expiresAt, bool $needsRenewal) {
    expect(connectionExpiringAt($expiresAt)->needsRenewal(new DateTimeImmutable(CONNECTED_AT)))->toBe($needsRenewal);
})->with([
    'an hour left' => ['2026-12-23T11:00:00-06:00', false],
    '61 seconds left' => ['2026-12-23T10:01:01-06:00', false],
    '60 seconds left' => ['2026-12-23T10:01:00-06:00', true],
    'already expired' => ['2026-12-23T09:00:00-06:00', true],
]);

it('keeps the first time the provider rejected the access until it is renewed', function () {
    $connection = connectionExpiringAt('2026-12-23T09:00:00-06:00');
    $rejectedAt = new DateTimeImmutable('2026-12-23T10:05:00-06:00');

    $connection->requireReconnection($rejectedAt);
    $connection->requireReconnection($rejectedAt->modify('+1 hour'));

    expect($connection->needsReconnection())->toBeTrue()
        ->and($connection->reconnectRequiredAt())->toEqual($rejectedAt);

    $connection->renew(new CalendarTokens('access-2', 'refresh-1', new DateTimeImmutable('2026-12-23T12:00:00-06:00')));

    expect($connection->needsReconnection())->toBeFalse()
        ->and($connection->tokens()->accessToken)->toBe('access-2');
});
