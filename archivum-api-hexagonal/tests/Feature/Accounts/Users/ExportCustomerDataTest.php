<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Accounts\Users\Domain\Contracts\PrivacyConsents;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Decants\Packs\Infrastructure\Persistence\Models\DecantPackModel;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Shared\Domain\ValueObjects\UserId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Payments\StoredPayments;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

/** @return array{telefono: string, citas: list<string>, lista_de_espera: list<string>, pedidos: list<string>, pagos: list<string>, paquetes_comprados: list<string>, avisos: list<string>} */
function storeCustomerExportHistory(StaffedBusiness $business, UserModel $user, string $phone): array
{
    $businessId = $business->business->id;
    $order = StoredOrders::create($business, 'delivered')['order'];

    return app(BusinessTransaction::class)->run($businessId, function () use ($business, $businessId, $user, $order, $phone): array {
        $customer = CustomerModel::query()->firstOrCreate(['business_id' => $businessId, 'user_id' => $user->id]);
        $customer->update(['phone' => $phone]);
        $order->update(['customer_id' => $customer->id]);
        $appointment = AppointmentModel::factory()->cancelled()->create(['business_id' => $businessId, 'customer_id' => $customer->id]);
        $pack = DecantPackModel::factory()->exhausted()->create(['business_id' => $businessId, 'customer_id' => $customer->id]);
        $orderPayment = StoredPayments::create($business, $order, 'succeeded');
        $packPayment = StoredPayments::forPack($business, $pack->id, 'succeeded');
        $entryId = (string) Str::uuid7();
        $noticeId = (string) Str::uuid7();

        DB::table('waitlist_entries')->insert([
            'id' => $entryId, 'business_id' => $businessId, 'customer_id' => $customer->id,
            'service_id' => $appointment->service_id, 'date' => now()->subDay()->toDateString(), 'status' => 'expired',
        ]);
        DB::table('customer_notifications')->insert([
            'id' => $noticeId, 'business_id' => $businessId, 'customer_id' => $customer->id,
            'notice_type' => 'order_placed', 'reference_id' => $order->id, 'title' => 'Pedido recibido', 'body' => 'Recibimos su pedido.',
        ]);

        $reviewId = (string) Str::uuid7();
        DB::table('reviews')->insert([
            'id' => $reviewId, 'business_id' => $businessId, 'customer_id' => $customer->id, 'order_id' => $order->id,
            'perfume_id' => DB::table('perfumes')->value('id'), 'rating' => 4, 'text' => 'Dura toda la noche.',
        ]);

        return [
            'telefono' => $phone, 'citas' => [$appointment->id], 'lista_de_espera' => [$entryId],
            'pedidos' => [$order->id], 'pagos' => [$orderPayment->id, $packPayment->id],
            'paquetes_comprados' => [$pack->id], 'avisos' => [$noticeId], 'resenas' => [$reviewId],
        ];
    });
}

it('downloads only the history of the signed-in customer in each store', function () {
    $first = StaffedBusiness::create();
    $second = StaffedBusiness::create();
    $firstHistory = storeCustomerExportHistory($first, $first->customer, '8888-0001');
    $sharedHistory = storeCustomerExportHistory($second, $first->customer, '8888-0002');
    $secondHistory = storeCustomerExportHistory($second, $second->customer, '8888-0003');

    foreach ([[$first, [$first->business->id => $firstHistory, $second->business->id => $sharedHistory]],
        [$second, [$second->business->id => $secondHistory]]] as [$account, $expected]) {
        app(PrivacyConsents::class)->record(new UserId($account->customer->id), '2026-12');
        actingAsCustomer($account);
        $response = getJson('/api/v1/cuenta/datos')->assertOk()
            ->assertDownload('mis-datos.json')
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('cuenta.id', $account->customer->id)
            ->assertJsonPath('cuenta.nombre', $account->customer->name)
            ->assertJsonPath('cuenta.correo', $account->customer->email)
            ->assertJsonPath('cuenta.version_aviso_privacidad', '2026-12')
            ->assertJsonMissingPath('cuenta.password')
            ->assertJsonMissingPath('cuenta.contrasena');

        $stores = array_column((array) $response->json('tiendas'), null, 'id');
        expect(array_keys($stores))->toEqualCanonicalizing(array_keys($expected));

        foreach ($expected as $businessId => $history) {
            $store = $stores[$businessId];
            expect($store['telefono'])->toBe($history['telefono']);
            foreach (array_diff_key($history, ['telefono' => true]) as $group => $ids) {
                expect(array_column($store[$group], 'id'))->toEqualCanonicalizing($ids);
            }

            expect(array_intersect(['provider_reference', 'url_pago'], array_keys($store['pagos'][0])))->toBe([])
                ->and($store['pedidos'][0]['lineas'])->toHaveCount(1)
                ->and($store['pedidos'][0]['lineas'][0])->toHaveKeys(['id', 'precio_unitario', 'cantidad'])
                ->and(array_intersect(['costo', 'costo_proveedor', 'purchase_order_line_id'], array_keys($store['pedidos'][0]['lineas'][0])))->toBe([])
                ->and(array_column($store['pagos'], 'paquete_id'))->toContain($history['paquetes_comprados'][0])
                ->and($store['avisos'][0]['titulo'])->toBe('Pedido recibido')
                ->and($store['resenas'][0]['texto'])->toBe('Dura toda la noche.');
        }
    }
});

it('downloads an empty store list for a customer who has yet to use a store', function () {
    $business = actingAsCustomer();
    app(BusinessTransaction::class)->run($business->business->id, fn (): int => DB::table('customers')->where('user_id', $business->customer->id)->delete());

    getJson('/api/v1/cuenta/datos')->assertOk()->assertJsonPath('tiendas', []);
});
