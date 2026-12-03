<?php

declare(strict_types=1);

namespace Tests\Feature\Colas;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\SupplierOrders\Infrastructure\Jobs\DeliverReminderJob;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/**
 * US-403: the administration schedules orders to suppliers and the queue reminds it the day before and the same day,
 * at 7 a. m. in Costa Rica, both for ordering and for the delivery. A failed delivery is retried and recorded.
 */
final class RecordatoriosPedidosTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private NegocioModel $negocio;

    private UserModel $admin;

    /** Monday 7 December 2026 at 10 a. m. in Costa Rica; an administrator is acting. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'America/Costa_Rica'));
        $this->negocio = NegocioModel::factory()->create();
        $this->admin = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($this->admin, Role::Administrador->abilities());
    }

    /** An order gets four reminders, each one a delayed job in the queue for 7 a. m. of its day. */
    public function test_scheduling_an_order_queues_its_reminders(): void
    {
        Queue::fake();

        $this->schedule('2026-12-09', '2026-12-11')
            ->assertCreated()
            ->assertJsonPath('data.proveedor', 'Dos Pinos')
            ->assertJsonPath('data.estado', 'programado')
            ->assertJsonCount(4, 'data.recordatorios')
            ->assertJsonPath('data.recordatorios.0.tipo', 'pedido')
            ->assertJsonPath('data.recordatorios.0.anticipacion', 'dia_antes')
            ->assertJsonPath('data.recordatorios.0.programado_para', '2026-12-08T07:00:00-06:00')
            ->assertJsonPath('data.recordatorios.3.tipo', 'entrega')
            ->assertJsonPath('data.recordatorios.3.programado_para', '2026-12-11T07:00:00-06:00');

        Queue::assertPushed(DeliverReminderJob::class, 4);
        Queue::assertPushed(DeliverReminderJob::class, fn (DeliverReminderJob $job): bool => $job->negocioId === $this->negocio->id && $job->delay !== null);
    }

    /** Moments that already passed get no reminder: an order for today keeps only the ones still to come. */
    public function test_moments_that_passed_get_no_reminder(): void
    {
        Queue::fake();

        // At 10 a. m. the reminders of today and of the day before already passed; only the delivery day is left.
        $this->schedule('2026-12-07', '2026-12-08')->assertCreated()->assertJsonCount(1, 'data.recordatorios')
            ->assertJsonPath('data.recordatorios.0.tipo', 'entrega')
            ->assertJsonPath('data.recordatorios.0.anticipacion', 'mismo_dia')
            ->assertJsonPath('data.recordatorios.0.programado_para', '2026-12-08T07:00:00-06:00');

        Queue::assertPushed(DeliverReminderJob::class, 1);
    }

    /** The dates are validated: no orders in the past, and no delivery before the order. */
    public function test_the_dates_are_validated(): void
    {
        $this->schedule('2026-12-06', '2026-12-08')->assertUnprocessable()->assertJsonPath('detail', 'La fecha del pedido no puede ser anterior a hoy.');
        $this->schedule('2026-12-09', '2026-12-08')->assertUnprocessable()->assertJsonPath('detail', 'La entrega no puede ser antes del día del pedido.');
        $this->postJson('/api/v1/pedidos-proveedor', ['proveedor' => '', 'fecha_pedido' => '09/12/2026'])->assertUnprocessable();
    }

    /** Only the administration schedules orders and sees reminders. */
    public function test_only_the_administration_uses_the_orders(): void
    {
        $caja = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($caja, Role::Cajero->abilities());

        $this->schedule('2026-12-09', '2026-12-11')->assertForbidden();
        $this->getJson('/api/v1/recordatorios')->assertForbidden();
    }

    /** At its moment the job delivers the reminder: the administration sees it as new and can mark it read. */
    public function test_the_job_delivers_the_reminder_in_the_app(): void
    {
        Queue::fake();
        $this->schedule('2026-12-09', '2026-12-11', 'Leche y queso');

        $this->travelTo(CarbonImmutable::parse('2026-12-08 07:00', 'America/Costa_Rica'));
        $this->runQueuedJobs();

        $reminder = $this->getJson('/api/v1/recordatorios?no_leidos=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.proveedor', 'Dos Pinos')
            ->assertJsonPath('data.0.detalle', 'Leche y queso')
            ->assertJsonPath('data.0.tipo', 'pedido')
            ->assertJsonPath('data.0.anticipacion', 'dia_antes')
            ->assertJsonPath('data.0.fecha', '2026-12-09')
            ->json('data.0.id');

        $this->postJson("/api/v1/recordatorios/{$reminder}/leido")->assertNoContent();
        $this->getJson('/api/v1/recordatorios?no_leidos=1')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/recordatorios')->assertJsonCount(1, 'data');
    }

    /** A job that runs early goes back to the queue, and one that runs twice delivers once. */
    public function test_the_delivery_is_safe_to_repeat(): void
    {
        Queue::fake();
        $this->schedule('2026-12-09', '2026-12-11');
        $first = $this->pushedJobs()[0];

        $this->deliver($first);
        $this->assertSame(0, $this->delivered());
        Queue::assertPushed(DeliverReminderJob::class, 5);

        $this->travelTo(CarbonImmutable::parse('2026-12-08 07:01', 'America/Costa_Rica'));
        $this->deliver($first);
        $this->deliver($first);
        $this->assertSame(1, $this->delivered());
    }

    /** A received or cancelled order discards the reminders that have not gone out. */
    public function test_closing_an_order_discards_its_pending_reminders(): void
    {
        Queue::fake();
        $order = $this->schedule('2026-12-09', '2026-12-11')->json('data.id');

        $this->postJson("/api/v1/pedidos-proveedor/{$order}/cancelar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'cancelado')
            ->assertJsonPath('data.recordatorios.0.estado', 'descartado');
        $this->postJson("/api/v1/pedidos-proveedor/{$order}/recibido")->assertConflict();

        $this->travelTo(CarbonImmutable::parse('2026-12-12 08:00', 'America/Costa_Rica'));
        $this->runQueuedJobs();
        $this->assertSame(0, $this->delivered());

        $this->getJson('/api/v1/pedidos-proveedor')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/pedidos-proveedor?todos=1')->assertJsonCount(1, 'data');
    }

    /** When the queue gives up, the reminder keeps its attempts and its error and shows as failed. */
    public function test_a_failure_is_recorded(): void
    {
        Queue::fake();
        $this->schedule('2026-12-09', '2026-12-11');
        $job = $this->pushedJobs()[0];

        $job->failed(new RuntimeException('La base no respondió'));

        $this->scopeQueriesTo($this->negocio->id);
        $row = DB::table('recordatorios')->where('id', $job->reminderId)->first(['estado', 'intentos', 'ultimo_error']);
        $this->assertSame('fallido', $row?->estado);
        $this->assertSame(1, $row?->intentos);
        $this->assertSame('La base no respondió', $row?->ultimo_error);
    }

    /** The scheduler command delivers the reminders whose moment passed while no worker was running. */
    public function test_the_scheduler_delivers_what_the_queue_missed(): void
    {
        Queue::fake();
        $this->schedule('2026-12-09', '2026-12-11');

        $this->travelTo(CarbonImmutable::parse('2026-12-09 09:00', 'America/Costa_Rica'));
        $this->artisan('cola:revisar-pendientes')->expectsOutputToContain('Recordatorios entregados: 2.')->assertSuccessful();

        $this->assertSame(2, $this->delivered());
        $this->artisan('cola:revisar-pendientes')->expectsOutputToContain('Recordatorios entregados: 0.')->assertSuccessful();
    }

    /** A negocio never sees the reminders of another one. */
    public function test_reminders_are_isolated_by_negocio(): void
    {
        Queue::fake();
        $this->schedule('2026-12-09', '2026-12-11');
        $this->travelTo(CarbonImmutable::parse('2026-12-09 09:00', 'America/Costa_Rica'));
        $this->runQueuedJobs();

        $other = NegocioModel::factory()->create();
        Sanctum::actingAs(UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => $other->id]), Role::Administrador->abilities());

        $this->getJson('/api/v1/recordatorios')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/pedidos-proveedor')->assertOk()->assertJsonCount(0, 'data');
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
     * The reminder jobs that were queued.
     *
     * @return list<DeliverReminderJob>
     */
    private function pushedJobs(): array
    {
        return array_values(Queue::pushed(DeliverReminderJob::class)->all());
    }

    /** Run every queued reminder job as a worker would. */
    private function runQueuedJobs(): void
    {
        foreach ($this->pushedJobs() as $job) {
            $this->deliver($job);
        }
    }

    /** Run one job as a worker would, outside any request. */
    private function deliver(DeliverReminderJob $job): void
    {
        $job->handle(app(NegocioTransaction::class));
    }

    /** How many reminders went out. */
    private function delivered(): int
    {
        $this->scopeQueriesTo($this->negocio->id);

        return DB::table('recordatorios')->where('estado', 'enviado')->count();
    }
}
