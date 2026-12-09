<?php

declare(strict_types=1);

namespace Src\Sales\Orders\Application\UseCases;

use DateTimeImmutable;
use Src\Sales\Orders\Application\Contracts\DecantPackRedemption;
use Src\Sales\Orders\Application\Contracts\DecantStock;
use Src\Sales\Orders\Application\Contracts\OrderCustomers;
use Src\Sales\Orders\Application\Contracts\OrderDeadlines;
use Src\Sales\Orders\Application\Contracts\OrderProducts;
use Src\Sales\Orders\Application\DTOs\PlaceOrderCommand;
use Src\Sales\Orders\Domain\Contracts\OrderRepository;
use Src\Sales\Orders\Domain\Entities\Order;
use Src\Sales\Orders\Domain\Entities\OrderLine;
use Src\Sales\Orders\Domain\Exceptions\OrderConflictException;
use Src\Sales\Orders\Domain\ValueObjects\OrderLineKind;
use Src\Sales\Orders\Domain\ValueObjects\OrderStatus;
use Src\Shared\Domain\Contracts\BusinessContext;
use Src\Shared\Domain\Contracts\CustomerNotifier;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\CustomerNotice;

final readonly class PlaceOrder
{
    public function __construct(private OrderRepository $orders, private OrderProducts $products, private OrderCustomers $customers, private DecantStock $stock, private DecantPackRedemption $packs, private OrderDeadlines $deadlines, private BusinessContext $business, private TransactionRunner $transaction, private CustomerNotifier $notifier) {}

    /**
     * Place and reserve every line atomically; a shortage rolls back all earlier reservations. A decant paid with a
     * pack takes one decant of the pack and reserves its ml like any other decant, which its preparation consumes
     * (R25, R26, R34); the order does not charge it (R24). The packs are locked before the lines that name them are
     * saved, and then the bottles, each pack and each bottle in the order of its identifier, as every transaction that
     * changes several of them does, so two transactions never wait for each other. An order that waits for its payment
     * is checked again at its deadline, when it expires if it is still unpaid (R25). A customer may have at most
     * Order::MAX_PENDING_PAYMENT unpaid orders in the store: the customer is locked first, before the packs and the
     * bottles, so two orders placed at once are counted one after the other.
     */
    public function execute(PlaceOrderCommand $command): Order
    {
        return $this->transaction->run(function () use ($command): Order {
            $lines = [];
            $quotes = [];
            $settings = $this->products->settings();

            foreach ($command->lines as $index => $input) {
                $pack = $input['pack'] ?? null;
                $quotes[$index] = $quote = $this->products->quote($input['kind'], $input['reference'], $input['ml'], $index, $pack !== null);
                $kind = OrderLineKind::from($input['kind']);
                $lines[] = OrderLine::create($this->orders->nextLineId(), $kind, $quote['variant_id'], $kind === OrderLineKind::Decant ? $input['reference'] : null, $input['ml'], $input['quantity'], $quote['price'], $pack);
            }

            $at = new DateTimeImmutable($command->placedAt);
            $order = Order::create($this->orders->nextId(), $this->business->current(), $this->customers->findOrCreate($command->userId), $lines, $at, $at->modify('+'.$settings['expiry_minutes'].' minutes'), $settings['deposit_percent']);

            if ($order->status === OrderStatus::PendingPayment) {
                $this->customers->lock($order->customerId);

                if ($this->orders->countPendingPayment($order->customerId, $at) >= Order::MAX_PENDING_PAYMENT) {
                    throw new OrderConflictException('orders.too_many_pending', ['max' => Order::MAX_PENDING_PAYMENT]);
                }
            }

            $redeemed = array_filter($order->lines, fn (OrderLine $line): bool => $line->decantPackId !== null);
            uasort($redeemed, fn (OrderLine $a, OrderLine $b): int => strcmp((string) $a->decantPackId, (string) $b->decantPackId));
            foreach ($redeemed as $index => $line) {
                $this->packs->redeem($line, $order->customerId, $quotes[$index]['sale_price'], $quotes[$index]['size_ml'], $at, $index);
            }

            $this->orders->save($order);
            foreach ($redeemed as $line) {
                $this->packs->record($line);
            }

            $byBottle = $order->lines;
            usort($byBottle, fn (OrderLine $a, OrderLine $b): int => strcmp((string) $a->decantBottleId, (string) $b->decantBottleId));
            foreach ($byBottle as $line) {
                if ($line->decantBottleId !== null && $line->ml !== null) {
                    $this->stock->reserve($line->decantBottleId, $line->ml, $line->id, $command->userId);
                }
            }

            if ($order->status === OrderStatus::PendingPayment) {
                $this->deadlines->checkAt($order->id, $order->businessId, $order->expiresAt);
            }

            $this->notifier->schedule(CustomerNotice::OrderPlaced, $order->businessId->value, $order->customerId, $order->id->value);

            // The answer is the order as it was stored, with the names of its customer and its business, like the
            // answer of reading it later.
            return $this->orders->find($order->id) ?? $order;
        });
    }
}
