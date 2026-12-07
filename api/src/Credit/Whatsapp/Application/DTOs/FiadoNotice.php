<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\DTOs;

/** What an automatic notice tells: the movement that was recorded and what the customer owes after it. */
final readonly class FiadoNotice
{
    /** Carry the kind of the movement ("cargo" or "abono"), its amount and the new balance. */
    public function __construct(
        public string $kind,
        public string $amount,
        public string $balance,
    ) {}
}
