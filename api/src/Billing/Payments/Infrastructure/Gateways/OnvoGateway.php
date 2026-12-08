<?php

declare(strict_types=1);

namespace Src\Billing\Payments\Infrastructure\Gateways;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Src\Billing\Payments\Application\Contracts\PaymentGateway;
use Src\Billing\Payments\Domain\Exceptions\GatewayUnavailableException;
use Src\Billing\Payments\Domain\Exceptions\PaymentRejectedException;
use Src\Billing\Payments\Domain\Exceptions\RefundRejectedException;
use Src\Billing\Payments\Domain\ValueObjects\ChargeReference;
use Src\Billing\Payments\Domain\ValueObjects\ChargeRequest;
use Src\Billing\Payments\Domain\ValueObjects\ChargeResult;
use Src\Billing\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Billing\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Billing\Payments\Domain\ValueObjects\RefundResult;
use Src\Billing\Payments\Domain\ValueObjects\RefundStatus;
use Src\Billing\Payments\Domain\ValueObjects\WebhookEvent;
use Src\Shared\Domain\ValueObjects\Money;
use Throwable;

/**
 * ONVO Pay through its REST API, with the HTTP client of Laravel and no SDK.
 *
 * Both ways of paying (card and SINPE Móvil) follow the same flow: the client creates the payment method with the
 * publishable key, and this adapter creates the payment intent and confirms it with the secret key. A card payment
 * ends at once; a SINPE Móvil one stays in processing until the transfer arrives. A paid charge can be refunded.
 */
final readonly class OnvoGateway implements PaymentGateway
{
    public const string PROVIDER = 'onvo';

    private const int TIMEOUT_SECONDS = 10;

    private const int STATUS_ATTEMPTS = 3;

    private const int STATUS_PAUSE_MILLISECONDS = 200;

    /** ONVO asks to refuse a signed delivery whose time is more than five minutes away from the one of the server. */
    private const int SIGNATURE_TOLERANCE_SECONDS = 300;

    /** Only test keys are accepted while the course lasts: no real money is ever charged. */
    private const string TEST_KEY_PREFIX = 'onvo_test_';

    /** Answers of ONVO to a refund that mean it refuses it (the intent cannot be refunded, or the data is wrong). */
    private const array REFUND_REFUSALS = [400, 404, 409, 422];

    /** Fields of the refund that are kept. */
    private const array KEPT_REFUND_FIELDS = ['id', 'status', 'amount', 'currency', 'paymentIntentId', 'reason', 'createdAt'];

    /** Fields of the intent that are kept; the payment method, the charges and the customer carry personal data and are left out. */
    private const array KEPT_FIELDS = ['id', 'status', 'amount', 'currency', 'description', 'metadata', 'createdAt'];

    /** Reject any key that is not a test key. */
    public function __construct(
        private string $secretKey,
        private string $baseUrl,
        private string $webhookSecret = '',
    ) {
        if (! str_starts_with($secretKey, self::TEST_KEY_PREFIX)) {
            throw new InvalidArgumentException('ONVO only accepts test keys (onvo_test_...) in this project.');
        }
    }

    /** Name of the provider. */
    public function provider(): string
    {
        return self::PROVIDER;
    }

    /** ONVO charges a payment method that the client created with the publishable key. */
    public function requiresClientMethod(): bool
    {
        return true;
    }

    /** ONVO charges cards and SINPE Móvil transfers. */
    public function supportedMethods(): array
    {
        return [PaymentMethod::Card, PaymentMethod::SinpeMovil];
    }

    /**
     * Create the payment intent in colones and confirm it with the payment method the client created.
     * The amount goes in céntimos, which is the smallest unit of the colón for ONVO. A call is not repeated
     * when the connection fails, because the provider may have taken it and a repeat would charge twice.
     */
    public function charge(ChargeRequest $request): ChargeResult
    {
        $intent = $this->send(fn (PendingRequest $http): Response => $http->post('/payment-intents', [
            'amount' => $request->amount->cents,
            'currency' => 'CRC',
            'description' => $request->description,
            'metadata' => ['paymentId' => $request->paymentId->value, 'saleId' => $request->saleId->value],
        ]));

        $intentId = $this->text($intent['id'] ?? null) ?? throw GatewayUnavailableException::create();

        $confirmed = $this->send(fn (PendingRequest $http): Response => $http->post(
            '/payment-intents/'.rawurlencode($intentId).'/confirm',
            ['paymentMethodId' => $request->methodToken],
        ));

        return $this->resultOf($this->withDeclineReason($confirmed, $intentId));
    }

    /**
     * ONVO answers a declined card with success and the intent back at requires_payment_method; the reason is only in
     * lastPaymentError of the intent. If the confirmation does not carry it, the intent is read once more. If that read
     * fails the answer is kept as it is: the payment is failed anyway.
     *
     * @param  array<string, mixed>  $confirmed
     * @return array<string, mixed>
     */
    private function withDeclineReason(array $confirmed, string $intentId): array
    {
        if (($confirmed['status'] ?? null) !== 'requires_payment_method' || is_array($confirmed['lastPaymentError'] ?? null)) {
            return $confirmed;
        }

        try {
            return $this->send(fn (PendingRequest $http): Response => $http->get('/payment-intents/'.rawurlencode($intentId)));
        } catch (GatewayUnavailableException) {
            return $confirmed;
        }
    }

    /** Ask ONVO for the payment intent; a read can be repeated when the connection fails. */
    public function status(ChargeReference $reference): ChargeResult
    {
        return $this->resultOf($this->send(fn (PendingRequest $http): Response => $http
            ->retry(self::STATUS_ATTEMPTS, self::STATUS_PAUSE_MILLISECONDS, fn (Throwable $error): bool => $error instanceof ConnectionException, throw: false)
            ->get('/payment-intents/'.rawurlencode($reference->value))));
    }

    /**
     * Refund the whole amount of a paid intent. Like the charge, the amount goes in céntimos (₡3.000 is 300000) and the
     * call is not repeated when the connection fails, because ONVO may have taken it and a repeat would refund twice.
     */
    public function refund(ChargeReference $reference, Money $amount): RefundResult
    {
        try {
            $response = $this->http()->post('/refunds', [
                'paymentIntentId' => $reference->value,
                'amount' => $amount->cents,
                'reason' => 'requested_by_customer',
            ]);
        } catch (ConnectionException) {
            Log::warning('ONVO did not answer the refund.');

            throw GatewayUnavailableException::create();
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];

        if (in_array($response->status(), self::REFUND_REFUSALS, true)) {
            Log::warning('ONVO refused the refund.', ['status' => $response->status(), 'code' => $this->text($body['code'] ?? null)]);

            throw RefundRejectedException::create($this->text($body['code'] ?? null) ?? $this->text($body['message'] ?? null));
        }

        if (! $response->successful()) {
            throw $this->failure($response);
        }

        return $this->refundResultOf($body);
    }

    /**
     * ONVO signs every delivery in X-Onvo-Signature: "t=<unix seconds>,v1=<hex>", where v1 is the HMAC-SHA256 of
     * "<t>.<raw body>" keyed with the whsec_ secret of the endpoint (there can be two v1 while the secret is rotated).
     * The older endpoints send the secret itself in X-Webhook-Secret, which is still accepted. Whatever the format,
     * the comparison is in constant time and nothing is accepted without a configured secret.
     */
    public function verifyWebhook(string $payload, array $headers): bool
    {
        if ($this->webhookSecret === '') {
            return false;
        }

        $signature = $headers['x-onvo-signature'] ?? '';

        if ($signature !== '') {
            return $this->signatureMatches($payload, $signature);
        }

        $given = $headers['x-webhook-secret'] ?? '';

        return $given !== '' && hash_equals($this->webhookSecret, $given);
    }

    /**
     * The type and the payment intent make the id of the event, so the same event sent again is the same pair. The
     * signed format sends the intent in data.object and names the type "payment_intent.*"; the older one sends it in
     * data and writes "payment-intent.*". Only the events of a payment intent matter here.
     */
    public function parseWebhook(string $payload): ?WebhookEvent
    {
        $event = json_decode($payload, true);
        $type = is_array($event) ? $this->text($event['type'] ?? null) : null;
        $data = is_array($event) ? ($event['data'] ?? null) : null;
        $intent = is_array($data) && is_array($data['object'] ?? null) ? $data['object'] : $data;
        $intentId = is_array($intent) ? $this->text($intent['id'] ?? null) : null;

        if ($type === null || $intentId === null || ! preg_match('/^payment[-_]intent\\./', $type)) {
            return null;
        }

        return new WebhookEvent($type.':'.$intentId, $type, new ChargeReference($intentId));
    }

    /** A client with the secret key, the base address and the time limit of every call. */
    private function http(): PendingRequest
    {
        return Http::withToken($this->secretKey)
            ->baseUrl($this->baseUrl)
            ->acceptJson()
            ->asJson()
            ->timeout(self::TIMEOUT_SECONDS);
    }

    /**
     * Make a call and answer its body; a refusal of the bank is a rejection and any other failure is unavailability.
     *
     * @param  Closure(PendingRequest): Response  $call
     * @return array<string, mixed>
     */
    private function send(Closure $call): array
    {
        try {
            $response = $call($this->http());
        } catch (ConnectionException) {
            Log::warning('ONVO did not answer.');

            throw GatewayUnavailableException::create();
        }

        if ($response->successful()) {
            $body = $response->json();

            return is_array($body) ? $body : throw GatewayUnavailableException::create();
        }

        throw $this->failure($response);
    }

    /** A refused card (an error with a cards.* code) is a rejection; anything else means the provider cannot be used now. */
    private function failure(Response $response): PaymentRejectedException|GatewayUnavailableException
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];
        $code = $this->text($body['code'] ?? null);

        Log::warning('ONVO answered with an error.', ['status' => $response->status(), 'code' => $code]);

        if ($response->status() === 400 && $code !== null && str_starts_with($code, 'cards.')) {
            $details = is_array($body['details'] ?? null) ? $body['details'] : [];
            $card = is_array($details['card'] ?? null) ? $details['card'] : [];

            return PaymentRejectedException::create($this->text($card['declineCode'] ?? null) ?? $this->text($card['reason'] ?? null) ?? $code);
        }

        return GatewayUnavailableException::create();
    }

    /**
     * Translate a payment intent of ONVO: succeeded is paid; canceled or back to requires_payment_method is failed;
     * processing and requires_action are still pending.
     *
     * @param  array<string, mixed>  $intent
     */
    private function resultOf(array $intent): ChargeResult
    {
        $id = $this->text($intent['id'] ?? null) ?? throw GatewayUnavailableException::create();
        $state = $this->text($intent['status'] ?? null);

        $status = match ($state) {
            'succeeded' => PaymentStatus::Paid,
            'canceled', 'requires_payment_method' => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };

        return new ChargeResult($status, new ChargeReference($id), $status === PaymentStatus::Failed ? $this->declineCodeOf($intent) ?? $state : null, array_intersect_key($intent, array_flip(self::KEPT_FIELDS)));
    }

    /**
     * Translate a refund of ONVO: succeeded is done, failed could not be made and pending is still in course.
     *
     * @param  array<string, mixed>  $refund
     */
    private function refundResultOf(array $refund): RefundResult
    {
        $id = $this->text($refund['id'] ?? null) ?? throw GatewayUnavailableException::create();

        $status = match ($this->text($refund['status'] ?? null)) {
            'succeeded' => RefundStatus::Succeeded,
            'failed' => RefundStatus::Failed,
            default => RefundStatus::Pending,
        };

        return new RefundResult(
            $status,
            $id,
            $status === RefundStatus::Failed ? $this->text($refund['failureReason'] ?? null) ?? 'failed' : null,
            array_intersect_key($refund, array_flip(self::KEPT_REFUND_FIELDS)),
        );
    }

    /**
     * The code that ONVO gives for the last error of the payment, if there is one.
     *
     * @param  array<string, mixed>  $intent
     */
    private function declineCodeOf(array $intent): ?string
    {
        $error = $intent['lastPaymentError'] ?? null;

        return is_array($error) ? $this->text($error['code'] ?? null) : null;
    }

    /** A non-empty text, or null. */
    /** Whether one of the v1 signatures of the header is the one of this payload, and the delivery is recent. */
    private function signatureMatches(string $payload, string $header): bool
    {
        $timestamp = null;
        $candidates = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $candidates[] = strtolower($value);
            }
        }

        if ($timestamp === null || ! ctype_digit($timestamp) || abs(now()->getTimestamp() - (int) $timestamp) > self::SIGNATURE_TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $this->webhookSecret);

        foreach ($candidates as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
