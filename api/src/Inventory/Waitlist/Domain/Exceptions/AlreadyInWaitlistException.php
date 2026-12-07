<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

final class AlreadyInWaitlistException extends DomainException
{
    /** Build the exception for a cliente that is already in the line of the product. */
    public static function create(string $product): self
    {
        return new self('waitlist.already_in_line', ['product' => $product]);
    }
}
