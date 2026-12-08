<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Src\Payments\Payments\Application\Contracts\PendingPayments;
use Src\Payments\Payments\Application\DTOs\PaymentReference;
use Src\Payments\Payments\Domain\Entities\Payment;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;

final readonly class PostgresPendingPayments implements PendingPayments
{
    /** Receive the transaction that pins one business for each reading. */
    public function __construct(private BusinessTransaction $transaction) {}

    /**
     * The application role cannot read the payments of every business at once: row security shows it only those of the
     * business pinned in the transaction. So it walks the businesses, which have no row policy, and reads the pending
     * payments of each one in a transaction of its own. It only reads, it never settles. The maintenance role of #157
     * will read them in one query.
     *
     * It reads the pending payments of orders and of decant packs (#145), so both joins are left ones. Besides them, it
     * reads the expired payments of expired orders and packs that the expiry closed (#158, #159) between
     * Payment::MINUTES_FOR_THE_NOTICE minutes and Payment::HOURS_FOR_A_LATE_CHARGE hours ago, when the payment last
     * changed: the provider may still have charged them, and then their refund is requested (#192).
     */
    public function dueAt(DateTimeImmutable $now, int $limit): array
    {
        $waitedSince = $this->waitedSince($now);
        $lateSince = $now->modify('-'.Payment::HOURS_FOR_A_LATE_CHARGE.' hours')->format(DATE_ATOM);

        return $this->read(
            "((p.status = 'pending' and p.created_at <= ?)
                      or (p.status = 'expired' and (o.status = 'expired' or dp.status = 'expired') and p.updated_at <= ? and p.updated_at > ?))",
            [$waitedSince, $waitedSince, $lateSince],
            $limit,
        );
    }

    public function pendingAt(DateTimeImmutable $now, int $limit): array
    {
        return $this->read("p.status = 'pending' and p.created_at <= ?", [$this->waitedSince($now)], $limit);
    }

    private function waitedSince(DateTimeImmutable $now): string
    {
        return $now->modify('-'.Payment::MINUTES_FOR_THE_NOTICE.' minutes')->format(DATE_ATOM);
    }

    /**
     * @param  literal-string  $condition
     * @param  list<string>  $bindings
     * @return list<PaymentReference>
     */
    private function read(string $condition, array $bindings, int $limit): array
    {
        $payments = [];

        foreach (DB::table('businesses')->orderBy('id')->pluck('id') as $businessId) {
            $businessId = (string) $businessId;
            $remaining = $limit - count($payments);
            if ($remaining <= 0) {
                break;
            }

            /** @var list<object{id: string}> $rows */
            $rows = $this->transaction->run($businessId, fn (): array => DB::select(
                "select p.id
                   from payments p
                   left join orders o on o.id = p.order_id and o.business_id = p.business_id
                   left join decant_packs dp on dp.id = p.decant_pack_id and dp.business_id = p.business_id
                  where p.business_id = ?
                    and p.provider_reference is not null
                    and {$condition}
                  order by p.created_at
                  limit ?",
                [$businessId, ...$bindings, $remaining],
            ));

            foreach ($rows as $row) {
                $payments[] = new PaymentReference($row->id, $businessId);
            }
        }

        return $payments;
    }
}
