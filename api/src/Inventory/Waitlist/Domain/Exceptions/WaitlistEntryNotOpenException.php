<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

final class WaitlistEntryNotOpenException extends DomainException
{
    /** Build the exception for a place that already left the line. */
    public static function create(): self
    {
        return new self('waitlist.entry_not_open');
    }
}
