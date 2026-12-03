<?php

declare(strict_types=1);

namespace Src\Inventory\Reservations\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\Reservations\Domain\Contracts\ReservationRepository;
use Src\Shared\Domain\Contracts\NegocioContext;

/** Safety net of the scheduler: expires the reservas whose time ran out while no worker was running. */
final readonly class ExpireOverdueReservations
{
    /** Receive the negocio and the reservas. */
    public function __construct(private NegocioContext $context, private ReservationRepository $reservations) {}

    /** Expire every overdue reserva of the negocio; answer how many. */
    public function execute(DateTimeImmutable $now): int
    {
        return $this->reservations->expireOverdue($this->context->current(), $now);
    }
}
