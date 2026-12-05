<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\DTOs;

/** A text that a customer wrote to the WhatsApp number of the negocio. */
final readonly class IncomingMessage
{
    /** Carry the id WhatsApp gave the message, the number it came from and its text. */
    public function __construct(
        public string $id,
        public string $from,
        public string $text,
    ) {}
}
