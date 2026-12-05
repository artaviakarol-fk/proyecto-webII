<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\UseCases;

use Src\Credit\Whatsapp\Application\Contracts\WhatsappCustomers;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappLog;
use Src\Credit\Whatsapp\Application\DTOs\FiadoNotice;
use Src\Credit\Whatsapp\Application\DTOs\QueuedNotice;
use Src\Credit\Whatsapp\Application\Support\PhoneDigits;

final readonly class QueueFiadoNotice
{
    /** Receive the customers and the log. */
    public function __construct(
        private WhatsappCustomers $customers,
        private WhatsappLog $log,
    ) {}

    /**
     * What a customer owes changed: leave the notice waiting to be sent, with the amount of the movement and the new
     * balance. A customer without a number gets none, and nothing is written to anybody else.
     */
    public function execute(string $negocioId, string $customerId, string $balance): ?QueuedNotice
    {
        $customer = $this->customers->find($customerId);
        $movement = $this->customers->lastMovement($customerId);

        if ($customer === null || $customer->phone === null || trim($customer->phone) === '' || $movement === null) {
            return null;
        }

        $messageId = $this->log->queueOutgoing($negocioId, $customer->id, PhoneDigits::international($customer->phone), 'aviso');

        return new QueuedNotice($messageId, new FiadoNotice($movement->kind, $movement->amount, $balance));
    }
}
