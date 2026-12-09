<?php

declare(strict_types=1);

use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Sessions\Domain\ValueObjects\AccountRole;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Businesses\Profile\Infrastructure\Persistence\Models\BusinessModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Accounts\DemoAccounts;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;

pest()->use(RefreshDatabaseAsOwner::class);

beforeEach(function () {
    DemoAccounts::seed();
});

it('describes each person of the staff with the role and the business', function (string $email, string $name, string $role) {
    $business = BusinessModel::query()->where('slug', 'archivumparfums')->sole();
    app(BusinessTransaction::class)->scope($business->id);
    $member = MemberModel::query()->where('user_id', UserModel::query()->where('email', $email)->sole()->id)->sole();

    getJson('/api/v1/cuenta', DemoAccounts::signIn($email))
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => UserModel::query()->where('email', $email)->sole()->id,
            'nombre' => $name,
            'correo' => $email,
            'rol' => $role,
            'tienda' => ['id' => $business->id, 'nombre' => 'ArchivumParfums', 'slug' => 'archivumparfums'],
            'persona_id' => $member->id,
            'rol_nombre' => $role === 'dueno' ? 'Dueño' : 'Colaborador',
            'permisos' => $role === 'dueno' ? Ability::namesGrantedTo(AccountRole::Owner) : defaultStaffAbilities(),
        ]]);
})->with([
    'owner' => ['duena@archivumparfums.test', 'Valeria Solano Ruiz', 'dueno'],
    'co-owner' => ['coduena@archivumparfums.test', 'Daniela Mora Vargas', 'dueno'],
    'advisor' => ['asesor@archivumparfums.test', 'Andrés Quesada Rojas', 'colaborador'],
]);

it('gives the owner of the second business that business', function () {
    getJson('/api/v1/cuenta', DemoAccounts::signIn('dueno@esenciasdelnorte.test'))
        ->assertOk()
        ->assertJsonPath('data.rol', 'dueno')
        ->assertJsonPath('data.tienda.slug', 'esencias-del-norte');
});

it('describes a customer without a business', function () {
    getJson('/api/v1/cuenta', DemoAccounts::signIn('sofia@clientes.test'))
        ->assertOk()
        ->assertJsonPath('data.rol', 'cliente')
        ->assertJsonPath('data.tienda', null);
});

it('describes the administrator of the platform without a business', function () {
    DemoAccounts::seedPlatformAdmin();

    getJson('/api/v1/cuenta', DemoAccounts::signIn(DemoAccounts::PLATFORM_ADMIN))
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => UserModel::query()->where('email', DemoAccounts::PLATFORM_ADMIN)->sole()->id,
            'nombre' => 'Administración de la plataforma',
            'correo' => DemoAccounts::PLATFORM_ADMIN,
            'rol' => 'administrador_plataforma',
            'tienda' => null,
            'persona_id' => null,
            'rol_nombre' => 'Administrador de plataforma',
            'permisos' => ['platform:businesses'],
        ]]);
});

it('never shows the password, its hash or the tokens', function () {
    $headers = DemoAccounts::signIn('mariana@clientes.test');
    DemoAccounts::signIn('mariana@clientes.test');

    $body = getJson('/api/v1/cuenta', $headers)->assertOk()->content();
    $user = UserModel::query()->where('email', 'mariana@clientes.test')->sole();

    expect($body)->not->toContain($user->password)
        ->and($body)->not->toContain('contrasena')
        ->and($body)->not->toContain('token');
    foreach ($user->tokens()->pluck('token') as $hash) {
        expect($body)->not->toContain($hash);
    }
});

it('answers 401 in RFC 9457 format without a token or with an invalid one', function (array $headers) {
    getJson('/api/v1/cuenta', $headers)
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 401)
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/no-autenticado');
})->with([
    'no token' => [[]],
    'invalid token' => [['Authorization' => 'Bearer 999|no-es-un-token']],
    'malformed token' => [['Authorization' => 'Bearer basura']],
]);
