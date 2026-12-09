<?php

declare(strict_types=1);

namespace Src\Shared\Domain\ValueObjects;

enum AssignableAbility: string
{
    case BusinessConfigure = 'business:configure';
    case CatalogManage = 'catalog:manage';
    case AppointmentsViewAll = 'appointments:view-all';
    case AppointmentsViewOwn = 'appointments:view-own';
    case AppointmentsAttendance = 'appointments:attendance';
    case AppointmentsBookForCustomer = 'appointments:book-for-customer';
    case OrdersManage = 'orders:manage';
    case PaymentsRecord = 'payments:record';
    case PacksManage = 'packs:manage';
    case ReportsView = 'reports:view';

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
