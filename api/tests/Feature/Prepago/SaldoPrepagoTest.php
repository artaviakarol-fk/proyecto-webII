<?php

declare(strict_types=1);

namespace Tests\Feature\Prepago;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\Products\Infrastructure\Persistence\Models\ProductModel;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/**
 * US-401, the "bonos" of the statement: the cliente leaves cash at the register, the cashier loads it into its prepaid
 * balance, and the cliente pays its purchases in the app with that balance. Every movement stays in a ledger.
 */
final class SaldoPrepagoTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private const string CONFLICT = 'http://localhost/problemas/conflicto';

    private NegocioModel $negocio;

    private UserModel $caja;

    private UserModel $ana;

    private ProductModel $leche;

    /** A negocio with a cashier, a cliente and milk at ₡1 000. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->negocio = NegocioModel::factory()->create();
        $this->caja = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $this->negocio->id]);
        $this->ana = UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Ana Mora', 'correo' => 'ana@cliente.test']);
        $this->leche = ProductModel::factory()->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Leche entera 1 L', 'precio_venta' => '1000.00', 'stock' => 20]);
    }

    /** The cashier loads cash into the balance of a cliente found by its email, and gets back the new balance. */
    public function test_the_cashier_tops_up_the_balance_of_a_cliente(): void
    {
        $this->topUp('5000')
            ->assertCreated()
            ->assertJsonPath('data.cliente.id', $this->ana->id)
            ->assertJsonPath('data.cliente.nombre', 'Ana Mora')
            ->assertJsonPath('data.monto', 5000)
            ->assertJsonPath('data.saldo_anterior', 0)
            ->assertJsonPath('data.saldo', 5000);

        $this->topUp('2500.50')->assertCreated()->assertJsonPath('data.saldo_anterior', 5000)->assertJsonPath('data.saldo', 7500.5);

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame('7500.50', DB::table('saldos_prepago')->where('usuario_id', $this->ana->id)->value('saldo'));
        $this->assertSame(2, DB::table('movimientos_prepago')->where('tipo', 'recarga')->where('registrado_por', $this->caja->id)->count());
    }

    /** The email is compared without case and spaces, as the cashier may type it. */
    public function test_the_email_is_found_without_case(): void
    {
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());

        $this->postJson('/api/v1/saldo-prepago/recargas', ['correo' => '  ANA@Cliente.test ', 'monto' => 1000])->assertCreated();
    }

    /** Only an active cliente of the same negocio can be topped up; staff, inactive and foreign accounts are not found. */
    public function test_only_an_active_cliente_of_the_negocio_is_topped_up(): void
    {
        $other = NegocioModel::factory()->create();
        UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $other->id, 'correo' => 'beto@otro.test']);
        UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id, 'correo' => 'inactiva@cliente.test', 'activo' => false]);
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());

        foreach (['beto@otro.test', 'inactiva@cliente.test', $this->caja->correo, 'nadie@cliente.test'] as $email) {
            $this->postJson('/api/v1/saldo-prepago/recargas', ['correo' => $email, 'monto' => 1000])
                ->assertNotFound()
                ->assertJsonPath('detail', 'No hay un cliente activo con ese correo en este negocio.');
        }

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame(0, DB::table('movimientos_prepago')->count());
    }

    /** The amount is between ₡100 and ₡500 000, with at most two decimals. */
    public function test_the_amount_of_a_top_up_is_validated(): void
    {
        foreach ([0, -100, 99, 500000.01, 'mucho', 10.555] as $amount) {
            $this->topUp($amount)->assertUnprocessable();
        }
    }

    /** The warehouse keeper and the cliente cannot load balance. */
    public function test_only_the_register_tops_up(): void
    {
        $bodega = UserModel::factory()->role(Role::Bodeguero)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($bodega, Role::Bodeguero->abilities());
        $this->postJson('/api/v1/saldo-prepago/recargas', ['correo' => 'ana@cliente.test', 'monto' => 1000])->assertForbidden();

        Sanctum::actingAs($this->ana, Role::Cliente->abilities());
        $this->postJson('/api/v1/saldo-prepago/recargas', ['correo' => 'ana@cliente.test', 'monto' => 1000])->assertForbidden();
    }

    /** The cliente buys what it reserved with its balance: the sale is paid, the stock goes down and the balance too. */
    public function test_the_cliente_buys_its_reservas_with_the_balance(): void
    {
        $this->topUp('5000');
        $this->actAsAna();
        $this->reserve(3);

        $response = $this->postJson('/api/v1/compras/saldo')
            ->assertCreated()
            ->assertJsonPath('data.estado', 'cobrada')
            ->assertJsonPath('data.metodo_pago', 'saldo')
            ->assertJsonPath('data.total', 3000)
            ->assertJsonPath('data.saldo_restante', 2000);

        $this->getJson('/api/v1/saldo-prepago')
            ->assertOk()
            ->assertJsonPath('data.saldo', 2000)
            ->assertJsonPath('data.movimientos.0.tipo', 'compra')
            ->assertJsonPath('data.movimientos.0.monto', 3000)
            ->assertJsonPath('data.movimientos.0.venta_id', $response->json('data.venta_id'))
            ->assertJsonPath('data.movimientos.1.tipo', 'recarga');

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertDatabaseHas('ventas', ['id' => $response->json('data.venta_id'), 'estado' => 'cobrada', 'metodo_pago' => 'saldo', 'cajero_id' => $this->ana->id]);
        $this->assertDatabaseHas('productos', ['id' => $this->leche->id, 'stock' => 17]);
        $this->assertDatabaseHas('reservas', ['usuario_id' => $this->ana->id, 'estado' => 'confirmada']);
    }

    /** A purchase that uses the exact balance fits and leaves it at zero. */
    public function test_a_purchase_that_uses_the_exact_balance_fits(): void
    {
        $this->topUp('2000');
        $this->actAsAna();
        $this->reserve(2);

        $this->postJson('/api/v1/compras/saldo')->assertCreated()->assertJsonPath('data.saldo_restante', 0);
    }

    /** If the balance does not cover the total, the purchase is refused with a clear message and nothing changes. */
    public function test_a_purchase_above_the_balance_is_refused_and_nothing_changes(): void
    {
        $this->topUp('1500');
        $this->actAsAna();
        $this->reserve(2);

        $this->postJson('/api/v1/compras/saldo')
            ->assertConflict()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('type', self::CONFLICT)
            ->assertJsonPath('detail', 'Su saldo de ₡1 500 no alcanza para la compra de ₡2 000. Recargue en el súper o pague de otra forma.');

        $this->getJson('/api/v1/saldo-prepago')->assertJsonPath('data.saldo', 1500);

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseHas('productos', ['id' => $this->leche->id, 'stock' => 20]);
        $this->assertDatabaseHas('reservas', ['usuario_id' => $this->ana->id, 'estado' => 'activa']);
    }

    /** A cliente that never had balance has zero and cannot buy with it. */
    public function test_a_cliente_without_balance_has_zero(): void
    {
        $this->actAsAna();

        $this->getJson('/api/v1/saldo-prepago')->assertOk()->assertExactJson(['data' => ['saldo' => 0, 'movimientos' => []]]);

        $this->reserve(1);
        $this->postJson('/api/v1/compras/saldo')->assertConflict();
    }

    /** Without reservas there is nothing to buy. */
    public function test_without_reservas_there_is_nothing_to_buy(): void
    {
        $this->topUp('5000');
        $this->actAsAna();

        $this->postJson('/api/v1/compras/saldo')->assertConflict();
        $this->getJson('/api/v1/saldo-prepago')->assertJsonPath('data.saldo', 5000);
    }

    /** Each cliente sees only its own balance: it comes from the token, never from the request. */
    public function test_each_cliente_sees_only_its_own_balance(): void
    {
        $this->topUp('5000');
        $beto = UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($beto, Role::Cliente->abilities());

        $this->getJson('/api/v1/saldo-prepago?usuario_id='.$this->ana->id)->assertOk()->assertJsonPath('data.saldo', 0);
    }

    /** The staff has no balance to look at, and the register cannot pay a sale with "saldo" on its own. */
    public function test_the_staff_cannot_read_a_balance_nor_close_a_sale_with_it(): void
    {
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());
        $this->getJson('/api/v1/saldo-prepago')->assertForbidden();

        $sale = $this->postJson('/api/v1/ventas', ['lineas' => [['producto_id' => $this->leche->id, 'cantidad' => 1]]])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/ventas/{$sale}/cobrar", ['metodo_pago' => 'saldo'])->assertUnprocessable();
    }

    /** Cancelling a sale paid with the balance gives the total back to the cliente, once. */
    public function test_cancelling_a_purchase_paid_with_the_balance_gives_it_back(): void
    {
        $this->topUp('5000');
        $this->actAsAna();
        $this->reserve(3);
        $sale = $this->postJson('/api/v1/compras/saldo')->assertCreated()->json('data.venta_id');

        $admin = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($admin, Role::Administrador->abilities());
        $this->postJson("/api/v1/ventas/{$sale}/anular")->assertOk()->assertJsonPath('data.estado', 'anulada');
        $this->postJson("/api/v1/ventas/{$sale}/anular")->assertConflict();

        $this->actAsAna();
        $this->getJson('/api/v1/saldo-prepago')
            ->assertJsonPath('data.saldo', 5000)
            ->assertJsonPath('data.movimientos.0.tipo', 'devolucion')
            ->assertJsonPath('data.movimientos.0.monto', 3000);
    }

    /** The paid sales with the balance appear in the daily closing on their own line. */
    public function test_the_daily_closing_counts_the_sales_paid_with_the_balance(): void
    {
        $this->topUp('5000');
        $this->actAsAna();
        $this->reserve(2);
        $this->postJson('/api/v1/compras/saldo')->assertCreated();

        $admin = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($admin, Role::Administrador->abilities());
        $this->getJson('/api/v1/reportes/cierre-diario')
            ->assertOk()
            ->assertJsonPath('data.totales.saldo', 2000)
            ->assertJsonPath('data.total', 2000)
            ->assertJsonPath('data.recargas_saldo', ['cantidad' => 1, 'total' => 5000]);
    }

    /** The cash of the recargas shows apart in the closing: it is in the drawer, but it is not a sale. */
    public function test_the_daily_closing_shows_the_cash_of_the_top_ups_apart(): void
    {
        $this->topUp('5000');
        $this->topUp('2500');

        $admin = UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($admin, Role::Administrador->abilities());
        $this->getJson('/api/v1/reportes/cierre-diario')
            ->assertOk()
            ->assertJsonPath('data.cantidad_ventas', 0)
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.recargas_saldo', ['cantidad' => 2, 'total' => 7500]);
    }

    /** The application cannot change nor delete a movement: a mistake is fixed with a new one. */
    public function test_the_ledger_is_immutable_for_the_application(): void
    {
        $this->topUp('5000');
        $this->scopeQueriesTo($this->negocio->id);

        foreach ([fn () => DB::table('movimientos_prepago')->update(['monto' => '1.00']), fn () => DB::table('movimientos_prepago')->delete()] as $change) {
            try {
                DB::transaction($change);
                $this->fail('The application changed the ledger.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('permission denied', $exception->getMessage());
            }
        }

        $this->assertSame('5000.00', DB::table('movimientos_prepago')->value('monto'));
    }

    /** Load balance for Ana as the cashier. */
    private function topUp(mixed $amount): TestResponse
    {
        Sanctum::actingAs($this->caja, Role::Cajero->abilities());

        return $this->postJson('/api/v1/saldo-prepago/recargas', ['correo' => 'ana@cliente.test', 'monto' => $amount]);
    }

    /** Act as Ana with the abilities of a cliente. */
    private function actAsAna(): void
    {
        Sanctum::actingAs($this->ana, Role::Cliente->abilities());
    }

    /** Ana holds units of milk. */
    private function reserve(int $quantity): void
    {
        $this->postJson('/api/v1/reservas', ['producto_id' => $this->leche->id, 'cantidad' => $quantity])->assertCreated();
    }
}
