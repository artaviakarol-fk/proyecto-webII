<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Infrastructure\Listeners;

use Src\Credit\Customers\Infrastructure\Events\SaldoFiadoActualizado;
use Src\Shared\Domain\Contracts\LiveBoard;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** What a customer owes changed (a sale on fiado, an abono, a cancellation): the live board is told. */
final readonly class PublishFiadoBalance
{
    /** Receive the live board. */
    public function __construct(private LiveBoard $board) {}

    /** Announce the customer and what it owes now. */
    public function handle(SaldoFiadoActualizado $event): void
    {
        $this->board->publish(new NegocioId($event->negocioId), 'fiado.actualizado', ['cliente_id' => $event->customerId, 'saldo' => (float) $event->balance]);
    }
}
