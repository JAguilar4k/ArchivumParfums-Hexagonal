<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\TwoBusinesses;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

pest()->use(RefreshDatabaseAsOwner::class);

const ACCOUNT_NOTICES = '/api/v1/cuenta/avisos';

function insertAccountNotice(string $store, string $email, string $createdAt, ?string $readAt = null): string
{
    $business = TwoBusinesses::idOf($store);
    $user = TwoBusinesses::userIdOf($email);
    $id = (string) Str::uuid7();

    app(BusinessTransaction::class)->run($business, function () use ($business, $user, $id, $createdAt, $readAt): void {
        $customer = CustomerModel::query()->where('business_id', $business)->where('user_id', $user)->sole();

        DB::table('customer_notifications')->insert([
            'id' => $id,
            'business_id' => $business,
            'customer_id' => $customer->id,
            'notice_type' => 'order_ready',
            'reference_id' => (string) Str::uuid7(),
            'title' => 'Tu pedido está listo',
            'body' => 'Ya podés retirar tu pedido.',
            'created_at' => $createdAt,
            'read_at' => $readAt,
        ]);
    });

    return $id;
}

function accountNoticeReadAt(string $store, string $id): ?string
{
    return app(BusinessTransaction::class)->run(TwoBusinesses::idOf($store), function () use ($id): ?string {
        $readAt = DB::table('customer_notifications')->where('id', $id)->sole()->read_at;

        return $readAt === null ? null : (new DateTimeImmutable($readAt))->format(DATE_ATOM);
    });
}

it('R45: paginates only the customer notices across both stores, newest first, and can filter unread notices', function () {
    TwoBusinesses::create();
    $customer = TwoBusinesses::CUSTOMER_OF_BOTH;
    $oldest = insertAccountNotice(TwoBusinesses::FIRST, $customer, '2026-12-04T10:00:00-06:00');
    $read = insertAccountNotice(TwoBusinesses::FIRST, $customer, '2026-12-05T10:00:00-06:00', '2026-12-05T11:00:00-06:00');
    $newest = insertAccountNotice(TwoBusinesses::SECOND, $customer, '2026-12-06T10:00:00-06:00');
    insertAccountNotice(TwoBusinesses::FIRST, TwoBusinesses::CUSTOMER, '2026-12-07T10:00:00-06:00');
    TwoBusinesses::actAs($customer);

    getJson(ACCOUNT_NOTICES.'?por_pagina=2')->assertOk()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('data.0', [
            'id' => $newest,
            'tipo' => 'pedido_listo',
            'titulo' => 'Tu pedido está listo',
            'mensaje' => 'Ya podés retirar tu pedido.',
            'tienda' => [
                'id' => TwoBusinesses::idOf(TwoBusinesses::SECOND),
                'nombre' => TwoBusinesses::NAMES[TwoBusinesses::SECOND],
                'slug' => TwoBusinesses::SECOND,
            ],
            'creado_en' => '2026-12-06T10:00:00-06:00',
            'leido_en' => null,
        ])
        ->assertJsonPath('data.1.id', $read)
        ->assertJsonPath('data.1.leido_en', '2026-12-05T11:00:00-06:00')
        ->assertJsonPath('links.next', url(ACCOUNT_NOTICES).'?por_pagina=2&pagina=2');

    getJson(ACCOUNT_NOTICES.'?por_pagina=2&pagina=2')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $oldest);

    getJson(ACCOUNT_NOTICES.'?no_leidos=1')->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', $newest)
        ->assertJsonPath('data.1.id', $oldest);
});

it('marks an owned notice in the second store and preserves its first read date on repeat requests', function () {
    TwoBusinesses::create();
    $id = insertAccountNotice(TwoBusinesses::SECOND, TwoBusinesses::CUSTOMER_OF_BOTH, '2026-12-06T10:00:00-06:00');
    TwoBusinesses::actAs(TwoBusinesses::CUSTOMER_OF_BOTH);
    $firstRead = '2026-12-07T10:00:00-06:00';

    travelTo(new DateTimeImmutable($firstRead));
    postJson(ACCOUNT_NOTICES.'/'.$id.'/lectura')->assertOk()
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.leido_en', $firstRead);

    travelTo(new DateTimeImmutable('2026-12-07T11:00:00-06:00'));
    postJson(ACCOUNT_NOTICES.'/'.$id.'/lectura')->assertOk()->assertJsonPath('data.leido_en', $firstRead);
    expect(accountNoticeReadAt(TwoBusinesses::SECOND, $id))->toBe($firstRead);
});

it('returns 404 for another customer in the same store and for a notice in another store', function () {
    TwoBusinesses::create();
    $sameStore = insertAccountNotice(TwoBusinesses::FIRST, TwoBusinesses::CUSTOMER_OF_BOTH, '2026-12-06T10:00:00-06:00');
    $otherStore = insertAccountNotice(TwoBusinesses::SECOND, TwoBusinesses::CUSTOMER_OF_BOTH, '2026-12-06T10:00:00-06:00');
    TwoBusinesses::actAs(TwoBusinesses::CUSTOMER);

    getJson(ACCOUNT_NOTICES)->assertOk()->assertJsonPath('meta.total', 0)->assertJsonCount(0, 'data');
    postJson(ACCOUNT_NOTICES.'/'.$sameStore.'/lectura')->assertNotFound();
    postJson(ACCOUNT_NOTICES.'/'.$otherStore.'/lectura')->assertNotFound();
    postJson(ACCOUNT_NOTICES.'/'.Str::uuid7().'/lectura')->assertNotFound();

    expect(accountNoticeReadAt(TwoBusinesses::FIRST, $sameStore))->toBeNull();
    expect(accountNoticeReadAt(TwoBusinesses::SECOND, $otherStore))->toBeNull();
});

it('marks all owned unread notices across stores and preserves previous read dates', function () {
    TwoBusinesses::create();
    $customer = TwoBusinesses::CUSTOMER_OF_BOTH;
    $createdAt = '2026-12-06T10:00:00-06:00';
    $previousRead = '2026-12-06T11:00:00-06:00';
    $first = insertAccountNotice(TwoBusinesses::FIRST, $customer, $createdAt);
    $second = insertAccountNotice(TwoBusinesses::SECOND, $customer, $createdAt);
    $previous = insertAccountNotice(TwoBusinesses::SECOND, $customer, $createdAt, $previousRead);
    $someoneElses = insertAccountNotice(TwoBusinesses::FIRST, TwoBusinesses::CUSTOMER, $createdAt);
    TwoBusinesses::actAs($customer);
    $readAt = '2026-12-07T10:00:00-06:00';
    travelTo(new DateTimeImmutable($readAt));

    postJson(ACCOUNT_NOTICES.'/lectura')->assertNoContent();

    expect(accountNoticeReadAt(TwoBusinesses::FIRST, $first))->toBe($readAt);
    expect(accountNoticeReadAt(TwoBusinesses::SECOND, $second))->toBe($readAt);
    expect(accountNoticeReadAt(TwoBusinesses::SECOND, $previous))->toBe($previousRead);
    expect(accountNoticeReadAt(TwoBusinesses::FIRST, $someoneElses))->toBeNull();
    getJson(ACCOUNT_NOTICES.'?no_leidos=1')->assertOk()->assertJsonPath('meta.total', 0);
});

it('returns 422 with a field error for invalid notice list parameters', function (string $query, string $field) {
    actingAsCustomer();

    getJson(ACCOUNT_NOTICES.'?'.$query)->assertUnprocessable()
        ->assertJsonStructure(['errores' => [$field]]);
})->with([
    'invalid page' => ['pagina=0', 'pagina'],
    'too many notices per page' => ['por_pagina=101', 'por_pagina'],
    'invalid unread filter' => ['no_leidos=2', 'no_leidos'],
]);
