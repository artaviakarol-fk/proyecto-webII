<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Whatsapp;

use Kstmostofa\LaravelWhatsApp\Exceptions\CloudApiException;
use Kstmostofa\LaravelWhatsApp\Facades\WhatsApp;
use RuntimeException;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappSender;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingContent;

/** Sends the messages with the WhatsApp Business Cloud API of Meta, through the package kstmostofa/laravel-whatsapp. */
final readonly class CloudApiWhatsappSender implements WhatsappSender
{
    /** Send the text, or the template of the notice, and answer the id of the message that Meta gives. */
    public function send(string $to, OutgoingContent $content): string
    {
        if ($this->setting('token') === '' || $this->setting('phone_number_id') === '') {
            throw new RuntimeException('WhatsApp no está configurado: faltan WHATSAPP_TOKEN o WHATSAPP_PHONE_NUMBER_ID.');
        }

        try {
            $response = $content->isNotice()
                ? WhatsApp::messages()->sendTemplate($to, $this->setting('notice_template'), $this->setting('notice_language'), [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $value): array => ['type' => 'text', 'text' => $value], $content->parameters),
                ]])
                : WhatsApp::messages()->sendText($to, (string) $content->text);
        } catch (CloudApiException $exception) {
            throw $this->failure($exception);
        }

        $id = $response['messages'][0]['id'] ?? null;

        if (! is_string($id) || $id === '') {
            throw new RuntimeException('WhatsApp no devolvió el id del mensaje.');
        }

        return $id;
    }

    /** Fail with what Meta said, so the log keeps the reason; the token never goes in the message. */
    private function failure(CloudApiException $exception): RuntimeException
    {
        $code = $exception->metaErrorCode();

        return new RuntimeException(sprintf(
            'WhatsApp respondió %d%s: %s.',
            $exception->getCode(),
            $code !== null ? ' (código '.$code.')' : '',
            $exception->getMessage(),
        ), 0, $exception);
    }

    /** A setting of services.whatsapp as text. */
    private function setting(string $key): string
    {
        $value = config('services.whatsapp.'.$key);

        return is_string($value) ? $value : '';
    }
}
