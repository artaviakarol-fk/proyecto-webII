<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\NotFoundException;

final class WaitlistEntryNotFoundException extends NotFoundException
{
    /** Build the exception for a place that is not of the cliente or does not exist. */
    public static function create(): self
    {
        return new self('waitlist.entry_not_found');
    }
}
