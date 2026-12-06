<?php

declare(strict_types=1);

namespace Tests\Support;

use Kstmostofa\LaravelWhatsApp\Client\CloudClient;
use Kstmostofa\LaravelWhatsApp\Exceptions\CloudApiException;

/** Stands in for the Cloud API client of the package: it records what would go to Meta and can make Meta refuse. */
final class FakeCloudClient extends CloudClient
{
    /** @var list<array<string, mixed>> the JSON bodies that would have been sent, in order */
    public array $sent = [];

    /** When set, Meta refuses with it instead of accepting the message. */
    public ?CloudApiException $refusal = null;

    public function __construct()
    {
        parent::__construct('graph.facebook.com', 'v27.0', 'token-de-prueba', '1467950019741243');
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $options = []): array
    {
        if ($this->refusal !== null) {
            throw $this->refusal;
        }

        /** @var array<string, mixed> $body */
        $body = $options['json'] ?? [];
        $this->sent[] = $body;

        return ['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.SALIDA']]];
    }
}
