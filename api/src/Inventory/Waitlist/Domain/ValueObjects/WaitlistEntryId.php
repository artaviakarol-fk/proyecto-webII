<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Domain\ValueObjects;

use Src\Shared\Domain\ValueObjects\Identifier;

/** A place of a cliente in the line of a product. */
final readonly class WaitlistEntryId extends Identifier {}
