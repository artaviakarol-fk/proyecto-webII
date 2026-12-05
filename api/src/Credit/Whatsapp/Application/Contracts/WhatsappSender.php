<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\Contracts;

use Src\Credit\Whatsapp\Application\DTOs\OutgoingContent;

interface WhatsappSender
{
    /**
     * Send a message to a number and answer the id WhatsApp gave it. It throws when WhatsApp does not accept it, so the
     * queue tries again.
     */
    public function send(string $to, OutgoingContent $content): string;
}
