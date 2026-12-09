<?php

declare(strict_types=1);

namespace Src\Accounts\Sessions\Domain\ValueObjects;

use Src\Shared\Domain\ValueObjects\AssignableAbility;

/**
 * Abilities a Sanctum token carries, fixed when it is issued. Each route declares the one it needs with the
 * abilities or ability middleware of Sanctum, so a token without it gets a 403 even when it knows the route.
 */
enum Ability: string
{
    /** Business, business hours and services. */
    case BusinessConfigure = AssignableAbility::BusinessConfigure->value;

    case StaffManage = 'staff:manage';

    /** Catalog, import, bottles, suppliers and purchase orders. */
    case CatalogManage = AssignableAbility::CatalogManage->value;

    case AppointmentsViewAll = AssignableAbility::AppointmentsViewAll->value;

    case AppointmentsViewOwn = AssignableAbility::AppointmentsViewOwn->value;

    case AppointmentsAttendance = AssignableAbility::AppointmentsAttendance->value;

    case AppointmentsBookForCustomer = AssignableAbility::AppointmentsBookForCustomer->value;

    case OrdersManage = AssignableAbility::OrdersManage->value;

    /** Payments on delivery and refunds. */
    case PaymentsRecord = AssignableAbility::PaymentsRecord->value;

    case PacksManage = AssignableAbility::PacksManage->value;

    case ReportsView = AssignableAbility::ReportsView->value;

    /** Appointments, waitlist, orders, payments, packs and notices of the customer. */
    case CustomerOwn = 'customer:own';

    /** Businesses of the whole platform: list them and register a new one with its owner (#347). */
    case PlatformBusinesses = 'platform:businesses';

    /**
     * Panel permissions that can be given to a business role.
     *
     * @return list<string>
     */
    public static function assignable(): array
    {
        return AssignableAbility::names();
    }

    /**
     * @param  list<string>  $businessAbilities
     * @return list<self>
     */
    public static function grantedTo(AccountRole $role, array $businessAbilities = []): array
    {
        return match ($role) {
            AccountRole::Owner => [
                self::BusinessConfigure,
                self::CatalogManage,
                self::AppointmentsViewAll,
                self::AppointmentsAttendance,
                self::AppointmentsBookForCustomer,
                self::OrdersManage,
                self::PaymentsRecord,
                self::PacksManage,
                self::ReportsView,
                self::StaffManage,
            ],
            AccountRole::Staff => array_map(self::from(...), array_values(array_intersect(self::assignable(), $businessAbilities))),
            AccountRole::Customer => [
                self::CustomerOwn,
            ],
            AccountRole::PlatformAdmin => [
                self::PlatformBusinesses,
            ],
        };
    }

    /**
     * Names of the abilities of a role, as Sanctum stores them in the token.
     *
     * @param  list<string>  $businessAbilities
     * @return list<string>
     */
    public static function namesGrantedTo(AccountRole $role, array $businessAbilities = []): array
    {
        return array_map(fn (self $ability): string => $ability->value, self::grantedTo($role, $businessAbilities));
    }
}
