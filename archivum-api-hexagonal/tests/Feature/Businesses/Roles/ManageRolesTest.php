<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\json;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabaseAsOwner::class);

const ROLES_ENDPOINT = '/api/v1/panel/roles';
const STAFF_ENDPOINT = '/api/v1/panel/personal';
const ROLE_STAFF_PASSWORD = 'clave-larga-de-prueba';

function roleForStaff(StaffedBusiness $store): MemberModel
{
    app(BusinessTransaction::class)->scope($store->business->id);

    return MemberModel::query()->where('user_id', $store->staff->id)->sole();
}

function signInWithBusinessRole(UserModel $user): string
{
    Auth::forgetGuards();

    return (string) postJson('/api/v1/sesiones', [
        'correo' => $user->email,
        'contrasena' => ROLE_STAFF_PASSWORD,
        'dispositivo' => 'Prueba',
        'permisos' => [Ability::StaffManage->value],
    ])->assertCreated()->json('data.token');
}

/**
 * @param  array<string, mixed>  $payload
 * @return TestResponse<Response>
 */
function withBusinessRoleToken(string $token, string $method, string $path, array $payload = []): TestResponse
{
    Auth::forgetGuards();

    return json($method, $path, $payload, ['Authorization' => "Bearer {$token}"]);
}

it('manages editable roles and lists only the permissions owners can assign', function (): void {
    $store = actingAsOwner();
    $other = StaffedBusiness::create();
    $otherRole = roleForStaff($other)->business_role_id;

    getJson(ROLES_ENDPOINT)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nombre', 'Colaborador')
        ->assertJsonMissing(['id' => $otherRole]);

    $response = getJson('/api/v1/panel/permisos')->assertOk()->assertJsonCount(count(Ability::assignable()), 'data');
    expect(array_column($response->json('data'), 'clave'))->toBe(Ability::assignable())
        ->and($response->json('data.0.descripcion'))->toBe('Configura la tienda, sus horarios y servicios.');

    $created = postJson(ROLES_ENDPOINT, [
        'nombre' => 'Caja',
        'permisos' => ['orders:manage'],
        'tienda_id' => $other->business->id,
    ])->assertCreated()->assertJsonPath('data.nombre', 'Caja')->assertJsonPath('data.permisos', ['orders:manage']);
    $id = $created->json('data.id');

    expect(Str::isUuid($id, 7))->toBeTrue();
    $created->assertHeader('Location', route('businesses.roles.show', ['rol' => $id]));
    getJson(ROLES_ENDPOINT.'/'.$id)->assertOk()->assertJsonPath('data.id', $id);
    patchJson(ROLES_ENDPOINT.'/'.$id, ['nombre' => 'Pedidos'])->assertOk()
        ->assertJsonPath('data.nombre', 'Pedidos')->assertJsonPath('data.permisos', ['orders:manage']);

    app(BusinessTransaction::class)->scope($store->business->id);
    expect(DB::table('business_roles')->where('id', $id)->value('name'))->toBe('Pedidos');

    postJson(ROLES_ENDPOINT, ['nombre' => 'PEDIDOS', 'permisos' => ['reports:view']])
        ->assertConflict()->assertJsonPath('detail', 'Ya existe un rol con ese nombre en tu tienda.');
    deleteJson(ROLES_ENDPOINT.'/'.$id)->assertNoContent();
    getJson(ROLES_ENDPOINT.'/'.$id)->assertNotFound();
});

it('rejects restricted and unknown permissions on create and edit', function (string $ability): void {
    $store = actingAsOwner();
    $role = roleForStaff($store)->business_role_id;

    foreach ([
        ['POST', ROLES_ENDPOINT, ['nombre' => 'Otro', 'permisos' => [$ability]]],
        ['PATCH', ROLES_ENDPOINT.'/'.$role, ['permisos' => [$ability]]],
    ] as [$method, $path, $payload]) {
        json($method, $path, $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['permisos.0' => 'Elige un permiso que puedas asignar al rol.'], 'errores');
    }
})->with(['staff:manage', 'platform:businesses', 'customer:own', 'unknown:permission']);

it('keeps custom roles of other stores out of management and assignments', function (): void {
    $store = actingAsOwner();
    $otherRole = roleForStaff(StaffedBusiness::create())->business_role_id;
    $staff = roleForStaff($store);

    getJson(ROLES_ENDPOINT.'/'.$otherRole)->assertNotFound();
    patchJson(ROLES_ENDPOINT.'/'.$otherRole, ['nombre' => 'Intruso'])->assertNotFound();
    deleteJson(ROLES_ENDPOINT.'/'.$otherRole)->assertNotFound();

    postJson(STAFF_ENDPOINT, [
        'nombre' => 'Andrea',
        'correo' => 'andrea@roles.test',
        'contrasena' => ROLE_STAFF_PASSWORD,
        'rol' => $otherRole,
    ])->assertNotFound();
    patchJson(STAFF_ENDPOINT.'/'.$staff->id, ['rol' => $otherRole])->assertNotFound();

    expect(UserModel::query()->where('email', 'andrea@roles.test')->exists())->toBeFalse();
    expect(roleForStaff($store)->business_role_id)->toBe($staff->business_role_id);
});

it('forbids every role and staff management route to collaborators, even with business configuration', function (bool $configure): void {
    $store = StaffedBusiness::create();
    $staff = roleForStaff($store);
    $roleId = $staff->business_role_id;
    $store->staff->forceFill(['password' => bcrypt(ROLE_STAFF_PASSWORD)])->save();

    if ($configure) {
        actingAsOwner($store);
        patchJson(ROLES_ENDPOINT.'/'.$roleId, ['permisos' => ['business:configure']])->assertOk();
    }

    $token = signInWithBusinessRole($store->staff);

    if ($configure) {
        withBusinessRoleToken($token, 'GET', '/api/v1/panel/tienda')->assertOk();
        withBusinessRoleToken($token, 'GET', '/api/v1/panel/citas?fecha=2026-12-08')->assertForbidden();
    }

    foreach ([
        ['GET', ROLES_ENDPOINT], ['POST', ROLES_ENDPOINT],
        ['GET', ROLES_ENDPOINT.'/'.$roleId], ['PATCH', ROLES_ENDPOINT.'/'.$roleId], ['DELETE', ROLES_ENDPOINT.'/'.$roleId],
        ['GET', '/api/v1/panel/permisos'], ['GET', STAFF_ENDPOINT], ['POST', STAFF_ENDPOINT],
        ['GET', STAFF_ENDPOINT.'/'.$staff->id], ['PATCH', STAFF_ENDPOINT.'/'.$staff->id],
        ['GET', '/api/v1/cuenta/avisos'], ['GET', '/api/v1/plataforma/tiendas'],
    ] as [$method, $path]) {
        withBusinessRoleToken($token, $method, $path)->assertForbidden();
    }

    Sanctum::actingAs($store->staff, [Ability::StaffManage->value]);
    getJson(ROLES_ENDPOINT)->assertForbidden();
})->with(['default collaborator' => [false], 'custom role with business configuration' => [true]]);

it('revokes assigned sessions on permission and assignment changes and reports the new token permissions', function (): void {
    $store = actingAsOwner();
    $staff = roleForStaff($store);
    $roleId = $staff->business_role_id;
    $store->staff->forceFill(['password' => bcrypt(ROLE_STAFF_PASSWORD)])->save();

    deleteJson(ROLES_ENDPOINT.'/'.$roleId)->assertConflict()
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/conflicto');

    $oldToken = signInWithBusinessRole($store->staff);
    actingAsOwner($store);
    patchJson(ROLES_ENDPOINT.'/'.$roleId, ['nombre' => 'Asesor de agenda', 'permisos' => ['appointments:view-all']])->assertOk();
    withBusinessRoleToken($oldToken, 'GET', '/api/v1/cuenta')->assertUnauthorized();
    withBusinessRoleToken($oldToken, 'POST', '/api/v1/sesiones/actual/renovacion')->assertUnauthorized();

    $newToken = signInWithBusinessRole($store->staff);
    $renewed = withBusinessRoleToken($newToken, 'POST', '/api/v1/sesiones/actual/renovacion')->assertCreated()->json('data.token');
    withBusinessRoleToken($renewed, 'GET', '/api/v1/cuenta')->assertOk()
        ->assertJsonPath('data.rol', 'colaborador')
        ->assertJsonPath('data.rol_nombre', 'Asesor de agenda')
        ->assertJsonPath('data.permisos', ['appointments:view-all']);
    withBusinessRoleToken($renewed, 'GET', '/api/v1/panel/citas?fecha=2026-12-08')->assertOk();

    actingAsOwner($store);
    $otherRole = postJson(ROLES_ENDPOINT, ['nombre' => 'Catálogo', 'permisos' => ['catalog:manage']])->assertCreated()->json('data.id');
    patchJson(STAFF_ENDPOINT.'/'.$staff->id, ['rol' => $otherRole])->assertOk()->assertJsonPath('data.rol_id', $otherRole);
    deleteJson(ROLES_ENDPOINT.'/'.$roleId)->assertNoContent();
    withBusinessRoleToken($renewed, 'GET', '/api/v1/cuenta')->assertUnauthorized();
});

it('keeps the role required and accepts the legacy collaborator selection until the default role is renamed', function (): void {
    $store = actingAsOwner();
    $roleId = roleForStaff($store)->business_role_id;
    $payload = ['nombre' => 'Andrea', 'correo' => 'andrea@roles.test', 'contrasena' => ROLE_STAFF_PASSWORD];

    postJson(STAFF_ENDPOINT, $payload)->assertUnprocessable()->assertJsonValidationErrors('rol', 'errores');
    postJson(STAFF_ENDPOINT, [...$payload, 'correo' => 'otra@roles.test', 'rol' => 'colaborador'])
        ->assertCreated()->assertJsonPath('data.rol_id', $roleId);

    patchJson(ROLES_ENDPOINT.'/'.$roleId, ['nombre' => 'Otro nombre'])->assertOk();
    postJson(STAFF_ENDPOINT, [...$payload, 'rol' => 'colaborador'])
        ->assertUnprocessable()->assertJsonPath('detail', 'Tu tienda ya no tiene un rol llamado Colaborador. Elige un rol de tu tienda.');

    postJson(STAFF_ENDPOINT, [...$payload, 'correo' => 'id@roles.test', 'rol' => $roleId])
        ->assertCreated()->assertJsonPath('data.rol_nombre', 'Otro nombre');

    postJson(STAFF_ENDPOINT, [...$payload, 'correo' => 'plataforma@roles.test', 'rol' => 'administrador_plataforma'])
        ->assertUnprocessable()->assertJsonValidationErrors('rol', 'errores');
});

it('answers 422 for the legacy selection after the owner deletes the default role', function (): void {
    $store = StaffedBusiness::create();
    $staff = roleForStaff($store);
    actingAsOwner($store);

    patchJson(STAFF_ENDPOINT.'/'.$staff->id, ['rol' => 'dueno'])->assertOk()
        ->assertJsonPath('data.rol', 'dueno')->assertJsonPath('data.rol_id', null);
    deleteJson(ROLES_ENDPOINT.'/'.$staff->business_role_id)->assertNoContent();

    postJson(STAFF_ENDPOINT, [
        'nombre' => 'Andrea', 'correo' => 'andrea@roles.test', 'contrasena' => ROLE_STAFF_PASSWORD, 'rol' => 'colaborador',
    ])->assertUnprocessable()
        ->assertJsonPath('detail', 'Tu tienda ya no tiene un rol llamado Colaborador. Elige un rol de tu tienda.');
    expect(UserModel::query()->where('email', 'andrea@roles.test')->exists())->toBeFalse();
});

it('requires a fresh sign-in before an old owner token can manage staff', function (): void {
    $store = StaffedBusiness::create();
    $store->owner->forceFill(['password' => bcrypt(ROLE_STAFF_PASSWORD)])->save();
    $legacy = array_values(array_diff(Ability::namesGrantedTo(AccountRole::Owner), [Ability::StaffManage->value]));
    $token = $store->owner->createToken('Sesión anterior', $legacy)->plainTextToken;

    withBusinessRoleToken($token, 'GET', STAFF_ENDPOINT)->assertForbidden();
    withBusinessRoleToken($token, 'GET', '/api/v1/cuenta')->assertOk()->assertJsonPath('data.permisos', $legacy);
    $renewed = withBusinessRoleToken($token, 'POST', '/api/v1/sesiones/actual/renovacion')->assertCreated()->json('data.token');
    withBusinessRoleToken($renewed, 'GET', ROLES_ENDPOINT)->assertForbidden();

    withBusinessRoleToken(signInWithBusinessRole($store->owner), 'GET', STAFF_ENDPOINT)->assertOk();
});
