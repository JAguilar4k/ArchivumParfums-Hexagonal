<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Broadcast;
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

use function Pest\Laravel\postJson;

pest()->use(RefreshDatabaseAsOwner::class);

beforeEach(function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'clave-publica',
        'broadcasting.connections.reverb.secret' => 'secreto-de-prueba',
        'broadcasting.connections.reverb.app_id' => 'aplicacion-de-prueba',
    ]);
});

/**
 * Ask for a private channel as an account with the abilities of its role.
 *
 * @return TestResponse<Response>
 */
function askForChannel(string $channel, ?UserModel $user = null, AccountRole $role = AccountRole::Owner): TestResponse
{
    if ($user !== null) {
        Sanctum::actingAs($user, Ability::namesGrantedTo($role, defaultStaffAbilities()));
    }

    return postJson('/api/v1/panel/canales/autorizacion', ['socket_id' => '1234.5678', 'channel_name' => "private-{$channel}"]);
}

/** The person of the staff behind an account. */
function memberOfStaff(StaffedBusiness $store, UserModel $user): string
{
    app(BusinessTransaction::class)->scope($store->business->id);

    return MemberModel::query()->where('user_id', $user->id)->sole()->id;
}

/** @param TestResponse<Response> $response */
function expectChannelNotFound(TestResponse $response): void
{
    $response->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/no-encontrado');
}

it('R47: lets an owner into the channel of the store with the signature of Reverb', function (): void {
    $store = StaffedBusiness::create();
    $channel = "business.{$store->business->id}.agenda";

    askForChannel($channel, $store->owner)->assertOk()->assertExactJson([
        'auth' => 'clave-publica:'.hash_hmac('sha256', "1234.5678:private-{$channel}", 'secreto-de-prueba'),
    ]);
});

it('R47: lets each person of the staff into the channel with their own appointments', function (): void {
    $store = StaffedBusiness::create();

    askForChannel('member.'.memberOfStaff($store, $store->staff).'.agenda', $store->staff, AccountRole::Staff)->assertOk();
    askForChannel('member.'.memberOfStaff($store, $store->owner).'.agenda', $store->owner)->assertOk();
});

it('R47: forbids the channel of the store to a collaborator and every channel to a customer', function (): void {
    $store = StaffedBusiness::create();
    $channel = "business.{$store->business->id}.agenda";

    foreach ([[$store->staff, AccountRole::Staff], [$store->customer, AccountRole::Customer]] as [$user, $role]) {
        askForChannel($channel, $user, $role)
            ->assertForbidden()
            ->assertHeader('Content-Type', 'application/problem+json');
    }
});

it('R47: grants private channel access with the agenda permission of a custom role', function (): void {
    $store = StaffedBusiness::create();
    $businessChannel = "business.{$store->business->id}.agenda";
    $memberChannel = 'member.'.memberOfStaff($store, $store->staff).'.agenda';

    Sanctum::actingAs($store->staff, ['appointments:view-all']);
    askForChannel($businessChannel)->assertOk();
    expectChannelNotFound(askForChannel('business.'.StaffedBusiness::create()->business->id.'.agenda'));

    Sanctum::actingAs($store->staff, ['appointments:view-own']);
    askForChannel($memberChannel)->assertOk();
    askForChannel($businessChannel)->assertForbidden();

    Sanctum::actingAs($store->staff, ['appointments:book-for-customer']);
    askForChannel($memberChannel)->assertForbidden();
    askForChannel($businessChannel)->assertForbidden();
});

it('R47: does not find the channel of another person, of another store or one that does not exist', function (): void {
    $store = StaffedBusiness::create();
    $other = StaffedBusiness::create();

    expectChannelNotFound(askForChannel('member.'.memberOfStaff($store, $store->owner).'.agenda', $store->staff, AccountRole::Staff));
    expectChannelNotFound(askForChannel('member.'.memberOfStaff($store, $store->staff).'.agenda', $store->owner));
    expectChannelNotFound(askForChannel('member.'.memberOfStaff($other, $other->staff).'.agenda', $store->staff, AccountRole::Staff));
    expectChannelNotFound(askForChannel("business.{$other->business->id}.agenda", $store->owner));
    expectChannelNotFound(askForChannel('business.'.Str::uuid7().'.agenda', $store->owner));
    expectChannelNotFound(askForChannel("business.{$store->business->id}.pedidos", $store->owner));
});

it('forbids every channel to a person who is no longer active', function (): void {
    $store = StaffedBusiness::create();
    $member = memberOfStaff($store, $store->staff);
    MemberModel::query()->whereKey($member)->update(['is_active' => false]);

    askForChannel("member.{$member}.agenda", $store->staff, AccountRole::Staff)->assertForbidden();
});

it('answers 401 without a token and 422 without the fields of Echo', function (): void {
    askForChannel('business.'.Str::uuid7().'.agenda')->assertStatus(Response::HTTP_UNAUTHORIZED);

    Sanctum::actingAs(StaffedBusiness::create()->owner, Ability::namesGrantedTo(AccountRole::Owner));
    postJson('/api/v1/panel/canales/autorizacion', ['socket_id' => 'x'])
        ->assertUnprocessable()
        ->assertJsonStructure(['errores' => ['socket_id', 'channel_name']]);
});

it('registers both channels of the agenda', function (): void {
    expect(Broadcast::connection()->getChannels()->keys()->all())
        ->toBe(['business.{businessId}.agenda', 'member.{memberId}.agenda']);
});
