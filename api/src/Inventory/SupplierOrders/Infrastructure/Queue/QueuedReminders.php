<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Queue;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\ReminderQueue;
use Src\Inventory\SupplierOrders\Infrastructure\Jobs\DeliverReminderJob;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Puts each reminder in the queue, delayed until its moment. */
final readonly class QueuedReminders implements ReminderQueue
{
    /** Dispatch the job after the transaction commits, so it never looks at a reminder that was rolled back. */
    public function deliverAt(NegocioId $negocioId, string $reminderId, DateTimeImmutable $at): void
    {
        DeliverReminderJob::dispatch($reminderId, $negocioId->value)->delay($at)->afterCommit();
    }
}
