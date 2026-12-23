<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Notifications\CustomerNotices\Application\Contracts\NoticeRecipients;
use Src\Notifications\CustomerNotices\Domain\Contracts\WhatsAppSender;
use Src\Notifications\CustomerNotices\Infrastructure\Jobs\SendCustomerNoticeJob;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Notifications\TwilioSandbox;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\mock;

uses(RefreshDatabaseAsOwner::class);

it('discards the queued notice when the transaction rolls back', function () {
    config(['queue.default' => 'database']);
    TwilioSandbox::configure();

    DB::beginTransaction();
    try {
        app(CustomerNotifier::class)->schedule(CustomerNotice::OrderPlaced, (string) Str::uuid7(), (string) Str::uuid7(), (string) Str::uuid7());

        assertDatabaseCount('jobs', 0);
    } finally {
        DB::rollBack();
    }

    assertDatabaseCount('jobs', 0);
});

it('logs a skipped notice after commit without queueing it when no channel is active', function () {
    config(['queue.default' => 'database', 'archivum.whatsapp.sid' => '', 'archivum.notifications.channels' => '']);
    Log::shouldReceive('info')->once()->with('Customer notice skipped: no channel is active.');

    DB::transaction(fn () => app(CustomerNotifier::class)->schedule(
        CustomerNotice::OrderPlaced,
        (string) Str::uuid7(),
        (string) Str::uuid7(),
        (string) Str::uuid7(),
    ));

    assertDatabaseCount('jobs', 0);
});

it('skips a customer belonging to another business', function () {
    $business = StaffedBusiness::create();
    $other = StaffedBusiness::create();
    $transaction = app(BusinessTransaction::class);
    $customerId = $transaction->run($other->business->id, function () use ($other): string {
        $customer = CustomerModel::query()->where('user_id', $other->customer->id)->firstOrFail();
        $customer->update(['phone' => '+50688880001', 'whatsapp_consent_at' => now()]);

        return $customer->id;
    });
    $sender = mock(WhatsAppSender::class);
    $sender->shouldReceive('supports')->with(CustomerNotice::OrderPlaced)->andReturnTrue();
    $sender->shouldNotReceive('send');

    $job = new SendCustomerNoticeJob(CustomerNotice::OrderPlaced, $business->business->id, $customerId, (string) Str::uuid7(), []);
    $job->handle($transaction, app(NoticeRecipients::class), app(WhatsAppSender::class));
});

it('sends a notice at most once when the same job is replayed', function () {
    $business = StaffedBusiness::create();
    $transaction = app(BusinessTransaction::class);
    $customerId = $transaction->run($business->business->id, function () use ($business): string {
        $customer = CustomerModel::query()->where('user_id', $business->customer->id)->firstOrFail();
        $customer->update(['phone' => '+50688880001', 'whatsapp_consent_at' => now()]);

        return $customer->id;
    });
    $sender = mock(WhatsAppSender::class);
    $sender->shouldReceive('supports')->with(CustomerNotice::OrderPlaced)->andReturnTrue();
    $sender->shouldReceive('send')->once();

    $job = new SendCustomerNoticeJob(CustomerNotice::OrderPlaced, $business->business->id, $customerId, (string) Str::uuid7(), []);
    $job->handle($transaction, app(NoticeRecipients::class), app(WhatsAppSender::class));
    $job->handle($transaction, app(NoticeRecipients::class), app(WhatsAppSender::class));
});

it('skips a business notice without an approved template before claiming an attempt', function () {
    TwilioSandbox::configureBusiness(orderContentSid: TwilioSandbox::ORDER_CONTENT_SID);
    Http::preventStrayRequests();
    Log::shouldReceive('info')->once()->with('WhatsApp notice skipped: this notice is not enabled.', ['notice_type' => 'appointment_booked']);
    $business = StaffedBusiness::create();
    $transaction = app(BusinessTransaction::class);
    $customerId = $transaction->run($business->business->id, function () use ($business): string {
        $customer = CustomerModel::query()->where('user_id', $business->customer->id)->firstOrFail();
        $customer->update(['phone' => TwilioSandbox::RECIPIENT, 'whatsapp_consent_at' => now()]);

        return $customer->id;
    });

    $job = new SendCustomerNoticeJob(CustomerNotice::AppointmentBooked, $business->business->id, $customerId, (string) Str::uuid7(), []);
    $job->handle($transaction, app(NoticeRecipients::class), app(WhatsAppSender::class));

    $transaction->run($business->business->id, fn () => assertDatabaseCount('customer_notice_attempts', 0));
    Http::assertNothingSent();
});

it('sends the approved template of each notice only to a customer who accepted WhatsApp', function (CustomerNotice $notice, string $contentSid) {
    TwilioSandbox::configureBusiness(TwilioSandbox::ORDER_CONTENT_SID, TwilioSandbox::APPOINTMENT_CONTENT_SID);
    Http::preventStrayRequests();
    Http::fake(['api.twilio.com/*' => Http::response(status: 201)]);
    $business = StaffedBusiness::create();
    $transaction = app(BusinessTransaction::class);
    $customer = $transaction->run($business->business->id, function () use ($business): CustomerModel {
        $customer = CustomerModel::query()->where('user_id', $business->customer->id)->firstOrFail();
        $customer->update(['phone' => TwilioSandbox::RECIPIENT]);

        return $customer;
    });
    $send = fn () => (new SendCustomerNoticeJob($notice, $business->business->id, $customer->id, (string) Str::uuid7(), ['starts_at' => '24/12/2026 10:00']))
        ->handle($transaction, app(NoticeRecipients::class), app(WhatsAppSender::class));

    $send();

    Http::assertNothingSent();
    $transaction->run($business->business->id, fn () => assertDatabaseCount('customer_notice_attempts', 0));

    $transaction->run($business->business->id, fn () => $customer->update(['whatsapp_consent_at' => now()]));
    $send();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['To'] === 'whatsapp:'.TwilioSandbox::RECIPIENT && $request['ContentSid'] === $contentSid);
    $transaction->run($business->business->id, fn () => assertDatabaseCount('customer_notice_attempts', 1));
})->with([
    'order' => [CustomerNotice::OrderPlaced, TwilioSandbox::ORDER_CONTENT_SID],
    'appointment' => [CustomerNotice::AppointmentBooked, TwilioSandbox::APPOINTMENT_CONTENT_SID],
]);
