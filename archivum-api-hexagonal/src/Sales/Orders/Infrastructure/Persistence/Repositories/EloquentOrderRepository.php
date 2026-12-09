<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Infrastructure\Persistence\Repositories;

use Closure;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Accounts\Users\Application\Contracts\CustomerBusinessScope;
use Src\Accounts\Users\Infrastructure\Persistence\Queries\CustomerHistoryPagination;
use Src\Sales\Orders\Application\Contracts\OrderSearch;
use Src\Sales\Orders\Application\DTOs\OrderPage;
use Src\Sales\Orders\Domain\Contracts\OrderRepository;
use Src\Sales\Orders\Domain\Entities\Order;
use Src\Sales\Orders\Domain\Entities\OrderLine;
use Src\Sales\Orders\Domain\Exceptions\OrderConflictException;
use Src\Sales\Orders\Domain\ValueObjects\OrderAmounts;
use Src\Sales\Orders\Domain\ValueObjects\OrderId;
use Src\Sales\Orders\Domain\ValueObjects\OrderLineKind;
use Src\Sales\Orders\Domain\ValueObjects\OrderLineStatus;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;
use Src\Sales\Orders\Infrastructure\Persistence\Models\OrderLineModel;
use Src\Sales\Orders\Infrastructure\Persistence\Models\OrderModel;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\ValueObjects\BusinessId;

final readonly class EloquentOrderRepository implements OrderRepository, OrderSearch
{
    public function __construct(private BusinessContext $business, private CustomerHistoryPagination $history) {}

    public function nextId(): OrderId
    {
        return new OrderId((string) Str::uuid7());
    }

    public function nextLineId(): string
    {
        return (string) Str::uuid7();
    }

    public function find(OrderId $id, bool $forUpdate = false): ?Order
    {
        $query = $this->query()->where('orders.id', $id->value);

        if ($forUpdate) {
            $query->lock('for update of orders');
        }

        $model = $query->first();

        return $model === null ? null : $this->toDomain($model);
    }

    public function ofLinesForUpdate(array $lineIds): array
    {
        $models = $this->query()
            ->whereIn('orders.id', OrderLineModel::query()->select('order_id')->where('business_id', $this->business->current()->value)->whereIn('id', $lineIds))
            ->orderBy('orders.id')->lock('for update of orders')->get();

        return array_values($models->map($this->toDomain(...))->all());
    }

    public function countPendingPayment(string $customerId, DateTimeImmutable $at): int
    {
        return OrderModel::query()->where('business_id', $this->business->current()->value)
            ->where('customer_id', $customerId)->where('status', OrderStatus::PendingPayment->value)
            ->where('expires_at', '>', $at->format('Y-m-d H:i:s.uP'))->count();
    }

    public function customerPage(CustomerBusinessScope $scope, string $userId, int $page, int $perPage): OrderPage
    {
        $result = $this->history->page(
            $scope,
            fn (): Builder => $this->query()->where('customers.user_id', $userId),
            fn (array $models): array => array_map($this->toDomain(...), $models),
            'created_at',
            'desc',
            $page,
            $perPage,
        );

        return new OrderPage($result['items'], $result['total'], $page, $perPage);
    }

    public function ofAccount(string $userId): array
    {
        $models = $this->query()->where('customers.user_id', $userId)
            ->orderByDesc('orders.created_at')->orderByDesc('orders.id')->get();

        return array_values($models->map($this->toDomain(...))->all());
    }

    public function page(?OrderStatus $status, int $page, int $perPage): OrderPage
    {
        $query = $this->query();

        if ($status !== null) {
            $query->where('orders.status', $status->value);
        }

        $total = $query->count();
        $models = $query->orderByDesc('orders.created_at')->orderByDesc('orders.id')->offset(($page - 1) * $perPage)->limit($perPage)->get();

        return new OrderPage(array_values($models->map(fn (OrderModel $model): Order => $this->toDomain($model))->all()), $total, $page, $perPage);
    }

    /** Store the aggregate inside a savepoint, translating integrity failures after rollback. */
    public function save(Order $order): void
    {
        $this->store($order, function () use ($order): bool {
            OrderModel::query()->updateOrCreate(['id' => $order->id->value, 'business_id' => $order->businessId->value], [
                ...$this->changes($order), 'customer_id' => $order->customerId, 'deposit_percent' => $order->depositPercent,
                'delivery_method' => $order->deliveryMethod, 'expires_at' => $order->expiresAt, 'created_at' => $order->createdAt,
            ]);

            return true;
        });
    }

    /**
     * Besides the lock of the row, UPDATE ... WHERE status = the one it was read with: the database lets only one
     * operation take the order out of that status, such as an expiry and the confirmation of its payment (#158).
     */
    public function saveIfStatus(Order $order, OrderStatus $expected): bool
    {
        return $this->store($order, fn (): bool => OrderModel::query()->where('business_id', $order->businessId->value)
            ->whereKey($order->id->value)->where('status', $expected->value)->update($this->changes($order)) === 1);
    }

    /**
     * Write the row of the order with $write and then its lines, inside a savepoint; when $write changes nothing, the
     * lines are not written either.
     *
     * @param  Closure(): bool  $write
     */
    private function store(Order $order, Closure $write): bool
    {
        if ($order->businessId->value !== $this->business->current()->value) {
            throw new OrderConflictException('orders.invalid_business');
        }

        try {
            return DB::transaction(function () use ($order, $write): bool {
                if (! $write()) {
                    return false;
                }

                // The purchase orders write purchase_order_line_id: saving it here would undo a draft made meanwhile.
                foreach ($order->lines as $line) {
                    OrderLineModel::query()->updateOrCreate(['id' => $line->id, 'business_id' => $order->businessId->value], [
                        'order_id' => $order->id->value, 'kind' => $line->kind->value, 'perfume_variant_id' => $line->perfumeVariantId, 'decant_bottle_id' => $line->decantBottleId,
                        'ml' => $line->ml, 'quantity' => $line->quantity, 'unit_price' => $line->unitPrice->amount, 'status' => $line->status->value, 'decant_pack_id' => $line->decantPackId,
                    ]);
                }

                return true;
            });
        } catch (QueryException $exception) {
            if (in_array($exception->getCode(), ['23514', '23503'], true)) {
                throw new OrderConflictException('orders.invalid_line');
            }

            throw $exception;
        }
    }

    /**
     * The columns that change as the order moves through its statuses; the rest are fixed when it is placed.
     *
     * @return array<string, mixed>
     */
    private function changes(Order $order): array
    {
        return [
            'status' => $order->status->value,
            'subtotal' => $order->amounts->subtotal, 'due_now' => $order->amounts->dueNow, 'paid' => $order->amounts->paid, 'balance' => $order->amounts->balance,
            'cancelled_at' => $order->cancelledAt,
        ];
    }

    /** @return Builder<OrderModel> */
    private function query(): Builder
    {
        $businessId = $this->business->current()->value;

        return OrderModel::query()->with(['lines' => fn ($query) => $query->where('order_lines.business_id', $businessId)])
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->join('users', 'users.id', '=', 'customers.user_id')
            ->join('businesses', 'businesses.id', '=', 'orders.business_id')
            ->whereColumn('customers.business_id', 'orders.business_id')
            ->where('orders.business_id', $this->business->current()->value)
            ->select(['orders.*', 'users.name as customer_name', 'businesses.name as business_name']);
    }

    private function toDomain(OrderModel $model): Order
    {
        $lines = array_values($model->lines->map(fn (OrderLineModel $line): OrderLine => OrderLine::reconstitute(
            $line->id, OrderLineKind::from($line->kind), $line->perfume_variant_id, $line->decant_bottle_id, $line->ml, $line->quantity, $line->unit_price,
            OrderLineStatus::from($line->status), $line->decant_pack_id, $line->purchase_order_line_id, $line->perfume_name, $line->variant_ml,
        ))->all());

        return Order::reconstitute(new OrderId($model->id), new BusinessId($model->business_id), $model->customer_id, $lines,
            OrderStatus::from($model->status), new OrderAmounts($model->subtotal, $model->due_now, $model->paid, $model->balance), $model->created_at, $model->expires_at, $model->cancelled_at, $model->delivery_method, $model->deposit_percent, $model->customer_name, $model->business_name);
    }
}
