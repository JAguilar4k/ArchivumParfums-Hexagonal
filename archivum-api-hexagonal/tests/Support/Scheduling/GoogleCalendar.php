<?php

declare(strict_types=1);

namespace Tests\Support\Scheduling;

use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Scheduling\Calendar\Infrastructure\Persistence\Models\CalendarConnectionModel;

/** The installation of Google Calendar of the tests; none of these values is a real credential. */
final class GoogleCalendar
{
    public const string TOKEN_URL = 'oauth2.googleapis.com/token';

    public const string REVOKE_URL = 'oauth2.googleapis.com/revoke';

    public const string SCOPE = 'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.freebusy';

    /** Give the application an OAuth client, as its environment does. */
    public static function configure(): void
    {
        config([
            'archivum.google_calendar.client_id' => 'client-id-of-the-tests',
            'archivum.google_calendar.client_secret' => 'client-secret-of-the-tests',
            'archivum.google_calendar.redirect_uri' => 'http://localhost:5173/panel/calendario/autorizacion',
        ]);
    }

    /**
     * What Google answers to a code it accepts.
     *
     * @return array<string, mixed>
     */
    public static function tokens(string $accessToken = 'access-1', string $refreshToken = 'refresh-1'): array
    {
        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => 3599,
            'scope' => self::SCOPE,
            'token_type' => 'Bearer',
        ];
    }

    /** Leave the calendar of a person connected, with an access token that works for one more hour. */
    public static function connect(MemberModel $member): CalendarConnectionModel
    {
        return CalendarConnectionModel::query()->create([
            'business_id' => $member->business_id,
            'member_id' => $member->id,
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1',
            'access_token_expires_at' => now()->addHour(),
            'connected_at' => now(),
        ]);
    }
}
