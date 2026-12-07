<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\ValueObjects;

/** Where an order to a supplier stands. */
enum SupplierOrderStatus: string
{
    /** Waiting for its order date and its delivery; its reminders are still due. */
    case Scheduled = 'programado';
    /** The delivery arrived; no more reminders. */
    case Received = 'recibido';
    /** It will not be ordered; no more reminders. */
    case Cancelled = 'cancelado';
}
