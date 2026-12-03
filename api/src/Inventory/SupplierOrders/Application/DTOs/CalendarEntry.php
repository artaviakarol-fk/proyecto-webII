<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\DTOs;

/** An all-day event of the calendar: its title, its description and its day (YYYY-MM-DD). */
final readonly class CalendarEntry
{
    /** Hold plain data. */
    public function __construct(
        public string $title,
        public string $description,
        public string $date,
    ) {}
}
