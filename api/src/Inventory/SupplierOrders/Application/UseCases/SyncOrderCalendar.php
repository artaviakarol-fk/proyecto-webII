<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarLinks;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendar;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendarRecords;
use Src\Inventory\SupplierOrders\Application\DTOs\CalendarEntry;
use Src\Inventory\SupplierOrders\Domain\Exceptions\CalendarUnavailableException;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderStatus;
use Src\Shared\Domain\Contracts\NegocioContext;

/**
 * Runs in the queue: writes an order in the calendar of its negocio. A scheduled order gets two all-day events, the day
 * to order and the day of the delivery; a received one keeps them marked with ✔; a cancelled one has them deleted.
 *
 * The order is locked while Google is called, so two jobs of the same order never create its events twice, and the
 * ids are stored: running the job again updates the same events.
 */
final readonly class SyncOrderCalendar
{
    /** Receive the negocio, the calendars of the negocios, the orders and the calendar. */
    public function __construct(
        private NegocioContext $context,
        private CalendarLinks $links,
        private OrderCalendarRecords $records,
        private OrderCalendar $calendar,
    ) {}

    /** Bring the events of the order up to date; a failure of Google is thrown so the queue tries again. */
    public function execute(string $orderId, DateTimeImmutable $now): void
    {
        $negocioId = $this->context->current();
        $order = $this->records->lockForSync($negocioId, $orderId);

        if ($order === null) {
            return;
        }

        $calendarId = $this->links->calendarOf($negocioId);

        if ($calendarId === null) {
            $this->records->recordSync($negocioId, $orderId, null, null, 'sin_calendario', $now);

            return;
        }

        if ($this->calendar->serviceAccount() === null) {
            throw CalendarUnavailableException::create();
        }

        if ($order['status'] === SupplierOrderStatus::Cancelled->value) {
            foreach ([$order['order_event'], $order['delivery_event']] as $event) {
                if ($event !== null) {
                    $this->calendar->remove($calendarId, $event);
                }
            }

            $this->records->recordSync($negocioId, $orderId, null, null, 'sincronizado', $now);

            return;
        }

        $received = $order['status'] === SupplierOrderStatus::Received->value;
        $mark = $received ? '✔ ' : '';
        $description = $this->description($order['detail'], $order['order_date'], $order['delivery_date'], $received);

        $orderEvent = $this->calendar->put($calendarId, $order['order_event'], new CalendarEntry(
            "{$mark}Hacer pedido a {$order['supplier']}",
            $description,
            $order['order_date'],
        ));
        $deliveryEvent = $this->calendar->put($calendarId, $order['delivery_event'], new CalendarEntry(
            $received ? "✔ Recibido: entrega de {$order['supplier']}" : "Entrega de {$order['supplier']}",
            $description,
            $order['delivery_date'],
        ));

        $this->records->recordSync($negocioId, $orderId, $orderEvent, $deliveryEvent, 'sincronizado', $now);
    }

    /** What is ordered and both days, so each event says everything on its own. */
    private function description(?string $detail, string $orderDate, string $deliveryDate, bool $received): string
    {
        $lines = [];

        if ($detail !== null) {
            $lines[] = $detail;
            $lines[] = '';
        }

        $lines[] = "Día del pedido: {$orderDate}";
        $lines[] = "Entrega esperada: {$deliveryDate}";

        if ($received) {
            $lines[] = 'La mercadería ya se recibió.';
        }

        $lines[] = '';
        $lines[] = 'Agendado en TuMiniSúper.';

        return implode("\n", $lines);
    }
}
