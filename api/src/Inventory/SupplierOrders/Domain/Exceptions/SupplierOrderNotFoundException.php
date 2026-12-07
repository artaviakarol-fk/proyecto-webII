<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\NotFoundException;

final class SupplierOrderNotFoundException extends NotFoundException
{
    /** Build the exception for an order missing from the negocio. */
    public static function create(): self
    {
        return new self('supplier_orders.not_found');
    }
}
