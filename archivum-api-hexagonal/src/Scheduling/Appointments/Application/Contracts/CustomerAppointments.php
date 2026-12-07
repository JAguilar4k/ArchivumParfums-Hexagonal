<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\Contracts;

use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Scheduling\Appointments\Application\DTOs\AppointmentPage;
use Src\Scheduling\Appointments\Application\DTOs\AppointmentView;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentPeriod;

/**
 * Reader of the customer-facing appointment projection. Each query is limited to the business pinned in the transaction.
 */
interface CustomerAppointments
{
    /**
     * One page of the appointments of that account across stores, the closest first when they are still ahead and the most
     * recent first when they already happened.
     */
    public function page(CustomerBusinessScope $scope, string $userId, AppointmentPeriod $period, int $page, int $perPage): AppointmentPage;

    /** @return list<AppointmentView> All appointments of the account in the current business. */
    public function of(string $userId): array;

    /** One appointment of that account in the store; one of another customer is null. */
    public function find(string $id, string $userId): ?AppointmentView;

    /**
     * One appointment of the store of the context by its identity, whoever its customer is: the panel reads its own
     * appointments this way, and the row-level policy keeps the rows of another store out.
     */
    public function viewOf(string $id): ?AppointmentView;
}
