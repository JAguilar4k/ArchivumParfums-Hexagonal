<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\UseCases;

use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Scheduling\Appointments\Application\Contracts\CustomerAppointments;
use Src\Scheduling\Appointments\Application\DTOs\AppointmentPage;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentPeriod;

/** List the appointments of the account of the session across its stores. */
final readonly class ListMyAppointments
{
    /** Receive the reader of the appointments of a customer. */
    public function __construct(private CustomerAppointments $appointments) {}

    public function execute(CustomerBusinessScope $scope, string $userId, AppointmentPeriod $period, int $page, int $perPage): AppointmentPage
    {
        return $this->appointments->page($scope, $userId, $period, $page, $perPage);
    }
}
