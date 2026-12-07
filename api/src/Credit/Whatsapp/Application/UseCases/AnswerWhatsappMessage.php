<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\UseCases;

use DateTimeImmutable;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappCustomers;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappLog;
use Src\Credit\Whatsapp\Application\DTOs\IncomingMessage;
use Src\Credit\Whatsapp\Application\DTOs\WhatsappCustomer;

final readonly class AnswerWhatsappMessage
{
    /** Receive the customers, the log and how many questions a number can ask in an hour. */
    public function __construct(
        private WhatsappCustomers $customers,
        private WhatsappLog $log,
        private int $queriesPerHour,
    ) {}

    /**
     * Take a message of a customer and leave its answer waiting to be sent; answer the id of that message, or null when
     * there is nothing to send. A number that is not registered is not answered at all: the number of the negocio does not talk to strangers. A
     * message that WhatsApp already delivered is not answered again, and a number that asks too much is not answered.
     */
    public function execute(string $negocioId, IncomingMessage $message, DateTimeImmutable $now): ?string
    {
        $customer = $this->customers->findByPhone($message->from);
        $type = $this->typeOf($customer, $message->text);
        $limited = $this->log->incomingSince($message->from, $now->modify('-1 hour')) >= $this->queriesPerHour;

        $stored = $this->log->recordIncoming(
            $negocioId,
            $message->id,
            $message->from,
            $customer?->id,
            $limited ? 'limite' : $type,
            $limited || $customer === null ? 'ignorado' : 'recibido',
        );

        if (! $stored || $limited || $customer === null) {
            return null;
        }

        return $this->log->queueOutgoing($negocioId, $customer->id, $message->from, $type);
    }

    /** SALDO asks for the balance; anything else from a customer gets the list of keywords. */
    private function typeOf(?WhatsappCustomer $customer, string $text): string
    {
        if ($customer === null) {
            return 'desconocido';
        }

        return $this->keyword($text) === 'SALDO' ? 'saldo' : 'ayuda';
    }

    /** The first word of the text, in capitals and without signs: "Saldo, por favor" is SALDO. */
    private function keyword(string $text): string
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $first = $words[0] ?? '';

        return mb_strtoupper(preg_replace('/[^\p{L}]/u', '', $first) ?? '');
    }
}
