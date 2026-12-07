<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\NotFoundException;

final class ReminderNotFoundException extends NotFoundException
{
    /** Build the exception for a reminder missing from the negocio. */
    public static function create(): self
    {
        return new self('supplier_orders.reminder_not_found');
    }
}
