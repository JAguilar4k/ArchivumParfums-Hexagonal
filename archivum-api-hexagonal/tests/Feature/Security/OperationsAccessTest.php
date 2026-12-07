<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Laravel\Pulse\Facades\Pulse;
use Livewire\Livewire;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\call;

pest()->use(RefreshDatabaseAsOwner::class);

const OPERATIONS_BASIC = 'Basic realm="ArchivumParfums"';

beforeEach(function () {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'archivum.operations.user' => 'test-operator',
        'archivum.operations.password' => 'test-operations-password',
    ]);
});

it('protects each operations page with the same Basic challenge', function (string $uri) {
    $url = 'https://archivum.test'.$uri;

    call('GET', $url)->assertUnauthorized()->assertHeader('WWW-Authenticate', OPERATIONS_BASIC);
    call('GET', $url, server: ['PHP_AUTH_USER' => 'test-operator', 'PHP_AUTH_PW' => 'wrong-password'])
        ->assertUnauthorized()->assertHeader('WWW-Authenticate', OPERATIONS_BASIC);
    call('GET', $url, server: ['PHP_AUTH_USER' => 'wrong-user', 'PHP_AUTH_PW' => 'test-operations-password'])
        ->assertUnauthorized()->assertHeader('WWW-Authenticate', OPERATIONS_BASIC);
    $response = call('GET', $url, server: [
        'HTTP_AUTHORIZATION' => 'Basic '.base64_encode('test-operator:test-operations-password'),
    ])->assertOk();
    expect($response->headers->hasCacheControlDirective('no-store'))->toBeTrue();
})->with(['/pulse', '/docs/api', '/docs/api.json']);

it('denies access when either operations credential is empty', function (string $missing) {
    config(["archivum.operations.{$missing}" => '']);

    foreach (['/pulse', '/docs/api', '/docs/api.json'] as $uri) {
        call('GET', 'https://archivum.test'.$uri, server: ['PHP_AUTH_USER' => 'test-operator', 'PHP_AUTH_PW' => 'test-operations-password'])
            ->assertUnauthorized()->assertHeader('WWW-Authenticate', OPERATIONS_BASIC);
    }
})->with(['user', 'password']);

it('does not give an authenticated account operations access', function () {
    actingAsOwner();

    expect(Gate::allows('viewPulse'))->toBeFalse()
        ->and(Gate::allows('viewApiDocs'))->toBeFalse();
});

it('requires operations credentials on Livewire updates and renders the Pulse cards', function () {
    $credentials = ['PHP_AUTH_USER' => 'test-operator', 'PHP_AUTH_PW' => 'test-operations-password'];
    $business = StaffedBusiness::create();
    Pulse::startRecording();
    Pulse::record('user_request', $business->customer->id, timestamp: now()->subMinutes(2))->count();
    Pulse::ingest();
    Livewire::withoutLazyLoading();

    $page = call('GET', 'https://archivum.test/pulse', server: $credentials)
        ->assertOk()
        ->assertSee('pulse.queues')
        ->assertSee('pulse.slow-queries')
        ->assertSee('pulse.slow-requests')
        ->assertSee('pulse.exceptions')
        ->assertSee('pulse.usage')
        ->assertSee($business->customer->id)
        ->assertDontSee($business->customer->email);
    $session = $page->getCookie(config()->string('session.cookie'), decrypt: false)
        ?? throw new RuntimeException('Pulse did not start a web session.');

    $html = (string) $page->getContent();
    if (preg_match('/wire:snapshot="([^"]+)"/', $html, $matches) !== 1) {
        throw new RuntimeException('Pulse did not render a Livewire component.');
    }
    $payload = json_encode(['components' => [[
        'snapshot' => html_entity_decode($matches[1], ENT_QUOTES),
        'updates' => (object) [],
        'calls' => [],
    ]]], JSON_THROW_ON_ERROR);

    $url = 'https://archivum.test'.route('ops.livewire.update', absolute: false);
    $headers = [
        'HTTP_X_LIVEWIRE' => 'true',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_CSRF_TOKEN' => session()->token(),
    ];
    call('POST', $url, server: $headers, content: $payload)->assertUnauthorized();
    call('POST', $url, cookies: [$session->getName() => $session->getValue()], server: [...$headers, ...$credentials], content: $payload)
        ->assertOk()->assertJsonStructure(['components']);

    $account = Pulse::resolveUsers(collect([$business->customer->id, $business->owner->id, $business->staff->id]));

    expect((array) $account->find($business->customer->id))->toBe(['name' => $business->customer->id, 'extra' => 'customer'])
        ->and((array) $account->find($business->owner->id))->toBe(['name' => $business->owner->id, 'extra' => 'owner'])
        ->and((array) $account->find($business->staff->id))->toBe(['name' => $business->staff->id, 'extra' => 'staff']);
});
