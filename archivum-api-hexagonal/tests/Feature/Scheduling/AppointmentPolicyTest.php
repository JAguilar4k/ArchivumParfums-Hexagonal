<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\Entities\Appointment;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\Services\Infrastructure\Persistence\Models\ServiceModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Catalog\FixedBusinessContext;
use Tests\Support\RefreshDatabaseAsOwner;

pest()->use(RefreshDatabaseAsOwner::class);

/** An appointment of the customer of the business that its staff member attends. */
function policyAppointment(StaffedBusiness $staffed): AppointmentModel
{
    $businessId = $staffed->business->id;

    return app(BusinessTransaction::class)->run($businessId, fn (): AppointmentModel => AppointmentModel::factory()->create([
        'business_id' => $businessId,
        'service_id' => ServiceModel::factory()->create(['business_id' => $businessId])->id,
        'customer_id' => DB::table('customers')->where('business_id', $businessId)->where('user_id', $staffed->customer->id)->value('id'),
        'member_id' => DB::table('members')->where('business_id', $businessId)->where('user_id', $staffed->staff->id)->value('id'),
    ]));
}

it('decides each ability of AppointmentPolicy by role and ownership, refusing with 404', function (string $ability, array $allowed) {
    $first = StaffedBusiness::create();
    $second = StaffedBusiness::create();
    $appointment = policyAppointment($first);
    $home = $first->business->id;

    $otherCustomer = UserModel::factory()->create();
    $colleague = UserModel::factory()->create();
    app(BusinessTransaction::class)->run($home, function () use ($home, $otherCustomer, $colleague): void {
        CustomerModel::factory()->create(['business_id' => $home, 'user_id' => $otherCustomer->id]);
        MemberModel::factory()->create(['business_id' => $home, 'user_id' => $colleague->id, 'attends_appointments' => true]);
    });

    $customer = [Ability::CustomerOwn];
    $staff = [Ability::AppointmentsViewOwn, Ability::AppointmentsAttendance];
    $wholeAgenda = [Ability::AppointmentsViewAll, Ability::AppointmentsAttendance];
    $owner = [...$wholeAgenda, Ability::AppointmentsBookForCustomer];

    $actors = [
        'its customer' => [$first->customer, $customer, $home],
        'another customer of the store' => [$otherCustomer, $customer, $home],
        'a customer of another store' => [$second->customer, $customer, $home],
        'the person who attends it' => [$first->staff, $staff, $home],
        'another person of the staff' => [$colleague, $staff, $home],
        'another person who sees the whole agenda' => [$colleague, $wholeAgenda, $home],
        'the owner' => [$first->owner, $owner, $home],
        'the owner of another store' => [$second->owner, $owner, $second->business->id],
    ];
    $answers = [];

    foreach ($actors as $actor => [$user, $abilities, $requestBusiness]) {
        Sanctum::actingAs($user, array_map(fn (Ability $granted): string => $granted->value, $abilities));
        $context = new FixedBusinessContext(new BusinessId($home));
        app()->instance(BusinessContext::class, $context);

        $answers[$actor] = app(BusinessTransaction::class)->run($home, function () use ($user, $ability, $appointment, $context, $requestBusiness): int {
            $entity = app(AppointmentRepository::class)->find(new AppointmentId($appointment->id));
            assert($entity instanceof Appointment);
            // The appointment is loaded in its own business; the policy then answers for the business of the request.
            $context->switchTo(new BusinessId($requestBusiness));
            $response = Gate::forUser($user)->inspect($ability, $entity);

            return $response->allowed() ? 200 : (int) $response->status();
        });
    }

    $expected = array_map(fn (string $actor): int => in_array($actor, $allowed, true) ? 200 : 404, array_keys($answers));

    expect($answers)->toBe(array_combine(array_keys($answers), $expected));
})->with([
    'view' => ['view', ['its customer', 'the person who attends it', 'another person who sees the whole agenda', 'the owner']],
    'change' => ['change', ['its customer', 'the owner']],
    'attend' => ['attend', ['the person who attends it', 'another person who sees the whole agenda', 'the owner']],
]);
