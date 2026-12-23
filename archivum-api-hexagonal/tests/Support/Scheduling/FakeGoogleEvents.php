<?php

declare(strict_types=1);

namespace Tests\Support\Scheduling;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** The events of a calendar as Google keeps them: the identity of a deleted event is never free again. */
final class FakeGoogleEvents
{
    /** @var array<string, array<string, mixed>> The events by identity, the deleted ones with the status `cancelled`. */
    public array $events = [];

    /** @var list<string> The requests that arrived, such as `POST` or `DELETE`. */
    public array $requests = [];

    /** Status Google answers instead of doing what it was asked. */
    public ?int $failure = null;

    /** Something that happens while Google answers the next request. */
    public ?Closure $meanwhile = null;

    public static function install(): self
    {
        $google = new self;
        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/*' => $google->answer(...),
            'www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]]),
        ]);

        return $google;
    }

    /** @return list<array<string, mixed>> The events the person sees in the calendar. */
    public function visible(): array
    {
        return array_values(array_filter($this->events, fn (array $event): bool => $event['status'] === 'confirmed'));
    }

    private function answer(Request $request): PromiseInterface
    {
        $this->requests[] = $request->method();
        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;

        $status = $this->failure ?? $this->apply($request);

        if ($meanwhile !== null) {
            $meanwhile();
        }

        return Http::response([], $status);
    }

    private function apply(Request $request): int
    {
        $id = $request->method() === 'POST' ? (string) $request['id'] : basename((string) parse_url($request->url(), PHP_URL_PATH));

        return match ($request->method()) {
            'POST' => isset($this->events[$id]) ? 409 : $this->keep($id, $request->data()),
            'PUT' => isset($this->events[$id]) ? $this->keep($id, $request->data()) : 404,
            'DELETE' => match ($this->events[$id]['status'] ?? null) {
                null => 404,
                'cancelled' => 410,
                default => $this->keep($id, ['status' => 'cancelled']) === 200 ? 204 : 500,
            },
            default => 405,
        };
    }

    /** @param  array<string, mixed>  $event */
    private function keep(string $id, array $event): int
    {
        $this->events[$id] = $event;

        return 200;
    }
}
