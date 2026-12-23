<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Src\Accounts\Sessions\Infrastructure\SessionsServiceProvider;
use Src\Accounts\Users\Infrastructure\PasswordsServiceProvider;
use Src\Accounts\Users\Infrastructure\UsersServiceProvider;
use Src\Assistant\Mcp\Infrastructure\AssistantServiceProvider;
use Src\Businesses\Logo\Infrastructure\LogoServiceProvider;
use Src\Businesses\Members\Infrastructure\MembersServiceProvider;
use Src\Businesses\Profile\Infrastructure\ProfileEventsServiceProvider;
use Src\Businesses\Profile\Infrastructure\ProfileServiceProvider;
use Src\Businesses\PublicProfile\Infrastructure\PublicProfileServiceProvider;
use Src\Businesses\Roles\Infrastructure\RolesServiceProvider;
use Src\Catalog\Perfumes\Infrastructure\PerfumesServiceProvider;
use Src\Catalog\Reviews\Infrastructure\ReviewsServiceProvider;
use Src\Catalog\Showcase\Infrastructure\ShowcaseServiceProvider;
use Src\Decants\Bottles\Infrastructure\BottlesServiceProvider;
use Src\Decants\Packs\Infrastructure\PacksServiceProvider;
use Src\Notifications\CustomerNotices\Infrastructure\CustomerNoticesServiceProvider;
use Src\Payments\Payments\Infrastructure\PaymentsServiceProvider;
use Src\Purchasing\CatalogImports\Infrastructure\CatalogImportsServiceProvider;
use Src\Purchasing\PurchaseOrders\Infrastructure\PurchaseOrdersServiceProvider;
use Src\Purchasing\Suppliers\Infrastructure\SuppliersServiceProvider;
use Src\Recommendations\Recommender\Infrastructure\RecommenderServiceProvider;
use Src\Reporting\BestSellers\Infrastructure\BestSellersServiceProvider;
use Src\Reporting\Revenue\Infrastructure\RevenueServiceProvider;
use Src\Sales\Invoicing\Infrastructure\InvoicingServiceProvider;
use Src\Sales\Orders\Infrastructure\OrdersServiceProvider;
use Src\Scheduling\Appointments\Infrastructure\AppointmentsServiceProvider;
use Src\Scheduling\Availability\Infrastructure\AvailabilityServiceProvider;
use Src\Scheduling\BusinessHours\Infrastructure\BusinessHoursServiceProvider;
use Src\Scheduling\Calendar\Infrastructure\CalendarServiceProvider;
use Src\Scheduling\ScheduleBlocks\Infrastructure\ScheduleBlocksServiceProvider;
use Src\Scheduling\Services\Infrastructure\ServicesServiceProvider;
use Src\Scheduling\StaffSchedules\Infrastructure\StaffSchedulesServiceProvider;
use Src\Scheduling\Waitlist\Infrastructure\WaitlistServiceProvider;
use Src\Shared\Infrastructure\MonitoringServiceProvider;
use Src\Shared\Infrastructure\RateLimitsServiceProvider;
use Src\Shared\Infrastructure\SharedServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    MonitoringServiceProvider::class,
    RateLimitsServiceProvider::class,
    MembersServiceProvider::class,
    RolesServiceProvider::class,
    ProfileServiceProvider::class,
    ProfileEventsServiceProvider::class,
    LogoServiceProvider::class,
    PublicProfileServiceProvider::class,
    PerfumesServiceProvider::class,
    ShowcaseServiceProvider::class,
    SessionsServiceProvider::class,
    UsersServiceProvider::class,
    PasswordsServiceProvider::class,
    BottlesServiceProvider::class,
    PacksServiceProvider::class,
    OrdersServiceProvider::class,
    InvoicingServiceProvider::class,
    PaymentsServiceProvider::class,
    SuppliersServiceProvider::class,
    ReviewsServiceProvider::class,
    CatalogImportsServiceProvider::class,
    PurchaseOrdersServiceProvider::class,
    CustomerNoticesServiceProvider::class,
    RecommenderServiceProvider::class,
    RevenueServiceProvider::class,
    BestSellersServiceProvider::class,
    ServicesServiceProvider::class,
    BusinessHoursServiceProvider::class,
    StaffSchedulesServiceProvider::class,
    CalendarServiceProvider::class,
    ScheduleBlocksServiceProvider::class,
    AvailabilityServiceProvider::class,
    AppointmentsServiceProvider::class,
    WaitlistServiceProvider::class,
    AssistantServiceProvider::class,
];
