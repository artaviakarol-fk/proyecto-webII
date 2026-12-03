<?php

declare(strict_types=1);

namespace Tests\Feature\CalendarioPedidos;

use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\SupplierOrders\Infrastructure\Jobs\DeliverReminderJob;
use Src\Inventory\SupplierOrders\Infrastructure\Jobs\SyncOrderCalendarJob;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/**
 * Extra #36: the orders to suppliers also go to the Google Calendar that each negocio connects, one all-day event for
 * the day to order and one for the delivery. Google is simulated: no test calls the real API.
 */
final class CalendarioPedidosTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private const string CALENDAR = 'pedidos-teresita@group.calendar.google.com';

    private const string ACCOUNT = 'calendario-pedidos@minisuper-teresita.iam.gserviceaccount.com';

    private NegocioModel $negocio;

    private UserModel $admin;

    private string $credentials;

    /** @var array<string, string> role of the service account in each calendar of the simulated Google */
    private array $access = [];

    /** @var array<string, array<string, array<string, mixed>>> events of each calendar of the simulated Google */
    private array $events = [];

    private int $tokens = 0;

    private int $nextEvent = 1;

    private bool $googleDown = false;

    /** Monday 7 December 2026 in Costa Rica, an administrator, the key of the service account and a simulated Google. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'America/Costa_Rica'));
        $this->negocio = NegocioModel::factory()->create();
        $this->admin = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($this->admin, Role::Administrador->abilities());

        $this->credentials = $this->writeKey();
        config(['services.google_calendar.credentials' => $this->credentials]);
        $this->access[self::CALENDAR] = 'writer';
        Http::fake(fn (Request $request) => $this->google($request));
        // The reminders of #33 have their own tests; here only the calendar runs.
        Queue::fake([DeliverReminderJob::class]);
    }

    protected function tearDown(): void
    {
        @unlink($this->credentials);

        parent::tearDown();
    }

    /** The administration sees which account it must share the calendar with, before connecting one. */
    public function test_it_shows_the_account_to_share_the_calendar_with(): void
    {
        $this->getJson('/api/v1/pedidos-proveedor/calendario')
            ->assertOk()
            ->assertExactJson(['data' => ['calendario_id' => null, 'cuenta_servicio' => self::ACCOUNT, 'disponible' => true]]);
    }

    /** Connecting checks with Google, signed with the key of the account, that the calendar is shared. */
    public function test_a_shared_calendar_is_connected(): void
    {
        $this->link()->assertOk()->assertJsonPath('data.calendario_id', self::CALENDAR);

        $this->assertDatabaseHas('calendarios_negocio', ['negocio_id' => $this->negocio->id, 'calendario_id' => self::CALENDAR, 'conectado_por' => $this->admin->id]);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'oauth2.googleapis.com/token')
            && $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
            && substr_count((string) $request['assertion'], '.') === 2);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_contains($request->url(), '/calendars/'.rawurlencode(self::CALENDAR).'/events')
            && $request->hasHeader('Authorization', 'Bearer token-de-prueba'));
    }

    /** A calendar that is not shared, or shared only to read, is refused with the account it must be shared with. */
    public function test_a_calendar_that_is_not_shared_is_refused(): void
    {
        $this->link('otro@group.calendar.google.com')->assertUnprocessable()->assertJsonPath('detail', fn (string $detail): bool => str_contains($detail, self::ACCOUNT));

        $this->access['solo-ver@group.calendar.google.com'] = 'reader';
        $this->link('solo-ver@group.calendar.google.com')->assertUnprocessable();

        $this->link('esto no es un calendario')->assertUnprocessable();
        $this->assertDatabaseCount('calendarios_negocio', 0);
    }

    /** Without the key on the server, Google Calendar shows as not available and nothing can be connected. */
    public function test_without_the_key_the_calendar_is_not_available(): void
    {
        config(['services.google_calendar.credentials' => '/no/existe.json']);

        $this->getJson('/api/v1/pedidos-proveedor/calendario')->assertOk()->assertJsonPath('data.disponible', false)->assertJsonPath('data.cuenta_servicio', null);
        $this->link()->assertServiceUnavailable();
    }

    /** An order of a negocio with a calendar gets two all-day events: the day to order and the delivery. */
    public function test_an_order_goes_to_the_calendar(): void
    {
        $this->link()->assertOk();

        $order = $this->schedule('2026-12-09', '2026-12-11', 'Leche y queso')->assertCreated()->json('data.id');

        $events = $this->calendarEvents();
        $this->assertCount(2, $events);
        $this->assertSame('Hacer pedido a Dos Pinos', $events[0]['summary']);
        $this->assertSame(['date' => '2026-12-09'], $events[0]['start']);
        $this->assertSame(['date' => '2026-12-10'], $events[0]['end']);
        $this->assertStringContainsString('Leche y queso', $events[0]['description']);
        $this->assertSame('Entrega de Dos Pinos', $events[1]['summary']);
        $this->assertSame(['date' => '2026-12-11'], $events[1]['start']);

        $this->getJson('/api/v1/pedidos-proveedor')->assertJsonPath('data.0.calendario', 'sincronizado');
        $this->assertDatabaseHas('pedidos_proveedor', ['id' => $order, 'evento_pedido_google' => 'evento-1', 'evento_entrega_google' => 'evento-2']);
    }

    /** Without a calendar nothing goes to Google, and scheduling works the same. */
    public function test_without_a_calendar_nothing_goes_to_google(): void
    {
        $this->schedule('2026-12-09', '2026-12-11')->assertCreated()->assertJsonPath('data.calendario', 'sin_calendario');

        Http::assertNothingSent();
    }

    /** A received order keeps its events, marked with ✔; a cancelled one has them deleted. */
    public function test_receiving_and_cancelling_update_the_calendar(): void
    {
        $this->link()->assertOk();
        $received = $this->schedule('2026-12-09', '2026-12-11')->json('data.id');
        $cancelled = $this->schedule('2026-12-10', '2026-12-12')->json('data.id');

        $this->postJson("/api/v1/pedidos-proveedor/{$received}/recibido")->assertOk();
        $this->postJson("/api/v1/pedidos-proveedor/{$cancelled}/cancelar")->assertOk();

        $titles = array_column($this->calendarEvents(), 'summary');
        $this->assertSame(['✔ Hacer pedido a Dos Pinos', '✔ Recibido: entrega de Dos Pinos'], $titles);
        $this->assertDatabaseHas('pedidos_proveedor', ['id' => $cancelled, 'evento_pedido_google' => null, 'evento_entrega_google' => null, 'calendario_estado' => 'sincronizado']);
    }

    /** Running the job again updates the same events instead of repeating them. */
    public function test_a_repeated_job_does_not_repeat_the_events(): void
    {
        $this->link()->assertOk();
        $order = $this->schedule('2026-12-09', '2026-12-11')->json('data.id');

        new SyncOrderCalendarJob($order, $this->negocio->id)->handle(app(NegocioTransaction::class));

        $this->assertCount(2, $this->calendarEvents());
        $this->assertSame(1, $this->tokens, 'The token is kept in the cache, not asked for on every call.');
    }

    /** An event somebody deleted in Google is written again. */
    public function test_an_event_deleted_in_google_is_written_again(): void
    {
        $this->link()->assertOk();
        $order = $this->schedule('2026-12-09', '2026-12-11')->json('data.id');
        unset($this->events[self::CALENDAR]['evento-1']);

        new SyncOrderCalendarJob($order, $this->negocio->id)->handle(app(NegocioTransaction::class));

        $this->assertCount(2, $this->calendarEvents());
        $this->assertDatabaseHas('pedidos_proveedor', ['id' => $order, 'evento_pedido_google' => 'evento-3']);
    }

    /** If Google fails the order still is scheduled; the queue retries and, when it gives up, the order shows the error. */
    public function test_a_failing_google_does_not_stop_the_order(): void
    {
        $this->link()->assertOk();
        Queue::fake([DeliverReminderJob::class, SyncOrderCalendarJob::class]);
        $this->googleDown = true;

        $order = $this->schedule('2026-12-09', '2026-12-11')->assertCreated()->assertJsonPath('data.calendario', 'pendiente')->json('data.id');
        Queue::assertPushed(SyncOrderCalendarJob::class, fn (SyncOrderCalendarJob $job): bool => $job->orderId === $order && $job->negocioId === $this->negocio->id);

        $job = new SyncOrderCalendarJob($order, $this->negocio->id);

        try {
            $job->handle(app(NegocioTransaction::class));
            $this->fail('Google was down: the job must throw so the queue tries again.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('503', $exception->getMessage());
            $job->failed($exception);
        }

        $this->getJson('/api/v1/pedidos-proveedor')->assertJsonPath('data.0.calendario', 'fallido');
        $this->assertDatabaseHas('pedidos_proveedor', ['id' => $order, 'calendario_error' => $exception->getMessage()]);
        $this->assertSame([], $this->calendarEvents());
    }

    /** The scheduler queues again the orders that waited too long or failed an hour ago. */
    public function test_the_scheduler_requeues_stalled_orders(): void
    {
        $this->link()->assertOk();
        Queue::fake([DeliverReminderJob::class, SyncOrderCalendarJob::class]);
        $waiting = $this->schedule('2026-12-09', '2026-12-11')->json('data.id');
        $recent = $this->schedule('2026-12-10', '2026-12-12')->json('data.id');
        DB::table('pedidos_proveedor')->where('id', $waiting)->update(['updated_at' => now()->subMinutes(15)]);

        $this->artisan('cola:revisar-pendientes')->assertSuccessful();

        // Each order was queued once when it was scheduled; only the one that waited 15 minutes is queued again.
        $this->assertCount(2, Queue::pushed(SyncOrderCalendarJob::class, fn (SyncOrderCalendarJob $job): bool => $job->orderId === $waiting));
        $this->assertCount(1, Queue::pushed(SyncOrderCalendarJob::class, fn (SyncOrderCalendarJob $job): bool => $job->orderId === $recent));
    }

    /** Connecting a calendar writes there the orders that were already scheduled. */
    public function test_connecting_writes_the_orders_already_scheduled(): void
    {
        $this->schedule('2026-12-09', '2026-12-11')->assertCreated();
        $this->assertSame([], $this->calendarEvents());

        $this->link()->assertOk();

        $this->assertCount(2, $this->calendarEvents());
    }

    /** Disconnecting stops the writing; the events stay in Google because the calendar belongs to the negocio. */
    public function test_disconnecting_stops_writing(): void
    {
        $this->link()->assertOk();
        $this->schedule('2026-12-09', '2026-12-11');

        $this->deleteJson('/api/v1/pedidos-proveedor/calendario')->assertNoContent();
        $this->schedule('2026-12-10', '2026-12-12')->assertJsonPath('data.calendario', 'sin_calendario');

        $this->assertCount(2, $this->calendarEvents());
        $this->assertDatabaseCount('calendarios_negocio', 0);
    }

    /** Another negocio does not see the calendar, and only the administration can touch it. */
    public function test_the_calendar_belongs_to_its_negocio(): void
    {
        $this->link()->assertOk();

        $other = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => NegocioModel::factory()->create()->id]);
        Sanctum::actingAs($other, Role::Administrador->abilities());
        $this->getJson('/api/v1/pedidos-proveedor/calendario')->assertOk()->assertJsonPath('data.calendario_id', null);

        $cajero = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($cajero, Role::Cajero->abilities());
        $this->getJson('/api/v1/pedidos-proveedor/calendario')->assertForbidden();
        $this->link()->assertForbidden();
    }

    /** Connect a calendar. */
    private function link(string $calendarId = self::CALENDAR): TestResponse
    {
        return $this->putJson('/api/v1/pedidos-proveedor/calendario', ['calendario_id' => $calendarId]);
    }

    /** Schedule an order to Dos Pinos. */
    private function schedule(string $orderDate, string $deliveryDate, ?string $detail = null): TestResponse
    {
        return $this->postJson('/api/v1/pedidos-proveedor', [
            'proveedor' => 'Dos Pinos',
            'detalle' => $detail,
            'fecha_pedido' => $orderDate,
            'fecha_entrega' => $deliveryDate,
        ]);
    }

    /**
     * The events of the calendar of the negocio, in the order they were created.
     *
     * @return list<array<string, mixed>>
     */
    private function calendarEvents(): array
    {
        return array_values($this->events[self::CALENDAR] ?? []);
    }

    /** A Google that answers the token and the events of the calendars shared with the account. */
    private function google(Request $request): PromiseInterface
    {
        if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
            $this->tokens++;

            return Http::response(['access_token' => 'token-de-prueba', 'expires_in' => 3600]);
        }

        if ($this->googleDown) {
            return Http::response(['error' => ['message' => 'Backend Error']], 503);
        }

        if (preg_match('#/calendars/([^/]+)/events(?:/([^/?]+))?#', $request->url(), $match) !== 1) {
            return Http::response([], 404);
        }

        $calendar = rawurldecode($match[1]);
        $event = isset($match[2]) ? rawurldecode($match[2]) : null;

        if (! isset($this->access[$calendar])) {
            return Http::response(['error' => ['message' => 'Not Found']], 404);
        }

        return match ($request->method()) {
            'GET' => Http::response(['accessRole' => $this->access[$calendar], 'items' => []]),
            'POST' => $this->createEvent($calendar, $request->data()),
            'PUT' => isset($this->events[$calendar][(string) $event])
                ? Http::response(['id' => $event] + ($this->events[$calendar][(string) $event] = $request->data()))
                : Http::response(['error' => ['message' => 'Not Found']], 404),
            'DELETE' => $this->deleteEvent($calendar, (string) $event),
            default => Http::response([], 405),
        };
    }

    /**
     * Create an event in the simulated calendar.
     *
     * @param  array<string, mixed>  $data
     */
    private function createEvent(string $calendar, array $data): PromiseInterface
    {
        $id = 'evento-'.$this->nextEvent++;
        $this->events[$calendar][$id] = $data;

        return Http::response(['id' => $id] + $data);
    }

    /** Delete an event of the simulated calendar; a missing one answers 410 like Google. */
    private function deleteEvent(string $calendar, string $event): PromiseInterface
    {
        if (! isset($this->events[$calendar][$event])) {
            return Http::response([], 410);
        }

        unset($this->events[$calendar][$event]);

        return Http::response(null, 204);
    }

    /** A key of a service account made for the test, in a temporary file. */
    private function writeKey(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $pem);

        $path = tempnam(sys_get_temp_dir(), 'calendario').'.json';
        file_put_contents($path, json_encode([
            'type' => 'service_account',
            'client_email' => self::ACCOUNT,
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], JSON_THROW_ON_ERROR));

        return $path;
    }
}
