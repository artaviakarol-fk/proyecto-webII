<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\Contracts;

use DateTimeImmutable;
use Src\Inventory\Shared\Domain\ValueObjects\ProductId;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** The units of a product as the line sees them: how many are free, and the reservas that hold them for a cliente. */
interface WaitlistUnits
{
    /**
     * Lock the product row until the transaction ends and count the units nobody holds: the stock minus the expired
     * units on the shelf and the active reservas. Nobody can reserve or sell the product while it is locked.
     */
    public function lockAvailable(NegocioId $negocioId, ProductId $productId, DateTimeImmutable $now): int;

    /**
     * Hold units for a cliente with a reserva of the usual length, as if it had reserved them itself.
     *
     * @return array{id: string, expires_at: DateTimeImmutable}
     */
    public function hold(NegocioId $negocioId, ProductId $productId, string $userId, int $units, DateTimeImmutable $now): array;

    /** Tell whether the reserva was paid ("confirmada"), still holds its units ("activa") or not any more ("libre"). */
    public function statusOf(NegocioId $negocioId, string $reservationId, DateTimeImmutable $now): string;

    /** Let the units of a reserva go if it still holds them. */
    public function release(NegocioId $negocioId, string $reservationId, DateTimeImmutable $now): void;
}
