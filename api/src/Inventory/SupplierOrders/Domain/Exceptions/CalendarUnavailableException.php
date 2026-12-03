<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\ServiceUnavailableException;

final class CalendarUnavailableException extends ServiceUnavailableException
{
    /** Google Calendar is not set up on this server, or it did not answer. */
    public static function create(): self
    {
        return new self('supplier_orders.calendar_unavailable');
    }
}
