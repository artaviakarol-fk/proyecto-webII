<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\Contracts;

use DateTimeImmutable;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingMessage;

interface WhatsappLog
{
    /** Keep an incoming message; false when WhatsApp had already delivered it, so it is not answered twice. */
    public function recordIncoming(string $negocioId, string $whatsappId, string $phone, ?string $customerId, string $type, string $status): bool;

    /** How many messages a number has written since a moment. */
    public function incomingSince(string $phone, DateTimeImmutable $since): int;

    /** Keep a message to send, waiting in the queue, and answer its id. */
    public function queueOutgoing(string $negocioId, ?string $customerId, string $phone, string $type): string;

    /** A message to send by id. */
    public function find(string $messageId): ?OutgoingMessage;

    /** The message left; WhatsApp answered its id. */
    public function markSent(string $messageId, string $whatsappId): void;

    /** The message could not be sent. */
    public function markFailed(string $messageId, string $error): void;
}
