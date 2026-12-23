<?php

declare(strict_types=1);

namespace Src\Scheduling\Calendar\Infrastructure\Http\Controllers;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Src\Scheduling\Calendar\Application\UseCases\ConnectCalendar;
use Src\Scheduling\Calendar\Application\UseCases\DisconnectCalendar;
use Src\Scheduling\Calendar\Application\UseCases\GetCalendarConnection;
use Src\Scheduling\Calendar\Application\UseCases\RequestCalendarAuthorization;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarAccessRejectedException;
use Src\Scheduling\Calendar\Domain\Exceptions\CalendarUnavailableException;
use Src\Scheduling\Calendar\Domain\Exceptions\InvalidCalendarStateException;
use Src\Scheduling\Calendar\Infrastructure\Http\Requests\AuthorizeCalendar;
use Src\Scheduling\Calendar\Infrastructure\Http\Resources\CalendarAuthorizationUrl;
use Src\Scheduling\Calendar\Infrastructure\Http\Resources\CalendarConnection;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final readonly class CalendarConnectionController
{
    /** Tell whether the calendar of the person of the session is connected, since when and whether to connect it again. */
    public function show(Request $request, GetCalendarConnection $connection): CalendarConnection
    {
        return new CalendarConnection($connection->execute($this->userId($request)));
    }

    /**
     * Start the connection: answer the address of Google where the person of the session allows the access to their own
     * events and busy times. Google returns to a page of archivum-web, which sends the code to the next endpoint.
     */
    public function store(Request $request, RequestCalendarAuthorization $authorization): CalendarAuthorizationUrl
    {
        return new CalendarAuthorizationUrl($this->available(fn (): string => $authorization->execute($this->userId($request))));
    }

    /**
     * Finish the connection with the code and the state of the return page. A state of another person, expired or
     * already used answers 422, like a code Google rejects.
     *
     * @throws ValidationException
     */
    public function authorize(AuthorizeCalendar $request, ConnectCalendar $connect): CalendarConnection
    {
        try {
            return new CalendarConnection($this->available(fn () => $connect->execute(
                $this->userId($request),
                $request->json()->getString('code'),
                $request->json()->getString('state'),
                now()->toDateTimeImmutable(),
            )));
        } catch (InvalidCalendarStateException $exception) {
            throw ValidationException::withMessages(['state' => __($exception->translationKey())]);
        } catch (CalendarAccessRejectedException $exception) {
            throw ValidationException::withMessages(['code' => __($exception->translationKey())]);
        }
    }

    /** Revoke the access in Google and forget the connection of the person of the session; their appointments stay. */
    public function destroy(Request $request, DisconnectCalendar $disconnect): Response
    {
        $this->available(fn () => $disconnect->execute($this->userId($request)));

        return response()->noContent();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    private function available(Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (CalendarUnavailableException) {
            throw new ServiceUnavailableHttpException;
        }
    }

    private function userId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
