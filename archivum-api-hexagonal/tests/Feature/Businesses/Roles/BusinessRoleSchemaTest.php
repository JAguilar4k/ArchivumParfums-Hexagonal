<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Accounts\Sessions\Domain\ValueObjects\Ability;
use Src\Accounts\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Businesses\Members\Infrastructure\Persistence\Models\MemberModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\RefreshDatabaseAsOwner;

pest()->use(RefreshDatabaseAsOwner::class);

it('keeps the PostgreSQL permission allowlist identical to the domain allowlist', function (): void {
    $check = (string) DB::scalar("select pg_get_constraintdef(oid) from pg_constraint where conname = 'business_roles_abilities_check'");
    preg_match_all("/'([^']+)'::text/", $check, $matches);

    expect($matches[1])->toEqualCanonicalizing(Ability::assignable());
});

it('enforces the permission allowlist and nonempty array in PostgreSQL', function (string $abilities): void {
    $store = StaffedBusiness::create();
    app(BusinessTransaction::class)->scope($store->business->id);

    expect(fn () => DB::transaction(fn () => DB::table('business_roles')->insert([
        'business_id' => $store->business->id, 'name' => 'Inválido', 'abilities' => $abilities,
    ])))->toThrow(QueryException::class, 'business_roles_abilities_check');
})->with(['{}', '{staff:manage}', '{platform:businesses}', '{customer:own}', '{unknown:permission}', '{NULL}']);

it('isolates role rows with forced RLS and forbids assigning a role of another business', function (): void {
    $mine = StaffedBusiness::create();
    $other = StaffedBusiness::create();
    app(BusinessTransaction::class)->scope($other->business->id);
    $foreignRole = DB::table('business_roles')->where('business_id', $other->business->id)->soleValue('id');

    app(BusinessTransaction::class)->scope($mine->business->id);
    $staff = MemberModel::query()->where('user_id', $mine->staff->id)->sole();
    $foreign = DB::table('business_roles')->where('id', $foreignRole);

    expect($foreign->exists())->toBeFalse()
        ->and($foreign->update(['name' => 'Intruso']))->toBe(0)
        ->and($foreign->delete())->toBe(0);
    expect(fn () => DB::transaction(fn () => DB::table('business_roles')->insert([
        'business_id' => $other->business->id, 'name' => 'Intruso', 'abilities' => '{orders:manage}',
    ])))->toThrow(QueryException::class, 'row-level security');
    expect(fn () => DB::transaction(fn () => $staff->update(['business_role_id' => $foreignRole])))
        ->toThrow(QueryException::class, 'members_business_role_id_foreign');
    expect(fn () => DB::transaction(fn () => $staff->update(['business_role_id' => null])))
        ->toThrow(QueryException::class, 'members_business_role_id_check');
    expect(fn () => DB::transaction(fn () => $staff->update(['role' => 'owner', 'business_role_id' => $staff->getOriginal('business_role_id')])))
        ->toThrow(QueryException::class, 'members_business_role_id_check');

    app(BusinessTransaction::class)->scope(null);
    expect(DB::table('business_roles')->count())->toBe(0);
});

it('backfills existing members and reverses the migration without removing staff', function (): void {
    $migration = require database_path('migrations/2026_12_08_000002_create_business_roles_table.php');

    DB::usingConnection('pgsql_admin', function () use ($migration): void {
        DB::beginTransaction();

        try {
            $migration->down();
            $business = (string) Str::uuid7();
            $staff = (string) Str::uuid7();
            $owner = (string) Str::uuid7();
            DB::table('businesses')->insert(['id' => $business, 'name' => 'Tienda de prueba', 'slug' => 'roles-prueba']);
            app(BusinessTransaction::class)->scope($business);

            foreach ([$staff => 'staff', $owner => 'owner'] as $userId => $role) {
                DB::table('users')->insert(['id' => $userId, 'name' => 'Persona de prueba', 'email' => "{$role}@roles.test", 'password' => 'unused']);
                DB::table('members')->insert(['business_id' => $business, 'user_id' => $userId, 'role' => $role, 'is_active' => $role === 'owner']);
            }

            $migration->up();
            app(BusinessTransaction::class)->scope($business);
            $role = DB::table('business_roles')->where('business_id', $business)->sole();

            expect($role->name)->toBe('Colaborador')
                ->and($role->abilities)->toBe('{appointments:view-own,appointments:attendance}')
                ->and(DB::table('members')->where('user_id', $staff)->value('business_role_id'))->toBe($role->id)
                ->and(DB::table('members')->where('user_id', $owner)->value('business_role_id'))->toBeNull();

            $token = UserModel::query()->findOrFail($staff)->createToken('Prueba', ['business:configure']);
            $migration->down();
            expect(DB::table('members')->where('business_id', $business)->orderBy('role')->pluck('role')->all())
                ->toBe(['owner', 'staff'])
                ->and(DB::table('personal_access_tokens')->where('id', $token->accessToken->getKey())->exists())->toBeFalse();
        } finally {
            DB::rollBack();
        }
    });
});
