<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Assistant\Mcp\Infrastructure\ArchivumServer;
use Src\Catalog\Perfumes\Infrastructure\Persistence\Models\PerfumeModel;
use Src\Catalog\Showcase\Infrastructure\Mcp\SearchPerfumesTool;
use Src\Scheduling\Appointments\Infrastructure\Mcp\AppointmentsOfTheDayTool;
use Src\Scheduling\Availability\Infrastructure\Mcp\CheckAvailabilityTool;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Assistant\McpClient;
use Tests\Support\Catalog\FixedBusinessContext;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Scheduling\WaitlistStore;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

/** Run the tools outside their route, as the test helpers of laravel/mcp do, for one store. */
function assistOf(WaitlistStore $store): void
{
    app()->instance(BusinessContext::class, new FixedBusinessContext(new BusinessId($store->business->id)));
    app(BusinessTransaction::class)->scope($store->business->id);
}

it('publishes three tools that announce they only read', function () {
    $store = WaitlistStore::create();
    $tools = McpClient::send(McpClient::token($store->business->slug))->assertOk()->json('result.tools');

    expect(array_column((array) $tools, 'name'))->toBe(['consultar_disponibilidad', 'citas_del_dia', 'buscar_perfumes']);
    foreach ((array) $tools as $tool) {
        expect(data_get($tool, 'annotations.readOnlyHint'))->toBeTrue()
            ->and(data_get($tool, 'title'))->not->toStartWith('assistant.')
            ->and(data_get($tool, 'description'))->not->toStartWith('assistant.');
    }
});

it('answers the same slots as the public availability, by the id or the name of the service', function () {
    $store = WaitlistStore::create();
    app(BusinessTransaction::class)->scope($store->business->id);
    $store->openMorning();
    $date = $store->day->format('Y-m-d');
    $token = McpClient::token($store->business->slug);
    $public = getJson("/api/v1/tiendas/{$store->business->slug}/disponibilidad?servicio={$store->service->id}&fecha={$date}")->assertOk()->json('data');

    expect($public)->not->toBe([]);
    foreach ([$store->service->id, $store->service->name, ' '.mb_strtoupper($store->service->name).' '] as $service) {
        expect(data_get(McpClient::call($token, 'consultar_disponibilidad', ['servicio' => $service, 'fecha' => $date]), 'structuredContent.franjas'))->toBe($public);
    }
    expect(data_get(McpClient::call($token, 'consultar_disponibilidad', ['servicio' => $store->service->id, 'fecha' => $date, 'persona' => $store->member->id]), 'structuredContent.franjas'))->toBe($public);
});

it('refuses arguments of the availability with a message in Spanish', function (array $arguments, string $message) {
    $store = WaitlistStore::create();
    assistOf($store);

    ArchivumServer::tool(CheckAvailabilityTool::class, ['servicio' => $store->service->id, 'fecha' => $store->day->format('Y-m-d'), ...$arguments])
        ->assertHasErrors([str_replace(':service', $store->service->name, $message)]);
})->with([
    'no service' => [['servicio' => null], 'El campo servicio es obligatorio.'],
    'another type' => [['servicio' => ['a']], 'servicio'],
    'an unknown service' => [['servicio' => 'Masaje'], 'Ese servicio no se puede reservar en esta tienda. Servicios disponibles: :service.'],
    'a date in another format' => [['fecha' => '24/12/2026'], 'fecha'],
    'a person of another store' => [['persona' => (string) Str::uuid7()], 'Esa persona no atiende citas en esta tienda.'],
]);

it('lists the appointments of the day without any datum of the customer', function () {
    $store = WaitlistStore::create();
    assistOf($store);
    $account = UserModel::factory()->create(['name' => 'Mariana Rojas', 'email' => 'mariana@clientes.test']);
    $customer = $store->customer($account);
    $customer->update(['phone' => '+50688887777']);
    $start = $store->day->setTime(10, 0);
    $appointment = $store->appointment($customer->id, [
        'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'), 'status' => 'confirmed',
    ]);
    $perfume = PerfumeModel::factory()->create(['business_id' => $store->business->id, 'brand' => 'Lattafa', 'name' => 'Asad']);
    DB::table('appointment_perfumes')->insert([
        'id' => (string) Str::uuid7(), 'business_id' => $store->business->id, 'appointment_id' => $appointment->id, 'perfume_id' => $perfume->id,
    ]);

    ArchivumServer::tool(AppointmentsOfTheDayTool::class, ['fecha' => $store->day->format('Y-m-d')])
        ->assertOk()
        ->assertExactStructuredContent(['citas' => [[
            'inicia_en' => $start->format(DATE_ATOM),
            'termina_en' => $start->modify('+45 minutes')->format(DATE_ATOM),
            'servicio' => $store->service->name,
            'persona' => $store->personName(),
            'estado' => 'confirmada',
            'perfumes' => ['Lattafa Asad'],
        ]]])
        ->assertDontSee(['Mariana', 'mariana@clientes.test', '88887777', $customer->id]);

    // Without a date it reads today, which has none.
    ArchivumServer::tool(AppointmentsOfTheDayTool::class)->assertOk()->assertExactStructuredContent(['citas' => []]);
    ArchivumServer::tool(AppointmentsOfTheDayTool::class, ['fecha' => 'mañana'])->assertHasErrors(['fecha']);
});

it('searches the showcase with its filters and only finds what is on sale', function () {
    $store = WaitlistStore::create();
    $business = $store->business->id;
    StoredPerfumes::create($business, 'Tom Ford', 'Oud Wood', variants: [[50, 90000, 90000]]);
    StoredPerfumes::create($business, 'Dior', 'Sauvage', variants: [[100, 60000, 60000]]);
    $retired = StoredPerfumes::create($business, 'Byredo', 'Gypsy Water', variants: [[100, 50000, 50000]]);
    assistOf($store);
    DB::table('perfumes')->where('id', $retired->id->value)->update(['is_active' => false]);

    ArchivumServer::tool(SearchPerfumesTool::class, ['orden' => 'precio_asc'])
        ->assertOk()
        ->assertStructuredContentPath('total', 2)
        ->assertStructuredContentPath('perfumes.0.nombre', 'Sauvage')
        ->assertStructuredContentPath('perfumes.0.presentaciones.0.precio_venta', 60000)
        ->assertDontSee('Gypsy Water');
    ArchivumServer::tool(SearchPerfumesTool::class, ['precio_minimo' => 70000, 'con_decants' => false])
        ->assertOk()->assertStructuredContentPath('total', 1)->assertSee('Oud Wood');
    ArchivumServer::tool(SearchPerfumesTool::class, ['momento' => 'madrugada'])
        ->assertHasErrors([__('catalog.time_of_day_invalid')]);
    ArchivumServer::tool(SearchPerfumesTool::class, ['precio_minimo' => 5, 'precio_maximo' => 1])
        ->assertHasErrors([__('catalog.showcase_price_range_invalid')]);
});

it('never answers appointments, services nor perfumes of another store', function () {
    $mine = WaitlistStore::create();
    $theirs = WaitlistStore::create();
    $date = $theirs->day->format('Y-m-d');
    app(BusinessTransaction::class)->scope($theirs->business->id);
    $start = $theirs->day->setTime(10, 0);
    $theirs->appointment($theirs->customer(UserModel::factory()->create())->id, [
        'starts_at' => $start, 'ends_at' => $start->modify('+45 minutes'), 'blocked_until' => $start->modify('+1 hour'), 'status' => 'confirmed',
    ]);
    StoredPerfumes::create($theirs->business->id, 'Byredo', 'Gypsy Water', variants: [[100, 50000, 50000]]);
    $arguments = ['tienda' => $theirs->business->slug, 'business_id' => $theirs->business->id];

    foreach ([[$theirs, 1], [$mine, 0]] as [$store, $rows]) {
        $token = McpClient::token($store->business->slug);

        expect(data_get(McpClient::call($token, 'citas_del_dia', ['fecha' => $date, ...$arguments]), 'structuredContent.citas'))->toHaveCount($rows)
            ->and(data_get(McpClient::call($token, 'buscar_perfumes', $arguments), 'structuredContent.total'))->toBe($rows)
            ->and(data_get(McpClient::call($token, 'consultar_disponibilidad', ['servicio' => $theirs->service->id, 'fecha' => $date, ...$arguments]), 'isError'))->toBe($rows === 0);
    }
});
