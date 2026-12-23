<?php

declare(strict_types=1);

use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Src\Accounts\Users\Domain\Contracts\PasswordResetTokens;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Shared\Domain\ValueObjects\UserId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Payments\StoredPayments;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class);

/** Get the customer's record of a store, optionally setting up its initial phone for the test. */
function correctionCustomer(StaffedBusiness $store, UserModel $user, ?string $phone = null): CustomerModel
{
    return app(BusinessTransaction::class)->run($store->business->id, function () use ($store, $user, $phone): CustomerModel {
        $customer = CustomerModel::query()->firstOrCreate(['business_id' => $store->business->id, 'user_id' => $user->id]);
        if ($phone !== null) {
            $customer->update(['phone' => $phone]);
        }

        return $customer;
    });
}

it('corrects the account and the two store phones, keeping the history and the other customer', function () {
    $first = actingAsCustomer();
    $second = StaffedBusiness::create();
    $originalHash = $first->customer->password;
    correctionCustomer($second, $second->customer, '8888-0009');
    correctionCustomer($second, $first->customer, '8888-0002');
    $resetToken = app(PasswordResetTokens::class)->issue(new UserId($first->customer->id));
    expect($resetToken)->toBeString();
    $order = StoredOrders::create($first, 'delivered')['order'];
    $payment = StoredPayments::create($first, $order, 'succeeded');
    [$orderBefore, $paymentBefore] = app(BusinessTransaction::class)->run($first->business->id, fn (): array => [
        $order->fresh()?->getRawOriginal(), $payment->fresh()?->getRawOriginal(),
    ]);

    patchJson('/api/v1/cuenta', [
        'nombre' => 'Nombre corregido', 'correo' => 'CORREGIDO@ARCHIVUM.TEST', 'contrasena_actual' => UserFactory::PASSWORD,
        'telefonos' => [['tienda' => $first->business->id, 'telefono' => '+50688880001'], ['tienda' => $second->business->id, 'telefono' => null]],
        'estado' => 'cancelado', 'monto' => 0, 'pedidos' => [], 'pagos' => [],
    ])->assertNoContent();

    expect($first->customer->fresh()?->name)->toBe('Nombre corregido')
        ->and($first->customer->fresh()?->email)->toBe('corregido@archivum.test')
        ->and($first->customer->fresh()?->password)->toBe($originalHash)
        ->and(DB::table('password_reset_tokens')->where('email', $first->customer->email)->exists())->toBeFalse()
        ->and(correctionCustomer($first, $first->customer)->phone)->toBe('+50688880001')
        ->and(correctionCustomer($second, $first->customer)->phone)->toBeNull()
        ->and(correctionCustomer($second, $second->customer)->phone)->toBe('8888-0009');

    app(BusinessTransaction::class)->run($first->business->id, function () use ($order, $payment, $orderBefore, $paymentBefore): void {
        expect($order->fresh()?->getRawOriginal())->toEqual($orderBefore)
            ->and($payment->fresh()?->getRawOriginal())->toEqual($paymentBefore)
            ->and(DB::table('customers')->where('id', $order->customer_id)->value('phone'))->not->toBe('+50688880001');
    });
});

it('changes a name without proof of password when the normalized email is unchanged', function () {
    $business = actingAsCustomer();

    patchJson('/api/v1/cuenta', ['nombre' => 'Otro nombre', 'correo' => strtoupper($business->customer->email)])->assertNoContent();

    expect($business->customer->fresh()?->name)->toBe('Otro nombre');
});

it('requires the current password in the JSON body before changing the email', function (string $url, array $proof) {
    $business = actingAsCustomer();

    patchJson($url, ['correo' => 'nuevo@archivum.test', ...$proof])
        ->assertUnprocessable()->assertJsonStructure(['errores' => ['contrasena_actual']]);

    expect($business->customer->fresh()?->email)->toBe($business->customer->email);
})->with([
    'missing' => ['/api/v1/cuenta', []],
    'wrong' => ['/api/v1/cuenta', ['contrasena_actual' => 'incorrecta']],
    'query string only' => ['/api/v1/cuenta?contrasena_actual='.UserFactory::PASSWORD, []],
]);

it('returns 422 for an email already in use and rolls back the phone change', function () {
    $first = actingAsCustomer();
    $second = StaffedBusiness::create();
    correctionCustomer($first, $first->customer, '8888-0001');

    patchJson('/api/v1/cuenta', [
        'nombre' => 'Nombre corregido', 'correo' => strtoupper($second->customer->email), 'contrasena_actual' => UserFactory::PASSWORD,
        'telefonos' => [['tienda' => $first->business->id, 'telefono' => '8888-0003']],
    ])->assertUnprocessable()
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/datos-invalidos')
        ->assertJsonStructure(['errores' => ['correo']]);

    expect($first->customer->fresh()?->name)->toBe($first->customer->name)
        ->and($first->customer->fresh()?->email)->toBe($first->customer->email)
        ->and(correctionCustomer($first, $first->customer)->phone)->toBe('8888-0001');
});

it('returns 422 for a store where the account is not a customer and rolls back the whole request', function () {
    $first = actingAsCustomer();
    $second = StaffedBusiness::create();
    correctionCustomer($first, $first->customer, '8888-0001');
    correctionCustomer($second, $second->customer, '8888-0002');

    patchJson('/api/v1/cuenta', ['nombre' => 'Nombre corregido', 'telefonos' => [
        ['tienda' => $first->business->id, 'telefono' => '8888-0003'],
        ['tienda' => $second->business->id, 'telefono' => '8888-0004'],
    ]])->assertUnprocessable()->assertJsonStructure(['errores' => ['telefonos']]);

    expect($first->customer->fresh()?->name)->toBe($first->customer->name)
        ->and(correctionCustomer($first, $first->customer)->phone)->toBe('8888-0001')
        ->and(correctionCustomer($second, $second->customer)->phone)->toBe('8888-0002');
});

it('validates the fields and only accepts a list with one phone per store', function (Closure $payload, string $field) {
    $business = actingAsCustomer();

    patchJson('/api/v1/cuenta', $payload($business->business->id))
        ->assertUnprocessable()->assertJsonStructure(['errores' => [$field]]);
})->with([
    'blank name' => [fn (): array => ['nombre' => ' '], 'nombre'],
    'invalid email' => [fn (): array => ['correo' => 'correo'], 'correo'],
    'phones keyed by business' => [fn (string $id): array => ['telefonos' => [$id => ['tienda' => $id, 'telefono' => '8888-0001']]], 'telefonos'],
    'missing phone' => [fn (string $id): array => ['telefonos' => [['tienda' => $id]]], 'telefonos.0.telefono'],
    'invalid phone' => [fn (string $id): array => ['telefonos' => [['tienda' => $id, 'telefono' => 'no es un teléfono']]], 'telefonos.0.telefono'],
    'WhatsApp without the country code' => [fn (string $id): array => ['telefonos' => [['tienda' => $id, 'telefono' => '8888-0001', 'acepta_whatsapp' => true]]], 'telefonos.0.telefono'],
    'WhatsApp without a phone' => [fn (string $id): array => ['telefonos' => [['tienda' => $id, 'telefono' => null, 'acepta_whatsapp' => true]]], 'telefonos.0.telefono'],
    'WhatsApp that is not a boolean' => [fn (string $id): array => ['telefonos' => [['tienda' => $id, 'telefono' => '+50688880001', 'acepta_whatsapp' => 'si']]], 'telefonos.0.acepta_whatsapp'],
    'duplicate store' => [fn (string $id): array => ['telefonos' => [['tienda' => $id, 'telefono' => null], ['tienda' => strtoupper($id), 'telefono' => '8888-0001']]], 'telefonos.0.tienda'],
]);

it('keeps the date when the customer accepts WhatsApp, for that phone and that store only', function () {
    travelTo('2026-12-23 10:00:00');
    $first = actingAsCustomer();
    $second = StaffedBusiness::create();
    correctionCustomer($second, $first->customer, '+50688880002');
    $correct = fn (array $entry) => patchJson('/api/v1/cuenta', ['telefonos' => [['tienda' => $first->business->id, ...$entry]]])->assertNoContent();
    $consentedAt = fn (): ?string => correctionCustomer($first, $first->customer)->whatsapp_consent_at?->toDateTimeString();

    $correct(['telefono' => '+506 8888-0001', 'acepta_whatsapp' => true]);

    expect($consentedAt())->toBe('2026-12-23 10:00:00')
        ->and(correctionCustomer($first, $first->customer)->phone)->toBe('+50688880001')
        ->and(correctionCustomer($second, $first->customer)->whatsapp_consent_at)->toBeNull();

    travelTo('2026-12-24 10:00:00');
    $correct(['telefono' => '+50688880001', 'acepta_whatsapp' => true]);
    $correct(['telefono' => '+50688880001']);
    expect($consentedAt())->toBe('2026-12-23 10:00:00');

    getJson('/api/v1/cuenta/datos')->assertOk()->assertJsonFragment(['telefono' => '+50688880001', 'whatsapp_aceptado_en' => '2026-12-23T10:00:00-06:00']);
});

it('withdraws the consent when the customer asks for it, changes the phone or clears it', function (array $entry) {
    $business = actingAsCustomer();
    correctionCustomer($business, $business->customer, '+50688880001');
    app(BusinessTransaction::class)->run($business->business->id, fn () => correctionCustomer($business, $business->customer)->update(['whatsapp_consent_at' => now()]));

    patchJson('/api/v1/cuenta', ['telefonos' => [['tienda' => $business->business->id, ...$entry]]])->assertNoContent();

    expect(correctionCustomer($business, $business->customer)->whatsapp_consent_at)->toBeNull();
})->with([
    'withdrawn' => [['telefono' => '+50688880001', 'acepta_whatsapp' => false]],
    'another phone' => [['telefono' => '+50688880003']],
    'no phone' => [['telefono' => null]],
]);
