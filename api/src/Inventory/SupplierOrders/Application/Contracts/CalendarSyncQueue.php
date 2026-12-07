<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\Contracts;

use Src\Shared\Domain\ValueObjects\NegocioId;

/** Puts the sync of an order with the calendar in the queue; it is queued only if the running transaction commits. */
interface CalendarSyncQueue
{
    /** Write the order in the calendar of its negocio. */
    public function sync(NegocioId $negocioId, string $orderId): void;
}
