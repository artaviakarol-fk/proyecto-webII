<?php

declare(strict_types=1);

namespace Src\Inventory\Reservations\Application\Contracts;

use DateTimeImmutable;
use Src\Inventory\Reservations\Domain\ValueObjects\ReservationId;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Schedules the end of a reserva, so it is marked as expired without anybody watching. */
interface ReservationDeadlines
{
    /** Expire the reserva at that moment; it is scheduled only if the running transaction commits. */
    public function expireAt(NegocioId $negocioId, ReservationId $id, DateTimeImmutable $moment): void;
}
