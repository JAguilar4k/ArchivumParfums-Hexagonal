<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Src\Purchasing\Suppliers\Infrastructure\Persistence\Models\SupplierModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabaseAsOwner::class);

const SUPPLIERS_PATH = '/api/v1/panel/proveedores';

it('registers a supplier with the contact details, explicit lead time and a location', function () {
    actingAsOwner();
    $fields = [
        'nombre' => 'Aromas de Muestra',
        'contacto' => 'Andrea Ejemplo',
        'telefono' => '+1 202-555-0146',
        'correo' => 'andrea@proveedores.test',
        'dias_de_entrega' => 0,
        'notas' => 'Pedidos los lunes',
    ];

    $response = postJson(SUPPLIERS_PATH, $fields)->assertCreated()->assertJsonFragment($fields)->assertJsonPath('data.activo', true);
    $id = $response->json('data.id');
    $response->assertHeader('Location', url(SUPPLIERS_PATH.'/'.$id));

    getJson(SUPPLIERS_PATH.'/'.$id)->assertOk()->assertJsonPath('data.id', $id)->assertJsonFragment($fields);
});

it('takes the default lead time and the business of the authenticated session', function () {
    $other = StaffedBusiness::create();
    $owner = actingAsOwner();
    $response = postJson(SUPPLIERS_PATH, ['nombre' => 'Aromas de Muestra', 'business_id' => $other->business->id, 'tienda_id' => $other->business->id])
        ->assertCreated()
        ->assertJsonPath('data.dias_de_entrega', 21)
        ->assertJsonPath('data.contacto', null)
        ->assertJsonMissingPath('data.business_id');

    app(BusinessTransaction::class)->scope($owner->business->id);
    expect(DB::table('suppliers')->where('id', $response->json('data.id'))->value('business_id'))->toBe($owner->business->id);
});

it('edits supplier details, clears optional fields and preserves costs when deactivating', function () {
    $business = actingAsOwner();
    $supplier = SupplierModel::factory()->create([
        'business_id' => $business->business->id, 'name' => 'Proveedor inicial',
        'contact_name' => 'Contacto anterior', 'email' => 'anterior@proveedores.test',
        'notes' => 'Pedidos los lunes',
    ]);
    $perfume = StoredPerfumes::create($business->business->id, variants: [[100, 15000, 15000]]);
    app(BusinessTransaction::class)->scope($business->business->id);
    $variantId = $perfume->variants[0]->id->value;
    DB::table('supplier_prices')->insert([
        'business_id' => $business->business->id, 'supplier_id' => $supplier->id,
        'perfume_variant_id' => $variantId, 'cost' => 10000,
    ]);

    $uri = SUPPLIERS_PATH.'/'.$supplier->id;
    patchJson($uri, [
        'nombre' => 'Aromas de Muestra', 'contacto' => null, 'correo' => 'pedidos@proveedores.test',
        'telefono' => '+1 202-555-0146', 'dias_de_entrega' => 12, 'activo' => false,
    ])->assertOk()
        ->assertJsonPath('data.nombre', 'Aromas de Muestra')
        ->assertJsonPath('data.contacto', null)
        ->assertJsonPath('data.correo', 'pedidos@proveedores.test')
        ->assertJsonPath('data.telefono', '+1 202-555-0146')
        ->assertJsonPath('data.dias_de_entrega', 12)
        ->assertJsonPath('data.notas', 'Pedidos los lunes')
        ->assertJsonPath('data.activo', false);

    getJson($uri)->assertOk()->assertJsonPath('data.activo', false);
    app(BusinessTransaction::class)->scope($business->business->id);
    expect(DB::table('supplier_prices')->where('supplier_id', $supplier->id)->value('cost'))->toBe(10000);

    patchJson($uri, ['notas' => null, 'activo' => true])->assertOk()->assertJsonPath('data.notas', null)->assertJsonPath('data.activo', true);
});

it('lists only suppliers of the session, active and inactive, in pages ordered by name', function () {
    $other = StaffedBusiness::create();
    SupplierModel::factory()->create(['business_id' => $other->business->id, 'name' => 'A de otra tienda']);
    $business = actingAsOwner();
    SupplierModel::factory()->create(['business_id' => $business->business->id, 'name' => 'Z proveedor inactivo', 'is_active' => false]);
    SupplierModel::factory()->create(['business_id' => $business->business->id, 'name' => 'B proveedor activo']);

    getJson(SUPPLIERS_PATH.'?por_pagina=1')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nombre', 'B proveedor activo')
        ->assertJsonPath('data.0.activo', true)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 1);
    getJson(SUPPLIERS_PATH.'?por_pagina=1&pagina=2')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nombre', 'Z proveedor inactivo')
        ->assertJsonPath('data.0.activo', false);
});

it('rejects invalid supplier data by field on create and edit', function (string $field, mixed $value) {
    $business = actingAsOwner();
    $supplier = SupplierModel::factory()->create(['business_id' => $business->business->id]);

    postJson(SUPPLIERS_PATH, ['nombre' => 'Proveedor', $field => $value])->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/datos-invalidos')
        ->assertJsonStructure(['errores' => [$field]]);

    patchJson(SUPPLIERS_PATH.'/'.$supplier->id, [$field => $value])->assertUnprocessable()
        ->assertJsonStructure(['errores' => [$field]]);
})->with([
    'blank name' => ['nombre', ' '],
    'name too long' => ['nombre', str_repeat('a', 151)],
    'contact must be text' => ['contacto', []],
    'contact too long' => ['contacto', str_repeat('a', 151)],
    'phone must be text' => ['telefono', 5550146],
    'phone too long' => ['telefono', str_repeat('1', 33)],
    'invalid email' => ['correo', 'correo-invalido'],
    'negative lead time' => ['dias_de_entrega', -1],
    'fractional lead time' => ['dias_de_entrega', 1.5],
    'null lead time' => ['dias_de_entrega', null],
    'lead time out of range' => ['dias_de_entrega', 2147483648],
    'notes must be text' => ['notas', []],
]);

it('rejects a missing name, an invalid activation and invalid pagination by field', function () {
    $business = actingAsOwner();
    $supplier = SupplierModel::factory()->create(['business_id' => $business->business->id]);

    postJson(SUPPLIERS_PATH, [])->assertUnprocessable()->assertJsonStructure(['errores' => ['nombre']]);
    patchJson(SUPPLIERS_PATH.'/'.$supplier->id, ['activo' => 'no'])->assertUnprocessable()->assertJsonStructure(['errores' => ['activo']]);
    getJson(SUPPLIERS_PATH.'?pagina=0&por_pagina=101')->assertUnprocessable()->assertJsonStructure(['errores' => ['pagina', 'por_pagina']]);
});

it('rejects duplicate names on create and edit within a store and allows the name in another store', function () {
    $other = StaffedBusiness::create();
    $business = actingAsOwner();
    $supplier = SupplierModel::factory()->create(['business_id' => $business->business->id, 'name' => 'Aromas de Muestra']);
    $second = SupplierModel::factory()->create(['business_id' => $business->business->id, 'name' => 'Otro proveedor']);

    postJson(SUPPLIERS_PATH, ['nombre' => '  Aromas de Muestra  '])->assertUnprocessable()
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/datos-invalidos')
        ->assertJsonStructure(['errores' => ['nombre']]);
    patchJson(SUPPLIERS_PATH.'/'.$second->id, ['nombre' => $supplier->name])->assertUnprocessable()
        ->assertJsonStructure(['errores' => ['nombre']]);
    getJson(SUPPLIERS_PATH.'/'.$second->id)->assertOk()->assertJsonPath('data.nombre', 'Otro proveedor');
    patchJson(SUPPLIERS_PATH.'/'.$supplier->id, ['nombre' => $supplier->name])->assertOk();

    actingAsOwner($other);
    postJson(SUPPLIERS_PATH, ['nombre' => $supplier->name])->assertCreated();
});

it('hides another store supplier from reads and edits', function () {
    $other = StaffedBusiness::create();
    $supplier = SupplierModel::factory()->create(['business_id' => $other->business->id, 'name' => 'Proveedor ajeno']);
    actingAsOwner();
    $path = SUPPLIERS_PATH.'/'.$supplier->id;

    getJson($path)->assertNotFound()->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/no-encontrado');
    patchJson($path, ['activo' => false])->assertNotFound();

    actingAsOwner($other);
    getJson($path)->assertOk()->assertJsonPath('data.activo', true);
});
