<?php

declare(strict_types=1);

use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Decants\Bottles\Infrastructure\Persistence\Models\DecantBottleModel;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Scheduling\BusinessHours\Infrastructure\Persistence\Models\BusinessHoursModel;
use Src\Scheduling\ScheduleBlocks\Infrastructure\Persistence\Models\ScheduleBlockModel;
use Src\Scheduling\Services\Infrastructure\Persistence\Models\ServiceModel;
use Src\Scheduling\StaffSchedules\Infrastructure\Persistence\Models\StaffScheduleModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

/** @param Closure(int): void $createRecord */
function assertConstantListingQueries(string $url, Closure $createRecord, string $countPath = 'data'): void
{
    expect(DB::getDriverName())->toBe('pgsql')
        ->and(DB::scalar('select current_user'))->toBe('archivum_app');

    $queryCounts = [];
    $records = 0;

    foreach ([1, 20] as $size) {
        while ($records < $size) {
            $createRecord($records++);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = getJson($url);
        DB::disableQueryLog();

        $response->assertOk()->assertJsonCount($size, $countPath);
        $queryCounts[$size] = count(DB::getQueryLog());
    }

    expect($queryCounts[1])->toBeGreaterThan(0)
        ->and($queryCounts[20])->toBe($queryCounts[1], "The query count grew for {$url}.");
}

it('lists perfumes with a fixed query count', function (string $role, string $path): void {
    $business = actingAsRole($role)->business;

    assertConstantListingQueries(sprintf($path, $business->slug), function (int $index) use ($business): void {
        StoredPerfumes::create($business->id, name: "Perfume {$index}", variants: [[100, 15000, 15000]]);
    });
})->with([
    'panel' => ['dueno', '/api/v1/panel/perfumes?por_pagina=20'],
    'public showcase' => ['visitante', '/api/v1/tiendas/%s/perfumes?por_pagina=20&familia=amaderada'],
]);

it('lists services with a fixed query count', function (string $role, string $path): void {
    $business = actingAsRole($role)->business;

    assertConstantListingQueries(sprintf($path, $business->slug), function () use ($business): void {
        ServiceModel::factory()->create(['business_id' => $business->id]);
    });
})->with([
    'panel' => ['dueno', '/api/v1/panel/servicios'],
    'public' => ['visitante', '/api/v1/tiendas/%s/servicios'],
]);

it('lists panel schedule blocks with a fixed query count', function (): void {
    $business = actingAsOwner();
    $businessId = $business->business->id;
    app(BusinessTransaction::class)->scope($businessId);
    $member = MemberModel::query()->where('business_id', $businessId)->where('user_id', $business->staff->id)->firstOrFail();
    $query = http_build_query(['desde' => '2026-12-07', 'hasta' => '2026-12-08', 'persona' => $member->id]);

    assertConstantListingQueries("/api/v1/panel/bloqueos?{$query}", function () use ($businessId, $member): void {
        ScheduleBlockModel::factory()->create([
            'business_id' => $businessId,
            'member_id' => $member->id,
            'starts_at' => '2026-12-07T09:00:00-06:00',
            'ends_at' => '2026-12-07T10:00:00-06:00',
        ]);
    });
});

it('lists panel bottles with a fixed query count', function (): void {
    $business = actingAsOwner()->business;

    assertConstantListingQueries('/api/v1/panel/botellas?por_pagina=20', function () use ($business): void {
        DecantBottleModel::factory()->create(['business_id' => $business->id]);
    });
});

it('lists orders and their lines with a fixed query count', function (string $role, string $url): void {
    $business = actingAsRole($role);

    assertConstantListingQueries($url, function () use ($business): void {
        StoredOrders::create($business, status: 'confirmed');
    });
})->with([
    'panel' => ['dueno', '/api/v1/panel/pedidos?estado=confirmado&por_pagina=20'],
    'customer account' => ['cliente', '/api/v1/cuenta/pedidos?por_pagina=20'],
]);

it('lists customer appointments and their perfumes with a fixed query count', function (): void {
    $business = actingAsCustomer();
    $businessId = $business->business->id;
    app(BusinessTransaction::class)->scope($businessId);
    $customer = CustomerModel::query()->where('business_id', $businessId)->where('user_id', $business->customer->id)->firstOrFail();
    $member = MemberModel::query()->where('business_id', $businessId)->where('user_id', $business->staff->id)->firstOrFail();
    $service = ServiceModel::factory()->create(['business_id' => $businessId]);
    $perfume = PerfumeModel::factory()->create(['business_id' => $businessId]);
    $firstStart = now()->toImmutable()->addDay()->startOfDay();

    assertConstantListingQueries('/api/v1/cuenta/citas?por_pagina=20', function (int $index) use ($businessId, $customer, $member, $service, $perfume, $firstStart): void {
        $start = $firstStart->addHours($index);
        $appointment = AppointmentModel::factory()->create([
            'business_id' => $businessId,
            'customer_id' => $customer->id,
            'member_id' => $member->id,
            'service_id' => $service->id,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(45),
            'blocked_until' => $start->addHour(),
        ]);
        DB::table('appointment_perfumes')->insert([
            'id' => (string) Str::uuid7(),
            'business_id' => $businessId,
            'appointment_id' => $appointment->id,
            'perfume_id' => $perfume->id,
        ]);
    });
});

it('lists public availability with a fixed query count as the number of people grows', function (): void {
    $business = BusinessModel::factory()->create();
    $day = now($business->timezone)->toImmutable()->addWeek()->startOfDay();
    $service = ServiceModel::factory()->create(['business_id' => $business->id, 'duration_minutes' => 30]);
    $customer = CustomerModel::factory()->create(['business_id' => $business->id]);
    $hours = [
        'business_id' => $business->id,
        'weekday' => $day->dayOfWeekIso,
    ];
    BusinessHoursModel::factory()->create([...$hours, 'opens_at' => '09:00', 'closes_at' => '10:00']);
    $query = http_build_query(['fecha' => $day->toDateString(), 'servicio' => $service->id]);
    $start = $day->setTime(9, 0);

    assertConstantListingQueries("/api/v1/tiendas/{$business->slug}/disponibilidad?{$query}", function () use ($business, $service, $customer, $hours, $start): void {
        $member = MemberModel::factory()->staff()->create(['business_id' => $business->id, 'attends_appointments' => true]);
        StaffScheduleModel::factory()->create([...$hours, 'member_id' => $member->id, 'starts_at' => '09:00', 'ends_at' => '10:00']);
        ScheduleBlockModel::factory()->create([
            'business_id' => $business->id,
            'member_id' => $member->id,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(15),
        ]);
        AppointmentModel::factory()->create([
            'business_id' => $business->id,
            'customer_id' => $customer->id,
            'member_id' => $member->id,
            'service_id' => $service->id,
            'starts_at' => $start->addMinutes(15),
            'ends_at' => $start->addMinutes(30),
            'blocked_until' => $start->addMinutes(30),
        ]);
    }, 'data.0.personas');
});

it('throws on lazy loading a relationship on a listing outside production', function (): void {
    $business = BusinessModel::factory()->create();
    PerfumeModel::factory()->count(2)->create(['business_id' => $business->id]);
    app(BusinessTransaction::class)->scope($business->id);

    $perfumes = PerfumeModel::query()->where('business_id', $business->id)->get();

    expect(fn () => $perfumes->firstOrFail()->notes)->toThrow(LazyLoadingViolationException::class);
});
