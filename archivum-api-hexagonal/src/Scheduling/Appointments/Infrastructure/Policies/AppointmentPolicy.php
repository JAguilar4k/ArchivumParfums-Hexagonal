<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Policies;

use Illuminate\Auth\Access\Response;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Scheduling\Appointments\Application\Contracts\AppointmentCustomers;
use Src\Scheduling\Appointments\Application\Contracts\AttendanceMembers;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Shared\Domain\Contracts\BusinessContext;

/**
 * Who may reach an appointment, by role and by ownership (#104). The abilities of the token decide the role (#102);
 * this policy decides whose appointment it is. Any refusal looks like a missing appointment.
 */
final readonly class AppointmentPolicy
{
    /** Receive the business of the request and the ports of its customers and its staff. */
    public function __construct(
        private BusinessContext $business,
        private AppointmentCustomers $customers,
        private AttendanceMembers $members,
    ) {}

    /** The customer sees their own appointments; the staff, the ones they attend or the whole agenda. */
    public function view(UserModel $user, Appointment $appointment): Response
    {
        return $this->answer($appointment, fn (): bool => $this->ownedByCustomer($user, $appointment)
            || $user->tokenCan(Ability::AppointmentsViewAll->value)
            || ($user->tokenCan(Ability::AppointmentsViewOwn->value) && $this->attendedBy($user, $appointment)));
    }

    /** Move or cancel: the customer who booked it, or who books for the customers of the store. */
    public function change(UserModel $user, Appointment $appointment): Response
    {
        return $this->answer($appointment, fn (): bool => $this->ownedByCustomer($user, $appointment)
            || $user->tokenCan(Ability::AppointmentsBookForCustomer->value));
    }

    /** Mark the attendance: the person who attends it, or who sees the whole agenda. */
    public function attend(UserModel $user, Appointment $appointment): Response
    {
        return $this->answer($appointment, fn (): bool => $user->tokenCan(Ability::AppointmentsAttendance->value)
            && ($user->tokenCan(Ability::AppointmentsViewAll->value) || $this->attendedBy($user, $appointment)));
    }

    /**
     * Refuse an appointment of another business before asking anything else about it.
     *
     * @param  callable(): bool  $allowed
     */
    private function answer(Appointment $appointment, callable $allowed): Response
    {
        return $appointment->businessId->value === $this->business->current()->value && $allowed()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** A customer token on an appointment whose customer row in the business is this account. */
    private function ownedByCustomer(UserModel $user, Appointment $appointment): bool
    {
        return $user->tokenCan(Ability::CustomerOwn->value)
            && $this->customers->owns($appointment->customerId, $user->id);
    }

    /** Whether the account is the person of the staff who attends the appointment. */
    private function attendedBy(UserModel $user, Appointment $appointment): bool
    {
        return $this->members->memberOf($user->id) === $appointment->memberId->value;
    }
}
