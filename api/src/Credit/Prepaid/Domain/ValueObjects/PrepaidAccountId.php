<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Domain\ValueObjects;

use Src\Shared\Domain\ValueObjects\Identifier;

/** The row that holds the prepaid balance of one cliente. */
final readonly class PrepaidAccountId extends Identifier {}
