<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarLinks;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarSyncQueue;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendarRecords;
use Src\Shared\Domain\ValueObjects\NegocioId;

/**
 * An order changed: if the negocio connected a calendar, the order waits for the queue to write it there. Google is
 * never called inside the request, so a slow or failing Google never stops the administration from scheduling.
 */
final readonly class RequestCalendarSync
{
    /** Receive the calendars of the negocios, the orders and the queue. */
    public function __construct(
        private CalendarLinks $links,
        private OrderCalendarRecords $records,
        private CalendarSyncQueue $queue,
    ) {}

    /** Mark the order as pending and queue its sync; nothing happens without a calendar. */
    public function execute(NegocioId $negocioId, string $orderId, DateTimeImmutable $now): void
    {
        if ($this->links->calendarOf($negocioId) === null) {
            return;
        }

        $this->records->markPending($negocioId, $orderId, $now);
        $this->queue->sync($negocioId, $orderId);
    }
}
