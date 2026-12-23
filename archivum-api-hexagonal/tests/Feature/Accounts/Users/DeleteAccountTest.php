<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Payments\StoredPayments;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabaseAsOwner::class);

const DELETED_ACCOUNT_PASSWORD = 'clave-actual-11';

/** Give the account a known password and open a session, through the API. */
function sessionToDelete(UserModel $user): string
{
    $user->forceFill(['password' => bcrypt(DELETED_ACCOUNT_PASSWORD)])->save();
    Auth::forgetGuards();

    return (string) postJson('/api/v1/sesiones', ['correo' => $user->email, 'contrasena' => DELETED_ACCOUNT_PASSWORD, 'dispositivo' => 'Prueba'])
        ->assertCreated()->json('data.token');
}

/** @return TestResponse<JsonResponse> */
function deleteAccount(string $token, string $password = DELETED_ACCOUNT_PASSWORD): TestResponse
{
    Auth::forgetGuards();

    return deleteJson('/api/v1/cuenta', ['contrasena_actual' => $password], ['Authorization' => "Bearer {$token}"]);
}

/** The record of the customer in the business, with the phone given the first time. */
function customerRecord(StaffedBusiness $business, UserModel $user, ?string $phone = null): CustomerModel
{
    return app(BusinessTransaction::class)->run($business->business->id, function () use ($business, $user, $phone): CustomerModel {
        $customer = CustomerModel::query()->firstOrCreate(['business_id' => $business->business->id, 'user_id' => $user->id]);
        if ($phone !== null) {
            $customer->update(['phone' => $phone, 'whatsapp_consent_at' => now()]);
        }

        return $customer;
    });
}

it('forgets the name, the email and the phone of every store, and closes every session', function () {
    $first = StaffedBusiness::create();
    $second = StaffedBusiness::create();
    $user = $first->customer;
    $email = $user->email;
    customerRecord($first, $user, '8888-0001');
    customerRecord($second, $user, '8888-0002');
    $token = sessionToDelete($user);
    $otherToken = sessionToDelete($user);

    deleteAccount($token)->assertNoContent();

    expect($user->fresh()?->name)->toBe('Cuenta eliminada')
        ->and($user->fresh()?->email)->toBe("eliminada-{$user->id}@archivum.invalid")
        ->and(customerRecord($first, $user)->phone)->toBeNull()
        ->and(customerRecord($first, $user)->whatsapp_consent_at)->toBeNull()
        ->and(customerRecord($second, $user)->phone)->toBeNull();

    foreach ([$token, $otherToken] as $closed) {
        Auth::forgetGuards();
        getJson('/api/v1/cuenta', ['Authorization' => "Bearer {$closed}"])->assertUnauthorized();
    }
    Auth::forgetGuards();
    postJson('/api/v1/sesiones', ['correo' => $email, 'contrasena' => DELETED_ACCOUNT_PASSWORD, 'dispositivo' => 'Prueba'])->assertUnauthorized();
    postJson('/api/v1/cuentas', ['nombre' => 'Otra persona', 'correo' => $email, 'contrasena' => 'clave-nueva-222', 'acepta_privacidad' => true])->assertCreated();
});

it('keeps the orders and payments, linked to the customer without personal data', function () {
    $business = StaffedBusiness::create();
    $order = StoredOrders::create($business, 'delivered')['order'];
    $payment = StoredPayments::create($business, $order, 'succeeded');
    $before = customerRecord($business, $business->customer);

    deleteAccount(sessionToDelete($business->customer))->assertNoContent();

    app(BusinessTransaction::class)->run($business->business->id, function () use ($order, $payment, $before): void {
        expect(DB::table('orders')->where('id', $order->id)->value('customer_id'))->toBe($before->id)
            ->and(DB::table('payments')->where('id', $payment->id)->value('status'))->toBe('succeeded')
            ->and(DB::table('audit_logs')->where('action', 'account.deleted')->get(['resource_id', 'before', 'after'])->all())
            ->toEqual([(object) ['resource_id' => $before->id, 'before' => null, 'after' => null]]);
    });
});

it('answers 422 in contrasena_actual when it is wrong or absent, and changes nothing', function (string $password) {
    $business = StaffedBusiness::create();
    $token = sessionToDelete($business->customer);
    $name = $business->customer->name;

    deleteAccount($token, $password)->assertUnprocessable()->assertJsonStructure(['errores' => ['contrasena_actual']]);

    expect($business->customer->fresh()?->name)->toBe($name);
    Auth::forgetGuards();
    getJson('/api/v1/cuenta', ['Authorization' => "Bearer {$token}"])->assertOk();
})->with(['wrong' => ['otra-clave-33'], 'absent' => ['']]);

it('never takes the password from the address', function () {
    $user = StaffedBusiness::create()->customer;
    $token = sessionToDelete($user);
    Auth::forgetGuards();

    deleteJson('/api/v1/cuenta?contrasena_actual='.DELETED_ACCOUNT_PASSWORD, [], ['Authorization' => "Bearer {$token}"])
        ->assertUnprocessable()->assertJsonStructure(['errores' => ['contrasena_actual']]);
});

it('answers 409 with an order in progress, in any of the stores, and changes nothing', function (string $status) {
    $first = StaffedBusiness::create();
    $second = StaffedBusiness::create();
    customerRecord($first, $second->customer, '8888-0001');
    StoredOrders::create($second, $status);
    $name = $second->customer->name;

    deleteAccount(sessionToDelete($second->customer))->assertConflict();

    expect($second->customer->fresh()?->name)->toBe($name)
        ->and(customerRecord($first, $second->customer)->phone)->toBe('8888-0001');
})->with(['pending_payment', 'confirmed', 'ordered', 'ready']);

it('answers 409 only while the customer has a confirmed appointment to come', function (string $status, string $startsAt, int $answer) {
    $business = StaffedBusiness::create();
    $customer = customerRecord($business, $business->customer);
    app(BusinessTransaction::class)->run($business->business->id, fn (): AppointmentModel => AppointmentModel::factory()->create([
        'business_id' => $business->business->id, 'customer_id' => $customer->id, 'status' => $status, 'starts_at' => now()->modify($startsAt),
        'ends_at' => now()->modify($startsAt)->addHour(), 'blocked_until' => now()->modify($startsAt)->addHour(),
    ]));

    deleteAccount(sessionToDelete($business->customer))->assertStatus($answer);
})->with([
    'to come' => ['confirmed', '+2 days', 409],
    'past' => ['confirmed', '-2 days', 204],
]);

it('leaves the other customers as they are', function () {
    $business = StaffedBusiness::create();
    $other = UserModel::factory()->create(['name' => 'Otra Clienta']);
    customerRecord($business, $other, '8888-0009');

    deleteAccount(sessionToDelete($business->customer))->assertNoContent();

    expect($other->fresh()?->name)->toBe('Otra Clienta')->and(customerRecord($business, $other)->phone)->toBe('8888-0009');
});

it('forbids the owner and the staff, whose accounts the owner manages', function (string $person) {
    deleteAccount(sessionToDelete(StaffedBusiness::create()->{$person}))->assertForbidden();
})->with(['owner', 'staff']);
