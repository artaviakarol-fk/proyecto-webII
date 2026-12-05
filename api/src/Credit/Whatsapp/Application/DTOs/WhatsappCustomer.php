<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\DTOs;

/** A customer with fiado, as WhatsApp needs to know them: who they are, where to write and what they owe. */
final readonly class WhatsappCustomer
{
    /** Carry the balance as an exact decimal string, such as "12500.00". */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $phone,
        public string $balance,
    ) {}
}
