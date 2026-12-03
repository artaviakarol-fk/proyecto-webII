<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\Reminders;
use Src\Shared\Domain\Contracts\NegocioContext;

/** Safety net of the scheduler: delivers the reminders whose moment passed while no worker was running. */
final readonly class DeliverDueReminders
{
    /** Receive the negocio, the reminders and the use case that delivers one. */
    public function __construct(
        private NegocioContext $context,
        private Reminders $reminders,
        private DeliverReminder $deliver,
    ) {}

    /** Deliver every reminder still waiting whose moment came; answer how many went out. */
    public function execute(DateTimeImmutable $now): int
    {
        $sent = 0;

        foreach ($this->reminders->due($this->context->current(), $now) as $reminderId) {
            $sent += $this->deliver->execute($reminderId, $now) === 'enviado' ? 1 : 0;
        }

        return $sent;
    }
}
