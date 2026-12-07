<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Src\Accounts\Users\Infrastructure\Tenancy\CustomerBusinessContext;
use Src\Scheduling\Waitlist\Application\UseCases\AcceptWaitlistOffer;
use Src\Scheduling\Waitlist\Application\UseCases\JoinWaitlist;
use Src\Scheduling\Waitlist\Application\UseCases\LeaveWaitlist;
use Src\Scheduling\Waitlist\Application\UseCases\ListMyWaitlistEntries;
use Src\Scheduling\Waitlist\Infrastructure\Http\Requests\StoreWaitlistEntry;
use Src\Scheduling\Waitlist\Infrastructure\Http\Resources\CustomerWaitlistEntry;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Exceptions\InvalidValueException;

final readonly class CustomerWaitlistController
{
    /** Join the waiting list for a date with no matching free slots. */
    public function store(StoreWaitlistEntry $request, JoinWaitlist $join): JsonResponse
    {
        try {
            $entry = $join->execute($request->toCommand());
        } catch (InvalidValueException $exception) {
            $field = match ($exception->translationKey()) {
                'scheduling.availability.outside_horizon', 'scheduling.availability.invalid_date',
                'scheduling.waitlist.invalid_date' => 'fecha',
                'scheduling.availability.service_not_bookable' => 'servicio_id',
                'scheduling.availability.person_not_available' => 'persona_id',
                default => throw $exception,
            };

            throw ValidationException::withMessages([$field => [__($exception->translationKey(), $exception->parameters())]]);
        }

        return (new CustomerWaitlistEntry($entry))->response($request)->setStatusCode(201);
    }

    /** List the customer's waiting list entries, one business at a time. */
    public function index(Request $request, CustomerBusinessContext $context): AnonymousResourceCollection
    {
        $userId = (string) $request->user()?->getAuthIdentifier();
        app()->instance(BusinessContext::class, $context);

        $parts = $context->eachBusiness(fn (): array => app(ListMyWaitlistEntries::class)->execute($userId));

        return CustomerWaitlistEntry::collection(array_merge(...$parts));
    }

    /** Accept the open offer of an entry of the customer, which confirms its held appointment. */
    public function accept(Request $request, string $entrada, AcceptWaitlistOffer $accept): CustomerWaitlistEntry
    {
        return new CustomerWaitlistEntry($accept->execute(
            $entrada,
            (string) $request->user()?->getAuthIdentifier(),
            now()->toDateTimeImmutable(),
        ));
    }

    /** Cancel a waiting entry owned by the customer of the session. */
    public function destroy(Request $request, string $entrada, LeaveWaitlist $leave): Response
    {
        $leave->execute($entrada, (string) $request->user()?->getAuthIdentifier());

        return response()->noContent();
    }
}
