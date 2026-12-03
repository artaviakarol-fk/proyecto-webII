<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\UseCases;

use Src\Credit\Prepaid\Application\DTOs\PrepaidPayment;
use Src\Credit\Prepaid\Domain\Contracts\PrepaidLedger;
use Src\Credit\Prepaid\Domain\Exceptions\InsufficientPrepaidBalanceException;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCharge;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCustomerId;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\Money;

/** The cliente of the request pays a sale with its prepaid balance. */
final readonly class ChargePrepaidPurchase
{
    /** Receive the ports of the negocio, the cliente, the transaction and the ledger. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private TransactionRunner $transaction,
        private PrepaidLedger $ledger,
    ) {}

    /**
     * Take the total of the sale from the balance; it joins the transaction that is running. The balance stays locked
     * from the moment it is read until the compra is written, so two purchases at the same time never read the same
     * balance: the second one waits and then sees what the first one left. If it does not cover the total, nothing is
     * written. The CHECK of the table is the last barrier if this ever failed.
     *
     * @throws InsufficientPrepaidBalanceException
     */
    public function execute(string $saleId, string $total): PrepaidPayment
    {
        $negocioId = $this->context->current();
        $amount = Money::fromDecimal($total);

        return $this->transaction->run(function () use ($negocioId, $saleId, $amount): PrepaidPayment {
            $account = $this->ledger->lockAccountOf($negocioId, new PrepaidCustomerId($this->user->id()));
            $remaining = $account->balanceAfterPaying($amount);
            $this->ledger->recordPurchase($negocioId, new PrepaidCharge($account->id, $saleId, $amount), $this->user->id());

            return new PrepaidPayment($saleId, $amount->toDecimal(), $remaining->toDecimal());
        });
    }
}
