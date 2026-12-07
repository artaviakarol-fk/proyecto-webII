<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

final class SupplierOrderNotScheduledException extends DomainException
{
    /** Build the exception for an order that was already received or cancelled. */
    public static function create(): self
    {
        return new self('supplier_orders.not_scheduled');
    }
}
