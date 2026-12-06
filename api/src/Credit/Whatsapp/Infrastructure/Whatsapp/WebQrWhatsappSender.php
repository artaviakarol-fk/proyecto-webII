<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Whatsapp;

use Kstmostofa\LaravelWhatsApp\Exceptions\SidecarException;
use Kstmostofa\LaravelWhatsApp\Facades\WhatsApp;
use RuntimeException;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappSender;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingContent;
use Src\Credit\Whatsapp\Application\Support\PhoneDigits;
use Src\Credit\Whatsapp\Application\Support\WhatsappTexts;

/**
 * Sends the messages from the number that was linked with a QR code, through the sidecar of the package
 * kstmostofa/laravel-whatsapp (whatsapp-web.js). There are no templates here: the notice goes as a plain text.
 */
final readonly class WebQrWhatsappSender implements WhatsappSender
{
    /** Send the text, or the notice written as a text, and answer the id of the message. */
    public function send(string $to, OutgoingContent $content): string
    {
        $text = $content->isNotice() ? WhatsappTexts::notice($content->parameters) : (string) $content->text;

        try {
            $response = WhatsApp::web($this->session())->messages()->sendText($this->chatId($to), $text);
        } catch (SidecarException $exception) {
            throw new RuntimeException('WhatsApp (QR) no pudo enviar: '.$exception->getMessage(), 0, $exception);
        }

        $id = $response['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : 'qr-'.bin2hex(random_bytes(6));
    }

    /** The chat of a number: its digits with the country code and the suffix of WhatsApp. */
    private function chatId(string $to): string
    {
        return str_contains($to, '@') ? $to : PhoneDigits::international($to).'@c.us';
    }

    /** The name of the session that was linked. */
    private function session(): string
    {
        $session = config('services.whatsapp.session');

        return is_string($session) && $session !== '' ? $session : 'main';
    }
}
