<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\Contracts;

use Src\Inventory\SupplierOrders\Application\DTOs\CalendarEntry;

/** An external calendar where the orders to suppliers are written. */
interface OrderCalendar
{
    /** The account of the system that the negocio shares its calendar with; null when the calendar is not set up. */
    public function serviceAccount(): ?string;

    /** True when the account of the system can create and change events in that calendar. */
    public function canWrite(string $calendarId): bool;

    /** Create the event, or update it when it already has an id; answer the id of the event. */
    public function put(string $calendarId, ?string $eventId, CalendarEntry $entry): string;

    /** Delete the event; an event that is already gone is not an error. */
    public function remove(string $calendarId, string $eventId): void;
}
