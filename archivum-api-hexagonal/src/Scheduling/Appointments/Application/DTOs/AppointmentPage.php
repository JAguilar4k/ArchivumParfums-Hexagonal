<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Application\DTOs;

final readonly class AppointmentPage
{
    /** @param list<AppointmentView> $items */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage) {}
}
