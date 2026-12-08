<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Persistence\Queries;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Src\Payments\Payments\Application\Contracts\CustomerPayments;
use Src\Shared\Domain\Contracts\BusinessContext;
use stdClass;

final readonly class PostgresCustomerPayments implements CustomerPayments
{
    public function __construct(private BusinessContext $business) {}

    public function of(string $customerId): array
    {
        $businessId = $this->business->current()->value;
        $orders = DB::table('orders')->select('id')->where('business_id', $businessId)->where('customer_id', $customerId);
        $packs = DB::table('decant_packs')->select('id')->where('business_id', $businessId)->where('customer_id', $customerId);

        $rows = DB::table('payments')->where('business_id', $businessId)
            ->where(fn (Builder $query): Builder => $query->whereIn('order_id', $orders)->orWhereIn('decant_pack_id', $packs))
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'order_id', 'decant_pack_id', 'purpose', 'amount', 'charged_currency', 'charged_amount', 'refunded_amount', 'gateway', 'status', 'created_at']);

        return array_values($rows->map(fn (stdClass $row): array => [
            'id' => (string) $row->id,
            'orderId' => $row->order_id === null ? null : (string) $row->order_id,
            'packId' => $row->decant_pack_id === null ? null : (string) $row->decant_pack_id,
            'purpose' => (string) $row->purpose,
            'amount' => (int) $row->amount,
            'currency' => $row->charged_currency === null ? null : (string) $row->charged_currency,
            'chargedAmount' => $row->charged_amount === null ? null : (int) $row->charged_amount,
            'refundedAmount' => (int) $row->refunded_amount,
            'gateway' => (string) $row->gateway,
            'status' => (string) $row->status,
            'createdAt' => new DateTimeImmutable((string) $row->created_at)->format(DATE_ATOM),
        ])->all());
    }
}
