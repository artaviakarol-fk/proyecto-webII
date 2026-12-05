<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\DTOs;

/** A message the system has to send, as the log keeps it. */
final readonly class OutgoingMessage
{
    /** Carry the log row: its id, negocio, customer, number, kind and state. */
    public function __construct(
        public string $id,
        public string $negocioId,
        public ?string $customerId,
        public string $phone,
        public string $type,
        public string $status,
    ) {}
}
