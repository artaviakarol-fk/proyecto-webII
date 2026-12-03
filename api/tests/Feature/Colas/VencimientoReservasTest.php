<?php

declare(strict_types=1);

namespace Tests\Feature\Colas;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\Products\Infrastructure\Persistence\Models\ProductModel;
use Src\Inventory\Reservations\Infrastructure\Jobs\ExpireReservationJob;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/** The reservas of the shop are marked as expired by a queued job when their 15 minutes run out. */
final class VencimientoReservasTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private NegocioModel $negocio;

    private ProductModel $leche;

    /** A negocio with milk and a cliente acting. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->negocio = NegocioModel::factory()->create();
        $this->leche = ProductModel::factory()->create(['negocio_id' => $this->negocio->id, 'precio_venta' => '1000.00', 'stock' => 5]);
        Sanctum::actingAs(UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id]), Role::Cliente->abilities());
    }

    /** Reserving queues the end of the reserva for its 15 minutes. */
    public function test_reserving_queues_its_expiry(): void
    {
        Queue::fake();

        $id = $this->postJson('/api/v1/reservas', ['producto_id' => $this->leche->id, 'cantidad' => 2])->assertCreated()->json('data.id');

        Queue::assertPushed(ExpireReservationJob::class, fn (ExpireReservationJob $job): bool => $job->reservationId === $id && $job->delay !== null);
    }

    /** At its moment the job marks it as expired; before, and once paid or cancelled, it changes nothing. */
    public function test_the_job_expires_only_an_unpaid_reserva_whose_time_ran_out(): void
    {
        Queue::fake();
        $id = $this->postJson('/api/v1/reservas', ['producto_id' => $this->leche->id, 'cantidad' => 2])->assertCreated()->json('data.id');

        $this->expire($id);
        $this->assertSame('activa', $this->statusOf($id));

        $this->travel(16)->minutes();
        $this->expire($id);
        $this->expire($id);
        $this->assertSame('vencida', $this->statusOf($id));

        $this->getJson('/api/v1/reservas')->assertJsonCount(0, 'data');
    }

    /** The scheduler expires the reservas the queue missed. */
    public function test_the_scheduler_expires_what_the_queue_missed(): void
    {
        Queue::fake();
        $id = $this->postJson('/api/v1/reservas', ['producto_id' => $this->leche->id, 'cantidad' => 1])->assertCreated()->json('data.id');

        $this->travel(20)->minutes();
        $this->artisan('cola:revisar-pendientes')->expectsOutputToContain('Reservas vencidas: 1.')->assertSuccessful();

        $this->assertSame('vencida', $this->statusOf($id));
    }

    /** Run the job as a worker would. */
    private function expire(string $id): void
    {
        new ExpireReservationJob($id, $this->negocio->id)->handle(app(NegocioTransaction::class));
    }

    /** The status of a reserva. */
    private function statusOf(string $id): string
    {
        $this->scopeQueriesTo($this->negocio->id);

        return (string) DB::table('reservas')->where('id', $id)->value('estado');
    }
}
