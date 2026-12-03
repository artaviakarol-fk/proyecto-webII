<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\DTOs;

/** A cliente of the negocio as the prepaid balance needs it: who it is and how to tell it apart. */
final readonly class PrepaidCustomer
{
    /** Hold plain data. */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
    ) {}
}
