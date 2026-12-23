<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Google;

use DateTimeImmutable;
use SensitiveParameter;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarBusyTimes;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Domain\ValueObjects\BusyTime;

/** The free/busy query of Google over the main calendar of each person. */
final readonly class GoogleCalendarBusyTimes implements CalendarBusyTimes
{
    /** Google refuses a query over a long range, so a long horizon is asked in parts. */
    private const int DAYS_PER_QUERY = 60;

    public function __construct(private GoogleCalendarApi $google) {}

    public function between(#[SensitiveParameter] string $accessToken, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $busyTimes = [];

        while ($from < $until) {
            $to = min($from->modify('+'.self::DAYS_PER_QUERY.' days'), $until);
            $response = $this->google->send('POST', '/freeBusy', $accessToken, [
                'timeMin' => $from->format(DATE_ATOM),
                'timeMax' => $to->format(DATE_ATOM),
                'items' => [['id' => 'primary']],
            ]);
            $calendar = $response->json('calendars.primary');

            // Google answers 200 with an error inside when it could not read the calendar, which is not an empty one.
            if (! is_array($calendar) || isset($calendar['errors']) || ! is_array($calendar['busy'] ?? null)) {
                throw CalendarUnavailableException::create();
            }

            foreach ($calendar['busy'] as $range) {
                $busyTimes[] = new BusyTime(new DateTimeImmutable((string) $range['start']), new DateTimeImmutable((string) $range['end']));
            }

            $from = $to;
        }

        return $busyTimes;
    }
}
