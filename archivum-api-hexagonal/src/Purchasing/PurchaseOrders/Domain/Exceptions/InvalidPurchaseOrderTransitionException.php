<?php

declare(strict_types=1);

namespace Src\Purchasing\PurchaseOrders\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

final class InvalidPurchaseOrderTransitionException extends DomainException {}
