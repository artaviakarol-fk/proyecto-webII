<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Domain\Exceptions;

use Src\Shared\Domain\Exceptions\AuthenticationFailedException;

final class InvalidWhatsappWebhookException extends AuthenticationFailedException
{
    /** The notification does not carry the signature that only WhatsApp can make with the secret of the app. */
    public static function create(): self
    {
        return new self('whatsapp.webhook_invalid');
    }
}
