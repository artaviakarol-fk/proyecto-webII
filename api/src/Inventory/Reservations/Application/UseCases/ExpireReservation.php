<?php

declare(strict_types=1);

namespace Src\Inventory\Reservations\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\Reservations\Domain\Contracts\ReservationRepository;
use Src\Inventory\Reservations\Domain\ValueObjects\ReservationId;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The 15 minutes of a reserva ran out: if it was not paid nor cancelled, it is marked as expired. */
final readonly class ExpireReservation
{
    /** Receive the negocio and the reservas. */
    public function __construct(private NegocioContext $context, private ReservationRepository $reservations) {}

    /**
     * Expire the reserva once. It runs again harmlessly: a paid, cancelled or already expired reserva is left as it is,
     * and so is one whose time has not run out yet. Answer whether it changed.
     */
    public function execute(string $reservationId, DateTimeImmutable $now): bool
    {
        return $this->reservations->expire($this->context->current(), new ReservationId($reservationId), $now);
    }
}
