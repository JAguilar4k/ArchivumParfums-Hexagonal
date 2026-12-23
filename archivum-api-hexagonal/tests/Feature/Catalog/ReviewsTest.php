<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Catalog\Reviews\Infrastructure\Persistence\Models\ReviewModel;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Models\AppointmentModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Sales\StoredOrders;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabaseAsOwner::class);

/**
 * Run a query inside the store, as its requests do.
 *
 * @template TResult
 *
 * @param  Closure(): TResult  $operation
 * @return TResult
 */
function inStore(StaffedBusiness $store, Closure $operation): mixed
{
    return app(BusinessTransaction::class)->run($store->business->id, $operation);
}

/** Sign in the customer of the store. */
function reviewAs(UserModel $user): void
{
    Sanctum::actingAs($user, Ability::namesGrantedTo(AccountRole::Customer));
}

/**
 * An appointment of the customer of the store to try one perfume.
 *
 * @return array{url: string, perfume: string, id: string}
 */
function triedPerfume(StaffedBusiness $store, string $status = 'completed'): array
{
    return inStore($store, function () use ($store, $status): array {
        $perfume = StoredPerfumes::create($store->business->id, 'Dior', 'Sauvage '.Str::random(5))->id->value;
        $customer = CustomerModel::query()->where('user_id', $store->customer->id)->sole();
        $appointment = AppointmentModel::factory()->create(['business_id' => $store->business->id, 'customer_id' => $customer->id, 'status' => $status]);
        DB::table('appointment_perfumes')->insert(['business_id' => $store->business->id, 'appointment_id' => $appointment->id, 'perfume_id' => $perfume]);

        return ['url' => "/api/v1/cuenta/citas/{$appointment->id}/resenas", 'perfume' => $perfume, 'id' => $appointment->id];
    });
}

/**
 * An order of the customer of the store with a bottle and a decant of the same perfume.
 *
 * @return array{url: string, perfume: string, id: string}
 */
function boughtPerfume(StaffedBusiness $store, string $status = 'delivered', bool $withBottle = true, bool $withDecant = false): array
{
    $order = StoredOrders::create($store, $status, $withBottle, $withDecant);
    $perfume = inStore($store, fn (): mixed => DB::table('perfume_variants')->where('id', $order['variant_id'])->value('perfume_id'));
    assert(is_string($perfume));

    return ['url' => "/api/v1/cuenta/pedidos/{$order['order']->id}/resenas", 'perfume' => $perfume, 'id' => $order['order']->id];
}

/** @return array{perfume_id: string, calificacion: int, texto: string} */
function reviewBody(string $perfume): array
{
    return ['perfume_id' => $perfume, 'calificacion' => 5, 'texto' => ' <b>Fresco</b> y duradero. '];
}

it('reviews a perfume tried in an attended appointment, as plain text', function () {
    $store = StaffedBusiness::create();
    $tried = triedPerfume($store);
    reviewAs($store->customer);

    postJson($tried['url'], reviewBody($tried['perfume']))->assertCreated()
        ->assertJsonPath('data.perfume_id', $tried['perfume'])
        ->assertJsonPath('data.calificacion', 5)
        ->assertJsonPath('data.texto', '<b>Fresco</b> y duradero.')
        ->assertJsonStructure(['data' => ['id', 'perfume_id', 'calificacion', 'texto', 'creada_en']]);

    $review = inStore($store, fn (): ReviewModel => ReviewModel::query()->sole());
    expect($review->appointment_id)->toBe($tried['id'])
        ->and($review->order_id)->toBeNull();
});

it('reviews a perfume received in a delivered order, as a bottle or as a decant', function (bool $bottle, bool $decant) {
    $store = StaffedBusiness::create();
    $bought = boughtPerfume($store, withBottle: $bottle, withDecant: $decant);
    reviewAs($store->customer);

    postJson($bought['url'], reviewBody($bought['perfume']))->assertCreated();

    expect(inStore($store, fn (): mixed => ReviewModel::query()->sole()->order_id))->toBe($bought['id']);
})->with(['a bottle' => [true, false], 'a decant' => [false, true], 'both' => [true, true]]);

it('reviews each perfume once per visit', function () {
    $store = StaffedBusiness::create();
    [$tried, $bought] = [triedPerfume($store), boughtPerfume($store)];
    reviewAs($store->customer);

    foreach ([$tried, $bought] as $visit) {
        postJson($visit['url'], reviewBody($visit['perfume']))->assertCreated();
        postJson($visit['url'], reviewBody($visit['perfume']))->assertConflict()
            ->assertJsonPath('type', fn (string $type): bool => str_ends_with($type, 'conflicto'))
            ->assertJsonPath('detail', 'Ya dejó una reseña de este perfume.');
    }

    expect(inStore($store, fn (): int => ReviewModel::query()->count()))->toBe(2);
});

it('waits for the appointment to be attended', function (string $status) {
    $store = StaffedBusiness::create();
    $tried = triedPerfume($store, $status);
    reviewAs($store->customer);

    postJson($tried['url'], reviewBody($tried['perfume']))->assertConflict();
})->with(['confirmed', 'cancelled', 'no_show']);

it('waits for the order to be delivered', function (string $status) {
    $store = StaffedBusiness::create();
    $bought = boughtPerfume($store, $status);
    reviewAs($store->customer);

    postJson($bought['url'], reviewBody($bought['perfume']))->assertConflict();
})->with(['pending_payment', 'confirmed', 'ready', 'cancelled']);

it('rejects an invalid field', function (array $change, string $field) {
    $store = StaffedBusiness::create();
    $tried = triedPerfume($store);
    reviewAs($store->customer);

    postJson($tried['url'], [...reviewBody($tried['perfume']), ...$change])->assertUnprocessable()->assertJsonValidationErrors($field, 'errores');
})->with([
    'a rating of 0' => [['calificacion' => 0], 'calificacion'],
    'a rating of 6' => [['calificacion' => 6], 'calificacion'],
    'a rating with decimals' => [['calificacion' => 4.5], 'calificacion'],
    'an empty text' => [['texto' => '   '], 'texto'],
    'an oversized text' => [['texto' => str_repeat('a', 1001)], 'texto'],
    'a perfume that is not an identifier' => [['perfume_id' => 'sauvage'], 'perfume_id'],
]);

it('rejects a perfume that was not in the visit or whose line never arrived', function () {
    $store = StaffedBusiness::create();
    [$tried, $bought] = [triedPerfume($store), boughtPerfume($store)];
    reviewAs($store->customer);

    postJson($tried['url'], reviewBody($bought['perfume']))->assertUnprocessable()->assertJsonValidationErrors('perfume_id', 'errores');
    postJson($bought['url'], reviewBody($tried['perfume']))->assertUnprocessable()->assertJsonValidationErrors('perfume_id', 'errores');

    inStore($store, fn (): int => DB::table('order_lines')->where('order_id', $bought['id'])->update(['status' => 'unavailable']));
    postJson($bought['url'], reviewBody($bought['perfume']))->assertUnprocessable()->assertJsonValidationErrors('perfume_id', 'errores');
});

it('does not find the visit of another customer nor of another store', function () {
    [$store, $other] = [StaffedBusiness::create(), StaffedBusiness::create()];
    [$tried, $bought] = [triedPerfume($store), boughtPerfume($store)];
    $neighbour = UserModel::factory()->create();
    inStore($store, fn (): CustomerModel => CustomerModel::factory()->create(['business_id' => $store->business->id, 'user_id' => $neighbour->id]));

    foreach ([$neighbour, $other->customer] as $stranger) {
        reviewAs($stranger);
        postJson($tried['url'], reviewBody($tried['perfume']))->assertNotFound();
        postJson($bought['url'], reviewBody($bought['perfume']))->assertNotFound();
    }

    expect(inStore($store, fn (): int => ReviewModel::query()->count()))->toBe(0);
});

it('is only for customers', function () {
    $store = StaffedBusiness::create();
    [$tried, $bought] = [triedPerfume($store), boughtPerfume($store)];

    postJson($tried['url'], reviewBody($tried['perfume']))->assertUnauthorized();

    Sanctum::actingAs($store->customer, Ability::namesGrantedTo(AccountRole::Owner));
    postJson($tried['url'], reviewBody($tried['perfume']))->assertForbidden();
    postJson($bought['url'], reviewBody($bought['perfume']))->assertForbidden();
});

it('deletes the reviews with the account that wrote them', function () {
    $store = StaffedBusiness::create();
    $tried = triedPerfume($store);
    $store->customer->update(['password' => bcrypt('clave-de-prueba-1')]);
    reviewAs($store->customer);
    postJson($tried['url'], reviewBody($tried['perfume']))->assertCreated();

    deleteJson('/api/v1/cuenta', ['contrasena_actual' => 'clave-de-prueba-1'])->assertNoContent();

    expect(inStore($store, fn (): int => ReviewModel::query()->count()))->toBe(0);
});

it('protects the table by itself', function (array $change, string $constraint) {
    [$store, $other] = [StaffedBusiness::create(), StaffedBusiness::create()];
    [$tried, $foreign] = [triedPerfume($store), triedPerfume($other)];
    $row = fn (): array => [
        'business_id' => $store->business->id, 'customer_id' => CustomerModel::query()->where('user_id', $store->customer->id)->value('id'),
        'perfume_id' => $tried['perfume'], 'appointment_id' => $tried['id'], 'rating' => 3, 'text' => 'Bien.',
    ];
    $change = array_map(fn (mixed $value): mixed => $value === 'foreign' ? $foreign['id'] : $value, $change);

    expect(fn () => inStore($store, fn (): bool => DB::table('reviews')->insert([...$row(), ...$change])))
        ->toThrow(QueryException::class, $constraint);
})->with([
    'a rating of 0' => [['rating' => 0], 'reviews_rating_check'],
    'a rating of 6' => [['rating' => 6], 'reviews_rating_check'],
    'no visit' => [['appointment_id' => null], 'reviews_source_check'],
    'two visits' => [['order_id' => '0199a000-0000-7000-8000-000000000001'], 'reviews_source_check'],
    'the appointment of another store' => [['appointment_id' => 'foreign'], 'reviews_appointment_id_business_id_foreign'],
]);
