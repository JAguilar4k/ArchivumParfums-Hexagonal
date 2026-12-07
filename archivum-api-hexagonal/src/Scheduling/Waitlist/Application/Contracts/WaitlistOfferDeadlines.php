<?php

declare(strict_types=1);

namespace Src\Scheduling\Waitlist\Application\Contracts;

use DateTimeImmutable;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Shared\Domain\ValueObjects\BusinessId;

interface WaitlistOfferDeadlines
{
    /** Check at the given moment whether the offer is still open, and pass it to the next customer if so (R21). */
    public function checkAt(AppointmentId $heldAppointmentId, BusinessId $businessId, DateTimeImmutable $moment): void;
}
