<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Queue;

use Src\Inventory\SupplierOrders\Application\Contracts\CalendarSyncQueue;
use Src\Inventory\SupplierOrders\Infrastructure\Jobs\SyncOrderCalendarJob;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Puts the sync of each order with Google Calendar in the queue. */
final readonly class QueuedCalendarSync implements CalendarSyncQueue
{
    /** Dispatch the job after the transaction commits, so it never looks at an order that was rolled back. */
    public function sync(NegocioId $negocioId, string $orderId): void
    {
        SyncOrderCalendarJob::dispatch($orderId, $negocioId->value)->afterCommit();
    }
}
