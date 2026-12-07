<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\Contracts;

use DateTimeImmutable;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** What each order knows about its events in the calendar. */
interface OrderCalendarRecords
{
    /**
     * Lock the order until the transaction ends and answer what the calendar needs; null if it does not exist.
     *
     * @return array{supplier: string, detail: ?string, order_date: string, delivery_date: string, status: string, order_event: ?string, delivery_event: ?string}|null
     */
    public function lockForSync(NegocioId $negocioId, string $orderId): ?array;

    /** The order waits for the queue to write it in the calendar. */
    public function markPending(NegocioId $negocioId, string $orderId, DateTimeImmutable $now): void;

    /** Keep the ids of the two events and how the sync went (sincronizado or sin_calendario). */
    public function recordSync(NegocioId $negocioId, string $orderId, ?string $orderEvent, ?string $deliveryEvent, string $state, DateTimeImmutable $now): void;

    /** The queue gave up on the order: it keeps the error. */
    public function recordFailure(NegocioId $negocioId, string $orderId, string $error, DateTimeImmutable $now): void;

    /**
     * The orders that the calendar must show: the scheduled and received ones.
     *
     * @return list<string>
     */
    public function openOrders(NegocioId $negocioId): array;

    /**
     * The orders still pending since before the first moment, and the failed ones since before the second.
     *
     * @return list<string>
     */
    public function stalled(NegocioId $negocioId, DateTimeImmutable $pendingBefore, DateTimeImmutable $failedBefore): array;

    /** Forget the events of every order: the negocio disconnected its calendar. */
    public function forgetEvents(NegocioId $negocioId, DateTimeImmutable $now): void;
}
