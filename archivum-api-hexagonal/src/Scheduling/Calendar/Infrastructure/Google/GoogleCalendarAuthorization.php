<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Src\Scheduling\Calendar\Domain\Contracts\CalendarAuthorization;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Domain\ValueObjects\CalendarTokens;

/** OAuth 2.0 of Google for web server applications: https://developers.google.com/identity/protocols/oauth2/web-server */
final readonly class GoogleCalendarAuthorization implements CalendarAuthorization
{
    /** Events, to write the appointments, and free/busy, which never shows what the person has. */
    private const array SCOPES = [
        'https://www.googleapis.com/auth/calendar.events',
        'https://www.googleapis.com/auth/calendar.freebusy',
    ];

    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function __construct(
        private string $clientId,
        #[SensitiveParameter] private string $clientSecret,
        private string $redirectUri,
    ) {}

    public function urlFor(string $state): string
    {
        $this->assertConfigured();

        // Google only gives a refresh token with offline access, and again only when it asks for consent again.
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    public function exchange(#[SensitiveParameter] string $code): CalendarTokens
    {
        $response = $this->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
            ...$this->credentials(),
        ]);
        $refreshToken = $response->json('refresh_token');
        // A person can clear a permission on the screen of Google, and the connection would not work without it.
        $granted = explode(' ', (string) $response->json('scope'));

        if (! is_string($refreshToken) || array_diff(self::SCOPES, $granted) !== []) {
            throw CalendarAccessRejectedException::create();
        }

        return $this->tokens($response, $refreshToken);
    }

    public function renew(CalendarTokens $tokens): CalendarTokens
    {
        $response = $this->post(self::TOKEN_URL, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens->refreshToken,
            ...$this->credentials(),
        ]);
        $refreshToken = $response->json('refresh_token');

        return $this->tokens($response, is_string($refreshToken) ? $refreshToken : $tokens->refreshToken);
    }

    public function revoke(CalendarTokens $tokens): void
    {
        try {
            $this->post('https://oauth2.googleapis.com/revoke', ['token' => $tokens->refreshToken]);
        } catch (CalendarAccessRejectedException) {
            // Google no longer knows the token: there is nothing left to revoke.
        }
    }

    /** @return array{client_id: string, client_secret: string} */
    private function credentials(): array
    {
        $this->assertConfigured();

        return ['client_id' => $this->clientId, 'client_secret' => $this->clientSecret];
    }

    /** @throws CalendarUnavailableException */
    private function assertConfigured(): void
    {
        if ($this->clientId === '' || $this->clientSecret === '' || $this->redirectUri === '') {
            throw CalendarUnavailableException::create();
        }
    }

    /**
     * @param  array<string, string>  $fields
     *
     * @throws CalendarAccessRejectedException
     * @throws CalendarUnavailableException
     */
    private function post(string $url, #[SensitiveParameter] array $fields): Response
    {
        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(10)->post($url, $fields);
        } catch (ConnectionException) {
            throw CalendarUnavailableException::create();
        }

        // invalid_client is an error of the installation and not of the person, who gains nothing by connecting again.
        if ($response->status() === 400 && in_array($response->json('error'), ['invalid_grant', 'invalid_token', 'invalid_request'], true)) {
            throw CalendarAccessRejectedException::create();
        }

        return $response->successful() ? $response : throw CalendarUnavailableException::create();
    }

    /** @throws CalendarUnavailableException */
    private function tokens(Response $response, #[SensitiveParameter] string $refreshToken): CalendarTokens
    {
        $accessToken = $response->json('access_token');
        $seconds = $response->json('expires_in');

        if (! is_string($accessToken) || $accessToken === '' || ! is_int($seconds)) {
            throw CalendarUnavailableException::create();
        }

        return new CalendarTokens($accessToken, $refreshToken, now()->toDateTimeImmutable()->modify("+{$seconds} seconds"));
    }
}
