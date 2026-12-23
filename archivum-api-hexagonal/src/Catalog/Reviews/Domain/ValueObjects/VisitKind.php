<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Domain\ValueObjects;

/** Where the customer met the perfume: a trial appointment or an order. */
enum VisitKind: string
{
    case Appointment = 'appointment';
    case Order = 'order';
}
