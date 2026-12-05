<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\DTOs;

/** The last movement of fiado of a customer: a charge (a sale on credit) or an abono (a payment). */
final readonly class FiadoMovement
{
    /** Carry the kind ("cargo" or "abono") and the amount as an exact decimal string. */
    public function __construct(
        public string $kind,
        public string $amount,
    ) {}
}
