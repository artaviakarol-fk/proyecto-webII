<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\SupplierOrderReader;
use Src\Inventory\SupplierOrders\Application\DTOs\SupplierOrderDetails;
use Src\Inventory\SupplierOrders\Domain\Contracts\SupplierOrderRepository;
use Src\Inventory\SupplierOrders\Domain\Exceptions\SupplierOrderNotFoundException;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderId;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/**
 * The administration marks an order as received or cancels it; its pending reminders will not go out, and its events in
 * the Google Calendar of the negocio are marked as received or deleted.
 */
final readonly class CloseSupplierOrder
{
    /** Receive the ports of the negocio, the transaction, the orders, the reader and the calendar. */
    public function __construct(
        private NegocioContext $context,
        private TransactionRunner $transaction,
        private SupplierOrderRepository $orders,
        private SupplierOrderReader $reader,
        private RequestCalendarSync $calendar,
    ) {}

    /** Receive the order (true) or cancel it (false), and discard the reminders that have not gone out. */
    public function execute(string $orderId, bool $received, DateTimeImmutable $now): SupplierOrderDetails
    {
        $negocioId = $this->context->current();

        $this->transaction->run(function () use ($negocioId, $orderId, $received, $now): void {
            $order = $this->orders->findForUpdate($negocioId, new SupplierOrderId($orderId)) ?? throw SupplierOrderNotFoundException::create();
            $received ? $order->receive() : $order->cancel();
            $this->orders->save($order, $now);
            $this->orders->discardPendingReminders($negocioId, $order->id, $now);
            $this->calendar->execute($negocioId, $order->id->value, $now);
        });

        return $this->reader->order($negocioId, $orderId) ?? throw SupplierOrderNotFoundException::create();
    }
}
