<?php

declare(strict_types=1);

namespace Src\Sales\Sales\Domain\Entities;

use Src\Sales\Sales\Domain\Exceptions\InvalidSaleStateException;
use Src\Sales\Sales\Domain\ValueObjects\BuyerIdNumber;
use Src\Sales\Sales\Domain\ValueObjects\SaleId;
use Src\Sales\Sales\Domain\ValueObjects\SaleLine;
use Src\Sales\Sales\Domain\ValueObjects\SaleStatus;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\Money;
use Src\Shared\Domain\ValueObjects\NegocioId;

final class Sale
{
    /** The way of paying that needs no provider. */
    public const string CASH = 'efectivo';

    /** The way of closing a sale that charges its total to what a customer owes. */
    public const string FIADO = 'fiado';

    /** The way of paying that takes the total from the prepaid balance of the cliente who bought. */
    public const string PREPAID = 'saldo';

    /** The ways a sale can be paid: in cash at the register, through a payment provider, on fiado or with the balance. */
    public const array PAYMENT_METHODS = [self::CASH, 'tarjeta', 'sinpe_movil', self::FIADO, self::PREPAID];

    /** The ways of paying that a payment provider can take, or that the register can record with a reference. */
    public const array REFERENCED_METHODS = ['tarjeta', 'sinpe_movil'];

    /** The payment went through a payment provider, which holds the proof. */
    public const string PROVIDER_ORIGIN = 'pasarela';

    /** The payment was taken at the register: cash, fiado, the datáfono or a SINPE transfer received. */
    public const string REGISTER_ORIGIN = 'caja';

    /** The longest reference (authorization or voucher number) a sale keeps. */
    public const int MAX_REFERENCE_LENGTH = 60;

    /**
     * Hold a sale paid in cash or through a provider: who sold it, what was sold, who bought it when it is known and the stage it is in.
     *
     * @param  list<SaleLine>  $lines
     */
    private function __construct(
        public readonly SaleId $id,
        public readonly NegocioId $negocioId,
        public readonly string $cashierId,
        public private(set) SaleStatus $status,
        public private(set) array $lines,
        public private(set) ?BuyerIdNumber $buyer,
        public private(set) string $paymentMethod = self::CASH,
        public private(set) ?string $paymentReference = null,
    ) {}

    /**
     * Open a sale; it needs at least one line, a product cannot appear twice and liquor needs the buyer's id number.
     *
     * @param  list<SaleLine>  $lines
     */
    public static function open(SaleId $id, NegocioId $negocioId, string $cashierId, array $lines, ?BuyerIdNumber $buyer = null): self
    {
        self::guardLines($lines, $buyer);

        return new self($id, $negocioId, $cashierId, SaleStatus::Open, $lines, $buyer);
    }

    /**
     * Rebuild a sale from its stored state.
     *
     * @param  list<SaleLine>  $lines
     */
    public static function reconstitute(SaleId $id, NegocioId $negocioId, string $cashierId, SaleStatus $status, array $lines, ?BuyerIdNumber $buyer = null, string $paymentMethod = self::CASH, ?string $paymentReference = null): self
    {
        return new self($id, $negocioId, $cashierId, $status, $lines, $buyer, $paymentMethod, $paymentReference);
    }

    /** Tell where a payment was taken: with a reference it was recorded at the register, a card or SINPE payment without one went through a provider. */
    public static function originOf(string $method, ?string $reference): string
    {
        return in_array($method, self::REFERENCED_METHODS, true) && $reference === null
            ? self::PROVIDER_ORIGIN
            : self::REGISTER_ORIGIN;
    }

    /** The sum of the lines. */
    public function total(): Money
    {
        return array_reduce(
            $this->lines,
            fn (Money $total, SaleLine $line): Money => $total->plus($line->subtotal()),
            new Money(0),
        );
    }

    /**
     * Replace the lines while the sale is still open; without a new buyer, the one already registered stays.
     *
     * @param  list<SaleLine>  $lines
     */
    public function revise(array $lines, ?BuyerIdNumber $buyer = null): void
    {
        $this->assertOpen();
        $buyer ??= $this->buyer;
        self::guardLines($lines, $buyer);

        $this->lines = $lines;
        $this->buyer = $buyer;
    }

    /**
     * Close the sale as paid, in cash unless a provider took the payment.
     *
     * A card or SINPE payment recorded at the register carries its reference (the authorization or voucher number);
     * any other way of paying carries none.
     */
    public function pay(string $method = self::CASH, ?string $reference = null): void
    {
        $this->assertOpen();

        if (! in_array($method, self::PAYMENT_METHODS, true)) {
            throw new InvalidValueException('sales.payment_method_invalid');
        }

        $reference = $reference === null ? null : trim($reference);

        if ($reference !== null && ($reference === '' || mb_strlen($reference) > self::MAX_REFERENCE_LENGTH || ! in_array($method, self::REFERENCED_METHODS, true))) {
            throw new InvalidValueException('sales.payment_reference_invalid');
        }

        $this->status = SaleStatus::Paid;
        $this->paymentMethod = $method;
        $this->paymentReference = $reference;
    }

    /**
     * The products the sale takes units of, so the screens can show their new stock.
     *
     * @return list<string>
     */
    public function productIds(): array
    {
        return array_map(fn (SaleLine $line): string => $line->productId->value, $this->lines);
    }

    /** Tell whether the sale was closed on fiado, so its total is part of what a customer owes. */
    public function isOnFiado(): bool
    {
        return $this->status === SaleStatus::Paid && $this->paymentMethod === self::FIADO;
    }

    /** Tell whether the sale was paid with the prepaid balance, so cancelling it gives the total back to the cliente. */
    public function isPaidWithBalance(): bool
    {
        return $this->status === SaleStatus::Paid && $this->paymentMethod === self::PREPAID;
    }

    /** Cancel an open or paid sale; its units go back to the stock. */
    public function cancel(): void
    {
        if ($this->status === SaleStatus::Cancelled) {
            throw InvalidSaleStateException::alreadyCancelled();
        }

        $this->status = SaleStatus::Cancelled;
    }

    /** Only an open sale can change or be paid. */
    private function assertOpen(): void
    {
        if ($this->status !== SaleStatus::Open) {
            throw InvalidSaleStateException::notOpen();
        }
    }

    /**
     * A sale needs lines, each product goes in one line only, and a sale with liquor needs the buyer's id number.
     *
     * @param  list<SaleLine>  $lines
     */
    private static function guardLines(array $lines, ?BuyerIdNumber $buyer): void
    {
        if ($lines === []) {
            throw new InvalidValueException('sales.sale_without_lines');
        }

        $products = array_map(fn (SaleLine $line): string => $line->productId->value, $lines);

        if (count($products) !== count(array_unique($products))) {
            throw new InvalidValueException('sales.duplicate_product');
        }

        if ($buyer === null && array_any($lines, fn (SaleLine $line): bool => $line->liquor)) {
            throw new InvalidValueException('sales.buyer_id_required_for_liquor');
        }
    }
}
