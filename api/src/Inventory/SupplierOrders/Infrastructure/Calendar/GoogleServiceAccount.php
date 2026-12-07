<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Calendar;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Src\Inventory\SupplierOrders\Domain\Exceptions\CalendarUnavailableException;

/**
 * The service account of Google that writes in the calendars. Its key is a JSON file that never goes to the repository
 * (by default storage/app/google/calendario.json). It signs a JWT with that key and trades it for an access token,
 * which is kept in the cache for 50 minutes; Google gives it for 60.
 */
final class GoogleServiceAccount
{
    /** What the token allows: only the events of the calendars shared with the account. */
    private const string SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    /** @var array{client_email: string, private_key: string, token_uri: string}|false|null null while not read yet */
    private array|false|null $credentials = null;

    /** The e-mail of the account, or null when the key file is missing or broken. */
    public function email(): ?string
    {
        $credentials = $this->credentials();

        return $credentials === false ? null : $credentials['client_email'];
    }

    /** An access token for the Calendar API. */
    public function token(): string
    {
        $credentials = $this->credentials();

        if ($credentials === false) {
            throw CalendarUnavailableException::create();
        }

        $key = 'google-calendar-token:'.sha1($credentials['client_email']);
        $cached = $this->cache()->get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::asForm()->timeout(10)->post($credentials['token_uri'], [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->assertion($credentials),
        ]);

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw CalendarUnavailableException::create();
        }

        $this->cache()->put($key, $token, now()->addMinutes(50));

        return $token;
    }

    /**
     * The JWT that proves the request comes from the account, signed with its private key (RS256).
     *
     * @param  array{client_email: string, private_key: string, token_uri: string}  $credentials
     */
    private function assertion(array $credentials): string
    {
        $now = time();
        $header = $this->base64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => $credentials['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $signature = '';

        if (! openssl_sign("{$header}.{$claims}", $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw CalendarUnavailableException::create();
        }

        return "{$header}.{$claims}.".$this->base64($signature);
    }

    /** Base64 for URLs, without padding. */
    private function base64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * Read the key file once.
     *
     * @return array{client_email: string, private_key: string, token_uri: string}|false
     */
    private function credentials(): array|false
    {
        if ($this->credentials !== null) {
            return $this->credentials;
        }

        $path = config('services.google_calendar.credentials');
        $json = is_string($path) && $path !== '' && is_file($path) ? file_get_contents($path) : false;
        $data = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($data) || ! is_string($data['client_email'] ?? null) || ! is_string($data['private_key'] ?? null)) {
            return $this->credentials = false;
        }

        $tokenUri = $data['token_uri'] ?? null;

        return $this->credentials = [
            'client_email' => $data['client_email'],
            'private_key' => $data['private_key'],
            'token_uri' => is_string($tokenUri) && $tokenUri !== '' ? $tokenUri : 'https://oauth2.googleapis.com/token',
        ];
    }

    /** The cache of the token. It is not the database: the requests and the jobs run inside a transaction. */
    private function cache(): Repository
    {
        $store = config('services.google_calendar.cache_store');

        return Cache::store(is_string($store) ? $store : null);
    }
}
