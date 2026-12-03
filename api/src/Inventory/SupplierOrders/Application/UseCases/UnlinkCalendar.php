<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarLinks;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendarRecords;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/**
 * The administration disconnects its calendar. The events already written stay in Google, because the calendar belongs
 * to the negocio; the system only stops writing there.
 */
final readonly class UnlinkCalendar
{
    /** Receive the negocio, the transaction, the calendars and the orders. */
    public function __construct(
        private NegocioContext $context,
        private TransactionRunner $transaction,
        private CalendarLinks $links,
        private OrderCalendarRecords $records,
    ) {}

    /** Forget the calendar and the events of the orders. */
    public function execute(DateTimeImmutable $now): void
    {
        $negocioId = $this->context->current();

        $this->transaction->run(function () use ($negocioId, $now): void {
            $this->links->unlink($negocioId);
            $this->records->forgetEvents($negocioId, $now);
        });
    }
}
