<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Google;

use SensitiveParameter;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarEvents;
use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarEvent;

/** The events of the main calendar of each person. */
final readonly class GoogleCalendarEvents implements CalendarEvents
{
    private const string PATH = '/calendars/primary/events';

    public function __construct(private GoogleCalendarApi $google) {}

    /** Google answers 409 to an identity it already knows, even of a deleted event, which the update brings back. */
    public function put(#[SensitiveParameter] string $accessToken, CalendarEvent $event): void
    {
        $body = [
            'id' => $event->id,
            'status' => 'confirmed',
            'summary' => $event->title,
            'start' => ['dateTime' => $event->startsAt->format(DATE_ATOM)],
            'end' => ['dateTime' => $event->endsAt->format(DATE_ATOM)],
            ...array_filter([
                'location' => $event->place,
                'description' => $event->perfumes === []
                    ? null
                    : __('scheduling.calendar.event_perfumes', ['perfumes' => implode(', ', $event->perfumes)]),
            ]),
        ];

        if ($this->google->send('POST', self::PATH, $accessToken, $body, [409])->status() === 409) {
            $this->google->send('PUT', self::PATH.'/'.$event->id, $accessToken, $body);
        }
    }

    public function delete(#[SensitiveParameter] string $accessToken, string $eventId): void
    {
        $this->google->send('DELETE', self::PATH.'/'.$eventId, $accessToken, expected: [404, 410]);
    }
}
