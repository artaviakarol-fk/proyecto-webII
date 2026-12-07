<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\Contracts;

use DateTimeImmutable;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Puts a reminder in the queue for its moment; it is queued only if the running transaction commits. */
interface ReminderQueue
{
    /** Deliver the reminder at that moment. */
    public function deliverAt(NegocioId $negocioId, string $reminderId, DateTimeImmutable $at): void;
}
