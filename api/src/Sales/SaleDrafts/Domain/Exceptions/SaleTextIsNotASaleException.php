<?php

declare(strict_types=1);

namespace Src\Sales\SaleDrafts\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\InvalidValueException;

/** The provider understood the text, but it mentions no product ("hola"): the cashier has to write the sale again. */
final class SaleTextIsNotASaleException extends InvalidValueException
{
    /** The text mentions no product to sell. */
    public static function noProducts(): self
    {
        return new self('sales.ai_not_a_sale');
    }
}
