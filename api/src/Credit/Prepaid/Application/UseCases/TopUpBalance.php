<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\UseCases;

use DateTimeImmutable;
use Src\Credit\Prepaid\Application\Contracts\PrepaidCustomers;
use Src\Credit\Prepaid\Application\DTOs\TopUpReceipt;
use Src\Credit\Prepaid\Domain\Contracts\PrepaidLedger;
use Src\Credit\Prepaid\Domain\Exceptions\PrepaidCustomerNotFoundException;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCustomerId;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\ValueObjects\Money;

/** US-401: the cliente pays in cash at the register and the cashier loads that amount into its prepaid balance. */
final readonly class TopUpBalance
{
    /** Receive the ports of the negocio, the cashier, the transaction, the clientes and the ledger. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private TransactionRunner $transaction,
        private PrepaidCustomers $customers,
        private PrepaidLedger $ledger,
    ) {}

    /**
     * Find the cliente by its email and add the recarga in one transaction. The balance is locked first, so a recarga
     * and a purchase of the same cliente at the same time see the balance one after the other.
     *
     * @throws PrepaidCustomerNotFoundException when the email is not an active cliente of the negocio
     */
    public function execute(string $email, string $amount, DateTimeImmutable $at): TopUpReceipt
    {
        $negocioId = $this->context->current();
        $customer = $this->customers->findActiveByEmail($negocioId, $email) ?? throw PrepaidCustomerNotFoundException::create();
        $money = Money::fromDecimal($amount);

        return $this->transaction->run(function () use ($negocioId, $customer, $money, $at): TopUpReceipt {
            $account = $this->ledger->lockAccountOf($negocioId, new PrepaidCustomerId($customer->id));
            $movementId = $this->ledger->recordTopUp($negocioId, $account, $money, $this->user->id(), $at);

            return new TopUpReceipt(
                $movementId,
                $customer,
                $money->toDecimal(),
                $account->balance->toDecimal(),
                $account->balance->plus($money)->toDecimal(),
                $at->format(DATE_ATOM),
            );
        });
    }
}
