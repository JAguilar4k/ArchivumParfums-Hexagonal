<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Sales;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Src\Purchasing\PurchaseOrders\Application\Contracts\OrderBottles;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderLineId;
use Src\Sales\Orders\Application\UseCases\MarkBottlesOrdered;
use Src\Sales\Orders\Application\UseCases\MarkBottlesReceived;
use Src\Sales\Orders\Domain\ValueObjects\OrderLineKind;
use Src\Sales\Orders\Domain\ValueObjects\OrderLineStatus;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;
use Src\Shared\Domain\Contracts\BusinessContext;
use stdClass;

/** Read and tie the order lines, and leave every change of status to the use cases of the sales module. */
final readonly class SalesOrderBottles implements OrderBottles
{
    public function __construct(private BusinessContext $business, private MarkBottlesOrdered $ordered, private MarkBottlesReceived $received) {}

    public function available(array $lineIds): array
    {
        $lines = [];
        foreach ($this->free()->whereIn('id', $lineIds)->get(['id', 'perfume_variant_id', 'quantity']) as $line) {
            $lines[(string) $line->id] = ['variantId' => (string) $line->perfume_variant_id, 'quantity' => (int) $line->quantity];
        }

        return $lines;
    }

    public function assign(string $lineId, PurchaseOrderLineId $purchaseLine): bool
    {
        return $this->free()->where('id', $lineId)->update(['purchase_order_line_id' => $purchaseLine->value]) === 1;
    }

    public function release(PurchaseOrderId $purchase): void
    {
        $this->of($purchase)->update(['purchase_order_line_id' => null]);
    }

    public function markOrdered(PurchaseOrderId $purchase): void
    {
        $this->ordered->execute(array_values(array_map(strval(...), $this->of($purchase)->pluck('id')->all())));
    }

    public function waiting(PurchaseOrderId $purchase): array
    {
        $lines = $this->of($purchase)->where('order_lines.status', OrderLineStatus::Ordered->value)
            ->join('orders', function (JoinClause $join): void {
                $join->on('orders.id', '=', 'order_lines.order_id')->on('orders.business_id', '=', 'order_lines.business_id');
            })
            ->orderBy('orders.created_at')->orderBy('order_lines.id')
            ->get(['order_lines.id', 'order_lines.purchase_order_line_id', 'order_lines.quantity']);

        return array_values($lines->map(fn (stdClass $line): array => [
            'id' => (string) $line->id,
            'purchaseLineId' => (string) $line->purchase_order_line_id,
            'quantity' => (int) $line->quantity,
        ])->all());
    }

    public function markReceived(array $lineIds): void
    {
        $this->received->execute($lineIds);
    }

    private function lines(): Builder
    {
        return DB::table('order_lines')->where('order_lines.business_id', $this->business->current()->value);
    }

    /** The lines tied to a purchase order. */
    private function of(PurchaseOrderId $purchase): Builder
    {
        return $this->lines()->whereIn('order_lines.purchase_order_line_id', fn (Builder $query) => $query
            ->select('id')->from('purchase_order_lines')
            ->where('business_id', $this->business->current()->value)->where('purchase_order_id', $purchase->value));
    }

    /** The bottles that no purchase order has and that a confirmed order waits for. */
    private function free(): Builder
    {
        return $this->lines()
            ->where('kind', OrderLineKind::Bottle->value)
            ->where('status', OrderLineStatus::Pending->value)
            ->whereNull('purchase_order_line_id')
            ->whereIn('order_id', fn (Builder $query) => $query->select('id')->from('orders')
                ->where('business_id', $this->business->current()->value)->where('status', OrderStatus::Confirmed->value));
    }
}
