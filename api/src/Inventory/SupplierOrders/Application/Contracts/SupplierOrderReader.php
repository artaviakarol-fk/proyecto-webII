<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\Contracts;

use Src\Inventory\SupplierOrders\Application\DTOs\ReminderDetails;
use Src\Inventory\SupplierOrders\Application\DTOs\SupplierOrderDetails;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Reads the orders and the reminders of the negocio. */
interface SupplierOrderReader
{
    /**
     * The orders, the next delivery first; the received and cancelled ones only when asked for.
     *
     * @return list<SupplierOrderDetails>
     */
    public function orders(NegocioId $negocioId, bool $withClosed): array;

    /** One order with its reminders. */
    public function order(NegocioId $negocioId, string $orderId): ?SupplierOrderDetails;

    /**
     * The reminders that went out, the newest first; only the unread ones when asked for.
     *
     * @return list<ReminderDetails>
     */
    public function delivered(NegocioId $negocioId, bool $onlyUnread, int $limit): array;
}
