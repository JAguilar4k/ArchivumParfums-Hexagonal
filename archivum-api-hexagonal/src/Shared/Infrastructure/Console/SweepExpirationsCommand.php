<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Console;

use DateTimeImmutable;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Src\Decants\Packs\Domain\ValueObjects\ExpiryReason;
use Src\Decants\Packs\Infrastructure\Jobs\ExpireDecantPackJob;
use Src\Decants\Packs\Infrastructure\Persistence\Queries\DueDecantPacks;
use Src\Sales\Orders\Infrastructure\Jobs\ExpireUnpaidOrderJob;
use Src\Sales\Orders\Infrastructure\Persistence\Queries\DueUnpaidOrders;
use Src\Scheduling\Appointments\Domain\ValueObjects\AppointmentReminderType;
use Src\Scheduling\Appointments\Infrastructure\Jobs\SendAppointmentReminderJob;
use Src\Scheduling\Appointments\Infrastructure\Persistence\Queries\DueAppointmentReminders;
use Src\Scheduling\Waitlist\Infrastructure\Jobs\ExpireWaitlistOfferJob;
use Src\Scheduling\Waitlist\Infrastructure\Persistence\Queries\DueWaitlistOffers;

#[Signature('archivum:sweep-expirations')]
final class SweepExpirationsCommand extends Command
{
    private const int LIMIT = 100;

    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('maintenance.sweep_expirations'));
    }

    public function handle(DueUnpaidOrders $orders, DueDecantPacks $packs, DueWaitlistOffers $offers, DueAppointmentReminders $reminders): int
    {
        $counts = ['orders' => 0, 'packs' => 0, 'waitlist_offers' => 0, 'appointment_reminders' => 0];
        if (blank(config('database.connections.pgsql_maintenance.password'))) {
            Log::info('Expiration sweep skipped: no maintenance password is configured.', $counts);

            return self::SUCCESS;
        }

        $now = now()->toDateTimeImmutable();

        // A lost job can have left its unique dispatch lock behind. Bypass it here; the jobs still check their rows.
        try {
            foreach ($orders->dueAt($now, self::LIMIT) as $order) {
                Bus::dispatch(new ExpireUnpaidOrderJob($order->id, $order->business_id));
                $counts['orders']++;
            }

            foreach ($packs->dueAt($now, self::LIMIT) as $pack) {
                $reason = $pack->status === 'pending_payment' ? ExpiryReason::Unpaid : ExpiryReason::ValidityEnded;
                Bus::dispatch(new ExpireDecantPackJob($pack->id, $pack->business_id, $reason));
                $counts['packs']++;
            }

            foreach ($offers->dueAt($now, self::LIMIT) as $offer) {
                Bus::dispatch(new ExpireWaitlistOfferJob($offer->id, $offer->business_id));
                $counts['waitlist_offers']++;
            }

            foreach ($reminders->dueAt($now, self::LIMIT) as $reminder) {
                Bus::dispatch(new SendAppointmentReminderJob(
                    $reminder->id,
                    $reminder->appointment_id,
                    $reminder->business_id,
                    AppointmentReminderType::from($reminder->type),
                    new DateTimeImmutable($reminder->starts_at)->format(DATE_ATOM),
                ));
                $counts['appointment_reminders']++;
            }
        } finally {
            Log::info('Expiration sweep dispatch totals.', $counts);
        }

        return self::SUCCESS;
    }
}
