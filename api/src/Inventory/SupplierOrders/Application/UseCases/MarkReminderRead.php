<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\Reminders;
use Src\Inventory\SupplierOrders\Domain\Exceptions\ReminderNotFoundException;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The administration read a reminder, so it stops showing as new. */
final readonly class MarkReminderRead
{
    /** Receive the negocio and the reminders. */
    public function __construct(private NegocioContext $context, private Reminders $reminders) {}

    /** Mark it as read; a reminder that did not go out, or of another negocio, is reported as missing. */
    public function execute(string $reminderId, DateTimeImmutable $now): void
    {
        if (! $this->reminders->markRead($this->context->current(), $reminderId, $now)) {
            throw ReminderNotFoundException::create();
        }
    }
}
