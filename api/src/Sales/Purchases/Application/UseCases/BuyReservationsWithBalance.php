<?php

declare(strict_types=1);

namespace Src\Sales\Purchases\Application\UseCases;

use DateTimeImmutable;
use Src\Credit\Prepaid\Application\DTOs\PrepaidPayment;
use Src\Sales\Purchases\Application\Contracts\CartReservations;
use Src\Sales\Purchases\Application\Contracts\PurchaseBalance;
use Src\Sales\Purchases\Domain\Exceptions\NoReservationsToBuyException;
use Src\Sales\Sales\Application\UseCases\OpenSale;
use Src\Sales\Sales\Application\UseCases\PaySale;
use Src\Sales\Sales\Domain\Entities\Sale;
use Src\Shared\Domain\Contracts\TransactionRunner;

final readonly class BuyReservationsWithBalance
{
    /** Receive the transaction, the reservas of the cliente, the sales and the prepaid balance. */
    public function __construct(
        private TransactionRunner $transaction,
        private CartReservations $cart,
        private OpenSale $openSale,
        private PaySale $paySale,
        private PurchaseBalance $balance,
    ) {}

    /**
     * Turn what the cliente reserved into a sale paid with its prepaid balance, all in one transaction: the reservas are
     * taken, the sale takes its units out of the stock, the balance pays the total and the sale is closed as paid. If
     * any step fails (not enough stock, liquor without id number, the balance does not cover the total) nothing is kept
     * and the reservas stay active, so the cliente can pay in another way.
     *
     * @throws NoReservationsToBuyException when the cliente holds no active reserva
     */
    public function execute(?string $buyerIdNumber, DateTimeImmutable $now): PrepaidPayment
    {
        return $this->transaction->run(function () use ($buyerIdNumber, $now): PrepaidPayment {
            $lines = $this->cart->claim($now);

            if ($lines === []) {
                throw NoReservationsToBuyException::create();
            }

            $sale = $this->openSale->execute($lines, $buyerIdNumber);
            $payment = $this->balance->charge($sale->id, $sale->total);
            $this->paySale->execute($sale->id, Sale::PREPAID);

            return $payment;
        });
    }
}
