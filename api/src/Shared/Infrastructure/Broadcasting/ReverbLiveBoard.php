<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Broadcasting;

use Illuminate\Contracts\Events\Dispatcher;
use Src\Shared\Domain\Contracts\LiveBoard;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Announces the movements of a negocio with a broadcast event that Reverb delivers to its staff. */
final readonly class ReverbLiveBoard implements LiveBoard
{
    /** Receive the event dispatcher of the framework. */
    public function __construct(private Dispatcher $events) {}

    /** Dispatch the broadcast event; it waits for the transaction to commit. */
    public function publish(NegocioId $negocioId, string $event, array $payload): void
    {
        $this->events->dispatch(new MovimientoNegocio($negocioId->value, $event, $payload));
    }
}
