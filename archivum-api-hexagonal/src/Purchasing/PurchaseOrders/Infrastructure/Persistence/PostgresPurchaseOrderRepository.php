<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\PurchaseOrders\Application\Contracts\PurchaseOrderSearch;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderFilters;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderPage;
use Src\Purchasing\PurchaseOrders\Application\DTOs\PurchaseOrderView;
use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Domain\Entities\PurchaseOrder;
use Src\Purchasing\PurchaseOrders\Domain\Entities\PurchaseOrderLine;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderLineId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;
use stdClass;

/** @phpstan-import-type Line from PurchaseOrderView */
final readonly class PostgresPurchaseOrderRepository implements PurchaseOrderRepository, PurchaseOrderSearch
{
    public function __construct(private BusinessContext $business) {}

    public function nextId(): PurchaseOrderId
    {
        return new PurchaseOrderId((string) Str::uuid7());
    }

    public function nextLineId(): PurchaseOrderLineId
    {
        return new PurchaseOrderLineId((string) Str::uuid7());
    }

    public function add(PurchaseOrder $order): void
    {
        DB::table('purchase_orders')->insert([
            ...$this->changes($order),
            'id' => $order->id->value,
            'business_id' => $this->business->current()->value,
            'supplier_id' => $order->supplierId->value,
            'created_at' => now(),
        ]);
        $this->saveLines($order);
    }

    public function find(PurchaseOrderId $id, bool $forUpdate = false): ?PurchaseOrder
    {
        $query = $this->table('purchase_orders')->where('id', $id->value);
        $row = ($forUpdate ? $query->lockForUpdate() : $query)->first();

        if ($row === null) {
            return null;
        }

        $lines = $this->table('purchase_order_lines')->where('purchase_order_id', $id->value)->orderBy('id')->get()
            ->map(fn (stdClass $line): PurchaseOrderLine => PurchaseOrderLine::reconstitute(
                new PurchaseOrderLineId($line->id), new PerfumeVariantId($line->perfume_variant_id),
                $line->quantity, new Colones($line->unit_cost), $line->received_quantity,
            ))->all();

        return PurchaseOrder::reconstitute(
            $id, new BusinessId($row->business_id), new SupplierId($row->supplier_id), array_values($lines),
            PurchaseOrderStatus::from($row->status), new Colones($row->paid), $this->date($row->sent_at),
            $this->date($row->expected_at), $this->date($row->received_at), $row->invoice_reference, $row->notes,
        );
    }

    public function saveIfStatus(PurchaseOrder $order, PurchaseOrderStatus $expected): bool
    {
        $updated = $this->table('purchase_orders')->where('id', $order->id->value)->where('status', $expected->value)
            ->update($this->changes($order));

        if ($updated !== 1) {
            return false;
        }

        $this->saveLines($order);

        return true;
    }

    public function view(string $id): ?PurchaseOrderView
    {
        return $this->views($this->search()->where('purchase_orders.id', $id))[0] ?? null;
    }

    public function page(PurchaseOrderFilters $filters, int $page, int $perPage): PurchaseOrderPage
    {
        $query = $this->search()
            ->when($filters->supplierId !== null, fn (Builder $query) => $query->where('purchase_orders.supplier_id', $filters->supplierId))
            ->when($filters->status !== null, fn (Builder $query) => $query->where('purchase_orders.status', $filters->status))
            ->when($filters->incoming, fn (Builder $query) => $query->whereIn('purchase_orders.status', [PurchaseOrderStatus::Sent->value, PurchaseOrderStatus::Paid->value]));
        $total = $query->count();
        $query->orderByDesc('purchase_orders.created_at')->orderByDesc('purchase_orders.id')->forPage($page, $perPage);

        return new PurchaseOrderPage($this->views($query), $total, $page, $perPage);
    }

    private function table(string $table): Builder
    {
        return DB::table($table)->where($table.'.business_id', $this->business->current()->value);
    }

    private function search(): Builder
    {
        return $this->table('purchase_orders')->join('suppliers', function (JoinClause $join): void {
            $join->on('suppliers.id', '=', 'purchase_orders.supplier_id')->on('suppliers.business_id', '=', 'purchase_orders.business_id');
        })->select('purchase_orders.*', 'suppliers.name as supplier_name');
    }

    /** @return list<PurchaseOrderView> */
    private function views(Builder $query): array
    {
        $rows = $query->get();
        $lines = $this->linesOf($rows->pluck('id')->all());

        return array_values($rows->map(fn (stdClass $row): PurchaseOrderView => new PurchaseOrderView(
            $row->id, PurchaseOrderStatus::from($row->status), $row->supplier_id, $row->supplier_name, $row->total_cost, $row->paid,
            $this->date($row->sent_at), $this->date($row->expected_at), $this->date($row->received_at),
            $row->invoice_reference, $row->notes, new DateTimeImmutable($row->created_at), $lines[$row->id] ?? [],
        ))->all());
    }

    /**
     * The lines of several orders with one query, and the order lines of the customers with another.
     *
     * @param  array<mixed>  $orderIds
     * @return array<string, list<Line>>
     */
    private function linesOf(array $orderIds): array
    {
        $rows = $this->table('purchase_order_lines')->whereIn('purchase_order_id', $orderIds)
            ->join('perfume_variants', function (JoinClause $join): void {
                $join->on('perfume_variants.id', '=', 'purchase_order_lines.perfume_variant_id')->on('perfume_variants.business_id', '=', 'purchase_order_lines.business_id');
            })
            ->join('perfumes', function (JoinClause $join): void {
                $join->on('perfumes.id', '=', 'perfume_variants.perfume_id')->on('perfumes.business_id', '=', 'perfume_variants.business_id');
            })
            ->orderBy('purchase_order_lines.id')
            ->get(['purchase_order_lines.*', 'perfumes.brand', 'perfumes.name', 'perfume_variants.size_ml']);
        $orderLines = $this->table('order_lines')->whereIn('purchase_order_line_id', $rows->pluck('id')->all())
            ->orderBy('id')->get(['id', 'purchase_order_line_id'])->groupBy('purchase_order_line_id');
        $lines = [];

        foreach ($rows as $row) {
            $lines[(string) $row->purchase_order_id][] = [
                'id' => (string) $row->id,
                'variantId' => (string) $row->perfume_variant_id,
                'perfume' => $row->brand.' '.$row->name,
                'ml' => (int) $row->size_ml,
                'quantity' => (int) $row->quantity,
                'unitCost' => (int) $row->unit_cost,
                'received' => (int) $row->received_quantity,
                'orderLines' => array_values($orderLines->get($row->id)?->map(fn (stdClass $line): string => $line->id)->all() ?? []),
            ];
        }

        return $lines;
    }

    private function saveLines(PurchaseOrder $order): void
    {
        $this->table('purchase_order_lines')->where('purchase_order_id', $order->id->value)->whereNotIn('id', array_keys($order->lines))->delete();

        foreach ($order->lines as $line) {
            DB::table('purchase_order_lines')->upsert([
                'id' => $line->id->value,
                'business_id' => $this->business->current()->value,
                'purchase_order_id' => $order->id->value,
                'perfume_variant_id' => $line->perfumeVariantId->value,
                'quantity' => $line->quantity,
                'unit_cost' => $line->unitCost->amount,
                'received_quantity' => $line->receivedQuantity,
                'created_at' => now(),
                'updated_at' => now(),
            ], ['id'], ['received_quantity', 'updated_at']);
        }
    }

    /** @return array<string, mixed> */
    private function changes(PurchaseOrder $order): array
    {
        return [
            'status' => $order->status->value,
            'total_cost' => $order->totalCost->amount,
            'paid' => $order->paid->amount,
            'sent_at' => $order->sentAt,
            'expected_at' => $order->expectedAt,
            'received_at' => $order->receivedAt,
            'invoice_reference' => $order->invoiceReference,
            'notes' => $order->notes,
            'updated_at' => now(),
        ];
    }

    private function date(?string $value): ?DateTimeImmutable
    {
        return $value === null ? null : new DateTimeImmutable($value);
    }
}
