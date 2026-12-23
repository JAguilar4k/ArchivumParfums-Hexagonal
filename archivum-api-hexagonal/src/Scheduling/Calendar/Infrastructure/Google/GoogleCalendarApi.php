<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;

/** The requests to the API of Google Calendar and what its answers mean: https://developers.google.com/workspace/calendar/api/v3/reference */
final readonly class GoogleCalendarApi
{
    private const string BASE_URL = 'https://www.googleapis.com/calendar/v3';

    /**
     * Send a request with the access token of a person.
     *
     * @param  array<string, mixed>  $body
     * @param  list<int>  $expected  Statuses of an error that the caller understands.
     *
     * @throws CalendarAccessRejectedException
     * @throws CalendarUnavailableException
     */
    public function send(string $method, string $path, #[SensitiveParameter] string $accessToken, array $body = [], array $expected = []): Response
    {
        try {
            $response = Http::baseUrl(self::BASE_URL)
                ->withToken($accessToken)
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(10)
                ->send($method, $path, $body === [] ? [] : ['json' => $body]);
        } catch (ConnectionException) {
            throw CalendarUnavailableException::create();
        }

        if ($response->successful() || in_array($response->status(), $expected, true)) {
            return $response;
        }

        throw $response->unauthorized() ? CalendarAccessRejectedException::create() : CalendarUnavailableException::create();
    }
}
