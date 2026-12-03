<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\Contracts;

use DateTimeImmutable;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** The state of each reminder: waiting for its moment, delivered to the administration, discarded or failed. */
interface Reminders
{
    /**
     * Lock a reminder until the transaction ends and read what deciding about it needs.
     *
     * @return array{status: string, at: DateTimeImmutable, order_status: string}|null
     */
    public function lock(NegocioId $negocioId, string $reminderId): ?array;

    /** The reminder went out: the administration sees it in the app from now on. */
    public function markSent(NegocioId $negocioId, string $reminderId, DateTimeImmutable $now): void;

    /** The order is no longer scheduled, so its reminder will not go out. */
    public function markDiscarded(NegocioId $negocioId, string $reminderId, DateTimeImmutable $now): void;

    /** Count one more failed attempt and keep its error; the last one marks the reminder as failed. */
    public function recordFailure(NegocioId $negocioId, string $reminderId, string $error, bool $final, DateTimeImmutable $now): void;

    /** The administration read the reminder; answer false when it is not a delivered reminder of the negocio. */
    public function markRead(NegocioId $negocioId, string $reminderId, DateTimeImmutable $now): bool;

    /**
     * The reminders whose moment came and that are still waiting, the oldest first.
     *
     * @return list<string>
     */
    public function due(NegocioId $negocioId, DateTimeImmutable $now): array;
}
