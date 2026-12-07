<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\UseCases;

use Src\Purchasing\PurchaseOrders\Application\Contracts\OrderBottles;
use Src\Purchasing\PurchaseOrders\Application\DTOs\UpdatePurchaseOrderDraftCommand;
use Src\Purchasing\PurchaseOrders\Application\Services\PurchaseOrderLines;
use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\InvalidPurchaseOrderTransitionException;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderNotFoundException;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class UpdatePurchaseOrderDraft
{
    public function __construct(
        private PurchaseOrderRepository $orders,
        private OrderBottles $bottles,
        private PurchaseOrderLines $lines,
        private TransactionRunner $transaction,
    ) {}

    /** Replace the notes or the whole list of lines of a draft. */
    public function execute(UpdatePurchaseOrderDraftCommand $command): void
    {
        $this->transaction->run(function () use ($command): void {
            $id = new PurchaseOrderId($command->id);
            $order = $this->orders->find($id, true) ?? throw PurchaseOrderNotFoundException::create();
            $lines = array_values($order->lines);
            $orderLineIds = [];
            $assignments = [];

            if (isset($command->changes['orderLineIds']) && $order->status === PurchaseOrderStatus::Draft) {
                $this->bottles->release($id);
                $orderLineIds = $command->changes['orderLineIds'];
                ['lines' => $lines, 'assignments' => $assignments] = $this->lines->group($order->supplierId, $orderLineIds);
            }

            $order->revise($lines, array_key_exists('notes', $command->changes) ? $command->changes['notes'] : $order->notes);
            if (! $this->orders->saveIfStatus($order, PurchaseOrderStatus::Draft)) {
                throw new InvalidPurchaseOrderTransitionException('purchasing.purchase_order.invalid_transition');
            }
            $this->lines->assign($orderLineIds, $assignments);
        });
    }
}
