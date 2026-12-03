<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Domain\Entities;

use DateTimeImmutable;
use Src\Inventory\Shared\Domain\ValueObjects\ProductId;
use Src\Inventory\Waitlist\Domain\Exceptions\WaitlistEntryNotOpenException;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistStatus;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** A cliente waiting in the line of a sold-out product, and the offer it gets when units arrive. */
final class WaitlistEntry
{
    /** Most units a cliente can wait for, the same as a reserva can hold. */
    public const int MAX_QUANTITY = 100;

    /** Hold the state of the place in the line. */
    private function __construct(
        public readonly WaitlistEntryId $id,
        public readonly NegocioId $negocioId,
        public readonly ProductId $productId,
        public readonly string $userId,
        public readonly int $quantity,
        public WaitlistStatus $status,
        public ?string $reservationId,
        public ?int $offeredQuantity,
        public ?DateTimeImmutable $offerExpiresAt,
    ) {}

    /** Join the line of a product, waiting for some units. */
    public static function join(WaitlistEntryId $id, NegocioId $negocioId, ProductId $productId, string $userId, int $quantity): self
    {
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw new InvalidValueException('waitlist.quantity_out_of_range', ['max' => self::MAX_QUANTITY]);
        }

        return new self($id, $negocioId, $productId, $userId, $quantity, WaitlistStatus::Waiting, null, null, null);
    }

    /** Rebuild a place read from the storage. */
    public static function reconstitute(
        WaitlistEntryId $id,
        NegocioId $negocioId,
        ProductId $productId,
        string $userId,
        int $quantity,
        WaitlistStatus $status,
        ?string $reservationId,
        ?int $offeredQuantity,
        ?DateTimeImmutable $offerExpiresAt,
    ): self {
        return new self($id, $negocioId, $productId, $userId, $quantity, $status, $reservationId, $offeredQuantity, $offerExpiresAt);
    }

    /** Units arrived: some of them, at most what the cliente asked for, are held for it until the offer expires. */
    public function offer(string $reservationId, int $units, DateTimeImmutable $expiresAt): void
    {
        if ($this->status !== WaitlistStatus::Waiting || $units < 1 || $units > $this->quantity) {
            throw WaitlistEntryNotOpenException::create();
        }

        $this->status = WaitlistStatus::Offered;
        $this->reservationId = $reservationId;
        $this->offeredQuantity = $units;
        $this->offerExpiresAt = $expiresAt;
    }

    /** The cliente paid what was offered. */
    public function serve(): void
    {
        $this->assertOffered();
        $this->status = WaitlistStatus::Served;
    }

    /** The offer ran out without a payment. */
    public function expire(): void
    {
        $this->assertOffered();
        $this->status = WaitlistStatus::Expired;
    }

    /** The cliente leaves the line, while waiting or with an offer it no longer wants. */
    public function leave(): void
    {
        if (! $this->isOpen()) {
            throw WaitlistEntryNotOpenException::create();
        }

        $this->status = WaitlistStatus::Cancelled;
    }

    /** Tell whether the cliente is still in the line: waiting or with an offer. */
    public function isOpen(): bool
    {
        return in_array($this->status, [WaitlistStatus::Waiting, WaitlistStatus::Offered], true);
    }

    /** Only an offered place can be served or expire. */
    private function assertOffered(): void
    {
        if ($this->status !== WaitlistStatus::Offered) {
            throw WaitlistEntryNotOpenException::create();
        }
    }
}
