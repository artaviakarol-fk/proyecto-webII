<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Infrastructure\Listeners;

use Src\Inventory\Receipts\Infrastructure\Events\MercaderiaRecibida;
use Src\Shared\Domain\Contracts\LiveBoard;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** A delivery changed the stock: the live board is told which products. */
final readonly class PublishReceivedGoods
{
    /** Receive the live board. */
    public function __construct(private LiveBoard $board) {}

    /** Announce the products of the delivery. */
    public function handle(MercaderiaRecibida $event): void
    {
        $this->board->publish(new NegocioId($event->negocioId), 'stock.actualizado', ['producto_ids' => $event->productIds]);
    }
}
