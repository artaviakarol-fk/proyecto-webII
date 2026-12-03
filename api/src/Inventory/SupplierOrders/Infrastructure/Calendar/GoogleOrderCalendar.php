<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Calendar;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendar;
use Src\Inventory\SupplierOrders\Application\DTOs\CalendarEntry;

/** The orders in Google Calendar, through its REST API with the service account of the system. */
final readonly class GoogleOrderCalendar implements OrderCalendar
{
    /** Receive the account that signs the requests. */
    public function __construct(private GoogleServiceAccount $account) {}

    /** The e-mail of the account, if its key is installed. */
    public function serviceAccount(): ?string
    {
        return $this->account->email();
    }

    /** Google answers the role of the account in the calendar when it lists its events. */
    public function canWrite(string $calendarId): bool
    {
        $response = $this->client()->get($this->events($calendarId), ['maxResults' => 1]);

        if ($response->status() === 403 || $response->status() === 404) {
            return false;
        }

        $this->ensure($response);

        return in_array($response->json('accessRole'), ['writer', 'owner'], true);
    }

    /** Update the event when it still exists; otherwise create it. */
    public function put(string $calendarId, ?string $eventId, CalendarEntry $entry): string
    {
        $body = $this->body($entry);

        if ($eventId !== null) {
            $response = $this->client()->put($this->events($calendarId).'/'.rawurlencode($eventId), $body);

            // Somebody deleted it in Google: it is written again.
            if ($response->status() !== 404 && $response->status() !== 410) {
                $this->ensure($response);

                return $eventId;
            }
        }

        $response = $this->client()->post($this->events($calendarId), $body);
        $this->ensure($response);
        $id = $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Google Calendar no devolvió el id del evento.');
        }

        return $id;
    }

    /** Delete the event; 404 and 410 mean it was already gone. */
    public function remove(string $calendarId, string $eventId): void
    {
        $response = $this->client()->delete($this->events($calendarId).'/'.rawurlencode($eventId));

        if ($response->status() !== 404 && $response->status() !== 410) {
            $this->ensure($response);
        }
    }

    /**
     * An all-day event: Google takes the end as the day after, not included.
     *
     * @return array<string, mixed>
     */
    private function body(CalendarEntry $entry): array
    {
        $end = (new \DateTimeImmutable($entry->date))->modify('+1 day')->format('Y-m-d');

        return [
            'summary' => $entry->title,
            'description' => $entry->description,
            'start' => ['date' => $entry->date],
            'end' => ['date' => $end],
            'transparency' => 'transparent',
        ];
    }

    /** The events of a calendar. */
    private function events(string $calendarId): string
    {
        $base = config('services.google_calendar.base_url');

        return (is_string($base) ? rtrim($base, '/') : 'https://www.googleapis.com/calendar/v3').'/calendars/'.rawurlencode($calendarId).'/events';
    }

    /** A request with the token of the account and a short timeout: the queue tries again later. */
    private function client(): PendingRequest
    {
        return Http::withToken($this->account->token())->acceptJson()->timeout(10);
    }

    /** Any other error is thrown so the queue tries again; the message keeps what Google answered. */
    private function ensure(Response $response): void
    {
        if (! $response->successful()) {
            $message = $response->json('error.message');

            throw new RuntimeException('Google Calendar respondió '.$response->status().(is_string($message) ? ": {$message}" : '.'));
        }
    }
}
