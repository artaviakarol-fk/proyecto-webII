<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\DTOs;

/** A reminder that went out: which order, whether it is about ordering or the delivery, and for which day. */
final readonly class ReminderDetails
{
    /** Hold plain data; the day is YYYY-MM-DD and the moments ISO 8601. */
    public function __construct(
        public string $id,
        public string $orderId,
        public string $supplier,
        public ?string $detail,
        public string $type,
        public string $notice,
        public string $day,
        public string $sentAt,
        public ?string $readAt,
    ) {}
}
