<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Scheduling\Appointments\Application\UseCases\ScheduleAppointmentReminders;
use Src\Scheduling\Appointments\Domain\Contracts\AppointmentRepository;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentId;
use Src\Scheduling\Appointments\Infrastructure\Jobs\SendAppointmentReminderJob;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Infrastructure\Queue\JobBusinessContext;
use Src\Shared\Infrastructure\Queue\ScopeJobToBusiness;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\WaitlistStore;
use Tests\Support\Shared\ScopesQueriesToBusiness;

use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class, ScopesQueriesToBusiness::class);

/** A confirmed appointment of the store at ten in the morning of its day, with its reminders scheduled. */
function appointmentWithReminders(WaitlistStore $store): string
{
    $start = $store->day->setTime(10, 0);
    $appointment = $store->appointment($store->customer(UserModel::factory()->create())->id, [
        'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'), 'status' => 'confirmed',
    ]);
    scheduleReminders($store, $appointment->id);

    return $appointment->id;
}

/** Schedule the reminders of the appointment as booking and rescheduling do. */
function scheduleReminders(WaitlistStore $store, string $appointmentId): void
{
    app()->instance(BusinessContext::class, new JobBusinessContext(new BusinessId($store->business->id)));
    app(BusinessTransaction::class)->run($store->business->id, function () use ($appointmentId): void {
        $appointment = app(AppointmentRepository::class)->find(new AppointmentId($appointmentId));
        assert($appointment !== null);
        app(ScheduleAppointmentReminders::class)->execute($appointment, now()->toDateTimeImmutable());
    });
}

/**
 * The reminder jobs queued so far.
 *
 * @return list<SendAppointmentReminderJob>
 */
function reminderJobs(): array
{
    return array_values(Queue::pushed(SendAppointmentReminderJob::class)->all());
}

/** Work one job twice, as a worker that got it again would. */
function workReminder(SendAppointmentReminderJob $job): void
{
    foreach ([1, 2] as $time) {
        new ScopeJobToBusiness($job->businessId)->handle($job, fn () => app()->call([$job, 'handle']));
    }
}

/**
 * Types of the notices the app keeps in the store.
 *
 * @return list<string>
 */
function reminderNotices(WaitlistStore $store): array
{
    return app(BusinessTransaction::class)->run($store->business->id, fn (): array => array_values(
        DB::table('customer_notifications')->orderBy('created_at')->pluck('notice_type')->map(strval(...))->all(),
    ));
}

beforeEach(function (): void {
    config(['archivum.notifications.channels' => 'app']);
    Mail::fake();
});

it('R46: sends the two reminders at their time and only once', function (): void {
    Queue::fake([SendAppointmentReminderJob::class]);
    $store = WaitlistStore::create();
    appointmentWithReminders($store);
    [$first, $second] = reminderJobs();

    expect($first->delay)->toEqual($store->day->modify('-1 day')->setTime(10, 0))
        ->and($second->delay)->toEqual($store->day->setTime(8, 0));

    travelTo($store->day->modify('-1 day')->setTime(9, 59));
    workReminder($first);
    expect(reminderNotices($store))->toBe([]);

    travelTo($store->day->modify('-1 day')->setTime(10, 0));
    workReminder($first);
    workReminder($second);
    expect(reminderNotices($store))->toBe(['appointment_reminder_first']);

    travelTo($store->day->setTime(8, 0));
    workReminder($first);
    workReminder($second);
    expect(reminderNotices($store))->toBe(['appointment_reminder_first', 'appointment_reminder_second']);
});

it('sends no reminder of an appointment that is no longer confirmed', function (string $status): void {
    Queue::fake([SendAppointmentReminderJob::class]);
    $store = WaitlistStore::create();
    $appointment = appointmentWithReminders($store);
    $this->scopeQueriesTo($store->business->id);
    DB::table('appointments')->where('id', $appointment)->update(['status' => $status, 'cancelled_at' => $status === 'cancelled' ? now() : null]);

    travelTo($store->day->setTime(8, 0));
    array_map(workReminder(...), reminderJobs());

    expect(reminderNotices($store))->toBe([]);
})->with(['cancelled', 'completed', 'no_show']);

it('moves the pending reminders when the appointment is moved', function (): void {
    Queue::fake([SendAppointmentReminderJob::class]);
    $store = WaitlistStore::create();
    $appointment = appointmentWithReminders($store);
    $old = reminderJobs();
    $start = $store->day->modify('+1 day')->setTime(15, 0);
    $this->scopeQueriesTo($store->business->id);
    DB::table('appointments')->where('id', $appointment)->update([
        'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'),
    ]);
    scheduleReminders($store, $appointment);
    $new = array_slice(reminderJobs(), 2);

    travelTo($store->day->setTime(8, 0));
    array_map(workReminder(...), $old);
    expect(reminderNotices($store))->toBe([]);

    travelTo($store->day->setTime(15, 0));
    workReminder($new[0]);
    expect(reminderNotices($store))->toBe(['appointment_reminder_first']);
});

it('does not schedule a reminder whose time already passed', function (): void {
    Queue::fake([SendAppointmentReminderJob::class]);
    $store = WaitlistStore::create();
    travelTo($store->day->modify('-1 day')->setTime(21, 0));
    appointmentWithReminders($store);

    expect(array_map(fn (SendAppointmentReminderJob $job): string => $job->type->value, reminderJobs()))->toBe(['second']);
});

it('R56: rejects a repeated reminder and one of the appointment of another store', function (): void {
    Queue::fake([SendAppointmentReminderJob::class]);
    $store = WaitlistStore::create();
    $appointment = appointmentWithReminders($store);
    $other = WaitlistStore::create();

    foreach ([$store, $other] as $of) {
        $insert = fn () => app(BusinessTransaction::class)->run($of->business->id, fn (): bool => DB::table('appointment_reminders')->insert([
            'business_id' => $of->business->id, 'appointment_id' => $appointment, 'type' => 'first', 'send_at' => now(), 'send_until' => now()->addHour(),
        ]));
        expect($insert)->toThrow(QueryException::class, $of === $store ? 'Unique violation' : 'Foreign key violation');
    }

    $this->scopeQueriesTo($other->business->id);
    expect(DB::table('appointment_reminders')->count())->toBe(0);
});
