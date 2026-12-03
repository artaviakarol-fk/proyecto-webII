<?php

declare(strict_types=1);

namespace Src\Inventory\Reservations\Infrastructure\Queue;

use DateTimeImmutable;
use Src\Inventory\Reservations\Application\Contracts\ReservationDeadlines;
use Src\Inventory\Reservations\Domain\ValueObjects\ReservationId;
use Src\Inventory\Reservations\Infrastructure\Jobs\ExpireReservationJob;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Puts the end of a reserva in the queue, delayed until its 15 minutes run out. */
final readonly class QueuedReservationDeadlines implements ReservationDeadlines
{
    /** Dispatch the job after the transaction commits. */
    public function expireAt(NegocioId $negocioId, ReservationId $id, DateTimeImmutable $moment): void
    {
        ExpireReservationJob::dispatch($id->value, $negocioId->value)->delay($moment)->afterCommit();
    }
}
