<?php

declare(strict_types=1);

namespace Src\Shared\Domain\Contracts;

use Src\Shared\Domain\ValueObjects\NegocioId;

/**
 * Tells the staff of a negocio, while it is looking at its screens, that something changed: a sale was paid or
 * cancelled, the stock moved, a customer owes another amount or a reserva came or went. It is sent only if the running
 * transaction commits, and it carries the least data the screen needs.
 */
interface LiveBoard
{
    /**
     * Announce what happened in the negocio.
     *
     * @param  string  $event  venta.cobrada, venta.anulada, stock.actualizado, fiado.actualizado, reserva.creada or reserva.cancelada
     * @param  array<string, mixed>  $payload
     */
    public function publish(NegocioId $negocioId, string $event, array $payload): void;
}
