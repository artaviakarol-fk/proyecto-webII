<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\DTOs;

/**
 * The Google Calendar of the negocio: which calendar is connected (null if none), the account of the system it must be
 * shared with, and whether this server can use Google Calendar at all.
 */
final readonly class CalendarLinkDetails
{
    /** Hold plain data. */
    public function __construct(
        public ?string $calendarId,
        public ?string $serviceAccount,
        public bool $available,
    ) {}
}
