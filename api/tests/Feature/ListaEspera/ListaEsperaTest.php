<?php

declare(strict_types=1);

namespace Tests\Feature\ListaEspera;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\Products\Infrastructure\Persistence\Models\ProductModel;
use Src\Inventory\Waitlist\Infrastructure\Jobs\ExpireWaitlistOfferJob;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/**
 * US-402: the clientes join the line of a sold-out product. When a delivery brings units, the first one gets them held
 * as a reserva for 15 minutes; if it does not pay in time, a queued job gives them to the next one.
 */
final class ListaEsperaTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private const string CONFLICT = 'http://localhost/problemas/conflicto';

    private NegocioModel $negocio;

    private UserModel $ana;

    private UserModel $beto;

    private UserModel $bodega;

    private ProductModel $leche;

    /** A negocio with milk sold out, two clientes and the warehouse keeper who receives deliveries. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->negocio = NegocioModel::factory()->create();
        $this->ana = UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id]);
        $this->beto = UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id]);
        $this->bodega = UserModel::factory()->role(Role::Bodeguero)->create(['negocio_id' => $this->negocio->id]);
        $this->leche = ProductModel::factory()->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Leche entera 1 L', 'precio_venta' => '1000.00', 'stock' => 0]);
    }

    /** Each cliente joins at the end of the line and sees its position. */
    public function test_clientes_join_the_line_of_a_sold_out_product_in_order(): void
    {
        $this->as($this->ana)->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id, 'cantidad' => 2])
            ->assertCreated()
            ->assertJsonPath('data.producto.nombre', 'Leche entera 1 L')
            ->assertJsonPath('data.cantidad', 2)
            ->assertJsonPath('data.estado', 'en_espera')
            ->assertJsonPath('data.posicion', 1);

        $this->as($this->beto)->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id])
            ->assertCreated()
            ->assertJsonPath('data.cantidad', 1)
            ->assertJsonPath('data.posicion', 2);

        $this->getJson('/api/v1/lista-espera')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.posicion', 2);
    }

    /** A product with units is reserved directly, not waited for. */
    public function test_a_product_with_units_cannot_be_waited_for(): void
    {
        $this->leche->update(['stock' => 3]);

        $this->as($this->ana)->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id])
            ->assertConflict()
            ->assertJsonPath('type', self::CONFLICT)
            ->assertJsonPath('detail', 'Todavía quedan 3 unidades de Leche entera 1 L: resérvelo directamente.');
    }

    /** A product whose units are all held by reservas counts as sold out. */
    public function test_a_product_held_by_reservas_counts_as_sold_out(): void
    {
        $this->leche->update(['stock' => 1]);
        $this->as($this->beto)->postJson('/api/v1/reservas', ['producto_id' => $this->leche->id, 'cantidad' => 1])->assertCreated();

        $this->as($this->ana)->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id])->assertCreated();
    }

    /** A cliente cannot be twice in the same line. */
    public function test_a_cliente_cannot_join_the_same_line_twice(): void
    {
        $this->as($this->ana)->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id])->assertCreated();

        $this->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id, 'cantidad' => 3])
            ->assertConflict()
            ->assertJsonPath('detail', 'Ya está en la lista de espera de Leche entera 1 L.');

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame(1, DB::table('lista_espera')->count());
    }

    /** The quantity is between 1 and 100 and the product must exist in the negocio. */
    public function test_the_request_is_validated(): void
    {
        $this->as($this->ana);

        foreach ([0, 101, 'dos'] as $quantity) {
            $this->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id, 'cantidad' => $quantity])->assertUnprocessable();
        }

        $other = ProductModel::factory()->create(['negocio_id' => NegocioModel::factory()->create()->id, 'stock' => 0]);
        $this->postJson('/api/v1/lista-espera', ['producto_id' => $other->id])->assertNotFound();
    }

    /** Only clientes wait in line. */
    public function test_the_staff_does_not_join_lines(): void
    {
        $this->as($this->bodega, Role::Bodeguero)->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id])->assertForbidden();
    }

    /**
     * A delivery gives the units to the first one in line as a reserva of 15 minutes, before anybody else can take
     * them, and schedules the end of the offer in the queue.
     */
    public function test_a_delivery_offers_the_units_to_the_first_one_in_line(): void
    {
        Queue::fake();
        $this->join($this->ana, 2);
        $this->join($this->beto, 1);

        $this->deliver(2);

        $this->as($this->ana)->getJson('/api/v1/lista-espera')
            ->assertJsonPath('data.0.estado', 'ofrecida')
            ->assertJsonPath('data.0.cantidad_ofrecida', 2)
            ->assertJsonPath('data.0.posicion', null);
        $this->getJson('/api/v1/reservas')->assertJsonPath('data.0.producto_id', $this->leche->id)->assertJsonPath('data.0.cantidad', 2);

        $this->as($this->beto)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.estado', 'en_espera')->assertJsonPath('data.0.posicion', 1);
        $this->postJson('/api/v1/reservas', ['producto_id' => $this->leche->id, 'cantidad' => 1])->assertConflict();

        Queue::assertPushed(ExpireWaitlistOfferJob::class, fn (ExpireWaitlistOfferJob $job): bool => $job->negocioId === $this->negocio->id && $job->delay !== null);
    }

    /** If fewer units arrive than asked for, the first one gets what there is; more units reach the next ones too. */
    public function test_the_units_are_shared_in_the_order_of_the_line(): void
    {
        Queue::fake();
        $this->join($this->ana, 3);
        $this->join($this->beto, 1);

        $this->deliver(1);
        $this->as($this->ana)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.cantidad_ofrecida', 1);
        $this->as($this->beto)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.estado', 'en_espera');

        $this->deliver(5);
        $this->as($this->beto)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.estado', 'ofrecida');
    }

    /** If the first one does not pay in 15 minutes, the job lets its units go and offers them to the next one. */
    public function test_an_offer_that_runs_out_passes_to_the_next_one(): void
    {
        Queue::fake();
        $this->join($this->ana, 1);
        $this->join($this->beto, 1);
        $this->deliver(1);
        $entry = $this->entryOf($this->ana);

        $this->travel(16)->minutes();
        $this->runExpiry($entry);

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame('vencida', DB::table('lista_espera')->where('id', $entry)->value('estado'));
        $this->as($this->beto)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.estado', 'ofrecida');
        $this->getJson('/api/v1/reservas')->assertJsonPath('data.0.cantidad', 1);
        $this->as($this->ana)->getJson('/api/v1/reservas')->assertJsonCount(0, 'data');
    }

    /** A job that runs before the offer ends leaves it alone and checks again later. */
    public function test_an_offer_is_not_closed_before_its_time(): void
    {
        Queue::fake();
        $this->join($this->ana, 1);
        $this->join($this->beto, 1);
        $this->deliver(1);
        $entry = $this->entryOf($this->ana);

        $this->travel(5)->minutes();
        $this->runExpiry($entry);

        $this->as($this->ana)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.estado', 'ofrecida');
        $this->as($this->beto)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.estado', 'en_espera');
        Queue::assertPushed(ExpireWaitlistOfferJob::class, 2);
    }

    /** A paid offer is served and nobody else gets anything. */
    public function test_a_paid_offer_is_served(): void
    {
        Queue::fake();
        $this->join($this->ana, 1);
        $this->join($this->beto, 1);
        $this->deliver(1);
        $entry = $this->entryOf($this->ana);
        // The cliente pays: buying confirms its reserva.
        $this->scopeQueriesTo($this->negocio->id);
        DB::table('reservas')->where('usuario_id', $this->ana->id)->update(['estado' => 'confirmada']);

        $this->travel(16)->minutes();
        $this->runExpiry($entry);

        $this->assertSame('atendida', DB::table('lista_espera')->where('id', $entry)->value('estado'));
        $this->as($this->beto)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.estado', 'en_espera');
    }

    /** The job can run twice without moving the line twice. */
    public function test_the_expiry_runs_once(): void
    {
        Queue::fake();
        $this->join($this->ana, 1);
        $this->join($this->beto, 1);
        $this->deliver(1);
        $entry = $this->entryOf($this->ana);

        $this->travel(16)->minutes();
        $this->runExpiry($entry);
        $this->runExpiry($entry);

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame(['vencida', 'ofrecida'], DB::table('lista_espera')->orderBy('created_at')->orderBy('id')->pluck('estado')->all());
        $this->assertSame(1, DB::table('reservas')->where('estado', 'activa')->count());
    }

    /** Leaving the line with an offer lets its units go at once to the next one. */
    public function test_leaving_with_an_offer_passes_it_to_the_next_one(): void
    {
        Queue::fake();
        $this->join($this->ana, 1);
        $this->join($this->beto, 1);
        $this->deliver(1);

        $entry = $this->entryOf($this->ana);
        $this->deleteJson('/api/v1/lista-espera/'.$entry)->assertNoContent();
        $this->getJson('/api/v1/lista-espera')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/reservas')->assertJsonCount(0, 'data');

        $this->as($this->beto)->getJson('/api/v1/lista-espera')->assertJsonPath('data.0.estado', 'ofrecida');
    }

    /** A cliente cannot take another one out of the line. */
    public function test_a_cliente_cannot_leave_for_somebody_else(): void
    {
        $this->join($this->ana, 1);

        $entry = $this->entryOf($this->ana);

        $this->as($this->beto)->deleteJson('/api/v1/lista-espera/'.$entry)->assertNotFound();
        $this->as($this->ana)->getJson('/api/v1/lista-espera')->assertJsonCount(1, 'data');
    }

    /** A delivery of a product nobody waits for changes nothing. */
    public function test_a_delivery_without_line_offers_nothing(): void
    {
        Queue::fake();
        $this->deliver(4);

        Queue::assertNothingPushed();
        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame(0, DB::table('reservas')->count());
    }

    /** Act as an account with the abilities of its role. */
    private function as(UserModel $user, Role $role = Role::Cliente): static
    {
        Sanctum::actingAs($user, $role->abilities());

        return $this;
    }

    /** The cliente joins the line of milk. */
    private function join(UserModel $cliente, int $quantity): void
    {
        $this->as($cliente)->postJson('/api/v1/lista-espera', ['producto_id' => $this->leche->id, 'cantidad' => $quantity])->assertCreated();
    }

    /** A delivery of milk. */
    private function deliver(int $units): void
    {
        $this->as($this->bodega, Role::Bodeguero)->postJson('/api/v1/entradas', [
            'proveedor' => 'Dos Pinos',
            'fecha' => now()->format('Y-m-d'),
            'lineas' => [['producto_id' => $this->leche->id, 'cantidad' => $units, 'costo_unitario' => 800]],
        ])->assertCreated();
    }

    /** The place of the cliente in the line of milk. */
    private function entryOf(UserModel $cliente): string
    {
        return (string) $this->as($cliente)->getJson('/api/v1/lista-espera')->json('data.0.id');
    }

    /** Run the queued job as a worker would, outside any request. */
    private function runExpiry(string $entryId): void
    {
        new ExpireWaitlistOfferJob($entryId, $this->negocio->id)->handle(app(NegocioTransaction::class));
    }
}
