<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\DTOs;

/** A place of the cliente in the line of a product, as the cliente sees it. */
final readonly class WaitlistEntryDetails
{
    /** Hold plain data; the position is 1 for the first one waiting and null once the place has an offer or closed. */
    public function __construct(
        public string $id,
        public string $productId,
        public string $productName,
        public int $quantity,
        public string $status,
        public ?int $position,
        public ?int $offeredQuantity,
        public ?string $offerExpiresAt,
        public string $joinedAt,
    ) {}
}
