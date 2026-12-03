<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\NotFoundException;

final class PrepaidCustomerNotFoundException extends NotFoundException
{
    /** Build the exception for an email that is not an active cliente of the negocio. */
    public static function create(): self
    {
        return new self('prepaid.customer_not_found');
    }
}
