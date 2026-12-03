<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendarRecords;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The queue gave up writing an order in the calendar: the order keeps the error, so the failure is not silent. */
final readonly class RecordCalendarFailure
{
    /** Receive the negocio and the orders. */
    public function __construct(
        private NegocioContext $context,
        private OrderCalendarRecords $records,
    ) {}

    /** Mark the order as failed with its error. */
    public function execute(string $orderId, string $error, DateTimeImmutable $now): void
    {
        $this->records->recordFailure($this->context->current(), $orderId, mb_substr($error, 0, 500), $now);
    }
}
