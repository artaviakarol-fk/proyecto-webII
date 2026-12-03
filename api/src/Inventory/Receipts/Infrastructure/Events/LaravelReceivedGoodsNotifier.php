<?php

declare(strict_types=1);

namespace Src\Inventory\Receipts\Infrastructure\Events;

use Illuminate\Contracts\Events\Dispatcher;
use Src\Inventory\Receipts\Application\Contracts\ReceivedGoodsNotifier;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Announces a delivery with a Laravel event; its listeners run in the same transaction as the delivery. */
final readonly class LaravelReceivedGoodsNotifier implements ReceivedGoodsNotifier
{
    /** Receive the event dispatcher of the framework. */
    public function __construct(private Dispatcher $events) {}

    /** Dispatch MercaderiaRecibida. */
    public function received(NegocioId $negocioId, array $productIds): void
    {
        $this->events->dispatch(new MercaderiaRecibida($negocioId->value, $productIds));
    }
}
