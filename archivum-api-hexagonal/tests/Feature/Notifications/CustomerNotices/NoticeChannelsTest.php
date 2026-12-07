<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Src\Accounts\Users\Infrastructure\Persistence\Models\CustomerModel;
use Src\Notifications\CustomerNotices\Infrastructure\Jobs\SendCustomerNoticeJob;
use Src\Notifications\CustomerNotices\Infrastructure\Jobs\SendMailNoticeJob;
use Src\Notifications\CustomerNotices\Infrastructure\Jobs\StoreAppNoticeJob;
use Src\Notifications\CustomerNotices\Infrastructure\Mail\CustomerNoticeMessage;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\ValueObjects\CustomerNotice;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Notifications\TwilioSandbox;
use Tests\Support\RefreshDatabaseAsOwner;

pest()->use(RefreshDatabaseAsOwner::class);

const NOTICE_REFERENCE = '0193b0d4-0000-7000-8000-000000000161';

/** Identifier of the customer of the business. */
function noticeCustomer(StaffedBusiness $business): string
{
    return app(BusinessTransaction::class)->run($business->business->id, fn (): string => CustomerModel::query()
        ->where('business_id', $business->business->id)->where('user_id', $business->customer->id)->firstOrFail()->id);
}

/**
 * The notices the app keeps in the business.
 *
 * @return Collection<int, stdClass>
 */
function appNotices(StaffedBusiness $business): Collection
{
    return app(BusinessTransaction::class)->run($business->business->id, fn (): Collection => DB::table('customer_notifications')->get());
}

/** Tell the customer of the business that the order with the fixed reference was placed. */
function notifyOrder(StaffedBusiness $business, ?string $customerId = null): void
{
    app(CustomerNotifier::class)->schedule(CustomerNotice::OrderPlaced, $business->business->id, $customerId ?? noticeCustomer($business), NOTICE_REFERENCE);
}

it('R45: queues the notice for each active channel and no other', function (string $channels, bool $twilio, array $jobs) {
    Queue::fake();
    config(['archivum.notifications.channels' => $channels, 'archivum.whatsapp.sid' => '']);
    if ($twilio) {
        TwilioSandbox::configure();
    }

    app(CustomerNotifier::class)->schedule(CustomerNotice::OrderPlaced, (string) Str::uuid7(), (string) Str::uuid7(), NOTICE_REFERENCE);

    foreach ([SendMailNoticeJob::class, StoreAppNoticeJob::class, SendCustomerNoticeJob::class] as $job) {
        Queue::assertPushedTimes($job, in_array($job, $jobs, true) ? 1 : 0);
    }
})->with([
    'both' => ['mail,app', false, [SendMailNoticeJob::class, StoreAppNoticeJob::class]],
    'only mail' => ['mail', false, [SendMailNoticeJob::class]],
    'only app, with spaces' => [' app ', false, [StoreAppNoticeJob::class]],
    'none' => ['', false, []],
    'an unknown one' => ['sms', false, []],
    'WhatsApp without Twilio' => ['whatsapp', false, []],
    'Twilio besides the app' => ['app', true, [StoreAppNoticeJob::class, SendCustomerNoticeJob::class]],
]);

it('sends by default a mail to the account and a notice in the app, in Spanish', function () {
    Mail::fake();
    $business = StaffedBusiness::create();

    notifyOrder($business);

    Mail::assertSent(CustomerNoticeMessage::class, fn (CustomerNoticeMessage $mail): bool => $mail->hasTo($business->customer->email)
        && $mail->hasSubject('Recibimos tu pedido') && str_contains($mail->render(), NOTICE_REFERENCE));
    expect(appNotices($business)->map(fn (stdClass $row): array => [$row->customer_id, $row->notice_type, $row->title, $row->read_at])->all())
        ->toBe([[noticeCustomer($business), 'order_placed', 'Recibimos tu pedido', null]])
        ->and(appNotices($business)->first()?->body)->toContain(NOTICE_REFERENCE);
});

it('renders each new notice once in the app and by mail, with a link to accept a waitlist offer', function (
    CustomerNotice $notice, array $details, string $title, string $body, ?string $path,
): void {
    Mail::fake();
    config(['archivum.web_origin' => 'https://archivum.example/', 'archivum.notifications.channels' => 'mail,app,whatsapp']);
    TwilioSandbox::configure();
    $business = StaffedBusiness::create();
    $customerId = noticeCustomer($business);
    $notifier = app(CustomerNotifier::class);

    $notifier->schedule($notice, $business->business->id, $customerId, NOTICE_REFERENCE, $details);
    $notifier->schedule($notice, $business->business->id, $customerId, NOTICE_REFERENCE, $details);

    $url = 'https://archivum.example'.($path ?? '/');
    Mail::assertSentCount(1);
    Mail::assertSent(CustomerNoticeMessage::class, fn (CustomerNoticeMessage $mail): bool => $mail->hasTo($business->customer->email)
        && $mail->hasSubject($title) && str_contains($mail->render(), $body) && str_contains($mail->render(), 'href="'.$url.'"'));
    $stored = appNotices($business)->sole();
    expect([$stored->customer_id, $stored->notice_type, $stored->reference_id, $stored->title, $stored->body])
        ->toBe([$customerId, $notice->value, NOTICE_REFERENCE, $title, $path === null ? $body : $body."\n".$url]);
    expect(app(BusinessTransaction::class)->run($business->business->id, fn (): int => DB::table('customer_notice_attempts')
        ->where('channel', 'whatsapp')->count()))->toBe(0);
})->with([
    'waitlist offer' => [
        CustomerNotice::WaitlistOffer,
        ['service' => 'Cata', 'starts_at' => '15/12/2026 15:00', 'person' => 'Ana', 'place' => 'Local 2', 'deadline' => '15/12/2026 12:00'],
        'Hay un espacio para tu cita',
        'Te apartamos un espacio para Cata el 15/12/2026 15:00 con Ana. Lugar: Local 2. Acepta la oferta en tu lista de espera antes del 15/12/2026 12:00 (hora de la tienda).',
        '/cuenta/lista-de-espera',
    ],
    'order ready' => [
        CustomerNotice::OrderReady, ['balance' => '7500'], 'Tu pedido está listo',
        'Tu pedido '.NOTICE_REFERENCE.' está listo. El saldo pendiente es de ₡7.500. Consulta los detalles en Mis pedidos.',
        null,
    ],
    'payment succeeded' => [
        CustomerNotice::PaymentSucceeded, ['purpose' => 'balance', 'payable_type' => 'order', 'amount_crc' => '7500'],
        'Confirmamos tu pago', 'Confirmamos el pago de saldo de tu pedido por ₡7.500.', null,
    ],
    'PayPal payment' => [
        CustomerNotice::PaymentSucceeded,
        ['purpose' => 'full', 'payable_type' => 'decant_pack', 'amount_crc' => '40000', 'amount_usd_cents' => '8000'],
        'Confirmamos tu pago', 'Confirmamos el pago de monto total de tu paquete de decants por ₡40.000. PayPal cobró US$80,00.', null,
    ],
]);

it('R46: sends each notice once through each channel when it is scheduled again', function () {
    Mail::fake();
    $business = StaffedBusiness::create();

    notifyOrder($business);
    notifyOrder($business);

    Mail::assertSentCount(1);
    expect(appNotices($business))->toHaveCount(1);
});

it('R46: gives the attempt back when the mail fails, so the next try sends it', function () {
    $business = StaffedBusiness::create();
    config(['archivum.notifications.channels' => 'mail']);
    Mail::shouldReceive('to->send')->once()->andThrow(new RuntimeException('The mail server does not answer.'));
    expect(fn () => notifyOrder($business))->toThrow(RuntimeException::class);

    Mail::shouldReceive('to->send')->once();
    notifyOrder($business);
});

it('waits for the transaction of the operation and is discarded with it', function () {
    Mail::fake();
    $business = StaffedBusiness::create();
    $customerId = noticeCustomer($business);

    DB::beginTransaction();
    notifyOrder($business, $customerId);
    Mail::assertNothingSent();
    DB::rollBack();

    Mail::assertNothingSent();
    expect(appNotices($business))->toBeEmpty();
});

it('R56: keeps no notice for a customer of another store, and mails nobody', function () {
    Mail::fake();
    $business = StaffedBusiness::create();
    $stranger = noticeCustomer(StaffedBusiness::create());

    config(['archivum.notifications.channels' => 'mail']);
    notifyOrder($business, $stranger);
    Mail::assertNothingSent();

    config(['archivum.notifications.channels' => 'app']);
    expect(fn () => notifyOrder($business, $stranger))->toThrow(QueryException::class)
        ->and(appNotices($business))->toBeEmpty();
});

it('R55: shows the notices only with the business of the transaction', function () {
    Mail::fake();
    $business = StaffedBusiness::create();
    notifyOrder($business);

    expect(appNotices(StaffedBusiness::create()))->toBeEmpty()
        ->and(DB::table('customer_notifications')->count())->toBe(0);
});
