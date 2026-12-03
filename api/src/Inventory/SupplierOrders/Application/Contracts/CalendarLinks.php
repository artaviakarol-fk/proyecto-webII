<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\Contracts;

use DateTimeImmutable;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** The calendar each negocio connected for its orders to suppliers. */
interface CalendarLinks
{
    /** The calendar of the negocio, or null if it did not connect one. */
    public function calendarOf(NegocioId $negocioId): ?string;

    /** Connect a calendar, replacing the one before. */
    public function link(NegocioId $negocioId, string $calendarId, string $userId, DateTimeImmutable $now): void;

    /** Disconnect the calendar. */
    public function unlink(NegocioId $negocioId): void;
}
