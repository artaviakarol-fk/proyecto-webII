<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Src\Credit\Whatsapp\Application\UseCases\AnswerWhatsappMessage;
use Src\Credit\Whatsapp\Domain\Exceptions\InvalidWhatsappWebhookException;
use Src\Credit\Whatsapp\Infrastructure\Http\WebhookPayload;
use Src\Credit\Whatsapp\Infrastructure\Jobs\EnviarWhatsApp;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;

final readonly class WhatsappWebhookController
{
    /**
     * Confirm the address when Meta asks for it while the webhook is set up.
     *
     * Meta sends the token that was agreed and a challenge; the challenge is answered only when the token is the one
     * of the system. 403 otherwise.
     */
    public function verify(Request $request): Response
    {
        $expected = config('services.whatsapp.verify_token');
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));
        $mode = $request->query('hub_mode', $request->query('hub.mode'));

        $valid = $mode === 'subscribe'
            && is_string($expected) && $expected !== ''
            && is_string($token) && hash_equals($expected, $token)
            && is_string($challenge);

        return $valid ? response((string) $challenge, 200, ['Content-Type' => 'text/plain']) : response('', 403);
    }

    /**
     * Receive the messages of the customers.
     *
     * The notification is accepted only when it carries the signature that Meta makes with the secret of the app (401
     * otherwise). Each message is answered once: Meta may deliver the same one again and it does nothing the second
     * time. The answer waits in the queue; Meta always gets 200 once the notification is proved, so it does not insist.
     */
    public function receive(Request $request, NegocioTransaction $transaction, AnswerWhatsappMessage $answer): Response
    {
        $this->assertSigned($request);

        $negocioId = config('services.whatsapp.negocio_id');
        $payload = json_decode($request->getContent(), true);

        if (! is_string($negocioId) || $negocioId === '' || ! is_array($payload)) {
            return response()->noContent();
        }

        $now = CarbonImmutable::now()->toDateTimeImmutable();

        foreach (WebhookPayload::messages($payload) as $message) {
            $messageId = $transaction->run($negocioId, fn (): ?string => $answer->execute($negocioId, $message, $now));

            if ($messageId !== null) {
                EnviarWhatsApp::dispatch($messageId, $negocioId);
            }
        }

        return response()->noContent();
    }

    /** The signature is "sha256=" and the HMAC of the exact body with the secret of the app. */
    private function assertSigned(Request $request): void
    {
        $secret = config('services.whatsapp.app_secret');
        $signature = $request->header('X-Hub-Signature-256');

        if (! is_string($secret) || $secret === '' || ! is_string($signature)) {
            throw InvalidWhatsappWebhookException::create();
        }

        if (! hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature)) {
            throw InvalidWhatsappWebhookException::create();
        }
    }
}
