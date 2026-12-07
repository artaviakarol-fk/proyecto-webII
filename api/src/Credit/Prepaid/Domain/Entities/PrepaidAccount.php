<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Domain\Entities;

use Src\Credit\Prepaid\Domain\Exceptions\InsufficientPrepaidBalanceException;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidAccountId;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCustomerId;
use Src\Shared\Domain\ValueObjects\Money;

/**
 * The prepaid balance of one cliente, as it was read with its row locked. It never changes the balance itself: the
 * ledger does, one movement at a time, and the database keeps the balance as their sum.
 */
final readonly class PrepaidAccount
{
    /** Hold the account, its cliente and the balance it has now. */
    public function __construct(
        public PrepaidAccountId $id,
        public PrepaidCustomerId $customerId,
        public Money $balance,
    ) {}

    /**
     * Refuse a purchase that the balance does not cover; a purchase that uses the exact balance fits.
     *
     * @throws InsufficientPrepaidBalanceException
     */
    public function assertCovers(Money $total): void
    {
        if ($total->cents > $this->balance->cents) {
            throw InsufficientPrepaidBalanceException::create($total, $this->balance);
        }
    }

    /** The balance that remains after paying the total. */
    public function balanceAfterPaying(Money $total): Money
    {
        $this->assertCovers($total);

        return new Money($this->balance->cents - $total->cents);
    }
}
