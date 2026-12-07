<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\UseCases;

use LogicException;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappCustomers;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappLog;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappSender;
use Src\Credit\Whatsapp\Application\DTOs\FiadoNotice;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingContent;
use Src\Credit\Whatsapp\Application\DTOs\WhatsappCustomer;
use Src\Credit\Whatsapp\Application\Support\WhatsappTexts;

final readonly class SendWhatsappMessage
{
    /** Receive the log, the customers and the sender. */
    public function __construct(
        private WhatsappLog $log,
        private WhatsappCustomers $customers,
        private WhatsappSender $sender,
    ) {}

    /**
     * Send a message that waits in the log. The text is made now, with what the customer owes now, and it is sent only
     * once: a message that already left is skipped when the queue tries it again. When WhatsApp fails it throws and the
     * queue tries again later.
     */
    public function execute(string $messageId, ?FiadoNotice $notice): void
    {
        $message = $this->log->find($messageId);

        if ($message === null || $message->status === 'enviado') {
            return;
        }

        $customer = $message->customerId !== null ? $this->customers->find($message->customerId) : null;
        $content = $this->contentOf($message->type, $customer, $notice);

        $this->log->markSent($message->id, $this->sender->send($message->phone, $content));
    }

    /** What each kind of message says. */
    private function contentOf(string $type, ?WhatsappCustomer $customer, ?FiadoNotice $notice): OutgoingContent
    {
        return match (true) {
            $type === 'aviso' && $customer !== null && $notice !== null => OutgoingContent::notice(WhatsappTexts::noticeParameters($customer->name, $notice)),
            $type === 'aviso' => throw new LogicException('El aviso no trae el movimiento ni el cliente.'),
            $type === 'saldo' && $customer !== null => OutgoingContent::text(WhatsappTexts::balance($customer->name, $customer->balance)),
            $type === 'ayuda' => OutgoingContent::text(WhatsappTexts::help()),
            default => OutgoingContent::text(WhatsappTexts::unknown()),
        };
    }
}
