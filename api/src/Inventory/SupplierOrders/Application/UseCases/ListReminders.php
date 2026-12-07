<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use Src\Inventory\SupplierOrders\Application\Contracts\SupplierOrderReader;
use Src\Inventory\SupplierOrders\Application\DTOs\ReminderDetails;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The reminders the administration got, the newest first. */
final readonly class ListReminders
{
    /** How many reminders the list shows. */
    public const int LATEST = 30;

    /** Receive the negocio and the reader. */
    public function __construct(private NegocioContext $context, private SupplierOrderReader $reader) {}

    /**
     * The delivered reminders; only the unread ones when asked for.
     *
     * @return list<ReminderDetails>
     */
    public function execute(bool $onlyUnread): array
    {
        return $this->reader->delivered($this->context->current(), $onlyUnread, self::LATEST);
    }
}
