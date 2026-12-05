<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Http;

use Src\Credit\Whatsapp\Application\DTOs\IncomingMessage;
use Src\Credit\Whatsapp\Application\Support\PhoneDigits;

/** Reads the texts out of the notification of Meta; anything that is not a text of a customer is left out. */
final class WebhookPayload
{
    /**
     * The texts in the notification, in order.
     *
     * @param  array<mixed>  $payload
     * @return list<IncomingMessage>
     */
    public static function messages(array $payload): array
    {
        $messages = [];

        foreach (self::list($payload['entry'] ?? null) as $entry) {
            foreach (self::list($entry['changes'] ?? null) as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];

                foreach (self::list($value['messages'] ?? null) as $message) {
                    $text = is_array($message['text'] ?? null) ? ($message['text']['body'] ?? null) : null;
                    $id = $message['id'] ?? null;
                    $from = $message['from'] ?? null;

                    if (($message['type'] ?? null) === 'text' && is_string($id) && $id !== '' && is_string($from) && is_string($text)) {
                        $messages[] = new IncomingMessage($id, PhoneDigits::digits($from), $text);
                    }
                }
            }
        }

        return $messages;
    }

    /**
     * The arrays inside a value that should be a list.
     *
     * @return list<array<mixed>>
     */
    private static function list(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_array(...)));
    }
}
