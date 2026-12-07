<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Domain\ValueObjects;

use Src\Shared\Domain\ValueObjects\Identifier;

/** The account of a cliente (a user with the cliente role) that owns a prepaid balance. */
final readonly class PrepaidCustomerId extends Identifier {}
