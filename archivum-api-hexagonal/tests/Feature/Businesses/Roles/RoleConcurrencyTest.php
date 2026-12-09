<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Src\Accounts\Sessions\Application\DTOs\StartSessionCommand;
use Src\Accounts\Sessions\Application\UseCases\StartSession;
use Src\Businesses\Members\Application\DTOs\UpdateMemberCommand;
use Src\Businesses\Members\Application\UseCases\UpdateMember;
use Src\Businesses\Members\Domain\ValueObjects\MemberRole;
use Src\Businesses\Roles\Application\DTOs\RoleFields;
use Src\Businesses\Roles\Application\UseCases\DeleteRole;
use Src\Businesses\Roles\Application\UseCases\EditRole;
use Src\Businesses\Roles\Domain\Exceptions\BusinessRoleConflictException;
use Src\Businesses\Roles\Domain\Exceptions\BusinessRoleNotFoundException;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Catalog\FixedBusinessContext;
use Tests\Support\RefreshDatabaseAsOwner;

pest()->use(RefreshDatabaseAsOwner::class);

const CONCURRENT_ROLE_EMAIL = 'concurrente@roles.test';
const CONCURRENT_ROLE_PASSWORD = 'clave-larga-de-prueba';

/**
 * Commit the fixture before either process starts.
 *
 * @return array{string, string, string, string}
 */
function committedRoleFixture(): array
{
    $admin = DB::connection('pgsql_admin');

    return $admin->transaction(function () use ($admin): array {
        $business = (string) Str::uuid7();
        $user = (string) Str::uuid7();
        $member = (string) Str::uuid7();
        $target = (string) Str::uuid7();
        $admin->table('businesses')->insert(['id' => $business, 'name' => 'Tienda concurrente', 'slug' => 'roles-concurrentes']);
        $admin->statement("select set_config('app.business_id', ?, true)", [$business]);
        $default = $admin->table('business_roles')->where('business_id', $business)->soleValue('id');
        $admin->table('business_roles')->insert([
            'id' => $target, 'business_id' => $business, 'name' => 'Caja', 'abilities' => '{orders:manage}',
        ]);
        $admin->table('users')->insert([
            'id' => $user, 'name' => 'Colaborador', 'email' => CONCURRENT_ROLE_EMAIL, 'password' => bcrypt(CONCURRENT_ROLE_PASSWORD),
        ]);
        $admin->table('members')->insert([
            'id' => $member, 'business_id' => $business, 'user_id' => $user, 'role' => 'staff', 'business_role_id' => $default,
        ]);

        return [$business, $member, $default, $target];
    });
}

it('cannot leave a stale token after sign-in competes with a permission change', function (): void {
    [$business, , $role] = committedRoleFixture();
    $email = CONCURRENT_ROLE_EMAIL;
    $password = CONCURRENT_ROLE_PASSWORD;

    [$token, $edit] = inParallel(
        ['businesses', 'users', 'personal_access_tokens'],
        static function () use ($email, $password): string {
            return app(StartSession::class)->execute(new StartSessionCommand($email, $password, 'Prueba'))->plainTextToken;
        },
        static function () use ($business, $role): string {
            app()->instance(BusinessContext::class, new FixedBusinessContext(new BusinessId($business)));
            app(BusinessTransaction::class)->run($business, fn () => app(EditRole::class)->execute($role, new RoleFields(null, ['catalog:manage'])));

            return 'edited';
        },
    );

    $persisted = PersonalAccessToken::findToken($token);
    expect($edit)->toBe('edited')
        ->and($persisted === null || $persisted->abilities === ['catalog:manage'])->toBeTrue();
});

it('lets the foreign key settle a deletion competing with an assignment', function (): void {
    [$business, $member, , $role] = committedRoleFixture();

    $outcomes = inParallel(
        ['businesses', 'users'],
        static function () use ($business, $member, $role): string {
            try {
                app(BusinessTransaction::class)->run($business, fn () => app(UpdateMember::class)->execute(
                    new UpdateMemberCommand($business, $member, null, MemberRole::Staff, null, null, $role),
                ));

                return 'assigned';
            } catch (BusinessRoleNotFoundException) {
                return 'missing';
            }
        },
        static function () use ($business, $role): string {
            app()->instance(BusinessContext::class, new FixedBusinessContext(new BusinessId($business)));

            try {
                app(BusinessTransaction::class)->run($business, fn () => app(DeleteRole::class)->execute($role));

                return 'deleted';
            } catch (BusinessRoleConflictException) {
                return 'occupied';
            }
        },
    );

    expect($outcomes)->toBeIn([['assigned', 'occupied'], ['missing', 'deleted']]);
});
