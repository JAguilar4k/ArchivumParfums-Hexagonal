<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Scheduling\Appointments\Application\UseCases\BookAppointment;
use Src\Scheduling\Appointments\Application\UseCases\CancelAppointment;
use Src\Scheduling\Appointments\Application\UseCases\ListStaffAgenda;
use Src\Scheduling\Appointments\Application\UseCases\RecordAttendance;
use Src\Scheduling\Appointments\Application\UseCases\RescheduleAppointment;
use Src\Scheduling\Appointments\Domain\Exceptions\PerfumesNotTestableException;
use Src\Scheduling\Appointments\Infrastructure\Http\Requests\CancelAppointmentRequest;
use Src\Scheduling\Appointments\Infrastructure\Http\Requests\IndexStaffAgenda;
use Src\Scheduling\Appointments\Infrastructure\Http\Requests\RecordAttendanceRequest;
use Src\Scheduling\Appointments\Infrastructure\Http\Requests\RescheduleAppointmentRequest;
use Src\Scheduling\Appointments\Infrastructure\Http\Requests\StorePanelAppointment;
use Src\Scheduling\Appointments\Infrastructure\Http\Resources\BookedAppointmentResource;
use Src\Scheduling\Appointments\Infrastructure\Http\Resources\CustomerAppointmentResource;
use Src\Scheduling\Appointments\Infrastructure\Http\Resources\StaffAppointmentResource;
use Src\Shared\Domain\Exceptions\InvalidValueException;

final readonly class PanelAppointmentController
{
    /**
     * List the agenda of the store of the session (#137). With appointments:view-all, the caller can filter the
     * whole agenda by person. With appointments:view-own, the person comes from the session.
     */
    public function index(IndexStaffAgenda $request, ListStaffAgenda $agenda): AnonymousResourceCollection
    {
        $user = $request->user();
        $seesEveryPerson = $user?->tokenCan(Ability::AppointmentsViewAll->value) ?? false;

        return StaffAppointmentResource::collection($agenda->execute(
            (string) $user?->getAuthIdentifier(),
            $seesEveryPerson,
            $request->from(),
            $request->to(),
            $request->memberId(),
            $request->status(),
        ));
    }

    /**
     * Mark a confirmed appointment of the store of the session as attended or as not attended (#138). The
     * appointments:attendance permission allows updating assigned appointments. appointments:view-all extends
     * this to every person of the store.
     */
    public function attendance(RecordAttendanceRequest $request, string $cita, RecordAttendance $attendance): CustomerAppointmentResource
    {
        $user = $request->user();
        $seesEveryPerson = $user?->tokenCan(Ability::AppointmentsViewAll->value) ?? false;

        return new CustomerAppointmentResource($attendance->execute(
            $request->toCommand($cita),
            (string) $user?->getAuthIdentifier(),
            $seesEveryPerson,
        ));
    }

    /**
     * Book a trial appointment for a customer of the store of the session with appointments:book-for-customer.
     *
     * @throws ValidationException when a field of the request cannot be booked
     */
    public function store(StorePanelAppointment $request, BookAppointment $bookAppointment): JsonResponse
    {
        try {
            $appointment = $bookAppointment->execute($request->toCommand());
        } catch (InvalidValueException $exception) {
            throw $this->invalid($exception);
        }

        // The customer reads the appointment in its own listing; the panel lists the agenda (#137) but still has no
        // detail of one appointment, so the answer carries no Location yet.
        return (new BookedAppointmentResource($appointment))->response($request)->setStatusCode(201);
    }

    /**
     * Move a confirmed appointment of the store of the session with appointments:book-for-customer.
     *
     * @throws ValidationException when the new start cannot be booked
     */
    public function reschedule(RescheduleAppointmentRequest $request, string $cita, RescheduleAppointment $reschedule): CustomerAppointmentResource
    {
        try {
            return new CustomerAppointmentResource($reschedule->execute($request->toCommand($cita)));
        } catch (InvalidValueException $exception) {
            throw $this->invalid($exception);
        }
    }

    /**
     * Cancel a confirmed appointment of the store of the session. The store has no deadline of its own in the
     * specification, so it may cancel until the appointment starts.
     */
    public function cancel(CancelAppointmentRequest $request, string $cita, CancelAppointment $cancel): CustomerAppointmentResource
    {
        return new CustomerAppointmentResource($cancel->execute($request->toCommand($cita, customerDeadline: false)));
    }

    /**
     * The 422 of a value the booking or the move refused, under the field of the request it comes from; an invalid
     * value of any other kind keeps its own answer.
     */
    private function invalid(InvalidValueException $exception): ValidationException
    {
        if ($exception instanceof PerfumesNotTestableException) {
            return ValidationException::withMessages(array_fill_keys(
                array_map(fn (int $position): string => "perfumes.{$position}", $exception->positions()),
                [__($exception->translationKey())],
            ));
        }

        $field = match ($exception->translationKey()) {
            'scheduling.booking.invalid_start', 'scheduling.booking.outside_window',
            'scheduling.availability.invalid_date' => 'inicia_en',
            'scheduling.booking.customer_unavailable' => 'cliente_id',
            'scheduling.booking.service_unavailable', 'scheduling.availability.service_not_bookable' => 'servicio_id',
            'scheduling.booking.person_unavailable', 'scheduling.availability.person_not_available' => 'persona_id',
            'scheduling.booking.perfume_unavailable', 'scheduling.appointment.repeated_perfume',
            'scheduling.appointment.too_many_perfumes' => 'perfumes',
            default => throw $exception,
        };

        return ValidationException::withMessages([$field => [__($exception->translationKey(), $exception->parameters())]]);
    }
}
