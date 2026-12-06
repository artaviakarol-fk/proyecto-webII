<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Listeners;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Kstmostofa\LaravelWhatsApp\Events\Web\MessageReceived;
use Src\Credit\Whatsapp\Application\DTOs\IncomingMessage;
use Src\Credit\Whatsapp\Application\Support\PhoneDigits;
use Src\Credit\Whatsapp\Application\UseCases\AnswerWhatsappMessage;
use Src\Credit\Whatsapp\Infrastructure\Jobs\EnviarWhatsApp;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;

/**
 * Answers the texts that the customers write to the number linked with a QR code. The package announces each message
 * (`whatsapp:web:listen`); only the texts of a person to the number are taken: not groups, statuses, media or the
 * messages the number sent itself. The answer waits in the queue, like the one of the webhook of Meta.
 */
final readonly class ReceiveWhatsappWebMessage
{
    public function __construct(private NegocioTransaction $transaction, private AnswerWhatsappMessage $answer) {}

    /** Answer the message when it is a text of a person and the negocio of WhatsApp is set. */
    public function handle(MessageReceived $event): void
    {
        $negocioId = config('services.whatsapp.negocio_id');
        $from = $event->from();
        $text = $event->body();

        if (config('services.whatsapp.driver') !== 'web'
            || $event->fromMe()
            || $event->type() !== 'chat'
            || $from === null || ! str_ends_with($from, '@c.us')
            || $text === null || trim($text) === ''
            || ! is_string($negocioId) || $negocioId === '') {
            return;
        }

        $message = new IncomingMessage($event->messageId() ?? (string) Str::uuid(), PhoneDigits::digits($from), $text);
        $now = CarbonImmutable::now()->toDateTimeImmutable();

        $messageId = $this->transaction->run($negocioId, fn (): ?string => $this->answer->execute($negocioId, $message, $now));

        if ($messageId !== null) {
            EnviarWhatsApp::dispatch($messageId, $negocioId);
        }
    }
}
