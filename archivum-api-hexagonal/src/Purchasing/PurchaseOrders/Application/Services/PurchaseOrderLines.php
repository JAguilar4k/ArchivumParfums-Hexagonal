<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Application\Services;

use Src\Catalog\Perfumes\Domain\ValueObjects\PerfumeVariantId;
use Src\Purchasing\PurchaseOrders\Application\Contracts\OrderBottles;
use Src\Purchasing\PurchaseOrders\Domain\Contracts\PurchaseOrderRepository;
use Src\Purchasing\PurchaseOrders\Domain\Entities\PurchaseOrderLine;
use Src\Purchasing\PurchaseOrders\Domain\Exceptions\PurchaseOrderInputException;
use Src\Purchasing\SupplierPrices\Domain\Contracts\SupplierPriceRepository;
use Src\Purchasing\Suppliers\Domain\ValueObjects\SupplierId;

/** Turn the lines of the orders of the customers into the lines of a purchase order. */
final readonly class PurchaseOrderLines
{
    private const string UNAVAILABLE = 'purchasing.purchase_order.unavailable_line';

    public function __construct(
        private OrderBottles $bottles,
        private SupplierPriceRepository $costs,
        private PurchaseOrderRepository $orders,
    ) {}

    /**
     * Group the lines by presentation, each with the cost of the supplier. Without that cost there is no line.
     *
     * @param  list<string>  $orderLineIds
     * @return array{lines: list<PurchaseOrderLine>, assignments: array<string, PurchaseOrderLine>} The new lines, and the one of each order line.
     */
    public function group(SupplierId $supplier, array $orderLineIds): array
    {
        $available = $this->bottles->available($orderLineIds);
        $errors = [];
        $quantities = [];
        $costs = [];

        foreach ($orderLineIds as $index => $id) {
            if (! isset($available[$id])) {
                $errors["lineas_de_pedido.{$index}"] = self::UNAVAILABLE;

                continue;
            }

            ['variantId' => $variant, 'quantity' => $quantity] = $available[$id];
            $costs[$variant] ??= $this->costs->costOf($supplier, new PerfumeVariantId($variant));
            if ($costs[$variant] === null) {
                $errors["lineas_de_pedido.{$index}"] = 'purchasing.purchase_order.no_supplier_cost';
            }
            $quantities[$variant] = ($quantities[$variant] ?? 0) + $quantity;
        }

        if ($errors !== []) {
            throw PurchaseOrderInputException::fields($errors);
        }

        $lines = [];
        foreach ($quantities as $variant => $quantity) {
            if (isset($costs[$variant])) {
                $lines[$variant] = PurchaseOrderLine::create($this->orders->nextLineId(), new PerfumeVariantId($variant), $quantity, $costs[$variant]);
            }
        }

        return [
            'lines' => array_values($lines),
            'assignments' => array_map(fn (array $line): PurchaseOrderLine => $lines[$line['variantId']], $available),
        ];
    }

    /**
     * Tie each order line to its purchase order line, which must be stored already. The database decides which of two
     * drafts keeps a line, and the identifiers go in order so neither draft waits for the other.
     *
     * @param  list<string>  $orderLineIds
     * @param  array<string, PurchaseOrderLine>  $assignments
     */
    public function assign(array $orderLineIds, array $assignments): void
    {
        ksort($assignments, SORT_STRING);

        foreach ($assignments as $id => $line) {
            if (! $this->bottles->assign($id, $line->id)) {
                throw PurchaseOrderInputException::fields(['lineas_de_pedido.'.array_search($id, $orderLineIds, true) => self::UNAVAILABLE]);
            }
        }
    }
}
