<?php

declare(strict_types=1);

use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\PurchaseOrders\Domain\Entities\PurchaseOrder;
use Src\Purchasing\PurchaseOrders\Domain\Entities\PurchaseOrderLine;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\InvalidPurchaseOrderTransitionException;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderLineId;
use Src\Purchasing\PurchaseOrders\Domain\ValueObjects\PurchaseOrderStatus;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BusinessId;
use Src\Shared\Domain\ValueObjects\Colones;

function purchaseLine(int $number = 1, int $quantity = 2, int $unitCost = 1000): PurchaseOrderLine
{
    return PurchaseOrderLine::create(
        new PurchaseOrderLineId(sprintf('0192f0c4-0000-7000-9000-%012d', $number)),
        new PerfumeVariantId(sprintf('0192f0c4-0001-7000-9000-%012d', $number)),
        $quantity,
        new Colones($unitCost),
    );
}

/** @param list<PurchaseOrderLine> $lines */
function purchaseWithLines(array $lines): PurchaseOrder
{
    return PurchaseOrder::create(
        new PurchaseOrderId('0192f0c4-0002-7000-9000-000000000001'),
        new BusinessId('0192f0c4-0002-7000-9000-000000000002'),
        new SupplierId('0192f0c4-0002-7000-9000-000000000003'),
        $lines,
        'Solicitar factura',
    );
}

it('R42: advances a draft through sending, payment and receipt with a total from its frozen lines', function () {
    $firstLine = purchaseLine();
    $secondLine = purchaseLine(2, 3, 500);
    $order = purchaseWithLines([$firstLine, $secondLine]);
    $sentAt = new DateTimeImmutable('2026-12-07 16:00:00 UTC');

    expect($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->totalCost->amount)->toBe(3500)
        ->and($order->paid->amount)->toBe(0)
        ->and($order->expectedAt)->toBeNull();

    $order->send($sentAt, 21, new DateTimeZone('America/Costa_Rica'));

    expect($order->status)->toBe(PurchaseOrderStatus::Sent)
        ->and($order->sentAt)->toEqual($sentAt)
        ->and($order->expectedAt?->format('c'))->toBe('2026-12-28T10:00:00-06:00');

    $order->recordPayment(new Colones(3500), 'FACT-1');
    expect($order->status)->toBe(PurchaseOrderStatus::Paid);

    $receivedAt = new DateTimeImmutable('2026-12-28 17:00:00 UTC');
    $order->receive($receivedAt, [$firstLine->id->value => 2, $secondLine->id->value => 1]);

    expect($order->status)->toBe(PurchaseOrderStatus::Received)
        ->and($order->receivedAt)->toBe($receivedAt)
        ->and($order->lines[$firstLine->id->value]->receivedQuantity)->toBe(2)
        ->and($order->lines[$secondLine->id->value]->receivedQuantity)->toBe(1)
        ->and($order->totalCost->amount)->toBe(3500);

    $restored = PurchaseOrder::reconstitute(
        $order->id, $order->businessId, $order->supplierId, array_values($order->lines),
        $order->status, $order->paid, $order->sentAt, $order->expectedAt, $order->receivedAt, $order->invoiceReference, $order->notes,
    );

    expect($restored)->toEqual($order);
});

it('adds calendar days in the timezone of the business across a change of offset', function () {
    $order = purchaseWithLines([purchaseLine()]);
    $order->send(new DateTimeImmutable('2026-03-07 15:00:00 UTC'), 1, new DateTimeZone('America/New_York'));

    expect($order->expectedAt?->format('c'))->toBe('2026-03-08T10:00:00-04:00');
});

it('R44: records the amount and reference reported for the supplier payment', function () {
    $order = purchaseWithLines([purchaseLine()]);
    $order->send(new DateTimeImmutable('2026-12-07 16:00:00 UTC'), 0, new DateTimeZone('America/Costa_Rica'));
    $order->recordPayment(new Colones(1500), 'SINPE-1234');

    expect($order->paid->amount)->toBe(1500)
        ->and($order->invoiceReference)->toBe('SINPE-1234')
        ->and($order->receivedAt)->toBeNull();
});

it('cancels a draft or sent purchase order', function (bool $sent) {
    $order = purchaseWithLines([purchaseLine()]);

    if ($sent) {
        $order->send(new DateTimeImmutable('2026-12-07 16:00:00 UTC'), 7, new DateTimeZone('America/Costa_Rica'));
    }

    $order->cancel();

    expect($order->status)->toBe(PurchaseOrderStatus::Cancelled);
})->with([false, true]);

foreach ([
    'send' => [PurchaseOrderStatus::Sent, PurchaseOrderStatus::Paid, PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled],
    'recordPayment' => [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Paid, PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled],
    'receive' => [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent, PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled],
    'cancel' => [PurchaseOrderStatus::Paid, PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled],
] as $action => $invalidStatuses) {
    it("rejects {$action} outside its allowed states", function (PurchaseOrderStatus $status) use ($action) {
        $order = purchaseWithLines([purchaseLine()]);
        $at = new DateTimeImmutable('2026-12-07 16:00:00 UTC');
        $restored = PurchaseOrder::reconstitute(
            $order->id, $order->businessId, $order->supplierId, array_values($order->lines),
            $status, new Colones(0), $at, $at, null, null, $order->notes,
        );

        $transition = match ($action) {
            'send' => fn () => $restored->send($at, 21, new DateTimeZone('America/Costa_Rica')),
            'recordPayment' => fn () => $restored->recordPayment(new Colones(2000), 'FACT-1'),
            'receive' => fn () => $restored->receive($at, []),
            'cancel' => $restored->cancel(...),
        };

        expect($transition)->toThrow(InvalidPurchaseOrderTransitionException::class)
            ->and($restored->status)->toBe($status);
    })->with($invalidStatuses);
}

it('rejects an invalid receipt without applying the valid quantities in that receipt', function (int $received) {
    $firstLine = purchaseLine();
    $secondLine = purchaseLine(2);
    $order = purchaseWithLines([$firstLine, $secondLine]);
    $at = new DateTimeImmutable('2026-12-07 16:00:00 UTC');
    $order->send($at, 21, new DateTimeZone('America/Costa_Rica'));
    $order->recordPayment(new Colones(4000), 'FACT-1');

    expect(fn () => $order->receive($at, [$firstLine->id->value => 1, $secondLine->id->value => $received]))
        ->toThrow(InvalidValueException::class, 'purchasing.purchase_order.invalid_received_quantity')
        ->and($order->lines[$firstLine->id->value]->receivedQuantity)->toBe(0)
        ->and($order->receivedAt)->toBeNull()
        ->and($order->status)->toBe(PurchaseOrderStatus::Paid);
})->with([-1, 3]);

it('rejects quantities and totals that cannot be stored', function () {
    expect(fn () => purchaseLine(quantity: 0))->toThrow(InvalidValueException::class, 'purchasing.purchase_order.invalid_quantity')
        ->and(fn () => purchaseLine(unitCost: -1))->toThrow(InvalidValueException::class, 'money.colones_negative')
        ->and(fn () => purchaseLine(unitCost: Colones::MAX))->toThrow(InvalidValueException::class, 'money.colones_too_large')
        ->and(fn () => purchaseWithLines([purchaseLine(1, 1, Colones::MAX), purchaseLine(2, 1, 1)]))
        ->toThrow(InvalidValueException::class, 'money.colones_too_large');
});

it('requires lines and gives each one an unambiguous identity', function () {
    expect(fn () => purchaseWithLines([]))->toThrow(InvalidValueException::class, 'purchasing.purchase_order.lines_required')
        ->and(fn () => purchaseWithLines([purchaseLine(), purchaseLine()]))
        ->toThrow(InvalidValueException::class, 'purchasing.purchase_order.duplicate_line');
});

it('names every purchase order status in Spanish for the API', function () {
    expect(array_map(fn (PurchaseOrderStatus $status): string => $status->spanish(), PurchaseOrderStatus::cases()))
        ->toBe(['borrador', 'enviada', 'pagada', 'recibida', 'cancelada']);
});
