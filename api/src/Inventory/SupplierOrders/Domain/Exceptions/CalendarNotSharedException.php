<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\InvalidValueException;

final class CalendarNotSharedException extends InvalidValueException
{
    /** The calendar does not exist, or it is not shared with the account of the system with permission to change events. */
    public static function create(string $serviceAccount): self
    {
        return new self('supplier_orders.calendar_not_shared', ['email' => $serviceAccount]);
    }
}
