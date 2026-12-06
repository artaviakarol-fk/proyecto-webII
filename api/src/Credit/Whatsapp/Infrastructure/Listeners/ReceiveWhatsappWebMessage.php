<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Listeners;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Kstmostofa\LaravelWhatsApp\Events\Web\MessageReceived;
use Kstmostofa\LaravelWhatsApp\Exceptions\SidecarException;
use Kstmostofa\LaravelWhatsApp\Facades\WhatsApp;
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
            || $from === null || ! (str_ends_with($from, '@c.us') || str_ends_with($from, '@lid'))
            || $text === null || trim($text) === ''
            || ! is_string($negocioId) || $negocioId === '') {
            // Only the kind of chat and message, never the number or the text: it tells why a message was not answered.
            Log::info('whatsapp.web.ignored', [
                'chat' => $from === null ? null : substr($from, (int) strrpos($from, '@')),
                'type' => $event->type(),
                'from_me' => $event->fromMe(),
                'driver' => config('services.whatsapp.driver'),
                'negocio_set' => is_string($negocioId) && $negocioId !== '',
            ]);

            return;
        }

        $phone = str_ends_with($from, '@lid') ? $this->phoneOfLid($event->sessionId, $from) : $from;

        if ($phone === null) {
            Log::info('whatsapp.web.lid_unresolved');

            return;
        }

        $message = new IncomingMessage($event->messageId() ?? (string) Str::uuid(), PhoneDigits::digits($phone), $text);
        $now = CarbonImmutable::now()->toDateTimeImmutable();

        $messageId = $this->transaction->run($negocioId, fn (): ?string => $this->answer->execute($negocioId, $message, $now));

        if ($messageId !== null) {
            EnviarWhatsApp::dispatch($messageId, $negocioId);
        }
    }

    /** WhatsApp may hide the number behind an internal id (`@lid`); the contact of the session knows the real one. */
    private function phoneOfLid(string $session, string $lid): ?string
    {
        try {
            $contact = WhatsApp::web($session)->contacts()->get($lid);
        } catch (SidecarException) {
            return null;
        }

        $user = $contact['id']['user'] ?? null;

        return is_string($user) && $user !== '' ? $user : null;
    }
}
