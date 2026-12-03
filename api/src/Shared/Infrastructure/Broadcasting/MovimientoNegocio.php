<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Broadcasting;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Something that happened in a negocio, sent through Reverb to the private channel of its staff. It goes out through
 * the queue and only after the transaction commits, so a rolled-back sale is never announced and a request never waits
 * for Reverb.
 */
final class MovimientoNegocio implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    /**
     * Hold the negocio, the name of the event and what the screen needs to know.
     *
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $negocioId,
        public readonly string $event,
        public readonly array $payload,
    ) {}

    /**
     * The private channel of the staff of the negocio.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('negocio.'.$this->negocioId)];
    }

    /** The name the screen listens to, such as "venta.cobrada". */
    public function broadcastAs(): string
    {
        return $this->event;
    }

    /**
     * What travels: only the data of the event.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
