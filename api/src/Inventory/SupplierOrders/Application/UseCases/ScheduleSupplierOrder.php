<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\ReminderQueue;
use Src\Inventory\SupplierOrders\Application\Contracts\SupplierOrderReader;
use Src\Inventory\SupplierOrders\Application\DTOs\SupplierOrderDetails;
use Src\Inventory\SupplierOrders\Domain\Contracts\SupplierOrderRepository;
use Src\Inventory\SupplierOrders\Domain\Entities\SupplierOrder;
use Src\Inventory\SupplierOrders\Domain\Exceptions\SupplierOrderNotFoundException;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\ReminderPlan;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\Exceptions\InvalidValueException;

/** US-403: the administration schedules an order to a supplier and its reminders go to the queue. */
final readonly class ScheduleSupplierOrder
{
    /** Receive the ports of the negocio, the account, the transaction, the orders, the queue, the reader and the calendar. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private TransactionRunner $transaction,
        private SupplierOrderRepository $orders,
        private ReminderQueue $queue,
        private SupplierOrderReader $reader,
        private RequestCalendarSync $calendar,
    ) {}

    /**
     * Store the order and one reminder for each moment still to come (the day before and the same day, for ordering
     * and for the delivery), each one queued for its moment, and its sync with the Google Calendar of the negocio, if it
     * connected one. All or nothing: a failure leaves no order and no job.
     */
    public function execute(string $supplier, ?string $detail, string $orderDate, string $deliveryDate, DateTimeImmutable $now): SupplierOrderDetails
    {
        $negocioId = $this->context->current();
        $today = $now->setTimezone(new \DateTimeZone(ReminderPlan::TIME_ZONE));
        $order = SupplierOrder::schedule(
            $this->orders->nextId(),
            $negocioId,
            $supplier,
            $detail,
            $this->date($orderDate),
            $this->date($deliveryDate),
            $this->user->id(),
            $today,
        );

        $this->transaction->run(function () use ($order, $now): void {
            $this->orders->add($order, $now);

            foreach (ReminderPlan::for($order->orderDate, $order->deliveryDate, $now) as $reminder) {
                $id = $this->orders->addReminder($order, $reminder['type'], $reminder['notice'], $reminder['at']);
                $this->queue->deliverAt($order->negocioId, $id, $reminder['at']);
            }

            $this->calendar->execute($order->negocioId, $order->id->value, $now);
        });

        return $this->reader->order($negocioId, $order->id->value) ?? throw SupplierOrderNotFoundException::create();
    }

    /** Read a date written as YYYY-MM-DD. */
    private function date(string $date): DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone(ReminderPlan::TIME_ZONE))
            ?: throw new InvalidValueException('supplier_orders.date_invalid');
    }
}
