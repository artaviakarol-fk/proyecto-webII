<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarLinks;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarSyncQueue;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendarRecords;
use Src\Shared\Domain\Contracts\NegocioContext;

/**
 * Safety net of the scheduler: the orders that waited for the calendar more than ten minutes (the worker was down) go
 * back to the queue, and so do the failed ones (Google was down), but only once an hour so a calendar that was unshared
 * does not keep the queue busy.
 */
final readonly class RequeueStalledCalendarSyncs
{
    /** How long an order may wait for the queue before it is queued again. */
    private const string WAIT = '-10 minutes';

    /** How long a failed order waits before it is tried again. */
    private const string RETRY_FAILED = '-1 hour';

    /** Receive the negocio, the calendars, the orders and the queue. */
    public function __construct(
        private NegocioContext $context,
        private CalendarLinks $links,
        private OrderCalendarRecords $records,
        private CalendarSyncQueue $queue,
    ) {}

    /** Queue the stalled orders again; answer how many. */
    public function execute(DateTimeImmutable $now): int
    {
        $negocioId = $this->context->current();

        if ($this->links->calendarOf($negocioId) === null) {
            return 0;
        }

        $orders = $this->records->stalled($negocioId, $now->modify(self::WAIT), $now->modify(self::RETRY_FAILED));

        foreach ($orders as $orderId) {
            $this->records->markPending($negocioId, $orderId, $now);
            $this->queue->sync($negocioId, $orderId);
        }

        return count($orders);
    }
}
