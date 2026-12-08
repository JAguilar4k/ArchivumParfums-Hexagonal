<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Domain\ValueObjects;

enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Paid = 'paid';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function spanish(): string
    {
        return match ($this) {
            self::Draft => 'borrador',
            self::Sent => 'enviada',
            self::Paid => 'pagada',
            self::Received => 'recibida',
            self::Cancelled => 'cancelada',
        };
    }
}
