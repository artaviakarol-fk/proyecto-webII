<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Domain\Exceptions;

use Src\Credit\Prepaid\Domain\ValueObjects\Colones;
use Src\Shared\Domain\Exceptions\DomainException;
use Src\Shared\Domain\ValueObjects\Money;

final class InsufficientPrepaidBalanceException extends DomainException
{
    /** Build the exception with the total of the purchase and the balance the cliente has. */
    public static function create(Money $total, Money $balance): self
    {
        return new self('prepaid.insufficient_balance', [
            'total' => Colones::format($total),
            'balance' => Colones::format($balance),
        ]);
    }
}
