<?php

declare(strict_types=1);

namespace Tests\Feature\TableroEnVivo;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Src\Credit\Customers\Infrastructure\Persistence\Models\CustomerModel;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\Products\Infrastructure\Persistence\Models\ProductModel;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Src\Shared\Infrastructure\Broadcasting\MovimientoNegocio;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/**
 * US-404: the live board of the administration. What happens in a negocio (sales, stock, fiado and reservas) goes out
 * through Reverb to the private channel `negocio.{id}`, which only the staff of that negocio can listen to.
 */
final class TableroEnVivoTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private NegocioModel $negocio;

    private UserModel $admin;

    private UserModel $caja;

    private ProductModel $leche;

    /** A negocio with an administrator, a cashier and milk at ₡1 000 with 3 units. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->negocio = NegocioModel::factory()->create();
        $this->admin = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => $this->negocio->id]);
        $this->caja = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Caja Uno']);
        $this->leche = ProductModel::factory()->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Leche entera 1 L', 'precio_venta' => '1000.00', 'stock' => 3]);
    }

    /** The staff of the negocio gets the signature to listen to its channel. */
    public function test_the_staff_of_the_negocio_can_listen_to_its_channel(): void
    {
        foreach ([$this->admin, $this->caja] as $staff) {
            Sanctum::actingAs($staff, ['*']);
            $this->authorize($this->negocio->id)->assertOk()->assertJsonStructure(['auth']);
        }
    }

    /** Another negocio, a cliente or nobody cannot listen to it. */
    public function test_nobody_else_can_listen_to_the_channel(): void
    {
        $other = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => NegocioModel::factory()->create()->id]);
        Sanctum::actingAs($other, ['*']);
        $this->authorize($this->negocio->id)->assertForbidden();

        $cliente = UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($cliente, ['*']);
        $this->authorize($this->negocio->id)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-negocio.'.$this->negocio->id])->assertUnauthorized();
    }

    /** An inactive account of the staff cannot listen either. */
    public function test_an_inactive_account_cannot_listen(): void
    {
        $this->caja->update(['activo' => false]);
        Sanctum::actingAs($this->caja, ['*']);

        $this->authorize($this->negocio->id)->assertForbidden();
    }

    /** The event goes to the private channel of its negocio, after the commit, with only its data. */
    public function test_the_event_goes_to_the_private_channel_after_the_commit(): void
    {
        $event = new MovimientoNegocio($this->negocio->id, 'venta.cobrada', ['venta_id' => 'x', 'total' => 1000.0]);

        $this->assertSame('private-negocio.'.$this->negocio->id, $event->broadcastOn()[0]->name);
        $this->assertSame('venta.cobrada', $event->broadcastAs());
        $this->assertSame(['venta_id' => 'x', 'total' => 1000.0], $event->broadcastWith());
        $this->assertInstanceOf(ShouldDispatchAfterCommit::class, $event);
    }

    /** Opening, paying and cancelling a sale tell the board about the stock and the sale. */
    public function test_sales_are_announced(): void
    {
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());
        $sale = $this->postJson('/api/v1/ventas', ['lineas' => [['producto_id' => $this->leche->id, 'cantidad' => 2]]])->assertCreated()->json('data.id');
        $this->assertPublished('stock.actualizado', fn (array $p): bool => $p['producto_ids'] === [$this->leche->id]);

        $this->postJson("/api/v1/ventas/{$sale}/cobrar")->assertOk();
        $this->assertPublished('venta.cobrada', fn (array $p): bool => $p === ['venta_id' => $sale, 'total' => 2000.0, 'metodo_pago' => 'efectivo']);

        Sanctum::actingAs($this->admin, Role::Administrador->abilities());
        $this->postJson("/api/v1/ventas/{$sale}/anular")->assertOk();
        $this->assertPublished('venta.anulada', fn (array $p): bool => $p === ['venta_id' => $sale, 'total' => 2000.0]);
    }

    /** A sale that fails announces nothing. */
    public function test_a_failed_sale_announces_nothing(): void
    {
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());
        $this->postJson('/api/v1/ventas', ['lineas' => [['producto_id' => $this->leche->id, 'cantidad' => 9]]])->assertConflict();

        Event::assertNotDispatched(MovimientoNegocio::class);
    }

    /** Reservas of the shop are announced when they come and when they go, without data of the cliente. */
    public function test_reservas_are_announced(): void
    {
        Sanctum::actingAs(UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id]), Role::Cliente->abilities());
        $reserva = $this->postJson('/api/v1/reservas', ['producto_id' => $this->leche->id, 'cantidad' => 1])->assertCreated()->json('data.id');
        $this->assertPublished('reserva.creada', fn (array $p): bool => $p['id'] === $reserva && $p['producto_id'] === $this->leche->id && $p['cantidad'] === 1 && array_keys($p) === ['id', 'producto_id', 'cantidad', 'expira_en']);

        $this->deleteJson("/api/v1/reservas/{$reserva}")->assertNoContent();
        $this->assertPublished('reserva.cancelada', fn (array $p): bool => $p === ['id' => $reserva]);
    }

    /** A delivery announces the stock of its products, and an abono what the customer owes now. */
    public function test_deliveries_and_fiado_are_announced(): void
    {
        $bodega = UserModel::factory()->role(Role::Bodeguero)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($bodega, Role::Bodeguero->abilities());
        $this->postJson('/api/v1/entradas', [
            'proveedor' => 'Dos Pinos',
            'fecha' => now()->format('Y-m-d'),
            'lineas' => [['producto_id' => $this->leche->id, 'cantidad' => 10, 'costo_unitario' => 800]],
        ])->assertCreated();
        $this->assertPublished('stock.actualizado', fn (array $p): bool => $p['producto_ids'] === [$this->leche->id]);

        $maria = CustomerModel::factory()->create(['negocio_id' => $this->negocio->id, 'limite_fiado' => '25000.00']);
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());
        $sale = $this->postJson('/api/v1/ventas', ['lineas' => [['producto_id' => $this->leche->id, 'cantidad' => 2]]])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/ventas/{$sale}/fiado", ['cliente_id' => $maria->id])->assertOk();
        $this->assertPublished('fiado.actualizado', fn (array $p): bool => $p === ['cliente_id' => $maria->id, 'saldo' => 2000.0]);
    }

    /** The board shows the day: paid sales, their total, active reservas, fiado, latest sales and low stock. */
    public function test_the_board_shows_how_the_day_stands(): void
    {
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());
        $sale = $this->postJson('/api/v1/ventas', ['lineas' => [['producto_id' => $this->leche->id, 'cantidad' => 2]]])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/ventas/{$sale}/cobrar")->assertOk();

        Sanctum::actingAs($this->admin, Role::Administrador->abilities());
        $this->getJson('/api/v1/reportes/tablero')
            ->assertOk()
            ->assertJsonPath('data.ventas_cobradas', 1)
            ->assertJsonPath('data.total_ventas', 2000)
            ->assertJsonPath('data.reservas_activas', 0)
            ->assertJsonPath('data.ultimas_ventas.0.venta_id', $sale)
            ->assertJsonPath('data.ultimas_ventas.0.estado', 'cobrada')
            ->assertJsonPath('data.ultimas_ventas.0.cajero', 'Caja Uno')
            ->assertJsonPath('data.stock_bajo.0.nombre', 'Leche entera 1 L')
            ->assertJsonPath('data.stock_bajo.0.disponible', 1);
    }

    /** Only the administration sees the board, and only its own negocio. */
    public function test_only_the_administration_sees_its_board(): void
    {
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());
        $this->getJson('/api/v1/reportes/tablero')->assertForbidden();

        $other = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => NegocioModel::factory()->create()->id]);
        Sanctum::actingAs($other, Role::Administrador->abilities());
        $this->getJson('/api/v1/reportes/tablero')->assertOk()->assertJsonPath('data.ventas_cobradas', 0)->assertJsonPath('data.stock_bajo', []);
    }

    /** Ask for the signature of the private channel of a negocio. */
    private function authorize(string $negocioId): TestResponse
    {
        return $this->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-negocio.'.$negocioId]);
    }

    /**
     * Assert that the event was published for this negocio with a payload that passes the check.
     *
     * @param  callable(array<string, mixed>): bool  $check
     */
    private function assertPublished(string $name, callable $check): void
    {
        Event::assertDispatched(MovimientoNegocio::class, fn (MovimientoNegocio $event): bool => $event->negocioId === $this->negocio->id && $event->event === $name && $check($event->payload));
    }
}
