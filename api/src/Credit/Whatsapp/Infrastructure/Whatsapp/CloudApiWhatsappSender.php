<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Whatsapp;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappSender;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingContent;

/** Sends the messages with the WhatsApp Business Cloud API of Meta, called directly with the HTTP client of Laravel. */
final readonly class CloudApiWhatsappSender implements WhatsappSender
{
    /** Seconds to wait for Meta. */
    private const int TIMEOUT = 10;

    /** Send the text, or the template of the notice, and answer the id of the message that Meta gives. */
    public function send(string $to, OutgoingContent $content): string
    {
        $token = $this->setting('token');
        $phoneNumberId = $this->setting('phone_number_id');

        if ($token === '' || $phoneNumberId === '') {
            throw new RuntimeException('WhatsApp no está configurado: faltan WHATSAPP_TOKEN o WHATSAPP_PHONE_NUMBER_ID.');
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(self::TIMEOUT)
            ->post($this->setting('base_url').'/'.$phoneNumberId.'/messages', $this->body($to, $content));

        $this->ensure($response);
        $id = $response->json('messages.0.id');

        if (! is_string($id) || $id === '') {
            throw new RuntimeException('WhatsApp no devolvió el id del mensaje.');
        }

        return $id;
    }

    /**
     * The body of the request: a text, or the template of the notice with its values.
     *
     * @return array<string, mixed>
     */
    private function body(string $to, OutgoingContent $content): array
    {
        $body = ['messaging_product' => 'whatsapp', 'to' => $to];

        if (! $content->isNotice()) {
            return [...$body, 'type' => 'text', 'text' => ['body' => (string) $content->text]];
        }

        return [
            ...$body,
            'type' => 'template',
            'template' => [
                'name' => $this->setting('notice_template'),
                'language' => ['code' => $this->setting('notice_language')],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $value): array => ['type' => 'text', 'text' => $value], $content->parameters),
                ]],
            ],
        ];
    }

    /** Fail with what Meta said, so the log keeps the reason; the token never goes in the message. */
    private function ensure(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $code = $response->json('error.code');
        $message = $response->json('error.message');

        throw new RuntimeException(sprintf(
            'WhatsApp respondió %d%s%s.',
            $response->status(),
            is_scalar($code) ? ' (código '.$code.')' : '',
            is_string($message) ? ': '.$message : '',
        ));
    }

    /** A setting of services.whatsapp as text. */
    private function setting(string $key): string
    {
        $value = config('services.whatsapp.'.$key);

        return is_string($value) ? $value : '';
    }
}
