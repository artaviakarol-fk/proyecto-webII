<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\DomainException;

final class ProductNotSoldOutException extends DomainException
{
    /** Build the exception for a product that still has units to reserve. */
    public static function create(string $product, int $available): self
    {
        return new self('waitlist.product_available', ['product' => $product, 'available' => $available]);
    }
}
