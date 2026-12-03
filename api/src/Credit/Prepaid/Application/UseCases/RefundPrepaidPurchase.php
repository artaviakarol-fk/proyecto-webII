<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\UseCases;

use Src\Credit\Prepaid\Domain\Contracts\PrepaidLedger;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/** A cancelled sale that was paid with the balance gives its total back to the cliente. */
final readonly class RefundPrepaidPurchase
{
    /** Receive the ports of the negocio, the user who cancels, the transaction and the ledger. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private TransactionRunner $transaction,
        private PrepaidLedger $ledger,
    ) {}

    /** Give back the compra of the sale, if it had one and it was not given back already; it joins the cancellation. */
    public function execute(string $saleId): void
    {
        $negocioId = $this->context->current();

        $this->transaction->run(function () use ($negocioId, $saleId): void {
            $charge = $this->ledger->pendingPurchaseOf($negocioId, $saleId);

            if ($charge === null) {
                return;
            }

            $this->ledger->lockAccount($negocioId, $charge->accountId);
            $this->ledger->recordRefund($negocioId, $charge, $this->user->id());
        });
    }
}
