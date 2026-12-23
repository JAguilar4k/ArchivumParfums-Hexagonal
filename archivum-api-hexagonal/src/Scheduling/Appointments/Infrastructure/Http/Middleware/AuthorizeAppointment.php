<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Scheduling\Appointments\Domain\Exceptions\AppointmentNotFoundException;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ask AppointmentPolicy about the {cita} of the route before the controller runs, so a refused request writes nothing.
 * It goes after the business middleware, which resolves the business of the request.
 */
final readonly class AuthorizeAppointment
{
    /** Receive the gate, the appointments, the business of the request and its transaction. */
    public function __construct(
        private Gate $gate,
        private AppointmentRepository $appointments,
        private BusinessContext $business,
        private BusinessTransaction $transaction,
    ) {}

    /**
     * Load the appointment under the business of the request and authorize the ability of AppointmentPolicy given.
     *
     * @throws AuthorizationException
     * @throws AppointmentNotFoundException
     */
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $this->transaction->run($this->business->current()->value, function () use ($request, $ability): void {
            $this->gate->forUser($request->user())->authorize($ability, $this->appointment((string) $request->route('cita')));
        });

        return $next($request);
    }

    /** @throws AppointmentNotFoundException */
    private function appointment(string $id): Appointment
    {
        try {
            $appointmentId = new AppointmentId($id);
        } catch (InvalidValueException) {
            throw AppointmentNotFoundException::create();
        }

        return $this->appointments->find($appointmentId) ?? throw AppointmentNotFoundException::create();
    }
}
